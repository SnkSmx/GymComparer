<?php
// index.php - Updated with role-based access and proper video naming
require_once 'config.php';
requireLogin();

$db = getDB();
$user = getCurrentUser();
$message = '';

// Handle video upload
// Handle video upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['video'])) {
    $file = $_FILES['video'];
    $student_id = intval($_POST['student_id'] ?? 0);
    $movement_name = sanitizeInput($_POST['movement_name'] ?? '');
    $description = sanitizeInput($_POST['description'] ?? '');
    $error = '';
    
    // Validate file
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = 'Upload failed with error code: ' . $file['error'];
    } elseif ($file['size'] > MAX_FILE_SIZE) {
        $error = 'File too large. Maximum size is ' . (MAX_FILE_SIZE / 1024 / 1024) . 'MB';
    } else {
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $mime = mime_content_type($file['tmp_name']);
        
        // Check if it's a video file
        $is_video = false;
        if (in_array($ext, ALLOWED_EXTENSIONS) || strpos($mime, 'video/') === 0) {
            $is_video = true;
        }
        
        if (!$is_video) {
            $error = 'Invalid file type. Please upload a video file.';
        }
    }
    
    if (empty($error)) {
        // Get student info based on user role
        $studentName = 'REFERENCE';
        
        // If user is a student, force their student ID
// If user is a student, force their student ID
if ($user['role'] === 'student') {
    // Get the student's ID from their account
    $stmt = $db->prepare("SELECT id, student_name FROM students WHERE user_id = :user_id LIMIT 1");
    $stmt->bindValue(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
    $stmt->execute();
    $student = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($student) {
        $student_id = $student['id'];
        $studentName = $student['student_name'];
    } else {
        // If no student record exists, create one automatically
        $stmt = $db->prepare("INSERT INTO students (user_id, student_name, student_id) 
                              VALUES (:user_id, :student_name, :student_id)");
        $stmt->bindValue(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
        $stmt->bindValue(':student_name', $user['full_name'], PDO::PARAM_STR);
        $stmt->bindValue(':student_id', 'STU' . str_pad($_SESSION['user_id'], 4, '0', STR_PAD_LEFT), PDO::PARAM_STR);
        $stmt->execute();
        
        // Get the new student ID
        $student_id = $db->lastInsertId();
        $studentName = $user['full_name'];
        
        // Set a message to inform the user
        $message = '<div class="alert alert-info">📚 Student record created automatically for: <strong>' . htmlspecialchars($studentName) . '</strong></div>';
    }
} else {
            // Admin/Coach - get selected student
            if ($student_id > 0) {
                $stmt = $db->prepare("SELECT student_name FROM students WHERE id = :id");
                $stmt->bindValue(':id', $student_id, PDO::PARAM_INT);
                $stmt->execute();
                $student = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($student) {
                    $studentName = $student['student_name'];
                }
            }
        }
        
        // Generate filename with student name and movement
        $filename = generateVideoFilename($studentName, $movement_name);
        $destination = UPLOAD_DIR . $filename;
        
        if (move_uploaded_file($file['tmp_name'], $destination)) {
            // Get video duration
            $duration = getVideoDuration($destination);
            
            // Generate thumbnail
            $thumbnailName = pathinfo($filename, PATHINFO_FILENAME) . '.jpg';
            $thumbnailPath = THUMBNAIL_DIR . $thumbnailName;
            generateThumbnail($destination, $thumbnailPath);
            
            // Save to database
            $stmt = $db->prepare("INSERT INTO videos 
                (filename, original_name, student_id, uploaded_by, file_size, file_type, description, duration, thumbnail, movement_name) 
                VALUES (:filename, :original_name, :student_id, :uploaded_by, :file_size, :file_type, :description, :duration, :thumbnail, :movement_name)");
            
            $stmt->bindValue(':filename', $filename);
            $stmt->bindValue(':original_name', $file['name']);
            $stmt->bindValue(':student_id', $student_id > 0 ? $student_id : null);
            $stmt->bindValue(':uploaded_by', $_SESSION['user_id']);
            $stmt->bindValue(':file_size', $file['size']);
            $stmt->bindValue(':file_type', $mime);
            $stmt->bindValue(':description', $description);
            $stmt->bindValue(':duration', $duration);
            $stmt->bindValue(':thumbnail', $thumbnailName);
            $stmt->bindValue(':movement_name', $movement_name);
            $stmt->execute();
            
            $message = '<div class="alert alert-success">✅ Video uploaded successfully!<br>Filename: ' . htmlspecialchars($filename) . '</div>';
        } else {
            $message = '<div class="alert alert-danger">❌ Failed to move uploaded file.</div>';
        }
    } else {
        $message = '<div class="alert alert-danger">❌ ' . $error . '</div>';
    }
}

// Handle video deletion
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    $stmt = $db->prepare("SELECT filename, thumbnail FROM videos WHERE id = :id");
    $stmt->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt->execute();
    $video = $stmt->fetch();
    
    if ($video) {
        // Delete video file
        $filepath = UPLOAD_DIR . $video['filename'];
        if (file_exists($filepath)) {
            unlink($filepath);
        }
        // Delete thumbnail
        if ($video['thumbnail']) {
            $thumbpath = THUMBNAIL_DIR . $video['thumbnail'];
            if (file_exists($thumbpath)) {
                unlink($thumbpath);
            }
        }
        // Delete from database
        $stmt = $db->prepare("DELETE FROM videos WHERE id = :id");
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();
        $message = '<div class="alert alert-success">✅ Video deleted successfully!</div>';
    }
}

// Handle annotation creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_annotation'])) {
    $video_id = intval($_POST['video_id']);
    $timestamp = floatval($_POST['timestamp']);
    $annotation_type = sanitizeInput($_POST['annotation_type']);
    $comment = sanitizeInput($_POST['comment']);
    $color = sanitizeInput($_POST['color']);
    
    $stmt = $db->prepare("INSERT INTO annotations (video_id, user_id, timestamp, annotation_type, comment, color) 
                          VALUES (:video_id, :user_id, :timestamp, :annotation_type, :comment, :color)");
    $stmt->bindValue(':video_id', $video_id, PDO::PARAM_INT);
    $stmt->bindValue(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
    $stmt->bindValue(':timestamp', $timestamp);
    $stmt->bindValue(':annotation_type', $annotation_type);
    $stmt->bindValue(':comment', $comment);
    $stmt->bindValue(':color', $color);
    $stmt->execute();
    
    $message = '<div class="alert alert-success">✅ Annotation added successfully!</div>';
}

// Handle comparison session save
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_session'])) {
    $left_video_id = intval($_POST['left_video_id']);
    $right_video_id = intval($_POST['right_video_id']);
    $session_name = sanitizeInput($_POST['session_name']);
    
    $stmt = $db->prepare("INSERT INTO comparison_sessions (user_id, left_video_id, right_video_id, session_name) 
                          VALUES (:user_id, :left_video_id, :right_video_id, :session_name)");
    $stmt->bindValue(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
    $stmt->bindValue(':left_video_id', $left_video_id, PDO::PARAM_INT);
    $stmt->bindValue(':right_video_id', $right_video_id, PDO::PARAM_INT);
    $stmt->bindValue(':session_name', $session_name);
    $stmt->execute();
    
    $message = '<div class="alert alert-success">✅ Comparison session saved successfully!</div>';
}

// Handle session feedback
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_feedback'])) {
    $session_id = intval($_POST['session_id']);
    $feedback_text = sanitizeInput($_POST['feedback_text']);
    $timestamp = floatval($_POST['timestamp'] ?? 0);
    
    $stmt = $db->prepare("INSERT INTO session_feedback (session_id, user_id, feedback_text, timestamp) 
                          VALUES (:session_id, :user_id, :feedback_text, :timestamp)");
    $stmt->bindValue(':session_id', $session_id, PDO::PARAM_INT);
    $stmt->bindValue(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
    $stmt->bindValue(':feedback_text', $feedback_text);
    $stmt->bindValue(':timestamp', $timestamp);
    $stmt->execute();
    
    $message = '<div class="alert alert-success">✅ Feedback added successfully!</div>';
}

// Handle student creation - ONLY for Admin and Coach
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_student'])) {
    // Check if user is admin or coach
    if ($user['role'] !== 'admin' && $user['role'] !== 'coach') {
        $message = '<div class="alert alert-danger">❌ You do not have permission to add students.</div>';
    } else {
        $student_name = sanitizeInput($_POST['student_name']);
        $student_id = sanitizeInput($_POST['student_id_num']);
        
        $stmt = $db->prepare("INSERT INTO students (user_id, student_name, student_id) VALUES (:user_id, :student_name, :student_id)");
        $stmt->bindValue(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
        $stmt->bindValue(':student_name', $student_name);
        $stmt->bindValue(':student_id', $student_id);
        $stmt->execute();
        
        $message = '<div class="alert alert-success">✅ Student added successfully!</div>';
    }
}

// Handle session deletion
if (isset($_GET['delete_session'])) {
    $session_id = intval($_GET['delete_session']);
    
    // Check if user is admin or coach
    if ($user['role'] === 'admin' || $user['role'] === 'coach') {
        // Admins and coaches can delete any session
        $session_check = true;
    } else {
        // Students can only delete their own sessions
        $stmt = $db->prepare("SELECT user_id FROM comparison_sessions WHERE id = :id");
        $stmt->bindValue(':id', $session_id, PDO::PARAM_INT);
        $stmt->execute();
        $session = $stmt->fetch();
        $session_check = ($session && $session['user_id'] == $_SESSION['user_id']);
    }
    
    if ($session_check) {
        try {
            // Delete feedback first
            $stmt = $db->prepare("DELETE FROM session_feedback WHERE session_id = :session_id");
            $stmt->bindValue(':session_id', $session_id, PDO::PARAM_INT);
            $stmt->execute();
            
            // Delete the session
            $stmt = $db->prepare("DELETE FROM comparison_sessions WHERE id = :id");
            $stmt->bindValue(':id', $session_id, PDO::PARAM_INT);
            $stmt->execute();
            
            $message = '<div class="alert alert-success">✅ Session deleted successfully!</div>';
        } catch (Exception $e) {
            $message = '<div class="alert alert-danger">❌ Error deleting session: ' . $e->getMessage() . '</div>';
        }
    } else {
        $message = '<div class="alert alert-danger">❌ You do not have permission to delete this session.</div>';
    }
}

// Get data
$videos = [];
$stmt = $db->query("SELECT v.*, s.student_name, u.full_name as uploader_name 
                    FROM videos v 
                    LEFT JOIN students s ON v.student_id = s.id 
                    LEFT JOIN users u ON v.uploaded_by = u.id 
                    ORDER BY v.upload_date DESC");
while ($row = $stmt->fetch()) {
    $videos[] = $row;
}

// Get ALL students (for admin/coach to select from)
$students = [];
if ($user['role'] === 'admin' || $user['role'] === 'coach') {
    // Get all students from all users (for admin/coach to select)
    $stmt = $db->query("SELECT * FROM students ORDER BY student_name");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $students[] = $row;
    }
}

// Get student info for current user (for students to auto-fill)
$student_info = null;
if ($user['role'] === 'student') {
    $stmt = $db->prepare("SELECT * FROM students WHERE user_id = :user_id LIMIT 1");
    $stmt->bindValue(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
    $stmt->execute();
    $student_info = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Get selected videos - DEFAULT: No videos selected
$left_video = isset($_GET['left']) ? intval($_GET['left']) : 0;
$right_video = isset($_GET['right']) ? intval($_GET['right']) : 0;

$left_video_data = null;
$right_video_data = null;
foreach ($videos as $v) {
    if ($v['id'] == $left_video) $left_video_data = $v;
    if ($v['id'] == $right_video) $right_video_data = $v;
}

// Get annotations for selected videos
function getAnnotations($video_id) {
    if (!$video_id) return [];
    $db = getDB();
    $stmt = $db->prepare("SELECT a.*, u.full_name as user_name FROM annotations a 
                          LEFT JOIN users u ON a.user_id = u.id 
                          WHERE a.video_id = :video_id ORDER BY a.timestamp");
    $stmt->bindValue(':video_id', $video_id, PDO::PARAM_INT);
    $stmt->execute();
    $annotations = [];
    while ($row = $stmt->fetch()) {
        $annotations[] = $row;
    }
    return $annotations;
}

$left_annotations = $left_video_data ? getAnnotations($left_video) : [];
$right_annotations = $right_video_data ? getAnnotations($right_video) : [];

// Get saved sessions - Visible to all admins and coaches
$sessions = [];
if ($user['role'] === 'admin' || $user['role'] === 'coach') {
    // Admins and coaches see ALL sessions from all users
    $stmt = $db->prepare("SELECT cs.*, 
                          v1.original_name as left_name, 
                          v2.original_name as right_name,
                          u.full_name as created_by
                          FROM comparison_sessions cs 
                          LEFT JOIN videos v1 ON cs.left_video_id = v1.id 
                          LEFT JOIN videos v2 ON cs.right_video_id = v2.id 
                          LEFT JOIN users u ON cs.user_id = u.id
                          ORDER BY cs.created_at DESC");
    $stmt->execute();
    while ($row = $stmt->fetch()) {
        $sessions[] = $row;
    }
} else {
    // Students only see their own sessions
    $stmt = $db->prepare("SELECT cs.*, 
                          v1.original_name as left_name, 
                          v2.original_name as right_name 
                          FROM comparison_sessions cs 
                          LEFT JOIN videos v1 ON cs.left_video_id = v1.id 
                          LEFT JOIN videos v2 ON cs.right_video_id = v2.id 
                          WHERE cs.user_id = :user_id 
                          ORDER BY cs.created_at DESC");
    $stmt->bindValue(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
    $stmt->execute();
    while ($row = $stmt->fetch()) {
        $sessions[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gymnastics Video Comparison Tool</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f0f2f5; color: #333; padding: 20px; }
        .container { max-width: 1600px; margin: 0 auto; }
        .top-header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 20px 30px; border-radius: 12px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; }
        .top-header h1 { font-size: 26px; }
        .top-header h1 i { margin-right: 10px; }
        .user-info { display: flex; align-items: center; gap: 15px; flex-wrap: wrap; }
        .user-info .badge { background: rgba(255,255,255,0.2); padding: 5px 12px; border-radius: 20px; font-size: 12px; }
        .btn { padding: 8px 18px; border: none; border-radius: 8px; font-size: 13px; font-weight: 600; cursor: pointer; transition: all 0.3s ease; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; }
        .btn-primary { background: white; color: #667eea; }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 5px 15px rgba(0,0,0,0.2); }
        .btn-success { background: #10b981; color: white; }
        .btn-success:hover { background: #059669; transform: translateY(-2px); }
        .btn-danger { background: #ef4444; color: white; }
        .btn-danger:hover { background: #dc2626; }
        .btn-warning { background: #f59e0b; color: white; }
        .btn-warning:hover { background: #d97706; }
        .btn-info { background: #3b82f6; color: white; }
        .btn-info:hover { background: #2563eb; }
        .btn-outline { background: transparent; color: white; border: 2px solid white; }
        .btn-outline:hover { background: white; color: #667eea; }
        .btn-sm { padding: 4px 10px; font-size: 11px; }
        .alert { padding: 15px 20px; border-radius: 8px; margin-bottom: 20px; }
        .alert-success { background: #d1fae5; color: #065f46; border-left: 4px solid #10b981; }
        .alert-danger { background: #fecaca; color: #991b1b; border-left: 4px solid #ef4444; }
        .video-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px; }
        .video-container { background: white; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
        .video-header { background: #1f2937; color: white; padding: 12px 20px; display: flex; justify-content: space-between; align-items: center; }
        .video-header .video-label { font-weight: 600; display: flex; align-items: center; gap: 8px; }
        .video-header .video-label i { color: #667eea; }
        .video-header .video-info { font-size: 12px; opacity: 0.8; }
        .video-wrapper { position: relative; background: #000; padding: 0; }
        .video-wrapper video { width: 100%; display: block; max-height: 450px; background: #000; }
        .video-controls { padding: 15px 20px; background: #f9fafb; border-top: 1px solid #e5e7eb; }
        .speed-control { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .speed-control label { font-weight: 600; font-size: 14px; color: #4b5563; }
        .speed-control select { padding: 6px 12px; border: 2px solid #d1d5db; border-radius: 6px; font-size: 14px; background: white; cursor: pointer; }
        .speed-control select:focus { outline: none; border-color: #667eea; }
        .annotation-section { padding: 10px 20px 20px; background: #f9fafb; border-top: 1px solid #e5e7eb; }
        .annotation-section h4 { font-size: 14px; margin-bottom: 10px; color: #374151; display: flex; align-items: center; gap: 8px; }
        .annotation-item { background: white; padding: 8px 12px; border-radius: 6px; margin-bottom: 5px; font-size: 13px; border-left: 3px solid #667eea; display: flex; justify-content: space-between; align-items: center; }
        .annotation-item .timestamp { font-weight: 600; color: #667eea; cursor: pointer; }
        .annotation-item .timestamp:hover { text-decoration: underline; }
        .library-section { background: white; border-radius: 12px; padding: 20px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); margin-top: 20px; }
        .library-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 15px; }
        .library-header h2 { font-size: 22px; display: flex; align-items: center; gap: 10px; }
        .library-header h2 i { color: #667eea; }
        .tabs { display: flex; gap: 5px; margin-bottom: 20px; border-bottom: 2px solid #e5e7eb; flex-wrap: wrap; }
        .tab { padding: 10px 20px; cursor: pointer; border: none; background: none; font-weight: 600; color: #6b7280; transition: all 0.3s; border-bottom: 3px solid transparent; }
        .tab.active { color: #667eea; border-bottom-color: #667eea; }
        .tab:hover { color: #667eea; }
        .tab-content { display: none; }
        .tab-content.active { display: block; }
        .video-list { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 15px; }
        .video-item { background: #f9fafb; border-radius: 8px; overflow: hidden; border: 2px solid #e5e7eb; transition: all 0.3s ease; cursor: pointer; }
        .video-item:hover { border-color: #667eea; transform: translateY(-2px); box-shadow: 0 4px 8px rgba(0,0,0,0.1); }
        .video-item .thumbnail { width: 100%; height: 140px; background: #1f2937; display: flex; align-items: center; justify-content: center; overflow: hidden; }
        .video-item .thumbnail img { width: 100%; height: 100%; object-fit: cover; }
        .video-item .thumbnail i { font-size: 40px; color: #667eea; }
        .video-item .info { padding: 12px; }
        .video-item .info .name { font-weight: 600; font-size: 14px; margin-bottom: 3px; word-break: break-all; }
        .video-item .info .meta { font-size: 12px; color: #6b7280; }
        .video-item .info .student { font-size: 12px; color: #667eea; font-weight: 600; }
        .video-item .info .movement { font-size: 12px; color: #f59e0b; font-weight: 600; }
        .video-item .actions { padding: 8px 12px 12px; display: flex; gap: 5px; flex-wrap: wrap; }
        .upload-form { display: flex; gap: 15px; flex-wrap: wrap; align-items: center; }
        .upload-form input[type="file"] { padding: 8px; border: 2px dashed #d1d5db; border-radius: 8px; background: #f9fafb; cursor: pointer; }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; justify-content: center; align-items: center; }
        .modal.active { display: flex; }
        .modal-content { background: white; padding: 30px; border-radius: 12px; max-width: 600px; width: 90%; max-height: 90vh; overflow-y: auto; }
        .modal-content h2 { margin-bottom: 20px; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 5px; }
        .form-group input, .form-group textarea, .form-group select { width: 100%; padding: 10px; border: 2px solid #d1d5db; border-radius: 6px; font-size: 14px; }
        .form-group textarea { min-height: 80px; resize: vertical; }
        .modal-actions { display: flex; gap: 10px; justify-content: flex-end; margin-top: 20px; }
        .empty-state { text-align: center; padding: 40px; color: #6b7280; }
        .empty-state i { font-size: 48px; margin-bottom: 10px; display: block; }
        .no-video-placeholder { display: flex; align-items: center; justify-content: center; height: 300px; background: #1a1a1a; color: #6b7280; flex-direction: column; }
        .no-video-placeholder i { font-size: 48px; margin-bottom: 15px; color: #4b5563; }
        .no-video-placeholder p { font-size: 14px; }
        @media (max-width: 768px) { .video-grid { grid-template-columns: 1fr; } .top-header { flex-direction: column; text-align: center; } .library-header { flex-direction: column; align-items: stretch; } .video-list { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="top-header">
            <h1><i class="fas fa-gymnastics"></i> Gymnastics Video Comparator</h1>
            <div class="user-info">
                <span><i class="fas fa-user"></i> <?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
                <span class="badge"><i class="fas fa-tag"></i> <?php echo htmlspecialchars($_SESSION['role']); ?></span>
                <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
                    <a href="manage_users.php" class="btn btn-outline btn-sm">
                        <i class="fas fa-users-cog"></i> Manage Users
                    </a>
                <?php endif; ?>
                <a href="logout.php" class="btn btn-outline btn-sm">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </div>
        
        <?php echo $message; ?>
        
        <!-- Video Players -->
        <div class="video-grid">
            <!-- Left Video -->
            <div class="video-container">
                <div class="video-header">
                    <span class="video-label"><i class="fas fa-video"></i> Left Video</span>
                    <span class="video-info">
                        <?php if ($left_video_data): ?>
                            <?php echo htmlspecialchars($left_video_data['original_name']); ?>
                            <?php if ($left_video_data['student_name']): ?>
                                - <?php echo htmlspecialchars($left_video_data['student_name']); ?>
                            <?php endif; ?>
                            <?php if ($left_video_data['movement_name']): ?>
                                (<?php echo htmlspecialchars($left_video_data['movement_name']); ?>)
                            <?php endif; ?>
                        <?php else: ?>
                            <span style="color: #f59e0b;">No video selected</span>
                        <?php endif; ?>
                    </span>
                </div>
                <div class="video-wrapper">
                    <?php if ($left_video_data): ?>
                        <?php 
                        $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
                        $host = $_SERVER['HTTP_HOST'];
                        $video_path = '/gymnastics/uploads/' . $left_video_data['filename'];
                        $video_url = $protocol . $host . $video_path;
                        ?>
                        <video id="video-left" controls preload="metadata" style="width: 100%;">
                            <source src="<?php echo $video_url; ?>" type="video/mp4">
                            <p>Your browser doesn't support HTML5 video. <a href="<?php echo $video_url; ?>">Download video</a></p>
                        </video>
                    <?php else: ?>
                        <div class="no-video-placeholder">
                            <i class="fas fa-play-circle"></i>
                            <p>Select a video from the library below</p>
                            <p style="font-size: 12px; color: #4b5563; margin-top: 5px;">Click on a video to load it here</p>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="video-controls">
                    <div class="speed-control">
                        <label><i class="fas fa-tachometer-alt"></i> Speed:</label>
                        <select id="speed-left" onchange="changeSpeed('left', this.value)">
                            <option value="0.25">0.25x</option>
                            <option value="0.5">0.5x</option>
                            <option value="0.75">0.75x</option>
                            <option value="1" selected>1x</option>
                            <option value="1.25">1.25x</option>
                            <option value="1.5">1.5x</option>
                            <option value="2">2x</option>
                        </select>
                        <?php if ($left_video_data): ?>
                            <button class="btn btn-info btn-sm" onclick="addAnnotationAtCurrentTime('left')">
                                <i class="fas fa-plus"></i> Add Annotation
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if ($left_annotations): ?>
                <div class="annotation-section">
                    <h4><i class="fas fa-pen"></i> Annotations</h4>
                    <?php foreach ($left_annotations as $ann): ?>
                        <div class="annotation-item" style="border-left-color: <?php echo htmlspecialchars($ann['color']); ?>">
                            <span>
                                <span class="timestamp" onclick="seekTo('left', <?php echo $ann['timestamp']; ?>)">
                                    [<?php echo gmdate('i:s', intval($ann['timestamp'])); ?>]
                                </span>
                                <strong><?php echo htmlspecialchars($ann['annotation_type']); ?>:</strong>
                                <?php echo htmlspecialchars($ann['comment']); ?>
                            </span>
                            <span style="font-size: 11px; color: #6b7280;">
                                <?php echo htmlspecialchars($ann['user_name']); ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- Right Video -->
            <div class="video-container">
                <div class="video-header">
                    <span class="video-label"><i class="fas fa-video"></i> Right Video</span>
                    <span class="video-info">
                        <?php if ($right_video_data): ?>
                            <?php echo htmlspecialchars($right_video_data['original_name']); ?>
                            <?php if ($right_video_data['student_name']): ?>
                                - <?php echo htmlspecialchars($right_video_data['student_name']); ?>
                            <?php endif; ?>
                            <?php if ($right_video_data['movement_name']): ?>
                                (<?php echo htmlspecialchars($right_video_data['movement_name']); ?>)
                            <?php endif; ?>
                        <?php else: ?>
                            <span style="color: #f59e0b;">No video selected</span>
                        <?php endif; ?>
                    </span>
                </div>
                <div class="video-wrapper">
                    <?php if ($right_video_data): ?>
                        <?php 
                        $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
                        $host = $_SERVER['HTTP_HOST'];
                        $video_path = '/gymnastics/uploads/' . $right_video_data['filename'];
                        $video_url = $protocol . $host . $video_path;
                        ?>
                        <video id="video-right" controls preload="metadata" style="width: 100%;">
                            <source src="<?php echo $video_url; ?>" type="video/mp4">
                            <p>Your browser doesn't support HTML5 video. <a href="<?php echo $video_url; ?>">Download video</a></p>
                        </video>
                    <?php else: ?>
                        <div class="no-video-placeholder">
                            <i class="fas fa-play-circle"></i>
                            <p>Select a video from the library below</p>
                            <p style="font-size: 12px; color: #4b5563; margin-top: 5px;">Click on a video to load it here</p>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="video-controls">
                    <div class="speed-control">
                        <label><i class="fas fa-tachometer-alt"></i> Speed:</label>
                        <select id="speed-right" onchange="changeSpeed('right', this.value)">
                            <option value="0.25">0.25x</option>
                            <option value="0.5">0.5x</option>
                            <option value="0.75">0.75x</option>
                            <option value="1" selected>1x</option>
                            <option value="1.25">1.25x</option>
                            <option value="1.5">1.5x</option>
                            <option value="2">2x</option>
                        </select>
                        <?php if ($right_video_data): ?>
                            <button class="btn btn-info btn-sm" onclick="addAnnotationAtCurrentTime('right')">
                                <i class="fas fa-plus"></i> Add Annotation
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if ($right_annotations): ?>
                <div class="annotation-section">
                    <h4><i class="fas fa-pen"></i> Annotations</h4>
                    <?php foreach ($right_annotations as $ann): ?>
                        <div class="annotation-item" style="border-left-color: <?php echo htmlspecialchars($ann['color']); ?>">
                            <span>
                                <span class="timestamp" onclick="seekTo('right', <?php echo $ann['timestamp']; ?>)">
                                    [<?php echo gmdate('i:s', intval($ann['timestamp'])); ?>]
                                </span>
                                <strong><?php echo htmlspecialchars($ann['annotation_type']); ?>:</strong>
                                <?php echo htmlspecialchars($ann['comment']); ?>
                            </span>
                            <span style="font-size: 11px; color: #6b7280;">
                                <?php echo htmlspecialchars($ann['user_name']); ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Sync Controls -->
        <div style="display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 20px; justify-content: center;">
            <button class="btn btn-primary" onclick="syncPlayback()">
                <i class="fas fa-play"></i> <i class="fas fa-pause"></i> Sync Play/Pause (Space)
            </button>
            <button class="btn btn-warning" onclick="syncSeek()">
                <i class="fas fa-step-forward"></i> Sync Time
            </button>
            <button class="btn btn-success" onclick="openSaveSession()">
                <i class="fas fa-save"></i> Save Comparison
            </button>
        </div>
        
        <!-- Library Section -->
        <div class="library-section">
            <div class="library-header">
                <h2><i class="fas fa-film"></i> Video Library</h2>
                <div>
                    <button class="btn btn-success" onclick="openUploadModal()">
                        <i class="fas fa-upload"></i> Upload Video
                    </button>
                    <?php if ($user['role'] === 'admin' || $user['role'] === 'coach'): ?>
                        <button class="btn btn-info" onclick="openAddStudent()">
                            <i class="fas fa-user-plus"></i> Add Student
                        </button>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="tabs">
                <button class="tab active" onclick="switchTab('videos')"><i class="fas fa-film"></i> Videos</button>
                <?php if ($user['role'] === 'admin' || $user['role'] === 'coach'): ?>
                    <button class="tab" onclick="switchTab('students')"><i class="fas fa-users"></i> Students</button>
                <?php endif; ?>
                <button class="tab" onclick="switchTab('sessions')"><i class="fas fa-folder"></i> Saved Sessions</button>
            </div>
            
            <!-- Videos Tab -->
            <div id="tab-videos" class="tab-content active">
                <?php if (count($videos) > 0): ?>
                    <div class="video-list">
                        <?php foreach ($videos as $video): ?>
                            <div class="video-item" onclick="loadVideoToPlayer(<?php echo $video['id']; ?>)">
                                <div class="thumbnail">
                                    <?php if ($video['thumbnail'] && file_exists(THUMBNAIL_DIR . $video['thumbnail'])): ?>
                                        <img src="<?php echo THUMBNAIL_DIR . $video['thumbnail']; ?>" alt="Thumbnail">
                                    <?php else: ?>
                                        <i class="fas fa-video"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="info">
                                    <div class="name"><?php echo htmlspecialchars($video['original_name']); ?></div>
                                    <div class="student">
                                        <?php if ($video['student_name']): ?>
                                            <i class="fas fa-user"></i> <?php echo htmlspecialchars($video['student_name']); ?>
                                        <?php else: ?>
                                            <i class="fas fa-tag"></i> REFERENCE
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($video['movement_name']): ?>
                                        <div class="movement">
                                            <i class="fas fa-dumbbell"></i> <?php echo htmlspecialchars($video['movement_name']); ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="meta">
                                        <?php echo formatFileSize($video['file_size']); ?> 
                                        <?php if ($video['duration'] > 0): ?>
                                            • <?php echo gmdate('i:s', $video['duration']); ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="actions" onclick="event.stopPropagation();">
                                    <button class="btn btn-primary btn-sm <?php echo $video['id'] == $left_video ? 'active' : ''; ?>" 
                                            onclick="selectVideo(<?php echo $video['id']; ?>, 'left')">
                                        <i class="fas fa-arrow-left"></i> Left
                                    </button>
                                    <button class="btn btn-primary btn-sm <?php echo $video['id'] == $right_video ? 'active' : ''; ?>" 
                                            onclick="selectVideo(<?php echo $video['id']; ?>, 'right')">
                                        <i class="fas fa-arrow-right"></i> Right
                                    </button>
                                    <a href="?delete=<?php echo $video['id']; ?>" 
                                       class="btn btn-danger btn-sm" 
                                       onclick="return confirm('Delete this video?')">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-video-slash"></i>
                        <p>No videos uploaded yet. Upload your first video!</p>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Students Tab - Only visible to Admin and Coach -->
            <?php if ($user['role'] === 'admin' || $user['role'] === 'coach'): ?>
                <div id="tab-students" class="tab-content">
                    <?php if (count($students) > 0): ?>
                        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 15px;">
                            <?php foreach ($students as $student): ?>
                                <div style="background: #f9fafb; padding: 15px; border-radius: 8px; border: 2px solid #e5e7eb;">
                                    <div style="font-weight: 600;"><?php echo htmlspecialchars($student['student_name']); ?></div>
                                    <div style="font-size: 13px; color: #6b7280;">ID: <?php echo htmlspecialchars($student['student_id']); ?></div>
                                    <div style="font-size: 12px; color: #6b7280; margin-top: 5px;">
                                        Added: <?php echo date('M d, Y', strtotime($student['created_at'])); ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-users"></i>
                            <p>No students added yet. Add students to associate videos with them.</p>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            
<!-- Sessions Tab -->
<div id="tab-sessions" class="tab-content">
    <?php if (count($sessions) > 0): ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(350px, 1fr)); gap: 15px;">
            <?php foreach ($sessions as $session): ?>
                <?php 
                // Fetch feedback for this session
                $feedback_stmt = $db->prepare("SELECT sf.*, u.full_name as user_name 
                                              FROM session_feedback sf 
                                              LEFT JOIN users u ON sf.user_id = u.id 
                                              WHERE sf.session_id = :session_id 
                                              ORDER BY sf.created_at DESC");
                $feedback_stmt->bindValue(':session_id', $session['id'], PDO::PARAM_INT);
                $feedback_stmt->execute();
                $feedback_list = $feedback_stmt->fetchAll();
                ?>
                <div style="background: #f9fafb; padding: 15px; border-radius: 8px; border: 2px solid #e5e7eb;">
                    <div style="font-weight: 600; color: #667eea;"><?php echo htmlspecialchars($session['session_name']); ?></div>
                    <div style="font-size: 13px; color: #6b7280; margin-top: 5px;">
                        <i class="fas fa-video"></i> Left: <?php echo htmlspecialchars($session['left_name']); ?><br>
                        <i class="fas fa-video"></i> Right: <?php echo htmlspecialchars($session['right_name']); ?>
                    </div>
                    <div style="font-size: 12px; color: #6b7280; margin-top: 5px;">
                        <i class="fas fa-calendar"></i> <?php echo date('M d, Y H:i', strtotime($session['created_at'])); ?>
                        <?php if (isset($session['created_by'])): ?>
                            <br><i class="fas fa-user"></i> Created by: <?php echo htmlspecialchars($session['created_by']); ?>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Feedback Section -->
                    <div style="margin-top: 12px; padding-top: 12px; border-top: 1px solid #e5e7eb;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                            <span style="font-weight: 600; font-size: 14px; color: #374151;">
                                <i class="fas fa-comments" style="color: #667eea;"></i> 
                                Feedback (<?php echo count($feedback_list); ?>)
                            </span>
                            <button class="btn btn-info btn-sm" onclick="openAddFeedback(<?php echo $session['id']; ?>)">
                                <i class="fas fa-plus"></i> Add
                            </button>
                        </div>
                        
                        <?php if (count($feedback_list) > 0): ?>
                            <div style="max-height: 150px; overflow-y: auto; padding-right: 5px;">
                                <?php foreach ($feedback_list as $feedback): ?>
                                    <div style="background: white; padding: 8px 12px; border-radius: 6px; margin-bottom: 5px; border-left: 3px solid #667eea; font-size: 13px;">
                                        <div><?php echo htmlspecialchars($feedback['feedback_text']); ?></div>
                                        <div style="font-size: 11px; color: #6b7280; margin-top: 3px;">
                                            <?php if ($feedback['timestamp'] > 0): ?>
                                                <i class="fas fa-clock"></i> <?php echo gmdate('i:s', intval($feedback['timestamp'])); ?> - 
                                            <?php endif; ?>
                                            <i class="fas fa-user"></i> <?php echo htmlspecialchars($feedback['user_name']); ?>
                                            <span style="margin-left: 8px;">
                                                <?php echo date('M d, Y H:i', strtotime($feedback['created_at'])); ?>
                                            </span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div style="font-size: 13px; color: #9ca3af; text-align: center; padding: 5px 0;">
                                <i class="fas fa-comment-slash"></i> No feedback yet
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Actions -->
                    <div style="margin-top: 12px; display: flex; gap: 8px; flex-wrap: wrap;">
                        <button class="btn btn-primary btn-sm" onclick="loadSession(<?php echo $session['id']; ?>)">
                            <i class="fas fa-play"></i> Load Session
                        </button>
                        <button class="btn btn-info btn-sm" onclick="openAddFeedback(<?php echo $session['id']; ?>)">
                            <i class="fas fa-comment"></i> Add Feedback
                        </button>
                        <?php if ($user['role'] === 'admin' || $user['role'] === 'coach'): ?>
                            <button class="btn btn-danger btn-sm" onclick="deleteSession(<?php echo $session['id']; ?>)">
                                <i class="fas fa-trash"></i> Delete
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-folder-open"></i>
            <p>No saved sessions yet. Save a comparison to review later.</p>
        </div>
    <?php endif; ?>
</div>
<!-- Upload Modal -->
<div id="uploadModal" class="modal">
    <div class="modal-content">
        <h2><i class="fas fa-upload"></i> Upload Video</h2>
        <form method="POST" enctype="multipart/form-data">
            <div class="form-group">
                <label>Select Video File</label>
                <input type="file" name="video" accept="video/*" required>
                <small style="color: #6b7280; display: block; margin-top: 5px;">
                    Max size: <?php echo round(MAX_FILE_SIZE / 1024 / 1024); ?>MB
                </small>
            </div>
            
            <?php if ($user['role'] === 'admin' || $user['role'] === 'coach'): ?>
                <!-- Admin/Coach: Can select student or REFERENCE -->
                <div class="form-group">
                    <label>Student (Select student or choose REFERENCE)</label>
                    <select name="student_id" id="student_select">
                        <option value="0">REFERENCE (No student)</option>
                        <?php foreach ($students as $student): ?>
                            <option value="<?php echo $student['id']; ?>">
                                <?php echo htmlspecialchars($student['student_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php else: ?>
                <!-- Student: Auto-filled, hidden field -->
                <div class="form-group">
                    <label>Student</label>
                    <input type="text" value="<?php echo htmlspecialchars($student_info['student_name'] ?? 'Your Account'); ?>" disabled style="background: #f3f4f6;">
                    <input type="hidden" name="student_id" value="<?php echo $student_info['id'] ?? 0; ?>">
                    <small style="color: #6b7280; display: block; margin-top: 5px;">
                        <i class="fas fa-info-circle"></i> Videos are automatically associated with your account
                    </small>
                </div>
            <?php endif; ?>
            
            <div class="form-group">
                <label>Movement Name *</label>
                <input type="text" name="movement_name" required placeholder="e.g., AFR, ATR ...">
                <small style="color: #6b7280; display: block; margin-top: 5px;">
                    <i class="fas fa-info-circle"></i> This will be included in the filename
                </small>
            </div>
            
            <div class="form-group">
                <label>Description (Optional)</label>
                <textarea name="description" placeholder="Add a description..."></textarea>
            </div>
            
            <div class="modal-actions">
                <button type="button" class="btn" onclick="closeModal('uploadModal')">Cancel</button>
                <button type="submit" class="btn btn-success"><i class="fas fa-check"></i> Upload</button>
            </div>
        </form>
    </div>
</div>
    
    <!-- Add Student Modal - Only for Admin and Coach -->
    <?php if ($user['role'] === 'admin' || $user['role'] === 'coach'): ?>
    <div id="addStudentModal" class="modal">
        <div class="modal-content">
            <h2><i class="fas fa-user-plus"></i> Add Student</h2>
            <form method="POST">
                <input type="hidden" name="add_student" value="1">
                <div class="form-group">
                    <label>Student Name</label>
                    <input type="text" name="student_name" required>
                </div>
                <div class="form-group">
                    <label>Student ID (Optional)</label>
                    <input type="text" name="student_id_num" placeholder="e.g., RC00001">
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn" onclick="closeModal('addStudentModal')">Cancel</button>
                    <button type="submit" class="btn btn-success"><i class="fas fa-check"></i> Add</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Annotation Modal -->
    <div id="annotationModal" class="modal">
        <div class="modal-content">
            <h2><i class="fas fa-pen"></i> Add Annotation</h2>
            <form method="POST">
                <input type="hidden" name="video_id" id="ann-video-id">
                <input type="hidden" name="add_annotation" value="1">
                <div class="form-group">
                    <label>Timestamp (seconds)</label>
                    <input type="number" name="timestamp" id="ann-timestamp" step="0.1" required>
                </div>
                <div class="form-group">
                    <label>Type</label>
                    <select name="annotation_type">
                        <option value="feedback">Feedback</option>
                        <option value="correction">Correction</option>
                        <option value="praise">Praise</option>
                        <option value="note">Note</option>
                        <option value="issue">Issue</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Comment</label>
                    <textarea name="comment" required></textarea>
                </div>
                <div class="form-group">
                    <label>Color</label>
                    <input type="color" name="color" value="#667eea">
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn" onclick="closeModal('annotationModal')">Cancel</button>
                    <button type="submit" class="btn btn-success"><i class="fas fa-check"></i> Add</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Save Session Modal -->
    <div id="saveSessionModal" class="modal">
        <div class="modal-content">
            <h2><i class="fas fa-save"></i> Save Comparison Session</h2>
            <form method="POST">
                <input type="hidden" name="save_session" value="1">
                <input type="hidden" name="left_video_id" value="<?php echo $left_video; ?>">
                <input type="hidden" name="right_video_id" value="<?php echo $right_video; ?>">
                <div class="form-group">
                    <label>Session Name</label>
                    <input type="text" name="session_name" placeholder="e.g., Nada vs Mohamed - AFR" required>
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn" onclick="closeModal('saveSessionModal')">Cancel</button>
                    <button type="submit" class="btn btn-success"><i class="fas fa-check"></i> Save</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Add Feedback Modal -->
    <div id="feedbackModal" class="modal">
        <div class="modal-content">
            <h2><i class="fas fa-comment"></i> Add Session Feedback</h2>
            <form method="POST">
                <input type="hidden" name="add_feedback" value="1">
                <input type="hidden" name="session_id" id="feedback-session-id">
                <div class="form-group">
                    <label>Timestamp (optional, in seconds)</label>
                    <input type="number" name="timestamp" step="0.1" placeholder="e.g., 10.5 for 10 seconds">
                    <small style="color: #6b7280; display: block; margin-top: 5px;">
                        <i class="fas fa-info-circle"></i> Leave empty for general feedback
                    </small>
                </div>
                <div class="form-group">
                    <label>Feedback</label>
                    <textarea name="feedback_text" required placeholder="Enter your feedback for this comparison session..."></textarea>
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn" onclick="closeModal('feedbackModal')">Cancel</button>
                    <button type="submit" class="btn btn-success"><i class="fas fa-check"></i> Add Feedback</button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        // Video elements
        const leftVideo = document.getElementById('video-left');
        const rightVideo = document.getElementById('video-right');
        let currentAnnotationSide = 'left';
        
        // Change playback speed
        function changeSpeed(side, speed) {
            const video = side === 'left' ? leftVideo : rightVideo;
            video.playbackRate = parseFloat(speed);
        }
        
        // Select video for left or right
        function selectVideo(id, side) {
            const currentUrl = new URL(window.location.href);
            currentUrl.searchParams.set(side, id);
            window.location.href = currentUrl.toString();
        }
        
        // Load video to player (click on video card)
        function loadVideoToPlayer(videoId) {
            // Prompt user which side to load to
            const side = confirm('Load video to LEFT player? Click OK for Left, Cancel for Right');
            if (side) {
                selectVideo(videoId, 'left');
            } else {
                selectVideo(videoId, 'right');
            }
        }
        
        // Sync playback
        function syncPlayback() {
            if (leftVideo.paused && rightVideo.paused) {
                leftVideo.play();
                rightVideo.play();
            } else if (!leftVideo.paused && !rightVideo.paused) {
                leftVideo.pause();
                rightVideo.pause();
            } else {
                if (!leftVideo.paused && rightVideo.paused) {
                    rightVideo.currentTime = leftVideo.currentTime;
                    rightVideo.play();
                } else if (leftVideo.paused && !rightVideo.paused) {
                    leftVideo.currentTime = rightVideo.currentTime;
                    leftVideo.play();
                }
            }
        }
        
        // Sync seeking
        function syncSeek() {
            const time = leftVideo.currentTime;
            rightVideo.currentTime = time;
        }
        
        // Seek to timestamp
        function seekTo(side, timestamp) {
            const video = side === 'left' ? leftVideo : rightVideo;
            video.currentTime = timestamp;
            video.play();
        }
        
        // Open annotation modal at current time
        function addAnnotationAtCurrentTime(side) {
            const video = side === 'left' ? leftVideo : rightVideo;
            const videoId = side === 'left' ? <?php echo $left_video ?: 0; ?> : <?php echo $right_video ?: 0; ?>;
            
            if (videoId === 0) {
                alert('Please select a video first.');
                return;
            }
            
            document.getElementById('ann-video-id').value = videoId;
            document.getElementById('ann-timestamp').value = video.currentTime.toFixed(1);
            document.getElementById('annotationModal').classList.add('active');
        }
        
        // Open modals
        function openUploadModal() {
            document.getElementById('uploadModal').classList.add('active');
        }
        
        function openSaveSession() {
            if (<?php echo $left_video ?: 0; ?> === 0 || <?php echo $right_video ?: 0; ?> === 0) {
                alert('Please select both left and right videos first.');
                return;
            }
            document.getElementById('saveSessionModal').classList.add('active');
        }
        
        function openAddStudent() {
            document.getElementById('addStudentModal').classList.add('active');
        }
        
        function openAddFeedback(sessionId) {
            document.getElementById('feedback-session-id').value = sessionId;
            document.getElementById('feedbackModal').classList.add('active');
        }
        
function loadSession(sessionId) {
    // Get session data from the server
    fetch('get_session.php?session_id=' + sessionId)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Reload page with left and right video IDs
                const url = new URL(window.location.href);
                url.searchParams.set('left', data.left_video_id || 0);
                url.searchParams.set('right', data.right_video_id || 0);
                window.location.href = url.toString();
            } else {
                alert('Error loading session: ' + data.message);
            }
        })
        .catch(error => {
            alert('Error loading session. Please try again.');
            console.error('Error:', error);
        });
}
        
        function closeModal(id) {
            document.getElementById(id).classList.remove('active');
        }
        
        // Delete session
        function deleteSession(sessionId) {
            if (confirm('Are you sure you want to delete this session and all its feedback?')) {
                window.location.href = '?delete_session=' + sessionId;
            }
        }
        
        // Switch tabs
        function switchTab(tab) {
            document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
            document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
            
            document.querySelector(`.tab[onclick="switchTab('${tab}')"]`).classList.add('active');
            document.getElementById(`tab-${tab}`).classList.add('active');
        }
        
        // Close modals on outside click
        document.querySelectorAll('.modal').forEach(modal => {
            modal.addEventListener('click', function(e) {
                if (e.target === this) {
                    this.classList.remove('active');
                }
            });
        });
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            if (e.target.tagName !== 'INPUT' && e.target.tagName !== 'TEXTAREA') {
                if (e.code === 'Space') {
                    e.preventDefault();
                    syncPlayback();
                }
            }
        });
        
        // Auto-sync initial play state
        leftVideo.addEventListener('play', function() {
            if (rightVideo.paused && !leftVideo.paused) {
                rightVideo.play();
            }
        });
        
        rightVideo.addEventListener('play', function() {
            if (leftVideo.paused && !rightVideo.paused) {
                leftVideo.play();
            }
        });
        
        // Keep videos in sync when seeking
        leftVideo.addEventListener('seeked', function() {
            if (!leftVideo.paused && !rightVideo.paused) {
                rightVideo.currentTime = leftVideo.currentTime;
            }
        });
        
        rightVideo.addEventListener('seeked', function() {
            if (!leftVideo.paused && !rightVideo.paused) {
                leftVideo.currentTime = rightVideo.currentTime;
            }
        });
    </script>
    
    <!-- Footer -->
    <?php displayFooter(); ?>
    
</body>
</html>