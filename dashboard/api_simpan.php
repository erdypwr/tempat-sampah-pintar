<?php
header('Content-Type: application/json');
require 'koneksi.php'; // Sambungkan ke PostgreSQL ($pdo)

// Baca body JSON yang dikirim dari fetch() di index.php
$data = json_decode(file_get_contents('php://input'), true);
$allowedAksi = ['DITERIMA', 'DITOLAK_OVERLOAD', 'PENUH', 'MANUAL'];

// Validasi kelengkapan field dan whitelist nilai aksi
if (!$data || !isset($data['jarak'], $data['berat'], $data['aksi']) || !in_array($data['aksi'], $allowedAksi, true)) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "Payload tidak valid"]);
    exit;
}

$jarak  = (int)$data['jarak'];
$berat  = (float)$data['berat'];
$aksi   = $data['aksi'];
$kapasitas = ($jarak > 0 && $jarak <= 10) ? 'PENUH' : 'TERSEDIA';
$butuh_servis = ($aksi === 'DITOLAK_OVERLOAD'); // Tandai butuh servis jika overload

// Peta keterangan otomatis berdasarkan jenis aksi
$keteranganMap = [
    'DITERIMA'         => 'Botol plastik valid masuk',
    'DITOLAK_OVERLOAD' => 'Beban > 10g (Cek sensor/benda asing)',
    'PENUH'            => 'Kapasitas penuh (<= 10 cm)',
    'MANUAL'           => 'Kontrol manual dari dashboard laptop',
];
$ket = $keteranganMap[$aksi];

// Simpan baris log baru ke tabel log_sampah menggunakan prepared statement
$sql = "INSERT INTO log_sampah (jarak_cm, berat_gram, status_kapasitas, status_aksi, butuh_servis, keterangan) 
        VALUES (:jarak, :berat, :kapasitas, :aksi, :servis, :ket)";
$stmt = $pdo->prepare($sql);
$stmt->bindValue(':jarak', $jarak, PDO::PARAM_INT);
$stmt->bindValue(':berat', $berat);
$stmt->bindValue(':kapasitas', $kapasitas, PDO::PARAM_STR);
$stmt->bindValue(':aksi', $aksi, PDO::PARAM_STR);
$stmt->bindValue(':servis', $butuh_servis, PDO::PARAM_BOOL);
$stmt->bindValue(':ket', $ket, PDO::PARAM_STR);
$stmt->execute();

// Ambil statistik terbaru hari ini untuk memperbarui kartu dashboard tanpa reload
$stat = $pdo->query("
    SELECT 
        COUNT(*) FILTER (WHERE status_aksi = 'DITERIMA') AS total_plastik,
        COUNT(*) FILTER (WHERE status_aksi = 'DITOLAK_OVERLOAD') AS total_overload
    FROM log_sampah 
    WHERE waktu >= CURRENT_DATE AND waktu < CURRENT_DATE + INTERVAL '1 day'
")->fetch(PDO::FETCH_ASSOC);

// Ambil 10 riwayat terbaru untuk memperbarui tabel di dashboard
$logs = $pdo->query("
    SELECT to_char(waktu, 'DD/MM/YYYY HH24:MI:SS') AS waktu_fmt, jarak_cm, berat_gram, status_aksi, keterangan
    FROM log_sampah ORDER BY id DESC LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);

echo json_encode(["status" => "ok", "stat" => $stat, "logs" => $logs]);
?>