<?php
/**
 * الهيدر الذكي مع أزرار وإخفاء الشريط الجانبي
 * الإصدار: 7.6 (مع روابط ديناميكية)
 */

if (!defined('ACCESS_ALLOWED')) {
    define('ACCESS_ALLOWED', true);
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// التأكد من وجود الدوال المساعدة
if (!function_exists('url')) {
    require_once __DIR__ . '/../functions.php';
}

// =============================================================================
// جلب بيانات المستخدم
// =============================================================================

$current_user = null;
$user_role = '';
$secondary_role = '';

if (isset($_SESSION['user_id'])) {
    $current_user = currentUser();
    $user_role = $_SESSION['user_role'] ?? '';
    $secondary_role = $_SESSION['secondary_role'] ?? '';
}

// =============================================================================
// معالجة إخفاء القائمة الجانبية
// =============================================================================

$sidebar_hidden = isset($_SESSION['sidebar_hidden']) && $_SESSION['sidebar_hidden'] ? true : false;

if (isset($_GET['toggle_sidebar'])) {
    $_SESSION['sidebar_hidden'] = !$sidebar_hidden;
    $redirect_url = str_replace('?toggle_sidebar=1', '', $_SERVER['REQUEST_URI']);
    header("Location: $redirect_url");
    exit;
}

// =============================================================================
// معالجة تبديل الدور
// =============================================================================

if (isset($_GET['switch_role']) && !empty($_GET['switch_role'])) {
    $new_role = $_GET['switch_role'];
    
    $has_role = ($new_role == $user_role) || ($new_role == $secondary_role);
    
    if ($has_role && function_exists('redirectTo')) {
        $_SESSION['active_role'] = $new_role;
        
        switch ($new_role) {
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
        }
    }
}

// =============================================================================
// تحديد الدور النشط
// =============================================================================

$active_role = $_SESSION['active_role'] ?? $user_role;
$current_page = basename($_SERVER['PHP_SELF']);

// =============================================================================
// تعريف أزرار التنقل
// =============================================================================

$nav_buttons = [];

if ($active_role == 'admin' || $active_role == 'vice_principal') {
    $nav_buttons = [
        ['url' => 'admin/dashboard.php', 'icon' => 'fas fa-tachometer-alt', 'title' => 'الرئيسية'],
        ['url' => 'admin/students.php', 'icon' => 'fas fa-user-graduate', 'title' => 'الطلاب'],
        ['url' => 'admin/teachers.php', 'icon' => 'fas fa-chalkboard-teacher', 'title' => 'المعلمين'],
        ['url' => 'admin/classes.php', 'icon' => 'fas fa-door-open', 'title' => 'الفصول'],
        ['url' => 'admin/subjects.php', 'icon' => 'fas fa-book', 'title' => 'المواد'],
        ['url' => 'admin/assignments.php', 'icon' => 'fas fa-tasks', 'title' => 'الإسنادات'],
        ['url' => 'admin/schedule.php', 'icon' => 'fas fa-calendar-alt', 'title' => 'الجدول'],
        ['url' => 'admin/substitutions.php', 'icon' => 'fas fa-exchange-alt', 'title' => 'الانتظار'],
        ['url' => 'admin/referrals.php', 'icon' => 'fas fa-exclamation-circle', 'title' => 'الإحالات'],
        ['url' => 'admin/reports.php', 'icon' => 'fas fa-chart-bar', 'title' => 'التقارير'],
        ['url' => 'admin/notifications.php', 'icon' => 'fas fa-bell', 'title' => 'الإشعارات'],
        ['url' => 'admin/settings.php', 'icon' => 'fas fa-cog', 'title' => 'الإعدادات']
    ];
} elseif ($active_role == 'teacher') {
    $nav_buttons = [
        ['url' => 'teacher/dashboard.php', 'icon' => 'fas fa-tachometer-alt', 'title' => 'الرئيسية'],
        ['url' => 'teacher/attendance.php', 'icon' => 'fas fa-check-circle', 'title' => 'تحضير'],
        ['url' => 'teacher/schedule.php', 'icon' => 'fas fa-calendar-alt', 'title' => 'جدولي'],
        ['url' => 'teacher/students.php', 'icon' => 'fas fa-user-graduate', 'title' => 'طلابي'],
        ['url' => 'teacher/referrals.php', 'icon' => 'fas fa-exclamation-triangle', 'title' => 'الإحالات']
    ];
} elseif ($active_role == 'counselor') {
    $nav_buttons = [
        ['url' => 'counselor/dashboard.php', 'icon' => 'fas fa-tachometer-alt', 'title' => 'الرئيسية'],
        ['url' => 'counselor/referrals.php', 'icon' => 'fas fa-hand-holding-heart', 'title' => 'الإحالات']
    ];
} elseif ($active_role == 'parent') {
    $nav_buttons = [
        ['url' => 'parent/dashboard.php', 'icon' => 'fas fa-tachometer-alt', 'title' => 'الرئيسية'],
        ['url' => 'parent/children.php', 'icon' => 'fas fa-child', 'title' => 'أبنائي']
    ];
}

// =============================================================================
// تحديد عنوان الصفحة
// =============================================================================

$page_title = $page_title ?? SYSTEM_NAME;
$section_title = $section_title ?? '';

$full_title = $page_title;
if ($section_title) {
    $full_title .= ' - ' . $section_title;
}
$full_title .= ' | ' . SYSTEM_NAME;

// =============================================================================
// الحصول على عدد الإشعارات غير المقروءة
// =============================================================================

$unread_count = 0;
if (isset($_SESSION['user_id']) && function_exists('dbVal')) {
    $unread_count = dbVal("SELECT COUNT(*) FROM " . TBL_SMART_ALERTS . " WHERE Target_User_ID = ? AND Is_Read = 0", [$_SESSION['user_id']]);
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($full_title) ?></title>
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, sans-serif;
        }

        :root {
            --primary: #1e3c72;
            --secondary: #2a5298;
            --accent: #00c9b7;
            --success: #28a745;
            --danger: #dc3545;
            --warning: #ffc107;
            --info: #17a2b8;
            --light: #f8f9fa;
            --dark: #343a40;
            --border: #dee2e6;
            --header-height: 70px;
        }

        body {
            background: #f0f2f5;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        /* ===== الهيدر العلوي ===== */
        .top-header {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            height: var(--header-height);
            box-shadow: 0 2px 15px rgba(0,0,0,0.2);
            z-index: 1000;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 20px;
        }

        .logo-area {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .toggle-sidebar {
            background: rgba(255,255,255,0.1);
            border: none;
            color: white;
            font-size: 1.2em;
            width: 40px;
            height: 40px;
            border-radius: 8px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s;
        }

        .toggle-sidebar:hover {
            background: rgba(255,255,255,0.2);
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .logo i {
            font-size: 1.8em;
            color: var(--accent);
        }

        .logo h1 {
            font-size: 1.3em;
            font-weight: 600;
        }

        .logo span {
            font-size: 0.8em;
            opacity: 0.8;
            margin-right: 5px;
        }

        .user-area {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .notifications {
            position: relative;
        }

        .notifications-btn {
            background: rgba(255,255,255,0.1);
            border: none;
            color: white;
            font-size: 1.2em;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s;
        }

        .notifications-btn:hover {
            background: rgba(255,255,255,0.2);
        }

        .notifications-badge {
            position: absolute;
            top: -5px;
            right: -5px;
            background: var(--danger);
            color: white;
            font-size: 0.7em;
            padding: 2px 6px;
            border-radius: 10px;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 10px;
            background: rgba(255,255,255,0.1);
            padding: 5px 15px;
            border-radius: 30px;
            position: relative;
        }

        .user-details {
            display: flex;
            flex-direction: column;
        }

        .user-name {
            font-weight: 600;
            font-size: 0.95em;
        }

        .user-role {
            font-size: 0.8em;
            opacity: 0.8;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .user-role i {
            font-size: 0.7em;
            transition: transform 0.3s;
        }

        .user-role:hover i {
            transform: rotate(180deg);
        }

        .user-avatar {
            width: 35px;
            height: 35px;
            background: var(--accent);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 1.1em;
        }

        /* قائمة تبديل الأدوار */
        .role-switcher {
            position: absolute;
            top: 100%;
            left: 0;
            background: white;
            border-radius: 8px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.2);
            min-width: 200px;
            display: none;
            z-index: 1001;
            margin-top: 10px;
        }

        .role-switcher.show {
            display: block;
        }

        .role-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 15px;
            color: var(--dark);
            text-decoration: none;
            transition: all 0.2s;
            border-bottom: 1px solid var(--border);
        }

        .role-item:last-child {
            border-bottom: none;
        }

        .role-item:hover {
            background: var(--light);
        }

        .role-item.active {
            background: var(--accent);
            color: white;
        }

        .role-item i {
            width: 20px;
            color: var(--primary);
        }

        .role-item:hover i {
            color: var(--accent);
        }

        .role-item.active i {
            color: white;
        }

        .role-item small {
            font-size: 0.8em;
            color: #999;
        }

        .logout-btn {
            color: white;
            text-decoration: none;
            background: rgba(255,255,255,0.1);
            padding: 8px 15px;
            border-radius: 20px;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .logout-btn:hover {
            background: rgba(255,255,255,0.2);
        }

        /* ===== شريط التنقل بالأزرار ===== */
        .nav-bar {
            background: white;
            position: fixed;
            top: var(--header-height);
            left: 0;
            right: 0;
            padding: 10px 20px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            z-index: 900;
            transition: all 0.3s ease;
        }

        .nav-bar.hidden {
            transform: translateY(-100%);
        }

        .nav-buttons {
            display: flex;
            gap: 5px;
            overflow-x: auto;
            padding: 5px 0;
            scrollbar-width: thin;
            white-space: nowrap;
        }

        .nav-buttons::-webkit-scrollbar {
            height: 5px;
        }

        .nav-buttons::-webkit-scrollbar-thumb {
            background: var(--accent);
            border-radius: 5px;
        }

        .nav-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            border-radius: 30px;
            text-decoration: none;
            color: var(--dark);
            background: #f8f9fa;
            transition: all 0.3s;
            font-size: 0.95em;
            border: 1px solid transparent;
        }

        .nav-btn:hover {
            background: var(--primary);
            color: white;
            transform: translateY(-2px);
        }

        .nav-btn.active {
            background: var(--primary);
            color: white;
            border-color: var(--accent);
        }

        .nav-btn i {
            font-size: 1.1em;
        }

        /* ===== المحتوى الرئيسي ===== */
        .main-content {
            margin-top: calc(var(--header-height) + 70px);
            padding: 20px;
            transition: margin-top 0.3s ease;
        }

        .main-content.expanded {
            margin-top: var(--header-height);
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
        }

        /* باقي التنسيقات */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            text-align: center;
            border-bottom: 4px solid var(--accent);
            transition: transform 0.3s;
        }

        .stat-card:hover {
            transform: translateY(-5px);
        }

        .card {
            background: white;
            border-radius: 10px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .card h2 {
            color: var(--primary);
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid var(--accent);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .message {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            animation: slideIn 0.3s ease;
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .success {
            background: #d4edda;
            color: #155724;
            border-right: 4px solid var(--success);
        }

        .error {
            background: #f8d7da;
            color: #721c24;
            border-right: 4px solid var(--danger);
        }

        .badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 0.8em;
            font-weight: bold;
        }

        .badge-success {
            background: #d4edda;
            color: #155724;
        }

        .badge-danger {
            background: #f8d7da;
            color: #721c24;
        }

        .badge-warning {
            background: #fff3cd;
            color: #856404;
        }

        .badge-info {
            background: #e2f0fd;
            color: var(--primary);
        }

        @media (max-width: 768px) {
            .nav-btn span {
                display: none;
            }
            
            .nav-btn i {
                font-size: 1.3em;
            }
            
            .user-info .user-details {
                display: none;
            }
            
            .logo h1 span {
                display: none;
            }
        }
    </style>
</head>
<body>
    <!-- ===== الهيدر العلوي ===== -->
    <header class="top-header">
        <div class="logo-area">
            <button class="toggle-sidebar" onclick="toggleNavBar()" title="<?= $sidebar_hidden ? 'إظهار القائمة' : 'إخفاء القائمة' ?>">
                <i class="fas <?= $sidebar_hidden ? 'fa-chevron-down' : 'fa-chevron-up' ?>"></i>
            </button>
            <div class="logo">
                <i class="fas fa-school"></i>
                <h1>
                    <?= SYSTEM_NAME ?>
                    <span>الإصدار <?= SYSTEM_VERSION ?></span>
                </h1>
            </div>
        </div>

        <?php if ($current_user): ?>
        <div class="user-area">
            <!-- زر الإشعارات -->
            <div class="notifications">
                <a href="<?= url('admin/notifications.php') ?>" class="notifications-btn">
                    <i class="fas fa-bell"></i>
                </a>
                <?php if ($unread_count > 0): ?>
                <span class="notifications-badge"><?= $unread_count ?></span>
                <?php endif; ?>
            </div>

            <!-- معلومات المستخدم -->
            <div class="user-info">
                <div class="user-details">
                    <span class="user-name"><?= htmlspecialchars($current_user['Full_Name'] ?? '') ?></span>
                    <span class="user-role" onclick="toggleRoleSwitcher()">
                        <span><?= function_exists('getRoleName') ? getRoleName($active_role) : $active_role ?></span>
                        <i class="fas fa-chevron-down"></i>
                    </span>
                </div>
                <div class="user-avatar">
                    <?= mb_substr($current_user['Full_Name'] ?? 'U', 0, 1) ?>
                </div>

                <!-- قائمة تبديل الأدوار -->
                <?php 
                $available_roles = [];
                if ($user_role) $available_roles[] = $user_role;
                if ($secondary_role) $available_roles[] = $secondary_role;
                
                if (count($available_roles) > 1): 
                ?>
                    <div class="role-switcher" id="roleSwitcher">
                        <?php foreach ($available_roles as $role): ?>
                            <a href="?switch_role=<?= $role ?>" 
                               class="role-item <?= $active_role == $role ? 'active' : '' ?>">
                                <i class="fas <?= function_exists('getRoleIcon') ? getRoleIcon($role) : 'fa-user' ?>"></i>
                                <div>
                                    <div><?= function_exists('getRoleName') ? getRoleName($role) : $role ?></div>
                                    <small><?= $role ?></small>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- زر تسجيل الخروج -->
            <a href="<?= url('logout.php') ?>" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i>
                <span>خروج</span>
            </a>
        </div>
        <?php endif; ?>
    </header>

    <!-- ===== شريط التنقل بالأزرار ===== -->
    <?php if ($current_user && !empty($nav_buttons)): ?>
    <div class="nav-bar <?= $sidebar_hidden ? 'hidden' : '' ?>" id="navBar">
        <div class="nav-buttons">
            <?php foreach ($nav_buttons as $btn): 
                $is_active = (strpos($current_page, basename($btn['url'])) !== false) ? 'active' : '';
            ?>
                <a href="<?= url($btn['url']) ?>" 
                   class="nav-btn <?= $is_active ?>">
                    <i class="<?= $btn['icon'] ?>"></i>
                    <span><?= $btn['title'] ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- ===== المحتوى الرئيسي ===== -->
    <main class="main-content <?= $sidebar_hidden ? 'expanded' : '' ?>" id="mainContent">
        <div class="container">