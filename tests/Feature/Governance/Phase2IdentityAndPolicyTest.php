<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Feature\Governance;

use Illuminate\Support\Facades\DB;
use LaraSlice\Core\Governance\PolicyAsCode;
use LaraSlice\Core\Governance\PolicyViolationException;
use LaraSlice\Core\Governance\StudioRbac;
use LaraSlice\Slices\Roles\Models\Role;
use LaraSlice\Tests\TestCase;
use LaraSlice\Wizard\StudioPermissions;

final class Phase2IdentityAndPolicyTest extends TestCase
{
    private string $tempDir = '';

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('laraslice.auth.mfa_enabled', false);
        $this->tempDir = sys_get_temp_dir().'/laraslice-phase2-oidc-'.getmypid();
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (! is_dir($this->tempDir)) {
            mkdir($this->tempDir, 0777, true);
        }
    }

    protected function tearDown(): void
    {
        if ($this->tempDir !== '' && is_dir($this->tempDir)) {
            $this->app['files']->deleteDirectory($this->tempDir);
        }
        parent::tearDown();
    }

    private function b64Url(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private function makeHs256Jwt(array $claims, string $secret): string
    {
        $head = $this->b64Url((string) json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $body = $this->b64Url((string) json_encode($claims));
        $sig = $this->b64Url(hash_hmac('sha256', $head.'.'.$body, $secret, true));

        return $head.'.'.$body.'.'.$sig;
    }

    public function test_oidc_client_hs256_and_airgap_rs256_offline_jwks_and_replay_block(): void
    {
        // 1. Standard client OIDC provider (HS256 callback + state/nonce + replay)
        $secret = 'phase2-oidc-client-secret-key-256bits';
        config()->set('laraslice.auth.oidc.providers.corporate', [
            'enabled' => true,
            'issuer' => 'https://idp.example.test',
            'authorization_endpoint' => 'https://idp.example.test/oauth2/authorize',
            'client_id' => 'studio-web',
            'client_secret' => $secret,
            'role_map' => ['eng-architects' => 'designer'],
        ]);

        $redirect = $this->get('/auth/oidc/corporate/redirect');
        $redirect->assertRedirect();
        $location = (string) $redirect->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $qs);
        $state = (string) ($qs['state'] ?? '');
        $nonce = (string) ($qs['nonce'] ?? '');
        $this->assertNotSame('', $state);
        $this->assertNotSame('', $nonce);

        $idToken = $this->makeHs256Jwt([
            'iss' => 'https://idp.example.test',
            'aud' => 'studio-web',
            'sub' => 'sub-101',
            'email' => 'alice.designer@example.test',
            'name' => 'Alice Architect',
            'nonce' => $nonce,
            'jti' => 'jti-unique-001',
            'exp' => time() + 600,
            'roles' => ['eng-architects'],
        ], $secret);

        $cb = $this->post('/auth/oidc/corporate/callback', [
            'state' => $state,
            'id_token' => $idToken,
        ]);
        $cb->assertRedirect();
        $this->assertAuthenticated();
        $user = auth()->user()->fresh('roles');
        $this->assertSame('alice.designer@example.test', $user->email);
        $this->assertTrue($user->roles->contains('slug', 'designer'));

        // Replaying same token/jti with a fresh redirect state MUST fail.
        // Browser-flow contract (identity hardening): provider failure
        // returns to sign-in with a named error — never a bare 401/500 —
        // and no session is established (see SocialIdentityHardeningTest).
        auth()->logout();
        $redirect2 = $this->get('/auth/oidc/corporate/redirect');
        parse_str((string) parse_url((string) $redirect2->headers->get('Location'), PHP_URL_QUERY), $qs2);
        $replay = $this->makeHs256Jwt([
            'iss' => 'https://idp.example.test',
            'aud' => 'studio-web',
            'sub' => 'sub-101',
            'email' => 'alice.designer@example.test',
            'nonce' => $qs2['nonce'],
            'jti' => 'jti-unique-001',
            'exp' => time() + 600,
        ], $secret);
        $this->post('/auth/oidc/corporate/callback', [
            'state' => $qs2['state'],
            'id_token' => $replay,
        ])->assertRedirect(route('login'))
            ->assertSessionHasErrors(['social' => 'OIDC ID token replay detected.']);
        $this->assertGuest();

        // 2. Air-gapped on-prem IdP with offline discovery metadata JSON + RS256 JWKS (zero network)
        $res = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($res);
        openssl_pkey_export($res, $privPem);
        $details = openssl_pkey_get_details($res);

        $metaFile = $this->tempDir.'/onprem-discovery.json';
        file_put_contents($metaFile, json_encode([
            'issuer' => 'https://keycloak.airgap.local/realms/studio',
            'authorization_endpoint' => 'https://keycloak.airgap.local/realms/studio/auth',
            'jwks' => [
                'keys' => [[
                    'kty' => 'RSA',
                    'kid' => 'airgap-k1',
                    'n' => $this->b64Url((string) $details['rsa']['n']),
                    'e' => $this->b64Url((string) $details['rsa']['e']),
                ]],
            ],
        ]));

        config()->set('laraslice.auth.oidc.providers.airgap', [
            'enabled' => true,
            'air_gap' => true,
            'client_id' => 'studio-airgap',
            'metadata_path' => $metaFile,
            'role_claim' => 'groups',
        ]);

        $r3 = $this->get('/auth/oidc/airgap/redirect');
        $r3->assertRedirect();
        parse_str((string) parse_url((string) $r3->headers->get('Location'), PHP_URL_QUERY), $qs3);

        $head = $this->b64Url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => 'airgap-k1']));
        $body = $this->b64Url((string) json_encode([
            'iss' => 'https://keycloak.airgap.local/realms/studio',
            'aud' => 'studio-airgap',
            'sub' => 'sub-airgap-7',
            'email' => 'ops.airgap@example.test',
            'nonce' => $qs3['nonce'],
            'jti' => 'airgap-jti-77',
            'exp' => time() + 300,
            'groups' => ['auditor'],
        ]));
        openssl_sign($head.'.'.$body, $rsaSig, $privPem, OPENSSL_ALGO_SHA256);

        $this->post('/auth/oidc/airgap/callback', [
            'state' => $qs3['state'],
            'id_token' => $head.'.'.$body.'.'.$this->b64Url($rsaSig),
        ])->assertRedirect();

        $auditorUser = auth()->user()->fresh('roles');
        $this->assertTrue($auditorUser->roles->contains('slug', 'auditor'));
        $this->assertGreaterThanOrEqual(2, (int) DB::table('laraslice_audit_logs')->where('action', 'oidc.login')->count());
    }

    public function test_seven_role_rbac_matrix_and_d15_forbidden_abilities(): void
    {
        config()->set('laraslice.studio.team_mode', true);
        config()->set('laraslice.studio.enforced', true);

        $expectedRoles = ['viewer', 'designer', 'builder', 'approver', 'operator', 'sec-admin', 'auditor'];
        $this->assertSame($expectedRoles, StudioRbac::roles());

        // Check role separation across all 7 roles through StudioPermissions::allows
        $userWithRole = function (string $slug) {
            $u = $this->makeUser();
            $role = Role::firstOrCreate(['slug' => $slug], ['name' => $slug]);
            $u->roles()->attach($role->id);

            return $u->fresh('roles');
        };

        $viewer = $userWithRole('viewer');
        $this->assertTrue(StudioPermissions::allows($viewer, 'studio.access'));
        $this->assertFalse(StudioPermissions::allows($viewer, 'studio.create'));

        $designer = $userWithRole('designer');
        $this->assertTrue(StudioPermissions::allows($designer, 'studio.design'));
        $this->assertTrue(StudioPermissions::allows($designer, 'studio.blueprint'));
        $this->assertFalse(StudioPermissions::allows($designer, 'studio.migrate'));

        $builder = $userWithRole('builder');
        $this->assertTrue(StudioPermissions::allows($builder, 'studio.create'));
        $this->assertTrue(StudioPermissions::allows($builder, 'studio.migrate'));
        $this->assertFalse(StudioPermissions::allows($builder, 'studio.security.manage'));

        $approver = $userWithRole('approver');
        $this->assertTrue(StudioPermissions::allows($approver, 'studio.plan.approve'));
        $this->assertFalse(StudioPermissions::allows($approver, 'studio.create'));

        $operator = $userWithRole('operator');
        $this->assertTrue(StudioPermissions::allows($operator, 'studio.operate'));
        $this->assertTrue(StudioPermissions::allows($operator, 'studio.backup'));

        $secAdmin = $userWithRole('sec-admin');
        $this->assertTrue(StudioPermissions::allows($secAdmin, 'studio.security.manage'));
        $this->assertTrue(StudioPermissions::allows($secAdmin, 'studio.restore'));

        $auditor = $userWithRole('auditor');
        $this->assertTrue(StudioPermissions::allows($auditor, 'studio.audit.view'));
        $this->assertFalse(StudioPermissions::allows($auditor, 'studio.security.manage'));

        // D15 / D18: Permanently forbidden abilities are denied even to SuperAdmin
        $super = $this->makeSuperAdmin();
        foreach (StudioRbac::FORBIDDEN_ABILITIES as $forbidden) {
            $this->assertFalse(StudioPermissions::allows($super, $forbidden));
            $this->assertFalse(StudioPermissions::allows($operator, $forbidden));
        }
    }

    public function test_policy_as_code_blocks_runtime_weakening_and_verifies_codeowners(): void
    {
        $co = PolicyAsCode::verifyCodeowners();
        $this->assertTrue($co['ok'], 'Missing CODEOWNERS paths: '.implode(', ', $co['missing_paths']));

        foreach ([
            ['mfa_enforcement' => 'off'],
            ['mfa_enforcement' => 'optional'],
            ['allow_marketplace' => true],
            ['studio_promote_enabled' => true],
            ['min_pr_approvals' => 0],
            ['audit_chain_required' => false],
            ['fail_closed_tenancy' => false],
        ] as $weakOverride) {
            $caught = false;
            try {
                PolicyAsCode::assertRuntimeOverridesAllowed($weakOverride);
            } catch (PolicyViolationException) {
                $caught = true;
            }
            $this->assertTrue($caught, 'Expected PolicyViolationException for '.json_encode($weakOverride));
        }

        // HTTP endpoint rejects weakening MFA enforcement below committed floor
        $admin = $this->makeSuperAdmin();
        $resp = $this->actingAs($admin)->postJson('/admin/users/mfa/policy', [
            'mfa_enforcement' => 'off',
            'max_failed_attempts' => 5,
        ]);
        $resp->assertStatus(422)->assertJsonPath('control', 'mfa_enforcement');

        // Strengthening or meeting the floor ('all') succeeds
        $this->actingAs($admin)->post('/admin/users/mfa/policy', [
            'mfa_enforcement' => 'all',
            'max_failed_attempts' => 5,
        ])->assertRedirect();
    }
}
