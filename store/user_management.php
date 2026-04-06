<?php
// /cloudrx/store_admin/user_management.php
include 'templates/_header.php';

// --- Permission Check ---
$can_manage_users = has_permission('manage_users');
$can_view_user_details = has_permission('view_user_details');
$has_any_permission = $can_manage_users || $can_view_user_details;

if (!$has_any_permission) {
    echo "<div class='alert alert-danger'><strong>Access Denied:</strong> You do not have permission to perform this action.</div>";
    include 'templates/_footer.php';
    exit();
}

// Fetch active branches for the dropdown
$stmt_branches = $pdo->prepare("SELECT id, branch_name FROM branches WHERE store_id = ? AND is_active = 1");
$stmt_branches->execute([$_SESSION['store_id']]);
$branches = $stmt_branches->fetchAll(PDO::FETCH_ASSOC);

// Fetch active roles for the dropdown
$stmt_roles = $pdo->prepare("SELECT id, role_name FROM roles WHERE store_id = ? AND status = 'Active'");
$stmt_roles->execute([$_SESSION['store_id']]);
$roles = $stmt_roles->fetchAll(PDO::FETCH_ASSOC);

// --- FILTERING LOGIC ---
$search_term = $_GET['search'] ?? '';
$filter_status = $_GET['status'] ?? 'Active'; // Default to 'Active'

$sql = "
    SELECT u.*, b.branch_name, r.role_name
    FROM store_users u
    LEFT JOIN branches b ON u.branch_id = b.id
    LEFT JOIN roles r ON u.role_id = r.id
    WHERE u.store_id = ?
";
$params = [$_SESSION['store_id']];

if (!empty($search_term)) {
    $sql .= " AND (u.full_name LIKE ? OR u.email LIKE ?)";
    $params[] = '%' . $search_term . '%';
    $params[] = '%' . $search_term . '%';
}

if ($can_manage_users && $filter_status !== 'All') {
    $sql .= " AND u.is_active = ?";
    $params[] = ($filter_status === 'Active') ? 1 : 0;
} elseif (!$can_manage_users) {
    // If user cannot manage, they can only see active users
    $sql .= " AND u.is_active = 1";
}

$sql .= " ORDER BY u.full_name ASC";
$stmt_users = $pdo->prepare($sql);
$stmt_users->execute($params);
$users = $stmt_users->fetchAll(PDO::FETCH_ASSOC);


// Handle Edit Request
$edit_mode = false;
$user_to_edit = null;
if(isset($_GET['edit_id']) && $can_manage_users) {
    $edit_id = $_GET['edit_id'];
    $stmt = $pdo->prepare("SELECT * FROM store_users WHERE id = ? AND store_id = ?");
    $stmt->execute([$edit_id, $_SESSION['store_id']]);
    $user_to_edit = $stmt->fetch(PDO::FETCH_ASSOC);
    if($user_to_edit) $edit_mode = true;
}
?>
<?php 
// /cloudrx/store_admin/dashboard.php


// START: Add this block to show the indicator
// This variable is set in _header.php
if ($is_initial_stock_pending) : 
?>
    <div class="alert alert-warning" role="alert">
      <h4 class="alert-heading">⚠️ Initial Stock Upload is Active!</h4>
      <p>Your store is currently in the initial stock upload mode. You must complete this process before using the regular purchase features.</p>
      <hr>
      <p class="mb-0">Click here to go to the <a href="remaining_stock_entry.php" class="alert-link">Remaining Stock Entry</a> page.</p>
    </div>
<?php endif; 
// END: End of the new block
?>

