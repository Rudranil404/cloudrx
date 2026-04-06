<?php 
include '_header.php'; 

// --- General Setup ---
$records_per_page = 10;
$active_tab = $_GET['active_tab'] ?? 'transactions';

// --- Transaction Report Logic ---
$show_trans_report = isset($_GET['filter_transactions']);
$transactions = [];
$transaction_graph_data = [];
if ($show_trans_report) {
    // Base Query Setup
    $trans_sql_base = "FROM sales_invoices si JOIN stores s ON si.store_id = s.id";
    $trans_conditions = [];
    $trans_params = [];

    if (!empty($_GET['store_id'])) {
        $trans_conditions[] = "si.store_id = ?";
        $trans_params[] = $_GET['store_id'];
    }
    if (!empty($_GET['start_date'])) {
        $trans_conditions[] = "si.invoice_date >= ?";
        $trans_params[] = $_GET['start_date'] . ' 00:00:00';
    }
    if (!empty($_GET['end_date'])) {
        $trans_conditions[] = "si.invoice_date <= ?";
        $trans_params[] = $_GET['end_date'] . ' 23:59:59';
    }
    $trans_sql_where = !empty($trans_conditions) ? " WHERE " . implode(' AND ', $trans_conditions) : "";

    // Data for Graphs (unpaginated)
    $top_stores_stmt = $pdo->prepare("SELECT s.store_name, SUM(si.grand_total) as total_revenue " . $trans_sql_base . $trans_sql_where . " GROUP BY s.id ORDER BY total_revenue DESC LIMIT 5");
    $top_stores_stmt->execute($trans_params);
    $transaction_graph_data['top_stores'] = $top_stores_stmt->fetchAll(PDO::FETCH_ASSOC);

    $daily_revenue_stmt = $pdo->prepare("SELECT DATE(si.invoice_date) as sale_date, SUM(si.grand_total) as daily_revenue " . $trans_sql_base . $trans_sql_where . " GROUP BY sale_date ORDER BY sale_date ASC");
    $daily_revenue_stmt->execute($trans_params);
    $transaction_graph_data['daily_revenue'] = $daily_revenue_stmt->fetchAll(PDO::FETCH_ASSOC);

    // Data for Table (paginated)
    $current_page_trans = isset($_GET['page_trans']) ? (int)$_GET['page_trans'] : 1;
    $offset_trans = ($current_page_trans - 1) * $records_per_page;
    $total_records_stmt = $pdo->prepare("SELECT COUNT(si.id) " . $trans_sql_base . $trans_sql_where);
    $total_records_stmt->execute($trans_params);
    $total_records_trans = $total_records_stmt->fetchColumn();
    $total_pages_trans = ceil($total_records_trans / $records_per_page);

    $trans_stmt = $pdo->prepare("SELECT s.store_name, si.grand_total, si.invoice_date " . $trans_sql_base . $trans_sql_where . " ORDER BY si.invoice_date DESC LIMIT " . (int)$records_per_page . " OFFSET " . (int)$offset_trans);
    $trans_stmt->execute($trans_params);
    $transactions = $trans_stmt->fetchAll(PDO::FETCH_ASSOC);
}


// --- Login History Report Logic ---
$show_login_report = isset($_GET['filter_logins']);
$logins = [];
$login_graph_data = [];
$login_report_mode = 'all_stores'; // Default mode

// Determine report mode based on filter
if ($show_login_report && !empty($_GET['login_store_id'])) {
    $login_report_mode = 'single_store';
    $login_store_id = $_GET['login_store_id'];

    // Data for Graphs (Single Store)
    $top_users_stmt = $pdo->prepare("SELECT su.full_name, COUNT(lh.id) as login_count FROM login_history lh JOIN store_users su ON lh.user_id = su.id WHERE lh.store_id = ? GROUP BY lh.user_id ORDER BY login_count DESC LIMIT 5");
    $top_users_stmt->execute([$login_store_id]);
    $login_graph_data['top_users'] = $top_users_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $logins_by_day_stmt = $pdo->prepare("SELECT DAYNAME(login_time) as day_name, COUNT(*) as login_count FROM login_history WHERE store_id = ? GROUP BY day_name ORDER BY FIELD(day_name, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday')");
    $logins_by_day_stmt->execute([$login_store_id]);
    $login_graph_data['by_day'] = $logins_by_day_stmt->fetchAll(PDO::FETCH_ASSOC);

    // Data for Table (Single Store)
    $login_sql_base = "FROM login_history lh JOIN stores s ON lh.store_id = s.id LEFT JOIN store_users su ON lh.user_id = su.id WHERE lh.store_id = ?";
    $login_params = [$login_store_id];

} elseif ($show_login_report) { // All Stores Mode
    $login_report_mode = 'all_stores';

    // Data for Graphs (All Stores)
    $top_clinics_stmt = $pdo->prepare("SELECT s.store_name, COUNT(lh.id) as login_count FROM login_history lh JOIN stores s ON lh.store_id = s.id GROUP BY lh.store_id ORDER BY login_count DESC LIMIT 5");
    $top_clinics_stmt->execute();
    $login_graph_data['top_clinics'] = $top_clinics_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $logins_by_date_stmt = $pdo->prepare("SELECT DATE(login_time) as login_date, COUNT(id) as login_count FROM login_history WHERE login_time >= CURDATE() - INTERVAL 30 DAY GROUP BY login_date ORDER BY login_date ASC");
    $logins_by_date_stmt->execute();
    $login_graph_data['by_date'] = $logins_by_date_stmt->fetchAll(PDO::FETCH_ASSOC);

    // Data for Table (All Stores)
    $login_sql_base = "FROM login_history lh JOIN stores s ON lh.store_id = s.id LEFT JOIN store_users su ON lh.user_id = su.id";
    $login_params = [];
}

