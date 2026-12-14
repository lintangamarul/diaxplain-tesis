# Panduan Menggunakan Dokumentasi Ini bersama AI untuk Menulis Naskah Tesis

Dokumen ini memandu Anda cara melampirkan dokumentasi teknis **DiaXplain** ke AI (ChatGPT, Claude, Gemini) agar penulisan **BAB I s.d. BAB V** tesis Anda tetap **konsisten 100% dengan kode & hasil eksperimen nyata** (bebas halusinasi angka, rumus, maupun fitur).

---

## 1. Berkas yang Wajib Dilampirkan ke AI

Saat meminta AI membantu menulis atau merevisi naskah tesis, lampirkan berkas berikut sesuai bab yang sedang dikerjakan:

| Bab Tesis | Berkas yang Dilampirkan ke AI | Fokus Isi Bab |
|---|---|---|
| **BAB I (Pendahuluan)** | `TESIS_ML_AI_ALGORITMA_LENGKAP.md` (Bagian 1 & 3) | Latar belakang, `RM1`–`RM6`, Batasan Masalah, Tabel 1.1 Keterkaitan RM–Tujuan–Metode–Luaran |
| **BAB II (Studi Pustaka)** | `TESIS_ML_AI_ALGORITMA_LENGKAP.md` (Bagian 2, 4, 6, 7) | Teori Diabetes, BRFSS 2015, XGBoost (rumus Taylor & Split Gain), Class Imbalance (Class Weight, SMOTE/SMOTENC/SMOTETomek), Optuna TPE, TreeSHAP (rumus Shapley), LLM & Guardrail 7-Lapis |
| **BAB III (Metode Penelitian)** | `TESIS_ML_AI_ALGORITMA_LENGKAP.md` + `TESIS_ARSITEKTUR_SISTEM_DIAXPLAIN.md` + `TESIS_IMPLEMENTASI_WEB_DAN_FITUR.md` | Rancangan penelitian, Tabel Codebook 21 fitur, protokol anti-leakage, *Weakness Gate*, matriks `E0`–`E6`, ruang Optuna, evaluasi XAI & LLM, arsitektur sistem, ERD, Sequence Diagram, kontrak API, & peta fitur web |
| **BAB IV (Hasil & Pembahasan)** | `TESIS_ML_AI_ALGORITMA_LENGKAP.md` + `TESIS_ARSITEKTUR_SISTEM_DIAXPLAIN.md` + `TESIS_IMPLEMENTASI_WEB_DAN_FITUR.md` + plot PNG di `ml/artifacts/` | Hasil EDA, hasil baseline `E0`, hasil *Weakness Gate* (`W1`–`W3`), perbandingan `E0`–`E6` + CI 95% + Wilcoxon, analisis TreeSHAP global & lokal, evaluasi 60 kasus LLM + ablasi + rubrik pakar, implementasi 16 halaman web DiaXplain & tabel pengujian *Black-Box* (`U1`–`U12`) |
| **BAB V (Kesimpulan & Saran)** | `TESIS_ML_AI_ALGORITMA_LENGKAP.md` (Bagian 1, 5, 6.2, 7.4) | Jawaban eksplisit atas `RM1` s.d. `RM6` didukung angka empiris, keterbatasan penelitian, dan saran pengembangan lanjutan |

---

## 2. Daftar Gambar & Artefak Visual yang Sudah Tersedia di Proyek

Anda dapat langsung memasukkan gambar beresolusi tinggi hasil pipeline ke dalam BAB III & BAB IV:
- **EDA (`ml/artifacts/eda/`)**: Distribusi kelas `Diabetes_012`, distribusi BMI, korelasi fitur.
- **Eksperimen `E0`–`E6` (`ml/artifacts/experiments/E*/`)**: *Confusion Matrix* 3×3 dan kurva *One-vs-Rest ROC* untuk masing-masing skenario `E0`, `E1`, `E2`, `E2b`, `E3`, `E4`, `E5`, dan `E6`.
- **Explainable AI (`ml/artifacts/shap/`)**: Grafik global *mean(|SHAP|)* bar plot, beeswarm plot, dan dependence plot.
- **Diagram Arsitektur & Basis Data**: Diagram Mermaid pada [TESIS_ARSITEKTUR_SISTEM_DIAXPLAIN.md](TESIS_ARSITEKTUR_SISTEM_DIAXPLAIN.md) (Arsitektur Hybrid, Sequence Diagram, dan ERD 9 tabel) dapat langsung dirender di `mermaid.live` menjadi PNG/SVG beresolusi tinggi untuk disisipkan ke Microsoft Word.
- **Tangkapan Layar Purwarupa DiaXplain**: Halaman Landing, Formulir Skrining 3 Tahap, Laporan Detail SPK (Tab Narasi LLM + Tab TreeSHAP), Perbandingan Skrining (Delta $\Delta$), Penilaian Narasi Pakar (RM6), Dashboard Eksperimen `E0`–`E6`, dan Konfigurasi API Key LLM.

