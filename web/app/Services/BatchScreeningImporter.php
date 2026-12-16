<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use ZipArchive;

class BatchScreeningImporter
{
    public const MAX_ROWS_PER_BATCH = 500;

    public function __construct(
        private ScreeningService $screeningService
    ) {}

    /**
     * Canonical CSV template headers (directly compatible with Google Forms export or Excel).
     */
    public static function templateHeaders(): array
    {
        return [
            'Nama_Responden',
            'Persetujuan_UU_PDP',
            'Sex',
            'Usia_Tahun',
            'Berat_Kg',
            'Tinggi_Cm',
            'HighBP',
            'HighChol',
            'CholCheck',
            'Smoker',
            'Stroke',
            'HeartDiseaseorAttack',
            'PhysActivity',
            'Fruits',
            'Veggies',
            'HvyAlcoholConsump',
            'AnyHealthcare',
            'NoDocbcCost',
            'GenHlth',
            'MentHlth',
            'PhysHlth',
            'DiffWalk',
            'Education',
            'Income',
        ];
    }

    /**
     * Sample rows for downloadable template (mix of human-readable Google Form answers & numeric codes).
     */
    public static function templateSampleRows(): array
    {
        return [
            [
                'RESP-001 (Andi)',
                'Setuju',
                'Laki-laki',
                '31',
                '65',
                '171',
                'Tidak',
                'Tidak',
                'Ya',
                'Tidak',
                'Tidak',
                'Tidak',
                'Ya',
                'Ya',
                'Ya',
                'Tidak',
                'Ya',
                'Tidak',
                '1 - Sangat Baik',
                '0',
                '0',
                'Tidak',
                '6 - Sarjana (S1/D4) atau lebih tinggi',
                '6 - Tingkat 6',
            ],
            [
                'RESP-002 (Siti)',
                'Setuju',
                'Perempuan',
                '54',
                '76',
                '158',
                'Ya',
                'Ya',
                'Ya',
                'Tidak',
                'Tidak',
                'Tidak',
                'Tidak',
                'Tidak',
                'Ya',
                'Tidak',
                'Ya',
                'Tidak',
                '3 - Baik / Cukup',
                '4',
                '5',
                'Tidak',
                '4 - Tamat SMA / SMK / Sederajat',
                '4 - Tingkat 4',
            ],
            [
                'RESP-003 (Harto)',
                'Setuju',
                'Laki-laki',
                '66',
                '94',
                '162',
                'Ya',
                'Ya',
                'Ya',
                'Ya',
                'Tidak',
                'Ya',
                'Tidak',
                'Tidak',
                'Tidak',
                'Tidak',
                'Ya',
                'Ya',
                '4 - Kurang Baik',
                '8',
                '14',
                'Ya',
                '3 - SMP / SMA belum tamat',
                '2 - Tingkat 2',
            ],
        ];
    }

