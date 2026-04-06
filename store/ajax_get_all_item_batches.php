<?php
// /cloudrx/store_admin/ajax_get_all_item_batches.php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/database.php';
header('Content-Type: application/json');

// Security Check
if (!isset($_SESSION['store_id'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Access Denied']);
    exit();
}

$store_id = $_SESSION['store_id'];
$item_id = $_GET['item_id'] ?? 0;

if (!$item_id) {
    http_response_code(400);
    echo json_encode(['error' => 'Item ID is required.']);
    exit();
}

// Base query to get all batches for a specific item, regardless of quantity or expiry
$sql = "SELECT id, batch_no, expiry_date, quantity, mrp 
        FROM item_stock 
        WHERE store_id = :store_id AND item_id = :item_id
        ORDER BY expiry_date ASC";

$params = [
    ':store_id' => $store_id,
    ':item_id' => $item_id
];

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$batches = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode($batches);
?>