# E-Presensi SMABA

Dokumen root untuk orientasi proyek presensi SMA Negeri 1 Babat (SMABA). Dokumen ini dirangkum dari source code pada **9 November 2026**:

- Web/API: `C:\laragon\www\acara-smaba`, commit `989722d`.
- Android: `C:\Project\presensi_smaba_mobile`, commit `cfb8155` (`versionCode 8`, versi `1.2.5`).

Kode adalah sumber kebenaran bila dokumen ini berbeda dengan implementasi. Dokumentasi rinci tetap berada di `docs/` (terutama kontrak API dan kebijakan keamanan); file root ini adalah ringkasan tunggal untuk memahami proyek secara menyeluruh.

## 1. Tujuan dan pengguna

Sistem ini mengelola presensi guru dan tenaga kependidikan melalui panel web, aplikasi Android, serta alur self check-in berbasis QR untuk kegiatan. Bukti dan validasi dapat mencakup QR, wajah, GPS/geofence, perangkat, waktu server, dan tanda tangan.

| Pengguna | Kanal | Kemampuan utama |
|---|---|---|
| Admin/panitia | Web | Mengelola peserta, jadwal, presensi, izin, laporan, perangkat, QR master, dan rilis APK. |
| Peserta (guru/pegawai) | Android + web peserta | Login, mendaftarkan wajah, presensi datang/pulang, melihat riwayat, dan mengajukan izin. |
| Publik | Web tanpa login | Membuka halaman informasi, mengunduh APK, self check-in dari Master QR, dan memverifikasi tanda tangan laporan. |

Role aplikasi adalah `admin` dan `participant`. Registrasi publik ditutup. Saat peserta dibuat atau diimpor, sistem membuat akun peserta dengan username NIS/NIP; password awal juga NIS/NIP dan wajib diganti ketika peserta masuk ke web. Untuk GTT/PTT tanpa NIP, sistem dapat membuat ID 18 digit berbasis data kelahiran dan gender setelah data yang diperlukan dilengkapi.

## 2. Arsitektur

```mermaid
flowchart LR
    A[Admin web] --> W[Laravel + Inertia/React]
    P[Peserta web] --> W
    G[Publik / Master QR] --> W
    M[Aplikasi Android] --> API[REST API /api/v1]
    W --> D[Service domain Laravel]
    API --> D
    D --> DB[(MySQL / SQLite test)]
    D --> F[Firebase Cloud Messaging]
    F --> M
    M --> API
```

- Laravel adalah monolith utama: web dan API menggunakan model, database, aturan validasi, dan konfigurasi yang sama.
- Frontend web adalah React melalui Inertia; Vite membangun aset ke `public/build/`, dan hasil build sengaja ikut Git agar shared hosting tidak memerlukan Node.js.
- Android adalah repository terpisah dan klien API Laravel, bukan subfolder repository web.
- Waktu server (zona aplikasi `Asia/Jakarta`) menjadi sumber kebenaran untuk jendela presensi. Klien Android mengirim waktu perangkat dan ditolak bila selisihnya lebih dari dua menit.

## 3. Fitur dan alur inti

### Workcode dan jadwal

`Workcode` adalah sesi presensi dengan dua kategori:

| Nilai database | Istilah UI | Perilaku |
|---|---|---|
| `harian` | Work From Office (WFO) | Jadwal berulang pada hari aktif, dengan jendela datang dan pulang per hari. |
| `workcode` | Acara | Kegiatan satu kali dengan tanggal dan jam aktif; hanya memiliki presensi datang. |

