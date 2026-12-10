<?php

namespace LaraSlice\Tests\Feature\Security;

use Illuminate\Support\Facades\DB;
use LaraSlice\Tests\TestCase;

/**
 * Audit V4 (B4): issued Sanctum tokens must be scoped
 * and expiring by default — never Sanctum's wildcard
 * ['*'] / never-expires defaults. A wildcard may only
 * be minted when explicitly requested by a platform
 * (super-admin / super-dev) account.
 */
class ApiTokenHygieneTest extends TestCase
{
    public function test_api_login_issues_scoped_expiring_token_by_default(): void
    {
        $this->makeUser(['email' => 'scoped@example.test']);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'scoped@example.test',
            'password' => 'correct-horse-battery',
        ])->assertOk();

        $response->assertJsonPath('data.abilities', ['api.access']);
        $this->assertNotNull($response->json('data.expires_at'));

        $row = DB::table('personal_access_tokens')->first();
        $this->assertNotNull($row);
        $this->assertSame(['api.access'], json_decode($row->abilities, true));
        $this->assertNotNull($row->expires_at, 'issued tokens must expire');
    }

    public function test_ordinary_user_cannot_mint_a_wildcard_token(): void
    {
        $this->makeUser(['email' => 'plain@example.test']);

        $this->postJson('/api/auth/login', [
            'email' => 'plain@example.test',
            'password' => 'correct-horse-battery',
            'abilities' => ['*'],
        ])->assertStatus(422)->assertJsonValidationErrors('abilities');

        $this->assertSame(0, DB::table('personal_access_tokens')->count());
    }

    public function test_ordinary_user_can_request_named_scopes(): void
    {
        $this->makeUser(['email' => 'named@example.test']);

        $this->postJson('/api/auth/login', [
            'email' => 'named@example.test',
            'password' => 'correct-horse-battery',
            'abilities' => ['api.read'],
        ])->assertOk()->assertJsonPath('data.abilities', ['api.read']);

        $row = DB::table('personal_access_tokens')->first();
        $this->assertSame(['api.read'], json_decode($row->abilities, true));
    }

    public function test_platform_admin_may_mint_a_wildcard_when_explicitly_requested(): void
    {
        // Isolate the abilities rule from the platform-admin MFA
        // mandate (PA-R3, covered by PlatformAdminMfaMandateTest):
        // without this, API issuance for a super-admin 422s on the
        // missing mfa_code before abilities are ever evaluated.
        config(['laraslice.auth.mfa_enabled' => false]);
        $admin = $this->makeSuperAdmin();
        $admin->forceFill(['email' => 'root@example.test'])->save();

        $this->postJson('/api/auth/login', [
            'email' => 'root@example.test',
            'password' => 'correct-horse-battery',
            'abilities' => ['*'],
        ])->assertOk()->assertJsonPath('data.abilities', ['*']);

        $row = DB::table('personal_access_tokens')->first();
        $this->assertSame(['*'], json_decode($row->abilities, true));
        $this->assertNotNull($row->expires_at, 'even wildcard tokens expire');
    }
}
