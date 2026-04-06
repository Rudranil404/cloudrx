<?php
// /cloudrx/store_admin/new_sales.php
include 'templates/_header.php';

$edit_mode = isset($_GET['edit_id']);
$can_create_for_other_branches = has_permission('create_for_other_branches');

// --- Granular Permission Check ---
if ($edit_mode) {
    if (!has_permission('edit_sales_invoice')) {
        echo "<div class='alert alert-danger'><strong>Access Denied:</strong> You do not have permission to edit sales invoices.</div>";
        include 'templates/_footer.php';
        exit();
    }
} else {
    if (!has_permission('create_sales_invoice')) {
        echo "<div class='alert alert-danger'><strong>Access Denied:</strong> You do not have permission to create new sales invoices.</div>";
        include 'templates/_footer.php';
        exit();
    }
}

$store_id = $_SESSION['store_id'];
$stmt_branches = $pdo->prepare("SELECT id, branch_name FROM branches WHERE store_id = ? AND is_active = 1 ORDER BY branch_name");
$stmt_branches->execute([$store_id]);
$all_branches = $stmt_branches->fetchAll(PDO::FETCH_ASSOC);
$invoice_to_edit = null;
$invoice_items_to_edit = [];

if (isset($_GET['edit_id'])) {
    $edit_mode = true;
    $invoice_id = $_GET['edit_id'];

    $stmt_invoice = $pdo->prepare("SELECT * FROM sales_invoices WHERE id = ? AND store_id = ?");
    $stmt_invoice->execute([$invoice_id, $store_id]);
    $invoice_to_edit = $stmt_invoice->fetch(PDO::FETCH_ASSOC);

    if (!$invoice_to_edit) {
        $_SESSION['error_message'] = "Sales Invoice not found or you don't have permission to edit it.";
        header('Location: sales_list.php');
        exit();
    }

    $stmt_items = $pdo->prepare("
        SELECT sii.*, i.item_name, i.hsn_code,
               i.is_discount_not_allowed, i.is_schedule_product, i.is_high_risk_medicine,
               i.is_break_sale_not_allowed, i.is_non_mediclaim_product, i.is_dpco_product,
               i.is_hazardous_product, i.dpco_message
        FROM sales_invoice_items sii
        JOIN items i ON sii.item_id = i.id
        WHERE sii.sales_invoice_id = ?
    ");
    $stmt_items->execute([$invoice_id]);
    $invoice_items_to_edit = $stmt_items->fetchAll(PDO::FETCH_ASSOC);

    foreach ($invoice_items_to_edit as $key => $item) {
        $stmt_stock = $pdo->prepare("SELECT quantity FROM item_stock WHERE id = ? AND store_id = ?");
        $stmt_stock->execute([$item['item_stock_id'], $store_id]);
        $current_stock_total = $stmt_stock->fetchColumn();
        $invoice_items_to_edit[$key]['current_stock'] = $current_stock_total;
    }
}

?>
<form id="salesForm" action="_actions.php" method="POST" enctype="multipart/form-data">
    <input type="hidden" name="action" value="<?= $edit_mode ? 'update_sales_invoice' : 'create_sales_invoice' ?>">
    <?php if ($edit_mode): ?>
        <input type="hidden" name="invoice_id" value="<?= htmlspecialchars($invoice_to_edit['id']) ?>">
    <?php endif; ?>

    <div class="card sales-form-card">
        <div class="card-header">
            <h5 class="mb-0"><?= $edit_mode ? 'Edit Sales Invoice #' . htmlspecialchars($invoice_to_edit['invoice_no']) : 'New Sales Invoice' ?></h5>
        </div>
        <div class="card-body">
            <?php
            if (isset($_SESSION['error_message'])) {
                echo '<div class="alert alert-danger">' . htmlspecialchars($_SESSION['error_message']) . '</div>';
                unset($_SESSION['error_message']);
            }
            if (isset($_SESSION['success_message'])) {
                 echo '<div class="alert alert-success">' . htmlspecialchars($_SESSION['success_message']) . '</div>';
                 unset($_SESSION['success_message']);
            }
            ?>

            <div class="row mb-3">
                <div class="col-md-6">
                    <label for="customer_name" class="form-label">Patient Name <span class="text-danger">*</span></label>
                    <input type="text" id="customer_name" name="customer_name" class="form-control" placeholder="Enter patient name" value="<?= htmlspecialchars($invoice_to_edit['customer_name'] ?? '') ?>" required>
                </div>
                <div class="col-md-3">
                    <label for="age" class="form-label">Age</label>
                    <input type="number" id="age" name="age" class="form-control" value="<?= htmlspecialchars($invoice_to_edit['patient_age'] ?? '') ?>">
                </div>
                <div class="col-md-3">
                    <label for="sex" class="form-label">Sex</label>
                    <select id="sex" name="sex" class="form-select">
                        <option value="">Select</option>
                        <option value="Male" <?= (($invoice_to_edit['patient_sex'] ?? '') == 'Male') ? 'selected' : '' ?>>Male</option>
                        <option value="Female" <?= (($invoice_to_edit['patient_sex'] ?? '') == 'Female') ? 'selected' : '' ?>>Female</option>
                        <option value="Other" <?= (($invoice_to_edit['patient_sex'] ?? '') == 'Other') ? 'selected' : '' ?>>Other</option>
                    </select>
                </div>
            </div>
            <div class="row mb-3">
                <div class="col-md-6">
                    <label for="doctor_name" class="form-label">Referring Doctor</label>
                    <input type="text" id="doctor_name" name="doctor_name" class="form-control" placeholder="Search or enter doctor's name" value="<?= htmlspecialchars($invoice_to_edit['doctor_name'] ?? '') ?>">
                    <small class="form-text text-muted">Start typing a name to search existing doctors.</small>
                </div>
                <div class="col-md-6">
                    <label for="customer_phone" class="form-label">Phone No.</label>
                    <input type="text" id="customer_phone" name="customer_phone" class="form-control" value="<?= htmlspecialchars($invoice_to_edit['customer_phone'] ?? '') ?>">
                </div>
            </div>
             <div class="row mb-3">
                <div class="col-md-6">
                    <label for="branch_id" class="form-label">Branch <span class="text-danger">*</span></label>
                    <select id="branch_id" name="branch_id" class="form-select" <?= !$can_create_for_other_branches ? 'disabled' : '' ?> required>
                        <option value="">Select Branch</option>
                        <?php
                        $selected_branch = $invoice_to_edit['branch_id'] ?? ($_SESSION['branch_id'] ?? '');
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
                <div class="col-md-6">
                     <label for="prescription_doc" class="form-label">Doctor's Prescription</label>
                     <input type="file" class="form-control" id="prescription_doc" name="prescription_doc">
                     <?php if ($edit_mode && !empty($invoice_to_edit['prescription_doc'])): ?>
                         <small class="text-muted">Existing prescription uploaded. Upload new to replace.</small>
                         <a href="documents.php?type=prescription_doc&id=<?= $invoice_to_edit['id'] ?>" target="_blank" class="btn btn-sm btn-outline-info ms-2">View Existing</a>
                     <?php endif; ?>
                 </div>
             </div>
             <hr>

            <div class="table-responsive">
                <table class="table table-bordered">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 15%;">Product Name*</th>
                            <th style="width: 10%;">Batch No.</th>
                            <th style="width: 10%;">Expiry</th>
                            <th style="width: 12%;">Quantity*</th>
                            <th style="width: 10%;">MRP*</th>
                            <th style="width: 10%;">Discount %</th>
                            <th style="width: 10%;">GST %</th>
                            <th style="width: 10%;">Total Amount</th>
                            <th style="width: 5%;"></th>
                        </tr>
                    </thead>
                    <tbody id="sales_items_body">
                        <?php if ($edit_mode && !empty($invoice_items_to_edit)): ?>
                            <?php foreach ($invoice_items_to_edit as $index => $item):
                                $item_json = htmlspecialchars(json_encode($item), ENT_QUOTES, 'UTF-8');
                            ?>
                                <tr data-item-json='<?= $item_json ?>'>
                                    <td>
                                        <input type="hidden" name="items[<?= $index ?>][item_id]" class="item_id" value="<?= htmlspecialchars($item['item_id']) ?>">
                                        <input type="hidden" name="items[<?= $index ?>][item_stock_id]" class="item_stock_id" value="<?= htmlspecialchars($item['item_stock_id']) ?>">
                                        <input type="text" name="items[<?= $index ?>][item_name]" class="form-control product_search" value="<?= htmlspecialchars($item['item_name']) ?>" required>
                                    </td>
                                    <td><input type="text" name="items[<?= $index ?>][batch_no]" class="form-control batch_no" value="<?= htmlspecialchars($item['batch_no']) ?>" readonly></td>
                                    <td><input type="text" name="items[<?= $index ?>][expiry_date]" class="form-control expiry_date" value="<?= htmlspecialchars($item['expiry_date']) ?>" readonly></td>
                                    <td>
                                        <div class="input-group">
                                            <button class="btn btn-outline-secondary qty-btn" type="button" data-op="-1">-</button>
                                            <input type="number" name="items[<?= $index ?>][quantity]" class="form-control qty" value="<?= htmlspecialchars($item['qty']) ?>" min="1" max="<?= htmlspecialchars($item['qty'] + $item['current_stock']) ?>" required>
                                            <button class="btn btn-outline-secondary qty-btn" type="button" data-op="1">+</button>
                                        </div>
                                    </td>
                                    <td><input type="number" step="0.01" name="items[<?= $index ?>][mrp]" class="form-control mrp" value="<?= htmlspecialchars($item['mrp']) ?>" readonly></td>
                                    <td><input type="number" step="0.01" name="items[<?= $index ?>][discount_percentage]" class="form-control discount_percentage" value="<?= htmlspecialchars($item['discount_percentage']) ?>"></td>
                                    <td><input type="number" step="0.01" name="items[<?= $index ?>][tax_percentage]" class="form-control tax_percentage" value="<?= htmlspecialchars($item['tax_percentage']) ?>"></td>
                                    <td><input type="text" name="items[<?= $index ?>][amount]" class="form-control row_amount" readonly></td>
                                    <td>
                                        <div class="d-flex align-items-center restriction-icons-container">
                                            <button type="button" class="btn btn-sm btn-danger removeRowBtn"><i class="fas fa-times"></i></button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td>
                                    <input type="hidden" name="items[0][item_id]" class="item_id">
                                    <input type="hidden" name="items[0][item_stock_id]" class="item_stock_id">
                                    <input type="text" name="items[0][item_name]" class="form-control product_search" placeholder="Search item..." required>
                                </td>
                                <td><input type="text" name="items[0][batch_no]" class="form-control batch_no" readonly></td>
                                <td><input type="text" name="items[0][expiry_date]" class="form-control expiry_date" readonly></td>
                                <td>
                                    <div class="input-group">
                                        <button class="btn btn-outline-secondary qty-btn" type="button" data-op="-1">-</button>
                                        <input type="number" name="items[0][quantity]" class="form-control qty" value="1" min="1" required>
                                        <button class="btn btn-outline-secondary qty-btn" type="button" data-op="1">+</button>
                                    </div>
                                </td>
                                <td><input type="number" step="0.01" name="items[0][mrp]" class="form-control mrp" readonly></td>
                                <td><input type="number" step="0.01" name="items[0][discount_percentage]" class="form-control discount_percentage" value="0"></td>
                                <td><input type="number" step="0.01" name="items[0][tax_percentage]" class="form-control tax_percentage" value="0"></td>
                                <td><input type="text" name="items[0][amount]" class="form-control row_amount" readonly></td>
                                <td>
                                    <div class="d-flex align-items-center restriction-icons-container">
                                        <button type="button" class="btn btn-sm btn-danger removeRowBtn"><i class="fas fa-times"></i></button>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <button type="button" id="addSalesRowBtn" class="btn btn-secondary"><i class="fas fa-plus"></i> Add Product</button>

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
                            <td class="text-end" id="total_tax">0.00</td>
                        </tr>
                        <tr class="table-info">
                            <th>Total:</th>
                            <td class="text-end" id="total">0.00</td>
                        </tr>
                        <tr class="table-light">
                            <th>Round Off:</th>
                            <td class="text-end" id="round_off">0.00</td>
                        </tr>
                        <tr class="table-success fw-bold">
                            <th>Grand Total:</th>
                            <td class="text-end" id="grand_total">0.00</td>
                        </tr>
                    </table>
                </div>
            </div>

            <div class="row mt-3 justify-content-end">
                <div class="col-md-4">
                    <div class="card p-3 bg-light">
                        <div class="mb-3">
                            <label for="payment_method" class="form-label fw-bold">Payment Method</label>
                            <select id="payment_method" name="payment_method" class="form-select">
                                <option value="Cash" <?= (($invoice_to_edit['payment_method'] ?? '') == 'Cash') ? 'selected' : '' ?>>Cash</option>
                                <option value="Card" <?= (($invoice_to_edit['payment_method'] ?? '') == 'Card') ? 'selected' : '' ?>>Card</option>
                                <option value="UPI" <?= (($invoice_to_edit['payment_method'] ?? '') == 'UPI') ? 'selected' : '' ?>>UPI</option>
                                <option value="Online" <?= (($invoice_to_edit['payment_method'] ?? '') == 'Online') ? 'selected' : '' ?>>Online</option>
                                <option value="Other" <?= (($invoice_to_edit['payment_method'] ?? '') == 'Other') ? 'selected' : '' ?>>Other</option>
                            </select>
                        </div>
                        <div id="card_transaction_details_section" class="mb-3 d-none">
                            <label for="card_transaction_details" class="form-label">Card Transaction Details</label>
                            <textarea name="card_transaction_details" id="card_transaction_details" class="form-control" rows="2" placeholder="e.g., Transaction ID, Last 4 digits of card..."><?= htmlspecialchars($invoice_to_edit['card_transaction_details'] ?? '') ?></textarea>
                        </div>
                        <input type="hidden" name="card_transaction_charge_applied" id="card_transaction_charge_applied" value="<?= htmlspecialchars($invoice_to_edit['card_transaction_charge_applied'] ?? '0') ?>">
                        <input type="hidden" name="card_transaction_charge_amount" id="card_transaction_charge_amount" value="<?= htmlspecialchars($invoice_to_edit['card_transaction_charge_amount'] ?? '0.00') ?>">
                        <div class="mb-3">
                            <label for="amount_paid" class="form-label fw-bold">Amount Paid by Customer</label>
                            <input type="number" step="0.01" class="form-control form-control-lg" id="amount_paid" name="amount_paid" value="<?= htmlspecialchars($invoice_to_edit['amount_paid'] ?? '0.00') ?>">
                        </div>
                        <div class="d-flex justify-content-between align-items-center fw-bold fs-5">
                            <span>Balance Due:</span>
                            <span id="balance_due">0.00</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="card-footer text-end">
            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> <?= $edit_mode ? 'Update & Print' : 'Save & Print' ?></button>
            <?php if ($edit_mode): ?>
                <a href="sales_list.php" class="btn btn-secondary">Cancel Edit</a>
            <?php endif; ?>
        </div>
    </div>
</form>

<div class="modal fade" id="itemRestrictionsModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title"><i class="fas fa-exclamation-triangle"></i> Item Restrictions</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p id="restrictionMessage" class="fw-bold"></p>
                <ul id="restrictionList"></ul>
                <p id="dpcoMessage" class="mt-2 text-danger"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
<div class="modal fade" id="outOfStockModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title"><i class="fas fa-exclamation-circle"></i> Out of Stock</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="lead text-center">The selected item is currently out of stock.</p>
            </div>
            <div class="modal-footer justify-content-center">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">OK</button>
            </div>
        </div>
    </div>
</div>
<div class="modal fade" id="expiredWarningModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title"><i class="fas fa-exclamation-triangle"></i> Expired Item</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="lead text-center">The selected item has expired and cannot be added.</p>
            </div>
            <div class="modal-footer justify-content-center">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">OK</button>
            </div>
        </div>
    </div>
</div>

<template id="sales_row_template">
    <tr>
        <td>
            <input type="hidden" name="items[0][item_id]" class="item_id">
            <input type="hidden" name="items[0][item_stock_id]" class="item_stock_id">
            <input type="text" name="items[0][item_name]" class="form-control product_search" placeholder="Search item..." required>
        </td>
        <td><input type="text" name="items[0][batch_no]" class="form-control batch_no" readonly></td>
        <td><input type="text" name="items[0][expiry_date]" class="form-control expiry_date" readonly></td>
        <td>
             <div class="input-group">
                <button class="btn btn-outline-secondary qty-btn" type="button" data-op="-1">-</button>
                <input type="number" name="items[0][quantity]" class="form-control qty" value="1" min="1" required>
                <button class="btn btn-outline-secondary qty-btn" type="button" data-op="1">+</button>
            </div>
        </td>
        <td><input type="number" step="0.01" name="items[0][mrp]" class="form-control mrp" readonly></td>
        <td><input type="number" step="0.01" name="items[0][discount_percentage]" class="form-control discount_percentage" value="0"></td>
        <td><input type="number" step="0.01" name="items[0][tax_percentage]" class="form-control tax_percentage" value="0"></td>
        <td><input type="text" name="items[0][amount]" class="form-control row_amount" readonly></td>
        <td>
            <div class="d-flex align-items-center restriction-icons-container">
                <div class="restriction-icon restriction-discount me-1" style="cursor: pointer; display: none;" title="Discount not allowed">
                    <i class="fas fa-tags text-danger"></i>
                </div>
                <div class="restriction-icon restriction-schedule me-1" style="cursor: pointer; display: none;" title="Schedule Product (Prescription Required)">
                    <i class="fas fa-file-prescription text-info"></i>
                </div>
                <button type="button" class="btn btn-sm btn-danger removeRowBtn"><i class="fas fa-times"></i></button>
            </div>
        </td>
    </tr>
</template>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://code.jquery.com/ui/1.13.2/jquery-ui.min.js"></script>
<link rel="stylesheet" href="https://code.jquery.com/ui/1.13.2/themes/base/jquery-ui.css">

<script src="assets/js/sales.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const itemRestrictionsModal = new bootstrap.Modal(document.getElementById('itemRestrictionsModal'));
        const restrictionList = document.getElementById('restrictionList');
        const restrictionMessage = document.getElementById('restrictionMessage');
        const dpcoMessage = document.getElementById('dpcoMessage');
        
        $("#doctor_name").autocomplete({
            source: function(request, response) {
                $.ajax({
                    url: "ajax_search_doctors.php",
                    dataType: "json",
                    data: {
                        term: request.term
                    },
                    success: function(data) {
                        response(data);
                    }
                });
            },
            minLength: 2,
            select: function(event, ui) {
                $(this).val(ui.item.value);
                return false;
            }
        });

        window.showItemRestrictions = function(item) {
            const restrictions = [];
            let hasAnyRestriction = false;

            if (item.is_discount_not_allowed == 1) { restrictions.push('Discount is not allowed on this product.'); hasAnyRestriction = true; }
            if (item.is_schedule_product == 1) { restrictions.push('This is a Schedule Product and requires a valid prescription.'); hasAnyRestriction = true; }

            if (!hasAnyRestriction) {
                return;
            }

            restrictionMessage.textContent = `Alert: The selected item, "${item.item_name}", has the following restrictions:`;
            
            restrictionList.innerHTML = '';
            restrictions.forEach(res => {
                const li = document.createElement('li');
                li.textContent = res;
                restrictionList.appendChild(li);
            });

            if (item.is_dpco_product == 1 && item.dpco_message) {
                dpcoMessage.textContent = `DPCO Message: ${item.dpco_message}`;
            } else {
                dpcoMessage.textContent = '';
            }

            itemRestrictionsModal.show();
        };

        window.checkScheduleProductPresence = function() {
            // This function is now empty as the prescription row is always visible.
        };

        $(document).on('click', '.removeRowBtn', function() {
             setTimeout(window.checkScheduleProductPresence, 50);
        });

        <?php if ($edit_mode): ?>
            window.checkScheduleProductPresence();
            window.calculateTotals();
        <?php endif; ?>
    });
</script>

<?php include 'templates/_footer.php'; ?>