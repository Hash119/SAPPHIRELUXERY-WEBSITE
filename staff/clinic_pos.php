<?php
/**
 * Sapphire Luxury Aesthetics - Clinic POS & Billing Terminal
 * Supports Treatments (with Therapist & Category), Doctor Consultation Fees,
 * Inventory Product Sales (auto stock deduction), and Cash / Card / Bank Transfer / Split payments.
 */
require_once __DIR__ . '/config/auth.php';
require_pos_access();

$user = current_user();
$userName = $user['calling_name'] ?: ($user['name'] ?? 'Cashier');

$message = '';
$error = '';
$newInvoiceId = 0;

// Master lookups
$clients   = $pdo->query("SELECT id, client_code, full_name, phone FROM clinic_clients ORDER BY full_name ASC")->fetchAll();
$doctors   = $pdo->query("SELECT * FROM clinic_doctors WHERE status = 'active' ORDER BY name ASC")->fetchAll();
$services  = $pdo->query("SELECT * FROM clinic_services WHERE status = 'active' ORDER BY category, name")->fetchAll();
$inventory = $pdo->query("SELECT * FROM clinic_inventory WHERE status = 'active' ORDER BY item_name ASC")->fetchAll();
$staffList = $pdo->query("SELECT id, name, calling_name, designation FROM employees WHERE status = 'active' ORDER BY calling_name, name")->fetchAll();

