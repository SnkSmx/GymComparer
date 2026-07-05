<?php
// manage_users.php - Complete User Management System with Student Management
require_once 'config.php';
requireLogin();

// Check if user is admin
$user = getCurrentUser();
if ($user['role'] !== 'admin') {
    header('Location: index.php');
    exit;
}

$db = getDB();
$message = '';
$error = '';

// Handle user creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
// Handle user creation
if ($action === 'create_user') {
    $username = sanitizeInput($_POST['username']);
    $password = $_POST['password'];
    $full_name = sanitizeInput($_POST['full_name']);
    $role = sanitizeInput($_POST['role']);
    $email = sanitizeInput($_POST['email']);
    
    // Validate
    $errors = [];
    if (strlen($username) < 3) $errors[] = 'Username must be at least 3 characters';
    if (strlen($password) < 6) $errors[] = 'Password must be at least 6 characters';
    if (empty($full_name)) $errors[] = 'Full name is required';
    if (!in_array($role, ['admin', 'coach', 'student'])) $errors[] = 'Invalid role';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email';
    
    // Check if username exists
    $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE username = :username");
    $stmt->bindValue(':username', $username);
    $stmt->execute();
    if ($stmt->fetchColumn() > 0) {
        $errors[] = 'Username already exists';
    }
    
    if (empty($errors)) {
        try {
            // Start transaction
            $db->beginTransaction();
            
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $db->prepare("INSERT INTO users (username, password, full_name, role, email) 
                                  VALUES (:username, :password, :full_name, :role, :email)");
            $stmt->bindValue(':username', $username);
            $stmt->bindValue(':password', $hashed_password);
            $stmt->bindValue(':full_name', $full_name);
            $stmt->bindValue(':role', $role);
            $stmt->bindValue(':email', $email);
            $stmt->execute();
            
            // Get the new user ID
            $user_id = $db->lastInsertId();
            
            // If role is student, automatically create a student record
            if ($role === 'student') {
                $stmt = $db->prepare("INSERT INTO students (user_id, student_name, student_id) 
                                      VALUES (:user_id, :student_name, :student_id)");
                $stmt->bindValue(':user_id', $user_id, PDO::PARAM_INT);
                $stmt->bindValue(':student_name', $full_name, PDO::PARAM_STR);
                $stmt->bindValue(':student_id', 'STU' . str_pad($user_id, 4, '0', STR_PAD_LEFT), PDO::PARAM_STR);
                $stmt->execute();
            }
            
            // Commit transaction
            $db->commit();
            
            $message = '<div class="alert alert-success">✅ User created successfully! Password: <strong>' . $password . '</strong>';
            if ($role === 'student') {
                $message .= '<br>📚 Student record created for: <strong>' . htmlspecialchars($full_name) . '</strong>';
            }
            $message .= '</div>';
        } catch (Exception $e) {
            $db->rollBack();
            $error = '<div class="alert alert-danger">❌ Error creating user: ' . $e->getMessage() . '</div>';
        }
    } else {
        $error = '<div class="alert alert-danger">❌ ' . implode('<br>', $errors) . '</div>';
    }
}
    
    // Handle user update
    elseif ($action === 'update_user') {
        $user_id = intval($_POST['user_id']);
        $full_name = sanitizeInput($_POST['full_name']);
        $role = sanitizeInput($_POST['role']);
        $email = sanitizeInput($_POST['email']);
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        
        $stmt = $db->prepare("UPDATE users SET full_name = :full_name, role = :role, email = :email, is_active = :is_active WHERE id = :id");
        $stmt->bindValue(':full_name', $full_name);
        $stmt->bindValue(':role', $role);
        $stmt->bindValue(':email', $email);
        $stmt->bindValue(':is_active', $is_active);
        $stmt->bindValue(':id', $user_id);
        $stmt->execute();
        
        $message = '<div class="alert alert-success">✅ User updated successfully!</div>';
    }
    
    // Handle password reset
    elseif ($action === 'reset_password') {
        $user_id = intval($_POST['user_id']);
        $new_password = $_POST['new_password'];
        
        if (strlen($new_password) < 6) {
            $error = '<div class="alert alert-danger">Password must be at least 6 characters</div>';
        } else {
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $db->prepare("UPDATE users SET password = :password WHERE id = :id");
            $stmt->bindValue(':password', $hashed_password);
            $stmt->bindValue(':id', $user_id);
            $stmt->execute();
            
            $message = '<div class="alert alert-success">✅ Password reset successfully! New password: <strong>' . $new_password . '</strong></div>';
        }
    }
    
    // ============================================
    // FIXED: Handle user deletion with cascade
    // ============================================
    elseif ($action === 'delete_user') {
        $user_id = intval($_POST['user_id']);
        
        // Don't allow deleting yourself
        if ($user_id == $_SESSION['user_id']) {
            $error = '<div class="alert alert-danger">❌ You cannot delete your own account!</div>';
        } else {
            try {
                // Start transaction
                $db->beginTransaction();
                
                // 1. Delete session feedback for sessions owned by this user
                $stmt = $db->prepare("DELETE FROM session_feedback WHERE session_id IN (SELECT id FROM comparison_sessions WHERE user_id = :user_id)");
                $stmt->bindValue(':user_id', $user_id, PDO::PARAM_INT);
                $stmt->execute();
                
                // 2. Delete comparison sessions owned by this user
                $stmt = $db->prepare("DELETE FROM comparison_sessions WHERE user_id = :user_id");
                $stmt->bindValue(':user_id', $user_id, PDO::PARAM_INT);
                $stmt->execute();
                
                // 3. Delete annotations for videos uploaded by this user
                $stmt = $db->prepare("DELETE FROM annotations WHERE video_id IN (SELECT id FROM videos WHERE uploaded_by = :user_id)");
                $stmt->bindValue(':user_id', $user_id, PDO::PARAM_INT);
                $stmt->execute();
                
                // 4. Delete videos uploaded by this user
                $stmt = $db->prepare("DELETE FROM videos WHERE uploaded_by = :user_id");
                $stmt->bindValue(':user_id', $user_id, PDO::PARAM_INT);
                $stmt->execute();
                
                // 5. Delete students assigned to this user
                $stmt = $db->prepare("DELETE FROM students WHERE user_id = :user_id");
                $stmt->bindValue(':user_id', $user_id, PDO::PARAM_INT);
                $stmt->execute();
                
                // 6. Finally, delete the user
                $stmt = $db->prepare("DELETE FROM users WHERE id = :id");
                $stmt->bindValue(':id', $user_id, PDO::PARAM_INT);
                $stmt->execute();
                
                // Commit transaction
                $db->commit();
                
                $message = '<div class="alert alert-success">✅ User and all associated data deleted successfully!</div>';
            } catch (Exception $e) {
                // Rollback on error
                $db->rollBack();
                $error = '<div class="alert alert-danger">❌ Error deleting user: ' . $e->getMessage() . '</div>';
            }
        }
    }
    
    // Handle student deletion
    elseif ($action === 'delete_student') {
        $student_id = intval($_POST['student_id']);
        
        try {
            // Start transaction
            $db->beginTransaction();
            
            // 1. Update videos to remove student reference
            $stmt = $db->prepare("UPDATE videos SET student_id = NULL WHERE student_id = :student_id");
            $stmt->bindValue(':student_id', $student_id, PDO::PARAM_INT);
            $stmt->execute();
            
            // 2. Delete the student
            $stmt = $db->prepare("DELETE FROM students WHERE id = :id");
            $stmt->bindValue(':id', $student_id, PDO::PARAM_INT);
            $stmt->execute();
            
            // Commit transaction
            $db->commit();
            
            $message = '<div class="alert alert-success">✅ Student deleted successfully!</div>';
        } catch (Exception $e) {
            // Rollback on error
            $db->rollBack();
            $error = '<div class="alert alert-danger">❌ Error deleting student: ' . $e->getMessage() . '</div>';
        }
    }
    
    // Handle student creation
    elseif ($action === 'create_student') {
        $student_name = sanitizeInput($_POST['student_name']);
        $student_id_num = sanitizeInput($_POST['student_id_num'] ?? '');
        $user_id = intval($_POST['user_id'] ?? $_SESSION['user_id']);
        
        // Check if student already exists for this user
        $stmt = $db->prepare("SELECT COUNT(*) FROM students WHERE student_name = :name AND user_id = :user_id");
        $stmt->bindValue(':name', $student_name, PDO::PARAM_STR);
        $stmt->bindValue(':user_id', $user_id, PDO::PARAM_INT);
        $stmt->execute();
        $exists = $stmt->fetchColumn();
        
        if ($exists > 0) {
            $error = '<div class="alert alert-danger">❌ Student with this name already exists for this user.</div>';
        } else {
            $stmt = $db->prepare("INSERT INTO students (user_id, student_name, student_id) VALUES (:user_id, :student_name, :student_id)");
            $stmt->bindValue(':user_id', $user_id, PDO::PARAM_INT);
            $stmt->bindValue(':student_name', $student_name, PDO::PARAM_STR);
            $stmt->bindValue(':student_id', $student_id_num, PDO::PARAM_STR);
            $stmt->execute();
            $message = '<div class="alert alert-success">✅ Student <strong>' . htmlspecialchars($student_name) . '</strong> added successfully!</div>';
        }
    }
}

// Get all users
$users = [];
$stmt = $db->query("SELECT * FROM users ORDER BY created_at DESC");
while ($row = $stmt->fetch()) {
    $users[] = $row;
}

// Get all students
$all_students = [];
$stmt = $db->query("SELECT s.*, u.full_name as assigned_to 
                    FROM students s 
                    LEFT JOIN users u ON s.user_id = u.id 
                    ORDER BY s.student_name");
while ($row = $stmt->fetch()) {
    $all_students[] = $row;
}

// Get user counts
$stmt = $db->query("SELECT role, COUNT(*) as count FROM users GROUP BY role");
$role_counts = $stmt->fetchAll();

// Get student counts by user
$student_counts = [];
$stmt = $db->query("SELECT user_id, COUNT(*) as count FROM students GROUP BY user_id");
while ($row = $stmt->fetch()) {
    $student_counts[$row['user_id']] = $row['count'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        /* Same styles as before */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f0f2f5; padding: 20px; }
        .container { max-width: 1400px; margin: 0 auto; }
        .header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 20px 30px; border-radius: 12px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; }
        .header h1 { font-size: 26px; }
        .header h1 i { margin-right: 10px; }
        .btn { padding: 8px 18px; border: none; border-radius: 8px; font-size: 13px; font-weight: 600; cursor: pointer; transition: all 0.3s ease; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; }
        .btn-primary { background: white; color: #667eea; }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 5px 15px rgba(0,0,0,0.2); }
        .btn-success { background: #10b981; color: white; }
        .btn-success:hover { background: #059669; }
        .btn-danger { background: #ef4444; color: white; }
        .btn-danger:hover { background: #dc2626; }
        .btn-warning { background: #f59e0b; color: white; }
        .btn-warning:hover { background: #d97706; }
        .btn-info { background: #3b82f6; color: white; }
        .btn-info:hover { background: #2563eb; }
        .btn-sm { padding: 4px 10px; font-size: 11px; }
        .alert { padding: 15px 20px; border-radius: 8px; margin-bottom: 20px; }
        .alert-success { background: #d1fae5; color: #065f46; border-left: 4px solid #10b981; }
        .alert-danger { background: #fecaca; color: #991b1b; border-left: 4px solid #ef4444; }
        .card { background: white; border-radius: 12px; padding: 20px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); margin-bottom: 20px; }
        .card h2 { margin-bottom: 20px; display: flex; align-items: center; gap: 10px; }
        .card h2 i { color: #667eea; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 5px; }
        .form-group input, .form-group select { width: 100%; padding: 10px; border: 2px solid #d1d5db; border-radius: 6px; font-size: 14px; }
        .form-group input:focus, .form-group select:focus { outline: none; border-color: #667eea; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .table-container { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #f3f4f6; padding: 12px; text-align: left; font-weight: 600; }
        td { padding: 12px; border-bottom: 1px solid #e5e7eb; }
        tr:hover { background: #f9fafb; }
        .badge { padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: 600; }
        .badge-admin { background: #ef4444; color: white; }
        .badge-coach { background: #f59e0b; color: white; }
        .badge-student { background: #10b981; color: white; }
        .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 15px; margin-bottom: 20px; }
        .stat-box { background: white; padding: 15px; border-radius: 8px; text-align: center; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .stat-box .number { font-size: 28px; font-weight: bold; color: #667eea; }
        .stat-box .label { color: #6b7280; font-size: 14px; }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; justify-content: center; align-items: center; }
        .modal.active { display: flex; }
        .modal-content { background: white; padding: 30px; border-radius: 12px; max-width: 500px; width: 90%; max-height: 90vh; overflow-y: auto; }
        .modal-actions { display: flex; gap: 10px; justify-content: flex-end; margin-top: 20px; }
        .tabs { display: flex; gap: 5px; margin-bottom: 20px; border-bottom: 2px solid #e5e7eb; flex-wrap: wrap; }
        .tab { padding: 10px 20px; cursor: pointer; border: none; background: none; font-weight: 600; color: #6b7280; transition: all 0.3s; border-bottom: 3px solid transparent; }
        .tab.active { color: #667eea; border-bottom-color: #667eea; }
        .tab:hover { color: #667eea; }
        .tab-content { display: none; }
        .tab-content.active { display: block; }
        .empty-state { text-align: center; padding: 40px; color: #6b7280; }
        .empty-state i { font-size: 48px; display: block; margin-bottom: 10px; }
        @media (max-width: 768px) { .form-row { grid-template-columns: 1fr; } .header { flex-direction: column; text-align: center; } }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-users-cog"></i> User Management</h1>
            <div>
                <a href="index.php" class="btn btn-primary">
                    <i class="fas fa-arrow-left"></i> Back to App
                </a>
                <a href="logout.php" class="btn btn-primary">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </div>
        
        <?php echo $message; ?>
        <?php echo $error; ?>
        
        <!-- Stats -->
        <div class="stats">
            <div class="stat-box">
                <div class="number"><?php echo count($users); ?></div>
                <div class="label">Total Users</div>
            </div>
            <?php foreach ($role_counts as $role): ?>
                <div class="stat-box">
                    <div class="number"><?php echo $role['count']; ?></div>
                    <div class="label"><?php echo ucfirst($role['role']); ?>s</div>
                </div>
            <?php endforeach; ?>
            <div class="stat-box">
                <div class="number"><?php echo count($all_students); ?></div>
                <div class="label">Total Students</div>
            </div>
        </div>
        
        <!-- Tabs -->
        <div class="tabs">
            <button class="tab active" onclick="switchTab('users')"><i class="fas fa-users"></i> Users</button>
            <button class="tab" onclick="switchTab('students')"><i class="fas fa-user-graduate"></i> Students</button>
        </div>
        
        <!-- Users Tab -->
        <div id="tab-users" class="tab-content active">
            <!-- Create User Form -->
            <div class="card">
                <h2><i class="fas fa-user-plus"></i> Create New User</h2>
                <form method="POST">
                    <input type="hidden" name="action" value="create_user">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Username *</label>
                            <input type="text" name="username" required minlength="3" placeholder="e.g., sekhra">
                        </div>
                        <div class="form-group">
                            <label>Password *</label>
                            <input type="text" name="password" required minlength="6" placeholder="Min 6 characters">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Full Name *</label>
                            <input type="text" name="full_name" required placeholder="e.g., Mohammed Sekhra">
                        </div>
                        <div class="form-group">
                            <label>Email *</label>
                            <input type="email" name="email" required placeholder="e.g., med@gmail.com">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Role *</label>
                        <select name="role" required>
                            <option value="">Select Role</option>
                            <option value="admin">Administrator</option>
                            <option value="coach">Coach</option>
                            <option value="student">Student</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-check"></i> Create User
                    </button>
                </form>
            </div>
            
            <!-- User List -->
            <div class="card">
                <h2><i class="fas fa-list"></i> User List</h2>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Username</th>
                                <th>Full Name</th>
                                <th>Role</th>
                                <th>Email</th>
                                <th>Students</th>
                                <th>Status</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $user_item): ?>
                                <tr>
                                    <td><?php echo $user_item['id']; ?></td>
                                    <td><strong><?php echo htmlspecialchars($user_item['username']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($user_item['full_name']); ?></td>
                                    <td>
                                        <span class="badge badge-<?php echo $user_item['role']; ?>">
                                            <?php echo ucfirst($user_item['role']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($user_item['email']); ?></td>
                                    <td><?php echo $student_counts[$user_item['id']] ?? 0; ?></td>
                                    <td>
                                        <?php if ($user_item['is_active']): ?>
                                            <span style="color: #10b981;">✅ Active</span>
                                        <?php else: ?>
                                            <span style="color: #ef4444;">❌ Inactive</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo date('Y-m-d', strtotime($user_item['created_at'])); ?></td>
                                    <td>
                                        <button class="btn btn-warning btn-sm" onclick="editUser(<?php echo $user_item['id']; ?>)">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button class="btn btn-info btn-sm" onclick="resetPassword(<?php echo $user_item['id']; ?>)">
                                            <i class="fas fa-key"></i>
                                        </button>
                                        <?php if ($user_item['id'] != $_SESSION['user_id']): ?>
                                            <button class="btn btn-danger btn-sm" onclick="deleteUser(<?php echo $user_item['id']; ?>)">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        
        <!-- Students Tab -->
        <div id="tab-students" class="tab-content">
            <!-- Add Student Form -->
            <div class="card">
                <h2><i class="fas fa-user-plus"></i> Add New Student</h2>
                <form method="POST">
                    <input type="hidden" name="action" value="create_student">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Student Name *</label>
                            <input type="text" name="student_name" required placeholder="e.g., Mohammed">
                        </div>
                        <div class="form-group">
                            <label>Student ID</label>
                            <input type="text" name="student_id_num" placeholder="e.g., RC00001">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Assign to User</label>
                        <select name="user_id">
                            <?php
                            $users_stmt = $db->query("SELECT id, full_name, username, role FROM users ORDER BY full_name");
                            while ($u = $users_stmt->fetch(PDO::FETCH_ASSOC)) {
                                $selected = ($u['id'] == $_SESSION['user_id']) ? 'selected' : '';
                                echo '<option value="' . $u['id'] . '" ' . $selected . '>' . 
                                     htmlspecialchars($u['full_name']) . ' (' . htmlspecialchars($u['username']) . ' - ' . ucfirst($u['role']) . ')</option>';
                            }
                            ?>
                        </select>
                        <small style="color: #6b7280; display: block; margin-top: 5px;">
                            <i class="fas fa-info-circle"></i> Assign this student to a specific user (coach or admin)
                        </small>
                    </div>
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-check"></i> Add Student
                    </button>
                </form>
            </div>
            
            <!-- Student List -->
            <div class="card">
                <h2><i class="fas fa-list"></i> Student List</h2>
                <?php if (count($all_students) > 0): ?>
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Student Name</th>
                                    <th>Student ID</th>
                                    <th>Assigned To</th>
                                    <th>Created</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($all_students as $student): ?>
                                    <tr>
                                        <td><?php echo $student['id']; ?></td>
                                        <td><strong><?php echo htmlspecialchars($student['student_name']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($student['student_id'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($student['assigned_to']); ?></td>
                                        <td><?php echo date('Y-m-d', strtotime($student['created_at'])); ?></td>
                                        <td>
                                            <button class="btn btn-danger btn-sm" onclick="deleteStudent(<?php echo $student['id']; ?>)">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-user-graduate"></i>
                        <p>No students added yet. Add your first student above!</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- Edit User Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <h2><i class="fas fa-edit"></i> Edit User</h2>
            <form method="POST">
                <input type="hidden" name="action" value="update_user">
                <input type="hidden" name="user_id" id="edit-user-id">
                <div class="form-group">
                    <label>Full Name</label>
                    <input type="text" name="full_name" id="edit-full-name" required>
                </div>
                <div class="form-group">
                    <label>Email</label>
                    <input type="email" name="email" id="edit-email" required>
                </div>
                <div class="form-group">
                    <label>Role</label>
                    <select name="role" id="edit-role" required>
                        <option value="admin">Administrator</option>
                        <option value="coach">Coach</option>
                        <option value="student">Student</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>
                        <input type="checkbox" name="is_active" id="edit-active" value="1">
                        Active Account
                    </label>
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn" onclick="closeModal('editModal')">Cancel</button>
                    <button type="submit" class="btn btn-success"><i class="fas fa-check"></i> Update</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Reset Password Modal -->
    <div id="resetModal" class="modal">
        <div class="modal-content">
            <h2><i class="fas fa-key"></i> Reset Password</h2>
            <form method="POST">
                <input type="hidden" name="action" value="reset_password">
                <input type="hidden" name="user_id" id="reset-user-id">
                <div class="form-group">
                    <label>New Password</label>
                    <input type="text" name="new_password" required minlength="6" placeholder="Enter new password">
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn" onclick="closeModal('resetModal')">Cancel</button>
                    <button type="submit" class="btn btn-warning"><i class="fas fa-key"></i> Reset Password</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Delete User Modal -->
    <div id="deleteModal" class="modal">
        <div class="modal-content">
            <h2><i class="fas fa-exclamation-triangle" style="color: #ef4444;"></i> Delete User</h2>
            <p>Are you sure you want to delete this user? This action cannot be undone.</p>
            <form method="POST">
                <input type="hidden" name="action" value="delete_user">
                <input type="hidden" name="user_id" id="delete-user-id">
                <div class="modal-actions">
                    <button type="button" class="btn" onclick="closeModal('deleteModal')">Cancel</button>
                    <button type="submit" class="btn btn-danger"><i class="fas fa-trash"></i> Delete</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Delete Student Modal -->
    <div id="deleteStudentModal" class="modal">
        <div class="modal-content">
            <h2><i class="fas fa-exclamation-triangle" style="color: #ef4444;"></i> Delete Student</h2>
            <p>Are you sure you want to delete this student? This will also remove them from all videos.</p>
            <form method="POST" id="deleteStudentForm">
                <input type="hidden" name="action" value="delete_student">
                <input type="hidden" name="student_id" id="delete-student-id">
                <div class="modal-actions">
                    <button type="button" class="btn" onclick="closeModal('deleteStudentModal')">Cancel</button>
                    <button type="submit" class="btn btn-danger"><i class="fas fa-trash"></i> Delete</button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        function editUser(id) {
            const rows = document.querySelectorAll('#tab-users tbody tr');
            for (let row of rows) {
                const firstCell = row.querySelector('td');
                if (firstCell && firstCell.textContent.trim() == id) {
                    const cells = row.querySelectorAll('td');
                    document.getElementById('edit-user-id').value = id;
                    document.getElementById('edit-full-name').value = cells[2].textContent.trim();
                    document.getElementById('edit-email').value = cells[4].textContent.trim();
                    
                    const roleText = cells[3].textContent.trim().toLowerCase();
                    document.getElementById('edit-role').value = roleText;
                    
                    const isActive = cells[6].textContent.includes('Active');
                    document.getElementById('edit-active').checked = isActive;
                    
                    openModal('editModal');
                    break;
                }
            }
        }
        
        function resetPassword(id) {
            document.getElementById('reset-user-id').value = id;
            openModal('resetModal');
        }
        
        function deleteUser(id) {
            if (confirm('Are you sure you want to delete this user? This will also delete all their videos, students, and sessions.')) {
                document.getElementById('delete-user-id').value = id;
                openModal('deleteModal');
            }
        }
        
        function deleteStudent(id) {
            if (confirm('Are you sure you want to delete this student?')) {
                document.getElementById('delete-student-id').value = id;
                openModal('deleteStudentModal');
            }
        }
        
        function openModal(id) {
            document.getElementById(id).classList.add('active');
        }
        
        function closeModal(id) {
            document.getElementById(id).classList.remove('active');
        }
        
        function switchTab(tab) {
            document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
            document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
            
            document.querySelector(`.tab[onclick="switchTab('${tab}')"]`).classList.add('active');
            document.getElementById(`tab-${tab}`).classList.add('active');
        }
        
        document.querySelectorAll('.modal').forEach(modal => {
            modal.addEventListener('click', function(e) {
                if (e.target === this) {
                    this.classList.remove('active');
                }
            });
        });
    </script>
    
    <!-- Footer -->
    <?php displayFooter(); ?>
    
</body>
</html>