# Dokumentasi Arsitektur Sistem, Basis Data, API & Keamanan — Purwarupa DiaXplain

> **Dokumen Referensi Penulisan BAB III (Subbab 3.12 Perancangan Purwarupa DiaXplain) & BAB IV (Implementasi & Pengujian Sistem)**

---

## 1. Arsitektur Sistem Hybrid (Laravel 12 + FastAPI Python)

**DiaXplain** menerapkan arsitektur *decoupled two-tier microservice* yang memisahkan antarmuka web & tata kelola data (PHP/Laravel 12) dari mesin komputasi Machine Learning, TreeSHAP, dan orkestrasi LLM (Python 3.11+ / FastAPI):

```mermaid
flowchart LR
    U["Browser Pengguna\n(Pengguna Umum, Tenaga Medis, Admin)"] -->|HTTPS / Session + CSRF| WEB["Aplikasi Web SPK\nLaravel 12 (Blade, Tailwind, Alpine.js, Chart.js, DomPDF)"]
    WEB <-->|ORM Eloquent| DB[("Basis Data Relasional\nSQLite / MySQL 8")]
    WEB -->|REST JSON + X-Service-Token\n/v1/assess & /v1/interpret| ML["ML & XAI Service\nPython FastAPI (Port 8001)"]
    ML -->|Load Artifacts| ART[("Model & Artefak\nmodel_v1/xgb_best.json\nfeature_schema.json")]
    ML -->|TreeExplainer| SHAP["Modul TreeSHAP\nLokal & Global"]
    ML -->|HTTPS API Key Terenkripsi| LLM["Third-Party LLM API\n(OpenAI / Gemini / Groq / Claude)"]
    LLM -->|JSON Narasi| VAL["Guardrail Validator 7-Lapis\n+ Fallback Deterministik"]
    VAL --> ML
```

### Tumpukan Teknologi (*Tech Stack*)
- **Lapisan ML & XAI (`ml/`)**: Python 3.13, `xgboost`, `shap`, `optuna`, `imbalanced-learn`, `scikit-learn`, `fastapi`, `uvicorn`, `pydantic`, `httpx`, `matplotlib`, `pytest`.
- **Lapisan Aplikasi Web (`web/`)**: Laravel 12 (PHP 8.4), Blade Templating, Tailwind CSS (Clinical SaaS Design System), Alpine.js, Chart.js 4, DomPDF (`dompdf/dompdf`), PHPUnit.
- **Kontainerisasi**: `docker-compose.yml`, `docker/python/Dockerfile`, `docker/php/Dockerfile`.

---

## 2. Diagram Urutan (*Sequence Diagram*) Alur Skrining hingga Laporan SPK

```mermaid
sequenceDiagram
    actor User as Pengguna / Nakes
    participant Web as Laravel 12 (ScreeningService)
    participant DB as Database (SQLite/MySQL)
    participant ML as FastAPI ML Service
    participant LLM as 3rd-Party LLM API + Guardrail

    User->>Web: 1. Submit Form Skrining 21 Fitur (3 Tahap)
    Web->>Web: 2. Validasi StoreScreeningRequest + FeatureMapper (BMI & Age)
    Web->>DB: 3. Simpan entitas screenings (UUID + consent_data)
    Web->>ML: 4. POST /v1/assess (X-Service-Token + 21 fitur terurut)
    ML->>ML: 5. Prediksi XGBoost (multi:softprob) + TreeSHAP Lokal Top-K
    ML-->>Web: 6. Return label, probabilitas 3 kelas, SHAP lokal, input_summary
    Web->>DB: 7. Simpan entitas predictions
    Web->>ML: 8. POST /v1/interpret (JSON fakta anonim + LLM config)
    ML->>LLM: 9. Panggil API LLM (tanpa PII) + Validasi Guardrail 7-Lapis
    LLM-->>ML: 10. Return narasi JSON tervalidasi (atau Fallback Deterministik)
    ML-->>Web: 11. Return narasi + metadata validasi & latensi
    Web->>DB: 12. Simpan interpretations + audit_logs
    Web-->>User: 13. Tampilkan Detail Laporan SPK (Tab Narasi, Tab TreeSHAP, Tab 21 Fitur, PDF)
```

---

## 3. Entity Relationship Diagram (ERD — 9 Tabel Basis Data)

