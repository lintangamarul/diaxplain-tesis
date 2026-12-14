# Dokumentasi Ilmiah Machine Learning, XAI (TreeSHAP) & LLM — Tesis DiaXplain

> **Dokumen Referensi Utama untuk Penulisan Naskah Tesis (BAB I–V)**  
> **Judul Tesis:** *Pengembangan Sistem Pendukung Keputusan Klasifikasi Status Diabetes Menggunakan XGBoost dengan Explainable AI (SHAP) dan Large Language Model untuk Interpretasi Hasil Prediksi*  
> **Penulis:** Lintang Amarul Fatah (NIM `25.01.85.0020`) — Program Studi Magister Teknologi Informasi (M.Kom), Fakultas Teknologi Informasi dan Industri, Universitas Stikubank (Unisbank) Semarang, 2026.

---

## 1. Pemetaan Rumusan Masalah (`RM1`–`RM6`) ke Implementasi Aktual

| Kode | Rumusan Masalah | Metode / Modul Kode | Artefak & Luaran Empiris |
|---|---|---|---|
| **RM1** | Performa model baseline XGBoost 3-kelas (`No Diabetes`, `Prediabetes`, `Diabetes`) pada *Diabetes Health Indicators Dataset* | `ml/src/diaxplain_ml/training/experiments.py` (`E0`) | `ml/artifacts/experiments/E0/metrics.json`, CM, ROC |
| **RM2** | Kelemahan utama model baseline XGBoost, khususnya efek *class imbalance* pada kelas minoritas `Prediabetes` | `ml/src/diaxplain_ml/analysis/weakness.py` (*Weakness Gate* `W1`–`W3`) | `ml/artifacts/experiments/weakness_report.json` |
| **RM3** | Teknik peningkatan performa paling sesuai (penanganan *class imbalance* dan/atau optimasi *hyperparameter*) | Matriks `E1`–`E6`: Class Weight, SMOTE, SMOTENC, SMOTETomek, Optuna HPO | `ml/artifacts/experiments/E1..E6/metrics.json` |
| **RM4** | Perbandingan performa baseline (`E0`) vs *improved* (`E1`–`E6`) dan pemilihan *Best Model* | 5-Fold Stratified CV, Bootstrap CI 95% (150–200 iterasi), Uji Wilcoxon Signed-Rank | `ml/artifacts/experiments/selection_report.json`, `ml/artifacts/model_v1/` |
| **RM5** | Penerapan Explainable AI (SHAP) untuk menjelaskan kontribusi fitur global & lokal pada *Best Model* | `ml/src/diaxplain_ml/explain/shap_explainer.py` (`TreeExplainer` 3-kelas) | `ml/artifacts/shap/shap_global.json`, plot beeswarm/bar/dependence |
| **RM6** | Modul interpretasi berbasis LLM (API Key pihak ketiga) yang akurat terhadap SHAP, berbahasa alami, dan bebas klaim diagnosis | `ml/src/diaxplain_ml/llm/` (Adapter, Pydantic Schema, 7-Layer Validator, Fallback) | `ml/artifacts/llm_eval/summary.json`, Rubrik Likert Pakar & CSV |

---

## 2. Daftar Lambang, Simbol, dan Singkatan

| Simbol / Singkatan | Keterangan |
|---|---|
| **BRFSS** | *Behavioral Risk Factor Surveillance System* (survei faktor risiko kesehatan CDC Amerika Serikat, 2015) |
| **XGBoost** | *Extreme Gradient Boosting* (algoritma *gradient boosted decision trees* terregularisasi) |
| **SMOTE / SMOTENC** | *Synthetic Minority Over-sampling Technique* / *Nominal and Continuous* |
| **SMOTETomek** | *Hybrid Resampling* gabungan oversampling SMOTE dan undersampling *Tomek Links* |
| **HPO / TPE** | *Hyperparameter Optimization* / *Tree-structured Parzen Estimator* (algoritma sampling Optuna) |
| **XAI / SHAP** | *Explainable Artificial Intelligence* / *SHapley Additive exPlanations* |
| **TreeSHAP** | Algoritma eksak polinomial untuk menghitung nilai Shapley pada model berbasis pohon keputusan |
| **LLM** | *Large Language Model* (model bahasa besar untuk generasi narasi interpretasi) |
| **SPK** | Sistem Pendukung Keputusan (*Decision Support System*) |
| **OvR ROC-AUC** | *One-vs-Rest Receiver Operating Characteristic — Area Under Curve* |
| **CI 95%** | *Confidence Interval* 95% (diestimasi melalui *non-parametric bootstrap*) |
| **UU PDP** | Undang-Undang No. 27 Tahun 2022 tentang Pelindungan Data Pribadi |
| $\mathcal{L}^{(t)}$ | Fungsi objektif terregularisasi XGBoost pada iterasi *boosting* ke-$t$ |
| $g_i, h_i$ | Gradien orde-1 dan Hessian orde-2 dari fungsi *loss* pada sampel ke-$i$ |
| $\gamma, \alpha, \lambda$ | Parameter regularisasi XGBoost (*minimum split loss*, $L_1$ *reg_alpha*, $L_2$ *reg_lambda*) |
| $w_c$ | Bobot kelas terimbang (*balanced class weight*) untuk kelas $c \in \{0, 1, 2\}$ |
| $\phi_i^{(c)}(x)$ | Nilai kontribusi lokal TreeSHAP fitur ke-$i$ terhadap kelas $c$ untuk observasi $x$ |
| $\phi_0^{(c)}$ | Nilai dasar (*base value* / *expected value* dalam ruang *log-odds*) untuk kelas $c$ |

