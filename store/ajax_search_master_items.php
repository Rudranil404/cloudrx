<?php
// /cloudrx/store_admin/ajax_search_master_items.php
require_once __DIR__ . '/../config/database.php';

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['store_id']) || !isset($_GET['term'])) {
    header('Content-Type: application/json');
    echo json_encode([]);
    exit();
}

$store_id = $_SESSION['store_id'];
$term = '%' . $_GET['term'] . '%';

try {
    // UPDATED QUERY to only select from the 'items' table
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
            i.dpco_message
        FROM items i
        WHERE
            i.store_id = ? AND
            i.status = 'Active' AND
            (i.item_name LIKE ? OR i.hsn_code LIKE ?)
        ORDER BY i.item_name ASC
        LIMIT 10
    ");
    
    $stmt->execute([$store_id, $term, $term]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $formatted_results = [];
    foreach ($results as $row) {
        $formatted_results[] = [
            'label' => "{$row['item_name']} (HSN: {$row['hsn_code']})",
            'value' => $row['item_name'],
            'item' => $row,
        ];
    }
    
    header('Content-Type: application/json');
    echo json_encode($formatted_results);

} catch (PDOException $e) {
    error_log("Master item search failed: " . $e->getMessage());
    header('Content-Type: application/json');
    echo json_encode([]);
}