<?php
// START DEBUGGING LINES - REMOVE THESE IN PRODUCTION
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
// END DEBUGGING LINES

// session_start();
require_once __DIR__ . '/../config/database.php';

// NEW: Function to check and deactivate stores
function check_and_deactivate_expired_stores() {
    global $pdo;
    $current_date = date('Y-m-d');
    try {
        // Find stores that are active but whose expiry_date has passed
        // MODIFICATION: Add 'exp_date' to the SELECT statement
        $stmt = $pdo->prepare("SELECT id, store_name, exp_date FROM stores WHERE status = 'Active' AND exp_date < ?");
        $stmt->execute([$current_date]);
        $expired_stores = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($expired_stores)) {
            $pdo->beginTransaction();
            $deactivated_count = 0;
            foreach ($expired_stores as $store) {
                // Deactivate the store
                $update_stmt = $pdo->prepare("UPDATE stores SET status = 'Inactive' WHERE id = ?");
                $update_stmt->execute([$store['id']]);

                // Log this action (optional, but good practice)
                // For now, we'll create a dashboard alert
                // Ensure $store['exp_date'] is available from the SELECT query
                $message_content = "Store '{$store['store_name']}' (ID: {$store['id']}) has been automatically deactivated because its subscription expired on " . date('d-M-Y', strtotime($store['exp_date'])) . ".";

                $insert_alert_stmt = $pdo->prepare("INSERT INTO superadmin_dashboard_alerts (message_content) VALUES (?)");
                $insert_alert_stmt->execute([$message_content]);

                $deactivated_count++;
            }
            $pdo->commit();
            if ($deactivated_count > 0) {
                set_flash_message("{$deactivated_count} store(s) automatically deactivated due to expiry and a dashboard alert has been created.", 'info');
            }
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Error in check_and_deactivate_expired_stores: " . $e->getMessage());
        set_flash_message("System error during automatic store deactivation: " . $e->getMessage(), 'danger');
    }
}
// NEW: Function to dismiss a dashboard alert
function handle_dismiss_dashboard_alert() {
    global $pdo;
    $alert_id = $_POST['alert_id'] ?? 0;
    $super_admin_id = $_SESSION['super_admin_id'] ?? null;

    if (!$alert_id || !isset($super_admin_id)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid request.']);
        exit();
    }

    try {
        $stmt = $pdo->prepare("UPDATE superadmin_dashboard_alerts SET is_dismissed = 1, dismissed_by_superadmin_id = ?, dismissed_at = NOW() WHERE id = ?");
        $stmt->execute([$super_admin_id, $alert_id]);
        if ($stmt->rowCount() > 0) {
            echo json_encode(['status' => 'success', 'message' => 'Alert dismissed.']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Alert not found or already dismissed.']);
        }
    } catch (PDOException $e) {
        error_log("Database error dismissing alert: " . $e->getMessage());
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()]);
    }
    exit();
}




// The main router for all actions from the frontend
$action = $_REQUEST['action'] ?? '';

switch ($action) {
    case 'login':
        handle_login();
        break;
    case 'logout':
        handle_logout();
        break;
    case 'create_store':
        handle_create_store();
        break;
    case 'update_store':
        handle_update_store(); // This is the only line you need. It calls the correct function.
        break;
        if (!isset($_POST['id'], $_POST['store_name'], $_POST['email'], $_POST['status'], $_POST['exp_date'])) {
            $_SESSION['error_message'] = "All fields are required.";
            header('Location: edit-store.php?id=' . $_POST['id']);
            exit();
        }
        
        $id = $_POST['id'];
        $store_name = $_POST['store_name'];
        $email = $_POST['email'];
        $status = $_POST['status'];
        $exp_date = $_POST['exp_date'];
        $password = $_POST['password'];
        $branch_limit = !empty($_POST['branch_limit']) ? (int)$_POST['branch_limit'] : null;

        try {
            if (!empty($password)) {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("UPDATE stores SET store_name = ?, email = ?, password = ?, status = ?, exp_date = ?, branch_limit = ? WHERE id = ?");
                $stmt->execute([$store_name, $email, $hashed_password, $status, $exp_date, $branch_limit, $id]);
            } else {
                $stmt = $pdo->prepare("UPDATE stores SET store_name = ?, email = ?, status = ?, exp_date = ?, branch_limit = ? WHERE id = ?");
                $stmt->execute([$store_name, $email, $status, $exp_date, $branch_limit, $id]);
            }
            
            $_SESSION['success_message'] = 'Store updated successfully!';
            header('Location: stores.php');
            exit();
        } catch (PDOException $e) {
            $_SESSION['error_message'] = 'Database error: ' . $e->getMessage();
            header('Location: edit-store.php?id=' . $id);
            exit();
        }
        break;
    case 'toggle_store_status':
        handle_toggle_store_status();
        break;
    case 'reset_store_password':
        handle_reset_store_password();
        break;
    case 'export_stores':
        handle_export_stores();
        break;
    case 'export_transactions':
        handle_export_transactions();
        break;
    case 'login_as_store':
        $_SESSION['store_id'] = $_GET['id'];
        // Redirect to the store's dashboard.
        // Assuming superadmin is in /superadmin and store is in /store_admin
        header('Location: ../store/dashboard.php'); // Corrected path to store_admin folder
        exit();
        break;
    case 'change_password':
        handle_change_password();
        break;
    case 'update_superadmin_profile': // Action to update super admin's profile
        handle_update_superadmin_profile();
        break;
    case 'approve_change_request':
        handle_approve_change_request();
        break;
    case 'reject_change_request':
        handle_reject_change_request();
        break;
    case 'add_promotional_message': // Add promotional message
        handle_add_promotional_message();
        break;
    case 'update_promotional_message': // Update promotional message
        handle_update_promotional_message();
        break;
    case 'toggle_promo_status': // Toggle promotional message status
        handle_toggle_promo_status();
        break;
    case 'delete_promo_message': // Delete promotional message
        handle_delete_promo_message();
        break;
    case 'upload_items': // Corrected case name for item upload
        handle_item_upload();
        break;
    case 'upload_dealers': // Corrected case name for dealer upload
        handle_dealer_upload();
        break;
    case 'bulk_update_items': // NEW: Case for bulk updating items
        handle_bulk_update_items();
        break;
    case 'add_category': // Added for item_master.php form submission
        handle_add_master('category');
        break;
    case 'add_type':     // Added for item_master.php form submission
        handle_add_master('type');
        break;
    case 'deactivate_category':
    case 'activate_category':
    case 'deactivate_type':
    case 'activate_type':
        $id = $_GET['id'] ?? 0; // The link uses the GET method
        handle_toggle_master_status($action, $id);
        break;
    case 'dismiss_dashboard_alert': // NEW: Action to dismiss dashboard alert
        handle_dismiss_dashboard_alert();
        break;
    default:
        // Optional: Redirect to a default page or show an error
        // header('Location: dashboard.php');
        // exit();
        break;
}

// Function to set flash messages for user feedback
function set_flash_message($message, $type) {
    $_SESSION['message'] = $message;
    $_SESSION['msg_type'] = $type;
}

