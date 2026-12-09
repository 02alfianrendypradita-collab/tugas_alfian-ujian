
<?php
require_once "../config/koneksi.php";
require_once "../config/auth_check.php";

cekRole('pelanggan');

$user_id = (int) $_SESSION['user_id'];

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$pesanPinjam = '';
$tipePesan = 'error';

// TOKEN KEAMANAN
if (empty($_SESSION['csrf_pinjam'])) {
    $_SESSION['csrf_pinjam'] = bin2hex(random_bytes(32));
}

// =====================================
// PROSES PENGAJUAN PEMINJAMAN
// =====================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajukan_peminjaman'])) {

    $token = $_POST['csrf_token'] ?? '';
    $barang_id = (int)($_POST['barang_id'] ?? 0);
    $jumlah = (int)($_POST['jumlah'] ?? 0);
    $tanggal_pinjam = $_POST['tanggal_pinjam'] ?? '';
    $tanggal_kembali = $_POST['tanggal_kembali'] ?? '';
    $keperluan = trim($_POST['keperluan'] ?? '');

    if (!hash_equals($_SESSION['csrf_pinjam'], $token)) {
        $pesanPinjam = "Permintaan tidak valid. Silakan muat ulang halaman.";
    } elseif (
        $barang_id <= 0 ||
        $jumlah <= 0 ||
        $tanggal_pinjam === '' ||
        $tanggal_kembali === '' ||
        $keperluan === ''
    ) {
        $pesanPinjam = "Semua data peminjaman wajib diisi.";
    } elseif ($tanggal_kembali < $tanggal_pinjam) {
        $pesanPinjam = "Tanggal pengembalian tidak boleh sebelum tanggal peminjaman.";
    } else {
        try {
            mysqli_begin_transaction($conn);

            // CEK BARANG DAN STOK
            $stmtBarang = mysqli_prepare(
                $conn,
                "SELECT id, stok, kondisi
                 FROM barang
                 WHERE id = ?
                 FOR UPDATE"
            );

            mysqli_stmt_bind_param($stmtBarang, "i", $barang_id);
            mysqli_stmt_execute($stmtBarang);
            $barang = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtBarang));

            if (!$barang) {
                throw new Exception("Barang tidak ditemukan.");
            }

            if ($barang['kondisi'] !== 'baik' || $jumlah > (int)$barang['stok']) {
                throw new Exception("Stok barang tidak mencukupi atau kondisi barang tidak tersedia.");
            }

            // BUAT KODE PEMINJAMAN
            $kode = 'PJM-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

            // SIMPAN DATA PEMINJAMAN
            $stmtPinjam = mysqli_prepare(
                $conn,
                "INSERT INTO peminjaman
                (kode_peminjaman, user_id, tanggal_pinjam,
                 tanggal_kembali, keperluan, status)
                VALUES (?, ?, ?, ?, ?, 'menunggu')"
            );

            mysqli_stmt_bind_param(
                $stmtPinjam,
                "sisss",
                $kode,
                $user_id,
                $tanggal_pinjam,
                $tanggal_kembali,
                $keperluan
            );

            if (!mysqli_stmt_execute($stmtPinjam)) {
                throw new Exception("Gagal menyimpan pengajuan peminjaman.");
            }

            $peminjaman_id = mysqli_insert_id($conn);

            // SIMPAN DETAIL PEMINJAMAN
            $stmtDetail = mysqli_prepare(
                $conn,
                "INSERT INTO detail_peminjaman
                (peminjaman_id, barang_id, jumlah)
                VALUES (?, ?, ?)"
            );

            mysqli_stmt_bind_param(
                $stmtDetail,
                "iii",
                $peminjaman_id,
                $barang_id,
                $jumlah
            );

            if (!mysqli_stmt_execute($stmtDetail)) {
                throw new Exception("Gagal menyimpan detail peminjaman.");
            }

            mysqli_commit($conn);

            $_SESSION['csrf_pinjam'] = bin2hex(random_bytes(32));
            $pesanPinjam = "Pengajuan berhasil dikirim! Kode peminjaman: " . $kode;
            $tipePesan = 'success';

        } catch (Throwable $e) {
            mysqli_rollback($conn);
            $pesanPinjam = $e->getMessage();
        }
    }
}

