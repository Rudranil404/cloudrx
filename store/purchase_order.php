<?php
// /cloudrx/store_admin/purchase_order.php
include 'templates/_header.php';

$stmt_prefix = $pdo->prepare("SELECT invoice_prefix FROM stores WHERE id = ?");
$stmt_prefix->execute([$_SESSION['store_id']]);
$invoice_prefix = $stmt_prefix->fetchColumn();
if (empty($invoice_prefix)) {
    $invoice_prefix = 'PO';
}

$edit_mode = false;
$po_details = null;
$po_items = [];
$generated_po_no = '';
$can_create_for_other_branches = has_permission('create_for_other_branches');

$stmt_packs = $pdo->prepare("SELECT pack_name FROM item_packs WHERE store_id = ? AND status = 'Active' ORDER BY pack_name");
$stmt_packs->execute([$_SESSION['store_id']]);
$packs = $stmt_packs->fetchAll(PDO::FETCH_COLUMN);

$stmt_branches = $pdo->prepare("SELECT id, branch_name FROM branches WHERE store_id = ? AND is_active = 1 ORDER BY branch_name");
$stmt_branches->execute([$_SESSION['store_id']]);
$all_branches = $stmt_branches->fetchAll(PDO::FETCH_ASSOC);

if (isset($_GET['edit_id'])) {
    $edit_id = $_GET['edit_id'];
    $stmt_po = $pdo->prepare("SELECT * FROM purchase_orders WHERE id = ? AND store_id = ?");
    $stmt_po->execute([$edit_id, $_SESSION['store_id']]);
    $po_details = $stmt_po->fetch(PDO::FETCH_ASSOC);

    if ($po_details) {
        $edit_mode = true;
        $generated_po_no = $po_details['purchase_invoice_no'];
        $stmt_items = $pdo->prepare("
            SELECT poi.*, i.item_name, i.hsn_code 
            FROM purchase_order_items poi
            JOIN items i ON poi.item_id = i.id
            WHERE poi.purchase_order_id = ?
        ");
        $stmt_items->execute([$edit_id]);
        $po_items = $stmt_items->fetchAll(PDO::FETCH_ASSOC);
    }
} else {
    $generated_po_no = $invoice_prefix . '-' . time();
}

$stmt_dealers = $pdo->prepare("SELECT id, dealer_name FROM dealers WHERE store_id = ? AND status = 'Active'");
$stmt_dealers->execute([$_SESSION['store_id']]);
$dealers = $stmt_dealers->fetchAll(PDO::FETCH_ASSOC);
?>
<form id="purchaseForm" action="_actions.php" method="POST">
    <input type="hidden" name="action" value="<?= $edit_mode ? 'update_purchase_order' : 'add_purchase_order' ?>">
    <?php if ($edit_mode): ?>
        <input type="hidden" name="id" value="<?= $po_details['id'] ?>">
    <?php endif; ?>

    <div class="card purchase-entry-card mx-auto">
        <div class="card-header">
            <h5 class="mb-0"><?= $edit_mode ? 'Edit Purchase Order' : 'Create New Purchase Order' ?></h5>
        </div>
        <div class="card-body">
            <?php
            if (isset($_SESSION['error_message'])) {
                echo '<div class="alert alert-danger"><strong>Error:</strong> ' . htmlspecialchars($_SESSION['error_message']) . '</div>';
                unset($_SESSION['error_message']);
            }
            ?>
            <div class="row mb-3">
                <div class="col-md-3">
                    <label for="dealer_id" class="form-label">Dealer</label>
                    <select id="dealer_id" name="dealer_id" class="form-select" required>
                        <option value="">Select Dealer</option>
                        <?php foreach($dealers as $dealer): ?>
                            <option value="<?= $dealer['id'] ?>" <?= (($po_details['dealer_id'] ?? '') == $dealer['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($dealer['dealer_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="po_invoice_no" class="form-label">PO Invoice No.</label>
                    <input type="text" id="po_invoice_no" name="po_invoice_no" class="form-control" value="<?= htmlspecialchars($generated_po_no) ?>" readonly required>
                </div>
                <div class="col-md-3">
                    <label for="po_date" class="form-label">PO Date</label>
                    <input type="date" id="po_date" name="po_date" class="form-control" value="<?= htmlspecialchars($po_details['purchase_date'] ?? date('Y-m-d')) ?>" required>
                </div>
                <div class="col-md-3">
                    <label for="branch_id" class="form-label">Branch</label>
                    <select id="branch_id" name="branch_id" class="form-select" <?= !$can_create_for_other_branches ? 'disabled' : '' ?> required>
                        <option value="">Select Branch</option>
                        <?php 
                        $selected_branch = $po_details['branch_id'] ?? ($_SESSION['branch_id'] ?? '');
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
                            <th style="width: 20%;">Item/Product Name</th>
                            <th>Pack</th>
                            <th>Quantity</th>
                            <th>Free Qty</th>
                            <th>MRP</th>
                            <th style="width: 3%;" class="text-center p-1">=</th>
                            <th>Cost Price</th>
                            <th>Discount %</th>
                            <th>GST %</th>
                            <th>Total Amount</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody id="purchase_items_body">
                        <?php if ($edit_mode && !empty($po_items)): ?>
                            <?php foreach($po_items as $index => $item): ?>
                                <tr>
                                    <td>
                                        <input type="hidden" name="items[<?= $index ?>][item_id]" class="item_id" value="<?= htmlspecialchars($item['item_id']) ?>">
                                        <input type="text" name="items[<?= $index ?>][item_name]" class="form-control product_search" value="<?= htmlspecialchars($item['item_name']) ?>" required>
                                    </td>
                                    <td>
                                        <select name="items[<?= $index ?>][pack_unit]" class="form-select pack_unit">
                                            <option value="">Select</option>
                                            <?php foreach($packs as $pack): ?>
                                                <option value="<?= htmlspecialchars($pack) ?>" <?= (($item['pack_unit'] ?? '') == $pack) ? 'selected' : '' ?>><?= htmlspecialchars($pack) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td><input type="number" name="items[<?= $index ?>][quantity]" class="form-control qty" value="<?= htmlspecialchars($item['quantity']) ?>" required></td>
                                    <td><input type="number" name="items[<?= $index ?>][free_quantity]" class="form-control free_qty" value="<?= htmlspecialchars($item['free_quantity']) ?>"></td>
                                    <td><input type="number" step="0.01" name="items[<?= $index ?>][mrp]" class="form-control mrp" value="<?= htmlspecialchars($item['mrp']) ?>"></td>
                                    <td class="text-center p-1"><button type="button" class="btn btn-sm btn-outline-secondary copy-mrp-btn" title="Copy MRP to Cost Price">=</button></td>
                                    <td><input type="number" step="0.01" name="items[<?= $index ?>][cost_price]" class="form-control cost_price" value="<?= htmlspecialchars($item['cost_price']) ?>" placeholder="0.00" required></td>
                                    <td><input type="number" step="0.01" name="items[<?= $index ?>][discount]" class="form-control discount_percentage" value="<?= htmlspecialchars($item['discount_percentage']) ?>"></td>
                                    <td><input type="number" step="0.01" name="items[<?= $index ?>][gst]" class="form-control gst_percentage" value="<?= htmlspecialchars($item['gst_percentage']) ?>"></td>
                                    <td><input type="text" class="form-control row_amount" readonly></td>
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
                                <td><input type="number" name="items[0][quantity]" class="form-control qty" value="1" required></td>
                                <td><input type="number" name="items[0][free_quantity]" class="form-control free_qty" value="0"></td>
                                <td><input type="number" step="0.01" name="items[0][mrp]" class="form-control mrp" value="0.00"></td>
                                <td class="text-center p-1"><button type="button" class="btn btn-sm btn-outline-secondary copy-mrp-btn" title="Copy MRP to Cost Price">=</button></td>
                                <td><input type="number" step="0.01" name="items[0][cost_price]" class="form-control cost_price" value="" placeholder="0.00" required></td>
                                <td><input type="number" step="0.01" name="items[0][discount]" class="form-control discount_percentage" value="0"></td>
                                <td><input type="number" step="0.01" name="items[0][gst]" class="form-control gst_percentage" value="0"></td>
                                <td><input type="text" class="form-control row_amount" readonly></td>
                                <td><button type="button" class="btn btn-sm btn-danger removeRowBtn"><i class="fas fa-times"></i></button></td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <button type="button" id="addRowBtn" class="btn btn-secondary"><i class="fas fa-plus"></i> Add Item</button>

            <div class="row mt-3 justify-content-end">
                <div class="col-md-4">
                    <table class="table table-sm">
                        <tr>
                            <th>Sub Total:</th>
                            <td class="text-end" id="sub_total">0.00</td>
                        </tr>
                        <tr>
                            <th>Discount:</th>
                            <td class="text-end" id="total_discount">0.00</td>
                        </tr>
                        <tr>
                            <th>GST:</th>
                            <td class="text-end" id="total_gst">0.00</td>
                        </tr>
                        <tr class="table-active">
                            <th>Grand Total:</th>
                            <td class="text-end fw-bold" id="grand_total">0.00</td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>
        <div class="card-footer text-end">
            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> <?= $edit_mode ? 'Update Purchase Order' : 'Save Purchase Order' ?></button>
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
        <td><input type="number" name="items[0][quantity]" class="form-control qty" value="1" required></td>
        <td><input type="number" name="items[0][free_quantity]" class="form-control free_qty" value="0"></td>
        <td><input type="number" step="0.01" name="items[0][mrp]" class="form-control mrp" value="0.00"></td>
        <td class="text-center p-1"><button type="button" class="btn btn-sm btn-outline-secondary copy-mrp-btn" title="Copy MRP to Cost Price">=</button></td>
        <td><input type="number" step="0.01" name="items[0][cost_price]" class="form-control cost_price" value="" placeholder="0.00" required></td>
        <td><input type="number" step="0.01" name="items[0][discount]" class="form-control discount_percentage" value="0"></td>
        <td><input type="number" step="0.01" name="items[0][gst]" class="form-control gst_percentage" value="0"></td>
        <td><input type="text" class="form-control row_amount" readonly></td>
        <td><button type="button" class="btn btn-sm btn-danger removeRowBtn"><i class="fas fa-times"></i></button></td>
    </tr>
</template>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://code.jquery.com/ui/1.13.2/jquery-ui.min.js"></script>
<link rel="stylesheet" href="https://code.jquery.com/ui/1.13.2/themes/base/jquery-ui.css">

<script src="assets/js/purchase.js"></script> 

<script>
document.addEventListener('DOMContentLoaded', function() {
    const dealerSelect = document.getElementById('dealer_id');
    const itemsBody = document.getElementById('purchase_items_body');

    dealerSelect.addEventListener('change', function() {
        const dealerId = this.value;

        if (!dealerId) {
            return;
        }

        if (confirm("Do you want to add this dealer's mapped items to the list? Existing items will be kept.")) {
            fetch(`ajax_get_dealer_items.php?dealer_id=${dealerId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.length === 0) {
                        alert('No specific items are mapped to this dealer. You can add items manually using the search.');
                        if (itemsBody.rows.length === 0) {
                           addRow();
                        }
                        return;
                    }

                    const existingItemIds = new Set();
                    itemsBody.querySelectorAll('.item_id').forEach(input => {
                        if (input.value) {
                            existingItemIds.add(input.value);
                        }
                    });
                    
                    if (itemsBody.rows.length === 1 && itemsBody.rows[0].querySelector('.item_id').value === '') {
                        itemsBody.innerHTML = '';
                    }

                    let itemsAddedCount = 0;
                    data.forEach(item => {
                        if (!existingItemIds.has(String(item.id))) {
                            addRow(item);
                            itemsAddedCount++;
                        }
                    });
                    
                    if (itemsAddedCount === 0 && data.length > 0) {
                         alert("All of this dealer's mapped items are already in the list.");
                    }

                    calculateTotals();
                })
                .catch(error => {
                    console.error('Error fetching dealer items:', error);
                    alert('Could not load items for this dealer.');
                });
        }
    });
});
</script>

<?php include 'templates/_footer.php'; ?>