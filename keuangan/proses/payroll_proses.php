<?php
session_start();
require_once '../../config/database.php';
require_once '../../auth/role_check.php';

requireRole(['Keuangan', 'Admin', 'Owner']);

// ==========================================
// HELPER
// ==========================================
if (!function_exists('formatRupiah')) {
    function formatRupiah($n) { return 'Rp ' . number_format((float)$n, 0, ',', '.'); }
}

$action     = $_POST['action'] ?? '';
$periode_id = (int)($_POST['periode_id'] ?? 0);
$user_id    = (int)($_SESSION['user_id'] ?? 0);

// Jika session hilang, paksa login (jangan fallback ke 1!)
if ($user_id <= 0) {
    header("Location: ../../auth/login.php");
    exit;
}

// Helper redirect (pakai ?pesan= konsisten dengan modul lain)
function backToPayroll(array $params = []) {
    $qs = http_build_query($params);
    header("Location: ../payroll.php" . ($qs ? "?$qs" : ""));
    exit;
}

// Helper audit log (activity_logs MEMANG punya user_id → di sini baru boleh)
function catatLog($conn, $user_id, $aktivitas, $referensi) {
    $log = $conn->prepare("INSERT INTO activity_logs (user_id, aktivitas, referensi, waktu) VALUES (?, ?, ?, NOW())");
    if ($log) { $log->bind_param("iss", $user_id, $aktivitas, $referensi); $log->execute(); $log->close(); }
}

// ==========================================
// ACTION: GENERATE
// ==========================================
if ($action === 'generate') {
    $periode       = trim($_POST['periode'] ?? '');
    $tanggal_bayar = trim($_POST['tanggal_bayar'] ?? date('Y-m-d'));

    if (!preg_match('/^\d{4}-\d{2}$/', $periode)) {
        backToPayroll(['pesan' => 'data_tidak_valid']);
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_bayar) || $tanggal_bayar < '2015-01-01') {
        backToPayroll(['pesan' => 'data_tidak_valid']);
    }

    $conn->begin_transaction();
    try {
        // 1. Cari atau buat periode (DI DALAM transaction)
        $st = $conn->prepare("SELECT id FROM payroll_periods WHERE periode = ?");
        $st->bind_param("s", $periode);
        $st->execute();
        $found = $st->get_result()->fetch_assoc();
        $st->close();

        if ($found) {
            $pid = (int)$found['id'];
        } else {
            $ins = $conn->prepare("INSERT INTO payroll_periods (periode, tanggal_bayar, status) VALUES (?, ?, 'diproses')");
            $ins->bind_param("ss", $periode, $tanggal_bayar);
            if (!$ins->execute()) throw new Exception("Gagal buat periode: ".$ins->error);
            $pid = (int)$conn->insert_id;
            $ins->close();
        }

        // 2. Insert baris payroll untuk karyawan aktif yang belum ada di periode ini
        $qEmp = $conn->query("SELECT id FROM employees WHERE status = 'aktif'");
        $inserted = 0;

        $chk = $conn->prepare("SELECT id FROM payroll WHERE period_id = ? AND employee_id = ?");
        $ins = $conn->prepare("INSERT INTO payroll (period_id, employee_id, gaji_pokok, tunjangan, lembur, bonus, potongan, gaji_bersih, status) VALUES (?, ?, 0,0,0,0,0,0,'belum_dibayar')");

        while ($e = $qEmp->fetch_assoc()) {
            $eid = (int)$e['id'];
            $chk->bind_param("ii", $pid, $eid);
            $chk->execute();
            if ($chk->get_result()->num_rows === 0) {
                $ins->bind_param("ii", $pid, $eid);
                $ins->execute();
                $inserted++;
            }
        }
        $chk->close(); $ins->close();

        $conn->commit();

        catatLog($conn, $user_id, "Generate payroll periode $periode", "$inserted karyawan ditambahkan (Periode ID: $pid)");

        backToPayroll(['periode_id' => $pid, 'pesan' => 'berhasil_generate', 'jumlah' => $inserted]);
    } catch (Throwable $ex) {
        $conn->rollback();
        error_log("Payroll generate: ".$ex->getMessage());
        backToPayroll(['periode_id' => $periode_id, 'pesan' => 'gagal']);
    }

