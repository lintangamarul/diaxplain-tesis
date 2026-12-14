# Dokumentasi Implementasi Aplikasi Web, Inventaris Halaman & Fitur — Tesis DiaXplain

> **Dokumen Referensi Penulisan BAB III (Subbab 3.12 Perancangan Purwarupa) & BAB IV (Implementasi Aplikasi Web, Antarmuka Pengguna & Pengujian Fungsional)**  
> **Aplikasi:** DiaXplain (`web/` — Laravel 12, PHP 8.4, Blade, Tailwind CSS, Alpine.js, Chart.js 4, DomPDF)  
> **Penulis:** Lintang Amarul Fatah (NIM `25.01.85.0020`) — Program Studi Magister Teknologi Informasi, Universitas Stikubank (Unisbank) Semarang, 2026.

---

## 1. Ikhtisar Arsitektur Antarmuka (*Clinical SaaS Design System*)

Aplikasi web **DiaXplain** dibangun dengan standar **Clinical SaaS Modern** yang memisahkan secara tegas dua layout induk (*master layout*) agar pengalaman pengunjung publik dan pengguna terautentikasi tetap rapi, fokus, dan bebas konflik navigasi:

1. **Guest / Public Layout (`web/resources/views/layouts/guest.blade.php`)**
   - Melayani halaman publik (`/`, `/tentang-model`, `/login`, `/register`).
   - Memiliki *sticky top navbar* bersih setinggi `68px` (logo DiaXplain + badge `XGBoost · SHAP · LLM`, tautan Beranda & Metodologi, tombol `Masuk` dan `Daftar Akun`, serta menu seluler berbasis *native popover*).
2. **Authenticated SaaS App Shell (`web/resources/views/layouts/app.blade.php`)**
   - Melayani seluruh halaman operasional pasca-login bagi 3 peran (`pengguna`, `nakes`, `admin`).
   - **Collapsible Left Sidebar (`sidebar-nav.blade.php`)**: Lebar `260px` pada desktop (dapat diciutkan ke *icon-rail* `76px` dengan persistensi `localStorage`) dan berubah menjadi *slide-over drawer* berbasis `<dialog class="Drawer">` pada layar seluler/tablet. Menampilkan logo, badge versi model aktif (`xgb-v1.0.0`) dari `AppServiceProvider`, serta menu yang dikelompokkan dinamis sesuai peran RBAC (`UTAMA`, `KLINIS & EVALUASI`, `RISET & SISTEM`).
   - **Sticky Topbar (`64px`)**: Tombol toggle sidebar, *breadcrumb* judul halaman aktif, tombol aksi cepat `+ Skrining Baru` (1 baris rapi), dan **User Profile Popover Dropdown** (avatar inisial, nama bersih tanpa duplikasi peran, badge peran, pintasan ke *Profil & Ubah Kata Sandi*, *Privasi & Data UU PDP*, *Konfigurasi AI*, dan tombol *Keluar dari Sesi*).
3. **Sistem Desain & Aksesibilitas (WCAG 2.1 AA)**
   - **Palet Warna**: Latar *workspace* `#F8FAFC` (Slate 50), kartu `#FFFFFF` dengan border `#E2E8F0`, warna primer *Clinical Teal* (`#0F766E` / `#0D9488`), aksen analitik *Indigo/Slate*, serta warna status semantik konsisten (**Emerald** = *Tidak Diabetes*, **Amber** = *Prediabetes*, **Rose** = *Diabetes*).
   - **Tipografi**: `Plus Jakarta Sans` untuk antarmuka & teks klinis; `JetBrains Mono` untuk ID skrining, kode fitur, angka probabilitas, dan nilai SHAP agar lurus sejajar.
   - **Aksesibilitas & Interaksi Modern**: *Skip-to-content link*, indikator fokus `:focus-visible`, validasi form pasca-interaksi (`:user-invalid` + sinkronisasi `aria-invalid`), tabel responsif *sticky-header* (`.table-wrapper`), tab aksesibel (`focusgroup="tablist"` + `hidden="until-found"` + navigasi panah keyboard), serta modal konfirmasi destruktif `<dialog>` dengan fokus awal pada tombol aman (*Batal*).

