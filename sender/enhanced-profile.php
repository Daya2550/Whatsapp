<?php
require_once '../config/config.php';
requireSender();

$database = new Database();
$conn = $database->getConnection();
$sender_id = $_SESSION['sender_id'];

$message = '';
$error = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'update_profile':
            $name = sanitizeInput($_POST['name']);
            $email = sanitizeInput($_POST['email']);
            $business_name = sanitizeInput($_POST['business_name']);
            $business_info = sanitizeInput($_POST['business_info']);
            $address = sanitizeInput($_POST['address']);
            $city = sanitizeInput($_POST['city']);
            $state = sanitizeInput($_POST['state']);
            $country = sanitizeInput($_POST['country']);
            $postal_code = sanitizeInput($_POST['postal_code']);
            $website = sanitizeInput($_POST['website']);
            $bio = sanitizeInput($_POST['bio']);
            $timezone = sanitizeInput($_POST['timezone']);
            $language = sanitizeInput($_POST['language']);
            
            // Handle profile image upload
            $profile_picture = $_POST['current_profile_picture'] ?? '';
            if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = '../uploads/profiles/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                
                $file_info = pathinfo($_FILES['profile_picture']['name']);
                $file_extension = strtolower($file_info['extension']);
                $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
                
                if (in_array($file_extension, $allowed_extensions)) {
                    $file_name = 'profile_' . $sender_id . '_' . time() . '.' . $file_extension;
                    $file_path = $upload_dir . $file_name;
                    
                    if (move_uploaded_file($_FILES['profile_picture']['tmp_name'], $file_path)) {
                        $profile_picture = 'uploads/profiles/' . $file_name;
                    }
                }
            }
            
            // Handle business logo upload
            $business_logo = $_POST['current_business_logo'] ?? '';
            if (isset($_FILES['business_logo']) && $_FILES['business_logo']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = '../uploads/logos/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                
                $file_info = pathinfo($_FILES['business_logo']['name']);
                $file_extension = strtolower($file_info['extension']);
                $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
                
                if (in_array($file_extension, $allowed_extensions)) {
                    $file_name = 'logo_' . $sender_id . '_' . time() . '.' . $file_extension;
                    $file_path = $upload_dir . $file_name;
                    
                    if (move_uploaded_file($_FILES['business_logo']['tmp_name'], $file_path)) {
                        $business_logo = 'uploads/logos/' . $file_name;
                    }
                }
            }
            
            // Update main sender table
            $query = "UPDATE senders SET name = ?, email = ?, business_name = ?, business_info = ?, address = ? WHERE id = ?";
            $stmt = $conn->prepare($query);
            
            if ($stmt->execute([$name, $email, $business_name, $business_info, $address, $sender_id])) {
                // Check if sender profile exists
                $query = "SELECT id FROM sender_profiles WHERE sender_id = ?";
                $stmt = $conn->prepare($query);
                $stmt->execute([$sender_id]);
                
                if ($stmt->fetch()) {
                    // Update existing profile
                    $query = "UPDATE sender_profiles SET profile_picture = ?, business_logo = ?, bio = ?, website = ?, city = ?, state = ?, country = ?, postal_code = ?, timezone = ?, language = ? WHERE sender_id = ?";
                    $stmt = $conn->prepare($query);
                    $stmt->execute([$profile_picture, $business_logo, $bio, $website, $city, $state, $country, $postal_code, $timezone, $language, $sender_id]);
                } else {
                    // Insert new profile
                    $query = "INSERT INTO sender_profiles (sender_id, profile_picture, business_logo, bio, website, city, state, country, postal_code, timezone, language) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                    $stmt = $conn->prepare($query);
                    $stmt->execute([$sender_id, $profile_picture, $business_logo, $bio, $website, $city, $state, $country, $postal_code, $timezone, $language]);
                }
                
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
                    require_once '../includes/pdf_generator.php';
                    $query = "SELECT * FROM numbers WHERE sender_id = ? ORDER BY name";
                    $stmt = $conn->prepare($query);
                    $stmt->execute([$sender_id]);
                    $contacts = $stmt->fetchAll();
                    PDFGenerator::generateContactsPDF($contacts, 'My Contacts');
                    exit;
                    
                case 'contacts_excel':
                    require_once '../includes/excel_generator.php';
                    $query = "SELECT * FROM numbers WHERE sender_id = ? ORDER BY name";
                    $stmt = $conn->prepare($query);
                    $stmt->execute([$sender_id]);
                    $contacts = $stmt->fetchAll();
                    ExcelGenerator::generateContactsExcel($contacts, 'My Contacts');
                    exit;
                    
                case 'messages_pdf':
                    require_once '../includes/pdf_generator.php';
                    $query = "SELECT * FROM messages WHERE sender_id = ? ORDER BY created_at DESC";
                    $stmt = $conn->prepare($query);
                    $stmt->execute([$sender_id]);
                    $messages = $stmt->fetchAll();
                    PDFGenerator::generateMessagesPDF($messages);
                    exit;
                    
                case 'messages_excel':
                    require_once '../includes/excel_generator.php';
                    $query = "SELECT * FROM messages WHERE sender_id = ? ORDER BY created_at DESC";
                    $stmt = $conn->prepare($query);
                    $stmt->execute([$sender_id]);
                    $messages = $stmt->fetchAll();
                    ExcelGenerator::generateMessagesExcel($messages);
                    exit;
                    
                case 'classes_pdf':
                    require_once '../includes/pdf_generator.php';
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
                    exit;
                    
                case 'classes_excel':
                    require_once '../includes/excel_generator.php';
                    $query = "SELECT c.*, COUNT(nc.number_id) as contact_count 
                             FROM classes c 
                             LEFT JOIN number_classes nc ON c.id = nc.class_id 
                             WHERE c.sender_id = ? 
                             GROUP BY c.id 
                             ORDER BY c.class_name";
                    $stmt = $conn->prepare($query);
                    $stmt->execute([$sender_id]);
                    $classes = $stmt->fetchAll();
                    ExcelGenerator::generateClassesExcel($classes);
                    exit;
                    
                case 'subscription_pdf':
                    require_once '../includes/pdf_generator.php';
                    $query = "SELECT s.*, s.plan_name, s.amount as price_inr 
                             FROM subscriptions s 
                             WHERE s.sender_id = ? 
                             ORDER BY s.created_at DESC";
                    $stmt = $conn->prepare($query);
                    $stmt->execute([$sender_id]);
                    $subscriptions = $stmt->fetchAll();
                    PDFGenerator::generateSubscriptionsPDF($subscriptions);
                    exit;
                    
                case 'subscription_excel':
                    require_once '../includes/excel_generator.php';
                    $query = "SELECT s.*, s.plan_name, s.amount as price_inr 
                             FROM subscriptions s 
                             WHERE s.sender_id = ? 
                             ORDER BY s.created_at DESC";
                    $stmt = $conn->prepare($query);
                    $stmt->execute([$sender_id]);
                    $subscriptions = $stmt->fetchAll();
                    ExcelGenerator::generateSubscriptionsExcel($subscriptions);
                    exit;
                    
                case 'all_data_pdf':
                    require_once '../includes/pdf_generator.php';
                    // Get all data for comprehensive export
                    $contacts_query = "SELECT * FROM numbers WHERE sender_id = ? ORDER BY name";
                    $contacts_stmt = $conn->prepare($contacts_query);
                    $contacts_stmt->execute([$sender_id]);
                    
                    $messages_query = "SELECT * FROM messages WHERE sender_id = ? ORDER BY created_at DESC";
                    $messages_stmt = $conn->prepare($messages_query);
                    $messages_stmt->execute([$sender_id]);
                    
                    $classes_query = "SELECT * FROM classes WHERE sender_id = ? ORDER BY class_name";
                    $classes_stmt = $conn->prepare($classes_query);
                    $classes_stmt->execute([$sender_id]);
                    
                    $subscriptions_query = "SELECT * FROM subscriptions WHERE sender_id = ? ORDER BY created_at DESC";
                    $subscriptions_stmt = $conn->prepare($subscriptions_query);
                    $subscriptions_stmt->execute([$sender_id]);
                    
                    $data = [
                        'contacts' => $contacts_stmt->fetchAll(),
                        'messages' => $messages_stmt->fetchAll(),
                        'classes' => $classes_stmt->fetchAll(),
                        'subscriptions' => $subscriptions_stmt->fetchAll()
                    ];
                    PDFGenerator::generateComprehensiveSenderDataPDF($data, $sender_id);
                    exit;
                    
                case 'all_data_excel':
                    require_once '../includes/excel_generator.php';
                    // Get all data for comprehensive export
                    $contacts_query = "SELECT * FROM numbers WHERE sender_id = ? ORDER BY name";
                    $contacts_stmt = $conn->prepare($contacts_query);
                    $contacts_stmt->execute([$sender_id]);
                    
                    $messages_query = "SELECT * FROM messages WHERE sender_id = ? ORDER BY created_at DESC";
                    $messages_stmt = $conn->prepare($messages_query);
                    $messages_stmt->execute([$sender_id]);
                    
                    $classes_query = "SELECT * FROM classes WHERE sender_id = ? ORDER BY class_name";
                    $classes_stmt = $conn->prepare($classes_query);
                    $classes_stmt->execute([$sender_id]);
                    
                    $subscriptions_query = "SELECT * FROM subscriptions WHERE sender_id = ? ORDER BY created_at DESC";
                    $subscriptions_stmt = $conn->prepare($subscriptions_query);
                    $subscriptions_stmt->execute([$sender_id]);
                    
                    $data = [
                        'contacts' => $contacts_stmt->fetchAll(),
                        'messages' => $messages_stmt->fetchAll(),
                        'classes' => $classes_stmt->fetchAll(),
                        'subscriptions' => $subscriptions_stmt->fetchAll()
                    ];
                    ExcelGenerator::generateComprehensiveSenderDataExcel($data, $sender_id);
                    exit;
            }
            break;
    }
}

