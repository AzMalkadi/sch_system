<?php
/**
 * صفحة تسجيل الدخول - Login Page
 * الإصدار: 2.0 (مع دعم الكوكيز وتذكرني)
 * التاريخ: 13 مارس 2026
 */

// تعريف الثابت مرة واحدة فقط
if (!defined('ACCESS_ALLOWED')) {
    define('ACCESS_ALLOWED', true);
}

// ترتيب التضمين مهم جداً!
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/conn.php';
require_once __DIR__ . '/functions.php';

// بدء الجلسة إذا لم تبدأ
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// إذا كان المستخدم مسجل دخوله بالفعل
if (isset($_SESSION['user_id']) && !empty($_SESSION['user_id'])) {
    // توجيه حسب الدور
    if (isset($_SESSION['user_role'])) {
        switch ($_SESSION['user_role']) {
            case 'admin':
            case 'vice_principal':
                redirectTo('admin/dashboard.php');
                break;
            case 'teacher':
                redirectTo('teacher/dashboard.php');
                break;
            case 'counselor':
                redirectTo('counselor/dashboard.php');
                break;
            case 'parent':
                redirectTo('parent/dashboard.php');
                break;
            case 'maintenance':
                redirectTo('maintenance/dashboard.php');
                break;
            default:
                redirectTo('admin/dashboard.php');
        }
        exit();
    }
}

// التحقق من وجود كوكيز تذكرني
$remembered_username = '';
if (isset($_COOKIE['remember_username']) && !empty($_COOKIE['remember_username'])) {
    $remembered_username = htmlspecialchars($_COOKIE['remember_username']);
}

$error = '';
$success = '';

// معالجة نموذج تسجيل الدخول
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = isset($_POST['username']) ? trim($_POST['username']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    $remember = isset($_POST['remember']) ? true : false;
    
    if (empty($username) || empty($password)) {
        $error = 'الرجاء إدخال اسم المستخدم وكلمة المرور';
    } else {
        // البحث عن المستخدم
        $stmt = $conn->prepare("
            SELECT User_ID, Full_Name, Username, Password, Primary_Role, Secondary_Role, is_active 
            FROM users 
            WHERE Username = ? OR Email = ?
        ");
        $stmt->bind_param("ss", $username, $username);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows == 1) {
            $user = $result->fetch_assoc();
            
            // التحقق من كلمة المرور
            if (password_verify($password, $user['Password'])) {
                // التحقق من أن الحساب نشط
                if (!$user['is_active']) {
                    $error = 'هذا الحساب غير نشط، الرجاء التواصل مع الإدارة';
                } else {
                    // تسجيل الدخول ناجح
                    $_SESSION['user_id'] = $user['User_ID'];
                    $_SESSION['user_name'] = $user['Full_Name'];
                    $_SESSION['username'] = $user['Username'];
                    $_SESSION['user_role'] = $user['Primary_Role'];
                    $_SESSION['secondary_role'] = $user['Secondary_Role'];
                    $_SESSION['active_role'] = $user['Primary_Role']; // الدور النشط الافتراضي
                    $_SESSION['login_time'] = time();
                    
                    // تحديث آخر دخول
                    $update = $conn->prepare("UPDATE users SET Last_Login = NOW() WHERE User_ID = ?");
                    $update->bind_param("i", $user['User_ID']);
                    $update->execute();
                    
                    // معالجة خاصية "تذكرني"
                    if ($remember) {
                        // تخزين اسم المستخدم في كوكيز لمدة 30 يوم
                        setcookie('remember_username', $username, time() + (86400 * 30), '/'); // 30 يوم
                        
                        // يمكن إضافة كوكيز للتذكر الكامل (اختياري - للأمان المتقدم)
                        // $token = bin2hex(random_bytes(32));
                        // تخزين token في قاعدة البيانات مع user_id
                        // setcookie('remember_token', $token, time() + (86400 * 30), '/', '', true, true);
                    } else {
                        // إذا لم يختر تذكرني، نحذف الكوكيز إذا كانت موجودة
                        if (isset($_COOKIE['remember_username'])) {
                            setcookie('remember_username', '', time() - 3600, '/');
                        }
                    }
                    
                    // تسجيل النشاط
                    if (function_exists('logAct')) {
                        logAct('login', 'تسجيل دخول ناجح');
                    }
                    
                    // توجيه حسب الدور
                    switch ($user['Primary_Role']) {
                        case 'admin':
                        case 'vice_principal':
                            redirectTo('admin/dashboard.php');
                            break;
                        case 'teacher':
                            redirectTo('teacher/dashboard.php');
                            break;
                        case 'counselor':
                            redirectTo('counselor/dashboard.php');
                            break;
                        case 'parent':
                            redirectTo('parent/dashboard.php');
                            break;
                        case 'maintenance':
                            redirectTo('maintenance/dashboard.php');
                            break;
                        default:
                            redirectTo('admin/dashboard.php');
                    }
                    exit();
                }
            } else {
                $error = 'كلمة المرور غير صحيحة';
                if (function_exists('logAct')) {
                    logAct('login_failed', 'محاولة دخول فاشلة - كلمة مرور خاطئة');
                }
            }
        } else {
            $error = 'اسم المستخدم غير موجود';
            if (function_exists('logAct')) {
                logAct('login_failed', 'محاولة دخول فاشلة - اسم مستخدم غير موجود');
            }
        }
    }
}

