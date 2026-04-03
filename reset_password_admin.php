<?php
require_once 'config/database.php';

// Enable error reporting for debugging (remove in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is already logged in
if (isset($_SESSION['admin_id']) && !empty($_SESSION['admin_id'])) {
    header('Location: ' . getAdminLandingPath($pdo, (int) $_SESSION['admin_id']));
    exit();
}

$error = '';
$success = '';
$token = isset($_GET['token']) ? $_GET['token'] : '';
$user_type = isset($_GET['type']) ? $_GET['type'] : 'admin';
$resetData = null;

// Validate token
if (!empty($token)) {
    try {
        // Check if PDO connection exists
        if (!$pdo) {
            throw new Exception("Database connection not available");
        }
        
        // Check if token exists and is valid
        $stmt = $pdo->prepare("
            SELECT pr.*, a.username, a.email, a.id as admin_id
            FROM password_resets pr
            JOIN admins a ON pr.user_id = a.id
            WHERE pr.token = ? 
            AND pr.user_type = 'admin'
            AND pr.used = 0 
            AND pr.expires_at > NOW()
        ");
        $stmt->execute([$token]);
        $resetData = $stmt->fetch();
        
        if (!$resetData) {
            $error = "Invalid or expired reset link. Please request a new one.";
        }
    } catch (PDOException $e) {
        error_log("Database error in reset_password (token validation): " . $e->getMessage());
        $error = "A database error occurred. Please try again later.";
    } catch (Exception $e) {
        error_log("General error in reset_password: " . $e->getMessage());
        $error = "An error occurred. Please try again later.";
    }
} else {
    $error = "No reset token provided.";
}

// Process password reset
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['password']) && isset($_POST['confirm_password']) && isset($_POST['token'])) {
    $token = $_POST['token'];
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    
    try {
        // Validate token again
        $stmt = $pdo->prepare("
            SELECT pr.*, a.id as admin_id 
            FROM password_resets pr
            JOIN admins a ON pr.user_id = a.id
            WHERE pr.token = ? 
            AND pr.user_type = 'admin'
            AND pr.used = 0 
            AND pr.expires_at > NOW()
        ");
        $stmt->execute([$token]);
        $resetData = $stmt->fetch();
        
        if (!$resetData) {
            $error = "Invalid or expired reset link. Please request a new one.";
        } else {
            // Validate password
            if (empty($password)) {
                $error = "Password is required";
            } elseif (strlen($password) < 8) {
                $error = "Password must be at least 8 characters long";
            } elseif (!preg_match("/[A-Z]/", $password)) {
                $error = "Password must contain at least one uppercase letter";
            } elseif (!preg_match("/[a-z]/", $password)) {
                $error = "Password must contain at least one lowercase letter";
            } elseif (!preg_match("/[0-9]/", $password)) {
                $error = "Password must contain at least one number";
            } elseif (!preg_match("/[!@#$%^&*()_+\-=\[\]{};':\"\\|,.<>\/?]/", $password)) {
                $error = "Password must contain at least one special character";
            } elseif ($password !== $confirm_password) {
                $error = "Passwords do not match";
            } else {
                // Hash the new password
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                
                // Update admin's password
                $updateStmt = $pdo->prepare("UPDATE admins SET password = ? WHERE id = ?");
                
                if ($updateStmt->execute([$hashed_password, $resetData['admin_id']])) {
                    // Mark token as used
                    $useStmt = $pdo->prepare("UPDATE password_resets SET used = 1 WHERE id = ?");
                    $useStmt->execute([$resetData['id']]);
                    
                    $success = "Your password has been successfully reset. You can now login with your new password.";
                    
                    // Redirect to login after 3 seconds
                    header("refresh:3;url=login.php?success=Password+reset+successfully.+Please+login+with+your+new+password.");
                } else {
                    $error = "An error occurred. Please try again.";
                }
            }
        }
    } catch (PDOException $e) {
        error_log("Database error in reset_password (password update): " . $e->getMessage());
        $error = "A database error occurred. Please try again later.";
    }
}

$background_image = 'assets/images/IMG_0072.JPG';
$fallback_background = 'bg-gradient-to-br from-gray-900 via-blue-900 to-indigo-900';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - ROTC Attendance System (Admin)</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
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
            background: linear-gradient(to bottom right, rgba(0, 0, 0, 0.85), rgba(0, 0, 0, 0.7), rgba(30, 58, 138, 0.4));
        }
        
        .animate-fade-in {
            animation: fadeIn 0.8s ease-out;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .animate-bounce-in {
            animation: bounceIn 0.6s cubic-bezier(0.68, -0.55, 0.27, 1.55);
        }
        @keyframes bounceIn {
            0% { transform: scale(0.3); opacity: 0; }
            50% { transform: scale(1.05); opacity: 0.8; }
            100% { transform: scale(1); opacity: 1; }
        }
        
        .password-strength {
            height: 4px;
            transition: all 0.3s ease;
        }
        
        .fallback-bg {
            background: <?php echo $fallback_background; ?>;
        }
    </style>
</head>
<body class="min-h-screen font-[Poppins] overflow-x-hidden">

    <div class="background-container">
        <div class="background-overlay"></div>
    </div>

    <div class="relative z-10 min-h-screen flex items-center justify-center py-12 px-4 sm:px-6 lg:px-8">
        <div class="max-w-md w-full space-y-8 animate-fade-in">
            <!-- Header -->
            <div class="text-center">
                <div class="mx-auto h-24 w-24 mb-4">
                    <img src="assets/images/unit_logo-removebg-preview.png" 
                         alt="ROTC Logo" 
                         class="w-full h-full object-contain"
                         onerror="this.style.display='none'; document.getElementById('fallback-logo').style.display='block';">
                    
                    <div id="fallback-logo" class="hidden h-24 w-24 rounded-full bg-gradient-to-r from-blue-600 to-indigo-600 flex items-center justify-center shadow-2xl">
                        <div class="text-center">
                            <div class="text-white text-2xl font-bold leading-tight">ROTC</div>
                            <div class="text-white text-xs">ATTENDANCE</div>
                        </div>
                    </div>
                </div>
                
                <h1 class="text-3xl font-bold text-white mb-2">Reset Password</h1>
                <p class="text-gray-300">Enter your new admin password</p>
                <div class="mt-2 inline-flex items-center px-3 py-1 bg-blue-600/20 rounded-full">
                    <span class="text-xs text-blue-300">Admin Portal</span>
                </div>
            </div>

            <!-- Form Container -->
            <div class="bg-gray-900/70 backdrop-blur-lg p-8 rounded-2xl border border-gray-700/50 shadow-2xl">
                
                <!-- Error Message -->
                <?php if ($error): ?>
                    <div class="mb-6 p-4 bg-red-500/20 border border-red-500/30 text-red-400 rounded-lg animate-bounce-in">
                        <div class="flex items-center">
                            <i class="fas fa-exclamation-circle text-xl mr-3"></i>
                            <div>
                                <p class="font-semibold">Error</p>
                                <p class="text-sm mt-1"><?php echo htmlspecialchars($error); ?></p>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Success Message -->
                <?php if ($success): ?>
                    <div class="mb-6 p-4 bg-green-500/20 border border-green-500/30 text-green-400 rounded-lg animate-bounce-in">
                        <div class="flex items-center">
                            <i class="fas fa-check-circle text-xl mr-3"></i>
                            <div>
                                <p class="font-semibold">Success!</p>
                                <p class="text-sm mt-1"><?php echo htmlspecialchars($success); ?></p>
                                <p class="text-sm mt-2">Redirecting to login page...</p>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($token) && !$error && !$success && $resetData): ?>
                <form method="POST" action="" class="space-y-6" id="resetForm">
                    <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">
                    
                    <div>
                        <label for="password" class="block text-sm font-medium text-gray-300 mb-2">
                            <i class="fas fa-lock mr-2"></i>New Password
                        </label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="fas fa-key text-gray-400"></i>
                            </div>
                            <input id="password" name="password" type="password" required 
                                   class="pl-10 pr-10 py-3 w-full bg-gray-900/70 border border-gray-600/50 rounded-lg text-white placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all duration-300"
                                   placeholder="Enter new password">
                            <button type="button" onclick="togglePassword('password')" class="absolute inset-y-0 right-0 pr-3 flex items-center">
                                <i class="fas fa-eye text-gray-400 hover:text-blue-400 transition-colors" id="toggleIcon1"></i>
                            </button>
                        </div>
                        <div class="mt-2">
                            <div class="password-strength w-full bg-gray-700 rounded-full overflow-hidden">
                                <div id="strengthBar" class="h-full w-0 transition-all duration-300"></div>
                            </div>
                            <p id="strengthText" class="text-xs mt-1 text-gray-400">Enter a password</p>
                        </div>
                        <ul id="passwordRequirements" class="mt-2 text-xs space-y-1 text-gray-400">
                            <li id="req-length" class="transition-colors"><i class="fas fa-circle mr-1 text-xs"></i> At least 8 characters</li>
                            <li id="req-uppercase" class="transition-colors"><i class="fas fa-circle mr-1 text-xs"></i> One uppercase letter</li>
                            <li id="req-lowercase" class="transition-colors"><i class="fas fa-circle mr-1 text-xs"></i> One lowercase letter</li>
                            <li id="req-number" class="transition-colors"><i class="fas fa-circle mr-1 text-xs"></i> One number</li>
                            <li id="req-special" class="transition-colors"><i class="fas fa-circle mr-1 text-xs"></i> One special character (!@#$%^&*)</li>
                        </ul>
                    </div>

                    <div>
                        <label for="confirm_password" class="block text-sm font-medium text-gray-300 mb-2">
                            <i class="fas fa-lock mr-2"></i>Confirm Password
                        </label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="fas fa-check-circle text-gray-400"></i>
                            </div>
                            <input id="confirm_password" name="confirm_password" type="password" required 
                                   class="pl-10 pr-10 py-3 w-full bg-gray-900/70 border border-gray-600/50 rounded-lg text-white placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all duration-300"
                                   placeholder="Confirm new password">
                            <button type="button" onclick="togglePassword('confirm_password')" class="absolute inset-y-0 right-0 pr-3 flex items-center">
                                <i class="fas fa-eye text-gray-400 hover:text-blue-400 transition-colors" id="toggleIcon2"></i>
                            </button>
                        </div>
                        <div id="passwordMatch" class="mt-2 text-xs hidden">
                            <i class="fas fa-check-circle mr-1"></i>
                            <span></span>
                        </div>
                    </div>

                    <div>
                        <button type="submit" 
                                id="submitBtn"
                                class="group relative w-full flex justify-center py-3 px-4 border border-transparent text-sm font-medium rounded-lg text-white bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-all duration-300 transform hover:scale-105 shadow-lg disabled:opacity-50 disabled:cursor-not-allowed"
                                disabled>
                            
                            <span id="loadingSpinner" class="absolute left-0 inset-y-0 flex items-center pl-3 hidden">
                                <i class="fas fa-spinner fa-spin"></i>
                            </span>
                            
                            <span id="defaultIcon" class="absolute left-0 inset-y-0 flex items-center pl-3">
                                <i class="fas fa-sync-alt"></i>
                            </span>
                            
                            <span id="buttonText">Reset Password</span>
                            <i class="fas fa-arrow-right ml-2 group-hover:translate-x-1 transition-transform"></i>
                        </button>
                    </div>
                </form>

                <div class="text-center mt-6">
                    <a href="login.php" class="text-blue-400 hover:text-blue-300 transition-colors hover:underline">
                        <i class="fas fa-arrow-left mr-2"></i>Back to Login
                    </a>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if (!empty($token) && !$error && !$success && $resetData): ?>
    <script>
        const password = document.getElementById('password');
        const confirmPassword = document.getElementById('confirm_password');
        const submitBtn = document.getElementById('submitBtn');
        const strengthBar = document.getElementById('strengthBar');
        const strengthText = document.getElementById('strengthText');
        
        // Password requirements elements
        const reqLength = document.getElementById('req-length');
        const reqUppercase = document.getElementById('req-uppercase');
        const reqLowercase = document.getElementById('req-lowercase');
        const reqNumber = document.getElementById('req-number');
        const reqSpecial = document.getElementById('req-special');
        
        function togglePassword(fieldId) {
            const input = document.getElementById(fieldId);
            const icon = fieldId === 'password' ? document.getElementById('toggleIcon1') : document.getElementById('toggleIcon2');
            
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash', 'text-blue-400');
            } else {
                input.type = 'password';
                icon.classList.remove('fa-eye-slash', 'text-blue-400');
                icon.classList.add('fa-eye');
            }
        }
        
        function checkPasswordStrength() {
            const pwd = password.value;
            let strength = 0;
            let requirements = {
                length: pwd.length >= 8,
                uppercase: /[A-Z]/.test(pwd),
                lowercase: /[a-z]/.test(pwd),
                number: /[0-9]/.test(pwd),
                special: /[!@#$%^&*()_+\-=\[\]{};':"\\|,.<>\/?]/.test(pwd)
            };
            
            // Update requirement indicators
            reqLength.className = requirements.length ? 'text-green-400' : 'text-gray-400';
            reqUppercase.className = requirements.uppercase ? 'text-green-400' : 'text-gray-400';
            reqLowercase.className = requirements.lowercase ? 'text-green-400' : 'text-gray-400';
            reqNumber.className = requirements.number ? 'text-green-400' : 'text-gray-400';
            reqSpecial.className = requirements.special ? 'text-green-400' : 'text-gray-400';
            
            // Update icons
            reqLength.innerHTML = `<i class="fas ${requirements.length ? 'fa-check-circle' : 'fa-circle'} mr-1 text-xs"></i> At least 8 characters`;
            reqUppercase.innerHTML = `<i class="fas ${requirements.uppercase ? 'fa-check-circle' : 'fa-circle'} mr-1 text-xs"></i> One uppercase letter`;
            reqLowercase.innerHTML = `<i class="fas ${requirements.lowercase ? 'fa-check-circle' : 'fa-circle'} mr-1 text-xs"></i> One lowercase letter`;
            reqNumber.innerHTML = `<i class="fas ${requirements.number ? 'fa-check-circle' : 'fa-circle'} mr-1 text-xs"></i> One number`;
            reqSpecial.innerHTML = `<i class="fas ${requirements.special ? 'fa-check-circle' : 'fa-circle'} mr-1 text-xs"></i> One special character (!@#$%^&*)`;
            
            // Calculate strength
            if (requirements.length) strength += 20;
            if (requirements.uppercase) strength += 20;
            if (requirements.lowercase) strength += 20;
            if (requirements.number) strength += 20;
            if (requirements.special) strength += 20;
            
            // Update strength bar
            strengthBar.style.width = strength + '%';
            
            if (strength === 0) {
                strengthBar.className = 'h-full bg-gray-600';
                strengthText.textContent = 'Enter a password';
            } else if (strength <= 40) {
                strengthBar.className = 'h-full bg-red-500';
                strengthText.textContent = 'Weak password';
            } else if (strength <= 60) {
                strengthBar.className = 'h-full bg-yellow-500';
                strengthText.textContent = 'Fair password';
            } else if (strength <= 80) {
                strengthBar.className = 'h-full bg-blue-500';
                strengthText.textContent = 'Good password';
            } else {
                strengthBar.className = 'h-full bg-green-500';
                strengthText.textContent = 'Strong password';
            }
            
            checkSubmitButton();
        }
        
        function checkPasswordMatch() {
            const matchDiv = document.getElementById('passwordMatch');
            const pwd = password.value;
            const confirm = confirmPassword.value;
            
            if (pwd && confirm) {
                matchDiv.classList.remove('hidden');
                if (pwd === confirm) {
                    matchDiv.className = 'mt-2 text-xs text-green-400';
                    matchDiv.innerHTML = '<i class="fas fa-check-circle mr-1"></i><span>Passwords match</span>';
                } else {
                    matchDiv.className = 'mt-2 text-xs text-red-400';
                    matchDiv.innerHTML = '<i class="fas fa-exclamation-circle mr-1"></i><span>Passwords do not match</span>';
                }
            } else {
                matchDiv.classList.add('hidden');
            }
            
            checkSubmitButton();
        }
        
        function checkSubmitButton() {
            const pwd = password.value;
            const confirm = confirmPassword.value;
            
            const requirements = {
                length: pwd.length >= 8,
                uppercase: /[A-Z]/.test(pwd),
                lowercase: /[a-z]/.test(pwd),
                number: /[0-9]/.test(pwd),
                special: /[!@#$%^&*()_+\-=\[\]{};':"\\|,.<>\/?]/.test(pwd)
            };
            
            const allRequirementsMet = Object.values(requirements).every(Boolean);
            const passwordsMatch = pwd === confirm && pwd !== '';
            
            submitBtn.disabled = !(allRequirementsMet && passwordsMatch);
        }
        
        password.addEventListener('input', function() {
            checkPasswordStrength();
            checkPasswordMatch();
        });
        
        confirmPassword.addEventListener('input', checkPasswordMatch);
        
        document.getElementById('resetForm').addEventListener('submit', function(e) {
            const pwd = password.value;
            const confirm = confirmPassword.value;
            
            if (pwd !== confirm) {
                e.preventDefault();
                showError('Passwords do not match');
                return;
            }
            
            // Show loading state
            const submitBtn = document.getElementById('submitBtn');
            const buttonText = document.getElementById('buttonText');
            const defaultIcon = document.getElementById('defaultIcon');
            const loadingSpinner = document.getElementById('loadingSpinner');
            
            submitBtn.disabled = true;
            buttonText.textContent = 'Resetting...';
            defaultIcon.classList.add('hidden');
            loadingSpinner.classList.remove('hidden');
        });
        
        function showError(message) {
            const errorDiv = document.createElement('div');
            errorDiv.className = 'mb-6 p-4 bg-red-500/20 border border-red-500/30 text-red-400 rounded-lg animate-bounce-in';
            errorDiv.innerHTML = `
                <div class="flex items-center">
                    <i class="fas fa-exclamation-circle text-xl mr-3"></i>
                    <div>
                        <p class="font-semibold">Error</p>
                        <p class="text-sm mt-1">${message}</p>
                    </div>
                </div>
            `;
            
            const form = document.getElementById('resetForm');
            form.parentNode.insertBefore(errorDiv, form);
            
            setTimeout(() => {
                errorDiv.style.animation = 'fadeOut 0.3s ease forwards';
                setTimeout(() => errorDiv.remove(), 300);
            }, 3000);
        }
    </script>
    <?php endif; ?>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const backgroundContainer = document.querySelector('.background-container');
            if (backgroundContainer) {
                const bgImage = new Image();
                bgImage.onerror = function() {
                    backgroundContainer.classList.add('fallback-bg');
                    backgroundContainer.style.backgroundImage = 'none';
                };
                bgImage.src = '<?php echo $background_image; ?>';
            }
        });
    </script>
</body>
</html>
