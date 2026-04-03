<?php
$fetchNotificationRow = static function (string $sql, array $params = []) use ($pdo) {
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row !== false ? $row : null;
    } catch (Throwable $e) {
        error_log('Topbar notification query failed: ' . $e->getMessage());
        return null;
    }
};

$fetchNotificationValue = static function (string $sql, array $params = []) use ($fetchNotificationRow) {
    $row = $fetchNotificationRow($sql, $params);
    if (!$row) {
        return 0;
    }

    return (int) array_values($row)[0];
};

$formatRelativeNotificationTime = static function (?string $datetime, string $fallback = 'Needs attention'): string {
    if (empty($datetime)) {
        return $fallback;
    }

    $timestamp = strtotime($datetime);
    if ($timestamp === false) {
        return $fallback;
    }

    $diff = time() - $timestamp;

    if ($diff < 0) {
        $futureDiff = abs($diff);
        if ($futureDiff < 3600) {
            return 'In ' . max(1, (int) floor($futureDiff / 60)) . ' min';
        }
        if ($futureDiff < 86400) {
            return 'Later today';
        }
        return date('M j, g:i A', $timestamp);
    }

    if ($diff < 60) {
        return 'Just now';
    }
    if ($diff < 3600) {
        return floor($diff / 60) . ' min ago';
    }
    if ($diff < 86400) {
        return floor($diff / 3600) . ' hr ago';
    }
    if ($diff < 604800) {
        return floor($diff / 86400) . ' day' . ($diff >= 172800 ? 's' : '') . ' ago';
    }

    return date('M j, Y', $timestamp);
};

$formatUpcomingNotificationTime = static function (?string $eventDate, ?string $eventTime): string {
    if (empty($eventDate) || empty($eventTime)) {
        return 'Upcoming event';
    }

    $timestamp = strtotime($eventDate . ' ' . $eventTime);
    if ($timestamp === false) {
        return 'Upcoming event';
    }

    $dateKey = date('Y-m-d', $timestamp);
    $todayKey = date('Y-m-d');
    $tomorrowKey = date('Y-m-d', strtotime('+1 day'));

    if ($dateKey === $todayKey) {
        return 'Today, ' . date('g:i A', $timestamp);
    }
    if ($dateKey === $tomorrowKey) {
        return 'Tomorrow, ' . date('g:i A', $timestamp);
    }

    return date('M j, g:i A', $timestamp);
};

$currentTopbarPage = basename($_SERVER['PHP_SELF']);
$topbarAdminId = (int) ($_SESSION['admin_id'] ?? 0);
$topbarSettings = $topbarAdminId > 0 ? getAdminSettings($pdo, $topbarAdminId) : adminSettingsDefaults();

// Get admin profile picture, full name, and email
$topbarAdminProfilePicture = null;
$topbarAdminFullName = $_SESSION['admin_name'] ?? 'Admin';
$topbarAdminEmail = $_SESSION['admin_email'] ?? 'admin@example.com';
if ($topbarAdminId > 0) {
    try {
        $stmt = $pdo->prepare("SELECT profile_picture, full_name, email FROM admins WHERE id = ?");
        $stmt->execute([$topbarAdminId]);
        $adminData = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($adminData) {
            $topbarAdminProfilePicture = $adminData['profile_picture'];
            $topbarAdminFullName = $adminData['full_name'];
            $topbarAdminEmail = $adminData['email'];
        }
    } catch (Exception $e) {
        error_log("Error fetching admin data: " . $e->getMessage());
    }
}
$notificationsEnabledCount = (int) $topbarSettings['notify_pending_admins']
    + (int) $topbarSettings['notify_pending_cadets']
    + (int) $topbarSettings['notify_pending_excuses']
    + (int) $topbarSettings['notify_events']
    + (int) $topbarSettings['notify_announcements'];
$notificationsArePaused = $notificationsEnabledCount === 0;

$dashboardNotifications = [];

$pendingAdminsTotal = isset($adminStats['pending_admins'])
    ? (int) $adminStats['pending_admins']
    : $fetchNotificationValue("SELECT COUNT(*) AS total FROM admins WHERE account_status = 'pending'");

