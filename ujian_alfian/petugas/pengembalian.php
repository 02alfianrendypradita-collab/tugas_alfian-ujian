
<?php
require_once "../config/koneksi.php";
require_once "../config/auth_check.php";

cekRole('petugas');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ==========================================
// FUNGSI BANTU
// ==========================================
function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function formatTanggal($tanggal) {
    if (empty($tanggal)) return '-';
    return date('d-m-Y', strtotime($tanggal));
}

// ==========================================
// CSRF TOKEN
// ==========================================
if (empty($_SESSION['csrf_pengembalian'])) {
    $_SESSION['csrf_pengembalian'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['csrf_pengembalian'];

$pesan = $_SESSION['pesan_pengembalian'] ?? '';
$jenisPesan = $_SESSION['jenis_pesan_pengembalian'] ?? 'success';

unset($_SESSION['pesan_pengembalian']);
unset($_SESSION['jenis_pesan_pengembalian']);

// ==========================================
// PROSES PENGEMBALIAN
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['aksi'] ?? '') === 'proses_pengembalian') {

    $token = $_POST['csrf_token'] ?? '';
    $peminjamanId = (int)($_POST['peminjaman_id'] ?? 0);
    $kondisiInput = $_POST['kondisi'] ?? [];

    if (!hash_equals($csrf, $token)) {
        $_SESSION['pesan_pengembalian'] = "Permintaan tidak valid. Silakan coba kembali.";
        $_SESSION['jenis_pesan_pengembalian'] = "error";
    } elseif ($peminjamanId <= 0) {
        $_SESSION['pesan_pengembalian'] = "Data peminjaman tidak valid.";
        $_SESSION['jenis_pesan_pengembalian'] = "error";
    } else {
        try {
            mysqli_begin_transaction($conn);

            // Kunci transaksi agar tidak diproses dua kali
            $stmt = mysqli_prepare(
                $conn,
                "SELECT id, status
                 FROM peminjaman
                 WHERE id = ?
                 FOR UPDATE"
            );

            mysqli_stmt_bind_param($stmt, "i", $peminjamanId);
            mysqli_stmt_execute($stmt);
            $peminjaman = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$peminjaman) {
                throw new Exception("Data peminjaman tidak ditemukan.");
            }

            $statusDiizinkan = [
                'disetujui',
                'dipinjam',
                'menunggu_pengembalian'
            ];

            if (!in_array($peminjaman['status'], $statusDiizinkan, true)) {
                throw new Exception("Peminjaman ini tidak dapat diproses sebagai pengembalian.");
            }

            // Ambil seluruh barang dalam transaksi
            $stmt = mysqli_prepare(
                $conn,
                "SELECT id, barang_id, jumlah
                 FROM detail_peminjaman
                 WHERE peminjaman_id = ?
                 FOR UPDATE"
            );

            mysqli_stmt_bind_param($stmt, "i", $peminjamanId);
            mysqli_stmt_execute($stmt);
            $resultDetail = mysqli_stmt_get_result($stmt);

            $details = [];

            while ($detail = mysqli_fetch_assoc($resultDetail)) {
                $details[] = $detail;
            }

            mysqli_stmt_close($stmt);

            if (count($details) === 0) {
                throw new Exception("Detail barang peminjaman tidak ditemukan.");
            }

            // Siapkan query update kondisi barang
            $stmtKondisi = mysqli_prepare(
                $conn,
                "UPDATE detail_peminjaman
                 SET kondisi_kembali = ?
                 WHERE id = ? AND peminjaman_id = ?"
            );

            // Siapkan query penambahan stok
            $stmtStok = mysqli_prepare(
                $conn,
                "UPDATE barang
                 SET stok = stok + ?
                 WHERE id = ?"
            );

            foreach ($details as $detail) {
                $detailId = (int)$detail['id'];
                $barangId = (int)$detail['barang_id'];
                $jumlah = (int)$detail['jumlah'];

                $kondisi = $kondisiInput[$detailId] ?? '';

                $pilihanKondisi = ['baik', 'rusak', 'hilang'];

                if (!in_array($kondisi, $pilihanKondisi, true)) {
                    throw new Exception("Pilih kondisi pengembalian untuk semua barang.");
                }

                // Simpan kondisi barang saat dikembalikan
                mysqli_stmt_bind_param(
                    $stmtKondisi,
                    "sii",
                    $kondisi,
                    $detailId,
                    $peminjamanId
                );

                if (!mysqli_stmt_execute($stmtKondisi)) {
                    throw new Exception("Gagal menyimpan kondisi barang.");
                }

                // Barang hilang tidak ditambahkan kembali ke stok
                if ($kondisi !== 'hilang') {
                    mysqli_stmt_bind_param(
                        $stmtStok,
                        "ii",
                        $jumlah,
                        $barangId
                    );

                    if (!mysqli_stmt_execute($stmtStok)) {
                        throw new Exception("Gagal memperbarui stok barang.");
                    }
                }
            }

            mysqli_stmt_close($stmtKondisi);
            mysqli_stmt_close($stmtStok);

            // Tandai peminjaman selesai
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE peminjaman
                 SET status = 'selesai',
                     tanggal_pengembalian = CURDATE(),
                     petugas_id = ?
                 WHERE id = ?"
            );

            $petugasId = (int)$_SESSION['user_id'];

            mysqli_stmt_bind_param(
                $stmt,
                "ii",
                $petugasId,
                $peminjamanId
            );

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception("Gagal menyelesaikan pengembalian.");
            }

            mysqli_stmt_close($stmt);

            mysqli_commit($conn);

            $_SESSION['pesan_pengembalian'] =
                "Pengembalian berhasil diproses. Stok barang telah diperbarui.";

            $_SESSION['jenis_pesan_pengembalian'] = "success";

        } catch (Throwable $error) {
            mysqli_rollback($conn);

            $_SESSION['pesan_pengembalian'] =
                "Pengembalian gagal: " . $error->getMessage();

            $_SESSION['jenis_pesan_pengembalian'] = "error";
        }
    }

    header("Location: pengembalian.php");
    exit;
}

