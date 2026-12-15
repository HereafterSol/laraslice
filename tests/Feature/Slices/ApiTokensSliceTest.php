<?php

namespace LaraSlice\Tests\Feature\Slices;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use LaraSlice\Slices\ApiTokens\Exceptions\ApiTokenException;
use LaraSlice\Slices\ApiTokens\Models\ApiPersonalAccessToken;
use LaraSlice\Slices\ApiTokens\Services\ApiTokenService;
use LaraSlice\Slices\Users\Models\User;
use LaraSlice\Tests\TestCase;

/**
 * Framework API Tokens slice (SliceContract declaration 0.1.0),
 * gate ON: issue/list/revoke over Sanctum's store with the
 * declared revocation state — including THE critical proof that
 * a revoked token no longer authenticates on a real
 * Sanctum-protected route.
 */
class ApiTokensSliceTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('laraslice.apitokens.enabled', true);
    }

    private function registerProbeRoute(): void
    {
        Route::middleware(['auth:sanctum'])->get('/api/apitokens-probe', function () {
            return response()->json(['user_id' => auth()->id()]);
        });
    }

    /** Per-request Authorization header (never withHeader: it persists across requests within a test). */
    private function auth(string $bearer): array
    {
        return ['Authorization' => 'Bearer '.$bearer];
    }

    private function loginToken(string $email): string
    {
        return $this->postJson('/api/auth/login', [
            'email' => $email,
            'password' => 'correct-horse-battery',
        ])->assertOk()->json('data.token');
    }

    /**
     * SC-01 ordering regression: the revocation migration
     * (2026_12_09_000010) runs BEFORE Sanctum's table exists on
     * hosts that never published Sanctum's migration — it
     * no-ops and is recorded as run. The heal migration
     * (2026_12_12_000011) must then cover both orderings:
     * table still missing, and table created afterwards
     * without the revocation columns.
     */
    public function test_heal_migration_covers_revocation_before_table_ordering(): void
    {
        $migrations = dirname(__DIR__, 3).'/src/Slices/ApiTokens/Migrations';
        $revocation = require $migrations.'/2026_12_09_000010_add_revocation_to_personal_access_tokens_table.php';
        $heal = require $migrations.'/2026_12_12_000011_create_personal_access_tokens_if_missing.php';

        // Ordering 1: revocation runs with no table (no-op),
        // Sanctum's table appears later without revocation
        // columns, heal adds them.
        Schema::dropIfExists('personal_access_tokens');
        $revocation->up();
        $this->assertFalse(Schema::hasTable('personal_access_tokens'));

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
        $this->assertFalse(Schema::hasColumn('personal_access_tokens', 'revoked_at'));

        $heal->up();
        $this->assertTrue(Schema::hasColumn('personal_access_tokens', 'revoked_at'));
        $this->assertTrue(Schema::hasColumn('personal_access_tokens', 'revoked_reason'));

        // Ordering 2: table never appears; heal creates the
        // Sanctum shape plus revocation columns.
        Schema::dropIfExists('personal_access_tokens');
        $heal->up();
        $this->assertTrue(Schema::hasTable('personal_access_tokens'));
        foreach (['tokenable_type', 'tokenable_id', 'name', 'token', 'abilities', 'last_used_at', 'expires_at', 'revoked_at', 'revoked_reason'] as $column) {
            $this->assertTrue(Schema::hasColumn('personal_access_tokens', $column), $column);
        }

        // Idempotent: a second heal run changes nothing.
        $heal->up();
        $this->assertTrue(Schema::hasColumn('personal_access_tokens', 'revoked_at'));
    }

    public function test_gate_on_registers_the_slice_routes(): void
    {
        $this->assertTrue(Route::has('api.apitokens.index'));
        $this->assertTrue(Route::has('api.apitokens.store'));
        $this->assertTrue(Route::has('api.apitokens.admin.index'));
        $this->assertTrue(Route::has('apitokens.index'));
    }

    public function test_issue_shows_plaintext_once_and_stores_only_its_hash(): void
    {
        $user = $this->makeUser(['email' => 'issuer@example.test']);
        $bearer = $this->loginToken('issuer@example.test');

        $response = $this->postJson('/api/apitokens', ['label' => 'ci-runner', 'scopes' => ['read', 'write']], $this->auth($bearer))
            ->assertCreated();

        $plain = $response->json('data.token');
        $this->assertNotEmpty($plain);
        $response->assertJsonPath('data.label', 'ci-runner');
        $response->assertJsonPath('data.scopes', ['read', 'write']);

        $row = DB::table('personal_access_tokens')->where('name', 'ci-runner')->first();
        $this->assertNotNull($row);
        // AT-I1: the stored value is the SHA-256 of the bearer
        // secret part — never the plaintext, in whole or in part.
        [, $secret] = explode('|', $plain, 2);
        $this->assertSame(hash('sha256', $secret), $row->token);
        $this->assertStringNotContainsString($secret, $row->token);

        // A later list read never yields the plaintext again.
        $list = $this->getJson('/api/apitokens', $this->auth($bearer))->assertOk();
        $this->assertStringNotContainsString($secret, $list->getContent());
    }

    public function test_service_issue_applies_scoped_default_abilities_and_expiry(): void
    {
        $user = $this->makeUser();

        $issued = app(ApiTokenService::class)->issue($user, 'defaults');

        $this->assertSame(['api.access'], $issued['abilities']);
        $this->assertNotNull($issued['expires_at']);
        $row = DB::table('personal_access_tokens')->where('name', 'defaults')->first();
        $this->assertSame(['api.access'], json_decode($row->abilities, true));
        $this->assertNotNull($row->expires_at);
        $this->assertNull($row->revoked_at);
    }

    public function test_wildcard_by_non_privileged_actor_is_rejected(): void
    {
        $user = $this->makeUser(['email' => 'wild@example.test']);
        $bearer = $this->loginToken('wild@example.test');
        $before = DB::table('personal_access_tokens')->count();

        $this->postJson('/api/apitokens', ['label' => 'wild', 'scopes' => ['*']], $this->auth($bearer))
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'apitokens.wildcard_forbidden');

        $this->assertSame($before, DB::table('personal_access_tokens')->count());
    }

    public function test_issue_for_a_non_active_principal_is_rejected(): void
    {
        $suspended = $this->makeUser(['status' => 'suspended']);

        try {
            app(ApiTokenService::class)->issue($suspended, 'nope');
            $this->fail('expected apitokens.principal_not_active');
        } catch (ApiTokenException $e) {
            $this->assertSame('apitokens.principal_not_active', $e->errorCode);
        }
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
    }

    public function test_list_isolation_and_cross_user_revoke_forbidden(): void
    {
        $a = $this->makeUser(['email' => 'a@example.test']);
        $b = $this->makeUser(['email' => 'b@example.test']);
        $service = app(ApiTokenService::class);
        $aToken = $service->issue($a, 'a-token')['token'];
        $bToken = $service->issue($b, 'b-token')['token'];

        $bearer = $this->loginToken('a@example.test');
        $list = $this->getJson('/api/apitokens', $this->auth($bearer))->assertOk();
        $ids = array_column($list->json('data'), 'id');
        $this->assertContains($aToken->id, $ids);
        $this->assertNotContains($bToken->id, $ids);

        // A cannot revoke B's token; B's token is untouched.
        $this->deleteJson('/api/apitokens/'.$bToken->id, [], $this->auth($bearer))
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'apitokens.forbidden');
        $this->assertNull(ApiPersonalAccessToken::find($bToken->id)->revoked_at);
    }

    public function test_fresh_token_authenticates_on_a_sanctum_route(): void
    {
        $this->registerProbeRoute();
        $user = $this->makeUser();
        $issued = app(ApiTokenService::class)->issue($user, 'probe-token');

        $this->getJson('/api/apitokens-probe', $this->auth($issued['plainTextToken']))
            ->assertOk()
            ->assertJsonPath('user_id', $user->id);
    }

    /**
     * THE critical test. Structured as its own test method (fresh
     * application) with the revocation happening BEFORE any
     * authenticated request: this harness's long-lived app keeps
     * the first successfully authenticated Sanctum user for later
     * requests in the same test (observable on the package's own
     * /api/auth/me as well), so a same-test before/after sequence
     * cannot prove revocation — a fresh-app revoked-first call can.
     */
    public function test_revoked_token_no_longer_authenticates(): void
    {
        $this->registerProbeRoute();
        $user = $this->makeUser();
        $issued = app(ApiTokenService::class)->issue($user, 'probe-token');
        $plain = $issued['plainTextToken'];

        app(ApiTokenService::class)->revoke($issued['token'], $user);

        // The row survives as history, stamped, with its reason.
        $row = ApiPersonalAccessToken::find($issued['token']->id);
        $this->assertNotNull($row);
        $this->assertNotNull($row->revoked_at);
        $this->assertSame('explicit', $row->revoked_reason);
        $this->assertSame('revoked', $row->state());

        // The first authenticated request in this test presents
        // the revoked token: it MUST be rejected.
        $this->getJson('/api/apitokens-probe', $this->auth($plain))->assertUnauthorized();
    }

    public function test_expired_token_does_not_authenticate(): void
    {
        $this->registerProbeRoute();
        $user = $this->makeUser();
        $expired = $user->createToken('old', ['api.access'], now()->subMinute());

        $this->getJson('/api/apitokens-probe', $this->auth($expired->plainTextToken))->assertUnauthorized();
    }

    public function test_last_used_at_updates_after_an_authenticated_call(): void
    {
        $this->registerProbeRoute();
        $user = $this->makeUser();
        $issued = app(ApiTokenService::class)->issue($user, 'touch-token');
        $this->assertNull(ApiPersonalAccessToken::find($issued['token']->id)->last_used_at);

        $this->getJson('/api/apitokens-probe', $this->auth($issued['plainTextToken']))->assertOk();

        $this->assertNotNull(ApiPersonalAccessToken::find($issued['token']->id)->last_used_at);
    }

    public function test_admin_can_list_and_revoke_another_principals_token(): void
    {
        config(['laraslice.auth.mfa_enabled' => false]);
        $admin = $this->makeSuperAdmin();
        $b = $this->makeUser(['email' => 'victim@example.test']);
        $bToken = app(ApiTokenService::class)->issue($b, 'b-admin-token')['token'];

        $bearer = $this->loginToken($admin->email);

        $list = $this->getJson('/api/apitokens/admin', $this->auth($bearer))->assertOk();
        $this->assertContains($bToken->id, array_column($list->json('data'), 'id'));

        $this->deleteJson('/api/apitokens/admin/'.$bToken->id, [], $this->auth($bearer))->assertOk();

        $row = ApiPersonalAccessToken::find($bToken->id);
        $this->assertNotNull($row->revoked_at);
        $this->assertSame('administrative', $row->revoked_reason);
    }

    public function test_non_privileged_actor_is_refused_the_admin_surface(): void
    {
        // Own test method (fresh application): the first Sanctum
        // request here is the plain user's, so the 403 cannot be
        // masked by an earlier privileged authentication.
        $this->makeUser(['email' => 'plain2@example.test']);
        $plainBearer = $this->loginToken('plain2@example.test');

        $this->getJson('/api/apitokens/admin', $this->auth($plainBearer))
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'apitokens.forbidden');
    }

    public function test_admin_web_ui_lists_own_tokens_and_revokes_via_form(): void
    {
        $user = $this->makeUser(['email' => 'web@example.test']);
        $other = $this->makeUser(['email' => 'web-other@example.test']);
        $service = app(ApiTokenService::class);
        $mine = $service->issue($user, 'web-mine')['token'];
        $service->issue($other, 'web-theirs');

        $this->actingAs($user)->get('/admin/api-tokens')
            ->assertOk()
            ->assertSee('web-mine')
            ->assertDontSee('web-theirs');

        $this->actingAs($user)->post('/admin/api-tokens/'.$mine->id.'/revoke')
            ->assertRedirect(route('apitokens.index'));
        $this->assertNotNull(ApiPersonalAccessToken::find($mine->id)->revoked_at);
    }
}
