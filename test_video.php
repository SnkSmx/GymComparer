<?php
// test_video.php - Updated with absolute URLs
require_once 'config.php';

$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
$host = $_SERVER['HTTP_HOST'];
$base_url = $protocol . $host . '/gymnastics/';

echo "<h1>Video Test Page</h1>";

// Get videos from database
echo "<h2>Videos in Database</h2>";
$db = getDB();
$result = $db->query("SELECT * FROM videos ORDER BY id DESC");
$videos = $result->fetchAll();

if ($videos) {
    foreach ($videos as $video) {
        $filepath = UPLOAD_DIR . $video['filename'];
        $video_url = $base_url . 'uploads/' . $video['filename'];
        
        echo "<div style='border: 1px solid #ccc; padding: 15px; margin: 10px 0; border-radius: 5px;'>";
        echo "<h3>" . htmlspecialchars($video['original_name']) . "</h3>";
        echo "<p>Filename: " . $video['filename'] . "</p>";
        echo "<p>File exists: " . (file_exists($filepath) ? '✅ YES' : '❌ NO') . "</p>";
        echo "<p>File size: " . formatFileSize($video['file_size']) . "</p>";
        echo "<p>Video URL: <a href='$video_url' target='_blank'>$video_url</a></p>";
        
        // Display the video with absolute URL
        if (file_exists($filepath)) {
            echo "<video controls style='max-width: 600px; max-height: 400px;'>";
            echo "<source src='$video_url' type='video/mp4'>";
            echo "<source src='$video_url' type='video/webm'>";
            echo "<source src='$video_url' type='video/ogg'>";
            echo "Your browser does not support the video tag.";
            echo "</video>";
        } else {
            echo "<p style='color: red;'>❌ Video file is missing from the uploads folder!</p>";
        }
        echo "</div>";
    }
} else {
    echo "❌ No videos found in database!<br>";
    echo "Please upload a video first.";
}
?>