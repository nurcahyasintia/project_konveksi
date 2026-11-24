<?php
session_start();
require_once "../config/database.php";
require_once "../auth/role_check.php";
requireRole(['Keuangan', 'Admin', 'Owner']);

// ==========================================
// VARIABEL SIDEBAR UNIVERSAL
// ==========================================
$base_path   = '../';
$active_page = 'keuangan';
$active_sub  = 'keuangan';
// ==========================================

if (!function_exists('e')) {
    function e($v) { return htmlspecialchars((string)($v ?? ""), ENT_QUOTES, "UTF-8"); }
}
function formatRupiah($angka) {
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}
function formatTanggal($d) {
    return $d ? date('d M Y', strtotime($d)) : '-';
}

// Helper: ambil 1 nilai agregat dengan aman (anti fatal / exception mode)
function aggSatu($conn, $sql, $default = 0) {
    try {
        $res = $conn->query($sql);
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            $val = array_values($row)[0] ?? null;
            return $val !== null ? $val : $default;
        }
    } catch (Throwable $ex) {
        error_log("[Keuangan] " . $ex->getMessage());
    }
    return $default;
}

// Helper: ambil banyak baris dengan aman (kembalikan array kosong jika gagal)
function ambilList($conn, $sql) {
    try {
        $res = $conn->query($sql);
        if ($res && $res->num_rows > 0) return $res->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable $ex) {
        error_log("[Keuangan] " . $ex->getMessage());
    }
    return [];
}

// ==========================================
// QUERY DATA NYATA DARI DATABASE
// ==========================================
$totalPemasukan   = (float)aggSatu($conn, "SELECT COALESCE(SUM(nominal),0) FROM income_transactions");
$totalPengeluaran = (float)aggSatu($conn, "SELECT COALESCE(SUM(nominal),0) FROM expense_transactions");
$saldo            = $totalPemasukan - $totalPengeluaran;

// Jumlah transaksi (menggantikan badge persentase bohong)
$jumlahPemasukan   = (int)aggSatu($conn, "SELECT COUNT(*) FROM income_transactions");
$jumlahPengeluaran = (int)aggSatu($conn, "SELECT COUNT(*) FROM expense_transactions");

// 5 transaksi terbaru (menggantikan array dummy)
$pemasukan = ambilList($conn,
    "SELECT tanggal, kategori, sumber, nominal FROM income_transactions ORDER BY tanggal DESC, id DESC LIMIT 5");
