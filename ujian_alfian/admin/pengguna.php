
<?php
require_once "../config/koneksi.php";
require_once "../config/auth_check.php";

cekRole('admin');

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$pesan = "";
$error = "";

// TAMBAH PENGGUNA
if (isset($_POST['tambah'])) {
    $nama = trim($_POST['nama']);
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $role = $_POST['role'];

    if ($nama === "" || $username === "" || $password === "") {
        $error = "Nama, username, dan password wajib diisi.";
    } elseif (!in_array($role, ['admin', 'petugas', 'pelanggan'], true)) {
        $error = "Role tidak valid.";
    } else {
        $cek = mysqli_prepare($conn, "SELECT id FROM users WHERE username=?");
        mysqli_stmt_bind_param($cek, "s", $username);
        mysqli_stmt_execute($cek);
        $hasil = mysqli_stmt_get_result($cek);

        if (mysqli_num_rows($hasil) > 0) {
            $error = "Username sudah digunakan.";
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);

            $stmt = mysqli_prepare($conn,
                "INSERT INTO users (nama, username, email, password, role)
                 VALUES (?, ?, ?, ?, ?)"
            );

            mysqli_stmt_bind_param(
                $stmt, "sssss",
                $nama, $username, $email, $hash, $role
            );

            if (mysqli_stmt_execute($stmt)) {
                $pesan = "Pengguna berhasil ditambahkan.";
            } else {
                $error = "Gagal menambahkan pengguna.";
            }
            mysqli_stmt_close($stmt);
        }
        mysqli_stmt_close($cek);
    }
}

// EDIT PENGGUNA
if (isset($_POST['edit'])) {
    $id = (int)$_POST['id'];
    $nama = trim($_POST['nama']);
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $role = $_POST['role'];
    $password = $_POST['password'];

    if ($id === (int)$_SESSION['user_id'] && $role !== 'admin') {
        $error = "Kamu tidak dapat mengubah role akun admin sendiri.";
    } elseif (!in_array($role, ['admin', 'petugas', 'pelanggan'], true)) {
        $error = "Role tidak valid.";
    } else {
        if ($password !== "") {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = mysqli_prepare($conn,
                "UPDATE users SET nama=?, username=?, email=?, password=?, role=? WHERE id=?"
            );
            mysqli_stmt_bind_param($stmt, "sssssi",
                $nama, $username, $email, $hash, $role, $id
            );
        } else {
            $stmt = mysqli_prepare($conn,
                "UPDATE users SET nama=?, username=?, email=?, role=? WHERE id=?"
            );
            mysqli_stmt_bind_param($stmt, "ssssi",
                $nama, $username, $email, $role, $id
            );
        }

        if (mysqli_stmt_execute($stmt)) {
            $pesan = "Data pengguna berhasil diperbarui.";
        } else {
            $error = "Gagal memperbarui data. Periksa username.";
        }
        mysqli_stmt_close($stmt);
    }
}

// HAPUS PENGGUNA
if (isset($_POST['hapus'])) {
    $id = (int)$_POST['id'];

    if ($id === (int)$_SESSION['user_id']) {
        $error = "Akun yang sedang digunakan tidak dapat dihapus.";
    } else {
        $stmt = mysqli_prepare($conn, "DELETE FROM users WHERE id=?");
        mysqli_stmt_bind_param($stmt, "i", $id);

        if (mysqli_stmt_execute($stmt)) {
            $pesan = "Pengguna berhasil dihapus.";
        } else {
            $error = "Pengguna tidak dapat dihapus karena masih memiliki data peminjaman.";
        }
        mysqli_stmt_close($stmt);
    }
}

$data = mysqli_query($conn, "SELECT id, nama, username, email, role, created_at FROM users ORDER BY id DESC");

