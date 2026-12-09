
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

// Ambil kata pencarian
$cari = trim($_GET['cari'] ?? '');
$filterKondisi = trim($_GET['kondisi'] ?? '');

// Query barang
$sql = "
    SELECT
        barang.*,
        kategori.nama_kategori
    FROM barang
    LEFT JOIN kategori ON barang.kategori_id = kategori.id
    WHERE 1=1
";

$params = [];
$types = '';

if ($cari !== '') {
    $sql .= " AND (
        barang.kode_barang LIKE ?
        OR barang.nama_barang LIKE ?
        OR kategori.nama_kategori LIKE ?
        OR barang.lokasi LIKE ?
    )";

    $keyword = "%$cari%";
    $params = array_merge($params, [
        $keyword,
        $keyword,
        $keyword,
        $keyword
    ]);
    $types .= 'ssss';
}

if ($filterKondisi !== '') {
    $sql .= " AND barang.kondisi = ?";
    $params[] = $filterKondisi;
    $types .= 's';
}

$sql .= " ORDER BY barang.nama_barang ASC";

$stmt = mysqli_prepare($conn, $sql);

if ($types !== '') {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

// Statistik barang
$totalBarang = 0;
$totalStok = 0;
$barangBaik = 0;
$barangRusak = 0;

$stat = mysqli_query($conn, "
    SELECT
        COUNT(*) AS total_barang,
        COALESCE(SUM(stok), 0) AS total_stok,
        SUM(CASE WHEN kondisi = 'baik' THEN 1 ELSE 0 END) AS barang_baik,
        SUM(CASE WHEN kondisi <> 'baik' THEN 1 ELSE 0 END) AS barang_rusak
    FROM barang
");

if ($stat) {
    $dataStat = mysqli_fetch_assoc($stat);
    $totalBarang = (int)$dataStat['total_barang'];
    $totalStok = (int)$dataStat['total_stok'];
    $barangBaik = (int)$dataStat['barang_baik'];
    $barangRusak = (int)$dataStat['barang_rusak'];
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Semua Barang | LabLoan</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background: #f3f6fb;
    color: #263238;
}

.sidebar {
    width: 250px;
    height: 100vh;
    position: fixed;
    left: 0;
    top: 0;
    background: #174d55;
    padding: 28px 18px;
    color: white;
}

.logo {
    font-size: 25px;
    font-weight: bold;
    margin-bottom: 35px;
    padding-left: 10px;
}

.logo span {
    color: #70d5c8;
}

.menu-title {
    font-size: 11px;
    color: #a9c8c9;
    margin: 22px 10px 12px;
    letter-spacing: 1px;
}

.menu a {
    display: block;
    padding: 13px 14px;
    color: #dcebec;
    text-decoration: none;
    border-radius: 10px;
    margin-bottom: 7px;
    transition: .25s;
    font-size: 14px;
}

.menu a:hover,
.menu a.active {
    background: #287b78;
    color: white;
    transform: translateX(4px);
}

.main {
    margin-left: 250px;
    padding: 32px;
}

.header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 25px;
}

.header h1 {
    font-size: 27px;
    color: #174d55;
}

.header p {
    color: #7b8995;
    font-size: 13px;
    margin-top: 7px;
}

.user {
    background: white;
    padding: 12px 18px;
    border-radius: 12px;
    box-shadow: 0 3px 15px rgba(0,0,0,.04);
    font-size: 13px;
}

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    border-radius: 16px;
    padding: 22px;
    box-shadow: 0 5px 20px rgba(0,0,0,.04);
    transition: .3s;
}

.stat-card:hover {
    transform: translateY(-5px);
}

.stat-card small {
    color: #82909a;
}

.stat-card h2 {
    color: #17635f;
    margin-top: 12px;
    font-size: 28px;
}

.content {
    background: white;
    padding: 25px;
    border-radius: 17px;
    box-shadow: 0 5px 20px rgba(0,0,0,.04);
}

.content-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    gap: 15px;
}

.content-header h2 {
    color: #174d55;
    font-size: 19px;
}

.filter {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 20px;
}

.filter input,
.filter select {
    padding: 11px 13px;
    border: 1px solid #dce4e7;
    border-radius: 9px;
    outline: none;
    font-size: 13px;
    background: white;
}

.filter input {
    flex: 1;
    min-width: 180px;
}

.filter input:focus,
.filter select:focus {
    border-color: #287b78;
}

.btn {
    border: none;
    background: #287b78;
    color: white;
    padding: 11px 17px;
    border-radius: 9px;
    cursor: pointer;
    text-decoration: none;
    font-size: 13px;
}

.btn:hover {
    background: #174d55;
}

.btn-reset {
    background: #e9eeee;
    color: #40545a;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 750px;
}

th {
    background: #eff6f5;
    color: #315e5b;
    font-size: 12px;
    text-align: left;
    padding: 14px;
}

