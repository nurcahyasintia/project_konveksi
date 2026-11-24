<?php
session_start();
require_once '../../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../keuangan.php?err=Akses ditolak");
    exit;
}

$jenis    = $_POST['jenis'] ?? 'pemasukan';
$tanggal  = $_POST['tanggal'] ?? date('Y-m-d');
$kategori = trim($_POST['kategori'] ?? '');
$sumber   = trim($_POST['sumber'] ?? '');
$nominal  = (float)($_POST['nominal'] ?? 0);
$user_id  = $_SESSION['user_id'] ?? $_SESSION['id'] ?? 1;

if (!in_array($jenis, ['pemasukan', 'pengeluaran'])) $jenis = 'pemasukan';
if (empty($kategori) || empty($sumber) || $nominal <= 0) {
    header("Location: ../tambah_transaksi.php?jenis={$jenis}&err=" . urlencode("Data tidak valid. Isi kategori, sumber/tujuan, dan nominal > 0."));
    exit;
}

try {
    if ($jenis === 'pemasukan') {
        $stmt = $conn->prepare("INSERT INTO income_transactions (tanggal, kategori, sumber, nominal, user_id) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("ssdsi", $tanggal, $kategori, $sumber, $nominal, $user_id);
    } else {
        $stmt = $conn->prepare("INSERT INTO expense_transactions (tanggal, kategori, tujuan, nominal, user_id) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("ssdsi", $tanggal, $kategori, $sumber, $nominal, $user_id);
    }

    if (!$stmt->execute()) {
        throw new Exception("Gagal menyimpan: " . $stmt->error);
    }

    header("Location: ../keuangan.php?msg=" . urlencode(($jenis === 'pemasukan' ? 'Pemasukan' : 'Pengeluaran') . " berhasil dicatat."));
    exit;
} catch (Exception $e) {
    error_log("Simpan Transaksi: " . $e->getMessage());
    header("Location: ../tambah_transaksi.php?jenis={$jenis}&err=" . urlencode($e->getMessage()));
    exit;
}