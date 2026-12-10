<?php

namespace LaraSlice\Slices\Audit\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use LaraSlice\Core\Security\Access;
use LaraSlice\Slices\Audit\Exceptions\AuditException;
use LaraSlice\Slices\Audit\Services\AuditListService;

/**
 * Authorised read surface for the trail (spec §4): gated on
 * audit.view via Access, mirroring how Settings exposes reads.
 */
class AuditApiController extends Controller
{
    public function __construct(protected AuditListService $listService)
    {
    }

    /** GET /api/audit */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }
        if (! Access::allows($user, 'audit.view')) {
            abort(403, 'Access Denied: you do not have permission to view the audit log.');
        }

        $query = $request->query();
        $page = (int) ($query['page'] ?? 1);
        $perPage = (int) ($query['per_page'] ?? $query['page_size'] ?? 50);
        unset($query['page'], $query['per_page'], $query['page_size']);

        // C2 pinned (AU-V28): a non-object filter form is invalid.
        if (isset($query['filter'])) {
            if (! is_array($query['filter'])) {
                return response()->json([
                    'success' => false,
                    'error' => 'audit.invalid_input',
                    'message' => 'That filter is not valid for this list.',
                ], 422);
            }
            $filters = $query['filter'];
        } else {
            $filters = $query;
        }

        try {
            $result = $this->listService->list($filters, $page, $perPage);
        } catch (AuditException $e) {
            return response()->json([
                'success' => false,
                'error' => $e->errorCode,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'data' => $result['data'],
            'total' => $result['total'],
            'page' => $result['page'],
            'per_page' => $result['per_page'],
        ]);
    }
}
