<?php
// /cloudrx/store_admin/missales_summary.php
include 'templates/_header.php';

// Permission Check
if (!has_permission('view_sales_mis')) {
    echo "<div class='alert alert-danger'><strong>Access Denied:</strong> You do not have permission to view this page.</div>";
    include 'templates/_footer.php';
    exit();
}

$store_id = $_SESSION['store_id'];
$can_filter_by_branch = has_permission('filter_by_branch');

// --- FILTERING LOGIC ---
$filter_customer_name = $_GET['customer_name'] ?? '';
$filter_doctor_name = $_GET['doctor_name'] ?? '';
$filter_payment_status = $_GET['status'] ?? ''; 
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

$sales_invoices = [];
$summary = null;
$show_report_content = false;

if ($date_filters_provided) {
    $show_report_content = true;

    // Base query for the detailed list
    $sql = "
        SELECT si.*, d.doctor_name, b.branch_name
        FROM sales_invoices si
        LEFT JOIN doctors d ON si.doctor_name = d.doctor_name AND si.store_id = d.store_id
        LEFT JOIN branches b ON si.branch_id = b.id
        WHERE si.store_id = :store_id
    ";
    $params = [':store_id' => $store_id];

    // Base query for summary metrics
    $summary_sql = "
        SELECT
            COUNT(id) AS total_invoices,
            SUM(grand_total) AS total_sales_value,
            SUM(discount_amount) AS total_discount,
            SUM(tax_amount) AS total_tax,
            SUM(amount_paid) AS total_paid,
            SUM(balance_due) AS total_due
        FROM sales_invoices
        WHERE store_id = :store_id
    ";
    $summary_params = [':store_id' => $store_id];

    // Append filters to both queries
    if (!empty($filter_customer_name)) {
        $sql .= " AND si.customer_name LIKE :customer_name";
        $summary_sql .= " AND customer_name LIKE :customer_name";
        $params[':customer_name'] = '%' . $filter_customer_name . '%';
        $summary_params[':customer_name'] = '%' . $filter_customer_name . '%';
    }
    if (!empty($filter_doctor_name)) {
        $sql .= " AND si.doctor_name LIKE :doctor_name";
        $summary_sql .= " AND doctor_name LIKE :doctor_name";
        $params[':doctor_name'] = '%' . $filter_doctor_name . '%';
        $summary_params[':doctor_name'] = '%' . $filter_doctor_name . '%';
    }
    if (!empty($filter_payment_status)) {
        $sql .= " AND si.status = :status";
        $summary_sql .= " AND status = :status";
        $params[':status'] = $filter_payment_status;
        $summary_params[':status'] = $filter_payment_status;
    }
    if (!empty($filter_branch_id)) {
        $sql .= " AND si.branch_id = :branch_id";
        $summary_sql .= " AND branch_id = :branch_id";
        $params[':branch_id'] = $filter_branch_id;
        $summary_params[':branch_id'] = $filter_branch_id;
    }
    
    $sql .= " AND si.invoice_date >= :from_date";
    $summary_sql .= " AND invoice_date >= :from_date";
    $params[':from_date'] = $filter_from_date . ' 00:00:00';
    $summary_params[':from_date'] = $filter_from_date . ' 00:00:00';

    $sql .= " AND si.invoice_date <= :to_date";
    $summary_sql .= " AND invoice_date <= :to_date";
    $params[':to_date'] = $filter_to_date . ' 23:59:59';
    $summary_params[':to_date'] = $filter_to_date . ' 23:59:59';
    
    $sql .= " ORDER BY si.invoice_date DESC, si.id DESC";

    $limit = 500;
    $sql .= " LIMIT " . $limit;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $sales_invoices = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $summary_stmt = $pdo->prepare($summary_sql);
    $summary_stmt->execute($summary_params);
    $summary = $summary_stmt->fetch(PDO::FETCH_ASSOC);
}