    /**
     * Parse uploaded CSV or XLSX file, map all rows, run XGBoost + TreeSHAP + LLM per row,
     * and persist an ImportBatch with aggregated cohort analytics.
     */
    public function import(
        User $admin,
        UploadedFile $file,
        string $batchName,
        string $audience = 'awam'
    ): ImportBatch {
        $ext = strtolower($file->getClientOriginalExtension() ?: 'csv');
        $fileType = $ext === 'xlsx' ? 'xlsx' : 'csv';

        $rawRows = $fileType === 'xlsx'
            ? $this->parseXlsx($file->getRealPath())
            : $this->parseCsv($file->getRealPath());

        if (count($rawRows) < 2) {
            throw new \InvalidArgumentException('Berkas tidak memiliki baris data (minimal 1 baris header dan 1 baris responden).');
        }

        $headerRow = array_shift($rawRows);
        $columnMap = $this->resolveColumnMap($headerRow);

        // Filter out completely empty trailing rows
        $dataRows = array_values(array_filter($rawRows, function (array $row): bool {
            foreach ($row as $cell) {
                if (trim((string) $cell) !== '') {
                    return true;
                }
            }
            return false;
        }));

        if (count($dataRows) === 0) {
            throw new \InvalidArgumentException('Semua baris responden pada berkas kosong.');
        }

        if (count($dataRows) > self::MAX_ROWS_PER_BATCH) {
            throw new \InvalidArgumentException(
                'Jumlah baris melebihi batas ' . self::MAX_ROWS_PER_BATCH . ' responden per batch. Silakan pecah berkas menjadi beberapa gelombang.'
            );
        }

        $batch = ImportBatch::create([
            'id' => (string) Str::uuid(),
            'user_id' => $admin->id,
            'batch_name' => trim($batchName),
            'original_filename' => $file->getClientOriginalName(),
            'file_type' => $fileType,
            'audience' => in_array($audience, ['awam', 'nakes'], true) ? $audience : 'awam',
            'total_rows' => count($dataRows),
            'success_rows' => 0,
            'failed_rows' => 0,
            'summary_stats' => [],
            'status' => 'processing',
        ]);

        $successCount = 0;
        $failedCount = 0;
        $errors = [];
        $createdScreenings = [];

        foreach ($dataRows as $idx => $row) {
            $excelRowNum = $idx + 2; // Row 1 is header
            try {
                $parsed = $this->mapRowToScreeningPayload($row, $columnMap, $idx + 1);

                $screening = $this->screeningService->createAndAssess(
                    user: $admin,
                    features: $parsed['features'],
                    physicalMeta: $parsed['physical_meta'],
                    patientLabel: $parsed['patient_label'],
                    audience: $batch->audience,
                    source: 'import_' . $fileType,
                    importBatchId: $batch->id,
                );

                $createdScreenings[] = $screening;
                $successCount++;
            } catch (\Throwable $e) {
                $failedCount++;
                $errors[] = [
                    'row' => $excelRowNum,
                    'label' => $this->extractCell($row, $columnMap['patient_label'] ?? null) ?: ('Baris #' . $excelRowNum),
                    'reason' => $e->getMessage(),
                ];
            }
        }

        $summaryStats = $this->computeCohortSummary($createdScreenings, $errors, $columnMap);
        $status = $successCount === 0
            ? 'failed'
            : ($failedCount > 0 ? 'partial' : 'completed');

        $batch->update([
            'success_rows' => $successCount,
            'failed_rows' => $failedCount,
            'summary_stats' => $summaryStats,
            'status' => $status,
        ]);

        AuditLog::record(
            'admin.impor_batch',
            $batch->id,
            [
                'batch_name' => $batch->batch_name,
                'file_type' => $fileType,
                'total_rows' => $batch->total_rows,
                'success_rows' => $successCount,
                'failed_rows' => $failedCount,
            ],
            $admin->id
        );

        return $batch->fresh();
    }

    /**
     * Parse CSV with UTF-8 BOM handling and auto delimiter detection (',' vs ';').
     *
     * @return list<list<string>>
     */
    public function parseCsv(string $path): array
    {
        $content = file_get_contents($path);
        if ($content === false) {
            throw new \InvalidArgumentException('Gagal membaca berkas CSV.');
        }

        // Strip UTF-8 BOM if exported from Excel / Google Sheets
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;

        // Detect delimiter from first non-empty line
        $firstLine = strtok($content, "\r\n") ?: '';
        $commaCount = substr_count($firstLine, ',');
        $semiCount = substr_count($firstLine, ';');
        $delimiter = ($semiCount > $commaCount) ? ';' : ',';

        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $content);
        rewind($stream);

        $rows = [];
        while (($data = fgetcsv($stream, 0, $delimiter)) !== false) {
            $rows[] = array_map(fn ($v) => trim((string) $v), $data);
        }
        fclose($stream);