if ((int) $topbarSettings['notify_pending_admins'] === 1 && $pendingAdminsTotal > 0) {
    $latestPendingAdmin = $fetchNotificationRow("
        SELECT MAX(created_at) AS latest_created
        FROM admins
        WHERE account_status = 'pending'
    ");

    $dashboardNotifications[] = [
        'id' => 'pending-admins-' . $pendingAdminsTotal . '-' . ($latestPendingAdmin['latest_created'] ?? 'none'),
        'href' => 'admins.php?account_status=pending',
        'icon' => 'user-tie',
        'icon_bg' => 'bg-amber-100',
        'icon_text' => 'text-amber-600',
        'title' => $pendingAdminsTotal . ' pending admin approval' . ($pendingAdminsTotal === 1 ? '' : 's'),
        'message' => 'Review admin accounts waiting for approval.',
        'time' => $formatRelativeNotificationTime($latestPendingAdmin['latest_created'] ?? null, 'Needs review'),
        'sort_at' => $latestPendingAdmin['latest_created'] ?? date('Y-m-d H:i:s'),
    ];
}

$pendingCadetsTotal = isset($cadetStats['pending_count'])
    ? (int) $cadetStats['pending_count']
    : $fetchNotificationValue("
        SELECT COUNT(*) AS total
        FROM cadet_accounts
        WHERE status = 'pending' AND is_archived = 0
    ");

if ((int) $topbarSettings['notify_pending_cadets'] === 1 && $pendingCadetsTotal > 0) {
    $latestPendingCadet = $fetchNotificationRow("
        SELECT MAX(created_at) AS latest_created
        FROM cadet_accounts
        WHERE status = 'pending' AND is_archived = 0
    ");

    $dashboardNotifications[] = [
        'id' => 'pending-cadets-' . $pendingCadetsTotal . '-' . ($latestPendingCadet['latest_created'] ?? 'none'),
        'href' => 'cadets.php?status=pending',
        'icon' => 'user-graduate',
        'icon_bg' => 'bg-emerald-100',
        'icon_text' => 'text-emerald-600',
        'title' => $pendingCadetsTotal . ' pending cadet approval' . ($pendingCadetsTotal === 1 ? '' : 's'),
        'message' => 'Open cadet accounts that still need approval.',
        'time' => $formatRelativeNotificationTime($latestPendingCadet['latest_created'] ?? null, 'Needs review'),
        'sort_at' => $latestPendingCadet['latest_created'] ?? date('Y-m-d H:i:s'),
    ];
}

$pendingExcusesTotal = isset($pending_count)
    ? (int) $pending_count
    : $fetchNotificationValue("
        SELECT COUNT(*) AS total
        FROM cadet_excuses
        WHERE status = 'pending' AND (is_archived IS NULL OR is_archived = 0)
    ");

if ((int) $topbarSettings['notify_pending_excuses'] === 1 && $pendingExcusesTotal > 0) {
    $latestPendingExcuse = $fetchNotificationRow("
        SELECT MAX(created_at) AS latest_created
        FROM cadet_excuses
        WHERE status = 'pending' AND (is_archived IS NULL OR is_archived = 0)
    ");

    $dashboardNotifications[] = [
        'id' => 'pending-excuses-' . $pendingExcusesTotal . '-' . ($latestPendingExcuse['latest_created'] ?? 'none'),
        'href' => 'excuse_management.php?status=pending',
        'icon' => 'file-signature',
        'icon_bg' => 'bg-blue-100',
        'icon_text' => 'text-blue-600',
        'title' => $pendingExcusesTotal . ' pending excuse request' . ($pendingExcusesTotal === 1 ? '' : 's'),
        'message' => 'Review submitted excuse requests that need a decision.',
        'time' => $formatRelativeNotificationTime($latestPendingExcuse['latest_created'] ?? null, 'Needs review'),
        'sort_at' => $latestPendingExcuse['latest_created'] ?? date('Y-m-d H:i:s'),
    ];
}

$todayEventsTotal = isset($eventStats['today'])
    ? (int) $eventStats['today']
    : $fetchNotificationValue("
        SELECT COUNT(*) AS total
        FROM events
        WHERE deleted_at IS NULL AND event_date = CURDATE()
    ");

if ((int) $topbarSettings['notify_events'] === 1 && $todayEventsTotal > 0) {
    $dashboardNotifications[] = [
        'id' => 'today-events-' . $todayEventsTotal . '-' . date('Y-m-d'),
        'href' => 'events.php?action=list&date=' . rawurlencode(date('Y-m-d')),
        'icon' => 'calendar-day',
        'icon_bg' => 'bg-violet-100',
        'icon_text' => 'text-violet-600',
        'title' => $todayEventsTotal . ' event' . ($todayEventsTotal === 1 ? '' : 's') . ' scheduled today',
        'message' => 'Check today\'s event lineup and attendance activity.',
        'time' => 'Today',
        'sort_at' => date('Y-m-d 23:59:59'),
    ];
}

if ((int) $topbarSettings['notify_events'] === 1) {
    $nextEvent = $fetchNotificationRow("
        SELECT id, event_name, event_date, start_time, status
        FROM events
        WHERE deleted_at IS NULL
          AND status IN ('scheduled', 'ongoing')
          AND (
                status = 'ongoing'
                OR TIMESTAMP(event_date, start_time) >= NOW()
          )
        ORDER BY
            CASE WHEN status = 'ongoing' THEN 0 ELSE 1 END,
            event_date ASC,
            start_time ASC
        LIMIT 1
    ");

    if ($nextEvent) {
        $dashboardNotifications[] = [
            'id' => 'next-event-' . $nextEvent['id'] . '-' . ($nextEvent['status'] ?? 'scheduled'),
            'href' => 'events.php?action=list&date=' . rawurlencode($nextEvent['event_date']) . '&status=' . rawurlencode($nextEvent['status']),
            'icon' => 'calendar-alt',
            'icon_bg' => 'bg-indigo-100',
            'icon_text' => 'text-indigo-600',
            'title' => ($nextEvent['status'] === 'ongoing' ? 'Ongoing event: ' : 'Next event: ') . $nextEvent['event_name'],
            'message' => 'Open event details and attendance monitoring.',
            'time' => $formatUpcomingNotificationTime($nextEvent['event_date'] ?? null, $nextEvent['start_time'] ?? null),
            'sort_at' => ($nextEvent['event_date'] ?? date('Y-m-d')) . ' ' . ($nextEvent['start_time'] ?? '00:00:00'),
        ];
    }
}

if ((int) $topbarSettings['notify_announcements'] === 1) {
    $latestAnnouncement = $fetchNotificationRow("
        SELECT id, title, published_at, priority
        FROM announcements
        WHERE status = 'published'
          AND published_at IS NOT NULL
          AND published_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
          AND (expires_at IS NULL OR expires_at >= NOW())
        ORDER BY published_at DESC
        LIMIT 1
    ");

    if ($latestAnnouncement) {
        $dashboardNotifications[] = [
            'id' => 'announcement-' . $latestAnnouncement['id'] . '-' . ($latestAnnouncement['published_at'] ?? 'none'),
            'href' => 'announcements.php',
            'icon' => 'bullhorn',
            'icon_bg' => 'bg-rose-100',
            'icon_text' => 'text-rose-600',
            'title' => 'Announcement published',
            'message' => $latestAnnouncement['title'],
            'time' => $formatRelativeNotificationTime($latestAnnouncement['published_at'] ?? null, 'Recently published'),
            'sort_at' => $latestAnnouncement['published_at'] ?? date('Y-m-d H:i:s'),
        ];
    }
}

usort($dashboardNotifications, static function (array $left, array $right): int {
    return strcmp($right['sort_at'], $left['sort_at']);
});

$notificationCardCount = count($dashboardNotifications);
?>
<!-- Top Bar -->
<header class="admin-topbar bg-white shadow-sm border-b border-gray-200 px-8 py-4">
    <div class="flex items-center justify-between">
        <div>
            <h2 class="text-2xl font-bold text-gray-800"><?php echo isset($pageTitle) ? $pageTitle : 'Admin Panel'; ?></h2>
        </div>
        
        <div class="flex items-center space-x-4">
            <!-- Notifications -->
            <div class="relative">
                <button
                    id="notificationsButton"
                    type="button"
                    onclick="toggleNotifications(event)"
                    class="p-2 text-gray-600 hover:text-blue-600 relative transition-colors"
                    aria-haspopup="true"
                    aria-expanded="false"
                >
                    <i class="fas fa-bell text-xl"></i>
                    <span
                        id="notificationsUnreadBadge"
                        class="absolute -top-1 -right-1 min-w-[1.25rem] h-5 px-1 rounded-full bg-red-500 text-white text-[11px] font-bold flex items-center justify-center <?php echo $notificationCardCount > 0 ? '' : 'hidden'; ?>"
                    >
                        <?php echo $notificationCardCount > 9 ? '9+' : $notificationCardCount; ?>
                    </span>
                </button>
                
                <div
                    id="notificationsDropdown"
                    class="absolute right-0 mt-2 w-96 max-w-[calc(100vw-2rem)] bg-white rounded-2xl shadow-2xl border border-gray-200 hidden z-50 overflow-hidden"
                >
                    <div class="px-5 py-4 border-b border-gray-100 flex items-start justify-between gap-4">
                        <div>
                            <h3 class="text-sm font-semibold text-gray-900">Notifications</h3>
                            <p id="notificationsSummaryText" class="text-xs text-gray-500 mt-1">
                                <?php if ($notificationCardCount > 0): ?>
                                    <?php echo $notificationCardCount; ?> unread notification<?php echo $notificationCardCount === 1 ? '' : 's'; ?>
                                <?php else: ?>
                                    <?php echo $notificationsArePaused ? 'Notifications are paused' : 'No new notifications'; ?>
                                <?php endif; ?>
                            </p>
                        </div>
                        <?php if ($notificationCardCount > 0): ?>
                        <button
                            id="markAllNotificationsButton"
                            type="button"
                            class="text-xs font-semibold text-blue-600 hover:text-blue-700 whitespace-nowrap"
                        >
                            Mark all read
                        </button>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($dashboardNotifications)): ?>
                    <div id="notificationsList" class="max-h-[26rem] overflow-y-auto p-3 space-y-2">
                        <?php foreach ($dashboardNotifications as $notification): ?>
                        <a
                            href="<?php echo htmlspecialchars($notification['href']); ?>"
                            class="notification-entry block rounded-xl px-4 py-4 transition-all hover:bg-gray-50"
                            data-notification-id="<?php echo htmlspecialchars($notification['id'], ENT_QUOTES, 'UTF-8'); ?>"
                            data-notification-sort="<?php echo htmlspecialchars($notification['sort_at'], ENT_QUOTES, 'UTF-8'); ?>"
                        >
                            <div class="flex items-start gap-3">
                                <div class="w-10 h-10 rounded-xl flex items-center justify-center <?php echo $notification['icon_bg']; ?> <?php echo $notification['icon_text']; ?>">
                                    <i class="fas fa-<?php echo htmlspecialchars($notification['icon']); ?>"></i>
                                </div>
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-start justify-between gap-3">
                                        <p class="text-sm font-semibold text-gray-900 leading-5"><?php echo htmlspecialchars($notification['title']); ?></p>
                                        <span data-notification-unread-dot class="inline-flex items-center gap-1 text-[11px] font-semibold text-blue-600 whitespace-nowrap">
                                            <span class="w-2 h-2 rounded-full bg-blue-500"></span>
                                            New
                                        </span>
                                    </div>
                                    <p class="text-sm text-gray-600 mt-1 leading-5"><?php echo htmlspecialchars($notification['message']); ?></p>
                                    <div class="flex items-center justify-between mt-3">
                                        <span class="text-xs text-gray-500"><?php echo htmlspecialchars($notification['time']); ?></span>
                                        <span class="text-xs font-semibold text-blue-600">Open</span>
                                    </div>
                                </div>
                            </div>
                        </a>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <div class="px-6 py-10 text-center">
                        <div class="mx-auto w-14 h-14 rounded-full bg-gray-100 text-gray-400 flex items-center justify-center mb-4">
                            <i class="fas fa-bell-slash text-xl"></i>
                        </div>
                        <p class="text-sm font-medium text-gray-700">
                            <?php echo $notificationsArePaused ? 'Notifications are paused' : 'No notifications right now'; ?>
                        </p>
                        <p class="text-xs text-gray-500 mt-1">
                            <?php echo $notificationsArePaused
                                ? 'Turn notification categories back on from Settings whenever you want them to reappear here.'
                                : 'New approvals, excuses, events, and announcements will appear here.'; ?>
                        </p>
                        <?php if ($notificationsArePaused): ?>
                        <a href="settings.php#notifications" class="mt-4 inline-flex items-center gap-2 rounded-full bg-blue-50 px-4 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-100">
                            <i class="fas fa-sliders"></i>
                            Manage notification settings
                        </a>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Profile Dropdown -->
            <div class="relative">
                <button id="profileDropdownButton" onclick="toggleProfileDropdown(event)" class="flex items-center space-x-3 p-2 hover:bg-gray-100 rounded-lg transition-colors">
                    <?php if (!empty($topbarAdminProfilePicture) && file_exists('../' . $topbarAdminProfilePicture)): ?>
                        <img src="../<?php echo htmlspecialchars($topbarAdminProfilePicture); ?>" 
                             alt="Profile" 
                             class="w-8 h-8 rounded-full object-cover border-2 border-gray-200">
                    <?php else: ?>
                        <div class="w-8 h-8 rounded-full bg-gradient-to-r from-blue-500 to-indigo-500 flex items-center justify-center text-white text-sm font-bold">
                            <?php echo strtoupper(substr($topbarAdminFullName, 0, 1)); ?>
                        </div>
                    <?php endif; ?>
                    <i class="fas fa-chevron-down text-gray-600"></i>
                </button>
                
                <!-- Profile Dropdown Menu -->
                <div id="profileDropdown" class="absolute right-0 mt-2 w-64 max-w-[calc(100vw-2rem)] bg-white rounded-xl shadow-xl border border-gray-200 hidden z-50 overflow-hidden">
                    <div class="min-w-0 p-4 border-b border-gray-200">
                        <p class="font-semibold text-gray-800"><?php echo htmlspecialchars($topbarAdminFullName); ?></p>
                        <p class="mt-1 text-sm leading-5 text-gray-600 break-all"><?php echo htmlspecialchars($topbarAdminEmail); ?></p>
                    </div>
                    <div class="px-2 py-2">
                        <form id="logoutForm" action="../logout.php" method="POST">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                            <button
                                type="button"
                                onclick="openProfileLogout(event)"
                                class="profile-logout-btn flex w-full items-center space-x-3 rounded-lg px-3 py-2.5 text-red-600 transition-colors hover:bg-red-50"
                            >
                                <i class="fas fa-sign-out-alt w-5 text-center"></i>
                                <span class="font-medium">Logout</span>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</header>

<script>
(function() {
    const storageKey = 'rotc_admin_dashboard_notifications_read';

    function getReadState() {
        try {
            const raw = window.localStorage.getItem(storageKey);
            return raw ? JSON.parse(raw) : {};
        } catch (error) {
            return {};
        }
    }

    function saveReadState(state) {
        try {
            window.localStorage.setItem(storageKey, JSON.stringify(state));
        } catch (error) {
            // Ignore storage errors.
        }
    }

    function getNotificationEntries() {
        return Array.from(document.querySelectorAll('.notification-entry'));
    }

    function sortNotificationEntries(entries, readState) {
        return entries.slice().sort(function(left, right) {
            const leftId = left.dataset.notificationId || '';
            const rightId = right.dataset.notificationId || '';
            const leftIsRead = Boolean(leftId && readState[leftId]);
            const rightIsRead = Boolean(rightId && readState[rightId]);

            if (leftIsRead !== rightIsRead) {
                return leftIsRead ? 1 : -1;
            }

            const leftSort = left.dataset.notificationSort || '';
            const rightSort = right.dataset.notificationSort || '';

            if (leftSort !== rightSort) {
                return rightSort.localeCompare(leftSort);
            }

            return rightId.localeCompare(leftId);
        });
    }

    function updateNotificationUI() {
        const entries = getNotificationEntries();
        const readState = getReadState();
        const badge = document.getElementById('notificationsUnreadBadge');
        const summary = document.getElementById('notificationsSummaryText');
        const markAllButton = document.getElementById('markAllNotificationsButton');
        const list = document.getElementById('notificationsList');
        let unreadCount = 0;

        entries.forEach(function(entry) {
            const notificationId = entry.dataset.notificationId || '';
            const isRead = Boolean(notificationId && readState[notificationId]);
            const unreadDot = entry.querySelector('[data-notification-unread-dot]');

            entry.classList.toggle('bg-blue-50', !isRead);
            entry.classList.toggle('ring-1', !isRead);
            entry.classList.toggle('ring-inset', !isRead);
            entry.classList.toggle('ring-blue-100', !isRead);
            entry.classList.toggle('opacity-80', isRead);

            if (unreadDot) {
                unreadDot.classList.toggle('hidden', isRead);
            }

            if (!isRead) {
                unreadCount += 1;
            }
        });

        if (badge) {
            if (unreadCount > 0) {
                badge.textContent = unreadCount > 9 ? '9+' : String(unreadCount);
                badge.classList.remove('hidden');
            } else {
                badge.classList.add('hidden');
            }
        }

        if (summary) {
            if (entries.length === 0) {
                summary.textContent = 'No new notifications';
            } else if (unreadCount === 0) {
                summary.textContent = 'All caught up';
            } else {
                summary.textContent = unreadCount + ' unread notification' + (unreadCount === 1 ? '' : 's');
            }
        }

        if (markAllButton) {
            markAllButton.classList.toggle('hidden', unreadCount === 0);
        }

        if (list && entries.length > 1) {
            sortNotificationEntries(entries, readState).forEach(function(entry) {
                list.appendChild(entry);
            });
        }
    }

    window.markNotificationRead = function(notificationId) {
        if (!notificationId) {
            return;
        }

        const readState = getReadState();
        readState[notificationId] = Date.now();
        saveReadState(readState);
        updateNotificationUI();
    };

    window.markAllNotificationsRead = function(event) {
        if (event) {
            event.preventDefault();
            event.stopPropagation();
        }

        const readState = getReadState();
        getNotificationEntries().forEach(function(entry) {
            const notificationId = entry.dataset.notificationId || '';
            if (notificationId) {
                readState[notificationId] = Date.now();
            }
        });
        saveReadState(readState);
        updateNotificationUI();
    };

    window.toggleNotifications = function(event) {
        if (event) {
            event.preventDefault();
            event.stopPropagation();
        }

        const dropdown = document.getElementById('notificationsDropdown');
        const button = document.getElementById('notificationsButton');
        const profileDropdown = document.getElementById('profileDropdown');

        if (!dropdown || !button) {
            return;
        }

        const shouldOpen = dropdown.classList.contains('hidden');
        dropdown.classList.toggle('hidden', !shouldOpen);
        button.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');

        if (profileDropdown) {
            profileDropdown.classList.add('hidden');
        }
    };

    window.toggleProfileDropdown = function(event) {
        if (event) {
            event.preventDefault();
            event.stopPropagation();
        }

        const profileDropdown = document.getElementById('profileDropdown');
        const notificationsDropdown = document.getElementById('notificationsDropdown');
        const notificationsButton = document.getElementById('notificationsButton');

        if (!profileDropdown) {
            return;
        }

        const shouldOpen = profileDropdown.classList.contains('hidden');
        profileDropdown.classList.toggle('hidden', !shouldOpen);

        if (notificationsDropdown) {
            notificationsDropdown.classList.add('hidden');
        }
        if (notificationsButton) {
            notificationsButton.setAttribute('aria-expanded', 'false');
        }
    };

    window.openProfileLogout = function(event) {
        if (event) {
            event.preventDefault();
            event.stopPropagation();
        }

        const profileDropdown = document.getElementById('profileDropdown');
        if (profileDropdown) {
            profileDropdown.classList.add('hidden');
        }

        if (typeof confirmLogout === 'function') {
            confirmLogout();
        }
    };

    document.addEventListener('DOMContentLoaded', function() {
        const markAllButton = document.getElementById('markAllNotificationsButton');

        if (markAllButton) {
            markAllButton.addEventListener('click', window.markAllNotificationsRead);
        }

        getNotificationEntries().forEach(function(entry) {
            entry.addEventListener('click', function() {
                window.markNotificationRead(entry.dataset.notificationId || '');
            });
        });

        updateNotificationUI();
    });

    document.addEventListener('click', function(event) {
        const dropdown = document.getElementById('notificationsDropdown');
        const button = document.getElementById('notificationsButton');
        const profileDropdown = document.getElementById('profileDropdown');
        const profileButton = document.getElementById('profileDropdownButton');

        if (!dropdown || !button) {
            if (profileDropdown && profileButton && !profileDropdown.contains(event.target) && !profileButton.contains(event.target)) {
                profileDropdown.classList.add('hidden');
            }
            return;
        }

        if (!dropdown.contains(event.target) && !button.contains(event.target)) {
            dropdown.classList.add('hidden');
            button.setAttribute('aria-expanded', 'false');
        }

        if (profileDropdown && profileButton && !profileDropdown.contains(event.target) && !profileButton.contains(event.target)) {
            profileDropdown.classList.add('hidden');
        }
    });
})();
</script>