// ==========================================
// STATISTIK
// ==========================================
function hitungData($conn, $sql) {
    $result = mysqli_query($conn, $sql);

    if (!$result) return 0;

    $data = mysqli_fetch_assoc($result);
    return (int)($data['total'] ?? 0);
}

$totalAktif = hitungData(
    $conn,
    "SELECT COUNT(*) AS total
     FROM peminjaman
     WHERE status IN ('disetujui','dipinjam','menunggu_pengembalian')"
);

$totalSelesai = hitungData(
    $conn,
    "SELECT COUNT(*) AS total
     FROM peminjaman
     WHERE status = 'selesai'"
);

$totalMenunggu = hitungData(
    $conn,
    "SELECT COUNT(*) AS total
     FROM peminjaman
     WHERE status = 'menunggu_pengembalian'"
);

// ==========================================
// PENCARIAN
// ==========================================
$keyword = trim($_GET['cari'] ?? '');

$sql = "
    SELECT
        p.id,
        p.kode_peminjaman,
        p.tanggal_pinjam,
        p.tanggal_kembali,
        p.status,
        p.keperluan,
        u.nama AS nama_peminjam
    FROM peminjaman p
    INNER JOIN users u ON p.user_id = u.id
    WHERE p.status IN (
        'disetujui',
        'dipinjam',
        'menunggu_pengembalian'
    )
";

if ($keyword !== '') {
    $sql .= " AND (
        p.kode_peminjaman LIKE ?
        OR u.nama LIKE ?
    )";
}

$sql .= " ORDER BY p.created_at DESC";

$stmt = mysqli_prepare($conn, $sql);

if ($keyword !== '') {
    $cari = "%" . $keyword . "%";
    mysqli_stmt_bind_param($stmt, "ss", $cari, $cari);
}

mysqli_stmt_execute($stmt);
$resultPeminjaman = mysqli_stmt_get_result($stmt);

$peminjamanList = [];

while ($row = mysqli_fetch_assoc($resultPeminjaman)) {
    $peminjamanList[] = $row;
}

mysqli_stmt_close($stmt);

// ==========================================
// AMBIL DETAIL BARANG SETIAP PEMINJAMAN
// ==========================================
$detailData = [];

$stmtDetail = mysqli_prepare(
    $conn,
    "SELECT
        dp.id,
        dp.jumlah,
        dp.kondisi_pinjam,
        b.nama_barang,
        b.kode_barang
     FROM detail_peminjaman dp
     INNER JOIN barang b ON dp.barang_id = b.id
     WHERE dp.peminjaman_id = ?
     ORDER BY dp.id ASC"
);

foreach ($peminjamanList as $p) {
    $id = (int)$p['id'];

    mysqli_stmt_bind_param($stmtDetail, "i", $id);
    mysqli_stmt_execute($stmtDetail);

    $result = mysqli_stmt_get_result($stmtDetail);

    $detailData[$id] = [];

    while ($detail = mysqli_fetch_assoc($result)) {
        $detailData[$id][] = $detail;
    }
}

