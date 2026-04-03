<?php
require_once 'config/database.php';
require_once 'includes/mail_helper.php';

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
$email = '';

// Process forgot password request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['email'])) {
    $email = trim($_POST['email']);
    
    if (empty($email)) {
        $error = 'Please enter your email address';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address';
    } else {
        try {
            // Check if PDO connection exists
            if (!$pdo) {
                throw new Exception("Database connection not available");
            }
            
            // First, check if password_resets table exists
            $tableCheck = $pdo->query("SHOW TABLES LIKE 'password_resets'");
            if ($tableCheck && $tableCheck->rowCount() == 0) {
                // Create password_resets table if it doesn't exist
                $createTable = "
                    CREATE TABLE IF NOT EXISTS `password_resets` (
                        `id` int(11) NOT NULL AUTO_INCREMENT,
                        `user_id` int(11) NOT NULL,
                        `user_type` enum('cadet','admin') NOT NULL,
                        `token` varchar(255) NOT NULL,
                        `expires_at` datetime NOT NULL,
                        `used` tinyint(1) DEFAULT 0,
                        `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        PRIMARY KEY (`id`),
                        KEY `token` (`token`),
                        KEY `user_id` (`user_id`,`user_type`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
                ";
                $pdo->exec($createTable);
            }
            
            // Check if email exists in admins table with approved account_status
            $stmt = $pdo->prepare("SELECT id, username, email FROM admins WHERE email = ? AND account_status = 'approved'");
            if (!$stmt) {
                throw new Exception("Failed to prepare statement");
            }
            
            $stmt->execute([$email]);
            $admin = $stmt->fetch();
            
            if ($admin && is_array($admin) && isset($admin['id'])) {
                // Generate unique token
                $token = bin2hex(random_bytes(32));
                $expires = date('Y-m-d H:i:s', strtotime('+7 days'));
                
                // Delete any existing tokens for this admin
                $deleteStmt = $pdo->prepare("DELETE FROM password_resets WHERE user_id = ? AND user_type = 'admin'");
                if ($deleteStmt) {
                    $deleteStmt->execute([$admin['id']]);
                }
                
                // Insert new reset token
                $insertStmt = $pdo->prepare("INSERT INTO password_resets (user_id, user_type, token, expires_at) VALUES (?, 'admin', ?, ?)");
                
                if ($insertStmt && $insertStmt->execute([$admin['id'], $token, $expires])) {
                    // Generate reset link
                    $resetLink = (isset($_SERVER['HTTPS']) ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . '/rotc/reset_password_admin.php?token=' . $token . '&type=admin';
                    
                    // Send email using PHPMailer
                    $mailResult = sendPasswordResetEmail($admin['email'], $admin['username'], $resetLink);
                    
                    if ($mailResult['success']) {
                        $success = "Password reset instructions have been sent to your email. Please check your inbox (and spam folder).";
                    } else {
                        // Log the error
                        error_log("Failed to send password reset email to {$admin['email']}: " . $mailResult['message']);
                        
                        // Still show success to avoid email enumeration, but log the error
                        $success = "Password reset instructions have been sent to your email. Please check your inbox (and spam folder).";
                        
                        // If you want to show error for debugging (remove in production)
                        // $error = "Failed to send email: " . $mailResult['message'];
                    }
                } else {
                    $error = "An error occurred while creating reset token. Please try again.";
                }
            } else {
                // Email not found in database - Show error message
                $error = "Email address not found in our system. Please check your email or contact administrator.";
            }
        } catch (PDOException $e) {
            error_log("Database error in forgot_password: " . $e->getMessage());
            $error = "A database error occurred. Please try again later.";
        } catch (Exception $e) {
            error_log("General error in forgot_password: " . $e->getMessage());
            $error = "An error occurred. Please try again later.";
        }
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
    <title>Forgot Password - ROTC Attendance System (Admin)</title>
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
                
                <h1 class="text-3xl font-bold text-white mb-2">Forgot Password</h1>
                <p class="text-gray-300">Enter your admin email to reset your password</p>
                <div class="mt-2 inline-flex items-center px-3 py-1 bg-blue-600/20 rounded-full">
                    <span class="text-xs text-blue-300">Admin Portal</span>
                </div>
            </div>

            <!-- Form Container -->
            <div class="bg-gray-900/70 backdrop-blur-lg p-8 rounded-2xl border border-gray-700/50 shadow-2xl">
                
                <!-- Success Message -->
                <?php if ($success): ?>
                    <div class="mb-6 p-4 bg-green-500/20 border border-green-500/30 text-green-400 rounded-lg animate-bounce-in">
                        <div class="flex items-center">
                            <i class="fas fa-check-circle text-xl mr-3"></i>
                            <div>
                                <p class="font-semibold">Success!</p>
                                <p class="text-sm mt-1"><?php echo $success; ?></p>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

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

                <form method="POST" action="" class="space-y-6" id="forgotForm" novalidate>
                    <div>
                        <label for="email" class="block text-sm font-medium text-gray-300 mb-2">
                            <i class="fas fa-envelope mr-2"></i>Email Address
                        </label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="fas fa-envelope text-gray-400"></i>
                            </div>
                            <input id="email" name="email" type="email" required 
                                   value="<?php echo htmlspecialchars($email); ?>"
                                   class="pl-10 pr-3 py-3 w-full bg-gray-900/70 border <?php echo $error ? 'border-red-500/50 focus:ring-red-500' : 'border-gray-600/50 focus:ring-blue-500'; ?> rounded-lg text-white placeholder-gray-400 focus:outline-none focus:ring-2 focus:border-transparent transition-all duration-300"
                                   placeholder="Enter your registered admin email">
                        </div>
                        <?php if ($error && strpos($error, 'Email address not found') !== false): ?>
                            <p class="mt-2 text-xs text-red-400">
                                <i class="fas fa-exclamation-triangle mr-1"></i>
                                This email is not registered in our system.
                            </p>
                        <?php else: ?>
                            <p class="mt-2 text-xs text-gray-400">
                                <i class="fas fa-info-circle mr-1"></i>
                                We'll send password reset instructions to this email
                            </p>
                        <?php endif; ?>
                    </div>

                    <div>
                        <button type="submit" 
                                id="submitBtn"
                                class="group relative w-full flex justify-center py-3 px-4 border border-transparent text-sm font-medium rounded-lg text-white bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-all duration-300 transform hover:scale-105 shadow-lg">
                            
                            <span id="loadingSpinner" class="absolute left-0 inset-y-0 flex items-center pl-3 hidden">
                                <i class="fas fa-spinner fa-spin"></i>
                            </span>
                            
                            <span id="defaultIcon" class="absolute left-0 inset-y-0 flex items-center pl-3">
                                <i class="fas fa-paper-plane"></i>
                            </span>
                            
                            <span id="buttonText">Send Reset Instructions</span>
                            <i class="fas fa-arrow-right ml-2 group-hover:translate-x-1 transition-transform"></i>
                        </button>
                    </div>
                </form>

                <div class="text-center mt-6">
                    <a href="login.php" class="text-blue-400 hover:text-blue-300 transition-colors hover:underline">
                        <i class="fas fa-arrow-left mr-2"></i>Back to Login
                    </a>
                </div>
                
                <!-- Additional Help -->
                <div class="mt-6 pt-6 border-t border-gray-700/50">
                    <p class="text-xs text-gray-400 text-center">
                        <i class="fas fa-shield-alt mr-1"></i>
                        Only registered admin accounts can reset passwords.
                        <br>
                        Contact system administrator if you need assistance.
                    </p>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.getElementById('forgotForm').addEventListener('submit', function(e) {
            const email = document.getElementById('email').value.trim();
            const submitBtn = document.getElementById('submitBtn');
            const buttonText = document.getElementById('buttonText');
            const defaultIcon = document.getElementById('defaultIcon');
            const loadingSpinner = document.getElementById('loadingSpinner');
            
            // Client-side validation
            if (!email) {
                e.preventDefault();
                showError('Please enter your email address');
                return;
            }
            
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailRegex.test(email)) {
                e.preventDefault();
                showError('Please enter a valid email address');
                return;
            }
            
            // Show loading state
            submitBtn.disabled = true;
            buttonText.textContent = 'Checking email...';
            defaultIcon.classList.add('hidden');
            loadingSpinner.classList.remove('hidden');
        });
        
        function showError(message) {
            // Check if error message already exists
            let existingError = document.querySelector('.bg-red-500/20');
            if (existingError) {
                existingError.remove();
            }
            
            const errorDiv = document.createElement('div');
            errorDiv.className = 'mb-6 p-4 bg-red-500/20 border border-red-500/30 text-red-400 rounded-lg animate-bounce-in';
            errorDiv.innerHTML = `
                <div class="flex items-center">
                    <i class="fas fa-exclamation-circle text-xl mr-3"></i>
                    <div>
                        <p class="font-semibold">Validation Error</p>
                        <p class="text-sm mt-1">${message}</p>
                    </div>
                </div>
            `;
            
            const form = document.getElementById('forgotForm');
            form.parentNode.insertBefore(errorDiv, form);
            
            // Re-enable submit button
            const submitBtn = document.getElementById('submitBtn');
            submitBtn.disabled = false;
            document.getElementById('buttonText').textContent = 'Send Reset Instructions';
            document.getElementById('defaultIcon').classList.remove('hidden');
            document.getElementById('loadingSpinner').classList.add('hidden');
            
            // Auto remove after 5 seconds
            setTimeout(() => {
                if (errorDiv.parentNode) {
                    errorDiv.style.animation = 'fadeOut 0.3s ease forwards';
                    setTimeout(() => errorDiv.remove(), 300);
                }
            }, 5000);
        }
        
        // Add fadeOut animation
        const style = document.createElement('style');
        style.textContent = `
            @keyframes fadeOut {
                from { opacity: 1; transform: translateY(0); }
                to { opacity: 0; transform: translateY(-10px); }
            }
        `;
        document.head.appendChild(style);
        
        // Check if background image loaded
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
            
            // Auto-hide error/success messages after 7 seconds
            setTimeout(() => {
                const messages = document.querySelectorAll('.bg-red-500/20, .bg-green-500/20');
                messages.forEach(msg => {
                    msg.style.animation = 'fadeOut 0.3s ease forwards';
                    setTimeout(() => msg.remove(), 300);
                });
            }, 7000);
        });
    </script>
</body>
</html>