// Handles user login for super admins
function handle_login() {
    global $pdo;
    $email = $_POST['email'];
    $password = $_POST['password'];
    $stmt = $pdo->prepare("SELECT * FROM super_admins WHERE email = ?");
    $stmt->execute([$email]);
    $admin = $stmt->fetch();
    if ($admin && password_verify($password, $admin['password'])) {
        $_SESSION['super_admin_id'] = $admin['id'];
        $_SESSION['super_admin_name'] = $admin['full_name'];
        header('Location: dashboard.php');
    } else {
        header('Location: ../index.php?error=Invalid Credentials');
    }
    exit();
}

// Handles user logout
function handle_logout() {
    session_destroy();
    header('Location: ../index.php');
    exit();
}

// Handles creation of a new store and populates it with default master data
function handle_create_store() {
    global $pdo;
    if ($_POST['password'] !== $_POST['confirm_password']) {
        set_flash_message('Passwords do not match.', 'danger');
        header('Location: stores.php');
        exit();
    }
    $hashed_password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    try {
        $pdo->beginTransaction();

        // 1. Insert the new store
        $sql = "INSERT INTO stores (store_name, address, country, phone_no, email, password, no_of_branch, exp_date, warning_1_date, warning_2_date)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            $_POST['store_name'], $_POST['address'], $_POST['country'], $_POST['phone_no'],
            $_POST['email'], $hashed_password, $_POST['no_of_branch'], $_POST['exp_date'],
            $_POST['warning_1_date'], $_POST['warning_2_date']
        ]);
        $new_store_id = $pdo->lastInsertId(); // Get the ID of the newly created store

        // 2. Update branch_cust_id
        $branch_cust_id = 'CIV-PHARMA-' . $new_store_id;
        $update_sql = "UPDATE stores SET branch_cust_id = ? WHERE id = ?";
        $update_stmt = $pdo->prepare($update_sql);
        $update_stmt->execute([$branch_cust_id, $new_store_id]);

        // 3. Insert default item categories for the new store
        $default_categories = [
            'General', 'Pain Relief', 'Antibiotics', 'Vitamins & Supplements',
            'Dermatology', 'Cold & Flu', 'Cardiac', 'Diabetic Care'
        ];
        $category_sql = "INSERT INTO item_categories (store_id, category_name, status) VALUES (?, ?, 'Active')";
        $category_stmt = $pdo->prepare($category_sql);
        foreach ($default_categories as $category_name) {
            $category_stmt->execute([$new_store_id, $category_name]);
        }

        // 4. Insert default item types for the new store
        $default_types = [
            'Tablet', 'Syrup', 'Capsule', 'Cream', 'Injection', 'Powder',
            'Drops', 'Ointment', 'Suspension'
        ];
        $type_sql = "INSERT INTO item_types (store_id, type_name, status) VALUES (?, ?, 'Active')";
        $type_stmt = $pdo->prepare($type_sql);
        foreach ($default_types as $type_name) {
            $type_stmt->execute([$new_store_id, $type_name]);
        }

        $pdo->commit();
        set_flash_message('Store created successfully with default categories and types!', 'success');
    } catch (Exception $e) {
        $pdo->rollBack();
        set_flash_message('Error creating store: ' . $e->getMessage(), 'danger');
    }
    header('Location: stores.php');
    exit();
}

// Handles updating an existing store's details
function handle_update_store() {
    global $pdo;
    $store_id = $_POST['store_id'];
    $sql_parts = [
        "store_name = ?", "email = ?", "address = ?", "country = ?",
        "phone_no = ?", "no_of_branch = ?", "exp_date = ?",
        "warning_1_date = ?", "warning_2_date = ?"
    ];
    $params = [
        $_POST['store_name'], $_POST['email'], $_POST['address'], $_POST['country'],
        $_POST['phone_no'], $_POST['no_of_branch'], $_POST['exp_date'],
        $_POST['warning_1_date'], $_POST['warning_2_date']
    ];
    if (!empty($_POST['password'])) {
        if (strlen($_POST['password']) < 8) {
            set_flash_message('New password must be at least 8 characters long.', 'danger');
            header("Location: edit-store.php?id={$store_id}");
            exit();
        }
        $hashed_password = password_hash($_POST['password'], PASSWORD_DEFAULT);
        $sql_parts[] = "password = ?";
        $params[] = $hashed_password;
    }
    $sql = "UPDATE stores SET " . implode(", ", $sql_parts) . " WHERE id = ?";
    $params[] = $store_id;
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        set_flash_message('Store details updated successfully!', 'success');
    } catch (Exception $e) {
        set_flash_message('Error updating store: ' . $e->getMessage(), 'danger');
        header("Location: edit-store.php?id={$store_id}");
        exit();
    }
    header('Location: stores.php');
    exit();
}

// Handles toggling a store's active/inactive status
function handle_toggle_store_status() {
    global $pdo;
    $id = $_GET['id'];
    $stmt = $pdo->prepare("SELECT status FROM stores WHERE id = ?");
    $stmt->execute([$id]);
    $current_status = $stmt->fetchColumn();
    $new_status = ($current_status == 'Active') ? 'Inactive' : 'Active';
    $update_stmt = $pdo->prepare("UPDATE stores SET status = ? WHERE id = ?");
    $update_stmt->execute([$new_status, $id]);
    set_flash_message('Store status updated successfully.', 'success');
    header('Location: stores.php');
    exit();
}

// Handles resetting a store's password
function handle_reset_store_password() {
    global $pdo;
    $store_id = $_POST['store_id'];
    $new_password = $_POST['new_password'];
    if (empty($new_password) || strlen($new_password) < 8) {
        set_flash_message('Password must be at least 8 characters long.', 'danger');
        header('Location: stores.php');
        exit();
    }
    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
    try {
        $sql = "UPDATE stores SET password = ? WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$hashed_password, $store_id]);
        set_flash_message('Password has been reset successfully!', 'success');
    } catch (Exception $e) {
        set_flash_message('Error resetting password: ' . $e->getMessage(), 'danger');
    }
    header('Location: stores.php');
    exit();
}

// Handles exporting store data to CSV
function handle_export_stores() {
    global $pdo;
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=stores_export_' . date('Y-m-d') . '.csv');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Cust ID', 'Store Name', 'Address', 'Country', 'Phone', 'Email', 'Branches', 'Expiry Date', 'Warning 1 Date', 'Warning 2 Date', 'Status']);
    $stmt = $pdo->query("SELECT branch_cust_id, store_name, address, country, phone_no, email, no_of_branch, exp_date, warning_1_date, warning_2_date, status FROM stores ORDER BY id ASC");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        fputcsv($output, $row);
    }
    fclose($output);
    exit();
}