mysqli_stmt_close($stmtDetail);

$namaPetugas = $_SESSION['nama'] ?? 'Petugas';
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pengembalian Barang | LabLoan</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
:root {
    --primary: #17635f;
    --primary-dark: #123f46;
    --green: #287b78;
    --bg: #f3f6f8;
    --white: #ffffff;
    --text: #243746;
    --muted: #81909b;
    --border: #e7edf0;
    --red: #dc2626;
    --orange: #d97706;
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
    background: var(--primary-dark);
    position: fixed;
    top: 0;
    left: 0;
    padding: 27px 18px;
    color: white;
    z-index: 100;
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
    background: #287b78;
    border-radius: 13px;
    display: flex;
    align-items: center;
    justify-content: center;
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
    background: #287b78;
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
    margin-bottom: 28px;
    gap: 15px;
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
    padding: 10px 15px;
    border-radius: 13px;
    display: flex;
    align-items: center;
    gap: 10px;
    box-shadow: 0 4px 15px rgba(0,0,0,.03);
}

.avatar {
    width: 37px;
    height: 37px;
    background: #d8efeb;
    color: var(--primary);
    display: grid;
    place-items: center;
    border-radius: 50%;
    font-weight: 800;
}

.profile small {
    color: var(--muted);
    font-size: 11px;
}

.profile strong {
    display: block;
    font-size: 12px;
}

.welcome {
    background: linear-gradient(120deg, #17545b, #27958c);
    border-radius: 19px;
    padding: 25px 28px;
    color: white;
    margin-bottom: 25px;
    position: relative;
    overflow: hidden;
    animation: fadeUp .5s ease;
}

.welcome::after {
    content: "↩";
    position: absolute;
    right: 35px;
    top: -24px;
    font-size: 120px;
    color: rgba(255,255,255,.10);
    transform: rotate(-20deg);
}

.welcome h2 {
    font-size: 21px;
    margin-bottom: 7px;
}

.welcome p {
    color: #d6eeee;
    font-size: 13px;
    max-width: 600px;
    line-height: 1.7;
}

.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 17px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    padding: 21px;
    border-radius: 16px;
    box-shadow: 0 5px 18px rgba(0,0,0,.025);
    animation: fadeUp .5s ease both;
}

.stat-card:nth-child(2) { animation-delay: .08s; }
.stat-card:nth-child(3) { animation-delay: .16s; }

.stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.stat-icon {
    width: 42px;
    height: 42px;
    border-radius: 12px;
    display: grid;
    place-items: center;
    font-size: 20px;
}

.stat-card h3 {
    font-size: 25px;
    margin-top: 15px;
}

.stat-card p {
    color: var(--muted);
    font-size: 12px;
    margin-top: 4px;
}

.content-box {
    background: white;
    padding: 23px;
    border-radius: 17px;
    box-shadow: 0 5px 18px rgba(0,0,0,.025);
}

.content-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 20px;
}

.content-header h2 {
    font-size: 17px;
}

.content-header p {
    color: var(--muted);
    font-size: 12px;
    margin-top: 5px;
}

.search {
    display: flex;
    gap: 8px;
}

.search input {
    width: 230px;
    border: 1px solid var(--border);
    border-radius: 10px;
    padding: 11px 13px;
    font-family: inherit;
    outline: none;
}

.search input:focus {
    border-color: var(--green);
}

.btn {
    border: none;
    border-radius: 10px;
    padding: 11px 15px;
    font-family: inherit;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    transition: .2s;
}

.btn-primary {
    background: var(--green);
    color: white;
}

.btn-primary:hover {
    background: var(--primary-dark);
    transform: translateY(-2px);
}

.loan-card {
    border: 1px solid var(--border);
    border-radius: 15px;
    margin-bottom: 17px;
    overflow: hidden;
    transition: .25s;
}

.loan-card:hover {
    border-color: #a9d2cc;
    box-shadow: 0 7px 20px rgba(23,99,95,.07);
}

.loan-header {
    padding: 17px 19px;
    background: #f9fbfb;
    border-bottom: 1px solid var(--border);
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
}

.loan-code {
    font-weight: 800;
    color: var(--primary);
    font-size: 14px;
}

.loan-header small {
    display: block;
    color: var(--muted);
    font-size: 11px;
    margin-top: 4px;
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

.loan-body {
    padding: 19px;
}

.loan-info {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 13px;
    margin-bottom: 17px;
}

.info-item small {
    display: block;
    color: var(--muted);
    font-size: 11px;
    margin-bottom: 5px;
}

.info-item strong {
    font-size: 12px;
}

.item-title {
    font-size: 12px;
    font-weight: 800;
    margin-bottom: 10px;
}

.item-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 12px;
    margin-bottom: 17px;
}

