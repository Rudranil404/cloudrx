<?php
// /cloudrx/store_admin/ajax_search_sales_items.php
require_once __DIR__ . '/../config/database.php';

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Check for both session and search term
if (!isset($_SESSION['store_id']) || !isset($_GET['term'])) {
    header('Content-Type: application/json');
    echo json_encode([]);
    exit();
}

$store_id = $_SESSION['store_id'];
$term = '%' . $_GET['term'] . '%';

try {
    // UPDATED QUERY: Joins with `item_types` to fetch default GST and Discount
    $stmt = $pdo->prepare("
        SELECT
            i.id, 
            i.item_name, 
            i.hsn_code, 
            i.price AS mrp, 
            i.tax_percentage,
            i.is_discount_not_allowed,
            i.is_schedule_product,
            i.is_high_risk_medicine,
            i.is_break_sale_not_allowed,
            i.is_non_mediclaim_product,
            i.is_dpco_product,
            i.is_hazardous_product,
            i.dpco_message,
            it.default_gst_percentage,
            it.default_discount_percentage,
            ist.id AS stock_id, 
            ist.batch_no, 
            ist.expiry_date, 
            ist.quantity AS stock_quantity
        FROM items i
        LEFT JOIN item_stock ist ON i.id = ist.item_id AND ist.store_id = i.store_id
        LEFT JOIN item_types it ON i.type_id = it.id
        WHERE
            i.store_id = ? AND
            i.status = 'Active' AND
            (i.item_name LIKE ? OR i.hsn_code LIKE ?)
        ORDER BY i.item_name ASC, ist.expiry_date ASC
        LIMIT 20
    ");
    
    // Pass parameters to execute
    $stmt->execute([$store_id, $term, $term]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $formatted_results = [];
    foreach ($results as $row) {
        // Handle items with no stock by setting default values
        $stock_quantity = $row['stock_quantity'] ?? 0;
        $batch_no = $row['batch_no'] ?? 'N/A';
        $expiry_date = $row['expiry_date'] ?? 'N/A';
        
        // Ensure the data is correctly formatted for jQuery UI Autocomplete
        $formatted_results[] = [
            'label' => "{$row['item_name']} (Batch: {$batch_no}, QTY: {$stock_quantity})",
            'value' => $row['item_name'],
            'item' => [
                'id' => $row['id'],
                'item_name' => $row['item_name'],
                'hsn_code' => $row['hsn_code'],
                // UPDATED: Use default values from the item_types table if available
                'tax_percentage' => $row['default_gst_percentage'] ?? $row['tax_percentage'],
                'default_discount_percentage' => $row['default_discount_percentage'],
                'is_discount_not_allowed' => $row['is_discount_not_allowed'],
                'is_schedule_product' => $row['is_schedule_product'],
                'is_high_risk_medicine' => $row['is_high_risk_medicine'],
                'is_break_sale_not_allowed' => $row['is_break_sale_not_allowed'],
                'is_non_mediclaim_product' => $row['is_non_mediclaim_product'],
                'is_dpco_product' => $row['is_dpco_product'],
                'is_hazardous_product' => $row['is_hazardous_product'],
                'dpco_message' => $row['dpco_message'],
            ],
            'stock' => [
                'id' => $row['stock_id'],
                'batch_no' => $batch_no,
                'expiry_date' => $expiry_date,
                'quantity' => $stock_quantity,
                'mrp' => $row['mrp']
            ]
        ];
    }
    
    header('Content-Type: application/json');
    echo json_encode($formatted_results);

} catch (PDOException $e) {
    // Log the error and return an empty array
    error_log("Sales item search failed: " . $e->getMessage());
    header('Content-Type: application/json');
    echo json_encode([]);
}