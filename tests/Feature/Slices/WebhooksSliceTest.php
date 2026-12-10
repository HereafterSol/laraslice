<?php

namespace LaraSlice\Tests\Feature\Slices;

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use LaraSlice\Slices\ApiTokens\Services\ApiTokenService;
use LaraSlice\Slices\Webhooks\Exceptions\WebhookException;
use LaraSlice\Slices\Webhooks\Models\WebhookDelivery;
use LaraSlice\Slices\Webhooks\Models\WebhookEndpoint;
use LaraSlice\Slices\Webhooks\Services\SsrfValidator;
use LaraSlice\Slices\Webhooks\Services\WebhookDispatcher;
use LaraSlice\Slices\Webhooks\Services\WebhookService;
use LaraSlice\Slices\Webhooks\Services\WebhookSigner;
use LaraSlice\Tests\TestCase;

/**
 * Framework Webhooks slice (SliceContract declaration 0.1.0),
 * gate ON. All HTTP is faked and DNS is stubbed — no real network.
 */
class WebhooksSliceTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('laraslice.webhooks.enabled', true);
    }

    protected function setUp(): void
    {
        parent::setUp();
        // DNS stub: every host resolves to a public address.
        $this->app->instance(SsrfValidator::class, new SsrfValidator(static fn (string $host): array => filter_var($host, FILTER_VALIDATE_IP) ? [$host] : ['93.184.216.34']));
    }

    private function service(): WebhookService
    {
        return app(WebhookService::class);
    }

    private function registerEndpoint($user, string $url = 'https://hooks.example.com/in', array $events = ['user.created']): WebhookEndpoint
    {
        return $this->service()->register($user, $url, $events, 'whsec_test_123', $user);
    }

    public function test_gate_on_registers_the_slice_routes(): void
    {
        $this->assertTrue(Route::has('webhooks.index'));
        $this->assertTrue(Route::has('webhooks.store'));
        $this->assertTrue(Route::has('webhooks.redrive'));
        $this->assertTrue(Route::has('api.webhooks.index'));
        $this->assertTrue(Route::has('api.webhooks.deliveries'));
    }

    public function test_registration_stores_hash_and_encrypted_secret_never_plaintext(): void
    {
        $user = $this->makeUser();
        $endpoint = $this->registerEndpoint($user);

        $this->assertSame(hash('sha256', 'whsec_test_123'), $endpoint->secret_hash);
        $row = DB::table('webhook_endpoints')->first();
        $this->assertStringNotContainsString('whsec_test_123', $row->secret_encrypted);
        $this->assertStringNotContainsString('whsec_test_123', $row->secret_hash);
        $this->assertSame('principal:'.$user->id, $row->created_by);
        $this->assertSame('active', $row->status);
    }

    public function test_registration_rejects_private_url_and_unknown_event(): void
    {
        $user = $this->makeUser();
        try {
            $this->service()->register($user, 'https://192.168.1.5/hook', ['user.created'], 's3cret', $user);
            $this->fail('expected ssrf_rejected');
        } catch (WebhookException $e) {
            $this->assertSame('webhooks.ssrf_rejected', $e->errorCode);
        }
        try {
            $this->service()->register($user, 'https://hooks.example.com/in', ['nope.event'], 's3cret', $user);
            $this->fail('expected unknown_event');
        } catch (WebhookException $e) {
            $this->assertSame('webhooks.unknown_event', $e->errorCode);
        }
        $this->assertSame(0, WebhookEndpoint::count());
    }

    public function test_dispatch_and_successful_attempt_delivers_with_signature_headers(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $user = $this->makeUser();
        $this->registerEndpoint($user);

        $deliveries = $this->service()->dispatch('user.created', '{"id":1}', $user, 'evt-1');
        $this->assertCount(1, $deliveries);
        $delivery = $deliveries[0];
        $this->assertSame('pending', $delivery->status);
        $expectedSig = WebhookSigner::sign('whsec_test_123', (int) $delivery->signature_timestamp, '{"id":1}');
        $this->assertSame($expectedSig, $delivery->signature);

        $this->service()->attempt($delivery);
        $delivery->refresh();
        $this->assertSame('delivered', $delivery->status);
        $this->assertSame(200, $delivery->response_code);

        Http::assertSent(static fn (HttpRequest $req) => $req->hasHeader('X-Laraslice-Signature', $expectedSig)
            && $req->hasHeader('X-Laraslice-Timestamp', (string) $delivery->signature_timestamp));
    }

    public function test_failed_attempt_schedules_backoff_60s_then_300s(): void
    {
        Http::fake(['*' => Http::response('err', 500)]);
        $user = $this->makeUser();
        $this->registerEndpoint($user);
        $delivery = $this->service()->dispatch('user.created', '{"id":1}', $user, 'evt-1')[0];

        $before = now();
        $this->service()->attempt($delivery);
        $delivery->refresh();
        $this->assertSame('pending', $delivery->status);
        $this->assertSame(1, $delivery->attempts);
        $this->assertEqualsWithDelta($before->copy()->addSeconds(60)->getTimestamp(), $delivery->next_attempt_at->getTimestamp(), 5);

        $this->service()->attempt($delivery);
        $delivery->refresh();
        $this->assertSame(2, $delivery->attempts);
        $this->assertEqualsWithDelta($before->copy()->addSeconds(300)->getTimestamp(), $delivery->next_attempt_at->getTimestamp(), 5);
    }

    public function test_dead_letter_after_max_attempts_and_redrive(): void
    {
        config()->set('laraslice.webhooks.max_attempts', 2);
        Http::fake(['*' => Http::response('err', 500)]);
        $user = $this->makeUser();
        $this->registerEndpoint($user);
        $delivery = $this->service()->dispatch('user.created', '{"id":1}', $user, 'evt-1')[0];

        $this->service()->attempt($delivery);
        $this->service()->attempt($delivery->refresh());
        $delivery->refresh();
        $this->assertSame('dead', $delivery->status);
        $this->assertSame(2, $delivery->attempts);
        $this->assertNull($delivery->next_attempt_at);
        $this->assertTrue(DB::table('laraslice_audit_logs')->where('action', 'webhooks.delivery_dead')->exists());

        $this->service()->redrive($delivery, $user);
        $delivery->refresh();
        $this->assertSame('pending', $delivery->status);
        $this->assertSame(0, $delivery->attempts);
        $this->assertSame(2, (int) $delivery->revision);
    }

    public function test_idempotent_dispatch_creates_one_delivery_per_endpoint(): void
    {
        $user = $this->makeUser();
        $this->registerEndpoint($user);

        $first = $this->service()->dispatch('user.created', '{"id":1}', $user, 'evt-9');
        $second = $this->service()->dispatch('user.created', '{"id":1}', $user, 'evt-9');
        $this->assertSame($first[0]->id, $second[0]->id);
        $this->assertSame(1, WebhookDelivery::count());

        try {
            $this->service()->dispatch('user.created', '{"id":2}', $user, 'evt-9');
            $this->fail('expected idempotency_conflict');
        } catch (WebhookException $e) {
            $this->assertSame('webhooks.idempotency_conflict', $e->errorCode);
        }
        $this->assertSame(1, WebhookDelivery::count());
    }

    public function test_disabled_endpoint_receives_no_deliveries(): void
    {
        $user = $this->makeUser();
        $endpoint = $this->registerEndpoint($user);
        $this->service()->disable($endpoint, $user);
        $this->assertSame([], $this->service()->dispatch('user.created', '{"id":1}', $user, 'evt-1'));
        $this->assertSame(0, WebhookDelivery::count());
    }

    public function test_apitokens_issue_dispatches_a_real_delivery(): void
    {
        $user = $this->makeUser();
        $this->registerEndpoint($user, 'https://hooks.example.com/in', ['apitokens.token_issued']);

        app(ApiTokenService::class)->issue($user, 'wired');

        $this->assertSame(1, WebhookDelivery::count());
        $delivery = WebhookDelivery::first();
        $this->assertSame('apitokens.token_issued', $delivery->event);
        $this->assertStringContainsString('wired', $delivery->payload);
    }

    public function test_view_only_user_gets_403_on_every_mutation_and_db_is_unchanged(): void
    {
        $editor = $this->makeUserWithPermissions(['webhooks.view', 'webhooks.edit']);
        $endpoint = $this->registerEndpoint($editor);
        $viewer = $this->makeUserWithPermissions(['webhooks.view']);

        // Sanity: the viewer CAN read the admin page.
        $this->actingAs($viewer)->get('/admin/webhooks')->assertOk();

        $endpointsBefore = WebhookEndpoint::count();
        $this->actingAs($viewer)->post('/admin/webhooks', [
            'url' => 'https://hooks.example.com/in', 'events' => 'user.created', 'secret' => 'x',
        ])->assertForbidden();
        $this->actingAs($viewer)->post('/admin/webhooks/'.$endpoint->id.'/disable')->assertForbidden();

        // A dead delivery belonging to the editor: viewer cannot redrive it.
        config()->set('laraslice.webhooks.max_attempts', 1);
        Http::fake(['*' => Http::response('err', 500)]);
        $delivery = $this->service()->dispatch('user.created', '{"id":1}', $editor, 'evt-dead')[0];
        $this->service()->attempt($delivery);
        $this->assertSame('dead', $delivery->refresh()->status);
        $this->actingAs($viewer)->post('/admin/webhooks/deliveries/'.$delivery->id.'/redrive')->assertForbidden();

        $this->assertSame($endpointsBefore, WebhookEndpoint::count());
        $this->assertSame('active', $endpoint->refresh()->status);
        $this->assertSame('dead', $delivery->refresh()->status);
    }

    public function test_editor_can_use_admin_ui(): void
    {
        $editor = $this->makeUserWithPermissions(['webhooks.view', 'webhooks.edit']);
        $this->actingAs($editor)->post('/admin/webhooks', [
            'url' => 'https://hooks.example.com/in', 'events' => 'user.created', 'secret' => 'whsec_test_123',
        ])->assertRedirect();
        $this->assertSame(1, WebhookEndpoint::count());
        $this->actingAs($editor)->get('/admin/webhooks')->assertOk()->assertSee('hooks.example.com');
    }
}
