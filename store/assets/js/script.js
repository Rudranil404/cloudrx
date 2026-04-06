// /cloudrx/store_admin/assets/js/script.js

document.addEventListener('DOMContentLoaded', function() {
    // Add 'active' class to the current navigation link for better user experience.
    const currentLocation = window.location.href;
    const navLinks = document.querySelectorAll('.navbar-nav .nav-link');

    navLinks.forEach(link => {
        if (link.href === currentLocation) {
            link.classList.add('active');
            
            // If the link is inside a dropdown, also highlight the main dropdown toggle.
            let dropdown = link.closest('.dropdown');
            if(dropdown) {
                dropdown.querySelector('.dropdown-toggle').classList.add('active');
            }
        }
    });

    // --- Global Search Logic ---
    const searchInput = document.getElementById('globalSearchInput');
    const resultsContainer = document.getElementById('searchResultsContainer');
    let searchTimeout;

    if (searchInput && resultsContainer) {
        searchInput.addEventListener('keyup', function() {
            clearTimeout(searchTimeout);
            const searchTerm = searchInput.value;

            if (searchTerm.length < 2) {
                resultsContainer.innerHTML = '';
                resultsContainer.style.display = 'none';
                return;
            }

            // Debounce the search to avoid excessive requests
            searchTimeout = setTimeout(() => {
                fetch(`global_search.php?term=${encodeURIComponent(searchTerm)}`)
                    .then(response => response.json())
                    .then(data => {
                        resultsContainer.innerHTML = ''; // Clear previous results

                        if (data.results && data.results.length > 0) {
                            data.results.forEach(item => {
                                const resultItem = document.createElement('a');
                                resultItem.href = item.url;
                                resultItem.className = 'list-group-item list-group-item-action';
                                resultItem.innerHTML = `<div class="d-flex w-100 justify-content-between">
                                    <h6 class="mb-1">${item.name}</h6>
                                    <small><span class="badge bg-secondary">${item.type}</span></small>
                                </div>`;
                                resultsContainer.appendChild(resultItem);
                            });
                        } else {
                            resultsContainer.innerHTML = '<p class="list-group-item text-center text-muted">No results found.</p>';
                        }
                        
                        resultsContainer.style.display = 'block';
                    })
                    .catch(error => {
                        console.error('Error during search:', error);
                        resultsContainer.innerHTML = '<p class="list-group-item text-center text-danger">An error occurred while searching.</p>';
                        resultsContainer.style.display = 'block';
                    });
            }, 300); // 300ms delay
        });

        // Hide dropdown when clicking outside of the search card
        document.addEventListener('click', function(event) {
            const searchCard = searchInput.closest('.card');
            if (searchCard && !searchCard.contains(event.target)) {
                resultsContainer.style.display = 'none';
            }
        });
    }

    // Removed the problematic and outdated block that was causing the "NOT found" log.
    // The responsibility for showing the promo modal is now entirely handled by the
    // inline script within display_promo_modal.php itself, which correctly targets
    // dynamically generated IDs and manages dismissal logic.
});

// Function to open a modal
function openModal(modalId) {
    var modal = document.getElementById(modalId);
    if (modal) {
        modal.style.display = "block";
    }
}

// Function to close a modal
function closeModal(modalId) {
    var modal = document.getElementById(modalId);
    if (modal) {
        modal.style.display = "none";
    }
}

// Close the modal if the user clicks outside of it
window.onclick = function(event) {
    var advertisementModal = document.getElementById('advertisementModal');
    var serviceModal = document.getElementById('serviceModal');

    if (advertisementModal && event.target == advertisementModal) {
        advertisementModal.style.display = "none";
    }
    if (serviceModal && event.target == serviceModal) {
        serviceModal.style.display = "none";
    }
}

// --- Specific logic for automatic modal display on page load ---

// Automatically display the service modal on page load if it exists
document.addEventListener('DOMContentLoaded', function() {
    var serviceModal = document.getElementById('serviceModal');
    if (serviceModal) {
        openModal('serviceModal');
    }

    // NEW CODE ADDED HERE TO FIX ADVERTISEMENT MODAL DISPLAY
    var advertisementModal = document.getElementById('advertisementModal');
    if (advertisementModal) {
        openModal('advertisementModal');
    }
});