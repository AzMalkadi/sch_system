<?php
/**
 * إصلاح إعدادات المدة - Fix Duration Settings
 * الإصدار: 1.0
 * التاريخ: 11 مارس 2026
 * 
 * هذا الملف يقوم بإضافة إعدادات المدة لجميع المواسم والمراحل
 * يتم تشغيله مرة واحدة فقط
 */

// منع عرض الأخطاء في المتصفح (اختياري)
// error_reporting(0);
// ini_set('display_errors', 0);

// للتشخيص - يمكن تعليق السطرين التاليين بعد التأكد من العمل
error_reporting(E_ALL);
ini_set('display_errors', 1);

// =============================================================================
// الاتصال بقاعدة البيانات
// =============================================================================

require_once 'config.php';
require_once 'conn.php';

// =============================================================================
// دوال مساعدة
// =============================================================================

/**
 * تنفيذ استعلام وإرجاع نتيجة
 */
function runQuery($sql, $params = []) {
    global $conn;
    
    if (empty($params)) {
        return $conn->query($sql);
    }
    
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception("Prepare failed: " . $conn->error);
    }
    
    $types = "";
    foreach ($params as $p) {
        if (is_int($p)) $types .= "i";
        elseif (is_double($p)) $types .= "d";
        else $types .= "s";
    }
    
    $stmt->bind_param($types, ...$params);
    
    if (!$stmt->execute()) {
        throw new Exception("Execute failed: " . $stmt->error);
    }
    
    return $stmt;
}

