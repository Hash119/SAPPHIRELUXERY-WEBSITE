<?php
/**
 * Sapphire Luxury Aesthetics - Clinic POS & Operations Dashboard
 * StoreMate-inspired Period Pills (Today / This Week / This Month / This Year),
 * Gradient KPI Cards, Sales Last 30 Days + Current Year Charts,
 * Treatments Done with Client Names, Appointments & Inventory Reorder Alerts.
 */
require_once __DIR__ . '/config/auth.php';
require_pos_access();

// Period selector (today | week | month | year | custom)
$period = $_GET['period'] ?? 'today';
$today = date('Y-m-d');
$customDate = trim($_GET['date'] ?? '');

if ($customDate !== '') {
    $period = 'custom';
    $startDate = $customDate;
    $endDate = $customDate;
    $periodLabel = $customDate;
} elseif ($period === 'week') {
    $startDate = date('Y-m-d', strtotime('monday this week'));
    $endDate = $today;
    $periodLabel = 'This Week (' . $startDate . ' → ' . $endDate . ')';
} elseif ($period === 'month') {
    $startDate = date('Y-m-01');
    $endDate = $today;
    $periodLabel = 'This Month (' . date('F Y') . ')';
} elseif ($period === 'year') {
    $startDate = date('Y-01-01');
    $endDate = $today;
    $periodLabel = 'This Year (' . date('Y') . ')';
} else {
    $period = 'today';
    $startDate = $today;
    $endDate = $today;
    $periodLabel = 'Today (' . $today . ')';
}

