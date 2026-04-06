<?php
// /cloudrx/store_admin/ajax_search_doctors.php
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

$stmt = $pdo->prepare("
    SELECT doctor_name
    FROM doctors
    WHERE store_id = ? AND status = 'Active' AND doctor_name LIKE ?
    LIMIT 10
");
$stmt->execute([$store_id, $term]);
$doctors = $stmt->fetchAll(PDO::FETCH_ASSOC);

$results = [];
foreach ($doctors as $doctor) {
    $results[] = [
        'label' => $doctor['doctor_name'],
        'value' => $doctor['doctor_name']
    ];
}

header('Content-Type: application/json');
echo json_encode($results);