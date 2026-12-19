# Musix

Web streaming musik untuk **lagu resmi dari penyanyi aslinya**, dibangun dengan Laravel 12 dan Livewire 4, dengan tampilan "ruang dengar" bergaya piringan hitam.

| Bagian | Sumber | Biaya |
|---|---|---|
| Katalog (tangga lagu, artis, album, playlist, pencarian) | [Deezer API](https://developers.deezer.com/api) | Gratis, tanpa key |
| Pemutaran lagu penuh | Embed resmi YouTube, dicocokkan lewat [YouTube Data API v3](https://developers.google.com/youtube/v3) | Gratis, butuh API key |
| Cadangan pemutaran | Cuplikan Deezer 30 detik | Gratis |
| Lirik tersinkron | [LRCLIB](https://lrclib.net) | Gratis, tanpa key |

**Cara kerja pemutaran.** Saat sebuah lagu diputar, server mencari upload resminya di YouTube. Yang diutamakan adalah kanal "Artis - Topic", kanal artis, atau VEVO, dengan durasi yang sama dengan rilisan di Deezer. Hasil pencocokan disimpan di tabel `youtube_matches`. Kalau tidak ada key, video tidak ditemukan, atau pemilik video melarang embed, yang diputar adalah cuplikan 30 detik.

**Batasan:**
- Aturan YouTube mewajibkan video terlihat selama diputar. Jendela video kecil di pojok bisa disembunyikan (video tetap tampil di layar "Sedang diputar"), tapi sebaiknya tetap ditampilkan.
- Kuota gratis YouTube 10.000 unit per hari, dan satu pencarian lagu baru memakai 101 unit (sekitar 99 lagu baru per hari). Agar kuota tidak cepat habis:
  - Video yang sudah ketemu disimpan lama (`YOUTUBE_MATCH_TTL_DAYS`, default 180 hari). Lagu yang belum ketemu dicek ulang lebih cepat (`YOUTUBE_MISS_TTL_DAYS`, default 7 hari), karena video resmi rilisan baru sering muncul belakangan.
  - Satu rekaman (kode ISRC yang sama) di versi single, album, dan kompilasi memakai satu hasil pencarian bersama, tanpa kuota tambahan.
  - Kalau satu-satunya video ditolak embed, lagu dicari ulang setelah `YOUTUBE_MISS_TTL_DAYS`, bukan setelah 180 hari.
  - Saat kuota habis, pencarian dijeda 1 jam dan lagu baru diputar sebagai cuplikan.
- **Musik di latar belakang:** musik tetap jalan saat pindah halaman, pindah tab, atau aplikasi lain dibuka. Kalau browser menjeda video saat halaman tersembunyi, player mencoba melanjutkannya, lalu melanjutkan lagi saat halaman dibuka kembali. Kontrol di layar kunci/notifikasi (putar, jeda, maju, mundur, geser) juga didukung. Di iPhone/iPad dan sebagian browser Android, video YouTube tetap bisa dijeda browser saat layar terkunci; tekan putar di layar kunci untuk melanjutkan. Kalau Safari menjeda video saat jendela di-minimize, tombol putar tetap mengikuti status video yang sebenarnya; kalau video macet, player memuat ulang video di detik yang sama.
- **Lirik** di layar "Sedang diputar" mengikuti lagu di kotaknya sendiri, jadi halaman tetap bisa di-scroll. Begitu lirik di-scroll manual, lirik berhenti mengikuti lagu; tekan **Sinkronkan lirik** untuk kembali. Cuplikan Deezer tidak terkena batasan ini.

Mendengarkan tidak perlu login. **Favorit dan playlist wajib login dengan email terverifikasi.**

## Koleksi, favorit, dan playlist

- **Koleksi** (`/library`) berisi kartu **Favorit** dan semua playlist buatan pengguna, plus formulir membuat playlist baru.
- **Favorit** (`/library/favorites`): lagu yang diberi ikon hati.
- **Playlist** (`/library/playlists/{id}`): buat, ganti nama dan deskripsi, hapus lagu, dan hapus playlist. Tambahkan lagu lewat tombol playlist di setiap baris lagu, di halaman lagu, atau di player.
- Playlist bersifat pribadi. Hak akses diatur `app/Policies/UserPlaylistPolicy.php`; pengguna lain mendapat 404.
- Tombol **Putar semua** hanya ada di dalam playlist (termasuk album dan playlist Deezer) dan di Favorit.
- Batas: `PLAYLISTS_MAX_PER_USER` (default 200) dan `PLAYLISTS_MAX_TRACKS` (default 1000 lagu per playlist).

## Lanjut otomatis setelah antrean habis

Saat lagu terakhir di antrean selesai (atau tombol **berikutnya** ditekan di lagu terakhir), player menambahkan 10 lagu acak yang cocok dengan pendengarnya lalu terus memutar. Ini berlaku dari mana pun lagu diputar: beranda, album, playlist, favorit, pencarian, atau satu lagu saja.
- Pengguna yang login: artis dan genre favoritnya, lagu yang sering diputar, ditambah artis yang mirip dengan lagu terakhir. Tamu dan akun baru: artis dan genre lagu terakhir, ditambah lagu populer di situs (`Recommender::keepPlaying`, `GET /play/{id}/more`).
- Dengan **acak** menyala, setiap lagu di antrean diputar sekali dulu. Dengan **ulangi** menyala, antrean atau lagu tetap diulang dan rekomendasi tidak dipakai.
- Musik tidak berhenti sendiri. Kalau rekomendasi gagal dimuat, antrean diulang dari awal. Kalau beberapa lagu berturut-turut gagal (mis. internet putus), player mencoba lagi setiap 15 detik sampai berhasil atau dijeda.
- Lagu yang dipilih otomatis tidak menambah skor selera maupun rak populer, kecuali pengguna memilihnya sendiri dari antrean.
- Setiap lagu yang belum pernah dicocokkan tetap memakai kuota YouTube (lihat **Batasan**).

## Putar di perangkat lain

Kalau satu akun membuka Musix di beberapa perangkat sekaligus (mis. HP dan laptop), tombol **perangkat** di player membuka daftar **Pilih perangkat** berisi nama setiap perangkat yang terhubung (mis. "Safari · iPhone", "Chrome · Windows").
- Pilih perangkat lain untuk memindahkan musik ke sana: antrean, lagu, dan posisi detiknya ikut pindah, dan perangkat ini dijeda.
- Hanya satu perangkat yang memutar. Perangkat yang terakhir mulai memutar menjadi perangkat aktif; perangkat lain otomatis dijeda.
- Di perangkat lain muncul strip **Diputar di …** dengan tombol putar/jeda, lagu berikutnya, dan **Putar di sini**.
- Cara kerjanya: setiap tab mengirim status kecil ke `/devices/heartbeat` tiap 3–15 detik (tanpa websocket, tanpa dependency baru). Antrean lengkap hanya dikirim saat berubah. Data ada di tabel `user_devices`; perangkat yang 30 detik tidak mengirim status dianggap offline, dan dihapus setelah 24 jam.
- Browser kadang menolak memutar suara tanpa sentuhan (terutama Safari). Kalau musik yang dipindah tidak langsung jalan, ketuk tombol putar di perangkat tujuan.

## Profil

Halaman **Profil** (`/profile`, dari menu akun di topbar) menampilkan nama, email, jumlah favorit dan playlist, serta formulir:
- Ganti nama dan email. Mengganti email butuh kata sandi saat ini, dan email baru harus diverifikasi ulang.
- Ganti kata sandi (atau buat kata sandi untuk akun Google). Setelah diganti, perangkat lain otomatis dikeluarkan.
- Percobaan kata sandi dibatasi 6 kali per menit.

## Sampul beranda dan genre

Sampul di Beranda tidak lagi selalu lagu nomor satu tangga lagu. Setiap kali halaman dibuka, satu lagu diundi dari lagu yang **paling sering diputar, dicari, dan dibuka** di situs ini (tabel `track_stats`, semua pengunjung). Lagu yang lebih populer lebih sering terpilih (`app/Music/Trending.php`).
- Bobot: putar +3, buka halaman lagu +2, jadi hasil teratas pencarian +1. Satu pengunjung hanya dihitung sekali per lagu per aksi setiap 30 menit.
- Skor menyusut setengahnya setiap `TRENDING_HALF_LIFE_DAYS` (default 7 hari).
- Untuk pengguna yang login, lagu yang sering mereka putar ikut diundi.
- Selama datanya belum banyak, lagu tangga lagu ikut diundi supaya sampul tetap berganti.
- **Halaman genre** memakai undian yang sama, khusus untuk lagu di genre itu. Urutan rak genre: genre favorit pengguna dulu, lalu genre yang paling banyak didengar di situs.

## Rak populer di Beranda

Tiga rak di Beranda berasal dari aktivitas **semua pendengar di situs ini**, bukan dari tangga lagu Deezer (`Trending::popular`, tabel `track_stats`):
- **Lagu yang sedang trending**: 20 lagu dengan skor tertinggi saat ini. Rekaman yang sama (ISRC sama) hanya muncul sekali.
- **Artis populer** dan **Album dan single populer**: jumlah skor semua lagunya, masing-masing 12 teratas.
- Bobot dan penyusutan skor sama dengan sampul Beranda di atas, tapi lagu yang baru dicari atau dibuka dan belum pernah diputar tidak dihitung.
- Hasilnya disimpan di cache 5 menit. Rak disembunyikan selama belum ada lagu yang diputar.

## Mendapatkan YOUTUBE_API_KEY (gratis)

1. Buka <https://console.cloud.google.com>, lalu buat project baru.
2. Masuk ke **APIs & Services → Library**, lalu aktifkan **YouTube Data API v3**.
3. Masuk ke **Credentials → Create credentials → API key**.
4. Di pengaturan key, pilih **API restrictions** dan batasi hanya ke YouTube Data API v3.
5. Isi `YOUTUBE_API_KEY=` di `.env`.

Key hanya dipakai di server dan tidak pernah dikirim ke browser.

## Development

Database mengikuti pengaturan `DB_*` di `.env` (contoh: MySQL lokal).

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate
composer run dev        # sama dengan: npm run serve
```

`composer run dev` menjalankan **Laravel server dan Vite sekaligus** lewat `concurrently`. Host/port diatur di `.env`: `SERVER_HOST`, `SERVER_PORT`, `VITE_DEV_HOST`, `VITE_DEV_PORT`.

## Akun

- **Daftar dengan email + kata sandi** wajib verifikasi email. Tautan dikirim lewat `MAIL_*` di `.env` (`MAIL_MAILER=log` hanya menulis email ke `storage/logs`; di production pakai SMTP atau layanan email). Sebelum terverifikasi, pengguna tetap bisa mendengarkan, tapi belum bisa menyimpan lagu.
- **Masuk dengan Google** (opsional): isi `GOOGLE_CLIENT_ID` dan `GOOGLE_CLIENT_SECRET` dari Google Cloud Console → *Credentials → OAuth client ID (Web application)*. *Authorized redirect URI*: `APP_URL/auth/google/callback`. Akun Google langsung dianggap terverifikasi. Tombolnya otomatis tersembunyi kalau belum dikonfigurasi.
- **Role** (`user` / `superadmin`) dan **status** (`active` / `blocked`) tidak bisa diisi lewat form. Akun yang diblokir langsung dikeluarkan dan tidak bisa masuk lagi.

```bash
php artisan user:set email@contoh.com --role=superadmin
php artisan user:set email@contoh.com --status=blocked     # atau --status=active
docker compose exec web php artisan user:set email@contoh.com --status=blocked
```

Template email ada di `resources/views/mail` dan `resources/views/vendor/mail` (tema `html/themes/musix.css`).

## ID memakai UUID

Semua ID milik Musix (pengguna, favorit, playlist dan isinya, data selera, perangkat) memakai **UUID v7**. ID lagu, artis, dan album tetap angka karena berasal dari Deezer, begitu juga tabel antrean bawaan Laravel (`jobs`, `failed_jobs`) yang membutuhkan nomor urut.

Saat memperbarui instalasi lama, `php artisan migrate` mengganti ID lama beserta relasinya tanpa menghapus data:
- **Cadangkan database dulu.** Migrasi ini tidak bisa di-rollback.
- Semua pengguna harus masuk lagi, karena sesi lama menyimpan ID angka. Kalau `SESSION_DRIVER` bukan `database`, kosongkan penyimpanan sesi secara manual sebelum situs dibuka lagi.
- Alamat playlist lama (`/library/playlists/12`) dan tautan verifikasi email yang sudah terkirim tidak berlaku lagi.

## Rekomendasi personal

Untuk pengguna yang login, Beranda menampilkan rak **Untukmu**, **Sering kamu putar**, **Artis yang mungkin kamu suka**, dan **Album yang sering kamu dengarkan**. Rak genre juga diurutkan sesuai selera.

Cara kerjanya (`app/Music/Taste.php`, `app/Music/Recommender.php`):
- Setiap aksi menambah skor ke tabel `taste_signals` (per pengguna, per lagu/artis/album/genre): putar lagu +3 lagu, +2 artis, +1 album, +1 genre; simpan lagu +5/+4/+2/+2; cari artis +2; buka halaman artis/album/genre +1. Bobotnya bisa diatur di `config/music.php` (`taste.weights`).
- Skor menyusut setengahnya setiap `TASTE_HALF_LIFE_DAYS` (default 21 hari), jadi selera terbaru lebih berpengaruh.
- "Untukmu" berisi lagu terpopuler dari 5 artis favorit (diselang-seling) ditambah tangga lagu genre favorit. "Artis yang mungkin kamu suka" diambil dari artis mirip versi Deezer, tanpa artis yang sudah sering diputar.
- Data ini hanya untuk pemiliknya dan ikut terhapus bersama akun. Teks pencarian tidak disimpan, hanya artis yang dicari.

## Bahasa

Tersedia English (default) dan Indonesia. Pengguna mengganti bahasa lewat tombol EN/ID, dan pilihannya disimpan di cookie. Teks ada di `lang/id.json`, `lang/{en,id}/player.php` (teks player), dan `lang/id/*.php` (validasi). Default diatur dengan `APP_LOCALE`.

## Production dengan Docker

`compose.yml` hanya menjalankan web (FrankenPHP). **Database berada di luar Docker** dan dipakai persis sesuai `DB_*` di `.env`. Container memakai `network_mode: host` (Linux), sehingga `DB_HOST=127.0.0.1` tetap menunjuk ke database di server.

```bash
# .env: APP_ENV=production, APP_DEBUG=false, APP_URL=https://domain-kamu.com, DB_*, YOUTUBE_API_KEY
docker compose up -d --build
```

Web listen di port `APP_PORT` (default 8080). Setiap kali container start, migrasi dan cache config/route/view dijalankan otomatis.

**Tanpa volume Docker.** Semua data (akun, session, cache, antrean, perangkat) disimpan di database di luar Docker, jadi tidak hilang saat container dihapus atau di-build ulang. Pastikan `SESSION_DRIVER`, `CACHE_STORE`, dan `QUEUE_CONNECTION` tetap `database`. Folder `storage` di dalam container hanya berisi cache view (di memori, dibuat ulang saat start). Log dikirim ke `stderr` (`DOCKER_LOG_CHANNEL`), lihat dengan `docker compose logs -f web`.

Jika di belakang reverse proxy HTTPS, isi `FORCE_HTTPS=true` dan `TRUSTED_PROXIES=127.0.0.1` (atau IP proxy).

## Pengaturan `.env`

| Variabel | Default | Fungsi |
|---|---|---|
| `DEEZER_FEATURED_PLAYLIST_ID` | `1116188761` | Playlist di beranda (Top Indonesia dari Deezer Charts) |
| `YOUTUBE_API_KEY` | kosong | Aktifkan pemutaran lagu penuh |
| `YOUTUBE_REGION` | `ID` | Wilayah pencarian YouTube |
| `YOUTUBE_MATCH_TTL_DAYS` | `180` | Kapan video yang sudah ketemu dicek ulang (hari) |
| `YOUTUBE_MISS_TTL_DAYS` | `7` | Kapan lagu yang belum ketemu videonya dicari lagi (hari) |
| `TRENDING_HALF_LIFE_DAYS` | `7` | Kecepatan popularitas lagu menyusut (sampul beranda dan genre) |
| `PLAYLISTS_MAX_PER_USER` / `PLAYLISTS_MAX_TRACKS` | `200` / `1000` | Batas playlist per akun dan lagu per playlist |
| `YOUTUBE_MAX_DURATION_DIFF` | `45` | Selisih durasi maksimum (detik) antara video dan rilisan |
| `MUSIC_PAGE_SIZE` | `30` | Jumlah lagu per daftar |
| `MUSIC_CACHE_*_TTL` | 900 / 21600 / 600 | Cache katalog (detik) |
| `MUSIC_HTTP_TIMEOUT` / `MUSIC_HTTP_RETRIES` | `8` / `1` | Timeout dan retry ke Deezer |
| `LYRICS_ENABLED`, `LRCLIB_URL`, `LYRICS_CACHE_TTL` | | Lirik |
| `SEARCH_RATE_LIMIT`, `PLAY_RATE_LIMIT`, `LYRICS_RATE_LIMIT`, `LIBRARY_RATE_LIMIT` | 30 / 60 / 30 / 60 | Batas request per menit per user/IP |
| `LIBRARY_MAX_TRACKS` | `5000` | Batas lagu favorit per akun |
| `SECURITY_HEADERS`, `FORCE_HTTPS`, `TRUSTED_PROXIES` | | Keamanan dan proxy |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` | kosong | Login dengan Google |
| `MAIL_*` | `log` | Pengiriman email verifikasi |
| `APP_LOCALE` | `en` | Bahasa default (`en`/`id`) |
| `SERVER_HOST`, `SERVER_PORT`, `VITE_DEV_HOST`, `VITE_DEV_PORT` | | Server development |
| `DEVICES_RATE_LIMIT` | `240` | Batas request sinkronisasi perangkat per menit per akun |
| `APP_PORT`, `COMPOSE_PROJECT_NAME`, `DOCKER_IMAGE`, `DOCKER_LOG_CHANNEL` | | Docker (`DOCKER_LOG_CHANNEL` default `stderr`) |

## Struktur

```
app/Music/Deezer.php           Katalog resmi (chart, cari, artis, album, playlist)
app/Music/YouTubeMatcher.php   Pencocokan lagu ke upload resmi YouTube (disimpan di DB)
app/Music/LyricsService.php    Lirik LRCLIB
app/Music/Taste.php            Selera per pengguna (rekomendasi)
app/Music/Trending.php         Popularitas lagu di seluruh situs (sampul beranda/genre)
app/Music/PlaylistManager.php  Membuat playlist dan mengubah isinya
app/Music/Devices.php          Perangkat yang terhubung per akun ("Putar di")
app/Policies                   Hak akses playlist
app/Livewire/Pages|Auth        Halaman (Livewire full-page) dan login/daftar
app/Http/Controllers           /play, /lyrics, favorit, API playlist, sitemap, logout
app/Http/Middleware            Header keamanan (CSP dengan nonce)
resources/js/player.js         Player: embed YouTube + cuplikan, antrean, lirik
resources/js/devices.js        Pilih perangkat: sinkronisasi dan pindah pemutaran
docker/                        Dockerfile, Caddyfile, php.ini, entrypoint, healthcheck
```

## Test

```bash
php artisan test
```

Semua panggilan API di-fake, jadi test tidak memakai kuota.
