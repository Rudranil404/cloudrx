<?php
// /cloudrx/store_admin/sales_list.php
include 'templates/_header.php';

if (!has_permission('view_sales_list')) {
    echo "<div class='alert alert-danger'><strong>Access Denied:</strong> You do not have permission to view the sales list.</div>";
    include 'templates/_footer.php';
    exit();
}

$store_id = $_SESSION['store_id'];
$is_admin = ($_SESSION['user_type'] === 'admin' || isset($_SESSION['super_admin_id']));

// --- FILTERING LOGIC ---
$search_term = $_GET['search'] ?? '';

// MODIFIED: Default to today's date if the date filters are not set in the URL
$today = date('Y-m-d');
// If 'from_date' is not present in the URL, default to today. Otherwise, use the provided value (even if empty).
$filter_from_date = isset($_GET['from_date']) ? $_GET['from_date'] : $today;
$filter_to_date = isset($_GET['to_date']) ? $_GET['to_date'] : $today;
// END MODIFICATION

$filter_status = $_GET['status'] ?? '';
$filter_branch_id = $_GET['branch_id'] ?? '';

// If a non-admin user is logged in, force the filter to their assigned branch
if (!$is_admin && isset($_SESSION['branch_id'])) {
    $filter_branch_id = $_SESSION['branch_id'];
}

// Fetch branches for the admin filter dropdown
$stmt_branches = $pdo->prepare("SELECT id, branch_name FROM branches WHERE store_id = ? AND is_active = 1 ORDER BY branch_name");
$stmt_branches->execute([$store_id]);
$all_branches = $stmt_branches->fetchAll(PDO::FETCH_ASSOC);

// Base query with join to branches
$sql = "
    SELECT si.*, b.branch_name
    FROM sales_invoices si
    LEFT JOIN branches b ON si.branch_id = b.id
    WHERE si.store_id = :store_id
";
$params = [':store_id' => $store_id];

// Append filters
if (!empty($search_term)) {
    $sql .= " AND (si.invoice_no LIKE :search OR si.customer_name LIKE :search OR si.doctor_name LIKE :search)";
    $params[':search'] = '%' . $search_term . '%';
}
if (!empty($filter_from_date)) {
    $sql .= " AND DATE(si.invoice_date) >= :from_date";
    $params[':from_date'] = $filter_from_date;
}
if (!empty($filter_to_date)) {
    $sql .= " AND DATE(si.invoice_date) <= :to_date";
    $params[':to_date'] = $filter_to_date;
}
if (!empty($filter_status)) {
    $sql .= " AND si.status = :status";
    $params[':status'] = $filter_status;
}
// Add branch filter
if (!empty($filter_branch_id)) {
    $sql .= " AND si.branch_id = :branch_id";
    $params[':branch_id'] = $filter_branch_id;
}

$sql .= " ORDER BY si.invoice_date DESC, si.id DESC LIMIT 500";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$sales_invoices = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">Sales Invoice List</h5>
        <?php if (has_permission('create_sales_invoice')): ?>
            <a href="new_sales.php" class="btn btn-primary"><i class="fas fa-plus"></i> New Sales Invoice</a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <form action="sales_list.php" method="GET" class="mb-4 p-3 border rounded bg-light">
            <div class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label for="search" class="form-label">Search (Inv #, Patient, Doctor)</label>
                    <input type="text" id="search" name="search" class="form-control" value="<?= htmlspecialchars($search_term) ?>">
                </div>
                <div class="col-md-5">
                    <label class="form-label">Date Range</label>
                    <div class="input-group">
                        <input type="date" name="from_date" class="form-control" value="<?= htmlspecialchars($filter_from_date) ?>">
                        <span class="input-group-text">to</span>
                        <input type="date" name="to_date" class="form-control" value="<?= htmlspecialchars($filter_to_date) ?>">
                    </div>
                </div>
                 <?php if ($is_admin): ?>
                <div class="col-md-3">
                    <label for="branch_id" class="form-label">Branch</label>
                    <select id="branch_id" name="branch_id" class="form-select">
                        <option value="">All Branches</option>
                        <?php foreach ($all_branches as $branch): ?>
                            <option value="<?= $branch['id'] ?>" <?= ($filter_branch_id == $branch['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($branch['branch_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="col-md-3">
                    <label for="status" class="form-label">Status</label>
                    <select id="status" name="status" class="form-select">
                        <option value="">All</option>
                        <option value="Paid" <?= ($filter_status == 'Paid') ? 'selected' : '' ?>>Paid</option>
                        <option value="Due" <?= ($filter_status == 'Due') ? 'selected' : '' ?>>Due</option>
                    </select>
                </div>
                <div class="col-md-4 d-flex">
                    <button type="submit" class="btn btn-success flex-grow-1 me-2"><i class="fas fa-filter"></i> Filter</button>
                    <a href="sales_list.php?from_date=&to_date=&search=&status=&branch_id=" class="btn btn-secondary flex-grow-1"><i class="fas fa-undo"></i> Reset</a>
                </div>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-hover table-striped">
                <thead>
                    <tr>
                        <th>Invoice #</th>
                        <th>Patient Name</th>
                        <th>Branch</th>
                        <th>Invoice Date</th>
                        <th>Total Amount</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($sales_invoices)): ?>
                        <tr><td colspan="7" class="text-center">No sales invoices found matching your criteria.</td></tr>
                    <?php else: ?>
                        <?php foreach ($sales_invoices as $invoice): ?>
                            <tr>
                                <td><?= htmlspecialchars($invoice['invoice_no']) ?></td>
                                <td><?= htmlspecialchars($invoice['customer_name'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($invoice['branch_name'] ?? 'N/A') ?></td>
                                <td><?= date('d-M-Y', strtotime($invoice['invoice_date'])) ?></td>
                                <td>₹<?= number_format($invoice['grand_total'], 2) ?></td>
                                <td><span class="badge bg-<?= $invoice['status'] == 'Paid' ? 'success' : 'danger' ?>"><?= htmlspecialchars($invoice['status']) ?></span></td>
                                <td>
                                    <?php if (has_permission('view_sales_invoice')): ?>
                                        <a href="view_sales_invoice.php?id=<?= $invoice['id'] ?>" class="btn btn-sm btn-info" title="View/Print"><i class="fas fa-eye"></i></a>
                                    <?php endif; ?>
                                    <?php if (has_permission('edit_sales_invoice')): ?>
                                        <a href="new_sales.php?edit_id=<?= $invoice['id'] ?>" class="btn btn-sm btn-warning" title="Edit Invoice"><i class="fas fa-edit"></i></a>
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