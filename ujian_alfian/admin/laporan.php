
<?php
require_once "../config/koneksi.php";
require_once "../config/auth_check.php";

cekRole('admin');

// ==========================================
// FUNGSI BANTU
// ==========================================
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// ==========================================
// FILTER LAPORAN
// ==========================================
$tanggal_mulai = $_GET['mulai'] ?? '';
$tanggal_selesai = $_GET['selesai'] ?? '';
$status_filter = $_GET['status'] ?? '';

// ==========================================
// AMBIL DAFTAR STATUS
// ==========================================
$daftar_status = [];

$qStatus = mysqli_query(
    $conn,
    "SELECT DISTINCT status FROM peminjaman ORDER BY status ASC"
);

if ($qStatus) {
    while ($row = mysqli_fetch_assoc($qStatus)) {
        $daftar_status[] = $row['status'];
    }
}

// ==========================================
// QUERY LAPORAN
// ==========================================
$sql = "
    SELECT
        p.id,
        p.kode_peminjaman,
        p.tanggal_pinjam,
        p.tanggal_kembali,
        p.status,
        u.nama AS nama_peminjam,
        COUNT(DISTINCT d.id) AS jumlah_jenis_barang,
        COALESCE(SUM(d.jumlah), 0) AS total_barang,
        GROUP_CONCAT(
            DISTINCT CONCAT(b.nama_barang, ' (', d.jumlah, ')')
            SEPARATOR ', '
        ) AS daftar_barang
    FROM peminjaman p
    INNER JOIN users u ON p.user_id = u.id
    LEFT JOIN detail_peminjaman d ON d.peminjaman_id = p.id
    LEFT JOIN barang b ON d.barang_id = b.id
    WHERE 1=1
";

$types = "";
$params = [];

if ($tanggal_mulai !== '') {
    $sql .= " AND p.tanggal_pinjam >= ?";
    $types .= "s";
    $params[] = $tanggal_mulai;
}

if ($tanggal_selesai !== '') {
    $sql .= " AND p.tanggal_pinjam <= ?";
    $types .= "s";
    $params[] = $tanggal_selesai;
}

if ($status_filter !== '') {
    $sql .= " AND p.status = ?";
    $types .= "s";
    $params[] = $status_filter;
}

$sql .= "
    GROUP BY
        p.id,
        p.kode_peminjaman,
        p.tanggal_pinjam,
        p.tanggal_kembali,
        p.status,
        u.nama
    ORDER BY p.tanggal_pinjam DESC, p.id DESC
";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    die("Query laporan gagal: " . e(mysqli_error($conn)));
}

if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$laporan = [];

while ($row = mysqli_fetch_assoc($result)) {
    $laporan[] = $row;
}

// ==========================================
// HITUNG RINGKASAN
// ==========================================
$total_peminjaman = count($laporan);
$total_barang = 0;
$total_jenis = 0;

foreach ($laporan as $item) {
    $total_barang += (int)$item['total_barang'];
    $total_jenis += (int)$item['jumlah_jenis_barang'];
}

// ==========================================
// EXPORT CSV
// ==========================================
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan_peminjaman_labloan.csv"');

    $output = fopen('php://output', 'w');

    // BOM agar Excel membaca UTF-8
    fwrite($output, "\xEF\xBB\xBF");

    fputcsv($output, [
        'Kode Peminjaman',
        'Nama Peminjam',
        'Tanggal Pinjam',
        'Tanggal Kembali',
        'Barang',
        'Jumlah Jenis Barang',
        'Total Barang',
        'Status'
    ], ';');

    foreach ($laporan as $item) {
        fputcsv($output, [
            $item['kode_peminjaman'],
            $item['nama_peminjam'],
            $item['tanggal_pinjam'],
            $item['tanggal_kembali'],
            $item['daftar_barang'],
            $item['jumlah_jenis_barang'],
            $item['total_barang'],
            $item['status']
        ], ';');
    }

    fclose($output);
    exit;
}

