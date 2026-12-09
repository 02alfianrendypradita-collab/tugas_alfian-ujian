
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

$pesan = '';
$jenisPesan = 'success';

// ==========================================
// AMBIL DATA PELANGGAN
// ==========================================
$stmt = mysqli_prepare(
    $conn,
    "SELECT id, nama, email, password
     FROM users
     WHERE id = ?
     LIMIT 1"
);

mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);

$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$user) {
    session_destroy();
    header("Location: ../auth/login.php");
    exit;
}

// ==========================================
// TOKEN CSRF
// ==========================================
if (empty($_SESSION['csrf_profil'])) {
    $_SESSION['csrf_profil'] = bin2hex(random_bytes(32));
}

// ==========================================
// PROSES UPDATE PROFIL
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_profil'], $token)) {
        $pesan = "Permintaan tidak valid. Silakan muat ulang halaman.";
        $jenisPesan = 'error';

    } else {

        $aksi = $_POST['aksi'] ?? '';

        // ==================================
        // UPDATE DATA DIRI
        // ==================================
        if ($aksi === 'update_profil') {

            $nama = trim($_POST['nama'] ?? '');
            $email = trim($_POST['email'] ?? '');

            if ($nama === '' || $email === '') {
                $pesan = "Nama dan email wajib diisi.";
                $jenisPesan = 'error';

            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $pesan = "Format email tidak valid.";
                $jenisPesan = 'error';

            } else {

                // CEK EMAIL SUDAH DIGUNAKAN ATAU BELUM
                $cek = mysqli_prepare(
                    $conn,
                    "SELECT id FROM users
                     WHERE email = ? AND id != ?
                     LIMIT 1"
                );

                mysqli_stmt_bind_param($cek, "si", $email, $user_id);
                mysqli_stmt_execute($cek);

                $emailAda = mysqli_fetch_assoc(mysqli_stmt_get_result($cek));

                if ($emailAda) {
                    $pesan = "Email sudah digunakan oleh akun lain.";
                    $jenisPesan = 'error';

                } else {

                    $update = mysqli_prepare(
                        $conn,
                        "UPDATE users
                         SET nama = ?, email = ?
                         WHERE id = ?"
                    );

                    mysqli_stmt_bind_param(
                        $update,
                        "ssi",
                        $nama,
                        $email,
                        $user_id
                    );

                    if (mysqli_stmt_execute($update)) {

                        $_SESSION['nama'] = $nama;

                        $user['nama'] = $nama;
                        $user['email'] = $email;

                        $pesan = "Profil berhasil diperbarui.";
                        $jenisPesan = 'success';

                    } else {
                        $pesan = "Gagal memperbarui profil.";
                        $jenisPesan = 'error';
                    }
                }
            }

        // ==================================
        // GANTI PASSWORD
        // ==================================
        } elseif ($aksi === 'ganti_password') {

            $passwordLama = $_POST['password_lama'] ?? '';
            $passwordBaru = $_POST['password_baru'] ?? '';
            $konfirmasi = $_POST['konfirmasi_password'] ?? '';

            if (
                $passwordLama === '' ||
                $passwordBaru === '' ||
                $konfirmasi === ''
            ) {
                $pesan = "Semua kolom password wajib diisi.";
                $jenisPesan = 'error';

            } elseif (!password_verify($passwordLama, $user['password'])) {
                $pesan = "Password lama yang Anda masukkan salah.";
                $jenisPesan = 'error';

            } elseif (strlen($passwordBaru) < 8) {
                $pesan = "Password baru minimal 8 karakter.";
                $jenisPesan = 'error';

            } elseif ($passwordBaru !== $konfirmasi) {
                $pesan = "Konfirmasi password tidak sama.";
                $jenisPesan = 'error';

            } else {

                $hashPassword = password_hash(
                    $passwordBaru,
                    PASSWORD_DEFAULT
                );

                $updatePassword = mysqli_prepare(
                    $conn,
                    "UPDATE users SET password = ? WHERE id = ?"
                );

                mysqli_stmt_bind_param(
                    $updatePassword,
                    "si",
                    $hashPassword,
                    $user_id
                );

                if (mysqli_stmt_execute($updatePassword)) {

                    $user['password'] = $hashPassword;

                    $pesan = "Password berhasil diperbarui.";
                    $jenisPesan = 'success';

                } else {
                    $pesan = "Gagal memperbarui password.";
                    $jenisPesan = 'error';
                }
            }

        } else {
            $pesan = "Aksi tidak dikenali.";
            $jenisPesan = 'error';
        }

        $_SESSION['csrf_profil'] = bin2hex(random_bytes(32));
    }
}

$inisial = strtoupper(substr($user['nama'], 0, 1));
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Profil Saya - LabLoan</title>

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

/* PROFILE LAYOUT */
.profile-layout {
    display: grid;
    grid-template-columns: 300px 1fr;
    gap: 22px;
    align-items: start;
}

.profile-card,
.form-card {
    background: white;
    border: 1px solid #fee2e2;
    border-radius: 17px;
    padding: 25px;
    box-shadow: 0 4px 15px rgba(0,0,0,.03);
    animation: fadeUp .6s ease;
}

/* PROFILE INFO */
.profile-card {
    text-align: center;
}

