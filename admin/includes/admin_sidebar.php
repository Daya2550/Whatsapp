<style>
html, body { height: 100%; }
body { overflow-y: auto; }
.container-fluid > .row { min-height: 100vh; }
.sidebar { position: sticky; top: 0; height: 100vh; overflow-y: auto; }
</style>
<div class="sidebar">
    <div class="p-3">
        <h5 class="text-white mb-0">
            <i class="fas fa-shield-alt me-2"></i>
            Admin Panel
        </h5>
    </div>
    <nav class="nav flex-column p-3">
        <a class="nav-link <?php echo (basename($_SERVER['PHP_SELF']) == 'dashboard.php') ? 'active' : ''; ?>" href="dashboard.php">
            <i class="fas fa-tachometer-alt me-2"></i>
            Dashboard
        </a>
        <a class="nav-link <?php echo (basename($_SERVER['PHP_SELF']) == 'senders.php') ? 'active' : ''; ?>" href="senders.php">
            <i class="fas fa-users me-2"></i>
            Manage Senders
        </a>
        <a class="nav-link <?php echo (basename($_SERVER['PHP_SELF']) == 'subscriptions.php' || basename($_SERVER['PHP_SELF']) == 'subscription_management.php') ? 'active' : ''; ?>" href="subscriptions.php">
            <i class="fas fa-credit-card me-2"></i>
            Subscriptions
        </a>
        <a class="nav-link <?php echo (basename($_SERVER['PHP_SELF']) == 'messages.php') ? 'active' : ''; ?>" href="messages.php">
            <i class="fas fa-envelope-open-text me-2"></i>
            Messages
        </a>
        <a class="nav-link <?php echo (basename($_SERVER['PHP_SELF']) == 'bulk-messaging.php') ? 'active' : ''; ?>" href="bulk-messaging.php">
            <i class="fas fa-bullhorn me-2"></i>
            Bulk Messaging
        </a>
        <a class="nav-link <?php echo (basename($_SERVER['PHP_SELF']) == 'impersonate.php' || basename($_SERVER['PHP_SELF']) == 'impersonate_start.php' || basename($_SERVER['PHP_SELF']) == 'impersonate_stop.php') ? 'active' : ''; ?>" href="impersonate.php">
            <i class="fas fa-user-secret me-2"></i>
            Impersonate Sender
        </a>
        <a class="nav-link <?php echo (basename($_SERVER['PHP_SELF']) == 'contacts-dashboard.php') ? 'active' : ''; ?>" href="contacts-dashboard.php">
            <i class="fas fa-address-book me-2"></i>
            Contacts Dashboard
        </a>
        <a class="nav-link <?php echo (basename($_SERVER['PHP_SELF']) == 'activity-logs.php') ? 'active' : ''; ?>" href="activity-logs.php">
            <i class="fas fa-history me-2"></i>
            Activity Logs
        </a>
        <a class="nav-link <?php echo (basename($_SERVER['PHP_SELF']) == 'data-management.php') ? 'active' : ''; ?>" href="data-management.php">
            <i class="fas fa-database me-2"></i>
            Data Management
        </a>
        <a class="nav-link <?php echo (basename($_SERVER['PHP_SELF']) == 'admin-management.php') ? 'active' : ''; ?>" href="admin-management.php">
            <i class="fas fa-user-cog me-2"></i>
            Admin Management
        </a>
        <a class="nav-link <?php echo (basename($_SERVER['PHP_SELF']) == 'settings.php') ? 'active' : ''; ?>" href="settings.php">
            <i class="fas fa-cog me-2"></i>
            Settings
        </a>
        <hr class="text-white-50">
        <a class="nav-link" href="../logout.php">
            <i class="fas fa-sign-out-alt me-2"></i>
            Logout
        </a>
    </nav>
</div>
