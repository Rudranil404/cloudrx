<?php
// /cloudrx/store_admin/dashboard.php
include 'templates/_header.php';

$store_id = $_SESSION['store_id'];

// --- FETCH BRANCHES & DETERMINE ACTIVE FILTER ---
$stmt_branches = $pdo->prepare("SELECT id, branch_name FROM branches WHERE store_id = ? AND is_active = 1 ORDER BY branch_name");
$stmt_branches->execute([$store_id]);
$all_branches = $stmt_branches->fetchAll(PDO::FETCH_ASSOC);

$filter_branch_id = $_GET['branch_id'] ?? '';
$is_admin = ($_SESSION['user_type'] === 'admin' || isset($_SESSION['super_admin_id']));

// If a non-admin user is logged in, force the filter to their assigned branch
if (!$is_admin && isset($_SESSION['branch_id'])) {
    $filter_branch_id = $_SESSION['branch_id'];
}

// Prepare SQL snippet for branch filtering
$branch_filter_sql = '';
$branch_params = [];
if (!empty($filter_branch_id)) {
    // We use a placeholder 't' for the table alias, which will be specified in each query
    $branch_filter_sql = ' AND t.branch_id = ? ';
    $branch_params[] = $filter_branch_id;
}


// --- DATA FETCHING WITH BRANCH FILTER APPLIED ---

// (Store-wide data like subscription expiry remains unchanged)
$stmt_expiry = $pdo->prepare("SELECT exp_date, warning_1_date, warning_2_date, last_warning_1_dismissed_at, last_warning_2_dismissed_at FROM stores WHERE id = ?");
$stmt_expiry->execute([$store_id]);
$expiry_info = $stmt_expiry->fetch(PDO::FETCH_ASSOC);
$exp_date_obj = new DateTime($expiry_info['exp_date']);
$today_obj = new DateTime();
$expiry_timestamp_js = $exp_date_obj->getTimestamp() * 1000;
$expiry_status_text = ($today_obj > $exp_date_obj) ? "Expired! Contact CloudRx to renew your subscription" : "Expires on: " . date('d M, Y', strtotime($expiry_info['exp_date']));


// --- PO Status Pie Chart ---
$po_sql = "
    SELECT t.status, COUNT(t.id) as count
    FROM purchase_orders AS t
    WHERE t.store_id = ? " . $branch_filter_sql . "
    GROUP BY t.status
";
$po_params = array_merge([$store_id], $branch_params);
$stmt_po = $pdo->prepare($po_sql);
$stmt_po->execute($po_params);
$po_data = $stmt_po->fetchAll(PDO::FETCH_KEY_PAIR);
$po_labels = json_encode(array_keys($po_data));
$po_values = json_encode(array_values($po_data));


// --- PE Trend Line Chart (Last 7 Days) ---
$pe_sql = "
    SELECT DATE(t.purchase_date) as date, SUM(t.total_amount) as total
    FROM purchase_entries AS t
    WHERE t.store_id = ? AND t.purchase_date >= CURDATE() - INTERVAL 6 DAY " . $branch_filter_sql . "
    GROUP BY DATE(t.purchase_date) ORDER BY date ASC
";
$pe_params = array_merge([$store_id], $branch_params);
$stmt_pe = $pdo->prepare($pe_sql);
$stmt_pe->execute($pe_params);
$pe_data_raw = $stmt_pe->fetchAll(PDO::FETCH_KEY_PAIR);
$pe_labels = [];
$pe_values_data = [];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $pe_labels[] = date('D, M j', strtotime($date));
    $pe_values_data[] = $pe_data_raw[$date] ?? 0;
}
$pe_labels_json = json_encode($pe_labels);
$pe_values_json = json_encode($pe_values_data);


// --- Stock Summary Cards ---
$stock_summary_sql = "
    SELECT SUM(t.quantity * t.cost_price) as total_value, COUNT(DISTINCT t.item_id) as unique_items
    FROM item_stock AS t WHERE t.store_id = ? " . $branch_filter_sql;
$stock_summary_params = array_merge([$store_id], $branch_params);
$stmt_initial_stock = $pdo->prepare($stock_summary_sql);
$stmt_initial_stock->execute($stock_summary_params);
$initial_stock_summary = $stmt_initial_stock->fetch(PDO::FETCH_ASSOC);


// --- Sales Trend Line Chart (Last 7 Days) ---
$sales_sql = "
    SELECT DATE(t.invoice_date) as date, SUM(t.grand_total) as total
    FROM sales_invoices AS t
    WHERE t.store_id = ? AND t.invoice_date >= CURDATE() - INTERVAL 6 DAY " . $branch_filter_sql . "
    GROUP BY DATE(t.invoice_date) ORDER BY date ASC
