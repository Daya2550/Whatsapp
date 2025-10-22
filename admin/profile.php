<?php
require_once '../config/config.php';
requireAdmin();

$database = new Database();
$conn = $database->getConnection();

// Handle form submissions
if ($_POST) {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update_profile') {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        
        if ($name && $email) {
            // Check if email already exists for another admin
            $query = "SELECT id FROM admins WHERE email = ? AND id != ?";
            $stmt = $conn->prepare($query);
            $stmt->execute([$email, $_SESSION['user_id']]);
            
            if ($stmt->fetch()) {
                $_SESSION['error'] = "Email already exists!";
            } else {
                $query = "UPDATE admins SET name = ?, email = ? WHERE id = ?";
                $stmt = $conn->prepare($query);
                $stmt->execute([$name, $email, $_SESSION['user_id']]);
                
                // Update session
                $_SESSION['user_name'] = $name;
                $_SESSION['user_email'] = $email;
                
                // Log activity
                $query = "INSERT INTO activity_logs (admin_id, action, details) VALUES (?, ?, ?)";
                $stmt = $conn->prepare($query);
                $stmt->execute([
                    $_SESSION['user_id'],
                    'profile_updated',
                    "Profile updated: $name ($email)"
                ]);
                
                $_SESSION['success'] = "Profile updated successfully!";
            }
        } else {
            $_SESSION['error'] = "Name and email are required!";
        }
    }
    
    if ($action === 'change_password') {
        $current_password = $_POST['current_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        
        if ($current_password && $new_password && $confirm_password) {
            // Verify current password
            $query = "SELECT password FROM admins WHERE id = ?";
            $stmt = $conn->prepare($query);
            $stmt->execute([$_SESSION['user_id']]);
            $admin = $stmt->fetch();
            
            if (password_verify($current_password, $admin['password'])) {
                if ($new_password === $confirm_password) {
                    if (strlen($new_password) >= 6) {
                        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                        
                        $query = "UPDATE admins SET password = ? WHERE id = ?";
                        $stmt = $conn->prepare($query);
                        $stmt->execute([$hashed_password, $_SESSION['user_id']]);
                        
                        // Log activity
                        $query = "INSERT INTO activity_logs (admin_id, action, details) VALUES (?, ?, ?)";
                        $stmt = $conn->prepare($query);
                        $stmt->execute([
                            $_SESSION['user_id'],
                            'password_changed',
                            'Password changed successfully'
                        ]);
                        
                        $_SESSION['success'] = "Password changed successfully!";
                    } else {
                        $_SESSION['error'] = "Password must be at least 6 characters long!";
                    }
                } else {
                    $_SESSION['error'] = "New passwords do not match!";
                }
            } else {
                $_SESSION['error'] = "Current password is incorrect!";
            }
        } else {
            $_SESSION['error'] = "All password fields are required!";
        }
    }
}

// Get current admin details
$query = "SELECT * FROM admins WHERE id = ?";
$stmt = $conn->prepare($query);
$stmt->execute([$_SESSION['user_id']]);
$admin = $stmt->fetch();

