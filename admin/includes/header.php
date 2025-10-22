<?php
/**
 * Admin Header Component
 * Unified header for all admin pages
 */

// Get page title from parameter or default
$page_title = $page_title ?? 'Admin Panel';
$show_export_buttons = $show_export_buttons ?? false;
$export_actions = $export_actions ?? [];
?>

<!-- Header -->
<div class="bg-white shadow-sm p-3 mb-4">
    <div class="d-flex justify-content-between align-items-center">
        <h4 class="mb-0"><?php echo htmlspecialchars($page_title); ?></h4>
        <div class="d-flex align-items-center">
            <?php if ($show_export_buttons && !empty($export_actions)): ?>
                <div class="btn-group me-3">
                    <?php foreach ($export_actions as $action => $label): ?>
                        <a href="?action=<?php echo $action; ?>" class="btn btn-primary btn-sm">
                            <i class="fas fa-file-<?php echo $action === 'export_pdf' ? 'pdf' : 'excel'; ?> me-1"></i>
                            <?php echo htmlspecialchars($label); ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            
            <span class="text-muted me-3">Welcome, <?php echo htmlspecialchars($_SESSION['user_name']); ?></span>
            <div class="dropdown">
                <button class="btn btn-outline-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">
                    <i class="fas fa-user-circle me-1"></i>
                    Admin
                </button>
                <ul class="dropdown-menu">
                    <li><a class="dropdown-item" href="profile.php"><i class="fas fa-user me-2"></i>Profile</a></li>
                    <li><a class="dropdown-item" href="settings.php"><i class="fas fa-cog me-2"></i>Settings</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
                </ul>
            </div>
        </div>
    </div>
</div>

