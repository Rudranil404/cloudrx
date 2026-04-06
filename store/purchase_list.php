<?php
// /cloudrx/store_admin/purchase_list.php
include 'templates/_header.php';

$store_id = $_SESSION['store_id'];
$can_filter_by_branch = has_permission('filter_by_branch');

// --- FILTERING LOGIC ---
$search_term = $_GET['search'] ?? '';
$filter_status = $_GET['status'] ?? '';
$filter_branch_id = $_GET['branch_id'] ?? '';
$filter_from_date = $_GET['from_date'] ?? ''; 
$filter_to_date = $_GET['to_date'] ?? '';     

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
    SELECT po.*, d.dealer_name, b.branch_name
    FROM purchase_orders po
    JOIN dealers d ON po.dealer_id = d.id
    LEFT JOIN branches b ON po.branch_id = b.id
    WHERE po.store_id = :store_id
";
$params = [':store_id' => $store_id];

// Append filters
if (!empty($search_term)) {
    $sql .= " AND (po.purchase_invoice_no LIKE :search_term OR d.dealer_name LIKE :search_term)";
    $params[':search_term'] = '%' . $search_term . '%';
}
if (!empty($filter_status)) {
    $sql .= " AND po.status = :status";
    $params[':status'] = $filter_status;
}
if (!empty($filter_branch_id)) {
    $sql .= " AND po.branch_id = :branch_id";
    $params[':branch_id'] = $filter_branch_id;
}
if (!empty($filter_from_date)) {
    $sql .= " AND po.purchase_date >= :from_date";
    $params[':from_date'] = $filter_from_date;
}
if (!empty($filter_to_date)) {
    $sql .= " AND po.purchase_date <= :to_date";
    $params[':to_date'] = $filter_to_date;
}


$sql .= " ORDER BY po.purchase_date DESC, po.id DESC LIMIT 500";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$purchase_orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">Purchase Order List</h5>
        <a href="purchase_order.php" class="btn btn-primary"><i class="fas fa-plus"></i> New PO</a>
    </div>
    <div class="card-body">
        <form action="purchase_list.php" method="GET" class="mb-4 p-3 border rounded bg-light">
            <div class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label for="search" class="form-label">Search by PO# or Dealer</label>
                    <input type="text" id="search" name="search" class="form-control" value="<?= htmlspecialchars($search_term) ?>">
                </div>
                <div class="col-md-3">
                    <label for="status" class="form-label">Status</label>
                    <select id="status" name="status" class="form-select">
                        <option value="">All Statuses</option>
                        <option value="Pending" <?= ($filter_status == 'Pending') ? 'selected' : '' ?>>Pending</option>
                        <option value="Completed" <?= ($filter_status == 'Completed') ? 'selected' : '' ?>>Completed</option>
                        <option value="Cancelled" <?= ($filter_status == 'Cancelled') ? 'selected' : '' ?>>Cancelled</option>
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
                
                <div class="col-md-4">
                    <label class="form-label">Date Range</label>
                    <div class="input-group">
                        <input type="date" name="from_date" class="form-control" value="<?= htmlspecialchars($filter_from_date) ?>">
                        <span class="input-group-text">to</span>
                        <input type="date" name="to_date" class="form-control" value="<?= htmlspecialchars($filter_to_date) ?>">
                    </div>
                </div>

                <div class="col-md-2">
                    <button type="submit" class="btn btn-success w-100">Filter</button>
                </div>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-hover table-striped">
                <thead>
                    <tr>
                        <th>PO #</th>
                        <th>Date</th>
                        <th>Dealer</th>
                        <th>Branch</th>
                        <th>Total Amount</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($purchase_orders)): ?>
                        <tr><td colspan="7" class="text-center">No purchase orders found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($purchase_orders as $po): ?>
                            <tr>
                                <td><?= htmlspecialchars($po['purchase_invoice_no']) ?></td>
                                <td><?= date('d-M-Y', strtotime($po['purchase_date'])) ?></td>
                                <td><?= htmlspecialchars($po['dealer_name']) ?></td>
                                <td><?= htmlspecialchars($po['branch_name'] ?? 'N/A') ?></td>
                                <td>₹<?= number_format($po['total_amount'], 2) ?></td>
                                <td>
                                    <?php
                                        $status_class = 'secondary';
                                        if ($po['status'] == 'Pending') $status_class = 'warning';
                                        if ($po['status'] == 'Completed') $status_class = 'success';
                                        if ($po['status'] == 'Cancelled') $status_class = 'danger';
                                    ?>
                                    <span class="badge bg-<?= $status_class ?>"><?= htmlspecialchars($po['status']) ?></span>
                                </td>
                                <td>
                                    <a href="view_purchase_order.php?id=<?= $po['id'] ?>" class="btn btn-sm btn-info" title="View/Print"><i class="fas fa-eye"></i></a>
                                    <?php if ($po['status'] == 'Pending'): ?>
                                        <a href="purchase_entry.php?po_id=<?= $po['id'] ?>" class="btn btn-sm btn-primary" title="Receive Goods"><i class="fas fa-truck"></i></a>
                                        <a href="purchase_order.php?edit_id=<?= $po['id'] ?>" class="btn btn-sm btn-warning" title="Edit"><i class="fas fa-edit"></i></a>
                                        <!-- <button class="btn btn-sm btn-danger delete-po-btn" data-id="<?= $po['id'] ?>" title="Cancel"><i class="fas fa-times-circle"></i></button> -->
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php include 'templates/_footer.php'; ?>