<?php
// dashboard_header.php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is admin (this is a backup check)
if (!isset($_SESSION['admin_id']) || empty($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit();
}

// Initialize PDO if not already available
if (!isset($pdo)) {
    require_once __DIR__ . '/../config/database.php';
}

// Get current page for active state
$currentPage = basename($_SERVER['PHP_SELF']);

// Get pending count for badge - with error handling
$pending_count = 0;
try {
    $stmt = $pdo->prepare("SELECT 
        COUNT(*) as pending_count
        FROM cadet_excuses
        WHERE status = 'pending' AND (is_archived IS NULL OR is_archived = FALSE)");
    $stmt->execute();
    $pending_count = $stmt->fetchColumn();
} catch (Exception $e) {
    // Silently fail - tables might not exist yet
    error_log("Error fetching pending count: " . $e->getMessage());
}

// Get admin info
$admin_name = $_SESSION['admin_name'] ?? 'Admin';
$admin_role = $_SESSION['admin_role'] ?? 'Administrator';
$admin_initial = strtoupper(substr($admin_name, 0, 1));
$admin_settings = getAdminSettings($pdo, (int) ($_SESSION['admin_id'] ?? 0));
$sidebar_default_collapsed = !empty($admin_settings['sidebar_collapsed']);
$admin_dark_mode_enabled = !empty($admin_settings['dark_mode_enabled']);

// Get admin profile picture, full name, and email
$admin_profile_picture = null;
if (isset($_SESSION['admin_id'])) {
    try {
        $stmt = $pdo->prepare("SELECT profile_picture, full_name, email FROM admins WHERE id = ?");
        $stmt->execute([$_SESSION['admin_id']]);
        $adminData = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($adminData) {
            $admin_profile_picture = $adminData['profile_picture'];
            $admin_name = $adminData['full_name'];
            $admin_email = $adminData['email'];
            $admin_initial = strtoupper(substr($admin_name, 0, 1));
        }
    } catch (Exception $e) {
        error_log("Error fetching admin data: " . $e->getMessage());
    }
}

// Generate CSRF token for logout security
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];
?>
<script>
(function() {
    const initialMode = <?php echo $admin_dark_mode_enabled ? "'dark'" : "'light'"; ?>;

    function applyAdminTheme(mode, options) {
        const resolvedMode = mode === 'dark' ? 'dark' : 'light';
        const isDark = resolvedMode === 'dark';
        const settings = Object.assign({
            persist: true,
            emit: true
        }, options || {});

        document.documentElement.classList.toggle('admin-theme-dark', isDark);
        document.documentElement.dataset.adminTheme = resolvedMode;
        document.documentElement.style.colorScheme = resolvedMode;

        if (document.body) {
            document.body.classList.toggle('admin-theme-dark', isDark);
            document.body.dataset.adminTheme = resolvedMode;
            document.body.style.colorScheme = resolvedMode;
        }

        if (settings.persist) {
            try {
                window.localStorage.setItem('adminThemeMode', resolvedMode);
            } catch (error) {
                // Ignore localStorage errors.
            }
        }

        if (settings.emit) {
            window.dispatchEvent(new CustomEvent('admin-theme-change', {
                detail: {
                    mode: resolvedMode,
                    isDark: isDark
                }
            }));
        }

        return resolvedMode;
    }

    window.RotcAdminTheme = window.RotcAdminTheme || {
        setMode: function(mode, options) {
            return applyAdminTheme(mode, options);
        },
        getMode: function() {
            return document.body?.dataset.adminTheme
                || document.documentElement.dataset.adminTheme
                || initialMode;
        },
        isDark: function() {
            return this.getMode() === 'dark';
        },
        getChartPalette: function() {
            if (this.isDark()) {
                return {
                    text: '#e6eefb',
                    mutedText: '#93a8c5',
                    legendText: '#d7e2f4',
                    grid: 'rgba(148, 163, 184, 0.16)',
                    xGrid: 'rgba(148, 163, 184, 0.08)',
                    tooltipBackground: 'rgba(6, 15, 27, 0.94)',
                    tooltipBorder: 'rgba(45, 212, 191, 0.18)',
                    tooltipText: '#e6eefb'
                };
            }

            return {
                text: '#0f172a',
                mutedText: '#64748b',
                legendText: '#334155',
                grid: 'rgba(15, 23, 42, 0.08)',
                xGrid: 'rgba(15, 23, 42, 0.03)',
                tooltipBackground: 'rgba(255, 255, 255, 0.96)',
                tooltipBorder: 'rgba(148, 163, 184, 0.22)',
                tooltipText: '#0f172a'
            };
        }
    };

    applyAdminTheme(initialMode, {
        persist: true,
        emit: false
    });

    document.addEventListener('DOMContentLoaded', function() {
        applyAdminTheme(initialMode, {
            persist: false,
            emit: true
        });
    });
})();
</script>
<!-- Sidebar -->
<div class="sidebar fixed inset-y-0 left-0 z-50 w-64 bg-gradient-to-b from-gray-900 to-gray-800 text-white flex flex-col shadow-2xl">
    <!-- Logo -->
    <div class="p-6 border-b border-gray-800 flex items-center gap-3">
        <div class="w-10 h-10 rounded-full bg-gradient-to-r from-blue-600 to-indigo-600 flex items-center justify-center overflow-hidden shadow-lg">
            <img src="../assets/images/unit_logo-removebg-preview.png" alt="ROTC Logo" class="w-full h-full object-contain">
        </div>
        <div class="logo-text flex-1 min-w-0">
            <h1 class="text-xl font-bold">ROTC Admin</h1>
            <p class="text-xs text-gray-400">BISU Balilihan</p>
        </div>
        <button
            id="sidebarToggleBtn"
            type="button"
            onclick="toggleSidebar()"
            class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-lg text-gray-300 transition-colors hover:bg-gray-800 hover:text-white"
            title="Collapse Sidebar"
            aria-label="Collapse Sidebar"
        >
            <svg
                id="sidebarToggleIcon"
                xmlns="http://www.w3.org/2000/svg"
                viewBox="0 0 16 16"
                fill="currentColor"
                class="h-5 w-5"
                aria-hidden="true"
            >
                <path fill-rule="evenodd" d="M2.5 12a.5.5 0 0 1 .5-.5h10a.5.5 0 0 1 0 1H3a.5.5 0 0 1-.5-.5Zm0-4a.5.5 0 0 1 .5-.5h10a.5.5 0 0 1 0 1H3A.5.5 0 0 1 2.5 8Zm0-4a.5.5 0 0 1 .5-.5h10a.5.5 0 0 1 0 1H3A.5.5 0 0 1 2.5 4Z"/>
            </svg>
        </button>
    </div>
    
    <!-- Navigation -->
    <nav class="flex-1 p-4 space-y-2 overflow-y-auto">
        <!-- Dashboard -->
        <a href="dashboard.php" 
           class="nav-link flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-all duration-200 <?php echo $currentPage == 'dashboard.php' ? 'active-nav' : ''; ?>"
           data-page="dashboard">
            <i class="fas fa-tachometer-alt w-6 text-center"></i>
            <span class="sidebar-text font-medium">Dashboard</span>
        </a>
        
        <!-- Account Management Section -->
        <div class="pt-4">
            <p class="px-3 text-xs font-semibold text-gray-400 uppercase tracking-wider sidebar-text">Account Management</p>
        </div>
        
        <a href="cadets.php" 
           class="nav-link flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-all duration-200 <?php echo $currentPage == 'cadets.php' ? 'active-nav' : ''; ?>"
           data-page="cadets">
            <i class="fas fa-user-graduate w-6 text-center"></i>
            <span class="sidebar-text">Cadet Accounts</span>
        </a>
    
        
        <a href="admins.php" 
           class="nav-link flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-all duration-200 <?php echo $currentPage == 'admins.php' ? 'active-nav' : ''; ?>"
           data-page="admins">
            <i class="fas fa-user-tie w-6 text-center"></i>
            <span class="sidebar-text">Admin Accounts</span>
        </a>
        
        <a href="archives.php" 
           class="nav-link flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-all duration-200 <?php echo $currentPage == 'archives.php' ? 'active-nav' : ''; ?>"
           data-page="archives">
            <i class="fas fa-archive w-6 text-center"></i>
            <span class="sidebar-text">Archives</span>
        </a>
        
        <!-- Event Management Section -->
        <div class="pt-4">
            <p class="px-3 text-xs font-semibold text-gray-400 uppercase tracking-wider sidebar-text">Event Management</p>
        </div>

        <a href="events.php" 
           class="nav-link flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-all duration-200 <?php echo $currentPage == 'events.php' ? 'active-nav' : ''; ?>"
           data-page="events">
            <i class="fas fa-calendar-alt w-6 text-center"></i>
            <span class="sidebar-text">Events</span>
        </a>

        <div class="pt-4">
            <p class="px-3 text-xs font-semibold text-gray-400 uppercase tracking-wider sidebar-text">REPORTS MANAGEMENT</p>
        </div>
        <a href="reports.php" 
           class="nav-link flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-all duration-200 <?php echo $currentPage == 'reports.php' ? 'active-nav' : ''; ?>"
           data-page="reports">
            <i class="fas fa-chart-pie w-6 text-center"></i>
            <span class="sidebar-text">Reports</span>
        </a>

        <a href="cadet_individual_report.php" 
           class="nav-link flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-all duration-200 <?php echo $currentPage == 'cadet_individual_report.php' ? 'active-nav' : ''; ?>"
           data-page="cadet-individual-report">
            <i class="fas fa-id-card w-6 text-center"></i>
            <span class="sidebar-text">Individual Report</span>
        </a>

        <div class="pt-4">
            <p class="px-3 text-xs font-semibold text-gray-400 uppercase tracking-wider sidebar-text">Excuse/Announce Management</p>
        </div>

        <a href="excuse_management.php" 
           class="nav-link flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-all duration-200 <?php echo $currentPage == 'excuse_management.php' ? 'active-nav' : ''; ?>"
           data-page="excuse">
            <i class="fas fa-file-signature w-6 text-center"></i>
            <span class="sidebar-text">Excuse Requests</span>
            <?php if ($pending_count > 0): ?>
                <span class="ml-auto bg-gradient-to-r from-yellow-500 to-amber-600 text-white text-xs font-bold px-2 py-1 rounded-full shadow-lg animate-pulse">
                    <?php echo $pending_count; ?>
                </span>
            <?php endif; ?>
        </a>

        <a href="announcements.php" 
           class="nav-link flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-all duration-200 <?php echo $currentPage == 'announcements.php' ? 'active-nav' : ''; ?>"
           data-page="announcements">
            <i class="fas fa-bullhorn w-6 text-center"></i>
            <span class="sidebar-text">Announcements</span>
        </a>

        <!-- Organization Section -->
        <div class="pt-4">
            <p class="px-3 text-xs font-semibold text-gray-400 uppercase tracking-wider sidebar-text">Organization</p>
        </div>

        <a href="officers.php" 
           class="nav-link flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-all duration-200 <?php echo $currentPage == 'officers.php' ? 'active-nav' : ''; ?>"
           data-page="officers">
            <i class="fas fa-chess-queen w-6 text-center"></i>
            <span class="sidebar-text">Officer Directory</span>
        </a>
    </nav>
    
    <!-- User Profile Footer -->
    <div class="p-4 border-t border-gray-800">
        <div class="flex items-center gap-3">
            <?php if (!empty($admin_profile_picture) && file_exists('../' . $admin_profile_picture)): ?>
                <img src="../<?php echo htmlspecialchars($admin_profile_picture); ?>" 
                     alt="Profile" 
                     class="w-10 h-10 rounded-full object-cover flex-shrink-0 border-2 border-gray-700 shadow-md">
            <?php else: ?>
                <div class="w-10 h-10 rounded-full bg-gradient-to-r from-blue-500 to-indigo-500 flex items-center justify-center flex-shrink-0 font-bold text-white shadow-md">
                    <?php echo $admin_initial; ?>
                </div>
            <?php endif; ?>
            <div class="flex-1 sidebar-text min-w-0">
                <p class="font-semibold text-base truncate"><?php echo htmlspecialchars($admin_name); ?></p>
                <p class="text-sm text-gray-400 truncate"><?php echo htmlspecialchars($admin_role); ?></p>
            </div>
        </div>
    </div>
</div>

<!-- Logout Confirmation Modal -->
<div id="logoutModal" class="fixed inset-0 z-[9999] hidden items-center justify-center">
    <!-- Backdrop -->
    <div class="absolute inset-0 bg-black/70 backdrop-blur-sm" onclick="closeLogoutModal()"></div>
    
    <!-- Modal Content -->
    <div class="relative bg-gradient-to-br from-gray-900 to-gray-800 rounded-2xl p-8 max-w-md w-full mx-4 shadow-2xl transform transition-all duration-300 scale-95 opacity-0" id="logoutModalContent">
        <!-- Icon -->
        <div class="mx-auto w-20 h-20 rounded-full bg-gradient-to-r from-red-600 to-red-700 flex items-center justify-center mb-6 shadow-lg animate-pulse">
            <i class="fas fa-sign-out-alt text-white text-3xl"></i>
        </div>
        
        <!-- Title -->
        <h3 class="text-2xl font-bold text-white text-center mb-3">Confirm Logout</h3>
        
        <!-- Message -->
        <p class="text-gray-300 text-center mb-8">
            Are you sure you want to logout from the ROTC Admin Panel?
        </p>
        
        <!-- Buttons -->
        <div class="flex space-x-3">
            <button onclick="closeLogoutModal()" 
                    class="flex-1 px-4 py-3 bg-gray-700 hover:bg-gray-600 text-white rounded-lg transition-all duration-300 transform hover:scale-105 focus:outline-none focus:ring-2 focus:ring-gray-500">
                <i class="fas fa-times mr-2"></i>
                Cancel
            </button>
            
            <button onclick="proceedLogout()" 
                    class="flex-1 px-4 py-3 bg-gradient-to-r from-red-600 to-red-700 hover:from-red-700 hover:to-red-800 text-white rounded-lg transition-all duration-300 transform hover:scale-105 focus:outline-none focus:ring-2 focus:ring-red-500 shadow-lg">
                <i class="fas fa-check-circle mr-2"></i>
                Logout
            </button>
        </div>
        
        <!-- Close button -->
        <button onclick="closeLogoutModal()" class="absolute top-4 right-4 text-gray-400 hover:text-white transition-colors">
            <i class="fas fa-times text-xl"></i>
        </button>
    </div>
</div>

<!-- Page Transition Overlay -->
<div id="pageTransition" class="fixed inset-0 z-[9998] bg-gradient-to-r from-blue-600 to-indigo-600 transition-all duration-300 pointer-events-none opacity-0"></div>

<!-- Loading Overlay -->
<div id="loadingOverlay" class="fixed inset-0 z-[9997] bg-black/70 backdrop-blur-sm hidden items-center justify-center">
    <div class="text-center">
        <div class="w-20 h-20 border-4 border-blue-500 border-t-transparent rounded-full animate-spin mx-auto mb-4"></div>
        <p class="text-white text-lg font-medium">Logging out...</p>
    </div>
</div>

<script>
// Smooth page transition system
function navigateToPage(url) {
    const transition = document.getElementById('pageTransition');
    if (!transition) return;
    
    // Start transition
    transition.classList.remove('opacity-0');
    transition.classList.add('opacity-100');
    
    // Wait for fade in, then navigate
    setTimeout(() => {
        window.location.href = url;
    }, 300);
}

// Toggle Sidebar function
function toggleSidebar() {
    const sidebar = document.querySelector('.sidebar');
    const mainContent = document.querySelector('.main-content');
    const sidebarTexts = document.querySelectorAll('.sidebar-text');
    const logoText = document.querySelector('.logo-text');
    const sectionTitles = document.querySelectorAll('.sidebar .pt-4');
    const navLinks = document.querySelectorAll('.nav-link');
    const logoutBtnText = document.querySelector('.logout-btn .sidebar-text');
    const toggleBtn = document.getElementById('sidebarToggleBtn');
    
    if (!sidebar) return;
    
    sidebar.classList.toggle('collapsed');
    const isCollapsed = sidebar.classList.contains('collapsed');
    const toggleLabel = isCollapsed ? 'Expand Sidebar' : 'Collapse Sidebar';
    
    if (toggleBtn) {
        toggleBtn.setAttribute('title', toggleLabel);
        toggleBtn.setAttribute('aria-label', toggleLabel);
    }
    
    if (isCollapsed) {
        // Collapsed state - 80px width
        sidebar.style.width = '80px';
        
        if (mainContent) {
            mainContent.classList.remove('ml-72');
            mainContent.classList.add('ml-20');
        }
        
        // Hide all text elements
        [sidebarTexts, logoText, sectionTitles, logoutBtnText].forEach(elements => {
            if (elements) {
                if (elements.forEach) {
                    elements.forEach(el => {
                        if (el) {
                            el.style.display = 'none';
                            el.style.opacity = '0';
                            el.style.visibility = 'hidden';
                        }
                    });
                } else if (elements.style) {
                    elements.style.display = 'none';
                    elements.style.opacity = '0';
                    elements.style.visibility = 'hidden';
                }
            }
        });
        
        // Center nav items
        navLinks.forEach(link => {
            link.style.justifyContent = 'center';
            link.style.paddingLeft = '0.75rem';
            link.style.paddingRight = '0.75rem';
        });
        
        // Add collapsed class
        sidebar.classList.add('collapsed-state');
        
        // Adjust logout button
        const logoutBtn = document.querySelector('.logout-btn');
        if (logoutBtn) {
            logoutBtn.style.justifyContent = 'center';
            logoutBtn.style.padding = '0.75rem';
        }
        
    } else {
        // Expanded state - 288px (18rem)
        sidebar.style.width = '18rem';
        
        if (mainContent) {
            mainContent.classList.remove('ml-20');
            mainContent.classList.add('ml-72');
        }
        
        // Show all text elements
        [sidebarTexts, logoText, sectionTitles, logoutBtnText].forEach(elements => {
            if (elements) {
                if (elements.forEach) {
                    elements.forEach(el => {
                        if (el) {
                            el.style.display = '';
                            el.style.opacity = '';
                            el.style.visibility = '';
                        }
                    });
                } else if (elements.style) {
                    elements.style.display = '';
                    elements.style.opacity = '';
                    elements.style.visibility = '';
                }
            }
        });
        
        // Reset nav items alignment
        navLinks.forEach(link => {
            link.style.justifyContent = '';
            link.style.paddingLeft = '';
            link.style.paddingRight = '';
        });
        
        // Remove collapsed class
        sidebar.classList.remove('collapsed-state');
        
        // Reset logout button
        const logoutBtn = document.querySelector('.logout-btn');
        if (logoutBtn) {
            logoutBtn.style.justifyContent = '';
            logoutBtn.style.padding = '';
        }
    }
    
    // Save state to localStorage
    try {
        localStorage.setItem('sidebarCollapsed', isCollapsed);
    } catch (e) {
        // Ignore localStorage errors
    }
    
    // Trigger resize event for any charts or responsive elements
    window.dispatchEvent(new Event('resize'));
    window.dispatchEvent(new CustomEvent('sidebarToggle', { 
        detail: { collapsed: isCollapsed } 
    }));
}

// Logout confirmation functions
function confirmLogout() {
    const modal = document.getElementById('logoutModal');
    const modalContent = document.getElementById('logoutModalContent');
    
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    
    // Trigger animation
    setTimeout(() => {
        modalContent.classList.remove('scale-95', 'opacity-0');
        modalContent.classList.add('scale-100', 'opacity-100');
    }, 10);
}

function closeLogoutModal() {
    const modal = document.getElementById('logoutModal');
    const modalContent = document.getElementById('logoutModalContent');
    
    modalContent.classList.remove('scale-100', 'opacity-100');
    modalContent.classList.add('scale-95', 'opacity-0');
    
    setTimeout(() => {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }, 300);
}

function proceedLogout() {
    // Show loading overlay
    const loadingOverlay = document.getElementById('loadingOverlay');
    loadingOverlay.classList.remove('hidden');
    loadingOverlay.classList.add('flex');
    
    // Close modal
    closeLogoutModal();
    
    // Add logout animation
    const sidebar = document.querySelector('.sidebar');
    if (sidebar) {
        sidebar.style.transform = 'translateX(-100%)';
        sidebar.style.transition = 'transform 0.5s ease';
    }
    
    // Submit form after delay
    setTimeout(() => {
        document.getElementById('logoutForm').submit();
    }, 500);
}

// Keyboard shortcut for logout (Alt+L)
document.addEventListener('keydown', function(e) {
    if (e.altKey && e.key === 'l') {
        e.preventDefault();
        confirmLogout();
    }
});

// Initialize sidebar state
document.addEventListener('DOMContentLoaded', function() {
    const navLinks = document.querySelectorAll('.nav-link');
    const transition = document.getElementById('pageTransition');
    const sidebar = document.querySelector('.sidebar');
    
    // Page load animation
    setTimeout(() => {
        if (transition) {
            transition.style.opacity = '0';
            setTimeout(() => {
                transition.classList.add('opacity-0');
            }, 300);
        }
    }, 100);
    
    // Add click handlers to nav links
    navLinks.forEach(link => {
        link.addEventListener('click', function(e) {
            // Skip if special keys are pressed, external link, or current page
            if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || 
                this.target === '_blank' || 
                this.href === window.location.href) {
                return;
            }
            
            e.preventDefault();
            const url = this.href;
            
            // Add subtle click feedback
            this.style.transform = 'scale(0.98)';
            setTimeout(() => {
                this.style.transform = '';
            }, 150);
            
            // Navigate with transition
            navigateToPage(url);
        });
    });
    
    // Hover effects
    navLinks.forEach(link => {
        link.addEventListener('mouseenter', function() {
            if (!this.classList.contains('active-nav') && !sidebar?.classList.contains('collapsed')) {
                this.style.transform = 'translateX(4px)';
            }
        });
        
        link.addEventListener('mouseleave', function() {
            this.style.transform = '';
        });
    });
    
    // Apply either the browser override or the saved admin preference.
    try {
        const savedSidebarState = localStorage.getItem('sidebarCollapsed');
        const shouldCollapse = savedSidebarState === null
            ? <?php echo $sidebar_default_collapsed ? 'true' : 'false'; ?>
            : savedSidebarState === 'true';

        if (shouldCollapse && sidebar && !sidebar.classList.contains('collapsed-state')) {
            setTimeout(() => {
                toggleSidebar();
            }, 10);
        }
    } catch (e) {
        // Ignore localStorage errors
    }
    
    // Fix for main-content class if it exists
    const mainContent = document.querySelector('.main-content');
    if (mainContent && !mainContent.classList.contains('ml-72') && !mainContent.classList.contains('ml-20')) {
        mainContent.classList.add('ml-72');
    }
    
    // Close modal on escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeLogoutModal();
        }
    });
});

