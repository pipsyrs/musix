# Musix

Web streaming musik untuk **lagu resmi dari penyanyi aslinya**, dibangun dengan Laravel 12 dan Livewire 4, dengan tampilan "ruang dengar" bergaya piringan hitam.

| Bagian | Sumber | Biaya |
|---|---|---|
| Katalog (tangga lagu, artis, album, playlist, pencarian) | [Deezer API](https://developers.deezer.com/api) | Gratis, tanpa key |
| Pemutaran lagu penuh | Embed resmi YouTube, dicocokkan lewat [YouTube Data API v3](https://developers.google.com/youtube/v3) | Gratis, butuh API key |
| Cadangan pemutaran | Cuplikan Deezer 30 detik | Gratis |
| Lirik tersinkron | [LRCLIB](https://lrclib.net) | Gratis, tanpa key |

**Cara kerja pemutaran.** Saat sebuah lagu diputar, server mencari upload resminya di YouTube. Yang diutamakan adalah kanal "Artis - Topic", kanal artis, atau VEVO, dengan durasi yang sama dengan rilisan di Deezer. Hasil pencocokan disimpan di tabel `youtube_matches`, jadi setiap lagu hanya memakai kuota sekali; dicek ulang setelah `YOUTUBE_MATCH_TTL_DAYS`. Kalau tidak ada key, video tidak ditemukan, atau pemilik video melarang embed, yang diputar adalah cuplikan 30 detik.

**Batasan:**
- Aturan YouTube mewajibkan video terlihat selama diputar. Jendela video kecil di pojok bisa disembunyikan (video tetap tampil di layar "Sedang diputar"), tapi sebaiknya tetap ditampilkan.
- Kuota gratis YouTube sekitar 100 lagu baru per hari. Lagu yang sudah pernah dicocokkan tidak memakai kuota lagi.
- Di HP, browser biasanya menjeda video YouTube saat layar terkunci.

Mendengarkan tidak perlu login. **Menyimpan lagu ke Koleksi wajib login.**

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

## Rekomendasi personal

Untuk pengguna yang login, Beranda menampilkan rak **Untukmu**, **Sering kamu putar**, **Artis yang mungkin kamu suka**, dan **Album yang sering kamu dengarkan**. Rak genre juga diurutkan sesuai selera.

Cara kerjanya (`app/Music/Taste.php`, `app/Music/Recommender.php`):
- Setiap aksi menambah skor ke tabel `taste_signals` (per pengguna, per lagu/artis/album/genre): putar lagu +3 lagu, +2 artis, +1 album, +1 genre; simpan lagu +5/+4/+2/+2; cari artis +2; buka halaman artis/album/genre +1. Bobotnya bisa diatur di `config/music.php` (`taste.weights`).
- Skor menyusut setengahnya setiap `TASTE_HALF_LIFE_DAYS` (default 21 hari), jadi selera terbaru lebih berpengaruh.
- "Untukmu" berisi lagu terpopuler dari 5 artis favorit (diselang-seling) ditambah tangga lagu genre favorit. "Artis yang mungkin kamu suka" diambil dari artis mirip versi Deezer, tanpa artis yang sudah sering diputar.
- Data ini hanya untuk pemiliknya, bisa di-reset dari halaman Koleksi, dan ikut terhapus bersama akun. Teks pencarian tidak disimpan, hanya artis yang dicari.

## Bahasa

Tersedia English (default) dan Indonesia. Pengguna mengganti bahasa lewat tombol EN/ID, dan pilihannya disimpan di cookie. Teks ada di `lang/id.json`, `lang/{en,id}/player.php` (teks player), dan `lang/id/*.php` (validasi). Default diatur dengan `APP_LOCALE`.

## Production dengan Docker

`compose.yml` hanya menjalankan web (FrankenPHP). **Database berada di luar Docker** dan dipakai persis sesuai `DB_*` di `.env`. Container memakai `network_mode: host` (Linux), sehingga `DB_HOST=127.0.0.1` tetap menunjuk ke database di server.

```bash
# .env: APP_ENV=production, APP_DEBUG=false, APP_URL=https://domain-kamu.com, DB_*, YOUTUBE_API_KEY
docker compose up -d --build
```

Web listen di port `APP_PORT` (default 8080). Setiap kali container start, migrasi dan cache config/route/view dijalankan otomatis. Folder `storage` (log, session file, cache view) tersimpan di volume `storage`.

Jika di belakang reverse proxy HTTPS, isi `FORCE_HTTPS=true` dan `TRUSTED_PROXIES=127.0.0.1` (atau IP proxy).

## Pengaturan `.env`

| Variabel | Default | Fungsi |
|---|---|---|
| `DEEZER_FEATURED_PLAYLIST_ID` | `1116188761` | Playlist di beranda (Top Indonesia dari Deezer Charts) |
| `YOUTUBE_API_KEY` | kosong | Aktifkan pemutaran lagu penuh |
| `YOUTUBE_REGION` | `ID` | Wilayah pencarian YouTube |
| `YOUTUBE_MATCH_TTL_DAYS` | `30` | Kapan hasil pencocokan dicek ulang |
| `YOUTUBE_MAX_DURATION_DIFF` | `45` | Selisih durasi maksimum (detik) antara video dan rilisan |
| `MUSIC_PAGE_SIZE` | `30` | Jumlah lagu per daftar |
| `MUSIC_CACHE_*_TTL` | 900 / 21600 / 600 | Cache katalog (detik) |
| `MUSIC_HTTP_TIMEOUT` / `MUSIC_HTTP_RETRIES` | `8` / `1` | Timeout dan retry ke Deezer |
| `LYRICS_ENABLED`, `LRCLIB_URL`, `LYRICS_CACHE_TTL` | | Lirik |
| `SEARCH_RATE_LIMIT`, `PLAY_RATE_LIMIT`, `LYRICS_RATE_LIMIT`, `LIBRARY_RATE_LIMIT` | 30 / 60 / 30 / 60 | Batas request per menit per user/IP |
| `LIBRARY_MAX_TRACKS` | `5000` | Batas lagu tersimpan per akun |
| `SECURITY_HEADERS`, `FORCE_HTTPS`, `TRUSTED_PROXIES` | | Keamanan dan proxy |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` | kosong | Login dengan Google |
| `MAIL_*` | `log` | Pengiriman email verifikasi |
| `APP_LOCALE` | `en` | Bahasa default (`en`/`id`) |
| `SERVER_HOST`, `SERVER_PORT`, `VITE_DEV_HOST`, `VITE_DEV_PORT` | | Server development |
| `APP_PORT`, `COMPOSE_PROJECT_NAME`, `DOCKER_IMAGE` | | Docker |

## Struktur

```
app/Music/Deezer.php           Katalog resmi (chart, cari, artis, album, playlist)
app/Music/YouTubeMatcher.php   Pencocokan lagu ke upload resmi YouTube (disimpan di DB)
app/Music/LyricsService.php    Lirik LRCLIB
app/Livewire/Pages|Auth        Halaman (Livewire full-page) dan login/daftar
app/Http/Controllers           /play, /lyrics, simpan lagu, sitemap, logout
app/Http/Middleware            Header keamanan (CSP dengan nonce)
resources/js/player.js         Player: embed YouTube + cuplikan, antrean, lirik
docker/                        Dockerfile, Caddyfile, php.ini, entrypoint, healthcheck
```

## Test

```bash
php artisan test
```

Semua panggilan API di-fake, jadi test tidak memakai kuota.
