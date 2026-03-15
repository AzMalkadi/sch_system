<?php
/**
 * ملف الإعدادات الرئيسي - Config File
 * الإصدار: 7.6 (نسخة ديناميكية بالكامل)
 * التاريخ: 13 مارس 2026
 */

// منع الوصول المباشر
if (!defined('ACCESS_ALLOWED')) {
    define('ACCESS_ALLOWED', true);
}

// ============================================
// إعدادات قاعدة البيانات
// ============================================
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'school_system');

// ============================================
// المسار الديناميكي - يعمل مع أي اسم مجلد وأي سيرفر
// ============================================

/**
 * تحديد رابط الموقع الأساسي تلقائياً
 */
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
$host = $_SERVER['HTTP_HOST'];

// الحصول على المسار الحالي
$current_script = $_SERVER['SCRIPT_NAME'];
$current_dir = dirname($current_script);

// إذا كنا في مجلد فرعي (admin, teacher, etc.)، نذهب للأعلى مستوى واحد
$base_dir = $current_dir;
$subfolders = ['admin', 'teacher', 'counselor', 'parent', 'includes'];

foreach ($subfolders as $folder) {
    if (basename($current_dir) == $folder) {
        $base_dir = dirname($current_dir);
        break;
    }
}

// تنظيف المسار
$base_dir = rtrim($base_dir, '/');
if (empty($base_dir) || $base_dir == '.' || $base_dir == '\\') {
    $base_dir = '';
}

define('SITE_URL', $protocol . $host . $base_dir . '/');

// ============================================
// المسار الفيزيائي للنظام (للتعامل مع الملفات)
// ============================================
define('BASE_PATH', str_replace('\\', '/', realpath(__DIR__)) . '/');

// ============================================
// تعريف أسماء الجداول
// ============================================
define('TBL_USERS', 'users');
define('TBL_STUDENTS', 'students');
define('TBL_CLASSES', 'classes');
define('TBL_SUBJECTS', 'subjects');
define('TBL_TEACHING_ASSIGNMENTS', 'teaching_assignments');
define('TBL_SCHEDULES', 'schedules');
define('TBL_ATTENDANCE_LOG', 'attendance_log');
define('TBL_ATTENDANCE_SETTINGS', 'attendance_settings');
define('TBL_SUBSTITUTION_LOG', 'substitution_log');
define('TBL_REFERRALS', 'referrals');
define('TBL_GRADE_LEVELS', 'grade_levels');
define('TBL_SEASONS', 'seasons');
define('TBL_DURATION_SETTINGS', 'duration_settings');
define('TBL_TERMS', 'terms');
define('TBL_SCHEDULE_TEMPLATES', 'schedule_templates');
define('TBL_SCHEDULE_DETAILS', 'schedule_details');
define('TBL_ACADEMIC_CALENDAR', 'academic_calendar');
define('TBL_FINAL_GRADES', 'final_grades');
define('TBL_CONVERSATIONS', 'conversations');
define('TBL_CONVERSATION_PARTICIPANTS', 'conversation_participants');
define('TBL_MESSAGES', 'messages');
define('TBL_MESSAGE_ATTACHMENTS', 'message_attachments');
define('TBL_READ_RECEIPTS', 'read_receipts');
define('TBL_EVIDENCE', 'evidence');
define('TBL_EVIDENCE_VISIBILITY', 'evidence_visibility');
define('TBL_SMART_ALERTS', 'smart_alerts');
define('TBL_BEHAVIOR_PATTERNS', 'behavior_patterns');
define('TBL_ACTIVITY_LOG', 'activity_log');

// ============================================
// إعدادات النظام العامة
// ============================================
define('SYSTEM_NAME', 'نظام المدرسة الذكية');
define('SYSTEM_VERSION', '7.6');
define('TIMEZONE', 'Asia/Riyadh');

// ============================================
// إعدادات الصلاحيات
// ============================================
define('ROLE_ADMIN', 'admin');
define('ROLE_VICE', 'vice_principal');
define('ROLE_TEACHER', 'teacher');
define('ROLE_PARENT', 'parent');
define('ROLE_MAINTENANCE', 'maintenance');
define('ROLE_COUNSELOR', 'counselor');
define('TBL_SYSTEM_SETTINGS', 'system_settings');
// ============================================
// إعدادات الملفات
// ============================================
define('MAX_FILE_SIZE', 5242880); // 5MB
define('ALLOWED_EXTENSIONS', 'jpg,jpeg,png,pdf,doc,docx,mp3,mp4');

// ============================================
// مسارات المجلدات (فيزيائية)
// ============================================
define('UPLOAD_PATH', BASE_PATH . 'uploads/');
define('EVIDENCE_PATH', UPLOAD_PATH . 'evidence/');
define('PROFILE_PATH', UPLOAD_PATH . 'profiles/');

// إنشاء المجلدات إذا لم تكن موجودة
if (!is_dir(UPLOAD_PATH)) { mkdir(UPLOAD_PATH, 0755, true); }
if (!is_dir(EVIDENCE_PATH)) { mkdir(EVIDENCE_PATH, 0755, true); }
if (!is_dir(PROFILE_PATH)) { mkdir(PROFILE_PATH, 0755, true); }

// تعيين المنطقة الزمنية
date_default_timezone_set(TIMEZONE);

// بدء الجلسة إذا لم تبدأ
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>