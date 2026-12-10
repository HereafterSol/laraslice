<?php

namespace LaraSlice\Tests\Feature\Security;

use Illuminate\Support\Facades\Route;
use LaraSlice\Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_login_page_renders_with_the_baseline_security_headers(): void
    {
        $response = $this->get('/login');

        // The page still renders normally with the headers applied.
        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeaderMissing('X-Powered-By');

        // Default CSP mode is Report-Only: the policy is sent, but not enforced.
        $response->assertHeaderMissing('Content-Security-Policy');
        $csp = $response->headers->get('Content-Security-Policy-Report-Only');
        $this->assertNotNull($csp, 'Expected a Content-Security-Policy-Report-Only header.');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        // The allowances the Alpine/BlatUI stack genuinely needs, named in the policy.
        $this->assertStringContainsString("script-src 'self' 'unsafe-inline' 'unsafe-eval'", $csp);
        $this->assertStringContainsString("style-src 'self' 'unsafe-inline'", $csp);
    }

    public function test_hsts_is_absent_on_plain_http_and_present_on_https(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertHeaderMissing('Strict-Transport-Security');

        $secure = $this->call('GET', 'https://localhost/login');

        $secure->assertOk();
        $hsts = $secure->headers->get('Strict-Transport-Security');
        $this->assertNotNull($hsts, 'Expected HSTS on a secure request.');
        $this->assertStringContainsString('max-age=31536000', $hsts);
        $this->assertStringContainsString('includeSubDomains', $hsts);
    }

    public function test_disabling_the_config_flag_removes_the_headers(): void
    {
        config(['laraslice.security.enabled' => false]);

        $response = $this->get('/login');

        $response->assertOk();
        $response->assertHeaderMissing('X-Content-Type-Options');
        $response->assertHeaderMissing('X-Frame-Options');
        $response->assertHeaderMissing('Referrer-Policy');
        $response->assertHeaderMissing('Content-Security-Policy-Report-Only');
        $response->assertHeaderMissing('Content-Security-Policy');
    }

    public function test_csp_mode_can_be_switched_to_enforcing(): void
    {
        config(['laraslice.security.csp.mode' => 'enforce']);

        $response = $this->get('/login');

        $response->assertOk();
        $response->assertHeaderMissing('Content-Security-Policy-Report-Only');
        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertNotNull($csp, 'Expected an enforcing Content-Security-Policy header.');
        $this->assertStringContainsString("default-src 'self'", $csp);
    }

    public function test_csp_mode_off_sends_no_csp_header_but_keeps_the_other_headers(): void
    {
        config(['laraslice.security.csp.mode' => 'off']);

        $response = $this->get('/login');

        $response->assertOk();
        $response->assertHeaderMissing('Content-Security-Policy');
        $response->assertHeaderMissing('Content-Security-Policy-Report-Only');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_x_powered_by_set_by_a_controller_is_stripped(): void
    {
        Route::middleware('web')->get('/_security-headers-probe', function () {
            return response('ok')->header('X-Powered-By', 'PHP/8.3');
        });

        $response = $this->get('/_security-headers-probe');

        $response->assertOk();
        $response->assertHeaderMissing('X-Powered-By');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
