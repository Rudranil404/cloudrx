<?php
// /cloudrx/store_admin/templates/_header.php

// This file requires a session to be started.
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Set the default timezone for accurate time-based greetings
date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/../../config/database.php';

// Security check: Redirect to login if not logged in
if (!isset($_SESSION['store_id']) && !isset($_SESSION['super_admin_id'])) {
    if(basename($_SERVER['PHP_SELF']) != 'index.php') {
        header('Location: index.php');
        exit();
    }
} else {
    // Determine the active store_id
    $current_store_id = $_SESSION['store_id'] ?? null;

    // Fetch store details to display in the navbar, INCLUDING 'status' and new item warning fields
    $stmt = $pdo->prepare("SELECT store_name, logo_path, initial_stock_upload_status, status, item_warning_years, item_warning_months, item_warning_days, last_item_warning_dismissed_at FROM stores WHERE id = ?");
    $stmt->execute([$current_store_id]);
    $store = $stmt->fetch(PDO::FETCH_ASSOC);

    // *** NEW: Check if the store is inactive and log out ***
    if ($store && $store['status'] === 'Inactive') {
        // Log activity for force logout (optional, but good for auditing)
        if (isset($pdo)) { // Ensure PDO is available
            // For simplicity, we'll just log out
        }

        // Clear all session variables
        $_SESSION = array();

        // Destroy the session
        session_destroy();

        // Redirect to login page with an appropriate message
        $_SESSION['error_message'] = 'Your store account has been deactivated. You have been logged out.';
        header('Location: index.php');
        exit();
    }
    // *** END NEW CHECK ***

    // Determine the greeting based on time
    $hour = date('H');
    $time_greeting = '';
    if ($hour >= 5 && $hour < 12) {
        $time_greeting = 'Good morning';
    } elseif ($hour >= 12 && $hour < 18) {
        $time_greeting = 'Good afternoon';
    } else {
        $time_greeting = 'Good evening';
    }
    error_log("Header Loaded. User ID: " . ($_SESSION['user_id'] ?? 'N/A') . ", Store ID: " . ($current_store_id ?? 'N/A'));

    // Determine the role name for the greeting
    $role_name_for_greeting = 'Guest'; // Default
    $logout_button_text = 'Logout'; // Default logout text
    $logout_button_link = '_actions.php?action=store_logout'; // Default logout link

    // Check if a super admin is logged in and impersonating a store
    if (isset($_SESSION['super_admin_id'])) {
        $super_admin_name = $_SESSION['super_admin_name'] ?? 'Super Admin';
        $role_name_for_greeting = 'Super Admin ' . $super_admin_name;
        $logout_button_text = 'Back to SuperAdmin';
        $logout_button_link = '_actions.php?action=back_to_superadmin';
    } elseif (isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'admin') {
        // This is a Store Admin
        $role_name_for_greeting = 'Admin';
        // Logout button text and link are already default
    } elseif (isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'user') {
        // This is a regular Store User
        if (isset($_SESSION['full_name'])) {
            // Prefer full name for a more personal greeting
            $role_name_for_greeting = htmlspecialchars($_SESSION['full_name']);
        }

        // If 'role_name' is not in session, try to fetch it from DB if user_id is available
        if (isset($_SESSION['role_id']) && isset($_SESSION['user_id']) && isset($_SESSION['store_id'])) {
            $stmt_role = $pdo->prepare("SELECT r.role_name FROM store_users u JOIN roles r ON u.role_id = r.id WHERE u.id = ? AND u.store_id = ?");
            $stmt_role->execute([$_SESSION['user_id'], $_SESSION['store_id']]);
            $fetched_role_name = $stmt_role->fetchColumn();
            if ($fetched_role_name) {
                $role_name_for_greeting = htmlspecialchars($fetched_role_name);
                $_SESSION['role_name'] = $fetched_role_name; // Store in session for future use
            }
        }
    }
}

