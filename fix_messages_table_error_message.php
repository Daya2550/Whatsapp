<?php
require_once __DIR__ . '/config/config.php';

try {
    $database = new Database();
    $conn = $database->getConnection();

    // Check if messages table exists
    $stmt = $conn->prepare("SHOW TABLES LIKE 'messages'");
    $stmt->execute();
    $tableExists = $stmt->fetch();

    if (!$tableExists) {
        echo "❌ Table 'messages' does not exist.\n";
        exit(1);
    }

    // Check if error_message column exists
    $stmt = $conn->prepare("SHOW COLUMNS FROM messages LIKE 'error_message'");
    $stmt->execute();
    $columnExists = $stmt->fetch();

    if ($columnExists) {
        echo "ℹ️ Column 'error_message' already exists in 'messages'. Nothing to do.\n";
    } else {
        // Add the column as TEXT, nullable
        $sql = "ALTER TABLE messages ADD COLUMN error_message TEXT NULL AFTER status";
        $conn->exec($sql);
        echo "✅ Added 'error_message' column to 'messages' table.\n";
    }

    echo "\nDone.\n";
} catch (PDOException $e) {
    echo "❌ Database Error: " . $e->getMessage() . "\n";
    exit(1);
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
    exit(1);
}
?>


