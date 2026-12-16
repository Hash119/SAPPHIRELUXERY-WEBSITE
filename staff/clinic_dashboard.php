<?php
/**
 * Sapphire Luxury Aesthetics - Clinic Live Daily Dashboard
 * Today's Total Sales (Cash / Card / Transfer), Doctor Consultation Fees,
 * Treatments Done with Client Names, Today's Appointments & Inventory Reorder Alerts.
 */
require_once __DIR__ . '/config/auth.php';
require_pos_access();

$selectedDate = trim($_GET['date'] ?? '') ?: date('Y-m-d');

// 1. Selected Day Sales Summary (Paid Invoices)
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
    WHERE invoice_date = ? AND status = 'Paid'
");
$salesSt->execute([$selectedDate]);
$sales = $salesSt->fetch();

// 2. Today's Treatments Performed / Billed WITH Client Names
$treatSt = $pdo->prepare("
    SELECT ii.*, inv.invoice_no, inv.client_id, inv.client_name, inv.client_phone, inv.payment_method, inv.created_at AS billed_at
    FROM clinic_invoice_items ii
    JOIN clinic_invoices inv ON inv.id = ii.invoice_id
    WHERE inv.invoice_date = ? AND inv.status = 'Paid'
    ORDER BY inv.id DESC, ii.id ASC
");
$treatSt->execute([$selectedDate]);
$todayItems = $treatSt->fetchAll();

// 3. Today's Appointments Queue
$aptSt = $pdo->prepare("
    SELECT a.*, c.full_name AS client_name, c.phone AS client_phone
    FROM clinic_appointments a
    JOIN clinic_clients c ON c.id = a.client_id
    WHERE a.appointment_date = ?
    ORDER BY a.appointment_time ASC
");
$aptSt->execute([$selectedDate]);
$todayAppts = $aptSt->fetchAll();

// 4. Low-Stock / Reorder Level Alerts
$lowStockItems = $pdo->query("
    SELECT * FROM clinic_inventory
    WHERE status = 'active' AND current_stock <= reorder_level
    ORDER BY (current_stock <= 0) DESC, current_stock ASC
    LIMIT 15
")->fetchAll();

// 5. Category breakdown for selected day
$catTotals = [];
foreach ($todayItems as $it) {
    $cat = $it['category'] ?: 'Other';
    $catTotals[$cat] = ($catTotals[$cat] ?? 0) + (float)$it['line_total'];
}
arsort($catTotals);

$pageTitle = 'Clinic Live Dashboard';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';
?>

<div class="max-w-7xl mx-auto space-y-6">

    <!-- Header + Date Selector -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h2 class="text-2xl font-serif font-bold text-white">Clinic Operations &amp; Daily Sales Dashboard</h2>
            <p class="text-xs text-slate-400">Live overview for <strong class="text-gold-400"><?= htmlspecialchars($selectedDate) ?></strong><?= $selectedDate === date('Y-m-d') ? ' (Today)' : '' ?></p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <form method="GET" class="flex items-center gap-2">
                <input type="date" name="date" value="<?= htmlspecialchars($selectedDate) ?>" onchange="this.form.submit()"
                       class="px-3 py-2 rounded-xl bg-slate-900 border border-slate-700 text-xs text-white">
                <?php if ($selectedDate !== date('Y-m-d')): ?>
                    <a href="clinic_dashboard.php" class="px-3 py-2 rounded-xl bg-slate-800 text-slate-300 text-xs font-semibold">Today</a>
                <?php endif; ?>
            </form>
            <a href="clinic_pos.php" class="px-4 py-2 rounded-xl bg-emerald-500 hover:bg-emerald-600 text-slate-950 text-xs font-bold shadow-lg shadow-emerald-500/20">
                <i class="fa-solid fa-cash-register mr-1"></i>New POS Bill
            </a>
            <a href="clinic_appointments.php" class="px-4 py-2 rounded-xl bg-gold-500 hover:bg-gold-600 text-slate-950 text-xs font-bold">
                <i class="fa-solid fa-calendar-plus mr-1"></i>New Appointment
            </a>
        </div>
    </div>

    <!-- TOP KPI CARDS -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <!-- Total Sales -->
        <div class="p-5 rounded-2xl bg-slate-900/90 border border-emerald-500/35 shadow-xl">
            <div class="flex items-center justify-between">
                <span class="text-[11px] uppercase tracking-wider text-emerald-400 font-bold">Total Sales</span>
                <span class="w-9 h-9 rounded-xl bg-emerald-500/15 text-emerald-400 flex items-center justify-center"><i class="fa-solid fa-coins"></i></span>
            </div>
            <div class="text-2xl font-bold text-white font-mono mt-2"><?= lkr($sales['total_sales']) ?></div>
            <div class="text-[11px] text-slate-400 mt-1"><?= (int)$sales['invoice_count'] ?> paid bill(s)</div>
        </div>

        <!-- Payment Split (Cash / Card / Transfer) -->
        <div class="p-5 rounded-2xl bg-slate-900/90 border border-slate-800 shadow-xl">
            <div class="flex items-center justify-between">
                <span class="text-[11px] uppercase tracking-wider text-sky-400 font-bold">Payment Split</span>
                <span class="w-9 h-9 rounded-xl bg-sky-500/15 text-sky-400 flex items-center justify-center"><i class="fa-solid fa-credit-card"></i></span>
            </div>
            <div class="mt-2 space-y-1 text-xs">
                <div class="flex justify-between"><span class="text-slate-400">Cash:</span><strong class="font-mono text-emerald-300"><?= number_format((float)$sales['total_cash'], 0) ?></strong></div>
                <div class="flex justify-between"><span class="text-slate-400">Card:</span><strong class="font-mono text-sky-300"><?= number_format((float)$sales['total_card'], 0) ?></strong></div>
                <div class="flex justify-between"><span class="text-slate-400">Transfer:</span><strong class="font-mono text-violet-300"><?= number_format((float)$sales['total_transfer'], 0) ?></strong></div>
            </div>
        </div>

        <!-- Doctor Consultation Fees -->
        <div class="p-5 rounded-2xl bg-slate-900/90 border border-gold-500/30 shadow-xl">
            <div class="flex items-center justify-between">
                <span class="text-[11px] uppercase tracking-wider text-gold-400 font-bold">Doctor Consultation Fees</span>
                <span class="w-9 h-9 rounded-xl bg-gold-500/15 text-gold-400 flex items-center justify-center"><i class="fa-solid fa-user-doctor"></i></span>
            </div>
            <div class="text-2xl font-bold text-gold-300 font-mono mt-2"><?= lkr($sales['total_consult_fees']) ?></div>
            <div class="text-[11px] text-slate-400 mt-1">Included in total sales</div>
        </div>

        <!-- Inventory Reorder Alerts -->
        <div class="p-5 rounded-2xl bg-slate-900/90 border <?= count($lowStockItems) > 0 ? 'border-rose-500/50 bg-rose-500/5' : 'border-slate-800' ?> shadow-xl">
            <div class="flex items-center justify-between">
                <span class="text-[11px] uppercase tracking-wider text-rose-400 font-bold">Inventory Reorder Alerts</span>
                <span class="w-9 h-9 rounded-xl bg-rose-500/15 text-rose-400 flex items-center justify-center"><i class="fa-solid fa-boxes-stacked"></i></span>
            </div>
            <div class="text-2xl font-bold <?= count($lowStockItems) > 0 ? 'text-rose-400' : 'text-emerald-400' ?> mt-2"><?= count($lowStockItems) ?></div>
            <a href="clinic_inventory.php?tab=inventory&low_only=1" class="text-[11px] text-rose-300 hover:underline mt-1 inline-block">
                <?= count($lowStockItems) > 0 ? 'View low-stock items →' : 'All stock above reorder level' ?>
            </a>
        </div>
    </div>

    <!-- TODAY'S TREATMENTS & BILLS WITH CLIENT NAMES -->
    <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-5 shadow-xl space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-base font-serif font-bold text-white"><i class="fa-solid fa-sparkles text-gold-400 mr-2"></i>Treatments &amp; Services Done on <?= htmlspecialchars($selectedDate) ?> (With Client Names)</h3>
                <p class="text-xs text-slate-400">Every treatment, doctor consultation fee, and retail item billed on this date.</p>
            </div>
            <a href="clinic_reports.php?from_date=<?= htmlspecialchars($selectedDate) ?>&to_date=<?= htmlspecialchars($selectedDate) ?>" class="text-xs font-semibold text-gold-400 hover:underline">Open Full Sales Report →</a>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="border-b border-slate-800 text-[11px] uppercase tracking-wider text-slate-400">
                        <th class="py-2.5 px-3">Client Name</th>
                        <th class="py-2.5 px-3">Treatment / Item</th>
                        <th class="py-2.5 px-3">Category</th>
                        <th class="py-2.5 px-3">Doctor &amp; Therapist</th>
                        <th class="py-2.5 px-3">Payment</th>
                        <th class="py-2.5 px-3 text-right">Amount (LKR)</th>
                        <th class="py-2.5 px-3 text-right">Receipt</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/70">
                    <?php if (empty($todayItems)): ?>
                        <tr><td colspan="7" class="py-10 text-center text-slate-500">No treatments or invoices billed on <?= htmlspecialchars($selectedDate) ?> yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($todayItems as $it): ?>
                        <tr class="hover:bg-slate-800/35">
                            <td class="py-3 px-3">
                                <?php if ($it['client_id']): ?>
                                    <a href="clinic_clients.php?client_id=<?= (int)$it['client_id'] ?>" class="font-bold text-white hover:text-gold-400"><?= htmlspecialchars($it['client_name']) ?></a>
                                <?php else: ?>
                                    <span class="font-bold text-white"><?= htmlspecialchars($it['client_name']) ?></span>
                                <?php endif; ?>
                                <?php if ($it['client_phone']): ?><span class="block text-[10px] text-slate-500"><?= htmlspecialchars($it['client_phone']) ?></span><?php endif; ?>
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

    <!-- BOTTOM 2-COLUMN: TODAY'S APPOINTMENTS + LOW-STOCK REORDER ALERTS -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Today's Appointments -->
        <div class="lg:col-span-7 bg-slate-900/90 border border-slate-800 rounded-2xl p-5 shadow-xl space-y-3">
            <div class="flex items-center justify-between">
                <h3 class="text-base font-serif font-bold text-white"><i class="fa-solid fa-calendar-day text-violet-400 mr-2"></i>Appointments on <?= htmlspecialchars($selectedDate) ?> (<?= count($todayAppts) ?>)</h3>
                <a href="clinic_appointments.php?view=today" class="text-xs text-violet-400 hover:underline font-semibold">Manage All →</a>
            </div>
            <?php if (empty($todayAppts)): ?>
                <p class="text-xs text-slate-500 py-8 text-center">No appointments scheduled for <?= htmlspecialchars($selectedDate) ?>.</p>
            <?php else: ?>
                <div class="space-y-2.5">
                    <?php foreach ($todayAppts as $ap): ?>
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

        <!-- Reorder Level Alerts -->
        <div class="lg:col-span-5 bg-slate-900/90 border border-slate-800 rounded-2xl p-5 shadow-xl space-y-3">
            <div class="flex items-center justify-between">
                <h3 class="text-base font-serif font-bold text-white"><i class="fa-solid fa-bell text-rose-400 mr-2"></i>Reorder / Low Stock Alerts</h3>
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

<?php include __DIR__ . '/includes/footer.php'; ?>
