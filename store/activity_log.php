<?php
// /cloudrx/store_admin/activity_log.php
include 'templates/_header.php';

// Permission check
if (!has_permission('view_activity_log')) {
    echo "<div class='alert alert-danger'><strong>Access Denied:</strong> You do not have permission to view this page.</div>";
    include 'templates/_footer.php';
    exit();
}

$store_id = $_SESSION['store_id'];

// --- FILTERING LOGIC ---
$filter_user_id = $_GET['user_id'] ?? '';
$filter_action_type = $_GET['action_type'] ?? '';
$filter_from_date = $_GET['from_date'] ?? '';
$filter_to_date = $_GET['to_date'] ?? '';
$filter_branch_id = $_GET['branch_id'] ?? ''; // New branch filter

$is_admin = ($_SESSION['user_type'] === 'admin' || isset($_SESSION['super_admin_id']));

// If a non-admin user is logged in, force the filter to their assigned branch
if (!$is_admin && isset($_SESSION['branch_id'])) {
    $filter_branch_id = $_SESSION['branch_id'];
}

// Determine if the *required* date filters are active
$date_filters_provided = !empty($filter_from_date) && !empty($filter_to_date);

$logs = []; // Initialize $logs as an empty array
$show_logs_table = false; // Flag to control table visibility

// Only fetch logs if the mandatory date filters are provided
if ($date_filters_provided) {
    $show_logs_table = true; // We can show the table if dates are provided

    // Base query with join to branches table
    $sql = "
        SELECT al.*, b.branch_name 
        FROM activity_logs al
        LEFT JOIN branches b ON al.branch_id = b.id
        WHERE al.store_id = :store_id
    ";
    $params = [':store_id' => $store_id];

    // Append mandatory date filters
    $sql .= " AND al.timestamp >= :from_date";
    $params[':from_date'] = $filter_from_date . ' 00:00:00';
    $sql .= " AND al.timestamp <= :to_date";
    $params[':to_date'] = $filter_to_date . ' 23:59:59';

    // Append optional filters
    if (!empty($filter_user_id)) {
        $sql .= " AND (al.user_id = :user_id OR (al.user_id IS NULL AND :user_id = 'admin'))";
        $params[':user_id'] = $filter_user_id;
    }
    if (!empty($filter_action_type)) {
        $sql .= " AND al.action_type = :action_type";
        $params[':action_type'] = $filter_action_type;
    }
    if (!empty($filter_branch_id)) {
        $sql .= " AND al.branch_id = :branch_id";
        $params[':branch_id'] = $filter_branch_id;
    }


    $sql .= " ORDER BY al.timestamp DESC"; // Order first

    // Always apply LIMIT 500 when filters are active
    $sql .= " LIMIT 500";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
}


// Fetch users for the filter dropdown (always needed)
$stmt_users = $pdo->prepare("SELECT id, full_name FROM store_users WHERE store_id = ? ORDER BY full_name ASC");
$stmt_users->execute([$store_id]);
$all_users = $stmt_users->fetchAll(PDO::FETCH_ASSOC);

// Fetch branches for the filter dropdown
$stmt_branches = $pdo->prepare("SELECT id, branch_name FROM branches WHERE store_id = ? AND is_active = 1 ORDER BY branch_name");
$stmt_branches->execute([$store_id]);
$all_branches = $stmt_branches->fetchAll(PDO::FETCH_ASSOC);


// Fetch distinct action types for the filter (always needed)
$stmt_actions = $pdo->prepare("SELECT DISTINCT action_type FROM activity_logs WHERE store_id = ? ORDER BY action_type ASC");
$stmt_actions->execute([$store_id]);
$action_types = $stmt_actions->fetchAll(PDO::FETCH_COLUMN);
?>

<div class="card">
    <div class="card-header">
        <h5 class="mb-0">User Activity Log</h5>
    </div>
    <div class="card-body">
        <form action="activity_log.php" method="GET" class="mb-4 p-3 border rounded bg-light">
            <div class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label for="user_id" class="form-label">Filter by User</label>
                    <select id="user_id" name="user_id" class="form-select">
                        <option value="">All Users</option>
                        <option value="admin" <?= ($filter_user_id == 'admin') ? 'selected' : '' ?>>Store Admin</option>
                        <?php foreach ($all_users as $user): ?>
                            <option value="<?= $user['id'] ?>" <?= ($filter_user_id == $user['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($user['full_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="branch_id" class="form-label">Filter by Branch</label>
                    <select id="branch_id" name="branch_id" class="form-select" <?= !$is_admin ? 'disabled' : '' ?>>
                        <option value="">All Branches</option>
                        <?php foreach ($all_branches as $branch): ?>
                            <option value="<?= $branch['id'] ?>" <?= ($filter_branch_id == $branch['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($branch['branch_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="action_type" class="form-label">Filter by Action</label>
                    <select id="action_type" name="action_type" class="form-select">
                        <option value="">All Actions</option>
                        <?php foreach ($action_types as $type): ?>
                            <option value="<?= htmlspecialchars($type) ?>" <?= ($filter_action_type == $type) ? 'selected' : '' ?>>
                                <?= htmlspecialchars(ucfirst(strtolower($type))) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Date Range <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <input type="date" name="from_date" class="form-control" value="<?= htmlspecialchars($filter_from_date) ?>" required>
                        <input type="date" name="to_date" class="form-control" value="<?= htmlspecialchars($filter_to_date) ?>" required>
                    </div>
                </div>
                <div class="col-md-2 text-end">
                    <button type="submit" class="btn btn-success"><i class="fas fa-filter"></i> Filter</button>
                    <a href="activity_log.php" class="btn btn-secondary"><i class="fas fa-undo"></i></a>
                </div>
            </div>
        </form>

        <?php if (!$date_filters_provided): ?>
            <div class="alert alert-warning" role="alert">
                Please select a "From Date" and "To Date" to view the activity log.
            </div>
        <?php elseif ($show_logs_table && empty($logs)): ?>
            <div class="alert alert-info" role="alert">
                No activity found matching your criteria for the selected date range.
            </div>
        <?php endif; ?>
        
        <?php if ($show_logs_table && !empty($logs)): ?>
            <div class="alert alert-info mt-3" role="alert">
                Only the most recent 500 entries are shown.
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-striped">
                    <thead class="table-light">
                        <tr>
                            <th>Timestamp</th>
                            <th>User</th>
                            <th>Branch</th>
                            <th>Action</th>
                            <th>Description</th>
                            <th>IP Address</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td><?= date('d-M-Y h:i A', strtotime($log['timestamp'])) ?></td>
                                <td><?= htmlspecialchars($log['user_name']) ?></td>
                                <td><?= htmlspecialchars($log['branch_name'] ?? 'N/A') ?></td>
                                <td>
                                    <span class="badge bg-secondary"><?= htmlspecialchars($log['action_type']) ?></span>
                                </td>
                                <td><?= htmlspecialchars($log['description']) ?></td>
                                <td><?= htmlspecialchars($log['ip_address']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include 'templates/_footer.php'; ?>
