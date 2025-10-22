<?php
/**
 * Quick Access Page
 * Provides easy access to important scripts and test pages
 */

require_once 'config/config.php';

// Check if user is logged in
$is_logged_in = isLoggedIn();
$user_type = $_SESSION['user_type'] ?? '';
$user_name = $_SESSION['user_name'] ?? '';

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quick Access - WhatsApp Marketing Platform</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .main-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .access-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            max-width: 800px;
            width: 100%;
            overflow: hidden;
        }
        .card-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px;
            text-align: center;
        }
        .card-body {
            padding: 30px;
        }
        .btn-custom {
            border-radius: 25px;
            padding: 12px 25px;
            font-weight: 500;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin: 5px;
        }
        .btn-custom:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }
        .section {
            margin-bottom: 30px;
        }
        .section h3 {
            color: #495057;
            border-bottom: 2px solid #e9ecef;
            padding-bottom: 10px;
            margin-bottom: 20px;
        }
        .user-info {
            background: #e9ecef;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
            font-size: 0.9rem;
        }
        .user-info strong {
            color: #495057;
        }
    </style>
</head>
<body>
    <div class="main-container">
        <div class="access-card">
            <div class="card-header">
                <h1><i class="fas fa-tools"></i> Quick Access Panel</h1>
                <p>WhatsApp Marketing Platform - System Tools</p>
            </div>
            
            <div class="card-body">
                <?php if ($is_logged_in): ?>
                    <div class="user-info">
                        <strong>Logged in as:</strong> <?php echo htmlspecialchars($user_name); ?> 
                        <?php if ($user_type): ?>
                            (<?php echo htmlspecialchars($user_type); ?>)
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                
                <div class="section">
                    <h3><i class="fas fa-database"></i> Database Management</h3>
                    <a href="fix_database.php" class="btn btn-primary btn-custom">
                        <i class="fas fa-wrench"></i> Fix Database Schema
                    </a>
                    <a href="test_permissions.php" class="btn btn-info btn-custom">
                        <i class="fas fa-shield-alt"></i> Test Permissions
                    </a>
                </div>
                
                <div class="section">
                    <h3><i class="fas fa-exclamation-triangle"></i> Error Page Testing</h3>
                    <?php if ($is_logged_in): ?>
                        <a href="test_error_pages.php" class="btn btn-warning btn-custom">
                            <i class="fas fa-bug"></i> Test Error Pages
                        </a>
                    <?php else: ?>
                        <p class="text-muted">Please login to test error pages</p>
                    <?php endif; ?>
                </div>
                
                <div class="section">
                    <h3><i class="fas fa-cogs"></i> System Access</h3>
                    <?php if ($is_logged_in): ?>
                        <?php if ($user_type === 'admin'): ?>
                            <a href="admin/dashboard.php" class="btn btn-success btn-custom">
                                <i class="fas fa-tachometer-alt"></i> Admin Dashboard
                            </a>
                        <?php else: ?>
                            <a href="sender/dashboard.php" class="btn btn-success btn-custom">
                                <i class="fas fa-home"></i> Sender Dashboard
                            </a>
                        <?php endif; ?>
                    <?php else: ?>
                        <a href="login.php" class="btn btn-success btn-custom">
                            <i class="fas fa-sign-in-alt"></i> Login
                        </a>
                    <?php endif; ?>
                    
                    <a href="index.php" class="btn btn-secondary btn-custom">
                        <i class="fas fa-home"></i> Main Site
                    </a>
                </div>
                
                <div class="section">
                    <h3><i class="fas fa-info-circle"></i> Information</h3>
                    <p class="text-muted">
                        <strong>Current Status:</strong> 
                        <?php if ($is_logged_in): ?>
                            <span class="text-success">Logged In</span>
                        <?php else: ?>
                            <span class="text-warning">Not Logged In</span>
                        <?php endif; ?>
                    </p>
                    <p class="text-muted">
                        <strong>Error Handling:</strong> Custom error pages are now configured for 401, 403, 404, and 500 errors.
                    </p>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