- WFO mengharuskan empat jam lengkap pada setiap hari aktif: mulai/selesai datang dan mulai/selesai pulang. Jadwal per hari (`jadwal_per_hari`) dapat menimpa jadwal umum.
- Toleransi keterlambatan hanya berlaku untuk datang WFO, dibatasi maksimal 60 menit. Setelah batas ini, peserta langsung masuk fase pulang; sistem mencatat `lupa_absen` untuk datang bila diperlukan.
- Scheduler mencatat `lupa_absen` setelah batas datang dan `alpha` setelah batas pulang, lalu mencabut status otomatis bila jadwal kemudian berubah sehingga status itu tidak lagi valid.
- Acara dengan jendela lengkap aktif berdasarkan waktu server walaupun scheduler terlambat. Acara terjadwal dapat diarsipkan; arsip tidak dapat aktif lagi.
- Admin dapat membatasi acara ke peserta tertentu. Peserta yang dipilih sebagai stakeholder dapat dicatat `hadir` otomatis pada jam mulai; presensi nyata, izin, atau entri manual tidak ditimpa.
- Setelah acara selesai/tidak aktif, admin dapat menandai peserta yang belum memiliki catatan sebagai hadir manual dari laporan.

### Jalur presensi

1. **Android (Face Recognition):** peserta login, melewati pemeriksaan integritas lokasi, mengambil GPS dan wajah, lalu server mencocokkan descriptor wajah 128-d secara 1:1 serta menerapkan waktu, geofence, perangkat, dan idempotensi.
2. **Self check-in publik (Master QR):** peserta memindai Master QR acara yang disediakan admin, memilih identitas, memberi lokasi/perangkat, dan tanda tangan. WFO tidak memakai jalur ini.
3. **Manual admin:** admin dapat memasukkan, mengubah, menghapus, atau menandai hadir dalam batas aturan laporan.

Satu peserta hanya memiliki satu baris presensi untuk kombinasi `(workcode_id, participant_id, tanggal)`. Status utama mencakup `hadir`, `izin`, `sakit`, `lupa_absen`, `libur`, dan `alpha`; metode dapat membedakan QR, mobile, self check-in, manual, atau otomatis.

### Izin, wajah, dan sinkronisasi

- Peserta dapat mengajukan izin penuh, tidak absen datang, atau tidak absen pulang, termasuk rentang tanggal dan dokumen pendukung. Persetujuan admin membentuk atau memperbarui attendance terkait; alasan penolakan wajib diisi.
- Pendaftaran wajah peserta harus disetujui admin. Android memakai ML Kit untuk deteksi wajah dan dua model TensorFlow Lite hasil konversi model face-api.js untuk landmark serta descriptor 128-d. Web dipakai untuk pendaftaran/approval, bukan presensi wajah.
- Perubahan foto Android memakai kandidat terpisah sampai disetujui; riwayat wajah tersedia untuk admin.
- Admin dapat mengirim sinyal sinkronisasi ke Android melalui FCM. Tarik-untuk-muat ulang di Android memicu `WebSync` agar tab admin memuat data ulang. Endpoint `GET /me/state` mendukung ETag/`304` untuk refresh yang hemat data.

## 4. Keamanan dan privasi

- Token API Sanctum dipakai oleh Android; setiap mutasi penting menggunakan header `Idempotency-Key` UUID. Pengiriman ulang dengan payload sama mengembalikan hasil tersimpan, sedangkan key yang sama dengan payload lain menghasilkan `409`.
- Akun peserta dikunci ke ID perangkat saat login. Pindah perangkat memerlukan reset oleh admin; middleware juga memaksa login ulang bagi token lama yang belum terikat perangkat.
- Android mengirim sinyal mock location, aplikasi fake GPS, root, dan hooking. Server menolak pelanggaran yang diwajibkan konfigurasi dan mencatatnya ke `location_integrity_violations` untuk ditinjau admin.
- Geofence menggunakan rumus Haversine; akurasi GPS di atas 120 meter ditolak. Presensi Android juga memakai pembatas kegagalan pencocokan wajah.
- Descriptor wajah, foto wajah, foto presensi, tanda tangan, dan dokumen izin berada di disk privat. Akses file memakai URL bertanda tangan sementara dan otorisasi pemilik/admin. Penyaring log meredaksi password, token, biometrik, koordinat, dan dokumen sensitif.
- Foto presensi dan tanda tangan dipangkas otomatis sesuai `ATTENDANCE_MEDIA_RETENTION_DAYS` (bawaan 30 hari); data attendance tetap tersimpan.
- API dibatasi laju akses; login, self check-in, dan unduh APK memiliki throttle khusus. Security headers diterapkan pada aplikasi web.

