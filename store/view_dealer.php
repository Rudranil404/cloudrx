<?php
// /cloudrx/store_admin/view_dealer.php

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/database.php';

// Security Check
if (!isset($_SESSION['store_id']) || !isset($_GET['id'])) {
    http_response_code(403);
    exit('Access Denied.');
}

$dealer_id = $_GET['id'];
$store_id = $_SESSION['store_id'];

// Fetch dealer details
$stmt = $pdo->prepare("SELECT * FROM dealers WHERE id = ? AND store_id = ?");
$stmt->execute([$dealer_id, $store_id]);
$dealer = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$dealer) {
    http_response_code(404);
    exit('Dealer not found.');
}

// NEW: Fetch mapped items for the new tab
$stmt_items = $pdo->prepare("
    SELECT i.item_name FROM dealer_item_map dim
    JOIN items i ON dim.item_id = i.id
    WHERE dim.dealer_id = ? AND dim.store_id = ?
    ORDER BY i.item_name ASC
");
$stmt_items->execute([$dealer_id, $store_id]);
$mapped_items = $stmt_items->fetchAll(PDO::FETCH_ASSOC);


// Default profile image
$profile_image_src = 'assets/images/default-user.png';
if (!empty($dealer['profile_picture'])) {
    $profile_image_src = 'documents.php?type=dealer_profile&id=' . $dealer['id'];
}
?>

<div class="container-fluid">
    <div class="row mb-3">
        <div class="col-auto">
            <img src="<?= $profile_image_src ?>" alt="<?= htmlspecialchars($dealer['dealer_name']) ?>" class="img-fluid rounded-circle border p-1" style="width: 100px; height: 100px; object-fit: cover;">
        </div>
        <div class="col align-self-center">
            <h4 class="mb-0"><?= htmlspecialchars($dealer['dealer_name']) ?></h4>
            <p class="text-muted mb-1"><?= htmlspecialchars($dealer['company_name'] ?? 'N/A') ?></p>
            <span class="badge bg-<?= $dealer['status'] == 'Active' ? 'success' : 'danger' ?>"><?= $dealer['status'] ?></span>
        </div>
    </div>

    <ul class="nav nav-tabs nav-fill mb-3" id="dealerTab" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="general-tab" data-bs-toggle="tab" data-bs-target="#general-tab-pane" type="button" role="tab" aria-controls="general-tab-pane" aria-selected="true">
                <i class="fas fa-info-circle me-2"></i>General Info
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="bank-tab" data-bs-toggle="tab" data-bs-target="#bank-tab-pane" type="button" role="tab" aria-controls="bank-tab-pane" aria-selected="false">
                <i class="fas fa-university me-2"></i>Bank Details
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="items-tab" data-bs-toggle="tab" data-bs-target="#items-tab-pane" type="button" role="tab" aria-controls="items-tab-pane" aria-selected="false">
                <i class="fas fa-pills me-2"></i>Mapped Items <span class="badge bg-secondary ms-1"><?= count($mapped_items) ?></span>
            </button>
        </li>
    </ul>

    <div class="tab-content" id="dealerTabContent">
        <div class="tab-pane fade show active p-2" id="general-tab-pane" role="tabpanel" aria-labelledby="general-tab" tabindex="0">
            <div class="row">
                <div class="col-md-6 mb-3">
                    <small class="text-muted d-block">Contact Person</small>
                    <div id="copy-contact-person" class="fw-bold"><?= htmlspecialchars($dealer['contact_person'] ?? 'N/A') ?> <button class="btn btn-sm btn-outline-secondary copy-btn" data-target="copy-contact-person"><i class="far fa-copy"></i></button></div>
                </div>
                <div class="col-md-6 mb-3">
                    <small class="text-muted d-block">Phone</small>
                    <div id="copy-phone" class="fw-bold"><?= htmlspecialchars($dealer['phone'] ?? 'N/A') ?> <button class="btn btn-sm btn-outline-secondary copy-btn" data-target="copy-phone"><i class="far fa-copy"></i></button></div>
                </div>
                <div class="col-md-6 mb-3">
                    <small class="text-muted d-block">Email</small>
                    <div id="copy-email" class="fw-bold"><?= htmlspecialchars($dealer['email'] ?? 'N/A') ?> <button class="btn btn-sm btn-outline-secondary copy-btn" data-target="copy-email"><i class="far fa-copy"></i></button></div>
                </div>
                 <div class="col-md-6 mb-3">
                    <small class="text-muted d-block">Address</small>
                    <div id="copy-address" class="fw-bold"><?= htmlspecialchars($dealer['address'] ?? 'N/A') ?> <button class="btn btn-sm btn-outline-secondary copy-btn" data-target="copy-address"><i class="far fa-copy"></i></button></div>
                </div>
                <div class="col-md-6 mb-3">
                    <small class="text-muted d-block">GST No.</small>
                    <div id="copy-gst" class="fw-bold"><?= htmlspecialchars($dealer['gst_no'] ?? 'N/A') ?> <button class="btn btn-sm btn-outline-secondary copy-btn" data-target="copy-gst"><i class="far fa-copy"></i></button></div>
                </div>
                <div class="col-md-6 mb-3">
                    <small class="text-muted d-block">DL No.</small>
                    <div id="copy-dl" class="fw-bold"><?= htmlspecialchars($dealer['dl_no'] ?? 'N/A') ?> <button class="btn btn-sm btn-outline-secondary copy-btn" data-target="copy-dl"><i class="far fa-copy"></i></button></div>
                </div>
                 <div class="col-md-6 mb-3">
                    <small class="text-muted d-block">Food Licence No.</small>
                    <div id="copy-food" class="fw-bold"><?= htmlspecialchars($dealer['food_licence_no'] ?? 'N/A') ?> <button class="btn btn-sm btn-outline-secondary copy-btn" data-target="copy-food"><i class="far fa-copy"></i></button></div>
                </div>
            </div>
        </div>

        <div class="tab-pane fade p-2" id="bank-tab-pane" role="tabpanel" aria-labelledby="bank-tab" tabindex="0">
            <div class="row">
                 <div class="col-md-6 mb-3">
                    <small class="text-muted d-block">Account Holder</small>
                    <div id="copy-holder" class="fw-bold"><?= htmlspecialchars($dealer['account_holder_name'] ?? 'N/A') ?> <button class="btn btn-sm btn-outline-secondary copy-btn" data-target="copy-holder"><i class="far fa-copy"></i></button></div>
                </div>
                <div class="col-md-6 mb-3">
                    <small class="text-muted d-block">Bank Name</small>
                    <div id="copy-bank" class="fw-bold"><?= htmlspecialchars($dealer['bank_name'] ?? 'N/A') ?> <button class="btn btn-sm btn-outline-secondary copy-btn" data-target="copy-bank"><i class="far fa-copy"></i></button></div>
                </div>
                <div class="col-md-6 mb-3">
                    <small class="text-muted d-block">Account No.</small>
                    <div id="copy-account" class="fw-bold"><?= htmlspecialchars($dealer['account_no'] ?? 'N/A') ?> <button class="btn btn-sm btn-outline-secondary copy-btn" data-target="copy-account"><i class="far fa-copy"></i></button></div>
                </div>
                 <div class="col-md-6 mb-3">
                    <small class="text-muted d-block">IFSC Code</small>
                    <div id="copy-ifsc" class="fw-bold"><?= htmlspecialchars($dealer['ifsc_code'] ?? 'N/A') ?> <button class="btn btn-sm btn-outline-secondary copy-btn" data-target="copy-ifsc"><i class="far fa-copy"></i></button></div>
                </div>
            </div>
        </div>

        <div class="tab-pane fade p-2" id="items-tab-pane" role="tabpanel" aria-labelledby="items-tab" tabindex="0">
            <?php if (empty($mapped_items)): ?>
                <div class="text-center text-muted p-4">No items are mapped to this dealer.</div>
            <?php else: ?>
                <ul class="list-group list-group-flush" style="max-height: 250px; overflow-y: auto;">
                    <?php foreach ($mapped_items as $item): ?>
                        <li class="list-group-item"><?= htmlspecialchars($item['item_name']) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</div>