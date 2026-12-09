 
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
$notaId = (int)($_GET['id'] ?? 0);
$namaUser = $_SESSION['nama'] ?? 'Pelanggan';

// Status yang sudah mendapatkan persetujuan petugas
$statusNota = [
    'disetujui',
    'dipinjam',
    'menunggu_pengembalian',
    'selesai'
];

// ==========================================
// JIKA MEMBUKA DETAIL NOTA
// ==========================================
$nota = null;
$detailBarang = [];

if ($notaId > 0) {

    $stmt = mysqli_prepare(
        $conn,
        "SELECT
            p.*,
            u.nama AS nama_peminjam,
            u.email AS email_peminjam,
            petugas.nama AS nama_petugas
         FROM peminjaman p
         INNER JOIN users u ON p.user_id = u.id
         LEFT JOIN users petugas ON p.petugas_id = petugas.id
         WHERE p.id = ?
           AND p.user_id = ?
           AND p.status IN (
               'disetujui',
               'dipinjam',
               'menunggu_pengembalian',
               'selesai'
           )
         LIMIT 1"
    );

    mysqli_stmt_bind_param($stmt, "ii", $notaId, $userId);
    mysqli_stmt_execute($stmt);

    $resultNota = mysqli_stmt_get_result($stmt);
    $nota = mysqli_fetch_assoc($resultNota);

    mysqli_stmt_close($stmt);

    if ($nota) {
        $stmtDetail = mysqli_prepare(
            $conn,
            "SELECT
                dp.id,
                dp.jumlah,
                dp.kondisi_pinjam,
                b.kode_barang,
                b.nama_barang,
                k.nama_kategori
             FROM detail_peminjaman dp
             INNER JOIN barang b ON dp.barang_id = b.id
             LEFT JOIN kategori k ON b.kategori_id = k.id
             WHERE dp.peminjaman_id = ?
             ORDER BY dp.id ASC"
        );

        mysqli_stmt_bind_param($stmtDetail, "i", $notaId);
        mysqli_stmt_execute($stmtDetail);

        $resultDetail = mysqli_stmt_get_result($stmtDetail);

        while ($row = mysqli_fetch_assoc($resultDetail)) {
            $detailBarang[] = $row;
        }

        mysqli_stmt_close($stmtDetail);
    }
}

// ==========================================
// DAFTAR NOTA PELANGGAN
// ==========================================
$daftarNota = [];

if ($notaId === 0) {

    $stmt = mysqli_prepare(
        $conn,
        "SELECT
            p.id,
            p.kode_peminjaman,
            p.tanggal_pinjam,
            p.tanggal_kembali,
            p.tanggal_pengembalian,
            p.status,
            p.keperluan,
            p.created_at,
            petugas.nama AS nama_petugas,
            (
                SELECT COALESCE(SUM(dp.jumlah), 0)
                FROM detail_peminjaman dp
                WHERE dp.peminjaman_id = p.id
            ) AS total_barang
         FROM peminjaman p
         LEFT JOIN users petugas ON p.petugas_id = petugas.id
         WHERE p.user_id = ?
           AND p.status IN (
               'disetujui',
               'dipinjam',
               'menunggu_pengembalian',
               'selesai'
           )
         ORDER BY p.created_at DESC"
    );

    mysqli_stmt_bind_param($stmt, "i", $userId);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);

    while ($row = mysqli_fetch_assoc($result)) {
        $daftarNota[] = $row;
    }

    mysqli_stmt_close($stmt);
}

