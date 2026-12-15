<?php

namespace LaraSlice\Slices\Notifications\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Illuminate\View\View;
use LaraSlice\Slices\Notifications\Exceptions\NotificationException;
use LaraSlice\Slices\Notifications\Models\Notification;
use LaraSlice\Slices\Notifications\Services\NotificationInboxService;
use LaraSlice\Slices\Notifications\Services\NotificationPreferenceService;
use LaraSlice\Slices\Notifications\Services\NotificationTypeRegistry;

/**
 * Notifications slice — user web UI (/notifications, gate on).
 * SELF-SERVICE: any authenticated user sees their OWN inbox
 * (with unread count) and their OWN preferences screen; no
 * permission is required and no other user's data is reachable.
 */
class NotificationWebController extends Controller
{
    public function __construct(
        protected NotificationInboxService $inbox,
        protected NotificationPreferenceService $preferences,
    ) {}

    public function index(Request $request): View
    {
        $all = $this->inbox->inbox((int) $request->user()->id);
        $tab = $request->query('tab') === 'unread' ? 'unread' : 'all';
        $type = trim((string) $request->query('type', ''));

        $rows = array_values(array_filter($all, function ($n) use ($tab, $type) {
            if ($tab === 'unread' && $n->read_at !== null) {
                return false;
            }
            if ($type !== '' && $n->type !== $type) {
                return false;
            }

            return true;
        }));

        return view('notifications::inbox', [
            'notifications' => $rows,
            'unreadCount' => $this->inbox->unreadCount((int) $request->user()->id),
            'tab' => $tab,
            'type' => $type,
            // Filter facets: the types actually present in this
            // inbox, with humanised labels.
            'typesPresent' => collect($all)->pluck('type')->unique()->values()
                ->mapWithKeys(fn (string $t) => [$t => self::typeLabel($t)])->all(),
        ]);
    }

    /** Human label for a type: registry `label` if declared, else a headlined form. */
    public static function typeLabel(string $type): string
    {
        $declared = NotificationTypeRegistry::all()[$type]['label'] ?? null;
        if (is_string($declared) && $declared !== '') {
            return $declared;
        }

        return Str::headline(str_replace('.', ' ', $type));
    }

    public function markRead(Request $request, int $id): RedirectResponse
    {
        $row = Notification::find($id);
        abort_if($row === null, 404);
        try {
            $this->inbox->markRead($row, $request->user());
        } catch (NotificationException $e) {
            abort($e->httpStatus());
        }

        return redirect()->route('notifications.index');
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        $this->inbox->markAllRead($request->user());

        return redirect()->route('notifications.index')->with('success', 'All notifications marked as read.');
    }

    public function preferences(Request $request): View
    {
        return view('notifications::preferences', [
            'types' => NotificationTypeRegistry::all(),
            'channels' => NotificationTypeRegistry::CHANNELS,
            'stored' => $this->preferences->forUser((int) $request->user()->id),
            'service' => $this->preferences,
            'userId' => (int) $request->user()->id,
        ]);
    }

    public function updatePreferences(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'type' => 'required|string|max:100',
            'channel' => 'required|string|in:inapp,mail',
            'enabled' => 'sometimes|boolean',
            'delivery' => 'sometimes|nullable|string|in:immediate,digest',
        ]);
        $changes = [];
        if (array_key_exists('enabled', $validated)) {
            $changes['enabled'] = (bool) $validated['enabled'];
        }
        if (array_key_exists('delivery', $validated)) {
            $changes['delivery'] = $validated['delivery'];
        }
        try {
            $this->preferences->set($request->user(), $validated['type'], $validated['channel'], $changes, $request->user());
        } catch (NotificationException $e) {
            return back()->withErrors(['preference' => $e->getMessage()])->withInput();
        }

        return redirect()->route('notifications.preferences')->with('success', 'Preferences saved.');
    }
}
