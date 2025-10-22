<?php
/**
 * Reports & Analytics Page
 * Comprehensive reporting and analytics for the admin panel
 */

require_once '../config/config.php';
requirePermission('view_reports'); // Only admins with view_reports permission can access

$database = new Database();
$conn = $database->getConnection();

// Set page variables
$page_title = 'Reports & Analytics';
$page_description = 'Comprehensive reporting and analytics dashboard';
$show_export_buttons = true;
$export_actions = [
    'export_reports_pdf' => 'Export PDF',
    'export_reports_excel' => 'Export Excel'
];

// Get date range filters
$start_date = $_GET['start_date'] ?? date('Y-m-01'); // First day of current month
$end_date = $_GET['end_date'] ?? date('Y-m-t'); // Last day of current month

// Get statistics
$stats = [];

// Total messages sent in date range
$query = "SELECT COUNT(*) as total FROM messages WHERE DATE(created_at) BETWEEN :start_date AND :end_date AND status = 'sent'";
$stmt = $conn->prepare($query);
$stmt->bindParam(':start_date', $start_date);
$stmt->bindParam(':end_date', $end_date);
$stmt->execute();
$stats['total_messages'] = $stmt->fetch()['total'];

// Failed messages in date range
$query = "SELECT COUNT(*) as total FROM messages WHERE DATE(created_at) BETWEEN :start_date AND :end_date AND status = 'failed'";
$stmt = $conn->prepare($query);
$stmt->bindParam(':start_date', $start_date);
$stmt->bindParam(':end_date', $end_date);
$stmt->execute();
$stats['failed_messages'] = $stmt->fetch()['total'];

// Active senders
$query = "SELECT COUNT(*) as total FROM senders WHERE active_status = 'active'";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['active_senders'] = $stmt->fetch()['total'];

// Total contacts
$query = "SELECT COUNT(*) as total FROM numbers";
$stmt = $conn->prepare($query);
$stmt->execute();
$stats['total_contacts'] = $stmt->fetch()['total'];

// Messages by type
$query = "SELECT message_type, COUNT(*) as count FROM messages 
          WHERE DATE(created_at) BETWEEN :start_date AND :end_date AND status = 'sent'
          GROUP BY message_type";
$stmt = $conn->prepare($query);
$stmt->bindParam(':start_date', $start_date);
$stmt->bindParam(':end_date', $end_date);
$stmt->execute();
$messages_by_type = $stmt->fetchAll();

// Top senders by message count
$query = "SELECT s.name, s.business_name, COUNT(m.id) as message_count 
          FROM senders s 
          LEFT JOIN messages m ON s.id = m.sender_id 
          WHERE DATE(m.created_at) BETWEEN :start_date AND :end_date AND m.status = 'sent'
          GROUP BY s.id 
          ORDER BY message_count DESC 
          LIMIT 10";
$stmt = $conn->prepare($query);
$stmt->bindParam(':start_date', $start_date);
$stmt->bindParam(':end_date', $end_date);
$stmt->execute();
$top_senders = $stmt->fetchAll();

// Daily message trends
$query = "SELECT DATE(created_at) as date, COUNT(*) as count 
          FROM messages 
          WHERE DATE(created_at) BETWEEN :start_date AND :end_date AND status = 'sent'
          GROUP BY DATE(created_at) 
          ORDER BY date";
$stmt = $conn->prepare($query);
$stmt->bindParam(':start_date', $start_date);
$stmt->bindParam(':end_date', $end_date);
$stmt->execute();
$daily_trends = $stmt->fetchAll();

// Handle export actions
if (isset($_GET['action'])) {
    $action = $_GET['action'];
    
    if ($action === 'export_reports_pdf') {
        require_once '../includes/pdf_generator.php';
        PDFGenerator::generateReportsPDF($stats, $messages_by_type, $top_senders, $daily_trends, $start_date, $end_date);
        exit;
    }
    
    if ($action === 'export_reports_excel') {
        require_once '../includes/excel_generator.php';
        ExcelGenerator::generateReportsExcel($stats, $messages_by_type, $top_senders, $daily_trends, $start_date, $end_date);
        exit;
    }
}

// Include the template
include 'template.php';
?>

