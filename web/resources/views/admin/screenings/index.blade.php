@extends('layouts.app')

@section('title', 'Rekap & Ekspor Skrining Seluruh Pengguna')
@section('page_title', 'Rekap & Ekspor Skrining')

@section('content')
@php
    $exportParams = array_filter([
        'label' => $filters['label'] ?? null,
        'source' => $filters['source'] ?? null,
        'batch_id' => $filters['batch_id'] ?? null,
        'date_from' => $filters['date_from'] ?? null,
        'date_to' => $filters['date_to'] ?? null,
        'q' => $filters['q'] ?? null,
    ], fn ($v) => $v !== null && $v !== '');
    $hasActiveFilters = count($exportParams) > 0;
@endphp

<div class="space-y-6">
    <!-- Header & Primary Export Actions -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-xs font-semibold bg-indigo-50 text-indigo-800 border border-indigo-200 mb-1.5">
                Rekap Lintas Pengguna · Lampiran &amp; Analisa Tesis
            </span>
            <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Rekap &amp; Ekspor Riwayat Seluruh Pengguna</h1>
            <p class="text-sm text-slate-500 mt-1">
                Gabungkan seluruh hasil skrining (input mandiri pengguna, tenaga medis, maupun impor Google Forms) ke dalam satu berkas <strong>Excel 3-Sheet (.xlsx)</strong> atau <strong>CSV (.csv)</strong> siap lampiran &amp; olah data.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <a
                href="{{ route('admin.screenings.export', array_merge($exportParams, ['format' => 'xlsx'])) }}"
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-teal-700 hover:bg-teal-800 text-white text-sm font-bold shadow-xs whitespace-nowrap transition"
            >
                <svg aria-hidden="true" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                Unduh Excel (.xlsx · 3 Sheet)
            </a>
            <a
                href="{{ route('admin.screenings.export', array_merge($exportParams, ['format' => 'csv'])) }}"
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 text-sm font-semibold shadow-2xs whitespace-nowrap transition"
            >
                <svg aria-hidden="true" class="w-4 h-4 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                </svg>
                Unduh CSV (.csv)
            </a>
        </div>
    </div>

    <!-- 3-Sheet Excel Content Preview Banner -->
    <div class="bg-white rounded-2xl border border-slate-200/90 p-4 shadow-2xs grid grid-cols-1 md:grid-cols-3 gap-3 text-xs">
        <div class="rounded-xl bg-slate-50 border border-slate-200/70 px-3.5 py-2.5">
            <p class="font-bold text-teal-800">Sheet 1 · Ringkasan_Analisa</p>
            <p class="text-slate-600 mt-0.5">Rekap distribusi 3 kelas, profil faktor risiko klinis, sumber data, dan Top-10 agregat TreeSHAP.</p>
        </div>
        <div class="rounded-xl bg-slate-50 border border-slate-200/70 px-3.5 py-2.5">
            <p class="font-bold text-teal-800">Sheet 2 · Hasil_Analisa_Lengkap</p>
            <p class="text-slate-600 mt-0.5">Seluruh responden lintas pengguna lengkap dengan probabilitas 3 kelas, Top-3 SHAP, status guardrail, dan narasi AI.</p>
        </div>
        <div class="rounded-xl bg-slate-50 border border-slate-200/70 px-3.5 py-2.5">
            <p class="font-bold text-teal-800">Sheet 3 · Data_21_Indikator_BRFSS</p>
            <p class="text-slate-600 mt-0.5">Matriks numerik 21 fitur BRFSS + Usia/BB/TB + kode prediksi (0/1/2) siap olah SPSS, Python, atau Lampiran Tesis.</p>
        </div>
    </div>

    <!-- 4 Semantic KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200/90 p-5 shadow-2xs">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">
                {{ $hasActiveFilters ? 'Total Data (Terfilter)' : 'Total Seluruh Skrining' }}
            </p>
            <p class="text-3xl font-extrabold text-slate-900 font-mono mt-1.5">{{ $totalFiltered }}</p>
            <p class="text-xs text-slate-500 mt-1">Siap diekspor dalam 1 berkas</p>
        </div>
        <div class="bg-emerald-50/70 rounded-2xl border border-emerald-200/90 p-5 shadow-2xs">
            <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-700">Tidak Diabetes (0)</p>
            <p class="text-3xl font-extrabold text-emerald-900 font-mono mt-1.5">{{ $counts['No Diabetes'] }}</p>
            <p class="text-xs font-semibold text-emerald-700 mt-1 font-mono">
                {{ $totalFiltered > 0 ? number_format(($counts['No Diabetes'] / $totalFiltered) * 100, 1, ',', '.') : '0,0' }}%
            </p>
        </div>
        <div class="bg-amber-50/70 rounded-2xl border border-amber-200/90 p-5 shadow-2xs">
            <p class="text-[11px] font-bold uppercase tracking-wider text-amber-800">Prediabetes (1)</p>
            <p class="text-3xl font-extrabold text-amber-950 font-mono mt-1.5">{{ $counts['Prediabetes'] }}</p>
            <p class="text-xs font-semibold text-amber-800 mt-1 font-mono">
                {{ $totalFiltered > 0 ? number_format(($counts['Prediabetes'] / $totalFiltered) * 100, 1, ',', '.') : '0,0' }}%
            </p>
        </div>
        <div class="bg-rose-50/70 rounded-2xl border border-rose-200/90 p-5 shadow-2xs">
            <p class="text-[11px] font-bold uppercase tracking-wider text-rose-700">Diabetes (2)</p>
            <p class="text-3xl font-extrabold text-rose-950 font-mono mt-1.5">{{ $counts['Diabetes'] }}</p>
            <p class="text-xs font-semibold text-rose-700 mt-1 font-mono">
                {{ $totalFiltered > 0 ? number_format(($counts['Diabetes'] / $totalFiltered) * 100, 1, ',', '.') : '0,0' }}%
            </p>
        </div>
    </div>

    <!-- Filter Toolbar -->
    <form action="{{ route('admin.screenings.index') }}" method="GET" class="bg-white rounded-2xl border border-slate-200/90 p-4 shadow-2xs">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
            <div>
                <label for="f_label" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Status Kelas</label>
                <select id="f_label" name="label" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs bg-white text-slate-800 focus:border-teal-600 outline-none">
                    <option value="">Semua Status</option>
                    <option value="No Diabetes" @selected(($filters['label'] ?? '') === 'No Diabetes')>Tidak Diabetes</option>
                    <option value="Prediabetes" @selected(($filters['label'] ?? '') === 'Prediabetes')>Prediabetes</option>
                    <option value="Diabetes" @selected(($filters['label'] ?? '') === 'Diabetes')>Diabetes</option>
                </select>
            </div>

            <div>
                <label for="f_source" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Sumber Data</label>
                <select id="f_source" name="source" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs bg-white text-slate-800 focus:border-teal-600 outline-none">
                    <option value="">Semua Sumber</option>
                    <option value="web" @selected(($filters['source'] ?? '') === 'web')>Web Mandiri</option>
                    <option value="import" @selected(($filters['source'] ?? '') === 'import')>Impor Massal (CSV/XLSX)</option>
                </select>
            </div>

            <div>
                <label for="f_batch" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Gelombang Impor</label>
                <select id="f_batch" name="batch_id" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs bg-white text-slate-800 focus:border-teal-600 outline-none">
                    <option value="">Semua Gelombang</option>
                    @foreach($batches as $b)
                        <option value="{{ $b->id }}" @selected(($filters['batch_id'] ?? '') === $b->id)>{{ $b->batch_name }} ({{ $b->success_rows }})</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="f_from" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Dari Tanggal</label>
                <input id="f_from" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs text-slate-800 focus:border-teal-600 outline-none">
            </div>

            <div>
                <label for="f_q" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Nama / Pseudonim</label>
                <input id="f_q" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Cari nama/kode..." class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs text-slate-800 focus:border-teal-600 outline-none">
            </div>

            <div class="flex items-center gap-2">
                <button type="submit" class="flex-1 px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition">
                    Terapkan
                </button>
                @if($hasActiveFilters)
                    <a href="{{ route('admin.screenings.index') }}" class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition">
                        Reset
                    </a>
                @endif
            </div>
        </div>
    </form>

    <!-- Global Screenings Data Table -->
    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50/80 border-b border-slate-200/80 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <th class="py-3 px-5">Kode &amp; Tanggal</th>
                        <th class="py-3 px-4">Pengguna / Responden</th>
                        <th class="py-3 px-4">Sumber</th>
                        <th class="py-3 px-4">Indikator Kunci</th>
                        <th class="py-3 px-4">Status &amp; Probabilitas</th>
                        <th class="py-3 px-4">Top-1 SHAP</th>
                        <th class="py-3 px-5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-sm">
                    @forelse($screenings as $scr)
                        @php
                            $pred = $scr->prediction;
                            $inp = $scr->input ?? [];
                            $probs = $pred?->probabilities ?? [];
                            $lbl = $pred?->label ?? 'No Diabetes';
                            $topList = $pred?->shap_local['top'] ?? $pred?->shap_local['top_features'] ?? [];
                            $top1 = $topList[0] ?? null;
                            $badgeClass = match ($lbl) {
                                'Diabetes' => 'bg-rose-50 text-rose-700 border-rose-200',
                                'Prediabetes' => 'bg-amber-50 text-amber-800 border-amber-200',
                                default => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                            };
                            $topProb = max((float) ($probs['No Diabetes'] ?? 0), (float) ($probs['Prediabetes'] ?? 0), (float) ($probs['Diabetes'] ?? 0));
                        @endphp
                        <tr class="hover:bg-slate-50/80 transition">
                            <td class="py-3.5 px-5 whitespace-nowrap">
                                <p class="font-mono text-xs font-bold text-slate-900">SCR-{{ strtoupper(substr($scr->id, 0, 8)) }}</p>
                                <p class="text-[11px] text-slate-500 mt-0.5">{{ $scr->created_at?->format('d M Y, H:i') }}</p>
                            </td>
                            <td class="py-3.5 px-4">
                                <p class="font-bold text-slate-900 text-xs">{{ $scr->patient_label ?: ($scr->user?->displayName() ?? '-') }}</p>
                                <p class="text-[11px] text-slate-500 mt-0.5">
                                    Oleh: {{ $scr->user?->displayName() ?? '-' }} ({{ $scr->user?->roleBadgeLabel() ?? '-' }})
                                </p>
                            </td>
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                @if(str_starts_with((string) $scr->source, 'import_'))
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200/80">
                                        Impor {{ strtoupper(str_replace('import_', '', (string) $scr->source)) }}
                                    </span>
                                    @if($scr->importBatch)
                                        <a href="{{ route('admin.import.show', $scr->importBatch) }}" class="block text-[11px] text-teal-700 hover:underline truncate max-w-[140px] mt-0.5">
                                            {{ $scr->importBatch->batch_name }}
                                        </a>
                                    @endif
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 text-slate-700 border border-slate-200/80">
                                        Web Mandiri
                                    </span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-xs text-slate-600 whitespace-nowrap">
                                <span class="font-mono font-semibold text-slate-800">BMI {{ str_replace('.', ',', (string) ($inp['BMI'] ?? '-')) }}</span>
                                · TD: {{ ((int) ($inp['HighBP'] ?? 0)) === 1 ? 'Ya' : 'Tidak' }}
                                · GenHlth: {{ $inp['GenHlth'] ?? '-' }}
                            </td>
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold border {{ $badgeClass }}">
                                    {{ $pred?->label_id ?? $lbl }}
                                </span>
                                <span class="ml-1.5 font-mono text-xs text-slate-600">{{ number_format($topProb * 100, 1, ',', '.') }}%</span>
                            </td>
                            <td class="py-3.5 px-4 text-xs whitespace-nowrap">
                                @if($top1)
                                    @php $sv = (float) ($top1['shap'] ?? $top1['shap_value'] ?? 0); @endphp
                                    <span class="font-semibold text-slate-800">{{ $top1['feature'] }}</span>
                                    <span class="font-mono text-[11px] {{ $sv >= 0 ? 'text-rose-700' : 'text-teal-700' }}">({{ $sv >= 0 ? '+' : '' }}{{ number_format($sv, 3, ',', '.') }})</span>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <a href="{{ route('skrining.show', $scr) }}" class="px-2.5 py-1 rounded-lg bg-teal-50 hover:bg-teal-100 text-teal-800 text-xs font-bold transition">Detail</a>
                                    <a href="{{ route('skrining.pdf', $scr) }}" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition">PDF</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-10 px-6 text-center text-sm text-slate-500">
                                Belum ada data skrining yang sesuai dengan filter.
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
@endsection
