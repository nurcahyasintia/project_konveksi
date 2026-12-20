<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../auth/role_check.php';

// Sesuai PDF Bab 4: hanya Admin, Owner, dan Gudang yang boleh akses
requireRole(['Admin', 'Owner', 'Gudang']);

// Set header JSON
header('Content-Type: application/json; charset=utf-8');

// 1. Ambil & validasi item_id
$item_id = (int)($_GET['item_id'] ?? 0);

if ($item_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'ID barang tidak valid']);
    exit;
}

try {
    // 2. Query stok barang (MySQLi - Ganti $pdo jadi $conn)
    $stmt = $conn->prepare("SELECT stok, nama, satuan FROM inventory_items WHERE id = ?");
    $stmt->bind_param("i", $item_id);
    $stmt->execute();
    $item = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    // 3. Return JSON
    if ($item) {
        echo json_encode([
            'success' => true, 
            'stok' => (float)$item['stok'],
            'nama' => $item['nama'],      // Bonus: untuk UX
            'satuan' => $item['satuan']   // Bonus: untuk UX
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Barang tidak ditemukan']);
    }
    exit;

} catch (Exception $e) {
    error_log("Error Get Stok: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Gagal mengambil data stok']);
    exit;
}
?>