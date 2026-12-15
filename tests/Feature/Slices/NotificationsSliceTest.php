<?php

namespace LaraSlice\Tests\Feature\Slices;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use LaraSlice\Slices\Notifications\Contracts\JobDispatcherInterface;
use LaraSlice\Slices\Notifications\Exceptions\NotificationException;
use LaraSlice\Slices\Notifications\Mail\NotificationMail;
use LaraSlice\Slices\Notifications\Models\Notification;
use LaraSlice\Slices\Notifications\Models\NotificationDigestBatch;
use LaraSlice\Slices\Notifications\Models\NotificationTemplate;
use LaraSlice\Slices\Notifications\Services\NotificationDigestService;
use LaraSlice\Slices\Notifications\Services\NotificationDispatchService;
use LaraSlice\Slices\Notifications\Services\NotificationInboxService;
use LaraSlice\Slices\Notifications\Services\NotificationPreferenceService;
use LaraSlice\Slices\Notifications\Services\NotificationTemplateStore;
use LaraSlice\Slices\Notifications\Services\SyncJobDispatcher;
use LaraSlice\Tests\TestCase;

/**
 * Framework Notifications slice (SliceContract declaration
 * 0.1.0), gate ON. Mail is faked — no real sends.
 */
class NotificationsSliceTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('laraslice.notifications.enabled', true);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function dispatch(): NotificationDispatchService
    {
        return app(NotificationDispatchService::class);
    }

    private function prefs(): NotificationPreferenceService
    {
        return app(NotificationPreferenceService::class);
    }

    public function test_gate_on_registers_the_slice_routes(): void
    {
        $this->assertTrue(Route::has('notifications.index'));
        $this->assertTrue(Route::has('notifications.preferences'));
        $this->assertTrue(Route::has('api.notifications.index'));
        $this->assertTrue(Route::has('api.notifications.preferences.update'));
    }

    public function test_dispatch_creates_inapp_and_mail_rows_and_sends_mail(): void
    {
        $user = $this->makeUser();
        $rows = $this->dispatch()->notify($user, 'welcome', ['name' => 'Ada']);

        $this->assertCount(2, $rows);
        $this->assertSame(1, Notification::where('channel', 'inapp')->where('status', 'delivered')->count());
        $this->assertSame(1, Notification::where('channel', 'mail')->where('status', 'sent')->count());
        $inapp = Notification::where('channel', 'inapp')->first();
        $this->assertSame('Welcome, Ada!', $inapp->subject);
        $this->assertSame('Hello Ada, welcome aboard.', $inapp->body);
        $this->assertSame('principal:'.$user->id, $inapp->created_by);
        Mail::assertSent(NotificationMail::class, 1);
    }

    public function test_unknown_type_and_missing_template_are_rejected_with_nothing_written(): void
    {
        $user = $this->makeUser();
        try {
            $this->dispatch()->notify($user, 'nope.type');
            $this->fail('expected unknown_type');
        } catch (NotificationException $e) {
            $this->assertSame('notifications.unknown_type', $e->errorCode);
        }
        config()->set('laraslice.notifications.types.broken', ['channels' => ['inapp'], 'template' => 'does_not_exist']);
        try {
            $this->dispatch()->notify($user, 'broken');
            $this->fail('expected template_missing');
        } catch (NotificationException $e) {
            $this->assertSame('notifications.template_missing', $e->errorCode);
        }
        $this->assertSame(0, Notification::count());
        Mail::assertNothingSent();
    }

    public function test_disabled_channel_produces_no_row_and_no_send_attempt(): void
    {
        $user = $this->makeUser();
        $this->prefs()->set($user, 'welcome', 'mail', ['enabled' => false], $user);

        $rows = $this->dispatch()->notify($user, 'welcome', ['name' => 'Ada']);
        $this->assertCount(1, $rows);
        $this->assertSame(0, Notification::where('channel', 'mail')->count());
        Mail::assertNothingSent();

        // And the mirror: in-app off → mail only, unread stays 0.
        $user2 = $this->makeUser();
        $this->prefs()->set($user2, 'welcome', 'inapp', ['enabled' => false], $user2);
        $this->dispatch()->notify($user2, 'welcome', ['name' => 'Ada']);
        $this->assertSame(0, app(NotificationInboxService::class)->unreadCount($user2->id));
        Mail::assertSent(NotificationMail::class, 1);
    }

    public function test_inapp_only_type_never_mails(): void
    {
        $user = $this->makeUser();
        $rows = $this->dispatch()->notify($user, 'inapp.only', ['title' => 'Hi', 'body' => 'There']);
        $this->assertCount(1, $rows);
        $this->assertSame('inapp', $rows[0]->channel);
        Mail::assertNothingSent();
    }

    public function test_preference_change_is_actor_stamped_and_audited(): void
    {
        $user = $this->makeUser();
        $row = $this->prefs()->set($user, 'welcome', 'mail', ['enabled' => false], $user);
        $this->assertSame('principal:'.$user->id, $row->created_by);
        $this->assertTrue(DB::table('laraslice_audit_logs')
            ->where('action', 'notifications.preference_changed')->where('actor_id', $user->id)->exists());

        $again = $this->prefs()->set($user, 'welcome', 'mail', ['enabled' => true], $user);
        $this->assertSame(2, (int) $again->revision);
        $this->assertTrue($again->enabled);
    }

    public function test_inbox_isolation_cross_user_mark_read_forbidden_and_unchanged(): void
    {
        $owner = $this->makeUser();
        $other = $this->makeUser();
        $this->dispatch()->notify($owner, 'welcome', ['name' => 'Ada']);
        $inapp = Notification::where('channel', 'inapp')->first();

        try {
            app(NotificationInboxService::class)->markRead($inapp, $other);
            $this->fail('expected forbidden');
        } catch (NotificationException $e) {
            $this->assertSame('notifications.forbidden', $e->errorCode);
            $this->assertSame(403, $e->httpStatus());
        }
        $this->assertNull($inapp->refresh()->read_at);

        // HTTP surface agrees: the other user gets 403, owner succeeds.
        $this->actingAs($other)->post('/notifications/'.$inapp->id.'/read')->assertForbidden();
        $this->assertNull($inapp->refresh()->read_at);
        $this->actingAs($owner)->post('/notifications/'.$inapp->id.'/read')->assertRedirect();
        $this->assertNotNull($inapp->refresh()->read_at);
    }

    public function test_mark_read_idempotent_and_unread_count_accurate(): void
    {
        $user = $this->makeUser();
        $inbox = app(NotificationInboxService::class);
        $this->dispatch()->notify($user, 'welcome', ['name' => 'Ada']);
        $this->dispatch()->notify($user, 'welcome', ['name' => 'Ada']);
        $this->assertSame(2, $inbox->unreadCount($user->id));

        $first = Notification::where('channel', 'inapp')->orderBy('id')->first();
        $inbox->markRead($first, $user);
        $readAt = $first->refresh()->read_at;
        $revision = (int) $first->revision;
        $this->assertSame(1, $inbox->unreadCount($user->id));

        $inbox->markRead($first, $user);
        $this->assertEquals($readAt, $first->refresh()->read_at);
        $this->assertSame($revision, (int) $first->revision);

        $this->assertSame(1, $inbox->markAllRead($user));
        $this->assertSame(0, $inbox->unreadCount($user->id));
        $this->assertSame(0, $inbox->markAllRead($user));
    }

    public function test_digest_collects_and_flush_sends_one_mail_and_audits(): void
    {
        $user = $this->makeUser();
        $this->prefs()->set($user, 'welcome', 'mail', ['delivery' => 'digest'], $user);
        $this->dispatch()->notify($user, 'welcome', ['name' => 'Ada']);
        $this->dispatch()->notify($user, 'welcome', ['name' => 'Ada']);

        $this->assertSame(2, Notification::where('status', 'digest_pending')->count());
        Mail::assertNothingSent();

        $digest = app(NotificationDigestService::class);
        $result = $digest->flush($user, $user);
        $this->assertSame(1, $result['sent']);
        $this->assertSame(2, $result['batched']);
        $this->assertSame(1, NotificationDigestBatch::count());
        $batch = NotificationDigestBatch::first();
        $this->assertSame('Digest: 2 notifications', $batch->subject);
        $this->assertSame("Hello Ada, welcome aboard.\nHello Ada, welcome aboard.", $batch->body);
        $this->assertSame(2, Notification::where('status', 'sent')->where('digest_batch_id', $batch->id)->count());
        Mail::assertSent(NotificationMail::class, 1);
        $this->assertTrue(DB::table('laraslice_audit_logs')->where('action', 'notifications.digest_flushed')->exists());

        // Second flush: nothing pending → nothing sent, no new batch.
        $again = $digest->flush($user, $user);
        $this->assertSame(['sent' => 0, 'batched' => 0], ['sent' => $again['sent'], 'batched' => $again['batched']]);
        $this->assertSame(1, NotificationDigestBatch::count());
        Mail::assertSent(NotificationMail::class, 1);
    }

    public function test_digest_flush_via_dispatch_port_and_artisan_command(): void
    {
        $this->assertInstanceOf(SyncJobDispatcher::class, app(JobDispatcherInterface::class));

        $user = $this->makeUser();
        $this->prefs()->set($user, 'welcome', 'mail', ['delivery' => 'digest'], $user);
        $this->dispatch()->notify($user, 'welcome', ['name' => 'Ada']);

        app(NotificationDigestService::class)->queueFlush($user->id);
        $this->assertSame(1, NotificationDigestBatch::count());
        Mail::assertSent(NotificationMail::class, 1);

        $this->dispatch()->notify($user, 'welcome', ['name' => 'Ada']);
        $this->artisan('notifications:digest-flush')->assertSuccessful();
        $this->assertSame(2, NotificationDigestBatch::count());
        Mail::assertSent(NotificationMail::class, 2);
    }

    public function test_plain_user_self_service_ui_and_api(): void
    {
        $user = $this->makeUser(); // no permissions at all
        $this->dispatch()->notify($user, 'welcome', ['name' => 'Ada']);

        $this->actingAs($user)->get('/notifications')->assertOk()
            ->assertSee('Welcome, Ada!')->assertSee('1 unread');
        $this->actingAs($user)->get('/notifications/preferences')->assertOk()->assertSee('welcome');

        $this->actingAs($user)->post('/notifications/preferences', [
            'type' => 'welcome', 'channel' => 'mail', 'enabled' => '0',
        ])->assertRedirect();
        $this->assertFalse($this->prefs()->effective($user->id, 'welcome', 'mail')['enabled']);

        // API: unread count + mark-all.
        $token = $user->createToken('t')->plainTextToken;
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/notifications')
            ->assertOk()->assertJsonPath('data.unread_count', 1);
        $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/api/notifications/read-all')
            ->assertOk()->assertJsonPath('data.marked', 1);
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/notifications')
            ->assertOk()->assertJsonPath('data.unread_count', 0);
    }

    public function test_view_only_role_cannot_change_templates_and_data_is_unchanged(): void
    {
        $viewer = $this->makeUserWithPermissions(['notifications.view']);
        $viewerToken = $viewer->createToken('t')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$viewerToken)
            ->getJson('/api/notifications/admin/templates/welcome')->assertOk()
            ->assertJsonPath('data.subject', 'Welcome, {name}!');

        $this->withHeader('Authorization', 'Bearer '.$viewerToken)
            ->putJson('/api/notifications/admin/templates/welcome', ['subject' => 'Hacked', 'body' => 'Hacked'])
            ->assertForbidden();
        $this->assertSame(0, NotificationTemplate::count());
        $rendered = app(NotificationTemplateStore::class)
            ->renderTemplate('welcome', ['name' => 'Ada']);
        $this->assertSame('Welcome, Ada!', $rendered['subject']);
    }

    public function test_editor_can_change_templates_and_the_stored_template_drives_dispatch(): void
    {
        // Separate method from the view-only test: the Sanctum
        // guard caches the first token user within one test app.
        $editor = $this->makeUserWithPermissions(['notifications.view', 'notifications.edit']);
        $editorToken = $editor->createToken('t')->plainTextToken;
        $this->withHeader('Authorization', 'Bearer '.$editorToken)
            ->putJson('/api/notifications/admin/templates/welcome', ['subject' => 'Hi {name}', 'body' => 'Yo {name}'])
            ->assertOk()->assertJsonPath('data.revision', 1);
        $target = $this->makeUser();
        $this->dispatch()->notify($target, 'welcome', ['name' => 'Ada']);
        $this->assertSame('Hi Ada', Notification::where('channel', 'inapp')->first()->subject);
    }

    public function test_mailable_renders_the_template_data_body(): void
    {
        $html = (new NotificationMail('Welcome, Ada!', 'Hello Ada, welcome aboard.', 'welcome'))->render();
        $this->assertStringContainsString('Hello Ada, welcome aboard.', $html);
    }

    public function test_non_active_recipient_and_cross_user_notify_are_rejected(): void
    {
        $suspended = $this->makeUser(['status' => 'suspended']);
        try {
            $this->dispatch()->notify($suspended, 'welcome', ['name' => 'Ada']);
            $this->fail('expected principal_not_active');
        } catch (NotificationException $e) {
            $this->assertSame('notifications.principal_not_active', $e->errorCode);
        }
        $a = $this->makeUser();
        $b = $this->makeUser();
        try {
            $this->dispatch()->notify($a, 'welcome', ['name' => 'Ada'], $b);
            $this->fail('expected forbidden');
        } catch (NotificationException $e) {
            $this->assertSame('notifications.forbidden', $e->errorCode);
        }
        $this->assertSame(0, Notification::count());
    }
}
