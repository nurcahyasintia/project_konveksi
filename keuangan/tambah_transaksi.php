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

$pesan = $_GET['pesan'] ?? '';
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
:root{--sidebar-bg:#1E293B;--sidebar-active:#3B82F6;--primary-blue:#2563EB;--main-bg:#F8FAFC;--text-light:#94A3B8;--white:#fff;--border-color:#E2E8F0;--success:#10b981;--danger:#ef4444;--gray-50:#f8fafc;--gray-200:#e2e8f0;--gray-300:#cbd5e1;--gray-500:#64748b;--gray-700:#334155;--gray-800:#1e293b;--gray-900:#0f172a;--radius:14px;--radius-sm:10px;--shadow:0 1px 3px rgba(0,0,0,.08)}
*{margin:0;padding:0;box-sizing:border-box}body{font-family:'Inter',system-ui,sans-serif;background:var(--main-bg);color:var(--gray-800);line-height:1.6}a{text-decoration:none;color:inherit}.app{display:flex;min-height:100vh}
.sidebar{width:250px;min-width:250px;background:var(--sidebar-bg);color:var(--white);display:flex;flex-direction:column;padding:25px 16px 18px}.logo{display:flex;align-items:center;gap:10px;padding:0 12px;margin-bottom:38px;font-size:23px;font-weight:800}.logo i{color:var(--primary-blue);font-size:25px}.logo span{color:#60A5FA}.nav-title{color:var(--text-light);font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1.2px;padding:0 13px;margin-bottom:12px}.nav-link{display:flex;align-items:center;gap:12px;padding:13px 14px;margin-bottom:7px;color:#CBD5E1;font-size:14px;font-weight:500;border-radius:9px;transition:.2s}.nav-link i{width:20px;text-align:center;font-size:16px}.nav-link:hover{background:#334155;color:#fff}.nav-link.active{background:var(--sidebar-active);color:#fff;box-shadow:0 4px 12px rgba(59,130,246,.2)}.sidebar-footer{display:flex;align-items:center;gap:11px;border-top:1px solid #334155;padding:20px 8px 0;margin-top:auto}.avatar{width:42px;height:42px;min-width:42px;border-radius:50%;background:var(--primary-blue);color:#fff;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:800}.user-name{font-size:12px;font-weight:700;color:#fff}.user-role{font-size:11px;color:var(--text-light);margin-top:3px}
.main{flex:1;min-width:0;display:flex;flex-direction:column}.topbar{background:#fff;padding:16px 32px;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid var(--gray-200)}.topbar h1{font-size:20px;font-weight:800;color:var(--gray-900)}.breadcrumb{font-size:12.5px;color:var(--gray-500);margin-top:2px}.breadcrumb span{color:var(--primary-blue)}.content{padding:28px 32px;flex:1}
.card{background:#fff;border-radius:var(--radius);box-shadow:var(--shadow);border:1px solid var(--gray-200);max-width:760px}.card-header{padding:18px 22px;border-bottom:1px solid var(--gray-200);font-weight:700;font-size:15px;color:var(--gray-900)}.card-body{padding:24px}
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:20px}.form-group{display:flex;flex-direction:column}.form-group label{font-size:14px;font-weight:600;color:var(--gray-700);margin-bottom:8px}.form-group label .required{color:var(--danger);margin-left:3px}
.form-control{padding:10px 14px;border:1px solid var(--gray-200);border-radius:var(--radius-sm);font-size:14px;outline:none;font-family:inherit}.form-control:focus{border-color:var(--primary-blue);box-shadow:0 0 0 3px rgba(37,99,235,.15)}
.form-hint{font-size:11px;color:var(--gray-500);margin-top:6px}
.btn{padding:10px 20px;border-radius:var(--radius-sm);font-weight:600;border:none;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;gap:8px;font-size:13px}.btn-success{background:var(--success);color:#fff}.btn-success:hover{background:#059669}.btn-danger{background:var(--danger);color:#fff}.btn-danger:hover{background:#dc2626}.btn-outline{background:#fff;color:var(--gray-700);border:1px solid var(--gray-300)}.btn-outline:hover{background:var(--gray-50)}
.btn-group{margin-top:24px;display:flex;gap:10px}
.alert{padding:12px 18px;border-radius:var(--radius-sm);margin-bottom:20px;font-size:13.5px;font-weight:500;display:flex;align-items:center;gap:10px}.alert-success{background:#d1fae5;color:#065f46;border:1px solid #a7f3d0}.alert-error{background:#fee2e2;color:#991b1b;border:1px solid #fecaca}
@media(max-width:650px){.app{flex-direction:column}.sidebar{width:100%;min-width:0}.content{padding:20px 16px}.form-grid{grid-template-columns:1fr}}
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
            <?php if ($pesan === 'data_tidak_valid'): ?>
                <div class="alert alert-error"><i class="fas fa-exclamation-triangle"></i> Data tidak valid. Periksa kembali input Anda.</div>
            <?php elseif ($pesan === 'gagal'): ?>
                <div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> Transaksi gagal disimpan. Silakan coba lagi.</div>
            <?php endif; ?>
            <div class="card">
                <div class="card-header">Form <?= $isIn ? 'Pemasukan' : 'Pengeluaran' ?></div>
                <div class="card-body">
                    <!-- [PENTING] action harus ke proses/simpan_transaksi.php -->
                    <form action="proses/simpan_transaksi.php" method="POST">
                        <input type="hidden" name="jenis" value="<?= $jenis ?>">
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Tanggal <span class="required">*</span></label>
                                <input type="date" name="tanggal" class="form-control" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" min="2015-01-01" required>
                                <small class="form-hint">Tidak boleh di masa depan.</small>
                            </div>
                            <div class="form-group">
                                <label>Kategori <span class="required">*</span></label>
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
                                <label><?= $isIn ? 'Sumber (No. Order / Keterangan)' : 'Tujuan (Keterangan)' ?> <span class="required">*</span></label>
                                <?php if ($isIn): ?>
                                    <input type="text" name="sumber" class="form-control" placeholder="Contoh: #ORD-024 DP" maxlength="100" required>
                                <?php else: ?>
                                    <input type="text" name="tujuan" class="form-control" placeholder="Contoh: Kain Katun" maxlength="100" required>
                                <?php endif; ?>
                                <small class="form-hint">3-100 karakter.</small>
                            </div>
                            <div class="form-group">
                                <label>Nominal (Rp) <span class="required">*</span></label>
                                <input type="number" name="nominal" class="form-control" min="1" max="999999999" step="1" placeholder="0" required>
                                <small class="form-hint">Angka tanpa titik/koma. Contoh: 5000000</small>
                            </div>
                            <div class="form-group" style="grid-column: span 2;">
                                <label>Keterangan (opsional)</label>
                                <textarea name="keterangan" class="form-control" rows="2" maxlength="500" placeholder="Catatan tambahan..."></textarea>
                                <small class="form-hint">Maksimal 500 karakter.</small>
                            </div>
                        </div>
                        <div class="btn-group">
                            <button type="submit" class="btn <?= $isIn ? 'btn-success' : 'btn-danger' ?>"><i class="fas fa-save"></i> Simpan</button>
                            <a href="keuangan.php" class="btn btn-outline"><i class="fas fa-times"></i> Batal</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </main>
</div>
</body>
</html>