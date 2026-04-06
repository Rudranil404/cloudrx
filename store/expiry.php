<?php
// /cloudrx/store_admin/expiry.php
header('Content-Type: text/html; charset=utf-8');
include 'templates/_header.php';

$store_id = $_SESSION['store_id'];
$can_filter_by_branch = has_permission('filter_by_branch');

// --- FILTERING LOGIC ---
$filter_type = $_GET['filter'] ?? '';
$filter_branch_id = $_GET['branch_id'] ?? ''; 
$filter_days = null;
$expired_only = false;
$custom_days = '';
$filter_selected = false;

// If a user cannot filter, force the filter to their assigned branch
if (!$can_filter_by_branch && isset($_SESSION['branch_id'])) {
    $filter_branch_id = $_SESSION['branch_id'];
}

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

// Fetch branches for filter dropdown
$stmt_branches = $pdo->prepare("SELECT id, branch_name FROM branches WHERE store_id = ? AND is_active = 1 ORDER BY branch_name");
$stmt_branches->execute([$store_id]);
$all_branches = $stmt_branches->fetchAll(PDO::FETCH_ASSOC);


// --- Define Alert Periods ---
$alerts = [
    '1st' => ['days' => 90, 'label' => '1st Alert (90 Days)'],
    '2nd' => ['days' => 60, 'label' => '2nd Alert (60 Days)'],
    'near' => ['days' => 30, 'label' => 'Near Expiry (30 Days)'],
];

// --- Handle Filtering ---
if ($filter_type === 'expired') {
    $expired_only = true;
    $filter_selected = true;
} elseif (isset($alerts[$filter_type])) {
    $filter_days = $alerts[$filter_type]['days'];
    $filter_selected = true;
} elseif ($filter_type === 'custom' && isset($_GET['days']) && is_numeric($_GET['days'])) {
    $filter_days = (int)$_GET['days'];
    $custom_days = $filter_days;
    $filter_selected = true;
}

$items = []; 

