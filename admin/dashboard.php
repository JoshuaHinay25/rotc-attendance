<?php
// dashboard.php - Cleaned and Detailed Dashboard
require_once '../config/database.php';
require_once '../includes/auth_check.php';
require_once 'archive_functions.php';
require_once '../includes/event_status_helper.php';
require_once '../includes/attendance_status_helper.php';

// Check if admin is logged in and account is approved
requireAdminLogin();
validateSessionTimeout();
checkAccountStatus();
ensureEventStatusesAreCurrent($pdo);

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is admin
if (!isset($_SESSION['admin_id']) || empty($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit();
}

// Get current admin info
$stmt = $pdo->prepare("SELECT * FROM admins WHERE id = ?");
$stmt->execute([$_SESSION['admin_id']]);
$current_admin = $stmt->fetch();

// Get archive statistics
$archiveStats = getArchiveStats();
$approvedCadetFilter = "c.is_archived = 0 AND c.status = 'approved'";
$attendanceEligibleEventFilter = "e.deleted_at IS NULL AND e.status IN ('ongoing', 'completed')";
$attendanceStatusExpr = rotcBuildUnifiedAttendanceStatusSql('eas', 'excuse');
$chart_events_count = isset($_GET['chart_events']) ? intval($_GET['chart_events']) : 5;
if (!in_array($chart_events_count, [1, 3, 5], true)) {
    $chart_events_count = 5;
}

try {
   
    $adminStats = $pdo->query("
        SELECT 
            COUNT(*) as total_admins,
            COALESCE(SUM(CASE WHEN account_status = 'approved' THEN 1 ELSE 0 END), 0) as approved_admins,
            COALESCE(SUM(CASE WHEN account_status = 'pending' THEN 1 ELSE 0 END), 0) as pending_admins,
            COALESCE(SUM(CASE WHEN account_status = 'denied' THEN 1 ELSE 0 END), 0) as denied_admins
        FROM admins
    ")->fetch(PDO::FETCH_ASSOC);
    
    $cadetStats = $pdo->query("
        SELECT 
            COALESCE(SUM(CASE WHEN is_archived = 0 THEN 1 ELSE 0 END), 0) as total_active,
            COALESCE(SUM(CASE WHEN status = 'approved' AND is_archived = 0 THEN 1 ELSE 0 END), 0) as approved_count,
            COALESCE(SUM(CASE WHEN status = 'pending' AND is_archived = 0 THEN 1 ELSE 0 END), 0) as pending_count,
            COALESCE(SUM(CASE WHEN status = 'denied' AND is_archived = 0 THEN 1 ELSE 0 END), 0) as denied_count,
            COALESCE(SUM(CASE WHEN is_archived = 1 THEN 1 ELSE 0 END), 0) as archived_count,
            COUNT(DISTINCT CASE WHEN platoon IS NOT NULL AND platoon != '' AND is_archived = 0 THEN platoon END) as total_platoons,
            COUNT(DISTINCT CASE WHEN company IS NOT NULL AND company != '' AND is_archived = 0 THEN company END) as total_companies
        FROM cadet_accounts
    ")->fetch(PDO::FETCH_ASSOC);
    
    $eventStats = $pdo->query("
        SELECT 
            COALESCE(COUNT(*), 0) as total_events,
            COALESCE(SUM(CASE WHEN status = 'scheduled' AND deleted_at IS NULL THEN 1 ELSE 0 END), 0) as scheduled,
            COALESCE(SUM(CASE WHEN status = 'ongoing' AND deleted_at IS NULL THEN 1 ELSE 0 END), 0) as ongoing,
            COALESCE(SUM(CASE WHEN status = 'completed' AND deleted_at IS NULL THEN 1 ELSE 0 END), 0) as completed,
            COALESCE(SUM(CASE WHEN status = 'cancelled' AND deleted_at IS NULL THEN 1 ELSE 0 END), 0) as cancelled,
            COALESCE(SUM(CASE WHEN deleted_at IS NOT NULL THEN 1 ELSE 0 END), 0) as draft,
            COALESCE(SUM(CASE WHEN event_date = CURDATE() AND deleted_at IS NULL THEN 1 ELSE 0 END), 0) as today,
            COALESCE(SUM(CASE WHEN event_date > CURDATE() AND deleted_at IS NULL THEN 1 ELSE 0 END), 0) as upcoming
        FROM events
    ")->fetch(PDO::FETCH_ASSOC);
    
    $announcementStats = $pdo->query("
        SELECT 
            COUNT(*) as total,
            COALESCE(SUM(CASE WHEN status = 'published' AND (expires_at IS NULL OR expires_at >= NOW()) THEN 1 ELSE 0 END), 0) as active,
            COALESCE(SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END), 0) as draft,
            COALESCE(SUM(CASE WHEN status = 'expired' OR (status = 'published' AND expires_at < NOW()) THEN 1 ELSE 0 END), 0) as expired
        FROM announcements
    ")->fetch(PDO::FETCH_ASSOC);
    
    $attendanceStats = $pdo->query("
        SELECT 
            COUNT(*) as total_records,
            COALESCE(SUM(CASE WHEN $attendanceStatusExpr = 'present' THEN 1 ELSE 0 END), 0) as present,
            COALESCE(SUM(CASE WHEN $attendanceStatusExpr = 'late' THEN 1 ELSE 0 END), 0) as late,
            COALESCE(SUM(CASE WHEN $attendanceStatusExpr = 'absent' THEN 1 ELSE 0 END), 0) as absent,
            COALESCE(SUM(CASE WHEN $attendanceStatusExpr = 'excuse' THEN 1 ELSE 0 END), 0) as excused,
            COUNT(DISTINCT e.id) as events_with_attendance
        FROM events e
        CROSS JOIN cadet_accounts c
        LEFT JOIN event_attendance_summary eas ON e.id = eas.event_id AND c.id = eas.cadet_id
        WHERE $attendanceEligibleEventFilter AND $approvedCadetFilter
    ")->fetch(PDO::FETCH_ASSOC);
    
    // Calculate total expected attendances and attendance rate
    $totalExpected = (int) ($attendanceStats['total_records'] ?? 0);
    $totalAttended = $attendanceStats['present'] + $attendanceStats['late'];
    $attendanceRate = $totalExpected > 0 ? round(($totalAttended / $totalExpected) * 100, 2) : 0;
    
    // ==================== TODAY'S ATTENDANCE ====================
    $todayAttendance = $pdo->query("
        SELECT COUNT(DISTINCT CASE WHEN $attendanceStatusExpr IN ('present', 'late') THEN eas.cadet_id END)
        FROM event_attendance_summary eas
        JOIN events e ON eas.event_id = e.id
        JOIN cadet_accounts c ON eas.cadet_id = c.id
        WHERE e.event_date = CURDATE()
          AND $attendanceEligibleEventFilter
          AND c.is_archived = 0
          AND c.status = 'approved'
    ")->fetchColumn() ?: 0;

    $recentAttendance = $pdo->query("
        SELECT 
            c.first_name, c.last_name, c.email, c.company, c.platoon,
            e.event_name, e.event_date, e.start_time, e.end_time,
            eas.check_in_time,
            eas.check_out_time,
            NULLIF(eas.check_in_status, '') AS raw_check_in_status,
            NULLIF(eas.check_out_status, '') AS raw_check_out_status,
            eas.is_late_check_in,
            eas.is_early_check_out,
            COALESCE(eas.updated_at, eas.check_out_time, eas.check_in_time) AS activity_time
        FROM event_attendance_summary eas
        JOIN cadet_accounts c ON eas.cadet_id = c.id
        JOIN events e ON eas.event_id = e.id
        WHERE (
                eas.check_in_time IS NOT NULL
                OR eas.check_out_time IS NOT NULL
                OR COALESCE(NULLIF(eas.check_in_status, ''), '') IN ('excuse', 'excused')
                OR COALESCE(NULLIF(eas.check_out_status, ''), '') IN ('excuse', 'excused')
            )
          AND c.is_archived = 0
          AND c.status = 'approved'
          AND e.deleted_at IS NULL
        ORDER BY COALESCE(eas.updated_at, eas.check_out_time, eas.check_in_time) DESC, eas.id DESC
        LIMIT 10
    ")->fetchAll(PDO::FETCH_ASSOC);
    $recentAttendance = array_map(static function(array $record): array {
        return rotcNormalizeAttendanceDisplayRecord($record);
    }, $recentAttendance);
    
    // ==================== EVENT ATTENDANCE OVERVIEW ====================
    $eventChartStmt = $pdo->prepare("
        SELECT 
            e.id,
            e.event_name,
            e.event_date,
            DATE_FORMAT(e.event_date, '%b %d, %Y') as formatted_date,
            COUNT(DISTINCT c.id) as total_cadets,
            SUM(CASE WHEN $attendanceStatusExpr IN ('present', 'late') THEN 1 ELSE 0 END) as attended_count,
            SUM(CASE WHEN $attendanceStatusExpr = 'absent' THEN 1 ELSE 0 END) as absent_count,
            SUM(CASE WHEN $attendanceStatusExpr = 'excuse' THEN 1 ELSE 0 END) as excuse_count,
            ROUND(
                (SUM(CASE WHEN $attendanceStatusExpr IN ('present', 'late') THEN 1 ELSE 0 END) / COUNT(DISTINCT c.id)) * 100,
                1
            ) as attendance_percentage
        FROM events e
        CROSS JOIN cadet_accounts c
        LEFT JOIN event_attendance_summary eas ON e.id = eas.event_id AND c.id = eas.cadet_id
        WHERE e.deleted_at IS NULL
          AND c.is_archived = 0
          AND c.status = 'approved'
          AND e.event_date <= CURDATE()
        GROUP BY e.id, e.event_name, e.event_date
        ORDER BY e.event_date DESC
        LIMIT :limit
    ");
    $eventChartStmt->bindValue(':limit', $chart_events_count, PDO::PARAM_INT);
    $eventChartStmt->execute();
    $eventChartData = $eventChartStmt->fetchAll(PDO::FETCH_ASSOC);
    
    // ==================== RECENT ACTIVITY ====================
    $attendanceActivityRows = $pdo->query("
        SELECT 
            CONCAT(c.first_name, ' ', c.last_name) as cadet_name,
            e.event_name,
            e.event_date,
            e.start_time,
            e.end_time,
            eas.check_in_time,
            eas.check_out_time,
            NULLIF(eas.check_in_status, '') AS raw_check_in_status,
            NULLIF(eas.check_out_status, '') AS raw_check_out_status,
            eas.is_late_check_in,
            eas.is_early_check_out,
            COALESCE(eas.updated_at, eas.check_out_time, eas.check_in_time) as activity_time
        FROM event_attendance_summary eas
        JOIN cadet_accounts c ON eas.cadet_id = c.id
        JOIN events e ON eas.event_id = e.id
        WHERE (
                eas.check_in_time IS NOT NULL
                OR eas.check_out_time IS NOT NULL
                OR COALESCE(NULLIF(eas.check_in_status, ''), '') IN ('excuse', 'excused')
                OR COALESCE(NULLIF(eas.check_out_status, ''), '') IN ('excuse', 'excused')
            )
          AND c.is_archived = 0
          AND c.status = 'approved'
          AND e.deleted_at IS NULL
        ORDER BY COALESCE(eas.updated_at, eas.check_out_time, eas.check_in_time) DESC, eas.id DESC
        LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);

    $recentActivity = [];
    $attendanceActivities = array_map(static function(array $row): array {
        $row = rotcNormalizeAttendanceDisplayRecord($row);
        $statusLabel = $row['attendance_status_label'] ?? 'Absent';
        $statusNote = trim((string) ($row['attendance_status_note'] ?? ''));

        return [
            'type' => 'attendance',
            'name' => $row['cadet_name'] ?? 'Unknown Cadet',
            'action' => 'Attendance updated for ' . ($row['event_name'] ?? 'event'),
            'timestamp' => $row['activity_time'],
            'details' => $statusNote !== '' ? ($statusLabel . ': ' . $statusNote) : $statusLabel,
        ];
    }, $attendanceActivityRows);

    $activitySources = [
        $pdo->query("
            SELECT 
                'cadet' as type,
                CONCAT(first_name, ' ', last_name) as name,
                'Account created' as action,
                created_at as timestamp,
                status as details
            FROM cadet_accounts 
            WHERE created_at IS NOT NULL AND is_archived = 0
            ORDER BY created_at DESC
            LIMIT 5
        ")->fetchAll(PDO::FETCH_ASSOC),
        $pdo->query("
            SELECT 
                'event' as type,
                event_name as name,
                CONCAT('Event ', status) as action,
                created_at as timestamp,
                location as details
            FROM events 
            WHERE created_at IS NOT NULL AND deleted_at IS NULL
            ORDER BY created_at DESC
            LIMIT 5
        ")->fetchAll(PDO::FETCH_ASSOC),
        $attendanceActivities,
        $pdo->query("
            SELECT 
                'announcement' as type,
                title as name,
                'Announcement published' as action,
                published_at as timestamp,
                target_audience as details
            FROM announcements 
            WHERE published_at IS NOT NULL
              AND status = 'published'
            ORDER BY published_at DESC
            LIMIT 5
        ")->fetchAll(PDO::FETCH_ASSOC)
    ];

    foreach ($activitySources as $rows) {
        $recentActivity = array_merge($recentActivity, $rows);
    }

    usort($recentActivity, function($a, $b) {
        return strtotime($b['timestamp']) <=> strtotime($a['timestamp']);
    });
    $recentActivity = array_slice($recentActivity, 0, 5);
    
} catch (PDOException $e) {
    error_log("Dashboard Error: " . $e->getMessage());
    
    // Default values on error
    $adminStats = ['total_admins' => 0, 'approved_admins' => 0, 'pending_admins' => 0];
    $cadetStats = ['total_active' => 0, 'approved_count' => 0, 'pending_count' => 0, 
                   'denied_count' => 0, 'archived_count' => 0, 'total_platoons' => 0, 'total_companies' => 0];
    $eventStats = ['total_events' => 0, 'scheduled' => 0, 'ongoing' => 0, 'completed' => 0, 'today' => 0, 'upcoming' => 0];
    $announcementStats = ['total' => 0, 'active' => 0, 'draft' => 0, 'expired' => 0];
    $attendanceStats = ['total_records' => 0, 'present' => 0, 'late' => 0, 'absent' => 0, 'excused' => 0];
    $attendanceRate = 0;
    $todayAttendance = 0;
    $recentAttendance = [];
    $eventChartData = [];
    $recentActivity = [];
}

$pageTitle = "Dashboard";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | ROTC Attendance System</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: #f3f4f6; }
        
        /* Sidebar */
        .sidebar { transition: all 0.3s ease; }
        .sidebar.collapsed { width: 70px; }
        .sidebar.collapsed .sidebar-text { display: none; }
        .main-content { transition: all 0.3s ease; }
        
        /* Cards */
        .card {
            background: white;
            border-radius: 20px;
            padding: 1.5rem;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
        }
        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1);
        }
        
        /* Progress Bar */
        .progress-bar {
            height: 8px;
            border-radius: 4px;
            background: #e5e7eb;
            overflow: hidden;
        }
        .progress-fill {
            height: 100%;
            transition: width 0.3s ease;
        }
        
        /* Status Badges */
        .badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .badge-success { background: #d1fae5; color: #065f46; }
        .badge-warning { background: #fed7aa; color: #92400e; }
        .badge-danger { background: #fee2e2; color: #991b1b; }
        .badge-info { background: #dbeafe; color: #1e40af; }
        .badge-purple { background: #ede9fe; color: #5b21b6; }
        
        /* Charts */
        .chart-container {
            position: relative;
            height: 300px;
            width: 100%;
        }
        .chart-header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            margin-bottom: 1rem;
        }
        .chart-filter-select {
            border: 1px solid #e5e7eb;
            border-radius: 9999px;
            background: #fff;
            padding: 0.5rem 0.95rem;
            font-size: 0.8125rem;
            font-weight: 600;
            color: #374151;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }
        .chart-filter-select:hover {
            border-color: #3b82f6;
        }
        .chart-filter-select:focus {
            outline: none;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12);
        }
        /* Avatar */
        .avatar {
            width: 40px;
            height: 40px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 14px;
            flex-shrink: 0;
        }
        .equal-card {
            height: 420px;
            display: flex;
            flex-direction: column;
            min-height: 0;
        }
        .equal-card .chart-container {
            flex: 1;
            min-height: 0;
            height: auto;
        }
        .compact-list {
            flex: 1;
            overflow-y: auto;
            padding-right: 0.25rem;
        }
        .compact-list::-webkit-scrollbar {
            width: 6px;
        }
        .compact-list::-webkit-scrollbar-thumb {
            background: #d1d5db;
            border-radius: 999px;
        }
        .compact-avatar {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            font-size: 12px;
        }
        
        /* Tables */
        .table-row-hover:hover { background-color: rgba(59, 130, 246, 0.05); }
        
        /* Utilities */
        .text-gradient {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        
        /* New Table Styles */
        .status-badge {
            padding: 0.375rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 0.375rem;
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
        }
        
        .unit-tag {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            padding: 0.25rem 0.5rem;
            border-radius: 0.375rem;
            font-size: 0.75rem;
            font-weight: 500;
        }
        
        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        
        .fa-spin {
            animation: spin 1s linear infinite;
        }
        
        .cursor-wait {
            cursor: wait;
        }
        
        .opacity-50 {
            opacity: 0.5;
        }
    </style>
</head>
<body class="bg-gray-50">
    
    <?php include 'dashboard_header.php'; ?>
    
    <!-- Main Content -->
    <div class="main-content ml-72 min-h-screen" id="mainContent">
        <?php include 'includes/dashboard_topbar.php'; ?>
        
        <main class="p-8">
            <!-- Welcome Section -->
            <div class="mb-8 flex flex-col md:flex-row md:items-center md:justify-between">
                <div>
                    <h1 class="text-3xl font-bold text-gray-900">
                        Welcome back, <span class="text-gradient"><?php echo htmlspecialchars($current_admin['full_name'] ?? 'Admin'); ?></span>!
                    </h1>
                    <p class="text-gray-600 mt-1">Here's what's happening with your ROTC system today.</p>
                </div>
                <div class="mt-4 md:mt-0 text-right">
                    <p class="text-lg font-semibold text-gray-900"><?php echo date('l, F j, Y'); ?></p>
                    <p class="text-sm text-gray-600"><?php echo date('g:i A'); ?></p>
                </div>
            </div>
            
            <!-- Key Metrics Cards -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-8">
                
                <!-- Total Users Card -->
                <div class="card">
                    <div class="flex items-center justify-between mb-4">
                        <div class="w-12 h-12 rounded-xl bg-blue-100 flex items-center justify-center">
                            <i class="fas fa-users text-blue-600 text-xl"></i>
                        </div>
                        <span class="badge badge-success">
                            <i class="fas fa-user-check mr-1"></i> 
                            <?php echo $cadetStats['approved_count'] + $adminStats['approved_admins']; ?> active
                        </span>
                    </div>
                    <h3 class="text-3xl font-bold text-gray-900">
                        <?php echo number_format($cadetStats['total_active'] + $adminStats['total_admins']); ?>
                    </h3>
                    <p class="text-gray-600 text-sm mt-1">Total System Users</p>
                    <div class="mt-4 flex items-center gap-4 text-xs text-gray-500">
                        <span><i class="fas fa-circle text-blue-500 mr-1"></i> <?php echo $cadetStats['approved_count']; ?> Cadets</span>
                        <span><i class="fas fa-circle text-green-500 mr-1"></i> <?php echo $adminStats['approved_admins']; ?> Admins</span>
                    </div>
                </div>
                
                <!-- Events Card -->
                <div class="card">
                    <div class="flex items-center justify-between mb-4">
                        <div class="w-12 h-12 rounded-xl bg-orange-100 flex items-center justify-center">
                            <i class="fas fa-calendar-alt text-orange-600 text-xl"></i>
                        </div>
                        <span class="badge badge-purple">
                            <i class="fas fa-play mr-1"></i> <?php echo $eventStats['ongoing']; ?> ongoing
                        </span>
                    </div>
                    <h3 class="text-3xl font-bold text-gray-900"><?php echo number_format($eventStats['total_events']); ?></h3>
                    <p class="text-gray-600 text-sm mt-1">Total Events</p>
                </div>
                
                <!-- Announcements Card -->
                <div class="card">
                    <div class="flex items-center justify-between mb-4">
                        <div class="w-12 h-12 rounded-xl bg-purple-100 flex items-center justify-center">
                            <i class="fas fa-bullhorn text-purple-600 text-xl"></i>
                        </div>
                        <span class="badge badge-info">
                            <i class="fas fa-bullhorn mr-1"></i> <?php echo $announcementStats['active']; ?> published
                        </span>
                    </div>
                    <h3 class="text-3xl font-bold text-gray-900"><?php echo number_format($announcementStats['total']); ?></h3>
                    <p class="text-gray-600 text-sm mt-1">Total Announcements</p>
                </div>
            </div>
            
            <!-- Event Overview & Recent Activity -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
                <div class="card equal-card">
                    <div class="chart-header">
                        <h3 class="text-lg font-semibold text-gray-900">Event Attendance Overview</h3>
                        <form method="GET" action="">
                            <select name="chart_events" class="chart-filter-select" onchange="this.form.submit()">
                                <option value="1" <?php echo $chart_events_count === 1 ? 'selected' : ''; ?>>Last 1 Event</option>
                                <option value="3" <?php echo $chart_events_count === 3 ? 'selected' : ''; ?>>Last 3 Events</option>
                                <option value="5" <?php echo $chart_events_count === 5 ? 'selected' : ''; ?>>Last 5 Events</option>
                            </select>
                        </form>
                    </div>
                    <div class="chart-container">
                        <canvas id="eventOverviewChart"></canvas>
                    </div>
                    <?php $latestEventOverview = !empty($eventChartData) ? $eventChartData[0] : null; ?>
                    <?php if ($latestEventOverview): ?>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mt-5">
                        <div class="p-3 bg-gray-50 rounded-lg">
                            <p class="text-xs text-gray-500">Latest Event</p>
                            <p class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($latestEventOverview['event_name']); ?></p>
                        </div>
                        <div class="p-3 bg-green-50 rounded-lg">
                            <p class="text-xs text-green-700">Attended</p>
                            <p class="text-sm font-semibold text-green-800">
                                <?php echo (int)$latestEventOverview['attended_count']; ?> / <?php echo (int)$latestEventOverview['total_cadets']; ?>
                            </p>
                        </div>
                        <div class="p-3 bg-blue-50 rounded-lg">
                            <p class="text-xs text-blue-700">Attendance Rate</p>
                            <p class="text-sm font-semibold text-blue-800"><?php echo (float)$latestEventOverview['attendance_percentage']; ?>%</p>
                        </div>
                        <div class="p-3 bg-purple-50 rounded-lg">
                            <p class="text-xs text-purple-700">Excused</p>
                            <p class="text-sm font-semibold text-purple-800"><?php echo (int)$latestEventOverview['excuse_count']; ?></p>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Recent Activity -->
                <div class="card equal-card">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="text-lg font-semibold text-gray-900">Recent Activity</h3>
                        <span class="badge badge-info">
                            <i class="fas fa-sync-alt mr-1"></i> Live Feed
                        </span>
                    </div>
                    
                    <?php if (!empty($recentActivity)): ?>
                    <div class="compact-list space-y-3">
                        <?php foreach ($recentActivity as $activity): 
                            $typeConfig = [
                                'cadet' => ['bg' => 'green', 'icon' => 'user-graduate'],
                                'event' => ['bg' => 'orange', 'icon' => 'calendar-alt'],
                                'attendance' => ['bg' => 'blue', 'icon' => 'check-circle'],
                                'announcement' => ['bg' => 'purple', 'icon' => 'bullhorn']
                            ];
                            $config = $typeConfig[$activity['type']] ?? ['bg' => 'gray', 'icon' => 'circle'];
                        ?>
                        <div class="flex items-start gap-3 pb-3 border-b border-gray-100 last:border-0">
                            <div class="avatar compact-avatar bg-<?php echo $config['bg']; ?>-100 text-<?php echo $config['bg']; ?>-600">
                                <i class="fas fa-<?php echo $config['icon']; ?>"></i>
                            </div>
                            <div class="flex-1 min-w-0">
                                <p class="text-sm font-medium text-gray-900 truncate"><?php echo htmlspecialchars($activity['name']); ?></p>
                                <p class="text-xs text-gray-600"><?php echo htmlspecialchars($activity['action']); ?></p>
                                <?php if (!empty($activity['details'])): ?>
                                <p class="text-xs text-gray-500 mt-1"><?php echo htmlspecialchars($activity['details']); ?></p>
                                <?php endif; ?>
                            </div>
                            <span class="text-xs text-gray-500 whitespace-nowrap">
                                <?php 
                                    $timestamp = strtotime($activity['timestamp']);
                                    $diff = time() - $timestamp;
                                    if ($diff < 60) echo 'Just now';
                                    elseif ($diff < 3600) echo floor($diff / 60) . ' min ago';
                                    elseif ($diff < 86400) echo floor($diff / 3600) . ' hours ago';
                                    else echo date('M j', $timestamp);
                                ?>
                            </span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <p class="text-gray-500 text-center py-8 flex-1 flex items-center justify-center">No recent activity</p>
                    <?php endif; ?>
                </div>
                
            </div>
            
            <!-- Recent Attendance Records - IMPROVED DESIGN -->
            <div class="card">
                <div class="flex items-center justify-between mb-6">
                    <div class="flex items-center gap-3">
                        <h3 class="text-lg font-semibold text-gray-900">Recent Attendance Updates</h3>
                        <span class="badge badge-info">
                            <i class="fas fa-clock mr-1"></i> Last 10 Records
                        </span>
                    </div>
                    <div class="flex items-center gap-3">
                        <button onclick="refreshRecentCheckins(event)" class="text-sm text-gray-500 hover:text-gray-700 transition-colors" title="Refresh">
                            <i class="fas fa-sync-alt"></i>
                        </button>
                        <a href="reports.php" class="inline-flex items-center gap-2 text-sm bg-blue-50 text-blue-600 hover:bg-blue-100 px-4 py-2 rounded-lg transition-all">
                            <span>View Full Report</span>
                            <i class="fas fa-arrow-right text-xs"></i>
                        </a>
                    </div>
                </div>
                
                <?php if (!empty($recentAttendance)): ?>
                <div class="overflow-x-auto rounded-xl border border-gray-100">
                    <table class="w-full min-w-[1000px]">
                        <thead>
                            <tr class="bg-gradient-to-r from-gray-50 to-gray-100/50">
                                <th class="px-6 py-4 text-left">
                                    <div class="flex items-center gap-2 text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        <i class="fas fa-user-graduate text-gray-400"></i>
                                        <span>Cadet Information</span>
                                    </div>
                                </th>
                                <th class="px-6 py-4 text-left">
                                    <div class="flex items-center gap-2 text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        <i class="fas fa-calendar-alt text-gray-400"></i>
                                        <span>Event Details</span>
                                    </div>
                                </th>
                                <th class="px-6 py-4 text-left">
                                    <div class="flex items-center gap-2 text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        <i class="fas fa-building text-gray-400"></i>
                                        <span>Unit</span>
                                    </div>
                                </th>
                                <th class="px-6 py-4 text-left">
                                    <div class="flex items-center gap-2 text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        <i class="fas fa-clock text-gray-400"></i>
                                        <span>Latest Activity</span>
                                    </div>
                                </th>
                                <th class="px-6 py-4 text-left">
                                    <div class="flex items-center gap-2 text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                        <i class="fas fa-tag text-gray-400"></i>
                                        <span>Status</span>
                                    </div>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <?php foreach ($recentAttendance as $index => $record): ?>
                            <tr class="group hover:bg-blue-50/30 transition-all duration-200 <?php echo $index % 2 == 0 ? 'bg-white' : 'bg-gray-50/30'; ?>">
                                <!-- Cadet Information -->
                                <td class="px-6 py-4">
                                    <div class="flex items-center gap-3">
                                        <div class="avatar compact-avatar bg-gradient-to-br from-blue-100 to-indigo-100 text-blue-600 group-hover:scale-110 transition-transform">
                                            <?php 
                                            $initials = strtoupper(substr($record['first_name'], 0, 1) . substr($record['last_name'], 0, 1));
                                            ?>
                                            <span class="font-semibold"><?php echo $initials; ?></span>
                                        </div>
                                        <div>
                                            <div class="font-medium text-gray-900 group-hover:text-blue-600 transition-colors">
                                                <?php echo htmlspecialchars($record['first_name'] . ' ' . $record['last_name']); ?>
                                            </div>
                                            <div class="flex items-center gap-2 mt-1">
                                                <span class="text-xs bg-gray-100 text-gray-600 px-2 py-0.5 rounded-full">
                                                    <?php echo htmlspecialchars($record['email']); ?>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                
                                <!-- Event Details -->
                                <td class="px-6 py-4">
                                    <div class="space-y-1">
                                        <div class="font-medium text-gray-900 flex items-center gap-2">
                                            <i class="fas fa-calendar-check text-gray-400 text-xs"></i>
                                            <span><?php echo htmlspecialchars($record['event_name']); ?></span>
                                        </div>
                                        <div class="flex items-center gap-2 text-xs text-gray-500">
                                            <i class="far fa-calendar"></i>
                                            <span><?php echo date('M j, Y', strtotime($record['event_date'])); ?></span>
                                        </div>
                                    </div>
                                </td>
                                
                                <!-- Unit Information -->
                                <td class="px-6 py-4">
                                    <div class="space-y-1">
                                        <?php if (!empty($record['company']) || !empty($record['platoon'])): ?>
                                            <div class="flex items-center gap-2">
                                                <?php if (!empty($record['company'])): ?>
                                                <span class="unit-tag bg-purple-50 text-purple-700">
                                                    <i class="fas fa-building text-xs"></i>
                                                    <?php echo htmlspecialchars($record['company']); ?>
                                                </span>
                                                <?php endif; ?>
                                                <?php if (!empty($record['platoon'])): ?>
                                                <span class="unit-tag bg-indigo-50 text-indigo-700">
                                                    <i class="fas fa-users text-xs"></i>
                                                    <?php echo htmlspecialchars($record['platoon']); ?>
                                                </span>
                                                <?php endif; ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-xs text-gray-400">—</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                
                                <!-- Latest Activity -->
                                <td class="px-6 py-4">
                                    <?php if (!empty($record['activity_time'])): ?>
                                    <div class="space-y-1">
                                        <div class="font-mono text-sm font-medium text-gray-900">
                                            <?php echo date('g:i A', strtotime($record['activity_time'])); ?>
                                        </div>
                                        <div class="text-xs text-gray-500">
                                            <?php 
                                            $activityTime = strtotime($record['activity_time']);
                                            $now = time();
                                            $diff = $now - $activityTime;
                                            
                                            if ($diff < 60) {
                                                echo 'Just now';
                                            } elseif ($diff < 3600) {
                                                echo floor($diff / 60) . ' minutes ago';
                                            } elseif ($diff < 86400) {
                                                echo floor($diff / 3600) . ' hours ago';
                                            } else {
                                                echo date('M j, g:i A', $activityTime);
                                            }
                                            ?>
                                        </div>
                                    </div>
                                    <?php else: ?>
                                    <span class="text-gray-400">—</span>
                                    <?php endif; ?>
                                </td>
                                
                                <!-- Status -->
                                <td class="px-6 py-4">
                                    <?php
                                    $status = $record['attendance_status'] ?? 'absent';
                                    $statusConfig = [
                                        'present' => ['bg' => 'bg-emerald-100', 'text' => 'text-emerald-700', 'icon' => 'check-circle', 'label' => 'Present'],
                                        'late' => ['bg' => 'bg-amber-100', 'text' => 'text-amber-700', 'icon' => 'clock', 'label' => 'Late'],
                                        'incomplete' => ['bg' => 'bg-orange-100', 'text' => 'text-orange-700', 'icon' => 'hourglass-half', 'label' => 'Incomplete'],
                                        'absent' => ['bg' => 'bg-rose-100', 'text' => 'text-rose-700', 'icon' => 'times-circle', 'label' => 'Absent'],
                                        'excuse' => ['bg' => 'bg-sky-100', 'text' => 'text-sky-700', 'icon' => 'file-excel', 'label' => 'Excused']
                                    ];
                                    $config = $statusConfig[$status] ?? $statusConfig['absent'];
                                    ?>
                                    <div class="space-y-1">
                                        <span class="status-badge <?php echo $config['bg']; ?> <?php echo $config['text']; ?>">
                                            <i class="fas fa-<?php echo $config['icon']; ?>"></i>
                                            <span><?php echo $config['label']; ?></span>
                                        </span>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Table Footer with Summary -->
                <div class="mt-4 flex items-center justify-between text-sm text-gray-500 px-2">
                    <div class="flex flex-wrap items-center gap-4">
                        <?php
                        $presentCount = count(array_filter($recentAttendance, function($record) { 
                            return ($record['attendance_status'] ?? '') === 'present'; 
                        }));
                        $lateCount = count(array_filter($recentAttendance, function($record) { 
                            return ($record['attendance_status'] ?? '') === 'late'; 
                        }));
                        $incompleteCount = count(array_filter($recentAttendance, function($record) { 
                            return ($record['attendance_status'] ?? '') === 'incomplete'; 
                        }));
                        $absentCount = count(array_filter($recentAttendance, function($record) { 
                            return ($record['attendance_status'] ?? '') === 'absent'; 
                        }));
                        $excusedCount = count(array_filter($recentAttendance, function($record) { 
                            return ($record['attendance_status'] ?? '') === 'excuse'; 
                        }));
                        ?>
                        <span><i class="fas fa-check-circle text-emerald-500 mr-1"></i> Present: <span class="font-medium text-gray-900"><?php echo $presentCount; ?></span></span>
                        <span><i class="fas fa-clock text-amber-500 mr-1"></i> Late: <span class="font-medium text-gray-900"><?php echo $lateCount; ?></span></span>
                        <span><i class="fas fa-hourglass-half text-orange-500 mr-1"></i> Incomplete: <span class="font-medium text-gray-900"><?php echo $incompleteCount; ?></span></span>
                        <span><i class="fas fa-times-circle text-rose-500 mr-1"></i> Absent: <span class="font-medium text-gray-900"><?php echo $absentCount; ?></span></span>
                        <span><i class="fas fa-file-excel text-sky-500 mr-1"></i> Excused: <span class="font-medium text-gray-900"><?php echo $excusedCount; ?></span></span>
                    </div>
                    <div>
                        <span class="text-xs text-gray-400">Last updated: <?php echo date('g:i:s A'); ?></span>
                    </div>
                </div>
                
                <?php else: ?>
                <div class="text-center py-16 bg-gray-50/50 rounded-xl border-2 border-dashed border-gray-200">
                    <div class="w-20 h-20 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-4">
                        <i class="fas fa-calendar-check text-3xl text-gray-400"></i>
                    </div>
                    <p class="text-gray-500 font-medium">No recent attendance updates</p>
                    <p class="text-sm text-gray-400 mt-1">Attendance changes will appear here when cadets are processed for events</p>
                </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const getChartPalette = function() {
                if (window.RotcAdminTheme && typeof window.RotcAdminTheme.getChartPalette === 'function') {
                    return window.RotcAdminTheme.getChartPalette();
                }

                const isDark = document.body && document.body.classList.contains('admin-theme-dark');
                return isDark
                    ? {
                        legendText: '#d7e2f4',
                        mutedText: '#93a8c5',
                        grid: 'rgba(148, 163, 184, 0.16)',
                        xGrid: 'rgba(148, 163, 184, 0.08)',
                        tooltipBackground: 'rgba(6, 15, 27, 0.94)',
                        tooltipBorder: 'rgba(45, 212, 191, 0.18)',
                        tooltipText: '#e6eefb'
                    }
                    : {
                        legendText: '#334155',
                        mutedText: '#64748b',
                        grid: 'rgba(15, 23, 42, 0.08)',
                        xGrid: 'rgba(15, 23, 42, 0.03)',
                        tooltipBackground: 'rgba(255, 255, 255, 0.96)',
                        tooltipBorder: 'rgba(148, 163, 184, 0.22)',
                        tooltipText: '#0f172a'
                    };
            };

            const applyChartTheme = function(chart) {
                const palette = getChartPalette();

                chart.options.plugins.legend.labels.color = palette.legendText;
                chart.options.plugins.tooltip.backgroundColor = palette.tooltipBackground;
                chart.options.plugins.tooltip.borderColor = palette.tooltipBorder;
                chart.options.plugins.tooltip.borderWidth = 1;
                chart.options.plugins.tooltip.titleColor = palette.tooltipText;
                chart.options.plugins.tooltip.bodyColor = palette.tooltipText;
                chart.options.scales.x.ticks = Object.assign({}, chart.options.scales.x.ticks, {
                    color: palette.mutedText
                });
                chart.options.scales.x.grid = Object.assign({}, chart.options.scales.x.grid, {
                    color: palette.xGrid
                });
                chart.options.scales.y.ticks = Object.assign({}, chart.options.scales.y.ticks, {
                    color: palette.mutedText
                });
                chart.options.scales.y.grid = Object.assign({}, chart.options.scales.y.grid, {
                    color: palette.grid
                });
                chart.options.scales.y.title = Object.assign({}, chart.options.scales.y.title, {
                    color: palette.legendText
                });
            };
            
            // Event Attendance Overview Chart
            const eventOverviewCtx = document.getElementById('eventOverviewChart')?.getContext('2d');
            if (eventOverviewCtx) {
                const eventOverviewRows = <?php echo json_encode(array_values($eventChartData), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;
                const orderedRows = eventOverviewRows.slice().reverse();

                const eventLabels = orderedRows.map(function(row) {
                    return `${row.event_name} (${row.formatted_date})`;
                });
                const attendedData = orderedRows.map(function(row) {
                    return Number(row.attended_count || 0);
                });
                const absentData = orderedRows.map(function(row) {
                    return Number(row.absent_count || 0);
                });
                const excusedData = orderedRows.map(function(row) {
                    return Number(row.excuse_count || 0);
                });
                const totalCadetsData = orderedRows.map(function(row) {
                    return Number(row.total_cadets || 0);
                });
                const attendancePercentageData = orderedRows.map(function(row) {
                    return Number(row.attendance_percentage || 0);
                });

                const eventOverviewChart = new Chart(eventOverviewCtx, {
                    type: 'bar',
                    data: {
                        labels: eventLabels,
                        datasets: [
                            {
                                label: 'Attended',
                                data: attendedData,
                                backgroundColor: 'rgba(16, 185, 129, 0.82)',
                                borderColor: '#10b981',
                                borderWidth: 1,
                                borderRadius: 6,
                                barPercentage: 0.7,
                                categoryPercentage: 0.8
                            },
                            {
                                label: 'Absent',
                                data: absentData,
                                backgroundColor: 'rgba(239, 68, 68, 0.82)',
                                borderColor: '#ef4444',
                                borderWidth: 1,
                                borderRadius: 6,
                                barPercentage: 0.7,
                                categoryPercentage: 0.8
                            },
                            {
                                label: 'Excused',
                                data: excusedData,
                                backgroundColor: 'rgba(59, 130, 246, 0.82)',
                                borderColor: '#3b82f6',
                                borderWidth: 1,
                                borderRadius: 6,
                                barPercentage: 0.7,
                                categoryPercentage: 0.8
                            },
                            {
                                label: 'Attendance %',
                                data: attendancePercentageData,
                                type: 'line',
                                borderColor: '#8b5cf6',
                                backgroundColor: 'transparent',
                                borderWidth: 3,
                                pointBackgroundColor: '#8b5cf6',
                                pointBorderColor: '#ffffff',
                                pointBorderWidth: 2,
                                pointRadius: 5,
                                pointHoverRadius: 7,
                                tension: 0.3,
                                yAxisID: 'y1'
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'top',
                                labels: {
                                    usePointStyle: true,
                                    padding: 16
                                }
                            },
                            tooltip: {
                                mode: 'index',
                                intersect: false,
                                callbacks: {
                                    label: function(context) {
                                        const label = context.dataset.label || '';
                                        const value = context.raw || 0;

                                        if (label === 'Attendance %') {
                                            return `${label}: ${value}%`;
                                        }

                                        const totalCadets = totalCadetsData[context.dataIndex] || 0;
                                        const percentage = totalCadets > 0 ? ((value / totalCadets) * 100).toFixed(1) : 0;
                                        return `${label}: ${value} (${percentage}% of cadets)`;
                                    }
                                }
                            }
                        },
                        scales: {
                            x: {
                                grid: { display: false },
                                ticks: {}
                            },
                            y: {
                                beginAtZero: true,
                                grid: { color: 'rgba(0, 0, 0, 0.05)' },
                                ticks: {},
                                title: { display: true, text: 'Number of Cadets' }
                            },
                            y1: {
                                beginAtZero: true,
                                max: 100,
                                position: 'right',
                                grid: { drawOnChartArea: false },
                                title: { display: true, text: 'Attendance Rate (%)' }
                            }
                        }
                    }
                });

                applyChartTheme(eventOverviewChart);
                eventOverviewChart.update('none');

                window.addEventListener('admin-theme-change', function() {
                    applyChartTheme(eventOverviewChart);
                    eventOverviewChart.update('none');
                });
            }
        });

        // Refresh function for recent check-ins
        function refreshRecentCheckins(event) {
            // Add a spinning animation to the refresh icon
            const refreshBtn = event.currentTarget;
            const icon = refreshBtn.querySelector('i');
            icon.classList.add('fa-spin');
            
            // Disable the button temporarily
            refreshBtn.disabled = true;
            refreshBtn.classList.add('opacity-50', 'cursor-wait');
            
            // Simulate refresh (in a real implementation, you'd make an AJAX call)
            setTimeout(() => {
                // Remove spinning animation and re-enable button
                icon.classList.remove('fa-spin');
                refreshBtn.disabled = false;
                refreshBtn.classList.remove('opacity-50', 'cursor-wait');
                
                // Optional: Show a success message
                const originalHtml = refreshBtn.innerHTML;
                refreshBtn.innerHTML = '<i class="fas fa-check"></i>';
                setTimeout(() => {
                    refreshBtn.innerHTML = originalHtml;
                }, 1000);
            }, 1000);
        }
    </script>
</body>
</html>

