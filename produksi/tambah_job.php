<?php
require_once '../config/database.php';
require_once '../auth/auth_check.php';
require_once '../auth/role_check.php';
requireRole(['Produksi', 'Admin', 'Owner']);

// ==========================================
// VARIABEL UNTUK SIDEBAR UNIVERSAL
// ==========================================
$base_path   = '../';
$active_page = 'produksi';
// ==========================================

// ==========================================
// HELPER: DETEKSI NILAI ENUM YANG VALID (ANTI "Data truncated")
// ==========================================
function getEnumValues($conn, $table, $column) {
    $col = $conn->real_escape_string($column);
    $res = @$conn->query("SHOW COLUMNS FROM `$table` LIKE '$col'");
    if (!$res || $res->num_rows === 0) return null;
    $row  = $res->fetch_assoc();
    $type = $row['Type'] ?? '';
    if (stripos($type, 'enum') === 0) {
        if (preg_match_all("/'([^']*)'/", $type, $m)) {
            return $m[1]; // daftar nilai sah
        }
    }
    return null; // bukan enum
}

function pickEnumValue($conn, $table, $column, array $candidates, $fallback = null) {
    $enum = getEnumValues($conn, $table, $column);
    if ($enum === null) {
        return $candidates[0] ?? $fallback; // kolom VARCHAR/TEXT: pakai kandidat pertama
    }
    foreach ($candidates as $c) {
        if (in_array($c, $enum, true)) return $c; // kandidat yang cocok
    }
    return $enum[0]; // tidak ada kandidat cocok -> nilai enum pertama (pasti valid)
}

// ==========================================
// PROSES SIMPAN WORK ORDER
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $order_id   = (int)($_POST['order_id'] ?? 0);
    $target_qty = (int)($_POST['target_qty'] ?? 0);
    $nama_tahap = $_POST['nama_tahap'] ?? '';

    if ($order_id <= 0 || $target_qty <= 0 || trim($nama_tahap) === '') {
        $error = "Data tidak valid. Pilih order, isi target quantity (>0), dan tahapan produksi.";
    } else {
        // Tentukan nilai status yang valid untuk SETIAP tabel
        $job_status   = pickEnumValue($conn, 'production_jobs',   'status',          ['menunggu','pending','belum','proses']);
        $step_status  = pickEnumValue($conn, 'production_steps',  'status',          ['belum','menunggu','pending','belum_dikerjakan']);
        $order_status = pickEnumValue($conn, 'orders',            'status_produksi', ['dalam_produksi','proses','diproses','berjalan','running']);

        try {
            // 1. Buat job utama
            $stmt = $conn->prepare("INSERT INTO production_jobs (order_id, target_qty, status) VALUES (?, ?, ?)");
            $stmt->bind_param("iis", $order_id, $target_qty, $job_status);
            if (!$stmt->execute()) {
                throw new Exception("Gagal simpan work order: " . $stmt->error);
            }
            $job_id = $stmt->insert_id;

            // 2. Pecah tahapan
            $tahapan = explode(',', $nama_tahap);
            $urutan  = 1;
            $stmt2 = $conn->prepare("INSERT INTO production_steps (job_id, nama_tahap, urutan, status) VALUES (?, ?, ?, ?)");
            foreach ($tahapan as $tahap) {
                $tahap = trim($tahap);
                if ($tahap === '') continue;
                $stmt2->bind_param("isis", $job_id, $tahap, $urutan, $step_status);
                $stmt2->execute();
                $urutan++;
            }

            // 3. Update status order (pakai prepared statement, nilai enum valid)
            $up = $conn->prepare("UPDATE orders SET status_produksi = ? WHERE id = ?");
            $up->bind_param("si", $order_status, $order_id);
            $up->execute();

            header("Location: index.php?msg=success");
            exit;

        } catch (Exception $e) {
            $error = "Gagal membuat work order: " . $e->getMessage();
        }
    }
}

// ==========================================
// AMBIL DATA ORDER SIAP PRODUKSI
// ==========================================
$query_orders = "SELECT o.id, o.nomor_order, o.tanggal, o.deadline, c.nama AS nama_pelanggan
                 FROM orders o
                 LEFT JOIN customers c ON o.customer_id = c.id
                 WHERE o.status_produksi IN ('menunggu','pending','diterima','disetujui')
                 ORDER BY o.tanggal ASC";
