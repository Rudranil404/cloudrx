<?php
// /cloudrx/store_admin/ajax_search_items.php
require_once __DIR__ . '/../config/database.php';

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['store_id']) || !isset($_GET['term'])) {
    echo json_encode([]);
    exit();
}

$store_id = $_SESSION['store_id'];
$term = '%' . $_GET['term'] . '%';

// UPDATED QUERY
$stmt = $pdo->prepare("
    SELECT id, item_name, hsn_code, price
    FROM items
    WHERE store_id = ? AND status = 'Active' AND (item_name LIKE ? OR hsn_code LIKE ?)
    LIMIT 10
");
$stmt->execute([$store_id, $term, $term]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

$results = [];
foreach ($items as $item) {
    $label = $item['item_name'];
    if ($item['hsn_code']) {
        $label .= ' (' . $item['hsn_code'] . ')';
    }
    $results[] = [
        'label' => $label,
        'value' => $item['item_name'],
        'id' => $item['id'],
        'mrp' => $item['price']
    ];
}

echo json_encode($results);