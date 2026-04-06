<?php
// /cloudrx/store_admin/master_dealer.php
include 'templates/_header.php';

// Check for both permissions to determine overall access to the page
$can_manage_dealers = has_permission('manage_dealers');
$can_view_dealer_details = has_permission('view_dealer_details');
$has_any_permission = $can_manage_dealers || $can_view_dealer_details;

// If the user has neither permission, show access denied and exit
if (!$has_any_permission) {
    echo "<div class='alert alert-danger'><strong>Access Denied:</strong> You do not have permission to view this page.</div>";
    include 'templates/_footer.php';
    exit();
}

// Handle Edit Request
$edit_mode = false;
$dealer_to_edit = null;
if (isset($_GET['edit_id']) && $can_manage_dealers) {
    $edit_id = $_GET['edit_id'];
    $stmt = $pdo->prepare("SELECT * FROM dealers WHERE id = ? AND store_id = ?");
    $stmt->execute([$edit_id, $_SESSION['store_id']]);
    $dealer_to_edit = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($dealer_to_edit) {
        $edit_mode = true;
    }
}

// --- FILTERING & PAGINATION LOGIC ---
$search_term = $_GET['search'] ?? '';
$filter_status = $_GET['status'] ?? 'Active'; 

// Pagination variables
$per_page = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 10; 
$allowed_per_page = [10, 20, 50, 100, 500];
if (!in_array($per_page, $allowed_per_page)) {
    $per_page = 10; 
}

$current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($current_page < 1) $current_page = 1;

$offset = ($current_page - 1) * $per_page;

// Base SQL for counting total records
$count_sql = "SELECT COUNT(id) FROM dealers WHERE store_id = ?";
$count_params = [$_SESSION['store_id']];

// Base SQL for fetching current page records
$sql = "SELECT * FROM dealers WHERE store_id = ?";
$params = [$_SESSION['store_id']];

// Append filters to both queries
if (!empty($search_term)) {
    $sql .= " AND (dealer_name LIKE ? OR company_name LIKE ? OR contact_person LIKE ? OR phone LIKE ? OR gst_no LIKE ?)";
    $count_sql .= " AND (dealer_name LIKE ? OR company_name LIKE ? OR contact_person LIKE ? OR phone LIKE ? OR gst_no LIKE ?)";
    $like_term = '%' . $search_term . '%';
    $params[] = $like_term;
    $params[] = $like_term;
    $params[] = $like_term;
    $params[] = $like_term;
    $params[] = $like_term;
    $count_params[] = $like_term;
    $count_params[] = $like_term;
    $count_params[] = $like_term;
    $count_params[] = $like_term;
    $count_params[] = $like_term;
}

if ($filter_status !== 'All') {
    $sql .= " AND status = ?";
    $count_sql .= " AND status = ?";
    $params[] = $filter_status;
    $count_params[] = $filter_status;
}

$sql .= " ORDER BY id DESC LIMIT " . (int)$per_page . " OFFSET " . (int)$offset;

// Execute count query to get total records
$stmt_count = $pdo->prepare($count_sql);
$stmt_count->execute($count_params);
$total_records = $stmt_count->fetchColumn();
$total_pages = ceil($total_records / $per_page);

