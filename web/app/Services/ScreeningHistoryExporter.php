<?php

namespace App\Services;

use App\Models\Screening;
use Illuminate\Support\Collection;
use ZipArchive;

class ScreeningHistoryExporter
{
    /**
     * Write a clean UTF-8 BOM CSV stream covering all screenings with metadata,
     * 21 BRFSS features, XGBoost 3-class probabilities, Top-3 TreeSHAP, and LLM narrative.
     *
     * @param Collection<int, Screening> $screenings
     * @param resource $stream
     */
    public function writeCsv($stream, Collection $screenings): void
    {
        fwrite($stream, "\xEF\xBB\xBF");

        $headers = array_merge(
            [
                'No',
                'Kode_Skrining',
                'Tanggal_Waktu',
                'Sumber_Data',
                'Gelombang_Impor',
                'Peran_Penginput',
                'Nama_Atau_Pseudonim',
                'Gaya_Narasi',
                'Versi_Model',
                'Usia_Tahun',
                'Berat_Kg',
                'Tinggi_Cm',
            ],
            FeatureMapper::FEATURE_ORDER,
            [
                'Prediksi_Kode_012',
                'Prediksi_Kelas_EN',
                'Prediksi_Kelas_ID',
                'Prob_Tidak_Diabetes_Pct',
                'Prob_Prediabetes_Pct',
                'Prob_Diabetes_Pct',
                'Keyakinan_Model',
                'Top1_TreeSHAP',
                'Top2_TreeSHAP',
                'Top3_TreeSHAP',
                'Mode_Narasi_AI',
                'Validasi_Guardrail',
                'Ringkasan_Narasi_AI',
            ]
        );

        fputcsv($stream, $headers);

        foreach ($screenings as $idx => $scr) {
            $pred = $scr->prediction;
            $interp = $scr->latestInterpretation;
            $inp = $scr->input ?? [];
            $meta = $scr->physical_meta ?? [];
            $probs = $pred?->probabilities ?? [];
            $topShap = $this->extractTopShapStrings($pred?->shap_local ?? [], 3);

            $row = [
                $idx + 1,
                'SCR-' . strtoupper(substr($scr->id, 0, 8)),
                $scr->created_at?->format('Y-m-d H:i:s') ?? '-',
                $this->formatSourceLabel((string) $scr->source),
                $scr->importBatch?->batch_name ?? '-',
                $scr->user?->roleBadgeLabel() ?? '-',
                $this->resolveDisplayLabel($scr),
                $scr->audience ?? 'awam',
                $pred?->model_version_tag ?? 'xgb-v1.0.0',
                $meta['age_years'] ?? '',
                $meta['weight_kg'] ?? '',
                $meta['height_cm'] ?? '',
            ];

            foreach (FeatureMapper::FEATURE_ORDER as $fname) {
                $val = $inp[$fname] ?? '';
                $row[] = $fname === 'BMI' && $val !== '' ? round((float) $val, 1) : $val;
            }

            $row = array_merge($row, [
                $pred?->label_code ?? '',
                $pred?->label ?? '-',
                $pred?->label_id ?? '-',
                round(((float) ($probs['No Diabetes'] ?? 0)) * 100, 1),
                round(((float) ($probs['Prediabetes'] ?? 0)) * 100, 1),
                round(((float) ($probs['Diabetes'] ?? 0)) * 100, 1),
                $pred?->confidence_note ?? '-',
                $topShap[0] ?? '-',
                $topShap[1] ?? '-',
                $topShap[2] ?? '-',
                $this->formatNarrativeMode($interp),
                $this->formatGuardrailStatus($interp),
                $interp?->narrative['ringkasan'] ?? '-',
            ]);

            fputcsv($stream, $row);
        }
    }

