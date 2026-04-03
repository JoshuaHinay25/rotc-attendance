<?php
// archives.php
// Include database connection
require_once '../config/database.php';
// Include archive functions
require_once 'archive_functions.php'; 
// Include auth check functions
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if admin is logged in
if (!isset($_SESSION['admin_id']) || empty($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit();
}

$action = isset($_GET['action']) ? $_GET['action'] : 'list';
$type = isset($_GET['type']) ? $_GET['type'] : 'all';
$allowed_archive_types = ['all', 'admin', 'cadet'];

if (!in_array($type, $allowed_archive_types, true)) {
    $type = 'all';
}
$message = isset($_SESSION['message']) ? $_SESSION['message'] : '';
$error = isset($_SESSION['error']) ? $_SESSION['error'] : '';
unset($_SESSION['message'], $_SESSION['error']);

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['restore_account'])) {
        $archive_id = $_POST['archive_id'];
        $account_type = $_POST['account_type'];
        
        // Set to pending when restoring (true parameter)
        if (restoreFromArchive($account_type, $archive_id, true)) {
            $_SESSION['message'] = ucfirst($account_type) . " account restored successfully with pending status!";
        } else {
            $_SESSION['error'] = "Failed to restore account. Please try again.";
        }
        header('Location: archives.php?type=' . $account_type);
        exit();
        
    } elseif (isset($_POST['permanent_delete'])) {
        $archive_id = $_POST['archive_id'];
        $account_type = $_POST['account_type'];
        
        if (permanentDeleteFromArchive($account_type, $archive_id)) {
            $_SESSION['message'] = "Account permanently deleted from archives!";
        } else {
            $_SESSION['error'] = "Failed to permanently delete account. Please try again.";
        }
        header('Location: archives.php?type=' . $account_type);
        exit();
        
    } elseif (isset($_POST['bulk_restore'])) {
        if (isset($_POST['selected_archives']) && is_array($_POST['selected_archives'])) {
            $success_count = 0;
            $fail_count = 0;
            
            foreach ($_POST['selected_archives'] as $archive_data) {
                list($archive_id, $account_type) = explode('|', $archive_data);
                
                // Set to pending when restoring (true parameter)
                if (restoreFromArchive($account_type, $archive_id, true)) {
                    $success_count++;
                } else {
                    $fail_count++;
                }
            }
            
            if ($success_count > 0) {
                $_SESSION['message'] = "Successfully restored $success_count account(s) with pending status.";
            }
            if ($fail_count > 0) {
                $_SESSION['error'] = "Failed to restore $fail_count account(s).";
            }
        }
        header('Location: archives.php?type=' . $type);
        exit();
        
    } elseif (isset($_POST['bulk_delete'])) {
        if (isset($_POST['selected_archives']) && is_array($_POST['selected_archives'])) {
            $success_count = 0;
            $fail_count = 0;
            
            foreach ($_POST['selected_archives'] as $archive_data) {
                list($archive_id, $account_type) = explode('|', $archive_data);
                
                if (permanentDeleteFromArchive($account_type, $archive_id)) {
                    $success_count++;
                } else {
                    $fail_count++;
                }
            }
            
            if ($success_count > 0) {
                $_SESSION['message'] = "Successfully permanently deleted $success_count account(s).";
            }
            if ($fail_count > 0) {
                $_SESSION['error'] = "Failed to delete $fail_count account(s).";
            }
        }
        header('Location: archives.php?type=' . $type);
        exit();
    }
}

// Get archive statistics for the archive types exposed on this page.
$archive_stats = getArchiveStats();
$visible_archive_total = (int) $archive_stats['admin_archives'] + (int) $archive_stats['cadet_archives'];

// Get archived data based on type
$archives = [];
$total_archives = 0;

