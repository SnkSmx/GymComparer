<?php
// test_footer.php
require_once 'config.php';

echo "<h1>Testing Footer Display</h1>";
echo "<p>If you see this, PHP is working.</p>";
echo "<p>Footer should appear below:</p>";
?>
<!-- Footer -->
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
            <span style="color: #333; font-weight: 500;">Mr. Ahenjir &amp; Mme. Nadir</span>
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
</body>
</html>