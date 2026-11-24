<?php
session_start();

// ==========================================
// INCLUDE WAJIB (DITAMBAHKAN: auth_check & role_check)
// ==========================================
require_once '../../config/database.php';
require_once '../../auth/auth_check.php';
require_once '../../auth/role_check.php';
// ==========================================

requireRole(['Keuangan', 'Admin', 'Owner']);

// ==========================================
// HELPER
// ==========================================
function formatRupiah($n) {
    return 'Rp ' . number_format((float)$n, 0, ',', '.');
}

$action     = $_POST['action'] ?? '';
$periode_id = (int)($_POST['periode_id'] ?? 0);

// Helper redirect
function backToPayroll(array $params = []) {
    $qs = http_build_query($params);
    header("Location: ../payroll.php" . ($qs ? "?$qs" : ""));
    exit;
}

// ==========================================
// ACTION: GENERATE (buat periode + baris gaji untuk karyawan aktif)
// ==========================================
if ($action === 'generate') {
    $periode       = trim($_POST['periode'] ?? '');
    $tanggal_bayar = $_POST['tanggal_bayar'] ?? date('Y-m-d');

    if (!preg_match('/^\d{4}-\d{2}$/', $periode)) {
        backToPayroll(['err' => 'Format periode harus YYYY-MM (contoh: 2026-11).']);
    }

    // 1. Cari atau buat periode
    $st = $conn->prepare("SELECT id FROM payroll_periods WHERE periode = ?");
    $st->bind_param("s", $periode);
    $st->execute();
    $found = $st->get_result()->fetch_assoc();

    if ($found) {
        $pid = (int)$found['id'];
    } else {
        $ins = $conn->prepare("INSERT INTO payroll_periods (periode, tanggal_bayar, status) VALUES (?, ?, 'diproses')");
        $ins->bind_param("ss", $periode, $tanggal_bayar);
        $ins->execute();
        $pid = (int)$conn->insert_id;
    }

    // 2. Insert baris payroll untuk karyawan aktif yang belum ada di periode ini
    $conn->begin_transaction();
    try {
        $qEmp  = $conn->query("SELECT id FROM employees WHERE status = 'aktif'");
        $inserted = 0;

        $ins = $conn->prepare("INSERT INTO payroll (period_id, employee_id, gaji_pokok, tunjangan, lembur, bonus, potongan, gaji_bersih, status) VALUES (?, ?, 0,0,0,0,0,0,'belum_dibayar')");
        $chk = $conn->prepare("SELECT id FROM payroll WHERE period_id = ? AND employee_id = ?");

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

        $conn->commit();
        backToPayroll([
            'periode_id' => $pid,
            'msg'        => "Generate berhasil: $inserted karyawan ditambahkan ke periode $periode."
        ]);
    } catch (Throwable $ex) {
        $conn->rollback();
        throw $ex;
    }

// ==========================================
// ACTION: UPDATE (edit gaji per karyawan)
// ==========================================
} elseif ($action === 'update') {
    $payroll_id = (int)($_POST['payroll_id'] ?? 0);
    $pokok      = (float)($_POST['gaji_pokok']  ?? 0);
    $tunj       = (float)($_POST['tunjangan']   ?? 0);
    $lemb       = (float)($_POST['lembur']      ?? 0);
    $bon        = (float)($_POST['bonus']       ?? 0);
    $pot        = (float)($_POST['potongan']    ?? 0);

    if ($payroll_id <= 0 || $pokok < 0 || $tunj < 0 || $lemb < 0 || $bon < 0 || $pot < 0) {
        backToPayroll(['periode_id' => $periode_id, 'err' => 'Data gaji tidak valid.']);
    }

    $bersih = $pokok + $tunj + $lemb + $bon - $pot;
    if ($bersih < 0) {
        backToPayroll(['periode_id' => $periode_id, 'err' => 'Potongan melebihi total, gaji bersih negatif.']);
    }

    $st = $conn->prepare("UPDATE payroll SET gaji_pokok=?, tunjangan=?, lembur=?, bonus=?, potongan=?, gaji_bersih=? WHERE id=?");
    $st->bind_param("ddddddi", $pokok, $tunj, $lemb, $bon, $pot, $bersih, $payroll_id);
    $st->execute();

    backToPayroll(['periode_id' => $periode_id, 'msg' => 'Gaji berhasil diperbarui.']);

// ==========================================
// ACTION: BAYAR (tandai dibayar + catat pengeluaran otomatis)
// ==========================================
} elseif ($action === 'bayar') {
    $payroll_id = (int)($_POST['payroll_id'] ?? 0);

    // Ambil data gaji + nama karyawan + periode
    $st = $conn->prepare("
        SELECT p.gaji_bersih, pp.periode, e.nama
        FROM payroll p
        JOIN payroll_periods pp ON p.period_id = pp.id
        JOIN employees e ON p.employee_id = e.id
        WHERE p.id = ?
    ");
    $st->bind_param("i", $payroll_id);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();

    if (!$row) {
        backToPayroll(['periode_id' => $periode_id, 'err' => 'Data payroll tidak ditemukan.']);
    }

    $conn->begin_transaction();
    try {
        // 1. Update status payroll
        $up = $conn->prepare("UPDATE payroll SET status = 'dibayar' WHERE id = ? AND status = 'belum_dibayar'");
        $up->bind_param("i", $payroll_id);
        $up->execute();

        // 2. Catat sebagai pengeluaran di modul Keuangan
        $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? 1;
        $nominal = (float)$row['gaji_bersih'];
        $tujuan  = "Gaji {$row['nama']} ({$row['periode']})";
        $tgl     = date('Y-m-d');

        $ins = $conn->prepare("INSERT INTO expense_transactions (tanggal, kategori, tujuan, nominal, user_id) VALUES (?, 'Pembayaran Gaji', ?, ?, ?)");
        $ins->bind_param("ssdi", $tgl, $tujuan, $nominal, $user_id);
        $ins->execute();

        $conn->commit();
        backToPayroll([
            'periode_id' => $periode_id,
            'msg'        => "Gaji {$row['nama']} (" . formatRupiah($nominal) . ") ditandai DIBAYAR & tercatat sebagai pengeluaran."
        ]);
    } catch (Throwable $ex) {
        $conn->rollback();
        throw $ex;
    }

// ==========================================
// ACTION TIDAK DIKENAL
// ==========================================
} else {
    backToPayroll(['err' => 'Aksi tidak dikenali.']);
}