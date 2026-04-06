<?php
// /cloudrx/store_admin/view_item.php

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/database.php';

// Security Check
if (!isset($_SESSION['store_id']) || !isset($_GET['id'])) {
    http_response_code(403);
    exit('Access Denied.');
}

$item_id = $_GET['id'];
$store_id = $_SESSION['store_id'];

// MODIFIED: Updated the main query to join item_units and item_box_sizes tables
$stmt = $pdo->prepare("
    SELECT
        i.*,
        c.category_name,
        t.type_name,
        l.leaf_name, l.no_per_box,
        p.pack_name,
        bs.box_size_name,
        u.unit_name,
        d.dealer_name AS primary_dealer_name
    FROM items i
    LEFT JOIN item_categories c ON i.category_id = c.id
    LEFT JOIN item_types t ON i.type_id = t.id
    LEFT JOIN item_leafs l ON i.leaf_id = l.id
    LEFT JOIN item_packs p ON i.pack_id = p.id
    LEFT JOIN item_box_sizes bs ON i.box_size_id = bs.id
    LEFT JOIN item_units u ON i.unit_id = u.id
    LEFT JOIN dealers d ON i.primary_dealer_id = d.id
    WHERE i.id = ? AND i.store_id = ?
");
$stmt->execute([$item_id, $store_id]);
$item = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$item) {
    http_response_code(404);
    exit('Item not found.');
}
?>

