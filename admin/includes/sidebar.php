<?php
/**
 * Admin Sidebar Component
 * Unified sidebar for all admin pages with permission-based navigation
 */

// Get current page for active state
$current_page = basename($_SERVER['PHP_SELF'], '.php');

// Define navigation items with permissions
$nav_items = [
    'dashboard' => [
        'url' => 'dashboard.php',
        'icon' => 'fas fa-tachometer-alt',
        'text' => 'Dashboard',
        'permission' => null, // Always visible
        'active' => $current_page === 'dashboard'
    ],
    'senders' => [
        'url' => 'senders.php',
        'icon' => 'fas fa-users',
        'text' => 'Manage Senders',
        'permission' => 'manage_senders',
        'active' => $current_page === 'senders'
    ],
    'subscriptions' => [
        'url' => 'subscriptions.php',
        'icon' => 'fas fa-credit-card',
        'text' => 'Subscriptions',
        'permission' => 'manage_subscriptions',
        'active' => $current_page === 'subscriptions'
    ],
    'messages' => [
        'url' => 'messages.php',
        'icon' => 'fas fa-envelope',
        'text' => 'Messages',
        'permission' => 'manage_messages',
        'active' => $current_page === 'messages'
    ],
    'bulk_messaging' => [
        'url' => 'bulk-messaging.php',
        'icon' => 'fas fa-broadcast-tower',
        'text' => 'Bulk Messaging',
        'permission' => 'manage_messages',
        'active' => $current_page === 'bulk-messaging'
    ],
    'contacts_dashboard' => [
        'url' => 'contacts-dashboard.php',
        'icon' => 'fas fa-address-book',
        'text' => 'Contacts Dashboard',
        'permission' => null, // Always visible
        'active' => $current_page === 'contacts-dashboard'
    ],
    'activity_logs' => [
        'url' => 'activity-logs.php',
        'icon' => 'fas fa-history',
        'text' => 'Activity Logs',
        'permission' => 'view_reports',
        'active' => $current_page === 'activity-logs'
    ],
    'data_management' => [
        'url' => 'data-management.php',
        'icon' => 'fas fa-database',
        'text' => 'Data Management',
        'permission' => null, // Always visible
        'active' => $current_page === 'data-management'
    ],
    'admin_management' => [
        'url' => 'admin-management.php',
        'icon' => 'fas fa-user-shield',
        'text' => 'Admin Management',
        'permission' => 'manage_admins',
        'active' => $current_page === 'admin-management'
    ],
    'impersonate' => [
        'url' => 'impersonate.php',
        'icon' => 'fas fa-user-secret',
        'text' => 'Impersonate Sender',
        'permission' => 'manage_senders',
        'active' => $current_page === 'impersonate'
    ],
    'settings' => [
        'url' => 'settings.php',
        'icon' => 'fas fa-cog',
        'text' => 'Settings',
        'permission' => null, // Always visible
        'active' => $current_page === 'settings'
    ],
    'profile' => [
        'url' => 'profile.php',
        'icon' => 'fas fa-user',
        'text' => 'Profile',
        'permission' => null, // Always visible
        'active' => $current_page === 'profile'
    ],
    'reports' => [
        'url' => 'reports.php',
        'icon' => 'fas fa-chart-bar',
        'text' => 'Reports & Analytics',
        'permission' => 'view_reports',
        'active' => $current_page === 'reports'
    ],
    'templates' => [
        'url' => 'templates.php',
        'icon' => 'fas fa-file-alt',
        'text' => 'Message Templates',
        'permission' => 'manage_messages',
        'active' => $current_page === 'templates'
    ],
    'system_logs' => [
        'url' => 'system-logs.php',
        'icon' => 'fas fa-server',
        'text' => 'System Logs',
        'permission' => 'view_reports',
        'active' => $current_page === 'system-logs'
    ],
    'backup' => [
        'url' => 'backup.php',
        'icon' => 'fas fa-download',
        'text' => 'Backup & Restore',
        'permission' => 'manage_admins',
        'active' => $current_page === 'backup'
    ]
];

// Function to check if user has permission
function hasNavPermission($permission) {
    if ($permission === null) {
        return true; // Always visible
    }
    return hasPermission($permission);
}

// Function to render navigation item
function renderNavItem($item) {
    if (!hasNavPermission($item['permission'])) {
        return ''; // Don't render if no permission
    }
    
    $active_class = $item['active'] ? 'active' : '';
    $icon = $item['icon'];
    $text = $item['text'];
    $url = $item['url'];
    
    return "<a class=\"nav-link {$active_class}\" href=\"{$url}\">
                <i class=\"{$icon} me-2\"></i>
                {$text}
            </a>";
}
?>

<!-- Sidebar -->
<div class="col-md-3 col-lg-2 px-0">
    <div class="sidebar">
        <div class="p-3">
            <h5 class="text-white mb-0">
                <i class="fab fa-whatsapp me-2"></i>
                Admin Panel
            </h5>
        </div>
        <nav class="nav flex-column p-3">
            <!-- Main Navigation -->
            <?php foreach ($nav_items as $key => $item): ?>
                <?php echo renderNavItem($item); ?>
            <?php endforeach; ?>
            
            <!-- Divider -->
            <hr class="text-white-50">
            
            <!-- Logout -->
            <a class="nav-link" href="../logout.php">
                <i class="fas fa-sign-out-alt me-2"></i>
                Logout
            </a>
        </nav>
    </div>
</div>

