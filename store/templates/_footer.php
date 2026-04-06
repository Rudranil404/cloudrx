<?php
// /cloudrx/store_admin/templates/_footer.php
?>
</div> 

<div class="modal fade" id="searchResultsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Search Results</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body"><div id="searchResultsContainer" class="list-group"></div></div>
        </div>
    </div>
</div>

<footer class="bg-white text-center text-muted p-3 mt-4">
    &copy; <?= date('Y') ?> CloudRx. All Rights Reserved.
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/script.js"></script>
</body>
</html>