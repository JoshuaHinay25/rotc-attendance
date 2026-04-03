<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Reset Password - ROTC System</title>
    <!-- Bootstrap Icons CDN -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, sans-serif;
            background: linear-gradient(135deg, #0a1929 0%, #1a365d 100%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 16px;
        }

        .container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
            width: 100%;
            max-width: 400px;
            padding: 28px 24px;
            animation: slideUp 0.4s ease;
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Logo Section */
        .logo {
            text-align: center;
            margin-bottom: 16px;
        }

        .logo-wrapper {
            width: 80px;
            height: 80px;
            margin: 0 auto;
            background: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 3px solid #d4af37;
            overflow: hidden;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
        }

        .logo-wrapper img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .logo-wrapper.fallback {
            background: linear-gradient(135deg, #1a365d, #2d4a7c);
        }

        .logo-wrapper.fallback i {
            font-size: 40px;
            color: #d4af37;
        }

        h2 {
            color: #1a365d;
            font-size: 24px;
            font-weight: 700;
            text-align: center;
            margin-bottom: 4px;
        }

        .subtitle {
            color: #64748b;
            text-align: center;
            font-size: 14px;
            margin-bottom: 20px;
        }

        /* Alert Messages */
        .alert {
            padding: 12px 16px;
            border-radius: 12px;
            margin-bottom: 20px;
            font-size: 13px;
            display: flex;
            align-items: center;
            gap: 10px;
            animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-5px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .alert-success {
            background: #dcfce7;
            color: #166534;
            border: 1px solid #86efac;
        }

        .alert-error {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        .alert-info {
            background: #dbeafe;
            color: #1e40af;
            border: 1px solid #bfdbfe;
        }

        /* Form Groups */
        .form-group {
            margin-bottom: 16px;
        }

        label {
            display: block;
            margin-bottom: 6px;
            color: #334155;
            font-weight: 500;
            font-size: 13px;
        }

        .input-group {
            position: relative;
            display: flex;
            align-items: center;
        }

        input[type="password"],
        input[type="text"] {
            width: 100%;
            padding: 12px 16px;
            padding-right: 45px;
            border: 1.5px solid #e2e8f0;
            border-radius: 12px;
            font-size: 14px;
            transition: all 0.2s;
            background: #f8fafc;
            height: 46px;
            line-height: normal;
        }

        input[type="password"]:focus,
        input[type="text"]:focus {
            outline: none;
            border-color: #1a365d;
            background: white;
            box-shadow: 0 0 0 3px rgba(26, 54, 93, 0.1);
        }

        .password-toggle {
            position: absolute;
            right: 8px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #64748b;
            width: 36px;
            height: 36px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
            transition: all 0.2s;
            background: transparent;
            border: none;
            font-size: 20px;
            z-index: 2;
        }

        .password-toggle:hover {
            background: #e2e8f0;
            color: #1a365d;
        }

        .password-toggle i {
            font-size: 20px;
            line-height: 1;
        }

        /* Password Requirements */
        .password-requirements {
            background: #f8fafc;
            border-radius: 12px;
            padding: 16px;
            margin: 16px 0;
            border: 1px solid #e2e8f0;
        }

        .password-requirements p {
            color: #1a365d;
            font-weight: 600;
            font-size: 13px;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .password-requirements p::before {
            content: '🔒';
            font-size: 12px;
        }

        .password-requirements ul {
            list-style: none;
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 8px 12px;
        }

        @media (max-width: 360px) {
            .password-requirements ul {
                grid-template-columns: 1fr;
            }
        }

        .password-requirements li {
            font-size: 12px;
            display: flex;
            align-items: center;
            gap: 6px;
            padding: 4px 0;
        }

        .password-requirements li i {
            font-style: normal;
            width: 18px;
            height: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            font-size: 11px;
        }

        .password-requirements li.valid {
            color: #059669;
        }

        .password-requirements li.valid i {
            background: #059669;
            color: white;
        }

        .password-requirements li.invalid {
            color: #64748b;
        }

        .password-requirements li.invalid i {
            background: #e2e8f0;
            color: #64748b;
        }

        /* Password Strength Bar */
        .progress-bar {
            width: 100%;
            height: 4px;
            background: #e2e8f0;
            border-radius: 2px;
            margin: 12px 0 16px;
            overflow: hidden;
        }

        .progress-fill {
            height: 100%;
            transition: width 0.3s ease, background 0.3s ease;
        }

        /* Submit Button */
        button {
            width: 100%;
            padding: 14px;
            background: #1a365d;
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            box-shadow: 0 4px 6px -2px rgba(26, 54, 93, 0.2);
        }

        button:hover {
            background: #2d4a7c;
            transform: translateY(-1px);
            box-shadow: 0 6px 8px -2px rgba(26, 54, 93, 0.3);
        }

        button:active {
            transform: translateY(0);
        }

        button:disabled {
            background: #94a3b8;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        .loading {
            display: inline-block;
            width: 18px;
            height: 18px;
            border: 2px solid rgba(255,255,255,.3);
            border-radius: 50%;
            border-top-color: white;
            animation: spin 0.6s linear infinite;
            margin-right: 8px;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        .error-message {
            color: #dc2626;
            font-size: 11px;
            margin-top: 4px;
            padding-left: 12px;
            display: none;
        }

        .error-message.show {
            display: block;
            animation: fadeIn 0.2s ease;
        }

        /* Success State */
        .success-state {
            text-align: center;
            padding: 8px 0;
        }

        .success-icon {
            width: 60px;
            height: 60px;
            background: #059669;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 16px;
            animation: scaleIn 0.3s ease;
        }

        @keyframes scaleIn {
            from { transform: scale(0); }
            to { transform: scale(1); }
        }

        .success-icon i {
            font-size: 30px;
            color: white;
        }

        .success-title {
            color: #1a365d;
            font-size: 20px;
            font-weight: 700;
            margin-bottom: 8px;
        }

        .success-message {
            color: #64748b;
            font-size: 14px;
            margin-bottom: 20px;
            line-height: 1.4;
        }

        .success-button {
            padding: 12px 24px;
            background: #1a365d;
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            width: auto;
            min-width: 120px;
        }

        .success-button:hover {
            background: #2d4a7c;
        }

        /* Responsive Adjustments */
        @media (max-width: 480px) {
            .container {
                padding: 24px 20px;
            }

            h2 {
                font-size: 22px;
            }

            .logo-wrapper {
                width: 70px;
                height: 70px;
            }
        }

        @media (max-width: 360px) {
            .container {
                padding: 20px 16px;
            }

            input[type="password"],
            input[type="text"] {
                padding: 10px 14px;
                font-size: 13px;
                height: 42px;
            }

            button {
                padding: 12px;
                font-size: 14px;
            }

            .logo-wrapper {
                width: 60px;
                height: 60px;
            }
        }

        @media (max-height: 600px) and (orientation: landscape) {
            body {
                padding: 8px;
            }

            .container {
                padding: 16px 20px;
            }

            .logo-wrapper {
                width: 50px;
                height: 50px;
            }

            h2 {
                font-size: 20px;
            }

            .subtitle {
                margin-bottom: 12px;
                font-size: 13px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="logo">
            <div class="logo-wrapper" id="logoWrapper">
                <!-- Your logo -->
                <img src="/rotc/assets/images/resetlogo.png" 
                     alt="ROTC Logo" 
                     id="mainLogo"
                     style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%;"
                     onload="this.style.display='block'"
                     onerror="handleImageError()">
                
                <!-- Fallback icon (hidden by default) -->
                <i id="fallbackIcon" class="bi bi-shield-lock" style="display: none; font-size: 40px; color: #d4af37;"></i>
            </div>
        </div>
        
        <h2>Reset Password</h2>
        <p class="subtitle">Enter your new password below</p>
        
        <div id="message" class="alert" style="display: none;"></div>
        <div id="tokenStatus" class="alert alert-info" style="display: none;"></div>
        
        <!-- Reset Form -->
        <form id="resetForm" style="display: none;">
            <div class="form-group">
                <label for="password">New Password</label>
                <div class="input-group">
                    <input type="password" id="password" name="password" required 
                           placeholder="Enter new password">
                    <button type="button" class="password-toggle" onclick="togglePassword('password', event)" tabindex="-1">
                        <i id="password-icon" class="bi bi-eye"></i>
                    </button>
                </div>
                <div class="error-message" id="password-error"></div>
            </div>
            
            <div class="form-group">
                <label for="confirm_password">Confirm Password</label>
                <div class="input-group">
                    <input type="password" id="confirm_password" name="confirm_password" required 
                           placeholder="Confirm new password">
                    <button type="button" class="password-toggle" onclick="togglePassword('confirm_password', event)" tabindex="-1">
                        <i id="confirm-password-icon" class="bi bi-eye"></i>
                    </button>
                </div>
                <div class="error-message" id="confirm-error"></div>
            </div>
            
            <div class="password-requirements">
                <p>Password must contain:</p>
                <ul>
                    <li id="req-length"><i>○</i> 8+ characters</li>
                    <li id="req-uppercase"><i>○</i> Uppercase letter</li>
                    <li id="req-lowercase"><i>○</i> Lowercase letter</li>
                    <li id="req-number"><i>○</i> Number</li>
                    <li id="req-special"><i>○</i> Special character</li>
                </ul>
            </div>
            
            <!-- Password strength indicator -->
            <div class="progress-bar">
                <div class="progress-fill" id="strengthFill" style="width: 0%;"></div>
            </div>
            
            <button type="submit" id="submitBtn">Reset Password</button>
        </form>

        <!-- Success State -->
        <div id="successState" style="display: none;">
            <div class="success-state">
                <div class="success-icon">
                    <i class="bi bi-check-lg"></i>
                </div>
                <h3 class="success-title">Success!</h3>
                <p class="success-message" id="successMessage">Password reset successful.</p>
                <button class="success-button" onclick="closeWindow()">Close</button>
            </div>
        </div>
    </div>

    <script>
        // Function to handle image loading errors
        function handleImageError() {
            const logoWrapper = document.getElementById('logoWrapper');
            const mainLogo = document.getElementById('mainLogo');
            const fallbackIcon = document.getElementById('fallbackIcon');
            
            // Hide the broken image
            mainLogo.style.display = 'none';
            
            // Add fallback class and show icon
            logoWrapper.classList.add('fallback');
            fallbackIcon.style.display = 'block';
            
            console.log('Logo failed to load, showing fallback icon');
        }

        const urlParams = new URLSearchParams(window.location.search);
        const token = urlParams.get('token');
        
        const requirements = {
            length: false,
            uppercase: false,
            lowercase: false,
            number: false,
            special: false
        };
        
        async function verifyToken() {
            if (!token) {
                showMessage('error', 'Invalid reset link. Please request a new one.');
                return;
            }
            
            try {
                const response = await fetch(`api/verify_reset_token.php?token=${token}`);
                const data = await response.json();
                
                if (data.success) {
                    document.getElementById('tokenStatus').style.display = 'none';
                    document.getElementById('resetForm').style.display = 'block';
                } else {
                    document.getElementById('resetForm').style.display = 'none';
                    showMessage('error', data.message || 'Invalid or expired token.');
                }
            } catch (error) {
                document.getElementById('resetForm').style.display = 'none';
                showMessage('error', 'Connection error. Please try again.');
            }
        }
        
        // Update password strength
        function updatePasswordStrength() {
            const validCount = Object.values(requirements).filter(Boolean).length;
            const percentage = (validCount / 5) * 100;
            
            const strengthFill = document.getElementById('strengthFill');
            strengthFill.style.width = percentage + '%';
            
            if (percentage <= 20) {
                strengthFill.style.background = '#dc2626';
            } else if (percentage <= 40) {
                strengthFill.style.background = '#f97316';
            } else if (percentage <= 60) {
                strengthFill.style.background = '#eab308';
            } else if (percentage <= 80) {
                strengthFill.style.background = '#3b82f6';
            } else {
                strengthFill.style.background = '#059669';
            }
        }
        
        // Validate password in real-time
        document.getElementById('password').addEventListener('input', function(e) {
            const password = e.target.value;
            
            requirements.length = password.length >= 8;
            requirements.uppercase = /[A-Z]/.test(password);
            requirements.lowercase = /[a-z]/.test(password);
            requirements.number = /[0-9]/.test(password);
            requirements.special = /[!@#$%^&*(),.?":{}|<>]/.test(password);
            
            updateRequirement('req-length', requirements.length);
            updateRequirement('req-uppercase', requirements.uppercase);
            updateRequirement('req-lowercase', requirements.lowercase);
            updateRequirement('req-number', requirements.number);
            updateRequirement('req-special', requirements.special);
            
            updatePasswordStrength();
        });
        
        function updateRequirement(elementId, isValid) {
            const element = document.getElementById(elementId);
            const icon = element.querySelector('i');
            
            if (isValid) {
                element.classList.add('valid');
                element.classList.remove('invalid');
                icon.innerHTML = '✓';
            } else {
                element.classList.add('invalid');
                element.classList.remove('valid');
                icon.innerHTML = '○';
            }
        }
        
        document.getElementById('resetForm').addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            
            document.querySelectorAll('.error-message').forEach(el => {
                el.classList.remove('show');
                el.textContent = '';
            });
            
            if (!requirements.length || !requirements.uppercase || 
                !requirements.lowercase || !requirements.number || !requirements.special) {
                document.getElementById('password-error').textContent = 
                    'Password does not meet requirements';
                document.getElementById('password-error').classList.add('show');
                return;
            }
            
            if (password !== confirmPassword) {
                document.getElementById('confirm-error').textContent = 'Passwords do not match';
                document.getElementById('confirm-error').classList.add('show');
                return;
            }
            
            const submitBtn = document.getElementById('submitBtn');
            const originalText = submitBtn.textContent;
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="loading"></span> Resetting...';
            
            try {
                const response = await fetch('api/reset_password.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ token: token, new_password: password })
                });
                
                const data = await response.json();
                
                if (data.success) {
                    document.getElementById('resetForm').style.display = 'none';
                    document.getElementById('message').style.display = 'none';
                    document.getElementById('successMessage').textContent = data.message || 'Password reset successful!';
                    document.getElementById('successState').style.display = 'block';
                } else {
                    showMessage('error', data.message);
                    submitBtn.disabled = false;
                    submitBtn.textContent = originalText;
                }
            } catch (error) {
                showMessage('error', 'Connection error. Please try again.');
                submitBtn.disabled = false;
                submitBtn.textContent = originalText;
            }
        });
        
        function togglePassword(fieldId, event) {
            const field = document.getElementById(fieldId);
            const type = field.getAttribute('type') === 'password' ? 'text' : 'password';
            field.setAttribute('type', type);
            
            // Change the icon based on field type
            const iconId = fieldId === 'password' ? 'password-icon' : 'confirm-password-icon';
            const icon = document.getElementById(iconId);
            
            if (type === 'password') {
                icon.className = 'bi bi-eye';
            } else {
                icon.className = 'bi bi-eye-slash';
            }
            
            // Prevent button from taking focus
            event.preventDefault();
        }
        
        function showMessage(type, text) {
            const messageDiv = document.getElementById('message');
            messageDiv.style.display = 'flex';
            messageDiv.className = 'alert alert-' + type;
            messageDiv.innerHTML = `<i class="bi bi-${type === 'success' ? 'check-circle' : type === 'error' ? 'exclamation-circle' : 'info-circle'}"></i> ${text}`;
        }
        
        function closeWindow() {
            if (window.opener) {
                window.close();
            } else {
                document.getElementById('successState').innerHTML = `
                    <div class="success-state">
                        <div class="success-icon">
                            <i class="bi bi-check-lg"></i>
                        </div>
                        <h3 class="success-title">Success!</h3>
                        <p class="success-message">You can close this window now.</p>
                    </div>
                `;
            }
        }
        
        verifyToken();
    </script>
</body>
</html>