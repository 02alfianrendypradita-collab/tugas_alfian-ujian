
<?php
require_once "../config/koneksi.php";
require_once "../config/auth_check.php";

cekRole('pelanggan');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function tanggal($value) {
    if (empty($value)) return '-';
    return date('d-m-Y', strtotime($value));
}

$userId = (int)$_SESSION['user_id'];
$namaUser = $_SESSION['nama'] ?? 'Pelanggan';

// ==========================================
// AMBIL PEMINJAMAN YANG SUDAH DISETUJUI
// ==========================================
$sql = "
    SELECT
        p.id AS peminjaman_id,
        p.kode_peminjaman,
        p.tanggal_pinjam,
        p.tanggal_kembali,
        p.status,
        p.keperluan,
        petugas.nama AS nama_petugas,
        dp.id AS detail_id,
        dp.jumlah,
        dp.kondisi_pinjam,
        b.kode_barang,
        b.nama_barang,
        b.lokasi,
        k.nama_kategori
    FROM peminjaman p
    INNER JOIN detail_peminjaman dp
        ON dp.peminjaman_id = p.id
    INNER JOIN barang b
        ON b.id = dp.barang_id
    LEFT JOIN kategori k
        ON k.id = b.kategori_id
    LEFT JOIN users petugas
        ON petugas.id = p.petugas_id
    WHERE p.user_id = ?
      AND p.status IN (
          'disetujui',
          'dipinjam',
          'menunggu_pengembalian',
          'selesai'
      )
    ORDER BY p.created_at DESC, dp.id ASC
";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $userId);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

$dataBarcode = [];

while ($row = mysqli_fetch_assoc($result)) {
    $dataBarcode[] = $row;
}

mysqli_stmt_close($stmt);

// ==========================================
// KELOMPOKKAN BERDASARKAN PEMINJAMAN
// ==========================================
$kelompok = [];

foreach ($dataBarcode as $row) {
    $id = (int)$row['peminjaman_id'];

    if (!isset($kelompok[$id])) {
        $kelompok[$id] = [
            'kode_peminjaman' => $row['kode_peminjaman'],
            'tanggal_pinjam' => $row['tanggal_pinjam'],
            'tanggal_kembali' => $row['tanggal_kembali'],
            'status' => $row['status'],
            'nama_petugas' => $row['nama_petugas'],
            'barang' => []
        ];
    }

    $kelompok[$id]['barang'][] = $row;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Barcode Peminjaman | LabLoan</title>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>

<style>
:root {
    --red: #dc2626;
    --dark-red: #991b1b;
    --bg: #fff7f7;
    --text: #263238;
    --muted: #87939b;
    --border: #eceff1;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'DM Sans', sans-serif;
    background: var(--bg);
    color: var(--text);
}

.sidebar {
    width: 250px;
    height: 100vh;
    position: fixed;
    left: 0;
    top: 0;
    background: white;
    padding: 25px 17px;
    border-right: 1px solid #f0e6e6;
}

.logo {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 0 10px 25px;
    border-bottom: 1px solid var(--border);
}

.logo-icon {
    width: 43px;
    height: 43px;
    border-radius: 13px;
    background: var(--red);
    color: white;
    display: grid;
    place-items: center;
    font-size: 21px;
}

.logo h2 {
    font-size: 19px;
    font-weight: 800;
}

.logo small {
    font-size: 10px;
    color: var(--muted);
}

.menu-title {
    font-size: 10px;
    color: #a0a9ae;
    font-weight: 800;
    letter-spacing: 1.4px;
    padding: 25px 12px 12px;
}

.menu a {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 13px;
    margin-bottom: 5px;
    text-decoration: none;
    color: #65727a;
    font-size: 13px;
    font-weight: 600;
    border-radius: 11px;
    transition: .25s;
}

.menu a:hover,
.menu a.active {
    background: #fff0f0;
    color: var(--red);
    transform: translateX(3px);
}

.menu a.logout {
    color: var(--red);
    margin-top: 20px;
}

.main {
    margin-left: 250px;
    padding: 30px;
    min-height: 100vh;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 25px;
}

.topbar h1 {
    font-size: 25px;
    font-weight: 800;
}

.topbar p {
    color: var(--muted);
    font-size: 13px;
    margin-top: 5px;
}

.profile {
    background: white;
    border-radius: 12px;
    padding: 9px 14px;
    display: flex;
    align-items: center;
    gap: 10px;
}

.avatar {
    width: 37px;
    height: 37px;
    display: grid;
    place-items: center;
    background: #fee2e2;
    color: var(--red);
    border-radius: 50%;
    font-weight: 800;
}

.profile strong {
    font-size: 12px;
}

.profile small {
    display: block;
    font-size: 10px;
    color: var(--muted);
}

.banner {
    padding: 25px 27px;
    border-radius: 17px;
    background: linear-gradient(120deg, #991b1b, #ef4444);
    color: white;
    margin-bottom: 23px;
    animation: muncul .5s ease;
}

.banner h2 {
    font-size: 20px;
    margin-bottom: 7px;
}

.banner p {
    font-size: 12px;
    line-height: 1.7;
    color: #ffe3e3;
}

.info-box {
    background: #fff8e9;
    border: 1px solid #f5e5bd;
    color: #94600b;
    padding: 14px 16px;
    border-radius: 11px;
    font-size: 12px;
    line-height: 1.7;
    margin-bottom: 22px;
}

.loan-section {
    background: white;
    border-radius: 16px;
    padding: 22px;
    margin-bottom: 22px;
    box-shadow: 0 5px 20px rgba(0,0,0,.025);
    animation: muncul .5s ease;
}

.loan-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    border-bottom: 1px solid var(--border);
    padding-bottom: 16px;
    margin-bottom: 18px;
}

.loan-header h2 {
    font-size: 16px;
    color: var(--red);
}

.loan-header p {
    font-size: 11px;
    color: var(--muted);
    margin-top: 5px;
}

.status {
    background: #e0f2ee;
    color: #17635f;
    padding: 7px 11px;
    border-radius: 30px;
    font-size: 10px;
    font-weight: 800;
    white-space: nowrap;
}

.barcode-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 15px;
}

