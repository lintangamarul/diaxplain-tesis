<?php

namespace Tests\Feature;

use App\Models\ImportBatch;
use App\Models\Interpretation;
use App\Models\Screening;
use App\Models\Setting;
use App\Models\User;
use App\Services\FeatureMapper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DiaXplainTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_feature_mapper_computes_bmi_and_age_category_correctly(): void
    {
        $this->assertSame(1, FeatureMapper::ageYearsToCategory(21));
        $this->assertSame(8, FeatureMapper::ageYearsToCategory(57));
        $this->assertSame(13, FeatureMapper::ageYearsToCategory(84));

        $bmi = FeatureMapper::computeBmi(78, 165);
        $this->assertEqualsWithDelta(28.7, $bmi, 0.1);

        $summary = FeatureMapper::buildInputSummary([
            'HighBP' => 1,
            'HighChol' => 1,
            'CholCheck' => 1,
            'BMI' => 29.4,
            'Smoker' => 0,
            'Stroke' => 0,
            'HeartDiseaseorAttack' => 0,
            'PhysActivity' => 0,
            'Fruits' => 1,
            'Veggies' => 1,
            'HvyAlcoholConsump' => 0,
            'AnyHealthcare' => 1,
            'NoDocbcCost' => 0,
            'GenHlth' => 3,
            'MentHlth' => 2,
            'PhysHlth' => 4,
            'DiffWalk' => 0,
            'Sex' => 1,
            'Age' => 7,
            'Education' => 5,
            'Income' => 6,
        ]);

        $this->assertCount(21, $summary);
    }

    public function test_public_pages_and_dashboard_render_cleanly(): void
    {
        $this->get('/')->assertStatus(200)->assertSee('DiaXplain');
        $this->get('/tentang-model')->assertStatus(200)->assertSee('SHAP');

        $user = User::where('email', 'pengguna@diaxplain.id')->firstOrFail();
        $this->actingAs($user)
            ->get('/dashboard')
            ->assertStatus(200)
            ->assertSee('Skrining');
    }

    public function test_screening_submission_creates_prediction_shap_and_interpretation(): void
    {
        Http::fake([
            '*/v1/assess' => Http::response([
                'model_version' => 'v1.0-E6',
                'predicted_class' => 1,
                'label' => 'Prediabetes',
                'risk_level' => 'Sedang (Perlu Kewaspadaan & Perubahan Gaya Hidup)',
                'probabilities' => [
                    'Non-Diabetes' => 0.25,
                    'Prediabetes' => 0.55,
                    'Diabetes' => 0.20,
                ],
                'top_probability' => 0.55,
                'shap_local' => [
                    'target_class' => 1,
                    'target_label' => 'Prediabetes',
                    'base_value' => -0.35,
                    'prediction_margin' => 0.42,
                    'sum_shap' => 0.77,
                    'additive_diff' => 0.0,
                    'additive_verified' => true,
                    'top_k' => [
                        [
                            'feature' => 'BMI',
                            'label_id' => 'Indeks Massa Tubuh (BMI)',
                            'value' => 29.4,
                            'display_value' => '29.4 kg/m²',
                            'shap_value' => 0.38,
                            'abs_shap' => 0.38,
                            'direction' => 'mendorong_risiko',
                        ],
                    ],
                ],
                'interpretation' => [
                    'ringkasan' => 'Hasil skrining menunjukkan profil Prediabetes (55,0%) dengan BMI 29,4 kg/m².',
                    'faktor_pendorong' => [
                        [
                            'fitur' => 'Indeks Massa Tubuh (BMI)',
                            'nilai_pengguna' => '29.4 kg/m²',
                            'arah' => 'mendorong_risiko',
                            'nilai_shap' => 0.38,
                            'penjelasan' => 'BMI di atas 25 meningkatkan resistensi insulin.',
                        ],
                    ],
                    'faktor_penahan' => [],
                    'langkah_tindak_lanjut' => [
                        'Lakukan olahraga aerobik 150 menit per minggu.',
                    ],
                    'pertanyaan_dokter' => [
                        'Apakah saya perlu pemeriksaan HbA1c?',
                    ],
                    'disclaimer' => 'Bukan pengganti diagnosis medis dokter.',
                    'provider' => 'openai_compatible',
                    'model_name' => 'gpt-4o-mini',
                    'prompt_version' => 'p1.0',
                    'used_fallback' => false,
                    'latency_ms' => 420,
                    'validation_report' => ['passed' => true],
                ],
            ], 200),
        ]);

        $user = User::where('email', 'pengguna@diaxplain.id')->firstOrFail();

        $existingIds = Screening::where('user_id', $user->id)->pluck('id')->all();

        $response = $this->actingAs($user)->post('/skrining', [
            'consent_data' => '1',
            'height_cm' => 170,
            'weight_kg' => 85,
            'age_years' => 52,
            'HighBP' => 1,
            'HighChol' => 1,
            'CholCheck' => 1,
            'Smoker' => 0,
            'Stroke' => 0,
            'HeartDiseaseorAttack' => 0,
            'PhysActivity' => 0,
            'Fruits' => 1,
            'Veggies' => 1,
            'HvyAlcoholConsump' => 0,
            'AnyHealthcare' => 1,
            'NoDocbcCost' => 0,
            'GenHlth' => 3,
            'MentHlth' => 2,
            'PhysHlth' => 4,
            'DiffWalk' => 0,
            'Sex' => 1,
            'Education' => 5,
            'Income' => 6,
        ]);

        $screening = Screening::where('user_id', $user->id)
            ->whereNotIn('id', $existingIds)
            ->firstOrFail();
        $response->assertRedirect(route('skrining.show', $screening));

        $this->actingAs($user)
            ->get(route('skrining.show', $screening))
            ->assertStatus(200)
            ->assertSee('Prediabetes')
            ->assertSee('Indeks Massa Tubuh (BMI)');

        $this->actingAs($user)
            ->get(route('skrining.narasi', $screening))
            ->assertStatus(200)
            ->assertJsonPath('status', 'done');

        $this->actingAs($user)
            ->get(route('skrining.pdf', $screening))
            ->assertStatus(200);
    }

    public function test_rbac_and_idor_policy_protection(): void
    {
        $budi = User::where('email', 'pengguna@diaxplain.id')->firstOrFail();
        $otherUser = User::create([
            'name' => 'Siti Pengguna',
            'email' => 'siti@diaxplain.id',
            'password' => bcrypt('password123'),
            'role' => 'pengguna',
            'is_active' => true,
        ]);

        $budiScreening = Screening::where('user_id', $budi->id)->firstOrFail();

        // IDOR check: Siti cannot view Budi's screening
        $this->actingAs($otherUser)
            ->get(route('skrining.show', $budiScreening))
            ->assertStatus(403);

        // RBAC check: pengguna cannot access /admin/* or /nakes/*
        $this->actingAs($budi)->get('/admin/eksperimen')->assertStatus(403);
        $this->actingAs($budi)->get('/admin/llm-config')->assertStatus(403);
        $this->actingAs($budi)->get('/nakes/penilaian')->assertStatus(403);

        // Nakes can view and rate narratives
        $nakes = User::where('email', 'nakes@diaxplain.id')->firstOrFail();
        $this->actingAs($nakes)->get('/nakes/penilaian')->assertStatus(200);

        $interp = Interpretation::firstOrFail();
        $this->actingAs($nakes)
            ->post(route('nakes.ratings.store', $interp), [
                'akurasi' => 5,
                'kejelasan' => 5,
                'kegunaan' => 4,
                'keamanan' => 5,
                'komentar' => 'Sangat informatif dan sesuai nilai SHAP.',
            ])
            ->assertRedirect();

        // Admin can access experiment dashboard and configure 3rd-party LLM API key
        $admin = User::where('email', 'admin@diaxplain.id')->firstOrFail();
        $this->actingAs($admin)->get('/admin/eksperimen')->assertStatus(200)->assertSee('E0');
        $this->actingAs($admin)->get('/admin/llm-config')->assertStatus(200);
        $this->actingAs($admin)->get('/admin/models')->assertStatus(200);
        $this->actingAs($admin)->get('/admin/users')->assertStatus(200);
        $this->actingAs($admin)->get('/admin/audit-logs')->assertStatus(200);

        Http::fake([
            '*/v1/llm/config' => Http::response([
                'status' => 'updated',
                'test_result' => ['ok' => true, 'message' => 'Koneksi berhasil'],
            ], 200),
        ]);

        $this->actingAs($admin)
            ->post('/admin/llm-config', [
                'provider' => 'openai_compatible',
                'api_key' => 'sk-test-thirdparty-key-1234567890',
                'base_url' => 'https://api.openai.com/v1',
                'model' => 'gpt-4o-mini',
                'temperature' => 0.2,
                'prompt_version' => 'p1.0',
                'shap_top_k' => 6,
                'test_connection' => 1,
            ])
            ->assertRedirect();

        // Raw stored value must be encrypted (not plaintext) and decryptable via getSecret
        $this->assertStringStartsWith('enc:', (string) Setting::getValue('llm_api_key'));
        $this->assertSame('sk-test-thirdparty-key-1234567890', Setting::getSecret('llm_api_key'));

        // Admin cannot demote or deactivate themselves
        $this->actingAs($admin)
            ->patch(route('admin.users.role', $admin), [
                'role' => 'pengguna',
                'is_active' => 0,
            ])
            ->assertRedirect()
            ->assertSessionHas('warning');

        $admin->refresh();
        $this->assertSame('admin', $admin->role);
        $this->assertTrue($admin->is_active);
    }

    public function test_production_auth_enforced_and_no_demo_bypass_exists(): void
    {
        // Demo login endpoints must not exist
        $this->post('/demo-login/admin')->assertStatus(404);
        $this->post('/demo-login/nakes')->assertStatus(404);
        $this->post('/demo-login/pengguna')->assertStatus(404);

        // Protected routes must redirect unauthenticated users to /login
        foreach (['/dashboard', '/skrining/baru', '/nakes/penilaian', '/admin/eksperimen', '/admin/llm-config', '/akun/keamanan'] as $protectedUrl) {
            $this->get($protectedUrl)->assertRedirect(route('login'));
        }

        // Guest pages have zero demo switcher / demo credential leaks
        $this->get('/')
            ->assertStatus(200)
            ->assertSee('Daftar &amp; Mulai Skrining', false)
            ->assertDontSee('Mode Demo Sidang')
            ->assertDontSee('/demo-login/');

        $this->get('/login')
            ->assertStatus(200)
            ->assertSee('Autentikasi Terproteksi')
            ->assertDontSee('Akses Cepat Akun Demo')
            ->assertDontSee('Mode Demo Sidang');

        // Wrong password is rejected
        $this->post('/login', [
            'email' => 'admin@diaxplain.id',
            'password' => 'password',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        // Valid password authenticates (redirecting to intended protected URL) and allows password update
        $this->post('/login', [
            'email' => 'admin@diaxplain.id',
            'password' => env('SEED_ADMIN_PASSWORD', 'DiaXplain#Admin2026!'),
        ])->assertRedirect(route('account.security'));
        $this->assertAuthenticated();

        $this->get('/akun/keamanan')->assertStatus(200)->assertSee('Ubah Kata Sandi');
        $this->put('/akun/sandi', [
            'current_password' => env('SEED_ADMIN_PASSWORD', 'DiaXplain#Admin2026!'),
            'password' => 'SandiBaruKuat#2026',
            'password_confirmation' => 'SandiBaruKuat#2026',
        ])->assertRedirect()->assertSessionHas('success');
    }

    public function test_saas_ui_refactor_multi_role_rendering_and_clean_display_names(): void
    {
        // Guest layout pages
        $this->get('/')->assertStatus(200)->assertSee('Tiga Tahap Analisis Terstruktur');
        $this->get('/login')->assertStatus(200)->assertSee('Masuk ke DiaXplain');
        $this->get('/register')->assertStatus(200)->assertSee('Daftar Akun DiaXplain');
        $this->get('/tentang-model')->assertStatus(200)->assertSee('Codebook 21 Fitur');

        // Clean display names (no duplicated role suffix)
        $pengguna = User::where('email', 'pengguna@diaxplain.id')->firstOrFail();
        $nakes = User::where('email', 'nakes@diaxplain.id')->firstOrFail();
        $admin = User::where('email', 'admin@diaxplain.id')->firstOrFail();

        $this->assertSame('Budi Santoso', $pengguna->displayName());
        $this->assertSame('dr. Ratna Kusuma, Sp.PD', $nakes->displayName());
        $this->assertSame('Lintang Amarul Fatah', $admin->displayName());

        // Pengguna Umum workspace & pages (no admin preset buttons, no demo switcher)
        $this->actingAs($pengguna)
            ->get('/dashboard')
            ->assertStatus(200)
            ->assertSee('Selamat datang, Budi Santoso')
            ->assertDontSee('Mode Demo Sidang')
            ->assertDontSee('Klinis &amp; Evaluasi', false)
            ->assertDontSee('Riset &amp; Sistem', false);

        $this->actingAs($pengguna)
            ->get('/skrining/baru')
            ->assertStatus(200)
            ->assertSee('Profil &amp; Biometrik', false)
            ->assertDontSee('Preset Uji Model (Admin)');
        $this->actingAs($pengguna)->get('/skrining/riwayat')->assertStatus(200)->assertSee('Privasi &amp; Hak Penghapusan Data Pribadi', false);
        $this->actingAs($pengguna)->get('/skrining/bandingkan')->assertStatus(200)->assertSee('Legenda Kontribusi Fitur TreeSHAP');

        // Tenaga Medis workspace
        $this->actingAs($nakes)
            ->get('/dashboard')
            ->assertStatus(200)
            ->assertSee('dr. Ratna Kusuma, Sp.PD')
            ->assertSee('Penilaian Narasi (RM6)');

        $this->actingAs($nakes)->get('/nakes/penilaian')->assertStatus(200)->assertSee('Formulir Rubrik Likert');

        // Admin tabbed workspace & governance pages
        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertStatus(200)
            ->assertSee('Ringkasan Sistem &amp; AI', false)
            ->assertSee('OpenAI Compatible')
            ->assertDontSee('openai_compatible (gpt-4o-mini)');

        $this->actingAs($admin)->get('/admin/eksperimen')->assertStatus(200)->assertSee('Matriks Perbandingan Eksperimen');
        $this->actingAs($admin)->get('/admin/llm-config')->assertStatus(200)->assertSee('Konfigurasi API Key Layanan AI');
        $this->actingAs($admin)->get('/admin/models')->assertStatus(200)->assertSee('Registri Versi Model');
        $this->actingAs($admin)->get('/admin/users')->assertStatus(200)->assertSee('Lintang Amarul Fatah');
        $this->actingAs($admin)->get('/admin/audit-logs')->assertStatus(200)->assertSee('Jejak Audit Aktivitas');
        $this->actingAs($admin)->get('/admin/impor')->assertStatus(200)->assertSee('Impor Skrining Massal');
    }

    public function test_admin_batch_import_csv_and_xlsx_with_analytics_and_rbac(): void
    {
        $pengguna = User::where('email', 'pengguna@diaxplain.id')->firstOrFail();
        $nakes = User::where('email', 'nakes@diaxplain.id')->firstOrFail();
        $admin = User::where('email', 'admin@diaxplain.id')->firstOrFail();

        // RBAC: non-admin cannot access /admin/impor
        $this->actingAs($pengguna)->get('/admin/impor')->assertStatus(403);
        $this->actingAs($nakes)->get('/admin/impor')->assertStatus(403);

        // Admin can download CSV template
        $tplResp = $this->actingAs($admin)->get('/admin/impor/template');
        $tplResp->assertStatus(200);
        $this->assertStringContainsString('Nama_Responden', $tplResp->streamedContent());

        // 1. Test Google Forms CSV import with natural Indonesian headers + 1 invalid/declined row
        $csvContent = implode("\n", [
            'Timestamp,1. Nama / Inisial / Kode Responden,2. Persetujuan Pemrosesan Data (UU PDP),3. Jenis Kelamin Biologis,4. Usia Saat Ini (Tahun),5. Berat Badan (kg),6. Tinggi Badan (cm),7. Tekanan Darah Tinggi (Hipertensi),8. Kolesterol Tinggi,9. Pemeriksaan Kolesterol (5 Tahun Terakhir),10. Riwayat Merokok,11. Riwayat Stroke,12. Penyakit Jantung Koroner,13. Aktivitas Fisik / Olahraga,14. Konsumsi Buah Harian,15. Konsumsi Sayur Harian,16. Konsumsi Alkohol Berat,17. Jaminan Kesehatan (BPJS),18. Kendala Biaya Berobat,19. Penilaian Kesehatan Umum,20. Hari Kesehatan Mental Kurang Baik,21. Hari Kesehatan Fisik Kurang Baik,22. Kesulitan Berjalan / Naik Tangga,23. Tingkat Pendidikan Terakhir,24. Tingkat Pendapatan Rumah Tangga',
            '2026-12-14 10:01:00,GFORM-ANDI,Setuju,Laki-laki,32,66,172,Tidak,Tidak,Ya,Tidak,Tidak,Tidak,Ya,Ya,Ya,Tidak,Ya,Tidak,1 - Sangat Baik,0,0,Tidak,6 - Sarjana (S1/D4),6 - Tingkat 6',
            '2026-12-14 10:02:00,GFORM-HARTO,Setuju,Laki-laki,65,92,163,Ya,Ya,Ya,Ya,Tidak,Ya,Tidak,Tidak,Tidak,Tidak,Ya,Ya,4 - Kurang Baik,6,12,Ya,3 - SMP / SMA belum tamat,2 - Tingkat 2',
            '2026-12-14 10:03:00,GFORM-TOLAK,Tidak Setuju,Perempuan,40,60,160,Tidak,Tidak,Ya,Tidak,Tidak,Tidak,Ya,Ya,Ya,Tidak,Ya,Tidak,2 - Baik Sekali,0,0,Tidak,5 - Diploma,5 - Tingkat 5',
        ]);

        $csvFile = \Illuminate\Http\UploadedFile::fake()->createWithContent('responden_gform.csv', $csvContent);

        $resp = $this->actingAs($admin)->post('/admin/impor', [
            'batch_name' => 'Survei Warga Semarang Gelombang 1',
            'audience' => 'awam',
            'file' => $csvFile,
        ]);

        $batch = ImportBatch::where('batch_name', 'Survei Warga Semarang Gelombang 1')->firstOrFail();
        $resp->assertRedirect(route('admin.import.show', $batch));

        $this->assertSame(3, $batch->total_rows);
        $this->assertSame(2, $batch->success_rows);
        $this->assertSame(1, $batch->failed_rows);
        $this->assertSame('partial', $batch->status);
        $this->assertCount(2, $batch->screenings);
        $this->assertNotEmpty($batch->summary_stats['top_cohort_shap'] ?? []);

        // Analytics view shows both respondents, cohort stats, and skipped row log
        $this->actingAs($admin)
            ->get(route('admin.import.show', $batch))
            ->assertStatus(200)
            ->assertSee('Survei Warga Semarang Gelombang 1')
            ->assertSee('GFORM-ANDI')
            ->assertSee('GFORM-HARTO')
            ->assertSee('GFORM-TOLAK');

        // Export CSV works and includes predictions + SHAP
        $exportResp = $this->actingAs($admin)->get(route('admin.import.export', $batch));
        $exportResp->assertStatus(200);
        $exportedCsv = $exportResp->streamedContent();
        $this->assertStringContainsString('GFORM-ANDI', $exportedCsv);
        $this->assertStringContainsString('Top_3_Faktor_TreeSHAP', $exportedCsv);

        // 2. Test native XLSX import (build minimal valid OOXML XLSX via ZipArchive)
        $tmpXlsx = tempnam(sys_get_temp_dir(), 'dx_xlsx_') . '.xlsx';
        $zip = new \ZipArchive();
        $zip->open($tmpXlsx, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $sheetXml = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            . '<row r="1"><c r="A1" t="inlineStr"><is><t>Nama_Responden</t></is></c><c r="B1" t="inlineStr"><is><t>Sex</t></is></c><c r="C1" t="inlineStr"><is><t>Usia_Tahun</t></is></c><c r="D1" t="inlineStr"><is><t>Berat_Kg</t></is></c><c r="E1" t="inlineStr"><is><t>Tinggi_Cm</t></is></c><c r="F1" t="inlineStr"><is><t>HighBP</t></is></c><c r="G1" t="inlineStr"><is><t>HighChol</t></is></c><c r="H1" t="inlineStr"><is><t>GenHlth</t></is></c></row>'
            . '<row r="2"><c r="A2" t="inlineStr"><is><t>XLSX-SITI</t></is></c><c r="B2" t="inlineStr"><is><t>Perempuan</t></is></c><c r="C2"><v>52</v></c><c r="D2"><v>78</v></c><c r="E2"><v>158</v></c><c r="F2" t="inlineStr"><is><t>Ya</t></is></c><c r="G2" t="inlineStr"><is><t>Ya</t></is></c><c r="H2"><v>3</v></c></row>'
            . '</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $xlsxFile = new \Illuminate\Http\UploadedFile($tmpXlsx, 'gform_excel.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $this->actingAs($admin)->post('/admin/impor', [
            'batch_name' => 'Survei Excel XLSX',
            'audience' => 'nakes',
            'file' => $xlsxFile,
        ])->assertRedirect();

        $xlsxBatch = ImportBatch::where('batch_name', 'Survei Excel XLSX')->firstOrFail();
        $this->assertSame('xlsx', $xlsxBatch->file_type);
        $this->assertSame(1, $xlsxBatch->success_rows);
        $this->assertSame('completed', $xlsxBatch->status);
        @unlink($tmpXlsx);

        // 3. Delete batch removes batch and associated screenings cleanly
        $this->actingAs($admin)->delete(route('admin.import.destroy', $batch))->assertRedirect(route('admin.import.index'));
        $this->assertDatabaseMissing('import_batches', ['id' => $batch->id]);
        $this->assertSame(0, Screening::where('import_batch_id', $batch->id)->count());
    }

    public function test_admin_global_screening_recap_and_multi_sheet_xlsx_and_csv_export(): void
    {
        $pengguna = User::where('email', 'pengguna@diaxplain.id')->firstOrFail();
        $nakes = User::where('email', 'nakes@diaxplain.id')->firstOrFail();
        $admin = User::where('email', 'admin@diaxplain.id')->firstOrFail();

        // RBAC: non-admin cannot access global screening recap or export
        $this->actingAs($pengguna)->get('/admin/skrining')->assertStatus(403);
        $this->actingAs($pengguna)->get('/admin/skrining/export?format=xlsx')->assertStatus(403);
        $this->actingAs($nakes)->get('/admin/skrining/export?format=csv')->assertStatus(403);

        // Admin sees all users' screenings (seeded Pengguna + Nakes + Admin cases)
        $this->actingAs($admin)
            ->get('/admin/skrining')
            ->assertStatus(200)
            ->assertSee('Rekap &amp; Ekspor Riwayat Seluruh Pengguna', false)
            ->assertSee('Budi Santoso')
            ->assertSee('PASIEN-KLINIK-014');

        // Admin can also inspect another user's screening detail report via policy
        $budiScreening = Screening::where('user_id', $pengguna->id)->firstOrFail();
        $this->actingAs($admin)->get(route('skrining.show', $budiScreening))->assertStatus(200);

        // Export ALL users' screenings as flat UTF-8 BOM CSV
        $csvResp = $this->actingAs($admin)->get('/admin/skrining/export?format=csv');
        $csvResp->assertStatus(200);
        $csvBody = $csvResp->streamedContent();
        $this->assertStringContainsString('Kode_Skrining', $csvBody);
        $this->assertStringContainsString('HighBP', $csvBody);
        $this->assertStringContainsString('Top1_TreeSHAP', $csvBody);
        $this->assertStringContainsString('Budi Santoso', $csvBody);
        $this->assertStringContainsString('PASIEN-KLINIK-014', $csvBody);

        // Export ALL users' screenings as native multi-sheet Excel (.xlsx)
        $xlsxResp = $this->actingAs($admin)->get('/admin/skrining/export?format=xlsx');
        $xlsxResp->assertStatus(200);
        $filePath = $xlsxResp->getFile()->getPathname();
        $this->assertFileExists($filePath);

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($filePath) === true);
        $wbXml = (string) $zip->getFromName('xl/workbook.xml');
        $sheet1Xml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $sheet2Xml = (string) $zip->getFromName('xl/worksheets/sheet2.xml');
        $sheet3Xml = (string) $zip->getFromName('xl/worksheets/sheet3.xml');
        $zip->close();

        // Verify all 3 styled sheets & real cross-user content
        $this->assertStringContainsString('Ringkasan_Analisa', $wbXml);
        $this->assertStringContainsString('Hasil_Analisa_Lengkap', $wbXml);
        $this->assertStringContainsString('Data_21_Indikator_BRFSS', $wbXml);
        $this->assertStringContainsString('REKAPITULASI EKSPOR SKRINING DIAXPLAIN', $sheet1Xml);
        $this->assertStringContainsString('PASIEN-KLINIK-014', $sheet2Xml);
        $this->assertStringContainsString('Budi Santoso', $sheet2Xml);
        $this->assertStringContainsString('HeartDiseaseorAttack', $sheet3Xml);

        // Verify audit trail recorded export event
        $this->assertDatabaseHas('audit_logs', [
            'aksi' => 'admin.ekspor_seluruh_skrining',
            'user_id' => $admin->id,
        ]);
    }
}
