
<?php
session_start();
require_once "../config/koneksi.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: login.php");
    exit;
}

$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';

if ($username === '' || $password === '') {
    $_SESSION['login_error'] = "Username dan password wajib diisi!";
    header("Location: login.php");
    exit;
}

$query = "SELECT * FROM users WHERE username = ? LIMIT 1";
$stmt = mysqli_prepare($conn, $query);

mysqli_stmt_bind_param($stmt, "s", $username);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$user = mysqli_fetch_assoc($result);

if ($user && password_verify($password, $user['password'])) {

    session_regenerate_id(true);

    $_SESSION['user_id'] = $user['id'];
    $_SESSION['nama'] = $user['nama'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role'] = $user['role'];

    if ($user['role'] === 'admin') {
        header("Location: ../admin/dashboard.php");
    } elseif ($user['role'] === 'petugas') {
        header("Location: ../petugas/dashboard.php");
    } elseif ($user['role'] === 'pelanggan') {
        header("Location: ../pelanggan/dashboard.php");
    } else {
        session_destroy();
        header("Location: login.php");
    }

    exit;

} else {
    $_SESSION['login_error'] = "Username atau password salah!";
    header("Location: login.php");
    exit;
}