---

## 2. Inventaris Lengkap Halaman & Peta Rute Aplikasi Web (`web/routes/web.php`)

Total terdapat **16 halaman antarmuka aktif (Blade views)** dan **28 rute HTTP** (termasuk endpoint aksi POST/PUT/PATCH/DELETE, polling JSON, unduh PDF, dan ekspor CSV):

### A. Rute Publik & Autentikasi

| No | Method & URL | Nama Rute | Controller & Method | View Blade | Akses | Fungsi Utama |
|---:|---|---|---|---|---|---|
| 1 | `GET /` | `landing` | `DashboardController@landing` | `welcome.blade.php` | Publik | Halaman beranda, *preview* model aktif, alur 3 tahap, & *disclaimer* klinis |
| 2 | `GET /tentang-model` | `about` | `DashboardController@aboutModel` | `about.blade.php` | Publik / Auth | Transparansi model, keterbatasan ilmiah, & Codebook 21 fitur BRFSS |
| 3 | `GET /login` | `login` | `AuthController@showLogin` | `auth/login.blade.php` | Tamu (`guest`) | Formulir masuk terproteksi |
| 4 | `POST /login` | `login.post` | `AuthController@login` | — | Tamu (`guest`) | Validasi kredensial, *rate limiting* (8/menit), regenerasi sesi, & log audit |
| 5 | `GET /register` | `register` | `AuthController@showRegister` | `auth/register.blade.php` | Tamu (`guest`) | Formulir pendaftaran Pengguna Umum + persetujuan *disclaimer* |
| 6 | `POST /register` | `register.post` | `AuthController@register` | — | Tamu (`guest`) | Pembuatan akun peran `pengguna` + pencatatan waktu `consent_at` |
| 7 | `POST /logout` | `logout` | `AuthController@logout` | — | Auth | Logout aman, invalidasi sesi, regenerasi token CSRF, & log audit |

### B. Rute Workspace Multi-Peran (Pengguna Umum, Tenaga Medis, Admin)

| No | Method & URL | Nama Rute | Controller & Method | View Blade | Akses | Fungsi Utama |
|---:|---|---|---|---|---|---|
| 8 | `GET /dashboard` | `dashboard` | `DashboardController@index` | `dashboard.blade.php` | Semua Peran | Dashboard adaptif per peran (4 KPI Pengguna/Nakes; 3 Tab Workspace Admin) |
| 9 | `GET /akun/keamanan` | `account.security` | `AuthController@showAccountSecurity` | `account/security.blade.php` | Semua Peran | Halaman profil akun & formulir ubah kata sandi |
| 10 | `PUT /akun/profil` | `account.profile.update` | `AuthController@updateProfile` | — | Semua Peran | Memperbarui nama tampilan pengguna |
| 11 | `PUT /akun/sandi` | `account.password.update` | `AuthController@updatePassword` | — | Semua Peran | Ubah kata sandi (wajib verifikasi sandi lama + regenerasi sesi) |
| 12 | `GET /skrining/baru` | `skrining.create` | `ScreeningController@create` | `skrining/create.blade.php` | Semua Peran | Formulir skrining 21 indikator BRFSS dalam 3 tahap terstruktur |
| 13 | `POST /skrining` | `skrining.store` | `ScreeningController@store` | — | Semua Peran | Validasi 21 fitur → Inferensi XGBoost + TreeSHAP + LLM → Simpan DB |
| 14 | `GET /skrining/riwayat` | `skrining.index` | `ScreeningController@index` | `skrining/index.blade.php` | Semua Peran | Tabel riwayat skrining + filter status + pencarian pseudonim + panel UU PDP |
| 15 | `GET /skrining/bandingkan` | `skrining.compare` | `ScreeningController@compare` | `skrining/compare.blade.php` | Semua Peran | Perbandingan 2 skrining antar-waktu + progress bar probabilitas + Delta ($\Delta$) |
| 16 | `POST /skrining/hapus-semua` | `skrining.purge` | `ScreeningController@purgeMyData` | — | Semua Peran | Penghapusan permanen seluruh data pribadi akun sesuai hak UU PDP |
| 17 | `GET /skrining/{screening}` | `skrining.show` | `ScreeningController@show` | `skrining/show.blade.php` | Pemilik (Policy) | Detail Laporan SPK 3 Tab (Narasi LLM, TreeSHAP, 21 Fitur) + rating inline Nakes |
| 18 | `GET /skrining/{screening}/narasi` | `skrining.narasi` | `ScreeningController@pollNarrative` | JSON | Pemilik (Policy) | Endpoint *polling* status narasi LLM secara asinkron (Alpine.js) |
| 19 | `POST /skrining/{screening}/regenerasi-narasi` | `skrining.regenerate` | `ScreeningController@regenerateNarrative` | — | Pemilik (Policy) | Menyusun ulang narasi AI menggunakan konfigurasi provider LLM terkini |
| 20 | `GET /skrining/{screening}/pdf` | `skrining.pdf` | `ScreeningController@downloadPdf` | `skrining/pdf.blade.php` | Pemilik (Policy) | Generasi & unduh berkas laporan SPK PDF (`DomPDF`) |
| 21 | `DELETE /skrining/{screening}` | `skrining.destroy` | `ScreeningController@destroy` | — | Pemilik (Policy) | Menghapus satu entri riwayat skrining tertentu |

