<?php

namespace LaraSlice\Slices\Notifications\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use LaraSlice\Core\Security\Access;
use LaraSlice\Slices\Notifications\Exceptions\NotificationException;
use LaraSlice\Slices\Notifications\Models\Notification;
use LaraSlice\Slices\Notifications\Services\NotificationInboxService;
use LaraSlice\Slices\Notifications\Services\NotificationPreferenceService;
use LaraSlice\Slices\Notifications\Services\NotificationTemplateStore;
use LaraSlice\Slices\Notifications\Services\NotificationTypeRegistry;

/**
 * Notifications slice — JSON surface (/api/notifications, gate
 * on, Sanctum). SELF-SERVICE: any authenticated user manages
 * their OWN inbox and preferences with no permission required.
 * Cross-user access is forbidden. The admin template endpoints
 * require notifications.view (read) / notifications.edit
 * (write); a view-only actor's write is 403 and changes nothing.
 * Errors render as C2 envelopes.
 */
class NotificationApiController extends Controller
{
    public function __construct(
        protected NotificationInboxService $inbox,
        protected NotificationPreferenceService $preferences,
        protected NotificationTemplateStore $templates,
    ) {}

    private function canViewAdmin(Request $request): bool
    {
        return Access::isSuperAdmin($request->user()) || Access::isSuperDev($request->user())
            || Access::allows($request->user(), 'notifications.view')
            || Access::allows($request->user(), 'notifications.edit');
    }

    private function canEditAdmin(Request $request): bool
    {
        return NotificationPreferenceService::isPrivileged($request->user());
    }

    private function deny(): JsonResponse
    {
        return $this->envelope(NotificationException::forbidden('notifications.forbidden', 'That actor may not perform this operation.'));
    }

    public function index(Request $request): JsonResponse
    {
        $rows = $this->inbox->inbox((int) $request->user()->id);

        return response()->json(['success' => true, 'data' => [
            'notifications' => array_map(static fn ($n) => NotificationInboxService::present($n), $rows),
            'unread_count' => $this->inbox->unreadCount((int) $request->user()->id),
        ]]);
    }

    public function markRead(Request $request, int $id): JsonResponse
    {
        try {
            $row = Notification::find($id);
            if ($row === null) {
                throw NotificationException::notFound('notifications.not_found', 'That notification does not exist.');
            }
            $row = $this->inbox->markRead($row, $request->user());

            return response()->json(['success' => true, 'data' => NotificationInboxService::present($row)]);
        } catch (NotificationException $e) {
            return $this->envelope($e);
        }
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $marked = $this->inbox->markAllRead($request->user());

        return response()->json(['success' => true, 'data' => ['marked' => $marked, 'unread_count' => 0]]);
    }

    public function getPreferences(Request $request): JsonResponse
    {
        $rows = $this->preferences->forUser((int) $request->user()->id);

        return response()->json(['success' => true, 'data' => array_map(static fn ($p) => [
            'id' => $p->id, 'type' => $p->type, 'channel' => $p->channel,
            'enabled' => (bool) $p->enabled, 'delivery' => $p->delivery, 'revision' => (int) $p->revision,
        ], $rows)]);
    }

    public function setPreference(Request $request): JsonResponse
    {
        try {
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
            $row = $this->preferences->set($request->user(), $validated['type'], $validated['channel'], $changes, $request->user());

            return response()->json(['success' => true, 'data' => [
                'id' => $row->id, 'type' => $row->type, 'channel' => $row->channel,
                'enabled' => (bool) $row->enabled, 'delivery' => $row->delivery, 'revision' => (int) $row->revision,
            ]]);
        } catch (NotificationException $e) {
            return $this->envelope($e);
        }
    }

    public function types(Request $request): JsonResponse
    {
        if (! $this->canViewAdmin($request)) {
            return $this->deny();
        }

        return response()->json(['success' => true, 'data' => NotificationTypeRegistry::all()]);
    }

    public function showTemplate(Request $request, string $key): JsonResponse
    {
        if (! $this->canViewAdmin($request)) {
            return $this->deny();
        }
        $template = $this->templates->find($key);
        if ($template === null) {
            return $this->envelope(NotificationException::notFound('notifications.template_missing', 'That template does not exist.'));
        }

        return response()->json(['success' => true, 'data' => ['key' => $key] + $template]);
    }

    public function updateTemplate(Request $request, string $key): JsonResponse
    {
        if (! $this->canEditAdmin($request)) {
            return $this->deny();
        }
        $validated = $request->validate([
            'subject' => 'required|string|max:500',
            'body' => 'required|string|max:5000',
        ]);
        $row = $this->templates->put($key, $validated['subject'], $validated['body'],
            NotificationPreferenceService::actorStamp($request->user()));

        return response()->json(['success' => true, 'data' => [
            'key' => $row->key, 'subject' => $row->subject, 'body' => $row->body, 'revision' => (int) $row->revision,
        ]]);
    }

    private function envelope(NotificationException $e): JsonResponse
    {
        return response()->json([
            'success' => false,
            'error' => ['code' => $e->errorCode, 'category' => $e->category, 'message' => $e->getMessage()],
        ], $e->httpStatus());
    }
}
