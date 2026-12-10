<?php

namespace LaraSlice\Tests\Feature\Slices;

use Illuminate\Support\Facades\Mail;
use LaraSlice\Slices\Notifications\Services\NotificationDispatchService;
use LaraSlice\Slices\Notifications\Services\NotificationInboxService;
use LaraSlice\Tests\TestCase;

/**
 * Notifications — Linear-pattern inbox (UI rebuild S6):
 * All/Unread tabs, type filter, humanised labels, relative
 * time. Bell component is covered by the shell render in the
 * fresh-install lab (component is gate-aware and inert when
 * the slice is off).
 */
class NotificationsWebTest extends TestCase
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

    public function test_tabs_type_filter_and_labels(): void
    {
        $user = $this->makeUser(['email' => 'inbox@example.test']);
        $dispatch = app(NotificationDispatchService::class);
        $dispatch->notify($user, 'welcome', ['name' => 'Ada']);
        $dispatch->notify($user, 'inapp.only', ['title' => 'Second subject', 'body' => 'Second body']);

        $inbox = app(NotificationInboxService::class);
        $rows = $inbox->inbox((int) $user->id);
        $this->assertCount(2, $rows);
        // Newest first: rows[0] = inapp.only, rows[1] = welcome.
        // Read the WELCOME row; the inapp.only row stays unread.
        $inbox->markRead($rows[1], $user);

        $all = $this->actingAs($user)->get('/notifications');
        $all->assertOk()->assertSee('Second subject')->assertSee('Unread (1)');

        $unread = $this->actingAs($user)->get('/notifications?tab=unread');
        $unread->assertOk();
        // Only the unread row remains: the read welcome row is gone.
        $unread->assertDontSee($rows[1]->subject);
        $unread->assertSee('Second subject');

        $typed = $this->actingAs($user)->get('/notifications?type=inapp.only');
        $typed->assertOk()->assertSee('Second subject')->assertSee('Inapp Only');
    }

    public function test_inbox_requires_auth(): void
    {
        $this->get('/notifications')->assertRedirect('/login');
    }
}