### C. Rute Tenaga Medis & Administrator (`RM6` & Riset/Tata Kelola)

| No | Method & URL | Nama Rute | Controller & Method | View Blade | Akses | Fungsi Utama |
|---:|---|---|---|---|---|---|
| 22 | `GET /nakes/penilaian` | `nakes.ratings.index` | `NakesRatingController@index` | `nakes/ratings.blade.php` | `nakes`, `admin` | Antrean evaluasi kualitas narasi LLM (rubrik Likert 1–5) + ringkasan faithfulness |
| 23 | `POST /nakes/penilaian/{interpretation}` | `nakes.ratings.store` | `NakesRatingController@store` | — | `nakes`, `admin` | Simpan / perbarui skor Likert (Akurasi, Kejelasan, Kegunaan, Keamanan) |
| 24 | `GET /admin/eksperimen` | `admin.experiments` | `AdminController@experiments` | `admin/experiments.blade.php` | `admin` | Dashboard Riset RM1–RM6: Baseline, Weakness Gate, E0–E6, CM 3×3, SHAP Global |
| 25 | `POST /admin/eksperimen/sinkron` | `admin.experiments.sync` | `AdminController@syncExperiments` | — | `admin` | Impor ulang artefak JSON/PNG terbaru dari `ml/artifacts/` ke database |
| 26 | `GET /admin/llm-config` | `admin.llm.config` | `AdminController@llmConfig` | `admin/llm-config.blade.php` | `admin` | Ruang input API Key LLM pihak ketiga (6 preset) + log panggilan LLM terbaru |
| 27 | `POST /admin/llm-config` | `admin.llm.update` | `AdminController@updateLlmConfig` | — | `admin` | Enkripsi & simpan API key, sinkronisasi ke FastAPI, dan uji koneksi live |
| 28 | `GET /admin/models` & `POST /admin/models/{id}/activate` | `admin.models`, `admin.models.activate` | `AdminController@models`, `activateModel` | `admin/models.blade.php` | `admin` | Registri versi model XGBoost & aktivasi versi model produksi |
| 29 | `GET /admin/users`, `POST /admin/users`, `PATCH /admin/users/{user}/role` | `admin.users`, `admin.users.store`, `admin.users.role` | `AdminController@users`, `storeUser`, `updateUserRole` | `admin/users.blade.php` | `admin` | Manajemen pengguna & RBAC (modal tambah akun + proteksi anti-*self-lockout*) |
| 30 | `GET /admin/ratings/export` | `admin.ratings.export` | `AdminController@exportRatingsCsv` | CSV Stream | `admin` | Ekspor dataset penilaian pakar Likert (17 kolom) ke file `.csv` untuk analisis tesis |
| 31 | `GET /admin/audit-logs` | `admin.audit` | `AdminController@auditLogs` | `admin/audit-logs.blade.php` | `admin` | Tabel kronologis jejak audit keamanan, privasi UU PDP, dan aktivitas admin |

