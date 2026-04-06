<?php
// /cloudrx/store_admin/reports.php
include 'templates/_header.php';

// Check if the user has permission to view ANY report to access this page.
$can_view_any_report = has_permission('view_stock_report') ||
                       has_permission('view_expiry_report') ||
                       has_permission('view_po_mis') ||
                       has_permission('view_pe_mis') ||
                       has_permission('view_sales_mis') ||
                       has_permission('view_pl_mis') ||
                       has_permission('view_gst_mis');

if (!$can_view_any_report) {
    echo "<div class='alert alert-danger'><strong>Access Denied:</strong> You do not have permission to view any reports.</div>";
    include 'templates/_footer.php';
    exit();
}
?>

<div class="container mt-4">
    <div class="text-center mb-4">
        <h1 class="display-5">Reports Center</h1>
        <p class="lead text-muted">Quickly access key reports to gain insights into your store's performance.</p>
    </div>

    <div class="row g-4">
        <?php if (has_permission('view_stock_report')): ?>
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body text-center d-flex flex-column">
                    <i class="fas fa-boxes fa-4x text-primary mb-3"></i>
                    <h5 class="card-title">Detailed Stock Report</h5>
                    <p class="card-text text-muted flex-grow-1">View a detailed, batch-wise list of all items currently in stock.</p>
                    <a href="stock.php" class="btn btn-primary mt-auto">View Report</a>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php if (has_permission('view_stock_report')): ?>
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body text-center d-flex flex-column">
                    <i class="fas fa-book fa-4x text-info mb-3"></i>
                    <h5 class="card-title">Stock Alerts Notebook</h5>
                    <p class="card-text text-muted flex-grow-1">A quick view of all out-of-stock and expired items to manage them effectively.</p>
                    <a href="notebook.php" class="btn btn-info mt-auto">View Alerts</a>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php if (has_permission('view_expiry_report')): ?>
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body text-center d-flex flex-column">
                    <i class="fas fa-calendar-times fa-4x text-danger mb-3"></i>
                    <h5 class="card-title">Expiry Report</h5>
                    <p class="card-text text-muted flex-grow-1">Generate reports for items that are expired or nearing their expiry date.</p>
                    <a href="expiry.php" class="btn btn-danger mt-auto">View Report</a>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php if (has_permission('view_sales_mis')): ?>
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body text-center d-flex flex-column">
                    <i class="fas fa-chart-line fa-4x text-success mb-3"></i>
                    <h5 class="card-title">Sales MIS Report</h5>
                    <p class="card-text text-muted flex-grow-1">An overview of your sales performance with key metrics and filtering options.</p>
                    <a href="missales_summary.php" class="btn btn-success mt-auto">View Report</a>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <?php if (has_permission('view_po_mis')): ?>
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body text-center d-flex flex-column">
                    <i class="fas fa-file-invoice fa-4x text-warning mb-3"></i>
                    <h5 class="card-title">PO MIS Report</h5>
                    <p class="card-text text-muted flex-grow-1">A summary of all your purchase orders, their status, and total value.</p>
                    <a href="mispo_summary.php" class="btn btn-warning mt-auto">View Report</a>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php if (has_permission('view_pe_mis')): ?>
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body text-center d-flex flex-column">
                    <i class="fas fa-receipt fa-4x text-secondary mb-3"></i>
                    <h5 class="card-title">PE MIS Report</h5>
                    <p class="card-text text-muted flex-grow-1">A summary of all your purchase entries and the total value of received goods.</p>
                    <a href="mispe_summary.php" class="btn btn-secondary mt-auto">View Report</a>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php if (has_permission('view_pl_mis')): ?>
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body text-center d-flex flex-column">
                    <i class="fas fa-hand-holding-usd fa-4x text-success mb-3"></i>
                    <h5 class="card-title">Profit & Loss Report</h5>
                    <p class="card-text text-muted flex-grow-1">A detailed report on your store's profitability over a selected period.</p>
                    <a href="mispl_summary.php" class="btn btn-primary mt-auto">View Report</a>
                </div>
            </div>
        </div>
        <?php endif; ?>
         <?php if (has_permission('view_gst_mis')): ?>
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body text-center d-flex flex-column">
                    <i class="fas fa-file-invoice-dollar fa-4x text-info mb-3"></i>
                    <h5 class="card-title">GST Report</h5>
                    <p class="card-text text-muted flex-grow-1">Summarize total GST collected on sales and paid on purchases.</p>
                    <a href="mis_gst_summary.php" class="btn btn-info mt-auto">View Report</a>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php include 'templates/_footer.php'; ?>