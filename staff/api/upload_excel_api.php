<?php
/**
 * Sapphire Aesthetic & Luxury - 1-Click Biometric USB Excel Upload API
 * Endpoint called by the Admin PC 1-Click Sync Tool (sync_tool/sync_usb.ps1)
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/excel_reader.php';

// Only POST allowed
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method Not Allowed. Use POST.']);
    exit;
}

// 1. API Key Authentication
$apiKeyHeader = $_SERVER['HTTP_X_API_KEY'] ?? ($_POST['api_key'] ?? '');
$expectedKey = get_setting('machine_sync_api_key', 'sapphire_secret_sync_key_2026');

if (empty($apiKeyHeader) || $apiKeyHeader !== $expectedKey) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized: Invalid or missing API Key.']);
    exit;
}

// 2. Validate File Upload
if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
    $errCode = $_FILES['excel_file']['error'] ?? 'No file';
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => "Excel file upload failed (Code: {$errCode})"]);
    exit;
}

$file = $_FILES['excel_file'];
$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
if ($ext !== 'xlsx') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid file format. Only .xlsx files exported from the attendance machine are supported.']);
    exit;
}

if (!isset($pdo)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Database connection failed on server.']);
    exit;
}

try {
    // Parse Excel via pure PHP parser
    $parsed = ZkReportReader::parse($file['tmp_name']);
    
    $pdo->beginTransaction();

    // Pre-fetch all employee mapping (machine_user_id -> id)
    $empMap = $pdo->query("SELECT machine_user_id, id, shift_start, grace_period_mins FROM employees")->fetchAll(PDO::FETCH_UNIQUE);

    // Pre-fetch existing attendance logs in this file's date span to prevent duplicates
    $allParsedDates = [];
    foreach ($parsed['employees'] as $empDataTmp) {
        foreach ($empDataTmp['records'] as $dKey => $rTmp) {
            $allParsedDates[] = $dKey;
        }
    }
    $existingMap = [];
    if (!empty($allParsedDates)) {
        $minDate = min($allParsedDates);
        $maxDate = max($allParsedDates);
        $existStmt = $pdo->prepare("
            SELECT employee_id, date, check_in, check_out, status, source, remarks
            FROM attendance_logs
            WHERE date BETWEEN ? AND ?
        ");
        $existStmt->execute([$minDate, $maxDate]);
        foreach ($existStmt->fetchAll() as $er) {
            $existingMap[$er['employee_id'] . '|' . $er['date']] = $er;
        }
    }

    $insertLogStmt = $pdo->prepare("
        INSERT IGNORE INTO attendance_logs 
        (employee_id, machine_user_id, date, check_in, check_out, work_hours, late_minutes, early_leave_minutes, overtime_minutes, status, source, raw_punches)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Machine_Excel', ?)
    ");

    $updateIncompleteStmt = $pdo->prepare("
        UPDATE attendance_logs
        SET check_in = ?, check_out = ?, work_hours = ?, late_minutes = ?, early_leave_minutes = ?,
            overtime_minutes = ?, status = ?, raw_punches = ?
        WHERE employee_id = ? AND date = ?
    ");

    $insertedCount = 0;
    $skippedCount = 0;
    $completedCount = 0;
    $totalLate = 0;

    foreach ($parsed['employees'] as $mId => $empData) {
        // Auto-create employee if not found
        if (!isset($empMap[$mId])) {
            $autoEmpStmt = $pdo->prepare("
                INSERT INTO employees 
                (machine_user_id, emp_no, name, calling_name, department, role, password, status)
                VALUES (?, ?, ?, ?, ?, 'employee', ?, 'active')
            ");
            $empNo = sprintf('EMP%03d', $mId);
            $defPass = password_hash('123456', PASSWORD_DEFAULT);
            $autoEmpStmt->execute([$mId, $empNo, $empData['name'], $empData['name'], $empData['department'], $defPass]);
            $newEmpId = $pdo->lastInsertId();
            $empMap[$mId] = ['id' => $newEmpId, 'shift_start' => '09:00:00', 'grace_period_mins' => 15];

            $pdo->prepare("INSERT IGNORE INTO leave_balances (employee_id, year, annual_total, casual_total, monthly_quota) VALUES (?, ?, 14.0, 7.0, 4.0)")->execute([$newEmpId, $parsed['year']]);
        }

        $empDbId = $empMap[$mId]['id'];

        foreach ($empData['records'] as $dateStr => $rec) {
            $lookupKey = $empDbId . '|' . $rec['date'];

            if (isset($existingMap[$lookupKey])) {
                $existing = $existingMap[$lookupKey];
                $hasNoPunches = empty($existing['check_in']) && empty($existing['check_out']);
                $isEmptyPlaceholder = $hasNoPunches && in_array($existing['status'], ['Half Day', 'Absent'], true);
                $isIncompleteMidDayExcel = ($existing['source'] === 'Machine_Excel')
                    && !empty($existing['check_in'])
                    && empty($existing['check_out'])
                    && !empty($rec['check_out']);

                if ($isEmptyPlaceholder) {
                    $finalStatus = ($existing['status'] === 'Half Day') ? 'Half Day' : $rec['status'];
                    $updateIncompleteStmt->execute([
                        $rec['check_in'],
                        $rec['check_out'],
                        $rec['work_hours'],
                        $rec['late_minutes'],
                        $rec['early_leave_minutes'],
                        $rec['overtime_minutes'],
                        $finalStatus,
                        $rec['raw_punches'],
                        $empDbId,
                        $rec['date']
                    ]);
                    $existingMap[$lookupKey]['check_in'] = $rec['check_in'];
                    $existingMap[$lookupKey]['check_out'] = $rec['check_out'];
                    $existingMap[$lookupKey]['status'] = $finalStatus;
                    $insertedCount++;
                    if ($rec['late_minutes'] > 0) $totalLate++;
                } elseif ($isIncompleteMidDayExcel) {
                    $updateIncompleteStmt->execute([
                        $rec['check_in'],
                        $rec['check_out'],
                        $rec['work_hours'],
                        $rec['late_minutes'],
                        $rec['early_leave_minutes'],
                        $rec['overtime_minutes'],
                        $rec['status'],
                        $rec['raw_punches'],
                        $empDbId,
                        $rec['date']
                    ]);
                    $existingMap[$lookupKey]['check_out'] = $rec['check_out'];
                    $completedCount++;
                } else {
                    $skippedCount++;
                }
                continue;
            }

            $insertLogStmt->execute([
                $empDbId,
                $mId,
                $rec['date'],
                $rec['check_in'],
                $rec['check_out'],
                $rec['work_hours'],
                $rec['late_minutes'],
                $rec['early_leave_minutes'],
                $rec['overtime_minutes'],
                $rec['status'],
                $rec['raw_punches']
            ]);

            if ($insertLogStmt->rowCount() > 0) {
                $existingMap[$lookupKey] = [
                    'employee_id' => $empDbId,
                    'date' => $rec['date'],
                    'check_in' => $rec['check_in'],
                    'check_out' => $rec['check_out'],
                    'status' => $rec['status'],
                    'source' => 'Machine_Excel',
                    'remarks' => null
                ];
                $insertedCount++;
                if ($rec['late_minutes'] > 0) $totalLate++;
            } else {
                $skippedCount++;
            }
        }
    }

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => "Uploaded {$insertedCount} new attendance record(s) from USB Excel (skipped {$skippedCount} existing duplicate(s)).",
        'file_name' => $file['name'],
        'total_employees' => $parsed['total_employees_found'],
        'total_records' => $insertedCount,
        'new_records' => $insertedCount,
        'skipped_duplicates' => $skippedCount,
        'completed_incomplete' => $completedCount,
        'total_late' => $totalLate,
        'date_range' => ($parsed['start_date'] ?? '') . ' to ' . ($parsed['end_date'] ?? '')
    ]);

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => "Processing failed: " . $e->getMessage()
    ]);
}
