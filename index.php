<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CloudRx - Super Admin Login</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        /* --- MODIFIED: Background image now on the body --- */
        body {
            background-image: url('public/img/pill.jpg');
            background-size: cover;
            background-position: center;
            background-attachment: fixed;
            height: 100vh;
        }

        .login-form-container {
            max-width: 450px;
            margin: auto;
        }
        .brand-logo {
            margin-bottom: 1.5rem;
        }
        .brand-logo-img {
            max-width: 200px;
            height: auto;
        }
        
        /* --- NEW: Style for the glass effect panel --- */
        .glass-effect {
            background: rgba(255, 255, 255, 0.2); /* Semi-transparent white */
            border-radius: 16px;
            box-shadow: 0 4px 30px rgba(0, 0, 0, 0.1);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px); /* For Safari support */
            border: 1px solid rgba(255, 255, 255, 0.3);
            color: #212529; /* Darker text for readability on a light blur */
        }

        /* Adjusting label and text colors for better contrast */
        .glass-effect .form-label {
            color: #212529;
            font-weight: 500;
        }
         .glass-effect .text-muted {
            color: #495057 !important; /* Overriding Bootstrap's default */
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row min-vh-100 justify-content-center align-items-center">
            <div class="col-lg-5 col-md-8 col-sm-10">
                <div class="p-4 p-md-5 glass-effect">
                    <div class="brand-logo text-center">
                        <img src="public/img/image.png" alt="CloudRx Logo" class="brand-logo-img">
                    </div>

                    <h1 class="h3 text-center mb-2">Super Admin Portal</h1>
                    <p class="text-muted text-center mb-4">Please enter your details to sign in.</p>

                    <?php
                        if (isset($_GET['error'])) {
                            echo '<div class="alert alert-danger">' . htmlspecialchars($_GET['error']) . '</div>';
                        }
                    ?>

                    <form action="superadmin/_actions.php" method="POST">
                        <input type="hidden" name="action" value="login">
                        <div class="mb-3">
                            <label for="email" class="form-label">Email address</label>
                            <input type="email" class="form-control" id="email" name="email" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="password" class="form-label">Password</label>
                            <div class="position-relative">
                                <input type="password" class="form-control" id="password" name="password" required>
                                <i class="bi bi-eye-slash" id="togglePassword" style="cursor: pointer; position: absolute; right: 12px; top: 50%; transform: translateY(-50%);"></i>
                            </div>
                        </div>

                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <div class="form-check">
                                <input type="checkbox" class="form-check-input" id="rememberMe">
                                <label class="form-check-label" for="rememberMe">Remember me</label>
                            </div>
                        </div>

                        <div class="d-grid">
                            <button type="submit" class="btn btn-dark btn-block">Sign In</button>
                        </div>
                    </form>

                    <div class="text-center mt-4">
                        <span class="text-muted small">Powered by </span>
                        <a href="#" target="_blank" rel="noopener noreferrer">
                            <img src="public/img/imgclinic_logo.png" alt="Powered by Logo" style="height: 22px; vertical-align: middle;">
                        </a>
                    </div>
                </div>
            </div>
            </div>
    </div>

    <script>
        const togglePassword = document.querySelector('#togglePassword');
        const password = document.querySelector('#password');

        togglePassword.addEventListener('click', function (e) {
            const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
            password.setAttribute('type', type);
            this.classList.toggle('bi-eye');
            this.classList.toggle('bi-eye-slash');
        });
    </script>
</body>
</html>