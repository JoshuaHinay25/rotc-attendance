<?php
require_once 'config/database.php';
redirect_if_logged_in();

$error = '';
$success = '';

// Check for success message from query parameter
if (isset($_GET['success'])) {
    $success = htmlspecialchars($_GET['success']);
}

// Check for session errors from process_signup.php
if (isset($_SESSION['signup_errors']) && !empty($_SESSION['signup_errors'])) {
    $error = implode('<br>', $_SESSION['signup_errors']);
    unset($_SESSION['signup_errors']);
}

// Retrieve form data from session if available
$form_data = isset($_SESSION['form_data']) ? $_SESSION['form_data'] : [];
unset($_SESSION['form_data']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = sanitize_input($_POST['username']);
    $email = sanitize_input($_POST['email']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $full_name = sanitize_input($_POST['full_name']);

    // Validation
    if (empty($username) || empty($email) || empty($password) || empty($confirm_password) || empty($full_name)) {
        $error = "All fields are required";
    } elseif (!validate_email($email)) {
        $error = "Please enter a valid email address";
    } elseif (!validate_email_domain($email)) {
        $error = "The email domain does not appear to be valid. Please use a valid email address.";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match";
    } elseif (!preg_match('/^[a-zA-Z\s]+$/', $full_name)) {
        $error = "Full name should contain only letters and spaces";
    } else {
        $password_errors = validate_password($password);
        if (!empty($password_errors)) {
            $error = implode("<br>", $password_errors);
        } else {
            // Check if username or email exists
            $stmt = $pdo->prepare("SELECT id FROM admins WHERE username = ? OR email = ?");
            $stmt->execute([$username, $email]);
            if ($stmt->rowCount() > 0) {
                $error = "Username or email already exists";
            } else {
                // Hash password and insert
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO admins (username, email, password, full_name) VALUES (?, ?, ?, ?)");
                if ($stmt->execute([$username, $email, $hashed_password, $full_name])) {
                    // Set success message for redirection
                    $success = "Registration successful! You can now login.";
                    $_SESSION['registration_success'] = $success;
                    header('Location: login.php?success=' . urlencode($success));
                    exit();
                } else {
                    $error = "Registration failed. Please try again.";
                }
            }
        }
    }
}

// Path to your background image
$background_image = 'assets/images/IMG_0072.JPG';
$fallback_background = 'bg-gradient-to-br from-gray-900 via-blue-900 to-purple-900';

/**
 * Validate email domain
 */
function validate_email_domain($email) {
    $domain = substr(strrchr($email, "@"), 1);
    
    // Check if domain has MX records
    if (checkdnsrr($domain, 'MX')) {
        return true;
    }
    
    // Fallback to check A records
    if (checkdnsrr($domain, 'A')) {
        return true;
    }
    
    return false;
}
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Registration | ROTC Attendance System</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/custom.css">
    <style>
        /* Your existing styles remain the same */
        .background-container {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: -1;
            background-image: url('<?php echo $background_image; ?>');
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            background-attachment: fixed;
        }
        
        .background-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(
                to bottom right,
                rgba(0, 0, 0, 0.85),
                rgba(0, 0, 0, 0.7),
                rgba(30, 58, 138, 0.4)
            );
        }
        
        .animated-bg-element {
            position: absolute;
            mix-blend-mode: soft-light;
            filter: blur(3xl);
        }
        
        .password-strength {
            height: 4px;
            transition: all 0.3s ease;
        }
        .strength-0 { width: 0%; background-color: #ef4444; }
        .strength-1 { width: 25%; background-color: #f97316; }
        .strength-2 { width: 50%; background-color: #eab308; }
        .strength-3 { width: 75%; background-color: #3b82f6; }
        .strength-4 { width: 100%; background-color: #10b981; }
        
        .input-validation {
            transition: all 0.3s ease;
        }
        .input-valid {
            border-color: #10b981 !important;
        }
        .input-invalid {
            border-color: #ef4444 !important;
        }
        .animate-fade-in {
            animation: fadeIn 0.8s ease-out;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .animate-shake {
            animation: shake 0.5s ease-in-out;
        }
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            10%, 30%, 50%, 70%, 90% { transform: translateX(-5px); }
            20%, 40%, 60%, 80% { transform: translateX(5px); }
        }
        
        @keyframes float {
            0%, 100% { transform: translateY(0px); }
            50% { transform: translateY(-20px); }
        }
        
        @keyframes pulse {
            0%, 100% { opacity: 0.1; }
            50% { opacity: 0.2; }
        }
        
        @keyframes spin-slow {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        
        .animate-float {
            animation: float 6s ease-in-out infinite;
        }
        
        .animate-pulse {
            animation: pulse 4s ease-in-out infinite;
        }
        
        .animate-spin-slow {
            animation: spin-slow 20s linear infinite;
        }
        
        .auto-dismiss {
            animation: fadeOutHide 0.5s ease 5s forwards;
            animation-fill-mode: forwards;
        }
        
        @keyframes fadeOutHide {
            0% { opacity: 1; visibility: visible; }
            99% { opacity: 0; visibility: visible; }
            100% { opacity: 0; visibility: hidden; height: 0; margin: 0; padding: 0; border: 0; }
        }
        
        .toast-notification {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1000;
            min-width: 300px;
            max-width: 400px;
        }
        
        .toast-message {
            background: rgba(239, 68, 68, 0.95);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(239, 68, 68, 0.3);
            border-left: 4px solid #ef4444;
            color: white;
            padding: 16px 20px;
            border-radius: 10px;
            box-shadow: 0 10px 25px rgba(239, 68, 68, 0.2);
            margin-bottom: 10px;
            transform: translateX(400px);
            transition: transform 0.4s cubic-bezier(0.68, -0.55, 0.27, 1.55);
        }
        
        .toast-message.success {
            background: rgba(16, 185, 129, 0.95);
            border: 1px solid rgba(16, 185, 129, 0.3);
            border-left: 4px solid #10b981;
            box-shadow: 0 10px 25px rgba(16, 185, 129, 0.2);
        }
        
        .toast-message.show {
            transform: translateX(0);
        }
        
        .toast-message.hide {
            transform: translateX(400px);
        }
        
        .toast-content {
            display: flex;
            align-items: flex-start;
        }
        
        .toast-icon {
            margin-right: 12px;
            font-size: 20px;
            margin-top: 2px;
        }
        
        .toast-text {
            flex: 1;
        }
        
        .toast-close {
            background: transparent;
            border: none;
            color: rgba(255, 255, 255, 0.7);
            cursor: pointer;
            font-size: 16px;
            margin-left: 10px;
            padding: 0;
            transition: color 0.2s;
        }
        
        .toast-close:hover {
            color: white;
        }
        
        .success-message {
            background: rgba(16, 185, 129, 0.2);
            border: 1px solid rgba(16, 185, 129, 0.3);
            color: #10b981;
        }
        
        .fallback-bg {
            background: <?php echo $fallback_background; ?>;
        }
        
        .form-container {
            background: rgba(31, 41, 55, 0.7);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(75, 85, 99, 0.3);
        }
        
        /* New styles for email validation */
        .email-suggestion {
            font-size: 12px;
            color: #fbbf24;
            margin-top: 4px;
        }
        
        .email-suggestion i {
            margin-right: 4px;
        }
        
        .email-suggestion a {
            color: #60a5fa;
            text-decoration: underline;
            cursor: pointer;
        }
        
        .email-suggestion a:hover {
            color: #93c5fd;
        }
    </style>
</head>
<body class="min-h-screen font-sans overflow-x-hidden">
    <!-- Background Image Container -->
    <div class="background-container">
        <div class="background-overlay"></div>
        <!-- Animated Background Elements -->
        <div class="animated-bg-element top-10 left-10 w-64 h-64 bg-purple-500/10 rounded-full animate-float"></div>
        <div class="animated-bg-element bottom-10 right-10 w-64 h-64 bg-blue-500/10 rounded-full animate-pulse"></div>
        <div class="animated-bg-element top-1/2 left-1/2 transform -translate-x-1/2 -translate-y-1/2 w-96 h-96 bg-indigo-500/5 rounded-full animate-spin-slow"></div>
    </div>

    <!-- Toast Notification Container -->
    <div id="toast-container" class="toast-notification"></div>

    <div class="relative z-10 min-h-screen flex items-center justify-center py-12 px-4 sm:px-6 lg:px-8">
        <div class="max-w-2xl w-full space-y-8 animate-fade-in">
            <!-- Header -->
            <div class="text-center">
                <!-- Your Logo Picture -->
                <div class="mx-auto mb-4 animate-bounce">
                    <img src="assets/images/unit_logo-removebg-preview.png" 
                         alt="ROTC Logo" 
                         class="w-24 h-24 mx-auto object-contain rotc-logo"
                         onerror="this.style.display='none'; document.getElementById('fallback-logo').style.display='block';">
                    
                    <div id="fallback-logo" class="hidden w-24 h-24 mx-auto rounded-full bg-gradient-to-r from-blue-600 to-indigo-600 flex items-center justify-center shadow-2xl">
                        <div class="text-center">
                            <div class="text-white text-xl font-bold leading-tight">ROTC</div>
                            <div class="text-white text-xs font-medium mt-1">ATTENDANCE</div>
                            <div class="text-yellow-400 text-xs font-bold">SYSTEM</div>
                        </div>
                    </div>
                </div>
                <h2 class="mt-2 text-4xl font-extrabold text-white">
                    Admin Registration
                </h2>
                <p class="mt-2 text-lg text-gray-300">
                    Create your administrator account
                </p>
            </div>

            <!-- Registration Form -->
            <div class="form-container backdrop-blur-md p-8 rounded-2xl shadow-2xl">
                <?php if ($error): ?>
                    <!-- Error Message -->
                    <div id="error-message" class="bg-red-500/20 border border-red-500/30 text-red-400 px-4 py-3 rounded-lg animate-shake mb-6 auto-dismiss relative" role="alert">
                        <i class="fas fa-exclamation-triangle mr-2"></i> 
                        <span class="error-text"><?php echo $error; ?></span>
                        <button type="button" onclick="dismissErrorMessage()" class="absolute top-3 right-3 text-red-300 hover:text-white focus:outline-none">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <!-- Success Message -->
                    <div id="success-message" class="success-message border border-green-500/30 text-green-400 px-4 py-3 rounded-lg mb-6 auto-dismiss relative" role="alert">
                        <i class="fas fa-check-circle mr-2"></i> 
                        <span class="success-text"><?php echo htmlspecialchars($success); ?></span>
                        <button type="button" onclick="dismissSuccessMessage()" class="absolute top-3 right-3 text-green-300 hover:text-white focus:outline-none">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                <?php endif; ?>

                <form action="process_signup.php" method="POST" id="signupForm" class="space-y-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <!-- Full Name -->
                        <div class="group">
                            <label for="full_name" class="block text-sm font-medium text-gray-300 mb-2">
                                <i class="fas fa-id-badge mr-2"></i>Full Name
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <i class="fas fa-user text-gray-400 group-focus-within:text-blue-400 transition-colors"></i>
                                </div>
                                <input id="full_name" name="full_name" type="text" required 
                                       class="pl-10 pr-3 py-3 w-full bg-gray-900/70 border border-gray-600/50 rounded-lg text-white placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all duration-300"
                                       placeholder="Enter your full name (letters only)"
                                       value="<?php echo isset($form_data['full_name']) ? htmlspecialchars($form_data['full_name']) : ''; ?>"
                                       oninput="validateFullName(this)"
                                       onkeypress="return validateFullNameKeypress(event)">
                            </div>
                            <div class="text-xs text-gray-400 mt-1 validation-message" id="full_name_message"></div>
                        </div>

                        <!-- Username -->
                        <div class="group">
                            <label for="username" class="block text-sm font-medium text-gray-300 mb-2">
                                <i class="fas fa-at mr-2"></i>Username
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <i class="fas fa-user-circle text-gray-400 group-focus-within:text-blue-400 transition-colors"></i>
                                </div>
                                <input id="username" name="username" type="text" required 
                                       class="pl-10 pr-3 py-3 w-full bg-gray-900/70 border border-gray-600/50 rounded-lg text-white placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all duration-300"
                                       placeholder="Choose a username"
                                       value="<?php echo isset($form_data['username']) ? htmlspecialchars($form_data['username']) : ''; ?>"
                                       oninput="validateInput(this, 'username')">
                            </div>
                            <div class="text-xs text-gray-400 mt-1 validation-message"></div>
                        </div>

                        <!-- Email with enhanced validation -->
                        <div class="group md:col-span-2">
                            <label for="email" class="block text-sm font-medium text-gray-300 mb-2">
                                <i class="fas fa-envelope mr-2"></i>Email Address
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <i class="fas fa-envelope text-gray-400 group-focus-within:text-blue-400 transition-colors"></i>
                                </div>
                                <input id="email" name="email" type="email" required 
                                       class="pl-10 pr-10 py-3 w-full bg-gray-900/70 border border-gray-600/50 rounded-lg text-white placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all duration-300"
                                       placeholder="Enter your email address"
                                       value="<?php echo isset($form_data['email']) ? htmlspecialchars($form_data['email']) : ''; ?>"
                                       oninput="validateEmail(this)"
                                       onblur="checkEmailDomain(this)">
                                <div class="absolute inset-y-0 right-0 pr-3 flex items-center">
                                    <i class="fas fa-check-circle text-green-500 hidden" id="emailValidIcon"></i>
                                    <i class="fas fa-times-circle text-red-500 hidden" id="emailInvalidIcon"></i>
                                </div>
                            </div>
                            <div class="text-xs text-gray-400 mt-1 validation-message" id="email_message"></div>
                            <div class="email-suggestion hidden" id="email_suggestion"></div>
                            
                            <!-- Common email domains quick select -->
                            <div class="flex flex-wrap gap-2 mt-2">
                                <span class="text-xs text-gray-400">Quick select:</span>
                                <button type="button" onclick="setEmailDomain('gmail.com')" class="text-xs px-2 py-1 bg-gray-700/50 hover:bg-gray-600/50 text-gray-300 rounded transition-colors">@gmail.com</button>
                                <button type="button" onclick="setEmailDomain('yahoo.com')" class="text-xs px-2 py-1 bg-gray-700/50 hover:bg-gray-600/50 text-gray-300 rounded transition-colors">@yahoo.com</button>
                                <button type="button" onclick="setEmailDomain('outlook.com')" class="text-xs px-2 py-1 bg-gray-700/50 hover:bg-gray-600/50 text-gray-300 rounded transition-colors">@outlook.com</button>
                                <button type="button" onclick="setEmailDomain('bisu.edu.ph')" class="text-xs px-2 py-1 bg-gray-700/50 hover:bg-gray-600/50 text-gray-300 rounded transition-colors">@bisu.edu.ph</button>
                            </div>
                        </div>

                        <!-- Password -->
                        <div class="group">
                            <label for="password" class="block text-sm font-medium text-gray-300 mb-2">
                                <i class="fas fa-key mr-2"></i>Password
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <i class="fas fa-lock text-gray-400 group-focus-within:text-blue-400 transition-colors"></i>
                                </div>
                                <input id="password" name="password" type="password" required 
                                       class="pl-10 pr-10 py-3 w-full bg-gray-900/70 border border-gray-600/50 rounded-lg text-white placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all duration-300"
                                       placeholder="Create strong password"
                                       oninput="validatePassword()">
                                <button type="button" onclick="togglePassword('password')" class="absolute inset-y-0 right-0 pr-3 flex items-center">
                                    <i class="fas fa-eye text-gray-400 hover:text-blue-400 transition-colors" id="togglePasswordIcon"></i>
                                </button>
                            </div>
                            <div class="mt-2">
                                <div class="password-strength mb-1 rounded-full" id="passwordStrength"></div>
                                <div class="text-xs text-gray-400" id="passwordRequirements">
                                    Must contain: 8+ chars, uppercase, lowercase, number, special char
                                </div>
                            </div>
                        </div>

                        <!-- Confirm Password -->
                        <div class="group">
                            <label for="confirm_password" class="block text-sm font-medium text-gray-300 mb-2">
                                <i class="fas fa-key mr-2"></i>Confirm Password
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <i class="fas fa-lock text-gray-400 group-focus-within:text-blue-400 transition-colors"></i>
                                </div>
                                <input id="confirm_password" name="confirm_password" type="password" required 
                                       class="pl-10 pr-10 py-3 w-full bg-gray-900/70 border border-gray-600/50 rounded-lg text-white placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all duration-300"
                                       placeholder="Confirm your password"
                                       oninput="validateConfirmPassword()">
                                <button type="button" onclick="togglePassword('confirm_password')" class="absolute inset-y-0 right-0 pr-3 flex items-center">
                                    <i class="fas fa-eye text-gray-400 hover:text-blue-400 transition-colors" id="toggleConfirmIcon"></i>
                                </button>
                            </div>
                            <div class="text-xs text-gray-400 mt-2" id="confirmMessage"></div>
                        </div>
                    </div>

                    <!-- Submit Button -->
                    <div class="pt-4">
                        <button type="submit" 
                                class="group relative w-full flex justify-center py-4 px-4 border border-transparent text-sm font-medium rounded-lg text-white bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-all duration-300 transform hover:scale-105 shadow-xl">
                            <span class="absolute left-0 inset-y-0 flex items-center pl-3">
                                <i class="fas fa-user-plus group-hover:rotate-90 transition-transform duration-500"></i>
                            </span>
                            Create Administrator Account
                            <i class="fas fa-arrow-right ml-2 group-hover:translate-x-2 transition-transform"></i>
                        </button>
                    </div>

                    <!-- Login Link -->
                    <div class="text-center pt-6 border-t border-gray-700/50">
                        <p class="text-lg text-gray-400">
                            Already have an account? 
                            <a href="login.php" class="font-medium text-yellow-400 hover:text-yellow-300 transition-colors animate-pulse">
                                Sign in here
                            </a>
                        </p>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Check if background image loaded successfully
        document.addEventListener('DOMContentLoaded', function() {
            const backgroundContainer = document.querySelector('.background-container');
            if (backgroundContainer) {
                const bgImage = new Image();
                bgImage.onload = function() {
                    console.log('Background image loaded successfully');
                };
                bgImage.onerror = function() {
                    console.log('Background image failed to load, using fallback');
                    backgroundContainer.classList.add('fallback-bg');
                    backgroundContainer.style.backgroundImage = 'none';
                };
                bgImage.src = '<?php echo $background_image; ?>';
            }
            
            checkDismissedMessages();
            
            const errorMsg = document.getElementById('error-message');
            if (errorMsg && !CSS.supports('animation-fill-mode', 'forwards')) {
                setTimeout(() => {
                    errorMsg.style.opacity = '0';
                    errorMsg.style.transition = 'opacity 0.5s ease';
                    setTimeout(() => {
                        errorMsg.style.display = 'none';
                    }, 500);
                }, 5000);
            }
            
            const successMsg = document.getElementById('success-message');
            if (successMsg && !CSS.supports('animation-fill-mode', 'forwards')) {
                setTimeout(() => {
                    successMsg.style.opacity = '0';
                    successMsg.style.transition = 'opacity 0.5s ease';
                    setTimeout(() => {
                        successMsg.style.display = 'none';
                    }, 500);
                }, 5000);
            }
            
            // Clear localStorage for old dismissed messages
            const oneDayAgo = Date.now() - (24 * 60 * 60 * 1000);
            for (let i = 0; i < localStorage.length; i++) {
                const key = localStorage.key(i);
                if (key.startsWith('error-dismissed-') || key.startsWith('success-dismissed-')) {
                    const timestamp = localStorage.getItem(key + '-timestamp');
                    if (timestamp && parseInt(timestamp) < oneDayAgo) {
                        localStorage.removeItem(key);
                        localStorage.removeItem(key + '-timestamp');
                    }
                }
            }
            
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });

        // Password visibility toggle
        function togglePassword(fieldId) {
            const field = document.getElementById(fieldId);
            const icon = document.getElementById(fieldId === 'password' ? 'togglePasswordIcon' : 'toggleConfirmIcon');
            
            if (field.type === 'password') {
                field.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                field.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        }

        // Password strength checker
        function checkPasswordStrength(password) {
            let strength = 0;
            
            if (password.length >= 8) strength++;
            if (/[A-Z]/.test(password)) strength++;
            if (/[a-z]/.test(password)) strength++;
            if (/[0-9]/.test(password)) strength++;
            if (/[!@#$%^&*()\-_=+{};:,<.>]/.test(password)) strength++;
            
            return strength;
        }

        function validatePassword() {
            const password = document.getElementById('password').value;
            const strength = checkPasswordStrength(password);
            const strengthBar = document.getElementById('passwordStrength');
            const requirements = document.getElementById('passwordRequirements');
            
            strengthBar.className = 'password-strength mb-1 rounded-full strength-' + strength;
            
            if (strength === 0) {
                requirements.innerHTML = 'Must contain: 8+ chars, uppercase, lowercase, number, special char';
                requirements.className = 'text-xs text-gray-400';
            } else if (strength <= 2) {
                requirements.innerHTML = 'Weak password. Add more character types.';
                requirements.className = 'text-xs text-red-400';
            } else if (strength <= 4) {
                requirements.innerHTML = 'Moderate password. Could be stronger.';
                requirements.className = 'text-xs text-yellow-400';
            } else {
                requirements.innerHTML = 'Strong password! Good job.';
                requirements.className = 'text-xs text-green-400';
            }
            
            validateConfirmPassword();
        }

        function validateConfirmPassword() {
            const password = document.getElementById('password').value;
            const confirm = document.getElementById('confirm_password').value;
            const message = document.getElementById('confirmMessage');
            const confirmInput = document.getElementById('confirm_password');
            
            if (confirm === '') {
                message.innerHTML = 'Please confirm your password';
                message.className = 'text-xs text-gray-400';
                confirmInput.classList.remove('input-valid', 'input-invalid');
                return;
            }
            
            if (password === confirm) {
                message.innerHTML = '<i class="fas fa-check-circle mr-1"></i> Passwords match';
                message.className = 'text-xs text-green-400';
                confirmInput.classList.add('input-valid');
                confirmInput.classList.remove('input-invalid');
            } else {
                message.innerHTML = '<i class="fas fa-times-circle mr-1"></i> Passwords do not match';
                message.className = 'text-xs text-red-400';
                confirmInput.classList.add('input-invalid');
                confirmInput.classList.remove('input-valid');
            }
        }

        // Full name validation - Letters only
        function validateFullName(input) {
            const messageDiv = document.getElementById('full_name_message');
            const value = input.value.trim();
            
            if (value === '') {
                input.classList.remove('input-valid', 'input-invalid');
                messageDiv.innerHTML = '';
                return;
            }
            
            const isValid = /^[a-zA-Z\s]+$/.test(value) && value.length >= 2;
            
            if (isValid) {
                input.classList.add('input-valid');
                input.classList.remove('input-invalid');
                messageDiv.className = 'text-xs text-green-400 mt-1';
                messageDiv.innerHTML = '<i class="fas fa-check-circle mr-1"></i> Valid name';
            } else {
                input.classList.add('input-invalid');
                input.classList.remove('input-valid');
                messageDiv.className = 'text-xs text-red-400 mt-1';
                if (value.length < 2) {
                    messageDiv.innerHTML = '<i class="fas fa-times-circle mr-1"></i> At least 2 characters required';
                } else {
                    messageDiv.innerHTML = '<i class="fas fa-times-circle mr-1"></i> Only letters and spaces allowed';
                }
            }
        }

        function validateFullNameKeypress(event) {
            const char = String.fromCharCode(event.which || event.keyCode);
            if (!/^[a-zA-Z\s]$/.test(char)) {
                event.preventDefault();
                return false;
            }
            return true;
        }

        // Enhanced email validation
        function validateEmail(input) {
            const email = input.value.trim();
            const messageDiv = document.getElementById('email_message');
            const validIcon = document.getElementById('emailValidIcon');
            const invalidIcon = document.getElementById('emailInvalidIcon');
            const suggestionDiv = document.getElementById('email_suggestion');
            
            if (email === '') {
                input.classList.remove('input-valid', 'input-invalid');
                messageDiv.innerHTML = '';
                validIcon.classList.add('hidden');
                invalidIcon.classList.add('hidden');
                suggestionDiv.classList.add('hidden');
                return;
            }
            
            // Basic email format validation
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            const isValidFormat = emailRegex.test(email);
            
            if (!isValidFormat) {
                input.classList.add('input-invalid');
                input.classList.remove('input-valid');
                messageDiv.className = 'text-xs text-red-400 mt-1';
                messageDiv.innerHTML = '<i class="fas fa-times-circle mr-1"></i> Invalid email format';
                validIcon.classList.add('hidden');
                invalidIcon.classList.remove('hidden');
                suggestionDiv.classList.add('hidden');
                return;
            }
            
            // Check common typos in email domains
            const domain = email.split('@')[1];
            if (domain) {
                const commonDomains = ['gmail.com', 'yahoo.com', 'hotmail.com', 'outlook.com', 'bisu.edu.ph'];
                const suggestions = [];
                
                commonDomains.forEach(commonDomain => {
                    // Check for common typos (gmial.com, yaho.com, etc.)
                    if (commonDomain.startsWith(domain.split('.')[0]) && domain !== commonDomain) {
                        suggestions.push(commonDomain);
                    }
                });
                
                if (suggestions.length > 0) {
                    suggestionDiv.innerHTML = `<i class="fas fa-info-circle"></i> Did you mean: ${suggestions.map(d => `<a href="#" onclick="correctEmailDomain('${d}')">@${d}</a>`).join(', ')}?`;
                    suggestionDiv.classList.remove('hidden');
                } else {
                    suggestionDiv.classList.add('hidden');
                }
            }
            
            // Additional validation can be done via AJAX
            checkEmailViaAjax(email);
            
            input.classList.add('input-valid');
            input.classList.remove('input-invalid');
            messageDiv.className = 'text-xs text-green-400 mt-1';
            messageDiv.innerHTML = '<i class="fas fa-check-circle mr-1"></i> Valid email format';
            validIcon.classList.remove('hidden');
            invalidIcon.classList.add('hidden');
        }
        
        // AJAX call to check email domain
        function checkEmailViaAjax(email) {
            const xhr = new XMLHttpRequest();
            xhr.open('POST', 'check_email.php', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            xhr.onload = function() {
                if (this.status === 200) {
                    const response = JSON.parse(this.responseText);
                    if (!response.valid) {
                        const messageDiv = document.getElementById('email_message');
                        messageDiv.className = 'text-xs text-red-400 mt-1';
                        messageDiv.innerHTML = '<i class="fas fa-times-circle mr-1"></i> ' + response.message;
                        document.getElementById('emailValidIcon').classList.add('hidden');
                        document.getElementById('emailInvalidIcon').classList.remove('hidden');
                    }
                }
            };
            xhr.send('email=' + encodeURIComponent(email));
        }
        
        // Check email domain on blur
        function checkEmailDomain(input) {
            // This can be used for additional validation
        }
        
        // Set email domain from quick select buttons
        function setEmailDomain(domain) {
            const emailInput = document.getElementById('email');
            let currentEmail = emailInput.value;
            
            if (currentEmail.includes('@')) {
                // Replace existing domain
                const username = currentEmail.split('@')[0];
                emailInput.value = username + '@' + domain;
            } else if (currentEmail) {
                // Add domain to username
                emailInput.value = currentEmail + '@' + domain;
            } else {
                // Empty field, just focus
                emailInput.focus();
            }
            
            validateEmail(emailInput);
        }
        
        // Correct email domain from suggestion
        function correctEmailDomain(domain) {
            const emailInput = document.getElementById('email');
            const username = emailInput.value.split('@')[0];
            emailInput.value = username + '@' + domain;
            validateEmail(emailInput);
            document.getElementById('email_suggestion').classList.add('hidden');
        }

        // Input validation for other fields
        function validateInput(input, type = 'text') {
            const messageDiv = input.parentElement.nextElementSibling;
            
            if (input.value.trim() === '') {
                input.classList.remove('input-valid', 'input-invalid');
                messageDiv.innerHTML = '';
                return;
            }
            
            let isValid = false;
            let message = '';
            
            switch(type) {
                case 'email':
                    isValid = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(input.value);
                    message = isValid ? 'Valid email format' : 'Please enter a valid email address';
                    break;
                case 'username':
                    isValid = /^[a-zA-Z0-9_]{3,20}$/.test(input.value);
                    message = isValid ? 'Valid username' : '3-20 characters, letters, numbers, underscores only';
                    break;
            }
            
            if (isValid) {
                input.classList.add('input-valid');
                input.classList.remove('input-invalid');
                messageDiv.className = 'text-xs text-green-400 mt-1';
            } else {
                input.classList.add('input-invalid');
                input.classList.remove('input-valid');
                messageDiv.className = 'text-xs text-red-400 mt-1';
            }
            
            messageDiv.innerHTML = message;
        }

        // Toast notification system
        let toastCounter = 0;
        
        function showToastMessage(message, type = 'error') {
            toastCounter++;
            const toastId = 'toast-' + toastCounter;
            const toastContainer = document.getElementById('toast-container');
            
            const toast = document.createElement('div');
            toast.id = toastId;
            toast.className = 'toast-message ' + (type === 'success' ? 'success' : '');
            
            const icon = type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle';
            
            toast.innerHTML = `
                <div class="toast-content">
                    <div class="toast-icon">
                        <i class="fas ${icon}"></i>
                    </div>
                    <div class="toast-text">
                        ${message}
                    </div>
                    <button class="toast-close" onclick="dismissToast('${toastId}')">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            `;
            
            toastContainer.appendChild(toast);
            
            setTimeout(() => {
                toast.classList.add('show');
            }, 10);
            
            setTimeout(() => {
                dismissToast(toastId);
            }, 5000);
            
            return toastId;
        }
        
        function dismissToast(toastId) {
            const toast = document.getElementById(toastId);
            if (toast) {
                toast.classList.remove('show');
                toast.classList.add('hide');
                
                setTimeout(() => {
                    if (toast.parentNode) {
                        toast.parentNode.removeChild(toast);
                    }
                }, 400);
            }
        }
        
        function dismissErrorMessage() {
            const errorMsg = document.getElementById('error-message');
            if (errorMsg) {
                const errorText = errorMsg.querySelector('.error-text').textContent.trim();
                localStorage.setItem('error-dismissed-' + btoa(errorText), 'true');
                localStorage.setItem('error-dismissed-' + btoa(errorText) + '-timestamp', Date.now().toString());
                
                errorMsg.style.animation = 'none';
                errorMsg.style.opacity = '0';
                errorMsg.style.transition = 'opacity 0.3s ease';
                setTimeout(() => {
                    errorMsg.style.display = 'none';
                }, 300);
            }
        }
        
        function dismissSuccessMessage() {
            const successMsg = document.getElementById('success-message');
            if (successMsg) {
                const successText = successMsg.querySelector('.success-text').textContent.trim();
                localStorage.setItem('success-dismissed-' + btoa(successText), 'true');
                localStorage.setItem('success-dismissed-' + btoa(successText) + '-timestamp', Date.now().toString());
                
                successMsg.style.animation = 'none';
                successMsg.style.opacity = '0';
                successMsg.style.transition = 'opacity 0.3s ease';
                setTimeout(() => {
                    successMsg.style.display = 'none';
                }, 300);
            }
        }

        function checkDismissedMessages() {
            const errorMsg = document.getElementById('error-message');
            if (errorMsg) {
                const errorText = errorMsg.querySelector('.error-text').textContent.trim();
                const isDismissed = localStorage.getItem('error-dismissed-' + btoa(errorText));
                
                if (isDismissed === 'true') {
                    errorMsg.remove();
                }
            }
            
            const successMsg = document.getElementById('success-message');
            if (successMsg) {
                const successText = successMsg.querySelector('.success-text').textContent.trim();
                const isDismissed = localStorage.getItem('success-dismissed-' + btoa(successText));
                
                if (isDismissed === 'true') {
                    successMsg.remove();
                }
            }
        }

        // Form submission validation
        document.getElementById('signupForm').addEventListener('submit', function(e) {
            const full_name = document.getElementById('full_name').value;
            const email = document.getElementById('email').value;
            const password = document.getElementById('password').value;
            const confirm = document.getElementById('confirm_password').value;
            // Check full name
            if (!/^[a-zA-Z\s]+$/.test(full_name) || full_name.trim().length < 2) {
                e.preventDefault();
                showToastMessage('Full name should contain only letters and spaces (minimum 2 characters)');
                document.getElementById('full_name').classList.add('animate-shake');
                setTimeout(() => {
                    document.getElementById('full_name').classList.remove('animate-shake');
                }, 500);
                return;
            }
            
            // Check email format
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailRegex.test(email)) {
                e.preventDefault();
                showToastMessage('Please enter a valid email address');
                document.getElementById('email').classList.add('animate-shake');
                setTimeout(() => {
                    document.getElementById('email').classList.remove('animate-shake');
                }, 500);
                return;
            }
            
            // Check password match
            if (password !== confirm) {
                e.preventDefault();
                showToastMessage('Passwords do not match');
                document.getElementById('confirm_password').classList.add('animate-shake');
                setTimeout(() => {
                    document.getElementById('confirm_password').classList.remove('animate-shake');
                }, 500);
                return;
            }
            
            const strength = checkPasswordStrength(password);
            if (strength < 4) {
                e.preventDefault();
                showToastMessage('Please use a stronger password (include uppercase, lowercase, numbers, and special characters)');
                return;
            }
        });

        // Animate form inputs on focus
        const inputs = document.querySelectorAll('input');
        inputs.forEach(input => {
            input.addEventListener('focus', function() {
                this.parentElement.parentElement.classList.add('ring-2', 'ring-blue-500', 'rounded-lg');
            });
            input.addEventListener('blur', function() {
                this.parentElement.parentElement.classList.remove('ring-2', 'ring-blue-500', 'rounded-lg');
            });
        });
    </script>
</body>
</html>
