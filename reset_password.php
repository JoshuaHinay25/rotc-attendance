<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - ROTC System</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #1a365d 0%, #2d4a7c 100%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }
        
        .container {
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.3);
            width: 100%;
            max-width: 400px;
            padding: 40px;
        }
        
        .logo {
            text-align: center;
            margin-bottom: 20px;
        }
        
        .logo img {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            border: 2px solid #d4af37;
        }
        
        h2 {
            color: #1a365d;
            margin-bottom: 10px;
            text-align: center;
            font-size: 28px;
        }
        
        .subtitle {
            color: #666;
            text-align: center;
            margin-bottom: 30px;
            font-size: 14px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        label {
            display: block;
            margin-bottom: 8px;
            color: #333;
            font-weight: 500;
            font-size: 14px;
        }
        
        .input-group {
            position: relative;
        }
        
        input[type="password"] {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e1e1e1;
            border-radius: 8px;
            font-size: 15px;
            transition: all 0.3s;
        }
        
        input[type="password"]:focus {
            outline: none;
            border-color: #1a365d;
            box-shadow: 0 0 0 3px rgba(26,54,93,0.1);
        }
        
        .password-toggle {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #666;
        }
        
        .password-requirements {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 15px;
            margin: 15px 0;
            font-size: 13px;
        }
        
        .password-requirements p {
            margin-bottom: 8px;
            color: #1a365d;
            font-weight: 600;
        }
        
        .password-requirements ul {
            list-style: none;
            padding-left: 0;
        }
        
        .password-requirements li {
            margin-bottom: 5px;
            color: #666;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .password-requirements li.valid {
            color: #28a745;
        }
        
        .password-requirements li.invalid {
            color: #dc3545;
        }
        
        .password-requirements li i {
            font-size: 12px;
        }
        
        button {
            width: 100%;
            padding: 14px;
            background: #1a365d;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.3s;
        }
        
        button:hover {
            background: #2d4a7c;
        }
        
        button:disabled {
            background: #ccc;
            cursor: not-allowed;
        }
        
        .alert {
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .alert-info {
            background: #d1ecf1;
            color: #0c5460;
            border: 1px solid #bee5eb;
        }
        
        .error-message {
            color: #dc3545;
            font-size: 12px;
            margin-top: 5px;
            display: none;
        }
        
        .error-message.show {
            display: block;
        }
        
        .loading {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255,255,255,.3);
            border-radius: 50%;
            border-top-color: #fff;
            animation: spin 1s ease-in-out infinite;
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="logo">
            <img src="api/placeholder/80/80" alt="ROTC Logo" onerror="this.style.display='none'">
        </div>
        
        <h2>Reset Password</h2>
        <p class="subtitle">Enter your new password below</p>
        
        <div id="message" class="alert" style="display: none;"></div>
        <div id="tokenStatus" class="alert alert-info" style="display: none;"></div>
        
        <form id="resetForm" style="display: none;">
            <div class="form-group">
                <label for="password">New Password</label>
                <div class="input-group">
                    <input type="password" id="password" name="password" required 
                           placeholder="Enter new password">
                    <span class="password-toggle" onclick="togglePassword('password')">👁️</span>
                </div>
                <div class="error-message" id="password-error"></div>
            </div>
            
            <div class="form-group">
                <label for="confirm_password">Confirm Password</label>
                <div class="input-group">
                    <input type="password" id="confirm_password" name="confirm_password" required 
                           placeholder="Confirm new password">
                    <span class="password-toggle" onclick="togglePassword('confirm_password')">👁️</span>
                </div>
                <div class="error-message" id="confirm-error"></div>
            </div>
            
            <div class="password-requirements" id="passwordRequirements">
                <p>Password must contain:</p>
                <ul>
                    <li id="req-length"><i>○</i> At least 8 characters</li>
                    <li id="req-uppercase"><i>○</i> At least 1 uppercase letter</li>
                    <li id="req-lowercase"><i>○</i> At least 1 lowercase letter</li>
                    <li id="req-number"><i>○</i> At least 1 number</li>
                    <li id="req-special"><i>○</i> At least 1 special character</li>
                </ul>
            </div>
            
            <button type="submit" id="submitBtn">Reset Password</button>
        </form>
    </div>

    <script>
        const urlParams = new URLSearchParams(window.location.search);
        const token = urlParams.get('token');
        
        // Password validation requirements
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
                    showMessage('success', 'Token verified. You can now reset your password.');
                } else {
                    document.getElementById('resetForm').style.display = 'none';
                    showMessage('error', data.message || 'Invalid or expired token. Please request a new one.');
                }
            } catch (error) {
                document.getElementById('resetForm').style.display = 'none';
                showMessage('error', 'Connection error. Please try again.');
            }
        }
        
        // Validate password in real-time
        document.getElementById('password').addEventListener('input', function(e) {
            const password = e.target.value;
            
            // Check requirements
            requirements.length = password.length >= 8;
            requirements.uppercase = /[A-Z]/.test(password);
            requirements.lowercase = /[a-z]/.test(password);
            requirements.number = /[0-9]/.test(password);
            requirements.special = /[!@#$%^&*(),.?":{}|<>]/.test(password);
            
            // Update UI
            updateRequirement('req-length', requirements.length);
            updateRequirement('req-uppercase', requirements.uppercase);
            updateRequirement('req-lowercase', requirements.lowercase);
            updateRequirement('req-number', requirements.number);
            updateRequirement('req-special', requirements.special);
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
            
            // Clear previous errors
            document.querySelectorAll('.error-message').forEach(el => {
                el.classList.remove('show');
                el.textContent = '';
            });
            
            // Validate password
            if (!requirements.length || !requirements.uppercase || 
                !requirements.lowercase || !requirements.number || !requirements.special) {
                document.getElementById('password-error').textContent = 
                    'Password does not meet all requirements';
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
                const response = await fetch('reset_password_admin.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        token: token,
                        new_password: password
                    })
                });
                
                const data = await response.json();
                
                if (data.success) {
                    showMessage('success', data.message);
                    document.getElementById('resetForm').style.display = 'none';
                    
                    // Redirect to login after 3 seconds
                    setTimeout(() => {
                        window.location.href = 'login.html';
                    }, 3000);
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
        
        function togglePassword(fieldId) {
            const field = document.getElementById(fieldId);
            const type = field.getAttribute('type') === 'password' ? 'text' : 'password';
            field.setAttribute('type', type);
        }
        
        function showMessage(type, text) {
            const messageDiv = document.getElementById('message');
            messageDiv.style.display = 'block';
            messageDiv.className = 'alert alert-' + type;
            messageDiv.textContent = text;
        }
        
        // Verify token on page load
        verifyToken();
    </script>
</body>
</html>