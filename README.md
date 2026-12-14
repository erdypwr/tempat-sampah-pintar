# Smart Trash Bin IoT (2g – 10g)

Sistem tempat sampah pintar berbasis **ESP32** untuk memilah botol plastik berdasarkan rentang berat **2g – 10g**, mendeteksi kapasitas penuh menggunakan sensor ultrasonik, serta menyediakan **dashboard monitoring & kontrol real-time** melalui **WebSocket** dan pencatatan riwayat ke **PostgreSQL**.

## Struktur Proyek

```text
smart_trash/
├── smart_trash.ino          # Firmware ESP32 (sensor, servo, LCD, buzzer, WebSocket server port 81)
└── dashboard/
    ├── index.php            # Dashboard monitoring live, kontrol servo manual, dan tabel riwayat
    ├── api_simpan.php       # Endpoint JSON POST untuk menyimpan log & mengembalikan statistik terbaru
    └── koneksi.php          # Konfigurasi koneksi PDO PostgreSQL
```

## Fitur Utama

- **Pemilahan Otomatis (2g – 10g):**
  - Berat **2g – 10g**: dianggap botol plastik valid (`DITERIMA`), servo membuka ke `180°` lalu kembali ke `90°` setelah sampah jatuh dan melakukan `tare()` otomatis.
  - Berat **> 10g**: ditolak (`DITOLAK_OVERLOAD`), servo tetap tertutup dan buzzer berbunyi.
- **Deteksi Kapasitas Penuh:** Jika jarak sensor ultrasonik `> 0` dan `<= 10 cm` (`PENUH`), servo tetap tertutup, buzzer berbunyi, dan alert tampil di dashboard.
- **Kontrol Real-Time via WebSocket (Port `81`):**
  - Ganti mode `MODE_AUTO` / `MODE_MANUAL`
  - Buka pintu (`BUKA` / `180°`) dan tutup pintu (`TUTUP` / `90°`) pada mode manual
  - Reset nol timbangan (`TARE`)
- **Logging PostgreSQL:** Menyimpan event penting (`DITERIMA`, `DITOLAK_OVERLOAD`, `PENUH`, `MANUAL`) ke tabel `log_sampah` dan menampilkan ringkasan harian serta 10 riwayat terbaru.

## Kebutuhan Hardware & Pinout ESP32

| Komponen | Pin ESP32 | Keterangan |
| --- | --- | --- |
| Load Cell + HX711 (`DT`, `SCK`) | `16`, `17` | Sensor berat (`KALIBRASI_BERAT = 420.0`) |
| Ultrasonik HC-SR04 (`TRIG`, `ECHO`) | `18`, `19` | Sensor jarak kapasitas tong |
| Motor Servo | `13` | Pintu tong (`90°` tutup, `180°` buka) |
| Buzzer | `14` | Indikator penuh / overload |
| LCD 16x2 I2C | I2C (`0x27`) | Tampilan status & IP ESP32 |

### Library Arduino yang Dibutuhkan
- `Wire` (bawaan)
- `WiFi` (bawaan ESP32)
- `LiquidCrystal_I2C`
- `HX711`
- `ESP32Servo`
- `WebSocketsServer` (arduinoWebSockets)

## Setup Database PostgreSQL

1. Pastikan PostgreSQL berjalan di `localhost:5432`.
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

3. Sesuaikan kredensial database di `dashboard/koneksi.php` (`$host`, `$port`, `$dbname`, `$user`, `$password`).

## Cara Menjalankan

1. **Firmware ESP32:**
   - Buka `smart_trash.ino` di **Arduino IDE**.
   - Sesuaikan `ssid` dan `password` WiFi pada baris 9–10.
   - Pilih board **ESP32 Dev Module** (`Tools` → `Board` → `esp32`) dan port `COM` ESP32 (`Tools` → `Port`), lalu klik **Upload**.
   - Catat alamat IP yang muncul di LCD atau Serial Monitor (`115200` baud).

2. **Dashboard Web (PHP):**
   - Pastikan ekstensi `pdo_pgsql` aktif di PHP (di `php.ini` XAMPP, aktifkan `extension=pdo_pgsql`, atau jalankan lewat flag `-d extension=pdo_pgsql`).
   - Jalankan server lokal dari root proyek:
     ```bash
     php -d extension=pdo_pgsql -S localhost:8000 -t dashboard
     ```
   - Buka `http://localhost:8000` di browser, masukkan IP ESP32, lalu klik **Hubungkan ESP32**.
