<?php include '_header.php'; ?>

<h1 class="mb-4">Bulk Upload Items / Products</h1>

<?php
// Display standard success/error messages
if (isset($_SESSION['message'])) {
    echo '<div class="alert alert-' . $_SESSION['msg_type'] . ' alert-dismissible fade show" role="alert">'
        . $_SESSION['message'] .
        '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
    unset($_SESSION['message']);
    unset($_SESSION['msg_type']);
}

// NEW: Display detailed validation errors
if (isset($_SESSION['upload_errors'])) {
    echo '<div class="alert alert-danger"><strong>Validation Errors:</strong><ul class="mb-0">';
    foreach ($_SESSION['upload_errors'] as $error) {
        echo '<li>' . htmlspecialchars($error) . '</li>';
    }
    echo '</ul></div>';
    unset($_SESSION['upload_errors']);
}

// NEW: Get the store ID for the sticky dropdown
$selected_store = $_SESSION['upload_store_id'] ?? '';
unset($_SESSION['upload_store_id']);
?>

<div class="row">
    <div class="col-md-6 mb-4">
        <div class="card h-100">
            <div class="card-header">
                <h5 class="mb-0">Bulk Upload Items / Products</h5>
            </div>
            <div class="card-body d-flex flex-column">
                <p class="card-text">Upload a CSV file to add multiple items to a store at once.</p>
                <form action="_actions.php" method="POST" enctype="multipart/form-data" class="mt-auto">
                    <input type="hidden" name="action" value="upload_items">
                    
                    <div class="mb-3">
                        <label for="item_store_id" class="form-label">1. Select Store/Clinic*</label>
                        <select id="item_store_id" name="store_id" class="form-select" required>
                            <option value="" disabled <?= $selected_store == '' ? 'selected' : '' ?>>Choose a store...</option>
                            <?php
                            $stmt = $pdo->query("SELECT id, store_name FROM stores WHERE status = 'Active' ORDER BY store_name");
                            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                                // Make the dropdown sticky
                                $is_selected = ($row['id'] == $selected_store) ? 'selected' : '';
                                echo "<option value='{$row['id']}' {$is_selected}>" . htmlspecialchars($row['store_name']) . "</option>";
                            }
                            ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="item_file" class="form-label">2. Upload CSV File*</label>
                        <input type="file" id="item_file" name="items_file" class="form-control" accept=".csv" required>
                    </div>

                    <div class="d-flex justify-content-between align-items-center">
                        <button type="submit" class="btn btn-primary">Upload</button>
                        <a href="templates/item_upload_template.csv" download class="btn btn-link">Download Template</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-md-6 mb-4">
        </div>
</div>

<?php include '_footer.php'; ?>