try {
    switch ($type) {
        case 'admin':
            $stmt = $pdo->prepare("
                SELECT 
                    aa.*,
                    CONCAT('admin') as account_type
                FROM admin_archives aa
                ORDER BY aa.deleted_at DESC
            ");
            $stmt->execute();
            $archives = $stmt->fetchAll();
            $total_archives = count($archives);
            break;
            
        case 'cadet':
            $stmt = $pdo->prepare("
                SELECT 
                    ca.*,
                    CONCAT('cadet') as account_type
                FROM cadet_archives ca
                ORDER BY ca.deleted_at DESC
            ");
            $stmt->execute();
            $archives = $stmt->fetchAll();
            $total_archives = count($archives);
            break;
            
        case 'all':
        default:
            // Get all visible archives combined.
            $stmt = $pdo->prepare("
                (SELECT 
                    id, original_id, username, email, full_name as name, 'admin' as account_type,
                    account_status, deleted_at, deleted_by, reason, 'Admin' as type_label,
                    CONCAT('bg-red-100 text-red-800') as badge_class
                FROM admin_archives)
                
                UNION ALL
                
                (SELECT 
                    id, original_id, email as username, email, CONCAT(first_name, ' ', last_name) as name, 
                    'cadet' as account_type, status as account_status, deleted_at, deleted_by, reason, 'Cadet' as type_label,
                    CONCAT('bg-green-100 text-green-800') as badge_class
                FROM cadet_archives)
                
                ORDER BY deleted_at DESC
                LIMIT 100
            ");
            $stmt->execute();
            $archives = $stmt->fetchAll();
            $total_archives = count($archives);
            break;
            }
} catch (PDOException $e) {
    error_log("Archive fetch error: " . $e->getMessage());
    error_log("SQL Error Info: " . print_r($pdo->errorInfo(), true));
    $error = "Failed to load archived accounts. Error: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Archives | ROTC Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-military: #203757;
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #f7fafc 0%, #edf2f7 100%);
        }
        
        .header-font {
            font-family: 'Space Grotesk', sans-serif;
            letter-spacing: -0.025em;
        }
        
        .glass-card {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);
        }
        
        .table-container {
            max-height: 600px;
            overflow: auto;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
        }
        
        .table-container::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }
        
        .table-container::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 10px;
        }
        
        .table-container::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 10px;
        }
        
        .table-container::-webkit-scrollbar-thumb:hover {
            background: #a1a1a1;
        }
        
        .archive-table {
            width: 100%;
            min-width: 980px;
            table-layout: fixed;
            border-collapse: separate;
            border-spacing: 0;
        }
        
        .archive-table th,
        .archive-table td {
            padding: 1rem 1.5rem;
            vertical-align: middle;
            text-align: center;
        }
        
        .archive-table th:not(.checkbox-cell),
        .archive-table td:not(.checkbox-cell) {
            width: calc((100% - 60px) / 4);
        }
        
        .archive-table th {
            background-color: #f8fafc;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.75rem;
            letter-spacing: 0.05em;
            color: #64748b;
            border-bottom: 2px solid #e2e8f0;
        }
        
        .archive-table td {
            border-bottom: 1px solid #e2e8f0;
            word-break: break-word;
        }
        
        .archive-table tbody tr:hover {
            background-color: #f8fafc;
        }
        
        .archive-row-selected td {
            background-color: #fecaca !important;
            background: #fecaca !important;
            border-bottom-color: #ef4444 !important;
        }
        
        .badge {
            padding: 6px 12px;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 600;
            letter-spacing: 0.025em;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
        }
        
        .type-admin { 
            background-color: #fee2e2; 
            color: #991b1b;
        }
        .type-cadet { 
            background-color: #d1fae5; 
            color: #065f46;
        }
        
        .checkbox-cell {
            width: 60px;
            text-align: center;
        }
        
        .archive-table-checkbox {
            width: 1.35rem;
            height: 1.35rem;
            margin: 0 auto;
            display: block;
            cursor: pointer;
        }
        
        .account-cell-content {
            display: inline-flex;
            align-items: center;
            justify-content: flex-start;
            gap: 1rem;
            max-width: 100%;
            width: 100%;
        }
        
        .account-cell-text {
            min-width: 0;
            text-align: left;
        }

        .archive-table th.account-name-cell,
        .archive-table td.account-name-cell {
            text-align: left;
        }
        
        .info-cell-content,
        .reason-cell-content {
            width: 100%;
            text-align: center;
        }
        
        .info-cell-content,
        .reason-cell-content {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 0.35rem;
        }
        
        .fade-in {
            animation: fadeIn 0.5s ease-in;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .sticky-checkbox-header {
            position: sticky;
            top: 0;
            background-color: #f8fafc;
            z-index: 10;
        }
        
        .military-btn {
            background: linear-gradient(135deg, var(--primary-military) 0%, #2d4b71 100%);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.3s ease;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }
        
        .military-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(32, 55, 87, 0.2);
        }
        
        .card-hover {
            transition: all 0.3s ease;
        }
        
        .card-hover:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 20px -8px rgba(32, 55, 87, 0.15);
        }
        
        .primary-color {
            color: #203757;
        }
        
        .primary-bg {
            background-color: #203757;
        }
        
        .primary-border {
            border-color: #203757;
        }
        
        .primary-ring:focus {
            --tw-ring-color: #203757;
        }
        
        .table-row-hover:hover {
            background: linear-gradient(90deg, rgba(32, 55, 87, 0.04) 0%, rgba(45, 75, 113, 0.02) 100%);
        }
        
        .bulk-actions-bar {
            background: linear-gradient(135deg, rgba(32, 55, 87, 0.05) 0%, rgba(45, 75, 113, 0.05) 100%);
            border: 1px solid rgba(32, 55, 87, 0.2);
            backdrop-filter: blur(8px);
        }
        
        .search-input {
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            padding: 0.625rem 1rem 0.625rem 2.5rem;
            font-size: 0.875rem;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%2364748b'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z'%3E%3C/path%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: left 0.75rem center;
            background-size: 1.25rem;
        }
        
        .search-input:focus {
            outline: none;
            border-color: #203757;
            box-shadow: 0 0 0 3px rgba(32, 55, 87, 0.1);
        }
        
        .avatar-circle {
            width: 2.5rem;
            height: 2.5rem;
            border-radius: 9999px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 1rem;
            color: white;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }
    </style>
</head>
<body class="bg-gray-50">
    <!-- Include dashboard header -->
    <?php include 'dashboard_header.php'; ?>
    
    <div class="main-content ml-72 min-h-screen">
        <header class="bg-white shadow-sm border-b border-gray-200 px-8 py-6">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-2xl header-font font-bold text-gray-900 flex items-center gap-3">
                        <div class="w-10 h-10 rounded-lg primary-bg flex items-center justify-center">
                            <i class="fas fa-archive text-white"></i>
                        </div>
                        <span>Archive Management</span>
                    </h2>
                    <p class="text-gray-600 mt-1">Manage deleted accounts - restore or permanently delete</p>
                </div>
                <div class="flex items-center space-x-2 bg-gray-100 px-4 py-2 rounded-lg">
                    <i class="fas fa-archive text-[#203757]"></i>
                    <span class="text-sm font-medium text-gray-700">Total Archived:</span>
                    <span class="font-bold text-[#203757]"><?php echo $visible_archive_total; ?></span>
                </div>
            </div>
        </header>
        
        <main class="p-8 fade-in">
            <!-- Messages -->
            <?php if ($message): ?>
                <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded-lg mb-6 flex items-center">
                    <i class="fas fa-check-circle mr-2 text-green-600"></i>
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-lg mb-6 flex items-center">
                    <i class="fas fa-exclamation-triangle mr-2 text-red-600"></i>
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>
            
            <!-- Statistics Cards -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
                <!-- All Archives Card -->
                <div class="bg-white rounded-xl shadow-md p-6 card-hover <?php echo $type == 'all' ? 'ring-2' : ''; ?>" style="<?php echo $type == 'all' ? 'ring-color: #203757;' : ''; ?>">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">All Archives</p>
                            <p class="text-3xl font-bold text-gray-800 mt-2"><?php echo $visible_archive_total; ?></p>
                        </div>
                        <div class="w-12 h-12 rounded-full bg-gray-100 flex items-center justify-center">
                            <i class="fas fa-archive text-[#203757] text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-4">
                        <a href="?type=all" class="text-[#203757] hover:text-[#2d4b71] text-sm font-medium flex items-center">
                            View all <i class="fas fa-arrow-right ml-2 text-xs"></i>
                        </a>
                    </div>
                </div>
                
                <!-- Admin Archives Card -->
                <div class="bg-white rounded-xl shadow-md p-6 card-hover <?php echo $type == 'admin' ? 'ring-2' : ''; ?>" style="<?php echo $type == 'admin' ? 'ring-color: #203757;' : ''; ?>">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Admin Archives</p>
                            <p class="text-3xl font-bold text-gray-800 mt-2"><?php echo $archive_stats['admin_archives']; ?></p>
                        </div>
                        <div class="w-12 h-12 rounded-full bg-red-100 flex items-center justify-center">
                            <i class="fas fa-user-tie text-red-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-4">
                        <a href="?type=admin" class="text-red-600 hover:text-red-800 text-sm font-medium flex items-center">
                            View admins <i class="fas fa-arrow-right ml-2 text-xs"></i>
                        </a>
                    </div>
                </div>
                
                <!-- Cadet Archives Card -->
                <div class="bg-white rounded-xl shadow-md p-6 card-hover <?php echo $type == 'cadet' ? 'ring-2' : ''; ?>" style="<?php echo $type == 'cadet' ? 'ring-color: #203757;' : ''; ?>">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Cadet Archives</p>
                            <p class="text-3xl font-bold text-gray-800 mt-2"><?php echo $archive_stats['cadet_archives']; ?></p>
                        </div>
                        <div class="w-12 h-12 rounded-full bg-green-100 flex items-center justify-center">
                            <i class="fas fa-user-graduate text-green-600 text-xl"></i>
                        </div>
                    </div>
                    <div class="mt-4">
                        <a href="?type=cadet" class="text-green-600 hover:text-green-800 text-sm font-medium flex items-center">
                            View cadets <i class="fas fa-arrow-right ml-2 text-xs"></i>
                        </a>
                    </div>
                </div>
            </div>
            
            <!-- Bulk Actions Bar -->
            <div id="bulkActionsBar" class="bulk-actions-bar rounded-lg p-4 mb-6">
                <div class="flex items-center justify-between">
                    <div class="flex items-center space-x-4">
                        <span id="selectedCount" class="font-medium text-[#203757] bg-white px-3 py-1 rounded-full shadow-sm">0 accounts selected</span>
                        <div class="flex space-x-2">
                            <button id="bulkRestoreButton" type="button" onclick="submitBulkAction('restore')" disabled
                                    class="px-4 py-2 bg-green-400 text-white rounded-lg opacity-50 cursor-not-allowed transition-colors text-sm font-medium flex items-center gap-2">
                                <i class="fas fa-undo"></i>Restore Selected
                            </button>
                            <button id="bulkDeleteButton" type="button" onclick="submitBulkAction('delete')" disabled
                                    class="px-4 py-2 bg-red-400 text-white rounded-lg opacity-50 cursor-not-allowed transition-colors text-sm font-medium flex items-center gap-2">
                                <i class="fas fa-trash-alt"></i>Permanently Delete Selected
                            </button>
                        </div>
                    </div>
                    <button id="clearSelectionButton" type="button" onclick="clearSelection()" disabled
                            class="text-[#203757] font-medium text-sm flex items-center gap-1 opacity-50 cursor-not-allowed">
                        <i class="fas fa-times"></i> Clear Selection
                    </button>
                </div>
            </div>
            
            <!-- Archives Table -->
            <div class="bg-white rounded-xl shadow-md overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-200 bg-gray-50 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <h3 class="text-lg font-semibold text-gray-800 flex flex-wrap items-center gap-2">
                        <i class="fas fa-archive text-[#203757]"></i>
                        <?php 
                            echo $type == 'all' ? 'All Archived Accounts' : 
                                 ($type == 'admin' ? 'Archived Admin Accounts' : 'Archived Cadet Accounts');
                        ?>
                        <span class="text-sm font-normal text-gray-600 ml-2 bg-white px-2 py-1 rounded-full">
                            <?php echo $total_archives; ?> accounts
                        </span>
                    </h3>
                    
                    <!-- Search -->
                    <div class="w-full lg:w-auto">
                        <div class="relative lg:min-w-[18rem]">
                            <input type="text" id="archiveSearch" placeholder="Search archives..." 
                                   class="search-input w-full lg:w-72">
                        </div>
                    </div>
                </div>
                
                <div class="table-container">
                    <form id="bulkActionForm" method="POST">
                        <table class="archive-table">
                            <thead>
                                <tr>
                                    <th class="sticky-checkbox-header checkbox-cell">
                                        <input type="checkbox" id="selectAll" class="archive-table-checkbox rounded border-gray-300 text-[#203757] focus:ring-[#203757]">
                                    </th>
                                    <th class="account-name-cell">Account Name</th>
                                    <th>Role</th>
                                    <th>Date Deleted</th>
                                    <th>Reason</th>
                                </tr>
                            </thead>
                            <tbody id="archiveTableBody">
                                <?php if (empty($archives)): ?>
                                    <tr>
                                        <td colspan="5" class="px-6 py-12 text-center text-gray-500">
                                            <i class="fas fa-archive text-5xl mb-4 text-gray-300"></i>
                                            <p class="text-lg font-medium text-gray-700">No archived accounts found</p>
                                            <p class="text-sm mt-2 text-gray-500">
                                                <?php if ($type == 'all'): ?>
                                                    No accounts have been deleted yet.
                                                <?php else: ?>
                                                    No <?php echo $type; ?> accounts have been deleted yet.
                                                <?php endif; ?>
                                            </p>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($archives as $archive): ?>
                                        <?php 
                                            $account_type = isset($archive['account_type']) ? $archive['account_type'] : $type;
                                            $badge_class = $type == 'all' ? 
                                                ($archive['badge_class'] ?? 'type-' . $account_type) : 
                                                'type-' . $account_type;
                                            $type_label = $type == 'all' ? 
                                                ($archive['type_label'] ?? ucfirst($account_type)) : 
                                                ucfirst($account_type);
                                            
                                            // Format deleted date
                                            $deleted_date = date('M j, Y', strtotime($archive['deleted_at']));
                                            
                                            // Get account name
                                            $account_name = isset($archive['name']) ? $archive['name'] : 
                                                          (isset($archive['full_name']) ? $archive['full_name'] : 
                                                          (isset($archive['first_name']) ? $archive['first_name'] . ' ' . $archive['last_name'] : 'Unknown'));
                                            
                                            // Get initials for avatar
                                            $name_parts = explode(' ', $account_name);
                                            $initials = '';
                                            if (count($name_parts) >= 2) {
                                                $initials = strtoupper(substr($name_parts[0], 0, 1) . substr($name_parts[count($name_parts)-1], 0, 1));
                                            } else {
                                                $initials = strtoupper(substr($account_name, 0, 2));
                                            }
                                            
                                            $avatar_color = $account_type == 'admin' ? 'bg-gradient-to-r from-red-500 to-pink-500' : 'bg-gradient-to-r from-green-500 to-teal-500';
                                        ?>
                                        <tr class="archive-row table-row-hover" data-type="<?php echo $account_type; ?>" data-date="<?php echo $archive['deleted_at']; ?>">
                                            <td class="checkbox-cell">
                                                <input type="checkbox" name="selected_archives[]" 
                                                       value="<?php echo $archive['id'] . '|' . $account_type; ?>" 
                                                       class="archive-checkbox archive-table-checkbox rounded border-gray-300 text-[#203757] focus:ring-[#203757]">
                                            </td>
                                            <td class="account-name-cell">
                                                <div class="account-cell-content">
                                                    <div class="flex-shrink-0">
                                                        <div class="avatar-circle <?php echo $avatar_color; ?>">
                                                            <?php echo $initials; ?>
                                                        </div>
                                                    </div>
                                                    <div class="account-cell-text">
                                                        <div class="text-sm font-semibold text-gray-900">
                                                            <?php echo htmlspecialchars($account_name); ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <span class="badge <?php echo $badge_class; ?>">
                                                    <?php echo $type_label; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="info-cell-content">
                                                    <div class="text-sm text-gray-900 font-medium">
                                                        <?php echo $deleted_date; ?>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="reason-cell-content text-sm text-gray-700 leading-relaxed">
                                                    <?php if (!empty($archive['reason'])): ?>
                                                        "<?php echo htmlspecialchars($archive['reason']); ?>"
                                                    <?php else: ?>
                                                        <span class="text-gray-400 italic">No reason provided</span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </form>
                </div>
                
                <!-- Empty State (if no archives after search/filter) -->
                <div id="emptySearchState" class="hidden px-6 py-12 text-center text-gray-500">
                    <i class="fas fa-search text-5xl mb-4 text-gray-300"></i>
                    <p class="text-lg font-medium text-gray-700">No matching archives found</p>
                    <p class="text-sm mt-2 text-gray-500">Try adjusting your search</p>
                </div>
            </div>
        </main>
    </div>
    
   <!-- Bulk Restore Modal -->
<div id="bulkRestoreModal" class="fixed inset-0 modal-overlay overflow-y-auto h-full w-full hidden z-50">
    <div class="relative top-16 mx-auto p-5 w-full max-w-2xl modal-content">
        <div class="bg-white rounded-xl shadow-2xl overflow-hidden border border-gray-200">
            <div class="bg-gradient-to-r from-green-600 to-green-700 px-8 py-6">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-4">
                        <div class="flex items-center justify-center h-14 w-14 rounded-full bg-white/10 backdrop-blur-sm">
                            <i class="fas fa-undo text-white text-2xl"></i>
                        </div>
                        <div>
                            <h3 class="text-xl font-bold text-white">Restore Multiple Accounts</h3>
                            <p class="text-green-100 text-sm mt-1">Restore selected accounts from archives</p>
                        </div>
                    </div>
                    <button onclick="closeBulkRestoreModal()" class="text-white/80 hover:text-white transition-colors">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
            </div>
            
            <div class="p-8">
                <div class="text-center mb-6">
                    <div class="mx-auto flex items-center justify-center h-20 w-20 rounded-full bg-green-50 mb-4 border-4 border-green-100">
                        <i class="fas fa-archive text-green-600 text-3xl"></i>
                    </div>
                    <h4 class="text-lg font-semibold text-gray-900 mb-3" id="bulkRestoreTitle">
                        Confirm Bulk Restore
                    </h4>
                    <p class="text-gray-600 text-sm max-w-md mx-auto" id="bulkRestoreMessage">
                        You are about to restore <span id="bulkRestoreCountDisplay" class="font-bold text-green-600">0</span> account(s) from the archives.
                    </p>
                </div>
                
                <form method="POST" id="bulkRestoreForm" class="space-y-6">
                    <input type="hidden" name="bulk_restore" value="1">
                    
                    <div class="space-y-2">
                        <label class="block text-sm font-semibold text-gray-700 mb-2">
                            <i class="fas fa-info-circle text-green-600 mr-2"></i>
                            Restore Information
                        </label>
                        <div class="bg-green-50 rounded-xl p-5 border border-green-200">
                            <div class="flex items-start gap-3">
                                <i class="fas fa-undo text-green-600 text-lg mt-0.5"></i>
                                <div class="text-sm text-green-800">
                                    <p class="font-semibold mb-2">What happens when you restore accounts?</p>
                                    <ul class="space-y-2 list-disc list-inside text-green-700">
                                        <li>Accounts will be restored with <span class="font-semibold">'pending'</span> status</li>
                                        <li>They will reappear in their original tables</li>
                                        <li>All associated records and data are preserved</li>
                                        <li>Users will need to be approved again to access the system</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Selected Accounts Summary -->
                    <div class="space-y-2">
                        <label class="block text-sm font-semibold text-gray-700 mb-2">
                            <i class="fas fa-list-check text-green-600 mr-2"></i>
                            Selected Accounts
                        </label>
                        <div class="bg-gray-50 rounded-xl p-4 border border-gray-200 max-h-40 overflow-y-auto">
                            <div id="bulkRestoreSelectedList" class="text-sm text-gray-600 space-y-1">
                                Loading selected accounts...
                            </div>
                        </div>
                    </div>
                    
                    <!-- Important Notice -->
                    <div class="mt-6 p-5 bg-amber-50 rounded-xl border border-amber-200">
                        <div class="flex items-start gap-3">
                            <i class="fas fa-shield-alt text-amber-600 text-lg mt-0.5"></i>
                            <div class="text-sm text-amber-800">
                                <p class="font-semibold mb-2">Please Confirm</p>
                                <p>You are about to restore <span id="bulkRestoreFinalCount" class="font-bold">0</span> account(s) from the archives. These accounts will be restored with 'pending' status and will require approval before they can access the system.</p>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Action Buttons -->
                    <div class="flex gap-4 pt-6 border-t border-gray-200">
                        <button type="button" 
                                onclick="closeBulkRestoreModal()" 
                                class="flex-1 px-6 py-4 border-2 border-gray-300 text-gray-700 rounded-xl hover:bg-gray-50 transition-colors font-semibold text-base flex items-center justify-center gap-2">
                            <i class="fas fa-times"></i>
                            Cancel
                        </button>
                        <button type="submit" 
                                class="flex-1 px-6 py-4 bg-gradient-to-r from-green-600 to-green-700 text-white rounded-xl hover:from-green-700 hover:to-green-800 transition-all duration-200 font-semibold text-base flex items-center justify-center gap-2 shadow-lg hover:shadow-xl">
                            <i class="fas fa-undo"></i>
                            Restore Selected
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Bulk Delete Modal -->
<div id="bulkDeleteModal" class="fixed inset-0 modal-overlay overflow-y-auto h-full w-full hidden z-50">
    <div class="relative top-16 mx-auto p-5 w-full max-w-2xl modal-content">
        <div class="bg-white rounded-xl shadow-2xl overflow-hidden border border-gray-200">
            <div class="bg-gradient-to-r from-red-600 to-red-700 px-8 py-6">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-4">
                        <div class="flex items-center justify-center h-14 w-14 rounded-full bg-white/10 backdrop-blur-sm">
                            <i class="fas fa-trash-alt text-white text-2xl"></i>
                        </div>
                        <div>
                            <h3 class="text-xl font-bold text-white">Permanently Delete Multiple</h3>
                            <p class="text-red-100 text-sm mt-1">Permanently delete selected accounts from archives</p>
                        </div>
                    </div>
                    <button onclick="closeBulkDeleteModal()" class="text-white/80 hover:text-white transition-colors">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
            </div>
            
            <div class="p-8">
                <div class="text-center mb-6">
                    <div class="mx-auto flex items-center justify-center h-20 w-20 rounded-full bg-red-50 mb-4 border-4 border-red-100">
                        <i class="fas fa-exclamation-triangle text-red-600 text-3xl"></i>
                    </div>
                    <h4 class="text-lg font-semibold text-gray-900 mb-3" id="bulkDeleteTitle">
                        Warning: Permanent Deletion
                    </h4>
                    <p class="text-gray-600 text-sm max-w-md mx-auto" id="bulkDeleteMessage">
                        You are about to permanently delete <span id="bulkDeleteCountDisplay" class="font-bold text-red-600">0</span> account(s) from the archives.
                    </p>
                </div>
                
                <form method="POST" id="bulkDeleteForm" class="space-y-6">
                    <input type="hidden" name="bulk_delete" value="1">
                    
                    
                    <!-- Selected Accounts Summary -->
                    <div class="space-y-2">
                        <label class="block text-sm font-semibold text-gray-700 mb-2">
                            <i class="fas fa-list-check text-red-600 mr-2"></i>
                            Selected Accounts to Delete
                        </label>
                        <div class="bg-gray-50 rounded-xl p-4 border border-gray-200 max-h-40 overflow-y-auto">
                            <div id="bulkDeleteSelectedList" class="text-sm text-gray-600 space-y-1">
                                Loading selected accounts...
                            </div>
                        </div>
                    </div>
                    
                    <!-- Confirmation Checkbox -->
                    <div class="space-y-3">
                        <div class="flex items-start gap-3 p-4 bg-gray-50 rounded-xl border border-gray-200">
                            <input type="checkbox" id="confirmDeleteCheck" class="mt-1 w-5 h-5 rounded border-gray-300 text-red-600 focus:ring-red-500">
                            <label for="confirmDeleteCheck" class="text-sm text-gray-700 leading-relaxed">
                                I understand that this action is <span class="font-semibold text-red-600">permanent and irreversible</span>. The selected accounts and all associated data will be <span class="font-semibold">permanently deleted</span> from the system.
                            </label>
                        </div>
                    </div>
                    
                    <!-- Critical Notice -->
                    <div class="mt-6 p-5 bg-red-100 rounded-xl border border-red-300">
                        <div class="flex items-start gap-3">
                            <i class="fas fa-ban text-red-600 text-lg mt-0.5"></i>
                            <div class="text-sm text-red-800">
                                <p class="font-semibold mb-2">Final Warning</p>
                                <p>You are about to permanently delete <span id="bulkDeleteFinalCount" class="font-bold">0</span> account(s). This action <span class="font-semibold uppercase">cannot be reversed</span>. Please confirm that you want to proceed.</p>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Action Buttons -->
                    <div class="flex gap-4 pt-6 border-t border-gray-200">
                        <button type="button" 
                                onclick="closeBulkDeleteModal()" 
                                class="flex-1 px-6 py-4 border-2 border-gray-300 text-gray-700 rounded-xl hover:bg-gray-50 transition-colors font-semibold text-base flex items-center justify-center gap-2">
                            <i class="fas fa-times"></i>
                            Cancel
                        </button>
                        <button type="submit" 
                                id="confirmDeleteBtn"
                                class="flex-1 px-6 py-4 bg-gradient-to-r from-red-600 to-red-700 text-white rounded-xl hover:from-red-700 hover:to-red-800 transition-all duration-200 font-semibold text-base flex items-center justify-center gap-2 shadow-lg hover:shadow-xl opacity-50 cursor-not-allowed" 
                                disabled>
                            <i class="fas fa-trash-alt"></i>
                            Permanently Delete
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
    
    <script>
        // Selection Management
        let selectedCount = 0;
        
        function submitBulkAction(actionType) {
            const selectedCheckboxes = document.querySelectorAll('.archive-checkbox:checked');
            
            if (selectedCheckboxes.length === 0) {
                alert('Please select at least one account.');
                return;
            }
            
            if (actionType === 'restore') {
                showBulkRestoreModal();
            } else if (actionType === 'delete') {
                showBulkDeleteModal();
            }
        }
        
        function showBulkRestoreModal() {
            const selectedCount = document.querySelectorAll('.archive-checkbox:checked').length;
            if (selectedCount > 0) {
                document.getElementById('bulkRestoreCount').textContent = 
                    `Restore ${selectedCount} selected account(s)?`;
                document.getElementById('bulkRestoreModal').classList.remove('hidden');
            }
        }
        
        function showBulkDeleteModal() {
            const selectedCount = document.querySelectorAll('.archive-checkbox:checked').length;
            if (selectedCount > 0) {
                document.getElementById('bulkDeleteCount').textContent = 
                    `Permanently delete ${selectedCount} selected account(s)?`;
                document.getElementById('bulkDeleteModal').classList.remove('hidden');
            }
        }
        
        // Update the modal forms to include all selected checkboxes
        document.addEventListener('DOMContentLoaded', function() {
            // Add event listener for bulk restore form submission
            document.querySelector('#bulkRestoreModal form')?.addEventListener('submit', function(e) {
                // Make sure selected checkboxes are included
                const selectedCheckboxes = document.querySelectorAll('.archive-checkbox:checked');
                selectedCheckboxes.forEach(cb => {
                    const hiddenInput = document.createElement('input');
                    hiddenInput.type = 'hidden';
                    hiddenInput.name = 'selected_archives[]';
                    hiddenInput.value = cb.value;
                    this.appendChild(hiddenInput);
                });
            });
            
            // Add event listener for bulk delete form submission
            document.querySelector('#bulkDeleteModal form')?.addEventListener('submit', function(e) {
                // Make sure selected checkboxes are included
                const selectedCheckboxes = document.querySelectorAll('.archive-checkbox:checked');
                selectedCheckboxes.forEach(cb => {
                    const hiddenInput = document.createElement('input');
                    hiddenInput.type = 'hidden';
                    hiddenInput.name = 'selected_archives[]';
                    hiddenInput.value = cb.value;
                    this.appendChild(hiddenInput);
                });
            });
        });



        // Add this to your existing JavaScript section

// Function to populate selected accounts list
function populateSelectedAccountsList() {
    const selectedCheckboxes = document.querySelectorAll('.archive-checkbox:checked');
    const restoreList = document.getElementById('bulkRestoreSelectedList');
    const deleteList = document.getElementById('bulkDeleteSelectedList');
    const restoreCountDisplay = document.getElementById('bulkRestoreCountDisplay');
    const deleteCountDisplay = document.getElementById('bulkDeleteCountDisplay');
    const restoreFinalCount = document.getElementById('bulkRestoreFinalCount');
    const deleteFinalCount = document.getElementById('bulkDeleteFinalCount');
    
    const count = selectedCheckboxes.length;
    
    if (restoreCountDisplay) restoreCountDisplay.textContent = count;
    if (deleteCountDisplay) deleteCountDisplay.textContent = count;
    if (restoreFinalCount) restoreFinalCount.textContent = count;
    if (deleteFinalCount) deleteFinalCount.textContent = count;
    
    // Populate restore list
    if (restoreList) {
        restoreList.innerHTML = '';
        selectedCheckboxes.forEach((checkbox, index) => {
            const row = checkbox.closest('tr');
            if (row) {
                const accountName = row.querySelector('.text-sm.font-semibold.text-gray-900')?.textContent || 'Unknown Account';
                const accountType = row.querySelector('.badge')?.textContent || 'Unknown Type';
                const div = document.createElement('div');
                div.className = 'flex items-center gap-2 py-1 border-b border-gray-100 last:border-0';
                div.innerHTML = `
                    <span class="w-6 h-6 rounded-full ${accountType.includes('Admin') ? 'bg-red-100' : 'bg-green-100'} flex items-center justify-center text-xs font-bold ${accountType.includes('Admin') ? 'text-red-600' : 'text-green-600'}">
                        ${index + 1}
                    </span>
                    <span class="font-medium">${accountName}</span>
                    <span class="text-xs px-2 py-0.5 rounded-full ${accountType.includes('Admin') ? 'bg-red-100 text-red-700' : 'bg-green-100 text-green-700'}">${accountType}</span>
                `;
                restoreList.appendChild(div);
            }
        });
    }
    
    // Populate delete list
    if (deleteList) {
        deleteList.innerHTML = '';
        selectedCheckboxes.forEach((checkbox, index) => {
            const row = checkbox.closest('tr');
            if (row) {
                const accountName = row.querySelector('.text-sm.font-semibold.text-gray-900')?.textContent || 'Unknown Account';
                const accountType = row.querySelector('.badge')?.textContent || 'Unknown Type';
                const div = document.createElement('div');
                div.className = 'flex items-center gap-2 py-1 border-b border-gray-100 last:border-0';
                div.innerHTML = `
                    <span class="w-6 h-6 rounded-full bg-red-100 flex items-center justify-center text-xs font-bold text-red-600">
                        ${index + 1}
                    </span>
                    <span class="font-medium">${accountName}</span>
                    <span class="text-xs px-2 py-0.5 rounded-full ${accountType.includes('Admin') ? 'bg-red-100 text-red-700' : 'bg-green-100 text-green-700'}">${accountType}</span>
                `;
                deleteList.appendChild(div);
            }
        });
    }
}

// Override showBulkRestoreModal to include account list
function showBulkRestoreModal() {
    const selectedCount = document.querySelectorAll('.archive-checkbox:checked').length;
    if (selectedCount > 0) {
        populateSelectedAccountsList();
        document.getElementById('bulkRestoreModal').classList.remove('hidden');
    }
}

// Override showBulkDeleteModal to include account list and reset confirmation
function showBulkDeleteModal() {
    const selectedCount = document.querySelectorAll('.archive-checkbox:checked').length;
    if (selectedCount > 0) {
        populateSelectedAccountsList();
        
        // Reset confirmation checkbox
        const confirmCheck = document.getElementById('confirmDeleteCheck');
        const confirmBtn = document.getElementById('confirmDeleteBtn');
        if (confirmCheck) {
            confirmCheck.checked = false;
        }
        if (confirmBtn) {
            confirmBtn.disabled = true;
            confirmBtn.classList.add('opacity-50', 'cursor-not-allowed');
        }
        
        document.getElementById('bulkDeleteModal').classList.remove('hidden');
    }
}

// Add confirmation checkbox handler
document.addEventListener('DOMContentLoaded', function() {
    const confirmCheck = document.getElementById('confirmDeleteCheck');
    const confirmBtn = document.getElementById('confirmDeleteBtn');
    
    if (confirmCheck && confirmBtn) {
        confirmCheck.addEventListener('change', function() {
            if (this.checked) {
                confirmBtn.disabled = false;
                confirmBtn.classList.remove('opacity-50', 'cursor-not-allowed');
            } else {
                confirmBtn.disabled = true;
                confirmBtn.classList.add('opacity-50', 'cursor-not-allowed');
            }
        });
    }
});
        
        function updateSelection() {
            const checkboxes = document.querySelectorAll('.archive-checkbox:checked');
            selectedCount = checkboxes.length;
            
            const selectedCountSpan = document.getElementById('selectedCount');
            const bulkRestoreButton = document.getElementById('bulkRestoreButton');
            const bulkDeleteButton = document.getElementById('bulkDeleteButton');
            const clearSelectionButton = document.getElementById('clearSelectionButton');
            
            selectedCountSpan.textContent = selectedCount + ' accounts selected';
            
            bulkRestoreButton.disabled = selectedCount === 0;
            bulkRestoreButton.classList.toggle('bg-green-600', selectedCount > 0);
            bulkRestoreButton.classList.toggle('hover:bg-green-700', selectedCount > 0);
            bulkRestoreButton.classList.toggle('bg-green-400', selectedCount === 0);
            bulkRestoreButton.classList.toggle('opacity-50', selectedCount === 0);
            bulkRestoreButton.classList.toggle('cursor-not-allowed', selectedCount === 0);
            
            bulkDeleteButton.disabled = selectedCount === 0;
            bulkDeleteButton.classList.toggle('bg-red-600', selectedCount > 0);
            bulkDeleteButton.classList.toggle('hover:bg-red-700', selectedCount > 0);
            bulkDeleteButton.classList.toggle('bg-red-400', selectedCount === 0);
            bulkDeleteButton.classList.toggle('opacity-50', selectedCount === 0);
            bulkDeleteButton.classList.toggle('cursor-not-allowed', selectedCount === 0);
            
            clearSelectionButton.disabled = selectedCount === 0;
            clearSelectionButton.classList.toggle('hover:text-[#2d4b71]', selectedCount > 0);
            clearSelectionButton.classList.toggle('opacity-50', selectedCount === 0);
            clearSelectionButton.classList.toggle('cursor-not-allowed', selectedCount === 0);
            
            // Update bulk modal counts
            document.getElementById('bulkRestoreCount').textContent = 
                'Restore ' + selectedCount + ' selected account(s)?';
            document.getElementById('bulkDeleteCount').textContent = 
                'Permanently delete ' + selectedCount + ' selected account(s)?';
            
            document.querySelectorAll('.archive-row').forEach(row => {
                const checkbox = row.querySelector('.archive-checkbox');
                const isChecked = checkbox && checkbox.checked;
                row.querySelectorAll('td').forEach(td => {
                    td.style.backgroundColor = isChecked ? '#fecaca' : '';
                    td.style.borderBottomColor = isChecked ? '#ef4444' : '';
                });
            });
        }
        
        function clearSelection() {
            document.querySelectorAll('.archive-checkbox').forEach(cb => cb.checked = false);
            document.getElementById('selectAll').checked = false;
            selectedCount = 0;
            updateSelection();
        }
        
        // Select All functionality
        document.getElementById('selectAll').addEventListener('change', function(e) {
            const checkboxes = document.querySelectorAll('.archive-checkbox');
            checkboxes.forEach(cb => cb.checked = e.target.checked);
            updateSelection();
        });
        
        // Individual checkbox changes
        document.addEventListener('change', function(e) {
            if (e.target.classList.contains('archive-checkbox')) {
                updateSelection();
                
                // Update select all checkbox
                const totalCheckboxes = document.querySelectorAll('.archive-checkbox').length;
                const checkedCheckboxes = document.querySelectorAll('.archive-checkbox:checked').length;
                document.getElementById('selectAll').checked = totalCheckboxes === checkedCheckboxes;
                document.getElementById('selectAll').indeterminate = checkedCheckboxes > 0 && checkedCheckboxes < totalCheckboxes;
            }
        });
        
        updateSelection();
        
        // Search functionality
        document.getElementById('archiveSearch').addEventListener('input', function(e) {
            const searchTerm = e.target.value.toLowerCase();
            const rows = document.querySelectorAll('.archive-row');
            let visibleRows = 0;
            
            rows.forEach(row => {
                const rowText = row.textContent.toLowerCase();
                if (rowText.includes(searchTerm)) {
                    row.style.display = '';
                    visibleRows++;
                } else {
                    row.style.display = 'none';
                }
            });
            
            // Show/hide empty state
            const emptyState = document.getElementById('emptySearchState');
            const tableBody = document.getElementById('archiveTableBody');
            
            if (visibleRows === 0 && searchTerm !== '') {
                tableBody.style.display = 'none';
                emptyState.classList.remove('hidden');
            } else {
                tableBody.style.display = '';
                emptyState.classList.add('hidden');
            }
            
            clearSelection();
        });
        
        // Modal Functions
        function closeBulkRestoreModal() {
            document.getElementById('bulkRestoreModal').classList.add('hidden');
        }
        
        function closeBulkDeleteModal() {
            document.getElementById('bulkDeleteModal').classList.add('hidden');
        }
        
        // Close modals when clicking outside
        window.onclick = function(event) {
            const modals = ['bulkRestoreModal', 'bulkDeleteModal'];
            modals.forEach(modalId => {
                const modal = document.getElementById(modalId);
                if (event.target == modal) {
                    modal.classList.add('hidden');
                }
            });
        }
        
        // Auto-refresh archive stats every 30 seconds
        setTimeout(() => {
            window.location.reload();
        }, 30000);
    </script>
</body>
</html>