// Handles adding new categories or types for items
function handle_add_master($type) {
    global $pdo;
    $redirect_page = 'item_master.php';
    // MODIFICATION START: Get store_ids as an array
    $store_ids = $_POST['store_ids'] ?? [];
    // MODIFICATION END
    $name = $_POST[$type . '_name'];
    $table_name = ($type === 'category') ? 'item_categories' : 'item_types';
    $column_name = $type . '_name';

    // MODIFICATION START: Validate if any store is selected
    if (empty($store_ids)) {
        set_flash_message('Please select at least one store.', 'danger');
        header("Location: $redirect_page");
        exit();
    }
    // MODIFICATION END

    try {
        $pdo->beginTransaction(); // Start transaction for multiple inserts

        foreach ($store_ids as $store_id) { // Loop through each selected store ID
            $sql = "INSERT INTO $table_name (store_id, $column_name) VALUES (?, ?)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$store_id, $name]);
        }

        $pdo->commit(); // Commit transaction if all inserts are successful
        set_flash_message(ucfirst($type) . ' added successfully for selected stores!', 'success');
    } catch (Exception $e) {
        $pdo->rollBack(); // Rollback on error
        // Check for duplicate entry error specifically
        if ($e->getCode() == 23000 && strpos($e->getMessage(), 'Duplicate entry') !== false) {
             set_flash_message(ucfirst($type) . ' "' . htmlspecialchars($name) . '" already exists for one or more selected stores.', 'warning');
        } else {
            set_flash_message('Error adding ' . $type . ': ' . $e->getMessage(), 'danger');
        }
    }
    header("Location: $redirect_page");
    exit();
}

// Handles exporting transaction data to CSV
function handle_export_transactions() {
    global $pdo;
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=transactions_export_' . date('Y-m-d') . '.csv');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Store Name', 'Amount', 'Transaction Date']);
    
    // MODIFIED: Corrected SQL to query sales_invoices instead of transactions
    $sql = "SELECT s.store_name, si.grand_total, si.invoice_date
            FROM sales_invoices si
            JOIN stores s ON si.store_id = s.id";
    
    $params = [];
    $conditions = [];

    if (!empty($_GET['store_id'])) {
        $conditions[] = "si.store_id = ?";
        $params[] = $_GET['store_id'];
    }
    if (!empty($_GET['start_date'])) {
        $conditions[] = "si.invoice_date >= ?";
        $params[] = $_GET['start_date'] . ' 00:00:00';
    }
    if (!empty($_GET['end_date'])) {
        $conditions[] = "si.invoice_date <= ?";
        $params[] = $_GET['end_date'] . ' 23:59:59';
    }
    if (count($conditions) > 0) {
        $sql .= " WHERE " . implode(' AND ', $conditions);
    }
    $sql .= " ORDER BY si.invoice_date DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        // Format the row for CSV
        $csv_row = [
            $row['store_name'],
            number_format($row['grand_total'], 2, '.', ''), // Use grand_total
            $row['invoice_date'] // Use invoice_date
        ];
        fputcsv($output, $csv_row);
    }
    fclose($output);
    exit();
}

// Handles changing the super admin's own password
function handle_change_password() {
    global $pdo;
    if (!isset($_SESSION['super_admin_id'])) {
        header('Location: ../index.php');
        exit();
    }
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_new_password = $_POST['confirm_new_password'];
    $admin_id = $_SESSION['super_admin_id'];
    if ($new_password !== $confirm_new_password) {
        set_flash_message('New passwords do not match.', 'danger');
        header('Location: change-password.php');
        exit();
    }
    if (strlen($new_password) < 8) {
        set_flash_message('New password must be at least 8 characters long.', 'danger');
        header('Location: change-password.php');
        exit();
    }
    $stmt = $pdo->prepare("SELECT password FROM super_admins WHERE id = ?");
    $stmt->execute([$admin_id]);
    $admin = $stmt->fetch();
    if (!$admin || !password_verify($current_password, $admin['password'])) {
        set_flash_message('Your current password is incorrect.', 'danger');
        header('Location: change-password.php');
        exit();
    }
    $new_hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
    $update_stmt = $pdo->prepare("UPDATE super_admins SET password = ? WHERE id = ?");
    $update_stmt->execute([$new_hashed_password, $admin_id]);
    set_flash_message('Password updated successfully!', 'success');
    header('Location: change-password.php');
    exit();
}

// Handles updating the super admin's profile (name, email)
function handle_update_superadmin_profile() {
    global $pdo;
    $redirect_page = 'edit-superadmin.php'; // Redirect back to the edit page

    if (!isset($_SESSION['super_admin_id'])) {
        set_flash_message('You are not authorized to perform this action.', 'danger');
        header('Location: ../index.php');
        exit();
    }

    $super_admin_id = $_POST['super_admin_id'] ?? null;
    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $current_password = $_POST['current_password'] ?? ''; // Get the password

    // Basic validation
    if (empty($super_admin_id) || $super_admin_id != $_SESSION['super_admin_id']) {
        set_flash_message('Invalid request.', 'danger');
        header("Location: $redirect_page");
        exit();
    }
    if (empty($full_name) || empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        set_flash_message('Full Name and a valid Email Address are required.', 'danger');
        header("Location: $redirect_page");
        exit();
    }
    if (empty($current_password)) {
        set_flash_message('You must enter your current password to save changes.', 'danger');
        header("Location: $redirect_page");
        exit();
    }

    try {
        // Step 1: Verify the current password
        $stmt_get_admin = $pdo->prepare("SELECT password FROM super_admins WHERE id = ?");
        $stmt_get_admin->execute([$super_admin_id]);
        $admin = $stmt_get_admin->fetch(PDO::FETCH_ASSOC);

        if (!$admin || !password_verify($current_password, $admin['password'])) {
            set_flash_message('The password you entered is incorrect.', 'danger');
            header("Location: $redirect_page");
            exit();
        }

        // Step 2: Check if email already exists for another admin (excluding current admin)
        $stmt_check_email = $pdo->prepare("SELECT id FROM super_admins WHERE email = ? AND id != ?");
        $stmt_check_email->execute([$email, $super_admin_id]);
        if ($stmt_check_email->fetch()) {
            set_flash_message('This email address is already in use by another super admin.', 'danger');
            header("Location: $redirect_page");
            exit();
        }

        // Step 3: If password is correct, update the profile
        $sql = "UPDATE super_admins SET full_name = ?, email = ? WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$full_name, $email, $super_admin_id]);

        // Update session name if name was changed
        $_SESSION['super_admin_name'] = $full_name;

        // Redirect for automatic logout
        header("Location: $redirect_page?update=success");
        exit();

    } catch (Exception $e) {
        set_flash_message('Error updating profile: ' . $e->getMessage(), 'danger');
    }

    header("Location: $redirect_page");
    exit();
}

// Handles approving a store change request
function handle_approve_change_request() {
    global $pdo;
    $request_id = $_POST['request_id'] ?? 0;
    $store_id = $_POST['store_id'] ?? 0;
    $field_name = $_POST['field_name'] ?? '';
    $new_value = $_POST['new_value'] ?? '';
    $super_admin_id = $_SESSION['super_admin_id'] ?? null; // Get the ID of the super admin

    if (!$request_id || !$store_id || empty($field_name)) {
        set_flash_message('Invalid approval request.', 'danger');
        header('Location: change_requests.php');
        exit();
    }

    try {
        $pdo->beginTransaction();

        // Update the store setting
        $stmt_update_store = $pdo->prepare("UPDATE stores SET {$field_name} = ? WHERE id = ?");
        $stmt_update_store->execute([$new_value, $store_id]);

        // Mark the request as approved and record who processed it
        $stmt_update_request = $pdo->prepare("UPDATE change_requests SET status = 'Approved', processed_by_superadmin_id = ?, processed_at = NOW() WHERE id = ?");
        $stmt_update_request->execute([$super_admin_id, $request_id]); // Use $super_admin_id here

        $pdo->commit();
        set_flash_message('Change request approved and store setting updated successfully!', 'success');
    } catch (PDOException $e) {
        $pdo->rollBack();
        set_flash_message('Error approving request: ' . $e->getMessage(), 'danger');
    }
    header('Location: change_requests.php');
    exit();
}

