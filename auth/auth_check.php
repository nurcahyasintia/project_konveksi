<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Cek apakah user sudah login
if (!isset($_SESSION['user_id'])) {
    // [FIX] Gunakan path absolut dari root proyek
    header("Location: /project_konveksi/auth/login.php");
    exit;
}
?>