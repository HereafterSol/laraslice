<?php

namespace LaraSlice\Tests\Feature\Slices;

use Illuminate\Support\Facades\Http;
use LaraSlice\Slices\Settings\Models\Setting;
use LaraSlice\Slices\Webhooks\Services\SsrfValidator;
use LaraSlice\Slices\Webhooks\Services\WebhookService;
use LaraSlice\Slices\Webhooks\Services\WebhookSettings;
use LaraSlice\Tests\TestCase;

/**
 * Webhooks operational settings (UI rebuild S3 remainder):
 * the retry backoff is super-admin tunable from the Settings
 * workspace, within declared ceilings, on the Media pattern.
 */
class WebhookSettingsTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('laraslice.webhooks.enabled', true);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(SsrfValidator::class, new SsrfValidator(static fn (string $host): array => filter_var($host, FILTER_VALIDATE_IP) ? [$host] : ['93.184.216.34']));
    }

    public function test_default_backoff_is_the_declared_schedule(): void
    {
        $this->assertSame([60, 300, 1500], WebhookSettings::backoff());
    }

    public function test_admin_override_applies_and_is_clamped_and_sorted(): void
    {
        Setting::set('webhooks.backoff_first_seconds', '900', 'Webhooks');
        Setting::set('webhooks.backoff_second_seconds', '30', 'Webhooks');
        Setting::set('webhooks.backoff_third_seconds', '999999999', 'Webhooks');
        // 30 < 900 after sorting; the huge third step clamps to the 24h ceiling.
        $this->assertSame([30, 900, 86400], WebhookSettings::backoff());
    }

    public function test_override_drives_the_next_attempt_time(): void
    {
        Setting::set('webhooks.backoff_first_seconds', '42', 'Webhooks');
        $editor = $this->makeUserWithPermissions(['webhooks.view', 'webhooks.edit']);
        $service = app(WebhookService::class);
        $service->register($editor, 'https://hooks.example.com/in', ['user.created'], 'whsec_test_123', $editor);
        Http::fake(['*' => Http::response('err', 500)]);
        $delivery = $service->dispatch('user.created', '{"id":1}', $editor, 'evt-backoff')[0];
        $service->attempt($delivery);
        $delivery->refresh();
        $this->assertNotNull($delivery->next_attempt_at);
        $this->assertEqualsWithDelta(42, now()->diffInSeconds($delivery->next_attempt_at), 3);
    }
}
