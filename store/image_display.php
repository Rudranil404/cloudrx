<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['store_id'])) {
    http_response_code(403);
    exit('Access Denied');
}

$image_column = $_GET['type'] ?? '';
$store_id = $_SESSION['store_id'];
$allowed_columns = ['logo_path', 'gst_state_code_doc', 'dl_no_doc', 'food_licence_doc', 'trade_license_doc', 'pharmacy_license_doc', 'item_image', 'dealer_profile']; // Added 'item_image' and 'dealer_profile' to the whitelist
$table_to_query = 'stores';
$id_column = 'id';
$id_to_fetch = $store_id;

// NEW: Handle item images
if ($image_column === 'item_image') {
    $table_to_query = 'items';
    $doc_column = 'item_image';
    $id_to_fetch = $_GET['id'] ?? null;
    if (!$id_to_fetch) {
        http_response_code(400);
        exit('Invalid Item ID.');
    }
}
// Existing logic for dealer profiles, etc.
else if ($image_column === 'dealer_profile') {
    $table_to_query = 'dealers';
    $doc_column = 'profile_picture';
    $id_to_fetch = $_GET['id'] ?? null;
    if (!$id_to_fetch) {
        http_response_code(400);
        exit('Invalid Dealer ID.');
    }
}
// Existing logic for other documents
else {
    $doc_column = $image_column; // Use the provided type as the column name for stores table
}

if (in_array($doc_column, $allowed_columns)) {
    $stmt = $pdo->prepare("SELECT {$doc_column} FROM {$table_to_query} WHERE {$id_column} = ?");
    $stmt->execute([$id_to_fetch]);
    $stmt->bindColumn(1, $image_data, PDO::PARAM_LOB);
    $stmt->fetch(PDO::FETCH_BOUND);

    if ($image_data) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $content_type = $finfo->buffer($image_data);
        if (ob_get_level()) {
            ob_end_clean();
        }
        header("Content-Type: " . $content_type);
        echo $image_data;
        exit();
    }
}

http_response_code(404);
exit('Image not found.');