?>
<div class="card">
    <div class="card-header">
        <h5 class="mb-0">MIS Report: Sales Summary</h5>
    </div>
    <div class="card-body">
        <form action="missales_summary.php" method="GET" class="mb-4 p-3 border rounded bg-light">
            <div class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label for="customer_name" class="form-label">Customer Name</label>
                    <input type="text" id="customer_name" name="customer_name" class="form-control" value="<?= htmlspecialchars($filter_customer_name) ?>" placeholder="e.g., John Doe">
                </div>
                <div class="col-md-3">
                    <label for="doctor_name" class="form-label">Doctor Name</label>
                    <input type="text" id="doctor_name" name="doctor_name" class="form-control" value="<?= htmlspecialchars($filter_doctor_name) ?>" placeholder="e.g., Dr. Smith">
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
                    <label for="status" class="form-label">Payment Status</label>
                    <select id="status" name="status" class="form-select">
                        <option value="">All Statuses</option>
                        <option value="Paid" <?= ($filter_payment_status == 'Paid') ? 'selected' : '' ?>>Paid</option>
                        <option value="Due" <?= ($filter_payment_status == 'Due') ? 'selected' : '' ?>>Due</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Date Range <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <input type="date" name="from_date" class="form-control" value="<?= htmlspecialchars($filter_from_date) ?>" required>
                        <input type="date" name="to_date" class="form-control" value="<?= htmlspecialchars($filter_to_date) ?>" required>
                    </div>
                </div>
                <div class="col-md-2 text-end">
                    <button type="submit" class="btn btn-success"><i class="fas fa-filter"></i> Filter</button>
                    <a href="missales_summary.php" class="btn btn-secondary"><i class="fas fa-undo"></i> Reset</a>
                </div>
            </div>
        </form>

        <?php if (!$date_filters_provided): ?>
            <div class="alert alert-warning" role="alert">
                Please select a "From Date" and "To Date" to view the Sales Summary.
            </div>
        <?php elseif ($show_report_content && (empty($sales_invoices) && empty($summary['total_invoices']))): ?>
            <div class="alert alert-info" role="alert">
                No sales found for the selected criteria.
            </div>
        <?php endif; ?>

        <?php if ($show_report_content && (!empty($sales_invoices) || !empty($summary['total_invoices']))): ?>
            <div class="row mb-4">
                <div class="col-md-3">
                    <div class="card text-center text-white bg-primary">
                        <div class="card-body">
                            <h5 class="card-title">Total Invoices</h5>
                            <p class="card-text fs-4"><?= $summary['total_invoices'] ?? 0 ?></p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card text-center text-white bg-success">
                        <div class="card-body">
                            <h5 class="card-title">Total Sales Value</h5>
                            <p class="card-text fs-4">₹<?= number_format($summary['total_sales_value'] ?? 0, 2) ?></p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card text-center text-white bg-warning">
                        <div class="card-body">
                            <h5 class="card-title">Total Discount Given</h5>
                            <p class="card-text fs-4">₹<?= number_format($summary['total_discount'] ?? 0, 2) ?></p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card text-center text-white bg-info">
                        <div class="card-body">
                            <h5 class="card-title">Total GST Collected</h5>
                            <p class="card-text fs-4">₹<?= number_format($summary['total_tax'] ?? 0, 2) ?></p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="d-flex justify-content-end mb-2">
                <button id="exportPdfBtn" class="btn btn-sm btn-outline-danger me-2"><i class="fas fa-file-pdf"></i> Export PDF</button>
                <button id="exportExcelBtn" class="btn btn-sm btn-outline-success"><i class="fas fa-file-excel"></i> Export Excel</button>
            </div>
            <?php if (!empty($sales_invoices)): ?>
                <div class="alert alert-info mt-3" role="alert">
                    Only the most recent <?= $limit ?> entries are shown in the detailed list.
                </div>
            <?php endif; ?>
            <div class="table-responsive">
                <table class="table table-hover table-striped" id="sales-summary-table">
                    <thead>
                        <tr>
                            <th>Invoice #</th>
                            <th>Customer Name</th>
                            <th>Doctor</th>
                            <th>Branch</th>
                            <th>Invoice Date</th>
                            <th>Total Amount</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($sales_invoices)): ?>
                            <tr><td colspan="8" class="text-center">No individual sales invoices found for the selected criteria.</td></tr>
                        <?php else: ?>
                            <?php foreach ($sales_invoices as $invoice): ?>
                                <tr>
                                    <td><?= htmlspecialchars($invoice['invoice_no']) ?></td>
                                    <td><?= htmlspecialchars($invoice['customer_name'] ?? 'N/A') ?></td>
                                    <td><?= htmlspecialchars($invoice['doctor_name'] ?? 'N/A') ?></td>
                                    <td><?= htmlspecialchars($invoice['branch_name'] ?? 'N/A') ?></td>
                                    <td><?= date('d-M-Y', strtotime($invoice['invoice_date'])) ?></td>
                                    <td>₹<?= number_format($invoice['grand_total'], 2) ?></td>
                                    <td>
                                        <span class="badge bg-<?= $invoice['status'] == 'Paid' ? 'success' : 'danger' ?>">
                                            <?= htmlspecialchars($invoice['status']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="view_sales_invoice.php?id=<?= $invoice['id'] ?>" class="btn btn-sm btn-info" title="View"><i class="fas fa-eye"></i></a>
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
        reportId: "SALES-MIS-<?= date('Ymd-His') ?>",
        title: "MIS Report: Sales Summary"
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
            row.deleteCell(-1);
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
            
            doc.autoTable({ html: getClonedTableForExport('sales-summary-table'), startY: y + 60, ...pdfTableStyles });
            doc.output('dataurlnewwindow');
        });
    }

    if (document.getElementById('exportExcelBtn')) {
        document.getElementById('exportExcelBtn').addEventListener('click', function() {
            const table = getClonedTableForExport('sales-summary-table');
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
            
            XLSX.utils.book_append_sheet(wb, ws, 'Sales Summary');
            XLSX.utils.sheet_add_dom(ws, table, { origin: -1 });
            XLSX.writeFile(wb, 'mis-sales-summary.xlsx');
        });
    }
});
</script>

<?php include 'templates/_footer.php'; ?>