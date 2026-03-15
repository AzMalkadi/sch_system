<?php
/**
 * ملف تثبيت النظام - Installation File
 * الإصدار: 1.0
 * التاريخ: 2026-03-08
 * إعداد: أبو معاذ
 * 
 * هذا الملف يقوم بإنشاء قاعدة البيانات وجميع الجداول
 * يتم تشغيله مرة واحدة فقط عند التثبيت
 */

// منع الوصول المباشر
if (!isset($_GET['run']) || $_GET['run'] != 'install') {
    die('الرجاء تشغيل ملف التثبيت عبر: install.php?run=install');
}

// إظهار الأخطاء للتثبيت فقط
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<!DOCTYPE html>
<html dir='rtl'>
<head>
    <meta charset='UTF-8'>
    <title>تثبيت نظام المدرسة الذكية</title>
    <style>
        body { font-family: Tahoma; background: #f0f2f5; padding: 20px; }
        .container { max-width: 800px; margin: 0 auto; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        h1 { color: #1e3c72; border-bottom: 2px solid #00c9b7; padding-bottom: 10px; }
        .success { background: #d4edda; color: #155724; padding: 10px; border-radius: 5px; margin: 5px 0; }
        .error { background: #f8d7da; color: #721c24; padding: 10px; border-radius: 5px; margin: 5px 0; }
        .info { background: #e2e3e5; color: #383d41; padding: 10px; border-radius: 5px; margin: 5px 0; }
        .footer { margin-top: 20px; text-align: center; color: #666; }
    </style>
</head>
<body>
<div class='container'>
    <h1>🏫 تثبيت نظام المدرسة الذكية</h1>";

// إعدادات الاتصال
$host = 'localhost';
$user = 'root';
$pass = '';
$dbname = 'school_system';

// الاتصال بدون قاعدة بيانات
$conn = new mysqli($host, $user, $pass);
if ($conn->connect_error) {
    die("<div class='error'>❌ فشل الاتصال: " . $conn->connect_error . "</div>");
}
echo "<div class='success'>✅ تم الاتصال بقاعدة البيانات بنجاح</div>";

// إنشاء قاعدة البيانات
$sql = "CREATE DATABASE IF NOT EXISTS $dbname CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";
if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ تم إنشاء قاعدة البيانات $dbname بنجاح</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء قاعدة البيانات: " . $conn->error . "</div>";
}

// اختيار قاعدة البيانات
$conn->select_db($dbname);

// ============================================
// إنشاء الجداول
// ============================================

// 1. جدول المراحل الدراسية
$sql = "CREATE TABLE IF NOT EXISTS grade_levels (
    Level_ID INT AUTO_INCREMENT PRIMARY KEY,
    Level_Name VARCHAR(20) NOT NULL,
    Min_Age INT,
    Max_Age INT,
    Has_Prayer BOOLEAN DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 1. تم إنشاء جدول المراحل (grade_levels)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول المراحل: " . $conn->error . "</div>";
}

// 2. جدول الفصول
$sql = "CREATE TABLE IF NOT EXISTS classes (
    Class_ID INT AUTO_INCREMENT PRIMARY KEY,
    Class_Name VARCHAR(20) NOT NULL,
    Grade_Level VARCHAR(20),
    Level_ID INT,
    Class_Leader_ID BIGINT,
    Room_Number VARCHAR(10),
    Capacity INT DEFAULT 30,
    is_active BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (Level_ID) REFERENCES grade_levels(Level_ID) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 2. تم إنشاء جدول الفصول (classes)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول الفصول: " . $conn->error . "</div>";
}

// 3. جدول المستخدمين
$sql = "CREATE TABLE IF NOT EXISTS users (
    User_ID BIGINT AUTO_INCREMENT PRIMARY KEY,
    Full_Name VARCHAR(100) NOT NULL,
    Username VARCHAR(50) UNIQUE NOT NULL,
    Password VARCHAR(255) NOT NULL,
    Email VARCHAR(100),
    Mobile VARCHAR(20),
    Primary_Role ENUM('admin', 'vice_principal', 'teacher', 'parent', 'maintenance', 'counselor') NOT NULL,
    Secondary_Role ENUM('vice_principal', 'counselor') NULL,
    Profile_Image VARCHAR(255),
    Last_Login DATETIME,
    is_active BOOLEAN DEFAULT TRUE,
    Created_At DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 3. تم إنشاء جدول المستخدمين (users)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول المستخدمين: " . $conn->error . "</div>";
}

// 4. جدول الطلاب
$sql = "CREATE TABLE IF NOT EXISTS students (
    Student_ID BIGINT AUTO_INCREMENT PRIMARY KEY,
    Student_Name VARCHAR(100) NOT NULL,
    madrasati_name VARCHAR(50),
    Student_Email VARCHAR(100) UNIQUE,
    Email VARCHAR(100),
    Mobile VARCHAR(20),
    Guardian_Name VARCHAR(100),
    Guardian_Mobile VARCHAR(20),
    Class_ID INT,
    is_active BOOLEAN DEFAULT TRUE,
    Created_At DATETIME DEFAULT CURRENT_TIMESTAMP,
    Updated_At DATETIME ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (Class_ID) REFERENCES classes(Class_ID) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 4. تم إنشاء جدول الطلاب (students)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول الطلاب: " . $conn->error . "</div>";
}

// 5. جدول المواد
$sql = "CREATE TABLE IF NOT EXISTS subjects (
    Subject_ID INT AUTO_INCREMENT PRIMARY KEY,
    Subject_Name VARCHAR(50) NOT NULL,
    Subject_Code VARCHAR(10),
    Department VARCHAR(50),
    is_active BOOLEAN DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 5. تم إنشاء جدول المواد (subjects)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول المواد: " . $conn->error . "</div>";
}

// 6. جدول الارتباطات التدريسية
$sql = "CREATE TABLE IF NOT EXISTS teaching_assignments (
    Assignment_ID INT AUTO_INCREMENT PRIMARY KEY,
    Teacher_ID BIGINT NOT NULL,
    Subject_ID INT NOT NULL,
    Class_ID INT NOT NULL,
    Academic_Year VARCHAR(9),
    is_active BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (Teacher_ID) REFERENCES users(User_ID) ON DELETE CASCADE,
    FOREIGN KEY (Subject_ID) REFERENCES subjects(Subject_ID) ON DELETE CASCADE,
    FOREIGN KEY (Class_ID) REFERENCES classes(Class_ID) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 6. تم إنشاء جدول الارتباطات التدريسية (teaching_assignments)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول الارتباطات: " . $conn->error . "</div>";
}

