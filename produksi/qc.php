<?php
require_once '../config/database.php';
require_once '../auth/auth_check.php';
require_once '../auth/role_check.php';
requireRole(['Produksi', 'Admin', 'Owner']);

// ==========================================
// VARIABEL UNTUK SIDEBAR UNIVERSAL
// ==========================================
$base_path   = '../';
$active_page = 'qc';
// ==========================================

// ==========================================
// HELPER: BACA ENUM DARI DATABASE
// ==========================================
function getEnumValues($conn, $table, $column) {
    $col  = $conn->real_escape_string($column);
    $res  = @$conn->query("SHOW COLUMNS FROM `$table` LIKE '$col'");
    if (!$res || $res->num_rows === 0) return null;
    $type = $res->fetch_assoc()['Type'] ?? '';
    if (stripos($type, 'enum') === 0 && preg_match_all("/'([^']*)'/", $type, $m)) {
        return $m[1]; // array of valid enum values
    }
    return null;
}

$step_enum = getEnumValues($conn, 'production_steps', 'status')
             ?? ['belum_mulai', 'sedang_dikerjakan', 'lulus_qc', 'gagal_qc'];

// Cari nilai enum yang berarti "sedang dikerjakan" (untuk daftar Menunggu QC)
$in_progress_status = 'sedang_dikerjakan';
foreach (['sedang_dikerjakan', 'dikerjakan', 'proses', 'berjalan'] as $candidate) {
    if (in_array($candidate, $step_enum, true)) {
        $in_progress_status = $candidate;
        break;
    }
}

// Helper label untuk opsi QC (Lulus / Gagal)
function qcOptionLabel($val) {
    if (preg_match('/(lulus|selesai|ok|pass)/i', $val)) return 'Lulus QC';
    if (preg_match('/(gagal|reject|fail|revisi)/i', $val)) return 'Gagal QC (Revisi)';
    return ucfirst(str_replace('_', ' ', $val));
}

