<?php
/**
 * Sapphire Luxury Aesthetics - Printable Luxury Clinic Invoice / Receipt (A5 / A4)
 */
require_once __DIR__ . '/config/auth.php';
require_clinic_access();

$invId = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM clinic_invoices WHERE id = ?");
$stmt->execute([$invId]);
$inv = $stmt->fetch();

if (!$inv) {
    die('Invoice not found.');
}

$itStmt = $pdo->prepare("SELECT * FROM clinic_invoice_items WHERE invoice_id = ? ORDER BY id ASC");
$itStmt->execute([$invId]);
$items = $itStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt <?= htmlspecialchars($inv['invoice_no']) ?> | Sapphire Luxury Aesthetics</title>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@600;700&family=Montserrat:wght@400;500;600;700&family=DM+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            background: #F4F3EF;
            font-family: 'DM Sans', sans-serif;
            color: #1F2428;
            padding: 20px;
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        .actions {
            margin-bottom: 16px;
            display: flex;
            gap: 10px;
        }
        .btn {
            padding: 9px 18px;
            border-radius: 999px;
            border: 1px solid #D8D4CC;
            background: #FFFFFF;
            color: #163B50;
            font-family: 'Montserrat', sans-serif;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            cursor: pointer;
            text-decoration: none;
        }
        .btn-primary {
            background: #163B50;
            color: #FFFFFF;
            border-color: #163B50;
        }
        .receipt {
            width: 148mm;
            max-width: 100%;
            background: #FFFFFF;
            border: 1px solid #E5DFD3;
            border-radius: 12px;
            padding: 28px;
            box-shadow: 0 18px 40px -15px rgba(16, 43, 59, 0.16);
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 1.5px solid #C49A52;
            padding-bottom: 14px;
            margin-bottom: 16px;
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .brand img {
            width: 44px;
            height: 44px;
            border-radius: 50%;
            border: 1px solid #DFC38D;
            object-fit: cover;
        }
        .brand h1 {
            font-family: 'Cormorant Garamond', Georgia, serif;
            font-size: 20px;
            letter-spacing: 0.14em;
            color: #163B50;
            line-height: 1;
        }
        .brand p {
            font-family: 'Montserrat', sans-serif;
            font-size: 8px;
            letter-spacing: 0.2em;
            text-transform: uppercase;
            color: #9F7A38;
            margin-top: 3px;
            font-weight: 600;
        }
        .inv-meta {
            text-align: right;
            font-size: 11px;
        }
        .inv-no {
            font-family: 'Montserrat', sans-serif;
            font-weight: 700;
            color: #163B50;
            font-size: 13px;
        }
        .badge {
            display: inline-block;
            margin-top: 4px;
            padding: 2px 8px;
            border-radius: 999px;
            font-family: 'Montserrat', sans-serif;
            font-size: 9px;
            font-weight: 700;
            text-transform: uppercase;
            background: #ECFDF5;
            color: #047857;
            border: 1px solid #A7F3D0;
        }
        .badge.void {
            background: #FEF2F2;
            color: #B91C1C;
            border-color: #FECACA;
        }
        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            background: #FAFAFA;
            border: 1px solid #EAE7E1;
            border-radius: 8px;
            padding: 12px;
            margin-bottom: 16px;
            font-size: 11px;
        }
        .label {
            font-family: 'Montserrat', sans-serif;
            font-size: 9px;
            text-transform: uppercase;
            letter-spacing: 0.1em;
            color: #7E838A;
            display: block;
            margin-bottom: 2px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
            font-size: 11.5px;
        }
        th {
            font-family: 'Montserrat', sans-serif;
            font-size: 9px;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #55595E;
            border-bottom: 1px solid #EAE7E1;
            padding: 7px 4px;
            text-align: left;
        }
        th.r, td.r { text-align: right; }
        td {
            padding: 8px 4px;
            border-bottom: 1px solid #F2EFE9;
            vertical-align: top;
        }
        .sub { font-size: 9.5px; color: #7E838A; display: block; margin-top: 2px; }
        .totals {
            margin-left: auto;
            width: 220px;
            font-size: 12px;
        }
        .totals .row {
            display: flex;
            justify-content: space-between;
            padding: 4px 0;
        }
        .totals .grand {
            border-top: 1.5px solid #163B50;
            margin-top: 6px;
            padding-top: 8px;
            font-weight: 700;
            font-size: 14px;
            color: #163B50;
        }
        .pay-box {
            margin-top: 14px;
            padding: 10px 12px;
            border-radius: 8px;
            background: #FBF8F1;
            border: 1px solid #E8DCC6;
            font-size: 11px;
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
        }
        .footer {
            margin-top: 18px;
            padding-top: 12px;
            border-top: 1px solid #EAE7E1;
            text-align: center;
            font-size: 10px;
            color: #7E838A;
            line-height: 1.5;
        }
        @media print {
            body { background: #FFFFFF; padding: 0; }
            .actions { display: none; }
            .receipt { box-shadow: none; border: none; width: 100%; padding: 10mm; }
        }
    </style>
</head>
<body>
    <div class="actions">
        <button class="btn btn-primary" onclick="window.print()">Print / Save PDF</button>
        <a class="btn" href="clinic_pos.php">Back to POS</a>
    </div>

    <div class="receipt">
        <div class="header">
            <div class="brand">
                <img src="assets/logo.jpg" onerror="this.src='../Photos/Logo.jpg'" alt="Sapphire">
                <div>
                    <h1>SAPPHIRE</h1>
                    <p>Luxury Aesthetics &middot; Colombo 05</p>
                </div>
            </div>
            <div class="inv-meta">
                <div class="inv-no"><?= htmlspecialchars($inv['invoice_no']) ?></div>
                <div>Date: <?= htmlspecialchars($inv['invoice_date']) ?></div>
                <span class="badge <?= $inv['status'] === 'Void' ? 'void' : '' ?>"><?= strtoupper($inv['status']) ?></span>
            </div>
        </div>

        <div class="info-grid">
            <div>
                <span class="label">Billed To Client</span>
                <strong><?= htmlspecialchars($inv['client_name']) ?></strong><br>
                <span><?= htmlspecialchars($inv['client_phone'] ?: '-') ?></span>
            </div>
            <div>
                <span class="label">Consulting Doctor &amp; Cashier</span>
                <strong><?= htmlspecialchars($inv['doctor_name'] ?: 'Sapphire Medical Team') ?></strong><br>
                <span>Cashier: <?= htmlspecialchars($inv['cashier_name']) ?></span>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Description</th>
                    <th class="r">Qty</th>
                    <th class="r">Rate (LKR)</th>
                    <th class="r">Amount (LKR)</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $it): ?>
                    <tr>
                        <td>
                            <strong><?= htmlspecialchars($it['item_name']) ?></strong>
                            <span class="sub">
                                <?= htmlspecialchars($it['category']) ?>
                                <?= $it['therapist_name'] ? ' &middot; Therapist: ' . htmlspecialchars($it['therapist_name']) : '' ?>
                            </span>
                        </td>
                        <td class="r"><?= rtrim(rtrim(number_format((float)$it['qty'], 2), '0'), '.') ?></td>
                        <td class="r"><?= number_format((float)$it['unit_price'], 2) ?></td>
                        <td class="r"><strong><?= number_format((float)$it['line_total'], 2) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="totals">
            <div class="row"><span>Subtotal</span><span>LKR <?= number_format((float)$inv['subtotal'], 2) ?></span></div>
            <?php if ((float)$inv['discount_amount'] > 0): ?>
                <div class="row" style="color:#B91C1C;"><span>Discount</span><span>- LKR <?= number_format((float)$inv['discount_amount'], 2) ?></span></div>
            <?php endif; ?>
            <div class="row grand"><span>Total Paid</span><span>LKR <?= number_format((float)$inv['total_amount'], 2) ?></span></div>
        </div>

        <div class="pay-box">
            <div><strong>Payment Method:</strong> <?= htmlspecialchars($inv['payment_method']) ?>
                <?php if ($inv['payment_method'] === 'Split'): ?>
                    (Cash: <?= number_format((float)$inv['cash_amount'], 0) ?> / Card: <?= number_format((float)$inv['card_amount'], 0) ?> / Transfer: <?= number_format((float)$inv['transfer_amount'], 0) ?>)
                <?php endif; ?>
            </div>
            <?php if ($inv['payment_ref']): ?>
                <div><strong>Ref #:</strong> <?= htmlspecialchars($inv['payment_ref']) ?></div>
            <?php endif; ?>
        </div>

        <div class="footer">
            <strong>Sapphire Luxury Aesthetics</strong> &middot; No. 05, Thimbirigasyaya Place, Colombo 05<br>
            Tel / WhatsApp: 077 714 3626 &middot; sapphireaesthetic.com<br>
            Thank you for trusting Dr. Indi &amp; our clinical team!
        </div>
    </div>
</body>
</html>
