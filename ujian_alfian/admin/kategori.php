
<?php
session_start();

require_once "../config/koneksi.php";
require_once "../config/auth_check.php";

cekRole('admin');

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// CSRF TOKEN
if (empty($_SESSION['csrf_kategori'])) {
    $_SESSION['csrf_kategori'] = bin2hex(random_bytes(32));
}

$pesan = "";
$error = "";

// =====================================
// TAMBAH KATEGORI
// =====================================
if (isset($_POST['tambah'])) {

    if (!hash_equals($_SESSION['csrf_kategori'], $_POST['csrf'] ?? '')) {
        $error = "Permintaan tidak valid.";
    } else {
        $nama = trim($_POST['nama_kategori']);
        $keterangan = trim($_POST['keterangan']);

        if ($nama === "") {
            $error = "Nama kategori wajib diisi.";
        } else {
            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO kategori (nama_kategori, keterangan)
                 VALUES (?, ?)"
            );

            mysqli_stmt_bind_param($stmt, "ss", $nama, $keterangan);

            if (mysqli_stmt_execute($stmt)) {
                $pesan = "Kategori berhasil ditambahkan.";
            } else {
                $error = "Gagal menambahkan kategori.";
            }

            mysqli_stmt_close($stmt);
        }
    }
}

// =====================================
// EDIT KATEGORI
// =====================================
if (isset($_POST['edit'])) {

    if (!hash_equals($_SESSION['csrf_kategori'], $_POST['csrf'] ?? '')) {
        $error = "Permintaan tidak valid.";
    } else {
        $id = (int)$_POST['id'];
        $nama = trim($_POST['nama_kategori']);
        $keterangan = trim($_POST['keterangan']);

        if ($id <= 0 || $nama === "") {
            $error = "Data kategori tidak valid.";
        } else {
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE kategori
                 SET nama_kategori = ?, keterangan = ?
                 WHERE id = ?"
            );

            mysqli_stmt_bind_param(
                $stmt, "ssi",
                $nama, $keterangan, $id
            );

            if (mysqli_stmt_execute($stmt)) {
                $pesan = "Kategori berhasil diperbarui.";
            } else {
                $error = "Gagal memperbarui kategori.";
            }

            mysqli_stmt_close($stmt);
        }
    }
}

// =====================================
// HAPUS KATEGORI
// =====================================
if (isset($_POST['hapus'])) {

    if (!hash_equals($_SESSION['csrf_kategori'], $_POST['csrf'] ?? '')) {
        $error = "Permintaan tidak valid.";
    } else {
        $id = (int)$_POST['id'];

        $stmt = mysqli_prepare(
            $conn,
            "DELETE FROM kategori WHERE id = ?"
        );

        mysqli_stmt_bind_param($stmt, "i", $id);

        if (mysqli_stmt_execute($stmt)) {
            $pesan = "Kategori berhasil dihapus.";
        } else {
            $error = "Kategori tidak dapat dihapus karena masih digunakan oleh data barang.";
        }

        mysqli_stmt_close($stmt);
    }
}

