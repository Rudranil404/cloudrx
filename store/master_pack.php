<?php
// /cloudrx/store_admin/master_pack.php
include 'templates/_header.php';

// Permission check
if (!has_permission('manage_packs')) {
    echo "<div class='alert alert-danger'><strong>Access Denied:</strong> You do not have permission to view this page.</div>";
    include 'templates/_footer.php';
    exit();
}

// Handle Edit Request
$edit_mode = false;
$pack_to_edit = null;
if (isset($_GET['edit_id'])) {
    $edit_id = $_GET['edit_id'];
    $stmt = $pdo->prepare("SELECT * FROM item_packs WHERE id = ? AND store_id = ?");
    $stmt->execute([$edit_id, $_SESSION['store_id']]);
    $pack_to_edit = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($pack_to_edit) {
        $edit_mode = true;
    }
}

// --- FILTERING & PAGINATION LOGIC ---
$search_term = $_GET['search'] ?? '';
$filter_status = $_GET['status'] ?? 'Active';

// Pagination variables
$per_page = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 10; // Default to 10 entries
// Ensure per_page is one of the allowed values
$allowed_per_page = [10, 20, 50, 100, 500];
if (!in_array($per_page, $allowed_per_page)) {
    $per_page = 10; // Fallback to default if manipulated
}

$current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($current_page < 1) $current_page = 1;

$offset = ($current_page - 1) * $per_page;


// Base SQL for counting total records
$count_sql = "SELECT COUNT(id) FROM item_packs WHERE store_id = ?";
$count_params = [$_SESSION['store_id']];

// Base SQL for fetching current page records
$sql = "SELECT * FROM item_packs WHERE store_id = ?";
$params = [$_SESSION['store_id']];


// Append filters to both queries
if (!empty($search_term)) {
    $sql .= " AND (pack_name LIKE ? OR pack_details LIKE ?)";
    $count_sql .= " AND (pack_name LIKE ? OR pack_details LIKE ?)";
    $params[] = '%' . $search_term . '%';
    $params[] = '%' . $search_term . '%';
    $count_params[] = '%' . $search_term . '%';
    $count_params[] = '%' . $search_term . '%';
}

if ($filter_status !== 'All') {
    $sql .= " AND status = ?";
    $count_sql .= " AND status = ?";
    $params[] = $filter_status;
    $count_params[] = $filter_status;
}

$sql .= " ORDER BY id DESC LIMIT " . (int)$per_page . " OFFSET " . (int)$offset;

// Execute count query to get total records
$stmt_count = $pdo->prepare($count_sql);
$stmt_count->execute($count_params);
$total_records = $stmt_count->fetchColumn();
$total_pages = ceil($total_records / $per_page);

// Execute main query to get packs for current page
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$packs = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<?php 
// /cloudrx/store_admin/dashboard.php


// START: Add this block to show the indicator
// This variable is set in _header.php
if ($is_initial_stock_pending) : 
?>
    <div class="alert alert-warning" role="alert">
      <h4 class="alert-heading">⚠️ Initial Stock Upload is Active!</h4>
      <p>Your store is currently in the initial stock upload mode. You must complete this process before using the regular purchase features.</p>
      <hr>
      <p class="mb-0">Click here to go to the <a href="remaining_stock_entry.php" class="alert-link">Remaining Stock Entry</a> page.</p>
    </div>
<?php endif; 
// END: End of the new block
?>

<div class="row">
    <div class="col-md-4">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><?= $edit_mode ? 'Edit Pack' : 'Add New Pack' ?></h5>
            </div>
            <div class="card-body">
                <form action="_actions.php" method="POST">
                    <input type="hidden" name="action" value="<?= $edit_mode ? 'update_pack' : 'add_pack' ?>">
                    <?php if ($edit_mode): ?>
                        <input type="hidden" name="id" value="<?= $pack_to_edit['id'] ?>">
                    <?php endif; ?>
                    
                    <div class="mb-3">
                        <label for="pack_name" class="form-label">Pack Name</label>
                        <input type="text" class="form-control" id="pack_name" name="pack_name" value="<?= htmlspecialchars($pack_to_edit['pack_name'] ?? '') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="pack_details" class="form-label">Pack Details</label>
                        <textarea class="form-control" id="pack_details" name="pack_details" placeholder="e.g., 10 Strips x 10 Tablets"><?= htmlspecialchars($pack_to_edit['pack_details'] ?? '') ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label for="status" class="form-label">Status</label>
                        <select class="form-select" id="status" name="status" required>
                            <option value="Active" <?= (($pack_to_edit['status'] ?? 'Active') == 'Active') ? 'selected' : '' ?>>Active</option>
                            <option value="Inactive" <?= (($pack_to_edit['status'] ?? '') == 'Inactive') ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary"><?= $edit_mode ? 'Update' : 'Add' ?></button>
                    <?php if ($edit_mode): ?>
                        <a href="master_pack.php" class="btn btn-secondary">Cancel</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>

   <div class="col-md-8">
    <div class="card">
        <div class="card-header">
            <h5 class="mb-0">Pack List</h5>
        </div>
        <div class="card-body">
            <form action="master_pack.php" method="GET" class="mb-4 p-3 border rounded bg-light">
                <div class="row g-3 align-items-end">
                    <div class="col-md-5">
                        <label for="search" class="form-label visually-hidden">Search</label>
                        <input type="text" name="search" id="search" class="form-control" placeholder="Search packs..." value="<?= htmlspecialchars($search_term) ?>">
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
            ?>
            <div class="table-responsive">
                <table class="table table-striped table-hover">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Pack Name</th>
                            <th>Details</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($packs)): ?>
                            <tr><td colspan="5" class="text-center">No packs found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($packs as $pack): ?>
                            <tr>
                                <td><?= htmlspecialchars($pack['id']) ?></td>
                                <td><?= htmlspecialchars($pack['pack_name']) ?></td>
                                <td><?= htmlspecialchars($pack['pack_details']) ?></td>
                                <td>
                                    <span class="badge bg-<?= $pack['status'] == 'Active' ? 'success' : 'danger' ?>">
                                        <?= $pack['status'] ?>
                                    </span>
                                </td>
                                <td>
                                    <a href="master_pack.php?edit_id=<?= $pack['id'] ?>" class="btn btn-sm btn-info">
                                        <i class="fas fa-edit"></i> Edit
                                    </a>
                                </td>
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