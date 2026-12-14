<?php
require 'koneksi.php';

// Ambil statistik hari ini dari PostgreSQL
$stat = $pdo->query("
    SELECT 
        COUNT(*) FILTER (WHERE status_aksi = 'DITERIMA') AS total_plastik,
        COUNT(*) FILTER (WHERE status_aksi = 'DITOLAK_OVERLOAD') AS total_overload
    FROM log_sampah 
    WHERE waktu >= CURRENT_DATE AND waktu < CURRENT_DATE + INTERVAL '1 day'
")->fetch(PDO::FETCH_ASSOC);

// Ambil 10 riwayat terbaru
$logs = $pdo->query("SELECT * FROM log_sampah ORDER BY id DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Smart Trash Bin IoT — Monitoring & Kontrol</title>
    <style>
        * { box-sizing: border-box; font-family: 'Segoe UI', sans-serif; }
        body { background: #0f172a; color: #f8fafc; margin: 0; padding: 20px; }
        .container { max-width: 1100px; margin: auto; }
        .header { display: flex; justify-content: space-between; align-items: center; background: #1e293b; padding: 16px 24px; border-radius: 12px; margin-bottom: 18px; }
        .badge { padding: 6px 14px; border-radius: 20px; font-weight: bold; font-size: 13px; }
        .online { background: #065f46; color: #34d399; }
        .offline { background: #7f1d1d; color: #fca5a5; }
        .alert { padding: 15px 20px; border-radius: 10px; margin-bottom: 15px; font-weight: bold; display: none; }
        .alert-penuh { background: #dc2626; color: white; }
        .alert-servis { background: #d97706; color: white; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 16px; margin-bottom: 20px; }
        .card { background: #1e293b; padding: 20px; border-radius: 12px; border: 1px solid #334155; }
        .card h3 { margin: 0 0 8px 0; font-size: 14px; color: #94a3b8; }
        .card .val { font-size: 28px; font-weight: bold; color: #38bdf8; }
        .panel-kontrol { background: #1e293b; padding: 22px; border-radius: 12px; border: 1px solid #334155; margin-bottom: 20px; }
        .btn-group { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 14px; }
        button { padding: 16px 24px; font-size: 15px; font-weight: bold; border: none; border-radius: 10px; cursor: pointer; transition: 0.2s; }
        button:active { transform: scale(0.96); }
        .btn-mode { background: #6366f1; color: white; }
        .btn-buka { background: #10b981; color: white; }
        .btn-tutup { background: #ef4444; color: white; }
        .btn-tare { background: #475569; color: white; }
        table { width: 100%; border-collapse: collapse; background: #1e293b; border-radius: 12px; overflow: hidden; }
        th, td { padding: 12px 15px; text-align: left; border-bottom: 1px solid #334155; font-size: 14px; }
        th { background: #334155; color: #e2e8f0; }
        .ip-box { display: flex; gap: 8px; margin-top: 10px; }
        input { padding: 10px; border-radius: 8px; border: 1px solid #475569; background: #0f172a; color: white; }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <div>
            <h2 style="margin:0;">Smart Trash Bin IoT (2g – 10g)</h2>
            <div class="ip-box">
                <input type="text" id="ipEsp" value="192.168.43.120" placeholder="Masukkan IP ESP32">
                <button class="btn-mode" style="padding:8px 16px;" onclick="connectWS()">Hubungkan ESP32</button>
            </div>
        </div>
        <span id="statusKoneksi" class="badge offline">OFFLINE</span>
    </div>

    <!-- NOTIFIKASI OTOMATIS -->
    <div id="alertPenuh" class="alert alert-penuh">⚠️ PERINGATAN: Tempat Sampah PENUH (Jarak ≤ 10 cm)! Segera kosongkan wadah.</div>
    <div id="alertServis" class="alert alert-servis">🛠️ PERINGATAN SERVIS ALAT: Terdeteksi beban melebihi batas (> 10g) berulang kali! Periksa timbangan atau sampah tersangkut.</div>

    <!-- MONITORING LIVE -->
    <div class="grid">
        <div class="card">
            <h3>Berat Timbangan Live</h3>
            <div class="val"><span id="valBerat">0.0</span> g</div>
            <small id="statusTimbangan" style="color:#94a3b8;">Menunggu data...</small>
        </div>
        <div class="card">
            <h3>Jarak Kapasitas Tong</h3>
            <div class="val"><span id="valJarak">--</span> cm</div>
            <small id="statusTong" style="color:#94a3b8;">Batas penuh ≤ 10 cm</small>
        </div>
        <div class="card">
            <h3>Botol Plastik Diterima (Hari Ini)</h3>
            <div class="val" style="color:#34d399;" id="countPlastik"><?= $stat['total_plastik'] ?? 0 ?></div>
            <small style="color:#94a3b8;">Tersimpan di PostgreSQL</small>
        </div>
        <div class="card">
            <h3>Overload</h3>
            <div class="val" style="color:#fbbf24;" id="countOverload"><?= $stat['total_overload'] ?? 0 ?></div>
            <small style="color:#94a3b8;">Indikator pengecekan alat</small>
        </div>
    </div>

    <!-- PANEL KONTROL TOUCHSCREEN / MOUSE -->
    <div class="panel-kontrol">
        <h3 style="margin:0;">Panel Kontrol Pintu Servo (Real-Time WebSocket)</h3>
        <p style="margin:4px 0 0 0; font-size:13px; color:#94a3b8;">Mode saat ini: <strong id="textMode" style="color:#38bdf8;">OTOMATIS (Sensor)</strong></p>
        <div class="btn-group">
            <button class="btn-mode" onclick="toggleMode()">Ganti Mode (AUTO / MANUAL)</button>
            <button class="btn-buka" onclick="kirimPerintah('BUKA')">🔓 BUKA PINTU (180°)</button>
            <button class="btn-tutup" onclick="kirimPerintah('TUTUP')">🔒 TUTUP PINTU (90°)</button>
            <button class="btn-tare" onclick="kirimPerintah('TARE')">⚖️ RESET NOL (TARE)</button>
        </div>
    </div>

    <!-- TABEL RIWAYAT POSTGRESQL -->
    <h3>Riwayat Aktivitas & Log Servis (PostgreSQL)</h3>
    <table>
        <thead>
            <tr>
                <th>Waktu</th>
                <th>Jarak (cm)</th>
                <th>Berat (g)</th>
                <th>Status Aksi</th>
                <th>Keterangan</th>
            </tr>
        </thead>
        <tbody id="logBody">
            <?php foreach ($logs as $row): ?>
            <tr>
                <td><?= date('d/m/Y H:i:s', strtotime($row['waktu'])) ?></td>
                <td><?= $row['jarak_cm'] ?> cm</td>
                <td><?= $row['berat_gram'] ?> g</td>
                <td><strong><?= $row['status_aksi'] ?></strong></td>
                <td><?= htmlspecialchars($row['keterangan']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<script>
let ws;                  // Objek koneksi WebSocket aktif ke ESP32
let reconnectTimer = null; // Timer untuk mencoba sambung ulang otomatis
let isManual = false;    // Status mode ESP32 saat ini (otomatis/manual)
let lastLoggedAksi = ""; // Mencegah pencatatan aksi berulang ke database
let overloadCounter = 0; // Menghitung berapa kali overload terjadi berturut-turut

// Muat IP ESP32 terakhir yang tersimpan di browser lalu otomatis hubungkan
window.addEventListener('DOMContentLoaded', () => {
    const savedIp = localStorage.getItem('esp32_ip');
    if (savedIp) document.getElementById('ipEsp').value = savedIp;
    connectWS();
});

// Membuka koneksi WebSocket ke ESP32 di port 81
function connectWS() {
    const ip = document.getElementById('ipEsp').value.trim();
    if (!ip) return;
    localStorage.setItem('esp32_ip', ip); // Simpan IP agar tidak perlu ketik ulang

    // Bersihkan timer & koneksi lama sebelum membuat koneksi baru
    if (reconnectTimer) {
        clearTimeout(reconnectTimer);
        reconnectTimer = null;
    }
    if (ws) {
        ws.onopen = ws.onclose = ws.onerror = ws.onmessage = null;
        ws.close();
    }

    const badge = document.getElementById('statusKoneksi');
    badge.textContent = "MENGHUBUNGKAN...";
    badge.className = "badge offline";

    const socket = new WebSocket(`ws://${ip}:81`);
    ws = socket;

    // Saat koneksi WebSocket berhasil tersambung
    socket.onopen = () => {
        if (socket !== ws) return;
        badge.textContent = "ONLINE (TERHUBUNG)";
        badge.className = "badge online";
    };

    // Jika terjadi error jaringan, tutup socket agar memicu onclose (auto-reconnect)
    socket.onerror = () => {
        if (socket !== ws) return;
        socket.close();
    };

    // Jika koneksi putus, jadwalkan sambung ulang otomatis setiap 3 detik
    socket.onclose = () => {
        if (socket !== ws) return;
        badge.textContent = "OFFLINE (Mencoba ulang...)";
        badge.className = "badge offline";
        reconnectTimer = setTimeout(connectWS, 3000);
    };

    // Menerima data JSON real-time dari ESP32
    socket.onmessage = (event) => {
        if (socket !== ws) return;
        const data = JSON.parse(event.data);
        document.getElementById('valBerat').textContent = data.berat.toFixed(1);
        document.getElementById('valJarak').textContent = (data.jarak === 999) ? 'ERR' : data.jarak;
        isManual = data.manual;
        document.getElementById('textMode').textContent = isManual ? "MANUAL (Kontrol Laptop)" : "OTOMATIS (Sensor)";

        // Cek Alert Penuh
        document.getElementById('alertPenuh').style.display = (data.aksi === 'PENUH') ? 'block' : 'none';

        // Cek Alert Servis jika overload > 10g terjadi berulang (>= 2 kejadian berbeda)
        if (data.aksi === 'DITOLAK_OVERLOAD' && data.aksi !== lastLoggedAksi) {
            overloadCounter++;
            if (overloadCounter >= 2) {
                document.getElementById('alertServis').style.display = 'block';
            }
        } else if (data.aksi === 'DITERIMA') {
            overloadCounter = 0;
            document.getElementById('alertServis').style.display = 'none';
        }

        // Simpan ke PostgreSQL hanya saat terjadi event penting (tidak spam database)
        if (data.aksi !== 'STANDBY' && data.aksi !== 'MANUAL' && data.aksi !== lastLoggedAksi) {
            simpanKeDatabase(data.jarak, data.berat, data.aksi);
        }
        lastLoggedAksi = data.aksi;
    };
}

// Mengubah mode ESP32 antara OTOMATIS dan MANUAL
function toggleMode() {
    if (!ws || ws.readyState !== WebSocket.OPEN) return alert("Hubungkan IP ESP32 dulu!");
    ws.send(isManual ? "MODE_AUTO" : "MODE_MANUAL");
}

// Mengirim perintah kontrol servo/tare ke ESP32 melalui WebSocket
function kirimPerintah(cmd) {
    if (!ws || ws.readyState !== WebSocket.OPEN) return alert("Hubungkan IP ESP32 dulu!");
    if ((cmd === 'BUKA' || cmd === 'TUTUP') && !isManual) {
        alert("Ubah ke MODE MANUAL terlebih dahulu untuk menggerakkan pintu dari laptop!");
        return;
    }
    ws.send(cmd);
    if (cmd === 'TARE') {
        overloadCounter = 0;
        document.getElementById('alertServis').style.display = 'none';
    }
    if (cmd === 'BUKA' || cmd === 'TUTUP') {
        const jarakLive = parseInt(document.getElementById('valJarak').textContent, 10) || 0;
        const beratLive = parseFloat(document.getElementById('valBerat').textContent) || 0;
        simpanKeDatabase(jarakLive, beratLive, 'MANUAL');
    }
}

// Mengirim event ke api_simpan.php untuk disimpan ke PostgreSQL lalu memperbarui statistik & tabel
function simpanKeDatabase(jarak, berat, aksi) {
    fetch('api_simpan.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ jarak: jarak, berat: berat, aksi: aksi })
    })
    .then(res => res.ok ? res.json() : Promise.reject(res.status))
    .then(res => {
        if (res.status !== 'ok') return;
        if (res.stat) {
            document.getElementById('countPlastik').textContent = res.stat.total_plastik ?? 0;
            document.getElementById('countOverload').textContent = res.stat.total_overload ?? 0;
        }
        if (Array.isArray(res.logs)) {
            const tbody = document.getElementById('logBody');
            tbody.innerHTML = '';
            res.logs.forEach(row => {
                const tr = document.createElement('tr');
                const cells = [row.waktu_fmt, `${row.jarak_cm} cm`, `${row.berat_gram} g`, row.status_aksi, row.keterangan || ''];
                cells.forEach((val, idx) => {
                    const td = document.createElement('td');
                    if (idx === 3) {
                        const strong = document.createElement('strong');
                        strong.textContent = val;
                        td.appendChild(strong);
                    } else {
                        td.textContent = val;
                    }
                    tr.appendChild(td);
                });
                tbody.appendChild(tr);
            });
        }
    })
    .catch(err => console.error('Gagal menyimpan log:', err));
}
</script>
</body>
</html>