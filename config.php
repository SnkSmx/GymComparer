<?php



ini_set('session.cookie_httponly', 1);
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_secure', 0); 


if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define('DB_FILE', __DIR__ . '/data/gymnastics.db');
define('UPLOAD_DIR', __DIR__ . '/uploads/');
define('THUMBNAIL_DIR', __DIR__ . '/uploads/thumbnails/');
define('MAX_FILE_SIZE', 100 * 1024 * 1024); 
define('ALLOWED_EXTENSIONS', ['mp4', 'webm', 'ogg', 'mov', 'avi', 'mkv', 'm4v', 'mpg', 'mpeg']);
define('ALLOWED_MIME_TYPES', [
    'video/mp4', 
    'video/webm', 
    'video/ogg', 
    'video/quicktime', 
    'video/x-msvideo', 
    'video/x-matroska',
    'video/mpeg',
    'video/mp4v-es',
    'video/3gpp',
    'video/3gpp2'
]);


foreach ([UPLOAD_DIR, THUMBNAIL_DIR, dirname(DB_FILE)] as $dir) {
    if (!file_exists($dir)) {
        mkdir($dir, 0777, true);
    }
}


function getDB() {
    static $db = null;
    if ($db === null) {
        try {
            $db = new PDO('sqlite:' . DB_FILE);
            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            
            
            $db->exec('PRAGMA foreign_keys = ON');
            
            
            initializeDatabase($db);
            
        } catch (PDOException $e) {
            die("Database connection failed: " . $e->getMessage());
        }
    }
    return $db;
}

function generateVideoFilename($student_name, $movement_name) {
    $student = preg_replace('/[^a-zA-Z0-9]/', '_', trim($student_name));
    $movement = preg_replace('/[^a-zA-Z0-9]/', '_', trim($movement_name));
    
    if (empty($student)) {
        $student = 'REFERENCE';
    }
    
    if (empty($movement)) {
        $movement = 'UNKNOWN';
    }
    
    $timestamp = date('Ymd_His');
    return $student . '_' . $movement . '_' . $timestamp . '.mp4';
}

function getAllStudents() {
    $db = getDB();
    $stmt = $db->query("SELECT * FROM students ORDER BY student_name");
    $students = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $students[] = $row;
    }
    return $students;
}

