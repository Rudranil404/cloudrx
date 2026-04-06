    <?php include '_header.php'; ?>

    <h1 class="mb-4">Bulk Upload Dealers</h1>
    <p>Use this page to upload a CSV file to add multiple dealers to a store at once.</p>

    <?php
    // Display standard success/error flash messages
    if (isset($_SESSION['message'])) {
        echo '<div class="alert alert-' . $_SESSION['msg_type'] . ' alert-dismissible fade show" role="alert">'
            . $_SESSION['message'] .
            '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
        unset($_SESSION['message']);
        unset($_SESSION['msg_type']);
    }

    // Display detailed validation errors from a failed upload
    if (isset($_SESSION['upload_errors'])) {
        echo '<div class="alert alert-danger"><strong>Please fix the following errors in your file:</strong><ul class="mb-0 mt-2">';
        foreach ($_SESSION['upload_errors'] as $error) {
            echo '<li>' . htmlspecialchars($error) . '</li>';
        }
        echo '</ul></div>';
        unset($_SESSION['upload_errors']);
    }

    // Get the store ID to make the dropdown "sticky"
    $selected_store = $_SESSION['upload_store_id'] ?? '';
    unset($_SESSION['upload_store_id']);
    ?>

    <div class="row">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">Dealer Upload Form</h5>
                </div>
                <div class="card-body">
                    <form action="_actions.php" method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="upload_dealers">
                        <div class="mb-3">
                            <label for="dealer_store_id" class="form-label">1. Select Store/Clinic*</label>
                            <select id="dealer_store_id" name="store_id" class="form-select" required>
                                <option value="" disabled <?= $selected_store == '' ? 'selected' : '' ?>>Choose a store...</option>
                                <?php
                                $stmt = $pdo->query("SELECT id, store_name FROM stores WHERE status = 'Active' ORDER BY store_name");
                                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                                    $is_selected = ($row['id'] == $selected_store) ? 'selected' : '';
                                    echo "<option value='{$row['id']}' {$is_selected}>" . htmlspecialchars($row['store_name']) . "</option>";
                                }
                                ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="dealer_file" class="form-label">2. Upload CSV File*</label>
                            
                            <input type="file" id="dealer_file" name="dealers_file" class="form-control" accept=".csv" required>
                        </div>
                        <div class="d-flex justify-content-between align-items-center">
                            <button type="submit" class="btn btn-primary">Upload Dealers</button>
                            <a href="templates/dealer_upload_template.csv" download class="btn btn-link">Download Template</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <?php include '_footer.php'; ?>