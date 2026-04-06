<?php
// /cloudrx/store_admin/mis_pl_summary.php
include 'templates/_header.php';

// Permission Check
if (!has_permission('view_pl_mis')) {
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


$date_filters_provided = !empty($filter_from_date) && !empty($filter_to_date);

$summary = null;
$detailed_sales = [];
$detailed_cogs = [];
$detailed_expired = [];
$show_report_content = false;

$total_detailed_sales = 0;
$total_detailed_cogs = 0;
$total_detailed_expired_loss = 0;

if ($date_filters_provided) {
    $show_report_content = true;

    $date_params = [
        ':store_id' => $store_id,
        ':from_date' => $filter_from_date,
        ':to_date' => $filter_to_date
    ];
    
    // Base SQL parts
    $branch_filter_sales_sql = '';
    $branch_filter_stock_sql = '';
    if (!empty($filter_branch_id)) {
        $branch_filter_sales_sql = " AND si.branch_id = :branch_id";
        $branch_filter_stock_sql = " AND its.branch_id = :branch_id"; 
        $date_params[':branch_id'] = $filter_branch_id;
    }


    // 1. Calculate Total Sales Revenue and Discounts
    $sales_sql = "
        SELECT SUM(si.grand_total) AS total_sales_value,
               SUM(si.discount_amount) AS total_discount_given
        FROM sales_invoices si
        WHERE si.store_id = :store_id
        AND DATE(si.invoice_date) BETWEEN :from_date AND :to_date
        $branch_filter_sales_sql
    ";
    $sales_stmt = $pdo->prepare($sales_sql);
    $sales_stmt->execute($date_params);
    $sales_data = $sales_stmt->fetch(PDO::FETCH_ASSOC);
    $total_sales_value = $sales_data['total_sales_value'] ?? 0;
    $total_discount_given = $sales_data['total_discount_given'] ?? 0;
    $net_revenue = $total_sales_value - $total_discount_given;

    // 2. Calculate Cost of Goods Sold (COGS)
    $cogs_sql = "
        SELECT SUM(sii.qty * its.cost_price) AS total_cogs
        FROM sales_invoice_items sii
        JOIN sales_invoices si ON sii.sales_invoice_id = si.id
        JOIN item_stock its ON sii.item_stock_id = its.id
        WHERE si.store_id = :store_id
        AND DATE(si.invoice_date) BETWEEN :from_date AND :to_date
        $branch_filter_sales_sql
    ";
    $cogs_stmt = $pdo->prepare($cogs_sql);
    $cogs_stmt->execute($date_params);
    $total_cogs = $cogs_stmt->fetchColumn() ?? 0;

    // 3. Calculate Gross Profit
    $gross_profit = $net_revenue - $total_cogs;
    
    // 4. Calculate Loss from Expired Stock within the date range
    $expired_sql = "
        SELECT SUM(its.quantity * its.cost_price) AS total_expired_loss
        FROM item_stock its
        WHERE its.store_id = :store_id
        AND its.expiry_date BETWEEN :from_date AND :to_date
        $branch_filter_stock_sql
    ";
    $expired_stmt = $pdo->prepare($expired_sql);
    $expired_stmt->execute($date_params);
    $total_expired_loss = $expired_stmt->fetchColumn() ?? 0;

    // 5. Calculate Net Profit/Loss
    $net_profit = $gross_profit - $total_expired_loss;
    
    // 6. Fetch Detailed Lists for display
    $detailed_sales_sql = "SELECT si.invoice_no, si.invoice_date, si.customer_name, si.grand_total, b.branch_name FROM sales_invoices si LEFT JOIN branches b ON si.branch_id = b.id WHERE si.store_id = :store_id AND DATE(si.invoice_date) BETWEEN :from_date AND :to_date $branch_filter_sales_sql ORDER BY invoice_date ASC";
    $detailed_sales_stmt = $pdo->prepare($detailed_sales_sql);
    $detailed_sales_stmt->execute($date_params);
    $detailed_sales = $detailed_sales_stmt->fetchAll(PDO::FETCH_ASSOC);

    $detailed_cogs_sql = "SELECT si.invoice_no, si.invoice_date, si.customer_name, SUM(sii.qty * its.cost_price) AS invoice_cogs, b.branch_name FROM sales_invoice_items sii JOIN sales_invoices si ON sii.sales_invoice_id = si.id JOIN item_stock its ON sii.item_stock_id = its.id LEFT JOIN branches b ON si.branch_id = b.id WHERE si.store_id = :store_id AND DATE(si.invoice_date) BETWEEN :from_date AND :to_date $branch_filter_sales_sql GROUP BY si.id ORDER BY si.invoice_date ASC";
    $detailed_cogs_stmt = $pdo->prepare($detailed_cogs_sql);
    $detailed_cogs_stmt->execute($date_params);
    $detailed_cogs = $detailed_cogs_stmt->fetchAll(PDO::FETCH_ASSOC);

    $detailed_expired_sql = "SELECT i.item_name, its.batch_no, its.expiry_date, its.quantity, its.cost_price, (its.quantity * its.cost_price) AS total_loss, br.branch_name FROM item_stock its JOIN items i ON its.item_id = i.id LEFT JOIN branches br ON its.branch_id = br.id WHERE its.store_id = :store_id AND its.expiry_date BETWEEN :from_date AND :to_date $branch_filter_stock_sql ORDER BY its.expiry_date ASC";
    $detailed_expired_stmt = $pdo->prepare($detailed_expired_sql);
    $detailed_expired_stmt->execute($date_params);
    $detailed_expired = $detailed_expired_stmt->fetchAll(PDO::FETCH_ASSOC);

    $total_detailed_sales = array_sum(array_column($detailed_sales, 'grand_total'));
    $total_detailed_cogs = array_sum(array_column($detailed_cogs, 'invoice_cogs'));
    $total_detailed_expired_loss = array_sum(array_column($detailed_expired, 'total_loss'));

    $summary = [
        'total_sales' => $total_sales_value,
        'total_discounts' => $total_discount_given,
        'net_revenue' => $net_revenue,
        'total_cogs' => $total_cogs,
        'gross_profit' => $gross_profit,
        'total_expired_loss' => $total_expired_loss,
        'net_profit' => $net_profit
    ];
}
?>

<div class="card">
    <div class="card-header">
        <h5 class="mb-0">MIS Report: Profit & Loss Summary</h5>
    </div>
    <div class="card-body">
        <form action="mispl_summary.php" method="GET" class="mb-4 p-3 border rounded bg-light">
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
                    <a href="mispl_summary.php" class="btn btn-secondary"><i class="fas fa-undo"></i> Reset</a>
                </div>
                <div class="col-md-12 text-end">
                    <button id="exportPdfBtn" class="btn btn-sm btn-outline-danger me-2"><i class="fas fa-file-pdf"></i> Export PDF</button>
                    <button id="exportExcelBtn" class="btn btn-sm btn-outline-success"><i class="fas fa-file-excel"></i> Export Excel</button>
                </div>
            </div>
        </form>

        <?php if (!$date_filters_provided): ?>
            <div class="alert alert-warning" role="alert">
                Please select a "From Date" and "To Date" to view the Profit & Loss Summary.
            </div>
        <?php elseif ($show_report_content && empty($summary['total_sales']) && empty($summary['total_expired_loss'])): ?>
            <div class="alert alert-info" role="alert">
                No data found for the selected date range.
            </div>
        <?php endif; ?>

        <?php if ($show_report_content && !empty($summary)): ?>
            <div class="row mb-4">
                <div class="col-md-4">
                    <div class="card text-center text-white bg-success">
                        <div class="card-body">
                            <h5 class="card-title">Total Revenue (Net Sales)</h5>
                            <p class="card-text fs-4">₹<?= number_format($summary['net_revenue'] ?? 0, 2) ?></p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card text-center text-white bg-info">
                        <div class="card-body">
                            <h5 class="card-title">Gross Profit</h5>
                            <p class="card-text fs-4">₹<?= number_format($summary['gross_profit'] ?? 0, 2) ?></p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <?php $net_profit_class = ($summary['net_profit'] >= 0) ? 'bg-primary' : 'bg-danger'; ?>
                    <div class="card text-center text-white <?= $net_profit_class ?>">
                        <div class="card-body">
                            <h5 class="card-title">Net Profit / Loss</h5>
                            <p class="card-text fs-4">₹<?= number_format($summary['net_profit'] ?? 0, 2) ?></p>
                        </div>
                    </div>
                </div>
            </div>
            
            <h6 class="mt-4">Detailed Revenue (Sales Invoices)</h6>
            <div class="table-responsive">
                <table class="table table-sm table-striped" id="detailed-sales-table">
                    <thead><tr><th>Invoice #</th><th>Date</th><th>Customer</th><th>Branch</th><th class="text-end">Amount</th></tr></thead>
                    <tbody>
                        <?php if(empty($detailed_sales)): ?>
                            <tr><td colspan="5" class="text-center">No sales in this period.</td></tr>
                        <?php else: foreach($detailed_sales as $sale): ?>
                            <tr><td><?= htmlspecialchars($sale['invoice_no']) ?></td><td><?= date('d-M-Y', strtotime($sale['invoice_date'])) ?></td><td><?= htmlspecialchars($sale['customer_name']) ?></td><td><?= htmlspecialchars($sale['branch_name'] ?? 'N/A') ?></td><td class="text-end">₹<?= number_format($sale['grand_total'], 2) ?></td></tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                    <tfoot>
                        <tr class="table-light fw-bold">
                            <td colspan="4" class="text-end">Total Revenue:</td>
                            <td class="text-end">₹<?= number_format($total_detailed_sales, 2) ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            
            <h6 class="mt-4">Detailed Cost of Goods Sold (per Invoice)</h6>
            <div class="table-responsive">
                <table class="table table-sm table-striped" id="detailed-cogs-table">
                    <thead><tr><th>Invoice #</th><th>Date</th><th>Customer</th><th>Branch</th><th class="text-end">COGS Amount</th></tr></thead>
                    <tbody>
                        <?php if(empty($detailed_cogs)): ?>
                            <tr><td colspan="5" class="text-center">No sales with cost data in this period.</td></tr>
                        <?php else: foreach($detailed_cogs as $cogs): ?>
                            <tr><td><?= htmlspecialchars($cogs['invoice_no']) ?></td><td><?= date('d-M-Y', strtotime($cogs['invoice_date'])) ?></td><td><?= htmlspecialchars($cogs['customer_name']) ?></td><td><?= htmlspecialchars($cogs['branch_name'] ?? 'N/A') ?></td><td class="text-end">₹<?= number_format($cogs['invoice_cogs'], 2) ?></td></tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                    <tfoot>
                        <tr class="table-light fw-bold">
                            <td colspan="4" class="text-end">Total COGS:</td>
                            <td class="text-end">₹<?= number_format($total_detailed_cogs, 2) ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <h6 class="mt-4">Detailed Expired Stock Loss</h6>
            <div class="table-responsive">
                <table class="table table-sm table-striped" id="detailed-expired-table">
                    <thead><tr><th>Item Name</th><th>Batch</th><th>Branch</th><th>Expiry Date</th><th>Qty</th><th class="text-end">Cost</th><th class="text-end">Total Loss</th></tr></thead>
                    <tbody>
                        <?php if(empty($detailed_expired)): ?>
                            <tr><td colspan="7" class="text-center">No stock expired in this period.</td></tr>
                        <?php else: foreach($detailed_expired as $exp): ?>
                            <tr><td><?= htmlspecialchars($exp['item_name']) ?></td><td><?= htmlspecialchars($exp['batch_no']) ?></td><td><?= htmlspecialchars($exp['branch_name'] ?? 'N/A') ?></td><td><?= date('d-M-Y', strtotime($exp['expiry_date'])) ?></td><td><?= $exp['quantity'] ?></td><td class="text-end">₹<?= number_format($exp['cost_price'], 2) ?></td><td class="text-end">₹<?= number_format($exp['total_loss'], 2) ?></td></tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                    <tfoot>
                        <tr class="table-light fw-bold">
                            <td colspan="6" class="text-end">Total Expired Loss:</td>
                            <td class="text-end">₹<?= number_format($total_detailed_expired_loss, 2) ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            
            <h6 class="mt-4">P&L Summary Breakdown</h6>
            <div class="table-responsive">
                <table class="table table-bordered" id="pl-summary-table">
                    <tbody>
                        <tr><td class="fw-bold" colspan="2">Revenue</td></tr>
                        <tr><td class="ps-4">Total Revenue (Gross Sales)</td><td class="text-end">₹<?= number_format($summary['total_sales'] ?? 0, 2) ?></td></tr>
                        <tr><td class="ps-4">Less: Discounts Given</td><td class="text-end text-danger">(₹<?= number_format($summary['total_discounts'] ?? 0, 2) ?>)</td></tr>
                        <tr class="table-light"><td class="fw-bold">Net Revenue</td><td class="text-end fw-bold">₹<?= number_format($summary['net_revenue'], 2) ?></td></tr>
                        <tr><td class="fw-bold">Less: Cost of Goods Sold (COGS)</td><td class="text-end text-danger">(₹<?= number_format($summary['total_cogs'] ?? 0, 2) ?>)</td></tr>
                        <tr class="table-success"><td class="fw-bold">Gross Profit</td><td class="text-end fw-bold">₹<?= number_format($summary['gross_profit'] ?? 0, 2) ?></td></tr>
                        <tr><td class="fw-bold" colspan="2">Operating Expenses</td></tr>
                         <tr><td class="ps-4">Loss from Expired Stock</td><td class="text-end text-danger">(₹<?= number_format($summary['total_expired_loss'] ?? 0, 2) ?>)</td></tr>
                        <tr class="<?= ($summary['net_profit'] >= 0) ? 'table-primary' : 'table-danger' ?>"><td class="fw-bold">Net Profit / Loss</td><td class="text-end fw-bold">₹<?= number_format($summary['net_profit'] ?? 0, 2) ?></td></tr>
                    </tbody>
                </table>
            </div>

            <hr class="my-5">
            <div >
            <h4 class="text-center mb-2">Graphical Summary</h4>
            <h6 class="text-center mb-4"> (Not Printable)</h6>
            </div>
            <div class="row">
                <div class="col-lg-8">
                    <div class="card">
                        <div class="card-header">P&L Overview</div>
                        <div class="card-body">
                            <canvas id="plBarChart"></canvas>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4">
                     <div class="card">
                        <div class="card-header">Expense Breakdown</div>
                        <div class="card-body">
                            <canvas id="expensePieChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>

        <?php endif; ?>
    </div>
</div>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.23/jspdf.plugin.autotable.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
        reportId: "PL-MIS-<?= date('Ymd-His') ?>",
        title: "MIS Report: Profit & Loss Summary"
    };

    const pdfTableStyles = {
        theme: 'grid',
        styles: { textColor: [0, 0, 0], lineColor: [0, 0, 0], lineWidth: 0.1, fontSize: 8 },
        headStyles: { fillColor: [240, 240, 240], textColor: [0, 0, 0], fontStyle: 'bold' },
        footStyles: { fillColor: [220, 220, 220], textColor: [0, 0, 0], fontStyle: 'bold' }
    };

    function getClonedTableForExport(tableId) {
        const originalTable = document.getElementById(tableId);
        if (!originalTable) return null;
        const clonedTable = originalTable.cloneNode(true);
        clonedTable.querySelectorAll('td, th').forEach(cell => {
            if (cell.innerHTML.includes('₹')) {
                cell.innerHTML = cell.innerHTML.replace(/\(₹/g, '(Rs. ').replace(/₹/g, 'Rs. ');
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
            
            addTableToPdf('Detailed Revenue (Sales Invoices)', 'detailed-sales-table');
            addTableToPdf('Detailed Cost of Goods Sold (per Invoice)', 'detailed-cogs-table');
            addTableToPdf('Detailed Expired Stock Loss', 'detailed-expired-table');
            addTableToPdf('P&L Summary Breakdown', 'pl-summary-table');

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
                []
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
            
            appendTableToSheet('Detailed Revenue (Sales Invoices)', 'detailed-sales-table');
            appendTableToSheet('Detailed Cost of Goods Sold (per Invoice)', 'detailed-cogs-table');
            appendTableToSheet('Detailed Expired Stock Loss', 'detailed-expired-table');
            appendTableToSheet('P&L Summary Breakdown', 'pl-summary-table');

            XLSX.utils.book_append_sheet(wb, ws, 'P&L Report');
            XLSX.writeFile(wb, 'mis-pl-summary.xlsx');
        });
    }

    <?php if ($show_report_content && !empty($summary)): ?>
    const chartData = {
        netRevenue: <?= $summary['net_revenue'] ?? 0 ?>,
        cogs: <?= $summary['total_cogs'] ?? 0 ?>,
        grossProfit: <?= $summary['gross_profit'] ?? 0 ?>,
        expiredLoss: <?= $summary['total_expired_loss'] ?? 0 ?>,
        netProfit: <?= $summary['net_profit'] ?? 0 ?>
    };

    const plBarCtx = document.getElementById('plBarChart').getContext('2d');
    new Chart(plBarCtx, {
        type: 'bar',
        data: {
            labels: ['Net Revenue', 'COGS', 'Gross Profit', 'Expired Loss', 'Net Profit'],
            datasets: [{
                label: 'Amount (₹)',
                data: [
                    chartData.netRevenue, 
                    chartData.cogs, 
                    chartData.grossProfit, 
                    chartData.expiredLoss,
                    chartData.netProfit
                ],
                backgroundColor: [
                    'rgba(54, 162, 235, 0.6)',
                    'rgba(255, 99, 132, 0.6)',
                    'rgba(75, 192, 192, 0.6)',
                    'rgba(255, 159, 64, 0.6)',
                    chartData.netProfit >= 0 ? 'rgba(40, 167, 69, 0.6)' : 'rgba(220, 53, 69, 0.6)'
                ],
                borderColor: [
                    'rgba(54, 162, 235, 1)',
                    'rgba(255, 99, 132, 1)',
                    'rgba(75, 192, 192, 1)',
                    'rgba(255, 159, 64, 1)',
                    chartData.netProfit >= 0 ? 'rgba(40, 167, 69, 1)' : 'rgba(220, 53, 69, 1)'
                ],
                borderWidth: 1
            }]
        },
        options: {
            scales: { y: { beginAtZero: true } },
            plugins: { legend: { display: false } }
        }
    });

    const expensePieCtx = document.getElementById('expensePieChart').getContext('2d');
    new Chart(expensePieCtx, {
        type: 'doughnut',
        data: {
            labels: ['Cost of Goods Sold', 'Loss from Expired Stock'],
            datasets: [{
                label: 'Expense Breakdown',
                data: [chartData.cogs, chartData.expiredLoss],
                backgroundColor: [
                    'rgba(255, 99, 132, 0.7)',
                    'rgba(255, 159, 64, 0.7)'
                ],
                borderColor: [
                    'rgba(255, 99, 132, 1)',
                    'rgba(255, 159, 64, 1)'
                ],
                borderWidth: 1
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: {
                    position: 'top',
                }
            }
        }
    });
    <?php endif; ?>
});
</script>
<?php include 'templates/_footer.php'; ?>