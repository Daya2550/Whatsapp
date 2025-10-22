<?php
require_once '../config/config.php';
requireSender();

$database = new Database();
$conn = $database->getConnection();
$sender_id = $_SESSION['sender_id'];

$message = '';
$error = '';

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'add':
            $name = sanitizeInput($_POST['name']);
            $phone_number = sanitizeInput($_POST['phone_number']);
            $email = sanitizeInput($_POST['email']);
            $birthday = $_POST['birthday'] ?: null;
            $notes = sanitizeInput($_POST['notes']);
            
            // Check if phone number already exists for this sender
            $query = "SELECT id FROM numbers WHERE sender_id = :sender_id AND phone_number = :phone_number";
            $stmt = $conn->prepare($query);
            $stmt->bindParam(':sender_id', $sender_id);
            $stmt->bindParam(':phone_number', $phone_number);
            $stmt->execute();
            
            if ($stmt->fetch()) {
                $error = 'Phone number already exists in your contacts';
            } else {
                $query = "INSERT INTO numbers (sender_id, name, phone_number, email, birthday, notes) 
                          VALUES (:sender_id, :name, :phone_number, :email, :birthday, :notes)";
                $stmt = $conn->prepare($query);
                $stmt->bindParam(':sender_id', $sender_id);
                $stmt->bindParam(':name', $name);
                $stmt->bindParam(':phone_number', $phone_number);
                $stmt->bindParam(':email', $email);
                $stmt->bindParam(':birthday', $birthday);
                $stmt->bindParam(':notes', $notes);
                
                if ($stmt->execute()) {
                    logActivity('Contact Added', "New contact added: {$name}", $sender_id);
                    $message = 'Contact added successfully';
                } else {
                    $error = 'Failed to add contact';
                }
            }
            break;
            
        case 'edit':
            $contact_id = $_POST['contact_id'];
            $name = sanitizeInput($_POST['name']);
            $phone_number = sanitizeInput($_POST['phone_number']);
            $email = sanitizeInput($_POST['email']);
            $birthday = $_POST['birthday'] ?: null;
            $notes = sanitizeInput($_POST['notes']);
            
            $query = "UPDATE numbers SET name = :name, phone_number = :phone_number, email = :email, 
                      birthday = :birthday, notes = :notes WHERE id = :id AND sender_id = :sender_id";
            $stmt = $conn->prepare($query);
            $stmt->bindParam(':name', $name);
            $stmt->bindParam(':phone_number', $phone_number);
            $stmt->bindParam(':email', $email);
            $stmt->bindParam(':birthday', $birthday);
            $stmt->bindParam(':notes', $notes);
            $stmt->bindParam(':id', $contact_id);
            $stmt->bindParam(':sender_id', $sender_id);
            
            if ($stmt->execute()) {
                logActivity('Contact Updated', "Contact updated: {$name}", $sender_id);
                $message = 'Contact updated successfully';
            } else {
                $error = 'Failed to update contact';
            }
            break;
            
        case 'delete':
            $contact_id = $_POST['contact_id'];
            
            $query = "DELETE FROM numbers WHERE id = :id AND sender_id = :sender_id";
            $stmt = $conn->prepare($query);
            $stmt->bindParam(':id', $contact_id);
            $stmt->bindParam(':sender_id', $sender_id);
            
            if ($stmt->execute()) {
                logActivity('Contact Deleted', "Contact deleted: ID {$contact_id}", $sender_id);
                $message = 'Contact deleted successfully';
            } else {
                $error = 'Failed to delete contact';
            }
            break;
            
        case 'bulk_import':
            if (isset($_FILES['import_file']) && $_FILES['import_file']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['import_file'];
                $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                $imported_count = 0;
                $skipped_count = 0;
                
                if ($file_extension === 'csv') {
                    $handle = fopen($file['tmp_name'], 'r');
                    if ($handle) {
                        // Skip header row
                        fgetcsv($handle);
                        while (($data = fgetcsv($handle)) !== FALSE) {
                            if (count($data) >= 2) {
                                $name = sanitizeInput($data[0]);
                                $phone_number = sanitizeInput($data[1]);
                                $email = isset($data[2]) ? sanitizeInput($data[2]) : '';
                                $birthday = isset($data[3]) ? $data[3] : null;
                                $notes = isset($data[4]) ? sanitizeInput($data[4]) : '';
                                
                                // Check duplicate
                                $query = "SELECT id FROM numbers WHERE sender_id = :sender_id AND phone_number = :phone_number";
                                $stmt = $conn->prepare($query);
                                $stmt->bindParam(':sender_id', $sender_id);
                                $stmt->bindParam(':phone_number', $phone_number);
                                $stmt->execute();
                                
                                if (!$stmt->fetch()) {
                                    $query = "INSERT INTO numbers (sender_id, name, phone_number, email, birthday, notes) 
                                             VALUES (:sender_id, :name, :phone_number, :email, :birthday, :notes)";
                                    $stmt = $conn->prepare($query);
                                    $stmt->bindParam(':sender_id', $sender_id);
                                    $stmt->bindParam(':name', $name);
                                    $stmt->bindParam(':phone_number', $phone_number);
                                    $stmt->bindParam(':email', $email);
                                    $stmt->bindParam(':birthday', $birthday);
                                    $stmt->bindParam(':notes', $notes);
                                    if ($stmt->execute()) { $imported_count++; } else { $skipped_count++; }
                                } else { $skipped_count++; }
                            }
                        }
                        fclose($handle);
                    } else {
                        $error = 'Unable to read CSV file';
                    }
                } elseif ($file_extension === 'vcf') {
                    $content = file_get_contents($file['tmp_name']);
                    if ($content !== false) {
                        $lines = preg_split("/(\r\n|\r|\n)/", $content);
                        $current = ['name' => '', 'phone' => '', 'email' => ''];
                        foreach ($lines as $line) {
                            $line = trim($line);
                            if (stripos($line, 'BEGIN:VCARD') === 0) {
                                $current = ['name' => '', 'phone' => '', 'email' => ''];
                                continue;
                            }
                            if (stripos($line, 'END:VCARD') === 0) {
                                $name = $current['name'] ?: $current['phone'];
                                $phone_number = $current['phone'];
                                $email = $current['email'];
                                if ($phone_number) {
                                    // Duplicate check
                                    $query = "SELECT id FROM numbers WHERE sender_id = :sender_id AND phone_number = :phone_number";
                                    $stmt = $conn->prepare($query);
                                    $stmt->bindParam(':sender_id', $sender_id);
                                    $stmt->bindParam(':phone_number', $phone_number);
                                    $stmt->execute();
                                    if (!$stmt->fetch()) {
                                        $query = "INSERT INTO numbers (sender_id, name, phone_number, email) 
                                                 VALUES (:sender_id, :name, :phone_number, :email)";
                                        $stmt = $conn->prepare($query);
                                        $stmt->bindParam(':sender_id', $sender_id);
                                        $stmt->bindParam(':name', $name);
                                        $stmt->bindParam(':phone_number', $phone_number);
                                        $stmt->bindParam(':email', $email);
                                        if ($stmt->execute()) { $imported_count++; } else { $skipped_count++; }
                                    } else { $skipped_count++; }
                                }
                                $current = ['name' => '', 'phone' => '', 'email' => ''];
                                continue;
                            }
                            if (!$current['name'] && preg_match('/^FN[^:]*:(.+)$/i', $line, $m)) {
                                $current['name'] = sanitizeInput($m[1]);
                                continue;
                            }
                            if (!$current['name'] && preg_match('/^N[^:]*:(.+)$/i', $line, $m)) {
                                // N:Last;First;... -> build "First Last"
                                $parts = explode(';', $m[1]);
                                $first = isset($parts[1]) ? trim($parts[1]) : '';
                                $last = isset($parts[0]) ? trim($parts[0]) : '';
                                $current['name'] = sanitizeInput(trim($first . ' ' . $last));
                                continue;
                            }
                            if (preg_match('/^TEL[^:]*:(.+)$/i', $line, $m)) {
                                $phone = preg_replace('/[^0-9+]/', '', $m[1]);
                                $current['phone'] = $phone;
                                continue;
                            }
                            if (!$current['email'] && preg_match('/^EMAIL[^:]*:(.+)$/i', $line, $m)) {
                                $current['email'] = sanitizeInput($m[1]);
                                continue;
                            }
                        }
                        logActivity('Bulk Import VCF', "Imported {$imported_count} contacts, skipped {$skipped_count}", $sender_id);
                        $message = "VCF import completed! Imported {$imported_count}, skipped {$skipped_count}.";
                    } else {
                        $error = 'Unable to read VCF file';
                    }
                } else {
                    $error = 'Please upload a CSV or VCF file';
                }
                if (!$error && $file_extension === 'csv') {
                    logActivity('Bulk Import', "Imported {$imported_count} contacts, skipped {$skipped_count}", $sender_id);
                    $message = "Bulk import completed! Imported {$imported_count} contacts, skipped {$skipped_count} duplicates.";
                }
            } else {
                $error = 'Please select a file to import';
            }
            break;
            
        case 'assign_to_class':
            $contact_ids = $_POST['contact_ids'] ?? [];
            $class_id = $_POST['class_id'];
            
            if (!empty($contact_ids) && $class_id) {
                $assigned_count = 0;
                
                foreach ($contact_ids as $contact_id) {
                    // Check if assignment already exists
                    $query = "SELECT id FROM number_classes WHERE number_id = :number_id AND class_id = :class_id";
                    $stmt = $conn->prepare($query);
                    $stmt->bindParam(':number_id', $contact_id);
                    $stmt->bindParam(':class_id', $class_id);
                    $stmt->execute();
                    
                    if (!$stmt->fetch()) {
                        $query = "INSERT INTO number_classes (number_id, class_id) VALUES (:number_id, :class_id)";
                        $stmt = $conn->prepare($query);
                        $stmt->bindParam(':number_id', $contact_id);
                        $stmt->bindParam(':class_id', $class_id);
                        
                        if ($stmt->execute()) {
                            $assigned_count++;
                        }
                    }
                }
                
                logActivity('Contacts Assigned to Class', "Assigned {$assigned_count} contacts to class", $sender_id);
                $message = "Assigned {$assigned_count} contacts to class successfully";
            } else {
                $error = 'Please select contacts and a class';
            }
            break;
            
        case 'remove_from_class':
            $contact_ids = $_POST['contact_ids'] ?? [];
            $class_id = $_POST['class_id'];
            
            if (!empty($contact_ids) && $class_id) {
                $placeholders = str_repeat('?,', count($contact_ids) - 1) . '?';
                $query = "DELETE FROM number_classes WHERE number_id IN ($placeholders) AND class_id = ?";
                $stmt = $conn->prepare($query);
                $params = array_merge($contact_ids, [$class_id]);
                $stmt->execute($params);
                
                $removed_count = $stmt->rowCount();
                logActivity('Contacts Removed from Class', "Removed {$removed_count} contacts from class", $sender_id);
                $message = "Removed {$removed_count} contacts from class successfully";
            } else {
                $error = 'Please select contacts and a class';
            }
            break;
            
        case 'bulk_delete':
            $contact_ids = $_POST['contact_ids'] ?? [];
            
            if (!empty($contact_ids)) {
                // First, delete from number_classes (remove class assignments)
                $placeholders = str_repeat('?,', count($contact_ids) - 1) . '?';
                $query = "DELETE FROM number_classes WHERE number_id IN ($placeholders)";
                $stmt = $conn->prepare($query);
                $stmt->execute($contact_ids);
                
                // Then delete the contacts
                $query = "DELETE FROM numbers WHERE id IN ($placeholders) AND sender_id = ?";
                $stmt = $conn->prepare($query);
                $params = array_merge($contact_ids, [$sender_id]);
                $stmt->execute($params);
                
                $deleted_count = $stmt->rowCount();
                logActivity('Bulk Delete Contacts', "Deleted {$deleted_count} contacts", $sender_id);
                $message = "Successfully deleted {$deleted_count} contacts";
            } else {
                $error = 'Please select contacts to delete';
            }
            break;
    }
}

