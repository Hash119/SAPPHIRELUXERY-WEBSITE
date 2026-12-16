<?php
/**
 * Sapphire Luxury Aesthetics - Inventory (with Reorder Levels), Doctors Registry & Treatments Catalog
 */
require_once __DIR__ . '/config/auth.php';
require_pos_access();

$user = current_user();
$userName = $user['calling_name'] ?: ($user['name'] ?? 'Staff');

$activeTab = in_array($_GET['tab'] ?? '', ['inventory', 'doctors', 'services'], true) ? $_GET['tab'] : 'inventory';
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_inventory') {
        $id = (int)($_POST['item_id'] ?? 0);
        $sku = trim($_POST['sku'] ?? '') ?: ('INV-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6)));
        $name = trim($_POST['item_name'] ?? '');
        $cat  = trim($_POST['category'] ?? 'Consumables');
        $unit = trim($_POST['unit'] ?? 'pcs');
        $stock = max(0, (float)($_POST['current_stock'] ?? 0));
        $reorder = max(0, (float)($_POST['reorder_level'] ?? 5));
        $cost = max(0, (float)($_POST['cost_price'] ?? 0));
        $sell = max(0, (float)($_POST['selling_price'] ?? 0));
        $supplier = trim($_POST['supplier_name'] ?? '');
        $expiry = trim($_POST['expiry_date'] ?? '') ?: null;
        $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

        if ($name === '') {
            $error = 'Item Name is required.';
        } else {
            try {
                if ($id > 0) {
                    $st = $pdo->prepare("UPDATE clinic_inventory SET sku=?, item_name=?, category=?, unit=?, reorder_level=?, cost_price=?, selling_price=?, supplier_name=?, expiry_date=?, status=? WHERE id=?");
                    $st->execute([$sku, $name, $cat, $unit, $reorder, $cost, $sell, $supplier, $expiry, $status, $id]);
                    header("Location: clinic_inventory.php?tab=inventory&msg=" . urlencode("Updated inventory item '{$name}'."));
                    exit;
                } else {
                    $st = $pdo->prepare("INSERT INTO clinic_inventory (sku, item_name, category, unit, current_stock, reorder_level, cost_price, selling_price, supplier_name, expiry_date, status) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
                    $st->execute([$sku, $name, $cat, $unit, $stock, $reorder, $cost, $sell, $supplier, $expiry, $status]);
                    $newId = (int)$pdo->lastInsertId();
                    if ($stock > 0) {
                        $pdo->prepare("INSERT INTO clinic_inventory_logs (inventory_id, change_type, qty_change, stock_before, stock_after, notes, created_by_name) VALUES (?,?,?,?,?,?,?)")
                            ->execute([$newId, 'Stock In', $stock, 0, $stock, 'Initial opening stock', $userName]);
                    }
                    header("Location: clinic_inventory.php?tab=inventory&msg=" . urlencode("Added '{$name}' to inventory (Reorder level: {$reorder})."));
                    exit;
                }
            } catch (Exception $e) {
                $error = 'Inventory error: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'adjust_stock') {
        $id = (int)($_POST['item_id'] ?? 0);
        $type = in_array($_POST['change_type'] ?? '', ['Stock In', 'Stock Out', 'Treatment Usage', 'Adjustment'], true) ? $_POST['change_type'] : 'Stock In';
        $qty = max(0.01, (float)($_POST['qty'] ?? 0));
        $notes = trim($_POST['notes'] ?? '');

        if ($id > 0 && $qty > 0) {
            try {
                $pdo->beginTransaction();
                $curSt = $pdo->prepare("SELECT item_name, current_stock FROM clinic_inventory WHERE id = ? FOR UPDATE");
                $curSt->execute([$id]);
                $row = $curSt->fetch();
                if ($row) {
                    $before = (float)$row['current_stock'];
                    $delta = in_array($type, ['Stock Out', 'Treatment Usage'], true) ? -$qty : $qty;
                    $after = max(0, $before + $delta);
                    $pdo->prepare("UPDATE clinic_inventory SET current_stock = ? WHERE id = ?")->execute([$after, $id]);
                    $pdo->prepare("INSERT INTO clinic_inventory_logs (inventory_id, change_type, qty_change, stock_before, stock_after, notes, created_by_name) VALUES (?,?,?,?,?,?,?)")
                        ->execute([$id, $type, $delta, $before, $after, $notes, $userName]);
                    $pdo->commit();
                    header("Location: clinic_inventory.php?tab=inventory&msg=" . urlencode("{$type} recorded for {$row['item_name']}: {$before} → {$after}."));
                    exit;
                }
                $pdo->rollBack();
            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = 'Stock adjustment failed: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'save_doctor') {
        $id = (int)($_POST['doctor_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $title = trim($_POST['title'] ?? '');
        $spec = trim($_POST['specialty'] ?? '');
        $slmc = trim($_POST['slmc_reg'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $fee = max(0, (float)($_POST['consultation_fee'] ?? 0));
        $empId = (int)($_POST['employee_id'] ?? 0) ?: null;
        $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

        if ($name === '') {
            $error = 'Doctor Name is required.';
        } else {
            if ($id > 0) {
                $st = $pdo->prepare("UPDATE clinic_doctors SET name=?, title=?, specialty=?, slmc_reg=?, phone=?, email=?, consultation_fee=?, employee_id=?, status=? WHERE id=?");
                $st->execute([$name, $title, $spec, $slmc, $phone, $email, $fee, $empId, $status, $id]);
                $msg = "Updated Doctor '{$name}'.";
            } else {
                $st = $pdo->prepare("INSERT INTO clinic_doctors (name, title, specialty, slmc_reg, phone, email, consultation_fee, employee_id, status) VALUES (?,?,?,?,?,?,?,?,?)");
                $st->execute([$name, $title, $spec, $slmc, $phone, $email, $fee, $empId, $status]);
                $msg = "Added Doctor '{$name}' (Consultation Fee: " . lkr($fee) . ").";
            }
            header("Location: clinic_inventory.php?tab=doctors&msg=" . urlencode($msg));
            exit;
        }
    } elseif ($action === 'save_service') {
        $id = (int)($_POST['service_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $cat  = trim($_POST['category'] ?? 'Facial');
        $price = max(0, (float)($_POST['default_price'] ?? 0));
        $dur = max(5, (int)($_POST['duration_mins'] ?? 45));
        $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

        if ($name === '') {
            $error = 'Treatment Name is required.';
        } else {
            if ($id > 0) {
                $pdo->prepare("UPDATE clinic_services SET name=?, category=?, default_price=?, duration_mins=?, status=? WHERE id=?")
                    ->execute([$name, $cat, $price, $dur, $status, $id]);
                $msg = "Updated treatment '{$name}'.";
            } else {
                $pdo->prepare("INSERT INTO clinic_services (name, category, default_price, duration_mins, status) VALUES (?,?,?,?,?)")
                    ->execute([$name, $cat, $price, $dur, $status]);
                $msg = "Added treatment '{$name}' under {$cat}.";
            }
            header("Location: clinic_inventory.php?tab=services&msg=" . urlencode($msg));
            exit;
        }
    }
}

if (!empty($_GET['msg'])) $message = $_GET['msg'];
$onlyLowStock = !empty($_GET['low_only']);

// Load data
$invSql = "SELECT * FROM clinic_inventory" . ($onlyLowStock ? " WHERE status='active' AND current_stock <= reorder_level" : "") . " ORDER BY (current_stock <= reorder_level) DESC, item_name ASC";
$invItems = $pdo->query($invSql)->fetchAll();
$invLogs = $pdo->query("SELECT l.*, i.item_name, i.unit FROM clinic_inventory_logs l JOIN clinic_inventory i ON i.id = l.inventory_id ORDER BY l.id DESC LIMIT 30")->fetchAll();
$doctors = $pdo->query("SELECT d.*, e.calling_name AS emp_calling, e.name AS emp_name FROM clinic_doctors d LEFT JOIN employees e ON e.id = d.employee_id ORDER BY d.status ASC, d.name ASC")->fetchAll();
$services = $pdo->query("SELECT * FROM clinic_services ORDER BY category ASC, name ASC")->fetchAll();
$staffList = $pdo->query("SELECT id, name, calling_name, designation FROM employees WHERE status = 'active' ORDER BY calling_name, name")->fetchAll();

// Inventory KPIs
$allActiveInv = $pdo->query("SELECT current_stock, reorder_level, cost_price FROM clinic_inventory WHERE status = 'active'")->fetchAll();
$kpiTotalItems = count($allActiveInv);
$kpiLowItems = 0;
$kpiOutItems = 0;
$kpiTotalVal = 0.0;
foreach ($allActiveInv as $ai) {
    $s = (float)$ai['current_stock'];
    $r = (float)$ai['reorder_level'];
    if ($s <= 0) $kpiOutItems++;
    if ($s <= $r) $kpiLowItems++;
    $kpiTotalVal += ($s * (float)$ai['cost_price']);
}

$pageTitle = 'Inventory, Doctors & Treatment Catalog';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';
?>

<div class="max-w-7xl mx-auto space-y-6">

    <!-- Header & Tab Switcher -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h2 class="text-2xl font-serif font-bold text-white">Clinic Inventory, Doctors &amp; Services</h2>
            <p class="text-xs text-slate-400">Maintain stock reorder/preorder levels, add doctors with consultation fees, and manage POS treatment categories.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="clinic_inventory.php?tab=inventory" class="px-4 py-2 rounded-xl text-xs font-bold <?= $activeTab === 'inventory' ? 'bg-gold-500 text-slate-950' : 'bg-slate-800 text-slate-300 hover:bg-slate-700' ?>">
                <i class="fa-solid fa-boxes-stacked mr-1"></i>Inventory <?php if ($kpiLowItems > 0): ?><span class="ml-1 px-1.5 py-0.5 rounded-full bg-rose-500 text-white text-[10px]"><?= $kpiLowItems ?></span><?php endif; ?>
            </a>
            <a href="clinic_inventory.php?tab=doctors" class="px-4 py-2 rounded-xl text-xs font-bold <?= $activeTab === 'doctors' ? 'bg-gold-500 text-slate-950' : 'bg-slate-800 text-slate-300 hover:bg-slate-700' ?>">
                <i class="fa-solid fa-user-doctor mr-1"></i>Doctors (<?= count($doctors) ?>)
            </a>
            <a href="clinic_inventory.php?tab=services" class="px-4 py-2 rounded-xl text-xs font-bold <?= $activeTab === 'services' ? 'bg-gold-500 text-slate-950' : 'bg-slate-800 text-slate-300 hover:bg-slate-700' ?>">
                <i class="fa-solid fa-list-check mr-1"></i>Treatments &amp; Categories (<?= count($services) ?>)
            </a>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="p-3.5 rounded-xl bg-emerald-500/15 border border-emerald-500/30 text-emerald-300 text-sm flex items-center gap-2">
            <i class="fa-solid fa-circle-check"></i><span><?= htmlspecialchars($message) ?></span>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="p-3.5 rounded-xl bg-rose-500/15 border border-rose-500/30 text-rose-300 text-sm flex items-center gap-2">
            <i class="fa-solid fa-circle-exclamation"></i><span><?= htmlspecialchars($error) ?></span>
        </div>
    <?php endif; ?>

    <?php if ($activeTab === 'inventory'): ?>
        <!-- INVENTORY KPIs -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="p-4 rounded-2xl bg-slate-900/90 border border-slate-800">
                <div class="text-[11px] uppercase tracking-wider text-slate-400 font-semibold">Active Items</div>
                <div class="text-2xl font-bold text-white mt-1"><?= $kpiTotalItems ?></div>
            </div>
            <div class="p-4 rounded-2xl bg-slate-900/90 border <?= $kpiLowItems > 0 ? 'border-rose-500/50 bg-rose-500/5' : 'border-slate-800' ?>">
                <div class="text-[11px] uppercase tracking-wider text-rose-400 font-semibold">Reorder Alert (Low Stock)</div>
                <div class="text-2xl font-bold text-rose-400 mt-1"><?= $kpiLowItems ?></div>
            </div>
            <div class="p-4 rounded-2xl bg-slate-900/90 border border-slate-800">
                <div class="text-[11px] uppercase tracking-wider text-amber-400 font-semibold">Out of Stock</div>
                <div class="text-2xl font-bold text-amber-300 mt-1"><?= $kpiOutItems ?></div>
            </div>
            <div class="p-4 rounded-2xl bg-slate-900/90 border border-slate-800">
                <div class="text-[11px] uppercase tracking-wider text-emerald-400 font-semibold">Stock Valuation (Cost)</div>
                <div class="text-xl font-bold text-emerald-300 font-mono mt-1"><?= lkr($kpiTotalVal) ?></div>
            </div>
        </div>

        <!-- INVENTORY TABLE -->
        <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-5 shadow-xl space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2">
                    <a href="clinic_inventory.php?tab=inventory" class="px-3 py-1.5 rounded-full text-xs font-semibold <?= !$onlyLowStock ? 'bg-slate-700 text-white' : 'bg-slate-800 text-slate-400' ?>">All Items</a>
                    <a href="clinic_inventory.php?tab=inventory&low_only=1" class="px-3 py-1.5 rounded-full text-xs font-semibold <?= $onlyLowStock ? 'bg-rose-500 text-white' : 'bg-rose-500/15 text-rose-300 border border-rose-500/30' ?>">
                        <i class="fa-solid fa-bell mr-1"></i>Reorder Needed Only (<?= $kpiLowItems ?>)
                    </a>
                </div>
                <button type="button" onclick="openInvModal()" class="px-4 py-2 rounded-xl bg-gold-500 hover:bg-gold-600 text-slate-950 text-xs font-bold">
                    <i class="fa-solid fa-plus mr-1"></i>Add Inventory Item
                </button>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-slate-800 text-[11px] uppercase tracking-wider text-slate-400">
                            <th class="py-3 px-3">Item &amp; SKU</th>
                            <th class="py-3 px-3">Category / Supplier</th>
                            <th class="py-3 px-3 text-center">Current Stock</th>
                            <th class="py-3 px-3 text-center">Reorder Level</th>
                            <th class="py-3 px-3">Alert Status</th>
                            <th class="py-3 px-3 text-right">Cost / Sell (LKR)</th>
                            <th class="py-3 px-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/70">
                        <?php foreach ($invItems as $iv):
                            $cur = (float)$iv['current_stock'];
                            $reo = (float)$iv['reorder_level'];
                            $isOut = $cur <= 0;
                            $isLow = $cur <= $reo;
                        ?>
                        <tr class="hover:bg-slate-800/35 <?= $isLow && $iv['status'] === 'active' ? 'bg-rose-500/[0.04]' : '' ?>">
                            <td class="py-3 px-3">
                                <div class="font-bold text-white"><?= htmlspecialchars($iv['item_name']) ?></div>
                                <div class="text-[10px] font-mono text-slate-400"><?= htmlspecialchars($iv['sku']) ?><?= $iv['expiry_date'] ? ' · Exp: ' . htmlspecialchars($iv['expiry_date']) : '' ?></div>
                            </td>
                            <td class="py-3 px-3">
                                <span class="px-2 py-0.5 rounded bg-slate-800 text-slate-300"><?= htmlspecialchars($iv['category']) ?></span>
                                <?php if ($iv['supplier_name']): ?><span class="block text-[10px] text-slate-500 mt-0.5"><?= htmlspecialchars($iv['supplier_name']) ?></span><?php endif; ?>
                            </td>
                            <td class="py-3 px-3 text-center font-mono font-bold text-sm <?= $isOut ? 'text-rose-400' : ($isLow ? 'text-amber-300' : 'text-emerald-300') ?>">
                                <?= rtrim(rtrim(number_format($cur, 2), '0'), '.') ?> <span class="text-[10px] font-sans text-slate-400"><?= htmlspecialchars($iv['unit']) ?></span>
                            </td>
                            <td class="py-3 px-3 text-center font-mono text-slate-300"><?= rtrim(rtrim(number_format($reo, 2), '0'), '.') ?></td>
                            <td class="py-3 px-3">
                                <?php if ($isOut): ?>
                                    <span class="px-2.5 py-1 rounded-full bg-rose-500 text-white text-[10px] font-bold">OUT OF STOCK</span>
                                <?php elseif ($isLow): ?>
                                    <span class="px-2.5 py-1 rounded-full bg-amber-500/20 text-amber-300 border border-amber-500/40 text-[10px] font-bold"><i class="fa-solid fa-triangle-exclamation mr-1"></i>REORDER NOW</span>
                                <?php else: ?>
                                    <span class="px-2.5 py-1 rounded-full bg-emerald-500/15 text-emerald-300 text-[10px] font-bold">In Stock</span>
                                <?php endif; ?>
                            </td>
                            <td class="py-3 px-3 text-right font-mono">
                                <div class="text-slate-400 text-[10px]">Cost: <?= number_format((float)$iv['cost_price'], 0) ?></div>
                                <div class="text-white font-semibold">Sell: <?= number_format((float)$iv['selling_price'], 0) ?></div>
                            </td>
                            <td class="py-3 px-3 text-right whitespace-nowrap space-x-1">
                                <button type="button" onclick='openStockModal(<?= (int)$iv['id'] ?>, <?= json_encode($iv['item_name']) ?>, "Stock In")' class="px-2.5 py-1 rounded-lg bg-emerald-500/15 hover:bg-emerald-500/30 text-emerald-300 border border-emerald-500/30 font-bold" title="Restock / Stock In">+ In</button>
                                <button type="button" onclick='openStockModal(<?= (int)$iv['id'] ?>, <?= json_encode($iv['item_name']) ?>, "Treatment Usage")' class="px-2.5 py-1 rounded-lg bg-orange-500/15 hover:bg-orange-500/30 text-orange-300 border border-orange-500/30 font-bold" title="Deduct / Treatment Usage">- Use</button>
                                <button type="button" onclick='openEditInvModal(<?= json_encode($iv, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="px-2 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 border border-slate-700"><i class="fa-solid fa-pen"></i></button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Recent Stock Movement Logs -->
        <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-5 space-y-3">
            <h3 class="text-sm font-bold uppercase tracking-wider text-slate-300">Recent Stock Movement Audit Log</h3>
            <div class="overflow-x-auto max-h-64 overflow-y-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="border-b border-slate-800 text-[10px] uppercase text-slate-500">
                            <th class="py-2 px-2">Date/Time</th>
                            <th class="py-2 px-2">Item</th>
                            <th class="py-2 px-2">Type</th>
                            <th class="py-2 px-2 text-right">Change</th>
                            <th class="py-2 px-2 text-right">Before → After</th>
                            <th class="py-2 px-2">By / Note</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60">
                        <?php foreach ($invLogs as $lg): ?>
                        <tr>
                            <td class="py-2 px-2 text-slate-400 font-mono text-[11px]"><?= htmlspecialchars($lg['created_at']) ?></td>
                            <td class="py-2 px-2 font-semibold text-white"><?= htmlspecialchars($lg['item_name']) ?></td>
                            <td class="py-2 px-2"><span class="px-2 py-0.5 rounded bg-slate-800 text-slate-300 text-[10px]"><?= htmlspecialchars($lg['change_type']) ?></span></td>
                            <td class="py-2 px-2 text-right font-mono font-bold <?= (float)$lg['qty_change'] >= 0 ? 'text-emerald-400' : 'text-rose-400' ?>"><?= (float)$lg['qty_change'] >= 0 ? '+' : '' ?><?= (float)$lg['qty_change'] ?></td>
                            <td class="py-2 px-2 text-right font-mono text-slate-300"><?= (float)$lg['stock_before'] ?> → <?= (float)$lg['stock_after'] ?></td>
                            <td class="py-2 px-2 text-slate-400"><?= htmlspecialchars($lg['created_by_name']) ?><?= $lg['notes'] ? ' · ' . htmlspecialchars($lg['notes']) : '' ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <?php elseif ($activeTab === 'doctors'): ?>
        <!-- DOCTORS ADDING SYSTEM -->
        <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-5 shadow-xl space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-base font-serif font-bold text-white">Clinic Doctors Directory</h3>
                    <p class="text-xs text-slate-400">Link a Doctor to their Staff Login so they automatically receive authorized access to their Appointments &amp; Client Before/After Journeys.</p>
                </div>
                <button type="button" onclick="openDocModal()" class="px-4 py-2 rounded-xl bg-gold-500 hover:bg-gold-600 text-slate-950 text-xs font-bold">
                    <i class="fa-solid fa-user-plus mr-1"></i>Add New Doctor
                </button>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                <?php foreach ($doctors as $d): ?>
                <div class="p-5 rounded-2xl bg-slate-950/60 border border-slate-800 flex flex-col justify-between space-y-3 <?= $d['status'] === 'inactive' ? 'opacity-50' : '' ?>">
                    <div>
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <h4 class="font-bold text-white text-base"><?= htmlspecialchars($d['name']) ?></h4>
                                <p class="text-xs text-gold-400"><?= htmlspecialchars($d['title'] ?: 'Aesthetic Physician') ?></p>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold <?= $d['status'] === 'active' ? 'bg-emerald-500/15 text-emerald-300' : 'bg-slate-800 text-slate-400' ?>"><?= ucfirst($d['status']) ?></span>
                        </div>
                        <div class="mt-3 space-y-1 text-xs text-slate-400">
                            <?php if ($d['specialty']): ?><div><i class="fa-solid fa-stethoscope text-sky-400 w-4"></i><?= htmlspecialchars($d['specialty']) ?></div><?php endif; ?>
                            <?php if ($d['slmc_reg']): ?><div><i class="fa-solid fa-id-card text-gold-400 w-4"></i>SLMC: <?= htmlspecialchars($d['slmc_reg']) ?></div><?php endif; ?>
                            <div><i class="fa-solid fa-money-bill text-emerald-400 w-4"></i>Consultation Fee: <strong class="text-white"><?= lkr($d['consultation_fee']) ?></strong></div>
                            <div><i class="fa-solid fa-link text-violet-400 w-4"></i>Linked Staff Login: <strong class="text-slate-200"><?= $d['employee_id'] ? htmlspecialchars($d['emp_calling'] ?: $d['emp_name']) : 'Not linked' ?></strong></div>
                        </div>
                    </div>
                    <div class="pt-3 border-t border-slate-800 flex justify-end">
                        <button type="button" onclick='openEditDocModal(<?= json_encode($d, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-semibold">
                            <i class="fa-solid fa-pen mr-1"></i>Edit Doctor
                        </button>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

    <?php else: ?>
        <!-- TREATMENTS & CATEGORIES CATALOG -->
        <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-5 shadow-xl space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-base font-serif font-bold text-white">Clinic Treatments &amp; Categories Master List</h3>
                    <p class="text-xs text-slate-400">Categories here (e.g. Facial, Laser, Hair / PRP &amp; GFC) power POS billing &amp; Therapist Category Sales Reports.</p>
                </div>
                <button type="button" onclick="openSrvModal()" class="px-4 py-2 rounded-xl bg-gold-500 hover:bg-gold-600 text-slate-950 text-xs font-bold">
                    <i class="fa-solid fa-plus mr-1"></i>Add Treatment
                </button>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-slate-800 text-[11px] uppercase tracking-wider text-slate-400">
                            <th class="py-3 px-3">Treatment Name</th>
                            <th class="py-3 px-3">Category</th>
                            <th class="py-3 px-3 text-center">Duration</th>
                            <th class="py-3 px-3 text-right">Default POS Price</th>
                            <th class="py-3 px-3 text-center">Status</th>
                            <th class="py-3 px-3 text-right">Edit</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/70">
                        <?php foreach ($services as $s): ?>
                        <tr class="hover:bg-slate-800/35">
                            <td class="py-3 px-3 font-bold text-white"><?= htmlspecialchars($s['name']) ?></td>
                            <td class="py-3 px-3"><span class="px-2.5 py-0.5 rounded-full bg-gold-500/15 text-gold-400 border border-gold-500/30 font-semibold"><?= htmlspecialchars($s['category']) ?></span></td>
                            <td class="py-3 px-3 text-center text-slate-300"><?= (int)$s['duration_mins'] ?> mins</td>
                            <td class="py-3 px-3 text-right font-mono font-bold text-emerald-300"><?= lkr($s['default_price']) ?></td>
                            <td class="py-3 px-3 text-center"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold <?= $s['status'] === 'active' ? 'bg-emerald-500/15 text-emerald-300' : 'bg-slate-800 text-slate-500' ?>"><?= ucfirst($s['status']) ?></span></td>
                            <td class="py-3 px-3 text-right">
                                <button type="button" onclick='openEditSrvModal(<?= json_encode($s, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200"><i class="fa-solid fa-pen"></i></button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- MODAL: ADD / EDIT INVENTORY ITEM -->
<div id="invModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm">
    <div class="bg-slate-900 border border-slate-700 rounded-2xl max-w-xl w-full p-6 shadow-2xl max-h-[92vh] overflow-y-auto">
        <div class="flex items-center justify-between pb-3 border-b border-slate-800">
            <h3 id="invModalTitle" class="text-lg font-serif font-bold text-white">Add Inventory Item</h3>
            <button type="button" onclick="document.getElementById('invModal').classList.add('hidden')" class="text-slate-400 hover:text-white"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <form method="POST" action="clinic_inventory.php?tab=inventory" class="mt-4 space-y-3.5 text-xs">
            <input type="hidden" name="action" value="save_inventory">
            <input type="hidden" name="item_id" id="im_id" value="0">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="sm:col-span-2">
                    <label class="block font-semibold text-slate-300 mb-1">Item Name *</label>
                    <input type="text" name="item_name" id="im_name" required class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white">
                </div>
                <div>
                    <label class="block font-semibold text-slate-300 mb-1">SKU / Code</label>
                    <input type="text" name="sku" id="im_sku" placeholder="Auto if blank" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white font-mono">
                </div>
                <div>
                    <label class="block font-semibold text-slate-300 mb-1">Category</label>
                    <select name="category" id="im_cat" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white">
                        <?php foreach (clinic_inventory_categories() as $cat): ?>
                            <option value="<?= htmlspecialchars($cat) ?>"><?= htmlspecialchars($cat) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div id="im_stock_wrap">
                    <label class="block font-semibold text-slate-300 mb-1">Opening Stock Qty</label>
                    <input type="number" step="0.01" min="0" name="current_stock" id="im_stock" value="0" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white font-mono">
                </div>
                <div>
                    <label class="block font-semibold text-amber-300 mb-1">Reorder / Preorder Alert Level *</label>
                    <input type="number" step="0.01" min="0" name="reorder_level" id="im_reorder" value="5" required class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-amber-500/40 text-amber-300 font-mono">
                </div>
                <div>
                    <label class="block font-semibold text-slate-300 mb-1">Unit (pcs / vials / bottles / boxes)</label>
                    <input type="text" name="unit" id="im_unit" value="pcs" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white">
                </div>
                <div>
                    <label class="block font-semibold text-slate-300 mb-1">Supplier Name</label>
                    <input type="text" name="supplier_name" id="im_sup" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white">
                </div>
                <div>
                    <label class="block font-semibold text-slate-300 mb-1">Cost Price (LKR)</label>
                    <input type="number" step="0.01" min="0" name="cost_price" id="im_cost" value="0" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white font-mono">
                </div>
                <div>
                    <label class="block font-semibold text-slate-300 mb-1">Selling Price (LKR — POS Retail)</label>
                    <input type="number" step="0.01" min="0" name="selling_price" id="im_sell" value="0" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white font-mono">
                </div>
                <div>
                    <label class="block font-semibold text-slate-300 mb-1">Expiry Date (Optional)</label>
                    <input type="date" name="expiry_date" id="im_exp" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white">
                </div>
                <div>
                    <label class="block font-semibold text-slate-300 mb-1">Status</label>
                    <select name="status" id="im_status" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white">
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-3 border-t border-slate-800">
                <button type="button" onclick="document.getElementById('invModal').classList.add('hidden')" class="px-4 py-2 rounded-xl text-slate-400 hover:bg-slate-800">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-gold-500 hover:bg-gold-600 text-slate-950 font-bold">Save Item</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL: STOCK IN / OUT ADJUSTMENT -->
<div id="stockModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm">
    <div class="bg-slate-900 border border-slate-700 rounded-2xl max-w-md w-full p-6 shadow-2xl">
        <div class="flex items-center justify-between pb-3 border-b border-slate-800">
            <h3 id="sm_title" class="text-base font-serif font-bold text-white">Stock Movement</h3>
            <button type="button" onclick="document.getElementById('stockModal').classList.add('hidden')" class="text-slate-400 hover:text-white"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <form method="POST" action="clinic_inventory.php?tab=inventory" class="mt-4 space-y-3 text-xs">
            <input type="hidden" name="action" value="adjust_stock">
            <input type="hidden" name="item_id" id="sm_id" value="0">
            <div>
                <label class="block font-semibold text-slate-300 mb-1">Movement Type</label>
                <select name="change_type" id="sm_type" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white">
                    <option value="Stock In">Stock In (+ Restock / Purchase)</option>
                    <option value="Treatment Usage">Treatment Usage (- Clinic Consumption)</option>
                    <option value="Stock Out">Stock Out (- Damaged / Expired)</option>
                </select>
            </div>
            <div>
                <label class="block font-semibold text-slate-300 mb-1">Quantity *</label>
                <input type="number" step="0.01" min="0.01" name="qty" value="1" required class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white font-mono">
            </div>
            <div>
                <label class="block font-semibold text-slate-300 mb-1">Note / GRN Ref</label>
                <input type="text" name="notes" placeholder="e.g. Supplier invoice #102 / PRP session usage" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white">
            </div>
            <div class="flex justify-end gap-2 pt-3 border-t border-slate-800">
                <button type="button" onclick="document.getElementById('stockModal').classList.add('hidden')" class="px-4 py-2 rounded-xl text-slate-400 hover:bg-slate-800">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-gold-500 hover:bg-gold-600 text-slate-950 font-bold">Update Stock</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL: ADD / EDIT DOCTOR -->
<div id="docModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm">
    <div class="bg-slate-900 border border-slate-700 rounded-2xl max-w-lg w-full p-6 shadow-2xl max-h-[92vh] overflow-y-auto">
        <div class="flex items-center justify-between pb-3 border-b border-slate-800">
            <h3 id="docModalTitle" class="text-lg font-serif font-bold text-white">Add Clinic Doctor</h3>
            <button type="button" onclick="document.getElementById('docModal').classList.add('hidden')" class="text-slate-400 hover:text-white"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <form method="POST" action="clinic_inventory.php?tab=doctors" class="mt-4 space-y-3.5 text-xs">
            <input type="hidden" name="action" value="save_doctor">
            <input type="hidden" name="doctor_id" id="dm_id" value="0">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="sm:col-span-2">
                    <label class="block font-semibold text-slate-300 mb-1">Doctor Full Name *</label>
                    <input type="text" name="name" id="dm_name" required placeholder="e.g. Dr. Gayanika" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white">
                </div>
                <div>
                    <label class="block font-semibold text-slate-300 mb-1">Qualifications / Title</label>
                    <input type="text" name="title" id="dm_title" placeholder="e.g. MBBS (SL)" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white">
                </div>
                <div>
                    <label class="block font-semibold text-slate-300 mb-1">SLMC Reg No.</label>
                    <input type="text" name="slmc_reg" id="dm_slmc" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white">
                </div>
                <div class="sm:col-span-2">
                    <label class="block font-semibold text-slate-300 mb-1">Specialty</label>
                    <input type="text" name="specialty" id="dm_spec" placeholder="e.g. Clinical Aesthetics, Laser & PRP" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white">
                </div>
                <div>
                    <label class="block font-semibold text-emerald-300 mb-1">Default Consultation Fee (LKR) *</label>
                    <input type="number" step="0.01" min="0" name="consultation_fee" id="dm_fee" value="3500" required class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-emerald-500/40 text-emerald-300 font-mono">
                </div>
                <div>
                    <label class="block font-semibold text-slate-300 mb-1">Phone</label>
                    <input type="tel" name="phone" id="dm_phone" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white">
                </div>
                <div>
                    <label class="block font-semibold text-slate-300 mb-1">Link to Staff Login Account</label>
                    <select name="employee_id" id="dm_emp" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white">
                        <option value="0">-- None / Visiting Doctor --</option>
                        <?php foreach ($staffList as $s): ?>
                            <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['calling_name'] ?: $s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-slate-300 mb-1">Status</label>
                    <select name="status" id="dm_status" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white">
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-3 border-t border-slate-800">
                <button type="button" onclick="document.getElementById('docModal').classList.add('hidden')" class="px-4 py-2 rounded-xl text-slate-400 hover:bg-slate-800">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-gold-500 hover:bg-gold-600 text-slate-950 font-bold">Save Doctor</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL: ADD / EDIT TREATMENT SERVICE -->
<div id="srvModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm">
    <div class="bg-slate-900 border border-slate-700 rounded-2xl max-w-md w-full p-6 shadow-2xl">
        <div class="flex items-center justify-between pb-3 border-b border-slate-800">
            <h3 id="srvModalTitle" class="text-lg font-serif font-bold text-white">Add Clinic Treatment</h3>
            <button type="button" onclick="document.getElementById('srvModal').classList.add('hidden')" class="text-slate-400 hover:text-white"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <form method="POST" action="clinic_inventory.php?tab=services" class="mt-4 space-y-3.5 text-xs">
            <input type="hidden" name="action" value="save_service">
            <input type="hidden" name="service_id" id="sm_srv_id" value="0">
            <div>
                <label class="block font-semibold text-slate-300 mb-1">Treatment Name *</label>
                <input type="text" name="name" id="sm_srv_name" required class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white">
            </div>
            <div>
                <label class="block font-semibold text-slate-300 mb-1">Category *</label>
                <select name="category" id="sm_srv_cat" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white">
                    <?php foreach (clinic_treatment_categories() as $cat): ?>
                        <option value="<?= htmlspecialchars($cat) ?>"><?= htmlspecialchars($cat) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-semibold text-slate-300 mb-1">Default Price (LKR)</label>
                    <input type="number" step="0.01" min="0" name="default_price" id="sm_srv_price" value="15000" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white font-mono">
                </div>
                <div>
                    <label class="block font-semibold text-slate-300 mb-1">Duration (Mins)</label>
                    <input type="number" min="5" name="duration_mins" id="sm_srv_dur" value="45" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white">
                </div>
            </div>
            <div>
                <label class="block font-semibold text-slate-300 mb-1">Status</label>
                <select name="status" id="sm_srv_status" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-white">
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>
            </div>
            <div class="flex justify-end gap-2 pt-3 border-t border-slate-800">
                <button type="button" onclick="document.getElementById('srvModal').classList.add('hidden')" class="px-4 py-2 rounded-xl text-slate-400 hover:bg-slate-800">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-gold-500 hover:bg-gold-600 text-slate-950 font-bold">Save Treatment</button>
            </div>
        </form>
    </div>
</div>

<script>
function openInvModal() {
    document.getElementById('invModalTitle').textContent = 'Add Inventory Item';
    document.getElementById('im_id').value = 0;
    document.getElementById('im_name').value = '';
    document.getElementById('im_sku').value = '';
    document.getElementById('im_stock').value = 0;
    document.getElementById('im_stock_wrap').classList.remove('hidden');
    document.getElementById('im_reorder').value = 5;
    document.getElementById('im_unit').value = 'pcs';
    document.getElementById('im_sup').value = '';
    document.getElementById('im_cost').value = 0;
    document.getElementById('im_sell').value = 0;
    document.getElementById('im_exp').value = '';
    document.getElementById('im_status').value = 'active';
    document.getElementById('invModal').classList.remove('hidden');
}
function openEditInvModal(iv) {
    document.getElementById('invModalTitle').textContent = 'Edit Item — ' + iv.sku;
    document.getElementById('im_id').value = iv.id;
    document.getElementById('im_name').value = iv.item_name || '';
    document.getElementById('im_sku').value = iv.sku || '';
    document.getElementById('im_cat').value = iv.category || 'Consumables';
    document.getElementById('im_stock_wrap').classList.add('hidden');
    document.getElementById('im_reorder').value = iv.reorder_level || 5;
    document.getElementById('im_unit').value = iv.unit || 'pcs';
    document.getElementById('im_sup').value = iv.supplier_name || '';
    document.getElementById('im_cost').value = iv.cost_price || 0;
    document.getElementById('im_sell').value = iv.selling_price || 0;
    document.getElementById('im_exp').value = iv.expiry_date || '';
    document.getElementById('im_status').value = iv.status || 'active';
    document.getElementById('invModal').classList.remove('hidden');
}
function openStockModal(id, name, type) {
    document.getElementById('sm_id').value = id;
    document.getElementById('sm_title').textContent = 'Adjust Stock — ' + name;
    document.getElementById('sm_type').value = type || 'Stock In';
    document.getElementById('stockModal').classList.remove('hidden');
}
function openDocModal() {
    document.getElementById('docModalTitle').textContent = 'Add Clinic Doctor';
    document.getElementById('dm_id').value = 0;
    document.getElementById('dm_name').value = '';
    document.getElementById('dm_title').value = 'MBBS (SL)';
    document.getElementById('dm_slmc').value = '';
    document.getElementById('dm_spec').value = '';
    document.getElementById('dm_fee').value = 3500;
    document.getElementById('dm_phone').value = '';
    document.getElementById('dm_emp').value = 0;
    document.getElementById('dm_status').value = 'active';
    document.getElementById('docModal').classList.remove('hidden');
}
function openEditDocModal(d) {
    document.getElementById('docModalTitle').textContent = 'Edit Doctor — ' + d.name;
    document.getElementById('dm_id').value = d.id;
    document.getElementById('dm_name').value = d.name || '';
    document.getElementById('dm_title').value = d.title || '';
    document.getElementById('dm_slmc').value = d.slmc_reg || '';
    document.getElementById('dm_spec').value = d.specialty || '';
    document.getElementById('dm_fee').value = d.consultation_fee || 0;
    document.getElementById('dm_phone').value = d.phone || '';
    document.getElementById('dm_emp').value = d.employee_id || 0;
    document.getElementById('dm_status').value = d.status || 'active';
    document.getElementById('docModal').classList.remove('hidden');
}
function openSrvModal() {
    document.getElementById('srvModalTitle').textContent = 'Add Clinic Treatment';
    document.getElementById('sm_srv_id').value = 0;
    document.getElementById('sm_srv_name').value = '';
    document.getElementById('sm_srv_cat').value = 'Facial';
    document.getElementById('sm_srv_price').value = 15000;
    document.getElementById('sm_srv_dur').value = 45;
    document.getElementById('sm_srv_status').value = 'active';
    document.getElementById('srvModal').classList.remove('hidden');
}
function openEditSrvModal(s) {
    document.getElementById('srvModalTitle').textContent = 'Edit Treatment';
    document.getElementById('sm_srv_id').value = s.id;
    document.getElementById('sm_srv_name').value = s.name || '';
    document.getElementById('sm_srv_cat').value = s.category || 'Facial';
    document.getElementById('sm_srv_price').value = s.default_price || 0;
    document.getElementById('sm_srv_dur').value = s.duration_mins || 45;
    document.getElementById('sm_srv_status').value = s.status || 'active';
    document.getElementById('srvModal').classList.remove('hidden');
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