// Get sender information with profile
$query = "SELECT s.*, sp.profile_picture, sp.business_logo, sp.bio, sp.website, sp.city, sp.state, sp.country, sp.postal_code, sp.timezone, sp.language 
          FROM senders s 
          LEFT JOIN sender_profiles sp ON s.id = sp.sender_id 
          WHERE s.id = ?";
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

// Messages sent today
$query = "SELECT COUNT(*) as count FROM messages WHERE sender_id = ? AND status = 'sent' AND DATE(created_at) = CURDATE()";
$stmt = $conn->prepare($query);
$stmt->execute([$sender_id]);
$stats['messages_today'] = $stmt->fetch()['count'];

// Subscription info - using existing schema
$query = "SELECT s.*, s.plan_name, s.amount as price_inr, 
          CASE 
            WHEN s.plan_name LIKE '%basic%' OR s.plan_name LIKE '%Basic%' THEN 1000
            WHEN s.plan_name LIKE '%premium%' OR s.plan_name LIKE '%Premium%' THEN 5000
            WHEN s.plan_name LIKE '%enterprise%' OR s.plan_name LIKE '%Enterprise%' THEN 10000
            ELSE 1000
          END as message_limit
          FROM subscriptions s 
          WHERE s.sender_id = ? AND s.status = 'active' 
          ORDER BY s.created_at DESC LIMIT 1";
