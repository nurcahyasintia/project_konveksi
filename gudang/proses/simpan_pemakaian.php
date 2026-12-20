<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../auth/role_check.php';

// Sesuai PDF Bab 4: hanya Admin, Owner, dan Gudang yang boleh akses
requireRole(['Admin', 'Owner', 'Gudang']);

// 1. Hanya terima POST (jika dibuka via URL langsung → redirect, bukan 404)
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../riwayat.php");
    exit;
}

// 2. Ambil data dari form
$job_id  = (int)($_POST['job_id'] ?? 0);
$item_id = (int)($_POST['item_id'] ?? 0);
$qty     = (float)($_POST['qty'] ?? 0);
$user_id = (int)($_SESSION['user_id'] ?? 0);

// Jika session hilang, paksa login (jangan fallback ke user_id=1!)
if ($user_id <= 0) {
    header("Location: ../../auth/login.php");
    exit;
}

// 3. Validasi lengkap
if ($job_id <= 0 || $item_id <= 0 || $qty <= 0) {
    header("Location: ../riwayat.php?pesan=data_tidak_valid");
    exit;
}
if ($qty > 999999) {
    header("Location: ../riwayat.php?pesan=data_tidak_valid");
    exit;
}

try {
    // 4. Validasi item exists + ambil stok & nama (MySQLi)
    $si = $conn->prepare("SELECT id, nama, satuan, stok FROM inventory_items WHERE id = ?");
    $si->bind_param("i", $item_id);
    $si->execute();
    $item = $si->get_result()->fetch_assoc();
    $si->close();

    if (!$item) {
        header("Location: ../riwayat.php?pesan=data_tidak_valid");
        exit;
    }

    // 5. Validasi job exists
    $sj = $conn->prepare("SELECT id FROM production_jobs WHERE id = ?");
    $sj->bind_param("i", $job_id);
    $sj->execute();
    $job_ok = $sj->get_result()->num_rows > 0;
    $sj->close();

    if (!$job_ok) {
        header("Location: ../riwayat.php?pesan=data_tidak_valid");
        exit;
    }

    // 6. Validasi stok cukup SEBELUM transaksi
    if ((float)$item['stok'] < $qty) {
        header("Location: ../riwayat.php?pesan=stok_tidak_cukup");
        exit;
    }

    // 7. TRANSACTION (anti race condition: 2 user pakai bahan sama bersamaan)
    $conn->begin_transaction();
    try {
        $referensi = 'JOB-' . $job_id;   // penanda pemakaian
        $tanggal   = date('Y-m-d');
        $catatan   = 'Pemakaian bahan untuk produksi ' . $referensi;

        // [FIX] tipe = 'keluar' (sesuai enum DB), BUKAN 'Pemakaian'
        $st = $conn->prepare(
            "INSERT INTO inventory_transactions (item_id, tipe, qty, referensi, catatan, tanggal, user_id)
             VALUES (?, 'keluar', ?, ?, ?, ?, ?)"
        );
        $st->bind_param("idsssi", $item_id, $qty, $referensi, $catatan, $tanggal, $user_id);
        if (!$st->execute()) throw new Exception("Gagal catat riwayat: " . $st->error);
        $trx_id = $conn->insert_id;
        $st->close();

        // Kurangi stok dengan double-check (kondisi stok >= qty)
        $su = $conn->prepare("UPDATE inventory_items SET stok = stok - ? WHERE id = ? AND stok >= ?");
        $su->bind_param("did", $qty, $item_id, $qty);
        $su->execute();
        if ($su->affected_rows === 0) {
            throw new Exception("Stok tidak mencukupi saat update (transaksi bersamaan).");
        }
        $su->close();

        $conn->commit();

        // 8. Audit log (konsisten dengan modul Anggota 1)
        $aktivitas = "Mencatat pemakaian bahan produksi";
        $ref_log   = "Trx ID: " . $trx_id . " - " . $item["nama"] . " -" . $qty . " " . $item["satuan"] . " (" . $referensi . ")";
        $log = $conn->prepare("INSERT INTO activity_logs (user_id, aktivitas, referensi, waktu) VALUES (?, ?, ?, NOW())");
        if ($log) {
            $log->bind_param("iss", $user_id, $aktivitas, $ref_log);
            $log->execute();
            $log->close();
        }

        // 9. Redirect sukses (konsisten ?pesan=)
        header("Location: ../riwayat.php?pesan=berhasil_pemakaian");
        exit;

    } catch (Exception $e) {
        $conn->rollback();
        error_log("Simpan Pemakaian (Tx): " . $e->getMessage());
        header("Location: ../riwayat.php?pesan=gagal_pemakaian");
        exit;
    }

} catch (Exception $e) {
    error_log("Simpan Pemakaian: " . $e->getMessage());
    header("Location: ../riwayat.php?pesan=gagal_pemakaian");
    exit;
}
?>