// 7. جدول المواسم
$sql = "CREATE TABLE IF NOT EXISTS seasons (
    Season_ID INT AUTO_INCREMENT PRIMARY KEY,
    Season_Name VARCHAR(20) NOT NULL,
    Start_Date DATE NOT NULL,
    End_Date DATE NOT NULL,
    Has_Assembly BOOLEAN DEFAULT TRUE,
    Is_Active BOOLEAN DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 7. تم إنشاء جدول المواسم (seasons)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول المواسم: " . $conn->error . "</div>";
}

// 8. جدول إعدادات المدة
$sql = "CREATE TABLE IF NOT EXISTS duration_settings (
    Setting_ID INT AUTO_INCREMENT PRIMARY KEY,
    Season_ID INT NOT NULL,
    Level_ID INT NOT NULL,
    Lesson_Duration INT NOT NULL,
    Break_Duration INT NOT NULL,
    Prayer_Duration INT,
    Has_Gaps BOOLEAN DEFAULT FALSE,
    Is_Default BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (Season_ID) REFERENCES seasons(Season_ID) ON DELETE CASCADE,
    FOREIGN KEY (Level_ID) REFERENCES grade_levels(Level_ID) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 8. تم إنشاء جدول إعدادات المدة (duration_settings)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول إعدادات المدة: " . $conn->error . "</div>";
}

