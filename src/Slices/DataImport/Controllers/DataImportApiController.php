<?php

namespace LaraSlice\Slices\DataImport\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use LaraSlice\Slices\DataImport\Exceptions\DataImportException;
use LaraSlice\Slices\DataImport\Models\ImportRun;
use LaraSlice\Slices\DataImport\Services\DataImportService;
use LaraSlice\Slices\DataImport\Services\ImportDefinitionRegistry;

/**
 * Data Import slice — JSON surface (/api/dataimport, gate on,
 * Sanctum). Reads require dataimport.view (or .edit);
 * dry-run requires view; commit requires dataimport.edit — a
 * view-only actor gets 403 with DB + disk unchanged. Errors
 * render as C2 envelopes.
 */
class DataImportApiController extends Controller
{
    public function __construct(
        protected DataImportService $imports,
        protected ImportDefinitionRegistry $definitions,
    ) {}

    private function canView(Request $request): bool
    {
        return DataImportService::isPrivileged($request->user(), 'view')
            || DataImportService::isPrivileged($request->user(), 'edit');
    }

    public function definitions(Request $request): JsonResponse
    {
        if (! $this->canView($request)) {
            return $this->deny();
        }
        $out = [];
        foreach ($this->definitions->all() as $name => $definition) {
            $out[] = ['name' => $name] + $definition;
        }

        return response()->json(['success' => true, 'data' => $out]);
    }

    public function dryRun(Request $request): JsonResponse
    {
        if (! $this->canView($request)) {
            return $this->deny();
        }
        $request->validate(['definition' => ['required', 'string'], 'file' => ['required', 'file']]);
        try {
            $rows = $this->imports->parseFile($request->file('file'));
            $report = $this->imports->dryRun((string) $request->input('definition'), $rows, $request->user());

            return response()->json(['success' => true, 'data' => $report]);
        } catch (DataImportException $e) {
            return $this->envelope($e);
        }
    }

    public function commit(Request $request): JsonResponse
    {
        $request->validate(['definition' => ['required', 'string'], 'file' => ['required', 'file']]);
        try {
            if (! DataImportService::isPrivileged($request->user(), 'edit')) {
                throw DataImportException::forbidden('dataimport.forbidden', 'That actor may not perform this operation.');
            }
            $rows = $this->imports->parseFile($request->file('file'));
            $report = $this->imports->commit((string) $request->input('definition'), $rows, $request->user());

            return response()->json(['success' => true, 'data' => $report]);
        } catch (DataImportException $e) {
            return $this->envelope($e);
        }
    }

    public function history(Request $request): JsonResponse
    {
        if (! $this->canView($request)) {
            return $this->deny();
        }

        return response()->json(['success' => true, 'data' => ImportRun::query()->orderByDesc('id')->get()]);
    }

    private function deny(): JsonResponse
    {
        return $this->envelope(DataImportException::forbidden('dataimport.forbidden', 'That actor may not perform this operation.'));
    }

    private function envelope(DataImportException $e): JsonResponse
    {
        return response()->json([
            'success' => false,
            'error' => ['code' => $e->errorCode, 'category' => $e->category, 'message' => $e->getMessage()],
        ], $e->httpStatus());
    }
}
