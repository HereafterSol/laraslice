<?php

namespace LaraSlice\Tests\Feature;

use LaraSlice\Slices\Auth\Services\OidcSsoService;
use LaraSlice\Slices\Users\Models\User;
use LaraSlice\Tests\TestCase;
use RuntimeException;

/** Identity hardening (§7.19): unverified email, toggles, graceful failure. */
class SocialIdentityHardeningTest extends TestCase
{
    public function test_unverified_federated_email_is_never_stored(): void
    {
        config(['laraslice.auth.oidc.providers.test' => ['enabled' => true]]);
        try {
            OidcSsoService::provisionOrFindUser('test', [
                'email' => 'unverified@example.org', 'email_verified' => false, 'sub' => '123',
            ]);
            $this->fail('Expected rejection');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('not verified', $e->getMessage());
        }
        $this->assertDatabaseMissing('users', ['email' => 'unverified@example.org']);
    }

    public function test_google_social_requires_both_toggles(): void
    {
        config(['laraslice.auth.social.enabled' => false,
            'laraslice.auth.social.providers.google.enabled' => true]);
        $this->expectException(RuntimeException::class);
        OidcSsoService::providerConfig('google');
    }

    public function test_google_social_config_resolves_when_enabled(): void
    {
        config(['laraslice.auth.social.enabled' => true,
            'laraslice.auth.social.providers.google.enabled' => true,
            'laraslice.auth.social.providers.google.client_id' => 'test-client']);
        $cfg = OidcSsoService::providerConfig('google');
        $this->assertSame('https://accounts.google.com', $cfg['issuer']);
    }

    public function test_provider_failure_returns_to_sign_in_not_500(): void
    {
        $this->get('/auth/oidc/google/callback?error=access_denied')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('social');
    }

    public function test_anonymous_is_denied_by_default(): void
    {
        $this->get('/laraslice/studio')->assertRedirect(route('login'));
    }
}
