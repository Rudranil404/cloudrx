<?php
// /cloudrx/store_admin/view_user.php

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['store_id']) || !isset($_GET['id'])) {
    http_response_code(403);
    exit('Access Denied or Invalid User ID.');
}

$user_id = $_GET['id'];
$store_id = $_SESSION['store_id'];

$stmt = $pdo->prepare("
    SELECT u.*, b.branch_name, r.role_name
    FROM store_users u
    LEFT JOIN branches b ON u.branch_id = b.id
    LEFT JOIN roles r ON u.role_id = r.id
    WHERE u.id = ? AND u.store_id = ?
");
$stmt->execute([$user_id, $store_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    http_response_code(404);
    exit('User not found.');
}
?>

<style>
    .profile-header {
        position: relative;
        padding-bottom: -60px; /* Space for the overlapping profile picture */
    }
    .profile-banner {
        height: 120px;
        background-color: #eef2ff;
        background-image: linear-gradient(315deg, #eef2ff 0%, #a6c1ee 74%);
        border-top-left-radius: 10px;
        border-top-right-radius: 10px;
    }
    .profile-picture-container {
        position: absolute;
        bottom: 0;
        left: 20px;
        width: 160px;
        height: 160px;
        border-radius: 50%;
        border: 4px solid #fff;
        background-color: #fff;
        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        display: flex;
        justify-content: center;
        align-items: center;
        overflow: hidden;
    }
    .profile-picture {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    .profile-info {
        padding: 15px 20px 0 150px; /* Adjust padding to clear profile picture */
    }
    .profile-info h4 {
        font-weight: 600;
        margin-bottom: 0.25rem;
        margin-left: 2rem;
    }
    .profile-info .text-muted {
        font-size: 0.9rem;
        margin-left: 2rem;
    }
    .detail-item {
        margin-bottom: 1rem;
    }
    .detail-label {
        font-size: 0.8rem;
        color: #6c757d;
        display: block;
        margin-bottom: 0.2rem;
    }
    .detail-value {
        font-size: 1rem;
        font-weight: 500;
        color: #343a40;
        display: flex;
        align-items: center;
    }
    .detail-value .fas, .detail-value .far {
        margin-right: 8px;
        color: #003892;
        width: 20px; /* Fixed width for alignment */
        text-align: center;
    }
    .copy-btn {
        margin-left: auto;
    }
    .nav-tabs .nav-link {
        color: #003892;
    }
    .nav-tabs .nav-link.active {
        color: #495057;
        background-color: #fff;
        border-color: #dee2e6 #dee2e6 #fff;
    }
    /* --- NEW STYLES FOR DOCUMENT CARDS --- */
    .document-card {
        border: 1px solid #e0e7ff;
        transition: transform 0.2s ease-in-out, box-shadow 0.2s ease-in-out;
    }
    .document-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 8px 25px rgba(0, 56, 146, 0.1);
    }
    .document-card .card-footer {
        background-color: transparent;
        border-top: 1px solid #e0e7ff;
    }
</style>

<div class="container-fluid p-0">
    <div class="profile-header">
        <div class="profile-banner"></div>
        <div class="profile-picture-container">
            <?php if (!empty($user['profile_picture'])): ?>
                <img src="documents.php?type=user_profile&id=<?= $user['id'] ?>" alt="Profile Picture" class="profile-picture">
            <?php else: ?>
                <i class="fas fa-user fa-4x text-muted"></i>
            <?php endif; ?>
        </div>
        <div class="profile-info">
            <h4><?= htmlspecialchars($user['full_name']) ?></h4>
            <p class="text-muted">
                <?= htmlspecialchars($user['role_name'] ?? 'N/A') ?> &bull; 
                <?= htmlspecialchars($user['branch_name'] ?? 'N/A') ?>
            </p>
        </div>
    </div>

    <ul class="nav nav-tabs nav-fill px-3" id="userTab" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="general-tab" data-bs-toggle="tab" data-bs-target="#general-pane" type="button" role="tab" aria-controls="general-pane" aria-selected="true">General Info</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="bank-tab" data-bs-toggle="tab" data-bs-target="#bank-pane" type="button" role="tab" aria-controls="bank-pane" aria-selected="false">Bank Details</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="docs-tab" data-bs-toggle="tab" data-bs-target="#docs-pane" type="button" role="tab" aria-controls="docs-pane" aria-selected="false">Documents</button>
        </li>
    </ul>

    <div class="tab-content p-3" id="userTabContent">

        <div class="tab-pane fade show active" id="general-pane" role="tabpanel" tabindex="0">
            <h5 class="mb-3">Contact & Employment</h5>
            <div class="row">
                <div class="col-md-6 detail-item">
                    <span class="detail-label">Email Address</span>
                    <div class="detail-value" id="email-value"><i class="fas fa-envelope"></i><?= htmlspecialchars($user['email']) ?> <button class="btn btn-sm btn-light copy-btn" data-target="email-value"><i class="far fa-copy"></i></button></div>
                </div>
                <div class="col-md-6 detail-item">
                    <span class="detail-label">Mobile Number</span>
                    <div class="detail-value" id="mobile-no-value"><i class="fas fa-mobile-alt"></i><?= htmlspecialchars($user['mobile_no'] ?? 'N/A') ?> <button class="btn btn-sm btn-light copy-btn" data-target="mobile-no-value"><i class="far fa-copy"></i></button></div>
                </div>
                <div class="col-md-6 detail-item">
                    <span class="detail-label">Qualification</span>
                    <div class="detail-value" id="qualification-value"><i class="fas fa-graduation-cap"></i><?= htmlspecialchars($user['qualification'] ?? 'N/A') ?> <button class="btn btn-sm btn-light copy-btn" data-target="qualification-value"><i class="far fa-copy"></i></button></div>
                </div>
                <div class="col-md-6 detail-item">
                    <span class="detail-label">PAN Number</span>
                    <div class="detail-value" id="pan-no-value"><i class="fas fa-id-card"></i><?= htmlspecialchars($user['pan_no'] ?? 'N/A') ?> <button class="btn btn-sm btn-light copy-btn" data-target="pan-no-value"><i class="far fa-copy"></i></button></div>
                </div>
                <div class="col-md-6 detail-item">
                    <span class="detail-label">Salary</span>
                    <div class="detail-value" id="salary-value"><i class="fas fa-rupee-sign"></i><?= number_format($user['salary'] ?? 0, 2) ?> <button class="btn btn-sm btn-light copy-btn" data-target="salary-value"><i class="far fa-copy"></i></button></div>
                </div>
                 <div class="col-md-12 detail-item">
                    <span class="detail-label">Address</span>
                    <div class="detail-value" id="address-value"><i class="fas fa-map-marker-alt"></i><?= nl2br(htmlspecialchars($user['address'] ?? 'N/A')) ?> <button class="btn btn-sm btn-light copy-btn" data-target="address-value"><i class="far fa-copy"></i></button></div>
                </div>
            </div>
            <?php if (!empty($user['remarks'])): ?>
                <h5 class="mt-3 mb-2">Remarks</h5>
                <div class="alert alert-secondary">
                    <?= nl2br(htmlspecialchars($user['remarks'])) ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="tab-pane fade" id="bank-pane" role="tabpanel" tabindex="0">
            <h5 class="mb-3">Banking Information</h5>
            <div class="row">
                <div class="col-md-12 detail-item">
                    <span class="detail-label">Account Holder Name</span>
                    <div class="detail-value" id="account-holder-value"><i class="fas fa-user-tie"></i><?= htmlspecialchars($user['account_holder_name'] ?? 'N/A') ?> <button class="btn btn-sm btn-light copy-btn" data-target="account-holder-value"><i class="far fa-copy"></i></button></div>
                </div>
                <div class="col-md-6 detail-item">
                    <span class="detail-label">Bank Name</span>
                    <div class="detail-value" id="bank-name-value"><i class="fas fa-university"></i><?= htmlspecialchars($user['bank_name'] ?? 'N/A') ?> <button class="btn btn-sm btn-light copy-btn" data-target="bank-name-value"><i class="far fa-copy"></i></button></div>
                </div>
                <div class="col-md-6 detail-item">
                    <span class="detail-label">Bank Branch</span>
                    <div class="detail-value" id="bank-branch-value"><i class="fas fa-code-branch"></i><?= htmlspecialchars($user['bank_branch'] ?? 'N/A') ?> <button class="btn btn-sm btn-light copy-btn" data-target="bank-branch-value"><i class="far fa-copy"></i></button></div>
                </div>
                <div class="col-md-6 detail-item">
                    <span class="detail-label">Account Number</span>
                    <div class="detail-value" id="account-no-value"><i class="fas fa-hashtag"></i><?= htmlspecialchars($user['account_no'] ?? 'N/A') ?> <button class="btn btn-sm btn-light copy-btn" data-target="account-no-value"><i class="far fa-copy"></i></button></div>
                </div>
                <div class="col-md-6 detail-item">
                    <span class="detail-label">IFSC Code</span>
                    <div class="detail-value" id="ifsc-code-value"><i class="fas fa-barcode"></i><?= htmlspecialchars($user['ifsc_code'] ?? 'N/A') ?> <button class="btn btn-sm btn-light copy-btn" data-target="ifsc-code-value"><i class="far fa-copy"></i></button></div>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="docs-pane" role="tabpanel" tabindex="0">
            <h5 class="mb-3">Uploaded Documents</h5>
            <div class="row">
                <div class="col-md-4 mb-3">
                    <?php if (!empty($user['pan_doc'])): ?>
                        <div class="card text-center h-100 document-card">
                            <div class="card-body d-flex flex-column justify-content-center align-items-center">
                                <i class="fas fa-id-card fa-3x text-primary mb-3"></i>
                                <h6 class="card-title">PAN Card</h6>
                            </div>
                            <div class="card-footer">
                                <a href="documents.php?type=user_pan_doc&id=<?= $user['id'] ?>" class="btn btn-primary w-100" target="_blank">
                                    <i class="fas fa-eye me-2"></i>View
                                </a>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="card text-center h-100 bg-light document-card">
                             <div class="card-body d-flex flex-column justify-content-center align-items-center text-muted">
                                <i class="fas fa-id-card fa-3x mb-3"></i>
                                <h6 class="card-title">PAN Card</h6>
                                <p class="small">Not Uploaded</p>
                            </div>
                            <div class="card-footer">
                                <button class="btn btn-secondary w-100" disabled>
                                    <i class="fas fa-eye-slash me-2"></i>Unavailable
                                </button>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="col-md-4 mb-3">
                     <?php if (!empty($user['address_doc'])): ?>
                        <div class="card text-center h-100 document-card">
                            <div class="card-body d-flex flex-column justify-content-center align-items-center">
                                <i class="fas fa-map-marked-alt fa-3x text-primary mb-3"></i>
                                <h6 class="card-title">Address Proof</h6>
                            </div>
                            <div class="card-footer">
                                <a href="documents.php?type=user_address_doc&id=<?= $user['id'] ?>" class="btn btn-primary w-100" target="_blank">
                                    <i class="fas fa-eye me-2"></i>View
                                </a>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="card text-center h-100 bg-light document-card">
                             <div class="card-body d-flex flex-column justify-content-center align-items-center text-muted">
                                <i class="fas fa-map-marked-alt fa-3x mb-3"></i>
                                <h6 class="card-title">Address Proof</h6>
                                <p class="small">Not Uploaded</p>
                            </div>
                            <div class="card-footer">
                                <button class="btn btn-secondary w-100" disabled>
                                    <i class="fas fa-eye-slash me-2"></i>Unavailable
                                </button>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="col-md-4 mb-3">
                     <?php if (!empty($user['id_proof_doc'])): ?>
                        <div class="card text-center h-100 document-card">
                            <div class="card-body d-flex flex-column justify-content-center align-items-center">
                                <i class="fas fa-user-check fa-3x text-primary mb-3"></i>
                                <h6 class="card-title">ID Proof</h6>
                            </div>
                            <div class="card-footer">
                                <a href="documents.php?type=user_id_proof&id=<?= $user['id'] ?>" class="btn btn-primary w-100" target="_blank">
                                    <i class="fas fa-eye me-2"></i>View
                                </a>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="card text-center h-100 bg-light document-card">
                             <div class="card-body d-flex flex-column justify-content-center align-items-center text-muted">
                                <i class="fas fa-user-check fa-3x mb-3"></i>
                                <h6 class="card-title">ID Proof</h6>
                                <p class="small">Not Uploaded</p>
                            </div>
                            <div class="card-footer">
                                <button class="btn btn-secondary w-100" disabled>
                                    <i class="fas fa-eye-slash me-2"></i>Unavailable
                                </button>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        </div>
</div>

<script>
// This script is specifically for the content loaded into the modal.
document.querySelectorAll('.copy-btn').forEach(button => {
    button.addEventListener('click', function() {
        const targetId = this.dataset.target;
        const targetElement = document.getElementById(targetId);
        
        if (targetElement && navigator.clipboard) {
            const textToCopy = targetElement.textContent.trim();
            navigator.clipboard.writeText(textToCopy).then(() => {
                const originalContent = this.innerHTML;
                this.innerHTML = '<i class="fas fa-check text-success"></i>';
                setTimeout(() => {
                    this.innerHTML = originalContent;
                }, 1500);
            }).catch(err => {
                console.error('Failed to copy text: ', err);
                alert('Failed to copy text.');
            });
        }
    });
});
</script>