// 9. جدول الفترات الدراسية
$sql = "CREATE TABLE IF NOT EXISTS terms (
    Term_ID INT AUTO_INCREMENT PRIMARY KEY,
    Term_Name VARCHAR(20) NOT NULL,
    Start_Date DATE NOT NULL,
    End_Date DATE NOT NULL,
    Academic_Year VARCHAR(9),
    Is_Finalized BOOLEAN DEFAULT FALSE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 9. تم إنشاء جدول الفترات (terms)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول الفترات: " . $conn->error . "</div>";
}

// 10. جدول نماذج الجدول
$sql = "CREATE TABLE IF NOT EXISTS schedule_templates (
    Template_ID INT AUTO_INCREMENT PRIMARY KEY,
    Season_ID INT NOT NULL,
    Level_ID INT NOT NULL,
    Day_of_Week ENUM('Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday') NOT NULL,
    Number_of_Lessons INT NOT NULL,
    Assembly_Time TIME,
    Is_Active BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (Season_ID) REFERENCES seasons(Season_ID) ON DELETE CASCADE,
    FOREIGN KEY (Level_ID) REFERENCES grade_levels(Level_ID) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 10. تم إنشاء جدول نماذج الجدول (schedule_templates)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول نماذج الجدول: " . $conn->error . "</div>";
}

// 11. جدول تفاصيل الجدول
$sql = "CREATE TABLE IF NOT EXISTS schedule_details (
    Detail_ID INT AUTO_INCREMENT PRIMARY KEY,
    Template_ID INT NOT NULL,
    Period_Type ENUM('assembly', 'lesson', 'break', 'prayer') NOT NULL,
    Period_Order INT NOT NULL,
    Start_Time TIME NOT NULL,
    End_Time TIME NOT NULL,
    Duration INT NOT NULL,
    FOREIGN KEY (Template_ID) REFERENCES schedule_templates(Template_ID) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 11. تم إنشاء جدول تفاصيل الجدول (schedule_details)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول تفاصيل الجدول: " . $conn->error . "</div>";
}

// 12. جدول الحصص
$sql = "CREATE TABLE IF NOT EXISTS schedules (
    Schedule_ID INT AUTO_INCREMENT PRIMARY KEY,
    Assignment_ID INT NOT NULL,
    Day_of_Week ENUM('Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday') NOT NULL,
    Lesson_Number INT NOT NULL,
    Start_Time TIME NOT NULL,
    End_Time TIME NOT NULL,
    Term_ID INT,
    Is_Official BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (Assignment_ID) REFERENCES teaching_assignments(Assignment_ID) ON DELETE CASCADE,
    FOREIGN KEY (Term_ID) REFERENCES terms(Term_ID) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 12. تم إنشاء جدول الحصص (schedules)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول الحصص: " . $conn->error . "</div>";
}

// 13. جدول إعدادات الحالات
$sql = "CREATE TABLE IF NOT EXISTS attendance_settings (
    Status_Code CHAR(1) PRIMARY KEY,
    Status_Name VARCHAR(20) NOT NULL,
    Category ENUM('present', 'absent', 'excused') NOT NULL,
    Default_Weight DECIMAL(3,1) NOT NULL,
    Icon VARCHAR(10),
    Can_Teacher_Modify BOOLEAN DEFAULT FALSE,
    Requires_Evidence BOOLEAN DEFAULT FALSE,
    Notify_Parent BOOLEAN DEFAULT FALSE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 13. تم إنشاء جدول إعدادات الحالات (attendance_settings)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول إعدادات الحالات: " . $conn->error . "</div>";
}

// 14. جدول حصص الانتظار
$sql = "CREATE TABLE IF NOT EXISTS substitution_log (
    Sub_ID INT AUTO_INCREMENT PRIMARY KEY,
    Original_Schedule_ID INT NOT NULL,
    Sub_Teacher_ID BIGINT NOT NULL,
    Sub_Date DATE NOT NULL,
    Assigned_By BIGINT NOT NULL,
    Is_Attendance_Taken BOOLEAN DEFAULT FALSE,
    Status ENUM('pending', 'completed', 'cancelled') DEFAULT 'pending',
    Notes TEXT,
    FOREIGN KEY (Original_Schedule_ID) REFERENCES schedules(Schedule_ID) ON DELETE CASCADE,
    FOREIGN KEY (Sub_Teacher_ID) REFERENCES users(User_ID) ON DELETE CASCADE,
    FOREIGN KEY (Assigned_By) REFERENCES users(User_ID) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 14. تم إنشاء جدول حصص الانتظار (substitution_log)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول حصص الانتظار: " . $conn->error . "</div>";
}

