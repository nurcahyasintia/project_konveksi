<?php
session_start();
require_once '../../config/database.php';

// 1. Pastikan request dari POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../tambah-barang.php?err=Akses ditolak");
    exit;
}

// 2. Ambil data dari form
$kode         = trim($_POST['kode'] ?? '');
$nama         = trim($_POST['nama'] ?? '');
$kategori     = trim($_POST['kategori'] ?? '');
$satuan       = trim($_POST['satuan'] ?? '');
$stok         = (float)($_POST['stok'] ?? 0);
$stok_minimum = (float)($_POST['stok_minimum'] ?? 0);

// 3. Validasi
if (empty($kode) || empty($nama) || empty($kategori) || empty($satuan)) {
    header("Location: ../tambah-barang.php?err=Semua field wajib diisi dengan benar.");
    exit;
}

try {
    // 4. Cek duplikasi kode barang
    $stmt_cek = $conn->prepare("SELECT id FROM inventory_items WHERE kode = ?");
    $stmt_cek->bind_param("s", $kode);
    $stmt_cek->execute();
    if ($stmt_cek->get_result()->num_rows > 0) {
        header("Location: ../tambah-barang.php?err=Kode barang '{$kode}' sudah terdaftar.");
        exit;
    }

    // 5. INSERT data barang baru ke master (BUKAN update stok)
    $stmt_insert = $conn->prepare("
        INSERT INTO inventory_items (kode, nama, kategori, satuan, stok, stok_minimum) 
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt_insert->bind_param("ssssdd", $kode, $nama, $kategori, $satuan, $stok, $stok_minimum);
    
    if ($stmt_insert->execute()) {
        header("Location: ../index.php?msg=Barang '{$nama}' berhasil ditambahkan ke master stok.");
        exit;
    } else {
        throw new Exception("Gagal menyimpan: " . $conn->error);
    }
} catch (Exception $e) {
    error_log("Error Tambah Barang: " . $e->getMessage());
    header("Location: ../tambah-barang.php?err=Terjadi kesalahan sistem.");
    exit;
}
?>