    /**
     * Build a genuine, multi-sheet, styled Excel (.xlsx) workbook using pure PHP ZipArchive:
     *  - Sheet 1: Ringkasan_Analisa (KPI, class distribution, clinical risk prevalence, Top-10 Cohort TreeSHAP)
     *  - Sheet 2: Hasil_Analisa_Lengkap (All screenings across all users with probabilities, Top-3 SHAP & narrative)
     *  - Sheet 3: Data_21_Indikator_BRFSS (Clean coded 21-feature dataset ready for SPSS / Python / Thesis Appendix)
     *
     * @param Collection<int, Screening> $screenings
     * @param array<string, string> $filterMeta
     * @return string Absolute path to temporary .xlsx file (caller should delete after sending)
     */
    public function buildXlsxFile(Collection $screenings, array $filterMeta = []): string
    {
        $summaryRows = $this->buildSummarySheetRows($screenings, $filterMeta);
        $analysisRows = $this->buildAnalysisSheetRows($screenings);
        $brfssRows = $this->buildBrfssSheetRows($screenings);

        $sheets = [
            [
                'name' => 'Ringkasan_Analisa',
                'rows' => $summaryRows,
                'col_widths' => [34, 22, 18, 36],
                'header_rows' => [1, 7, 13, 21, 28],
                'freeze_top' => false,
                'auto_filter' => false,
            ],
            [
                'name' => 'Hasil_Analisa_Lengkap',
                'rows' => $analysisRows,
                'col_widths' => [6, 15, 19, 16, 26, 18, 24, 12, 14, 16, 15, 12, 12, 12, 12, 22, 22, 22, 18, 16, 52],
                'header_rows' => [1],
                'freeze_top' => true,
                'auto_filter' => true,
            ],
            [
                'name' => 'Data_21_Indikator_BRFSS',
                'rows' => $brfssRows,
                'col_widths' => array_merge([6, 15, 22, 11, 10, 10], array_fill(0, 21, 12), [13, 16]),
                'header_rows' => [1],
                'freeze_top' => true,
                'auto_filter' => true,
            ],
        ];

        $tmpPath = tempnam(sys_get_temp_dir(), 'diaxplain_export_') . '.xlsx';
        $zip = new ZipArchive();
        if ($zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal membuat berkas Excel (.xlsx) sementara.');
        }

        $zip->addFromString('[Content_Types].xml', $this->xmlContentTypes(count($sheets)));
        $zip->addFromString('_rels/.rels', $this->xmlRootRels());
        $zip->addFromString('xl/workbook.xml', $this->xmlWorkbook($sheets));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->xmlWorkbookRels(count($sheets)));
        $zip->addFromString('xl/styles.xml', $this->xmlStyles());

        foreach ($sheets as $i => $sheetSpec) {
            $sheetNum = $i + 1;
            $zip->addFromString(
                "xl/worksheets/sheet{$sheetNum}.xml",
                $this->xmlWorksheet($sheetSpec)
            );
        }

