<?php
// /cloudrx/store_admin/mis_pe_summary.php
include 'templates/_header.php';

// Permission Check
if (!has_permission('view_pe_mis')) {
    echo "<div class='alert alert-danger'><strong>Access Denied:</strong> You do not have permission to view this page.</div>";
    include 'templates/_footer.php';
    exit();
}

$store_id = $_SESSION['store_id'];
$can_filter_by_branch = has_permission('filter_by_branch');

// --- FILTERING LOGIC ---
$filter_dealer_id = $_GET['dealer_id'] ?? '';
$filter_from_date = $_GET['from_date'] ?? '';
$filter_to_date = $_GET['to_date'] ?? '';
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


// --- Fetch store details for header ---
$stmt_store = $pdo->prepare("SELECT store_name, address, phone_no, logo_path FROM stores WHERE id = ?");
$stmt_store->execute([$store_id]);
$store_info = $stmt_store->fetch(PDO::FETCH_ASSOC);

// Fetch branches for filter dropdown
$stmt_branches = $pdo->prepare("SELECT id, branch_name FROM branches WHERE store_id = ? AND is_active = 1 ORDER BY branch_name");
$stmt_branches->execute([$store_id]);
$all_branches = $stmt_branches->fetchAll(PDO::FETCH_ASSOC);


$date_filters_provided = !empty($filter_from_date) && !empty($filter_to_date);

$purchase_entries = []; 
$summary = null; 
$show_report_content = false; 