// 15. جدول سجل التحضير
$sql = "CREATE TABLE IF NOT EXISTS attendance_log (
    Log_ID BIGINT AUTO_INCREMENT PRIMARY KEY,
    Student_ID BIGINT NOT NULL,
    Schedule_ID INT NOT NULL,
    Substitution_ID INT NULL,
    Status_Code CHAR(1) NOT NULL,
    Teacher_ID BIGINT NOT NULL,
    Date DATE NOT NULL,
    Is_Excluded BOOLEAN DEFAULT FALSE,
    Exclusion_Reason ENUM('manual', 'substitution') NULL,
    Notes TEXT,
    Created_At DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (Student_ID) REFERENCES students(Student_ID) ON DELETE CASCADE,
    FOREIGN KEY (Schedule_ID) REFERENCES schedules(Schedule_ID) ON DELETE CASCADE,
    FOREIGN KEY (Substitution_ID) REFERENCES substitution_log(Sub_ID) ON DELETE SET NULL,
    FOREIGN KEY (Teacher_ID) REFERENCES users(User_ID) ON DELETE CASCADE,
    FOREIGN KEY (Status_Code) REFERENCES attendance_settings(Status_Code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 15. تم إنشاء جدول سجل التحضير (attendance_log)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول سجل التحضير: " . $conn->error . "</div>";
}

// 16. جدول الإحالات
$sql = "CREATE TABLE IF NOT EXISTS referrals (
    Referral_ID INT AUTO_INCREMENT PRIMARY KEY,
    Student_ID BIGINT NOT NULL,
    From_Teacher BIGINT NOT NULL,
    To_Role ENUM('vice_principal', 'counselor') NOT NULL,
    Reason_Code CHAR(1) NOT NULL,
    Attendance_Log_ID BIGINT,
    Status ENUM('new', 'processing', 'completed', 'closed') DEFAULT 'new',
    Teacher_Notes TEXT,
    Admin_Notes TEXT,
    Created_At DATETIME DEFAULT CURRENT_TIMESTAMP,
    Updated_At DATETIME ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (Student_ID) REFERENCES students(Student_ID) ON DELETE CASCADE,
    FOREIGN KEY (From_Teacher) REFERENCES users(User_ID) ON DELETE CASCADE,
    FOREIGN KEY (Attendance_Log_ID) REFERENCES attendance_log(Log_ID) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 16. تم إنشاء جدول الإحالات (referrals)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول الإحالات: " . $conn->error . "</div>";
}

// 17. جدول الدرجات النهائية
$sql = "CREATE TABLE IF NOT EXISTS final_grades (
    Grade_ID BIGINT AUTO_INCREMENT PRIMARY KEY,
    Student_ID BIGINT NOT NULL,
    Term_ID INT NOT NULL,
    Final_Grade DECIMAL(4,2) NOT NULL,
    Calculated_At DATETIME DEFAULT CURRENT_TIMESTAMP,
    Teacher_ID BIGINT NOT NULL,
    Is_Frozen BOOLEAN DEFAULT FALSE,
    FOREIGN KEY (Student_ID) REFERENCES students(Student_ID) ON DELETE CASCADE,
    FOREIGN KEY (Term_ID) REFERENCES terms(Term_ID) ON DELETE CASCADE,
    FOREIGN KEY (Teacher_ID) REFERENCES users(User_ID) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 17. تم إنشاء جدول الدرجات النهائية (final_grades)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول الدرجات النهائية: " . $conn->error . "</div>";
}