Didefinisikan pada `web/database/migrations/0001_01_01_000000_create_users_table.php` dan `0001_01_01_000003_create_diaxplain_tables.php`:

```mermaid
erDiagram
    users ||--o{ screenings : "membuat"
    users ||--o{ narrative_ratings : "menilai (nakes/admin)"
    users ||--o{ audit_logs : "melakukan"
    model_versions ||--o{ experiment_runs : "memiliki"
    model_versions ||--o{ predictions : "menghasilkan"
    screenings ||--|| predictions : "memiliki"
    screenings ||--o{ interpretations : "memiliki"
    predictions ||--o{ interpretations : "dijelaskan_oleh"
    interpretations ||--o{ narrative_ratings : "dinilai_dalam"

    users {
        bigint id PK
        string name
        string email UK
        string password
        string role "pengguna | nakes | admin"
        boolean is_active
        timestamp consent_at
    }
    model_versions {
        bigint id PK
        string name
        string version_tag
        string algorithm
        string technique
        json params
        json metrics
        string dataset_hash
        boolean is_active
    }
    experiment_runs {
        bigint id PK
        bigint model_version_id FK
        string code UK "E0..E6"
        string name
        string technique
        json cv_metrics
        json test_metrics
        json per_class
        json confusion
        float train_seconds
    }
    screenings {
        uuid id PK
        bigint user_id FK
        string patient_label "kode pseudonim"
        string audience "awam | tenaga_medis"
        json input "21 fitur BRFSS"
        json physical_meta
        boolean consent_data
    }
    predictions {
        bigint id PK
        uuid screening_id FK
        bigint model_version_id FK
        string label
        string label_id
        tinyint label_code "0 | 1 | 2"
        json probabilities
        string confidence_note
        json shap_local
        float base_value
    }
    interpretations {
        bigint id PK
        uuid screening_id FK
        bigint prediction_id FK
        string status
        json narrative
        json validation
        boolean used_fallback
        string provider
        string model_name
        string prompt_version
        int latency_ms
    }
    narrative_ratings {
        bigint id PK
        bigint interpretation_id FK
        bigint rater_id FK
        tinyint akurasi "1..5"
        tinyint kejelasan "1..5"
        tinyint kegunaan "1..5"
        tinyint keamanan "1..5"
        text komentar
    }
    settings {
        string key PK
        text value "API key terenkripsi enc:..."
    }
    audit_logs {
        bigint id PK
        bigint user_id FK
        string aksi
        string target
        json meta
    }
```

---

## 4. Kontrak REST API Internal (`FastAPI ML Service`)

Seluruh endpoint `/v1/*` dilindungi autentikasi header `X-Service-Token` dengan perbandingan *constant-time* (`hmac.compare_digest` pada `ml/src/diaxplain_ml/serve/security.py`):

| Method & Endpoint | Autentikasi | Fungsi Utama |
|---|---|---|
| `GET /health` | Publik (internal) | Cek status *liveness*, apakah model XGBoost termuat, versi model, dan status konfigurasi provider LLM |
| `GET /v1/model/info` | `X-Service-Token` | Mengembalikan metadata model aktif, parameter, dan metrik uji |
| `POST /v1/assess` | `X-Service-Token` | Validasi & pengurutan 21 fitur → Inferensi XGBoost (`multi:softprob`) + TreeSHAP lokal Top-K |
| `POST /v1/interpret` | `X-Service-Token` | Menerima JSON fakta terstruktur (tanpa PII) → Panggil LLM pihak ketiga → Guardrail 7-Lapis → Narasi JSON |
| `POST /v1/llm/config` | `X-Service-Token` | Sinkronisasi *runtime* provider, API key, Base URL, model, *temperature*, dan uji koneksi langsung |
| `POST /v1/reload` | `X-Service-Token` | Memuat ulang artefak model aktif tanpa restart layanan |

---

## 5. Arsitektur Peran (RBAC), Antarmuka SaaS, Keamanan & Privasi (UU PDP)

