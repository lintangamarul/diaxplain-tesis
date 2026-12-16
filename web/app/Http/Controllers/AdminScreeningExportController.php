<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Models\Screening;
use App\Services\ScreeningHistoryExporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminScreeningExportController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->extractFilters($request);

        $filteredQuery = $this->buildFilteredQuery($filters);
        $totalFiltered = (clone $filteredQuery)->count();

        $counts = [
            'No Diabetes' => (clone $filteredQuery)->whereHas('prediction', fn ($q) => $q->where('label', 'No Diabetes'))->count(),
            'Prediabetes' => (clone $filteredQuery)->whereHas('prediction', fn ($q) => $q->where('label', 'Prediabetes'))->count(),
            'Diabetes' => (clone $filteredQuery)->whereHas('prediction', fn ($q) => $q->where('label', 'Diabetes'))->count(),
        ];

        $screenings = $filteredQuery
            ->with(['user', 'importBatch', 'prediction', 'latestInterpretation'])
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $batches = ImportBatch::orderByDesc('created_at')->get(['id', 'batch_name', 'success_rows']);

        return view('admin.screenings.index', [
            'screenings' => $screenings,
            'totalFiltered' => $totalFiltered,
            'counts' => $counts,
            'batches' => $batches,
            'filters' => $filters,
        ]);
    }

    public function export(Request $request, ScreeningHistoryExporter $exporter): StreamedResponse|BinaryFileResponse
    {
        $format = strtolower((string) $request->input('format', 'xlsx'));
        if (!in_array($format, ['xlsx', 'csv'], true)) {
            $format = 'xlsx';
        }

        $filters = $this->extractFilters($request);
        $screenings = $this->buildFilteredQuery($filters)
            ->with(['user', 'importBatch', 'prediction', 'latestInterpretation'])
            ->orderBy('created_at')
            ->get();

        $stamp = now()->format('Ymd_His');

        AuditLog::record(
            'admin.ekspor_seluruh_skrining',
            $format,
            [
                'format' => $format,
                'exported_rows' => $screenings->count(),
                'filters' => array_filter($filters, fn ($v) => $v !== null && $v !== ''),
            ],
            $request->user()->id
        );

        if ($format === 'csv') {
            $filename = "diaxplain_rekap_seluruh_skrining_{$stamp}.csv";
            return response()->streamDownload(function () use ($exporter, $screenings) {
                $out = fopen('php://output', 'w');
                $exporter->writeCsv($out, $screenings);
                fclose($out);
            }, $filename, [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ]);
        }

        $filterMeta = [
            'label' => $filters['label'] ?: 'Semua Kelas',
            'source' => match ($filters['source']) {
                'web' => 'Web Mandiri',
                'import' => 'Impor Massal (CSV/XLSX)',
                default => 'Semua Sumber',
            },
        ];

        $tmpXlsx = $exporter->buildXlsxFile($screenings, $filterMeta);
        $filename = "diaxplain_rekap_seluruh_skrining_{$stamp}.xlsx";

        return response()
            ->download($tmpXlsx, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }

    private function extractFilters(Request $request): array
    {
        return [
            'label' => $request->input('label'),
            'source' => $request->input('source'),
            'batch_id' => $request->input('batch_id'),
            'date_from' => $request->input('date_from'),
            'date_to' => $request->input('date_to'),
            'q' => trim((string) $request->input('q', '')),
        ];
    }

    private function buildFilteredQuery(array $filters): Builder
    {
        $query = Screening::query();

        if (in_array($filters['label'], ['No Diabetes', 'Prediabetes', 'Diabetes'], true)) {
            $query->whereHas('prediction', fn ($q) => $q->where('label', $filters['label']));
        }

        if ($filters['source'] === 'web') {
            $query->where('source', 'web');
        } elseif ($filters['source'] === 'import') {
            $query->whereIn('source', ['import_csv', 'import_xlsx']);
        }

        if (!empty($filters['batch_id'])) {
            $query->where('import_batch_id', $filters['batch_id']);
        }

        if (!empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if (!empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        if ($filters['q'] !== '') {
            $q = $filters['q'];
            $query->where(function (Builder $sub) use ($q) {
                $sub->where('patient_label', 'like', "%{$q}%")
                    ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$q}%"));
            });
        }

        return $query;
    }
}