// Execute main query to get dealers for current page
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$dealers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// --- Block to fetch items for mapping ---
$all_items = [];
$mapped_item_ids = [];
if ($edit_mode) {
    $stmt_all_items = $pdo->prepare("SELECT id, item_name, hsn_code FROM items WHERE store_id = ? AND status = 'Active' ORDER BY item_name ASC");
    $stmt_all_items->execute([$_SESSION['store_id']]);
    $all_items = $stmt_all_items->fetchAll(PDO::FETCH_ASSOC);

    $stmt_mapped = $pdo->prepare("SELECT item_id FROM dealer_item_map WHERE dealer_id = ? AND store_id = ?");
    $stmt_mapped->execute([$dealer_to_edit['id'], $_SESSION['store_id']]);
    $mapped_item_ids = $stmt_mapped->fetchAll(PDO::FETCH_COLUMN, 0);
}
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
    <?php if ($can_manage_dealers): ?>
    <div class="col-md-4">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><?= $edit_mode ? 'Edit Dealer' : 'Add New Dealer' ?></h5>
            </div>
            <div class="card-body">
                <form id="dealerForm" action="_actions.php" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="<?= $edit_mode ? 'update_dealer' : 'add_dealer' ?>">
                    <?php if ($edit_mode): ?>
                        <input type="hidden" name="id" value="<?= $dealer_to_edit['id'] ?>">
                    <?php endif; ?>
                    
                    <div class="mb-3">
                        <label for="dealer_name" class="form-label">Dealer Name</label>
                        <input type="text" class="form-control" id="dealer_name" name="dealer_name" value="<?= htmlspecialchars($dealer_to_edit['dealer_name'] ?? '') ?>" required>
                    </div>
                     <div class="mb-3">
                        <label for="company_name" class="form-label">Company / Brand Name</label>
                        <input type="text" class="form-control" id="company_name" name="company_name" value="<?= htmlspecialchars($dealer_to_edit['company_name'] ?? '') ?>">
                    </div>
                    <div class="mb-3">
                        <label for="address" class="form-label">Address</label>
                        <textarea class="form-control" id="address" name="address"><?= htmlspecialchars($dealer_to_edit['address'] ?? '') ?></textarea>
                    </div>
                     <div class="mb-3">
                        <label for="contact_person" class="form-label">Contact Person</label>
                        <input type="text" class="form-control" id="contact_person" name="contact_person" value="<?= htmlspecialchars($dealer_to_edit['contact_person'] ?? '') ?>">
                    </div>
                     <div class="mb-3">
                        <label for="phone" class="form-label">Phone</label>
                        <input type="text" class="form-control" id="phone" name="phone" value="<?= htmlspecialchars($dealer_to_edit['phone'] ?? '') ?>">
                    </div>
                     <div class="mb-3">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" class="form-control" id="email" name="email" value="<?= htmlspecialchars($dealer_to_edit['email'] ?? '') ?>">
                    </div>

                    <hr><h6 class="mb-3">Tax & Licence Information</h6>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="gst_no" class="form-label">GST No.</label>
                            <input type="text" class="form-control" id="gst_no" name="gst_no" value="<?= htmlspecialchars($dealer_to_edit['gst_no'] ?? '') ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="dl_no" class="form-label">DL No.</label>
                            <input type="text" class="form-control" id="dl_no" name="dl_no" value="<?= htmlspecialchars($dealer_to_edit['dl_no'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="food_licence_no" class="form-label">Food Licence No.</label>
                        <input type="text" class="form-control" id="food_licence_no" name="food_licence_no" value="<?= htmlspecialchars($dealer_to_edit['food_licence_no'] ?? '') ?>">
                    </div>
                    <hr>
                    <h6 class="mb-3">Profile & Documents</h6>
                    <div class="mb-3">
                        <label for="profile_picture" class="form-label">Profile Picture</label>
                        <input type="file" class="form-control" id="profile_picture" name="profile_picture" accept="image/jpeg, image/png, image/gif">
                        <small class="text-muted">Allowed types: JPG, PNG, GIF. Max size: 2MB.</small>
                        <?php if ($edit_mode && !empty($dealer_to_edit['profile_picture'])): ?>
                            <div class="mt-2">
                                <img src="documents.php?type=dealer_profile&id=<?= $dealer_to_edit['id'] ?>" alt="Dealer Profile" style="max-height: 80px; border: 1px solid #ddd; padding: 5px;">
                                <small class="text-muted d-block">Current image.</small>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="mb-3">
                        <label for="status" class="form-label">Status</label>
                        <select class="form-select" id="status" name="status" required>
                            <option value="Active" <?= (($dealer_to_edit['status'] ?? '') == 'Active' || !$edit_mode) ? 'selected' : '' ?>>Active</option>
                            <option value="Inactive" <?= (($dealer_to_edit['status'] ?? '') == 'Inactive') ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>

                    <?php if ($edit_mode): ?>
                    <div class="mb-3">
                        <label for="items" class="form-label">Mapped Items / Products</label>
                        <select class="form-select" id="items" name="items[]" multiple="multiple">
                            <?php foreach($all_items as $item): ?>
                                <option value="<?= $item['id'] ?>" <?= in_array($item['id'], $mapped_item_ids) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($item['item_name']) ?> <?= $item['hsn_code'] ? '(' . htmlspecialchars($item['hsn_code']) . ')' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted">Select all products supplied by this dealer.</small>
                    </div>
                    <?php else: ?>
                    <div class="alert alert-info">Save the dealer first to map items.</div>
                    <?php endif; ?>

                    <button type="submit" class="btn btn-primary"><?= $edit_mode ? 'Update' : 'Add' ?></button>
                    <?php if ($edit_mode): ?>
                        <a href="master_dealer.php" class="btn btn-secondary">Cancel</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="col-md-<?= $can_manage_dealers ? '8' : '12' ?>">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">Dealer List</h5>
            </div>
            <div class="card-body">
                <form action="master_dealer.php" method="GET" class="mb-4 p-3 border rounded bg-light">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-<?= $can_manage_dealers ? '5' : '8' ?>">
                            <label for="search" class="form-label visually-hidden">Search</label>
                            <input type="text" name="search" id="search" class="form-control" placeholder="Search dealers..." value="<?= htmlspecialchars($search_term) ?>">
                        </div>
                        <?php if ($can_manage_dealers): ?>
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
                                <th>Dealer Name</th>
                                <th>Contact Person</th>
                                <th>Phone</th>
                                <th>GST No.</th>
                                <?php if ($can_manage_dealers): // Show Status column only if user can manage dealers ?>
                                <th>Status</th>
                                <?php endif; ?>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($dealers)): ?>
                                <tr><td colspan="6" class="text-center">No dealers found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($dealers as $dealer): ?>
                                <tr>
                                    <td><?= htmlspecialchars($dealer['dealer_name']) ?></td>
                                    <td><?= htmlspecialchars($dealer['contact_person']) ?></td>
                                    <td><?= htmlspecialchars($dealer['phone']) ?></td>
                                    <td><?= htmlspecialchars($dealer['gst_no']) ?></td>
                                    <?php if ($can_manage_dealers): ?>
                                    <td>
                                        <span class="badge bg-<?= $dealer['status'] == 'Active' ? 'success' : 'danger' ?>">
                                            <?= $dealer['status'] ?>
                                        </span>
                                    </td>
                                    <?php endif; ?>
                                    <td>
                                        <?php if ($can_manage_dealers): ?>
                                            <a href="master_dealer.php?edit_id=<?= $dealer['id'] ?>" class="btn btn-sm btn-info">
                                                <i class="fas fa-edit"></i> Edit
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($can_view_dealer_details || $can_manage_dealers): ?>
                                        <button class="btn btn-sm btn-secondary view-dealer-btn" data-id="<?= $dealer['id'] ?>">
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

