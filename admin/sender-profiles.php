<?php
require_once '../config/config.php';
require_once '../includes/utils.php';
require_once '../includes/pdf_generator.php';
require_once '../includes/excel_generator.php';
requireAdmin();

$database = new Database();
$conn = $database->getConnection();

// Handle actions
if ($_POST) {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update_profile') {
        $sender_id = $_POST['sender_id'] ?? '';
        $bio = $_POST['bio'] ?? '';
        $website = $_POST['website'] ?? '';
        $address = $_POST['address'] ?? '';
        $city = $_POST['city'] ?? '';
        $state = $_POST['state'] ?? '';
        $country = $_POST['country'] ?? '';
        $postal_code = $_POST['postal_code'] ?? '';
        $timezone = $_POST['timezone'] ?? '';
        $language = $_POST['language'] ?? 'en';
        
        if ($sender_id) {
            // Check if profile exists
            $query = "SELECT id FROM sender_profiles WHERE sender_id = ?";
            $stmt = $conn->prepare($query);
            $stmt->execute([$sender_id]);
            
            if ($stmt->fetch()) {
                // Update existing profile
                $query = "UPDATE sender_profiles SET bio = ?, website = ?, address = ?, city = ?, state = ?, country = ?, postal_code = ?, timezone = ?, language = ? WHERE sender_id = ?";
                $stmt = $conn->prepare($query);
                $stmt->execute([$bio, $website, $address, $city, $state, $country, $postal_code, $timezone, $language, $sender_id]);
            } else {
                // Create new profile
                $query = "INSERT INTO sender_profiles (sender_id, bio, website, address, city, state, country, postal_code, timezone, language) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt = $conn->prepare($query);
                $stmt->execute([$sender_id, $bio, $website, $address, $city, $state, $country, $postal_code, $timezone, $language]);
            }
            
            $_SESSION['success'] = "Sender profile updated successfully!";
        }
    }
    
    if ($action === 'admin_login') {
        $sender_id = $_POST['sender_id'] ?? '';
        if ($sender_id) {
            // Set session for admin login as sender
            $_SESSION['admin_as_sender'] = true;
            $_SESSION['admin_original_user_id'] = $_SESSION['user_id'];
            $_SESSION['admin_original_user_name'] = $_SESSION['user_name'];
            $_SESSION['user_id'] = $sender_id;
            
            // Get sender details
            $query = "SELECT name FROM senders WHERE id = ?";
            $stmt = $conn->prepare($query);
            $stmt->execute([$sender_id]);
            $sender = $stmt->fetch();
            
            if ($sender) {
                $_SESSION['user_name'] = $sender['name'];
                $_SESSION['success'] = "Logged in as sender: " . $sender['name'];
                header('Location: ../sender/dashboard.php');
                exit;
            }
        }
    }
}

// Handle export actions
if ($_GET['action'] ?? '') {
    $action = $_GET['action'];
    
    if ($action === 'export_pdf') {
        $query = "SELECT s.*, sp.*, sub.plan_name, sub.message_limit, sub.used_messages, sub.expires_at
                  FROM senders s 
                  LEFT JOIN sender_profiles sp ON s.id = sp.sender_id 
                  LEFT JOIN subscriptions sub ON s.id = sub.sender_id AND sub.status = 'active'
                  ORDER BY s.created_at DESC";
        $stmt = $conn->prepare($query);
        $stmt->execute();
        $senders = $stmt->fetchAll();
        
        PDFGenerator::generateSenderProfilesPDF($senders);
        exit;
    }
    
    if ($action === 'export_excel') {
        $query = "SELECT s.*, sp.*, sub.plan_name, sub.message_limit, sub.used_messages, sub.expires_at
                  FROM senders s 
                  LEFT JOIN sender_profiles sp ON s.id = sp.sender_id 
                  LEFT JOIN subscriptions sub ON s.id = sub.sender_id AND sub.status = 'active'
                  ORDER BY s.created_at DESC";
        $stmt = $conn->prepare($query);
        $stmt->execute();
        $senders = $stmt->fetchAll();
        
        ExcelGenerator::generateSenderProfilesExcel($senders);
        exit;
    }
}

// Get senders with profiles and subscription details
$query = "SELECT s.*, sp.*, sub.plan_name, sub.message_limit, sub.used_messages, sub.expires_at,
          (SELECT COUNT(*) FROM contacts WHERE sender_id = s.id) as contact_count,
          (SELECT COUNT(*) FROM messages WHERE sender_id = s.id) as message_count
          FROM senders s 
          LEFT JOIN sender_profiles sp ON s.id = sp.sender_id 
          LEFT JOIN subscriptions sub ON s.id = sub.sender_id AND sub.status = 'active'
          ORDER BY s.created_at DESC";