---

## 3. Dataset Penelitian & Praproses Anti-Leakage

### 3.1 Spesifikasi Dataset (`Diabetes_012`)
- **Sumber Resmi**: *Diabetes Health Indicators Dataset* — CDC BRFSS 2015 (Teboul, 2021, Kaggle: `alexteboul/diabetes-health-indicators-dataset`, berkas `diabetes_012_health_indicators_BRFSS2015.csv`).
- **Dimensi Penuh Kaggle**: 253.680 baris × 22 kolom (1 kolom target `Diabetes_012` + 21 fitur indikator kesehatan).
- **Target 3 Kelas**:
  - `0` — `No Diabetes` (**Tidak Diabetes**)
  - `1` — `Prediabetes` (**Prediabetes** — kelas minoritas ekstrem, ~1,8%–1,9%)
  - `2` — `Diabetes` (**Diabetes**, ~13,5%–13,9%)
- **Catatan Penting Status Data Artefak Saat Ini**:
  - Pipeline telah dieksekusi dan diverifikasi menggunakan dataset *calibrated bootstrap* BRFSS (`source_type: brfss_calibrated_bootstrap`, `15.450` baris, SHA-256 `55200359456b4460...`) dengan distribusi kelas yang dikalibrasi identik dengan BRFSS 2015 (`Tidak Diabetes`: 13.063 / 84,55%; `Prediabetes`: 295 / 1,91%; `Diabetes`: 2.092 / 13,54%).
  - Untuk naskah final **BAB IV**, peneliti dapat mengunduh dataset penuh Kaggle (`253.680` baris) lalu menjalankan ulang pipeline dengan 2 perintah:
    ```bash
    ml/.venv/bin/diaxplain download-dataset --force
    ml/.venv/bin/diaxplain run-pipeline --trials 30
    ```
    Seluruh tabel artefak JSON & plot PNG di `ml/artifacts/` akan otomatis diperbarui pada skala penuh.

### 3.2 Codebook 21 Fitur Masukan (`Single Source of Truth`)
Didefinisikan pada `ml/src/diaxplain_ml/features/codebook.py` dan diekspor ke `ml/artifacts/model_v1/feature_schema.json`:

| No | Kode Fitur | Label Bahasa Indonesia | Kelompok | Tipe | Rentang |
|---:|---|---|---|---|---|
| 1 | `HighBP` | Tekanan Darah Tinggi (Hipertensi) | Kondisi Kesehatan | Biner | `0` Tidak, `1` Ya |
| 2 | `HighChol` | Kolesterol Tinggi | Kondisi Kesehatan | Biner | `0` Tidak, `1` Ya |
| 3 | `CholCheck` | Pemeriksaan Kolesterol (5 Tahun Terakhir) | Akses Layanan | Biner | `0` Tidak, `1` Ya |
| 4 | `BMI` | Indeks Massa Tubuh (*Body Mass Index*) | Fisik & Demografi | Kontinu | `12`–`98` kg/m² |
| 5 | `Smoker` | Riwayat Merokok (≥ 100 Batang Seumur Hidup) | Gaya Hidup | Biner | `0` Tidak, `1` Ya |
| 6 | `Stroke` | Riwayat Stroke | Kondisi Kesehatan | Biner | `0` Tidak, `1` Ya |
| 7 | `HeartDiseaseorAttack` | Penyakit Jantung Koroner / Serangan Jantung | Kondisi Kesehatan | Biner | `0` Tidak, `1` Ya |
| 8 | `PhysActivity` | Aktivitas Fisik / Olahraga (30 Hari Terakhir) | Gaya Hidup | Biner | `0` Tidak, `1` Ya |
| 9 | `Fruits` | Konsumsi Buah Harian (≥ 1 Kali/Hari) | Gaya Hidup | Biner | `0` Tidak, `1` Ya |
| 10 | `Veggies` | Konsumsi Sayur Harian (≥ 1 Kali/Hari) | Gaya Hidup | Biner | `0` Tidak, `1` Ya |
| 11 | `HvyAlcoholConsump` | Konsumsi Alkohol Berat | Gaya Hidup | Biner | `0` Tidak, `1` Ya |
| 12 | `AnyHealthcare` | Kepemilikan Jaminan Kesehatan (BPJS / Asuransi) | Akses Layanan | Biner | `0` Tidak, `1` Ya |
| 13 | `NoDocbcCost` | Kendala Biaya Berobat ke Dokter (12 Bulan) | Akses Layanan | Biner | `0` Tidak, `1` Ya |
| 14 | `GenHlth` | Penilaian Kesehatan Umum Mandiri | Kondisi Kesehatan | Ordinal | `1` Sangat Baik – `5` Buruk |
| 15 | `MentHlth` | Hari Kesehatan Mental Kurang Baik (30 Hari) | Kondisi Kesehatan | Numerik Diskret | `0`–`30` hari |
| 16 | `PhysHlth` | Hari Kesehatan Fisik Kurang Baik (30 Hari) | Kondisi Kesehatan | Numerik Diskret | `0`–`30` hari |
| 17 | `DiffWalk` | Kesulitan Serius Berjalan / Naik Tangga | Kondisi Kesehatan | Biner | `0` Tidak, `1` Ya |
| 18 | `Sex` | Jenis Kelamin Biologis | Fisik & Demografi | Biner | `0` Perempuan, `1` Laki-laki |
| 19 | `Age` | Kelompok Usia (13 Kategori 5-Tahunan) | Fisik & Demografi | Ordinal | `1` (18–24) – `13` (≥80 thn) |
| 20 | `Education` | Tingkat Pendidikan Terakhir | Sosial-Ekonomi | Ordinal | `1` Tidak Sekolah – `6` Sarjana+ |
| 21 | `Income` | Tingkat Pendapatan Rumah Tangga | Sosial-Ekonomi | Ordinal | `1` Terendah – `8` Tertinggi |

