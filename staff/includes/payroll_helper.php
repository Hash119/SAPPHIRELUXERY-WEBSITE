<?php
/**
 * Sapphire Cosmetic Clinic & Wellness - Payroll Engine & Helper
 * Handles DB auto-migration, October 2026 baseline profile seeding,
 * Commission (10% Treatment & LKR 200/Call), EPF (8%/12%), ETF (3%),
 * Attendance-linked No-Pay calculation, and LKR Amount-in-Words.
 */

if (!function_exists('ensure_payroll_tables')) {

    function ensure_payroll_tables($pdo) {
        if (!isset($pdo)) return;

        try {
            // 1. Recurring Employee Salary Profiles
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS `employee_salary_profiles` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `employee_id` INT NOT NULL UNIQUE,
                    `payslip_name` VARCHAR(128) NULL COMMENT 'Official full name printed on payslip',
                    `epf_no` VARCHAR(64) NULL DEFAULT '',
                    `basic_salary` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    `traveling_allowance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    `attendance_allowance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    `other_allowance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    `commission_mode` ENUM('none', 'treatment_10pct', 'call_200', 'additional_days') NOT NULL DEFAULT 'additional_days',
                    `commission_rate` DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT '10.00 for 10% treatment comm or 200.00 for Rs.200/call',
                    `epf_employee_enabled` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Deduct 8% Employee EPF',
                    `epf_employer_enabled` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Show Employer 12% EPF & 3% ETF',
                    `is_payroll_active` TINYINT(1) NOT NULL DEFAULT 1,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    CONSTRAINT `fk_sal_prof_emp` FOREIGN KEY (`employee_id`) REFERENCES `employees`(`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");

            // 2. Monthly Payroll Records (Saved Slips per Month)
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS `payroll_records` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `employee_id` INT NOT NULL,
                    `pay_year` INT NOT NULL,
                    `pay_month` TINYINT NOT NULL,
                    `payslip_name` VARCHAR(128) NULL,
                    `epf_no` VARCHAR(64) NULL DEFAULT '',
                    `basic_salary` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    `traveling_allowance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    `attendance_allowance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    `other_allowance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    `additional_days_count` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
                    `additional_days_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    `commission_mode` VARCHAR(32) NOT NULL DEFAULT 'additional_days',
                    `commission_rate` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                    `treatment_sales_total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    `call_count` INT NOT NULL DEFAULT 0,
                    `commission_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    `gross_salary` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    `other_deductions` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    `other_deductions_note` VARCHAR(150) NULL DEFAULT '',
                    `epf_employee_enabled` TINYINT(1) NOT NULL DEFAULT 1,
                    `epf_employee_8` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    `salary_advance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    `nopay_days` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
                    `nopay_daily_rate` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    `nopay_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    `total_deductions` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    `bonus` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    `net_salary` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    `epf_employer_enabled` TINYINT(1) NOT NULL DEFAULT 1,
                    `epf_employer_12` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    `etf_employer_3` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    `present_days` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
                    `paid_leave_days` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
                    `status` ENUM('Draft', 'Finalized', 'Paid') NOT NULL DEFAULT 'Draft',
                    `remarks` VARCHAR(255) NULL DEFAULT '',
                    `pay_period_start` DATE NULL,
                    `pay_period_end` DATE NULL,
                    `pro_rata_days` DECIMAL(5,2) NULL DEFAULT NULL,
                    `is_pro_rata` TINYINT(1) NOT NULL DEFAULT 0,
                    `updated_by` INT NULL,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY `uniq_emp_month` (`employee_id`, `pay_year`, `pay_month`),
                    KEY `idx_period` (`pay_year`, `pay_month`),
                    CONSTRAINT `fk_payroll_emp` FOREIGN KEY (`employee_id`) REFERENCES `employees`(`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");

            // Ensure default payroll settings exist
            $defaultSettings = [
                ['payroll_nopay_basis', 'fixed_gross', 'No-Pay calculation base: fixed_gross or basic_only'],
                ['payroll_nopay_divisor', '30', 'No-Pay divisor days per month: 30 or 26'],
                ['payroll_company_title', 'SAPPHIRE COSMETIC CLINIC AND WELLNESS', 'Company header printed on payslip PDF']
            ];
            $sStmt = $pdo->prepare("INSERT IGNORE INTO settings (setting_key, setting_value, description) VALUES (?, ?, ?)");
            foreach ($defaultSettings as $ds) {
                $sStmt->execute($ds);
            }

            // Auto-migrate pro-rata custom pay period columns for existing payroll_records tables
            $prCols = $pdo->query("SHOW COLUMNS FROM payroll_records LIKE 'pay_period_start'")->fetchAll();
            if (empty($prCols)) {
                $pdo->exec("ALTER TABLE payroll_records ADD COLUMN pay_period_start DATE NULL AFTER remarks");
                $pdo->exec("ALTER TABLE payroll_records ADD COLUMN pay_period_end DATE NULL AFTER pay_period_start");
                $pdo->exec("ALTER TABLE payroll_records ADD COLUMN pro_rata_days DECIMAL(5,2) NULL DEFAULT NULL AFTER pay_period_end");
                $pdo->exec("ALTER TABLE payroll_records ADD COLUMN is_pro_rata TINYINT(1) NOT NULL DEFAULT 0 AFTER pro_rata_days");
            }
        } catch (Exception $e) {
            // Silently ignore if DB not yet initialized
        }
    }

    /**
     * Authoritative payroll calculation formula (matches October 2026 slips exactly)
     */
    function compute_payroll_totals($data) {
        $basic      = round((float)($data['basic_salary'] ?? 0), 2);
        $traveling  = round((float)($data['traveling_allowance'] ?? 0), 2);
        $attendance = round((float)($data['attendance_allowance'] ?? 0), 2);
        $otherAllow = round((float)($data['other_allowance'] ?? 0), 2);
        $addDaysCnt = round((float)($data['additional_days_count'] ?? 0), 2);
        $addDaysAmt = round((float)($data['additional_days_amount'] ?? 0), 2);

        $commMode   = $data['commission_mode'] ?? 'additional_days';
        $commRate   = round((float)($data['commission_rate'] ?? 0), 2);
        $treatTotal = round((float)($data['treatment_sales_total'] ?? 0), 2);
        $callCount  = max(0, (int)($data['call_count'] ?? 0));

        if ($commMode === 'treatment_10pct') {
            $rate = $commRate > 0 ? $commRate : 10.00;
            $commRate = $rate;
            $commAmt = round($treatTotal * ($rate / 100.0), 2);
        } elseif ($commMode === 'call_200') {
            $rate = $commRate > 0 ? $commRate : 200.00;
            $commRate = $rate;
            $commAmt = round($callCount * $rate, 2);
        } else {
            $commAmt = round((float)($data['commission_amount'] ?? 0), 2);
        }

        $fixedGross = round($basic + $traveling + $attendance + $otherAllow, 2);
        $gross      = round($fixedGross + $addDaysAmt + $commAmt, 2);

        $epfEmpEnabled = !empty($data['epf_employee_enabled']) ? 1 : 0;
        $epfCoEnabled  = !empty($data['epf_employer_enabled']) ? 1 : 0;

        // Statutory EPF/ETF calculated on Basic Salary (matches all October slips: 30,000 -> 2,400 / 3,600 / 900)
        $epfEmp8  = $epfEmpEnabled ? round($basic * 0.08, 2) : 0.00;
        $epfCo12  = $epfCoEnabled  ? round($basic * 0.12, 2) : 0.00;
        $etfCo3   = $epfCoEnabled  ? round($basic * 0.03, 2) : 0.00;

        $otherDed = round((float)($data['other_deductions'] ?? 0), 2);
        $advance  = round((float)($data['salary_advance'] ?? 0), 2);
        $npDays   = round((float)($data['nopay_days'] ?? 0), 2);
        $npRate   = round((float)($data['nopay_daily_rate'] ?? 0), 2);
        $npAmount = isset($data['nopay_amount']) && $data['nopay_amount'] !== ''
            ? round((float)$data['nopay_amount'], 2)
            : round($npDays * $npRate, 2);

        $totalDed = round($otherDed + $epfEmp8 + $advance + $npAmount, 2);
        $bonus    = round((float)($data['bonus'] ?? 0), 2);
        $net      = round($gross - $totalDed + $bonus, 2);

        return [
            'basic_salary'           => $basic,
            'traveling_allowance'    => $traveling,
            'attendance_allowance'   => $attendance,
            'other_allowance'        => $otherAllow,
            'fixed_gross'            => $fixedGross,
            'additional_days_count'  => $addDaysCnt,
            'additional_days_amount' => $addDaysAmt,
            'commission_mode'        => $commMode,
            'commission_rate'        => $commRate,
            'treatment_sales_total'  => $treatTotal,
            'call_count'             => $callCount,
            'commission_amount'      => $commAmt,
            'gross_salary'           => $gross,
            'other_deductions'       => $otherDed,
            'epf_employee_enabled'   => $epfEmpEnabled,
            'epf_employee_8'         => $epfEmp8,
            'salary_advance'         => $advance,
            'nopay_days'             => $npDays,
            'nopay_daily_rate'       => $npRate,
            'nopay_amount'           => $npAmount,
            'total_deductions'       => $totalDed,
            'bonus'                  => $bonus,
            'net_salary'             => $net,
            'epf_employer_enabled'   => $epfCoEnabled,
            'epf_employer_12'        => $epfCo12,
            'etf_employer_3'         => $etfCo3,
        ];
    }

    /**
     * Calculate 1-day No-Pay rate from Basic or Fixed Gross
     */
    function calculate_nopay_daily_rate($basicSalary, $fixedGross, $basis = 'fixed_gross', $divisor = 30) {
        $div = max(1, (int)$divisor);
        $base = ($basis === 'basic_only') ? (float)$basicSalary : (float)$fixedGross;
        if ($base <= 0) $base = (float)$basicSalary;
        return round($base / $div, 2);
    }

    /**
     * Pull attendance summary & auto-calculated No-Pay days for an employee in a custom date range (supports resignation / partial months)
     */
    function get_employee_range_attendance_nopay($pdo, $employeeId, $startDate, $endDate) {
        $result = [
            'present_days' => 0.0,
            'leave_days'   => 0.0,
            'nopay_days'   => 0.0,
            'late_mins'    => 0,
            'ot_mins'      => 0,
            'working_days' => 0,
        ];

        if (!isset($pdo) || !$employeeId || !$startDate || !$endDate) return $result;

        if (function_exists('calculate_employee_timesheet')) {
            try {
                $ts = calculate_employee_timesheet($pdo, $employeeId, $startDate, $endDate);
                if (!empty($ts['totals'])) {
                    $t = $ts['totals'];
                    $result['present_days'] = (float)($t['present_days'] ?? 0);
                    $result['leave_days']   = (float)($t['leave_days'] ?? 0);
                    $result['nopay_days']   = (float)($t['nopay_days'] ?? 0);
                    $result['late_mins']    = (int)($t['total_late_mins'] ?? 0);
                    $result['ot_mins']      = (int)($t['total_ot_mins'] ?? 0);
                    $result['working_days'] = (int)($t['working_days'] ?? 0);
                }
            } catch (Exception $e) {}
        }

        return $result;
    }

    /**
     * Pull attendance summary & auto-calculated No-Pay days for an employee in a full month
     */
    function get_employee_monthly_attendance_nopay($pdo, $employeeId, $year, $month) {
        $startDate = sprintf('%04d-%02d-01', $year, $month);
        $endDate   = date('Y-m-t', strtotime($startDate));
        return get_employee_range_attendance_nopay($pdo, $employeeId, $startDate, $endDate);
    }

    /**
     * Seed exact October 2026 salary profiles & October 2026 historical slips for the 8 core staff
     * Idempotent: only inserts profiles/records that don't already exist.
     */
    function seed_default_payroll_profiles($pdo) {
        if (!isset($pdo)) return;

        // STRICT ONE-TIME SEED GUARD:
        // Once payroll profiles exist, NEVER re-seed, auto-hide, or overwrite Admin's live payroll staff list!
        try {
            $cnt = (int)$pdo->query("SELECT COUNT(*) FROM employee_salary_profiles")->fetchColumn();
            if ($cnt > 0) return;
        } catch (Exception $e) {
            return;
        }

        $defaults = [
            [
                'keywords'             => ['duminda'],
                'fallback_mid'         => 15,
                'payslip_name'         => 'Duminda Kumara',
                'basic_salary'         => 30000.00,
                'traveling_allowance'  => 30000.00,
                'attendance_allowance' => 0.00,
                'other_allowance'      => 20000.00,
                'commission_mode'      => 'additional_days',
                'commission_rate'      => 0.00,
                'epf_employee_enabled' => 1,
                'epf_employer_enabled' => 1,
                'oct_other_ded'        => 5000.00,
                'oct_treat_total'      => 0.00,
                'oct_calls'            => 0,
            ],
            [
                'keywords'             => ['gayanika'],
                'fallback_mid'         => 14,
                'payslip_name'         => 'Dr. Gayanika Prasangi',
                'basic_salary'         => 80000.00,
                'traveling_allowance'  => 50000.00,
                'attendance_allowance' => 0.00,
                'other_allowance'      => 120000.00,
                'commission_mode'      => 'additional_days',
                'commission_rate'      => 0.00,
                'epf_employee_enabled' => 0,
                'epf_employer_enabled' => 0,
                'oct_other_ded'        => 0.00,
                'oct_treat_total'      => 0.00,
                'oct_calls'            => 0,
            ],
            [
                'keywords'             => ['sonali', 'neluka'],
                'fallback_mid'         => 2,
                'payslip_name'         => 'Neluka Sonali',
                'basic_salary'         => 30000.00,
                'traveling_allowance'  => 40000.00,
                'attendance_allowance' => 20000.00,
                'other_allowance'      => 20000.00,
                'commission_mode'      => 'treatment_10pct',
                'commission_rate'      => 10.00,
                'epf_employee_enabled' => 1,
                'epf_employer_enabled' => 1,
                'oct_other_ded'        => 10000.00,
                'oct_treat_total'      => 0.00,
                'oct_calls'            => 0,
            ],
            [
                'match_emp_no'         => ['emp0001'],
                'keywords'             => ['nisal', 'nirsal', 'nishal', 'nizal', 'nadun'],
                'fallback_mid'         => 11,
                'payslip_name'         => 'Nisali Nadunya',
                'basic_salary'         => 30000.00,
                'traveling_allowance'  => 30000.00,
                'attendance_allowance' => 40000.00,
                'other_allowance'      => 0.00,
                'commission_mode'      => 'treatment_10pct',
                'commission_rate'      => 10.00,
                'epf_employee_enabled' => 1,
                'epf_employer_enabled' => 1,
                'oct_other_ded'        => 5000.00,
                'oct_treat_total'      => 38000.00, // 10% = 3,800.00
                'oct_calls'            => 0,
            ],
            [
                'keywords'             => ['gayathri'],
                'fallback_mid'         => 20,
                'payslip_name'         => 'Gayathri',
                'basic_salary'         => 30000.00,
                'traveling_allowance'  => 20000.00,
                'attendance_allowance' => 0.00,
                'other_allowance'      => 0.00,
                'commission_mode'      => 'additional_days',
                'commission_rate'      => 0.00,
                'epf_employee_enabled' => 0,
                'epf_employer_enabled' => 0,
                'oct_other_ded'        => 0.00,
                'oct_treat_total'      => 0.00,
                'oct_calls'            => 0,
            ],
            [
                'keywords'             => ['kishani'],
                'fallback_mid'         => 22,
                'payslip_name'         => 'Kishani',
                'basic_salary'         => 30000.00,
                'traveling_allowance'  => 15000.00,
                'attendance_allowance' => 10000.00,
                'other_allowance'      => 0.00,
                'commission_mode'      => 'call_200',
                'commission_rate'      => 200.00,
                'epf_employee_enabled' => 0, // Matches Oct slip: EPF 8% = 0, Employer EPF 12% = 3,600 & ETF 3% = 900
                'epf_employer_enabled' => 1,
                'oct_other_ded'        => 0.00,
                'oct_treat_total'      => 0.00,
                'oct_calls'            => 19, // 19 calls * 200 = 3,800.00
            ],
            [
                'keywords'             => ['pavithra'],
                'fallback_mid'         => 1,
                'payslip_name'         => 'Pavithra Darshan',
                'basic_salary'         => 30000.00,
                'traveling_allowance'  => 22400.00,
                'attendance_allowance' => 0.00,
                'other_allowance'      => 0.00,
                'commission_mode'      => 'additional_days',
                'commission_rate'      => 0.00,
                'epf_employee_enabled' => 1,
                'epf_employer_enabled' => 1,
                'oct_other_ded'        => 0.00,
                'oct_treat_total'      => 0.00,
                'oct_calls'            => 0,
            ],
            [
                'keywords'             => ['lakshana'],
                'fallback_mid'         => 13,
                'payslip_name'         => 'Lakshana',
                'basic_salary'         => 30000.00,
                'traveling_allowance'  => 40000.00,
                'attendance_allowance' => 10000.00,
                'other_allowance'      => 0.00,
                'commission_mode'      => 'additional_days',
                'commission_rate'      => 0.00,
                'epf_employee_enabled' => 1,
                'epf_employer_enabled' => 1,
                'oct_other_ded'        => 0.00,
                'oct_treat_total'      => 0.00,
                'oct_calls'            => 0,
            ],
        ];

        try {
            // Always prefer ACTIVE employees first when matching duplicate staff records (e.g., Nisali emp0001 active vs old inactive duplicate)
            $emps = $pdo->query("
                SELECT id, machine_user_id, emp_no, name, calling_name, status
                FROM employees
                WHERE machine_user_id != 999
                ORDER BY (status = 'active') DESC, id ASC
            ")->fetchAll();
            if (empty($emps)) return;

            $profInsert = $pdo->prepare("
                INSERT IGNORE INTO employee_salary_profiles
                (employee_id, payslip_name, basic_salary, traveling_allowance, attendance_allowance, other_allowance,
                 commission_mode, commission_rate, epf_employee_enabled, epf_employer_enabled, is_payroll_active)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
            ");

            $octInsert = $pdo->prepare("
                INSERT IGNORE INTO payroll_records
                (employee_id, pay_year, pay_month, payslip_name, epf_no,
                 basic_salary, traveling_allowance, attendance_allowance, other_allowance,
                 additional_days_count, additional_days_amount,
                 commission_mode, commission_rate, treatment_sales_total, call_count, commission_amount,
                 gross_salary, other_deductions, other_deductions_note,
                 epf_employee_enabled, epf_employee_8, salary_advance,
                 nopay_days, nopay_daily_rate, nopay_amount, total_deductions,
                 bonus, net_salary, epf_employer_enabled, epf_employer_12, etf_employer_3,
                 status, remarks)
                VALUES (?, 2026, 10, ?, '',
                 ?, ?, ?, ?,
                 0, 0,
                 ?, ?, ?, ?, ?,
                 ?, ?, '',
                 ?, ?, 0,
                 0, ?, 0, ?,
                 0, ?, ?, ?, ?,
                 'Paid', 'Imported from October 2026 Reference Pay Slip')
            ");

            foreach ($defaults as $def) {
                $matchedId = null;
                $matchedStatus = null;
                $inactiveDupIds = [];

                // 0. Highest Priority: Explicit Employee Code match (e.g. Nisali = emp0001)
                if (!empty($def['match_emp_no'])) {
                    foreach ($emps as $e) {
                        $empCode = strtolower(trim($e['emp_no'] ?? ''));
                        if (in_array($empCode, $def['match_emp_no'], true)) {
                            $matchedId = (int)$e['id'];
                            $matchedStatus = $e['status'] ?? 'active';
                            break;
                        }
                    }
                }

                // 1. Match by keyword in name or calling_name (active rows come first due to ORDER BY)
                foreach ($emps as $e) {
                    $eid = (int)$e['id'];
                    $haystack = strtolower(($e['name'] ?? '') . ' ' . ($e['calling_name'] ?? ''));
                    $hit = false;
                    foreach ($def['keywords'] as $kw) {
                        if (strpos($haystack, $kw) !== false) {
                            $hit = true;
                            break;
                        }
                    }
                    if ($hit) {
                        if ($matchedId === null) {
                            $matchedId = $eid;
                            $matchedStatus = $e['status'] ?? 'active';
                        } elseif ($eid !== $matchedId && (($e['status'] ?? '') !== 'active' || !empty($def['match_emp_no']))) {
                            $inactiveDupIds[] = $eid;
                        }
                    }
                }

                // 1b. Also include inactive fallback_mid row as duplicate to clean up if explicit emp_no matched another row
                if ($matchedId !== null && !empty($def['fallback_mid'])) {
                    foreach ($emps as $e) {
                        $eid = (int)$e['id'];
                        if ($eid !== $matchedId && (int)$e['machine_user_id'] === (int)$def['fallback_mid'] && ($e['status'] ?? '') !== 'active') {
                            if (!in_array($eid, $inactiveDupIds, true)) {
                                $inactiveDupIds[] = $eid;
                            }
                        }
                    }
                }

                // 2. Fallback match by machine_user_id
                if (!$matchedId && !empty($def['fallback_mid'])) {
                    foreach ($emps as $e) {
                        if ((int)$e['machine_user_id'] === (int)$def['fallback_mid']) {
                            $matchedId = (int)$e['id'];
                            $matchedStatus = $e['status'] ?? 'active';
                            break;
                        }
                    }
                }

                if (!$matchedId) continue;

                // 3. Auto-reconcile if an inactive duplicate row (e.g. old Nirsali) previously received the payroll profile
                if ($matchedStatus === 'active' && !empty($inactiveDupIds)) {
                    foreach ($inactiveDupIds as $oldId) {
                        $oldProf = $pdo->prepare("SELECT * FROM employee_salary_profiles WHERE employee_id = ? LIMIT 1");
                        $oldProf->execute([$oldId]);
                        $op = $oldProf->fetch();
                        if ($op) {
                            // Upsert active employee profile and guarantee is_payroll_active = 1
                            $upActive = $pdo->prepare("
                                INSERT INTO employee_salary_profiles
                                (employee_id, payslip_name, epf_no, basic_salary, traveling_allowance, attendance_allowance, other_allowance,
                                 commission_mode, commission_rate, epf_employee_enabled, epf_employer_enabled, is_payroll_active)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
                                ON DUPLICATE KEY UPDATE
                                 is_payroll_active = 1,
                                 payslip_name = IF(COALESCE(payslip_name, '') = '', VALUES(payslip_name), payslip_name),
                                 basic_salary = IF(basic_salary = 0, VALUES(basic_salary), basic_salary),
                                 traveling_allowance = IF(basic_salary = 0, VALUES(traveling_allowance), traveling_allowance),
                                 attendance_allowance = IF(basic_salary = 0, VALUES(attendance_allowance), attendance_allowance),
                                 other_allowance = IF(basic_salary = 0, VALUES(other_allowance), other_allowance),
                                 commission_mode = VALUES(commission_mode),
                                 commission_rate = VALUES(commission_rate)
                            ");
                            $upActive->execute([
                                $matchedId,
                                $op['payslip_name'] ?: $def['payslip_name'],
                                $op['epf_no'] ?? '',
                                $op['basic_salary'],
                                $op['traveling_allowance'],
                                $op['attendance_allowance'],
                                $op['other_allowance'],
                                $op['commission_mode'],
                                $op['commission_rate'],
                                $op['epf_employee_enabled'],
                                $op['epf_employer_enabled'],
                            ]);

                            // Verify active employee now has an active profile BEFORE hiding the inactive duplicate
                            $chkAct = $pdo->prepare("SELECT COUNT(*) FROM employee_salary_profiles WHERE employee_id = ? AND is_payroll_active = 1");
                            $chkAct->execute([$matchedId]);
                            if ((int)$chkAct->fetchColumn() > 0) {
                                $pdo->prepare("UPDATE employee_salary_profiles SET is_payroll_active = 0 WHERE employee_id = ?")->execute([$oldId]);
                                $pdo->prepare("UPDATE IGNORE payroll_records SET employee_id = ? WHERE employee_id = ?")->execute([$matchedId, $oldId]);
                                $pdo->prepare("DELETE FROM payroll_records WHERE employee_id = ?")->execute([$oldId]);
                            }
                        }
                    }
                }

                // Ensure the matched employee ALWAYS has an active payroll profile row (recovers if previously deactivated)
                $profEnsure = $pdo->prepare("
                    INSERT INTO employee_salary_profiles
                    (employee_id, payslip_name, basic_salary, traveling_allowance, attendance_allowance, other_allowance,
                     commission_mode, commission_rate, epf_employee_enabled, epf_employer_enabled, is_payroll_active)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
                    ON DUPLICATE KEY UPDATE is_payroll_active = 1
                ");
                $profEnsure->execute([
                    $matchedId,
                    $def['payslip_name'],
                    $def['basic_salary'],
                    $def['traveling_allowance'],
                    $def['attendance_allowance'],
                    $def['other_allowance'],
                    $def['commission_mode'],
                    $def['commission_rate'],
                    $def['epf_employee_enabled'],
                    $def['epf_employer_enabled'],
                ]);

                // Seed October 2026 reference record if not exists
                $calc = compute_payroll_totals([
                    'basic_salary'          => $def['basic_salary'],
                    'traveling_allowance'   => $def['traveling_allowance'],
                    'attendance_allowance'  => $def['attendance_allowance'],
                    'other_allowance'       => $def['other_allowance'],
                    'commission_mode'       => $def['commission_mode'],
                    'commission_rate'       => $def['commission_rate'],
                    'treatment_sales_total' => $def['oct_treat_total'],
                    'call_count'            => $def['oct_calls'],
                    'other_deductions'      => $def['oct_other_ded'],
                    'epf_employee_enabled'  => $def['epf_employee_enabled'],
                    'epf_employer_enabled'  => $def['epf_employer_enabled'],
                    'nopay_days'            => 0,
                    'nopay_amount'          => 0,
                ]);
                $dailyRate = calculate_nopay_daily_rate($calc['basic_salary'], $calc['fixed_gross'], 'fixed_gross', 30);

                $octInsert->execute([
                    $matchedId,
                    $def['payslip_name'],
                    $calc['basic_salary'],
                    $calc['traveling_allowance'],
                    $calc['attendance_allowance'],
                    $calc['other_allowance'],
                    $calc['commission_mode'],
                    $calc['commission_rate'],
                    $calc['treatment_sales_total'],
                    $calc['call_count'],
                    $calc['commission_amount'],
                    $calc['gross_salary'],
                    $calc['other_deductions'],
                    $calc['epf_employee_enabled'],
                    $calc['epf_employee_8'],
                    $dailyRate,
                    $calc['total_deductions'],
                    $calc['net_salary'],
                    $calc['epf_employer_enabled'],
                    $calc['epf_employer_12'],
                    $calc['etf_employer_3'],
                ]);
            }
        } catch (Exception $e) {
            // Silently ignore seeding error
        }
    }

    /**
     * Convert LKR amount to readable English words for official PDF Pay Slips
     */
    function number_to_words_lkr($number) {
        $number = round((float)$number, 2);
        if ($number < 0) {
            return 'Minus ' . number_to_words_lkr(abs($number));
        }
        $rupees = (int)floor($number);
        $cents  = (int)round(($number - $rupees) * 100);

        $convertInt = function ($n) use (&$convertInt) {
            $ones = [
                0 => 'Zero', 1 => 'One', 2 => 'Two', 3 => 'Three', 4 => 'Four',
                5 => 'Five', 6 => 'Six', 7 => 'Seven', 8 => 'Eight', 9 => 'Nine',
                10 => 'Ten', 11 => 'Eleven', 12 => 'Twelve', 13 => 'Thirteen',
                14 => 'Fourteen', 15 => 'Fifteen', 16 => 'Sixteen', 17 => 'Seventeen',
                18 => 'Eighteen', 19 => 'Nineteen'
            ];
            $tens = [
                2 => 'Twenty', 3 => 'Thirty', 4 => 'Forty', 5 => 'Fifty',
                6 => 'Sixty', 7 => 'Seventy', 8 => 'Eighty', 9 => 'Ninety'
            ];

            if ($n < 20) return $ones[$n];
            if ($n < 100) {
                $t = (int)floor($n / 10);
                $r = $n % 10;
                return $tens[$t] . ($r ? '-' . $ones[$r] : '');
            }
            if ($n < 1000) {
                $h = (int)floor($n / 100);
                $r = $n % 100;
                return $ones[$h] . ' Hundred' . ($r ? ' and ' . $convertInt($r) : '');
            }
            if ($n < 1000000) {
                $th = (int)floor($n / 1000);
                $r = $n % 1000;
                return $convertInt($th) . ' Thousand' . ($r ? ($r < 100 ? ' and ' : ' ') . $convertInt($r) : '');
            }
            $m = (int)floor($n / 1000000);
            $r = $n % 1000000;
            return $convertInt($m) . ' Million' . ($r ? ' ' . $convertInt($r) : '');
        };

        $out = 'Sri Lankan Rupees ' . $convertInt($rupees);
        if ($cents > 0) {
            $out .= ' and Cents ' . $convertInt($cents);
        }
        return $out . ' Only';
    }
}
