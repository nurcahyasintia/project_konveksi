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
$active_sub  = 'notifikasi';
// ==========================================

if (!function_exists('e')) {
    function e($v) { return htmlspecialchars((string)($v ?? ""), ENT_QUOTES, "UTF-8"); }
}

$notifications = [];

// 1. CEK STOK KRITIS (Stok <= Stok Minimum)
$resStok = $conn->query("SELECT nama, stok, stok_minimum, satuan FROM inventory_items WHERE stok <= stok_minimum ORDER BY stok ASC LIMIT 5");
if ($resStok) {
    while ($row = $resStok->fetch_assoc()) {
        $notifications[] = [
            'type' => 'danger',
            'icon' => 'fas fa-box',
            'icon_color' => 'red',
            'title' => 'Stok Minimum',
            'desc' => e($row['nama']) . ' — sisa ' . (float)$row['stok'] . ' ' . e($row['satuan']) . ' (min. ' . (float)$row['stok_minimum'] . ')'
        ];
    }
}

// 2. CEK DEADLINE ORDER MENDEKAT (≤ 3 Hari dari sekarang & belum selesai)
$resOrder = $conn->query("
    SELECT o.nomor_order, c.nama AS nama_pelanggan, o.deadline 
    FROM orders o 
    LEFT JOIN customers c ON o.customer_id = c.id 
    WHERE o.deadline BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 3 DAY) 
      AND o.status_produksi != 'selesai' 
    ORDER BY o.deadline ASC 
    LIMIT 5
");
if ($resOrder) {
    while ($row = $resOrder->fetch_assoc()) {
        $daysLeft = (strtotime($row['deadline']) - time()) / (60 * 60 * 24);
        $daysText = $daysLeft < 1 ? 'Hari ini!' : floor($daysLeft) . ' hari lagi';
        $notifications[] = [
            'type' => 'warning',
            'icon' => 'fas fa-clock',
            'icon_color' => 'orange',
            'title' => 'Deadline Order',
            'desc' => e($row['nomor_order']) . ' — ' . e($row['nama_pelanggan'] ?? 'Pelanggan') . ' — ' . $daysText
        ];
    }
}

// 3. CEK PAYROLL BULAN INI (Jika belum selesai)
$currentMonth = date('Y-m');
$stmtPayroll = $conn->prepare("SELECT periode, status FROM payroll_periods WHERE periode = ? AND status != 'selesai' LIMIT 1");
$stmtPayroll->bind_param("s", $currentMonth);
$stmtPayroll->execute();
$payrollRow = $stmtPayroll->get_result()->fetch_assoc();

if ($payrollRow) {
    $bulanTahun = date('F Y', strtotime($payrollRow['periode'] . '-01'));
    $notifications[] = [
        'type' => 'success',
        'icon' => 'fas fa-money-bill',
        'icon_color' => 'green',
        'title' => 'Jadwal Gaji',
        'desc' => 'Payroll ' . ucfirst($bulanTahun) . ' status: ' . e($payrollRow['status']) . '. Segera diproses.'
    ];
}