// =====================================
// AMBIL DATA KATEGORI
// =====================================
$query = mysqli_query($conn, "
    SELECT
        k.id,
        k.nama_kategori,
        k.keterangan,
        COUNT(b.id) AS total_barang
    FROM kategori k
    LEFT JOIN barang b ON b.kategori_id = k.id
    GROUP BY k.id, k.nama_kategori, k.keterangan
    ORDER BY k.id DESC
");

$totalKategori = mysqli_num_rows($query);

$totalBarangKategori = mysqli_fetch_assoc(
    mysqli_query($conn, "
        SELECT COUNT(*) AS total
        FROM barang
        WHERE kategori_id IS NOT NULL
    ")
)['total'] ?? 0;

?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Manajemen Kategori - LabLoan</title>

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
    margin-bottom: 28px;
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
    background: linear-gradient(120deg, #174d78, #287bb0);
    padding: 25px;
    border-radius: 16px;
    color: white;
    margin-bottom: 23px;
}

.welcome h2 {
    font-size: 21px;
    margin-bottom: 7px;
}

.welcome p {
    font-size: 13px;
    color: #d9ebfa;
}

.cards {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
    margin-bottom: 23px;
}

.card {
    background: white;
    padding: 22px;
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
    padding: 23px;
    margin-bottom: 22px;
    box-shadow: 0 4px 15px #183d630a;
}

.section h3 {
    font-size: 17px;
    margin-bottom: 18px;
}

.form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 15px;
}

input,
textarea {
    width: 100%;
    padding: 12px 14px;
    border: 1px solid #dce4ee;
    border-radius: 9px;
    outline: none;
    font-size: 13px;
}

textarea {
    resize: vertical;
    min-height: 85px;
}

input:focus,
textarea:focus {
    border-color: #28618e;
}

button {
    border: none;
    padding: 10px 16px;
    border-radius: 8px;
    cursor: pointer;
    font-size: 12px;
    font-weight: 600;
    transition: .3s;
}

.btn-primary {
    background: #174d78;
    color: white;
    margin-top: 15px;
}

.btn-primary:hover {
    background: #28618e;
    transform: translateY(-2px);
}

.btn-edit {
    background: #e5effa;
    color: #174d78;
}

.btn-delete {
    background: #fee7e7;
    color: #c03939;
}

.btn-cancel {
    background: #edf0f4;
    color: #526174;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

th,
td {
    text-align: left;
    padding: 14px;
    border-bottom: 1px solid #edf0f4;
    font-size: 12px;
}

th {
    color: #8291a3;
    background: #f8fafc;
}

.badge {
    background: #e5effa;
    color: #174d78;
    padding: 5px 10px;
    border-radius: 20px;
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

.actions {
    display: flex;
    gap: 7px;
}

.search {
    max-width: 300px;
    margin-bottom: 17px;
}

#formEdit {
    display: none;
    animation: muncul .3s ease;
}

@keyframes muncul {
    from {
        opacity: 0;
        transform: translateY(10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.logout {
    color: #ffb7b7 !important;
}

@media(max-width: 1000px) {
    .cards {
        grid-template-columns: 1fr 1fr;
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

    .main {
        margin-left: 70px;
        padding: 18px 12px;
    }

    .cards,
    .form-grid {
        grid-template-columns: 1fr;
    }

    .topbar h2 {
        font-size: 17px;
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
        <a class="active" href="kategori.php">📁 Kategori</a>
        <a href="peminjaman.php">📋 Peminjaman</a>
        <a href="laporan.php">📊 Laporan</a>

        <div class="menu-title">AKUN</div>

        <a class="logout" href="../auth/logout.php">🚪 Logout</a>
    </nav>

</aside>

<!-- MAIN -->
<main class="main">

    <div class="topbar">
        <h2>Manajemen Kategori</h2>

        <div class="user">
            👤 <?= e($_SESSION['nama']) ?> | Admin
        </div>
    </div>

    <div class="welcome">
        <h2>Kelola Kategori Barang 📁</h2>
        <p>
            Tambahkan, ubah, dan kelola kategori barang
            laboratorium melalui sistem LabLoan.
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
            <div style="font-size:24px">📁</div>
            <small>Total Kategori</small>
            <h2><?= $totalKategori ?></h2>
        </div>

        <div class="card">
            <div style="font-size:24px">📦</div>
            <small>Barang yang Memiliki Kategori</small>
            <h2><?= $totalBarangKategori ?></h2>
        </div>

    </div>

    <!-- TAMBAH KATEGORI -->
    <div class="section">

        <h3>➕ Tambah Kategori Baru</h3>

        <form method="POST">

            <input type="hidden" name="csrf"
                   value="<?= e($_SESSION['csrf_kategori']) ?>">

            <div class="form-grid">

                <input
                    type="text"
                    name="nama_kategori"
                    placeholder="Masukkan nama kategori"
                    maxlength="100"
                    required
                >

                <textarea
                    name="keterangan"
                    placeholder="Masukkan keterangan kategori..."
                ></textarea>

            </div>

            <button type="submit" name="tambah" class="btn-primary">
                + Tambah Kategori
            </button>

        </form>

    </div>

    <!-- EDIT KATEGORI -->
    <div class="section" id="formEdit">

        <h3>✏️ Edit Kategori</h3>

        <form method="POST">

            <input type="hidden" name="csrf"
                   value="<?= e($_SESSION['csrf_kategori']) ?>">

            <input type="hidden" name="id" id="edit_id">

            <div class="form-grid">

                <input
                    type="text"
                    name="nama_kategori"
                    id="edit_nama"
                    maxlength="100"
                    placeholder="Nama kategori"
                    required
                >

                <textarea
                    name="keterangan"
                    id="edit_keterangan"
                    placeholder="Keterangan kategori"
                ></textarea>

            </div>

            <button type="submit" name="edit" class="btn-primary">
                Simpan Perubahan
            </button>

            <button type="button" class="btn-cancel"
                    onclick="tutupEdit()">
                Batal
            </button>

        </form>

    </div>

    <!-- TABEL KATEGORI -->
    <div class="section">

        <h3>📋 Daftar Kategori</h3>

        <input
            type="text"
            id="searchKategori"
            class="search"
            placeholder="🔍 Cari kategori..."
            onkeyup="cariKategori()"
        >

        <div class="table-wrap">

            <table id="tabelKategori">

                <thead>
                    <tr>
                        <th>No</th>
                        <th>Nama Kategori</th>
                        <th>Keterangan</th>
                        <th>Total Barang</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($totalKategori > 0): ?>

                    <?php $no = 1; ?>

                    <?php while ($row = mysqli_fetch_assoc($query)): ?>

                    <tr>

                        <td><?= $no++ ?></td>

                        <td>
                            <strong>
                                <?= e($row['nama_kategori']) ?>
                            </strong>
                        </td>

                        <td>
                            <?= e($row['keterangan'] ?: '-') ?>
                        </td>

                        <td>
                            <span class="badge">
                                <?= (int)$row['total_barang'] ?> Barang
                            </span>
                        </td>

                        <td>

                            <div class="actions">

                                <button
                                    type="button"
                                    class="btn-edit"
                                    onclick='editKategori(
                                        <?= json_encode($row, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>
                                    )'
                                >
                                    Edit
                                </button>

                                <form method="POST"
                                    onsubmit="return confirm('Yakin ingin menghapus kategori ini?')">

                                    <input type="hidden" name="csrf"
                                        value="<?= e($_SESSION['csrf_kategori']) ?>">

                                    <input type="hidden" name="id"
                                        value="<?= (int)$row['id'] ?>">

                                    <button
                                        type="submit"
                                        name="hapus"
                                        class="btn-delete"
                                    >
                                        Hapus
                                    </button>

                                </form>

                            </div>

                        </td>

                    </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="5" style="text-align:center;padding:30px">
                            Belum ada kategori. Silakan tambahkan kategori baru.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</main>

<script>

// EDIT KATEGORI
function editKategori(data) {

    document.getElementById('formEdit').style.display = 'block';

    document.getElementById('edit_id').value = data.id;

    document.getElementById('edit_nama').value =
        data.nama_kategori;

    document.getElementById('edit_keterangan').value =
        data.keterangan || '';

    document.getElementById('formEdit').scrollIntoView({
        behavior: 'smooth'
    });
}

// TUTUP FORM EDIT
function tutupEdit() {
    document.getElementById('formEdit').style.display = 'none';
}

// PENCARIAN KATEGORI
function cariKategori() {

    let input = document
        .getElementById('searchKategori')
        .value.toLowerCase();

    let rows = document.querySelectorAll(
        '#tabelKategori tbody tr'
    );

    rows.forEach(function(row) {

        let text = row.textContent.toLowerCase();

        row.style.display =
            text.includes(input) ? '' : 'none';

    });
}

</script>

</body>
</html>
```