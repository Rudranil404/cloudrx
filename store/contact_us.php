<?php
// /cloudrx/store_admin/contact_us.php
include 'templates/_header.php';
?>

<style>
   .contact-hero {
        background-color: #ffffffff;
        color: #252525ff;
        border-radius: 0.75rem;
    }
    .contact-card {
        border: 1px solid #ffffffff;
        border-radius: 0.75rem;
         background-color: #ffffffff;
        transition: all 0.3s ease-in-out;
        height: 100%; /* Ensures cards in the same row are equal height */
    }
    .contact-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
    }
    .contact-card .icon {
        font-size: 1.5rem;
        color: #003892;
    }
    .contact-card a.btn-primary {
          background-color: #e83e8c;
          border-color: #e83e8c;
    }
    .contact-card a.btn-primary:hover {
          background-color: #d8357f;
          border-color: #d8357f;
    }
    .contact-card a.text-primary {
        color: #003892 !important;
        text-decoration: none;
        font-weight: 500;
    }
    .hero-illustration {
        width: 100%;
        max-width: 200px; /* Adjust max-width as needed for mobile */
        height: auto;
    }
</style>

<div class="container my-5">
    <div class="contact-hero p-4 p-md-5 mb-5">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h1 class="display-5 fw-bold">Get in touch.</h1>
                <p class="lead">Want to get in touch? We'd love to hear from you. Here's how you can reach us.</p>
            </div>
            <div class="col-md-4 d-flex align-items-center justify-content-center mt-3 mt-md-0"> <img src="assets/img/image.png" alt="Contact Support Illustration" class="img-fluid hero-illustration"> </div>
        </div>
    </div>

    <div class="row g-4">
        
        <div class="col-lg-6 mb-4 mb-lg-0">
            <div class="contact-card p-4 d-flex flex-column">
                <div class="d-flex align-items-center mb-3">
                    <i class="fas fa-headset icon me-3"></i>
                    <h5 class="mb-0">Contact Customer Support</h5>
                </div>
                <p class="text-muted flex-grow-1">Sometimes you need a little help. Don’t worry, we’re here for you. Give us a call for immediate assistance.</p>
                <div class="mt-auto">
                    <a href="tel:+917003896187" class="d-block h4 text-primary mb-3 text-decoration-none">+91 7003896187</a>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="contact-card p-4 d-flex flex-column">
                <div class="d-flex align-items-center mb-3">
                    <i class="fas fa-envelope icon me-3"></i>
                    <h5 class="mb-0">General Inquiries</h5>
                </div>
                <p class="text-muted flex-grow-1">For general queries, including partnership opportunities and feedback, please send us an email.</p>
                <div class="mt-auto">
                    <a href="mailto:support@cloudrx.com" class="d-block h4 text-primary mb-3 text-decoration-none">support@cloudrx.com</a>
                </div>
            </div>
        </div>

    </div>
</div>

<?php
include 'templates/_footer.php';
?>