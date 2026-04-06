<?php
// /cloudrx/superadmin/ajax_search_stores.php

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/database.php';
header('Content-Type: application/json');

// Security Check: Ensure a Super Admin is logged in.
if (!isset($_SESSION['super_admin_id']) || !isset($_GET['term'])) {
    echo json_encode([]);
    exit();
}

try {
    $term = '%' . $_GET['term'] . '%';
    $stmt = $pdo->prepare("SELECT id, store_name FROM stores WHERE store_name LIKE ? AND status = 'Active' LIMIT 10");
    $stmt->execute([$term]);
    $stores = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $results = [];
    foreach ($stores as $store) {
        $results[] = [
            'id' => $store['id'],
            'label' => $store['store_name'], // Text to display in suggestions
            'value' => $store['store_name']  // Text to put in the input box on select
        ];
    }
    
    echo json_encode($results);

} catch (PDOException $e) {
    error_log("Store search failed: " . $e->getMessage());
    echo json_encode([]);
}