$hasNotifications = count($notifications) > 0;
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Notifikasi - KonveksiKu</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
:root {
  --sidebar-bg: #1E293B; --sidebar-active: #3B82F6; --primary-blue: #2563EB; --primary-light: #DBEAFE;
  --main-bg: #F8FAFC; --text-dark: #1E293B; --text-light: #94A3B8; --white: #FFFFFF;
  --success: #10b981; --warning: #f59e0b; --danger: #ef4444; --info: #06b6d4; --purple: #8b5cf6;
  --gray-50: #f8fafc; --gray-100: #f1f5f9; --gray-200: #e2e8f0; --gray-300: #cbd5e1;
  --gray-400: #94a3b8; --gray-500: #64748b; --gray-600: #475569; --gray-700: #334155; --gray-800: #1e293b; --gray-900: #0f172a;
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
.topbar { background: #fff; padding: 16px 32px; display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid var(--gray-200); position: sticky; top: 0; z-index: 50; }
.topbar-left h1 { font-size: 20px; font-weight: 800; color: var(--gray-900); letter-spacing: -.3px; }
.breadcrumb { font-size: 12.5px; color: var(--gray-500); margin-top: 2px; } .breadcrumb span { color: var(--primary-blue); }
.topbar-right { display: flex; align-items: center; gap: 14px; }
.search-box { display: flex; align-items: center; gap: 8px; background: var(--gray-100); padding: 9px 16px; border-radius: var(--radius-sm); width: 280px; }
.search-box i { color: var(--gray-400); font-size: 13px; }
.search-box input { border: none; background: transparent; outline: none; font-size: 13.5px; width: 100%; color: var(--gray-700); font-family: inherit; }
.topbar-icon { width: 40px; height: 40px; border-radius: var(--radius-sm); background: var(--gray-100); display: flex; align-items: center; justify-content: center; color: var(--gray-600); position: relative; cursor: pointer; }
.topbar-icon .dot { position: absolute; top: 8px; right: 8px; width: 8px; height: 8px; background: var(--danger); border-radius: 50%; border: 2px solid #fff; }
.content { padding: 28px 32px; flex: 1; }
.card { background: #fff; border-radius: var(--radius); box-shadow: var(--shadow); border: 1px solid var(--gray-200); overflow: hidden; }
.card-header { padding: 18px 22px; border-bottom: 1px solid var(--gray-200); display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; }
.card-header h3 { font-size: 15px; font-weight: 700; color: var(--gray-900); }
.card-action { font-size: 12.5px; color: var(--primary-blue); font-weight: 600; cursor: pointer; text-decoration: none; }
.card-action:hover { text-decoration: underline; }
.card-body { padding: 22px; }
.notification-list { display: flex; flex-direction: column; gap: 10px; }
.notification-item { display: flex; gap: 12px; padding: 12px; border-radius: var(--radius-sm); background: var(--gray-50); border-left: 3px solid var(--primary-blue); transition: all .2s; }
.notification-item:hover { background: var(--gray-100); transform: translateX(3px); }
.notification-item.warning { border-left-color: var(--warning); }
.notification-item.danger { border-left-color: var(--danger); }
.notification-item.success { border-left-color: var(--success); }
.notification-icon { width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 13px; flex-shrink: 0; }
.notification-icon.blue { background: var(--primary-light); color: var(--primary-blue); }
.notification-icon.orange { background: #fef3c7; color: var(--warning); }
.notification-icon.red { background: #fee2e2; color: var(--danger); }
.notification-icon.green { background: #d1fae5; color: var(--success); }
.notification-content .title { font-size: 13px; font-weight: 700; color: var(--gray-800); }
.notification-content .desc { font-size: 11.5px; color: var(--gray-500); }
@media (max-width: 650px) {
  .app { flex-direction: column; } .sidebar { width: 100%; min-width: 0; } .main { margin-left: 0; }
  .search-box { display: none; } .content { padding: 20px 16px; } .topbar { padding: 14px 16px; }
}
</style>
</head>
<body>
<div class="app">
  <?php include '../includes/sidebar.php'; ?>
  <main class="main">
    <header class="topbar">
      <div class="topbar-left">
        <h1>Notifikasi</h1>
        <div class="breadcrumb">Beranda / Keuangan / <span>Notifikasi</span></div>
      </div>
      <div class="topbar-right">
        <div class="search-box">
          <i class="fas fa-search"></i>
          <input type="text" id="searchNotification" placeholder="Cari notifikasi...">
        </div>
        <div class="topbar-icon" title="Notifikasi">
          <i class="fas fa-bell"></i>
          <?php if ($hasNotifications): ?><span class="dot"></span><?php endif; ?>
        </div>
      </div>
    </header>

    <div class="content">
      <div class="card">
        <div class="card-header">
          <h3>Notifikasi Sistem</h3>
          <?php if ($hasNotifications): ?>
            <a class="card-action" href="#" id="markAllRead">Tandai Semua Dibaca</a>
          <?php endif; ?>
        </div>

        <div class="card-body">
          <div class="notification-list" id="notificationList">
            <?php if ($hasNotifications): ?>
              <?php foreach ($notifications as $notif): ?>
              <div class="notification-item <?= e($notif['type']) ?>">
                <div class="notification-icon <?= e($notif['icon_color']) ?>"><i class="<?= e($notif['icon']) ?>"></i></div>
                <div class="notification-content">
                  <div class="title"><?= e($notif['title']) ?></div>
                  <div class="desc"><?= e($notif['desc']) ?></div>
                </div>
              </div>
              <?php endforeach; ?>
            <?php else: ?>
              <p id="emptyMessage" style="color:#64748b;font-size:13px;text-align:center;padding:20px;">
                <i class="fas fa-check-circle" style="font-size:24px;margin-bottom:8px;display:block;color:var(--success)"></i>
                Tidak ada notifikasi penting saat ini. Sistem berjalan normal.
              </p>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </main>
</div>

<script>
// Pencarian notifikasi (tetap berfungsi sempurna dengan data dinamis PHP)
document.getElementById('searchNotification').addEventListener('input', function () {
  const keyword = this.value.toLowerCase();
  const items = document.querySelectorAll('.notification-item');
  let visibleCount = 0;

  items.forEach(function (item) {
    const match = item.textContent.toLowerCase().includes(keyword);
    item.style.display = match ? 'flex' : 'none';
    if (match) visibleCount++;
  });

  // Tampilkan pesan kosong jika hasil pencarian 0
  const emptyMsg = document.getElementById('emptyMessage');
  if (emptyMsg) {
      emptyMsg.style.display = visibleCount === 0 ? 'block' : 'none';
  }
});

// Tandai semua notifikasi sebagai dibaca (Visual saja)
document.getElementById('markAllRead').addEventListener('click', function (event) {
  event.preventDefault();
  document.querySelectorAll('.notification-item').forEach(function (item) {
    item.style.borderLeftColor = '#cbd5e1';
    item.style.background = '#ffffff';
  });
  const dot = document.querySelector('.topbar-icon .dot');
  if (dot) dot.style.display = 'none';
  this.textContent = 'Semua Sudah Dibaca';
  this.style.pointerEvents = 'none';
  this.style.opacity = '0.5';
});
</script>
</body>
</html>