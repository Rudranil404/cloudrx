<?php
// /cloudrx/store_admin/purchase_entry_list.php
include 'templates/_header.php';

$store_id = $_SESSION['store_id'];
$can_filter_by_branch = has_permission('filter_by_branch');

// --- FILTERING LOGIC ---
$search_term = $_GET['search'] ?? '';
$filter_dealer_id = $_GET['dealer_id'] ?? '';
$filter_status = $_GET['status'] ?? ''; 
$filter_from_date = $_GET['from_date'] ?? '';
$filter_to_date = $_GET['to_date'] ?? '';
$filter_branch_id = $_GET['branch_id'] ?? '';

// If a user cannot filter, force the filter to their assigned branch
if (!$can_filter_by_branch && isset($_SESSION['branch_id'])) {
    $filter_branch_id = $_SESSION['branch_id'];
}

// Fetch branches for the filter dropdown
$stmt_branches = $pdo->prepare("SELECT id, branch_name FROM branches WHERE store_id = ? AND is_active = 1 ORDER BY branch_name");
$stmt_branches->execute([$store_id]);
$all_branches = $stmt_branches->fetchAll(PDO::FETCH_ASSOC);


// Base query with joins to get dealer and branch names
$sql = "
    SELECT pe.*, d.dealer_name, b.branch_name
    FROM purchase_entries pe
    JOIN dealers d ON pe.dealer_id = d.id
    LEFT JOIN branches b ON pe.branch_id = b.id
    WHERE pe.store_id = :store_id
";
$params = [':store_id' => $store_id];

// Append filters to the query
if (!empty($search_term)) {
    $sql .= " AND (pe.invoice_no LIKE :search_term OR d.dealer_name LIKE :search_term)";
    $params[':search_term'] = '%' . $search_term . '%';
}
if (!empty($filter_dealer_id)) {
    $sql .= " AND pe.dealer_id = :dealer_id";
    $params[':dealer_id'] = $filter_dealer_id;
}
if ($filter_status !== '') {
    $sql .= " AND pe.status = :status";
    $params[':status'] = $filter_status;
}
if (!empty($filter_from_date)) {
    $sql .= " AND pe.purchase_date >= :from_date";
    $params[':from_date'] = $filter_from_date;
}
if (!empty($filter_to_date)) {
    $sql .= " AND pe.purchase_date <= :to_date";
    $params[':to_date'] = $filter_to_date;
}
if (!empty($filter_branch_id)) {
    $sql .= " AND pe.branch_id = :branch_id";
    $params[':branch_id'] = $filter_branch_id;
}


$sql .= " ORDER BY pe.purchase_date DESC, pe.id DESC";

$limit = 500; 
$sql .= " LIMIT " . $limit;


$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$purchase_entries = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch all dealers for the filter dropdown
$stmt_dealers = $pdo->prepare("SELECT id, dealer_name FROM dealers WHERE store_id = ? ORDER BY dealer_name ASC");
$stmt_dealers->execute([$store_id]);
$all_dealers = $stmt_dealers->fetchAll(PDO::FETCH_ASSOC);
?>
<?php
if (isset($is_initial_stock_pending) && $is_initial_stock_pending) :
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
        <h5 class="mb-0">Purchase Entry List</h5>
        <a href="purchase_entry.php" class="btn btn-primary"><i class="fas fa-plus"></i> New Purchase Entry</a>
    </div>
    <div class="card-body">
        <form action="purchase_entry_list.php" method="GET" class="mb-4 p-3 border rounded bg-light">
            <div class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label for="search" class="form-label">Search Invoice # or Dealer</label>
                    <input type="text" id="search" name="search" class="form-control" value="<?= htmlspecialchars($search_term) ?>">
                </div>
                <div class="col-md-3">
                    <label for="dealer_id" class="form-label">Filter by Dealer</label>
                    <select id="dealer_id" name="dealer_id" class="form-select">
                        <option value="">All Dealers</option>
                        <?php foreach ($all_dealers as $dealer): ?>
                            <option value="<?= $dealer['id'] ?>" <?= ($filter_dealer_id == $dealer['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($dealer['dealer_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="branch_id" class="form-label">Branch</label>
                    <select id="branch_id" name="branch_id" class="form-select" <?= !$can_filter_by_branch ? 'disabled' : '' ?>>
                        <option value="">All Branches</option>
                        <?php foreach ($all_branches as $branch): ?>
                            <option value="<?= $branch['id'] ?>" <?= ($filter_branch_id == $branch['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($branch['branch_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="status" class="form-label">Status</label>
                    <select id="status" name="status" class="form-select">
                        <option value="">All</option>
                        <option value="Active" <?= ($filter_status == 'Active') ? 'selected' : '' ?>>Active</option>
                        <option value="Inactive" <?= ($filter_status == 'Inactive') ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Date Range</label>
                    <div class="input-group">
                        <input type="date" name="from_date" class="form-control" value="<?= htmlspecialchars($filter_from_date) ?>">
                        <input type="date" name="to_date" class="form-control" value="<?= htmlspecialchars($filter_to_date) ?>">
                    </div>
                </div>
                <div class="col-md-6 text-end">
                    <button type="submit" class="btn btn-success"><i class="fas fa-filter"></i> Filter</button>
                    <a href="purchase_entry_list.php" class="btn btn-secondary"><i class="fas fa-undo"></i> Reset</a>
                </div>
            </div>
        </form>

        <?php
        if (isset($_SESSION['success_message'])) {
            echo '<div class="alert alert-success">' . htmlspecialchars($_SESSION['success_message']) . '</div>';
            unset($_SESSION['success_message']);
        }
        ?>
        <?php if (empty($purchase_entries)): ?>
            <div class="alert alert-info" role="alert">
                No purchase entries found matching your criteria.
            </div>
        <?php else: ?>
             <div class="alert alert-info mt-3" role="alert">
                Only the most recent <?= $limit ?> entries are shown.
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-striped">
                    <thead>
                        <tr>
                            <th>Invoice #</th>
                            <th>Dealer</th>
                            <th>Purchase Date</th>
                            <th>Branch</th>
                            <th>Total Amount</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($purchase_entries as $entry): ?>
                            <tr>
                                <td><?= htmlspecialchars($entry['invoice_no']) ?></td>
                                <td><?= htmlspecialchars($entry['dealer_name']) ?></td>
                                <td><?= date('d-M-Y', strtotime($entry['purchase_date'])) ?></td>
                                <td><?= htmlspecialchars($entry['branch_name'] ?? 'N/A') ?></td>
                                <td>₹<?= number_format($entry['total_amount'], 2) ?></td>
                                <td>
                                    <span class="badge bg-<?= $entry['status'] == 'Active' ? 'success' : 'danger' ?>">
                                        <?= htmlspecialchars($entry['status']) ?>
                                    </span>
                                </td>
                                <td>
                                    <a href="purchase_entry_view.php?id=<?= $entry['id'] ?>" class="btn btn-sm btn-info" title="View/Print"><i class="fas fa-eye"></i></a>
                                    <a href="purchase_entry.php?edit_id=<?= $entry['id'] ?>" class="btn btn-sm btn-warning" title="Edit"><i class="fas fa-edit"></i></a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include 'templates/_footer.php'; ?>