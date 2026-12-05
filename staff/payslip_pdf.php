<?php
/**
 * Sapphire Cosmetic Clinic & Wellness - Luxury Branded A4 PDF Pay Slip Generator
 * Supports Single Employee Slip (?employee_id=X&month=YYYY-MM)
 * and Bulk Monthly Pack (?month=YYYY-MM&all=1)
 * Provides 1-click direct PDF Download (html2pdf.js) & crisp A4 Vector Print/Save PDF.
 */
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/holidays.php';
require_once __DIR__ . '/includes/payroll_helper.php';
require_payroll_access();

if (!is_payroll_vault_unlocked()) {
    header('Location: payroll.php?error=' . urlencode('Please unlock the Payroll Vault with your Payroll Password first.'));
    exit;
}

if (isset($pdo)) {
    ensure_payroll_tables($pdo);
    seed_default_payroll_profiles($pdo);
}

$defaultMonthStr = date('Y-m', strtotime('first day of last month'));
$monthParam = $_GET['month'] ?? $defaultMonthStr;
if (!preg_match('/^\d{4}-\d{2}$/', $monthParam)) {
    $monthParam = $defaultMonthStr;
}
[$payYear, $payMonth] = array_map('intval', explode('-', $monthParam));
$monthLabel = date('F Y', mktime(0, 0, 0, $payMonth, 1, $payYear));

$employeeId = (int)($_GET['employee_id'] ?? 0);
$isBulkAll  = !empty($_GET['all']);

$nopayBasis   = get_setting('payroll_nopay_basis', 'fixed_gross');
$nopayDivisor = (int)get_setting('payroll_nopay_divisor', '30');
if (!in_array($nopayBasis, ['fixed_gross', 'basic_only'])) $nopayBasis = 'fixed_gross';
if (!in_array($nopayDivisor, [26, 30])) $nopayDivisor = 30;

$companyTitle = get_setting('payroll_company_title', 'SAPPHIRE COSMETIC CLINIC AND WELLNESS');

// Load Logo as Base64 data URI so html2pdf & print ALWAYS render it cleanly with zero broken images
$logoDataUri = '';
$logoPaths = [__DIR__ . '/assets/logo.jpg', __DIR__ . '/../Photos/Logo.jpg'];
foreach ($logoPaths as $lp) {
    if (file_exists($lp)) {
        $rawLogo = @file_get_contents($lp);
        if ($rawLogo) {
            $logoDataUri = 'data:image/jpeg;base64,' . base64_encode($rawLogo);
            break;
        }
    }
}

$slips = [];

