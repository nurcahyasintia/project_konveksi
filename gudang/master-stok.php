<?php
session_start();
require_once '../config/database.php';
require_once '../auth/role_check.php';

requireRole(['Admin', 'Owner', 'Gudang']);

// ==========================================
// VARIABEL SIDEBAR UNIVERSAL
// ==========================================
$base_path   = '../';
$active_page = 'gudang';
// ==========================================

if (!function_exists('e')) {
    function e($value) { return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8"); }
}

// Helper status stok
if (!function_exists('getStatusStok')) {
    function getStatusStok($stok, $min) {
        if ($stok <= $min * 0.5) return ['Kritis', 'danger'];
        if ($stok <= $min)       return ['Menipis', 'warning'];
        return ['Aman', 'success'];
    }
}

// ==========================================
// PARAMETER FILTER + PAGINATION
// ==========================================
$cari           = trim($_GET["cari"] ?? "");
$filterKategori = trim($_GET["kategori"] ?? "");
$page           = max(1, (int)($_GET["page"] ?? 1));
$perPage        = 10;

// Bangun WHERE dinamis (anti SQL injection)
$where = [];
$params = [];
$types = "";
if ($cari !== "") {
    $keyword = "%" . $cari . "%";
    $where[] = "(kode LIKE ? OR nama LIKE ?)";
    $params = array_merge($params, [$keyword, $keyword]);
    $types .= "ss";
}
if ($filterKategori !== "") {
    $where[] = "kategori = ?";
    $params[] = $filterKategori;
    $types .= "s";
}
$whereSql = count($where) > 0 ? " WHERE " . implode(" AND ", $where) : "";

// 1. Hitung TOTAL sesuai filter (untuk pagination)
$countSql = "SELECT COUNT(*) AS jumlah FROM inventory_items" . $whereSql;
$totalItems = 0;
if ($types !== "") {
    $cstmt = $conn->prepare($countSql);
    $cstmt->bind_param($types, ...$params);
    $cstmt->execute();
    $totalItems = (int)($cstmt->get_result()->fetch_assoc()['jumlah'] ?? 0);
    $cstmt->close();
} else {
    $cres = $conn->query($countSql);
    $totalItems = $cres ? (int)($cres->fetch_assoc()['jumlah'] ?? 0) : 0;
}

$totalPages = max(1, (int)ceil($totalItems / $perPage));
if ($page > $totalPages) $page = $totalPages;
$offset = ($page - 1) * $perPage;

// 2. Ambil data per halaman (LIMIT + OFFSET via prepared statement)
$sql = "SELECT id, kode, nama, kategori, satuan, stok, stok_minimum
        FROM inventory_items" . $whereSql . "
        ORDER BY kode ASC LIMIT ? OFFSET ?";
$allParams = $params;
$allParams[] = $perPage;
$allParams[] = $offset;
$allTypes = $types . "ii";

$stmt = $conn->prepare($sql);
$stmt->bind_param($allTypes, ...$allParams);
$stmt->execute();
$items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Daftar kategori unik untuk dropdown filter
$kategoris = $conn->query("SELECT DISTINCT kategori FROM inventory_items WHERE kategori IS NOT NULL AND kategori <> '' ORDER BY kategori");

// Helper: bangun URL pagination sambil pertahankan filter
function pageUrl($p) {
    $q = [];
    if (trim($_GET["cari"] ?? "") !== "") $q['cari'] = $_GET["cari"];
    if (trim($_GET["kategori"] ?? "") !== "") $q['kategori'] = $_GET["kategori"];
    $q['page'] = $p;
    return 'master-stok.php?' . http_build_query($q);
}

$pesan = $_GET["pesan"] ?? "";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Master Stok - KonveksiKu</title>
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
        .topbar { background: var(--white); padding: 16px 32px; display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid var(--gray-200); position: sticky; top: 0; z-index: 50; flex-wrap: wrap; gap: 12px; }
        .page-heading h1 { font-size: 20px; font-weight: 800; color: var(--gray-900); margin: 0; }
        .breadcrumb { font-size: 12.5px; color: var(--gray-500); margin-top: 2px; }
        .breadcrumb span { color: var(--primary-blue); }
        /* [TAMBAHAN] topbar-actions */
        .topbar-actions { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
        .page-content { padding: 28px 32px; flex: 1; }

        .card { background: var(--white); border-radius: var(--radius); box-shadow: var(--shadow); border: 1px solid var(--gray-200); overflow: hidden; margin-bottom: 22px; }
        .card-header { padding: 18px 22px; border-bottom: 1px solid var(--gray-200); font-size: 15px; font-weight: 700; color: var(--gray-900); display: flex; justify-content: space-between; align-items: center; }
        .card-body { padding: 0; }
        .table-responsive { overflow-x: auto; }
        .custom-table { width: 100%; border-collapse: collapse; text-align: left; }
        .custom-table th { padding: 14px 22px; font-size: 12px; font-weight: 600; color: var(--gray-500); text-transform: uppercase; letter-spacing: 0.5px; background: var(--gray-50); border-bottom: 1px solid var(--gray-200); }
        .custom-table td { padding: 16px 22px; font-size: 13.5px; color: var(--gray-700); border-bottom: 1px solid var(--gray-100); }
        .custom-table tr:last-child td { border-bottom: none; }
        .custom-table tr:hover { background: var(--gray-50); }

        .badge { padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 600; display: inline-block; }
        .badge-danger { background: #fee2e2; color: var(--danger); }
        .badge-warning { background: #fef3c7; color: var(--warning); }
        .badge-success { background: #d1fae5; color: var(--success); }

        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 8px 14px; border-radius: var(--radius-sm); font-size: 12.5px; font-weight: 600; border: none; cursor: pointer; transition: all .2s; text-decoration: none; }
        .btn-primary { background: var(--primary-blue); color: white; }
        .btn-primary:hover { background: #1d4ed8; }
        .btn-success { background: var(--success); color: white; }
        .btn-success:hover { background: #059669; }
        .btn-warning { background: var(--warning); color: white; }
        .btn-warning:hover { background: #d97706; }
        .btn-danger { background: var(--danger); color: white; }
        .btn-danger:hover { background: #dc2626; }
        .btn-outline { background: var(--white); color: var(--gray-700); border: 1px solid var(--gray-300); }
        .btn-outline:hover { background: var(--gray-50); }
        .btn-sm { padding: 5px 10px; font-size: 11.5px; }

        .alert { padding: 12px 18px; border-radius: var(--radius-sm); margin-bottom: 20px; font-size: 13.5px; font-weight: 500; display: flex; align-items: center; gap: 10px; }
        .alert-success { background: #d1fae5; color: #065f46; border: 1px solid #a7f3d0; }
        .alert-error { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }

        .filter-bar { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; margin-bottom: 22px; }
        .filter-input, .filter-select { padding: 9px 14px; border: 1px solid var(--gray-300); border-radius: var(--radius-sm); font-size: 13.5px; font-family: inherit; transition: all .2s; background: #fff; }
        .filter-input { min-width: 220px; }
        .filter-input:focus, .filter-select:focus { outline: none; border-color: var(--primary-blue); box-shadow: 0 0 0 3px rgba(37,99,235,.15); }
        .action-cell { display: flex; gap: 6px; justify-content: center; align-items: center; }

        /* [TAMBAHAN] pagination */
        .pagination { display: flex; gap: 6px; justify-content: center; align-items: center; padding: 18px 22px; flex-wrap: wrap; border-top: 1px solid var(--gray-200); }
        .pagination a, .pagination span { padding: 8px 14px; border-radius: var(--radius-sm); font-size: 13px; font-weight: 600; border: 1px solid var(--gray-300); color: var(--gray-700); }
        .pagination a:hover { background: var(--gray-50); }
        .pagination .active { background: var(--primary-blue); color: #fff; border-color: var(--primary-blue); }
        .pagination .disabled { opacity: .45; pointer-events: none; }
        .pagination .info { border: none; color: var(--gray-500); font-weight: 500; }

        @media (max-width: 650px) {
            .app { flex-direction: column; }
            .sidebar { width: 100%; min-width: 0; }
            .topbar { flex-direction: column; align-items: flex-start; }
            .page-content { padding: 20px 16px; }
        }
    </style>
</head>
<body>
<div class="app">
    <?php include '../includes/sidebar.php'; ?>

    <main class="main">
        <header class="topbar">
            <div class="page-heading">
                <h1>Master Stok</h1>
                <div class="breadcrumb">Beranda / Gudang & Stok / <span>Master Bahan & Barang Jadi</span></div>
            </div>
            <!-- [TAMBAHAN] Quick Action Buttons -->
            <div class="topbar-actions">
                <a href="barang-masuk.php" class="btn btn-success"><i class="fas fa-arrow-down"></i> Barang Masuk</a>
                <a href="barang-keluar.php" class="btn btn-danger"><i class="fas fa-arrow-up"></i> Barang Keluar</a>
                <a href="opname.php" class="btn btn-outline"><i class="fas fa-clipboard-check"></i> Opname</a>
                <a href="riwayat.php" class="btn btn-outline"><i class="fas fa-history"></i> Riwayat</a>
                <a href="tambah-barang.php" class="btn btn-primary"><i class="fas fa-plus"></i> Tambah Barang</a>
            </div>
        </header>

        <section class="page-content">
            <?php if ($pesan === "berhasil_tambah"): ?>
                <div class="alert alert-success"><i class="fas fa-check-circle"></i> Barang berhasil ditambahkan.</div>
            <?php elseif ($pesan === "berhasil_edit"): ?>
                <div class="alert alert-success"><i class="fas fa-check-circle"></i> Data barang berhasil diperbarui.</div>
            <?php elseif ($pesan === "berhasil_hapus"): ?>
                <div class="alert alert-success"><i class="fas fa-check-circle"></i> Barang berhasil dihapus.</div>
            <?php elseif ($pesan === "gagal_hapus_referensi"): ?>
                <div class="alert alert-error"><i class="fas fa-exclamation-triangle"></i> Barang tidak dapat dihapus karena memiliki riwayat transaksi.</div>
            <?php elseif ($pesan === "gagal_hapus"): ?>
                <div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> Barang gagal dihapus.</div>
            <?php elseif ($pesan === "data_tidak_ditemukan"): ?>
                <div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> Data barang tidak ditemukan.</div>
            <?php elseif ($pesan === "id_tidak_valid"): ?>
                <div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> ID barang tidak valid.</div>
            <?php endif; ?>

            <!-- FILTER -->
            <form method="GET" class="filter-bar">
                <input class="filter-input" type="search" name="cari" placeholder="Cari kode atau nama barang..." value="<?= e($cari) ?>">
                <select class="filter-select" name="kategori">
                    <option value="">Semua Kategori</option>
                    <?php if ($kategoris && $kategoris->num_rows > 0): ?>
                        <?php while ($kat = $kategoris->fetch_assoc()): ?>
                            <option value="<?= e($kat["kategori"]) ?>" <?= $filterKategori === $kat["kategori"] ? "selected" : "" ?>>
                                <?= e($kat["kategori"]) ?>
                            </option>
                        <?php endwhile; ?>
                    <?php endif; ?>
                </select>
                <button class="btn btn-outline" type="submit"><i class="fas fa-search"></i> Filter</button>
                <?php if ($cari !== "" || $filterKategori !== ""): ?>
                    <a href="master-stok.php" class="btn btn-outline"><i class="fas fa-undo"></i> Reset</a>
                <?php endif; ?>
            </form>

            <div class="card">
                <div class="card-header">
                    <span><i class="fas fa-boxes" style="color:var(--primary-blue); margin-right:8px;"></i> Daftar Inventaris Gudang</span>
                    <span style="font-size:12px; color:var(--gray-500); font-weight:400;">
                        Menampilkan <?= count($items) ?> dari <?= $totalItems ?> Item
                    </span>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="custom-table">
                            <thead>
                                <tr>
                                    <th>Kode</th>
                                    <th>Nama Barang</th>
                                    <th>Kategori</th>
                                    <th>Satuan</th>
                                    <th style="text-align:center;">Stok</th>
                                    <th style="text-align:center;">Min. Stok</th>
                                    <th>Status</th>
                                    <th style="text-align:center;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($items) > 0): ?>
                                    <?php foreach ($items as $item):
                                        $statusData = getStatusStok($item['stok'], $item['stok_minimum']);
                                        $label = $statusData[0];
                                        $type = $statusData[1];
                                    ?>
                                    <tr>
                                        <td style="font-family:monospace; font-weight:600; color:var(--gray-600);"><?= e($item['kode']) ?></td>
                                        <td style="font-weight:600; color:var(--gray-800);"><?= e($item['nama']) ?></td>
                                        <td><?= e($item['kategori'] ?? '-') ?></td>
                                        <td><?= e($item['satuan'] ?? '-') ?></td>
                                        <td style="text-align:center; font-weight:700; color:var(--gray-900);"><?= number_format((float)$item['stok'], 0, ',', '.') ?></td>
                                        <td style="text-align:center; color:var(--gray-500);"><?= number_format((float)$item['stok_minimum'], 0, ',', '.') ?></td>
                                        <td><span class="badge badge-<?= $type ?>"><?= $label ?></span></td>
                                        <td>
                                            <div class="action-cell">
                                                <a href="edit-barang.php?id=<?= (int)$item['id'] ?>" class="btn btn-warning btn-sm" title="Edit">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <form method="POST" action="proses/hapus_barang.php" style="display:inline" onsubmit="return confirm('Yakin ingin menghapus <?= e($item['nama']) ?>?');">
                                                    <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                                                    <button type="submit" class="btn btn-danger btn-sm" title="Hapus">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="8" style="text-align:center; padding:40px; color:var(--gray-400);">
                                            <i class="fas fa-inbox" style="font-size:24px; margin-bottom:10px; display:block;"></i>
                                            <?= ($cari !== "" || $filterKategori !== "") ? "Tidak ada barang yang cocok dengan filter." : "Belum ada data barang. Silakan tambah barang baru." ?>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- [TAMBAHAN] Pagination -->
                    <?php if ($totalPages > 1): ?>
                    <div class="pagination">
                        <a href="<?= e(pageUrl(max(1, $page - 1))) ?>" class="<?= $page <= 1 ? 'disabled' : '' ?>">
                            <i class="fas fa-chevron-left"></i>
                        </a>
                        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                            <?php if ($p === $page): ?>
                                <span class="active"><?= $p ?></span>
                            <?php else: ?>
                                <a href="<?= e(pageUrl($p)) ?>"><?= $p ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>
                        <a href="<?= e(pageUrl(min($totalPages, $page + 1))) ?>" class="<?= $page >= $totalPages ? 'disabled' : '' ?>">
                            <i class="fas fa-chevron-right"></i>
                        </a>
                        <span class="info">Halaman <?= $page ?> / <?= $totalPages ?></span>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    </main>
</div>
</body>
</html>