<?php
error_reporting(E_ALL);
ini_set('display_errors', 1); // MATIKAN 2 baris ini setelah halaman normal

session_start();
require_once "../config/database.php";
require_once "../auth/role_check.php";

// Sesuai PDF Bab 4 & UC-05: hanya Admin, Owner, dan Keuangan yang boleh akses
requireRole(['Keuangan', 'Admin', 'Owner']);

// ==========================================
// VARIABEL SIDEBAR UNIVERSAL
// ==========================================
$base_path   = '../';
$active_page = 'keuangan';
// ==========================================

// ==========================================
// HELPER (semua pakai guard anti-redeclare)
// ==========================================
if (!function_exists('e')) {
    function e($v) { return htmlspecialchars((string)($v ?? ""), ENT_QUOTES, "UTF-8"); }
}
if (!function_exists('rupiah')) {
    function rupiah($a) { return 'Rp ' . number_format((float)$a, 0, ',', '.'); }
}
if (!function_exists('rupiahSingkat')) {
    function rupiahSingkat($a) {
        $a = (float)$a;
        if ($a >= 1000000000) return 'Rp ' . number_format($a/1000000000, 1, ',', '.') . 'M';
        if ($a >= 1000000)    return 'Rp ' . number_format($a/1000000, 1, ',', '.') . 'jt';
        if ($a >= 1000)       return 'Rp ' . number_format($a/1000, 0, ',', '.') . 'rb';
        return 'Rp ' . number_format($a, 0, ',', '.');
    }
}
if (!function_exists('formatTanggal')) {
    function formatTanggal($t) {
        if (empty($t)) return '-';
        $b = [1=>'Jan',2=>'Feb',3=>'Mar',4=>'Apr',5=>'Mei',6=>'Jun',
             7=>'Jul',8=>'Agu',9=>'Sep',10=>'Okt',11=>'Nov',12=>'Des'];
        $ts = strtotime($t);
        return $ts ? ((int)date('d',$ts).' '.$b[(int)date('n',$ts)].' '.date('Y',$ts)) : e($t);
    }
}
// Helper query anti-crash (PHP 8.1 mysqli exception)
if (!function_exists('qVal')) {
    function qVal($conn,$sql,$def=0){ try{ $r=$conn->query($sql); if(!$r)return $def; $row=$r->fetch_assoc(); $r->free(); return $row?reset($row):$def; }catch(Throwable $e){ error_log("[Keu] ".$e->getMessage()); return $def; } }
}
if (!function_exists('qRows')) {
    function qRows($conn,$sql){ try{ $r=$conn->query($sql); if(!$r)return []; $d=$r->fetch_all(MYSQLI_ASSOC); $r->free(); return $d; }catch(Throwable $e){ error_log("[Keu] ".$e->getMessage()); return []; } }
}

// ==========================================
// QUERY DATA REAL (sesuai konveksi_db.sql)
// ==========================================
$totalPemasukan   = (float) qVal($conn, "SELECT COALESCE(SUM(nominal),0) FROM income_transactions");
$totalPengeluaran = (float) qVal($conn, "SELECT COALESCE(SUM(nominal),0) FROM expense_transactions");
$saldo            = $totalPemasukan - $totalPengeluaran;

// Order aktif (enum DB: menunggu,proses,selesai,dikirim)
$orderAktif    = (int) qVal($conn, "SELECT COUNT(*) FROM orders WHERE status_produksi NOT IN ('selesai','dikirim')");
$orderDeadline = (int) qVal($conn, "SELECT COUNT(*) FROM orders WHERE deadline BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY) AND status_produksi NOT IN ('selesai','dikirim')");

$stokKritis    = (int) qVal($conn, "SELECT COUNT(*) FROM inventory_items WHERE stok <= (stok_minimum * 0.5)");
$totalKaryawan = (int) qVal($conn, "SELECT COUNT(*) FROM employees WHERE status = 'aktif'");