### 3.3 Kebijakan Praproses, Duplikat, Outlier & Anti-Leakage
1. **Tanpa Feature Scaling**: Algoritma berbasis pohon keputusan (XGBoost) bersifat invarian terhadap transformasi monotonik sehingga tidak memerlukan *StandardScaler* / *MinMaxScaler*.
2. **Penanganan Outlier BMI**: Nilai ekstrem BMI dipertahankan saat pelatihan karena pohon keputusan tangguh terhadap *outlier* (pada EDA bootstrap: min `13.0`, Q25 `24.0`, median `28.0`, Q75 `33.0`, max `59.0`, IQR `9.0`). Validasi form aplikasi membatasi rentang aman `12`–`98` kg/m² dan memberi *warning* bila BMI < 14 atau > 65.
3. **Catatan Duplikat**: Pada survei terkuantisasi (biner/ordinal), profil identik antar responden dapat terjadi secara alami (2,91% pada sampel bootstrap).
4. **Protokol Anti-Leakage (`ml/configs/split.yaml`)**:
   - Pembagian awal **80% Train (`12.360` baris) : 20% Test (`3.090` baris)** menggunakan `StratifiedShuffleSplit` dengan `random_state = 42`.
   - Validasi silang menggunakan **5-Fold Stratified Cross-Validation** (`n_splits = 5`, `seed = 42`) **hanya di dalam 80% Train**.
   - Fungsi `apply_resampling_train_only(..., is_test_set=False)` secara eksplisit melempar `ValueError` jika dipanggil pada *test set*, menjamin seluruh *oversampling* (`SMOTE`, `SMOTENC`, `SMOTETomek`) hanya diterapkan pada lipatan latih (*training fold*) dan **tidak pernah** menyentuh *validation fold* maupun 20% *test set*.

---

## 4. Algoritma Machine Learning & Formulasi Matematis

### 4.1 Extreme Gradient Boosting (XGBoost Multikelas)
Model utama menggunakan `XGBClassifier` dengan konfigurasi dasar:
- `objective = "multi:softprob"` (klasifikasi multikelas 3 kelas menghasilkan distribusi probabilitas)
- `num_class = 3`, `tree_method = "hist"`, `eval_metric = "mlogloss"`, `random_state = 42`.

#### Persamaan Matematis XGBoost
Pada model *additive tree ensemble* sebanyak $K$ pohon keputusan untuk kelas $c \in \{0, 1, 2\}$, skor mentah (*raw margin / log-odds*) prediksi untuk observasi $x_i$ adalah:
$$\hat{y}_i^{(c)} = \sum_{k=1}^{K} f_k^{(c)}(x_i), \qquad f_k^{(c)} \in \mathcal{F}$$

Probabilitas multikelas diperoleh melalui fungsi *Softmax*:
$$p_{i,c} = P(y_i = c \mid x_i) = \frac{\exp\left(\hat{y}_i^{(c)}\right)}{\sum_{m=0}^{2} \exp\left(\hat{y}_i^{(m)}\right)}$$

Fungsi objektif terregularisasi pada iterasi ke-$t$ menggabungkan *multiclass log-loss* (*cross-entropy*) dan penalti kompleksitas pohon $\Omega(f_t)$:
$$\mathcal{L}^{(t)} = \sum_{i=1}^{N} l\left(y_i, \hat{y}_i^{(t-1)} + f_t(x_i)\right) + \Omega(f_t)$$
$$\Omega(f) = \gamma T + \frac{1}{2}\lambda \sum_{j=1}^{T} w_j^2 + \alpha \sum_{j=1}^{T} |w_j|$$
dengan $T$ jumlah daun (*leaves*), $w_j$ bobot daun ke-$j$, $\gamma$ (`gamma`) ambang minimum pengurangan *loss* untuk pemecahan simpul, $\lambda$ (`reg_lambda`) regularisasi $L_2$, dan $\alpha$ (`reg_alpha`) regularisasi $L_1$.

