<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Services\BatchScreeningImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminImportController extends Controller
{
    public function index(): View
    {
        $batches = ImportBatch::with('user')
            ->latest()
            ->paginate(12);

        $totalImportedScreenings = (int) ImportBatch::sum('success_rows');
        $totalBatches = ImportBatch::count();

        return view('admin.import.index', [
            'batches' => $batches,
            'totalImportedScreenings' => $totalImportedScreenings,
            'totalBatches' => $totalBatches,
        ]);
    }

    public function downloadTemplate(): StreamedResponse
    {
        $headers = BatchScreeningImporter::templateHeaders();
        $rows = BatchScreeningImporter::templateSampleRows();
        $filename = 'diaxplain_template_import_gform.csv';

        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM for clean opening in Microsoft Excel & Google Sheets
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function store(Request $request, BatchScreeningImporter $importer): RedirectResponse
    {
        $validated = $request->validate([
            'batch_name' => ['required', 'string', 'min:3', 'max:140'],
            'audience' => ['required', 'string', 'in:awam,nakes'],
            'file' => ['required', 'file', 'max:5120', 'extensions:csv,txt,xlsx'],
        ], [
            'batch_name.required' => 'Nama gelombang/batch impor wajib diisi.',
            'file.required' => 'Silakan pilih berkas CSV atau XLSX hasil ekspor Google Form.',
            'file.extensions' => 'Format berkas harus berupa CSV (.csv) atau Excel (.xlsx).',
            'file.max' => 'Ukuran berkas maksimal 5 MB.',
        ]);

        @set_time_limit(300);

        try {
            $batch = $importer->import(
                admin: $request->user(),
                file: $request->file('file'),
                batchName: $validated['batch_name'],
                audience: $validated['audience'],
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['file' => $e->getMessage()]);
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['file' => 'Terjadi kendala saat memproses berkas: ' . $e->getMessage()]);
        }

        $msg = "Impor batch \"{$batch->batch_name}\" selesai: {$batch->success_rows} dari {$batch->total_rows} responden berhasil dianalisis dengan XGBoost, TreeSHAP, dan narasi tervalidasi.";
        if ($batch->failed_rows > 0) {
            $msg .= " ({$batch->failed_rows} baris dilewati — lihat rincian di bawah.)";
        }

        return redirect()
            ->route('admin.import.show', $batch)
            ->with($batch->success_rows > 0 ? 'success' : 'warning', $msg);
    }

    public function show(ImportBatch $batch, Request $request): View
    {
        $labelFilter = $request->input('label');
        $search = trim((string) $request->input('q', ''));

        $query = $batch->screenings()
            ->with(['prediction', 'latestInterpretation'])
            ->latest();

        if (in_array($labelFilter, ['No Diabetes', 'Prediabetes', 'Diabetes'], true)) {
            $query->whereHas('prediction', fn ($q) => $q->where('label', $labelFilter));
        }

        if ($search !== '') {
            $query->where('patient_label', 'like', '%' . $search . '%');
        }

        $screenings = $query->paginate(20)->withQueryString();
        $summary = $batch->summary_stats ?? [];

        return view('admin.import.show', [
            'batch' => $batch,
            'screenings' => $screenings,
            'summary' => $summary,
            'labelFilter' => $labelFilter,
            'search' => $search,
        ]);
    }

    public function exportCsv(ImportBatch $batch): StreamedResponse
    {
        $screenings = $batch->screenings()
            ->with(['prediction', 'latestInterpretation'])
            ->orderBy('created_at')
            ->get();

        $slug = preg_replace('/[^a-zA-Z0-9_-]+/', '_', strtolower($batch->batch_name)) ?: 'batch';
        $filename = "hasil_analisis_{$slug}_" . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($screenings) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'Kode_Skrining',
                'Nama_Responden',
                'Usia_Tahun',
                'Kategori_Usia_BRFSS',
                'BMI',
                'Hipertensi',
                'Kolesterol_Tinggi',
                'Kesehatan_Umum',
                'Prediksi_Kelas',
                'Label_Indonesia',
                'Prob_Tidak_Diabetes_Pct',
                'Prob_Prediabetes_Pct',
                'Prob_Diabetes_Pct',
                'Keyakinan_Model',
                'Top_3_Faktor_TreeSHAP',
                'Ringkasan_Narasi_AI',
            ]);

            foreach ($screenings as $scr) {
                $pred = $scr->prediction;
                $interp = $scr->latestInterpretation;
                $inp = $scr->input ?? [];
                $meta = $scr->physical_meta ?? [];
                $probs = $pred?->probabilities ?? [];

                $topShap = collect($pred?->shap_local['top'] ?? $pred?->shap_local['top_features'] ?? [])
                    ->take(3)
                    ->map(function ($tf) {
                        $val = (float) ($tf['shap'] ?? $tf['shap_value'] ?? 0);
                        $sign = $val >= 0 ? '+' : '';
                        return ($tf['feature'] ?? '') . " ({$sign}" . number_format($val, 3) . ')';
                    })
                    ->implode('; ');

                fputcsv($out, [
                    'SCR-' . strtoupper(substr($scr->id, 0, 8)),
                    $scr->patient_label ?? '-',
                    $meta['age_years'] ?? '-',
                    $inp['Age'] ?? '-',
                    $inp['BMI'] ?? '-',
                    ((int) ($inp['HighBP'] ?? 0)) === 1 ? 'Ya' : 'Tidak',
                    ((int) ($inp['HighChol'] ?? 0)) === 1 ? 'Ya' : 'Tidak',
                    $inp['GenHlth'] ?? '-',
                    $pred?->label ?? '-',
                    $pred?->label_id ?? '-',
                    round(((float) ($probs['No Diabetes'] ?? 0)) * 100, 1),
                    round(((float) ($probs['Prediabetes'] ?? 0)) * 100, 1),
                    round(((float) ($probs['Diabetes'] ?? 0)) * 100, 1),
                    $pred?->confidence_note ?? '-',
                    $topShap,
                    $interp?->narrative['ringkasan'] ?? '-',
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function destroy(ImportBatch $batch, Request $request): RedirectResponse
    {
        $batchName = $batch->batch_name;
        $batchId = $batch->id;
        $count = $batch->screenings()->count();

        DB::transaction(function () use ($batch) {
            $batch->screenings()->delete();
            $batch->delete();
        });

        AuditLog::record(
            'admin.hapus_impor_batch',
            $batchId,
            ['batch_name' => $batchName, 'deleted_screenings' => $count],
            $request->user()->id
        );

        return redirect()
            ->route('admin.import.index')
            ->with('success', "Batch \"{$batchName}\" beserta {$count} data skrining terkait telah dihapus permanen.");
    }
}