// الحصول على اسم المدرسة من الإعدادات
$school_name = function_exists('getSetting') ? getSetting('school_name', 'نظام المدرسة الذكية') : 'نظام المدرسة الذكية';
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تسجيل الدخول - <?php echo $school_name; ?></title>
    
    <!-- Font Awesome للأيقونات -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, sans-serif;
        }
        
        body {
            background: linear-gradient(135deg, #1e3c72, #2a5298);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            position: relative;
            overflow-x: hidden;
        }
        
        /* خلفية متحركة */
        .wave {
            position: absolute;
            bottom: 0;
            left: 0;
            width: 100%;
            height: 100px;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1440 320"><path fill="%23ffffff" fill-opacity="0.1" d="M0,96L48,112C96,128,192,160,288,160C384,160,480,128,576,122.7C672,117,768,139,864,154.7C960,171,1056,181,1152,170.7C1248,160,1344,128,1392,112L1440,96L1440,320L1392,320C1344,320,1248,320,1152,320C1056,320,960,320,864,320C768,320,672,320,576,320C480,320,384,320,288,320C192,320,96,320,48,320L0,320Z"></path></svg>') no-repeat bottom;
            background-size: cover;
            z-index: 0;
        }
        
        .login-container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.3);
            width: 100%;
            max-width: 450px;
            overflow: hidden;
            animation: slideUp 0.5s ease;
            position: relative;
            z-index: 1;
        }
        
        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .login-header {
            background: linear-gradient(135deg, #1e3c72, #2a5298);
            color: white;
            padding: 40px 30px;
            text-align: center;
            border-bottom: 4px solid #00c9b7;
        }
        
        .login-header .logo {
            font-size: 3.5em;
            margin-bottom: 15px;
            color: #00c9b7;
            text-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }
        
        .login-header h1 {
            font-size: 1.8em;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .login-header p {
            opacity: 0.9;
            font-size: 0.95em;
        }
        
        .login-header .version {
            display: inline-block;
            background: #00c9b7;
            color: #1e3c72;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 0.8em;
            font-weight: bold;
            margin-top: 15px;
        }
        
        .login-body {
            padding: 40px 30px;
            background: white;
        }
        
        .error-message {
            background: #f8d7da;
            color: #721c24;
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-right: 4px solid #dc3545;
            font-size: 0.95em;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .success-message {
            background: #d4edda;
            color: #155724;
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-right: 4px solid #28a745;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .form-group {
            margin-bottom: 25px;
            position: relative;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #1e3c72;
            font-weight: 600;
            font-size: 0.95em;
        }
        
        .input-group {
            position: relative;
            display: flex;
            align-items: center;
        }
        
        .input-group i {
            position: absolute;
            right: 15px;
            color: #999;
            font-size: 1.1em;
            z-index: 1;
        }
        
        .input-group input {
            width: 100%;
            padding: 15px 45px 15px 45px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 1em;
            transition: all 0.3s ease;
            background: #f8f9fa;
        }
        
        .input-group input:focus {
            border-color: #00c9b7;
            outline: none;
            box-shadow: 0 0 0 3px rgba(0,201,183,0.1);
            background: white;
        }
        
        .toggle-password {
            position: absolute;
            left: 15px;
            color: #999;
            cursor: pointer;
            font-size: 1.1em;
            z-index: 1;
            transition: color 0.3s;
        }
        
        .toggle-password:hover {
            color: #1e3c72;
        }
        
        .form-options {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
        }
        
        .remember-me {
            display: flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            color: #666;
            font-size: 0.95em;
        }
        
        .remember-me input[type="checkbox"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
            accent-color: #1e3c72;
        }
        
        .forgot-password a {
            color: #1e3c72;
            text-decoration: none;
            font-size: 0.9em;
            transition: color 0.3s;
        }
        
        .forgot-password a:hover {
            color: #00c9b7;
            text-decoration: underline;
        }
        
        .btn-login {
            width: 100%;
            background: linear-gradient(135deg, #1e3c72, #2a5298);
            color: white;
            border: none;
            padding: 15px;
            border-radius: 10px;
            font-size: 1.1em;
            font-weight: bold;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }
        
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
            background: linear-gradient(135deg, #2a5298, #1e3c72);
        }
        
        .btn-login i {
            font-size: 1.2em;
        }
        
        .login-footer {
            text-align: center;
            padding: 20px;
            background: #f8f9fa;
            border-top: 1px solid #dee2e6;
            color: #6c757d;
            font-size: 0.85em;
        }
        
        .demo-info {
            margin-top: 25px;
            padding: 15px;
            background: #e2f0fd;
            border-radius: 10px;
            font-size: 0.9em;
            border-right: 4px solid #1e3c72;
        }
        
        .demo-info p {
            margin: 8px 0;
            color: #1e3c72;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .demo-info i {
            color: #00c9b7;
            width: 20px;
        }
        
        .role-badge {
            display: inline-block;
            background: #1e3c72;
            color: white;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 0.8em;
            margin: 2px 0;
        }
        
        .system-status {
            margin-top: 15px;
            padding: 10px;
            border-radius: 8px;
            font-size: 0.9em;
            text-align: center;
        }
        
        .status-success {
            background: #d4edda;
            color: #155724;
        }
        
        .status-error {
            background: #f8d7da;
            color: #721c24;
        }
        
        @media (max-width: 480px) {
            .login-header {
                padding: 30px 20px;
            }
            
            .login-body {
                padding: 30px 20px;
            }
            
            .form-options {
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
            }
        }
    </style>
</head>
<body>
    <div class="wave"></div>
    
    <div class="login-container">
        <div class="login-header">
            <div class="logo">
                <i class="fas fa-school"></i>
            </div>
            <h1><?php echo $school_name; ?></h1>
            <p>نظام إدارة التحضير والسلوك والتواصل</p>
            <span class="version">الإصدار <?php echo defined('SYSTEM_VERSION') ? SYSTEM_VERSION : '7.7'; ?></span>
        </div>
        
        <div class="login-body">
            <?php if ($error): ?>
                <div class="error-message">
                    <i class="fas fa-exclamation-circle"></i>
                    <?php echo $error ?>
                </div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="success-message">
                    <i class="fas fa-check-circle"></i>
                    <?php echo $success ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="" id="loginForm">
                <div class="form-group">
                    <label>
                        <i class="fas fa-user"></i>
                        اسم المستخدم أو البريد الإلكتروني
                    </label>
                    <div class="input-group">
                        <i class="fas fa-user"></i>
                        <input type="text" name="username" id="username" required 
                               value="<?php echo $remembered_username; ?>"
                               placeholder="أدخل اسم المستخدم"
                               autocomplete="username">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>
                        <i class="fas fa-lock"></i>
                        كلمة المرور
                    </label>
                    <div class="input-group">
                        <i class="fas fa-lock"></i>
                        <input type="password" name="password" id="password" required 
                               placeholder="أدخل كلمة المرور"
                               autocomplete="current-password">
                        <i class="fas fa-eye toggle-password" id="togglePassword" title="إظهار/إخفاء كلمة المرور"></i>
                    </div>
                </div>
                
                <div class="form-options">
                    <label class="remember-me">
                        <input type="checkbox" name="remember" id="remember" 
                               <?php echo $remembered_username ? 'checked' : '' ?>>
                        <i class="far fa-check-circle"></i>
                        تذكرني
                    </label>
                    
                    <div class="forgot-password">
                        <a href="forgot_password.php">
                            <i class="fas fa-key"></i>
                            نسيت كلمة المرور؟
                        </a>
                    </div>
                </div>
                
                <button type="submit" class="btn-login">
                    <i class="fas fa-sign-in-alt"></i>
                    تسجيل الدخول
                </button>
            </form>
            
            <div class="demo-info">
                <p><i class="fas fa-info-circle"></i> <strong>بيانات الدخول التجريبية:</strong></p>
                <p><i class="fas fa-user-shield"></i> <span class="role-badge">مدير</span> admin / admin123</p>
                <p><i class="fas fa-chalkboard-teacher"></i> <span class="role-badge">معلم</span> teacher / teacher123</p>
                <p><i class="fas fa-users"></i> <span class="role-badge">ولي أمر</span> parent / parent123</p>
                <p><i class="fas fa-hand-holding-heart"></i> <span class="role-badge">مرشد</span> counselor / counselor123</p>
                <p style="font-size:0.8em; margin-top:8px; color:#666;">
                    <i class="fas fa-exclamation-triangle" style="color:#ffc107;"></i>
                    يُرجى تغيير كلمة المرور بعد أول دخول
                </p>
            </div>
            
            <?php
            // التحقق من اتصال قاعدة البيانات
            if (isset($conn) && $conn) {
                echo '<div class="system-status status-success">';
                echo '<i class="fas fa-check-circle"></i> قاعدة البيانات متصلة';
                echo '</div>';
            } else {
                echo '<div class="system-status status-error">';
                echo '<i class="fas fa-exclamation-triangle"></i> قاعدة البيانات غير متصلة';
                echo '</div>';
            }
            ?>
        </div>
        
        <div class="login-footer">
            <i class="far fa-copyright"></i> <?php echo date('Y') ?> <?php echo $school_name; ?>. جميع الحقوق محفوظة
        </div>
    </div>
    
    <script>
        // إظهار/إخفاء كلمة المرور
        const togglePassword = document.getElementById('togglePassword');
        const passwordInput = document.getElementById('password');
        
        togglePassword.addEventListener('click', function() {
            // تبديل نوع الحقل
            const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordInput.setAttribute('type', type);
            
            // تبديل الأيقونة
            this.classList.toggle('fa-eye');
            this.classList.toggle('fa-eye-slash');
        });
        
        // التحقق من صحة النموذج قبل الإرسال
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            const username = document.getElementById('username').value.trim();
            const password = document.getElementById('password').value.trim();
            
            if (username === '' || password === '') {
                e.preventDefault();
                alert('الرجاء إدخال اسم المستخدم وكلمة المرور');
            }
        });
        
        // إخفاء رسائل النجاح/الخطأ بعد 5 ثوان
        setTimeout(function() {
            const messages = document.querySelectorAll('.error-message, .success-message');
            messages.forEach(msg => {
                msg.style.transition = 'opacity 1s';
                msg.style.opacity = '0';
                setTimeout(() => {
                    if (msg.parentNode) msg.remove();
                }, 1000);
            });
        }, 5000);
        
        // إضافة تأثيرات حركية بسيطة
        document.querySelectorAll('.input-group input').forEach(input => {
            input.addEventListener('focus', function() {
                this.parentElement.style.transform = 'scale(1.02)';
            });
            
            input.addEventListener('blur', function() {
                this.parentElement.style.transform = 'scale(1)';
            });
        });
    </script>
</body>
</html>