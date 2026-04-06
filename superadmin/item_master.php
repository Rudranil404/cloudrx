<?php include '_header.php'; ?>
<style>
    /* Styles for the Select2 containers to increase height */
    .select2-container .select2-selection--multiple {
        min-height: 48px; /* Increased height */
        padding: 8px 12px; /* Adjust padding to center text vertically */
        border-radius: 0.25rem; /* Match Bootstrap's form-control border-radius */
    }
    .select2-container .select2-selection--multiple .select2-selection__choice {
        margin-top: 4px; /* Adjust vertical spacing for chips */
        margin-bottom: 4px;
        line-height: 1.5; /* Ensure text is vertically centered within the chip */
    }
    .select2-container .select2-selection--multiple .select2-search__field {
        min-height: 30px; /* Ensure the input field itself is tall enough */
        margin-top: 2px;
    }
    .select2-container .select2-selection--single {
        height: 48px; /* Increased height for single select */
        padding-top: 8px;
        padding-bottom: 8px;
        border-radius: 0.25rem;
    }
    .select2-container .select2-selection--single .select2-selection__rendered {
        line-height: 30px; /* Adjust line height to vertically center text */
    }
    .select2-container .select2-selection--single .select2-selection__arrow {
        height: 46px; /* Adjust arrow height to match container */
    }
</style>
<h1 class="mb-4">Item Master</h1>

<?php
// Display success/error messages
if (isset($_SESSION['message'])) {
    echo '<div class="alert alert-' . $_SESSION['msg_type'] . ' alert-dismissible fade show" role="alert">'
        . $_SESSION['message'] .
        '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
    unset($_SESSION['message']);
    unset($_SESSION['msg_type']);
}

// NEW: Define records per page and get filter/search parameters
$records_per_page = 10;

$category_store_id_filter = $_GET['category_store_id'] ?? '';
$category_status_filter = $_GET['category_status'] ?? '';
$category_search = $_GET['category_search'] ?? '';
$show_category_report = isset($_GET['filter_category']);

$type_store_id_filter = $_GET['type_store_id'] ?? '';
$type_status_filter = $_GET['type_status'] ?? '';
$type_search = $_GET['type_search'] ?? '';
$show_type_report = isset($_GET['filter_type']);
?>

