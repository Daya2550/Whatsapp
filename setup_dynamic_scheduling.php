<?php
/**
 * Setup Script for Dynamic Scheduling System
 * WhatsApp Marketing Platform
 */

require_once 'config/config.php';

echo "<h2>Dynamic Scheduling System Setup</h2>\n";
echo "<p>This script will set up the enhanced scheduling system for your WhatsApp Marketing Platform.</p>\n";

try {
    $database = new Database();
    $conn = $database->getConnection();
    
    if (!$conn) {
        throw new Exception("Database connection failed");
    }
    
    echo "<h3>Step 1: Reading Database Schema Updates</h3>\n";
    
    $schema_file = 'database_schema_updates.sql';
    if (!file_exists($schema_file)) {
        throw new Exception("Schema file not found: $schema_file");
    }
    
    $sql_content = file_get_contents($schema_file);
    if (!$sql_content) {
        throw new Exception("Failed to read schema file");
    }
    
    echo "<p>✓ Schema file loaded successfully</p>\n";
    
    echo "<h3>Step 2: Executing Database Updates</h3>\n";
    
    // Split SQL into individual statements
    $statements = array_filter(array_map('trim', explode(';', $sql_content)));
    
    $success_count = 0;
    $error_count = 0;
    
    foreach ($statements as $statement) {
        if (empty($statement) || strpos($statement, '--') === 0) {
            continue;
        }
        
        try {
            $conn->exec($statement);
            $success_count++;
            
            // Extract table name for logging
            if (preg_match('/CREATE TABLE\s+(\w+)/i', $statement, $matches)) {
                echo "<p>✓ Created table: {$matches[1]}</p>\n";
            } elseif (preg_match('/ALTER TABLE\s+(\w+)/i', $statement, $matches)) {
                echo "<p>✓ Altered table: {$matches[1]}</p>\n";
            } elseif (preg_match('/CREATE INDEX\s+(\w+)/i', $statement, $matches)) {
                echo "<p>✓ Created index: {$matches[1]}</p>\n";
            } elseif (preg_match('/CREATE PROCEDURE\s+(\w+)/i', $statement, $matches)) {
                echo "<p>✓ Created procedure: {$matches[1]}</p>\n";
            } elseif (preg_match('/CREATE VIEW\s+(\w+)/i', $statement, $matches)) {
                echo "<p>✓ Created view: {$matches[1]}</p>\n";
            } elseif (preg_match('/INSERT INTO\s+(\w+)/i', $statement, $matches)) {
                echo "<p>✓ Inserted data into: {$matches[1]}</p>\n";
            }
            
        } catch (PDOException $e) {
            $error_count++;
            echo "<p style='color: red;'>✗ Error executing statement: " . htmlspecialchars($e->getMessage()) . "</p>\n";
            echo "<p style='color: gray; font-size: 12px;'>Statement: " . htmlspecialchars(substr($statement, 0, 100)) . "...</p>\n";
        }
    }
    
    echo "<h3>Step 3: Verification</h3>\n";
    
    // Check if new tables exist
    $new_tables = [
        'schedule_templates',
        'active_schedules', 
        'schedule_runs',
        'special_dates',
        'schedule_recipients'
    ];
    
    $existing_tables = [];
    foreach ($new_tables as $table) {
        try {
            $stmt = $conn->query("SHOW TABLES LIKE '$table'");
            if ($stmt->rowCount() > 0) {
                $existing_tables[] = $table;
                echo "<p>✓ Table exists: $table</p>\n";
            } else {
                echo "<p style='color: red;'>✗ Table missing: $table</p>\n";
            }
        } catch (PDOException $e) {
            echo "<p style='color: red;'>✗ Error checking table $table: " . htmlspecialchars($e->getMessage()) . "</p>\n";
        }
    }
    
    // Check if new columns exist in messages table
    $new_columns = [
        'schedule_id',
        'schedule_run_id', 
        'is_recurring',
        'personalization_data'
    ];
    
    try {
        $stmt = $conn->query("DESCRIBE messages");
        $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        foreach ($new_columns as $column) {
            if (in_array($column, $columns)) {
                echo "<p>✓ Column exists in messages table: $column</p>\n";
            } else {
                echo "<p style='color: red;'>✗ Column missing in messages table: $column</p>\n";
            }
        }
    } catch (PDOException $e) {
        echo "<p style='color: red;'>✗ Error checking messages table columns: " . htmlspecialchars($e->getMessage()) . "</p>\n";
    }
    
    echo "<h3>Step 4: Setup Summary</h3>\n";
    echo "<p><strong>SQL Statements Executed:</strong> $success_count successful, $error_count failed</p>\n";
    echo "<p><strong>New Tables Created:</strong> " . count($existing_tables) . " out of " . count($new_tables) . "</p>\n";
    
    if ($error_count === 0 && count($existing_tables) === count($new_tables)) {
        echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 15px; border-radius: 5px; margin: 20px 0;'>";
        echo "<h4 style='color: #155724; margin-top: 0;'>✓ Setup Completed Successfully!</h4>";
        echo "<p>The dynamic scheduling system has been installed successfully. You can now:</p>";
        echo "<ul>";
        echo "<li>Create schedule templates with various recurrence patterns</li>";
        echo "<li>Set up active schedules from templates</li>";
        echo "<li>Manage special dates (birthdays, anniversaries, festivals)</li>";
        echo "<li>Dynamically add/remove recipients from schedules</li>";
        echo "<li>Update schedule configurations in real-time</li>";
        echo "</ul>";
        echo "<p><strong>Next Steps:</strong></p>";
        echo "<ol>";
        echo "<li>Access the new 'Dynamic Schedule' section in your sender panel</li>";
        echo "<li>Create your first schedule template</li>";
        echo "<li>Set up special dates for automated birthday/anniversary messages</li>";
        echo "<li>Configure your cron job to run the dynamic scheduler</li>";
        echo "</ol>";
        echo "</div>";
        
        // Set up cron job recommendation
        echo "<div style='background: #fff3cd; border: 1px solid #ffeaa7; color: #856404; padding: 15px; border-radius: 5px; margin: 20px 0;'>";
        echo "<h4 style='color: #856404; margin-top: 0;'>📅 Cron Job Setup</h4>";
        echo "<p>To enable automatic processing of scheduled messages, add this to your crontab:</p>";
        echo "<code style='background: #f8f9fa; padding: 5px; border-radius: 3px; display: block; margin: 10px 0;'>";
        echo "*/5 * * * * /usr/bin/php " . realpath('cron/dynamic_scheduler.php') . " >/dev/null 2>&1";
        echo "</code>";
        echo "<p><small>This will run the dynamic scheduler every 5 minutes to process scheduled messages.</small></p>";
        echo "</div>";
        
    } else {
        echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 5px; margin: 20px 0;'>";
        echo "<h4 style='color: #721c24; margin-top: 0;'>⚠ Setup Completed with Issues</h4>";
        echo "<p>Some components may not have been installed correctly. Please check the errors above and run the setup again if needed.</p>";
        echo "</div>";
    }
    
} catch (Exception $e) {
    echo "<div style='background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 5px; margin: 20px 0;'>";
    echo "<h4 style='color: #721c24; margin-top: 0;'>❌ Setup Failed</h4>";
    echo "<p>Error: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<p>Please check your database configuration and try again.</p>";
    echo "</div>";
}

echo "<hr>";
echo "<p><small>Setup completed at: " . date('Y-m-d H:i:s') . "</small></p>";
?>

<style>
body {
    font-family: Arial, sans-serif;
    max-width: 800px;
    margin: 0 auto;
    padding: 20px;
    line-height: 1.6;
}
h2, h3, h4 {
    color: #333;
}
code {
    font-family: 'Courier New', monospace;
}
</style>
