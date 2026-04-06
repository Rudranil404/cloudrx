<?php
// /cloudrx/store_admin/stock.php
include 'templates/_header.php';

$store_id = $_SESSION['store_id'];
$can_filter_by_branch = has_permission('filter_by_branch');

// --- FILTERING LOGIC ---
$search_term = $_GET['search'] ?? '';
$filter_category_id = $_GET['category_id'] ?? '';
$filter_expiry_status = $_GET['expiry_status'] ?? '';
$filter_from_expiry_date = $_GET['from_expiry_date'] ?? '';
$filter_to_expiry_date = $_GET['to_expiry_date'] ?? '';
$filter_branch_id = $_GET['branch_id'] ?? ''; 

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


// --- NEW: Fetch store details for header ---
$stmt_store = $pdo->prepare("SELECT store_name, address, phone_no, logo_path FROM stores WHERE id = ?");
$stmt_store->execute([$store_id]);
$store_info = $stmt_store->fetch(PDO::FETCH_ASSOC);


// Define thresholds for expiry warnings.
$expiry_warning_days = 90; // 3 months
$expiry_urgent_days = 30;  // 1 month


$expiry_date_filters_provided = !empty($filter_from_expiry_date) && !empty($filter_to_expiry_date);

$stock_items = []; 
$show_stock_table = false; 

// Fetch all item categories for the filter dropdown.
$stmt_cat = $pdo->prepare("SELECT id, category_name FROM item_categories WHERE store_id = ? AND status = 'Active' ORDER BY category_name");
$stmt_cat->execute([$store_id]);
$all_categories = $stmt_cat->fetchAll(PDO::FETCH_ASSOC);

// Fetch all branches for the filter dropdown
$stmt_branches = $pdo->prepare("SELECT id, branch_name FROM branches WHERE store_id = ? AND is_active = 1 ORDER BY branch_name");
$stmt_branches->execute([$store_id]);
$all_branches = $stmt_branches->fetchAll(PDO::FETCH_ASSOC);


