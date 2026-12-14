#include <Wire.h>              // Komunikasi I2C untuk LCD
#include <LiquidCrystal_I2C.h> // Library kontrol LCD 16x2 I2C
#include <HX711.h>             // Library sensor berat Load Cell HX711
#include <ESP32Servo.h>        // Library motor servo khusus ESP32
#include <WiFi.h>              // Library koneksi Wi-Fi ESP32
#include <WebSocketsServer.h>  // Library server WebSocket (komunikasi real-time dengan web)

// --- PENGATURAN WIFI (GANTI SESUAI HOTSPOT HP KAMU) ---
const char* ssid     = "nama hotspot"; // Nama Wi-Fi (wajib 2.4 GHz)
const char* password = "password";  // Password Wi-Fi

// --- PENGATURAN UTAMA ALAT ---
const float KALIBRASI_BERAT = 420.0; // Faktor kalibrasi load cell (sesuaikan saat kalibrasi)
const float BATAS_MINIMAL   = 2.0;   // Berat minimum botol plastik valid (gram)
const float BATAS_MAKSIMAL  = 10.0;  // Berat maksimum botol plastik; di atas ini ditolak
const int   JARAK_PENUH     = 10;    // Batas jarak ultrasonik dianggap tong penuh (cm)
const int   SUDUT_DIAM      = 90;    // Posisi sudut servo saat pintu tertutup
const int   SUDUT_BUANG     = 180;   // Posisi sudut servo saat pintu terbuka

// --- DEFINISI PIN GPIO ESP32 ---
#define PIN_HX_DT   16 // Pin Data (DT) modul HX711
#define PIN_HX_SCK  17 // Pin Clock (SCK) modul HX711
#define PIN_TRIG    18 // Pin Trigger sensor ultrasonik HC-SR04
#define PIN_ECHO    19 // Pin Echo sensor ultrasonik HC-SR04
#define PIN_SERVO   13 // Pin sinyal PWM motor servo
#define PIN_BUZZER  14 // Pin buzzer indikator penuh / overload

// Inisialisasi objek perangkat keras & server
LiquidCrystal_I2C lcd(0x27, 16, 2); // Alamat I2C LCD 0x27, ukuran 16 kolom x 2 baris
HX711 scale;                        // Objek timbangan HX711
Servo myServo;                      // Objek motor servo
WebSocketsServer webSocket = WebSocketsServer(81); // WebSocket server di port 81

// Variabel kontrol status & timer non-blocking
bool modeManual = false;            // false = mode sensor otomatis, true = dikontrol dari web
unsigned long lastSendWS = 0;       // Waktu terakhir kirim data ke WebSocket
unsigned long lastPrintSerial = 0;  // Waktu terakhir cetak ke Serial Monitor
unsigned long lastWifiCheck = 0;    // Timer jeda percobaan reconnect Wi-Fi
String lastLcdState = "";           // Menyimpan status LCD terakhir agar tidak berkedip
int penuhCounter = 0;               // Penghitung pembacaan penuh berturut-turut (anti-noise)

// Mengupdate tampilan LCD hanya ketika status berubah agar layar tidak berkedip
void updateLcd(const String& state, const char* baris1, const char* baris2) {
  if (lastLcdState == state) return;
  lcd.setCursor(0, 0); lcd.print(baris1);
  lcd.setCursor(0, 1); lcd.print(baris2);
  lastLcdState = state;
}

// Callback yang dipanggil otomatis saat ada pesan masuk dari Web Dashboard via WebSocket
void webSocketEvent(uint8_t num, WStype_t type, uint8_t * payload, size_t length) {
  if (type == WStype_TEXT) {
    String cmd = String((char*)payload); // Ubah payload byte menjadi String perintah
    Serial.println(">>> [WEB COMMAND]: " + cmd);

    if (cmd == "MODE_AUTO") {
      modeManual = false;
      myServo.write(SUDUT_DIAM); // Pastikan pintu menutup saat kembali ke mode otomatis
      tampilStandby();
    } 
    else if (cmd == "MODE_MANUAL") {
      modeManual = true;
      digitalWrite(PIN_BUZZER, LOW); // Matikan buzzer saat masuk mode manual
      updateLcd("MANUAL_INIT", "MODE MANUAL WEB ", "Kontrol Aktif   ");
    } 
    else if (cmd == "BUKA" && modeManual) {
      myServo.write(SUDUT_BUANG); // Buka pintu servo (hanya berlaku di mode manual)
      updateLcd("MANUAL_BUKA", "MODE MANUAL WEB ", "Pintu: TERBUKA  ");
    } 
    else if (cmd == "TUTUP" && modeManual) {
      myServo.write(SUDUT_DIAM); // Tutup pintu servo (hanya berlaku di mode manual)
      updateLcd("MANUAL_TUTUP", "MODE MANUAL WEB ", "Pintu: TERTUTUP ");
    } 
    else if (cmd == "TARE") {
      scale.tare(3); // Reset angka timbangan menjadi 0 gram (3 sampel agar responsif)
      Serial.println(">>> [TIMBANGAN]: Berhasil di-Tare (Nol) dari Web!");
    }
  }
}

