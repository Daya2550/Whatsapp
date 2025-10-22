<?php
/**
 * Database Migration Runner
 * Run this script to apply the new database schema for enhanced scheduling
 */

require_once 'config/config.php';

try {
    $database = new Database();
    $conn = $database->getConnection();
    
    echo "Starting database migrations...\n";
    
    // Read and execute the migration file
    $migration_file = 'database/migrations/add_daily_slots_table.sql';
    
    if (!file_exists($migration_file)) {
        throw new Exception("Migration file not found: $migration_file");
    }
    
    $sql = file_get_contents($migration_file);
    
    // Split SQL into individual statements
    $statements = array_filter(array_map('trim', explode(';', $sql)));
    
    $success_count = 0;
    $error_count = 0;
    
    foreach ($statements as $statement) {
        if (empty($statement) || strpos($statement, '--') === 0) {
            continue; // Skip empty statements and comments
        }
        
        try {
            $conn->exec($statement);
            $success_count++;
            echo "✓ Executed: " . substr($statement, 0, 50) . "...\n";
        } catch (Exception $e) {
            $error_count++;
            echo "✗ Error executing: " . substr($statement, 0, 50) . "...\n";
            echo "  Error: " . $e->getMessage() . "\n";
        }
    }
    
    echo "\nMigration completed!\n";
    echo "Successful statements: $success_count\n";
    echo "Failed statements: $error_count\n";
    
    if ($error_count === 0) {
        echo "\n✅ All migrations applied successfully!\n";
        echo "\nNew features available:\n";
        echo "- Daily time slot management (9:00, 13:00, 18:00, 20:00)\n";
        echo "- Forced sending capabilities\n";
        echo "- Duplicate sending prevention\n";
        echo "- Enhanced schedule editing\n";
        echo "- Special date time slot management\n";
    } else {
        echo "\n⚠️  Some migrations failed. Please check the errors above.\n";
    }
    
} catch (Exception $e) {
    echo "Fatal error: " . $e->getMessage() . "\n";
    exit(1);
}
?>
