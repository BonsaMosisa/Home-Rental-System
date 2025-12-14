<?php
session_start();

// Check if already logged in as admin
if (isset($_SESSION['logged_in']) && $_SESSION['user_type'] === 'admin') {
    // Only super admins can register new admins
    if (!isset($_SESSION['is_super_admin']) || $_SESSION['is_super_admin'] !== true) {
        $_SESSION['error_message'] = "You don't have permission to register new administrators.";
        header("Location: admin_dashboard.php");
        exit();
    }
} else {
    $_SESSION['error_message'] = "You must be logged in as a super administrator to register new admins.";
    header("Location: admin_login.php");
    exit();
}

// Check for error or success messages
$error_message = isset($_SESSION['error_message']) ? $_SESSION['error_message'] : '';
$success_message = isset($_SESSION['success_message']) ? $_SESSION['success_message'] : '';

// Clear session messages
unset($_SESSION['error_message']);
unset($_SESSION['success_message']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register New Administrator - Home Rental System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #2c3e50;
            --secondary-color: #6c757d;
            --accent-color: #f0f3f8;
            --text-color: #333;
            --light-text: #6c757d;
            --white: #ffffff;
            --error-color: #dc3545;
            --success-color: #28a745;
            --warning-color: #ffc107;
            --box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            --transition: all 0.3s ease;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background-color: #f5f7fb;
            color: var(--text-color);
            line-height: 1.6;
            min-height: 100vh;
            padding: 40px 0;
            background-image: linear-gradient(rgba(44, 62, 80, 0.8), rgba(44, 62, 80, 0.8)), url('Images/admin-background.jpg');
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .container {
            width: 800px;
            max-width: 95%;
            background-color: var(--white);
            border-radius: 10px;
            overflow: hidden;
            box-shadow: var(--box-shadow);
        }

        .register-header {
            background-color: var(--primary-color);
            color: var(--white);
            padding: 30px;
            text-align: center;
        }

        .register-header .logo {
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 20px;
        }

        .register-header .logo i {
            font-size: 2.5rem;
            margin-right: 10px;
        }

        .register-header .logo-text {
            font-size: 1.5rem;
            font-weight: 700;
        }

        .register-header h1 {
            font-size: 1.8rem;
            margin-bottom: 10px;
        }

        .register-header p {
            opacity: 0.8;
        }

        .register-form {
            padding: 30px;
        }

        .alert {
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            font-size: 0.9rem;
        }

        .alert-danger {
            background-color: rgba(220, 53, 69, 0.1);
            border-left: 4px solid var(--error-color);
            color: var(--error-color);
        }

        .alert-success {
            background-color: rgba(40, 167, 69, 0.1);
            border-left: 4px solid var(--success-color);
            color: var(--success-color);
        }

        .alert-warning {
            background-color: rgba(255, 193, 7, 0.1);
            border-left: 4px solid var(--warning-color);
            color: #856404;
        }

        .form-row {
            display: flex;
            flex-wrap: wrap;
            margin: 0 -15px;
        }

        .form-col {
            flex: 0 0 50%;
            max-width: 50%;
            padding: 0 15px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: var(--text-color);
        }

        .input-group {
            position: relative;
        }

        .input-group i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--light-text);
        }

        .form-control {
            width: 100%;
            padding: 12px 15px 12px 45px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 1rem;
            transition: var(--transition);
        }

        .form-control:focus {
            border-color: var(--primary-color);
            outline: none;
            box-shadow: 0 0 0 3px rgba(44, 62, 80, 0.2);
        }

        .password-toggle {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--light-text);
            cursor: pointer;
        }

        .form-check {
            display: flex;
            align-items: center;
            margin-bottom: 20px;
        }

        .form-check input {
            margin-right: 10px;
        }

        .form-check label {
            color: var(--light-text);
            font-size: 0.9rem;
        }

        .btn-register {
            background-color: var(--primary-color);
            color: var(--white);
            border: none;
            padding: 12px;
            border-radius: 5px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            width: 100%;
            margin-bottom: 20px;
        }

        .btn-register:hover {
            background-color: #1a252f;
        }

        .btn-cancel {
            background-color: var(--secondary-color);
            color: var(--white);
            border: none;
            padding: 12px;
            border-radius: 5px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            width: 100%;
            margin-bottom: 20px;
            text-align: center;
            display: block;
            text-decoration: none;
        }

        .btn-cancel:hover {
            background-color: #5a6268;
        }

        .register-footer {
            text-align: center;
            padding-top: 10px;
            border-top: 1px solid #eee;
        }

        .register-footer p {
            color: var(--light-text);
            font-size: 0.9rem;
        }

        .register-footer a {
            color: var(--primary-color);
            text-decoration: none;
            transition: var(--transition);
        }

        .register-footer a:hover {
            text-decoration: underline;
        }

        .password-requirements {
            margin-top: 10px;
            font-size: 0.85rem;
            color: var(--light-text);
        }

        .password-requirements ul {
            list-style-type: none;
            padding-left: 5px;
            margin-top: 5px;
        }

        .password-requirements li {
            margin-bottom: 3px;
            display: flex;
            align-items: center;
        }

        .password-requirements li i {
            margin-right: 5px;
            font-size: 0.8rem;
        }

        .requirement-met {
            color: var(--success-color);
        }

        .requirement-unmet {
            color: var(--light-text);
        }

        .restricted-badge {
            display: inline-block;
            padding: 5px 10px;
            background-color: var(--error-color);
            color: var(--white);
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            margin-bottom: 20px;
        }

        .actions-container {
            display: flex;
            gap: 15px;
        }

        .actions-container .form-col {
            flex: 1;
        }

        @media (max-width: 768px) {
            .form-col {
                flex: 0 0 100%;
                max-width: 100%;
            }
            
            .actions-container {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="register-header">
            <div class="logo">
                <i class="fas fa-user-shield"></i>
                <span class="logo-text">Admin Portal</span>
            </div>
            <h1>Register New Administrator</h1>
            <p>Create a new administrator account</p>
            <div class="restricted-badge">
                <i class="fas fa-lock"></i> Super Admin Access Only
            </div>
        </div>
        
        <div class="register-form">
            <?php if (!empty($error_message)): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error_message) ?>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($success_message)): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> <?= htmlspecialchars($success_message) ?>
                </div>
            <?php endif; ?>
            
            <div class="alert alert-warning">
                <i class="fas fa-exclamation-triangle"></i> Creating a new administrator gives full access to the system. Please ensure this person is authorized.
            </div>
            
            <form action="process_admin_register.php" method="post" id="adminRegisterForm">
                <div class="form-row">
                    <div class="form-col">
                        <div class="form-group">
                            <label for="first_name">First Name</label>
                            <div class="input-group">
                                <i class="fas fa-user"></i>
                                <input type="text" id="first_name" name="first_name" class="form-control" placeholder="Enter first name" required>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-col">
                        <div class="form-group">
                            <label for="last_name">Last Name</label>
                            <div class="input-group">
                                <i class="fas fa-user"></i>
                                <input type="text" id="last_name" name="last_name" class="form-control" placeholder="Enter last name" required>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="username">Username</label>
                    <div class="input-group">
                        <i class="fas fa-user-tag"></i>
                        <input type="text" id="username" name="username" class="form-control" placeholder="Enter username" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="email">Email Address</label>
                    <div class="input-group">
                        <i class="fas fa-envelope"></i>
                        <input type="email" id="email" name="email" class="form-control" placeholder="Enter email address" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-col">
                        <div class="form-group">
                            <label for="password">Password</label>
                            <div class="input-group">
                                <i class="fas fa-lock"></i>
                                <input type="password" id="password" name="password" class="form-control" placeholder="Enter password" required>
                                <span class="password-toggle" id="togglePassword">
                                    <i class="fas fa-eye"></i>
                                </span>
                            </div>
                            <div class="password-requirements">
                                <p>Password must contain:</p>
                                <ul>
                                    <li id="length"><i class="fas fa-circle requirement-unmet"></i> At least 8 characters</li>
                                    <li id="uppercase"><i class="fas fa-circle requirement-unmet"></i> At least one uppercase letter</li>
                                    <li id="lowercase"><i class="fas fa-circle requirement-unmet"></i> At least one lowercase letter</li>
                                    <li id="number"><i class="fas fa-circle requirement-unmet"></i> At least one number</li>
                                    <li id="special"><i class="fas fa-circle requirement-unmet"></i> At least one special character</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-col">
                        <div class="form-group">
                            <label for="confirm_password">Confirm Password</label>
                            <div class="input-group">
                                <i class="fas fa-lock"></i>
                                <input type="password" id="confirm_password" name="confirm_password" class="form-control" placeholder="Confirm password" required>
                                <span class="password-toggle" id="toggleConfirmPassword">
                                    <i class="fas fa-eye"></i>
                                </span>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="admin_type">Administrator Type</label>
                            <div class="input-group">
                                <i class="fas fa-user-cog"></i>
                                <select id="admin_type" name="admin_type" class="form-control" required>
                                    <option value="">Select admin type</option>
                                    <option value="standard">Standard Admin</option>
                                    <option value="super">Super Admin</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="phone">Phone Number</label>
                    <div class="input-group">
                        <i class="fas fa-phone"></i>
                        <input type="tel" id="phone" name="phone" class="form-control" placeholder="Enter phone number" required>
                    </div>
                </div>
                
                <div class="form-check">
                    <input type="checkbox" id="send_credentials" name="send_credentials" checked>
                    <label for="send_credentials">Send login credentials to the administrator's email</label>
                </div>
                
                <div class="form-check">
                    <input type="checkbox" id="confirm_creation" name="confirm_creation" required>
                    <label for="confirm_creation">I confirm that I am authorized to create this administrator account</label>
                </div>
                
                <div class="actions-container">
                    <div class="form-col">
                        <a href="admin_dashboard.php" class="btn-cancel">
                            <i class="fas fa-times"></i> Cancel
                        </a>
                    </div>
                    <div class="form-col">
                        <button type="submit" class="btn-register">
                            <i class="fas fa-user-plus"></i> Create Administrator
                        </button>
                    </div>
                </div>
            </form>
            
            <div class="register-footer">
                <p>All administrator actions are logged and audited</p>
                <p>Return to <a href="admin_dashboard.php">Admin Dashboard</a></p>
            </div>
        </div>
    </div>
    
    <script>
        // Toggle password visibility
        document.getElementById('togglePassword').addEventListener('click', function() {
            const passwordInput = document.getElementById('password');
            const icon = this.querySelector('i');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        });
        
        document.getElementById('toggleConfirmPassword').addEventListener('click', function() {
            const confirmPasswordInput = document.getElementById('confirm_password');
            const icon = this.querySelector('i');
            
            if (confirmPasswordInput.type === 'password') {
                confirmPasswordInput.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                confirmPasswordInput.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        });
        
        // Password validation
        const password = document.getElementById('password');
        const lengthReq = document.getElementById('length');
        const uppercaseReq = document.getElementById('uppercase');
        const lowercaseReq = document.getElementById('lowercase');
        const numberReq = document.getElementById('number');
        const specialReq = document.getElementById('special');
        
        password.addEventListener('input', function() {
            const value = this.value;
            
            // Check length
            if (value.length >= 8) {
                lengthReq.querySelector('i').classList.remove('requirement-unmet');
                lengthReq.querySelector('i').classList.add('requirement-met');
                lengthReq.querySelector('i').classList.remove('fa-circle');
                lengthReq.querySelector('i').classList.add('fa-check-circle');
            } else {
                lengthReq.querySelector('i').classList.remove('requirement-met');
                lengthReq.querySelector('i').classList.add('requirement-unmet');
                lengthReq.querySelector('i').classList.remove('fa-check-circle');
                lengthReq.querySelector('i').classList.add('fa-circle');
            }
            
            // Check uppercase
            if (/[A-Z]/.test(value)) {
                uppercaseReq.querySelector('i').classList.remove('requirement-unmet');
                uppercaseReq.querySelector('i').classList.add('requirement-met');
                uppercaseReq.querySelector('i').classList.remove('fa-circle');
                uppercaseReq.querySelector('i').classList.add('fa-check-circle');
            } else {
                uppercaseReq.querySelector('i').classList.remove('requirement-met');
                uppercaseReq.querySelector('i').classList.add('requirement-unmet');
                uppercaseReq.querySelector('i').classList.remove('fa-check-circle');
                uppercaseReq.querySelector('i').classList.add('fa-circle');
            }
            
            // Check lowercase
            if (/[a-z]/.test(value)) {
                lowercaseReq.querySelector('i').classList.remove('requirement-unmet');
                lowercaseReq.querySelector('i').classList.add('requirement-met');
                lowercaseReq.querySelector('i').classList.remove('fa-circle');
                lowercaseReq.querySelector('i').classList.add('fa-check-circle');
            } else {
                lowercaseReq.querySelector('i').classList.remove('requirement-met');
                lowercaseReq.querySelector('i').classList.add('requirement-unmet');
                lowercaseReq.querySelector('i').classList.remove('fa-check-circle');
                lowercaseReq.querySelector('i').classList.add('fa-circle');
            }
            
            // Check number
            if (/[0-9]/.test(value)) {
                numberReq.querySelector('i').classList.remove('requirement-unmet');
                numberReq.querySelector('i').classList.add('requirement-met');
                numberReq.querySelector('i').classList.remove('fa-circle');
                numberReq.querySelector('i').classList.add('fa-check-circle');
            } else {
                numberReq.querySelector('i').classList.remove('requirement-met');
                numberReq.querySelector('i').classList.add('requirement-unmet');
                numberReq.querySelector('i').classList.remove('fa-check-circle');
                numberReq.querySelector('i').classList.add('fa-circle');
            }
            
            // Check special character
            if (/[!@#$%^&*()_+\-=\[\]{};':"\\|,.<>\/?]/.test(value)) {
                specialReq.querySelector('i').classList.remove('requirement-unmet');
                specialReq.querySelector('i').classList.add('requirement-met');
                specialReq.querySelector('i').classList.remove('fa-circle');
                specialReq.querySelector('i').classList.add('fa-check-circle');
            } else {
                specialReq.querySelector('i').classList.remove('requirement-met');
                specialReq.querySelector('i').classList.add('requirement-unmet');
                specialReq.querySelector('i').classList.remove('fa-check-circle');
                specialReq.querySelector('i').classList.add('fa-circle');
            }
        });
        
        // Form validation
        document.getElementById('adminRegisterForm').addEventListener('submit', function(e) {
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            
            if (password !== confirmPassword) {
                e.preventDefault();
                alert('Passwords do not match!');
                return false;
            }
            
            // Check password requirements
            if (password.length < 8 || 
                !/[A-Z]/.test(password) || 
                !/[a-z]/.test(password) || 
                !/[0-9]/.test(password) || 
                !/[!@#$%^&*()_+\-=\[\]{};':"\\|,.<>\/?]/.test(password)) {
                e.preventDefault();
                alert('Password does not meet all requirements!');
                return false;
            }
        });
    </script>
</body>
</html>
