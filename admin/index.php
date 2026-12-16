<?php
// 1. Mulai session (WAJIB)
session_start();

// 2. Cek apakah user sudah login
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit;
}

// 3. Cek apakah user adalah Admin
if ($_SESSION['role'] !== 'Admin') {
    header("Location: ../index.php?error=akses_ditolak");
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Halaman Admin - KonveksiKu</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>

<div class="container mt-5">
    <div class="alert alert-success">
        <h4>Halaman Admin</h4>
        <p class="mb-0">
            Selamat datang,
            <?= htmlspecialchars($_SESSION['nama']); ?>.
        </p>
        <p class="mb-0 mt-2">
            Role Anda: <strong><?= htmlspecialchars($_SESSION['role']); ?></strong>
        </p>
    </div>

    <div class="d-flex gap-2">
        <a href="../index.php" class="btn btn-primary">
            Kembali ke Dashboard
        </a>
        <a href="../auth/logout.php" class="btn btn-danger">
            Logout
        </a>
    </div>
</div>

</body>
</html>