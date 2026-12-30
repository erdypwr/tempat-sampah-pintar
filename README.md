<div align="center">

<h1>Smart Trash Bin IoT</h1>

**Sistem tempat sampah pintar berbasis ESP32 untuk pemilahan botol plastik (2g – 10g), deteksi kapasitas penuh, serta dashboard monitoring & kontrol real-time via WebSocket dan PostgreSQL**

![Hardware](https://img.shields.io/badge/hardware-ESP32-E7352C?style=flat-square)
![Backend](https://img.shields.io/badge/dashboard-PHP-777BB4?style=flat-square)
![Database](https://img.shields.io/badge/database-PostgreSQL-4169E1?style=flat-square)
![License](https://img.shields.io/badge/lisensi-MIT-green?style=flat-square)

[Demo Sistem](#demo-sistem) · [Cara Kerja](#cara-kerja) · [Arsitektur & Alur](#arsitektur--alur-sistem) · [Fitur Utama](#fitur-utama) · [Pinout ESP32](#kebutuhan-hardware--pinout-esp32) · [Setup Database](#setup-database-postgresql) · [Cara Menjalankan](#cara-menjalankan) · [Lisensi](#lisensi)

</div>

---

Firmware **ESP32** menjalankan server WebSocket pada port `81` untuk komunikasi dua arah dengan dashboard web **PHP**, sementara setiap event pemilahan dan status kapasitas dicatat ke database **PostgreSQL** (`log_sampah`).

## Demo Sistem

https://github.com/user-attachments/assets/f4e73c9e-7ca6-4d15-94ad-d0ca6463f87a

## Cara Kerja

| Tahap | Kondisi / Input | Aksi Sistem |
| :--- | :--- | :--- |
| **1. Deteksi Berat** | Berat botol terbaca **2g – 10g** (`DITERIMA`) | Servo membuka pintu ke `180°`, lalu menutup ke `90°` dan melakukan `tare()` otomatis |
| **2. Tolak Overload** | Berat terbaca **> 10g** (`DITOLAK_OVERLOAD`) | Servo tetap tertutup di `90°` dan buzzer berbunyi sebagai peringatan |
| **3. Kapasitas Penuh** | Jarak ultrasonik `> 0` dan `<= 10 cm` (`PENUH`) | Pintu terkunci tertutup, buzzer aktif, dan alert penuh tampil di dashboard |
| **4. Kontrol & Log** | Perintah WebSocket / perubahan status | Mode (`MODE_AUTO`/`MODE_MANUAL`), `BUKA`/`TUTUP`, `TARE`, dan log tersimpan ke PostgreSQL |

## Arsitektur & Alur Sistem

### Alur Logika Pemilahan di ESP32

```mermaid
flowchart TD
    S["Sensor Ultrasonik & Load Cell"] --> J{"Jarak <= 10 cm?"}
    J -- "Ya (PENUH)" --> K["Kunci Pintu 90° + Buzzer Aktif"]
    J -- "Tidak" --> B{"Berat Botol?"}
    B -- "2g - 10g (DITERIMA)" --> O["Buka Servo 180°, Tutup 90°, lalu Tare()"]
    B -- "> 10g (OVERLOAD)" --> K
    O --> WS["Kirim Status via WebSocket (:81)"]
    K --> WS
```

### Alur Komunikasi Real-Time & Logging

```mermaid
sequenceDiagram
    participant ESP as ESP32 (Port 81)
    participant Web as Dashboard PHP (index.php)
    participant API as api_simpan.php
    participant DB as PostgreSQL (log_sampah)

    ESP->>Web: Kirim data berat, jarak, dan status
    Web->>API: POST event penting (DITERIMA / PENUH / OVERLOAD)
    API->>DB: Simpan ke tabel log_sampah & ambil ringkasan
    Web->>ESP: Kirim perintah manual (MODE_AUTO / BUKA / TUTUP / TARE)
```

## Fitur Utama

- **Pemilahan Otomatis (2g – 10g):** Memvalidasi berat botol plastik lewat Load Cell + HX711 sebelum membuka pintu servo dan melakukan reset nol (`tare()`) setelah sampah masuk
- **Proteksi Overload & Tong Penuh:** Menolak beban di atas `10g` serta mengunci pintu otomatis saat jarak sensor ultrasonik `<= 10 cm` disertai indikator buzzer
- **Kontrol Real-Time via WebSocket (Port `81`):** Mendukung pergantian mode (`MODE_AUTO` / `MODE_MANUAL`), kontrol servo manual (`BUKA` `180°` / `TUTUP` `90°`), dan `TARE` timbangan langsung dari dashboard
- **Logging & Ringkasan PostgreSQL:** Mencatat event (`DITERIMA`, `DITOLAK_OVERLOAD`, `PENUH`, `MANUAL`) ke tabel `log_sampah` beserta ringkasan harian dan 10 riwayat terbaru

## Kebutuhan Hardware & Pinout ESP32

| Komponen | Pin ESP32 | Keterangan |
| :--- | :--- | :--- |
| Load Cell + HX711 (`DT`, `SCK`) | `16`, `17` | Sensor berat (`KALIBRASI_BERAT = 420.0`) |
| Ultrasonik HC-SR04 (`TRIG`, `ECHO`) | `18`, `19` | Sensor jarak kapasitas tong |
| Motor Servo | `13` | Pintu tong (`90°` tutup, `180°` buka) |
| Buzzer | `14` | Indikator penuh / overload |
| LCD 16x2 I2C | I2C (`0x27`) | Tampilan status & IP ESP32 |

<details>
<summary><b>Library Arduino yang Dibutuhkan (Klik untuk daftar)</b></summary>

- `Wire` (bawaan)
- `WiFi` (bawaan ESP32)
- `LiquidCrystal_I2C`
- `HX711`
- `ESP32Servo`
- `WebSocketsServer` (`arduinoWebSockets`)

</details>

## Setup Database PostgreSQL

1. Pastikan PostgreSQL berjalan di `localhost:5432`
2. Buat database `db_smart_trash` dan tabel `log_sampah`:

```sql
CREATE DATABASE db_smart_trash;

\c db_smart_trash;

CREATE TABLE log_sampah (
    id SERIAL PRIMARY KEY,
    waktu TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    jarak_cm INTEGER NOT NULL,
    berat_gram NUMERIC(6, 2) NOT NULL,
    status_kapasitas VARCHAR(20) NOT NULL,
    status_aksi VARCHAR(30) NOT NULL,
    butuh_servis BOOLEAN DEFAULT FALSE,
    keterangan TEXT
);

CREATE INDEX idx_log_sampah_waktu ON log_sampah (waktu DESC);
```

3. Sesuaikan kredensial database di `dashboard/koneksi.php` (`$host`, `$port`, `$dbname`, `$user`, `$password`)

## Cara Menjalankan

1. **Firmware ESP32:**
   - Buka `smart_trash.ino` di **Arduino IDE**
   - Sesuaikan `ssid` dan `password` WiFi pada baris 9–10
   - Pilih board **ESP32 Dev Module** (`Tools` → `Board` → `esp32`) dan port `COM` ESP32 (`Tools` → `Port`), lalu klik **Upload**
   - Catat alamat IP yang muncul di LCD atau Serial Monitor (`115200` baud)

2. **Dashboard Web (PHP):**
   - Pastikan ekstensi `pdo_pgsql` aktif di PHP (di `php.ini` XAMPP aktifkan `extension=pdo_pgsql`, atau jalankan lewat flag `-d extension=pdo_pgsql`)
   - Jalankan server lokal dari root proyek:
     ```bash
     php -d extension=pdo_pgsql -S localhost:8000 -t dashboard
     ```
   - Buka `http://localhost:8000` di browser, masukkan IP ESP32, lalu klik **Hubungkan ESP32**

## Struktur Proyek

```text
tempat-sampah-pintar/
├── smart_trash.ino          # Firmware ESP32 (sensor, servo, LCD, buzzer, WebSocket server port 81)
├── dashboard/
│   ├── index.php            # Dashboard monitoring live, kontrol servo manual, dan tabel riwayat
│   ├── api_simpan.php       # Endpoint JSON POST untuk menyimpan log & mengembalikan statistik terbaru
│   └── koneksi.php          # Konfigurasi koneksi PDO PostgreSQL
├── .gitignore               # Filter file sementara & konfigurasi lokal
├── LICENSE                  # Lisensi MIT
└── README.md                # Dokumentasi utama proyek
```

## Lisensi

Proyek ini menggunakan lisensi [MIT](LICENSE)
