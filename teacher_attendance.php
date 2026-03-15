<?php
/**
 * صفحة تحضير الحصص للمعلم - Teacher Attendance Page
 * الإصدار: 1.0
 * التاريخ: 2026-03-09
 * إعداد: أبو معاذ
 */

define('ACCESS_ALLOWED', true);
require_once '../config.php';
require_once '../conn.php';
require_once '../functions.php';
require_once '../auth.php';

// التحقق من تسجيل الدخول وصلاحية المعلم
checkLogin();
checkTeacher();

$current_user = getCurrentUser();
$teacher_id = $current_user['User_ID'];
$today = date('Y-m-d');
$day_of_week = date('l'); // Sunday, Monday, etc.

// تحويل اسم اليوم للإنجليزية
$day_map = [
    'Sunday' => 'Sunday',
    'Monday' => 'Monday',
    'Tuesday' => 'Tuesday',
    'Wednesday' => 'Wednesday',
    'Thursday' => 'Thursday'
];
$day_english = $day_map[date('l')] ?? 'Sunday';

// الحصول على جدول المعلم لليوم
$schedules = getTeacherSchedule($teacher_id, $day_english);

// معالجة تحضير حصة
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_attendance'])) {
    $schedule_id = $_POST['schedule_id'];
    $students = $_POST['students'] ?? [];
    
    foreach ($students as $student_id => $data) {
        $status_code = $data['status'] ?? '';
        $notes = $data['notes'] ?? '';
        
        if (!empty($status_code)) {
            // تسجيل التحضير
            $result = recordAttendance($student_id, $schedule_id, $status_code, $teacher_id, $notes);
            
            // رفع شاهد إذا وجد
            if (isset($_FILES['evidence_' . $student_id]) && $_FILES['evidence_' . $student_id]['error'] == 0) {
                $evidence_result = uploadEvidence('attendance', $result, $_FILES['evidence_' . $student_id], $teacher_id, $notes);
            }
            
            // إنشاء إحالة إذا كان الرمز ش أو هـ
            if (in_array($status_code, ['ش', 'هـ'])) {
                // الحصول على Log_ID (سنفترض أنه آخر إدخال)
                $log_id = $conn->insert_id;
                
                // اقتراح المساعد الذكي للإحالة
                $timeline = getStudentTimeline($student_id, $_POST['current_lesson'], $today);
                $misbehave_count = count(array_filter($timeline, function($item) {
                    return $item['Status_Code'] == 'ش';
                }));
                
                if ($misbehave_count >= 1) {
                    createReferral($student_id, $teacher_id, 'counselor', $status_code, $log_id, 
                                  "تكرر الشغب " . ($misbehave_count + 1) . " مرات اليوم");
                    
                    // تنبيه ذكي للمرشد
                    createSmartAlert('pattern_detected', 'تكرار شغب', 
                                    "الطالب يحتاج متابعة - تكرر شغبه $misbehave_count مرات",
                                    getCounselorId(), ['student_id' => $student_id]);
                }
            }
        }
    }
    
    $_SESSION['success'] = 'تم حفظ التحضير بنجاح';
    redirect($_SERVER['PHP_SELF'] . '?schedule=' . $schedule_id);
}

// الحصول على الحصة المحددة
$selected_schedule = $_GET['schedule'] ?? ($schedules[0]['Schedule_ID'] ?? 0);