// 18. جدول الخطة الدراسية
$sql = "CREATE TABLE IF NOT EXISTS academic_calendar (
    Date DATE PRIMARY KEY,
    Week_Number INT NOT NULL,
    Term_ID INT NOT NULL,
    Day_Type ENUM('school', 'holiday', 'exam') DEFAULT 'school',
    Is_Attendance_Required BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (Term_ID) REFERENCES terms(Term_ID) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 18. تم إنشاء جدول الخطة الدراسية (academic_calendar)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول الخطة الدراسية: " . $conn->error . "</div>";
}

// 19. جداول التواصل
$sql = "CREATE TABLE IF NOT EXISTS conversations (
    Conversation_ID INT AUTO_INCREMENT PRIMARY KEY,
    Conversation_Type ENUM('individual', 'group', 'broadcast') NOT NULL,
    Conversation_Name VARCHAR(100),
    Created_At DATETIME DEFAULT CURRENT_TIMESTAMP,
    Created_By BIGINT NOT NULL,
    Is_Active BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (Created_By) REFERENCES users(User_ID) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 19.1 تم إنشاء جدول المحادثات (conversations)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول المحادثات: " . $conn->error . "</div>";
}

$sql = "CREATE TABLE IF NOT EXISTS conversation_participants (
    Participant_ID INT AUTO_INCREMENT PRIMARY KEY,
    Conversation_ID INT NOT NULL,
    User_ID BIGINT NOT NULL,
    Role_in_Conversation ENUM('member', 'admin') DEFAULT 'member',
    Joined_At DATETIME DEFAULT CURRENT_TIMESTAMP,
    Last_Seen DATETIME,
    Is_Muted BOOLEAN DEFAULT FALSE,
    FOREIGN KEY (Conversation_ID) REFERENCES conversations(Conversation_ID) ON DELETE CASCADE,
    FOREIGN KEY (User_ID) REFERENCES users(User_ID) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 19.2 تم إنشاء جدول المشاركين (conversation_participants)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول المشاركين: " . $conn->error . "</div>";
}

$sql = "CREATE TABLE IF NOT EXISTS messages (
    Message_ID BIGINT AUTO_INCREMENT PRIMARY KEY,
    Conversation_ID INT NOT NULL,
    Sender_ID BIGINT NOT NULL,
    Message_Text TEXT NOT NULL,
    Sent_At DATETIME DEFAULT CURRENT_TIMESTAMP,
    Is_Edited BOOLEAN DEFAULT FALSE,
    Edited_At DATETIME,
    Is_Deleted BOOLEAN DEFAULT FALSE,
    Reply_To_Message_ID BIGINT,
    FOREIGN KEY (Conversation_ID) REFERENCES conversations(Conversation_ID) ON DELETE CASCADE,
    FOREIGN KEY (Sender_ID) REFERENCES users(User_ID) ON DELETE CASCADE,
    FOREIGN KEY (Reply_To_Message_ID) REFERENCES messages(Message_ID) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 19.3 تم إنشاء جدول الرسائل (messages)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول الرسائل: " . $conn->error . "</div>";
}

$sql = "CREATE TABLE IF NOT EXISTS message_attachments (
    Attachment_ID INT AUTO_INCREMENT PRIMARY KEY,
    Message_ID BIGINT NOT NULL,
    File_Name VARCHAR(255) NOT NULL,
    File_Path VARCHAR(255) NOT NULL,
    File_Type VARCHAR(50),
    File_Size INT,
    FOREIGN KEY (Message_ID) REFERENCES messages(Message_ID) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 19.4 تم إنشاء جدول المرفقات (message_attachments)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول المرفقات: " . $conn->error . "</div>";
}

$sql = "CREATE TABLE IF NOT EXISTS read_receipts (
    Receipt_ID BIGINT AUTO_INCREMENT PRIMARY KEY,
    Message_ID BIGINT NOT NULL,
    User_ID BIGINT NOT NULL,
    Read_At DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (Message_ID) REFERENCES messages(Message_ID) ON DELETE CASCADE,
    FOREIGN KEY (User_ID) REFERENCES users(User_ID) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 19.5 تم إنشاء جدول قراءة الرسائل (read_receipts)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول قراءة الرسائل: " . $conn->error . "</div>";
}