$stmt = $conn->prepare($query);
$stmt->execute([$sender_id]);
$current_subscription = $stmt->fetch();

// Get timezone options
$timezones = DateTimeZone::listIdentifiers();
$languages = ['en' => 'English', 'hi' => 'Hindi', 'gu' => 'Gujarati', 'mr' => 'Marathi', 'bn' => 'Bengali', 'ta' => 'Tamil', 'te' => 'Telugu', 'kn' => 'Kannada', 'ml' => 'Malayalam', 'pa' => 'Punjabi'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Enhanced Profile - <?php echo APP_NAME; ?></title>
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
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            border: none;
        }
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
        }
        .profile-image {
            width: 150px;
            height: 150px;
            object-fit: cover;
            border-radius: 50%;
            border: 5px solid #25D366;
            box-shadow: 0 4px 15px rgba(37, 211, 102, 0.3);
        }
        .business-logo {
            width: 100px;
            height: 100px;
            object-fit: cover;
            border-radius: 10px;
            border: 3px solid #128C7E;
        }
        .export-btn {
            transition: all 0.3s ease;
        }
        .export-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        }
        .form-control:focus {
            border-color: #25D366;
            box-shadow: 0 0 0 0.2rem rgba(37, 211, 102, 0.25);
        }
        .btn-primary {
            background: linear-gradient(135deg, #25D366, #128C7E);
            border: none;
        }
        .btn-primary:hover {
            background: linear-gradient(135deg, #128C7E, #25D366);
            transform: translateY(-1px);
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
                            <h4 class="mb-0">Enhanced Profile Management</h4>
                            <div class="d-flex align-items-center">
                                <span class="text-muted me-3">Welcome, <?php echo $_SESSION['user_name']; ?></span>
                                <div class="dropdown">
                                    <button class="btn btn-outline-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                        <i class="fas fa-user-circle me-1"></i>
                                        <?php echo $_SESSION['user_name']; ?>
                                    </button>
                                    <ul class="dropdown-menu">
                                        <li><a class="dropdown-item" href="profile.php"><i class="fas fa-user me-2"></i>Basic Profile</a></li>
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
                    
                    <!-- Statistics Cards -->
                    <div class="row mb-4">
                        <div class="col-md-3">
                            <div class="card stat-card text-center">
                                <div class="card-body">
                                    <i class="fas fa-address-book fa-2x text-primary mb-2"></i>
                                    <h4 class="card-title"><?php echo $stats['total_contacts']; ?></h4>
                                    <p class="card-text text-muted">Total Contacts</p>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stat-card text-center">
                                <div class="card-body">
                                    <i class="fas fa-layer-group fa-2x text-success mb-2"></i>
                                    <h4 class="card-title"><?php echo $stats['total_classes']; ?></h4>
                                    <p class="card-text text-muted">Total Classes</p>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stat-card text-center">
                                <div class="card-body">
                                    <i class="fas fa-envelope fa-2x text-info mb-2"></i>
                                    <h4 class="card-title"><?php echo $stats['total_messages']; ?></h4>
                                    <p class="card-text text-muted">Messages Sent</p>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stat-card text-center">
                                <div class="card-body">
                                    <i class="fas fa-calendar-day fa-2x text-warning mb-2"></i>
                                    <h4 class="card-title"><?php echo $stats['messages_today']; ?></h4>
                                    <p class="card-text text-muted">Today's Messages</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Profile Form and Export Section -->
                    <div class="row">
                        <!-- Profile Form -->
                        <div class="col-lg-8">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="mb-0"><i class="fas fa-user-edit me-2"></i>Update Profile Information</h5>
                                </div>
                                <div class="card-body">
                                    <form method="POST" enctype="multipart/form-data">
                                        <input type="hidden" name="action" value="update_profile">
                                        <input type="hidden" name="current_profile_picture" value="<?php echo $sender['profile_picture'] ?? ''; ?>">
                                        <input type="hidden" name="current_business_logo" value="<?php echo $sender['business_logo'] ?? ''; ?>">
                                        
                                        <!-- Profile Images -->
                                        <div class="row mb-4">
                                            <div class="col-md-6 text-center">
                                                <label class="form-label">Profile Picture</label>
                                                <div class="mb-2">
                                                    <?php if ($sender['profile_picture']): ?>
                                                        <img src="../<?php echo $sender['profile_picture']; ?>" alt="Profile" class="profile-image mb-2">
                                                    <?php else: ?>
                                                        <div class="profile-image mb-2 d-inline-flex align-items-center justify-content-center bg-light">
                                                            <i class="fas fa-user fa-3x text-muted"></i>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                                <input type="file" class="form-control" name="profile_picture" accept="image/*">
                                            </div>
                                            <div class="col-md-6 text-center">
                                                <label class="form-label">Business Logo</label>
                                                <div class="mb-2">
                                                    <?php if ($sender['business_logo']): ?>
                                                        <img src="../<?php echo $sender['business_logo']; ?>" alt="Business Logo" class="business-logo mb-2">
                                                    <?php else: ?>
                                                        <div class="business-logo mb-2 d-inline-flex align-items-center justify-content-center bg-light">
                                                            <i class="fas fa-building fa-2x text-muted"></i>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                                <input type="file" class="form-control" name="business_logo" accept="image/*">
                                            </div>
                                        </div>
                                        
                                        <!-- Basic Information -->
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label">Full Name <span class="text-danger">*</span></label>
                                                    <input type="text" class="form-control" name="name" value="<?php echo htmlspecialchars($sender['name'] ?? ''); ?>" required>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label">Email <span class="text-danger">*</span></label>
                                                    <input type="email" class="form-control" name="email" value="<?php echo htmlspecialchars($sender['email'] ?? ''); ?>" required>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <!-- Business Information -->
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label">Business Name</label>
                                                    <input type="text" class="form-control" name="business_name" value="<?php echo htmlspecialchars($sender['business_name'] ?? ''); ?>">
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label">Website</label>
                                                    <input type="url" class="form-control" name="website" value="<?php echo htmlspecialchars($sender['website'] ?? ''); ?>">
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label class="form-label">Business Description</label>
                                            <textarea class="form-control" name="business_info" rows="3" placeholder="Tell us about your business..."><?php echo htmlspecialchars($sender['business_info'] ?? ''); ?></textarea>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label class="form-label">Bio</label>
                                            <textarea class="form-control" name="bio" rows="3" placeholder="Tell us about yourself..."><?php echo htmlspecialchars($sender['bio'] ?? ''); ?></textarea>
                                        </div>
                                        
                                        <!-- Address Information -->
                                        <div class="row">
                                            <div class="col-md-12">
                                                <div class="mb-3">
                                                    <label class="form-label">Address</label>
                                                    <textarea class="form-control" name="address" rows="2"><?php echo htmlspecialchars($sender['address'] ?? ''); ?></textarea>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="row">
                                            <div class="col-md-4">
                                                <div class="mb-3">
                                                    <label class="form-label">City</label>
                                                    <input type="text" class="form-control" name="city" value="<?php echo htmlspecialchars($sender['city'] ?? ''); ?>">
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="mb-3">
                                                    <label class="form-label">State</label>
                                                    <input type="text" class="form-control" name="state" value="<?php echo htmlspecialchars($sender['state'] ?? ''); ?>">
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="mb-3">
                                                    <label class="form-label">Country</label>
                                                    <input type="text" class="form-control" name="country" value="<?php echo htmlspecialchars($sender['country'] ?? ''); ?>">
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label">Postal Code</label>
                                                    <input type="text" class="form-control" name="postal_code" value="<?php echo htmlspecialchars($sender['postal_code'] ?? ''); ?>">
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label">Language</label>
                                                    <select class="form-select" name="language">
                                                        <?php foreach ($languages as $code => $name): ?>
                                                            <option value="<?php echo $code; ?>" <?php echo ($sender['language'] ?? 'en') == $code ? 'selected' : ''; ?>>
                                                                <?php echo $name; ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label class="form-label">Timezone</label>
                                            <select class="form-select" name="timezone">
                                                <option value="">Select Timezone</option>
                                                <?php foreach ($timezones as $timezone): ?>
                                                    <option value="<?php echo $timezone; ?>" <?php echo ($sender['timezone'] ?? '') == $timezone ? 'selected' : ''; ?>>
                                                        <?php echo $timezone; ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        
                                        <div class="text-end">
                                            <button type="submit" class="btn btn-primary btn-lg">
                                                <i class="fas fa-save me-2"></i>Update Profile
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Export Section -->
                        <div class="col-lg-4">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="mb-0"><i class="fas fa-download me-2"></i>Export Your Data</h5>
                                </div>
                                <div class="card-body">
                                    <p class="text-muted mb-3">Download your data in various formats for backup or analysis.</p>
                                    
                                    <!-- Individual Data Exports -->
                                    <div class="mb-4">
                                        <h6 class="text-primary mb-3">Individual Data</h6>
                                        
                                        <div class="d-grid gap-2 mb-3">
                                            <div class="btn-group" role="group">
                                                <button type="button" class="btn btn-outline-primary export-btn" onclick="exportData('contacts_pdf')">
                                                    <i class="fas fa-file-pdf me-2"></i>Contacts PDF
                                                </button>
                                                <button type="button" class="btn btn-outline-success export-btn" onclick="exportData('contacts_excel')">
                                                    <i class="fas fa-file-excel me-2"></i>Excel
                                                </button>
                                            </div>
                                        </div>
                                        
                                        <div class="d-grid gap-2 mb-3">
                                            <div class="btn-group" role="group">
                                                <button type="button" class="btn btn-outline-primary export-btn" onclick="exportData('messages_pdf')">
                                                    <i class="fas fa-file-pdf me-2"></i>Messages PDF
                                                </button>
                                                <button type="button" class="btn btn-outline-success export-btn" onclick="exportData('messages_excel')">
                                                    <i class="fas fa-file-excel me-2"></i>Excel
                                                </button>
                                            </div>
                                        </div>
                                        
                                        <div class="d-grid gap-2 mb-3">
                                            <div class="btn-group" role="group">
                                                <button type="button" class="btn btn-outline-primary export-btn" onclick="exportData('classes_pdf')">
                                                    <i class="fas fa-file-pdf me-2"></i>Classes PDF
                                                </button>
                                                <button type="button" class="btn btn-outline-success export-btn" onclick="exportData('classes_excel')">
                                                    <i class="fas fa-file-excel me-2"></i>Excel
                                                </button>
                                            </div>
                                        </div>
                                        
                                        <div class="d-grid gap-2 mb-3">
                                            <div class="btn-group" role="group">
                                                <button type="button" class="btn btn-outline-primary export-btn" onclick="exportData('subscription_pdf')">
                                                    <i class="fas fa-file-pdf me-2"></i>Subscription PDF
                                                </button>
                                                <button type="button" class="btn btn-outline-success export-btn" onclick="exportData('subscription_excel')">
                                                    <i class="fas fa-file-excel me-2"></i>Excel
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Comprehensive Export -->
                                    <div class="mb-4">
                                        <h6 class="text-success mb-3">Complete Data Export</h6>
                                        <div class="d-grid gap-2">
                                            <div class="btn-group" role="group">
                                                <button type="button" class="btn btn-success export-btn" onclick="exportData('all_data_pdf')">
                                                    <i class="fas fa-file-pdf me-2"></i>All Data PDF
                                                </button>
                                                <button type="button" class="btn btn-success export-btn" onclick="exportData('all_data_excel')">
                                                    <i class="fas fa-file-excel me-2"></i>All Data Excel
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Subscription Info -->
                                    <?php if ($current_subscription): ?>
                                        <div class="card bg-light">
                                            <div class="card-body">
                                                <h6 class="card-title text-success">
                                                    <i class="fas fa-crown me-2"></i>Current Subscription
                                                </h6>
                                                <p class="card-text mb-1">
                                                    <strong>Plan:</strong> <?php echo htmlspecialchars($current_subscription['plan_name'] ?? 'N/A'); ?>
                                                </p>
                                                <p class="card-text mb-1">
                                                    <strong>Message Limit:</strong> <?php echo number_format($current_subscription['message_limit'] ?? 0); ?>
                                                </p>
                                                <p class="card-text mb-0">
                                                    <strong>Price:</strong> ₹<?php echo number_format($current_subscription['price_inr'] ?? 0); ?>
                                                </p>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Hidden form for export -->
    <form id="exportForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="export_data">
        <input type="hidden" name="export_type" id="exportType">
    </form>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function exportData(exportType) {
            document.getElementById('exportType').value = exportType;
            document.getElementById('exportForm').submit();
        }
        
        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);
    </script>
</body>
</html>
