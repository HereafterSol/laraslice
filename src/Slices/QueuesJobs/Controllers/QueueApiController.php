<?php

namespace LaraSlice\Slices\QueuesJobs\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use LaraSlice\Slices\QueuesJobs\Exceptions\QueuesJobsException;
use LaraSlice\Slices\QueuesJobs\Services\FailedJobService;
use LaraSlice\Slices\QueuesJobs\Services\JobRegistry;
use LaraSlice\Slices\QueuesJobs\Services\QueueHealthService;

/**
 * Queues/Jobs slice — JSON surface (/api/queues, gate on,
 * Sanctum). Reads require queues.view (or queues.edit);
 * retry/forget require queues.edit — a view-only actor gets
 * 403 with the failed_jobs table unchanged. Errors render as
 * C2 envelopes.
 */
class QueueApiController extends Controller
{
    public function __construct(
        protected JobRegistry $registry,
        protected FailedJobService $failed,
        protected QueueHealthService $health,
    ) {}

    private function canView(Request $request): bool
    {
        return FailedJobService::isPrivileged($request->user(), 'view')
            || FailedJobService::isPrivileged($request->user(), 'edit');
    }

    public function health(Request $request): JsonResponse
    {
        if (! $this->canView($request)) {
            return $this->deny();
        }

        return response()->json(['success' => true, 'data' => $this->health->summary()]);
    }

    public function registry(Request $request): JsonResponse
    {
        if (! $this->canView($request)) {
            return $this->deny();
        }

        return response()->json(['success' => true, 'data' => $this->registry->entries()]);
    }

    public function failedIndex(Request $request): JsonResponse
    {
        if (! $this->canView($request)) {
            return $this->deny();
        }

        return response()->json(['success' => true, 'data' => $this->failed->listFailed()]);
    }

    public function retry(Request $request, string $id): JsonResponse
    {
        try {
            $presented = $this->failed->retry($id, $request->user());

            return response()->json(['success' => true, 'data' => $presented]);
        } catch (QueuesJobsException $e) {
            return $this->envelope($e);
        }
    }

    public function forget(Request $request, string $id): JsonResponse
    {
        try {
            $presented = $this->failed->forget($id, $request->user());

            return response()->json(['success' => true, 'data' => $presented]);
        } catch (QueuesJobsException $e) {
            return $this->envelope($e);
        }
    }

    private function deny(): JsonResponse
    {
        return $this->envelope(QueuesJobsException::forbidden('queuesjobs.forbidden', 'That actor may not perform this operation.'));
    }

    private function envelope(QueuesJobsException $e): JsonResponse
    {
        return response()->json([
            'success' => false,
            'error' => ['code' => $e->errorCode, 'category' => $e->category, 'message' => $e->getMessage()],
        ], $e->httpStatus());
    }
}