// Gaji bulan ini (payroll JOIN payroll_periods, periode format 'YYYY-MM')
$bulanIni = date('Y-m');
$totalGajiBulanIni = (float) qVal($conn, "
    SELECT COALESCE(SUM(p.gaji_bersih),0)
    FROM payroll p
    INNER JOIN payroll_periods pp ON p.period_id = pp.id
    WHERE pp.periode = '$bulanIni'
");

// Transaksi terbaru (5 pemasukan + 5 pengeluaran)
$pemasukanBaru   = qRows($conn, "SELECT tanggal, kategori, sumber, nominal FROM income_transactions ORDER BY tanggal DESC, id DESC LIMIT 5");
$pengeluaranBaru = qRows($conn, "SELECT tanggal, kategori, tujuan, nominal FROM expense_transactions ORDER BY tanggal DESC, id DESC LIMIT 5");

// Chart 6 bulan terakhir
$chartData = [];
for ($i = 5; $i >= 0; $i--) {
    $bulan = date('Y-m', strtotime("-$i months"));
    $chartData[] = [
        'label' => date('M', strtotime($bulan . '-01')),
        'pemasukan'   => (float) qVal($conn, "SELECT COALESCE(SUM(nominal),0) FROM income_transactions WHERE DATE_FORMAT(tanggal,'%Y-%m')='$bulan'"),
        'pengeluaran' => (float) qVal($conn, "SELECT COALESCE(SUM(nominal),0) FROM expense_transactions WHERE DATE_FORMAT(tanggal,'%Y-%m')='$bulan'"),
    ];
}
$maxChart = 1;
foreach ($chartData as $d) { $maxChart = max($maxChart, $d['pemasukan'], $d['pengeluaran']); }

// Notifikasi real
$notifStok     = qRows($conn, "SELECT nama, stok, stok_minimum, satuan FROM inventory_items WHERE stok <= (stok_minimum * 0.5) ORDER BY stok ASC LIMIT 3");
$notifDeadline = qRows($conn, "SELECT o.nomor_order, c.nama, DATEDIFF(o.deadline, CURDATE()) AS sisa_hari FROM orders o LEFT JOIN customers c ON o.customer_id = c.id WHERE o.deadline BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY) AND o.status_produksi NOT IN ('selesai','dikirim') ORDER BY o.deadline ASC LIMIT 3");

$pesan = $_GET["pesan"] ?? "";
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard Keuangan - KonveksiKu</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
:root{--sidebar-bg:#1E293B;--sidebar-active:#3B82F6;--primary-blue:#2563EB;--primary-light:#DBEAFE;--main-bg:#F8FAFC;--text-light:#94A3B8;--white:#fff;--border-color:#E2E8F0;--success:#10b981;--warning:#f59e0b;--danger:#ef4444;--info:#06b6d4;--purple:#8b5cf6;--gray-50:#f8fafc;--gray-100:#f1f5f9;--gray-200:#e2e8f0;--gray-300:#cbd5e1;--gray-500:#64748b;--gray-700:#334155;--gray-800:#1e293b;--gray-900:#0f172a;--radius:14px;--radius-sm:10px;--shadow:0 1px 3px rgba(0,0,0,.08);--shadow-md:0 4px 12px rgba(0,0,0,.08)}
*{margin:0;padding:0;box-sizing:border-box}body{font-family:'Inter',system-ui,sans-serif;background:var(--main-bg);color:var(--gray-800);line-height:1.6}a{text-decoration:none;color:inherit}.app{display:flex;min-height:100vh}
.sidebar{width:250px;min-width:250px;background:var(--sidebar-bg);color:var(--white);display:flex;flex-direction:column;padding:25px 16px 18px}.logo{display:flex;align-items:center;gap:10px;padding:0 12px;margin-bottom:38px;font-size:23px;font-weight:800}.logo i{color:var(--primary-blue);font-size:25px}.logo span{color:#60A5FA}.nav-title{color:var(--text-light);font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1.2px;padding:0 13px;margin-bottom:12px}.nav-link{display:flex;align-items:center;gap:12px;padding:13px 14px;margin-bottom:7px;color:#CBD5E1;font-size:14px;font-weight:500;border-radius:9px;transition:.2s}.nav-link i{width:20px;text-align:center;font-size:16px}.nav-link:hover{background:#334155;color:#fff}.nav-link.active{background:var(--sidebar-active);color:#fff;box-shadow:0 4px 12px rgba(59,130,246,.2)}.sidebar-footer{display:flex;align-items:center;gap:11px;border-top:1px solid #334155;padding:20px 8px 0;margin-top:auto}.avatar{width:42px;height:42px;min-width:42px;border-radius:50%;background:var(--primary-blue);color:#fff;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:800}.user-name{font-size:12px;font-weight:700;color:#fff}.user-role{font-size:11px;color:var(--text-light);margin-top:3px}
.main{flex:1;min-width:0;display:flex;flex-direction:column}.topbar{background:#fff;padding:16px 32px;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid var(--gray-200);flex-wrap:wrap;gap:12px}.topbar h1{font-size:20px;font-weight:800;color:var(--gray-900)}.breadcrumb{font-size:12.5px;color:var(--gray-500);margin-top:2px}.breadcrumb span{color:var(--primary-blue)}.topbar-actions{display:flex;gap:10px;flex-wrap:wrap}.content{padding:28px 32px;flex:1}
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:18px;margin-bottom:26px}.stat-card{background:#fff;border-radius:var(--radius);padding:22px;box-shadow:var(--shadow);border:1px solid var(--gray-200);transition:.25s}.stat-card:hover{box-shadow:var(--shadow-md);transform:translateY(-3px)}.stat-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:14px}.stat-icon{width:46px;height:46px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:19px}.stat-icon.blue{background:var(--primary-light);color:var(--primary-blue)}.stat-icon.green{background:#d1fae5;color:var(--success)}.stat-icon.orange{background:#fef3c7;color:var(--warning)}.stat-icon.red{background:#fee2e2;color:var(--danger)}.stat-icon.purple{background:#ede9fe;color:var(--purple)}.stat-label{font-size:12.5px;color:var(--gray-500);font-weight:500;margin-bottom:4px}.stat-value{font-size:24px;font-weight:800;color:var(--gray-900)}.stat-change{font-size:11.5px;font-weight:600;margin-top:8px;display:flex;align-items:center;gap:4px}.stat-change.up{color:var(--success)}.stat-change.down{color:var(--danger)}
.grid-2{display:grid;grid-template-columns:2fr 1fr;gap:22px;margin-bottom:26px}.grid-2-equal{display:grid;grid-template-columns:1fr 1fr;gap:22px;margin-bottom:26px}
.card{background:#fff;border-radius:var(--radius);box-shadow:var(--shadow);border:1px solid var(--gray-200);overflow:hidden;margin-bottom:22px}.card-header{padding:18px 22px;border-bottom:1px solid var(--gray-200);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px}.card-header h3{font-size:15px;font-weight:700;color:var(--gray-900)}.card-action{font-size:12.5px;color:var(--primary-blue);font-weight:600;display:inline-flex;align-items:center;gap:4px}.card-action:hover{text-decoration:underline}.card-body{padding:22px}.card-body.p0{padding:0}
.table-container{overflow-x:auto}table{width:100%;border-collapse:collapse}thead th{text-align:left;padding:12px 16px;font-size:11px;text-transform:uppercase;letter-spacing:.6px;color:var(--gray-500);font-weight:700;border-bottom:1px solid var(--gray-200);background:var(--gray-50);white-space:nowrap}tbody td{padding:14px 16px;font-size:13.5px;color:var(--gray-700);border-bottom:1px solid var(--gray-100)}tbody tr:hover{background:var(--gray-50)}
.badge{display:inline-flex;align-items:center;gap:4px;padding:4px 11px;border-radius:20px;font-size:11.5px;font-weight:700;white-space:nowrap}.badge-success{background:#d1fae5;color:#065f46}.badge-warning{background:#fef3c7;color:#92400e}.badge-danger{background:#fee2e2;color:#991b1b}.badge-gray{background:var(--gray-200);color:var(--gray-600)}
.btn{display:inline-flex;align-items:center;gap:8px;padding:10px 18px;border-radius:var(--radius-sm);font-size:13px;font-weight:600;border:none;cursor:pointer;transition:.2s;text-decoration:none;font-family:inherit}.btn-primary{background:var(--primary-blue);color:#fff}.btn-primary:hover{background:#1d4ed8}.btn-success{background:var(--success);color:#fff}.btn-success:hover{background:#059669}.btn-outline{background:#fff;color:var(--gray-700);border:1px solid var(--gray-300)}.btn-outline:hover{background:var(--gray-50)}.btn-sm{padding:6px 12px;font-size:12px}
.chart-container{display:flex;align-items:flex-end;gap:14px;height:200px;padding:20px 0 0}.chart-bar{flex:1;display:flex;flex-direction:column;align-items:center;gap:4px;height:100%;justify-content:flex-end}.chart-bar .bars{display:flex;gap:4px;align-items:flex-end;height:100%;width:100%;justify-content:center}.chart-bar .bar{width:45%;border-radius:6px 6px 0 0;min-height:4px}.chart-bar .bar.income{background:linear-gradient(180deg,var(--success),#34d399)}.chart-bar .bar.expense{background:linear-gradient(180deg,var(--danger),#f87171)}.chart-bar .label{font-size:11px;color:var(--gray-500);font-weight:600}.chart-legend{display:flex;gap:20px;margin-top:16px}.legend-item{display:flex;align-items:center;gap:8px;font-size:12.5px;color:var(--gray-600)}.legend-dot{width:12px;height:12px;border-radius:3px}.legend-dot.green{background:var(--success)}.legend-dot.red{background:var(--danger)}
.notification-list{display:flex;flex-direction:column;gap:10px}.notification-item{display:flex;gap:12px;padding:12px;border-radius:var(--radius-sm);background:var(--gray-50);border-left:3px solid var(--primary-blue)}.notification-item.warning{border-left-color:var(--warning)}.notification-item.danger{border-left-color:var(--danger)}.notification-item.success{border-left-color:var(--success)}.notification-icon{width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:13px;flex-shrink:0}.notification-icon.orange{background:#fef3c7;color:var(--warning)}.notification-icon.red{background:#fee2e2;color:var(--danger)}.notification-icon.green{background:#d1fae5;color:var(--success)}.notification-content .title{font-size:13px;font-weight:700;color:var(--gray-800)}.notification-content .desc{font-size:11.5px;color:var(--gray-500)}
.alert{padding:14px 18px;border-radius:var(--radius-sm);margin-bottom:20px;font-size:13.5px;font-weight:500;display:flex;align-items:center;gap:10px}.alert-success{background:#d1fae5;color:#065f46;border:1px solid #a7f3d0}.alert-error{background:#fee2e2;color:#991b1b;border:1px solid #fecaca}
.quick-actions{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:26px}.quick-action-card{flex:1;min-width:200px;background:#fff;border-radius:var(--radius);padding:20px;box-shadow:var(--shadow);border:1px solid var(--gray-200);transition:.2s;display:flex;align-items:center;gap:14px}.quick-action-card:hover{transform:translateY(-3px);box-shadow:var(--shadow-md)}.quick-action-card .icon{width:48px;height:48px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:20px;flex-shrink:0}.quick-action-card .title{font-size:14px;font-weight:700;color:var(--gray-900)}.quick-action-card .desc{font-size:12px;color:var(--gray-500)}
.empty-state{padding:30px;text-align:center;color:var(--gray-500)}.empty-state i{font-size:32px;color:var(--gray-300);margin-bottom:10px;display:block}
.footer-note{text-align:center;color:var(--gray-500);font-size:11px;padding:24px 10px 5px}
@media(max-width:1200px){.grid-2,.grid-2-equal{grid-template-columns:1fr}}
@media(max-width:768px){.app{flex-direction:column}.sidebar{width:100%;min-width:0}.topbar,.content{padding:16px}.stats-grid{grid-template-columns:1fr}.quick-actions{flex-direction:column}}
</style>
</head>
<body>
<div class="app">
  <?php include '../includes/sidebar.php'; ?>
  <main class="main">
    <header class="topbar">
      <div>
        <h1>Dashboard Keuangan</h1>
        <div class="breadcrumb">Beranda / <span>Keuangan</span></div>
      </div>
      <div class="topbar-actions">
        <a href="tambah_transaksi.php?jenis=pemasukan" class="btn btn-success"><i class="fas fa-plus"></i> Catat Transaksi</a>
        <a href="laporan.php" class="btn btn-outline"><i class="fas fa-file-invoice"></i> Laporan</a>
      </div>
    </header>

    <div class="content">
      <?php if ($pesan === "berhasil_masuk"): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> Pemasukan berhasil dicatat.</div><?php endif; ?>
      <?php if ($pesan === "berhasil_keluar"): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> Pengeluaran berhasil dicatat.</div><?php endif; ?>
      <?php if ($pesan === "gagal"): ?><div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> Transaksi gagal disimpan.</div><?php endif; ?>
      <?php if ($pesan === "data_tidak_valid"): ?><div class="alert alert-error"><i class="fas fa-exclamation-triangle"></i> Data tidak valid.</div><?php endif; ?>

      <div class="quick-actions">
        <a href="tambah_transaksi.php?jenis=pemasukan" class="quick-action-card"><div class="icon" style="background:#d1fae5;color:var(--success)"><i class="fas fa-arrow-down"></i></div><div><div class="title">Catat Pemasukan</div><div class="desc">Input pembayaran pelanggan</div></div></a>
        <a href="tambah_transaksi.php?jenis=pengeluaran" class="quick-action-card"><div class="icon" style="background:#fee2e2;color:var(--danger)"><i class="fas fa-arrow-up"></i></div><div><div class="title">Catat Pengeluaran</div><div class="desc">Input pembelian/biaya</div></div></a>
        <a href="payroll.php" class="quick-action-card"><div class="icon" style="background:#dbeafe;color:var(--primary-blue)"><i class="fas fa-money-bill-wave"></i></div><div><div class="title">Payroll</div><div class="desc">Kelola gaji karyawan</div></div></a>
        <a href="keuangan.php" class="quick-action-card"><div class="icon" style="background:#ede9fe;color:var(--purple)"><i class="fas fa-list"></i></div><div><div class="title">Transaksi</div><div class="desc">Lihat semua transaksi</div></div></a>
      </div>

      <div class="stats-grid">
        <div class="stat-card"><div class="stat-header"><div class="stat-icon green"><i class="fas fa-arrow-down"></i></div></div><div class="stat-label">Total Pemasukan</div><div class="stat-value"><?= rupiahSingkat($totalPemasukan) ?></div><div class="stat-change up"><i class="fas fa-check"></i> <?= rupiah($totalPemasukan) ?></div></div>
        <div class="stat-card"><div class="stat-header"><div class="stat-icon red"><i class="fas fa-arrow-up"></i></div></div><div class="stat-label">Total Pengeluaran</div><div class="stat-value"><?= rupiahSingkat($totalPengeluaran) ?></div><div class="stat-change down"><i class="fas fa-minus"></i> <?= rupiah($totalPengeluaran) ?></div></div>
        <div class="stat-card"><div class="stat-header"><div class="stat-icon blue"><i class="fas fa-wallet"></i></div></div><div class="stat-label">Saldo / Arus Kas</div><div class="stat-value" style="color:<?= $saldo>=0?'var(--success)':'var(--danger)' ?>"><?= rupiahSingkat($saldo) ?></div><div class="stat-change <?= $saldo>=0?'up':'down' ?>"><i class="fas fa-<?= $saldo>=0?'check':'exclamation' ?>"></i> <?= $saldo>=0?'Sehat':'Defisit' ?></div></div>
        <div class="stat-card"><div class="stat-header"><div class="stat-icon orange"><i class="fas fa-shopping-cart"></i></div><?php if($orderDeadline>0): ?><span class="badge badge-warning"><?= $orderDeadline ?> deadline</span><?php endif; ?></div><div class="stat-label">Order Aktif</div><div class="stat-value"><?= $orderAktif ?></div><div class="stat-change"><i class="fas fa-clock"></i> <?= $orderDeadline ?> mendekati deadline</div></div>
      </div>

      <div class="grid-2">
        <div class="card">
          <div class="card-header"><h3>Ringkasan Keuangan (6 Bulan)</h3><a href="laporan.php" class="card-action">Lihat Detail <i class="fas fa-arrow-right"></i></a></div>
          <div class="card-body">
            <div class="chart-container">
              <?php foreach ($chartData as $d): $hIn=round(($d['pemasukan']/$maxChart)*100); $hOut=round(($d['pengeluaran']/$maxChart)*100); ?>
              <div class="chart-bar"><div class="bars"><div class="bar income" style="height:<?= $hIn ?>%" title="Masuk: <?= rupiah($d['pemasukan']) ?>"></div><div class="bar expense" style="height:<?= $hOut ?>%" title="Keluar: <?= rupiah($d['pengeluaran']) ?>"></div></div><span class="label"><?= e($d['label']) ?></span></div>
              <?php endforeach; ?>
            </div>
            <div class="chart-legend"><div class="legend-item"><div class="legend-dot green"></div> Pemasukan</div><div class="legend-item"><div class="legend-dot red"></div> Pengeluaran</div></div>
          </div>
        </div>
        <div class="card">
          <div class="card-header"><h3>Notifikasi</h3><a href="notifikasi.php" class="card-action">Semua</a></div>
          <div class="card-body">
            <div class="notification-list">
              <?php foreach ($notifStok as $ns): ?>
              <div class="notification-item danger"><div class="notification-icon red"><i class="fas fa-box"></i></div><div class="notification-content"><div class="title">Stok Kritis</div><div class="desc"><?= e($ns['nama']) ?> — sisa <?= number_format((float)$ns['stok'],0,',','.') ?> <?= e($ns['satuan']) ?></div></div></div>
              <?php endforeach; ?>
              <?php foreach ($notifDeadline as $nd): ?>
              <div class="notification-item warning"><div class="notification-icon orange"><i class="fas fa-clock"></i></div><div class="notification-content"><div class="title">Deadline <?= e($nd['nomor_order']) ?></div><div class="desc"><?= e($nd['nama'] ?? '-') ?> — <?= (int)$nd['sisa_hari'] ?> hari lagi</div></div></div>
              <?php endforeach; ?>
              <div class="notification-item success"><div class="notification-icon green"><i class="fas fa-money-bill"></i></div><div class="notification-content"><div class="title">Payroll <?= e($bulanIni) ?></div><div class="desc">Total gaji: <?= rupiah($totalGajiBulanIni) ?></div></div></div>
              <?php if(count($notifStok)===0 && count($notifDeadline)===0): ?><div class="empty-state"><i class="fas fa-check-circle"></i>Tidak ada notifikasi mendesak.</div><?php endif; ?>
            </div>
          </div>
        </div>
      </div>

      <div class="grid-2-equal">
        <div class="card">
          <div class="card-header"><h3>💚 Pemasukan Terbaru</h3><a href="keuangan.php" class="card-action">Lihat Semua</a></div>
          <div class="card-body p0">
            <?php if(count($pemasukanBaru)>0): ?>
            <div class="table-container"><table><thead><tr><th>Tanggal</th><th>Kategori</th><th>Sumber</th><th style="text-align:right">Nominal</th></tr></thead><tbody>
              <?php foreach($pemasukanBaru as $p): ?><tr><td><?= formatTanggal($p['tanggal']) ?></td><td><?= e($p['kategori']??'-') ?></td><td><?= e($p['sumber']??'-') ?></td><td style="text-align:right"><strong style="color:var(--success)"><?= rupiah($p['nominal']) ?></strong></td></tr><?php endforeach; ?>
            </tbody></table></div>
            <?php else: ?><div class="empty-state"><i class="fas fa-inbox"></i>Belum ada data pemasukan.</div><?php endif; ?>
          </div>
        </div>
        <div class="card">
          <div class="card-header"><h3>❤️ Pengeluaran Terbaru</h3><a href="keuangan.php" class="card-action">Lihat Semua</a></div>
          <div class="card-body p0">
            <?php if(count($pengeluaranBaru)>0): ?>
            <div class="table-container"><table><thead><tr><th>Tanggal</th><th>Kategori</th><th>Tujuan</th><th style="text-align:right">Nominal</th></tr></thead><tbody>
              <?php foreach($pengeluaranBaru as $p): ?><tr><td><?= formatTanggal($p['tanggal']) ?></td><td><?= e($p['kategori']??'-') ?></td><td><?= e($p['tujuan']??'-') ?></td><td style="text-align:right"><strong style="color:var(--danger)">- <?= rupiah($p['nominal']) ?></strong></td></tr><?php endforeach; ?>
            </tbody></table></div>
            <?php else: ?><div class="empty-state"><i class="fas fa-inbox"></i>Belum ada data pengeluaran.</div><?php endif; ?>
          </div>
        </div>
      </div>

      <div class="footer-note">&copy; <?= date('Y') ?> KonveksiKu — Sistem Manajemen Konveksi</div>
    </div>
  </main>
</div>
</body>
</html>