<?php

declare(strict_types=1);

namespace LaraSlice\Slices\Auth\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use LaraSlice\Slices\Auth\Services\OidcSsoService;

/**
 * OIDC / social sign-in controller (cloud IdPs, Google, air-gapped IdPs).
 * Identity hardening (§7.19): provider failure returns to sign-in with a
 * named error (never bare 500); linked login honours confirmed 2FA.
 */
class OidcController extends Controller
{
    private function fail(string $message): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['social' => $message]);
    }

    public function redirect(Request $request, string $provider): RedirectResponse
    {
        try {
            $authReq = OidcSsoService::buildAuthorizationRequest($provider);
        } catch (\Throwable $e) {
            return $this->fail('Social sign-in is not available right now.');
        }

        $request->session()->put("oidc_state_{$provider}", $authReq['state']);
        $request->session()->put("oidc_nonce_{$provider}", $authReq['nonce']);

        return redirect()->away($authReq['url']);
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        if ($request->filled('error')) {
            return $this->fail('Social sign-in was cancelled or refused by the provider.');
        }

        $expectedState = (string) $request->session()->pull("oidc_state_{$provider}", '');
        $expectedNonce = (string) $request->session()->pull("oidc_nonce_{$provider}", '');
        $state = (string) $request->input('state', '');

        if ($expectedState === '' || $state === '' || ! hash_equals($expectedState, $state)) {
            return $this->fail('Social sign-in session expired. Please try again.');
        }

        try {
            $idToken = (string) $request->input('id_token', '');
            if ($idToken === '' && $request->filled('code')) {
                $cfg = OidcSsoService::providerConfig($provider);
                $tokenEndpoint = (string) ($cfg['token_endpoint'] ?? '');
                if ($tokenEndpoint === '') {
                    return $this->fail('Social sign-in is not fully configured.');
                }
                $resp = Http::asForm()->post($tokenEndpoint, [
                    'grant_type' => 'authorization_code',
                    'code' => (string) $request->input('code'),
                    'client_id' => (string) ($cfg['client_id'] ?? ''),
                    'client_secret' => (string) ($cfg['client_secret'] ?? ''),
                    'redirect_uri' => (string) ($cfg['redirect_uri'] ?? url("/auth/oidc/{$provider}/callback")),
                ]);
                if (! $resp->successful()) {
                    return $this->fail('Social sign-in provider could not complete the exchange.');
                }
                $idToken = (string) ($resp->json('id_token') ?? '');
            }

            if ($idToken === '') {
                return $this->fail('Social sign-in did not return an identity token.');
            }

            $claims = OidcSsoService::verifyIdToken($provider, $idToken, $expectedNonce !== '' ? $expectedNonce : null);
            $user = OidcSsoService::provisionOrFindUser($provider, $claims);
        } catch (\Throwable $e) {
            return $this->fail($e->getMessage());
        }

        // Linked login honours 2FA: confirmed TOTP => MFA challenge,
        // exactly as password login. Federation is not an MFA bypass.
        $hasTotp = in_array($user->mfa_channel ?? null, ['totp', 'both'], true)
            && ! empty($user->mfa_confirmed_at) && ! empty($user->mfa_secret);
        if (config('laraslice.auth.mfa_enabled', true) && $hasTotp) {
            $request->session()->put('mfa_pending_user_id', $user->id);
            $request->session()->put('mfa_pending_at', now()->timestamp);

            return redirect()->route('login.mfa.challenge');
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(url(config('laraslice.auth.home_url') ?: '/laraslice/studio'));
    }
}
