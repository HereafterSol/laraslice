<?php

namespace LaraSlice\Slices\QueuesJobs\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use LaraSlice\Slices\QueuesJobs\Exceptions\QueuesJobsException;
use LaraSlice\Slices\QueuesJobs\Services\FailedJobService;
use LaraSlice\Slices\QueuesJobs\Services\JobRegistry;
use LaraSlice\Slices\QueuesJobs\Services\QueueHealthService;

/**
 * Queues/Jobs slice — admin web UI (/queues, gate on). Reads
 * require queues.view; retry/forget require queues.edit (a
 * view-only user gets 403 on every mutation, DB unchanged).
 */
class QueueWebController extends Controller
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

    private function canEdit(Request $request): bool
    {
        return FailedJobService::isPrivileged($request->user(), 'edit');
    }

    public function index(Request $request): View
    {
        abort_unless($this->canView($request), 403);

        // Horizon pattern: health first, then tabbed surfaces
        // (Overview / Failed / Registry) with search on Failed.
        // State lives in the URL so a tab + filter is deep-linkable.
        $tab = in_array($request->query('tab'), ['overview', 'failed', 'registry'], true)
            ? (string) $request->query('tab') : 'overview';
        // A search submitted from the facet bar carries no tab:
        // searching always lands on the Failed tab it searches.
        if (! $request->has('tab') && trim((string) $request->query('q', '')) !== '') {
            $tab = 'failed';
        }
        $q = trim((string) $request->query('q', ''));

        $failed = $this->failed->listFailed();
        if ($q !== '') {
            $needle = mb_strtolower($q);
            $failed = array_values(array_filter($failed, fn (array $row) => str_contains(mb_strtolower((string) $row['job']), $needle)
                || str_contains(mb_strtolower((string) ($row['queue'] ?? '')), $needle)
                || str_contains(mb_strtolower((string) ($row['exception_excerpt'] ?? '')), $needle)));
        }

        return view('queuesjobs::index', [
            'health' => $this->health->summary(),
            'registry' => $this->registry->entries(),
            'failed' => $failed,
            'failedTotal' => $this->health->summary()['failed_total'],
            'canEdit' => $this->canEdit($request),
            'tab' => $tab,
            'q' => $q,
            'updatedAt' => now(),
        ]);
    }

    /**
     * Bulk retry (Horizon's guarded retry-all, scoped to the
     * selected ids): each id goes through the same audited
     * FailedJobService::retry as the single-row action; unknown
     * ids are skipped and reported, never fatal.
     */
    public function bulkRetry(Request $request): RedirectResponse
    {
        abort_unless($this->canEdit($request), 403);
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $retried = 0;
        $skipped = 0;
        foreach ($validated['ids'] as $id) {
            try {
                $this->failed->retry((int) $id, $request->user());
                $retried++;
            } catch (QueuesJobsException) {
                $skipped++;
            }
        }

        $message = "{$retried} failed job(s) requeued.";
        if ($skipped > 0) {
            $message .= " {$skipped} skipped (already gone).";
        }

        return redirect()->route('queues.index', ['tab' => 'failed'])->with('success', $message);
    }

    public function retry(Request $request, string $id): RedirectResponse
    {
        abort_unless($this->canEdit($request), 403);
        try {
            $this->failed->retry($id, $request->user());
        } catch (QueuesJobsException $e) {
            return back()->withErrors(['queue' => $e->getMessage()]);
        }

        return redirect()->route('queues.index')->with('success', 'Failed job requeued.');
    }

    public function forget(Request $request, string $id): RedirectResponse
    {
        abort_unless($this->canEdit($request), 403);
        try {
            $this->failed->forget($id, $request->user());
        } catch (QueuesJobsException $e) {
            return back()->withErrors(['queue' => $e->getMessage()]);
        }

        return redirect()->route('queues.index')->with('success', 'Failed job forgotten.');
    }
}
