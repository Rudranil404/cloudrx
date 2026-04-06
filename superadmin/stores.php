<?php include '_header.php'; ?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Store Management</h1>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addStoreModal">
        <i class="fas fa-plus me-2"></i>Create New Store
    </button>
</div>

<?php
    // Display success/error messages from the session
    if (isset($_SESSION['message'])) {
        echo '<div class="alert alert-' . htmlspecialchars($_SESSION['msg_type']) . ' alert-dismissible fade show" role="alert">'
             . htmlspecialchars($_SESSION['message']) .
             '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
        unset($_SESSION['message']);
        unset($_SESSION['msg_type']);
    }

    // Get filter/search parameters
    $status_filter = $_GET['status_filter'] ?? 'Active';
    $country_filter = $_GET['country_filter'] ?? '';
    $expiry_start_date = $_GET['expiry_start_date'] ?? '';
    $expiry_end_date = $_GET['expiry_end_date'] ?? '';
    $global_search = $_GET['global_search'] ?? '';

    // Fetch distinct countries for the filter dropdown
    $countries = $pdo->query("SELECT DISTINCT country FROM stores ORDER BY country ASC")->fetchAll(PDO::FETCH_COLUMN);
?>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="fas fa-filter me-2"></i>Filters</span>
        <div>
            <a href="_actions.php?action=export_stores" class="btn btn-sm btn-outline-light">
                <i class="fas fa-file-csv me-2"></i>Export All
            </a>
            <a href="stores.php" class="btn btn-sm btn-outline-light">
                <i class="fas fa-sync-alt me-2"></i>Reset
            </a>
        </div>
    </div>
    <div class="card-body">
        <form method="GET" action="">
            <div class="row g-3">
                <div class="col-md-4">
                    <input type="text" name="global_search" class="form-control" placeholder="Search by Name, Email, Phone..." value="<?= htmlspecialchars($global_search) ?>">
                </div>
                <div class="col-md-2">
                    <select name="status_filter" class="form-select">
                        <option value="">All Statuses</option>
                        <option value="Active" <?= $status_filter == 'Active' ? 'selected' : '' ?>>Active</option>
                        <option value="Inactive" <?= $status_filter == 'Inactive' ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="country_filter" class="form-select">
                        <option value="">All Countries</option>
                        <?php foreach ($countries as $country): ?>
                            <option value="<?= htmlspecialchars($country) ?>" <?= $country_filter == $country ? 'selected' : '' ?>><?= htmlspecialchars($country) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                     <input type="text" onfocus="(this.type='date')" onblur="(this.type='text')" name="expiry_start_date" class="form-control" placeholder="Expiry From" value="<?= htmlspecialchars($expiry_start_date) ?>">
                </div>
                <div class="col-md-2">
                     <input type="text" onfocus="(this.type='date')" onblur="(this.type='text')" name="expiry_end_date" class="form-control" placeholder="Expiry To" value="<?= htmlspecialchars($expiry_end_date) ?>">
                </div>
            </div>
            <div class="row mt-3">
                 <div class="col-12 text-end">
                    <button type="submit" class="btn btn-primary">Apply Filters</button>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Cust ID</th>
                        <th>Store Name</th>
                        <th>Contact</th>
                        <th>Create Date</th>
                        <th>Expiry Date</th>
                        <th>Status</th>
                        <th class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                        // ### START: CORRECTED PAGINATION AND DATA FETCHING LOGIC ###
                        $per_page = 15;
                        $current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
                        if ($current_page < 1) $current_page = 1;
                        $offset = ($current_page - 1) * $per_page;

                        $base_sql = "FROM stores WHERE 1=1";
                        $params = [];

                        if ($global_search) {
                            $base_sql .= " AND (store_name LIKE ? OR email LIKE ? OR phone_no LIKE ?)";
                            $params[] = "%$global_search%";
                            $params[] = "%$global_search%";
                            $params[] = "%$global_search%";
                        }
                        if ($status_filter) { $base_sql .= " AND status = ?"; $params[] = $status_filter; }
                        if ($country_filter) { $base_sql .= " AND country = ?"; $params[] = $country_filter; }
                        if ($expiry_start_date) { $base_sql .= " AND exp_date >= ?"; $params[] = $expiry_start_date; }
                        if ($expiry_end_date) { $base_sql .= " AND exp_date <= ?"; $params[] = $expiry_end_date; }

                        $count_query = "SELECT COUNT(id) " . $base_sql;
                        $stmt_count = $pdo->prepare($count_query);
                        $stmt_count->execute($params);
                        $total_records = $stmt_count->fetchColumn();
                        $total_pages = ceil($total_records / $per_page);

                        // This is the main query to fetch the paginated data
                        $data_query = "SELECT *, created_at " . $base_sql . " ORDER BY created_at DESC LIMIT ? OFFSET ?";
                        
                        $stmt = $pdo->prepare($data_query);

                        // Bind the filter parameters first
                        $param_index = 1;
                        foreach ($params as $value) {
                            $stmt->bindValue($param_index, $value);
                            $param_index++;
                        }

                        // Bind the LIMIT and OFFSET parameters explicitly as integers
                        $stmt->bindValue($param_index, $per_page, PDO::PARAM_INT);
                        $param_index++;
                        $stmt->bindValue($param_index, $offset, PDO::PARAM_INT);

                        // Execute the fully prepared statement
                        $stmt->execute();
                        // ### END: CORRECTION ###

                        if ($stmt->rowCount() === 0):
                    ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted">No stores found matching your criteria.</td>
                        </tr>
                    <?php
                        else:
                        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)):
                            $status_badge = $row['status'] == 'Active' ? 'success' : 'danger';
                            $toggle_action = $row['status'] == 'Active' ? 'Deactivate' : 'Activate';
                            $toggle_icon = $row['status'] == 'Active' ? 'fa-toggle-off' : 'fa-toggle-on';
                    ?>
                    <tr>
                        <td><?= htmlspecialchars($row['branch_cust_id']) ?></td>
                        <td><?= htmlspecialchars($row['store_name']) ?></td>
                        <td>
                            <small>
                                <?= htmlspecialchars($row['email']) ?><br>
                                <?= htmlspecialchars($row['phone_no']) ?>
                            </small>
                        </td>
                        <td><?= date('d-M-Y', strtotime($row['created_at'])) ?></td>
                        <td><?= date('d-M-Y', strtotime($row['exp_date'])) ?></td>
                        <td><span class="badge bg-<?= $status_badge ?>"><?= htmlspecialchars($row['status']) ?></span></td>
                        <td class="text-center table-actions">
                            <a href="_actions.php?action=login_as_store&id=<?= $row['id'] ?>" class="btn btn-sm btn-outline-info" title="Login as Store"><i class="fas fa-sign-in-alt"></i></a>
                            <a href="edit-store.php?id=<?= $row['id'] ?>" class="btn btn-sm btn-outline-warning" title="Edit"><i class="fas fa-edit"></i></a>
                            <a href="_actions.php?action=toggle_store_status&id=<?= $row['id'] ?>" class="btn btn-sm btn-outline-secondary" title="<?= $toggle_action ?>" onclick="return confirm('Are you sure?')"><i class="fas <?= $toggle_icon ?>"></i></a>
                            <button class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#resetPasswordModal" data-store-id="<?= $row['id'] ?>" title="Reset Password"><i class="fas fa-key"></i></button>
                        </td>
                    </tr>
                    <?php 
                        endwhile;
                        endif; 
                    ?>
                </tbody>
            </table>
        </div>
        
        <?php if ($total_pages > 1):
            $query_params = $_GET;
            unset($query_params['page']);
            $query_string = http_build_query($query_params);
        ?>
        <nav aria-label="Page navigation" class="mt-4">
            <ul class="pagination justify-content-center">
                <li class="page-item <?= ($current_page <= 1) ? 'disabled' : '' ?>">
                    <a class="page-link" href="?page=<?= $current_page - 1 ?>&<?= $query_string ?>">Previous</a>
                </li>
                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                    <li class="page-item <?= ($i == $current_page) ? 'active' : '' ?>">
                        <a class="page-link" href="?page=<?= $i ?>&<?= $query_string ?>"><?= $i ?></a>
                    </li>
                <?php endfor; ?>
                <li class="page-item <?= ($current_page >= $total_pages) ? 'disabled' : '' ?>">
                    <a class="page-link" href="?page=<?= $current_page + 1 ?>&<?= $query_string ?>">Next</a>
                </li>
            </ul>
        </nav>
        <?php endif; ?>
    </div>
