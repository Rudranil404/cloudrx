<?php
// /cloudrx/store_admin/documents.php

// It's crucial that no whitespace or characters are output before this line.

// Start session if not already started.
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Include the database configuration.
require_once __DIR__ . '/../config/database.php';

// --- Security Check ---
// Ensure a user is logged in.
if (!isset($_SESSION['store_id'])) {
    http_response_code(403);
    // Create a placeholder image for "Access Denied"
    header('Content-Type: image/png');
    $im = imagecreatetruecolor(120, 20);
    $bg = imagecolorallocate($im, 255, 255, 255);
    $fg = imagecolorallocate($im, 220, 53, 69); // Red
    imagefill($im, 0, 0, $bg);
    imagestring($im, 2, 5, 2, 'Access Denied', $fg);
    imagepng($im);
    imagedestroy($im);
    exit();
}

// --- Input Validation ---
$doc_column = $_GET['type'] ?? '';
$store_id = $_SESSION['store_id'];

// Whitelist of allowed columns to prevent SQL injection or unauthorized data access.
$allowed_columns = [
    'logo_path', 'gst_state_code_doc', 'dl_no_doc', 'food_licence_doc', 
    'trade_license_doc', 'pharmacy_license_doc', 'item_image', 'profile_picture',
    'pan_doc', 'address_doc', 'id_proof_doc'
];
$table_to_query = 'stores';
$id_column = 'id';
$id_to_fetch = $store_id;

// Handle item images
if ($doc_column === 'item_image') {
    $table_to_query = 'items';
    $doc_column = 'item_image';
    $id_to_fetch = $_GET['id'] ?? null;
    if (!$id_to_fetch) {
        http_response_code(400);
        header('Content-Type: image/png');
        $im = imagecreatetruecolor(120, 20);
        $bg = imagecolorallocate($im, 255, 255, 255);
        $fg = imagecolorallocate($im, 255, 193, 7);
        imagefill($im, 0, 0, $bg);
        imagestring($im, 2, 5, 2, 'Invalid ID', $fg);
        imagepng($im);
        imagedestroy($im);
        exit();
    }
}
// Handle dealer profiles
else if ($doc_column === 'dealer_profile') {
    $table_to_query = 'dealers';
    $doc_column = 'profile_picture';
    $id_to_fetch = $_GET['id'] ?? null;
    if (!$id_to_fetch) {
        http_response_code(400);
        header('Content-Type: image/png');
        $im = imagecreatetruecolor(120, 20);
        $bg = imagecolorallocate($im, 255, 255, 255);
        $fg = imagecolorallocate($im, 255, 193, 7);
        imagefill($im, 0, 0, $bg);
        imagestring($im, 2, 5, 2, 'Invalid ID', $fg);
        imagepng($im);
        imagedestroy($im);
        exit();
    }
}
// NEW: Handle user documents
else if (in_array($doc_column, ['user_profile', 'user_pan_doc', 'user_address_doc', 'user_id_proof'])) {
    $table_to_query = 'store_users';
    $id_to_fetch = $_GET['id'] ?? null;
    $doc_map = [
        'user_profile' => 'profile_picture',
        'user_pan_doc' => 'pan_doc',
        'user_address_doc' => 'address_doc',
        'user_id_proof' => 'id_proof_doc'
    ];
    // Map the incoming 'type' to the actual database column name
    $doc_column = $doc_map[$doc_column];

    if (!$id_to_fetch) {
        http_response_code(400);
        header('Content-Type: image/png');
        $im = imagecreatetruecolor(120, 20);
        $bg = imagecolorallocate($im, 255, 255, 255);
        $fg = imagecolorallocate($im, 255, 193, 7);
        imagefill($im, 0, 0, $bg);
        imagestring($im, 2, 5, 2, 'Invalid ID', $fg);
        imagepng($im);
        imagedestroy($im);
        exit();
    }
}
else {
    // Default case for store documents
    $doc_column = $doc_column;
}


if (!in_array($doc_column, $allowed_columns)) {
    http_response_code(400);
    // Create a placeholder image for "Invalid Type"
    header('Content-Type: image/png');
    $im = imagecreatetruecolor(120, 20);
    $bg = imagecolorallocate($im, 255, 255, 255);
    $fg = imagecolorallocate($im, 255, 193, 7); // Yellow/Orange
    imagefill($im, 0, 0, $bg);
    imagestring($im, 2, 5, 2, 'Invalid Type', $fg);
    imagepng($im);
    imagedestroy($im);
    exit();
}

// --- Database Fetch ---
try {
    $stmt = $pdo->prepare("SELECT {$doc_column} FROM {$table_to_query} WHERE {$id_column} = ?");
    $stmt->execute([$id_to_fetch]);
    
    // Bind the BLOB data to a variable.
    $stmt->bindColumn(1, $doc_data, PDO::PARAM_LOB);
    $stmt->fetch(PDO::FETCH_BOUND);

    if ($doc_data) {
        // --- Determine MIME Type ---
        $content_type = 'application/octet-stream'; // Default content type.
        
        // Use the 'fileinfo' extension if available (preferred method).
        if (class_exists('finfo')) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $content_type = $finfo->buffer($doc_data);
        }

        // --- Output the Document ---
        
        // Clear any previously buffered output to prevent errors.
        if (ob_get_level()) {
            ob_end_clean();
        }
        
        // Send the correct headers.
        header("Content-Type: " . $content_type);
        header("Content-Length: " . strlen($doc_data));
        
        // Output the raw document data.
        echo $doc_data;
        exit();
    }
} catch (PDOException $e) {
    // Handle database errors.
    http_response_code(500);
    // Create a placeholder image for "DB Error"
    header('Content-Type: image/png');
    $im = imagecreatetruecolor(120, 20);
    $bg = imagecolorallocate($im, 255, 255, 255);
    $fg = imagecolorallocate($im, 220, 53, 69); // Red
    imagefill($im, 0, 0, $bg);
    imagestring($im, 2, 5, 2, 'DB Error', $fg);
    imagepng($im);
    imagedestroy($im);
    exit();
}

// --- Not Found ---
// If no data was found in the database for this store.
http_response_code(404);
// Create a placeholder image for "Not Found"
header('Content-Type: image/png');
$im = imagecreatetruecolor(120, 20);
$bg = imagecolorallocate($im, 255, 255, 255);
$fg = imagecolorallocate($im, 108, 117, 125); // Gray
imagefill($im, 0, 0, $bg);
imagestring($im, 2, 5, 2, 'Not Found', $fg);
imagepng($im);
imagedestroy($im);
exit();