
<?php
require_once "../config/koneksi.php";
require_once "../config/auth_check.php";

cekRole('petugas');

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

// ==========================================
// FILTER LAPORAN
// ==========================================
$tanggalMulai = $_GET['mulai'] ?? '';
$tanggalAkhir = $_GET['akhir'] ?? '';
$statusFilter = $_GET['status'] ?? '';

$statusValid = [
    '',
    'menunggu',
    'disetujui',
    'ditolak',
    'dipinjam',
    'menunggu_pengembalian',
    'selesai'
];

if (!in_array($statusFilter, $statusValid, true)) {
    $statusFilter = '';
}

if ($tanggalMulai !== '' &&
    !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggalMulai)) {
    $tanggalMulai = '';
}

if ($tanggalAkhir !== '' &&
    !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggalAkhir)) {
    $tanggalAkhir = '';
}

if ($tanggalMulai !== '' && $tanggalAkhir !== '' &&
    $tanggalMulai > $tanggalAkhir) {
    $tanggalAkhir = '';
}

// ==========================================
// STATISTIK KESELURUHAN
// ==========================================
function hitung($conn, $sql) {
    $result = mysqli_query($conn, $sql);

    if (!$result) return 0;

    $data = mysqli_fetch_assoc($result);
    return (int)($data['total'] ?? 0);
}

$totalSemua = hitung(
    $conn,
    "SELECT COUNT(*) AS total FROM peminjaman"
);

$totalMenunggu = hitung(
    $conn,
    "SELECT COUNT(*) AS total FROM peminjaman WHERE status='menunggu'"
);

$totalDipinjam = hitung(
    $conn,
    "SELECT COUNT(*) AS total FROM peminjaman
     WHERE status IN ('disetujui','dipinjam','menunggu_pengembalian')"
);

$totalSelesai = hitung(
    $conn,
    "SELECT COUNT(*) AS total FROM peminjaman WHERE status='selesai'"
);

// ==========================================
// QUERY LAPORAN
// ==========================================
$sql = "
    SELECT
        p.id,
        p.kode_peminjaman,
        p.tanggal_pinjam,
        p.tanggal_kembali,
        p.tanggal_pengembalian,
        p.status,
        p.keperluan,
        u.nama AS nama_peminjam,
        petugas.nama AS nama_petugas,
        (
            SELECT COALESCE(SUM(dp.jumlah), 0)
            FROM detail_peminjaman dp
            WHERE dp.peminjaman_id = p.id
        ) AS total_barang
    FROM peminjaman p
    INNER JOIN users u ON p.user_id = u.id
    LEFT JOIN users petugas ON p.petugas_id = petugas.id
    WHERE 1=1
";

$types = '';
$params = [];

if ($tanggalMulai !== '') {
    $sql .= " AND DATE(p.created_at) >= ?";
    $types .= 's';
    $params[] = $tanggalMulai;
}

if ($tanggalAkhir !== '') {
    $sql .= " AND DATE(p.created_at) <= ?";
    $types .= 's';
    $params[] = $tanggalAkhir;
}

if ($statusFilter !== '') {
    $sql .= " AND p.status = ?";
    $types .= 's';
    $params[] = $statusFilter;
}

$sql .= " ORDER BY p.created_at DESC";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    die("Gagal menyiapkan laporan: " . e(mysqli_error($conn)));
}

