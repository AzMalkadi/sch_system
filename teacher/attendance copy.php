<?php
/**
 * تحضير الحصص - Teacher Attendance
 * الإصدار: 7.7 (نسخة كاملة مع جميع الدوال)
 * التاريخ: 11 مارس 2026
 */

// =============================================================================
// Header
// =============================================================================

define('ACCESS_ALLOWED', true);
require_once '../config.php';
require_once '../conn.php';
require_once '../functions.php';
require_once '../auth.php';

checkTeacher();

$current_user = currentUser();
$teacher_id = $_SESSION['user_id'];
$today = date('Y-m-d');
$day_of_week = date('l');

// =============================================================================
// معالجة التحضير
// =============================================================================

$message = '';
$error = '';

// جلب جدول المعلم لليوم
$today_schedule = teacherSchedule($teacher_id, $day_of_week);

// الحصة المحددة
$selected_schedule = isset($_GET['schedule']) ? (int)$_GET['schedule'] : 0;

// إذا لم يتم تحديد حصة، خذ أول حصة
if ($selected_schedule == 0 && !empty($today_schedule)) {
    $selected_schedule = $today_schedule[0]['Schedule_ID'];
}

// =============================================================================
// جلب تفاصيل الحصة
// =============================================================================

$current_lesson = null;
if ($selected_schedule) {
    // محاولة جلب الحصة من جدول اليوم أولاً
    foreach ($today_schedule as $lesson) {
        if ($lesson['Schedule_ID'] == $selected_schedule) {
            $current_lesson = $lesson;
            break;
        }
    }
    
    // إذا لم نجدها، نجلبها مباشرة من قاعدة البيانات
    if (!$current_lesson) {
        $current_lesson = dbRow("
            SELECT 
                sch.Schedule_ID,
                sch.Lesson_Number,
                sch.Start_Time,
                sch.End_Time,
                sch.Is_Official,
                c.Class_ID,
                c.Class_Name,
                sub.Subject_ID,
                sub.Subject_Name,
                u.Full_Name as Teacher_Name,
                (SELECT COUNT(*) FROM " . TBL_SUBSTITUTION_LOG . " sl 
                 WHERE sl.Original_Schedule_ID = sch.Schedule_ID 
                 AND sl.Sub_Date = ?) as is_sub
            FROM " . TBL_SCHEDULES . " sch
            JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON sch.Assignment_ID = ta.Assignment_ID
            JOIN " . TBL_CLASSES . " c ON ta.Class_ID = c.Class_ID
            JOIN " . TBL_SUBJECTS . " sub ON ta.Subject_ID = sub.Subject_ID
            JOIN " . TBL_USERS . " u ON ta.Teacher_ID = u.User_ID
            WHERE sch.Schedule_ID = ?
        ", [$today, $selected_schedule]);
    }
}

// =============================================================================
// جلب طلاب الفصل
// =============================================================================

$students = [];
$class_id = '';

if ($current_lesson) {
    // التأكد من وجود Class_ID
    if (isset($current_lesson['Class_ID']) && !empty($current_lesson['Class_ID'])) {
        $class_id = $current_lesson['Class_ID'];
    } else {
        // إذا لم يكن موجوداً، حاول استخراجه
        $class_id = dbVal("
            SELECT ta.Class_ID 
            FROM " . TBL_SCHEDULES . " s
            JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON s.Assignment_ID = ta.Assignment_ID
            WHERE s.Schedule_ID = ?
        ", [$selected_schedule]);
        
        if ($class_id) {
            $current_lesson['Class_ID'] = $class_id;
        }
    }
    
    // الآن جلب الطلاب
    if (!empty($class_id)) {
        $students = studentsByClass($class_id);
        
        // إذا كانت الدالة لا تجلب شيئاً، استخدم استعلام مباشر
        if (empty($students)) {
            $students = dbAll("SELECT * FROM " . TBL_STUDENTS . " WHERE Class_ID = ? AND is_active = 1 ORDER BY Student_Name", [$class_id]);
        }
    }
}

// =============================================================================
// جلب التحضير السابق والإحصائيات
// =============================================================================

$attendance_map = [];
$timeline_map = [];
$stats_map = [];

if ($current_lesson && !empty($students)) {
    // جلب التحضير السابق لهذه الحصة اليوم
    $existing = dbAll("
        SELECT * FROM " . TBL_ATTENDANCE_LOG . " 
        WHERE Schedule_ID = ? AND Date = ?
    ", [$selected_schedule, $today]);
    
    foreach ($existing as $e) {
        $attendance_map[$e['Student_ID']] = $e;
    }
    
    // جلب مسار وإحصائيات كل طالب
    foreach ($students as $student) {
        // التحقق من وجود الدالة قبل استخدامها
        if (function_exists('getStudentTimeline')) {
            $timeline_map[$student['Student_ID']] = getStudentTimeline($student['Student_ID'], $current_lesson['Lesson_Number'], $today);
        } else {
            // دالة بديلة في حالة عدم وجود الدالة
            $timeline_map[$student['Student_ID']] = [];
        }
        $stats_map[$student['Student_ID']] = studentStats($student['Student_ID']);
    }
    
    // جلب إعدادات الوقت لهذه الحصة
    $class = classById($class_id);
    $level_id = $class['Level_ID'] ?? 3;
    $season = getCurrentSeason();
    $duration = getDurationSettings($season['Season_ID'], $level_id);
}

// ==========================================
// حفظ التحضير
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_attendance'])) {
    $schedule_id = (int)$_POST['schedule_id'];
    $students_data = $_POST['students'] ?? [];
    $attendance_date = $_POST['attendance_date'] ?? $today;
    
    // التحقق من صلاحية المعلم لهذه الحصة
    $can_teach = dbVal("
        SELECT COUNT(*) FROM " . TBL_SCHEDULES . " s
        LEFT JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON s.Assignment_ID = ta.Assignment_ID
        LEFT JOIN " . TBL_SUBSTITUTION_LOG . " sl ON s.Schedule_ID = sl.Original_Schedule_ID 
            AND sl.Sub_Date = ?
        WHERE s.Schedule_ID = ? 
            AND (ta.Teacher_ID = ? OR sl.Sub_Teacher_ID = ?)
    ", [$attendance_date, $schedule_id, $teacher_id, $teacher_id]);
    
    if (!$can_teach) {
        $error = 'لا يمكنك تحضير هذه الحصة';
    } else {
        $success_count = 0;
        $total_students = count($students_data);
        
        foreach ($students_data as $student_id => $data) {
            $status_code = $data['status'] ?? '';
            $notes = clean($data['notes'] ?? '');
            
            if (!empty($status_code)) {
                // تسجيل التحضير
                $log_id = recordAttendance($student_id, $schedule_id, $status_code, $teacher_id, $notes);
                
                if ($log_id) {
                    $success_count++;
                    
                    // رفع شاهد إذا وجد
                    if (isset($_FILES['evidence_' . $student_id]) && $_FILES['evidence_' . $student_id]['error'] == 0) {
                        uploadEvidence('attendance', $log_id, $_FILES['evidence_' . $student_id], $teacher_id, $notes);
                    }
                    
                    // إنشاء إحالة إذا كان الرمز ش أو هـ
                    if (in_array($status_code, ['ش', 'هـ'])) {
                        // استخدام الدالة بأمان
                        $timeline = [];
                        if (function_exists('getStudentTimeline')) {
                            $timeline = getStudentTimeline($student_id, $current_lesson['Lesson_Number'] ?? 0, $attendance_date);
                        }
                        $misbehave_count = count(array_filter($timeline, fn($t) => ($t['Status_Code'] ?? '') == 'ش'));
                        
                        $to_role = ($status_code == 'ش') ? 'vice_principal' : 'counselor';
                        
                        createReferral($student_id, $teacher_id, $to_role, $status_code, $log_id, 
                                      "تكرر الشغب " . ($misbehave_count + 1) . " مرات اليوم");
                    }
                }
            }
        }
        
        if ($success_count == $total_students) {
            $_SESSION['message'] = 'تم تسجيل جميع الطلاب بنجاح';
        } else {
            $_SESSION['message'] = "تم تسجيل $success_count من $total_students طالب";
        }
        
        logAct('attendance', "تحضير حصة $schedule_id: $success_count طالب");
        redirect('attendance.php?schedule=' . $schedule_id);
    }
}

// معالجة الرسائل
$message = $_SESSION['message'] ?? $message;
$error = $_SESSION['error'] ?? $error;
unset($_SESSION['message'], $_SESSION['error']);

// =============================================================================
// UI
// =============================================================================

include '../includes/header.php';
?>

<style>
.attendance-container {
    max-width: 1400px;
    margin: 0 auto;
}

.lesson-tabs {
    display: flex;
    gap: 10px;
    margin-bottom: 25px;
    flex-wrap: wrap;
}

.lesson-tab {
    background: white;
    padding: 15px 25px;
    border-radius: 10px;
    text-decoration: none;
    color: var(--dark);
    font-weight: 600;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    transition: all 0.3s;
    border: 2px solid transparent;
    flex: 1;
    min-width: 150px;
    text-align: center;
}

.lesson-tab:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.2);
}

.lesson-tab.active {
    border-color: var(--accent);
    background: #e6f7f5;
}

.lesson-tab.substitution {
    background: #fff3cd;
    border-right: 4px solid var(--warning);
}

.lesson-tab .lesson-time {
    display: block;
    font-size: 0.8em;
    color: #666;
    margin-top: 5px;
}

.lesson-header {
    background: white;
    padding: 20px;
    border-radius: 10px;
    margin-bottom: 20px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    display: flex;
    justify-content: space-between;
    align-items: center;
    border-right: 5px solid var(--accent);
}

.lesson-header h3 {
    color: var(--primary);
    font-size: 1.3em;
}

.lesson-header .badge {
    background: var(--primary);
    color: white;
    padding: 5px 15px;
    border-radius: 20px;
}

.time-info {
    background: #e2f0fd;
    padding: 10px 15px;
    border-radius: 8px;
    margin-bottom: 15px;
    border-right: 4px solid var(--info);
}

.student-count {
    background: var(--info);
    color: white;
    padding: 5px 15px;
    border-radius: 20px;
    font-weight: bold;
}

.attendance-table {
    background: white;
    border-radius: 10px;
    overflow: hidden;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    margin-bottom: 20px;
}

.attendance-table table {
    width: 100%;
    border-collapse: collapse;
}

.attendance-table th {
    background: var(--primary);
    color: white;
    padding: 15px;
    font-weight: 600;
}

.attendance-table td {
    padding: 15px;
    border-bottom: 1px solid var(--border);
    vertical-align: middle;
}

.attendance-table tr:hover {
    background: var(--light);
}

.student-timeline {
    display: flex;
    gap: 5px;
    align-items: center;
    flex-wrap: wrap;
}

.timeline-icon {
    width: 35px;
    height: 35px;
    border-radius: 50%;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
    cursor: help;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    position: relative;
}

.timeline-icon.has-evidence::after {
    content: "📸";
    position: absolute;
    top: -5px;
    right: -5px;
    font-size: 10px;
}

.status-select {
    padding: 8px;
    border: 2px solid var(--border);
    border-radius: 8px;
    font-size: 0.95em;
    width: 120px;
    background: white;
}

.evidence-btn {
    background: var(--info);
    color: white;
    border: none;
    padding: 8px 12px;
    border-radius: 8px;
    cursor: pointer;
    font-size: 0.9em;
    transition: all 0.3s;
    display: inline-flex;
    align-items: center;
    gap: 5px;
}

.evidence-btn:hover {
    background: #138496;
    transform: translateY(-2px);
}

.evidence-btn.has-file {
    background: var(--success);
}

.notes-input {
    width: 150px;
    padding: 8px;
    border: 2px solid var(--border);
    border-radius: 8px;
}

.save-btn {
    background: var(--primary);
    color: white;
    border: none;
    padding: 15px 40px;
    border-radius: 8px;
    font-size: 1.2em;
    font-weight: bold;
    cursor: pointer;
    transition: all 0.3s;
    margin-top: 20px;
}

.save-btn:hover {
    background: var(--secondary);
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.2);
}