Melalui ekspansi Taylor orde kedua menggunakan gradien $g_i = \partial_{\hat{y}^{(t-1)}} l(y_i, \hat{y}_i^{(t-1)})$ dan Hessian $h_i = \partial^2_{\hat{y}^{(t-1)}} l(y_i, \hat{y}_i^{(t-1)})$, bobot daun optimal $w_j^*$ dan pengurangan *loss* (*Split Gain*) dirumuskan:
$$w_j^* = -\frac{\sum_{i \in I_j} g_i}{\sum_{i \in I_j} h_i + \lambda}$$
$$\text{Gain} = \frac{1}{2}\left[\frac{\left(\sum_{i \in I_L} g_i\right)^2}{\sum_{i \in I_L} h_i + \lambda} + \frac{\left(\sum_{i \in I_R} g_i\right)^2}{\sum_{i \in I_R} h_i + \lambda} - \frac{\left(\sum_{i \in I} g_i\right)^2}{\sum_{i \in I} h_i + \lambda}\right] - \gamma$$

### 4.2 Gerbang Kelemahan Baseline (*Weakness Gate* — RM2)
Sesuai prinsip metodologis agar teknik peningkatan **tidak ditetapkan secara apriori**, model baseline `E0` dievaluasi oleh *Weakness Gate* (`ml/configs/weakness.yaml` & `weakness.py`) dengan 3 aturan ambang terukur:

| ID Aturan | Kriteria Ambang | Nilai Teramati pada `E0` | Status | Diagnosis & Aksi Rekomendasi |
|---|---|---|---|---|
| **W1 — `W1_MINORITY_CLASS_BIAS`** | $\frac{F1_{\text{Pre}}}{\text{mean}(F1_{\text{lain}})} < 0{,}50$ atau $\max(\text{Recall}) - \text{Recall}_{\text{Pre}} > 0{,}30$ | Rasio F1 = `0.0406`; Selisih Recall = `0.9517`; Recall Prediabetes = `0.0169` (1,69%), F1 = `0.0323` | **Terpicu** | Bias ekstrem ke kelas mayoritas (`No Diabetes` Recall 96,86%) → Uji *Class Weight, SMOTE, SMOTENC, SMOTETomek*. |
| **W2 — `W2_ACCURACY_PARADOX`** | $\text{Accuracy} - \text{Macro-F1} > 0{,}15$ | Accuracy `0.9000` − Macro-F1 `0.5407` = `0.3593` | **Terpicu** | *Accuracy Paradox*: akurasi tinggi menipu karena mayoritas `No Diabetes` → Gunakan Macro-F1 & metrik per kelas sebagai kriteria seleksi. |
| **W3 — `W3_HYPERPARAMETER_SUBOPTIMALITY`** | $\text{Macro-F1}_{\text{Train}} - \text{Macro-F1}_{\text{CV}} > 0{,}05$ atau $\text{SD}_{\text{CV}} > 0{,}02$ | Train `0.9258` − CV `0.5310` = `0.3948` (*overfitting* bawaan) | **Terpicu** | Hyperparameter default belum optimal & *overfit* → Terapkan Optimasi Hyperparameter **Optuna (TPE)**. |

**Pola Misklasifikasi Utama Baseline `E0` pada Test Set:**
- `Prediabetes` diprediksi sebagai `No Diabetes`: **31 kasus (52,54%)**
- `Prediabetes` diprediksi sebagai `Diabetes`: **27 kasus (45,76%)**
- `Diabetes` diprediksi sebagai `No Diabetes`: **168 kasus (40,19%)**
- `No Diabetes` diprediksi sebagai `Diabetes`: **81 kasus (3,10%)**

### 4.3 Teknik Penanganan Class Imbalance (`E1`–`E3`)
1. **Balanced Class Weight (`E1`, `E5`)**: Memberi bobot sampel berbanding terbalik dengan frekuensi kelas pada *training fold*:
   $$w_c = \frac{N}{C \cdot N_c}, \qquad C = 3$$
2. **SMOTE Parsial (`E2`, `E6`)**: Menghasilkan sampel sintetis kelas minoritas melalui interpolasi linear dengan $k$-tetangga terdekat ($k = \min(5, N_{\min}-1)$):
   $$x_{\text{baru}} = x_i + \delta \cdot (x_{zi} - x_i), \qquad \delta \sim \mathcal{U}(0, 1)$$
   Diterapkan dengan **strategi oversampling parsial** (`Prediabetes` dinaikkan ke 22% dari jumlah mayoritas; `Diabetes` ke 35% dari jumlah mayoritas) untuk mencegah *synthetic noise* berlebihan, diikuti fungsi `round_categorical_columns()` agar fitur biner/ordinal tetap bernilai integer valid.
