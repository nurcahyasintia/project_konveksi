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
if (!function_exists('qRows')) {
    function qRows($conn,$sql){ try{ $r=$conn->query($sql); if(!$r)return []; $d=$r->fetch_all(MYSQLI_ASSOC); $r->free(); return $d; }catch(Throwable $e){ error_log("[Opname] ".$e->getMessage()); return []; } }
}

// [FIX] Ganti $pdo → $conn, fetch_all(MYSQLI_ASSOC)
// Tambah kode & stok_minimum untuk UX dropdown
$bahan_list = qRows($conn, "SELECT id, kode, nama, satuan, stok, stok_minimum FROM inventory_items ORDER BY nama ASC");

$pesan = $_GET['pesan'] ?? '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Stock Opname - KonveksiKu</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
:root{--sidebar-bg:#1E293B;--sidebar-active:#3B82F6;--primary-blue:#2563EB;--main-bg:#F8FAFC;--text-light:#94A3B8;--white:#fff;--border-color:#E2E8F0;--success:#10b981;--warning:#f59e0b;--danger:#ef4444;--gray-50:#f8fafc;--gray-100:#f1f5f9;--gray-200:#e2e8f0;--gray-300:#cbd5e1;--gray-500:#64748b;--gray-700:#334155;--gray-800:#1e293b;--gray-900:#0f172a;--radius:14px;--radius-sm:10px;--shadow:0 1px 3px rgba(0,0,0,.08)}
*{margin:0;padding:0;box-sizing:border-box}body{font-family:'Inter',system-ui,sans-serif;background:var(--main-bg);color:var(--gray-800);line-height:1.6}a{text-decoration:none;color:inherit}.app{display:flex;min-height:100vh}
.sidebar{width:250px;min-width:250px;background:var(--sidebar-bg);color:var(--white);display:flex;flex-direction:column;padding:25px 16px 18px}.logo{display:flex;align-items:center;gap:10px;padding:0 12px;margin-bottom:38px;font-size:23px;font-weight:800}.logo i{color:var(--primary-blue);font-size:25px}.logo span{color:#60A5FA}.nav-title{color:var(--text-light);font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1.2px;padding:0 13px;margin-bottom:12px}.nav-link{display:flex;align-items:center;gap:12px;padding:13px 14px;margin-bottom:7px;color:#CBD5E1;font-size:14px;font-weight:500;border-radius:9px;transition:.2s}.nav-link i{width:20px;text-align:center;font-size:16px}.nav-link:hover{background:#334155;color:#fff}.nav-link.active{background:var(--sidebar-active);color:#fff;box-shadow:0 4px 12px rgba(59,130,246,.2)}.sidebar-footer{display:flex;align-items:center;gap:11px;border-top:1px solid #334155;padding:20px 8px 0;margin-top:auto}.avatar{width:42px;height:42px;min-width:42px;border-radius:50%;background:var(--primary-blue);color:#fff;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:800}.user-name{font-size:12px;font-weight:700;color:#fff}.user-role{font-size:11px;color:var(--text-light);margin-top:3px}
.main{flex:1;min-width:0;display:flex;flex-direction:column}.topbar{background:#fff;padding:16px 32px;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid var(--gray-200)}.topbar h1{font-size:20px;font-weight:800;color:var(--gray-900)}.breadcrumb{font-size:12.5px;color:var(--gray-500);margin-top:2px}.breadcrumb span{color:var(--primary-blue)}.content{padding:28px 32px;flex:1}
.card{background:#fff;border-radius:var(--radius);box-shadow:var(--shadow);border:1px solid var(--gray-200);max-width:800px}.card-header{padding:18px 22px;border-bottom:1px solid var(--gray-200);font-weight:700;font-size:15px;color:var(--gray-900)}.card-body{padding:24px}
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:20px}.form-group{display:flex;flex-direction:column}.form-group label{font-size:14px;font-weight:600;color:var(--gray-700);margin-bottom:8px}.form-group label .required{color:var(--danger);margin-left:3px}
.form-control{padding:10px 14px;border:1px solid var(--gray-200);border-radius:var(--radius-sm);font-size:14px;outline:none;font-family:inherit}.form-control:focus{border-color:var(--primary-blue);box-shadow:0 0 0 3px rgba(37,99,235,.15)}.form-control:read-only{background:var(--gray-100);color:var(--gray-500)}
.form-hint{font-size:11px;color:var(--gray-500);margin-top:6px}
.btn{padding:10px 20px;border-radius:var(--radius-sm);font-weight:600;border:none;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;gap:8px;width:100%;font-size:13px;transition:.2s}.btn-primary{background:var(--primary-blue);color:#fff;margin-top:24px}.btn-primary:hover{background:#1d4ed8}
.alert{padding:12px 18px;border-radius:var(--radius-sm);margin-bottom:20px;font-size:13.5px;font-weight:500;display:flex;align-items:center;gap:10px}.alert-success{background:#d1fae5;color:#065f46;border:1px solid #a7f3d0}.alert-error{background:#fee2e2;color:#991b1b;border:1px solid #fecaca}
.selisih-box{margin-top:16px;padding:14px 18px;border-radius:var(--radius-sm);font-size:13.5px;font-weight:600;display:none}.selisih-box.show{display:flex;align-items:center;gap:10px}.selisih-positif{background:#d1fae5;color:#065f46;border:1px solid #a7f3d0}.selisih-negatif{background:#fee2e2;color:#991b1b;border:1px solid #fecaca}.selisih-nol{background:#dbeafe;color:#1d4ed8;border:1px solid #bfdbfe}
@media(max-width:650px){.app{flex-direction:column}.sidebar{width:100%;min-width:0}.content{padding:20px 16px}.form-grid{grid-template-columns:1fr}}
</style>
</head>
<body>
<div class="app">
<?php include '../includes/sidebar.php'; ?>
<main class="main">
<header class="topbar">
  <div><h1>Stock Opname</h1><div class="breadcrumb">Beranda / Gudang & Stok / <span>Stock Opname</span></div></div>
</header>
<section class="content">
  <?php if($pesan==='berhasil_opname'): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> Stock opname berhasil disimpan.</div>
  <?php elseif($pesan==='gagal_opname'): ?><div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> Stock opname gagal disimpan.</div>
  <?php elseif($pesan==='data_tidak_valid'): ?><div class="alert alert-error"><i class="fas fa-exclamation-triangle"></i> Data tidak valid.</div>
  <?php elseif($pesan==='barang_tidak_ditemukan'): ?><div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> Barang tidak ditemukan.</div><?php endif; ?>

  <div class="card">
    <div class="card-header"><i class="fas fa-clipboard-check" style="color:var(--primary-blue);margin-right:8px;"></i>Form Stock Opname</div>
    <div class="card-body">
      <form action="proses/simpan_opname.php" method="POST" id="formOpname">
        <div class="form-grid">
          <div class="form-group">
            <label>Tanggal Opname <span class="required">*</span></label>
            <input type="date" name="tanggal" class="form-control" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" min="2015-01-01" required>
            <small class="form-hint">Tidak boleh di masa depan.</small>
          </div>
          <div class="form-group">
            <label>Barang <span class="required">*</span></label>
            <select name="item_id" id="bahanSelect" class="form-control" required>
              <option value="">-- Pilih Barang --</option>
              <?php if(count($bahan_list)>0): foreach($bahan_list as $b): ?>
                <option value="<?= (int)$b['id'] ?>" data-satuan="<?= e($b['satuan']) ?>" data-stok="<?= (float)$b['stok'] ?>">
                  <?= e($b['nama']) ?> (Stok: <?= number_format((float)$b['stok'],0,',','.') ?> <?= e($b['satuan']) ?>)
                </option>
              <?php endforeach; else: ?>
                <option value="" disabled>Belum ada barang di gudang</option>
              <?php endif; ?>
            </select>
            <small class="form-hint">Stok sistem terisi otomatis.</small>
          </div>
          <div class="form-group">
            <label>Stok Sistem</label>
            <input type="text" id="stokSistem" class="form-control" readonly placeholder="Pilih barang dulu...">
            <input type="hidden" name="stok_sistem_value" id="stokSistemValue">
          </div>
          <div class="form-group">
            <label>Stok Fisik <span class="required">*</span></label>
            <input type="number" name="stok_fisik" id="stokFisik" class="form-control" min="0" max="999999" step="0.01" required placeholder="0">
            <small class="form-hint">Hasil hitung fisik di gudang.</small>
          </div>
        </div>
        <div id="selisihBox" class="selisih-box"></div>
        <div class="form-group" style="margin-top:20px;">
          <label>Catatan</label>
          <textarea name="catatan" class="form-control" rows="3" maxlength="500" placeholder="Catatan selisih, kerusakan, dll..."></textarea>
          <small class="form-hint">Maksimal 500 karakter.</small>
        </div>
        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Simpan Opname</button>
      </form>
    </div>
  </div>
</section>
</main>
</div>
<script>
const bahanSel = document.getElementById('bahanSelect');
const stokInput = document.getElementById('stokSistem');
const stokHidden = document.getElementById('stokSistemValue');
bahanSel.addEventListener('change', function(){
  const opt = this.options[this.selectedIndex];
  const satuan = opt.getAttribute('data-satuan') || '';
  const stokData = opt.getAttribute('data-stok');
  if(!this.value){ stokInput.value=''; stokHidden.value=''; updateSelisih(); return; }
  stokInput.value='Memuat...';
  fetch('proses/get_stok.php?item_id='+encodeURIComponent(this.value))
    .then(r=>{ if(!r.ok) throw new Error('net'); return r.json(); })
    .then(d=>{ if(d && d.success){ stokInput.value = parseFloat(d.stok).toLocaleString('id-ID')+' '+satuan; stokHidden.value=d.stok; } else throw new Error('bad'); })
    .catch(()=>{ if(stokData!==null){ stokInput.value=parseFloat(stokData).toLocaleString('id-ID')+' '+satuan; stokHidden.value=stokData; } else { stokInput.value='Error'; stokHidden.value=''; } })
    .finally(updateSelisih);
});
document.getElementById('stokFisik').addEventListener('input', updateSelisih);
function updateSelisih(){
  const s=parseFloat(stokHidden.value), f=parseFloat(document.getElementById('stokFisik').value), box=document.getElementById('selisihBox');
  if(isNaN(s)||isNaN(f)){ box.classList.remove('show'); return; }
  const sel=f-s; box.classList.add('show');
  if(sel>0){ box.className='selisih-box show selisih-positif'; box.innerHTML='<i class="fas fa-arrow-up"></i> Selisih: +'+sel.toLocaleString('id-ID')+' (lebih dari sistem)'; }
  else if(sel<0){ box.className='selisih-box show selisih-negatif'; box.innerHTML='<i class="fas fa-arrow-down"></i> Selisih: '+sel.toLocaleString('id-ID')+' (kurang dari sistem)'; }
  else { box.className='selisih-box show selisih-nol'; box.innerHTML='<i class="fas fa-check"></i> Stok sesuai sistem'; }
}
document.getElementById('formOpname').addEventListener('submit', function(e){
  const f=parseFloat(document.getElementById('stokFisik').value);
  if(isNaN(f)||f<0){ e.preventDefault(); alert('Stok fisik harus angka dan tidak boleh negatif.'); }
});
</script>
</body>
</html>