---

## 3. Rincian Fitur Antarmuka per Halaman (Bahan Narasi BAB IV)

### 3.1 Halaman Publik & Autentikasi
- **Beranda (`welcome.blade.php`)**: Hero 2 kolom (kiri: judul, proposisi nilai XGBoost + TreeSHAP + LLM, tombol **Daftar & Mulai Skrining** serta **Masuk ke Akun**; kanan: kartu *preview* model produksi aktif menampilkan versi `xgb-v1.0.0`, skenario pemenang `E6`, batang distribusi 3 kelas, nilai ROC-AUC OvR, Balanced Accuracy, dan indikator Guardrail 7-Lapis), diikuti bagian **Alur Kerja 3 Tahap** (*01 Input 21 Indikator* → *02 Prediksi XGBoost + TreeSHAP* → *03 Narasi LLM Tervalidasi*) dan banner **Disclaimer Klinis**.
- **Metodologi & Keterbatasan (`about.blade.php`)**: Adaptif terhadap status login (`layouts.guest` atau `layouts.app`). Menampilkan 4 kartu metadata model aktif (versi, skenario pemenang, SHA-256 hash dataset, ROC-AUC OvR), 2 kartu transparansi keterbatasan dataset BRFSS 2015 & prinsip XAI/LLM, serta tabel **Codebook 21 Fitur** lengkap (kode, label Bahasa Indonesia, tipe, rentang valid) yang dibaca langsung dari `feature_schema.json`.
- **Masuk (`auth/login.blade.php`) & Daftar (`auth/register.blade.php`)**: Formulir autentikasi standar dengan validasi *client-side* (`:user-invalid`) dan *server-side*, *rate limiter* 8 percobaan/menit pada login, serta persetujuan *informed consent* non-diagnostik wajib pada registrasi.

### 3.2 Workspace Multi-Peran & Modul Skrining SPK
- **Dashboard Multi-Peran (`dashboard.blade.php`)**:
  - Header ringkas menampilkan nama bersih pengguna (`$user->displayName()`), *Role Badge* terpisah, badge versi model aktif, dan 2 tombol aksi utama sejajar.
  - **Untuk Admin & Peneliti**: Menggunakan **3 Tab Workspace**: (1) *Ringkasan Sistem & AI* (4 kartu KPI: Skenario Eksperimen, Layanan AI/LLM terformat rapi mis. `OpenAI Compatible · gpt-4o-mini` + status `API Aktif` / `Mode Templat`, Penilaian Pakar RM6, Total Skrining & Akun; plus status koneksi FastAPI), (2) *Aktivitas Skrining Pribadi*, dan (3) *Status Evaluasi RM6*.
  - **Untuk Pengguna Umum & Tenaga Medis**: Menampilkan banner antrean evaluasi RM6 (khusus Nakes), grid 4 kartu KPI (Total Skrining, Tidak Diabetes, Prediabetes, Diabetes), dan tabel riwayat skrining terbaru.
