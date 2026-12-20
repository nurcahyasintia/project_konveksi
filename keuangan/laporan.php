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
$active_sub  = 'laporan';
// ==========================================

if (!function_exists('e')) {
    function e($v) { return htmlspecialchars((string)($v ?? ""), ENT_QUOTES, "UTF-8"); }
}
if (!function_exists('formatRupiah')) {
    function formatRupiah($n) { return 'Rp ' . number_format((float)$n, 0, ',', '.'); }
}

// [FIX 1] Array bulan Indonesia manual — ganti strftime() yang deprecated
$BULAN_ID = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
function bulanID($periode) {
    global $BULAN_ID;
    $m = (int)substr($periode, 5, 2);
    $y = substr($periode, 0, 4);
    return ($BULAN_ID[$m] ?? 'Bulan') . ' ' . $y;
}

// [FIX 3] Helper query agregat dengan PREPARED STATEMENT (anti SQL injection)
function aggPrep($conn, $sql, $types = '', $params = [], $default = 0) {
    try {
        if ($types !== '') {
            $stmt = $conn->prepare($sql);
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
        } else {
            $res = $conn->query($sql);
        }
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            $val = array_values($row)[0] ?? null;
            if (isset($stmt)) $stmt->close();
            return $val !== null ? (float)$val : $default;
        }
        if (isset($stmt)) $stmt->close();
    } catch (Throwable $ex) { error_log("[Laporan] " . $ex->getMessage()); return $default; }
    return $default;
}

// [FIX 3] VALIDASI KETAT periode (format YYYY-MM saja) — cegah injection + nama file aman
$periode = $_GET['periode'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $periode)) {
    $periode = date('Y-m');
}
// Pastikan bulan valid (01-12)
$blnCheck = (int)substr($periode, 5, 2);
if ($blnCheck < 1 || $blnCheck > 12) {
    $periode = date('Y-m');
}

$start_date = $periode . '-01';
// Hitung akhir bulan secara manual (aman, tanpa strftime)
$y = (int)substr($periode, 0, 4);
$m = $blnCheck;
$hariTerakhir = (int)date('t', mktime(0, 0, 0, $m + 1, 0, $y));
$end_date = sprintf('%04d-%02d-%02d', $y, $m, $hariTerakhir);

$bulanTahunID = bulanID($periode);

// ==========================================
// 1. QUERY LABA / RUGI (PREPARED STATEMENT)
// ==========================================
$pendapatan  = aggPrep($conn, "SELECT COALESCE(SUM(nominal),0) FROM income_transactions  WHERE tanggal BETWEEN ? AND ?", 'ss', [$start_date, $end_date]);
$pengeluaran = aggPrep($conn, "SELECT COALESCE(SUM(nominal),0) FROM expense_transactions WHERE tanggal BETWEEN ? AND ?", 'ss', [$start_date, $end_date]);
$laba_bersih = $pendapatan - $pengeluaran;

// ==========================================
// 2. STATISTIK OPERASIONAL (PREPARED STATEMENT)
// ==========================================
$stat_order    = (int)aggPrep($conn, "SELECT COUNT(*) FROM orders WHERE tanggal BETWEEN ? AND ?", 'ss', [$start_date, $end_date]);
$stat_produksi = (int)aggPrep($conn, "SELECT COUNT(*) FROM production_jobs WHERE status != 'selesai'");
$stat_stok     = (int)aggPrep($conn, "SELECT COUNT(*) FROM inventory_items");
$stat_karyawan = (int)aggPrep($conn, "SELECT COUNT(*) FROM employees WHERE status = 'aktif'");
$stat_hadir    = (int)aggPrep($conn, "SELECT COUNT(*) FROM attendance WHERE tanggal BETWEEN ? AND ? AND status = 'hadir'", 'ss', [$start_date, $end_date]);

// Deteksi apakah belum ada data sama sekali (untuk tampilkan CTA)
$belumAdaData = ($pendapatan == 0 && $pengeluaran == 0);