// Handles rejecting a store change request
function handle_reject_change_request() {
    global $pdo;
    $request_id = $_POST['request_id'] ?? 0;
    $super_admin_id = $_SESSION['super_admin_id'] ?? null; // Get the ID of the super admin

    if (!$request_id) {
        set_flash_message('Invalid rejection request.', 'danger');
        header('Location: promotional_messages.php');
        exit();
    }

    try {
        // Mark the request as rejected and record who processed it
        $stmt = $pdo->prepare("UPDATE change_requests SET status = 'Rejected', processed_by_superadmin_id = ?, processed_at = NOW() WHERE id = ?");
        $stmt->execute([$super_admin_id, $request_id]); // Use $super_admin_id here
        set_flash_message('Change request rejected successfully.', 'success');
    } catch (PDOException $e) {
        set_flash_message('Error rejecting request: ' . $e->getMessage(), 'danger');
    }
    header('Location: change_requests.php');
    exit();
}

// Handles adding a new promotional message
function handle_add_promotional_message() {
    global $pdo;

    $title = trim($_POST['title'] ?? '');
    $content = trim($_POST['content'] ?? '');
    $start_date = $_POST['start_date'] ?? '';
    $end_date = $_POST['end_date'] ?? '';
    $target_type = $_POST['target_type'] ?? '';
    $message_type = $_POST['message_type'] ?? 'Advertisement';
    $background_color = $_POST['background_color'] ?? '#003892';
    $target_ids = '';

    if (in_array($target_type, ['specific_stores', 'specific_users'])) {
        $target_ids = implode(',', array_map('intval', $_POST['target_ids'] ?? []));
    }

    if (empty($title) || empty($content) || empty($start_date) || empty($end_date) || empty($target_type)) {
        set_flash_message('All required fields must be filled for the promotional message.', 'danger');
        header('Location: promotional_messages.php');
        exit();
    }

    $image_data = null;
    $image_mime_type = null;

    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $image_data = file_get_contents($_FILES['image']['tmp_name']);
        $image_mime_type = mime_content_type($_FILES['image']['tmp_name']);
    }

    try {
        $stmt = $pdo->prepare("INSERT INTO promotional_messages (title, content, image_data, image_mime_type, start_date, end_date, target_type, target_ids, message_type, background_color, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active')");
        $stmt->execute([$title, $content, $image_data, $image_mime_type, $start_date, $end_date, $target_type, $target_ids, $message_type, $background_color]);
        set_flash_message('Promotional message added successfully!', 'success');
    } catch (PDOException $e) {
        set_flash_message('Error adding promotional message: ' . $e->getMessage(), 'danger');
    }
    header('Location: promotional_messages.php');
    exit();
}

// Handles updating an existing promotional message
function handle_update_promotional_message() {
    global $pdo;

    $id = $_POST['id'] ?? 0;
    $title = trim($_POST['title'] ?? '');
    $content = trim($_POST['content'] ?? '');
    $start_date = $_POST['start_date'] ?? '';
    $end_date = $_POST['end_date'] ?? '';
    $target_type = $_POST['target_type'] ?? '';
    $message_type = $_POST['message_type'] ?? 'Advertisement';
    $background_color = $_POST['background_color'] ?? '#003892';
    $target_ids = '';
    $status = $_POST['status'] ?? 'Draft';

    if (in_array($target_type, ['specific_stores', 'specific_users'])) {
        $target_ids = implode(',', array_map('intval', $_POST['target_ids'] ?? []));
    }

    if (empty($id) || empty($title) || empty($content) || empty($start_date) || empty($end_date) || empty($target_type)) {
        set_flash_message('All required fields must be filled for the promotional message.', 'danger');
        header('Location: promotional_messages.php?edit_id=' . $id);
        exit();
    }

    $sql = "UPDATE promotional_messages SET title = ?, content = ?, start_date = ?, end_date = ?, target_type = ?, target_ids = ?, message_type = ?, background_color = ?, status = ?";
    $params = [$title, $content, $start_date, $end_date, $target_type, $target_ids, $message_type, $background_color, $status];

    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $image_data = file_get_contents($_FILES['image']['tmp_name']);
        $image_mime_type = mime_content_type($_FILES['image']['tmp_name']);
        $sql .= ", image_data = ?, image_mime_type = ?";
        $params[] = $image_data;
        $params[] = $image_mime_type;
    } elseif (isset($_POST['remove_image']) && $_POST['remove_image'] === '1') {
        $sql .= ", image_data = NULL, image_mime_type = NULL";
    }

    $sql .= " WHERE id = ?";
    $params[] = $id;

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        set_flash_message('Promotional message updated successfully!', 'success');
    } catch (PDOException $e) {
        set_flash_message('Error updating promotional message: ' . $e->getMessage(), 'danger');
    }
    header('Location: promotional_messages.php');
    exit();
}

// Handles toggling promotional message status
function handle_toggle_promo_status() {
    global $pdo;
    $id = $_GET['id'] ?? 0;

    if (!$id) {
        set_flash_message('Invalid request: Missing ID.', 'danger');
        header('Location: promotional_messages.php');
        exit();
    }

    try {
        $stmt = $pdo->prepare("SELECT status FROM promotional_messages WHERE id = ?");
        $stmt->execute([$id]);
        $current_status = $stmt->fetchColumn();

        if ($current_status) {
            $new_status = ($current_status === 'Active') ? 'Inactive' : 'Active';
            $update_stmt = $pdo->prepare("UPDATE promotional_messages SET status = ? WHERE id = ?");
            $update_stmt->execute([$new_status, $id]);
            set_flash_message('Promotional message status updated to ' . $new_status . '.', 'success');
        } else {
            set_flash_message('Error: Message not found.', 'danger');
        }

    } catch (PDOException $e) {
        set_flash_message('Error updating status: ' . $e->getMessage(), 'danger');
    }

    header('Location: promotional_messages.php');
    exit();
}

// Handles deleting a promotional message
function handle_delete_promo_message() {
    global $pdo;
    $id = $_GET['id'] ?? 0;

    if (!$id) {
        set_flash_message('Invalid request.', 'danger');
        header('Location: promotional_messages.php');
        exit();
    }

    try {
        $stmt = $pdo->prepare("DELETE FROM promotional_messages WHERE id = ?");
        $stmt->execute([$id]);
        set_flash_message('Promotional message deleted successfully.', 'success');
    } catch (PDOException $e) {
        set_flash_message('Error deleting promotional message: ' . $e->getMessage(), 'danger');
    }
    header('Location: promotional_messages.php');
    exit();
}

// Handles bulk uploading of new items
// function handle_item_upload() {
//     global $pdo;
//     $redirect_page = 'item_migration.php';
//     $store_id = $_POST['store_id'] ?? '';
//     $_SESSION['upload_store_id'] = $store_id;

