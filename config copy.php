<?php
/**
 * ملف الإعدادات الرئيسي - Config File
 * الإصدار: 2.0
 * التاريخ: 2026-03-09
 * إعداد: أبو معاذ
 */

// منع الوصول المباشر للملف
if (!defined('ACCESS_ALLOWED')) {
    define('ACCESS_ALLOWED', true);
}

// ============================================
// إعدادات قاعدة البيانات
// ============================================
define('DB_HOST', 'localhost');          // Host name
define('DB_USER', 'root');               // Database username
define('DB_PASS', '');                   // Database password
define('DB_NAME', 'school_system');      // Database name

// ============================================
// تعريف أسماء الجداول (لتجنب التكرار)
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
// تعريف حقول الجداول الرئيسية (اختياري)
// ============================================
define('FLD_USER_ID', 'User_ID');
define('FLD_USER_NAME', 'Full_Name');
define('FLD_USERNAME', 'Username');
define('FLD_PASSWORD', 'Password');
define('FLD_USER_ROLE', 'Primary_Role');
define('FLD_USER_SECONDARY_ROLE', 'Secondary_Role');

define('FLD_STUDENT_ID', 'Student_ID');
define('FLD_STUDENT_NAME', 'Student_Name');
define('FLD_CLASS_ID', 'Class_ID');
define('FLD_CLASS_NAME', 'Class_Name');
define('FLD_GUARDIAN_MOBILE', 'Guardian_Mobile');

// ============================================
// إعدادات النظام العامة
// ============================================
define('SYSTEM_NAME', 'نظام المدرسة الذكية');
define('SYSTEM_VERSION', '7.0.0'); // تم التحديث للإصدار الإمبراطوري
define('TIMEZONE', 'Asia/Riyadh');        // التوقيت المحلي

// ============================================
// إعدادات الصلاحيات
// ============================================
define('ROLE_ADMIN', 'admin');
define('ROLE_VICE', 'vice_principal');
define('ROLE_TEACHER', 'teacher');
define('ROLE_PARENT', 'parent');
define('ROLE_MAINTENANCE', 'maintenance');
define('ROLE_COUNSELOR', 'counselor');

// ============================================
// إعدادات الجدول الدراسي
// ============================================
define('MAX_LESSONS_PER_DAY', 7);
define('DEFAULT_LESSON_DURATION', 45);    // دقيقة

// ============================================
// إعدادات الملفات
// ============================================
define('MAX_FILE_SIZE', 5242880);          // 5MB
define('ALLOWED_EXTENSIONS', 'jpg,jpeg,png,pdf,doc,docx,mp3,mp4');

// ============================================
// مسارات المجلدات
// ============================================
define('UPLOAD_PATH', dirname(__DIR__) . '/uploads/');
define('EVIDENCE_PATH', UPLOAD_PATH . 'evidence/');
define('PROFILE_PATH', UPLOAD_PATH . 'profiles/');

// إنشاء المجلدات إذا لم تكن موجودة
if (!is_dir(UPLOAD_PATH)) {
    mkdir(UPLOAD_PATH, 0755, true);
}
if (!is_dir(EVIDENCE_PATH)) {
    mkdir(EVIDENCE_PATH, 0755, true);
}
if (!is_dir(PROFILE_PATH)) {
    mkdir(PROFILE_PATH, 0755, true);
}

// تعيين المنطقة الزمنية
date_default_timezone_set(TIMEZONE);

// بدء الجلسة إذا لم تبدأ
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// ============================================
// إعدادات تحسين الأداء
// ============================================
define('CREATE_OPTIMIZATION_INDEXES', true); // إنشاء الفهارس تلقائياً
define('SITE_URL', 'http://localhost/school_system/');
?>