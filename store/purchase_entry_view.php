<?php
// /cloudrx/store_admin/purchase_entry_view.php
if (session_status() == PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['store_id']) || !isset($_GET['id'])) {
    exit('Access Denied or Invalid PE.');
}

$pe_id = $_GET['id'];
$store_id = $_SESSION['store_id'];

// Fetch Store Details
$stmt_store = $pdo->prepare("SELECT * FROM stores WHERE id = ?");
$stmt_store->execute([$store_id]);
$store_info = $stmt_store->fetch(PDO::FETCH_ASSOC);

// Fetch PE, Dealer, and Branch Details
$stmt_pe = $pdo->prepare("
    SELECT
        pe.*,
        d.dealer_name, d.address AS dealer_address, d.phone AS dealer_phone, d.gst_no AS dealer_gst_no,
        b.branch_name
    FROM purchase_entries pe
    JOIN dealers d ON pe.dealer_id = d.id
    LEFT JOIN branches b ON pe.branch_id = b.id
    WHERE pe.id = ? AND pe.store_id = ?
");
$stmt_pe->execute([$pe_id, $store_id]);
$pe_details = $stmt_pe->fetch(PDO::FETCH_ASSOC);

if(!$pe_details) exit('Purchase Entry not found.');

// Fetch PE items and join to get company name
$stmt_items = $pdo->prepare("
    SELECT pei.*, i.item_name, i.hsn_code, i.company_brand_name, ip.pack_name
    FROM purchase_entry_items pei
    LEFT JOIN items i ON pei.item_id = i.id
    LEFT JOIN item_packs ip ON i.pack_id = ip.id
    WHERE pei.purchase_entry_id = ?
");
$stmt_items->execute([$pe_id]);
$pe_items = $stmt_items->fetchAll(PDO::FETCH_ASSOC);

// Function to convert number to words
function numberToWords($number) {
    // ... (numberToWords function remains unchanged)
    $hyphen = '-';
    $conjunction = ' and ';
    $separator = ', ';
    $negative = 'negative ';
    $decimal = ' point ';
    $dictionary = array(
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
    );
    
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
    <title>Purchase Invoice #<?= htmlspecialchars($pe_details['invoice_no']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        body { font-family: 'DejaVu Sans', Arial, sans-serif; margin: 0; padding: 50px; }
        .invoice-container { width: 1500px; min-height: auto; margin: 0 auto; padding: 0.25in; background: #fff; border: 1px solid #000; }
        .invoice-header { display: flex; justify-content: space-between; padding-bottom: 5px; border-bottom: 2px solid #000; }
        .pharmacy-info { width: 45%; font-size: 0.7rem; line-height: 1.2; display: flex; align-items: center; }
        .pharmacy-info h2 { font-size: 1.2rem; margin: 0; }
        .pharmacy-info p { margin: 0; }
        .pharmacy-text { margin-left: 10px; }
        .patient-and-invoice-details { width: 50%; font-size: 0.7rem; text-align: right; line-height: 1.2; }
        .patient-and-invoice-details .invoice-box { border: 1px solid #000; padding: 5px; text-align: center; font-weight: bold; margin-bottom: 5px; font-size: 0.9rem; }
        .patient-and-invoice-details p { margin: 0; }
        .item-table { width: 100%; border-collapse: collapse; font-size: 0.7rem; border-left: 1px solid #000; border-right: 1px solid #000; }
        .item-table thead th { border-bottom: 1px solid #000; padding: 4px; text-align: center; font-weight: bold; }
        .item-table tbody td { border-bottom: 1px solid #000; padding: 4px; text-align: center; }
        .item-table tfoot td { border-top: 1px solid #000; padding: 4px; text-align: right; }
        .text-right { text-align: right; }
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
                <img src="documents.php?type=logo_path" alt="Logo" style="max-width: 100px; max-height: 60px;">
            <?php endif; ?>
            <div class="pharmacy-text">
                <h2><?= htmlspecialchars($store_info['store_name'] ?? 'N/A') ?></h2>
                <p><strong>Branch: <?= htmlspecialchars($pe_details['branch_name'] ?? 'Main Store') ?></strong></p>
                <p>E-mail: <?= htmlspecialchars($store_info['email'] ?? 'N/A') ?></p>
                <p>Phone: <?= htmlspecialchars($store_info['phone_no'] ?? 'N/A') ?></p>
                <p>D.L No.: <?= htmlspecialchars($store_info['dl_number'] ?? 'N/A') ?></p>
                <p>GSTIN: <?= htmlspecialchars($store_info['gst_number'] ?? 'N/A') ?></p>
                <p>User: <?= htmlspecialchars($_SESSION['full_name'] ?? 'N/A') ?></p>
            </div>
        </div>
        <div class="patient-and-invoice-details">
            <div class="invoice-box">PURCHASE INVOICE</div>
            <p>Billed By: <?= htmlspecialchars($pe_details['dealer_name'] ?? 'N/A') ?></p>
            <p>Address: <?= htmlspecialchars($pe_details['dealer_address'] ?? 'N/A') ?></p>
            <p>Phone: <?= htmlspecialchars($pe_details['dealer_phone'] ?? 'N/A') ?></p>
            <p>GSTIN: <?= htmlspecialchars($pe_details['dealer_gst_no'] ?? 'N/A') ?></p>
            <p>Invoice No.: <?= htmlspecialchars($pe_details['invoice_no']) ?></p>
            <p>Date: <?= date('d/m/Y', strtotime($pe_details['purchase_date'])) ?> Time: <?= date('H:i', strtotime($pe_details['created_at'])) ?></p>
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
                    <th>RATE</th>
                    <th>MFG/MKT</th>
                    <th>DISC %</th>
                    <th>SGST %</th>
                    <th>CGST %</th>
                    <th class="text-right">AMOUNT</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $sub_total_cost = 0;
                $total_discount = 0;
                $total_gst = 0;
                $grand_total = 0;

                foreach ($pe_items as $index => $item):
                    $qty = (int)($item['qty'] ?? 0);
                    $free_qty = (int)($item['free_qty'] ?? 0);
                    $total_qty = $qty + $free_qty;
                    $cost_price = (float)($item['cost_price'] ?? 0);
                    $discount_percentage = (float)($item['discount_percentage'] ?? 0);
                    $gst_percentage = (float)($item['gst_percentage'] ?? 0);

                    $base_cost_amount = $cost_price * $qty;
                    $discount_amount = $base_cost_amount * ($discount_percentage / 100);
                    $taxable_amount = $base_cost_amount - $discount_amount;
                    $item_total_gst = $taxable_amount * ($gst_percentage / 100);
                    $item_total_amount = $taxable_amount + $item_total_gst;

                    $sub_total_cost += $base_cost_amount;
                    $total_discount += $discount_amount;
                    $total_gst += $item_total_gst;
                ?>
                <tr style="text-align: center;">
                    <td><?= $index + 1 ?></td>
                    <td style="text-align: left;"><?= htmlspecialchars($item['item_name'] ?? '[Item Deleted]') ?></td>
                    <td><?= htmlspecialchars($item['pack_name'] ?? 'N/A') ?></td>
                    <td><?= htmlspecialchars($item['hsn_code'] ?? 'N/A') ?></td>
                    <td><?= htmlspecialchars($item['batch_no'] ?? 'N/A') ?></td>
                    <td><?= !empty($item['expiry_date']) ? date('m/y', strtotime($item['expiry_date'])) : 'N/A' ?></td>
                    <td><?= $total_qty ?></td>
                    <td>₹<?= number_format($cost_price, 2) ?></td>
                    <td><?= htmlspecialchars($item['company_brand_name'] ?? 'N/A') ?></td>
                    <td><?= number_format($discount_percentage, 2) ?></td>
                    <td><?= number_format($gst_percentage / 2, 2) ?></td>
                    <td><?= number_format($gst_percentage / 2, 2) ?></td>
                    <td class="text-right">₹<?= number_format($item_total_amount, 2) ?></td>
                </tr>
                <?php endforeach; 
                
                $grand_total = $pe_details['total_amount'];
                ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="7" style="text-align: left;">
                        <p style="font-size: 0.7rem; margin: 0;">SGST: ₹<?= number_format($total_gst / 2, 2) ?> &emsp; CGST: ₹<?= number_format($total_gst / 2, 2) ?></p>
                        <p style="font-size: 0.7rem; margin: 0;">Amount in Words: Rs. <?= ucwords(numberToWords(floor($grand_total))) ?> Only</p>
                        <div style="font-weight: bold; margin-top: 10px;">Terms & Conditions</div>
                        <p style="font-size: 0.6rem; margin: 0;"><?= nl2br(htmlspecialchars($store_info['pe_terms_and_conditions'] ?? 'N/A')) ?></p>
                    </td>
                    <td colspan="5" style="text-align: left;">
                        <p style="margin: 0; font-weight: bold;">Sub Total:</p>
                        <p style="margin: 0; font-weight: bold;">Discount:</p>
                        <p style="margin: 0; font-weight: bold;">GST:</p>
                        <p style="margin: 0; font-weight: bold;">Grand Total:</p>
                    </td>
                    <td class="text-right">
                        <p style="margin: 0;">₹<?= number_format($sub_total_cost, 2) ?></p>
                        <p style="margin: 0;">₹<?= number_format($total_discount, 2) ?></p>
                        <p style="margin: 0;">₹<?= number_format($total_gst, 2) ?></p>
                        <p style="margin: 0; font-weight: bold;">₹<?= number_format($grand_total, 2) ?></p>
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>

     <div class="footer-section">
        <div style="width: 50%;">
            <p><strong>Payment Method:</strong> N/A (Purchase Entry)</p>
        </div>
        <div class="authorized-signatory" style="width: 50%;">
            <div style="border-top: 1px solid #000; width: 200px; margin-left: auto;"></div>
            <p style="margin-top: 5px;">For <?= htmlspecialchars($store_info['store_name'] ?? 'N/A') ?></p>
            <p>Authorized Signatory</p>
        </div>
    </div>

    <div class="text-center mt-4 no-print">
        <button onclick="window.print()" class="btn btn-primary"><i class="fas fa-print"></i> Print Invoice</button>
        <a href="purchase_entry_list.php" class="btn btn-secondary">Back to List</a>
    </div>
</div>

</body>
</html>