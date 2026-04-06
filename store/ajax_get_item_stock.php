<?php
// /cloudrx/store_admin/ajax_get_item_stock.php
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
$filter_days = $_GET['days'] ?? null;
$expired_only = $_GET['expired'] == '1' ? true : false;
$branch_id = $_GET['branch_id'] ?? null; // NEW: Accept branch_id

if (!$item_id) {
    http_response_code(400);
    echo json_encode(['error' => 'Item ID is required.']);
    exit();
}

// Base query to get all batches for a specific item
$sql = "SELECT its.batch_no, its.expiry_date, its.quantity, its.cost_price, b.branch_name 
        FROM item_stock its
        LEFT JOIN branches b ON its.branch_id = b.id
        WHERE its.store_id = :store_id AND its.item_id = :item_id AND its.quantity > 0";

$params = [
    ':store_id' => $store_id,
    ':item_id' => $item_id
];

// NEW: Add branch filter if provided
if (!empty($branch_id)) {
    $sql .= " AND its.branch_id = :branch_id";
    $params[':branch_id'] = $branch_id;
}


// Apply the same filter as the summary view to show only relevant batches in the popup
if ($expired_only) {
    $sql .= " AND its.expiry_date < CURDATE()";
} elseif ($filter_days !== null && is_numeric($filter_days) && $filter_days !== '') {
    $sql .= " AND its.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL :days DAY)";
    $params[':days'] = (int)$filter_days;
}

$sql .= " ORDER BY its.expiry_date ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$batches = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode($batches);
?>