// =====================================
// PENCARIAN DAN FILTER
// =====================================
$cari = trim($_GET['cari'] ?? '');
$kategoriFilter = (int)($_GET['kategori_id'] ?? 0);

$kategoriQuery = mysqli_query(
    $conn,
    "SELECT id, nama_kategori FROM kategori ORDER BY nama_kategori ASC"
);

$sql = "SELECT b.*, k.nama_kategori
        FROM barang b
        LEFT JOIN kategori k ON b.kategori_id = k.id
        WHERE 1=1";

if ($cari !== '') {
    $sql .= " AND (
        b.nama_barang LIKE '%" . mysqli_real_escape_string($conn, $cari) . "%'
        OR b.kode_barang LIKE '%" . mysqli_real_escape_string($conn, $cari) . "%'
        OR b.kode_aset LIKE '%" . mysqli_real_escape_string($conn, $cari) . "%'
    )";
}

if ($kategoriFilter > 0) {
    $sql .= " AND b.kategori_id = " . $kategoriFilter;
}

$sql .= " ORDER BY b.nama_barang ASC";

$dataBarang = mysqli_query($conn, $sql);

// =====================================
// STATISTIK BARANG
// =====================================
$stat = mysqli_query(
    $conn,
    "SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN kondisi = 'baik' AND stok > 0 THEN 1 ELSE 0 END) AS tersedia,
        SUM(CASE WHEN kondisi <> 'baik' THEN 1 ELSE 0 END) AS rusak,
        COALESCE(SUM(stok), 0) AS total_stok
     FROM barang"
);

$statistik = mysqli_fetch_assoc($stat);
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Daftar Barang - LabLoan</title>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Poppins', sans-serif;
    background: #fff7f7;
    color: #292929;
}

.container {
    max-width: 1250px;
    margin: auto;
    padding: 35px 25px;
}

.header {
    background: linear-gradient(120deg, #991b1b, #dc2626, #ef4444);
    padding: 35px;
    border-radius: 22px;
    color: white;
    margin-bottom: 28px;
    box-shadow: 0 12px 30px rgba(220,38,38,.18);
    animation: muncul .6s ease;
}

.header h1 {
    font-size: 27px;
    margin-bottom: 8px;
}

.header p {
    color: #ffe4e4;
    font-size: 14px;
}

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 28px;
}

.stat-card {
    background: white;
    padding: 22px;
    border-radius: 17px;
    box-shadow: 0 5px 20px rgba(0,0,0,.04);
    border: 1px solid #fee2e2;
    transition: .3s;
}

.stat-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 12px 25px rgba(220,38,38,.10);
}

.stat-card span {
    color: #777;
    font-size: 12px;
}

.stat-card h2 {
    color: #dc2626;
    font-size: 27px;
    margin-top: 7px;
}

.toolbar {
    background: white;
    padding: 20px;
    border-radius: 17px;
    margin-bottom: 25px;
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    border: 1px solid #fee2e2;
}

.toolbar input,
.toolbar select {
    flex: 1;
    min-width: 180px;
    padding: 12px 15px;
    border: 1px solid #e5caca;
    border-radius: 10px;
    outline: none;
    font-family: inherit;
}

.toolbar input:focus,
.toolbar select:focus {
    border-color: #dc2626;
}

.btn {
    border: none;
    padding: 12px 19px;
    border-radius: 10px;
    background: #dc2626;
    color: white;
    font-family: inherit;
    font-weight: 600;
    cursor: pointer;
    transition: .3s;
}

.btn:hover {
    background: #991b1b;
    transform: translateY(-2px);
}

.btn-reset {
    background: #f3f4f6;
    color: #444;
    text-decoration: none;
    padding: 12px 18px;
    border-radius: 10px;
    font-size: 13px;
}

.section-title {
    margin-bottom: 18px;
    font-size: 19px;
}

.product-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
}

.product-card {
    background: white;
    border-radius: 18px;
    padding: 22px;
    border: 1px solid #fee2e2;
    box-shadow: 0 5px 20px rgba(0,0,0,.035);
    transition: .3s;
    animation: muncul .5s ease;
}