// Get contacts with pagination
$page = $_GET['page'] ?? 1;
$limit = 20;
$offset = ($page - 1) * $limit;

$search = $_GET['search'] ?? '';
$class_filter = $_GET['class'] ?? '';

$where_conditions = ['n.sender_id = :sender_id'];
$params = [':sender_id' => $sender_id];

if (!empty($search)) {
    $where_conditions[] = "(n.name LIKE :search OR n.phone_number LIKE :search OR n.email LIKE :search)";
    $params[':search'] = "%{$search}%";
}

if (!empty($class_filter)) {
    $where_conditions[] = "nc.class_id = :class_id";
    $params[':class_id'] = $class_filter;
}

$where_clause = 'WHERE ' . implode(' AND ', $where_conditions);

// Get total count
$count_query = "SELECT COUNT(DISTINCT n.id) as total 
                FROM numbers n 
                LEFT JOIN number_classes nc ON n.id = nc.number_id 
                {$where_clause}";
$count_stmt = $conn->prepare($count_query);
foreach ($params as $key => $value) {
    $count_stmt->bindValue($key, $value);
}
$count_stmt->execute();
$total_contacts = $count_stmt->fetch()['total'];
$total_pages = ceil($total_contacts / $limit);

// Get contacts
$query = "SELECT n.*, GROUP_CONCAT(c.class_name) as classes 
          FROM numbers n 
          LEFT JOIN number_classes nc ON n.id = nc.number_id 
          LEFT JOIN classes c ON nc.class_id = c.id 
          {$where_clause} 
          GROUP BY n.id 
          ORDER BY n.created_at DESC 
          LIMIT :limit OFFSET :offset";
