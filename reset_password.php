<?php
// reset_password.php - Run this to reset admin password
require_once 'config.php';

echo "<h1>Password Reset Tool</h1>";

try {
    $db = getDB();
    
    // Check if admin exists
    $stmt = $db->prepare("SELECT * FROM users WHERE username = 'admin'");
    $stmt->execute();
    $user = $stmt->fetch();
    
    if ($user) {
        // Update password
        $newPassword = 'admin123';
        $hashed = password_hash($newPassword, PASSWORD_DEFAULT);
        
        $stmt = $db->prepare("UPDATE users SET password = :password WHERE username = 'admin'");
        $stmt->bindValue(':password', $hashed);
        $stmt->execute();
        
        echo "<div style='color: green; padding: 20px; border: 2px solid green; margin: 20px 0;'>";
        echo "<h2>✓ Password Reset Successful!</h2>";
        echo "<p><strong>Username:</strong> admin</p>";
        echo "<p><strong>Password:</strong> admin123</p>";
        echo "<p><a href='login.php' style='display: inline-block; padding: 10px 20px; background: #667eea; color: white; text-decoration: none; border-radius: 5px;'>Go to Login</a></p>";
        echo "</div>";
    } else {
        // Create admin user
        $newPassword = 'admin123';
        $hashed = password_hash($newPassword, PASSWORD_DEFAULT);
        
        $stmt = $db->prepare("INSERT INTO users (username, password, full_name, role) 
                              VALUES ('admin', :password, 'Administrator', 'admin')");
        $stmt->bindValue(':password', $hashed);
        $stmt->execute();
        
        echo "<div style='color: green; padding: 20px; border: 2px solid green; margin: 20px 0;'>";
        echo "<h2>✓ Admin User Created!</h2>";
        echo "<p><strong>Username:</strong> admin</p>";
        echo "<p><strong>Password:</strong> admin123</p>";
        echo "<p><a href='login.php' style='display: inline-block; padding: 10px 20px; background: #667eea; color: white; text-decoration: none; border-radius: 5px;'>Go to Login</a></p>";
        echo "</div>";
    }
    
    // Show all users
    echo "<h3>All Users in Database:</h3>";
    $stmt = $db->query("SELECT id, username, full_name, role, created_at FROM users");
    $users = $stmt->fetchAll();
    
    if ($users) {
        echo "<table border='1' cellpadding='8' style='border-collapse: collapse;'>";
        echo "<tr><th>ID</th><th>Username</th><th>Full Name</th><th>Role</th><th>Created</th></tr>";
        foreach ($users as $u) {
            echo "<tr>";
            echo "<td>" . $u['id'] . "</td>";
            echo "<td>" . $u['username'] . "</td>";
            echo "<td>" . $u['full_name'] . "</td>";
            echo "<td>" . $u['role'] . "</td>";
            echo "<td>" . $u['created_at'] . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<p>No users found in database.</p>";
    }
    
} catch (Exception $e) {
    echo "<div style='color: red; padding: 20px; border: 2px solid red; margin: 20px 0;'>";
    echo "<h2>Error:</h2>";
    echo "<p>" . $e->getMessage() . "</p>";
    echo "</div>";
}
?>