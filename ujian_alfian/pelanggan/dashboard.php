
<?php
require_once "../config/koneksi.php";
require_once "../config/auth_check.php";

cekRole('pelanggan');

$user_id = (int) $_SESSION['user_id'];

function hitungData($conn, $sql) {
    $result = mysqli_query($conn, $sql);
    if (!$result) return 0;
    $data = mysqli_fetch_assoc($result);
    return $data['total'] ?? 0;
}

$totalPeminjaman = hitungData($conn, "
    SELECT COUNT(*) AS total FROM peminjaman
    WHERE user_id=$user_id
");

$totalMenunggu = hitungData($conn, "
    SELECT COUNT(*) AS total FROM peminjaman
    WHERE user_id=$user_id AND status='menunggu'
");

$totalDisetujui = hitungData($conn, "
    SELECT COUNT(*) AS total FROM peminjaman
    WHERE user_id=$user_id AND status IN ('disetujui','dipinjam')
");

$totalSelesai = hitungData($conn, "
    SELECT COUNT(*) AS total FROM peminjaman
    WHERE user_id=$user_id AND status='selesai'
");

$barang = mysqli_query($conn, "
    SELECT b.*, k.nama_kategori
    FROM barang b
    LEFT JOIN kategori k ON b.kategori_id=k.id
    WHERE b.kondisi='baik' AND b.stok > 0
    ORDER BY b.id DESC
    LIMIT 6
");

$riwayat = mysqli_query($conn, "
    SELECT * FROM peminjaman
    WHERE user_id=$user_id
    ORDER BY created_at DESC
    LIMIT 5
");
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard Pelanggan - LabLoan</title>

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
    background: linear-gradient(180deg, #991b1b, #b91c1c, #dc2626);
    color: white;
    height: 100vh;
    position: fixed;
    padding: 25px 18px;
    box-shadow: 5px 0 25px rgba(153, 27, 27, .12);
    z-index: 10;
}

.logo {
    font-size: 25px;
    font-weight: 800;
    margin-bottom: 40px;
    padding-left: 12px;
    letter-spacing: .5px;
}

.menu-title {
    font-size: 10px;
    color: #fecaca;
    margin: 20px 12px 10px;
    letter-spacing: 1.2px;
    font-weight: 600;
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
    background: rgba(255,255,255,.19);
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
    margin-bottom: 30px;
    gap: 15px;
}

.topbar h2 {
    font-size: 23px;
    font-weight: 700;
}

.user {
    background: white;
    padding: 11px 17px;
    border-radius: 10px;
    font-size: 12px;
    border: 1px solid #fee2e2;
    box-shadow: 0 4px 15px rgba(0,0,0,.03);
}

/* WELCOME */
.welcome {
    background: linear-gradient(120deg, #991b1b, #dc2626, #ef4444);
    padding: 30px;
    border-radius: 18px;
    color: white;
    margin-bottom: 27px;
    position: relative;
    overflow: hidden;
    box-shadow: 0 12px 30px rgba(220,38,38,.17);
    animation: muncul .6s ease;
}

.welcome::after {
    content: "🔬";
    position: absolute;
    right: 35px;
    top: 10px;
    font-size: 95px;
    opacity: .12;
    transform: rotate(-15deg);
}

.welcome h2 {
    font-size: 23px;
    margin-bottom: 8px;
    position: relative;
    z-index: 1;
}

.welcome p {
    font-size: 13px;
    color: #ffe4e4;
    position: relative;
    z-index: 1;
}

.action {
    display: inline-block;
    margin-top: 20px;
    background: white;
    color: #b91c1c;
    text-decoration: none;
    padding: 11px 19px;
    border-radius: 9px;
    font-size: 12px;
    font-weight: 700;
    transition: .3s;
    position: relative;
    z-index: 1;
}

.action:hover {
    background: #fee2e2;
    transform: translateY(-3px);
}

/* STATISTICS */
.cards {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 28px;
}

.card {
    background: white;
    padding: 22px;
    border-radius: 15px;
    box-shadow: 0 4px 18px rgba(0,0,0,.035);
    border: 1px solid #fee2e2;
    transition: .3s;
    animation: muncul .6s ease;
}

.card:hover {
    transform: translateY(-5px);
    box-shadow: 0 12px 25px rgba(220,38,38,.09);
}

.card small {
    color: #988888;
    font-size: 12px;
}

.card h2 {
    font-size: 28px;
    margin-top: 10px;
    color: #dc2626;
    font-weight: 700;
}

.emoji {
    font-size: 25px;
    margin-bottom: 8px;
}

/* SECTION */
.section {
    background: white;
    border-radius: 16px;
    padding: 23px;
    margin-bottom: 25px;
    overflow-x: auto;
    border: 1px solid #fee2e2;
    box-shadow: 0 4px 18px rgba(0,0,0,.03);
    animation: muncul .7s ease;
}

.section h3 {
    margin-bottom: 20px;
    font-size: 17px;
    font-weight: 700;
    color: #3d2929;
}

/* TABLE */
table {
    width: 100%;
    border-collapse: collapse;
    min-width: 500px;
}

th, td {
    text-align: left;
    padding: 14px;
    border-bottom: 1px solid #f5eeee;
    font-size: 12px;
}

th {
    color: #a18b8b;
    background: #fff7f7;
    font-weight: 600;
}

td {
    color: #554545;
}

tbody tr:hover {
    background: #fffafa;
}

.status {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 20px;
    background: #fff4d9;
    color: #a66b00;
    font-size: 10px;
    font-weight: 600;
}

/* PRODUCTS */
.products {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 15px;
}

.product {
    padding: 18px;
    border: 1px solid #fee2e2;
    border-radius: 13px;
    transition: .3s;
    background: #fffdfd;
}

.product:hover {
    border-color: #fca5a5;
    background: #fff7f7;
    transform: translateY(-4px);
}

.product .emoji {
    font-size: 30px;
    background: #fee2e2;
    width: 55px;
    height: 55px;
    display: flex;
    justify-content: center;
    align-items: center;
    border-radius: 13px;
}

.product h4 {
    font-size: 14px;
    margin: 12px 0 5px;
}

.product p {
    font-size: 12px;
    color: #988888;
}

.stock {
    margin-top: 12px;
    color: #20865a;
    font-size: 12px;
    font-weight: 600;
}

/* ANIMATION */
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

/* RESPONSIVE */
@media(max-width: 1000px) {
    .cards {
        grid-template-columns: repeat(2, 1fr);
    }

    .products {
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

    .cards {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .products {
        grid-template-columns: 1fr;
    }

    .topbar {
        align-items: flex-start;
        flex-direction: column;
    }

    .topbar h2 {
        font-size: 18px;
    }

    .card {
        padding: 14px;
    }

    .card h2 {
        font-size: 22px;
    }

    .welcome {
        padding: 23px;
    }

    .welcome h2 {
        font-size: 19px;
    }

    .welcome::after {
        right: 10px;
        font-size: 65px;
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
        <h2>Dashboard Pelanggan</h2>

        <div class="user">
            👤 <?= htmlspecialchars($_SESSION['nama']) ?> | Pelanggan
        </div>
    </div>

    <div class="welcome">
        <h2>Halo, <?= htmlspecialchars($_SESSION['nama']) ?>! 👋</h2>
        <p>Selamat datang di LabLoan. Temukan dan pinjam alat laboratorium yang kamu butuhkan.</p>

        <a class="action" href="daftar_barang.php">
            Lihat Daftar Barang →
        </a>
    </div>

    <div class="cards">

        <div class="card">
            <div class="emoji">📋</div>
            <small>Total Peminjaman</small>
            <h2><?= $totalPeminjaman ?></h2>
        </div>

        <div class="card">
            <div class="emoji">⏳</div>
            <small>Menunggu</small>
            <h2><?= $totalMenunggu ?></h2>
        </div>

        <div class="card">
            <div class="emoji">📦</div>
            <small>Disetujui / Dipinjam</small>
            <h2><?= $totalDisetujui ?></h2>
        </div>

        <div class="card">
            <div class="emoji">✅</div>
            <small>Selesai</small>
            <h2><?= $totalSelesai ?></h2>
        </div>

    </div>

    <div class="section">

        <h3>📦 Barang Laboratorium Tersedia</h3>

        <div class="products">

            <?php if ($barang && mysqli_num_rows($barang) > 0): ?>

                <?php while ($row = mysqli_fetch_assoc($barang)): ?>

                    <div class="product">

                        <div class="emoji">🔬</div>

                        <h4>
                            <?= htmlspecialchars($row['nama_barang']) ?>
                        </h4>

                        <p>
                            <?= htmlspecialchars($row['nama_kategori'] ?? 'Tanpa kategori') ?>
                        </p>

                        <div class="stock">
                            Stok tersedia: <?= (int)$row['stok'] ?>
                        </div>

                    </div>

                <?php endwhile; ?>

            <?php else: ?>

                <p>Belum ada barang yang tersedia.</p>

            <?php endif; ?>

        </div>

    </div>

    <div class="section">

        <h3>📋 Riwayat Peminjaman Terbaru</h3>

        <table>

            <thead>
                <tr>
                    <th>Kode Peminjaman</th>
                    <th>Tanggal Pinjam</th>
                    <th>Tanggal Kembali</th>
                    <th>Status</th>
                </tr>
            </thead>

            <tbody>

                <?php if ($riwayat && mysqli_num_rows($riwayat) > 0): ?>

                    <?php while ($row = mysqli_fetch_assoc($riwayat)): ?>

                        <tr>
                            <td>
                                <?= htmlspecialchars($row['kode_peminjaman']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($row['tanggal_pinjam']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($row['tanggal_kembali']) ?>
                            </td>

                            <td>
                                <span class="status">
                                    <?= htmlspecialchars(ucwords(str_replace('_', ' ', $row['status']))) ?>
                                </span>
                            </td>
                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="4">
                            Kamu belum memiliki riwayat peminjaman.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</main>

</body>
</html>
