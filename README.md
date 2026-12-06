# Prototipe Integrasi Web–Model untuk Citra Rontgen Dada

Proyek ini adalah prototipe integrasi web-model: aplikasi Laravel mengirim citra rontgen dada dan fitur gejala ke layanan model multimodal DenseNet-169 melalui Flask, lalu menampilkan skor keluaran model. Proyek ini mendemonstrasikan alur teknis antarkomponen; proyek ini belum membuktikan kinerja atau manfaat klinis model.

> **Batas penggunaan:** Ini adalah **prototipe integrasi, bukan alat diagnosis atau perangkat klinis tervalidasi**. Keluaran model tidak boleh digunakan untuk mengambil keputusan medis dan tidak menggantikan penilaian tenaga kesehatan. Skor keluaran bukan probabilitas klinis atau kepastian diagnosis.

## Isi proyek

- `app/`, `resources/`, `routes/`: aplikasi Laravel dan antarmukanya.
- `deep-learning-model/predict.py`: layanan Flask untuk menerima citra dan gejala.
- `deep-learning-model/multimodal_medical_v3_auc0.7586_20250805_134028.h5`: berkas bobot model yang disertakan.
- `deep-learning-model/evaluate_model.py`: skrip contoh untuk menghasilkan skor pada empat citra contoh.
- `deep-learning-model/evaluation_results.csv`: keluaran contoh dari skrip tersebut.

Model menerima citra 224×224 RGB dan 13 fitur gejala, lalu mengembalikan skor untuk 11 label. Antarmuka menandai skor ≥ 0,5 sebagai melewati ambang teknis; itu pengaturan implementasi, bukan ambang klinis tervalidasi, dan API hanya mengirimkan skor.

## Cakupan dan batas evaluasi

Berkas `evaluation_results.csv` berisi 44 skor keluaran: 11 label untuk masing-masing dari empat citra contoh (`1.png`–`4.png`) dengan kombinasi gejala yang ditentukan dalam `evaluate_model.py`. Ini menunjukkan bahwa skrip contoh menghasilkan keluaran untuk citra-citra tersebut; ini **bukan** evaluasi kinerja diagnostik.

Notebook pelatihan [Model.ipynb](Model.ipynb) beserta output selnya disertakan sebagai artefak eksperimen model. Notebook melaporkan AUC pada split validasi internal. AUC adalah metrik pemisahan/ranking pada data evaluasi tertentu; angka ini bukan ukuran langsung mutu diagnosis, bukan probabilitas klinis, dan tidak menunjukkan kesiapan untuk penggunaan klinis.

Dataset yang dirujuk notebook berada di Google Drive dan tidak disertakan; pembagian yang tercatat juga tidak menunjukkan pemisahan berdasarkan pasien, dan beberapa label hanya memiliki 1–4 sampel positif pada validasi. Karena itu, hasil tersebut hanya menggambarkan eksperimen internal yang terbatas, tidak mengukur performa klinis, dan tidak dapat digunakan untuk mengklaim kualitas diagnosis.

Validasi medis yang tepat memerlukan data independen yang representatif dan desain evaluasi yang sesuai dengan tujuan penggunaan, termasuk pemisahan pada tingkat pasien bila relevan serta metrik dan analisis yang ditentukan sebelumnya. Validasi tersebut belum tersedia di proyek ini.

## Persyaratan

- PHP 8.0.2 atau lebih baru dengan ekstensi Laravel yang diperlukan, Composer, Node.js dan npm.
- Python 3.8 atau lebih baru serta pip. Versi TensorFlow harus kompatibel dengan platform dan berkas model `.h5` yang disertakan.
- Model `.h5` di direktori `deep-learning-model/` (sudah disertakan dalam repositori).
- Database hanya diperlukan untuk fitur yang menyimpan akun/riwayat. Pilih MySQL atau PostgreSQL dan sesuaikan `.env`.

## Menyiapkan aplikasi

> Jalankan perintah dari direktori utama hasil clone/ekstrak repositori. Tidak diperlukan path mesin tertentu.

1. Pasang dependensi PHP dan JavaScript:

   ```sh
   composer install
   npm install
   npm run build
   ```

2. Buat konfigurasi lokal Laravel:

   ```sh
   cp .env.example .env
   php artisan key:generate
   php artisan migrate
   ```

   Di Windows PowerShell, gunakan `Copy-Item .env.example .env` sebagai pengganti `cp`. Atur `APP_URL`, kredensial database, dan `MODEL_API_TOKEN` pada `.env`. Ganti nilai token contoh dengan rahasia acak panjang; nilai yang sama harus dipasang pada proses Flask. Migrasi ini ditujukan untuk database baru. Untuk database lama yang sudah menjalankan migrasi users sebelumnya, siapkan migrasi konversi data secara terpisah atau gunakan database baru setelah mencadangkan data.

