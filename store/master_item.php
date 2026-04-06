<?php
// /cloudrx/store_admin/master_item.php
include 'templates/_header.php';

// Check for both permissions to determine overall access to the page
$can_manage_items = has_permission('manage_items');
$can_view_item_details = has_permission('view_item_details');
$has_any_permission = $can_manage_items || $can_view_item_details;

// If the user has neither permission, show access denied and exit
if (!$has_any_permission) {
    echo "<div class='alert alert-danger'><strong>Access Denied:</strong> You do not have permission to view this page.</div>";
    include 'templates/_footer.php';
    exit();
}

// --- Fetch data for all dropdowns ---
$stmt_cat = $pdo->prepare("SELECT id, category_name FROM item_categories WHERE store_id = ? AND status = 'Active' ORDER BY category_name");
$stmt_cat->execute([$_SESSION['store_id']]);
$categories = $stmt_cat->fetchAll(PDO::FETCH_ASSOC);

$stmt_type = $pdo->prepare("SELECT id, type_name FROM item_types WHERE store_id = ? AND status = 'Active' ORDER BY type_name");
$stmt_type->execute([$_SESSION['store_id']]);
$types = $stmt_type->fetchAll(PDO::FETCH_ASSOC);

$stmt_leaf = $pdo->prepare("SELECT id, leaf_name, no_per_box FROM item_leafs WHERE store_id = ? AND status = 'Active' ORDER BY leaf_name");
$stmt_leaf->execute([$_SESSION['store_id']]);
$leafs = $stmt_leaf->fetchAll(PDO::FETCH_ASSOC);

$stmt_pack = $pdo->prepare("SELECT id, pack_name FROM item_packs WHERE store_id = ? AND status = 'Active' ORDER BY pack_name");
$stmt_pack->execute([$_SESSION['store_id']]);
$packs = $stmt_pack->fetchAll(PDO::FETCH_ASSOC);

$stmt_dealer = $pdo->prepare("SELECT id, dealer_name FROM dealers WHERE store_id = ? AND status = 'Active' ORDER BY dealer_name");
$stmt_dealer->execute([$_SESSION['store_id']]);
$dealers = $stmt_dealer->fetchAll(PDO::FETCH_ASSOC);

$stmt_box_size = $pdo->prepare("SELECT id, box_size_name FROM item_box_sizes WHERE store_id = ? AND status = 'Active' ORDER BY box_size_name");
$stmt_box_size->execute([$_SESSION['store_id']]);
$box_sizes = $stmt_box_size->fetchAll(PDO::FETCH_ASSOC);

$stmt_unit = $pdo->prepare("SELECT id, unit_name FROM item_units WHERE store_id = ? AND status = 'Active' ORDER BY unit_name");
$stmt_unit->execute([$_SESSION['store_id']]);
$units = $stmt_unit->fetchAll(PDO::FETCH_ASSOC);


// Handle Edit Request
$edit_mode = false;
$item_to_edit = null;
if (isset($_GET['edit_id']) && $can_manage_items) {
    $edit_id = $_GET['edit_id'];
    $stmt = $pdo->prepare("SELECT * FROM items WHERE id = ? AND store_id = ?");
    $stmt->execute([$edit_id, $_SESSION['store_id']]);
    $item_to_edit = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($item_to_edit) {
        $edit_mode = true;
    }
}

// --- FILTERING & PAGINATION LOGIC ---
$search_term = $_GET['search'] ?? '';
$filter_status = $_GET['status'] ?? 'Active'; 

$per_page = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 10;
$allowed_per_page = [10, 20, 50, 100, 500];
if (!in_array($per_page, $allowed_per_page)) {
    $per_page = 10; 
}

$current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($current_page < 1) $current_page = 1;

$offset = ($current_page - 1) * $per_page;

