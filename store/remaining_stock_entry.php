<?php
// /cloudrx/store_admin/remaining_stock_entry.php
include 'templates/_header.php';

$store_id = $_SESSION['store_id'];
$can_create_for_other_branches = has_permission('create_for_other_branches');

// Fetch item packs for "Pack" dropdown from the Pack Master
$stmt_packs = $pdo->prepare("SELECT pack_name FROM item_packs WHERE store_id = ? AND status = 'Active' ORDER BY pack_name");
$stmt_packs->execute([$store_id]);
$packs = $stmt_packs->fetchAll(PDO::FETCH_COLUMN);

// Fetch branches for the new dropdown
$stmt_branches = $pdo->prepare("SELECT id, branch_name FROM branches WHERE store_id = ? AND is_active = 1 ORDER BY branch_name");
$stmt_branches->execute([$store_id]);
$all_branches = $stmt_branches->fetchAll(PDO::FETCH_ASSOC);

?>

<form id="remainingStockEntryForm" action="_actions.php" method="POST">
    <input type="hidden" name="action" value="add_remaining_stock_entry">
    <div class="card purchase-entry-card mx-auto">
        <div class="card-header">
            <h5 class="mb-0">Remaining Stock Entry</h5>
        </div>
        <div class="card-body">
            <?php
            if (isset($_SESSION['error_message'])) {
                echo '<div class="alert alert-danger"><strong>Error:</strong> ' . htmlspecialchars($_SESSION['error_message']) . '</div>';
                unset($_SESSION['error_message']);
            }
            ?>
            <div class="alert alert-info">
                Please enter all existing physical stock of your items. This entry will directly update your inventory.
            </div>

            <div class="row mb-3">
                <div class="col-md-4">
                    <label for="branch_id" class="form-label">Branch <span class="text-danger">*</span></label>
                    <select id="branch_id" name="branch_id" class="form-select" <?= !$can_create_for_other_branches ? 'disabled' : '' ?> required>
                        <option value="">Select Branch</option>
                        <?php
                        $selected_branch = $_SESSION['branch_id'] ?? '';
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
                    </tbody>
                </table>
            </div>
            <button type="button" id="addRowBtn" class="btn btn-secondary"><i class="fas fa-plus"></i> Add Product</button>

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
                        <tr class="table-active fs-5">
                            <th>Grand Total:</th>
                            <td class="text-end" id="grand_total">0.00</td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>
        <div class="card-footer text-end">
            <?php if (has_permission('create_remaining_stock_entry')): ?>
                <button type="button" class="doneRemainingStockBtn btn btn-success ms-2"><i class="fas fa-check-circle"></i> Done Uploading All Stock</button>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i>Save Entry</button>
        </div>
    </div>
</form>

<div class="modal fade" id="confirmRemainingStockModal" tabindex="-1" aria-labelledby="confirmRemainingStockModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="confirmRemainingStockModalLabel">Confirm Action</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center">
                <p class="lead">Once confirmed, you will **never** be able to add remaining stock again.</p>
                
                <div id="graphicalPuzzleContainer" class="my-3">
                    <label class="form-label fw-bold">1. Slide the piece to solve:</label>
                    <div id="puzzle-container" class="mx-auto">
                        <div id="puzzle-background"></div>
                        <div id="puzzle-piece" class="ui-widget-content"></div>
                        <div id="puzzle-slot"></div>
                    </div>
                </div>
                <div id="mathPuzzleContainer" class="my-3" style="display: none;">
                    <hr>
                    <label for="mathPuzzleAnswer" class="form-label fw-bold">2. Solve the equation:</label>
                    <div class="d-flex justify-content-center align-items-center">
                        <span id="mathPuzzleQuestion" class="me-2 fs-5"></span>
                        <input type="number" class="form-control" id="mathPuzzleAnswer" style="width: 80px;">
                    </div>
                </div>
                <small id="puzzleFeedback" class="form-text fw-bold"></small>
            </div>
            <div class="modal-footer justify-content-center">
                <button type="button" class="btn btn-primary" id="confirmStockUploadYesBtn" disabled>Yes, Done!</button>
                <button type="button" class="btn btn-secondary" id="confirmStockUploadLaterBtn" disabled>No, I'll Add More Later</button>
            </div>
        </div>
    </div>
</div>
<div class="modal fade" id="successModal" tabindex="-1" aria-labelledby="successModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title" id="successModalLabel">Success!</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p id="successModalMessage"></p>
            </div>
            <div class="modal-footer">
                <?php if (has_permission('create_remaining_stock_entry')): ?>
                <button type="button" class="doneRemainingStockBtn btn btn-success ms-2"><i class="fas fa-check-circle"></i> Done Uploading All Stock</button>
            <?php endif; ?>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">No, I'll Add More Later</button>
            </div>
        </div>
    </div>
