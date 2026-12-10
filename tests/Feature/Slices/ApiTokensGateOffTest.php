<?php

namespace LaraSlice\Tests\Feature\Slices;

use Illuminate\Support\Facades\Route;
use LaraSlice\Slices\ApiTokens\Services\ApiTokensGate;
use LaraSlice\Tests\TestCase;

/**
 * API Tokens slice, gate OFF (the shipped default): the
 * management surface is inert — no routes are registered — while
 * login issuance and Sanctum authentication (which predate the
 * slice and are not gated) keep working unchanged.
 */
class ApiTokensGateOffTest extends TestCase
{
    public function test_gate_off_registers_no_slice_routes(): void
    {
        $this->assertFalse(ApiTokensGate::enabled());
        $this->assertFalse(Route::has('api.apitokens.index'));
        $this->assertFalse(Route::has('apitokens.index'));

        $user = $this->makeUser(['email' => 'off@example.test']);
        $this->actingAs($user)->get('/admin/api-tokens')->assertNotFound();

        $bearer = $this->postJson('/api/auth/login', [
            'email' => 'off@example.test',
            'password' => 'correct-horse-battery',
        ])->assertOk()->json('data.token');

        $this->getJson('/api/apitokens', ['Authorization' => 'Bearer '.$bearer])->assertNotFound();
    }

    public function test_login_issued_tokens_still_authenticate_with_gate_off(): void
    {
        Route::middleware(['auth:sanctum'])->get('/api/apitokens-probe-off', function () {
            return response()->json(['user_id' => auth()->id()]);
        });

        $this->makeUser(['email' => 'off2@example.test']);
        $bearer = $this->postJson('/api/auth/login', [
            'email' => 'off2@example.test',
            'password' => 'correct-horse-battery',
        ])->assertOk()->json('data.token');

        $this->getJson('/api/apitokens-probe-off', ['Authorization' => 'Bearer '.$bearer])->assertOk();
    }
}