// 20. جداول الشواهد
$sql = "CREATE TABLE IF NOT EXISTS evidence (
    Evidence_ID BIGINT AUTO_INCREMENT PRIMARY KEY,
    Related_To_Type ENUM('attendance_log', 'referral', 'message', 'student_profile') NOT NULL,
    Related_To_ID BIGINT NOT NULL,
    Evidence_Type ENUM('image', 'document', 'audio', 'video') NOT NULL,
    File_Name VARCHAR(255) NOT NULL,
    File_Path VARCHAR(255) NOT NULL,
    File_Size INT NOT NULL,
    Uploaded_By BIGINT NOT NULL,
    Uploaded_At DATETIME DEFAULT CURRENT_TIMESTAMP,
    Description TEXT,
    Is_Private BOOLEAN DEFAULT FALSE,
    FOREIGN KEY (Uploaded_By) REFERENCES users(User_ID) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 20.1 تم إنشاء جدول الشواهد (evidence)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول الشواهد: " . $conn->error . "</div>";
}

$sql = "CREATE TABLE IF NOT EXISTS evidence_visibility (
    Visibility_ID INT AUTO_INCREMENT PRIMARY KEY,
    Evidence_ID BIGINT NOT NULL,
    Visible_To_Role ENUM('admin', 'teacher', 'parent', 'counselor') NOT NULL,
    Visible_To_User_ID BIGINT,
    FOREIGN KEY (Evidence_ID) REFERENCES evidence(Evidence_ID) ON DELETE CASCADE,
    FOREIGN KEY (Visible_To_User_ID) REFERENCES users(User_ID) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 20.2 تم إنشاء جدول صلاحية الشواهد (evidence_visibility)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول صلاحية الشواهد: " . $conn->error . "</div>";
}

// 21. جداول المساعد الذكي
$sql = "CREATE TABLE IF NOT EXISTS smart_alerts (
    Alert_ID BIGINT AUTO_INCREMENT PRIMARY KEY,
    Alert_Type ENUM('pattern_detected', 'threshold_exceeded', 'recommendation') NOT NULL,
    Alert_Title VARCHAR(255) NOT NULL,
    Alert_Message TEXT NOT NULL,
    Target_User_ID BIGINT NOT NULL,
    Related_Data JSON,
    Generated_At DATETIME DEFAULT CURRENT_TIMESTAMP,
    Is_Read BOOLEAN DEFAULT FALSE,
    Is_Action_Taken BOOLEAN DEFAULT FALSE,
    FOREIGN KEY (Target_User_ID) REFERENCES users(User_ID) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 21.1 تم إنشاء جدول التنبيهات الذكية (smart_alerts)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول التنبيهات الذكية: " . $conn->error . "</div>";
}

$sql = "CREATE TABLE IF NOT EXISTS behavior_patterns (
    Pattern_ID INT AUTO_INCREMENT PRIMARY KEY,
    Pattern_Name VARCHAR(100) NOT NULL,
    Pattern_Query TEXT NOT NULL,
    Detection_Frequency ENUM('daily', 'weekly', 'monthly') NOT NULL,
    Is_Active BOOLEAN DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 21.2 تم إنشاء جدول أنماط السلوك (behavior_patterns)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول أنماط السلوك: " . $conn->error . "</div>";
}

// ============================================
// إدخال البيانات الافتراضية
// ============================================

echo "<div class='info'>📥 جاري إدخال البيانات الافتراضية...</div>";