// =============================================================================
// بداية الصفحة
// =============================================================================
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إصلاح إعدادات المدة - نظام المدرسة الذكية</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, sans-serif;
        }
        
        body {
            background: linear-gradient(135deg, #1e3c72, #2a5298);
            padding: 20px;
        }
        
        .container {
            max-width: 1000px;
            margin: 0 auto;
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
            overflow: hidden;
        }
        
        .header {
            background: linear-gradient(135deg, #1e3c72, #2a5298);
            color: white;
            padding: 30px;
            text-align: center;
            border-bottom: 4px solid #00c9b7;
        }
        
        .header h1 {
            font-size: 2em;
            margin-bottom: 10px;
        }
        
        .header p {
            opacity: 0.9;
        }
        
        .content {
            padding: 30px;
        }
        
        .section {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            border-right: 4px solid #00c9b7;
        }
        
        .section h2 {
            color: #1e3c72;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .success {
            background: #d4edda;
            color: #155724;
            padding: 12px 15px;
            border-radius: 8px;
            margin: 10px 0;
            border-right: 4px solid #28a745;
        }
        
        .error {
            background: #f8d7da;
            color: #721c24;
            padding: 12px 15px;
            border-radius: 8px;
            margin: 10px 0;
            border-right: 4px solid #dc3545;
        }
        
        .warning {
            background: #fff3cd;
            color: #856404;
            padding: 12px 15px;
            border-radius: 8px;
            margin: 10px 0;
            border-right: 4px solid #ffc107;
        }
        
        .info {
            background: #e2f0fd;
            color: #1e3c72;
            padding: 12px 15px;
            border-radius: 8px;
            margin: 10px 0;
            border-right: 4px solid #17a2b8;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin: 15px 0;
            background: white;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        
        th {
            background: #1e3c72;
            color: white;
            padding: 12px;
            font-weight: 600;
        }
        
        td {
            padding: 10px;
            border: 1px solid #dee2e6;
        }
        
        .btn {
            display: inline-block;
            padding: 12px 25px;
            background: #1e3c72;
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-size: 1.1em;
            font-weight: 600;
            border: none;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .btn:hover {
            background: #2a5298;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }
        
        .btn-warning {
            background: #ffc107;
            color: #1e3c72;
        }
        
        .btn-warning:hover {
            background: #e0a800;
        }
        
        .btn-danger {
            background: #dc3545;
        }
        
        .btn-danger:hover {
            background: #c82333;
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
        
        .badge-warning {
            background: #fff3cd;
            color: #856404;
        }
        
        .footer {
            background: #f8f9fa;
            padding: 20px;
            text-align: center;
            border-top: 1px solid #dee2e6;
            color: #666;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🔧 إصلاح إعدادات المدة</h1>
            <p>إضافة إعدادات المدة لجميع المواسم والمراحل الدراسية</p>
        </div>
        
        <div class="content">
            <?php
            // =========================================================================
            // التحقق من وجود الجداول
            // =========================================================================
            
            echo "<div class='section'>";
            echo "<h2><i class='fas fa-database'></i> 1. التحقق من الجداول</h2>";
            
            $tables = [
                'seasons' => 'المواسم',
                'grade_levels' => 'المراحل الدراسية',
                'duration_settings' => 'إعدادات المدة'
            ];
            
            $all_tables_exist = true;
            
            foreach ($tables as $table => $name) {
                $result = $conn->query("SHOW TABLES LIKE '$table'");
                if ($result->num_rows > 0) {
                    echo "<div class='success'>✅ جدول <strong>$table</strong> ($name) موجود</div>";
                } else {
                    echo "<div class='error'>❌ جدول <strong>$table</strong> ($name) غير موجود</div>";
                    $all_tables_exist = false;
                }
            }
            
            if (!$all_tables_exist) {
                echo "<div class='warning'>⚠️ يرجى تشغيل ملف install.php أولاً لإنشاء الجداول الأساسية</div>";
                echo "<a href='install.php?run=install' class='btn'>تشغيل التثبيت</a>";
                echo "</div>";
                echo "</div><div class='footer'>";
                echo "نظام المدرسة الذكية &copy; 2026";
                echo "</div></div></body></html>";
                exit;
            }
            
            echo "</div>";
            
            // =========================================================================
            // عرض البيانات الحالية
            // =========================================================================
            
            echo "<div class='section'>";
            echo "<h2><i class='fas fa-list'></i> 2. البيانات الحالية</h2>";
            
            // عرض المواسم
            $seasons = $conn->query("SELECT * FROM seasons ORDER BY Start_Date");
            $season_names = ['winter' => 'الشتوي', 'summer' => 'الصيفي', 'ramadan' => 'رمضان'];
            
            if ($seasons->num_rows > 0) {
                echo "<h3>المواسم الموجودة:</h3>";
                echo "<table>";
                echo "<tr><th>#</th><th>الموسم</th><th>تاريخ البداية</th><th>تاريخ النهاية</th><th>طابور</th><th>نشط</th></tr>";
                $s_count = 1;
                while ($s = $seasons->fetch_assoc()) {
                    echo "<tr>";
                    echo "<td>" . $s_count++ . "</td>";
                    echo "<td><strong>" . ($season_names[$s['Season_Name']] ?? $s['Season_Name']) . "</strong></td>";
                    echo "<td>" . $s['Start_Date'] . "</td>";
                    echo "<td>" . $s['End_Date'] . "</td>";
                    echo "<td>" . ($s['Has_Assembly'] ? 'نعم' : 'لا') . "</td>";
                    echo "<td>" . ($s['Is_Active'] ? 'نشط' : 'غير نشط') . "</td>";
                    echo "</tr>";
                }
                echo "</table>";
            } else {
                echo "<div class='warning'>⚠️ لا توجد مواسم في النظام</div>";
            }
            
            // عرض المراحل
            $levels = $conn->query("SELECT * FROM grade_levels ORDER BY Level_ID");
            $level_names = [1 => 'ابتدائي', 2 => 'متوسط', 3 => 'ثانوي'];
            
            if ($levels->num_rows > 0) {
                echo "<h3>المراحل الدراسية:</h3>";
                echo "<table>";
                echo "<tr><th>#</th><th>المرحلة</th></tr>";
                while ($l = $levels->fetch_assoc()) {
                    echo "<tr>";
                    echo "<td>" . $l['Level_ID'] . "</td>";
                    echo "<td>" . ($level_names[$l['Level_ID']] ?? $l['Level_Name']) . "</td>";
                    echo "</tr>";
                }
                echo "</table>";
            } else {
                echo "<div class='warning'>⚠️ لا توجد مراحل دراسية</div>";
            }
            
            // عرض إعدادات المدة الحالية
            $current_settings = $conn->query("
                SELECT ds.*, s.Season_Name, 
                       CASE ds.Level_ID WHEN 1 THEN 'ابتدائي' WHEN 2 THEN 'متوسط' WHEN 3 THEN 'ثانوي' END as Level_Name
                FROM duration_settings ds
                JOIN seasons s ON ds.Season_ID = s.Season_ID
                ORDER BY s.Start_Date, ds.Level_ID
            ");
            
            if ($current_settings->num_rows > 0) {
                echo "<h3>إعدادات المدة الحالية:</h3>";
                echo "<table>";
                echo "<tr><th>الموسم</th><th>المرحلة</th><th>مدة الحصة</th><th>الفسحة</th><th>الصلاة</th></tr>";
                while ($cs = $current_settings->fetch_assoc()) {
                    echo "<tr>";
                    echo "<td>" . ($season_names[$cs['Season_Name']] ?? $cs['Season_Name']) . "</td>";
                    echo "<td>" . $cs['Level_Name'] . "</td>";
                    echo "<td>" . $cs['Lesson_Duration'] . " د</td>";
                    echo "<td>" . ($cs['Break_Duration'] > 0 ? $cs['Break_Duration'] . ' د' : 'لا توجد') . "</td>";
                    echo "<td>" . ($cs['Prayer_Duration'] ? $cs['Prayer_Duration'] . ' د' : '-') . "</td>";
                    echo "</tr>";
                }
                echo "</table>";
            } else {
                echo "<div class='warning'>⚠️ لا توجد إعدادات مدة</div>";
            }
            
            echo "</div>";
            
            // =========================================================================
            // معالجة إضافة الإعدادات
            // =========================================================================
            
            if (isset($_GET['run']) && $_GET['run'] == 'fix') {
                echo "<div class='section'>";
                echo "<h2><i class='fas fa-cog'></i> 3. تنفيذ الإصلاح</h2>";
                
                try {
                    // حذف الإعدادات القديمة (اختياري)
                    if (isset($_GET['clear']) && $_GET['clear'] == 'yes') {
                        $conn->query("DELETE FROM duration_settings");
                        echo "<div class='success'>✅ تم حذف جميع الإعدادات القديمة</div>";
                    }
                    
                    // جلب المواسم والمراحل
                    $seasons = $conn->query("SELECT * FROM seasons");
                    $levels_data = [1, 2, 3];
                    
                    // إعدادات المدة الافتراضية
                    $default_settings = [
                        // الشتوي
                        'winter' => [
                            1 => ['lesson' => 45, 'break' => 25, 'prayer' => null],
                            2 => ['lesson' => 45, 'break' => 20, 'prayer' => 15],
                            3 => ['lesson' => 50, 'break' => 20, 'prayer' => 15]
                        ],
                        // الصيفي
                        'summer' => [
                            1 => ['lesson' => 45, 'break' => 25, 'prayer' => null],
                            2 => ['lesson' => 45, 'break' => 20, 'prayer' => 15],
                            3 => ['lesson' => 50, 'break' => 20, 'prayer' => 15]
                        ],
                        // رمضان
                        'ramadan' => [
                            1 => ['lesson' => 30, 'break' => 20, 'prayer' => null],
                            2 => ['lesson' => 30, 'break' => 0, 'prayer' => null],
                            3 => ['lesson' => 35, 'break' => 0, 'prayer' => null]
                        ]
                    ];
                    
                    $added_count = 0;
                    $skipped_count = 0;
                    
                    while ($season = $seasons->fetch_assoc()) {
                        $season_name = $season['Season_Name'];
                        $season_id = $season['Season_ID'];
                        
                        if (!isset($default_settings[$season_name])) {
                            echo "<div class='warning'>⚠️ موسم غير معروف: $season_name</div>";
                            continue;
                        }
                        
                        foreach ($levels_data as $level_id) {
                            // التحقق من وجود الإعداد
                            $check = $conn->prepare("SELECT Setting_ID FROM duration_settings WHERE Season_ID = ? AND Level_ID = ?");
                            $check->bind_param("ii", $season_id, $level_id);
                            $check->execute();
                            $exists = $check->get_result()->fetch_assoc();
                            
                            if (!$exists) {
                                $settings = $default_settings[$season_name][$level_id];
                                
                                $insert = $conn->prepare("
                                    INSERT INTO duration_settings 
                                    (Season_ID, Level_ID, Lesson_Duration, Break_Duration, Prayer_Duration, Is_Default) 
                                    VALUES (?, ?, ?, ?, ?, 1)
                                ");
                                $insert->bind_param("iiiii", 
                                    $season_id, 
                                    $level_id, 
                                    $settings['lesson'], 
                                    $settings['break'], 
                                    $settings['prayer']
                                );
                                
                                if ($insert->execute()) {
                                    $added_count++;
                                } else {
                                    echo "<div class='error'>❌ فشل إضافة: موسم $season_name - مستوى $level_id</div>";
                                }
                            } else {
                                $skipped_count++;
                            }
                        }
                    }
                    
                    echo "<div class='success'>✅ تمت العملية بنجاح</div>";
                    echo "<div class='info'>📊 النتائج: تم إضافة $added_count إعداد جديد، وتخطي $skipped_count موجود مسبقاً</div>";
                    
                    // عرض الإعدادات بعد الإضافة
                    $new_settings = $conn->query("
                        SELECT ds.*, s.Season_Name, 
                               CASE ds.Level_ID WHEN 1 THEN 'ابتدائي' WHEN 2 THEN 'متوسط' WHEN 3 THEN 'ثانوي' END as Level_Name
                        FROM duration_settings ds
                        JOIN seasons s ON ds.Season_ID = s.Season_ID
                        ORDER BY s.Start_Date, ds.Level_ID
                    ");
                    
                    if ($new_settings->num_rows > 0) {
                        echo "<h3>الإعدادات بعد التحديث:</h3>";
                        echo "<table>";
                        echo "<tr><th>الموسم</th><th>المرحلة</th><th>مدة الحصة</th><th>الفسحة</th><th>الصلاة</th></tr>";
                        while ($ns = $new_settings->fetch_assoc()) {
                            echo "<tr>";
                            echo "<td>" . ($season_names[$ns['Season_Name']] ?? $ns['Season_Name']) . "</td>";
                            echo "<td>" . $ns['Level_Name'] . "</td>";
                            echo "<td>" . $ns['Lesson_Duration'] . " د</td>";
                            echo "<td>" . ($ns['Break_Duration'] > 0 ? $ns['Break_Duration'] . ' د' : 'لا توجد') . "</td>";
                            echo "<td>" . ($ns['Prayer_Duration'] ? $ns['Prayer_Duration'] . ' د' : '-') . "</td>";
                            echo "</tr>";
                        }
                        echo "</table>";
                    }
                    
                } catch (Exception $e) {
                    echo "<div class='error'>❌ خطأ: " . $e->getMessage() . "</div>";
                }
                
                echo "</div>";
            }
            ?>
            
            <!-- =========================================================================
            أزرار الإجراءات
            ========================================================================= -->
            <div class="section" style="text-align: center;">
                <h2><i class='fas fa-play'></i> 4. تنفيذ الإصلاح</h2>
                
                <div style="display: flex; gap: 15px; justify-content: center; flex-wrap: wrap;">
                    <a href="?run=fix" class="btn btn-warning">
                        <i class="fas fa-plus-circle"></i> إضافة الإعدادات المفقودة فقط
                    </a>
                    
                    <a href="?run=fix&clear=yes" class="btn btn-danger" 
                       onclick="return confirm('⚠️ هل أنت متأكد؟ سيتم حذف جميع الإعدادات الحالية وإعادة إنشائها.')">
                        <i class="fas fa-trash-alt"></i> حذف الكل وإعادة الإنشاء
                    </a>
                    
                    <a href="fix_duration_settings.php" class="btn">
                        <i class="fas fa-sync-alt"></i> تحديث الصفحة
                    </a>
                    
                    <a href="admin/settings.php?tab=durations" class="btn btn-warning">
                        <i class="fas fa-cog"></i> الذهاب لإعدادات الأوقات
                    </a>
                </div>
            </div>
            
            <!-- =========================================================================
            شرح الإعدادات
            ========================================================================= -->
            <div class="section">
                <h2><i class='fas fa-info-circle'></i> الإعدادات المضافة</h2>
                
                <table>
                    <tr>
                        <th>الموسم</th>
                        <th>المرحلة</th>
                        <th>مدة الحصة</th>
                        <th>الفسحة</th>
                        <th>الصلاة</th>
                        <th>ملاحظات</th>
                    </tr>
                    <tr>
                        <td rowspan="3"><strong>الشتوي</strong></td>
                        <td>ابتدائي</td>
                        <td>45 د</td>
                        <td>25 د</td>
                        <td>-</td>
                        <td>فسحة أطول للصغار</td>
                    </tr>
                    <tr>
                        <td>متوسط</td>
                        <td>45 د</td>
                        <td>20 د</td>
                        <td>15 د</td>
                        <td>صلاة ظهر</td>
                    </tr>
                    <tr>
                        <td>ثانوي</td>
                        <td>50 د</td>
                        <td>20 د</td>
                        <td>15 د</td>
                        <td>حصص أطول للثانوي</td>
                    </tr>
                    <tr>
                        <td rowspan="3"><strong>الصيفي</strong></td>
                        <td>ابتدائي</td>
                        <td>45 د</td>
                        <td>25 د</td>
                        <td>-</td>
                        <td>نفس الشتوي</td>
                    </tr>
                    <tr>
                        <td>متوسط</td>
                        <td>45 д</td>
                        <td>20 د</td>
                        <td>15 د</td>
                        <td></td>
                    </tr>
                    <tr>
                        <td>ثانوي</td>
                        <td>50 د</td>
                        <td>20 д</td>
                        <td>15 د</td>
                        <td></td>
                    </tr>
                    <tr>
                        <td rowspan="3"><strong>رمضان</strong></td>
                        <td>ابتدائي</td>
                        <td>30 د</td>
                        <td>20 د</td>
                        <td>-</td>
                        <td>فسحة للصغار</td>
                    </tr>
                    <tr>
                        <td>متوسط</td>
                        <td>30 د</td>
                        <td>0</td>
                        <td>-</td>
                        <td>لا فسحة</td>
                    </tr>
                    <tr>
                        <td>ثانوي</td>
                        <td>35 د</td>
                        <td>0</td>
                        <td>-</td>
                        <td>لا فسحة</td>
                    </tr>
                </table>
            </div>
        </div>
        
        <div class="footer">
            <p>نظام المدرسة الذكية &copy; 2026 - جميع الحقوق محفوظة</p>
            <p>تم إعداد هذا الملف بواسطة أبو معاذ (عبدالعزيز ملكدي)</p>
        </div>
    </div>
</body>
</html>