<?php
// /cloudrx/superadmin/promotional_messages.php
require_once '_header.php'; // Includes session, db connection, and the glass header.

// --- Fetch Data for Dropdowns ---
// Fetch all active stores for the target selection dropdown.
$all_stores = [];
$stmt_stores = $pdo->query("SELECT id, store_name FROM stores WHERE status = 'Active' ORDER BY store_name");
while ($row = $stmt_stores->fetch(PDO::FETCH_ASSOC)) {
    $all_stores[] = $row;
}
// Create an associative array for easy name lookup later.
$store_names_map = array_column($all_stores, 'store_name', 'id');

// Fetch all active users for the target selection dropdown.
$all_users = [];
$stmt_users = $pdo->query("SELECT id, full_name, store_id FROM store_users WHERE is_active = 1 ORDER BY full_name");
while ($row = $stmt_users->fetch(PDO::FETCH_ASSOC)) {
    $all_users[] = $row;
}
// Create an associative array for easy name lookup.
$user_names_map = array_column($all_users, 'full_name', 'id');


// --- Handle Edit Request ---
$edit_mode = false;
$message_to_edit = null;
if (isset($_GET['edit_id'])) {
    $edit_id = $_GET['edit_id'];
    $stmt = $pdo->prepare("SELECT * FROM promotional_messages WHERE id = ?");
    $stmt->execute([$edit_id]);
    $message_to_edit = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($message_to_edit) {
        $edit_mode = true;
    }
}

// --- Fetch all Notification Message Messagefor the list ---
$sql = "SELECT * FROM promotional_messages ORDER BY created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute();
$promotional_messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<main class="main-content-area container-fluid">
    <h2 class="mb-4">Notification Message</h2>

    <?php
    // Display success or error messages from the session
    if (isset($_SESSION['message'])) {
        $message = $_SESSION['message'];
        $type = $_SESSION['msg_type'] ?? 'info';
        echo "<div class='alert alert-{$type}'>{$message}</div>";
        unset($_SESSION['message'], $_SESSION['msg_type']);
    }
    ?>
<style>
    /* Styles for the Select2 containers to increase height */
    .select2-container .select2-selection--multiple {
        min-height: 48px; /* Increased height */
        padding: 8px 12px; /* Adjust padding to center text vertically */
        border-radius: 0.25rem; /* Match Bootstrap's form-control border-radius */
    }

    /* Adjust the height of the individual selected items within the multiple select */
    .select2-container .select2-selection--multiple .select2-selection__choice {
        margin-top: 4px; /* Adjust vertical spacing for chips */
        margin-bottom: 4px; /* Adjust vertical spacing for chips */
        line-height: 1.5; /* Ensure text is vertically centered within the chip */
    }

    /* Adjust the height of the search input within the multiple select */
    .select2-container .select2-selection--multiple .select2-search__field {
        min-height: 30px; /* Ensure the input field itself is tall enough */
        margin-top: 2px; /* Adjust vertical position */
    }

    /* For single select (if you were using it and wanted a taller button) */
    .select2-container .select2-selection--single {
        height: 48px; /* Increased height for single select */
        padding-top: 8px;
        padding-bottom: 8px;
        border-radius: 0.25rem;
    }

    .select2-container .select2-selection--single .select2-selection__rendered {
        line-height: 30px; /* Adjust line height to vertically center text */
    }

    .select2-container .select2-selection--single .select2-selection__arrow {
        height: 46px; /* Adjust arrow height to match container */
    }
