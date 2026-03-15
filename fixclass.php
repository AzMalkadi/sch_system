<?php
/**
 * ملف إصلاح هيكل الفصول - fixclass.php
 * شغله مرة واحدة فقط
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'config.php';
require_once 'conn.php';
require_once 'functions.php';

echo "<h1>🔧 إصلاح هيكل جدول الفصول</h1>";

try {
    // 1. التحقق من وجود الجدول
    $check = $conn->query("SHOW TABLES LIKE '" . TBL_CLASSES . "'");
    if ($check->num_rows == 0) {
        // إنشاء الجدول من جديد
        $sql = "CREATE TABLE " . TBL_CLASSES . " (
            Class_ID VARCHAR(10) PRIMARY KEY,
            Class_Name VARCHAR(20) NOT NULL,
            Grade_Level VARCHAR(20),
            Level_ID INT,
            Class_Leader_ID BIGINT,
            Room_Number VARCHAR(10),
            Capacity INT DEFAULT 30,
            is_active BOOLEAN DEFAULT TRUE,
            Created_At DATETIME DEFAULT CURRENT_TIMESTAMP,
            Updated_At DATETIME ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (Level_ID) REFERENCES " . TBL_GRADE_LEVELS . "(Level_ID) ON DELETE SET NULL,
            FOREIGN KEY (Class_Leader_ID) REFERENCES " . TBL_USERS . "(User_ID) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        
        $conn->query($sql);
        echo "✅ تم إنشاء جدول الفصول بنجاح<br>";
    } else {
        // التحقق من وجود عمود Created_At
        $col_check = $conn->query("SHOW COLUMNS FROM " . TBL_CLASSES . " WHERE Field = 'Created_At'");
        if ($col_check->num_rows == 0) {
            $conn->query("ALTER TABLE " . TBL_CLASSES . " ADD COLUMN Created_At DATETIME DEFAULT CURRENT_TIMESTAMP");
            echo "✅ تم إضافة عمود Created_At<br>";
        }
        
        // التحقق من وجود عمود Updated_At
        $col_check = $conn->query("SHOW COLUMNS FROM " . TBL_CLASSES . " WHERE Field = 'Updated_At'");
        if ($col_check->num_rows == 0) {
            $conn->query("ALTER TABLE " . TBL_CLASSES . " ADD COLUMN Updated_At DATETIME ON UPDATE CURRENT_TIMESTAMP");
            echo "✅ تم إضافة عمود Updated_At<br>";
        }
        
        // تعديل نوع Class_ID إلى VARCHAR إذا كان INT
        $col_check = $conn->query("SHOW COLUMNS FROM " . TBL_CLASSES . " WHERE Field = 'Class_ID'");
        $col = $col_check->fetch_assoc();
        if (strpos($col['Type'], 'int') !== false) {
            $conn->query("ALTER TABLE " . TBL_CLASSES . " MODIFY Class_ID VARCHAR(10) NOT NULL");
            echo "✅ تم تعديل Class_ID إلى VARCHAR<br>";
        }
    }
    
    // تعديل جدول الطلاب
    $conn->query("ALTER TABLE " . TBL_STUDENTS . " MODIFY Class_ID VARCHAR(10)");
    echo "✅ تم تعديل جدول الطلاب<br>";
    
    // تعديل جدول الارتباطات التدريسية
    $conn->query("ALTER TABLE " . TBL_TEACHING_ASSIGNMENTS . " MODIFY Class_ID VARCHAR(10)");
    echo "✅ تم تعديل جدول الارتباطات التدريسية<br>";
    
    echo "<h2 style='color:green'>✅ تم إصلاح جميع الجداول بنجاح!</h2>";
    echo "<p>الآن يمكنك العودة لـ <a href='admin/classes.php'>إدارة الفصول</a></p>";
    
} catch (Exception $e) {
    echo "<h2 style='color:red'>❌ خطأ: " . $e->getMessage() . "</h2>";
}
?>