<?php
// ============================================
// SIDEBAR UNIVERSAL - KonveksiKu (v6: persist dropdown + seragam Sistem)
// ============================================
$base_path   = $base_path   ?? '../';
$active_page = $active_page ?? '';

$user_nama = $_SESSION['nama'] ?? 'User Konveksi';
$user_role = $_SESSION['role'] ?? 'Staff';
$inisial   = strtoupper(substr($user_nama, 0, 2));

// Grup KEUANGAN (submenu)
$keuangan_pages = ['keuangan_transaksi', 'payroll'];
$keuangan_open  = in_array($active_page, $keuangan_pages, true);

// Grup MONITORING & LAPORAN (submenu)
$monitoring_pages = ['keuangan_laporan', 'keuangan_notifikasi'];
$monitoring_open  = in_array($active_page, $monitoring_pages, true);

// Grup SISTEM (submenu)
$sistem_pages = ['user', 'audit_log'];
$sistem_open  = in_array($active_page, $sistem_pages, true);
?>

<!-- CSS dropdown (self-contained) -->
<style>
.nav-group { margin-bottom: 7px; }
.nav-group .nav-link { margin-bottom: 0; }

.nav-toggle {
    width: 100%;
    background: none;
    border: none;
    font-family: inherit;
    cursor: pointer;
    text-align: left;
    transition: all 0.2s;
}
.nav-toggle .caret { margin-left: auto; font-size: 12px; transition: transform .25s; }

/* Saat dropdown TERBUKA, tombol jadi BIRU (berlaku untuk SEMUA grup: Keuangan, Monitoring, Sistem) */
.nav-group.open .nav-toggle {
    background: var(--sidebar-active) !important;
    color: #fff !important;
    box-shadow: 0 4px 12px rgba(59, 130, 246, .2);
}
.nav-group.open .nav-toggle .caret { transform: rotate(90deg); }

.nav-sub { list-style: none; margin: 0; padding: 0; max-height: 0; overflow: hidden; transition: max-height .3s ease; }
.nav-group.open .nav-sub { max-height: 320px; }
.nav-sub li { margin: 0; padding: 0; }