<?php if ($edit_mode): ?>
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
$(document).ready(function() {
    var mappedItems = <?= json_encode($mapped_item_ids, JSON_NUMERIC_CHECK); ?>;
    $('#items').select2({
        placeholder: "Search and select items",
        allowClear: true
    }).val(mappedItems).trigger('change');
});
</script>
<?php endif; ?>

<div class="modal fade" id="viewDealerModal" tabindex="-1" aria-labelledby="viewDealerModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="viewDealerModalLabel">Dealer Details</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" id="viewDealerModalBody">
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
    // NEW: Client-side validation for profile picture
    const dealerForm = document.getElementById('dealerForm');
    const profilePictureInput = document.getElementById('profile_picture');

    if (dealerForm) {
        dealerForm.addEventListener('submit', function(event) {
            if (profilePictureInput.files.length > 0) {
                const file = profilePictureInput.files[0];
                const allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
                const maxSize = 2 * 1024 * 1024; // 2 MB

                if (!allowedTypes.includes(file.type)) {
                    alert('Invalid file type. Only JPG, PNG, and GIF are allowed.');
                    event.preventDefault();
                    profilePictureInput.value = ''; // Clear the input
                    return;
                }

                if (file.size > maxSize) {
                    alert('File is too large. Maximum size is 2 MB.');
                    event.preventDefault();
                    profilePictureInput.value = ''; // Clear the input
                    return;
                }
            }
        });
    }

    // Existing modal logic
    const viewDealerModalEl = document.getElementById('viewDealerModal');
    const viewDealerModal = new bootstrap.Modal(viewDealerModalEl);
    const modalBody = document.getElementById('viewDealerModalBody');

    document.querySelectorAll('.view-dealer-btn').forEach(button => {
        button.addEventListener('click', function() {
            const dealerId = this.dataset.id;
            modalBody.innerHTML = '<div class="text-center p-4"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div></div>';
            viewDealerModal.show();

            fetch(`view_dealer.php?id=${dealerId}`)
                .then(response => response.text())
                .then(html => {
                    modalBody.innerHTML = html;
                })
                .catch(error => {
                    console.error('Error fetching dealer details:', error);
                    modalBody.innerHTML = '<p class="text-center text-danger">Failed to load dealer details.</p>';
                });
        });
    });

    // Delegated event listener for the copy buttons inside the modal
    modalBody.addEventListener('click', function(event) {
        const button = event.target.closest('.copy-btn');
        if (button) {
            const targetId = button.dataset.target;
            const targetElement = document.getElementById(targetId);
            
            if (targetElement) {
                const textToCopy = targetElement.textContent.trim();
                navigator.clipboard.writeText(textToCopy).then(() => {
                    const originalIcon = button.innerHTML;
                    button.innerHTML = '<i class="fas fa-check text-success"></i>';
                    setTimeout(() => {
                        button.innerHTML = originalIcon;
                    }, 1500);
                }).catch(err => {
                    console.error('Failed to copy text: ', err);
                });
            }
        }
    });
});
</script>

<?php include 'templates/_footer.php'; ?>