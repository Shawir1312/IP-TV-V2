# S.NET TV V2 (IP-TV Player & Management)

Platform streaming IP-TV dan panel manajemen berbasis web. Aplikasi ini memungkinkan administrator untuk mengelola channel IPTV, mengatur sumber stream melalui proxy bawaan, dan memberikan pengalaman menonton yang super stabil di berbagai perangkat (Smart TV, Mobile, PC).

## Fitur Utama (V2 Updates)

- **CDN-Style Stream Proxy**: Termasuk proxy stream berbasis PHP (`proxy_stream.php`) dengan *startup buffer delay* otomatis (hingga 6MB / ~30 detik). Fitur ini menabung video di sisi server untuk memberikan pengalaman anti-sendat dan anti-buffering pada klien.
- **Soft Refresh Otomatis**: Jika pemutar mendeteksi buffering parah dari sumber (lebih dari 30 detik), player akan me-restart mesin pemutaran (`hls.js`/`mpegts.js`) di latar belakang tanpa me-refresh halaman utama, sehingga mode *Fullscreen* di Smart TV tetap terjaga.
- **Smart TV & Mobile Anti-Pause**: Tampilan mendukung kontrol *fullscreen* bawaan HP/TV, namun dilengkapi skrip pengaman (Anti-Pause) untuk memastikan tayangan *Live* tidak terhenti karena ketidaksengajaan klik.
- **Pembaruan Live**: Player mendeteksi secara otomatis saat admin mengganti channel aktif dan akan memuat ulang tayangan tanpa *refresh* manual.
- **Pelacakan Sesi Real-Time**: Sistem *heartbeat* bawaan untuk melacak penonton yang sedang aktif dan mencabut akses sesi yang tidak valid.
- **M3U Parser & Validator**: Utilitas khusus untuk mengolah *playlist* M3U dari server luar.

## Struktur Direktori

- `admin/` - Panel kontrol admin dan endpoint API.
- `index.html` - Antarmuka pemutar web utama untuk pengguna akhir.
- `config.php` - Konfigurasi database dan aplikasi.
- `proxy_stream.php` - Menangani pengiriman data video (streaming) ke klien.
- `session_tracker.php` & `ping.php` - Manajemen pelacakan sesi penonton.

## Panduan Instalasi

1. **Persiapan Database**:
   - Buat database baru di MySQL/MariaDB.
   - *Import* file `iptv.sql` yang tersedia ke dalam database tersebut.
   
2. **Konfigurasi Sistem**:
   - Buka file `config.php` dan sesuaikan kredensial database (username, password, nama database).
   
3. **Persiapan Web Server**:
   - Letakkan seluruh file proyek di folder *root* web server Anda (misal: `/www/wwwroot/iptv.shawir.id/` atau pada panel hosting).
   - Pastikan server Anda menggunakan PHP dan mendukung akses database MySQL/MariaDB.
   
4. **Selesai**:
   - Akses web player melalui URL utama domain Anda.
   - Akses panel admin pada `/admin/` untuk mulai mengelola channel.

---
*Dikembangkan untuk Shawir ID.*