//     if (empty($store_id)) {
//         set_flash_message('Please select a store before uploading.', 'danger');
//         header("Location: $redirect_page");
//         exit();
//     }
//     if (!isset($_FILES['items_file']) || $_FILES['items_file']['error'] !== UPLOAD_ERR_OK) {
//         set_flash_message('File upload error. Please try again.', 'danger');
//         header("Location: $redirect_page");
//         exit();
//     }

//     $file_path = $_FILES['items_file']['tmp_name'];
//     $file_extension = pathinfo($_FILES['items_file']['name'], PATHINFO_EXTENSION);
//     if (strtolower($file_extension) !== 'csv') {
//         set_flash_message('Invalid file type. Only .csv files are allowed.', 'danger');
//         header("Location: $redirect_page");
//         exit();
//     }

//     $categories = [];
//     $stmt = $pdo->prepare("SELECT id, category_name FROM item_categories WHERE store_id = ?");
//     $stmt->execute([$store_id]);
//     while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
//         $categories[strtolower($row['category_name'])] = $row['id'];
//     }

//     $types = [];
//     $stmt = $pdo->prepare("SELECT id, type_name FROM item_types WHERE store_id = ?");
//     $stmt->execute([$store_id]);
//     while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
//         $types[strtolower($row['type_name'])] = $row['id'];
//     }

//     $errors = [];
//     $data_to_insert = [];

//     try {
//         $pdo->beginTransaction();

//         $file_handle = fopen($file_path, 'r');
//         if (!$file_handle) {
//             throw new Exception("Failed to open the uploaded file.");
//         }

//         $header = fgetcsv($file_handle);
//         $row_number = 1;

//         while (($row = fgetcsv($file_handle)) !== FALSE) {
//             $row_number++;
//             $item_data = array_combine($header, $row);

//             if (empty($item_data['item_name'])) $errors[] = "Row $row_number: item_name is required.";
//             if (!isset($item_data['price']) || $item_data['price'] === '') $errors[] = "Row $row_number: price is required.";
//             if (isset($item_data['price']) && !is_numeric($item_data['price'])) $errors[] = "Row $row_number: price must be a number.";
//             if (!isset($item_data['stock_quantity']) || $item_data['stock_quantity'] === '' || !is_numeric($item_data['stock_quantity'])) $errors[] = "Row $row_number: stock_quantity is required and must be a number.";


//             $category_name = trim($item_data['category']);
//             $category_id = null;
//             if (!empty($category_name)) {
//                 $lower_category_name = strtolower($category_name);
//                 if (isset($categories[$lower_category_name])) {
//                     $category_id = $categories[$lower_category_name];
//                 } else {
//                     // Create new category if it doesn't exist
//                     $cat_sql = "INSERT INTO item_categories (store_id, category_name, status) VALUES (?, ?, 'Active')";
//                     $cat_stmt = $pdo->prepare($cat_sql);
//                     $cat_stmt->execute([$store_id, $category_name]);
//                     $category_id = $pdo->lastInsertId();
//                     $categories[$lower_category_name] = $category_id; // Add to cache
//                 }
//             } else {
//                 $errors[] = "Row $row_number: category is required.";
//             }

//             $type_name = trim($item_data['type']);
//             $type_id = null;
//             if (!empty($type_name)) {
//                 $lower_type_name = strtolower($type_name);
//                 if (isset($types[$lower_type_name])) {
//                     $type_id = $types[$lower_type_name];
//                 } else {
//                     // Create new type if it doesn't exist
//                     $type_sql = "INSERT INTO item_types (store_id, type_name, status) VALUES (?, ?, 'Active')";
//                     $type_stmt = $pdo->prepare($type_sql);
//                     $type_stmt->execute([$store_id, $type_name]);
//                     $type_id = $pdo->lastInsertId();
//                     $types[$lower_type_name] = $type_id; // Add to cache
//                 }
//             } else {
//                 $errors[] = "Row $row_number: type is required.";
//             }

//             if (empty($errors)) {
//                 $data_to_insert[] = [
//                     'store_id' => $store_id,
//                     'item_name' => trim($item_data['item_name']),
//                     'generic_name' => trim($item_data['generic_name'] ?? ''),
//                     'strength' => trim($item_data['strength'] ?? ''),
//                     'barcode' => trim($item_data['barcode'] ?? ''),
//                     'shelf_location' => trim($item_data['shelf_location'] ?? ''),
//                     'category_id' => $category_id,
//                     'type_id' => $type_id,
//                     'leaf_id' => (!empty($item_data['leaf_id']) ? intval($item_data['leaf_id']) : null),
//                     'pack_id' => (!empty($item_data['pack_id']) ? intval($item_data['pack_id']) : null),
//                     'primary_dealer_id' => (!empty($item_data['primary_dealer_id']) ? intval($item_data['primary_dealer_id']) : null),
//                     'hsn_code' => trim($item_data['hsn_code'] ?? ''),
//                     'sku' => trim($item_data['sku'] ?? ''),
//                     'price' => floatval($item_data['price']),
//                     'gst_percentage' => floatval($item_data['gst_percentage'] ?? 0),
//                     'stock_quantity' => intval($item_data['stock_quantity']),
//                     'item_image' => null, // Cannot upload image via CSV, setting to NULL
//                     'restriction_alert' => trim($item_data['restriction_alert'] ?? '')
//                 ];
//             }
//         }
//         fclose($file_handle);

//         if (!empty($errors)) {
//             throw new Exception("Validation failed.");
//         }

//         if (empty($data_to_insert)) {
//              set_flash_message('The uploaded file is empty or contains no valid data.', 'warning');
//         } else {
//             $sql = "INSERT INTO items (
//                         store_id, item_name, generic_name, strength, barcode, shelf_location,
//                         category_id, type_id, leaf_id, pack_id, primary_dealer_id,
//                         hsn_code, sku, price, gst_percentage, stock_quantity, item_image,
//                         restriction_alert, status
//                     ) VALUES (
//                         ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active'
//                     )";
//             $stmt = $pdo->prepare($sql);

//             foreach ($data_to_insert as $item) {
//                 $stmt->execute([
//                     $item['store_id'], $item['item_name'], $item['generic_name'],
//                     $item['strength'], $item['barcode'], $item['shelf_location'],
//                     $item['category_id'], $item['type_id'], $item['leaf_id'],
//                     $item['pack_id'], $item['primary_dealer_id'], $item['hsn_code'],
//                     $item['sku'], $item['price'], $item['gst_percentage'],
//                     $item['stock_quantity'], $item['item_image'], $item['restriction_alert']
//                 ]);
//             }
//             set_flash_message(count($data_to_insert) . ' items uploaded successfully! New categories/types were added where necessary.', 'success');
//         }

//         $pdo->commit();
//         unset($_SESSION['upload_store_id']);

//     } catch (Exception $e) {
//         $pdo->rollBack();

//         if ($e->getMessage() === "Validation failed.") {
//             $_SESSION['upload_errors'] = $errors;
//             set_flash_message('Upload failed. Please fix the errors listed below.', 'danger');
//         } else {
//             set_flash_message('A database error occurred: ' . $e->getMessage(), 'danger');
//         }
//     }

