<?php
/**
 * Sapphire Cosmetic Clinic & Wellness - Admin Payroll & Automated Salary Slips
 * - Pre-seeded with October 2026 reference salary structures for all 8 core staff
 * - Supports 10% Treatment Commissions (Nisali, Sonali), LKR 200/Call (Kishani),
 *   Additional Days, Separate EPF (8% / 12%) & ETF (3%), and Live Attendance No-Pay Calculator
 * - Generates Luxury Branded A4 PDF Pay Slips (Single & Bulk Monthly Pack) + CSV Summary
 */
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/holidays.php';
require_once __DIR__ . '/includes/payroll_helper.php';
require_payroll_access();

$user = current_user();
$pageTitle = 'Payroll & Salary Slips';
$message = '';
$error = '';

// Ensure tables & seed October 2026 profiles/records once
if (isset($pdo)) {
    ensure_payroll_tables($pdo);
    seed_default_payroll_profiles($pdo);
}

// ======================================================
// DEDICATED PAYROLL VAULT LOCK / PASSWORD GATE (LAYER 2)
// ======================================================
$vaultHash = get_payroll_vault_hash();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($pdo)) {
    $vaultAction = $_POST['vault_action'] ?? '';

    if ($vaultAction === 'setup_vault' && empty($vaultHash)) {
        $p1 = trim($_POST['vault_password'] ?? '');
        $p2 = trim($_POST['vault_password_confirm'] ?? '');
        if (strlen($p1) < 4) {
            $error = "Payroll password must be at least 4 characters.";
        } elseif ($p1 !== $p2) {
            $error = "Passwords do not match. Please re-enter.";
        } else {
            $newHash = password_hash($p1, PASSWORD_DEFAULT);
            $sStmt = $pdo->prepare("
                INSERT INTO settings (setting_key, setting_value, description)
                VALUES ('payroll_vault_password_hash', ?, 'Dedicated confidential Payroll Vault password hash')
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
            ");
            $sStmt->execute([$newHash]);
            $vaultHash = $newHash;
            $_SESSION['payroll_vault_unlocked'] = true;
            $_SESSION['payroll_vault_at'] = time();
            $message = "🔒 Dedicated Payroll Vault Password created & unlocked! Only people with both Payroll Permission and this password can view salaries.";
        }
    } elseif ($vaultAction === 'unlock_vault' && !empty($vaultHash)) {
        $pw = trim($_POST['vault_password'] ?? '');
        if (password_verify($pw, $vaultHash)) {
            $_SESSION['payroll_vault_unlocked'] = true;
            $_SESSION['payroll_vault_at'] = time();
            $message = "🔓 Payroll Vault unlocked cleanly.";
        } else {
            $error = "❌ Incorrect Payroll Vault Password. Access denied.";
        }
    } elseif ($vaultAction === 'lock_vault') {
        lock_payroll_vault();
        header('Location: payroll.php?success=' . urlencode('Payroll Vault locked securely.'));
        exit;
    } elseif ($vaultAction === 'change_vault_password' && is_payroll_vault_unlocked()) {
        $curPw = trim($_POST['current_vault_password'] ?? '');
        $newP1 = trim($_POST['new_vault_password'] ?? '');
        $newP2 = trim($_POST['new_vault_password_confirm'] ?? '');
        if (!password_verify($curPw, $vaultHash)) {
            $error = "❌ Current Payroll Password is incorrect.";
        } elseif (strlen($newP1) < 4) {
            $error = "New Payroll Password must be at least 4 characters.";
        } elseif ($newP1 !== $newP2) {
            $error = "New passwords do not match.";
        } else {
            $newHash = password_hash($newP1, PASSWORD_DEFAULT);
            $sStmt = $pdo->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = 'payroll_vault_password_hash'");
            $sStmt->execute([$newHash]);
            $vaultHash = $newHash;
            $message = "✅ Dedicated Payroll Vault Password updated successfully!";
        }
    }
}

// If Vault is NOT unlocked yet, render ONLY the Secure Vault Gate (hide all salaries, CSV & PDF!)
if (!is_payroll_vault_unlocked()) {
    require_once __DIR__ . '/includes/header.php';
    require_once __DIR__ . '/includes/sidebar.php';
    $isFirstSetup = empty($vaultHash);
    ?>
    <div class="max-w-md mx-auto mt-8 sm:mt-14">
        <div class="rounded-3xl bg-slate-900/95 border border-gold-500/40 shadow-2xl overflow-hidden">
            <div class="p-6 bg-gradient-to-br from-slate-950 via-slate-900 to-slate-800 border-b border-gold-500/25 text-center">
                <div class="w-16 h-16 mx-auto rounded-2xl bg-gold-500/15 border border-gold-500/40 text-gold-400 flex items-center justify-center text-2xl mb-3 shadow-lg">
                    <i class="fa-solid <?= $isFirstSetup ? 'fa-shield-halved' : 'fa-vault' ?>"></i>
                </div>
                <span class="inline-block px-3 py-0.5 rounded-full bg-rose-500/15 border border-rose-500/30 text-rose-300 text-[10px] font-bold uppercase tracking-widest mb-2">
                    Confidential • Restricted Payroll Access
                </span>
                <h2 class="font-serif text-xl font-bold text-white">
                    <?= $isFirstSetup ? 'Create Dedicated Payroll Password' : 'Unlock Payroll Vault' ?>
                </h2>
                <p class="text-xs text-slate-400 mt-1.5 leading-relaxed">
                    <?= $isFirstSetup
                        ? 'Set a separate secret password for Payroll & Salary Slips. Even if someone knows your HR portal login, they cannot view salaries without this password.'
                        : 'Enter your dedicated Payroll Vault password to access employee salaries, commissions, and PDF pay slips.' ?>
                </p>
            </div>

            <div class="p-6 space-y-4">
                <?php if ($error): ?>
                    <div class="p-3 rounded-xl bg-rose-500/15 border border-rose-500/30 text-rose-300 text-xs font-medium">
                        <?= htmlspecialchars($error) ?>
                    </div>
                <?php endif; ?>

                <form method="POST" class="space-y-4">
                    <input type="hidden" name="vault_action" value="<?= $isFirstSetup ? 'setup_vault' : 'unlock_vault' ?>">
                    <div>
                        <label class="block text-xs font-semibold text-slate-300 mb-1.5">
                            <?= $isFirstSetup ? 'New Secret Payroll Password / PIN *' : 'Payroll Vault Password *' ?>
                        </label>
                        <input type="password" name="vault_password" required autofocus minlength="4"
                               placeholder="<?= $isFirstSetup ? 'Enter a private password or PIN (min 4 chars)' : 'Enter Payroll Password' ?>"
                               class="w-full px-4 py-3 rounded-xl bg-slate-950 border border-slate-700 text-white text-sm focus:border-gold-500 focus:outline-none">
                    </div>

                    <?php if ($isFirstSetup): ?>
                    <div>
                        <label class="block text-xs font-semibold text-slate-300 mb-1.5">Confirm Payroll Password *</label>
                        <input type="password" name="vault_password_confirm" required minlength="4"
                               placeholder="Re-enter Payroll Password"
                               class="w-full px-4 py-3 rounded-xl bg-slate-950 border border-slate-700 text-white text-sm focus:border-gold-500 focus:outline-none">
                    </div>
                    <?php endif; ?>

                    <button type="submit"
                            class="w-full py-3 rounded-xl bg-gradient-to-r from-amber-500 to-gold-600 hover:from-amber-400 hover:to-gold-500 text-slate-950 font-bold text-xs uppercase tracking-wider shadow-lg transition-all flex items-center justify-center gap-2">
                        <i class="fa-solid <?= $isFirstSetup ? 'fa-key' : 'fa-unlock-keyhole' ?>"></i>
                        <span><?= $isFirstSetup ? 'Set Password & Open Payroll' : 'Unlock Payroll Dashboard' ?></span>
                    </button>
                </form>

                <div class="pt-3 border-t border-slate-800 text-[11px] text-slate-500 flex items-center justify-between">
                    <span><i class="fa-solid fa-clock mr-1 text-gold-500"></i>Auto-locks after 30 mins idle</span>
                    <a href="dashboard.php" class="text-slate-400 hover:text-white font-medium">← Back to Dashboard</a>
                </div>
            </div>
        </div>
    </div>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

// Default month: previous completed month (e.g., in Dec 2026 -> defaults to 2026-11 November 2026)
$defaultMonthStr = date('Y-m', strtotime('first day of last month'));
$monthParam = $_GET['month'] ?? $_POST['month'] ?? $defaultMonthStr;
if (!preg_match('/^\d{4}-\d{2}$/', $monthParam)) {
    $monthParam = $defaultMonthStr;
}
[$payYear, $payMonth] = array_map('intval', explode('-', $monthParam));
$monthLabel = date('F Y', mktime(0, 0, 0, $payMonth, 1, $payYear));
$monthStartStr = sprintf('%04d-%02d-01', $payYear, $payMonth);
$monthEndStr   = date('Y-m-t', strtotime($monthStartStr));
$daysInMonth   = (int)date('t', strtotime($monthStartStr));

// AJAX Endpoint: Live Attendance & No-Pay lookup for a custom date range (e.g. Resignation Pro-Rata)
if (isset($_GET['ajax_att']) && $_GET['ajax_att'] === '1' && isset($pdo)) {
    header('Content-Type: application/json');
    $aEmpId = (int)($_GET['employee_id'] ?? 0);
    $aStart = $_GET['start'] ?? $monthStartStr;
    $aEnd   = $_GET['end'] ?? $monthEndStr;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $aStart)) $aStart = $monthStartStr;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $aEnd))   $aEnd   = $monthEndStr;
    if ($aEnd < $aStart) $aEnd = $aStart;
    $attRange = get_employee_range_attendance_nopay($pdo, $aEmpId, $aStart, $aEnd);
    $selDays  = max(1, (int)round((strtotime($aEnd) - strtotime($aStart)) / 86400) + 1);
    echo json_encode([
        'ok'            => true,
        'start'         => $aStart,
        'end'           => $aEnd,
        'selected_days' => $selDays,
        'month_days'    => $daysInMonth,
        'att'           => $attRange,
    ]);
    exit;
}

// Global No-Pay calculation settings
$nopayBasis   = get_setting('payroll_nopay_basis', 'fixed_gross'); // fixed_gross | basic_only
$nopayDivisor = (int)get_setting('payroll_nopay_divisor', '30');   // 30 | 26
if (!in_array($nopayBasis, ['fixed_gross', 'basic_only'])) $nopayBasis = 'fixed_gross';
if (!in_array($nopayDivisor, [26, 30])) $nopayDivisor = 30;

$showScope = $_GET['scope'] ?? 'payroll'; // payroll (configured staff) | all (all active staff)

