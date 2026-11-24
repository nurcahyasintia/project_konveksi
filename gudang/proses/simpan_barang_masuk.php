<?php
session_start();
require_once __DIR__ . '/../../config/database.php';

// 1. Hanya terima POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../barang-masuk.php?err=Akses ditolak");
    exit;
}

// 2. Ambil & sanitasi data
$tanggal   = $_POST['tanggal'] ?? '';
$item_id   = (int)($_POST['item_id'] ?? 0);
$qty       = (float)($_POST['qty'] ?? 0);
$referensi = trim($_POST['referensi'] ?? '');
$catatan   = trim($_POST['catatan'] ?? '');

// 3. user_id WAJIB (kolom NOT NULL tanpa default) — ambil dari session login
$user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? 1;

// 4. Validasi
if (empty($tanggal)) {
    header("Location: ../barang-masuk.php?err=Tanggal wajib diisi"); exit;
}
if ($item_id <= 0) {
    header("Location: ../barang-masuk.php?err=Silakan pilih barang dari daftar"); exit;
}
if ($qty <= 0) {
    header("Location: ../barang-masuk.php?err=Jumlah masuk harus lebih dari 0"); exit;
}
if ($referensi === '') {
    header("Location: ../barang-masuk.php?err=Referensi (No. PO / Supplier) wajib diisi"); exit;
}

// 5. Pastikan barang ada di master (mencegah id "hantu" dari dropdown manual)
$cek = $conn->prepare("SELECT id FROM inventory_items WHERE id = ?");
$cek->bind_param("i", $item_id);
$cek->execute();
if ($cek->get_result()->num_rows === 0) {
    header("Location: ../barang-masuk.php?err=Barang tidak ditemukan di master inventory"); exit;
}

// 6. Transaksi atomik: catat mutasi + update stok
$conn->begin_transaction();

try {
    $tipe = 'masuk'; // cocok dengan enum('masuk','keluar') ✅

    // ---- VERSI LENGKAP (setelah ALTER kolom catatan) ----
    $stmt = $conn->prepare("
        INSERT INTO inventory_transactions
            (item_id, tipe, qty, tanggal, referensi, catatan, user_id)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    // i=int  s=string  d=decimal  s=date  s=varchar  s=text  i=int
    $stmt->bind_param("isdsssi", $item_id, $tipe, $qty, $tanggal, $referensi, $catatan, $user_id);

    /* ---- ALTERNATIF TANPA ALTER (hapus kolom catatan & user_id? tidak, user_id tetap wajib) ----
       Kalau kamu TIDAK menjalankan ALTER, pakai blok ini sebagai gantinya:
    $stmt = $conn->prepare("
        INSERT INTO inventory_transactions
            (item_id, tipe, qty, tanggal, referensi, user_id)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt->bind_param("isdsi", $item_id, $tipe, $qty, $tanggal, $referensi, $user_id);
    */

    if (!$stmt->execute()) {
        throw new Exception("Gagal menyimpan transaksi: " . $stmt->error);
    }

    // Update stok di master
    $up = $conn->prepare("UPDATE inventory_items SET stok = stok + ? WHERE id = ?");
    $up->bind_param("di", $qty, $item_id);
    if (!$up->execute()) {
        throw new Exception("Gagal update stok: " . $up->error);
    }

    $conn->commit();
    header("Location: ../barang-masuk.php?msg=Barang masuk berhasil disimpan & stok diperbarui");
    exit;

} catch (Exception $e) {
    $conn->rollback();
    error_log("Simpan Barang Masuk: " . $e->getMessage());
    header("Location: ../barang-masuk.php?err=" . urlencode($e->getMessage()));
    exit;
}