$pengeluaran = ambilList($conn,
    "SELECT tanggal, kategori, tujuan, nominal FROM expense_transactions ORDER BY tanggal DESC, id DESC LIMIT 5");
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Keuangan - KonveksiKu</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
:root {
  --sidebar-bg: #1E293B; --sidebar-active: #3B82F6;
  --primary-blue: #2563EB; --primary-light: #DBEAFE; --main-bg: #F8FAFC;
  --text-dark: #1E293B; --text-light: #94A3B8;
  --white: #FFFFFF; --border-color: #E2E8F0;
  --success: #10b981; --danger: #ef4444; --purple: #8b5cf6;
  --gray-50: #f8fafc; --gray-100: #f1f5f9; --gray-200: #e2e8f0;
  --gray-300: #cbd5e1; --gray-400: #94a3b8; --gray-500: #64748b;
  --gray-600: #475569; --gray-700: #334155; --gray-800: #1e293b; --gray-900: #0f172a;
  --radius: 14px; --radius-sm: 10px; --shadow: 0 1px 3px rgba(0,0,0,.08), 0 1px 2px rgba(0,0,0,.04);
}
* { margin: 0; padding: 0; box-sizing: border-box; }
body { font-family: 'Inter', system-ui, sans-serif; background: var(--main-bg); color: var(--gray-800); line-height: 1.6; }
a { text-decoration: none; color: inherit; }
.app { display: flex; min-height: 100vh; }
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
.user-info { min-width: 0; } .user-name { font-size: 12px; font-weight: 700; color: var(--white); line-height: 1.5; overflow-wrap: anywhere; }
.user-role { font-size: 11px; color: var(--text-light); margin-top: 3px; }
.main { flex: 1; min-width: 0; display: flex; flex-direction: column; }
.topbar { background: white; padding: 16px 32px; display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid var(--gray-200); position: sticky; top: 0; z-index: 50; }
.topbar-left h1 { font-size: 20px; font-weight: 800; color: var(--gray-900); }
.breadcrumb { font-size: 12.5px; color: var(--gray-500); margin-top: 2px; } .breadcrumb span { color: var(--primary-blue); }
.topbar-right { display: flex; align-items: center; gap: 14px; }
.topbar-icon { width: 40px; height: 40px; border-radius: var(--radius-sm); background: var(--gray-100); display: flex; align-items: center; justify-content: center; color: var(--gray-600); }
.topbar-icon:hover { background: var(--gray-200); }
.content { padding: 28px 32px; flex: 1; }
.stats-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 18px; margin-bottom: 26px; }
.stat-card { background: white; border-radius: var(--radius); padding: 22px; box-shadow: var(--shadow); border: 1px solid var(--gray-200); transition: .25s; }
.stat-card:hover { box-shadow: 0 4px 12px rgba(0,0,0,.08); transform: translateY(-3px); }
.stat-header { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 14px; }
.stat-icon { width: 46px; height: 46px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 19px; }
.stat-icon.green { background: #d1fae5; color: var(--success); }
.stat-icon.red { background: #fee2e2; color: var(--danger); }
.stat-icon.blue { background: var(--primary-light); color: var(--primary-blue); }
.stat-icon.purple { background: #ede9fe; color: var(--purple); }
.stat-label { font-size: 12.5px; color: var(--gray-500); font-weight: 500; margin-bottom: 4px; }
.stat-value { font-size: clamp(18px, 1.8vw, 26px); font-weight: 800; color: var(--gray-900); letter-spacing: -.5px; overflow-wrap: anywhere; }
.badge { display: inline-flex; align-items: center; gap: 4px; padding: 4px 11px; border-radius: 20px; font-size: 11.5px; font-weight: 700; white-space: nowrap; }
.badge-success { background: #d1fae5; color: #065f46; }
.badge-danger { background: #fee2e2; color: #991b1b; }
.badge-neutral { background: var(--gray-100); color: var(--gray-600); }
.card { background: white; border-radius: var(--radius); box-shadow: var(--shadow); border: 1px solid var(--gray-200); overflow: hidden; }
.card-header { padding: 18px 22px; border-bottom: 1px solid var(--gray-200); display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; }
.card-header h3 { font-size: 15px; font-weight: 700; color: var(--gray-900); }
.card-body { padding: 22px; }
.grid-2-equal { display: grid; grid-template-columns: 1fr 1fr; gap: 22px; margin-bottom: 26px; }
.table-container { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; }
thead th { text-align: left; padding: 12px 16px; font-size: 11px; text-transform: uppercase; letter-spacing: .6px; color: var(--gray-500); font-weight: 700; border-bottom: 1px solid var(--gray-200); background: var(--gray-50); white-space: nowrap; }
tbody td { padding: 14px 16px; font-size: 13px; color: var(--gray-700); border-bottom: 1px solid var(--gray-100); white-space: nowrap; }
tbody tr:hover { background: var(--gray-50); } tbody tr:last-child td { border-bottom: none; }
.text-green { color: var(--success) !important; } .text-red { color: var(--danger) !important; }
.empty-row td { text-align: center; color: var(--gray-400); font-style: italic; padding: 24px 16px; }
.btn { display: inline-flex; align-items: center; gap: 8px; padding: 10px 18px; border-radius: var(--radius-sm); font-size: 13px; font-weight: 600; border: none; cursor: pointer; font-family: inherit; text-decoration: none; }
.btn-success { background: var(--success); color: white; } .btn-success:hover { opacity: 0.9; }
.btn-outline { background: white; color: var(--gray-700); border: 1px solid var(--gray-300); } .btn-outline:hover { background: var(--gray-50); }
.btn-sm { padding: 6px 12px; font-size: 12px; }
.category-list { display: flex; gap: 8px; flex-wrap: wrap; }
@media (max-width: 1200px) { .stats-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } .grid-2-equal { grid-template-columns: 1fr; } }
@media (max-width: 650px) { .app { flex-direction: column; } .sidebar { width: 100%; min-width: 0; } .main { margin-left: 0; } .stats-grid { grid-template-columns: 1fr; } .content { padding: 20px 16px; } .topbar { padding: 14px 16px; } }
</style>
</head>
<body>
<div class="app">
    <?php include '../includes/sidebar.php'; ?>
    <main class="main">
        <header class="topbar">
            <div class="topbar-left">
                <h1>Keuangan</h1>
                <div class="breadcrumb">Beranda / Keuangan / <span>Keuangan</span></div>
            </div>
            <div class="topbar-right">
                <a href="<?= $base_path ?>keuangan/notifikasi.php" class="topbar-icon" title="Notifikasi"><i class="fas fa-bell"></i></a>
            </div>
        </header>

        <div class="content">
            <!-- KARTU STATISTIK (DATA NYATA) -->
            <section class="stats-grid">
                <div class="stat-card">
                    <div class="stat-header">
                        <div class="stat-icon green"><i class="fas fa-arrow-down"></i></div>
                        <span class="badge badge-success"><?= $jumlahPemasukan ?> transaksi</span>
                    </div>
                    <div class="stat-label">Total Pemasukan</div>
                    <div class="stat-value"><?= formatRupiah($totalPemasukan) ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-header">
                        <div class="stat-icon red"><i class="fas fa-arrow-up"></i></div>
                        <span class="badge badge-danger"><?= $jumlahPengeluaran ?> transaksi</span>
                    </div>
                    <div class="stat-label">Total Pengeluaran</div>
                    <div class="stat-value"><?= formatRupiah($totalPengeluaran) ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-header">
                        <div class="stat-icon blue"><i class="fas fa-wallet"></i></div>
                    </div>
                    <div class="stat-label">Saldo / Arus Kas</div>
                    <div class="stat-value"><?= formatRupiah($saldo) ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-header">
                        <div class="stat-icon purple"><i class="fas fa-chart-line"></i></div>
                    </div>
                    <div class="stat-label">Laba Bersih</div>
                    <div class="stat-value"><?= formatRupiah($saldo) ?></div>
                </div>
            </section>

            <!-- KATEGORI (Dinamis dari DB, fallback statis jika kosong) -->
            <section class="card" style="margin-bottom:22px">
                <div class="card-header"><h3>Kategori Transaksi</h3></div>
                <div class="card-body">
                    <div class="category-list">
                        <?php
                        $katIn = ambilList($conn, "SELECT DISTINCT kategori FROM income_transactions WHERE kategori IS NOT NULL AND kategori != ''");
                        $katOut = ambilList($conn, "SELECT DISTINCT kategori FROM expense_transactions WHERE kategori IS NOT NULL AND kategori != ''");
                        if (empty($katIn) && empty($katOut)):
                            // fallback saat DB masih kosong
                        ?>
                            <span class="badge badge-success">Pemasukan: Pembayaran Pelanggan</span>
                            <span class="badge badge-success">Pemasukan: Lain-lain</span>
                            <span class="badge badge-danger">Pengeluaran: Pembelian Bahan</span>
                            <span class="badge badge-danger">Pengeluaran: Biaya Operasional</span>
                            <span class="badge badge-danger">Pengeluaran: Pembayaran Gaji</span>
                        <?php else: ?>
                            <?php foreach ($katIn as $k): ?>
                                <span class="badge badge-success">Pemasukan: <?= e($k['kategori']) ?></span>
                            <?php endforeach; ?>
                            <?php foreach ($katOut as $k): ?>
                                <span class="badge badge-danger">Pengeluaran: <?= e($k['kategori']) ?></span>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <!-- TABEL PEMASUKAN & PENGELUARAN (DATA NYATA + TOMBOL NYATA) -->
            <section class="grid-2-equal">
                <div class="card">
                    <div class="card-header">
                        <h3>💚 Pemasukan</h3>
                        <a href="tambah_transaksi.php?jenis=pemasukan" class="btn btn-success btn-sm"><i class="fas fa-plus"></i> Catat</a>
                    </div>
                    <div class="table-container">
                        <table>
                            <thead><tr><th>Tanggal</th><th>Kategori</th><th>Sumber</th><th>Nominal</th></tr></thead>
                            <tbody>
                                <?php if (empty($pemasukan)): ?>
                                    <tr class="empty-row"><td colspan="4">Belum ada data pemasukan.</td></tr>
                                <?php else: foreach ($pemasukan as $item): ?>
                                <tr>
                                    <td><?= e(formatTanggal($item['tanggal'])) ?></td>
                                    <td><?= e($item['kategori']) ?></td>
                                    <td><?= e($item['sumber'] ?? '-') ?></td>
                                    <td><strong class="text-green"><?= formatRupiah($item['nominal']) ?></strong></td>
                                </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h3>❤️ Pengeluaran</h3>
                        <a href="tambah_transaksi.php?jenis=pengeluaran" class="btn btn-outline btn-sm"><i class="fas fa-plus"></i> Catat</a>
                    </div>
                    <div class="table-container">
                        <table>
                            <thead><tr><th>Tanggal</th><th>Kategori</th><th>Tujuan</th><th>Nominal</th></tr></thead>
                            <tbody>
                                <?php if (empty($pengeluaran)): ?>
                                    <tr class="empty-row"><td colspan="4">Belum ada data pengeluaran.</td></tr>
                                <?php else: foreach ($pengeluaran as $item): ?>
                                <tr>
                                    <td><?= e(formatTanggal($item['tanggal'])) ?></td>
                                    <td><?= e($item['kategori']) ?></td>
                                    <td><?= e($item['tujuan'] ?? '-') ?></td>
                                    <td><strong class="text-red">- <?= formatRupiah($item['nominal']) ?></strong></td>
                                </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        </div>
    </main>
</div>
</body>
</html>