<?php
// get_session.php - Get session data for loading
require_once 'config.php';
requireLogin();

header('Content-Type: application/json');

$session_id = isset($_GET['session_id']) ? intval($_GET['session_id']) : 0;

if (!$session_id) {
    echo json_encode(['success' => false, 'message' => 'No session ID provided']);
    exit;
}

$db = getDB();
$user = getCurrentUser();

// Check if user has access to this session
if ($user['role'] === 'admin' || $user['role'] === 'coach') {
    // Admins and coaches can access any session
    $stmt = $db->prepare("SELECT * FROM comparison_sessions WHERE id = :id");
    $stmt->bindValue(':id', $session_id, PDO::PARAM_INT);
    $stmt->execute();
    $session = $stmt->fetch();
} else {
    // Students can only access their own sessions
    $stmt = $db->prepare("SELECT * FROM comparison_sessions WHERE id = :id AND user_id = :user_id");
    $stmt->bindValue(':id', $session_id, PDO::PARAM_INT);
    $stmt->bindValue(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
    $stmt->execute();
    $session = $stmt->fetch();
}

if ($session) {
    echo json_encode([
        'success' => true,
        'left_video_id' => $session['left_video_id'],
        'right_video_id' => $session['right_video_id'],
        'session_name' => $session['session_name']
    ]);
} else {
    echo json_encode([
        'success' => false,
        'message' => 'Session not found or you do not have permission to access it'
    ]);
}
?>