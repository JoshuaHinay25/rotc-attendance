<?php
require_once '../config/database.php';
require_once '../includes/auth_check.php';
require_once '../includes/signature_settings.php';
requireAdminLogin();

$success_message = '';
$error_message = '';
$auto_close = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        saveAllSignatureSettings($pdo, $_POST);
        $success_message = 'Signature settings saved successfully!';
        $auto_close = true;
    } catch (Exception $e) {
        $error_message = 'Error saving settings: ' . $e->getMessage();
    }
}

$signatures = getSignatureSettings($pdo);

include 'dashboard_header.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Signature Settings</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background: #f3f4f6; }
        .main-content { margin-left: 18rem; transition: margin-left 0.3s ease; }
        .main-content.sidebar-collapsed { margin-left: 5rem; }
        .settings-card {
            background: white;
            border-radius: 16px;
            padding: 30px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }
        .form-group {
            margin-bottom: 24px;
        }
        .form-label {
            display: block;
            font-size: 14px;
            font-weight: 600;
            color: #374151;
            margin-bottom: 8px;
        }
        .form-input {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            font-size: 14px;
            transition: all 0.2s;
        }
        .form-input:focus {
            border-color: #3b82f6;
            outline: none;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }
        .btn-primary {
            background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
            color: white;
            padding: 12px 24px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.2s;
            border: none;
            cursor: pointer;
        }
        .btn-primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.2);
        }
        .alert {
            padding: 16px;
            border-radius: 10px;
            margin-bottom: 24px;
        }
        .alert-success {
            background: #d1fae5;
            color: #065f46;
            border: 1px solid #10b981;
        }
        .alert-error {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #ef4444;
        }
        .section-title {
            font-size: 18px;
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 24px;
            padding-bottom: 12px;
            border-bottom: 2px solid #e5e7eb;
        }
        .signature-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 24px;
        }
    </style>
</head>
<body>
    <div class="main-content min-h-screen transition-all duration-300" id="mainContent">
        <div class="bg-white border-b border-gray-200 px-8 py-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900">Signature Settings</h1>
                    <p class="text-gray-600 mt-1">Manage signature names for cadet individual reports</p>
                </div>
            </div>
        </div>

        <div class="px-8 py-6">
            <?php if ($success_message): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle mr-2"></i>
                    <?php echo htmlspecialchars($success_message); ?>
                </div>
            <?php endif; ?>

            <?php if ($error_message): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle mr-2"></i>
                    <?php echo htmlspecialchars($error_message); ?>
                </div>
            <?php endif; ?>

            <div class="settings-card">
                <form method="POST" action="">
                    <div class="section-title">
                        <i class="fas fa-signature mr-2"></i>
                        Signature Information
                    </div>

                    <div class="signature-grid">
                        <div class="form-group">
                            <label class="form-label">Admin NCO Name</label>
                            <input type="text" name="admin_nco_name" class="form-input" 
                                   value="<?php echo htmlspecialchars($signatures['admin_nco_name']); ?>" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Admin NCO Role</label>
                            <input type="text" name="admin_nco_role" class="form-input" 
                                   value="<?php echo htmlspecialchars($signatures['admin_nco_role']); ?>" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Commandant Name</label>
                            <input type="text" name="commandant_name" class="form-input" 
                                   value="<?php echo htmlspecialchars($signatures['commandant_name']); ?>" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Commandant Role</label>
                            <input type="text" name="commandant_role" class="form-input" 
                                   value="<?php echo htmlspecialchars($signatures['commandant_role']); ?>" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label">NSTP Director Name</label>
                            <input type="text" name="nstp_director_name" class="form-input" 
                                   value="<?php echo htmlspecialchars($signatures['nstp_director_name']); ?>" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label">NSTP Director Role</label>
                            <input type="text" name="nstp_director_role" class="form-input" 
                                   value="<?php echo htmlspecialchars($signatures['nstp_director_role']); ?>" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Campus Registrar Name</label>
                            <input type="text" name="registrar_name" class="form-input" 
                                   value="<?php echo htmlspecialchars($signatures['registrar_name']); ?>" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Campus Registrar Role</label>
                            <input type="text" name="registrar_role" class="form-input" 
                                   value="<?php echo htmlspecialchars($signatures['registrar_role']); ?>" required>
                        </div>
                    </div>

                    <div class="flex justify-end gap-3 mt-6">
                        <a href="dashboard.php" class="btn-secondary px-6 py-3 rounded-lg border-2 border-gray-300 text-gray-700 font-semibold hover:bg-gray-50">
                            <i class="fas fa-times mr-2"></i>
                            Cancel
                        </a>
                        <button type="submit" class="btn-primary">
                            <i class="fas fa-save mr-2"></i>
                            Save Settings
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function updateMainContentMargin() {
            const sidebar = document.querySelector('.sidebar');
            const mainContent = document.getElementById('mainContent');

            if (sidebar && mainContent) {
                if (sidebar.classList.contains('collapsed')) {
                    mainContent.classList.add('sidebar-collapsed');
                } else {
                    mainContent.classList.remove('sidebar-collapsed');
                }
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            updateMainContentMargin();

            const sidebar = document.querySelector('.sidebar');
            if (sidebar) {
                const observer = new MutationObserver(function(mutations) {
                    mutations.forEach(function(mutation) {
                        if (mutation.attributeName === 'class') {
                            updateMainContentMargin();
                        }
                    });
                });
                observer.observe(sidebar, { attributes: true });
            }

            <?php if ($auto_close): ?>
            setTimeout(function() {
                window.close();
                if (!window.closed) {
                    window.history.back();
                }
            }, 1000);
            <?php endif; ?>
        });
    </script>
</body>
</html>
