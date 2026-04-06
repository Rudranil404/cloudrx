<?php
// /cloudrx/store_admin/ajax_get_dealer_items.php

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/database.php';

// Set the content type to JSON at the beginning
header('Content-Type: application/json');

// Security Check: Ensure user is logged in and a dealer ID is provided.
if (!isset($_SESSION['store_id']) || !isset($_GET['dealer_id'])) {
    http_response_code(403); // Forbidden
    echo json_encode(['error' => 'Access denied or missing dealer ID.']);
    exit();
}

try {
    $store_id = $_SESSION['store_id'];
    $dealer_id = $_GET['dealer_id'];

    // This query is resilient:
    // 1. LEFT JOIN handles items that might be deleted.
    // 2. "i.id IS NOT NULL" filters out those broken mappings.
    // 3. "i.status = 'Active'" ensures only active items are fetched.
    $sql = "
        SELECT i.id, i.item_name, i.hsn_code, i.price as mrp
        FROM dealer_item_map dim
        LEFT JOIN items i ON dim.item_id = i.id
        WHERE dim.dealer_id = ? 
          AND dim.store_id = ? 
          AND i.id IS NOT NULL 
          AND i.status = 'Active'
        ORDER BY i.item_name ASC
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$dealer_id, $store_id]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Return the items as a JSON array (will be [] if no items are found)
    echo json_encode($items);

} catch (PDOException $e) {
    // If a database error occurs, send a 500 server error response.
    http_response_code(500);
    // Return a JSON object with the specific error message for debugging.
    echo json_encode(['error' => 'A database error occurred: ' . $e->getMessage()]);
}
?>