$count_sql = "
    SELECT COUNT(i.id)
    FROM items i
    LEFT JOIN item_categories c ON i.category_id = c.id
    LEFT JOIN item_types t ON i.type_id = t.id
    LEFT JOIN item_packs p ON i.pack_id = p.id
    WHERE i.store_id = ?
";
$count_params = [$_SESSION['store_id']];

$sql = "
    SELECT i.*, c.category_name, t.type_name, p.pack_name
    FROM items i
    LEFT JOIN item_categories c ON i.category_id = c.id
    LEFT JOIN item_types t ON i.type_id = t.id
    LEFT JOIN item_packs p ON i.pack_id = p.id
    WHERE i.store_id = ?
";
$params = [$_SESSION['store_id']];

if (!empty($search_term)) {
    $sql .= " AND (i.item_name LIKE ? OR i.hsn_code LIKE ? OR i.generic_name LIKE ?)";
    $count_sql .= " AND (i.item_name LIKE ? OR i.hsn_code LIKE ? OR i.generic_name LIKE ?)";
    $like_term = '%' . $search_term . '%';
    $params[] = $like_term;
    $params[] = $like_term;
    $params[] = $like_term;
    $count_params[] = $like_term;
    $count_params[] = $like_term;
    $count_params[] = $like_term;
}

if ($can_manage_items && $filter_status !== 'All') {
    $sql .= " AND i.status = ?";
    $count_sql .= " AND i.status = ?";
    $params[] = $filter_status;
    $count_params[] = $filter_status;
} elseif (!$can_manage_items) {
    $sql .= " AND i.status = 'Active'";
    $count_sql .= " AND i.status = 'Active'";
}

$sql .= " ORDER BY i.id DESC LIMIT " . (int)$per_page . " OFFSET " . (int)$offset;

$stmt_count = $pdo->prepare($count_sql);
$stmt_count->execute($count_params);
$total_records = $stmt_count->fetchColumn();
$total_pages = ceil($total_records / $per_page);

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<?php 
if ($is_initial_stock_pending) : 
?>
    <div class="alert alert-warning" role="alert">
      <h4 class="alert-heading">⚠️ Initial Stock Upload is Active!</h4>
      <p>Your store is currently in the initial stock upload mode. You must complete this process before using the regular purchase features.</p>
      <hr>
      <p class="mb-0">Click here to go to the <a href="remaining_stock_entry.php" class="alert-link">Remaining Stock Entry</a> page.</p>
    </div>
<?php endif; 
?>

