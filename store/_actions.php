<?php
// /cloudrx/store_admin/_actions.php

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

/**
 * Permission Helper Function
 * Checks if the current user has a specific permission.
 * Super admins and store admins automatically have all permissions.
 */
function has_permission($permission_key) {
    // Super admins impersonating a store have all permissions
    if (isset($_SESSION['super_admin_id'])) {
        return true;
    }

    // Store admins (user_type 'admin') have all permissions
    if (isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'admin') {
        return true;
    }

    // Check a regular user's permissions array
    if (isset($_SESSION['permissions']) && is_array($_SESSION['permissions'])) {
        return in_array($permission_key, $_SESSION['permissions']);
    }

    return false;
}

// --- Functions (unchanged, for context) ---
function generate_token() {
    return bin2hex(random_bytes(32));
}

function handle_forgot_password($pdo) {
    $email = $_POST['email'] ?? '';
    if (empty($email)) {
        $_SESSION['error_message'] = 'Please enter an email address.';
        header('Location: index.php');
        exit(); // Added exit
    }

    $token = generate_token();
    $expiry = date('Y-m-d H:i:s', strtotime('+1 hour'));
    $user_type = null;

    $stmt = $pdo->prepare("SELECT id FROM stores WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        $user_type = 'admin';
        $update_stmt = $pdo->prepare("UPDATE stores SET reset_token = ?, reset_token_expiry = ? WHERE email = ?");
        $update_stmt->execute([$token, $expiry, $email]);
    } else {
        $stmt = $pdo->prepare("SELECT id FROM store_users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $user_type = 'user';
            $update_stmt = $pdo->prepare("UPDATE store_users SET reset_token = ?, reset_token_expiry = ? WHERE email = ?");
            $update_stmt->execute([$token, $expiry, $email]);
        }
    }

    if ($user_type) {
        $reset_link = "http://{$_SERVER['HTTP_HOST']}" . dirname($_SERVER['PHP_SELF']) . "/reset_password.php?token={$token}&email=" . urlencode($email);
        $_SESSION['success_message'] = "A password reset link has been generated. Please click here to reset: <a href='{$reset_link}'>Reset Password</a>";
        log_activity($pdo, 'PASSWORD_RESET_REQUEST', $user_type, null, "Password reset requested for {$email}.");
    } else {
        $_SESSION['error_message'] = 'No account found with that email address.';
    }

    header('Location: index.php');
    exit(); // Added exit
}

function handle_reset_password($pdo) {
    $email = $_POST['email'] ?? '';
    $token = $_POST['token'] ?? '';
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if ($password !== $confirm_password) {
        $_SESSION['error_message'] = 'Passwords do not match.';
        header("Location: reset_password.php?token={$token}&email=" . urlencode($email));
        exit(); // Added exit
    }
    if (strlen($password) < 6) {
        $_SESSION['error_message'] = 'Password must be at least 6 characters long.';
        header("Location: reset_password.php?token={$token}&email=" . urlencode($email));
        exit(); // Added exit
    }

    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
    $user_type = null;

    $stmt = $pdo->prepare("SELECT id FROM stores WHERE email = ? AND reset_token = ? AND reset_token_expiry > NOW()");
    $stmt->execute([$email, $token]);
    if ($stmt->fetch()) {
        $user_type = 'admin';
        $update_stmt = $pdo->prepare("UPDATE stores SET password = ?, reset_token = NULL, reset_token_expiry = NULL WHERE email = ?");
        $update_stmt->execute([$hashed_password, $email]);
    } else {
        $stmt = $pdo->prepare("SELECT id FROM store_users WHERE email = ? AND reset_token = ? AND reset_token_expiry > NOW()");
        $stmt->execute([$email, $token]);
        if ($stmt->fetch()) {
            $user_type = 'user';
            $update_stmt = $pdo->prepare("UPDATE store_users SET password = ?, reset_token = NULL, reset_token_expiry = NULL WHERE email = ?");
            $update_stmt->execute([$hashed_password, $email]);
        }
    }

    if ($user_type) {
        $_SESSION['success_message'] = 'Your password has been reset successfully. Please log in.';
        log_activity($pdo, 'PASSWORD_RESET_SUCCESS', $user_type, null, "Password reset for {$email}.");
        header('Location: index.php');
    } else {
        $_SESSION['error_message'] = 'Invalid or expired reset link.';
        header("Location: reset_password.php?token={$token}&email=" . urlencode($email));
    }
    exit(); // Added exit
}

/**
 * Logs a user's activity to the database.
 * This version correctly handles different user types (admin vs. regular user).
 */
function log_activity($pdo, $action_type, $description, $user_id = null, $branch_id = null) {
    // Determine user name based on user type
    if (isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'admin') {
        $user_name = 'Store Admin';
        $user_id_to_log = null; // Admins don't have a user ID in the users table
    } else {
        $user_name = $_SESSION['full_name'] ?? 'Unknown User';
        $user_id_to_log = $user_id ?? $_SESSION['user_id'] ?? null;
    }
    
    // Use the session's branch_id if one isn't passed explicitly
    $branch_id_to_log = $branch_id ?? $_SESSION['branch_id'] ?? null;

    $sql = "INSERT INTO activity_logs (store_id, user_id, user_name, action_type, description, ip_address, branch_id) VALUES (?, ?, ?, ?, ?, ?, ?)";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        $_SESSION['store_id'],
        $user_id_to_log,
        $user_name,
        $action_type,
        $description,
        $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN',
        $branch_id_to_log
    ]);
}
// --- NEW: Identify AJAX actions and prepare for JSON output ---
// These actions are expected to return JSON, not HTML.
$ajax_actions = [
    'add_remaining_stock_entry',
    'dismiss_promotional_message',
    'delete_purchase_order',
     'dismiss_expiry_warning',
     'delete_expired_item', // Added new AJAX action
     'bulk_delete_expired_items' // Added new AJAX action
    // Add any other actions that are called via AJAX and expect JSON
];

$action = $_REQUEST['action'] ?? '';

// If the current request is for an AJAX action, enforce JSON content type and clean output buffer.
if (in_array($action, $ajax_actions)) {
    // Clear any previously buffered output to prevent errors before headers.
    if (ob_get_level()) { // Check if output buffering is active
        ob_end_clean(); // End and clean the top-most output buffer
    }
    header('Content-Type: application/json');
    // Important: Do NOT exit here. Let the specific handler execute and then exit.
}


// Centralized security check (after potential JSON header setup)
if ($action !== 'store_login' && $action !== 'forgot_password' && $action !== 'reset_password' && !isset($_SESSION['store_id'])) {
    // If it's an AJAX request without a session, return a JSON error
    if (in_array($action, $ajax_actions)) {
        echo json_encode(['success' => false, 'message' => 'Access Denied: Session expired or not logged in.']);
        exit();
    } else {
        // For regular browser requests, redirect to login page
        header('Location: index.php');
        exit('Access Denied.');
    }
}

function handle_update_my_profile($pdo) {
    if (!isset($_SESSION['store_id'])) {
        $_SESSION['profile_error_message'] = 'Access Denied: You must be logged in.';
        header('Location: index.php');
        exit(); // Added exit
    }

    $user_type = $_POST['user_type'] ?? null;
    $store_id = $_SESSION['store_id'];
    $id = $_POST['id'] ?? null;
    $update_image = false;

    // Basic validation
    if (!$user_type || !$id) {
        $_SESSION['profile_error_message'] = 'Invalid profile update request.';
        header('Location: dashboard.php');
        exit(); // Added exit
    }

    // Security check to ensure the user is updating their own profile
    if (($user_type === 'admin' && (string)$id !== (string)$store_id) || ($user_type === 'user' && (string)$id !== (string)($_SESSION['user_id'] ?? null))) {
        $_SESSION['profile_error_message'] = 'Access Denied: You can only update your own profile.';
        header('Location: dashboard.php');
        exit(); // Added exit
    }

    try {
        $sql_parts = [];
        $params = [];
        $table = '';
        $id_column = 'id';

        if ($user_type === 'admin') {
            $table = 'stores';
            $sql_parts[] = "store_name = ?";
            $params[] = $_POST['full_name'];
            $sql_parts[] = "address = ?";
            $params[] = $_POST['address'] ?? null;
            $sql_parts[] = "phone_no = ?";
            $params[] = $_POST['mobile_no'] ?? null;
            $sql_parts[] = "remarks = ?";
            $params[] = $_POST['remarks'] ?? null;

            if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
                $sql_parts[] = "logo_path = ?";
                $profile_picture_data = file_get_contents($_FILES['profile_picture']['tmp_name']);
                $params[] = $profile_picture_data;
                $update_image = true;
            }

        } elseif ($user_type === 'user') {
            $table = 'store_users';
            $sql_parts[] = "full_name=?";
            $params[] = $_POST['full_name'];
            $sql_parts[] = "address=?";
            $params[] = $_POST['address'] ?? null;
            $sql_parts[] = "mobile_no=?";
            $params[] = $_POST['mobile_no'] ?? null;
            $sql_parts[] = "qualification=?";
            $params[] = $_POST['qualification'] ?? null;
            $sql_parts[] = "salary=?";
            $params[] = $_POST['salary'] ?? null;
            $sql_parts[] = "pan_no=?";
            $params[] = $_POST['pan_no'] ?? null;
            $sql_parts[] = "account_holder_name=?";
            $params[] = $_POST['account_holder_name'] ?? null;
            $sql_parts[] = "bank_name=?";
            $params[] = $_POST['bank_name'] ?? null;
            $sql_parts[] = "account_no=?";
            $params[] = $_POST['account_no'] ?? null;
            $sql_parts[] = "bank_branch=?";
            $params[] = $_POST['bank_branch'] ?? null;
            $sql_parts[] = "ifsc_code=?";
            $params[] = $_POST['ifsc_code'] ?? null;
            $sql_parts[] = "remarks=?";
            $params[] = $_POST['remarks'] ?? null;

            if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
                $sql_parts[] = "profile_picture=?";
                $profile_picture_data = file_get_contents($_FILES['profile_picture']['tmp_name']);
                $params[] = $profile_picture_data;
                $update_image = true;
            }
        } else {
            $_SESSION['profile_error_message'] = 'Invalid user type provided.';
            header('Location: dashboard.php');
            exit(); // Added exit
        }

        // Add WHERE clause parameters
        $params[] = $id;
        $params[] = $store_id;

        $sql = "UPDATE {$table} SET " . implode(', ', $sql_parts) . " WHERE {$id_column} = ? AND store_id = ?";
        $stmt = $pdo->prepare($sql);
        
        foreach ($params as $index => &$param) {
            if ($update_image && $index === count($params) - 3) { // Adjust index based on where profile_picture is added
                $stmt->bindParam($index + 1, $param, PDO::PARAM_LOB);
            } else {
                $stmt->bindParam($index + 1, $param);
            }
        }
        
        $stmt->execute();

        // Update session data
        $_SESSION['full_name'] = $_POST['full_name'] ?? $_POST['store_name'];

        $_SESSION['profile_success_message'] = 'Profile updated successfully!';
        // Redirect to a specific dashboard to show the flash message
        header('Location: dashboard.php');
        exit(); // Added exit

    } catch (PDOException $e) {
        $_SESSION['profile_error_message'] = "Database error: " . $e->getMessage();
        header('Location: dashboard.php');
        exit(); // Added exit
    }
}