.ai-suggestion {
    background: #e2f0fd;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
    border-right: 4px solid var(--info);
    display: flex;
    align-items: center;
    gap: 10px;
}

.student-stats {
    display: flex;
    gap: 5px;
    margin-top: 5px;
}

.stat-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    display: inline-block;
}

.stat-dot.present { background: var(--success); }
.stat-dot.absent { background: var(--danger); }
.stat-dot.misbehave { background: var(--warning); }
.stat-dot.positive { background: var(--info); }

.stats-summary {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 15px;
    margin-top: 20px;
}

.summary-card {
    background: white;
    padding: 15px;
    border-radius: 8px;
    text-align: center;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
}

.summary-number {
    font-size: 1.8em;
    font-weight: bold;
    color: var(--primary);
}

.summary-label {
    color: #666;
    font-size: 0.9em;
}

.quick-actions {
    display: flex;
    gap: 10px;
    margin-top: 20px;
    flex-wrap: wrap;
}

.quick-action {
    background: #f8f9fa;
    padding: 10px 15px;
    border-radius: 5px;
    text-decoration: none;
    color: var(--dark);
    display: flex;
    align-items: center;
    gap: 5px;
    transition: all 0.3s;
}

.quick-action:hover {
    background: var(--primary);
    color: white;
}
</style>