.barcode-card {
    border: 1px solid var(--border);
    border-radius: 13px;
    padding: 17px;
    text-align: center;
    transition: .25s;
    break-inside: avoid;
}

.barcode-card:hover {
    border-color: #f5b4b4;
    transform: translateY(-3px);
    box-shadow: 0 7px 20px rgba(220,38,38,.05);
}

.item-name {
    font-size: 14px;
    font-weight: 800;
    margin-bottom: 5px;
}

.item-category {
    font-size: 11px;
    color: var(--muted);
}

.barcode-image {
    width: 100%;
    max-width: 310px;
    height: 95px;
    margin: 15px auto 7px;
}

.barcode-code {
    font-size: 13px;
    font-weight: 800;
    letter-spacing: 1px;
    color: var(--red);
}

.item-info {
    font-size: 11px;
    color: var(--muted);
    line-height: 1.8;
    margin-top: 8px;
}

.empty {
    background: white;
    border-radius: 16px;
    padding: 55px 15px;
    text-align: center;
}

.empty-icon {
    font-size: 43px;
    margin-bottom: 12px;
}

.empty h3 {
    font-size: 16px;
    margin-bottom: 7px;
}

.empty p {
    font-size: 12px;
    color: var(--muted);
    line-height: 1.7;
}

.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    border: none;
    text-decoration: none;
    padding: 11px 15px;
    border-radius: 9px;
    font-family: inherit;
    font-size: 11px;
    font-weight: 800;
    cursor: pointer;
    transition: .2s;
}

.btn-red {
    background: var(--red);
    color: white;
}

.btn-red:hover {
    background: var(--dark-red);
    transform: translateY(-2px);
}

.btn-light {
    background: #f1f3f5;
    color: #475569;
}

.loan-actions {
    display: flex;
    justify-content: flex-end;
    margin-top: 16px;
}

.footer {
    text-align: center;
    padding: 25px;
    font-size: 10px;
    color: #a0a9ae;
}

@keyframes muncul {
    from { opacity: 0; transform: translateY(12px); }
    to { opacity: 1; transform: translateY(0); }
}