$stmt = $conn->prepare($query);
$stmt->execute();
$senders = $stmt->fetchAll();

// Get statistics
$stats = [];
$query = "SELECT COUNT(*) as total FROM senders";
$stmt = $conn->prepare($query);
$stmt->fetch()['total'];

$query = "SELECT COUNT(*) as total FROM senders WHERE status = 'active'";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['active'] = $stmt->fetch()['total'];

$query = "SELECT COUNT(*) as total FROM senders WHERE subscription_status = 'active'";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['subscribed'] = $stmt->fetch()['total'];

$query = "SELECT COUNT(*) as total FROM senders WHERE status = 'inactive'";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['inactive'] = $stmt->fetch()['total'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sender Profiles - <?php echo APP_NAME; ?></title>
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
        .sender-card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            margin-bottom: 1rem;
            transition: transform 0.2s;
        }
        .sender-card:hover {
            transform: translateY(-2px);
        }
        .profile-picture {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            object-fit: cover;
        }
        .status-active { color: #28a745; }
        .status-inactive { color: #dc3545; }
        .subscription-active { color: #28a745; }
        .subscription-expired { color: #dc3545; }
        .subscription-pending { color: #ffc107; }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <nav class="col-md-3 col-lg-2 d-md-block sidebar collapse">
                <div class="position-sticky pt-3">
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link" href="dashboard.php">
                                <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="messages.php">
                                <i class="fas fa-envelope me-2"></i>Messages
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="senders.php">
                                <i class="fas fa-users me-2"></i>Senders
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="contacts-dashboard.php">
                                <i class="fas fa-address-book me-2"></i>Contacts
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="enhanced-scheduling.php">
                                <i class="fas fa-clock me-2"></i>Enhanced Scheduling
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="subscriptions.php">
                                <i class="fas fa-credit-card me-2"></i>Subscriptions
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="sender-profiles.php">
                                <i class="fas fa-user-circle me-2"></i>Sender Profiles
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="activity-logs.php">
                                <i class="fas fa-list me-2"></i>Activity Logs
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="data-management.php">
                                <i class="fas fa-database me-2"></i>Data Management
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="admin-management.php">
                                <i class="fas fa-user-shield me-2"></i>Admin Management
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="settings.php">
                                <i class="fas fa-cog me-2"></i>Settings
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="profile.php">
                                <i class="fas fa-user me-2"></i>Profile
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="../logout.php">
                                <i class="fas fa-sign-out-alt me-2"></i>Logout
                            </a>
                        </li>
                    </ul>
                </div>
            </nav>

            <!-- Main content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">
                        <i class="fas fa-user-circle me-2"></i>Sender Profiles
                    </h1>
                    <div class="d-flex align-items-center">
                        <div class="btn-group me-3">
                            <a href="?action=export_pdf" class="btn btn-success btn-sm">
                                <i class="fas fa-file-pdf me-1"></i>Export PDF
                            </a>
                            <a href="?action=export_excel" class="btn btn-primary btn-sm">
                                <i class="fas fa-file-excel me-1"></i>Export Excel
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Statistics Cards -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="stat-card p-3">
                            <div class="d-flex align-items-center">
                                <div class="stat-icon bg-primary me-3">
                                    <i class="fas fa-users"></i>
                                </div>
                                <div>
                                    <h4 class="mb-0"><?php echo $stats['total']; ?></h4>
                                    <small class="text-muted">Total Senders</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-card p-3">
                            <div class="d-flex align-items-center">
                                <div class="stat-icon bg-success me-3">
                                    <i class="fas fa-check-circle"></i>
                                </div>
                                <div>
                                    <h4 class="mb-0"><?php echo $stats['active']; ?></h4>
                                    <small class="text-muted">Active Senders</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-card p-3">
                            <div class="d-flex align-items-center">
                                <div class="stat-icon bg-info me-3">
                                    <i class="fas fa-credit-card"></i>
                                </div>
                                <div>
                                    <h4 class="mb-0"><?php echo $stats['subscribed']; ?></h4>
                                    <small class="text-muted">Subscribed</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-card p-3">
                            <div class="d-flex align-items-center">
                                <div class="stat-icon bg-warning me-3">
                                    <i class="fas fa-pause-circle"></i>
                                </div>
                                <div>
                                    <h4 class="mb-0"><?php echo $stats['inactive']; ?></h4>
                                    <small class="text-muted">Inactive</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Senders List -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-list me-2"></i>Sender Profiles
                        </h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($senders)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-users fa-3x text-muted mb-3"></i>
                                <h5 class="text-muted">No senders found</h5>
                                <p class="text-muted">No senders have been registered yet</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($senders as $sender): ?>
                                <div class="sender-card p-3">
                                    <div class="row align-items-center">
                                        <div class="col-md-2 text-center">
                                            <?php if ($sender['profile_picture']): ?>
                                                <img src="../uploads/profiles/<?php echo $sender['profile_picture']; ?>" alt="Profile" class="profile-picture">
                                            <?php else: ?>
                                                <div class="profile-picture bg-secondary d-flex align-items-center justify-content-center">
                                                    <i class="fas fa-user fa-2x text-white"></i>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="col-md-3">
                                            <h6 class="mb-1"><?php echo htmlspecialchars($sender['name']); ?></h6>
                                            <small class="text-muted"><?php echo htmlspecialchars($sender['email']); ?></small><br>
                                            <small class="text-muted"><?php echo htmlspecialchars($sender['phone']); ?></small>
                                        </div>
                                        <div class="col-md-2">
                                            <span class="badge status-<?php echo $sender['status']; ?>">
                                                <?php echo ucfirst($sender['status']); ?>
                                            </span><br>
                                            <small class="text-muted">
                                                <?php echo $sender['contact_count']; ?> contacts
                                            </small>
                                        </div>
                                        <div class="col-md-2">
                                            <?php if ($sender['plan_name']): ?>
                                                <small class="text-muted"><?php echo $sender['plan_name']; ?></small><br>
                                                <small class="text-muted">
                                                    <?php echo $sender['used_messages']; ?>/<?php echo $sender['message_limit']; ?> messages
                                                </small>
                                            <?php else: ?>
                                                <small class="text-muted">No subscription</small>
                                            <?php endif; ?>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="btn-group btn-group-sm">
                                                <button type="button" class="btn btn-outline-primary" onclick="viewProfile(<?php echo $sender['id']; ?>)">
                                                    <i class="fas fa-eye"></i> View
                                                </button>
                                                <button type="button" class="btn btn-outline-success" onclick="adminLogin(<?php echo $sender['id']; ?>)">
                                                    <i class="fas fa-sign-in-alt"></i> Login
                                                </button>
                                                <button type="button" class="btn btn-outline-info" onclick="downloadData(<?php echo $sender['id']; ?>)">
                                                    <i class="fas fa-download"></i> Data
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- View Profile Modal -->
    <div class="modal fade" id="viewProfileModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Sender Profile Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="profileDetails">
                    <!-- Profile details will be loaded here -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" onclick="editProfile()">Edit Profile</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Profile Modal -->
    <div class="modal fade" id="editProfileModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Sender Profile</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="update_profile">
                        <input type="hidden" name="sender_id" id="editSenderId">
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Bio</label>
                                    <textarea name="bio" class="form-control" rows="3" id="editBio" placeholder="Enter bio..."></textarea>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Website</label>
                                    <input type="url" name="website" class="form-control" id="editWebsite" placeholder="https://example.com">
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Address</label>
                                    <textarea name="address" class="form-control" rows="2" id="editAddress" placeholder="Enter address..."></textarea>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">City</label>
                                    <input type="text" name="city" class="form-control" id="editCity" placeholder="Enter city...">
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label class="form-label">State</label>
                                    <input type="text" name="state" class="form-control" id="editState" placeholder="Enter state...">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label class="form-label">Country</label>
                                    <input type="text" name="country" class="form-control" id="editCountry" placeholder="Enter country...">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label class="form-label">Postal Code</label>
                                    <input type="text" name="postal_code" class="form-control" id="editPostalCode" placeholder="Enter postal code...">
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Timezone</label>
                                    <select name="timezone" class="form-select" id="editTimezone">
                                        <option value="">Select timezone</option>
                                        <option value="Asia/Kolkata">Asia/Kolkata (IST)</option>
                                        <option value="UTC">UTC</option>
                                        <option value="America/New_York">America/New_York (EST)</option>
                                        <option value="Europe/London">Europe/London (GMT)</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Language</label>
                                    <select name="language" class="form-select" id="editLanguage">
                                        <option value="en">English</option>
                                        <option value="hi">Hindi</option>
                                        <option value="gu">Gujarati</option>
                                        <option value="mr">Marathi</option>
                                        <option value="bn">Bengali</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update Profile</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function viewProfile(senderId) {
            // Load profile data and show modal
            fetch(`get_sender_profile.php?id=${senderId}`)
                .then(response => response.json())
                .then(data => {
                    document.getElementById('profileDetails').innerHTML = `
                        <div class="row">
                            <div class="col-md-6">
                                <h6>Basic Information</h6>
                                <p><strong>Name:</strong> ${data.name}</p>
                                <p><strong>Email:</strong> ${data.email}</p>
                                <p><strong>Phone:</strong> ${data.phone}</p>
                                <p><strong>Business:</strong> ${data.business_name || 'N/A'}</p>
                                <p><strong>Status:</strong> <span class="badge status-${data.status}">${data.status}</span></p>
                            </div>
                            <div class="col-md-6">
                                <h6>Profile Details</h6>
                                <p><strong>Bio:</strong> ${data.bio || 'No bio provided'}</p>
                                <p><strong>Website:</strong> ${data.website || 'N/A'}</p>
                                <p><strong>Address:</strong> ${data.address || 'N/A'}</p>
                                <p><strong>City:</strong> ${data.city || 'N/A'}</p>
                                <p><strong>Country:</strong> ${data.country || 'N/A'}</p>
                            </div>
                        </div>
                        <hr>
                        <div class="row">
                            <div class="col-md-6">
                                <h6>Subscription</h6>
                                <p><strong>Plan:</strong> ${data.plan_name || 'No active subscription'}</p>
                                <p><strong>Message Limit:</strong> ${data.message_limit || 'N/A'}</p>
                                <p><strong>Used Messages:</strong> ${data.used_messages || 'N/A'}</p>
                                <p><strong>Expires:</strong> ${data.expires_at || 'N/A'}</p>
                            </div>
                            <div class="col-md-6">
                                <h6>Statistics</h6>
                                <p><strong>Contacts:</strong> ${data.contact_count || 0}</p>
                                <p><strong>Messages Sent:</strong> ${data.message_count || 0}</p>
                                <p><strong>Member Since:</strong> ${data.created_at}</p>
                            </div>
                        </div>
                    `;
                    new bootstrap.Modal(document.getElementById('viewProfileModal')).show();
                });
        }

        function editProfile() {
            // Close view modal and open edit modal
            bootstrap.Modal.getInstance(document.getElementById('viewProfileModal')).hide();
            
            // Load profile data for editing
            const senderId = document.querySelector('#profileDetails').getAttribute('data-sender-id');
            fetch(`get_sender_profile.php?id=${senderId}`)
                .then(response => response.json())
                .then(data => {
                    document.getElementById('editSenderId').value = data.id;
                    document.getElementById('editBio').value = data.bio || '';
                    document.getElementById('editWebsite').value = data.website || '';
                    document.getElementById('editAddress').value = data.address || '';
                    document.getElementById('editCity').value = data.city || '';
                    document.getElementById('editState').value = data.state || '';
                    document.getElementById('editCountry').value = data.country || '';
                    document.getElementById('editPostalCode').value = data.postal_code || '';
                    document.getElementById('editTimezone').value = data.timezone || '';
                    document.getElementById('editLanguage').value = data.language || 'en';
                    
                    new bootstrap.Modal(document.getElementById('editProfileModal')).show();
                });
        }

        function adminLogin(senderId) {
            if (confirm('Are you sure you want to log in as this sender? You will be redirected to the sender dashboard.')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="admin_login">
                    <input type="hidden" name="sender_id" value="${senderId}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        function downloadData(senderId) {
            // Create download links for different formats
            const links = [
                { url: `download_sender_data.php?id=${senderId}&format=pdf`, text: 'Download PDF' },
                { url: `download_sender_data.php?id=${senderId}&format=excel`, text: 'Download Excel' },
                { url: `download_sender_data.php?id=${senderId}&format=csv`, text: 'Download CSV' }
            ];
            
            let message = 'Select download format:\n';
            links.forEach((link, index) => {
                message += `${index + 1}. ${link.text}\n`;
            });
            
            const choice = prompt(message);
            if (choice && choice >= 1 && choice <= links.length) {
                window.open(links[choice - 1].url, '_blank');
            }
        }

        // Show success/error messages
        <?php if (isset($_SESSION['success'])): ?>
            alert('<?php echo $_SESSION['success']; ?>');
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['error'])): ?>
            alert('<?php echo $_SESSION['error']; ?>');
            <?php unset($_SESSION['error']); ?>
        <?php endif; ?>
    </script>
</body>
</html>