.product-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 12px 25px rgba(220,38,38,.10);
}

.product-icon {
    width: 52px;
    height: 52px;
    background: #fee2e2;
    color: #dc2626;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 14px;
    font-size: 25px;
    margin-bottom: 15px;
}

.product-card h3 {
    font-size: 17px;
    margin-bottom: 8px;
}

.kode {
    color: #888;
    font-size: 11px;
    margin-bottom: 15px;
}

.info {
    display: flex;
    justify-content: space-between;
    padding: 8px 0;
    border-bottom: 1px solid #f5eeee;
    font-size: 12px;
}

.info span:first-child {
    color: #888;
}

.info strong {
    text-align: right;
}

.status {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 600;
}

.tersedia {
    background: #dcfce7;
    color: #15803d;
}

.tidak {
    background: #fee2e2;
    color: #b91c1c;
}

.form-pinjam {
    margin-top: 18px;
    padding-top: 17px;
    border-top: 1px dashed #e8caca;
}

.form-pinjam h4 {
    color: #b91c1c;
    font-size: 14px;
    margin-bottom: 12px;
}

.form-pinjam label {
    display: block;
    font-size: 11px;
    color: #666;
    margin: 9px 0 5px;
}

.form-pinjam input,
.form-pinjam textarea {
    width: 100%;
    padding: 10px;
    border: 1px solid #e5caca;
    border-radius: 9px;
    font-family: inherit;
    font-size: 12px;
    outline: none;
}

.form-pinjam input:focus,
.form-pinjam textarea:focus {
    border-color: #dc2626;
}

.form-pinjam textarea {
    resize: vertical;
    min-height: 65px;
}

.form-pinjam button {
    width: 100%;
    margin-top: 13px;
}

.pesan {
    padding: 15px 18px;
    border-radius: 12px;
    margin-bottom: 22px;
    font-size: 13px;
}

.pesan.success {
    background: #dcfce7;
    color: #166534;
    border: 1px solid #bbf7d0;
}

.pesan.error {
    background: #fee2e2;
    color: #991b1b;
    border: 1px solid #fecaca;
}

.kosong {
    background: white;
    padding: 45px;
    border-radius: 17px;
    text-align: center;
    color: #888;
    grid-column: 1 / -1;
}

