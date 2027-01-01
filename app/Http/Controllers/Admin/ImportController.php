<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ImportRun;
use App\Services\Import\TelsearchImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class ImportController extends Controller
{
    public function __construct(private TelsearchImportService $imports)
    {
    }

    public function index(): View
    {
        $this->imports->ensureTemplate();

        $defaultExists = Storage::disk('local')->exists(TelsearchImportService::IMPORT_PATH);
        $runs = ImportRun::query()
            ->with('user:id,name')
            ->latest()
            ->limit(20)
            ->get();

        $pendingImported = \App\Models\Expert::query()
            ->where('imported_from', 'telsearch')
            ->where('status', \App\Support\ExpertStatus::PENDING)
            ->count();

        $investorImported = \App\Models\Expert::query()
            ->where('professional_group', \App\Support\ProfessionalGroup::INVESTOR)
            ->count();

        $runPayloads = $runs->mapWithKeys(function (ImportRun $run) {
            return [(string) $run->id => $this->serializeRun($run, true)];
        })->all();

        return view('admin.import.index', [
            'defaultExists' => $defaultExists,
            'defaultPath' => 'storage/app/'.TelsearchImportService::IMPORT_PATH,
            'runs' => $runs,
            'runPayloads' => $runPayloads,
            'pendingImported' => $pendingImported,
            'investorImported' => $investorImported,
            'investorFileReady' => Storage::disk('local')->exists('imports/investoren.xlsx')
                || Storage::disk('local')->exists('imports/Investoren und Kaufinteressenten.xlsx'),
        ]);
    }

    public function storeInvestors(Request $request): RedirectResponse
    {
        $request->validate([
            'investor_file' => ['nullable', 'file', 'max:51200'],
        ]);

        $file = $request->file('investor_file');
        $path = null;

        if ($file) {
            $ext = strtolower($file->getClientOriginalExtension() ?: '');
            if ($ext !== 'xlsx') {
                return back()->withErrors(['investor_file' => 'Bitte die Investoren-Liste als XLSX hochladen.']);
            }
            Storage::disk('local')->putFileAs('imports', $file, 'investoren.xlsx');
            $path = Storage::disk('local')->path('imports/investoren.xlsx');
        } elseif (Storage::disk('local')->exists('imports/investoren.xlsx')) {
            $path = Storage::disk('local')->path('imports/investoren.xlsx');
        } elseif (Storage::disk('local')->exists('imports/Investoren und Kaufinteressenten.xlsx')) {
            $path = Storage::disk('local')->path('imports/Investoren und Kaufinteressenten.xlsx');
        }

        if (! $path || ! is_file($path)) {
            return back()->withErrors(['investor_file' => 'Bitte die Datei «Investoren und Kaufinteressenten.xlsx» hochladen.']);
        }

        try {
            $exit = Artisan::call('import:investors', ['--file' => $path]);
            $output = trim(Artisan::output());
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['investor_file' => 'Investoren-Import fehlgeschlagen: '.$e->getMessage()]);
        }

        if ($exit !== 0) {
            return back()->withErrors(['investor_file' => $output !== '' ? $output : 'Investoren-Import fehlgeschlagen.']);
        }

        return back()->with('success', $output !== '' ? $output : 'Investoren-Liste importiert. Namen bleiben standardmässig ausgeblendet.');
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $wantsJson = $request->expectsJson() || $request->ajax() || $request->boolean('ajax');

        $request->validate([
            // Some browsers send octet-stream for .xlsx — validate extension below.
            'file' => ['nullable', 'file', 'max:51200'],
            'use_default' => ['nullable', 'boolean'],
            'geocode' => ['nullable', 'boolean'],
        ]);

        $file = $request->file('file');
        $useDefault = $request->boolean('use_default');
        $geocode = $request->has('geocode') ? $request->boolean('geocode') : true;

        if ($file) {
            $ext = strtolower($file->getClientOriginalExtension() ?: '');
            if (! in_array($ext, ['xlsx', 'xls', 'csv', 'txt'], true)) {
                $message = 'Bitte eine Datei im Format XLSX, XLS oder CSV hochladen.';

                return $wantsJson
                    ? response()->json(['ok' => false, 'message' => $message], 422)
                    : back()->withErrors(['file' => $message]);
            }
        }

        if (! $file && ! $useDefault) {
            $message = 'Bitte eine Datei hochladen oder die Ablage-Datei verwenden.';

            return $wantsJson
                ? response()->json(['ok' => false, 'message' => $message], 422)
                : back()->withErrors(['file' => $message]);
        }

        if ($useDefault && ! Storage::disk('local')->exists(TelsearchImportService::IMPORT_PATH)) {
            $message = 'Keine Datei unter storage/app/imports/Basis_telsearch.xlsx gefunden.';

            return $wantsJson
                ? response()->json(['ok' => false, 'message' => $message], 422)
                : back()->withErrors(['use_default' => $message]);
        }

        try {
            $result = $this->imports->importFromUpload(
                $useDefault ? null : $file,
                $request->user()?->id,
                $geocode
            );
        } catch (Throwable $e) {
            report($e);
            $message = 'Import fehlgeschlagen: '.$e->getMessage();

            return $wantsJson
                ? response()->json(['ok' => false, 'message' => $message], 500)
                : back()->withErrors(['file' => $message]);
        }

        /** @var ImportRun $run */
        $run = $result['run'];
        $run->loadMissing('user:id,name');

        $summary = sprintf(
            'Import abgeschlossen: %d neu, %d aktualisiert, %d übersprungen, %d Fehler, %d Standorte geocodiert.',
            $result['created'],
            $result['updated'],
            $result['skipped'],
            $result['failed'],
            $result['geocoded'] ?? 0
        );

        if ($wantsJson) {
            return response()->json([
                'ok' => true,
                'message' => $summary,
                'run' => $this->serializeRun($run),
                'pending_url' => route('admin.experts.index', ['status' => 'pending']),
            ]);
        }

        return back()->with('success', $summary);
    }

    public function show(ImportRun $run): JsonResponse
    {
        $run->loadMissing('user:id,name');

        return response()->json([
            'ok' => true,
            'run' => $this->serializeRun($run, true),
        ]);
    }

    public function template(): BinaryFileResponse
    {
        $path = $this->imports->ensureTemplate();

        return response()->download($path, 'nachfolge-experten-import-vorlage.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeRun(ImportRun $run, bool $withErrors = true): array
    {
        $errors = $withErrors && is_array($run->errors) ? array_values($run->errors) : [];

        return [
            'id' => $run->id,
            'filename' => $run->filename ?: '—',
            'user' => $run->user->name ?? 'System',
            'status' => $run->status,
            'rows_total' => (int) $run->rows_total,
            'rows_created' => (int) $run->rows_created,
            'rows_updated' => (int) $run->rows_updated,
            'rows_skipped' => (int) $run->rows_skipped,
            'rows_failed' => (int) $run->rows_failed,
            'geocoded' => (int) data_get($run->meta, 'geocoded', 0),
            'errors' => $errors,
            'error_count' => count($errors),
            'started_at' => optional($run->started_at)->format('d.m.Y H:i'),
            'finished_at' => optional($run->finished_at ?? $run->created_at)->format('d.m.Y H:i'),
            'duration_sec' => ($run->started_at && $run->finished_at)
                ? max(0, $run->started_at->diffInSeconds($run->finished_at))
                : null,
        ];
    }
}