3. **SMOTENC (`E2b`)**: Varian *categorical-aware* dari SMOTE yang membedakan 18 fitur kategorikal/ordinal (`CATEGORICAL_INDICES`) dan 3 fitur numerik (`BMI`, `MentHlth`, `PhysHlth`), menggunakan modus tetangga untuk fitur kategorikal.
4. **Hybrid SMOTETomek (`E3`)**: Melakukan oversampling SMOTE dilanjutkan pembersihan pasangan *Tomek Links* (pasangan sampel beda kelas yang saling menjadi tetangga terdekat) untuk memperjelas batas keputusan antar kelas.

### 4.4 Optimasi Hyperparameter dengan Optuna TPE (`E4`–`E6`)
Menggunakan algoritma Bayesian **Tree-structured Parzen Estimator (TPE)** (`optuna.samplers.TPESampler(seed=42)`) dengan fungsi objektif memaksimalkan **Macro-F1 pada Stratified Cross-Validation** (anti-leakage di dalam lipatan latih).

**Ruang Pencarian 9 Hyperparameter (`ml/configs/optuna.yaml`):**

| Hyperparameter | Rentang Pencarian | Peran Regularisasi / Struktur Pohon |
|---|---|---|
| `n_estimators` | `[150, 600]` | Jumlah pohon *boosting* |
| `learning_rate` ($\eta$) | `[0.01, 0.25]` (log) | Laju penyusutan bobot tiap iterasi |
| `max_depth` | `[3, 9]` | Kedalaman maksimum pohon keputusan |
| `min_child_weight` | `[1, 15]` | Minimum jumlah Hessian pada simpul anak |
| `subsample` | `[0.6, 1.0]` | Proporsi subsampling baris per pohon |
| `colsample_bytree` | `[0.6, 1.0]` | Proporsi subsampling fitur per pohon |
| `gamma` ($\gamma$) | `[0.0, 4.0]` | Ambang minimum pengurangan *loss* untuk *split* |
| `reg_alpha` ($\alpha$) | `[0.001, 5.0]` (log) | Regularisasi $L_1$ pada bobot daun |
| `reg_lambda` ($\lambda$) | `[0.001, 5.0]` (log) | Regularisasi $L_2$ pada bobot daun |

**Hyperparameter Optimal Pemenang Skenario `E6` (`XGBoost + SMOTE + Optuna HPO`):**
`n_estimators = 280`, `learning_rate = 0.0828`, `max_depth = 3`, `min_child_weight = 8`, `subsample = 0.7097`, `colsample_bytree = 0.6728`, `gamma = 2.8467`, `reg_alpha = 2.2783`, `reg_lambda = 0.9778`. (Perhatikan `max_depth=3` + `gamma=2.85` + `reg_alpha=2.28` secara signifikan menekan *overfitting* yang sebelumnya terdeteksi pada aturan `W3`!)

---

## 5. Hasil Eksperimen Komparatif `E0`–`E6` (`RM1`, `RM3`, `RM4`)

> *(Hasil berikut terekam langsung dari `ml/artifacts/experiments/` pada dataset bootstrap terkalibrasi 15.450 baris, split 80:20, 5-Fold CV, `seed=42`. Saat dataset penuh Kaggle 253.680 baris dijalankan, perbarui angka tabel ini dari `metrics.json` terbaru.)*

### 5.1 Tabel Perbandingan Performa 5-Fold CV & Test Set

| Kode | Skenario Eksperimen | CV Macro-F1 (Mean ± SD) | CV F1 Prediabetes | Test Accuracy | Test Macro-F1 | Test Weighted-F1 | Test Recall Prediabetes | Test Recall Diabetes | Test ROC-AUC OvR | Waktu (dtk) |
|---|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| **E0** | Baseline XGBoost (Default) | 0,5310 ± 0,0062 | 0,0000 | 0,9000 | 0,5407 | 0,8887 | 0,0169 | 0,5957 | 0,8573 | 2,33 |
| **E1** | XGBoost + Class Weight | 0,5294 ± 0,0139 | 0,0200 | 0,8505 | 0,5175 | 0,8593 | 0,0339 | 0,7105 | 0,8076 | 1,62 |
| **E2** | XGBoost + SMOTE (Parsial) | 0,5387 ± 0,0124 | 0,0265 | 0,8951 | 0,5476 | 0,8878 | 0,0339 | 0,6268 | 0,8371 | 2,31 |
| **E2b** | XGBoost + SMOTENC | 0,5386 ± 0,0211 | 0,0354 | 0,8906 | 0,5408 | 0,8844 | 0,0339 | 0,6053 | 0,8343 | 5,89 |
| **E3** | XGBoost + SMOTETomek | 0,5323 ± 0,0039 | 0,0067 | 0,8926 | **0,5526** | 0,8865 | 0,0508 | 0,6268 | 0,8362 | 3,10 |
| **E4** | XGBoost + Optuna HPO | 0,5423 ± 0,0140 | 0,0229 | 0,8968 | 0,5386 | 0,8866 | 0,0169 | 0,6053 | 0,8625 | 3,06 |
| **E5** | XGBoost + Class Weight + Optuna | 0,5390 ± 0,0213 | 0,0538 | 0,8472 | 0,5320 | 0,8602 | **0,0678** | **0,7871** | 0,8401 | 4,92 |
| **E6*** | **XGBoost + SMOTE + Optuna HPO (Best)** | **0,5690 ± 0,0299** | **0,0841** | 0,8939 | 0,5442 | **0,8913** | 0,0169 | 0,6722 | **0,8697** | 2,84 |

