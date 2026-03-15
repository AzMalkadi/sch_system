<?php
/**
 * الصفحة الرئيسية لنظام المدرسة الذكية
 * الإصدار: 1.0
 * التاريخ: 2026-03-13
 */

// منع الوصول المباشر
define('ACCESS_ALLOWED', true);

// تشغيل عرض الأخطاء في وضع التطوير (يمكن إيقافه لاحقاً)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// تضمين الملفات الأساسية
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/conn.php';
require_once __DIR__ . '/functions.php';

// بدء الجلسة إذا لم تكن قد بدأت
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// التحقق من وجود اتصال بقاعدة البيانات
$db_check = false;
try {
    $db_check = $conn->ping();
} catch (Exception $e) {
    $db_check = false;
}

// التحقق من تثبيت النظام (وجود الجداول الأساسية)
$system_installed = false;
if ($db_check) {
    $tables = ['users', 'students', 'classes', 'subjects'];
    $all_tables_exist = true;
    foreach ($tables as $table) {
        $result = $conn->query("SHOW TABLES LIKE '$table'");
        if ($result->num_rows == 0) {
            $all_tables_exist = false;
            break;
        }
    }
    $system_installed = $all_tables_exist;
}

// إذا كان المستخدم مسجل الدخول، وجهه للوحة التحكم
if (isset($_SESSION['user_id']) && !empty($_SESSION['user_id'])) {
    if (function_exists('redirectByRole')) {
        redirectByRole();
    } else {
        // توجيه يدوي حسب الدور
        $role = $_SESSION['user_role'] ?? '';
        switch ($role) {
            case 'admin':
            case 'vice_principal':
                header('Location: admin/dashboard.php');
                break;
            case 'teacher':
                header('Location: teacher/dashboard.php');
                break;
            case 'counselor':
                header('Location: counselor/dashboard.php');
                break;
            case 'parent':
                header('Location: parent/dashboard.php');
                break;
            default:
                header('Location: login.php');
        }
        exit;
    }
}

// عرض صفحة الترحيب إذا لم يكن مسجل الدخول
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= defined('SYSTEM_NAME') ? SYSTEM_NAME : 'نظام المدرسة الذكية'; ?></title>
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
        }

        .welcome-container {
            max-width: 1200px;
            width: 100%;
        }

        .hero-section {
            background: white;
            border-radius: 20px;
            padding: 50px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.3);
            text-align: center;
            animation: fadeInUp 0.8s ease;
        }

        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .logo {
            font-size: 5em;
            color: #1e3c72;
            margin-bottom: 20px;
        }

        h1 {
            font-size: 2.5em;
            color: #1e3c72;
            margin-bottom: 15px;
        }

        .subtitle {
            font-size: 1.2em;
            color: #666;
            margin-bottom: 40px;
            max-width: 700px;
            margin-left: auto;
            margin-right: auto;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 25px;
            margin: 40px 0;
        }

        .stat-item {
            background: #f8f9fa;
            padding: 25px;
            border-radius: 15px;
            transition: transform 0.3s;
        }

        .stat-item:hover {
            transform: translateY(-10px);
            box-shadow: 0 10px 20px rgba(0,0,0,0.1);
        }

        .stat-icon {
            font-size: 3em;
            color: #00c9b7;
            margin-bottom: 15px;
        }

        .stat-number {
            font-size: 2.5em;
            font-weight: bold;
            color: #1e3c72;
        }

        .stat-label {
            color: #666;
            font-size: 1.1em;
        }

        .features-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin: 40px 0;
        }

        .feature-card {
            background: #f8f9fa;
            padding: 25px;
            border-radius: 15px;
            text-align: right;
            border-right: 4px solid #00c9b7;
        }

        .feature-icon {
            font-size: 2em;
            color: #1e3c72;
            margin-bottom: 15px;
        }

        .feature-title {
            font-size: 1.3em;
            font-weight: bold;
            color: #1e3c72;
            margin-bottom: 10px;
        }

        .feature-desc {
            color: #666;
            line-height: 1.6;
        }

        .button-group {
            display: flex;
            gap: 20px;
            justify-content: center;
            margin-top: 40px;
            flex-wrap: wrap;
        }

        .btn {
            padding: 15px 40px;
            border-radius: 50px;
            text-decoration: none;
            font-size: 1.2em;
            font-weight: 600;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 10px;
        }

        .btn-primary {
            background: #1e3c72;
            color: white;
            box-shadow: 0 5px 15px rgba(30,60,114,0.3);
        }

        .btn-primary:hover {
            background: #2a5298;
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(30,60,114,0.4);
        }

        .btn-outline {
            background: transparent;
            color: #1e3c72;
            border: 2px solid #1e3c72;
        }

        .btn-outline:hover {
            background: #1e3c72;
            color: white;
            transform: translateY(-3px);
        }

        .system-status {
            margin-top: 40px;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 10px;
            display: inline-block;
        }

        .status-badge {
            display: inline-block;
            padding: 8px 20px;
            border-radius: 50px;
            font-weight: 600;
        }

        .status-success {
            background: #d4edda;
            color: #155724;
        }

        .status-error {
            background: #f8d7da;
            color: #721c24;
        }

        .footer {
            margin-top: 40px;
            color: white;
            text-align: center;
        }

        .footer a {
            color: #00c9b7;
            text-decoration: none;
        }

        .footer a:hover {
            text-decoration: underline;
        }

        @media (max-width: 768px) {
            .hero-section {
                padding: 30px;
            }
            
            h1 {
                font-size: 2em;
            }
            
            .btn {
                padding: 12px 25px;
                font-size: 1em;
            }
        }
    </style>
