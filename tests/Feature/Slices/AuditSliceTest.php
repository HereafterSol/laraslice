<?php

namespace LaraSlice\Tests\Feature\Slices;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LaraSlice\Core\Actions\TransactionalAction;
use LaraSlice\Core\Audit\AuditChain;
use LaraSlice\Core\Audit\AuditLogger;
use LaraSlice\Core\Audit\AuditWriteException;
use LaraSlice\Core\Tenancy\TenantManager;
use LaraSlice\Slices\ApiTokens\Services\ApiTokenService;
use LaraSlice\Slices\Audit\Exceptions\AuditException;
use LaraSlice\Slices\Audit\Services\AuditPruneService;
use LaraSlice\Support\SchemaCache;
use LaraSlice\Tests\TestCase;

/**
 * Audit slice B7: C1 actor stamps, R4 atomicity, runtime hash
 * chain, R5 prune, §4 scope-bound reads, and the wired
 * security-event matrix (login / token events).
 */
class AuditSliceTest extends TestCase
{
    private function lastEntry(): object
    {
        return DB::table('laraslice_audit_logs')->orderByDesc('id')->first();
    }

    private function bearerFor($user): array
    {
        $plain = $user->createToken('audit-test', ['api.access'])->plainTextToken;

        return ['Authorization' => 'Bearer '.$plain];
    }

    // ---------------------------------------------------------------
    // C1 actor stamp
    // ---------------------------------------------------------------

    public function test_actor_stamp_explicit_actor_wins(): void
    {
        AuditLogger::record(['slice' => 'party', 'action' => 'party.created', 'actor' => 'principal:42', 'entity_type' => 'party', 'entity_id' => 1]);
        $this->assertSame('principal:42', $this->lastEntry()->actor);

        AuditLogger::record(['slice' => 'party', 'action' => 'party.imported', 'actor' => 'legacy:oldcrm:u-7', 'origin' => 'import', 'source' => 'oldcrm']);
        $entry = $this->lastEntry();
        $this->assertSame('legacy:oldcrm:u-7', $entry->actor);
        $this->assertSame('import', $entry->origin);
        $this->assertNull($entry->entry_hash);
        $this->assertNull($entry->prev_hash);
    }

    public function test_actor_stamp_derived_forms(): void
    {
        AuditLogger::record(['slice' => 'x', 'action' => 'x.a', 'actor_id' => 7]);
        $this->assertSame('principal:7', $this->lastEntry()->actor);
        $this->assertSame(7, (int) $this->lastEntry()->actor_id);

        $user = $this->makeUser();
        $this->actingAs($user);
        AuditLogger::record(['slice' => 'x', 'action' => 'x.b']);
        $this->assertSame('principal:'.$user->id, $this->lastEntry()->actor);
        auth()->logout();

        AuditLogger::record(['slice' => 'x', 'action' => 'x.c', 'system_actor' => 'scheduler']);
        $this->assertSame('system:scheduler', $this->lastEntry()->actor);

        AuditLogger::record(['slice' => 'x', 'action' => 'x.d']);
        $this->assertSame('system:console', $this->lastEntry()->actor);

        AuditLogger::record(['slice' => 'x', 'action' => 'x.e', 'actor' => 'anonymous']);
        $this->assertSame('anonymous', $this->lastEntry()->actor);
    }

    // ---------------------------------------------------------------
    // R4 atomicity
    // ---------------------------------------------------------------

    public function test_failed_audit_insert_rolls_back_the_action(): void
    {
        $action = new class extends TransactionalAction
        {
            protected string $slice = 'roles';

            protected function handle(...$arguments): mixed
            {
                DB::table('roles')->insert(['name' => 'Atomic Role', 'slug' => 'atomic-role', 'created_at' => now(), 'updated_at' => now()]);

                return (object) ['id' => 123];
            }
        };

        // Deterministic insert failure: the payload references a
        // column the table no longer has.
        Schema::table('laraslice_audit_logs', fn ($t) => $t->dropColumn('metadata'));
        SchemaCache::flush();

        $before = DB::table('roles')->count();
        try {
            $action->execute();
            $this->fail('Expected AuditWriteException');
        } catch (AuditWriteException) {
            // expected: the action's error surfaces, never a silent gap
        }
        $this->assertSame($before, DB::table('roles')->count());
    }

    public function test_successful_action_commits_with_its_entry(): void
    {
        $action = new class extends TransactionalAction
        {
            protected string $slice = 'roles';

            protected function handle(...$arguments): mixed
            {
                DB::table('roles')->insert(['name' => 'Committed Role', 'slug' => 'committed-role', 'created_at' => now(), 'updated_at' => now()]);

                return (object) ['id' => 5];
            }
        };

        $action->execute();
        $this->assertSame(1, DB::table('roles')->where('slug', 'committed-role')->count());
        $this->assertSame(1, DB::table('laraslice_audit_logs')->where('slice', 'roles')->count());
    }

