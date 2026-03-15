<?php
/**
 * ملف التحقق من الجلسة والصلاحيات - Authentication File
 * الإصدار: 2.0
 * التاريخ: 2026-03-09
 */

// منع الوصول المباشر
if (!defined('ACCESS_ALLOWED')) {
    define('ACCESS_ALLOWED', true);
}

// تضمين الملفات الأساسية - الترتيب مهم!
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/conn.php';
require_once __DIR__ . '/functions.php'; // جميع الدوال هنا

/**
 * التحقق من تسجيل الدخول
 */
function checkLogin() {
    if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {
        redirect('login.php');
        return false;
    }
    return true;
}

/**
 * التحقق من صلاحية محددة
 */
function checkRole($required_role) {
    checkLogin();
    
    $user_role = $_SESSION['user_role'] ?? '';
    $secondary_role = $_SESSION['secondary_role'] ?? '';
    
    if ($user_role == $required_role || $secondary_role == $required_role) {
        return true;
    }
    
    // إذا كان المطلوب أدوار متعددة
    if (is_array($required_role)) {
        foreach ($required_role as $role) {
            if ($user_role == $role || $secondary_role == $role) {
                return true;
            }
        }
    }
    
    // صفحة خطأ الصلاحية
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
    // تسجيل آخر نشاط باستخدام الدالة من functions.php
    if (isset($_SESSION['user_id'])) {
        logActivity('logout', 'تسجيل خروج');
    }
    
    // مسح الجلسة
    $_SESSION = array();
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    session_destroy();
    
    redirect('login.php');
}

/**
 * إعادة توجيه حسب الدور
 */
function redirectByRole() {
    $user_role = $_SESSION['user_role'] ?? '';
    
    switch ($user_role) {
        case 'admin':
        case 'vice_principal':
            redirect('admin/dashboard.php');
            break;
        case 'teacher':
            redirect('teacher/dashboard.php');
            break;
        case 'counselor':
            redirect('counselor/dashboard.php');
            break;
        case 'parent':
            redirect('parent/dashboard.php');
            break;
        case 'maintenance':
            redirect('maintenance/dashboard.php');
            break;
        default:
            redirect('login.php');
    }
}

/**
 * التحقق من أن المستخدم هو صاحب الصلاحية على طالب معين
 */
function canAccessStudent($student_id) {
    $user = getCurrentUser(); // هذه الدالة موجودة في functions.php
    if (!$user) return false;
    
    // المدير والوكيل والمرشد يمكنهم الوصول للكل
    if (in_array($user['Primary_Role'], ['admin', 'vice_principal', 'counselor'])) {
        return true;
    }
    
    // المعلم: هل الطالب في فصله؟
    if ($user['Primary_Role'] == 'teacher') {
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
    
    // ولي الأمر: هل الطالب ابنه؟
    if ($user['Primary_Role'] == 'parent') {
        global $conn;
        $stmt = $conn->prepare("
            SELECT COUNT(*) as count FROM " . TBL_STUDENTS . " 
            WHERE Guardian_Mobile = (SELECT Mobile FROM " . TBL_USERS . " WHERE User_ID = ?)
            AND Student_ID = ?
        ");
        $stmt->bind_param("ii", $user['User_ID'], $student_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        return $row['count'] > 0;
    }
    
    return false;
}

?>