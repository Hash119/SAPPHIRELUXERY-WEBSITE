<?php
/**
 * Sapphire Luxury Aesthetics - Sales Reports & Therapist Category Sales Analytics
 * Includes: Date Range Sales Summary, Payment Split, Doctor Consultation/Procedure Revenue,
 *           Therapist-by-Category Detailed Sales Reports (e.g., Facial sales per therapist), CSV Export & Print.
 */
require_once __DIR__ . '/config/auth.php';
require_pos_access();

$fromDate = trim($_GET['from_date'] ?? '') ?: date('Y-m-01');
$toDate   = trim($_GET['to_date'] ?? '')   ?: date('Y-m-d');
$filterTherapistId = (int)($_GET['therapist_id'] ?? 0);
$filterCategory    = trim($_GET['category'] ?? '');
$filterPayMethod   = trim($_GET['payment_method'] ?? '');

// Master dropdowns
$staffList = $pdo->query("SELECT id, name, calling_name, designation FROM employees WHERE status = 'active' ORDER BY calling_name, name")->fetchAll();
$allCats = array_unique(array_merge(
    clinic_treatment_categories(),
    $pdo->query("SELECT DISTINCT category FROM clinic_invoice_items ORDER BY category")->fetchAll(PDO::FETCH_COLUMN)
));

// 1. Overall Sales Summary (Paid Invoices in range)
$invWhere = ["inv.status = 'Paid'", "inv.invoice_date >= ?", "inv.invoice_date <= ?"];
$invParams = [$fromDate, $toDate];
if ($filterPayMethod !== '') {
    $invWhere[] = "inv.payment_method = ?";
    $invParams[] = $filterPayMethod;
}

$sumSt = $pdo->prepare("
    SELECT
        COUNT(*) AS bill_count,
        COALESCE(SUM(inv.total_amount), 0) AS total_sales,
        COALESCE(SUM(inv.consultation_fee), 0) AS total_consult,
        COALESCE(SUM(inv.discount_amount), 0) AS total_discount,
        COALESCE(SUM(inv.cash_amount), 0) AS total_cash,
        COALESCE(SUM(inv.card_amount), 0) AS total_card,
        COALESCE(SUM(inv.transfer_amount), 0) AS total_transfer
    FROM clinic_invoices inv
    WHERE " . implode(' AND ', $invWhere)
);
$sumSt->execute($invParams);
$summary = $sumSt->fetch();

// 2. Detailed Line Items Query (Filtered by Date, Therapist, Category, Payment Method)
$liWhere = ["inv.status = 'Paid'", "inv.invoice_date >= ?", "inv.invoice_date <= ?"];
$liParams = [$fromDate, $toDate];
if ($filterTherapistId > 0) {
    $liWhere[] = "ii.therapist_id = ?";
    $liParams[] = $filterTherapistId;
}
if ($filterCategory !== '') {
    $liWhere[] = "ii.category = ?";
    $liParams[] = $filterCategory;
}
if ($filterPayMethod !== '') {
    $liWhere[] = "inv.payment_method = ?";
    $liParams[] = $filterPayMethod;
}

$detailSt = $pdo->prepare("
    SELECT ii.*, inv.invoice_no, inv.invoice_date, inv.client_name, inv.client_phone, inv.payment_method
    FROM clinic_invoice_items ii
    JOIN clinic_invoices inv ON inv.id = ii.invoice_id
    WHERE " . implode(' AND ', $liWhere) . "
    ORDER BY inv.invoice_date DESC, inv.id DESC, ii.id ASC
");
$detailSt->execute($liParams);
$detailRows = $detailSt->fetchAll();

// CSV Export Handler (Therapist Category Detailed Sales CSV!)
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Sapphire_Sales_Report_' . $fromDate . '_to_' . $toDate . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date', 'Invoice No', 'Client Name', 'Phone', 'Item Type', 'Treatment / Item', 'Category', 'Therapist', 'Doctor', 'Payment Method', 'Qty', 'Unit Price (LKR)', 'Line Total (LKR)']);
    foreach ($detailRows as $r) {
        fputcsv($out, [
            $r['invoice_date'], $r['invoice_no'], $r['client_name'], $r['client_phone'],
            $r['item_type'], $r['item_name'], $r['category'],
            $r['therapist_name'] ?: '-', $r['doctor_name'] ?: '-', $r['payment_method'],
            $r['qty'], $r['unit_price'], $r['line_total']
        ]);
    }
    fclose($out);
    exit;
}

