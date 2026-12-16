@extends('layouts.app')

@section('title', 'Hasil Analisis Batch — ' . $batch->batch_name)
@section('page_title', 'Hasil Analisis Impor Massal')

@section('content')
@php
    $cc = $summary['class_counts'] ?? ['No Diabetes' => 0, 'Prediabetes' => 0, 'Diabetes' => 0];
    $cp = $summary['class_percentages'] ?? ['No Diabetes' => 0, 'Prediabetes' => 0, 'Diabetes' => 0];
    $prof = $summary['clinical_profile'] ?? ['avg_bmi' => 0, 'high_bp_pct' => 0, 'high_chol_pct' => 0, 'smoker_pct' => 0, 'phys_activity_pct' => 0];
    $topShap = $summary['top_cohort_shap'] ?? [];
    $rowErrors = $summary['errors'] ?? [];
@endphp

<div class="space-y-6">
    <!-- Top Header -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2 text-xs text-slate-500 mb-1">
                <a href="{{ route('admin.import.index') }}" class="font-semibold text-teal-700 hover:underline">← Kembali ke Impor Massal</a>
                <span>·</span>
                <span class="font-mono uppercase px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-bold">{{ $batch->file_type }}</span>
                <span class="font-mono truncate max-w-[260px]">{{ $batch->original_filename }}</span>
                <span>·</span>
                <span>{{ $batch->created_at?->format('d M Y, H:i') }} WIB</span>
            </div>
            <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight truncate">{{ $batch->batch_name }}</h1>
        </div>
        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <a href="{{ route('admin.import.export', $batch) }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-teal-700 hover:bg-teal-800 text-white text-sm font-bold shadow-xs whitespace-nowrap transition">
                <svg aria-hidden="true" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                </svg>
                Unduh Hasil Analisis (CSV)
            </a>
            <form action="{{ route('admin.import.destroy', $batch) }}" method="POST" onsubmit="return confirm('Hapus batch ini beserta seluruh {{ $batch->success_rows }} hasil skrining di dalamnya secara permanen?');">
                @csrf
                @method('DELETE')
                <button type="submit" class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-white hover:bg-rose-50 text-rose-700 border border-rose-200 text-sm font-semibold whitespace-nowrap transition">
                    Hapus Batch
                </button>
            </form>
        </div>
    </div>

    <!-- 4 Semantic KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200/90 p-5 shadow-2xs">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Responden Teranalisis</p>
            <p class="text-3xl font-extrabold text-slate-900 font-mono mt-1.5">
                {{ $batch->success_rows }}<span class="text-base font-medium text-slate-400"> / {{ $batch->total_rows }}</span>
            </p>
            <p class="text-xs text-slate-500 mt-1">
                Rerata BMI kohort: <strong class="font-mono text-slate-800">{{ str_replace('.', ',', (string) $prof['avg_bmi']) }} kg/m²</strong>
            </p>
        </div>

        <div class="bg-emerald-50/70 rounded-2xl border border-emerald-200/90 p-5 shadow-2xs">
            <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-700">Tidak Diabetes (Kelas 0)</p>
            <p class="text-3xl font-extrabold text-emerald-900 font-mono mt-1.5">{{ $cc['No Diabetes'] ?? 0 }}</p>
            <p class="text-xs font-semibold text-emerald-700 mt-1 font-mono">{{ str_replace('.', ',', (string) ($cp['No Diabetes'] ?? 0)) }}% dari kohort</p>
        </div>

        <div class="bg-amber-50/70 rounded-2xl border border-amber-200/90 p-5 shadow-2xs">
            <p class="text-[11px] font-bold uppercase tracking-wider text-amber-800">Prediabetes (Kelas 1)</p>
            <p class="text-3xl font-extrabold text-amber-950 font-mono mt-1.5">{{ $cc['Prediabetes'] ?? 0 }}</p>
            <p class="text-xs font-semibold text-amber-800 mt-1 font-mono">{{ str_replace('.', ',', (string) ($cp['Prediabetes'] ?? 0)) }}% perlu kewaspadaan</p>
        </div>

        <div class="bg-rose-50/70 rounded-2xl border border-rose-200/90 p-5 shadow-2xs">
            <p class="text-[11px] font-bold uppercase tracking-wider text-rose-700">Diabetes (Kelas 2)</p>
            <p class="text-3xl font-extrabold text-rose-950 font-mono mt-1.5">{{ $cc['Diabetes'] ?? 0 }}</p>
            <p class="text-xs font-semibold text-rose-700 mt-1 font-mono">{{ str_replace('.', ',', (string) ($cp['Diabetes'] ?? 0)) }}% prioritas rujukan lab</p>
        </div>
    </div>

    <!-- Clinical Cohort Prevalence Strip -->
    <div class="bg-white rounded-2xl border border-slate-200/90 p-5 shadow-2xs">
        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-3">Profil Faktor Risiko Klinis Kohort Impor</h2>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
            <div class="rounded-xl bg-slate-50 border border-slate-200/70 px-4 py-3">
                <p class="text-xs text-slate-500">Riwayat Hipertensi</p>
                <p class="text-lg font-extrabold font-mono text-slate-900 mt-0.5">{{ str_replace('.', ',', (string) $prof['high_bp_pct']) }}%</p>
            </div>
            <div class="rounded-xl bg-slate-50 border border-slate-200/70 px-4 py-3">
                <p class="text-xs text-slate-500">Kolesterol Tinggi</p>
                <p class="text-lg font-extrabold font-mono text-slate-900 mt-0.5">{{ str_replace('.', ',', (string) $prof['high_chol_pct']) }}%</p>
            </div>
            <div class="rounded-xl bg-slate-50 border border-slate-200/70 px-4 py-3">
                <p class="text-xs text-slate-500">Riwayat Merokok</p>
                <p class="text-lg font-extrabold font-mono text-slate-900 mt-0.5">{{ str_replace('.', ',', (string) $prof['smoker_pct']) }}%</p>
            </div>
            <div class="rounded-xl bg-slate-50 border border-slate-200/70 px-4 py-3">
                <p class="text-xs text-slate-500">Aktivitas Fisik Rutin</p>
                <p class="text-lg font-extrabold font-mono text-teal-700 mt-0.5">{{ str_replace('.', ',', (string) $prof['phys_activity_pct']) }}%</p>
            </div>
        </div>
    </div>

    <!-- Analytics Charts (2-Column) -->
    @if($batch->success_rows > 0)
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200/90 p-6 shadow-2xs">
                <h2 class="text-base font-bold text-slate-900">Distribusi 3 Kelas Status Diabetes</h2>
                <p class="text-xs text-slate-500 mt-0.5">Proporsi hasil klasifikasi XGBoost (E6) pada kohort impor ini.</p>
                <div class="mt-4 h-64 relative">
                    <canvas id="batchClassChart" aria-label="Grafik distribusi tiga kelas status diabetes kohort impor"></canvas>
                </div>
            </div>

            <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200/90 p-6 shadow-2xs">
                <h2 class="text-base font-bold text-slate-900">Top-8 Faktor Paling Berpengaruh (Agregat TreeSHAP Kohort)</h2>
                <p class="text-xs text-slate-500 mt-0.5">Rerata magnitudo kontribusi <code>|SHAP|</code> lokal lintas seluruh responden dalam gelombang ini.</p>
                <div class="mt-4 h-64 relative">
                    <canvas id="batchShapChart" aria-label="Grafik agregat faktor risiko TreeSHAP kohort impor"></canvas>
                </div>
            </div>
        </div>
    @endif

    <!-- Skipped / Invalid Rows Log (if any) -->
    @if(count($rowErrors) > 0)
        <div class="bg-amber-50/80 rounded-2xl border border-amber-200 p-5">
            <h2 class="text-sm font-bold text-amber-950">Ringkasan Baris yang Dilewati ({{ count($rowErrors) }} baris)</h2>
            <p class="text-xs text-amber-800 mt-0.5 mb-3">Baris berikut tidak dimasukkan ke analisis karena data tidak lengkap, di luar rentang valid, atau tidak menyetujui UU PDP.</p>
            <div class="max-h-48 overflow-y-auto rounded-xl bg-white border border-amber-200/80 divide-y divide-amber-100 text-xs">
                @foreach($rowErrors as $err)
                    <div class="px-4 py-2 flex items-start gap-3">
                        <span class="font-mono font-bold text-amber-800 shrink-0">Baris {{ $err['row'] ?? '?' }}</span>
                        <span class="font-semibold text-slate-800 shrink-0">{{ $err['label'] ?? '-' }}:</span>
                        <span class="text-slate-600">{{ $err['reason'] ?? 'Format tidak valid' }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <!-- Individual Respondents Result Table -->
    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-3">
            <!-- Status Filter Tabs -->
            <nav aria-label="Filter status responden" class="flex flex-wrap items-center gap-1.5">
                @php
                    $tabs = [
                        null => 'Semua (' . $batch->success_rows . ')',
                        'No Diabetes' => 'Tidak Diabetes (' . ($cc['No Diabetes'] ?? 0) . ')',
                        'Prediabetes' => 'Prediabetes (' . ($cc['Prediabetes'] ?? 0) . ')',
                        'Diabetes' => 'Diabetes (' . ($cc['Diabetes'] ?? 0) . ')',
                    ];
                @endphp
                @foreach($tabs as $val => $lbl)
                    <a
                        href="{{ route('admin.import.show', array_filter(['batch' => $batch->id, 'label' => $val, 'q' => $search])) }}"
                        class="px-3 py-1.5 rounded-lg text-xs font-semibold transition {{ $labelFilter === $val ? 'bg-teal-700 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                    >
                        {{ $lbl }}
                    </a>
                @endforeach
            </nav>

            <!-- Search by Respondent Name / Pseudonym -->
            <form action="{{ route('admin.import.show', $batch) }}" method="GET" class="flex items-center gap-2">
                @if($labelFilter)
                    <input type="hidden" name="label" value="{{ $labelFilter }}">
                @endif
                <input
                    type="search"
                    name="q"
                    value="{{ $search }}"
                    placeholder="Cari nama / kode responden..."
                    class="rounded-xl border border-slate-300 px-3 py-1.5 text-xs text-slate-900 focus:border-teal-600 outline-none w-52"
                >
                <button type="submit" class="px-3 py-1.5 rounded-xl bg-slate-900 text-white text-xs font-semibold hover:bg-slate-800 transition">
                    Cari
                </button>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50/80 border-b border-slate-200/80 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <th class="py-3 px-6">Responden</th>
                        <th class="py-3 px-4">Profil Kunci</th>
                        <th class="py-3 px-4">Status Prediksi</th>
                        <th class="py-3 px-4">Probabilitas 3 Kelas</th>
                        <th class="py-3 px-4">Faktor Utama (TreeSHAP)</th>
                        <th class="py-3 px-6 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-sm">
                    @forelse($screenings as $scr)
                        @php
                            $pred = $scr->prediction;
                            $inp = $scr->input ?? [];
                            $meta = $scr->physical_meta ?? [];
                            $probs = $pred?->probabilities ?? [];
                            $topList = $pred?->shap_local['top'] ?? $pred?->shap_local['top_features'] ?? [];
                            $top1 = $topList[0] ?? null;
                            $lbl = $pred?->label ?? 'No Diabetes';
                            $badgeClass = match ($lbl) {
                                'Diabetes' => 'bg-rose-50 text-rose-700 border-rose-200',
                                'Prediabetes' => 'bg-amber-50 text-amber-800 border-amber-200',
                                default => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                            };
                        @endphp
                        <tr class="hover:bg-slate-50/80 transition">
                            <td class="py-3.5 px-6">
                                <p class="font-bold text-slate-900">{{ $scr->patient_label ?? ('SCR-' . strtoupper(substr($scr->id, 0, 8))) }}</p>
                                <p class="text-[11px] font-mono text-slate-400">SCR-{{ strtoupper(substr($scr->id, 0, 8)) }}</p>
                            </td>
                            <td class="py-3.5 px-4 text-xs text-slate-600 whitespace-nowrap">
                                <span class="font-mono font-semibold text-slate-800">BMI {{ str_replace('.', ',', (string) ($inp['BMI'] ?? '-')) }}</span>
                                @if(isset($meta['age_years']))
                                    <span>· {{ $meta['age_years'] }} thn</span>
                                @endif
                                <span class="block text-[11px] text-slate-500 mt-0.5">
                                    TD Tinggi: {{ ((int) ($inp['HighBP'] ?? 0)) === 1 ? 'Ya' : 'Tidak' }} · GenHlth: {{ $inp['GenHlth'] ?? '-' }}
                                </span>
                            </td>
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold border {{ $badgeClass }}">
                                    {{ $pred?->label_id ?? $lbl }}
                                </span>
                            </td>
                            <td class="py-3.5 px-4 font-mono text-[11px] whitespace-nowrap">
                                <span class="text-emerald-700 font-semibold">T:{{ number_format(((float) ($probs['No Diabetes'] ?? 0)) * 100, 1, ',', '.') }}%</span>
                                ·
                                <span class="text-amber-700 font-semibold">P:{{ number_format(((float) ($probs['Prediabetes'] ?? 0)) * 100, 1, ',', '.') }}%</span>
                                ·
                                <span class="text-rose-700 font-semibold">D:{{ number_format(((float) ($probs['Diabetes'] ?? 0)) * 100, 1, ',', '.') }}%</span>
                            </td>
                            <td class="py-3.5 px-4 text-xs text-slate-700">
                                @if($top1)
                                    @php $sv = (float) ($top1['shap'] ?? $top1['shap_value'] ?? 0); @endphp
                                    <span class="font-semibold">{{ $top1['feature'] }}</span>
                                    <span class="font-mono text-[11px] ml-1 {{ $sv >= 0 ? 'text-rose-700' : 'text-teal-700' }}">
                                        ({{ $sv >= 0 ? '+' : '' }}{{ number_format($sv, 3, ',', '.') }})
                                    </span>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-6 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <a href="{{ route('skrining.show', $scr) }}" class="px-2.5 py-1 rounded-lg bg-teal-50 hover:bg-teal-100 text-teal-800 text-xs font-bold transition">
                                        Detail
                                    </a>
                                    <a href="{{ route('skrining.pdf', $scr) }}" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition">
                                        PDF
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-10 px-6 text-center text-sm text-slate-500">
                                Tidak ada responden yang cocok dengan filter ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($screenings->hasPages())
            <div class="px-6 py-4 border-t border-slate-100">
                {{ $screenings->links() }}
            </div>
        @endif
    </div>
</div>

@if($batch->success_rows > 0)
<script>
document.addEventListener('DOMContentLoaded', () => {
    if (typeof Chart === 'undefined') return;

    const classCtx = document.getElementById('batchClassChart');
    if (classCtx) {
        new Chart(classCtx, {
            type: 'doughnut',
            data: {
                labels: ['Tidak Diabetes (0)', 'Prediabetes (1)', 'Diabetes (2)'],
                datasets: [{
                    data: [{{ (int) ($cc['No Diabetes'] ?? 0) }}, {{ (int) ($cc['Prediabetes'] ?? 0) }}, {{ (int) ($cc['Diabetes'] ?? 0) }}],
                    backgroundColor: ['#10b981', '#f59e0b', '#e11d48'],
                    borderWidth: 2,
                    borderColor: '#ffffff',
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: false,
                plugins: {
                    legend: { position: 'bottom', labels: { usePointStyle: true, padding: 16, font: { size: 12, weight: '600' } } }
                }
            }
        });
    }

    const shapCtx = document.getElementById('batchShapChart');
    const shapItems = @json($topShap);
    if (shapCtx && shapItems.length > 0) {
        new Chart(shapCtx, {
            type: 'bar',
            data: {
                labels: shapItems.map(i => i.feature),
                datasets: [{
                    label: 'Mean |SHAP| Kohort',
                    data: shapItems.map(i => Number(i.mean_abs_shap)),
                    backgroundColor: '#0f766e',
                    borderRadius: 6,
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                animation: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { beginAtZero: true, title: { display: true, text: 'Rata-rata |Nilai SHAP| (Log-Odds)' } },
                    y: { grid: { display: false } }
                }
            }
        });
    }
});
</script>
@endif
@endsection
