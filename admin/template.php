<?php
/**
 * Admin Page Template
 * Base template for all admin pages
 */

// Set page-specific variables
$page_title = $page_title ?? 'Admin Panel';
$page_description = $page_description ?? '';
$show_export_buttons = $show_export_buttons ?? false;
$export_actions = $export_actions ?? [];
$additional_css = $additional_css ?? '';
$additional_js = $additional_js ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - <?php echo APP_NAME; ?></title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    
    <!-- Admin Styles -->
    <link href="includes/admin-styles.css" rel="stylesheet">
    
    <!-- Additional CSS -->
    <?php if ($additional_css): ?>
        <?php echo $additional_css; ?>
    <?php endif; ?>
    
    <!-- Page Description -->
    <?php if ($page_description): ?>
        <meta name="description" content="<?php echo htmlspecialchars($page_description); ?>">
    <?php endif; ?>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Include Sidebar -->
            <?php include 'includes/sidebar.php'; ?>
            
            <!-- Main Content -->
            <div class="col-md-9 col-lg-10">
                <div class="main-content">
                    <!-- Include Header -->
                    <?php include 'includes/header.php'; ?>
                    
                    <!-- Messages -->
                    <?php if (isset($message) && $message): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <i class="fas fa-check-circle me-2"></i>
                            <?php echo htmlspecialchars($message); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (isset($error) && $error): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <?php echo htmlspecialchars($error); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Page Content -->
                    <div class="page-content">
                        <!-- Content will be inserted here -->
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- jQuery (if needed) -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    
    <!-- Additional JavaScript -->
    <?php if ($additional_js): ?>
        <?php echo $additional_js; ?>
    <?php endif; ?>
</body>
</html>

