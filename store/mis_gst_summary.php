<?php
// /cloudrx/store_admin/mis_gst_summary.php
include 'templates/_header.php';

// Permission Check
if (!has_permission('view_gst_mis')) {
    echo "<div class='alert alert-danger'><strong>Access Denied:</strong> You do not have permission to view this page.</div>";
    include 'templates/_footer.php';
    exit();
}

$store_id = $_SESSION['store_id'];
$is_admin = ($_SESSION['user_type'] === 'admin' || isset($_SESSION['super_admin_id']));

// --- FILTERING LOGIC ---
$filter_from_date = $_GET['from_date'] ?? '';
$filter_to_date = $_GET['to_date'] ?? '';
$filter_branch_id = $_GET['branch_id'] ?? ''; // NEW: Branch filter

// If a non-admin user is logged in, force the filter to their assigned branch
if (!$is_admin && isset($_SESSION['branch_id'])) {
    $filter_branch_id = $_SESSION['branch_id'];
}

// --- Fetch branch name for header/export ---
$branch_name = 'All Branches'; // Default for admin with no filter
if (!empty($filter_branch_id)) {
    $stmt_branch_name = $pdo->prepare("SELECT branch_name FROM branches WHERE id = ? AND store_id = ?");
    $stmt_branch_name->execute([$filter_branch_id, $store_id]);
    $branch_name = $stmt_branch_name->fetchColumn();
} elseif (!$is_admin && isset($_SESSION['branch_name'])) {
    $branch_name = $_SESSION['branch_name']; // For non-admin user
}


// --- Fetch store and branch details for header ---
$stmt_store = $pdo->prepare("SELECT store_name, address, phone_no, logo_path FROM stores WHERE id = ?");
$stmt_store->execute([$store_id]);
$store_info = $stmt_store->fetch(PDO::FETCH_ASSOC);

// Fetch branches for filter dropdown
$stmt_branches = $pdo->prepare("SELECT id, branch_name FROM branches WHERE store_id = ? AND is_active = 1 ORDER BY branch_name");
$stmt_branches->execute([$store_id]);
$all_branches = $stmt_branches->fetchAll(PDO::FETCH_ASSOC);

// Securely get logo data URI
$logo_data_uri = '';
if (!empty($store_info['logo_path'])) {
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime_type = $finfo->buffer($store_info['logo_path']);
    $logo_data_uri = 'data:' . $mime_type . ';base64,' . base64_encode($store_info['logo_path']);
}


$date_filters_provided = !empty($filter_from_date) && !empty($filter_to_date);

$summary = null;
$sales_invoices = [];
$purchase_entries = [];
$show_report_content = false;

