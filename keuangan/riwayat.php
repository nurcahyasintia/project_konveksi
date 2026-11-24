<?php
session_start();
require_once "../config/database.php";
require_once "../auth/role_check.php";

// Hanya Keuangan, Admin, atau Owner yang boleh akses
requireRole(['Keuangan', 'Admin', 'Owner']);

// ==========================================
// VARIABEL SIDEBAR UNIVERSAL
// ==========================================
$base_path   = '../';
$active_page = 'keuangan';
$active_sub  = 'riwayat'; // Sesuaikan jika ada sub-menu riwayat di sidebar
// ==========================================

if (!function_exists('e')) {
    function e($v) { return htmlspecialchars((string)($v ?? ""), ENT_QUOTES, "UTF-8"); }
}
function formatRupiah($n) {
    return 'Rp ' . number_format((float)$n, 0, ',', '.');
}
function formatTanggal($d) {
    return $d ? date('d M Y', strtotime($d)) : '-';
}

// ==========================================
// QUERY OPTIMIZED: Gabung Pemasukan & Pengeluaran dengan UNION ALL
// ==========================================
$sql = "
    SELECT tanggal, kategori, sumber AS pihak, nominal, referensi, keterangan, 'Pemasukan' AS jenis, created_at
    FROM income_transactions
    UNION ALL
    SELECT tanggal, kategori, tujuan AS pihak, nominal, referensi, keterangan, 'Pengeluaran' AS jenis, created_at
    FROM expense_transactions
    ORDER BY tanggal DESC, created_at DESC
";