function initializeDatabase($db) {
    
    $db->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT UNIQUE NOT NULL,
            password TEXT NOT NULL,
            full_name TEXT NOT NULL,
            role TEXT DEFAULT 'coach',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )
    ");
    
    $db->exec("
        CREATE TABLE IF NOT EXISTS students (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            student_name TEXT NOT NULL,
            student_id TEXT UNIQUE,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id)
        )
    ");
    
    $db->exec("
        CREATE TABLE IF NOT EXISTS videos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            filename TEXT NOT NULL,
            original_name TEXT NOT NULL,
            student_id INTEGER,
            uploaded_by INTEGER NOT NULL,
            file_size INTEGER NOT NULL,
            file_type TEXT NOT NULL,
            description TEXT,
            upload_date DATETIME DEFAULT CURRENT_TIMESTAMP,
            duration INTEGER DEFAULT 0,
            thumbnail TEXT,
            FOREIGN KEY (student_id) REFERENCES students(id),
            FOREIGN KEY (uploaded_by) REFERENCES users(id)
        )
    ");
    
    $db->exec("
        CREATE TABLE IF NOT EXISTS annotations (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            video_id INTEGER NOT NULL,
            user_id INTEGER NOT NULL,
            timestamp FLOAT NOT NULL,
            annotation_type TEXT NOT NULL,
            comment TEXT,
            color TEXT DEFAULT '#FF0000',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (video_id) REFERENCES videos(id),
            FOREIGN KEY (user_id) REFERENCES users(id)
        )
    ");
    
    $db->exec("
        CREATE TABLE IF NOT EXISTS comparison_sessions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            left_video_id INTEGER,
            right_video_id INTEGER,
            session_name TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id),
            FOREIGN KEY (left_video_id) REFERENCES videos(id),
            FOREIGN KEY (right_video_id) REFERENCES videos(id)
        )
    ");
    
    $db->exec("
        CREATE TABLE IF NOT EXISTS session_feedback (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            session_id INTEGER NOT NULL,
            user_id INTEGER NOT NULL,
            feedback_text TEXT NOT NULL,
            timestamp FLOAT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (session_id) REFERENCES comparison_sessions(id),
            FOREIGN KEY (user_id) REFERENCES users(id)
        )
    ");
    
    
    $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE username = 'admin'");
    $stmt->execute();
    $count = $stmt->fetchColumn();
    
    if ($count == 0) {
        
        $hashed = password_hash('admin123', PASSWORD_DEFAULT);
        $stmt = $db->prepare("INSERT INTO users (username, password, full_name, role) 
                              VALUES ('admin', :password, 'Administrator', 'admin')");
        $stmt->bindValue(':password', $hashed);
        $stmt->execute();
        error_log("Admin user created with password: admin123");
    } else {
        
        $hashed = password_hash('admin123', PASSWORD_DEFAULT);
        $stmt = $db->prepare("UPDATE users SET password = :password WHERE username = 'admin'");
        $stmt->bindValue(':password', $hashed);
        $stmt->execute();
        error_log("Admin password reset to: admin123");
    }
}


function sanitizeInput($input) {
    return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
}

function formatFileSize($bytes) {
    $units = ['B', 'KB', 'MB', 'GB'];
    $i = 0;
    while ($bytes >= 1024 && $i < count($units) - 1) {
        $bytes /= 1024;
        $i++;
    }
    return round($bytes, 2) . ' ' . $units[$i];
}

function getVideoDuration($filepath) {
    if (function_exists('shell_exec') && !strpos(ini_get('disable_functions'), 'shell_exec')) {
        $cmd = "ffprobe -v error -show_entries format=duration -of default=noprint_wrappers=1:nokey=1 " . escapeshellarg($filepath) . " 2>&1";
        $output = shell_exec($cmd);
        if ($output !== null && is_numeric(trim($output))) {
            return intval(trim($output));
        }
    }
    return 0;
}

function generateThumbnail($videoPath, $thumbnailPath) {
    if (function_exists('shell_exec') && !strpos(ini_get('disable_functions'), 'shell_exec')) {
        $cmd = "ffmpeg -i " . escapeshellarg($videoPath) . " -ss 00:00:01 -vframes 1 -vf scale=320:-1 " . escapeshellarg($thumbnailPath) . " -y 2>&1";
        shell_exec($cmd);
        return file_exists($thumbnailPath);
    }
    return false;
}

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit;
    }
}

function getCurrentUser() {
    if (!isLoggedIn()) return null;
    $db = getDB();
    $stmt = $db->prepare("SELECT * FROM users WHERE id = :id");
    $stmt->bindValue(':id', $_SESSION['user_id'], PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetch();
}



function displayFooter() {
    ?>
    <footer style="
        margin-top: 40px;
        padding: 20px;
        text-align: center;
        background: white;
        border-radius: 12px;
        box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        border-top: 3px solid #667eea;
    ">
        <div style="
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
        ">
            <div>
                <span style="color: #667eea; font-weight: 600;">
                    <i class="fas fa-code"></i> Coded by: 
                </span>
                <span style="color: #333; font-weight: 500;">Abdelmoughitte EL KOBRA</span>
            </div>
            <div style="color: #6b7280;">|</div>
            <div>
                <span style="color: #667eea; font-weight: 600;">
                    <i class="fas fa-user-tie"></i> Supervised by: 
                </span>
                <span style="color: #333; font-weight: 500;">Abdellah IGUELLA</span>
            </div>
        </div>
        <div style="
            margin-top: 8px;
            font-size: 12px;
            color: #9ca3af;
        ">
            <i class="fas fa-copyright"></i> <?php echo date('Y'); ?> Gymnastics Video Comparator - All Rights Reserved
        </div>
    </footer>
    <?php
}
?>