Kebijakan data lengkap: [`docs/security.md`](docs/security.md). Ketentuan retensi yang masih bertanda usulan di dokumen tersebut harus disahkan sekolah sebelum dijadikan kebijakan operasional.

## 5. Modul web dan API

### Stack

| Lapisan | Teknologi |
|---|---|
| Backend | PHP 8.2+, Laravel 12, Sanctum, Eloquent |
| Web | React 18, Inertia 2, Tailwind CSS 3, Vite 7, Ziggy |
| Library domain | Firebase/FCM, PhpSpreadsheet, Simple QR Code, face-api.js, html5-qrcode, Google Maps JavaScript API |
| Database | MySQL/MariaDB di produksi; SQLite in-memory pada test |
| Kualitas | PHPUnit 11, Laravel Pint, gitleaks, GitHub Actions |

### Area source penting

```text
app/
  Console/Commands/       tugas presensi, APK, FCM, admin, dan media
  Http/Controllers/       controller Inertia, autentikasi, dan API/V1
  Http/Middleware/        role, perangkat, versi aplikasi, password, header keamanan
  Models/                 domain Eloquent
  Services/               validasi presensi, state Android, FCM, QR, token self-check-in
  Support/                wajah, file privat, perangkat, GPS, dashboard, sinkronisasi
resources/js/
  Pages/                  halaman Inertia admin, peserta, publik, dan laporan
  Components/             modal wajah/izin/impor/peta dan komponen fitur
  ui/                     design system bersama dan tema terang/gelap
routes/
  web.php                 route publik, admin, peserta
  api.php                 REST Android versi v1
  console.php             jadwal pekerjaan
database/migrations/      evolusi skema
tests/Feature/            test web dan API
deploy/                   automation deploy Hostinger
```

### Model data

| Model/tabel | Tanggung jawab |
|---|---|
| `users` | Akun, role, token FCM, kunci perangkat, versi aplikasi. |
| `participants` | Identitas peserta, QR token, status kerja, foto, descriptor dan status wajah. |
| `workcodes` | WFO/acara, jadwal, peserta sasaran, lokasi/radius, status aktif dan arsip. |
| `attendances` | Rekaman hadir/pulang, status, metode, media bukti, perangkat, dan izin terkait. |
| `leave_requests` | Pengajuan dan persetujuan izin. |
| `photo_change_requests`, `face_histories` | Review dan audit perubahan biometrik/foto. |
| `location_integrity_violations` | Audit sinyal fake GPS/root/hooking. |
| `api_idempotency_logs` | Hasil mutasi API yang aman untuk retry. |
| `app_releases` | Metadata APK yang tersedia untuk unduhan. |
| `settings` | Pengaturan seperti data penanda tangan laporan. |

### Endpoint Android

Semua endpoint memakai prefiks `/api/v1`; selain login, endpoint memakai Bearer token Sanctum dan middleware kunci perangkat.

| Kelompok | Endpoint utama |
|---|---|
| Auth | `POST /auth/login`, `POST /auth/logout` |
| Profil/state | `GET /me`, `GET /me/state`, `GET /me/photo` |
| Wajah/foto | `POST /me/face-enrollment`, `POST /me/photo-change-requests` |
| Presensi | `GET /workcodes/active`, `POST /attendance/precheck`, `POST /attendance` |
| Riwayat | `GET /attendance-history`, `GET /attendance-history/daily` |
| Izin | `GET/POST /leave-requests`, alias kompatibilitas `POST /attendances/leave` |
| Sinkron/notifikasi | `POST /sync`, `POST /fcm/register`, `DELETE /fcm/unregister` |