// ==========================================
// LABEL STATUS
// ==========================================
function warnaStatus($status) {
    $status = strtolower((string)$status);

    if (in_array($status, ['selesai', 'dikembalikan'], true)) {
        return 'success';
    }

    if (in_array($status, ['ditolak', 'dibatalkan'], true)) {
        return 'danger';
    }

    if (in_array($status, ['dipinjam', 'disetujui', 'diproses'], true)) {
        return 'info';
    }

    return 'warning';
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Peminjaman | LabLoan</title>

    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: #f3f6fb;
            color: #24364b;
        }

        .sidebar {
            width: 250px;
            height: 100vh;
            position: fixed;
            left: 0;
            top: 0;
            background: #153d63;
            color: white;
            padding: 28px 18px;
            overflow-y: auto;
        }

        .logo {
            font-size: 25px;
            font-weight: 700;
            margin-bottom: 35px;
            padding-left: 12px;
        }

        .logo span {
            color: #58b6ed;
        }

        .menu-title {
            font-size: 11px;
            color: #9db6ce;
            margin: 20px 12px 10px;
            letter-spacing: 1px;
        }

        .menu a {
            display: block;
            color: #dce9f5;
            text-decoration: none;
            padding: 12px 14px;
            border-radius: 10px;
            margin-bottom: 6px;
            font-size: 13px;
            transition: .3s;
        }

        .menu a:hover,
        .menu a.active {
            background: #17649a;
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
            font-size: 25px;
            color: #153d63;
        }

        .header p {
            color: #8493a5;
            font-size: 13px;
            margin-top: 5px;
        }

        .admin-label {
            background: white;
            padding: 11px 18px;
            border-radius: 12px;
            color: #17649a;
            font-size: 13px;
            font-weight: 600;
            box-shadow: 0 4px 15px rgba(0,0,0,.04);
        }

        .welcome {
            background: linear-gradient(120deg, #153d63, #287eb5);
            color: white;
            padding: 25px;
            border-radius: 17px;
            margin-bottom: 25px;
            box-shadow: 0 10px 25px rgba(21,61,99,.15);
            animation: muncul .6s ease;
        }

        .welcome h2 {
            font-size: 20px;
            margin-bottom: 7px;
        }

        .welcome p {
            font-size: 13px;
            color: #dceeff;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: white;
            padding: 22px;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(30,60,90,.04);
            transition: .3s;
        }

        .stat-card:hover {
            transform: translateY(-5px);
        }

        .stat-card p {
            font-size: 12px;
            color: #8998a9;
            margin-bottom: 8px;
        }

        .stat-card h2 {
            font-size: 27px;
            color: #153d63;
        }

        .filter-card,
        .table-card {
            background: white;
            padding: 23px;
            border-radius: 16px;
            box-shadow: 0 5px 20px rgba(30,60,90,.04);
            margin-bottom: 22px;
        }

        .section-title {
            font-size: 17px;
            color: #153d63;
            margin-bottom: 18px;
        }

        .filter-form {
            display: grid;
            grid-template-columns: repeat(3, 1fr) auto;
            gap: 13px;
            align-items: end;
        }

        .form-group label {
            display: block;
            font-size: 12px;
            color: #63758a;
            margin-bottom: 7px;
        }

        input, select {
            width: 100%;
            padding: 11px 12px;
            border: 1px solid #dce4ed;
            border-radius: 9px;
            outline: none;
            font-family: inherit;
            font-size: 12px;
            background: white;
        }

        input:focus, select:focus {
            border-color: #287eb5;
            box-shadow: 0 0 0 3px rgba(40,126,181,.1);
        }

        .btn {
            border: none;
            padding: 11px 16px;
            border-radius: 9px;
            color: white;
            font-family: inherit;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            transition: .3s;
        }

        .btn:hover {
            opacity: .85;
            transform: translateY(-2px);
        }

        .btn-primary {
            background: #17649a;
        }

        .btn-success {
            background: #16845d;
        }

        .btn-gray {
            background: #718096;
        }

        .table-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-bottom: 18px;
        }

        .table-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 900px;
        }

        th {
            text-align: left;
            background: #f3f7fb;
            color: #64778c;
            font-size: 11px;
            padding: 14px 12px;
        }

        td {
            padding: 14px 12px;
            border-bottom: 1px solid #edf1f5;
            font-size: 12px;
            color: #526477;
            vertical-align: top;
        }

        tbody tr:hover {
            background: #f8fbff;
        }

        .kode {
            font-weight: 600;
            color: #17649a;
        }

        .badge {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 600;
            background: #fff1d6;
            color: #a66b00;
            white-space: nowrap;
        }

        .badge.success {
            background: #d9f5e8;
            color: #13804e;
        }

        .badge.danger {
            background: #ffe1e1;
            color: #c03939;
        }

        .badge.info {
            background: #dceeff;
            color: #17649a;
        }

        .empty {
            text-align: center;
            padding: 40px 15px;
            color: #98a6b5;
        }

        .footer-note {
            color: #93a1b1;
            font-size: 11px;
            text-align: right;
            margin-top: 15px;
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

        @media(max-width: 1000px) {
            .sidebar {
                width: 210px;
            }

            .main {
                margin-left: 210px;
                padding: 22px;
            }

            .filter-form {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media(max-width: 700px) {
            .sidebar {
                position: relative;
                width: 100%;
                height: auto;
            }

            .main {
                margin-left: 0;
                padding: 18px;
            }

            .stats {
                grid-template-columns: 1fr;
            }

            .filter-form {
                grid-template-columns: 1fr;
            }

            .header {
                align-items: flex-start;
                flex-direction: column;
            }

            .table-header {
                align-items: flex-start;
                flex-direction: column;
            }
        }

        @media print {
            .sidebar,
            .filter-card,
            .admin-label,
            .table-actions,
            .welcome {
                display: none !important;
            }

            body {
                background: white;
            }

            .main {
                margin: 0;
                padding: 0;
            }

            .table-card,
            .stat-card {
                box-shadow: none;
                border: 1px solid #ddd;
            }

            table {
                min-width: 0;
            }

            th, td {
                font-size: 9px;
                padding: 7px 5px;
            }

            .header {
                margin-bottom: 15px;
            }

            .stats {
                grid-template-columns: repeat(3, 1fr);
            }
        }
    </style>
</head>

<body>

<aside class="sidebar">
    <div class="logo">Lab<span>Loan</span></div>

    <div class="menu-title">MENU UTAMA</div>

    <nav class="menu">
        <a href="dashboard_admin.php">Dashboard</a>
        <a href="pengguna.php">Pengguna</a>
        <a href="barang.php">Data Barang</a>
        <a href="barcode_barang.php">Barcode Barang</a>
        <a href="kategori.php">Kategori</a>
        <a href="peminjaman.php">Peminjaman</a>
        <a href="laporan.php" class="active">Laporan</a>
    </nav>

    <div class="menu-title">AKUN</div>
    <nav class="menu">
        <a href="../auth/logout.php">Logout</a>
    </nav>
</aside>

<main class="main">

    <div class="header">
        <div>
            <h1>Laporan Peminjaman</h1>
            <p>Rekap dan monitoring seluruh aktivitas peminjaman LabLoan.</p>
        </div>

        <div class="admin-label">Administrator</div>
    </div>

    <section class="welcome">
        <h2>Laporan Administrasi LabLoan</h2>
        <p>Pantau data peminjaman barang laboratorium secara terstruktur dan mudah.</p>
    </section>

    <section class="stats">
        <div class="stat-card">
            <p>Total Peminjaman</p>
            <h2><?= number_format($total_peminjaman) ?></h2>
        </div>

        <div class="stat-card">
            <p>Total Jenis Barang Dipinjam</p>
            <h2><?= number_format($total_jenis) ?></h2>
        </div>

        <div class="stat-card">
            <p>Total Barang Dipinjam</p>
            <h2><?= number_format($total_barang) ?></h2>
        </div>
    </section>

    <section class="filter-card">
        <h3 class="section-title">Filter Laporan</h3>

        <form method="GET" class="filter-form">

            <div class="form-group">
                <label>Tanggal Mulai</label>
                <input type="date" name="mulai"
                       value="<?= e($tanggal_mulai) ?>">
            </div>

            <div class="form-group">
                <label>Tanggal Selesai</label>
                <input type="date" name="selesai"
                       value="<?= e($tanggal_selesai) ?>">
            </div>

            <div class="form-group">
                <label>Status Peminjaman</label>
                <select name="status">
                    <option value="">Semua Status</option>

                    <?php foreach ($daftar_status as $status): ?>
                        <option value="<?= e($status) ?>"
                            <?= $status_filter === $status ? 'selected' : '' ?>>
                            <?= e(ucwords(str_replace('_', ' ', $status))) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div style="display:flex;gap:7px;flex-wrap:wrap">
                <button type="submit" class="btn btn-primary">
                    Terapkan
                </button>

                <a href="laporan.php" class="btn btn-gray">
                    Reset
                </a>
            </div>

        </form>
    </section>

    <section class="table-card">

        <div class="table-header">
            <h3 class="section-title" style="margin:0">
                Data Laporan Peminjaman
            </h3>

            <div class="table-actions">
                <button onclick="window.print()" class="btn btn-primary">
                    Cetak Laporan
                </button>

                <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'csv'])) ?>"
                   class="btn btn-success">
                    Export CSV
                </a>
            </div>
        </div>

        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Kode Peminjaman</th>
                        <th>Nama Peminjam</th>
                        <th>Tanggal Pinjam</th>
                        <th>Tanggal Kembali</th>
                        <th>Barang</th>
                        <th>Total</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (count($laporan) > 0): ?>

                    <?php $no = 1; ?>

                    <?php foreach ($laporan as $item): ?>

                        <tr>
                            <td><?= $no++ ?></td>

                            <td class="kode">
                                <?= e($item['kode_peminjaman']) ?>
                            </td>

                            <td>
                                <?= e($item['nama_peminjam']) ?>
                            </td>

                            <td>
                                <?= e($item['tanggal_pinjam']) ?>
                            </td>

                            <td>
                                <?= e($item['tanggal_kembali'] ?: '-') ?>
                            </td>

                            <td>
                                <?= e($item['daftar_barang'] ?: '-') ?>
                            </td>

                            <td>
                                <?= number_format((int)$item['total_barang']) ?>
                            </td>

                            <td>
                                <span class="badge <?= e(warnaStatus($item['status'])) ?>">
                                    <?= e(ucwords(str_replace('_', ' ', $item['status']))) ?>
                                </span>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="8" class="empty">
                            Belum ada data peminjaman yang sesuai dengan filter.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>
            </table>
        </div>

        <div class="footer-note">
            LabLoan - Sistem Informasi Peminjaman Laboratorium
        </div>

    </section>

</main>

</body>
</html>