$stmt = $conn->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$contacts = $stmt->fetchAll();

// Handle export actions
if ($_GET['action'] ?? '') {
    $action = $_GET['action'];
    
    if ($action === 'export_excel') {
        require_once '../includes/pdf_generator.php';
        PDFGenerator::generateContactsExcel($contacts);
        exit;
    }
    
    if ($action === 'export_vcf') {
        require_once '../includes/pdf_generator.php';
        PDFGenerator::generateVCF($contacts);
        exit;
    }
}

// Get classes for filter
$query = "SELECT * FROM classes WHERE sender_id = :sender_id ORDER BY class_name";
$stmt = $conn->prepare($query);
$stmt->bindParam(':sender_id', $sender_id);
$stmt->execute();
$classes = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contacts - <?php echo APP_NAME; ?></title>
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
        
        .bulk-actions {
            transition: all 0.3s ease;
        }
        
        .bulk-actions.active {
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); }
            100% { transform: scale(1); }
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-3 col-lg-2 px-0">
                <div class="sidebar">
                    <div class="p-3">
                        <h5 class="text-white mb-0">
                            <i class="fab fa-whatsapp me-2"></i>
                            Sender Panel
                        </h5>
                    </div>
                    <nav class="nav flex-column p-3">
                        <a class="nav-link" href="dashboard.php">
                            <i class="fas fa-tachometer-alt me-2"></i>
                            Dashboard
                        </a>
                        <a class="nav-link active" href="contacts.php">
                            <i class="fas fa-address-book me-2"></i>
                            Contacts
                        </a>
                        <a class="nav-link" href="classes.php">
                            <i class="fas fa-layer-group me-2"></i>
                            Classes
                        </a>
                        <a class="nav-link" href="messages.php">
                            <i class="fas fa-envelope me-2"></i>
                            Messages
                        </a>
                        <a class="nav-link" href="compose.php">
                            <i class="fas fa-edit me-2"></i>
                            Compose
                        </a>
                        <a class="nav-link" href="schedule.php">
                            <i class="fas fa-clock me-2"></i>
                            Schedule
                        </a>
                        <a class="nav-link" href="subscription.php">
                            <i class="fas fa-credit-card me-2"></i>
                            Subscription
                        </a>
                        <a class="nav-link" href="profile.php">
                            <i class="fas fa-user me-2"></i>
                            Profile
                        </a>
                        <a class="nav-link" href="enhanced-profile.php">
                            <i class="fas fa-user-cog me-2"></i>
                            Enhanced Profile
                        </a>
                        <a class="nav-link" href="message-limits.php">
                            <i class="fas fa-chart-line me-2"></i>
                            Message Limits
                        </a>
                        <hr class="text-white-50">
                        <a class="nav-link" href="../logout.php">
                            <i class="fas fa-sign-out-alt me-2"></i>
                            Logout
                        </a>
                    </nav>
                </div>
            </div>
            
            <!-- Main Content -->
            <div class="col-md-9 col-lg-10">
                <div class="main-content">
                    <!-- Header -->
                    <div class="bg-white shadow-sm p-3 mb-4">
                        <div class="d-flex justify-content-between align-items-center">
                            <h4 class="mb-0">Contacts</h4>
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
                    
                    <!-- Filters and Add Button -->
                    <div class="bg-white p-3 mb-4 rounded shadow-sm">
                        <div class="row align-items-center">
                            <div class="col-md-4">
                                <input type="text" class="form-control" id="searchInput" placeholder="Search contacts..." 
                                       value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            <div class="col-md-3">
                                <select class="form-select" id="classFilter">
                                    <option value="">All Classes</option>
                                    <?php foreach ($classes as $class): ?>
                                        <option value="<?php echo $class['id']; ?>" 
                                                <?php echo $class_filter == $class['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($class['class_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <button type="button" class="btn btn-primary" onclick="searchContacts()">
                                    <i class="fas fa-search me-1"></i>
                                    Search
                                </button>
                                <button type="button" class="btn btn-outline-secondary" onclick="clearFilters()">
                                    <i class="fas fa-times me-1"></i>
                                    Clear
                                </button>
                            </div>
                            <div class="col-md-2 text-end">
                                <div class="btn-group" role="group">
                                    <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addContactModal">
                                        <i class="fas fa-plus me-1"></i>
                                        Add Contact
                                    </button>
                                    <button type="button" class="btn btn-danger bulk-actions" onclick="bulkDeleteContacts()" id="bulkDeleteBtn" style="display: none;">
                                        <i class="fas fa-trash me-1"></i>
                                        Delete Selected
                                    </button>
                                    <div class="btn-group" role="group">
                                        <button type="button" class="btn btn-info dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false" id="dropdownMenuButton">
                                            <span class="visually-hidden">Toggle Dropdown</span>
                                        </button>
                                        <ul class="dropdown-menu" aria-labelledby="dropdownMenuButton">
                                            <li><a class="dropdown-item" href="?action=export_excel"><i class="fas fa-file-excel me-2"></i>Export Excel</a></li>
                                            <li><a class="dropdown-item" href="?action=export_vcf"><i class="fas fa-address-card me-2"></i>Export VCF</a></li>
                                            <li><hr class="dropdown-divider"></li>
                                            <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#bulkImportModal"><i class="fas fa-upload me-2"></i>Bulk Import</a></li>
                                            <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#classManagementModal"><i class="fas fa-layer-group me-2"></i>Class Management</a></li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Contacts Table -->
                    <div class="bg-white rounded shadow-sm">
                        <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
                            <h6 class="mb-0">Contacts (<?php echo $total_contacts; ?> total)</h6>
                            <div id="selectionInfo" class="text-muted small" style="display: none;">
                                <span id="selectedCount">0</span> contacts selected
                            </div>
                        </div>
                        
                        <?php if (empty($contacts)): ?>
                            <div class="p-4 text-center">
                                <i class="fas fa-address-book fa-3x text-muted mb-3"></i>
                                <h5 class="text-muted">No contacts found</h5>
                                <p class="text-muted">Add your first contact to get started.</p>
                                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addContactModal">
                                    <i class="fas fa-plus me-1"></i>
                                    Add Contact
                                </button>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>
                                                <input type="checkbox" id="selectAll" onchange="toggleSelectAll()">
                                            </th>
                                            <th>Name</th>
                                            <th>Phone</th>
                                            <th>Email</th>
                                            <th>Birthday</th>
                                            <th>Classes</th>
                                            <th>Created</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($contacts as $contact): ?>
                                            <tr>
                                                <td>
                                                    <input type="checkbox" class="contact-checkbox" name="contact_ids[]" value="<?php echo $contact['id']; ?>">
                                                </td>
                                                <td>
                                                    <div>
                                                        <strong><?php echo htmlspecialchars($contact['name']); ?></strong>
                                                        <?php if ($contact['notes']): ?>
                                                            <br>
                                                            <small class="text-muted"><?php echo htmlspecialchars(substr($contact['notes'], 0, 30)) . '...'; ?></small>
                                                        <?php endif; ?>
                                                    </div>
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
                                                    <?php if ($contact['classes']): ?>
                                                        <span class="badge bg-primary"><?php echo htmlspecialchars($contact['classes']); ?></span>
                                                    <?php else: ?>
                                                        <span class="text-muted">No classes</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <small><?php echo date('M j, Y', strtotime($contact['created_at'])); ?></small>
                                                </td>
                                                <td>
                                                    <div class="btn-group btn-group-sm">
                                                        <button type="button" class="btn btn-outline-primary" 
                                                                data-bs-toggle="modal" data-bs-target="#editContactModal<?php echo $contact['id']; ?>">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                        <button type="button" class="btn btn-outline-danger" 
                                                                onclick="deleteContact(<?php echo $contact['id']; ?>, '<?php echo htmlspecialchars($contact['name']); ?>')">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                            
                                            <!-- Edit Modal -->
                                            <div class="modal fade" id="editContactModal<?php echo $contact['id']; ?>" tabindex="-1">
                                                <div class="modal-dialog">
                                                    <div class="modal-content">
                                                        <div class="modal-header">
                                                            <h5 class="modal-title">Edit Contact</h5>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                        </div>
                                                        <form method="POST">
                                                            <div class="modal-body">
                                                                <input type="hidden" name="action" value="edit">
                                                                <input type="hidden" name="contact_id" value="<?php echo $contact['id']; ?>">
                                                                
                                                                <div class="mb-3">
                                                                    <label class="form-label">Name <span class="text-danger">*</span></label>
                                                                    <input type="text" class="form-control" name="name" 
                                                                           value="<?php echo htmlspecialchars($contact['name']); ?>" required>
                                                                </div>
                                                                
                                                                <div class="mb-3">
                                                                    <label class="form-label">Phone Number <span class="text-danger">*</span></label>
                                                                    <input type="tel" class="form-control" name="phone_number" 
                                                                           value="<?php echo htmlspecialchars($contact['phone_number']); ?>" required>
                                                                </div>
                                                                
                                                                <div class="mb-3">
                                                                    <label class="form-label">Email</label>
                                                                    <input type="email" class="form-control" name="email" 
                                                                           value="<?php echo htmlspecialchars($contact['email']); ?>">
                                                                </div>
                                                                
                                                                <div class="mb-3">
                                                                    <label class="form-label">Birthday</label>
                                                                    <input type="date" class="form-control" name="birthday" 
                                                                           value="<?php echo $contact['birthday']; ?>">
                                                                </div>
                                                                
                                                                <div class="mb-3">
                                                                    <label class="form-label">Notes</label>
                                                                    <textarea class="form-control" name="notes" rows="3"><?php echo htmlspecialchars($contact['notes']); ?></textarea>
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                <button type="submit" class="btn btn-primary">Update Contact</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <!-- Pagination -->
                            <?php if ($total_pages > 1): ?>
                                <div class="p-3 border-top">
                                    <nav aria-label="Contacts pagination">
                                        <ul class="pagination pagination-sm justify-content-center mb-0">
                                            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                                <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                                    <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&class=<?php echo urlencode($class_filter); ?>">
                                                        <?php echo $i; ?>
                                                    </a>
                                                </li>
                                            <?php endfor; ?>
                                        </ul>
                                    </nav>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Add Contact Modal -->
    <div class="modal fade" id="addContactModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add New Contact</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add">
                        
                        <div class="mb-3">
                            <label class="form-label">Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="name" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Phone Number <span class="text-danger">*</span></label>
                            <input type="tel" class="form-control" name="phone_number" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" class="form-control" name="email">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Birthday</label>
                            <input type="date" class="form-control" name="birthday">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Notes</label>
                            <textarea class="form-control" name="notes" rows="3"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add Contact</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Bulk Import Modal -->
    <div class="modal fade" id="bulkImportModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Bulk Import Contacts</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" enctype="multipart/form-data">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="bulk_import">
                        
                        <div class="mb-3">
                            <label class="form-label">CSV File</label>
                            <input type="file" class="form-control" name="import_file" accept=".csv,.vcf" required>
                            <div class="form-text">
                                CSV format: Name, Phone, Email, Birthday (YYYY-MM-DD), Notes. VCF: standard vCard (.vcf)
                            </div>
                        </div>
                        
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>Note:</strong> Duplicate phone numbers will be skipped. Make sure your CSV has headers.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Import Contacts</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Class Management Modal -->
    <div class="modal fade" id="classManagementModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Class Management</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Select Class</label>
                        <select class="form-select" id="selectedClass">
                            <option value="">Choose a class...</option>
                            <?php foreach ($classes as $class): ?>
                                <option value="<?php echo $class['id']; ?>"><?php echo htmlspecialchars($class['class_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="d-grid gap-2">
                        <button type="button" class="btn btn-success" onclick="assignToClass()">
                            <i class="fas fa-plus me-2"></i>
                            Assign Selected to Class
                        </button>
                        <button type="button" class="btn btn-warning" onclick="removeFromClass()">
                            <i class="fas fa-minus me-2"></i>
                            Remove Selected from Class
                        </button>
                        <button type="button" class="btn btn-danger" onclick="bulkDeleteContacts()">
                            <i class="fas fa-trash me-2"></i>
                            Delete Selected Contacts
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Hidden form for delete action -->
    <form id="deleteForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="contact_id" id="deleteContactId">
    </form>

    <!-- Hidden form for class management -->
    <form id="classForm" method="POST" style="display: none;">
        <input type="hidden" name="action" id="classAction">
        <input type="hidden" name="class_id" id="classId">
    </form>
    
    <!-- Hidden form for bulk delete action -->
    <form id="bulkDeleteForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="bulk_delete">
    </form>
    
    <script>
        function searchContacts() {
            const search = document.getElementById('searchInput').value;
            const classFilter = document.getElementById('classFilter').value;
            const url = new URL(window.location);
            url.searchParams.set('search', search);
            url.searchParams.set('class', classFilter);
            url.searchParams.set('page', '1');
            window.location.href = url.toString();
        }
        
        function clearFilters() {
            document.getElementById('searchInput').value = '';
            document.getElementById('classFilter').value = '';
            window.location.href = 'contacts.php';
        }
        
        function deleteContact(contactId, contactName) {
            if (confirm('Are you sure you want to delete "' + contactName + '"? This action cannot be undone.')) {
                document.getElementById('deleteContactId').value = contactId;
                document.getElementById('deleteForm').submit();
            }
        }
        
        // Allow Enter key to trigger search
        document.getElementById('searchInput').addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                searchContacts();
            }
        });
        
        // Add event listeners to checkboxes for bulk delete button
        document.addEventListener('change', function(e) {
            if (e.target.classList.contains('contact-checkbox')) {
                updateBulkDeleteButton();
                updateSelectAllCheckbox();
            }
        });
        
        function toggleSelectAll() {
            const selectAll = document.getElementById('selectAll');
            const checkboxes = document.querySelectorAll('.contact-checkbox');
            
            checkboxes.forEach(checkbox => {
                checkbox.checked = selectAll.checked;
            });
            
            updateBulkDeleteButton();
        }
        
        function updateSelectAllCheckbox() {
            const selectAll = document.getElementById('selectAll');
            const checkboxes = document.querySelectorAll('.contact-checkbox');
            const checkedCount = document.querySelectorAll('.contact-checkbox:checked').length;
            const totalCount = checkboxes.length;
            
            if (checkedCount === 0) {
                selectAll.checked = false;
                selectAll.indeterminate = false;
            } else if (checkedCount === totalCount) {
                selectAll.checked = true;
                selectAll.indeterminate = false;
            } else {
                selectAll.checked = false;
                selectAll.indeterminate = true;
            }
        }
        
        function updateBulkDeleteButton() {
            const selectedContacts = getSelectedContacts();
            const bulkDeleteBtn = document.getElementById('bulkDeleteBtn');
            const selectionInfo = document.getElementById('selectionInfo');
            const selectedCount = document.getElementById('selectedCount');
            
            if (selectedContacts.length > 0) {
                bulkDeleteBtn.style.display = 'inline-block';
                bulkDeleteBtn.innerHTML = `<i class="fas fa-trash me-1"></i>Delete Selected (${selectedContacts.length})`;
                selectionInfo.style.display = 'block';
                selectedCount.textContent = selectedContacts.length;
                bulkDeleteBtn.classList.add('active');
            } else {
                bulkDeleteBtn.style.display = 'none';
                selectionInfo.style.display = 'none';
                bulkDeleteBtn.classList.remove('active');
            }
        }
        
        function assignToClass() {
            const selectedClass = document.getElementById('selectedClass').value;
            const selectedContacts = getSelectedContacts();
            
            if (!selectedClass) {
                alert('Please select a class');
                return;
            }
            
            if (selectedContacts.length === 0) {
                alert('Please select contacts to assign');
                return;
            }
            
            if (confirm(`Assign ${selectedContacts.length} contacts to the selected class?`)) {
                document.getElementById('classAction').value = 'assign_to_class';
                document.getElementById('classId').value = selectedClass;
                
                // Add selected contact IDs to form
                selectedContacts.forEach(contactId => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'contact_ids[]';
                    input.value = contactId;
                    document.getElementById('classForm').appendChild(input);
                });
                
                document.getElementById('classForm').submit();
            }
        }
        
        function removeFromClass() {
            const selectedClass = document.getElementById('selectedClass').value;
            const selectedContacts = getSelectedContacts();
            
            if (!selectedClass) {
                alert('Please select a class');
                return;
            }
            
            if (selectedContacts.length === 0) {
                alert('Please select contacts to remove');
                return;
            }
            
            if (confirm(`Remove ${selectedContacts.length} contacts from the selected class?`)) {
                document.getElementById('classAction').value = 'remove_from_class';
                document.getElementById('classId').value = selectedClass;
                
                // Add selected contact IDs to form
                selectedContacts.forEach(contactId => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'contact_ids[]';
                    input.value = contactId;
                    document.getElementById('classForm').appendChild(input);
                });
                
                document.getElementById('classForm').submit();
            }
        }
        
        function getSelectedContacts() {
            const checkboxes = document.querySelectorAll('.contact-checkbox:checked');
            return Array.from(checkboxes).map(checkbox => checkbox.value);
        }
        
        function bulkDeleteContacts() {
            const selectedContacts = getSelectedContacts();
            
            if (selectedContacts.length === 0) {
                alert('Please select contacts to delete');
                return;
            }
            
            if (confirm(`Are you sure you want to delete ${selectedContacts.length} selected contacts? This action cannot be undone.`)) {
                // Clear previous inputs
                const form = document.getElementById('bulkDeleteForm');
                const existingInputs = form.querySelectorAll('input[name="contact_ids[]"]');
                existingInputs.forEach(input => input.remove());
                
                // Add selected contact IDs to form
                selectedContacts.forEach(contactId => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'contact_ids[]';
                    input.value = contactId;
                    form.appendChild(input);
                });
                
                form.submit();
            }
        }
    </script>