        return $rows;
    }

    /**
     * Native pure-PHP XLSX parser using ZipArchive + SimpleXML (no external Composer package required).
     *
     * @return list<list<string>>
     */
    public function parseXlsx(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \InvalidArgumentException('Berkas XLSX tidak valid atau rusak.');
        }

        // 1. Load shared strings table if present
        $sharedStrings = [];
        $sharedXmlStr = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXmlStr !== false) {
            $sxml = @simplexml_load_string($sharedXmlStr);
            if ($sxml !== false) {
                $sxml->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                foreach ($sxml->si as $si) {
                    $text = '';
                    if (isset($si->t)) {
                        $text = (string) $si->t;
                    } else {
                        foreach ($si->r as $run) {
                            $text .= (string) $run->t;
                        }
                    }
                    $sharedStrings[] = trim($text);
                }
            }
        }

        // 2. Locate first worksheet (usually xl/worksheets/sheet1.xml)
        $sheetXmlStr = $zip->getFromName('xl/worksheets/sheet1.xml');
        if ($sheetXmlStr === false) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (preg_match('#^xl/worksheets/sheet\d+\.xml$#i', (string) $name)) {
                    $sheetXmlStr = $zip->getFromName($name);
                    break;
                }
            }
        }
        $zip->close();

        if ($sheetXmlStr === false) {
            throw new \InvalidArgumentException('Worksheet tidak ditemukan di dalam berkas XLSX.');
        }

        $sheet = @simplexml_load_string($sheetXmlStr);
        if ($sheet === false || !isset($sheet->sheetData)) {
            throw new \InvalidArgumentException('Struktur XML worksheet XLSX tidak dapat dibaca.');
        }

        $rows = [];
        $maxColIdx = 0;

        foreach ($sheet->sheetData->row as $xmlRow) {
            $rowCells = [];
            foreach ($xmlRow->c as $cell) {
                $ref = (string) ($cell['r'] ?? '');
                $colLetters = preg_replace('/[^A-Z]/i', '', $ref);
                $colIdx = $colLetters !== '' ? $this->excelColToIndex($colLetters) : count($rowCells);
                $maxColIdx = max($maxColIdx, $colIdx);

                $type = (string) ($cell['t'] ?? '');
                $val = '';
                if ($type === 's') {
                    $ssIdx = (int) ($cell->v ?? -1);
                    $val = $sharedStrings[$ssIdx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $val = trim((string) ($cell->is->t ?? ''));
                } elseif ($type === 'b') {
                    $val = ((string) ($cell->v ?? '0')) === '1' ? '1' : '0';
                } else {
                    $val = trim((string) ($cell->v ?? ''));
                }

                $rowCells[$colIdx] = $val;
            }

            if (count($rowCells) > 0) {
                $normalized = [];
                for ($c = 0; $c <= $maxColIdx; $c++) {
                    $normalized[] = $rowCells[$c] ?? '';
                }
                $rows[] = $normalized;
            }
        }

        // Pad all rows to consistent width
        foreach ($rows as &$r) {
            while (count($r) <= $maxColIdx) {
                $r[] = '';
            }
        }
        unset($r);

        return $rows;
    }

    private function excelColToIndex(string $letters): int
    {
        $letters = strtoupper($letters);
        $num = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $num = $num * 26 + (ord($letters[$i]) - ord('A') + 1);
        }
        return $num - 1;
    }

    /**
     * Map raw CSV/XLSX headers (exact BRFSS codes OR natural Indonesian Google Form question titles)
     * into canonical field keys.
     *
     * @param list<string> $headers
     * @return array<string, int>
     */
    public function resolveColumnMap(array $headers): array
    {
        $aliases = [
            'patient_label' => ['patient_label', 'nama_responden', 'nama', 'inisial', 'kode responden', 'kode pasien', 'pseudonim', 'responden', 'id responden', 'identitas'],
            'consent' => ['persetujuan_uu_pdp', 'persetujuan', 'consent', 'uu pdp', 'bersedia'],
            'age_years' => ['usia_tahun', 'age_years', 'usia saat ini', 'umur', 'usia (tahun)', 'usia dalam tahun'],
            'weight_kg' => ['berat_kg', 'weight_kg', 'berat badan', 'bb (kg)', 'bb'],
            'height_cm' => ['tinggi_cm', 'height_cm', 'tinggi badan', 'tb (cm)', 'tb'],
            'BMI' => ['bmi', 'indeks massa tubuh', 'imt'],
            'HighBP' => ['highbp', 'tekanan darah tinggi', 'hipertensi', 'darah tinggi'],
            'HighChol' => ['highchol', 'kolesterol tinggi', 'riwayat kolesterol tinggi', 'kolesterol anda tinggi'],
            'CholCheck' => ['cholcheck', 'pemeriksaan kolesterol', 'cek kolesterol', 'memeriksa kadar kolesterol', '5 tahun terakhir'],
            'Smoker' => ['smoker', 'merokok', 'perokok', '100 batang'],
            'Stroke' => ['stroke', 'riwayat stroke'],
            'HeartDiseaseorAttack' => ['heartdiseaseorattack', 'jantung koroner', 'serangan jantung', 'penyakit jantung'],
            'PhysActivity' => ['physactivity', 'aktivitas fisik', 'olahraga'],
            'Fruits' => ['fruits', 'konsumsi buah', 'makan buah', 'buah harian'],
            'Veggies' => ['veggies', 'konsumsi sayur', 'makan sayur', 'sayur harian'],
            'HvyAlcoholConsump' => ['hvyalcoholconsump', 'alkohol berat', 'konsumsi alkohol', 'minuman beralkohol'],
            'AnyHealthcare' => ['anyhealthcare', 'jaminan kesehatan', 'bpjs', 'asuransi kesehatan'],
            'NoDocbcCost' => ['nodocbccost', 'kendala biaya', 'biaya berobat', 'tidak bisa ke dokter karena biaya', 'menunda berobat'],
            'GenHlth' => ['genhlth', 'kesehatan umum', 'kondisi kesehatan secara umum', 'penilaian kesehatan'],
            'MentHlth' => ['menthlth', 'kesehatan mental', 'stres', 'depresi', 'emosional'],
            'PhysHlth' => ['physhlth', 'kesehatan fisik', 'sakit fisik', 'cedera fisik'],
            'DiffWalk' => ['diffwalk', 'kesulitan berjalan', 'naik tangga', 'sulit berjalan'],
            'Sex' => ['sex', 'jenis kelamin', 'kelamin', 'gender'],
            'Age' => ['age', 'kelompok usia', 'kategori usia', 'rentang usia'],
            'Education' => ['education', 'pendidikan terakhir', 'tingkat pendidikan', 'pendidikan'],
            'Income' => ['income', 'pendapatan rumah tangga', 'penghasilan', 'tingkat pendapatan'],
            'medical_checkbox' => ['riwayat penyakit yang pernah', 'kondisi medis yang anda miliki', 'centang kondisi medis'],
        ];

        $map = [];
        foreach ($headers as $idx => $rawHeader) {
            $norm = $this->normalizeHeader($rawHeader);
            if ($norm === '' || str_contains($norm, 'timestamp') || str_contains($norm, 'cap waktu')) {
                continue;
            }

            // Pass 1: exact match on canonical key or alias
            $matchedKey = null;
            foreach ($aliases as $canonical => $words) {
                if (isset($map[$canonical])) {
                    continue;
                }
                foreach ($words as $w) {
                    if ($norm === $this->normalizeHeader($w)) {
                        $matchedKey = $canonical;
                        break 2;
                    }
                }
            }

            // Pass 2: substring match for full Google Form questions (ordered carefully to avoid CholCheck vs HighChol collision)
            if ($matchedKey === null) {
                $orderedKeys = [
                    'patient_label', 'consent', 'weight_kg', 'height_cm', 'age_years',
                    'CholCheck', 'HighChol', 'HighBP', 'HeartDiseaseorAttack', 'Stroke',
                    'Smoker', 'PhysActivity', 'Fruits', 'Veggies', 'HvyAlcoholConsump',
                    'AnyHealthcare', 'NoDocbcCost', 'GenHlth', 'MentHlth', 'PhysHlth',
                    'DiffWalk', 'Sex', 'Education', 'Income', 'BMI', 'Age', 'medical_checkbox',
                ];
                foreach ($orderedKeys as $canonical) {
                    if (isset($map[$canonical])) {
                        continue;
                    }
                    foreach ($aliases[$canonical] as $w) {
                        $nw = $this->normalizeHeader($w);
                        if (strlen($nw) >= 3 && str_contains($norm, $nw)) {
                            $matchedKey = $canonical;
                            break 2;
                        }
                    }
                }
            }

            if ($matchedKey !== null) {
                $map[$matchedKey] = $idx;
            }
        }

        // Verify essential coverage: either Age or age_years, and either BMI or (weight_kg + height_cm)
        $missing = [];
        if (!isset($map['Age']) && !isset($map['age_years'])) {
            $missing[] = 'Usia (Age / Usia_Tahun)';
        }
        if (!isset($map['BMI']) && !(isset($map['weight_kg']) && isset($map['height_cm']))) {
            $missing[] = 'BMI atau pasangan Berat_Kg & Tinggi_Cm';
        }
        foreach (['HighBP', 'HighChol', 'GenHlth', 'Sex'] as $req) {
            if (!isset($map[$req]) && !isset($map['medical_checkbox'])) {
                $missing[] = $req;
            }
        }

        if (count($missing) > 0) {
            throw new \InvalidArgumentException(
                'Kolom wajib tidak terdeteksi di header berkas: ' . implode(', ', $missing) . '. Gunakan templat CSV DiaXplain atau panduan Google Form resmi.'
            );
        }

        return $map;
    }

    private function normalizeHeader(string $s): string
    {
        $s = mb_strtolower(trim($s), 'UTF-8');
        $s = preg_replace('/^\d+[\.\)]\s*/', '', $s) ?? $s;
        $s = preg_replace('/\s+/', ' ', $s) ?? $s;
        return $s;
    }

    private function extractCell(array $row, ?int $idx): string
    {
        if ($idx === null || !array_key_exists($idx, $row)) {
            return '';
        }
        return trim((string) $row[$idx]);
    }

    /**
     * Convert one spreadsheet row into validated 21-feature payload + physical_meta + patient_label.
     */
    private function mapRowToScreeningPayload(array $row, array $map, int $seq): array
    {
        // Check consent if column is provided
        if (isset($map['consent'])) {
            $rawConsent = mb_strtolower($this->extractCell($row, $map['consent']), 'UTF-8');
            if ($rawConsent !== '' && (str_contains($rawConsent, 'tidak') || $rawConsent === '0' || $rawConsent === 'no')) {
                throw new \InvalidArgumentException('Responden tidak menyetujui persetujuan pemrosesan data (UU PDP).');
            }
        }

        $label = $this->extractCell($row, $map['patient_label'] ?? null);
        if ($label === '') {
            $label = sprintf('GFORM-%03d', $seq);
        }
        $label = Str::limit($label, 80, '');

        $physicalMeta = [];

        // 1. Age (from Age_Years or BRFSS Age category 1..13)
        if (isset($map['age_years']) && $this->extractCell($row, $map['age_years']) !== '') {
            $ageYears = $this->parseFloat($this->extractCell($row, $map['age_years']), 'Usia (Tahun)');
            if ($ageYears < 18 || $ageYears > 120) {
                throw new \InvalidArgumentException("Usia {$ageYears} tahun berada di luar rentang dewasa (18–120 tahun).");
            }
            $ageCategory = FeatureMapper::ageYearsToCategory($ageYears);
            $physicalMeta['age_years'] = (int) round($ageYears);
        } elseif (isset($map['Age']) && $this->extractCell($row, $map['Age']) !== '') {
            $ageCategory = $this->parseAgeCategory($this->extractCell($row, $map['Age']));
        } else {
            throw new \InvalidArgumentException('Data usia kosong.');
        }

        // 2. BMI (from direct BMI or Weight_Kg + Height_Cm)
        $bmi = null;
        if (isset($map['weight_kg'], $map['height_cm'])) {
            $wStr = $this->extractCell($row, $map['weight_kg']);
            $hStr = $this->extractCell($row, $map['height_cm']);
            if ($wStr !== '' && $hStr !== '') {
                $w = $this->parseFloat($wStr, 'Berat Badan (kg)');
                $h = $this->parseFloat($hStr, 'Tinggi Badan (cm)');
                if ($w < 25 || $w > 260 || $h < 90 || $h > 240) {
                    throw new \InvalidArgumentException("Berat ({$w} kg) atau tinggi ({$h} cm) di luar rentang wajar.");
                }
                $bmi = FeatureMapper::computeBmi($w, $h);
                $physicalMeta['weight_kg'] = round($w, 1);
                $physicalMeta['height_cm'] = round($h, 1);
            }
        }
        if ($bmi === null && isset($map['BMI']) && $this->extractCell($row, $map['BMI']) !== '') {
            $bmi = round($this->parseFloat($this->extractCell($row, $map['BMI']), 'BMI'), 1);
        }
        if ($bmi === null || $bmi < 12 || $bmi > 98) {
            throw new \InvalidArgumentException('Nilai BMI kosong atau di luar rentang valid (12–98 kg/m²).');
        }

        // Optional combined medical checkbox fallback (if user grouped HighBP/HighChol/Stroke/Heart into a Google Form Checkbox)
        $medBox = mb_strtolower($this->extractCell($row, $map['medical_checkbox'] ?? null), 'UTF-8');

        $binaryFromColOrBox = function (string $key, array $boxKeywords, int $default = 0) use ($row, $map, $medBox): int {
            if (isset($map[$key])) {
                $cell = $this->extractCell($row, $map[$key]);
                if ($cell !== '') {
                    return $this->parseBinary($cell, $key);
                }
            }
            if ($medBox !== '') {
                foreach ($boxKeywords as $kw) {
                    if (str_contains($medBox, $kw)) {
                        return 1;
                    }
                }
                return 0;
            }
            return $default;
        };

        $features = [
            'HighBP' => $binaryFromColOrBox('HighBP', ['hipertensi', 'darah tinggi']),
            'HighChol' => $binaryFromColOrBox('HighChol', ['kolesterol']),
            'CholCheck' => isset($map['CholCheck']) && $this->extractCell($row, $map['CholCheck']) !== ''
                ? $this->parseBinary($this->extractCell($row, $map['CholCheck']), 'CholCheck')
                : 1,
            'BMI' => $bmi,
            'Smoker' => $binaryFromColOrBox('Smoker', ['merokok', 'perokok']),
            'Stroke' => $binaryFromColOrBox('Stroke', ['stroke']),
            'HeartDiseaseorAttack' => $binaryFromColOrBox('HeartDiseaseorAttack', ['jantung']),
            'PhysActivity' => isset($map['PhysActivity']) && $this->extractCell($row, $map['PhysActivity']) !== ''
                ? $this->parseBinary($this->extractCell($row, $map['PhysActivity']), 'PhysActivity')
                : 1,
            'Fruits' => isset($map['Fruits']) && $this->extractCell($row, $map['Fruits']) !== ''
                ? $this->parseBinary($this->extractCell($row, $map['Fruits']), 'Fruits')
                : 1,
            'Veggies' => isset($map['Veggies']) && $this->extractCell($row, $map['Veggies']) !== ''
                ? $this->parseBinary($this->extractCell($row, $map['Veggies']), 'Veggies')
                : 1,
            'HvyAlcoholConsump' => isset($map['HvyAlcoholConsump']) && $this->extractCell($row, $map['HvyAlcoholConsump']) !== ''
                ? $this->parseBinary($this->extractCell($row, $map['HvyAlcoholConsump']), 'HvyAlcoholConsump')
                : 0,
            'AnyHealthcare' => isset($map['AnyHealthcare']) && $this->extractCell($row, $map['AnyHealthcare']) !== ''
                ? $this->parseBinary($this->extractCell($row, $map['AnyHealthcare']), 'AnyHealthcare')
                : 1,
            'NoDocbcCost' => isset($map['NoDocbcCost']) && $this->extractCell($row, $map['NoDocbcCost']) !== ''
                ? $this->parseBinary($this->extractCell($row, $map['NoDocbcCost']), 'NoDocbcCost')
                : 0,
            'GenHlth' => $this->parseOrdinal($this->extractCell($row, $map['GenHlth'] ?? null), 1, 5, 3, [
                'sangat baik' => 1,
                'baik sekali' => 2,
                'cukup' => 3,
                'baik' => 3,
                'kurang baik' => 4,
                'buruk' => 5,
            ]),
            'MentHlth' => $this->parseDays($this->extractCell($row, $map['MentHlth'] ?? null), 'MentHlth'),
            'PhysHlth' => $this->parseDays($this->extractCell($row, $map['PhysHlth'] ?? null), 'PhysHlth'),
            'DiffWalk' => isset($map['DiffWalk']) && $this->extractCell($row, $map['DiffWalk']) !== ''
                ? $this->parseBinary($this->extractCell($row, $map['DiffWalk']), 'DiffWalk')
                : 0,
            'Sex' => $this->parseSex($this->extractCell($row, $map['Sex'] ?? null)),
            'Age' => $ageCategory,
            'Education' => $this->parseOrdinal($this->extractCell($row, $map['Education'] ?? null), 1, 6, 4, [
                'tidak sekolah' => 1,
                'tk' => 1,
                'sd' => 2,
                'smp' => 3,
                'sma' => 4,
                'smk' => 4,
                'diploma' => 5,
                'd3' => 5,
                'sarjana' => 6,
                's1' => 6,
                's2' => 6,
                's3' => 6,
                'd4' => 6,
            ]),
            'Income' => $this->parseOrdinal($this->extractCell($row, $map['Income'] ?? null), 1, 8, 5, [
                'tingkat 1' => 1, '< 1,5' => 1, '< rp1,5' => 1, 'terendah' => 1,
                'tingkat 2' => 2, '1,5' => 2,
                'tingkat 3' => 3, '2,5' => 3,
                'tingkat 4' => 4, '3,5' => 4,
                'tingkat 5' => 5, '5' => 5,
                'tingkat 6' => 6, '7,5' => 6,
                'tingkat 7' => 7, '10' => 7,
                'tingkat 8' => 8, '15' => 8, 'tertinggi' => 8,
            ]),
        ];

        return [
            'patient_label' => $label,
            'features' => $features,
            'physical_meta' => $physicalMeta,
        ];
    }

    private function parseFloat(string $val, string $fieldLabel): float
    {
        $clean = str_replace(',', '.', trim($val));
        if (preg_match('/-?\d+(\.\d+)?/', $clean, $m)) {
            return (float) $m[0];
        }
        throw new \InvalidArgumentException("Format angka {$fieldLabel} tidak valid: '{$val}'.");
    }

    private function parseBinary(string $val, string $fieldLabel): int
    {
        $v = mb_strtolower(trim($val), 'UTF-8');
        if ($v === '1' || $v === '1.0' || $v === 'ya' || $v === 'yes' || $v === 'true' || $v === 'pernah' || $v === 'ada' || str_starts_with($v, 'ya ') || str_starts_with($v, 'ya(') || str_contains($v, '(1)')) {
            return 1;
        }
        if ($v === '0' || $v === '0.0' || $v === 'tidak' || $v === 'no' || $v === 'false' || $v === 'belum' || str_starts_with($v, 'tidak ') || str_starts_with($v, 'tidak(') || str_contains($v, '(0)')) {
            return 0;
        }
        throw new \InvalidArgumentException("Nilai biner {$fieldLabel} harus Ya/Tidak atau 1/0 (diterima: '{$val}').");
    }

    private function parseSex(string $val): int
    {
        $v = mb_strtolower(trim($val), 'UTF-8');
        if ($v === '') {
            throw new \InvalidArgumentException('Jenis kelamin (Sex) kosong.');
        }
        if ($v === '1' || $v === 'l' || str_contains($v, 'laki') || str_contains($v, 'pria') || str_contains($v, 'male') && !str_contains($v, 'female')) {
            return 1;
        }
        if ($v === '0' || $v === 'p' || str_contains($v, 'perempuan') || str_contains($v, 'wanita') || str_contains($v, 'female')) {
            return 0;
        }
        throw new \InvalidArgumentException("Jenis kelamin tidak dikenali: '{$val}' (gunakan Laki-laki/Perempuan atau 1/0).");
    }

    private function parseAgeCategory(string $val): int
    {
        $v = trim($val);
        // Leading category code e.g. "6 - 45–49 tahun" or "6"
        if (preg_match('/^(\d{1,2})\b/', $v, $m)) {
            $n = (int) $m[1];
            if ($n >= 1 && $n <= 13) {
                return $n;
            }
            if ($n >= 18 && $n <= 120) {
                return FeatureMapper::ageYearsToCategory($n);
            }
        }
        // Range text e.g. "45-49 tahun"
        if (preg_match('/(\d{2})\s*[-–]\s*(\d{2})/', $v, $m)) {
            return FeatureMapper::ageYearsToCategory((int) $m[1]);
        }
        if (str_contains($v, '80')) {
            return 13;
        }
        throw new \InvalidArgumentException("Kategori usia tidak valid: '{$val}'.");
    }

    private function parseOrdinal(string $val, int $min, int $max, int $default, array $textMap): int
    {
        $v = trim($val);
        if ($v === '') {
            return $default;
        }
        // Leading digit like "3 - Baik / Cukup" or plain "3"
        if (preg_match('/^(\d+)\b/', $v, $m)) {
            $n = (int) $m[1];
            if ($n >= $min && $n <= $max) {
                return $n;
            }
        }
        // Trailing parenthesized digit like "Sangat Baik (1)"
        if (preg_match('/\((\d+)\)/', $v, $m)) {
            $n = (int) $m[1];
            if ($n >= $min && $n <= $max) {
                return $n;
            }
        }
        $low = mb_strtolower($v, 'UTF-8');
        foreach ($textMap as $kw => $code) {
            if (str_contains($low, $kw)) {
                return $code;
            }
        }
        return $default;
    }

    private function parseDays(string $val, string $fieldLabel): int
    {
        $v = trim($val);
        if ($v === '') {
            return 0;
        }
        if (preg_match('/-?\d+/', $v, $m)) {
            $n = (int) $m[0];
            if ($n < 0 || $n > 30) {
                throw new \InvalidArgumentException("Nilai {$fieldLabel} harus 0–30 hari (diterima: {$n}).");
            }
            return $n;
        }
        throw new \InvalidArgumentException("Nilai {$fieldLabel} harus berupa angka 0–30 hari (diterima: '{$val}').");
    }

    /**
     * Compute aggregate clinical & TreeSHAP analytics across all successfully imported screenings.
     *
     * @param list<\App\Models\Screening> $screenings
     * @param list<array{row:int,label:string,reason:string}> $errors
     */
    private function computeCohortSummary(array $screenings, array $errors, array $columnMap): array
    {
        $counts = [
            'No Diabetes' => 0,
            'Prediabetes' => 0,
            'Diabetes' => 0,
        ];
        $sumBmi = 0.0;
        $sumHighBp = 0;
        $sumHighChol = 0;
        $sumSmoker = 0;
        $sumPhysAct = 0;
        $probSum = ['No Diabetes' => 0.0, 'Prediabetes' => 0.0, 'Diabetes' => 0.0];
        $shapAgg = []; // feature => ['sum_abs' => float, 'count' => int, 'label_id' => string]

        $n = count($screenings);
        foreach ($screenings as $scr) {
            $pred = $scr->prediction;
            $inp = $scr->input ?? [];
            $sumBmi += (float) ($inp['BMI'] ?? 0);
            $sumHighBp += (int) ($inp['HighBP'] ?? 0);
            $sumHighChol += (int) ($inp['HighChol'] ?? 0);
            $sumSmoker += (int) ($inp['Smoker'] ?? 0);
            $sumPhysAct += (int) ($inp['PhysActivity'] ?? 0);

            if ($pred) {
                $lbl = $pred->label ?? 'No Diabetes';
                if (isset($counts[$lbl])) {
                    $counts[$lbl]++;
                }
                $probs = $pred->probabilities ?? [];
                foreach ($probSum as $k => $_) {
                    $probSum[$k] += (float) ($probs[$k] ?? 0.0);
                }

                $topFeats = $pred->shap_local['top'] ?? $pred->shap_local['top_features'] ?? [];
                foreach ($topFeats as $tf) {
                    $fname = (string) ($tf['feature'] ?? '');
                    if ($fname === '') {
                        continue;
                    }
                    if (!isset($shapAgg[$fname])) {
                        $shapAgg[$fname] = [
                            'feature' => $fname,
                            'label_id' => (string) ($tf['label_id'] ?? $fname),
                            'sum_abs' => 0.0,
                            'count' => 0,
                        ];
                    }
                    $shapAgg[$fname]['sum_abs'] += abs((float) ($tf['shap'] ?? $tf['shap_value'] ?? 0.0));
                    $shapAgg[$fname]['count']++;
                }
            }
        }

        $topCohortShap = [];
        foreach ($shapAgg as $item) {
            $topCohortShap[] = [
                'feature' => $item['feature'],
                'label_id' => $item['label_id'],
                'mean_abs_shap' => $n > 0 ? round($item['sum_abs'] / $n, 4) : 0.0,
                'appearances' => $item['count'],
            ];
        }
        usort($topCohortShap, fn ($a, $b) => $b['mean_abs_shap'] <=> $a['mean_abs_shap']);
        $topCohortShap = array_slice($topCohortShap, 0, 8);

        return [
            'class_counts' => $counts,
            'class_percentages' => [
                'No Diabetes' => $n > 0 ? round(($counts['No Diabetes'] / $n) * 100, 1) : 0.0,
                'Prediabetes' => $n > 0 ? round(($counts['Prediabetes'] / $n) * 100, 1) : 0.0,
                'Diabetes' => $n > 0 ? round(($counts['Diabetes'] / $n) * 100, 1) : 0.0,
            ],
            'avg_probabilities' => [
                'No Diabetes' => $n > 0 ? round(($probSum['No Diabetes'] / $n) * 100, 1) : 0.0,
                'Prediabetes' => $n > 0 ? round(($probSum['Prediabetes'] / $n) * 100, 1) : 0.0,
                'Diabetes' => $n > 0 ? round(($probSum['Diabetes'] / $n) * 100, 1) : 0.0,
            ],
            'clinical_profile' => [
                'avg_bmi' => $n > 0 ? round($sumBmi / $n, 1) : 0.0,
                'high_bp_pct' => $n > 0 ? round(($sumHighBp / $n) * 100, 1) : 0.0,
                'high_chol_pct' => $n > 0 ? round(($sumHighChol / $n) * 100, 1) : 0.0,
                'smoker_pct' => $n > 0 ? round(($sumSmoker / $n) * 100, 1) : 0.0,
                'phys_activity_pct' => $n > 0 ? round(($sumPhysAct / $n) * 100, 1) : 0.0,
            ],
            'top_cohort_shap' => $topCohortShap,
            'detected_columns' => array_keys($columnMap),
            'errors' => array_slice($errors, 0, 50),
        ];
    }
}
