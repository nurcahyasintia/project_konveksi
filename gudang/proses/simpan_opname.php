<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../auth/role_check.php';
requireRole(['Admin', 'Owner', 'Gudang']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header("Location: ../opname.php"); exit; }

$tanggal    = trim($_POST['tanggal'] ?? '');
$item_id    = (int)($_POST['item_id'] ?? 0);
$stok_fisik = (float)($_POST['stok_fisik'] ?? -1);
$catatan    = trim($_POST['catatan'] ?? '');
$user_id    = (int)($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) { header("Location: ../../auth/login.php"); exit; }

// Validasi
if ($item_id <= 0 || $stok_fisik < 0 || $tanggal === '' || $stok_fisik > 999999 || strlen($catatan) > 500) {
    header("Location: ../opname.php?pesan=data_tidak_valid"); exit;
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || $tanggal > date('Y-m-d') || $tanggal < '2015-01-01') {
    header("Location: ../opname.php?pesan=data_tidak_valid"); exit;
}

try {
    // Ambil stok AKTUAL dari DB (jangan percaya hidden field POST)
    $si = $conn->prepare("SELECT id, nama, satuan, stok FROM inventory_items WHERE id = ?");
    $si->bind_param("i", $item_id); $si->execute();
    $item = $si->get_result()->fetch_assoc(); $si->close();
    if (!$item) { header("Location: ../opname.php?pesan=barang_tidak_ditemukan"); exit; }

    $stok_sistem = (float)$item['stok'];
    $selisih     = $stok_fisik - $stok_sistem;

    $conn->begin_transaction();
    try {
        // 1. Update stok master = stok fisik
        $su = $conn->prepare("UPDATE inventory_items SET stok = ? WHERE id = ?");
        $su->bind_param("di", $stok_fisik, $item_id); $su->execute(); $su->close();

        // 2. Jika ada selisih, catat ke inventory_transactions (tabel SUDAH ADA)
        if ($selisih != 0) {
            $tipe      = ($selisih > 0) ? 'masuk' : 'keluar';   // enum huruf kecil sesuai DB
            $qty_abs   = abs($selisih);
            $referensi = 'OPNAME-' . date('Ymd');
            $cat       = "Selisih opname: sistem {$stok_sistem} -> fisik {$stok_fisik} {$item['satuan']}";
            if ($catatan !== '') $cat .= " | " . $catatan;

            $st = $conn->prepare("INSERT INTO inventory_transactions (item_id, tipe, qty, referensi, catatan, tanggal, user_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $st->bind_param("isdsssi", $item_id, $tipe, $qty_abs, $referensi, $cat, $tanggal, $user_id);
            if (!$st->execute()) throw new Exception("Gagal catat transaksi: ".$st->error);
            $st->close();
        }

        $conn->commit();

        // 3. Audit log — [FIX] "Melakukan stock opname" dipindah ke variabel $aktivitas
        $aktivitas = "Melakukan stock opname";
        $ref = $item["nama"]." (Sistem: ".$stok_sistem." → Fisik: ".$stok_fisik." ".$item["satuan"].", Selisih: ".$selisih.")";
        $log = $conn->prepare("INSERT INTO activity_logs (user_id, aktivitas, referensi, waktu) VALUES (?, ?, ?, NOW())");
        if ($log) { $log->bind_param("iss", $user_id, $aktivitas, $ref); $log->execute(); $log->close(); }

        header("Location: ../opname.php?pesan=berhasil_opname"); exit;
    } catch (Exception $e) {
        $conn->rollback(); error_log("Opname: ".$e->getMessage());
        header("Location: ../opname.php?pesan=gagal_opname"); exit;
    }
} catch (Exception $e) {
    error_log("Opname: ".$e->getMessage());
    header("Location: ../opname.php?pesan=gagal_opname"); exit;
}
?>