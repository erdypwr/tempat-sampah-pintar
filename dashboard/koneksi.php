<?php
// Pengaturan koneksi ke database PostgreSQL lokal
$host = "localhost";
$port = "5432";
$dbname = "db_smart_trash";
$user = "postgres";
$password = "Kholis7098"; // Ganti sesuai password PostgreSQL kamu

try {
    // Buat objek PDO untuk koneksi PostgreSQL
    $pdo = new PDO("pgsql:host=$host;port=$port;dbname=$dbname", $user, $password);
    // Lempar exception jika terjadi error SQL
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    http_response_code(500);
    // Jika dipanggil dari endpoint API, kembalikan respons JSON agar frontend tidak rusak
    if (strpos($_SERVER['SCRIPT_NAME'] ?? '', 'api_') !== false) {
        header('Content-Type: application/json');
        echo json_encode(["status" => "error", "message" => "Koneksi database gagal"]);
        exit;
    }
    die("Koneksi PostgreSQL gagal: periksa layanan database.");
}
?>