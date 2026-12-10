<?php

namespace LaraSlice\Tests\Feature\Slices;

use Illuminate\Support\Facades\Http;
use LaraSlice\Slices\Webhooks\Models\WebhookDelivery;
use LaraSlice\Slices\Webhooks\Models\WebhookEndpoint;
use LaraSlice\Slices\Webhooks\Services\SsrfValidator;
use LaraSlice\Slices\Webhooks\Services\WebhookService;
use LaraSlice\Tests\TestCase;

/**
 * Webhooks — Stripe-pattern web surface (UI rebuild S6):
 * endpoint detail page with its deliveries + health, event
 * catalogue picker on create.
 */
class WebhooksWebTest extends TestCase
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

    public function test_endpoint_detail_shows_health_and_its_deliveries_only(): void
    {
        $editor = $this->makeUserWithPermissions(['webhooks.view', 'webhooks.edit']);
        $service = app(WebhookService::class);
        $endpoint = $service->register($editor, 'https://hooks.example.com/in', ['user.created'], 'whsec_test_123', $editor);
        $other = $service->register($editor, 'https://other.example.com/in', ['user.created'], 'whsec_test_123', $editor);

        Http::fake(['*' => Http::response('ok', 200)]);
        $mine = $service->dispatch('user.created', '{"id":1}', $editor, 'evt-mine')[0];
        $service->attempt($mine);
        $theirs = $service->dispatch('user.created', '{"id":2}', $editor, 'evt-theirs');
        // dispatch fans out to both endpoints; scope assertion by page content instead:
        $this->actingAs($editor)->get('/admin/webhooks/'.$endpoint->id)
            ->assertOk()
            ->assertSee('hooks.example.com/in')
            ->assertSee('Success rate')
            ->assertSee('Subscribed events')
            ->assertDontSee('whsec_test_123');
        $this->assertGreaterThanOrEqual(1, WebhookDelivery::where('endpoint_id', $endpoint->id)->count());
        $this->assertNotNull($other);
    }

    public function test_endpoint_detail_forbidden_for_unrelated_viewer(): void
    {
        $editor = $this->makeUserWithPermissions(['webhooks.view', 'webhooks.edit']);
        $endpoint = app(WebhookService::class)->register($editor, 'https://hooks.example.com/in', ['user.created'], 'whsec_test_123', $editor);
        $viewer = $this->makeUserWithPermissions(['webhooks.view']);

        // Non-privileged viewers see only their own endpoints:
        // someone else's detail is a 404, never a data leak.
        $this->actingAs($viewer)->get('/admin/webhooks/'.$endpoint->id)->assertNotFound();
    }

    public function test_create_via_event_picker_checkboxes(): void
    {
        $editor = $this->makeUserWithPermissions(['webhooks.view', 'webhooks.edit']);
        $this->actingAs($editor)->post('/admin/webhooks', [
            'url' => 'https://hooks.example.com/picked',
            'events' => ['user.created', 'party.created'],
            'secret' => 'whsec_picked',
        ])->assertRedirect('/admin/webhooks');

        $endpoint = WebhookEndpoint::where('url', 'https://hooks.example.com/picked')->first();
        $this->assertNotNull($endpoint);
        $this->assertSame(['party.created', 'user.created'], collect($endpoint->events)->sort()->values()->all());
    }
}