if ($date_filters_provided) {
    $show_report_content = true;

    $sql = "
        SELECT pe.*, d.dealer_name, b.branch_name
        FROM purchase_entries pe
        JOIN dealers d ON pe.dealer_id = d.id
        LEFT JOIN branches b ON pe.branch_id = b.id
        WHERE pe.store_id = :store_id
    ";
    $params = [':store_id' => $store_id];

    $summary_sql = "
        SELECT
            SUM(pei.qty * pei.cost_price) as gross_total,
            SUM((pei.qty * pei.cost_price) * (pei.discount_percentage / 100)) as total_discount,
            SUM(
                ((pei.qty * pei.cost_price) - ((pei.qty * pei.cost_price) * (pei.discount_percentage / 100))) * (pei.gst_percentage / 100)
            ) as total_gst,
            SUM(pei.row_amount) as net_total
        FROM purchase_entry_items pei
        JOIN purchase_entries pe ON pei.purchase_entry_id = pe.id
        WHERE pe.store_id = :store_id
    ";
    $summary_params = [':store_id' => $store_id];

    if (!empty($filter_dealer_id)) {
        $sql .= " AND pe.dealer_id = :dealer_id";
        $summary_sql .= " AND pe.dealer_id = :dealer_id";
        $params[':dealer_id'] = $filter_dealer_id;
        $summary_params[':dealer_id'] = $filter_dealer_id;
    }
    
    if (!empty($filter_branch_id)) {
        $sql .= " AND pe.branch_id = :branch_id";
        $summary_sql .= " AND pe.branch_id = :branch_id";
        $params[':branch_id'] = $filter_branch_id;
        $summary_params[':branch_id'] = $filter_branch_id;
    }

    $sql .= " AND pe.purchase_date >= :from_date";
    $summary_sql .= " AND pe.purchase_date >= :from_date";
    $params[':from_date'] = $filter_from_date;
    $summary_params[':from_date'] = $filter_from_date;

    $sql .= " AND pe.purchase_date <= :to_date";
    $summary_sql .= " AND pe.purchase_date <= :to_date";
    $params[':to_date'] = $filter_to_date;
    $summary_params[':to_date'] = $filter_to_date;


    $sql .= " ORDER BY pe.purchase_date DESC, pe.id DESC";
    $limit = 500; 
    $sql .= " LIMIT " . $limit;


    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $purchase_entries = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $summary_stmt = $pdo->prepare($summary_sql);
    $summary_stmt->execute($summary_params);
    $summary = $summary_stmt->fetch(PDO::FETCH_ASSOC);
}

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
    <div class="card-header">
        <h5 class="mb-0">MIS Report: Purchase Entry Summary</h5>
    </div>
    <div class="card-body">
        <form action="mispe_summary.php" method="GET" class="mb-4 p-3 border rounded bg-light">
            <div class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label for="dealer_id" class="form-label">Dealer</label>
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
                <div class="col-md-4">
                    <label class="form-label">Date Range <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <input type="date" name="from_date" class="form-control" value="<?= htmlspecialchars($filter_from_date) ?>" required>
                        <input type="date" name="to_date" class="form-control" value="<?= htmlspecialchars($filter_to_date) ?>" required>
                    </div>
                </div>
                <div class="col-md-2 text-end"> <button type="submit" class="btn btn-success"><i class="fas fa-filter"></i> Filter</button>
                    <a href="mispe_summary.php" class="btn btn-secondary"><i class="fas fa-undo"></i> Reset</a>
                </div>
            </div>
        </form>

        <?php if (!$date_filters_provided): ?>
            <div class="alert alert-warning" role="alert">
                Please select a "From Date" and "To Date" to view the Purchase Entry Summary.
            </div>
        <?php elseif ($show_report_content && (empty($purchase_entries) && empty($summary['net_total']))): ?>
            <div class="alert alert-info" role="alert">
                No purchase entries found for the selected criteria.
            </div>
        <?php endif; ?>

        <?php if ($show_report_content && (!empty($purchase_entries) || !empty($summary['net_total']))): ?>
            <div class="row mb-4">
                <div class="col-md-4">
                    <div class="card text-center text-white bg-info">
                        <div class="card-body">
                            <h5 class="card-title">Total Purchase Value</h5>
                            <p class="card-text fs-4">₹<?= number_format($summary['net_total'] ?? 0, 2) ?></p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card text-center text-white bg-warning">
                        <div class="card-body">
                            <h5 class="card-title">Total Discount Received</h5>
                            <p class="card-text fs-4">₹<?= number_format($summary['total_discount'] ?? 0, 2) ?></p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card text-center text-white bg-danger">
                        <div class="card-body">
                            <h5 class="card-title">Total GST Paid</h5>
                            <p class="card-text fs-4">₹<?= number_format($summary['total_gst'] ?? 0, 2) ?></p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end mb-2">
                <button id="exportPdfBtn" class="btn btn-sm btn-outline-danger me-2"><i class="fas fa-file-pdf"></i> Export PDF</button>
                <button id="exportExcelBtn" class="btn btn-sm btn-outline-success"><i class="fas fa-file-excel"></i> Export Excel</button>
            </div>
            <?php if (!empty($purchase_entries)): ?>
                <div class="alert alert-info mt-3" role="alert">
                    Only the most recent <?= $limit ?> entries are shown in the detailed list.
                </div>
            <?php endif; ?>
            <div class="table-responsive">
                <table class="table table-hover table-striped" id="pe-summary-table">
                    <thead>
                        <tr>
                            <th>Invoice #</th>
                            <th>Dealer</th>
                            <th>Branch</th>
                            <th>Purchase Date</th>
                            <th>Total Amount</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($purchase_entries)): ?>
                            <tr><td colspan="6" class="text-center">No individual purchase entries found for the selected criteria.</td></tr>
                        <?php else: ?>
                            <?php foreach ($purchase_entries as $entry): ?>
                                <tr>
                                    <td><?= htmlspecialchars($entry['invoice_no']) ?></td>
                                    <td><?= htmlspecialchars($entry['dealer_name']) ?></td>
                                    <td><?= htmlspecialchars($entry['branch_name'] ?? 'N/A') ?></td>
                                    <td><?= date('d-M-Y', strtotime($entry['purchase_date'])) ?></td>
                                    <td>₹<?= number_format($entry['total_amount'], 2) ?></td>
                                    <td>
                                        <a href="purchase_entry_view.php?id=<?= $entry['id'] ?>" class="btn btn-sm btn-info" title="View"><i class="fas fa-eye"></i></a>
                                    </td>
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
        dateRange: "<?= htmlspecialchars($date_filters_provided ? date('d-M-Y', strtotime($filter_from_date)) . ' to ' . date('d-M-Y', strtotime($filter_to_date)) : 'N/A') ?>",
        reportId: "PE-MIS-<?= date('Ymd-His') ?>",
        title: "MIS Report: Purchase Entry Summary"
    };

    const pdfTableStyles = {
        theme: 'grid',
        styles: { textColor: [0, 0, 0], lineColor: [0, 0, 0], lineWidth: 0.1, fontSize: 8 },
        headStyles: { fillColor: [240, 240, 240], textColor: [0, 0, 0], fontStyle: 'bold' }
    };

    function getClonedTableForExport(tableId) {
        const originalTable = document.getElementById(tableId);
        const clonedTable = originalTable.cloneNode(true);
        clonedTable.querySelectorAll('tr').forEach(row => {
            row.deleteCell(-1); // Remove the last cell (Actions)
        });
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
            doc.text(`Date Range: ${reportHeaderData.dateRange}`, doc.internal.pageSize.getWidth() - margin, 40, { align: 'right' });

            doc.line(margin, y + 40, doc.internal.pageSize.getWidth() - margin, y + 40);
            
            doc.autoTable({ html: getClonedTableForExport('pe-summary-table'), startY: y + 60, ...pdfTableStyles });
            doc.output('dataurlnewwindow');
        });
    }

    if (document.getElementById('exportExcelBtn')) {
        document.getElementById('exportExcelBtn').addEventListener('click', function() {
            const table = getClonedTableForExport('pe-summary-table');
            const wb = XLSX.utils.book_new();
            const ws = XLSX.utils.aoa_to_sheet([
                [reportHeaderData.clinicName],
                [reportHeaderData.address],
                [`Phone: ${reportHeaderData.phone}`],
                [`Branch: ${reportHeaderData.branchName}`],
                [reportHeaderData.title],
                [`Date Range: ${reportHeaderData.dateRange}`],
                [`Report ID: ${reportHeaderData.reportId}`],
                []
            ]);
            
            XLSX.utils.book_append_sheet(wb, ws, 'PE Summary');
            XLSX.utils.sheet_add_dom(ws, table, { origin: -1 });
            XLSX.writeFile(wb, 'mis-pe-summary.xlsx');
        });
    }
});
</script>

<?php include 'templates/_footer.php'; ?>