// --- Permission Helper Function ---
function has_permission($permission_key) {
    // If a super_admin_id is set in the session, it means the super admin is currently controlling a store.
    // In this case, grant them ALL permissions.
    if (isset($_SESSION['super_admin_id'])) {
        return true;
    }

    // Admins (regular store admins with user_type 'admin') have all permissions
    if (isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'admin') {
        return true;
    }
    // Check user's permissions array
    if (isset($_SESSION['permissions']) && is_array($_SESSION['permissions'])) {
        return in_array($permission_key, $_SESSION['permissions']);
    }
    return false;
}

// Capture and clear session messages for modal display
$modal_error_message = '';
$modal_success_message = '';
if (isset($_SESSION['error_message_for_modal'])) {
    $modal_error_message = htmlspecialchars($_SESSION['error_message_for_modal']);
    unset($_SESSION['error_message_for_modal']);
}
// UPDATED: Check for 'profile_success_message' for profile updates
if (isset($_SESSION['profile_success_message'])) {
    $modal_success_message = htmlspecialchars($_SESSION['profile_success_message']);
    unset($_SESSION['profile_success_message']);
}
if (isset($_SESSION['success_message_for_modal'])) {
    $modal_success_message = htmlspecialchars($_SESSION['success_message_for_modal']);
    unset($_SESSION['success_message_for_modal']);
}


// --- NEW: Logic for initial stock upload prompt and menu control ---
$show_initial_stock_prompt_modal = false;
$is_initial_stock_pending = false;

// Only show the prompt if it hasn't been asked yet AND the current user is a store admin
if (isset($store) && $store['initial_stock_upload_status'] === 'Not Asked' && has_permission('create_remaining_stock_entry')) {
    $show_initial_stock_prompt_modal = true;
} elseif (isset($store) && $store['initial_stock_upload_status'] === 'Pending') {
    $is_initial_stock_pending = true;
}

// Check if current page is one of the "remaining stock" pages
$current_page = basename($_SERVER['PHP_SELF']);
$is_remaining_stock_page = ($current_page === 'remaining_stock_entry.php' || $current_page === 'remaining_stock_entry_list.php');

// If initial stock is pending AND user is not on a remaining stock page, redirect to remaining_stock_entry.php
// This is a strict enforcement for the admin's first login experience.
// Other users (non-admins) or existing admins won't be redirected this way.
// if ($is_initial_stock_pending && !$is_remaining_stock_page && has_permission('create_remaining_stock_entry')) {
//     header('Location: remaining_stock_entry.php');
//     exit();
// }
$stmt_expiry_global = $pdo->prepare("SELECT exp_date, warning_1_date, warning_2_date, last_warning_1_dismissed_at, last_warning_2_dismissed_at FROM stores WHERE id = ?");
$stmt_expiry_global->execute([$_SESSION['store_id']]);
$expiry_info_global = $stmt_expiry_global->fetch(PDO::FETCH_ASSOC);

$today_global = new DateTime();
$show_warning_1_modal = false;
$show_warning_2_modal = false;

// Logic for Warning 1
if ($expiry_info_global) {
    $warning_1_date_global = new DateTime($expiry_info_global['warning_1_date']);
    $last_dismissed_1_global = new DateTime($expiry_info_global['last_warning_1_dismissed_at'] ?? '1970-01-01');

    // Show if warning date is today or past, and hasn't expired yet, AND not dismissed permanently (check if last dismissed was before today)
    if ($today_global >= $warning_1_date_global && $today_global < (new DateTime($expiry_info_global['exp_date']))) {
        if ($expiry_info_global['last_warning_1_dismissed_at'] === null || $last_dismissed_1_global->format('Y-m-d') < $today_global->format('Y-m-d')) {
            $show_warning_1_modal = true;
        }
    }

    // Logic for Warning 2
    $warning_2_date_global = new DateTime($expiry_info_global['warning_2_date']);
    $last_dismissed_2_global = new DateTime($expiry_info_global['last_warning_2_dismissed_at'] ?? '1970-01-01');

    // Show if warning date is today or past, and hasn't expired yet, AND not dismissed permanently (check if last dismissed was before today)
    if ($today_global >= $warning_2_date_global && $today_global < (new DateTime($expiry_info_global['exp_date']))) {
        if ($expiry_info_global['last_warning_2_dismissed_at'] === null || $last_dismissed_2_global->format('Y-m-d') < $today_global->format('Y-m-d')) {
            $show_warning_2_modal = true;
        }
    }
}

