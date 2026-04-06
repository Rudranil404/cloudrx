<?php
// /cloudrx/store_admin/remaining_stock_entry_list.php
include 'templates/_header.php';

$store_id = $_SESSION['store_id'];
$is_admin = ($_SESSION['user_type'] === 'admin' || isset($_SESSION['super_admin_id']));

// --- FILTERING LOGIC ---
$search_term = $_GET['search'] ?? '';
$filter_branch_id = $_GET['branch_id'] ?? '';

// If a non-admin user is logged in, force the filter to their assigned branch
if (!$is_admin && isset($_SESSION['branch_id'])) {
    $filter_branch_id = $_SESSION['branch_id'];
}

// Fetch branches for the filter dropdown
$stmt_branches = $pdo->prepare("SELECT id, branch_name FROM branches WHERE store_id = ? AND is_active = 1 ORDER BY branch_name");
$stmt_branches->execute([$store_id]);
$all_branches = $stmt_branches->fetchAll(PDO::FETCH_ASSOC);


// Base query - Lists all active item stock by batch.
$sql = "
    SELECT
        its.id AS stock_id,
        i.item_name,
        its.batch_no,
        its.expiry_date,
        its.quantity,
        its.mrp,
        its.cost_price,
        (its.quantity * its.cost_price) AS total_value,
        b.branch_name
    FROM item_stock its
    JOIN items i ON its.item_id = i.id
    LEFT JOIN branches b ON its.branch_id = b.id
    WHERE its.store_id = :store_id
";
$params = [':store_id' => $store_id];

// Append search filter
if (!empty($search_term)) {
    $sql .= " AND (i.item_name LIKE :search_term OR its.batch_no LIKE :search_term)";
    $params[':search_term'] = '%' . $search_term . '%';
}

// Append branch filter
if (!empty($filter_branch_id)) {
    $sql .= " AND its.branch_id = :branch_id";
    $params[':branch_id'] = $filter_branch_id;
}


$sql .= " ORDER BY its.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$remaining_stock_entries = $stmt->fetchAll(PDO::FETCH_ASSOC);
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

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">Remaining Stock Entry List</h5>
        <?php if ($store['initial_stock_upload_status'] !== 'Completed' && $_SESSION['user_type'] === 'admin'): ?>
            <a href="remaining_stock_entry.php" class="btn btn-primary"><i class="fas fa-plus"></i> Add More Remaining Stock</a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <form action="remaining_stock_entry_list.php" method="GET" class="mb-4 p-3 border rounded bg-light">
            <div class="row g-3 align-items-end">
                <div class="col-md-5">
                    <label for="search" class="form-label">Search Item Name or Batch No.</label>
                    <input type="text" id="search" name="search" class="form-control" value="<?= htmlspecialchars($search_term) ?>" placeholder="e.g., Paracetamol or BATCH123">
                </div>
                <div class="col-md-4">
                    <label for="branch_id" class="form-label">Branch</label>
                    <select id="branch_id" name="branch_id" class="form-select" <?= !$is_admin ? 'disabled' : '' ?>>
                        <option value="">All Branches</option>
                        <?php foreach ($all_branches as $branch): ?>
                            <option value="<?= $branch['id'] ?>" <?= ($filter_branch_id == $branch['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($branch['branch_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 text-end">
                    <button type="submit" class="btn btn-success"><i class="fas fa-filter"></i> Filter</button>
                    <a href="remaining_stock_entry_list.php" class="btn btn-secondary"><i class="fas fa-undo"></i> Reset</a>
                </div>
            </div>
        </form>

        <?php
        if (isset($_SESSION['success_message'])) {
            echo '<div class="alert alert-success">' . htmlspecialchars($_SESSION['success_message']) . '</div>';
            unset($_SESSION['success_message']);
        }
        ?>
        <div class="table-responsive">
            <table class="table table-hover table-striped">
                <thead>
                    <tr>
                        <th>Item Name</th>
                        <th>Branch</th>
                        <th>Batch No.</th>
                        <th>Expiry Date</th>
                        <th>Quantity</th>
                        <th>MRP</th>
                        <th>Cost Price</th>
                        <th>Total Value</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($remaining_stock_entries)): ?>
                        <tr><td colspan="8" class="text-center">No remaining stock entries found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($remaining_stock_entries as $entry): ?>
                            <tr>
                                <td><?= htmlspecialchars($entry['item_name']) ?></td>
                                <td><?= htmlspecialchars($entry['branch_name'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($entry['batch_no']) ?></td>
                                <td><?= date('d-M-Y', strtotime($entry['expiry_date'])) ?></td>
                                <td><?= htmlspecialchars($entry['quantity']) ?></td>
                                <td>₹<?= number_format($entry['mrp'], 2) ?></td>
                                <td>₹<?= number_format($entry['cost_price'], 2) ?></td>
                                <td>₹<?= number_format($entry['total_value'], 2) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include 'templates/_footer.php'; ?>