";
$sales_params = array_merge([$store_id], $branch_params);
$stmt_sales = $pdo->prepare($sales_sql);
$stmt_sales->execute($sales_params);
$sales_data_raw = $stmt_sales->fetchAll(PDO::FETCH_KEY_PAIR);
$sales_labels = [];
$sales_values = [];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $sales_labels[] = date('D, M j', strtotime($date));
    $sales_values[] = $sales_data_raw[$date] ?? 0;
}
$sales_labels_json = json_encode($sales_labels);
$sales_values_json = json_encode($sales_values);


// --- Expiry Status Doughnut Chart ---
$expiry_summary = ['Expired' => 0, 'Expiring Soon' => 0, 'Safe' => 0];
$base_expiry_sql = "SELECT SUM(t.quantity * t.cost_price) FROM item_stock AS t WHERE t.store_id = ? " . $branch_filter_sql;

$stmt_exp_expired = $pdo->prepare($base_expiry_sql . " AND t.expiry_date < CURDATE()");
$stmt_exp_expired->execute($stock_summary_params);
$expiry_summary['Expired'] = $stmt_exp_expired->fetchColumn() ?? 0;

$stmt_exp_soon = $pdo->prepare($base_expiry_sql . " AND t.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 90 DAY)");
$stmt_exp_soon->execute($stock_summary_params);
$expiry_summary['Expiring Soon'] = $stmt_exp_soon->fetchColumn() ?? 0;

$stmt_exp_safe = $pdo->prepare($base_expiry_sql . " AND t.expiry_date > DATE_ADD(CURDATE(), INTERVAL 90 DAY)");
$stmt_exp_safe->execute($stock_summary_params);
$expiry_summary['Safe'] = $stmt_exp_safe->fetchColumn() ?? 0;

$expiry_labels = json_encode(array_keys($expiry_summary));
$expiry_values = json_encode(array_values($expiry_summary));


// --- Mini List of Expired Items ---
$expired_items_sql = "
    SELECT i.item_name, t.batch_no, t.expiry_date
    FROM item_stock AS t
    JOIN items i ON t.item_id = i.id
    WHERE t.store_id = ? AND t.expiry_date < CURDATE() AND t.quantity > 0 " . $branch_filter_sql . "
    ORDER BY t.expiry_date ASC
    LIMIT 5
";
$stmt_expired_items = $pdo->prepare($expired_items_sql);
$stmt_expired_items->execute($stock_summary_params);
$expired_items_list = $stmt_expired_items->fetchAll(PDO::FETCH_ASSOC);

// --- Top 5 Categories by Item Count Bar Chart ---
$cat_sql = "
    SELECT ic.category_name, COUNT(DISTINCT i.id) as item_count
    FROM item_stock AS t
    JOIN items i ON t.item_id = i.id
    LEFT JOIN item_categories ic ON i.category_id = ic.id
    WHERE t.store_id = ? AND t.quantity > 0 " . $branch_filter_sql . "
    GROUP BY i.category_id, ic.category_name
    ORDER BY item_count DESC
    LIMIT 5
";
$cat_params = array_merge([$store_id], $branch_params);
$stmt_cat = $pdo->prepare($cat_sql);
$stmt_cat->execute($cat_params);
$category_data = $stmt_cat->fetchAll(PDO::FETCH_KEY_PAIR);
$cat_labels = json_encode(array_keys($category_data));
$cat_values = json_encode(array_values($category_data));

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
<?php endif; ?>