</head>
<body>
    <div class="welcome-container">
        <div class="hero-section">
            <!-- الشعار -->
            <div class="logo">
                <i class="fas fa-school"></i>
            </div>

            <!-- العنوان -->
            <h1><?= defined('SYSTEM_NAME') ? SYSTEM_NAME : 'نظام المدرسة الذكية'; ?></h1>
            
            <!-- الوصف -->
            <div class="subtitle">
                نظام متكامل لإدارة الحضور والغياب، متابعة السلوك، التواصل مع أولياء الأمور، 
                وإعداد التقارير المتقدمة. صمم خصيصاً لتلبية احتياجات المدارس السعودية.
            </div>

            <!-- إحصائيات سريعة (إذا كانت قاعدة البيانات متصلة) -->
            <?php if ($db_check && $system_installed): 
                $students_count = $conn->query("SELECT COUNT(*) as cnt FROM students WHERE is_active = 1")->fetch_assoc()['cnt'] ?? 0;
                $teachers_count = $conn->query("SELECT COUNT(*) as cnt FROM users WHERE Primary_Role = 'teacher' AND is_active = 1")->fetch_assoc()['cnt'] ?? 0;
                $classes_count = $conn->query("SELECT COUNT(*) as cnt FROM classes WHERE is_active = 1")->fetch_assoc()['cnt'] ?? 0;
                $today = date('Y-m-d');
                $attendance_today = $conn->query("SELECT COUNT(DISTINCT Schedule_ID) as cnt FROM attendance_log WHERE Date = '$today'")->fetch_assoc()['cnt'] ?? 0;
            ?>
                <div class="stats-grid">
                    <div class="stat-item">
                        <div class="stat-icon"><i class="fas fa-user-graduate"></i></div>
                        <div class="stat-number"><?= number_format($students_count); ?></div>
                        <div class="stat-label">طالب نشط</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-icon"><i class="fas fa-chalkboard-teacher"></i></div>
                        <div class="stat-number"><?= number_format($teachers_count); ?></div>
                        <div class="stat-label">معلم</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-icon"><i class="fas fa-door-open"></i></div>
                        <div class="stat-number"><?= number_format($classes_count); ?></div>
                        <div class="stat-label">فصل دراسي</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-icon"><i class="fas fa-calendar-check"></i></div>
                        <div class="stat-number"><?= number_format($attendance_today); ?></div>
                        <div class="stat-label">حصة محضرة اليوم</div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- المميزات -->
            <div class="features-grid">
                <div class="feature-card">
                    <div class="feature-icon"><i class="fas fa-check-circle"></i></div>
                    <div class="feature-title">تحضير إلكتروني</div>
                    <div class="feature-desc">تسجيل حضور وغياب الطلاب بسهولة مع دعم رفع الشواهد وإنشاء الإحالات تلقائياً</div>
                </div>
                <div class="feature-card">
                    <div class="feature-icon"><i class="fas fa-calendar-alt"></i></div>
                    <div class="feature-title">جدول ذكي</div>
                    <div class="feature-desc">جدول دراسي يتكيف مع المواسم (الشتوي، الصيفي، رمضان) ويحسب الأوقات تلقائياً</div>
                </div>
                <div class="feature-card">
                    <div class="feature-icon"><i class="fas fa-chart-bar"></i></div>
                    <div class="feature-title">تقارير متقدمة</div>
                    <div class="feature-desc">تقارير شاملة عن الحضور، السلوك، وأداء الطلاب مع إمكانية التصدير إلى CSV</div>
                </div>
                <div class="feature-card">
                    <div class="feature-icon"><i class="fas fa-robot"></i></div>
                    <div class="feature-title">مساعد ذكي</div>
                    <div class="feature-desc">تنبيهات ذكية عن أنماط السلوك وإقتراحات للمتابعة المبكرة</div>
                </div>
            </div>

            <!-- حالة النظام -->
            <div class="system-status">
                <?php if (!$db_check): ?>
                    <span class="status-badge status-error">
                        <i class="fas fa-exclamation-triangle"></i> قاعدة البيانات غير متصلة
                    </span>
                    <p style="margin-top: 10px; color: #666;">
                        يرجى التحقق من إعدادات الاتصال في ملف <code>config.php</code>
                    </p>
                <?php elseif (!$system_installed): ?>
                    <span class="status-badge status-error">
                        <i class="fas fa-database"></i> النظام غير مثبت
                    </span>
                    <p style="margin-top: 10px; color: #666;">
                        يرجى تشغيل ملف <a href="install.php?run=install" style="color: #1e3c72; font-weight: bold;">install.php</a> لتثبيت النظام
                    </p>
                <?php else: ?>
                    <span class="status-badge status-success">
                        <i class="fas fa-check-circle"></i> النظام يعمل بكفاءة
                    </span>
                <?php endif; ?>
            </div>

            <!-- أزرار الإجراءات -->
            <div class="button-group">
                <a href="login.php" class="btn btn-primary">
                    <i class="fas fa-sign-in-alt"></i> تسجيل الدخول
                </a>
                <?php if (!$system_installed): ?>
                    <a href="install.php?run=install" class="btn btn-outline">
                        <i class="fas fa-download"></i> تثبيت النظام
                    </a>
                <?php endif; ?>
            </div>

            <!-- معلومات الاتصال -->
            <div style="margin-top: 30px; color: #999; font-size: 0.9em;">
                <i class="fas fa-code"></i> الإصدار <?= defined('SYSTEM_VERSION') ? SYSTEM_VERSION : '7.6'; ?> | 
                <i class="fas fa-user"></i> إعداد: أبو معاذ (عبدالعزيز ملكدي)
            </div>
        </div>

        <!-- الفوتر -->
        <div class="footer">
            &copy; <?= date('Y'); ?> <?= defined('SYSTEM_NAME') ? SYSTEM_NAME : 'نظام المدرسة الذكية'; ?>. جميع الحقوق محفوظة
        </div>
    </div>
</body>
</html>