if ($types !== '') {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$laporan = [];

while ($row = mysqli_fetch_assoc($result)) {
    $laporan[] = $row;
}

mysqli_stmt_close($stmt);

// ==========================================
// TOTAL DATA HASIL FILTER
// ==========================================
$totalHasil = count($laporan);

$totalBarang = 0;
foreach ($laporan as $data) {
    $totalBarang += (int)$data['total_barang'];
}

$namaPetugas = $_SESSION['nama'] ?? 'Petugas';
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Laporan Petugas | LabLoan</title>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
:root {
    --primary: #17635f;
    --dark: #123f46;
    --green: #287b78;
    --bg: #f3f6f8;
    --text: #243746;
    --muted: #81909b;
    --border: #e7edf0;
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
    width: 255px;
    height: 100vh;
    background: var(--dark);
    position: fixed;
    top: 0;
    left: 0;
    padding: 27px 18px;
    color: white;
    z-index: 10;
}

.logo {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 0 10px 30px;
    border-bottom: 1px solid rgba(255,255,255,.12);
}

.logo-icon {
    width: 43px;
    height: 43px;
    background: var(--green);
    border-radius: 13px;
    display: grid;
    place-items: center;
    font-size: 22px;
}

.logo h2 {
    font-size: 20px;
    font-weight: 800;
}

.logo small {
    color: #a7c7c5;
    font-size: 11px;
}

.menu-title {
    color: #8fb3b1;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 1.5px;
    padding: 27px 12px 12px;
}

.menu a {
    display: flex;
    align-items: center;
    gap: 13px;
    color: #c6d9d8;
    text-decoration: none;
    padding: 13px 14px;
    border-radius: 11px;
    margin-bottom: 6px;
    font-size: 13px;
    font-weight: 600;
    transition: .25s;
}

.menu a:hover,
.menu a.active {
    background: var(--green);
    color: white;
    transform: translateX(3px);
}

.menu a.logout {
    color: #ffb9b9;
    margin-top: 20px;
}

.main {
    margin-left: 255px;
    padding: 30px;
    min-height: 100vh;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 27px;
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
    display: flex;
    align-items: center;
    gap: 10px;
    background: white;
    padding: 10px 15px;
    border-radius: 13px;
}

.avatar {
    width: 37px;
    height: 37px;
    display: grid;
    place-items: center;
    background: #d8efeb;
    color: var(--primary);
    border-radius: 50%;
    font-weight: 800;
}

.profile strong {
    display: block;
    font-size: 12px;
}

.profile small {
    color: var(--muted);
    font-size: 11px;
}

.banner {
    background: linear-gradient(120deg, #17545b, #27958c);
    border-radius: 19px;
    padding: 25px 28px;
    color: white;
    margin-bottom: 24px;
    animation: muncul .5s ease;
}

.banner h2 {
    font-size: 21px;
    margin-bottom: 7px;
}

.banner p {
    color: #d6eeee;
    font-size: 13px;
    line-height: 1.7;
}

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
    margin-bottom: 23px;
}

.stat {
    background: white;
    padding: 20px;
    border-radius: 15px;
    box-shadow: 0 4px 15px rgba(0,0,0,.025);
    animation: muncul .5s ease both;
}

.stat:nth-child(2) { animation-delay: .08s; }
.stat:nth-child(3) { animation-delay: .16s; }
.stat:nth-child(4) { animation-delay: .24s; }

.stat-label {
    font-size: 12px;
    color: var(--muted);
    font-weight: 600;
}

.stat-number {
    font-size: 27px;
    font-weight: 800;
    margin-top: 12px;
}

.stat-icon {
    float: right;
    font-size: 21px;
}

.panel {
    background: white;
    padding: 23px;
    border-radius: 17px;
    margin-bottom: 22px;
    box-shadow: 0 4px 15px rgba(0,0,0,.025);
}

.panel-title {
    font-size: 17px;
    font-weight: 800;
    margin-bottom: 6px;
}

.panel-subtitle {
    font-size: 12px;
    color: var(--muted);
    margin-bottom: 20px;
}

.filter-form {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    align-items: end;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.form-group label {
    font-size: 11px;
    font-weight: 700;
    color: #667783;
}

.form-group input,
.form-group select {
    min-width: 170px;
    padding: 11px 12px;
    border: 1px solid var(--border);
    border-radius: 9px;
    outline: none;
    font-family: inherit;
    font-size: 12px;
    background: white;
}

.form-group input:focus,
.form-group select:focus {
    border-color: var(--green);
}

.btn {
    border: none;
    border-radius: 9px;
    padding: 11px 16px;
    font-family: inherit;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    text-decoration: none;
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: 7px;
    transition: .2s;
}

.btn-primary {
    background: var(--green);
    color: white;
}

.btn-primary:hover {
    background: var(--dark);
    transform: translateY(-2px);
}

.btn-light {
    background: #edf3f3;
    color: var(--primary);
}

.btn-print {
    background: #17635f;
    color: white;
}

.table-wrapper {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

thead th {
    background: #f5f8f8;
    color: #72828d;
    text-align: left;
    padding: 14px 12px;
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: .5px;
}

tbody td {
    padding: 14px 12px;
    border-bottom: 1px solid #edf1f2;
    font-size: 12px;
}

tbody tr:hover {
    background: #f9fbfb;
}

.code {
    color: var(--primary);
    font-weight: 800;
}

.badge {
    display: inline-block;
    padding: 6px 9px;
    border-radius: 30px;
    font-size: 10px;
    font-weight: 800;
    white-space: nowrap;
}

.menunggu {
    background: #fff3d9;
    color: #a46a00;
}

.disetujui,
.dipinjam {
    background: #e0f2ee;
    color: #17635f;
}

.menunggu_pengembalian {
    background: #e5f0ff;
    color: #2563a6;
}

.selesai {
    background: #dcfce7;
    color: #15803d;
}

.ditolak {
    background: #fee2e2;
    color: #b91c1c;
}

.empty {
    text-align: center;
    padding: 45px 15px;
    color: var(--muted);
    font-size: 13px;
}

.summary {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    padding-top: 18px;
    margin-top: 10px;
    border-top: 1px solid var(--border);
    font-size: 12px;
}

.summary strong {
    color: var(--primary);
}

.footer {
    color: #9aa6ae;
    text-align: center;
    font-size: 11px;
    padding: 20px 0 5px;
}

@keyframes muncul {
    from { opacity: 0; transform: translateY(12px); }
    to { opacity: 1; transform: translateY(0); }
}

@media(max-width: 1050px) {
    .stats { grid-template-columns: repeat(2, 1fr); }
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

    .stats { grid-template-columns: 1fr 1fr; }

    .filter-form {
        flex-direction: column;
        align-items: stretch;
    }

    .form-group input,
    .form-group select {
        width: 100%;
    }

    .filter-form .btn { width: 100%; }

    .summary {
        align-items: flex-start;
        flex-direction: column;
    }
}

@media print {
    body { background: white; }

    .sidebar,
    .topbar,
    .banner,
    .filter-panel,
    .no-print,
    .footer {
        display: none !important;
    }

    .main {
        margin: 0;
        padding: 0;
    }

    .stats {
        grid-template-columns: repeat(4, 1fr);
    }

    .panel,
    .stat {
        box-shadow: none;
        border: 1px solid #ddd;
        break-inside: avoid;
    }

    table {
        min-width: 0;
    }

    thead th,
    tbody td {
        font-size: 9px;
        padding: 8px 5px;
    }

    .badge {
        border: 1px solid #ccc;
        background: white !important;
        color: black !important;
    }

    @page {
        size: landscape;
        margin: 12mm;
    }
}
</style>
</head>

<body>

<!-- SIDEBAR -->
<aside class="sidebar">

    <div class="logo">
        <div class="logo-icon">📦</div>
        <div>
            <h2>LabLoan</h2>
            <small>Laboratory Management</small>
        </div>
    </div>

    <div class="menu-title">MENU PETUGAS</div>

    <nav class="menu">
        <a href="dashboard.php">
            <span>▦</span> Dashboard
        </a>

        <a href="permintaan.php">
            <span>📋</span> Permintaan
        </a>

        <a href="semua_barang.php">
    <span>▣</span> Semua Barang
</a>

        <a href="../admin/barcode_barang.php">
            <span>▤</span> Barcode Barang
        </a>

        <a href="pengembalian.php">
            <span>↩</span> Pengembalian
        </a>

        <a href="laporan.php" class="active">
            <span>📊</span> Laporan
        </a>

        <a href="../auth/logout.php" class="logout"
           onclick="return confirm('Yakin ingin logout?')">
            <span>↪</span> Logout
        </a>
    </nav>

</aside>

<!-- KONTEN -->
<main class="main">

    <div class="topbar">
        <div>
            <h1>Laporan Peminjaman</h1>
            <p>Rekap dan pantau seluruh aktivitas peminjaman barang.</p>
        </div>

        <div class="profile">
            <div class="avatar">
                <?= e(strtoupper(substr($namaPetugas, 0, 1))) ?>
            </div>
            <div>
                <strong><?= e($namaPetugas) ?></strong>
                <small>Petugas Laboratorium</small>
            </div>
        </div>
    </div>

    <section class="banner">
        <h2>📊 Laporan Aktivitas LabLoan</h2>
        <p>
            Halaman laporan untuk membantu petugas memantau transaksi
            peminjaman, proses pengembalian, dan aktivitas barang
            laboratorium secara terstruktur.
        </p>
    </section>

    <!-- STATISTIK -->
    <section class="stats">

        <div class="stat">
            <span class="stat-icon">📁</span>
            <div class="stat-label">Total Peminjaman</div>
            <div class="stat-number"><?= $totalSemua ?></div>
        </div>

        <div class="stat">
            <span class="stat-icon">⏳</span>
            <div class="stat-label">Menunggu Persetujuan</div>
            <div class="stat-number"><?= $totalMenunggu ?></div>
        </div>

        <div class="stat">
            <span class="stat-icon">📦</span>
            <div class="stat-label">Peminjaman Aktif</div>
            <div class="stat-number"><?= $totalDipinjam ?></div>
        </div>

        <div class="stat">
            <span class="stat-icon">✅</span>
            <div class="stat-label">Selesai</div>
            <div class="stat-number"><?= $totalSelesai ?></div>
        </div>

    </section>

    <!-- FILTER -->
    <section class="panel filter-panel">

        <h2 class="panel-title">Filter Laporan</h2>
        <p class="panel-subtitle">
            Pilih periode dan status untuk menampilkan laporan tertentu.
        </p>

        <form method="GET" class="filter-form">

            <div class="form-group">
                <label>Tanggal Mulai</label>
                <input type="date" name="mulai"
                       value="<?= e($tanggalMulai) ?>">
            </div>

            <div class="form-group">
                <label>Tanggal Akhir</label>
                <input type="date" name="akhir"
                       value="<?= e($tanggalAkhir) ?>">
            </div>

            <div class="form-group">
                <label>Status Peminjaman</label>
                <select name="status">
                    <option value="">Semua Status</option>
                    <option value="menunggu" <?= $statusFilter === 'menunggu' ? 'selected' : '' ?>>
                        Menunggu
                    </option>
                    <option value="disetujui" <?= $statusFilter === 'disetujui' ? 'selected' : '' ?>>
                        Disetujui
                    </option>
                    <option value="dipinjam" <?= $statusFilter === 'dipinjam' ? 'selected' : '' ?>>
                        Dipinjam
                    </option>
                    <option value="menunggu_pengembalian" <?= $statusFilter === 'menunggu_pengembalian' ? 'selected' : '' ?>>
                        Menunggu Pengembalian
                    </option>
                    <option value="selesai" <?= $statusFilter === 'selesai' ? 'selected' : '' ?>>
                        Selesai
                    </option>
                    <option value="ditolak" <?= $statusFilter === 'ditolak' ? 'selected' : '' ?>>
                        Ditolak
                    </option>
                </select>
            </div>

            <button type="submit" class="btn btn-primary">
                🔍 Tampilkan
            </button>

            <a href="laporan.php" class="btn btn-light">
                Reset
            </a>

            <button type="button" onclick="window.print()"
                    class="btn btn-print">
                🖨 Cetak Laporan
            </button>

        </form>

    </section>

    <!-- TABEL LAPORAN -->
    <section class="panel">

        <h2 class="panel-title">Data Laporan Peminjaman</h2>

        <p class="panel-subtitle">
            Data transaksi berdasarkan filter yang dipilih.
        </p>

        <div class="table-wrapper">

            <table>
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Kode Peminjaman</th>
                        <th>Nama Peminjam</th>
                        <th>Jumlah Barang</th>
                        <th>Tanggal Pinjam</th>
                        <th>Rencana Kembali</th>
                        <th>Pengembalian Aktual</th>
                        <th>Petugas</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (count($laporan) > 0): ?>

                    <?php $no = 1; ?>

                    <?php foreach ($laporan as $row): ?>

                        <?php
                            $status = $row['status'];
                            $classStatus = $status;
                            $labelStatus = ucwords(
                                str_replace('_', ' ', $status)
                            );
                        ?>

                        <tr>
                            <td><?= $no++ ?></td>

                            <td class="code">
                                <?= e($row['kode_peminjaman']) ?>
                            </td>

                            <td>
                                <?= e($row['nama_peminjam']) ?>
                            </td>

                            <td>
                                <?= (int)$row['total_barang'] ?> unit
                            </td>

                            <td>
                                <?= tanggal($row['tanggal_pinjam']) ?>
                            </td>

                            <td>
                                <?= tanggal($row['tanggal_kembali']) ?>
                            </td>

                            <td>
                                <?= tanggal($row['tanggal_pengembalian']) ?>
                            </td>

                            <td>
                                <?= e($row['nama_petugas'] ?: '-') ?>
                            </td>

                            <td>
                                <span class="badge <?= e($classStatus) ?>">
                                    <?= e($labelStatus) ?>
                                </span>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="9">
                            <div class="empty">
                                📭 Tidak ada data laporan yang ditemukan.
                            </div>
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>
            </table>

        </div>

        <div class="summary">
            <div>
                Total transaksi ditemukan:
                <strong><?= $totalHasil ?> transaksi</strong>
            </div>

            <div>
                Total barang yang dipinjam:
                <strong><?= $totalBarang ?> unit</strong>
            </div>
        </div>

    </section>

    <div class="footer">
        © <?= date('Y') ?> LabLoan — Laboratory Equipment Management System
    </div>

</main>

</body>
</html>
