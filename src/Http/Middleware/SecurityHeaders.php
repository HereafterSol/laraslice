<?php

namespace LaraSlice\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline security response headers for every web response (audit B14).
 *
 * Host apps get this by default: LaraSliceServiceProvider pushes it onto
 * the `web` middleware group unless `laraslice.security.enabled` is false.
 * Every value is read with a code default, so hosts running a stale
 * published `config/laraslice.php` (no `security` section at all) still
 * get the full default behaviour.
 *
 * Content-Security-Policy ships in Report-Only mode by default. The
 * BlatUI/Alpine stack evaluates inline expressions (`x-data`, `x-on`,
 * … — Alpine needs `'unsafe-eval'` for its expression compiler) and
 * uses inline styles throughout, so an enforcing CSP strict enough to
 * be meaningful would break the shipped UI today. Report-Only sends
 * the intended policy so violations surface in browser consoles /
 * reporting endpoints without breaking pages; set
 * `laraslice.security.csp.mode` to `enforce` once a host app has
 * cleared its violations (and tightened the allowances it no longer
 * needs). `off` sends no CSP header at all.
 *
 * X-Powered-By is stripped when present on the response. Note the
 * header is normally emitted by PHP itself (`expose_php`), outside
 * Laravel's control: this middleware removes it from the framework
 * response, and hosts that need it gone at the SAPI level should also
 * set `expose_php = Off` in php.ini — the framework never adds it.
 */
class SecurityHeaders
{
    /**
     * The default CSP directives, used when the host config does not
     * override them. The `'unsafe-inline'` / `'unsafe-eval'` allowances
     * on script/style are the minimum the Alpine + BlatUI stack needs;
     * they are named here plainly rather than hidden.
     *
     * @var array<string, list<string>>
     */
    private const DEFAULT_CSP_DIRECTIVES = [
        'default-src' => ["'self'"],
        'base-uri' => ["'self'"],
        'form-action' => ["'self'"],
        'frame-ancestors' => ["'self'"],
        'object-src' => ["'none'"],
        'img-src' => ["'self'", 'data:', 'blob:'],
        'media-src' => ["'self'", 'data:', 'blob:'],
        'font-src' => ["'self'", 'data:'],
        'style-src' => ["'self'", "'unsafe-inline'"],
        'script-src' => ["'self'", "'unsafe-inline'", "'unsafe-eval'"],
        'connect-src' => ["'self'"],
        'worker-src' => ["'self'", 'blob:'],
        'manifest-src' => ["'self'"],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Read at request time (not only at provider boot) so the flag
        // reliably disables the headers even where config is set after
        // the provider has booted.
        if (! config('laraslice.security.enabled', true)) {
            return $response;
        }

        $headers = $response->headers;

        // Never leak the framework/PHP banner from a LaraSlice response.
        if (config('laraslice.security.remove_powered_by', true)) {
            $headers->remove('X-Powered-By');
        }

        // HSTS is only meaningful — and only sent — over HTTPS; sending
        // it on a plain-HTTP response is ignored by browsers and would
        // be wrong to emit for local/dev HTTP installs.
        if ($request->isSecure() && config('laraslice.security.hsts.enabled', true) && ! $headers->has('Strict-Transport-Security')) {
            $hsts = 'max-age='.(int) config('laraslice.security.hsts.max_age', 31536000);

            if (config('laraslice.security.hsts.include_subdomains', true)) {
                $hsts .= '; includeSubDomains';
            }

            if (config('laraslice.security.hsts.preload', false)) {
                $hsts .= '; preload';
            }

            $headers->set('Strict-Transport-Security', $hsts);
        }

        if (! $headers->has('X-Content-Type-Options')) {
            $headers->set('X-Content-Type-Options', (string) config('laraslice.security.content_type_options', 'nosniff'));
        }

        // Legacy clickjacking defence alongside CSP frame-ancestors.
        if (! $headers->has('X-Frame-Options')) {
            $headers->set('X-Frame-Options', (string) config('laraslice.security.frame_options', 'SAMEORIGIN'));
        }

        if (! $headers->has('Referrer-Policy')) {
            $headers->set('Referrer-Policy', (string) config('laraslice.security.referrer_policy', 'strict-origin-when-cross-origin'));
        }

        $this->applyContentSecurityPolicy($response);

        return $response;
    }

    private function applyContentSecurityPolicy(Response $response): void
    {
        $mode = strtolower((string) config('laraslice.security.csp.mode', 'report-only'));

        if ($mode === 'off' || $mode === 'none') {
            return;
        }

        $header = $mode === 'enforce' || $mode === 'enforcing'
            ? 'Content-Security-Policy'
            : 'Content-Security-Policy-Report-Only';

        // Respect a CSP the host app / another middleware already set.
        if ($response->headers->has('Content-Security-Policy') || $response->headers->has('Content-Security-Policy-Report-Only')) {
            return;
        }

        $policy = $this->buildPolicy();

        if ($policy === '') {
            return;
        }

        $reportUri = (string) config('laraslice.security.csp.report_uri', '');
        if ($reportUri !== '') {
            $policy .= '; report-uri '.$reportUri;
        }

        $response->headers->set($header, $policy);
    }

    private function buildPolicy(): string
    {
        // A full policy string in config wins over the directive map.
        $explicit = config('laraslice.security.csp.policy');
        if (is_string($explicit) && trim($explicit) !== '') {
            return trim($explicit);
        }

        $configured = config('laraslice.security.csp.directives');
        $directives = is_array($configured) && $configured !== [] ? $configured : self::DEFAULT_CSP_DIRECTIVES;

        $parts = [];

        foreach ($directives as $name => $values) {
            if ($values === null) {
                continue;
            }

            $values = is_array($values) ? $values : [$values];
            $values = array_values(array_filter(array_map(static fn ($value) => trim((string) $value), $values), static fn (string $value) => $value !== ''));

            if ($values !== []) {
                $parts[] = $name.' '.implode(' ', $values);
            }
        }

        return implode('; ', $parts);
    }
}