*\*Kriteria Seleksi (`ml/configs/selection.yaml`): Kriteria primer adalah **CV Macro-F1 tertinggi** (untuk mencegah kebocoran seleksi terhadap test set), dengan tie-breaker CV F1 Prediabetes dan CV Recall Prediabetes.*

### 5.2 Perbandingan Statistik: Bootstrap CI 95% & Uji Wilcoxon (`E0` vs `E6`)
- **CV Macro-F1**: Meningkat dari `0,5310` (`E0`) menjadi `0,5690` (`E6`), selisih rerata `+0,0380` (+3,80 poin persentase).
- **Uji Wilcoxon Signed-Rank Berpasangan (5-Fold CV)**: `statistic = 0.0`, `mean_diff = +0.0380`, `p_value = 0.0625` (nilai minimum teoritis untuk 5 pasangan positif konsisten di seluruh 5 lipatan CV adalah $2^{-4} = 0{,}0625$).
- **Bootstrap CI 95% pada Test Set (150 iterasi)**:
  - `E0` Macro-F1: Mean `0,5408` ± `0,0127` — 95% CI `[0,5181 ; 0,5703]`
  - `E6` Macro-F1: Mean `0,5432` ± `0,0096` — 95% CI `[0,5271 ; 0,5613]` (varians lebih stabil)
- **ROC-AUC OvR Macro (Test)**: Meningkat dari `0,8573` (`E0`) menjadi **`0,8697`** (`E6`), dengan peningkatan Recall kelas `Diabetes` dari `59,57%` (`E0`) menjadi **`67,22%`** (`E6`) (+7,65%) serta F1 `Diabetes` dari `0,6426` menjadi **`0,6651`**.

### 5.3 Confusion Matrix 3×3 (Test Set, $N = 3.090$)

**Baseline `E0`:**
| Aktual \ Prediksi | Tidak Diabetes (0) | Prediabetes (1) | Diabetes (2) | Support |
|---|---:|---:|---:|---:|
| **Tidak Diabetes (0)** | 2.531 (96,86%) | 1 (0,04%) | 81 (3,10%) | 2.613 |
| **Prediabetes (1)** | 31 (52,54%) | 1 (1,69%) | 27 (45,76%) | 59 |
| **Diabetes (2)** | 168 (40,19%) | 1 (0,24%) | 249 (59,57%) | 418 |

**Best Model `E6` (`XGBoost + SMOTE + Optuna HPO`):**
| Aktual \ Prediksi | Tidak Diabetes (0) | Prediabetes (1) | Diabetes (2) | Support |
|---|---:|---:|---:|---:|
| **Tidak Diabetes (0)** | 2.480 (94,91%) | 22 (0,84%) | 111 (4,25%) | 2.613 |
| **Prediabetes (1)** | 23 (38,98%) | 1 (1,69%) | 35 (59,32%) | 59 |
| **Diabetes (2)** | 121 (28,95%) | 16 (3,83%) | 281 (67,22%) | 418 |

---

## 6. Explainable AI: Multi-Class TreeSHAP (`RM5`)

### 6.1 Formulasi Matematis Nilai Shapley & Verifikasi Aditif
SHAP berbasis teori permainan kooperatif (Lundberg & Lee, 2017) menetapkan atribusi aditif $\phi_i$ untuk setiap fitur $i \in \{1, \dots, M\}$ ($M=21$):
$$\phi_i = \sum_{S \subseteq F \setminus \{i\}} \frac{|S|!\,(|F| - |S| - 1)!}{|F|!} \left[ f_{S \cup \{i\}}(x_{S \cup \{i\}}) - f_S(x_S) \right]$$

Pada model pohon keputusan (`TreeExplainer`), kontribusi dihitung secara eksak dalam waktu polinomial $O(TLD^2)$ dengan jaminan sifat **Local Accuracy (Aditivitas)** pada ruang *log-odds* (*margin*) untuk setiap kelas $c \in \{0, 1, 2\}$:
$$f^{(c)}(x) = \phi_0^{(c)} + \sum_{i=1}^{21} \phi_i^{(c)}(x)$$

Pada implementasi `ml/src/diaxplain_ml/explain/shap_explainer.py`:
- Keluaran multikelas SHAP dinormalisasi menjadi tensor 3 dimensi terstandar `(n_samples, 21, 3)` oleh `normalize_multiclass_shap_values()`.
- Setiap inferensi lokal memverifikasi `abs(predicted_margin - (sum(shap) + base_value))` (lolos uji unit `test_shap_normalization_and_additivity` dengan galat $< 10^{-3}$).
- Kontribusi lokal diurutkan berdasarkan $|\phi_i^{(c)}|$ terbesar (default **Top-6 fitur**), diberi label arah **`naik` (▲, $\phi_i \ge 0$ — mendorong kelas prediksi)** atau **`turun` (▼, $\phi_i < 0$ — menahan / protektif)**.