if ($filter_selected) {
    $sql = "
        SELECT
            i.id AS item_id,
            i.item_name,
            i.hsn_code,
            COUNT(b.id) AS batch_count,
            GROUP_CONCAT(b.batch_no ORDER BY b.expiry_date ASC SEPARATOR ', ') AS single_batch_no,
            SUM(b.quantity) AS total_quantity,
            SUM(b.quantity * b.cost_price) AS total_value,
            MIN(b.expiry_date) as earliest_expiry
        FROM item_stock b
        JOIN items i ON b.item_id = i.id
        WHERE b.store_id = :store_id AND b.quantity > 0
    ";

    $params = [':store_id' => $store_id];

    if (!empty($filter_branch_id)) {
        $sql .= " AND b.branch_id = :branch_id";
        $params[':branch_id'] = $filter_branch_id;
    }

    if ($expired_only) {
        $sql .= " AND b.expiry_date < CURDATE()";
    } elseif ($filter_days !== null) {
        $sql .= " AND b.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL :days DAY)";
        $params[':days'] = $filter_days;
    }

    $sql .= " GROUP BY i.id, i.item_name, i.hsn_code ORDER BY earliest_expiry ASC";

    $limit = 500;
    $sql .= " LIMIT " . $limit;


    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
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
    <div class="card-header">
        <h5 class="mb-0">Expiry Report</h5>
    </div>
    <div class="card-body">
        <form action="expiry.php" method="GET" class="mb-4 p-3 border rounded bg-light">
            <div class="d-flex flex-wrap align-items-center gap-3">
                <div class="fw-bold">Filter:</div>
                <div class="btn-group" role="group">
                    <?php foreach ($alerts as $key => $alert): ?>
                        <a href="?filter=<?= $key ?>&branch_id=<?= htmlspecialchars($filter_branch_id) ?>" class="btn btn-sm btn-<?= $filter_type == $key ? 'primary' : 'outline-primary' ?>"><?= $alert['label'] ?></a>
                    <?php endforeach; ?>
                </div>
                <div>
                    <a href="?filter=expired&branch_id=<?= htmlspecialchars($filter_branch_id) ?>" class="btn btn-sm btn-<?= $filter_type == 'expired' ? 'danger' : 'outline-danger' ?>">Already Expired</a>
                </div>
                
                <div class="d-flex align-items-center">
                    <input type="number" name="days" id="days" class="form-control form-control-sm me-2" style="width: 120px;" value="<?= htmlspecialchars($custom_days) ?>" placeholder="Custom Days">
                    <input type="hidden" name="filter" value="custom">
                    <input type="hidden" name="branch_id" value="<?= htmlspecialchars($filter_branch_id) ?>">
                    <button type="submit" class="btn btn-sm btn-secondary">Go</button>
                </div>

                <div>
                    <select name="branch_id" class="form-select form-select-sm" onchange="this.form.submit()" <?= !$can_filter_by_branch ? 'disabled' : '' ?>>
                        <option value="">All Branches</option>
                        <?php foreach ($all_branches as $branch): ?>
                            <option value="<?= $branch['id'] ?>" <?= ($filter_branch_id == $branch['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($branch['branch_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <a href="expiry.php" class="btn btn-sm btn-secondary ms-auto"><i class="fas fa-undo"></i> Reset</a>
            </div>
        </form>

        <div class="d-flex justify-content-end mb-2">
            <button id="printSummaryPdf" class="btn btn-sm btn-outline-danger me-2"><i class="fas fa-file-pdf"></i> Export PDF</button>
            <button id="printSummaryExcel" class="btn btn-sm btn-outline-success"><i class="fas fa-file-excel"></i> Export Excel</button>
        </div>

        <?php if (!$filter_selected): ?>
            <div class="alert alert-warning" role="alert">
                Please select an expiry filter (e.g., "1st Alert", "Already Expired", or a custom day range) to view the report.
            </div>
        <?php elseif ($filter_selected && empty($items)): ?>
            <div class="alert alert-info" role="alert">
                No items found for the selected expiry criteria.
            </div>
        <?php endif; ?>

        <?php if ($filter_selected && !empty($items)): ?>
            <div class="table-responsive">
                <table class="table table-bordered table-hover" id="summary-table">
                    <thead class="table-light">
                        <tr>
                            <th>Sl. No.</th>
                            <th>Item Name</th>
                            <th>HSN No.</th>
                            <th>Branch</th>
                            <th>Batch No.</th>
                            <th>Exp. Date (Earliest)</th>
                            <th>Total QTY</th>
                            <th>Total Value</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                            $sl_no = 1;
                            $grand_total_qty = 0;
                            $grand_total_value = 0;
                            foreach ($items as $item):
                                $grand_total_qty += $item['total_quantity'];
                                $grand_total_value += $item['total_value'];
                        ?>
                            <tr>
                                <td><?= $sl_no++ ?></td>
                                <td><?= htmlspecialchars($item['item_name']) ?></td>
                                <td><?= htmlspecialchars($item['hsn_code']) ?></td>
                                <td>
                                    <?php if(empty($filter_branch_id)): ?>
                                        <span class="text-muted">All / Multiple</span>
                                    <?php else: ?>
                                        <?= htmlspecialchars($branch_name) ?>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($item['batch_count'] > 1): ?>
                                        <button class="btn btn-sm btn-info view-details-btn"
                                                data-item-id="<?= $item['item_id'] ?>"
                                                data-item-name="<?= htmlspecialchars($item['item_name']) ?>"
                                                data-hsn-code="<?= htmlspecialchars($item['hsn_code']) ?>">
                                            Multiple - View
                                        </button>
                                    <?php else: ?>
                                        <?= htmlspecialchars($item['single_batch_no']) ?>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?= date('d/m/Y', strtotime($item['earliest_expiry'])) ?>
                                </td>
                                <td><?= $item['total_quantity'] ?></td>
                                <td>&#8377;<?= number_format($item['total_value'], 2) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="table-active">
                        <tr>
                            <th colspan="6" class="text-end">Total</th>
                            <th><?= $grand_total_qty ?? 0 ?></th>
                            <th>&#8377;<?= number_format($grand_total_value ?? 0, 2) ?></th>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <?php if (!empty($items)): ?>
                <div class="alert alert-info mt-3" role="alert">
                    Only the most recent <?= $limit ?> entries are shown.
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<div class="modal fade" id="detail-modal" tabindex="-1" aria-labelledby="detail-modal-label" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="detail-modal-label">Item Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex justify-content-end mb-2">
                    <button id="printDetailPdf" class="btn btn-sm btn-outline-danger me-2"><i class="fas fa-file-pdf"></i> Export PDF</button>
                    <button id="printDetailExcel" class="btn btn-sm btn-outline-success"><i class="fas fa-file-excel"></i> Export Excel</button>
                </div>
                <table class="table table-bordered" id="detail-table">
                    <thead class="table-light">
                        <tr><th>Branch</th><th>Batch No.</th><th>Exp. Date</th><th>QTY</th><th>Value</th></tr>
                    </thead>
                    <tbody id="detail-modal-body-content">
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>


<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.23/jspdf.plugin.autotable.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // ... (JavaScript for this page remains unchanged) ...
});
</script>

<?php include 'templates/_footer.php'; ?>