</div>

<div class="modal fade" id="addStoreModal" tabindex="-1" aria-labelledby="addStoreModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content glass-modal">
            <div class="modal-header">
                <h5 class="modal-title" id="addStoreModalLabel">Create New Store</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form action="_actions.php" method="POST" id="createStoreForm">
                    <input type="hidden" name="action" value="create_store">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Store Name*</label>
                            <input type="text" name="store_name" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Email ID (Login)*</label>
                            <input type="email" name="email" class="form-control" required>
                        </div>
                        <div class="col-md-12 mb-3">
                            <label class="form-label">Address*</label>
                            <textarea name="address" class="form-control" required rows="2"></textarea>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Country*</label>
                            <input type="text" name="country" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Phone No*</label>
                            <input type="text" name="phone_no" class="form-control" required>
                        </div>
                         <div class="col-md-6 mb-3">
                            <label class="form-label">Password*</label>
                            <input type="password" name="password" class="form-control" required minlength="8">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Confirm Password*</label>
                            <input type="password" name="confirm_password" class="form-control" required minlength="8">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">No. of Branches*</label>
                            <input type="number" name="no_of_branch" class="form-control" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Expiry Date*</label>
                            <input type="date" name="exp_date" class="form-control" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">1st Warning Date*</label>
                            <input type="date" name="warning_1_date" class="form-control" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">2nd Warning Date*</label>
                            <input type="date" name="warning_2_date" class="form-control" required>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" form="createStoreForm" class="btn btn-primary">Save Store</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="resetPasswordModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content glass-modal">
            <div class="modal-header">
                <h5 class="modal-title">Reset Store Password</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form action="_actions.php" method="POST" id="resetPasswordForm">
                <div class="modal-body">
                    <input type="hidden" name="action" value="reset_store_password">
                    <input type="hidden" name="store_id" id="reset_store_id">
                    <p>Enter the new password for the selected store.</p>
                    <div class="mb-3">
                        <label for="new_password" class="form-label">New Password*</label>
                        <input type="password" name="new_password" id="new_password" class="form-control" required minlength="8">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" form="resetPasswordForm" class="btn btn-danger">Reset Password</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include '_footer.php'; ?>