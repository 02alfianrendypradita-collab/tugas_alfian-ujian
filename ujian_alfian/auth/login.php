
<?php
session_start();

if (isset($_SESSION['user_id'])) {
    $role = $_SESSION['role'];

    if ($role === 'admin') {
        header("Location: ../admin/dashboard.php");
    } elseif ($role === 'petugas') {
        header("Location: ../petugas/dashboard.php");
    } else {
        header("Location: ../pelanggan/dashboard.php");
    }
    exit;
}

$error = $_SESSION['login_error'] ?? '';
unset($_SESSION['login_error']);
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login - LabLoan</title>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: 'Poppins', sans-serif;
}

body {
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    background: linear-gradient(135deg, #eaf2ff, #f5f8fc);
    padding: 20px;
}

.container {
    width: 100%;
    max-width: 950px;
    min-height: 550px;
    display: grid;
    grid-template-columns: 1fr 1fr;
    background: white;
    border-radius: 22px;
    overflow: hidden;
    box-shadow: 0 15px 50px rgba(30, 60, 100, .12);
}

.left {
    background: linear-gradient(145deg, #123b68, #2476a5);
    color: white;
    padding: 55px 40px;
    display: flex;
    flex-direction: column;
    justify-content: center;
}

.logo {
    font-size: 32px;
    font-weight: 800;
    margin-bottom: 20px;
}

.left h1 {
    font-size: 29px;
    line-height: 1.4;
    margin-bottom: 15px;
}

.left p {
    color: #d9eaff;
    line-height: 1.8;
}

.icon {
    font-size: 90px;
    margin-bottom: 25px;
}

.right {
    padding: 55px 45px;
    display: flex;
    flex-direction: column;
    justify-content: center;
}

.right h2 {
    font-size: 27px;
    color: #173b60;
    margin-bottom: 8px;
}

.subtitle {
    color: #8995a5;
    font-size: 13px;
    margin-bottom: 30px;
}

label {
    font-size: 13px;
    font-weight: 600;
    color: #34465c;
    display: block;
    margin-bottom: 8px;
}

input {
    width: 100%;
    padding: 13px 15px;
    border: 1px solid #dce3ec;
    border-radius: 9px;
    outline: none;
    margin-bottom: 20px;
    font-size: 14px;
}

input:focus {
    border-color: #2476a5;
    box-shadow: 0 0 0 3px rgba(36,118,165,.1);
}

button {
    width: 100%;
    border: none;
    padding: 14px;
    border-radius: 9px;
    background: #17649a;
    color: white;
    font-weight: 600;
    font-size: 15px;
    cursor: pointer;
}

button:hover {
    background: #104c78;
}

.error {
    background: #fff0f0;
    color: #c0392b;
    padding: 12px;
    border-radius: 8px;
    font-size: 12px;
    margin-bottom: 18px;
}

.footer {
    text-align: center;
    color: #9aa5b1;
    font-size: 11px;
    margin-top: 30px;
}

@media(max-width:700px) {
    .container {
        grid-template-columns: 1fr;
    }

    .left {
        padding: 30px;
        text-align: center;
        min-height: 220px;
    }

    .left h1 {
        font-size: 22px;
    }

    .icon {
        font-size: 45px;
        margin-bottom: 10px;
    }

    .right {
        padding: 35px 25px;
    }
}
</style>
</head>

<body>

<div class="container">

    <div class="left">
        <div class="icon">🔬</div>
        <div class="logo">LabLoan.</div>
        <h1>Sistem Peminjaman Alat dan Barang Laboratorium</h1>
        <p>
            Kelola peminjaman, inventaris, dan pengembalian
            alat laboratorium dengan mudah dan terorganisir.
        </p>
    </div>

    <div class="right">
        <h2>Selamat Datang!</h2>
        <p class="subtitle">Silakan login untuk masuk ke sistem LabLoan.</p>

        <?php if ($error): ?>
            <div class="error">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form action="proses_login.php" method="POST">

            <label>Username</label>
            <input
                type="text"
                name="username"
                placeholder="Masukkan username"
                required
                autocomplete="username"
            >

            <label>Password</label>
            <input
                type="password"
                name="password"
                placeholder="Masukkan password"
                required
                autocomplete="current-password"
            >

            <button type="submit">Login Sekarang →</button>

        </form>

        <div class="footer">
            © 2026 LabLoan - Laboratory Management System
        </div>
    </div>

</div>

</body>
</html>
