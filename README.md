# ONT Mode Changer

Aplikasi web untuk mengubah mode PON ONT/router ZTE, Huawei, dan FiberHome (mis. GPON → EPON atau GPON → XPON) lewat Telnet. PHP native + SQLite, tanpa framework dan tanpa build step.

> **Penting:** perintah CLI untuk mengubah mode PON berbeda per model dan firmware. Aplikasi ini menyediakan mesin eksekusi, profil perintah yang bisa diedit, dan terminal uji. Langkah perubahan mode pada profil bawaan sengaja **nonaktif** — isi dan uji dulu perintah yang benar untuk ONT Anda.

## Fitur

- **Perangkat** — daftar ONT (nama, pelanggan, vendor, model, host/port Telnet, username/password, profil, target mode). Tombol **Deteksi** (coba kredensial default, lalu baca vendor/model/mode PON dari router), **Uji koneksi**, dan **Ubah mode** (jalankan langkah perubahan → reboot → verifikasi).
- **Login otomatis** — di form Tambah/Edit perangkat cukup isi host + port (username/password boleh kosong). Aplikasi mencoba kandidat kredensial default per vendor (ZTE/Huawei/FiberHome), lalu mengisi vendor, model, username/password yang berhasil, mode PON sekarang, dan memilih profil sesuai vendor. Daftar kandidat ada di `includes/probe.php` (`vendor_defaults()`).
- **Profil Perintah** — template urutan perintah per vendor/model/firmware dalam JSON: pola prompt login, langkah `read`, `steps`, `reboot`, `verify`. Bisa tambah, edit, duplikat, hapus (admin).
- **Terminal Uji** — kirim beberapa perintah Telnet sekaligus ke perangkat (tersimpan atau manual) untuk mencari perintah yang benar, lalu salin ke profil.
- **Riwayat Job** — log lengkap tiap job (perintah terkirim, balasan perangkat, mode sebelum/sesudah, hasil verifikasi).
- **Mesin Telnet** (`includes/telnet.php`) — socket stream + penanganan negosiasi IAC, tunggu pola regex (expect), password disamarkan di log.
- **Verifikasi** — setelah reboot, aplikasi menunggu perangkat online, login lagi, lalu membaca mode PON dan membandingkannya dengan target. Status: `sukses`, `perlu cek`, `gagal`, `uji`.

## Aplikasi Desktop (installer)

Aplikasi juga tersedia sebagai aplikasi desktop (Electron) dengan runtime PHP statis yang sudah dipaketkan. Komputer pengguna **tidak perlu** PHP atau Node.js.

Unduh installer di halaman **Releases** repositori ini (`https://github.com/elkanetwork21/ont-mode/releases`):

| Sistem | Berkas | Cara pasang |
|--------|--------|-------------|
| Windows 10/11 (x64) | `ONT-Mode-Changer-Setup-1.0.0.exe` | Jalankan installer, pilih folder, selesai. |
| Linux (x64) | `ONT-Mode-Changer-1.0.0-x86_64.AppImage` atau `..._amd64.deb` | AppImage: `chmod +x` lalu jalankan. Debian/Ubuntu: `sudo apt install ./ONT-Mode-Changer-1.0.0-amd64.deb`. |
| macOS (arm64) | `ONT-Mode-Changer-1.0.0-arm64.dmg` | Buka DMG, seret ke Applications. |

Catatan:
- Installer belum ditandatangani (unsigned). Di Windows klik **More info → Run anyway** bila muncul peringatan SmartScreen. Di macOS klik kanan aplikasi → **Open** pertama kali.
- Database disimpan di folder data pengguna (Windows: `%APPDATA%\ont-mode`, Linux: `~/.config/ont-mode`, macOS: `~/Library/Application Support/ont-mode`), jadi data tetap ada setelah update.
- Aplikasi berjalan di komputer lokal dan membuka port hanya di `127.0.0.1`. Koneksi ke ONT/router berjalan dari komputer ini lewat **LAN atau WiFi** — pastikan komputer terhubung ke jaringan yang sama dengan router (mis. `192.168.1.1` / `192.168.100.1`).
- Server bawaan aplikasi desktop memakai PHP statis 8.4.8 (sumber: static-php-cli).

### Build desktop dari source

```bash
npm install
npm run fetch-php     # unduh runtime PHP untuk OS saat ini ke desktop/php-runtime
npm start             # jalankan aplikasi desktop (mode pengembangan)
npm run dist          # build installer untuk OS saat ini (hasil di desktop/dist)
```

Build untuk Windows, Linux, dan macOS otomatis dibuat oleh GitHub Actions (`.github/workflows/desktop.yml`) setiap kali tag `v*` di-push. Hasilnya diunggah ke GitHub Releases.

## Cara menjalankan (mode web)