    // ---------------------------------------------------------------
    // Hash chain
    // ---------------------------------------------------------------

    public function test_chain_verifies_and_detects_tampering(): void
    {
        AuditLogger::record(['slice' => 't', 'action' => 't.one', 'new_values' => ['a' => 1]]);
        AuditLogger::record(['slice' => 't', 'action' => 't.two', 'new_values' => ['a' => 2]]);
        $third = null;
        AuditLogger::record(['slice' => 't', 'action' => 't.three', 'new_values' => ['a' => 3]]);
        $third = $this->lastEntry();

        $result = AuditChain::verify();
        $this->assertTrue($result['ok']);
        $this->assertSame(3, $result['checked']);
        $this->assertNotNull($third->entry_hash);
        $this->assertNotNull($third->prev_hash);

        $middleId = DB::table('laraslice_audit_logs')->where('action', 't.two')->value('id');
        DB::table('laraslice_audit_logs')->where('id', $middleId)->update(['new_values' => json_encode(['a' => 999])]);

        $result = AuditChain::verify();
        $this->assertFalse($result['ok']);
        $this->assertSame((int) $middleId, $result['broken_entry_id']);
    }

    public function test_imported_entries_are_never_folded_into_the_chain(): void
    {
        AuditLogger::record(['slice' => 't', 'action' => 't.local1']);
        DB::table('laraslice_audit_logs')->insert([
            'slice' => 't', 'action' => 't.imported', 'actor' => 'legacy:src:9',
            'origin' => 'import', 'source' => 'src', 'prev_hash' => null, 'entry_hash' => null,
            'created_at' => now(),
        ]);
        AuditLogger::record(['slice' => 't', 'action' => 't.local2']);

        $result = AuditChain::verify();
        $this->assertTrue($result['ok']);
        $this->assertSame(2, $result['checked']);
    }

    // ---------------------------------------------------------------
    // R5 prune
    // ---------------------------------------------------------------

    private function seedEntry(array $overrides = []): int
    {
        return DB::table('laraslice_audit_logs')->insertGetId(array_merge([
            'slice' => 't', 'action' => 't.old', 'actor' => 'principal:1',
            'origin' => 'local', 'created_at' => now()->subDays(40),
        ], $overrides));
    }

    public function test_prune_rejected_when_retention_undeclared(): void
    {
        $this->assertNull(config('laraslice.audit.retention_days'));
        $id = $this->seedEntry();

        try {
            app(AuditPruneService::class)->prune('principal:1');
            $this->fail('Expected AuditException');
        } catch (AuditException $e) {
            $this->assertSame('conflict', $e->category);
        }
        $this->assertSame(1, DB::table('laraslice_audit_logs')->where('id', $id)->count());
        $this->assertSame(0, DB::table('laraslice_audit_logs')->where('action', 'audit.prune')->count());

        $this->artisan('slice:audit-prune', ['--actor' => 'principal:1'])->assertExitCode(1);
    }

    public function test_prune_removes_old_local_and_imported_and_records_itself(): void
    {
        config(['laraslice.audit.retention_days' => 30]);
        $this->seedEntry();
        $this->seedEntry(['origin' => 'import', 'actor' => 'legacy:src:1', 'action' => 't.oldimport']);
        $recentId = $this->seedEntry(['action' => 't.recent', 'created_at' => now()->subDay()]);

        $result = app(AuditPruneService::class)->prune('principal:99');
        $this->assertSame(2, $result['removed']);
        $this->assertSame(1, $result['removed_imported']);
        $this->assertArrayHasKey('boundary_at', $result);

        $remaining = DB::table('laraslice_audit_logs')->pluck('id')->all();
        $this->assertContains($recentId, $remaining);
        $this->assertCount(2, $remaining); // recent + the prune entry itself

        $prune = DB::table('laraslice_audit_logs')->where('action', 'audit.prune')->first();
        $this->assertNotNull($prune);
        $this->assertSame('principal:99', $prune->actor);
        $this->assertSame('audit_log', $prune->entity_type);
        $this->assertSame('audit_log', $prune->entity_id);
        $payload = json_decode($prune->new_values, true);
        $this->assertSame(2, $payload['removed']);
        $this->assertSame(1, $payload['removed_imported']);
        $this->assertArrayHasKey('boundary_at', $payload);
    }

    public function test_prune_requires_a_named_actor(): void
    {
        config(['laraslice.audit.retention_days' => 30]);
        $this->seedEntry();

        try {
            app(AuditPruneService::class)->prune(null);
            $this->fail('Expected AuditException');
        } catch (AuditException $e) {
            $this->assertSame('forbidden', $e->category);
        }
        $this->assertSame(1, DB::table('laraslice_audit_logs')->count());
        $this->artisan('slice:audit-prune')->assertExitCode(1);
    }

    // ---------------------------------------------------------------
    // §4 read API
    // ---------------------------------------------------------------