@keyframes muncul {
    from {
        opacity: 0;
        transform: translateY(15px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@media(max-width: 900px) {
    .stats {
        grid-template-columns: repeat(2, 1fr);
    }

    .product-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 600px) {
    .container {
        padding: 20px 14px;
    }

    .header {
        padding: 25px;
    }

    .header h1 {
        font-size: 21px;
    }

    .stats,
    .product-grid {
        grid-template-columns: 1fr;
    }

    .toolbar {
        flex-direction: column;
    }

    .toolbar input,
    .toolbar select {
        width: 100%;
    }
}
</style>
</head>

<body>

<div class="container">

    <div class="header">
        <h1>Daftar Barang</h1>
        <p>Temukan barang laboratorium yang kamu butuhkan dan ajukan peminjaman dengan mudah.</p>
    </div>

    <?php if ($pesanPinjam !== ''): ?>
        <div class="pesan <?= e($tipePesan) ?>">
            <?= e($pesanPinjam) ?>
        </div>
    <?php endif; ?>

    <div class="stats">
        <div class="stat-card">
            <span>Total Jenis Barang</span>
            <h2><?= (int)$statistik['total'] ?></h2>
        </div>

        <div class="stat-card">
            <span>Barang Tersedia</span>
            <h2><?= (int)$statistik['tersedia'] ?></h2>
        </div>

        <div class="stat-card">
            <span>Barang Rusak</span>
            <h2><?= (int)$statistik['rusak'] ?></h2>
        </div>

        <div class="stat-card">
            <span>Total Stok</span>
            <h2><?= (int)$statistik['total_stok'] ?></h2>
        </div>
    </div>

    <form method="GET" class="toolbar">
        <input
            type="text"
            name="cari"
            placeholder="Cari nama atau kode barang..."
            value="<?= e($cari) ?>"
        >

        <select name="kategori_id">
            <option value="0">Semua Kategori</option>
            <?php while ($kat = mysqli_fetch_assoc($kategoriQuery)): ?>
                <option
                    value="<?= (int)$kat['id'] ?>"
                    <?= $kategoriFilter === (int)$kat['id'] ? 'selected' : '' ?>
                >
                    <?= e($kat['nama_kategori']) ?>
                </option>
            <?php endwhile; ?>
        </select>

        <button type="submit" class="btn">Cari Barang</button>
        <a href="daftar_barang.php" class="btn-reset">Reset</a>
    </form>

    <h2 class="section-title">Katalog Barang Laboratorium</h2>

    <div class="product-grid">

        <?php if ($dataBarang && mysqli_num_rows($dataBarang) > 0): ?>

            <?php while ($barang = mysqli_fetch_assoc($dataBarang)): ?>

                <?php
                $tersedia = (
                    strtolower($barang['kondisi']) === 'baik' &&
                    (int)$barang['stok'] > 0
                );
                ?>

                <div class="product-card">

                    <div class="product-icon">▣</div>

                    <h3><?= e($barang['nama_barang']) ?></h3>

                    <div class="kode">
                        Kode: <?= e($barang['kode_barang']) ?>
                        <?php if (!empty($barang['kode_aset'])): ?>
                            | Aset: <?= e($barang['kode_aset']) ?>
                        <?php endif; ?>
                    </div>

                    <div class="info">
                        <span>Kategori</span>
                        <strong><?= e($barang['nama_kategori'] ?? '-') ?></strong>
                    </div>

                    <div class="info">
                        <span>Lokasi</span>
                        <strong><?= e($barang['lokasi'] ?? '-') ?></strong>
                    </div>

                    <div class="info">
                        <span>Stok</span>
                        <strong><?= (int)$barang['stok'] ?> unit</strong>
                    </div>

                    <div class="info">
                        <span>Kondisi</span>
                        <strong><?= e(ucfirst($barang['kondisi'])) ?></strong>
                    </div>

                    <div style="margin-top:13px;">
                        <?php if ($tersedia): ?>
                            <span class="status tersedia">Tersedia</span>
                        <?php else: ?>
                            <span class="status tidak">Tidak Tersedia</span>
                        <?php endif; ?>
                    </div>

                    <?php if ($tersedia): ?>

                        <form method="POST" class="form-pinjam">

                            <h4>Ajukan Peminjaman</h4>

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e($_SESSION['csrf_pinjam']) ?>"
                            >

                            <input
                                type="hidden"
                                name="barang_id"
                                value="<?= (int)$barang['id'] ?>"
                            >

                            <label>Jumlah Barang</label>
                            <input
                                type="number"
                                name="jumlah"
                                min="1"
                                max="<?= (int)$barang['stok'] ?>"
                                value="1"
                                required
                            >

                            <label>Tanggal Peminjaman</label>
                            <input
                                type="date"
                                name="tanggal_pinjam"
                                min="<?= date('Y-m-d') ?>"
                                required
                            >

                            <label>Tanggal Pengembalian</label>
                            <input
                                type="date"
                                name="tanggal_kembali"
                                min="<?= date('Y-m-d') ?>"
                                required
                            >

                            <label>Keperluan Peminjaman</label>
                            <textarea
                                name="keperluan"
                                placeholder="Tuliskan keperluan peminjaman..."
                                required
                            ></textarea>

                            <button
                                type="submit"
                                name="ajukan_peminjaman"
                                class="btn"
                            >
                                Ajukan Peminjaman
                            </button>

                        </form>

                    <?php else: ?>

                        <button class="btn" disabled
                            style="width:100%;margin-top:18px;background:#aaa;cursor:not-allowed;">
                            Barang Tidak Tersedia
                        </button>

                    <?php endif; ?>

                </div>

            <?php endwhile; ?>

        <?php else: ?>

            <div class="kosong">
                <h3>Barang Tidak Ditemukan</h3>
                <p>Coba gunakan kata kunci pencarian yang berbeda.</p>
            </div>

        <?php endif; ?>

    </div>

</div>

</body>
</html>
