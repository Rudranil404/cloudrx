<?php
// /cloudrx/store_admin/role_management.php
include 'templates/_header.php';

// Permission Check
if (!has_permission('manage_roles')) {
    echo "<div class='alert alert-danger'><strong>Access Denied:</strong> You do not have permission to perform this action.</div>";
    include 'templates/_footer.php';
    exit();
}

// Define available permissions
$available_permissions = [
     'Dashboard' => [
        'view_dashboard'                 => 'View Dashboard Welcome Message',
        'view_dashboard_purchase_stats'  => 'View Purchase (PO & PE) Statistics',
        'view_dashboard_stock_stats'     => 'View Stock & Expiry Statistics'
    ],
     'Masters' => [
        'manage_branches' => 'Manage Branches',
        'manage_items' => 'Manage Items (Add/Edit)',
        'view_item_details' => 'View Item Details (Read-only)',
        'manage_categories' => 'Manage Categories',
        'manage_types' => 'Manage Types',
        'manage_leafs' => 'Manage Leafs/Strips',
        'manage_box_sizes' => 'Manage Box Sizes',
        'manage_units' => 'Manage Units',
        'manage_packs' => 'Manage Packs',
        'manage_dealers' => 'Manage Dealers (Add/Edit)',
        'view_dealer_details' => 'View Dealer Details (Read-only)',
    ],
     'Modals' => [
        'view_promotional_modals'   => 'View Promotional Messages List',
        'create_promotional_modals' => 'Create New Promotional Messages',
        'edit_promotional_modals'   => 'Edit Existing Promotional Messages',
        'delete_promotional_modals' => 'Delete Promotional Messages'
    ],
    'User Control' => [
        'manage_users' => 'Manage Users (Add/Edit)',
        'view_user_details' => 'View User Details (Read-only)',
        'manage_roles' => 'Manage Roles',
        'view_login_history' => 'View Login History',
        'view_activity_log' => 'View Activity Log',
    ],
    'Branch Permissions' => [
        'filter_by_branch' => 'Filter lists & reports by any branch',
        'create_for_other_branches' => 'Create entries (Sales, PO, etc.) for any branch'
    ],
    'Purchase' => [
        'view_purchase_orders' => 'View Purchase Order List',
        'create_purchase_order' => 'Create New Purchase Order',
        'edit_purchase_order' => 'Edit Pending Purchase Orders',
        'cancel_purchase_order' => 'Cancel Purchase Orders',
        'view_purchase_entries' => 'View Purchase Entry List',
        'create_purchase_entry' => 'Create New Purchase Entry (Receive Goods)',
        'create_remaining_stock_entry' => 'Create Remaining Stock Entry',
        'view_remaining_stock_entries' => 'View Remaining Stock Entry List',
    ],
    'Sales' => [
        'view_sales_list'         => 'View Sales Invoice List',
        'create_sales_invoice'    => 'Create New Sales Invoice',
        'edit_sales_invoice'      => 'Edit Existing Sales Invoice',
        'view_sales_invoice'      => 'View/Print Sales Invoice Details',
        'take_payment_for_sale'   => 'Take Payment for Due Invoices'
    ],
    'Reports' => [
        'view_stock_report'    => 'View Stock & Notebook Report',
        'view_expiry_report'   => 'View Expiry Report',
        'view_sales_mis'       => 'View Sales MIS Report',
        'view_po_mis'          => 'View Purchase Order (PO) MIS Report',
        'view_pe_mis'          => 'View Purchase Entry (PE) MIS Report',
        'view_pl_mis'          => 'View Profit & Loss (P&L) MIS Report',
        'view_gst_mis'         => 'View GST MIS Report'
    ],
    'Settings' => [
        'manage_settings' => 'Manage Clinic Settings',
        'reset_initial_stock_prompt' => 'Reset Initial Stock Prompt',
    ]
];


// --- Create a flattened lookup array for permission labels ---
$permissions_lookup = [];
foreach ($available_permissions as $group) {
    $permissions_lookup = array_merge($permissions_lookup, $group);
}


