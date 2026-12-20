<?php
session_start();
require_once '../config/database.php';
require_once '../auth/role_check.php';

// Sesuai PDF Bab 4: hanya Admin, Owner, dan Gudang yang boleh edit
requireRole(['Admin', 'Owner', 'Gudang']);

// ==========================================
// VARIABEL SIDEBAR UNIVERSAL
// ==========================================
$base_path   = '../';
$active_page = 'gudang';
// ==========================================

// Helper escape HTML
if (!function_exists('e')) {
    function e($value) { return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8"); }
}

// Validasi ID
$id = (int)($_GET['id'] ?? 0);
if ($id < 1) {
    header("Location: master-stok.php?pesan=id_tidak_valid");
    exit;
}

// [FIX] Ganti $pdo (PDO) → $conn (MySQLi)
$stmt = $conn->prepare("SELECT * FROM inventory_items WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$item = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$item) {
    header("Location: master-stok.php?pesan=data_tidak_ditemukan");
    exit;
}

$error = "";

// Nilai default untuk form preservation
$old_input = [
    'kode'         => $item['kode'] ?? '',
    'nama'         => $item['nama'] ?? '',
    'kategori'     => $item['kategori'] ?? 'Bahan Baku',
    'satuan'       => $item['satuan'] ?? 'Pcs',
    'stok'         => (string)($item['stok'] ?? '0'),
    'stok_minimum' => (string)($item['stok_minimum'] ?? '0'),
];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $kode         = trim($_POST["kode"] ?? '');
    $nama         = trim($_POST["nama"] ?? '');
    $kategori     = trim($_POST["kategori"] ?? '');
    $satuan       = trim($_POST["satuan"] ?? '');
    $stok         = trim($_POST["stok"] ?? '0');
    $stok_minimum = trim($_POST["stok_minimum"] ?? '0');

    // Simpan untuk form preservation
    $old_input = [
        'kode' => $kode, 'nama' => $nama, 'kategori' => $kategori,
        'satuan' => $satuan, 'stok' => $stok, 'stok_minimum' => $stok_minimum,
    ];

    // Whitelist kategori & satuan (anti manipulasi POST)
    $kategori_valid = ['Bahan Baku', 'Aksesoris', 'Barang Setengah Jadi', 'Barang Jadi'];
    $satuan_valid = ['Meter', 'Roll', 'Pcs', 'Lusin', 'Kg', 'Box', 'Set', 'Liter'];

    // 1. Validasi field wajib
    if ($kode === "" || $nama === "" || $kategori === "" || $satuan === "") {
        $error = "Kode, nama, kategori, dan satuan wajib diisi.";
    }
    // 2. Validasi format kode (alphanumeric + tanda hubung, 3-20 karakter)
    elseif (!preg_match('/^[A-Za-z0-9\-]{3,20}$/', $kode)) {
        $error = "Kode barang harus 3-20 karakter, hanya boleh huruf, angka, atau tanda hubung (-).";
    }
    // 3. Validasi panjang nama (3-100 karakter)
    elseif (strlen($nama) < 3 || strlen($nama) > 100) {
        $error = "Nama barang harus 3-100 karakter.";
    }
    // 4. Validasi kategori (whitelist)
    elseif (!in_array($kategori, $kategori_valid, true)) {
        $error = "Kategori tidak valid.";
    }
    // 5. Validasi satuan (whitelist)
    elseif (!in_array($satuan, $satuan_valid, true)) {
        $error = "Satuan tidak valid.";
    }
    // 6. Validasi stok (harus angka, tidak negatif, max 999999)
    elseif (!is_numeric($stok) || (float)$stok < 0) {
        $error = "Stok harus berupa angka dan tidak boleh negatif.";
    }
    elseif ((float)$stok > 999999) {
        $error = "Stok terlalu besar (maksimal 999.999).";
    }
    // 7. Validasi stok minimum
    elseif (!is_numeric($stok_minimum) || (float)$stok_minimum < 0) {
        $error = "Stok minimum harus berupa angka dan tidak boleh negatif.";
    }
    elseif ((float)$stok_minimum > 999999) {
        $error = "Stok minimum terlalu besar (maksimal 999.999).";
    }
    // 8. Validasi stok minimum tidak boleh > stok saat ini
    elseif ((float)$stok_minimum > (float)$stok) {
        $error = "Stok minimum tidak boleh lebih besar dari stok saat ini.";
    }
    else {
        // 9. Cek duplikasi kode barang (KECUALI ID ini sendiri)
        $cek = $conn->prepare("SELECT id FROM inventory_items WHERE kode = ? AND id != ?");
        $cek->bind_param("si", $kode, $id);
        $cek->execute();
        $kodeSudahAda = $cek->get_result()->fetch_assoc();
        $cek->close();

        if ($kodeSudahAda) {
            $error = "Kode barang sudah digunakan oleh barang lain. Gunakan kode lain.";
        } else {
            // 10. UPDATE data (OOP style, konsisten dengan modul Anggota 1)
            $stok_db = (float)$stok;
            $stok_min_db = (float)$stok_minimum;

            $stmt = $conn->prepare("
                UPDATE inventory_items 
                SET kode = ?, nama = ?, kategori = ?, satuan = ?, stok = ?, stok_minimum = ? 
                WHERE id = ?
            ");
            $stmt->bind_param("ssssddi", $kode, $nama, $kategori, $satuan, $stok_db, $stok_min_db, $id);

            if ($stmt->execute()) {
                $stmt->close();

                // 11. Audit Log (konsisten dengan modul Anggota 1)
                $userId    = (int) $_SESSION["user_id"];
                $aktivitas = "Mengubah data barang di gudang";
                $referensi = "Item ID: " . $id . " (" . $kode . " - " . $nama . ")";

                $log = $conn->prepare(
                    "INSERT INTO activity_logs (user_id, aktivitas, referensi, waktu) VALUES (?, ?, ?, NOW())"
                );
                if ($log) {
                    $log->bind_param("iss", $userId, $aktivitas, $referensi);
                    $log->execute();
                    $log->close();
                }

                // 12. Redirect dengan pesan sukses (konsisten)
                header("Location: master-stok.php?pesan=berhasil_edit");
                exit;
            } else {
                $error = "Barang gagal diperbarui. Silakan coba lagi.";
                $stmt->close();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Edit Barang - KonveksiKu</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    <style>
        :root {
            --sidebar-bg: #1E293B; --sidebar-active: #3B82F6;
            --primary-blue: #2563EB; --main-bg: #F8FAFC;
            --white: #FFFFFF; --success: #10b981; --warning: #f59e0b; --danger: #ef4444;
            --gray-50: #f8fafc; --gray-100: #f1f5f9; --gray-200: #e2e8f0;
            --gray-300: #cbd5e1; --gray-400: #94a3b8; --gray-500: #64748b;
            --gray-600: #475569; --gray-700: #334155; --gray-800: #1e293b; --gray-900: #0f172a;
            --radius: 14px; --radius-sm: 10px; --shadow: 0 1px 3px rgba(0,0,0,0.08);
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', system-ui, sans-serif; background: var(--main-bg); color: var(--gray-800); line-height: 1.6; }
        a { text-decoration: none; color: inherit; }
        .app { display: flex; min-height: 100vh; }
        
        .sidebar { width: 250px; min-width: 250px; background: var(--sidebar-bg); color: var(--white); display: flex; flex-direction: column; padding: 25px 16px 18px; }
        .logo { display: flex; align-items: center; gap: 10px; padding: 0 12px; margin-bottom: 38px; font-size: 23px; font-weight: 800; color: var(--white); }
        .logo i { color: var(--primary-blue); font-size: 25px; }
        .logo span { color: #60A5FA; }
        .nav-title { color: var(--gray-400); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 1.2px; padding: 0 13px; margin-bottom: 12px; }
        .nav-link { display: flex; align-items: center; gap: 12px; padding: 13px 14px; margin-bottom: 7px; color: #CBD5E1; font-size: 14px; font-weight: 500; border-radius: 9px; transition: .2s; }
        .nav-link i { width: 20px; text-align: center; font-size: 16px; }
        .nav-link:hover { background: #334155; color: var(--white); }
        .nav-link.active { background: var(--sidebar-active); color: var(--white); box-shadow: 0 4px 12px rgba(59, 130, 246, .2); }
        .sidebar-footer { display: flex; align-items: center; gap: 11px; border-top: 1px solid #334155; padding: 20px 8px 0; margin-top: auto; }
        .avatar { width: 42px; height: 42px; min-width: 42px; border-radius: 50%; background: var(--primary-blue); color: var(--white); display: flex; align-items: center; justify-content: center; font-size: 14px; font-weight: 800; }
        .user-name { font-size: 12px; font-weight: 700; color: var(--white); line-height: 1.5; }
        .user-role { font-size: 11px; color: var(--gray-400); margin-top: 3px; }

        .main { flex: 1; min-width: 0; display: flex; flex-direction: column; }
        .topbar { background: var(--white); padding: 16px 32px; display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid var(--gray-200); position: sticky; top: 0; z-index: 50; }
        .page-heading h1 { font-size: 20px; font-weight: 800; color: var(--gray-900); margin: 0; }
        .breadcrumb { font-size: 12.5px; color: var(--gray-500); margin-top: 2px; }
        .breadcrumb span { color: var(--primary-blue); }
        .page-content { padding: 28px 32px; flex: 1; }

        .card { background: var(--white); border-radius: var(--radius); box-shadow: var(--shadow); border: 1px solid var(--gray-200); max-width: 800px; }
        .card-header { padding: 18px 22px; border-bottom: 1px solid var(--gray-200); font-weight: 700; font-size: 15px; color: var(--gray-900); }
        .card-body { padding: 24px; }
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        .form-group { display: flex; flex-direction: column; }
        .form-group label { font-size: 14px; font-weight: 600; color: var(--gray-700); margin-bottom: 8px; }
        .form-group label .required { color: var(--danger); margin-left: 3px; }
        .form-control { padding: 10px 14px; border: 1px solid var(--gray-200); border-radius: var(--radius-sm); font-size: 14px; outline: none; font-family: inherit; transition: all .2s; }
        .form-control:focus { border-color: var(--primary-blue); box-shadow: 0 0 0 3px rgba(37,99,235,.15); }
        .form-hint { font-size: 11px; color: var(--gray-500); margin-top: 6px; }
        .btn { padding: 10px 20px; border-radius: var(--radius-sm); font-weight: 600; border: none; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; font-size: 13px; transition: all .2s; }
        .btn-warning { background: var(--warning); color: white; }
        .btn-warning:hover { background: #d97706; }
        .btn-outline { background: var(--white); color: var(--gray-700); border: 1px solid var(--gray-200); }
        .btn-outline:hover { background: var(--gray-50); }
        .btn-group { margin-top: 24px; display: flex; gap: 10px; }
        
        .alert { padding: 12px 18px; border-radius: var(--radius-sm); margin-bottom: 20px; font-size: 13.5px; font-weight: 500; display: flex; align-items: center; gap: 10px; }
        .alert-error { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }

        @media (max-width: 650px) {
            .app { flex-direction: column; }
            .sidebar { width: 100%; min-width: 0; }
            .topbar { flex-direction: column; align-items: flex-start; }
            .page-content { padding: 20px 16px; }
            .form-grid { grid-template-columns: 1fr; }
            .btn-group { flex-direction: column; }
            .btn { width: 100%; }
        }
    </style>
</head>
<body>
<div class="app">
    <?php include '../includes/sidebar.php'; ?>
    <main class="main">
        <header class="topbar">
            <div class="page-heading">
                <h1>Edit Barang</h1>
                <div class="breadcrumb">Beranda / Gudang & Stok / <span>Edit Barang</span></div>
            </div>
        </header>
        <section class="page-content">
            <?php if ($error !== ""): ?>
                <div class="alert alert-error"><i class="fas fa-exclamation-triangle"></i> <?= e($error) ?></div>
            <?php endif; ?>
            
            <div class="card">
                <div class="card-header"><i class="fas fa-edit" style="color:var(--warning); margin-right:8px;"></i>Edit Data: <?= e($item['nama']) ?></div>
                <div class="card-body">
                    <!-- [FIX] Form action: POST ke file ini sendiri (self-submit) agar validasi server-side jalan -->
                    <form action="" method="POST">
                        <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Kode Barang <span class="required">*</span></label>
                                <input type="text" name="kode" class="form-control" value="<?= e($old_input['kode']) ?>" maxlength="20" required>
                                <small class="form-hint">3-20 karakter, huruf/angka/tanda hubung. Harus unik.</small>
                            </div>
                            <div class="form-group">
                                <label>Nama Barang <span class="required">*</span></label>
                                <input type="text" name="nama" class="form-control" value="<?= e($old_input['nama']) ?>" maxlength="100" required>
                                <small class="form-hint">3-100 karakter.</small>
                            </div>
                            <div class="form-group">
                                <label>Kategori <span class="required">*</span></label>
                                <select name="kategori" class="form-control" required>
                                    <option value="Bahan Baku" <?= $old_input['kategori'] === 'Bahan Baku' ? 'selected' : '' ?>>Bahan Baku</option>
                                    <option value="Aksesoris" <?= $old_input['kategori'] === 'Aksesoris' ? 'selected' : '' ?>>Aksesoris</option>
                                    <option value="Barang Setengah Jadi" <?= $old_input['kategori'] === 'Barang Setengah Jadi' ? 'selected' : '' ?>>Barang Setengah Jadi</option>
                                    <option value="Barang Jadi" <?= $old_input['kategori'] === 'Barang Jadi' ? 'selected' : '' ?>>Barang Jadi</option>
                                </select>
                                <small class="form-hint">Pilih kategori barang.</small>
                            </div>
                            <div class="form-group">
                                <label>Satuan <span class="required">*</span></label>
                                <select name="satuan" class="form-control" required>
                                    <option value="Meter" <?= $old_input['satuan'] === 'Meter' ? 'selected' : '' ?>>Meter</option>
                                    <option value="Roll" <?= $old_input['satuan'] === 'Roll' ? 'selected' : '' ?>>Roll</option>
                                    <option value="Pcs" <?= $old_input['satuan'] === 'Pcs' ? 'selected' : '' ?>>Pcs</option>
                                    <option value="Lusin" <?= $old_input['satuan'] === 'Lusin' ? 'selected' : '' ?>>Lusin</option>
                                    <option value="Kg" <?= $old_input['satuan'] === 'Kg' ? 'selected' : '' ?>>Kg</option>
                                    <option value="Box" <?= $old_input['satuan'] === 'Box' ? 'selected' : '' ?>>Box</option>
                                    <option value="Set" <?= $old_input['satuan'] === 'Set' ? 'selected' : '' ?>>Set</option>
                                    <option value="Liter" <?= $old_input['satuan'] === 'Liter' ? 'selected' : '' ?>>Liter</option>
                                </select>
                                <small class="form-hint">Satuan pengukuran barang.</small>
                            </div>
                            <div class="form-group">
                                <label>Stok Saat Ini <span class="required">*</span></label>
                                <input type="number" name="stok" class="form-control" min="0" max="999999" step="0.01" value="<?= e($old_input['stok']) ?>" required>
                                <small class="form-hint">Jumlah stok saat ini. Maksimal 999.999.</small>
                            </div>
                            <div class="form-group">
                                <label>Stok Minimum <span class="required">*</span></label>
                                <input type="number" name="stok_minimum" class="form-control" min="0" max="999999" step="0.01" value="<?= e($old_input['stok_minimum']) ?>" required>
                                <small class="form-hint">Batas minimum stok. Tidak boleh lebih besar dari stok saat ini.</small>
                            </div>
                        </div>
                        <div class="btn-group">
                            <button type="submit" class="btn btn-warning"><i class="fas fa-save"></i> Simpan Perubahan</button>
                            <a href="master-stok.php" class="btn btn-outline"><i class="fas fa-times"></i> Batal</a>
                        </div>
                    </form>
                </div>
            </div>
        </section>
    </main>
</div>
</body>
</html>