// ==========================================
// ACTION: UPDATE (edit gaji per karyawan)
// ==========================================
} elseif ($action === 'update') {
    $payroll_id = (int)($_POST['payroll_id'] ?? 0);
    $pokok = (float)($_POST['gaji_pokok'] ?? 0);
    $tunj  = (float)($_POST['tunjangan']  ?? 0);
    $lemb  = (float)($_POST['lembur']     ?? 0);
    $bon   = (float)($_POST['bonus']      ?? 0);
    $pot   = (float)($_POST['potongan']   ?? 0);

    if ($payroll_id <= 0 || $pokok < 0 || $tunj < 0 || $lemb < 0 || $bon < 0 || $pot < 0) {
        backToPayroll(['periode_id' => $periode_id, 'pesan' => 'data_tidak_valid']);
    }
    if ($pokok > 999999999 || $pot > 999999999) {
        backToPayroll(['periode_id' => $periode_id, 'pesan' => 'data_tidak_valid']);
    }

    $bersih = $pokok + $tunj + $lemb + $bon - $pot;
    if ($bersih < 0) {
        backToPayroll(['periode_id' => $periode_id, 'pesan' => 'potongan_berlebih']);
    }

    // [FIX] Verifikasi payroll ada & BELUM dibayar (jangan edit gaji sudah dibayar)
    $st = $conn->prepare("UPDATE payroll SET gaji_pokok=?, tunjangan=?, lembur=?, bonus=?, potongan=?, gaji_bersih=? WHERE id=? AND status='belum_dibayar'");
    $st->bind_param("ddddddi", $pokok, $tunj, $lemb, $bon, $pot, $bersih, $payroll_id);
    $st->execute();
    $affected = $st->affected_rows;
    $st->close();

    if ($affected === 0) {
        backToPayroll(['periode_id' => $periode_id, 'pesan' => 'sudah_dibayar']);
    }

    catatLog($conn, $user_id, "Memperbarui gaji karyawan", "Payroll ID: $payroll_id (bersih ".formatRupiah($bersih).")");
    backToPayroll(['periode_id' => $periode_id, 'pesan' => 'berhasil_update']);

// ==========================================
// ACTION: BAYAR (tandai dibayar + catat pengeluaran otomatis)
// ==========================================
} elseif ($action === 'bayar') {
    $payroll_id = (int)($_POST['payroll_id'] ?? 0);
    if ($payroll_id <= 0) {
        backToPayroll(['periode_id' => $periode_id, 'pesan' => 'data_tidak_valid']);
    }

    // Ambil data gaji + nama karyawan + periode + period_id
    $st = $conn->prepare("
        SELECT p.gaji_bersih, p.period_id, pp.periode, e.nama
        FROM payroll p
        JOIN payroll_periods pp ON p.period_id = pp.id
        JOIN employees e ON p.employee_id = e.id
        WHERE p.id = ?
    ");
    $st->bind_param("i", $payroll_id);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();

    if (!$row) {
        backToPayroll(['periode_id' => $periode_id, 'pesan' => 'data_tidak_ditemukan']);
    }
    $pid = (int)$row['period_id'];

    $conn->begin_transaction();
    try {
        // 1. Update status payroll (hanya jika belum dibayar)
        $up = $conn->prepare("UPDATE payroll SET status='dibayar' WHERE id=? AND status='belum_dibayar'");
        $up->bind_param("i", $payroll_id);
        $up->execute();
        $affected = $up->affected_rows;
        $up->close();

        if ($affected === 0) {
            throw new Exception("sudah_dibayar");
        }

        // 2. [FIX] Catat pengeluaran TANPA user_id (kolom tidak ada di DB).
        //    Info actor disimpan di kolom 'referensi'/'keterangan' yang valid.
        $nominal   = (float)$row['gaji_bersih'];
        $tujuan    = "Gaji {$row['nama']} ({$row['periode']})";
        $tgl       = date('Y-m-d');
        $referensi = "PAYROLL-{$row['periode']}-ID$payroll_id";
        $keterangan = "Dibayar oleh user ID $user_id";

        $ins = $conn->prepare("
            INSERT INTO expense_transactions (tanggal, kategori, tujuan, nominal, referensi, keterangan)
            VALUES (?, 'Pembayaran Gaji', ?, ?, ?, ?)
        ");
        $ins->bind_param("ssdss", $tgl, $tujuan, $nominal, $referensi, $keterangan);
        if (!$ins->execute()) throw new Exception("Gagal catat pengeluaran: ".$ins->error);
        $ins->close();

        $conn->commit();

        catatLog($conn, $user_id, "Membayar gaji karyawan", "Payroll ID: $payroll_id - ".$row['nama']." (".formatRupiah($nominal).")");

        backToPayroll(['periode_id' => $pid, 'pesan' => 'berhasil_bayar', 'nominal' => $nominal]);
    } catch (Throwable $ex) {
        $conn->rollback();
        if ($ex->getMessage() === 'sudah_dibayar') {
            backToPayroll(['periode_id' => $pid, 'pesan' => 'sudah_dibayar']);
        }
        error_log("Payroll bayar: ".$ex->getMessage());
        backToPayroll(['periode_id' => $pid, 'pesan' => 'gagal']);
    }

// ==========================================
// ACTION TIDAK DIKENAL
// ==========================================
} else {
    backToPayroll(['pesan' => 'data_tidak_valid']);
}