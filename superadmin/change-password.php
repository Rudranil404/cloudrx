<?php include '_header.php'; ?>

<div class="container" style="max-width: 600px;">
    <h2 class="mb-4">Change Your Password</h2>

    <div class="card">
        <div class="card-body">
            <?php
                // Display success or error messages from the session
                if (isset($_SESSION['message'])) {
                    $message = $_SESSION['message'];
                    $type = $_SESSION['msg_type'] ?? 'info';
                    echo "<div class='alert alert-{$type}'>{$message}</div>";
                    unset($_SESSION['message']);
                    unset($_SESSION['msg_type']);
                }
            ?>

            <form action="_actions.php" method="POST">
                <input type="hidden" name="action" value="change_password">

                <div class="mb-3">
                    <label for="current_password" class="form-label">Current Password*</label>
                    <input type="password" class="form-control" id="current_password" name="current_password" required>
                </div>

                <div class="mb-3">
                    <label for="new_password" class="form-label">New Password*</label>
                    <input type="password" class="form-control" id="new_password" name="new_password" required minlength="8">
                    <div class="form-text text-white">Password must be at least 8 characters long.</div>
                </div>

                <div class="mb-3">
                    <label for="confirm_new_password" class="form-label">Re-enter New Password*</label>
                    <input type="password" class="form-control" id="confirm_new_password" name="confirm_new_password" required minlength="8">
                </div>

                <div class="d-grid">
                    <button type="submit" class="btn btn-primary">Update Password</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include '_footer.php'; ?>