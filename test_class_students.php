<?php
define('ACCESS_ALLOWED', true);
require_once 'config.php';
require_once 'conn.php';
require_once 'functions.php';

$class_id = '1c';

echo "<h2>اختبار جلب طلاب الفصل $class_id</h2>";

// الطريقة 1: باستخدام الدالة
$students1 = studentsByClass($class_id);
echo "<h3>طريقة 1: studentsByClass()</h3>";
echo "عدد الطلاب: " . count($students1) . "<br>";
if (count($students1) > 0) {
    echo "أول طالب: " . $students1[0]['Student_Name'] . "<br>";
}

// الطريقة 2: استعلام مباشر
$students2 = dbAll("SELECT * FROM students WHERE Class_ID = ? AND is_active = 1", [$class_id]);
echo "<h3>طريقة 2: استعلام مباشر</h3>";
echo "عدد الطلاب: " . count($students2) . "<br>";

// عرض كل الطلاب
echo "<h3>قائمة الطلاب:</h3>";
echo "<ul>";
foreach ($students2 as $s) {
    echo "<li>" . $s['Student_Name'] . " (ID: " . $s['Student_ID'] . ")</li>";
}
echo "</ul>";

// التحقق من وجود الفصل
$class = classById($class_id);
echo "<h3>معلومات الفصل:</h3>";
echo "<pre>";
print_r($class);
echo "</pre>";
?>