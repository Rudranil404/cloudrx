<?php
// /cloudrx/store_admin/login_history.php
include 'templates/_header.php';

// --- FILTERING LOGIC ---
$filter_user_id = $_GET['user_id'] ?? '';
$filter_from_date = $_GET['from_date'] ?? '';
$filter_to_date = $_GET['to_date'] ?? '';
$filter_branch_id = $_GET['branch_id'] ?? ''; // New branch filter

$is_admin = ($_SESSION['user_type'] === 'admin' || isset($_SESSION['super_admin_id']));

// If a non-admin user is logged in, force the filter to their assigned branch
if (!$is_admin && isset($_SESSION['branch_id'])) {
    $filter_branch_id = $_SESSION['branch_id'];
}

// Determine if the *required* date filters are provided
$date_filters_provided = !empty($filter_from_date) && !empty($filter_to_date);

$history = []; // Initialize $history as an empty array
$show_history_table = false; // Flag to control table visibility

// Only fetch history if the mandatory date filters are provided
if ($date_filters_provided) {
    $show_history_table = true; // We can show the table if dates are provided

    // Base query with joins to get role and branch names
    $sql = "
        SELECT 
            lh.*, 
            r.role_name,
            b.branch_name
        FROM login_history lh
        LEFT JOIN store_users su ON lh.user_id = su.id AND lh.user_type = 'Store User'
        LEFT JOIN roles r ON su.role_id = r.id
        LEFT JOIN branches b ON lh.branch_id = b.id
        WHERE lh.store_id = :store_id
    ";
    $params = [':store_id' => $_SESSION['store_id']];

    // Append mandatory date filters
    $sql .= " AND DATE(lh.login_time) >= :from_date";
    $params[':from_date'] = $filter_from_date;
    $sql .= " AND DATE(lh.login_time) <= :to_date";
    $params[':to_date'] = $filter_to_date;

    // Append optional user filter
    if (!empty($filter_user_id)) {
        if ($filter_user_id === 'admin') {
            $sql .= " AND lh.user_id IS NULL AND lh.user_type = 'Store Admin'";
        } else {
            $sql .= " AND lh.user_id = :user_id";
            $params[':user_id'] = $filter_user_id;
        }
    }
    
    // Append optional branch filter
    if (!empty($filter_branch_id)) {
        $sql .= " AND lh.branch_id = :branch_id";
        $params[':branch_id'] = $filter_branch_id;
    }


    $sql .= " ORDER BY lh.login_time DESC LIMIT 200";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $history = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Fetch users for the filter dropdown (always needed)
$stmt_users = $pdo->prepare("SELECT id, full_name FROM store_users WHERE store_id = ? ORDER BY full_name");
$stmt_users->execute([$_SESSION['store_id']]);
$all_users = $stmt_users->fetchAll(PDO::FETCH_ASSOC);

// Fetch branches for the filter dropdown
$stmt_branches = $pdo->prepare("SELECT id, branch_name FROM branches WHERE store_id = ? AND is_active = 1 ORDER BY branch_name");
$stmt_branches->execute([$_SESSION['store_id']]);
$all_branches = $stmt_branches->fetchAll(PDO::FETCH_ASSOC);

?>

<div class="card">
    <div class="card-header"><h5 class="mb-0">User Login History</h5></div>
    <div class="card-body">
        <form action="login_history.php" method="GET" class="mb-4 p-3 border rounded bg-light">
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
                <div class="col-md-3">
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
                <div class="col-md-4">
                    <label class="form-label">Filter by Date Range <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <input type="date" name="from_date" class="form-control" value="<?= htmlspecialchars($filter_from_date) ?>" required>
                        <span class="input-group-text">to</span>
                        <input type="date" name="to_date" class="form-control" value="<?= htmlspecialchars($filter_to_date) ?>" required>
                    </div>
                </div>
                <div class="col-md-2 text-end">
                    <button type="submit" class="btn btn-success"><i class="fas fa-filter"></i> Filter</button>
                    <a href="login_history.php" class="btn btn-secondary"><i class="fas fa-undo"></i></a>
                </div>
            </div>
        </form>

        <?php if (!$date_filters_provided): ?>
            <div class="alert alert-warning" role="alert">
                Please select a "From Date" and "To Date" to view the login history.
            </div>
        <?php elseif ($show_history_table && empty($history)): ?>
            <div class="alert alert-info" role="alert">
                No login history found matching your criteria for the selected date range.
            </div>
        <?php endif; ?>

        <?php if ($show_history_table && !empty($history)): ?>
            <div class="alert alert-info mt-3" role="alert">
                Only the most recent 200 entries are shown.
            </div>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Attempted Email</th>
                            <th>User Type / Role</th>
                            <th>Branch</th>
                            <th>IP Address</th>
                            <th>Time</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($history as $entry): ?>
                            <tr>
                                <td><?= htmlspecialchars($entry['attempted_email']) ?></td>
                                <td>
                                    <?php
                                        if ($entry['user_type'] === 'Store Admin') {
                                            echo 'Store Admin';
                                        } elseif (!empty($entry['role_name'])) {
                                            echo htmlspecialchars($entry['role_name']);
                                        } else {
                                            echo 'Store User'; // Fallback
                                        }
                                    ?>
                                </td>
                                <td><?= htmlspecialchars($entry['branch_name'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($entry['ip_address']) ?></td>
                                <td><?= date('d-M-Y h:i A', strtotime($entry['login_time'])) ?></td>
                                <td><span class="badge bg-<?= $entry['status'] == 'Success' ? 'success' : 'danger' ?>"><?= $entry['status'] ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php include 'templates/_footer.php'; ?>