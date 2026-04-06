<?php
//  session_start()
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/_actions.php'; // Include _actions.php here to make its functions available.

// Set the default timezone to Asia/Kolkata (IST)
date_default_timezone_set('Asia/Kolkata');

// Protect pages - Redirect to login if not logged in
if (!isset($_SESSION['super_admin_id'])) {
    header('Location: ../index.php');
    exit();
}

// Perform the store deactivation check on every page load for super admin
// This ensures stores are deactivated as soon as their expiry date is passed.
check_and_deactivate_expired_stores(); // Call the function here.

// Get admin name from session
$adminName = $_SESSION['super_admin_name'] ?? 'Admin';

// Determine greeting based on time
$hour = date('H');
$greeting = '';
if ($hour >= 5 && $hour < 12) {
    $greeting = 'Good morning';
} elseif ($hour >= 12 && $hour < 18) {
    $greeting = 'Good afternoon';
} else {
    $greeting = 'Good evening';
}

// NEW: Fetch active dashboard alerts for the super admin
$dashboard_alerts = [];
if (isset($_SESSION['super_admin_id'])) {
    $stmt_alerts = $pdo->prepare("SELECT * FROM superadmin_dashboard_alerts WHERE is_dismissed = 0 ORDER BY created_at DESC");
    $stmt_alerts->execute();
    $dashboard_alerts = $stmt_alerts->fetchAll(PDO::FETCH_ASSOC);
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CloudRx - Super Admin Panel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        /* MODIFICATION START: Responsive adjustments for header */
        /* ... existing header styles ... */
        .app-header .navbar-toggler {
            display: none; /* Hide toggler by default on larger screens */
            border-color: rgba(255, 255, 255, 0.2);
            filter: invert(1);
        }

        .app-header .navbar-nav {
            /* Allow navigation items to wrap naturally */
            flex-wrap: wrap; /* NEW: Allow items to wrap to the next line */
            justify-content: flex-end; /* Align items to the right on larger screens */
        }

        .app-header .navbar-nav .nav-item {
            flex-shrink: 0; /* Prevent items from shrinking too much */
        }

        .app-header .navbar-nav .nav-link {
            white-space: nowrap; /* Keep text on a single line for nav links */
        }

        @media (max-width: 991.98px) { /* Bootstrap's 'lg' breakpoint */
            .app-header {
                margin-left: 0;
                margin-right: 0;
                width: 100%;
                border-radius: 0; /* Remove border-radius on small screens for full width */
                top: 0; /* Stick to top */
            }

            .app-header .navbar-toggler {
                display: block; /* Show toggler on small screens */
            }

            .app-header .navbar-collapse:not(.show) {
                display: none !important; /* Ensure it's hidden when not expanded */
            }

            .app-header .navbar-collapse.show { /* Only apply these when the menu is actually open */
                flex-direction: column; /* Stack items vertically */
                align-items: flex-start; /* Align items to the start */
                background: rgba(55, 55, 55, 0.9); /* Darker background for open menu */
                border-radius: 0 0 18px 18px; /* Rounded bottom corners when open */
                padding-bottom: 1rem;
            }

            .app-header .navbar-nav {
                flex-direction: column; /* Stack nav links vertically */
                width: 100%;
                flex-wrap: nowrap; /* Disable wrapping when collapsed */
                align-items: flex-start; /* Align items to the start */
            }

            .app-header .navbar-nav .nav-item {
                width: 100%; /* Full width for each nav item */
            }

            .app-header .navbar-nav .nav-link {
                padding: 0.75rem 1rem; /* More padding for touch targets */
                margin: 0; /* Remove horizontal margin */
                border-radius: 0; /* No border-radius for full width */
            }

            .app-header .dropdown-menu {
                position: static !important; /* Allow dropdown to flow naturally */
                float: none;
                width: 100%;
                margin-top: 0;
                border-radius: 0;
                background: rgba(45, 45, 45, 0.95); /* Slightly darker for nested menu */
            }

            .app-header .dropdown-item {
                padding-left: 2rem; /* Indent dropdown items */
            }

            .app-header .navbar-brand {
                padding-left: 1rem; /* Adjust brand padding */
            }
        }
        /* MODIFICATION END */

        /* NEW: Styles for dashboard alerts */
        .dashboard-alert {
            position: relative;
            padding: 1rem 1.25rem;
            margin-bottom: 1rem;
            border: 1px solid transparent;
            border-radius: 0.25rem;
            color: #fff;
            background-color: rgba(255, 193, 7, 0.2); /* Semi-transparent warning yellow */
            border-color: rgba(255, 193, 7, 0.3);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
        }
        .dashboard-alert .close-btn {
            position: absolute;
            top: 0.5rem;
            right: 0.5rem;
            background: none;
            border: none;
            color: rgba(255, 255, 255, 0.7);
            font-size: 1.2rem;
            cursor: pointer;
            padding: 0.25rem 0.5rem;
            line-height: 1;
        }
        .dashboard-alert .close-btn:hover {
            color: #fff;
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg app-header glass-ui">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php">CloudRx Super Admin</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                    <li class="nav-item"><a class="nav-link" href="dashboard.php">Dashboard</a></li>
                    <li class="nav-item"><a class="nav-link" href="stores.php">Stores</a></li>
                    <li class="nav-item"><a class="nav-link" href="item_master.php">Item Master</a></li>
                    <li class="nav-item"><a class="nav-link" href="mis_reports.php">MIS Reports</a></li>
                    <li class="nav-item"><a class="nav-link" href="change_requests.php">Change Requests</a></li>
                    <li class="nav-item"><a class="nav-link" href="promotional_messages.php">Notification</a></li>

                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            Data Migration
                        </a>
                        <ul class="dropdown-menu" aria-labelledby="navbarDropdown">
                            <li><a class="dropdown-item" href="item_migration.php">Bulk Upload Items</a></li>
                            <li><a class="dropdown-item" href="dealer_migration.php">Bulk Upload Dealers</a></li>
                        </ul>
                    </li>
                </ul>
                <ul class="navbar-nav">
                     <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                           Hi, <?= $greeting ?>, <?= htmlspecialchars($adminName) ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userDropdown">
                            <li><a class="dropdown-item" href="edit-superadmin.php">Edit Profile</a></li>
                            <li><a class="dropdown-item" href="change-password.php">Change Password</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="_actions.php?action=logout">Logout</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

<div class="container main-content-area">
    <?php
    // NEW: Display dashboard alerts
    foreach ($dashboard_alerts as $alert) {
        echo "<div class='dashboard-alert' id='alert-{$alert['id']}'>";
        echo htmlspecialchars($alert['message_content']);
        echo "<button type='button' class='close-btn' data-alert-id='{$alert['id']}' aria-label='Close'>&times;</button>";
        echo "</div>";
    }
    ?>