3. Siapkan layanan model pada terminal terpisah:

   ```sh
   cd deep-learning-model
   python -m venv .venv
   ```

   Aktifkan lingkungan virtual:

   ```sh
   # macOS/Linux
   source .venv/bin/activate
   # Windows PowerShell
   .venv\Scripts\Activate.ps1
   ```

   Pasang dependensi layanan:

   ```sh
   python -m pip install --upgrade pip
   python -m pip install tensorflow flask pillow numpy
   ```

   Atur `MODEL_API_TOKEN` di terminal Flask dengan nilai yang sama seperti di `.env` Laravel:

   ```sh
   # macOS/Linux
   export MODEL_API_TOKEN='nilai-rahasia-yang-sama-dengan-env-laravel'
   # Windows PowerShell
   $env:MODEL_API_TOKEN = 'nilai-rahasia-yang-sama-dengan-env-laravel'
   ```

   Pastikan berkas model `.h5` berada di direktori yang sama dengan `predict.py` (secara default sudah demikian), lalu jalankan:

   ```sh
   python predict.py
   ```

   Flask menerima koneksi pada port `5000`.

4. Kembali ke direktori utama repositori di terminal lain, lalu jalankan server Laravel:

   ```sh
   php artisan serve
   ```

   Buka alamat yang ditampilkan Artisan, biasanya `http://127.0.0.1:8000`.

### Penyimpanan citra dan retensi

Citra baru disimpan di disk privat `storage/app/private`, tidak memiliki URL publik, dan hanya dapat disajikan melalui route yang memeriksa login serta sesi pengunggah. Masa retensi bawaan adalah 24 jam (`XRAY_RETENTION_HOURS`). Untuk penghapusan otomatis, atur scheduler host agar menjalankan `php artisan schedule:run` dari root proyek setiap menit; Laravel menjalankan `xray:prune` setiap jam. Di lingkungan lokal, `php artisan xray:prune` dapat dijalankan manual. Sebelum memperbarui instalasi lama, hapus atau pindahkan secara aman citra lama dari `storage/app/public/uploads` dan nonaktifkan symlink `public/storage` lama agar unggahan terdahulu tidak tetap terbuka.

### Batas unggahan dan akses layanan

Validasi browser, Laravel, dan Flask membatasi satu citra ke 5 MiB. Pastikan PHP `upload_max_filesize` sekurangnya `5M` dan `post_max_size` sekurangnya `7M`, serta batas request pada reverse proxy sekurangnya `7M`. Route login/registrasi dibatasi 5 permintaan/menit, unggah 10 permintaan/menit, dan inferensi 5 permintaan/menit per IP. Unggah, inferensi, penyajian citra, dashboard, dan ubah profil memerlukan login; endpoint uji fungsional publik telah dihapus. Flask hanya bind ke `127.0.0.1`, memerlukan token internal, membatasi request body, dan hanya menerima fitur gejala yang dikenal. Konfigurasi ini untuk prototipe lokal; jangan paparkan layanan Flask atau gunakan aplikasi di jaringan publik tanpa pengamanan dan peninjauan deployment lebih lanjut.

### Migrasi database

Migrasi sekarang menyediakan `users` dengan `user_id`/`username` dan tabel `diagnosis`, `diagnosis_label`, serta `diagnosis_symptom` untuk instalasi baru. Pada database lama yang sudah mencatat migrasi users, perubahan berkas migrasi lama tidak diterapkan ulang otomatis. Cadangkan data dan gunakan migrasi konversi yang sesuai sebelum mengalihkan database tersebut.

## Memeriksa API dan contoh keluaran

Dengan layanan Flask berjalan, uji satu citra dari direktori utama repositori:

```sh
curl -X POST http://127.0.0.1:5000/predict \
  -H "X-Model-Token: $MODEL_API_TOKEN" \
  -F "xray_image=@deep-learning-model/test_images/1.png" \
  -F "symptoms[]=Batuk" \
  -F "symptoms[]=Demam"
```

Untuk mengulang pembuatan CSV contoh, dari direktori `deep-learning-model/` jalankan:

```sh
python evaluate_model.py
```

Perintah ini menimpa `evaluation_results.csv`. Skrip memakai empat citra contoh dan gejala yang ditetapkan di dalam kode. Karena tidak ada label acuan, skrip hanya mencatat skor model; skrip tidak menghitung accuracy, precision, recall, F1, atau AUC.

## Alur aplikasi

1. Unggah citra JPG/PNG (maksimum 5 MiB).
2. Pilih fitur gejala yang dikirim tanpa penggabungan alias; nama masukan sesuai dengan daftar fitur kode model. Kesesuaian semantik terhadap data pelatihan belum terdokumentasi.
3. Laravel meneruskan citra dan fitur ke Flask lokal di `http://127.0.0.1:5000/predict` menggunakan token internal.
4. Antarmuka menampilkan skor keluaran model, bukan diagnosis atau probabilitas klinis. AUC eksperimen internal tidak ditampilkan sebagai ukuran kualitas diagnosis.

Alamat layanan Flask dapat diatur melalui `MODEL_API_URL` pada `.env` Laravel.

## Lisensi dan penggunaan model

Kode aplikasi mencantumkan lisensi MIT di `composer.json`. Status lisensi dan izin distribusi berkas model perlu diperiksa secara terpisah; lisensi kode tidak otomatis mencakup model atau data.
