<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../auth/role_check.php';

// Sesuai PDF Bab 4: hanya Admin, Owner, dan Gudang yang boleh hapus
requireRole(['Admin', 'Owner', 'Gudang']);

// 1. WAJIB method POST (bukan GET) untuk keamanan
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../master-stok.php");
    exit;
}

// 2. Ambil ID dari POST
$id = (int)($_POST['id'] ?? 0);

if ($id <= 0) {
    header("Location: ../master-stok.php?pesan=id_tidak_valid");
    exit;
}

try {
    // 3. Cek apakah barang ada & ambil nama untuk audit log
    $stmt_cek = $conn->prepare("SELECT id, kode, nama FROM inventory_items WHERE id = ?");
    $stmt_cek->bind_param("i", $id);
    $stmt_cek->execute();
    $barang = $stmt_cek->get_result()->fetch_assoc();
    $stmt_cek->close();

    if (!$barang) {
        header("Location: ../master-stok.php?pesan=data_tidak_ditemukan");
        exit;
    }

    // 4. Hapus barang
    $stmt_hapus = $conn->prepare("DELETE FROM inventory_items WHERE id = ?");
    $stmt_hapus->bind_param("i", $id);
    
    if (!$stmt_hapus->execute()) {
        // Cek apakah gagal karena Foreign Key (ada riwayat transaksi)
        if ($conn->errno === 1451) {
            header("Location: ../master-stok.php?pesan=gagal_hapus_referensi");
        } else {
            throw new Exception($stmt_hapus->error);
        }
        exit;
    }
    $stmt_hapus->close();

    // 5. Audit Log (pakai VARIABEL, bukan string literal!)
    $userId    = (int) $_SESSION["user_id"];
    $aktivitas = "Menghapus data barang";
    $referensi = "Item ID: " . $id . " (" . $barang['kode'] . " - " . $barang['nama'] . ")";

    $log = $conn->prepare(
        "INSERT INTO activity_logs (user_id, aktivitas, referensi, waktu) VALUES (?, ?, ?, NOW())"
    );
    if ($log) {
        $log->bind_param("iss", $userId, $aktivitas, $referensi);
        $log->execute();
        $log->close();
    }

    // 6. Redirect sukses (konsisten ?pesan=)
    header("Location: ../master-stok.php?pesan=berhasil_hapus");
    exit;

} catch (Exception $e) {
    error_log("Error Hapus Barang: " . $e->getMessage());
    header("Location: ../master-stok.php?pesan=gagal_hapus");
    exit;
}
?>