<?php
// /cloudrx/store_admin/tutorials.php
include 'templates/_header.php';
?>

<style>
    .tutorial-card {
        transition: transform 0.2s ease-in-out, box-shadow 0.2s ease-in-out;
        cursor: pointer;
    }
    .tutorial-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 8px 25px rgba(0,0,0,0.15);
    }
    .tutorial-card .card-body {
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }
    .tutorial-icon {
        font-size: 2.5rem;
        color: var(--primary-blue);
    }
    .tutorial-category-tag {
        font-size: 0.75rem;
        font-weight: bold;
        color: var(--accent-pink);
    }
    .filter-btn-group .btn {
        margin-bottom: 5px;
    }
    .modal-body ul {
        padding-left: 20px;
    }
    .modal-body li {
        margin-bottom: 10px;
    }
</style>

<div class="container mt-4">
    <div class="text-center mb-4">
        <h1 class="display-5">CloudRx Help & Tutorials</h1>
        <p class="lead text-muted">Your guide to mastering the CloudRx platform. Select a category or search for a topic.</p>
    </div>

    <div class="text-center mb-4 filter-btn-group">
        <button class="btn btn-primary filter-btn" data-category="">All</button>
        <button class="btn btn-outline-primary filter-btn" data-category="Getting Started">Getting Started</button>
        <button class="btn btn-outline-primary filter-btn" data-category="Inventory">Inventory</button>
        <button class="btn btn-outline-primary filter-btn" data-category="Sales">Sales</button>
        <button class="btn btn-outline-primary filter-btn" data-category="Reports">Reports</button>
        <button class="btn btn-outline-primary filter-btn" data-category="Admin">Admin</button>
    </div>

    <div class="row justify-content-center mb-5">
        <div class="col-md-8">
            <div class="input-group input-group-lg">
                <span class="input-group-text" id="search-icon"><i class="fas fa-search"></i></span>
                <input type="text" id="tutorialSearchInput" class="form-control" placeholder="e.g., 'How to add a new item' or 'purchase order'..." aria-label="Search tutorials" aria-describedby="search-icon">
            </div>
        </div>
    </div>

    <div id="tutorialsContainer" class="row g-4">
        <div class="col-12 text-center">
            <div class="spinner-border text-primary" role="status">
                <span class="visually-hidden">Loading tutorials...</span>
            </div>
            <p class="mt-2">Loading tutorials...</p>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('tutorialSearchInput');
    const tutorialsContainer = document.getElementById('tutorialsContainer');
    const filterButtons = document.querySelectorAll('.filter-btn');
    let searchTimeout;
    let activeCategory = '';

    const fetchTutorials = () => {
        const searchTerm = searchInput.value;
        // Show loading spinner
        tutorialsContainer.innerHTML = `<div class="col-12 text-center">
            <div class="spinner-border text-primary" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
        </div>`;

        fetch(`ajax_get_tutorials.php?term=${encodeURIComponent(searchTerm)}&category=${encodeURIComponent(activeCategory)}`)
            .then(response => response.json())
            .then(data => {
                tutorialsContainer.innerHTML = ''; // Clear container
                if (data.length > 0) {
                    data.forEach(tutorial => {
                        const card = `
                            <div class="col-md-6 col-lg-4 d-flex align-items-stretch">
                                <div class="card tutorial-card w-100" data-bs-toggle="modal" data-bs-target="#tutorialModal" data-title="${tutorial.title}" data-content="${encodeURIComponent(tutorial.content)}">
                                    <div class="card-body text-center">
                                        <div>
                                            <div class="mb-3">
                                                <i class="fas ${tutorial.icon} tutorial-icon"></i>
                                            </div>
                                            <div class="tutorial-category-tag mb-2 text-uppercase">${tutorial.category}</div>
                                            <h5 class="card-title">${tutorial.title}</h5>
                                            <p class="card-text text-muted">${tutorial.description}</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        `;
                        tutorialsContainer.insertAdjacentHTML('beforeend', card);
                    });
                } else {
                    tutorialsContainer.innerHTML = `<div class="col-12 text-center">
                        <p class="lead">No tutorials found matching your criteria.</p>
                    </div>`;
                }
            })
            .catch(error => {
                console.error('Error fetching tutorials:', error);
                tutorialsContainer.innerHTML = `<div class="col-12 text-center">
                    <p class="lead text-danger">Could not load tutorials. Please try again later.</p>
                </div>`;
            });
    };

    filterButtons.forEach(button => {
        button.addEventListener('click', function() {
            // Update active state
            filterButtons.forEach(btn => {
                btn.classList.remove('btn-primary');
                btn.classList.add('btn-outline-primary');
            });
            this.classList.add('btn-primary');
            this.classList.remove('btn-outline-primary');

            activeCategory = this.dataset.category;
            fetchTutorials();
        });
    });

    searchInput.addEventListener('keyup', () => {
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(() => {
            fetchTutorials();
        }, 300); // Debounce for 300ms
    });

    // Initial load
    fetchTutorials();

    // Modal handling
    const tutorialModal = document.getElementById('tutorialModal');
    if (tutorialModal) {
        tutorialModal.addEventListener('show.bs.modal', function (event) {
            const card = event.relatedTarget;
            const title = card.getAttribute('data-title');
            const content = decodeURIComponent(card.getAttribute('data-content'));
            
            const modalTitle = tutorialModal.querySelector('.modal-title');
            const modalBody = tutorialModal.querySelector('.modal-body');

            modalTitle.textContent = title;
            modalBody.innerHTML = content;
        });
    }
});
</script>

<div class="modal fade" id="tutorialModal" tabindex="-1" aria-labelledby="tutorialModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="tutorialModalLabel">Tutorial</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<?php include 'templates/_footer.php'; ?>