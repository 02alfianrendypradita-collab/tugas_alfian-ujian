
<?php
require_once "../config/koneksi.php";
require_once "../config/auth_check.php";

cekRole('admin');

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// =====================================
// CSRF TOKEN
// =====================================
if (empty($_SESSION['csrf_peminjaman'])) {
    $_SESSION['csrf_peminjaman'] = bin2hex(random_bytes(32));
}

$pesan = "";
$error = "";

$statusList = [
    'menunggu',
    'disetujui',
    'ditolak',
    'dipinjam',
    'menunggu_pengembalian',
    'selesai'
];

// =====================================
// UPDATE STATUS PEMINJAMAN
// =====================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {

    if (!hash_equals(
        $_SESSION['csrf_peminjaman'],
        $_POST['csrf'] ?? ''
    )) {
        $error = "Permintaan tidak valid. Silakan coba kembali.";
    } else {

        $id = (int)($_POST['id'] ?? 0);
        $status = $_POST['status'] ?? '';
        $catatan = trim($_POST['catatan'] ?? '');

        if ($id <= 0 || !in_array($status, $statusList, true)) {
            $error = "Data peminjaman atau status tidak valid.";
        } else {

            $stmt = mysqli_prepare(
                $conn,
                "UPDATE peminjaman
                 SET status = ?, catatan = ?
                 WHERE id = ?"
            );

            mysqli_stmt_bind_param(
                $stmt,
                "ssi",
                $status,
                $catatan,
                $id
            );

            if (mysqli_stmt_execute($stmt)) {
                $pesan = "Status peminjaman berhasil diperbarui.";
            } else {
                $error = "Gagal memperbarui status peminjaman.";
            }

            mysqli_stmt_close($stmt);
        }
    }
}

// =====================================
// STATISTIK
// =====================================
function hitung($conn, $sql) {
    $result = mysqli_query($conn, $sql);

    if (!$result) return 0;

    $data = mysqli_fetch_assoc($result);

    return (int)($data['total'] ?? 0);
}

$totalPeminjaman = hitung(
    $conn,
    "SELECT COUNT(*) AS total FROM peminjaman"
);

$totalMenunggu = hitung(
    $conn,
    "SELECT COUNT(*) AS total FROM peminjaman WHERE status='menunggu'"
);

$totalDisetujui = hitung(
    $conn,
    "SELECT COUNT(*) AS total FROM peminjaman
     WHERE status IN ('disetujui','dipinjam')"
);

$totalSelesai = hitung(
    $conn,
    "SELECT COUNT(*) AS total FROM peminjaman WHERE status='selesai'"
);

// =====================================
// FILTER DAN PENCARIAN
// =====================================
$cari = trim($_GET['cari'] ?? '');
$filterStatus = $_GET['status'] ?? '';

$sql = "
    SELECT
        p.*,
        u.nama AS nama_peminjam,
        u.username
    FROM peminjaman p
    JOIN users u ON p.user_id = u.id
    WHERE 1=1
";

$types = "";
$params = [];

if ($cari !== "") {
    $sql .= " AND (
        p.kode_peminjaman LIKE ?
        OR u.nama LIKE ?
        OR u.username LIKE ?
    )";

    $keyword = "%".$cari."%";

    $types .= "sss";
    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
}

if (in_array($filterStatus, $statusList, true)) {
    $sql .= " AND p.status = ?";
    $types .= "s";
    $params[] = $filterStatus;
}

$sql .= " ORDER BY p.created_at DESC";

$stmt = mysqli_prepare($conn, $sql);

