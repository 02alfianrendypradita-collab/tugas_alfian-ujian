
<?php
require_once "../config/koneksi.php";
require_once "../config/auth_check.php";

cekRole('petugas');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_permintaan'])) {
    $_SESSION['csrf_permintaan'] = bin2hex(random_bytes(32));
}

$pesan = '';
$jenisPesan = 'success';

// ==========================================
// PROSES SETUJUI / TOLAK PERMINTAAN
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';
    $peminjaman_id = (int)($_POST['peminjaman_id'] ?? 0);
    $aksi = $_POST['aksi'] ?? '';
    $catatan = trim($_POST['catatan'] ?? '');

    if (
        !hash_equals($_SESSION['csrf_permintaan'], $token) ||
        $peminjaman_id <= 0
    ) {
        $pesan = "Permintaan tidak valid. Silakan muat ulang halaman.";
        $jenisPesan = 'error';

    } elseif (!in_array($aksi, ['setujui', 'tolak'], true)) {
        $pesan = "Aksi tidak dikenali.";
        $jenisPesan = 'error';

    } else {

        try {
            mysqli_begin_transaction($conn);

            $stmt = mysqli_prepare(
                $conn,
                "SELECT id, status
                 FROM peminjaman
                 WHERE id = ?
                 FOR UPDATE"
            );

            mysqli_stmt_bind_param($stmt, "i", $peminjaman_id);
            mysqli_stmt_execute($stmt);

            $peminjaman = mysqli_fetch_assoc(
                mysqli_stmt_get_result($stmt)
            );

            if (!$peminjaman) {
                throw new Exception("Data peminjaman tidak ditemukan.");
            }

            if ($peminjaman['status'] !== 'menunggu') {
                throw new Exception("Permintaan ini sudah diproses sebelumnya.");
            }

            // ==================================
            // JIKA PETUGAS MENYETUJUI
            // ==================================
            if ($aksi === 'setujui') {

                $stmtDetail = mysqli_prepare(
                    $conn,
                    "SELECT
                        dp.barang_id,
                        dp.jumlah,
                        b.nama_barang,
                        b.stok,
                        b.kondisi
                     FROM detail_peminjaman dp
                     JOIN barang b ON dp.barang_id = b.id
                     WHERE dp.peminjaman_id = ?
                     FOR UPDATE"
                );

                mysqli_stmt_bind_param($stmtDetail, "i", $peminjaman_id);
                mysqli_stmt_execute($stmtDetail);

                $resultDetail = mysqli_stmt_get_result($stmtDetail);
                $daftarBarang = [];

                while ($detail = mysqli_fetch_assoc($resultDetail)) {
                    $daftarBarang[] = $detail;
                }

                if (count($daftarBarang) === 0) {
                    throw new Exception("Detail barang peminjaman tidak ditemukan.");
                }

                // CEK STOK DAN KONDISI BARANG
                foreach ($daftarBarang as $detail) {

                    if (strtolower($detail['kondisi']) !== 'baik') {
                        throw new Exception(
                            "Barang " . $detail['nama_barang'] .
                            " tidak dalam kondisi baik."
                        );
                    }

                    if ((int)$detail['stok'] < (int)$detail['jumlah']) {
                        throw new Exception(
                            "Stok barang " . $detail['nama_barang'] .
                            " tidak mencukupi."
                        );
                    }
                }

                // KURANGI STOK
                $stmtStok = mysqli_prepare(
                    $conn,
                    "UPDATE barang
                     SET stok = stok - ?
                     WHERE id = ? AND stok >= ?"
                );

                foreach ($daftarBarang as $detail) {

                    $jumlah = (int)$detail['jumlah'];
                    $barang_id = (int)$detail['barang_id'];

                    mysqli_stmt_bind_param(
                        $stmtStok,
                        "iii",
                        $jumlah,
                        $barang_id,
                        $jumlah
                    );

                    if (
                        !mysqli_stmt_execute($stmtStok) ||
                        mysqli_stmt_affected_rows($stmtStok) !== 1
                    ) {
                        throw new Exception("Gagal memperbarui stok barang.");
                    }
                }

                $statusBaru = 'disetujui';

            } else {

                // JIKA DITOLAK
                $statusBaru = 'ditolak';

                if ($catatan === '') {
                    $catatan = 'Permintaan peminjaman ditolak oleh petugas.';
                }
            }

            // SIMPAN STATUS DAN PETUGAS
            $petugas_id = (int)$_SESSION['user_id'];

            $stmtUpdate = mysqli_prepare(
                $conn,
                "UPDATE peminjaman
                 SET status = ?, petugas_id = ?, catatan = ?
                 WHERE id = ? AND status = 'menunggu'"
            );

            mysqli_stmt_bind_param(
                $stmtUpdate,
                "sisi",
                $statusBaru,
                $petugas_id,
                $catatan,
                $peminjaman_id
            );

            if (
                !mysqli_stmt_execute($stmtUpdate) ||
                mysqli_stmt_affected_rows($stmtUpdate) !== 1
            ) {
                throw new Exception("Gagal memperbarui status peminjaman.");
            }

            mysqli_commit($conn);

            $_SESSION['csrf_permintaan'] = bin2hex(random_bytes(32));

            $pesan = $aksi === 'setujui'
                ? "Permintaan berhasil disetujui. Stok barang telah diperbarui."
                : "Permintaan peminjaman berhasil ditolak.";

            $jenisPesan = 'success';

        } catch (Throwable $err) {

            mysqli_rollback($conn);

            $pesan = $err->getMessage();
            $jenisPesan = 'error';
        }
    }
}

