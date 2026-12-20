<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../auth/role_check.php';

// Sesuai PDF Bab 4: hanya Admin, Owner, dan Gudang yang boleh akses
requireRole(['Admin', 'Owner', 'Gudang']);

// 1. Hanya terima POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../barang-masuk.php");
    exit;
}

// 2. Ambil & sanitasi data
$tanggal   = trim($_POST['tanggal'] ?? '');
$item_id   = (int)($_POST['item_id'] ?? 0);
$qty       = (float)($_POST['qty'] ?? 0);
$referensi = trim($_POST['referensi'] ?? '');
$catatan   = trim($_POST['catatan'] ?? '');

// 3. user_id WAJIB dari session (jangan fallback ke 1!)
$user_id = (int)($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) {
    header("Location: ../../auth/login.php");
    exit;
}

// 4. Validasi lengkap
if ($tanggal === '' || $item_id <= 0 || $qty <= 0 || $referensi === '') {
    header("Location: ../barang-masuk.php?pesan=data_tidak_valid");
    exit;
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
    header("Location: ../barang-masuk.php?pesan=data_tidak_valid");
    exit;
}
if ($tanggal > date('Y-m-d') || $tanggal < '2015-01-01') {
    header("Location: ../barang-masuk.php?pesan=data_tidak_valid");
    exit;
}
if ($qty > 999999) {
    header("Location: ../barang-masuk.php?pesan=data_tidak_valid");
    exit;
}
if (strlen($referensi) < 3 || strlen($referensi) > 50) {
    header("Location: ../barang-masuk.php?pesan=data_tidak_valid");
    exit;
}
if (strlen($catatan) > 500) {
    header("Location: ../barang-masuk.php?pesan=data_tidak_valid");
    exit;
}

try {
    // 5. Validasi item exists & ambil data barang
    $stmt_item = $conn->prepare("SELECT id, nama, satuan, stok FROM inventory_items WHERE id = ?");
    $stmt_item->bind_param("i", $item_id);
    $stmt_item->execute();
    $item = $stmt_item->get_result()->fetch_assoc();
    $stmt_item->close();

    if (!$item) {
        header("Location: ../barang-masuk.php?pesan=data_tidak_valid");
        exit;
    }

    // 6. TRANSACTION (anti race condition)
    $conn->begin_transaction();

    try {
        // Update stok barang (tambah qty)
        $stmt_update = $conn->prepare("UPDATE inventory_items SET stok = stok + ? WHERE id = ?");
        $stmt_update->bind_param("di", $qty, $item_id);
        if (!$stmt_update->execute()) {
            throw new Exception("Gagal update stok: " . $stmt_update->error);
        }
        $stmt_update->close();

        // Insert transaksi
        // [FIX] tipe = 'masuk' (huruf kecil sesuai enum DB), BUKAN 'Masuk'
        $tipe = 'masuk';
        $stmt_trx = $conn->prepare(
            "INSERT INTO inventory_transactions (item_id, tipe, qty, referensi, catatan, tanggal, user_id) 
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt_trx->bind_param("isdsssi", $item_id, $tipe, $qty, $referensi, $catatan, $tanggal, $user_id);
        if (!$stmt_trx->execute()) {
            throw new Exception("Gagal catat transaksi: " . $stmt_trx->error);
        }
        $trx_id = $conn->insert_id;
        $stmt_trx->close();

        $conn->commit();

        // 7. Audit Log (pakai VARIABEL, bukan string literal!)
        $aktivitas = "Mencatat barang masuk";
        $referensi_log = "Trx ID: " . $trx_id . " - " . $item["nama"] . " +" . $qty . " " . $item["satuan"] . " (Ref: " . $referensi . ")";
        $log = $conn->prepare("INSERT INTO activity_logs (user_id, aktivitas, referensi, waktu) VALUES (?, ?, ?, NOW())");
        if ($log) {
            $log->bind_param("iss", $user_id, $aktivitas, $referensi_log);
            $log->execute();
            $log->close();
        }

        // 8. Redirect sukses (konsisten ?pesan=)
        header("Location: ../index.php?pesan=berhasil_masuk");
        exit;

    } catch (Exception $e) {
        $conn->rollback();
        error_log("Simpan Barang Masuk (Tx): " . $e->getMessage());
        header("Location: ../barang-masuk.php?pesan=gagal");
        exit;
    }

} catch (Exception $e) {
    error_log("Simpan Barang Masuk: " . $e->getMessage());
    header("Location: ../barang-masuk.php?pesan=gagal");
    exit;
}
?>