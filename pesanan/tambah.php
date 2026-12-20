<?php
session_start();

// 1. TAMBAHAN: Proteksi halaman (Pastikan user sudah login)
// Sesuaikan 'user_id' dengan nama session login Anda
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

require_once "../config/database.php";

// ==========================================
// VARIABEL SIDEBAR UNIVERSAL
// ==========================================
$base_path   = '../';
$active_page = 'pesanan';
// ==========================================

$errors = [];

// Nilai default
$nomor_order = "ORD-" . date("Ymd") . "-" . strtoupper(substr(uniqid(), -4)); // Auto-generate
$customer_id = "";
$tanggal = date("Y-m-d");
$deadline = "";
$total = "";
$dp = "";
$status_pembayaran = "belum_lunas";
$status_produksi = "menunggu";

if (isset($_POST['simpan'])) {
    // Sanitasi input
    $nomor_order = trim($_POST['nomor_order'] ?? "");
    $customer_id = (int) ($_POST['customer_id'] ?? 0);
    $tanggal = $_POST['tanggal'] ?? "";
    $deadline = $_POST['deadline'] ?? "";
    $total = trim($_POST['total'] ?? "");
    $dp = trim($_POST['dp'] ?? "");
    $status_pembayaran = $_POST['status_pembayaran'] ?? "belum_lunas";
    $status_produksi = $_POST['status_produksi'] ?? "menunggu";

    // Bersihkan format angka (jika user memasukkan titik/koma)
    $total_clean = str_replace(['.', ','], '', $total);
    $dp_clean = str_replace(['.', ','], '', $dp);

    // 2. VALIDASI MENGGUNAKAN ARRAY (Lebih rapi)
    if ($nomor_order === "") $errors[] = "Nomor pesanan wajib diisi.";
    if ($customer_id < 1) $errors[] = "Pelanggan wajib dipilih.";
    if ($tanggal === "") $errors[] = "Tanggal pesanan wajib diisi.";
    if ($deadline === "") $errors[] = "Deadline wajib diisi.";
    if ($total_clean === "" || !is_numeric($total_clean) || (float)$total_clean < 0) {
        $errors[] = "Total harga harus berupa angka minimal 0.";
    }
    if ($dp_clean === "" || !is_numeric($dp_clean) || (float)$dp_clean < 0) {
        $errors[] = "DP harus berupa angka minimal 0.";
    }
    
    // 3. TAMBAHAN: Validasi logika tanggal
    if ($tanggal !== "" && $deadline !== "" && strtotime($deadline) < strtotime($tanggal)) {
        $errors[] = "Batas waktu (deadline) tidak boleh lebih awal dari tanggal pesanan.";
    }

    if ((float)$dp_clean > (float)$total_clean) {
        $errors[] = "Uang muka (DP) tidak boleh melebihi total harga.";
    }

    $status_pembayaran_valid = ["belum_lunas", "dp", "lunas"];
    $status_produksi_valid = ["menunggu", "proses", "selesai", "dikirim"];

    if (!in_array($status_pembayaran, $status_pembayaran_valid, true)) {
        $errors[] = "Status pembayaran tidak valid.";
    }
    if (!in_array($status_produksi, $status_produksi_valid, true)) {
        $errors[] = "Status produksi tidak valid.";
    }

    // Jika tidak ada error, lanjut ke database
    if (empty($errors)) {
        $cek_pelanggan = mysqli_prepare($conn, "SELECT id FROM customers WHERE id = ?");
        mysqli_stmt_bind_param($cek_pelanggan, "i", $customer_id);
        mysqli_stmt_execute($cek_pelanggan);
        $hasil_pelanggan = mysqli_stmt_get_result($cek_pelanggan);
        $pelanggan_ada = mysqli_num_rows($hasil_pelanggan) > 0;
        mysqli_stmt_close($cek_pelanggan);

        if (!$pelanggan_ada) {
            $errors[] = "Pelanggan yang dipilih tidak ditemukan di database.";
        } else {
            $total_db = (float)$total_clean;
            $dp_db = (float)$dp_clean;

            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO orders (nomor_order, customer_id, tanggal, deadline, total, dp, status_pembayaran, status_produksi)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            );

            if ($stmt) {
                // s=string, i=integer, d=double/float
                mysqli_stmt_bind_param($stmt, "sissddss", $nomor_order, $customer_id, $tanggal, $deadline, $total_db, $dp_db, $status_pembayaran, $status_produksi);

                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    // 4. TAMBAHAN: Flash message sukses bisa ditambahkan di sini via session
                    $_SESSION['success_message'] = "Pesanan berhasil disimpan.";
                    header("Location: index.php");
                    exit;
                } else {
                    if (mysqli_stmt_errno($stmt) == 1062) {
                        $errors[] = "Nomor pesanan sudah digunakan. Silakan gunakan nomor lain.";
                    } else {
                        $errors[] = "Pesanan gagal disimpan. Error DB: " . mysqli_stmt_error($stmt);
                    }
                    mysqli_stmt_close($stmt);
                }
            } else {
                $errors[] = "Formulir pesanan gagal diproses (Prepare statement error).";
            }
        }
    }
}

