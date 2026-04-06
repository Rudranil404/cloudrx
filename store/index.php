<?php
// /cloudrx/store_admin/index.php

// Start session to check for login errors
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// If user is already logged in, redirect them to the dashboard
if (isset($_SESSION['store_id'])) {
    header('Location: dashboard.php');
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CloudRx Pharmacist Platform Login</title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>
        body {
            font-family: 'Poppins', sans-serif;
            /* background-color: #f0f4ff; Removed this to allow background image to show */
            overflow-y: auto; 
            
            /* --- NEW BACKGROUND IMAGE STYLES --- */
            background-image: url('assets/img/bg.jpg'); /* Your background image path */
            background-size: cover; /* Cover the entire viewport */
            background-position: center; /* Center the image */
            background-repeat: no-repeat; /* Do not repeat the image */
            background-attachment: fixed; /* Keep image fixed on scroll */
            /* Add an overlay to make content more readable if image is busy */
            position: relative;
        }

        /* --- NEW OVERLAY FOR BACKGROUND IMAGE --- */
        body::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0); /* Dark overlay, adjust opacity as needed */
            z-index: -1; /* Place behind other content */
        }
        /* --- END NEW BACKGROUND IMAGE STYLES --- */


        .main-container {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            padding: 1rem;
            position: relative; /* Ensure it's above the body::before overlay */
            z-index: 1; /* Bring container to front */
        }

        .login-panel {
            display: flex;
            width: 100%;
            max-width: 1100px;
            min-height: 600px;
            background-color: #ffffffff;
            border-radius: 30px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1);
            overflow: hidden;
            position: relative;
        }
        
        /* Left side - Form */
        .form-section {
            padding: 2rem 1.5rem;
            flex: 1.2; /* Give more space to the form */
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        
        .login-title {
            font-weight: 700;
            font-size: 2.5rem;
            color: #333;
        }

        .login-subtitle {
            font-size: 1rem;
            color: #888;
            margin-bottom: 2rem;
        }

        /* Form Inputs */
        .input-group {
            border: 1px solid #e0e0e0;
            border-radius: 12px;
            transition: border-color 0.3s, box-shadow 0.3s;
        }

        .input-group:focus-within {
            border-color: #4a6cf7;
            box-shadow: 0 0 0 3px rgba(74, 108, 247, 0.2);
        }
        
        .form-control {
            border: none;
            box-shadow: none;
            height: 50px;
            padding-left: 0;
        }
        
        .form-control:focus {
            box-shadow: none;
        }
        
        .input-group-text {
            background-color: transparent;
            border: none;
            padding: 0 15px;
            color: #aaa;
        }

        /* Login Button */
        .login-btn {
            background-color: #4a6cf7;
            border: none;
            padding: 12px;
            border-radius: 12px;
            font-weight: 600;
            font-size: 1rem;
            transition: background-color 0.3s;
        }
        .login-btn:hover {
            background-color: #3a58d6;
        }

        .password-toggle-icon {
            cursor: pointer;
        }

        /* Right side - Illustration */
        .illustration-section {
            flex: 1;
            position: relative;
            border-top-left-radius: 100px; /* Creates the curve effect */
            border-bottom-left-radius: 100px; /* Creates the curve effect */
            overflow: hidden; /* Ensure image doesn't spill out of rounded corners */
            display: flex; /* Use flexbox to center image */
            justify-content: center;
            align-items: center;
            background-color: #ffffffff; /* Fallback background color if image fails to load */
        }
        
        .illustration-section img {
            width: 100%;
            height: auto;
            /* This makes the image cover the area without distorting aspect ratio */
            display: block; /* Remove extra space below image */
        }

        .brand-logo {
            margin-bottom: 1.5rem;
        }
        .brand-logo-img {
            max-width: 200px;
            height: auto;
        }

        /* Responsive adjustments */
        @media (max-width: 991.98px) {
            .illustration-section {
                display: none;
            }
            .main-container {
                align-items: flex-start;
                padding-top: 4rem;
            }
            .form-section {
                padding: 1.5rem;
            }
            .login-panel {
                min-height: auto;
                box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
            }
            .login-title {
                font-size: 2rem;
            }
            .login-subtitle {
                margin-bottom: 1.5rem;
            }
        }

        /* Added a new breakpoint for very small screens */
        @media (max-width: 480px) {
            .main-container {
                padding: 0;
                align-items: stretch; /* Let the panel stretch */
            }
            .login-panel {
                border-radius: 0;
                box-shadow: none;
                min-height: 100vh; /* Take full screen height */
                justify-content: center;
            }
            .form-section {
                 display: flex;
                 flex-direction: column;
                 justify-content: center;
            }
        }

    </style>
</head>
<body>
    <div class="main-container">
        <div class="login-panel">
            <div class="form-section">
                <div class="brand-logo text-left">
                        <img src="assets/img/image.png" alt="CloudRx Logo" class="brand-logo-img">
                    </div>
                <div class="login-form-container">
                    <h1 class="login-title">CloudRx Login</h1>
                    <p class="login-subtitle">Welcome to Pharmacist Platform</p>

                    <?php
                        // Display error message if set from a failed login attempt
                        if (isset($_SESSION['error_message'])) {
                            echo '<div class="alert alert-danger p-2 text-center small mb-3">' . htmlspecialchars($_SESSION['error_message']) . '</div>';
                            unset($_SESSION['error_message']); // Clear the message after displaying
                        }
                    ?>

                    <form action="_actions.php" method="POST">
                        <input type="hidden" name="action" value="store_login">
                        
                        <div class="form-group mb-4">
                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="fas fa-user"></i>
                                </span>
                                <input type="email" class="form-control" id="email" name="email" placeholder="Username or email" required>
                            </div>
                        </div>
                        
                        <div class="form-group mb-4">
                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="fas fa-lock"></i>
                                </span>
                                <input type="password" class="form-control" id="password" name="password" placeholder="Password" required>
                                <span class="input-group-text password-toggle-icon">
                                    <i class="fas fa-eye-slash"></i>
                                </span>
                            </div>
                        </div>
                        
                        <div class="d-grid mt-4">
                            <button type="submit" class="btn btn-primary login-btn">Login</button>
                        </div>
                    </form>
                    <div class="text-center mt-4">
                        <span class="text-muted small">Powered by </span>
                        <a href="https://www.cloudinvitro.app/" target="_blank" rel="noopener noreferrer">
                            <img src="assets/img/imgclinic_logo.png" alt="Powered by Logo" style="height: 22px; vertical-align: middle;">
                        </a>
                    </div>
                </div>
            </div>

            <div class="illustration-section">
                <img src="assets/img/indexlogo.png" alt="Pharmacist Illustration">
            </div>
        </div>
    </div>

    <script>
        // Simple script to toggle password visibility
        const toggle = document.querySelector('.password-toggle-icon');
        if (toggle) {
            toggle.addEventListener('click', function() {
                const passwordInput = document.getElementById('password');
                const icon = this.querySelector('i');
                if (passwordInput.type === 'password') {
                    passwordInput.type = 'text';
                    icon.classList.remove('fa-eye-slash');
                    icon.classList.add('fa-eye');
                } else {
                    passwordInput.type = 'password';
                    icon.classList.remove('fa-eye');
                    icon.classList.add('fa-eye-slash');
                }
            });
        }
    </script>
</body>
</html>