.item-table th {
    text-align: left;
    color: var(--muted);
    font-size: 10px;
    background: #f7f9fa;
    padding: 11px;
}

.item-table td {
    padding: 12px 11px;
    border-bottom: 1px solid #edf1f2;
}

.item-table select {
    padding: 9px 10px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: white;
    font-family: inherit;
    font-size: 11px;
    outline: none;
    width: 140px;
}

.item-table select:focus {
    border-color: var(--green);
}

.return-note {
    background: #fff8e9;
    border: 1px solid #f5e5bd;
    color: #94600b;
    padding: 11px 13px;
    border-radius: 9px;
    font-size: 11px;
    line-height: 1.6;
    margin-bottom: 15px;
}

.form-footer {
    display: flex;
    justify-content: flex-end;
}

.empty {
    text-align: center;
    padding: 55px 15px;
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
    color: var(--muted);
    font-size: 12px;
}

.alert {
    padding: 14px 17px;
    border-radius: 11px;
    margin-bottom: 20px;
    font-size: 13px;
    font-weight: 600;
    animation: fadeUp .3s ease;
}

.alert.success {
    background: #e3f6ed;
    color: #167348;
    border: 1px solid #bce8d0;
}

.alert.error {
    background: #fff0f0;
    color: #bd2525;
    border: 1px solid #f4caca;
}

.footer {
    color: #9aa6ae;
    text-align: center;
    font-size: 11px;
    padding: 25px 0 5px;
}

@keyframes fadeUp {
    from { opacity: 0; transform: translateY(12px); }
    to { opacity: 1; transform: translateY(0); }
}

