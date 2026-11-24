<?php
session_start();
require_once "../config/database.php";

// Cek login
if (!isset($_SESSION["user_id"])) {
    header("Location: ../auth/login.php");
    exit;
}

// ==========================================
// VARIABEL SIDEBAR UNIVERSAL
// ==========================================
$base_path   = '../';
$active_page = 'karyawan';
// ==========================================

// Fungsi e() HANYA sekali, dengan pengaman agar tidak bentrok
if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
    }
}

$pesan_error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $kode          = trim($_POST["kode"] ?? "");
    $nama          = trim($_POST["nama"] ?? "");
    $jabatan       = trim($_POST["jabatan"] ?? "");
    $divisi        = trim($_POST["divisi"] ?? "");
    $tanggal_masuk = trim($_POST["tanggal_masuk"] ?? "");
    $status        = trim($_POST["status"] ?? "aktif");

    if ($kode === "" || $nama === "" || $jabatan === "" || $divisi === "" || $tanggal_masuk === "") {
        $pesan_error = "Semua kolom wajib diisi.";
    } elseif (!in_array($status, ["aktif", "nonaktif"], true)) {
        // Sesuai enum DB: hanya 'aktif' / 'nonaktif' (huruf kecil)
        $pesan_error = "Status karyawan tidak valid.";
    } else {
        // Cek duplikat kode karyawan
        $cek = $conn->prepare("SELECT id FROM employees WHERE kode = ? LIMIT 1");
        $cek->bind_param("s", $kode);
        $cek->execute();
        $sudahAda = $cek->get_result()->fetch_assoc();
        $cek->close();

        if ($sudahAda) {
            $pesan_error = "Kode karyawan sudah digunakan. Gunakan kode yang berbeda.";
        } else {
            // user_id wajib diisi (NOT NULL di DB) -> pakai ID user yang login
            $user_id = (int)($_SESSION["user_id"] ?? 1);

            $stmt = $conn->prepare(
                "INSERT INTO employees (user_id, kode, nama, jabatan, divisi, tanggal_masuk, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            $stmt->bind_param("issssss", $user_id, $kode, $nama, $jabatan, $divisi, $tanggal_masuk, $status);

            if ($stmt->execute()) {
                $employeeId = $conn->insert_id;
                $stmt->close();

                // Catat aktivitas ke activity_logs
                $userId    = (int) $_SESSION["user_id"];
                $aktivitas = "Menambahkan data karyawan";
                $referensi = "Employee ID: " . $employeeId;

                $log = $conn->prepare(
                    "INSERT INTO activity_logs (user_id, aktivitas, referensi, waktu)
                     VALUES (?, ?, ?, NOW())"
                );
                if ($log) {
                    $log->bind_param("iss", $userId, $aktivitas, $referensi);
                    $log->execute();
                    $log->close();
                }

                header("Location: index.php?pesan=berhasil_tambah");
                exit;
            } else {
                $pesan_error = "Gagal menyimpan data: " . $conn->error;
                $stmt->close();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Karyawan - KonveksiKu</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* 1. CSS GLOBAL & SIDEBAR (SAMA PERSIS ANGGOTA 2) */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        :root {
            --sidebar-bg: #1E293B; --sidebar-active: #3B82F6;
            --primary-blue: #2563EB; --main-bg: #F8FAFC;
            --text-dark: #1E293B; --text-light: #94A3B8;
            --white: #FFFFFF; --border-color: #E2E8F0;
        }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: var(--main-bg); color: var(--text-dark); }
        a { text-decoration: none; }
        .app { display: flex; min-height: 100vh; }
        
        /* Sidebar Styles */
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
        
        /* Main Content */
        .main { flex: 1; min-width: 0; }
        .topbar { min-height: 90px; background: var(--white); border-bottom: 1px solid var(--border-color); padding: 20px 32px; display: flex; justify-content: space-between; align-items: center; gap: 15px; }
        .topbar h1 { font-size: 23px; color: var(--text-dark); margin-bottom: 7px; }
        .breadcrumb { color: var(--text-light); font-size: 12px; }
        .breadcrumb span { color: var(--primary-blue); }
        .content { padding: 30px 32px; }

        /* 2. CSS KHUSUS FORM TAMBAH KARYAWAN */
        .form-card { background: var(--white); border: 1px solid var(--border-color); border-radius: 14px; padding: 30px; box-shadow: 0 4px 16px rgba(15, 23, 42, .035); }
        .form-card h2 { font-size: 18px; color: var(--text-dark); margin-bottom: 25px; padding-bottom: 15px; border-bottom: 1px solid var(--border-color); }
        
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px; }
        .form-group { display: flex; flex-direction: column; gap: 8px; }
        .form-group label { font-size: 13px; font-weight: 600; color: var(--text-dark); }
        .form-group input, .form-group select {
            padding: 12px 15px; border: 1px solid var(--border-color); border-radius: 8px;
            font-size: 14px; font-family: inherit; transition: .2s; background: var(--white);
        }
        .form-group input:focus, .form-group select:focus { outline: none; border-color: var(--primary-blue); box-shadow: 0 0 0 3px rgba(37,99,235,.15); }
        
        .alert-error { background: #FEE2E2; border: 1px solid #FECACA; color: #991B1B; border-radius: 9px; padding: 15px; margin-bottom: 20px; font-size: 13px; }
        
        .form-actions { display: flex; gap: 12px; margin-top: 10px; }
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; padding: 11px 20px; border: none; border-radius: 8px; font-family: inherit; font-size: 13px; font-weight: 700; cursor: pointer; transition: .2s; }
        .btn-primary { background: var(--primary-blue); color: var(--white); }
        .btn-primary:hover { background: #1D4ED8; }
        .btn-secondary { background: var(--white); color: var(--text-dark); border: 1px solid var(--border-color); }
        .btn-secondary:hover { background: #F8FAFC; }

        @media (max-width: 650px) { .app { flex-direction: column; } .sidebar { width: 100%; min-width: 0; } .form-grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="app">
    <?php include '../includes/sidebar.php'; ?>
    
    <main class="main">
        <header class="topbar">
            <div>
                <h1>Tambah Karyawan</h1>
                <div class="breadcrumb">Home / Karyawan / <span>Tambah Karyawan</span></div>
            </div>
        </header>

        <section class="content">
            <?php if ($pesan_error): ?>
                <div class="alert-error"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($pesan_error); ?></div>
            <?php endif; ?>

            <div class="form-card">
                <h2>Form Data Karyawan</h2>
                <form method="POST" action="">
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Kode Karyawan <span style="color:red">*</span></label>
                            <input type="text" name="kode" placeholder="Contoh: EMP-006" required>
                        </div>
                        <div class="form-group">
                            <label>Nama Lengkap <span style="color:red">*</span></label>
                            <input type="text" name="nama" placeholder="Masukkan nama karyawan" required>
                        </div>
                        <div class="form-group">
                            <label>Jabatan <span style="color:red">*</span></label>
                            <input type="text" name="jabatan" placeholder="Contoh: Operator Jahit" required>
                        </div>
                        <div class="form-group">
                            <label>Divisi <span style="color:red">*</span></label>
                            <select name="divisi" required>
                                <option value="">Pilih divisi</option>
                                <option value="Produksi">Produksi</option>
                                <option value="Gudang">Gudang</option>
                                <option value="Keuangan">Keuangan</option>
                                <option value="Admin">Admin</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Tanggal Masuk <span style="color:red">*</span></label>
                            <input type="date" name="tanggal_masuk" value="<?= date('Y-m-d'); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Status Karyawan</label>
                            <select name="status">
                                <option value="aktif">Aktif</option>
                                <option value="nonaktif">Nonaktif</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> Simpan Karyawan</button>
                        <a href="index.php" class="btn btn-secondary"><i class="fa-solid fa-arrow-left"></i> Batal</a>
                    </div>
                </form>
            </div>
        </section>
    </main>
</div>
</body>
</html>