// 5. PERBAIKAN: Penanganan error query pelanggan agar tidak 'die' kasar
$customers_query = mysqli_query($conn, "SELECT id, kode, nama FROM customers ORDER BY nama ASC");
if (!$customers_query) {
    $errors[] = "Gagal mengambil data pelanggan: " . mysqli_error($conn);
    $customers = []; // Fallback agar loop while tidak error
} else {
    $customers = $customers_query;
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Pesanan | KonveksiKu</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        /* ========================================= */
        /* 1. CSS SIDEBAR UNIVERSAL (STANDAR TIM)    */
        /* ========================================= */
        * { box-sizing: border-box; margin: 0; padding: 0; }
        :root {
            --sidebar-bg: #1E293B; --sidebar-active: #3B82F6;
            --primary-blue: #2563EB; --main-bg: #F8FAFC;
            --text-dark: #1E293B; --text-light: #94A3B8;
            --white: #FFFFFF; --border-color: #E2E8F0;
        }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: var(--main-bg); color: var(--text-dark); }
        a { text-decoration: none; }
        .app { display: flex; min-height: 100vh; }
        
        .sidebar { width: 250px; min-width: 250px; background: var(--sidebar-bg); color: var(--white); display: flex; flex-direction: column; padding: 25px 16px 18px; }
        .logo { display: flex; align-items: center; gap: 10px; padding: 0 12px; margin-bottom: 38px; font-size: 23px; font-weight: 800; color: var(--white); }
        .logo i { color: var(--primary-blue); font-size: 25px; }
        .logo span { color: #60A5FA; }
        .nav-title { color: var(--text-light); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 1.2px; padding: 0 13px; margin-bottom: 12px; }
        .nav-link { display: flex; align-items: center; gap: 12px; padding: 13px 14px; margin-bottom: 7px; color: #CBD5E1; font-size: 14px; font-weight: 500; border-radius: 9px; transition: .2s; }
        .nav-link i { width: 20px; text-align: center; font-size: 16px; }
        .nav-link:hover { background: #334155; color: var(--white); }
        .nav-link.active { background: var(--sidebar-active); color: var(--white); box-shadow: 0 4px 12px rgba(59, 130, 246, .2); }
        .sidebar-footer { display: flex; align-items: center; gap: 11px; border-top: 1px solid #334155; padding: 20px 8px 0; margin-top: auto; }
        .avatar { width: 42px; height: 42px; min-width: 42px; border-radius: 50%; background: var(--primary-blue); color: var(--white); display: flex; align-items: center; justify-content: center; font-size: 14px; font-weight: 800; flex-shrink: 0; }
        .user-info { min-width: 0; }
        .user-name { font-size: 12px; font-weight: 700; color: var(--white); line-height: 1.5; overflow-wrap: anywhere; }
        .user-role { font-size: 11px; color: var(--text-light); margin-top: 3px; }

        /* ========================================= */
        /* 2. CSS KONTEN ASLI ANDA                   */
        /* ========================================= */
        .main { flex: 1; min-width: 0; }
        .topbar { background: white; min-height: 85px; padding: 20px 30px; display: flex; justify-content: space-between; align-items: center; gap: 15px; border-bottom: 1px solid var(--border-color); }
        .topbar h1 { color: var(--text-dark); font-size: 22px; margin-bottom: 7px; }
        .breadcrumb { font-size: 12px; color: var(--text-light); }
        .breadcrumb span { color: var(--primary-blue); }
        .topbar-label { color: var(--primary-blue); background: #DBEAFE; padding: 10px 14px; border-radius: 9px; font-size: 12px; white-space: nowrap; }
        .content { padding: 30px; }
        .page-heading { margin-bottom: 22px; }
        .page-heading h2 { color: var(--text-dark); font-size: 22px; margin-bottom: 8px; }
        .page-heading p { color: var(--text-light); font-size: 13px; line-height: 1.6; }
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; padding: 11px 15px; border: none; border-radius: 8px; text-decoration: none; font-size: 13px; font-weight: bold; cursor: pointer; transition: 0.2s; }
        .btn-primary { background: var(--primary-blue); color: white; }
        .btn-primary:hover { background: #1D4ED8; }
        .btn-secondary { background: #E2E8F0; color: #475569; }
        .btn-secondary:hover { background: #CBD5E1; }
        .form-panel { background: #FFFFFF; padding: 25px; border: 1px solid var(--border-color); border-radius: 13px; box-shadow: 0 3px 12px rgba(15, 23, 42, 0.04); max-width: 850px; }
        .form-heading { margin-bottom: 25px; padding-bottom: 20px; border-bottom: 1px solid var(--border-color); }
        .form-heading h3 { color: var(--text-dark); font-size: 18px; margin-bottom: 8px; }
        .form-heading h3 i { color: var(--primary-blue); margin-right: 8px; }
        .form-heading p { color: var(--text-light); font-size: 13px; line-height: 1.6; }
        .form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px; }
        .form-group { min-width: 0; }
        .form-group label { display: block; margin-bottom: 8px; color: #334155; font-size: 13px; font-weight: bold; }
        .form-group input, .form-group select { display: block; width: 100%; padding: 12px 13px; border: 1px solid #CBD5E1; border-radius: 8px; background: white; color: var(--text-dark); font-size: 14px; outline: none; }
        .form-group input:focus, .form-group select:focus { border-color: var(--primary-blue); box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12); }
        .form-footer { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 28px; padding-top: 20px; border-top: 1px solid var(--border-color); }
        
        .error-message { background: #FEF2F2; color: #B91C1C; border: 1px solid #FECACA; padding: 13px 15px; border-radius: 8px; margin-bottom: 20px; font-size: 13px; line-height: 1.6; }
        .error-message ul { margin: 8px 0 0 20px; }
        .error-message li { margin-bottom: 4px; }

        .back-area { margin-bottom: 22px; }

        @media (max-width: 850px) {
            .sidebar { width: 210px; min-width: 210px; padding: 20px 10px; }
            .topbar, .content { padding: 20px; }
        }
        @media (max-width: 600px) {
            .app { flex-direction: column; }
            .sidebar { width: 100%; min-width: 0; padding: 18px; }
            .logo { margin-bottom: 20px; }
            .sidebar-footer { margin-top: 18px; }
            .topbar { align-items: flex-start; flex-direction: column; }
            .content { padding: 18px; }
            .form-panel { padding: 18px; }
            .form-grid { grid-template-columns: 1fr; }
            .form-footer { flex-direction: column; }
            .form-footer .btn { width: 100%; }
        }
    </style>
</head>

<body>
<div class="app">

    <!-- INCLUDE SIDEBAR UNIVERSAL -->
    <?php include $base_path . 'includes/sidebar.php'; ?>

    <main class="main">
        <header class="topbar">
            <div>
                <h1>Tambah Pesanan</h1>
                <div class="breadcrumb">
                    Dashboard / Pesanan / <span>Tambah Pesanan</span>
                </div>
            </div>

            <div class="topbar-label">
                <i class="fa-solid fa-circle-check"></i>
                Sistem Konveksi
            </div>
        </header>

        <section class="content">
            <div class="page-heading">
                <h2>Tambah Pesanan</h2>
                <p>Masukkan informasi pesanan baru dari pelanggan.</p>
            </div>

            <div class="back-area">
                <a href="index.php" class="btn btn-secondary">
                    <i class="fa-solid fa-arrow-left"></i>
                    Kembali ke Data Pesanan
                </a>
            </div>

            <div class="form-panel">
                <div class="form-heading">
                    <h3>
                        <i class="fa-solid fa-cart-plus"></i>
                        Formulir Pesanan
                    </h3>
                    <p>Lengkapi informasi pesanan dengan benar.</p>
                </div>

                <!-- 6. PERBAIKAN: Menampilkan multiple errors dalam list -->
                <?php if (!empty($errors)): ?>
                    <div class="error-message">
                        <i class="fa-solid fa-circle-exclamation"></i> Terdapat kesalahan:
                        <ul>
                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST">
                    <div class="form-grid">

                        <div class="form-group">
                            <label for="nomor_order">Nomor Pesanan</label>
                            <input
                                type="text"
                                id="nomor_order"
                                name="nomor_order"
                                placeholder="Contoh: ORD-20231025-A1B2"
                                value="<?= e($nomor_order); ?>"
                                required
                            >
                            <small style="color: var(--text-light); font-size: 11px;">Nomor ini dibuat otomatis, bisa diubah jika perlu.</small>
                        </div>

                        <div class="form-group">
                            <label for="customer_id">Pelanggan</label>
                            <select id="customer_id" name="customer_id" required>
                                <option value="">-- Pilih Pelanggan --</option>
                                <?php if (!empty($customers)): ?>
                                    <?php while ($customer = mysqli_fetch_assoc($customers)): ?>
                                        <option
                                            value="<?= (int)$customer['id']; ?>"
                                            <?= (string)$customer_id === (string)$customer['id'] ? 'selected' : ''; ?>
                                        >
                                            <?= e($customer['kode']); ?> - <?= e($customer['nama']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                <?php endif; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="tanggal">Tanggal Pesanan</label>
                            <input
                                type="date"
                                id="tanggal"
                                name="tanggal"
                                value="<?= e($tanggal); ?>"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="deadline">Batas Waktu Pengerjaan</label>
                            <input
                                type="date"
                                id="deadline"
                                name="deadline"
                                value="<?= e($deadline); ?>"
                                min="<?= e($tanggal); ?>" 
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="total">Total Harga (Rp)</label>
                            <input
                                type="number"
                                id="total"
                                name="total"
                                min="0"
                                step="1"
                                placeholder="Contoh: 1500000"
                                value="<?= e($total); ?>"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="dp">Uang Muka / DP (Rp)</label>
                            <input
                                type="number"
                                id="dp"
                                name="dp"
                                min="0"
                                step="1"
                                placeholder="Contoh: 500000"
                                value="<?= e($dp); ?>"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="status_pembayaran">Status Pembayaran</label>
                            <select id="status_pembayaran" name="status_pembayaran" required>
                                <option value="belum_lunas" <?= $status_pembayaran === 'belum_lunas' ? 'selected' : ''; ?>>Belum Lunas</option>
                                <option value="dp" <?= $status_pembayaran === 'dp' ? 'selected' : ''; ?>>DP</option>
                                <option value="lunas" <?= $status_pembayaran === 'lunas' ? 'selected' : ''; ?>>Lunas</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="status_produksi">Status Produksi</label>
                            <select id="status_produksi" name="status_produksi" required>
                                <option value="menunggu" <?= $status_produksi === 'menunggu' ? 'selected' : ''; ?>>Menunggu</option>
                                <option value="proses" <?= $status_produksi === 'proses' ? 'selected' : ''; ?>>Proses</option>
                                <option value="selesai" <?= $status_produksi === 'selesai' ? 'selected' : ''; ?>>Selesai</option>
                                <option value="dikirim" <?= $status_produksi === 'dikirim' ? 'selected' : ''; ?>>Dikirim</option>
                            </select>
                        </div>

                    </div>

                    <div class="form-footer">
                        <button type="submit" name="simpan" class="btn btn-primary">
                            <i class="fa-solid fa-floppy-disk"></i>
                            Simpan Pesanan
                        </button>

                        <a href="index.php" class="btn btn-secondary">
                            Batal
                        </a>
                    </div>
                </form>
            </div>
        </section>
    </main>
</div>

<!-- Tambahan Script Kecil: Update min date deadline saat tanggal pesanan diubah -->
<script>
    document.getElementById('tanggal').addEventListener('change', function() {
        document.getElementById('deadline').min = this.value;
        if (document.getElementById('deadline').value < this.value) {
            document.getElementById('deadline').value = this.value;
        }
    });
</script>

</body>
</html>