<?php
session_start();
require_once '../../config/database.php';

// 1. Pastikan request berasal dari form POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../barang-keluar.php?err=Akses ditolak");
    exit;
}

// 2. Ambil dan bersihkan data dari form (DITAMBAHKAN: catatan)
$tanggal   = $_POST['tanggal'] ?? date('Y-m-d');
$item_id   = (int)($_POST['item_id'] ?? 0);
$qty       = (float)($_POST['qty'] ?? 0);
$referensi = trim($_POST['referensi'] ?? '');
$catatan   = trim($_POST['catatan'] ?? '');
$user_id   = $_SESSION['user_id'] ?? $_SESSION['id'] ?? 1;

// 3. Validasi dasar
if ($item_id <= 0) {
    header("Location: ../barang-keluar.php?err=Silakan pilih barang dari daftar.");
    exit;
}
if ($qty <= 0) {
    header("Location: ../barang-keluar.php?err=Jumlah keluar harus lebih dari 0.");
    exit;
}
if (empty($referensi)) {
    header("Location: ../barang-keluar.php?err=Referensi (No. Order / Job) wajib diisi.");
    exit;
}

try {
    // 4. CEK STOK TERKINI (Pencegahan Stok Minus - Logika Bagus dari Anggota 4)
    $stmt_cek = $conn->prepare("SELECT stok, nama FROM inventory_items WHERE id = ?");
    $stmt_cek->bind_param("i", $item_id);
    $stmt_cek->execute();
    $barang = $stmt_cek->get_result()->fetch_assoc();

    if (!$barang) {
        header("Location: ../barang-keluar.php?err=Barang tidak ditemukan di database.");
        exit;
    }

    if ($barang['stok'] < $qty) {
        $err_msg = urlencode("Stok tidak mencukupi! Stok saat ini: {$barang['stok']}, diminta: {$qty}");
        header("Location: ../barang-keluar.php?err=" . $err_msg);
        exit;
    }

    // 5. Proses Database dengan Transaction (Agar aman & sinkron)
    $conn->begin_transaction();

    // LANGKAH A: Catat riwayat transaksi 
    // PERHATIAN: 'keluar' harus huruf kecil sesuai ENUM database!
    // DITAMBAHKAN: kolom catatan agar data dari form tidak hilang
    $stmt1 = $conn->prepare("
        INSERT INTO inventory_transactions (item_id, tipe, qty, tanggal, referensi, catatan, user_id) 
        VALUES (?, 'keluar', ?, ?, ?, ?, ?)
    ");
    $stmt1->bind_param("isdssi", $item_id, $qty, $tanggal, $referensi, $catatan, $user_id);
    if (!$stmt1->execute()) {
        throw new Exception("Gagal mencatat riwayat: " . $stmt1->error);
    }

    // LANGKAH B: Kurangi stok di master barang
    $stmt2 = $conn->prepare("UPDATE inventory_items SET stok = stok - ? WHERE id = ?");
    $stmt2->bind_param("di", $qty, $item_id);
    if (!$stmt2->execute()) {
        throw new Exception("Gagal update stok: " . $stmt2->error);
    }

    // Jika kedua langkah sukses, simpan perubahan (Commit)
    $conn->commit();
    
    header("Location: ../barang-keluar.php?msg=Barang keluar berhasil dicatat dan stok diperbarui!");
    exit;

} catch (Exception $e) {
    // Jika ada 1 langkah yang gagal, batalkan semua (Rollback)
    $conn->rollback();
    
    error_log("Error Simpan Barang Keluar: " . $e->getMessage());
    header("Location: ../barang-keluar.php?err=" . urlencode("Gagal menyimpan: " . $e->getMessage()));
    exit;
}
?>