// ==========================================
// AMBIL DATA PERMINTAAN
// ==========================================
$filter = $_GET['status'] ?? 'semua';

$sql = "
    SELECT
        p.*,
        u.nama AS nama_peminjam
    FROM peminjaman p
    JOIN users u ON p.user_id = u.id
";

$statusValid = [
    'menunggu',
    'disetujui',
    'ditolak',
    'dipinjam',
    'menunggu_pengembalian',
    'selesai'
];

if (in_array($filter, $statusValid, true)) {
    $sql .= " WHERE p.status = '" .
        mysqli_real_escape_string($conn, $filter) . "'";
}

$sql .= " ORDER BY p.created_at DESC";

$permintaan = mysqli_query($conn, $sql);

// ==========================================
// STATISTIK
// ==========================================
function hitungStatus($conn, $status) {
    $stmt = mysqli_prepare(
        $conn,
        "SELECT COUNT(*) AS total FROM peminjaman WHERE status = ?"
    );

    mysqli_stmt_bind_param($stmt, "s", $status);
    mysqli_stmt_execute($stmt);

    $data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    return (int)($data['total'] ?? 0);
}

$totalMenunggu = hitungStatus($conn, 'menunggu');
$totalDisetujui = hitungStatus($conn, 'disetujui');
$totalDitolak = hitungStatus($conn, 'ditolak');
$totalDipinjam = hitungStatus($conn, 'dipinjam');
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Permintaan Peminjaman - LabLoan</title>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: 'Poppins', sans-serif;
}

body {
    background: #f3f6fb;
    color: #263b3c;
}