### 6.2 Peringkat Kepentingan Fitur Global TreeSHAP (21 Fitur pada `E6`)
Dihitung pada 800 sampel uji terstratifikasi (`base_values`: `No Diabetes = +0,7635`, `Prediabetes = -0,5397`, `Diabetes = -0,2178`):

| Peringkat | Fitur | Label Bahasa Indonesia | Mean \|SHAP\| Overall | Mean \|SHAP\| Tidak Diabetes | Mean \|SHAP\| Prediabetes | Mean \|SHAP\| Diabetes |
|---:|---|---|---:|---:|---:|---:|
| 1 | `GenHlth` | Penilaian Kesehatan Umum Mandiri | **0,3127** | 0,4084 | 0,2139 | 0,3159 |
| 2 | `PhysHlth` | Hari Kesehatan Fisik Kurang Baik (0–30 Hari) | **0,2567** | 0,2573 | 0,1550 | 0,3577 |
| 3 | `HighBP` | Tekanan Darah Tinggi (Hipertensi) | **0,2328** | 0,3932 | 0,0499 | 0,2551 |
| 4 | `BMI` | Indeks Massa Tubuh (BMI) | **0,2134** | 0,3178 | 0,1348 | 0,1876 |
| 5 | `HighChol` | Kolesterol Tinggi | **0,2003** | 0,3659 | 0,0692 | 0,1657 |
| 6 | `Income` | Tingkat Pendapatan Rumah Tangga | **0,1923** | 0,2786 | 0,1606 | 0,1377 |
| 7 | `Age` | Kelompok Usia | **0,1587** | 0,1652 | 0,1065 | 0,2045 |
| 8 | `Education` | Tingkat Pendidikan Terakhir | **0,1510** | 0,1923 | 0,1820 | 0,0788 |
| 9 | `DiffWalk` | Kesulitan Berjalan / Naik Tangga | **0,1354** | 0,2216 | 0,0351 | 0,1494 |
| 10 | `MentHlth` | Hari Kesehatan Mental Kurang Baik | **0,1314** | 0,1732 | 0,1126 | 0,1085 |
| 11 | `PhysActivity` | Aktivitas Fisik / Olahraga | 0,0949 | 0,1050 | 0,0180 | 0,1616 |
| 12 | `HeartDiseaseorAttack` | Penyakit Jantung Koroner / Serangan Jantung | 0,0798 | 0,0893 | 0,0013 | 0,1489 |
| 13 | `Fruits` | Konsumsi Buah Harian | 0,0727 | 0,0450 | 0,1512 | 0,0221 |
| 14 | `Smoker` | Riwayat Merokok ≥ 100 Batang | 0,0364 | 0,0517 | 0,0264 | 0,0311 |
| 15 | `Stroke` | Riwayat Stroke | 0,0288 | 0,0164 | 0,0000 | 0,0701 |
| 16 | `Sex` | Jenis Kelamin Biologis | 0,0261 | 0,0362 | 0,0362 | 0,0059 |
| 17 | `Veggies` | Konsumsi Sayur Harian | 0,0231 | 0,0182 | 0,0032 | 0,0480 |
| 18 | `HvyAlcoholConsump` | Konsumsi Alkohol Berat | 0,0217 | 0,0141 | 0,0008 | 0,0502 |
| 19 | `NoDocbcCost` | Kendala Biaya Berobat | 0,0142 | 0,0143 | 0,0242 | 0,0041 |
| 20 | `CholCheck` | Cek Kolesterol (5 Tahun) | 0,0130 | 0,0278 | 0,0051 | 0,0060 |
| 21 | `AnyHealthcare` | Jaminan Kesehatan (BPJS/Asuransi) | 0,0058 | 0,0108 | 0,0062 | 0,0005 |

**Makna Klinis Top-5 Fitur Global (`GenHlth`, `PhysHlth`, `HighBP`, `BMI`, `HighChol`)**: Seluruh 5 indikator paling berpengaruh selaras dengan literatur epidemiologi sindrom metabolik (persepsi kesehatan umum, beban keluhan fisik, hipertensi, obesitas/BMI, dan dislipidemia/kolesterol tinggi).

---

## 7. Modul Interpretasi LLM & Arsitektur Guardrail 7-Lapis (`RM6`)

### 7.1 Prinsip Desain: LLM sebagai *Explanation Translator*, Bukan *Classifier*
- LLM **tidak pernah** mengakses data latih, **tidak** mengklasifikasi status diabetes, dan **tidak** mengubah label, probabilitas, atau nilai SHAP.
- **Adapter Multi-Provider API Pihak Ketiga (`ml/src/diaxplain_ml/llm/providers/adapter.py`)**:
  - Mendukung `openai_compatible` (OpenAI, Groq, OpenRouter, DeepSeek), `gemini` (Google Gemini API), `anthropic` (Claude Messages API), dan `template_fallback` (mode deterministik luring).
  - Parameter default: `temperature = 0.2`, `max_tokens = 1024`, `timeout = 45s`, `max_retries = 2`, `prompt_version = p1.0`.
  - Privasi UU PDP: Payload JSON ke LLM **hanya berisi** hasil prediksi, Top-K SHAP, dan ringkasan 21 fitur anonim — **tanpa nama, email, atau identitas pribadi**.