<div class="row">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header"><h5>Category Master</h5></div>
            <div class="card-body">
                <form action="_actions.php" method="POST" class="mb-4">
                    <input type="hidden" name="action" value="add_category">
                    <h6 class="mb-3">Add New Category</h6>
                    <div class="mb-3">
                        <label class="form-label">Store/Clinic*</label>
                        <select name="store_ids[]" id="category_store_ids" class="form-select" multiple required>
                            <?php
                            $stmt = $pdo->query("SELECT id, store_name FROM stores WHERE status = 'Active' ORDER BY store_name");
                            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                                echo "<option value='{$row['id']}'>" . htmlspecialchars($row['store_name']) . "</option>";
                            }
                            ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Category Name*</label>
                        <input type="text" name="category_name" class="form-control" required>
                    </div>
                    <button type="submit" class="btn btn-primary">Add Category</button>
                </form>
                <hr>
                <h6>Existing Categories</h6>

                <form method="GET" action="" class="mb-3">
                    <div class="row g-2">
                        <div class="col-md-4">
                            <select name="category_store_id" class="form-select">
                                <option value="">All Stores</option>
                                <?php
                                $stmt_stores = $pdo->query("SELECT id, store_name FROM stores ORDER BY store_name");
                                while ($row_store = $stmt_stores->fetch(PDO::FETCH_ASSOC)) {
                                    $selected = ($category_store_id_filter == $row_store['id']) ? 'selected' : '';
                                    echo "<option value='{$row_store['id']}' {$selected}>" . htmlspecialchars($row_store['store_name']) . "</option>";
                                }
                                ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <select name="category_status" class="form-select">
                                <option value="">All Status</option>
                                <option value="Active" <?= ($category_status_filter == 'Active') ? 'selected' : '' ?>>Active</option>
                                <option value="Inactive" <?= ($category_status_filter == 'Inactive') ? 'selected' : '' ?>>Inactive</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <input type="text" name="category_search" class="form-control" placeholder="Search Category..." value="<?= htmlspecialchars($category_search) ?>">
                        </div>
                        <div class="col-md-2">
                            <button type="submit" name="filter_category" class="btn btn-secondary w-100">Filter</button>
                        </div>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-sm table-striped">
                        <thead><tr><th>Category</th><th>Store</th><th>Status</th><th>Action</th></tr></thead>
                        <tbody>
                           <?php
                           // NEW: Conditional display and pagination logic for Categories
                           if ($show_category_report):
                               $current_page_cat = isset($_GET['page_cat']) ? (int)$_GET['page_cat'] : 1;
                               $offset_cat = ($current_page_cat - 1) * $records_per_page;

                               $cat_sql_base = "FROM item_categories ic JOIN stores s ON ic.store_id = s.id";
                               $cat_conditions = ["1=1"];
                               $cat_params = [];

                               if (!empty($category_store_id_filter)) {
                                   $cat_conditions[] = "ic.store_id = ?";
                                   $cat_params[] = $category_store_id_filter;
                               }
                               if (!empty($category_status_filter)) {
                                   $cat_conditions[] = "ic.status = ?";
                                   $cat_params[] = $category_status_filter;
                               }
                               if (!empty($category_search)) {
                                   $cat_conditions[] = "(ic.category_name LIKE ? OR s.store_name LIKE ?)";
                                   $cat_params[] = '%' . $category_search . '%';
                                   $cat_params[] = '%' . $category_search . '%';
                               }
                               $cat_sql_where = " WHERE " . implode(' AND ', $cat_conditions);

                               // Count total records
                               $cat_count_stmt = $pdo->prepare("SELECT COUNT(ic.id) " . $cat_sql_base . $cat_sql_where);
                               $cat_count_stmt->execute($cat_params);
                               $total_records_cat = $cat_count_stmt->fetchColumn();
                               $total_pages_cat = ceil($total_records_cat / $records_per_page);

                               // Fetch records for the current page
                               $cat_sql = "SELECT ic.*, s.store_name " . $cat_sql_base . $cat_sql_where . " ORDER BY s.store_name, ic.category_name LIMIT " . (int)$records_per_page . " OFFSET " . (int)$offset_cat;
                               $cat_stmt = $pdo->prepare($cat_sql);
                               $cat_stmt->execute($cat_params);
                               $categories = $cat_stmt->fetchAll(PDO::FETCH_ASSOC);

                               if ($categories):
                                   foreach ($categories as $cat) {
                                       $status_badge = $cat['status'] == 'Active' ? 'success' : 'danger';
                                       $toggle_action_text = ($cat['status'] == 'Active') ? 'Deactivate' : 'Activate';
                                       $toggle_action_type = ($cat['status'] == 'Active') ? 'deactivate_category' : 'activate_category';
                                       echo "<tr><td>" . htmlspecialchars($cat['category_name']) . "</td><td>" . htmlspecialchars($cat['store_name']) . "</td><td><span class='badge bg-{$status_badge}'>" . htmlspecialchars($cat['status']) . "</span></td><td><a href='_actions.php?action={$toggle_action_type}&id={$cat['id']}' class='btn btn-secondary btn-sm'>{$toggle_action_text}</a></td></tr>";
                                   }
                               else: ?>
                                   <tr><td colspan="4" class="text-center">No categories found matching your filters.</td></tr>
                               <?php endif; ?>
                           <?php else: ?>
                               <tr><td colspan="4" class="text-center">Please apply filters to view the category list.</td></tr>
                           <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($show_category_report && $total_pages_cat > 1): ?>
                <nav class="mt-3">
                    <ul class="pagination justify-content-center">
                        <?php for ($i = 1; $i <= $total_pages_cat; $i++): ?>
                            <li class="page-item <?= ($i == $current_page_cat) ? 'active' : '' ?>">
                                <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page_cat' => $i])) ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>
                    </ul>
                </nav>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-md-6">
        <div class="card">
            <div class="card-header"><h5>Type Master</h5></div>
            <div class="card-body">
                <form action="_actions.php" method="POST" class="mb-4">
                    <input type="hidden" name="action" value="add_type">
                    <h6 class="mb-3">Add New Type</h6>
                    <div class="mb-3">
                        <label class="form-label">Store/Clinic*</label>
                        <select name="store_ids[]" id="type_store_ids" class="form-select" multiple required>
                            <?php
                            $stmt = $pdo->query("SELECT id, store_name FROM stores WHERE status = 'Active' ORDER BY store_name");
                            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                                echo "<option value='{$row['id']}'>" . htmlspecialchars($row['store_name']) . "</option>";
                            }
                            ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Type Name*</label>
                        <input type="text" name="type_name" class="form-control" required>
                    </div>
                    <button type="submit" class="btn btn-primary">Add Type</button>
                </form>
                <hr>
                <h6>Existing Types</h6>

                <form method="GET" action="" class="mb-3">
                    <div class="row g-2">
                        <div class="col-md-4">
                            <select name="type_store_id" class="form-select">
                                <option value="">All Stores</option>
                                <?php
                                $stmt_stores = $pdo->query("SELECT id, store_name FROM stores ORDER BY store_name");
                                while ($row_store = $stmt_stores->fetch(PDO::FETCH_ASSOC)) {
                                    $selected = ($type_store_id_filter == $row_store['id']) ? 'selected' : '';
                                    echo "<option value='{$row_store['id']}' {$selected}>" . htmlspecialchars($row_store['store_name']) . "</option>";
                                }
                                ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <select name="type_status" class="form-select">
                                <option value="">All Status</option>
                                <option value="Active" <?= ($type_status_filter == 'Active') ? 'selected' : '' ?>>Active</option>
                                <option value="Inactive" <?= ($type_status_filter == 'Inactive') ? 'selected' : '' ?>>Inactive</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <input type="text" name="type_search" class="form-control" placeholder="Search Type..." value="<?= htmlspecialchars($type_search) ?>">
                        </div>
                        <div class="col-md-2">
                            <button type="submit" name="filter_type" class="btn btn-secondary w-100">Filter</button>
                        </div>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-sm table-striped">
                        <thead><tr><th>Type</th><th>Store</th><th>Status</th><th>Action</th></tr></thead>
                        <tbody>
                           <?php
                           // NEW: Conditional display and pagination logic for Types
                           if ($show_type_report):
                               $current_page_type = isset($_GET['page_type']) ? (int)$_GET['page_type'] : 1;
                               $offset_type = ($current_page_type - 1) * $records_per_page;

                               $type_sql_base = "FROM item_types it JOIN stores s ON it.store_id = s.id";
                               $type_conditions = ["1=1"];
                               $type_params = [];

                               if (!empty($type_store_id_filter)) {
                                   $type_conditions[] = "it.store_id = ?";
                                   $type_params[] = $type_store_id_filter;
                               }
                               if (!empty($type_status_filter)) {
                                   $type_conditions[] = "it.status = ?";
                                   $type_params[] = $type_status_filter;
                               }
                               if (!empty($type_search)) {
                                   $type_conditions[] = "(it.type_name LIKE ? OR s.store_name LIKE ?)";
                                   $type_params[] = '%' . $type_search . '%';
                                   $type_params[] = '%' . $type_search . '%';
                               }
                               $type_sql_where = " WHERE " . implode(' AND ', $type_conditions);

                               // Count total records
                               $type_count_stmt = $pdo->prepare("SELECT COUNT(it.id) " . $type_sql_base . $type_sql_where);
                               $type_count_stmt->execute($type_params);
                               $total_records_type = $type_count_stmt->fetchColumn();
                               $total_pages_type = ceil($total_records_type / $records_per_page);

                               // Fetch records for the current page
                               $type_sql = "SELECT it.*, s.store_name " . $type_sql_base . $type_sql_where . " ORDER BY s.store_name, it.type_name LIMIT " . (int)$records_per_page . " OFFSET " . (int)$offset_type;
                               $type_stmt = $pdo->prepare($type_sql);
                               $type_stmt->execute($type_params);
                               $types = $type_stmt->fetchAll(PDO::FETCH_ASSOC);

                               if ($types):
                                   foreach ($types as $type) {
                                       $status_badge = $type['status'] == 'Active' ? 'success' : 'danger';
                                       $toggle_action_text = ($type['status'] == 'Active') ? 'Deactivate' : 'Activate';
                                       $toggle_action_type = ($type['status'] == 'Active') ? 'deactivate_type' : 'activate_type';
                                       echo "<tr><td>" . htmlspecialchars($type['type_name']) . "</td><td>" . htmlspecialchars($type['store_name']) . "</td><td><span class='badge bg-{$status_badge}'>" . htmlspecialchars($type['status']) . "</span></td><td><a href='_actions.php?action={$toggle_action_type}&id={$type['id']}' class='btn btn-secondary btn-sm'>{$toggle_action_text}</a></td></tr>";
                                   }
                               else: ?>
                                   <tr><td colspan="4" class="text-center">No types found matching your filters.</td></tr>
                               <?php endif; ?>
                           <?php else: ?>
                               <tr><td colspan="4" class="text-center">Please apply filters to view the type list.</td></tr>
                           <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($show_type_report && $total_pages_type > 1): ?>
                <nav class="mt-3">
                    <ul class="pagination justify-content-center">
                        <?php for ($i = 1; $i <= $total_pages_type; $i++): ?>
                            <li class="page-item <?= ($i == $current_page_type) ? 'active' : '' ?>">
                                <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page_type' => $i])) ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>
                    </ul>
                </nav>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include '_footer.php'; ?>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
    $(document).ready(function() {
        $('#category_store_ids').select2({
            placeholder: "Select stores...",
            allowClear: true
        });
        $('#type_store_ids').select2({
            placeholder: "Select stores...",
            allowClear: true
        });
    });
</script>