.nav-sub a {
    display: flex !important;
    align-items: center !important;
    gap: 10px !important;
    padding: 9px 12px 9px 44px !important;
    margin: 2px 0 !important;
    color: #94A3B8 !important;
    font-size: 13px !important;
    font-weight: 500 !important;
    border-radius: 8px !important;
    transition: .2s !important;
    text-decoration: none !important;
    background: transparent !important;
}
.nav-sub a i { width: 16px !important; text-align: center !important; font-size: 13px !important; flex-shrink: 0 !important; }
.nav-sub a:hover { background: #334155 !important; color: #fff !important; }

/* Ganti blok .nav-sub a.active yang lama dengan ini */
.nav-sub a.active {
    color: #fff !important;
    /* HAPUS background biru penuh agar tidak tertumpuk dengan parent */
    background: transparent !important; 
    /* Gunakan garis kiri biru sebagai penanda halaman aktif */
    box-shadow: inset 3px 0 0 var(--sidebar-active, #3b82f6) !important;
    border-radius: 0 8px 8px 0 !important; /* Sesuaikan radius agar rapi di kiri */
}
</style>

<aside class="sidebar">
    <div class="logo">
        <i class="fa-solid fa-shirt"></i>
        <div>Konveksi<span>Ku</span></div>
    </div>

    <!-- ===== UTAMA ===== -->
    <div class="nav-title">Utama</div>
    <a href="<?= $base_path ?>index.php" class="nav-link <?= $active_page==='dashboard'?'active':'' ?>">
        <i class="fa-solid fa-house"></i> Dashboard
    </a>

    <!-- ===== MASTER & PESANAN ===== -->
    <div class="nav-title">Master &amp; Pesanan</div>
    <a href="<?= $base_path ?>pelanggan/index.php" class="nav-link <?= $active_page==='pelanggan'?'active':'' ?>">
        <i class="fa-solid fa-user-tie"></i> Pelanggan
    </a>
    <a href="<?= $base_path ?>produk/index.php" class="nav-link <?= $active_page==='produk'?'active':'' ?>">
        <i class="fa-solid fa-box"></i> Produk
    </a>
    <a href="<?= $base_path ?>pesanan/index.php" class="nav-link <?= $active_page==='pesanan'?'active':'' ?>">
        <i class="fa-solid fa-clipboard-list"></i> Pesanan
    </a>

    <!-- ===== OPERASIONAL ===== -->
    <div class="nav-title">Operasional</div>
    <a href="<?= $base_path ?>produksi/index.php" class="nav-link <?= $active_page==='produksi'?'active':'' ?>">
        <i class="fa-solid fa-industry"></i> Produksi
        <!-- Tambahkan di dalam grup menu Produksi / Operasional -->
<a href="<?= $base_path ?>produksi/qc.php" class="nav-link <?= $active_page==='qc'?'active':'' ?>">
    <i class="fa-solid fa-magnifying-glass"></i> Quality Control
</a>
    </a>
    <a href="<?= $base_path ?>gudang/index.php" class="nav-link <?= $active_page==='gudang'?'active':'' ?>">
        <i class="fa-solid fa-warehouse"></i> Gudang &amp; Stok
    </a>
    <a href="<?= $base_path ?>Karyawan/index.php" class="nav-link <?= $active_page==='karyawan'?'active':'' ?>">
        <i class="fa-solid fa-users"></i> Karyawan
    </a>
    <a href="<?= $base_path ?>absensi/index.php" class="nav-link <?= $active_page==='absensi'?'active':'' ?>">
        <i class="fa-solid fa-clock"></i> Absensi
    </a>

    <!-- ===== KEUANGAN (dropdown) ===== -->
    <div class="nav-group <?= $keuangan_open?'open':'' ?>" data-key="keuangan">
        <div class="nav-title" style="padding-left:13px;">Keuangan</div>
        <button type="button" class="nav-link nav-toggle <?= $keuangan_open?'active':'' ?>" onclick="toggleNavGroup(this)">
            <i class="fa-solid fa-wallet"></i> Menu Keuangan
            <i class="fa-solid fa-chevron-right caret"></i>
        </button>
        <ul class="nav-sub">
            <li>
                <a href="<?= $base_path ?>keuangan/keuangan.php" class="<?= $active_page==='keuangan_transaksi'?'active':'' ?>">
                    <i class="fa-solid fa-right-left"></i> Transaksi Keuangan
                </a>
            </li>
            <li>
                <a href="<?= $base_path ?>keuangan/payroll.php" class="<?= $active_page==='payroll'?'active':'' ?>">
                    <i class="fa-solid fa-money-check-dollar"></i> Payroll
                </a>
            </li>
        </ul>
    </div>

    <!-- ===== MONITORING & LAPORAN (dropdown) ===== -->
    <div class="nav-group <?= $monitoring_open?'open':'' ?>" data-key="monitoring">
        <div class="nav-title" style="padding-left:13px;">Monitoring &amp; Laporan</div>
        <button type="button" class="nav-link nav-toggle <?= $monitoring_open?'active':'' ?>" onclick="toggleNavGroup(this)">
            <i class="fa-solid fa-chart-line"></i> Menu Monitoring
            <i class="fa-solid fa-chevron-right caret"></i>
        </button>
        <ul class="nav-sub">
            <li>
                <a href="<?= $base_path ?>keuangan/laporan.php" class="<?= $active_page==='keuangan_laporan'?'active':'' ?>">
                    <i class="fa-solid fa-file-invoice-dollar"></i> Laporan
                </a>
            </li>
            <li>
                <a href="<?= $base_path ?>keuangan/notifikasi.php" class="<?= $active_page==='keuangan_notifikasi'?'active':'' ?>">
                    <i class="fa-solid fa-bell"></i> Notifikasi
                </a>
            </li>
        </ul>
    </div>

    <!-- ===== SISTEM (dropdown, markup disamakan dengan Monitoring) ===== -->
    <div class="nav-group <?= $sistem_open?'open':'' ?>" data-key="sistem">
        <div class="nav-title" style="padding-left:13px;">Sistem</div>
        <button type="button" class="nav-link nav-toggle <?= $sistem_open?'active':'' ?>" onclick="toggleNavGroup(this)">
            <i class="fa-solid fa-gear"></i> Menu Sistem
            <i class="fa-solid fa-chevron-right caret"></i>
        </button>
        <ul class="nav-sub">
            <li>
                <a href="<?= $base_path ?>user/index.php" class="<?= $active_page==='user'?'active':'' ?>">
                    <i class="fa-solid fa-user-circle"></i> Profil
                </a>
            </li>
            <li>
                <a href="<?= $base_path ?>audit_log/index.php" class="<?= $active_page==='audit_log'?'active':'' ?>">
                    <i class="fa-solid fa-history"></i> Audit Log
                </a>
            </li>
        </ul>
    </div>

    <div class="sidebar-footer">
        <div class="avatar"><?= htmlspecialchars($inisial) ?></div>
        <div class="user-info">
            <div class="user-name"><?= htmlspecialchars($user_nama) ?></div>
            <div class="user-role"><?= htmlspecialchars($user_role) ?></div>
        </div>
    </div>
</aside>

<script>
// === Persistensi posisi dropdown: tetap terbuka setelah pindah halaman ===
(function () {
    var KEY = 'sidebar_open_groups';

    function getSaved() {
        try { return JSON.parse(localStorage.getItem(KEY)) || []; }
        catch (e) { return []; }
    }
    function save(arr) {
        try { localStorage.setItem(KEY, JSON.stringify(arr)); } catch (e) {}
    }

    // Saat halaman dimuat: buka grup yang tersimpan di localStorage
    // (grup yang sudah open dari server karena $active_page dibiarkan apa adanya)
    document.addEventListener('DOMContentLoaded', function () {
        var saved = getSaved();
        document.querySelectorAll('.nav-group[data-key]').forEach(function (g) {
            if (saved.indexOf(g.getAttribute('data-key')) !== -1) {
                g.classList.add('open');
            }
        });
    });

    // Toggle manual + simpan state
    window.toggleNavGroup = function (btn) {
        var group = btn.closest('.nav-group');
        group.classList.toggle('open');
        var saved = getSaved();
        var k = group.getAttribute('data-key');
        if (group.classList.contains('open')) {
            if (saved.indexOf(k) === -1) saved.push(k);
        } else {
            saved = saved.filter(function (x) { return x !== k; });
        }
        save(saved);
    };

    // Saat klik link di dalam submenu: pastikan grup parent-nya tercatat "terbuka"
    // supaya setelah reload dropdown tetap di bagian itu (tidak menutup)
    document.querySelectorAll('.nav-sub a').forEach(function (link) {
        link.addEventListener('click', function () {
            var group = link.closest('.nav-group');
            var saved = getSaved();
            var k = group.getAttribute('data-key');
            if (saved.indexOf(k) === -1) saved.push(k);
            save(saved);
        });
    });
})();
</script>