if ($show_login_report) {
    // Paginated Table Logic (works for both single and all stores)
    $current_page_logins = isset($_GET['page_logins']) ? (int)$_GET['page_logins'] : 1;
    $offset_logins = ($current_page_logins - 1) * $records_per_page;

    $total_logins_stmt = $pdo->prepare("SELECT COUNT(lh.id) " . $login_sql_base);
    $total_logins_stmt->execute($login_params);
    $total_records_logins = $total_logins_stmt->fetchColumn();
    $total_pages_logins = ceil($total_records_logins / $records_per_page);

    $login_stmt = $pdo->prepare("SELECT s.store_name, COALESCE(su.full_name, 'N/A') as user_name, lh.login_time, lh.ip_address, lh.location " . $login_sql_base . " ORDER BY lh.login_time DESC LIMIT " . (int)$records_per_page . " OFFSET " . (int)$offset_logins);
    $login_stmt->execute($login_params);
    $logins = $login_stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>

<h1 class="mb-4">MIS Reports</h1>

<?php
if (isset($_SESSION['message'])) {
    echo '<div class="alert alert-' . $_SESSION['msg_type'] . ' alert-dismissible fade show" role="alert">' . $_SESSION['message'] . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
    unset($_SESSION['message'], $_SESSION['msg_type']);
}
?>

<ul class="nav nav-tabs" id="misTab" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link <?= $active_tab == 'transactions' ? 'active' : '' ?>" id="transactions-tab" data-bs-toggle="tab" data-bs-target="#transactions-pane" type="button" role="tab">Transaction Report</button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link <?= $active_tab == 'logins' ? 'active' : '' ?>" id="logins-tab" data-bs-toggle="tab" data-bs-target="#logins-pane" type="button" role="tab">Login History</button>
    </li>
</ul>

<div class="tab-content card" id="misTabContent">
    <div class="tab-pane fade <?= $active_tab == 'transactions' ? 'show active' : '' ?>" id="transactions-pane" role="tabpanel">
        <div class="card-body">
            <h5 class="card-title">Filter Transactions</h5>
            <form method="GET" action="" class="mb-4">
                <input type="hidden" name="active_tab" value="transactions">
                <div class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label for="store_id_trans" class="form-label">Store</label>
                        <select id="store_id_trans" name="store_id" class="form-select">
                            <option value="">All Stores</option>
                            <?php
                            $stmt = $pdo->query("SELECT id, store_name FROM stores ORDER BY store_name");
                            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                                $selected = (isset($_GET['store_id']) && $_GET['store_id'] == $row['id']) ? 'selected' : '';
                                echo "<option value='{$row['id']}' {$selected}>" . htmlspecialchars($row['store_name']) . "</option>";
                            }
                            ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="start_date" class="form-label">Start Date</label>
                        <input type="date" id="start_date" name="start_date" class="form-control" value="<?= htmlspecialchars($_GET['start_date'] ?? '') ?>">
                    </div>
                    <div class="col-md-3">
                        <label for="end_date" class="form-label">End Date</label>
                        <input type="date" id="end_date" name="end_date" class="form-control" value="<?= htmlspecialchars($_GET['end_date'] ?? '') ?>">
                    </div>
                    <div class="col-md-3">
                        <button type="submit" name="filter_transactions" class="btn btn-primary w-100">Apply Filter & View</button>
                    </div>
                </div>
            </form>

            <?php if ($show_trans_report && !empty($transactions)): ?>
            <hr>
            <div class="row mb-4">
                <div class="col-lg-6 mb-4 mb-lg-0">
                    <h6>Top 5 Stores by Revenue</h6>
                    <canvas id="topStoresChart"></canvas>
                </div>
                <div class="col-lg-6">
                    <h6>Daily Revenue</h6>
                    <canvas id="dailyRevenueChart"></canvas>
                </div>
            </div>
            <hr>
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="mb-0">Transaction Details</h5>
                <a href="_actions.php?action=export_transactions&<?= http_build_query($_GET) ?>" class="btn btn-sm btn-success">Export to Excel</a>
            </div>
            <table class="table table-bordered table-striped">
                <thead class="table-dark"><tr><th>Store Name</th><th>Amount</th><th>Date</th></tr></thead>
                <tbody>
                    <?php foreach ($transactions as $row): ?>
                        <tr>
                            <td><?= htmlspecialchars($row['store_name']) ?></td>
                            <td>₹<?= number_format($row['grand_total'], 2) ?></td>
                            <td><?= date('d-M-Y H:i', strtotime($row['invoice_date'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php if ($total_pages_trans > 1): ?>
            <nav><ul class="pagination justify-content-center">
                <?php for ($i = 1; $i <= $total_pages_trans; $i++): ?>
                    <li class="page-item <?= ($i == $current_page_trans) ? 'active' : '' ?>"><a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page_trans' => $i])) ?>"><?= $i ?></a></li>
                <?php endfor; ?>
            </ul></nav>
            <?php endif; ?>
            <?php elseif($show_trans_report): ?>
                 <div class="text-center p-4">No transactions found for the selected filters.</div>
            <?php else: ?>
                <div class="text-center p-4">Please apply filters to view reports.</div>
            <?php endif; ?>
        </div>
    </div>

    <div class="tab-pane fade <?= $active_tab == 'logins' ? 'show active' : '' ?>" id="logins-pane" role="tabpanel">
        <div class="card-body">
            <h5 class="card-title">Filter Login History</h5>
            <form method="GET" action="mis_reports.php" class="mb-3">
                <input type="hidden" name="active_tab" value="logins">
                <div class="row g-3 align-items-end">
                    <div class="col-md-5">
                        <label for="login_store_search" class="form-label">Search by Store Name (Optional)</label>
                        <input type="text" id="login_store_search" name="login_store_search" class="form-control" placeholder="Leave empty for system-wide view" value="<?= htmlspecialchars($_GET['login_store_search'] ?? '') ?>">
                        <input type="hidden" id="login_store_id" name="login_store_id" value="<?= htmlspecialchars($_GET['login_store_id'] ?? '') ?>">
                    </div>
                    <div class="col-md-2">
                        <button type="submit" name="filter_logins" class="btn btn-primary w-100">Apply Filter & View</button>
                    </div>
                    <div class="col-md-2">
                        <a href="mis_reports.php?active_tab=logins" class="btn btn-secondary w-100">Reset</a>
                    </div>
                </div>
            </form>

            <?php if ($show_login_report && !empty($logins)): ?>
            <hr>
            <div class="row mb-4">
                <?php if ($login_report_mode === 'single_store'): ?>
                    <div class="col-lg-6 mb-4 mb-lg-0">
                        <h6>Top 5 Users by Login Count</h6>
                        <canvas id="topUsersChart"></canvas>
                    </div>
                    <div class="col-lg-6">
                        <h6>Logins by Day of the Week</h6>
                        <canvas id="loginsByDayChart"></canvas>
                    </div>
                <?php else: // all_stores mode ?>
                    <div class="col-lg-6 mb-4 mb-lg-0">
                        <h6>Top 5 Clinics by Login Count</h6>
                        <canvas id="topClinicsChart"></canvas>
                    </div>
                    <div class="col-lg-6">
                        <h6>System Logins (Last 30 Days)</h6>
                        <canvas id="loginsByDateChart"></canvas>
                    </div>
                <?php endif; ?>
            </div>
            <hr>
            <h5 class="mb-3">Login Details</h5>
            <table class="table table-bordered table-striped">
                <thead class="table-dark"><tr><th>Store Name</th><th>User Name</th><th>Login Time</th><th>IP Address</th><th>Location (Approx.)</th></tr></thead>
                <tbody>
                    <?php foreach ($logins as $row): ?>
                        <tr>
                            <td><?= htmlspecialchars($row['store_name']) ?></td>
                            <td><?= htmlspecialchars($row['user_name']) ?></td>
                            <td><?= htmlspecialchars($row['login_time']) ?></td>
                            <td><?= htmlspecialchars($row['ip_address']) ?></td>
                            <td><?= htmlspecialchars($row['location'] ?: 'N/A') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
             <?php if ($total_pages_logins > 1): ?>
            <nav><ul class="pagination justify-content-center">
                <?php for ($i = 1; $i <= $total_pages_logins; $i++): ?>
                    <li class="page-item <?= ($i == $current_page_logins) ? 'active' : '' ?>"><a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page_logins' => $i])) ?>"><?= $i ?></a></li>
                <?php endfor; ?>
            </ul></nav>
            <?php endif; ?>
            <?php elseif($show_login_report): ?>
                 <div class="text-center p-4">No login history found for the selected store.</div>
            <?php else: ?>
                <div class="text-center p-4">Please search for a store or leave the filter empty for a system-wide view.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include '_footer.php'; ?>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://code.jquery.com/ui/1.13.2/jquery-ui.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<link rel="stylesheet" href="https://code.jquery.com/ui/1.13.2/themes/base/jquery-ui.css">

<script>
$(function() {
    const currencyLocale = 'en-IN';
    const currencySymbol = '₹';

    // --- Autocomplete for Login History ---
    $("#login_store_search").autocomplete({
        source: "ajax_search_stores.php",
        minLength: 2,
        select: function(event, ui) {
            $("#login_store_id").val(ui.item.id);
            $("#login_store_search").val(ui.item.value);
            return false;
        }
    }).on('input', function(){
        if ($(this).val() === '') {
            $("#login_store_id").val('');
        }
    });

    // --- Transaction Report Charts ---
    <?php if ($show_trans_report && !empty($transactions)): ?>
        new Chart(document.getElementById('topStoresChart').getContext('2d'), {
            type: 'bar',
            data: {
                labels: <?= json_encode(array_column($transaction_graph_data['top_stores'], 'store_name')) ?>,
                datasets: [{ label: 'Total Revenue', data: <?= json_encode(array_column($transaction_graph_data['top_stores'], 'total_revenue')) ?>, backgroundColor: 'rgba(54, 162, 235, 0.7)' }]
            },
            options: { scales: { y: { beginAtZero: true, ticks: { callback: value => currencySymbol + value.toLocaleString(currencyLocale) } } } }
        });
        new Chart(document.getElementById('dailyRevenueChart').getContext('2d'), {
            type: 'line',
            data: {
                labels: <?= json_encode(array_column($transaction_graph_data['daily_revenue'], 'sale_date')) ?>,
                datasets: [{ label: 'Daily Revenue', data: <?= json_encode(array_column($transaction_graph_data['daily_revenue'], 'daily_revenue')) ?>, borderColor: 'rgba(75, 192, 192, 1)', tension: 0.1, fill: false }]
            },
            options: { scales: { y: { beginAtZero: true, ticks: { callback: value => currencySymbol + value.toLocaleString(currencyLocale) } } } }
        });
    <?php endif; ?>

    // --- Login History Charts ---
    <?php if ($show_login_report && !empty($logins)): ?>
        <?php if ($login_report_mode === 'single_store'): ?>
            new Chart(document.getElementById('topUsersChart').getContext('2d'), {
                type: 'bar',
                data: {
                    labels: <?= json_encode(array_column($login_graph_data['top_users'], 'full_name')) ?>,
                    datasets: [{ label: 'Number of Logins', data: <?= json_encode(array_column($login_graph_data['top_users'], 'login_count')) ?>, backgroundColor: 'rgba(255, 159, 64, 0.7)' }]
                },
                options: { indexAxis: 'y', scales: { x: { beginAtZero: true, ticks: { stepSize: 1 } } } }
            });
            new Chart(document.getElementById('loginsByDayChart').getContext('2d'), {
                type: 'doughnut',
                data: {
                    labels: <?= json_encode(array_column($login_graph_data['by_day'], 'day_name')) ?>,
                    datasets: [{ data: <?= json_encode(array_column($login_graph_data['by_day'], 'login_count')) ?>, backgroundColor: ['#e63946', '#f1faee', '#a8dadc', '#457b9d', '#1d3557', '#6c757d', '#ffb703'] }]
                }
            });
        <?php else: // all_stores mode ?>
            new Chart(document.getElementById('topClinicsChart').getContext('2d'), {
                type: 'bar',
                data: {
                    labels: <?= json_encode(array_column($login_graph_data['top_clinics'], 'store_name')) ?>,
                    datasets: [{ label: 'Number of Logins', data: <?= json_encode(array_column($login_graph_data['top_clinics'], 'login_count')) ?>, backgroundColor: 'rgba(255, 159, 64, 0.7)' }]
                },
                options: { indexAxis: 'y', scales: { x: { beginAtZero: true } } }
            });
            new Chart(document.getElementById('loginsByDateChart').getContext('2d'), {
                type: 'line',
                data: {
                    labels: <?= json_encode(array_column($login_graph_data['by_date'], 'login_date')) ?>,
                    datasets: [{ label: 'Total Logins', data: <?= json_encode(array_column($login_graph_data['by_date'], 'login_count')) ?>, borderColor: 'rgba(255, 99, 132, 1)', tension: 0.1 }]
                },
                 options: { scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } } }
            });
        <?php endif; ?>
    <?php endif; ?>
});
</script>