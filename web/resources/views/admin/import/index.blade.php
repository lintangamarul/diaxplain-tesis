@extends('layouts.app')

@section('title', 'Impor Skrining Massal (Google Form CSV / XLSX)')
@section('page_title', 'Impor Skrining Massal')

@section('content')
<div class="space-y-6" x-data="{ fileName: '', submitting: false, dragging: false }">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-xs font-semibold bg-teal-50 text-teal-800 border border-teal-200 mb-1.5">
                Batch Ingestion · Google Forms CSV &amp; Excel XLSX
            </span>
            <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Impor Skrining Massal &amp; Analisis Kohort</h1>
            <p class="text-sm text-slate-500 mt-1">
                Unggah data responden dari Google Forms (<code class="font-mono text-xs bg-slate-100 px-1.5 py-0.5 rounded text-slate-700">.csv</code> atau <code class="font-mono text-xs bg-slate-100 px-1.5 py-0.5 rounded text-slate-700">.xlsx</code>) untuk dianalisis serentak menggunakan <strong>XGBoost (E6)</strong>, <strong>TreeSHAP</strong>, dan <strong>Narasi Guardrail 7-Lapis</strong>.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <a href="{{ route('admin.screenings.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-teal-50 hover:bg-teal-100 text-teal-800 text-sm font-semibold border border-teal-200 shadow-2xs whitespace-nowrap transition">
                Rekap &amp; Ekspor Semua Pengguna
            </a>
            <a href="{{ route('admin.import.template') }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white hover:bg-slate-50 text-slate-700 text-sm font-semibold border border-slate-200 shadow-2xs whitespace-nowrap transition">
                <svg aria-hidden="true" class="w-4 h-4 text-teal-700" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                </svg>
                Unduh Templat CSV
            </a>
        </div>
    </div>

    <!-- Compact KPI Strip -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200/90 p-4 shadow-2xs flex items-center justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Total Gelombang Impor</p>
                <p class="text-2xl font-extrabold text-slate-900 font-mono mt-1">{{ $totalBatches }}</p>
            </div>
            <div class="w-10 h-10 rounded-xl bg-teal-50 text-teal-700 flex items-center justify-center">
                <svg aria-hidden="true" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
            </div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200/90 p-4 shadow-2xs flex items-center justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Total Responden Dianalisis</p>
                <p class="text-2xl font-extrabold text-slate-900 font-mono mt-1">{{ $totalImportedScreenings }}</p>
            </div>
            <div class="w-10 h-10 rounded-xl bg-indigo-50 text-indigo-700 flex items-center justify-center">
                <svg aria-hidden="true" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            </div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200/90 p-4 shadow-2xs flex items-center justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Format Didukung</p>
                <p class="text-sm font-bold text-slate-900 mt-1.5">CSV &amp; XLSX (Maks. 500 Baris)</p>
                <p class="text-[11px] text-slate-500">Auto-deteksi header Google Form Indonesia</p>
            </div>
            <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center">
                <svg aria-hidden="true" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
        </div>
    </div>

    <!-- Main 2-Column Upload + Guide -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- Upload Card -->
        <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200/90 shadow-2xs p-6">
            <h2 class="text-base font-bold text-slate-900">Unggah Berkas Responden Baru</h2>
            <p class="text-xs text-slate-500 mt-1">
                Setiap baris valid otomatis dihitung BMI/kategori usianya, diprediksi dengan XGBoost, diekstrak Top-6 TreeSHAP-nya, dan langsung menampilkan dasbor analisis kohort.
            </p>

            <form
                action="{{ route('admin.import.store') }}"
                method="POST"
                enctype="multipart/form-data"
                @submit="submitting = true"
                class="mt-5 space-y-5"
            >
                @csrf

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div class="sm:col-span-2">
                        <label for="batch_name" class="block text-xs font-bold text-slate-700 mb-1.5">
                            Nama Gelombang / Survei <span class="text-rose-600">*</span>
                        </label>
                        <input
                            type="text"
                            id="batch_name"
                            name="batch_name"
                            value="{{ old('batch_name', 'Survei Google Form — ' . now()->format('d M Y')) }}"
                            required
                            maxlength="140"
                            placeholder="Mis. Survei Responden Puskesmas Semarang Gelombang 1"
                            class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 focus:border-teal-600 focus:ring-2 focus:ring-teal-500/20 outline-none transition"
                        >
                    </div>
                    <div>
                        <label for="audience" class="block text-xs font-bold text-slate-700 mb-1.5">
                            Gaya Narasi AI
                        </label>
                        <select
                            id="audience"
                            name="audience"
                            class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 bg-white focus:border-teal-600 focus:ring-2 focus:ring-teal-500/20 outline-none transition"
                        >
                            <option value="awam" @selected(old('audience', 'awam') === 'awam')>Awam (Pasien)</option>
                            <option value="nakes" @selected(old('audience') === 'nakes')>Klinis (Nakes)</option>
                        </select>
                    </div>
                </div>

                <!-- File Dropzone -->
                <div>
                    <label for="import_file" class="block text-xs font-bold text-slate-700 mb-1.5">
                        Berkas CSV / XLSX Google Forms <span class="text-rose-600">*</span>
                    </label>
                    <label
                        for="import_file"
                        @dragover.prevent="dragging = true"
                        @dragleave.prevent="dragging = false"
                        @drop.prevent="dragging = false; if ($event.dataTransfer.files.length) { $refs.fileInput.files = $event.dataTransfer.files; fileName = $event.dataTransfer.files[0].name; }"
                        :class="dragging ? 'border-teal-600 bg-teal-50/60' : 'border-slate-300 bg-slate-50/70 hover:bg-slate-50'"
                        class="flex flex-col items-center justify-center rounded-2xl border-2 border-dashed px-6 py-8 text-center cursor-pointer transition"
                    >
                        <div class="w-12 h-12 rounded-xl bg-teal-100/80 text-teal-700 flex items-center justify-center mb-3">
                            <svg aria-hidden="true" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                            </svg>
                        </div>
                        <p class="text-sm font-bold text-slate-800" x-text="fileName || 'Klik untuk memilih berkas atau seret ke sini'"></p>
                        <p class="text-xs text-slate-500 mt-1">Mendukung <code>.csv</code> (koma/titik-koma, UTF-8) dan <code>.xlsx</code> (Google Sheets / Excel) · Maks. 5 MB</p>
                        <input
                            x-ref="fileInput"
                            id="import_file"
                            name="file"
                            type="file"
                            accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                            required
                            @change="fileName = $event.target.files[0]?.name || ''"
                            class="sr-only"
                        >
                    </label>
                </div>

                <div class="rounded-xl bg-amber-50/80 border border-amber-200/80 px-4 py-3 text-xs text-amber-900 flex items-start gap-2.5">
                    <svg aria-hidden="true" class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <div>
                        <strong>Kepatuhan UU PDP:</strong> Gunakan inisial atau kode pseudonim pada kolom nama responden Google Form. Baris yang tidak menyetujui persetujuan data akan dilewati otomatis.
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 pt-1">
                    <button
                        type="submit"
                        :disabled="submitting"
                        class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-teal-700 hover:bg-teal-800 disabled:opacity-60 text-white text-sm font-bold shadow-xs transition"
                    >
                        <svg x-show="!submitting" aria-hidden="true" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                        </svg>
                        <span x-text="submitting ? 'Memproses Prediksi & TreeSHAP...' : 'Unggah & Analisis Massal Sekarang'"></span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Smart Auto-Mapping Guide -->
        <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200/90 shadow-2xs p-6 space-y-4">
            <h2 class="text-base font-bold text-slate-900">Pemetaan Otomatis Google Form</h2>
            <p class="text-xs text-slate-600 leading-relaxed">
                Importer DiaXplain secara otomatis mengenali <strong>ekspor langsung Google Forms / Google Sheets</strong> tanpa perlu mengubah jawaban teks ke angka secara manual:
            </p>
            <ul class="space-y-2.5 text-xs text-slate-700">
                <li class="flex items-start gap-2.5">
                    <span class="w-5 h-5 rounded-md bg-teal-50 text-teal-700 font-bold flex items-center justify-center shrink-0 mt-0.5">1</span>
                    <span><strong>Usia &amp; BMI Otomatis:</strong> Kolom <em>Usia (Tahun)</em> dipetakan otomatis ke skala BRFSS 1–13, dan <em>Berat (kg) + Tinggi (cm)</em> dihitung otomatis menjadi <strong>BMI</strong>.</span>
                </li>
                <li class="flex items-start gap-2.5">
                    <span class="w-5 h-5 rounded-md bg-teal-50 text-teal-700 font-bold flex items-center justify-center shrink-0 mt-0.5">2</span>
                    <span><strong>Jawaban Teks Indonesia:</strong> Menerima langsung <code>Ya / Tidak</code>, <code>Laki-laki / Perempuan</code>, skala <code>1 - Sangat Baik</code> s.d. <code>5 - Buruk</code>, maupun kode angka <code>0/1</code>.</span>
                </li>
                <li class="flex items-start gap-2.5">
                    <span class="w-5 h-5 rounded-md bg-teal-50 text-teal-700 font-bold flex items-center justify-center shrink-0 mt-0.5">3</span>
                    <span><strong>Validasi Per Baris Aman:</strong> Jika ada baris responden yang salah isi (mis. usia &lt; 18 atau BMI kosong), baris lain tetap diproses dan laporan baris bermasalah ditampilkan jelas.</span>
                </li>
                <li class="flex items-start gap-2.5">
                    <span class="w-5 h-5 rounded-md bg-teal-50 text-teal-700 font-bold flex items-center justify-center shrink-0 mt-0.5">4</span>
                    <span><strong>Hasil Analisa Langsung Muncul:</strong> Distribusi 3 kelas, Top-8 faktor risiko <strong>TreeSHAP kohort</strong>, detail SPK per orang, PDF, dan ekspor CSV siap olah untuk BAB IV tesis.</span>
                </li>
            </ul>
        </div>
    </div>

    <!-- Batch History Table -->
    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <div>
                <h2 class="text-base font-bold text-slate-900">Riwayat Gelombang Impor</h2>
                <p class="text-xs text-slate-500">Klik gelombang untuk membuka dasbor analitik kohort dan hasil prediksi tiap responden.</p>
            </div>
        </div>

        @if($batches->isEmpty())
            <div class="px-6 py-12 text-center">
                <p class="text-sm font-semibold text-slate-700">Belum ada gelombang impor yang diunggah.</p>
                <p class="text-xs text-slate-500 mt-1">Unduh templat CSV di atas atau unggah file CSV/XLSX dari Google Forms Anda untuk memulai.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50/80 border-b border-slate-200/80 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                            <th class="py-3 px-6">Nama Gelombang / Berkas</th>
                            <th class="py-3 px-4">Tanggal</th>
                            <th class="py-3 px-4 text-right">Berhasil / Total</th>
                            <th class="py-3 px-4">Distribusi Risiko Kohort</th>
                            <th class="py-3 px-4">Status</th>
                            <th class="py-3 px-6 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-sm">
                        @foreach($batches as $b)
                            @php
                                $cc = $b->summary_stats['class_counts'] ?? ['No Diabetes' => 0, 'Prediabetes' => 0, 'Diabetes' => 0];
                            @endphp
                            <tr class="hover:bg-slate-50/80 transition">
                                <td class="py-3.5 px-6">
                                    <a href="{{ route('admin.import.show', $b) }}" class="font-bold text-slate-900 hover:text-teal-700 transition">
                                        {{ $b->batch_name }}
                                    </a>
                                    <div class="text-xs text-slate-500 font-mono mt-0.5 flex items-center gap-2">
                                        <span class="uppercase px-1.5 py-0.2 rounded bg-slate-100 text-slate-600 text-[10px] font-bold">{{ $b->file_type }}</span>
                                        <span class="truncate max-w-[260px]">{{ $b->original_filename }}</span>
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 text-xs text-slate-600 whitespace-nowrap">
                                    {{ $b->created_at?->format('d M Y, H:i') }}
                                </td>
                                <td class="py-3.5 px-4 text-right font-mono text-xs whitespace-nowrap">
                                    <span class="font-bold text-slate-900">{{ $b->success_rows }}</span>
                                    <span class="text-slate-400">/ {{ $b->total_rows }}</span>
                                    @if($b->failed_rows > 0)
                                        <span class="block text-[11px] text-amber-700">{{ $b->failed_rows }} dilewati</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4">
                                    <div class="flex flex-wrap items-center gap-1.5 text-[11px] font-semibold">
                                        <span class="px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200/70">Tidak: {{ $cc['No Diabetes'] ?? 0 }}</span>
                                        <span class="px-2 py-0.5 rounded-md bg-amber-50 text-amber-800 border border-amber-200/70">Pre: {{ $cc['Prediabetes'] ?? 0 }}</span>
                                        <span class="px-2 py-0.5 rounded-md bg-rose-50 text-rose-700 border border-rose-200/70">Dia: {{ $cc['Diabetes'] ?? 0 }}</span>
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    @if($b->status === 'completed')
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">Selesai</span>
                                    @elseif($b->status === 'partial')
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200">Sebagian</span>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-rose-50 text-rose-700 border border-rose-200">Gagal</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-6 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-2">
                                        <a href="{{ route('admin.import.show', $b) }}" class="px-3 py-1.5 rounded-lg bg-teal-50 hover:bg-teal-100 text-teal-800 text-xs font-bold transition">
                                            Hasil Analisis
                                        </a>
                                        <a href="{{ route('admin.import.export', $b) }}" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition">
                                            CSV
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($batches->hasPages())
                <div class="px-6 py-4 border-t border-slate-100">
                    {{ $batches->links() }}
                </div>
            @endif
        @endif
    </div>
</div>
@endsection
