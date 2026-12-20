<?php
session_start();
require_once '../config/database.php';
require_once '../auth/role_check.php';

// Sesuai PDF Bab 4: hanya Admin, Owner, dan Gudang yang boleh akses
requireRole(['Admin', 'Owner', 'Gudang']);

// ==========================================
// VARIABEL SIDEBAR UNIVERSAL
// ==========================================
$base_path   = '../';
$active_page = 'gudang';
// ==========================================

if (!function_exists('e')) {
    function e($v) { return htmlspecialchars((string)($v ?? ""), ENT_QUOTES, "UTF-8"); }
}
if (!function_exists('formatTanggal')) {
    function formatTanggal($t) {
        if (empty($t)) return '-';
        $b = [1=>'Jan',2=>'Feb',3=>'Mar',4=>'Apr',5=>'Mei',6=>'Jun',7=>'Jul',8=>'Agu',9=>'Sep',10=>'Okt',11=>'Nov',12=>'Des'];
        $ts = strtotime($t);
        return $ts ? ((int)date('d',$ts).' '.$b[(int)date('n',$ts)].' '.date('Y',$ts)) : e($t);
    }
}
// Helper query anti-crash (PHP 8.1 mysqli exception)
if (!function_exists('qRows')) {
    function qRows($conn,$sql){ try{ $r=$conn->query($sql); if(!$r)return []; $d=$r->fetch_all(MYSQLI_ASSOC); $r->free(); return $d; }catch(Throwable $e){ error_log("[Riwayat] ".$e->getMessage()); return []; } }
}