// Handle Edit Request
$edit_mode = false;
$role_to_edit = null;
$role_permissions = [];
if(isset($_GET['edit_id'])) {
    $edit_id = $_GET['edit_id'];
    $stmt = $pdo->prepare("SELECT * FROM roles WHERE id = ? AND store_id = ?");
    $stmt->execute([$edit_id, $_SESSION['store_id']]);
    $role_to_edit = $stmt->fetch(PDO::FETCH_ASSOC);
    if($role_to_edit) {
        $edit_mode = true;
        $role_permissions = explode(',', $role_to_edit['permissions'] ?? '');
    }
}

// --- FILTERING LOGIC ---
$filter_status = $_GET['status'] ?? 'Active'; 
$filter_branch_id = $_GET['branch_id'] ?? '';

// Fetch branches for filter
$stmt_branches = $pdo->prepare("SELECT id, branch_name FROM branches WHERE store_id = ? AND is_active = 1 ORDER BY branch_name");
$stmt_branches->execute([$_SESSION['store_id']]);
$all_branches = $stmt_branches->fetchAll(PDO::FETCH_ASSOC);

// Base SQL to get roles and a subquery to get branches where the role is used
$sql = "
    SELECT
        r.*,
        (SELECT GROUP_CONCAT(DISTINCT b.branch_name ORDER BY b.branch_name SEPARATOR ', ')
         FROM store_users u_inner
         LEFT JOIN branches b ON u_inner.branch_id = b.id
         WHERE u_inner.role_id = r.id) AS branches_using_role
    FROM roles r
";

// Conditionally join store_users only when filtering by branch to improve performance
if (!empty($filter_branch_id)) {
    $sql .= " JOIN store_users u ON r.id = u.role_id";
}

$sql .= " WHERE r.store_id = ?";
$params = [$_SESSION['store_id']];

if ($filter_status !== 'All') {
    $sql .= " AND r.status = ?";
    $params[] = $filter_status;
}

if (!empty($filter_branch_id)) {
    $sql .= " AND u.branch_id = ?";
    $params[] = $filter_branch_id;
    // Group by role to avoid duplicates when multiple users in the same branch have the same role
    $sql .= " GROUP BY r.id, r.role_name";
}

$sql .= " ORDER BY r.role_name ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$roles = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<?php 
if ($is_initial_stock_pending) : 
?>
    <div class="alert alert-warning" role="alert">
      <h4 class="alert-heading">⚠️ Initial Stock Upload is Active!</h4>
      <p>Your store is currently in the initial stock upload mode. You must complete this process before using the regular purchase features.</p>
      <hr>
      <p class="mb-0">Click here to go to the <a href="remaining_stock_entry.php" class="alert-link">Remaining Stock Entry</a> page.</p>
    </div>
<?php endif; 
?>