function labelStatus($status) {
    return ucwords(str_replace('_', ' ', $status));
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Nota Peminjaman | LabLoan</title>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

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
    background: #fff;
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

.panel {
    background: white;
    border-radius: 17px;
    padding: 23px;
    box-shadow: 0 5px 20px rgba(0,0,0,.025);
}

.panel h2 {
    font-size: 17px;
    margin-bottom: 6px;
}

.panel-desc {
    color: var(--muted);
    font-size: 12px;
    margin-bottom: 20px;
}

.nota-card {
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 18px;
    margin-bottom: 13px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    transition: .25s;
}

.nota-card:hover {
    border-color: #f5b4b4;
    transform: translateY(-2px);
    box-shadow: 0 7px 20px rgba(220,38,38,.05);
}

.nota-code {
    color: var(--red);
    font-size: 14px;
    font-weight: 800;
    margin-bottom: 6px;
}

.nota-info {
    font-size: 11px;
    color: var(--muted);
    line-height: 1.9;
}

.badge {
    display: inline-block;
    background: #e0f2ee;
    color: #17635f;
    padding: 6px 10px;
    border-radius: 30px;
    font-size: 10px;
    font-weight: 800;
    margin-top: 7px;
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
    font-size: 12px;
    color: var(--muted);
    line-height: 1.7;
}

.back {
    display: inline-block;
    color: var(--red);
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
    margin-bottom: 18px;
}

/* DETAIL NOTA */
.receipt {
    max-width: 800px;
    margin: 0 auto;
    background: white;
    padding: 35px;
    border: 1px solid #e8e8e8;
    border-radius: 8px;
}

.receipt-head {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    border-bottom: 2px solid var(--red);
    padding-bottom: 20px;
    margin-bottom: 22px;
    gap: 15px;
}

.receipt-brand {
    display: flex;
    align-items: center;
    gap: 12px;
}

.receipt-brand .logo-icon {
    flex-shrink: 0;
}

.receipt-brand h2 {
    font-size: 21px;
    color: var(--dark-red);
}

.receipt-brand p {
    color: var(--muted);
    font-size: 11px;
    margin-top: 4px;
}

.receipt-title {
    text-align: right;
}

.receipt-title h3 {
    font-size: 17px;
    color: var(--red);
}

.receipt-title p {
    font-size: 11px;
    color: var(--muted);
    margin-top: 5px;
}

.receipt-info {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px;
    margin-bottom: 22px;
}

.receipt-info div {
    padding: 12px;
    background: #fff8f8;
    border-radius: 8px;
}

.receipt-info small {
    display: block;
    color: var(--muted);
    font-size: 10px;
    margin-bottom: 5px;
}

.receipt-info strong {
    font-size: 12px;
}

.receipt table {
    width: 100%;
    border-collapse: collapse;
    margin: 15px 0 20px;
}

.receipt th {
    background: #fff0f0;
    color: var(--dark-red);
    text-align: left;
    font-size: 10px;
    padding: 12px 10px;
}

.receipt td {
    border-bottom: 1px solid var(--border);
    padding: 12px 10px;
    font-size: 11px;
}

.receipt-note {
    background: #f8fafc;
    border-left: 3px solid var(--red);
    padding: 13px;
    font-size: 11px;
    line-height: 1.8;
    margin-bottom: 25px;
}

.receipt-footer {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 30px;
    margin-top: 25px;
    text-align: center;
    font-size: 11px;
}

.signature {
    margin-top: 65px;
    border-top: 1px solid #bbb;
    padding-top: 8px;
    font-weight: 700;
}

.receipt-actions {
    max-width: 800px;
    margin: 18px auto;
    display: flex;
    justify-content: space-between;
    gap: 10px;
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

    .nota-card {
        align-items: flex-start;
        flex-direction: column;
    }

    .receipt {
        padding: 18px;
    }

    .receipt-head {
        flex-direction: column;
    }

    .receipt-title {
        text-align: left;
    }

    .receipt-info {
        grid-template-columns: 1fr;
    }

    .receipt-footer {
        gap: 15px;
    }
}

@media print {
    body { background: white; }

    .sidebar,
    .topbar,
    .banner,
    .footer,
    .back,
    .receipt-actions,
    .no-print {
        display: none !important;
    }

    .main {
        margin: 0;
        padding: 0;
    }

    .receipt {
        max-width: none;
        border: none;
        padding: 10px;
    }

    @page {
        size: A4;
        margin: 15mm;
    }
}
</style>
</head>

<body>

<?php if ($notaId === 0): ?>

<!-- SIDEBAR DAFTAR NOTA -->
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
            <h1>Nota Peminjaman</h1>
            <p>Bukti persetujuan peminjaman dari petugas LabLoan.</p>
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
        <h2>🧾 Bukti Peminjaman Barang</h2>
        <p>
            Nota akan muncul secara otomatis setelah permintaan
            peminjaman disetujui oleh petugas. Kamu dapat melihat,
            mencetak, atau menyimpan nota sebagai PDF.
        </p>
    </section>

    <section class="panel">
        <h2>Daftar Nota Saya</h2>
        <p class="panel-desc">
            Berikut adalah peminjaman yang telah mendapatkan persetujuan petugas.
        </p>

        <?php if (count($daftarNota) > 0): ?>

            <?php foreach ($daftarNota as $row): ?>

                <div class="nota-card">

                    <div>
                        <div class="nota-code">
                            🧾 <?= e($row['kode_peminjaman']) ?>
                        </div>

                        <div class="nota-info">
                            Tanggal pinjam:
                            <?= tanggal($row['tanggal_pinjam']) ?><br>

                            Rencana kembali:
                            <?= tanggal($row['tanggal_kembali']) ?><br>

                            Jumlah barang:
                            <?= (int)$row['total_barang'] ?> unit<br>

                            Petugas:
                            <?= e($row['nama_petugas'] ?: 'Petugas LabLoan') ?>
                        </div>

                        <span class="badge">
                            <?= e(labelStatus($row['status'])) ?>
                        </span>
                    </div>

                    <a class="btn btn-red"
                       href="nota.php?id=<?= (int)$row['id'] ?>">
                        Lihat Nota →
                    </a>

                </div>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="empty">
                <div class="empty-icon">🧾</div>
                <h3>Belum Ada Nota Peminjaman</h3>
                <p>
                    Nota akan tersedia setelah petugas menyetujui
                    permintaan peminjaman barang kamu.
                </p>
            </div>

        <?php endif; ?>

    </section>

    <div class="footer">
        © <?= date('Y') ?> LabLoan — Laboratory Equipment Management System
    </div>

</main>

<?php else: ?>

<!-- DETAIL NOTA -->
<main class="main">

    <?php if (!$nota): ?>

        <a href="nota.php" class="back">← Kembali ke daftar nota</a>

        <section class="panel">
            <div class="empty">
                <div class="empty-icon">⚠️</div>
                <h3>Nota Tidak Ditemukan</h3>
                <p>
                    Nota tidak tersedia, belum disetujui,
                    atau bukan milik akun kamu.
                </p>
                <br>
                <a href="nota.php" class="btn btn-red">
                    Kembali
                </a>
            </div>
        </section>

    <?php else: ?>

        <a href="nota.php" class="back no-print">
            ← Kembali ke daftar nota
        </a>

        <section class="receipt">

            <div class="receipt-head">

                <div class="receipt-brand">
                    <div class="logo-icon">📦</div>
                    <div>
                        <h2>LabLoan</h2>
                        <p>Laboratory Equipment Management System</p>
                    </div>
                </div>

                <div class="receipt-title">
                    <h3>NOTA PEMINJAMAN</h3>
                    <p>Bukti persetujuan peminjaman barang</p>
                </div>

            </div>

            <div class="receipt-info">

                <div>
                    <small>Kode Peminjaman</small>
                    <strong><?= e($nota['kode_peminjaman']) ?></strong>
                </div>

                <div>
                    <small>Nama Peminjam</small>
                    <strong><?= e($nota['nama_peminjam']) ?></strong>
                </div>

                <div>
                    <small>Email Peminjam</small>
                    <strong><?= e($nota['email_peminjam']) ?></strong>
                </div>

                <div>
                    <small>Petugas yang Menyetujui</small>
                    <strong><?= e($nota['nama_petugas'] ?: 'Petugas LabLoan') ?></strong>
                </div>

                <div>
                    <small>Tanggal Peminjaman</small>
                    <strong><?= tanggal($nota['tanggal_pinjam']) ?></strong>
                </div>

                <div>
                    <small>Rencana Pengembalian</small>
                    <strong><?= tanggal($nota['tanggal_kembali']) ?></strong>
                </div>

                <div>
                    <small>Status Peminjaman</small>
                    <strong><?= e(labelStatus($nota['status'])) ?></strong>
                </div>

                <div>
                    <small>Tanggal Nota Dicetak</small>
                    <strong><?= date('d-m-Y') ?></strong>
                </div>

            </div>

            <h3 style="font-size:13px;margin-bottom:10px;">
                Rincian Barang yang Dipinjam
            </h3>

            <table>
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Kode Barang</th>
                        <th>Nama Barang</th>
                        <th>Kategori</th>
                        <th>Jumlah</th>
                        <th>Kondisi Pinjam</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (count($detailBarang) > 0): ?>

                        <?php $no = 1; ?>

                        <?php foreach ($detailBarang as $item): ?>

                            <tr>
                                <td><?= $no++ ?></td>
                                <td><?= e($item['kode_barang']) ?></td>
                                <td><?= e($item['nama_barang']) ?></td>
                                <td><?= e($item['nama_kategori'] ?: '-') ?></td>
                                <td><?= (int)$item['jumlah'] ?></td>
                                <td><?= e($item['kondisi_pinjam'] ?: '-') ?></td>
                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="6" style="text-align:center;">
                                Tidak ada detail barang.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>
            </table>

            <div class="receipt-note">
                <strong>Keperluan Peminjaman:</strong><br>
                <?= nl2br(e($nota['keperluan'] ?: '-')) ?>
                <br><br>

                <strong>Catatan:</strong><br>
                Nota ini merupakan bukti bahwa permintaan peminjaman
                telah disetujui oleh petugas LabLoan. Peminjam wajib
                menjaga barang dan mengembalikannya sesuai tanggal
                yang telah ditentukan.
            </div>

            <div class="receipt-footer">

                <div>
                    <strong>Peminjam</strong>
                    <div class="signature">
                        <?= e($nota['nama_peminjam']) ?>
                    </div>
                </div>

                <div>
                    <strong>Petugas LabLoan</strong>
                    <div class="signature">
                        <?= e($nota['nama_petugas'] ?: 'Petugas LabLoan') ?>
                    </div>
                </div>

            </div>

        </section>

        <div class="receipt-actions no-print">
            <a href="nota.php" class="btn btn-light">
                ← Kembali
            </a>

            <button onclick="window.print()" class="btn btn-red">
                🖨 Cetak / Simpan PDF
            </button>
        </div>

    <?php endif; ?>

</main>

<?php endif; ?>

</body>
</html>
