<?php
// /cloudrx/store_admin/notebook.php
include 'templates/_header.php';

// Security Check: Ensure the user has permission to view this report
if (!has_permission('view_stock_report')) {
    echo "<div class='alert alert-danger'><strong>Access Denied:</strong> You do not have permission to view this page.</div>";
    include 'templates/_footer.php';
    exit();
}

$store_id = $_SESSION['store_id'];
$can_filter_by_branch = has_permission('filter_by_branch');

// --- FILTERING LOGIC ---
$filter_branch_id = $_GET['branch_id'] ?? '';

// If a user cannot filter, force the filter to their assigned branch
if (!$can_filter_by_branch && isset($_SESSION['branch_id'])) {
    $filter_branch_id = $_SESSION['branch_id'];
}

// Fetch branches for the filter dropdown
$stmt_branches = $pdo->prepare("SELECT id, branch_name FROM branches WHERE store_id = ? AND is_active = 1 ORDER BY branch_name");
$stmt_branches->execute([$store_id]);
$all_branches = $stmt_branches->fetchAll(PDO::FETCH_ASSOC);


// --- Fetch branch name for header/export ---
$branch_name = 'All Branches'; // Default for admin with no filter
if (!empty($filter_branch_id)) {
    $stmt_branch_name = $pdo->prepare("SELECT branch_name FROM branches WHERE id = ? AND store_id = ?");
    $stmt_branch_name->execute([$filter_branch_id, $store_id]);
    $branch_name = $stmt_branch_name->fetchColumn();
} elseif (!$can_filter_by_branch && isset($_SESSION['branch_name'])) {
    $branch_name = $_SESSION['branch_name']; // For non-admin user
}


// --- Fetch store details for header ---
$stmt_store = $pdo->prepare("SELECT store_name, address, phone_no, logo_path FROM stores WHERE id = ?");
$stmt_store->execute([$store_id]);
$store_info = $stmt_store->fetch(PDO::FETCH_ASSOC);


// Fetch all active dealers for the dropdown in the modal
$stmt_dealers = $pdo->prepare("SELECT id, dealer_name FROM dealers WHERE store_id = ? AND status = 'Active' ORDER BY dealer_name ASC");
$stmt_dealers->execute([$store_id]);
$all_dealers = $stmt_dealers->fetchAll(PDO::FETCH_ASSOC);

// --- Query to fetch out-of-stock items (This remains global) ---
$sql_out_of_stock = "
    SELECT id, item_name, generic_name, hsn_code, price, stock_quantity
    FROM items
    WHERE store_id = :store_id AND stock_quantity <= 0
    ORDER BY item_name ASC
";
$stmt_out_of_stock = $pdo->prepare($sql_out_of_stock);
$stmt_out_of_stock->execute([':store_id' => $store_id]);
$out_of_stock_items = $stmt_out_of_stock->fetchAll(PDO::FETCH_ASSOC);

// --- Query to fetch expired items by batches (Now with branch filter) ---
$sql_expired = "
    SELECT
        its.id AS stock_id,
        i.id AS item_id,
        i.item_name,
        i.generic_name,
        i.hsn_code,
        its.batch_no,
        its.expiry_date,
        its.quantity,
        its.mrp,
        br.branch_name
    FROM item_stock its
    JOIN items i ON its.item_id = i.id
    LEFT JOIN branches br ON its.branch_id = br.id
    WHERE its.store_id = :store_id AND its.expiry_date < CURDATE() AND its.quantity > 0
";
$params_expired = [':store_id' => $store_id];

if (!empty($filter_branch_id)) {
    $sql_expired .= " AND its.branch_id = :branch_id";
    $params_expired[':branch_id'] = $filter_branch_id;
}

$sql_expired .= " ORDER BY its.expiry_date ASC, i.item_name ASC";
$stmt_expired = $pdo->prepare($sql_expired);
$stmt_expired->execute($params_expired);
$expired_items = $stmt_expired->fetchAll(PDO::FETCH_ASSOC);