if ($expiry_date_filters_provided) {
    $show_stock_table = true; 

    $sql = "
        SELECT
            b.batch_no,
            b.expiry_date,
            b.quantity,
            b.mrp,
            i.item_name,
            ic.category_name,
            br.branch_name,
            (SELECT GROUP_CONCAT(DISTINCT d.company_name SEPARATOR ', ')
             FROM dealer_item_map dim
             JOIN dealers d ON dim.dealer_id = d.id
             WHERE dim.item_id = i.id) AS manufacturers
        FROM item_stock b
        JOIN items i ON b.item_id = i.id
        LEFT JOIN item_categories ic ON i.category_id = ic.id
        LEFT JOIN branches br ON b.branch_id = br.id
        WHERE b.store_id = :store_id AND b.quantity > 0
    ";

    $params = [':store_id' => $store_id];

    if (!empty($search_term)) {
        $sql .= " AND (i.item_name LIKE :search_term OR b.batch_no LIKE :search_term)";
        $params[':search_term'] = '%' . $search_term . '%';
    }
    if (!empty($filter_category_id)) {
        $sql .= " AND i.category_id = :category_id";
        $params[':category_id'] = $filter_category_id;
    }
    if (!empty($filter_branch_id)) {
        $sql .= " AND b.branch_id = :branch_id";
        $params[':branch_id'] = $filter_branch_id;
    }


    $sql .= " AND b.expiry_date >= :from_expiry_date";
    $params[':from_expiry_date'] = $filter_from_expiry_date;
    $sql .= " AND b.expiry_date <= :to_expiry_date";
    $params[':to_expiry_date'] = $filter_to_expiry_date;


    if (!empty($filter_expiry_status)) {
        $today = date('Y-m-d');
        switch ($filter_expiry_status) {
            case 'expired':
                $sql .= " AND b.expiry_date < :current_today_exp";
                $params[':current_today_exp'] = $today;
                break;
            case 'expiring_soon':
                $sql .= " AND b.expiry_date BETWEEN :current_today_exp_soon AND DATE_ADD(:current_today_exp_soon, INTERVAL :warning_days DAY)";
                $params[':current_today_exp_soon'] = $today;
                $params[':warning_days'] = $expiry_warning_days;
                break;
            case 'safe':
                $sql .= " AND b.expiry_date > DATE_ADD(:current_today_safe, INTERVAL :warning_days DAY)";
                $params[':current_today_safe'] = $today;
                $params[':warning_days'] = $expiry_warning_days;
                break;
        }
    }

    $sql .= " ORDER BY b.expiry_date ASC, i.item_name ASC";

    $limit = 500;
    $sql .= " LIMIT " . $limit;


    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $stock_items = $stmt->fetchAll(PDO::FETCH_ASSOC);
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
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">Detailed Stock Report (By Batch)</h5>
    </div>
    <div class="card-body">
        <form action="stock.php" method="GET" class="mb-4 p-3 border rounded bg-light">
            <div class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label for="search" class="form-label">Search by Item Name or Batch No.</label>
                    <input type="text" id="search" name="search" class="form-control" value="<?= htmlspecialchars($search_term) ?>">
                </div>
                <div class="col-md-3">
                    <label for="category_id" class="form-label">Filter by Category</label>
                    <select id="category_id" name="category_id" class="form-select">
                        <option value="">All Categories</option>
                        <?php foreach ($all_categories as $category): ?>
                            <option value="<?= $category['id'] ?>" <?= ($filter_category_id == $category['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($category['category_name']) ?>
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
                    <label class="form-label">Expiry Date Range <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <input type="date" name="from_expiry_date" class="form-control" value="<?= htmlspecialchars($filter_from_expiry_date) ?>" required>
                        <input type="date" name="to_expiry_date" class="form-control" value="<?= htmlspecialchars($filter_to_expiry_date) ?>" required>
                    </div>
                </div>
                <div class="col-md-3">
                    <label for="expiry_status" class="form-label">Filter by Expiry Status</label>
                    <select id="expiry_status" name="expiry_status" class="form-select">
                        <option value="">All</option>
                        <option value="expired" <?= ($filter_expiry_status == 'expired') ? 'selected' : '' ?>>Expired</option>
                        <option value="expiring_soon" <?= ($filter_expiry_status == 'expiring_soon') ? 'selected' : '' ?>>Expiring in <?= $expiry_warning_days ?> days</option>
                        <option value="safe" <?= ($filter_expiry_status == 'safe') ? 'selected' : '' ?>>Safe</option>
                    </select>
                </div>
                <div class="col-md-12 text-end mt-2"> <button type="submit" class="btn btn-success"><i class="fas fa-filter"></i> Filter</button>
                    <a href="stock.php" class="btn btn-secondary"><i class="fas fa-undo"></i> Reset</a>
                </div>
            </div>

            <div class="d-flex justify-content-end mt-3">
                <button id="exportPdfBtn" class="btn btn-sm btn-outline-danger me-2"><i class="fas fa-file-pdf"></i> Export PDF</button>
                <button id="exportExcelBtn" class="btn btn-sm btn-outline-success"><i class="fas fa-file-excel"></i> Export Excel</button>
            </div>
        </form>

        <?php if (!$expiry_date_filters_provided): ?>
            <div class="alert alert-warning" role="alert">
                Please select an "Expiry Date Range" to view the stock report.
            </div>
        <?php elseif ($show_stock_table && empty($stock_items)): ?>
            <div class="alert alert-info" role="alert">
                No stock found matching your criteria for the selected expiry date range.
            </div>
        <?php endif; ?>
        <?php if (!empty($stock_items)): ?>
                <div class="alert alert-info mt-3" role="alert">
                    Only the most recent <?= $limit ?> entries are shown.
                </div>
            <?php endif; ?>

        <?php if ($show_stock_table): ?>
            <div class="table-responsive">
                <table class="table table-hover table-striped table-bordered" id="stock-report-table">
                    <thead class="table-light">
                        <tr>
                            <th>Item Name</th>
                            <th>Category</th>
                            <th>Branch</th>
                            <th>Batch Number</th>
                            <th>Manufacturer(s)</th>
                            <th>Quantity in Batch</th>
                            <th>Price per Unit (MRP)</th>
                            <th>Expiry Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($stock_items)): ?>
                            <?php else: ?>
                            <?php foreach ($stock_items as $item): ?>
                                <?php
                                    $row_class = '';
                                    $expiry_time = strtotime($item['expiry_date']);
                                    $today_time = time();
                                    $urgent_time = strtotime("+$expiry_urgent_days days");
                                    $warning_time = strtotime("+$expiry_warning_days days");

                                    if ($expiry_time < $today_time) {
                                        $row_class = 'table-danger';
                                    } elseif ($expiry_time < $urgent_time) {
                                        $row_class = 'table-warning';
                                    } elseif ($expiry_time < $warning_time) {
                                        $row_class = 'table-info';
                                    }
                                ?>
                                <tr class="<?= $row_class ?>">
                                    <td><?= htmlspecialchars($item['item_name']) ?></td>
                                    <td><?= htmlspecialchars($item['category_name'] ?? 'N/A') ?></td>
                                    <td><?= htmlspecialchars($item['branch_name'] ?? 'N/A') ?></td>
                                    <td><strong><?= htmlspecialchars($item['batch_no']) ?></strong></td>
                                    <td><?= htmlspecialchars($item['manufacturers'] ?? 'N/A') ?></td>
                                    <td><?= htmlspecialchars($item['quantity']) ?></td>
                                    <td>₹<?= number_format($item['mrp'], 2) ?></td>
                                    <td><?= date('d-M-Y', $expiry_time) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
        <?php endif; ?>
    </div>
</div>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.23/jspdf.plugin.autotable.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const { jsPDF } = window.jspdf;

    const reportHeaderData = {
        clinicName: "<?= htmlspecialchars($store_info['store_name'] ?? 'N/A') ?>",
        address: `<?= htmlspecialchars($store_info['address'] ?? 'N/A') ?>`,
        phone: "<?= htmlspecialchars($store_info['phone_no'] ?? 'N/A') ?>",
        branchName: "<?= htmlspecialchars($branch_name) ?>",
        logo: "<?= !empty($store_info['logo_path']) ? 'data:image/jpeg;base64,' . base64_encode($store_info['logo_path']) : '' ?>",
        dateRange: "<?= htmlspecialchars($expiry_date_filters_provided ? date('d-M-Y', strtotime($filter_from_expiry_date)) . ' to ' . date('d-M-Y', strtotime($filter_to_expiry_date)) : 'N/A') ?>",
        reportId: "STOCK-RPT-<?= date('Ymd-His') ?>",
        title: "Detailed Stock Report"
    };

    const pdfTableStyles = {
        theme: 'grid',
        styles: { textColor: [0, 0, 0], lineColor: [0, 0, 0], lineWidth: 0.1, fontSize: 8 },
        headStyles: { fillColor: [240, 240, 240], textColor: [0, 0, 0], fontStyle: 'bold' },
        bodyStyles: { fillColor: [255, 255, 255] },
        footStyles: { fillColor: [240, 240, 240], textColor: [0, 0, 0], fontStyle: 'bold' }
    };
    
    function getClonedTableForExport(tableId) {
        const originalTable = document.getElementById(tableId);
        if (!originalTable) return null;
        const clonedTable = originalTable.cloneNode(true);
        clonedTable.querySelectorAll('td, th').forEach(cell => {
            if (cell.innerHTML.includes('₹')) {
                cell.innerHTML = cell.innerHTML.replace(/₹/g, 'Rs. ');
            }
        });
        return clonedTable;
    }

    if (document.getElementById('exportPdfBtn')) {
        document.getElementById('exportPdfBtn').addEventListener('click', function() {
            const doc = new jsPDF('p', 'pt', 'letter');
            let y = 25;
            const margin = 15;
            const logoHeight = 40;
            const logoWidth = 60;
            const textIndent = margin + logoWidth + 5;

            if (reportHeaderData.logo) {
                try {
                    doc.addImage(reportHeaderData.logo, 'JPEG', margin, y - 8, logoWidth, logoHeight);
                } catch (e) {
                    console.error("Error adding logo to PDF:", e);
                }
            }
            
            doc.setFontSize(15);
            doc.text(reportHeaderData.clinicName, textIndent, y);
            
            doc.setFontSize(8);
            let currentY = y + 8;
            const addressLines = doc.splitTextToSize(reportHeaderData.address, doc.internal.pageSize.getWidth() - textIndent - margin);
            addressLines.forEach(line => {
                doc.text(line, textIndent, currentY);
                currentY += 8;
            });
            if (reportHeaderData.branchName !== 'N/A') {
                 doc.text(`Branch: ${reportHeaderData.branchName}`, textIndent, currentY + 1);
                 currentY += 8;
            }
            doc.text(`Phone: ${reportHeaderData.phone}`, textIndent, currentY + 1);
            
            doc.setFontSize(12);
            doc.text(reportHeaderData.title, doc.internal.pageSize.getWidth() - margin, 20, { align: 'right' });
            doc.setFontSize(8);
            doc.text(`Report ID: ${reportHeaderData.reportId}`, doc.internal.pageSize.getWidth() - margin, 30, { align: 'right' });
            doc.text(`Expiry Date Range: ${reportHeaderData.dateRange}`, doc.internal.pageSize.getWidth() - margin, 40, { align: 'right' });

            doc.line(margin, y + 40, doc.internal.pageSize.getWidth() - margin, y + 40);
            
            doc.autoTable({ html: getClonedTableForExport('stock-report-table'), startY: y + 60, ...pdfTableStyles });
            doc.output('dataurlnewwindow');
        });
    }

    if (document.getElementById('exportExcelBtn')) {
        document.getElementById('exportExcelBtn').addEventListener('click', function() {
            const table = getClonedTableForExport('stock-report-table');
            const wb = XLSX.utils.book_new();
            const ws = XLSX.utils.aoa_to_sheet([
                [reportHeaderData.clinicName],
                [reportHeaderData.address],
                [`Phone: ${reportHeaderData.phone}`],
                [`Branch: ${reportHeaderData.branchName}`],
                [reportHeaderData.title],
                [`Expiry Date Range: ${reportHeaderData.dateRange}`],
                [`Report ID: ${reportHeaderData.reportId}`],
                []
            ]);
            
            XLSX.utils.book_append_sheet(wb, ws, 'Stock Report');
            XLSX.utils.sheet_add_dom(ws, table, { origin: -1 });
            XLSX.writeFile(wb, 'stock-report.xlsx');
        });
    }
});
</script>
<?php include 'templates/_footer.php'; ?>