- **Formulir Skrining 21 Indikator (`skrining/create.blade.php`)**:
  - Dikelompokkan menjadi **3 tahap terstruktur** dengan *progress bar* persentase (`33%` → `66%` → `100%`):
    1. **Tahap 1 — Profil & Biometrik**: Kode pseudonim & pilihan gaya bahasa (khusus Nakes/Admin), jenis kelamin (`Sex`), input usia tahun dengan konversi otomatis ke 13 kategori BRFSS (`Age`), kalkulator berat & tinggi badan otomatis menjadi nilai & kategori `BMI`, serta kotak persetujuan `consent_data`.
    2. **Tahap 2 — Riwayat Medis**: 6 indikator klinis biner (`HighBP`, `HighChol`, `CholCheck`, `Stroke`, `HeartDiseaseorAttack`, `DiffWalk`), skala kesehatan umum `GenHlth` (1–5), serta jumlah hari kesehatan mental (`MentHlth`) dan fisik (`PhysHlth`) 0–30 hari.
    3. **Tahap 3 — Gaya Hidup & Persepsi Sosial-Ekonomi**: 7 indikator gaya hidup & akses layanan (`Smoker`, `PhysActivity`, `Fruits`, `Veggies`, `HvyAlcoholConsump`, `AnyHealthcare`, `NoDocbcCost`), `Education` (1–6), `Income` (1–8), dan strip ringkasan **21 / 21 Fitur Terisi** sebelum submit.
  - Khusus peran **Admin**, tersedia tombol *Preset Uji Model* (*Profil Rendah / Sedang / Tinggi*) untuk pengujian cepat model.
- **Laporan Detail Hasil SPK (`skrining/show.blade.php`) & Laporan PDF (`skrining/pdf.blade.php`)**:
  - Bagian atas: Header kasus (ID/pseudonim, waktu WIB, versi model, tombol **Unduh PDF** & **Skrining Ulang**), kartu hasil klasifikasi XGBoost berstatus warna semantik (probabilitas teratas + keyakinan model), grafik batang probabilitas 3 kelas (`Chart.js`), dan strip *Disclaimer Klinis Deterministik*.
  - Bagian bawah menggunakan **3 Tab Panel Aksesibel**:
    1. **Tab `Ringkasan & Narasi LLM`**: Narasi berbahasa Indonesia (*Ringkasan*, *▲ Faktor Pendorong*, *▼ Faktor Protektif*, *Saran Gaya Hidup Non-Farmakologis*, *Kapan ke Dokter/Faskes*), badge mode (`Narasi Templat Deterministik` / `LLM Aktif`), badge `✓ Tervalidasi Guardrail 7-Lapis`, *polling* otomatis saat `pending`, tombol `↻ Susun Ulang Narasi AI`, serta formulir penilaian Likert inline (khusus Nakes/Admin).
    2. **Tab `Analisis Fitur TreeSHAP`**: Grafik batang horizontal kontribusi lokal Top-K SHAP (`Chart.js`, otomatis *resize* saat tab dibuka), nilai *base value* log-odds, legenda warna/panah (▲ Rose pendorong risiko vs ▼ Emerald protektif), dan kartu rincian tiap fitur terurut berdasarkan $|SHAP|$.
    3. **Tab `Data Input 21 Fitur`**: Grid 3 kolom seluruh 21 indikator yang dimasukkan.
  - **Ekspor PDF (`ReportPdfService` + `skrining/pdf.blade.php`)**: Menghasilkan dokumen PDF cetak siap konsultasi dokter berisi ringkasan prediksi, tabel probabilitas 3 kelas, tabel Top-K SHAP, narasi LLM lengkap, ringkasan 21 fitur, dan disclaimer medis.
- **Riwayat Skrining & Kendali Data UU PDP (`skrining/index.blade.php`)**:
  - Toolbar terpadu: tab filter status (`Semua`, `Tidak Diabetes`, `Prediabetes`, `Diabetes`) di sisi kiri + kolom pencarian kode pseudonim di sisi kanan.
  - Tabel data dengan aksi `Detail`, `PDF`, dan `Hapus` per baris.
  - Panel terisolasi di bagian bawah halaman (**Privasi & Hak Penghapusan Data Pribadi — UU PDP**) dengan dialog konfirmasi `<dialog>` aman (`autofocus` pada tombol *Batal*).