</style>
    <div class="row g-4">
        <!-- Create/Edit Message Card -->
        <div class="col-lg-5">
            <div class="card glass-ui p-3">
                <h4 class="mb-1"><?= $edit_mode ? 'Edit Message' : 'Create New Message' ?></h4>
                <form action="_actions.php" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="<?= $edit_mode ? 'update_promotional_message' : 'add_promotional_message' ?>">
                    <?php if ($edit_mode): ?>
                        <input type="hidden" name="id" value="<?= $message_to_edit['id'] ?>">
                    <?php endif; ?>

                    <div class="mb-3">
                        <label for="title" class="form-label">Title*</label>
                        <input type="text" class="form-control" id="title" name="title" value="<?= htmlspecialchars($message_to_edit['title'] ?? '') ?>" required>
                    </div>

                    <div class="mb-3">
                        <label for="content" class="form-label">Content*</label>
                        <textarea class="form-control" id="content" name="content" rows="3" required><?= htmlspecialchars($message_to_edit['content'] ?? '') ?></textarea>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label for="start_date" class="form-label">Start Date*</label>
                            <input type="date" class="form-control" id="start_date" name="start_date" value="<?= htmlspecialchars($message_to_edit['start_date'] ?? date('Y-m-d')) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label for="end_date" class="form-label">End Date*</label>
                            <input type="date" class="form-control" id="end_date" name="end_date" value="<?= htmlspecialchars($message_to_edit['end_date'] ?? date('Y-m-d', strtotime('+1 month'))) ?>" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Message Type*</label>
                        <div>
                             <input class="form-check-input" type="radio" name="message_type" id="message_type_advertisement" value="Advertisement" <?= (($message_to_edit['message_type'] ?? 'Advertisement') == 'Advertisement') ? 'checked' : '' ?>>
                             <label class="form-check-label me-3" for="message_type_advertisement">Advertisement</label>
                             <input class="form-check-input" type="radio" name="message_type" id="message_type_service" value="Service" <?= (($message_to_edit['message_type'] ?? '') == 'Service') ? 'checked' : '' ?>>
                             <label class="form-check-label" for="message_type_service">Service</label>
                        </div>
                    </div>
                    
                    <div id="advertisement_fields" class="mb-3">
                        <label for="image" class="form-label">Image (Optional)</label>
                        <input type="file" class="form-control" id="image" name="image" accept="image/*">
                         <?php if ($edit_mode && !empty($message_to_edit['image_data'])): ?>
                            <div class="mt-2"><img src="image_display_promo.php?id=<?= $message_to_edit['id'] ?>" alt="Current Image" style="max-height: 80px; border-radius: 8px;"></div>
                        <?php endif; ?>
                    </div>
                    
                    <div id="service_fields" class="mb-3">
                        <label for="background_color" class="form-label">Banner Background Color</label>
                        <div class="input-group">
                            <input type="color" class="form-control form-control-color" id="background_color_picker" value="<?= htmlspecialchars($message_to_edit['background_color'] ?? '#003892') ?>">
                            <input type="text" class="form-control" id="background_color_text" name="background_color" value="<?= htmlspecialchars($message_to_edit['background_color'] ?? '#003892') ?>">
                        </div>
                        <div id="banner_preview" class="p-3 mt-2 rounded" style="transition: background-color 0.3s ease;"></div>
                    </div>
                    
                    <div class="mb-4">
                        <label class="form-label">Target Audience*</label>
                        <div>
                            <input class="form-check-input" type="radio" name="target_type" value="all_stores" <?= (($message_to_edit['target_type'] ?? 'all_stores') == 'all_stores') ? 'checked' : '' ?>> <label class="me-3">All Stores</label>
                            <input class="form-check-input" type="radio" name="target_type" value="specific_stores" <?= (($message_to_edit['target_type'] ?? '') == 'specific_stores') ? 'checked' : '' ?>> <label class="me-3">Specific Stores</label>
                            <input class="form-check-input" type="radio" name="target_type" value="all_users" <?= (($message_to_edit['target_type'] ?? '') == 'all_users') ? 'checked' : '' ?>> <label class="me-3">All Users</label>
                            <input class="form-check-input" type="radio" name="target_type" value="specific_users" <?= (($message_to_edit['target_type'] ?? '') == 'specific_users') ? 'checked' : '' ?>> <label>Specific Users</label>
                        </div>
                    </div>

                    <div class="mb-3" id="target_ids_container" style="display: none;">
                        <label for="target_ids" class="form-label">Select Targets</label>
                        <select class="form-select" id="target_ids" name="target_ids[]" multiple="multiple"></select>
                    </div>

                    <?php if ($edit_mode): ?>
                    <div class="mb-6">
                        <label for="status" class="form-label">Status</label>
                        <select class="form-select" id="status" name="status" required>
                            <option value="Active" <?= (($message_to_edit['status'] ?? '') == 'Active') ? 'selected' : '' ?>>Active</option>
                            <option value="Inactive" <?= (($message_to_edit['status'] ?? '') == 'Inactive') ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>
                    <?php endif; ?>

                    <button type="submit" class="btn mt-2"><?= $edit_mode ? 'Update Message' : 'Create Message' ?></button>
                </form>
            </div>
        </div>

        <!-- Existing Messages Card -->
        <div class="col-lg-7">
            <div class="card glass-ui p-4">
                <h4 class="mb-3">Existing Notification Message</h4>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Title</th>
                                <th>Type</th>
                                <th>Target</th>
                                <th>Dates</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                             <?php foreach ($promotional_messages as $message): ?>
                                <tr>
                                    <td><?= htmlspecialchars($message['id']) ?></td>
                                    <td><?= htmlspecialchars($message['title']) ?></td>
                                    <td><?= htmlspecialchars($message['message_type']) ?></td>
                                    <td>
                                        <?php
                                        $target_type_formatted = str_replace('_', ' ', ucfirst($message['target_type']));
                                        if (in_array($message['target_type'], ['specific_stores', 'specific_users']) && !empty($message['target_ids'])) {
                                            $target_ids = explode(',', $message['target_ids']);
                                            $target_names = [];
                                            if ($message['target_type'] == 'specific_stores') {
                                                foreach($target_ids as $id) { $target_names[] = $store_names_map[$id] ?? "Unknown Store ($id)"; }
                                            } else {
                                                foreach($target_ids as $id) { $target_names[] = $user_names_map[$id] ?? "Unknown User ($id)"; }
                                            }
                                            $targetsJson = htmlspecialchars(json_encode($target_names), ENT_QUOTES, 'UTF-8');
                                            echo "<button type='button' class='btn btn-sm view-targets-btn' data-bs-toggle='modal' data-bs-target='#targetModal' data-targets='$targetsJson' data-target-type='$target_type_formatted'><i class='fas fa-eye me-1'></i> (" . count($target_ids) . ")</button>";
                                        } else {
                                            echo $target_type_formatted;
                                        }
                                        ?>
                                    </td>
                                    <td><?= date('d M Y', strtotime($message['start_date'])) ?> to <?= date('d M Y', strtotime($message['end_date'])) ?></td>
                                    <td>
                                        <span class="badge bg-<?= $message['status'] == 'Active' ? 'success' : 'warning' ?>">
                                            <?= htmlspecialchars($message['status']) ?>
                                        </span>
                                    </td>
                                    <td class="table-actions">
                                        <a href="?edit_id=<?= $message['id'] ?>" class="btn btn-sm" title="Edit"><i class="fas fa-edit"></i></a>
                                        <a href="_actions.php?action=toggle_promo_status&id=<?= $message['id'] ?>" class="btn btn-sm" title="<?= $message['status'] == 'Active' ? 'Deactivate' : 'Activate' ?>"><i class="fas <?= $message['status'] == 'Active' ? 'fa-toggle-on' : 'fa-toggle-off' ?>"></i></a>
                                        <a href="_actions.php?action=delete_promo_message&id=<?= $message['id'] ?>" class="btn btn-sm" title="Delete" onclick="return confirm('Are you sure?')"><i class="fas fa-trash"></i></a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</main>