<div class="container-fluid">
    <div class="row">
        <div class="col-lg-4 text-center mb-4 mb-lg-0 align-self-center">
            <?php if (!empty($item['item_image'])): ?>
                <img src="documents.php?type=item_image&id=<?= $item['id'] ?>" alt="<?= htmlspecialchars($item['item_name']) ?>" class="img-fluid rounded border p-2" style="max-height: 220px;">
            <?php else: ?>
                <div class="d-flex align-items-center justify-content-center text-muted bg-light border rounded" style="height: 220px;">
                    <i class="fas fa-pills fa-4x"></i>
                </div>
            <?php endif; ?>
        </div>

        <div class="col-lg-8">
            <h3>
                <span id="copy-item-name"><?= htmlspecialchars($item['item_name']) ?></span>
                <button type="button" class="btn btn-sm btn-outline-secondary copy-btn ms-2" data-target="copy-item-name" title="Copy Name"><i class="far fa-copy"></i></button>
                <span class="badge bg-<?= $item['status'] == 'Active' ? 'success' : 'danger' ?> fs-6 ms-2 align-middle"><?= $item['status'] ?></span>
            </h3>
            <p class="text-muted mb-3">
                <span id="copy-generic-name"><?= htmlspecialchars($item['generic_name'] ?? 'No generic name provided') ?></span>
                <button type="button" class="btn btn-sm btn-outline-secondary copy-btn ms-1" data-target="copy-generic-name" title="Copy Generic Name"><i class="far fa-copy"></i></button>
            </p>
            
            <div class="row">
                <div class="col-md-6 mb-3">
                    <small class="text-muted d-block">MRP</small>
                    <strong class="fs-5 text-success" id="copy-mrp">₹<?= number_format($item['price'], 2) ?></strong>
                    <button type="button" class="btn btn-sm btn-outline-secondary copy-btn" data-target="copy-mrp" title="Copy MRP"><i class="far fa-copy"></i></button>
                </div>
                <div class="col-md-6 mb-3">
                    <small class="text-muted d-block">HSN Code</small>
                    <strong id="copy-hsn"><?= htmlspecialchars($item['hsn_code'] ?? 'N/A') ?></strong>
                    <button type="button" class="btn btn-sm btn-outline-secondary copy-btn" data-target="copy-hsn" title="Copy HSN"><i class="far fa-copy"></i></button>
                </div>
                <div class="col-md-6 mb-3">
                    <small class="text-muted d-block">Company / Brand</small>
                    <strong id="copy-company"><?= htmlspecialchars($item['company_brand_name'] ?? 'N/A') ?></strong>
                    <button type="button" class="btn btn-sm btn-outline-secondary copy-btn" data-target="copy-company" title="Copy Company"><i class="far fa-copy"></i></button>
                </div>
                <div class="col-md-6 mb-3">
                    <small class="text-muted d-block">Strength</small>
                    <strong id="copy-strength"><?= htmlspecialchars($item['strength'] ?? 'N/A') ?></strong>
                    <button type="button" class="btn btn-sm btn-outline-secondary copy-btn" data-target="copy-strength" title="Copy Strength"><i class="far fa-copy"></i></button>
                </div>
                <div class="col-md-6 mb-3">
                    <small class="text-muted d-block">Category</small>
                    <strong id="copy-category"><?= htmlspecialchars($item['category_name'] ?? 'N/A') ?></strong>
                    <button type="button" class="btn btn-sm btn-outline-secondary copy-btn" data-target="copy-category" title="Copy Category"><i class="far fa-copy"></i></button>
                </div>
                <div class="col-md-6 mb-3">
                    <small class="text-muted d-block">Type</small>
                    <strong id="copy-type"><?= htmlspecialchars($item['type_name'] ?? 'N/A') ?></strong>
                    <button type="button" class="btn btn-sm btn-outline-secondary copy-btn" data-target="copy-type" title="Copy Type"><i class="far fa-copy"></i></button>
                </div>
                <div class="col-md-6 mb-3">
                    <small class="text-muted d-block">Leaf/Strip</small>
                    <strong id="copy-leaf-strip"><?= htmlspecialchars($item['leaf_name'] ?? 'N/A') ?> (<?= htmlspecialchars($item['no_per_box'] ?? 'N/A') ?>s)</strong>
                    <button type="button" class="btn btn-sm btn-outline-secondary copy-btn" data-target="copy-leaf-strip" title="Copy Leaf/Strip"><i class="far fa-copy"></i></button>
                </div>
                <div class="col-md-6 mb-3">
                    <small class="text-muted d-block">Unit</small>
                    <strong id="copy-unit"><?= htmlspecialchars($item['unit_name'] ?? 'N/A') ?></strong>
                    <button type="button" class="btn btn-sm btn-outline-secondary copy-btn" data-target="copy-unit" title="Copy Unit"><i class="far fa-copy"></i></button>
                </div>
                 <div class="col-md-6 mb-3">
                    <small class="text-muted d-block">Box Size</small>
                    <strong id="copy-box-size"><?= htmlspecialchars($item['box_size_name'] ?? 'N/A') ?></strong>
                    <button type="button" class="btn btn-sm btn-outline-secondary copy-btn" data-target="copy-box-size" title="Copy Box Size"><i class="far fa-copy"></i></button>
                </div>
                 <div class="col-md-6 mb-3">
                    <small class="text-muted d-block">Default Pack</small>
                    <strong id="copy-pack"><?= htmlspecialchars($item['pack_name'] ?? 'N/A') ?></strong>
                    <button type="button" class="btn btn-sm btn-outline-secondary copy-btn" data-target="copy-pack" title="Copy Pack"><i class="far fa-copy"></i></button>
                </div>
                 <div class="col-md-6 mb-3">
                    <small class="text-muted d-block">Shelf Location</small>
                    <strong id="copy-shelf"><?= htmlspecialchars($item['shelf_location'] ?? 'N/A') ?></strong>
                    <button type="button" class="btn btn-sm btn-outline-secondary copy-btn" data-target="copy-shelf" title="Copy Shelf Location"><i class="far fa-copy"></i></button>
                </div>
                <div class="col-md-6 mb-3">
                    <small class="text-muted d-block">Primary Dealer</small>
                    <strong id="copy-dealer"><?= htmlspecialchars($item['primary_dealer_name'] ?? 'N/A') ?></strong>
                    <button type="button" class="btn btn-sm btn-outline-secondary copy-btn" data-target="copy-dealer" title="Copy Dealer"><i class="far fa-copy"></i></button>
                </div>
            </div>
        </div>
    </div>

    <hr class="my-3">

    <div class="row">
        <div class="col-12">
            <h5><i class="fas fa-exclamation-triangle text-warning me-2"></i>Sales Restrictions</h5>
            <div class="list-group list-group-flush">
                <?php
                    $restrictions = [
                        'Discount not allowed' => $item['is_discount_not_allowed'],
                        'Schedule Product' => $item['is_schedule_product'],
                        'High Risk Medicine' => $item['is_high_risk_medicine'],
                        'Break Sale not allowed' => $item['is_break_sale_not_allowed'],
                        'Non-Mediclaim Product' => $item['is_non_mediclaim_product'],
                        'DPCO Product' => $item['is_dpco_product'],
                        'Hazardous Product' => $item['is_hazardous_product'],
                    ];
                ?>
                <?php foreach($restrictions as $label => $is_active): ?>
                    <div class="list-group-item d-flex justify-content-between align-items-center ps-0">
                        <?= $label ?>
                        <?php if ($is_active): ?>
                            <span class="badge bg-danger rounded-pill">Yes</span>
                        <?php else: ?>
                            <span class="badge bg-secondary rounded-pill">No</span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                 <?php if ($item['is_dpco_product'] && !empty($item['dpco_message'])): ?>
                    <div class="list-group-item ps-0 border-0">
                        <small class="text-muted d-block">DPCO Message</small>
                        <p class="mb-0 fst-italic">"<?= htmlspecialchars($item['dpco_message']) ?>"</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <?php if(!empty($item['remarks'])): ?>
    <hr class="my-3">
    <h5><i class="fas fa-comment-alt text-info me-2"></i>Remarks</h5>
    <p class="text-muted fst-italic bg-light p-2 rounded"><?= nl2br(htmlspecialchars($item['remarks'])) ?></p>
    <?php endif; ?>
</div>