// ======================================================
// HANDLE POST ACTIONS
// ======================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($pdo)) {
    $action = $_POST['action'] ?? '';

    // 1. Update global No-Pay formula settings
    if ($action === 'save_nopay_settings') {
        $newBasis = ($_POST['nopay_basis'] ?? 'fixed_gross') === 'basic_only' ? 'basic_only' : 'fixed_gross';
        $newDiv   = ((int)($_POST['nopay_divisor'] ?? 30) === 26) ? 26 : 30;
        try {
            $sStmt = $pdo->prepare("
                INSERT INTO settings (setting_key, setting_value, description)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
            ");
            $sStmt->execute(['payroll_nopay_basis', $newBasis, 'No-Pay base formula']);
            $sStmt->execute(['payroll_nopay_divisor', (string)$newDiv, 'No-Pay days divisor']);
            $nopayBasis = $newBasis;
            $nopayDivisor = $newDiv;
            $message = "✅ No-Pay formula updated to: " . ($newBasis === 'basic_only' ? 'Basic Salary' : 'Fixed Monthly Salary') . " ÷ {$newDiv} days.";
        } catch (Exception $e) {
            $error = "Failed to save No-Pay rule: " . $e->getMessage();
        }
    }

    // 2. Add another active employee to payroll list
    elseif ($action === 'add_staff_profile') {
        $empId = (int)($_POST['employee_id'] ?? 0);
        if ($empId > 0) {
            try {
                $eRow = $pdo->prepare("SELECT name, calling_name FROM employees WHERE id = ?");
                $eRow->execute([$empId]);
                $empInfo = $eRow->fetch();
                if ($empInfo) {
                    $pName = trim($_POST['payslip_name'] ?? '') ?: ($empInfo['name'] ?: $empInfo['calling_name']);
                    $commMode = $_POST['commission_mode'] ?? 'additional_days';
                    $commRate = (float)($_POST['commission_rate'] ?? 0);
                    if ($commMode === 'treatment_10pct' && $commRate <= 0) $commRate = 10.00;
                    if ($commMode === 'call_200' && $commRate <= 0) $commRate = 200.00;

                    $ins = $pdo->prepare("
                        INSERT INTO employee_salary_profiles
                        (employee_id, payslip_name, basic_salary, traveling_allowance, attendance_allowance, other_allowance,
                         commission_mode, commission_rate, epf_employee_enabled, epf_employer_enabled, is_payroll_active)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
                        ON DUPLICATE KEY UPDATE
                         payslip_name = VALUES(payslip_name),
                         basic_salary = VALUES(basic_salary),
                         traveling_allowance = VALUES(traveling_allowance),
                         attendance_allowance = VALUES(attendance_allowance),
                         other_allowance = VALUES(other_allowance),
                         commission_mode = VALUES(commission_mode),
                         commission_rate = VALUES(commission_rate),
                         epf_employee_enabled = VALUES(epf_employee_enabled),
                         epf_employer_enabled = VALUES(epf_employer_enabled),
                         is_payroll_active = 1
                    ");
                    $ins->execute([
                        $empId,
                        $pName,
                        (float)($_POST['basic_salary'] ?? 30000),
                        (float)($_POST['traveling_allowance'] ?? 0),
                        (float)($_POST['attendance_allowance'] ?? 0),
                        (float)($_POST['other_allowance'] ?? 0),
                        $commMode,
                        $commRate,
                        !empty($_POST['epf_employee_enabled']) ? 1 : 0,
                        !empty($_POST['epf_employer_enabled']) ? 1 : 0,
                    ]);
                    $message = "✅ {$pName} has been added to Payroll Staff! Click 'Enter / Edit' to prepare their {$monthLabel} payslip.";
                }
            } catch (Exception $e) {
                $error = "Could not add employee to payroll: " . $e->getMessage();
            }
        }
    }

    // 2b. Remove an employee / duplicate from Payroll list (and remove current month record so duplicates clear cleanly)
    elseif ($action === 'remove_from_payroll') {
        $empId = (int)($_POST['employee_id'] ?? 0);
        if ($empId > 0) {
            try {
                $pdo->prepare("UPDATE employee_salary_profiles SET is_payroll_active = 0 WHERE employee_id = ?")->execute([$empId]);
                $pdo->prepare("DELETE FROM payroll_records WHERE employee_id = ? AND pay_year = ? AND pay_month = ?")->execute([$empId, $payYear, $payMonth]);
                $message = "🗑️ Removed employee from {$monthLabel} Payroll list cleanly. You can re-add them anytime via 'Add Staff to Payroll'.";
            } catch (Exception $e) {
                $error = "Failed to remove from payroll: " . $e->getMessage();
            }
        }
    }

    // 3. Initialize / Sync All Configured Staff for Selected Month (with live Attendance No-Pay)
    elseif ($action === 'initialize_month' || $action === 'sync_attendance_nopay') {
        try {
            $profiles = $pdo->query("
                SELECT p.*, e.name AS emp_name, e.calling_name
                FROM employee_salary_profiles p
                JOIN employees e ON e.id = p.employee_id
                WHERE p.is_payroll_active = 1 AND e.status = 'active'
            ")->fetchAll();

            $created = 0;
            $updated = 0;

            foreach ($profiles as $prof) {
                $empId = (int)$prof['employee_id'];
                $att = get_employee_monthly_attendance_nopay($pdo, $empId, $payYear, $payMonth);

                // Check if record already exists for this month
                $exStmt = $pdo->prepare("SELECT * FROM payroll_records WHERE employee_id = ? AND pay_year = ? AND pay_month = ?");
                $exStmt->execute([$empId, $payYear, $payMonth]);
                $existing = $exStmt->fetch();

                if ($existing && $action === 'initialize_month') {
                    continue; // Preserve already-entered records during Initialize
                }

                $basic = $existing ? (float)$existing['basic_salary'] : (float)$prof['basic_salary'];
                $trav  = $existing ? (float)$existing['traveling_allowance'] : (float)$prof['traveling_allowance'];
                $attA  = $existing ? (float)$existing['attendance_allowance'] : (float)$prof['attendance_allowance'];
                $othA  = $existing ? (float)$existing['other_allowance'] : (float)$prof['other_allowance'];
                $fixedGross = $basic + $trav + $attA + $othA;
                $dailyRate = calculate_nopay_daily_rate($basic, $fixedGross, $nopayBasis, $nopayDivisor);
                $npDays = (float)$att['nopay_days'];
                $npAmt  = round($npDays * $dailyRate, 2);

                $calc = compute_payroll_totals([
                    'basic_salary'           => $basic,
                    'traveling_allowance'    => $trav,
                    'attendance_allowance'   => $attA,
                    'other_allowance'        => $othA,
                    'additional_days_count'  => $existing ? $existing['additional_days_count'] : 0,
                    'additional_days_amount' => $existing ? $existing['additional_days_amount'] : 0,
                    'commission_mode'        => $existing ? $existing['commission_mode'] : $prof['commission_mode'],
                    'commission_rate'        => $existing ? $existing['commission_rate'] : $prof['commission_rate'],
                    'treatment_sales_total'  => $existing ? $existing['treatment_sales_total'] : 0,
                    'call_count'             => $existing ? $existing['call_count'] : 0,
                    'commission_amount'      => $existing ? $existing['commission_amount'] : 0,
                    'other_deductions'       => $existing ? $existing['other_deductions'] : 0,
                    'epf_employee_enabled'   => $existing ? $existing['epf_employee_enabled'] : $prof['epf_employee_enabled'],
                    'salary_advance'         => $existing ? $existing['salary_advance'] : 0,
                    'nopay_days'             => $npDays,
                    'nopay_daily_rate'       => $dailyRate,
                    'nopay_amount'           => $npAmt,
                    'bonus'                  => $existing ? $existing['bonus'] : 0,
                    'epf_employer_enabled'   => $existing ? $existing['epf_employer_enabled'] : $prof['epf_employer_enabled'],
                ]);

                if ($existing) {
                    $uStmt = $pdo->prepare("
                        UPDATE payroll_records SET
                            nopay_days = ?, nopay_daily_rate = ?, nopay_amount = ?,
                            total_deductions = ?, net_salary = ?,
                            present_days = ?, paid_leave_days = ?, updated_by = ?
                        WHERE id = ?
                    ");
                    $uStmt->execute([
                        $calc['nopay_days'], $calc['nopay_daily_rate'], $calc['nopay_amount'],
                        $calc['total_deductions'], $calc['net_salary'],
                        $att['present_days'], $att['leave_days'], $user['id'],
                        $existing['id']
                    ]);
                    $updated++;
                } else {
                    $iStmt = $pdo->prepare("
                        INSERT INTO payroll_records
                        (employee_id, pay_year, pay_month, payslip_name, epf_no,
                         basic_salary, traveling_allowance, attendance_allowance, other_allowance,
                         additional_days_count, additional_days_amount,
                         commission_mode, commission_rate, treatment_sales_total, call_count, commission_amount,
                         gross_salary, other_deductions, other_deductions_note,
                         epf_employee_enabled, epf_employee_8, salary_advance,
                         nopay_days, nopay_daily_rate, nopay_amount, total_deductions,
                         bonus, net_salary, epf_employer_enabled, epf_employer_12, etf_employer_3,
                         present_days, paid_leave_days, status, updated_by)
                        VALUES (?, ?, ?, ?, ?,
                         ?, ?, ?, ?,
                         ?, ?,
                         ?, ?, ?, ?, ?,
                         ?, ?, '',
                         ?, ?, ?,
                         ?, ?, ?, ?,
                         ?, ?, ?, ?, ?,
                         ?, ?, 'Draft', ?)
                    ");
                    $iStmt->execute([
                        $empId, $payYear, $payMonth, $prof['payslip_name'] ?: $prof['emp_name'], $prof['epf_no'] ?? '',
                        $calc['basic_salary'], $calc['traveling_allowance'], $calc['attendance_allowance'], $calc['other_allowance'],
                        $calc['additional_days_count'], $calc['additional_days_amount'],
                        $calc['commission_mode'], $calc['commission_rate'], $calc['treatment_sales_total'], $calc['call_count'], $calc['commission_amount'],
                        $calc['gross_salary'], $calc['other_deductions'],
                        $calc['epf_employee_enabled'], $calc['epf_employee_8'], $calc['salary_advance'],
                        $calc['nopay_days'], $calc['nopay_daily_rate'], $calc['nopay_amount'], $calc['total_deductions'],
                        $calc['bonus'], $calc['net_salary'], $calc['epf_employer_enabled'], $calc['epf_employer_12'], $calc['etf_employer_3'],
                        $att['present_days'], $att['leave_days'], $user['id']
                    ]);
                    $created++;
                }
            }

            if ($action === 'initialize_month') {
                $message = "✅ Initialized {$monthLabel} payroll! Created {$created} new draft slip(s) from recurring staff salary structures & synced attendance No-Pay.";
            } else {
                $message = "🔄 Synced {$monthLabel} Attendance & No-Pay deductions for " . ($created + $updated) . " employee(s)!";
            }
        } catch (Exception $e) {
            $error = "Sync failed: " . $e->getMessage();
        }
    }

    // 4. Save Individual Employee Salary Entry
    elseif ($action === 'save_salary_record') {
        $empId = (int)($_POST['employee_id'] ?? 0);
        if ($empId <= 0) {
            $error = "Invalid employee selected.";
        } else {
            try {
                $payslipName = trim($_POST['payslip_name'] ?? '');
                $epfNo       = trim($_POST['epf_no'] ?? '');
                $otherNote   = trim($_POST['other_deductions_note'] ?? '');
                $remarks     = trim($_POST['remarks'] ?? '');
                $status      = in_array($_POST['status'] ?? 'Draft', ['Draft', 'Finalized', 'Paid']) ? $_POST['status'] : 'Draft';

                // Custom Pay Period (supports Resignation / Mid-Month Joining Pro-Rata)
                $pStart = trim($_POST['pay_period_start'] ?? $monthStartStr);
                $pEnd   = trim($_POST['pay_period_end'] ?? $monthEndStr);
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $pStart)) $pStart = $monthStartStr;
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $pEnd))   $pEnd   = $monthEndStr;
                if ($pEnd < $pStart) $pEnd = $pStart;

                $isProRata   = ($pStart !== $monthStartStr || $pEnd !== $monthEndStr) ? 1 : 0;
                $proRataDays = max(1, (int)round((strtotime($pEnd) - strtotime($pStart)) / 86400) + 1);

                $att = get_employee_range_attendance_nopay($pdo, $empId, $pStart, $pEnd);

                $basic = (float)($_POST['basic_salary'] ?? 0);
                $trav  = (float)($_POST['traveling_allowance'] ?? 0);
                $attA  = (float)($_POST['attendance_allowance'] ?? 0);
                $othA  = (float)($_POST['other_allowance'] ?? 0);
                $fixedGross = $basic + $trav + $attA + $othA;
                $dailyRate = isset($_POST['nopay_daily_rate']) && $_POST['nopay_daily_rate'] !== ''
                    ? (float)$_POST['nopay_daily_rate']
                    : calculate_nopay_daily_rate($basic, $fixedGross, $nopayBasis, $nopayDivisor);

                $calc = compute_payroll_totals([
                    'basic_salary'           => $basic,
                    'traveling_allowance'    => $trav,
                    'attendance_allowance'   => $attA,
                    'other_allowance'        => $othA,
                    'additional_days_count'  => (float)($_POST['additional_days_count'] ?? 0),
                    'additional_days_amount' => (float)($_POST['additional_days_amount'] ?? 0),
                    'commission_mode'        => $_POST['commission_mode'] ?? 'additional_days',
                    'commission_rate'        => (float)($_POST['commission_rate'] ?? 0),
                    'treatment_sales_total'  => (float)($_POST['treatment_sales_total'] ?? 0),
                    'call_count'             => (int)($_POST['call_count'] ?? 0),
                    'commission_amount'      => (float)($_POST['commission_amount'] ?? 0),
                    'other_deductions'       => (float)($_POST['other_deductions'] ?? 0),
                    'epf_employee_enabled'   => !empty($_POST['epf_employee_enabled']) ? 1 : 0,
                    'salary_advance'         => (float)($_POST['salary_advance'] ?? 0),
                    'nopay_days'             => (float)($_POST['nopay_days'] ?? 0),
                    'nopay_daily_rate'       => $dailyRate,
                    'nopay_amount'           => $_POST['nopay_amount'] ?? '',
                    'bonus'                  => (float)($_POST['bonus'] ?? 0),
                    'epf_employer_enabled'   => !empty($_POST['epf_employer_enabled']) ? 1 : 0,
                ]);

                // Upsert monthly payroll record
                $upStmt = $pdo->prepare("
                    INSERT INTO payroll_records
                    (employee_id, pay_year, pay_month, payslip_name, epf_no,
                     basic_salary, traveling_allowance, attendance_allowance, other_allowance,
                     additional_days_count, additional_days_amount,
                     commission_mode, commission_rate, treatment_sales_total, call_count, commission_amount,
                     gross_salary, other_deductions, other_deductions_note,
                     epf_employee_enabled, epf_employee_8, salary_advance,
                     nopay_days, nopay_daily_rate, nopay_amount, total_deductions,
                     bonus, net_salary, epf_employer_enabled, epf_employer_12, etf_employer_3,
                     present_days, paid_leave_days, status, remarks,
                     pay_period_start, pay_period_end, pro_rata_days, is_pro_rata, updated_by)
                    VALUES (?, ?, ?, ?, ?,
                     ?, ?, ?, ?,
                     ?, ?,
                     ?, ?, ?, ?, ?,
                     ?, ?, ?,
                     ?, ?, ?,
                     ?, ?, ?, ?,
                     ?, ?, ?, ?, ?,
                     ?, ?, ?, ?,
                     ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                     payslip_name = VALUES(payslip_name),
                     epf_no = VALUES(epf_no),
                     basic_salary = VALUES(basic_salary),
                     traveling_allowance = VALUES(traveling_allowance),
                     attendance_allowance = VALUES(attendance_allowance),
                     other_allowance = VALUES(other_allowance),
                     additional_days_count = VALUES(additional_days_count),
                     additional_days_amount = VALUES(additional_days_amount),
                     commission_mode = VALUES(commission_mode),
                     commission_rate = VALUES(commission_rate),
                     treatment_sales_total = VALUES(treatment_sales_total),
                     call_count = VALUES(call_count),
                     commission_amount = VALUES(commission_amount),
                     gross_salary = VALUES(gross_salary),
                     other_deductions = VALUES(other_deductions),
                     other_deductions_note = VALUES(other_deductions_note),
                     epf_employee_enabled = VALUES(epf_employee_enabled),
                     epf_employee_8 = VALUES(epf_employee_8),
                     salary_advance = VALUES(salary_advance),
                     nopay_days = VALUES(nopay_days),
                     nopay_daily_rate = VALUES(nopay_daily_rate),
                     nopay_amount = VALUES(nopay_amount),
                     total_deductions = VALUES(total_deductions),
                     bonus = VALUES(bonus),
                     net_salary = VALUES(net_salary),
                     epf_employer_enabled = VALUES(epf_employer_enabled),
                     epf_employer_12 = VALUES(epf_employer_12),
                     etf_employer_3 = VALUES(etf_employer_3),
                     present_days = VALUES(present_days),
                     paid_leave_days = VALUES(paid_leave_days),
                     status = VALUES(status),
                     remarks = VALUES(remarks),
                     pay_period_start = VALUES(pay_period_start),
                     pay_period_end = VALUES(pay_period_end),
                     pro_rata_days = VALUES(pro_rata_days),
                     is_pro_rata = VALUES(is_pro_rata),
                     updated_by = VALUES(updated_by)
                ");
                $upStmt->execute([
                    $empId, $payYear, $payMonth, $payslipName, $epfNo,
                    $calc['basic_salary'], $calc['traveling_allowance'], $calc['attendance_allowance'], $calc['other_allowance'],
                    $calc['additional_days_count'], $calc['additional_days_amount'],
                    $calc['commission_mode'], $calc['commission_rate'], $calc['treatment_sales_total'], $calc['call_count'], $calc['commission_amount'],
                    $calc['gross_salary'], $calc['other_deductions'], $otherNote,
                    $calc['epf_employee_enabled'], $calc['epf_employee_8'], $calc['salary_advance'],
                    $calc['nopay_days'], $calc['nopay_daily_rate'], $calc['nopay_amount'], $calc['total_deductions'],
                    $calc['bonus'], $calc['net_salary'], $calc['epf_employer_enabled'], $calc['epf_employer_12'], $calc['etf_employer_3'],
                    $att['present_days'], $att['leave_days'], $status, $remarks,
                    $pStart, $pEnd, $proRataDays, $isProRata, $user['id']
                ]);

                // Optionally update recurring salary profile for future months
                if (!empty($_POST['update_profile'])) {
                    $pUp = $pdo->prepare("
                        INSERT INTO employee_salary_profiles
                        (employee_id, payslip_name, epf_no, basic_salary, traveling_allowance, attendance_allowance, other_allowance,
                         commission_mode, commission_rate, epf_employee_enabled, epf_employer_enabled, is_payroll_active)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
                        ON DUPLICATE KEY UPDATE
                         payslip_name = VALUES(payslip_name),
                         epf_no = VALUES(epf_no),
                         basic_salary = VALUES(basic_salary),
                         traveling_allowance = VALUES(traveling_allowance),
                         attendance_allowance = VALUES(attendance_allowance),
                         other_allowance = VALUES(other_allowance),
                         commission_mode = VALUES(commission_mode),
                         commission_rate = VALUES(commission_rate),
                         epf_employee_enabled = VALUES(epf_employee_enabled),
                         epf_employer_enabled = VALUES(epf_employer_enabled),
                         is_payroll_active = 1
                    ");
                    $pUp->execute([
                        $empId, $payslipName, $epfNo,
                        $calc['basic_salary'], $calc['traveling_allowance'], $calc['attendance_allowance'], $calc['other_allowance'],
                        $calc['commission_mode'], $calc['commission_rate'],
                        $calc['epf_employee_enabled'], $calc['epf_employer_enabled']
                    ]);
                }

                // If "Save & Open PDF" was clicked, redirect directly to the PDF slip!
                if (!empty($_POST['open_pdf_after'])) {
                    header("Location: payslip_pdf.php?employee_id={$empId}&month={$monthParam}");
                    exit;
                }

                $message = "✅ Saved {$monthLabel} salary for {$payslipName} (Net Payable: LKR " . number_format($calc['net_salary'], 2) . ")!";
            } catch (Exception $e) {
                $error = "Failed to save salary: " . $e->getMessage();
            }
        }
    }

    // 5. Mark all saved slips for this month as Finalized or Paid
    elseif ($action === 'bulk_status') {
        $newStatus = in_array($_POST['bulk_status_val'] ?? '', ['Draft', 'Finalized', 'Paid']) ? $_POST['bulk_status_val'] : 'Finalized';
        try {
            $stmt = $pdo->prepare("UPDATE payroll_records SET status = ?, updated_by = ? WHERE pay_year = ? AND pay_month = ?");
            $stmt->execute([$newStatus, $user['id'], $payYear, $payMonth]);
            $message = "✅ Updated all saved {$monthLabel} payslips to '{$newStatus}'.";
        } catch (Exception $e) {
            $error = "Bulk status update failed: " . $e->getMessage();
        }
    }
}

// ======================================================
// LOAD EMPLOYEES + PROFILES + MONTHLY RECORDS + ATTENDANCE
// ======================================================
$payrollRows = [];
$unconfiguredStaff = [];

if (isset($pdo)) {
    $allEmps = $pdo->query("
        SELECT e.id, e.machine_user_id, e.emp_no, e.name, e.calling_name, e.department, e.designation, e.status,
               e.bank_name, e.bank_branch, e.bank_account_no,
               p.id AS profile_id, p.payslip_name AS prof_payslip_name, p.epf_no AS prof_epf_no,
               p.basic_salary AS prof_basic, p.traveling_allowance AS prof_traveling,
               p.attendance_allowance AS prof_attendance, p.other_allowance AS prof_other,
               p.commission_mode AS prof_comm_mode, p.commission_rate AS prof_comm_rate,
               p.epf_employee_enabled AS prof_epf_emp, p.epf_employer_enabled AS prof_epf_co,
               p.is_payroll_active
        FROM employees e
        LEFT JOIN employee_salary_profiles p ON p.employee_id = e.id
        WHERE e.machine_user_id != 999
          AND (e.status = 'active' OR p.is_payroll_active = 1)
        ORDER BY COALESCE(p.is_payroll_active, 0) DESC, e.machine_user_id ASC
    ")->fetchAll();

    // Load saved payroll records for selected month
    $recStmt = $pdo->prepare("SELECT * FROM payroll_records WHERE pay_year = ? AND pay_month = ?");
    $recStmt->execute([$payYear, $payMonth]);
    $recMap = [];
    foreach ($recStmt->fetchAll() as $rec) {
        $recMap[(int)$rec['employee_id']] = $rec;
    }

    foreach ($allEmps as $e) {
        $empId = (int)$e['id'];
        $hasProfile = !empty($e['profile_id']) && (int)$e['is_payroll_active'] === 1;
        $saved = $recMap[$empId] ?? null;

        if (!$hasProfile && !$saved) {
            $unconfiguredStaff[] = $e;
            if ($showScope === 'payroll') continue;
        }

        // Pull live attendance & No-Pay info for selected pay period (respects custom resignation/pro-rata dates if saved)
        $rowStart = ($saved && !empty($saved['pay_period_start'])) ? $saved['pay_period_start'] : $monthStartStr;
        $rowEnd   = ($saved && !empty($saved['pay_period_end']))   ? $saved['pay_period_end']   : $monthEndStr;
        $att = get_employee_range_attendance_nopay($pdo, $empId, $rowStart, $rowEnd);

        $profBasic = (float)($e['prof_basic'] ?? 30000);
        $profTrav  = (float)($e['prof_traveling'] ?? 0);
        $profAttA  = (float)($e['prof_attendance'] ?? 0);
        $profOthA  = (float)($e['prof_other'] ?? 0);

        $basic = $saved ? (float)$saved['basic_salary'] : $profBasic;
        $trav  = $saved ? (float)$saved['traveling_allowance'] : $profTrav;
        $attA  = $saved ? (float)$saved['attendance_allowance'] : $profAttA;
        $othA  = $saved ? (float)$saved['other_allowance'] : $profOthA;
        $fixedGross = $basic + $trav + $attA + $othA;
        $profFixedGross = $profBasic + $profTrav + $profAttA + $profOthA;
        $dailyRate = calculate_nopay_daily_rate($profBasic > 0 ? $profBasic : $basic, $profFixedGross > 0 ? $profFixedGross : $fixedGross, $nopayBasis, $nopayDivisor);

        $autoNpDays = (float)$att['nopay_days'];
        $autoNpAmt  = round($autoNpDays * $dailyRate, 2);

        $commMode = $saved ? $saved['commission_mode'] : ($e['prof_comm_mode'] ?? 'additional_days');
        $commRate = $saved ? (float)$saved['commission_rate'] : (float)($e['prof_comm_rate'] ?? 0);
        $epfEmpOn = $saved ? (int)$saved['epf_employee_enabled'] : (isset($e['prof_epf_emp']) ? (int)$e['prof_epf_emp'] : 1);
        $epfCoOn  = $saved ? (int)$saved['epf_employer_enabled'] : (isset($e['prof_epf_co']) ? (int)$e['prof_epf_co'] : 1);

        if ($saved) {
            $calc = compute_payroll_totals($saved);
        } else {
            // Preview using profile + live auto No-Pay
            $calc = compute_payroll_totals([
                'basic_salary'           => $basic,
                'traveling_allowance'    => $trav,
                'attendance_allowance'   => $attA,
                'other_allowance'        => $othA,
                'commission_mode'        => $commMode,
                'commission_rate'        => $commRate,
                'epf_employee_enabled'   => $epfEmpOn,
                'epf_employer_enabled'   => $epfCoOn,
                'nopay_days'             => $autoNpDays,
                'nopay_daily_rate'       => $dailyRate,
                'nopay_amount'           => $autoNpAmt,
            ]);
        }

        $displayName = $saved['payslip_name']
            ?? $e['prof_payslip_name']
            ?? ($e['name'] ?: $e['calling_name']);

        $payrollRows[] = [
            'employee_id'        => $empId,
            'emp_no'             => $e['emp_no'],
            'machine_user_id'    => $e['machine_user_id'],
            'db_name'            => $e['name'],
            'emp_status'         => $e['status'],
            'payslip_name'       => $displayName,
            'calling_name'       => $e['calling_name'] ?: $e['name'],
            'designation'        => $e['designation'],
            'department'         => $e['department'],
            'bank_name'          => $e['bank_name'] ?? '',
            'bank_branch'        => $e['bank_branch'] ?? '',
            'bank_account_no'    => $e['bank_account_no'] ?? '',
            'epf_no'             => $saved ? ($saved['epf_no'] ?? '') : ($e['prof_epf_no'] ?? ''),
            'has_saved'          => (bool)$saved,
            'record_id'          => $saved ? (int)$saved['id'] : 0,
            'status'             => $saved ? $saved['status'] : 'Not Saved',
            'other_deductions_note' => $saved ? ($saved['other_deductions_note'] ?? '') : '',
            'remarks'            => $saved ? ($saved['remarks'] ?? '') : '',
            'pay_period_start'   => $rowStart,
            'pay_period_end'     => $rowEnd,
            'is_pro_rata'        => $saved ? (int)($saved['is_pro_rata'] ?? 0) : 0,
            'pro_rata_days'      => $saved && !empty($saved['pro_rata_days']) ? (float)$saved['pro_rata_days'] : $daysInMonth,
            'base_profile'       => [
                'basic'      => $profBasic,
                'traveling'  => $profTrav,
                'attendance' => $profAttA,
                'other'      => $profOthA,
            ],
            'calc'               => $calc,
            'live_att'           => $att,
            'live_daily_rate'    => $dailyRate,
            'live_auto_nopay_amt'=> $autoNpAmt,
        ];
    }
}

// ======================================================
// CSV EXPORT HANDLER
// ======================================================
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Sapphire_Payroll_' . $monthParam . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, [
        'Emp No', 'Name', 'EPF No', 'Bank Name', 'Bank Branch', 'Account Number', 'Month',
        'Basic Salary', 'Traveling Allow', 'Attendance Allow', 'Other Allow',
        'Additional Days Amt', 'Commission Type', 'Treatment Total / Calls', 'Commission Amt',
        'Gross Salary', 'Other Deductions', 'EPF 8% (Emp)', 'Salary Advance',
        'No-Pay Days', 'No-Pay Daily Rate', 'No-Pay Deduction', 'Total Deductions',
        'Bonus', 'Net Salary Payable',
        'EPF 12% (Employer)', 'ETF 3% (Employer)', 'Total Employer Statutory', 'Status'
    ]);
    foreach ($payrollRows as $r) {
        $c = $r['calc'];
        $commInput = $c['commission_mode'] === 'treatment_10pct'
            ? ('LKR ' . number_format($c['treatment_sales_total'], 2))
            : ($c['commission_mode'] === 'call_200' ? ($c['call_count'] . ' calls') : '-');
        fputcsv($out, [
            $r['emp_no'], $r['payslip_name'], $r['epf_no'], $r['bank_name'], $r['bank_branch'], $r['bank_account_no'], $monthLabel,
            number_format($c['basic_salary'], 2, '.', ''),
            number_format($c['traveling_allowance'], 2, '.', ''),
            number_format($c['attendance_allowance'], 2, '.', ''),
            number_format($c['other_allowance'], 2, '.', ''),
            number_format($c['additional_days_amount'], 2, '.', ''),
            $c['commission_mode'],
            $commInput,
            number_format($c['commission_amount'], 2, '.', ''),
            number_format($c['gross_salary'], 2, '.', ''),
            number_format($c['other_deductions'], 2, '.', ''),
            number_format($c['epf_employee_8'], 2, '.', ''),
            number_format($c['salary_advance'], 2, '.', ''),
            number_format($c['nopay_days'], 2, '.', ''),
            number_format($c['nopay_daily_rate'], 2, '.', ''),
            number_format($c['nopay_amount'], 2, '.', ''),
            number_format($c['total_deductions'], 2, '.', ''),
            number_format($c['bonus'], 2, '.', ''),
            number_format($c['net_salary'], 2, '.', ''),
            number_format($c['epf_employer_12'], 2, '.', ''),
            number_format($c['etf_employer_3'], 2, '.', ''),
            number_format($c['epf_employer_12'] + $c['etf_employer_3'], 2, '.', ''),
            $r['status']
        ]);
    }
    fclose($out);
    exit;
}

// Compute Month KPI Totals
$kpiGross = 0; $kpiDed = 0; $kpiEpf8 = 0; $kpiNopay = 0; $kpiNet = 0;
$kpiEpf12 = 0; $kpiEtf3 = 0; $kpiComm = 0; $savedCount = 0;
foreach ($payrollRows as $r) {
    $c = $r['calc'];
    $kpiGross += $c['gross_salary'];
    $kpiDed   += $c['total_deductions'];
    $kpiEpf8  += $c['epf_employee_8'];
    $kpiNopay += $c['nopay_amount'];
    $kpiNet   += $c['net_salary'];
    $kpiEpf12 += $c['epf_employer_12'];
    $kpiEtf3  += $c['etf_employer_3'];
    $kpiComm  += $c['commission_amount'];
    if ($r['has_saved']) $savedCount++;
}

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="space-y-6 max-w-[1600px] mx-auto">

    <!-- Executive Header Banner -->
    <div class="rounded-2xl bg-gradient-to-r from-slate-900 via-slate-900 to-slate-800 border border-gold-500/30 p-5 sm:p-6 shadow-xl">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div>
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-gold-500/15 border border-gold-500/30 text-gold-400 text-[11px] font-bold uppercase tracking-wider mb-2">
                    <i class="fa-solid fa-money-check-dollar"></i>
                    <span>Admin Payroll Automation • <?= htmlspecialchars($monthLabel) ?></span>
                </div>
                <h2 class="text-xl sm:text-2xl font-serif font-bold text-white">Monthly Salary Entry &amp; Luxury PDF Pay Slips</h2>
                <p class="text-xs sm:text-sm text-slate-400 mt-1">
                    Enter treatment commissions (10%), call incentives (LKR 200/call), inspect live No-Pay deductions &amp; EPF/ETF breakdowns, and download branded A4 PDF payslips.
                </p>
            </div>

            <!-- Month Switcher & Primary Actions -->
            <div class="flex flex-wrap items-center gap-2.5">
                <form method="GET" class="flex items-center gap-2 bg-slate-950/70 p-1.5 rounded-xl border border-slate-700">
                    <input type="hidden" name="scope" value="<?= htmlspecialchars($showScope) ?>">
                    <input type="month" name="month" value="<?= htmlspecialchars($monthParam) ?>" onchange="this.form.submit()"
                           class="bg-transparent text-white text-xs font-semibold px-2 py-1 focus:outline-none">
                </form>

                <!-- Quick Month Pills -->
                <div class="flex items-center gap-1 bg-slate-950/60 p-1 rounded-xl border border-slate-800 text-[11px]">
                    <a href="?month=2026-10&scope=<?= htmlspecialchars($showScope) ?>"
                       class="px-2.5 py-1 rounded-lg font-semibold transition-colors <?= $monthParam === '2026-10' ? 'bg-gold-500 text-slate-950' : 'text-slate-400 hover:text-white' ?>">Oct 2026</a>
                    <a href="?month=2026-11&scope=<?= htmlspecialchars($showScope) ?>"
                       class="px-2.5 py-1 rounded-lg font-semibold transition-colors <?= $monthParam === '2026-11' ? 'bg-gold-500 text-slate-950' : 'text-slate-400 hover:text-white' ?>">Nov 2026</a>
                    <a href="?month=2026-12&scope=<?= htmlspecialchars($showScope) ?>"
                       class="px-2.5 py-1 rounded-lg font-semibold transition-colors <?= $monthParam === '2026-12' ? 'bg-gold-500 text-slate-950' : 'text-slate-400 hover:text-white' ?>">Dec 2026</a>
                </div>

                <a href="payslip_pdf.php?month=<?= urlencode($monthParam) ?>&all=1" target="_blank"
                   class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-gradient-to-r from-amber-500 to-gold-600 hover:from-amber-400 hover:to-gold-500 text-slate-950 font-bold text-xs shadow-lg transition-all">
                    <i class="fa-solid fa-file-pdf"></i>
                    <span>All Slips PDF</span>
                </a>

                <a href="?month=<?= urlencode($monthParam) ?>&scope=<?= urlencode($showScope) ?>&export=csv"
                   class="inline-flex items-center gap-2 px-3.5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-semibold text-xs shadow transition-all">
                    <i class="fa-solid fa-file-csv"></i>
                    <span>Export CSV</span>
                </a>

                <button type="button" onclick="document.getElementById('vaultPwModal').classList.remove('hidden')"
                        class="inline-flex items-center gap-1.5 px-3 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-gold-400 border border-slate-700 font-semibold text-xs transition-all"
                        title="Change Dedicated Payroll Vault Password">
                    <i class="fa-solid fa-key"></i>
                    <span class="hidden sm:inline">Vault PW</span>
                </button>

                <form method="POST" class="inline">
                    <input type="hidden" name="vault_action" value="lock_vault">
                    <button type="submit"
                            class="inline-flex items-center gap-1.5 px-3 py-2.5 rounded-xl bg-rose-500/15 hover:bg-rose-600 text-rose-300 hover:text-white border border-rose-500/30 font-bold text-xs transition-all"
                            title="Lock Payroll Vault immediately">
                        <i class="fa-solid fa-lock"></i>
                        <span>Lock</span>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Flash Alerts -->
    <?php if ($message): ?>
        <div class="p-4 rounded-xl bg-emerald-500/10 border border-emerald-500/30 text-emerald-300 text-sm flex items-center gap-3">
            <i class="fa-solid fa-circle-check text-emerald-400"></i>
            <span><?= htmlspecialchars($message) ?></span>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="p-4 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-300 text-sm flex items-center gap-3">
            <i class="fa-solid fa-triangle-exclamation text-rose-400"></i>
            <span><?= htmlspecialchars($error) ?></span>
        </div>
    <?php endif; ?>

    <!-- KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="p-4 rounded-2xl bg-slate-900/90 border border-slate-800 shadow-lg">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span class="uppercase font-bold tracking-wider">Total Gross Payroll</span>
                <span class="w-8 h-8 rounded-lg bg-blue-500/15 text-blue-400 flex items-center justify-center"><i class="fa-solid fa-coins"></i></span>
            </div>
            <div class="text-2xl font-bold text-white mt-2 font-mono">LKR <?= number_format($kpiGross, 2) ?></div>
            <div class="text-[11px] text-slate-400 mt-1">
                Includes Commissions: <span class="text-amber-400 font-semibold">LKR <?= number_format($kpiComm, 2) ?></span>
            </div>
        </div>

        <div class="p-4 rounded-2xl bg-slate-900/90 border border-slate-800 shadow-lg">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span class="uppercase font-bold tracking-wider">Deductions &amp; No-Pay</span>
                <span class="w-8 h-8 rounded-lg bg-rose-500/15 text-rose-400 flex items-center justify-center"><i class="fa-solid fa-scissors"></i></span>
            </div>
            <div class="text-2xl font-bold text-rose-400 mt-2 font-mono">LKR <?= number_format($kpiDed, 2) ?></div>
            <div class="text-[11px] text-slate-400 mt-1 flex flex-wrap gap-x-3">
                <span>EPF 8%: <strong class="text-slate-200"><?= number_format($kpiEpf8, 0) ?></strong></span>
                <span>No-Pay: <strong class="text-rose-300"><?= number_format($kpiNopay, 0) ?></strong></span>
            </div>
        </div>

        <div class="p-4 rounded-2xl bg-slate-900/90 border border-emerald-500/30 shadow-lg">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span class="uppercase font-bold tracking-wider">Net Payable Salary</span>
                <span class="w-8 h-8 rounded-lg bg-emerald-500/15 text-emerald-400 flex items-center justify-center"><i class="fa-solid fa-wallet"></i></span>
            </div>
            <div class="text-2xl font-bold text-emerald-400 mt-2 font-mono">LKR <?= number_format($kpiNet, 2) ?></div>
            <div class="text-[11px] text-slate-400 mt-1">
                Saved Slips: <strong class="text-emerald-300"><?= $savedCount ?> / <?= count($payrollRows) ?></strong> for <?= htmlspecialchars($monthLabel) ?>
            </div>
        </div>

        <div class="p-4 rounded-2xl bg-slate-900/90 border border-slate-800 shadow-lg">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span class="uppercase font-bold tracking-wider">Employer EPF 12% + ETF 3%</span>
                <span class="w-8 h-8 rounded-lg bg-purple-500/15 text-purple-400 flex items-center justify-center"><i class="fa-solid fa-building-columns"></i></span>
            </div>
            <div class="text-2xl font-bold text-purple-300 mt-2 font-mono">LKR <?= number_format($kpiEpf12 + $kpiEtf3, 2) ?></div>
            <div class="text-[11px] text-slate-400 mt-1 flex flex-wrap gap-x-3">
                <span>EPF 12%: <strong class="text-slate-200"><?= number_format($kpiEpf12, 0) ?></strong></span>
                <span>ETF 3%: <strong class="text-slate-200"><?= number_format($kpiEtf3, 0) ?></strong></span>
            </div>
        </div>
    </div>

    <!-- Action Bar & No-Pay Rule Controls -->
    <div class="p-4 rounded-2xl bg-slate-900/90 border border-slate-800 flex flex-col xl:flex-row xl:items-center justify-between gap-4">
        <!-- No-Pay Formula Selector -->
        <form method="POST" class="flex flex-wrap items-center gap-2.5 text-xs">
            <input type="hidden" name="action" value="save_nopay_settings">
            <input type="hidden" name="month" value="<?= htmlspecialchars($monthParam) ?>">
            <span class="font-bold text-amber-400 uppercase tracking-wider flex items-center gap-1.5">
                <i class="fa-solid fa-calculator"></i> No-Pay Formula:
            </span>
            <select name="nopay_basis" class="px-3 py-1.5 rounded-lg bg-slate-950 border border-slate-700 text-slate-200 text-xs font-medium">
                <option value="fixed_gross" <?= $nopayBasis === 'fixed_gross' ? 'selected' : '' ?>>Fixed Salary (Basic + Allowances)</option>
                <option value="basic_only" <?= $nopayBasis === 'basic_only' ? 'selected' : '' ?>>Basic Salary Only</option>
            </select>
            <span class="text-slate-400 font-bold">÷</span>
            <select name="nopay_divisor" class="px-3 py-1.5 rounded-lg bg-slate-950 border border-slate-700 text-slate-200 text-xs font-medium">
                <option value="30" <?= $nopayDivisor === 30 ? 'selected' : '' ?>>30 Days / Month</option>
                <option value="26" <?= $nopayDivisor === 26 ? 'selected' : '' ?>>26 Days / Month</option>
            </select>
            <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-gold-400 font-semibold border border-slate-700 transition-colors">
                Apply Rule
            </button>
        </form>

        <!-- Month Bulk Controls -->
        <div class="flex flex-wrap items-center gap-2">
            <form method="POST" class="inline">
                <input type="hidden" name="action" value="initialize_month">
                <input type="hidden" name="month" value="<?= htmlspecialchars($monthParam) ?>">
                <button type="submit" class="px-3.5 py-2 rounded-xl bg-blue-600/20 hover:bg-blue-600 text-blue-300 hover:text-white border border-blue-500/30 text-xs font-semibold transition-all flex items-center gap-1.5">
                    <i class="fa-solid fa-wand-magic-sparkles"></i>
                    <span>Initialize <?= htmlspecialchars($monthLabel) ?></span>
                </button>
            </form>

            <form method="POST" class="inline" onsubmit="return confirm('Recalculate No-Pay deductions for all employees in <?= htmlspecialchars($monthLabel) ?> directly from Attendance & Approved Leaves?');">
                <input type="hidden" name="action" value="sync_attendance_nopay">
                <input type="hidden" name="month" value="<?= htmlspecialchars($monthParam) ?>">
                <button type="submit" class="px-3.5 py-2 rounded-xl bg-amber-500/15 hover:bg-amber-500 text-amber-300 hover:text-slate-950 border border-amber-500/30 text-xs font-semibold transition-all flex items-center gap-1.5">
                    <i class="fa-solid fa-rotate"></i>
                    <span>Sync Attendance No-Pay</span>
                </button>
            </form>

            <?php if ($savedCount > 0): ?>
            <form method="POST" class="inline" onsubmit="return confirm('Mark all saved <?= htmlspecialchars($monthLabel) ?> payslips as Paid?');">
                <input type="hidden" name="action" value="bulk_status">
                <input type="hidden" name="month" value="<?= htmlspecialchars($monthParam) ?>">
                <input type="hidden" name="bulk_status_val" value="Paid">
                <button type="submit" class="px-3.5 py-2 rounded-xl bg-emerald-500/15 hover:bg-emerald-600 text-emerald-300 hover:text-white border border-emerald-500/30 text-xs font-semibold transition-all flex items-center gap-1.5">
                    <i class="fa-solid fa-check-double"></i>
                    <span>Mark All Paid</span>
                </button>
            </form>
            <?php endif; ?>

            <?php if (!empty($unconfiguredStaff)): ?>
            <button type="button" onclick="document.getElementById('addStaffModal').classList.remove('hidden')"
                    class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700 text-xs font-semibold transition-all flex items-center gap-1.5">
                <i class="fa-solid fa-user-plus text-gold-400"></i>
                <span>Add Staff to Payroll</span>
            </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Staff Payroll & No-Pay Breakdown Table -->
    <div class="rounded-2xl bg-slate-900/90 border border-slate-800 shadow-xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-800 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="font-serif text-base font-bold text-white">Employee Salary Sheet — <?= htmlspecialchars($monthLabel) ?></h3>
                <p class="text-xs text-slate-400">Click <strong class="text-gold-400">Enter / Edit</strong> on any employee to enter Treatment 10% total, Kishani's Calls (×200), Advances, or Bonus and generate their PDF slip.</p>
            </div>
            <div class="flex items-center gap-2 text-xs">
                <a href="?month=<?= urlencode($monthParam) ?>&scope=payroll"
                   class="px-3 py-1.5 rounded-lg font-semibold <?= $showScope === 'payroll' ? 'bg-gold-500/20 text-gold-400 border border-gold-500/40' : 'text-slate-400 hover:text-white bg-slate-800/50' ?>">
                    Payroll Staff (<?= count($payrollRows) ?>)
                </a>
                <a href="?month=<?= urlencode($monthParam) ?>&scope=all"
                   class="px-3 py-1.5 rounded-lg font-semibold <?= $showScope === 'all' ? 'bg-gold-500/20 text-gold-400 border border-gold-500/40' : 'text-slate-400 hover:text-white bg-slate-800/50' ?>">
                    All Active Staff
                </a>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-950/70 text-[11px] uppercase tracking-wider text-slate-400 border-b border-slate-800">
                        <th class="py-3.5 px-4">Employee</th>
                        <th class="py-3.5 px-3 text-right">Basic + Allowances</th>
                        <th class="py-3.5 px-3 text-right">Commission / Extra</th>
                        <th class="py-3.5 px-3 text-right">Gross Salary</th>
                        <th class="py-3.5 px-3 text-right">No-Pay Preview &amp; Rate</th>
                        <th class="py-3.5 px-3 text-right">EPF 8% &amp; Deductions</th>
                        <th class="py-3.5 px-3 text-right">Net Payable</th>
                        <th class="py-3.5 px-3 text-right">Co. EPF 12% / ETF 3%</th>
                        <th class="py-3.5 px-3 text-center">Status</th>
                        <th class="py-3.5 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/70">
                    <?php foreach ($payrollRows as $row):
                        $c = $row['calc'];
                        $att = $row['live_att'];
                        $allowTotal = $c['traveling_allowance'] + $c['attendance_allowance'] + $c['other_allowance'];
                        $commBadge = '';
                        if ($c['commission_mode'] === 'treatment_10pct') {
                            $commBadge = '<span class="inline-block px-1.5 py-0.5 rounded bg-purple-500/15 text-purple-300 border border-purple-500/25 text-[10px] font-semibold">10% Treatment</span>';
                        } elseif ($c['commission_mode'] === 'call_200') {
                            $commBadge = '<span class="inline-block px-1.5 py-0.5 rounded bg-blue-500/15 text-blue-300 border border-blue-500/25 text-[10px] font-semibold">Rs.200 / Call</span>';
                        }
                        $statusMap = [
                            'Paid'      => 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30',
                            'Finalized' => 'bg-blue-500/15 text-blue-400 border-blue-500/30',
                            'Draft'     => 'bg-amber-500/15 text-amber-400 border-amber-500/30',
                        ];
                        $statusBadge = $statusMap[$row['status']] ?? 'bg-slate-800 text-slate-400 border-slate-700';
                        $rowJson = htmlspecialchars(json_encode($row, JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8');
                    ?>
                    <tr class="hover:bg-slate-800/40 transition-colors">
                        <td class="py-3.5 px-4">
                            <div class="font-bold text-white text-sm flex flex-wrap items-center gap-1.5">
                                <span><?= htmlspecialchars($row['payslip_name']) ?></span>
                                <?php if (($row['emp_status'] ?? 'active') !== 'active'): ?>
                                    <span class="px-1.5 py-0.5 rounded bg-rose-500/15 text-rose-300 border border-rose-500/30 text-[9px] font-bold uppercase">Resigned / Inactive</span>
                                <?php endif; ?>
                                <?php if (!empty($row['is_pro_rata'])): ?>
                                    <span class="px-1.5 py-0.5 rounded bg-amber-500/15 text-amber-300 border border-amber-500/30 text-[9px] font-bold">
                                        <?= date('d M', strtotime($row['pay_period_start'])) ?>–<?= date('d M', strtotime($row['pay_period_end'])) ?> (<?= (int)$row['pro_rata_days'] ?>d)
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="text-[11px] text-slate-400 flex flex-wrap items-center gap-1.5 mt-0.5">
                                <span class="font-mono text-gold-400">#<?= htmlspecialchars($row['emp_no']) ?></span>
                                <span class="text-slate-500">(ID <?= (int)$row['machine_user_id'] ?>: <?= htmlspecialchars($row['db_name'] ?? $row['calling_name']) ?>)</span>
                                <span>•</span>
                                <span><?= htmlspecialchars($row['designation']) ?></span>
                                <?= $commBadge ?>
                            </div>
                        </td>

                        <td class="py-3.5 px-3 text-right font-mono">
                            <div class="text-slate-200 font-semibold"><?= number_format($c['basic_salary'], 2) ?></div>
                            <div class="text-[10px] text-slate-400">Allow: +<?= number_format($allowTotal, 2) ?></div>
                        </td>

                        <td class="py-3.5 px-3 text-right font-mono">
                            <?php if ($c['commission_mode'] === 'treatment_10pct'): ?>
                                <div class="text-purple-300 font-semibold"><?= number_format($c['commission_amount'], 2) ?></div>
                                <div class="text-[10px] text-slate-400">10% of <?= number_format($c['treatment_sales_total'], 0) ?></div>
                            <?php elseif ($c['commission_mode'] === 'call_200'): ?>
                                <div class="text-blue-300 font-semibold"><?= number_format($c['commission_amount'], 2) ?></div>
                                <div class="text-[10px] text-slate-400"><?= (int)$c['call_count'] ?> calls × <?= number_format($c['commission_rate'], 0) ?></div>
                            <?php elseif ($c['additional_days_amount'] > 0): ?>
                                <div class="text-emerald-300 font-semibold"><?= number_format($c['additional_days_amount'], 2) ?></div>
                                <div class="text-[10px] text-slate-400">Extra: <?= number_format($c['additional_days_count'], 1) ?>d</div>
                            <?php else: ?>
                                <span class="text-slate-500">-</span>
                            <?php endif; ?>
                        </td>

                        <td class="py-3.5 px-3 text-right font-mono font-bold text-white">
                            <?= number_format($c['gross_salary'], 2) ?>
                        </td>

                        <!-- Transparent No-Pay Column -->
                        <td class="py-3.5 px-3 text-right font-mono">
                            <div class="<?= $c['nopay_amount'] > 0 ? 'text-rose-400 font-bold' : 'text-slate-400' ?>">
                                <?= $c['nopay_amount'] > 0 ? '-' . number_format($c['nopay_amount'], 2) : '0.00' ?>
                                <?php if ($c['nopay_days'] > 0): ?>
                                    <span class="text-[10px] text-rose-300">(<?= number_format($c['nopay_days'], 1) ?>d)</span>
                                <?php endif; ?>
                            </div>
                            <div class="text-[10px] text-amber-400/90" title="1-Day No-Pay Deduction Rate">
                                1 Day = <?= number_format($row['live_daily_rate'], 2) ?>
                            </div>
                            <?php if ($att['present_days'] > 0 || $att['nopay_days'] > 0): ?>
                                <div class="text-[9px] text-slate-500">
                                    Att: <?= number_format($att['present_days'], 0) ?>P / <?= number_format($att['leave_days'], 1) ?>L / <?= number_format($att['nopay_days'], 1) ?>NP
                                </div>
                            <?php endif; ?>
                        </td>

                        <!-- EPF 8% + Other Deductions Separate Visibility -->
                        <td class="py-3.5 px-3 text-right font-mono">
                            <div class="text-rose-300 font-semibold">
                                <?= $c['total_deductions'] > 0 ? '-' . number_format($c['total_deductions'], 2) : '-' ?>
                            </div>
                            <div class="text-[10px] text-slate-400 space-x-1.5">
                                <span>EPF 8%: <strong class="text-slate-300"><?= number_format($c['epf_employee_8'], 0) ?></strong></span>
                                <?php if ($c['other_deductions'] > 0): ?>
                                    <span>• Ded: <?= number_format($c['other_deductions'], 0) ?></span>
                                <?php endif; ?>
                                <?php if ($c['salary_advance'] > 0): ?>
                                    <span>• Adv: <?= number_format($c['salary_advance'], 0) ?></span>
                                <?php endif; ?>
                            </div>
                        </td>

                        <td class="py-3.5 px-3 text-right font-mono">
                            <div class="text-sm font-bold text-emerald-400"><?= number_format($c['net_salary'], 2) ?></div>
                            <?php if ($c['bonus'] > 0): ?>
                                <div class="text-[10px] text-gold-400">+Bonus <?= number_format($c['bonus'], 0) ?></div>
                            <?php endif; ?>
                        </td>

                        <td class="py-3.5 px-3 text-right font-mono text-[11px]">
                            <?php if ($c['epf_employer_enabled']): ?>
                                <div class="text-purple-300">EPF 12%: <?= number_format($c['epf_employer_12'], 2) ?></div>
                                <div class="text-slate-400">ETF 3%: <?= number_format($c['etf_employer_3'], 2) ?></div>
                            <?php else: ?>
                                <span class="text-slate-500">Exempt</span>
                            <?php endif; ?>
                        </td>

                        <td class="py-3.5 px-3 text-center">
                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-bold border <?= $statusBadge ?>">
                                <?= htmlspecialchars($row['status']) ?>
                            </span>
                        </td>

                        <td class="py-3.5 px-4 text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-1.5">
                                <button type="button" onclick='openSalaryModal(<?= $rowJson ?>)'
                                        class="px-3 py-1.5 rounded-lg bg-gold-500/20 hover:bg-gold-500 text-gold-400 hover:text-slate-950 border border-gold-500/30 font-bold text-[11px] transition-all">
                                    <i class="fa-solid fa-pen-to-square mr-1"></i>Enter / Edit
                                </button>
                                <a href="payslip_pdf.php?employee_id=<?= $row['employee_id'] ?>&month=<?= urlencode($monthParam) ?>" target="_blank"
                                   class="px-2.5 py-1.5 rounded-lg bg-rose-500/15 hover:bg-rose-500 text-rose-300 hover:text-white border border-rose-500/30 font-bold text-[11px] transition-all"
                                   title="Preview &amp; Download Luxury PDF Pay Slip">
                                    <i class="fa-solid fa-file-pdf"></i> PDF
                                </a>
                                <form method="POST" class="inline" onsubmit="return confirm('Remove <?= htmlspecialchars(addslashes($row['payslip_name'])) ?> (#<?= htmlspecialchars(addslashes($row['emp_no'])) ?>) from <?= htmlspecialchars($monthLabel) ?> Payroll list?');">
                                    <input type="hidden" name="action" value="remove_from_payroll">
                                    <input type="hidden" name="month" value="<?= htmlspecialchars($monthParam) ?>">
                                    <input type="hidden" name="employee_id" value="<?= (int)$row['employee_id'] ?>">
                                    <button type="submit" class="px-2 py-1.5 rounded-lg bg-slate-800 hover:bg-rose-600 text-slate-400 hover:text-white border border-slate-700 text-[11px] transition-all"
                                            title="Remove from Payroll list">
                                        <i class="fa-solid fa-trash-can"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="bg-slate-950/90 border-t-2 border-gold-500/30 font-mono text-xs font-bold">
                        <td class="py-3.5 px-4 font-sans text-gold-400 uppercase tracking-wider">Monthly Totals (<?= count($payrollRows) ?> Staff)</td>
                        <td class="py-3.5 px-3 text-right text-slate-300">—</td>
                        <td class="py-3.5 px-3 text-right text-amber-400"><?= number_format($kpiComm, 2) ?></td>
                        <td class="py-3.5 px-3 text-right text-white"><?= number_format($kpiGross, 2) ?></td>
                        <td class="py-3.5 px-3 text-right text-rose-400">-<?= number_format($kpiNopay, 2) ?></td>
                        <td class="py-3.5 px-3 text-right text-rose-300">-<?= number_format($kpiDed, 2) ?></td>
                        <td class="py-3.5 px-3 text-right text-emerald-400 text-sm"><?= number_format($kpiNet, 2) ?></td>
                        <td class="py-3.5 px-3 text-right text-purple-300"><?= number_format($kpiEpf12 + $kpiEtf3, 2) ?></td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<!-- ========================================================================= -->
<!-- INTERACTIVE SALARY ENTRY & CALCULATOR MODAL                               -->
<!-- ========================================================================= -->
<div id="salaryModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-3 sm:p-4 bg-slate-950/85 backdrop-blur-sm overflow-y-auto">
    <div class="relative w-full max-w-4xl rounded-3xl bg-slate-900 border border-gold-500/40 shadow-2xl overflow-hidden my-auto">
        <!-- Modal Header -->
        <div class="px-6 py-4 bg-gradient-to-r from-slate-950 via-slate-900 to-slate-950 border-b border-slate-800 flex items-center justify-between">
            <div>
                <div class="text-[10px] font-bold uppercase tracking-widest text-gold-400"><?= htmlspecialchars($monthLabel) ?> • Salary Calculator</div>
                <h3 id="modalTitleName" class="text-lg font-serif font-bold text-white">Enter Employee Salary</h3>
            </div>
            <button type="button" onclick="closeSalaryModal()" class="w-9 h-9 rounded-full bg-slate-800 hover:bg-slate-700 text-slate-300 flex items-center justify-center">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form method="POST" id="salaryEntryForm" class="max-h-[82vh] overflow-y-auto">
            <input type="hidden" name="action" value="save_salary_record">
            <input type="hidden" name="month" value="<?= htmlspecialchars($monthParam) ?>">
            <input type="hidden" name="employee_id" id="f_employee_id">
            <input type="hidden" name="open_pdf_after" id="f_open_pdf_after" value="0">

            <div class="p-5 sm:p-6 grid grid-cols-1 lg:grid-cols-2 gap-5 text-xs">

                <!-- LEFT COLUMN: IDENTITY + EARNINGS + COMMISSIONS -->
                <div class="space-y-4">
                    <div class="p-4 rounded-2xl bg-slate-950/60 border border-slate-800 space-y-3">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-gold-400 flex items-center gap-2">
                            <i class="fa-solid fa-id-card"></i> Employee Details on Pay Slip
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div class="sm:col-span-2">
                                <label class="block text-[11px] text-slate-400 mb-1 font-medium">Full Name on Pay Slip</label>
                                <input type="text" name="payslip_name" id="f_payslip_name" required
                                       class="w-full px-3 py-2 rounded-xl bg-slate-900 border border-slate-700 text-white font-semibold">
                            </div>
                            <div>
                                <label class="block text-[11px] text-slate-400 mb-1 font-medium">EPF No.</label>
                                <input type="text" name="epf_no" id="f_epf_no" placeholder="Optional"
                                       class="w-full px-3 py-2 rounded-xl bg-slate-900 border border-slate-700 text-white font-mono">
                            </div>
                        </div>
                    </div>

                    <!-- Partial Month / Resignation Pro-Rata Date Selector -->
                    <div class="p-4 rounded-2xl bg-sky-500/5 border border-sky-500/30 space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-sky-300 flex items-center gap-1.5">
                                <i class="fa-solid fa-calendar-day"></i> Pay Period Dates (Resignation / Pro-Rata)
                            </span>
                            <span id="lbl_period_days" class="px-2 py-0.5 rounded-full bg-sky-500/20 text-sky-200 border border-sky-500/30 text-[10px] font-bold font-mono">
                                <?= $daysInMonth ?> / <?= $daysInMonth ?> Days (100%)
                            </span>
                        </div>
                        <div class="grid grid-cols-2 gap-2.5">
                            <div>
                                <label class="block text-[10px] text-slate-400 mb-1">From Date</label>
                                <input type="date" name="pay_period_start" id="f_period_start"
                                       min="<?= $monthStartStr ?>" max="<?= $monthEndStr ?>" value="<?= $monthStartStr ?>"
                                       onchange="onPeriodDatesChanged()"
                                       class="w-full px-2.5 py-1.5 rounded-xl bg-slate-900 border border-sky-500/40 text-white font-mono text-xs">
                            </div>
                            <div>
                                <label class="block text-[10px] text-slate-400 mb-1">To Date (e.g. Last Working Day)</label>
                                <input type="date" name="pay_period_end" id="f_period_end"
                                       min="<?= $monthStartStr ?>" max="<?= $monthEndStr ?>" value="<?= $monthEndStr ?>"
                                       onchange="onPeriodDatesChanged()"
                                       class="w-full px-2.5 py-1.5 rounded-xl bg-slate-900 border border-sky-500/40 text-white font-mono text-xs">
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 pt-0.5">
                            <button type="button" onclick="applyProRataSalary()"
                                    class="px-3 py-1.5 rounded-lg bg-sky-600 hover:bg-sky-500 text-white font-bold text-[11px] transition-all flex items-center gap-1.5">
                                <i class="fa-solid fa-calculator"></i>
                                <span id="btn_prorata_label">Apply Pro-Rata Salary</span>
                            </button>
                            <button type="button" onclick="resetFullMonthSalary()"
                                    class="px-2.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 font-semibold text-[11px] border border-slate-700">
                                Full Month (<?= $daysInMonth ?>d)
                            </button>
                            <span id="lbl_period_sync_msg" class="text-[10px] text-sky-300/90"></span>
                        </div>
                    </div>

                    <!-- Fixed Earnings -->
                    <div class="p-4 rounded-2xl bg-slate-950/60 border border-slate-800 space-y-3">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-400 flex items-center gap-2">
                            <i class="fa-solid fa-sack-dollar"></i> Monthly Fixed Earnings (LKR)
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[11px] text-slate-400 mb-1">Basic Salary *</label>
                                <input type="number" step="0.01" min="0" name="basic_salary" id="f_basic" oninput="recalcModal()"
                                       class="w-full px-3 py-2 rounded-xl bg-slate-900 border border-slate-700 text-white font-mono font-semibold">
                            </div>
                            <div>
                                <label class="block text-[11px] text-slate-400 mb-1">Traveling Allowance</label>
                                <input type="number" step="0.01" min="0" name="traveling_allowance" id="f_traveling" oninput="recalcModal()"
                                       class="w-full px-3 py-2 rounded-xl bg-slate-900 border border-slate-700 text-white font-mono">
                            </div>
                            <div>
                                <label class="block text-[11px] text-slate-400 mb-1">Attendance Allowance</label>
                                <input type="number" step="0.01" min="0" name="attendance_allowance" id="f_attendance" oninput="recalcModal()"
                                       class="w-full px-3 py-2 rounded-xl bg-slate-900 border border-slate-700 text-white font-mono">
                            </div>
                            <div>
                                <label class="block text-[11px] text-slate-400 mb-1">Other Allowance</label>
                                <input type="number" step="0.01" min="0" name="other_allowance" id="f_other_allow" oninput="recalcModal()"
                                       class="w-full px-3 py-2 rounded-xl bg-slate-900 border border-slate-700 text-white font-mono">
                            </div>
                        </div>
                    </div>

                    <!-- Smart Commission & Additional Days Card -->
                    <div class="p-4 rounded-2xl bg-purple-500/5 border border-purple-500/25 space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-purple-300 flex items-center gap-2">
                                <i class="fa-solid fa-percent"></i> Commission / Incentives
                            </span>
                            <select name="commission_mode" id="f_comm_mode" onchange="toggleCommissionFields(); recalcModal();"
                                    class="px-2.5 py-1 rounded-lg bg-slate-900 border border-purple-500/30 text-purple-200 text-[11px] font-semibold">
                                <option value="treatment_10pct">Treatment Commission (10%)</option>
                                <option value="call_200">Call Commission (LKR 200 / Call)</option>
                                <option value="additional_days">Additional Days Only</option>
                                <option value="none">No Commission</option>
                            </select>
                        </div>

                        <!-- Mode 1: Treatment 10% (Nisali & Sonali) -->
                        <div id="box_treatment_10pct" class="hidden space-y-2.5">
                            <div class="grid grid-cols-3 gap-2.5">
                                <div class="col-span-2">
                                    <label class="block text-[11px] text-purple-200 mb-1 font-semibold">Treatment Sales Total (LKR)</label>
                                    <input type="number" step="0.01" min="0" name="treatment_sales_total" id="f_treat_total" oninput="recalcModal()" placeholder="e.g. 38000"
                                           class="w-full px-3 py-2 rounded-xl bg-slate-900 border border-purple-500/40 text-white font-mono font-bold">
                                </div>
                                <div>
                                    <label class="block text-[11px] text-slate-400 mb-1">Rate (%)</label>
                                    <input type="number" step="0.1" min="0" id="f_treat_rate" value="10" oninput="syncCommRate(); recalcModal();"
                                           class="w-full px-3 py-2 rounded-xl bg-slate-900 border border-slate-700 text-white font-mono">
                                </div>
                            </div>
                            <!-- Quick Treatment Adder -->
                            <div class="flex items-center gap-2">
                                <input type="text" id="quickTreatAdder" placeholder="Quick sum: e.g. 15000+12000+11000"
                                       class="flex-1 px-2.5 py-1.5 rounded-lg bg-slate-950 border border-slate-700 text-[11px] text-slate-200 font-mono">
                                <button type="button" onclick="applyQuickTreatmentSum()"
                                        class="px-3 py-1.5 rounded-lg bg-purple-600 hover:bg-purple-500 text-white font-bold text-[11px]">= Total</button>
                            </div>
                            <div class="flex items-center justify-between px-3 py-2 rounded-xl bg-purple-500/15 border border-purple-500/30">
                                <span class="text-purple-200 font-semibold">Calculated 10% Commission:</span>
                                <span id="lbl_treat_comm" class="font-mono font-bold text-sm text-purple-300">LKR 0.00</span>
                            </div>
                        </div>

                        <!-- Mode 2: Call Incentive LKR 200 (Kishani) -->
                        <div id="box_call_200" class="hidden space-y-2.5">
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[11px] text-blue-200 mb-1 font-semibold">Total Calls Received / Completed</label>
                                    <input type="number" step="1" min="0" name="call_count" id="f_call_count" oninput="recalcModal()" placeholder="e.g. 19"
                                           class="w-full px-3 py-2 rounded-xl bg-slate-900 border border-blue-500/40 text-white font-mono font-bold">
                                </div>
                                <div>
                                    <label class="block text-[11px] text-slate-400 mb-1">Per Call Rate (LKR)</label>
                                    <input type="number" step="1" min="0" id="f_call_rate" value="200" oninput="syncCommRate(); recalcModal();"
                                           class="w-full px-3 py-2 rounded-xl bg-slate-900 border border-slate-700 text-white font-mono">
                                </div>
                            </div>
                            <!-- Quick Call Count Adder -->
                            <div class="flex items-center gap-2">
                                <input type="text" id="quickCallAdder" placeholder="Quick add calls: e.g. 5+4+6+4"
                                       class="flex-1 px-2.5 py-1.5 rounded-lg bg-slate-950 border border-slate-700 text-[11px] text-slate-200 font-mono">
                                <button type="button" onclick="applyQuickCallSum()"
                                        class="px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-500 text-white font-bold text-[11px]">= Calls</button>
                            </div>
                            <div class="flex items-center justify-between px-3 py-2 rounded-xl bg-blue-500/15 border border-blue-500/30">
                                <span class="text-blue-200 font-semibold">Calculated Call Commission:</span>
                                <span id="lbl_call_comm" class="font-mono font-bold text-sm text-blue-300">LKR 0.00</span>
                            </div>
                        </div>

                        <input type="hidden" name="commission_rate" id="f_comm_rate" value="0">
                        <input type="hidden" name="commission_amount" id="f_comm_amount" value="0">

                        <!-- Additional Days (always accessible for overtime/extra shift days) -->
                        <div class="grid grid-cols-3 gap-2.5 pt-1 border-t border-slate-800/80">
                            <div>
                                <label class="block text-[11px] text-slate-400 mb-1">Additional Days</label>
                                <input type="number" step="0.5" min="0" name="additional_days_count" id="f_add_days_cnt" oninput="autoCalcAddDays()"
                                       class="w-full px-3 py-1.5 rounded-xl bg-slate-900 border border-slate-700 text-white font-mono">
                            </div>
                            <div class="col-span-2">
                                <label class="block text-[11px] text-slate-400 mb-1">Additional Days Pay (LKR)</label>
                                <input type="number" step="0.01" min="0" name="additional_days_amount" id="f_add_days_amt" oninput="recalcModal()"
                                       class="w-full px-3 py-1.5 rounded-xl bg-slate-900 border border-slate-700 text-white font-mono">
                            </div>
                        </div>

                        <!-- Bonus -->
                        <div>
                            <label class="block text-[11px] text-gold-400 mb-1 font-semibold">Bonus (Added after Deductions — LKR)</label>
                            <input type="number" step="0.01" min="0" name="bonus" id="f_bonus" oninput="recalcModal()"
                                   class="w-full px-3 py-2 rounded-xl bg-slate-900 border border-gold-500/30 text-gold-300 font-mono">
                        </div>
                    </div>
                </div>

                <!-- RIGHT COLUMN: NO-PAY INSPECTOR + DEDUCTIONS + EPF/ETF -->
                <div class="space-y-4">
                    <!-- Attendance & No-Pay Inspector -->
                    <div class="p-4 rounded-2xl bg-amber-500/5 border border-amber-500/30 space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-amber-400 flex items-center gap-2">
                                <i class="fa-solid fa-calendar-xmark"></i> No-Pay Deduction Calculator
                            </span>
                            <button type="button" onclick="applyAutoNopay()" class="px-2.5 py-1 rounded-lg bg-amber-500/20 hover:bg-amber-500 text-amber-300 hover:text-slate-950 font-bold text-[10px] transition-all">
                                Use Auto Attendance (<span id="lbl_auto_np_days">0</span>d)
                            </button>
                        </div>

                        <!-- Live Attendance Pills -->
                        <div class="grid grid-cols-4 gap-2 text-center">
                            <div class="p-2 rounded-xl bg-slate-950/80 border border-slate-800">
                                <div id="att_present" class="font-bold text-emerald-400 text-sm">0</div>
                                <div class="text-[9px] uppercase text-slate-400">Present</div>
                            </div>
                            <div class="p-2 rounded-xl bg-slate-950/80 border border-slate-800">
                                <div id="att_leave" class="font-bold text-blue-400 text-sm">0</div>
                                <div class="text-[9px] uppercase text-slate-400">Paid Leave</div>
                            </div>
                            <div class="p-2 rounded-xl bg-slate-950/80 border border-slate-800">
                                <div id="att_nopay" class="font-bold text-rose-400 text-sm">0</div>
                                <div class="text-[9px] uppercase text-slate-400">Auto No-Pay</div>
                            </div>
                            <div class="p-2 rounded-xl bg-slate-950/80 border border-slate-800">
                                <div id="att_late" class="font-bold text-amber-400 text-sm">0m</div>
                                <div class="text-[9px] uppercase text-slate-400">Total Late</div>
                            </div>
                        </div>

                        <div class="grid grid-cols-3 gap-2.5">
                            <div>
                                <label class="block text-[11px] text-slate-400 mb-1">No-Pay Days</label>
                                <input type="number" step="0.5" min="0" name="nopay_days" id="f_nopay_days" oninput="calcNopayFromDays()"
                                       class="w-full px-3 py-2 rounded-xl bg-slate-900 border border-rose-500/40 text-white font-mono font-bold">
                            </div>
                            <div>
                                <label class="block text-[11px] text-slate-400 mb-1">1-Day Rate (LKR)</label>
                                <input type="number" step="0.01" min="0" name="nopay_daily_rate" id="f_nopay_rate" oninput="calcNopayFromDays()"
                                       class="w-full px-3 py-2 rounded-xl bg-slate-900 border border-slate-700 text-amber-300 font-mono">
                            </div>
                            <div>
                                <label class="block text-[11px] text-rose-300 mb-1 font-semibold">No-Pay Cut (LKR)</label>
                                <input type="number" step="0.01" min="0" name="nopay_amount" id="f_nopay_amount" oninput="recalcModal()"
                                       class="w-full px-3 py-2 rounded-xl bg-slate-900 border border-rose-500/40 text-rose-400 font-mono font-bold">
                            </div>
                        </div>
                    </div>

                    <!-- Deductions & Statutory EPF / ETF -->
                    <div class="p-4 rounded-2xl bg-slate-950/60 border border-slate-800 space-y-3">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-rose-400 flex items-center gap-2">
                            <i class="fa-solid fa-file-invoice-dollar"></i> Deductions &amp; EPF / ETF
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[11px] text-slate-400 mb-1">Other Deductions (LKR)</label>
                                <input type="number" step="0.01" min="0" name="other_deductions" id="f_other_ded" oninput="recalcModal()"
                                       class="w-full px-3 py-2 rounded-xl bg-slate-900 border border-slate-700 text-white font-mono">
                            </div>
                            <div>
                                <label class="block text-[11px] text-slate-400 mb-1">Salary Advance (LKR)</label>
                                <input type="number" step="0.01" min="0" name="salary_advance" id="f_advance" oninput="recalcModal()"
                                       class="w-full px-3 py-2 rounded-xl bg-slate-900 border border-slate-700 text-white font-mono">
                            </div>
                        </div>

                        <div>
                            <label class="block text-[11px] text-slate-400 mb-1">Deduction Note / Remarks (Optional)</label>
                            <input type="text" name="other_deductions_note" id="f_other_ded_note" placeholder="e.g. Staff loan installment / Uniform"
                                   class="w-full px-3 py-1.5 rounded-xl bg-slate-900 border border-slate-700 text-slate-200">
                        </div>

                        <!-- EPF 8% Employee Toggle -->
                        <div class="p-3 rounded-xl bg-slate-900 border border-slate-700/80 flex items-center justify-between">
                            <label class="flex items-center gap-2.5 cursor-pointer select-none">
                                <input type="checkbox" name="epf_employee_enabled" id="f_epf_emp_on" value="1" onchange="recalcModal()"
                                       class="w-4 h-4 rounded accent-rose-500">
                                <div>
                                    <span class="font-bold text-slate-200 block">EPF 8% (Employee Deduction)</span>
                                    <span class="text-[10px] text-slate-400">Deducted from Gross Salary (8% of Basic)</span>
                                </div>
                            </label>
                            <span id="lbl_epf_8" class="font-mono font-bold text-rose-400 text-sm">LKR 0.00</span>
                        </div>

                        <!-- Employer EPF 12% + ETF 3% Toggle -->
                        <div class="p-3 rounded-xl bg-purple-500/10 border border-purple-500/25 space-y-2">
                            <label class="flex items-center gap-2.5 cursor-pointer select-none">
                                <input type="checkbox" name="epf_employer_enabled" id="f_epf_co_on" value="1" onchange="recalcModal()"
                                       class="w-4 h-4 rounded accent-purple-500">
                                <div>
                                    <span class="font-bold text-purple-200 block">Employer Statutory Contributions (EPF 12% + ETF 3%)</span>
                                    <span class="text-[10px] text-slate-400">Shown separately on slip (NOT deducted from Net Salary)</span>
                                </div>
                            </label>
                            <div class="grid grid-cols-2 gap-2 pt-1 font-mono text-[11px]">
                                <div class="px-2.5 py-1.5 rounded-lg bg-slate-950/70 flex justify-between">
                                    <span class="text-slate-400">EPF 12%:</span>
                                    <strong id="lbl_epf_12" class="text-purple-300">0.00</strong>
                                </div>
                                <div class="px-2.5 py-1.5 rounded-lg bg-slate-950/70 flex justify-between">
                                    <span class="text-slate-400">ETF 3%:</span>
                                    <strong id="lbl_etf_3" class="text-purple-300">0.00</strong>
                                </div>
                            </div>
                        </div>

                        <!-- Status & Save Profile Option -->
                        <div class="grid grid-cols-2 gap-3 pt-1">
                            <div>
                                <label class="block text-[11px] text-slate-400 mb-1">Slip Status</label>
                                <select name="status" id="f_status" class="w-full px-3 py-2 rounded-xl bg-slate-900 border border-slate-700 text-white font-semibold">
                                    <option value="Draft">Draft</option>
                                    <option value="Finalized">Finalized</option>
                                    <option value="Paid">Paid</option>
                                </select>
                            </div>
                            <div class="flex items-end pb-1.5">
                                <label class="flex items-center gap-2 cursor-pointer text-[11px] text-slate-300">
                                    <input type="checkbox" name="update_profile" id="f_update_profile" value="1" checked class="w-4 h-4 rounded accent-gold-500">
                                    <span>Save base salary for next months</span>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Live Calculation Footer -->
            <div class="px-6 py-4 bg-slate-950 border-t border-gold-500/30 flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div class="flex flex-wrap items-center gap-4 font-mono text-xs">
                    <div>
                        <span class="block text-[10px] text-slate-400 font-sans uppercase">Gross Salary</span>
                        <strong id="sum_gross" class="text-white text-sm">LKR 0.00</strong>
                    </div>
                    <div class="text-slate-600">−</div>
                    <div>
                        <span class="block text-[10px] text-slate-400 font-sans uppercase">Total Deductions</span>
                        <strong id="sum_ded" class="text-rose-400 text-sm">LKR 0.00</strong>
                    </div>
                    <div class="text-slate-600">=</div>
                    <div class="px-3.5 py-1.5 rounded-xl bg-emerald-500/15 border border-emerald-500/40">
                        <span class="block text-[10px] text-emerald-300 font-sans uppercase font-bold">Net Payable</span>
                        <strong id="sum_net" class="text-emerald-400 text-base">LKR 0.00</strong>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" onclick="closeSalaryModal()" class="px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 font-semibold text-xs">
                        Cancel
                    </button>
                    <button type="submit" onclick="document.getElementById('f_open_pdf_after').value='0';"
                            class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs shadow-lg">
                        <i class="fa-solid fa-floppy-disk mr-1.5"></i>Save Salary
                    </button>
                    <button type="submit" onclick="document.getElementById('f_open_pdf_after').value='1';"
                            class="px-5 py-2.5 rounded-xl bg-gradient-to-r from-amber-500 to-gold-600 hover:from-amber-400 hover:to-gold-500 text-slate-950 font-bold text-xs shadow-lg">
                        <i class="fa-solid fa-file-pdf mr-1.5"></i>Save &amp; Open PDF
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- ========================================================================= -->
<!-- MODAL: ADD ANOTHER ACTIVE EMPLOYEE TO PAYROLL                             -->
<!-- ========================================================================= -->
<?php if (!empty($unconfiguredStaff)): ?>
<div id="addStaffModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 bg-slate-950/85 backdrop-blur-sm">
    <div class="w-full max-w-md rounded-3xl bg-slate-900 border border-gold-500/40 shadow-2xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
            <h3 class="font-serif font-bold text-white text-base">Add Staff Member to Payroll</h3>
            <button type="button" onclick="document.getElementById('addStaffModal').classList.add('hidden')" class="text-slate-400 hover:text-white"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <form method="POST" class="p-5 space-y-3.5 text-xs">
            <input type="hidden" name="action" value="add_staff_profile">
            <input type="hidden" name="month" value="<?= htmlspecialchars($monthParam) ?>">
            <div>
                <label class="block text-slate-400 mb-1 font-medium">Select Employee *</label>
                <select name="employee_id" id="add_emp_select" required onchange="onAddEmpChange()" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white">
                    <?php foreach ($unconfiguredStaff as $us): ?>
                        <option value="<?= (int)$us['id'] ?>" data-name="<?= htmlspecialchars($us['name'] ?: $us['calling_name']) ?>">
                            #<?= htmlspecialchars($us['emp_no']) ?> (ID <?= (int)$us['machine_user_id'] ?>) — <?= htmlspecialchars($us['name'] ?: $us['calling_name']) ?> (<?= htmlspecialchars($us['designation']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-slate-400 mb-1">Payslip Full Name</label>
                    <input type="text" name="payslip_name" id="add_payslip_name" placeholder="e.g. Nisali Nadunya" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white">
                </div>
                <div>
                    <label class="block text-amber-400 mb-1 font-semibold">Quick Preset (Optional)</label>
                    <select id="add_preset" onchange="applyAddStaffPreset()" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-amber-500/40 text-amber-200">
                        <option value="">— Custom —</option>
                        <option value="nisali">Nisali Nadunya (30k/30k/40k + 10%)</option>
                        <option value="sonali">Neluka Sonali (30k/40k/20k/20k + 10%)</option>
                        <option value="kishani">Kishani (30k/15k/10k + Rs.200/Call)</option>
                        <option value="pavithra">Pavithra Darshan (30k/22.4k)</option>
                        <option value="duminda">Duminda Kumara (30k/30k/20k)</option>
                        <option value="lakshana">Lakshana (30k/40k/10k)</option>
                        <option value="gayathri">Gayathri (30k/20k, No EPF)</option>
                        <option value="gayanika">Dr. Gayanika (80k/50k/120k, No EPF)</option>
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-slate-400 mb-1">Basic Salary</label>
                    <input type="number" step="0.01" name="basic_salary" id="add_basic" value="30000" required class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white font-mono">
                </div>
                <div>
                    <label class="block text-slate-400 mb-1">Traveling Allow.</label>
                    <input type="number" step="0.01" name="traveling_allowance" id="add_trav" value="0" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white font-mono">
                </div>
                <div>
                    <label class="block text-slate-400 mb-1">Attendance Allow.</label>
                    <input type="number" step="0.01" name="attendance_allowance" id="add_att" value="0" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white font-mono">
                </div>
                <div>
                    <label class="block text-slate-400 mb-1">Other Allow.</label>
                    <input type="number" step="0.01" name="other_allowance" id="add_oth" value="0" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white font-mono">
                </div>
            </div>
            <div>
                <label class="block text-slate-400 mb-1">Incentive / Commission Type</label>
                <select name="commission_mode" id="add_comm_mode" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white">
                    <option value="additional_days">Additional Days</option>
                    <option value="treatment_10pct">Treatment Commission (10%)</option>
                    <option value="call_200">Call Commission (LKR 200/Call)</option>
                    <option value="none">None</option>
                </select>
            </div>
            <div class="flex items-center gap-4 pt-1">
                <label class="flex items-center gap-2 text-slate-300 cursor-pointer">
                    <input type="checkbox" name="epf_employee_enabled" id="add_epf_emp" value="1" checked class="accent-gold-500"> EPF 8% (Emp)
                </label>
                <label class="flex items-center gap-2 text-slate-300 cursor-pointer">
                    <input type="checkbox" name="epf_employer_enabled" id="add_epf_co" value="1" checked class="accent-purple-500"> EPF 12% &amp; ETF 3%
                </label>
            </div>
            <div class="flex justify-end gap-2 pt-3 border-t border-slate-800">
                <button type="button" onclick="document.getElementById('addStaffModal').classList.add('hidden')" class="px-4 py-2 rounded-xl bg-slate-800 text-slate-300 font-semibold">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-gold-500 hover:bg-gold-400 text-slate-950 font-bold">Add to Payroll</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
const NOPAY_BASIS   = <?= json_encode($nopayBasis) ?>;
const NOPAY_DIVISOR = <?= (int)$nopayDivisor ?>;
const MONTH_PARAM   = <?= json_encode($monthParam) ?>;
const MONTH_START   = <?= json_encode($monthStartStr) ?>;
const MONTH_END     = <?= json_encode($monthEndStr) ?>;
const DAYS_IN_MONTH = <?= (int)$daysInMonth ?>;
let currentModalRow = null;

function applyAddStaffPreset() {
    const p = document.getElementById('add_preset').value;
    const presets = {
        nisali:   { name: 'Nisali Nadunya',       basic: 30000, trav: 30000, att: 40000, oth: 0,      cm: 'treatment_10pct', e8: true,  e12: true },
        sonali:   { name: 'Neluka Sonali',        basic: 30000, trav: 40000, att: 20000, oth: 20000,  cm: 'treatment_10pct', e8: true,  e12: true },
        kishani:  { name: 'Kishani',              basic: 30000, trav: 15000, att: 10000, oth: 0,      cm: 'call_200',        e8: false, e12: true },
        pavithra: { name: 'Pavithra Darshan',     basic: 30000, trav: 22400, att: 0,     oth: 0,      cm: 'additional_days', e8: true,  e12: true },
        duminda:  { name: 'Duminda Kumara',       basic: 30000, trav: 30000, att: 0,     oth: 20000,  cm: 'additional_days', e8: true,  e12: true },
        lakshana: { name: 'Lakshana',             basic: 30000, trav: 40000, att: 10000, oth: 0,      cm: 'additional_days', e8: true,  e12: true },
        gayathri: { name: 'Gayathri',             basic: 30000, trav: 20000, att: 0,     oth: 0,      cm: 'additional_days', e8: false, e12: false },
        gayanika: { name: 'Dr. Gayanika Prasangi',basic: 80000, trav: 50000, att: 0,     oth: 120000, cm: 'additional_days', e8: false, e12: false }
    };
    const cfg = presets[p];
    if (!cfg) return;
    document.getElementById('add_payslip_name').value = cfg.name;
    document.getElementById('add_basic').value = cfg.basic;
    document.getElementById('add_trav').value  = cfg.trav;
    document.getElementById('add_att').value   = cfg.att;
    document.getElementById('add_oth').value   = cfg.oth;
    document.getElementById('add_comm_mode').value = cfg.cm;
    document.getElementById('add_epf_emp').checked = cfg.e8;
    document.getElementById('add_epf_co').checked  = cfg.e12;
}

function onAddEmpChange() {
    const sel = document.getElementById('add_emp_select');
    const opt = sel && sel.options[sel.selectedIndex];
    const nameInput = document.getElementById('add_payslip_name');
    if (opt && nameInput && !nameInput.value) {
        nameInput.value = opt.getAttribute('data-name') || '';
    }
}

function fmtLkr(n) {
    return 'LKR ' + (Number(n) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
function fmtNum(n) {
    return (Number(n) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function openSalaryModal(row) {
    currentModalRow = row;
    const c = row.calc;
    const att = row.live_att || {};

    document.getElementById('modalTitleName').innerText = row.payslip_name + ' (#' + row.emp_no + ')';
    document.getElementById('f_employee_id').value = row.employee_id;
    document.getElementById('f_payslip_name').value = row.payslip_name;
    document.getElementById('f_epf_no').value = row.epf_no || '';

    document.getElementById('f_basic').value = Number(c.basic_salary || 0).toFixed(2);
    document.getElementById('f_traveling').value = Number(c.traveling_allowance || 0).toFixed(2);
    document.getElementById('f_attendance').value = Number(c.attendance_allowance || 0).toFixed(2);
    document.getElementById('f_other_allow').value = Number(c.other_allowance || 0).toFixed(2);

    document.getElementById('f_comm_mode').value = c.commission_mode || 'additional_days';
    document.getElementById('f_treat_total').value = Number(c.treatment_sales_total || 0) > 0 ? Number(c.treatment_sales_total).toFixed(2) : '';
    document.getElementById('f_treat_rate').value = (c.commission_mode === 'treatment_10pct' && Number(c.commission_rate) > 0) ? Number(c.commission_rate) : 10;
    document.getElementById('f_call_count').value = Number(c.call_count || 0) > 0 ? parseInt(c.call_count, 10) : '';
    document.getElementById('f_call_rate').value = (c.commission_mode === 'call_200' && Number(c.commission_rate) > 0) ? Number(c.commission_rate) : 200;
    document.getElementById('quickTreatAdder').value = '';
    const qCall = document.getElementById('quickCallAdder');
    if (qCall) qCall.value = '';

    // Pay Period Dates (Resignation / Pro-Rata)
    document.getElementById('f_period_start').value = row.pay_period_start || MONTH_START;
    document.getElementById('f_period_end').value   = row.pay_period_end || MONTH_END;
    document.getElementById('lbl_period_sync_msg').innerText = '';
    updatePeriodBadge();
    const isPartial = (document.getElementById('f_period_start').value !== MONTH_START || document.getElementById('f_period_end').value !== MONTH_END);
    document.getElementById('f_update_profile').checked = !isPartial;

    document.getElementById('f_add_days_cnt').value = Number(c.additional_days_count || 0);
    document.getElementById('f_add_days_amt').value = Number(c.additional_days_amount || 0).toFixed(2);
    document.getElementById('f_bonus').value = Number(c.bonus || 0).toFixed(2);

    // Attendance Pills
    document.getElementById('att_present').innerText = Number(att.present_days || 0);
    document.getElementById('att_leave').innerText   = Number(att.leave_days || 0);
    document.getElementById('att_nopay').innerText   = Number(att.nopay_days || 0);
    document.getElementById('att_late').innerText    = (parseInt(att.late_mins || 0, 10)) + 'm';
    document.getElementById('lbl_auto_np_days').innerText = Number(att.nopay_days || 0);

    document.getElementById('f_nopay_days').value   = Number(c.nopay_days || 0);
    document.getElementById('f_nopay_rate').value   = Number(c.nopay_daily_rate || row.live_daily_rate || 0).toFixed(2);
    document.getElementById('f_nopay_amount').value = Number(c.nopay_amount || 0).toFixed(2);

    document.getElementById('f_other_ded').value      = Number(c.other_deductions || 0).toFixed(2);
    document.getElementById('f_other_ded_note').value = row.other_deductions_note || '';
    document.getElementById('f_advance').value        = Number(c.salary_advance || 0).toFixed(2);

    document.getElementById('f_epf_emp_on').checked = !!Number(c.epf_employee_enabled);
    document.getElementById('f_epf_co_on').checked  = !!Number(c.epf_employer_enabled);
    document.getElementById('f_status').value       = (row.status === 'Not Saved') ? 'Finalized' : row.status;

    toggleCommissionFields();
    recalcModal();
    document.getElementById('salaryModal').classList.remove('hidden');
}

function closeSalaryModal() {
    document.getElementById('salaryModal').classList.add('hidden');
}

function toggleCommissionFields() {
    const mode = document.getElementById('f_comm_mode').value;
    document.getElementById('box_treatment_10pct').classList.toggle('hidden', mode !== 'treatment_10pct');
    document.getElementById('box_call_200').classList.toggle('hidden', mode !== 'call_200');
    syncCommRate();
}

function syncCommRate() {
    const mode = document.getElementById('f_comm_mode').value;
    if (mode === 'treatment_10pct') {
        document.getElementById('f_comm_rate').value = parseFloat(document.getElementById('f_treat_rate').value) || 10;
    } else if (mode === 'call_200') {
        document.getElementById('f_comm_rate').value = parseFloat(document.getElementById('f_call_rate').value) || 200;
    } else {
        document.getElementById('f_comm_rate').value = 0;
    }
}

function applyQuickTreatmentSum() {
    const expr = (document.getElementById('quickTreatAdder').value || '').replace(/[^0-9.+]/g, '');
    if (!expr) return;
    const total = expr.split('+').reduce((acc, part) => acc + (parseFloat(part) || 0), 0);
    document.getElementById('f_treat_total').value = total.toFixed(2);
    recalcModal();
}

function applyQuickCallSum() {
    const expr = (document.getElementById('quickCallAdder').value || '').replace(/[^0-9+]/g, '');
    if (!expr) return;
    const total = expr.split('+').reduce((acc, part) => acc + (parseInt(part, 10) || 0), 0);
    document.getElementById('f_call_count').value = total;
    recalcModal();
}

function getSelectedPeriodDays() {
    const s = document.getElementById('f_period_start').value || MONTH_START;
    const e = document.getElementById('f_period_end').value || MONTH_END;
    const d1 = new Date(s + 'T00:00:00');
    const d2 = new Date(e + 'T00:00:00');
    if (isNaN(d1) || isNaN(d2) || d2 < d1) return DAYS_IN_MONTH;
    return Math.round((d2 - d1) / 86400000) + 1;
}

function updatePeriodBadge() {
    const selDays = getSelectedPeriodDays();
    const pct = Math.round((selDays / DAYS_IN_MONTH) * 1000) / 10;
    document.getElementById('lbl_period_days').innerText = selDays + ' / ' + DAYS_IN_MONTH + ' Days (' + pct + '%)';
    document.getElementById('btn_prorata_label').innerText = 'Apply Pro-Rata (' + selDays + '/' + DAYS_IN_MONTH + 'd)';
}

async function onPeriodDatesChanged() {
    updatePeriodBadge();
    if (!currentModalRow) return;
    const s = document.getElementById('f_period_start').value || MONTH_START;
    const e = document.getElementById('f_period_end').value || MONTH_END;
    const isPartial = (s !== MONTH_START || e !== MONTH_END);
    document.getElementById('f_update_profile').checked = !isPartial;

    const msgEl = document.getElementById('lbl_period_sync_msg');
    msgEl.innerText = 'Syncing attendance...';
    try {
        const resp = await fetch('payroll.php?ajax_att=1&month=' + encodeURIComponent(MONTH_PARAM) + '&employee_id=' + currentModalRow.employee_id + '&start=' + encodeURIComponent(s) + '&end=' + encodeURIComponent(e), {
            credentials: 'same-origin'
        });
        const data = await resp.json();
        if (data && data.ok && data.att) {
            currentModalRow.live_att = data.att;
            document.getElementById('att_present').innerText = Number(data.att.present_days || 0);
            document.getElementById('att_leave').innerText   = Number(data.att.leave_days || 0);
            document.getElementById('att_nopay').innerText   = Number(data.att.nopay_days || 0);
            document.getElementById('att_late').innerText    = (parseInt(data.att.late_mins || 0, 10)) + 'm';
            document.getElementById('lbl_auto_np_days').innerText = Number(data.att.nopay_days || 0);
            msgEl.innerText = 'Attendance synced for ' + data.selected_days + 'd!';
        }
    } catch (err) {
        msgEl.innerText = '';
    }
}

async function applyProRataSalary() {
    if (!currentModalRow) return;
    await onPeriodDatesChanged();
    const selDays = getSelectedPeriodDays();
    const factor = selDays / DAYS_IN_MONTH;
    const bp = currentModalRow.base_profile || {};
    const fullBasic = Number(bp.basic || 0);
    const fullTrav  = Number(bp.traveling || 0);
    const fullAtt   = Number(bp.attendance || 0);
    const fullOth   = Number(bp.other || 0);

    document.getElementById('f_basic').value       = (fullBasic * factor).toFixed(2);
    document.getElementById('f_traveling').value   = (fullTrav * factor).toFixed(2);
    document.getElementById('f_attendance').value  = (fullAtt * factor).toFixed(2);
    document.getElementById('f_other_allow').value = (fullOth * factor).toFixed(2);

    // Keep 1-day No-Pay rate based on FULL monthly salary, and apply attendance No-Pay strictly within selected dates
    const fullFixed = fullBasic + fullTrav + fullAtt + fullOth;
    const baseForNp = (NOPAY_BASIS === 'basic_only') ? fullBasic : fullFixed;
    const fullDailyRate = Math.round((baseForNp / NOPAY_DIVISOR) * 100) / 100;
    const rangeNpDays = Number((currentModalRow.live_att && currentModalRow.live_att.nopay_days) || 0);
    document.getElementById('f_nopay_rate').value   = fullDailyRate.toFixed(2);
    document.getElementById('f_nopay_days').value   = rangeNpDays;
    document.getElementById('f_nopay_amount').value = (rangeNpDays * fullDailyRate).toFixed(2);

    document.getElementById('f_update_profile').checked = false;
    document.getElementById('lbl_period_sync_msg').innerText = 'Pro-rata (' + selDays + '/' + DAYS_IN_MONTH + 'd) applied!';
    recalcModal();
}

async function resetFullMonthSalary() {
    if (!currentModalRow) return;
    document.getElementById('f_period_start').value = MONTH_START;
    document.getElementById('f_period_end').value   = MONTH_END;
    const bp = currentModalRow.base_profile || {};
    document.getElementById('f_basic').value       = Number(bp.basic || 0).toFixed(2);
    document.getElementById('f_traveling').value   = Number(bp.traveling || 0).toFixed(2);
    document.getElementById('f_attendance').value  = Number(bp.attendance || 0).toFixed(2);
    document.getElementById('f_other_allow').value = Number(bp.other || 0).toFixed(2);
    document.getElementById('f_update_profile').checked = true;
    await onPeriodDatesChanged();
    recalcModal();
}

function computeLiveDailyRate() {
    const basic = parseFloat(document.getElementById('f_basic').value) || 0;
    const trav  = parseFloat(document.getElementById('f_traveling').value) || 0;
    const att   = parseFloat(document.getElementById('f_attendance').value) || 0;
    const oth   = parseFloat(document.getElementById('f_other_allow').value) || 0;
    const base  = (NOPAY_BASIS === 'basic_only') ? basic : (basic + trav + att + oth);
    return Math.round((base / NOPAY_DIVISOR) * 100) / 100;
}

function autoCalcAddDays() {
    const days = parseFloat(document.getElementById('f_add_days_cnt').value) || 0;
    const rate = parseFloat(document.getElementById('f_nopay_rate').value) || computeLiveDailyRate();
    document.getElementById('f_add_days_amt').value = (days * rate).toFixed(2);
    recalcModal();
}

function calcNopayFromDays() {
    const days = parseFloat(document.getElementById('f_nopay_days').value) || 0;
    const rate = parseFloat(document.getElementById('f_nopay_rate').value) || 0;
    document.getElementById('f_nopay_amount').value = (days * rate).toFixed(2);
    recalcModal();
}

function applyAutoNopay() {
    if (!currentModalRow) return;
    const rate = computeLiveDailyRate();
    const autoDays = Number((currentModalRow.live_att && currentModalRow.live_att.nopay_days) || 0);
    document.getElementById('f_nopay_rate').value = rate.toFixed(2);
    document.getElementById('f_nopay_days').value = autoDays;
    document.getElementById('f_nopay_amount').value = (autoDays * rate).toFixed(2);
    recalcModal();
}

function recalcModal() {
    const basic = parseFloat(document.getElementById('f_basic').value) || 0;
    const trav  = parseFloat(document.getElementById('f_traveling').value) || 0;
    const att   = parseFloat(document.getElementById('f_attendance').value) || 0;
    const oth   = parseFloat(document.getElementById('f_other_allow').value) || 0;
    const addAmt = parseFloat(document.getElementById('f_add_days_amt').value) || 0;
    const mode  = document.getElementById('f_comm_mode').value;

    let commAmt = 0;
    if (mode === 'treatment_10pct') {
        const tTotal = parseFloat(document.getElementById('f_treat_total').value) || 0;
        const tRate  = parseFloat(document.getElementById('f_treat_rate').value) || 10;
        commAmt = Math.round(tTotal * (tRate / 100) * 100) / 100;
        document.getElementById('lbl_treat_comm').innerText = fmtLkr(commAmt);
        document.getElementById('f_comm_rate').value = tRate;
    } else if (mode === 'call_200') {
        const calls = parseInt(document.getElementById('f_call_count').value, 10) || 0;
        const cRate = parseFloat(document.getElementById('f_call_rate').value) || 200;
        commAmt = Math.round(calls * cRate * 100) / 100;
        document.getElementById('lbl_call_comm').innerText = fmtLkr(commAmt);
        document.getElementById('f_comm_rate').value = cRate;
    }
    document.getElementById('f_comm_amount').value = commAmt.toFixed(2);

    const gross = basic + trav + att + oth + addAmt + commAmt;

    const epfEmpOn = document.getElementById('f_epf_emp_on').checked;
    const epfCoOn  = document.getElementById('f_epf_co_on').checked;
    const epf8  = epfEmpOn ? Math.round(basic * 0.08 * 100) / 100 : 0;
    const epf12 = epfCoOn  ? Math.round(basic * 0.12 * 100) / 100 : 0;
    const etf3  = epfCoOn  ? Math.round(basic * 0.03 * 100) / 100 : 0;

    const otherDed = parseFloat(document.getElementById('f_other_ded').value) || 0;
    const advance  = parseFloat(document.getElementById('f_advance').value) || 0;
    const nopayAmt = parseFloat(document.getElementById('f_nopay_amount').value) || 0;
    const totalDed = otherDed + epf8 + advance + nopayAmt;

    const bonus = parseFloat(document.getElementById('f_bonus').value) || 0;
    const net   = gross - totalDed + bonus;

    document.getElementById('lbl_epf_8').innerText  = fmtLkr(epf8);
    document.getElementById('lbl_epf_12').innerText = fmtNum(epf12);
    document.getElementById('lbl_etf_3').innerText  = fmtNum(etf3);

    document.getElementById('sum_gross').innerText = fmtLkr(gross);
    document.getElementById('sum_ded').innerText   = fmtLkr(totalDed);
    document.getElementById('sum_net').innerText   = fmtLkr(net);
}
</script>

<!-- ========================================================================= -->
<!-- MODAL: CHANGE DEDICATED PAYROLL VAULT PASSWORD                            -->
<!-- ========================================================================= -->
<div id="vaultPwModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 bg-slate-950/85 backdrop-blur-sm">
    <div class="w-full max-w-sm rounded-3xl bg-slate-900 border border-gold-500/40 shadow-2xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
            <h3 class="font-serif font-bold text-white text-base flex items-center gap-2">
                <i class="fa-solid fa-key text-gold-400"></i> Change Payroll Password
            </h3>
            <button type="button" onclick="document.getElementById('vaultPwModal').classList.add('hidden')" class="text-slate-400 hover:text-white"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <form method="POST" class="p-5 space-y-3.5 text-xs">
            <input type="hidden" name="vault_action" value="change_vault_password">
            <div>
                <label class="block text-slate-400 mb-1">Current Payroll Password *</label>
                <input type="password" name="current_vault_password" required class="w-full px-3 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-white">
            </div>
            <div>
                <label class="block text-slate-400 mb-1">New Payroll Password (min 4 chars) *</label>
                <input type="password" name="new_vault_password" required minlength="4" class="w-full px-3 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-white">
            </div>
            <div>
                <label class="block text-slate-400 mb-1">Confirm New Password *</label>
                <input type="password" name="new_vault_password_confirm" required minlength="4" class="w-full px-3 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-white">
            </div>
            <div class="flex justify-end gap-2 pt-2 border-t border-slate-800">
                <button type="button" onclick="document.getElementById('vaultPwModal').classList.add('hidden')" class="px-4 py-2 rounded-xl bg-slate-800 text-slate-300 font-semibold">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-gold-500 hover:bg-gold-400 text-slate-950 font-bold">Update Password</button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
