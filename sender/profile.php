<?php
session_start();
require_once '../config/config.php';
require_once '../includes/auth.php';
require_once '../includes/pdf_generator.php';

// Check if user is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'sender') {
    header('Location: ../login.php');
    exit();
}

$sender_id = $_SESSION['user_id'];
$message = '';
$error = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $database = new Database();
    $conn = $database->getConnection();
    
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'update_profile':
            $name = trim($_POST['name']);
            $email = trim($_POST['email']);
            $company_name = trim($_POST['company_name']);
            $website = trim($_POST['website']);
            $social_links = json_encode([
                'facebook' => $_POST['facebook'] ?? '',
                'twitter' => $_POST['twitter'] ?? '',
                'instagram' => $_POST['instagram'] ?? '',
                'linkedin' => $_POST['linkedin'] ?? ''
            ]);
            
            // Handle profile image upload
            $profile_image = $_POST['current_profile_image'] ?? '';
            if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = '../uploads/profiles/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                
                $file_info = pathinfo($_FILES['profile_image']['name']);
                $file_extension = strtolower($file_info['extension']);
                $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
                
                if (in_array($file_extension, $allowed_extensions)) {
                    $file_name = 'profile_' . $sender_id . '.' . $file_extension;
                    $file_path = $upload_dir . $file_name;
                    
                    if (move_uploaded_file($_FILES['profile_image']['tmp_name'], $file_path)) {
                        $profile_image = 'uploads/profiles/' . $file_name;
                    }
                }
            }
            
            // Handle company logo upload
            $company_logo = $_POST['current_company_logo'] ?? '';
            if (isset($_FILES['company_logo']) && $_FILES['company_logo']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = '../uploads/logos/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                
                $file_info = pathinfo($_FILES['company_logo']['name']);
                $file_extension = strtolower($file_info['extension']);
                $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
                
                if (in_array($file_extension, $allowed_extensions)) {
                    $file_name = 'logo_' . $sender_id . '.' . $file_extension;
                    $file_path = $upload_dir . $file_name;
                    
                    if (move_uploaded_file($_FILES['company_logo']['tmp_name'], $file_path)) {
                        $company_logo = 'uploads/logos/' . $file_name;
                    }
                }
            }
            
            $query = "UPDATE senders SET name = ?, email = ?, company_name = ?, website = ?, social_links = ?, profile_image = ?, company_logo = ? WHERE id = ?";
            $stmt = $conn->prepare($query);
            
            if ($stmt->execute([$name, $email, $company_name, $website, $social_links, $profile_image, $company_logo, $sender_id])) {
                logActivity('Profile Updated', "Profile information updated", $sender_id);
                $message = 'Profile updated successfully';
            } else {
                $error = 'Failed to update profile';
            }
            break;
            
        case 'export_data':
            $export_type = $_POST['export_type'];
            
            switch ($export_type) {
                case 'contacts_pdf':
                    $query = "SELECT * FROM numbers WHERE sender_id = ? ORDER BY name";
                    $stmt = $conn->prepare($query);
                    $stmt->execute([$sender_id]);
                    $contacts = $stmt->fetchAll();
                    
                    PDFGenerator::generateContactsPDF($contacts, 'My Contacts');
                    exit();
                    break;
                    
                case 'contacts_excel':
                    require_once '../includes/excel_generator.php';
                    $query = "SELECT * FROM numbers WHERE sender_id = ? ORDER BY name";
                    $stmt = $conn->prepare($query);
                    $stmt->execute([$sender_id]);
                    $contacts = $stmt->fetchAll();
                    
                    ExcelGenerator::generateContactsExcel($contacts, 'My Contacts');
                    exit();
                    break;
                    
                case 'contacts_vcf':
                    $query = "SELECT * FROM numbers WHERE sender_id = ? ORDER BY name";
                    $stmt = $conn->prepare($query);
                    $stmt->execute([$sender_id]);
                    $contacts = $stmt->fetchAll();
                    
                    PDFGenerator::generateVCF($contacts);
                    exit();
                    break;
                    
                case 'messages_pdf':
                    $query = "SELECT * FROM messages WHERE sender_id = ? ORDER BY created_at DESC";
                    $stmt = $conn->prepare($query);
                    $stmt->execute([$sender_id]);
                    $messages = $stmt->fetchAll();
                    
                    PDFGenerator::generateMessagesPDF($messages);
                    exit();
                    break;
                    
                case 'classes_pdf':
                    $query = "SELECT c.*, COUNT(nc.number_id) as contact_count 
                             FROM classes c 
                             LEFT JOIN number_classes nc ON c.id = nc.class_id 
                             WHERE c.sender_id = ? 
                             GROUP BY c.id 
                             ORDER BY c.class_name";
                    $stmt = $conn->prepare($query);
                    $stmt->execute([$sender_id]);
                    $classes = $stmt->fetchAll();
                    
                    PDFGenerator::generateClassesPDF($classes, $sender_id);
                    exit();
                    break;
                    
                case 'templates_pdf':
                    $query = "SELECT * FROM templates WHERE sender_id = ? ORDER BY created_at DESC";
                    $stmt = $conn->prepare($query);
                    $stmt->execute([$sender_id]);
                    $templates = $stmt->fetchAll();
                    
                    PDFGenerator::generateTemplatesPDF($templates, $sender_id);
                    exit();
                    break;
                    
                case 'subscription_pdf':
                    $query = "SELECT * FROM subscriptions WHERE sender_id = ? ORDER BY created_at DESC";
                    $stmt = $conn->prepare($query);
                    $stmt->execute([$sender_id]);
                    $subscriptions = $stmt->fetchAll();
                    
                    PDFGenerator::generateSubscriptionsPDF($subscriptions);
                    exit();
                    break;
            }
            break;
    }
}

