<?php

namespace LaraSlice\Slices\Audit\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use LaraSlice\Core\Audit\AuditLogger;
use LaraSlice\Core\Security\Access;
use LaraSlice\Core\Tenancy\TenantManager;
use LaraSlice\Slices\Audit\Services\AuditChain;
use LaraSlice\Slices\Audit\Services\AuditListService;
use LaraSlice\Slices\Users\Models\User;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Audit slice — admin web UI (S1 of the UI rebuild programme;
 * benchmark: GitHub audit log + CloudTrail event detail).
 *
 * The sidebar previously linked straight at the JSON API
 * (api.audit.index) — admins got raw JSON in the browser. This
 * controller is the human surface: faceted table, resolved actor
 * names, humanised actions, event detail with payload diff and
 * hash-chain integrity, and a filtered CSV export. Reads are
 * scope-bound exactly like AuditListService (R6): entries outside
 * the reader's scope are indistinguishable from non-existent.
 */
class AuditWebController extends Controller
{
    private function requireView(Request $request): void
    {
        $user = $request->user();
        abort_unless($user, 401);
        abort_unless(Access::allows($user, 'audit.view'), 403, 'Access Denied: you do not have permission to view the audit log.');
    }

    private function scopedQuery(Request $request)
    {
        $query = DB::table(AuditLogger::TABLE_NAME);
        if (TenantManager::isEnabled()) {
            $scope = TenantManager::getCurrentTenantId();
            if ($scope === null) {
                $query->whereRaw('0 = 1');
            } else {
                $query->where('scope', (string) $scope);
            }
        }
        if ($request->filled('action')) {
            $query->where('action', 'like', '%'.$request->input('action').'%');
        }
        if ($request->filled('actor')) {
            $q = $request->input('actor');
            $query->where(function ($w) use ($q) {
                $w->where('actor_email', 'like', '%'.$q.'%')->orWhere('actor', 'like', '%'.$q.'%');
            });
        }
        if ($request->filled('entity_kind')) {
            $query->where('entity_type', (string) $request->input('entity_kind'));
        }
        if ($request->filled('at_from')) {
            $query->where('created_at', '>=', (string) $request->input('at_from'));
        }
        if ($request->filled('at_to')) {
            $query->where('created_at', '<=', (string) $request->input('at_to'));
        }

        return $query;
    }

    /** Human label for a C1 actor stamp: never leak "principal:1". */
    public static function actorLabel(array $row): string
    {
        if (! empty($row['actor_email'])) {
            return (string) $row['actor_email'];
        }
        if (! empty($row['actor_id'])) {
            return self::userLabel((int) $row['actor_id']);
        }
        $actor = (string) ($row['actor'] ?? '');
        if (str_starts_with($actor, 'principal:')) {
            // Fidelity sweep: a C1 stamp is plumbing — resolve
            // it to the person's name, never "User #N".
            return self::userLabel((int) substr($actor, 10));
        }
        if ($actor === '' || $actor === 'system') {
            return 'System';
        }

        return $actor;
    }

    /** Resolve a principal id to a display name (cached per request). */
    private static function userLabel(int $id): string
    {
        static $cache = [];
        if (! array_key_exists($id, $cache)) {
            $user = User::find($id);
            $cache[$id] = $user ? $user->name : 'Former user';
        }

        return $cache[$id];
    }

    /** Human label for a dotted action slug: "user.login" → "User login". */
    public static function actionLabel(?string $action): string
    {
        if (! $action) {
            return '—';
        }

        return Str::ucfirst(str_replace(['.', '_'], ' ', $action));
    }

    public function index(Request $request): View
    {
        $this->requireView($request);
        $rows = $this->scopedQuery($request)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        $rows->getCollection()->transform(fn ($row) => AuditListService::present($row));

        return view('audit::index', [
            'rows' => $rows,
            'filters' => $request->only(['action', 'actor', 'entity_kind', 'at_from', 'at_to']),
        ]);
    }

    public function show(Request $request, int $id): View
    {
        $this->requireView($request);
        // Scope-bound detail fetch (list filters do not apply).
        $query = DB::table(AuditLogger::TABLE_NAME)->where('id', $id);
        if (TenantManager::isEnabled()) {
            $scope = TenantManager::getCurrentTenantId();
            $query->where('scope', $scope === null ? '__none__' : (string) $scope);
        }
        $row = $query->first();
        abort_unless($row, 404);

        $entry = AuditListService::present($row);

        return view('audit::show', [
            'entry' => $entry,
            'chainValid' => AuditChain::isValid(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->requireView($request);
        $rows = $this->scopedQuery($request)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit(1000)->get()
            ->map(fn ($row) => AuditListService::present($row));

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['id', 'at', 'actor', 'action', 'entity_kind', 'entity_id', 'ip']);
            foreach ($rows as $r) {
                fputcsv($out, [$r['id'], $r['at'], self::actorLabel($r), $r['action'], $r['entity_kind'], $r['entity_id'], $r['ip']]);
            }
            fclose($out);
        }, 'audit-log.csv', ['Content-Type' => 'text/csv']);
    }
}
