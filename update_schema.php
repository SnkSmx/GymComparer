<?php
// update_schema.php - Update database with new user management features
require_once 'config.php';

$db = getDB();

echo "<h1>Updating Database Schema</h1>";

try {
    // Check if users table needs updating
    $stmt = $db->query("PRAGMA table_info(users)");
    $columns = $stmt->fetchAll();
    $columnNames = array_column($columns, 'name');
    
    // Add email column if it doesn't exist
    if (!in_array('email', $columnNames)) {
        $db->exec("ALTER TABLE users ADD COLUMN email TEXT");
        echo "<p>✅ Added email column to users table</p>";
    }
    
    // Add is_active column if it doesn't exist
    if (!in_array('is_active', $columnNames)) {
        $db->exec("ALTER TABLE users ADD COLUMN is_active INTEGER DEFAULT 1");
        echo "<p>✅ Added is_active column to users table</p>";
    }
    
    // Add last_login column if it doesn't exist
    if (!in_array('last_login', $columnNames)) {
        $db->exec("ALTER TABLE users ADD COLUMN last_login DATETIME");
        echo "<p>✅ Added last_login column to users table</p>";
    }
    
    echo "<h2 style='color: green;'>✅ Database updated successfully!</h2>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
}

// Show current users
echo "<h2>Current Users</h2>";
$stmt = $db->query("SELECT id, username, full_name, role, email, is_active, created_at FROM users");
$users = $stmt->fetchAll();

if ($users) {
    echo "<table border='1' cellpadding='8'>";
    echo "<tr><th>ID</th><th>Username</th><th>Full Name</th><th>Role</th><th>Email</th><th>Active</th><th>Created</th></tr>";
    foreach ($users as $user) {
        echo "<tr>";
        echo "<td>" . $user['id'] . "</td>";
        echo "<td>" . $user['username'] . "</td>";
        echo "<td>" . $user['full_name'] . "</td>";
        echo "<td>" . $user['role'] . "</td>";
        echo "<td>" . $user['email'] . "</td>";
        echo "<td>" . ($user['is_active'] ? '✅' : '❌') . "</td>";
        echo "<td>" . $user['created_at'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>No users found.</p>";
}

echo "<p><a href='manage_users.php'>Go to User Management</a></p>";
?>