$docMap = [];
foreach ($doctors as $d) $docMap[(int)$d['id']] = $d;
$staffMap = [];
foreach ($staffList as $s) $staffMap[(int)$s['id']] = ($s['calling_name'] ?: $s['name']);
$clientMap = [];
foreach ($clients as $c) $clientMap[(int)$c['id']] = $c;

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_invoice') {
        $invoiceDate = trim($_POST['invoice_date'] ?? '') ?: date('Y-m-d');
        $clientId = (int)($_POST['client_id'] ?? 0) ?: null;
        $clientName = trim($_POST['client_name_manual'] ?? '');
        $clientPhone = trim($_POST['client_phone_manual'] ?? '');
        if ($clientId && isset($clientMap[$clientId])) {
            $clientName = $clientMap[$clientId]['full_name'];
            $clientPhone = $clientMap[$clientId]['phone'];
        }
        $appointmentId = (int)($_POST['appointment_id'] ?? 0) ?: null;
        $doctorId = (int)($_POST['doctor_id'] ?? 0) ?: null;
        $doctorName = $doctorId && isset($docMap[$doctorId]) ? $docMap[$doctorId]['name'] : '';

        $includeConsult = !empty($_POST['include_consultation']);
        $consultFee = $includeConsult ? max(0, (float)($_POST['consultation_fee'] ?? 0)) : 0.00;
        $discount = max(0, (float)($_POST['discount_amount'] ?? 0));

        $payMethod = in_array($_POST['payment_method'] ?? '', ['Cash', 'Card', 'Bank Transfer', 'Split'], true) ? $_POST['payment_method'] : 'Cash';
        $payRef = trim($_POST['payment_ref'] ?? '');
        $notes  = trim($_POST['notes'] ?? '');

        // Parse cart items JSON
        $itemsRaw = json_decode($_POST['cart_items_json'] ?? '[]', true);
        if (!is_array($itemsRaw)) $itemsRaw = [];

        if ($clientName === '') {
            $error = 'Please select a registered Client or enter Walk-in Client Name.';
        } elseif (empty($itemsRaw) && $consultFee <= 0) {
            $error = 'Please add at least one Treatment, Product, or Doctor Consultation Fee to the bill.';
        } else {
            try {
                $pdo->beginTransaction();

                $lineItems = [];
                $subtotal = 0.00;

                if ($consultFee > 0) {
                    $lineItems[] = [
                        'item_type'      => 'Consultation',
                        'service_id'     => null,
                        'inventory_id'   => null,
                        'item_name'      => 'Doctor Consultation Fee' . ($doctorName ? " ({$doctorName})" : ''),
                        'category'       => 'Consultation',
                        'doctor_id'      => $doctorId,
                        'doctor_name'    => $doctorName,
                        'therapist_id'   => null,
                        'therapist_name' => null,
                        'qty'            => 1,
                        'unit_price'     => $consultFee,
                        'line_total'     => $consultFee,
                    ];
                    $subtotal += $consultFee;
                }

                foreach ($itemsRaw as $it) {
                    $type = in_array($it['item_type'] ?? '', ['Treatment', 'Product'], true) ? $it['item_type'] : 'Treatment';
                    $name = trim($it['item_name'] ?? '');
                    $cat  = trim($it['category'] ?? 'Facial');
                    $qty  = max(0.01, (float)($it['qty'] ?? 1));
                    $unit = max(0, (float)($it['unit_price'] ?? 0));
                    $total = round($qty * $unit, 2);
                    if ($name === '') continue;

                    $tId = (int)($it['therapist_id'] ?? 0) ?: null;
                    $tName = $tId && isset($staffMap[$tId]) ? $staffMap[$tId] : (trim($it['therapist_name'] ?? '') ?: null);

                    $lineDocId = (int)($it['doctor_id'] ?? 0) ?: $doctorId;
                    $lineDocName = $lineDocId && isset($docMap[$lineDocId]) ? $docMap[$lineDocId]['name'] : $doctorName;

                    $lineItems[] = [
                        'item_type'      => $type,
                        'service_id'     => !empty($it['service_id']) ? (int)$it['service_id'] : null,
                        'inventory_id'   => !empty($it['inventory_id']) ? (int)$it['inventory_id'] : null,
                        'item_name'      => $name,
                        'category'       => $cat,
                        'doctor_id'      => $lineDocId,
                        'doctor_name'    => $lineDocName,
                        'therapist_id'   => $tId,
                        'therapist_name' => $tName,
                        'qty'            => $qty,
                        'unit_price'     => $unit,
                        'line_total'     => $total,
                    ];
                    $subtotal += $total;
                }

                $grandTotal = max(0, round($subtotal - $discount, 2));

                // Payment breakdown
                $cashAmt = 0.00;
                $cardAmt = 0.00;
                $transAmt = 0.00;
                if ($payMethod === 'Cash') {
                    $cashAmt = $grandTotal;
                } elseif ($payMethod === 'Card') {
                    $cardAmt = $grandTotal;
                } elseif ($payMethod === 'Bank Transfer') {
                    $transAmt = $grandTotal;
                } else {
                    $cashAmt  = max(0, (float)($_POST['split_cash'] ?? 0));
                    $cardAmt  = max(0, (float)($_POST['split_card'] ?? 0));
                    $transAmt = max(0, (float)($_POST['split_transfer'] ?? 0));
                    if (abs(($cashAmt + $cardAmt + $transAmt) - $grandTotal) > 1.00) {
                        throw new Exception('Split payment amounts (Cash + Card + Transfer) must equal the Grand Total (' . number_format($grandTotal, 2) . ').');
                    }
                }

                $invNo = clinic_next_invoice_no($pdo);
                $insInv = $pdo->prepare("
                    INSERT INTO clinic_invoices
                    (invoice_no, invoice_date, client_id, client_name, client_phone, appointment_id,
                     doctor_id, doctor_name, consultation_fee, subtotal, discount_amount, total_amount,
                     payment_method, cash_amount, card_amount, transfer_amount, payment_ref, notes,
                     cashier_id, cashier_name, status)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'Paid')
                ");
                $insInv->execute([
                    $invNo, $invoiceDate, $clientId, $clientName, $clientPhone, $appointmentId,
                    $doctorId, $doctorName, $consultFee, $subtotal, $discount, $grandTotal,
                    $payMethod, $cashAmt, $cardAmt, $transAmt, $payRef, $notes,
                    (int)$user['id'], $userName
                ]);
                $invId = (int)$pdo->lastInsertId();

                $insItem = $pdo->prepare("
                    INSERT INTO clinic_invoice_items
                    (invoice_id, item_type, service_id, inventory_id, item_name, category,
                     doctor_id, doctor_name, therapist_id, therapist_name, qty, unit_price, line_total)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)
                ");

                foreach ($lineItems as $li) {
                    $insItem->execute([
                        $invId, $li['item_type'], $li['service_id'], $li['inventory_id'], $li['item_name'], $li['category'],
                        $li['doctor_id'], $li['doctor_name'], $li['therapist_id'], $li['therapist_name'], $li['qty'], $li['unit_price'], $li['line_total']
                    ]);

                    // Deduct Inventory Stock automatically for Product items
                    if ($li['item_type'] === 'Product' && !empty($li['inventory_id'])) {
                        $stCur = $pdo->prepare("SELECT current_stock FROM clinic_inventory WHERE id = ? FOR UPDATE");
                        $stCur->execute([$li['inventory_id']]);
                        $curStock = (float)$stCur->fetchColumn();
                        $newStock = max(0, $curStock - (float)$li['qty']);
                        $pdo->prepare("UPDATE clinic_inventory SET current_stock = ? WHERE id = ?")->execute([$newStock, $li['inventory_id']]);
                        $pdo->prepare("INSERT INTO clinic_inventory_logs (inventory_id, change_type, qty_change, stock_before, stock_after, reference_no, notes, created_by_name) VALUES (?,?,?,?,?,?,?,?)")
                            ->execute([$li['inventory_id'], 'POS Sale', -1 * (float)$li['qty'], $curStock, $newStock, $invNo, "Sold to {$clientName}", $userName]);
                    }

                    // Log Treatment into Client Treatment Journey automatically when linked to a registered client
                    if ($li['item_type'] === 'Treatment' && $clientId) {
                        $pdo->prepare("INSERT INTO clinic_client_treatments (client_id, appointment_id, treatment_date, treatment_name, treatment_category, doctor_id, doctor_name, therapist_names, session_no, clinical_notes, created_by_name) VALUES (?,?,?,?,?,?,?,?,1,?,?)")
                            ->execute([$clientId, $appointmentId, $invoiceDate, $li['item_name'], $li['category'], $li['doctor_id'], $li['doctor_name'], $li['therapist_name'] ?: '', "Billed via {$invNo}", $userName]);
                    }
                }

                // Mark linked appointment Completed & link invoice_id
                if ($appointmentId) {
                    $pdo->prepare("UPDATE clinic_appointments SET status = 'Completed', invoice_id = ? WHERE id = ?")->execute([$invId, $appointmentId]);
                }

                $pdo->commit();
                header("Location: clinic_pos.php?billed={$invId}&msg=" . urlencode("Invoice {$invNo} completed (" . lkr($grandTotal) . " via {$payMethod})!"));
                exit;
            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = 'Billing error: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'void_invoice') {
        $voidId = (int)($_POST['invoice_id'] ?? 0);
        if ($voidId > 0) {
            try {
                $pdo->beginTransaction();
                $inv = $pdo->prepare("SELECT * FROM clinic_invoices WHERE id = ? AND status = 'Paid'");
                $inv->execute([$voidId]);
                $invRow = $inv->fetch();
                if ($invRow) {
                    $pdo->prepare("UPDATE clinic_invoices SET status = 'Void' WHERE id = ?")->execute([$voidId]);
                    // Restore deducted inventory items
                    $itSt = $pdo->prepare("SELECT * FROM clinic_invoice_items WHERE invoice_id = ? AND item_type = 'Product' AND inventory_id IS NOT NULL");
                    $itSt->execute([$voidId]);
                    foreach ($itSt->fetchAll() as $it) {
                        $cur = (float)$pdo->query("SELECT current_stock FROM clinic_inventory WHERE id = " . (int)$it['inventory_id'])->fetchColumn();
                        $after = $cur + (float)$it['qty'];
                        $pdo->prepare("UPDATE clinic_inventory SET current_stock = ? WHERE id = ?")->execute([$after, $it['inventory_id']]);
                        $pdo->prepare("INSERT INTO clinic_inventory_logs (inventory_id, change_type, qty_change, stock_before, stock_after, reference_no, notes, created_by_name) VALUES (?,?,?,?,?,?,?,?)")
                            ->execute([$it['inventory_id'], 'Adjustment', (float)$it['qty'], $cur, $after, $invRow['invoice_no'], 'Voided invoice stock restore', $userName]);
                    }
                }
                $pdo->commit();
                header("Location: clinic_pos.php?msg=" . urlencode('Invoice voided and any product stock restored.'));
                exit;
            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = 'Void error: ' . $e->getMessage();
            }
        }
    }
}