$total = mysqli_num_rows($data);
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manajemen Pengguna - LabLoan</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
*{margin:0;padding:0;box-sizing:border-box;font-family:Poppins,sans-serif}
body{background:#f3f6fb;color:#26374b}
.sidebar{width:250px;background:#153d63;color:white;height:100vh;position:fixed;padding:25px 18px}
.logo{font-size:25px;font-weight:700;margin-bottom:40px;padding-left:12px}
.menu-title{font-size:11px;color:#9db6ce;margin:20px 12px 10px}
.menu a{display:block;color:#dbe8f5;text-decoration:none;padding:13px 14px;border-radius:9px;margin:5px 0;font-size:13px}
.menu a:hover,.menu a.active{background:#28618e;color:white}
.main{margin-left:250px;padding:30px}
.topbar{display:flex;justify-content:space-between;align-items:center;margin-bottom:25px}
.user{background:white;padding:11px 17px;border-radius:10px;font-size:13px}
.card{background:white;padding:22px;border-radius:14px;margin-bottom:22px;box-shadow:0 4px 15px #183d630a}
.card h3{margin-bottom:15px}
.stat{font-size:28px;font-weight:700;color:#173e65}
.form-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:15px}
input,select{width:100%;padding:12px;border:1px solid #dce4ee;border-radius:8px;outline:none}
input:focus,select:focus{border-color:#28618e}
button{border:0;padding:11px 17px;border-radius:8px;cursor:pointer;font-weight:600}
.btn-add{background:#174d78;color:white;margin-top:15px}
.btn-edit{background:#e5effa;color:#174d78}
.btn-delete{background:#fee7e7;color:#c03939}
.table-wrap{overflow-x:auto}
table{width:100%;border-collapse:collapse;min-width:700px}
th,td{text-align:left;padding:13px;border-bottom:1px solid #edf0f4;font-size:12px}
th{background:#f8fafc;color:#8291a3}
.role{padding:5px 10px;border-radius:20px;background:#e5effa;color:#174d78}
.alert{padding:13px;border-radius:9px;margin-bottom:18px;font-size:13px}
.success{background:#e2f6e9;color:#187747}
.danger{background:#fee7e7;color:#b52c2c}
.actions{display:flex;gap:7px}
@media(max-width:650px){
.sidebar{width:70px;padding:20px 8px}
.logo{font-size:12px;padding:0;text-align:center}
.menu-title{display:none}
.menu a{font-size:0;text-align:center;padding:14px 2px}
.menu a::first-letter{font-size:17px}
.main{margin-left:70px;padding:18px 12px}
.form-grid{grid-template-columns:1fr}
.topbar h2{font-size:17px}
}
</style>
</head>
<body>

<aside class="sidebar">
    <div class="logo">🔬 LabLoan</div>
    <div class="menu-title">MENU UTAMA</div>
    <nav class="menu">
        <a href="dashboard.php">🏠 Dashboard</a>
        <a class="active" href="pengguna.php">👥 Pengguna</a>
        <a href="barang.php">📦 Data Barang</a>
        <a href="barcode_barang.php">🏷️ Barcode Barang</a>
        <a href="kategori.php">📁 Kategori</a>
        <a href="peminjaman.php">📋 Peminjaman</a>
        <a href="laporan.php">📊 Laporan</a>
        <div class="menu-title">AKUN</div>
        <a href="../auth/logout.php">🚪 Logout</a>
    </nav>
</aside>

<main class="main">

<div class="topbar">
    <h2>Manajemen Pengguna</h2>
    <div class="user">👤 <?= e($_SESSION['nama']) ?> | Admin</div>
</div>

<?php if ($pesan): ?>
<div class="alert success"><?= e($pesan) ?></div>
<?php endif; ?>

<?php if ($error): ?>
<div class="alert danger"><?= e($error) ?></div>
<?php endif; ?>

<div class="card">
    <small>Total Pengguna Terdaftar</small>
    <div class="stat"><?= $total ?> Pengguna</div>
</div>

<div class="card">
    <h3>➕ Tambah Pengguna Baru</h3>

    <form method="POST">
        <div class="form-grid">
            <input type="text" name="nama" placeholder="Nama lengkap" required>
            <input type="text" name="username" placeholder="Username" required>
            <input type="email" name="email" placeholder="Email">
            <input type="password" name="password" placeholder="Password" required>

            <select name="role" required>
                <option value="">Pilih Role</option>
                <option value="admin">Admin</option>
                <option value="petugas">Petugas</option>
                <option value="pelanggan">Pelanggan</option>
            </select>
        </div>
        <button class="btn-add" type="submit" name="tambah">Tambah Pengguna</button>
    </form>
</div>

<div class="card">
    <h3>📋 Daftar Pengguna</h3>

    <div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Nama</th>
                <th>Username</th>
                <th>Email</th>
                <th>Role</th>
                <th>Tanggal Daftar</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
        <?php $no=1; while($row=mysqli_fetch_assoc($data)): ?>
            <tr>
                <td><?= $no++ ?></td>
                <td><?= e($row['nama']) ?></td>
                <td><?= e($row['username']) ?></td>
                <td><?= e($row['email']) ?></td>
                <td><span class="role"><?= e(ucfirst($row['role'])) ?></span></td>
                <td><?= e($row['created_at']) ?></td>
                <td>
                    <div class="actions">
                    <button class="btn-edit" type="button"
                        onclick='editUser(<?= json_encode($row, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>
                        Edit
                    </button>

                    <form method="POST" onsubmit="return confirm('Yakin ingin menghapus pengguna ini?')">
                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                        <button class="btn-delete" name="hapus">Hapus</button>
                    </form>
                    </div>
                </td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table>
    </div>
</div>

<div class="card" id="formEdit" style="display:none">
    <h3>✏️ Edit Pengguna</h3>
    <form method="POST">
        <input type="hidden" name="id" id="edit_id">

        <div class="form-grid">
            <input type="text" name="nama" id="edit_nama" placeholder="Nama" required>
            <input type="text" name="username" id="edit_username" placeholder="Username" required>
            <input type="email" name="email" id="edit_email" placeholder="Email">
            <input type="password" name="password" placeholder="Password baru (kosongkan jika tidak diganti)">

            <select name="role" id="edit_role" required>
                <option value="admin">Admin</option>
                <option value="petugas">Petugas</option>
                <option value="pelanggan">Pelanggan</option>
            </select>
        </div>

        <button class="btn-add" name="edit">Simpan Perubahan</button>
        <button type="button" onclick="document.getElementById('formEdit').style.display='none'">Batal</button>
    </form>
</div>

</main>

<script>
function editUser(user) {
    document.getElementById('formEdit').style.display = 'block';
    document.getElementById('edit_id').value = user.id;
    document.getElementById('edit_nama').value = user.nama;
    document.getElementById('edit_username').value = user.username;
    document.getElementById('edit_email').value = user.email || '';
    document.getElementById('edit_role').value = user.role;

    document.getElementById('formEdit').scrollIntoView({
        behavior: 'smooth'
    });
}
</script>

</body>
</html>
```