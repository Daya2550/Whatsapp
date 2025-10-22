<?php
require_once '../config/config.php';
requireSender();

$database = new Database();
$conn = $database->getConnection();
$sender_id = $_SESSION['sender_id'];

// Get sender statistics
$stats = [];

// Total contacts
$query = "SELECT COUNT(*) as total FROM numbers WHERE sender_id = :sender_id";
$stmt = $conn->prepare($query);
$stmt->bindParam(':sender_id', $sender_id);
$stmt->execute();
$stats['total_contacts'] = $stmt->fetch()['total'];

// Total classes
$query = "SELECT COUNT(*) as total FROM classes WHERE sender_id = :sender_id";
$stmt = $conn->prepare($query);
$stmt->bindParam(':sender_id', $sender_id);
$stmt->execute();
$stats['total_classes'] = $stmt->fetch()['total'];

// Messages sent today
$query = "SELECT COUNT(*) as total FROM messages WHERE sender_id = :sender_id AND DATE(created_at) = CURDATE() AND status = 'sent'";
$stmt = $conn->prepare($query);
$stmt->bindParam(':sender_id', $sender_id);
$stmt->execute();
$stats['messages_today'] = $stmt->fetch()['total'];

// Messages sent this month
$query = "SELECT COUNT(*) as total FROM messages WHERE sender_id = :sender_id AND MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE()) AND status = 'sent'";
$stmt = $conn->prepare($query);
$stmt->bindParam(':sender_id', $sender_id);
$stmt->execute();
$stats['messages_month'] = $stmt->fetch()['total'];

// Get sender info
$query = "SELECT * FROM senders WHERE id = :sender_id";
$stmt = $conn->prepare($query);
$stmt->bindParam(':sender_id', $sender_id);
$stmt->execute();
$sender_info = $stmt->fetch();

// Recent messages
$query = "SELECT * FROM messages WHERE sender_id = :sender_id ORDER BY created_at DESC LIMIT 5";
$stmt = $conn->prepare($query);
$stmt->bindParam(':sender_id', $sender_id);
$stmt->execute();
$recent_messages = $stmt->fetchAll();

// Recent contacts
$query = "SELECT * FROM numbers WHERE sender_id = :sender_id ORDER BY created_at DESC LIMIT 5";
$stmt = $conn->prepare($query);
$stmt->bindParam(':sender_id', $sender_id);
$stmt->execute();
$recent_contacts = $stmt->fetchAll();

// Get classes
$query = "SELECT c.*, COUNT(nc.number_id) as contact_count 
          FROM classes c 
          LEFT JOIN number_classes nc ON c.id = nc.class_id 
          WHERE c.sender_id = :sender_id 
          GROUP BY c.id 
          ORDER BY c.created_at DESC 
          LIMIT 5";
