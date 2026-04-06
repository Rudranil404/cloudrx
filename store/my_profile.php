<?php
// /cloudrx/store_admin/my_profile.php

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// CORRECTED: The path now correctly points to the config directory.
require_once __DIR__ . '/../config/database.php';

// Security Check: Ensure a user is logged in
if (!isset($_SESSION['store_id'])) {
    http_response_code(403);
    exit('Access Denied.');
}

$user_type = $_GET['user_type'] ?? null;
$user_data = null;
$edit_mode = isset($_GET['edit']);

// Determine the default profile image path
$default_user_icon = 'assets/images/default-user.png'; // A path to a default user icon

if ($user_type === 'admin') {
    $store_id = $_SESSION['store_id'];
    $stmt = $pdo->prepare("SELECT id, store_name AS full_name, email, phone_no AS mobile_no, address, status, logo_path AS profile_picture FROM stores WHERE id = ?");
    $stmt->execute([$store_id]);
    $user_data = $stmt->fetch(PDO::FETCH_ASSOC);
    $user_data['type'] = 'Store Admin';
    $user_data['remarks'] = ''; // Admins don't have a remarks field in the current schema
    $user_data['branch_name'] = 'N/A';
    $user_data['role_name'] = 'Admin';
    $user_data['is_active'] = $user_data['status'] === 'Active' ? 1 : 0;
    // Set image path for admin
    $profile_image_src = !empty($user_data['profile_picture']) ? 'documents.php?type=logo_path' : $default_user_icon;

} elseif ($user_type === 'user' && isset($_SESSION['user_id'])) {
    $user_id = $_SESSION['user_id'];
    $store_id = $_SESSION['store_id'];
    $stmt = $pdo->prepare("
        SELECT u.*, b.branch_name, r.role_name
        FROM store_users u
        LEFT JOIN branches b ON u.branch_id = b.id
        LEFT JOIN roles r ON u.role_id = r.id
        WHERE u.id = ? AND u.store_id = ?
    ");
    $stmt->execute([$user_id, $store_id]);
    $user_data = $stmt->fetch(PDO::FETCH_ASSOC);
    $user_data['type'] = 'Store User';
    // Set image path for user
    $profile_image_src = !empty($user_data['profile_picture']) ? 'documents.php?type=user_profile&id=' . $user_data['id'] : $default_user_icon;
}

if (!$user_data) {
    http_response_code(404);
    exit('User profile not found.');
}
?>

<style>
    /* Custom styles for the profile card view */
    .profile-card {
        background-color: #f0f4f9;
        border-radius: 10px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        font-family: Arial, sans-serif;
    }
    .profile-banner {
        height: 120px;
        background-image: url('assets/images/image_03188a.jpg');
        background-size: cover;
        background-position: center;
        border-top-left-radius: 10px;
        border-top-right-radius: 10px;
        position: relative;
    }
    .profile-img-container {
        position: absolute;
        bottom: -50px;
        left: 20px;
        width: 150px;
        height: 150px;
        border-radius: 50%;
        border: 4px solid #fff;
        overflow: hidden;
        background-color: #fff;
        box-shadow: 0 2px 8px rgba(0,0,0,0.2);
    }
    .profile-img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    .profile-name {
        margin-top: 60px;
        margin-bottom: 5px;
        font-size: 1.5rem;
        font-weight: bold;
    }
    .profile-details {
        padding: 20px;
    }
    .profile-meta-item {
        font-size: 0.9rem;
        color: #555;
    }
    .detail-section {
        border-top: 1px solid #ddd;
        padding-top: 15px;
        margin-top: 15px;
    }
    .detail-label {
        font-weight: bold;
        color: #333;
    }
    .detail-value {
        color: #555;
        word-wrap: break-word;
        word-break: break-all;
    }
    .copy-btn {
        margin-left: 5px;
    }

    /* New styles for edit mode profile picture */
    .profile-img-edit-container {
        position: relative;
        width: 150px;
        height: 150px;
        border-radius: 50%;
        cursor: pointer;
        margin: 10px auto;
        border: 4px solid #fff;
        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    }
    .profile-img-edit-overlay {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background-color: rgba(0, 0, 0, 0.4);
        color: white;
        display: flex;
        justify-content: center;
        align-items: center;
        border-radius: 50%;
        opacity: 0;
        transition: opacity 0.3s ease;
    }
    .profile-img-edit-container:hover .profile-img-edit-overlay {
        opacity: 1;
    }

</style>

<div class="profile-card">
    <div class="profile-banner">
        <?php if (!$edit_mode): // FIX: Only show the banner image when NOT in edit mode ?>
        <div class="profile-img-container">
            <img src="<?= $profile_image_src ?>" alt="Profile Picture" class="profile-img" id="profileImage">
        </div>
        <?php endif; ?>
    </div>
    
    <div class="profile-details">
        <?php if (!$edit_mode): // FIX: Only show this header block when NOT in edit mode ?>
        <div class="d-flex justify-content-between align-items-center">
             <div>
                <h4 class="profile-name"><?= htmlspecialchars($user_data['full_name']) ?></h4>
                <p class="profile-meta-item">
                    <?= htmlspecialchars($user_data['role_name'] ?? 'N/A') ?> &bull; 
                    <?= htmlspecialchars($user_data['branch_name'] ?? 'N/A') ?>
                </p>
            </div>
            <div>
                <a href="?user_type=<?= $user_type ?>&edit=1" class="btn btn-outline-primary btn-sm">
                    <i class="fas fa-pencil-alt"></i> Edit Profile
                </a>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($edit_mode): ?>
            <form action="_actions.php" method="POST" enctype="multipart/form-data" class="mt-4">
                <input type="hidden" name="action" value="update_my_profile">
                <input type="hidden" name="user_type" value="<?= $user_type ?>">
                <input type="hidden" name="id" value="<?= $user_data['id'] ?>">

                <div class="text-center mb-4">
                    <label for="profile_picture" class="form-label d-block">Profile Picture</label>
                    <div class="profile-img-edit-container" onclick="document.getElementById('profile_picture').click();">
                        <img src="<?= $profile_image_src ?>" alt="Profile Preview" class="profile-img" id="imagePreview">
                        <div class="profile-img-edit-overlay">
                            <i class="fas fa-camera fa-2x"></i>
                        </div>
                    </div>
                    <input type="file" name="profile_picture" id="profile_picture" class="d-none" accept="image/png, image/jpeg, image/gif">
                    <small class="text-muted">Click image to upload a new one.</small>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="full_name" class="form-label">Full Name</label>
                        <input type="text" name="full_name" id="full_name" class="form-control" value="<?= htmlspecialchars($user_data['full_name']) ?>" required>
                    </div>
                    <?php if ($user_data['type'] === 'Store User'): ?>
                    <div class="col-md-6 mb-3">
                        <label for="qualification" class="form-label">Qualification</label>
                        <input type="text" name="qualification" id="qualification" class="form-control" value="<?= htmlspecialchars($user_data['qualification'] ?? '') ?>">
                    </div>
                    <?php endif; ?>
                    <div class="col-md-6 mb-3">
                        <label for="mobile_no" class="form-label">Mobile No.</label>
                        <input type="text" name="mobile_no" id="mobile_no" class="form-control" value="<?= htmlspecialchars($user_data['mobile_no'] ?? '') ?>">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="address" class="form-label">Address</label>
                        <textarea name="address" id="address" class="form-control" rows="2"><?= htmlspecialchars($user_data['address'] ?? '') ?></textarea>
                    </div>
                     <div class="col-md-6 mb-3">
                         <label for="remarks" class="form-label">Remarks</label>
                         <textarea name="remarks" id="remarks" class="form-control" rows="2"><?= htmlspecialchars($user_data['remarks'] ?? '') ?></textarea>
                     </div>
                </div>

                <?php if ($user_data['type'] === 'Store User'): ?>
                <h6 class="border-bottom pb-2 mt-3 mb-3">Bank Details</h6>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="account_holder_name" class="form-label">Account Holder Name</label>
                        <input type="text" name="account_holder_name" id="account_holder_name" class="form-control" value="<?= htmlspecialchars($user_data['account_holder_name'] ?? '') ?>">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="bank_name" class="form-label">Bank Name</label>
                        <input type="text" name="bank_name" id="bank_name" class="form-control" value="<?= htmlspecialchars($user_data['bank_name'] ?? '') ?>">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="account_no" class="form-label">Account No.</label>
                        <input type="text" name="account_no" id="account_no" class="form-control" value="<?= htmlspecialchars($user_data['account_no'] ?? '') ?>">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="ifsc_code" class="form-label">IFSC Code</label>
                        <input type="text" name="ifsc_code" id="ifsc_code" class="form-control" value="<?= htmlspecialchars($user_data['ifsc_code'] ?? '') ?>">
                    </div>
                </div>
                <?php endif; ?>

                <div class="text-end mt-4">
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                    <a href="my_profile.php?user_type=<?= $user_type ?>" class="btn btn-secondary">Cancel</a>
                </div>
            </form>

        <?php else: ?>
            <div class="detail-section">
                <h6 class="detail-label">Contact Information</h6>
                <div class="row">
                    <div class="col-sm-6 mb-2">
                        <div class="detail-label">Email:</div>
                        <span class="detail-value" id="email-value"><?= htmlspecialchars($user_data['email']) ?></span>
                        <button class="btn btn-sm btn-outline-secondary copy-btn" data-target="email-value"><i class="fas fa-copy"></i></button>
                    </div>
                    <div class="col-sm-6 mb-2">
                        <div class="detail-label">Mobile No:</div>
                        <span class="detail-value" id="mobile-no-value"><?= htmlspecialchars($user_data['mobile_no'] ?? 'N/A') ?></span>
                        <button class="btn btn-sm btn-outline-secondary copy-btn" data-target="mobile-no-value"><i class="fas fa-copy"></i></button>
                    </div>
                    <div class="col-12 mb-2">
                        <div class="detail-label">Address:</div>
                        <span class="detail-value" id="address-value"><?= nl2br(htmlspecialchars($user_data['address'] ?? 'N/A')) ?></span>
                        <button class="btn btn-sm btn-outline-secondary copy-btn" data-target="address-value"><i class="fas fa-copy"></i></button>
                    </div>
                </div>
            </div>
            
            <?php if ($user_data['type'] === 'Store User'): ?>
            <div class="detail-section">
                <h6 class="detail-label">Employment & Personal Details</h6>
                <div class="row">
                    <div class="col-sm-6 mb-2">
                        <div class="detail-label">Qualification:</div>
                        <span class="detail-value" id="qualification-value"><?= htmlspecialchars($user_data['qualification'] ?? 'N/A') ?></span>
                        <button class="btn btn-sm btn-outline-secondary copy-btn" data-target="qualification-value"><i class="fas fa-copy"></i></button>
                    </div>
                    <div class="col-sm-6 mb-2">
                        <div class="detail-label">Salary:</div>
                        <span class="detail-value" id="salary-value">₹<?= number_format($user_data['salary'] ?? 0, 2) ?></span>
                        <button class="btn btn-sm btn-outline-secondary copy-btn" data-target="salary-value"><i class="fas fa-copy"></i></button>
                    </div>
                    <div class="col-sm-6 mb-2">
                        <div class="detail-label">PAN No:</div>
                        <span class="detail-value" id="pan-no-value"><?= htmlspecialchars($user_data['pan_no'] ?? 'N/A') ?></span>
                        <button class="btn btn-sm btn-outline-secondary copy-btn" data-target="pan-no-value"><i class="fas fa-copy"></i></button>
                    </div>
                    <div class="col-12 mb-2">
                        <div class="detail-label">Remarks:</div>
                        <span class="detail-value" id="remarks-value"><?= nl2br(htmlspecialchars($user_data['remarks'] ?? 'N/A')) ?></span>
                        <button class="btn btn-sm btn-outline-secondary copy-btn" data-target="remarks-value"><i class="fas fa-copy"></i></button>
                    </div>
                </div>
            </div>
            
            <div class="detail-section">
                <h6 class="detail-label">Bank Details</h6>
                <div class="row">
                    <div class="col-12 mb-2">
                        <div class="detail-label">Account Holder:</div>
                        <span class="detail-value" id="account-holder-value"><?= htmlspecialchars($user_data['account_holder_name'] ?? 'N/A') ?></span>
                        <button class="btn btn-sm btn-outline-secondary copy-btn" data-target="account-holder-value"><i class="fas fa-copy"></i></button>
                    </div>
                    <div class="col-sm-6 mb-2">
                        <div class="detail-label">Bank Name:</div>
                        <span class="detail-value" id="bank-name-value"><?= htmlspecialchars($user_data['bank_name'] ?? 'N/A') ?></span>
                        <button class="btn btn-sm btn-outline-secondary copy-btn" data-target="bank-name-value"><i class="fas fa-copy"></i></button>
                    </div>
                    <div class="col-sm-6 mb-2">
                        <div class="detail-label">Account No:</div>
                        <span class="detail-value" id="account-no-value"><?= htmlspecialchars($user_data['account_no'] ?? 'N/A') ?></span>
                        <button class="btn btn-sm btn-outline-secondary copy-btn" data-target="account-no-value"><i class="fas fa-copy"></i></button>
                    </div>
                    <div class="col-sm-6 mb-2">
                        <div class="detail-label">IFSC Code:</div>
                        <span class="detail-value" id="ifsc-code-value"><?= htmlspecialchars($user_data['ifsc_code'] ?? 'N/A') ?></span>
                        <button class="btn btn-sm btn-outline-secondary copy-btn" data-target="ifsc-code-value"><i class="fas fa-copy"></i></button>
                    </div>
                    <div class="col-sm-6 mb-2">
                        <div class="detail-label">Bank Branch:</div>
                        <span class="detail-value" id="bank-branch-value"><?= htmlspecialchars($user_data['bank_branch'] ?? 'N/A') ?></span>
                        <button class="btn btn-sm btn-outline-secondary copy-btn" data-target="bank-branch-value"><i class="fas fa-copy"></i></button>
                    </div>
                </div>
            </div>
            
            <div class="detail-section">
                <h6 class="detail-label">Documents</h6>
                <div class="row">
                    <div class="col-sm-4 mb-2">
                        <span class="detail-label">PAN Card:</span>
                        <?php if (!empty($user_data['pan_doc'])): ?>
                            <a href="documents.php?type=user_pan_doc&id=<?= $user_data['id'] ?>" class="document-link" target="_blank">View Document</a>
                        <?php else: ?>
                            <span class="text-muted">N/A</span>
                        <?php endif; ?>
                    </div>
                    <div class="col-sm-4 mb-2">
                        <span class="detail-label">Address Proof:</span>
                        <?php if (!empty($user_data['address_doc'])): ?>
                            <a href="documents.php?type=user_address_doc&id=<?= $user_data['id'] ?>" class="document-link" target="_blank">View Document</a>
                        <?php else: ?>
                            <span class="text-muted">N/A</span>
                        <?php endif; ?>
                    </div>
                    <div class="col-sm-4 mb-2">
                        <span class="detail-label">ID Proof:</span>
                        <?php if (!empty($user_data['id_proof_doc'])): ?>
                            <a href="documents.php?type=user_id_proof&id=<?= $user_data['id'] ?>" class="document-link" target="_blank">View Document</a>
                        <?php else: ?>
                            <span class="text-muted">N/A</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const profilePictureInput = document.getElementById('profile_picture');
    const imagePreview = document.getElementById('imagePreview');
    
    if (profilePictureInput) {
        profilePictureInput.addEventListener('change', function (event) {
            const file = event.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    imagePreview.src = e.target.result;
                }
                reader.readAsDataURL(file);
            }
        });
    }

    // JS for copy buttons if you have it
    document.querySelectorAll('.copy-btn').forEach(button => {
        button.addEventListener('click', function() {
            const targetId = this.getAttribute('data-target');
            const textToCopy = document.getElementById(targetId).innerText;
            navigator.clipboard.writeText(textToCopy).then(() => {
                // Optional: show a temporary "Copied!" message
            });
        });
    });
});
</script>