//     header("Location: $redirect_page");
//     exit();
// }

// Handles bulk uploading of new dealers
function handle_dealer_upload() {
    global $pdo;
    $redirect_page = 'dealer_migration.php';

    $_SESSION['upload_store_id'] = $_POST['store_id'] ?? '';

    if (empty($_POST['store_id'])) {
        set_flash_message('Please select a store before uploading.', 'danger');
        header("Location: $redirect_page");
        exit();
    }
    if (!isset($_FILES['dealers_file']) || $_FILES['dealers_file']['error'] !== UPLOAD_ERR_OK) {
        set_flash_message('File upload error. Please try again.', 'danger');
        header("Location: $redirect_page");
        exit();
    }

    $file_path = $_FILES['dealers_file']['tmp_name'];
    $file_extension = pathinfo($_FILES['dealers_file']['name'], PATHINFO_EXTENSION);

    if (strtolower($file_extension) !== 'csv') {
        set_flash_message('Invalid file type. Only .csv files are allowed.', 'danger');
        header("Location: $redirect_page");
        exit();
    }

    $file_handle = fopen($file_path, 'r');
    if (!$file_handle) {
        set_flash_message('Failed to open the uploaded file.', 'danger');
        header("Location: $redirect_page");
        exit();
    }

    $errors = [];
    $data_to_insert = [];
    $header = fgetcsv($file_handle);
    $row_number = 1;

    while (($row = fgetcsv($file_handle)) !== FALSE) {
        $row_number++;
        $dealer_data = array_combine($header, $row);

        if (empty($dealer_data['dealer_name'])) $errors[] = "Row $row_number: Dealer Name cannot be empty.";
        if (empty($dealer_data['email']) || !filter_var($dealer_data['email'], FILTER_VALIDATE_EMAIL)) $errors[] = "Row $row_number: A valid Email is required.";
        if (empty($dealer_data['phone'])) $errors[] = "Row $row_number: Phone number cannot be empty.";

        if (empty($errors)) {
            $data_to_insert[] = [
                'store_id' => $_POST['store_id'],
                'dealer_name' => trim($dealer_data['dealer_name']),
                'company_name' => trim($dealer_data['company_name'] ?? ''),
                'address' => trim($dealer_data['address'] ?? ''),
                'contact_person' => trim($dealer_data['contact_person'] ?? ''),
                'phone' => trim($dealer_data['phone']),
                'email' => trim($dealer_data['email']),
                'gst_no' => trim($dealer_data['gst_no'] ?? ''),
                'dl_no' => trim($dealer_data['dl_no'] ?? ''),
                'food_licence_no' => trim($dealer_data['food_licence_no'] ?? ''),
                'account_holder_name' => trim($dealer_data['account_holder_name'] ?? ''),
                'bank_name' => trim($dealer_data['bank_name'] ?? ''),
                'account_no' => trim($dealer_data['account_no'] ?? ''),
                'bank_branch' => trim($dealer_data['bank_branch'] ?? ''),
                'ifsc_code' => trim($dealer_data['ifsc_code'] ?? '')
            ];
        }
    }
    fclose($file_handle);

    if (!empty($errors)) {
        $_SESSION['upload_errors'] = $errors;
        set_flash_message('Upload failed. Please fix the errors listed below.', 'danger');
    } else {
        try {
            $pdo->beginTransaction();

            $sql = "INSERT INTO dealers (
                        store_id, dealer_name, company_name, address, contact_person, phone, email,
                        gst_no, dl_no, food_licence_no, account_holder_name, bank_name, account_no,
                        bank_branch, ifsc_code, status
                    ) VALUES (
                        ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active'
                    )";
            $stmt = $pdo->prepare($sql);

            foreach ($data_to_insert as $dealer) {
                $stmt->execute([
                    $dealer['store_id'], $dealer['dealer_name'], $dealer['company_name'],
                    $dealer['address'], $dealer['contact_person'], $dealer['phone'], $dealer['email'],
                    $dealer['gst_no'],
                    $dealer['dl_no'], $dealer['food_licence_no'],
                    $dealer['account_holder_name'], $dealer['bank_name'], $dealer['account_no'],
                    $dealer['bank_branch'], $dealer['ifsc_code']
                ]);
            }

            $pdo->commit();
            set_flash_message(count($data_to_insert) . ' dealers uploaded successfully!', 'success');
            unset($_SESSION['upload_store_id']);
        } catch (Exception $e) {
            $pdo->rollBack();
            if ($e->errorInfo[1] == 1062) {
                 set_flash_message('Upload failed: One or more dealers with the same email or phone already exist for this store.', 'danger');
            } else {
                 set_flash_message('Database error: ' . $e->getMessage(), 'danger');
            }
        }
    }

    header("Location: $redirect_page");
    exit();
}