// ==========================================
// PROSES UPDATE HASIL QC
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['qc_step_id'])) {
    $step_id    = (int)($_POST['qc_step_id'] ?? 0);
    $qc_status  = $_POST['qc_status'] ?? '';
    $catatan_qc = trim($_POST['catatan_qc'] ?? '');

    if (!in_array($qc_status, $step_enum, true)) {
        $error = "Status QC tidak valid. Silakan tekan Ctrl+F5 lalu pilih ulang.";
    } else {
        try {
            // 1. Update step
            $stmt = $conn->prepare("UPDATE production_steps SET status = ?, catatan = ? WHERE id = ?");
            $stmt->bind_param("ssi", $qc_status, $catatan_qc, $step_id);
            if (!$stmt->execute()) throw new Exception("Gagal update QC: " . $stmt->error);

            // 2. Ambil job_id
            $stmt_job = $conn->prepare("SELECT job_id FROM production_steps WHERE id = ?");
            $stmt_job->bind_param("i", $step_id);
            $stmt_job->execute();
            $job    = $stmt_job->get_result()->fetch_assoc();
            $job_id = (int)($job['job_id'] ?? 0);

            // 3. Hitung progress
            $q_total = $conn->prepare("SELECT COUNT(*) AS total FROM production_steps WHERE job_id = ?");
            $q_total->bind_param("i", $job_id);
            $q_total->execute();
            $total_steps = (int)$q_total->get_result()->fetch_assoc()['total'];

            $done_values = [];
            foreach (['lulus_qc', 'lulus', 'selesai', 'done'] as $c) {
                if (in_array($c, $step_enum, true)) $done_values[] = $c;
            }
            if (empty($done_values)) $done_values = [end($step_enum)];

            $placeholders = implode(',', array_fill(0, count($done_values), '?'));
            $types = 'i' . str_repeat('s', count($done_values));

            $q_completed = $conn->prepare("SELECT COUNT(*) AS total FROM production_steps WHERE job_id = ? AND status IN ($placeholders)");
            $q_completed->bind_param($types, $job_id, ...$done_values);
            $q_completed->execute();
            $completed_steps = (int)$q_completed->get_result()->fetch_assoc()['total'];

            $progress_percent = ($total_steps > 0) ? round(($completed_steps / $total_steps) * 100) : 0;

            // 4. Update production_jobs
            $job_enum   = getEnumValues($conn, 'production_jobs', 'status') ?? ['pending', 'proses', 'selesai'];
            $job_status = ($progress_percent == 100)
                ? (in_array('selesai', $job_enum, true) ? 'selesai' : $job_enum[0])
                : (in_array('proses',  $job_enum, true) ? 'proses'  : $job_enum[0]);

            $stmt_update_job = $conn->prepare("UPDATE production_jobs SET progress = ?, status = ? WHERE id = ?");
            $stmt_update_job->bind_param("isi", $progress_percent, $job_status, $job_id);
            $stmt_update_job->execute();

            header("Location: qc.php?msg=updated");
            exit;
        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }
}

// ==========================================
// AMBIL DATA UNTUK TAMPILAN
// ==========================================
$query_qc = "SELECT ps.id, ps.nama_tahap, ps.urutan, ps.status, ps.catatan,
                    pj.id AS job_id, pj.target_qty, o.nomor_order, c.nama AS nama_pelanggan
             FROM production_steps ps
             JOIN production_jobs pj ON ps.job_id = pj.id
             JOIN orders o ON pj.order_id = o.id
             LEFT JOIN customers c ON o.customer_id = c.id
             WHERE ps.status = ?
             ORDER BY o.tanggal ASC, ps.urutan ASC";
$stmt_qc = $conn->prepare($query_qc);
$stmt_qc->bind_param("s", $in_progress_status);
$stmt_qc->execute();
$result_qc = $stmt_qc->get_result();

$history_statuses = [];
foreach (['lulus_qc', 'lulus', 'gagal_qc', 'gagal', 'selesai'] as $c) {
    if (in_array($c, $step_enum, true)) $history_statuses[] = $c;
}
if (empty($history_statuses)) $history_statuses = $step_enum;
$history_placeholders = implode(',', array_fill(0, count($history_statuses), '?'));
$history_types = str_repeat('s', count($history_statuses));

$qc_history = "SELECT ps.nama_tahap, ps.catatan, ps.status, o.nomor_order, c.nama AS nama_pelanggan
               FROM production_steps ps
               JOIN production_jobs pj ON ps.job_id = pj.id
               JOIN orders o ON pj.order_id = o.id
               LEFT JOIN customers c ON o.customer_id = c.id
               WHERE ps.status IN ($history_placeholders)
               ORDER BY ps.id DESC LIMIT 10";
$stmt_history = $conn->prepare($qc_history);
$stmt_history->bind_param($history_types, ...$history_statuses);
$stmt_history->execute();
$result_history = $stmt_history->get_result();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quality Control - KonveksiKu</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        :root {
            --sidebar-bg: #1E293B; --sidebar-active: #3B82F6; --primary-blue: #2563EB; --main-bg: #F8FAFC;
            --text-dark: #1E293B; --text-light: #94A3B8; --white: #FFFFFF; --success: #10b981;
            --gray-500: #64748b; --gray-700: #334155; --gray-900: #0f172a;
            --radius: 14px; --shadow: 0 1px 3px rgba(0,0,0,0.08), 0 1px 2px rgba(0,0,0,0.04);
        }
        body { font-family: 'Segoe UI', system-ui, sans-serif; background: var(--main-bg); color: var(--text-dark); }
        a { text-decoration: none; color: inherit; }
        .app { display: flex; min-height: 100vh; }
        .sidebar { width: 250px; min-width: 250px; background: var(--sidebar-bg); color: var(--white); display: flex; flex-direction: column; padding: 25px 16px 18px; }
        .logo { display: flex; align-items: center; gap: 10px; padding: 0 12px; margin-bottom: 38px; font-size: 23px; font-weight: 800; }
        .logo i { color: var(--primary-blue); font-size: 25px; } .logo span { color: #60A5FA; }
        .nav-title { color: var(--text-light); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 1.2px; padding: 0 13px; margin-bottom: 12px; }
        .nav-link { display: flex; align-items: center; gap: 12px; padding: 13px 14px; margin-bottom: 7px; color: #CBD5E1; font-size: 14px; font-weight: 500; border-radius: 9px; transition: .2s; }
        .nav-link i { width: 20px; text-align: center; font-size: 16px; }
        .nav-link:hover { background: #334155; color: var(--white); }
        .nav-link.active { background: var(--sidebar-active); color: var(--white); box-shadow: 0 4px 12px rgba(59,130,246,.2); }
        .sidebar-footer { display: flex; align-items: center; gap: 11px; border-top: 1px solid #334155; padding: 20px 8px 0; margin-top: auto; }
        .avatar { width: 42px; height: 42px; min-width: 42px; border-radius: 50%; background: var(--primary-blue); color: var(--white); display: flex; align-items: center; justify-content: center; font-size: 14px; font-weight: 800; flex-shrink: 0; }
        .user-name { font-size: 12px; font-weight: 700; color: var(--white); } .user-role { font-size: 11px; color: var(--text-light); margin-top: 3px; }
        .main { flex: 1; min-width: 0; padding: 28px 32px; }
        .page-header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 25px; }
        .page-title { font-size: 1.5rem; font-weight: 700; color: var(--gray-900); margin-bottom: 5px; }
        .breadcrumb { font-size: 0.85rem; color: var(--gray-500); margin: 0; }
        .role-badge { background-color: #dbeafe; color: #1e40af; padding: 6px 16px; border-radius: 20px; font-size: 0.85rem; font-weight: 600; }
        .card-custom { background: white; border-radius: var(--radius); box-shadow: var(--shadow); border: 1px solid #e2e8f0; margin-bottom: 20px; }
        .card-header-custom { padding: 20px; border-bottom: 1px solid #e2e8f0; font-weight: 600; font-size: 1.05rem; border-radius: var(--radius) var(--radius) 0 0; }
        @media (max-width: 650px) { .app { flex-direction: column; } .sidebar { width: 100%; min-width: 0; padding: 18px 14px; } .main { padding: 20px 16px; } }
    </style>
</head>
<body>
    <div class="app">
        <?php include '../includes/sidebar.php'; ?>

        <main class="main">
            <div class="page-header">
                <div>
                    <h1 class="page-title">Quality Control (QC)</h1>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="../index.php">Home</a></li>
                            <li class="breadcrumb-item"><a href="index.php">Produksi</a></li>
                            <li class="breadcrumb-item active">QC</li>
                        </ol>
                    </nav>
                </div>
                <div class="role-badge">Produksi</div>
            </div>

            <?php if (isset($error)): ?>
                <div class="alert alert-danger"><i class="fa-solid fa-exclamation-triangle"></i> <?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            <?php if (($_GET['msg'] ?? '') === 'updated'): ?>
                <div class="alert alert-success"><i class="fa-solid fa-check-circle"></i> Hasil QC berhasil disimpan!</div>
            <?php endif; ?>

            <div class="row">
                <div class="col-md-8">
                    <div class="card-custom">
                        <div class="card-header-custom" style="background:#fef3c7;color:#92400e;">
                            <i class="fa-solid fa-clock me-2"></i>Menunggu QC (<?php echo $result_qc->num_rows; ?>)
                        </div>
                        <div class="card-body p-0">
                            <?php if ($result_qc->num_rows > 0): ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="ps-4">No</th>
                                            <th>Order</th>
                                            <th>Tahapan</th>
                                            <th class="pe-4">Aksi QC</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $no = 1; while ($step = $result_qc->fetch_assoc()): ?>
                                        <tr>
                                            <td class="ps-4"><?php echo $no++; ?></td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($step['nomor_order']); ?></strong><br>
                                                <small class="text-muted"><?php echo htmlspecialchars($step['nama_pelanggan'] ?? '-'); ?></small>
                                            </td>
                                            <td>
                                                <span class="badge bg-info text-dark"><?php echo (int)$step['urutan']; ?></span>
                                                <?php echo htmlspecialchars($step['nama_tahap']); ?>
                                            </td>
                                            <td class="pe-4">
                                                <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#qcModal<?php echo (int)$step['id']; ?>">
                                                    <i class="fa-solid fa-check"></i> QC
                                                </button>
                                            </td>
                                        </tr>
                                        <div class="modal fade" id="qcModal<?php echo (int)$step['id']; ?>" tabindex="-1">
                                            <div class="modal-dialog">
                                                <div class="modal-content">
                                                    <form method="POST" action="">
                                                        <div class="modal-header">
                                                            <h5 class="modal-title">QC: <?php echo htmlspecialchars($step['nama_tahap']); ?></h5>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                        </div>
                                                        <div class="modal-body">
                                                            <input type="hidden" name="qc_step_id" value="<?php echo (int)$step['id']; ?>">
                                                            <div class="mb-3">
                                                                <label class="form-label">Hasil QC</label>
                                                                <select name="qc_status" class="form-select" required>
                                                                    <?php
                                                                    // Ambil opsi Lulus/Gagal dari enum asli (cara aman, tanpa end/prev)
                                                                    $qc_options = array_values(array_filter($step_enum, function ($val) {
                                                                        return preg_match('/(lulus|selesai|ok|pass|gagal|reject|fail|revisi)/i', $val);
                                                                    }));
                                                                    if (count($qc_options) < 2) {
                                                                        $qc_options = array_slice($step_enum, -2); // fallback 2 nilai terakhir
                                                                    }
                                                                    if (count($qc_options) < 1) {
                                                                        $qc_options = $step_enum; // safety terakhir
                                                                    }
                                                                    foreach ($qc_options as $opt): ?>
                                                                        <option value="<?php echo htmlspecialchars($opt); ?>">
                                                                            <?php echo qcOptionLabel($opt); ?>
                                                                        </option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                            </div>
                                                            <div class="mb-3">
                                                                <label class="form-label">Catatan QC</label>
                                                                <textarea name="catatan_qc" class="form-control" rows="3"><?php echo htmlspecialchars($step['catatan'] ?? ''); ?></textarea>
                                                            </div>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                                                            <button type="submit" class="btn btn-primary">Simpan Hasil QC</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php else: ?>
                                <div class="text-center py-5 text-muted">
                                    <i class="fa-solid fa-check-circle display-6 text-success d-block mb-2"></i>
                                    Tidak ada tahapan yang menunggu QC
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="card-custom">
                        <div class="card-header-custom" style="background:var(--success);color:white;">
                            <i class="fa-solid fa-clock-rotate-left me-2"></i>Riwayat QC Terbaru
                        </div>
                        <div class="card-body p-0">
                            <?php if ($result_history->num_rows > 0): ?>
                            <div class="list-group list-group-flush">
                                <?php while ($hist = $result_history->fetch_assoc()): ?>
                                <div class="list-group-item">
                                    <div class="d-flex w-100 justify-content-between">
                                        <h6 class="mb-1"><?php echo htmlspecialchars($hist['nama_tahap']); ?></h6>
                                        <span class="badge bg-<?php echo preg_match('/lulus|selesai|ok|pass/i', $hist['status']) ? 'success' : 'danger'; ?>">
                                            <?php echo preg_match('/lulus|selesai|ok|pass/i', $hist['status']) ? 'Lulus' : 'Gagal'; ?>
                                        </span>
                                    </div>
                                    <p class="mb-1 small text-muted"><?php echo htmlspecialchars($hist['nomor_order']); ?></p>
                                    <small class="text-muted"><?php echo htmlspecialchars($hist['catatan'] ?? '-'); ?></small>
                                </div>
                                <?php endwhile; ?>
                            </div>
                            <?php else: ?>
                                <div class="text-center py-4 text-muted">Belum ada riwayat QC</div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php if (isset($conn)) $conn->close(); ?>