// [FIX] Ganti $pdo → $conn, fetch_all(MYSQLI_ASSOC)
// Riwayat transaksi (JOIN untuk deteksi pemakaian via referensi JOB-)
$riwayat = qRows($conn, "
    SELECT t.tanggal, t.tipe, t.qty, t.referensi, t.catatan, i.nama, i.satuan
    FROM inventory_transactions t
    JOIN inventory_items i ON t.item_id = i.id
    ORDER BY t.tanggal DESC, t.id DESC
    LIMIT 100
");

// Daftar bahan untuk dropdown pemakaian
$bahan_list = qRows($conn, "SELECT id, kode, nama, satuan, stok FROM inventory_items ORDER BY nama ASC");

// Job produksi yang BELUM selesai (untuk dropdown pemakaian)
$jobs = qRows($conn, "
    SELECT pj.id, pj.status, o.nomor_order, c.nama AS nama_pelanggan
    FROM production_jobs pj
    LEFT JOIN orders o ON pj.order_id = o.id
    LEFT JOIN customers c ON o.customer_id = c.id
    WHERE pj.status != 'selesai'
    ORDER BY pj.id DESC
");

$pesan = $_GET['pesan'] ?? '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Riwayat & Pemakaian - KonveksiKu</title>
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
        .logo i { color: var(--primary-blue); font-size: 25px; } .logo span { color: #60A5FA; }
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
        .breadcrumb { font-size: 12.5px; color: var(--gray-500); margin-top: 2px; } .breadcrumb span { color: var(--primary-blue); }
        .page-content { padding: 28px 32px; flex: 1; }
        .card { background: var(--white); border-radius: var(--radius); box-shadow: var(--shadow); border: 1px solid var(--gray-200); margin-bottom: 22px; }
        .card-header { padding: 18px 22px; border-bottom: 1px solid var(--gray-200); font-weight: 700; font-size: 15px; color: var(--gray-900); }
        .card-body { padding: 0; } .card-body.padded { padding: 24px; }
        .custom-table { width: 100%; border-collapse: collapse; text-align: left; }
        .custom-table th { padding: 14px 22px; font-size: 12px; font-weight: 600; color: var(--gray-500); text-transform: uppercase; background: var(--gray-50); border-bottom: 1px solid var(--gray-200); }
        .custom-table td { padding: 14px 22px; font-size: 13.5px; color: var(--gray-700); border-bottom: 1px solid var(--gray-100); }
        .custom-table tr:last-child td { border-bottom: none; } .custom-table tr:hover { background: var(--gray-50); }
        .badge { padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 600; display: inline-block; }
        .badge-masuk { background: #d1fae5; color: #065f46; }
        .badge-keluar { background: #fee2e2; color: #991b1b; }
        .badge-pemakaian { background: #dbeafe; color: #1d4ed8; }
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        .form-group { display: flex; flex-direction: column; }
        .form-group label { font-size: 14px; font-weight: 600; color: var(--gray-700); margin-bottom: 8px; }
        .form-group label .required { color: var(--danger); margin-left: 3px; }
        .form-control { padding: 10px 14px; border: 1px solid var(--gray-200); border-radius: var(--radius-sm); font-size: 14px; outline: none; font-family: inherit; }
        .form-control:focus { border-color: var(--primary-blue); box-shadow: 0 0 0 3px rgba(37,99,235,.15); }
        .form-control:read-only { background: var(--gray-100); color: var(--gray-500); }
        .form-hint { font-size: 11px; color: var(--gray-500); margin-top: 6px; }
        .btn { padding: 10px 20px; border-radius: var(--radius-sm); font-weight: 600; border: none; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; gap: 8px; width: 100%; font-size: 13px; transition: .2s; }
        .btn-primary { background: var(--primary-blue); color: white; margin-top: 24px; } .btn-primary:hover { background: #1d4ed8; }
        .alert { padding: 12px 18px; border-radius: var(--radius-sm); margin-bottom: 20px; font-size: 13.5px; font-weight: 500; display: flex; align-items: center; gap: 10px; }
        .alert-success { background: #d1fae5; color: #065f46; border: 1px solid #a7f3d0; }
        .alert-error { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        .stok-info { margin-top: 12px; padding: 12px 16px; border-radius: var(--radius-sm); font-size: 13px; font-weight: 600; display: none; }
        .stok-info.show { display: flex; align-items: center; gap: 10px; }
        .stok-aman { background: #d1fae5; color: #065f46; border: 1px solid #a7f3d0; }
        .stok-kurang { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        @media (max-width: 650px) { .app { flex-direction: column; } .sidebar { width: 100%; min-width: 0; } .page-content { padding: 20px 16px; } .form-grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="app">
    <?php include '../includes/sidebar.php'; ?>
    <main class="main">
        <header class="topbar">
            <div class="page-heading">
                <h1>Riwayat & Pemakaian</h1>
                <div class="breadcrumb">Beranda / Gudang & Stok / <span>Riwayat Stok</span></div>
            </div>
        </header>
        <section class="page-content">
            <?php if ($pesan === 'berhasil_pemakaian'): ?>
                <div class="alert alert-success"><i class="fas fa-check-circle"></i> Pemakaian bahan berhasil dicatat.</div>
            <?php elseif ($pesan === 'stok_tidak_cukup'): ?>
                <div class="alert alert-error"><i class="fas fa-exclamation-triangle"></i> Stok tidak mencukupi untuk pemakaian ini.</div>
            <?php elseif ($pesan === 'data_tidak_valid'): ?>
                <div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> Data tidak valid. Periksa kembali input Anda.</div>
            <?php elseif ($pesan === 'gagal_pemakaian'): ?>
                <div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> Pemakaian bahan gagal dicatat.</div>
            <?php endif; ?>

            <div class="card">
                <div class="card-header"><i class="fas fa-history" style="color:var(--primary-blue); margin-right:8px;"></i>Riwayat Transaksi Stok (100 Terakhir)</div>
                <div class="card-body">
                    <div style="overflow-x:auto">
                    <table class="custom-table">
                        <thead>
                            <tr><th>Tanggal</th><th>Barang</th><th>Tipe</th><th style="text-align:right">Qty</th><th>Referensi</th></tr>
                        </thead>
                        <tbody>
                            <?php if (count($riwayat) > 0): ?>
                                <?php foreach ($riwayat as $row):
                                    // [FIX] enum DB = 'masuk'/'keluar' (huruf kecil)
                                    $isMasuk = ($row['tipe'] === 'masuk');
                                    // Deteksi pemakaian: tipe keluar + referensi diawali 'JOB-'
                                    $isPemakaian = (!$isMasuk && strpos($row['referensi'] ?? '', 'JOB-') === 0);
                                    if ($isMasuk) { $badge='badge-masuk'; $label='Masuk'; $prefix='+'; }
                                    elseif ($isPemakaian) { $badge='badge-pemakaian'; $label='Pemakaian'; $prefix='-'; }
                                    else { $badge='badge-keluar'; $label='Keluar'; $prefix='-'; }
                                ?>
                                <tr>
                                    <td><?= formatTanggal($row['tanggal']) ?></td>
                                    <td style="font-weight:600;"><?= e($row['nama']) ?></td>
                                    <td><span class="badge <?= $badge ?>"><?= $label ?></span></td>
                                    <td style="text-align:right; font-weight:700;"><?= $prefix ?><?= number_format((float)$row['qty'],0,',','.') ?> <?= e($row['satuan']??'') ?></td>
                                    <td style="color:var(--gray-500);"><?= e($row['referensi'] ?? '-') ?></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="5" style="text-align:center; padding:30px; color:var(--gray-500);">
                                    <i class="fas fa-inbox" style="font-size:24px; margin-bottom:10px; display:block;"></i>Belum ada riwayat transaksi.
                                </td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><i class="fas fa-box-open" style="color:var(--primary-blue); margin-right:8px;"></i>Form Pemakaian Bahan</div>
                <div class="card-body padded">
                    <form action="proses/simpan_pemakaian.php" method="POST" id="formPemakaian">
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Job Produksi <span class="required">*</span></label>
                                <select name="job_id" class="form-control" required>
                                    <option value="">-- Pilih Job --</option>
                                    <?php if (count($jobs) > 0): ?>
                                        <?php foreach ($jobs as $job): ?>
                                            <option value="<?= (int)$job['id'] ?>">
                                                JOB-<?= (int)$job['id'] ?> - <?= e($job['nomor_order'] ?? 'Tanpa Order') ?> (<?= e($job['status']) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <option value="" disabled>Tidak ada job aktif</option>
                                    <?php endif; ?>
                                </select>
                                <small class="form-hint">Hanya job yang belum selesai yang ditampilkan.</small>
                            </div>
                            <div class="form-group">
                                <label>Bahan <span class="required">*</span></label>
                                <select name="item_id" id="bahanSelect" class="form-control" required>
                                    <option value="">-- Pilih Bahan --</option>
                                    <?php if (count($bahan_list) > 0): ?>
                                        <?php foreach ($bahan_list as $b): ?>
                                            <option value="<?= (int)$b['id'] ?>" data-satuan="<?= e($b['satuan']) ?>" data-stok="<?= (float)$b['stok'] ?>">
                                                <?= e($b['nama']) ?> (Stok: <?= number_format((float)$b['stok'],0,',','.') ?> <?= e($b['satuan']) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <option value="" disabled>Belum ada barang di gudang</option>
                                    <?php endif; ?>
                                </select>
                                <small class="form-hint">Satuan terisi otomatis sesuai barang.</small>
                            </div>
                            <div class="form-group">
                                <label>Jumlah Pakai <span class="required">*</span></label>
                                <input type="number" name="qty" id="qtyInput" class="form-control" min="0.01" max="999999" step="0.01" required placeholder="0">
                                <small class="form-hint">Harus lebih dari 0 dan tidak melebihi stok.</small>
                            </div>
                            <div class="form-group">
                                <label>Satuan</label>
                                <input type="text" id="satuanDisplay" class="form-control" readonly placeholder="Otomatis dari bahan">
                                <input type="hidden" name="satuan" id="satuanHidden">
                            </div>
                        </div>
                        <div id="stokInfo" class="stok-info"></div>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Simpan Pemakaian</button>
                    </form>
                </div>
            </div>
        </section>
    </main>
</div>
<script>
document.getElementById('bahanSelect').addEventListener('change', function() {
    const opt = this.options[this.selectedIndex];
    const satuan = opt.getAttribute('data-satuan') || '';
    const stok = opt.getAttribute('data-stok');
    document.getElementById('satuanDisplay').value = satuan;
    document.getElementById('satuanHidden').value = satuan;
    checkStok(stok);
});
document.getElementById('qtyInput').addEventListener('input', function() {
    const opt = document.getElementById('bahanSelect').options[document.getElementById('bahanSelect').selectedIndex];
    checkStok(opt.getAttribute('data-stok'));
});
function checkStok(stokSistem) {
    const box = document.getElementById('stokInfo');
    const qty = parseFloat(document.getElementById('qtyInput').value);
    const stok = parseFloat(stokSistem);
    if (isNaN(qty) || isNaN(stok) || stokSistem === null) { box.classList.remove('show'); return; }
    box.classList.add('show');
    if (qty > stok) { box.className='stok-info show stok-kurang'; box.innerHTML='<i class="fas fa-exclamation-triangle"></i> Stok tidak cukup! Tersedia: '+stok.toLocaleString('id-ID'); }
    else { box.className='stok-info show stok-aman'; box.innerHTML='<i class="fas fa-check-circle"></i> Stok tersedia: '+stok.toLocaleString('id-ID'); }
}
document.getElementById('formPemakaian').addEventListener('submit', function(e) {
    const qty = parseFloat(document.getElementById('qtyInput').value);
    if (isNaN(qty) || qty <= 0) { e.preventDefault(); alert('Jumlah pakai harus lebih dari 0.'); }
});
</script>
</body>
</html>