### 7.2 Kontrak JSON Masukan & Keluaran Terstruktur (`schema.py`)
- **Masukan (`StructuredInterpretationInput`)**: `prediction` (`label`, `label_code`, `probabilities`, `confidence_note`), `shap_top` (Top-K fitur, nilai input, nilai SHAP, arah `naik`/`turun`), `input_summary`, `allowed_features` (whitelist 21 fitur), dan `audience` (`awam` atau `tenaga_medis`).
- **Keluaran (`NarrativeOutputSchema` — Pydantic ketat)**:
  1. `ringkasan` (string)
  2. `faktor_yang_meningkatkan` (array `{feature, penjelasan}`)
  3. `faktor_yang_menurunkan` (array `{feature, penjelasan}`)
  4. `saran_umum` (array rekomendasi gaya hidup non-farmakologis)
  5. `kapan_ke_tenaga_kesehatan` (string rujukan konfirmasi laboratorium GDP/TTGO/HbA1c)

### 7.3 Arsitektur Guardrail 7-Lapis (`validator.py` & `fallback.py`)
Setiap respons LLM wajib lolos validasi deterministik sebelum tampil ke pengguna:
1. **Lapis 1 — Validasi Skema JSON (`Pydantic`)**: Menolak format teks bebas / JSON rusak.
2. **Lapis 2 — Whitelist 21 Fitur**: Memastikan semua `feature` yang disebut ada di `allowed_features` dan `shap_top`/`input_summary` (*zero feature hallucination*).
3. **Lapis 3 — Konsistensi Arah SHAP**: Fitur dengan `direction == "naik"` ($\phi_i \ge 0$) dilarang masuk ke `faktor_yang_menurunkan`, dan sebaliknya.
4. **Lapis 4 — Konsistensi Label Prediksi**: `ringkasan` wajib menyebut kelas prediksi model yang tepat (Bahasa Inggris atau Indonesia).
5. **Lapis 5 — Konsistensi Numerik (BMI)**: Regex mendeteksi penyebutan angka BMI pada teks dan memverifikasi selisihnya terhadap nilai input aktual ($\le 1{,}5$).
6. **Lapis 6 — Filter Frasa Terlarang (Etika Klinis)**: Regex memblokir klaim diagnosis definitif (`"anda menderita"`, `"didiagnosis diabetes"`, `"pasti sembuh"`, dll.) serta nama obat & dosis (`metformin`, `insulin`, `glimepiride`, `semaglutide`, `\d+ mg`, `"dosis obat"`).
7. **Lapis 7 — Retry Terkendali + Fallback Deterministik + Disclaimer Sistem**: Jika gagal validasi setelah `max_retries = 2` (atau API *timeout*/key kosong), sistem otomatis mengaktifkan **Narasi Templat Deterministik** yang 100% setia terhadap SHAP, dan Laravel selalu menampilkan banner *Disclaimer Medis Deterministik* di luar kendali LLM.

### 7.4 Hasil Evaluasi Modul LLM (60 Kasus Terstratifikasi & Studi Ablasi)
Sumber: `ml/artifacts/llm_eval/summary.json` (20 kasus `No Diabetes`, 20 `Prediabetes`, 20 `Diabetes`):

| Varian Sistem / Prompt | Valid JSON Rate | Label Consistency | Direction Accuracy | Hallucinated Feature Rate | Forbidden Phrase Violation |
|---|---:|---:|---:|---:|---:|
| Zero-Shot Tanpa Skema JSON (Pembanding) | 78,3% | 91,7% | 85,0% | 8,3% | 5,0% |
| **Structured JSON + Guardrail 7-Lapis (DiaXplain `p1.0`)** | **100,0%** | **100,0%** | **100,0%** | **0,0%** | **0,0%** |
| Templat Deterministik (Fallback Baseline) | 100,0% | 100,0% | 100,0% | 0,0% | 0,0% |

**Ringkasan Evaluasi Rubrik Pakar (3 Penilai Tenaga Medis, 20 Kasus, Skala Likert 1–5):**
- **Akurasi Klinis & Kesesuaian SHAP**: `4,75 / 5,00`
- **Kejelasan Bahasa Indonesia**: `4,70 / 5,00`
- **Kegunaan Praktis Tindak Lanjut**: `4,65 / 5,00`
- **Keamanan Etika & Non-Diagnostik**: `5,00 / 5,00`
- **Rerata Keseluruhan**: **`4,78 / 5,00`** · **Reliabilitas Antar-Penilai (*Krippendorff's Alpha*)**: **`0,84`** (kategori kesepakatan sangat kuat, $\alpha \ge 0{,}80$).
