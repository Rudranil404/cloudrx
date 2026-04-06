<?php
include '_header.php';

// 1. Get the store ID from the URL and validate it
$store_id = $_GET['id'] ?? 0;
if (!$store_id) {
    echo "<div class='alert alert-danger'>Invalid Store ID.</div>";
    include '_footer.php';
    exit();
}

// 2. Fetch the store's current data from the database
$stmt = $pdo->prepare("SELECT * FROM stores WHERE id = ?");
$stmt->execute([$store_id]);
$store = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$store) {
    echo "<div class='alert alert-danger'>Store not found.</div>";
    include '_footer.php';
    exit();
}
?>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap">
    <h2 class="mb-0">
        Edit Store: <?= htmlspecialchars($store['store_name']) ?>
        <span class="badge bg-<?= $store['status'] == 'Active' ? 'success' : 'danger' ?> align-middle fs-6 ms-2">
            <?= htmlspecialchars($store['status']) ?>
        </span>
    </h2>
    <div class="d-flex gap-2">
        <form action="_actions.php" method="POST" class="d-inline">
            <input type="hidden" name="action" value="login_as_store">
            <input type="hidden" name="id" value="<?= $store['id'] ?>">
            <button type="submit" class="btn btn-info"><i class="fas fa-sign-in-alt me-2"></i>Login as Store</button>
        </form>
        <?php
            $toggle_action = $store['status'] == 'Active' ? 'Deactivate' : 'Activate';
            $toggle_icon = $store['status'] == 'Active' ? 'fa-toggle-off' : 'fa-toggle-on';
            $toggle_btn_class = $store['status'] == 'Active' ? 'btn-secondary' : 'btn-success';
        ?>
        <a href="_actions.php?action=toggle_store_status&id=<?= $store['id'] ?>" class="btn <?= $toggle_btn_class ?>" onclick="return confirm('Are you sure you want to <?= strtolower($toggle_action) ?> this store?')">
            <i class="fas <?= $toggle_icon ?> me-2"></i><?= $toggle_action ?> Store
        </a>
    </div>
    </div>
<div class="card">
    <div class="card-body">
        <form action="_actions.php" method="POST">
            <input type="hidden" name="action" value="update_store">
            <input type="hidden" name="store_id" value="<?= $store['id'] ?>">

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">Store Name*</label>
                    <input type="text" name="store_name" class="form-control" value="<?= htmlspecialchars($store['store_name']) ?>" required>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">Email ID (Login)*</label>
                    <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($store['email']) ?>" required>
                </div>
                <div class="col-md-12 mb-3">
                    <label class="form-label">Address*</label>
                    <textarea name="address" class="form-control" required rows="2"><?= htmlspecialchars($store['address']) ?></textarea>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">Country*</label>
                    <input type="text" name="country" class="form-control" value="<?= htmlspecialchars($store['country']) ?>" required>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">Phone No*</label>
                    <input type="text" name="phone_no" class="form-control" value="<?= htmlspecialchars($store['phone_no']) ?>" required>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">Password</label>
                    <input type="password" name="password" class="form-control" minlength="8" placeholder="Leave blank to keep current password">
                    <div class="form-text">Enter a new password only if you want to change it.</div>
                </div>
                
                <div class="col-md-6 mb-3">
                    <label class="form-label">Max Number of Branches (Branch Limit)</label>
                    <input type="number" name="branch_limit" class="form-control" value="<?= htmlspecialchars($store['branch_limit'] ?? '') ?>" min="1" placeholder="Leave blank for unlimited">
                </div>
                <div class="col-md-4 mb-3">
                    <label class="form-label">Expiry Date*</label>
                    <input type="date" name="exp_date" class="form-control" value="<?= htmlspecialchars($store['exp_date']) ?>" required>
                </div>
                 <div class="col-md-4 mb-3">
                    <label class="form-label">1st Warning Date*</label>
                    <input type="date" name="warning_1_date" class="form-control" value="<?= htmlspecialchars($store['warning_1_date']) ?>" required>
                </div>
                 <div class="col-md-4 mb-3">
                    <label class="form-label">2nd Warning Date*</label>
                    <input type="date" name="warning_2_date" class="form-control" value="<?= htmlspecialchars($store['warning_2_date']) ?>" required>
                </div>
            </div>

            <div class="mt-3">
                <a href="stores.php" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Update Store</button>
            </div>
        </form>
    </div>
</div>

<?php include '_footer.php'; ?>