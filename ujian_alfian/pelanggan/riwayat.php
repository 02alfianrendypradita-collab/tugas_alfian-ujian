
<?php
require_once "../config/koneksi.php";
require_once "../config/auth_check.php";

cekRole('pelanggan');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$user_id = (int) $_SESSION['user_id'];

// ==========================================
// FILTER STATUS DAN PENCARIAN
// ==========================================
$statusValid = [
    'menunggu',
    'disetujui',
    'ditolak',
    'dipinjam',
    'menunggu_pengembalian',
    'selesai'
];

$filter = $_GET['status'] ?? 'semua';
$cari = trim($_GET['cari'] ?? '');

if (!in_array($filter, $statusValid, true)) {
    $filter = 'semua';
}

// ==========================================
// STATISTIK RIWAYAT PEMINJAMAN
// ==========================================
$stmtStatistik = mysqli_prepare(
    $conn,
    "SELECT
        COUNT(*) AS total,
        SUM(status = 'menunggu') AS menunggu,
        SUM(status = 'disetujui') AS disetujui,
        SUM(status = 'dipinjam') AS dipinjam,
        SUM(status = 'selesai') AS selesai,
        SUM(status = 'ditolak') AS ditolak
     FROM peminjaman
     WHERE user_id = ?"
);

mysqli_stmt_bind_param($stmtStatistik, "i", $user_id);
mysqli_stmt_execute($stmtStatistik);

$statistik = mysqli_fetch_assoc(
    mysqli_stmt_get_result($stmtStatistik)
);

// ==========================================
// AMBIL RIWAYAT PEMINJAMAN
// ==========================================
$sql = "
    SELECT *
    FROM peminjaman
    WHERE user_id = ?
";

if ($filter !== 'semua') {
    $sql .= " AND status = ?";
}

if ($cari !== '') {
    $sql .= " AND (
        kode_peminjaman LIKE ?
        OR keperluan LIKE ?
    )";
}

$sql .= " ORDER BY created_at DESC";

$stmt = mysqli_prepare($conn, $sql);

if ($filter !== 'semua' && $cari !== '') {
    $keyword = "%{$cari}%";
    mysqli_stmt_bind_param(
        $stmt,
        "isss",
        $user_id,
        $filter,
        $keyword,
        $keyword
    );
} elseif ($filter !== 'semua') {
    mysqli_stmt_bind_param(
        $stmt,
        "is",
        $user_id,
        $filter
    );
} elseif ($cari !== '') {
    $keyword = "%{$cari}%";
    mysqli_stmt_bind_param(
        $stmt,
        "iss",
        $user_id,
        $keyword,
        $keyword
    );
} else {
    mysqli_stmt_bind_param($stmt, "i", $user_id);
}

mysqli_stmt_execute($stmt);
$riwayat = mysqli_stmt_get_result($stmt);

// ==========================================
// FUNGSI LABEL STATUS
// ==========================================
function labelStatus($status) {
    $labels = [
        'menunggu' => 'Menunggu Persetujuan',
        'disetujui' => 'Disetujui',
        'ditolak' => 'Ditolak',
        'dipinjam' => 'Sedang Dipinjam',
        'menunggu_pengembalian' => 'Menunggu Pengembalian',
        'selesai' => 'Selesai'
    ];

    return $labels[$status] ?? ucfirst($status);
}

?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Riwayat Peminjaman - LabLoan</title>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: 'Poppins', sans-serif;
}

body {
    background: #fff7f7;
    color: #352b2b;
}