### 5.1 Pemisahan Antarmuka & Kontrol Akses 3 Peran
- **Guest Layout (`layouts/guest.blade.php`)**: Beranda (`/`) dengan Hero 2-kolom & alur 3 tahap, Metodologi & Codebook 21 Fitur (`/tentang-model`), Masuk (`/login`), dan Daftar (`/register`).
- **Authenticated Clinical SaaS App Shell (`layouts/app.blade.php`)**: Sidebar kiri *collapsible* (`260px` desktop / *native modal drawer* mobile), topbar sticky `64px` (breadcrumb, tombol `+ Skrining Baru`, menu profil + ubah sandi), dan pengelompokan menu dinamis:
  1. **Pengguna Umum (`pengguna`)**: Dashboard, Skrining Baru 3 Tahap (21 fitur + kalkulator BMI & usia otomatis), Detail Laporan SPK 3 Tab (Narasi LLM, TreeSHAP, Data 21 Fitur) + PDF, Riwayat Skrining (Filter Status & Pencarian), Bandingkan Skrining + Delta ($\Delta$), dan Privasi UU PDP.
  2. **Tenaga Medis / Klinisi (`nakes`)**: Seluruh fitur Pengguna + kolom Kode Pseudonim Pasien & pilihan gaya bahasa (`tenaga_medis` / `awam`) + modul **Penilaian Narasi LLM Skala Likert 1–5 (RM6)**.
  3. **Admin & Peneliti (`admin`)**: Seluruh fitur di atas + **Dashboard Tab Workspace**, **Dashboard Eksperimen E0–E6 & TreeSHAP Global**, **Konfigurasi API Key Layanan AI Pihak Ketiga**, **Registri Versi Model**, **Manajemen Pengguna & RBAC**, **Log Audit**, dan **Ekspor CSV Penilaian Pakar**.

### 5.2 Mekanisme Keamanan & Kepatuhan UU No. 27 Tahun 2022 (UU PDP)
1. **Autentikasi Penuh & Rate Limiting**: Tanpa celah bypass login; proteksi *brute-force* (`RateLimiter` 8 percobaan per menit), *session regeneration* saat login/ubah sandi, dan proteksi anti-*self-lockout* bagi Administrator.
2. **Proteksi IDOR (`ScreeningPolicy`)**: Pengguna hanya dapat melihat, mengunduh PDF, dan menghapus riwayat skrining miliknya sendiri (`403 Forbidden` jika mengakses UUID milik pengguna lain).
3. **Enkripsi Kredensial AI at Rest (`Setting::setSecret`)**: API Key LLM pihak ketiga disimpan terenkripsi menggunakan `Crypt::encryptString` (`enc:...`) di basis data.
4. **Minimisasi Data & Hak Penghapusan (UU PDP)**: Persetujuan eksplisit (`consent_data`), pseudonimisasi kode pasien, pemisahan total PII dari payload LLM, jejak `audit_logs`, dan tombol **Hapus Semua Data Saya (UU PDP)** dengan dialog konfirmasi aman.

---

## 6. Verifikasi & Hasil Pengujian Perangkat Lunak

Seluruh komponen telah diuji secara otomatis:
- **Pengujian Pipeline ML & Guardrail (`pytest ml/tests/test_diaxplain_ml.py`) — 6/6 Lulus (100%)**:
  1. `test_feature_conversions_and_validation`: Verifikasi urutan 21 fitur, konversi usia 1–13, dan kalkulasi BMI.
  2. `test_anti_leakage_split_and_resampling`: Verifikasi *stratified split* dan penolakan *resampling* pada *test set*.
  3. `test_weakness_gate_identifies_imbalance`: Verifikasi pemicuan aturan `W1`–`W3` pada baseline `E0`.
  4. `test_shap_normalization_and_additivity`: Verifikasi bentuk tensor `(n, 21, 3)` dan sifat aditif $\sum \text{SHAP} + \text{base} \approx \text{margin}$.
  5. `test_llm_validator_adversarial_and_fallback`: Verifikasi deteksi halusinasi fitur, pembalikan arah SHAP, klaim diagnosis, nama obat, angka BMI salah, dan *fallback* deterministik.
  6. `test_fastapi_endpoints`: Verifikasi `/health`, `/v1/assess`, `/v1/interpret`, dan autentikasi `X-Service-Token`.
- **Pengujian Aplikasi Web & Keamanan Laravel (`PHPUnit`) — 8/8 Lulus (115 Assertions, 100%)**:
  - Validasi `FeatureMapper`, alur *end-to-end* skrining → prediksi → SHAP → interpretasi → polling JSON → PDF, proteksi IDOR & RBAC, enkripsi API Key, penolakan `404` pada rute demo yang dihapus, *redirect* autentikasi seluruh rute terproteksi, ubah kata sandi, dan proteksi anti-*self-demotion* Admin.