<div class="row">
    <?php if ($can_manage_items): ?>
    <div class="col-md-4">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><?= $edit_mode ? 'Edit Item' : 'Add New Item' ?></h5>
            </div>
            <div class="card-body">
                <form id="itemForm" action="_actions.php" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="<?= $edit_mode ? 'update_item' : 'add_item' ?>">
                    <?php if ($edit_mode): ?>
                        <input type="hidden" name="id" value="<?= $item_to_edit['id'] ?>">
                    <?php endif; ?>

                    <div class="mb-3">
                        <label for="item_name" class="form-label">Item Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="item_name" name="item_name" value="<?= htmlspecialchars($item_to_edit['item_name'] ?? '') ?>" required>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="generic_name" class="form-label">Generic Name</label>
                            <input type="text" class="form-control" id="generic_name" name="generic_name" value="<?= htmlspecialchars($item_to_edit['generic_name'] ?? '') ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="strength" class="form-label">Strength</label>
                            <input type="text" class="form-control" id="strength" name="strength" value="<?= htmlspecialchars($item_to_edit['strength'] ?? '') ?>" placeholder="e.g., 500mg">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="hsn_code" class="form-label">HSN Code</label>
                            <input type="text" class="form-control" id="hsn_code" name="hsn_code" value="<?= htmlspecialchars($item_to_edit['hsn_code'] ?? '') ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="barcode" class="form-label">Bar/QR Code</label>
                            <input type="text" class="form-control" id="barcode" name="barcode" value="<?= htmlspecialchars($item_to_edit['barcode'] ?? '') ?>">
                        </div>
                    </div>
                    
                    <hr>

                    <div class="mb-3">
                        <label for="company_brand_name" class="form-label">Company / Brand Name</label>
                        <input type="text" class="form-control" id="company_brand_name" name="company_brand_name" value="<?= htmlspecialchars($item_to_edit['company_brand_name'] ?? '') ?>">
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="category_id" class="form-label">Category</label>
                            <select class="form-select" id="category_id" name="category_id">
                                <option value="">Select Category</option>
                                <?php foreach($categories as $cat): ?>
                                    <option value="<?= $cat['id'] ?>" <?= (($item_to_edit['category_id'] ?? '') == $cat['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($cat['category_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="type_id" class="form-label">Type</label>
                            <select class="form-select" id="type_id" name="type_id">
                                <option value="">Select Type</option>
                                 <?php foreach($types as $type): ?>
                                    <option value="<?= $type['id'] ?>" <?= (($item_to_edit['type_id'] ?? '') == $type['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($type['type_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="leaf_id" class="form-label">Leaf/Strip</label>
                            <select class="form-select" id="leaf_id" name="leaf_id">
                                <option value="">Select Leaf/Strip</option>
                                <?php foreach($leafs as $leaf): ?>
                                    <option value="<?= $leaf['id'] ?>" <?= (($item_to_edit['leaf_id'] ?? '') == $leaf['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($leaf['leaf_name'] . ' (' . $leaf['no_per_box'] . 's)') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="unit_id" class="form-label">Unit</label>
                            <select class="form-select" id="unit_id" name="unit_id">
                                <option value="">Select Unit</option>
                                <?php foreach($units as $unit): ?>
                                    <option value="<?= $unit['id'] ?>" <?= (($item_to_edit['unit_id'] ?? '') == $unit['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($unit['unit_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="box_size_id" class="form-label">Box Size</label>
                            <select class="form-select" id="box_size_id" name="box_size_id">
                                <option value="">Select Box Size</option>
                                <?php foreach($box_sizes as $box_size): ?>
                                    <option value="<?= $box_size['id'] ?>" <?= (($item_to_edit['box_size_id'] ?? '') == $box_size['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($box_size['box_size_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="pack_id" class="form-label">Default Pack</label>
                            <select class="form-select" id="pack_id" name="pack_id">
                                <option value="">Select Pack</option>
                                <?php foreach($packs as $pack): ?>
                                    <option value="<?= $pack['id'] ?>" <?= (($item_to_edit['pack_id'] ?? '') == $pack['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($pack['pack_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="primary_dealer_id" class="form-label">Primary Dealer</label>
                        <select class="form-select" id="primary_dealer_id" name="primary_dealer_id">
                            <option value="">Select Dealer</option>
                             <?php foreach($dealers as $dealer): ?>
                                <option value="<?= $dealer['id'] ?>" <?= (($item_to_edit['primary_dealer_id'] ?? '') == $dealer['id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($dealer['dealer_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="shelf_location" class="form-label">Shelf Location</label>
                            <input type="text" class="form-control" id="shelf_location" name="shelf_location" value="<?= htmlspecialchars($item_to_edit['shelf_location'] ?? '') ?>" placeholder="e.g., Rack 5, Shelf B">
                        </div>
                         <div class="col-md-6 mb-3">
                            <label for="price" class="form-label">Price (MRP) <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" class="form-control" id="price" name="price" value="<?= htmlspecialchars($item_to_edit['price'] ?? '0.00') ?>" required>
                        </div>
                    </div>

                    <hr>

                    <div class="mb-3">
                        <label for="item_image" class="form-label">Item Image</label>
                        <input type="file" class="form-control" id="item_image" name="item_image" accept="image/jpeg, image/png, image/gif">
                        <small class="text-muted">Allowed types: JPG, PNG, GIF. Max size: 2MB.</small>
                        <?php if ($edit_mode && !empty($item_to_edit['item_image'])): ?>
                            <div class="mt-2">
                                <img src="documents.php?type=item_image&id=<?= $item_to_edit['id'] ?>" alt="Item Image" style="max-height: 80px; border: 1px solid #ddd; padding: 5px;">
                                <small class="text-muted d-block">Current image. Upload a new file to replace it.</small>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="mb-3">
                        <label for="remarks" class="form-label">Remarks</label>
                        <textarea class="form-control" id="remarks" name="remarks" rows="3"><?= htmlspecialchars($item_to_edit['remarks'] ?? '') ?></textarea>
                    </div>

                    <div class="mb-3">
                        <label for="status" class="form-label">Status</label>
                        <select class="form-select" id="status" name="status" required>
                            <option value="Active" <?= (($item_to_edit['status'] ?? 'Active') == 'Active') ? 'selected' : '' ?>>Active</option>
                            <option value="Inactive" <?= (($item_to_edit['status'] ?? '') == 'Inactive') ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>

                    <h6 class="mt-4 mb-3">Sales Restrictions</h6>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="is_discount_not_allowed" id="is_discount_not_allowed" value="1" <?= (($item_to_edit['is_discount_not_allowed'] ?? 0) == 1) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_discount_not_allowed">Discount not allowed</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="is_schedule_product" id="is_schedule_product" value="1" <?= (($item_to_edit['is_schedule_product'] ?? 0) == 1) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_schedule_product">Schedule Product</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="is_high_risk_medicine" id="is_high_risk_medicine" value="1" <?= (($item_to_edit['is_high_risk_medicine'] ?? 0) == 1) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_high_risk_medicine">High Risk medicine</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="is_break_sale_not_allowed" id="is_break_sale_not_allowed" value="1" <?= (($item_to_edit['is_break_sale_not_allowed'] ?? 0) == 1) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_break_sale_not_allowed">Break sale not Allowed</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="is_non_mediclaim_product" id="is_non_mediclaim_product" value="1" <?= (($item_to_edit['is_non_mediclaim_product'] ?? 0) == 1) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_non_mediclaim_product">Non - Mediclaim Product</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="is_dpco_product" id="is_dpco_product" value="1" <?= (($item_to_edit['is_dpco_product'] ?? 0) == 1) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_dpco_product">DPCO Product</label>
                    </div>
                    <div class="mb-3">
                        <label for="dpco_message" class="form-label">DPCO Message</label>
                        <textarea class="form-control" id="dpco_message" name="dpco_message" rows="2"><?= htmlspecialchars($item_to_edit['dpco_message'] ?? '') ?></textarea>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="is_hazardous_product" id="is_hazardous_product" value="1" <?= (($item_to_edit['is_hazardous_product'] ?? 0) == 1) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_hazardous_product">Hazardous products</label>
                    </div>

                    <button type="submit" class="btn btn-primary mt-3"><?= $edit_mode ? 'Update' : 'Add' ?></button>
                    <?php if ($edit_mode): ?>
                        <a href="master_item.php" class="btn btn-secondary mt-3">Cancel</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="col-md-<?= $can_manage_items ? '8' : '12' ?>">
    <div class="card">
        <div class="card-header">
            <h5 class="mb-0">Item List</h5>
        </div>
        <div class="card-body">
            <form action="master_item.php" method="GET" class="mb-4 p-3 border rounded bg-light">
                <div class="row g-3 align-items-end">
                    <div class="col-md-<?= $can_manage_items ? '5' : '8' ?>">
                        <label for="search" class="form-label visually-hidden">Search</label>
                        <input type="text" name="search" id="search" class="form-control" placeholder="Search by name, generic, or HSN..." value="<?= htmlspecialchars($search_term) ?>">
                    </div>
                    <?php if ($can_manage_items): ?>
                    <div class="col-md-3">
                        <label for="status" class="form-label visually-hidden">Status</label>
                        <select name="status" id="status" class="form-select" onchange="this.form.submit()">
                            <option value="All" <?= ($filter_status == 'All') ? 'selected' : '' ?>>All Statuses</option>
                            <option value="Active" <?= ($filter_status == 'Active') ? 'selected' : '' ?>>Active</option>
                            <option value="Inactive" <?= ($filter_status == 'Inactive') ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>
                    <?php endif; ?>
                    <div class="col-md-2">
                        <label for="per_page" class="form-label visually-hidden">Show</label>
                        <select name="per_page" id="per_page" class="form-select" onchange="this.form.submit()">
                            <?php
                            $per_page_options = [10, 20, 50, 100, 500];
                            foreach ($per_page_options as $option) {
                                echo "<option value=\"{$option}\"" . ($per_page == $option ? ' selected' : '') . ">{$option} entries</option>";
                            }
                            ?>
                        </select>
                    </div>
                    <div class="col-md-2 text-end">
                        <button type="submit" class="btn btn-primary w-100">Search</button>
                    </div>
                </div>
            </form>

            <?php
            // MODIFIED: Display error messages from session if they exist
            if (isset($_SESSION['error_message'])) {
                echo '<div class="alert alert-danger">' . $_SESSION['error_message'] . '</div>';
                unset($_SESSION['error_message']);
            }
            if (isset($_SESSION['success_message'])) {
                echo '<div class="alert alert-success">' . $_SESSION['success_message'] . '</div>';
                unset($_SESSION['success_message']);
            }
            ?>
            <div class="table-responsive">
                <table class="table table-striped table-hover">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Item Name</th>
                            <th>Company/Brand</th>
                            <th>Default Pack</th>
                            <th>Price</th>
                            <?php if ($can_manage_items): ?>
                            <th>Status</th>
                            <?php endif; ?>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                         <?php if (empty($items)): ?>
                            <tr><td colspan="7" class="text-center">No items found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($items as $item): ?>
                            <tr>
                                <td><?= htmlspecialchars($item['id']) ?></td>
                                <td>
                                    <?= htmlspecialchars($item['item_name']) ?><br>
                                    <small class="text-muted"><?= htmlspecialchars($item['generic_name'] ?? '') ?></small>
                                </td>
                                <td><?= htmlspecialchars($item['company_brand_name'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($item['pack_name'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($item['price']) ?></td>
                                <?php if ($can_manage_items): ?>
                                <td>
                                    <span class="badge bg-<?= $item['status'] == 'Active' ? 'success' : 'danger' ?>">
                                        <?= $item['status'] ?>
                                    </span>
                                </td>
                                <?php endif; ?>
                                <td>
                                    <?php if ($can_manage_items): ?>
                                        <a href="master_item.php?edit_id=<?= $item['id'] ?>" class="btn btn-sm btn-info">
                                            <i class="fas fa-edit"></i> Edit
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($can_view_item_details || $can_manage_items): ?>
                                    <button class="btn btn-sm btn-secondary view-item-btn" data-id="<?= $item['id'] ?>">
                                        <i class="fas fa-eye"></i> View
                                    </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <nav aria-label="Page navigation">
                <ul class="pagination justify-content-center">
                    <li class="page-item <?= ($current_page <= 1) ? 'disabled' : '' ?>">
                        <a class="page-link" href="?page=<?= $current_page - 1 ?>&search=<?= htmlspecialchars($search_term) ?>&status=<?= htmlspecialchars($filter_status) ?>&per_page=<?= $per_page ?>" aria-label="Previous">
                            <span aria-hidden="true">&laquo;</span>
                        </a>
                    </li>
                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <li class="page-item <?= ($i == $current_page) ? 'active' : '' ?>">
                            <a class="page-link" href="?page=<?= $i ?>&search=<?= htmlspecialchars($search_term) ?>&status=<?= htmlspecialchars($filter_status) ?>&per_page=<?= $per_page ?>"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?= ($current_page >= $total_pages) ? 'disabled' : '' ?>">
                        <a class="page-link" href="?page=<?= $current_page + 1 ?>&search=<?= htmlspecialchars($search_term) ?>&status=<?= htmlspecialchars($filter_status) ?>&per_page=<?= $per_page ?>" aria-label="Next">
                            <span aria-hidden="true">&raquo;</span>
                        </a>
                    </li>
                </ul>
            </nav>
        </div>
    </div>
</div>
</div>

<div class="modal fade" id="viewItemModal" tabindex="-1" aria-labelledby="viewItemModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="viewItemModalLabel">Item Details</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" id="viewItemModalBody">
        <p class="text-center">Loading...</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // NEW: Client-side validation for item image
    const itemForm = document.getElementById('itemForm');
    const itemImageInput = document.getElementById('item_image');
    
    if(itemForm) {
        itemForm.addEventListener('submit', function(event) {
            if (itemImageInput.files.length > 0) {
                const file = itemImageInput.files[0];
                const allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
                const maxSize = 2 * 1024 * 1024; // 2 MB

                if (!allowedTypes.includes(file.type)) {
                    alert('Invalid file type. Only JPG, PNG, and GIF are allowed.');
                    event.preventDefault();
                    itemImageInput.value = ''; // Clear the input
                    return;
                }

                if (file.size > maxSize) {
                    alert('File is too large. Maximum size is 2 MB.');
                    event.preventDefault();
                    itemImageInput.value = ''; // Clear the input
                    return;
                }
            }
        });
    }

    // Existing modal logic
    const viewItemModalEl = document.getElementById('viewItemModal');
    const viewItemModal = new bootstrap.Modal(viewItemModalEl);
    const modalBody = document.getElementById('viewItemModalBody');

    document.querySelectorAll('.view-item-btn').forEach(button => {
        button.addEventListener('click', function() {
            const itemId = this.dataset.id;
            modalBody.innerHTML = '<p class="text-center">Loading...</p>';
            viewItemModal.show();

            fetch(`view_item.php?id=${itemId}`)
                .then(response => response.text())
                .then(html => {
                    modalBody.innerHTML = html;
                })
                .catch(error => {
                    console.error('Error fetching item details:', error);
                    modalBody.innerHTML = '<p class="text-center text-danger">Failed to load item details.</p>';
                });
        });
    });

    modalBody.addEventListener('click', function(event) {
        const button = event.target.closest('.copy-btn');
        if (button) {
            const targetId = button.dataset.target;
            const targetElement = document.getElementById(targetId);
            
            if (targetElement && navigator.clipboard) {
                const textToCopy = targetElement.textContent.trim();
                navigator.clipboard.writeText(textToCopy).then(() => {
                    const originalContent = button.innerHTML;
                    button.innerHTML = '<i class="fas fa-check"></i> Copied!';
                    setTimeout(() => {
                        button.innerHTML = originalContent;
                    }, 1500);
                }).catch(err => {
                    console.error('Failed to copy text: ', err);
                    alert('Failed to copy text. Please ensure your browser grants clipboard access.');
                });
            } else if (targetElement) {
                try {
                    const range = document.createRange();
                    range.selectNode(targetElement);
                    window.getSelection().removeAllRanges();
                    window.getSelection().addRange(range);
                    document.execCommand('copy');
                    window.getSelection().removeAllRanges();

                    const originalContent = button.innerHTML;
                    button.innerHTML = '<i class="fas fa-check"></i> Copied!';
                    setTimeout(() => {
                        button.innerHTML = originalContent;
                    }, 1500);
                } catch (err) {
                    console.error('Fallback copy failed: ', err);
                    alert('Failed to copy text. Please manually copy the text.');
                }
            }
        }
    });
});
</script>

<?php include 'templates/_footer.php'; ?>