        $zip->close();
        return $tmpPath;
    }

    /**
     * @param Collection<int, Screening> $screenings
     * @param array<string, string> $filterMeta
     */
    private function buildSummarySheetRows(Collection $screenings, array $filterMeta): array
    {
        $n = $screenings->count();
        $counts = ['No Diabetes' => 0, 'Prediabetes' => 0, 'Diabetes' => 0];
        $sources = ['Web Mandiri' => 0, 'Impor Massal (CSV/XLSX)' => 0];
        $sumBmi = 0.0;
        $sumHighBp = 0;
        $sumHighChol = 0;
        $sumSmoker = 0;
        $sumPhysAct = 0;
        $shapAgg = [];

        foreach ($screenings as $scr) {
            $pred = $scr->prediction;
            $inp = $scr->input ?? [];
            $sumBmi += (float) ($inp['BMI'] ?? 0);
            $sumHighBp += (int) ($inp['HighBP'] ?? 0);
            $sumHighChol += (int) ($inp['HighChol'] ?? 0);
            $sumSmoker += (int) ($inp['Smoker'] ?? 0);
            $sumPhysAct += (int) ($inp['PhysActivity'] ?? 0);

            if (str_starts_with((string) $scr->source, 'import_')) {
                $sources['Impor Massal (CSV/XLSX)']++;
            } else {
                $sources['Web Mandiri']++;
            }

            if ($pred) {
                $lbl = $pred->label ?? 'No Diabetes';
                if (isset($counts[$lbl])) {
                    $counts[$lbl]++;
                }
                foreach (($pred->shap_local['top'] ?? $pred->shap_local['top_features'] ?? []) as $tf) {
                    $fn = (string) ($tf['feature'] ?? '');
                    if ($fn === '') {
                        continue;
                    }
                    if (!isset($shapAgg[$fn])) {
                        $shapAgg[$fn] = [
                            'feature' => $fn,
                            'label_id' => (string) ($tf['label_id'] ?? $fn),
                            'sum_abs' => 0.0,
                            'count' => 0,
                        ];
                    }
                    $shapAgg[$fn]['sum_abs'] += abs((float) ($tf['shap'] ?? $tf['shap_value'] ?? 0.0));
                    $shapAgg[$fn]['count']++;
                }
            }
        }

        $topShap = array_values($shapAgg);
        usort($topShap, fn ($a, $b) => $b['sum_abs'] <=> $a['sum_abs']);
        $topShap = array_slice($topShap, 0, 10);

        $pct = fn (int $v) => $n > 0 ? round(($v / $n) * 100, 1) : 0.0;

        $rows = [
            ['REKAPITULASI EKSPOR SKRINING DIAXPLAIN', '', '', ''],
            ['Tanggal Ekspor', now()->format('d M Y, H:i') . ' WIB', '', ''],
            ['Total Data Skrining Diekspor', $n, 'responden', ''],
            ['Filter Status / Sumber', ($filterMeta['label'] ?? 'Semua Kelas') . ' / ' . ($filterMeta['source'] ?? 'Semua Sumber'), '', ''],
            ['Catatan Etika & UU PDP', 'Alat bantu skrining awal (XGBoost + TreeSHAP + LLM), bukan diagnosis medis definitif.', '', ''],
            ['', '', '', ''],
            ['DISTRIBUSI 3 KELAS STATUS DIABETES', 'Jumlah', 'Proporsi (%)', 'Keterangan Klinis'],
            ['Tidak Diabetes (Kelas 0)', $counts['No Diabetes'], $pct($counts['No Diabetes']), 'Risiko rendah — jaga pola hidup sehat'],
            ['Prediabetes (Kelas 1)', $counts['Prediabetes'], $pct($counts['Prediabetes']), 'Perlu kewaspadaan & cek GDP/HbA1c berkala'],
            ['Diabetes (Kelas 2)', $counts['Diabetes'], $pct($counts['Diabetes']), 'Prioritas konsultasi dokter & tes laboratorium'],
            ['Total', $n, $n > 0 ? 100.0 : 0.0, 'Seluruh responden dalam cakupan ekspor'],
            ['', '', '', ''],
            ['PROFIL FAKTOR RISIKO KLINIS KOHORT', 'Nilai / Jumlah', 'Persentase (%)', 'Interpretasi'],
            ['Rerata Indeks Massa Tubuh (BMI)', $n > 0 ? round($sumBmi / $n, 1) : 0.0, '', 'Satuan kg/m²'],
            ['Riwayat Tekanan Darah Tinggi (HighBP)', $sumHighBp, $pct($sumHighBp), 'Proporsi responden dengan hipertensi'],
            ['Riwayat Kolesterol Tinggi (HighChol)', $sumHighChol, $pct($sumHighChol), 'Proporsi responden dengan kolesterol tinggi'],
            ['Riwayat Merokok (Smoker)', $sumSmoker, $pct($sumSmoker), 'Minimal 100 batang seumur hidup'],
            ['Aktivitas Fisik Rutin (PhysActivity)', $sumPhysAct, $pct($sumPhysAct), 'Olahraga 30 hari terakhir (faktor protektif)'],
            ['', '', '', ''],
            ['', '', '', ''],
            ['DISTRIBUSI SUMBER INPUT SKRINING', 'Jumlah', 'Proporsi (%)', 'Keterangan'],
            ['Formulir Web Mandiri (Pengguna/Nakes/Admin)', $sources['Web Mandiri'], $pct($sources['Web Mandiri']), 'Input langsung di aplikasi web'],
            ['Impor Massal Google Form (CSV / XLSX)', $sources['Impor Massal (CSV/XLSX)'], $pct($sources['Impor Massal (CSV/XLSX)']), 'Input kolektif melalui fitur /admin/impor'],
            ['', '', '', ''],
            ['', '', '', ''],
            ['', '', '', ''],
            ['', '', '', ''],
            ['TOP-10 FAKTOR DOMINAN (AGREGAT TREESHAP)', 'Mean |SHAP|', 'Muncul di Top-K', 'Indikator Kesehatan'],
        ];

        foreach ($topShap as $item) {
            $rows[] = [
                $item['feature'],
                $n > 0 ? round($item['sum_abs'] / $n, 4) : 0.0,
                $item['count'],
                $item['label_id'],
            ];
        }

        return $rows;
    }

    /**
     * @param Collection<int, Screening> $screenings
     */
    private function buildAnalysisSheetRows(Collection $screenings): array
    {
        $rows = [[
            'No',
            'Kode_Skrining',
            'Tanggal_Waktu',
            'Sumber_Data',
            'Gelombang_Impor',
            'Peran_Penginput',
            'Nama_Atau_Pseudonim',
            'Gaya_Narasi',
            'Versi_Model',
            'Prediksi_Kelas',
            'Label_Indonesia',
            'Prob_Tidak_Dia_%',
            'Prob_Prediabetes_%',
            'Prob_Diabetes_%',
            'Keyakinan',
            'Top1_TreeSHAP',
            'Top2_TreeSHAP',
            'Top3_TreeSHAP',
            'Mode_Narasi_AI',
            'Validasi_Guardrail',
            'Ringkasan_Narasi_AI',
        ]];

        foreach ($screenings as $idx => $scr) {
            $pred = $scr->prediction;
            $interp = $scr->latestInterpretation;
            $probs = $pred?->probabilities ?? [];
            $topShap = $this->extractTopShapStrings($pred?->shap_local ?? [], 3);

            $rows[] = [
                $idx + 1,
                'SCR-' . strtoupper(substr($scr->id, 0, 8)),
                $scr->created_at?->format('Y-m-d H:i:s') ?? '-',
                $this->formatSourceLabel((string) $scr->source),
                $scr->importBatch?->batch_name ?? '-',
                $scr->user?->roleBadgeLabel() ?? '-',
                $this->resolveDisplayLabel($scr),
                $scr->audience ?? 'awam',
                $pred?->model_version_tag ?? 'xgb-v1.0.0',
                $pred?->label ?? '-',
                $pred?->label_id ?? '-',
                round(((float) ($probs['No Diabetes'] ?? 0)) * 100, 1),
                round(((float) ($probs['Prediabetes'] ?? 0)) * 100, 1),
                round(((float) ($probs['Diabetes'] ?? 0)) * 100, 1),
                $pred?->confidence_note ?? '-',
                $topShap[0] ?? '-',
                $topShap[1] ?? '-',
                $topShap[2] ?? '-',
                $this->formatNarrativeMode($interp),
                $this->formatGuardrailStatus($interp),
                $interp?->narrative['ringkasan'] ?? '-',
            ];
        }

        return $rows;
    }

    /**
     * @param Collection<int, Screening> $screenings
     */
    private function buildBrfssSheetRows(Collection $screenings): array
    {
        $header = array_merge(
            ['No', 'Kode_Skrining', 'Nama_Atau_Pseudonim', 'Usia_Tahun', 'Berat_Kg', 'Tinggi_Cm'],
            FeatureMapper::FEATURE_ORDER,
            ['Prediksi_012', 'Label_Prediksi']
        );
        $rows = [$header];

        foreach ($screenings as $idx => $scr) {
            $pred = $scr->prediction;
            $inp = $scr->input ?? [];
            $meta = $scr->physical_meta ?? [];

            $r = [
                $idx + 1,
                'SCR-' . strtoupper(substr($scr->id, 0, 8)),
                $this->resolveDisplayLabel($scr),
                isset($meta['age_years']) ? (int) $meta['age_years'] : '',
                isset($meta['weight_kg']) ? round((float) $meta['weight_kg'], 1) : '',
                isset($meta['height_cm']) ? round((float) $meta['height_cm'], 1) : '',
            ];

            foreach (FeatureMapper::FEATURE_ORDER as $fname) {
                $v = $inp[$fname] ?? 0;
                $r[] = $fname === 'BMI' ? round((float) $v, 1) : (int) round((float) $v);
            }

            $r[] = $pred ? (int) $pred->label_code : '';
            $r[] = $pred?->label_id ?? '-';
            $rows[] = $r;
        }

        return $rows;
    }

    private function resolveDisplayLabel(Screening $scr): string
    {
        if (!empty($scr->patient_label)) {
            return (string) $scr->patient_label;
        }
        if ($scr->user) {
            return $scr->user->displayName();
        }
        return 'SCR-' . strtoupper(substr($scr->id, 0, 8));
    }

    private function formatSourceLabel(string $source): string
    {
        return match ($source) {
            'import_csv' => 'Impor CSV',
            'import_xlsx' => 'Impor XLSX',
            default => 'Web Mandiri',
        };
    }

    private function formatNarrativeMode(mixed $interp): string
    {
        if (!$interp) {
            return '-';
        }
        if ($interp->used_fallback || ($interp->provider === 'template_fallback')) {
            return 'Templat Deterministik';
        }
        return trim(($interp->provider ?? 'LLM') . ' (' . ($interp->model_name ?? '-') . ')');
    }

    private function formatGuardrailStatus(mixed $interp): string
    {
        if (!$interp) {
            return '-';
        }
        $passed = $interp->validation['passed'] ?? true;
        return $passed ? 'Lulus 7-Lapis' : 'Fallback Aman';
    }

    /**
     * @return list<string>
     */
    private function extractTopShapStrings(array $shapLocal, int $limit): array
    {
        $items = $shapLocal['top'] ?? $shapLocal['top_features'] ?? [];
        $out = [];
        foreach (array_slice($items, 0, $limit) as $tf) {
            $fname = (string) ($tf['feature'] ?? '');
            $val = (float) ($tf['shap'] ?? $tf['shap_value'] ?? 0.0);
            $sign = $val >= 0 ? '+' : '';
            $out[] = "{$fname} ({$sign}" . number_format($val, 3) . ')';
        }
        return $out;
    }

    // -------------------------------------------------------------------------
    // Minimal Valid OOXML Generators (Excel 2007+ / LibreOffice / Google Sheets)
    // -------------------------------------------------------------------------

    private function colLetter(int $colIndex): string
    {
        $letter = '';
        $n = $colIndex + 1;
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $letter = chr(65 + $rem) . $letter;
            $n = intdiv($n - 1, 26);
        }
        return $letter;
    }

    private function esc(string $val): string
    {
        // Strip invalid XML control chars
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $val) ?? $val;
        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function xmlContentTypes(int $sheetCount): string
    {
        $overrides = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $overrides .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . $overrides
            . '</Types>';
    }

    private function xmlRootRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private function xmlWorkbook(array $sheets): string
    {
        $xmlSheets = '';
        foreach ($sheets as $i => $s) {
            $id = $i + 1;
            $xmlSheets .= '<sheet name="' . $this->esc($s['name']) . '" sheetId="' . $id . '" r:id="rId' . $id . '"/>';
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . $xmlSheets . '</sheets>'
            . '</workbook>';
    }

    private function xmlWorkbookRels(int $sheetCount): string
    {
        $rels = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $rels .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
        }
        $styleId = $sheetCount + 1;
        $rels .= '<Relationship Id="rId' . $styleId . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $rels
            . '</Relationships>';
    }

    private function xmlStyles(): string
    {
        // Style 0: default | Style 1: Clinical Teal header (bold white on #0F766E) | Style 2: Body cell with thin border | Style 3: Zebra tint body cell
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2">'
            . '  <font><sz val="10"/><name val="Calibri"/><color rgb="FF1E293B"/></font>'
            . '  <font><b/><sz val="10"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font>'
            . '</fonts>'
            . '<fills count="4">'
            . '  <fill><patternFill patternType="none"/></fill>'
            . '  <fill><patternFill patternType="gray125"/></fill>'
            . '  <fill><patternFill patternType="solid"><fgColor rgb="FF0F766E"/><bgColor indexed="64"/></patternFill></fill>'
            . '  <fill><patternFill patternType="solid"><fgColor rgb="FFF8FAFC"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '  <border><left/><right/><top/><bottom/><diagonal/></border>'
            . '  <border>'
            . '    <left style="thin"><color rgb="FFE2E8F0"/></left>'
            . '    <right style="thin"><color rgb="FFE2E8F0"/></right>'
            . '    <top style="thin"><color rgb="FFE2E8F0"/></top>'
            . '    <bottom style="thin"><color rgb="FFE2E8F0"/></bottom>'
            . '    <diagonal/>'
            . '  </border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="4">'
            . '  <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '  <xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
            . '  <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
            . '  <xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
            . '</cellXfs>'
            . '</styleSheet>';
    }

    private function xmlWorksheet(array $spec): string
    {
        $rows = $spec['rows'];
        $headerRows = $spec['header_rows'] ?? [1];
        $colWidths = $spec['col_widths'] ?? [];
        $freezeTop = !empty($spec['freeze_top']);
        $autoFilter = !empty($spec['auto_filter']);

        $viewsXml = $freezeTop
            ? '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            : '<sheetViews><sheetView workbookViewId="0"/></sheetViews>';

        $colsXml = '';
        if (count($colWidths) > 0) {
            $colsXml = '<cols>';
            foreach ($colWidths as $cIdx => $w) {
                $cNum = $cIdx + 1;
                $colsXml .= '<col min="' . $cNum . '" max="' . $cNum . '" width="' . $w . '" customWidth="1"/>';
            }
            $colsXml .= '</cols>';
        }

        $maxCols = 1;
        $sheetDataXml = '<sheetData>';
        foreach ($rows as $rIdx => $row) {
            $rNum = $rIdx + 1;
            $isHeader = in_array($rNum, $headerRows, true);
            $styleId = $isHeader ? 1 : (($rNum % 2 === 0) ? 2 : 3);
            $htAttr = $isHeader ? ' ht="22" customHeight="1"' : '';
            $maxCols = max($maxCols, count($row));

            $sheetDataXml .= '<row r="' . $rNum . '"' . $htAttr . '>';
            foreach ($row as $cIdx => $val) {
                $ref = $this->colLetter($cIdx) . $rNum;
                if ($val === '' || $val === null) {
                    $sheetDataXml .= '<c r="' . $ref . '" s="' . $styleId . '"/>';
                } elseif (is_int($val) || is_float($val)) {
                    $sheetDataXml .= '<c r="' . $ref . '" s="' . $styleId . '"><v>' . $val . '</v></c>';
                } else {
                    $sheetDataXml .= '<c r="' . $ref . '" t="inlineStr" s="' . $styleId . '"><is><t>' . $this->esc((string) $val) . '</t></is></c>';
                }
            }
            $sheetDataXml .= '</row>';
        }
        $sheetDataXml .= '</sheetData>';

        $filterXml = '';
        if ($autoFilter && count($rows) > 0) {
            $lastCol = $this->colLetter($maxCols - 1);
            $lastRow = count($rows);
            $filterXml = '<autoFilter ref="A1:' . $lastCol . $lastRow . '"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . $viewsXml
            . $colsXml
            . $sheetDataXml
            . $filterXml
            . '</worksheet>';
    }
}