// Ensure the modal is only included once, and only if a warning needs to be shown
if ($show_warning_1_modal || $show_warning_2_modal) {
    // You can pass the specific warning type to the modal for conditional display within it
    $current_warning_type = '';
    $warning_message = '';
    $warning_label = '';

    if ($show_warning_2_modal) { // Priority to warning 2 if both apply
        $current_warning_type = 'warning_2';
        $warning_message = "Your store's subscription is expiring very soon on " . date('d M, Y', strtotime($expiry_info_global['exp_date'])) . ". Your services will be affected. Please renew immediately.";
        $warning_label = "Urgent Subscription Expiry Warning";
    } elseif ($show_warning_1_modal) {
        $current_warning_type = 'warning_1';
        $warning_message = "Your store's subscription will expire on " . date('d M, Y', strtotime($expiry_info_global['exp_date'])) . ". Please renew to avoid service interruption.";
        $warning_label = "Subscription Expiry Reminder";
    }
    include __DIR__ . '/_expiry_warning_modal.php'; // Path relative to _header.php
}
$show_item_warning_flag = false;
$item_warning_message = '';
$item_count_to_warn = 0;

if (isset($store['item_warning_days']) || isset($store['item_warning_months']) || isset($store['item_warning_years'])) {
    $item_warning_days = (int)($store['item_warning_days'] ?? 0);
    $item_warning_months = (int)($store['item_warning_months'] ?? 0);
    $item_warning_years = (int)($store['item_warning_years'] ?? 0);
    
    // Check if any warning period is set
    if ($item_warning_days > 0 || $item_warning_months > 0 || $item_warning_years > 0) {
        $last_dismissed = new DateTime($store['last_item_warning_dismissed_at'] ?? '1970-01-01');

        // Only show if the warning was last dismissed before today
        if ($last_dismissed->format('Y-m-d') < $today_global->format('Y-m-d')) {
            // FIX: Use DateInterval to construct the period string correctly
            $period_string = "P";
            if ($item_warning_years > 0) $period_string .= "{$item_warning_years}Y";
            if ($item_warning_months > 0) $period_string .= "{$item_warning_months}M";
            if ($item_warning_days > 0) $period_string .= "{$item_warning_days}D";

            $warning_date_limit_obj = (clone $today_global)->add(new DateInterval($period_string));
            $warning_date_limit = $warning_date_limit_obj->format('Y-m-d');
            
            // Query to find items expiring within the defined period
            $stmt_items_to_warn = $pdo->prepare("
                SELECT COUNT(id) FROM item_stock
                WHERE store_id = ? AND expiry_date <= ? AND expiry_date > CURDATE() AND quantity > 0
            ");
            $stmt_items_to_warn->execute([$current_store_id, $warning_date_limit]);
            $item_count_to_warn = $stmt_items_to_warn->fetchColumn();

            if ($item_count_to_warn > 0) {
                $show_item_warning_flag = true;
                $item_warning_message = "You have {$item_count_to_warn} item batches that will expire within the next ";
                $parts = [];
                if ($item_warning_years > 0) $parts[] = "{$item_warning_years} year" . ($item_warning_years > 1 ? 's' : '');
                if ($item_warning_months > 0) $parts[] = "{$item_warning_months} month" . ($item_warning_months > 1 ? 's' : '');
                if ($item_warning_days > 0) $parts[] = "{$item_warning_days} day" . ($item_warning_days > 1 ? 's' : '');
                $item_warning_message .= implode(', ', $parts) . ".";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($store['store_name'] ?? 'Admin Panel') ?> - CloudRx</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <link rel="icon" type="image/x-icon" href="assets/img/favicon.ico">
</head>
<body>
<?php if (isset($_SESSION['store_id']) || isset($_SESSION['super_admin_id'])): ?>
<nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm sticky-top">
    <div class="container-fluid">
        <a class="navbar-brand d-flex align-items-center" href="dashboard.php">
            <?php if (!empty($store['logo_path'])): ?>
                <img src="documents.php?type=logo_path" alt="Logo" class="store-logo">
            <?php endif; ?>
            <span class="ms-2 fw-bold"><?= htmlspecialchars($store['store_name'] ?? 'Store Admin') ?></span>
        </a>

        <!-- <form class="d-flex ms-auto me-2 d-lg-none" onsubmit="return false;">
             <input class="form-control" type="search" placeholder="Search..." aria-label="Search">
        </form> -->

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#main-nav">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="main-nav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <?php if (has_permission('view_dashboard')): ?>
                    <li class="nav-item"><a class="nav-link" href="dashboard.php">Dashboard</a></li>
                <?php endif; ?>

                <?php
                $can_view_items = has_permission('manage_items') || has_permission('view_item_details');
                $can_view_dealers = has_permission('manage_dealers') || has_permission('view_dealer_details');
                $can_view_masters = has_permission('manage_branches') || $can_view_items || has_permission('manage_categories') || has_permission('manage_types') || has_permission('manage_leafs') || has_permission('manage_units') || $can_view_dealers || has_permission('manage_packs');
                if ($can_view_masters):
                ?>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle d-flex justify-content-between align-items-center" href="#" role="button" data-bs-toggle="dropdown">Masters</a>
                    <ul class="dropdown-menu">
                        <?php if(has_permission('manage_branches')): ?><li><a class="dropdown-item" href="master_branch.php">Branch Master</a></li><?php endif; ?>
                        <li><hr class="dropdown-divider"></li>
                        <?php if($can_view_items): ?><li><a class="dropdown-item" href="master_item.php">Item Master</a></li><?php endif; ?>
                        <?php if(has_permission('manage_categories')): ?><li><a class="dropdown-item" href="master_category.php">Category Master</a></li><?php endif; ?>
                        <?php if(has_permission('manage_types')): ?><li><a class="dropdown-item" href="master_type.php">Type Master</a></li><?php endif; ?>
                        <?php if(has_permission('manage_box_sizes')): ?><li><a class="dropdown-item" href="master_box_size.php">Box Size Master</a></li><?php endif; ?>    
                        <?php if(has_permission('manage_leafs')): ?><li><a class="dropdown-item" href="master_leaf.php">Leaf/Strip Master</a></li><?php endif; ?>
                        <?php if(has_permission('manage_units')): ?><li><a class="dropdown-item" href="master_unit.php">Unit Master</a></li><?php endif; ?>
                        <?php if (has_permission('manage_packs')): ?><li><a class="dropdown-item" href="master_pack.php">Pack Master</a></li><?php endif; ?>
                        <li><hr class="dropdown-divider"></li>
                        <?php if($can_view_dealers): ?><li><a class="dropdown-item" href="master_dealer.php">Dealer Master</a></li><?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>

                <?php
                $can_view_users = has_permission('manage_users') || has_permission('view_user_details');
                $can_view_user_control = $can_view_users || has_permission('manage_roles') || has_permission('view_login_history') || has_permission('view_activity_log');
                if ($can_view_user_control):
                ?>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle d-flex justify-content-between align-items-center" href="#" role="button" data-bs-toggle="dropdown">User Control</a>
                    <ul class="dropdown-menu">
                        <?php if($can_view_users): ?><li><a class="dropdown-item" href="user_management.php">User Management</a></li><?php endif; ?>
                        <?php if(has_permission('manage_roles')): ?><li><a class="dropdown-item" href="role_management.php">Role Management</a></li><?php endif; ?>
                        <?php if (has_permission('view_activity_log') || has_permission('view_login_history')): ?>
                            <li><hr class="dropdown-divider"></li>
                            <?php if (has_permission('view_activity_log')): ?><li><a class="dropdown-item" href="activity_log.php">Activity Log</a></li><?php endif; ?>
                            <?php if(has_permission('view_login_history')): ?><li><a class="dropdown-item" href="login_history.php">Login History</a></li><?php endif; ?>
                        <?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>
                
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle d-flex justify-content-between align-items-center" href="#" role="button" data-bs-toggle="dropdown">Purchase</a>
                    <ul class="dropdown-menu">
                        <?php if ($is_initial_stock_pending): ?>
                            <li><a class="dropdown-item disabled" href="#">New Purchase Order (Finish Initial Stock)</a></li>
                            <li><a class="dropdown-item disabled" href="#">Purchase Order List (Finish Initial Stock)</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item disabled" href="#">New Purchase Entry (Finish Initial Stock)</a></li>
                            <li><a class="dropdown-item disabled" href="#">Purchase Entry List (Finish Initial Stock)</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="remaining_stock_entry.php">Remaining Stock Entry</a></li>
                            <li><a class="dropdown-item" href="remaining_stock_entry_list.php">Remaining Stock Entry List</a></li>
                        <?php else: ?>
                            <?php if(has_permission('create_purchase_order')): ?><li><a class="dropdown-item" href="purchase_order.php">New Purchase Order</a></li><?php endif; ?>
                            <?php if(has_permission('view_purchase_orders')): ?><li><a class="dropdown-item" href="purchase_list.php">Purchase Order List</a></li><?php endif; ?>
                            <?php if(has_permission('create_purchase_order') || has_permission('view_purchase_orders')): ?><li><hr class="dropdown-divider"></li><?php endif; ?>
                            <?php if(has_permission('create_purchase_entry')): ?><li><a class="dropdown-item" href="purchase_entry.php">New Purchase Entry</a></li><?php endif; ?>
                            <?php if(has_permission('view_purchase_entries')): ?><li><a class="dropdown-item" href="purchase_entry_list.php">Purchase Entry List</a></li><?php endif; ?>
                        <?php endif; ?>
                    </ul>
                </li>

                 <?php
                // --- MODIFIED: Check for any sales permission to show the dropdown ---
                $can_view_sales_module = has_permission('view_sales_list') || has_permission('create_sales_invoice');
                if ($can_view_sales_module):
                ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle d-flex justify-content-between align-items-center" href="#" id="salesMenu" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            Sales
                        </a>
                        <ul class="dropdown-menu" aria-labelledby="salesMenu">
                            <?php if (has_permission('create_sales_invoice')): ?>
                                <li><a class="dropdown-item" href="new_sales.php">New Sales Invoice</a></li>
                            <?php endif; ?>
                            <?php if (has_permission('view_sales_list')): ?>
                                <li><a class="dropdown-item" href="sales_list.php">Sales List</a></li>
                            <?php endif; ?>
                        </ul>
                    </li>
                <?php endif; ?>
                
                <?php if (has_permission('view_stock_report') || has_permission('view_expiry_report')): ?>
                    <li class="nav-item"><a class="nav-link" href="reports.php">Reports</a></li>
                <?php endif; ?>

                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle d-flex justify-content-between align-items-center" href="#" role="button" data-bs-toggle="dropdown">Help & Support</a>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="tutorials.php">Help & Tutorials</a></li>
                        <li><a class="dropdown-item" href="contact_us.php">Contact Us</a></li>
                    </ul>
                </li>
            </ul>

            <div class="dropdown">
                <a href="#" class="btn btn-light d-flex justify-content-between align-items-center dropdown-toggle" role="button" data-bs-toggle="dropdown">
                    <div class="d-flex align-items-center">
                        <i class="fas fa-user-circle me-2"></i>
                        <span>
                            <?php
                                $display_text = htmlspecialchars($_SESSION['full_name'] ?? 'User');
                                if (isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'user' && !empty($_SESSION['branch_name'])) {
                                    $display_text .= ' (' . htmlspecialchars($_SESSION['branch_name']) . ')';
                                }
                                echo $display_text;
                            ?>
                        </span>
                    </div>
                </a>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#myProfileModal"><i class="fas fa-user-circle me-2"></i>My Profile</a></li>
                    <?php if (has_permission('manage_settings')): ?>
                        <li><a class="dropdown-item" href="settings.php"><i class="fas fa-cog me-2"></i>Settings</a></li>
                    <?php endif; ?>
                    <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#changePasswordModal"><i class="fas fa-key me-2"></i>Change Password</a></li>
                    <?php if (has_permission('reset_initial_stock_prompt') && !$is_initial_stock_pending): ?>
                        <li><a class="dropdown-item text-warning" href="_actions.php?action=reset_initial_stock_upload" onclick="return confirm('Reset initial stock prompt?');"><i class="fas fa-redo me-2"></i>Reset Initial Stock Prompt</a></li>
                    <?php endif; ?>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item text-danger" href="<?= $logout_button_link ?>"><i class="fas fa-sign-out-alt me-2"></i><?= $logout_button_text ?></a></li>
                </ul>
            </div>
        </div>
    </div>
</nav>

<div class="modal fade" id="changePasswordModal" tabindex="-1" aria-labelledby="changePasswordModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title" id="changePasswordModalLabel"><i class="fas fa-key me-2"></i>Change Password</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <form id="changePasswordForm" action="_actions.php" method="POST">
                <div class="modal-body">
                    <div id="passwordModalAlertContainer"></div>
                    <input type="hidden" name="action" value="change_password">
                    <div class="mb-3"><label for="current_password" class="form-label">Current Password</label><input type="password" class="form-control" id="current_password" name="current_password" required></div>
                    <div class="mb-3"><label for="new_password" class="form-label">New Password</label><input type="password" class="form-control" id="new_password" name="new_password" required minlength="6" placeholder="Minimum 6 characters"></div>
                    <div class="mb-3"><label for="confirm_new_password" class="form-label">Confirm New Password</label><input type="password" class="form-control" id="confirm_new_password" name="confirm_new_password" required minlength="6"></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button><button type="submit" class="btn btn-primary">Save Changes</button></div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="initialStockPromptModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Remaining Stock Upload</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body text-center">
                <p class="lead">Do you want to upload your remaining stocks now?</p>
                <p class="text-muted small">This is done once to bring your physical stock into the system.</p>
            </div>
            <div class="modal-footer justify-content-center">
                <button type="button" class="btn btn-primary" id="initialStockYesBtn">Yes, Upload Now</button>
                <button type="button" class="btn btn-secondary" id="initialStockNoBtn">No, Maybe Later</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="myProfileModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">My Profile</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body" id="myProfileModalBody"><p class="text-center">Loading...</p></div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button></div>
        </div>
    </div>
</div>
<?php endif; ?>
<div class="container my-4 content-wrapper">

<script>
document.addEventListener('DOMContentLoaded', function() {
    const changePasswordModal = new bootstrap.Modal(document.getElementById('changePasswordModal'));
    const changePasswordForm = document.getElementById('changePasswordForm');
    const newPasswordInput = document.getElementById('new_password');
    const confirmNewPasswordInput = document.getElementById('confirm_new_password');
    const passwordModalAlertContainer = document.getElementById('passwordModalAlertContainer');

    function displayModalAlert(message, type = 'danger') {
        passwordModalAlertContainer.innerHTML = `<div class="alert alert-${type} alert-dismissible fade show" role="alert">
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>`;
    }

    if (changePasswordForm) {
        changePasswordForm.addEventListener('submit', function(event) {
            passwordModalAlertContainer.innerHTML = '';

            if (newPasswordInput.value !== confirmNewPasswordInput.value) {
                displayModalAlert('New password and confirm new password do not match.');
                event.preventDefault();
                return false;
            }

            if (newPasswordInput.value.length < 6) {
                displayModalAlert('New password must be at least 6 characters long.');
                event.preventDefault();
                return false;
            }
            return true;
        });
    }

    const modalErrorMessage = '<?php echo $modal_error_message; ?>';
    const modalSuccessMessage = '<?php echo $modal_success_message; ?>';

    if (modalErrorMessage) {
        displayModalAlert(modalErrorMessage, 'danger');
        changePasswordModal.show();
    } else if (modalSuccessMessage) {
        displayModalAlert(modalSuccessMessage, 'success');
        changePasswordModal.show();
    }

    const initialStockPromptModalElement = document.getElementById('initialStockPromptModal');
    <?php if ($show_initial_stock_prompt_modal): ?>
    if (initialStockPromptModalElement) {
        const initialStockPromptModal = new bootstrap.Modal(initialStockPromptModalElement, {
            backdrop: 'static',
            keyboard: false
        });
        initialStockPromptModal.show();

        document.getElementById('initialStockYesBtn').addEventListener('click', function() {
            window.location.href = '_actions.php?action=set_initial_stock_pending';
        });

        document.getElementById('initialStockNoBtn').addEventListener('click', function() {
            window.location.href = '_actions.php?action=skip_initial_stock_upload';
        });
    }
    <?php endif; ?>

    const myProfileModalEl = document.getElementById('myProfileModal');
    const myProfileModal = new bootstrap.Modal(myProfileModalEl);
    const myProfileModalBody = document.getElementById('myProfileModalBody');
    const userType = '<?= $_SESSION['user_type'] ?>';

    function loadProfileView(editMode = false) {
        myProfileModalBody.innerHTML = '<p class="text-center">Loading...</p>';
        const editParam = editMode ? '&edit' : '';
        const fetchUrl = `my_profile.php?user_type=${userType}${editParam}`;

        fetch(fetchUrl)
            .then(response => response.text())
            .then(html => {
                myProfileModalBody.innerHTML = html;
            })
            .catch(error => {
                console.error('Error fetching profile details:', error);
                myProfileModalBody.innerHTML = '<p class="text-center text-danger">Failed to load profile details.</p>';
            });
    }

    document.querySelector('a[data-bs-target="#myProfileModal"]').addEventListener('click', function(event) {
        event.preventDefault();
        loadProfileView(); // Load the default view mode
        myProfileModal.show();
    });

    myProfileModalBody.addEventListener('click', function(event) {
        const button = event.target.closest('.copy-btn');
        if (button) {
            const targetId = button.dataset.target;
            const targetElement = document.getElementById(targetId);

            if (targetElement && navigator.clipboard) {
                const textToCopy = targetElement.textContent.trim();
                navigator.clipboard.writeText(textToCopy).then(() => {
                    const originalContent = button.innerHTML;
                    button.innerHTML = '<i class="fas fa-check"></i> Copied!';
                    setTimeout(() => {
                        button.innerHTML = originalContent;
                    }, 1500);
                }).catch(err => {
                    console.error('Failed to copy text: ', err);
                    alert('Failed to copy text. Please ensure your browser grants clipboard access.');
                });
            } else if (targetElement) {
                try {
                    const range = document.createRange();
                    range.selectNode(targetElement);
                    window.getSelection().removeAllRanges();
                    window.getSelection().addRange(range);
                    document.execCommand('copy');
                    window.getSelection().removeAllRanges();

                    const originalContent = button.innerHTML;
                    button.innerHTML = '<i class="fas fa-check"></i> Copied!';
                    setTimeout(() => {
                        button.innerHTML = originalContent;
                    }, 1500);
                } catch (err) {
                    console.error('Fallback copy failed: ', err);
                    alert('Failed to copy the text.');
                }
            }
        }

        // NEW: Handle the "Edit Profile" button click to load the edit view
        const editLink = event.target.closest('a[href*="&edit"]');
        if (editLink) {
            event.preventDefault();
            loadProfileView(true);
        }

        // NEW: Handle the "Cancel" button click to go back to the view mode
        const cancelLink = event.target.closest('a[href*="my_profile.php?user_type="]:not([href*="&edit"])');
        if (cancelLink) {
            event.preventDefault();
            loadProfileView(false);
        }
    });

});
</script>

<?php
include 'display_promo_modal.php'; // NEW: Include the promotional message modal
?>