Kontrak payload dan respons lengkap: [`docs/api/API_CONTRACT.md`](docs/api/API_CONTRACT.md). Kompatibilitas descriptor wajah: [`docs/api/FACE_DESCRIPTOR_COMPATIBILITY.md`](docs/api/FACE_DESCRIPTOR_COMPATIBILITY.md).

### Scheduler dan APK

| Jadwal | Perintah | Fungsi |
|---|---|---|
| Tiap menit | `workcode:auto-activate` | Menyelaraskan aktivitas acara dan presensi otomatis stakeholder. |
| Tiap 5 menit | `attendance:calculate-alpha` | Menghitung lupa absen/alpha dan membersihkan status otomatis usang. |
| Harian | `attendance:prune-media` | Menghapus media presensi yang melewati retensi. |
| Harian | `sanctum:prune-expired` | Membersihkan token yang kedaluwarsa. |

Shared hosting Hostinger mematikan `proc_open`; karena itu `routes/console.php` memakai `Schedule::call(Artisan::call(...))`, bukan `Schedule::command`. Jalankan `php artisan schedule:run` melalui cron minimal tiap lima menit (setiap menit lebih baik untuk aktivasi acara).

APK hasil deploy diunggah ke `storage/app/apk`; `php artisan apk:publish` mendaftarkan rilis dan menyimpan tiga versi terbaru. Halaman publik serta aplikasi versi lama mengarah ke `/aplikasi/unduh`. Middleware versi aplikasi menolak versi di bawah batas minimum dengan HTTP `426`; batas bergerak mengikuti versi terbaru dikurangi `ANDROID_MIN_VERSION_LAG` (bawaan lima) dan tidak pernah di bawah `ANDROID_MIN_VERSION_CODE`.

## 6. Aplikasi Android

Android menggunakan Kotlin 2.1, Jetpack Compose/Material 3, Hilt, Retrofit + kotlinx-serialization, OkHttp, DataStore, WorkManager, FCM, dan Crashlytics (rilis). Konfigurasi saat ini memakai AGP 9.4.1, `minSdk 26`, `compileSdk/targetSdk 37`, dan JVM 11.

| Area | Implementasi |
|---|---|
| Navigasi/UI | Compose dengan dashboard, login, presensi, riwayat, izin, pendaftaran wajah, dan profil; tema mengikuti mode sistem. |
| Keamanan lokal | Token dan identitas instalasi disimpan terenkripsi memakai AndroidKeyStore + AES-GCM. Interceptor mengirim token, idempotency key, dan `X-App-Version-Code`. |
| Lokasi | Fused Location Provider, pemeriksaan integritas lokasi, peta Google Maps pada dashboard. |
| Kamera/wajah | CameraX, ML Kit Face Detection, TensorFlow Lite; aset TFLite dan fixture parity diverifikasi SHA-256 saat pre-build. |
| Sinkronisasi | FCM, refresh ketika aplikasi terlihat, WorkManager, endpoint state ber-ETag, dan sinyal WebSync. |
| Rilis | Flavor `dev`, `deviceDev`, `staging`, `production`; rilis wajib signed, memakai R8, dan hanya ABI ARM. |

Struktur utama Android:

```text
app/src/main/java/id/sch/smanegeri1babatlmg/presensi/
  core/          network, security, location, face, update, design system
  feature/auth/  login, splash, sesi
  feature/dashboard/  workcode aktif, state presensi, peta, FCM
  feature/attendance/ presensi dan pengambilan wajah
  feature/enrollment/ pendaftaran wajah
  feature/history/    riwayat presensi
  feature/leave/      pengajuan dan riwayat izin
  feature/profile/    profil dan pengajuan foto baru
  feature/sync/       refresh dan WebSync
```

