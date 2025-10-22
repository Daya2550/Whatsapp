<?php
require_once '../config/config.php';
requireAdmin();

$database = new Database();
$conn = $database->getConnection();

// Handle export actions - moved after data fetching

// Get filter parameters
$filter_sender = $_GET['sender'] ?? '';
$filter_class = $_GET['class'] ?? '';
$filter_search = $_GET['search'] ?? '';
$filter_birthday_month = $_GET['birthday_month'] ?? '';

// Build query with filters
$where_conditions = [];
$params = [];

if ($filter_sender) {
    $where_conditions[] = "n.sender_id = ?";
    $params[] = $filter_sender;
}

if ($filter_class) {
    $where_conditions[] = "nc.class_id = ?";
    $params[] = $filter_class;
}

if ($filter_search) {
    $where_conditions[] = "(n.name LIKE ? OR n.phone_number LIKE ? OR n.email LIKE ?)";
    $params[] = "%{$filter_search}%";
    $params[] = "%{$filter_search}%";
    $params[] = "%{$filter_search}%";
}

if ($filter_birthday_month) {
    $where_conditions[] = "MONTH(n.birthday) = ?";
    $params[] = $filter_birthday_month;
}

$where_clause = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";

// Get contacts with sender and class information
$query = "SELECT n.*, s.name as sender_name, s.business_name, GROUP_CONCAT(c.class_name) as classes 
         FROM numbers n 
         JOIN senders s ON n.sender_id = s.id 
         LEFT JOIN number_classes nc ON n.id = nc.number_id 
         LEFT JOIN classes c ON nc.class_id = c.id 
         {$where_clause}
         GROUP BY n.id 
         ORDER BY s.name, n.name";
$stmt = $conn->prepare($query);
$stmt->execute($params);
$contacts = $stmt->fetchAll();

// Get senders for filter
$query = "SELECT id, name, business_name FROM senders WHERE active_status = 'active' ORDER BY name";
$stmt = $conn->prepare($query);
$stmt->execute();
$senders = $stmt->fetchAll();

// Get classes for filter
$query = "SELECT c.id, c.class_name, s.name as sender_name FROM classes c 
         JOIN senders s ON c.sender_id = s.id 
         WHERE s.active_status = 'active' 
         ORDER BY s.name, c.class_name";
$stmt = $conn->prepare($query);
$stmt->execute();
$classes = $stmt->fetchAll();

// Get statistics
$stats = [];
$query = "SELECT COUNT(*) as total FROM numbers n JOIN senders s ON n.sender_id = s.id WHERE s.active_status = 'active'";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['total_contacts'] = $stmt->fetch()['total'];

$query = "SELECT COUNT(DISTINCT n.sender_id) as total FROM numbers n JOIN senders s ON n.sender_id = s.id WHERE s.active_status = 'active'";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['total_senders'] = $stmt->fetch()['total'];

$query = "SELECT COUNT(DISTINCT c.id) as total FROM classes c JOIN senders s ON c.sender_id = s.id WHERE s.active_status = 'active'";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['total_classes'] = $stmt->fetch()['total'];

$query = "SELECT COUNT(*) as total FROM numbers n JOIN senders s ON n.sender_id = s.id WHERE s.active_status = 'active' AND n.birthday IS NOT NULL";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['contacts_with_birthday'] = $stmt->fetch()['total'];

