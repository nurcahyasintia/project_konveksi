<?php
session_start();
require_once "../config/database.php";
require_once "../auth/role_check.php";

// Hanya Admin dan Owner yang boleh edit
requireRole(['Admin', 'Owner']);

// ==========================================
// VARIABEL SIDEBAR UNIVERSAL
// ==========================================
$base_path   = '../';
$active_page = 'user'; 
// ==========================================

$id = (int) ($_GET["id"] ?? 0);
if ($id <= 0) {
    header("Location: index.php");
    exit;
}

// Ambil data user saat ini
$stmt = $conn->prepare("SELECT id, nama, email, role_id, status FROM users WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) {
    header("Location: index.php?pesan=tidak_ditemukan");
    exit;
}

// Ambil daftar roles untuk dropdown
$roles = $conn->query("SELECT id, nama_role FROM roles ORDER BY id ASC");

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $nama = trim($_POST["nama"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $role_id = (int) ($_POST["role_id"] ?? 0);
    $status = trim($_POST["status"] ?? "aktif");
    $password_baru = $_POST["password_baru"] ?? "";

    if ($nama === "" || $email === "" || $role_id <= 0) {
        $error = "Nama, Email, dan Role wajib diisi.";
    } elseif (!in_array($status, ["aktif", "nonaktif"], true)) {
        $error = "Status tidak valid.";
    } else {
        // Cek duplikasi email (kecuali untuk user yang sedang diedit ini)
        $cek = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $cek->bind_param("si", $email, $id);
        $cek->execute();
        $email_ada = $cek->get_result()->fetch_assoc();
        $cek->close();

        if ($email_ada) {
            $error = "Email sudah digunakan oleh user lain.";
        } else {
            // Siapkan query update
            if ($password_baru !== "") {
                // Jika password diisi, hash dan update termasuk password
                if (strlen($password_baru) < 6) {
                    $error = "Password minimal 6 karakter.";
                } else {
                    $hash = password_hash($password_baru, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("UPDATE users SET nama=?, email=?, role_id=?, status=?, password_hash=? WHERE id=?");
                    $stmt->bind_param("ssissi", $nama, $email, $role_id, $status, $hash, $id);
                }
            } else {
                // Jika password kosong, JANGAN update password_hash
                $stmt = $conn->prepare("UPDATE users SET nama=?, email=?, role_id=?, status=? WHERE id=?");
                $stmt->bind_param("ssisi", $nama, $email, $role_id, $status, $id);
            }

            if (empty($error) && isset($stmt) && $stmt->execute()) {
                $stmt->close();

                // Audit Log
                $uid = (int) $_SESSION["user_id"];
                $aktivitas = "Mengubah data akun pengguna";
                $referensi = "User ID: " . $id . " (" . $email . ")";
                $log = $conn->prepare("INSERT INTO activity_logs (user_id, aktivitas, referensi, waktu) VALUES (?, ?, ?, NOW())");
                if ($log) {
                    $log->bind_param("iss", $uid, $aktivitas, $referensi);
                    $log->execute();
                    $log->close();
                }

                header("Location: index.php?pesan=berhasil_edit");
                exit;
            } else {
                // Jangan menimpa pesan error yang sudah ada (mis. "Password minimal 6 karakter")
                if ($error === "") {
                    $error = "Gagal menyimpan perubahan.";
                }
                if (isset($stmt)) $stmt->close();
            }
        }
    }

    // Update variabel user dengan input terbaru agar form tidak reset
    $user["nama"] = $nama;
    $user["email"] = $email;
    $user["role_id"] = $role_id;
    $user["status"] = $status;
}

if (!function_exists('e')) {
    function e($val) { return htmlspecialchars((string)($val ?? ""), ENT_QUOTES, "UTF-8"); }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit User - KonveksiKu</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* 1. CSS GLOBAL & SIDEBAR (UNIFIED) */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        :root {
            --sidebar-bg: #1E293B; --sidebar-active: #3B82F6;
            --primary-blue: #2563EB; --main-bg: #F8FAFC;
            --text-dark: #1E293B; --text-light: #94A3B8;
            --white: #FFFFFF; --border-color: #E2E8F0;
            --danger: #ef4444;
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
        
        .main { flex: 1; min-width: 0; }
        .topbar { min-height: 90px; background: var(--white); border-bottom: 1px solid var(--border-color); padding: 20px 32px; display: flex; justify-content: space-between; align-items: center; gap: 15px; }
        .topbar h1 { font-size: 23px; color: var(--text-dark); margin-bottom: 7px; }
        .breadcrumb { color: var(--text-light); font-size: 12px; }
        .breadcrumb span { color: var(--primary-blue); }
        .content { padding: 30px 32px; }

        /* 2. CSS KHUSUS FORM EDIT */
        .form-card { background: var(--white); border: 1px solid var(--border-color); border-radius: 14px; padding: 30px; box-shadow: 0 4px 16px rgba(15, 23, 42, .035); max-width: 700px; }
        .form-card h2 { font-size: 18px; color: var(--text-dark); margin-bottom: 25px; padding-bottom: 15px; border-bottom: 1px solid var(--border-color); }
        .form-group { margin-bottom: 18px; display: flex; flex-direction: column; gap: 6px; }
        .form-group label { font-size: 13px; font-weight: 600; color: var(--text-dark); }
        .form-group input, .form-group select {
            padding: 12px 15px; border: 1px solid var(--border-color); border-radius: 8px;
            font-size: 14px; font-family: inherit; transition: .2s; background: var(--white); width: 100%;
        }
        .form-group input:focus, .form-group select:focus { outline: none; border-color: var(--primary-blue); box-shadow: 0 0 0 3px rgba(37,99,235,.15); }
        .form-hint { font-size: 12px; color: var(--text-light); margin-top: 4px; }
        .alert-error { background: #FEE2E2; border: 1px solid #FECACA; color: #991B1B; border-radius: 9px; padding: 15px; margin-bottom: 20px; font-size: 13px; }
        .form-actions { display: flex; gap: 12px; margin-top: 20px; }
        .btn { display: inline-flex; align-items: center; gap: 8px; padding: 11px 20px; border: none; border-radius: 8px; font-family: inherit; font-size: 13px; font-weight: 700; cursor: pointer; transition: .2s; text-decoration: none; }
        .btn-primary { background: var(--primary-blue); color: var(--white); }
        .btn-primary:hover { background: #1D4ED8; }
        .btn-secondary { background: var(--white); color: var(--text-dark); border: 1px solid var(--border-color); }
        .btn-secondary:hover { background: #F8FAFC; }
        @media (max-width: 650px) { .app { flex-direction: column; } .sidebar { width: 100%; min-width: 0; } }
    </style>
</head>
<body>
<div class="app">
    <?php include '../includes/sidebar.php'; ?>
    <main class="main">
        <header class="topbar">
            <div>
                <h1>Edit Akun Pengguna</h1>
                <div class="breadcrumb">Beranda / Manajemen User / <span>Edit</span></div>
            </div>
        </header>
        <section class="content">
            <?php if ($error !== ""): ?>
                <div class="alert-error"><i class="fa-solid fa-exclamation-circle"></i> <?= e($error) ?></div>
            <?php endif; ?>

            <div class="form-card">
                <h2><i class="fa-solid fa-user-edit" style="color:var(--primary-blue);margin-right:8px"></i> Form Edit Akun</h2>
                <form method="POST">
                    <div class="form-group">
                        <label for="nama">Nama Lengkap</label>
                        <input type="text" id="nama" name="nama" value="<?= e($user["nama"]) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" value="<?= e($user["email"]) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="role_id">Role / Hak Akses</label>
                        <select id="role_id" name="role_id" required>
                            <?php 
                            $roles->data_seek(0);
                            while ($r = $roles->fetch_assoc()): 
                            ?>
                                <option value="<?= (int)$r["id"] ?>" <?= $user["role_id"] == $r["id"] ? "selected" : "" ?>>
                                    <?= e($r["nama_role"]) ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="status">Status</label>
                        <select id="status" name="status" required>
                            <option value="aktif" <?= $user["status"] === "aktif" ? "selected" : "" ?>>Aktif</option>
                            <option value="nonaktif" <?= $user["status"] === "nonaktif" ? "selected" : "" ?>>Nonaktif</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="password_baru">Password Baru</label>
                        <input type="password" id="password_baru" name="password_baru" placeholder="Kosongkan jika tidak ingin mengubah">
                        <div class="form-hint"><i class="fa-solid fa-info-circle"></i> Minimal 6 karakter. Biarkan kosong untuk mempertahankan password lama.</div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> Simpan Perubahan</button>
                        <a href="index.php" class="btn btn-secondary"><i class="fa-solid fa-times"></i> Batal</a>
                    </div>
                </form>
            </div>
        </section>
    </main>
</div>
</body>
</html>