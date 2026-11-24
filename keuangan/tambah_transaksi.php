<?php
session_start();
require_once "../config/database.php";
require_once "../auth/role_check.php";
requireRole(['Keuangan', 'Admin', 'Owner']);

$base_path   = '../';
$active_page = 'keuangan';
$active_sub  = 'keuangan';

$jenis = $_GET['jenis'] ?? 'pemasukan';
if (!in_array($jenis, ['pemasukan', 'pengeluaran'])) $jenis = 'pemasukan';
$isIn = ($jenis === 'pemasukan');

if (!function_exists('e')) { function e($v) { return htmlspecialchars((string)($v ?? ""), ENT_QUOTES, "UTF-8"); } }
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $isIn ? 'Catat Pemasukan' : 'Catat Pengeluaran' ?> - KonveksiKu</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
/* ============================================================
   1. VARIABEL & LAYOUT UNIVERSAL (STANDAR TIM)  ← DITAMBAHKAN
   ============================================================ */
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
.content { padding: 28px 32px; flex: 1; }

/* ============================================================
   2. FORM TRANSAKSI
   ============================================================ */
.card { background: white; border-radius: var(--radius); box-shadow: var(--shadow); border: 1px solid var(--gray-200); max-width: 760px; }
.card-header { padding: 18px 22px; border-bottom: 1px solid var(--gray-200); font-weight: 700; font-size: 15px; color: var(--gray-900); }
.card-body { padding: 24px; }
.form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
.form-group { display: flex; flex-direction: column; }
.form-group label { font-size: 14px; font-weight: 600; color: var(--gray-700); margin-bottom: 8px; }
.form-control { padding: 10px 14px; border: 1px solid var(--gray-200); border-radius: var(--radius-sm); font-size: 14px; outline: none; font-family: inherit; }
.form-control:focus { border-color: var(--primary-blue); }
.btn { padding: 10px 20px; border-radius: var(--radius-sm); font-weight: 600; border: none; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; font-size: 13px; text-decoration: none; }
.btn-success { background: var(--success); color: white; } .btn-success:hover { background: #059669; }
.btn-outline { background: white; color: var(--gray-700); border: 1px solid var(--gray-300); } .btn-outline:hover { background: var(--gray-50); }
.btn-group { margin-top: 24px; display: flex; gap: 10px; }
.alert { padding: 12px 18px; border-radius: var(--radius-sm); margin-bottom: 20px; font-size: 13.5px; font-weight: 500; }
.alert-error { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }

@media (max-width: 650px) {
  .app { flex-direction: column; } .sidebar { width: 100%; min-width: 0; } .main { margin-left: 0; }
  .content { padding: 20px 16px; } .form-grid { grid-template-columns: 1fr; }
}
</style>
</head>
<body>
<div class="app">
    <?php include '../includes/sidebar.php'; ?>
    <main class="main">
        <header class="topbar">
            <div class="topbar-left">
                <h1><?= $isIn ? 'Catat Pemasukan' : 'Catat Pengeluaran' ?></h1>
                <div class="breadcrumb">Beranda / Keuangan / <span><?= $isIn ? 'Pemasukan' : 'Pengeluaran' ?></span></div>
            </div>
        </header>
        <div class="content">
            <?php if (isset($_GET['err'])): ?><div class="alert alert-error"><?= e($_GET['err']) ?></div><?php endif; ?>
            <div class="card">
                <div class="card-header">Form <?= $isIn ? 'Pemasukan' : 'Pengeluaran' ?></div>
                <div class="card-body">
                    <form action="proses/simpan_transaksi.php" method="POST">
                        <input type="hidden" name="jenis" value="<?= $jenis ?>">
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Tanggal</label>
                                <input type="date" name="tanggal" class="form-control" value="<?= date('Y-m-d') ?>" required>
                            </div>
                            <div class="form-group">
                                <label>Kategori</label>
                                <select name="kategori" class="form-control" required>
                                    <?php if ($isIn): ?>
                                        <option value="Pembayaran Pelanggan">Pembayaran Pelanggan</option>
                                        <option value="Lain-lain">Lain-lain</option>
                                    <?php else: ?>
                                        <option value="Pembelian Bahan">Pembelian Bahan</option>
                                        <option value="Biaya Operasional">Biaya Operasional</option>
                                        <option value="Pembayaran Gaji">Pembayaran Gaji</option>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label><?= $isIn ? 'Sumber (No. Order / Keterangan)' : 'Tujuan (Keterangan)' ?></label>
                                <input type="text" name="sumber" class="form-control" placeholder="<?= $isIn ? 'Contoh: #ORD-024 DP' : 'Contoh: Kain Katun' ?>" required>
                            </div>
                            <div class="form-group">
                                <label>Nominal (Rp)</label>
                                <input type="number" name="nominal" class="form-control" min="1" step="1" placeholder="0" required>
                            </div>
                        </div>
                        <div class="btn-group">
                            <button type="submit" class="btn btn-success"><i class="fas fa-save"></i> Simpan</button>
                            <a href="keuangan.php" class="btn btn-outline">Batal</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </main>
</div>
</body>
</html>