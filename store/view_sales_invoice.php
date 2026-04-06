<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['store_id'])) {
    exit('Access Denied.');
}

$store_id = $_SESSION['store_id'];
$is_preview = isset($_POST['preview']);
$invoice_id = $_GET['id'] ?? null;

$invoice_details = [];
$invoice_items = [];
$sub_total = 0;
$total_discount = 0;
$total_tax = 0;
$grand_total = 0;
$calculated_total = 0;
$round_off = 0;
$store_info = [];

// Fetch store details regardless of preview mode
$stmt_store = $pdo->prepare("SELECT * FROM stores WHERE id = ?");
$stmt_store->execute([$store_id]);
$store_info = $stmt_store->fetch(PDO::FETCH_ASSOC);

if ($is_preview) {
    // Logic to prepare data from POST for preview
    $invoice_details = $_POST;
    $invoice_items = $_POST['items'] ?? [];
    
    foreach($invoice_items as &$item) {
        $item_details_stmt = $pdo->prepare("SELECT i.item_name, i.hsn_code, i.company_brand_name, ip.pack_name FROM items i LEFT JOIN item_packs ip ON i.pack_id = ip.id WHERE i.id = ?");
        $item_details_stmt->execute([$item['item_id']]);
        $details = $item_details_stmt->fetch(PDO::FETCH_ASSOC);
        $item['item_name'] = $details['item_name'] ?? 'N/A';
        $item['hsn_code'] = $details['hsn_code'] ?? 'N/A';
        $item['company_brand_name'] = $details['company_brand_name'] ?? 'N/A';
        $item['pack_name'] = $details['pack_name'] ?? 'N/A';

        $base_amount = ($item['quantity'] ?? 0) * ($item['mrp'] ?? 0);
        $discount_percentage = (float)($item['discount_percentage'] ?? 0);
        $tax_percentage = (float)($item['tax_percentage'] ?? 0);

        $discount_amount = $base_amount * ($discount_percentage / 100);
        $taxable_amount = $base_amount - $discount_amount;
        $tax_amount = $taxable_amount * ($tax_percentage / 100);
        $item['amount'] = $taxable_amount + $tax_amount;
        
        $sub_total += $base_amount;
        $total_discount += $discount_amount;
        $total_tax += $tax_amount;
    }

    $calculated_total = $sub_total - $total_discount + $total_tax;
    $grand_total = round($calculated_total);
    $round_off = $grand_total - $calculated_total;

    $amount_paid = (float)($_POST['amount_paid'] ?? 0.00);
    $balance_due = $grand_total - $amount_paid;
    $status = ($balance_due <= 0) ? 'Paid' : 'Due';
    $payment_method = $_POST['payment_method'] ?? 'Cash';
    
    $invoice_details['invoice_no'] = 'PREVIEW';
    $invoice_details['invoice_date'] = date('Y-m-d H:i:s');
    $invoice_details['grand_total'] = $grand_total;
    $invoice_details['amount_paid'] = $amount_paid;
    $invoice_details['balance_due'] = $balance_due;
    $invoice_details['payment_method'] = $payment_method;
    $invoice_details['patient_age'] = $_POST['age'] ?? 'N/A';
    $invoice_details['patient_sex'] = $_POST['sex'] ?? 'N/A';
    $invoice_details['remarks'] = $_POST['remarks'] ?? '';
    $invoice_details['doctor_name'] = $_POST['doctor_name'] ?? 'N/A';
    $invoice_details['customer_name'] = $_POST['customer_name'] ?? 'N/A';
    $invoice_details['customer_phone'] = $_POST['customer_phone'] ?? 'N/A';

} else {
    // Logic to fetch data from DB for a saved invoice
    if (!$invoice_id) exit('Invoice not specified.');

  $stmt_invoice = $pdo->prepare("
    SELECT si.*, b.branch_name
    FROM sales_invoices si
    LEFT JOIN branches b ON si.branch_id = b.id
    WHERE si.id = ? AND si.store_id = ?
");
$stmt_invoice->execute([$invoice_id, $store_id]);
$invoice_details = $stmt_invoice->fetch(PDO::FETCH_ASSOC);

    if (!$invoice_details) exit('Invoice not found.');

    $stmt_items = $pdo->prepare("
        SELECT sii.*, i.item_name, i.hsn_code, i.company_brand_name, ip.pack_name
        FROM sales_invoice_items sii
        LEFT JOIN items i ON sii.item_id = i.id
        LEFT JOIN item_packs ip ON i.pack_id = ip.id
        WHERE sii.sales_invoice_id = ?
    ");
    $stmt_items->execute([$invoice_id]);
    $invoice_items = $stmt_items->fetchAll(PDO::FETCH_ASSOC);

    $sub_total = $invoice_details['sub_total'];
    $total_discount = $invoice_details['discount_amount'];
    $total_tax = $invoice_details['tax_amount'];
    $grand_total = $invoice_details['grand_total'];
    
    $calculated_total = $sub_total - $total_discount + $total_tax;
    $round_off = $grand_total - $calculated_total;
    
    $payment_method = $invoice_details['payment_method'] ?? 'N/A';
}

function numberToWords($number) {
    $hyphen = '-';
    $conjunction = ' and ';
    $separator = ', ';
    $negative = 'negative ';
    $decimal = ' point ';
    $dictionary = [
        0 => 'zero', 1 => 'one', 2 => 'two', 3 => 'three', 4 => 'four', 5 => 'five', 6 => 'six', 7 => 'seven', 8 => 'eight', 9 => 'nine',
        10 => 'ten', 11 => 'eleven', 12 => 'twelve', 13 => 'thirteen', 14 => 'fourteen', 15 => 'fifteen', 16 => 'sixteen', 17 => 'seventeen', 18 => 'eighteen', 19 => 'nineteen',
        20 => 'twenty', 30 => 'thirty', 40 => 'forty', 50 => 'fifty', 60 => 'sixty', 70 => 'seventy', 80 => 'eighty', 90 => 'ninety',
        100 => 'hundred',
        1000 => 'thousand',
        1000000 => 'million',
        1000000000 => 'billion',
        1000000000000 => 'trillion',
        1000000000000000 => 'quadrillion',
        1000000000000000000 => 'quintillion'
    ];
    
    if (!is_numeric($number)) {
        return 'Not a number';
    }

    if (($number = intval($number)) < 0) {
        return $negative . numberToWords(abs($number));
    }
    
    $string = $fraction = null;
    
    if (strpos((string)$number, '.') !== false) {
        list($number, $fraction) = explode('.', (string)$number);
    }
    
    switch (true) {
        case $number < 21:
            $string = $dictionary[$number];
            break;
        case $number < 100:
            $tens = ((int)($number / 10)) * 10;
            $units = $number % 10;
            $string = $dictionary[$tens];
            if ($units) {
                $string .= $hyphen . $dictionary[$units];
            }
            break;
        case $number < 1000:
            $hundreds = (int)($number / 100);
            $remainder = $number % 100;
            $string = $dictionary[$hundreds] . ' ' . $dictionary[100];
            if ($remainder) {
                $string .= $conjunction . numberToWords($remainder);
            }
            break;
        default:
            $baseUnit = pow(1000, floor(log($number, 1000)));
            $numBaseUnits = (int)($number / $baseUnit);
            $remainder = $number % $baseUnit;
            $string = numberToWords($numBaseUnits) . ' ' . $dictionary[$baseUnit];
            if ($remainder) {
                $string .= $remainder < 100 ? $conjunction : $separator;
                $string .= numberToWords($remainder);
            }
            break;
    }
    
    if (null !== $fraction && is_numeric($fraction)) {
        $string .= $decimal;
        $words = [];
        foreach (str_split((string)$fraction) as $digit) {
            $words[] = $dictionary[$digit];
        }
        $string .= implode(' ', $words);
    }
    
    return $string;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <title>Sales Invoice</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { font-family: 'DejaVu Sans', Arial, sans-serif; margin: 0; padding: 20px; }
        .invoice-container { width: 1000px; min-height: auto; margin: 0 auto; padding: 0.25in; background: #fff; border: 1px solid #000; }
        .invoice-header { display: flex; justify-content: space-between; padding-bottom: 5px; border-bottom: 2px solid #000; }
        .pharmacy-info { width: 45%; font-size: 0.7rem; line-height: 1.2; display: flex; align-items: center; }
        .pharmacy-info h2 { font-size: 1rem; margin: 0; }
        .pharmacy-info p { margin: 0; }
        .pharmacy-text { margin-left: 10px; }
        .patient-and-invoice-details { width: 50%; font-size: 0.5rem; text-align: right; line-height: 1.2; }
        .patient-and-invoice-details .invoice-box { border: 1px solid #000; padding: 5px; text-align: center; font-weight: bold; margin-bottom: 5px; font-size: 0.9rem; }
        .patient-and-invoice-details p { margin: 0; }
        .item-table { width: 100%; border-collapse: collapse; font-size: 0.5rem; border-left: 1px solid #000; border-right: 1px solid #000; }
        .item-table thead th { border-bottom: 1px solid #000; padding: 4px; text-align: center; font-weight: bold; }
        .item-table tbody td { border-bottom: 1px solid #000; padding: 4px; text-align: center; }
        .item-table tfoot td { border-top: 1px solid #000; padding: 4px; text-align: right; }
        .text-right { text-align: right; }
        .totals-section { display: flex; justify-content: space-between; margin-top: 10px; }
        .terms-conditions { width: 60%; font-size: 0.7rem; line-height: 1.2; }
        .payment-summary { width: 35%; font-size: 0.8rem; }
        .payment-summary table { width: 100%; }
        .payment-summary td { padding: 2px 0; }
        .payment-summary .label { text-align: left; }
        .payment-summary .value { text-align: right; }
        .grand-total-row { font-weight: bold; }
        .footer-section { display: flex; justify-content: space-between; margin-top: 20px; font-size: 0.7rem; padding-top: 10px; }
        .authorized-signatory { text-align: right; }
        .no-print { text-align: center; margin-top: 20px; }
        @media print { 
            .invoice-container { border: none; padding: 0; width: 100%; min-height: auto; } 
            .no-print { display: none; } 
            @page { margin: -5mm; }
            .item-table tbody td:first-child { text-align: left; }
        }
    </style>
</head>
<body>

<div class="invoice-container">
    <div class="invoice-header">
        <div class="pharmacy-info">
            <?php if (!empty($store_info['logo_path'])): ?>
                <img src="documents.php?type=logo_path" alt="Logo" style="max-width: 140px; max-height: 100px;">
            <?php endif; ?>
            <div class="pharmacy-text">
                <h2><strong><?= htmlspecialchars($store_info['store_name'] ?? 'N/A') ?></strong></h2>
                <p>Branch: <?= htmlspecialchars($invoice_details['branch_name'] ?? 'Main Store') ?></p>
                <p>E-mail: <?= htmlspecialchars($store_info['email'] ?? 'N/A') ?></p>
                <p>Phone: <?= htmlspecialchars($store_info['phone_no'] ?? 'N/A') ?></p>
                <p>D.L No.: <?= htmlspecialchars($store_info['dl_number'] ?? 'N/A') ?></p>
                <p>GSTIN: <?= htmlspecialchars($store_info['gst_number'] ?? 'N/A') ?></p>
                <p>User: <?= htmlspecialchars($_SESSION['full_name'] ?? 'N/A') ?></p>
            </div>
        </div>
        <div class="patient-and-invoice-details">
            <div class="invoice-box">GST INVOICE</div>
            <p>Patient Name: <?= htmlspecialchars($invoice_details['customer_name'] ?? 'N/A') ?></p>
            <p>Age/Sex: <?= htmlspecialchars(($invoice_details['patient_age'] ?? 'N/A') . ' / ' . ($invoice_details['patient_sex'] ?? 'N/A')) ?></p>
            <p>Patient Mobile no.<?= htmlspecialchars($invoice_details['customer_phone'] ?? 'N/A') ?></p>
            <p>Ref-Doctor Name: <?= htmlspecialchars($invoice_details['doctor_name'] ?? 'N/A') ?></p>
            <p>Invoice No.: <?= htmlspecialchars($invoice_details['invoice_no'] ?? 'PREVIEW') ?></p>
            <p>Date: <?= date('d/m/Y', strtotime($invoice_details['invoice_date'] ?? 'now')) ?>Time: <?= date('H:i', strtotime($invoice_details['invoice_date'] ?? 'now')) ?></p>
            
        </div>
    </div>

    <div style="padding-top: 5px;">
        <table class="item-table">
            <thead>
                <tr>
                    <th>SN.</th>
                    <th>PRODUCT NAME</th>
                    <th>PACK</th>
                    <th>HSN</th>
                    <th>BATCH</th>
                    <th>EXP.</th>
                    <th>QTY</th>
                    <th>MRP</th>
                    <th>MFG/MKT</th>
                    <th>DISC %</th>
                    <th>SGST %</th>
                    <th>CGST %</th>
                    <th class="text-right">AMOUNT</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $mrp_total = 0;
                $discount_total = 0;
                $gst_total = 0;
                $grand_total_items = 0;

                foreach ($invoice_items as $index => $item):
                    $qty = (int)($item['qty'] ?? $item['quantity']);
                    $mrp = (float)($item['mrp']);
                    $discount_percentage = (float)($item['discount_percentage'] ?? 0);
                    $tax_percentage = (float)($item['tax_percentage'] ?? 0);
                    $pack_name = $item['pack_name'] ?? 'N/A';
                    
                    $base_amount_mrp = $mrp * $qty;
                    $discount_amount = $base_amount_mrp * ($discount_percentage / 100);
                    $taxable_amount = $base_amount_mrp - $discount_amount;
                    $item_total_gst = $taxable_amount * ($tax_percentage / 100);
                    $item_total_amount = $taxable_amount + $item_total_gst;
                    
                    $sgst = $item_total_gst / 2;
                    $cgst = $item_total_gst / 2;

                    $mrp_total += $base_amount_mrp;
                    $discount_total += $discount_amount;
                    $gst_total += $item_total_gst;
                    $grand_total_items += $item_total_amount;
                ?>
                <tr style="text-align: center;">
                    <td><?= $index + 1 ?></td>
                    <td><?= htmlspecialchars($item['item_name']) ?></td>
                    <td><?= htmlspecialchars($pack_name) ?></td>
                    <td><?= htmlspecialchars($item['hsn_code'] ?? 'N/A') ?></td>
                    <td><?= htmlspecialchars($item['batch_no'] ?? 'N/A') ?></td>
                    <td><?= !empty($item['expiry_date']) ? date('m/y', strtotime($item['expiry_date'])) : 'N/A' ?></td>
                    <td><?= $qty ?></td>
                    <td>₹<?= number_format($mrp, 2) ?></td>
                    <td><?= htmlspecialchars($item['company_brand_name'] ?? 'N/A') ?></td>
                    <td><?= number_format($discount_percentage, 2) ?></td>
                    <td><?= number_format($tax_percentage / 2, 2) ?></td>
                    <td><?= number_format($tax_percentage / 2, 2) ?></td>
                    <td class="text-right">₹<?= number_format($item_total_amount, 2) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            
            <tfoot>
                <?php
                $sub_total_footer = $mrp_total;
                $calculated_total = $sub_total_footer - $discount_total + $gst_total;
                $grand_total = round($calculated_total);
                $round_off = $grand_total - $calculated_total;
                ?>
                <tr>
                    <td colspan="5" style="border: 1px solid #000; vertical-align: top; text-align: left; padding: 5px; font-size: 0.7rem;">
                        <p style="margin: 0;">SGST: <?= number_format($gst_total / 2, 2) ?> &emsp; CGST: <?= number_format($gst_total / 2, 2) ?></p>
                        <p style="margin: 0; font-weight: bold;">Amount in Words: Rs. <?= ucwords(numberToWords(floor($grand_total))) ?> Only</p>
                        <p style="margin: 0;"><strong>Payment Method:</strong> <?= htmlspecialchars($invoice_details['payment_method'] ?? 'N/A') ?></p>
                        
                        <?php if (isset($invoice_details['card_transaction_charge_applied']) && $invoice_details['card_transaction_charge_applied'] == 1): ?>
                            <p style="margin: 5px 0 0 0; color: #d9534f; font-weight: bold;">
                                2% card transaction charges are added [₹<?= number_format($invoice_details['card_transaction_charge_amount'], 2) ?>]
                            </p>
                        <?php endif; ?>

                        <div style="margin-top: 15px;">
                            <strong>Terms & Conditions</strong>
                            <p style="font-size: 0.6rem; margin: 0;"><?= nl2br(htmlspecialchars($store_info['sales_terms_and_conditions'] ?? 'N/A')) ?></p>
                        </div>
                    </td>

                    <td colspan="4" style="border: 1px solid #000; vertical-align: bottom; text-align: center; padding: 5px; font-size: 0.7rem;">
                         <p style="margin-bottom: 40px;">For <?= htmlspecialchars($store_info['store_name'] ?? 'N/A') ?></p>
                         <p style="border-top: 1px solid #000; padding-top: 5px; margin: 0;">Authorized Signatory</p>
                    </td>

                    <td colspan="4" style="border: 1px solid #000; vertical-align: top; padding: 5px; font-size: 0.7rem;">
                        <table style="width: 100%;">
                            <tbody>
                                <tr>
                                    <td style="text-align: left; font-weight: bold; border:none; padding: 1px 0;">Sub Total:</td>
                                    <td style="text-align: right; border:none; padding: 1px 0;">₹<?= number_format($sub_total_footer, 2) ?></td>
                                </tr>
                                <tr>
                                    <td style="text-align: left; font-weight: bold; border:none; padding: 1px 0;">Discount:</td>
                                    <td style="text-align: right; border:none; padding: 1px 0;">₹<?= number_format($total_discount, 2) ?></td>
                                </tr>
                                <tr>
                                    <td style="text-align: left; font-weight: bold; border:none; padding: 1px 0;">GST:</td>
                                    <td style="text-align: right; border:none; padding: 1px 0;">₹<?= number_format($gst_total, 2) ?></td>
                                </tr>
                                <tr>
                                    <td style="text-align: left; font-weight: bold; border:none; padding: 1px 0;">Total:</td>
                                    <td style="text-align: right; border:none; padding: 1px 0;">₹<?= number_format($calculated_total, 2) ?></td>
                                </tr>
                                <tr>
                                    <td style="text-align: left; font-weight: bold; border:none; padding: 1px 0;">Round Off:</td>
                                    <td style="text-align: right; border:none; padding: 1px 0;">₹<?= number_format($round_off, 2) ?></td>
                                </tr>
                                <tr style="font-weight: bold;">
                                    <td style="text-align: left; border:none; padding: 1px 0;">Grand Total:</td>
                                    <td style="text-align: right; border:none; padding: 1px 0;">₹<?= number_format($grand_total, 2) ?></td>
                                </tr>
                                <tr>
                                    <td style="text-align: left; font-weight: bold; border:none; padding: 1px 0;">Amount Paid:</td>
                                    <td style="text-align: right; border:none; padding: 1px 0;">₹<?= number_format($invoice_details['amount_paid'], 2) ?></td>
                                </tr>
                                <tr style="font-weight: bold;">
                                    <td style="text-align: left; border:none; padding: 1px 0;">Balance Due:</td>
                                    <td style="text-align: right; border:none; padding: 1px 0;">₹<?= number_format($invoice_details['balance_due'], 2) ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </td>
                </tr>
            </tfoot>
            </table>
    </div>

    <div class="footer-section">

        
    </div>
    
    <?php if (!empty($invoice_details['remarks'])): ?>
    <div class="no-print" style="margin-top: 15px; text-align: left;">
        <h6 style="font-size: 0.8rem; margin-bottom: 5px;">Remarks:</h6>
        <div style="padding: 10px; border: 1px solid #ccc; background-color: #f8f9fa;">
            <p style="margin: 0; font-size: 0.7rem;"><?= nl2br(htmlspecialchars($invoice_details['remarks'])) ?></p>
        </div>
    </div>
    <?php endif; ?>

    <div class="no-print" style="text-align: center; margin-top: 20px;">
        <button onclick="window.print()" style="padding: 8px 16px; font-size: 1rem; cursor: pointer; background-color: #5e69ffff;">Print Invoice</button>
        <a href="sales_list.php" style="margin-left: 10px; padding: 8px 16px; text-decoration: none; color: #fff; background-color: #ff5e5eff;">Back to List</a>
    </div>
</div>

</body>
</html>