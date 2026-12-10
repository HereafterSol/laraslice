<?php

namespace LaraSlice\Slices\Webhooks\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use LaraSlice\Core\Security\Access;
use LaraSlice\Slices\Webhooks\Exceptions\WebhookException;
use LaraSlice\Slices\Webhooks\Models\WebhookDelivery;
use LaraSlice\Slices\Webhooks\Models\WebhookEndpoint;
use LaraSlice\Slices\Webhooks\Services\WebhookService;

/**
 * Webhooks slice — JSON surface (registered under /api/webhooks
 * while WebhooksGate is on; Sanctum bearer required). Mutations
 * require webhooks.edit; reads require webhooks.view or ownership.
 * Errors render as C2 envelopes.
 */
class WebhookApiController extends Controller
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

    private function deny(): JsonResponse
    {
        return $this->envelope(WebhookException::forbidden('webhooks.forbidden', 'That actor may not perform this operation.'));
    }

    public function index(Request $request): JsonResponse
    {
        if (! $this->canView($request)) {
            return $this->deny();
        }
        $query = WebhookEndpoint::query()->orderBy('id');
        if (! $this->canEdit($request)) {
            $query->where('user_id', $request->user()->id);
        }

        return response()->json(['success' => true, 'data' => $query->get()->map(static fn ($e) => WebhookService::presentEndpoint($e))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->canEdit($request)) {
            return $this->deny();
        }
        try {
            $validated = $request->validate([
                'url' => 'required|string|max:2000',
                'events' => 'required|array|min:1',
                'events.*' => 'string|max:100',
                'secret' => 'required|string|max:500',
            ]);
            $endpoint = $this->service->register($request->user(), $validated['url'], $validated['events'], $validated['secret'], $request->user());

            return response()->json(['success' => true, 'data' => WebhookService::presentEndpoint($endpoint)], 201);
        } catch (WebhookException $e) {
            return $this->envelope($e);
        }
    }

    public function disable(Request $request, int $id): JsonResponse
    {
        if (! $this->canEdit($request)) {
            return $this->deny();
        }
        try {
            $endpoint = WebhookEndpoint::find($id);
            if ($endpoint === null) {
                throw WebhookException::notFound('webhooks.not_found', 'That endpoint does not exist.');
            }
            $endpoint = $this->service->disable($endpoint, $request->user());

            return response()->json(['success' => true, 'data' => WebhookService::presentEndpoint($endpoint)]);
        } catch (WebhookException $e) {
            return $this->envelope($e);
        }
    }

    public function deliveries(Request $request): JsonResponse
    {
        if (! $this->canView($request)) {
            return $this->deny();
        }
        $query = WebhookDelivery::query()->orderBy('id');
        if (! $this->canEdit($request)) {
            $query->whereIn('endpoint_id', WebhookEndpoint::query()->where('user_id', $request->user()->id)->select('id'));
        }

        return response()->json(['success' => true, 'data' => $query->get()->map(static fn ($d) => WebhookService::presentDelivery($d))->values()]);
    }

    public function redrive(Request $request, int $id): JsonResponse
    {
        if (! $this->canEdit($request)) {
            return $this->deny();
        }
        try {
            $delivery = WebhookDelivery::find($id);
            if ($delivery === null) {
                throw WebhookException::notFound('webhooks.not_found', 'That delivery does not exist.');
            }
            $delivery = $this->service->redrive($delivery, $request->user());

            return response()->json(['success' => true, 'data' => WebhookService::presentDelivery($delivery)]);
        } catch (WebhookException $e) {
            return $this->envelope($e);
        }
    }

    private function envelope(WebhookException $e): JsonResponse
    {
        return response()->json([
            'success' => false,
            'error' => ['code' => $e->errorCode, 'category' => $e->category, 'message' => $e->getMessage()],
        ], $e->httpStatus());
    }
}