if ($date_filters_provided) {
    $show_report_content = true;

    // Fetch detailed GST data for PURCHASES
    $purchase_gst_sql = "
        SELECT
            pe.invoice_no,
            pe.purchase_date,
            d.dealer_name,
            pe.total_amount,
            b.branch_name,
            SUM(pei.row_amount - (pei.qty * pei.cost_price * (1 - pei.discount_percentage / 100))) AS purchase_gst_amount
        FROM purchase_entries pe
        JOIN dealers d ON pe.dealer_id = d.id
        LEFT JOIN branches b ON pe.branch_id = b.id
        JOIN purchase_entry_items pei ON pe.id = pei.purchase_entry_id
        WHERE pe.store_id = :store_id
        AND pe.purchase_date BETWEEN :from_date_pe AND :to_date_pe
    ";
    $purchase_gst_params = [
        ':store_id' => $store_id,
        ':from_date_pe' => $filter_from_date,
        ':to_date_pe' => $filter_to_date
    ];
    // Add branch filter for purchases
    if (!empty($filter_branch_id)) {
        $purchase_gst_sql .= " AND pe.branch_id = :branch_id";
        $purchase_gst_params[':branch_id'] = $filter_branch_id;
    }
    $purchase_gst_sql .= " GROUP BY pe.id ORDER BY pe.purchase_date ASC";


    // Fetch detailed GST data for SALES
    $sales_gst_sql = "
        SELECT
            si.invoice_no,
            si.invoice_date,
            si.customer_name,
            si.grand_total,
            si.tax_amount,
            b.branch_name
        FROM sales_invoices si
        LEFT JOIN branches b ON si.branch_id = b.id
        WHERE si.store_id = :store_id
        AND si.invoice_date BETWEEN :from_date AND :to_date
    ";
    $sales_gst_params = [
        ':store_id' => $store_id,
        ':from_date' => $filter_from_date . ' 00:00:00',
        ':to_date' => $filter_to_date . ' 23:59:59'
    ];
    // Add branch filter for sales
    if (!empty($filter_branch_id)) {
        $sales_gst_sql .= " AND si.branch_id = :branch_id";
        $sales_gst_params[':branch_id'] = $filter_branch_id;
    }
    $sales_gst_sql .= " ORDER BY si.invoice_date ASC";

    // Execute queries
    $purchase_gst_stmt = $pdo->prepare($purchase_gst_sql);
    $purchase_gst_stmt->execute($purchase_gst_params);
    $purchase_entries = $purchase_gst_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $sales_gst_stmt = $pdo->prepare($sales_gst_sql);
    $sales_gst_stmt->execute($sales_gst_params);
    $sales_invoices = $sales_gst_stmt->fetchAll(PDO::FETCH_ASSOC);

    // Calculate Summary totals from the fetched data
    $total_sales_gst = array_sum(array_column($sales_invoices, 'tax_amount'));
    $total_purchase_gst = array_sum(array_column($purchase_entries, 'purchase_gst_amount'));
    $net_gst = $total_sales_gst - $total_purchase_gst;

    $summary = [
        'total_sales_gst' => $total_sales_gst,
        'total_purchase_gst' => $total_purchase_gst,
        'net_gst' => $net_gst
    ];
}
?>

