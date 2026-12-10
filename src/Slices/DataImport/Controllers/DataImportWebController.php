<?php

namespace LaraSlice\Slices\DataImport\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use LaraSlice\Slices\DataImport\Exceptions\DataImportException;
use LaraSlice\Slices\DataImport\Models\ImportRun;
use LaraSlice\Slices\DataImport\Services\DataImportService;
use LaraSlice\Slices\DataImport\Services\ImportDefinitionRegistry;

/**
 * Data Import slice — admin web UI (/dataimport, gate on).
 * Definitions list + import history require dataimport.view;
 * upload/dry-run require view; commit requires
 * dataimport.edit. The dry-run report screen shows totals and
 * every row error with its line number and field name.
 */
class DataImportWebController extends Controller
{
    public function __construct(
        protected DataImportService $imports,
        protected ImportDefinitionRegistry $definitions,
    ) {}

    private function requireView(Request $request): void
    {
        abort_unless(DataImportService::isPrivileged($request->user(), 'view') || DataImportService::isPrivileged($request->user(), 'edit'), 403);
    }

    public function index(Request $request): View
    {
        $this->requireView($request);

        $report = session('report');
        $reportMode = session('report_mode');

        return view('data_import::index', [
            'definitions' => $this->definitions->all(),
            'runs' => ImportRun::query()->orderByDesc('id')->get(),
            'report' => $report,
            'reportMode' => $reportMode,
            // Stepper state (HubSpot pattern): 1 choose & upload,
            // 2 dry-run report, 3 committed.
            'step' => $report === null ? 1 : ($reportMode === 'dry_run' ? 2 : 3),
            'importToken' => session('import_token'),
            'importDefinition' => session('import_definition'),
            'importFilename' => session('import_filename'),
        ]);
    }

    /** Downloadable CSV template for a definition (its mapping's source columns). */
    public function template(Request $request, string $name): Response
    {
        $this->requireView($request);
        $definition = $this->definitions->get($name);
        $headers = implode(',', array_keys((array) $definition['mapping']));

        return response($headers."\n", 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="'.$name.'-template.csv"',
        ]);
    }

    /** Downloadable row-error report for the report held in session. */
    public function errorsCsv(Request $request): Response|RedirectResponse
    {
        $this->requireView($request);
        // Flash 'report' ages out after the report page renders;
        // the persistent copy backs this download.
        $report = session('report') ?? session('import_report');
        if ($report === null) {
            return redirect()->route('dataimport.index');
        }
        $lines = ['line,field,code'];
        foreach ((array) ($report['errors'] ?? []) as $error) {
            $lines[] = implode(',', [(int) $error['line'], str_replace(',', ' ', (string) $error['field']), str_replace(',', ' ', (string) $error['code'])]);
        }

        return response(implode("\n", $lines)."\n", 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="import-errors.csv"',
        ]);
    }

    public function dryRun(Request $request): RedirectResponse
    {
        $this->requireView($request);
        $request->validate(['definition' => ['required', 'string'], 'file' => ['required', 'file']]);
        try {
            $file = $request->file('file');
            $rows = $this->imports->parseFile($file);
            $report = $this->imports->dryRun((string) $request->input('definition'), $rows, $request->user());

            // Keep the validated upload server-side (temp, local
            // disk) so step 3 can commit WITHOUT a second upload.
            // Replaced on every new dry run; deleted after commit.
            $old = $request->session()->get('import_token');
            if ($old) {
                Storage::disk('local')->deleteDirectory('dataimport-tmp/'.$old);
            }
            $token = Str::random(40);
            $ext = strtolower((string) $file->getClientOriginalExtension());
            Storage::disk('local')->putFileAs('dataimport-tmp/'.$token, $file, 'import.'.$ext);
            $request->session()->put([
                'import_token' => $token,
                'import_definition' => (string) $request->input('definition'),
                'import_filename' => $file->getClientOriginalName(),
                'import_ext' => $ext,
                'import_report' => $report,
            ]);
        } catch (DataImportException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        return redirect()->route('dataimport.index')->with(['report' => $report, 'report_mode' => 'dry_run']);
    }

    public function commit(Request $request): RedirectResponse
    {
        abort_unless(DataImportService::isPrivileged($request->user(), 'edit'), 403);
        $request->validate(['definition' => ['required', 'string'], 'file' => ['nullable', 'file'], 'import_token' => ['nullable', 'string']]);
        try {
            if ($request->file('file') !== null) {
                $rows = $this->imports->parseFile($request->file('file'));
            } else {
                // Stepper path: commit the file validated at dry-run.
                $token = (string) $request->input('import_token');
                abort_unless($token !== '' && hash_equals((string) $request->session()->get('import_token'), $token), 422);
                abort_unless((string) $request->session()->get('import_definition') === (string) $request->input('definition'), 422);
                $ext = (string) $request->session()->get('import_ext', 'csv');
                $path = Storage::disk('local')->path('dataimport-tmp/'.$token.'/import.'.$ext);
                abort_unless(is_file($path), 422);
                $rows = $this->imports->parseFile(new UploadedFile($path, (string) $request->session()->get('import_filename', 'import.'.$ext), null, null, true));
            }
            $report = $this->imports->commit((string) $request->input('definition'), $rows, $request->user());
            if ($request->input('import_token')) {
                Storage::disk('local')->deleteDirectory('dataimport-tmp/'.$request->input('import_token'));
                $request->session()->forget(['import_token', 'import_definition', 'import_filename', 'import_ext']);
                $request->session()->put('import_report', $report);
            }
        } catch (DataImportException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        return redirect()->route('dataimport.index')->with(['report' => $report, 'report_mode' => 'commit', 'success' => "Import complete: {$report['written']} written, {$report['skipped']} skipped, {$report['updated']} updated."]);
    }
}
