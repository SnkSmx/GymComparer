<?php
// fix_columns.php - Add missing columns
require_once 'config.php';

$db = getDB();

echo "<h1>Fixing Database Columns</h1>";

try {
    // Check and add missing columns to users table
    $stmt = $db->query("PRAGMA table_info(users)");
    $columns = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $columns[] = $row['name'];
    }
    
    echo "<h2>Current columns in users table:</h2>";
    echo "<ul>";
    foreach ($columns as $col) {
        echo "<li>$col</li>";
    }
    echo "</ul>";
    
    // Add missing columns
    if (!in_array('is_active', $columns)) {
        $db->exec("ALTER TABLE users ADD COLUMN is_active INTEGER DEFAULT 1");
        echo "<p style='color: green;'>✅ Added is_active column</p>";
    }
    
    if (!in_array('email', $columns)) {
        $db->exec("ALTER TABLE users ADD COLUMN email TEXT");
        echo "<p style='color: green;'>✅ Added email column</p>";
    }
    
    if (!in_array('last_login', $columns)) {
        $db->exec("ALTER TABLE users ADD COLUMN last_login DATETIME");
        echo "<p style='color: green;'>✅ Added last_login column</p>";
    }
    
    // Check and add movement_name to videos table
    $stmt = $db->query("PRAGMA table_info(videos)");
    $video_columns = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $video_columns[] = $row['name'];
    }
    
    if (!in_array('movement_name', $video_columns)) {
        $db->exec("ALTER TABLE videos ADD COLUMN movement_name TEXT");
        echo "<p style='color: green;'>✅ Added movement_name column to videos table</p>";
    }
    
    // Update admin user to ensure is_active is set
    $stmt = $db->prepare("UPDATE users SET is_active = 1 WHERE username = 'admin'");
    $stmt->execute();
    
    echo "<p style='color: green; font-weight: bold;'>✅ Database fixed successfully!</p>";
    echo "<p><a href='login.php'>Go to Login</a></p>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
    echo "<p>Try the nuclear reset option below:</p>";
    echo "<p><a href='nuclear_reset.php'>Nuclear Reset</a></p>";
}
?>