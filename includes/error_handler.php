<?php
/**
 * Custom Error Handler
 * Handles different types of errors with custom error pages
 */

// Prevent direct access
if (!defined('BASE_URL')) {
    define('BASE_URL', 'http://localhost/');
}

/**
 * Display custom error page
 * @param int $error_code HTTP error code
 * @param string $title Error title
 * @param string $message Error message
 * @param string $description Additional description
 */
function displayErrorPage($error_code, $title, $message, $description = '') {
    http_response_code($error_code);
    
    // Clear any output buffers
    while (ob_get_level()) {
        ob_end_clean();
    }
    
    // Set content type
    header('Content-Type: text/html; charset=utf-8');
    
    // Get user info for personalized messages
    $is_logged_in = isset($_SESSION['user_id']);
    $user_name = $_SESSION['user_name'] ?? 'Guest';
    $user_type = $_SESSION['user_type'] ?? '';
    
    // Define error icons and colors
    $error_config = [
        401 => ['icon' => '🔒', 'color' => 'warning', 'bg_color' => 'bg-warning'],
        403 => ['icon' => '🚫', 'color' => 'danger', 'bg_color' => 'bg-danger'],
        404 => ['icon' => '🔍', 'color' => 'info', 'bg_color' => 'bg-info'],
        500 => ['icon' => '⚙️', 'color' => 'secondary', 'bg_color' => 'bg-secondary']
    ];
    
    $config = $error_config[$error_code] ?? ['icon' => '❌', 'color' => 'danger', 'bg_color' => 'bg-danger'];
    
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title><?php echo htmlspecialchars($title); ?> - Error <?php echo $error_code; ?></title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
        <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
        <style>
            body {
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                min-height: 100vh;
                font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            }
            .error-container {
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 20px;
            }
            .error-card {
                background: rgba(255, 255, 255, 0.95);
                backdrop-filter: blur(10px);
                border-radius: 20px;
                box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
                max-width: 600px;
                width: 100%;
                overflow: hidden;
            }
            .error-header {
                background: linear-gradient(135deg, #dc3545 0%, #c82333 100%);
                color: white;
                padding: 30px;
                text-align: center;
            }
            .error-icon {
                font-size: 4rem;
                margin-bottom: 15px;
                display: block;
            }
            .error-code {
                font-size: 3rem;
                font-weight: bold;
                margin-bottom: 10px;
            }
            .error-title {
                font-size: 1.5rem;
                font-weight: 600;
                margin-bottom: 5px;
            }
            .error-body {
                padding: 30px;
            }
            .error-message {
                font-size: 1.1rem;
                color: #6c757d;
                margin-bottom: 20px;
                line-height: 1.6;
            }
            .error-description {
                background: #f8f9fa;
                border-left: 4px solid #dc3545;
                padding: 15px;
                margin-bottom: 25px;
                border-radius: 0 5px 5px 0;
            }
            .error-actions {
                display: flex;
                gap: 10px;
                flex-wrap: wrap;
                justify-content: center;
            }
            .btn-custom {
                border-radius: 25px;
                padding: 10px 25px;
                font-weight: 500;
                transition: all 0.3s ease;
                text-decoration: none;
                display: inline-flex;
                align-items: center;
                gap: 8px;
            }
            .btn-custom:hover {
                transform: translateY(-2px);
                box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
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
            @media (max-width: 768px) {
                .error-container {
                    padding: 10px;
                }
                .error-header {
                    padding: 20px;
                }
                .error-body {
                    padding: 20px;
                }
                .error-actions {
                    flex-direction: column;
                }
            }
        </style>
    </head>
    <body>
        <div class="error-container">
            <div class="error-card">
                <div class="error-header">
                    <span class="error-icon"><?php echo $config['icon']; ?></span>
                    <div class="error-code"><?php echo $error_code; ?></div>
                    <div class="error-title"><?php echo htmlspecialchars($title); ?></div>
                </div>
                
                <div class="error-body">
                    <?php if ($is_logged_in): ?>
                        <div class="user-info">
                            <strong>Logged in as:</strong> <?php echo htmlspecialchars($user_name); ?> 
                            <?php if ($user_type): ?>
                                (<?php echo htmlspecialchars($user_type); ?>)
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    
                    <div class="error-message">
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                    
                    <?php if ($description): ?>
                        <div class="error-description">
                            <strong>Details:</strong> <?php echo htmlspecialchars($description); ?>
                        </div>
                    <?php endif; ?>
                    
                    <div class="error-actions">
                        <?php if ($error_code === 401): ?>
                            <!-- Unauthorized - Show login link -->
                            <a href="<?php echo BASE_URL; ?>login.php" class="btn btn-primary btn-custom">
                                <i class="fas fa-sign-in-alt"></i> Login
                            </a>
                        <?php elseif ($error_code === 403): ?>
                            <!-- Forbidden - Show dashboard or contact admin -->
                            <?php if ($is_logged_in && $user_type === 'admin'): ?>
                                <a href="<?php echo BASE_URL; ?>admin/dashboard.php" class="btn btn-primary btn-custom">
                                    <i class="fas fa-tachometer-alt"></i> Admin Dashboard
                                </a>
                            <?php elseif ($is_logged_in): ?>
                                <a href="<?php echo BASE_URL; ?>sender/dashboard.php" class="btn btn-primary btn-custom">
                                    <i class="fas fa-home"></i> Dashboard
                                </a>
                            <?php else: ?>
                                <a href="<?php echo BASE_URL; ?>login.php" class="btn btn-primary btn-custom">
                                    <i class="fas fa-sign-in-alt"></i> Login
                                </a>
                            <?php endif; ?>
                        <?php elseif ($error_code === 404): ?>
                            <!-- Not Found - Show home page -->
                            <a href="<?php echo BASE_URL; ?>" class="btn btn-primary btn-custom">
                                <i class="fas fa-home"></i> Home Page
                            </a>
                        <?php endif; ?>
                        
                        <a href="javascript:history.back()" class="btn btn-secondary btn-custom">
                            <i class="fas fa-arrow-left"></i> Go Back
                        </a>
                        
                        <a href="<?php echo BASE_URL; ?>" class="btn btn-outline-primary btn-custom">
                            <i class="fas fa-home"></i> Home
                        </a>
                    </div>
                </div>
            </div>
        </div>
        
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    </body>
    </html>
    <?php
    exit();
}

/**
 * Handle unauthorized access (401)
 */
function handleUnauthorized() {
    displayErrorPage(
        401,
        'Unauthorized Access',
        'You need to be logged in to access this page.',
        'Please login with your credentials to continue.'
    );
}

/**
 * Handle forbidden access (403)
 */
function handleForbidden($permission = '') {
    $message = 'You do not have permission to access this page.';
    $description = '';
    
    if ($permission) {
        $description = "Required permission: {$permission}";
    }
    
    displayErrorPage(
        403,
        'Access Forbidden',
        $message,
        $description
    );
}

/**
 * Handle page not found (404)
 */
function handleNotFound($url = '') {
    $message = 'The page you are looking for could not be found.';
    $description = '';
    
    if ($url) {
        $description = "Requested URL: {$url}";
    }
    
    displayErrorPage(
        404,
        'Page Not Found',
        $message,
        $description
    );
}

/**
 * Handle server error (500)
 */
function handleServerError($error_message = '') {
    $description = '';
    
    if ($error_message) {
        $description = "Error: {$error_message}";
    }
    
    displayErrorPage(
        500,
        'Server Error',
        'Something went wrong on our end. Please try again later.',
        $description
    );
}

/**
 * Enhanced permission check with error handling
 */
function requirePermissionWithError($permission) {
    if (!isLoggedIn()) {
        handleUnauthorized();
    }
    
    if ($_SESSION['user_type'] !== 'admin') {
        handleForbidden($permission);
    }
    
    if (!hasPermission($permission)) {
        handleForbidden($permission);
    }
}

/**
 * Enhanced super admin check with error handling
 */
function requireSuperAdminWithError() {
    if (!isLoggedIn()) {
        handleUnauthorized();
    }
    
    if ($_SESSION['user_type'] !== 'admin') {
        handleForbidden('admin access');
    }
    
    if (!hasPermission('manage_admins')) {
        handleForbidden('manage_admins');
    }
}
?>
