<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../auth/role_check.php';

// Sesuai PDF Bab 4: hanya Admin, Owner, dan Gudang yang boleh akses
requireRole(['Admin', 'Owner', 'Gudang']);

// 1. Pastikan request dari POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../tambah-barang.php");
    exit;
}

// 2. Ambil data dari form
$kode         = trim($_POST['kode'] ?? '');
$nama         = trim($_POST['nama'] ?? '');
$kategori     = trim($_POST['kategori'] ?? '');
$satuan       = trim($_POST['satuan'] ?? '');
$stok         = trim($_POST['stok'] ?? '0');
$stok_minimum = trim($_POST['stok_minimum'] ?? '0');

// Whitelist kategori & satuan (anti manipulasi POST)
$kategori_valid = ['Bahan Baku', 'Aksesoris', 'Barang Setengah Jadi', 'Barang Jadi'];
$satuan_valid = ['Meter', 'Roll', 'Pcs', 'Lusin', 'Kg', 'Box', 'Set', 'Liter'];

// 3. Validasi lengkap
if ($kode === "" || $nama === "" || $kategori === "" || $satuan === "") {
    header("Location: ../tambah-barang.php?pesan=data_tidak_valid");
    exit;
}
elseif (!preg_match('/^[A-Za-z0-9\-]{3,20}$/', $kode)) {
    header("Location: ../tambah-barang.php?pesan=data_tidak_valid");
    exit;
}
elseif (strlen($nama) < 3 || strlen($nama) > 100) {
    header("Location: ../tambah-barang.php?pesan=data_tidak_valid");
    exit;
}
elseif (!in_array($kategori, $kategori_valid, true)) {
    header("Location: ../tambah-barang.php?pesan=data_tidak_valid");
    exit;
}
elseif (!in_array($satuan, $satuan_valid, true)) {
    header("Location: ../tambah-barang.php?pesan=data_tidak_valid");
    exit;
}
elseif (!is_numeric($stok) || (float)$stok < 0 || (float)$stok > 999999) {
    header("Location: ../tambah-barang.php?pesan=data_tidak_valid");
    exit;
}
elseif (!is_numeric($stok_minimum) || (float)$stok_minimum < 0 || (float)$stok_minimum > 999999) {
    header("Location: ../tambah-barang.php?pesan=data_tidak_valid");
    exit;
}
elseif ((float)$stok_minimum > (float)$stok) {
    header("Location: ../tambah-barang.php?pesan=data_tidak_valid");
    exit;
}

try {
    // 4. Cek duplikasi kode barang
    $stmt_cek = $conn->prepare("SELECT id FROM inventory_items WHERE kode = ?");
    $stmt_cek->bind_param("s", $kode);
    $stmt_cek->execute();
    if ($stmt_cek->get_result()->num_rows > 0) {
        $stmt_cek->close();
        header("Location: ../tambah-barang.php?pesan=kode_sudah_ada");
        exit;
    }
    $stmt_cek->close();

    // 5. INSERT data barang baru ke master
    $stok_db = (float)$stok;
    $stok_min_db = (float)$stok_minimum;

    $stmt_insert = $conn->prepare("
        INSERT INTO inventory_items (kode, nama, kategori, satuan, stok, stok_minimum) 
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt_insert->bind_param("ssssdd", $kode, $nama, $kategori, $satuan, $stok_db, $stok_min_db);
    
    if ($stmt_insert->execute()) {
        $itemId = $conn->insert_id;
        $stmt_insert->close();

        // 6. Audit Log (pakai VARIABEL, bukan string literal!)
        $userId    = (int) $_SESSION["user_id"];
        $aktivitas = "Menambahkan barang baru ke gudang";
        $referensi = "Item ID: " . $itemId . " (" . $kode . " - " . $nama . ")";

        $log = $conn->prepare(
            "INSERT INTO activity_logs (user_id, aktivitas, referensi, waktu) VALUES (?, ?, ?, NOW())"
        );
        if ($log) {
            $log->bind_param("iss", $userId, $aktivitas, $referensi);
            $log->execute();
            $log->close();
        }

        // 7. Jika stok awal > 0, catat sebagai transaksi "Masuk"
        if ($stok_db > 0) {
            $tipe = 'masuk';  // enum huruf kecil sesuai DB
            $trx = $conn->prepare(
                "INSERT INTO inventory_transactions (item_id, tipe, qty, tanggal, referensi, user_id) 
                 VALUES (?, ?, ?, NOW(), 'Stok awal saat barang ditambahkan', ?)"
            );
            $trx->bind_param("isdi", $itemId, $tipe, $stok_db, $userId);
            $trx->execute();
            $trx->close();
        }

        // 8. Redirect dengan pesan sukses (konsisten)
        header("Location: ../master-stok.php?pesan=berhasil_tambah");
        exit;
    } else {
        throw new Exception("Gagal menyimpan: " . $conn->error);
    }
} catch (Exception $e) {
    error_log("Error Tambah Barang: " . $e->getMessage());
    header("Location: ../tambah-barang.php?pesan=gagal");
    exit;
}
?>