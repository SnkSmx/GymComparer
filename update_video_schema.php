<?php
// update_video_schema.php
require_once 'config.php';

$db = getDB();

try {
    // Check if movement_name column exists
    $stmt = $db->query("PRAGMA table_info(videos)");
    $columns = $stmt->fetchAll();
    $columnNames = array_column($columns, 'name');
    
    if (!in_array('movement_name', $columnNames)) {
        $db->exec("ALTER TABLE videos ADD COLUMN movement_name TEXT");
        echo "<p>✅ Added movement_name column to videos table</p>";
    } else {
        echo "<p>movement_name column already exists</p>";
    }
    
    echo "<p style='color: green;'>Database updated successfully!</p>";
    echo "<p><a href='index.php'>Go to main page</a></p>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
}
?>