void setup() {
  Serial.begin(115200);
  delay(500);
  Serial.println("\n==========================================");
  Serial.println("   MULAI SISTEM SMART TRASH BIN ESP32");
  Serial.println("==========================================");

  pinMode(PIN_BUZZER, OUTPUT);
  digitalWrite(PIN_BUZZER, LOW);
  pinMode(PIN_TRIG, OUTPUT);
  pinMode(PIN_ECHO, INPUT);

  lcd.init();
  lcd.backlight();
  lcd.setCursor(0, 0); lcd.print("Konek WiFi...");

  WiFi.setAutoReconnect(true);
  WiFi.persistent(true);
  WiFi.begin(ssid, password);
  Serial.print("Menghubungkan ke WiFi: ");
  Serial.println(ssid);
  unsigned long mulaiWifi = millis();
  // Tunggu koneksi Wi-Fi maksimal 10 detik agar mode otomatis tetap bisa jalan jika Wi-Fi mati
  while (WiFi.status() != WL_CONNECTED && (millis() - mulaiWifi < 10000)) {
    delay(500);
    Serial.print(".");
  }

  if (WiFi.status() == WL_CONNECTED) {
    Serial.println("\nWiFi Terhubung!");
    Serial.print("ALAMAT IP ESP32: ");
    Serial.println(WiFi.localIP());

    lcd.clear();
    lcd.setCursor(0, 0); lcd.print("IP ESP32:");
    lcd.setCursor(0, 1); lcd.print(WiFi.localIP());
    delay(2500);
  } else {
    Serial.println("\n[INFO] WiFi belum terhubung, lanjut mode otomatis offline.");
    lcd.clear();
    lcd.setCursor(0, 0); lcd.print("Mode Offline    ");
    lcd.setCursor(0, 1); lcd.print("WiFi Retry...   ");
    delay(1500);
  }

  webSocket.begin();
  webSocket.onEvent(webSocketEvent);

  myServo.attach(PIN_SERVO);
  myServo.write(SUDUT_DIAM);

  // Cek kesehatan modul HX711 saat startup
  scale.begin(PIN_HX_DT, PIN_HX_SCK);
  delay(500);
  if (scale.is_ready()) {
    Serial.println("[OK] Modul HX711 terdeteksi & siap!");
  } else {
    Serial.println("[WARNING] Modul HX711 TIDAK TERDETEKSI! Cek kabel DT(D16), SCK(D17), VCC, GND.");
  }

  scale.set_scale(KALIBRASI_BERAT);
  delay(1000);
  scale.tare();
  Serial.println("[OK] Kalibrasi Nol (Tare) selesai.\n");

  lcd.clear();
  tampilStandby();
}

// Menunggu selama `ms` milidetik sambil tetap melayani WebSocket agar koneksi web tidak putus
void tungguDenganWS(unsigned long ms) {
  unsigned long mulai = millis();
  while (millis() - mulai < ms) {
    webSocket.loop();
    delay(10);
  }
}