```bash
cd ont-mode
php -S 127.0.0.1:8098 -t public
```

Lalu buka http://127.0.0.1:8098/ . Database SQLite (`data/ont-mode.sqlite` atau folder dari env `ONT_MODE_DATA_DIR`) dan data awal dibuat otomatis pada kunjungan pertama. Direktori data harus bisa ditulis oleh user PHP.

## Akun awal

| Username | Password   | Peran   |
|----------|------------|---------|
| `admin`  | `admin`    | Admin (kelola semua, termasuk profil) |
| `tech`   | `tech123`  | Teknisi (kelola perangkat, jalankan job, terminal) |

Ganti password sebelum dipakai di lapangan. Kredensial Telnet ONT disimpan apa adanya di database SQLite lokal — batasi akses file `data/ont-mode.sqlite`.

## Alur pemakaian

1. Login sebagai admin.
2. Buka **Perangkat** → **Tambah perangkat**. Isi nama, host/port Telnet, dan biarkan kotak login otomatis tercentang. Simpan; aplikasi mencari kredensial default yang cocok dan mengambil data router.
3. Buka **Terminal Uji**, pilih/isi perangkat (host, port, user, password), kirim perintah untuk mencari tahu perintah apa yang diterima ONT, contoh:
   - cek mode: `show pon mode`
   - ubah mode: `set pon mode epon`
   - reboot: `reboot`
4. Buka **Profil Perintah**, edit profil ZTE/Huawei/FiberHome (atau tambah baru), isi `read`, `steps`, `reboot`, `verify` sesuai hasil pengujian. Simpan.
5. Klik **Uji koneksi** untuk memastikan login dan pembacaan mode berhasil.
6. Klik **Ubah mode**. Lihat hasil dan log di halaman Riwayat Job.

## Format profil (JSON)

Pola regex ditulis **tanpa delimiter** (aplikasi membungkusnya dengan `~...~`). Placeholder yang tersedia di `send`: `{user}`, `{pass}`, `{target}` (epon/xpon/gpon), `{target_upper}`.

```json
{
  "user_prompt": "(?i)(user ?name|login)\\s*:",
  "pass_prompt": "(?i)password\\s*:",
  "prompt": "(?m)([#>]|\\$)\\s*$",
  "fail": "(?i)(login incorrect|unknown command)",
  "login_timeout": 8,
  "read":   { "enabled": true,  "send": "show pon mode",         "expect": "PON mode:", "timeout": 6, "mode_regex": "(?i)(gpon|epon|xpon)" },
  "steps":  [ { "label": "Set mode ke {target}", "send": "set pon mode {target}", "expect": "OK:", "timeout": 8, "critical": true, "enabled": true } ],
  "reboot": { "enabled": true,  "send": "reboot",                "expect": "Rebooting", "timeout": 5 },
  "verify": { "enabled": true,  "send": "show pon mode",         "expect": "PON mode:", "timeout": 8, "mode_regex": "(?i)(gpon|epon|xpon)" },
  "reconnect_wait": 90
}
```

- `critical: true` — job berhenti dengan status `gagal` bila balasan langkah tidak cocok/timeout.
- `enabled: false` — langkah dilewati (dipakai untuk draft/langkah opsional).
- `fail` — bila pola ini muncul di balasan, job langsung dianggap gagal (mis. perintah ditolak).
- `mode_regex` — harus menangkap kata `gpon`/`epon`/`xpon`. Untuk target `xpon`, mode `gpon` atau `epon` juga dianggap cocok.

## Uji coba tanpa perangkat fisik

Tersedia mock ONT sederhana:

```bash
php tools/mock_ont.php 2323 gpon
```

Lalu tambah perangkat: host `127.0.0.1`, port `2323`, username `root`, password bebas. Di profil, isi seperti contoh JSON di atas. Mock mengenal perintah `show pon mode`, `set pon mode gpon|epon|xpon`, `reboot`, dan `su`. Mode terakhir disimpan di file sementara sehingga tetap berlaku setelah reboot.

## Batasan

- Hanya Telnet (port 23/port lain). Belum ada SSH, web UI, atau TR-069/GenieACS.
- Job berjalan di dalam request HTTP (sinkron). Saat reboot, request menunggu sampai `reconnect_wait` detik. Untuk banyak perangkat, jalankan satu per satu atau tambahkan antrean (cron/worker) nanti.
- Aplikasi tidak bisa memastikan perintah mana yang valid untuk model/firmware tertentu — uji dulu di Terminal Uji. Perintah yang salah bisa membuat ONT tidak bisa diakses; siapkan akses fisik/reset.
- Halaman `public/` sebaiknya diakses lewat HTTPS atau jaringan internal/VPN karena menyimpan kredensial perangkat.