if (!empty($_GET['msg'])) $message = $_GET['msg'];
$billedId = (int)($_GET['billed'] ?? 0);

// Preload from appointment or client link
$preloadClientId = (int)($_GET['client_id'] ?? 0);
$preloadAppt = null;
if (!empty($_GET['appointment_id'])) {
    $stA = $pdo->prepare("SELECT * FROM clinic_appointments WHERE id = ?");
    $stA->execute([(int)$_GET['appointment_id']]);
    $preloadAppt = $stA->fetch();
    if ($preloadAppt) $preloadClientId = (int)$preloadAppt['client_id'];
}

// Recent Invoices
$recentInvoices = $pdo->query("SELECT * FROM clinic_invoices ORDER BY id DESC LIMIT 40")->fetchAll();

$pageTitle = 'Clinic POS & Billing System';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';
?>

<div class="max-w-7xl mx-auto space-y-6">

    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h2 class="text-2xl font-serif font-bold text-white">Clinic POS &amp; Billing Terminal</h2>
            <p class="text-xs text-slate-400">Bill treatments, doctor consultation fees &amp; skincare retail with automatic stock deduction and Cash / Card / Bank Transfer tracking.</p>
        </div>
        <div class="flex gap-2">
            <a href="clinic_dashboard.php" class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-semibold border border-slate-700">
                <i class="fa-solid fa-hospital-user mr-1"></i>Today's Sales
            </a>
            <a href="clinic_reports.php" class="px-3.5 py-2 rounded-xl bg-amber-500/15 hover:bg-amber-500/25 text-amber-300 text-xs font-semibold border border-amber-500/30">
                <i class="fa-solid fa-chart-line mr-1"></i>Sales Reports
            </a>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="p-4 rounded-xl bg-emerald-500/15 border border-emerald-500/30 text-emerald-300 text-sm flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2"><i class="fa-solid fa-circle-check"></i><span><?= htmlspecialchars($message) ?></span></div>
            <?php if ($billedId > 0): ?>
                <a href="clinic_receipt.php?id=<?= $billedId ?>" target="_blank" class="px-4 py-1.5 rounded-lg bg-emerald-500 hover:bg-emerald-600 text-slate-950 text-xs font-bold">
                    <i class="fa-solid fa-print mr-1"></i>Print / View Receipt
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="p-3.5 rounded-xl bg-rose-500/15 border border-rose-500/30 text-rose-300 text-sm flex items-center gap-2">
            <i class="fa-solid fa-circle-exclamation"></i><span><?= htmlspecialchars($error) ?></span>
        </div>
    <?php endif; ?>

    <!-- MAIN POS WORKSPACE -->
    <form method="POST" action="clinic_pos.php" id="posForm" onsubmit="return submitPosBill();">
        <input type="hidden" name="action" value="create_invoice">
        <input type="hidden" name="appointment_id" value="<?= $preloadAppt ? (int)$preloadAppt['id'] : 0 ?>">
        <input type="hidden" name="cart_items_json" id="cart_items_json" value="[]">

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

            <!-- LEFT: Client + Doctor Consultation + Add Treatments & Products -->
            <div class="lg:col-span-7 space-y-5">

                <!-- 1. Client & Doctor Details -->
                <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-5 space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                        <h3 class="text-sm font-bold uppercase tracking-wider text-gold-400"><i class="fa-solid fa-user mr-1.5"></i>1. Client &amp; Consulting Doctor</h3>
                        <input type="date" name="invoice_date" value="<?= date('Y-m-d') ?>" class="px-2.5 py-1 rounded-lg bg-slate-950 border border-slate-700 text-xs text-slate-200">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-slate-300 mb-1">Registered Client</label>
                            <select name="client_id" id="pos_client_id" onchange="toggleWalkinFields()" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                                <option value="0">-- Walk-In Client (Enter Name Below) --</option>
                                <?php foreach ($clients as $c): ?>
                                    <option value="<?= $c['id'] ?>" <?= $preloadClientId === (int)$c['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($c['full_name']) ?> (<?= htmlspecialchars($c['phone']) ?> · <?= htmlspecialchars($c['client_code']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div id="walkinNameWrap" class="<?= $preloadClientId > 0 ? 'hidden' : '' ?>">
                            <label class="block text-xs font-semibold text-slate-300 mb-1">Walk-In Client Name</label>
                            <input type="text" name="client_name_manual" id="pos_walkin_name" placeholder="e.g. Nimal Silva" class="w-full px-3.5 py-2 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                        </div>
                        <div id="walkinPhoneWrap" class="<?= $preloadClientId > 0 ? 'hidden' : '' ?>">
                            <label class="block text-xs font-semibold text-slate-300 mb-1">Phone (Optional)</label>
                            <input type="tel" name="client_phone_manual" placeholder="077 ..." class="w-full px-3.5 py-2 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-300 mb-1">Doctor</label>
                            <select name="doctor_id" id="pos_doctor_id" onchange="syncDoctorFee()" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-sm text-white">
                                <option value="0" data-fee="0">-- No Doctor / General --</option>
                                <?php foreach ($doctors as $d): ?>
                                    <option value="<?= $d['id'] ?>" data-fee="<?= (float)$d['consultation_fee'] ?>" <?= ($preloadAppt && (int)$preloadAppt['doctor_id'] === (int)$d['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($d['name']) ?> (Fee: <?= number_format((float)$d['consultation_fee'], 0) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="p-3 rounded-xl bg-slate-950/70 border border-slate-800 flex items-center justify-between gap-3">
                            <label class="flex items-center gap-2 cursor-pointer text-xs font-semibold text-slate-200">
                                <input type="checkbox" name="include_consultation" id="pos_include_consult" onchange="recalcPos()" class="w-4 h-4 rounded text-gold-500 bg-slate-900 border-slate-700">
                                <span>Add Consultation Fee</span>
                            </label>
                            <input type="number" step="0.01" min="0" name="consultation_fee" id="pos_consult_fee" value="2500" oninput="recalcPos()"
                                   class="w-28 px-2.5 py-1.5 rounded-lg bg-slate-900 border border-slate-700 text-xs text-right font-mono text-gold-400">
                        </div>
                    </div>
                </div>

                <!-- 2. Add Treatment Line -->
                <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-5 space-y-3">
                    <h3 class="text-sm font-bold uppercase tracking-wider text-sky-400 border-b border-slate-800 pb-2.5"><i class="fa-solid fa-wand-magic-sparkles mr-1.5"></i>2. Add Treatment / Procedure</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5">
                        <div class="sm:col-span-5">
                            <label class="block text-[11px] text-slate-400 mb-1">Treatment</label>
                            <select id="add_srv_id" onchange="fillServiceDefaults()" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-xs text-white">
                                <option value="">-- Pick Treatment --</option>
                                <?php foreach ($services as $s): ?>
                                    <option value="<?= $s['id'] ?>" data-name="<?= htmlspecialchars($s['name']) ?>" data-cat="<?= htmlspecialchars($s['category']) ?>" data-price="<?= (float)$s['default_price'] ?>">
                                        [<?= htmlspecialchars($s['category']) ?>] <?= htmlspecialchars($s['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="sm:col-span-3">
                            <label class="block text-[11px] text-slate-400 mb-1">Therapist / Nurse</label>
                            <select id="add_srv_therapist" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-xs text-white">
                                <option value="0">-- None --</option>
                                <?php foreach ($staffList as $s): ?>
                                    <option value="<?= $s['id'] ?>" data-name="<?= htmlspecialchars($s['calling_name'] ?: $s['name']) ?>"><?= htmlspecialchars($s['calling_name'] ?: $s['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-[11px] text-slate-400 mb-1">Price (LKR)</label>
                            <input type="number" id="add_srv_price" step="0.01" min="0" placeholder="15000" class="w-full px-2.5 py-2 rounded-xl bg-slate-950 border border-slate-700 text-xs text-white font-mono">
                        </div>
                        <div class="sm:col-span-2 flex items-end">
                            <button type="button" onclick="addTreatmentToCart()" class="w-full py-2 rounded-xl bg-sky-500 hover:bg-sky-600 text-slate-950 text-xs font-bold">
                                <i class="fa-solid fa-plus mr-1"></i>Add
                            </button>
                        </div>
                    </div>
                </div>

                <!-- 3. Add Inventory Retail Product -->
                <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-5 space-y-3">
                    <h3 class="text-sm font-bold uppercase tracking-wider text-orange-400 border-b border-slate-800 pb-2.5"><i class="fa-solid fa-box-open mr-1.5"></i>3. Add Skincare / Inventory Product <span class="text-[10px] font-normal text-slate-400">(Auto-deducts stock)</span></h3>
                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5">
                        <div class="sm:col-span-6">
                            <label class="block text-[11px] text-slate-400 mb-1">Inventory Item</label>
                            <select id="add_inv_id" onchange="fillInventoryDefaults()" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-xs text-white">
                                <option value="">-- Pick Product / Item --</option>
                                <?php foreach ($inventory as $iv): ?>
                                    <option value="<?= $iv['id'] ?>" data-name="<?= htmlspecialchars($iv['item_name']) ?>" data-cat="<?= htmlspecialchars($iv['category']) ?>" data-price="<?= (float)$iv['selling_price'] ?>" data-stock="<?= (float)$iv['current_stock'] ?>">
                                        <?= htmlspecialchars($iv['item_name']) ?> (Stock: <?= (float)$iv['current_stock'] ?> <?= htmlspecialchars($iv['unit']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-[11px] text-slate-400 mb-1">Qty</label>
                            <input type="number" id="add_inv_qty" value="1" min="1" step="1" class="w-full px-2.5 py-2 rounded-xl bg-slate-950 border border-slate-700 text-xs text-white font-mono">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-[11px] text-slate-400 mb-1">Price (LKR)</label>
                            <input type="number" id="add_inv_price" step="0.01" min="0" placeholder="5800" class="w-full px-2.5 py-2 rounded-xl bg-slate-950 border border-slate-700 text-xs text-white font-mono">
                        </div>
                        <div class="sm:col-span-2 flex items-end">
                            <button type="button" onclick="addProductToCart()" class="w-full py-2 rounded-xl bg-orange-500 hover:bg-orange-600 text-slate-950 text-xs font-bold">
                                <i class="fa-solid fa-plus mr-1"></i>Add
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- RIGHT: LIVE BILL SUMMARY & PAYMENT -->
            <div class="lg:col-span-5">
                <div class="bg-slate-900/95 border border-gold-500/35 rounded-2xl p-5 shadow-2xl space-y-4 sticky top-4">
                    <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                        <h3 class="text-base font-serif font-bold text-white"><i class="fa-solid fa-receipt text-gold-400 mr-2"></i>Current Invoice Cart</h3>
                        <span class="text-[11px] text-slate-400">Cashier: <strong class="text-gold-400"><?= htmlspecialchars($userName) ?></strong></span>
                    </div>

                    <!-- Dynamic Cart List -->
                    <div id="posCartList" class="space-y-2 max-h-64 overflow-y-auto pr-1 text-xs">
                        <div class="text-center py-8 text-slate-500">Cart is empty. Add treatments, consultation fee, or products on the left.</div>
                    </div>

                    <!-- Totals -->
                    <div class="pt-3 border-t border-slate-800 space-y-2 text-xs">
                        <div class="flex justify-between text-slate-300">
                            <span>Subtotal</span>
                            <span id="pos_subtotal" class="font-mono font-semibold">LKR 0.00</span>
                        </div>
                        <div class="flex items-center justify-between text-slate-300">
                            <span>Discount (LKR)</span>
                            <input type="number" name="discount_amount" id="pos_discount" value="0" min="0" step="0.01" oninput="recalcPos()"
                                   class="w-28 px-2.5 py-1 rounded-lg bg-slate-950 border border-slate-700 text-right font-mono text-rose-300">
                        </div>
                        <div class="flex justify-between items-center pt-2 border-t border-slate-800 text-base font-bold text-white">
                            <span>Grand Total</span>
                            <span id="pos_grand_total" class="font-mono text-emerald-400 text-xl">LKR 0.00</span>
                        </div>
                    </div>

                    <!-- Payment Method Selector (Cash / Card / Bank Transfer / Split) -->
                    <div class="pt-2 space-y-3">
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-300">Payment Method</label>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                            <?php foreach (['Cash' => 'fa-money-bill-wave', 'Card' => 'fa-credit-card', 'Bank Transfer' => 'fa-building-columns', 'Split' => 'fa-layer-group'] as $pm => $ico): ?>
                                <label class="cursor-pointer">
                                    <input type="radio" name="payment_method" value="<?= $pm ?>" <?= $pm === 'Cash' ? 'checked' : '' ?> onchange="toggleSplitBox()" class="peer sr-only">
                                    <div class="p-2.5 rounded-xl bg-slate-950 border border-slate-700 peer-checked:border-gold-500 peer-checked:bg-gold-500/15 peer-checked:text-gold-300 text-slate-300 text-center text-[11px] font-bold transition-all">
                                        <i class="fa-solid <?= $ico ?> block text-sm mb-1"></i>
                                        <span><?= $pm === 'Bank Transfer' ? 'Transfer' : $pm ?></span>
                                    </div>
                                </label>
                            <?php endforeach; ?>
                        </div>

                        <div id="splitPaymentBox" class="hidden p-3 rounded-xl bg-slate-950/70 border border-slate-800 grid grid-cols-3 gap-2 text-xs">
                            <div>
                                <label class="block text-[10px] text-slate-400 mb-1">Cash</label>
                                <input type="number" name="split_cash" value="0" min="0" step="0.01" class="w-full px-2 py-1.5 rounded-lg bg-slate-900 border border-slate-700 text-white font-mono">
                            </div>
                            <div>
                                <label class="block text-[10px] text-slate-400 mb-1">Card</label>
                                <input type="number" name="split_card" value="0" min="0" step="0.01" class="w-full px-2 py-1.5 rounded-lg bg-slate-900 border border-slate-700 text-white font-mono">
                            </div>
                            <div>
                                <label class="block text-[10px] text-slate-400 mb-1">Transfer</label>
                                <input type="number" name="split_transfer" value="0" min="0" step="0.01" class="w-full px-2 py-1.5 rounded-lg bg-slate-900 border border-slate-700 text-white font-mono">
                            </div>
                        </div>

                        <input type="text" name="payment_ref" placeholder="Card Last 4 / Bank Transfer Ref # (Optional)" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-xs text-white">
                        <input type="text" name="notes" placeholder="Invoice Note (Optional)" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-700 text-xs text-white">
                    </div>

                    <button type="submit" class="w-full py-3.5 rounded-xl bg-emerald-500 hover:bg-emerald-600 text-slate-950 font-bold text-sm uppercase tracking-wider shadow-lg shadow-emerald-500/20 flex items-center justify-center gap-2">
                        <i class="fa-solid fa-check-double"></i>
                        <span>Complete Payment &amp; Generate Bill</span>
                    </button>
                </div>
            </div>
        </div>
    </form>

    <!-- RECENT INVOICES HISTORY -->
    <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-5 shadow-xl space-y-4">
        <h3 class="text-base font-serif font-bold text-white"><i class="fa-solid fa-clock-rotate-left text-gold-400 mr-2"></i>Recent Clinic Bills / Invoices</h3>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="border-b border-slate-800 text-[11px] uppercase tracking-wider text-slate-400">
                        <th class="py-2.5 px-3">Invoice # &amp; Date</th>
                        <th class="py-2.5 px-3">Client</th>
                        <th class="py-2.5 px-3">Doctor / Consult Fee</th>
                        <th class="py-2.5 px-3">Payment Method</th>
                        <th class="py-2.5 px-3 text-right">Total (LKR)</th>
                        <th class="py-2.5 px-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/70">
                    <?php if (empty($recentInvoices)): ?>
                        <tr><td colspan="6" class="py-8 text-center text-slate-500">No invoices billed yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recentInvoices as $inv): ?>
                        <tr class="hover:bg-slate-800/35 <?= $inv['status'] === 'Void' ? 'opacity-45 line-through' : '' ?>">
                            <td class="py-3 px-3">
                                <span class="font-mono font-bold text-gold-400"><?= htmlspecialchars($inv['invoice_no']) ?></span>
                                <span class="block text-[10px] text-slate-400"><?= htmlspecialchars($inv['invoice_date']) ?> · by <?= htmlspecialchars($inv['cashier_name']) ?></span>
                            </td>
                            <td class="py-3 px-3 font-semibold text-white">
                                <?= htmlspecialchars($inv['client_name']) ?>
                                <?php if ($inv['client_phone']): ?><span class="block text-[10px] text-slate-400 font-normal"><?= htmlspecialchars($inv['client_phone']) ?></span><?php endif; ?>
                            </td>
                            <td class="py-3 px-3 text-slate-300">
                                <?= htmlspecialchars($inv['doctor_name'] ?: '-') ?>
                                <?php if ((float)$inv['consultation_fee'] > 0): ?>
                                    <span class="block text-[10px] text-sky-400">Consult: <?= lkr($inv['consultation_fee']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="py-3 px-3">
                                <span class="px-2 py-0.5 rounded-full font-bold text-[10px] <?= $inv['payment_method'] === 'Cash' ? 'bg-emerald-500/15 text-emerald-300' : ($inv['payment_method'] === 'Card' ? 'bg-sky-500/15 text-sky-300' : 'bg-violet-500/15 text-violet-300') ?>">
                                    <?= htmlspecialchars($inv['payment_method']) ?>
                                </span>
                                <?php if ($inv['payment_ref']): ?><span class="block text-[10px] text-slate-500 mt-0.5">Ref: <?= htmlspecialchars($inv['payment_ref']) ?></span><?php endif; ?>
                            </td>
                            <td class="py-3 px-3 text-right font-mono font-bold text-white"><?= lkr($inv['total_amount']) ?></td>
                            <td class="py-3 px-3 text-right whitespace-nowrap space-x-1">
                                <a href="clinic_receipt.php?id=<?= $inv['id'] ?>" target="_blank" class="px-2.5 py-1 rounded-lg bg-gold-500/15 hover:bg-gold-500/25 text-gold-400 border border-gold-500/30 font-semibold">
                                    <i class="fa-solid fa-print mr-1"></i>Receipt
                                </a>
                                <?php if ($inv['status'] === 'Paid'): ?>
                                    <form method="POST" class="inline" onsubmit="return confirm('Void invoice <?= htmlspecialchars($inv['invoice_no']) ?> and restore any product stock?');">
                                        <input type="hidden" name="action" value="void_invoice">
                                        <input type="hidden" name="invoice_id" value="<?= $inv['id'] ?>">
                                        <button type="submit" class="px-2 py-1 rounded-lg bg-rose-500/15 hover:bg-rose-500/25 text-rose-400 border border-rose-500/30" title="Void Invoice"><i class="fa-solid fa-ban"></i></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<script>
let posCart = [];

<?php if ($preloadAppt):
    $prePrice = 0;
    foreach ($services as $s) {
        if ((int)$s['id'] === (int)$preloadAppt['service_id'] || strcasecmp($s['name'], $preloadAppt['treatment_name']) === 0) {
            $prePrice = (float)$s['default_price'];
            break;
        }
    }
?>
posCart.push({
    item_type: 'Treatment',
    service_id: <?= (int)($preloadAppt['service_id'] ?? 0) ?>,
    inventory_id: null,
    item_name: <?= json_encode($preloadAppt['treatment_name']) ?>,
    category: <?= json_encode($preloadAppt['treatment_category'] ?: 'Facial') ?>,
    therapist_id: <?= (int)($preloadAppt['primary_therapist_id'] ?? 0) ?>,
    therapist_name: <?= json_encode($preloadAppt['primary_therapist_name'] ?: '') ?>,
    qty: 1,
    unit_price: <?= $prePrice ?>
});
<?php endif; ?>

function toggleWalkinFields() {
    const cid = parseInt(document.getElementById('pos_client_id').value || '0', 10);
    document.getElementById('walkinNameWrap').classList.toggle('hidden', cid > 0);
    document.getElementById('walkinPhoneWrap').classList.toggle('hidden', cid > 0);
}

function syncDoctorFee() {
    const sel = document.getElementById('pos_doctor_id');
    const opt = sel.options[sel.selectedIndex];
    const fee = parseFloat(opt?.getAttribute('data-fee') || '0');
    if (fee > 0) {
        document.getElementById('pos_consult_fee').value = fee.toFixed(2);
    }
    recalcPos();
}

function fillServiceDefaults() {
    const sel = document.getElementById('add_srv_id');
    const opt = sel.options[sel.selectedIndex];
    if (!opt || !opt.value) return;
    document.getElementById('add_srv_price').value = opt.getAttribute('data-price') || '0';
}

function fillInventoryDefaults() {
    const sel = document.getElementById('add_inv_id');
    const opt = sel.options[sel.selectedIndex];
    if (!opt || !opt.value) return;
    document.getElementById('add_inv_price').value = opt.getAttribute('data-price') || '0';
}

function addTreatmentToCart() {
    const sel = document.getElementById('add_srv_id');
    const opt = sel.options[sel.selectedIndex];
    if (!opt || !opt.value) { alert('Please select a treatment first.'); return; }
    const tSel = document.getElementById('add_srv_therapist');
    const tOpt = tSel.options[tSel.selectedIndex];
    const price = parseFloat(document.getElementById('add_srv_price').value || '0');
    posCart.push({
        item_type: 'Treatment',
        service_id: parseInt(opt.value, 10),
        inventory_id: null,
        item_name: opt.getAttribute('data-name'),
        category: opt.getAttribute('data-cat') || 'Facial',
        therapist_id: parseInt(tSel.value || '0', 10) || null,
        therapist_name: tSel.value > 0 ? (tOpt.getAttribute('data-name') || '') : '',
        qty: 1,
        unit_price: price
    });
    renderCart();
}

function addProductToCart() {
    const sel = document.getElementById('add_inv_id');
    const opt = sel.options[sel.selectedIndex];
    if (!opt || !opt.value) { alert('Please select an inventory product first.'); return; }
    const qty = Math.max(1, parseFloat(document.getElementById('add_inv_qty').value || '1'));
    const avail = parseFloat(opt.getAttribute('data-stock') || '0');
    if (qty > avail) {
        if (!confirm(`Warning: Only ${avail} left in stock. Proceed anyway?`)) return;
    }
    const price = parseFloat(document.getElementById('add_inv_price').value || '0');
    posCart.push({
        item_type: 'Product',
        service_id: null,
        inventory_id: parseInt(opt.value, 10),
        item_name: opt.getAttribute('data-name'),
        category: opt.getAttribute('data-cat') || 'Skincare Retail',
        therapist_id: null,
        therapist_name: '',
        qty: qty,
        unit_price: price
    });
    renderCart();
}

function removeCartItem(idx) {
    posCart.splice(idx, 1);
    renderCart();
}

function renderCart() {
    const wrap = document.getElementById('posCartList');
    const incConsult = document.getElementById('pos_include_consult').checked;
    const consultFee = incConsult ? Math.max(0, parseFloat(document.getElementById('pos_consult_fee').value || '0')) : 0;

    if (posCart.length === 0 && consultFee <= 0) {
        wrap.innerHTML = '<div class="text-center py-8 text-slate-500">Cart is empty. Add treatments, consultation fee, or products on the left.</div>';
    } else {
        let html = '';
        if (consultFee > 0) {
            const docSel = document.getElementById('pos_doctor_id');
            const docTxt = docSel.value > 0 ? docSel.options[docSel.selectedIndex].text.split('(')[0].trim() : 'Doctor';
            html += `
                <div class="p-3 rounded-xl bg-sky-500/10 border border-sky-500/25 flex items-center justify-between gap-2">
                    <div>
                        <div class="font-bold text-sky-300">Doctor Consultation Fee</div>
                        <div class="text-[10px] text-slate-400">${docTxt} · Consultation</div>
                    </div>
                    <div class="font-mono font-bold text-white">LKR ${consultFee.toLocaleString('en-US', {minimumFractionDigits:2})}</div>
                </div>
            `;
        }
        posCart.forEach((it, idx) => {
            const lineTotal = it.qty * it.unit_price;
            html += `
                <div class="p-3 rounded-xl bg-slate-950/70 border border-slate-800 flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <div class="font-bold text-white truncate">${it.item_name}</div>
                        <div class="text-[10px] text-slate-400">
                            <span class="text-gold-400">${it.category}</span>
                            ${it.therapist_name ? ` · Therapist: <span class="text-emerald-300">${it.therapist_name}</span>` : ''}
                            ${it.qty > 1 ? ` · Qty: ${it.qty}` : ''}
                        </div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <span class="font-mono font-bold text-white">LKR ${lineTotal.toLocaleString('en-US', {minimumFractionDigits:2})}</span>
                        <button type="button" onclick="removeCartItem(${idx})" class="text-slate-500 hover:text-rose-400"><i class="fa-solid fa-trash"></i></button>
                    </div>
                </div>
            `;
        });
        wrap.innerHTML = html;
    }
    recalcPos();
}

function recalcPos() {
    const incConsult = document.getElementById('pos_include_consult').checked;
    const consultFee = incConsult ? Math.max(0, parseFloat(document.getElementById('pos_consult_fee').value || '0')) : 0;
    let sub = consultFee;
    posCart.forEach(it => sub += (it.qty * it.unit_price));
    const disc = Math.max(0, parseFloat(document.getElementById('pos_discount').value || '0'));
    const grand = Math.max(0, sub - disc);

    document.getElementById('pos_subtotal').textContent = 'LKR ' + sub.toLocaleString('en-US', {minimumFractionDigits:2, maximumFractionDigits:2});
    document.getElementById('pos_grand_total').textContent = 'LKR ' + grand.toLocaleString('en-US', {minimumFractionDigits:2, maximumFractionDigits:2});
}

function toggleSplitBox() {
    const val = document.querySelector('input[name="payment_method"]:checked')?.value;
    document.getElementById('splitPaymentBox').classList.toggle('hidden', val !== 'Split');
}

function submitPosBill() {
    document.getElementById('cart_items_json').value = JSON.stringify(posCart);
    const cid = parseInt(document.getElementById('pos_client_id').value || '0', 10);
    const wName = (document.getElementById('pos_walkin_name').value || '').trim();
    if (cid <= 0 && wName === '') {
        alert('Please select a registered Client or enter a Walk-In Client Name.');
        return false;
    }
    const incConsult = document.getElementById('pos_include_consult').checked;
    const consultFee = incConsult ? parseFloat(document.getElementById('pos_consult_fee').value || '0') : 0;
    if (posCart.length === 0 && consultFee <= 0) {
        alert('Please add at least one Treatment, Product, or Consultation Fee.');
        return false;
    }
    return true;
}

document.addEventListener('DOMContentLoaded', () => {
    syncDoctorFee();
    renderCart();
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