@media(max-width: 950px) {
    .sidebar { width: 215px; }
    .main { margin-left: 215px; padding: 22px; }
    .stats { grid-template-columns: 1fr 1fr; }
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

    .topbar {
        align-items: flex-start;
    }

    .topbar h1 { font-size: 21px; }

    .profile { padding: 7px; }

    .profile small { display: none; }

    .stats { grid-template-columns: 1fr; }

    .content-header {
        align-items: flex-start;
        flex-direction: column;
    }

    .search { width: 100%; }

    .search input { width: 100%; }

    .loan-info { grid-template-columns: 1fr 1fr; }

    .loan-body { overflow-x: auto; }

    .item-table { min-width: 490px; }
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

        <a href="pengembalian.php" class="active">
            <span>↩</span> Pengembalian
        </a>

        <a href="laporan.php">
            <span>📊</span> Laporan
        </a>

        <a href="../auth/logout.php" class="logout"
           onclick="return confirm('Yakin ingin logout?')">
            <span>↪</span> Logout
        </a>
    </nav>
</aside>

<!-- MAIN -->
<main class="main">

    <div class="topbar">
        <div>
            <h1>Pengembalian Barang</h1>
            <p>Kelola dan periksa pengembalian barang laboratorium.</p>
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

    <section class="welcome">
        <h2>Kelola Pengembalian Barang ↩</h2>
        <p>
            Periksa barang yang dikembalikan oleh pelanggan.
            Pastikan kondisi setiap barang sudah diperiksa sebelum
            menyelesaikan transaksi pengembalian.
        </p>
    </section>

    <?php if ($pesan): ?>
        <div class="alert <?= e($jenisPesan) ?>">
            <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <!-- STATISTIK -->
    <section class="stats">

        <div class="stat-card">
            <div class="stat-top">
                <span style="color:#81909b;font-size:12px;font-weight:700;">
                    Peminjaman Aktif
                </span>
                <div class="stat-icon" style="background:#e0f2ee;">📦</div>
            </div>
            <h3><?= $totalAktif ?></h3>
            <p>Transaksi belum selesai</p>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <span style="color:#81909b;font-size:12px;font-weight:700;">
                    Menunggu Pengembalian
                </span>
                <div class="stat-icon" style="background:#fff3d9;">⏳</div>
            </div>
            <h3><?= $totalMenunggu ?></h3>
            <p>Perlu diperiksa petugas</p>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <span style="color:#81909b;font-size:12px;font-weight:700;">
                    Pengembalian Selesai
                </span>
                <div class="stat-icon" style="background:#e5f0ff;">✓</div>
            </div>
            <h3><?= $totalSelesai ?></h3>
            <p>Total transaksi selesai</p>
        </div>

    </section>

    <!-- DAFTAR PENGEMBALIAN -->
    <section class="content-box">

        <div class="content-header">
            <div>
                <h2>Daftar Barang yang Harus Dikembalikan</h2>
                <p>Pilih kondisi barang sebelum menyelesaikan pengembalian.</p>
            </div>

            <form method="GET" class="search">
                <input
                    type="text"
                    name="cari"
                    placeholder="Cari kode / nama peminjam..."
                    value="<?= e($keyword) ?>"
                >
                <button class="btn btn-primary" type="submit">
                    Cari
                </button>
            </form>
        </div>

        <?php if (count($peminjamanList) > 0): ?>

            <?php foreach ($peminjamanList as $p): ?>

                <?php
                    $id = (int)$p['id'];
                    $items = $detailData[$id] ?? [];
                ?>

                <div class="loan-card">

                    <div class="loan-header">
                        <div>
                            <div class="loan-code">
                                <?= e($p['kode_peminjaman']) ?>
                            </div>
                            <small>
                                Peminjam: <?= e($p['nama_peminjam']) ?>
                            </small>
                        </div>

                        <span class="status">
                            <?= e(ucwords(str_replace('_', ' ', $p['status']))) ?>
                        </span>
                    </div>

                    <div class="loan-body">

                        <div class="loan-info">
                            <div class="info-item">
                                <small>Tanggal Pinjam</small>
                                <strong>
                                    <?= formatTanggal($p['tanggal_pinjam']) ?>
                                </strong>
                            </div>

                            <div class="info-item">
                                <small>Rencana Kembali</small>
                                <strong>
                                    <?= formatTanggal($p['tanggal_kembali']) ?>
                                </strong>
                            </div>

                            <div class="info-item">
                                <small>Jumlah Jenis Barang</small>
                                <strong><?= count($items) ?> jenis</strong>
                            </div>
                        </div>

                        <div class="item-title">📦 Daftar Barang</div>

                        <?php if (count($items) > 0): ?>

                            <form method="POST"
                                  onsubmit="return confirm('Yakin ingin menyelesaikan pengembalian ini? Pastikan kondisi barang sudah benar.')">

                                <input type="hidden" name="aksi"
                                       value="proses_pengembalian">

                                <input type="hidden" name="csrf_token"
                                       value="<?= e($csrf) ?>">

                                <input type="hidden" name="peminjaman_id"
                                       value="<?= $id ?>">

                                <table class="item-table">
                                    <thead>
                                        <tr>
                                            <th>Nama Barang</th>
                                            <th>Kode Barang</th>
                                            <th>Jumlah</th>
                                            <th>Kondisi Saat Pinjam</th>
                                            <th>Kondisi Saat Kembali</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        <?php foreach ($items as $item): ?>
                                            <tr>
                                                <td>
                                                    <strong><?= e($item['nama_barang']) ?></strong>
                                                </td>

                                                <td><?= e($item['kode_barang']) ?></td>

                                                <td><?= (int)$item['jumlah'] ?></td>

                                                <td>
                                                    <?= e($item['kondisi_pinjam'] ?: '-') ?>
                                                </td>

                                                <td>
                                                    <select
                                                        name="kondisi[<?= (int)$item['id'] ?>]"
                                                        required
                                                    >
                                                        <option value="">Pilih kondisi</option>
                                                        <option value="baik">Baik</option>
                                                        <option value="rusak">Rusak</option>
                                                        <option value="hilang">Hilang</option>
                                                    </select>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>

                                <div class="return-note">
                                    <strong>Catatan:</strong>
                                    Barang dengan kondisi hilang tidak akan
                                    ditambahkan kembali ke stok. Barang baik
                                    maupun rusak akan dikembalikan ke jumlah stok.
                                </div>

                                <div class="form-footer">
                                    <button type="submit" class="btn btn-primary">
                                        ✓ Selesaikan Pengembalian
                                    </button>
                                </div>

                            </form>

                        <?php else: ?>

                            <p style="color:#dc2626;font-size:12px;">
                                Detail barang tidak ditemukan.
                            </p>

                        <?php endif; ?>

                    </div>
                </div>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="empty">
                <div class="empty-icon">📭</div>
                <h3>Tidak Ada Pengembalian</h3>
                <p>
                    Belum ada transaksi yang perlu diproses
                    atau data pencarian tidak ditemukan.
                </p>
            </div>

        <?php endif; ?>

    </section>

    <div class="footer">
        © <?= date('Y') ?> LabLoan — Laboratory Equipment Management System
    </div>

</main>

</body>
</html>
