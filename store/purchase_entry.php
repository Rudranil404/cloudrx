<?php
// /cloudrx/store_admin/purchase_entry.php

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/database.php';
// MOVED HEADER TO THE TOP to define has_permission() before it is called.
include 'templates/_header.php';

// --- INITIALIZE VARIABLES ---
$store_id = $_SESSION['store_id'];
$edit_mode = false;
$entry_to_edit = null;
$entry_items_to_edit = [];
$po_items = [];
$po_data = null;
$po_id_from_url = null;
$form_data = null;
$items_to_display = [];

// Get branch permission
$can_create_for_other_branches = has_permission('create_for_other_branches');

// --- FETCH DATA FOR DROPDOWNS (always needed) ---
$stmt_dealers = $pdo->prepare("SELECT id, dealer_name FROM dealers WHERE store_id = ? AND status = 'Active' ORDER BY dealer_name");
$stmt_dealers->execute([$store_id]);
$dealers = $stmt_dealers->fetchAll(PDO::FETCH_ASSOC);

$stmt_packs = $pdo->prepare("SELECT pack_name FROM item_packs WHERE store_id = ? AND status = 'Active' ORDER BY pack_name");
$stmt_packs->execute([$store_id]);
$packs = $stmt_packs->fetchAll(PDO::FETCH_COLUMN);

$stmt_branches = $pdo->prepare("SELECT id, branch_name FROM branches WHERE store_id = ? AND is_active = 1 ORDER BY branch_name");
$stmt_branches->execute([$_SESSION['store_id']]);
$all_branches = $stmt_branches->fetchAll(PDO::FETCH_ASSOC);