/* SIDEBAR */
.sidebar {
    width: 250px;
    height: 100vh;
    position: fixed;
    padding: 25px 18px;
    background: linear-gradient(180deg, #174d55, #17636a, #287b78);
    color: white;
    z-index: 10;
    box-shadow: 5px 0 20px rgba(23,77,85,.10);
}

.logo {
    font-size: 25px;
    font-weight: 800;
    margin-bottom: 40px;
    padding-left: 12px;
}

.menu-title {
    font-size: 10px;
    color: #a9d5d1;
    margin: 20px 12px 10px;
    letter-spacing: 1px;
}

.menu a {
    display: block;
    color: #e0f2f1;
    text-decoration: none;
    padding: 13px 14px;
    border-radius: 10px;
    margin: 6px 0;
    font-size: 13px;
    transition: .3s;
}

.menu a:hover,
.menu a.active {
    background: rgba(255,255,255,.17);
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
    color: #174d55;
}

.user {
    background: white;
    padding: 11px 17px;
    border-radius: 10px;
    font-size: 12px;
    border: 1px solid #dcebe9;
    box-shadow: 0 3px 12px rgba(0,0,0,.03);
}

/* WELCOME */
.welcome {
    background: linear-gradient(120deg, #17545b, #207b78, #27958c);
    color: white;
    padding: 27px;
    border-radius: 17px;
    margin-bottom: 25px;
    box-shadow: 0 10px 25px rgba(23,84,91,.15);
    position: relative;
    overflow: hidden;
    animation: fadeUp .6s ease;
}

.welcome::after {
    content: "📋";
    position: absolute;
    right: 35px;
    top: 10px;
    font-size: 75px;
    opacity: .15;
    transform: rotate(-12deg);
}

.welcome h2 {
    font-size: 22px;
    margin-bottom: 7px;
}

.welcome p {
    font-size: 13px;
    color: #d7f3ef;
}

/* CARDS */
.cards {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 17px;
    margin-bottom: 25px;
}

.card {
    background: white;
    padding: 21px;
    border-radius: 15px;
    border: 1px solid #e0eeec;
    box-shadow: 0 4px 15px rgba(0,0,0,.03);
    transition: .3s;
    animation: fadeUp .7s ease;
}

.card:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 25px rgba(23,84,91,.09);
}

.card small {
    font-size: 12px;
    color: #829b9a;
}

.card h2 {
    font-size: 27px;
    color: #17635f;
    margin-top: 8px;
}

.emoji {
    font-size: 24px;
    margin-bottom: 8px;
}

/* SECTION */
.section {
    background: white;
    border: 1px solid #e0eeec;
    border-radius: 16px;
    padding: 22px;
    box-shadow: 0 4px 15px rgba(0,0,0,.03);
    animation: fadeUp .8s ease;
}

.section h3 {
    font-size: 17px;
    color: #174d55;
    margin-bottom: 18px;
}

/* ALERT */
.alert {
    padding: 14px 17px;
    border-radius: 11px;
    margin-bottom: 20px;
    font-size: 13px;
    animation: fadeUp .3s ease;
}

.alert.success {
    background: #dcfce7;
    color: #166534;
    border: 1px solid #bbf7d0;
}

.alert.error {
    background: #fee2e2;
    color: #991b1b;
    border: 1px solid #fecaca;
}

/* FILTER */
.filter {
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
    margin-bottom: 20px;
}

.filter a {
    padding: 9px 14px;
    text-decoration: none;
    background: #e8f3f1;
    color: #17635f;
    border-radius: 9px;
    font-size: 11px;
    font-weight: 600;
    transition: .25s;
}

.filter a.active,
.filter a:hover {
    background: #287b78;
    color: white;
    box-shadow: 0 4px 10px rgba(40,123,120,.18);
}

/* TABLE */
.table-wrap {
    overflow-x: auto;
    border-radius: 10px;
}

table {
    width: 100%;
    min-width: 750px;
    border-collapse: collapse;
}

th, td {
    text-align: left;
    padding: 13px;
    border-bottom: 1px solid #edf2f1;
    font-size: 11px;
    vertical-align: top;
}

th {
    background: #edf6f4;
    color: #527675;
    font-weight: 600;
}

td {
    color: #435c5b;
}

tbody tr {
    transition: .2s;
}

tbody tr:hover {
    background: #f8fbfa;
}

/* STATUS */
.status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 600;
    background: #f3f4f6;
    color: #555;
    white-space: nowrap;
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

/* BUTTON */
.btn {
    border: none;
    padding: 9px 11px;
    border-radius: 8px;
    font-size: 10px;
    font-weight: 600;
    cursor: pointer;
    color: white;
    transition: .2s;
}

.btn:hover {
    opacity: .88;
    transform: translateY(-2px);
}

.btn-setuju {
    background: #218b68;
}

.btn-tolak {
    background: #dc5555;
}

.form-aksi {
    display: flex;
    flex-direction: column;
    gap: 7px;
    min-width: 145px;
    margin-bottom: 8px;
}

.form-aksi textarea {
    width: 100%;
    min-height: 48px;
    padding: 8px;
    border: 1px solid #d7e7e4;
    border-radius: 8px;
    resize: vertical;
    font-family: inherit;
    font-size: 10px;
    outline: none;
}

.form-aksi textarea:focus {
    border-color: #27958c;
    box-shadow: 0 0 0 3px rgba(39,149,140,.10);
}

/* DETAIL BARANG */
.detail-barang {
    margin: 0;
    padding-left: 16px;
}

.detail-barang li {
    margin-bottom: 5px;
}

/* EMPTY */
.kosong {
    text-align: center;
    padding: 35px;
    color: #829b9a;
    font-size: 13px;
}

.kosong h3 {
    margin-bottom: 8px;
    color: #527675;
}

/* ANIMATION */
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
}
</style>
</head>