</div>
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

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://code.jquery.com/ui/1.13.2/jquery-ui.min.js"></script>
<link rel="stylesheet" href="https://code.jquery.com/ui/1.13.2/themes/base/jquery-ui.css">
<script src="assets/js/purchase.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('remainingStockEntryForm');
    const successModalEl = document.getElementById('successModal');
    const successModal = new bootstrap.Modal(successModalEl);
    const successModalMessage = document.getElementById('successModalMessage');
    if(form) {
        form.addEventListener('submit', function(event) {
            event.preventDefault(); 
            const branchSelect = document.getElementById('branch_id');
            if (!branchSelect.value) {
                alert('Please select a branch before saving.');
                return;
            }
            if (document.querySelectorAll('#purchase_items_body tr').length === 0) {
                alert('Please add at least one item before saving.');
                return;
            }
            const formData = new FormData(form);
            fetch('_actions.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    successModalMessage.textContent = data.message || 'Remaining stock updated successfully!';
                    successModal.show();
                    form.reset();
                    document.getElementById('purchase_items_body').innerHTML = '';
                    calculateTotals();
                    addRow();
                } else {
                    alert('Error: ' + (data.message || 'An unknown error occurred.'));
                }
            })
            .catch(error => {
                console.error('Submission Error:', error);
                alert('A network or server error occurred. Please try again.');
            });
        });
    }
    const confirmModalElement = document.getElementById('confirmRemainingStockModal');
    const puzzleFeedbackEl = document.getElementById('puzzleFeedback');
    const yesBtn = document.getElementById('confirmStockUploadYesBtn');
    const laterBtn = document.getElementById('confirmStockUploadLaterBtn');
    const puzzleImages = [ 'assets/images/puzzle1.jpg', 'assets/images/puzzle2.jpg', 'assets/images/puzzle3.jpg' ];
    let isSliderPuzzleSolved = false;
    let isMathPuzzleSolved = false;
    const graphicalPuzzleContainer = document.getElementById('graphicalPuzzleContainer');
    const $background = $('#puzzle-background');
    const $piece = $('#puzzle-piece');
    const $slot = $('#puzzle-slot');
    const mathPuzzleContainer = document.getElementById('mathPuzzleContainer');
    const mathQuestionEl = document.getElementById('mathPuzzleQuestion');
    const mathAnswerEl = document.getElementById('mathPuzzleAnswer');
    let mathCorrectAnswer = 0;
    function finalizePuzzles() {
        if (isSliderPuzzleSolved && isMathPuzzleSolved) {
            puzzleFeedbackEl.textContent = 'All puzzles solved! You can now proceed.';
            puzzleFeedbackEl.className = 'form-text text-success fw-bold';
            yesBtn.disabled = false;
            laterBtn.disabled = false;
        }
    }
    function initializeSliderPuzzle() {
        const randomImage = puzzleImages[Math.floor(Math.random() * puzzleImages.length)];
        $background.css('background-image', `url('${randomImage}')`);
        $piece.css('background-image', `url('${randomImage}')`);
        const targetLeft = 200;
        const randomTop = Math.floor(Math.random() * 100);
        $piece.css({ top: randomTop + 'px', left: '0px', 'background-position': `-${targetLeft}px -${randomTop}px` });
        $slot.css({ top: randomTop + 'px' });
        $piece.draggable({
            axis: 'x',
            containment: '#puzzle-container',
            stop: function(event, ui) {
                if (Math.abs(ui.position.left - targetLeft) < 5) {
                    isSliderPuzzleSolved = true;
                    $piece.draggable('disable');
                    graphicalPuzzleContainer.style.display = 'none';
                    mathPuzzleContainer.style.display = 'block';
                    puzzleFeedbackEl.textContent = 'First puzzle solved! Now solve the next one.';
                    puzzleFeedbackEl.className = 'form-text text-primary';
                } else {
                    $(this).animate({ left: 0 }, 200);
                }
            }
        });
        $piece.draggable('enable');
    }
    function generateMathPuzzle() {
        const num1 = Math.floor(Math.random() * 10) + 1;
        const num2 = Math.floor(Math.random() * 10) + 1;
        mathCorrectAnswer = num1 + num2;
        mathQuestionEl.textContent = `${num1} + ${num2} = ?`;
        mathAnswerEl.value = '';
        mathAnswerEl.disabled = false;
    }
    mathAnswerEl.addEventListener('input', function() {
        if (parseInt(this.value, 10) === mathCorrectAnswer) {
            isMathPuzzleSolved = true;
            mathAnswerEl.disabled = true;
            finalizePuzzles();
        }
    });
    confirmModalElement.addEventListener('show.bs.modal', function() {
        isSliderPuzzleSolved = false;
        isMathPuzzleSolved = false;
        puzzleFeedbackEl.textContent = '';
        puzzleFeedbackEl.className = 'form-text';
        yesBtn.disabled = true;
        laterBtn.disabled = true;
        graphicalPuzzleContainer.style.display = 'block';
        mathPuzzleContainer.style.display = 'none';
        initializeSliderPuzzle();
        generateMathPuzzle();
    });
    const doneButtons = document.querySelectorAll('.doneRemainingStockBtn');
    if (doneButtons) {
        doneButtons.forEach(button => {
            button.addEventListener('click', function() {
                const successModal = bootstrap.Modal.getInstance(document.getElementById('successModal'));
                if (successModal) {
                    successModal.hide();
                }
                const confirmModal = new bootstrap.Modal(confirmModalElement);
                confirmModal.show();
            });
        });
    }
    yesBtn.addEventListener('click', function() {
        window.location.href = '_actions.php?action=complete_initial_stock_upload';
    });
    laterBtn.addEventListener('click', function() {
        window.location.href = 'dashboard.php';
    });
});
</script>

<?php include 'templates/_footer.php'; ?>