// 1. Selected Period Sales Summary
$salesSt = $pdo->prepare("
    SELECT
        COUNT(*) AS invoice_count,
        COALESCE(SUM(total_amount), 0) AS total_sales,
        COALESCE(SUM(consultation_fee), 0) AS total_consult_fees,
        COALESCE(SUM(discount_amount), 0) AS total_discounts,
        COALESCE(SUM(cash_amount), 0) AS total_cash,
        COALESCE(SUM(card_amount), 0) AS total_card,
        COALESCE(SUM(transfer_amount), 0) AS total_transfer
    FROM clinic_invoices
    WHERE invoice_date >= ? AND invoice_date <= ? AND status = 'Paid'
");
$salesSt->execute([$startDate, $endDate]);
$sales = $salesSt->fetch();

// 2. Treatments & Items Billed in Selected Period WITH Client Names
$treatSt = $pdo->prepare("
    SELECT ii.*, inv.invoice_no, inv.invoice_date, inv.client_id, inv.client_name, inv.client_phone, inv.payment_method
    FROM clinic_invoice_items ii
    JOIN clinic_invoices inv ON inv.id = ii.invoice_id
    WHERE inv.invoice_date >= ? AND inv.invoice_date <= ? AND inv.status = 'Paid'
    ORDER BY inv.invoice_date DESC, inv.id DESC, ii.id ASC
    LIMIT 100
");
$treatSt->execute([$startDate, $endDate]);
$periodItems = $treatSt->fetchAll();

// 3. Appointments Queue for Selected Period (or Today)
$aptStart = ($period === 'today' || $period === 'custom') ? $startDate : $today;
$aptSt = $pdo->prepare("
    SELECT a.*, c.full_name AS client_name, c.phone AS client_phone
    FROM clinic_appointments a
    JOIN clinic_clients c ON c.id = a.client_id
    WHERE a.appointment_date = ?
    ORDER BY a.appointment_time ASC
");
$aptSt->execute([$aptStart]);
$dayAppts = $aptSt->fetchAll();

// 4. Low-Stock / Reorder Level Alerts
$lowStockItems = $pdo->query("
    SELECT * FROM clinic_inventory
    WHERE status = 'active' AND current_stock <= reorder_level
    ORDER BY (current_stock <= 0) DESC, current_stock ASC
    LIMIT 15
")->fetchAll();

// 5. Chart 1 Data: Sales Last 30 Days (Daily)
$d30Start = date('Y-m-d', strtotime('-29 days'));
$c30St = $pdo->prepare("
    SELECT invoice_date, COALESCE(SUM(total_amount), 0) AS rev
    FROM clinic_invoices
    WHERE status = 'Paid' AND invoice_date >= ? AND invoice_date <= ?
    GROUP BY invoice_date
");
$c30St->execute([$d30Start, $today]);
$c30Map = [];
foreach ($c30St->fetchAll() as $r) $c30Map[$r['invoice_date']] = (float)$r['rev'];

$labels30 = [];
$values30 = [];
for ($i = 29; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-{$i} days"));
    $labels30[] = date('d M', strtotime($d));
    $values30[] = $c30Map[$d] ?? 0;
}

// 6. Chart 2 Data: Sales Current Year (Jan - Dec Monthly)
$curYear = date('Y');
$cYrSt = $pdo->prepare("
    SELECT MONTH(invoice_date) AS m, COALESCE(SUM(total_amount), 0) AS rev
    FROM clinic_invoices
    WHERE status = 'Paid' AND YEAR(invoice_date) = ?
    GROUP BY MONTH(invoice_date)
");
$cYrSt->execute([$curYear]);
$cYrMap = [];
foreach ($cYrSt->fetchAll() as $r) $cYrMap[(int)$r['m']] = (float)$r['rev'];

$labelsYr = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
$valuesYr = [];
for ($m = 1; $m <= 12; $m++) {
    $valuesYr[] = $cYrMap[$m] ?? 0;
}

$pageTitle = 'Clinic POS Dashboard';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';
?>

<div class="max-w-7xl mx-auto space-y-6">

    <!-- Header & StoreMate-Style Period Switcher Pills -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <h2 class="text-2xl font-serif font-bold text-white">Clinic POS &amp; Sales Dashboard</h2>
            <p class="text-xs text-slate-400">Showing analytics for <strong class="text-sky-400"><?= htmlspecialchars($periodLabel) ?></strong></p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <!-- Period Pills (Today | This Week | This Month | This Year) -->
            <div class="inline-flex items-center rounded-full bg-slate-900 border border-slate-800 p-1 text-xs font-semibold">
                <a href="clinic_dashboard.php?period=today" class="px-3.5 py-1.5 rounded-full transition-all <?= $period === 'today' ? 'bg-sky-500 text-slate-950 font-bold shadow' : 'text-slate-300 hover:text-white' ?>">Today</a>
                <a href="clinic_dashboard.php?period=week" class="px-3.5 py-1.5 rounded-full transition-all <?= $period === 'week' ? 'bg-sky-500 text-slate-950 font-bold shadow' : 'text-slate-300 hover:text-white' ?>">This Week</a>
                <a href="clinic_dashboard.php?period=month" class="px-3.5 py-1.5 rounded-full transition-all <?= $period === 'month' ? 'bg-sky-500 text-slate-950 font-bold shadow' : 'text-slate-300 hover:text-white' ?>">This Month</a>
                <a href="clinic_dashboard.php?period=year" class="px-3.5 py-1.5 rounded-full transition-all <?= $period === 'year' ? 'bg-sky-500 text-slate-950 font-bold shadow' : 'text-slate-300 hover:text-white' ?>">This Year</a>
            </div>

            <form method="GET" class="inline-flex items-center">
                <input type="date" name="date" value="<?= htmlspecialchars($customDate ?: $today) ?>" onchange="this.form.submit()"
                       class="px-3 py-1.5 rounded-full bg-slate-900 border border-slate-700 text-xs text-slate-200" title="Pick Specific Date">
            </form>

            <a href="clinic_pos.php" class="px-4 py-2 rounded-full bg-emerald-500 hover:bg-emerald-600 text-slate-950 text-xs font-bold shadow-lg shadow-emerald-500/20">
                <i class="fa-solid fa-cash-register mr-1"></i>New POS Bill
            </a>
        </div>
    </div>

    <!-- STOREMATE-STYLE VIBRANT KPI CARDS -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4">
        <!-- Total Sales -->
        <div class="p-4 rounded-2xl bg-gradient-to-br from-sky-600/25 via-slate-900 to-slate-900 border border-sky-500/40 shadow-lg flex items-center gap-3.5">
            <div class="w-11 h-11 rounded-xl bg-gradient-to-br from-sky-500 to-cyan-500 text-slate-950 flex items-center justify-center shrink-0 shadow">
                <i class="fa-solid fa-cart-shopping text-base"></i>
            </div>
            <div class="min-w-0">
                <div class="text-[10px] uppercase tracking-wider text-sky-300 font-bold">Total Sales</div>
                <div class="text-base font-bold font-mono text-white truncate">Rs <?= number_format((float)$sales['total_sales'], 0) ?></div>
                <div class="text-[10px] text-slate-400"><?= (int)$sales['invoice_count'] ?> bill(s)</div>
            </div>
        </div>

        <!-- Cash -->
        <div class="p-4 rounded-2xl bg-gradient-to-br from-emerald-600/20 via-slate-900 to-slate-900 border border-emerald-500/35 shadow-lg flex items-center gap-3.5">
            <div class="w-11 h-11 rounded-xl bg-gradient-to-br from-emerald-500 to-teal-500 text-slate-950 flex items-center justify-center shrink-0 shadow">
                <i class="fa-solid fa-money-bill-wave text-base"></i>
            </div>
            <div class="min-w-0">
                <div class="text-[10px] uppercase tracking-wider text-emerald-300 font-bold">Cash Sales</div>
                <div class="text-base font-bold font-mono text-white truncate">Rs <?= number_format((float)$sales['total_cash'], 0) ?></div>
                <div class="text-[10px] text-slate-400">Cash drawer</div>
            </div>
        </div>

        <!-- Card -->
        <div class="p-4 rounded-2xl bg-gradient-to-br from-indigo-600/20 via-slate-900 to-slate-900 border border-indigo-500/35 shadow-lg flex items-center gap-3.5">
            <div class="w-11 h-11 rounded-xl bg-gradient-to-br from-indigo-500 to-purple-500 text-white flex items-center justify-center shrink-0 shadow">
                <i class="fa-solid fa-credit-card text-base"></i>
            </div>
            <div class="min-w-0">
                <div class="text-[10px] uppercase tracking-wider text-indigo-300 font-bold">Card Sales</div>
                <div class="text-base font-bold font-mono text-white truncate">Rs <?= number_format((float)$sales['total_card'], 0) ?></div>
                <div class="text-[10px] text-slate-400">POS machine</div>
            </div>
        </div>

        <!-- Bank Transfer -->
        <div class="p-4 rounded-2xl bg-gradient-to-br from-violet-600/20 via-slate-900 to-slate-900 border border-violet-500/35 shadow-lg flex items-center gap-3.5">
            <div class="w-11 h-11 rounded-xl bg-gradient-to-br from-violet-500 to-fuchsia-500 text-white flex items-center justify-center shrink-0 shadow">
                <i class="fa-solid fa-building-columns text-base"></i>
            </div>
            <div class="min-w-0">
                <div class="text-[10px] uppercase tracking-wider text-violet-300 font-bold">Bank Transfer</div>
                <div class="text-base font-bold font-mono text-white truncate">Rs <?= number_format((float)$sales['total_transfer'], 0) ?></div>
                <div class="text-[10px] text-slate-400">Online bank</div>
            </div>
        </div>

        <!-- Doctor Consultation Fees -->
        <div class="p-4 rounded-2xl bg-gradient-to-br from-amber-600/20 via-slate-900 to-slate-900 border border-amber-500/35 shadow-lg flex items-center gap-3.5">
            <div class="w-11 h-11 rounded-xl bg-gradient-to-br from-amber-400 to-gold-500 text-slate-950 flex items-center justify-center shrink-0 shadow">
                <i class="fa-solid fa-user-doctor text-base"></i>
            </div>
            <div class="min-w-0">
                <div class="text-[10px] uppercase tracking-wider text-amber-300 font-bold">Consult Fees</div>
                <div class="text-base font-bold font-mono text-white truncate">Rs <?= number_format((float)$sales['total_consult_fees'], 0) ?></div>
                <div class="text-[10px] text-slate-400">Doctor fees</div>
            </div>
        </div>

        <!-- Reorder Alerts -->
        <a href="clinic_inventory.php?tab=inventory&low_only=1" class="p-4 rounded-2xl bg-gradient-to-br from-rose-600/20 via-slate-900 to-slate-900 border <?= count($lowStockItems) > 0 ? 'border-rose-500/50' : 'border-slate-800' ?> shadow-lg flex items-center gap-3.5 hover:scale-[1.01] transition-transform">
            <div class="w-11 h-11 rounded-xl bg-gradient-to-br from-rose-500 to-orange-500 text-white flex items-center justify-center shrink-0 shadow">
                <i class="fa-solid fa-boxes-stacked text-base"></i>
            </div>
            <div class="min-w-0">
                <div class="text-[10px] uppercase tracking-wider text-rose-300 font-bold">Reorder Alerts</div>
                <div class="text-lg font-bold text-white"><?= count($lowStockItems) ?> <span class="text-xs font-normal text-slate-400">item(s)</span></div>
                <div class="text-[10px] text-rose-300">Low stock →</div>
            </div>
        </a>
    </div>

    <!-- STOREMATE-STYLE DUAL SALES CHARTS (LAST 30 DAYS + CURRENT YEAR) -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-slate-900/90 border border-slate-800 rounded-2xl overflow-hidden shadow-xl">
            <div class="px-5 py-3 bg-gradient-to-r from-sky-600/25 to-cyan-600/15 border-b border-slate-800 flex items-center justify-between">
                <h3 class="text-sm font-bold text-white"><i class="fa-solid fa-chart-line text-sky-400 mr-2"></i>Sales Last 30 Days</h3>
                <span class="text-[10px] font-mono text-sky-300">Daily Revenue (LKR)</span>
            </div>
            <div class="p-4 h-64">
                <canvas id="chartSales30"></canvas>
            </div>
        </div>

        <div class="bg-slate-900/90 border border-slate-800 rounded-2xl overflow-hidden shadow-xl">
            <div class="px-5 py-3 bg-gradient-to-r from-indigo-600/25 to-sky-600/15 border-b border-slate-800 flex items-center justify-between">
                <h3 class="text-sm font-bold text-white"><i class="fa-solid fa-chart-area text-indigo-400 mr-2"></i>Sales Current Year (<?= htmlspecialchars($curYear) ?>)</h3>
                <span class="text-[10px] font-mono text-indigo-300">Monthly Revenue (LKR)</span>
            </div>
            <div class="p-4 h-64">
                <canvas id="chartSalesYear"></canvas>
            </div>
        </div>
    </div>

    <!-- TREATMENTS & BILLS DONE WITH CLIENT NAMES -->
    <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-5 shadow-xl space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-base font-serif font-bold text-white"><i class="fa-solid fa-sparkles text-gold-400 mr-2"></i>Treatments &amp; Services Billed — <?= htmlspecialchars($periodLabel) ?></h3>
                <p class="text-xs text-slate-400">Shows Client Name, Treatment, Category, Doctor, Therapist, Payment Method &amp; Amount.</p>
            </div>
            <a href="clinic_reports.php?from_date=<?= htmlspecialchars($startDate) ?>&to_date=<?= htmlspecialchars($endDate) ?>" class="text-xs font-semibold text-gold-400 hover:underline">Open Full Sales &amp; Therapist Report →</a>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="border-b border-slate-800 text-[11px] uppercase tracking-wider text-slate-400">
                        <th class="py-2.5 px-3">Date &amp; Client Name</th>
                        <th class="py-2.5 px-3">Treatment / Item</th>
                        <th class="py-2.5 px-3">Category</th>
                        <th class="py-2.5 px-3">Doctor &amp; Therapist</th>
                        <th class="py-2.5 px-3">Payment</th>
                        <th class="py-2.5 px-3 text-right">Amount (LKR)</th>
                        <th class="py-2.5 px-3 text-right">Receipt</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/70">
                    <?php if (empty($periodItems)): ?>
                        <tr><td colspan="7" class="py-10 text-center text-slate-500">No treatments or invoices billed in this period yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($periodItems as $it): ?>
                        <tr class="hover:bg-slate-800/35">
                            <td class="py-3 px-3">
                                <?php if ($it['client_id']): ?>
                                    <a href="clinic_clients.php?client_id=<?= (int)$it['client_id'] ?>" class="font-bold text-white hover:text-gold-400"><?= htmlspecialchars($it['client_name']) ?></a>
                                <?php else: ?>
                                    <span class="font-bold text-white"><?= htmlspecialchars($it['client_name']) ?></span>
                                <?php endif; ?>
                                <span class="block text-[10px] text-slate-500"><?= htmlspecialchars($it['invoice_date']) ?><?= $it['client_phone'] ? ' · ' . htmlspecialchars($it['client_phone']) : '' ?></span>
                            </td>
                            <td class="py-3 px-3 font-semibold text-slate-200"><?= htmlspecialchars($it['item_name']) ?><?= (float)$it['qty'] > 1 ? ' ×' . (float)$it['qty'] : '' ?></td>
                            <td class="py-3 px-3"><span class="px-2 py-0.5 rounded bg-slate-800 text-gold-300 font-semibold text-[10px]"><?= htmlspecialchars($it['category']) ?></span></td>
                            <td class="py-3 px-3 text-slate-300">
                                <?= $it['doctor_name'] ? '<span class="text-sky-300">' . htmlspecialchars($it['doctor_name']) . '</span>' : '-' ?>
                                <?= $it['therapist_name'] ? '<span class="block text-[10px] text-emerald-300">Therapist: ' . htmlspecialchars($it['therapist_name']) . '</span>' : '' ?>
                            </td>
                            <td class="py-3 px-3"><span class="px-2 py-0.5 rounded-full bg-slate-800 text-slate-300 text-[10px] font-bold"><?= htmlspecialchars($it['payment_method']) ?></span></td>
                            <td class="py-3 px-3 text-right font-mono font-bold text-emerald-300"><?= lkr($it['line_total']) ?></td>
                            <td class="py-3 px-3 text-right">
                                <a href="clinic_receipt.php?id=<?= (int)$it['invoice_id'] ?>" target="_blank" class="text-gold-400 hover:underline font-mono"><?= htmlspecialchars($it['invoice_no']) ?></a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- BOTTOM 2-COLUMN: APPOINTMENTS + INVENTORY REORDER ALERTS -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div class="lg:col-span-7 bg-slate-900/90 border border-slate-800 rounded-2xl p-5 shadow-xl space-y-3">
            <div class="flex items-center justify-between">
                <h3 class="text-base font-serif font-bold text-white"><i class="fa-solid fa-calendar-day text-violet-400 mr-2"></i>Appointments on <?= htmlspecialchars($aptStart) ?> (<?= count($dayAppts) ?>)</h3>
                <a href="clinic_appointments.php?view=today" class="text-xs text-violet-400 hover:underline font-semibold">Manage All →</a>
            </div>
            <?php if (empty($dayAppts)): ?>
                <p class="text-xs text-slate-500 py-8 text-center">No appointments scheduled for <?= htmlspecialchars($aptStart) ?>.</p>
            <?php else: ?>
                <div class="space-y-2.5">
                    <?php foreach ($dayAppts as $ap): ?>
                    <div class="p-3.5 rounded-xl bg-slate-950/60 border border-slate-800 flex flex-wrap items-center justify-between gap-2 text-xs">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="font-bold text-gold-400"><?= format_time_12h($ap['appointment_time']) ?></span>
                                <a href="clinic_clients.php?client_id=<?= (int)$ap['client_id'] ?>" class="font-bold text-white hover:text-gold-400"><?= htmlspecialchars($ap['client_name']) ?></a>
                                <?php if ($ap['is_rescheduled']): ?><span class="px-1.5 py-0.5 rounded bg-amber-500/20 text-amber-300 text-[10px] font-bold">Rescheduled</span><?php endif; ?>
                            </div>
                            <div class="text-[11px] text-slate-400 mt-0.5">
                                <?= htmlspecialchars($ap['treatment_name']) ?> · Dr: <?= htmlspecialchars($ap['doctor_name'] ?: '-') ?> · Staff: <?= htmlspecialchars(clinic_format_therapists($ap['primary_therapist_name'], $ap['additional_therapists_json'])) ?>
                            </div>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="px-2 py-0.5 rounded-full bg-slate-800 text-slate-300 text-[10px] font-bold"><?= htmlspecialchars($ap['status']) ?></span>
                            <?php if (empty($ap['invoice_id']) && $ap['status'] !== 'Cancelled'): ?>
                                <a href="clinic_pos.php?appointment_id=<?= (int)$ap['id'] ?>" class="px-2.5 py-1 rounded-lg bg-emerald-500/20 text-emerald-300 font-bold hover:bg-emerald-500/30">POS Bill</a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="lg:col-span-5 bg-slate-900/90 border border-slate-800 rounded-2xl p-5 shadow-xl space-y-3">
            <div class="flex items-center justify-between">
                <h3 class="text-base font-serif font-bold text-white"><i class="fa-solid fa-bell text-rose-400 mr-2"></i>Inventory Reorder Alerts</h3>
                <a href="clinic_inventory.php?tab=inventory&low_only=1" class="text-xs text-rose-400 hover:underline font-semibold">Restock →</a>
            </div>
            <?php if (empty($lowStockItems)): ?>
                <div class="py-8 text-center text-xs text-emerald-400">
                    <i class="fa-solid fa-circle-check text-2xl mb-2 block"></i>
                    All inventory items are safely above their reorder levels!
                </div>
            <?php else: ?>
                <div class="space-y-2">
                    <?php foreach ($lowStockItems as $iv): ?>
                    <div class="p-3 rounded-xl bg-rose-500/10 border border-rose-500/25 flex items-center justify-between gap-2 text-xs">
                        <div class="min-w-0">
                            <div class="font-bold text-white truncate"><?= htmlspecialchars($iv['item_name']) ?></div>
                            <div class="text-[10px] text-rose-300">Stock: <strong><?= (float)$iv['current_stock'] ?> <?= htmlspecialchars($iv['unit']) ?></strong> · Reorder At: <?= (float)$iv['reorder_level'] ?></div>
                        </div>
                        <a href="clinic_inventory.php?tab=inventory&low_only=1" class="px-2.5 py-1 rounded-lg bg-rose-500 text-white font-bold text-[10px] shrink-0">Order</a>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    if (typeof Chart === 'undefined') return;
    const isLight = !document.documentElement.classList.contains('dark');
    const gridColor = isLight ? 'rgba(15, 23, 42, 0.08)' : 'rgba(148, 163, 184, 0.12)';
    const tickColor = isLight ? '#475569' : '#94A3B8';

    const commonOpts = {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            x: { grid: { color: gridColor }, ticks: { color: tickColor, font: { size: 10 }, maxTicksLimit: 10 } },
            y: { beginAtZero: true, grid: { color: gridColor }, ticks: { color: tickColor, font: { size: 10 }, callback: v => 'Rs ' + Number(v).toLocaleString() } }
        }
    };

    const ctx30 = document.getElementById('chartSales30');
    if (ctx30) {
        new Chart(ctx30, {
            type: 'line',
            data: {
                labels: <?= json_encode($labels30) ?>,
                datasets: [{
                    label: 'Daily Sales (LKR)',
                    data: <?= json_encode($values30) ?>,
                    borderColor: '#38BDF8',
                    backgroundColor: 'rgba(56, 189, 248, 0.14)',
                    borderWidth: 2.5,
                    pointRadius: 3,
                    pointBackgroundColor: '#38BDF8',
                    tension: 0.3,
                    fill: true
                }]
            },
            options: commonOpts
        });
    }

    const ctxYr = document.getElementById('chartSalesYear');
    if (ctxYr) {
        new Chart(ctxYr, {
            type: 'line',
            data: {
                labels: <?= json_encode($labelsYr) ?>,
                datasets: [{
                    label: 'Monthly Sales (LKR)',
                    data: <?= json_encode($valuesYr) ?>,
                    borderColor: '#818CF8',
                    backgroundColor: 'rgba(129, 140, 248, 0.16)',
                    borderWidth: 2.5,
                    pointRadius: 4,
                    pointBackgroundColor: '#818CF8',
                    tension: 0.3,
                    fill: true
                }]
            },
            options: commonOpts
        });
    }
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