<div class="card">
    <div class="card-header">
        <h5 class="mb-0">MIS Report: GST Summary</h5>
    </div>
    <div class="card-body">
        <form action="mis_gst_summary.php" method="GET" class="mb-4 p-3 border rounded bg-light">
            <div class="row g-3 align-items-end">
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
                <div class="col-md-5">
                    <label class="form-label">Date Range <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <input type="date" name="from_date" class="form-control" value="<?= htmlspecialchars($filter_from_date) ?>" required>
                        <input type="date" name="to_date" class="form-control" value="<?= htmlspecialchars($filter_to_date) ?>" required>
                    </div>
                </div>
                <div class="col-md-3 text-end">
                    <button type="submit" class="btn btn-success"><i class="fas fa-filter"></i> Filter</button>
                    <a href="mis_gst_summary.php" class="btn btn-secondary"><i class="fas fa-undo"></i> Reset</a>
                </div>
            </div>
        </form>

        <?php if (!$date_filters_provided): ?>
            <div class="alert alert-warning" role="alert">
                Please select a "From Date" and "To Date" to view the GST Summary.
            </div>
        <?php elseif ($show_report_content && empty($sales_invoices) && empty($purchase_entries)): ?>
            <div class="alert alert-info" role="alert">
                No GST data found for the selected date range.
            </div>
        <?php endif; ?>

        <?php if ($show_report_content && !empty($summary)): ?>

            <div class="row mb-4">
                <div class="col-md-4">
                    <div class="card text-center text-white bg-success">
                        <div class="card-body">
                            <h5 class="card-title">Total GST Collected (Output GST)</h5>
                            <p class="card-text fs-4">₹<?= number_format($summary['total_sales_gst'] ?? 0, 2) ?></p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card text-center text-white bg-danger">
                        <div class="card-body">
                            <h5 class="card-title">Total GST Paid (Input GST)</h5>
                            <p class="card-text fs-4">₹<?= number_format($summary['total_purchase_gst'] ?? 0, 2) ?></p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card text-center text-white bg-primary">
                        <div class="card-body">
                            <h5 class="card-title">Net GST Liability</h5>
                            <p class="card-text fs-4">₹<?= number_format($summary['net_gst'] ?? 0, 2) ?></p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end mb-2">
                <button id="exportPdfBtn" class="btn btn-sm btn-outline-danger me-2"><i class="fas fa-file-pdf"></i> Export PDF</button>
                <button id="exportExcelBtn" class="btn btn-sm btn-outline-success"><i class="fas fa-file-excel"></i> Export Excel</button>
            </div>
            
            <h6 class="mt-4">Detailed Purchase GST (Input GST)</h6>
            <div class="table-responsive">
                <table class="table table-hover table-striped" id="purchase-gst-table">
                    <thead>
                        <tr>
                            <th>Invoice #</th>
                            <th>Date</th>
                            <th>Dealer Name</th>
                            <th>Branch</th>
                            <th class="text-end">Invoice Total</th>
                            <th class="text-end">GST Paid</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($purchase_entries)): ?>
                            <tr><td colspan="6" class="text-center">No purchase entries found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($purchase_entries as $entry): ?>
                                <tr>
                                    <td><?= htmlspecialchars($entry['invoice_no']) ?></td>
                                    <td><?= date('d-M-Y', strtotime($entry['purchase_date'])) ?></td>
                                    <td><?= htmlspecialchars($entry['dealer_name']) ?></td>
                                    <td><?= htmlspecialchars($entry['branch_name'] ?? 'N/A') ?></td>
                                    <td class="text-end">₹<?= number_format($entry['total_amount'], 2) ?></td>
                                    <td class="text-end">₹<?= number_format($entry['purchase_gst_amount'], 2) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr class="table-light fw-bold">
                            <td colspan="4" class="text-end">Total:</td>
                            <td class="text-end">₹<?= number_format(array_sum(array_column($purchase_entries, 'total_amount')), 2) ?></td>
                            <td class="text-end">₹<?= number_format($summary['total_purchase_gst'], 2) ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <h6 class="mt-4">Detailed Sales GST (Output GST)</h6>
            <div class="table-responsive">
                <table class="table table-hover table-striped" id="sales-gst-table">
                    <thead>
                        <tr>
                            <th>Invoice #</th>
                            <th>Date</th>
                            <th>Customer Name</th>
                            <th>Branch</th>
                            <th class="text-end">Invoice Total</th>
                            <th class="text-end">GST Collected</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($sales_invoices)): ?>
                            <tr><td colspan="6" class="text-center">No sales invoices found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($sales_invoices as $invoice): ?>
                                <tr>
                                    <td><?= htmlspecialchars($invoice['invoice_no']) ?></td>
                                    <td><?= date('d-M-Y', strtotime($invoice['invoice_date'])) ?></td>
                                    <td><?= htmlspecialchars($invoice['customer_name']) ?></td>
                                    <td><?= htmlspecialchars($invoice['branch_name'] ?? 'N/A') ?></td>
                                    <td class="text-end">₹<?= number_format($invoice['grand_total'], 2) ?></td>
                                    <td class="text-end">₹<?= number_format($invoice['tax_amount'], 2) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr class="table-light fw-bold">
                            <td colspan="4" class="text-end">Total:</td>
                            <td class="text-end">₹<?= number_format(array_sum(array_column($sales_invoices, 'grand_total')), 2) ?></td>
                            <td class="text-end">₹<?= number_format($summary['total_sales_gst'], 2) ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            
            <h6 class="mt-4">GST Summary</h6>
            <div class="table-responsive">
                <table class="table table-bordered mb-4" id="gst-summary-table">
                    <thead>
                        <tr>
                            <th>Description</th>
                            <th class="text-end">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Total GST Collected (Output GST)</td>
                            <td class="text-end">₹<?= number_format($summary['total_sales_gst'] ?? 0, 2) ?></td>
                        </tr>
                        <tr>
                            <td>Total GST Paid (Input GST)</td>
                            <td class="text-end">₹<?= number_format($summary['total_purchase_gst'] ?? 0, 2) ?></td>
                        </tr>
                        <tr class="table-primary">
                            <td class="fw-bold">Net GST Liability</td>
                            <td class="text-end fw-bold">₹<?= number_format($summary['net_gst'] ?? 0, 2) ?></td>
                        </tr>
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
        logo: "<?= $logo_data_uri ?>",
        dateRange: "<?= htmlspecialchars($date_filters_provided ? date('d-M-Y', strtotime($filter_from_date)) . ' to ' . date('d-M-Y', strtotime($filter_to_date)) : 'N/A') ?>",
        reportId: "GST-MIS-<?= date('Ymd-His') ?>",
        title: "MIS Report: GST Summary"
    };

    const pdfTableStyles = {
        theme: 'grid',
        styles: { textColor: [0, 0, 0], lineColor: [0, 0, 0], lineWidth: 0.1, fontSize: 8 },
        headStyles: { fillColor: [240, 240, 240], textColor: [0, 0, 0], fontStyle: 'bold' },
        bodyStyles: { fillColor: [255, 255, 255] },
        footStyles: { fillColor: [220, 220, 220], textColor: [0, 0, 0], fontStyle: 'bold' },
        didDrawPage: function(data) {
            const doc = data.doc;
            let pageCount = doc.internal.getNumberOfPages();
            doc.setFontSize(8);
            doc.text('Page ' + doc.internal.getCurrentPageInfo().pageNumber + ' of ' + pageCount, data.settings.margin.left, doc.internal.pageSize.height - 10);
        }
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
                    doc.addImage(reportHeaderData.logo, 'PNG', margin, y - 8, logoWidth, logoHeight);
                } catch (e) { console.error("Error adding logo to PDF:", e); }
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
            let finalY = y + 60;

            const addTableToPdf = (title, tableId) => {
                const table = getClonedTableForExport(tableId);
                if (table) {
                    doc.setFontSize(10);
                    doc.text(title, margin, finalY);
                    doc.autoTable({
                        html: table,
                        startY: finalY + 10,
                        margin: { left: margin, right: margin },
                        ...pdfTableStyles
                    });
                    finalY = doc.autoTable.previous.finalY + 20;
                }
            };
            
            addTableToPdf('Detailed Purchase GST (Input GST)', 'purchase-gst-table');
            addTableToPdf('Detailed Sales GST (Output GST)', 'sales-gst-table');
            addTableToPdf('GST Summary', 'gst-summary-table');

            doc.output('dataurlnewwindow');
        });
    }

    if (document.getElementById('exportExcelBtn')) {
        document.getElementById('exportExcelBtn').addEventListener('click', function() {
            const wb = XLSX.utils.book_new();
            const ws = XLSX.utils.aoa_to_sheet([
                [reportHeaderData.clinicName],
                [reportHeaderData.address],
                [`Phone: ${reportHeaderData.phone}`],
                [`Branch: ${reportHeaderData.branchName}`],
                [reportHeaderData.title],
                [`Date Range: ${reportHeaderData.dateRange}`],
                [`Report ID: ${reportHeaderData.reportId}`],
                [] // Empty row for spacing
            ]);
            
            let rowOffset = 8;
            const appendTableToSheet = (title, tableId) => {
                const table = getClonedTableForExport(tableId);
                if (table) {
                    XLSX.utils.sheet_add_aoa(ws, [[title]], { origin: `A${rowOffset}` });
                    rowOffset++;
                    XLSX.utils.sheet_add_dom(ws, table, { origin: `A${rowOffset}` });
                    rowOffset += table.rows.length + 2;
                }
            };
            
            appendTableToSheet('Detailed Purchase GST (Input GST)', 'purchase-gst-table');
            appendTableToSheet('Detailed Sales GST (Output GST)', 'sales-gst-table');
            appendTableToSheet('GST Summary', 'gst-summary-table');

            XLSX.utils.book_append_sheet(wb, ws, 'GST Report');
            XLSX.writeFile(wb, `gst-report-${reportHeaderData.dateRange.replace(/ /g, '')}.xlsx`);
        });
    }
});
</script>
<?php include 'templates/_footer.php'; ?>