@media(max-width: 850px) {
    .barcode-grid {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 700px) {
    .sidebar {
        position: relative;
        width: 100%;
        height: auto;
        padding: 15px;
    }

    .logo { padding-bottom: 14px; }
    .menu-title { padding-top: 15px; }

    .menu {
        display: flex;
        overflow-x: auto;
        gap: 5px;
    }

    .menu a {
        white-space: nowrap;
        margin: 0;
        padding: 10px;
    }

    .main {
        margin-left: 0;
        padding: 17px;
    }

    .topbar h1 { font-size: 21px; }
    .profile { padding: 7px; }
    .profile small { display: none; }

    .loan-header {
        align-items: flex-start;
        flex-direction: column;
    }
}

@media print {
    body { background: white; }

    .sidebar,
    .topbar,
    .banner,
    .info-box,
    .footer,
    .no-print {
        display: none !important;
    }

    .main {
        margin: 0;
        padding: 0;
    }

    .loan-section {
        box-shadow: none;
        border: 1px solid #ddd;
        margin-bottom: 15px;
    }

    .barcode-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .barcode-card {
        border: 1px solid #ccc;
    }

    @page {
        size: A4;
        margin: 12mm;
    }
}
</style>
</head>

<body>

<aside class="sidebar">

    <div class="logo">
        <div class="logo-icon">📦</div>
        <div>
            <h2>LabLoan</h2>
            <small>Laboratory Management</small>
        </div>
    </div>

    <div class="menu-title">MENU PELANGGAN</div>

    <nav class="menu">
        <a href="dashboard.php"><span>▦</span> Dashboard</a>
        <a href="daftar_barang.php"><span>📦</span> Daftar Barang</a>
        <a href="riwayat.php"><span>📋</span> Riwayat Peminjaman</a>
        <a href="nota.php"><span>🧾</span> Nota Peminjaman</a>
        <a href="barcode_peminjaman.php" class="active">
            <span>▤</span> Barcode Peminjaman
        </a>
        <a href="profil.php"><span>👤</span> Profil Saya</a>
        <a href="../auth/logout.php" class="logout"
           onclick="return confirm('Yakin ingin logout?')">
            <span>↪</span> Logout
        </a>
    </nav>

</aside>

<main class="main">

    <div class="topbar">
        <div>
            <h1>Barcode Peminjaman</h1>
            <p>Barcode barang yang telah disetujui oleh petugas.</p>
        </div>

        <div class="profile">
            <div class="avatar">
                <?= e(strtoupper(substr($namaUser, 0, 1))) ?>
            </div>
            <div>
                <strong><?= e($namaUser) ?></strong>
                <small>Pelanggan</small>
            </div>
        </div>
    </div>

    <section class="banner">
        <h2>▤ Barcode Barang Saya</h2>
        <p>
            Setiap barang yang sudah disetujui oleh petugas akan
            memiliki barcode yang dapat kamu tunjukkan saat
            pengambilan atau pemeriksaan barang.
        </p>
    </section>

    <div class="info-box">
        <strong>Informasi:</strong>
        Barcode dibuat berdasarkan kode barang resmi di database
        LabLoan. Tunjukkan barcode kepada petugas ketika diperlukan.
        Barcode hanya tersedia untuk peminjaman yang telah disetujui.
    </div>

    <?php if (count($kelompok) > 0): ?>

        <?php foreach ($kelompok as $loan): ?>

            <section class="loan-section">

                <div class="loan-header">
                    <div>
                        <h2>🧾 <?= e($loan['kode_peminjaman']) ?></h2>

                        <p>
                            Tanggal pinjam:
                            <?= tanggal($loan['tanggal_pinjam']) ?>
                            &nbsp; | &nbsp;
                            Rencana kembali:
                            <?= tanggal($loan['tanggal_kembali']) ?>
                        </p>

                        <p>
                            Petugas:
                            <?= e($loan['nama_petugas'] ?: 'Petugas LabLoan') ?>
                        </p>
                    </div>

                    <span class="status">
                        <?= e(ucwords(str_replace('_', ' ', $loan['status']))) ?>
                    </span>
                </div>

                <div class="barcode-grid">

                    <?php foreach ($loan['barang'] as $item): ?>

                        <div class="barcode-card">

                            <div class="item-name">
                                <?= e($item['nama_barang']) ?>
                            </div>

                            <div class="item-category">
                                <?= e($item['nama_kategori'] ?: 'Tanpa kategori') ?>
                            </div>

                            <svg
                                class="barcode-image"
                                data-barcode="<?= e($item['kode_barang']) ?>"
                            ></svg>

                            <div class="barcode-code">
                                <?= e($item['kode_barang']) ?>
                            </div>

                            <div class="item-info">
                                Jumlah dipinjam:
                                <strong><?= (int)$item['jumlah'] ?> unit</strong>
                                <br>

                                Lokasi:
                                <?= e($item['lokasi'] ?: '-') ?>
                                <br>

                                Kondisi saat pinjam:
                                <?= e($item['kondisi_pinjam'] ?: '-') ?>
                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            </section>

        <?php endforeach; ?>

        <div class="loan-actions no-print">
            <button onclick="window.print()" class="btn btn-red">
                🖨 Cetak Semua Barcode
            </button>
        </div>

    <?php else: ?>

        <section class="empty">
            <div class="empty-icon">▤</div>
            <h3>Belum Ada Barcode</h3>
            <p>
                Barcode barang akan muncul setelah permintaan
                peminjaman kamu disetujui oleh petugas.
                <br>
                Silakan periksa kembali setelah petugas menyetujui
                permintaan peminjaman.
            </p>
            <br>
            <a href="riwayat.php" class="btn btn-red">
                Lihat Riwayat Peminjaman
            </a>
        </section>

    <?php endif; ?>

    <div class="footer">
        © <?= date('Y') ?> LabLoan — Laboratory Equipment Management System
    </div>

</main>

<script>
document.addEventListener("DOMContentLoaded", function () {
    if (typeof JsBarcode === "undefined") {
        alert("Library barcode gagal dimuat. Periksa koneksi internet.");
        return;
    }

    document.querySelectorAll("[data-barcode]").forEach(function (svg) {
        const kode = svg.getAttribute("data-barcode");

        try {
            JsBarcode(svg, kode, {
                format: "CODE128",
                width: 2,
                height: 65,
                displayValue: false,
                margin: 5,
                background: "#ffffff",
                lineColor: "#111111"
            });
        } catch (error) {
            svg.outerHTML =
                '<p style="color:red;font-size:11px;">Barcode tidak dapat dibuat.</p>';
        }
    });
});
</script>

</body>
</html>