---

## 3. Contoh Template Prompt untuk AI Penulis Tesis

### A. Prompt Menyusun / Menyempurnakan BAB II (Landasan Teori ML, XAI & LLM)
```text
Saya sedang menyusun BAB II Studi Pustaka tesis Magister Teknologi Informasi (Unisbank Semarang) berjudul "Pengembangan Sistem Pendukung Keputusan Klasifikasi Status Diabetes Menggunakan XGBoost dengan Explainable AI (SHAP) dan Large Language Model untuk Interpretasi Hasil Prediksi".
Gunakan dokumen terlampir `TESIS_ML_AI_ALGORITMA_LENGKAP.md` sebagai satu-satunya sumber fakta teknis.
Susun subbab 2.3 (XGBoost), 2.4 (Class Imbalance), 2.5 (Optimasi Hyperparameter Optuna), 2.7 (Explainable AI & TreeSHAP), dan 2.8 (LLM & Guardrail 7-Lapis) dalam Bahasa Indonesia akademik formal (gaya paragraf mengalir, bernomor persamaan II.1 dst., tanpa bullet berlebihan). Jangan mengarang metrik atau algoritma di luar dokumen lampiran.
```

### B. Prompt Menyusun BAB III (Metode Penelitian)
```text
Berdasarkan dokumen terlampir `TESIS_ML_AI_ALGORITMA_LENGKAP.md` dan `TESIS_ARSITEKTUR_SISTEM_DIAXPLAIN.md`, susun naskah lengkap BAB III Metode Penelitian mengikuti subbab 3.1 sampai 3.12 (termasuk skema Input-Proses-Output, tabel Codebook 21 fitur BRFSS, protokol anti-leakage split 80:20 & 5-Fold CV, formulasi Weakness Gate W1-W3, matriks eksperimen E0-E6, ruang pencarian Optuna, prosedur TreeSHAP, arsitektur Guardrail 7-Lapis LLM, serta perancangan sistem DiaXplain Laravel 12 + FastAPI). Gunakan bahasa akademik baku Indonesia.
```

### C. Prompt Menyusun BAB IV (Hasil dan Pembahasan)
```text
Berdasarkan angka empiris aktual pada `TESIS_ML_AI_ALGORITMA_LENGKAP.md` (Bagian 5, 6.2, dan 7.4) serta `TESIS_ARSITEKTUR_SISTEM_DIAXPLAIN.md` (Bagian 5 dan 6), susun draf BAB IV Hasil dan Pembahasan secara runtut menjawab RM1 hingga RM6:
1. Hasil EDA & Distribusi Kelas BRFSS.
2. Hasil Baseline E0 dan Diagnosis Weakness Gate (W1-W3) beserta pola misklasifikasi.
3. Perbandingan Komparatif E0-E6 (5-Fold CV, Test Set, Confusion Matrix, Bootstrap CI 95%, Uji Wilcoxon) dan justifikasi pemilihan Best Model E6.
4. Analisis Global & Lokal TreeSHAP (makna klinis Top-5 fitur: GenHlth, PhysHlth, HighBP, BMI, HighChol).
5. Hasil Evaluasi Modul LLM (60 kasus terstratifikasi, studi ablasi prompt, dan skor rubrik pakar Likert + Krippendorff's Alpha).
6. Implementasi Purwarupa DiaXplain dan hasil pengujian fungsional/keamanan (PHPUnit & pytest).
WAJIB gunakan persis angka yang ada di dokumen lampiran tanpa mengubah atau menambah angka fiktif.
```

### D. Catatan Penting Sebelum Menulis BAB IV Final
Jika Anda mengunduh dataset penuh Kaggle (`253.680` baris) dan menjalankan ulang `diaxplain run-pipeline --trials 30`, pastikan Anda memperbarui angka di Bagian 5, 6.2, dan 7.4 pada [TESIS_ML_AI_ALGORITMA_LENGKAP.md](TESIS_ML_AI_ALGORITMA_LENGKAP.md) dari berkas `ml/artifacts/experiments/E*/metrics.json`, `weakness_report.json`, `selection_report.json`, dan `shap/shap_global.json` sebelum melampirkannya ke AI untuk penyusunan BAB IV final.
