<?php
// /cloudrx/store_admin/master_box_size.php
include 'templates/_header.php';

// Permission check for the new master
if (!has_permission('manage_box_sizes')) {
    echo "<div class='alert alert-danger'><strong>Access Denied:</strong> You do not have permission to view this page.</div>";
    include 'templates/_footer.php';
    exit();
}

// Handle Edit Request
$edit_mode = false;
$box_size_to_edit = null;
if (isset($_GET['edit_id'])) {
    $edit_id = $_GET['edit_id'];
    $stmt = $pdo->prepare("SELECT * FROM item_box_sizes WHERE id = ? AND store_id = ?");
    $stmt->execute([$edit_id, $_SESSION['store_id']]);
    $box_size_to_edit = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($box_size_to_edit) {
        $edit_mode = true;
    }
}

// Fetch all box sizes
$stmt = $pdo->prepare("SELECT * FROM item_box_sizes WHERE store_id = ? ORDER BY id DESC");
$stmt->execute([$_SESSION['store_id']]);
$box_sizes = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="row">
    <div class="col-md-4">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><?= $edit_mode ? 'Edit Box Size' : 'Add New Box Size' ?></h5>
            </div>
            <div class="card-body">
                <form action="_actions.php" method="POST">
                    <input type="hidden" name="action" value="<?= $edit_mode ? 'update_box_size' : 'add_box_size' ?>">
                    <?php if ($edit_mode): ?>
                        <input type="hidden" name="id" value="<?= $box_size_to_edit['id'] ?>">
                    <?php endif; ?>
                    
                    <div class="mb-3">
                        <label for="box_size_name" class="form-label">Box Size Name</label>
                        <input type="text" class="form-control" id="box_size_name" name="box_size_name" value="<?= htmlspecialchars($box_size_to_edit['box_size_name'] ?? '') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="box_size_details" class="form-label">Details (Optional)</label>
                        <textarea class="form-control" id="box_size_details" name="box_size_details" placeholder="e.g., 10 Strips x 10 Tablets"><?= htmlspecialchars($box_size_to_edit['box_size_details'] ?? '') ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label for="status" class="form-label">Status</label>
                        <select class="form-select" id="status" name="status" required>
                            <option value="Active" <?= (($box_size_to_edit['status'] ?? 'Active') == 'Active') ? 'selected' : '' ?>>Active</option>
                            <option value="Inactive" <?= (($box_size_to_edit['status'] ?? '') == 'Inactive') ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary"><?= $edit_mode ? 'Update' : 'Add' ?></button>
                    <?php if ($edit_mode): ?>
                        <a href="master_box_size.php" class="btn btn-secondary">Cancel</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>

   <div class="col-md-8">
    <div class="card">
        <div class="card-header">
            <h5 class="mb-0">Box Size List</h5>
        </div>
        <div class="card-body">
            <?php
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
                            <th>Box Size Name</th>
                            <th>Details</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($box_sizes as $box_size): ?>
                        <tr>
                            <td><?= htmlspecialchars($box_size['id']) ?></td>
                            <td><?= htmlspecialchars($box_size['box_size_name']) ?></td>
                            <td><?= htmlspecialchars($box_size['box_size_details']) ?></td>
                            <td>
                                <span class="badge bg-<?= $box_size['status'] == 'Active' ? 'success' : 'danger' ?>">
                                    <?= $box_size['status'] ?>
                                </span>
                            </td>
                            <td>
                                <a href="master_box_size.php?edit_id=<?= $box_size['id'] ?>" class="btn btn-sm btn-info">
                                    <i class="fas fa-edit"></i> Edit
                                </a>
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

<?php include 'templates/_footer.php'; ?>