if ($types !== "") {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

mysqli_stmt_execute($stmt);
$dataPeminjaman = mysqli_stmt_get_result($stmt);

// =====================================
// DETAIL PEMINJAMAN
// =====================================
$detailResult = mysqli_query($conn, "
    SELECT
        d.id,
        d.peminjaman_id,
        d.jumlah,
        d.kondisi_pinjam,
        d.kondisi_kembali,
        b.kode_barang,
        b.nama_barang
    FROM detail_peminjaman d
    JOIN barang b ON d.barang_id = b.id
    ORDER BY d.id ASC
");

$detailPeminjaman = [];

if ($detailResult) {
    while ($detail = mysqli_fetch_assoc($detailResult)) {
        $detailPeminjaman[$detail['peminjaman_id']][] = $detail;
    }
}

?>

<!DOCTYPE html>
<html lang="id">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Manajemen Peminjaman - LabLoan</title>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: Poppins, sans-serif;
}

body {
    background: #f3f6fb;
    color: #26374b;
}

.sidebar {
    width: 250px;
    background: #153d63;
    color: white;
    height: 100vh;
    position: fixed;
    padding: 25px 18px;
}

.logo {
    font-size: 25px;
    font-weight: 700;
    margin-bottom: 40px;
    padding-left: 12px;
}

.menu-title {
    font-size: 11px;
    color: #9db6ce;
    margin: 20px 12px 10px;
}

.menu a {
    display: block;
    color: #dbe8f5;
    text-decoration: none;
    padding: 13px 14px;
    border-radius: 9px;
    margin: 5px 0;
    font-size: 13px;
    transition: .3s;
}

.menu a:hover,
.menu a.active {
    background: #28618e;
    color: white;
}

.main {
    margin-left: 250px;
    padding: 30px;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 25px;
    gap: 12px;
}

.topbar h2 {
    font-size: 23px;
}

.user {
    background: white;
    padding: 11px 17px;
    border-radius: 10px;
    font-size: 13px;
}

.welcome {
    background: linear-gradient(120deg,#174d78,#287bb0);
    padding: 26px;
    border-radius: 16px;
    color: white;
    margin-bottom: 24px;
}

.welcome h2 {
    font-size: 22px;
    margin-bottom: 7px;
}

.welcome p {
    font-size: 13px;
    color: #d9ebfa;
}

.cards {
    display: grid;
    grid-template-columns: repeat(4,1fr);
    gap: 16px;
    margin-bottom: 24px;
}

.card {
    background: white;
    padding: 20px;
    border-radius: 14px;
    box-shadow: 0 4px 15px #183d630a;
}

.card small {
    color: #8795a6;
    font-size: 12px;
}

.card h2 {
    font-size: 27px;
    margin-top: 10px;
    color: #173e65;
}

.section {
    background: white;
    border-radius: 14px;
    padding: 22px;
    margin-bottom: 22px;
    box-shadow: 0 4px 15px #183d630a;
}

.section h3 {
    font-size: 17px;
    margin-bottom: 18px;
}

.alert {
    padding: 13px 16px;
    border-radius: 9px;
    margin-bottom: 18px;
    font-size: 13px;
}

.success {
    background: #e2f6e9;
    color: #187747;
}

.danger {
    background: #fee7e7;
    color: #b52c2c;
}

.filter {
    display: flex;
    gap: 10px;
    margin-bottom: 20px;
    flex-wrap: wrap;
}

input, select, textarea {
    padding: 11px 13px;
    border: 1px solid #dce4ee;
    border-radius: 8px;
    outline: none;
    font-size: 12px;
    background: white;
}

input:focus, select:focus, textarea:focus {
    border-color: #28618e;
}

.filter input {
    flex: 1;
    min-width: 180px;
}

button {
    border: none;
    padding: 10px 15px;
    border-radius: 8px;
    cursor: pointer;
    font-size: 12px;
    font-weight: 600;
    transition: .3s;
}

.btn-primary {
    background: #174d78;
    color: white;
}

.btn-primary:hover {
    background: #28618e;
}

.btn-reset {
    background: #edf0f4;
    color: #526174;
    text-decoration: none;
    padding: 10px 15px;
    border-radius: 8px;
    font-size: 12px;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

th, td {
    text-align: left;
    padding: 13px;
    border-bottom: 1px solid #edf0f4;
    font-size: 12px;
    vertical-align: top;
}

th {
    color: #8291a3;
    background: #f8fafc;
}

.status {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 11px;
    background: #fff4d9;
    color: #a66b00;
}

.status-disetujui,
.status-dipinjam {
    background: #e3efff;
    color: #245b9c;
}

.status-ditolak {
    background: #fee7e7;
    color: #b52c2c;
}

.status-selesai {
    background: #e2f6e9;
    color: #187747;
}

.status-menunggu_pengembalian {
    background: #f0eaff;
    color: #7044a3;
}

.action-btn {
    background: #e5effa;
    color: #174d78;
    margin-bottom: 5px;
}

.detail-box {
    display: none;
    background: #f8fafc;
    padding: 15px;
    border-radius: 10px;
    margin-top: 12px;
    min-width: 230px;
}

.detail-box p {
    font-size: 12px;
    margin-bottom: 7px;
}

.detail-box ul {
    padding-left: 18px;
    font-size: 12px;
}

.detail-box li {
    margin-bottom: 5px;
}

.form-status {
    min-width: 230px;
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.form-status select,
.form-status textarea {
    width: 100%;
}

.form-status textarea {
    min-height: 65px;
    resize: vertical;
}

.logout {
    color: #ffb7b7 !important;
}

@media(max-width:1100px) {
    .cards {
        grid-template-columns: repeat(2,1fr);
    }
}

@media(max-width:650px) {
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

    .main {
        margin-left: 70px;
        padding: 18px 12px;
    }

    .cards {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .card {
        padding: 14px;
    }

    .card h2 {
        font-size: 21px;
    }

    .topbar h2 {
        font-size: 17px;
    }

    .user {
        font-size: 10px;
        padding: 9px;
    }

    .welcome {
        padding: 20px;
    }

    .welcome h2 {
        font-size: 18px;
    }
}
</style>

</head>

<body>

<!-- SIDEBAR -->
<aside class="sidebar">

    <div class="logo">🔬 LabLoan</div>

    <div class="menu-title">MENU UTAMA</div>

    <nav class="menu">
        <a href="dashboard.php">🏠 Dashboard</a>
        <a href="pengguna.php">👥 Pengguna</a>
        <a href="barang.php">📦 Data Barang</a>
        <a href="barcode_barang.php">🏷️ Barcode Barang</a>
        <a href="kategori.php">📁 Kategori</a>
        <a class="active" href="peminjaman.php">📋 Peminjaman</a>
        <a href="laporan.php">📊 Laporan</a>

        <div class="menu-title">AKUN</div>
        <a class="logout" href="../auth/logout.php">🚪 Logout</a>
    </nav>

</aside>

<!-- MAIN -->
<main class="main">

    <div class="topbar">
        <h2>Manajemen Peminjaman</h2>

        <div class="user">
            👤 <?= e($_SESSION['nama']) ?> | Admin
        </div>
    </div>

    <div class="welcome">
        <h2>Kelola Peminjaman Barang 📋</h2>
        <p>
            Pantau pengajuan peminjaman, periksa barang yang dipinjam,
            dan kelola status peminjaman laboratorium.
        </p>
    </div>

    <?php if ($pesan): ?>
        <div class="alert success">
            ✅ <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert danger">
            ⚠️ <?= e($error) ?>
        </div>
    <?php endif; ?>

    <!-- STATISTIK -->
    <div class="cards">

        <div class="card">
            <div style="font-size:24px">📋</div>
            <small>Total Peminjaman</small>
            <h2><?= $totalPeminjaman ?></h2>
        </div>

        <div class="card">
            <div style="font-size:24px">⏳</div>
            <small>Menunggu Persetujuan</small>
            <h2><?= $totalMenunggu ?></h2>
        </div>

        <div class="card">
            <div style="font-size:24px">📦</div>
            <small>Disetujui / Dipinjam</small>
            <h2><?= $totalDisetujui ?></h2>
        </div>

        <div class="card">
            <div style="font-size:24px">✅</div>
            <small>Peminjaman Selesai</small>
            <h2><?= $totalSelesai ?></h2>
        </div>

    </div>

    <!-- DAFTAR PEMINJAMAN -->
    <div class="section">

        <h3>📋 Daftar Seluruh Peminjaman</h3>

        <form method="GET" class="filter">

            <input
                type="text"
                name="cari"
                placeholder="Cari kode atau nama peminjam..."
                value="<?= e($cari) ?>"
            >

            <select name="status">
                <option value="">Semua Status</option>

                <?php foreach ($statusList as $s): ?>
                    <option value="<?= e($s) ?>"
                        <?= $filterStatus === $s ? 'selected' : '' ?>>
                        <?= e(ucwords(str_replace('_', ' ', $s))) ?>
                    </option>
                <?php endforeach; ?>

            </select>

            <button type="submit" class="btn-primary">
                Cari Data
            </button>

            <a href="peminjaman.php" class="btn-reset">
                Reset
            </a>

        </form>

        <div class="table-wrap">

            <table>

                <thead>
                    <tr>
                        <th>No</th>
                        <th>Kode Peminjaman</th>
                        <th>Nama Peminjam</th>
                        <th>Tanggal Pinjam</th>
                        <th>Tanggal Kembali</th>
                        <th>Status</th>
                        <th>Detail Barang</th>
                        <th>Kelola Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($dataPeminjaman && mysqli_num_rows($dataPeminjaman) > 0): ?>

                    <?php $no = 1; ?>

                    <?php while ($row = mysqli_fetch_assoc($dataPeminjaman)): ?>

                        <tr>

                            <td><?= $no++ ?></td>

                            <td>
                                <strong><?= e($row['kode_peminjaman']) ?></strong>
                            </td>

                            <td>
                                <?= e($row['nama_peminjam']) ?>
                                <br>
                                <small>@<?= e($row['username']) ?></small>
                            </td>

                            <td><?= e($row['tanggal_pinjam']) ?></td>

                            <td><?= e($row['tanggal_kembali']) ?></td>

                            <td>
                                <span class="status status-<?= e($row['status']) ?>">
                                    <?= e(ucwords(str_replace('_', ' ', $row['status']))) ?>
                                </span>
                            </td>

                            <td>

                                <button
                                    type="button"
                                    class="action-btn"
                                    onclick="toggleDetail('detail<?= (int)$row['id'] ?>')"
                                >
                                    Lihat Detail
                                </button>

                                <div
                                    class="detail-box"
                                    id="detail<?= (int)$row['id'] ?>"
                                >

                                    <strong>Keperluan:</strong>

                                    <p><?= nl2br(e($row['keperluan'] ?? '-')) ?></p>

                                    <strong>Daftar Barang:</strong>

                                    <?php
                                    $items = $detailPeminjaman[$row['id']] ?? [];
                                    ?>

                                    <?php if (count($items) > 0): ?>

                                        <ul>
                                            <?php foreach ($items as $item): ?>
                                                <li>
                                                    <?= e($item['nama_barang']) ?>
                                                    (<?= e($item['kode_barang']) ?>)
                                                    - <?= (int)$item['jumlah'] ?> unit
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>

                                    <?php else: ?>

                                        <p>Belum ada detail barang.</p>

                                    <?php endif; ?>

                                    <br>

                                    <strong>Catatan Admin:</strong>
                                    <p><?= e($row['catatan'] ?: '-') ?></p>

                                </div>

                            </td>

                            <td>

                                <form method="POST" class="form-status"
                                    onsubmit="return confirm('Simpan perubahan status peminjaman?')">

                                    <input
                                        type="hidden"
                                        name="csrf"
                                        value="<?= e($_SESSION['csrf_peminjaman']) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="id"
                                        value="<?= (int)$row['id'] ?>"
                                    >

                                    <select name="status" required>

                                        <?php foreach ($statusList as $s): ?>

                                            <option
                                                value="<?= e($s) ?>"
                                                <?= $row['status'] === $s ? 'selected' : '' ?>
                                            >
                                                <?= e(ucwords(str_replace('_', ' ', $s))) ?>
                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                    <textarea
                                        name="catatan"
                                        placeholder="Catatan Admin..."
                                    ><?= e($row['catatan'] ?? '') ?></textarea>

                                    <button
                                        type="submit"
                                        name="update_status"
                                        class="btn-primary"
                                    >
                                        Simpan Status
                                    </button>

                                </form>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="8" style="text-align:center;padding:30px">
                            Belum ada data peminjaman.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</main>

<script>
function toggleDetail(id) {

    const box = document.getElementById(id);

    if (box.style.display === 'block') {
        box.style.display = 'none';
    } else {
        box.style.display = 'block';
    }

}
</script>

</body>
</html>
