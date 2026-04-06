</div> <footer class="text-center mt-5 mb-3"> <p>&copy; <?= date('Y') ?> CloudRx Pharmacy. All Rights Reserved.</p>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/script.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // For Reset Password Modal
    var resetPasswordModal = document.getElementById('resetPasswordModal');
    if (resetPasswordModal) {
        resetPasswordModal.addEventListener('show.bs.modal', function (event) {
            // Button that triggered the modal
            var button = event.relatedTarget;
            // Extract info from data-store-id attributes
            var storeId = button.getAttribute('data-store-id');

            // Update the modal's hidden input with the store ID
            var modalStoreIdInput = resetPasswordModal.querySelector('#reset_store_id');
            modalStoreIdInput.value = storeId;
        });
    }

    // NEW: Logic for dismissing dashboard alerts
    document.querySelectorAll('.dashboard-alert .close-btn').forEach(button => {
        button.addEventListener('click', function() {
            const alertId = this.dataset.alertId;
            const alertElement = document.getElementById(`alert-${alertId}`);

            if (alertElement) {
                // Send an AJAX request to dismiss the alert
                fetch('_actions.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `action=dismiss_dashboard_alert&alert_id=${alertId}`
                })
                .then(response => response.json())
                .then(data => {
                    if (data.status === 'success') {
                        alertElement.remove(); // Remove the alert from the DOM
                    } else {
                        console.error('Failed to dismiss alert:', data.message);
                        alert('Error dismissing alert: ' + data.message);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Network error while dismissing alert.');
                });
            }
        });
    });
});
</script>
</body>
</html>