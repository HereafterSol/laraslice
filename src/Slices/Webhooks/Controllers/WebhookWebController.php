<?php

namespace LaraSlice\Slices\Webhooks\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use LaraSlice\Core\Security\Access;
use LaraSlice\Slices\Webhooks\Exceptions\WebhookException;
use LaraSlice\Slices\Webhooks\Models\WebhookDelivery;
use LaraSlice\Slices\Webhooks\Models\WebhookEndpoint;
use LaraSlice\Slices\Webhooks\Services\WebhookEventCatalogue;
use LaraSlice\Slices\Webhooks\Services\WebhookService;

/**
 * Webhooks slice — admin web UI (/admin/webhooks, gate on).
 * Reads require webhooks.view; mutations require webhooks.edit
 * (a view-only user gets 403 on every mutation, DB unchanged).
 */
class WebhookWebController extends Controller
{
    public function __construct(protected WebhookService $service) {}

    private function canView(Request $request): bool
    {
        return Access::isSuperAdmin($request->user()) || Access::isSuperDev($request->user())
            || Access::allows($request->user(), 'webhooks.view') || Access::allows($request->user(), 'webhooks.edit');
    }

    private function canEdit(Request $request): bool
    {
        return WebhookService::isPrivileged($request->user());
    }

    public function index(Request $request): View
    {
        abort_unless($this->canView($request), 403);
        $endpoints = WebhookEndpoint::query()->orderBy('id');
        $deliveries = WebhookDelivery::query()->orderByDesc('id')->limit(100);
        if (! $this->canEdit($request)) {
            $endpoints->where('user_id', $request->user()->id);
            $deliveries->whereIn('endpoint_id', WebhookEndpoint::query()->where('user_id', $request->user()->id)->select('id'));
        }

        return view('webhooks::index', [
            'endpoints' => $endpoints->get(),
            'deliveries' => $deliveries->get(),
            'events' => WebhookEventCatalogue::all(),
            'canEdit' => $this->canEdit($request),
        ]);
    }

    /**
     * Endpoint detail (Stripe pattern): the endpoint, its health
     * and ITS deliveries — not a global flat list.
     */
    public function show(Request $request, int $id): View
    {
        abort_unless($this->canView($request), 403);
        $endpoint = WebhookEndpoint::find($id);
        abort_if($endpoint === null, 404);
        if (! $this->canEdit($request)) {
            abort_unless((int) $endpoint->user_id === (int) $request->user()->id, 404);
        }

        $deliveries = $endpoint->deliveries()->orderByDesc('id')->limit(100)->get();
        $total = $deliveries->count();
        $delivered = $deliveries->where('status', 'delivered')->count();
        $failed = $deliveries->whereIn('status', ['dead', 'failed'])->count();

        return view('webhooks::show', [
            'endpoint' => $endpoint,
            'deliveries' => $deliveries,
            'canEdit' => $this->canEdit($request),
            'health' => [
                'total' => $total,
                'delivered' => $delivered,
                'failed' => $failed,
                'success_rate' => $total > 0 ? round($delivered / $total * 100, 1) : null,
                'last_at' => $deliveries->first()?->created_at,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->canEdit($request), 403);
        $validated = $request->validate([
            'url' => 'required|string|max:2000',
            // Event catalogue picker posts events[]; the legacy
            // space-separated text field is still accepted.
            'events' => 'nullable',
            'events.*' => 'string|max:100',
            'events_text' => 'nullable|string|max:1000',
            'secret' => 'required|string|max:500',
        ]);
        $rawEvents = $validated['events'] ?? ($validated['events_text'] ?? '');
        $events = is_array($rawEvents) ? array_values($rawEvents)
            : array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', (string) $rawEvents))));
        try {
            $this->service->register($request->user(), $validated['url'], $events, $validated['secret'], $request->user());
        } catch (WebhookException $e) {
            return back()->withErrors(['webhook' => $e->getMessage()])->withInput();
        }

        return redirect()->route('webhooks.index')->with('success', 'Endpoint registered.');
    }

    public function disable(Request $request, int $id): RedirectResponse
    {
        abort_unless($this->canEdit($request), 403);
        try {
            $endpoint = WebhookEndpoint::find($id);
            if ($endpoint === null) {
                throw WebhookException::notFound('webhooks.not_found', 'That endpoint does not exist.');
            }
            $this->service->disable($endpoint, $request->user());
        } catch (WebhookException $e) {
            return back()->withErrors(['webhook' => $e->getMessage()]);
        }

        return redirect()->route('webhooks.index')->with('success', 'Endpoint disabled.');
    }

    public function redrive(Request $request, int $id): RedirectResponse
    {
        abort_unless($this->canEdit($request), 403);
        try {
            $delivery = WebhookDelivery::find($id);
            if ($delivery === null) {
                throw WebhookException::notFound('webhooks.not_found', 'That delivery does not exist.');
            }
            $this->service->redrive($delivery, $request->user());
        } catch (WebhookException $e) {
            return back()->withErrors(['webhook' => $e->getMessage()]);
        }

        return redirect()->route('webhooks.index')->with('success', 'Delivery redriven.');
    }
}