<div class="row">
    <div class="col-md-5">
        <div class="card">
            <div class="card-header"><h5 class="mb-0"><?= $edit_mode ? 'Edit Role' : 'Create New Role' ?></h5></div>
            <div class="card-body">
                <form action="_actions.php" method="POST">
                    <input type="hidden" name="action" value="<?= $edit_mode ? 'update_role' : 'add_role' ?>">
                      <?php if($edit_mode) echo "<input type='hidden' name='id' value='{$role_to_edit['id']}'>"; ?>
                    <div class="mb-3">
                        <label for="role_name" class="form-label">Role Name</label>
                        <input type="text" name="role_name" id="role_name" class="form-control" value="<?= htmlspecialchars($role_to_edit['role_name'] ?? '') ?>" required>
                    </div>

                    <div class="mb-3">
                        <label for="status" class="form-label">Status</label>
                        <select class="form-select" id="status" name="status" required>
                            <option value="Active" <?= (($role_to_edit['status'] ?? 'Active') == 'Active') ? 'selected' : '' ?>>Active</option>
                            <option value="Inactive" <?= (($role_to_edit['status'] ?? '') == 'Inactive') ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>
                    
                    <h6>Permissions</h6>
                    <hr>
                    
                    <div class="mb-3 form-check">
                        <input class="form-check-input" type="checkbox" id="selectAllPermissions">
                        <label class="form-check-label" for="selectAllPermissions"><strong>Select All / Deselect All</strong></label>
                    </div>

                    <div id="permissionsContainer">
                        <?php foreach($available_permissions as $group_name => $permissions): ?>
                            <div class="mb-3">
                                <strong><?= $group_name ?></strong>
                                <?php foreach($permissions as $key => $label): ?>
                                    <div class="form-check">
                                        <input class="form-check-input permission-checkbox" type="checkbox" name="permissions[]" value="<?= $key ?>" id="perm_<?= $key ?>" <?= in_array($key, $role_permissions) ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="perm_<?= $key ?>"><?= $label ?></label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <button type="submit" class="btn btn-primary mt-3"><?= $edit_mode ? 'Update Role' : 'Create Role' ?></button>
                      <?php if ($edit_mode): ?>
                        <a href="role_management.php" class="btn btn-secondary mt-3">Cancel</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>
    <div class="col-md-7">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">Role List</h5>
                <form action="role_management.php" method="GET" class="d-flex align-items-center gap-2">
                    <select name="branch_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">Filter by Branch</option>
                        <option value="">All Branches</option>
                        <?php foreach ($all_branches as $branch): ?>
                            <option value="<?= $branch['id'] ?>" <?= ($filter_branch_id == $branch['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($branch['branch_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="All" <?= ($filter_status == 'All') ? 'selected' : '' ?>>All Statuses</option>
                        <option value="Active" <?= ($filter_status == 'Active') ? 'selected' : '' ?>>Active</option>
                        <option value="Inactive" <?= ($filter_status == 'Inactive') ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </form>
            </div>
            <div class="card-body">
                  <?php
                if (isset($_SESSION['success_message'])) {
                    echo '<div class="alert alert-success">' . $_SESSION['success_message'] . '</div>';
                    unset($_SESSION['success_message']);
                }
                if (isset($_SESSION['error_message'])) {
                    echo '<div class="alert alert-danger">' . $_SESSION['error_message'] . '</div>';
                    unset($_SESSION['error_message']);
                }
                ?>
                  <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Role Name</th>
                                <th>Assigned Permissions</th>
                                <th>Branches in Use</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($roles as $role): ?>
                            <tr>
                                <td><?= htmlspecialchars($role['role_name']) ?></td>
                                <td>
                                    <div style="max-height: 80px; overflow-y: auto; font-size: 0.8em;">
                                    <?php
                                        $role_perms = !empty($role['permissions']) ? explode(',', $role['permissions']) : [];
                                        if (empty($role_perms)) {
                                            echo '<span class="badge bg-light text-dark">No permissions assigned</span>';
                                        } else {
                                            foreach ($role_perms as $perm_key) {
                                                $perm_label = $permissions_lookup[$perm_key] ?? htmlspecialchars(ucfirst(str_replace('_', ' ', $perm_key)));
                                                echo '<span class="badge bg-info text-dark m-1">' . htmlspecialchars($perm_label) . '</span>';
                                            }
                                        }
                                    ?>
                                    </div>
                                </td>
                                <td>
                                    <?php if (!empty($role['branches_using_role'])): ?>
                                        <small><?= htmlspecialchars($role['branches_using_role']) ?></small>
                                    <?php else: ?>
                                        <small class="text-muted">Not in use</small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-<?= $role['status'] == 'Active' ? 'success' : 'danger' ?>">
                                        <?= htmlspecialchars($role['status']) ?>
                                    </span>
                                </td>
                                <td><a href="role_management.php?edit_id=<?= $role['id'] ?>" class="btn btn-sm btn-info"><i class="fas fa-edit"></i> Edit</a></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                  </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const selectAllCheckbox = document.getElementById('selectAllPermissions');
    const permissionCheckboxes = document.querySelectorAll('.permission-checkbox');

    selectAllCheckbox.addEventListener('change', function() {
        permissionCheckboxes.forEach(checkbox => {
            checkbox.checked = this.checked;
        });
    });

    permissionCheckboxes.forEach(checkbox => {
        checkbox.addEventListener('change', function() {
            const allChecked = Array.from(permissionCheckboxes).every(cb => cb.checked);
            selectAllCheckbox.checked = allChecked;
        });
    });

    const allCheckedOnLoad = Array.from(permissionCheckboxes).every(cb => cb.checked);
    if (permissionCheckboxes.length > 0 && allCheckedOnLoad) {
        selectAllCheckbox.checked = true;
    }
});
</script>

<?php include 'templates/_footer.php'; ?>