// NEW: Handles bulk updating of existing items
function handle_bulk_update_items() {
    global $pdo;
    $redirect_page = 'item_migration.php'; // You might want a dedicated bulk update page later
    $store_id = $_POST['store_id'] ?? '';
    $_SESSION['upload_store_id'] = $store_id; // Keep sticky store selection

    // Basic Validation
    if (empty($store_id)) {
        set_flash_message('Please select a store before uploading.', 'danger');
        header("Location: $redirect_page");
        exit();
    }
    if (!isset($_FILES['items_file']) || $_FILES['items_file']['error'] !== UPLOAD_ERR_OK) {
        set_flash_message('File upload error. Please try again.', 'danger');
        header("Location: $redirect_page");
        exit();
    }

    $file_path = $_FILES['items_file']['tmp_name'];
    $file_extension = pathinfo($_FILES['items_file']['name'], PATHINFO_EXTENSION);
    if (strtolower($file_extension) !== 'csv') {
        set_flash_message('Invalid file type. Only .csv files are allowed.', 'danger');
        header("Location: $redirect_page");
        exit();
    }

    $categories = []; // Cache categories for lookup
    $stmt = $pdo->prepare("SELECT id, category_name FROM item_categories WHERE store_id = ?");
    $stmt->execute([$store_id]);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $categories[strtolower($row['category_name'])] = $row['id'];
    }

    $types = []; // Cache types for lookup
    $stmt = $pdo->prepare("SELECT id, type_name FROM item_types WHERE store_id = ?");
    $stmt->execute([$store_id]);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $types[strtolower($row['type_name'])] = $row['id'];
    }

    $errors = [];
    $updated_count = 0;

    try {
        $pdo->beginTransaction();

        $file_handle = fopen($file_path, 'r');
        if (!$file_handle) {
            throw new Exception("Failed to open the uploaded file.");
        }

        $header = fgetcsv($file_handle);
        $row_number = 1;

        // Ensure 'item_id' column exists
        if (!in_array('item_id', $header)) {
            $errors[] = "CSV header must contain 'item_id' column for bulk update.";
            throw new Exception("Validation failed.");
        }

        while (($row = fgetcsv($file_handle)) !== FALSE) {
            $row_number++;
            $item_data = array_combine($header, $row);

            $item_id = $item_data['item_id'] ?? null;

            if (empty($item_id) || !is_numeric($item_id)) {
                $errors[] = "Row $row_number: 'item_id' is required and must be a valid number.";
                continue; // Skip to next row if item_id is invalid
            }

            // Start building the UPDATE query dynamically
            $sql_parts = [];
            $params = [];

            // Define updateable fields and their handling
            $updateable_fields = [
                'item_name' => 'string',
                'generic_name' => 'string',
                'strength' => 'string',
                'barcode' => 'string',
                'shelf_location' => 'string',
                'hsn_code' => 'string',
                'sku' => 'string',
                'price' => 'float',
                'gst_percentage' => 'float',
                'stock_quantity' => 'int',
                'restriction_alert' => 'string',
                'status' => 'string', // 'Active' or 'Inactive'
                'leaf_id' => 'int_null', // int or null
                'pack_id' => 'int_null', // int or null
                'primary_dealer_id' => 'int_null', // int or null
                'category' => 'category', // Special handling for category name to ID
                'type' => 'type' // Special handling for type name to ID
            ];

            foreach ($updateable_fields as $field_name_csv => $type_or_special_handling) {
                // Check if the column exists in the uploaded CSV AND is not empty
                if (isset($item_data[$field_name_csv]) && $item_data[$field_name_csv] !== '') {
                    $value = trim($item_data[$field_name_csv]);

                    switch ($type_or_special_handling) {
                        case 'string':
                            $sql_parts[] = "{$field_name_csv} = ?";
                            $params[] = $value;
                            break;
                        case 'float':
                            if (!is_numeric($value)) {
                                $errors[] = "Row $row_number: '{$field_name_csv}' must be a number.";
                                continue 2; // Skip to next row, exit switch and foreach
                            }
                            $sql_parts[] = "{$field_name_csv} = ?";
                            $params[] = floatval($value);
                            break;
                        case 'int':
                            if (!is_numeric($value)) {
                                $errors[] = "Row $row_number: '{$field_name_csv}' must be an integer.";
                                continue 2;
                            }
                            $sql_parts[] = "{$field_name_csv} = ?";
                            $params[] = intval($value);
                            break;
                        case 'int_null': // For nullable integer foreign keys
                             if (!is_numeric($value)) {
                                $errors[] = "Row $row_number: '{$field_name_csv}' must be a number or left blank.";
                                continue 2;
                            }
                            $sql_parts[] = "{$field_name_csv} = ?";
                            $params[] = intval($value); // This will convert valid numbers, or 0 if string like "N/A"
                            break;
                        case 'category':
                            $lower_name = strtolower($value);
                            if (isset($categories[$lower_name])) {
                                $sql_parts[] = "category_id = ?";
                                $params[] = $categories[$lower_name];
                            } else {
                                $errors[] = "Row $row_number: Category '{$value}' not found for this store. Please add it first.";
                                continue 2;
                            }
                            break;
                        case 'type':
                            $lower_name = strtolower($value);
                            if (isset($types[$lower_name])) {
                                $sql_parts[] = "type_id = ?";
                                $params[] = $types[$lower_name];
                            } else {
                                $errors[] = "Row $row_number: Type '{$value}' not found for this store. Please add it first.";
                                continue 2;
                            }
                            break;
                    }
                } elseif (isset($item_data[$field_name_csv]) && $item_data[$field_name_csv] === '') {
                    // Explicitly handle blank fields for nullable foreign keys
                    if (in_array($type_or_special_handling, ['int_null'])) {
                        $sql_parts[] = "{$field_name_csv} = NULL";
                    }
                    // Other fields left blank are simply skipped (not updated)
                }
            }

            // If no fields to update for this row, skip it
            if (empty($sql_parts)) {
                $errors[] = "Row $row_number: No valid fields provided for update or item_id is missing/invalid.";
                continue;
            }

            $update_sql = "UPDATE items SET " . implode(", ", $sql_parts) . " WHERE id = ? AND store_id = ?";
            $params[] = $item_id;
            $params[] = $store_id;

            $stmt_update = $pdo->prepare($update_sql);
            $stmt_update->execute($params);

            if ($stmt_update->rowCount() > 0) {
                $updated_count++;
            } else {
                $errors[] = "Row $row_number: Item with ID {$item_id} not found for this store or no changes were made.";
            }
        }
        fclose($file_handle);

        if (!empty($errors)) {
            throw new Exception("Validation failed for some rows. Please fix the errors listed below.");
        }

        if ($updated_count > 0) {
            set_flash_message("Successfully updated {$updated_count} items!", 'success');
        } else {
            set_flash_message('No items were updated. Please check your CSV data.', 'warning');
        }

        $pdo->commit();
        unset($_SESSION['upload_store_id']); // Clear sticky store selection
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['upload_errors'] = $errors; // Store all errors for display
        set_flash_message('Bulk update failed: ' . $e->getMessage(), 'danger');
    }

    header("Location: $redirect_page");
    exit();
}


