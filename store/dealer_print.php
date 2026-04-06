<?php
// /cloudrx/store_admin/dealer_print.php
if (session_status() == PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../config/database.php';
if (!isset($_SESSION['store_id'])) exit('Access Denied.');

$store_id = $_SESSION['store_id'];
$print_id = $_GET['id'] ?? null;

$sql = "SELECT * FROM dealers WHERE store_id = ?";
$params = [$store_id];
if($print_id) {
    $sql .= " AND id = ?";
    $params[] = $print_id;
}
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$dealers = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title>Print Dealers</title>
    <link href="[https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css](https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css)" rel="stylesheet">
    <style> body { -webkit-print-color-adjust: exact; } @media print { .no-print { display: none; } } </style>
</head>
<body onload="window.print()">
    <div class="container mt-4">
        <h2 class="text-center">Dealer List</h2>
        <table class="table table-bordered">
            <thead>
                <tr><th>ID</th><th>Dealer Name</th><th>Contact Person</th><th>Phone</th><th>Email</th><th>Status</th></tr>
            </thead>
            <tbody>
                <?php foreach($dealers as $dealer): ?>
                <tr>
                    <td><?= $dealer['id'] ?></td>
                    <td><?= htmlspecialchars($dealer['dealer_name']) ?></td>
                    <td><?= htmlspecialchars($dealer['contact_person']) ?></td>
                    <td><?= htmlspecialchars($dealer['phone']) ?></td>
                    <td><?= htmlspecialchars($dealer['email']) ?></td>
                    <td><?= $dealer['status'] ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <p class="text-center no-print mt-4"><button onclick="window.print()" class="btn btn-primary">Print Again</button></p>
    </div>
</body>
</html>
