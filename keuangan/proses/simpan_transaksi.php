<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../auth/role_check.php';

requireRole(['Keuangan', 'Admin', 'Owner']);

// Hanya terima POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../tambah_transaksi.php");
    exit;
}

$jenis     = $_POST['jenis'] ?? 'pemasukan';
$tanggal   = trim($_POST['tanggal'] ?? '');
$kategori  = trim($_POST['kategori'] ?? '');
$nominal   = trim($_POST['nominal'] ?? '');
$ket       = trim($_POST['keterangan'] ?? '');
// Field keterangan: pemasukan pakai 'sumber', pengeluaran pakai 'tujuan'
$sumber_tujuan = trim($_POST['sumber'] ?? $_POST['tujuan'] ?? '');

// Whitelist jenis
if (!in_array($jenis, ['pemasukan', 'pengeluaran'], true)) {
    header("Location: ../tambah_transaksi.php?pesan=data_tidak_valid");
    exit;
}
$isIn = ($jenis === 'pemasukan');

// Whitelist kategori
$kategori_in  = ['Pembayaran Pelanggan', 'Lain-lain'];
$kategori_out = ['Pembelian Bahan', 'Biaya Operasional', 'Pembayaran Gaji'];

// Validasi
if ($tanggal === '' || $kategori === '' || $sumber_tujuan === '' || $nominal === '') {
    header("Location: ../tambah_transaksi.php?jenis={$jenis}&pesan=data_tidak_valid");
    exit;
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
    header("Location: ../tambah_transaksi.php?jenis={$jenis}&pesan=data_tidak_valid");
    exit;
}
if ($tanggal > date('Y-m-d')) {
    header("Location: ../tambah_transaksi.php?jenis={$jenis}&pesan=data_tidak_valid");
    exit;
}
if (!is_numeric($nominal) || (float)$nominal <= 0 || (float)$nominal > 999999999) {
    header("Location: ../tambah_transaksi.php?jenis={$jenis}&pesan=data_tidak_valid");
    exit;
}
if (strlen($sumber_tujuan) < 3 || strlen($sumber_tujuan) > 100) {
    header("Location: ../tambah_transaksi.php?jenis={$jenis}&pesan=data_tidak_valid");
    exit;
}
if (strlen($ket) > 500) {
    header("Location: ../tambah_transaksi.php?jenis={$jenis}&pesan=data_tidak_valid");
    exit;
}
if ($isIn && !in_array($kategori, $kategori_in, true)) {
    header("Location: ../tambah_transaksi.php?jenis={$jenis}&pesan=data_tidak_valid");
    exit;
}
if (!$isIn && !in_array($kategori, $kategori_out, true)) {
    header("Location: ../tambah_transaksi.php?jenis={$jenis}&pesan=data_tidak_valid");
    exit;
}

try {
    $nominal_db = (float)$nominal;

    if ($isIn) {
        // [PENTING] income_transactions: kolom = tanggal, kategori, SUMBER, nominal, referensi, keterangan
        // TIDAK ADA user_id!
        $stmt = $conn->prepare(
            "INSERT INTO income_transactions (tanggal, kategori, sumber, nominal, referensi, keterangan)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param("sssdss", $tanggal, $kategori, $sumber_tujuan, $nominal_db, $sumber_tujuan, $ket);
    } else {
        // [PENTING] expense_transactions: kolom = tanggal, kategori, TUJUAN, nominal, referensi, keterangan
        // TIDAK ADA user_id!
        $stmt = $conn->prepare(
            "INSERT INTO expense_transactions (tanggal, kategori, tujuan, nominal, referensi, keterangan)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param("sssdss", $tanggal, $kategori, $sumber_tujuan, $nominal_db, $sumber_tujuan, $ket);
    }

    if ($stmt->execute()) {
        $stmt->close();

        // Audit log (activity_logs MEMANG punya user_id — di sini baru boleh pakai)
        $userId    = (int)($_SESSION['user_id'] ?? 0);
        $aktivitas = $isIn ? "Mencatat pemasukan" : "Mencatat pengeluaran";
        $referensi = $sumber_tujuan . " - Rp " . number_format($nominal_db, 0, ',', '.');

        $log = $conn->prepare("INSERT INTO activity_logs (user_id, aktivitas, referensi, waktu) VALUES (?, ?, ?, NOW())");
        if ($log) {
            $log->bind_param("iss", $userId, $aktivitas, $referensi);
            $log->execute();
            $log->close();
        }

        header("Location: ../keuangan.php?pesan=berhasil_" . ($isIn ? "masuk" : "keluar"));
        exit;
    } else {
        throw new Exception($stmt->error);
    }
} catch (Throwable $e) {
    error_log("Simpan Transaksi: " . $e->getMessage());
    header("Location: ../tambah_transaksi.php?jenis={$jenis}&pesan=gagal");
    exit;
}
?>