// Handle export actions
if ($_GET['action'] ?? '') {
    $action = $_GET['action'];
    
    if ($action === 'export_excel') {
        require_once '../includes/excel_generator.php';
        ExcelGenerator::generateContactsExcel($contacts);
        exit;
    }
    
    if ($action === 'export_vcf') {
        require_once '../includes/pdf_generator.php';
        PDFGenerator::generateVCF($contacts);
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contacts Dashboard - <?php echo APP_NAME; ?></title>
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
                <?php include __DIR__ . '/includes/admin_sidebar.php'; ?>
            </div>
            
            <!-- Main Content -->
            <div class="col-md-9 col-lg-10">
                <div class="main-content">
                    <!-- Header -->
                    <div class="bg-white shadow-sm p-3 mb-4">
                        <div class="d-flex justify-content-between align-items-center">
                            <h4 class="mb-0">Contacts Dashboard</h4>
                            <div class="d-flex align-items-center">
                                <div class="btn-group me-3">
                                    <a href="?action=export_excel" class="btn btn-success btn-sm">
                                        <i class="fas fa-file-excel me-1"></i>
                                        Export Excel
                                    </a>
                                    <a href="?action=export_vcf" class="btn btn-info btn-sm">
                                        <i class="fas fa-address-card me-1"></i>
                                        Export VCF
                                    </a>
                                </div>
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
                                        <i class="fas fa-users"></i>
                                    </div>
                                    <div>
                                        <h6 class="text-muted mb-0">Active Senders</h6>
                                        <h4 class="mb-0"><?php echo $stats['total_senders']; ?></h4>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="stat-card p-3">
                                <div class="d-flex align-items-center">
                                    <div class="stat-icon bg-info me-3">
                                        <i class="fas fa-layer-group"></i>
                                    </div>
                                    <div>
                                        <h6 class="text-muted mb-0">Total Classes</h6>
                                        <h4 class="mb-0"><?php echo $stats['total_classes']; ?></h4>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="stat-card p-3">
                                <div class="d-flex align-items-center">
                                    <div class="stat-icon bg-warning me-3">
                                        <i class="fas fa-birthday-cake"></i>
                                    </div>
                                    <div>
                                        <h6 class="text-muted mb-0">With Birthdays</h6>
                                        <h4 class="mb-0"><?php echo $stats['contacts_with_birthday']; ?></h4>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Filters -->
                    <div class="stat-card p-3 mb-4">
                        <h6 class="mb-3">
                            <i class="fas fa-filter me-2"></i>
                            Filters
                        </h6>
                        <form method="GET" class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label">Search</label>
                                <input type="text" name="search" class="form-control" placeholder="Search contacts..." value="<?php echo htmlspecialchars($filter_search); ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Sender</label>
                                <select name="sender" class="form-select">
                                    <option value="">All Senders</option>
                                    <?php foreach ($senders as $sender): ?>
                                        <option value="<?php echo $sender['id']; ?>" <?php echo $filter_sender == $sender['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($sender['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Class</label>
                                <select name="class" class="form-select">
                                    <option value="">All Classes</option>
                                    <?php foreach ($classes as $class): ?>
                                        <option value="<?php echo $class['id']; ?>" <?php echo $filter_class == $class['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($class['class_name']); ?> (<?php echo htmlspecialchars($class['sender_name']); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Birthday Month</label>
                                <select name="birthday_month" class="form-select">
                                    <option value="">All Months</option>
                                    <?php for ($i = 1; $i <= 12; $i++): ?>
                                        <option value="<?php echo $i; ?>" <?php echo $filter_birthday_month == $i ? 'selected' : ''; ?>>
                                            <?php echo date('F', mktime(0, 0, 0, $i, 1)); ?>
                                        </option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-search me-1"></i>
                                    Apply Filters
                                </button>
                                <a href="contacts-dashboard.php" class="btn btn-outline-secondary">
                                    <i class="fas fa-times me-1"></i>
                                    Clear Filters
                                </a>
                            </div>
                        </form>
                    </div>
                    
                    <!-- Contacts Table -->
                    <div class="stat-card p-3">
                        <h6 class="mb-3">
                            <i class="fas fa-list me-2"></i>
                            All Contacts (<?php echo count($contacts); ?> found)
                        </h6>
                        
                        <?php if (empty($contacts)): ?>
                            <div class="text-center py-5">
                                <i class="fas fa-address-book fa-3x text-muted mb-3"></i>
                                <h5 class="text-muted">No contacts found</h5>
                                <p class="text-muted">Try adjusting your filters or check back later.</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Name</th>
                                            <th>Phone</th>
                                            <th>Email</th>
                                            <th>Birthday</th>
                                            <th>Sender</th>
                                            <th>Classes</th>
                                            <th>Notes</th>
                                            <th>Created</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($contacts as $contact): ?>
                                            <tr>
                                                <td>
                                                    <strong><?php echo htmlspecialchars($contact['name']); ?></strong>
                                                </td>
                                                <td>
                                                    <a href="https://wa.me/<?php echo preg_replace('/[^0-9]/', '', $contact['phone_number']); ?>" 
                                                       target="_blank" class="text-decoration-none">
                                                        <?php echo htmlspecialchars($contact['phone_number']); ?>
                                                        <i class="fab fa-whatsapp text-success ms-1"></i>
                                                    </a>
                                                </td>
                                                <td><?php echo htmlspecialchars($contact['email']); ?></td>
                                                <td>
                                                    <?php if ($contact['birthday']): ?>
                                                        <?php echo date('M j', strtotime($contact['birthday'])); ?>
                                                    <?php else: ?>
                                                        <span class="text-muted">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div>
                                                        <strong><?php echo htmlspecialchars($contact['sender_name']); ?></strong>
                                                        <br><small class="text-muted"><?php echo htmlspecialchars($contact['business_name']); ?></small>
                                                    </div>
                                                </td>
                                                <td>
                                                    <?php if ($contact['classes']): ?>
                                                        <span class="badge bg-primary"><?php echo htmlspecialchars($contact['classes']); ?></span>
                                                    <?php else: ?>
                                                        <span class="text-muted">No classes</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($contact['notes']): ?>
                                                        <span title="<?php echo htmlspecialchars($contact['notes']); ?>">
                                                            <?php echo htmlspecialchars(substr($contact['notes'], 0, 30)) . '...'; ?>
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="text-muted">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <small><?php echo date('M j, Y', strtotime($contact['created_at'])); ?></small>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
