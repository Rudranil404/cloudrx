<?php
include '_header.php'; // Includes database connection and session check

// Fetch current super admin data
$super_admin_id = $_SESSION['super_admin_id'];
$stmt = $pdo->prepare("SELECT full_name, email FROM super_admins WHERE id = ?");
$stmt->execute([$super_admin_id]);
$admin_data = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$admin_data) {
    // Should ideally not happen if session is valid
    set_flash_message('Super Admin data not found.', 'danger');
    header('Location: dashboard.php');
    exit();
}
?>

<h2 class="mb-4">Edit Your Profile</h2>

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
        
        <div id="logout-message" class="alert alert-success" style="display: none;">
            Profile updated successfully! You will be logged out in <span id="countdown">1</span> seconds for security reasons.
        </div>


        <form action="_actions.php" method="POST">
            <input type="hidden" name="action" value="update_superadmin_profile">
            <input type="hidden" name="super_admin_id" value="<?= $super_admin_id ?>">

            <div class="mb-3">
                <label for="full_name" class="form-label">Full Name*</label>
                <input type="text" class="form-control" id="full_name" name="full_name" value="<?= htmlspecialchars($admin_data['full_name']) ?>" required>
            </div>

            <div class="mb-3">
                <label for="email" class="form-label">Email Address*(ID)</label>
                <input type="email" class="form-control" id="email" name="email" value="<?= htmlspecialchars($admin_data['email']) ?>" required>
            </div>

            <hr>

            <div class="mb-3">
                <label for="current_password" class="form-label">Current Password*</label>
                <input type="password" class="form-control" id="current_password" name="current_password" required>
                <div class="form-text text-white">To save changes, you must enter your current password.</div>
            </div>


            <div class="d-grid">
                <button type="submit" class="btn btn-primary">Update Profile</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.has('update') && urlParams.get('update') === 'success') {
        const logoutMessageDiv = document.getElementById('logout-message');
        const countdownSpan = document.getElementById('countdown');
        logoutMessageDiv.style.display = 'block';

        let seconds = 1;
        const interval = setInterval(() => {
            seconds--;
            countdownSpan.textContent = seconds;
            if (seconds <= 0) {
                clearInterval(interval);
                window.location.href = '_actions.php?action=logout';
            }
        }, 1000);
    }
});
</script>

<?php include '_footer.php'; ?>