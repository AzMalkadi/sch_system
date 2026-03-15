<?php
/**
 * اختبار دوال الجدول - Test Schedule Functions
 * التاريخ: 11 مارس 2026
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

define('ACCESS_ALLOWED', true);
require_once __DIR__ . '/../config.php';  // ✅ المسار الصحيح
require_once __DIR__ . '/../conn.php';
require_once __DIR__ . '/../functions.php';

echo "<!DOCTYPE html>
<html dir='rtl'>
<head>
    <meta charset='UTF-8'>
    <title>اختبار دوال الجدول</title>
    <style>
        body { font-family: Tahoma; background: #f0f2f5; padding: 20px; }
        .container { max-width: 1000px; margin: 0 auto; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        h1 { color: #1e3c72; border-bottom: 2px solid #00c9b7; padding-bottom: 10px; }
        h2 { color: #2a5298; margin-top: 30px; }
        .success { background: #d4edda; color: #155724; padding: 10px; border-radius: 5px; margin: 5px 0; }
        .error { background: #f8d7da; color: #721c24; padding: 10px; border-radius: 5px; margin: 5px 0; }
        .info { background: #e2f0fd; color: #1e3c72; padding: 10px; border-radius: 5px; margin: 5px 0; }
        table { width: 100%; border-collapse: collapse; margin: 15px 0; }
        th { background: #1e3c72; color: white; padding: 10px; }
        td { padding: 8px; border: 1px solid #dee2e6; }
        pre { background: #f8f9fa; padding: 10px; border-radius: 5px; }
    </style>
</head>
<body>
<div class='container'>
    <h1>🧪 اختبار دوال الجدول الدراسي</h1>";

// =============================================================================
// اختبار 1: التحقق من وجود الدوال
// =============================================================================

echo "<h2>1. التحقق من وجود الدوال</h2>";

$functions_to_check = [
    'addSchedule',
    'updateSchedule',
    'deleteSchedule',
    'getTeacherWeekSchedule',
    'getTeacherDaySchedule',
    'getCurrentSeason',
    'getDurationSettings'
];

foreach ($functions_to_check as $func) {
    if (function_exists($func)) {
        echo "<div class='success'>✅ دالة $func موجودة</div>";
    } else {
        echo "<div class='error'>❌ دالة $func غير موجودة</div>";
    }
}

// =============================================================================
// اختبار 2: عرض بنية جدول schedules
// =============================================================================

echo "<h2>2. بنية جدول schedules</h2>";

$columns = dbAll("SHOW COLUMNS FROM " . TBL_SCHEDULES);
if ($columns) {
    echo "<table>";
    echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th></tr>";
    foreach ($columns as $col) {
        echo "<tr>";
        echo "<td>" . $col['Field'] . "</td>";
        echo "<td>" . $col['Type'] . "</td>";
        echo "<td>" . $col['Null'] . "</td>";
        echo "<td>" . $col['Key'] . "</td>";
        echo "<td>" . ($col['Default'] ?? 'NULL') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<div class='error'>❌ جدول schedules غير موجود</div>";
}

// =============================================================================
// اختبار 3: محاولة إضافة حصة تجريبية
// =============================================================================

echo "<h2>3. اختبار إضافة حصة تجريبية</h2>";

// الحصول على أول توزيع في النظام
$assignment = dbRow("SELECT Assignment_ID FROM " . TBL_TEACHING_ASSIGNMENTS . " LIMIT 1");

if ($assignment) {
    $test_data = [
        'assignment_id' => $assignment['Assignment_ID'],
        'day_of_week' => 'Sunday',
        'lesson_number' => 1,
        'start_time' => '07:30',
        'end_time' => '08:15',
        'term_id' => null,
        'is_official' => 1
    ];
    
    echo "<div class='info'>📝 بيانات الاختبار:</div>";
    echo "<pre>";
    print_r($test_data);
    echo "</pre>";
    
    $result = addSchedule($test_data);
    
    if ($result) {
        echo "<div class='success'>✅ تم إضافة الحصة بنجاح - المعرف: $result</div>";
        
        // عرض الحصة المضافة
        $new = dbRow("SELECT * FROM " . TBL_SCHEDULES . " WHERE Schedule_ID = ?", [$result]);
        echo "<div class='info'>📋 بيانات الحصة المضافة:</div>";
        echo "<pre>";
        print_r($new);
        echo "</pre>";
        
        // حذف الحصة التجريبية
        if (deleteSchedule($result)) {
            echo "<div class='success'>✅ تم حذف الحصة التجريبية بنجاح</div>";
        } else {
            echo "<div class='error'>❌ فشل حذف الحصة التجريبية</div>";
        }
    } else {
        echo "<div class='error'>❌ فشل إضافة الحصة</div>";
        
        // عرض آخر خطأ
        global $conn;
        echo "<div class='error'>آخر خطأ في قاعدة البيانات: " . $conn->error . "</div>";
    }
} else {
    echo "<div class='error'>❌ لا يوجد توزيعات في النظام. أضف توزيعاً أولاً.</div>";
}

// =============================================================================
// اختبار 4: اختبار دوال المواسم
// =============================================================================

echo "<h2>4. اختبار دوال المواسم</h2>";

$season = getCurrentSeason();
if ($season) {
    echo "<div class='success'>✅ الموسم الحالي: " . currentSeasonName() . "</div>";
    echo "<div class='info'>📋 بيانات الموسم:</div>";
    echo "<pre>";
    print_r($season);
    echo "</pre>";
    
    // اختبار إعدادات المدة
    $duration = getDurationSettings($season['Season_ID'], 3); // ثانوي
    if ($duration) {
        echo "<div class='success'>✅ إعدادات المدة للثانوي: {$duration['Lesson_Duration']} دقيقة</div>";
    } else {
        echo "<div class='error'>❌ لا توجد إعدادات مدة للثانوي</div>";
    }
} else {
    echo "<div class='error'>❌ لا يوجد موسم حالي</div>";
}

// =============================================================================
// اختبار 5: عرض الحصص الحالية
// =============================================================================

echo "<h2>5. الحصص الحالية في النظام</h2>";

$schedules = dbAll("SELECT s.*, ta.Class_ID, ta.Teacher_ID, ta.Subject_ID,
                   c.Class_Name, sub.Subject_Name, u.Full_Name as Teacher_Name
                   FROM " . TBL_SCHEDULES . " s
                   JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON s.Assignment_ID = ta.Assignment_ID
                   JOIN " . TBL_CLASSES . " c ON ta.Class_ID = c.Class_ID
                   JOIN " . TBL_SUBJECTS . " sub ON ta.Subject_ID = sub.Subject_ID
                   JOIN " . TBL_USERS . " u ON ta.Teacher_ID = u.User_ID
                   LIMIT 10");

if ($schedules) {
    echo "<table>";
    echo "<tr><th>ID</th><th>الفصل</th><th>المادة</th><th>المعلم</th><th>اليوم</th><th>الحصة</th><th>الوقت</th></tr>";
    foreach ($schedules as $s) {
        $day_names = ['Sunday'=>'الأحد', 'Monday'=>'الاثنين', 'Tuesday'=>'الثلاثاء', 'Wednesday'=>'الأربعاء', 'Thursday'=>'الخميس'];
        echo "<tr>";
        echo "<td>" . $s['Schedule_ID'] . "</td>";
        echo "<td>" . $s['Class_Name'] . "</td>";
        echo "<td>" . $s['Subject_Name'] . "</td>";
        echo "<td>" . $s['Teacher_Name'] . "</td>";
        echo "<td>" . ($day_names[$s['Day_of_Week']] ?? $s['Day_of_Week']) . "</td>";
        echo "<td>" . $s['Lesson_Number'] . "</td>";
        echo "<td>" . ($s['Start_Time'] ?? '-') . " - " . ($s['End_Time'] ?? '-') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    echo "<div class='info'>إجمالي الحصص: " . count($schedules) . "</div>";
} else {
    echo "<div class='info'>لا توجد حصص في الجدول</div>";
}

echo "</div></body></html>";
?>