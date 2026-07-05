<?php

require_once 'config.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = sanitizeInput($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (empty($username) || empty($password)) {
        $error = 'Please enter both username and password.';
    } else {
        try {
            $db = getDB();
            
            
            $stmt = $db->prepare("SELECT * FROM users WHERE username = :username AND is_active = 1");
            $stmt->bindValue(':username', $username, PDO::PARAM_STR);
            $stmt->execute();
            $user = $stmt->fetch();
            
            if ($user) {
                
                if (password_verify($password, $user['password'])) {
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['email'] = $user['email'];
                    
                    
                    $stmt = $db->prepare("UPDATE users SET last_login = CURRENT_TIMESTAMP WHERE id = :id");
                    $stmt->bindValue(':id', $user['id'], PDO::PARAM_INT);
                    $stmt->execute();
                    
                    header('Location: index.php');
                    exit;
                } else {
                    $error = 'Invalid password. Please try again.';
                }
            } else {
                $error = 'Username not found or account is inactive.';
            }
        } catch (Exception $e) {
            $error = 'Database error: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Gymnastics Video Comparator</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }
        
        .login-wrapper {
            width: 100%;
            max-width: 420px;
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        
        .login-container {
            background: white;
            border-radius: 16px;
            padding: 40px;
            width: 100%;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
        }
        
        .login-header {
            text-align: center;
            margin-bottom: 30px;
        }
        
        .login-header i {
            font-size: 48px;
            color: #667eea;
            margin-bottom: 10px;
        }
        
        .login-header h1 {
            font-size: 24px;
            color: #333;
            margin-bottom: 5px;
        }
        
        .login-header p {
            color: #6b7280;
            font-size: 14px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 5px;
            color: #374151;
        }
        
        .form-group input {
            width: 100%;
            padding: 12px;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            font-size: 14px;
            transition: border-color 0.3s;
        }
        
        .form-group input:focus {
            outline: none;
            border-color: #667eea;
        }
        
        .form-group .input-icon {
            position: relative;
        }
        
        .form-group .input-icon i {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #9ca3af;
        }
        
        .form-group .input-icon input {
            padding-left: 40px;
        }
        
        .btn-login {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.3s, box-shadow 0.3s;
        }
        
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(102, 126, 234, 0.4);
        }
        
        .alert {
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        .alert-danger {
            background: #fecaca;
            color: #991b1b;
            border-left: 4px solid #ef4444;
        }
        
        .login-footer {
            text-align: center;
            margin-top: 20px;
            color: #6b7280;
            font-size: 13px;
        }
        
        /* ============================================ */
        /* FOOTER STYLES - Centered below login form */
        /* ============================================ */
        .app-footer {
            margin-top: 30px;
            padding: 20px 25px;
            text-align: center;
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            border-top: 3px solid #667eea;
            width: 100%;
        }
        
        .app-footer .footer-content {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }
        
        .app-footer .footer-content .credit-item {
            color: #333;
            font-weight: 500;
            font-size: 14px;
        }
        
        .app-footer .footer-content .credit-item .label {
            color: #667eea;
            font-weight: 600;
        }
        
        .app-footer .footer-content .credit-item .label i {
            margin-right: 4px;
        }
        
        .app-footer .footer-content .separator {
            color: #d1d5db;
            font-weight: 300;
        }
        
        .app-footer .footer-copyright {
            margin-top: 10px;
            font-size: 12px;
            color: #9ca3af;
        }
        
        .app-footer .footer-copyright i {
            color: #667eea;
            margin-right: 4px;
        }
        /* ============================================ */
        
        @media (max-width: 480px) {
            .login-container {
                padding: 30px 20px;
            }
            
            .app-footer {
                padding: 15px 20px;
            }
            
            .app-footer .footer-content {
                flex-direction: column;
                gap: 8px;
            }
            
            .app-footer .footer-content .separator {
                display: none;
            }
            
            .app-footer .footer-content .credit-item {
                font-size: 13px;
            }
        }
    </style>
</head>
<body>
    <div class="login-wrapper">
        <!-- Login Form -->
        <div class="login-container">
            <div class="login-header">
                <i class="fas fa-gymnastics"></i>
                <h1>Gymnastics Video Comparator</h1>
                <p>Sign in to access the system</p>
            </div>
            
            <?php if ($error): ?>
                <div class="alert alert-danger"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <form method="POST" autocomplete="off">
                <div class="form-group">
                    <label>Username</label>
                    <div class="input-icon">
                        <i class="fas fa-user"></i>
                        <input type="text" name="username" placeholder="Enter your username" required autocomplete="off" id="username">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Password</label>
                    <div class="input-icon">
                        <i class="fas fa-lock"></i>
                        <input type="password" name="password" placeholder="Enter your password" required autocomplete="off" id="password">
                    </div>
                </div>
                
                <button type="submit" class="btn-login">
                    <i class="fas fa-sign-in-alt"></i> Sign In
                </button>
            </form>
            
            <div class="login-footer">
                <i class="fas fa-shield-alt"></i> Secure Login
            </div>
        </div>
        
        <!-- ============================================ -->
        <!-- FOOTER - CREDITS (Centered below login form) -->
        <!-- ============================================ -->
        <footer class="app-footer">
            <div class="footer-content">
                <div class="credit-item">
                    <span class="label"><i class="fas fa-code"></i> Coded by:</span>
                    Abdelmoughitte EL KOBRA
                </div>
                <span class="separator">|</span>
                <div class="credit-item">
                    <span class="label"><i class="fas fa-user-tie"></i> Supervised by:</span>
                    Mr. Ahenjir &amp; Mme. Nadir
                </div>
            </div>
            <div class="footer-copyright">
                <i class="fas fa-copyright"></i> <?php echo date('Y'); ?> Gymnastics Video Comparator - All Rights Reserved
            </div>
        </footer>
        <!-- ============================================ -->
    </div>
    
    <script>
        
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('username').value = '';
            document.getElementById('password').value = '';
        });
    </script>
</body>
</html>