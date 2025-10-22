<?php
require_once '../config/config.php';
requireAdmin();

$database = new Database();
$conn = $database->getConnection();

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'remove_limits') {
    try {
        // Check if message_limit column exists in subscriptions table
        $stmt = $conn->prepare("SHOW COLUMNS FROM subscriptions LIKE 'message_limit'");
        $stmt->execute();
        
        if ($stmt->rowCount() > 0) {
            $sql = "ALTER TABLE subscriptions DROP COLUMN message_limit";
            $conn->exec($sql);
            $message .= "✅ message_limit column removed successfully<br>";
        } else {
            $message .= "ℹ️ message_limit column does not exist<br>";
        }
        
        // Check if daily_limit column exists in subscriptions table
        $stmt = $conn->prepare("SHOW COLUMNS FROM subscriptions LIKE 'daily_limit'");
        $stmt->execute();
        
        if ($stmt->rowCount() > 0) {
            $sql = "ALTER TABLE subscriptions DROP COLUMN daily_limit";
            $conn->exec($sql);
            $message .= "✅ daily_limit column removed successfully<br>";
        } else {
            $message .= "ℹ️ daily_limit column does not exist<br>";
        }
        
        $message .= "<br>🎉 Subscription-based limit columns removal completed successfully!<br>";
        $message .= "All message limits are now managed through the senders table.";
        
        logActivity('Database Cleanup', 'Removed subscription-based message limit columns', $_SESSION['admin_id']);
        
    } catch (Exception $e) {
        $error = "Error: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Remove Subscription Limits - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header">
                        <h4 class="mb-0">
                            <i class="fas fa-database me-2"></i>
                            Remove Subscription-Based Message Limits
                        </h4>
                    </div>
                    <div class="card-body">
                        <?php if ($message): ?>
                            <div class="alert alert-success">
                                <i class="fas fa-check-circle me-2"></i>
                                <?php echo $message; ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($error): ?>
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                <?php echo $error; ?>
                            </div>
                        <?php endif; ?>
                        
                        <div class="alert alert-info">
                            <h5><i class="fas fa-info-circle me-2"></i>What this does:</h5>
                            <ul class="mb-0">
                                <li>Removes <code>message_limit</code> and <code>daily_limit</code> columns from the subscriptions table</li>
                                <li>Eliminates confusion between admin-assigned and subscription-based limits</li>
                                <li>All message limits are now managed through the senders table</li>
                                <li>Admin has full control over sender message limits</li>
                            </ul>
                        </div>
                        
                        <div class="alert alert-warning">
                            <h5><i class="fas fa-exclamation-triangle me-2"></i>Important:</h5>
                            <p class="mb-0">This action cannot be undone. Make sure you understand the implications before proceeding.</p>
                        </div>
                        
                        <form method="POST">
                            <input type="hidden" name="action" value="remove_limits">
                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-danger" onclick="return confirm('Are you sure you want to remove the subscription-based message limit columns? This action cannot be undone.')">
                                    <i class="fas fa-trash me-2"></i>
                                    Remove Subscription Limit Columns
                                </button>
                                <a href="dashboard.php" class="btn btn-secondary">
                                    <i class="fas fa-arrow-left me-2"></i>
                                    Back to Dashboard
                                </a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
