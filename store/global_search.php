<?php
// /cloudrx/store_admin/global_search.php

require_once __DIR__ . '/../config/database.php';

// Ensure the user is logged in and a search term is provided
if (!isset($_SESSION['store_id']) || !isset($_GET['term'])) {
    http_response_code(400); // Bad Request
    echo json_encode(['error' => 'Missing search term or not logged in.']);
    exit();
}

$store_id = $_SESSION['store_id'];
$term = '%' . trim($_GET['term']) . '%';
$results = [];

if (strlen(trim($_GET['term'])) < 2) {
    echo json_encode(['results' => []]); // Return empty if search term is too short
    exit();
}

// Search Categories
$stmt = $pdo->prepare("SELECT id, category_name AS name FROM item_categories WHERE store_id = ? AND category_name LIKE ?");
$stmt->execute([$store_id, $term]);
$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($categories as $row) {
    $results[] = ['name' => $row['name'], 'type' => 'Category', 'url' => 'master_category.php?edit_id=' . $row['id']];
}

// Search Types
$stmt = $pdo->prepare("SELECT id, type_name AS name FROM item_types WHERE store_id = ? AND type_name LIKE ?");
$stmt->execute([$store_id, $term]);
$types = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($types as $row) {
    $results[] = ['name' => $row['name'], 'type' => 'Type', 'url' => 'master_type.php?edit_id=' . $row['id']];
}

// Search Leafs/Strips
$stmt = $pdo->prepare("SELECT id, leaf_name AS name FROM item_leafs WHERE store_id = ? AND leaf_name LIKE ?");
$stmt->execute([$store_id, $term]);
$leafs = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($leafs as $row) {
    $results[] = ['name' => $row['name'], 'type' => 'Leaf/Strip', 'url' => 'master_leaf.php?edit_id=' . $row['id']];
}

// Search Units
$stmt = $pdo->prepare("SELECT id, unit_name AS name FROM item_units WHERE store_id = ? AND unit_name LIKE ?");
$stmt->execute([$store_id, $term]);
$units = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($units as $row) {
    $results[] = ['name' => $row['name'], 'type' => 'Unit', 'url' => 'master_unit.php?edit_id=' . $row['id']];
}

// Search Dealers
$stmt = $pdo->prepare("SELECT id, dealer_name AS name, contact_person FROM dealers WHERE store_id = ? AND (dealer_name LIKE ? OR contact_person LIKE ?)");
$stmt->execute([$store_id, $term, $term]);
$dealers = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($dealers as $row) {
    $results[] = ['name' => $row['name'] . ($row['contact_person'] ? ' (' . $row['contact_person'] . ')' : ''), 'type' => 'Dealer', 'url' => 'master_dealer.php?edit_id=' . $row['id']];
}

// Search Items
$stmt = $pdo->prepare("SELECT id, item_name AS name, hsn_code FROM items WHERE store_id = ? AND (item_name LIKE ? OR hsn_code LIKE ?)");
$stmt->execute([$store_id, $term, $term]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($items as $row) {
    $results[] = ['name' => $row['name'] . ($row['hsn_code'] ? ' [HSN: ' . $row['hsn_code'] . ']' : ''), 'type' => 'Item', 'url' => 'master_item.php?edit_id=' . $row['id']];
}

// Return results as JSON
header('Content-Type: application/json');
echo json_encode(['results' => $results]);