$result_orders = $conn->query($query_orders);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Work Order - KonveksiKu</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        :root {
            --sidebar-bg: #1E293B; --sidebar-active: #3B82F6;
            --primary-blue: #2563EB; --main-bg: #F8FAFC;
            --text-dark: #1E293B; --text-light: #94A3B8;
            --white: #FFFFFF; --border-color: #E2E8F0;
            --success: #10b981; --warning: #f59e0b; --danger: #ef4444;
            --gray-50: #f8fafc; --gray-100: #f1f5f9; --gray-200: #e2e8f0;
            --gray-300: #cbd5e1; --gray-400: #94a3b8; --gray-500: #64748b;
            --gray-600: #475569; --gray-700: #334155; --gray-800: #1e293b; --gray-900: #0f172a;
            --radius: 14px; --radius-sm: 10px;
            --shadow: 0 1px 3px rgba(0,0,0,0.08), 0 1px 2px rgba(0,0,0,0.04);
        }
        body { font-family: 'Segoe UI', system-ui, sans-serif; background: var(--main-bg); color: var(--text-dark); }
        a { text-decoration: none; color: inherit; }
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
        .main { flex: 1; min-width: 0; padding: 28px 32px; display: flex; flex-direction: column; }
        .page-header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 25px; }
        .page-title { font-size: 1.5rem; font-weight: 700; color: var(--gray-900); margin-bottom: 5px; }
        .breadcrumb { font-size: 0.85rem; color: var(--gray-500); margin: 0; }
        .card-custom { background: white; border-radius: var(--radius); box-shadow: var(--shadow); border: 1px solid var(--gray-200); }
        .btn-custom-secondary { background-color: var(--gray-500); border-color: var(--gray-500); color: white; padding: 8px 16px; border-radius: 6px; display: inline-flex; align-items: center; gap: 8px; text-decoration: none; font-weight: 500; font-size: 0.9rem; }
        .btn-custom-success { background-color: var(--success); border-color: var(--success); color: white; padding: 12px; border-radius: 6px; width: 100%; font-weight: 600; display: flex; justify-content: center; align-items: center; gap: 8px; border: none; cursor: pointer; }
        .btn-custom-success:hover { background-color: #059669; color: white; }
        .form-label { font-weight: 600; color: var(--gray-700); margin-bottom: 8px; display: flex; align-items: center; gap: 8px; }
        @media (max-width: 650px) {
            .app { flex-direction: column; }
            .sidebar { width: 100%; min-width: 0; padding: 18px 14px; }
            .logo { margin-bottom: 20px; }
            .nav-link { margin-bottom: 4px; padding: 11px 12px; }
            .sidebar-footer { margin-top: 15px; }
            .page-header { flex-direction: column; gap: 12px; }
            .main { padding: 20px 16px; }
        }
    </style>
</head>
<body>
    <div class="app">
        <?php include '../includes/sidebar.php'; ?>
        <main class="main">
            <div class="page-header">
                <div>
                    <h1 class="page-title">Buat Work Order Baru</h1>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none text-muted">Home</a></li>
                            <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none text-muted">Produksi</a></li>
                            <li class="breadcrumb-item active">Tambah</li>
                        </ol>
                    </nav>
                </div>
                <a href="index.php" class="btn-custom-secondary"><i class="fa-solid fa-arrow-left"></i> Kembali</a>
            </div>

            <?php if (isset($error)): ?>
                <div class="alert alert-danger"><i class="fa-solid fa-exclamation-triangle"></i> <?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <div class="card-custom">
                <div class="card-body p-4">
                    <form method="POST" action="">
                        <div class="mb-4">
                            <label class="form-label"><i class="fa-solid fa-cart-check text-primary"></i> Pilih Order yang Siap Produksi</label>
                            <?php if ($result_orders && $result_orders->num_rows > 0): ?>
                                <select name="order_id" class="form-select form-select-lg" required>
                                    <option value="">-- Pilih Order --</option>
                                    <?php while ($order = $result_orders->fetch_assoc()): ?>
                                        <option value="<?php echo (int)$order['id']; ?>">
                                            <?php echo htmlspecialchars($order['nomor_order']); ?> -
                                            <?php echo htmlspecialchars($order['nama_pelanggan']); ?>
                                            (Deadline: <?php echo date('d/m/Y', strtotime($order['deadline'])); ?>)
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            <?php else: ?>
                                <div class="alert alert-warning"><i class="fa-solid fa-info-circle"></i> Tidak ada order yang siap produksi saat ini.</div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-4">
                            <label class="form-label"><i class="fa-solid fa-boxes text-primary"></i> Target Quantity (pcs)</label>
                            <input type="number" name="target_qty" class="form-control form-control-lg" placeholder="Masukkan jumlah produksi" required min="1">
                            <small class="text-muted">Jumlah barang yang akan diproduksi</small>
                        </div>

                        <div class="mb-4">
                            <label class="form-label"><i class="fa-solid fa-list-check text-primary"></i> Tahapan Produksi</label>
                            <textarea name="nama_tahap" class="form-control" rows="4" required placeholder="Masukkan tahapan produksi, pisahkan dengan koma. Contoh: Pemotongan, Penjahitan, Finishing, QC"></textarea>
                            <small class="text-muted">Pisahkan setiap tahapan dengan <strong>koma (,)</strong>. Contoh: <code>Pemotongan, Penjahitan, Finishing, Quality Control</code></small>
                        </div>

                        <button type="submit" class="btn-custom-success">
                            <i class="fa-solid fa-check-circle"></i> Buat Work Order
                        </button>
                    </form>
                </div>
            </div>
        </main>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php if (isset($conn)) $conn->close(); ?>