- **Perbandingan Skrining Antar-Waktu (`skrining/compare.blade.php`)**:
  - Toolbar 1 baris (`Skrining A`, `Skrining B`, tombol `Bandingkan`), banner peringatan halus jika ID yang dipilih sama persis, legenda arah TreeSHAP, *visual progress bar* probabilitas 3 kelas dilengkapi **badge selisih (`Δ`)** pada Skrining B, perbandingan BMI (dengan delta) + Hipertensi + Aktivitas Fisik, dan Top-4 fitur TreeSHAP berdampingan.
- **Profil & Keamanan Akun (`account/security.blade.php`)**: Pembaruan nama profil dan penggantian kata sandi (wajib verifikasi `current_password` + konfirmasi minimal 8 karakter).

### 3.3 Modul Tenaga Medis & Modul Administrator/Peneliti
- **Penilaian Narasi LLM — RM6 (`nakes/ratings.blade.php`)**: Menampilkan 4 kartu KPI evaluasi otomatis (sampel uji 60 kasus, Faithfulness SHAP, Kepatuhan Guardrail, jumlah yang sudah dinilai) dan antrean kartu kasus 2 kolom (kiri: badge Top-K SHAP + narasi LLM lengkap; kanan: formulir rubrik Likert 1–5 untuk Akurasi, Kejelasan, Kegunaan, Keamanan + komentar klinis).
- **Dashboard Eksperimen Riset E0–E6 & SHAP (`admin/experiments.blade.php`)**: Menampilkan 4 kartu KPI RM1–RM6, kotak diagnosis *Weakness Gate* (`W1`–`W3`), tabel matriks komparasi lengkap `E0`–`E6` dengan penanda `BEST` dan justifikasi empiris, grafik batang perbandingan Macro-F1 & Balanced Accuracy (`Chart.js`), **Confusion Matrix 3×3 interaktif** (dapat ganti skenario `E0`–`E6` lewat dropdown), grafik & tabel peringkat Top-12 Global TreeSHAP, serta tombol **`↻ Sinkronkan Artefak ML`** dan **`Unduh CSV RM6`**.
- **Konfigurasi API Key Layanan AI Pihak Ketiga (`admin/llm-config.blade.php`)**: Menyediakan 6 tombol **Preset Cepat** (*OpenAI Official*, *Google Gemini*, *Groq Cloud*, *OpenRouter*, *DeepSeek API*, *Anthropic Claude*), input password API Key (*masked* & terenkripsi di DB), pilihan opsi hapus key, pengaturan `Base URL`, `Model`, `Temperature`, `Top-K SHAP`, `Prompt Version`, tombol **Simpan & Sinkronkan ke ML Service** dengan uji koneksi langsung, kartu ringkasan Guardrail 7-Lapis, serta tabel log panggilan interpretasi LLM terbaru.
- **Tata Kelola & Audit (`admin/models.blade.php`, `admin/users.blade.php`, `admin/audit-logs.blade.php`)**: Navigasi 3 sub-tab terpadu (`governance-tabs.blade.php`) untuk aktivasi versi model XGBoost, CRUD pengguna & peran RBAC (dengan modal dialog native `<dialog>` dan proteksi anti-*self-demotion*), serta tabel kronologis log audit sistem.

---

## 4. Arsitektur Lapisan Backend Laravel (`web/app/`)