<div class="row">
    <?php if ($can_manage_users): ?>
    <div class="col-md-4">
        <div class="card">
            <div class="card-header"><h5 class="mb-0"><?= $edit_mode ? 'Edit User' : 'Create New User' ?></h5></div>
            <div class="card-body">
                <form action="_actions.php" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="<?= $edit_mode ? 'update_user' : 'add_user' ?>">
                    <?php if($edit_mode) echo "<input type='hidden' name='id' value='{$user_to_edit['id']}'>"; ?>

                    <div class="mb-3">
                        <label for="full_name" class="form-label">Full Name</label>
                        <input type="text" name="full_name" id="full_name" class="form-control" value="<?= htmlspecialchars($user_to_edit['full_name'] ?? '') ?>" required>
                    </div>
                     <div class="mb-3">
                        <label for="address" class="form-label">Address</label>
                        <textarea name="address" id="address" class="form-control" rows="3"><?= htmlspecialchars($user_to_edit['address'] ?? '') ?></textarea>
                    </div>
                     <div class="mb-3">
                        <label for="mobile_no" class="form-label">Mobile No.</label>
                        <input type="text" name="mobile_no" id="mobile_no" class="form-control" value="<?= htmlspecialchars($user_to_edit['mobile_no'] ?? '') ?>">
                    </div>
                     <div class="mb-3">
                        <label for="qualification" class="form-label">Qualification</label>
                        <input type="text" name="qualification" id="qualification" class="form-control" value="<?= htmlspecialchars($user_to_edit['qualification'] ?? '') ?>">
                    </div>
                     <div class="mb-3">
                        <label for="salary" class="form-label">Salary</label>
                        <input type="number" step="0.01" name="salary" id="salary" class="form-control" value="<?= htmlspecialchars($user_to_edit['salary'] ?? '0.00') ?>">
                    </div>
                     <div class="mb-3">
                        <label for="pan_no" class="form-label">PAN No.</label>
                        <input type="text" name="pan_no" id="pan_no" class="form-control" value="<?= htmlspecialchars($user_to_edit['pan_no'] ?? '') ?>">
                    </div>

                    <hr>
                    <h6 class="mb-3">Bank Details</h6>
                    <div class="mb-3">
                        <label for="account_holder_name" class="form-label">Account Holder Name</label>
                        <input type="text" name="account_holder_name" id="account_holder_name" class="form-control" value="<?= htmlspecialchars($user_to_edit['account_holder_name'] ?? '') ?>">
                    </div>
                    <div class="row">
                         <div class="col-md-6 mb-3">
                            <label for="bank_name" class="form-label">Bank Name</label>
                            <input type="text" name="bank_name" id="bank_name" class="form-control" value="<?= htmlspecialchars($user_to_edit['bank_name'] ?? '') ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="account_no" class="form-label">Account No.</label>
                            <input type="text" name="account_no" id="account_no" class="form-control" value="<?= htmlspecialchars($user_to_edit['account_no'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="ifsc_code" class="form-label">IFSC Code</label>
                            <input type="text" name="ifsc_code" id="ifsc_code" class="form-control" value="<?= htmlspecialchars($user_to_edit['ifsc_code'] ?? '') ?>">
                        </div>
                         <div class="col-md-6 mb-3">
                            <label for="bank_branch" class="form-label">Branch</label>
                            <input type="text" name="bank_branch" id="bank_branch" class="form-control" value="<?= htmlspecialchars($user_to_edit['bank_branch'] ?? '') ?>">
                        </div>
                    </div>
                    <hr>
                    <h6 class="mb-3">Documents</h6>
                    <div class="mb-3">
                        <label for="profile_picture" class="form-label">Profile Picture</label>
                        <input type="file" name="profile_picture" id="profile_picture" class="form-control" accept="image/*">
                         <?php if ($edit_mode && !empty($user_to_edit['profile_picture'])): ?>
                            <div class="mt-2">
                                <img src="documents.php?type=user_profile&id=<?= $user_to_edit['id'] ?>" alt="Profile Picture" style="max-height: 80px; border: 1px solid #ddd; padding: 5px;">
                                <small class="text-muted d-block">Current image.</small>
                            </div>
                        <?php endif; ?>
                    </div>
                     <div class="mb-3">
                        <label for="pan_doc" class="form-label">PAN Card Document</label>
                        <input type="file" name="pan_doc" id="pan_doc" class="form-control">
                        <?php if ($edit_mode && !empty($user_to_edit['pan_doc'])): ?>
                             <div class="mt-2"><a href="documents.php?type=user_pan_doc&id=<?= $user_to_edit['id'] ?>" target="_blank">View Current Document</a></div>
                        <?php endif; ?>
                    </div>
                     <div class="mb-3">
                        <label for="address_doc" class="form-label">Address Proof</label>
                        <input type="file" name="address_doc" id="address_doc" class="form-control">
                        <?php if ($edit_mode && !empty($user_to_edit['address_doc'])): ?>
                             <div class="mt-2"><a href="documents.php?type=user_address_doc&id=<?= $user_to_edit['id'] ?>" target="_blank">View Current Document</a></div>
                        <?php endif; ?>
                    </div>
                    <div class="mb-3">
                        <label for="id_proof_doc" class="form-label">ID Proof</label>
                        <input type="file" name="id_proof_doc" id="id_proof_doc" class="form-control">
                        <?php if ($edit_mode && !empty($user_to_edit['id_proof_doc'])): ?>
                             <div class="mt-2"><a href="documents.php?type=user_id_proof&id=<?= $user_to_edit['id'] ?>" target="_blank">View Current Document</a></div>
                        <?php endif; ?>
                    </div>
                    <hr>
                    <div class="mb-3">
                        <label for="remarks" class="form-label">Remarks</label>
                        <textarea name="remarks" id="remarks" class="form-control" rows="3"><?= htmlspecialchars($user_to_edit['remarks'] ?? '') ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" name="email" id="email" class="form-control" value="<?= htmlspecialchars($user_to_edit['email'] ?? '') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="password" class="form-label">Password</label>
                        <input type="password" name="password" id="password" class="form-control" <?= $edit_mode ? '' : 'required' ?>>
                        <?php if($edit_mode) echo "<small class='text-muted'>Leave blank to keep current password.</small>"; ?>
                    </div>
                    <div class="mb-3">
                        <label for="role_id" class="form-label">Role</label>
                        <select name="role_id" id="role_id" class="form-select" required>
                            <option value="">-- Select Role --</option>
                            <?php foreach($roles as $role): ?>
                                <option value="<?= $role['id'] ?>" <?= (($user_to_edit['role_id'] ?? '') == $role['id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($role['role_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="branch_id" class="form-label">Branch</label>
                        <select name="branch_id" id="branch_id" class="form-select">
                            <option value="">-- No Branch --</option>
                            <?php foreach($branches as $branch) echo "<option value='{$branch['id']}' ".((($user_to_edit['branch_id'] ?? '') == $branch['id']) ? 'selected' : '').">".htmlspecialchars($branch['branch_name'])."</option>"; ?>
                        </select>
                    </div>
                     <div class="mb-3">
                        <label for="is_active" class="form-label">Status</label>
                        <select class="form-select" id="is_active" name="is_active" required>
                            <option value="1" <?= (($user_to_edit['is_active'] ?? '1') == '1') ? 'selected' : '' ?>>Active</option>
                            <option value="0" <?= (($user_to_edit['is_active'] ?? '') == '0') ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary"><?= $edit_mode ? 'Update User' : 'Create User' ?></button>
                     <?php if ($edit_mode): ?>
                        <a href="user_management.php" class="btn btn-secondary">Cancel</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="col-lg-<?= $can_manage_users ? '8' : '12' ?>">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">User List</h5>
            </div>
            <div class="card-body">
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
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Role</th>
                                <th>Branch</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $user): ?>
                                <tr>
                                    <td><?= htmlspecialchars($user['full_name']) ?><br><small class="text-muted"><?= htmlspecialchars($user['email']) ?></small></td>
                                    <td><?= htmlspecialchars($user['role_name'] ?? 'N/A') ?></td>
                                    <td><?= htmlspecialchars($user['branch_name'] ?? 'N/A') ?></td>
                                    <td><span class="badge bg-<?= $user['is_active'] ? 'success' : 'danger' ?>"><?= $user['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                                    <td>
                                        <button class="btn btn-sm btn-info view-user-btn" data-id="<?= $user['id'] ?>"><i class="fas fa-eye"></i> View</button>
                                        <?php if ($can_manage_users): ?>
                                            <a href="user_management.php?edit_id=<?= $user['id'] ?>" class="btn btn-sm btn-warning"><i class="fas fa-edit"></i> Edit</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="viewUserModal" tabindex="-1" aria-labelledby="viewUserModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="viewUserModalLabel">User Details</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" id="viewUserModalBody">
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
    const viewUserModalEl = document.getElementById('viewUserModal');
    const viewUserModal = new bootstrap.Modal(viewUserModalEl);
    const modalBody = document.getElementById('viewUserModalBody');

    document.querySelectorAll('.view-user-btn').forEach(button => {
        button.addEventListener('click', function() {
            const userId = this.dataset.id;
            modalBody.innerHTML = '<p class="text-center">Loading...</p>';
            viewUserModal.show();

            fetch(`view_user.php?id=${userId}`)
                .then(response => response.text())
                .then(html => {
                    modalBody.innerHTML = html;
                })
                .catch(error => {
                    console.error('Error fetching user details:', error);
                    modalBody.innerHTML = '<p class="text-center text-danger">Failed to load user details.</p>';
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