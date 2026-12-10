<?php

declare(strict_types=1);

namespace LaraSlice\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LaraSlice\Core\Audit\AuditChain;
use LaraSlice\Core\Discovery\SliceManager;
use LaraSlice\Slices\QueuesJobs\Services\DatabaseOutboxService;
use LaraSlice\Slices\QueuesJobs\Services\JobRegistry;
use LaraSlice\Slices\QueuesJobs\Services\QueuesGate;
use LaraSlice\Slices\QueuesJobs\Services\WorkerLeaseService;

/**
 * Contract-Derived Operate Projections (Adopt ServiceStack item).
 *
 * Derives operational views — Jobs, Logs, and Analytics — strictly as
 * projections from declared SliceContracts, registry configuration, and
 * framework stores (never hand-wired per screen).
 */
final class OperateProjector
{
    public const PROJECTION_SPEC = 'laraslice/operate-projections/v1';

    /** Project all three Operate views (`jobs`, `logs`, `analytics`) from contracts. */
    public static function projectAll(?SliceManager $manager = null): array
    {
        $manager ??= app(SliceManager::class);

        return [
            'spec' => self::PROJECTION_SPEC,
            'jobs' => self::projectJobs(),
            'logs' => self::projectLogs($manager),
            'analytics' => self::projectAnalytics($manager),
        ];
    }

    /** Project Jobs surface from declared queue registry + DB job/lease/outbox tables. */
    public static function projectJobs(): array
    {
        $registry = app(JobRegistry::class);
        $registered = $registry->entries();

        $pendingCount = Schema::hasTable('jobs') ? (int) DB::table('jobs')->count() : 0;
        $failedCount = Schema::hasTable('failed_jobs') ? (int) DB::table('failed_jobs')->count() : 0;
        $leaseStats = ['queued' => 0, 'leased' => 0, 'completed' => 0, 'failed' => 0];
        if (Schema::hasTable(WorkerLeaseService::TABLE_LEASES)) {
            foreach (DB::table(WorkerLeaseService::TABLE_LEASES)->select('status', DB::raw('COUNT(*) as c'))->groupBy('status')->get() as $row) {
                $leaseStats[(string) $row->status] = (int) $row->c;
            }
        }
        $outboxPending = Schema::hasTable(DatabaseOutboxService::TABLE)
            ? (int) DB::table(DatabaseOutboxService::TABLE)->where('status', 'pending')->count()
            : 0;

        return [
            'gate_enabled' => QueuesGate::enabled(),
            'draining' => WorkerLeaseService::isDraining('cluster'),
            'declared_registry_count' => count($registered),
            'registered_jobs' => array_map(static fn (array $e): array => [
                'name' => (string) ($e['name'] ?? $e['job'] ?? ''),
                'job' => (string) ($e['job'] ?? ''),
                'queue' => (string) ($e['queue'] ?? 'default'),
                'attempts' => (int) ($e['attempts'] ?? 3),
                'timeout' => (int) ($e['timeout'] ?? 60),
            ], $registered),
            'counts' => [
                'pending_jobs' => $pendingCount,
                'failed_jobs' => $failedCount,
                'leased_queued' => $leaseStats['queued'],
                'leased_active' => $leaseStats['leased'],
                'leased_failed' => $leaseStats['failed'],
                'outbox_pending' => $outboxPending,
            ],
        ];
    }

    /** Project Logs surface from audit hash chain & recent activity scoped to declared slices. */
    public static function projectLogs(?SliceManager $manager = null): array
    {
        $manager ??= app(SliceManager::class);
        $chain = AuditChain::verify();
        $declaredSlices = array_map(fn ($s) => $s->name, $manager->discoveredSlices());

        $byAction = [];
        $bySlice = [];
        $total = 0;

        if (Schema::hasTable('laraslice_audit_logs')) {
            $total = (int) DB::table('laraslice_audit_logs')->count();
            foreach (DB::table('laraslice_audit_logs')->select('action', DB::raw('COUNT(*) as c'))->groupBy('action')->get() as $row) {
                $byAction[(string) $row->action] = (int) $row->c;
            }
            foreach (DB::table('laraslice_audit_logs')->select('slice', DB::raw('COUNT(*) as c'))->groupBy('slice')->get() as $row) {
                $bySlice[(string) $row->slice] = (int) $row->c;
            }
        }

        return [
            'audit_chain_ok' => (bool) ($chain['ok'] ?? false),
            'audit_chain' => $chain,
            'total_entries' => $total,
            'by_action' => $byAction,
            'by_slice' => $bySlice,
            'declared_slice_count' => count($declaredSlices),
            'recent' => SystemOperate::recentAudit(15),
        ];
    }

    /** Project Analytics metrics from each slice's declared dashboard widgets, workflows, and record counts. */
    public static function projectAnalytics(?SliceManager $manager = null): array
    {
        $manager ??= app(SliceManager::class);
        $widgets = [];
        $workflowSlices = 0;
        $multitenantSlices = 0;
        $totalRecords = 0;
        $sliceSummaries = [];

        foreach ($manager->getActiveSlices() as $slice) {
            $raw = (array) ($slice->raw ?? []);
            if (! empty($raw['workflow'])) {
                $workflowSlices++;
            }
            if (! empty($raw['multitenant'])) {
                $multitenantSlices++;
            }

            $table = $slice->primaryTable();
            $rows = ($table && Schema::hasTable($table)) ? (int) DB::table($table)->count() : 0;
            $totalRecords += $rows;

            foreach ((array) ($raw['ui']['dashboard']['widgets'] ?? []) as $w) {
                if (! is_array($w)) {
                    continue;
                }
                $widgets[] = [
                    'slice' => $slice->name,
                    'handle' => (string) ($w['handle'] ?? 'total'),
                    'label' => (string) ($w['label'] ?? $slice->name),
                    'aggregate' => (string) ($w['aggregate'] ?? $w['query'] ?? 'count'),
                    'value' => $rows,
                ];
            }

            $sliceSummaries[] = [
                'slice' => $slice->name,
                'domain' => (string) ($raw['domain'] ?? 'General'),
                'table' => $table,
                'records' => $rows,
                'has_workflow' => ! empty($raw['workflow']),
            ];
        }

        return [
            'active_slices' => count($sliceSummaries),
            'workflow_enabled_slices' => $workflowSlices,
            'multitenant_slices' => $multitenantSlices,
            'total_primary_records' => $totalRecords,
            'declared_widgets' => $widgets,
            'slices' => $sliceSummaries,
        ];
    }
}