| Lapisan | Nama Kelas | Tanggung Jawab Utama |
|---|---|---|
| **Services** | `FeatureMapper` | Sumber tunggal 21 fitur di Laravel (membaca `feature_schema.json`), konversi `ageYearsToCategory()`, kalkulasi `computeBmi()`, kategori BMI Asia-Pasifik/WHO, & teks disclaimer deterministik |
| | `MlClient` | Klien HTTP aman (`X-Service-Token`) ke FastAPI (`/health`, `/v1/assess`, `/v1/interpret`, `/v1/llm/config`) dengan *graceful fallback* terkalibrasi bila proses Python sedang luring |
| | `ScreeningService` | Orkestrasi transaksi database (`DB::transaction`): simpan `Screening` (UUID) → panggil `MlClient::assess()` → simpan `Prediction` → jalankan `GenerateInterpretationJob` → catat `AuditLog` |
| | `ExperimentImporter` | Mengimpor artefak eksperimen (`E0`–`E6`, `weakness_report.json`, `selection_report.json`, `shap_global.json`, `llm_eval/summary.json`, `eda_summary.json`, dan plot PNG) ke database Laravel |
| | `ReportPdfService` | Merender view `skrining/pdf.blade.php` menjadi dokumen PDF biner melalui `DomPDF` |
| **Jobs & CLI** | `GenerateInterpretationJob` | Memanggil `/v1/interpret` dengan konfigurasi LLM terdekripsi & menyimpan narasi tervalidasi beserta latensi & token |
| | `ImportExperimentsCommand` | Perintah Artisan `php artisan experiments:import` untuk sinkronisasi artefak ML dari terminal |
| **Security** | `EnsureUserHasRole` | Middleware RBAC (`role:pengguna\|nakes\|admin`) sekaligus memblokir akun nonaktif (`is_active = false`) |
| | `ScreeningPolicy` | Otorisasi kepemilikan data skrining (mencegah serangan IDOR lintas pengguna) |
| | `StoreScreeningRequest` | Validasi ketat 21 fitur sesuai rentang BRFSS + konversi otomatis `age_years` & `weight_kg`/`height_cm` |
| | `Setting` (Model) | Penyimpanan konfigurasi runtime dengan enkripsi simetris AES-256 (`Crypt::encryptString` prefix `enc:`) untuk `llm_api_key` |

---

## 5. Tabel Pengujian Fungsional (*Black-Box* & Keamanan Web — Siap BAB IV)

Seluruh skenario berikut telah diverifikasi secara otomatis melalui `web/tests/Feature/DiaXplainTest.php` dan `ExampleTest.php` (**8/8 metode pengujian lulus, 115 *assertions*, 0 gagal**):

| Kode | Modul Diuji | Skenario Pengujian | Hasil yang Diharapkan | Status |
|---|---|---|---|---|
| **U1** | Halaman Publik | Akses `/`, `/tentang-model`, `/login`, `/register` tanpa login | Status `200 OK`, tampil layout Guest bersih tanpa celah demo | **Lulus** |
| **U2** | Proteksi Autentikasi | Akses rute terproteksi (`/dashboard`, `/skrining/baru`, `/nakes/penilaian`, `/admin/*`, `/akun/keamanan`) oleh tamu | Seluruhnya di-*redirect* (`302`) ke `/login` | **Lulus** |
| **U3** | Peniadaan Bypass Demo | Mengirim `POST /demo-login/{admin\|nakes\|pengguna}` | Mengembalikan `404 Not Found` (rute tidak ada) | **Lulus** |
| **U4** | Autentikasi & Sandi | Login dengan sandi salah vs benar, lalu ubah kata sandi via `PUT /akun/sandi` | Sandi salah ditolak; sandi benar masuk & pembaruan sandi sukses dengan validasi sandi lama | **Lulus** |
| **U5** | `FeatureMapper` | Konversi usia (21→1, 57→8, 84→13) & hitung BMI (78 kg / 165 cm → 28,7) | Akurat sesuai standar kategori BRFSS 2015 | **Lulus** |
| **U6** | Alur Skrining SPK | Submit `POST /skrining` 21 fitur → buka Detail SPK → *polling* `/narasi` → unduh `/pdf` | Tersimpan di DB, tampil prediksi + TreeSHAP + narasi JSON (`done`), PDF `200 OK` | **Lulus** |
| **U7** | Proteksi IDOR | Pengguna B mencoba mengakses `/skrining/{uuid_milik_A}` | Ditolak `403 Forbidden` oleh `ScreeningPolicy` | **Lulus** |
| **U8** | Kontrol RBAC | Pengguna Umum mengakses `/admin/eksperimen`, `/admin/llm-config`, `/nakes/penilaian` | Seluruhnya ditolak `403 Forbidden` oleh `EnsureUserHasRole` | **Lulus** |
| **U9** | Evaluasi Pakar (RM6) | Tenaga Medis membuka `/nakes/penilaian` dan mengirim skor Likert 1–5 | Skor tersimpan di `narrative_ratings` dan tercatat di `audit_logs` | **Lulus** |
| **U10** | Konfigurasi & Enkripsi API Key | Admin menyimpan API Key pihak ketiga via `POST /admin/llm-config` | Key tersimpan terenkripsi (`enc:...`) di `settings` dan dapat didekripsi via `Setting::getSecret()` | **Lulus** |
| **U11** | Anti-Self-Lockout Admin | Admin mencoba menurunkan peran atau menonaktifkan akunnya sendiri | Ditolak dengan pesan peringatan; status `admin` dan `is_active` tetap terjaga | **Lulus** |
| **U12** | Render Multi-Peran | Akses seluruh halaman Dashboard, Riwayat, Bandingkan, Eksperimen, Model, User, Audit | Seluruh halaman merender `200 OK` dengan nama tampilan bersih tanpa duplikasi peran | **Lulus** |