// Handle window resize
window.addEventListener('resize', function() {
    const sidebar = document.querySelector('.sidebar');
    const mainContent = document.querySelector('.main-content');
    
    if (!sidebar) return;
    
    if (window.innerWidth < 768) {
        // Mobile view - auto collapse
        const isCollapsed = sidebar.classList.contains('collapsed');
        if (!isCollapsed) {
            sidebar.style.width = '80px';
            if (mainContent) {
                mainContent.classList.remove('ml-72');
                mainContent.classList.add('ml-20');
            }
            
            // Hide text elements
            document.querySelectorAll('.sidebar-text, .logo-text, .sidebar .pt-4, .logout-btn .sidebar-text').forEach(el => {
                if (el) {
                    el.style.display = 'none';
                    el.style.opacity = '0';
                    el.style.visibility = 'hidden';
                }
            });
            
            // Center nav items
            document.querySelectorAll('.nav-link, .logout-btn').forEach(el => {
                el.style.justifyContent = 'center';
                el.style.paddingLeft = '0.75rem';
                el.style.paddingRight = '0.75rem';
            });
            
            sidebar.classList.add('collapsed-state');
        }
    }
});
</script>

<style>
    /* Enhanced sidebar styles */
    .sidebar {
        transition: width 0.3s cubic-bezier(0.4, 0, 0.2, 1), transform 0.3s ease;
        overflow-x: hidden;
        overflow-y: auto;
        width: 18rem; /* 288px */
        box-shadow: 10px 0 30px -10px rgba(0, 0, 0, 0.3);
    }

    /* Logout button styles */
    .logout-btn {
        transition: all 0.3s ease;
        position: relative;
        overflow: hidden;
    }
    
    .logout-btn::after {
        content: '';
        position: absolute;
        top: 50%;
        left: 50%;
        width: 0;
        height: 0;
        border-radius: 50%;
        background: rgba(255, 255, 255, 0.2);
        transform: translate(-50%, -50%);
        transition: width 0.6s, height 0.6s;
    }
    
    .logout-btn:hover::after {
        width: 300px;
        height: 300px;
    }
    
    /* Sidebar collapsed state */
    .sidebar.collapsed-state {
        width: 80px !important;
    }

    /* Keep icons perfectly centered when collapsed */
    .sidebar.collapsed-state .nav-link,
    .sidebar.collapsed-state .logout-btn {
        justify-content: center !important;
        padding-left: 0.75rem !important;
        padding-right: 0.75rem !important;
        gap: 0 !important;
    }

    .sidebar.collapsed-state .nav-link i,
    .sidebar.collapsed-state .logout-btn i {
        margin-right: 0 !important;
        width: 1.5rem;
        text-align: center;
        font-size: 1.15rem;
    }

    /* Hide all text blocks in collapsed mode to avoid leftover spacing */
    .sidebar.collapsed-state .sidebar-text,
    .sidebar.collapsed-state .logo-text,
    .sidebar.collapsed-state .pt-4,
    .sidebar.collapsed-state .logout-btn .sidebar-text {
        display: none !important;
        opacity: 0;
        visibility: hidden;
    }

    /* Modal animation */
    #logoutModalContent {
        transition: all 0.3s ease;
    }
    
    /* Loading spinner */
    @keyframes spin {
        to { transform: rotate(360deg); }
    }
    
    .animate-spin {
        animation: spin 1s linear infinite;
    }
    
    /* Logout confirmation modal backdrop */
    #logoutModal .absolute.bg-black\/70 {
        transition: opacity 0.3s ease;
    }
    
    /* Rest of your existing styles */
    .nav-link {
        transition: all 0.2s ease;
        position: relative;
        white-space: nowrap;
    }
    
    .nav-link:hover {
        background-color: rgba(255, 255, 255, 0.05);
    }
    
    .sidebar:not(.collapsed) .nav-link:hover {
        padding-left: 1.25rem;
    }
    
    .nav-link.active-nav {
        background-color: rgba(59, 130, 246, 0.1);
        border-left: 3px solid #3b82f6;
    }
    
    .nav-link.active-nav i {
        color: #60a5fa;
        animation: iconPulse 2s infinite;
    }
    
    @keyframes iconPulse {
        0%, 100% { transform: scale(1); }
        50% { transform: scale(1.05); }
    }
    
    /* Text elements transition */
    .sidebar-text,
    .logo-text,
    .sidebar .pt-4,
    .logout-btn .sidebar-text {
        transition: opacity 0.2s ease, visibility 0.2s ease;
        white-space: nowrap;
    }
    
    /* Main content animation */
    .main-content {
        animation: fadeInUp 0.4s ease-out;
        transition: margin-left 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }

    /* Keep admin data tables readable across pages. */
    :root {
        --admin-table-heading-size: 0.875rem;
        --admin-table-body-size: 0.95rem;
        --admin-table-meta-size: 0.8125rem;
        --admin-table-inline-size: 0.9375rem;
    }

    .main-content table thead th {
        font-size: var(--admin-table-heading-size) !important;
        line-height: 1.35 !important;
    }

    .main-content table tbody td,
    .main-content table tfoot td,
    .main-content table tfoot th {
        font-size: var(--admin-table-body-size) !important;
        line-height: 1.45 !important;
    }

    .main-content table .text-xs,
    .main-content table [class*="badge"] {
        font-size: var(--admin-table-meta-size) !important;
        line-height: 1.35 !important;
    }

    .main-content table .text-sm {
        font-size: var(--admin-table-inline-size) !important;
        line-height: 1.4 !important;
    }
     
    @keyframes fadeInUp {
        from {
            opacity: 0;
            transform: translateY(10px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }
    
    /* Tooltip for collapsed sidebar */
    .sidebar.collapsed-state .nav-link,
    .sidebar.collapsed-state .logout-btn {
        position: relative;
    }
    
    .sidebar.collapsed-state .nav-link:hover::before,
    .sidebar.collapsed-state .logout-btn:hover::before {
        content: attr(data-page);
        position: absolute;
        left: 100%;
        top: 50%;
        transform: translateY(-50%);
        background: #1f2937;
        color: white;
        padding: 0.5rem 1rem;
        border-radius: 0.375rem;
        font-size: 0.875rem;
        white-space: nowrap;
        margin-left: 1rem;
        z-index: 60;
        box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
        pointer-events: none;
        text-transform: capitalize;
    }
    
    .sidebar.collapsed-state .logout-btn:hover::before {
        content: "Logout";
    }
    
    .sidebar.collapsed-state .nav-link:hover::after,
    .sidebar.collapsed-state .logout-btn:hover::after {
        content: '';
        position: absolute;
        left: 100%;
        top: 50%;
        transform: translateY(-50%);
        margin-left: 0.5rem;
        border-width: 5px;
        border-style: solid;
        border-color: transparent #1f2937 transparent transparent;
        z-index: 60;
    }
    
    /* Responsive adjustments */
    @media (max-width: 768px) {
        .sidebar {
            width: 80px !important;
        }
        
        .sidebar .sidebar-text,
        .sidebar .logo-text,
        .sidebar .pt-4,
        .logout-btn .sidebar-text {
            display: none !important;
        }
        
        .main-content {
            margin-left: 80px !important;
        }
        
        .nav-link,
        .logout-btn {
            justify-content: center !important;
            padding-left: 0.75rem !important;
            padding-right: 0.75rem !important;
        }
        
        .nav-link i,
        .logout-btn i {
            margin-right: 0 !important;
            font-size: 1.25rem;
        }

    }
    
    /* Custom scrollbar */
    .sidebar::-webkit-scrollbar {
        width: 4px;
    }
    
    .sidebar::-webkit-scrollbar-track {
        background: #1f2937;
    }
    
    .sidebar::-webkit-scrollbar-thumb {
        background: #4b5563;
        border-radius: 2px;
    }
    
    .sidebar::-webkit-scrollbar-thumb:hover {
        background: #6b7280;
    }
    
    /* Hide badge in collapsed state */
    .sidebar.collapsed-state .nav-link .ml-auto {
        display: none !important;
    }
    
    /* Keyboard shortcut hint */
    .logout-btn::before {
        content: 'Alt+L';
        position: absolute;
        right: 10px;
        top: 50%;
        transform: translateY(-50%);
        font-size: 10px;
        background: rgba(255, 255, 255, 0.2);
        padding: 2px 4px;
        border-radius: 4px;
        opacity: 0.5;
    }
    
    .sidebar.collapsed-state .logout-btn::before {
        display: none;
    }

    body.admin-theme-dark {
        --admin-dark-bg: #07111b;
        --admin-dark-bg-alt: #0d1a2b;
        --admin-dark-surface: rgba(8, 15, 28, 0.84);
        --admin-dark-surface-strong: rgba(10, 19, 35, 0.96);
        --admin-dark-surface-soft: rgba(20, 33, 52, 0.82);
        --admin-dark-border: rgba(148, 163, 184, 0.16);
        --admin-dark-text: #e6eefb;
        --admin-dark-text-soft: #b4c2d9;
        --admin-dark-text-muted: #8da0bb;
        --admin-dark-accent: #2dd4bf;
        --admin-dark-accent-strong: #38bdf8;
        --admin-dark-accent-warm: #f59e0b;
        background:
            radial-gradient(circle at top left, rgba(34, 211, 238, 0.12), transparent 26%),
            radial-gradient(circle at top right, rgba(45, 212, 191, 0.12), transparent 24%),
            linear-gradient(180deg, #06101a 0%, #0b1523 42%, #08121d 100%) !important;
        color: var(--admin-dark-text);
    }

    body.admin-theme-dark .main-content {
        background: transparent;
    }

    body.admin-theme-dark .sidebar {
        background: linear-gradient(180deg, #040a13 0%, #09111f 42%, #0b1b2a 100%) !important;
        border-right: 1px solid var(--admin-dark-border);
        box-shadow: 18px 0 48px -24px rgba(0, 0, 0, 0.8);
    }

    body.admin-theme-dark .sidebar .border-gray-800,
    body.admin-theme-dark .sidebar.border-gray-800 {
        border-color: rgba(71, 85, 105, 0.38) !important;
    }

    body.admin-theme-dark .nav-link:hover {
        background-color: rgba(45, 212, 191, 0.09);
    }

    body.admin-theme-dark .nav-link.active-nav {
        background: linear-gradient(90deg, rgba(34, 211, 238, 0.18), rgba(45, 212, 191, 0.08)) !important;
        border-left-color: var(--admin-dark-accent);
    }

    body.admin-theme-dark .nav-link.active-nav i {
        color: var(--admin-dark-accent) !important;
    }

    body.admin-theme-dark .sidebar .text-gray-400,
    body.admin-theme-dark .sidebar .text-gray-300 {
        color: #8fa0b8 !important;
    }

    body.admin-theme-dark .sidebar .text-white,
    body.admin-theme-dark .sidebar-text,
    body.admin-theme-dark .logo-text h1,
    body.admin-theme-dark .logout-btn,
    body.admin-theme-dark .sidebar .font-medium {
        color: var(--admin-dark-text) !important;
    }

    body.admin-theme-dark .sidebar .bg-gradient-to-r.from-blue-600.to-indigo-600,
    body.admin-theme-dark .sidebar .bg-gradient-to-r.from-blue-500.to-indigo-500 {
        box-shadow: 0 16px 28px -20px rgba(34, 211, 238, 0.72);
    }

    body.admin-theme-dark .admin-topbar {
        background: rgba(7, 14, 25, 0.9) !important;
        border-color: var(--admin-dark-border) !important;
        box-shadow: 0 22px 40px -30px rgba(0, 0, 0, 0.8);
        backdrop-filter: blur(18px);
    }

    body.admin-theme-dark .admin-topbar h2,
    body.admin-theme-dark .admin-topbar .text-gray-800,
    body.admin-theme-dark .admin-topbar .text-gray-900 {
        color: var(--admin-dark-text) !important;
    }

    body.admin-theme-dark .admin-topbar .text-gray-600,
    body.admin-theme-dark .admin-topbar .text-gray-500 {
        color: var(--admin-dark-text-soft) !important;
    }

    body.admin-theme-dark #notificationsButton,
    body.admin-theme-dark #sidebarToggleBtn,
    body.admin-theme-dark #profileDropdownButton {
        color: var(--admin-dark-text-soft) !important;
    }

    body.admin-theme-dark #notificationsButton:hover,
    body.admin-theme-dark #sidebarToggleBtn:hover,
    body.admin-theme-dark #profileDropdownButton:hover {
        background: rgba(45, 212, 191, 0.08) !important;
        color: var(--admin-dark-text) !important;
    }

    body.admin-theme-dark #notificationsDropdown,
    body.admin-theme-dark #profileDropdown {
        background: rgba(7, 14, 25, 0.97) !important;
        border-color: var(--admin-dark-border) !important;
        box-shadow: 0 30px 80px -40px rgba(0, 0, 0, 0.9);
        color: var(--admin-dark-text);
    }

    body.admin-theme-dark #notificationsDropdown .bg-blue-50,
    body.admin-theme-dark #profileDropdown .bg-blue-50 {
        background: rgba(34, 211, 238, 0.1) !important;
    }

    body.admin-theme-dark #notificationsDropdown .bg-blue-100,
    body.admin-theme-dark #profileDropdown .bg-blue-100 {
        background: rgba(56, 189, 248, 0.18) !important;
    }

    body.admin-theme-dark #notificationsDropdown .text-blue-700,
    body.admin-theme-dark #notificationsDropdown .text-blue-600,
    body.admin-theme-dark #profileDropdown .text-blue-700,
    body.admin-theme-dark #profileDropdown .text-blue-600 {
        color: #7dd3fc !important;
    }

    body.admin-theme-dark #notificationsDropdown .ring-blue-100 {
        --tw-ring-color: rgba(34, 211, 238, 0.22) !important;
    }

    body.admin-theme-dark #notificationsDropdown .border-gray-100,
    body.admin-theme-dark #notificationsDropdown .border-gray-200,
    body.admin-theme-dark #profileDropdown .border-gray-200 {
        border-color: rgba(71, 85, 105, 0.34) !important;
    }

    body.admin-theme-dark .notification-entry:hover,
    body.admin-theme-dark #profileDropdown a:hover {
        background: rgba(45, 212, 191, 0.08) !important;
    }

    body.admin-theme-dark .notification-entry .text-gray-900,
    body.admin-theme-dark #profileDropdown .text-gray-800,
    body.admin-theme-dark #profileDropdown .text-gray-700 {
        color: var(--admin-dark-text) !important;
    }

    body.admin-theme-dark .notification-entry .text-gray-600,
    body.admin-theme-dark .notification-entry .text-gray-500,
    body.admin-theme-dark #profileDropdown .text-gray-600 {
        color: var(--admin-dark-text-soft) !important;
    }

    body.admin-theme-dark #profileDropdown a.text-red-600,
    body.admin-theme-dark #profileDropdown .profile-logout-btn {
        color: #fca5a5 !important;
    }

    body.admin-theme-dark #profileDropdown a.text-red-600:hover,
    body.admin-theme-dark #profileDropdown .profile-logout-btn:hover {
        background: rgba(239, 68, 68, 0.12) !important;
        color: #fecaca !important;
    }

    body.admin-theme-dark .main-content .bg-white,
    body.admin-theme-dark .main-content .bg-white\/75,
    body.admin-theme-dark .main-content .bg-white\/90,
    body.admin-theme-dark .main-content .bg-gray-50,
    body.admin-theme-dark .main-content .bg-gray-100,
    body.admin-theme-dark .main-content .bg-slate-50,
    body.admin-theme-dark .main-content .bg-slate-100,
    body.admin-theme-dark .main-content .bg-slate-950,
    body.admin-theme-dark .main-content .card,
    body.admin-theme-dark .main-content .panel,
    body.admin-theme-dark .main-content .panel-card,
    body.admin-theme-dark .main-content .metric-card {
        background: var(--admin-dark-surface) !important;
        border-color: var(--admin-dark-border) !important;
        color: var(--admin-dark-text) !important;
        box-shadow: 0 26px 60px -36px rgba(0, 0, 0, 0.75);
    }

    body.admin-theme-dark .main-content .bg-slate-950 {
        background: linear-gradient(180deg, rgba(7, 14, 25, 0.98), rgba(9, 22, 34, 0.96)) !important;
    }

    body.admin-theme-dark .main-content .hero,
    body.admin-theme-dark .main-content .hero-panel {
        box-shadow: 0 34px 90px -44px rgba(0, 0, 0, 0.88);
    }

    body.admin-theme-dark .main-content .profile-shell::before {
        background: radial-gradient(circle, rgba(45, 212, 191, 0.16), transparent 70%) !important;
    }

    body.admin-theme-dark .main-content .text-gray-900,
    body.admin-theme-dark .main-content .text-gray-800,
    body.admin-theme-dark .main-content .text-slate-900,
    body.admin-theme-dark .main-content .text-slate-800,
    body.admin-theme-dark .main-content .text-slate-700 {
        color: var(--admin-dark-text) !important;
    }

    body.admin-theme-dark .main-content .text-gray-700,
    body.admin-theme-dark .main-content .text-gray-600,
    body.admin-theme-dark .main-content .text-gray-500,
    body.admin-theme-dark .main-content .text-slate-600,
    body.admin-theme-dark .main-content .text-slate-500,
    body.admin-theme-dark .main-content .text-slate-400 {
        color: var(--admin-dark-text-soft) !important;
    }

    body.admin-theme-dark .main-content .border,
    body.admin-theme-dark .main-content .border-gray-100,
    body.admin-theme-dark .main-content .border-gray-200,
    body.admin-theme-dark .main-content .border-slate-200,
    body.admin-theme-dark .main-content .border-slate-300 {
        border-color: var(--admin-dark-border) !important;
    }

    body.admin-theme-dark .main-content .hover\:bg-gray-50:hover,
    body.admin-theme-dark .main-content .hover\:bg-gray-100:hover,
    body.admin-theme-dark .main-content .hover\:bg-slate-50:hover {
        background: rgba(45, 212, 191, 0.08) !important;
    }

    body.admin-theme-dark .main-content .hover\:text-blue-800:hover,
    body.admin-theme-dark .main-content .hover\:text-blue-700:hover,
    body.admin-theme-dark .main-content .text-blue-600,
    body.admin-theme-dark .main-content .text-blue-700 {
        color: #7dd3fc !important;
    }

    body.admin-theme-dark .main-content .bg-blue-50,
    body.admin-theme-dark .main-content .bg-blue-100,
    body.admin-theme-dark .main-content .bg-indigo-50,
    body.admin-theme-dark .main-content .bg-indigo-100,
    body.admin-theme-dark .main-content .bg-violet-50,
    body.admin-theme-dark .main-content .bg-violet-100,
    body.admin-theme-dark .main-content .bg-emerald-50,
    body.admin-theme-dark .main-content .bg-emerald-100,
    body.admin-theme-dark .main-content .bg-amber-50,
    body.admin-theme-dark .main-content .bg-amber-100,
    body.admin-theme-dark .main-content .bg-rose-50 {
        background: rgba(15, 23, 42, 0.72) !important;
    }

    body.admin-theme-dark .main-content .bg-orange-100 {
        background: rgba(154, 52, 18, 0.34) !important;
    }

    body.admin-theme-dark .main-content .text-emerald-800,
    body.admin-theme-dark .main-content .text-emerald-700,
    body.admin-theme-dark .main-content .text-emerald-600,
    body.admin-theme-dark .main-content .text-green-800,
    body.admin-theme-dark .main-content .text-green-700,
    body.admin-theme-dark .main-content .text-green-600 {
        color: #86efac !important;
    }

    body.admin-theme-dark .main-content .text-amber-800,
    body.admin-theme-dark .main-content .text-amber-700,
    body.admin-theme-dark .main-content .text-amber-600,
    body.admin-theme-dark .main-content .text-yellow-800,
    body.admin-theme-dark .main-content .text-yellow-700,
    body.admin-theme-dark .main-content .text-yellow-600 {
        color: #fcd34d !important;
    }

    body.admin-theme-dark .main-content .text-rose-800,
    body.admin-theme-dark .main-content .text-rose-700,
    body.admin-theme-dark .main-content .text-rose-600,
    body.admin-theme-dark .main-content .text-red-700,
    body.admin-theme-dark .main-content .text-red-600 {
        color: #fda4af !important;
    }

    body.admin-theme-dark .main-content .text-blue-800,
    body.admin-theme-dark .main-content .text-blue-700,
    body.admin-theme-dark .main-content .text-blue-600,
    body.admin-theme-dark .main-content .text-indigo-700,
    body.admin-theme-dark .main-content .text-indigo-600,
    body.admin-theme-dark .main-content .text-cyan-700,
    body.admin-theme-dark .main-content .text-cyan-600 {
        color: #7dd3fc !important;
    }

    body.admin-theme-dark .main-content .text-purple-800,
    body.admin-theme-dark .main-content .text-purple-700,
    body.admin-theme-dark .main-content .text-purple-600 {
        color: #c4b5fd !important;
    }

    body.admin-theme-dark .main-content .text-teal-800,
    body.admin-theme-dark .main-content .text-teal-700,
    body.admin-theme-dark .main-content .text-teal-600,
    body.admin-theme-dark .main-content .section-kicker {
        color: #5eead4 !important;
    }

    body.admin-theme-dark .main-content .text-orange-700,
    body.admin-theme-dark .main-content .text-orange-600 {
        color: #fdba74 !important;
    }

    body.admin-theme-dark .main-content .bg-purple-50,
    body.admin-theme-dark .main-content .bg-purple-100 {
        background: rgba(91, 33, 182, 0.24) !important;
    }

    body.admin-theme-dark .main-content input[type="text"],
    body.admin-theme-dark .main-content input[type="email"],
    body.admin-theme-dark .main-content input[type="password"],
    body.admin-theme-dark .main-content input[type="search"],
    body.admin-theme-dark .main-content input[type="number"],
    body.admin-theme-dark .main-content input[type="date"],
    body.admin-theme-dark .main-content input[type="time"],
    body.admin-theme-dark .main-content select,
    body.admin-theme-dark .main-content textarea,
    body.admin-theme-dark .main-content .field-input,
    body.admin-theme-dark .main-content .field-shell input {
        background: rgba(10, 19, 35, 0.94) !important;
        border-color: rgba(71, 85, 105, 0.45) !important;
        color: var(--admin-dark-text) !important;
    }

    body.admin-theme-dark .main-content input::placeholder,
    body.admin-theme-dark .main-content textarea::placeholder {
        color: var(--admin-dark-text-muted) !important;
    }

    body.admin-theme-dark .main-content .field-label,
    body.admin-theme-dark .main-content .field-shell label {
        color: var(--admin-dark-text-soft) !important;
    }

    body.admin-theme-dark .main-content .password-toggle {
        color: var(--admin-dark-text-muted) !important;
    }

    body.admin-theme-dark .main-content input:focus,
    body.admin-theme-dark .main-content select:focus,
    body.admin-theme-dark .main-content textarea:focus {
        border-color: rgba(56, 189, 248, 0.7) !important;
        box-shadow: 0 0 0 4px rgba(34, 211, 238, 0.12) !important;
    }

    body.admin-theme-dark .main-content .switch {
        background: rgba(71, 85, 105, 0.72) !important;
    }

    body.admin-theme-dark .main-content .switch::after {
        background: #e2e8f0 !important;
    }

    body.admin-theme-dark .main-content .switch-input:checked + .switch {
        background: linear-gradient(135deg, #0f766e 0%, #0ea5e9 100%) !important;
    }

    body.admin-theme-dark .main-content table thead tr,
    body.admin-theme-dark .main-content table thead {
        color: var(--admin-dark-text-soft) !important;
    }

    body.admin-theme-dark .main-content tbody tr,
    body.admin-theme-dark .main-content .table-row-hover:hover {
        border-color: rgba(71, 85, 105, 0.28) !important;
    }

    body.admin-theme-dark .main-content tbody tr:hover,
    body.admin-theme-dark .main-content .table-row-hover:hover {
        background: rgba(45, 212, 191, 0.07) !important;
    }

    body.admin-theme-dark .main-content .timeline-item + .timeline-item {
        border-color: rgba(71, 85, 105, 0.28) !important;
    }

    body.admin-theme-dark .main-content .logout-btn::before {
        background: rgba(15, 23, 42, 0.65);
    }

    body.admin-theme-dark .main-content .badge,
    body.admin-theme-dark .main-content .label-chip {
        backdrop-filter: blur(12px);
    }

    body.admin-theme-dark .main-content .label-chip.bg-white\/90 {
        background: rgba(10, 19, 35, 0.82) !important;
        border-color: var(--admin-dark-border) !important;
        color: var(--admin-dark-text) !important;
    }

    body.admin-theme-dark .main-content .badge-success {
        background: rgba(16, 185, 129, 0.16) !important;
        border: 1px solid rgba(16, 185, 129, 0.28);
        color: #86efac !important;
    }

    body.admin-theme-dark .main-content .badge-warning {
        background: rgba(245, 158, 11, 0.16) !important;
        border: 1px solid rgba(245, 158, 11, 0.28);
        color: #fcd34d !important;
    }

    body.admin-theme-dark .main-content .badge-danger {
        background: rgba(244, 63, 94, 0.16) !important;
        border: 1px solid rgba(244, 63, 94, 0.28);
        color: #fda4af !important;
    }

    body.admin-theme-dark .main-content .badge-info {
        background: rgba(56, 189, 248, 0.16) !important;
        border: 1px solid rgba(56, 189, 248, 0.28);
        color: #7dd3fc !important;
    }

    body.admin-theme-dark .main-content .badge-purple {
        background: rgba(139, 92, 246, 0.16) !important;
        border: 1px solid rgba(139, 92, 246, 0.28);
        color: #c4b5fd !important;
    }

    body.admin-theme-dark .main-content .progress-bar {
        background: rgba(51, 65, 85, 0.5) !important;
    }

    body.admin-theme-dark .main-content .compact-list::-webkit-scrollbar-thumb {
        background: rgba(71, 85, 105, 0.85);
    }

    body.admin-theme-dark .main-content .secondary-button {
        background: rgba(10, 19, 35, 0.82) !important;
        border-color: rgba(71, 85, 105, 0.42) !important;
        color: var(--admin-dark-text) !important;
        box-shadow: 0 18px 40px -34px rgba(0, 0, 0, 0.78);
    }

    body.admin-theme-dark .main-content .secondary-button:hover {
        box-shadow: 0 20px 42px -30px rgba(34, 211, 238, 0.18);
    }

    body.admin-theme-dark .main-content .text-gradient {
        background: linear-gradient(135deg, #7dd3fc 0%, #5eead4 100%);
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
    }

    body.admin-theme-dark #pageTransition {
        background: linear-gradient(135deg, #08111d 0%, #0f766e 48%, #0ea5e9 100%) !important;
    }

    body.admin-theme-dark #loadingOverlay .border-blue-500 {
        border-color: #22d3ee !important;
        border-top-color: transparent !important;
    }

    body.admin-theme-dark .sidebar.collapsed-state .nav-link:hover::before,
    body.admin-theme-dark .sidebar.collapsed-state .logout-btn:hover::before {
        background: var(--admin-dark-surface-strong);
        border: 1px solid var(--admin-dark-border);
        color: var(--admin-dark-text);
        box-shadow: 0 16px 36px -24px rgba(0, 0, 0, 0.78);
    }

    body.admin-theme-dark .sidebar.collapsed-state .nav-link:hover::after,
    body.admin-theme-dark .sidebar.collapsed-state .logout-btn:hover::after {
        border-color: transparent var(--admin-dark-surface-strong) transparent transparent;
    }
</style>