// 3. Therapist-by-Category Sales Summary Aggregation
$therapistCatSummary = [];
$filteredTotalSales = 0.0;
foreach ($detailRows as $r) {
    $filteredTotalSales += (float)$r['line_total'];
    if ($r['item_type'] === 'Treatment') {
        $tName = $r['therapist_name'] ?: 'Unassigned Therapist';
        $tId   = (int)($r['therapist_id'] ?? 0);
        $cat   = $r['category'] ?: 'Other';
        $key   = $tId . '||' . $tName . '||' . $cat;
        if (!isset($therapistCatSummary[$key])) {
            $therapistCatSummary[$key] = [
                'therapist_id' => $tId,
                'therapist'    => $tName,
                'category'     => $cat,
                'sessions'     => 0,
                'sales'        => 0.0,
            ];
        }
        $therapistCatSummary[$key]['sessions']++;
        $therapistCatSummary[$key]['sales'] += (float)$r['line_total'];
    }
}
usort($therapistCatSummary, fn($a, $b) => $b['sales'] <=> $a['sales']);

// 4. Doctor Consultation & Procedure Revenue Breakdown
$docSt = $pdo->prepare("
    SELECT
        COALESCE(NULLIF(ii.doctor_name, ''), 'Unassigned / Clinic') AS doc_name,
        SUM(CASE WHEN ii.item_type = 'Consultation' THEN 1 ELSE 0 END) AS consult_count,
        SUM(CASE WHEN ii.item_type = 'Consultation' THEN ii.line_total ELSE 0 END) AS consult_revenue,
        SUM(CASE WHEN ii.item_type = 'Treatment' THEN 1 ELSE 0 END) AS proc_count,
        SUM(CASE WHEN ii.item_type = 'Treatment' THEN ii.line_total ELSE 0 END) AS proc_revenue,
        SUM(ii.line_total) AS total_rev
    FROM clinic_invoice_items ii
    JOIN clinic_invoices inv ON inv.id = ii.invoice_id
    WHERE inv.status = 'Paid' AND inv.invoice_date >= ? AND inv.invoice_date <= ?
    GROUP BY doc_name
    ORDER BY total_rev DESC
");
$docSt->execute([$fromDate, $toDate]);
$doctorReport = $docSt->fetchAll();

// 5. Category Revenue Totals
$catSt = $pdo->prepare("
    SELECT ii.category, COUNT(*) AS cnt, SUM(ii.line_total) AS rev
    FROM clinic_invoice_items ii
    JOIN clinic_invoices inv ON inv.id = ii.invoice_id
    WHERE inv.status = 'Paid' AND inv.invoice_date >= ? AND inv.invoice_date <= ?
    GROUP BY ii.category
    ORDER BY rev DESC
");
$catSt->execute([$fromDate, $toDate]);
$categoryReport = $catSt->fetchAll();

$pageTitle = 'Sales & Therapist Category Reports';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';
?>

<style>
@media print {
    aside, header, .no-print { display: none !important; }
    main { padding: 0 !important; }
    body, .bg-slate-950, .bg-slate-900\/90 { background: #fff !important; color: #000 !important; }
}
</style>

<div class="max-w-7xl mx-auto space-y-6">

    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 no-print">
        <div>
            <h2 class="text-2xl font-serif font-bold text-white">Clinic Sales &amp; Therapist Category Reports</h2>
            <p class="text-xs text-slate-400">Analyze clinic revenue by payment method, doctor consultation fees, and detailed therapist sales per treatment category (e.g. Facial, Laser, PRP).</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="clinic_reports.php?<?= http_build_query(array_merge($_GET, ['export' => 'csv'])) ?>"
               class="px-4 py-2 rounded-xl bg-emerald-500/20 hover:bg-emerald-500/30 text-emerald-300 text-xs font-bold border border-emerald-500/30">
                <i class="fa-solid fa-file-csv mr-1"></i>Export CSV
            </a>
            <button type="button" onclick="window.print()" class="px-4 py-2 rounded-xl bg-gold-500 hover:bg-gold-600 text-slate-950 text-xs font-bold">
                <i class="fa-solid fa-print mr-1"></i>Print Report
            </button>
        </div>
    </div>

    <!-- Filter Bar -->
    <form method="GET" action="clinic_reports.php" class="bg-slate-900/90 border border-slate-800 rounded-2xl p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 no-print">
        <div>
            <label class="block text-[10px] uppercase tracking-wider text-slate-400 font-semibold mb-1">From Date</label>
            <input type="date" name="from_date" value="<?= htmlspecialchars($fromDate) ?>" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-xs text-white">
        </div>
        <div>
            <label class="block text-[10px] uppercase tracking-wider text-slate-400 font-semibold mb-1">To Date</label>
            <input type="date" name="to_date" value="<?= htmlspecialchars($toDate) ?>" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-xs text-white">
        </div>
        <div>
            <label class="block text-[10px] uppercase tracking-wider text-slate-400 font-semibold mb-1">Therapist / Staff</label>
            <select name="therapist_id" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-xs text-white">
                <option value="0">All Therapists</option>
                <?php foreach ($staffList as $s): ?>
                    <option value="<?= $s['id'] ?>" <?= $filterTherapistId === (int)$s['id'] ? 'selected' : '' ?>><?= htmlspecialchars($s['calling_name'] ?: $s['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="block text-[10px] uppercase tracking-wider text-gold-400 font-semibold mb-1">Treatment Category</label>
            <select name="category" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-gold-500/40 text-xs text-white">
                <option value="">All Categories</option>
                <?php foreach ($allCats as $cat): ?>
                    <option value="<?= htmlspecialchars($cat) ?>" <?= $filterCategory === $cat ? 'selected' : '' ?>><?= htmlspecialchars($cat) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="block text-[10px] uppercase tracking-wider text-slate-400 font-semibold mb-1">Payment Method</label>
            <select name="payment_method" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-xs text-white">
                <option value="">All Methods</option>
                <?php foreach (['Cash', 'Card', 'Bank Transfer', 'Split'] as $pm): ?>
                    <option value="<?= $pm ?>" <?= $filterPayMethod === $pm ? 'selected' : '' ?>><?= $pm ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="flex items-end gap-1.5">
            <button type="submit" class="flex-1 py-2 rounded-xl bg-gold-500 hover:bg-gold-600 text-slate-950 text-xs font-bold">Filter</button>
            <a href="clinic_reports.php" class="px-3 py-2 rounded-xl bg-slate-800 text-slate-300 text-xs">Reset</a>
        </div>
    </form>

    <!-- OVERALL PERIOD KPIs -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        <div class="p-4 rounded-2xl bg-slate-900/90 border border-emerald-500/35">
            <div class="text-[10px] uppercase tracking-wider text-emerald-400 font-bold">Total Revenue</div>
            <div class="text-xl font-bold font-mono text-white mt-1"><?= lkr($summary['total_sales']) ?></div>
            <div class="text-[10px] text-slate-400 mt-0.5"><?= (int)$summary['bill_count'] ?> paid invoices</div>
        </div>
        <div class="p-4 rounded-2xl bg-slate-900/90 border border-slate-800">
            <div class="text-[10px] uppercase tracking-wider text-emerald-300 font-bold">Cash Collected</div>
            <div class="text-lg font-bold font-mono text-emerald-300 mt-1"><?= lkr($summary['total_cash']) ?></div>
        </div>
        <div class="p-4 rounded-2xl bg-slate-900/90 border border-slate-800">
            <div class="text-[10px] uppercase tracking-wider text-sky-300 font-bold">Card Payments</div>
            <div class="text-lg font-bold font-mono text-sky-300 mt-1"><?= lkr($summary['total_card']) ?></div>
        </div>
        <div class="p-4 rounded-2xl bg-slate-900/90 border border-slate-800">
            <div class="text-[10px] uppercase tracking-wider text-violet-300 font-bold">Bank Transfers</div>
            <div class="text-lg font-bold font-mono text-violet-300 mt-1"><?= lkr($summary['total_transfer']) ?></div>
        </div>
        <div class="p-4 rounded-2xl bg-slate-900/90 border border-gold-500/30">
            <div class="text-[10px] uppercase tracking-wider text-gold-400 font-bold">Consultation Fees</div>
            <div class="text-lg font-bold font-mono text-gold-300 mt-1"><?= lkr($summary['total_consult']) ?></div>
        </div>
    </div>

    <!-- THERAPIST CATEGORY SALES SUMMARY + DOCTOR REVENUE -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Therapist Sales by Treatment Category (e.g. Facial Sales per Therapist) -->
        <div class="lg:col-span-7 bg-slate-900/90 border border-gold-500/30 rounded-2xl p-5 shadow-xl space-y-3">
            <div>
                <h3 class="text-base font-serif font-bold text-white"><i class="fa-solid fa-award text-gold-400 mr-2"></i>Therapist Sales by Category</h3>
                <p class="text-xs text-slate-400">Click any Therapist + Category row (e.g. Facial) to drill down into every client &amp; treatment below.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-slate-800 text-[10px] uppercase tracking-wider text-slate-400">
                            <th class="py-2.5 px-3">Therapist / Staff</th>
                            <th class="py-2.5 px-3">Category</th>
                            <th class="py-2.5 px-3 text-center">Treatments</th>
                            <th class="py-2.5 px-3 text-right">Total Sales (LKR)</th>
                            <th class="py-2.5 px-3 text-right no-print">Details</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/70">
                        <?php if (empty($therapistCatSummary)): ?>
                            <tr><td colspan="5" class="py-8 text-center text-slate-500">No therapist treatment sales in this filter range.</td></tr>
                        <?php else: ?>
                            <?php foreach ($therapistCatSummary as $tc): ?>
                            <tr class="hover:bg-slate-800/40">
                                <td class="py-2.5 px-3 font-bold text-white"><?= htmlspecialchars($tc['therapist']) ?></td>
                                <td class="py-2.5 px-3"><span class="px-2 py-0.5 rounded-full bg-gold-500/15 text-gold-300 font-semibold text-[10px]"><?= htmlspecialchars($tc['category']) ?></span></td>
                                <td class="py-2.5 px-3 text-center font-mono text-slate-200"><?= (int)$tc['sessions'] ?></td>
                                <td class="py-2.5 px-3 text-right font-mono font-bold text-emerald-300"><?= lkr($tc['sales']) ?></td>
                                <td class="py-2.5 px-3 text-right no-print">
                                    <a href="clinic_reports.php?from_date=<?= urlencode($fromDate) ?>&to_date=<?= urlencode($toDate) ?>&therapist_id=<?= (int)$tc['therapist_id'] ?>&category=<?= urlencode($tc['category']) ?>"
                                       class="text-sky-400 hover:underline font-semibold">Drill Down →</a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Doctor Consultation & Procedure Revenue -->
        <div class="lg:col-span-5 bg-slate-900/90 border border-slate-800 rounded-2xl p-5 shadow-xl space-y-3">
            <div>
                <h3 class="text-base font-serif font-bold text-white"><i class="fa-solid fa-user-doctor text-sky-400 mr-2"></i>Doctor Revenue &amp; Consultations</h3>
                <p class="text-xs text-slate-400">Consultation fees + supervised procedure revenue per doctor.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-slate-800 text-[10px] uppercase tracking-wider text-slate-400">
                            <th class="py-2.5 px-2">Doctor</th>
                            <th class="py-2.5 px-2 text-right">Consultations</th>
                            <th class="py-2.5 px-2 text-right">Procedures</th>
                            <th class="py-2.5 px-2 text-right">Total (LKR)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/70">
                        <?php if (empty($doctorReport)): ?>
                            <tr><td colspan="4" class="py-8 text-center text-slate-500">No doctor billing data in this range.</td></tr>
                        <?php else: ?>
                            <?php foreach ($doctorReport as $dr): ?>
                            <tr class="hover:bg-slate-800/35">
                                <td class="py-2.5 px-2 font-bold text-white"><?= htmlspecialchars($dr['doc_name']) ?></td>
                                <td class="py-2.5 px-2 text-right font-mono text-gold-300">
                                    <?= number_format((float)$dr['consult_revenue'], 0) ?>
                                    <span class="block text-[10px] text-slate-500">(<?= (int)$dr['consult_count'] ?>)</span>
                                </td>
                                <td class="py-2.5 px-2 text-right font-mono text-sky-300">
                                    <?= number_format((float)$dr['proc_revenue'], 0) ?>
                                    <span class="block text-[10px] text-slate-500">(<?= (int)$dr['proc_count'] ?>)</span>
                                </td>
                                <td class="py-2.5 px-2 text-right font-mono font-bold text-emerald-300"><?= number_format((float)$dr['total_rev'], 0) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Category Share Mini-List -->
            <?php if (!empty($categoryReport)): ?>
            <div class="pt-3 border-t border-slate-800 space-y-1.5">
                <div class="text-[10px] uppercase tracking-wider text-slate-400 font-bold">Sales by Category</div>
                <?php foreach ($categoryReport as $cr): ?>
                <div class="flex items-center justify-between text-xs">
                    <span class="text-slate-300"><?= htmlspecialchars($cr['category']) ?> <span class="text-slate-500">(<?= (int)$cr['cnt'] ?>)</span></span>
                    <span class="font-mono font-semibold text-white"><?= lkr($cr['rev']) ?></span>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- DETAILED LINE-BY-LINE SALES REPORT -->
    <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-5 shadow-xl space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-base font-serif font-bold text-white"><i class="fa-solid fa-table-list text-emerald-400 mr-2"></i>Detailed Itemized Sales Report (<?= count($detailRows) ?> items)</h3>
                <p class="text-xs text-slate-400">
                    Period: <?= htmlspecialchars($fromDate) ?> to <?= htmlspecialchars($toDate) ?>
                    <?= $filterCategory ? ' · Category: ' . htmlspecialchars($filterCategory) : '' ?>
                    · Filtered Total: <strong class="text-emerald-300 font-mono"><?= lkr($filteredTotalSales) ?></strong>
                </p>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="border-b border-slate-800 text-[10px] uppercase tracking-wider text-slate-400">
                        <th class="py-2.5 px-3">Date &amp; Invoice</th>
                        <th class="py-2.5 px-3">Client Name</th>
                        <th class="py-2.5 px-3">Treatment / Item</th>
                        <th class="py-2.5 px-3">Category</th>
                        <th class="py-2.5 px-3">Therapist</th>
                        <th class="py-2.5 px-3">Doctor</th>
                        <th class="py-2.5 px-3">Payment</th>
                        <th class="py-2.5 px-3 text-right">Amount (LKR)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/70">
                    <?php if (empty($detailRows)): ?>
                        <tr><td colspan="8" class="py-10 text-center text-slate-500">No sales records match your selected filters.</td></tr>
                    <?php else: ?>
                        <?php foreach ($detailRows as $r): ?>
                        <tr class="hover:bg-slate-800/35">
                            <td class="py-2.5 px-3 whitespace-nowrap">
                                <span class="text-slate-200 font-mono"><?= htmlspecialchars($r['invoice_date']) ?></span>
                                <a href="clinic_receipt.php?id=<?= (int)$r['invoice_id'] ?>" target="_blank" class="block text-[10px] font-mono text-gold-400 hover:underline"><?= htmlspecialchars($r['invoice_no']) ?></a>
                            </td>
                            <td class="py-2.5 px-3 font-semibold text-white"><?= htmlspecialchars($r['client_name']) ?></td>
                            <td class="py-2.5 px-3 text-slate-200"><?= htmlspecialchars($r['item_name']) ?><?= (float)$r['qty'] > 1 ? ' ×' . (float)$r['qty'] : '' ?></td>
                            <td class="py-2.5 px-3"><span class="px-2 py-0.5 rounded bg-slate-800 text-gold-300 text-[10px] font-semibold"><?= htmlspecialchars($r['category']) ?></span></td>
                            <td class="py-2.5 px-3 text-emerald-300 font-semibold"><?= htmlspecialchars($r['therapist_name'] ?: '-') ?></td>
                            <td class="py-2.5 px-3 text-sky-300"><?= htmlspecialchars($r['doctor_name'] ?: '-') ?></td>
                            <td class="py-2.5 px-3 text-slate-300"><?= htmlspecialchars($r['payment_method']) ?></td>
                            <td class="py-2.5 px-3 text-right font-mono font-bold text-white"><?= lkr($r['line_total']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <tr class="bg-slate-950/80 font-bold border-t-2 border-gold-500/40">
                            <td colspan="7" class="py-3 px-3 text-right uppercase tracking-wider text-gold-400">Filtered Total</td>
                            <td class="py-3 px-3 text-right font-mono text-base text-emerald-400"><?= lkr($filteredTotalSales) ?></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