// Get recent activity for this admin
$query = "SELECT * FROM activity_logs WHERE admin_id = ? ORDER BY created_at DESC LIMIT 10";
$stmt = $conn->prepare($query);
$stmt->execute([$_SESSION['user_id']]);
$recent_activity = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .sidebar {
            min-height: 100vh;
            background: linear-gradient(135deg, #25D366 0%, #128C7E 100%);
        }
        .sidebar .nav-link {
            color: rgba(255, 255, 255, 0.8);
            padding: 0.75rem 1rem;
            border-radius: 0.5rem;
            margin: 0.25rem 0;
        }
        .sidebar .nav-link:hover,
        .sidebar .nav-link.active {
            color: white;
            background: rgba(255, 255, 255, 0.1);
        }
        .main-content {
            background-color: #f8f9fa;
            min-height: 100vh;
        }
        .stat-card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            transition: transform 0.2s;
        }
        .stat-card:hover {
            transform: translateY(-2px);
        }
        .profile-avatar {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: linear-gradient(135deg, #25D366 0%, #128C7E 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 48px;
            color: white;
            margin: 0 auto 20px;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-3 col-lg-2 px-0">
                <?php include __DIR__ . '/includes/admin_sidebar.php'; ?>
            </div>
            
            <!-- Main Content -->
            <div class="col-md-9 col-lg-10">
                <div class="main-content">
                    <!-- Header -->
                    <div class="bg-white shadow-sm p-3 mb-4">
                        <div class="d-flex justify-content-between align-items-center">
                            <h4 class="mb-0">My Profile</h4>
                            <div class="d-flex align-items-center">
                                <span class="text-muted me-3">Welcome, <?php echo $_SESSION['user_name']; ?></span>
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

                    <?php if (isset($_SESSION['success'])): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <?php if (isset($_SESSION['error'])): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <div class="row">
                        <!-- Profile Information -->
                        <div class="col-md-8">
                            <div class="stat-card p-4">
                                <div class="text-center mb-4">
                                    <div class="profile-avatar">
                                        <i class="fas fa-user-shield"></i>
                                    </div>
                                    <h4><?php echo htmlspecialchars($admin['name']); ?></h4>
                                    <p class="text-muted"><?php echo htmlspecialchars($admin['email']); ?></p>
                                    <span class="badge bg-<?php echo $admin['role'] === 'super_admin' ? 'danger' : 'primary'; ?> fs-6">
                                        <?php echo ucfirst(str_replace('_', ' ', $admin['role'])); ?>
                                    </span>
                                </div>
                                
                                <!-- Update Profile Form -->
                                <form method="POST" class="mb-4">
                                    <input type="hidden" name="action" value="update_profile">
                                    
                                    <h5 class="mb-3">
                                        <i class="fas fa-edit me-2"></i>
                                        Update Profile
                                    </h5>
                                    
                                    <div class="row">
                                        <div class="col-md-6">
                                            <label class="form-label">Full Name</label>
                                            <input type="text" name="name" class="form-control" 
                                                   value="<?php echo htmlspecialchars($admin['name']); ?>" required>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Email Address</label>
                                            <input type="email" name="email" class="form-control" 
                                                   value="<?php echo htmlspecialchars($admin['email']); ?>" required>
                                        </div>
                                    </div>
                                    
                                    <div class="text-end mt-3">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-save me-1"></i>
                                            Update Profile
                                        </button>
                                    </div>
                                </form>
                                
                                <hr>
                                
                                <!-- Change Password Form -->
                                <form method="POST">
                                    <input type="hidden" name="action" value="change_password">
                                    
                                    <h5 class="mb-3">
                                        <i class="fas fa-lock me-2"></i>
                                        Change Password
                                    </h5>
                                    
                                    <div class="row">
                                        <div class="col-md-4">
                                            <label class="form-label">Current Password</label>
                                            <input type="password" name="current_password" class="form-control" required>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">New Password</label>
                                            <input type="password" name="new_password" class="form-control" required minlength="6">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Confirm New Password</label>
                                            <input type="password" name="confirm_password" class="form-control" required minlength="6">
                                        </div>
                                    </div>
                                    
                                    <div class="text-end mt-3">
                                        <button type="submit" class="btn btn-warning">
                                            <i class="fas fa-key me-1"></i>
                                            Change Password
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                        
                        <!-- Account Information & Recent Activity -->
                        <div class="col-md-4">
                            <!-- Account Information -->
                            <div class="stat-card p-4 mb-4">
                                <h5 class="mb-3">
                                    <i class="fas fa-info-circle me-2"></i>
                                    Account Information
                                </h5>
                                
                                <div class="mb-3">
                                    <strong>Role:</strong><br>
                                    <span class="badge bg-<?php echo $admin['role'] === 'super_admin' ? 'danger' : 'primary'; ?>">
                                        <?php echo ucfirst(str_replace('_', ' ', $admin['role'])); ?>
                                    </span>
                                </div>
                                
                                <div class="mb-3">
                                    <strong>Member Since:</strong><br>
                                    <span class="text-muted"><?php echo date('F j, Y', strtotime($admin['created_at'])); ?></span>
                                </div>
                                
                                <div class="mb-3">
                                    <strong>Last Updated:</strong><br>
                                    <span class="text-muted"><?php echo date('F j, Y H:i', strtotime($admin['updated_at'])); ?></span>
                                </div>
                                
                                <div class="mb-3">
                                    <strong>Account ID:</strong><br>
                                    <span class="text-muted">#<?php echo $admin['id']; ?></span>
                                </div>
                            </div>
                            
                            <!-- Recent Activity -->
                            <div class="stat-card p-4">
                                <h5 class="mb-3">
                                    <i class="fas fa-history me-2"></i>
                                    Recent Activity
                                </h5>
                                
                                <?php if (empty($recent_activity)): ?>
                                    <p class="text-muted">No recent activity</p>
                                <?php else: ?>
                                    <div class="list-group list-group-flush">
                                        <?php foreach ($recent_activity as $activity): ?>
                                            <div class="list-group-item px-0">
                                                <div class="d-flex justify-content-between align-items-start">
                                                    <div>
                                                        <h6 class="mb-1"><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $activity['action']))); ?></h6>
                                                        <?php if ($activity['details']): ?>
                                                            <small class="text-muted"><?php echo htmlspecialchars($activity['details']); ?></small>
                                                        <?php endif; ?>
                                                    </div>
                                                    <small class="text-muted">
                                                        <?php echo date('M j, H:i', strtotime($activity['created_at'])); ?>
                                                    </small>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="text-center mt-3">
                                        <a href="activity-logs.php" class="btn btn-outline-primary btn-sm">View All Activity</a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
