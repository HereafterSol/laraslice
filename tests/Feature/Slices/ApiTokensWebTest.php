<?php

namespace LaraSlice\Tests\Feature\Slices;

use LaraSlice\Slices\ApiTokens\Models\ApiPersonalAccessToken;
use LaraSlice\Tests\TestCase;

/**
 * API Tokens — GitHub PAT-pattern web surface (UI rebuild S6):
 * scope checkbox picker, expiry presets, one-time reveal panel.
 */
class ApiTokensWebTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('laraslice.apitokens.enabled', true);
    }

    public function test_issue_with_scope_picker_and_expiry_preset_reveals_once(): void
    {
        $user = $this->makeUser(['email' => 'pat@example.test']);
        $response = $this->actingAs($user)->post('/admin/api-tokens', [
            'label' => 'ci-runner',
            'scopes' => ['api.access'],
            'expiry_preset' => '7d',
        ]);
        $response->assertRedirect('/admin/api-tokens');
        $plain = session('plain_token');
        $this->assertNotEmpty($plain);

        $token = ApiPersonalAccessToken::where('name', 'ci-runner')->first();
        $this->assertNotNull($token);
        $this->assertSame(['api.access'], array_values((array) $token->abilities));
        $this->assertNotNull($token->expires_at);
        $this->assertEqualsWithDelta(7 * 24 * 60, now()->diffInMinutes($token->expires_at), 2);

        // The reveal panel renders on the next page load only.
        $this->actingAs($user)->get('/admin/api-tokens')->assertOk()
            ->assertSee($plain)->assertSee('Copy')->assertSee('Active');
        $this->actingAs($user)->get('/admin/api-tokens')->assertOk()
            ->assertDontSee($plain);
    }

    public function test_never_preset_issues_non_expiring_token(): void
    {
        $user = $this->makeUser(['email' => 'pat2@example.test']);
        $this->actingAs($user)->post('/admin/api-tokens', [
            'label' => 'forever', 'expiry_preset' => 'never',
        ])->assertRedirect('/admin/api-tokens');
        $token = ApiPersonalAccessToken::where('name', 'forever')->first();
        $this->assertNotNull($token);
        $this->assertNull($token->expires_at);
    }
}