// الحصول على تفاصيل الحصة
$stmt = $conn->prepare("
    SELECT 
        sch.*,
        c.Class_Name,
        c.Class_ID,
        sub.Subject_Name,
        sub.Subject_ID,
        u.Full_Name as Teacher_Name,
        (SELECT COUNT(*) FROM substitution_log sl WHERE sl.Original_Schedule_ID = sch.Schedule_ID AND sl.Sub_Date = ?) as is_substitution
    FROM schedules sch
    JOIN teaching_assignments ta ON sch.Assignment_ID = ta.Assignment_ID
    JOIN classes c ON ta.Class_ID = c.Class_ID
    JOIN subjects sub ON ta.Subject_ID = sub.Subject_ID
    JOIN users u ON ta.Teacher_ID = u.User_ID
    WHERE sch.Schedule_ID = ?
");
$stmt->bind_param("si", $today, $selected_schedule);
$stmt->execute();
$schedule = $stmt->get_result()->fetch_assoc();

if (!$schedule) {
    die('الحصة غير موجودة');
}

// الحصول على طلاب الفصل
$students = getStudentsByClass($schedule['Class_ID']);

// الحصول على التحضير السابق لهذه الحصة
$stmt = $conn->prepare("
    SELECT * FROM attendance_log 
    WHERE Schedule_ID = ? AND Date = ?
");
$stmt->bind_param("is", $selected_schedule, $today);
$stmt->execute();
$existing_attendance = $stmt->get_result();
$attendance_map = [];
while ($row = $existing_attendance->fetch_assoc()) {
    $attendance_map[$row['Student_ID']] = $row;
}

// الحصول على الموسم الحالي
$current_season = getCurrentSeason();

// رسالة نجاح
$success_message = $_SESSION['success'] ?? '';
unset($_SESSION['success']);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تحضير الحصة - <?php echo SYSTEM_NAME ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, sans-serif;
        }
        
        body {
            background: #f0f2f5;
            min-height: 100vh;
        }
        
        .navbar {
            background: linear-gradient(135deg, #1e3c72, #2a5298);
            color: white;
            padding: 15px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .navbar h2 {
            font-size: 1.3em;
        }
        
        .navbar .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .navbar .user-info span {
            background: rgba(255,255,255,0.1);
            padding: 8px 15px;
            border-radius: 20px;
            font-size: 0.9em;
        }
        
        .navbar .user-info a {
            color: white;
            text-decoration: none;
            background: #00c9b7;
            padding: 8px 15px;
            border-radius: 20px;
            font-size: 0.9em;
            transition: background 0.3s;
        }
        
        .navbar .user-info a:hover {
            background: #00b3a0;
        }
        
        .container {
            max-width: 1200px;
            margin: 30px auto;
            padding: 0 20px;
        }
        
        .schedule-tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 30px;
            flex-wrap: wrap;
        }
        
        .schedule-tab {
            background: white;
            padding: 15px 25px;
            border-radius: 10px;
            text-decoration: none;
            color: #1e3c72;
            font-weight: 600;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            transition: all 0.3s;
            border: 2px solid transparent;
        }
        
        .schedule-tab:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }
        
        .schedule-tab.active {
            border-color: #00c9b7;
            background: #e6f7f5;
        }
        
        .schedule-tab.substitution {
            background: #fff3cd;
            border-right: 4px solid #ffc107;
        }
        
        .schedule-tab .lesson-time {
            display: block;
            font-size: 0.8em;
            color: #666;
            margin-top: 5px;
        }
        
        .schedule-header {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-right: 5px solid #00c9b7;
        }
        
        .schedule-header h3 {
            color: #1e3c72;
            font-size: 1.3em;
        }
        
        .schedule-header .badge {
            background: #1e3c72;
            color: white;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 0.9em;
        }
        
        .schedule-header .substitution-badge {
            background: #ffc107;
            color: #1e3c72;
        }
        
        .success-message {
            background: #d4edda;
            color: #155724;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-right: 4px solid #28a745;
        }
        
        .attendance-table {
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        
        .attendance-table table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .attendance-table th {
            background: #1e3c72;
            color: white;
            padding: 15px;
            font-weight: 600;
        }
        
        .attendance-table td {
            padding: 15px;
            border-bottom: 1px solid #dee2e6;
        }
        
        .attendance-table tr:hover {
            background: #f8f9fa;
        }
        
        .student-timeline {
            display: flex;
            gap: 5px;
            align-items: center;
        }
        
        .timeline-icon {
            width: 35px;
            height: 35px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
            cursor: help;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        
        .status-select {
            padding: 8px;
            border: 2px solid #dee2e6;
            border-radius: 8px;
            font-size: 0.95em;
            width: 100px;
        }
        
        .status-select option {
            padding: 5px;
        }
        
        .evidence-btn {
            background: #fd7e14;
            color: white;
            border: none;
            padding: 8px 12px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 0.9em;
            transition: background 0.3s;
        }
        
        .evidence-btn:hover {
            background: #e06b00;
        }
        
        .save-btn {
            background: #1e3c72;
            color: white;
            border: none;
            padding: 12px 30px;
            border-radius: 8px;
            font-size: 1.1em;
            font-weight: bold;
            cursor: pointer;
            transition: background 0.3s;
            margin-top: 20px;
        }
        
        .save-btn:hover {
            background: #2a5298;
        }
        
        .notes-input {
            width: 150px;
            padding: 8px;
            border: 1px solid #dee2e6;
            border-radius: 5px;
        }
        
        .ai-suggestion {
            background: #e2f0fd;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-right: 4px solid #17a2b8;
        }
        
        .ai-suggestion h4 {
            color: #1e3c72;
            margin-bottom: 5px;
        }
        
        @media (max-width: 768px) {
            .attendance-table {
                overflow-x: auto;
            }
            
            .schedule-tabs {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <div class="navbar">
        <h2>🏫 <?php echo SYSTEM_NAME ?> - تحضير الحصص</h2>
        <div class="user-info">
            <span>👤 <?php echo htmlspecialchars($current_user['Full_Name']) ?></span>
            <span>📌 <?php 
                $roles = [
                    'admin' => 'مدير',
                    'vice_principal' => 'وكيل',
                    'teacher' => 'معلم',
                    'counselor' => 'مرشد',
                    'parent' => 'ولي أمر',
                    'maintenance' => 'مشرف صيانة'
                ];
                echo $roles[$current_user['Primary_Role']] ?? $current_user['Primary_Role'];
            ?></span>
            <a href="../logout.php">تسجيل الخروج</a>
        </div>
    </div>
    
    <div class="container">
        <!-- تبويبات الحصص -->
        <div class="schedule-tabs">
            <?php foreach ($schedules as $s): 
                $active = ($s['Schedule_ID'] == $selected_schedule) ? 'active' : '';
                $sub_class = ($s['is_substitution'] > 0) ? 'substitution' : '';
            ?>
                <a href="?schedule=<?php echo $s['Schedule_ID'] ?>" 
                   class="schedule-tab <?php echo $active . ' ' . $sub_class ?>">
                    الحصة <?php echo $s['Lesson_Number'] ?> 
                    <span class="lesson-time"><?php echo $s['Start_Time'] ?> - <?php echo $s['End_Time'] ?></span>
                    <?php if ($s['is_substitution'] > 0): ?>
                        <span style="display:block; font-size:0.8em; color:#856404;">⭐ حصة انتظار</span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
        
        <!-- رسالة نجاح -->
        <?php if ($success_message): ?>
            <div class="success-message">✅ <?php echo $success_message ?></div>
        <?php endif; ?>
        
        <!-- رأس الحصة الحالية -->
        <div class="schedule-header">
            <div>
                <h3>
                    <?php echo $schedule['Class_Name'] ?> - <?php echo $schedule['Subject_Name'] ?>
                    <?php if ($schedule['is_substitution'] > 0): ?>
                        <span class="badge substitution-badge">⭐ حصة انتظار (لا تحسب في الدرجات)</span>
                    <?php endif; ?>
                </h3>
                <p>الحصة <?php echo $schedule['Lesson_Number'] ?> | <?php echo $schedule['Start_Time'] ?> - <?php echo $schedule['End_Time'] ?></p>
            </div>
            <div>
                <span class="badge">عدد الطلاب: <?php echo count($students) ?></span>
            </div>
        </div>
        
        <!-- نموذج التحضير -->
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="schedule_id" value="<?php echo $selected_schedule ?>">
            <input type="hidden" name="current_lesson" value="<?php echo $schedule['Lesson_Number'] ?>">
            
            <div class="attendance-table">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>الطالب</th>
                            <th>مسار اليوم</th>
                            <th>الحالة</th>
                            <th>شاهد</th>
                            <th>ملاحظات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($students as $index => $student): 
                            $existing = $attendance_map[$student['Student_ID']] ?? null;
                            $selected_status = $existing['Status_Code'] ?? '';
                            
                            // الحصول على مسار الطالب
                            $timeline = getStudentTimeline($student['Student_ID'], $schedule['Lesson_Number'], $today);
                            
                            // تحليل سريع للمساعد الذكي
                            $absent_count = count(array_filter($timeline, fn($t) => $t['Status_Code'] == 'غ'));
                            $misbehave_count = count(array_filter($timeline, fn($t) => $t['Status_Code'] == 'ش'));
                            $positive_count = count(array_filter($timeline, fn($t) => $t['Status_Code'] == 'ج'));
                        ?>
                            <tr>
                                <td><?php echo $index + 1 ?></td>
                                <td><?php echo htmlspecialchars($student['Student_Name']) ?></td>
                                <td>
                                    <div class="student-timeline" title="الحصص السابقة">
                                        <?php foreach ($timeline as $t): ?>
                                            <span class="timeline-icon <?php echo getStatusColor($t['Status_Code']) ?>" 
                                                  title="<?php echo $t['Subject_Name'] ?> - <?php echo $t['Teacher_Name'] ?>">
                                                <?php echo getStatusIcon($t['Status_Code']) ?>
                                                <?php if ($t['has_evidence']): ?>📸<?php endif; ?>
                                            </span>
                                        <?php endforeach; ?>
                                        
                                        <?php if (empty($timeline)): ?>
                                            <span style="color:#999;">لا توجد حصص سابقة</span>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <!-- تنبيهات ذكية سريعة -->
                                    <?php if ($absent_count >= 3): ?>
                                        <div style="color:#dc3545; font-size:0.8em; margin-top:5px;">
                                            ⚠️ غائب <?php echo $absent_count ?> حصص
                                        </div>
                                    <?php elseif ($misbehave_count >= 2): ?>
                                        <div style="color:#856404; font-size:0.8em; margin-top:5px;">
                                            ⚠️ تكرر شغبه
                                        </div>
                                    <?php elseif ($positive_count >= 2): ?>
                                        <div style="color:#28a745; font-size:0.8em; margin-top:5px;">
                                            🌟 يوم مميز
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <select name="students[<?php echo $student['Student_ID'] ?>][status]" class="status-select">
                                        <option value="">-- اختر --</option>
                                        <option value="ج" <?php echo $selected_status == 'ج' ? 'selected' : ?>>🌟 إيجابي (ج)</option>
                                        <option value="ح" <?php echo $selected_status == 'ح' ? 'selected' : ?>>🟢 حاضر (ح)</option>
                                        <option value="م" <?php echo $selected_status == 'م' ? 'selected' : ?>>🔵 مستأذن (م)</option>
                                        <option value="ذ" <?php echo $selected_status == 'ذ' ? 'selected' : ?>>🔵 غائب بعذر (ذ)</option>
                                        <option value="ت" <?php echo $selected_status == 'ت' ? 'selected' : ?>>🟡 متأخر (ت)</option>
                                        <option value="ن" <?php echo $selected_status == 'ن' ? 'selected' : ?>>💤 نائم (ن)</option>
                                        <option value="ش" <?php echo $selected_status == 'ش' ? 'selected' : ?>>⚠️ مشاغب (ش)</option>
                                        <option value="غ" <?php echo $selected_status == 'غ' ? 'selected' : ?>>🔴 غائب (غ)</option>
                                        <option value="هـ" <?php echo $selected_status == 'هـ' ? 'selected' : ?>>🏃 هارب (هـ)</option>
                                    </select>
                                </td>
                                <td>
                                    <input type="file" name="evidence_<?php echo $student['Student_ID'] ?>" 
                                           accept="image/*,.pdf" style="display:none;" 
                                           id="evidence_<?php echo $student['Student_ID'] ?>">
                                    <button type="button" class="evidence-btn" onclick="document.getElementById('evidence_<?php echo $student['Student_ID'] ?>').click()">
                                        📎 رفع شاهد
                                    </button>
                                </td>
                                <td>
                                    <input type="text" name="students[<?php echo $student['Student_ID'] ?>][notes]" 
                                           class="notes-input" placeholder="ملاحظات"
                                           value="<?php echo htmlspecialchars($existing['Notes'] ?? '') ?>">
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <div style="text-align: left;">
                <button type="submit" name="save_attendance" class="save-btn">💾 حفظ التحضير</button>
            </div>
        </form>
    </div>
    
    <script>
        // إظهار اسم الملف بعد الاختيار
        document.querySelectorAll('input[type="file"]').forEach(input => {
            input.addEventListener('change', function() {
                if (this.files.length > 0) {
                    const btn = this.nextElementSibling;
                    btn.innerHTML = '📎 ' + this.files[0].name;
                }
            });
        });
        
        // تأكيد قبل رفع شاهد للحالات الشديدة
        document.querySelectorAll('.status-select').forEach(select => {
            select.addEventListener('change', function() {
                if (this.value === 'ش' || this.value === 'هـ') {
                    const row = this.closest('tr');
                    const evidenceBtn = row.querySelector('.evidence-btn');
                    if (evidenceBtn) {
                        evidenceBtn.style.background = '#dc3545';
                        evidenceBtn.title = 'يفضل رفع شاهد لهذه الحالة';
                    }
                }
            });
        });
    </script>
</body>
</html>