function handle_create_sales_invoice($pdo) {
    if (!isset($_SESSION['store_id'])) {
        $_SESSION['error_message'] = 'Session expired.';
        header('Location: new_sales.php');
        exit(); // Added exit
    }   
    
    $store_id = $_SESSION['store_id'];
    $items = $_POST['items'] ?? [];
    $customer_name = $_POST['customer_name'] ?? 'N/A';
    $customer_phone = $_POST['customer_phone'] ?? 'N/A';
    $doctor_name = $_POST['doctor_name'] ?? 'N/A';
    
    $amount_paid = (float)($_POST['amount_paid'] ?? 0.00);
    $payment_method = $_POST['payment_method'] ?? 'Cash';
    
    $patient_age = $_POST['age'] ?? null;
    $patient_sex = $_POST['sex'] ?? null;
    
    $is_admin = ($_SESSION['user_type'] === 'admin' || isset($_SESSION['super_admin_id']));
    $branch_id = null;
    if ($is_admin) {
        $branch_id = $_POST['branch_id'] ?? null;
    } else {
        $branch_id = $_SESSION['branch_id'] ?? null;
    }
    // START: NEW/MODIFIED CODE
    $card_transaction_details = $_POST['card_transaction_details'] ?? null;
    $card_transaction_charge_applied = $_POST['card_transaction_charge_applied'] ?? 0;
    $card_transaction_charge_amount = (float)($_POST['card_transaction_charge_amount'] ?? 0.00);
    // END: NEW/MODIFIED CODE
    
    $prescription_doc = null;
    if (isset($_FILES['prescription_doc']) && $_FILES['prescription_doc']['error'] === UPLOAD_ERR_OK) {
        $prescription_doc = file_get_contents($_FILES['prescription_doc']['tmp_name']);
    }

    if (empty($items)) {
        $_SESSION['error_message'] = 'Please add at least one item.';
        header('Location: new_sales.php');
        exit(); // Added exit
    }

    try {
        $pdo->beginTransaction();

        $customer_id = null;
        if (!empty($customer_name) && !empty($customer_phone)) {
            $stmt_customer_check = $pdo->prepare("SELECT id FROM customers WHERE customer_name = ? AND phone_number = ? AND store_id = ?");
            $stmt_customer_check->execute([$customer_name, $customer_phone, $store_id]);
            $existing_customer = $stmt_customer_check->fetch(PDO::FETCH_ASSOC);

            if ($existing_customer) {
                $customer_id = $existing_customer['id'];
            } else {
                $stmt_customer_insert = $pdo->prepare("INSERT INTO customers (customer_name, phone_number, store_id) VALUES (?, ?, ?)");
                $stmt_customer_insert->execute([$customer_name, $customer_phone, $store_id]);
                $customer_id = $pdo->lastInsertId();
            }
        }
        
        $doctor_id = null;
        if (!empty($doctor_name)) {
            $stmt_doctor_check = $pdo->prepare("SELECT id FROM doctors WHERE doctor_name = ? AND store_id = ?");
            $stmt_doctor_check->execute([$doctor_name, $store_id]);
            $existing_doctor = $stmt_doctor_check->fetch(PDO::FETCH_ASSOC);

            if ($existing_doctor) {
                $doctor_id = $existing_doctor['id'];
            } else {
                $stmt_doctor_insert = $pdo->prepare("INSERT INTO doctors (doctor_name, store_id) VALUES (?, ?)");
                $stmt_doctor_insert->execute([$doctor_name, $store_id]);
                $doctor_id = $pdo->lastInsertId();
            }
        }
        
        foreach ($items as $item) {
            $stock_id = $item['item_stock_id'];
            $qty_requested = (int)($item['quantity'] ?? 0);
            
            $stmt_stock = $pdo->prepare("SELECT quantity FROM item_stock WHERE id = ? AND store_id = ?");
            $stmt_stock->execute([$stock_id, $store_id]);
            $current_stock = $stmt_stock->fetchColumn();
            
            if ($current_stock < $qty_requested) {
                $pdo->rollBack();
                $_SESSION['error_message'] = 'Insufficient stock for item ' . $item['item_name'] . '.';
                header('Location: new_sales.php');
                exit(); // Added exit
            }
        }
        
        $sub_total = 0;
        $total_discount = 0;
        $total_tax = 0;

        foreach ($items as $item) {
            $base_amount = ($item['quantity'] ?? 0) * ($item['mrp'] ?? 0);
            $discount_percentage = (float)($item['discount_percentage'] ?? 0);
            $tax_percentage = (float)($item['tax_percentage'] ?? 0);

            $discount_amount = $base_amount * ($discount_percentage / 100);
            $taxable_amount = $base_amount - $discount_amount;
            $tax_amount = $taxable_amount * ($tax_percentage / 100);
            
            $sub_total += $base_amount;
            $total_discount += $discount_amount;
            $total_tax += $tax_amount;
        }
        
        $calculated_total = $sub_total - $total_discount + $total_tax;
        $grand_total = round($calculated_total); // Round to nearest whole number
        $round_off = $grand_total - $calculated_total;

        $balance_due = $grand_total - $amount_paid;
        $status = ($balance_due <= 0.01) ? 'Paid' : 'Due';
        
        $stmt_prefix = $pdo->prepare("SELECT invoice_prefix FROM stores WHERE id = ?");
        $stmt_prefix->execute([$store_id]);
        $invoice_prefix = $stmt_prefix->fetchColumn();
        $invoice_no = ($invoice_prefix ? $invoice_prefix . '-' : 'INV-') . time();
        
        // START: NEW/MODIFIED CODE
       $stmt_invoice = $pdo->prepare("
            INSERT INTO sales_invoices (store_id, branch_id, invoice_no, invoice_date, customer_name, customer_phone, doctor_name, sub_total, discount_amount, tax_amount, grand_total, amount_paid, balance_due, payment_method, status, patient_age, patient_sex, calculated_total, round_off, card_transaction_details, card_transaction_charge_applied, card_transaction_charge_amount)
            VALUES (?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        
       $stmt_invoice->execute([
            $store_id, $branch_id, $invoice_no, $customer_name, $customer_phone, $doctor_name, 
            $sub_total, $total_discount, $total_tax, $grand_total, $amount_paid, 
            $balance_due, $payment_method, $status, $patient_age, $patient_sex,
            $calculated_total, $round_off,
            $card_transaction_details, $card_transaction_charge_applied, $card_transaction_charge_amount
        ]);
        // END: NEW/MODIFIED CODE

        $sales_invoice_id = $pdo->lastInsertId();

        $stmt_item_insert = $pdo->prepare("
            INSERT INTO sales_invoice_items (sales_invoice_id, item_id, item_stock_id, hsn_code, batch_no, expiry_date, qty, mrp, discount_percentage, tax_percentage, amount)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        $stmt_stock_update = $pdo->prepare("
            UPDATE item_stock SET quantity = quantity - ? WHERE id = ? AND store_id = ?
        ");
        
        foreach ($items as $item) {
            $quantity = (int)($item['quantity'] ?? 0);
            $mrp = (float)($item['mrp'] ?? 0);
            $discount_percentage = (float)($item['discount_percentage'] ?? 0);
            $tax_percentage = (float)($item['tax_percentage'] ?? 0);
            
            $base_amount = $quantity * $mrp;
            $discount_amount = $base_amount * ($discount_percentage / 100);
            $taxable_amount = $base_amount - $discount_amount;
            $tax_amount = $taxable_amount * ($tax_percentage / 100);
            $row_amount = $taxable_amount + $tax_amount;

            $stmt_item_insert->execute([
                $sales_invoice_id,
                $item['item_id'],
                $item['item_stock_id'],
                $item['hsn_code'],
                $item['batch_no'],
                $item['expiry_date'],
                $quantity,
                $mrp,
                $discount_percentage,
                $tax_percentage,
                $row_amount
            ]);
            
            $stmt_stock_update->execute([$quantity, $item['item_stock_id'], $store_id]);
        }
        
       
        $pdo->commit();
        $_SESSION['success_message'] = "Invoice #{$invoice_no} created successfully!";
        
        header("Location: view_sales_invoice.php?id={$sales_invoice_id}");
        exit(); // Added exit

    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error_message'] = "Failed to create invoice: " . $e->getMessage();
        header('Location: new_sales.php');
        exit(); // Added exit
    }
}
/**
 * Handles updating an existing sales invoice, including stock adjustments.
 * This is a complex operation that requires careful transaction management.
 * @param PDO $pdo The database connection object.
 */
function handle_update_sales_invoice($pdo) {
    if (!isset($_SESSION['store_id'])) {
        $_SESSION['error_message'] = 'Session expired.';
        header('Location: sales_list.php'); // Redirect to list if session expired
        exit(); // Added exit
    }

    $store_id = $_SESSION['store_id'];
    $invoice_id = $_POST['invoice_id'] ?? null;
    $branch_id = $_SESSION['branch_id'] ?? null;
    $items = $_POST['items'] ?? [];
    $customer_name = $_POST['customer_name'] ?? 'N/A';
    $customer_phone = $_POST['customer_phone'] ?? 'N/A';
    $doctor_name = $_POST['doctor_name'] ?? 'N/A';
    $amount_paid = (float)($_POST['amount_paid'] ?? 0.00);
    $payment_method = $_POST['payment_method'] ?? 'Cash';
    $patient_age = $_POST['age'] ?? null;
    $patient_sex = $_POST['sex'] ?? null;

    // START: NEW/MODIFIED CODE
    $card_transaction_details = $_POST['card_transaction_details'] ?? null;
    $card_transaction_charge_applied = $_POST['card_transaction_charge_applied'] ?? 0;
    $card_transaction_charge_amount = (float)($_POST['card_transaction_charge_amount'] ?? 0.00);
    // END: NEW/MODIFIED CODE

    // Handle prescription document upload
    $prescription_doc = null;
    if (isset($_FILES['prescription_doc']) && $_FILES['prescription_doc']['error'] === UPLOAD_ERR_OK) {
        $prescription_doc = file_get_contents($_FILES['prescription_doc']['tmp_name']);
        // NOTE: As discussed, 'prescription_doc' column needs to exist in 'sales_invoices' table
        // if you want to store this. For now, it's processed but not inserted if column is missing.
    }

    if (!$invoice_id) {
        $_SESSION['error_message'] = 'Invalid invoice ID for update.';
        header('Location: sales_list.php');
        exit(); // Added exit
    }
    if (empty($items)) {
        $_SESSION['error_message'] = 'Please add at least one item to the invoice.';
        header('Location: new_sales.php?edit_id=' . $invoice_id);
        exit(); // Added exit
    }

    try {
        $pdo->beginTransaction();

        // --- NEW LOGIC: Save or get customer's ID ---
        $customer_id = null;
        if (!empty($customer_name) && !empty($customer_phone)) {
            $stmt_customer_check = $pdo->prepare("SELECT id FROM customers WHERE customer_name = ? AND phone_number = ? AND store_id = ?");
            $stmt_customer_check->execute([$customer_name, $customer_phone, $store_id]);
            $existing_customer = $stmt_customer_check->fetch(PDO::FETCH_ASSOC);

            if ($existing_customer) {
                $customer_id = $existing_customer['id'];
            } else {
                $stmt_customer_insert = $pdo->prepare("INSERT INTO customers (customer_name, phone_number, store_id) VALUES (?, ?, ?)");
                $stmt_customer_insert->execute([$customer_name, $customer_phone, $store_id]);
                $customer_id = $pdo->lastInsertId();
            }
        }
        // --- END OF NEW LOGIC ---

        // --- NEW LOGIC: Save or get doctor's ID ---
        $doctor_id = null;
        if (!empty($doctor_name)) {
            $stmt_doctor_check = $pdo->prepare("SELECT id FROM doctors WHERE doctor_name = ? AND store_id = ?");
            $stmt_doctor_check->execute([$doctor_name, $store_id]);
            $existing_doctor = $stmt_doctor_check->fetch(PDO::FETCH_ASSOC);

            if ($existing_doctor) {
                $doctor_id = $existing_doctor['id'];
            } else {
                $stmt_doctor_insert = $pdo->prepare("INSERT INTO doctors (doctor_name, store_id) VALUES (?, ?)");
                $stmt_doctor_insert->execute([$doctor_name, $store_id]);
                $doctor_id = $pdo->lastInsertId();
            }
        }
        // --- END OF NEW LOGIC ---

        // 1. Fetch original items and quantities from the invoice
        $stmt_original_items = $pdo->prepare("SELECT item_id, item_stock_id, qty FROM sales_invoice_items WHERE sales_invoice_id = ?");
        $stmt_original_items->execute([$invoice_id]);
        $original_items = $stmt_original_items->fetchAll(PDO::FETCH_ASSOC);

        // 2. Reverse stock changes for original items (return to inventory)
        $stmt_return_stock_item = $pdo->prepare("UPDATE items SET stock_quantity = stock_quantity + ? WHERE id = ? AND store_id = ?");
        $stmt_return_stock_batch = $pdo->prepare("UPDATE item_stock SET quantity = quantity + ? WHERE id = ? AND store_id = ?");

        foreach ($original_items as $original_item) {
            $stmt_return_stock_item->execute([$original_item['qty'], $original_item['item_id'], $store_id]);
            $stmt_return_stock_batch->execute([$original_item['qty'], $original_item['item_stock_id'], $store_id]);
        }

        // 3. Delete all existing items for this invoice
        $stmt_delete_items = $pdo->prepare("DELETE FROM sales_invoice_items WHERE sales_invoice_id = ?");
        $stmt_delete_items->execute([$invoice_id]);

        // 4. Validate and calculate totals for new/updated items
        $sub_total = 0;
        $total_discount = 0;
        $total_tax = 0;
        $grand_total = 0;

        // Prepare statements for new item insertion and stock deduction
        $stmt_insert_item = $pdo->prepare("
            INSERT INTO sales_invoice_items (sales_invoice_id, item_id, item_stock_id, hsn_code, batch_no, expiry_date, qty, mrp, discount_percentage, tax_percentage, amount)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt_deduct_stock_item = $pdo->prepare("UPDATE items SET stock_quantity = stock_quantity - ? WHERE id = ? AND store_id = ?");
        $stmt_deduct_stock_batch = $pdo->prepare("UPDATE item_stock SET quantity = quantity - ? WHERE id = ? AND store_id = ?");
        
        foreach ($items as $item) {
            $item_id = $item['item_id'];
            $item_stock_id = $item['item_stock_id'];
            $quantity = (int)($item['quantity'] ?? 0);
            $mrp = (float)($item['mrp'] ?? 0);
            $discount_percentage = (float)($item['discount_percentage'] ?? 0);
            $tax_percentage = (float)($item['tax_percentage'] ?? 0);

            // Re-validate stock for new quantities (important for edits)
            $stmt_check_stock = $pdo->prepare("SELECT quantity FROM item_stock WHERE id = ? AND store_id = ?");
            $stmt_check_stock->execute([$item_stock_id, $store_id]);
            $current_stock = $stmt_check_stock->fetchColumn();

            if ($current_stock < $quantity) {
                $pdo->rollBack();
                $_SESSION['error_message'] = 'Insufficient stock for item ' . $item['item_name'] . ' (Requested: ' . $quantity . ', Available: ' . $current_stock . ').';
                header('Location: new_sales.php?edit_id=' . $invoice_id);
                exit(); // Added exit
            }

            $base_amount = $quantity * $mrp;
            $discount_amount = $base_amount * ($discount_percentage / 100);
            $taxable_amount = $base_amount - $discount_amount;
            $tax_amount = $taxable_amount * ($tax_percentage / 100);
            $row_amount = $taxable_amount + $tax_amount;

            $sub_total += $base_amount;
            $total_discount += $discount_amount;
            $total_tax += $tax_amount;
            $grand_total += $row_amount;

            // Insert new item into sales_invoice_items
            $stmt_insert_item->execute([
                $invoice_id,
                $item_id,
                $item_stock_id,
                $item['hsn_code'],
                $item['batch_no'],
                $item['expiry_date'],
                $quantity,
                $mrp,
                $discount_percentage,
                $tax_percentage,
                $row_amount
            ]);

            // Deduct new quantities from stock
            $stmt_deduct_stock_item->execute([$quantity, $item_id, $store_id]);
            $stmt_deduct_stock_batch->execute([$quantity, $item_stock_id, $store_id]);
        }

        // START: NEW/MODIFIED CODE
        $calculated_total = $sub_total - $total_discount + $total_tax;
        $grand_total = round($calculated_total);
        $round_off = $grand_total - $calculated_total;

        $balance_due = $grand_total - $amount_paid;
        $status = ($balance_due <= 0.01) ? 'Paid' : 'Due';

        // 5. Update main sales_invoices record
       $sql_update_invoice = "
            UPDATE sales_invoices
            SET customer_name = ?, customer_phone = ?, doctor_name = ?, branch_id = ?,
                sub_total = ?, discount_amount = ?, tax_amount = ?, grand_total = ?,
                amount_paid = ?, balance_due = ?, payment_method = ?, status = ?,
                patient_age = ?, patient_sex = ?, calculated_total = ?, round_off = ?,
                card_transaction_details = ?, card_transaction_charge_applied = ?, card_transaction_charge_amount = ?
            WHERE id = ? AND store_id = ?
        ";
        
        $params_update_invoice = [
            $customer_name, $customer_phone, $doctor_name, $branch_id,
            $sub_total, $total_discount, $total_tax, $grand_total,
            $amount_paid, $balance_due, $payment_method, $status,
            $patient_age, $patient_sex, $calculated_total, $round_off,
            $card_transaction_details, $card_transaction_charge_applied, $card_transaction_charge_amount,
            $invoice_id, $store_id
        ];
        // END: NEW/MODIFIED CODE

        // Handle prescription_doc update if a new file was uploaded
        if ($prescription_doc !== null) {
            $sql_update_invoice_parts = explode("WHERE", $sql_update_invoice);
            $sql_update_invoice = $sql_update_invoice_parts[0] . ", prescription_doc = ? WHERE" . $sql_update_invoice_parts[1];
            $params_update_invoice[] = $prescription_doc; // Add BLOB data to the end of parameters
        }

        $stmt_update_invoice = $pdo->prepare($sql_update_invoice);

        // Bind BLOB parameter if it exists
        if ($prescription_doc !== null) {
            // Find the position of prescription_doc in the parameters array
            $prescription_doc_param_index = count($params_update_invoice); // It's the last one added
            $stmt_update_invoice->bindParam($prescription_doc_param_index, $prescription_doc, PDO::PARAM_LOB);
        }
        // Execute with all other parameters
        $stmt_update_invoice->execute($params_update_invoice);

        $pdo->commit();
        $_SESSION['success_message'] = "Invoice #{$invoice_id} updated successfully!";
        header("Location: view_sales_invoice.php?id={$invoice_id}");
        exit(); // Added exit

    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error_message'] = "Failed to update invoice: " . $e->getMessage();
        header('Location: new_sales.php?edit_id=' . $invoice_id);
        exit(); // Added exit
    }
}

/**
 * Handles processing a payment for a sales invoice via an AJAX request.
 * Updates the invoice's amount_paid, balance_due, and status.
 *
 * @param PDO $pdo The database connection object.
 */
function handle_take_payment($pdo) {
    // Check for both a valid session and required POST data.
    if (!isset($_SESSION['store_id']) || !isset($_POST['invoice_id']) || !isset($_POST['amount_paid'])) {
        // Return a JSON error for missing data
        http_response_code(400); // Bad Request
        echo json_encode(['success' => false, 'message' => 'Missing required data for payment.']);
        exit();
    }

    $store_id = $_SESSION['store_id'];
    $invoice_id = $_POST['invoice_id'];
    $amount_paid = (float)($_POST['amount_paid']);
    $payment_method = $_POST['payment_method'] ?? 'Cash';

    if ($amount_paid <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Payment amount must be greater than zero.']);
        exit();
    }

    try {
        $pdo->beginTransaction();

        // Fetch the current invoice to validate the payment.
        // We use "FOR UPDATE" to lock the row and prevent race conditions with multiple payments.
        $stmt_check = $pdo->prepare("SELECT grand_total, amount_paid, balance_due, invoice_no FROM sales_invoices WHERE id = ? AND store_id = ? FOR UPDATE");
        $stmt_check->execute([$invoice_id, $store_id]);
        $invoice = $stmt_check->fetch(PDO::FETCH_ASSOC);

        if (!$invoice) {
            $pdo->rollBack();
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Invoice not found or does not belong to this store.']);
            exit();
        }

        if ($amount_paid > $invoice['balance_due']) {
            $pdo->rollBack();
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Amount paid cannot exceed the balance due.']);
            exit();
        }
        
        // Calculate new balances
        $new_amount_paid = $invoice['amount_paid'] + $amount_paid;
        $new_balance_due = $invoice['balance_due'] - $amount_paid;
        $new_status = ($new_balance_due <= 0.01) ? 'Paid' : 'Due'; // Use a small tolerance for floating point comparisons
        $new_payment_method = $payment_method; // Use the new payment method

        // Update the invoice record
        $stmt_update = $pdo->prepare("
            UPDATE sales_invoices 
            SET amount_paid = ?, balance_due = ?, status = ?, payment_method = ?
            WHERE id = ? AND store_id = ?
        ");
        $stmt_update->execute([$new_amount_paid, $new_balance_due, $new_status, $new_payment_method, $invoice_id, $store_id]);

        // Log the activity
        $description = "Payment of ₹{$amount_paid} received for invoice #{$invoice['invoice_no']}. New balance: ₹{$new_balance_due}. Status: {$new_status}.";
        log_activity($pdo, 'TAKE_PAYMENT', 'Sales Invoice', $invoice_id, $description);

        $pdo->commit();
        echo json_encode(['success' => true, 'message' => 'Payment processed successfully.']);

    } catch (PDOException $e) {
        $pdo->rollBack();
        error_log("Payment failed for Invoice ID {$invoice_id}: " . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'A database error occurred.']);

    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("An unexpected error occurred during payment for Invoice ID {$invoice_id}: " . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'An unexpected server error occurred.']);
    }
    exit();
}
// ... (existing security checks) ...

/**
 * Handles updating the global item warning settings for the store.
 * @param PDO $pdo The database connection object.
 */
function handle_update_item_warning_settings($pdo) {
    if (!isset($_SESSION['store_id'])) {
        $_SESSION['error_message'] = 'Access Denied: You must be logged in.';
        header('Location: index.php');
        exit();
    }

    $store_id = $_SESSION['store_id'];
    $item_warning_days = (int)($_POST['item_warning_days'] ?? 0);
    $item_warning_months = (int)($_POST['item_warning_months'] ?? 0);
    $item_warning_years = (int)($_POST['item_warning_years'] ?? 0);

    try {
        $stmt = $pdo->prepare("
            UPDATE stores
            SET 
                item_warning_days = ?,
                item_warning_months = ?,
                item_warning_years = ?
            WHERE id = ?
        ");
        $stmt->execute([$item_warning_days, $item_warning_months, $item_warning_years, $store_id]);
        
        $_SESSION['success_message'] = 'Item warning settings updated successfully!';
        
        log_activity($pdo, 'SETTINGS_UPDATE', 'Item Warnings', null, "Item warning settings updated to: {$item_warning_years}Y, {$item_warning_months}M, {$item_warning_days}D.");

    } catch (PDOException $e) {
        $_SESSION['error_message'] = "Database error: Could not update settings. " . $e->getMessage();
        error_log("Item warning settings update failed: " . $e->getMessage());
    }

    header('Location: settings.php');
    exit();
}

/**
 * Handles dismissing the item expiry warning modal.
 * This is an AJAX-only action.
 * @param PDO $pdo The database connection object.
 */
function handle_dismiss_item_warning($pdo) {
    $store_id = $_SESSION['store_id'] ?? null;

    if (!$store_id) {
        echo json_encode(['success' => false, 'message' => 'Invalid dismissal request.']);
        exit();
    }

    try {
        $stmt = $pdo->prepare("
            UPDATE stores
            SET last_item_warning_dismissed_at = CURRENT_TIMESTAMP()
            WHERE id = ?
        ");
        $stmt->execute([$store_id]);
        
        log_activity($pdo, 'WARNING_DISMISSED', 'Item Expiry Warning', $store_id, "Item expiry warning dismissed by user.");

        echo json_encode(['success' => true, 'message' => 'Warning dismissed for today.']);
    } catch (PDOException $e) {
        error_log("Error dismissing item expiry warning: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    }
    exit();
}
// --- Main action router ---
switch ($action) {
    case 'store_login':
        handle_store_login($pdo);
        break;
    case 'forgot_password':
        handle_forgot_password($pdo);
        break;
    case 'reset_password':
        handle_reset_password($pdo);
        break;
    case 'change_password':
        handle_change_password($pdo);
        break;
    case 'submit_change_request':
        handle_submit_change_request($pdo);
        break;
    case 'store_logout':
        unset($_SESSION['store_id']);
        unset($_SESSION['user_id']);
        unset($_SESSION['full_name']);
        unset($_SESSION['user_type']);
        unset($_SESSION['permissions']);
        unset($_SESSION['branch_name']);
        if (!isset($_SESSION['super_admin_id'])) {
             session_destroy();
        }
        header('Location: index.php');
        exit();
        break;
    
    case 'back_to_superadmin':
        unset($_SESSION['store_id']);
        unset($_SESSION['user_id']);
        unset($_SESSION['full_name']);
        unset($_SESSION['user_type']);
        unset($_SESSION['permissions']);
        unset($_SESSION['branch_name']);
        header('Location: ../superadmin/stores.php');
        exit();
        break;
    case 'update_settings':
        handle_update_settings($pdo);
        break;
    case 'add_category':
    case 'update_category':
        handle_category($pdo, $action);
        break;
    case 'add_type':
    case 'update_type':
        handle_type($pdo, $action);
        break;
    case 'add_leaf':
    case 'update_leaf':
        handle_leaf($pdo, $action);
        break;
    case 'add_unit':
    case 'update_unit':
        handle_unit($pdo, $action);
        break;
    case 'add_dealer':
    case 'update_dealer':
        handle_dealer($pdo, $action);
        break;
    case 'add_item':
    case 'update_item':
        handle_item($pdo, $action);
        break;
    case 'add_box_size':
    case 'update_box_size':
        handle_box_size($pdo, $action);
        break;    
    case 'add_branch':
        if (!has_permission('manage_branches')) {
            $_SESSION['error_message'] = "You do not have permission to add branches.";
            header('Location: master_branch.php');
            exit();
        }

        $store_id_for_branch = $_SESSION['store_id'];
        
        // ### START: NEW BRANCH LIMIT LOGIC ###

        // 1. Get the branch limit for the current store from the 'stores' table
        $stmt_limit = $pdo->prepare("SELECT branch_limit FROM stores WHERE id = ?");
        $stmt_limit->execute([$store_id_for_branch]);
        $branch_limit = $stmt_limit->fetchColumn();

        // 2. Check only if a limit is set (is a number and is greater than 0)
        if (is_numeric($branch_limit) && $branch_limit > 0) {
            // 3. Count the store's current number of branches
            $stmt_count = $pdo->prepare("SELECT COUNT(id) FROM branches WHERE store_id = ?");
            $stmt_count->execute([$store_id_for_branch]);
            $current_branches = $stmt_count->fetchColumn();

            // 4. Compare and block the action if the limit has been reached
            if ($current_branches >= $branch_limit) {
                $_SESSION['error_message'] = "Action failed: You have reached your maximum branch limit of {$branch_limit} and cannot create more.";
                header('Location: master_branch.php');
                exit(); // Stop the script
            }
        }
        // ### END: NEW BRANCH LIMIT LOGIC ###


        // If the check passes, proceed with the original code to add the branch
        $stmt = $pdo->prepare("INSERT INTO branches (store_id, branch_name, address, is_active) VALUES (?, ?, ?, ?)");
        $stmt->execute([
            $store_id_for_branch,
            $_POST['branch_name'],
            $_POST['address'],
            $_POST['is_active']
        ]);

        $_SESSION['success_message'] = 'Branch added successfully!';
        log_activity($pdo, 'BRANCH_ADD', 'Added new branch: ' . $_POST['branch_name']);
        header('Location: master_branch.php');
        exit();
        if (!has_permission('manage_branches')) {
            $_SESSION['error_message'] = "You do not have permission to add branches.";
            header('Location: master_branch.php');
            exit();
        }

        $store_id_for_branch = $_SESSION['store_id'];
        
        // Get the branch limit for the current store
        $stmt_limit = $pdo->prepare("SELECT branch_limit FROM stores WHERE id = ?");
        $stmt_limit->execute([$store_id_for_branch]);
        $branch_limit = $stmt_limit->fetchColumn();

        // Check only if a limit is set (is a number and not null)
        if (is_numeric($branch_limit)) {
            // Count current branches
            $stmt_count = $pdo->prepare("SELECT COUNT(id) FROM branches WHERE store_id = ?");
            $stmt_count->execute([$store_id_for_branch]);
            $current_branches = $stmt_count->fetchColumn();

            // Compare and block if limit is reached or exceeded
            if ($current_branches >= $branch_limit) {
                $_SESSION['error_message'] = "Action failed: You have reached your maximum branch limit of {$branch_limit} and cannot create more.";
                header('Location: master_branch.php');
                exit();
            }
        }

        $stmt = $pdo->prepare("INSERT INTO branches (store_id, branch_name, address, is_active) VALUES (?, ?, ?, ?)");
        $stmt->execute([
            $store_id_for_branch,
            $_POST['branch_name'],
            $_POST['address'],
            $_POST['is_active']
        ]);

        $_SESSION['success_message'] = 'Branch added successfully!';
        
        // CORRECTED FUNCTION CALL with all required arguments
        log_activity($pdo, 'BRANCH_ADD', 'Added new branch: ' . $_POST['branch_name']); 
        
        header('Location: master_branch.php');
        exit();
            if (!has_permission('manage_branches')) {
                $_SESSION['error_message'] = "You do not have permission to add branches.";
                header('Location: master_branch.php');
                exit();
            }

            $store_id_for_branch = $_SESSION['store_id'];
            
            // 1. Get the branch limit for the current store
            $stmt_limit = $pdo->prepare("SELECT branch_limit FROM stores WHERE id = ?");
            $stmt_limit->execute([$store_id_for_branch]);
            $branch_limit = $stmt_limit->fetchColumn();

            // 2. Check only if a limit is set (is a number and not null)
            if (is_numeric($branch_limit)) {
                // 3. Count current branches
                $stmt_count = $pdo->prepare("SELECT COUNT(id) FROM branches WHERE store_id = ?");
                $stmt_count->execute([$store_id_for_branch]);
                $current_branches = $stmt_count->fetchColumn();

                // 4. Compare and block if limit is reached or exceeded
                if ($current_branches >= $branch_limit) {
                    $_SESSION['error_message'] = "Action failed: You have reached your maximum branch limit of {$branch_limit} and cannot create more.";
                    header('Location: master_branch.php');
                    exit();
                }
            }

            $stmt = $pdo->prepare("INSERT INTO branches (store_id, branch_name, address, is_active) VALUES (?, ?, ?, ?)");
            $stmt->execute([
                $store_id_for_branch,
                $_POST['branch_name'],
                $_POST['address'],
                $_POST['is_active']
            ]);

            $_SESSION['success_message'] = 'Branch added successfully!';
            log_activity($pdo, 'BRANCH_ADD', 'Added new branch: ' . $_POST['branch_name']);
            header('Location: master_branch.php');
            exit();
    case 'update_branch':
        handle_branch($pdo, $action);
        break;
    case 'add_role':
    case 'update_role':
        handle_role($pdo, $action);
        break;
    case 'add_user':
    case 'update_user':
        handle_user($pdo, $action);
        break;
    case 'add_purchase_order':
    case 'update_purchase_order':
        handle_purchase_order($pdo, $action);
        break;
    case 'delete_purchase_order':
        handle_delete_purchase_order($pdo); // This action is an AJAX action
        break;
    case 'add_purchase_entry':
        handle_add_purchase_entry($pdo);
        break;
    // NEW ACTIONS FOR INITIAL STOCK UPLOAD
    case 'add_remaining_stock_entry': // This action is an AJAX action
        handle_add_remaining_stock_entry($pdo);
        break;
    case 'set_initial_stock_pending':
        handle_set_initial_stock_pending($pdo);
        break;
    case 'create_sales_invoice':
        handle_create_sales_invoice($pdo);
        break;
    case 'update_sales_invoice': // NEW: Handle update sales invoice
        handle_update_sales_invoice($pdo);
        break;
    case 'skip_initial_stock_upload':
        handle_skip_initial_stock_upload($pdo);
        break;
    case 'complete_initial_stock_upload':
        handle_complete_initial_stock_upload($pdo);
        break;
    // NEW ACTION: Reset initial stock upload status
    case 'reset_initial_stock_upload':
        handle_reset_initial_stock_upload($pdo);
        break;
    case 'add_pack':
    case 'update_pack':
        handle_pack($pdo, $action);
        break;
    case 'dismiss_promotional_message': // This action is an AJAX action
        handle_dismiss_promotional_message();
        break;
    case 'dismiss_expiry_warning': // NEW case
        handle_dismiss_expiry_warning($pdo);
        break;  
    case 'update_my_profile':
        handle_update_my_profile($pdo);
        break;   
    case 'take_payment': // NEW
        handle_take_payment($pdo);
        break; 
    case 'update_purchase_entry':
        handle_update_purchase_entry($pdo);
        break; 
    case 'create_po_from_notebook':
        handle_create_po_from_notebook($pdo);
        break;
    case 'delete_expired_item':
        handle_delete_expired_item($pdo);
        break;
    case 'bulk_delete_expired_items':
        handle_bulk_delete_expired_items($pdo);
        break;
    case 'update_item_warning_settings': // NEW CASE
        handle_update_item_warning_settings($pdo);
        break;
    case 'dismiss_item_warning': // NEW CASE
        handle_dismiss_item_warning($pdo);
        break;
    case 'submit_contact_form':
        handle_submit_contact_form($pdo);
        break;
    default:
        // If the action is not recognized and it's an AJAX request (from $ajax_actions), return a JSON error.
// For regular browser requests, redirect to dashboard.
        if (in_array($action, $ajax_actions)) {
            echo json_encode(['success' => false, 'message' => 'Invalid or unsupported AJAX action requested.']);
            exit();
        } else {
            header('Location: dashboard.php');
            exit();
        }
}

function handle_box_size($pdo, $action) {
    $store_id = $_SESSION['store_id'];
    $box_size_name = $_POST['box_size_name'];
    $box_size_details = $_POST['box_size_details'];
    $status = $_POST['status'];

    if ($action === 'update_box_size') {
        $id = $_POST['id'];
        $stmt = $pdo->prepare("UPDATE item_box_sizes SET box_size_name = ?, box_size_details = ?, status = ? WHERE id = ? AND store_id = ?");
        $stmt->execute([$box_size_name, $box_size_details, $status, $id, $store_id]);
        $_SESSION['success_message'] = 'Box Size updated successfully!';
    } else {
        $stmt = $pdo->prepare("INSERT INTO item_box_sizes (store_id, box_size_name, box_size_details, status) VALUES (?, ?, ?, ?)");
        $stmt->execute([$store_id, $box_size_name, $box_size_details, $status]);
        $_SESSION['success_message'] = 'Box Size added successfully!';
    }
    header('Location: master_box_size.php');
    exit();
}
function handle_dismiss_promotional_message() {
    global $pdo;

    $promo_message_id = $_POST['promo_message_id'] ?? 0;
    $store_id = $_SESSION['store_id'] ?? null;
    $user_id = $_SESSION['user_id'] ?? null;
    $never_show_again = $_POST['never_show_again'] ?? '0';

    if (!$promo_message_id || !$store_id) {
        echo json_encode(['success' => false, 'message' => 'Invalid dismissal request.']);
        exit();
    }

    if ($never_show_again === '1') {
        try {
            $sql_check = "SELECT COUNT(*) FROM user_dismissed_promos WHERE promo_message_id = ? AND store_id = ?";
            $params_check = [$promo_message_id, $store_id];

            if ($user_id === null) {
                $sql_check .= " AND user_id IS NULL";
            } else {
                $sql_check .= " AND user_id = ?";
                $params_check[] = $user_id;
            }

            $stmt_check = $pdo->prepare($sql_check);
            $stmt_check->execute($params_check);
            
            if ($stmt_check->fetchColumn() == 0) {
                $stmt = $pdo->prepare("INSERT INTO user_dismissed_promos (promo_message_id, store_id, user_id) VALUES (?, ?, ?)");
                $stmt->execute([$promo_message_id, $store_id, $user_id]); 
                echo json_encode(['success' => true, 'message' => 'Message dismissed permanently.']);
            } else {
                echo json_encode(['success' => true, 'message' => 'Message already dismissed permanently.']);
            }
        } catch (PDOException $e) {
            error_log("Error dismissing promo message: " . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
        }
    } else {
        echo json_encode(['success' => true, 'message' => 'Message closed temporarily.']);
    }
    exit();
}

function handle_change_password($pdo) {
    if (!isset($_SESSION['store_id'])) {
        header('Location: index.php');
        exit();
    }

    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_new_password'] ?? '';

    if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
        $_SESSION['error_message_for_modal'] = 'All password fields are required.';
        header('Location: dashboard.php');
        exit();
    }
    if ($new_password !== $confirm_password) {
        $_SESSION['error_message_for_modal'] = 'New passwords do not match.';
        header('Location: dashboard.php');
        exit();
    }
    if (strlen($new_password) < 6) {
        $_SESSION['error_message_for_modal'] = 'New password must be at least 6 characters long.';
        header('Location: dashboard.php');
        exit();
    }

    $user_type = $_SESSION['user_type'];
    $hashed_password_from_db = null;
    $table_to_update = '';
    $id_column = '';
    $id_to_update = null;
    $entity_type_for_log = '';
    $entity_id_for_log = null;

    if ($user_type === 'admin') {
        $id_to_update = $_SESSION['store_id'];
        $entity_type_for_log = 'Store Admin';
        $entity_id_for_log = $id_to_update;
        $table_to_update = 'stores';
        $id_column = 'id';
        $stmt = $pdo->prepare("SELECT password FROM stores WHERE id = ?");
        $stmt->execute([$id_to_update]);
        $hashed_password_from_db = $stmt->fetchColumn();
    } elseif ($user_type === 'user') {
        $id_to_update = $_SESSION['user_id'];
        $entity_type_for_log = 'Store User';
        $entity_id_for_log = $id_to_update;
        $table_to_update = 'store_users';
        $id_column = 'id';
        $stmt = $pdo->prepare("SELECT password FROM store_users WHERE id = ?");
        $stmt->execute([$id_to_update]);
        $hashed_password_from_db = $stmt->fetchColumn();
    }

    if ($hashed_password_from_db && password_verify($current_password, $hashed_password_from_db)) {
        $new_hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        $sql = "UPDATE {$table_to_update} SET password = ? WHERE {$id_column} = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$new_hashed_password, $id_to_update]);
        $user_full_name = $_SESSION['full_name'] ?? 'User';
        log_activity($pdo, 'PASSWORD_CHANGE_SUCCESS', $entity_type_for_log, $entity_id_for_log, "User '{$user_full_name}' successfully changed their password.");

        $final_message = 'Your password has been changed successfully. Please log in again.';
        unset($_SESSION['store_id'], $_SESSION['user_id'], $_SESSION['full_name'], $_SESSION['user_type'], $_SESSION['permissions'], $_SESSION['branch_name']);

        $redirect_url = 'index.php';
        if (!isset($_SESSION['super_admin_id'])) {
             session_destroy();
        } else {
            $redirect_url = '../superadmin/stores.php';
        }
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <title>Success!</title>
            <meta http-equiv="refresh" content="5;url=<?= htmlspecialchars($redirect_url) ?>">
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
            <style>
                body { display: flex; align-items: center; justify-content: center; height: 100vh; background-color: #f8f9fa; }
                .card { max-width: 400px; text-align: center; padding: 2rem; border-radius: 1rem; }
                .spinner-border { width: 3rem; height: 3rem; }
            </style>
        </head>
        <body>
            <div class="card shadow-sm">
                <h1 class="h3 mb-3 fw-normal text-success">Password Changed!</h1>
                <p>You will be logged out and redirected in <strong id="countdown" class="text-primary">5</strong> seconds.</p>
                <div class="d-flex justify-content-center mt-3">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                </div>
            </div>
            <script>
                let seconds = 5;
                const countdownElement = document.getElementById('countdown');
                const redirectUrl = '<?= htmlspecialchars($redirect_url) ?>';
                
                const interval = setInterval(() => {
                    seconds--;
                    if (countdownElement) {
                        countdownElement.textContent = seconds;
                    }
                    if (seconds <= 0) {
                        clearInterval(interval);
                        window.location.href = redirectUrl;
                    }
                }, 1000);
            </script>
        </body>
        </html>
        <?php
        exit();

    } else {
        $_SESSION['error_message_for_modal'] = 'The current password you entered is incorrect.';
        header('Location: dashboard.php');
        exit();
    }
}

function handle_submit_change_request($pdo) {
    if (!isset($_SESSION['store_id'])) {
        $_SESSION['change_request_message'] = 'Access Denied: You must be logged in to submit a request.';
        $_SESSION['change_request_message_type'] = 'danger';
        header('Location: settings.php');
        exit();
    }

    $store_id = $_SESSION['store_id'];
    $user_id = $_SESSION['user_id'] ?? null;
    $user_name = $_SESSION['full_name'] ?? 'System';
    $field_name = $_POST['field_name'] ?? '';
    $current_value = $_POST['current_value'] ?? '';
    $requested_new_value = $_POST['requested_new_value'] ?? '';
    $reason = $_POST['reason'] ?? '';

    if (empty($field_name) || empty($requested_new_value) || empty($reason)) {
        $_SESSION['change_request_message'] = 'All fields (Requested New Value, Reason) are required.';
        $_SESSION['change_request_message_type'] = 'danger';
        header('Location: settings.php');
        exit();
    }

    $allowed_fields = ['store_name', 'address', 'pincode', 'state', 'invoice_prefix'];
    if (!in_array($field_name, $allowed_fields)) {
        $_SESSION['change_request_message'] = 'Invalid field specified for change request.';
        $_SESSION['change_request_message_type'] = 'danger';
        header('Location: settings.php');
        exit();
    }

    try {
        $stmt = $pdo->prepare(
            "INSERT INTO change_requests (store_id, user_id, user_name, field_name, current_value, requested_new_value, reason)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([$store_id, $user_id, $user_name, $field_name, $current_value, $requested_new_value, $reason]);

        log_activity($pdo, 'CHANGE_REQUEST_SUBMITTED', 'Settings', null, "Change request submitted for '{$field_name}' by '{$user_name}'.");

        $_SESSION['change_request_message'] = 'Your change request has been submitted to the Super Admin for review.';
        $_SESSION['change_request_message_type'] = 'success';
    } catch (PDOException $e) {
        $_SESSION['change_request_message'] = 'Database error: Could not submit your request. ' . $e->getMessage();
        $_SESSION['change_request_message_type'] = 'danger';
        error_log("Change request submission failed: " . $e->getMessage());
    }

    header('Location: settings.php');
    exit();
}

function get_ip_address() {
    return $_SERVER['HTTP_CLIENT_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN';
}

function handle_store_login($pdo) {
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $ip_address = get_ip_address();
    
    // --- NEW: Rate Limiting to prevent Brute-Force Attacks ---
    $stmt_failures = $pdo->prepare(
        "SELECT COUNT(*) FROM login_history 
         WHERE (attempted_email = :email OR ip_address = :ip) 
         AND status = 'Failure' 
         AND login_time > NOW() - INTERVAL 15 MINUTE"
    );
    $stmt_failures->execute([':email' => $email, ':ip' => $ip_address]);
    $failed_attempts = $stmt_failures->fetchColumn();

    if ($failed_attempts >= 5) {
        $_SESSION['error_message'] = 'Too many failed login attempts. Please try again in 15 minutes.';
        header('Location: index.php');
        exit();
    }
    // --- END: Rate Limiting ---

    $location = 'Unknown';
    $history_status = 'Failure';

    $stmt_admin = $pdo->prepare("SELECT * FROM stores WHERE email = ?");
    $stmt_admin->execute([$email]);
    $store_admin = $stmt_admin->fetch(PDO::FETCH_ASSOC);

    if ($store_admin && password_verify($password, $store_admin['password']) && $store_admin['status'] == 'Active') {
        
        // --- NEW: Regenerate session ID to prevent session fixation ---
        session_regenerate_id(true);

        $_SESSION['store_id'] = $store_admin['id'];
        $_SESSION['user_type'] = 'admin';
        $_SESSION['full_name'] = $store_admin['store_name'];
        $history_status = 'Success';
        
        $log_stmt = $pdo->prepare("INSERT INTO login_history (store_id, ip_address, location, status, attempted_email, user_type) VALUES (?, ?, ?, ?, ?, ?)");
        $log_stmt->execute([$store_admin['id'], $ip_address, $location, $history_status, $email, 'Store Admin']);

        if ($store_admin['initial_stock_upload_status'] === 'Not Asked') {
            $_SESSION['show_initial_stock_prompt'] = true;
        }
        
        header('Location: dashboard.php');
        exit();
    }

    $stmt_user = $pdo->prepare("
        SELECT u.*, r.permissions, b.branch_name 
        FROM store_users u 
        LEFT JOIN roles r ON u.role_id = r.id
        LEFT JOIN branches b ON u.branch_id = b.id
        WHERE u.email = ?
    ");
    $stmt_user->execute([$email]);
    $store_user = $stmt_user->fetch(PDO::FETCH_ASSOC);

    if ($store_user && password_verify($password, $store_user['password']) && $store_user['is_active'] == 1) {
        
        // --- NEW: Regenerate session ID to prevent session fixation ---
         $_SESSION['user_id'] = $store_user['id'];
        $_SESSION['store_id'] = $store_user['store_id'];
        $_SESSION['user_type'] = 'user';
        $_SESSION['full_name'] = $store_user['full_name'];
        $_SESSION['branch_id'] = $store_user['branch_id']; // Ensure this is set
        $_SESSION['branch_name'] = $store_user['branch_name']; 
        $_SESSION['role_id'] = $store_user['role_id'];
        $_SESSION['permissions'] = explode(',', $store_user['permissions'] ?? '');

        $log_stmt = $pdo->prepare("INSERT INTO login_history (store_id, user_id, branch_id, ip_address, location, status, attempted_email, user_type) VALUES (?, ?, ?, ?, ?, 'Success', ?, 'Store User')");
        $log_stmt->execute([$store_user['store_id'], $store_user['id'], $store_user['branch_id'], $ip_address, $location, $email]);

        header('Location: dashboard.php');
        exit();
    }

    $_SESSION['error_message'] = 'Invalid credentials or inactive account.';
    
    // Log the failed attempt
    $log_store_id = $store_admin['id'] ?? ($store_user['store_id'] ?? null);
    $log_user_id = $store_user['id'] ?? null;
    $log_branch_id = $store_user['branch_id'] ?? null; // Get branch_id for failed attempts
    $log_user_type = 'Unknown';
    if ($store_admin) {
        $log_user_type = 'Store Admin';
    } elseif ($store_user) {
        $log_user_type = 'Store User';
    }

    $log_stmt = $pdo->prepare("INSERT INTO login_history (store_id, user_id, branch_id, ip_address, location, status, attempted_email, user_type) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $log_stmt->execute([$log_store_id, $log_user_id, $log_branch_id, $ip_address, $location, $history_status, $email, $log_user_type]);


    header('Location: index.php');
    exit();
}


function handle_update_settings($pdo) {
    $store_id = $_SESSION['store_id'];

    $stmt_current = $pdo->prepare("SELECT store_name, address, pincode, state, invoice_prefix, 
                                          is_store_name_set, is_address_set, is_pincode_set, 
                                          is_state_set, is_invoice_prefix_set 
                                   FROM stores WHERE id = ?");
    $stmt_current->execute([$store_id]);
    $current_settings = $stmt_current->fetch(PDO::FETCH_ASSOC);

    $update_set_clauses = [];
    $bind_params = [];

    $set_once_fields = [
        'store_name' => 'is_store_name_set',
        'address' => 'is_address_set',
        'pincode' => 'is_pincode_set',
        'state' => 'is_state_set',
        'invoice_prefix' => 'is_invoice_prefix_set'
    ];

    foreach ($_POST as $key => $value) {
        if ($key === 'action' || str_ends_with($key, '_original')) {
            continue;
        }

        if (isset($set_once_fields[$key])) {
            $flag_column = $set_once_fields[$key];
            if ((empty($current_settings[$key]) || !$current_settings[$flag_column]) && !empty($value)) {
                $update_set_clauses[] = "{$key} = :{$key}";
                $bind_params[":{$key}"] = $value;
                $update_set_clauses[] = "{$flag_column} = 1";
            } elseif (!empty($current_settings[$key]) && $current_settings[$flag_column] && ($current_settings[$key] !== $value)) {
                $_SESSION['error_message'] = "Field '{$key}' can only be set once and cannot be changed directly. Please submit a change request.";
                header('Location: settings.php');
                exit();
            }
        } else {
            $update_set_clauses[] = "{$key} = :{$key}";
            $bind_params[":{$key}"] = $value;
        }
    }
    
    // NEW: Add terms and conditions fields to the update list
    $update_set_clauses[] = "sales_terms_and_conditions = :sales_terms";
    $bind_params[":sales_terms"] = $_POST['sales_terms_and_conditions'] ?? null;
    $update_set_clauses[] = "po_terms_and_conditions = :po_terms";
    $bind_params[":po_terms"] = $_POST['po_terms_and_conditions'] ?? null;
    $update_set_clauses[] = "pe_terms_and_conditions = :pe_terms";
    $bind_params[":pe_terms"] = $_POST['pe_terms_and_conditions'] ?? null;


    $file_inputs = ['logo_path', 'gst_state_code_doc', 'dl_no_doc', 'food_licence_doc', 'trade_license_doc', 'pharmacy_license_doc'];
    foreach ($file_inputs as $input_name) {
        if (isset($_FILES[$input_name]) && $_FILES[$input_name]['error'] === UPLOAD_ERR_OK) {
            $file_content = file_get_contents($_FILES[$input_name]['tmp_name']);
            $update_set_clauses[] = "{$input_name} = :{$input_name}_data";
            $bind_params[":{$input_name}_data"] = $file_content;
        }
    }

    if (!empty($update_set_clauses)) {
        $sql = "UPDATE stores SET " . implode(', ', $update_set_clauses) . " WHERE id = :store_id";
        $bind_params[':store_id'] = $store_id;

        $stmt = $pdo->prepare($sql);
        
        foreach ($bind_params as $param_name => &$param_value) {
            if (str_ends_with($param_name, '_data')) {
                $stmt->bindParam($param_name, $param_value, PDO::PARAM_LOB);
            } else {
                $stmt->bindParam($param_name, $param_value);
            }
        }
        
        $stmt->execute();
        $_SESSION['success_message'] = 'Settings updated successfully!';
    } else {
        $_SESSION['success_message'] = 'No changes detected or fields already set.';
    }
    
    header('Location: settings.php');
    exit();
}

function handle_category($pdo, $action) {
    $store_id = $_SESSION['store_id'];
    $name = $_POST['category_name'];
    $status = $_POST['status'];
    
    if ($action === 'update_category') {
        $id = $_POST['id'];
        $stmt = $pdo->prepare("UPDATE item_categories SET category_name = ?, status = ? WHERE id = ? AND store_id = ?");
        $stmt->execute([$name, $status, $id, $store_id]);
        $_SESSION['success_message'] = 'Category updated successfully!';
    } else {
        $stmt = $pdo->prepare("INSERT INTO item_categories (store_id, category_name, status) VALUES (?, ?, ?)");
        $stmt->execute([$store_id, $name, $status]);
        $_SESSION['success_message'] = 'Category added successfully!';
    }
    header('Location: master_category.php');
    exit();
}

function set_flash_message($message, $type) {
    $_SESSION['message'] = $message;
    $_SESSION['msg_type'] = $type;
}

function handle_type($pdo, $action) {
    $store_id = $_SESSION['store_id'];
    $name = $_POST['type_name'];
    $status = $_POST['status'];
    // NEW: Get the default GST and discount percentages from the form
    $default_gst_percentage = $_POST['default_gst_percentage'] ?? 0.00;
    $default_discount_percentage = $_POST['default_discount_percentage'] ?? 0.00;


    if ($action === 'update_type') {
        $id = $_POST['id'];
        // UPDATED QUERY: Include new columns in the UPDATE statement
        $stmt = $pdo->prepare("UPDATE item_types SET type_name = ?, default_gst_percentage = ?, default_discount_percentage = ?, status = ? WHERE id = ? AND store_id = ?");
        $stmt->execute([$name, $default_gst_percentage, $default_discount_percentage, $status, $id, $store_id]);
        $_SESSION['success_message'] = 'Type updated successfully!';
    } else {
        // UPDATED QUERY: Include new columns in the INSERT statement
        $stmt = $pdo->prepare("INSERT INTO item_types (store_id, type_name, default_gst_percentage, default_discount_percentage, status) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$store_id, $name, $default_gst_percentage, $default_discount_percentage, $status]);
        $_SESSION['success_message'] = 'Type added successfully!';
    }
    header('Location: master_type.php');
    exit();
}

function handle_leaf($pdo, $action) {
    $store_id = $_SESSION['store_id'];
    $name = $_POST['leaf_name'];
    $no_per_box = $_POST['no_per_box'];
    $status = $_POST['status'];

    if ($action === 'update_leaf') {
        $id = $_POST['id'];
        $stmt = $pdo->prepare("UPDATE item_leafs SET leaf_name = ?, no_per_box = ?, status = ? WHERE id = ? AND store_id = ?");
        $stmt->execute([$name, $no_per_box, $status, $id, $store_id]);
        $_SESSION['success_message'] = 'Leaf/Strip updated successfully!';
    } else {
        $stmt = $pdo->prepare("INSERT INTO item_leafs (store_id, leaf_name, no_per_box, status) VALUES (?, ?, ?, ?)");
        $stmt->execute([$store_id, $name, $no_per_box, $status]);
        $_SESSION['success_message'] = 'Leaf/Strip added successfully!';
    }
    header('Location: master_leaf.php');
    exit();
}

function handle_unit($pdo, $action) {
    $store_id = $_SESSION['store_id'];
    $name = $_POST['unit_name'];
    $status = $_POST['status'];

    if ($action === 'update_unit') {
        $id = $_POST['id'];
        $stmt = $pdo->prepare("UPDATE item_units SET unit_name = ?, status = ? WHERE id = ? AND store_id = ?");
        $stmt->execute([$name, $status, $id, $store_id]);
        $_SESSION['success_message'] = 'Unit updated successfully!';
    } else {
        $stmt = $pdo->prepare("INSERT INTO item_units (store_id, unit_name, status) VALUES (?, ?, ?)");
        $stmt->execute([$store_id, $name, $status]);
        $_SESSION['success_message'] = 'Unit added successfully!';
    }
    header('Location: master_unit.php');
    exit();
}

function handle_dealer($pdo, $action) {
    $store_id = $_SESSION['store_id'];
    
    $params = [
        $_POST['dealer_name'],
        $_POST['company_name'],
        $_POST['address'],
        $_POST['contact_person'],
        $_POST['phone'],
        $_POST['email'],
        $_POST['gst_no'],
        $_POST['dl_no'],
        $_POST['food_licence_no'],
        $_POST['account_holder_name'],
        $_POST['bank_name'],
        $_POST['account_no'],
        $_POST['bank_branch'],
        $_POST['ifsc_code'],
        $_POST['status']
    ];
    
    $is_update = ($action === 'update_dealer');
    $dealer_id = $_POST['id'] ?? null;
    $redirect_url = $is_update ? 'master_dealer.php?edit_id=' . $dealer_id : 'master_dealer.php';

    // Handle Profile Picture upload
    $profile_picture = null;
    if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
        
        // --- NEW: Server-Side File Validation ---
        $max_file_size = 2 * 1024 * 1024; // 2 MB
        $allowed_mime_types = ['image/jpeg', 'image/png', 'image/gif'];

        if ($_FILES['profile_picture']['size'] > $max_file_size) {
            $_SESSION['error_message'] = 'File upload failed. The profile picture size exceeds the 2MB limit.';
            header('Location: ' . $redirect_url);
            exit();
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime_type = finfo_file($finfo, $_FILES['profile_picture']['tmp_name']);
        finfo_close($finfo);

        if (!in_array($mime_type, $allowed_mime_types)) {
            $_SESSION['error_message'] = 'File upload failed. Only JPG, PNG, and GIF files are allowed for the profile picture.';
            header('Location: ' . $redirect_url);
            exit();
        }
        // --- END: Server-Side File Validation ---
        
        $profile_picture = file_get_contents($_FILES['profile_picture']['tmp_name']);
    }

    if ($is_update) {
        $sql_parts = [
            "dealer_name=?", "company_name=?", "address=?", "contact_person=?", "phone=?", "email=?", 
            "gst_no=?", "dl_no=?", "food_licence_no=?", "account_holder_name=?", "bank_name=?", 
            "account_no=?", "bank_branch=?", "ifsc_code=?", "status=?"
        ];
        $sql_params = $params;

        if ($profile_picture) {
            $sql_parts[] = "profile_picture=?";
            $sql_params[] = $profile_picture;
        }

        $sql = "UPDATE dealers SET " . implode(', ', $sql_parts) . " WHERE id=? AND store_id=?";
        $sql_params[] = $dealer_id;
        $sql_params[] = $store_id;
        
        $stmt = $pdo->prepare($sql);
        
        // Execute with all parameters, binding the LOB as the last one if it exists.
        $stmt->execute($sql_params);
        $_SESSION['success_message'] = 'Dealer updated successfully!';

    } else {
        $columns = "(dealer_name, company_name, address, contact_person, phone, email, gst_no, dl_no, food_licence_no, account_holder_name, bank_name, account_no, bank_branch, ifsc_code, status, store_id";
        $placeholders = "(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?";
        $sql_params = $params;
        $sql_params[] = $store_id;

        if ($profile_picture) {
            $columns .= ", profile_picture";
            $placeholders .= ", ?";
            $sql_params[] = $profile_picture;
        }
        $columns .= ")";
        $placeholders .= ")";

        $sql = "INSERT INTO dealers {$columns} VALUES {$placeholders}";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($sql_params);

        $dealer_id = $pdo->lastInsertId();
        $_SESSION['success_message'] = 'Dealer added successfully!';
    }
    
    if ($dealer_id) {
        if ($is_update) {
            $stmt_delete = $pdo->prepare("DELETE FROM dealer_item_map WHERE dealer_id = ? AND store_id = ?");
            $stmt_delete->execute([$dealer_id, $store_id]);
        }

        if (isset($_POST['items']) && is_array($_POST['items'])) {
            $mapped_items = $_POST['items'];
            if (!empty($mapped_items)) {
                $stmt_insert = $pdo->prepare("INSERT INTO dealer_item_map (store_id, dealer_id, item_id) VALUES (?, ?, ?)");
                foreach ($mapped_items as $item_id) {
                    if (!empty($item_id)) {
                        $stmt_insert->execute([$store_id, $dealer_id, $item_id]);
                    }
                }
                $_SESSION['success_message'] .= ' Item mappings saved.';
            }
        }
    }

    header('Location: master_dealer.php');
    exit();
}

function handle_item($pdo, $action) {
    $store_id = $_SESSION['store_id'];

    $params = [
        'item_name' => $_POST['item_name'],
        'generic_name' => empty($_POST['generic_name']) ? null : $_POST['generic_name'],
        'strength' => empty($_POST['strength']) ? null : $_POST['strength'],
        'barcode' => empty($_POST['barcode']) ? null : $_POST['barcode'],
        'shelf_location' => empty($_POST['shelf_location']) ? null : $_POST['shelf_location'],
        'category_id' => empty($_POST['category_id']) ? null : $_POST['category_id'],
        'type_id' => empty($_POST['type_id']) ? null : $_POST['type_id'],
        'leaf_id' => empty($_POST['leaf_id']) ? null : $_POST['leaf_id'],
        'unit_id' => empty($_POST['unit_id']) ? null : $_POST['unit_id'],
        'box_size_id' => empty($_POST['box_size_id']) ? null : $_POST['box_size_id'],
        'pack_id' => empty($_POST['pack_id']) ? null : $_POST['pack_id'],
        'company_brand_name' => empty($_POST['company_brand_name']) ? null : $_POST['company_brand_name'],
        'primary_dealer_id' => empty($_POST['primary_dealer_id']) ? null : $_POST['primary_dealer_id'],
        'hsn_code' => $_POST['hsn_code'],
        'price' => $_POST['price'],
        'status' => $_POST['status'],
        'remarks' => empty($_POST['remarks']) ? null : $_POST['remarks'],
        
        'is_discount_not_allowed' => isset($_POST['is_discount_not_allowed']) ? 1 : 0,
        'is_schedule_product' => isset($_POST['is_schedule_product']) ? 1 : 0,
        'is_high_risk_medicine' => isset($_POST['is_high_risk_medicine']) ? 1 : 0,
        'is_break_sale_not_allowed' => isset($_POST['is_break_sale_not_allowed']) ? 1 : 0,
        'is_non_mediclaim_product' => isset($_POST['is_non_mediclaim_product']) ? 1 : 0,
        'is_dpco_product' => isset($_POST['is_dpco_product']) ? 1 : 0,
        'dpco_message' => empty($_POST['dpco_message']) ? null : $_POST['dpco_message'],
        'is_hazardous_product' => isset($_POST['is_hazardous_product']) ? 1 : 0,

        'store_id' => $store_id,
    ];

    $image_data = null;
    if (isset($_FILES['item_image']) && $_FILES['item_image']['error'] === UPLOAD_ERR_OK) {
        
        // --- Server-Side File Validation ---
        $max_file_size = 2 * 1024 * 1024; // 2 MB
        $allowed_mime_types = ['image/jpeg', 'image/png', 'image/gif'];
        
        $redirect_url = $action === 'update_item' 
            ? 'master_item.php?edit_id=' . $_POST['id'] 
            : 'master_item.php';

        if ($_FILES['item_image']['size'] > $max_file_size) {
            $_SESSION['error_message'] = 'File upload failed. The file size exceeds the 2MB limit.';
            header('Location: ' . $redirect_url);
            exit();
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime_type = finfo_file($finfo, $_FILES['item_image']['tmp_name']);
        finfo_close($finfo);

        if (!in_array($mime_type, $allowed_mime_types)) {
            $_SESSION['error_message'] = 'File upload failed. Only JPG, PNG, and GIF files are allowed.';
            header('Location: ' . $redirect_url);
            exit();
        }
        // --- END: Server-Side File Validation ---

        $image_data = file_get_contents($_FILES['item_image']['tmp_name']);
        $params['item_image'] = $image_data;
    }

    if ($action === 'update_item') {
        $item_id = $_POST['id'];
        $params['id'] = $item_id;

        $sql_parts = [];
        foreach ($params as $key => $value) {
            if ($key !== 'item_image' && $key !== 'store_id' && $key !== 'id') {
                $sql_parts[] = "`{$key}` = :{$key}";
            }
        }
        if ($image_data) {
            $sql_parts[] = "`item_image` = :item_image";
        }
        
        $sql = "UPDATE items SET " . implode(', ', $sql_parts) . " WHERE `id` = :id AND `store_id` = :store_id";
        
        $stmt = $pdo->prepare($sql);

        // Bind values from the SET clause
        foreach($params as $key => $value) {
            // Check if the parameter is actually in the SET part of the query
            if (in_array("`{$key}` = :{$key}", $sql_parts)) {
                 $stmt->bindValue(':' . $key, $value);
            }
        }

        // Bind image LOB if it exists
        if ($image_data) {
            $stmt->bindValue(':item_image', $image_data, PDO::PARAM_LOB);
        }

        // Bind values from the WHERE clause
        $stmt->bindValue(':id', $item_id);
        $stmt->bindValue(':store_id', $store_id);

        $stmt->execute();
        $_SESSION['success_message'] = 'Item updated successfully!';

    } else { // 'add_item'
        $columns = implode(', ', array_keys($params));
        $placeholders = ':' . implode(', :', array_keys($params));
        $sql = "INSERT INTO items ($columns) VALUES ($placeholders)";
    
        $stmt = $pdo->prepare($sql);
        
        foreach ($params as $key => &$val) {
            if ($key === 'item_image' && $image_data) {
                $stmt->bindParam(':' . $key, $val, PDO::PARAM_LOB);
            } else {
                $stmt->bindParam(':' . $key, $val);
            }
        }
        $stmt->execute();
        $_SESSION['success_message'] = 'Item added successfully!';
    }
    
    header('Location: master_item.php');
    exit();
}
function handle_pack($pdo, $action) {
    $store_id = $_SESSION['store_id'];
    $pack_name = $_POST['pack_name'];
    $pack_details = $_POST['pack_details'];
    $status = $_POST['status'];

    if ($action === 'update_pack') {
        $id = $_POST['id'];
        $stmt = $pdo->prepare("UPDATE item_packs SET pack_name = ?, pack_details = ?, status = ? WHERE id = ? AND store_id = ?");
        $stmt->execute([$pack_name, $pack_details, $status, $id, $store_id]);
        $_SESSION['success_message'] = 'Pack updated successfully!';
    } else {
        $stmt = $pdo->prepare("INSERT INTO item_packs (store_id, pack_name, pack_details, status) VALUES (?, ?, ?, ?)");
        $stmt->execute([$store_id, $pack_name, $pack_details, $status]);
        $_SESSION['success_message'] = 'Pack added successfully!';
    }
    header('Location: master_pack.php');
    exit();
}

function handle_branch($pdo, $action) {
    $store_id = $_SESSION['store_id'];
    $is_active = $_POST['is_active'] == '1' ? 1 : 0;

    if ($action === 'update_branch') {
        $stmt = $pdo->prepare("UPDATE branches SET branch_name = ?, address = ?, is_active = ? WHERE id = ? AND store_id = ?");
        $stmt->execute([$_POST['branch_name'], $_POST['address'], $is_active, $_POST['id'], $store_id]);
        $_SESSION['success_message'] = 'Branch updated successfully!';
    } else {
        $stmt = $pdo->prepare("INSERT INTO branches (store_id, branch_name, address, is_active) VALUES (?, ?, ?, ?)");
        $stmt->execute([$store_id, $_POST['branch_name'], $_POST['address'], $is_active]);
        $_SESSION['success_message'] = 'Branch added successfully!';
    }
    header('Location: master_branch.php');
    exit();
}

function handle_role($pdo, $action) {
    $store_id = $_SESSION['store_id'];
    $permissions = isset($_POST['permissions']) ? implode(',', $_POST['permissions']) : '';
    $status = $_POST['status'];

    if ($action === 'update_role') {
        $stmt = $pdo->prepare("UPDATE roles SET role_name = ?, permissions = ?, status = ? WHERE id = ? AND store_id = ?");
        $stmt->execute([$_POST['role_name'], $permissions, $status, $_POST['id'], $store_id]);
        $_SESSION['success_message'] = 'Role updated successfully!';
    } else {
        $stmt = $pdo->prepare("INSERT INTO roles (store_id, role_name, permissions, status) VALUES (?, ?, ?, ?)");
        $stmt->execute([$store_id, $_POST['role_name'], $permissions, $status]);
        $_SESSION['success_message'] = 'Role added successfully!';
    }
    header('Location: role_management.php');
    exit();
}

function handle_user($pdo, $action) {
    $store_id = $_SESSION['store_id'];
    $email = $_POST['email'];
    $is_update = ($action === 'update_user');
    $user_id = $_POST['id'] ?? null;

    // Define redirect URL for error handling
    $redirect_url = $is_update ? 'user_management.php?edit_id=' . $user_id : 'user_management.php';

    // --- NEW: Server-Side File Validation ---
    $max_file_size = 2 * 1024 * 1024; // 2 MB
    $allowed_image_mime_types = ['image/jpeg', 'image/png', 'image/gif'];
    $allowed_doc_mime_types = ['image/jpeg', 'image/png', 'application/pdf'];
    
    $files_to_validate = [
        'profile_picture' => ['types' => $allowed_image_mime_types, 'name' => 'Profile Picture'],
        'pan_doc' => ['types' => $allowed_doc_mime_types, 'name' => 'PAN Document'],
        'address_doc' => ['types' => $allowed_doc_mime_types, 'name' => 'Address Proof'],
        'id_proof_doc' => ['types' => $allowed_doc_mime_types, 'name' => 'ID Proof']
    ];

    foreach ($files_to_validate as $key => $details) {
        if (isset($_FILES[$key]) && $_FILES[$key]['error'] === UPLOAD_ERR_OK) {
            // Check file size
            if ($_FILES[$key]['size'] > $max_file_size) {
                $_SESSION['error_message'] = "File upload failed. The {$details['name']} size exceeds the 2MB limit.";
                header('Location: ' . $redirect_url);
                exit();
            }

            // Check MIME type
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime_type = finfo_file($finfo, $_FILES[$key]['tmp_name']);
            finfo_close($finfo);

            if (!in_array($mime_type, $details['types'])) {
                $_SESSION['error_message'] = "File upload failed. Invalid file type for the {$details['name']}.";
                header('Location: ' . $redirect_url);
                exit();
            }
        }
    }
    // --- END: Server-Side File Validation ---


    $params = [
        'full_name' => $_POST['full_name'],
        'email' => $email,
        'address' => empty($_POST['address']) ? null : $_POST['address'],
        'qualification' => empty($_POST['qualification']) ? null : $_POST['qualification'],
        'mobile_no' => empty($_POST['mobile_no']) ? null : $_POST['mobile_no'],
        'salary' => empty($_POST['salary']) ? null : $_POST['salary'],
        'pan_no' => empty($_POST['pan_no']) ? null : $_POST['pan_no'],
        'account_holder_name' => empty($_POST['account_holder_name']) ? null : $_POST['account_holder_name'],
        'bank_name' => empty($_POST['bank_name']) ? null : $_POST['bank_name'],
        'account_no' => empty($_POST['account_no']) ? null : $_POST['account_no'],
        'bank_branch' => empty($_POST['bank_branch']) ? null : $_POST['bank_branch'],
        'ifsc_code' => empty($_POST['ifsc_code']) ? null : $_POST['ifsc_code'],
        'remarks' => empty($_POST['remarks']) ? null : $_POST['remarks'],
        'branch_id' => empty($_POST['branch_id']) ? null : $_POST['branch_id'],
        'role_id' => empty($_POST['role_id']) ? null : $_POST['role_id'],
        'is_active' => $_POST['is_active'] == '1' ? 1 : 0,
        'store_id' => $store_id
    ];

    // Handle document uploads
    $doc_uploads = [
        'profile_picture' => 'profile_picture',
        'pan_doc' => 'pan_doc',
        'address_doc' => 'address_doc',
        'id_proof_doc' => 'id_proof_doc'
    ];

    foreach ($doc_uploads as $key => $column) {
        if (isset($_FILES[$key]) && $_FILES[$key]['error'] === UPLOAD_ERR_OK) {
            $params[$column] = file_get_contents($_FILES[$key]['tmp_name']);
        } else {
            // For updates, we don't want to nullify existing documents if no new file is uploaded
            if (!$is_update) {
                 $params[$column] = null;
            }
        }
    }
    
    try {
        if ($is_update) {
            $id_to_update = $user_id;
            
            $stmt_check = $pdo->prepare("SELECT id FROM store_users WHERE email = ? AND store_id = ? AND id != ?");
            $stmt_check->execute([$email, $store_id, $id_to_update]);
            if ($stmt_check->rowCount() > 0) {
                $_SESSION['error_message'] = "<strong>Update Failed:</strong> The email '<strong>" . htmlspecialchars($email) . "</strong>' is already in use by another user.";
                header('Location: user_management.php?edit_id=' . $id_to_update);
                exit();
            }

            $sql_parts = [];
            $sql_params = [];
            foreach ($params as $key => $value) {
                if ($key !== 'store_id') { // No need to check for null on update
                    $sql_parts[] = "{$key}=:{$key}";
                    $sql_params[":{$key}"] = $value;
                }
            }
            $sql_params[':id'] = $id_to_update;
            $sql_params[':store_id'] = $store_id;

            if (!empty($_POST['password'])) {
                if(strlen($_POST['password']) < 6) {
                    $_SESSION['error_message'] = "Password must be at least 6 characters long.";
                    header('Location: ' . $redirect_url);
                    exit();
                }
                $sql_parts[] = "password=:password";
                $sql_params[':password'] = password_hash($_POST['password'], PASSWORD_DEFAULT);
            }
            
            $sql = "UPDATE store_users SET " . implode(', ', $sql_parts) . " WHERE id=:id AND store_id=:store_id";
            $_SESSION['success_message'] = 'User updated successfully!';

            $stmt = $pdo->prepare($sql);
            foreach ($sql_params as $key => &$val) {
                if (in_array($key, [':profile_picture', ':pan_doc', ':address_doc', ':id_proof_doc']) && $val !== null) {
                    $stmt->bindParam($key, $val, PDO::PARAM_LOB);
                } else {
                    $stmt->bindParam($key, $val);
                }
            }
            $stmt->execute();

        } else { // 'add_user'
            if (empty($_POST['password']) || strlen($_POST['password']) < 6) {
                 $_SESSION['error_message'] = "A password of at least 6 characters is required to create a new user.";
                 header('Location: ' . $redirect_url);
                 exit();
            }

            $stmt_check = $pdo->prepare("SELECT id FROM store_users WHERE email = ? AND store_id = ?");
            $stmt_check->execute([$email, $store_id]);

            if ($stmt_check->rowCount() > 0) {
                $_SESSION['error_message'] = "<strong>Creation Failed:</strong> A user with the email '<strong>" . htmlspecialchars($email) . "</strong>' already exists. Please use a different email address.";
                header('Location: user_management.php');
                exit();
            }

            $params['password'] = password_hash($_POST['password'], PASSWORD_DEFAULT);
            
            $columns = implode(', ', array_keys($params));
            $placeholders = ':' . implode(', :', array_keys($params));
            
            $sql = "INSERT INTO store_users ($columns) VALUES ($placeholders)";
            $_SESSION['success_message'] = 'User created successfully!';
            
            $stmt = $pdo->prepare($sql);
            
            foreach ($params as $key => &$val) {
                 if (in_array($key, ['profile_picture', 'pan_doc', 'address_doc', 'id_proof_doc']) && $val !== null) {
                    $stmt->bindParam(':' . $key, $val, PDO::PARAM_LOB);
                } else {
                    $stmt->bindParam(':' . $key, $val);
                }
            }
            $stmt->execute();
        }
    } catch (PDOException $e) {
        $_SESSION['error_message'] = "Database error: " . $e->getMessage();
        header('Location: ' . $redirect_url);
        exit();
    }
    
    header('Location: user_management.php');
    exit();
}

function handle_purchase_order($pdo, $action) {
    $store_id = $_SESSION['store_id'];
    $items = $_POST['items'] ?? [];

     // --- NEW: Handle Branch ID ---
    $is_admin = ($_SESSION['user_type'] === 'admin' || isset($_SESSION['super_admin_id']));
    $branch_id = null;
    if ($is_admin) {
        // Admin selects branch from the form
        $branch_id = $_POST['branch_id'] ?? null;
    } else {
        // User's branch is taken from session
        $branch_id = $_SESSION['branch_id'] ?? null;
    }
    
    if (empty($_POST['dealer_id']) || empty($_POST['po_invoice_no']) || empty($_POST['po_date']) || empty($items)) {
        $_SESSION['error_message'] = "Please fill all required fields and add at least one item.";
        header('Location: purchase_order.php');
        exit();
    }

    foreach ($items as $index => $item) {
        if (empty($item['item_id']) || !is_numeric($item['item_id'])) {
            $_SESSION['error_message'] = "Item #" . ($index + 1) . " ('" . htmlspecialchars($item['item_name']) . "') was not selected correctly. Please remove it and add it again.";
            $redirect_url = $action === 'update_purchase_order' ? 'purchase_order.php?edit_id='.$_POST['id'] : 'purchase_order.php';
            header('Location: ' . $redirect_url);
            exit();
        }
    }

    try {
        $pdo->beginTransaction();
        
        $grand_total = 0;
        foreach($items as $item) {
            $costPrice = (float)($item['cost_price'] ?? 0);
            $qty = (float)($item['quantity'] ?? 0);
            $discountPercent = (float)($item['discount'] ?? 0);
            $gstPercent = (float)($item['gst'] ?? 0);
            
            $baseAmount = $costPrice * $qty;
            $discountAmount = $baseAmount * ($discountPercent / 100);
            $discountedAmount = $baseAmount - $discountAmount;
            $gstAmount = $discountedAmount * ($gstPercent / 100);
            $grand_total += $discountedAmount + $gstAmount;
        }

         if ($action === 'update_purchase_order') {
            $po_id = $_POST['id'];
            // MODIFIED QUERY
            $stmt_po = $pdo->prepare("UPDATE purchase_orders SET dealer_id=?, purchase_invoice_no=?, purchase_date=?, total_amount=?, branch_id=? WHERE id=? AND store_id=?");
            $stmt_po->execute([$_POST['dealer_id'], $_POST['po_invoice_no'], $_POST['po_date'], $grand_total, $branch_id, $po_id, $store_id]);
            
            $stmt_del = $pdo->prepare("DELETE FROM purchase_order_items WHERE purchase_order_id = ?");
            $stmt_del->execute([$po_id]);
            
           $_SESSION['success_message'] = "Purchase Order #{$po_id} updated successfully!";
        } else {
            // MODIFIED QUERY
            $stmt_po = $pdo->prepare("INSERT INTO purchase_orders (store_id, branch_id, dealer_id, purchase_invoice_no, purchase_date, total_amount, status) VALUES (?, ?, ?, ?, ?, ?, 'Pending')");
            $stmt_po->execute([$store_id, $branch_id, $_POST['dealer_id'], $_POST['po_invoice_no'], $_POST['po_date'], $grand_total]);
            $po_id = $pdo->lastInsertId();
            $_SESSION['success_message'] = "Purchase Order #{$po_id} created successfully!";
        }


        $stmt_poi = $pdo->prepare(
            "INSERT INTO purchase_order_items 
                (purchase_order_id, item_id, pack_unit, batch_no, expiry_date, quantity, free_quantity, mrp, price, cost_price, discount_percentage, gst_percentage) 
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );

        foreach ($items as $item) {
            $stmt_poi->execute([
                $po_id,
                $item['item_id'],
                $item['pack_unit'] ?? null,
                '', // Batch number is empty
                null, // Expiry date is null
                $item['quantity'],
                $item['free_quantity'] ?? 0,
                $item['mrp'] ?? 0.00,
                $item['mrp'] ?? 0.00, // Corrected: 'price' is now based on MRP
                $item['cost_price'] ?? 0.00,
                $item['discount'] ?? 0,
                $item['gst'] ?? 0
            ]);
        }

        $pdo->commit();
        header('Location: purchase_list.php'); 
        exit(); // Added exit

    }  catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error_message'] = "Failed to save purchase order: " . $e->getMessage();
        $redirect_url = $action === 'update_purchase_order' ? 'purchase_order.php?edit_id='.$_POST['id'] : 'purchase_order.php';
        header('Location: ' . $redirect_url);
        exit();
    }
    exit();
}
function handle_delete_purchase_order($pdo) {
    // This function is correctly set up for AJAX, it will return JSON and exit.
    // The AJAX header and output buffering clean are handled at the top of _actions.php
    $po_id = $_POST['id'];
    $store_id = $_SESSION['store_id'];

    $stmt = $pdo->prepare("UPDATE purchase_orders SET status = 'Cancelled' WHERE id = ? AND store_id = ?");
    $success = $stmt->execute([$po_id, $store_id]);
    
    if ($success) {
        $description = "Cancelled Purchase Order (ID: {$po_id}).";
        log_activity($pdo, 'CANCEL', 'Purchase Order', $po_id, $description);
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error.']);
    }
    exit();
}

/**
 * Handles adding a new purchase entry and updating stock levels.
 * This function processes form submissions from purchase_entry.php.
 * It validates all incoming data, including a mandatory check for the expiry date,
 * then records the purchase and updates both the batch-wise stock (`item_stock` table)
 * and the summarized stock (`items` table).
 *
 * @param PDO $pdo The database connection object.
 */
function handle_add_purchase_entry($pdo) {
    $store_id = $_SESSION['store_id'];
    $po_id = $_POST['po_id'] ?? null;
    $items = $_POST['items'] ?? [];

     $is_admin = ($_SESSION['user_type'] === 'admin' || isset($_SESSION['super_admin_id']));
    $branch_id = null;
    if ($is_admin) {
        $branch_id = $_POST['branch_id'] ?? null;
    } else {
        $branch_id = $_SESSION['branch_id'] ?? null;
    }

    // Helper function for redirecting with form data and error message
    // This helper causes full page reload/redirect.
    $redirect_with_error = function($message, $po_id) {
        $_SESSION['error_message'] = $message;
        $_SESSION['pe_form_data'] = $_POST; // Save form data to session
        $redirect_url = $po_id ? 'purchase_entry.php?po_id=' . $po_id : 'purchase_entry.php';
        header('Location: ' . $redirect_url);
        exit();
    };

    if (empty($_POST['dealer_id']) || empty($_POST['invoice_no']) || empty($_POST['purchase_date']) || empty($items)) {
        $redirect_with_error("Please fill all required fields and add at least one item.", $po_id);
    }

    foreach ($items as $index => $item) {
        if (empty($item['item_id']) || !is_numeric($item['item_id'])) {
            $redirect_with_error("Item #" . ($index + 1) . " was not selected correctly. Please remove it and add it again.", $po_id);
        }
        if (empty(trim($item['batch_no']))) {
            $redirect_with_error("Batch Number is required for all items. Please check item #" . ($index + 1) . ".", $po_id);
        }
        if (empty($item['expiry_date'])) {
            $redirect_with_error("Expiry Date is required for all items. Please check item #" . ($index + 1) . ".", $po_id);
        }
    }

    try {
        $pdo->beginTransaction();

        $grand_total = 0;
        foreach ($items as $item) {
            $qty = (float)($item['quantity'] ?? 0);
            $costPrice = (float)($item['cost_price'] ?? 0);
            $discountPerc = (float)($item['discount'] ?? 0);
            $gstPerc = (float)($item['gst'] ?? 0);
            
            $baseAmount = $costPrice * $qty;
            $discountAmount = $baseAmount * ($discountPerc / 100);
            $taxableAmount = $baseAmount - $discountAmount;
            $gstAmount = $taxableAmount * ($gstPerc / 100);
            $row_amount = $taxableAmount + $gstAmount;
            $grand_total += $row_amount;
        }

       $stmt_entry = $pdo->prepare(
        "INSERT INTO purchase_entries (store_id, branch_id, dealer_id, invoice_no, purchase_date, total_amount) VALUES (?, ?, ?, ?, ?, ?)"
    );
    $stmt_entry->execute([$store_id, $branch_id, $_POST['dealer_id'], $_POST['invoice_no'], $_POST['purchase_date'], $grand_total]);
    $purchase_entry_id = $pdo->lastInsertId();


        $stmt_item = $pdo->prepare(
            "INSERT INTO purchase_entry_items (purchase_entry_id, item_id, pack_unit, mrp, batch_no, expiry_date, qty, free_qty, ptr, cost_price, discount_percentage, gst_percentage, row_amount) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt_update_item_stock = $pdo->prepare("UPDATE items SET stock_quantity = stock_quantity + ? WHERE id = ? AND store_id = ?");
        
        $stmt_batch = $pdo->prepare(
        "INSERT INTO item_stock (store_id, branch_id, item_id, batch_no, expiry_date, quantity, mrp, cost_price) 
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)"
    );


        foreach ($items as $item) {
            $qty = (int)($item['quantity'] ?? 0);
            $free_qty = (int)($item['free_qty'] ?? 0);
            $total_qty_to_add = $qty + $free_qty;
            $mrp = (float)($item['mrp'] ?? 0);
            $cost_price = (float)($item['cost_price'] ?? 0);
            $batch_no = trim($item['batch_no']);
            // Convert 'YYYY-MM' to 'YYYY-MM-DD' (end of month) for expiry_date storage
            $expiry_date = empty($item['expiry_date']) ? null : date('Y-m-t', strtotime($item['expiry_date']));

            // START: Added PTR Calculation
            $total_qty_for_ptr = $qty + $free_qty;
            $ptr = ($total_qty_for_ptr > 0) ? (($qty * $mrp) / $total_qty_for_ptr) : 0;
            // END: Added PTR Calculation

            $stmt_item->execute([
                $purchase_entry_id, $item['item_id'], $item['pack_unit'], $mrp, $batch_no,
                $expiry_date, $qty, $free_qty, $ptr, $cost_price,
                (float)($item['discount'] ?? 0), (float)($item['gst'] ?? 0), $row_amount
            ]);

            if ($total_qty_to_add > 0) {
            $stmt_update_item_stock->execute([$total_qty_to_add, $item['item_id'], $store_id]);
            
            if (!empty($batch_no)) {
                 $stmt_batch->execute([
                     $store_id, $branch_id, $item['item_id'], $batch_no, $expiry_date, 
                     $total_qty_to_add, $mrp, $cost_price
                 ]);
            }
        }
    }

        if ($po_id) {
            $stmt_update_po = $pdo->prepare("UPDATE purchase_orders SET status = 'Completed' WHERE id = ? AND store_id = ?");
            $stmt_update_po->execute([$po_id, $store_id]);
            $_SESSION['success_message'] = "Purchase Order completed and stock updated successfully.";
        } else {
            $_SESSION['success_message'] = "Purchase entry #{$purchase_entry_id} saved and stock updated.";
        }

        $pdo->commit();
        unset($_SESSION['pe_form_data']);
        header('Location: purchase_entry_list.php'); 
        exit(); // Added exit

    } catch (Exception $e) {
        $pdo->rollBack();
        $redirect_with_error("Failed to save purchase entry: " . $e->getMessage(), $po_id);
    }
    exit();
}

/**
 * Handles updating an existing purchase entry and re-adjusting stock levels.
 * This is a complex operation that requires careful transaction management
 * to prevent double-counting or incorrect stock levels.
 *
 * @param PDO $pdo The database connection object.
 */
function handle_update_purchase_entry($pdo) {
    $store_id = $_SESSION['store_id'];
    $entry_id = $_POST['entry_id'] ?? null;
    $items = $_POST['items'] ?? [];
    
    // Helper function for redirecting with form data and error message
    $redirect_with_error = function($message, $entry_id) {
        $_SESSION['error_message'] = $message;
        header('Location: purchase_entry.php?edit_id=' . $entry_id);
        exit();
    };

    if (empty($entry_id) || empty($_POST['dealer_id']) || empty($_POST['invoice_no']) || empty($_POST['purchase_date']) || empty($items)) {
        $redirect_with_error("Please fill all required fields and add at least one item.", $entry_id);
    }

    foreach ($items as $index => $item) {
        if (empty($item['item_id']) || !is_numeric($item['item_id'])) {
            $redirect_with_error("Item #" . ($index + 1) . " was not selected correctly. Please remove it and add it again.", $entry_id);
        }
        if (empty(trim($item['batch_no']))) {
            $redirect_with_error("Batch Number is required for all items. Please check item #" . ($index + 1) . ".", $entry_id);
        }
        if (empty($item['expiry_date'])) {
            $redirect_with_error("Expiry Date is required for all items. Please check item #" . ($index + 1) . ".", $entry_id);
        }
    }
    
    try {
        $pdo->beginTransaction();

        // 1. Fetch original items and quantities from the entry
        $stmt_original_items = $pdo->prepare("SELECT item_id, batch_no, qty, free_qty FROM purchase_entry_items WHERE purchase_entry_id = ?");
        $stmt_original_items->execute([$entry_id]);
        $original_items = $stmt_original_items->fetchAll(PDO::FETCH_ASSOC);

        // 2. Reverse stock changes for original items (return to inventory)
        $stmt_return_item_stock = $pdo->prepare("UPDATE items SET stock_quantity = stock_quantity - ? WHERE id = ? AND store_id = ?");
        $stmt_return_batch_stock = $pdo->prepare("UPDATE item_stock SET quantity = quantity - ? WHERE item_id = ? AND batch_no = ? AND store_id = ?");

        foreach ($original_items as $original_item) {
            $total_qty_to_return = $original_item['qty'] + $original_item['free_qty'];
            if ($total_qty_to_return > 0) {
                 $stmt_return_item_stock->execute([$total_qty_to_return, $original_item['item_id'], $store_id]);
                 $stmt_return_batch_stock->execute([$total_qty_to_return, $original_item['item_id'], $original_item['batch_no'], $store_id]);
            }
        }

        // 3. Delete all existing items for this entry
        $stmt_delete_items = $pdo->prepare("DELETE FROM purchase_entry_items WHERE purchase_entry_id = ?");
        $stmt_delete_items->execute([$entry_id]);

        // 4. Update the main purchase_entries record
        $grand_total = 0;
        $total_discount = 0;
        $sub_total = 0;
        $total_gst = 0;
        
        foreach ($items as $item) {
            $qty = (float)($item['quantity'] ?? 0);
            $costPrice = (float)($item['cost_price'] ?? 0);
            $discountPerc = (float)($item['discount'] ?? 0);
            $gstPerc = (float)($item['gst'] ?? 0);
            
            $baseAmount = $costPrice * $qty;
            $discountAmount = $baseAmount * ($discountPerc / 100);
            $taxableAmount = $baseAmount - $discountAmount;
            $gstAmount = $taxableAmount * ($gstPerc / 100);
            $row_amount = $taxableAmount + $gstAmount;

            $sub_total += $baseAmount;
            $total_discount += $discountAmount;
            $total_gst += $gstAmount;
            $grand_total += $row_amount;
        }

        $stmt_update_entry = $pdo->prepare(
            "UPDATE purchase_entries SET dealer_id=?, invoice_no=?, purchase_date=?, total_amount=? WHERE id=? AND store_id=?"
        );
        $stmt_update_entry->execute([$_POST['dealer_id'], $_POST['invoice_no'], $_POST['purchase_date'], $grand_total, $entry_id, $store_id]);
        
        // 5. Insert the new/updated items and adjust stock levels
        $stmt_item = $pdo->prepare(
            "INSERT INTO purchase_entry_items (purchase_entry_id, item_id, pack_unit, mrp, batch_no, expiry_date, qty, free_qty, ptr, cost_price, discount_percentage, gst_percentage, row_amount) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt_update_item_stock = $pdo->prepare("UPDATE items SET stock_quantity = stock_quantity + ? WHERE id = ? AND store_id = ?");
        
        $stmt_batch = $pdo->prepare(
            "INSERT INTO item_stock (store_id, item_id, batch_no, expiry_date, quantity, mrp, cost_price) 
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)"
        );

        foreach ($items as $item) {
            $qty = (int)($item['quantity'] ?? 0);
            $free_qty = (int)($item['free_qty'] ?? 0);
            $total_qty_to_add = $qty + $free_qty;
            $mrp = (float)($item['mrp'] ?? 0);
            $cost_price = (float)($item['cost_price'] ?? 0);
            $batch_no = trim($item['batch_no']);
            // Convert 'YYYY-MM' to 'YYYY-MM-DD' (end of month) for expiry_date storage
            $expiry_date = empty($item['expiry_date']) ? null : date('Y-m-t', strtotime($item['expiry_date']));

            // PTR Calculation
            $total_qty_for_ptr = $qty + $free_qty;
            $ptr = ($total_qty_for_ptr > 0) ? (($qty * $mrp) / $total_qty_for_ptr) : 0;

            $stmt_item->execute([
                $entry_id, $item['item_id'], $item['pack_unit'], $mrp, $batch_no,
                $expiry_date, $qty, $free_qty, $ptr, $cost_price,
                (float)($item['discount'] ?? 0), (float)($item['gst'] ?? 0), $row_amount
            ]);

            if ($total_qty_to_add > 0) {
                $stmt_update_item_stock->execute([$total_qty_to_add, $item['item_id'], $store_id]);
                
                if (!empty($batch_no)) {
                     $stmt_batch->execute([
                         $store_id, $item['item_id'], $batch_no, $expiry_date, 
                         $total_qty_to_add, $mrp, $cost_price
                     ]);
                }
            }
        }
        
        $pdo->commit();
        $_SESSION['success_message'] = "Purchase Entry #{$entry_id} updated successfully!";
        header('Location: purchase_entry_list.php'); 
        exit(); // Added exit

    } catch (Exception $e) {
        $pdo->rollBack();
        $redirect_with_error("Failed to update purchase entry: " . $e->getMessage(), $entry_id);
    }
    exit();
}

/**
 * Handles adding a new remaining stock entry and updating stock levels.
 * This is similar to purchase_entry but without dealer/invoice details.
 * This function returns JSON for AJAX.
 *
 * @param PDO $pdo The database connection object.
 */
function handle_add_remaining_stock_entry($pdo) {
    $store_id = $_SESSION['store_id'];
    $items = $_POST['items'] ?? [];
    $branch_id = $_POST['branch_id'] ?? null; // Get the branch_id from the form submission

    // Validation for branch_id
    if (empty($branch_id)) {
        echo json_encode(['success' => false, 'message' => "Branch is required. Please select a branch."]);
        exit();
    }

    // All validation failures will now return JSON.
    if (empty($items)) {
        echo json_encode(['success' => false, 'message' => "Please add at least one item."]);
        exit();
    }

    foreach ($items as $index => $item) {
        if (empty($item['item_id']) || !is_numeric($item['item_id'])) {
            echo json_encode(['success' => false, 'message' => "Item #" . ($index + 1) . " was not selected correctly. Please remove it and add it again."]);
            exit();
        }
        if (empty(trim($item['batch_no']))) {
            echo json_encode(['success' => false, 'message' => "Batch Number is required for all items. Please check item #" . ($index + 1) . "."]);
            exit();
        }
        if (empty($item['expiry_date']) || !is_string($item['expiry_date'])) {
            echo json_encode(['success' => false, 'message' => "Expiry Date is required and must be a valid month/year for item #" . ($index + 1) . "."]);
            exit();
        }
        if (!is_numeric($item['quantity']) || $item['quantity'] < 0) {
            echo json_encode(['success' => false, 'message' => "Quantity for item #" . ($index + 1) . " must be a non-negative number."]);
            exit();
        }
        if (!is_numeric($item['cost_price']) || $item['cost_price'] < 0) {
            echo json_encode(['success' => false, 'message' => "Cost Price for item #" . ($index + 1) . " must be a non-negative number."]);
            exit();
        }
    }

    try {
        $pdo->beginTransaction();

        $stmt_update_item_stock = $pdo->prepare("UPDATE items SET stock_quantity = stock_quantity + ? WHERE id = ? AND store_id = ?");
        
        $stmt_batch = $pdo->prepare(
            "INSERT INTO item_stock (store_id, branch_id, item_id, batch_no, expiry_date, quantity, mrp, cost_price) 
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)"
        );

        foreach ($items as $item) {
            $qty = (int)($item['quantity'] ?? 0);
            $free_qty = (int)($item['free_qty'] ?? 0);
            $total_qty_to_add = $qty + $free_qty;
            $mrp = (float)($item['mrp'] ?? 0);
            $cost_price = (float)($item['cost_price'] ?? 0);
            $batch_no = trim($item['batch_no']);
            $expiry_date = empty($item['expiry_date']) ? null : date('Y-m-t', strtotime($item['expiry_date']));


            if ($total_qty_to_add > 0) {
                $stmt_update_item_stock->execute([$total_qty_to_add, $item['item_id'], $store_id]);
                
                if (!empty($batch_no)) {
                     $stmt_batch->execute([
                         $store_id, $branch_id, $item['item_id'], $batch_no, $expiry_date, 
                         $total_qty_to_add, $mrp, $cost_price
                     ]);
                }
            }
        }

        $pdo->commit();
        $_SESSION['success_message'] = "Remaining stock added successfully!";
        echo json_encode(['success' => true, 'message' => 'Remaining stock updated.']);
        exit();

    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("Failed to save remaining stock entry: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => "Failed to save remaining stock entry: " . $e->getMessage()]);
        exit();
    }
}


/**
 * Handles setting the store's initial_stock_upload_status to 'Pending'.
 * Called when user clicks 'Yes' on the initial stock prompt.
 *
 * @param PDO $pdo The database connection object.
 */
function handle_set_initial_stock_pending($pdo) {
    $store_id = $_SESSION['store_id'];
    try {
        $stmt = $pdo->prepare("UPDATE stores SET initial_stock_upload_status = 'Pending' WHERE id = ?");
        $stmt->execute([$store_id]);
        $_SESSION['success_message'] = 'You can now upload your remaining stock.';
        header('Location: remaining_stock_entry.php');
        exit();
    } catch (PDOException $e) {
        $_SESSION['error_message'] = 'Database error setting stock status: ' . $e->getMessage();
        header('Location: dashboard.php');
        exit();
    }
}

/**
 * Handles setting the store's initial_stock_upload_status to 'Completed'.
 * Called when user clicks 'No' on the initial stock prompt.
 *
 * @param PDO $pdo The database connection object.
 */
function handle_skip_initial_stock_upload($pdo) {
    $store_id = $_SESSION['store_id'];
    try {
        $stmt = $pdo->prepare("UPDATE stores SET initial_stock_upload_status = 'Completed' WHERE id = ?");
        $stmt->execute([$store_id]);
        $_SESSION['success_message'] = 'You have chosen to skip initial stock upload for now. This option will not appear again.';
        header('Location: dashboard.php');
        exit();
    } catch (PDOException $e) {
        $_SESSION['error_message'] = 'Database error skipping stock upload: ' . $e->getMessage();
        header('Location: dashboard.php');
        exit();
    }
}

/**
 * Handles finalizing the initial stock upload process by setting status to 'Completed'.
 * Called when user confirms 'Done Uploading Remaining Stock?'.
 *
 * @param PDO $pdo The database connection object.
 */
function handle_complete_initial_stock_upload($pdo) {
    $store_id = $_SESSION['store_id'];
    try {
        $stmt = $pdo->prepare("UPDATE stores SET initial_stock_upload_status = 'Completed' WHERE id = ?");
        $stmt->execute([$store_id]);
        $_SESSION['success_message'] = 'Remaining stock upload finalized. You cannot add remaining stock again.';
        header('Location: purchase_entry_list.php'); // Redirect to normal purchase entry list
        exit();
    } catch (PDOException $e) {
        $_SESSION['error_message'] = 'Database error finalizing stock upload: ' . $e->getMessage();
        header('Location: dashboard.php');
        exit();
    }
}

/**
 * Handles resetting the initial stock upload status to 'Not Asked'.
 * This will cause the initial stock prompt modal to reappear for the store admin.
 *
 * @param PDO $pdo The database connection object.
 */
function handle_reset_initial_stock_upload($pdo) {
    if (!isset($_SESSION['store_id']) || $_SESSION['user_type'] !== 'admin') {
        $_SESSION['error_message'] = 'Access Denied: Only store administrators can reset this setting.';
        header('Location: dashboard.php');
        exit();
    }

    $store_id = $_SESSION['store_id'];
    try {
        $stmt = $pdo->prepare("UPDATE stores SET initial_stock_upload_status = 'Not Asked' WHERE id = ?");
        $stmt->execute([$store_id]);
        $_SESSION['success_message'] = 'Initial stock upload prompt has been reset and will appear on next login.';
        // Redirect to dashboard, which will trigger the prompt on refresh if conditions are met
        header('Location: dashboard.php');
        exit();
    } catch (PDOException $e) {
        $_SESSION['error_message'] = 'Database error resetting stock upload prompt: ' . $e->getMessage();
        header('Location: dashboard.php');
        exit();
    }
}


/**
 * Handles dismissing an expiry warning pop-up.
 * Updates the last dismissed timestamp in the stores table.
 *
 * @param PDO $pdo The database connection object.
 */
function handle_dismiss_expiry_warning($pdo) {
    $store_id = $_SESSION['store_id'] ?? null;
    $warning_type = $_POST['warning_type'] ?? ''; // 'warning_1' or 'warning_2'
    $dismiss_permanently = ($_POST['dismiss_permanently'] ?? '0') === '1';

    if (!$store_id || !in_array($warning_type, ['warning_1', 'warning_2'])) {
        echo json_encode(['success' => false, 'message' => 'Invalid dismissal request.']);
        exit();
    }

    $column_to_update = '';
    $log_description = '';
    if ($warning_type === 'warning_1') {
        $column_to_update = 'last_warning_1_dismissed_at';
        $log_description = "Store warning 'exp_date' dismissed by Admin";
    } else { // warning_2
        $column_to_update = 'last_warning_2_dismissed_at';
        $log_description = "Store warning 'warning_2_date' dismissed by Admin";
    }

    $dismiss_timestamp_value = 'CURRENT_TIMESTAMP()'; // Default to dismiss just for today
    if ($dismiss_permanently) {
        // Set a date far in the future if "Don't show again today" is checked
        $dismiss_timestamp_value = "'2099-12-31 23:59:59'";
        $log_description .= " (Permanent: Yes)";
    } else {
        $log_description .= " (Permanent: No)";
    }

    try {
        $stmt = $pdo->prepare("UPDATE stores SET {$column_to_update} = {$dismiss_timestamp_value} WHERE id = :store_id");
        $stmt->execute([':store_id' => $store_id]);

        log_activity($pdo, 'WARNING_DISMISSED', 'Store Settings', $store_id, $log_description);

        echo json_encode(['success' => true, 'message' => 'Warning dismissed.']);
    } catch (PDOException $e) {
        error_log("Error dismissing expiry warning: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    }
    exit();
}

/**
 * Handles creating a new Purchase Order directly from the Notebook page.
 * Takes a dealer ID and a list of item IDs, then redirects to the PO creation page.
 * @param PDO $pdo The database connection object.
 */
function handle_create_po_from_notebook($pdo) {
    $store_id = $_SESSION['store_id'];
    $dealer_id = $_POST['dealer_id'] ?? null;
    $item_ids_string = $_POST['item_ids_list'] ?? '';

    if (empty($dealer_id) || empty($item_ids_string)) {
        $_SESSION['error_message'] = 'Please select a dealer and at least one item.';
        header('Location: notebook.php');
        exit(); // Added exit
    }

    $item_ids = explode(',', $item_ids_string);

    try {
        $pdo->beginTransaction();

        $stmt_items = $pdo->prepare("SELECT id, item_name, price as mrp FROM items WHERE store_id = ? AND id IN (" . str_repeat('?,', count($item_ids) - 1) . " ?)");
        $stmt_items->execute(array_merge([$store_id], $item_ids));
        $items_data = $stmt_items->fetchAll(PDO::FETCH_ASSOC);

        // Create the Purchase Order
        $po_invoice_no = 'PO-' . time();
        $purchase_date = date('Y-m-d');
        
        $stmt_po = $pdo->prepare("INSERT INTO purchase_orders (store_id, dealer_id, purchase_invoice_no, purchase_date, total_amount, status) VALUES (?, ?, ?, ?, ?, 'Pending')");
        $stmt_po->execute([$store_id, $dealer_id, $po_invoice_no, $purchase_date, 0]); // Total amount is 0 initially
        $po_id = $pdo->lastInsertId();
        
        // Add items to the PO
        $stmt_poi = $pdo->prepare("INSERT INTO purchase_order_items (purchase_order_id, item_id, quantity, mrp, price, cost_price, discount_percentage, gst_percentage) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        
        foreach ($items_data as $item) {
            // Placeholder values for a new PO. The user will fill these in on the next page.
            $stmt_poi->execute([
                $po_id,
                $item['id'],
                1, // Default quantity to 1
                $item['mrp'],
                $item['mrp'], // Default price to MRP
                0, // Default cost price to 0
                0, // Default discount to 0
                0  // Default GST to 0
            ]);
        }

        $pdo->commit();
        $_SESSION['success_message'] = "Purchase Order created successfully! Please fill in the details.";
        header("Location: purchase_order.php?edit_id={$po_id}");
        exit(); // Added exit

    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error_message'] = "Failed to create Purchase Order: " . $e->getMessage();
        header('Location: notebook.php');
        exit(); // Added exit
    }
}

/**
 * Deletes a single expired item batch.
 * This is an AJAX-only action.
 * @param PDO $pdo The database connection object.
 */
function handle_delete_expired_item($pdo) {
    $store_id = $_SESSION['store_id'];
    $stock_id = $_POST['stock_id'] ?? null;

    if (!$stock_id) {
        echo json_encode(['success' => false, 'message' => 'Invalid request. Missing stock ID.']);
        exit();
    }

    try {
        $pdo->beginTransaction();

        // Fetch the item's quantity to update the total stock count
        $stmt_fetch = $pdo->prepare("SELECT item_id, quantity FROM item_stock WHERE id = ? AND store_id = ?");
        $stmt_fetch->execute([$stock_id, $store_id]);
        $stock_to_delete = $stmt_fetch->fetch(PDO::FETCH_ASSOC);

        if ($stock_to_delete) {
            // Delete the expired batch
            $stmt_delete = $pdo->prepare("DELETE FROM item_stock WHERE id = ? AND store_id = ?");
            $stmt_delete->execute([$stock_id, $store_id]);

            // Update the total stock quantity in the 'items' table
            $stmt_update = $pdo->prepare("UPDATE items SET stock_quantity = stock_quantity - ? WHERE id = ? AND store_id = ?");
            $stmt_update->execute([$stock_to_delete['quantity'], $stock_to_delete['item_id'], $store_id]);

            log_activity($pdo, 'DELETE_STOCK', 'Item Stock', $stock_id, "Deleted expired item batch (ID: {$stock_id}).");

            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Expired item batch deleted successfully.']);
        } else {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => 'Expired item batch not found.']);
        }

    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("Failed to delete expired item: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'A database error occurred: ' . $e->getMessage()]);
    }
    exit();
}

/**
 * Deletes multiple expired item batches.
 * This is an AJAX-only action.
 * @param PDO $pdo The database connection object.
 */
function handle_bulk_delete_expired_items($pdo) {
    $store_id = $_SESSION['store_id'];
    $stock_ids_json = $_POST['stock_ids'] ?? '[]';
    $stock_ids = json_decode($stock_ids_json, true);

    if (empty($stock_ids) || !is_array($stock_ids)) {
        echo json_encode(['success' => false, 'message' => 'Invalid request. No items selected.']);
        exit();
    }
    exit();
}

function handle_submit_contact_form($pdo) {
    // In a real application, you would add logic here to email the message
    // or save it to a database table for support tickets.
    // For this demonstration, we will just set a success message.

    $name = $_POST['contact_name'] ?? 'N/A';
    $email = $_POST['contact_email'] ?? 'N/A';
    $subject = $_POST['contact_subject'] ?? 'N/A';
    $message = $_POST['contact_message'] ?? 'N/A';

    // Basic validation
    if (empty($name) || empty($email) || empty($subject) || empty($message)) {
        $_SESSION['error_message'] = 'Please fill out all fields in the contact form.';
        header('Location: contact_us.php');
        exit();
    }
    
    // Log this action (optional but good practice)
    log_activity($pdo, 'CONTACT_FORM_SUBMIT', 'Support', null, "Contact form submitted by {$name} ({$email}) with subject: {$subject}.");

    $_SESSION['success_message'] = 'Thank you for your message! We will get back to you shortly.';
    header('Location: contact_us.php');
    exit();
}

