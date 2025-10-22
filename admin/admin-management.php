<?php
require_once '../config/config.php';
requireSuperAdmin(); // Only super admins can manage other admins

$database = new Database();
$conn = $database->getConnection();

$message = '';
$message_type = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'create_admin':
            $name = trim($_POST['name']);
            $email = trim($_POST['email']);
            $password = $_POST['password'];
            $role = $_POST['role'];
            $permissions = $_POST['permissions'] ?? [];
            
            // Validate input
            if (empty($name) || empty($email) || empty($password)) {
                $message = 'All fields are required';
                $message_type = 'danger';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $message = 'Invalid email format';
                $message_type = 'danger';
            } else {
                // Check if email already exists
                $query = "SELECT id FROM admins WHERE email = :email";
                $stmt = $conn->prepare($query);
                $stmt->bindParam(':email', $email);
                $stmt->execute();
                
                if ($stmt->fetch()) {
                    $message = 'Email already exists';
                    $message_type = 'danger';
                } else {
                    // Hash password
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    
                    // Insert admin
                    $query = "INSERT INTO admins (name, email, password, role, permissions, created_at) 
                              VALUES (:name, :email, :password, :role, :permissions, NOW())";
                    
                    $stmt = $conn->prepare($query);
                    $stmt->bindParam(':name', $name);
                    $stmt->bindParam(':email', $email);
                    $stmt->bindParam(':password', $hashed_password);
                    $stmt->bindParam(':role', $role);
                    $stmt->bindParam(':permissions', json_encode($permissions));
                    
                    if ($stmt->execute()) {
                        $admin_id = $conn->lastInsertId();
                        
                        // Log activity
                        logActivity('Admin Created', "New admin created: $name", null, $_SESSION['user_id']);
                        
                        $message = 'Admin created successfully';
                        $message_type = 'success';
                    } else {
                        $message = 'Failed to create admin';
                        $message_type = 'danger';
                    }
                }
            }
            break;
            
        case 'update_admin':
            $admin_id = $_POST['admin_id'];
            $name = trim($_POST['name']);
            $email = trim($_POST['email']);
            $role = $_POST['role'];
            $permissions = $_POST['permissions'] ?? [];
            $status = $_POST['status'];
            
            // Validate input
            if (empty($name) || empty($email)) {
                $message = 'Name and email are required';
                $message_type = 'danger';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $message = 'Invalid email format';
                $message_type = 'danger';
            } else {
                // Check if email exists for other admins
                $query = "SELECT id FROM admins WHERE email = :email AND id != :admin_id";
                $stmt = $conn->prepare($query);
                $stmt->bindParam(':email', $email);
                $stmt->bindParam(':admin_id', $admin_id);
                $stmt->execute();
                
                if ($stmt->fetch()) {
                    $message = 'Email already exists';
                    $message_type = 'danger';
                } else {
                    // Update admin
                    $query = "UPDATE admins SET name = :name, email = :email, role = :role, 
                              permissions = :permissions, status = :status, updated_at = NOW() 
                              WHERE id = :admin_id";
                    
                    $stmt = $conn->prepare($query);
                    $stmt->bindParam(':name', $name);
                    $stmt->bindParam(':email', $email);
                    $stmt->bindParam(':role', $role);
                    $stmt->bindParam(':permissions', json_encode($permissions));
                    $stmt->bindParam(':status', $status);
                    $stmt->bindParam(':admin_id', $admin_id);
                    
                    if ($stmt->execute()) {
                        // Log activity
                        logActivity('Admin Updated', "Admin updated: $name", null, $_SESSION['user_id']);
                        
                        $message = 'Admin updated successfully';
                        $message_type = 'success';
                    } else {
                        $message = 'Failed to update admin';
                        $message_type = 'danger';
                    }
                }
            }
            break;
            
        case 'delete_admin':
            $admin_id = $_POST['admin_id'];
            
            // Prevent self-deletion
            if ($admin_id == $_SESSION['user_id']) {
                $message = 'You cannot delete your own account';
                $message_type = 'danger';
            } else {
                // Get admin name for logging
                $query = "SELECT name FROM admins WHERE id = :admin_id";
                $stmt = $conn->prepare($query);
                $stmt->bindParam(':admin_id', $admin_id);
                $stmt->execute();
                $admin = $stmt->fetch();
                
                if ($admin) {
                    // Delete admin
                    $query = "DELETE FROM admins WHERE id = :admin_id";
                    $stmt = $conn->prepare($query);
                    $stmt->bindParam(':admin_id', $admin_id);
                    
                    if ($stmt->execute()) {
                        // Log activity
                        logActivity('Admin Deleted', "Admin deleted: " . $admin['name'], null, $_SESSION['user_id']);
                        
                        $message = 'Admin deleted successfully';
                        $message_type = 'success';
                    } else {
                        $message = 'Failed to delete admin';
                        $message_type = 'danger';
                    }
                }
            }
            break;
            
        case 'change_password':
            $admin_id = $_POST['admin_id'];
            $new_password = $_POST['new_password'];
            $confirm_password = $_POST['confirm_password'];
            
            if (empty($new_password)) {
                $message = 'Password is required';
                $message_type = 'danger';
            } elseif ($new_password !== $confirm_password) {
                $message = 'Passwords do not match';
                $message_type = 'danger';
            } elseif (strlen($new_password) < 6) {
                $message = 'Password must be at least 6 characters';
                $message_type = 'danger';
            } else {
                // Hash new password
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                
                // Update password
                $query = "UPDATE admins SET password = :password, updated_at = NOW() WHERE id = :admin_id";
                $stmt = $conn->prepare($query);
                $stmt->bindParam(':password', $hashed_password);
                $stmt->bindParam(':admin_id', $admin_id);
                
                if ($stmt->execute()) {
                    // Log activity
                    logActivity('Password Changed', 'Admin password changed', null, $_SESSION['user_id']);
                    
                    $message = 'Password changed successfully';
                    $message_type = 'success';
                } else {
                    $message = 'Failed to change password';
                    $message_type = 'danger';
                }
            }
            break;
    }
}

