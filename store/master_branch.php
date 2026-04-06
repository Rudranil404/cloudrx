<?php
include 'templates/_header.php';

// Permission Check
if (!has_permission('manage_branches')) {
    echo "<div class='alert alert-danger'><strong>Access Denied:</strong> You do not have permission to manage branches.</div>";
    include 'templates/_footer.php';
    exit();
}

// ### START: NEW FEATURE - Fetch Branch Statistics ###
$stats_stmt = $pdo->prepare("
    SELECT
        COUNT(id) AS total_branches,
        SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active_branches,
        SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) AS inactive_branches
    FROM branches
    WHERE store_id = ?
");
$stats_stmt->execute([$_SESSION['store_id']]);
$branch_stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);
// ### END: NEW FEATURE ###


// ### START: BRANCH LIMIT CHECK ###
$limit_reached = false;
$branch_limit = 0;

// 1. Get the branch limit for the current store
$stmt_limit = $pdo->prepare("SELECT branch_limit FROM stores WHERE id = ?");
$stmt_limit->execute([$_SESSION['store_id']]);
$branch_limit = $stmt_limit->fetchColumn();

if (is_numeric($branch_limit) && $branch_limit > 0) {
    // 2. Count current branches using the pre-fetched stats
    $current_branches = $branch_stats['total_branches'] ?? 0;

    // 3. Set a flag if the limit is reached
    if ($current_branches >= $branch_limit) {
        $limit_reached = true;
    }
}
// ### END: BRANCH LIMIT CHECK ###


// Handle Edit Request
$edit_mode = false;
$branch_to_edit = null;
if (isset($_GET['edit_id'])) {
    $edit_id = $_GET['edit_id'];
    $stmt = $pdo->prepare("SELECT * FROM branches WHERE id = ? AND store_id = ?");
    $stmt->execute([$edit_id, $_SESSION['store_id']]);
    $branch_to_edit = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($branch_to_edit) {
        $edit_mode = true;
    }
}

// --- FILTERING & PAGINATION LOGIC ---
$search_term = $_GET['search'] ?? '';
$filter_status = $_GET['status'] ?? 'Active';

// Pagination variables
$per_page = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 10;
$allowed_per_page = [10, 20, 50, 100, 500];
if (!in_array($per_page, $allowed_per_page)) {
    $per_page = 10;
}
$current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($current_page < 1) $current_page = 1;
$offset = ($current_page - 1) * $per_page;

// Base SQL for counting total records
$count_sql = "SELECT COUNT(id) FROM branches WHERE store_id = ?";
$count_params = [$_SESSION['store_id']];

// Base SQL for fetching current page records
$sql = "SELECT * FROM branches WHERE store_id = ?";
$params = [$_SESSION['store_id']];

// Append filters to both queries
if (!empty($search_term)) {
    $sql .= " AND branch_name LIKE ?";
    $count_sql .= " AND branch_name LIKE ?";
    $params[] = '%' . $search_term . '%';
    $count_params[] = '%' . $search_term . '%';
}
if ($filter_status !== 'All') {
    $sql .= " AND is_active = ?";
    $count_sql .= " AND is_active = ?";
    $params[] = ($filter_status === 'Active') ? 1 : 0;
    $count_params[] = ($filter_status === 'Active') ? 1 : 0;
}
$sql .= " ORDER BY branch_name ASC LIMIT " . (int)$per_page . " OFFSET " . (int)$offset;

// Execute count query to get total records
$stmt_count = $pdo->prepare($count_sql);
$stmt_count->execute($count_params);
$total_records = $stmt_count->fetchColumn();
$total_pages = ceil($total_records / $per_page);

// Execute main query to get branches for current page
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$branches = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="row mb-4">
    <div class="col-md-4">
        <div class="card text-white bg-primary">
            <div class="card-body text-center">
                <i class="fas fa-store fa-3x mb-2"></i>
                <h5 class="card-title">Total Branches</h5>
                <p class="card-text fs-4 fw-bold"><?= $branch_stats['total_branches'] ?? 0 ?></p>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card text-white bg-success">
            <div class="card-body text-center">
                <i class="fas fa-check-circle fa-3x mb-2"></i>
                <h5 class="card-title">Active Branches</h5>
                <p class="card-text fs-4 fw-bold"><?= $branch_stats['active_branches'] ?? 0 ?></p>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card text-white bg-danger">
            <div class="card-body text-center">
                <i class="fas fa-times-circle fa-3x mb-2"></i>
                <h5 class="card-title">Inactive Branches</h5>
                <p class="card-text fs-4 fw-bold"><?= $branch_stats['inactive_branches'] ?? 0 ?></p>
            </div>
        </div>
    </div>