<div class="attendance-container">
    <!-- ===== رسائل التنبيه ===== -->
    <?php if ($message): ?>
        <div class="message success">
            <i class="fas fa-check-circle"></i>
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>
    
    <?php if ($error): ?>
        <div class="message error">
            <i class="fas fa-exclamation-circle"></i>
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <?php if (empty($today_schedule)): ?>
        <!-- ===== لا توجد حصص اليوم ===== -->
        <div class="card" style="text-align: center; padding: 50px;">
            <i class="fas fa-calendar-times" style="font-size: 4em; color: #ccc; margin-bottom: 20px;"></i>
            <h3>لا توجد حصص اليوم</h3>
            <p style="color: #666; margin-top: 10px;">يمكنك مراجعة جدولك الأسبوعي أو التواصل مع الإدارة</p>
            <a href="schedule.php" class="btn btn-primary" style="margin-top: 20px;">
                <i class="fas fa-calendar-alt"></i> عرض جدولي
            </a>
        </div>
    <?php else: ?>
        <!-- ===== تبويبات الحصص ===== -->
        <div class="lesson-tabs">
            <?php foreach ($today_schedule as $lesson): 
                $active = ($lesson['Schedule_ID'] == $selected_schedule) ? 'active' : '';
                $sub_class = $lesson['is_sub'] ? 'substitution' : '';
            ?>
                <a href="?schedule=<?= $lesson['Schedule_ID'] ?>" 
                   class="lesson-tab <?= $active . ' ' . $sub_class ?>">
                    <div><strong>الحصة <?= $lesson['Lesson_Number'] ?></strong></div>
                    <div><?= htmlspecialchars($lesson['Subject_Name']) ?></div>
                    <div class="lesson-time"><?= htmlspecialchars($lesson['Class_Name']) ?></div>
                    <?php if ($lesson['is_sub']): ?>
                        <span class="badge badge-warning" style="margin-top: 5px;">⭐ حصة انتظار</span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if ($current_lesson): ?>
            <!-- ===== معلومات الوقت للموسم الحالي ===== -->
            <?php if (isset($duration)): ?>
                <div class="time-info">
                    <i class="fas fa-clock"></i>
                    <strong>معلومات الوقت:</strong>
                    الموسم: <?= currentSeasonName() ?> |
                    مدة الحصة: <?= $duration['Lesson_Duration'] ?> دقيقة |
                    الفسحة: <?= $duration['Break_Duration'] > 0 ? $duration['Break_Duration'] . ' دقيقة' : 'لا توجد' ?> |
                    الصلاة: <?= $duration['Prayer_Duration'] ? $duration['Prayer_Duration'] . ' دقيقة' : 'لا توجد' ?>
                </div>
            <?php endif; ?>

            <!-- ===== رأس الحصة الحالية ===== -->
            <div class="lesson-header">
                <div>
                    <h3>
                        <i class="fas fa-door-open"></i>
                        <?= htmlspecialchars($current_lesson['Class_Name'] ?? 'غير معروف') ?> - 
                        <?= htmlspecialchars($current_lesson['Subject_Name'] ?? 'غير معروف') ?>
                        <?php if (isset($current_lesson['is_sub']) && $current_lesson['is_sub']): ?>
                            <span class="badge badge-warning" style="margin-right: 10px;">⭐ حصة انتظار</span>
                        <?php endif; ?>
                    </h3>
                    <p style="margin-top: 5px; color: #666;">
                        <i class="fas fa-clock"></i> الحصة <?= $current_lesson['Lesson_Number'] ?? '?' ?> 
                        | <span class="student-count"><?= count($students) ?> طالب</span>
                        <?php if (isset($current_lesson['Start_Time']) && $current_lesson['Start_Time']): ?>
                            | <?= substr($current_lesson['Start_Time'], 0, 5) ?> - <?= substr($current_lesson['End_Time'], 0, 5) ?>
                        <?php endif; ?>
                    </p>
                </div>
                <div>
                    <span class="badge"><?= fDateAr($today) ?></span>
                </div>
            </div>

            <!-- ===== إذا لم يكن هناك طلاب، عرض رسالة ===== -->
            <?php if (empty($students)): ?>
                <div class="card" style="text-align: center; padding: 50px;">
                    <i class="fas fa-user-slash" style="font-size: 4em; color: #ccc; margin-bottom: 20px;"></i>
                    <h3>لا يوجد طلاب في هذا الفصل</h3>
                    <p style="color: #666; margin-top: 10px;">يرجى التواصل مع الإدارة لإضافة طلاب إلى الفصل</p>
                    <p style="color: #999; font-size: 0.9em; margin-top: 10px;">معرف الفصل: <?= $class_id ?: 'غير معروف' ?></p>
                </div>
            <?php else: ?>
                <!-- ===== نموذج التحضير ===== -->
                <form method="POST" enctype="multipart/form-data" id="attendanceForm">
                    <input type="hidden" name="schedule_id" value="<?= $selected_schedule ?>">
                    <input type="hidden" name="current_lesson" value="<?= $current_lesson['Lesson_Number'] ?? 0 ?>">
                    <input type="hidden" name="attendance_date" value="<?= $today ?>">

                    <div class="attendance-table">
                        <table>
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>الطالب</th>
                                    <th>مسار اليوم</th>
                                    <th>إحصائيات</th>
                                    <th>الحالة</th>
                                    <th>شاهد</th>
                                    <th>ملاحظات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($students as $index => $student): 
                                    $existing = $attendance_map[$student['Student_ID']] ?? null;
                                    $selected_status = $existing['Status_Code'] ?? '';
                                    $timeline = $timeline_map[$student['Student_ID']] ?? [];
                                    $stats = $stats_map[$student['Student_ID']] ?? [];
                                    
                                    $absent_count = $stats['absent'] ?? 0;
                                    $misbehave_count = $stats['misbehave'] ?? 0;
                                    $positive_count = $stats['positive'] ?? 0;
                                ?>
                                    <tr>
                                        <td><?= $index + 1 ?></td>
                                        <td>
                                            <strong><?= htmlspecialchars($student['Student_Name']) ?></strong>
                                            <?php if ($absent_count > 5): ?>
                                                <span class="badge badge-danger" title="غياب متكرر">غ</span>
                                            <?php endif; ?>
                                            <?php if ($misbehave_count > 3): ?>
                                                <span class="badge badge-warning" title="سلوك متكرر">ش</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="student-timeline">
                                                <?php foreach ($timeline as $t): 
                                                    $icon = statusIcon($t['Status_Code'] ?? '');
                                                    $color = statusColor($t['Status_Code'] ?? '');
                                                    $title = "حصة {$t['Lesson_Number']}: {$t['Subject_Name']}";
                                                ?>
                                                    <span class="timeline-icon <?= $color ?> <?= ($t['has_evidence'] ?? false) ? 'has-evidence' : '' ?>"
                                                          title="<?= $title ?>">
                                                        <?= $icon ?>
                                                    </span>
                                                <?php endforeach; ?>
                                                <?php if (empty($timeline)): ?>
                                                    <span style="color:#999;">-</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="student-stats">
                                                <span class="stat-dot present" title="حضور: <?= $stats['present'] ?? 0 ?>"></span>
                                                <span class="stat-dot absent" title="غياب: <?= $stats['absent'] ?? 0 ?>"></span>
                                                <span class="stat-dot misbehave" title="مشاغب: <?= $stats['misbehave'] ?? 0 ?>"></span>
                                                <span class="stat-dot positive" title="إيجابي: <?= $stats['positive'] ?? 0 ?>"></span>
                                            </div>
                                        </td>
                                        <td>
                                            <select name="students[<?= $student['Student_ID'] ?>][status]" class="status-select">
                                                <option value="">-- اختر --</option>
                                                <option value="ج" <?= $selected_status == 'ج' ? 'selected' : '' ?>>🌟 إيجابي (ج)</option>
                                                <option value="ح" <?= $selected_status == 'ح' ? 'selected' : '' ?>>🟢 حاضر (ح)</option>
                                                <option value="م" <?= $selected_status == 'م' ? 'selected' : '' ?>>🔵 مستأذن (م)</option>
                                                <option value="ذ" <?= $selected_status == 'ذ' ? 'selected' : '' ?>>🔵 غائب بعذر (ذ)</option>
                                                <option value="ت" <?= $selected_status == 'ت' ? 'selected' : '' ?>>🟡 متأخر (ت)</option>
                                                <option value="ن" <?= $selected_status == 'ن' ? 'selected' : '' ?>>💤 نائم (ن)</option>
                                                <option value="ش" <?= $selected_status == 'ش' ? 'selected' : '' ?>>⚠️ مشاغب (ش)</option>
                                                <option value="غ" <?= $selected_status == 'غ' ? 'selected' : '' ?>>🔴 غائب (غ)</option>
                                                <option value="هـ" <?= $selected_status == 'هـ' ? 'selected' : '' ?>>🏃 هارب (هـ)</option>
                                            </select>
                                        </td>
                                        <td>
                                            <input type="file" name="evidence_<?= $student['Student_ID'] ?>" 
                                                   accept=".jpg,.jpeg,.png,.pdf" style="display:none;" 
                                                   id="evidence_<?= $student['Student_ID'] ?>"
                                                   onchange="updateEvidenceButton(<?= $student['Student_ID'] ?>)">
                                            <button type="button" class="evidence-btn" id="btn_<?= $student['Student_ID'] ?>"
                                                    onclick="document.getElementById('evidence_<?= $student['Student_ID'] ?>').click()">
                                                <i class="fas fa-camera"></i> إضافة شاهد
                                            </button>
                                        </td>
                                        <td>
                                            <input type="text" name="students[<?= $student['Student_ID'] ?>][notes]" 
                                                   class="notes-input" placeholder="ملاحظات"
                                                   value="<?= htmlspecialchars($existing['Notes'] ?? '') ?>">
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- ===== نصائح المساعد الذكي ===== -->
                    <?php
                    $total_present = count(array_filter($students, function($s) use ($attendance_map) {
                        return isset($attendance_map[$s['Student_ID']]) && in_array($attendance_map[$s['Student_ID']]['Status_Code'], ['ح','ج','م','ذ']);
                    }));
                    $total_absent = count($students) - $total_present;
                    
                    if ($total_absent > 3): ?>
                        <div class="ai-suggestion">
                            <i class="fas fa-robot" style="font-size: 2em; color: var(--info);"></i>
                            <div>
                                <strong>تنبيه ذكي:</strong> يوجد <?= $total_absent ?> طالب غائب حتى الآن. هل تريد إرسال إشعارات لأولياء الأمور؟
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- ===== إحصائيات سريعة ===== -->
                    <div class="stats-summary">
                        <div class="summary-card">
                            <div class="summary-number"><?= count($students) ?></div>
                            <div class="summary-label">إجمالي الطلاب</div>
                        </div>
                        <div class="summary-card">
                            <div class="summary-number" style="color: var(--success);"><?= $total_present ?></div>
                            <div class="summary-label">مسجلين</div>
                        </div>
                        <div class="summary-card">
                            <div class="summary-number" style="color: var(--warning);"><?= count($students) - $total_present ?></div>
                            <div class="summary-label">متبقي</div>
                        </div>
                    </div>

                    <!-- ===== أزرار الإجراءات السريعة ===== -->
                    <div class="quick-actions">
                        <button type="button" class="quick-action" onclick="markAllPresent()">
                            <i class="fas fa-check-circle"></i> تحديد الكل حاضر
                        </button>
                        <button type="button" class="quick-action" onclick="markAllAbsent()">
                            <i class="fas fa-times-circle"></i> تحديد الكل غائب
                        </button>
                        <button type="button" class="quick-action" onclick="clearAll()">
                            <i class="fas fa-undo"></i> إعادة تعيين
                        </button>
                    </div>

                    <!-- ===== زر الحفظ ===== -->
                    <div style="text-align: left;">
                        <button type="submit" name="save_attendance" class="save-btn">
                            <i class="fas fa-save"></i> حفظ التحضير
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</div>

