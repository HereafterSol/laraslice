<?php

namespace LaraSlice\Tests\Feature\Security;

use Illuminate\Support\Facades\Hash;
use LaraSlice\Slices\Auth\Services\AuthSliceService;
use LaraSlice\Slices\Auth\Services\LoginAttemptService;
use LaraSlice\Slices\Users\Models\User;
use LaraSlice\Tests\TestCase;

/**
 * Audit V7/B10: API registration must not enumerate registered
 * addresses, and new accounts stay pending until the emailed
 * verification code is redeemed.
 */
class ApiRegistrationVerificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['laraslice.auth.api_registration' => true]);
        // Registration mails the code; the array mailer keeps that in-process.
        config(['mail.default' => 'array']);
    }

    private function registerPayload(string $email, string $password = 'fresh-password-1'): array
    {
        return [
            'name' => 'New Person',
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $password,
        ];
    }

    public function test_registering_an_existing_email_matches_fresh_response_and_preserves_the_account(): void
    {
        $existing = $this->makeUser(['email' => 'taken@example.test', 'name' => 'Original Owner']);
        $originalHash = $existing->password;

        $fresh = $this->postJson('/api/auth/register', $this->registerPayload('brand-new@example.test'));
        $duplicate = $this->postJson('/api/auth/register', $this->registerPayload('taken@example.test', 'attacker-password-9'));

        $fresh->assertStatus(202);
        $duplicate->assertStatus(202);
        $this->assertSame(
            $fresh->getContent(),
            $duplicate->getContent(),
            'registration responses must be byte-identical for new and existing addresses'
        );
        $this->assertStringNotContainsString('token', (string) $fresh->getContent());

        $after = $existing->fresh();
        $this->assertSame($originalHash, $after->password, 'existing password must not be overwritten');
        $this->assertTrue(Hash::check('correct-horse-battery', $after->password));
        $this->assertFalse(Hash::check('attacker-password-9', $after->password));
        $this->assertSame('Original Owner', $after->name);
        $this->assertSame('active', $after->status);
        $this->assertSame(1, User::where('email', 'taken@example.test')->count());
    }

    public function test_fresh_registration_cannot_login_before_verification(): void
    {
        $this->postJson('/api/auth/register', $this->registerPayload('pending@example.test'))
            ->assertStatus(202);

        $user = User::where('email', 'pending@example.test')->firstOrFail();
        $this->assertSame('pending', $user->status);
        $this->assertNull($user->email_verified_at);

        $pendingLogin = $this->postJson('/api/auth/login', [
            'email' => 'pending@example.test',
            'password' => 'fresh-password-1',
        ]);
        $unknownLogin = $this->postJson('/api/auth/login', [
            'email' => 'nobody@example.test',
            'password' => 'fresh-password-1',
        ]);

        $pendingLogin->assertStatus(422)
            ->assertJsonValidationErrors(['email' => LoginAttemptService::GENERIC_ERROR]);
        $this->assertSame(
            $unknownLogin->getContent(),
            $pendingLogin->getContent(),
            'an unverified account must be indistinguishable from an unknown account at login'
        );
    }

    public function test_verify_email_wrong_code_fails_correct_code_activates_and_login_succeeds(): void
    {
        $this->postJson('/api/auth/register', $this->registerPayload('verify-me@example.test'))
            ->assertStatus(202);
        $user = User::where('email', 'verify-me@example.test')->firstOrFail();

        // Re-issue through the service to obtain the plain code once,
        // exactly as the mailed code would be read by the registrant.
        $code = app(AuthSliceService::class)->issueEmailVerificationCode($user);
        $wrong = $code === '000000' ? '000001' : '000000';

        $this->postJson('/api/auth/verify-email', ['email' => 'verify-me@example.test', 'code' => $wrong])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['code' => AuthSliceService::VERIFICATION_ERROR]);
        $this->assertSame('pending', $user->fresh()->status);

        $this->postJson('/api/auth/verify-email', ['email' => 'verify-me@example.test', 'code' => $code])
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        $verified = $user->fresh();
        $this->assertSame('active', $verified->status);
        $this->assertNotNull($verified->email_verified_at);

        // Codes are single-use.
        $this->postJson('/api/auth/verify-email', ['email' => 'verify-me@example.test', 'code' => $code])
            ->assertStatus(422);

        $this->postJson('/api/auth/login', [
            'email' => 'verify-me@example.test',
            'password' => 'fresh-password-1',
        ])->assertOk()->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['token']]);
    }

    public function test_verify_email_is_not_found_when_api_registration_is_disabled(): void
    {
        config(['laraslice.auth.api_registration' => false]);

        $this->postJson('/api/auth/verify-email', ['email' => 'x@example.test', 'code' => '123456'])
            ->assertNotFound();
        $this->postJson('/api/auth/register', $this->registerPayload('x@example.test'))
            ->assertNotFound();

        $this->assertDatabaseMissing('users', ['email' => 'x@example.test']);
    }
}