</div>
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
    <div class="col-md-4">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><?= $edit_mode ? 'Edit Branch' : 'Add New Branch' ?></h5>
            </div>
            <div class="card-body">

                <?php if ($limit_reached && !$edit_mode): ?>
                    <div class="alert alert-warning">
                        <strong>Limit Reached:</strong> You cannot add new branches. Your plan allows for a maximum of <strong><?= $branch_limit ?></strong> branches.
                    </div>
                <?php endif; ?>

                <form action="_actions.php" method="POST">
                    <input type="hidden" name="action" value="<?= $edit_mode ? 'update_branch' : 'add_branch' ?>">
                    <?php if ($edit_mode): ?>
                        <input type="hidden" name="id" value="<?= $branch_to_edit['id'] ?>">
                    <?php endif; ?>
                    
                    <div class="mb-3">
                        <label for="branch_name" class="form-label">Branch Name</label>
                        <input type="text" class="form-control" id="branch_name" name="branch_name" value="<?= htmlspecialchars($branch_to_edit['branch_name'] ?? '') ?>" required <?= ($limit_reached && !$edit_mode) ? 'disabled' : '' ?>>
                    </div>
                    <div class="mb-3">
                        <label for="address" class="form-label">Address</label>
                        <textarea class="form-control" id="address" name="address" <?= ($limit_reached && !$edit_mode) ? 'disabled' : '' ?>><?= htmlspecialchars($branch_to_edit['address'] ?? '') ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label for="is_active" class="form-label">Status</label>
                        <select class="form-select" id="is_active" name="is_active" required <?= ($limit_reached && !$edit_mode) ? 'disabled' : '' ?>>
                            <option value="1" <?= (($branch_to_edit['is_active'] ?? '1') == '1') ? 'selected' : '' ?>>Active</option>
                            <option value="0" <?= (($branch_to_edit['is_active'] ?? '') == '0') ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary" <?= ($limit_reached && !$edit_mode) ? 'disabled' : '' ?>><?= $edit_mode ? 'Update' : 'Add' ?></button>
                    <?php if ($edit_mode): ?>
                        <a href="master_branch.php" class="btn btn-secondary">Cancel</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>

  <div class="col-md-8">
    <div class="card">
        <div class="card-header">
            <h5 class="mb-0">Branch List</h5>
        </div>
        <div class="card-body">
            <form action="master_branch.php" method="GET" class="mb-4 p-3 border rounded bg-light">
                <div class="row g-3 align-items-end">
                    <div class="col-md-5">
                        <label for="search" class="form-label visually-hidden">Search</label>
                        <input type="text" name="search" id="search" class="form-control" placeholder="Search by name..." value="<?= htmlspecialchars($search_term) ?>">
                    </div>
                    <div class="col-md-3">
                        <label for="status" class="form-label visually-hidden">Status</label>
                        <select name="status" id="status" class="form-select" onchange="this.form.submit()">
                            <option value="All" <?= ($filter_status == 'All') ? 'selected' : '' ?>>All Statuses</option>
                            <option value="Active" <?= ($filter_status == 'Active') ? 'selected' : '' ?>>Active</option>
                            <option value="Inactive" <?= ($filter_status == 'Inactive') ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label for="per_page" class="form-label visually-hidden">Show</label>
                        <select name="per_page" id="per_page" class="form-select" onchange="this.form.submit()">
                            <?php
                            $per_page_options = [10, 20, 50, 100, 500];
                            foreach ($per_page_options as $option) {
                                echo "<option value=\"{$option}\"" . ($per_page == $option ? ' selected' : '') . ">{$option} entries</option>";
                            }
                            ?>
                        </select>
                    </div>
                    <div class="col-md-2 text-end">
                        <button type="submit" class="btn btn-primary w-100">Search</button>
                    </div>
                </div>
            </form>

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
                <table class="table table-striped table-hover">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Branch Name</th>
                            <th>Address</th> <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($branches)): ?>
                            <tr><td colspan="5" class="text-center">No branches found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($branches as $branch): ?>
                            <tr>
                                <td><?= htmlspecialchars($branch['id']) ?></td>
                                <td><?= htmlspecialchars($branch['branch_name']) ?></td>
                                <td><?= htmlspecialchars($branch['address']) ?></td> <td>
                                    <?php if ($branch['is_active']): ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger">Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td><a href="master_branch.php?edit_id=<?= $branch['id'] ?>" class="btn btn-sm btn-info"><i class="fas fa-edit"></i> Edit</a></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <nav aria-label="Page navigation">
                <ul class="pagination justify-content-center">
                    <li class="page-item <?= ($current_page <= 1) ? 'disabled' : '' ?>">
                        <a class="page-link" href="?page=<?= $current_page - 1 ?>&search=<?= htmlspecialchars($search_term) ?>&status=<?= htmlspecialchars($filter_status) ?>&per_page=<?= $per_page ?>" aria-label="Previous">
                            <span aria-hidden="true">&laquo;</span>
                        </a>
                    </li>
                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <li class="page-item <?= ($i == $current_page) ? 'active' : '' ?>">
                            <a class="page-link" href="?page=<?= $i ?>&search=<?= htmlspecialchars($search_term) ?>&status=<?= htmlspecialchars($filter_status) ?>&per_page=<?= $per_page ?>"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?= ($current_page >= $total_pages) ? 'disabled' : '' ?>">
                        <a class="page-link" href="?page=<?= $current_page + 1 ?>&search=<?= htmlspecialchars($search_term) ?>&status=<?= htmlspecialchars($filter_status) ?>&per_page=<?= $per_page ?>" aria-label="Next">
                            <span aria-hidden="true">&raquo;</span>
                        </a>
                    </li>
                </ul>
            </nav>
        </div>
    </div>
</div>
</div>

<?php include 'templates/_footer.php'; ?>