<style>
    :root {
        --primary-color: #007bff;
        --secondary-color: #6c757d;
        --success-color: #198754;
        --info-color: #0d6efd;
        --warning-color: #ffc107;
        --danger-color: #dc3545;
        --dark-text: #212529;
        --light-text: #f8f9fa;
        --card-bg: #fff;
        --border-color: #e9ecef;
        --font-family: 'Poppins', sans-serif;
    }
    body { font-family: var(--font-family); }
    .card {
        border: none;
        border-radius: 12px;
        box-shadow: 0 4px 10px rgba(0, 0, 0, 0.05);
        transition: transform 0.2s ease-in-out, box-shadow 0.2s ease-in-out;
    }
    .card:hover {
        transform: translateY(-5px);
        box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
    }
    .card-header {
        background-color: var(--primary-blue);
        color: white;
        border-bottom: 1px solid var(--border-color);
        padding: 1rem 1.5rem;
        font-weight: 600;
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
    .jumbotron {
        background-color: #f8f9fa;
        border-radius: 12px;
        padding: 2rem;
        margin-bottom: 2rem;
    }
    .countdown-container { display: flex; justify-content: center; align-items: flex-end; font-family: var(--font-family); color: var(--light-text); width: 100%; margin-bottom: 1rem; flex-wrap: nowrap; }
    .countdown-item { text-align: center; margin: 0 5px; flex-grow: 0; flex-shrink: 0; min-width: 80px; }
    .countdown-digit-group { display: flex; justify-content: center; background-color: var(--light-text); border-radius: 8px; padding: 5px; box-shadow: inset 0 1px 3px rgba(0, 0, 0, 0.1); overflow: hidden; }
    .countdown-digit { font-size: 3rem; line-height: 1; color: #cc00ffff; font-weight: bolder; text-align: center; }
    .countdown-item label { display: block; margin-top: 5px; font-size: 0.8em; font-weight: bold; color: rgba(255, 255, 255, 0.7); text-transform: uppercase; }
    .countdown-separator { font-size: 3rem; font-weight: bold; color: var(--light-text); padding-bottom: 15px; margin: 0 2px; }
    @media (max-width: 768px) {
        .countdown-item { min-width: 65px; margin: 0 3px; }
        .countdown-digit, .countdown-separator { font-size: 2rem; }
    }
</style>

<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-body">
                 <form class="d-flex" onsubmit="return false;">
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-search"></i></span>
                        <input id="globalSearchInput" class="form-control form-control-lg" type="search" placeholder="Search for Items, Dealers, Categories, and more..." aria-label="Search">
                    </div>
                </form>
            </div>
            <div id="searchResultsContainer" class="list-group list-group-flush" style="display: none;"></div>
        </div>
    </div>
</div>

<div id="dashboard-content">
    <?php if (has_permission('view_dashboard')) : ?>
    <div class="jumbotron">
        <div class="container-fluid py-3">
            <h1 class="display-6 fw-bold">Welcome, <?= htmlspecialchars($store['store_name']) ?>!</h1>
            <p class="col-md-8 fs-5">Here is a statistical overview of your store's operations.</p>
            <div class="d-flex flex-wrap gap-2 mb-4 action-buttons">
                <?php if (has_permission('create_sales_invoice')): ?><a href="new_sales.php" class="btn btn-primary d-flex align-items-center"><i class="fas fa-plus-circle me-2"></i> New Sales</a><?php endif; ?>
                <?php if (has_permission('create_purchase_order')): ?><a href="purchase_order.php" class="btn btn-secondary d-flex align-items-center"><i class="fas fa-truck-loading me-2"></i> New PO</a><?php endif; ?>
                <?php if (has_permission('create_purchase_entry')): ?><a href="purchase_entry.php" class="btn btn-info d-flex align-items-center"><i class="fas fa-dolly me-2"></i> Purchase Entry</a><?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <div class="card mb-4">
        <div class="card-body">
            <form action="dashboard.php" method="GET" class="row g-3 align-items-center">
                <div class="col-md-4">
                    <label for="branch_id" class="form-label fw-bold">📊 Filter Dashboard by Branch</label>
                    <select id="branch_id" name="branch_id" class="form-select" onchange="this.form.submit()" <?= !$is_admin ? 'disabled' : '' ?>>
                        <option value="">All Branches</option>
                        <?php foreach ($all_branches as $branch): ?>
                            <option value="<?= $branch['id'] ?>" <?= ($filter_branch_id == $branch['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($branch['branch_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!$is_admin && isset($_SESSION['branch_name'])): ?>
                        <small class="text-muted">Showing data for your assigned branch: <?= htmlspecialchars($_SESSION['branch_name']) ?></small>
                    <?php endif; ?>
                </div>
                 <div class="col-md-2">
                    <a href="dashboard.php" class="btn btn-secondary mt-4 w-100">Reset Filter</a>
                </div>
            </form>
        </div>
    </div>

    <div class="row">
        <?php if (has_permission('view_dashboard_stock_stats')) : ?>
        <div class="col-lg-6 mb-4">
            <div class="card h-100">
                <div class="card-header"><i class="fas fa-boxes me-2"></i> Stock Summary</div>
                <div class="card-body row text-center">
                    <div class="col-6">
                        <h5 class="card-title">Total Stock Value</h5>
                        <p class="card-text fs-4 fw-bold text-primary">₹<?= number_format($initial_stock_summary['total_value'] ?? 0, 2) ?></p>
                    </div>
                    <div class="col-6">
                        <h5 class="card-title">Unique Items in Stock</h5>
                        <p class="card-text fs-4 fw-bold text-primary"><?= $initial_stock_summary['unique_items'] ?? 0 ?></p>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    
        <?php if (has_permission('view_dashboard_purchase_stats')) : ?>
        <div class="col-lg-6 mb-4">
            <div class="card h-100">
                <div class="card-header"><i class="fas fa-chart-pie me-2"></i> Purchase Order Status</div>
                <div class="card-body d-flex justify-content-center align-items-center" id="poStatusChartContainer">
                    <canvas id="poStatusChart" style="max-height: 200px;"></canvas>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
    
    <div class="row">
        <?php if (has_permission('view_sales_mis')): ?>
        <div class="col-12 col-md-6 mb-4">
            <div class="card h-100">
                <div class="card-header"><i class="fas fa-chart-line me-2"></i> Sales Trend (Last 7 Days)</div>
                <div class="card-body" id="salesTrendChartContainer">
                    <canvas id="salesTrendChart"></canvas>
                </div>
            </div>
        </div>
        <?php endif; ?>
        <?php if (has_permission('view_stock_report') && !empty($expired_items_list)): ?>
        <div class="col-lg-6 mb-4">
            <div class="card h-100 border-danger">
                <div class="card-header bg-danger text-white">
                    <h5 class="mb-0"><i class="fas fa-exclamation-triangle me-2"></i>Recently Expired Stock</h5>
                    <a href="notebook.php" class="btn btn-sm btn-light">View All</a>
                </div>
                <div class="card-body p-0">
                    <ul class="list-group list-group-flush">
                        <?php foreach ($expired_items_list as $item): ?>
                        <li class="list-group-item d-flex justify-content-between align-items-start">
                            <div class="ms-2 me-auto">
                                <div class="fw-bold"><?= htmlspecialchars($item['item_name']) ?></div>
                                <small>Batch: <?= htmlspecialchars($item['batch_no']) ?></small>
                            </div>
                            <span class="badge bg-danger rounded-pill">
                                Exp. <?= date('d/y', strtotime($item['expiry_date'])) ?>
                            </span>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
    
    <div class="row">
        <?php if (has_permission('view_dashboard_purchase_stats')) : ?>
        <div class="col-12 col-md-6 mb-4">
            <div class="card h-100">
                <div class="card-header"><i class="fas fa-chart-area me-2"></i> Purchase Entry Trend (Last 7 Days)</div>
                <div class="card-body" id="peTrendChartContainer">
                    <canvas id="peTrendChart"></canvas>
                </div>
            </div>
        </div>
        <?php endif; ?>
        <?php if (has_permission('view_dashboard_stock_stats')) : ?>
        <div class="col-lg-6 mb-4">
            <div class="card h-100">
                <div class="card-header"><i class="fas fa-list me-2"></i> Top 5 Categories by Stock</div>
                <div class="card-body" id="stockCategoryChartContainer">
                    <canvas id="stockCategoryChart"></canvas>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <div class="row">
        <div class="col-md-6 mb-4">
            <div class="card text-white bg-primary h-100">
                <div class="card-body d-flex flex-column align-items-center justify-content-center">
                    <h5 class="card-title text-white"><i class="fas fa-calendar-alt me-2"></i>Subscription Expiry</h5>
                    <?php if ($today_obj > $exp_date_obj) : ?>
                        <p class="card-text fs-4"><?= $expiry_status_text ?></p>
                    <?php else : ?>
                        <div class="countdown-container" id="subscriptionCountdown">
                           <!-- JS will populate this -->
                        </div>
                        <small><?= $expiry_status_text ?></small>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    
        <?php if (has_permission('view_dashboard_stock_stats')) : ?>
        <div class="col-md-6 mb-4">
            <div class="card h-100">
                <div class="card-header"><i class="fas fa-chart-pie me-2"></i> Stock Value by Expiry Status</div>
                <div class="card-body d-flex justify-content-center align-items-center" id="expiryStatusChartContainer">
                    <canvas id="expiryStatusChart" style="max-height: 200px;"></canvas>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Countdown Logic
    const expiryTimestamp = <?= $expiry_timestamp_js ?>;
    const countdownContainer = document.getElementById('subscriptionCountdown');
    if (countdownContainer) {
        const updateCountdown = () => {
            const distance = expiryTimestamp - new Date().getTime();
            if (distance < 0) {
                countdownContainer.innerHTML = '<p class="card-text fs-4 text-white">Expired!</p>';
                clearInterval(countdownInterval);
                return;
            }
            const days = Math.floor(distance / (1000 * 60 * 60 * 24));
            const hours = Math.floor((distance % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
            const minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
            const seconds = Math.floor((distance % (1000 * 60)) / 1000);
            
            countdownContainer.innerHTML = `
                <div class="countdown-item"><div class="countdown-digit-group"><span class="countdown-digit">${String(days).padStart(2, '0')}</span></div><label>Days</label></div>
                <div class="countdown-separator">:</div>
                <div class="countdown-item"><div class="countdown-digit-group"><span class="countdown-digit">${String(hours).padStart(2, '0')}</span></div><label>Hours</label></div>
                <div class="countdown-separator">:</div>
                <div class="countdown-item"><div class="countdown-digit-group"><span class="countdown-digit">${String(minutes).padStart(2, '0')}</span></div><label>Minutes</label></div>
                <div class="countdown-separator">:</div>
                <div class="countdown-item"><div class="countdown-digit-group"><span class="countdown-digit">${String(seconds).padStart(2, '0')}</span></div><label>Seconds</label></div>
            `;
        };
        updateCountdown();
        const countdownInterval = setInterval(updateCountdown, 1000);
    }
    

    // --- Chart Rendering ---

    // PO Status Chart
    const poValues = <?= $po_values ?>;
    if (Object.keys(poValues).length > 0) {
        new Chart(document.getElementById('poStatusChart'), {
            type: 'pie', data: { labels: <?= $po_labels ?>, datasets: [{ data: Object.values(poValues), backgroundColor: ['#ffc107', '#198754', '#dc3545'] }] }, options: { responsive: true, maintainAspectRatio: false }
        });
    } else {
        document.getElementById('poStatusChartContainer').innerHTML = '<p class="text-muted text-center">No Purchase Order data found for this selection.</p>';
    }
    
    // Sales Trend Chart
    const salesValues = <?= $sales_values_json ?>;
    if (salesValues.some(v => v > 0)) {
         new Chart(document.getElementById('salesTrendChart'), {
            type: 'line', data: { labels: <?= $sales_labels_json ?>, datasets: [{ label: 'Sales (₹)', data: salesValues, borderColor: '#198754', backgroundColor: 'rgba(25, 135, 84, 0.2)', fill: true, tension: 0.3 }] }, options: { responsive: true }
        });
    } else {
         document.getElementById('salesTrendChartContainer').innerHTML = '<p class="text-muted text-center">No Sales data found for this selection.</p>';
    }

    // PE Trend Chart
    const peValues = <?= $pe_values_json ?>;
    if (peValues.some(v => v > 0)) {
         new Chart(document.getElementById('peTrendChart'), {
            type: 'line', data: { labels: <?= $pe_labels_json ?>, datasets: [{ label: 'Purchase (₹)', data: peValues, borderColor: '#0d6efd', backgroundColor: 'rgba(13, 110, 253, 0.2)', fill: true, tension: 0.3 }] }, options: { responsive: true }
        });
    } else {
         document.getElementById('peTrendChartContainer').innerHTML = '<p class="text-muted text-center">No Purchase data found for this selection.</p>';
    }

    // Stock by Category Chart
    const catValues = <?= $cat_values ?>;
    if (Object.keys(catValues).length > 0) {
        new Chart(document.getElementById('stockCategoryChart'), {
            type: 'bar',
            data: { labels: <?= $cat_labels ?>, datasets: [{ label: 'Number of Items', data: Object.values(catValues), backgroundColor: 'rgba(232, 62, 140, 0.6)', borderColor: 'rgba(232, 62, 140, 1)', borderWidth: 1 }] },
            options: { indexAxis: 'y', responsive: true, scales: { x: { beginAtZero: true } } }
        });
    } else {
        document.getElementById('stockCategoryChartContainer').innerHTML = '<p class="text-muted text-center">No category data found for this selection.</p>';
    }

    // Expiry Status Chart
    const expiryValues = Object.values(<?= $expiry_values ?>);
    if (expiryValues.some(v => v > 0)) {
        new Chart(document.getElementById('expiryStatusChart'), {
            type: 'doughnut', data: { labels: <?= $expiry_labels ?>, datasets: [{ data: expiryValues, backgroundColor: ['#dc3545', '#ffc107', '#198754'] }] }, options: { responsive: true, maintainAspectRatio: false }
        });
    } else {
        document.getElementById('expiryStatusChartContainer').innerHTML = '<p class="text-muted text-center">No stock expiry data found for this selection.</p>';
    }
});
</script>

<?php include 'templates/_footer.php'; ?>

