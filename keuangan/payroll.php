<?php
session_start();
require_once "../config/database.php";
require_once "../auth/role_check.php";
requireRole(['Keuangan', 'Admin', 'Owner']);

$base_path   = '../';
$active_page = 'keuangan';
$active_sub  = 'payroll';

if (!function_exists('e')) {
    function e($v) { return htmlspecialchars((string)($v ?? ""), ENT_QUOTES, "UTF-8"); }
}
function formatRupiah($n) { return 'Rp ' . number_format((float)$n, 0, ',', '.'); }
function formatPeriode($p) { // '2026-06' -> 'Juni 2026'
    if (!$p) return '-';
    $ts = strtotime($p . '-01');
    if (!$ts) return $p;
    $bln = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    return $bln[(int)date('n',$ts)] . ' ' . date('Y',$ts);
}
function statusPayrollBadge($s) {
    return $s === 'dibayar' ? ['badge-success','Dibayar'] : ['badge-warning','Belum Dibayar'];
}

// ---- Ambil daftar periode dari DB (BUKAN dropdown statis palsu) ----
$periodeList = [];
$res = $conn->query("SELECT id, periode, status FROM payroll_periods ORDER BY periode DESC");
if ($res) while ($r = $res->fetch_assoc()) $periodeList[] = $r;

// ---- Pilih periode aktif ----
$periodeId = (int)($_GET['periode_id'] ?? 0);
if ($periodeId <= 0 && !empty($periodeList)) $periodeId = (int)$periodeList[0]['id'];
$periodeAktif = null;
foreach ($periodeList as $p) if ((int)$p['id'] === $periodeId) { $periodeAktif = $p; break; }