---

## 6. Daftar Rekomendasi Tangkapan Layar (*Screenshot*) untuk BAB IV

| Nomor Gambar (Saran) | Halaman / Rute | Akun Login | Fokus Poin yang Dijelaskan di Naskah |
|---|---|---|---|
| **Gambar 4.x (1)** | Beranda (`/`) | Tamu | Hero 2 kolom, *preview* performa model aktif `E6`, alur kerja 3 tahap, & *disclaimer* klinis |
| **Gambar 4.x (2)** | Metodologi & Codebook (`/tentang-model`) | Tamu / Auth | Transparansi keterbatasan dataset BRFSS & tabel Codebook 21 fitur |
| **Gambar 4.x (3)** | Formulir Skrining (`/skrining/baru`) | Pengguna Umum | Stepper 3 tahap, kalkulator BMI & konversi kategori usia otomatis |
| **Gambar 4.x (4)** | Detail Laporan SPK — Tab Narasi (`/skrining/{id}`) | Pengguna Umum | Kartu status klasifikasi, grafik probabilitas 3 kelas, & narasi LLM tervalidasi Guardrail 7-Lapis |
| **Gambar 4.x (5)** | Detail Laporan SPK — Tab TreeSHAP (`/skrining/{id}`) | Pengguna Umum | Grafik batang lokal TreeSHAP, *base value*, serta daftar fitur pendorong (▲) dan protektif (▼) |
| **Gambar 4.x (6)** | Riwayat & Perbandingan (`/skrining/riwayat`, `/skrining/bandingkan`) | Pengguna Umum | Filter status, panel hak hapus data UU PDP, & perbandingan probabilitas antar-waktu dengan Delta ($\Delta$) |
| **Gambar 4.x (7)** | Penilaian Narasi Pakar (`/nakes/penilaian`) | Tenaga Medis | Kartu evaluasi 2 kolom (SHAP + Narasi LLM vs Formulir Rubrik Likert 1–5) |
| **Gambar 4.x (8)** | Dashboard Eksperimen (`/admin/eksperimen`) | Admin | KPI RM1–RM6, diagnosis *Weakness Gate*, matriks `E0`–`E6`, Confusion Matrix 3×3, & TreeSHAP Global |
| **Gambar 4.x (9)** | Konfigurasi API Key LLM (`/admin/llm-config`) | Admin | Preset 6 penyedia API pihak ketiga, input API key terenkripsi, uji koneksi, & log panggilan LLM |
| **Gambar 4.x (10)** | Tata Kelola & Log Audit (`/admin/users`, `/admin/audit-logs`) | Admin | Manajemen pengguna/RBAC & jejak audit aktivitas keamanan sistem |
