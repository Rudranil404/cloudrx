<?php
// /cloudrx/store/store_image_display_promo.php (or adjust path)

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php'; // Adjust path to database.php

// Security Check: Ensure a Store User is logged in.
if (!isset($_SESSION['store_user_id'])) { // Changed from super_admin_id
    http_response_code(403);
    exit('Access Denied');
}

$message_id = $_GET['id'] ?? 0;

if (!$message_id) {
    http_response_code(400);
    exit('Message ID is required.');
}

try {
    $stmt = $pdo->prepare("SELECT image_data, image_mime_type FROM promotional_messages WHERE id = ?");
    $stmt->execute([$message_id]);
    $stmt->bindColumn(1, $image_data, PDO::PARAM_LOB); // Bind BLOB data
    $stmt->bindColumn(2, $image_mime_type); // Bind MIME type
    $stmt->fetch(PDO::FETCH_BOUND);

    if ($image_data) {
        // Fallback MIME type if not stored or detected
        if (empty($image_mime_type)) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $image_mime_type = $finfo->buffer($image_data);
        }

        header("Content-Type: " . $image_mime_type);
        echo $image_data;
        exit();
    }
} catch (PDOException $e) {
    http_response_code(500);
    error_log("Database error serving promotional image for store: " . $e->getMessage());
    exit('Database Error.');
}

http_response_code(404);
exit('Image not found.');
?>