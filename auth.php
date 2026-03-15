<?php
/**
 * ملف التحقق من الجلسة والصلاحيات
 * الإصدار: 7.6 (مع دعم المسارات الديناميكية)
 */

if (!defined('ACCESS_ALLOWED')) {
    define('ACCESS_ALLOWED', true);
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/conn.php';
require_once __DIR__ . '/functions.php';

// ==========================================
// معالجة تبديل الدور
// ==========================================
if (isset($_GET['switch_role']) && !empty($_GET['switch_role'])) {
    $new_role = $_GET['switch_role'];
    
    $user_role = $_SESSION['user_role'] ?? '';
    $secondary_role = $_SESSION['secondary_role'] ?? '';
    
    $has_role = ($new_role == $user_role) || ($new_role == $secondary_role);
    
    if ($has_role) {
        $_SESSION['active_role'] = $new_role;
        
        // استخدام الدالة url للتوجيه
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

/**
 * التحقق من تسجيل الدخول
 */
function checkLogin() {
    if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {
        redirectTo('login.php');
        return false;
    }
    return true;
}

/**
 * الحصول على الدور النشط
 */
function getActiveRole() {
    return $_SESSION['active_role'] ?? $_SESSION['user_role'] ?? '';
}

/**
 * التحقق من صلاحية محددة
 */
function checkRole($required_role) {
    checkLogin();
    
    $active_role = getActiveRole();
    $secondary_role = $_SESSION['secondary_role'] ?? '';
    
    if ($active_role == $required_role || $secondary_role == $required_role) {
        return true;
    }
    
    if (is_array($required_role)) {
        foreach ($required_role as $role) {
            if ($active_role == $role || $secondary_role == $role) {
                return true;
            }
        }
    }
    
    header('HTTP/1.0 403 Forbidden');
    die('⚠️ لا تملك الصلاحية للوصول إلى هذه الصفحة');
}

/**
 * التحقق من صلاحية المدير أو الوكيل
 */
function checkAdminOrVice() {
    checkRole(['admin', 'vice_principal']);
}

/**
 * التحقق من صلاحية المعلم
 */
function checkTeacher() {
    checkRole('teacher');
}

/**
 * التحقق من صلاحية المرشد
 */
function checkCounselor() {
    checkRole('counselor');
}

/**
 * التحقق من صلاحية ولي الأمر
 */
function checkParent() {
    checkRole('parent');
}

/**
 * التحقق من صلاحية مشرف الصيانة
 */
function checkMaintenance() {
    checkRole('maintenance');
}

/**
 * تسجيل الخروج
 */
function logout() {
    if (isset($_SESSION['user_id'])) {
        logAct('logout', 'تسجيل خروج');
    }
    
    $_SESSION = array();
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    session_destroy();
    
    redirectTo('login.php');
}

/**
 * إعادة توجيه حسب الدور النشط
 */
function redirectByRole() {
    $active_role = getActiveRole();
    
    switch ($active_role) {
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
            redirectTo('login.php');
    }
}

/**
 * التحقق من أن المستخدم هو صاحب الصلاحية على طالب معين
 */
function canAccessStudent($student_id) {
    $user = currentUser();
    if (!$user) return false;
    
    $active_role = getActiveRole();
    
    if (in_array($active_role, ['admin', 'vice_principal', 'counselor'])) {
        return true;
    }
    
    if ($active_role == 'teacher') {
        global $conn;
        $stmt = $conn->prepare("
            SELECT COUNT(*) as count FROM " . TBL_TEACHING_ASSIGNMENTS . " ta
            JOIN " . TBL_STUDENTS . " s ON ta.Class_ID = s.Class_ID
            WHERE ta.Teacher_ID = ? AND s.Student_ID = ?
        ");
        $stmt->bind_param("ii", $user['User_ID'], $student_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        return $row['count'] > 0;
    }
    
    if ($active_role == 'parent') {
        return dbVal("SELECT COUNT(*) FROM " . TBL_STUDENTS . " 
                      WHERE Guardian_Mobile = (SELECT Mobile FROM " . TBL_USERS . " WHERE User_ID = ?)
                      AND Student_ID = ?", [$user['User_ID'], $student_id]) > 0;
    }
    
    return false;
}


?>