void loop() {
  // Jika Wi-Fi terputus, coba sambungkan ulang tiap 10 detik agar tidak mengganggu proses koneksi
  if (WiFi.status() != WL_CONNECTED && (millis() - lastWifiCheck >= 10000)) {
    WiFi.reconnect();
    lastWifiCheck = millis();
  }
  webSocket.loop(); // Proses pesan masuk/keluar WebSocket

  long jarak = bacaJarakCM();       // Baca jarak isi tong (cm)
  float berat = bacaBeratGram(1);   // Baca 1 sampel berat agar loop tetap cepat
  String statusAksi = "STANDBY";

  // Jika sedang Mode Manual dari Web, lewati logika sensor otomatis
  if (modeManual) {
    kirimDataLive(jarak, berat, "MANUAL");
    cetakSerialMonitor(jarak, berat, "MANUAL");
    tungguDenganWS(50);
    return;
  }

  // Jika ada benda >= 2g, tunggu sebentar lalu baca ulang 3 sampel agar lebih akurat
  if (berat >= BATAS_MINIMAL) {
    tungguDenganWS(200);
    berat = bacaBeratGram(3);
  }

  // Filter anti-noise: wajib terbaca <= 10 cm sebanyak 3 kali berturut-turut baru dianggap penuh
  if (jarak > 0 && jarak <= JARAK_PENUH) {
    if (penuhCounter < 3) penuhCounter++;
  } else {
    penuhCounter = 0;
  }

  bool kondisiPenuh = (penuhCounter >= 3);
  bool bukanPlastik = (berat > BATAS_MAKSIMAL);

  // Kondisi 1: Tong penuh atau berat melebihi 10g -> tolak & bunyikan buzzer
  if (kondisiPenuh || bukanPlastik) {
    myServo.write(SUDUT_DIAM);
    if (kondisiPenuh) {
      statusAksi = "PENUH";
      updateLcd("PENUH", "Tempat Sampah   ", "PENUH!          ");
    } else {
      statusAksi = "DITOLAK_OVERLOAD";
      updateLcd("OVERLOAD", "Bukan Plastik!  ", "Melebihi Batas! ");
    }
    kirimDataLive(jarak, berat, statusAksi);
    cetakSerialMonitor(jarak, berat, statusAksi);
    digitalWrite(PIN_BUZZER, HIGH); tungguDenganWS(150);
    digitalWrite(PIN_BUZZER, LOW);  tungguDenganWS(150);
  } 
  // Kondisi 2: Tong masih tersedia & berat <= 10g
  else {
    digitalWrite(PIN_BUZZER, LOW);
    // Jika berat berada di rentang botol plastik (2g - 10g), buka pintu servo
    if (berat >= BATAS_MINIMAL && berat <= BATAS_MAKSIMAL) {
      statusAksi = "DITERIMA";
      kirimDataLive(jarak, berat, statusAksi);
      cetakSerialMonitor(jarak, berat, statusAksi);

      updateLcd("DITERIMA", "Botol Plastik OK", "Terimakasih :)  ");

      myServo.write(SUDUT_BUANG); // Buka pintu ke 180 derajat
      tungguDenganWS(1000);
      // Tunggu sampai botol jatuh (berat <= 1.2g) dengan batas maksimal 6 detik agar tidak nyangkut
      unsigned long mulaiBuang = millis();
      while (bacaBeratGram(1) > 1.2 && (millis() - mulaiBuang < 6000)) {
        webSocket.loop();
        cetakSerialMonitor(bacaJarakCM(), bacaBeratGram(1), "MENUNGGU_JATUH");
        tungguDenganWS(120);
      }
      tungguDenganWS(500);
      myServo.write(SUDUT_DIAM); // Tutup kembali pintu ke 90 derajat
      tungguDenganWS(800);
      // Hanya tare jika timbangan benar-benar kosong agar barang baru tidak ter-nol-kan
      if (bacaBeratGram(2) < 1.2) {
        scale.tare();
      }
      tampilStandby();
    } else {
      // Tidak ada barang (< 2g): tampilkan standby & kirim data berkala ke web
      tampilStandby();
      kirimDataLive(jarak, berat, "STANDBY");
      cetakSerialMonitor(jarak, berat, "STANDBY");
    }
  }
  tungguDenganWS(50);
}

// --- FUNGSI PANTAU DI SERIAL MONITOR (SAMA PERSIS DENGAN DATA WEB) ---
void cetakSerialMonitor(long jarak, float berat, String status) {
  if (millis() - lastPrintSerial >= 400) { // Cetak tiap 0.4 detik agar rapi dibaca
    Serial.print("Jarak: ");
    if (jarak == 999) {
      Serial.print("ERR (Cek Kabel TRIG/ECHO)");
    } else {
      Serial.print(jarak);
      Serial.print(" cm");
    }

    Serial.print("  |  Berat: ");
    Serial.print(berat, 1);
    Serial.print(" g");

    Serial.print("  |  Status: ");
    Serial.println(status);
    lastPrintSerial = millis();
  }
}

// Mengirim data sensor & status dalam format JSON ke semua client web via WebSocket
void kirimDataLive(long jarak, float berat, String aksi) {
  // Kirim setiap 300ms saat STANDBY, atau langsung kirim jika ada event penting
  if (millis() - lastSendWS > 300 || aksi != "STANDBY") {
    String json = "{\"jarak\":" + String(jarak) + 
                  ",\"berat\":" + String(berat, 1) + 
                  ",\"aksi\":\"" + aksi + 
                  "\",\"manual\":" + (modeManual ? "true" : "false") + "}";
    webSocket.broadcastTXT(json);
    lastSendWS = millis();
  }
}

// Menampilkan pesan standby di LCD
void tampilStandby() {
  updateLcd("STANDBY", "Buang Sampah    ", "Plastik (2-10g) ");
}

// Mengukur jarak permukaan sampah (cm) menggunakan sensor ultrasonik HC-SR04
long bacaJarakCM() {
  digitalWrite(PIN_TRIG, LOW); delayMicroseconds(2);
  digitalWrite(PIN_TRIG, HIGH); delayMicroseconds(10); // Pulsa trigger 10 mikrodetik
  digitalWrite(PIN_TRIG, LOW);
  long durasi = pulseIn(PIN_ECHO, HIGH, 30000); // Timeout 30ms (~5 meter)
  if (durasi == 0) return 999; // 999 menandakan sensor tidak menerima pantulan
  return durasi * 0.034 / 2;   // Rumus jarak: (waktu * kecepatan suara 0.034 cm/us) / 2
}

// Membaca berat dalam satuan gram dari modul HX711
float bacaBeratGram(int samples) {
  if (scale.wait_ready_timeout(150)) { // Tunggu hingga HX711 siap (maks 150ms)
    float val = scale.get_units(samples);
    if (val < 0.8) return 0; // Abaikan noise kecil di bawah 0.8 gram
    return val;
  }
  return 0;
}