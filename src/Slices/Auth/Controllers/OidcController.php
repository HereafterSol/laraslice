<?php

declare(strict_types=1);

namespace LaraSlice\Slices\Auth\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use LaraSlice\Slices\Auth\Services\OidcSsoService;

/**
 * OIDC SSO Controller (supports both cloud/client IdPs and air-gapped on-prem IdPs).
 */
class OidcController extends Controller
{
    public function redirect(Request $request, string $provider): RedirectResponse
    {
        try {
            $authReq = OidcSsoService::buildAuthorizationRequest($provider);
        } catch (\Throwable $e) {
            abort(422, $e->getMessage());
        }

        $request->session()->put("oidc_state_{$provider}", $authReq['state']);
        $request->session()->put("oidc_nonce_{$provider}", $authReq['nonce']);

        return redirect()->away($authReq['url']);
    }

    public function callback(Request $request, string $provider): RedirectResponse|Response
    {
        $expectedState = (string) $request->session()->pull("oidc_state_{$provider}", '');
        $expectedNonce = (string) $request->session()->pull("oidc_nonce_{$provider}", '');
        $state = (string) $request->input('state', '');

        if ($expectedState === '' || $state === '' || ! hash_equals($expectedState, $state)) {
            abort(403, 'Invalid or expired OIDC state parameter.');
        }

        $idToken = (string) $request->input('id_token', '');
        if ($idToken === '' && $request->filled('code')) {
            $cfg = OidcSsoService::providerConfig($provider);
            $tokenEndpoint = (string) ($cfg['token_endpoint'] ?? '');
            if ($tokenEndpoint === '') {
                abort(422, 'OIDC authorization code exchange requires token_endpoint or direct id_token assertion.');
            }
            $resp = Http::asForm()->post($tokenEndpoint, [
                'grant_type' => 'authorization_code',
                'code' => (string) $request->input('code'),
                'client_id' => (string) ($cfg['client_id'] ?? ''),
                'client_secret' => (string) ($cfg['client_secret'] ?? ''),
                'redirect_uri' => (string) ($cfg['redirect_uri'] ?? url("/auth/oidc/{$provider}/callback")),
            ]);
            if (! $resp->successful()) {
                abort(401, 'OIDC token exchange failed.');
            }
            $idToken = (string) ($resp->json('id_token') ?? '');
        }

        if ($idToken === '') {
            abort(401, 'Missing OIDC ID token.');
        }

        try {
            $claims = OidcSsoService::verifyIdToken($provider, $idToken, $expectedNonce !== '' ? $expectedNonce : null);
            $user = OidcSsoService::provisionOrFindUser($provider, $claims);
        } catch (\Throwable $e) {
            abort(401, $e->getMessage());
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(url('/laraslice/studio'));
    }
}
