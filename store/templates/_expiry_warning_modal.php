<?php
// /cloudrx/store_admin/templates/_expiry_warning_modal.php
// This file is included from _header.php where $current_warning_type, $warning_message, $warning_label are set.
?>

<div class="modal fade" id="expiryWarningModal" tabindex="-1" aria-labelledby="expiryWarningModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header bg-danger text-white">
        <h5 class="modal-title" id="expiryWarningModalLabel">
            <?= htmlspecialchars($warning_label) ?>
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body text-center">
        <p class="lead"><strong><?= htmlspecialchars($warning_message) ?></strong></p>
        <?php /*
        Removed "Don't show this message again" checkbox:
        <div class="form-check mt-3">
            <input class="form-check-input" type="checkbox" id="dontShowExpiryAgain">
            <label class="form-check-label" for="dontShowExpiryAgain">
                Don't show this message again
            </label>
        </div>
        */ ?>
      </div>
      <div class="modal-footer justify-content-center">
        <button type="button" class="btn btn-primary dismiss-expiry-warning" data-warning-type="<?= htmlspecialchars($current_warning_type) ?>">Got It! Never Show Again</button>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const expiryWarningModalEl = document.getElementById('expiryWarningModal');
    const expiryWarningModal = new bootstrap.Modal(expiryWarningModalEl);

    // Show the modal immediately on page load if it's rendered by PHP
    expiryWarningModal.show();

    const dismissButton = expiryWarningModalEl.querySelector('.dismiss-expiry-warning');

    // Function to handle dismissal logic (always temporary now)
    function handleDismissal() {
        const warningType = dismissButton.dataset.warningType; // 'warning_1' or 'warning_2'

        const formData = new FormData();
        formData.append('action', 'dismiss_expiry_warning');
        formData.append('warning_type', warningType);
        formData.append('dismiss_permanently', '0'); // Always send '0' as it's a temporary dismissal

        fetch('_actions.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                console.log('Expiry warning temporarily dismissed successfully.');
            } else {
                console.error('Failed to update expiry warning dismissal status:', data.message);
            }
        })
        .catch(error => {
            console.error('Error dismissing expiry warning:', error);
        });

        expiryWarningModal.hide(); // Always hide the modal after action
    }

    // Event listener for the "Got It!" button
    dismissButton.addEventListener('click', function() {
        handleDismissal(); // Always call the handler for temporary dismissal
    });

    // Event listener for the close (X) button
    const closeButton = expiryWarningModalEl.querySelector('.btn-close');
    closeButton.addEventListener('click', function() {
        handleDismissal(); // Always call the handler for temporary dismissal
    });

    // If the modal is dismissed by pressing ESC or clicking outside
    expiryWarningModalEl.addEventListener('hide.bs.modal', function () {
        // This event fires regardless of how the modal is closed.
        // If the dismiss button or close button was used, their logic already ran.
        // This handles cases where user presses ESC or clicks outside,
        // and treats it as a temporary dismissal.
        handleDismissal();
    });
});
</script>