// ---- Ambil data payroll periode terpilih ----
$rows = [];
$totalKaryawan = 0; $totalGaji = 0; $totalDibayar = 0;
if ($periodeId > 0) {
    $st = $conn->prepare("SELECT pr.id AS payroll_id, e.nama, e.jabatan, e.divisi,
                                 pr.gaji_pokok, pr.tunjangan, pr.lembur, pr.bonus, pr.potongan,
                                 pr.gaji_bersih, pr.status
                          FROM payroll pr
                          JOIN employees e ON pr.employee_id = e.id
                          WHERE pr.period_id = ?
                          ORDER BY e.nama ASC");
    $st->bind_param("i", $periodeId);
    $st->execute();
    $res = $st->get_result();
    while ($r = $res->fetch_assoc()) {
        $rows[] = $r;
        $totalKaryawan++;
        $totalGaji += (float)$r['gaji_bersih'];
        if ($r['status'] === 'dibayar') $totalDibayar++;
    }
}
$periodeLabel = $periodeAktif ? formatPeriode($periodeAktif['periode']) : '-';
$periodeStatus = $periodeAktif ? $periodeAktif['status'] : '-';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Payroll - KonveksiKu</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
:root {
  --sidebar-bg:#1E293B; --sidebar-active:#3B82F6; --primary-blue:#2563EB; --main-bg:#F8FAFC;
  --text-light:#94A3B8; --success:#10b981; --warning:#f59e0b; --danger:#ef4444;
  --gray-50:#f8fafc; --gray-100:#f1f5f9; --gray-200:#e2e8f0; --gray-300:#cbd5e1;
  --gray-400:#94a3b8; --gray-500:#64748b; --gray-700:#334155; --gray-800:#1e293b; --gray-900:#0f172a;
  --radius:14px; --radius-sm:10px; --shadow:0 1px 3px rgba(0,0,0,.08);
}
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'Inter',sans-serif;background:var(--main-bg);color:var(--gray-800);line-height:1.6}
a{text-decoration:none;color:inherit}
.app{display:flex;min-height:100vh}
.sidebar{width:250px;min-width:250px;background:var(--sidebar-bg);color:#fff;display:flex;flex-direction:column;padding:25px 16px 18px}
.logo{display:flex;align-items:center;gap:10px;padding:0 12px;margin-bottom:38px;font-size:23px;font-weight:800}
.logo i{color:var(--primary-blue);font-size:25px}.logo span{color:#60A5FA}
.nav-title{color:var(--text-light);font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1.2px;padding:0 13px;margin-bottom:12px}
.nav-link{display:flex;align-items:center;gap:12px;padding:13px 14px;margin-bottom:7px;color:#CBD5E1;font-size:14px;font-weight:500;border-radius:9px;transition:.2s}
.nav-link i{width:20px;text-align:center;font-size:16px}
.nav-link:hover{background:#334155;color:#fff}
.nav-link.active{background:var(--sidebar-active);color:#fff;box-shadow:0 4px 12px rgba(59,130,246,.2)}
.sidebar-footer{display:flex;align-items:center;gap:11px;border-top:1px solid #334155;padding:20px 8px 0;margin-top:auto}
.avatar{width:42px;height:42px;min-width:42px;border-radius:50%;background:var(--primary-blue);color:#fff;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:800;flex-shrink:0}
.user-name{font-size:12px;font-weight:700;color:#fff}.user-role{font-size:11px;color:var(--text-light);margin-top:3px}
.main{flex:1;min-width:0;display:flex;flex-direction:column}
.topbar{background:#fff;padding:16px 32px;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid var(--gray-200);position:sticky;top:0;z-index:50}
.topbar h1{font-size:20px;font-weight:800;color:var(--gray-900)}
.breadcrumb{font-size:12.5px;color:var(--gray-500)}.breadcrumb span{color:var(--primary-blue)}
.content{padding:28px 32px;flex:1}
.filter-bar{display:flex;gap:10px;align-items:center;margin-bottom:18px;flex-wrap:wrap}
.filter-bar .spacer{flex:1}
.form-select{padding:10px 14px;border:1px solid var(--gray-300);border-radius:var(--radius-sm);font-size:13.5px;font-family:inherit;background:#fff;outline:none;cursor:pointer}
.form-select:focus{border-color:var(--primary-blue);box-shadow:0 0 0 3px #dbeafe}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:10px 18px;border-radius:var(--radius-sm);font-size:13.5px;font-weight:600;border:none;cursor:pointer;transition:.2s;text-decoration:none;font-family:inherit}
.btn-primary{background:var(--primary-blue);color:#fff}.btn-primary:hover{background:#1d4ed8}
.btn-success{background:var(--success);color:#fff}.btn-success:hover{background:#059669}
.btn-outline{background:#fff;color:var(--gray-700);border:1px solid var(--gray-300)}.btn-outline:hover{background:var(--gray-50)}
.btn-sm{padding:6px 12px;font-size:12.5px}
.stats-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:18px;margin-bottom:26px}
.stat-card{background:#fff;border-radius:var(--radius);padding:22px;box-shadow:var(--shadow);border:1px solid var(--gray-200)}
.stat-icon{width:46px;height:46px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:19px;margin-bottom:12px}
.stat-icon.blue{background:#dbeafe;color:var(--primary-blue)}
.stat-icon.green{background:#d1fae5;color:var(--success)}
.stat-icon.orange{background:#fef3c7;color:var(--warning)}
.stat-icon.purple{background:#ede9fe;color:#8b5cf6}
.stat-label{font-size:12.5px;color:var(--gray-500);margin-bottom:4px}
.stat-value{font-size:24px;font-weight:800;color:var(--gray-900);overflow-wrap:anywhere}
.card{background:#fff;border-radius:var(--radius);box-shadow:var(--shadow);border:1px solid var(--gray-200);overflow:hidden}
.card-header{padding:18px 22px;border-bottom:1px solid var(--gray-200);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px}
.card-header h3{font-size:15px;font-weight:700;color:var(--gray-900)}
.table-container{overflow-x:auto}
table{width:100%;border-collapse:collapse}
thead th{text-align:left;padding:12px 16px;font-size:11px;text-transform:uppercase;letter-spacing:.6px;color:var(--gray-500);font-weight:700;border-bottom:1px solid var(--gray-200);background:var(--gray-50);white-space:nowrap}
tbody td{padding:14px 16px;font-size:13px;color:var(--gray-700);border-bottom:1px solid var(--gray-100);white-space:nowrap}
tbody tr:hover{background:var(--gray-50)}tbody tr:last-child td{border-bottom:none}
.badge{display:inline-flex;align-items:center;gap:4px;padding:4px 11px;border-radius:20px;font-size:11.5px;font-weight:700;white-space:nowrap}
.badge-success{background:#d1fae5;color:#065f46}.badge-warning{background:#fef3c7;color:#92400e}
.badge-gray{background:var(--gray-200);color:var(--gray-600)}
.empty-row td{text-align:center;color:var(--gray-400);font-style:italic;padding:24px 16px}
.alert{padding:12px 18px;border-radius:var(--radius-sm);margin-bottom:18px;font-size:13.5px;font-weight:500}
.alert-success{background:#d1fae5;color:#065f46;border:1px solid #a7f3d0}
.alert-error{background:#fee2e2;color:#991b1b;border:1px solid #fecaca}
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:1000;align-items:center;justify-content:center;padding:16px}
.modal-overlay.open{display:flex}
.modal-box{background:#fff;border-radius:var(--radius);width:100%;max-width:560px;box-shadow:0 12px 40px rgba(0,0,0,.25);overflow:hidden}
.modal-head{padding:16px 22px;border-bottom:1px solid var(--gray-200);display:flex;justify-content:space-between;align-items:center}
.modal-head h4{font-size:15px;font-weight:700}
.modal-body{padding:22px}
.modal-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.modal-grid .form-group{display:flex;flex-direction:column}
.modal-grid label{font-size:12.5px;font-weight:600;color:var(--gray-700);margin-bottom:6px}
.modal-grid input{padding:9px 12px;border:1px solid var(--gray-300);border-radius:var(--radius-sm);font-size:13px;font-family:inherit;outline:none}
.modal-grid input:focus{border-color:var(--primary-blue)}
.modal-foot{padding:16px 22px;border-top:1px solid var(--gray-200);display:flex;justify-content:flex-end;gap:10px}
@media(max-width:1200px){.stats-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:650px){.app{flex-direction:column}.sidebar{width:100%;min-width:0}.content{padding:20px 16px}.stats-grid{grid-template-columns:1fr}.modal-grid{grid-template-columns:1fr}}
</style>
</head>
<body>
<div class="app">
  <?php include '../includes/sidebar.php'; ?>
  <main class="main">
    <header class="topbar">
      <div>
        <h1>Payroll</h1>
        <div class="breadcrumb">Beranda / Keuangan / <span>Payroll</span></div>
      </div>
    </header>

    <div class="content">
      <?php if (isset($_GET['msg'])): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= e($_GET['msg']) ?></div><?php endif; ?>
      <?php if (isset($_GET['err'])): ?><div class="alert alert-error"><i class="fas fa-exclamation-triangle"></i> <?= e($_GET['err']) ?></div><?php endif; ?>

      <!-- FILTER PERIODE (form GET nyata) + GENERATE -->
      <form method="GET" action="" class="filter-bar">
        <select name="periode_id" class="form-select" onchange="this.form.submit()">
          <option value="">-- Pilih Periode --</option>
          <?php foreach ($periodeList as $p): ?>
            <option value="<?= (int)$p['id'] ?>" <?= (int)$p['id']===$periodeId?'selected':'' ?>>
              <?= e(formatPeriode($p['periode'])) ?> (<?= e($p['status']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
        <div class="spacer"></div>
        <button type="button" class="btn btn-primary" onclick="document.getElementById('genModal').classList.add('open')">
          <i class="fas fa-play"></i> Generate Payroll
        </button>
      </form>

      <!-- STATISTIK (data nyata) -->
      <div class="stats-grid">
        <div class="stat-card"><div class="stat-icon blue"><i class="fas fa-users"></i></div>
          <div class="stat-label">Karyawan di Periode Ini</div><div class="stat-value"><?= (int)$totalKaryawan ?></div></div>
        <div class="stat-card"><div class="stat-icon green"><i class="fas fa-money-bill"></i></div>
          <div class="stat-label">Total Gaji Bersih</div><div class="stat-value"><?= formatRupiah($totalGaji) ?></div></div>
        <div class="stat-card"><div class="stat-icon orange"><i class="fas fa-check-double"></i></div>
          <div class="stat-label">Sudah Dibayar</div><div class="stat-value"><?= (int)$totalDibayar ?> / <?= (int)$totalKaryawan ?></div></div>
        <div class="stat-card"><div class="stat-icon purple"><i class="fas fa-calendar"></i></div>
          <div class="stat-label">Status Periode</div><div class="stat-value" style="font-size:18px;text-transform:capitalize"><?= e($periodeStatus) ?></div></div>
      </div>

      <!-- RINCIAN PAYROLL -->
      <div class="card">
        <div class="card-header"><h3>Rincian Payroll — <?= e($periodeLabel) ?></h3></div>
        <div class="table-container">
          <table>
            <thead><tr>
              <th>Karyawan</th><th>Jabatan</th><th>Divisi</th><th>Pokok</th><th>Tunjangan</th>
              <th>Lembur</th><th>Bonus</th><th>Potongan</th><th>Bersih</th><th>Status</th><th>Aksi</th>
            </tr></thead>
            <tbody>
              <?php if (empty($rows)): ?>
                <tr class="empty-row"><td colspan="11">
                  <?= $periodeId>0 ? 'Belum ada data payroll untuk periode ini. Klik "Generate Payroll" untuk membuat baris gaji karyawan aktif.' : 'Pilih periode terlebih dahulu atau klik "Generate Payroll".' ?>
                </td></tr>
              <?php else: foreach ($rows as $d): [$cls,$lbl]=statusPayrollBadge($d['status']); ?>
                <tr>
                  <td><strong><?= e($d['nama']) ?></strong></td>
                  <td><?= e($d['jabatan'] ?? '-') ?></td>
                  <td><?= e($d['divisi'] ?? '-') ?></td>
                  <td><?= formatRupiah($d['gaji_pokok']) ?></td>
                  <td><?= formatRupiah($d['tunjangan']) ?></td>
                  <td><?= formatRupiah($d['lembur']) ?></td>
                  <td><?= formatRupiah($d['bonus']) ?></td>
                  <td><?= formatRupiah($d['potongan']) ?></td>
                  <td><strong><?= formatRupiah($d['gaji_bersih']) ?></strong></td>
                  <td><span class="badge <?= $cls ?>"><?= $lbl ?></span></td>
                  <td>
                    <button class="btn btn-outline btn-sm" onclick='openEdit(<?= json_encode([
                        "id"=>$d["payroll_id"],"nama"=>$d["nama"],"pokok"=>$d["gaji_pokok"],
                        "tunj"=>$d["tunjangan"],"lembur"=>$d["lembur"],"bonus"=>$d["bonus"],"pot"=>$d["potongan"]
                    ]) ?>)'><i class="fas fa-pencil"></i> Edit</button>
                    <?php if ($d['status']==='belum_dibayar'): ?>
                    <form method="POST" action="proses/payroll_proses.php" style="display:inline" onsubmit="return confirm('Tandai sudah dibayar & catat pengeluaran gaji?')">
                      <input type="hidden" name="action" value="bayar">
                      <input type="hidden" name="payroll_id" value="<?= (int)$d['payroll_id'] ?>">
                      <input type="hidden" name="periode_id" value="<?= (int)$periodeId ?>">
                      <button class="btn btn-success btn-sm"><i class="fas fa-hand-holding-dollar"></i></button>
                    </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </main>
</div>

<!-- MODAL GENERATE -->
<div class="modal-overlay" id="genModal">
  <div class="modal-box">
    <form method="POST" action="proses/payroll_proses.php">
      <div class="modal-head"><h4>Generate Payroll</h4><button type="button" class="btn btn-outline btn-sm" onclick="this.closest('.modal-overlay').classList.remove('open')">✕</button></div>
      <div class="modal-body">
        <input type="hidden" name="action" value="generate">
        <div class="modal-grid">
          <div class="form-group"><label>Periode (format: 2026-11)</label>
            <input type="text" name="periode" value="<?= date('Y-m') ?>" pattern="\d{4}-\d{2}" required></div>
          <div class="form-group"><label>Tanggal Bayar</label>
            <input type="date" name="tanggal_bayar" value="<?= date('Y-m-d') ?>"></div>
        </div>
        <p style="margin-top:14px;font-size:12.5px;color:var(--gray-500)">
          Sistem akan membuat baris gaji (nilai 0) untuk semua <strong>karyawan aktif</strong> yang belum ada di periode ini. Setelah itu, klik <em>Edit</em> untuk mengisi nominal.
        </p>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-outline" onclick="this.closest('.modal-overlay').classList.remove('open')">Batal</button>
        <button type="submit" class="btn btn-primary"><i class="fas fa-play"></i> Generate</button></div>
    </form>
  </div>
</div>

<!-- MODAL EDIT GAJI -->
<div class="modal-overlay" id="editModal">
  <div class="modal-box">
    <form method="POST" action="proses/payroll_proses.php">
      <div class="modal-head"><h4 id="editTitle">Edit Gaji</h4><button type="button" class="btn btn-outline btn-sm" onclick="this.closest('.modal-overlay').classList.remove('open')">✕</button></div>
      <div class="modal-body">
        <input type="hidden" name="action" value="update">
        <input type="hidden" name="payroll_id" id="f_id">
        <input type="hidden" name="periode_id" value="<?= (int)$periodeId ?>">
        <div class="modal-grid">
          <div class="form-group"><label>Gaji Pokok</label><input type="number" name="gaji_pokok" id="f_pokok" min="0" step="1" required></div>
          <div class="form-group"><label>Tunjangan</label><input type="number" name="tunjangan" id="f_tunj" min="0" step="1" required></div>
          <div class="form-group"><label>Lembur</label><input type="number" name="lembur" id="f_lembur" min="0" step="1" required></div>
          <div class="form-group"><label>Bonus</label><input type="number" name="bonus" id="f_bonus" min="0" step="1" required></div>
          <div class="form-group"><label>Potongan</label><input type="number" name="potongan" id="f_pot" min="0" step="1" required></div>
          <div class="form-group"><label>Preview Bersih</label><input type="text" id="f_preview" readonly style="background:var(--gray-50)"></div>
        </div>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-outline" onclick="this.closest('.modal-overlay').classList.remove('open')">Batal</button>
        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button></div>
    </form>
  </div>
</div>

<script>
function openEdit(d){
  document.getElementById('editTitle').textContent = 'Edit Gaji: ' + d.nama;
  f_id.value=d.id; f_pokok.value=d.pokok; f_tunj.value=d.tunj; f_lembur.value=d.lembur; f_bonus.value=d.bonus; f_pot.value=d.pot;
  calc(); editModal.classList.add('open');
}
function calc(){
  const s=(a)=>parseFloat(document.getElementById(a).value)||0;
  const bersih=s('f_pokok')+s('f_tunj')+s('f_lembur')+s('f_bonus')-s('f_pot');
  f_preview.value='Rp '+bersih.toLocaleString('id-ID');
}
['f_pokok','f_tunj','f_lembur','f_bonus','f_pot'].forEach(id=>document.getElementById(id).addEventListener('input',calc));
</script>
</body>
</html>