// إدخال المراحل الدراسية
$conn->query("INSERT IGNORE INTO grade_levels (Level_ID, Level_Name, Has_Prayer) VALUES 
    (1, 'ابتدائي', FALSE),
    (2, 'متوسط', TRUE),
    (3, 'ثانوي', TRUE)");
echo "<div class='success'>✅ تم إدخال المراحل الدراسية</div>";

// إدخال المواسم
$current_year = date('Y');
$conn->query("INSERT IGNORE INTO seasons (Season_ID, Season_Name, Start_Date, End_Date, Has_Assembly) VALUES 
    (1, 'winter', '$current_year-10-01', '" . ($current_year+1) . "-04-30', TRUE),
    (2, 'summer', '$current_year-05-01', '$current_year-09-30', TRUE),
    (3, 'ramadan', '$current_year-03-01', '$current_year-04-01', FALSE)");
echo "<div class='success'>✅ تم إدخال المواسم</div>";

// إدخال إعدادات المدة
$conn->query("INSERT IGNORE INTO duration_settings (Setting_ID, Season_ID, Level_ID, Lesson_Duration, Break_Duration, Prayer_Duration) VALUES 
    (1, 1, 3, 50, 20, 15),
    (2, 1, 2, 45, 20, 15),
    (3, 1, 1, 45, 25, NULL),
    (4, 2, 3, 50, 20, 15),
    (5, 2, 2, 45, 20, 15),
    (6, 2, 1, 45, 25, NULL),
    (7, 3, 3, 35, 15, NULL),
    (8, 3, 2, 30, 15, NULL),
    (9, 3, 1, 30, 20, NULL)");
echo "<div class='success'>✅ تم إدخال إعدادات المدة</div>";

// إدخال حالات الحضور
$conn->query("INSERT IGNORE INTO attendance_settings (Status_Code, Status_Name, Category, Default_Weight, Icon, Requires_Evidence, Notify_Parent) VALUES 
    ('ج', 'إيجابي', 'present', 1.5, '🌟', TRUE, TRUE),
    ('ح', 'حاضر', 'present', 1.0, '🟢', FALSE, FALSE),
    ('م', 'مستأذن', 'excused', 1.0, '🔵', TRUE, TRUE),
    ('ذ', 'غائب بعذر', 'excused', 1.0, '🔵', TRUE, TRUE),
    ('ت', 'متأخر', 'present', 0.5, '🟡', FALSE, FALSE),
    ('ن', 'نائم', 'present', 0.5, '💤', TRUE, FALSE),
    ('ش', 'مشاغب', 'present', 0.5, '⚠️', TRUE, TRUE),
    ('غ', 'غائب', 'absent', 0.0, '🔴', FALSE, TRUE),
    ('هـ', 'هارب', 'absent', -0.5, '🏃', TRUE, TRUE)");
echo "<div class='success'>✅ تم إدخال حالات الحضور</div>";

// إدخال مستخدم افتراضي (مدير)
$admin_password = password_hash('admin123', PASSWORD_DEFAULT);
$conn->query("INSERT IGNORE INTO users (User_ID, Full_Name, Username, Password, Primary_Role, is_active) VALUES 
    (1, 'مدير النظام', 'admin', '$admin_password', 'admin', TRUE)");
echo "<div class='success'>✅ تم إدخال مستخدم افتراضي (admin/admin123)</div>";

// إدخال فصول افتراضية
$conn->query("INSERT IGNORE INTO classes (Class_ID, Class_Name, Grade_Level, Level_ID, Capacity) VALUES 
    (1, '1/ث أ', 'أول ثانوي', 3, 25),
    (2, '2/متوسط ب', 'ثاني متوسط', 2, 30),
    (3, '3/ابتدائي ج', 'ثالث ابتدائي', 1, 28)");
echo "<div class='success'>✅ تم إدخال فصول افتراضية</div>";
// 22. جدول إعدادات النظام
$sql = "CREATE TABLE IF NOT EXISTS system_settings (
    Setting_ID INT AUTO_INCREMENT PRIMARY KEY,
    Setting_Key VARCHAR(50) UNIQUE NOT NULL,
    Setting_Value TEXT,
    Setting_Type ENUM('text', 'number', 'boolean', 'array', 'json') DEFAULT 'text',
    Setting_Group VARCHAR(50) DEFAULT 'general',
    Description TEXT,
    Is_Public BOOLEAN DEFAULT TRUE,
    Created_At DATETIME DEFAULT CURRENT_TIMESTAMP,
    Updated_At DATETIME ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if ($conn->query($sql) === TRUE) {
    echo "<div class='success'>✅ 22. تم إنشاء جدول إعدادات النظام (system_settings)</div>";
} else {
    echo "<div class='error'>❌ خطأ في إنشاء جدول إعدادات النظام: " . $conn->error . "</div>";
}

// إدخال الإعدادات الافتراضية
$settings = [
    // مجموعة أيام العمل
    ['working_days', '["Sunday","Monday","Tuesday","Wednesday","Thursday"]', 'array', 'work_schedule', 'أيام العمل في الأسبوع'],
    ['weekend_days', '["Friday","Saturday"]', 'array', 'work_schedule', 'أيام الإجازة الأسبوعية'],
    ['day_names_arabic', '{"Sunday":"الأحد","Monday":"الاثنين","Tuesday":"الثلاثاء","Wednesday":"الأربعاء","Thursday":"الخميس","Friday":"الجمعة","Saturday":"السبت"}', 'json', 'work_schedule', 'أسماء الأيام بالعربية'],
    ['friday_working', '0', 'boolean', 'work_schedule', 'هل الجمعة يوم عمل؟'],
    ['saturday_working', '0', 'boolean', 'work_schedule', 'هل السبت يوم عمل؟'],
    ['week_start_day', '0', 'number', 'work_schedule', 'بداية الأسبوع (0=الأحد)'],
    ['week_end_day', '4', 'number', 'work_schedule', 'نهاية الأسبوع (4=الخميس)'],
    ['max_lessons_per_day', '8', 'number', 'academic', 'الحد الأقصى للحصص في اليوم'],
    
    // مجموعة إعدادات المدرسة
    ['school_name', 'مدرستي', 'text', 'school', 'اسم المدرسة'],
    ['school_logo', '', 'text', 'school', 'شعار المدرسة'],
    ['academic_year', date('Y') . '-' . (date('Y')+1), 'text', 'academic', 'العام الدراسي الحالي'],
    
    // مجموعة الإشعارات
    ['notify_parents_on_absence', '1', 'boolean', 'notifications', 'إرسال إشعار لأولياء الأمور عند الغياب'],
    ['notify_parents_on_referral', '1', 'boolean', 'notifications', 'إرسال إشعار عند الإحالة'],
    ['auto_create_referral', '1', 'boolean', 'behavior', 'إنشاء إحالة تلقائية عند تكرار الشغب'],
    
    // مجموعة عامة
    ['system_version', SYSTEM_VERSION, 'text', 'system', 'إصدار النظام'],
    ['maintenance_mode', '0', 'boolean', 'system', 'وضع الصيانة'],
    ['allow_registration', '0', 'boolean', 'system', 'السماح بالتسجيل'],
];

foreach ($settings as $setting) {
    $stmt = $conn->prepare("INSERT IGNORE INTO system_settings (Setting_Key, Setting_Value, Setting_Type, Setting_Group, Description) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("sssss", $setting[0], $setting[1], $setting[2], $setting[3], $setting[4]);
    $stmt->execute();
}
echo "<div class='success'>✅ تم إدخال الإعدادات الافتراضية</div>";xxx
// ============================================
// النتيجة النهائية
// ============================================

echo "<div class='info' style='background: #cce5ff; color: #004085; font-size: 1.2em; text-align: center; margin-top: 20px;'>
    🎉 تم تثبيت النظام بنجاح! <br>
    عدد الجداول المنشأة: 25 جدول <br>
    <br>
    <strong>معلومات الدخول الافتراضية:</strong><br>
    اسم المستخدم: admin<br>
    كلمة المرور: admin123<br>
    <br>
    <span style='color: red;'>⚠️ يرجى تغيير كلمة المرور بعد أول دخول</span>
</div>";

echo "<div class='footer'>
    <p>نظام المدرسة الذكية - الإصدار 1.0</p>
    <p>تم التثبيت في: " . date('Y-m-d H:i:s') . "</p>
    <p><a href='index.php' style='background: #1e3c72; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>🔑 الدخول إلى النظام</a></p>
</div>";

echo "</div></body></html>";

$conn->close();
?>