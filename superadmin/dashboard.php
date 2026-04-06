<?php 
include '_header.php'; 

// --- Data Fetching for Graphs ---

// 1. Revenue Over Last 30 Days
$thirty_days_ago = date('Y-m-d', strtotime('-30 days'));
$revenue_over_time_stmt = $pdo->prepare("
    SELECT DATE(invoice_date) as sale_date, SUM(grand_total) as daily_revenue
    FROM sales_invoices
    WHERE invoice_date >= ?
    GROUP BY DATE(invoice_date)
    ORDER BY sale_date ASC
");
$revenue_over_time_stmt->execute([$thirty_days_ago]);
$revenue_data = $revenue_over_time_stmt->fetchAll(PDO::FETCH_ASSOC);

$revenue_labels = [];
$revenue_values = [];
// Process data and ensure all days in the range are present, even with 0 revenue
$period = new DatePeriod(
     new DateTime($thirty_days_ago),
     new DateInterval('P1D'),
     new DateTime('tomorrow') // Include today
);

$revenue_lookup = array_column($revenue_data, 'daily_revenue', 'sale_date');

foreach ($period as $date) {
    $formatted_date = $date->format('Y-m-d');
    $revenue_labels[] = $date->format('M d');
    $revenue_values[] = $revenue_lookup[$formatted_date] ?? 0;
}


// 2. Top 5 Stores by Revenue (All Time)
$top_stores_stmt = $pdo->query("
    SELECT s.store_name, SUM(si.grand_total) as total_revenue
    FROM stores s
    LEFT JOIN sales_invoices si ON s.id = si.store_id
    GROUP BY s.id
    ORDER BY total_revenue DESC
    LIMIT 5
");
$top_stores_data = $top_stores_stmt->fetchAll(PDO::FETCH_ASSOC);
$top_stores_labels = array_column($top_stores_data, 'store_name');
$top_stores_values = array_column($top_stores_data, 'total_revenue');


// 3. Store Status Breakdown
$status_stmt = $pdo->query("
    SELECT status, COUNT(*) as count
    FROM stores
    GROUP BY status
");
$status_data = $status_stmt->fetchAll(PDO::FETCH_ASSOC);
$status_labels = array_column($status_data, 'status');
$status_values = array_column($status_data, 'count');

?>

<h1 class="mb-4">Dashboard</h1>

<?php
// This section is now largely handled by _header.php for displaying persistent alerts.
// However, the original success/error messages from _actions.php via $_SESSION['message']
// can still be displayed here as they are typically one-time notifications.
if (isset($_SESSION['message'])) {
    echo '<div class="alert alert-' . htmlspecialchars($_SESSION['msg_type']) . ' alert-dismissible fade show" role="alert">'
        . htmlspecialchars($_SESSION['message']) .
        '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
    unset($_SESSION['message']);
    unset($_SESSION['msg_type']);
}
?>

<div class="row mb-4">
    <div class="col-lg-8 mb-4 mb-lg-0">
        <div class="card h-100">
            <div class="card-header"><i class="fas fa-chart-line me-2"></i>Revenue (Last 30 Days)</div>
            <div class="card-body">
                <canvas id="revenueOverTimeChart"></canvas>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header"><i class="fas fa-store me-2"></i>Store Status</div>
            <div class="card-body d-flex align-items-center justify-content-center">
                <canvas id="storeStatusChart" style="max-height: 280px;"></canvas>
            </div>
        </div>
    </div>
</div>
<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header"><i class="fas fa-chart-bar me-2"></i>Top 5 Performing Stores (All Time Revenue)</div>
            <div class="card-body">
                <canvas id="topStoresChart"></canvas>
            </div>
        </div>
    </div>
</div>
<div class="card">
    <div class="card-header">
        Store Wise Transaction Activity
    </div>
    <div class="card-body">
        <form method="GET" action="">
            <div class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label for="start_date" class="form-label">Start Date</label>
                    <input type="date" id="start_date" name="start_date" class="form-control" value="<?= htmlspecialchars($_GET['start_date'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label for="end_date" class="form-label">End Date</label>
                    <input type="date" id="end_date" name="end_date" class="form-control" value="<?= htmlspecialchars($_GET['end_date'] ?? '') ?>">
                </div>
                <div class="col-md-2">
                    <label for="status_filter" class="form-label">Status</label>
                    <?php $status_filter = $_GET['status_filter'] ?? 'Active'; // Default to 'Active' ?>
                    <select id="status_filter" name="status_filter" class="form-select">
                        <option value="Active" <?= ($status_filter == 'Active') ? 'selected' : '' ?>>Active</option>
                        <option value="Inactive" <?= ($status_filter == 'Inactive') ? 'selected' : '' ?>>Inactive</option>
                        <option value="All" <?= ($status_filter == 'All') ? 'selected' : '' ?>>All Statuses</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">Filter</button>
                </div>
            </div>
        </form>

        <div class="mt-4">
            <table class="table table-bordered table-striped">
                <thead class="table-dark">
                    <tr>
                        <th>Store Name</th>
                        <th>Total Transactions</th>
                        <th>Total Revenue</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    // MODIFIED: Logic to handle the new status filter
                    $status_filter = $_GET['status_filter'] ?? 'Active'; // Default to 'Active'
                    
                    $sql = "SELECT s.store_name, COUNT(si.id) as total_transactions, SUM(si.grand_total) as total_revenue 
                            FROM stores s 
                            LEFT JOIN sales_invoices si ON s.id = si.store_id";
                    
                    $conditions = [];
                    $params = [];

                    // NEW: Add status condition to the query if not 'All'
                    if ($status_filter !== 'All') {
                        $conditions[] = "s.status = ?";
                        $params[] = $status_filter;
                    }

                    // Add date filters if provided
                    if (!empty($_GET['start_date']) && !empty($_GET['end_date'])) {
                        $conditions[] = "si.invoice_date BETWEEN ? AND ?";
                        $params[] = $_GET['start_date'] . ' 00:00:00';
                        $params[] = $_GET['end_date'] . ' 23:59:59';
                    }
                    
                    if (!empty($conditions)) {
                        $sql .= " WHERE " . implode(' AND ', $conditions);
                    }

                    $sql .= " GROUP BY s.id ORDER BY total_revenue DESC";
                    
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute($params);
                    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

                    // Display results
                    if ($results) {
                        foreach ($results as $row) {
                            echo "<tr>";
                            echo "<td>" . htmlspecialchars($row['store_name']) . "</td>";
                            echo "<td>" . htmlspecialchars($row['total_transactions']) . "</td>";
                            echo "<td>₹" . number_format($row['total_revenue'] ?? 0, 2) . "</td>";
                            echo "</tr>";
                        }
                    } else {
                        echo '<tr><td colspan="3" class="text-center">No data found for the selected filters.</td></tr>';
                    }
                    ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const currencyLocale = 'en-IN';
    const currencySymbol = '₹';

    // 1. Revenue Over Time Chart
    const ctxRevenue = document.getElementById('revenueOverTimeChart').getContext('2d');
    new Chart(ctxRevenue, {
        type: 'line',
        data: {
            labels: <?= json_encode($revenue_labels) ?>,
            datasets: [{
                label: 'Daily Revenue',
                data: <?= json_encode($revenue_values) ?>,
                backgroundColor: 'rgba(75, 192, 192, 0.2)',
                borderColor: 'rgba(75, 192, 192, 1)',
                borderWidth: 2,
                tension: 0.3,
                fill: true
            }]
        },
        options: {
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { callback: value => currencySymbol + value.toLocaleString(currencyLocale) }
                }
            },
            plugins: {
                tooltip: {
                    callbacks: {
                        label: context => ` Revenue: ${currencySymbol}${context.parsed.y.toLocaleString(currencyLocale)}`
                    }
                }
            }
        }
    });

    // 2. Store Status Chart
    const ctxStatus = document.getElementById('storeStatusChart').getContext('2d');
    new Chart(ctxStatus, {
        type: 'doughnut',
        data: {
            labels: <?= json_encode($status_labels) ?>,
            datasets: [{
                data: <?= json_encode($status_values) ?>,
                backgroundColor: ['rgba(40, 167, 69, 0.8)', 'rgba(220, 53, 69, 0.8)'],
                borderColor: ['rgba(40, 167, 69, 1)', 'rgba(220, 53, 69, 1)'],
                borderWidth: 1
            }]
        },
        options: {
            responsive: true,
            plugins: { legend: { position: 'top' } }
        }
    });

    // 3. Top Stores Chart
    const ctxTopStores = document.getElementById('topStoresChart').getContext('2d');
    new Chart(ctxTopStores, {
        type: 'bar',
        data: {
            labels: <?= json_encode($top_stores_labels) ?>,
            datasets: [{
                label: 'Total Revenue',
                data: <?= json_encode($top_stores_values) ?>,
                backgroundColor: [
                    'rgba(54, 162, 235, 0.7)', 'rgba(255, 99, 132, 0.7)',
                    'rgba(75, 192, 192, 0.7)', 'rgba(255, 206, 86, 0.7)',
                    'rgba(153, 102, 255, 0.7)'
                ],
                borderWidth: 1
            }]
        },
        options: {
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { callback: value => currencySymbol + value.toLocaleString(currencyLocale) }
                }
            },
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: context => ` Total Revenue: ${currencySymbol}${context.parsed.y.toLocaleString(currencyLocale)}`
                    }
                }
            }
        }
    });
});
</script>

<?php include '_footer.php'; ?>