if (isset($pdo)) {
    if ($isBulkAll) {
        $rows = $pdo->query("
            SELECT e.id, e.emp_no, e.name, e.calling_name, e.designation, e.department,
                   p.payslip_name AS prof_name, p.epf_no AS prof_epf,
                   p.basic_salary AS prof_basic, p.traveling_allowance AS prof_trav,
                   p.attendance_allowance AS prof_att, p.other_allowance AS prof_oth,
                   p.commission_mode AS prof_cm, p.commission_rate AS prof_cr,
                   p.epf_employee_enabled AS prof_epf_emp, p.epf_employer_enabled AS prof_epf_co
            FROM employee_salary_profiles p
            JOIN employees e ON e.id = p.employee_id
            WHERE p.is_payroll_active = 1
            ORDER BY e.machine_user_id ASC
        ")->fetchAll();
    } elseif ($employeeId > 0) {
        $st = $pdo->prepare("
            SELECT e.id, e.emp_no, e.name, e.calling_name, e.designation, e.department,
                   p.payslip_name AS prof_name, p.epf_no AS prof_epf,
                   p.basic_salary AS prof_basic, p.traveling_allowance AS prof_trav,
                   p.attendance_allowance AS prof_att, p.other_allowance AS prof_oth,
                   p.commission_mode AS prof_cm, p.commission_rate AS prof_cr,
                   p.epf_employee_enabled AS prof_epf_emp, p.epf_employer_enabled AS prof_epf_co
            FROM employees e
            LEFT JOIN employee_salary_profiles p ON p.employee_id = e.id
            WHERE e.id = ?
            LIMIT 1
        ");
        $st->execute([$employeeId]);
        $r = $st->fetch();
        $rows = $r ? [$r] : [];
    } else {
        $rows = [];
    }

    $recStmt = $pdo->prepare("SELECT * FROM payroll_records WHERE employee_id = ? AND pay_year = ? AND pay_month = ? LIMIT 1");

    foreach ($rows as $e) {
        $eid = (int)$e['id'];
        $recStmt->execute([$eid, $payYear, $payMonth]);
        $saved = $recStmt->fetch();
        $monthStart = sprintf('%04d-%02d-01', $payYear, $payMonth);
        $monthEnd   = date('Y-m-t', strtotime($monthStart));
        $pStart = ($saved && !empty($saved['pay_period_start'])) ? $saved['pay_period_start'] : $monthStart;
        $pEnd   = ($saved && !empty($saved['pay_period_end']))   ? $saved['pay_period_end']   : $monthEnd;
        $att    = get_employee_range_attendance_nopay($pdo, $eid, $pStart, $pEnd);

        if ($saved) {
            $calc = compute_payroll_totals($saved);
            $slips[] = [
                'employee_id'           => $eid,
                'emp_no'                => $e['emp_no'],
                'designation'           => $e['designation'],
                'department'            => $e['department'],
                'payslip_name'          => $saved['payslip_name'] ?: ($e['prof_name'] ?: $e['name']),
                'epf_no'                => $saved['epf_no'] ?? '',
                'other_deductions_note' => $saved['other_deductions_note'] ?? '',
                'remarks'               => $saved['remarks'] ?? '',
                'status'                => $saved['status'],
                'present_days'          => $saved['present_days'] > 0 ? (float)$saved['present_days'] : $att['present_days'],
                'paid_leave_days'       => $saved['paid_leave_days'] > 0 ? (float)$saved['paid_leave_days'] : $att['leave_days'],
                'pay_period_start'      => $pStart,
                'pay_period_end'        => $pEnd,
                'is_pro_rata'           => (int)($saved['is_pro_rata'] ?? 0),
                'pro_rata_days'         => !empty($saved['pro_rata_days']) ? (int)$saved['pro_rata_days'] : (int)date('t', strtotime($monthStart)),
                'calc'                  => $calc,
                'is_preview'            => false,
            ];
        } else {
            $basic = (float)($e['prof_basic'] ?? 0);
            $trav  = (float)($e['prof_trav'] ?? 0);
            $attA  = (float)($e['prof_att'] ?? 0);
            $othA  = (float)($e['prof_oth'] ?? 0);
            $fixedGross = $basic + $trav + $attA + $othA;
            $dailyRate  = calculate_nopay_daily_rate($basic, $fixedGross, $nopayBasis, $nopayDivisor);
            $npDays     = (float)$att['nopay_days'];

            $calc = compute_payroll_totals([
                'basic_salary'         => $basic,
                'traveling_allowance'  => $trav,
                'attendance_allowance' => $attA,
                'other_allowance'      => $othA,
                'commission_mode'      => $e['prof_cm'] ?? 'additional_days',
                'commission_rate'      => (float)($e['prof_cr'] ?? 0),
                'epf_employee_enabled' => isset($e['prof_epf_emp']) ? (int)$e['prof_epf_emp'] : 1,
                'epf_employer_enabled' => isset($e['prof_epf_co']) ? (int)$e['prof_epf_co'] : 1,
                'nopay_days'           => $npDays,
                'nopay_daily_rate'     => $dailyRate,
                'nopay_amount'         => round($npDays * $dailyRate, 2),
            ]);
            $slips[] = [
                'employee_id'           => $eid,
                'emp_no'                => $e['emp_no'],
                'designation'           => $e['designation'],
                'department'            => $e['department'],
                'payslip_name'          => $e['prof_name'] ?: ($e['name'] ?: $e['calling_name']),
                'epf_no'                => $e['prof_epf'] ?? '',
                'other_deductions_note' => '',
                'remarks'               => '',
                'status'                => 'Preview Draft',
                'present_days'          => $att['present_days'],
                'paid_leave_days'       => $att['leave_days'],
                'calc'                  => $calc,
                'is_preview'            => true,
            ];
        }
    }
}

function fmt_amt($val) {
    $v = round((float)$val, 2);
    return abs($v) < 0.005 ? '—' : number_format($v, 2);
}

$pdfFilename = $isBulkAll
    ? "Sapphire_All_Payslips_{$monthParam}.pdf"
    : ("Sapphire_Payslip_" . preg_replace('/[^A-Za-z0-9]+/', '_', ($slips[0]['payslip_name'] ?? 'Staff')) . "_{$monthParam}.pdf");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pay Slip — <?= htmlspecialchars($isBulkAll ? "All Staff ({$monthLabel})" : (($slips[0]['payslip_name'] ?? 'Staff') . " - {$monthLabel}")) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background: #0f172a;
            color: #0f172a;
            padding: 24px 16px 60px;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        /* Floating Action Toolbar */
        .toolbar {
            max-width: 210mm;
            margin: 0 auto 20px;
            background: #1e293b;
            border: 1px solid rgba(197, 168, 128, 0.35);
            border-radius: 16px;
            padding: 12px 18px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            box-shadow: 0 12px 30px rgba(0,0,0,0.35);
        }
        .toolbar-title { color: #f8fafc; font-size: 13px; font-weight: 600; display: flex; align-items: center; gap: 10px; }
        .toolbar-title span.badge {
            background: rgba(197,168,128,0.18); color: #dfc9a5;
            border: 1px solid rgba(197,168,128,0.4);
            padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: 700;
        }
        .toolbar-actions { display: flex; flex-wrap: wrap; gap: 8px; }
        .btn {
            display: inline-flex; align-items: center; gap: 7px;
            padding: 9px 16px; border-radius: 10px; font-size: 12px; font-weight: 700;
            text-decoration: none; cursor: pointer; border: none; transition: all 0.15s ease;
        }
        .btn-gold { background: linear-gradient(135deg, #f5b853 0%, #c5a880 100%); color: #0a2534; }
        .btn-gold:hover { filter: brightness(1.06); }
        .btn-sapphire { background: #12374a; color: #ffffff; border: 1px solid rgba(197,168,128,0.4); }
        .btn-sapphire:hover { background: #1c4e68; }
        .btn-back { background: #334155; color: #e2e8f0; }
        .btn-back:hover { background: #475569; }

        /* A4 Payslip Sheet — Strictly locked to 1 single A4 page (200mm x 281mm inside 4mm margins = 289mm < 297mm) */
        #pdfRoot { max-width: 200mm; margin: 0 auto; }
        .payslip-sheet {
            width: 200mm;
            height: 281mm;
            max-height: 281mm;
            background: #ffffff;
            margin: 0 auto 24px;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.45);
            border: 1px solid #d4c1a0;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
        }
        .page-break { page-break-after: always; break-after: page; }

        /* Luxury Sapphire Header (Compact Executive) */
        .slip-header {
            background: linear-gradient(135deg, #0a2534 0%, #12374a 65%, #1c4e68 100%);
            color: #ffffff;
            padding: 15px 22px 13px;
            border-bottom: 3.5px solid #c5a880;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
        }
        .brand-left { display: flex; align-items: center; gap: 12px; }
        .brand-logo {
            width: 48px; height: 48px; border-radius: 50%;
            border: 2px solid #dfc9a5; object-fit: cover; background: #fff;
        }
        .brand-name {
            font-family: 'Playfair Display', Georgia, serif;
            font-size: 16.5px; font-weight: 700; letter-spacing: 0.4px; color: #ffffff; line-height: 1.15;
        }
        .brand-sub { font-size: 9.5px; color: #dfc9a5; margin-top: 2px; letter-spacing: 0.3px; }
        .brand-contact { font-size: 9px; color: #cbd5e1; margin-top: 2px; }

        .header-right { text-align: right; }
        .doc-label {
            font-family: 'Playfair Display', Georgia, serif;
            font-size: 18px; font-weight: 700; letter-spacing: 1.4px; color: #f5b853; line-height: 1.1;
        }
        .month-pill {
            display: inline-block; margin-top: 4px; padding: 3px 10px; border-radius: 999px;
            background: rgba(245, 184, 83, 0.16); border: 1px solid rgba(245, 184, 83, 0.5);
            color: #fef3c7; font-size: 9.5px; font-weight: 700; letter-spacing: 0.7px; text-transform: uppercase;
        }
        .slip-ref { font-size: 9px; color: #94a3b8; margin-top: 3px; font-family: monospace; }

        /* Body Padding */
        .slip-body { padding: 13px 22px 8px; flex: 1; }

        /* Employee Info Card */
        .emp-grid {
            display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px;
            background: #f8fafc; border: 1px solid #e2e8f0; border-left: 4px solid #c5a880;
            border-radius: 8px; padding: 9px 13px; margin-bottom: 11px;
        }
        .emp-field-label { font-size: 8.5px; text-transform: uppercase; letter-spacing: 0.7px; color: #64748b; font-weight: 700; }
        .emp-field-val { font-size: 11.5px; font-weight: 700; color: #0a2534; margin-top: 1px; }
        .emp-field-sub { font-size: 9.5px; color: #475569; margin-top: 1px; }

        /* Section Title */
        .sec-head {
            display: flex; align-items: center; justify-content: space-between;
            font-size: 9.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.9px;
            padding: 5.5px 11px; border-radius: 6px 6px 0 0;
        }
        .sec-earn { background: #0a2534; color: #f5b853; }
        .sec-ded  { background: #7f1d1d; color: #fecaca; }

        /* Financial Table */
        .fin-table {
            width: 100%; border-collapse: collapse; margin-bottom: 10px;
            border: 1px solid #cbd5e1; border-top: none; font-size: 11px;
        }
        .fin-table td {
            padding: 5.2px 11px; border-bottom: 1px solid #e2e8f0;
        }
        .fin-table tr:nth-child(even) td { background: #fbfcfd; }
        .fin-table td.amt {
            text-align: right; font-variant-numeric: tabular-nums; font-weight: 600; color: #0f172a; width: 32%;
            font-family: 'Plus Jakarta Sans', monospace;
        }
        .fin-table td.lbl { color: #1e293b; font-weight: 500; }
        .fin-table td.lbl small { display: block; font-size: 9px; color: #64748b; font-weight: 400; margin-top: 0.5px; line-height: 1.2; }
        .fin-table tr.subtotal td {
            background: #eef4f7 !important; font-weight: 700; color: #0a2534;
            border-top: 1.5px solid #0a2534; border-bottom: 1.5px solid #0a2534; font-size: 11.5px; padding: 6px 11px;
        }
        .fin-table tr.subtotal-ded td {
            background: #fef2f2 !important; font-weight: 700; color: #991b1b;
            border-top: 1.5px solid #991b1b; border-bottom: 1.5px solid #991b1b; font-size: 11.5px; padding: 6px 11px;
        }
        .fin-table tr.ded-row td.amt { color: #b91c1c; }

        /* Bonus + Net Salary Luxury Highlight */
        .bonus-bar {
            display: flex; justify-content: space-between; align-items: center;
            padding: 6px 12px; background: #fffbeb; border: 1px solid #fde68a; border-radius: 7px;
            font-size: 11px; font-weight: 600; color: #92400e; margin-bottom: 9px;
        }
        .net-box {
            background: linear-gradient(135deg, #0a2534 0%, #12374a 100%);
            border: 2px solid #c5a880;
            border-radius: 10px;
            padding: 10px 15px;
            color: #ffffff;
            margin-bottom: 10px;
        }
        .net-row { display: flex; justify-content: space-between; align-items: baseline; gap: 10px; }
        .net-label { font-size: 11px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase; color: #dfc9a5; }
        .net-value { font-size: 19px; font-weight: 700; color: #ffffff; font-variant-numeric: tabular-nums; }
        .net-words {
            margin-top: 4px; padding-top: 4px; border-top: 1px dashed rgba(223, 201, 165, 0.35);
            font-size: 9.5px; color: #e2e8f0; font-style: italic;
        }

        /* Employer Statutory Card */
        .stat-box {
            background: #f5f3ff; border: 1px solid #ddd6fe; border-radius: 8px;
            padding: 8px 13px; margin-bottom: 6px;
        }
        .stat-title {
            font-size: 8.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.7px;
            color: #5b21b6; margin-bottom: 6px; display: flex; justify-content: space-between;
        }
        .stat-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; }
        .stat-item {
            background: #ffffff; border: 1px solid #ede9fe; border-radius: 6px; padding: 5px 9px;
            display: flex; justify-content: space-between; align-items: center; font-size: 10.5px;
        }
        .stat-item span { color: #4c1d95; font-weight: 600; }
        .stat-item strong { color: #1e1b4b; font-variant-numeric: tabular-nums; }

        /* Signatures Footer */
        .slip-footer {
            padding: 10px 22px 13px;
            border-top: 1px solid #e2e8f0;
            background: #fcfcfd;
        }
        .sig-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 44px; margin-top: 20px; margin-bottom: 10px; }
        .sig-line { border-top: 1.5px solid #334155; padding-top: 5px; font-size: 10.5px; font-weight: 700; color: #0a2534; }
        .sig-sub { font-size: 9px; color: #64748b; font-weight: 400; margin-top: 1px; }
        .foot-note {
            display: flex; justify-content: space-between; align-items: center;
            font-size: 8.5px; color: #64748b; padding-top: 6px; border-top: 1px solid #e2e8f0;
        }
        .preview-stamp {
            display: inline-block; padding: 1.5px 7px; border-radius: 4px;
            background: #fef3c7; color: #92400e; font-weight: 700; font-size: 8.5px; border: 1px solid #fcd34d;
        }

        /* Print Media: Crisp Single-Page A4 Vector PDF */
        @page { size: A4 portrait; margin: 5mm; }
        @media print {
            body { background: #ffffff !important; padding: 0 !important; }
            .toolbar { display: none !important; }
            #pdfRoot { max-width: none !important; margin: 0 !important; }
            .payslip-sheet {
                width: 100% !important; height: 284mm !important; max-height: 284mm !important;
                margin: 0 !important; overflow: hidden !important;
                border-radius: 0 !important; box-shadow: none !important; border: 1px solid #c5a880 !important;
            }
        }
    </style>
</head>
<body>

<!-- Top Action Bar -->
<div class="toolbar">
    <div class="toolbar-title">
        <i class="fa-solid fa-file-pdf" style="color:#f5b853; font-size:18px;"></i>
        <div>
            <div><?= $isBulkAll ? 'Bulk Monthly Pay Slips Pack' : htmlspecialchars($slips[0]['payslip_name'] ?? 'Pay Slip') ?></div>
            <div style="font-size:11px; color:#94a3b8; font-weight:400;"><?= htmlspecialchars($monthLabel) ?> • <?= count($slips) ?> Slip(s) Ready</div>
        </div>
        <span class="badge">A4 Luxury PDF</span>
    </div>
    <div class="toolbar-actions">
        <a href="payroll.php?month=<?= urlencode($monthParam) ?>" class="btn btn-back">
            <i class="fa-solid fa-arrow-left"></i> Back to Payroll
        </a>
        <button type="button" id="btnDownloadPdf" onclick="downloadPdfFile()" class="btn btn-gold">
            <i class="fa-solid fa-download"></i> Download PDF
        </button>
        <button type="button" onclick="window.print()" class="btn btn-sapphire">
            <i class="fa-solid fa-print"></i> Print / Save Vector PDF
        </button>
    </div>
</div>

<?php if (empty($slips)): ?>
    <div style="max-width:600px; margin:60px auto; background:#1e293b; color:#f8fafc; padding:32px; border-radius:16px; text-align:center; border:1px solid #334155;">
        <h2 style="font-family:'Playfair Display',serif; margin-bottom:10px;">No Pay Slips Found</h2>
        <p style="font-size:13px; color:#94a3b8; margin-bottom:20px;">Please select an employee or initialize payroll records for <?= htmlspecialchars($monthLabel) ?> first.</p>
        <a href="payroll.php?month=<?= urlencode($monthParam) ?>" class="btn btn-gold">Go to Payroll Dashboard</a>
    </div>
<?php else: ?>

<div id="pdfRoot">
    <?php foreach ($slips as $idx => $slip):
        $c = $slip['calc'];
        $isLast = ($idx === count($slips) - 1);
        $refCode = sprintf('PAY-%04d%02d-%s', $payYear, $payMonth, $slip['emp_no']);
        $showCommRow = in_array($c['commission_mode'], ['treatment_10pct', 'call_200']) || $c['commission_amount'] > 0;
        $showAddDays = ($c['commission_mode'] === 'additional_days' || $c['additional_days_amount'] > 0 || !$showCommRow);
    ?>
    <section class="payslip-sheet <?= !$isLast ? 'page-break' : '' ?>">
        <div>
            <!-- Luxury Sapphire Header -->
            <div class="slip-header">
                <div class="brand-left">
                    <?php if ($logoDataUri): ?>
                        <img src="<?= $logoDataUri ?>" alt="Sapphire Logo" class="brand-logo">
                    <?php endif; ?>
                    <div>
                        <div class="brand-name"><?= htmlspecialchars($companyTitle) ?></div>
                        <div class="brand-sub">Colombo's Premier Medical Cosmetology &amp; Aesthetic Sanctuary</div>
                        <div class="brand-contact">No. 05, Thimbirigasyaya Place, Colombo 05, Sri Lanka &nbsp;•&nbsp; Tel: +94 77 714 3626</div>
                    </div>
                </div>
                <div class="header-right">
                    <div class="doc-label">PAY SLIP</div>
                    <div class="month-pill">For the Month of <?= htmlspecialchars($monthLabel) ?></div>
                    <?php if (!empty($slip['is_pro_rata'])): ?>
                        <div style="font-size:10px; color:#fde68a; font-weight:700; margin-top:4px;">
                            Period: <?= date('d M Y', strtotime($slip['pay_period_start'])) ?> – <?= date('d M Y', strtotime($slip['pay_period_end'])) ?> (<?= (int)$slip['pro_rata_days'] ?> Days Pro-Rata)
                        </div>
                    <?php endif; ?>
                    <div class="slip-ref">REF: <?= htmlspecialchars($refCode) ?></div>
                </div>
            </div>

            <!-- Main Slip Body -->
            <div class="slip-body">
                <!-- Employee Identity Bar -->
                <div class="emp-grid">
                    <div style="grid-column: span 2;">
                        <div class="emp-field-label">Employee Name</div>
                        <div class="emp-field-val"><?= htmlspecialchars($slip['payslip_name']) ?></div>
                        <div class="emp-field-sub"><?= htmlspecialchars($slip['designation']) ?> • <?= htmlspecialchars($slip['department']) ?></div>
                    </div>
                    <div>
                        <div class="emp-field-label">Employee No / EPF No</div>
                        <div class="emp-field-val">#<?= htmlspecialchars($slip['emp_no']) ?></div>
                        <div class="emp-field-sub">EPF No: <?= $slip['epf_no'] !== '' ? htmlspecialchars($slip['epf_no']) : '—' ?></div>
                    </div>
                    <div>
                        <div class="emp-field-label">Attendance Summary</div>
                        <div class="emp-field-val">
                            <?= number_format($slip['present_days'], 0) ?>d Present
                            <?php if ($c['nopay_days'] > 0): ?>
                                <span style="color:#b91c1c;">• <?= number_format($c['nopay_days'], 1) ?>d NP</span>
                            <?php endif; ?>
                        </div>
                        <div class="emp-field-sub">
                            Paid Leave: <?= number_format($slip['paid_leave_days'], 1) ?>d
                            <?php if ($slip['is_preview']): ?>
                                &nbsp;<span class="preview-stamp">PREVIEW</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- 1. EARNINGS TABLE -->
                <div class="sec-head sec-earn">
                    <span>Earnings &amp; Allowances</span>
                    <span>Amount (LKR)</span>
                </div>
                <table class="fin-table">
                    <tbody>
                        <tr>
                            <td class="lbl">BASIC SALARY</td>
                            <td class="amt"><?= fmt_amt($c['basic_salary']) ?></td>
                        </tr>
                        <tr>
                            <td class="lbl">TRAVELING ALLOWANCE</td>
                            <td class="amt"><?= fmt_amt($c['traveling_allowance']) ?></td>
                        </tr>
                        <tr>
                            <td class="lbl">ATTENDANCE ALLOWANCE</td>
                            <td class="amt"><?= fmt_amt($c['attendance_allowance']) ?></td>
                        </tr>
                        <tr>
                            <td class="lbl">ALLOWANCE</td>
                            <td class="amt"><?= fmt_amt($c['other_allowance']) ?></td>
                        </tr>
                        <?php if ($showAddDays): ?>
                        <tr>
                            <td class="lbl">
                                ADDITIONAL DAYS
                                <?php if ($c['additional_days_count'] > 0): ?>
                                    <small><?= number_format($c['additional_days_count'], 1) ?> additional day(s)</small>
                                <?php endif; ?>
                            </td>
                            <td class="amt"><?= fmt_amt($c['additional_days_amount']) ?></td>
                        </tr>
                        <?php endif; ?>
                        <?php if ($showCommRow): ?>
                        <tr>
                            <td class="lbl">
                                <?php if ($c['commission_mode'] === 'treatment_10pct'): ?>
                                    COMMISSION (<?= number_format($c['commission_rate'], 0) ?>%)
                                    <?php if ($c['treatment_sales_total'] > 0): ?>
                                        <small><?= number_format($c['commission_rate'], 0) ?>% on Treatment Total of LKR <?= number_format($c['treatment_sales_total'], 2) ?></small>
                                    <?php endif; ?>
                                <?php elseif ($c['commission_mode'] === 'call_200'): ?>
                                    COMMISSION (CALL INCENTIVE)
                                    <?php if ($c['call_count'] > 0): ?>
                                        <small><?= (int)$c['call_count'] ?> completed call(s) × LKR <?= number_format($c['commission_rate'], 2) ?> / call</small>
                                    <?php endif; ?>
                                <?php else: ?>
                                    COMMISSION
                                <?php endif; ?>
                            </td>
                            <td class="amt"><?= fmt_amt($c['commission_amount']) ?></td>
                        </tr>
                        <?php endif; ?>
                        <tr class="subtotal">
                            <td>GROSS SALARY</td>
                            <td class="amt"><?= number_format($c['gross_salary'], 2) ?></td>
                        </tr>
                    </tbody>
                </table>

                <!-- 2. DEDUCTIONS TABLE (EPF 8% & NO-PAY SEPARATELY SHOWN) -->
                <div class="sec-head sec-ded">
                    <span>Deductions (Statutory &amp; Adjustments)</span>
                    <span>Amount (LKR)</span>
                </div>
                <table class="fin-table">
                    <tbody>
                        <tr class="ded-row">
                            <td class="lbl">
                                DEDUCTIONS
                                <?php if (!empty($slip['other_deductions_note'])): ?>
                                    <small><?= htmlspecialchars($slip['other_deductions_note']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td class="amt"><?= fmt_amt($c['other_deductions']) ?></td>
                        </tr>
                        <tr class="ded-row">
                            <td class="lbl">
                                EPF 8% (EMPLOYEE CONTRIBUTION)
                                <small><?= $c['epf_employee_enabled'] ? '8% calculated on Basic Salary (LKR ' . number_format($c['basic_salary'], 2) . ')' : 'Not applicable / Exempt' ?></small>
                            </td>
                            <td class="amt"><?= fmt_amt($c['epf_employee_8']) ?></td>
                        </tr>
                        <tr class="ded-row">
                            <td class="lbl">SALARY ADVANCE</td>
                            <td class="amt"><?= fmt_amt($c['salary_advance']) ?></td>
                        </tr>
                        <tr class="ded-row">
                            <td class="lbl">
                                NO PAY
                                <?php if ($c['nopay_days'] > 0 || $c['nopay_amount'] > 0): ?>
                                    <small><?= number_format($c['nopay_days'], 1) ?> day(s) × LKR <?= number_format($c['nopay_daily_rate'], 2) ?> / day</small>
                                <?php else: ?>
                                    <small>No unpaid absence deductions</small>
                                <?php endif; ?>
                            </td>
                            <td class="amt"><?= fmt_amt($c['nopay_amount']) ?></td>
                        </tr>
                        <tr class="subtotal-ded">
                            <td>TOTAL DEDUCTIONS</td>
                            <td class="amt"><?= $c['total_deductions'] > 0 ? number_format($c['total_deductions'], 2) : '—' ?></td>
                        </tr>
                    </tbody>
                </table>

                <!-- 3. BONUS ROW -->
                <div class="bonus-bar">
                    <span>BONUS / SPECIAL INCENTIVE</span>
                    <span style="font-variant-numeric:tabular-nums;">LKR <?= fmt_amt($c['bonus']) ?></span>
                </div>

                <!-- 4. NET SALARY PAYABLE HIGHLIGHT -->
                <div class="net-box">
                    <div class="net-row">
                        <div class="net-label">Net Salary Payable</div>
                        <div class="net-value">LKR <?= number_format($c['net_salary'], 2) ?></div>
                    </div>
                    <div class="net-words">
                        In Words: <?= htmlspecialchars(number_to_words_lkr($c['net_salary'])) ?>
                    </div>
                </div>

                <!-- 5. EMPLOYER STATUTORY CONTRIBUTIONS (SEPARATE FROM DEDUCTIONS) -->
                <div class="stat-box">
                    <div class="stat-title">
                        <span>Employer Statutory Contributions (Paid by Company — Not Deducted from Net Pay)</span>
                        <span><?= $c['epf_employer_enabled'] ? 'Active (15% of Basic)' : 'Not Applicable' ?></span>
                    </div>
                    <div class="stat-grid">
                        <div class="stat-item">
                            <span>EPF 12%</span>
                            <strong>LKR <?= fmt_amt($c['epf_employer_12']) ?></strong>
                        </div>
                        <div class="stat-item">
                            <span>ETF 3%</span>
                            <strong>LKR <?= fmt_amt($c['etf_employer_3']) ?></strong>
                        </div>
                        <div class="stat-item" style="background:#ede9fe;">
                            <span>Total Employer</span>
                            <strong>LKR <?= fmt_amt($c['epf_employer_12'] + $c['etf_employer_3']) ?></strong>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Signatures & Footer -->
        <div class="slip-footer">
            <div class="sig-grid">
                <div>
                    <div class="sig-line">Authorised Signatory</div>
                    <div class="sig-sub"><?= htmlspecialchars($companyTitle) ?></div>
                </div>
                <div>
                    <div class="sig-line">Employee Acknowledgement</div>
                    <div class="sig-sub"><?= htmlspecialchars($slip['payslip_name']) ?> &nbsp;•&nbsp; Date: ____ / ____ / <?= $payYear ?></div>
                </div>
            </div>
            <div class="foot-note">
                <span>Confidential Payroll Document • Generated on <?= date('d M Y, h:i A') ?></span>
                <span>Sapphire HR &amp; Payroll System • Colombo 05</span>
            </div>
        </div>
    </section>
    <?php endforeach; ?>
</div>

<?php endif; ?>

<script>
async function downloadPdfFile() {
    const btn = document.getElementById('btnDownloadPdf');
    const root = document.getElementById('pdfRoot');
    if (!root || typeof html2pdf === 'undefined') {
        window.print();
        return;
    }
    const origHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Generating PDF...';

    // Temporarily strip outer margin/shadow on sheets so A4 pages fit edge-to-edge cleanly
    const sheets = root.querySelectorAll('.payslip-sheet');
    sheets.forEach(s => {
        s.dataset.prevMargin = s.style.margin;
        s.dataset.prevShadow = s.style.boxShadow;
        s.dataset.prevRadius = s.style.borderRadius;
        s.style.margin = '0';
        s.style.boxShadow = 'none';
        s.style.borderRadius = '0';
    });

    try {
        await html2pdf().set({
            margin:       [4, 4, 4, 4],
            filename:     <?= json_encode($pdfFilename) ?>,
            image:        { type: 'jpeg', quality: 0.98 },
            html2canvas:  { scale: 2, useCORS: true, logging: false, scrollY: 0 },
            jsPDF:        { unit: 'mm', format: 'a4', orientation: 'portrait' },
            pagebreak:    { mode: ['css', 'legacy'] }
        }).from(root).save();
    } catch (e) {
        alert('Direct PDF export encountered an issue. Opening Print / Save as PDF instead.');
        window.print();
    } finally {
        sheets.forEach(s => {
            s.style.margin = s.dataset.prevMargin || '';
            s.style.boxShadow = s.dataset.prevShadow || '';
            s.style.borderRadius = s.dataset.prevRadius || '';
        });
        btn.disabled = false;
        btn.innerHTML = origHtml;
    }
}
</script>
</body>
</html>