<!-- Target Clinics Modal -->
<div class="modal fade" id="targetModal" tabindex="-1" aria-labelledby="targetModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content glass-ui">
      <div class="modal-header">
        <h5 class="modal-title" id="targetModalLabel">Targets</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <ul id="target-list" class="list-group"></ul>
      </div>
    </div>
  </div>
</div>

<?php include '_footer.php'; // Includes closing body/html tags and main JS files ?>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    // --- General UI Effects ---
    const body = document.body;
    body.addEventListener('mousemove', e => {
        body.style.setProperty('--body-y', `${e.clientY}px`);
        body.style.setProperty('--body-x', `${e.clientX}px`);
    });
    const glassElements = document.querySelectorAll('.glass-ui');
    glassElements.forEach(element => {
        element.addEventListener('mousemove', e => {
            const rect = element.getBoundingClientRect();
            element.style.setProperty('--x', `${e.clientX - rect.left}px`);
            element.style.setProperty('--y', `${e.clientY - rect.top}px`);
        });
    });

    // --- Form Logic ---
    const messageTypeRadios = document.querySelectorAll('input[name="message_type"]');
    const targetTypeRadios = document.querySelectorAll('input[name="target_type"]');
    const advertisementFields = document.getElementById('advertisement_fields');
    const serviceFields = document.getElementById('service_fields');
    const targetIdsContainer = document.getElementById('target_ids_container');
    const targetIdsSelect = $('#target_ids');
    const allStores = <?= json_encode($all_stores); ?>;
    const allUsers = <?= json_encode($all_users); ?>;
    
    function toggleMessageFields() {
        const selected = document.querySelector('input[name="message_type"]:checked').value;
        advertisementFields.style.display = selected === 'Advertisement' ? 'block' : 'none';
        serviceFields.style.display = selected === 'Service' ? 'block' : 'none';
    }

    function updateTargetSelect() {
        const selected = document.querySelector('input[name="target_type"]:checked').value;
        targetIdsSelect.val(null).trigger('change');
        if (targetIdsSelect.data('select2')) {
            targetIdsSelect.select2('destroy');
        }

        if (selected === 'specific_stores' || selected === 'specific_users') {
            targetIdsContainer.style.display = 'block';
            let data = selected === 'specific_stores' ? 
                allStores.map(s => ({ id: s.id, text: s.store_name })) :
                allUsers.map(u => ({ id: u.id, text: `${u.full_name} (Store ID: ${u.store_id})` }));
            
            targetIdsSelect.select2({ placeholder: "Select...", data: data });
            
            <?php if ($edit_mode && !empty($message_to_edit['target_ids'])): ?>
            if ('<?= $message_to_edit['target_type'] ?>' === selected) {
                const ids = '<?= $message_to_edit['target_ids'] ?>'.split(',').map(Number);
                targetIdsSelect.val(ids).trigger('change');
            }
            <?php endif; ?>

        } else {
            targetIdsContainer.style.display = 'none';
        }
    }

    messageTypeRadios.forEach(r => r.addEventListener('change', toggleMessageFields));
    targetTypeRadios.forEach(r => r.addEventListener('change', updateTargetSelect));
    
    toggleMessageFields();
    updateTargetSelect();

    // --- Service Banner Preview ---
    const bgColorPicker = document.getElementById('background_color_picker');
    const bgColorText = document.getElementById('background_color_text');
    const bannerPreview = document.getElementById('banner_preview');
    const titleInput = document.getElementById('title');
    const contentInput = document.getElementById('content');

    function updateBannerPreview() {
        bannerPreview.style.backgroundColor = bgColorText.value;
        bannerPreview.innerHTML = `<strong>${titleInput.value || 'Title'}</strong>: ${contentInput.value || 'Content...'}`;
    }
    bgColorPicker.addEventListener('input', () => {
        bgColorText.value = bgColorPicker.value;
        updateBannerPreview();
    });
    bgColorText.addEventListener('input', updateBannerPreview);
    titleInput.addEventListener('input', updateBannerPreview);
    contentInput.addEventListener('input', updateBannerPreview);
    updateBannerPreview();

    // --- Target View Modal Logic ---
    const targetModal = document.getElementById('targetModal');
    if (targetModal) {
        targetModal.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const targets = JSON.parse(button.getAttribute('data-targets'));
            const type = button.getAttribute('data-target-type');
            targetModal.querySelector('#targetModalLabel').textContent = `Targets (${type})`;
            const list = targetModal.querySelector('#target-list');
            list.innerHTML = '';
            targets.forEach(name => {
                const li = document.createElement('li');
                li.className = 'list-group-item';
                li.textContent = name;
                list.appendChild(li);
            });
        });
    }
});
</script>
</body>
</html>