// Get sender information
$database = new Database();
$conn = $database->getConnection();

$query = "SELECT * FROM senders WHERE id = ?";
$stmt = $conn->prepare($query);
$stmt->execute([$sender_id]);
$sender = $stmt->fetch();

// Get statistics
$stats = [];

// Total contacts
$query = "SELECT COUNT(*) as count FROM numbers WHERE sender_id = ?";
$stmt = $conn->prepare($query);
$stmt->execute([$sender_id]);
$stats['total_contacts'] = $stmt->fetch()['count'];

// Total classes
$query = "SELECT COUNT(*) as count FROM classes WHERE sender_id = ?";
$stmt = $conn->prepare($query);
$stmt->execute([$sender_id]);
$stats['total_classes'] = $stmt->fetch()['count'];

// Total messages sent
$query = "SELECT COUNT(*) as count FROM messages WHERE sender_id = ? AND status = 'sent'";
$stmt = $conn->prepare($query);
$stmt->execute([$sender_id]);
$stats['total_messages'] = $stmt->fetch()['count'];

// Total templates
$query = "SELECT COUNT(*) as count FROM templates WHERE sender_id = ?";
$stmt = $conn->prepare($query);
$stmt->execute([$sender_id]);
$stats['total_templates'] = $stmt->fetch()['count'];

// Messages sent today
$query = "SELECT COUNT(*) as count FROM messages WHERE sender_id = ? AND status = 'sent' AND DATE(created_at) = CURDATE()";
$stmt = $conn->prepare($query);
$stmt->execute([$sender_id]);
$stats['messages_today'] = $stmt->fetch()['count'];