// Get all admins
$query = "SELECT * FROM admins ORDER BY created_at DESC";
$stmt = $conn->prepare($query);
$stmt->execute();
$admins = $stmt->fetchAll();

// Get current admin info
$current_admin_id = $_SESSION['user_id'];
$query = "SELECT * FROM admins WHERE id = :admin_id";
$stmt = $conn->prepare($query);
$stmt->bindParam(':admin_id', $current_admin_id);
$stmt->execute();
$current_admin = $stmt->fetch();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Management - <?php echo APP_NAME; ?></title>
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
        .admin-card {
            border: 1px solid #e9ecef;
            border-radius: 10px;
            transition: all 0.3s ease;
        }
        .admin-card:hover {
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }
        .permission-badge {
            font-size: 0.75rem;
            margin: 0.1rem;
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
                            <h4 class="mb-0">
                                <i class="fas fa-user-shield me-2"></i>
                                Admin Management
                            </h4>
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
                    
                    <!-- Alert Messages -->
                    <?php if ($message): ?>
                        <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                            <?php echo htmlspecialchars($message); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <div class="row">
                        <!-- Create New Admin -->
                        <div class="col-lg-4 mb-4">
                            <div class="stat-card p-4">
                                <h5 class="mb-4">
                                    <i class="fas fa-plus-circle me-2"></i>
                                    Create New Admin
                                </h5>
                                
                                <form method="POST">
                                    <input type="hidden" name="action" value="create_admin">
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Full Name</label>
                                        <input type="text" name="name" class="form-control" required>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Email Address</label>
                                        <input type="email" name="email" class="form-control" required>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Password</label>
                                        <input type="password" name="password" class="form-control" required minlength="6">
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Role</label>
                                        <select name="role" class="form-select">
                                            <option value="admin">Admin</option>
                                            <option value="super_admin">Super Admin</option>
                                        </select>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Permissions</label>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage_senders" id="perm_senders">
                                            <label class="form-check-label" for="perm_senders">Manage Senders</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage_messages" id="perm_messages">
                                            <label class="form-check-label" for="perm_messages">Manage Messages</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage_subscriptions" id="perm_subscriptions">
                                            <label class="form-check-label" for="perm_subscriptions">Manage Subscriptions</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="view_reports" id="perm_reports">
                                            <label class="form-check-label" for="perm_reports">View Reports</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage_admins" id="perm_admins">
                                            <label class="form-check-label" for="perm_admins">Manage Admins</label>
                                        </div>
                                    </div>
                                    
                                    <button type="submit" class="btn btn-success w-100">
                                        <i class="fas fa-plus me-1"></i>
                                        Create Admin
                                    </button>
                                </form>
                            </div>
                        </div>
                        
                        <!-- Admin List -->
                        <div class="col-lg-8">
                            <div class="stat-card p-4">
                                <h5 class="mb-4">
                                    <i class="fas fa-users me-2"></i>
                                    Admin Accounts (<?php echo count($admins); ?>)
                                </h5>
                                
                                <div class="row">
                                    <?php foreach ($admins as $admin): ?>
                                        <div class="col-md-6 mb-3">
                                            <div class="admin-card p-3">
                                                <div class="d-flex justify-content-between align-items-start mb-2">
                                                    <div>
                                                        <h6 class="mb-1"><?php echo htmlspecialchars($admin['name']); ?></h6>
                                                        <small class="text-muted"><?php echo htmlspecialchars($admin['email']); ?></small>
                                                    </div>
                                                    <span class="badge bg-<?php echo $admin['role'] === 'super_admin' ? 'danger' : 'primary'; ?>">
                                                        <?php echo ucfirst(str_replace('_', ' ', $admin['role'])); ?>
                                                    </span>
                                                </div>
                                                
                                                <div class="mb-2">
                                                    <small class="text-muted">
                                                        Created: <?php echo date('M j, Y', strtotime($admin['created_at'])); ?>
                                                    </small>
                                                </div>
                                                
                                                <?php if (!empty($admin['permissions'])): ?>
                                                    <div class="mb-2">
                                                        <?php 
                                                        $permissions = json_decode($admin['permissions'], true);
                                                        if (is_array($permissions)):
                                                        ?>
                                                            <?php foreach ($permissions as $permission): ?>
                                                                <span class="badge bg-light text-dark permission-badge">
                                                                    <?php echo ucfirst(str_replace('_', ' ', $permission)); ?>
                                                                </span>
                                                            <?php endforeach; ?>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                                
                                                <div class="btn-group btn-group-sm w-100">
                                                    <button class="btn btn-outline-primary" onclick="editAdmin(<?php echo $admin['id']; ?>)">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <button class="btn btn-outline-warning" onclick="changePassword(<?php echo $admin['id']; ?>)">
                                                        <i class="fas fa-key"></i>
                                                    </button>
                                                    <?php if ($admin['id'] != $_SESSION['user_id']): ?>
                                                        <button class="btn btn-outline-danger" onclick="deleteAdmin(<?php echo $admin['id']; ?>, '<?php echo htmlspecialchars($admin['name']); ?>')">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Edit Admin Modal -->
    <div class="modal fade" id="editAdminModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Admin</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="update_admin">
                        <input type="hidden" name="admin_id" id="edit_admin_id">
                        
                        <div class="mb-3">
                            <label class="form-label">Full Name</label>
                            <input type="text" name="name" id="edit_name" class="form-control" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Email Address</label>
                            <input type="email" name="email" id="edit_email" class="form-control" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Role</label>
                            <select name="role" id="edit_role" class="form-select">
                                <option value="admin">Admin</option>
                                <option value="super_admin">Super Admin</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" id="edit_status" class="form-select">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Permissions</label>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="permissions[]" value="manage_senders" id="edit_perm_senders">
                                <label class="form-check-label" for="edit_perm_senders">Manage Senders</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="permissions[]" value="manage_messages" id="edit_perm_messages">
                                <label class="form-check-label" for="edit_perm_messages">Manage Messages</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="permissions[]" value="manage_subscriptions" id="edit_perm_subscriptions">
                                <label class="form-check-label" for="edit_perm_subscriptions">Manage Subscriptions</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="permissions[]" value="view_reports" id="edit_perm_reports">
                                <label class="form-check-label" for="edit_perm_reports">View Reports</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="permissions[]" value="manage_admins" id="edit_perm_admins">
                                <label class="form-check-label" for="edit_perm_admins">Manage Admins</label>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update Admin</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Change Password Modal -->
    <div class="modal fade" id="changePasswordModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Change Password</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="change_password">
                        <input type="hidden" name="admin_id" id="password_admin_id">
                        
                        <div class="mb-3">
                            <label class="form-label">New Password</label>
                            <input type="password" name="new_password" class="form-control" required minlength="6">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Confirm Password</label>
                            <input type="password" name="confirm_password" class="form-control" required minlength="6">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-warning">Change Password</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteAdminModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Delete Admin</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete admin: <strong id="delete_admin_name"></strong>?</p>
                    <p class="text-danger">This action cannot be undone.</p>
                </div>
                <form method="POST">
                    <input type="hidden" name="action" value="delete_admin">
                    <input type="hidden" name="admin_id" id="delete_admin_id">
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">Delete Admin</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function editAdmin(adminId) {
            // Fetch admin data and populate modal
            fetch(`get_admin.php?id=${adminId}`)
                .then(response => response.json())
                .then(data => {
                    document.getElementById('edit_admin_id').value = data.id;
                    document.getElementById('edit_name').value = data.name;
                    document.getElementById('edit_email').value = data.email;
                    document.getElementById('edit_role').value = data.role;
                    document.getElementById('edit_status').value = data.status || 'active';
                    
                    // Reset checkboxes
                    document.querySelectorAll('#editAdminModal input[type="checkbox"]').forEach(cb => cb.checked = false);
                    
                    // Set permissions
                    if (data.permissions) {
                        const permissions = JSON.parse(data.permissions);
                        permissions.forEach(perm => {
                            const checkbox = document.getElementById(`edit_perm_${perm}`);
                            if (checkbox) checkbox.checked = true;
                        });
                    }
                    
                    new bootstrap.Modal(document.getElementById('editAdminModal')).show();
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Failed to load admin data');
                });
        }
        
        function changePassword(adminId) {
            document.getElementById('password_admin_id').value = adminId;
            new bootstrap.Modal(document.getElementById('changePasswordModal')).show();
        }
        
        function deleteAdmin(adminId, adminName) {
            document.getElementById('delete_admin_id').value = adminId;
            document.getElementById('delete_admin_name').textContent = adminName;
            new bootstrap.Modal(document.getElementById('deleteAdminModal')).show();
        }
    </script>
</body>
</html>
