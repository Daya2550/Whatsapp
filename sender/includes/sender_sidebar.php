<?php
// Reusable Sender Sidebar
$current = basename($_SERVER['PHP_SELF']);

$menuItems = [
    ['file' => 'dashboard.php', 'icon' => 'fas fa-tachometer-alt', 'label' => 'Dashboard'],
    ['file' => 'contacts.php', 'icon' => 'fas fa-address-book', 'label' => 'Contacts'],
    ['file' => 'classes.php', 'icon' => 'fas fa-layer-group', 'label' => 'Classes'],
    ['file' => 'compose.php', 'icon' => 'fas fa-edit', 'label' => 'Compose'],
    ['file' => 'schedule.php', 'icon' => 'fas fa-clock', 'label' => 'Schedule'],
    ['file' => 'dynamic_schedule.php', 'icon' => 'fas fa-calendar-alt', 'label' => 'Dynamic Schedule'],
    ['file' => 'special_dates.php', 'icon' => 'fas fa-birthday-cake', 'label' => 'Special Dates'],
    ['file' => 'schedule_management.php', 'icon' => 'fas fa-sliders-h', 'label' => 'Schedule Management'],
    ['file' => 'templates.php', 'icon' => 'fas fa-file-alt', 'label' => 'Templates'],
    ['file' => 'messages.php', 'icon' => 'fas fa-envelope', 'label' => 'Messages'],
    ['file' => 'message-limits.php', 'icon' => 'fas fa-chart-line', 'label' => 'Message Limits'],
    ['file' => 'subscription.php', 'icon' => 'fas fa-credit-card', 'label' => 'Subscription'],
    ['file' => 'profile.php', 'icon' => 'fas fa-user', 'label' => 'Profile'],
    ['file' => 'enhanced-profile.php', 'icon' => 'fas fa-user-cog', 'label' => 'Enhanced Profile'],
];
?>
<style>
    html, body { height: 100%; }
    body { overflow-y: auto; }
    .sidebar {
        position: sticky;
        top: 0;
        height: 100vh;
        overflow-y: auto;
    }
    /* Ensure main area can scroll when content overflows */
    .main-content {
        min-height: 100vh;
        overflow-x: hidden;
    }
    /* Layout columns should stretch full height */
    .container-fluid > .row { min-height: 100vh; }
    /* Better small-screen handling for sidebar */
    @media (max-width: 991.98px) {
        .sidebar { height: auto; max-height: 60vh; }
    }
    /* Improve sidebar nav spacing on small screens */
    .sidebar .nav-link { word-break: break-word; }
</style>
<div class="sidebar">
    <div class="p-3">
        <h5 class="text-white mb-0">
            <i class="fab fa-whatsapp me-2"></i>
            Sender Panel
        </h5>
    </div>
    <nav class="nav flex-column p-3">
        <?php foreach ($menuItems as $item): ?>
            <a class="nav-link <?php echo $current === $item['file'] ? 'active' : ''; ?>" href="<?php echo $item['file']; ?>">
                <i class="<?php echo $item['icon']; ?> me-2"></i>
                <?php echo $item['label']; ?>
            </a>
        <?php endforeach; ?>
        <hr class="text-white-50">
        <a class="nav-link" href="../logout.php">
            <i class="fas fa-sign-out-alt me-2"></i>
            Logout
        </a>
    </nav>
</div>


