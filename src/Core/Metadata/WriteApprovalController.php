<?php

declare(strict_types=1);

namespace LaraSlice\Core\Metadata;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use LaraSlice\Core\Ai\WriteApprovalStore;
use LaraSlice\Wizard\StudioActionLog;

/**
 * Out-of-band approval of agent write proposals from the Studio
 * (Decision 13/16). The route sits behind the `studio.approve`
 * ability — a human-only role; agent principals have no path to
 * it (there is no MCP tool for approval, and the store refuses
 * `agent:*` approvers even if one were presented).
 */
class WriteApprovalController
{
    public function decide(Request $request, string $id, WriteApprovalStore $store): JsonResponse
    {
        $decision = (string) $request->input('decision', 'approve');
        if (! in_array($decision, ['approve', 'reject'], true)) {
            return response()->json(['success' => false, 'error' => 'Decision must be "approve" or "reject".'], 422);
        }
        $approver = 'user:'.(int) $request->user()->getAuthIdentifier();
        $problem = $store->decide($id, $approver, $decision === 'approve');
        if ($problem !== null) {
            return response()->json(['success' => false, 'error' => $problem], 422);
        }
        StudioActionLog::record(
            'write_proposal.'.$decision,
            $id,
            null,
            null,
            (int) $request->user()->getAuthIdentifier()
        );

        return response()->json(['success' => true, 'decision' => $decision, 'approver' => $approver]);
    }
}
