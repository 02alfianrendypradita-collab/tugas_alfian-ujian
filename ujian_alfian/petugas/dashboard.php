
<?php
require_once "../config/koneksi.php";
require_once "../config/auth_check.php";

cekRole('petugas');

function hitungData($conn, $sql) {
    $result = mysqli_query($conn, $sql);
    if (!$result) return 0;
    $data = mysqli_fetch_assoc($result);
    return $data['total'] ?? 0;
}

$totalMenunggu = hitungData($conn, "SELECT COUNT(*) AS total FROM peminjaman WHERE status='menunggu'");
$totalDisetujui = hitungData($conn, "SELECT COUNT(*) AS total FROM peminjaman WHERE status='disetujui'");
$totalDipinjam = hitungData($conn, "SELECT COUNT(*) AS total FROM peminjaman WHERE status='dipinjam'");
$totalPengembalian = hitungData($conn, "SELECT COUNT(*) AS total FROM peminjaman WHERE status='menunggu_pengembalian'");

$aktivitas = mysqli_query($conn, "
    SELECT p.*, u.nama
    FROM peminjaman p
    JOIN users u ON p.user_id = u.id
    ORDER BY p.created_at DESC
    LIMIT 5
");
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard Petugas - LabLoan</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
*{margin:0;padding:0;box-sizing:border-box;font-family:Poppins,sans-serif}
body{background:#f3f6fb;color:#26374b}
.sidebar{width:250px;background:#174d55;color:white;height:100vh;position:fixed;padding:25px 18px}
.logo{font-size:25px;font-weight:700;margin-bottom:40px;padding-left:12px}
.menu-title{font-size:11px;color:#a8d2d0;margin:20px 12px 10px}
.menu a{display:block;color:#e0f3f1;text-decoration:none;padding:13px 14px;border-radius:9px;margin:5px 0;font-size:13px}
.menu a:hover,.menu a.active{background:#287b78;color:white}
.main{margin-left:250px;padding:30px}
.topbar{display:flex;justify-content:space-between;align-items:center;margin-bottom:30px}
.topbar h2{font-size:23px}
.user{background:white;padding:11px 17px;border-radius:10px;font-size:13px}
.welcome{background:linear-gradient(120deg,#17545b,#27958c);padding:28px;border-radius:16px;color:white;margin-bottom:25px}
.welcome h2{font-size:23px;margin-bottom:8px}
.welcome p{font-size:13px;color:#d9f3ef}
.cards{display:grid;grid-template-columns:repeat(4,1fr);gap:18px;margin-bottom:28px}
.card{background:white;padding:22px;border-radius:14px;box-shadow:0 4px 15px #183d630a}
.card small{color:#8795a6;font-size:12px}
.card h2{font-size:27px;margin-top:12px;color:#17635f}
.emoji{font-size:24px}
.section{background:white;border-radius:14px;padding:22px;overflow-x:auto}
.section h3{margin-bottom:20px;font-size:17px}
table{width:100%;border-collapse:collapse;min-width:600px}
th,td{text-align:left;padding:14px;border-bottom:1px solid #edf0f4;font-size:12px}
th{color:#8291a3;background:#f8fafc}
.status{padding:5px 10px;border-radius:20px;background:#e1f5ed;color:#16845a}
@media(max-width:1000px){.cards{grid-template-columns:repeat(2,1fr)}}
@media(max-width:650px){.sidebar{width:70px;padding:20px 8px}.logo{font-size:12px;padding:0;text-align:center}.menu-title{display:none}.menu a{font-size:0;text-align:center;padding:14px 2px}.menu a::first-letter{font-size:17px}.main{margin-left:70px;padding:18px 12px}.cards{grid-template-columns:1fr 1fr}.topbar h2{font-size:17px}.card{padding:14px}.card h2{font-size:21px}}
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
        <h2>Dashboard Petugas</h2>
        <div class="user">👤 <?= htmlspecialchars($_SESSION['nama']) ?> | Petugas</div>
    </div>

    <div class="welcome">
        <h2>Halo, <?= htmlspecialchars($_SESSION['nama']) ?>!</h2>
        <p>Selamat bekerja. Pantau dan kelola aktivitas peminjaman laboratorium di sini.</p>
    </div>

    <div class="cards">
        <div class="card"><div class="emoji">⏳</div><small>Permintaan Baru</small><h2><?= $totalMenunggu ?></h2></div>
        <div class="card"><div class="emoji">✅</div><small>Disetujui</small><h2><?= $totalDisetujui ?></h2></div>
        <div class="card"><div class="emoji">📦</div><small>Sedang Dipinjam</small><h2><?= $totalDipinjam ?></h2></div>
        <div class="card"><div class="emoji">🔄</div><small>Menunggu Pengembalian</small><h2><?= $totalPengembalian ?></h2></div>
    </div>

    <div class="section">
        <h3>Permintaan Peminjaman Terbaru</h3>
        <table>
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Nama Peminjam</th>
                    <th>Tanggal Pinjam</th>
                    <th>Tanggal Kembali</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($aktivitas && mysqli_num_rows($aktivitas)>0): ?>
                <?php while($row=mysqli_fetch_assoc($aktivitas)): ?>
                <tr>
                    <td><?= htmlspecialchars($row['kode_peminjaman']) ?></td>
                    <td><?= htmlspecialchars($row['nama']) ?></td>
                    <td><?= htmlspecialchars($row['tanggal_pinjam']) ?></td>
                    <td><?= htmlspecialchars($row['tanggal_kembali']) ?></td>
                    <td><span class="status"><?= htmlspecialchars(ucwords(str_replace('_',' ',$row['status']))) ?></span></td>
                </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr><td colspan="5">Belum ada permintaan peminjaman.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</main>
</body>
</html>