<script>
function updateEvidenceButton(studentId) {
    const input = document.getElementById('evidence_' + studentId);
    const btn = document.getElementById('btn_' + studentId);
    
    if (input.files.length > 0) {
        btn.innerHTML = '<i class="fas fa-check"></i> ' + input.files[0].name;
        btn.classList.add('has-file');
    } else {
        btn.innerHTML = '<i class="fas fa-camera"></i> إضافة شاهد';
        btn.classList.remove('has-file');
    }
}

function markAllPresent() {
    const selects = document.querySelectorAll('.status-select');
    selects.forEach(select => select.value = 'ح');
}

function markAllAbsent() {
    const selects = document.querySelectorAll('.status-select');
    selects.forEach(select => select.value = 'غ');
}

function clearAll() {
    const selects = document.querySelectorAll('.status-select');
    selects.forEach(select => select.value = '');
}

// تحديث لون زر الشاهد عند تغيير الحالة
document.querySelectorAll('.status-select').forEach(select => {
    select.addEventListener('change', function() {
        const studentId = this.name.match(/\d+/)[0];
        const btn = document.getElementById('btn_' + studentId);
        
        if (this.value === 'ش' || this.value === 'هـ') {
            btn.style.background = '#dc3545';
            btn.title = 'يفضل رفع شاهد لهذه الحالة';
        } else {
            btn.style.background = '';
            btn.title = '';
        }
    });
});

// تأكيد قبل الحفظ
document.getElementById('attendanceForm').addEventListener('submit', function(e) {
    const selects = document.querySelectorAll('.status-select');
    let emptyCount = 0;
    
    selects.forEach(select => {
        if (!select.value) emptyCount++;
    });
    
    if (emptyCount > 0) {
        if (!confirm('هناك ' + emptyCount + ' طالب لم يتم تحديد حالتهم. هل تريد المتابعة؟')) {
            e.preventDefault();
        }
    }
});

// إخفاء رسائل النجاح بعد 5 ثوان
setTimeout(function() {
    let messages = document.querySelectorAll('.message');
    messages.forEach(msg => {
        msg.style.transition = 'opacity 1s';
        msg.style.opacity = '0';
        setTimeout(() => msg.remove(), 1000);
    });
}, 5000);
</script>

<?php
// =============================================================================
// Footer
// =============================================================================
include '../includes/footer.php';
?>