Versi 1.2.5 memperjelas pesan error berdasarkan penyebab, memperkaya kartu dashboard, dan membuat peta menggunakan ruang layar yang tersedia. Aplikasi memerlukan izin internet, notifikasi, lokasi, kamera, serta foreground service. Daftar paket fake GPS/root/hooking dideklarasikan agar dapat dideteksi pada Android modern.

## 7. Operasi pengembangan

### Web lokal

Kebutuhan: PHP 8.2+ beserta extension Laravel/PHPUnit, Composer, Node.js 20+, npm, dan SQLite atau MySQL/MariaDB.

```powershell
composer setup
php artisan db:seed
php artisan storage:link
composer dev
```

Perintah pemeriksaan utama:

```powershell
composer test
npm run build
```

Kamera browser hanya berjalan andal pada secure context (`localhost` atau HTTPS). Simpan Firebase service account, `.env`, signing key Android, Maps API key, dan `deploy/.env.deploy` di luar Git.

### Android lokal

1. Salin `C:\Project\presensi_smaba_mobile\local.properties.example` menjadi `local.properties`.
2. Isi `MAPS_API_KEY`; untuk perangkat LAN isi `API_DEVICE_BASE_URL`. Untuk rilis, isi path `RELEASE_SIGNING_PROPERTIES` dan base URL produksi.
3. Bangun flavor yang diperlukan melalui Gradle/Android Studio. Build rilis akan gagal bila signing key atau Maps API key tidak tersedia.

### Deploy

`deploy/deploy.ps1` menguji Laravel, membangun aset web dan APK, menaikkan versi Android jika diperlukan, mem-push kedua repository, mengunggah APK, lalu melakukan deploy server melalui SSH. Server menjalankan migration, `apk:publish`, cache config/view, menyalin aset publik, serta mengembalikan aplikasi dari mode pemeliharaan. `route:cache` sengaja tidak dipakai karena pernah membuat route root gagal pada hosting.

## 8. Aturan perubahan yang penting

- Tempatkan aturan presensi bersama di `AttendanceValidationService`/model domain, bukan hanya di controller atau UI. POST presensi harus selalu memvalidasi ulang state yang sebelumnya dipakai untuk tampilan.
- Jangan menulis descriptor wajah, token, password, dokumen izin, atau koordinat presisi ke log maupun respons error.
- Setiap perubahan aturan bersama web/Android harus memperbarui kontrak API dan menambah test server maupun test Android yang relevan.
- Saat mengubah schema, audit data produksi, backup database, lakukan backfill kolom nullable, baru tambahkan constraint.
- FCM adalah best effort dan tidak boleh menggagalkan transaksi inti.
- Jangan mengubah model wajah, normalisasi descriptor, atau threshold tanpa menjalankan fixture parity web/Android.
- Media privat dan relasinya harus dibersihkan ketika peserta/workcode dihapus; gunakan helper `PrivateFile`.

## 9. Referensi lanjutan

| Dokumen | Kegunaan |
|---|---|
| [`README.md`](README.md) | Setup dan operasi harian web. |
| [`docs/README.md`](docs/README.md) | Indeks dokumentasi teknis. |
| [`docs/api/API_CONTRACT.md`](docs/api/API_CONTRACT.md) | Kontrak API Android. |
| [`docs/security.md`](docs/security.md) | Privasi, akses, dan retensi data biometrik. |
| [`docs/architecture/PROJECT_DOCUMENTATION.md`](docs/architecture/PROJECT_DOCUMENTATION.md) | Catatan arsitektur/audit historis yang lebih panjang. |
| `C:\Project\presensi_smaba_mobile\docs\android-face-integration.md` | Detail integrasi wajah Android. |

Perbarui file ini ketika ada perubahan pada schema, role, aturan presensi, route/API, mekanisme keamanan, versi Android, atau proses deploy.