?>
<div class="card">
    <div class="card-header">
        <h5 class="mb-0">Notebook: Out of Stock & Expired Items</h5>
    </div>
    <div class="card-body">
        <?php
        if (isset($_SESSION['success_message'])) {
            echo '<div class="alert alert-success">' . htmlspecialchars($_SESSION['success_message']) . '</div>';
            unset($_SESSION['success_message']);
        }
        if (isset($_SESSION['error_message'])) {
            echo '<div class="alert alert-danger">' . htmlspecialchars($_SESSION['error_message']) . '</div>';
            unset($_SESSION['error_message']);
        }
        ?>
        
        <form id="notebookForm" action="notebook.php" method="GET">
             <div class="p-3 border rounded bg-light mb-4">
                <div class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label for="branch_id" class="form-label">Filter Expired by Branch</label>
                        <select id="branch_id" name="branch_id" class="form-select" onchange="this.form.submit()" <?= !$can_filter_by_branch ? 'disabled' : '' ?>>
                            <option value="">All Branches</option>
                            <?php foreach ($all_branches as $branch): ?>
                                <option value="<?= $branch['id'] ?>" <?= ($filter_branch_id == $branch['id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($branch['branch_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <button type="submit" class="btn btn-success"><i class="fas fa-filter"></i> Filter</button>
                        <a href="notebook.php" class="btn btn-secondary"><i class="fas fa-undo"></i> Reset</a>
                    </div>
                </div>
            </div>


            <div class="d-flex justify-content-end mb-3">
                <button type="button" id="exportPdfBtn" class="btn btn-sm btn-outline-danger me-2"><i class="fas fa-file-pdf"></i> Export PDF</button>
                <button type="button" id="exportExcelBtn" class="btn btn-sm btn-outline-success me-2"><i class="fas fa-file-excel"></i> Export Excel</button>
                <button type="button" id="add-to-po-btn" class="btn btn-primary me-2" disabled>
                    <i class="fas fa-plus"></i> Add to Purchase Order
                </button>
                <button type="button" id="delete-selected-btn" class="btn btn-danger" disabled>
                    <i class="fas fa-trash"></i> Delete Selected
                </button>
            </div>

            <?php if (!empty($out_of_stock_items)): ?>
                <h6 class="mb-3">Out of Stock Items (Global)</h6>
                <div class="table-responsive mb-5">
                    <table class="table table-hover table-striped" id="out-of-stock-table">
                        <thead class="table-danger">
                            <tr>
                                <th>
                                    <input type="checkbox" id="select-all-out-of-stock">
                                </th>
                                <th>Item Name</th>
                                <th>Generic Name</th>
                                <th>HSN Code</th>
                                <th>Current Stock</th>
                                <th>MRP</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($out_of_stock_items as $item): ?>
                                <tr>
                                    <td>
                                        <input type="checkbox" name="item_ids[]" value="<?= $item['id'] ?>" class="item-checkbox">
                                    </td>
                                    <td><?= htmlspecialchars($item['item_name']) ?></td>
                                    <td><?= htmlspecialchars($item['generic_name'] ?? 'N/A') ?></td>
                                    <td><?= htmlspecialchars($item['hsn_code'] ?? 'N/A') ?></td>
                                    <td><?= htmlspecialchars($item['stock_quantity']) ?></td>
                                    <td>₹<?= number_format($item['price'], 2) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="alert alert-success">No items are currently out of stock.</div>
            <?php endif; ?>

            <?php if (!empty($expired_items)): ?>
                <h6 class="mb-3">Expired Items</h6>
                <div class="table-responsive">
                    <table class="table table-hover table-striped" id="expired-items-table">
                        <thead class="table-warning">
                            <tr>
                                <th>
                                    <input type="checkbox" id="select-all-expired">
                                </th>
                                <th>Item Name</th>
                                <th>Batch No.</th>
                                <th>Branch</th>
                                <th>Expiry Date</th>
                                <th>Quantity</th>
                                <th>MRP</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($expired_items as $item): ?>
                                <tr>
                                    <td>
                                        <input type="checkbox" name="stock_ids[]" value="<?= $item['stock_id'] ?>" class="expired-checkbox">
                                    </td>
                                    <td><?= htmlspecialchars($item['item_name']) ?></td>
                                    <td><?= htmlspecialchars($item['batch_no']) ?></td>
                                    <td><?= htmlspecialchars($item['branch_name'] ?? 'N/A') ?></td>
                                    <td><?= date('d-M-Y', strtotime($item['expiry_date'])) ?></td>
                                    <td><?= htmlspecialchars($item['quantity']) ?></td>
                                    <td>₹<?= number_format($item['mrp'], 2) ?></td>
                                    <td>
                                        <button type="button" class="btn btn-sm btn-danger delete-expired-btn" data-id="<?= $item['stock_id'] ?>" title="Delete this batch">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="alert alert-info">No expired items found with remaining stock for the selected branch.</div>
            <?php endif; ?>
        </form>
    </div>
</div>

<div class="modal fade" id="addToPoModal" tabindex="-1" aria-labelledby="addToPoModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="addToPoModalLabel">Create Purchase Order</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="addToPoForm" action="_actions.php" method="POST">
                <input type="hidden" name="action" value="create_po_from_notebook">
                <div class="modal-body">
                    <p class="text-muted">Please select a dealer to create a new purchase order with the selected item(s).</p>
                    <input type="hidden" name="item_ids_list" id="selected-item-ids">
                    <div class="mb-3">
                        <label for="dealer_id_modal" class="form-label">Select Dealer</label>
                        <select id="dealer_id_modal" name="dealer_id" class="form-select" required>
                            <option value="">-- Select Dealer --</option>
                            <?php foreach($all_dealers as $dealer): ?>
                                <option value="<?= $dealer['id'] ?>"><?= htmlspecialchars($dealer['dealer_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create PO</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.23/jspdf.plugin.autotable.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // ... (JavaScript for this page remains unchanged) ...
});
</script>

<div class="modal fade" id="genericAlertModal" tabindex="-1" aria-labelledby="genericAlertModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="genericAlertModalLabel">Alert</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="confirmationModal" tabindex="-1" aria-labelledby="confirmationModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="confirmationModalLabel">Confirm Action</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmActionButton">Confirm</button>
            </div>
        </div>
    </div>
</div>
<?php include 'templates/_footer.php'; ?>