<?php
// /cloudrx/store_admin/display_promo_modal.php

// This file is included in dashboard.php, so session and database connection are already available.

$current_store_id = $_SESSION['store_id'] ?? null;
$current_user_id = $_SESSION['user_id'] ?? null; // Will be null if main store admin


if (!$current_store_id) {
    // If store_id is not set, we can't fetch promos for this store.
    return;
}

// Function to calculate contrasting text color (black or white)
function getContrastingTextColor($hexcolor) {
    // Remove # if present
    if (strpos($hexcolor, '#') === 0) {
        $hexcolor = substr($hexcolor, 1);
    }

    // Convert hex to RGB
    $r = hexdec(substr($hexcolor, 0, 2));
    $g = hexdec(substr($hexcolor, 2, 2));
    $b = hexdec(substr($hexcolor, 4, 2));

    // Calculate luminance (perceived brightness)
    // Formula: L = 0.2126*R + 0.7152*G + 0.0722*B (for sRGB)
    $luminance = (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) / 255;

    // Use a threshold (e.g., 0.5) to decide between black and white
    return $luminance > 0.5 ? '#000000' : '#FFFFFF';
}


// Fetch active promotional messages relevant to the current store/user
$promo_messages_to_display = [];

try {
    // First, get all active promotional messages that are within their date range
    $stmt_active_promos = $pdo->prepare("
        SELECT id, title, content, image_data, image_mime_type, target_type, target_ids, message_type, background_color
        FROM promotional_messages
        WHERE status = 'Active'
          AND start_date <= CURDATE()
          AND end_date >= CURDATE()
        ORDER BY created_at DESC
    ");
    $stmt_active_promos->execute();
    $active_promos = $stmt_active_promos->fetchAll(PDO::FETCH_ASSOC);

    // Get messages already dismissed by the current user/store admin
    $dismissed_promo_ids = [];
    if ($current_user_id) {
        // For specific store users
        $stmt_dismissed = $pdo->prepare("SELECT promo_message_id FROM user_dismissed_promos WHERE store_id = ? AND user_id = ?");
        $stmt_dismissed->execute([$current_store_id, $current_user_id]);
        $dismissed_promo_ids = $stmt_dismissed->fetchAll(PDO::FETCH_COLUMN);
    } else {
        // For main store admin (user_id is NULL)
        $stmt_dismissed = $pdo->prepare("SELECT promo_message_id FROM user_dismissed_promos WHERE store_id = ? AND user_id IS NULL");
        $stmt_dismissed->execute([$current_store_id]);
        $dismissed_promo_ids = $stmt_dismissed->fetchAll(PDO::FETCH_COLUMN);
    }
    $dismissed_promo_ids = array_map('intval', $dismissed_promo_ids);


    foreach ($active_promos as $promo) {
        // Skip if already dismissed by the current user/store admin
        if (in_array((int)$promo['id'], $dismissed_promo_ids)) {
            continue;
        }

        $display_this_promo = false;

        switch ($promo['target_type']) {
            case 'all_stores':
                $display_this_promo = true;
                break;
            case 'specific_stores':
                $target_stores = array_map('intval', explode(',', $promo['target_ids']));
                if (in_array($current_store_id, $target_stores)) {
                    $display_this_promo = true;
                }
                break;
            case 'all_users':
                // Display to all users in the current store (if not dismissed)
                $display_this_promo = true;
                break;
            case 'specific_users':
                if ($current_user_id) { // Only check if a specific user is logged in
                    $target_users = array_map('intval', explode(',', $promo['target_ids']));
                    if (in_array($current_user_id, $target_users)) {
                        $display_this_promo = true;
                    }
                }
                break;
        }

        if ($display_this_promo) {
            $promo_messages_to_display[] = $promo;
        }
    }

} catch (PDOException $e) {
    error_log("Database error fetching promotional messages: " . $e->getMessage());
    // Optionally, set a session message for the user that there was an error
    // $_SESSION['error_message'] = "Could not load promotional messages.";
}

if (!empty($promo_messages_to_display)):
    $has_shown_advertisement = false;
    foreach ($promo_messages_to_display as $current_promo):
        $promo_id = $current_promo['id'];
        $promo_title = htmlspecialchars($current_promo['title']);
        $promo_content = nl2br(htmlspecialchars($current_promo['content']));
        $promo_image_src = '';
        if (!empty($current_promo['image_data'])) {
            $promo_image_src = 'data:' . htmlspecialchars($current_promo['image_mime_type']) . ';base64,' . base64_encode($current_promo['image_data']);
        }
        $is_advertisement = ($current_promo['message_type'] === 'Advertisement');
        $banner_background_color = htmlspecialchars($current_promo['background_color'] ?? '#003892');
        $banner_text_color = getContrastingTextColor($banner_background_color);

        if ($is_advertisement && !$has_shown_advertisement):
            $has_shown_advertisement = true;
?>
<div class="modal fade" id="promoModal-<?= $promo_id ?>" tabindex="-1" aria-labelledby="promoModalLabel-<?= $promo_id ?>" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-xl">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="promoModalLabel-<?= $promo_id ?>"><?= $promo_title ?></h5>
        <button type="button" class="btn-close" aria-label="Close" id="dismissPromoBtn-<?= $promo_id ?>" data-promo-id="<?= $promo_id ?>"></button>
      </div>
      <div class="modal-body text-center">
        <?php if (!empty($promo_image_src)): ?>
            <img src="<?= $promo_image_src ?>" class="img-fluid mb-3 rounded-lg promo-image-clickable" alt="Promotional Image" style="max-height: 200px; object-fit: cover; cursor: zoom-in;">
        <?php endif; ?>
        <p><?= $promo_content ?></p>
        <div class="form-check mt-3">
            <input class="form-check-input" type="checkbox" id="neverShowAgainCheckbox-<?= $promo_id ?>">
            <label class="form-check-label" for="neverShowAgainCheckbox-<?= $promo_id ?>">
                Don't show this message again
            </label>
        </div>
      </div>
      <div class="modal-footer justify-content-center">
        <button type="button" class="btn btn-primary" id="gotItBtn-<?= $promo_id ?>" data-promo-id="<?= $promo_id ?>">Got It!</button>
      </div>
    </div>
  </div>
</div>
<?php elseif (!$is_advertisement): ?>
<style>
    .service-promo-banner {
        padding: 10px 20px;
        border-radius: 0;
        box-shadow: 0 2px 5px rgba(0,0,0,0.2);
        position: fixed;
        left: 0;
        width: 100%;
        z-index: 1040;
        /* Initial top will be set by JS */
        top: -56px; /* Start above the visible area, adjusted by navbar height */
        display: flex;
        align-items: center;
        justify-content: space-between;
        font-size: 1rem;
        margin-bottom: 5px; /* Small gap between banners */
    }
    .service-promo-banner.show-drawer {
        /* Top will be set by JS */
    }
    /* Removed .service-promo-banner .btn-close color and opacity from here */
    .service-promo-banner .form-check {
        margin-left: auto;
        margin-right: 15px;
        white-space: nowrap;
    }
    /* Removed .service-promo-banner .form-check-input margin-top from here */
    /* Removed .service-promo-banner .form-check-label color from here */
</style>
<div class="service-promo-banner" 
     id="servicePromoBanner-<?= $promo_id ?>"
     style="background-color: <?= $banner_background_color ?>; color: <?= $banner_text_color ?>;"
     data-background-color="<?= $banner_background_color ?>"
     data-text-color="<?= $banner_text_color ?>">
    <div class="d-flex align-items-center justify-content-between w-100 px-3 py-2">
        <div class="flex-grow-1">
            <strong><?= $promo_title ?></strong>: <?= $promo_content ?>
        </div>
        <div class="form-check ms-auto me-3">
            <input class="form-check-input" type="checkbox" id="neverShowAgainCheckboxService-<?= $promo_id ?>">
            <label class="form-check-label" for="neverShowAgainCheckboxService-<?= $promo_id ?>">
                Don't show this message again
            </label>
        </div>
        <button type="button" class="btn-close" aria-label="Close" id="dismissServicePromoBtn-<?= $promo_id ?>"></button>
    </div>
</div>
<?php
        endif;
    endforeach;
endif;
?>

<script>
    document.addEventListener('DOMContentLoaded', function() {

        function dismissPromotionalMessage(promoId, neverShowAgain) {
            const formData = new FormData();
            formData.append('action', 'dismiss_promotional_message');
            formData.append('promo_message_id', promoId);
            formData.append('never_show_again', neverShowAgain ? '1' : '0');

            fetch('_actions.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    console.log('Promotional message dismissal status updated.');
                } else {
                    console.error('Failed to update promotional message dismissal status:', data.message);
                }
            })
            .catch(error => {
                console.error('Error dismissing promotional message:', error);
            });
        }

        // Handle Advertisement Modals
        // Iterate through all possible promo modals to attach event listeners
        document.querySelectorAll('[id^="promoModal-"]').forEach(firstPromoModal => {
            const promoModalInstance = new bootstrap.Modal(firstPromoModal);
            const promoImage = firstPromoModal.querySelector('.promo-image-clickable');
            const dismissPromoBtn = firstPromoModal.querySelector('.btn-close');
            const gotItBtn = firstPromoModal.querySelector('.btn-primary');
            const neverShowAgainCheckbox = firstPromoModal.querySelector('.form-check-input');
            const promoId = dismissPromoBtn.dataset.promoId; // Get ID from data attribute

            // ADDED CODE: Automatically show the advertisement modal using Bootstrap's API
            promoModalInstance.show();


            function removeModalBackdrop() {
                const backdrop = document.querySelector('.modal-backdrop');
                if (backdrop) backdrop.remove();
                document.body.classList.remove('modal-open');
                document.body.style.overflow = '';
                document.body.style.paddingRight = '';
            }

            if (dismissPromoBtn) {
                dismissPromoBtn.addEventListener('click', function() {
                    if (neverShowAgainCheckbox.checked) {
                        dismissPromotionalMessage(promoId, true);
                    }
                    promoModalInstance.hide();
                    removeModalBackdrop();
                });
            }

            if (gotItBtn) {
                gotItBtn.addEventListener('click', function() {
                    if (neverShowAgainCheckbox.checked) {
                        dismissPromotionalMessage(promoId, true);
                    }
                    promoModalInstance.hide();
                    removeModalBackdrop();
                });
            }

            firstPromoModal.addEventListener('hidden.bs.modal', function() {
                removeModalBackdrop();
            });
            
            if (promoImage) {
                promoImage.addEventListener('click', function() {
                    if (promoImage.style.maxHeight === '200px') {
                        promoImage.style.maxHeight = 'none';
                        promoImage.style.width = '100%';
                        promoImage.style.objectFit = 'contain';
                        promoImage.style.cursor = 'zoom-out';
                    } else {
                        promoImage.style.maxHeight = '200px';
                        promoImage.style.width = 'auto';
                        promoImage.style.objectFit = 'cover';
                        promoImage.style.cursor = 'zoom-in';
                    }
                });
            }
        });


        // Handle Multiple Service Banners
        const servicePromoBanners = document.querySelectorAll('.service-promo-banner');
        let currentTopOffset = 56; // Start below the navbar (assuming 56px height)

        servicePromoBanners.forEach(banner => {
            // Apply dynamic styles
            const bgColor = banner.dataset.backgroundColor;
            const textColor = banner.dataset.textColor;
            // Background and text color are now set via inline style in PHP for initial load
            
            // Apply text color to the close button
            const closeBtn = banner.querySelector('.btn-close');
            if (closeBtn) {
                closeBtn.style.color = textColor;
            }

            const checkboxInput = banner.querySelector('.form-check-input');
            const checkboxLabel = banner.querySelector('.form-check-label');

            if (checkboxInput) {
                checkboxInput.style.borderColor = textColor;
                // Ensure the checkbox background color is also dynamic when checked
                checkboxInput.addEventListener('change', function() {
                    if (this.checked) {
                        this.style.backgroundColor = textColor;
                    } else {
                        this.style.backgroundColor = 'transparent'; // Revert to transparent if unchecked
                    }
                });
                // Set initial background color if already checked (e.g., on page reload)
                if (checkboxInput.checked) {
                    checkboxInput.style.backgroundColor = textColor;
                }
            }
            if (checkboxLabel) {
                checkboxLabel.style.color = textColor;
            }


            // Set initial top position for each banner
            banner.style.top = `${currentTopOffset}px`;
            banner.classList.add('show-drawer'); // Make it visible

            // Update offset for the next banner
            currentTopOffset += banner.offsetHeight + 5; // Add its own height + 5px gap to the offset

            const promoId = banner.id.replace('servicePromoBanner-', '');
            const dismissBtn = banner.querySelector('.btn-close');
            const neverShowAgainCheckbox = banner.querySelector('.form-check-input');

            dismissBtn.addEventListener('click', function() {
                if (neverShowAgainCheckbox.checked) {
                    dismissPromotionalMessage(promoId, true);
                }
                banner.remove(); // Remove the banner from DOM
                repositionServiceBanners(); // Reposition remaining banners
            });
        });

        function repositionServiceBanners() {
            let newTopOffset = 56;
            const remainingBanners = document.querySelectorAll('.service-promo-banner');
            remainingBanners.forEach(banner => {
                banner.style.top = `${newTopOffset}px`;
                newTopOffset += banner.offsetHeight + 5; // Add its own height + 5px gap
            });
        }
    });
</script>