<body>

<aside class="sidebar">
    <div class="logo">🔬 LabLoan</div>

    <div class="menu-title">MENU PETUGAS</div>

    <nav class="menu">
        <a href="dashboard.php">▦ Dashboard</a>
        <a href="permintaan.php">▤ Permintaan</a>
        <a href="semua_barang.php" class="active">▣ Semua Barang</a>
        <a href="../admin/barcode_barang.php">▥ Barcode Barang</a>
        <a href="pengembalian.php">📦 Pengembalian</a>
        <a href="laporan.php">📊 Laporan</a>

        <div class="menu-title">AKUN</div>
        <a href="../auth/logout.php">🚪 Logout</a>
    </nav>
</aside>

<main class="main">

    <div class="topbar">
        <h2>Permintaan Peminjaman</h2>

        <div class="user">
            👤 <?= e($_SESSION['nama'] ?? 'Petugas') ?> | Petugas
        </div>
    </div>

    <div class="welcome">
        <h2>Kelola Permintaan Peminjaman 📋</h2>
        <p>Periksa pengajuan pelanggan, lihat barang yang diminta, kemudian setujui atau tolak permintaan.</p>
    </div>

    <?php if ($pesan !== ''): ?>
        <div class="alert <?= e($jenisPesan) ?>">
            <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <div class="cards">

        <div class="card">
            <div class="emoji">⏳</div>
            <small>Permintaan Menunggu</small>
            <h2><?= $totalMenunggu ?></h2>
        </div>

        <div class="card">
            <div class="emoji">✅</div>
            <small>Disetujui</small>
            <h2><?= $totalDisetujui ?></h2>
        </div>

        <div class="card">
            <div class="emoji">❌</div>
            <small>Ditolak</small>
            <h2><?= $totalDitolak ?></h2>
        </div>

        <div class="card">
            <div class="emoji">📦</div>
            <small>Sedang Dipinjam</small>
            <h2><?= $totalDipinjam ?></h2>
        </div>

    </div>

    <div class="section">

        <h3>Daftar Pengajuan Pelanggan</h3>

        <div class="filter">
            <a href="permintaan.php"
               class="<?= $filter === 'semua' ? 'active' : '' ?>">
                Semua
            </a>

            <a href="?status=menunggu"
               class="<?= $filter === 'menunggu' ? 'active' : '' ?>">
                Menunggu
            </a>

            <a href="?status=disetujui"
               class="<?= $filter === 'disetujui' ? 'active' : '' ?>">
                Disetujui
            </a>

            <a href="?status=ditolak"
               class="<?= $filter === 'ditolak' ? 'active' : '' ?>">
                Ditolak
            </a>

            <a href="?status=dipinjam"
               class="<?= $filter === 'dipinjam' ? 'active' : '' ?>">
                Dipinjam
            </a>

            <a href="?status=menunggu_pengembalian"
               class="<?= $filter === 'menunggu_pengembalian' ? 'active' : '' ?>">
                Pengembalian
            </a>

            <a href="?status=selesai"
               class="<?= $filter === 'selesai' ? 'active' : '' ?>">
                Selesai
            </a>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Kode Peminjaman</th>
                        <th>Peminjam</th>
                        <th>Tanggal Pinjam</th>
                        <th>Tanggal Kembali</th>
                        <th>Barang</th>
                        <th>Status</th>
                        <th>Proses</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($permintaan && mysqli_num_rows($permintaan) > 0): ?>

                    <?php $no = 1; ?>

                    <?php while ($row = mysqli_fetch_assoc($permintaan)): ?>

                        <?php
                        $id = (int)$row['id'];

                        $stmtBarang = mysqli_prepare(
                            $conn,
                            "SELECT
                                b.nama_barang,
                                dp.jumlah
                             FROM detail_peminjaman dp
                             JOIN barang b ON dp.barang_id = b.id
                             WHERE dp.peminjaman_id = ?"
                        );

                        mysqli_stmt_bind_param($stmtBarang, "i", $id);
                        mysqli_stmt_execute($stmtBarang);

                        $detailBarang = mysqli_stmt_get_result($stmtBarang);
                        ?>

                        <tr>
                            <td><?= $no++ ?></td>

                            <td>
                                <strong><?= e($row['kode_peminjaman']) ?></strong>
                            </td>

                            <td><?= e($row['nama_peminjam']) ?></td>

                            <td><?= e($row['tanggal_pinjam']) ?></td>

                            <td><?= e($row['tanggal_kembali']) ?></td>

                            <td>
                                <ul class="detail-barang">
                                    <?php if ($detailBarang && mysqli_num_rows($detailBarang) > 0): ?>
                                        <?php while ($item = mysqli_fetch_assoc($detailBarang)): ?>
                                            <li>
                                                <?= e($item['nama_barang']) ?>
                                                (<?= (int)$item['jumlah'] ?> unit)
                                            </li>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <li>Detail barang tidak ditemukan</li>
                                    <?php endif; ?>
                                </ul>
                            </td>

                            <td>
                                <span class="status <?= e($row['status']) ?>">
                                    <?= e(ucwords(str_replace('_', ' ', $row['status']))) ?>
                                </span>
                            </td>

                            <td>

                                <?php if ($row['status'] === 'menunggu'): ?>

                                    <form method="POST" class="form-aksi"
                                        onsubmit="return confirm('Yakin ingin menyetujui peminjaman ini? Stok barang akan dikurangi.');">

                                        <input type="hidden" name="csrf_token"
                                            value="<?= e($_SESSION['csrf_permintaan']) ?>">

                                        <input type="hidden" name="peminjaman_id"
                                            value="<?= $id ?>">

                                        <button class="btn btn-setuju"
                                            type="submit" name="aksi" value="setujui">
                                            ✓ Setujui
                                        </button>
                                    </form>

                                    <form method="POST" class="form-aksi"
                                        onsubmit="return confirm('Yakin ingin menolak permintaan ini?');">

                                        <input type="hidden" name="csrf_token"
                                            value="<?= e($_SESSION['csrf_permintaan']) ?>">

                                        <input type="hidden" name="peminjaman_id"
                                            value="<?= $id ?>">

                                        <textarea name="catatan"
                                            placeholder="Alasan penolakan (opsional)"></textarea>

                                        <button class="btn btn-tolak"
                                            type="submit" name="aksi" value="tolak">
                                            ✕ Tolak
                                        </button>
                                    </form>

                                <?php else: ?>

                                    <span style="font-size:10px;color:#829b9a;">
                                        Sudah diproses
                                    </span>

                                <?php endif; ?>

                            </td>
                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="8">
                            <div class="kosong">
                                <h3>📭 Belum Ada Permintaan</h3>
                                <p>Belum ada pengajuan peminjaman pada kategori ini.</p>
                            </div>
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>
            </table>
        </div>
    </div>

</main>

</body>
</html>