td {
    padding: 15px 14px;
    border-bottom: 1px solid #edf0f2;
    font-size: 13px;
}

tr:hover td {
    background: #fbfdfd;
}

.badge {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: bold;
}

.baik {
    background: #d9f5e7;
    color: #167548;
}

.rusak {
    background: #ffe1e1;
    color: #b42318;
}

.stok-habis {
    background: #fff0d6;
    color: #a35b00;
}

.stok-ada {
    background: #d9f5e7;
    color: #167548;
}

.empty {
    text-align: center;
    padding: 35px;
    color: #89949a;
}

@media(max-width: 1000px) {
    .stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 700px) {
    .sidebar {
        width: 100%;
        height: auto;
        position: relative;
    }

    .main {
        margin-left: 0;
        padding: 20px;
    }

    .header {
        align-items: flex-start;
        flex-direction: column;
    }

    .stats {
        grid-template-columns: 1fr 1fr;
    }

    .content {
        padding: 16px;
    }
}
</style>
</head>

<body>

<aside class="sidebar">
    <div class="logo">Lab<span>Loan.</span></div>

    <div class="menu-title">MENU PETUGAS</div>

    <nav class="menu">
        <a href="dashboard.php">▦ Dashboard</a>
        <a href="permintaan.php">▤ Permintaan</a>
        <a href="semua_barang.php" class="active">▣ Semua Barang</a>
        <a href="../admin/barcode_barang.php">▥ Barcode Barang</a>
        <a href="pengembalian.php">↩ Pengembalian</a>
        <a href="laporan.php">▤ Laporan</a>

        <div class="menu-title">AKUN</div>
        <a href="../auth/logout.php">⇥ Logout</a>
    </nav>
</aside>

<main class="main">

    <div class="header">
        <div>
            <h1>Semua Barang</h1>
            <p>Lihat seluruh inventaris barang yang tersedia di LabLoan.</p>
        </div>

        <div class="user">
            👤 <?= e($_SESSION['nama'] ?? 'Petugas') ?>
        </div>
    </div>

    <section class="stats">
        <div class="stat-card">
            <small>Total Jenis Barang</small>
            <h2><?= number_format($totalBarang) ?></h2>
        </div>

        <div class="stat-card">
            <small>Total Stok Barang</small>
            <h2><?= number_format($totalStok) ?></h2>
        </div>

        <div class="stat-card">
            <small>Barang Kondisi Baik</small>
            <h2><?= number_format($barangBaik) ?></h2>
        </div>

        <div class="stat-card">
            <small>Barang Perlu Perhatian</small>
            <h2><?= number_format($barangRusak) ?></h2>
        </div>
    </section>

    <section class="content">

        <div class="content-header">
            <h2>Daftar Inventaris Barang</h2>
        </div>

        <form method="GET" class="filter">
            <input
                type="text"
                name="cari"
                placeholder="Cari kode, nama, kategori, atau lokasi..."
                value="<?= e($cari) ?>"
            >

            <select name="kondisi">
                <option value="">Semua Kondisi</option>
                <option value="baik" <?= $filterKondisi === 'baik' ? 'selected' : '' ?>>
                    Baik
                </option>
                <option value="rusak" <?= $filterKondisi === 'rusak' ? 'selected' : '' ?>>
                    Rusak
                </option>
            </select>

            <button type="submit" class="btn">Cari Barang</button>
            <a href="semua_barang.php" class="btn btn-reset">Reset</a>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Kode Barang</th>
                        <th>Nama Barang</th>
                        <th>Kategori</th>
                        <th>Stok</th>
                        <th>Kondisi</th>
                        <th>Lokasi</th>
                    </tr>
                </thead>

                <tbody>
                <?php if ($result && mysqli_num_rows($result) > 0): ?>
                    <?php $no = 1; ?>
                    <?php while ($barang = mysqli_fetch_assoc($result)): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td><strong><?= e($barang['kode_barang']) ?></strong></td>
                            <td><?= e($barang['nama_barang']) ?></td>
                            <td><?= e($barang['nama_kategori'] ?? '-') ?></td>
                            <td>
                                <?php if ((int)$barang['stok'] > 0): ?>
                                    <span class="badge stok-ada">
                                        <?= (int)$barang['stok'] ?> unit
                                    </span>
                                <?php else: ?>
                                    <span class="badge stok-habis">Habis</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (strtolower($barang['kondisi']) === 'baik'): ?>
                                    <span class="badge baik">Baik</span>
                                <?php else: ?>
                                    <span class="badge rusak">
                                        <?= e(ucfirst($barang['kondisi'])) ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($barang['lokasi'] ?? '-') ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7" class="empty">
                            Tidak ada barang yang ditemukan.
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

    </section>

</main>

</body>
</html>