    public function test_read_api_requires_audit_view(): void
    {
        $this->getJson('/api/audit')->assertUnauthorized();

        $plain = $this->makeUser();
        $this->getJson('/api/audit', $this->bearerFor($plain))->assertForbidden();
    }

    public function test_read_api_allows_audit_view_holder(): void
    {
        $reader = $this->makeUserWithPermissions(['audit.view']);
        $this->getJson('/api/audit', $this->bearerFor($reader))->assertOk();
    }

    public function test_read_api_filters_sort_clamp_and_total(): void
    {
        AuditLogger::record(['slice' => 't', 'action' => 'audit_test.alpha', 'actor' => 'principal:5', 'entity_type' => 'party', 'entity_id' => 42]);
        AuditLogger::record(['slice' => 't', 'action' => 'audit_test.beta', 'actor' => 'principal:6', 'entity_type' => 'party', 'entity_id' => 43]);
        AuditLogger::record(['slice' => 't', 'action' => 'audit_test.alpha', 'actor' => 'principal:6', 'entity_type' => 'user', 'entity_id' => 7]);

        $reader = $this->makeUserWithPermissions(['audit.view']);
        $headers = $this->bearerFor($reader);

        $byActor = $this->getJson('/api/audit?actor=principal:5', $headers)->assertOk();
        $this->assertSame(1, $byActor->json('total'));

        $byAction = $this->getJson('/api/audit?action=audit_test.alpha', $headers)->assertOk();
        $this->assertSame(2, $byAction->json('total'));

        $byEntity = $this->getJson('/api/audit?entity_kind=party&entity_id=42', $headers)->assertOk();
        $this->assertSame(1, $byEntity->json('total'));
        $this->assertSame('party', $byEntity->json('data.0.entity_kind'));

        $clamped = $this->getJson('/api/audit?action=audit_test.alpha&per_page=500', $headers)->assertOk();
        $this->assertSame(100, $clamped->json('per_page'));

        $this->getJson('/api/audit?bogus=1', $headers)->assertStatus(422);
        $badFilter = $this->getJson('/api/audit?filter=nope', $headers)->assertStatus(422);
        $this->assertSame('That filter is not valid for this list.', $badFilter->json('message'));
    }

    public function test_read_api_sorts_by_at_then_id(): void
    {
        $later = $this->seedEntry(['action' => 'sort.check', 'created_at' => now()]);
        $earlier = $this->seedEntry(['action' => 'sort.check', 'created_at' => now()->subHour()]);

        $reader = $this->makeUserWithPermissions(['audit.view']);
        $response = $this->getJson('/api/audit?action=sort.check', $this->bearerFor($reader))->assertOk();
        $this->assertSame([$earlier, $later], array_map('intval', array_column($response->json('data'), 'id')));
    }

    public function test_read_api_is_scope_bound(): void
    {
        $this->seedEntry(['action' => 'scope.check', 'scope' => '10']);
        $this->seedEntry(['action' => 'scope.check', 'scope' => '20']);
        $this->seedEntry(['action' => 'scope.check', 'scope' => null]);

        $reader = $this->makeUserWithPermissions(['audit.view']);
        $headers = $this->bearerFor($reader);

        TenantManager::enable();
        TenantManager::setTenant(10);
        try {
            $scoped = $this->getJson('/api/audit?action=scope.check', $headers)->assertOk();
            $this->assertSame(1, $scoped->json('total'));
            $this->assertSame('10', $scoped->json('data.0.scope'));
        } finally {
            TenantManager::setTenant(null);
            TenantManager::disable();
        }

        $unscoped = $this->getJson('/api/audit?action=scope.check', $headers)->assertOk();
        $this->assertSame(3, $unscoped->json('total'));
    }

    // ---------------------------------------------------------------
    // Security-event matrix wiring
    // ---------------------------------------------------------------

    public function test_login_success_and_failure_are_audited(): void
    {
        $this->makeUser(['email' => 'login-audit@example.test']);

        $this->postJson('/api/auth/login', ['email' => 'login-audit@example.test', 'password' => 'wrong-password'])
            ->assertStatus(422);
        $this->assertSame(1, DB::table('laraslice_audit_logs')->where('action', 'auth.login_failed')->count());

        $this->postJson('/api/auth/login', ['email' => 'login-audit@example.test', 'password' => 'correct-horse-battery'])
            ->assertOk();
        $login = DB::table('laraslice_audit_logs')->where('action', 'auth.login')->first();
        $this->assertNotNull($login);
        $this->assertStringStartsWith('principal:', (string) $login->actor);
    }

    public function test_token_issue_and_revoke_are_audited(): void
    {
        $user = $this->makeUser();
        $service = app(ApiTokenService::class);

        $issued = $service->issue($user, 'audit-token');
        $this->assertSame(1, DB::table('laraslice_audit_logs')->where('action', 'auth.token_issued')->count());

        $service->revoke($issued['token'], $user);
        $this->assertSame(1, DB::table('laraslice_audit_logs')->where('action', 'auth.token_revoked')->count());
    }
}
