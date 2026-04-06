<?php
// /cloudrx/store_admin/settings.php
include 'templates/_header.php';

// Fetch all current settings for the store, including the new item warning fields
$stmt = $pdo->prepare("SELECT *, 
    (invoice_prefix IS NOT NULL AND invoice_prefix != '') as invoice_prefix_set_once,
    (store_name IS NOT NULL AND store_name != '') as store_name_set_once,
    (address IS NOT NULL AND address != '') as address_set_once,
    (pincode IS NOT NULL AND pincode != '') as pincode_set_once,
    (state IS NOT NULL AND state != '') as state_set_once
    FROM stores WHERE id = ?");
$stmt->execute([$_SESSION['store_id']]);
$settings = $stmt->fetch(PDO::FETCH_ASSOC);
?>

<h2 class="mb-4">Clinic Settings</h2>

<?php
// Display success or error messages
if (isset($_SESSION['success_message'])) {
    echo '<div class="alert alert-success">' . $_SESSION['success_message'] . '</div>';
    unset($_SESSION['success_message']);
}
if (isset($_SESSION['error_message'])) {
    echo '<div class="alert alert-danger">' . $_SESSION['error_message'] . '</div>';
    unset($_SESSION['error_message']);
}
?>

<div class="accordion" id="settingsAccordion">
    
    <!-- Store Details Section -->
    <div class="accordion-item">
        <h2 class="accordion-header" id="headingOne">
            <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#collapseOne" aria-expanded="true" aria-controls="collapseOne">
                Store Details
            </button>
        </h2>
        <div id="collapseOne" class="accordion-collapse collapse show" aria-labelledby="headingOne" data-bs-parent="#settingsAccordion">
            <div class="accordion-body">
                <form id="storeDetailsForm" action="_actions.php" method="POST">
                    <input type="hidden" name="action" value="update_settings">
                    <div class="row">
                        <?php
                        // Define fields that can only be set once
                        $set_once_fields = [
                            'store_name' => 'Store Name',
                            'address' => 'Address',
                            'state' => 'State',
                            'pincode' => 'Pincode',
                            'invoice_prefix' => 'Invoice Prefix No.'
                        ];

                        foreach ($set_once_fields as $field_name => $label):
                            $is_set_once = ($settings[$field_name . '_set_once'] ?? 0);
                            $field_value = htmlspecialchars($settings[$field_name] ?? '');
                        ?>
                            <div class="col-md-6 mb-3">
                                <label class="form-label"><?= $label ?></label>
                                <div class="input-group">
                                    <?php if ($field_name === 'address'): ?>
                                        <textarea name="<?= $field_name ?>" class="form-control" <?= $is_set_once ? 'readonly' : '' ?>><?= $field_value ?></textarea>
                                    <?php else: ?>
                                        <input type="text" name="<?= $field_name ?>" class="form-control" value="<?= $field_value ?>" <?= $is_set_once ? 'readonly' : '' ?>>
                                    <?php endif; ?>
                                    <?php if ($is_set_once): ?>
                                        <button type="button" class="btn btn-outline-secondary btn-sm request-change-btn"
                                                data-bs-toggle="modal" data-bs-target="#changeRequestModal"
                                                data-field-name="<?= $field_name ?>"
                                                data-field-label="<?= $label ?>"
                                                data-current-value="<?= $field_value ?>">
                                            Request Change
                                        </button>
                                        <input type="hidden" name="<?= $field_name ?>_original" value="<?= $field_value ?>">
                                    <?php endif; ?>
                                </div>
                                <?php if ($is_set_once): ?>
                                    <small class="text-muted">This field can only be set once. Click "Request Change" to ask Super Admin for modification.</small>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>

                        <div class="col-md-6 mb-3">
                            <label class="form-label">Phone No.</label>
                            <input type="text" name="phone_no" class="form-control" value="<?= htmlspecialchars($settings['phone_no'] ?? '') ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">GST Number</label>
                            <input type="text" name="gst_number" class="form-control" value="<?= htmlspecialchars($settings['gst_number'] ?? '') ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">D.L. Number</label>
                            <input type="text" name="dl_number" class="form-control" value="<?= htmlspecialchars($settings['dl_number'] ?? '') ?>">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary mt-3">Save Store Details</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Documents Section -->
    <div class="accordion-item">
        <h2 class="accordion-header" id="headingTwo">
            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseTwo" aria-expanded="false" aria-controls="collapseTwo">
                Document Uploads 📁
            </button>
        </h2>
        <div id="collapseTwo" class="accordion-collapse collapse" aria-labelledby="headingTwo" data-bs-parent="#settingsAccordion">
            <div class="accordion-body">
                <form id="documentsForm" action="_actions.php" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="update_settings">
                    <p class="text-muted">Upload new files only to replace existing ones. Accepted formats: JPG, PNG, PDF.</p>
                    <div class="row">
                        <?php
                        $docs = [
                            'logo_path' => 'LOGO Upload', 'gst_state_code_doc' => 'GST State Code Doc.',
                            'dl_no_doc' => 'DL No. Doc.', 'food_licence_doc' => 'Food Licence No. Doc.',
                            'trade_license_doc' => 'Trade License Doc.', 'pharmacy_license_doc' => 'Pharmacy license Doc.'
                        ];
                        foreach ($docs as $key => $label):
                        ?>
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><?= $label ?></label>
                            <input type="file" name="<?= $key ?>" class="form-control">
                            <?php if (!empty($settings[$key])): ?>
                                <div class="mt-2">
                                    <?php if ($key == 'logo_path'): ?>
                                        <img src="documents.php?type=logo_path" alt="Logo" style="max-height: 60px; border: 1px solid #ddd; padding: 5px; border-radius: 4px;">
                                    <?php else: ?>
                                        <a href="documents.php?type=<?= $key ?>" target="_blank">View Current Document</a>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="submit" class="btn btn-primary mt-3">Save Documents</button>
                </form>
            </div>
        </div>
    </div>

    <!-- NEW: Item Warnings Section -->
    <div class="accordion-item">
        <h2 class="accordion-header" id="headingFour">
            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseFour" aria-expanded="false" aria-controls="collapseFour">
                Item Warnings ⚠️
            </button>
        </h2>
        <div id="collapseFour" class="accordion-collapse collapse" aria-labelledby="headingFour" data-bs-parent="#settingsAccordion">
            <div class="accordion-body">
                <form id="itemWarningForm" action="_actions.php" method="POST">
                    <input type="hidden" name="action" value="update_item_warning_settings">
                    <p class="text-muted">Set the warning period for expiring items. A popup will be shown for items expiring within this period.</p>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="item_warning_years" class="form-label">Years</label>
                            <input type="number" name="item_warning_years" id="item_warning_years" class="form-control" min="0" value="<?= htmlspecialchars($settings['item_warning_years'] ?? 0) ?>">
                        </div>
                        <div class="col-md-4">
                            <label for="item_warning_months" class="form-label">Months</label>
                            <input type="number" name="item_warning_months" id="item_warning_months" class="form-control" min="0" value="<?= htmlspecialchars($settings['item_warning_months'] ?? 0) ?>">
                        </div>
                        <div class="col-md-4">
                            <label for="item_warning_days" class="form-label">Days</label>
                            <input type="number" name="item_warning_days" id="item_warning_days" class="form-control" min="0" value="<?= htmlspecialchars($settings['item_warning_days'] ?? 0) ?>">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary mt-3">Save Item Warning Settings</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Terms & Conditions Section -->
    <div class="accordion-item">
        <h2 class="accordion-header" id="headingThree">
            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseThree" aria-expanded="false" aria-controls="collapseThree">
                Terms & Conditions Master 📜
            </button>
        </h2>
        <div id="collapseThree" class="accordion-collapse collapse" aria-labelledby="headingThree" data-bs-parent="#settingsAccordion">
            <div class="accordion-body">
                <form id="termsForm" action="_actions.php" method="POST">
                    <input type="hidden" name="action" value="update_settings">
                    <p class="text-muted">Set the default terms and conditions for each type of document.</p>
                    <div class="row">
                        <div class="col-md-12 mb-3">
                            <label class="form-label">Sales Invoice Terms & Conditions</label>
                            <textarea name="sales_terms_and_conditions" class="form-control" rows="4"><?= htmlspecialchars($settings['sales_terms_and_conditions'] ?? '') ?></textarea>
                        </div>
                        <div class="col-md-12 mb-3">
                            <label class="form-label">Purchase Order Terms & Conditions</label>
                            <textarea name="po_terms_and_conditions" class="form-control" rows="4"><?= htmlspecialchars($settings['po_terms_and_conditions'] ?? '') ?></textarea>
                        </div>
                        <div class="col-md-12 mb-3">
                            <label class="form-label">Purchase Entry Terms & Conditions</label>
                            <textarea name="pe_terms_and_conditions" class="form-control" rows="4"><?= htmlspecialchars($settings['pe_terms_and_conditions'] ?? '') ?></textarea>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary mt-3">Save Terms & Conditions</button>
                </form>
            </div>
        </div>
    </div>
</div>


<div class="modal fade" id="changeRequestModal" tabindex="-1" aria-labelledby="changeRequestModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="changeRequestModalLabel">Request Change for <span id="modalFieldName"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="changeRequestForm" action="_actions.php" method="POST">
                <div class="modal-body">
                    <div id="changeRequestAlertContainer"></div>
                    <input type="hidden" name="action" value="submit_change_request">
                    <input type="hidden" name="field_name" id="requestFieldName">
                    <input type="hidden" name="current_value" id="requestCurrentValue">
                    
                    <div class="mb-3">
                        <label for="requestedNewValue" class="form-label">Requested New Value</label>
                        <input type="text" class="form-control" id="requestedNewValue" name="requested_new_value" required>
                    </div>

                    <div class="mb-3">
                        <label for="reason" class="form-label">Reason for Change Request</label>
                        <textarea class="form-control" id="reason" name="reason" rows="3" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Submit Request</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const changeRequestModal = new bootstrap.Modal(document.getElementById('changeRequestModal'));
    const modalFieldNameSpan = document.getElementById('modalFieldName');
    const requestFieldNameInput = document.getElementById('requestFieldName');
    const requestCurrentValueInput = document.getElementById('requestCurrentValue');
    const requestedNewValueInput = document.getElementById('requestedNewValue');
    const changeRequestForm = document.getElementById('changeRequestForm');
    const changeRequestAlertContainer = document.getElementById('changeRequestAlertContainer');

    document.querySelectorAll('.request-change-btn').forEach(button => {
        button.addEventListener('click', function() {
            const fieldName = this.dataset.fieldName;
            const fieldLabel = this.dataset.fieldLabel;
            const currentValue = this.dataset.currentValue;

            modalFieldNameSpan.textContent = fieldLabel;
            requestFieldNameInput.value = fieldName;
            requestCurrentValueInput.value = currentValue;
            requestedNewValueInput.value = currentValue; // Pre-fill with current value

            changeRequestAlertContainer.innerHTML = ''; // Clear any previous alerts
        });
    });

    changeRequestForm.addEventListener('submit', function(event) {
        changeRequestAlertContainer.innerHTML = ''; // Clear previous alerts

        if (requestedNewValueInput.value.trim() === '') {
            displayChangeRequestAlert('Requested new value cannot be empty.', 'danger');
            event.preventDefault();
            return false;
        }

        if (document.getElementById('reason').value.trim() === '') {
            displayChangeRequestAlert('Reason for change is required.', 'danger');
            event.preventDefault();
            return false;
        }
    });

    function displayChangeRequestAlert(message, type = 'danger') {
        changeRequestAlertContainer.innerHTML = `<div class="alert alert-${type} alert-dismissible fade show" role="alert">
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>`;
    }

    // Check for server-side messages after redirection
    const serverMessage = '<?php echo isset($_SESSION["change_request_message"]) ? $_SESSION["change_request_message"] : ""; ?>';
    const messageType = '<?php echo isset($_SESSION["change_request_message_type"]) ? $_SESSION["change_request_message_type"] : ""; ?>';

    if (serverMessage) {
        displayChangeRequestAlert(serverMessage, messageType);
        // If it's an error, re-open the modal
        if (messageType === 'danger') {
            changeRequestModal.show();
        }
        <?php
        // Clear the session messages after displaying
        unset($_SESSION['change_request_message']);
        unset($_SESSION['change_request_message_type']);
        ?>
    }
});
</script>

<?php include 'templates/_footer.php'; ?>