// --- PROCESS PAGE MODE (from PO, edit, or new) ---
if (isset($_GET['po_id'])) {
    $po_id_from_url = $_GET['po_id'];
    $stmt_po = $pdo->prepare("SELECT * FROM purchase_orders WHERE id = ? AND store_id = ? AND status = 'Pending'");
    $stmt_po->execute([$po_id_from_url, $store_id]);
    $po_data = $stmt_po->fetch(PDO::FETCH_ASSOC);

    if (!$po_data) {
        $_SESSION['error_message'] = "Purchase Order not found or is not in a 'Pending' state.";
        header('Location: purchase_list.php');
        exit();
    }
    
    $stmt_items = $pdo->prepare("
        SELECT poi.*, i.item_name, i.hsn_code
        FROM purchase_order_items poi
        LEFT JOIN items i ON i.id = poi.item_id
        WHERE poi.purchase_order_id = ?
    ");
    $stmt_items->execute([$po_id_from_url]);
    $po_items = $stmt_items->fetchAll(PDO::FETCH_ASSOC);
    $items_to_display = $po_items;
    $form_data = $po_data;

} elseif (isset($_GET['edit_id'])) {
    $edit_mode = true;
    $entry_id = $_GET['edit_id'];

    $stmt_entry = $pdo->prepare("SELECT * FROM purchase_entries WHERE id = ? AND store_id = ?");
    $stmt_entry->execute([$entry_id, $store_id]);
    $entry_to_edit = $stmt_entry->fetch(PDO::FETCH_ASSOC);

    if (!$entry_to_edit) {
        $_SESSION['error_message'] = "Purchase Entry not found or you don't have permission to edit it.";
        header('Location: purchase_entry_list.php');
        exit();
    }

    $stmt_items = $pdo->prepare("
        SELECT pei.*, i.item_name, i.hsn_code
        FROM purchase_entry_items pei
        JOIN items i ON pei.item_id = i.id
        WHERE pei.purchase_entry_id = ?
    ");
    $stmt_items->execute([$entry_id]);
    $entry_items_to_edit = $stmt_items->fetchAll(PDO::FETCH_ASSOC);
    $items_to_display = $entry_items_to_edit;
    $form_data = $entry_to_edit;
}
?>
<form id="purchaseEntryForm" action="_actions.php" method="POST">
    <input type="hidden" name="action" value="<?= $edit_mode ? 'update_purchase_entry' : 'add_purchase_entry' ?>">
    <?php if ($edit_mode): ?>
        <input type="hidden" name="entry_id" value="<?= htmlspecialchars($entry_to_edit['id']) ?>">
    <?php elseif ($po_id_from_url): ?>
        <input type="hidden" name="po_id" value="<?= htmlspecialchars($po_id_from_url) ?>">
    <?php endif; ?>

    <div class="card purchase-entry-card mx-auto">
        <div class="card-header">
            <h5 class="mb-0"><?= $edit_mode ? 'Edit Purchase Entry' : 'New Purchase Entry' ?></h5>
        </div>
        <div class="card-body">
            <div class="row mb-3">
                <div class="col-md-3">
                    <label for="dealer_id" class="form-label">Dealer</label>
                    <select id="dealer_id" name="dealer_id" class="form-select" required>
                        <option value="">Select Dealer</option>
                        <?php foreach($dealers as $dealer): ?>
                            <option value="<?= $dealer['id'] ?>" <?= (($form_data['dealer_id'] ?? '') == $dealer['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($dealer['dealer_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="invoice_no" class="form-label">Dealer Invoice No.</label>
                    <input type="text" id="invoice_no" name="invoice_no" class="form-control" value="<?= htmlspecialchars($form_data['invoice_no'] ?? '') ?>" required>
                </div>
                <div class="col-md-3">
                    <label for="purchase_date" class="form-label">Purchase Date</label>
                    <input type="date" id="purchase_date" name="purchase_date" class="form-control" value="<?= htmlspecialchars($form_data['purchase_date'] ?? date('Y-m-d')) ?>" required>
                </div>
                <div class="col-md-3">
                    <label for="branch_id" class="form-label">Branch</label>
                    <select id="branch_id" name="branch_id" class="form-select" <?= !$can_create_for_other_branches ? 'disabled' : '' ?> required>
                        <option value="">Select Branch</option>
                        <?php
                        $selected_branch = $form_data['branch_id'] ?? ($_SESSION['branch_id'] ?? '');
                        foreach ($all_branches as $branch): ?>
                            <option value="<?= $branch['id'] ?>" <?= ($selected_branch == $branch['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($branch['branch_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!$can_create_for_other_branches): ?>
                        <input type="hidden" name="branch_id" value="<?= htmlspecialchars($_SESSION['branch_id'] ?? '') ?>">
                    <?php endif; ?>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered">
                    <thead class="table-light">
                         <tr>
                            <th style="width: 18%;">Item/Product Name*</th>
                            <th style="width: 8%;">Item/Product Pack</th>
                            <th style="width: 7%;">Item/Product MRP*</th>
                            <th style="width: 10%;">Item/Product Batch Number*</th>
                            <th style="width: 11%;">Item/Product Expiry*</th>
                            <th style="width: 10%;">Item/Product QTY*</th>
                            <th style="width: 7%;">Item/Product Free</th>
                            <th style="width: 8%;">Item/Product PTR</th>
                            <th style="width: 8%;">Item/Product Cost*</th>
                            <th style="width: 7%;">Item/Product Discount %</th>
                            <th style="width: 7%;">Item/Product GST %</th>
                            <th style="width: 9%;">Item/Product Total Amount</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody id="purchase_items_body">
                        <?php if (!empty($items_to_display)): ?>
                            <?php foreach($items_to_display as $index => $item): ?>
                                <tr>
                                    <td>
                                        <input type="hidden" name="items[<?= $index ?>][item_id]" class="item_id" value="<?= htmlspecialchars($item['item_id'] ?? '') ?>">
                                        <input type="text" name="items[<?= $index ?>][item_name]" class="form-control product_search" value="<?= htmlspecialchars($item['item_name'] ?? 'Item Not Found') ?>" required>
                                    </td>
                                    <td>
                                        <select name="items[<?= $index ?>][pack_unit]" class="form-select pack_unit">
                                            <option value="">Select</option>
                                            <?php foreach($packs as $pack): ?>
                                                <option value="<?= htmlspecialchars($pack) ?>" <?= (($item['pack_unit'] ?? '') == $pack) ? 'selected' : '' ?>><?= htmlspecialchars($pack) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td><input type="number" step="0.01" name="items[<?= $index ?>][mrp]" class="form-control mrp" value="<?= htmlspecialchars($item['mrp'] ?? '0.00') ?>" required></td>
                                    <td><input type="text" name="items[<?= $index ?>][batch_no]" class="form-control batch_no" value="<?= htmlspecialchars($item['batch_no'] ?? '') ?>" required></td>
                                    <td><input type="month" name="items[<?= $index ?>][expiry_date]" class="form-control expiry_date" value="<?= !empty($item['expiry_date']) ? date('Y-m', strtotime($item['expiry_date'])) : '' ?>" required></td>
                                    <td>
                                        <div class="input-group">
                                            <button class="btn btn-outline-secondary qty-btn" type="button" data-op="-1">-</button>
                                            <input type="number" name="items[<?= $index ?>][quantity]" class="form-control qty" value="<?= htmlspecialchars($item['quantity'] ?? ($item['qty'] ?? '1')) ?>" required>
                                            <button class="btn btn-outline-secondary qty-btn" type="button" data-op="1">+</button>
                                        </div>
                                    </td>
                                    <td><input type="number" name="items[<?= $index ?>][free_quantity]" class="form-control free_qty" value="<?= htmlspecialchars($item['free_quantity'] ?? ($item['free_qty'] ?? '0')) ?>"></td>
                                    <td><input type="text" name="items[<?= $index ?>][ptr]" class="form-control ptr" readonly></td>
                                    <td><input type="number" step="0.01" name="items[<?= $index ?>][cost_price]" class="form-control cost_price" value="<?= htmlspecialchars($item['cost_price'] ?? '0.00') ?>" required></td>
                                    <td><input type="number" step="0.01" name="items[<?= $index ?>][discount]" class="form-control discount_percentage" value="<?= htmlspecialchars($item['discount_percentage'] ?? '0') ?>"></td>
                                    <td><input type="number" step="0.01" name="items[<?= $index ?>][gst]" class="form-control gst_percentage" value="<?= htmlspecialchars($item['gst_percentage'] ?? '0') ?>"></td>
                                    <td><input type="text" name="items[<?= $index ?>][row_amount]" class="form-control row_amount" value="<?= htmlspecialchars($item['row_amount'] ?? '0.00') ?>" readonly></td>
                                    <td><button type="button" class="btn btn-sm btn-danger removeRowBtn"><i class="fas fa-times"></i></button></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td>
                                    <input type="hidden" name="items[0][item_id]" class="item_id">
                                    <input type="text" name="items[0][item_name]" class="form-control product_search" placeholder="Type to search..." required>
                                </td>
                                <td>
                                    <select name="items[0][pack_unit]" class="form-select pack_unit">
                                        <option value="">Select</option>
                                        <?php foreach($packs as $pack): ?>
                                            <option value="<?= htmlspecialchars($pack) ?>"><?= htmlspecialchars($pack) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td><input type="number" step="0.01" name="items[0][mrp]" class="form-control mrp" required></td>
                                <td><input type="text" name="items[0][batch_no]" class="form-control batch_no" required></td>
                                <td><input type="month" name="items[0][expiry_date]" class="form-control expiry_date" required></td>
                                <td>
                                    <div class="input-group">
                                        <button class="btn btn-outline-secondary qty-btn" type="button" data-op="-1">-</button>
                                        <input type="number" name="items[0][quantity]" class="form-control qty" value="1" required>
                                        <button class="btn btn-outline-secondary qty-btn" type="button" data-op="1">+</button>
                                    </div>
                                </td>
                                <td><input type="number" name="items[0][free_quantity]" class="form-control free_qty" value="0"></td>
                                <td><input type="text" name="items[0][ptr]" class="form-control ptr" readonly></td>
                                <td><input type="number" step="0.01" name="items[0][cost_price]" class="form-control cost_price" required></td>
                                <td><input type="number" step="0.01" name="items[0][discount]" class="form-control discount_percentage" value="0"></td>
                                <td><input type="number" step="0.01" name="items[0][gst]" class="form-control gst_percentage" value="0"></td>
                                <td><input type="text" name="items[0][row_amount]" class="form-control row_amount" readonly></td>
                                <td><button type="button" class="btn btn-sm btn-danger removeRowBtn"><i class="fas fa-times"></i></button></td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <button type="button" id="addRowBtn" class="btn btn-secondary"><i class="fas fa-plus"></i> Add Product</button>

            <div class="row mt-3 justify-content-end">
                <div class="col-md-4">
                    <table class="table table-sm">
                        <tr>
                            <th>Sub Total:</th><td class="text-end" id="sub_total">0.00</td>
                        </tr>
                        <tr>
                            <th>Discount:</th><td class="text-end" id="total_discount">0.00</td>
                        </tr>
                        <tr>
                            <th>GST:</th><td class="text-end" id="total_gst">0.00</td>
                        </tr>
                        <tr class="table-active fw-bold">
                            <th>Grand Total:</th><td class="text-end" id="grand_total">0.00</td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>
        <div class="card-footer text-end">
            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> <?= $edit_mode ? 'Update Purchase Entry' : 'Save Purchase Entry' ?></button>
        </div>
    </div>
</form>

<template id="item_row_template">
    <tr>
        <td>
            <input type="hidden" name="items[0][item_id]" class="item_id">
            <input type="text" name="items[0][item_name]" class="form-control product_search" placeholder="Type to search..." required>
        </td>
        <td>
            <select name="items[0][pack_unit]" class="form-select pack_unit">
                <option value="">Select</option>
                <?php foreach($packs as $pack): ?>
                    <option value="<?= htmlspecialchars($pack) ?>"><?= htmlspecialchars($pack) ?></option>
                <?php endforeach; ?>
            </select>
        </td>
        <td><input type="number" step="0.01" name="items[0][mrp]" class="form-control mrp" required></td>
        <td><input type="text" name="items[0][batch_no]" class="form-control batch_no" required></td>
        <td><input type="month" name="items[0][expiry_date]" class="form-control expiry_date" required></td>
        <td>
            <div class="input-group">
                <button class="btn btn-outline-secondary qty-btn" type="button" data-op="-1">-</button>
                <input type="number" name="items[0][quantity]" class="form-control qty" value="1" required>
                <button class="btn btn-outline-secondary qty-btn" type="button" data-op="1">+</button>
            </div>
        </td>
        <td><input type="number" name="items[0][free_quantity]" class="form-control free_qty" value="0"></td>
        <td><input type="text" name="items[0][ptr]" class="form-control ptr" readonly></td>
        <td><input type="number" step="0.01" name="items[0][cost_price]" class="form-control cost_price" required></td>
        <td><input type="number" step="0.01" name="items[0][discount]" class="form-control discount_percentage" value="0"></td>
        <td><input type="number" step="0.01" name="items[0][gst]" class="form-control gst_percentage" value="0"></td>
        <td><input type="text" name="items[0][row_amount]" class="form-control row_amount" readonly></td>
        <td><button type="button" class="btn btn-sm btn-danger removeRowBtn"><i class="fas fa-times"></i></button></td>
    </tr>
</template>

<div class="modal fade" id="validationAlertModal" tabindex="-1" aria-labelledby="validationAlertModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title" id="validationAlertModalLabel">Validation Error</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p id="validationMessage"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://code.jquery.com/ui/1.13.2/jquery-ui.min.js"></script>
<link rel="stylesheet" href="https://code.jquery.com/ui/1.13.2/themes/base/jquery-ui.css">

<script src="assets/js/purchase.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('purchaseEntryForm');
    const modal = new bootstrap.Modal(document.getElementById('validationAlertModal'));
    const modalMessage = document.getElementById('validationMessage');
    
    // Initial calculation for pre-filled data
    calculateTotals();

    form.addEventListener('submit', function(event) {
        let isValid = true;
        let errorMessage = '';

        const itemRows = document.querySelectorAll('#purchase_items_body tr');
        if(itemRows.length === 0 || (itemRows.length === 1 && !itemRows[0].querySelector('.item_id').value)) {
             errorMessage = 'Please add at least one valid item to the purchase entry.';
             isValid = false;
        }

        if (isValid) {
            for (let i = 0; i < itemRows.length; i++) {
                const row = itemRows[i];
                const batchNo = row.querySelector('.batch_no').value;
                const expiryDate = row.querySelector('.expiry_date').value;

                if (!batchNo.trim()) {
                    errorMessage = `Batch Number is required for item row #${i + 1}.`;
                    isValid = false;
                    break;
                }
                if (!expiryDate.trim()) {
                    errorMessage = `Expiry Date is required for item row #${i + 1}.`;
                    isValid = false;
                    break;
                }
            }
        }
        
        if (!isValid) {
            event.preventDefault();
            modalMessage.textContent = errorMessage;
            modal.show();
        }
    });

    function setExpiryDateMin() {
        const today = new Date();
        const year = today.getFullYear();
        const month = (today.getMonth() + 1).toString().padStart(2, '0');
        const minMonth = `${year}-${month}`;

        document.querySelectorAll('.expiry_date').forEach(input => {
            input.setAttribute('min', minMonth);
        });
    }

    setExpiryDateMin();

    const observer = new MutationObserver(() => setExpiryDateMin());
    const itemsBody = document.getElementById('purchase_items_body');
    if (itemsBody) {
        observer.observe(itemsBody, { childList: true });
    }
});
</script>

<?php include 'templates/_footer.php'; ?>