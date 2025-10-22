<?php
require_once '../config/config.php';
requireSender();

$database = new Database();
$conn = $database->getConnection();
$sender_id = $_SESSION['sender_id'];

$message = '';
$error = '';

// Handle actions (export, cleanup, resend)
if (($_GET['action'] ?? '') === 'export_pdf') {
    require_once '../includes/pdf_generator.php';
    $q = $conn->prepare("SELECT id, message_type, content, status, created_at FROM messages WHERE sender_id = :sender_id ORDER BY created_at DESC");
    $q->execute([':sender_id' => $sender_id]);
    $exportMessages = $q->fetchAll();
    foreach ($exportMessages as &$m) { $m['sender_name'] = $_SESSION['user_name']; }
    PDFGenerator::generateMessagesPDF($exportMessages, 'sender_messages_' . date('Y-m-d_H-i-s') . '.pdf');
    exit;
}

if (($_GET['action'] ?? '') === 'cleanup_old_data') {
    $days = (int)($_GET['days'] ?? 30);
    $stmt = $conn->prepare("DELETE FROM messages WHERE sender_id = :sid AND created_at < (NOW() - INTERVAL :days DAY)");
    $stmt->bindValue(':sid', $sender_id, PDO::PARAM_INT);
    $stmt->bindValue(':days', $days, PDO::PARAM_INT);
    $stmt->execute();
    $_SESSION['success'] = "Old messages older than {$days} days deleted.";
    header('Location: messages.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'resend') {
    $original_id = (int)($_POST['message_id'] ?? 0);
    if ($original_id) {
        $q = $conn->prepare("SELECT * FROM messages WHERE id = :id AND sender_id = :sid");
        $q->execute([':id' => $original_id, ':sid' => $sender_id]);
        $orig = $q->fetch();
        if ($orig) {
            $ins = $conn->prepare("INSERT INTO messages (sender_id, message_type, content, caption, file_path, file_name, file_size, recipient_type, recipient_data, scheduled_time, status) VALUES (:sender_id, :message_type, :content, :caption, :file_path, :file_name, :file_size, :recipient_type, :recipient_data, NULL, 'pending')");
            $ins->execute([
                ':sender_id' => $sender_id,
                ':message_type' => $orig['message_type'],
                ':content' => $orig['content'],
                ':caption' => $orig['caption'],
                ':file_path' => $orig['file_path'],
                ':file_name' => $orig['file_name'],
                ':file_size' => $orig['file_size'],
                ':recipient_type' => $orig['recipient_type'],
                ':recipient_data' => $orig['recipient_data'],
            ]);
            $new_message_id = $conn->lastInsertId();

            $r = $conn->prepare("SELECT number_id FROM message_recipients WHERE message_id = :mid");
            $r->execute([':mid' => $original_id]);
            $recipient_ids = $r->fetchAll(PDO::FETCH_COLUMN);
            foreach ($recipient_ids as $rid) {
                $ir = $conn->prepare("INSERT INTO message_recipients (message_id, number_id, status) VALUES (:mid, :nid, 'pending')");
                $ir->execute([':mid' => $new_message_id, ':nid' => $rid]);
            }

            $si = $conn->prepare("SELECT api_token, whatsapp_number FROM senders WHERE id = :sid");
            $si->execute([':sid' => $sender_id]);
            $sender_info = $si->fetch();
            if ($sender_info) {
                require_once '../includes/whatsapp_api.php';
                $whatsapp_api = new WhatsAppAPI($sender_info['api_token'], $sender_info['whatsapp_number'], 'twilio');
                $sent_count = 0; $failed_count = 0;
                foreach ($recipient_ids as $rid) {
                    $cn = $conn->prepare("SELECT phone_number FROM numbers WHERE id = :id");
                    $cn->execute([':id' => $rid]);
                    if ($row = $cn->fetch()) {
                        $result = $whatsapp_api->sendMessage(
                            $row['phone_number'],
                            $orig['content'],
                            $orig['message_type'],
                            $orig['file_name'] ? (BASE_URL . 'uploads/' . $orig['file_name']) : null,
                            $orig['caption']
                        );
                        $status = $result['success'] ? 'sent' : 'failed';
                        $er = $conn->prepare("UPDATE message_recipients SET status = :s, error_message = :e, sent_at = NOW() WHERE message_id = :mid AND number_id = :nid");
                        $er->execute([':s' => $status, ':e' => ($result['success'] ? null : ($result['error'] ?? 'Failed')), ':mid' => $new_message_id, ':nid' => $rid]);
                        if ($result['success']) { $sent_count++; } else { $failed_count++; }
                    }
                }
                $final_status = $failed_count > 0 ? ($sent_count > 0 ? 'partial' : 'failed') : 'sent';
                $um = $conn->prepare("UPDATE messages SET status = :st, sent_count = :sc, failed_count = :fc WHERE id = :id");
                $um->execute([':st' => $final_status, ':sc' => $sent_count, ':fc' => $failed_count, ':id' => $new_message_id]);
            }

            $_SESSION['success'] = 'Message resent successfully';
        } else {
            $_SESSION['error'] = 'Original message not found';
        }
    } else {
        $_SESSION['error'] = 'Invalid message';
    }
    header('Location: messages.php');
    exit;
}

// Get messages with pagination
$page = $_GET['page'] ?? 1;
$limit = 20;
$offset = ($page - 1) * $limit;

$search = $_GET['search'] ?? '';
$status_filter = $_GET['status'] ?? '';
$type_filter = $_GET['type'] ?? '';

$where_conditions = ['sender_id = :sender_id'];
$params = [':sender_id' => $sender_id];

if (!empty($search)) {
    $where_conditions[] = "(content LIKE :search_content OR caption LIKE :search_caption)";
    $params[':search_content'] = "%{$search}%";
    $params[':search_caption'] = "%{$search}%";
}

if (!empty($status_filter)) {
    $where_conditions[] = "status = :status";
    $params[':status'] = $status_filter;
}

if (!empty($type_filter)) {
    $where_conditions[] = "message_type = :type";
    $params[':type'] = $type_filter;
}

$where_clause = 'WHERE ' . implode(' AND ', $where_conditions);

// Get total count
$count_query = "SELECT COUNT(*) as total FROM messages {$where_clause}";
$count_stmt = $conn->prepare($count_query);
foreach ($params as $key => $value) {
    $count_stmt->bindValue($key, $value);
}
$count_stmt->execute();
$total_messages = $count_stmt->fetch()['total'];
$total_pages = ceil($total_messages / $limit);

// Get messages
$query = "SELECT * FROM messages {$where_clause} ORDER BY created_at DESC LIMIT :limit OFFSET :offset";
$stmt = $conn->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$messages = $stmt->fetchAll();

// Get message statistics
$stats_query = "SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as sent,
    SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed,
    SUM(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) as scheduled,
    SUM(sent_count) as total_sent_count,
    SUM(failed_count) as total_failed_count
    FROM messages WHERE sender_id = :sender_id";
$stats_stmt = $conn->prepare($stats_query);
$stats_stmt->bindParam(':sender_id', $sender_id);
$stats_stmt->execute();
$stats = $stats_stmt->fetch();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Messages - <?php echo APP_NAME; ?></title>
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
        .message-card {
            border-left: 4px solid #25D366;
        }
        .message-card.failed {
            border-left-color: #dc3545;
        }
        .message-card.scheduled {
            border-left-color: #ffc107;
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
                            <h4 class="mb-0">Messages</h4>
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
                    
                    <!-- Statistics Cards -->
                    <div class="row mb-4">
                        <div class="col-md-2 mb-3">
                            <div class="card text-center">
                                <div class="card-body">
                                    <h5 class="card-title text-primary"><?php echo $stats['total']; ?></h5>
                                    <small class="text-muted">Total Messages</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-2 mb-3">
                            <div class="card text-center">
                                <div class="card-body">
                                    <h5 class="card-title text-success"><?php echo $stats['sent']; ?></h5>
                                    <small class="text-muted">Sent</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-2 mb-3">
                            <div class="card text-center">
                                <div class="card-body">
                                    <h5 class="card-title text-danger"><?php echo $stats['failed']; ?></h5>
                                    <small class="text-muted">Failed</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-2 mb-3">
                            <div class="card text-center">
                                <div class="card-body">
                                    <h5 class="card-title text-warning"><?php echo $stats['scheduled']; ?></h5>
                                    <small class="text-muted">Scheduled</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-2 mb-3">
                            <div class="card text-center">
                                <div class="card-body">
                                    <h5 class="card-title text-info"><?php echo $stats['total_sent_count']; ?></h5>
                                    <small class="text-muted">Recipients Sent</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-2 mb-3">
                            <div class="card text-center">
                                <div class="card-body">
                                    <h5 class="card-title text-secondary"><?php echo $stats['total_failed_count']; ?></h5>
                                    <small class="text-muted">Recipients Failed</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Filters -->
                    <div class="bg-white p-3 mb-4 rounded shadow-sm">
                        <form method="GET" class="row g-3">
                            <div class="col-md-3">
                                <input type="text" class="form-control" name="search" placeholder="Search messages..." 
                                       value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            <div class="col-md-2">
                                <select class="form-select" name="status">
                                    <option value="">All Status</option>
                                    <option value="sent" <?php echo $status_filter === 'sent' ? 'selected' : ''; ?>>Sent</option>
                                    <option value="failed" <?php echo $status_filter === 'failed' ? 'selected' : ''; ?>>Failed</option>
                                    <option value="scheduled" <?php echo $status_filter === 'scheduled' ? 'selected' : ''; ?>>Scheduled</option>
                                    <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <select class="form-select" name="type">
                                    <option value="">All Types</option>
                                    <option value="text" <?php echo $type_filter === 'text' ? 'selected' : ''; ?>>Text</option>
                                    <option value="image" <?php echo $type_filter === 'image' ? 'selected' : ''; ?>>Image</option>
                                    <option value="video" <?php echo $type_filter === 'video' ? 'selected' : ''; ?>>Video</option>
                                    <option value="audio" <?php echo $type_filter === 'audio' ? 'selected' : ''; ?>>Audio</option>
                                    <option value="document" <?php echo $type_filter === 'document' ? 'selected' : ''; ?>>Document</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-search me-1"></i>
                                    Search
                                </button>
                            </div>
                            <div class="col-md-3 text-end">
                                <a href="messages.php" class="btn btn-outline-secondary">
                                    <i class="fas fa-refresh me-1"></i>
                                    Clear Filters
                                </a>
                                <a href="compose.php" class="btn btn-success">
                                    <i class="fas fa-plus me-1"></i>
                                    New Message
                                </a>
                                <div class="btn-group">
                                    <button type="button" class="btn btn-info dropdown-toggle" data-bs-toggle="dropdown">
                                        <i class="fas fa-file-export me-1"></i> Export
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li><a class="dropdown-item" href="?action=export_pdf"><i class="fas fa-file-pdf me-2"></i>Export PDF</a></li>
                                        <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#cleanupModal"><i class="fas fa-broom me-2"></i>Clean Old Data</a></li>
                                    </ul>
                                </div>
                            </div>
                        </form>
                    </div>
                    
                    <!-- Messages List -->
                    <div class="bg-white rounded shadow-sm">
                        <div class="p-3 border-bottom">
                            <h6 class="mb-0">Messages (<?php echo $total_messages; ?> total)</h6>
                        </div>
                        
                        <?php if (empty($messages)): ?>
                            <div class="p-4 text-center">
                                <i class="fas fa-envelope fa-3x text-muted mb-3"></i>
                                <h5 class="text-muted">No messages found</h5>
                                <p class="text-muted">No messages match your search criteria.</p>
                                <a href="compose.php" class="btn btn-primary">
                                    <i class="fas fa-plus me-1"></i>
                                    Compose Message
                                </a>
                            </div>
                        <?php else: ?>
                            <div class="list-group list-group-flush">
                                <?php foreach ($messages as $message): ?>
                                    <div class="list-group-item">
                                        <div class="message-card p-3">
                                            <div class="d-flex justify-content-between align-items-start">
                                                <div class="flex-grow-1">
                                                    <div class="d-flex align-items-center mb-2">
                                                        <span class="badge bg-<?php 
                                                            echo $message['status'] === 'sent' ? 'success' : 
                                                                ($message['status'] === 'failed' ? 'danger' : 
                                                                ($message['status'] === 'scheduled' ? 'warning' : 'secondary')); 
                                                        ?> me-2">
                                                            <?php echo ucfirst($message['status']); ?>
                                                        </span>
                                                        <span class="badge bg-info me-2">
                                                            <?php echo ucfirst($message['message_type']); ?>
                                                        </span>
                                                        <span class="badge bg-secondary">
                                                            <?php echo ucfirst($message['recipient_type']); ?>
                                                        </span>
                                                    </div>
                                                    
                                                    <h6 class="mb-2">
                                                        <?php echo htmlspecialchars(substr($message['content'], 0, 100)) . (strlen($message['content']) > 100 ? '...' : ''); ?>
                                                    </h6>
                                                    
                                                    <?php if ($message['caption']): ?>
                                                        <p class="text-muted mb-2">
                                                            <strong>Caption:</strong> <?php echo htmlspecialchars($message['caption']); ?>
                                                        </p>
                                                    <?php endif; ?>
                                                    
                                                    <?php if ($message['file_name']): ?>
                                                        <p class="text-muted mb-2">
                                                            <i class="fas fa-paperclip me-1"></i>
                                                            <strong>File:</strong> <?php echo htmlspecialchars($message['file_name']); ?>
                                                            (<?php echo number_format($message['file_size'] / 1024, 1); ?> KB)
                                                        </p>
                                                    <?php endif; ?>
                                                    
                                                    <div class="row text-muted small">
                                                        <div class="col-md-3">
                                                            <i class="fas fa-calendar me-1"></i>
                                                            <?php echo date('M j, Y H:i', strtotime($message['created_at'])); ?>
                                                        </div>
                                                        <div class="col-md-3">
                                                            <i class="fas fa-users me-1"></i>
                                                            Sent: <?php echo $message['sent_count']; ?>
                                                        </div>
                                                        <div class="col-md-3">
                                                            <i class="fas fa-exclamation-triangle me-1"></i>
                                                            Failed: <?php echo $message['failed_count']; ?>
                                                        </div>
                                                        <?php if ($message['scheduled_time']): ?>
                                                            <div class="col-md-3">
                                                                <i class="fas fa-clock me-1"></i>
                                                                Scheduled: <?php echo date('M j, H:i', strtotime($message['scheduled_time'])); ?>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                                
                                                <div class="dropdown">
                                                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                                        <i class="fas fa-ellipsis-v"></i>
                                                    </button>
                                                    <ul class="dropdown-menu">
                                                        <li>
                                                            <a class="dropdown-item" href="#" onclick="viewMessageDetails(<?php echo $message['id']; ?>)">
                                                                <i class="fas fa-eye me-2"></i>View Details
                                                            </a>
                                                        </li>
                                                        <?php if ($message['status'] === 'scheduled'): ?>
                                                            <li>
                                                                <a class="dropdown-item" href="#" onclick="cancelScheduledMessage(<?php echo $message['id']; ?>)">
                                                                    <i class="fas fa-times me-2"></i>Cancel
                                                                </a>
                                                            </li>
                                                        <?php endif; ?>
                                                        <li><hr class="dropdown-divider"></li>
                                                        <li>
                                                            <form method="POST" onsubmit="return confirm('Resend this message to original recipients?')">
                                                                <input type="hidden" name="action" value="resend">
                                                                <input type="hidden" name="message_id" value="<?php echo $message['id']; ?>">
                                                                <button type="submit" class="dropdown-item">
                                                                    <i class="fas fa-redo me-2"></i>Resend
                                                                </button>
                                                            </form>
                                                        </li>
                                                        <li>
                                                            <a class="dropdown-item" href="compose.php?reply=<?php echo $message['id']; ?>">
                                                                <i class="fas fa-reply me-2"></i>Reply
                                                            </a>
                                                        </li>
                                                    </ul>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            
                            <!-- Pagination -->
                            <?php if ($total_pages > 1): ?>
                                <div class="p-3 border-top">
                                    <nav aria-label="Messages pagination">
                                        <ul class="pagination pagination-sm justify-content-center mb-0">
                                            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                                <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                                    <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status_filter); ?>&type=<?php echo urlencode($type_filter); ?>">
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
    
    <!-- Cleanup Modal -->
    <div class="modal fade" id="cleanupModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-broom me-2"></i>Clean Old Data</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label">Delete messages older than (days)</label>
                    <input type="number" class="form-control" id="cleanupDays" value="30" min="7" max="365">
                    <small class="text-muted">Logs remain intact. Only message records are deleted.</small>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" onclick="confirmCleanup()">
                        <i class="fas fa-trash me-1"></i>Confirm Delete
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Message Details Modal -->
    <div class="modal fade" id="messageDetailsModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Message Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="messageDetailsContent">
                    <!-- Content will be loaded here -->
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function viewMessageDetails(messageId) {
            // This would typically make an AJAX call to get message details
            // For now, we'll show a placeholder
            document.getElementById('messageDetailsContent').innerHTML = `
                <div class="text-center">
                    <i class="fas fa-spinner fa-spin fa-2x mb-3"></i>
                    <p>Loading message details...</p>
                </div>
            `;
            
            const modal = new bootstrap.Modal(document.getElementById('messageDetailsModal'));
            modal.show();
            
            // Simulate loading
            setTimeout(() => {
                document.getElementById('messageDetailsContent').innerHTML = `
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        Message details feature will be implemented in the next version.
                    </div>
                `;
            }, 1000);
        }
        
        function cancelScheduledMessage(messageId) {
            if (confirm('Are you sure you want to cancel this scheduled message?')) {
                // This would typically make an AJAX call to cancel the message
                alert('Scheduled message cancellation feature will be implemented in the next version.');
            }
        }

        function confirmCleanup() {
            const days = document.getElementById('cleanupDays').value;
            if (confirm('Delete messages older than ' + days + ' days? Logs are preserved.')) {
                window.location.href = 'messages.php?action=cleanup_old_data&days=' + encodeURIComponent(days);
            }
        }
    </script>
</body>
</html>