</body>
</html>

                    

                    <?php if ($error): ?>

                        <div class="alert alert-danger alert-dismissible fade show" role="alert">

                            <i class="fas fa-exclamation-triangle me-2"></i>

                            <?php echo $error; ?>

                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>

                        </div>

                    <?php endif; ?>

                    



                    <div class="bg-white rounded shadow-sm">

                        <div class="p-3 border-bottom">

                            <h6 class="mb-0">Contacts (<?php echo $total_contacts; ?> total)</h6>

                        </div>

                        

                        <?php if (empty($contacts)): ?>

                            <div class="p-4 text-center">

                                <i class="fas fa-address-book fa-3x text-muted mb-3"></i>

                                <h5 class="text-muted">No contacts found</h5>

                                <p class="text-muted">Add your first contact to get started.</p>

                                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addContactModal">

                                    <i class="fas fa-plus me-1"></i>

                                    Add Contact

                                </button>

                            </div>

                        <?php else: ?>

                            <div class="table-responsive">

                                <table class="table table-hover mb-0">

                                    <thead class="table-light">

                                        <tr>

                                            <th>

                                                <input type="checkbox" id="selectAll" onchange="toggleSelectAll()">

                                            </th>

                                            <th>Name</th>

                                            <th>Phone</th>

                                            <th>Email</th>

                                            <th>Birthday</th>

                                            <th>Classes</th>

                                            <th>Created</th>

                                            <th>Actions</th>

                                        </tr>

                                    </thead>

                                    <tbody>

                                        <?php foreach ($contacts as $contact): ?>

                                            <tr>

                                                <td>

                                                    <input type="checkbox" class="contact-checkbox" name="contact_ids[]" value="<?php echo $contact['id']; ?>">

                                                </td>

                                                <td>

                                                    <div>

                                                        <strong><?php echo htmlspecialchars($contact['name']); ?></strong>

                                                        <?php if ($contact['notes']): ?>

                                                            <br>

                                                            <small class="text-muted"><?php echo htmlspecialchars(substr($contact['notes'], 0, 30)) . '...'; ?></small>

                                                        <?php endif; ?>

                                                    </div>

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

                                                    <?php if ($contact['classes']): ?>

                                                        <span class="badge bg-primary"><?php echo htmlspecialchars($contact['classes']); ?></span>

                                                    <?php else: ?>

                                                        <span class="text-muted">No classes</span>

                                                    <?php endif; ?>

                                                </td>

                                                <td>

                                                    <small><?php echo date('M j, Y', strtotime($contact['created_at'])); ?></small>

                                                </td>

                                                <td>

                                                    <div class="btn-group btn-group-sm">

                                                        <button type="button" class="btn btn-outline-primary" 

                                                                data-bs-toggle="modal" data-bs-target="#editContactModal<?php echo $contact['id']; ?>">

                                                            <i class="fas fa-edit"></i>

                                                        </button>

                                                        <button type="button" class="btn btn-outline-danger" 

                                                                onclick="deleteContact(<?php echo $contact['id']; ?>, '<?php echo htmlspecialchars($contact['name']); ?>')">

                                                            <i class="fas fa-trash"></i>

                                                        </button>

                                                    </div>

                                                </td>

                                            </tr>

                                            

                                            <!-- Edit Modal -->

                                            <div class="modal fade" id="editContactModal<?php echo $contact['id']; ?>" tabindex="-1">

                                                <div class="modal-dialog">

                                                    <div class="modal-content">

                                                        <div class="modal-header">

                                                            <h5 class="modal-title">Edit Contact</h5>

                                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>

                                                        </div>

                                                        <form method="POST">

                                                            <div class="modal-body">

                                                                <input type="hidden" name="action" value="edit">

                                                                <input type="hidden" name="contact_id" value="<?php echo $contact['id']; ?>">

                                                                

                                                                <div class="mb-3">

                                                                    <label class="form-label">Name <span class="text-danger">*</span></label>

                                                                    <input type="text" class="form-control" name="name" 

                                                                           value="<?php echo htmlspecialchars($contact['name']); ?>" required>

                                                                </div>

                                                                

                                                                <div class="mb-3">

                                                                    <label class="form-label">Phone Number <span class="text-danger">*</span></label>

                                                                    <input type="tel" class="form-control" name="phone_number" 

                                                                           value="<?php echo htmlspecialchars($contact['phone_number']); ?>" required>

                                                                </div>

                                                                

                                                                <div class="mb-3">

                                                                    <label class="form-label">Email</label>

                                                                    <input type="email" class="form-control" name="email" 

                                                                           value="<?php echo htmlspecialchars($contact['email']); ?>">

                                                                </div>

                                                                

                                                                <div class="mb-3">

                                                                    <label class="form-label">Birthday</label>

                                                                    <input type="date" class="form-control" name="birthday" 

                                                                           value="<?php echo $contact['birthday']; ?>">

                                                                </div>

                                                                

                                                                <div class="mb-3">

                                                                    <label class="form-label">Notes</label>

                                                                    <textarea class="form-control" name="notes" rows="3"><?php echo htmlspecialchars($contact['notes']); ?></textarea>

                                                                </div>

                                                            </div>

                                                            <div class="modal-footer">

                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>

                                                                <button type="submit" class="btn btn-primary">Update Contact</button>

                                                            </div>

                                                        </form>

                                                    </div>

                                                </div>

                                            </div>

                                        <?php endforeach; ?>

                                    </tbody>

                                </table>

                            </div>

                            

                            <!-- Pagination -->

                            <?php if ($total_pages > 1): ?>

                                <div class="p-3 border-top">

                                    <nav aria-label="Contacts pagination">

                                        <ul class="pagination pagination-sm justify-content-center mb-0">

                                            <?php for ($i = 1; $i <= $total_pages; $i++): ?>

                                                <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">

                                                    <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&class=<?php echo urlencode($class_filter); ?>">

                                                        <?php echo $i; ?>

                                                    </a>

                                                </li>

                                            <?php endfor; ?>

                                        </ul>

                                    </nav>

                                </div>

                            <?php endif; ?>

                        <?php endif; ?>

                    </div>

                </div>

            </div>

        </div>

    </div>

    

    <!-- Add Contact Modal -->

    <div class="modal fade" id="addContactModal" tabindex="-1">

        <div class="modal-dialog">

            <div class="modal-content">

                <div class="modal-header">

                    <h5 class="modal-title">Add New Contact</h5>

                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>

                </div>

                <form method="POST">

                    <div class="modal-body">

                        <input type="hidden" name="action" value="add">

                        

                        <div class="mb-3">

                            <label class="form-label">Name <span class="text-danger">*</span></label>

                            <input type="text" class="form-control" name="name" required>

                        </div>

                        

                        <div class="mb-3">

                            <label class="form-label">Phone Number <span class="text-danger">*</span></label>

                            <input type="tel" class="form-control" name="phone_number" required>

                        </div>

                        

                        <div class="mb-3">

                            <label class="form-label">Email</label>

                            <input type="email" class="form-control" name="email">

                        </div>

                        

                        <div class="mb-3">

                            <label class="form-label">Birthday</label>

                            <input type="date" class="form-control" name="birthday">

                        </div>

                        

                        <div class="mb-3">

                            <label class="form-label">Notes</label>

                            <textarea class="form-control" name="notes" rows="3"></textarea>

                        </div>

                    </div>

                    <div class="modal-footer">

                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>

                        <button type="submit" class="btn btn-primary">Add Contact</button>

                    </div>

                </form>

            </div>

        </div>

    </div>

    

    <!-- Bulk Import Modal -->

    <div class="modal fade" id="bulkImportModal" tabindex="-1">

        <div class="modal-dialog">

            <div class="modal-content">

                <div class="modal-header">

                    <h5 class="modal-title">Bulk Import Contacts</h5>

                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>

                </div>

                <form method="POST" enctype="multipart/form-data">

                    <div class="modal-body">

                        <input type="hidden" name="action" value="bulk_import">

                        

                        <div class="mb-3">

                            <label class="form-label">CSV File</label>

                            <input type="file" class="form-control" name="import_file" accept=".csv,.vcf" required>

                            <div class="form-text">

                                CSV format: Name, Phone, Email, Birthday (YYYY-MM-DD), Notes. VCF: standard vCard (.vcf)

                            </div>

                        </div>

                        

                        <div class="alert alert-info">

                            <i class="fas fa-info-circle me-2"></i>

                            <strong>Note:</strong> Duplicate phone numbers will be skipped. Make sure your CSV has headers.

                        </div>

                    </div>

                    <div class="modal-footer">

                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>

                        <button type="submit" class="btn btn-primary">Import Contacts</button>

                    </div>

                </form>

            </div>

        </div>

    </div>



    <!-- Class Management Modal -->

    <div class="modal fade" id="classManagementModal" tabindex="-1">

        <div class="modal-dialog">

            <div class="modal-content">

                <div class="modal-header">

                    <h5 class="modal-title">Class Management</h5>

                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>

                </div>

                <div class="modal-body">

                    <div class="mb-3">

                        <label class="form-label">Select Class</label>

                        <select class="form-select" id="selectedClass">

                            <option value="">Choose a class...</option>

                            <?php foreach ($classes as $class): ?>

                                <option value="<?php echo $class['id']; ?>"><?php echo htmlspecialchars($class['class_name']); ?></option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    

                    <div class="d-grid gap-2">

                        <button type="button" class="btn btn-success" onclick="assignToClass()">

                            <i class="fas fa-plus me-2"></i>

                            Assign Selected to Class

                        </button>

                        <button type="button" class="btn btn-warning" onclick="removeFromClass()">

                            <i class="fas fa-minus me-2"></i>

                            Remove Selected from Class

                        </button>

                    </div>

                </div>

            </div>

        </div>

    </div>



    <!-- Hidden form for delete action -->

    <form id="deleteForm" method="POST" style="display: none;">

        <input type="hidden" name="action" value="delete">

        <input type="hidden" name="contact_id" id="deleteContactId">

    </form>



    <!-- Hidden form for class management -->

    <form id="classForm" method="POST" style="display: none;">

        <input type="hidden" name="action" id="classAction">

        <input type="hidden" name="class_id" id="classId">

    </form>

    

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>

    <script>

        function searchContacts() {

            const search = document.getElementById('searchInput').value;

            const classFilter = document.getElementById('classFilter').value;

            const url = new URL(window.location);

            url.searchParams.set('search', search);

            url.searchParams.set('class', classFilter);

            url.searchParams.set('page', '1');

            window.location.href = url.toString();

        }

        

        function clearFilters() {

            document.getElementById('searchInput').value = '';

            document.getElementById('classFilter').value = '';

            window.location.href = 'contacts.php';

        }

        

        function deleteContact(contactId, contactName) {

            if (confirm('Are you sure you want to delete "' + contactName + '"? This action cannot be undone.')) {

                document.getElementById('deleteContactId').value = contactId;

                document.getElementById('deleteForm').submit();

            }

        }

        

        // Allow Enter key to trigger search

        document.getElementById('searchInput').addEventListener('keypress', function(e) {

            if (e.key === 'Enter') {

                searchContacts();

            }

        });

        

        function toggleSelectAll() {

            const selectAll = document.getElementById('selectAll');

            const checkboxes = document.querySelectorAll('.contact-checkbox');

            

            checkboxes.forEach(checkbox => {

                checkbox.checked = selectAll.checked;

            });

        }

        

        function assignToClass() {

            const selectedClass = document.getElementById('selectedClass').value;

            const selectedContacts = getSelectedContacts();

            

            if (!selectedClass) {

                alert('Please select a class');

                return;

            }

            

            if (selectedContacts.length === 0) {

                alert('Please select contacts to assign');

                return;

            }

            

            if (confirm(`Assign ${selectedContacts.length} contacts to the selected class?`)) {

                document.getElementById('classAction').value = 'assign_to_class';

                document.getElementById('classId').value = selectedClass;

                

                // Add selected contact IDs to form

                selectedContacts.forEach(contactId => {

                    const input = document.createElement('input');

                    input.type = 'hidden';

                    input.name = 'contact_ids[]';

                    input.value = contactId;

                    document.getElementById('classForm').appendChild(input);

                });

                

                document.getElementById('classForm').submit();

            }

        }

        

        function removeFromClass() {

            const selectedClass = document.getElementById('selectedClass').value;

            const selectedContacts = getSelectedContacts();

            

            if (!selectedClass) {

                alert('Please select a class');

                return;

            }

            

            if (selectedContacts.length === 0) {

                alert('Please select contacts to remove');

                return;

            }

            

            if (confirm(`Remove ${selectedContacts.length} contacts from the selected class?`)) {

                document.getElementById('classAction').value = 'remove_from_class';

                document.getElementById('classId').value = selectedClass;

                

                // Add selected contact IDs to form

                selectedContacts.forEach(contactId => {

                    const input = document.createElement('input');

                    input.type = 'hidden';

                    input.name = 'contact_ids[]';

                    input.value = contactId;

                    document.getElementById('classForm').appendChild(input);

                });

                

                document.getElementById('classForm').submit();

            }

        }

        

        function getSelectedContacts() {

            const checkboxes = document.querySelectorAll('.contact-checkbox:checked');

            return Array.from(checkboxes).map(checkbox => checkbox.value);

        }
        
        // Initialize dropdown functionality
        document.addEventListener('DOMContentLoaded', function() {
            // Initialize all dropdowns
            var dropdownElementList = [].slice.call(document.querySelectorAll('.dropdown-toggle'));
            var dropdownList = dropdownElementList.map(function (dropdownToggleEl) {
                return new bootstrap.Dropdown(dropdownToggleEl);
            });
            
            // Ensure dropdown works on click
            document.getElementById('dropdownMenuButton').addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                var dropdown = bootstrap.Dropdown.getInstance(this) || new bootstrap.Dropdown(this);
                dropdown.toggle();
            });
        });

    </script>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>