$stmt = $conn->prepare($query);
$stmt->bindParam(':sender_id', $sender_id);
$stmt->execute();
$recent_classes = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - <?php echo APP_NAME; ?></title>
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
        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: white;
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
                            <div>
                                <h4 class="mb-0">Dashboard</h4>
                                <small class="text-muted">Welcome back, <?php echo $_SESSION['user_name']; ?></small>
                            </div>
                            <div class="d-flex align-items-center">
                                <div class="me-3">
                                    <small class="text-muted">Account Status:</small>
                                    <span class="badge bg-<?php echo $sender_info['active_status'] === 'active' ? 'success' : 'secondary'; ?>">
                                        <?php echo ucfirst($sender_info['active_status']); ?>
                                    </span>
                                </div>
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
                    <?php if (!empty($_SESSION['success'])): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Account Status Alert -->
                    <?php if ($sender_info['active_status'] !== 'active'): ?>
                        <div class="alert alert-warning alert-dismissible fade show" role="alert">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            Your account is currently inactive. Please contact admin for activation or check your subscription status.
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Statistics Cards -->
                    <div class="row mb-4">
                        <div class="col-md-3 mb-3">
                            <div class="stat-card p-3">
                                <div class="d-flex align-items-center">
                                    <div class="stat-icon bg-primary me-3">
                                        <i class="fas fa-address-book"></i>
                                    </div>
                                    <div>
                                        <h6 class="text-muted mb-0">Total Contacts</h6>
                                        <h4 class="mb-0"><?php echo $stats['total_contacts']; ?></h4>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="stat-card p-3">
                                <div class="d-flex align-items-center">
                                    <div class="stat-icon bg-success me-3">
                                        <i class="fas fa-layer-group"></i>
                                    </div>
                                    <div>
                                        <h6 class="text-muted mb-0">Classes</h6>
                                        <h4 class="mb-0"><?php echo $stats['total_classes']; ?></h4>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="stat-card p-3">
                                <div class="d-flex align-items-center">
                                    <div class="stat-icon bg-info me-3">
                                        <i class="fas fa-envelope"></i>
                                    </div>
                                    <div>
                                        <h6 class="text-muted mb-0">Messages Today</h6>
                                        <h4 class="mb-0"><?php echo $stats['messages_today']; ?></h4>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="stat-card p-3">
                                <div class="d-flex align-items-center">
                                    <div class="stat-icon bg-warning me-3">
                                        <i class="fas fa-chart-line"></i>
                                    </div>
                                    <div>
                                        <h6 class="text-muted mb-0">This Month</h6>
                                        <h4 class="mb-0"><?php echo $stats['messages_month']; ?></h4>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Quick Actions -->
                    <div class="row mb-4">
                        <div class="col-12">
                            <div class="stat-card p-3">
                                <h6 class="mb-3">
                                    <i class="fas fa-bolt me-2"></i>
                                    Quick Actions
                                </h6>
                                <div class="row">
                                    <div class="col-md-3 mb-2">
                                        <a href="compose.php" class="btn btn-primary w-100">
                                            <i class="fas fa-edit me-2"></i>
                                            Compose Message
                                        </a>
                                    </div>
                                    <div class="col-md-3 mb-2">
                                        <a href="contacts.php?action=add" class="btn btn-success w-100">
                                            <i class="fas fa-user-plus me-2"></i>
                                            Add Contact
                                        </a>
                                    </div>
                                    <div class="col-md-3 mb-2">
                                        <a href="classes.php?action=add" class="btn btn-info w-100">
                                            <i class="fas fa-layer-group me-2"></i>
                                            Create Class
                                        </a>
                                    </div>
                                    <div class="col-md-3 mb-2">
                                        <a href="schedule.php" class="btn btn-warning w-100">
                                            <i class="fas fa-clock me-2"></i>
                                            Schedule Message
                                        </a>
                                    </div>
                                    
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <!-- Recent Messages -->
                        <div class="col-md-6 mb-4">
                            <div class="stat-card p-3">
                                <h6 class="mb-3">
                                    <i class="fas fa-envelope me-2"></i>
                                    Recent Messages
                                </h6>
                                <?php if (empty($recent_messages)): ?>
                                    <p class="text-muted">No messages sent yet</p>
                                <?php else: ?>
                                    <div class="list-group list-group-flush">
                                        <?php foreach ($recent_messages as $message): ?>
                                            <div class="list-group-item px-0">
                                                <div class="d-flex justify-content-between align-items-start">
                                                    <div>
                                                        <h6 class="mb-1">
                                                            <?php echo ucfirst($message['message_type']); ?> Message
                                                        </h6>
                                                        <small class="text-muted">
                                                            <?php echo htmlspecialchars(substr($message['content'], 0, 50)) . '...'; ?>
                                                        </small>
                                                    </div>
                                                    <div class="text-end">
                                                        <span class="badge bg-<?php echo $message['status'] === 'sent' ? 'success' : ($message['status'] === 'failed' ? 'danger' : 'warning'); ?>">
                                                            <?php echo ucfirst($message['status']); ?>
                                                        </span>
                                                        <br>
                                                        <small class="text-muted">
                                                            <?php echo date('M j, H:i', strtotime($message['created_at'])); ?>
                                                        </small>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                                <div class="text-center mt-3">
                                    <a href="messages.php" class="btn btn-outline-primary btn-sm">View All Messages</a>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Recent Contacts -->
                        <div class="col-md-6 mb-4">
                            <div class="stat-card p-3">
                                <h6 class="mb-3">
                                    <i class="fas fa-address-book me-2"></i>
                                    Recent Contacts
                                </h6>
                                <?php if (empty($recent_contacts)): ?>
                                    <p class="text-muted">No contacts added yet</p>
                                <?php else: ?>
                                    <div class="list-group list-group-flush">
                                        <?php foreach ($recent_contacts as $contact): ?>
                                            <div class="list-group-item px-0">
                                                <div class="d-flex justify-content-between align-items-center">
                                                    <div>
                                                        <h6 class="mb-1"><?php echo htmlspecialchars($contact['name']); ?></h6>
                                                        <small class="text-muted"><?php echo htmlspecialchars($contact['phone_number']); ?></small>
                                                    </div>
                                                    <small class="text-muted">
                                                        <?php echo date('M j', strtotime($contact['created_at'])); ?>
                                                    </small>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                                <div class="text-center mt-3">
                                    <a href="contacts.php" class="btn btn-outline-primary btn-sm">View All Contacts</a>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Recent Classes -->
                    <div class="row">
                        <div class="col-12">
                            <div class="stat-card p-3">
                                <h6 class="mb-3">
                                    <i class="fas fa-layer-group me-2"></i>
                                    Recent Classes
                                </h6>
                                <?php if (empty($recent_classes)): ?>
                                    <p class="text-muted">No classes created yet</p>
                                <?php else: ?>
                                    <div class="row">
                                        <?php foreach ($recent_classes as $class): ?>
                                            <div class="col-md-4 mb-3">
                                                <div class="card border">
                                                    <div class="card-body p-3">
                                                        <h6 class="card-title"><?php echo htmlspecialchars($class['class_name']); ?></h6>
                                                        <p class="card-text text-muted small">
                                                            <?php echo htmlspecialchars(substr($class['description'], 0, 50)) . '...'; ?>
                                                        </p>
                                                        <div class="d-flex justify-content-between align-items-center">
                                                            <span class="badge bg-primary"><?php echo $class['contact_count']; ?> contacts</span>
                                                            <small class="text-muted">
                                                                <?php echo date('M j', strtotime($class['created_at'])); ?>
                                                            </small>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                                <div class="text-center mt-3">
                                    <a href="classes.php" class="btn btn-outline-primary btn-sm">View All Classes</a>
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