.avatar {
    width: 105px;
    height: 105px;
    border-radius: 50%;
    background: linear-gradient(135deg, #991b1b, #ef4444);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 42px;
    font-weight: 800;
    margin: 5px auto 17px;
    box-shadow: 0 8px 20px rgba(220,38,38,.2);
}

.profile-card h3 {
    font-size: 19px;
    color: #7f1d1d;
}

.role {
    display: inline-block;
    margin-top: 8px;
    padding: 6px 14px;
    background: #fee2e2;
    color: #991b1b;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 600;
}

.profile-divider {
    height: 1px;
    background: #f5e5e5;
    margin: 22px 0;
}

.profile-info {
    text-align: left;
}

.profile-info div {
    margin-bottom: 16px;
}

.profile-info small {
    display: block;
    color: #a18b8b;
    font-size: 10px;
    margin-bottom: 5px;
}

.profile-info strong {
    color: #493737;
    font-size: 12px;
    word-break: break-word;
}

/* FORM */
.form-card {
    margin-bottom: 20px;
}

.form-card h3 {
    color: #7f1d1d;
    font-size: 17px;
    margin-bottom: 7px;
}

.form-description {
    font-size: 11px;
    color: #998888;
    margin-bottom: 22px;
    line-height: 1.7;
}

.form-group {
    margin-bottom: 17px;
}

.form-group label {
    display: block;
    font-size: 11px;
    font-weight: 600;
    color: #654b4b;
    margin-bottom: 8px;
}

.form-group input {
    width: 100%;
    padding: 12px 14px;
    border: 1px solid #f1cccc;
    border-radius: 10px;
    outline: none;
    font-size: 12px;
    transition: .2s;
    background: #fffdfd;
}

.form-group input:focus {
    border-color: #dc2626;
    box-shadow: 0 0 0 3px rgba(220,38,38,.08);
}

.btn {
    border: none;
    padding: 12px 19px;
    border-radius: 10px;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
    transition: .2s;
}

.btn:hover {
    transform: translateY(-2px);
    opacity: .9;
}

.btn-primary {
    background: linear-gradient(120deg, #991b1b, #dc2626);
    color: white;
}

.btn-password {
    background: #7f1d1d;
    color: white;
}

/* ALERT */
.alert {
    padding: 14px 17px;
    border-radius: 11px;
    margin-bottom: 20px;
    font-size: 12px;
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
    .profile-layout {
        grid-template-columns: 1fr;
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

    .welcome {
        padding: 22px;
    }

    .profile-card,
    .form-card {
        padding: 18px;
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
        <a class="active" href="profil.php">👤 Profil Saya</a>

        <div class="menu-title">AKUN</div>
        <a href="../auth/logout.php">🚪 Logout</a>
    </nav>

</aside>

<main class="main">

    <div class="topbar">
        <h2>Profil Saya</h2>

        <div class="user">
            👤 <?= e($user['nama']) ?> | Pelanggan
        </div>
    </div>

    <div class="welcome">
        <h2>Pengaturan Profil 👤</h2>
        <p>Kelola informasi akun dan keamanan password LabLoan Anda.</p>
    </div>

    <?php if ($pesan !== ''): ?>
        <div class="alert <?= e($jenisPesan) ?>">
            <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <div class="profile-layout">

        <!-- INFORMASI PROFIL -->
        <div class="profile-card">

            <div class="avatar">
                <?= e($inisial) ?>
            </div>

            <h3><?= e($user['nama']) ?></h3>

            <span class="role">👤 Pelanggan</span>

            <div class="profile-divider"></div>

            <div class="profile-info">

                <div>
                    <small>ID Pengguna</small>
                    <strong>#<?= (int)$user['id'] ?></strong>
                </div>

                <div>
                    <small>Nama Lengkap</small>
                    <strong><?= e($user['nama']) ?></strong>
                </div>

                <div>
                    <small>Email</small>
                    <strong><?= e($user['email']) ?></strong>
                </div>

                <div>
                    <small>Jenis Akun</small>
                    <strong>Pelanggan LabLoan</strong>
                </div>

            </div>

        </div>

        <div>

            <!-- FORM UPDATE PROFIL -->
            <div class="form-card">

                <h3>✏️ Edit Informasi Profil</h3>

                <p class="form-description">
                    Perbarui nama dan alamat email yang digunakan pada akun Anda.
                </p>

                <form method="POST">

                    <input type="hidden" name="csrf_token"
                        value="<?= e($_SESSION['csrf_profil']) ?>">

                    <input type="hidden" name="aksi"
                        value="update_profil">

                    <div class="form-group">
                        <label>Nama Lengkap</label>
                        <input
                            type="text"
                            name="nama"
                            value="<?= e($user['nama']) ?>"
                            placeholder="Masukkan nama lengkap"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label>Email</label>
                        <input
                            type="email"
                            name="email"
                            value="<?= e($user['email']) ?>"
                            placeholder="Masukkan email"
                            required
                        >
                    </div>

                    <button type="submit" class="btn btn-primary">
                        💾 Simpan Perubahan
                    </button>

                </form>

            </div>

            <!-- FORM GANTI PASSWORD -->
            <div class="form-card">

                <h3>🔒 Ganti Password</h3>

                <p class="form-description">
                    Gunakan password yang kuat dan minimal 8 karakter untuk menjaga keamanan akun.
                </p>

                <form method="POST">

                    <input type="hidden" name="csrf_token"
                        value="<?= e($_SESSION['csrf_profil']) ?>">

                    <input type="hidden" name="aksi"
                        value="ganti_password">

                    <div class="form-group">
                        <label>Password Lama</label>
                        <input
                            type="password"
                            name="password_lama"
                            placeholder="Masukkan password lama"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label>Password Baru</label>
                        <input
                            type="password"
                            name="password_baru"
                            placeholder="Minimal 8 karakter"
                            minlength="8"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label>Konfirmasi Password Baru</label>
                        <input
                            type="password"
                            name="konfirmasi_password"
                            placeholder="Ulangi password baru"
                            minlength="8"
                            required
                        >
                    </div>

                    <button type="submit" class="btn btn-password">
                        🔐 Perbarui Password
                    </button>

                </form>

            </div>

        </div>

    </div>

</main>

</body>
</html>