/* SIDEBAR */
.sidebar {
    width: 250px;
    height: 100vh;
    position: fixed;
    padding: 25px 18px;
    background: linear-gradient(180deg, #991b1b, #b91c1c, #dc2626);
    color: white;
    z-index: 10;
}

.logo {
    font-size: 25px;
    font-weight: 800;
    margin-bottom: 40px;
    padding-left: 12px;
}

.menu-title {
    font-size: 10px;
    color: #fecaca;
    margin: 20px 12px 10px;
    letter-spacing: 1px;
}

.menu a {
    display: block;
    color: #ffecec;
    text-decoration: none;
    padding: 13px 14px;
    border-radius: 10px;
    margin: 6px 0;
    font-size: 13px;
    transition: .3s;
}

.menu a:hover,
.menu a.active {
    background: rgba(255,255,255,.2);
    color: white;
    transform: translateX(4px);
}

/* MAIN */
.main {
    margin-left: 250px;
    padding: 30px;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 25px;
}

.topbar h2 {
    font-size: 23px;
    color: #7f1d1d;
}

.user {
    background: white;
    padding: 11px 17px;
    border-radius: 10px;
    font-size: 12px;
    border: 1px solid #fee2e2;
}

/* WELCOME */
.welcome {
    background: linear-gradient(120deg, #991b1b, #dc2626, #ef4444);
    color: white;
    padding: 27px;
    border-radius: 17px;
    margin-bottom: 25px;
    box-shadow: 0 10px 25px rgba(220,38,38,.14);
    position: relative;
    overflow: hidden;
    animation: fadeUp .5s ease;
}

.welcome h2 {
    font-size: 22px;
    margin-bottom: 7px;
}

.welcome p {
    font-size: 13px;
    color: #ffe4e4;
}

.welcome::after {
    content: "📚";
    position: absolute;
    right: 35px;
    top: 5px;
    font-size: 80px;
    opacity: .16;
}

/* STATISTIK */
.cards {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 17px;
    margin-bottom: 25px;
}

.card {
    background: white;
    padding: 20px;
    border-radius: 15px;
    border: 1px solid #fee2e2;
    box-shadow: 0 4px 15px rgba(0,0,0,.03);
    transition: .3s;
    animation: fadeUp .6s ease;
}

.card:hover {
    transform: translateY(-4px);
    box-shadow: 0 10px 20px rgba(220,38,38,.08);
}

.card small {
    font-size: 12px;
    color: #988888;
}

.card h2 {
    font-size: 27px;
    color: #dc2626;
    margin-top: 8px;
}

.emoji {
    font-size: 24px;
    margin-bottom: 8px;
}

/* SECTION */
.section {
    background: white;
    border: 1px solid #fee2e2;
    border-radius: 16px;
    padding: 22px;
    box-shadow: 0 4px 15px rgba(0,0,0,.03);
    animation: fadeUp .7s ease;
}

.section h3 {
    font-size: 17px;
    color: #7f1d1d;
    margin-bottom: 18px;
}

/* SEARCH */
.search-form {
    display: flex;
    gap: 10px;
    margin-bottom: 18px;
}

.search-form input {
    flex: 1;
    min-width: 0;
    padding: 12px 15px;
    border: 1px solid #f1cccc;
    border-radius: 10px;
    outline: none;
    font-size: 12px;
}

.search-form input:focus {
    border-color: #dc2626;
    box-shadow: 0 0 0 3px rgba(220,38,38,.08);
}

.btn-search {
    background: #dc2626;
    color: white;
    border: none;
    padding: 11px 20px;
    border-radius: 10px;
    font-weight: 600;
    cursor: pointer;
    font-size: 12px;
}

/* FILTER */
.filter {
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
    margin-bottom: 22px;
}

.filter a {
    padding: 9px 13px;
    text-decoration: none;
    background: #fff1f1;
    color: #991b1b;
    border-radius: 9px;
    font-size: 11px;
    font-weight: 600;
    transition: .2s;
}

.filter a:hover,
.filter a.active {
    background: #dc2626;
    color: white;
}

/* RIWAYAT CARD */
.riwayat-list {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.riwayat-item {
    border: 1px solid #f4dddd;
    border-radius: 14px;
    padding: 19px;
    transition: .3s;
    background: #fff;
}

.riwayat-item:hover {
    border-color: #f0aaaa;
    box-shadow: 0 7px 20px rgba(220,38,38,.07);
    transform: translateY(-2px);
}

.riwayat-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    padding-bottom: 13px;
    border-bottom: 1px solid #f7e8e8;
    margin-bottom: 14px;
}

.kode {
    font-size: 13px;
    font-weight: 700;
    color: #991b1b;
}

.tanggal {
    font-size: 11px;
    color: #9b8585;
    margin-top: 4px;
}

/* STATUS */
.status {
    display: inline-block;
    padding: 7px 12px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 600;
}

.status.menunggu {
    background: #fff4d9;
    color: #a66b00;
}

.status.disetujui,
.status.selesai {
    background: #dcfce7;
    color: #15803d;
}

.status.ditolak {
    background: #fee2e2;
    color: #b91c1c;
}

.status.dipinjam {
    background: #dbeafe;
    color: #1d4ed8;
}

.status.menunggu_pengembalian {
    background: #f3e8ff;
    color: #7e22ce;
}

/* DETAIL */
.info-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 13px;
    margin-bottom: 15px;
}

.info-box {
    background: #fff8f8;
    padding: 12px;
    border-radius: 9px;
}

.info-box small {
    display: block;
    color: #a18b8b;
    font-size: 10px;
    margin-bottom: 5px;
}

.info-box strong {
    font-size: 12px;
    color: #493737;
}

.barang-title {
    font-size: 12px;
    font-weight: 700;
    color: #7f1d1d;
    margin-bottom: 9px;
}

.barang-list {
    list-style: none;
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.barang-list li {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    background: #fff7f7;
    padding: 10px 12px;
    border-radius: 8px;
    font-size: 11px;
    color: #654b4b;
}

.jumlah {
    color: #dc2626;
    font-weight: 700;
    white-space: nowrap;
}

.keperluan {
    margin-top: 14px;
    font-size: 11px;
    color: #806c6c;
    line-height: 1.7;
}

.catatan {
    margin-top: 12px;
    padding: 12px;
    border-radius: 9px;
    background: #fff7ed;
    border-left: 3px solid #f59e0b;
    font-size: 11px;
    color: #92400e;
    line-height: 1.7;
}

/* KOSONG */
.kosong {
    text-align: center;
    padding: 45px 15px;
    color: #998888;
}

.kosong .icon {
    font-size: 48px;
    margin-bottom: 12px;
}

.kosong h3 {
    color: #7f1d1d;
    margin-bottom: 7px;
}

/* ANIMASI */
@keyframes fadeUp {
    from {
        opacity: 0;
        transform: translateY(15px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

/* RESPONSIVE */
@media(max-width: 1000px) {
    .cards {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 650px) {
    .sidebar {
        width: 70px;
        padding: 20px 8px;
    }

    .logo {
        font-size: 12px;
        padding: 0;
        text-align: center;
    }

    .menu-title {
        display: none;
    }

    .menu a {
        font-size: 0;
        text-align: center;
        padding: 14px 2px;
    }

    .menu a::first-letter {
        font-size: 17px;
    }

    .menu a:hover,
    .menu a.active {
        transform: none;
    }

    .main {
        margin-left: 70px;
        padding: 18px 12px;
    }

    .topbar {
        align-items: flex-start;
        flex-direction: column;
    }

    .topbar h2 {
        font-size: 18px;
    }

    .cards {
        gap: 10px;
    }

    .card {
        padding: 14px;
    }

    .card h2 {
        font-size: 22px;
    }

    .welcome {
        padding: 22px;
    }

    .welcome::after {
        right: 10px;
        font-size: 55px;
    }

    .section {
        padding: 15px;
    }

    .search-form {
        flex-direction: column;
    }

    .info-grid {
        grid-template-columns: 1fr;
    }
}
</style>
</head>

<body>

<aside class="sidebar">

    <div class="logo">🔬 LabLoan</div>

    <div class="menu-title">MENU PELANGGAN</div>

    <nav class="menu">
       <a href="dashboard.php"><span>▦</span> Dashboard</a>
        <a href="daftar_barang.php"><span>📦</span> Daftar Barang</a>
        <a href="riwayat.php"><span>📋</span> Riwayat Peminjaman</a>
        <a href="nota.php"><span>🧾</span> Nota Peminjaman</a>
        <a href="barcode_peminjaman.php" class="active">
            <span>▤</span> Barcode Peminjaman
        </a>
        <a href="profil.php">👤 Profil Saya</a>

        <div class="menu-title">AKUN</div>
        <a href="../auth/logout.php">🚪 Logout</a>
    </nav>

</aside>

<main class="main">

    <div class="topbar">
        <h2>Riwayat Peminjaman</h2>

        <div class="user">
            👤 <?= e($_SESSION['nama'] ?? 'Pelanggan') ?> | Pelanggan
        </div>
    </div>

    <div class="welcome">
        <h2>Riwayat Peminjaman Saya 📋</h2>
        <p>Pantau semua pengajuan, status peminjaman, dan pengembalian barang Anda.</p>
    </div>

    <!-- STATISTIK -->
    <div class="cards">

        <div class="card">
            <div class="emoji">📚</div>
            <small>Total Peminjaman</small>
            <h2><?= (int)($statistik['total'] ?? 0) ?></h2>
        </div>

        <div class="card">
            <div class="emoji">⏳</div>
            <small>Menunggu</small>
            <h2><?= (int)($statistik['menunggu'] ?? 0) ?></h2>
        </div>

        <div class="card">
            <div class="emoji">📦</div>
            <small>Sedang Dipinjam</small>
            <h2><?= (int)($statistik['dipinjam'] ?? 0) ?></h2>
        </div>

        <div class="card">
            <div class="emoji">✅</div>
            <small>Selesai</small>
            <h2><?= (int)($statistik['selesai'] ?? 0) ?></h2>
        </div>

    </div>

    <div class="section">

        <h3>Daftar Riwayat Saya</h3>

        <!-- PENCARIAN -->
        <form method="GET" class="search-form">

            <?php if ($filter !== 'semua'): ?>
                <input type="hidden" name="status" value="<?= e($filter) ?>">
            <?php endif; ?>

            <input
                type="text"
                name="cari"
                placeholder="Cari kode peminjaman atau keperluan..."
                value="<?= e($cari) ?>"
            >

            <button type="submit" class="btn-search">
                🔍 Cari
            </button>

        </form>

        <!-- FILTER STATUS -->
        <div class="filter">

            <a href="riwayat.php"
               class="<?= $filter === 'semua' ? 'active' : '' ?>">
                Semua
            </a>

            <?php foreach ($statusValid as $status): ?>
                <a
                    href="?status=<?= e($status) ?>&cari=<?= urlencode($cari) ?>"
                    class="<?= $filter === $status ? 'active' : '' ?>"
                >
                    <?= e(labelStatus($status)) ?>
                </a>
            <?php endforeach; ?>

        </div>

        <!-- DAFTAR RIWAYAT -->
        <div class="riwayat-list">

            <?php if ($riwayat && mysqli_num_rows($riwayat) > 0): ?>

                <?php while ($row = mysqli_fetch_assoc($riwayat)): ?>

                    <?php
                    $peminjaman_id = (int)$row['id'];

                    $stmtBarang = mysqli_prepare(
                        $conn,
                        "SELECT
                            b.nama_barang,
                            dp.jumlah,
                            dp.kondisi_pinjam,
                            dp.kondisi_kembali
                         FROM detail_peminjaman dp
                         JOIN barang b ON dp.barang_id = b.id
                         WHERE dp.peminjaman_id = ?"
                    );

                    mysqli_stmt_bind_param(
                        $stmtBarang,
                        "i",
                        $peminjaman_id
                    );

                    mysqli_stmt_execute($stmtBarang);

                    $detailBarang = mysqli_stmt_get_result($stmtBarang);
                    ?>

                    <div class="riwayat-item">

                        <div class="riwayat-header">

                            <div>
                                <div class="kode">
                                    <?= e($row['kode_peminjaman']) ?>
                                </div>

                                <div class="tanggal">
                                    Diajukan:
                                    <?= !empty($row['created_at'])
                                        ? date('d-m-Y H:i', strtotime($row['created_at']))
                                        : '-' ?>
                                </div>
                            </div>

                            <span class="status <?= e($row['status']) ?>">
                                <?= e(labelStatus($row['status'])) ?>
                            </span>

                        </div>

                        <div class="info-grid">

                            <div class="info-box">
                                <small>Tanggal Pinjam</small>
                                <strong>
                                    <?= e(date('d-m-Y', strtotime($row['tanggal_pinjam']))) ?>
                                </strong>
                            </div>

                            <div class="info-box">
                                <small>Rencana Tanggal Kembali</small>
                                <strong>
                                    <?= e(date('d-m-Y', strtotime($row['tanggal_kembali']))) ?>
                                </strong>
                            </div>

                            <div class="info-box">
                                <small>Tanggal Pengembalian Aktual</small>
                                <strong>
                                    <?= !empty($row['tanggal_pengembalian'])
                                        ? e(date('d-m-Y', strtotime($row['tanggal_pengembalian'])))
                                        : 'Belum dikembalikan' ?>
                                </strong>
                            </div>

                            <div class="info-box">
                                <small>Status</small>
                                <strong><?= e(labelStatus($row['status'])) ?></strong>
                            </div>

                        </div>

                        <div class="barang-title">
                            📦 Barang yang Dipinjam
                        </div>

                        <ul class="barang-list">

                            <?php if ($detailBarang && mysqli_num_rows($detailBarang) > 0): ?>

                                <?php while ($item = mysqli_fetch_assoc($detailBarang)): ?>

                                    <li>
                                        <span>
                                            <?= e($item['nama_barang']) ?>
                                        </span>

                                        <span class="jumlah">
                                            <?= (int)$item['jumlah'] ?> unit
                                        </span>
                                    </li>

                                <?php endwhile; ?>

                            <?php else: ?>

                                <li>Detail barang tidak ditemukan.</li>

                            <?php endif; ?>

                        </ul>

                        <?php if (!empty($row['keperluan'])): ?>
                            <div class="keperluan">
                                <strong>Keperluan:</strong>
                                <?= nl2br(e($row['keperluan'])) ?>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($row['catatan'])): ?>
                            <div class="catatan">
                                <strong>📝 Catatan Petugas:</strong><br>
                                <?= nl2br(e($row['catatan'])) ?>
                            </div>
                        <?php endif; ?>

                    </div>

                <?php endwhile; ?>

            <?php else: ?>

                <div class="kosong">
                    <div class="icon">📭</div>
                    <h3>Belum Ada Riwayat Peminjaman</h3>
                    <p>
                        <?= $cari !== '' || $filter !== 'semua'
                            ? 'Tidak ditemukan peminjaman yang sesuai dengan pencarian atau filter.'
                            : 'Anda belum pernah mengajukan peminjaman barang.' ?>
                    </p>
                </div>

            <?php endif; ?>

        </div>

    </div>

</main>

</body>
</html>