<!-- Page Content -->
<div class="page-content">
    <!-- Date Range Filter -->
    <div class="card mb-4">
        <div class="card-header">
            <h5 class="mb-0">
                <i class="fas fa-calendar me-2"></i>
                Date Range Filter
            </h5>
        </div>
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Start Date</label>
                    <input type="date" class="form-control" name="start_date" value="<?php echo $start_date; ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">End Date</label>
                    <input type="date" class="form-control" name="end_date" value="<?php echo $end_date; ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">&nbsp;</label>
                    <button type="submit" class="btn btn-primary d-block">
                        <i class="fas fa-filter me-1"></i>
                        Apply Filter
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="stat-card p-3">
                <div class="d-flex align-items-center">
                    <div class="stat-icon bg-primary me-3">
                        <i class="fas fa-envelope"></i>
                    </div>
                    <div>
                        <h3 class="mb-0"><?php echo number_format($stats['total_messages']); ?></h3>
                        <p class="text-muted mb-0">Messages Sent</p>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card p-3">
                <div class="d-flex align-items-center">
                    <div class="stat-icon bg-danger me-3">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                    <div>
                        <h3 class="mb-0"><?php echo number_format($stats['failed_messages']); ?></h3>
                        <p class="text-muted mb-0">Failed Messages</p>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card p-3">
                <div class="d-flex align-items-center">
                    <div class="stat-icon bg-success me-3">
                        <i class="fas fa-users"></i>
                    </div>
                    <div>
                        <h3 class="mb-0"><?php echo number_format($stats['active_senders']); ?></h3>
                        <p class="text-muted mb-0">Active Senders</p>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card p-3">
                <div class="d-flex align-items-center">
                    <div class="stat-icon bg-info me-3">
                        <i class="fas fa-address-book"></i>
                    </div>
                    <div>
                        <h3 class="mb-0"><?php echo number_format($stats['total_contacts']); ?></h3>
                        <p class="text-muted mb-0">Total Contacts</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Charts Row -->
    <div class="row mb-4">
        <!-- Messages by Type -->
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">
                        <i class="fas fa-chart-pie me-2"></i>
                        Messages by Type
                    </h5>
                </div>
                <div class="card-body">
                    <canvas id="messagesByTypeChart" width="400" height="200"></canvas>
                </div>
            </div>
        </div>
        
        <!-- Daily Trends -->
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">
                        <i class="fas fa-chart-line me-2"></i>
                        Daily Message Trends
                    </h5>
                </div>
                <div class="card-body">
                    <canvas id="dailyTrendsChart" width="400" height="200"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Top Senders Table -->
    <div class="card">
        <div class="card-header">
            <h5 class="mb-0">
                <i class="fas fa-trophy me-2"></i>
                Top Senders by Message Count
            </h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Rank</th>
                            <th>Sender Name</th>
                            <th>Business</th>
                            <th>Messages Sent</th>
                            <th>Percentage</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $total_messages = $stats['total_messages'];
                        foreach ($top_senders as $index => $sender): 
                            $percentage = $total_messages > 0 ? round(($sender['message_count'] / $total_messages) * 100, 1) : 0;
                        ?>
                            <tr>
                                <td>
                                    <span class="badge bg-<?php echo $index < 3 ? 'warning' : 'secondary'; ?>">
                                        #<?php echo $index + 1; ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($sender['name']); ?></td>
                                <td><?php echo htmlspecialchars($sender['business_name']); ?></td>
                                <td><?php echo number_format($sender['message_count']); ?></td>
                                <td>
                                    <div class="progress" style="height: 20px;">
                                        <div class="progress-bar" style="width: <?php echo $percentage; ?>%">
                                            <?php echo $percentage; ?>%
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
// Messages by Type Chart
const messagesByTypeCtx = document.getElementById('messagesByTypeChart').getContext('2d');
const messagesByTypeChart = new Chart(messagesByTypeCtx, {
    type: 'doughnut',
    data: {
        labels: <?php echo json_encode(array_column($messages_by_type, 'message_type')); ?>,
        datasets: [{
            data: <?php echo json_encode(array_column($messages_by_type, 'count')); ?>,
            backgroundColor: [
                '#25D366',
                '#128C7E',
                '#34B7F1',
                '#FF6B6B',
                '#4ECDC4',
                '#45B7D1'
            ]
        }]
    },
    options: {
        responsive: true,
        plugins: {
            legend: {
                position: 'bottom'
            }
        }
    }
});

// Daily Trends Chart
const dailyTrendsCtx = document.getElementById('dailyTrendsChart').getContext('2d');
const dailyTrendsChart = new Chart(dailyTrendsCtx, {
    type: 'line',
    data: {
        labels: <?php echo json_encode(array_column($daily_trends, 'date')); ?>,
        datasets: [{
            label: 'Messages Sent',
            data: <?php echo json_encode(array_column($daily_trends, 'count')); ?>,
            borderColor: '#25D366',
            backgroundColor: 'rgba(37, 211, 102, 0.1)',
            tension: 0.4
        }]
    },
    options: {
        responsive: true,
        plugins: {
            legend: {
                display: false
            }
        },
        scales: {
            y: {
                beginAtZero: true
            }
        }
    }
});
</script>