// --- FINALIZED ITEM UPLOAD FUNCTION ---
function handle_item_upload() {
    global $pdo;
    $redirect_page = 'item_migration.php';
    $store_id = $_POST['store_id'] ?? '';
    $_SESSION['upload_store_id'] = $store_id;

    // --- 1. Basic Validation ---
    if (empty($store_id)) {
        set_flash_message('Please select a store before uploading.', 'danger');
        header("Location: $redirect_page");
        exit();
    }
    if (!isset($_FILES['items_file']) || $_FILES['items_file']['error'] !== UPLOAD_ERR_OK) {
        set_flash_message('File upload error. Please try again.', 'danger');
        header("Location: $redirect_page");
        exit();
    }

    $file_path = $_FILES['items_file']['tmp_name'];
    $file_extension = pathinfo($_FILES['items_file']['name'], PATHINFO_EXTENSION);
    if (strtolower($file_extension) !== 'csv') {
        set_flash_message('Invalid file type. Only .csv files are allowed.', 'danger');
        header("Location: $redirect_page");
        exit();
    }

    // --- 2. Pre-load Store's Categories and Types for efficient lookup ---
    $categories = [];
    $stmt = $pdo->prepare("SELECT id, category_name FROM item_categories WHERE store_id = ?");
    $stmt->execute([$store_id]);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $categories[strtolower($row['category_name'])] = $row['id'];
    }

    $types = [];
    $stmt = $pdo->prepare("SELECT id, type_name FROM item_types WHERE store_id = ?");
    $stmt->execute([$store_id]);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $types[strtolower($row['type_name'])] = $row['id'];
    }

    // --- 3. Process CSV within a single transaction ---
    $errors = [];
    $data_to_insert = [];

    try {
        $pdo->beginTransaction();

        $file_handle = fopen($file_path, 'r');
        if (!$file_handle) {
            throw new Exception("Failed to open the uploaded file.");
        }

        $header = fgetcsv($file_handle);
        $row_number = 1;

        while (($row = fgetcsv($file_handle)) !== FALSE) {
            $row_number++;
            $item_data = array_combine($header, $row);

            // A. Validate basic item data
            if (empty($item_data['item_name'])) $errors[] = "Row $row_number: item_name is required.";
            if (!isset($item_data['price']) || $item_data['price'] === '') $errors[] = "Row $row_number: price is required.";
            if (isset($item_data['price']) && !is_numeric($item_data['price'])) $errors[] = "Row $row_number: price must be a number.";
            if (!isset($item_data['stock_quantity']) || $item_data['stock_quantity'] === '' || !is_numeric($item_data['stock_quantity'])) $errors[] = "Row $row_number: stock_quantity is required and must be a number.";


            // B. Check, and if necessary, create Category
            $category_name = trim($item_data['category']);
            $category_id = null;
            if (!empty($category_name)) {
                $lower_category_name = strtolower($category_name);
                if (isset($categories[$lower_category_name])) {
                    $category_id = $categories[$lower_category_name];
                } else {
                    $cat_sql = "INSERT INTO item_categories (store_id, category_name, status) VALUES (?, ?, 'Active')";
                    $cat_stmt = $pdo->prepare($cat_sql);
                    $cat_stmt->execute([$store_id, $category_name]);
                    $category_id = $pdo->lastInsertId();
                    $categories[$lower_category_name] = $category_id;
                }
            } else {
                $errors[] = "Row $row_number: category is required.";
            }

            // C. Check, and if necessary, create Type
            $type_name = trim($item_data['type']);
            $type_id = null;
            if (!empty($type_name)) {
                $lower_type_name = strtolower($type_name);
                if (isset($types[$lower_type_name])) {
                    $type_id = $types[$lower_type_name];
                } else {
                    $type_sql = "INSERT INTO item_types (store_id, type_name, status) VALUES (?, ?, 'Active')";
                    $type_stmt = $pdo->prepare($type_sql);
                    $type_stmt->execute([$store_id, $type_name]);
                    $type_id = $pdo->lastInsertId();
                    $types[$lower_type_name] = $type_id;
                }
            } else {
                $errors[] = "Row $row_number: type is required.";
            }

            // D. If row is valid so far, prepare for batch insertion
            if (empty($errors)) {
                $data_to_insert[] = [
                    'store_id' => $store_id,
                    'item_name' => trim($item_data['item_name']),
                    'generic_name' => trim($item_data['generic_name'] ?? ''),
                    'strength' => trim($item_data['strength'] ?? ''),
                    'barcode' => trim($item_data['barcode'] ?? ''),
                    'shelf_location' => trim($item_data['shelf_location'] ?? ''),
                    'category_id' => $category_id,
                    'type_id' => $type_id,
                    // MODIFICATION START: Handle NULL for foreign keys if CSV value is empty
                    'leaf_id' => (!empty($item_data['leaf_id']) ? intval($item_data['leaf_id']) : null),
                    'pack_id' => (!empty($item_data['pack_id']) ? intval($item_data['pack_id']) : null),
                    'primary_dealer_id' => (!empty($item_data['primary_dealer_id']) ? intval($item_data['primary_dealer_id']) : null),
                    // MODIFICATION END
                    'hsn_code' => trim($item_data['hsn_code'] ?? ''),
                    'sku' => trim($item_data['sku'] ?? ''),
                    'price' => floatval($item_data['price']),
                    'gst_percentage' => floatval($item_data['gst_percentage'] ?? 0),
                    'stock_quantity' => intval($item_data['stock_quantity']),
                    'item_image' => null, // Cannot upload image via CSV, setting to NULL
                    'restriction_alert' => trim($item_data['restriction_alert'] ?? '')
                ];
            }
        }
        fclose($file_handle);

        if (!empty($errors)) {
            throw new Exception("Validation failed.");
        }

        if (empty($data_to_insert)) {
             set_flash_message('The uploaded file is empty or contains no valid data.', 'warning');
        } else {
            // SQL now correctly uses all columns from the CSV and DB schema
            $sql = "INSERT INTO items (
                        store_id, item_name, generic_name, strength, barcode, shelf_location,
                        category_id, type_id, leaf_id, pack_id, primary_dealer_id,
                        hsn_code, sku, price, gst_percentage, stock_quantity, item_image,
                        restriction_alert, status
                    ) VALUES (
                        ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active'
                    )";
            $stmt = $pdo->prepare($sql);

            foreach ($data_to_insert as $item) {
                $stmt->execute([
                    $item['store_id'], $item['item_name'], $item['generic_name'],
                    $item['strength'], $item['barcode'], $item['shelf_location'],
                    $item['category_id'], $item['type_id'], $item['leaf_id'],
                    $item['pack_id'], $item['primary_dealer_id'], $item['hsn_code'],
                    $item['sku'], $item['price'], $item['gst_percentage'],
                    $item['stock_quantity'], $item['item_image'], $item['restriction_alert']
                ]);
            }
            set_flash_message(count($data_to_insert) . ' items uploaded successfully! New categories/types were added where necessary.', 'success');
        }

        $pdo->commit();
        unset($_SESSION['upload_store_id']);

    } catch (Exception $e) {
        $pdo->rollBack();

        if ($e->getMessage() === "Validation failed.") {
            $_SESSION['upload_errors'] = $errors;
            set_flash_message('Upload failed. Please fix the errors listed below.', 'danger');
        } else {
            set_flash_message('A database error occurred: ' . $e->getMessage(), 'danger');
        }
    }

    header("Location: $redirect_page");
    exit();
}
/**
 * Handles toggling the status of a master record (Category or Type).
 */
/**
 * Handles toggling the status of a master record (Category or Type) with defensive checks.
 */
/**
 * Handles toggling the status of a master record (Category or Type) with defensive checks.
 */
function handle_toggle_master_status($action, $id) {
    global $pdo;
    $redirect_page = 'item_master.php';

    if (empty($id) || !is_numeric($id)) {
        set_flash_message('Invalid ID provided.', 'danger');
        header("Location: $redirect_page");
        exit();
    }

    // Determine table and new status from the action string
    $table_name = (strpos($action, 'category') !== false) ? 'item_categories' : 'item_types';
    
    // -- THIS IS THE CORRECTED LINE --
    $new_status = (str_starts_with($action, 'activate')) ? 'Active' : 'Inactive';

    $entity_type = (strpos($action, 'category') !== false) ? 'Category' : 'Type';

    try {
        // STEP 1: Verify the record exists before trying to update.
        $check_stmt = $pdo->prepare("SELECT status FROM {$table_name} WHERE id = ?");
        $check_stmt->execute([$id]);
        $record = $check_stmt->fetch(PDO::FETCH_ASSOC);

        if (!$record) {
            set_flash_message("Error: No {$entity_type} found with the specified ID.", 'danger');
            header("Location: $redirect_page");
            exit();
        }

        // STEP 2: Check if an update is actually needed.
        if ($record['status'] === $new_status) {
            set_flash_message("The {$entity_type} is already '{$new_status}'. No action was taken.", 'info');
            header("Location: $redirect_page");
            exit();
        }

        // STEP 3: If the record exists and status is different, perform the update.
        $stmt = $pdo->prepare("UPDATE {$table_name} SET status = ? WHERE id = ?");
        $stmt->execute([$new_status, $id]);

        set_flash_message(ucfirst($entity_type) . ' status updated successfully.', 'success');

    } catch (PDOException $e) {
        set_flash_message('Database error during status update: ' . $e->getMessage(), 'danger');
    }

    header("Location: $redirect_page");
    exit();
}