$result = $conn->query($sql);
$transaksi = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Transaksi - KonveksiKu</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* ============================================================
           1. VARIABEL & LAYOUT UNIVERSAL (Standar Tim)
           ============================================================ */
        :root {
            --sidebar-bg: #1E293B; --sidebar-active: #3B82F6;
            --primary-blue: #2563EB; --main-bg: #F8FAFC;
            --text-dark: #1E293B; --text-light: #94A3B8;
            --white: #FFFFFF; --border-color: #E2E8F0;
            --success: #10b981; --danger: #ef4444;
            --gray-50: #f8fafc; --gray-100: #f1f5f9; --gray-200: #e2e8f0;
            --gray-300: #cbd5e1; --gray-400: #94a3b8; --gray-500: #64748b;
            --gray-600: #475569; --gray-700: #334155; --gray-800: #1e293b; --gray-900: #0f172a;
            --radius: 14px; --radius-sm: 10px;
            --shadow: 0 1px 3px rgba(0,0,0,.08), 0 1px 2px rgba(0,0,0,.04);
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', system-ui, sans-serif; background: var(--main-bg); color: var(--gray-800); line-height: 1.6; }
        a { text-decoration: none; color: inherit; }
        .app { display: flex; min-height: 100vh; }
        
        /* Sidebar */
        .sidebar { width: 250px; min-width: 250px; background: var(--sidebar-bg); color: var(--white); display: flex; flex-direction: column; padding: 25px 16px 18px; }
        .logo { display: flex; align-items: center; gap: 10px; padding: 0 12px; margin-bottom: 38px; font-size: 23px; font-weight: 800; color: var(--white); }
        .logo i { color: var(--primary-blue); font-size: 25px; } .logo span { color: #60A5FA; }
        .nav-title { color: var(--text-light); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 1.2px; padding: 0 13px; margin-bottom: 12px; }
        .nav-link { display: flex; align-items: center; gap: 12px; padding: 13px 14px; margin-bottom: 7px; color: #CBD5E1; font-size: 14px; font-weight: 500; border-radius: 9px; transition: .2s; }
        .nav-link i { width: 20px; text-align: center; font-size: 16px; }
        .nav-link:hover { background: #334155; color: var(--white); }
        .nav-link.active { background: var(--sidebar-active); color: var(--white); box-shadow: 0 4px 12px rgba(59,130,246,.2); }
        .sidebar-footer { display: flex; align-items: center; gap: 11px; border-top: 1px solid #334155; padding: 20px 8px 0; margin-top: auto; }
        .avatar { width: 42px; height: 42px; min-width: 42px; border-radius: 50%; background: var(--primary-blue); color: var(--white); display: flex; align-items: center; justify-content: center; font-size: 14px; font-weight: 800; flex-shrink: 0; }
        .user-name { font-size: 12px; font-weight: 700; color: var(--white); } .user-role { font-size: 11px; color: var(--text-light); margin-top: 3px; }

        /* Main */
        .main { flex: 1; min-width: 0; display: flex; flex-direction: column; }
        .topbar { background: #fff; padding: 16px 32px; display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid var(--gray-200); position: sticky; top: 0; z-index: 50; }
        .topbar-left h1 { font-size: 20px; font-weight: 800; color: var(--gray-900); }
        .breadcrumb { font-size: 12.5px; color: var(--gray-500); margin-top: 2px; } .breadcrumb span { color: var(--primary-blue); }
        .content { padding: 28px 32px; flex: 1; }

        /* Tabel Riwayat */
        .card { background: #fff; border-radius: var(--radius); box-shadow: var(--shadow); border: 1px solid var(--gray-200); overflow: hidden; }
        .card-header { padding: 18px 22px; border-bottom: 1px solid var(--gray-200); display: flex; align-items: center; justify-content: space-between; }
        .card-header h3 { font-size: 15px; font-weight: 700; color: var(--gray-900); }
        .table-container { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        thead th { text-align: left; padding: 12px 16px; font-size: 11px; text-transform: uppercase; letter-spacing: .6px; color: var(--gray-500); font-weight: 700; border-bottom: 1px solid var(--gray-200); background: var(--gray-50); white-space: nowrap; }
        tbody td { padding: 14px 16px; font-size: 13.5px; color: var(--gray-700); border-bottom: 1px solid var(--gray-100); white-space: nowrap; }
        tbody tr:hover { background: var(--gray-50); } tbody tr:last-child td { border-bottom: none; }
        
        .badge { display: inline-flex; align-items: center; gap: 4px; padding: 4px 11px; border-radius: 20px; font-size: 11.5px; font-weight: 700; }
        .badge-success { background: #d1fae5; color: #065f46; }
        .badge-danger { background: #fee2e2; color: #991b1b; }
        .empty-state { text-align: center; padding: 40px 20px; color: var(--gray-500); }
        .empty-state i { font-size: 32px; margin-bottom: 12px; display: block; color: var(--gray-300); }

        @media (max-width: 650px) {
            .app { flex-direction: column; } .sidebar { width: 100%; min-width: 0; } .main { margin-left: 0; }
            .content { padding: 20px 16px; } .topbar { padding: 14px 16px; }
        }
    </style>
</head>
<body>
<div class="app">
    <?php include '../includes/sidebar.php'; ?>

    <main class="main">
        <header class="topbar">
            <div class="topbar-left">
                <h1>Riwayat Transaksi</h1>
                <div class="breadcrumb">Beranda / Keuangan / <span>Riwayat</span></div>
            </div>
        </header>

        <div class="content">
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-history" style="color:var(--primary-blue); margin-right:8px;"></i> Daftar Seluruh Transaksi</h3>
                    <a href="keuangan.php" class="btn btn-outline btn-sm" style="padding:6px 12px; font-size:12.5px; border:1px solid var(--gray-300); border-radius:var(--radius-sm); text-decoration:none; color:var(--gray-700);">
                        <i class="fas fa-arrow-left"></i> Kembali
                    </a>
                </div>

                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Jenis</th>
                                <th>Kategori</th>
                                <th>Sumber / Tujuan</th>
                                <th style="text-align:right">Nominal</th>
                                <th>Referensi</th>
                                <th>Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($transaksi)): ?>
                                <tr>
                                    <td colspan="7" class="empty-state">
                                        <i class="fas fa-inbox"></i>
                                        Belum ada riwayat transaksi yang tercatat.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($transaksi as $row): 
                                    $isMasuk = ($row['jenis'] === 'Pemasukan');
                                ?>
                                <tr>
                                    <td><?= e(formatTanggal($row['tanggal'])) ?></td>
                                    <td>
                                        <span class="badge <?= $isMasuk ? 'badge-success' : 'badge-danger' ?>">
                                            <i class="fas fa-<?= $isMasuk ? 'arrow-down' : 'arrow-up' ?>"></i>
                                            <?= e($row['jenis']) ?>
                                        </span>
                                    </td>
                                    <td><?= e($row['kategori']) ?></td>
                                    <td><?= e($row['pihak'] ?? '-') ?></td>
                                    <td style="text-align:right; font-weight:600; color:<?= $isMasuk ? 'var(--success)' : 'var(--danger)' ?>">
                                        <?= $isMasuk ? '+' : '-' ?> <?= formatRupiah($row['nominal']) ?>
                                    </td>
                                    <td><?= e($row['referensi'] ?? '-') ?></td>
                                    <td><?= e($row['keterangan'] ?? '-') ?></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
</div>
</body>
</html>