// ==========================================
// 3. EXPORT CSV (periode sudah tervalidasi)
// ==========================================
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Laporan_Laba_Rugi_' . $periode . '.csv"');
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // BOM UTF-8 untuk Excel
    fputcsv($output, ['Kategori', 'Keterangan', 'Nominal']);
    fputcsv($output, ['Pendapatan', 'Total Pemasukan ' . $bulanTahunID, $pendapatan]);
    fputcsv($output, ['Pengeluaran', 'Total Pengeluaran ' . $bulanTahunID, $pengeluaran]);
    fputcsv($output, ['Laba/Rugi', ($laba_bersih >= 0 ? 'Untung' : 'Rugi') . ' ' . $bulanTahunID, $laba_bersih]);
    fclose($output);
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Laporan - KonveksiKu</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
:root {
    --sidebar-bg: #1E293B; --sidebar-active: #3B82F6; --primary-blue: #2563EB; --primary-light: #DBEAFE; --primary-dark: #1D4ED8;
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
.topbar-left h1 { font-size: 20px; font-weight: 800; color: var(--gray-900); }
.topbar-left .breadcrumb { font-size: 12.5px; color: var(--gray-500); margin-top: 2px; } .topbar-left .breadcrumb span { color: var(--primary-blue); }
.topbar-right { display: flex; align-items: center; gap: 14px; }
.search-box { display: flex; align-items: center; gap: 8px; background: var(--gray-100); padding: 9px 16px; border-radius: var(--radius-sm); width: 280px; }
.search-box:focus-within { background: #fff; box-shadow: 0 0 0 3px var(--primary-light); }
.search-box i { color: var(--gray-400); font-size: 13px; }
.search-box input { border: none; background: transparent; outline: none; font-size: 13.5px; width: 100%; color: var(--gray-700); font-family: inherit; }
.topbar-icon { width: 40px; height: 40px; border-radius: var(--radius-sm); background: var(--gray-100); display: flex; align-items: center; justify-content: center; color: var(--gray-600); position: relative; }
.content { padding: 28px 32px; flex: 1; }
.filter-bar { display: flex; gap: 10px; align-items: center; margin-bottom: 18px; flex-wrap: wrap; }
.form-select { padding: 10px 14px; border: 1px solid var(--gray-300); border-radius: var(--radius-sm); font-size: 13.5px; font-family: inherit; color: var(--gray-800); background: #fff; outline: none; cursor: pointer; }
.form-select:focus { border-color: var(--primary-blue); box-shadow: 0 0 0 3px var(--primary-light); }
.filter-bar .spacer { flex: 1; }
.card { background: #fff; border-radius: var(--radius); box-shadow: var(--shadow); border: 1px solid var(--gray-200); overflow: hidden; }
.card-header { padding: 18px 22px; border-bottom: 1px solid var(--gray-200); display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; }
.card-header h3 { font-size: 15px; font-weight: 700; color: var(--gray-900); }
.card-body { padding: 22px; }
table { width: 100%; border-collapse: collapse; }
tbody td { padding: 14px 16px; font-size: 13.5px; color: var(--gray-700); border-bottom: 1px solid var(--gray-100); }
.btn { display: inline-flex; align-items: center; gap: 8px; padding: 10px 18px; border-radius: var(--radius-sm); font-size: 13.5px; font-weight: 600; border: none; cursor: pointer; transition: all .2s; text-decoration: none; font-family: inherit; }
.btn-primary { background: var(--primary-blue); color: #fff; } .btn-primary:hover { background: var(--primary-dark); }
.btn-success { background: var(--success); color: #fff; } .btn-success:hover { background: #059669; }
.btn-outline { background: #fff; color: var(--gray-700); border: 1px solid var(--gray-300); } .btn-outline:hover { background: var(--gray-50); }
.btn-sm { padding: 6px 12px; font-size: 12.5px; }
.grid-3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 22px; margin-top: 22px; }
.stat-icon { width: 56px; height: 56px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 22px; margin: 0 auto 12px; }
.stat-icon.blue { background: var(--primary-light); color: var(--primary-blue); }
.stat-icon.green { background: #d1fae5; color: var(--success); }
.stat-icon.orange { background: #fef3c7; color: var(--warning); }
.stat-icon.purple { background: #ede9fe; color: var(--purple); }
.stat-icon.cyan { background: #cffafe; color: var(--info); }
/* CTA kosong */
.empty-cta { background: #fffbeb; border: 1px solid #fde68a; border-radius: var(--radius); padding: 22px; margin-bottom: 22px; display: flex; align-items: center; gap: 16px; flex-wrap: wrap; }
.empty-cta .icon { width: 48px; height: 48px; border-radius: 12px; background: #fef3c7; color: var(--warning); display: flex; align-items: center; justify-content: center; font-size: 22px; flex-shrink: 0; }
.empty-cta .txt { flex: 1; min-width: 220px; }
.empty-cta .txt strong { color: var(--gray-900); font-size: 14.5px; }
.empty-cta .txt p { font-size: 12.5px; color: var(--gray-600); margin-top: 4px; }
@media (max-width: 1200px) { .grid-3 { grid-template-columns: repeat(2, 1fr); } }
@media (max-width: 650px) {
    .app { flex-direction: column; } .sidebar { width: 100%; min-width: 0; }
    .grid-3 { grid-template-columns: 1fr; } .search-box { display: none; } .content { padding: 20px 16px; } .topbar { padding: 14px 16px; }
}
@media print {
    .sidebar, .topbar, .filter-bar, .grid-3, .empty-cta { display: none !important; }
    .main { margin-left: 0; } .content { padding: 0; } body { background: #fff; }
}
</style>
</head>
<body>
<div class="app">
    <?php include '../includes/sidebar.php'; ?>
    <main class="main">
        <header class="topbar">
            <div class="topbar-left">
                <h1>Laporan</h1>
                <div class="breadcrumb">Beranda / Keuangan / <span>Laporan</span></div>
            </div>
            <div class="topbar-right">
                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchInput" placeholder="Cari laporan...">
                </div>
                <a href="<?= $base_path ?>keuangan/notifikasi.php" class="topbar-icon" title="Notifikasi"><i class="fas fa-bell"></i></a>
            </div>
        </header>

        <div class="content">
            <!-- CTA: tampil jika belum ada transaksi keuangan sama sekali -->
            <?php if ($belumAdaData): ?>
            <div class="empty-cta">
                <div class="icon"><i class="fas fa-info-circle"></i></div>
                <div class="txt">
                    <strong>Belum ada transaksi keuangan untuk <?= e($bulanTahunID) ?></strong>
                    <p>Laba/Rugi menampilkan <strong>Rp 0</strong> karena belum ada data pemasukan/pengeluaran yang dicatat. Klik tombol di bawah untuk mulai mencatat.</p>
                </div>
                <a href="tambah_transaksi.php?jenis=pemasukan" class="btn btn-success"><i class="fas fa-arrow-down"></i> Catat Pemasukan</a>
                <a href="tambah_transaksi.php?jenis=pengeluaran" class="btn btn-primary"><i class="fas fa-arrow-up"></i> Catat Pengeluaran</a>
            </div>
            <?php endif; ?>

            <!-- FILTER LAPORAN -->
            <form method="GET" action="" class="filter-bar">
                <select name="periode" class="form-select" onchange="this.form.submit()">
                    <?php
                    for ($i = 0; $i < 6; $i++) {
                        $d = date('Y-m', strtotime("-$i months"));
                        $selected = ($d === $periode) ? 'selected' : '';
                        echo "<option value=\"$d\" $selected>" . e(bulanID($d)) . "</option>";
                    }
                    ?>
                </select>
                <select class="form-select" id="jenisLaporan">
                    <option value="Semua">Semua Laporan</option>
                    <option value="Laba/Rugi">Laporan Laba/Rugi</option>
                    <option value="Order">Laporan Order</option>
                    <option value="Produksi">Laporan Produksi</option>
                    <option value="Stok">Laporan Stok</option>
                    <option value="Payroll">Laporan Payroll</option>
                    <option value="Absensi">Laporan Absensi</option>
                </select>
                <div class="spacer"></div>
                <a href="?periode=<?= e($periode) ?>&export=csv" class="btn btn-outline">
                    <i class="fas fa-file-excel"></i> Excel
                </a>
                <button type="button" class="btn btn-primary" onclick="window.print()">
                    <i class="fas fa-print"></i> Cetak / PDF
                </button>
            </form>

            <!-- LAPORAN LABA RUGI -->
            <div class="card" id="laporanLabaRugi">
                <div class="card-header">
                    <h3>📊 Laporan Laba / Rugi Sederhana — <?= e($bulanTahunID) ?></h3>
                </div>
                <div class="card-body">
                    <table>
                        <tbody>
                            <tr><td><strong>PENDAPATAN</strong></td><td></td><td></td></tr>
                            <tr>
                                <td style="padding-left:32px">Total Pemasukan Transaksi</td><td></td>
                                <td style="text-align:right"><strong><?= formatRupiah($pendapatan) ?></strong></td>
                            </tr>
                            <tr>
                                <td style="padding-left:32px"><strong>Total Pendapatan</strong></td><td></td>
                                <td style="text-align:right"><strong style="color:var(--success)"><?= formatRupiah($pendapatan) ?></strong></td>
                            </tr>
                            <tr><td colspan="3" style="padding:8px 0"><hr style="border:none;border-top:1px dashed var(--gray-300)"></td></tr>
                            <tr><td><strong>BIAYA &amp; PENGELUARAN</strong></td><td></td><td></td></tr>
                            <tr>
                                <td style="padding-left:32px">Total Pengeluaran Transaksi</td><td></td>
                                <td style="text-align:right"><?= formatRupiah($pengeluaran) ?></td>
                            </tr>
                            <tr>
                                <td style="padding-left:32px"><strong>Total Pengeluaran</strong></td><td></td>
                                <td style="text-align:right"><strong style="color:var(--danger)"><?= formatRupiah($pengeluaran) ?></strong></td>
                            </tr>
                            <tr><td colspan="3" style="padding:8px 0"><hr style="border:none;border-top:2px solid var(--gray-300)"></td></tr>
                            <tr style="background:var(--gray-50)">
                                <td><strong>LABA / RUGI BERSIH</strong></td><td></td>
                                <td style="text-align:right">
                                    <strong style="color:<?= $laba_bersih >= 0 ? 'var(--success)' : 'var(--danger)' ?>; font-size:16px">
                                        <?= $laba_bersih >= 0 ? '' : '- ' ?><?= formatRupiah(abs($laba_bersih)) ?>
                                    </strong>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- KARTU STATISTIK OPERASIONAL -->
            <div class="grid-3" id="gridLaporan">
                <div class="card report-card" data-jenis="Order">
                    <div class="card-body" style="text-align:center">
                        <div class="stat-icon green"><i class="fas fa-file-invoice"></i></div>
                        <div style="font-size:14px;font-weight:700;color:var(--gray-800)">Laporan Order</div>
                        <div style="font-size:12px;color:var(--gray-500);margin-bottom:12px"><?= $stat_order ?> order <?= e($bulanTahunID) ?></div>
                        <a href="../pesanan/index.php" class="btn btn-outline btn-sm">Lihat Detail</a>
                    </div>
                </div>
                <div class="card report-card" data-jenis="Produksi">
                    <div class="card-body" style="text-align:center">
                        <div class="stat-icon orange"><i class="fas fa-industry"></i></div>
                        <div style="font-size:14px;font-weight:700;color:var(--gray-800)">Laporan Produksi</div>
                        <div style="font-size:12px;color:var(--gray-500);margin-bottom:12px"><?= $stat_produksi ?> job sedang berjalan</div>
                        <a href="../produksi/index.php" class="btn btn-outline btn-sm">Lihat Detail</a>
                    </div>
                </div>
                <div class="card report-card" data-jenis="Stok">
                    <div class="card-body" style="text-align:center">
                        <div class="stat-icon blue"><i class="fas fa-boxes"></i></div>
                        <div style="font-size:14px;font-weight:700;color:var(--gray-800)">Laporan Stok</div>
                        <div style="font-size:12px;color:var(--gray-500);margin-bottom:12px"><?= $stat_stok ?> item di gudang</div>
                        <a href="../gudang/master-stok.php" class="btn btn-outline btn-sm">Lihat Detail</a>
                    </div>
                </div>
                <div class="card report-card" data-jenis="Payroll">
                    <div class="card-body" style="text-align:center">
                        <div class="stat-icon green"><i class="fas fa-money-bill"></i></div>
                        <div style="font-size:14px;font-weight:700;color:var(--gray-800)">Laporan Payroll</div>
                        <div style="font-size:12px;color:var(--gray-500);margin-bottom:12px"><?= $stat_karyawan ?> karyawan aktif</div>
                        <a href="payroll.php" class="btn btn-outline btn-sm">Lihat Detail</a>
                    </div>
                </div>
                <div class="card report-card" data-jenis="Absensi">
                    <div class="card-body" style="text-align:center">
                        <div class="stat-icon purple"><i class="fas fa-user-check"></i></div>
                        <div style="font-size:14px;font-weight:700;color:var(--gray-800)">Laporan Absensi</div>
                        <div style="font-size:12px;color:var(--gray-500);margin-bottom:12px"><?= $stat_hadir ?> kehadiran <?= e($bulanTahunID) ?></div>
                        <a href="../absensi/index.php" class="btn btn-outline btn-sm">Lihat Detail</a>
                    </div>
                </div>
                <div class="card report-card" data-jenis="Laba/Rugi">
                    <div class="card-body" style="text-align:center">
                        <div class="stat-icon cyan"><i class="fas fa-chart-line"></i></div>
                        <div style="font-size:14px;font-weight:700;color:var(--gray-800)">Laba / Rugi</div>
                        <div style="font-size:12px;color:var(--gray-500);margin-bottom:12px">Laporan keuangan lengkap</div>
                        <button class="btn btn-outline btn-sm" onclick="document.getElementById('laporanLabaRugi').scrollIntoView({behavior:'smooth'})">Lihat Detail</button>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<script>
// [FIX 5] Sinkronkan filter dropdown + pencarian agar tidak saling menimpa
const jenisSelect = document.getElementById('jenisLaporan');
const searchInput = document.getElementById('searchInput');
const laporanLabaRugi = document.getElementById('laporanLabaRugi');

function terapkanFilter() {
    const jenis = jenisSelect.value;
    const kata = searchInput.value.toLowerCase().trim();

    // Kartu laporan
    document.querySelectorAll('.report-card').forEach(function(card) {
        const cocokJenis = (jenis === 'Semua' || card.dataset.jenis === jenis);
        const cocokCari  = (kata === '' || card.textContent.toLowerCase().includes(kata));
        card.style.display = (cocokJenis && cocokCari) ? '' : 'none';
    });

    // Tabel laba/rugi
    const tampilLaba = (jenis === 'Semua' || jenis === 'Laba/Rugi');
    const tampilCari = (kata === '' || laporanLabaRugi.textContent.toLowerCase().includes(kata));
    laporanLabaRugi.style.display = (tampilLaba && tampilCari) ? '' : 'none';
}

jenisSelect.addEventListener('change', terapkanFilter);
searchInput.addEventListener('input', terapkanFilter);
</script>
</body>
</html>