// Parse social links
$social_links = json_decode($sender['social_links'] ?? '{}', true) ?: [];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile - WhatsApp Marketing</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .sidebar {
            background: linear-gradient(135deg, #25D366, #128C7E);
            min-height: 100vh;
        }
        .nav-link {
            color: rgba(255,255,255,0.8);
            transition: all 0.3s;
        }
        .nav-link:hover, .nav-link.active {
            color: white;
            background-color: rgba(255,255,255,0.1);
            border-radius: 5px;
        }
        .main-content {
            background-color: #f8f9fa;
            min-height: 100vh;
        }
        .stat-card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            transition: transform 0.3s;
        }
        .stat-card:hover {
            transform: translateY(-2px);
        }
        .profile-image {
            width: 150px;
            height: 150px;
            object-fit: cover;
            border-radius: 50%;
            border: 5px solid #25D366;
        }
        .company-logo {
            width: 100px;
            height: 100px;
            object-fit: contain;
            border: 2px solid #e9ecef;
            border-radius: 10px;
        }
        .social-link {
            color: #6c757d;
            font-size: 1.5rem;
            margin: 0 10px;
            transition: color 0.3s;
        }
        .social-link:hover {
            color: #25D366;
        }
        .limit-bar {
            height: 20px;
            border-radius: 10px;
            background: linear-gradient(90deg, #25D366, #128C7E);
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-3 col-lg-2 px-0">
                <?php include __DIR__ . '/includes/sender_sidebar.php'; ?>
            </div>
            
            <!-- Main Content -->
            <div class="col-md-9 col-lg-10">
                <div class="main-content">
                    <!-- Header -->
                    <div class="bg-white shadow-sm p-3 mb-4">
                        <div class="d-flex justify-content-between align-items-center">
                            <h4 class="mb-0">Profile Settings</h4>
                            <div class="d-flex align-items-center">
                                <span class="text-muted me-3">Welcome, <?php echo $_SESSION['user_name']; ?></span>
                                <div class="dropdown">
                                    <button class="btn btn-outline-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                        <i class="fas fa-user-circle me-1"></i>
                                        <?php echo $_SESSION['user_name']; ?>
                                    </button>
                                    <ul class="dropdown-menu">
                                        <li><a class="dropdown-item" href="profile.php"><i class="fas fa-user me-2"></i>Profile</a></li>
                                        <li><a class="dropdown-item" href="subscription.php"><i class="fas fa-credit-card me-2"></i>Subscription</a></li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li><a class="dropdown-item" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Messages -->
                    <?php if ($message): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <i class="fas fa-check-circle me-2"></i>
                            <?php echo $message; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($error): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <?php echo $error; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <div class="row">
                        <!-- Profile Information -->
                        <div class="col-lg-8">
                            <div class="stat-card p-4 mb-4">
                                <h5 class="mb-4">
                                    <i class="fas fa-user me-2"></i>
                                    Profile Information
                                </h5>
                                
                                <form method="POST" enctype="multipart/form-data">
                                    <input type="hidden" name="action" value="update_profile">
                                    <input type="hidden" name="current_profile_image" value="<?php echo $sender['profile_image'] ?? ''; ?>">
                                    <input type="hidden" name="current_company_logo" value="<?php echo $sender['company_logo'] ?? ''; ?>">
                                    
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label">Full Name</label>
                                                <input type="text" class="form-control" name="name" value="<?php echo htmlspecialchars($sender['name']); ?>" required>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label">Email</label>
                                                <input type="email" class="form-control" name="email" value="<?php echo htmlspecialchars($sender['email']); ?>" required>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label">Company Name</label>
                                                <input type="text" class="form-control" name="company_name" value="<?php echo htmlspecialchars($sender['company_name'] ?? ''); ?>">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label">Website</label>
                                                <input type="url" class="form-control" name="website" value="<?php echo htmlspecialchars($sender['website'] ?? ''); ?>">
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label">Profile Image</label>
                                                <input type="file" class="form-control" name="profile_image" accept="image/*">
                                                <?php if ($sender['profile_image']): ?>
                                                    <small class="form-text text-muted">Current: <?php echo basename($sender['profile_image']); ?></small>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label">Company Logo</label>
                                                <input type="file" class="form-control" name="company_logo" accept="image/*">
                                                <?php if ($sender['company_logo']): ?>
                                                    <small class="form-text text-muted">Current: <?php echo basename($sender['company_logo']); ?></small>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Social Media Links</label>
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="input-group mb-2">
                                                    <span class="input-group-text"><i class="fab fa-facebook"></i></span>
                                                    <input type="url" class="form-control" name="facebook" placeholder="Facebook URL" value="<?php echo htmlspecialchars($social_links['facebook'] ?? ''); ?>">
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="input-group mb-2">
                                                    <span class="input-group-text"><i class="fab fa-twitter"></i></span>
                                                    <input type="url" class="form-control" name="twitter" placeholder="Twitter URL" value="<?php echo htmlspecialchars($social_links['twitter'] ?? ''); ?>">
                                                </div>
                                            </div>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="input-group mb-2">
                                                    <span class="input-group-text"><i class="fab fa-instagram"></i></span>
                                                    <input type="url" class="form-control" name="instagram" placeholder="Instagram URL" value="<?php echo htmlspecialchars($social_links['instagram'] ?? ''); ?>">
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="input-group mb-2">
                                                    <span class="input-group-text"><i class="fab fa-linkedin"></i></span>
                                                    <input type="url" class="form-control" name="linkedin" placeholder="LinkedIn URL" value="<?php echo htmlspecialchars($social_links['linkedin'] ?? ''); ?>">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-save me-1"></i>
                                        Update Profile
                                    </button>
                                </form>
                            </div>
                        </div>
                        
                        <!-- Profile Display & Stats -->
                        <div class="col-lg-4">
                            <!-- Profile Display -->
                            <div class="stat-card p-4 mb-4 text-center">
                                <?php if ($sender['profile_image']): ?>
                                    <img src="../<?php echo $sender['profile_image']; ?>" alt="Profile" class="profile-image mb-3">
                                <?php else: ?>
                                    <div class="profile-image mb-3 bg-light d-flex align-items-center justify-content-center mx-auto">
                                        <i class="fas fa-user fa-3x text-muted"></i>
                                    </div>
                                <?php endif; ?>
                                
                                <h5><?php echo htmlspecialchars($sender['name']); ?></h5>
                                <p class="text-muted"><?php echo htmlspecialchars($sender['email']); ?></p>
                                
                                <?php if (!empty($sender['company_name'])): ?>
                                    <p class="mb-2">
                                        <i class="fas fa-building me-1"></i>
                                        <?php echo htmlspecialchars($sender['company_name'] ?? ''); ?>
                                    </p>
                                <?php endif; ?>
                                
                                <?php if ($sender['website']): ?>
                                    <p class="mb-3">
                                        <i class="fas fa-globe me-1"></i>
                                        <a href="<?php echo htmlspecialchars($sender['website']); ?>" target="_blank"><?php echo htmlspecialchars($sender['website']); ?></a>
                                    </p>
                                <?php endif; ?>
                                
                                <!-- Social Links -->
                                <div class="mb-3">
                                    <?php if (!empty($social_links['facebook'])): ?>
                                        <a href="<?php echo htmlspecialchars($social_links['facebook']); ?>" target="_blank" class="social-link"><i class="fab fa-facebook"></i></a>
                                    <?php endif; ?>
                                    <?php if (!empty($social_links['twitter'])): ?>
                                        <a href="<?php echo htmlspecialchars($social_links['twitter']); ?>" target="_blank" class="social-link"><i class="fab fa-twitter"></i></a>
                                    <?php endif; ?>
                                    <?php if (!empty($social_links['instagram'])): ?>
                                        <a href="<?php echo htmlspecialchars($social_links['instagram']); ?>" target="_blank" class="social-link"><i class="fab fa-instagram"></i></a>
                                    <?php endif; ?>
                                    <?php if (!empty($social_links['linkedin'])): ?>
                                        <a href="<?php echo htmlspecialchars($social_links['linkedin']); ?>" target="_blank" class="social-link"><i class="fab fa-linkedin"></i></a>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <!-- Message Limits -->
                            <div class="stat-card p-4 mb-4">
                                <h6 class="mb-3">
                                    <i class="fas fa-chart-line me-2"></i>
                                    Message Limits
                                </h6>
                                
                                <div class="mb-3">
                                    <div class="d-flex justify-content-between mb-1">
                                        <span>Remaining Messages</span>
                                        <span class="fw-bold"><?php echo number_format($sender['remaining_messages']); ?></span>
                                    </div>
                                    <div class="progress">
                                        <div class="progress-bar" role="progressbar" style="width: <?php echo min(100, ($sender['remaining_messages'] / 1000) * 100); ?>%"></div>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <div class="d-flex justify-content-between mb-1">
                                        <span>Messages Today</span>
                                        <span class="fw-bold"><?php echo number_format($stats['messages_today']); ?></span>
                                    </div>
                                    <div class="progress">
                                        <div class="progress-bar bg-warning" role="progressbar" style="width: <?php echo min(100, ($stats['messages_today'] / 100) * 100); ?>%"></div>
                                    </div>
                                </div>
                                
                                <small class="text-muted">
                                    <i class="fas fa-info-circle me-1"></i>
                                    Daily limit: 100 messages
                                </small>
                            </div>
                            
                            <!-- Statistics -->
                            <div class="stat-card p-4">
                                <h6 class="mb-3">
                                    <i class="fas fa-chart-bar me-2"></i>
                                    Statistics
                                </h6>
                                
                                <div class="row text-center">
                                    <div class="col-6 mb-3">
                                        <div class="border-end">
                                            <h4 class="text-primary mb-1"><?php echo number_format($stats['total_contacts']); ?></h4>
                                            <small class="text-muted">Contacts</small>
                                        </div>
                                    </div>
                                    <div class="col-6 mb-3">
                                        <h4 class="text-success mb-1"><?php echo number_format($stats['total_classes']); ?></h4>
                                        <small class="text-muted">Classes</small>
                                    </div>
                                    <div class="col-6">
                                        <div class="border-end">
                                            <h4 class="text-info mb-1"><?php echo number_format($stats['total_messages']); ?></h4>
                                            <small class="text-muted">Messages</small>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <h4 class="text-warning mb-1"><?php echo number_format($stats['total_templates']); ?></h4>
                                        <small class="text-muted">Templates</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Data Export Section -->
                    <div class="row">
                        <div class="col-12">
                            <div class="stat-card p-4">
                                <h5 class="mb-4">
                                    <i class="fas fa-download me-2"></i>
                                    Export Your Data
                                </h5>
                                
                                <div class="row">
                                    <div class="col-md-4 mb-3">
                                        <div class="card h-100">
                                            <div class="card-body text-center">
                                                <i class="fas fa-address-book fa-2x text-primary mb-3"></i>
                                                <h6>Contacts</h6>
                                                <p class="text-muted small">Export your contact list</p>
                                                <div class="btn-group-vertical w-100">
                                                    <form method="POST" style="display: inline;">
                                                        <input type="hidden" name="action" value="export_data">
                                                        <input type="hidden" name="export_type" value="contacts_pdf">
                                                        <button type="submit" class="btn btn-outline-primary btn-sm mb-1">
                                                            <i class="fas fa-file-pdf me-1"></i>PDF
                                                        </button>
                                                    </form>
                                                    <form method="POST" style="display: inline;">
                                                        <input type="hidden" name="action" value="export_data">
                                                        <input type="hidden" name="export_type" value="contacts_excel">
                                                        <button type="submit" class="btn btn-outline-success btn-sm mb-1">
                                                            <i class="fas fa-file-excel me-1"></i>Excel
                                                        </button>
                                                    </form>
                                                    <form method="POST" style="display: inline;">
                                                        <input type="hidden" name="action" value="export_data">
                                                        <input type="hidden" name="export_type" value="contacts_vcf">
                                                        <button type="submit" class="btn btn-outline-info btn-sm">
                                                            <i class="fas fa-address-card me-1"></i>VCF
                                                        </button>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="col-md-4 mb-3">
                                        <div class="card h-100">
                                            <div class="card-body text-center">
                                                <i class="fas fa-envelope fa-2x text-success mb-3"></i>
                                                <h6>Messages</h6>
                                                <p class="text-muted small">Export message history</p>
                                                <form method="POST">
                                                    <input type="hidden" name="action" value="export_data">
                                                    <input type="hidden" name="export_type" value="messages_pdf">
                                                    <button type="submit" class="btn btn-outline-primary">
                                                        <i class="fas fa-file-pdf me-1"></i>Export PDF
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="col-md-4 mb-3">
                                        <div class="card h-100">
                                            <div class="card-body text-center">
                                                <i class="fas fa-layer-group fa-2x text-info mb-3"></i>
                                                <h6>Classes</h6>
                                                <p class="text-muted small">Export class information</p>
                                                <form method="POST">
                                                    <input type="hidden" name="action" value="export_data">
                                                    <input type="hidden" name="export_type" value="classes_pdf">
                                                    <button type="submit" class="btn btn-outline-primary">
                                                        <i class="fas fa-file-pdf me-1"></i>Export PDF
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="col-md-4 mb-3">
                                        <div class="card h-100">
                                            <div class="card-body text-center">
                                                <i class="fas fa-file-alt fa-2x text-warning mb-3"></i>
                                                <h6>Templates</h6>
                                                <p class="text-muted small">Export message templates</p>
                                                <form method="POST">
                                                    <input type="hidden" name="action" value="export_data">
                                                    <input type="hidden" name="export_type" value="templates_pdf">
                                                    <button type="submit" class="btn btn-outline-primary">
                                                        <i class="fas fa-file-pdf me-1"></i>Export PDF
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="col-md-4 mb-3">
                                        <div class="card h-100">
                                            <div class="card-body text-center">
                                                <i class="fas fa-credit-card fa-2x text-danger mb-3"></i>
                                                <h6>Subscriptions</h6>
                                                <p class="text-muted small">Export subscription history</p>
                                                <form method="POST">
                                                    <input type="hidden" name="action" value="export_data">
                                                    <input type="hidden" name="export_type" value="subscription_pdf">
                                                    <button type="submit" class="btn btn-outline-primary">
                                                        <i class="fas fa-file-pdf me-1"></i>Export PDF
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </div>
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
