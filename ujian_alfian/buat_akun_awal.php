
<?php
require_once "config/koneksi.php";

$akun = [
    [
        'nama' => 'Administrator LabLoan',
        'username' => 'admin',
        'email' => 'admin@labloan.com',
        'password' => 'admin123',
        'role' => 'admin'
    ],
    [
        'nama' => 'Petugas Laboratorium',
        'username' => 'petugas',
        'email' => 'petugas@labloan.com',
        'password' => 'petugas123',
        'role' => 'petugas'
    ],
    [
        'nama' => 'Pelanggan LabLoan',
        'username' => 'pelanggan111',
        'email' => 'pelanggan@labloan.com',
        'password' => 'pelanggan12345',
        'role' => 'pelanggan'
    ]
];

$stmt = mysqli_prepare(
    $conn,
    "INSERT INTO users (nama, username, email, password, role)
     VALUES (?, ?, ?, ?, ?)"
);

foreach ($akun as $data) {
    $nama = $data['nama'];
    $username = $data['username'];
    $email = $data['email'];
    $password = password_hash($data['password'], PASSWORD_DEFAULT);
    $role = $data['role'];

    mysqli_stmt_bind_param(
        $stmt,
        "sssss",
        $nama,
        $username,
        $email,
        $password,
        $role
    );

    if (!mysqli_stmt_execute($stmt)) {
        if (mysqli_stmt_errno($stmt) == 1062) {
            echo "Username " . htmlspecialchars($username) . " sudah tersedia.<br>";
        } else {
            echo "Gagal membuat akun " . htmlspecialchars($username) . ": "
                . htmlspecialchars(mysqli_stmt_error($stmt)) . "<br>";
        }
    } else {
        echo "Akun " . htmlspecialchars($username) . " berhasil dibuat.<br>";
    }
}

mysqli_stmt_close($stmt);
?>
