<?php
/**
 * تحضير الحصص المتقدم - Advanced Teacher Attendance
 * الإصدار: 8.0 (نسخة محدثة مع دعم إعدادات أيام العمل)
 * التاريخ: 13 مارس 2026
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
// معالجة الفلاتر والتواريخ
// =============================================================================

$selected_date = isset($_GET['date']) ? $_GET['date'] : $today;
$selected_week = isset($_GET['week']) ? (int)$_GET['week'] : getCurrentWeekNumber($selected_date);
$selected_class = isset($_GET['class']) ? $_GET['class'] : '';
$selected_schedule_id = isset($_GET['schedule']) ? (int)$_GET['schedule'] : 0;

// التحقق من أن التاريخ المحدد هو يوم عمل
if (!isDateWorkingDay($selected_date)) {
    // إذا كان اليوم إجازة، نوجه إلى أقرب يوم عمل
    $next_working = getNextWorkingDay();
    $_SESSION['message'] = 'اليوم المحدد إجازة - تم تحويلك إلى أقرب يوم عمل';
    redirectTo('teacher/attendance.php?date=' . $next_working);
}

// حساب بداية ونهاية الأسبوع
$week_start = date('Y-m-d', strtotime('monday this week', strtotime($selected_date)));
$week_end = date('Y-m-d', strtotime('friday this week', strtotime($selected_date)));

// =============================================================================
// دوال مساعدة
// =============================================================================

/**
 * الحصول على رقم الأسبوع من التاريخ
 */
function getCurrentWeekNumber($date) {
    return (int)date('W', strtotime($date));
}

// =============================================================================
// جلب البيانات
// =============================================================================

// جلب جدول المعلم لليوم - مع التحقق من وجود المفتاح
$today_schedule = teacherSchedule($teacher_id, date('l', strtotime($selected_date)));
if (!is_array($today_schedule)) {
    $today_schedule = [];
}

// جلب جميع حصص الأسبوع للتنقل بينها
$week_schedule = getTeacherWeekSchedule($teacher_id, $week_start, $week_end);

// الحصة المحددة
$current_lesson = null;
if ($selected_schedule_id && !empty($today_schedule)) {
    foreach ($today_schedule as $lesson) {
        if (isset($lesson['Schedule_ID']) && $lesson['Schedule_ID'] == $selected_schedule_id) {
            $current_lesson = $lesson;
            break;
        }
    }
}

// إذا لم يتم تحديد حصة، خذ أول حصة
if (!$current_lesson && !empty($today_schedule)) {
    $current_lesson = $today_schedule[0] ?? null;
    $selected_schedule_id = $current_lesson['Schedule_ID'] ?? 0;
}

// جلب طلاب الفصل
$students = [];
$class_id = '';

if ($current_lesson) {
    $class_id = $current_lesson['Class_ID'] ?? '';
    if (!empty($class_id)) {
        $students = studentsByClass($class_id);
        if (!is_array($students)) {
            $students = [];
        }
    }
}

// جلب التحضير السابق
$attendance_map = [];
$attendance_data = [
    'total' => count($students),
    'present' => 0,
    'absent' => 0,
    'late' => 0,
    'misbehave' => 0
];

if (!empty($students) && $current_lesson && isset($current_lesson['Schedule_ID'])) {
    // جلب التحضير لهذه الحصة في هذا التاريخ
    $existing = dbAll("
        SELECT al.*, as2.Default_Weight, as2.Status_Name
        FROM " . TBL_ATTENDANCE_LOG . " al
        JOIN " . TBL_ATTENDANCE_SETTINGS . " as2 ON al.Status_Code = as2.Status_Code
        WHERE al.Schedule_ID = ? AND al.Date = ?
    ", [$current_lesson['Schedule_ID'], $selected_date]);
    
    if (is_array($existing)) {
        foreach ($existing as $e) {
            if (isset($e['Student_ID'])) {
                $attendance_map[$e['Student_ID']] = $e;
            }
        }
        
        // إحصائيات سريعة
        $attendance_data = [
            'total' => count($students),
            'present' => count(array_filter($existing, fn($a) => isset($a['Status_Code']) && in_array($a['Status_Code'], ['ح', 'ج', 'م', 'ذ']))),
            'absent' => count(array_filter($existing, fn($a) => isset($a['Status_Code']) && $a['Status_Code'] == 'غ')),
            'late' => count(array_filter($existing, fn($a) => isset($a['Status_Code']) && $a['Status_Code'] == 'ت')),
            'misbehave' => count(array_filter($existing, fn($a) => isset($a['Status_Code']) && $a['Status_Code'] == 'ش'))
        ];
    }
}

// =============================================================================
// معالجة حفظ التحضير
// =============================================================================

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? 'save';
    
    if ($action == 'save_attendance' || $action == 'auto_save') {
        $schedule_id = (int)($_POST['schedule_id'] ?? 0);
        $attendance_date = $_POST['attendance_date'] ?? $today;
        $students_data = $_POST['students'] ?? [];
        
        // التحقق من أن التاريخ يوم عمل
        if (!isDateWorkingDay($attendance_date)) {
            if ($action == 'auto_save') {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => 'لا يمكن تحضير حصة في يوم إجازة']);
                exit;
            } else {
                $error = 'لا يمكن تحضير حصة في يوم إجازة';
            }
        } else {
            $success_count = 0;
            foreach ($students_data as $student_id => $data) {
                $status_code = $data['status'] ?? '';
                $notes = clean($data['notes'] ?? '');
                
                if (!empty($status_code) && $schedule_id > 0) {
                    $log_id = recordAttendance($student_id, $schedule_id, $status_code, $teacher_id, $notes);
                    if ($log_id) {
                        $success_count++;
                        
                        // إنشاء إحالة تلقائية إذا كان الرمز ش أو هـ
                        if (in_array($status_code, ['ش', 'هـ']) && getSetting('auto_create_referral', true)) {
                            $timeline = getStudentTimeline($student_id, $current_lesson['Lesson_Number'] ?? 0, $attendance_date);
                            $misbehave_count = count(array_filter($timeline, fn($t) => ($t['Status_Code'] ?? '') == 'ش'));
                            
                            $to_role = ($status_code == 'ش') ? 'vice_principal' : 'counselor';
                            
                            createReferral(
                                $student_id, 
                                $teacher_id, 
                                $to_role, 
                                $status_code, 
                                $log_id, 
                                "تكرر الشغب " . ($misbehave_count + 1) . " مرات اليوم"
                            );
                        }
                    }
                }
            }
            
            if ($action == 'auto_save') {
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'count' => $success_count]);
                exit;
            } else {
                $_SESSION['message'] = "تم تسجيل $success_count من " . count($students_data) . " طالب";
                logAct('attendance', "تحضير حصة $schedule_id: $success_count طالب");
                redirectTo('teacher/attendance.php?schedule=' . $schedule_id . '&date=' . $attendance_date);
            }
        }
    }
    
    if ($action == 'archive') {
        $class_id = $_POST['class_id'] ?? '';
        $archive_date = $_POST['att_date'] ?? $today;
        
        $_SESSION['message'] = "تم أرشفة البيانات";
        logAct('archive', "أرشفة تحضير للفصل $class_id في $archive_date");
        redirectTo('teacher/attendance.php');
    }
}

// معالجة الرسائل
$message = $_SESSION['message'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['message'], $_SESSION['error']);

// جلب إعدادات الوقت
$duration = null;
if ($current_lesson && !empty($class_id)) {
    $class = classById($class_id);
    $level_id = ($class && isset($class['Level_ID'])) ? $class['Level_ID'] : 3;
    $season = getCurrentSeason();
    $duration = ($season && isset($season['Season_ID'])) ? getDurationSettings($season['Season_ID'], $level_id) : null;
}

// أيام الأسبوع للعرض
$day_names = [
    'Sunday' => 'الأحد',
    'Monday' => 'الاثنين',
    'Tuesday' => 'الثلاثاء',
    'Wednesday' => 'الأربعاء',
    'Thursday' => 'الخميس',
    'Friday' => 'الجمعة',
    'Saturday' => 'السبت'
];

// =============================================================================
// UI
// =============================================================================

include '../includes/header.php';
?>

<style>
:root {
    --present-color: #28a745;
    --absent-color: #dc3545;
    --late-color: #ffc107;
    --misbehave-color: #fd7e14;
    --positive-color: #17a2b8;
}

.attendance-container {
    max-width: 1400px;
    margin: 0 auto;
}

/* ===== شريط الأسابيع ===== */
.week-nav {
    background: white;
    border-radius: 10px;
    padding: 15px;
    margin-bottom: 15px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

.week-info {
    text-align: center;
}

.week-number {
    font-size: 1.3em;
    font-weight: bold;
    color: var(--primary);
}

.week-dates {
    font-size: 0.9em;
    color: #666;
}

.week-dates span {
    display: inline-block;
    margin: 0 5px;
    padding: 2px 8px;
    background: #f0f0f0;
    border-radius: 12px;
}

/* ===== أيام الأسبوع ===== */
.days-scroll {
    display: flex;
    gap: 5px;
    overflow-x: auto;
    padding: 10px 0;
    margin-bottom: 15px;
    scrollbar-width: thin;
}

.day-box {
    flex: 0 0 auto;
    min-width: 80px;
    padding: 10px 5px;
    background: white;
    border: 1px solid var(--border);
    border-radius: 8px;
    text-align: center;
    text-decoration: none;
    color: var(--dark);
    transition: all 0.3s;
}

.day-box:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 10px rgba(0,0,0,0.1);
}

.day-box.active {
    background: var(--primary);
    color: white;
    border-color: var(--accent);
}

.day-box.weekend {
    background: #f8d7da;
    color: #721c24;
    border-color: var(--danger);
    opacity: 0.7;
    cursor: not-allowed;
}

.day-name {
    font-weight: bold;
    font-size: 0.9em;
}

.day-date {
    font-size: 0.7em;
    opacity: 0.8;
}

/* ===== حصص اليوم ===== */
.periods-scroll {
    display: flex;
    gap: 10px;
    overflow-x: auto;
    padding: 10px 0;
    margin-bottom: 20px;
    scrollbar-width: thin;
}

.period-btn {
    flex: 0 0 auto;
    width: 120px;
    height: 100px;
    background: white;
    border: 1px solid var(--border);
    border-radius: 10px;
    text-decoration: none;
    color: var(--dark);
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    transition: all 0.3s;
    position: relative;
}

.period-btn:hover {
    transform: translateY(-3px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
}

.period-btn.active {
    background: var(--primary);
    color: white;
    border-color: var(--accent);
}

.period-btn.substitution {
    border-right: 5px solid var(--warning);
}

.period-btn.attended {
    border-right: 5px solid var(--success);
}

.period-number {
    font-size: 0.8em;
    opacity: 0.8;
}

.period-class {
    font-weight: bold;
    font-size: 1.1em;
}

.period-subject {
    font-size: 0.8em;
    opacity: 0.8;
    text-align: center;
    padding: 0 5px;
}

.sub-badge {
    position: absolute;
    top: 2px;
    left: 2px;
    background: var(--warning);
    color: var(--dark);
    font-size: 0.7em;
    padding: 2px 5px;
    border-radius: 3px;
}

/* ===== شريط الفلاتر والإحصائيات ===== */
.filter-bar {
    background: white;
    border-radius: 10px;
    padding: 15px;
    margin-bottom: 20px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

.filter-buttons {
    display: flex;
    gap: 5px;
    flex-wrap: wrap;
}

.filter-btn {
    padding: 8px 15px;
    border: none;
    border-radius: 30px;
    font-size: 0.9em;
    cursor: pointer;
    transition: all 0.3s;
    background: #f0f0f0;
    color: var(--dark);
}

.filter-btn:hover {
    transform: translateY(-2px);
}

.filter-btn.active {
    background: var(--primary);
    color: white;
}

.filter-btn.all { background: var(--primary); color: white; }
.filter-btn.present { background: var(--present-color); color: white; }
.filter-btn.absent { background: var(--absent-color); color: white; }
.filter-btn.late { background: var(--late-color); color: var(--dark); }

.stats-badge {
    background: #f0f0f0;
    padding: 5px 15px;
    border-radius: 30px;
    font-size: 0.9em;
    display: flex;
    gap: 15px;
}

.stats-badge span {
    font-weight: bold;
}

.present-stat { color: var(--present-color); }
.absent-stat { color: var(--absent-color); }
.late-stat { color: var(--late-color); }

/* ===== لوحة التحكم العلوية ===== */
.control-panel {
    background: white;
    border-radius: 10px;
    padding: 15px;
    margin-bottom: 20px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

.auto-save-toggle {
    display: flex;
    align-items: center;
    gap: 10px;
}

.auto-save-toggle input[type="checkbox"] {
    width: 50px;
    height: 25px;
    cursor: pointer;
}

.save-status {
    background: var(--success);
    color: white;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 0.8em;
    display: none;
}

.save-status.show {
    display: inline-block;
    animation: fadeOut 2s forwards;
}

@keyframes fadeOut {
    0% { opacity: 1; }
    70% { opacity: 1; }
    100% { opacity: 0; }
}

/* ===== قائمة الطلاب ===== */
.student-item {
    background: white;
    border-radius: 10px;
    padding: 15px;
    margin-bottom: 10px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    border-right: 6px solid #dee2e6;
    transition: all 0.3s;
}

.student-item:focus-within {
    background: #f8f9fa;
    transform: translateX(-5px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.2);
}

.student-name {
    font-weight: bold;
    color: var(--primary);
    margin-bottom: 10px;
    display: block;
}

.status-options {
    display: flex;
    gap: 8px;
    overflow-x: auto;
    padding-bottom: 5px;
    flex-wrap: wrap;
}

.status-option {
    display: inline-block;
}

.status-option input[type="radio"] {
    display: none;
}

.status-label {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 50px;
    height: 50px;
    border-radius: 8px;
    font-weight: bold;
    cursor: pointer;
    transition: all 0.3s;
    color: white;
    font-size: 1.1em;
}

.status-option input[type="radio"]:checked + .status-label {
    transform: scale(1.1);
    box-shadow: 0 0 0 2px white, 0 0 0 4px var(--accent);
}

/* ألوان الحالات */
.status-present { background: var(--present-color); }
.status-absent { background: var(--absent-color); }
.status-late { background: var(--late-color); color: var(--dark); }
.status-misbehave { background: var(--misbehave-color); }
.status-positive { background: var(--positive-color); }
.status-excused { background: var(--secondary); }

/* ===== الفوتر الثابت ===== */
.fixed-footer {
    position: fixed;
    bottom: 0;
    left: 0;
    right: 0;
    background: white;
    padding: 15px;
    box-shadow: 0 -5px 15px rgba(0,0,0,0.1);
    z-index: 1000;
    display: flex;
    gap: 10px;
    justify-content: center;
}

.footer-btn {
    padding: 12px 25px;
    border: none;
    border-radius: 30px;
    font-weight: bold;
    cursor: pointer;
    transition: all 0.3s;
}

.footer-btn:hover {
    transform: translateY(-2px);
}

.btn-archive {
    background: var(--warning);
    color: var(--dark);
}

.btn-save {
    background: var(--primary);
    color: white;
    flex: 1;
    max-width: 300px;
}

/* ===== رسالة عدم وجود طلاب ===== */
.empty-class {
    text-align: center;
    padding: 50px;
    background: white;
    border-radius: 10px;
    color: #999;
}

.empty-class i {
    font-size: 4em;
    margin-bottom: 20px;
}

/* ===== حالة عدم وجود حصص ===== */
.no-lessons {
    text-align: center;
    padding: 40px;
    background: #f8f9fa;
    border-radius: 10px;
    color: #666;
}

.no-lessons i {
    font-size: 3em;
    margin-bottom: 15px;
    color: #ccc;
}

/* ===== تصميم متجاوب ===== */
@media (max-width: 768px) {
    .period-btn {
        width: 100px;
        height: 90px;
    }
    
    .period-class {
        font-size: 0.9em;
    }
    
    .period-subject {
        display: none;
    }
    
    .status-label {
        width: 40px;
        height: 40px;
        font-size: 0.9em;
    }
}
</style>

<div class="attendance-container">
    <!-- رسائل التنبيه -->
    <?php if ($message): ?>
        <div class="message success"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>
    
    <?php if ($error): ?>
        <div class="message error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <!-- شريط الأسابيع -->
    <div class="week-nav">
        <a href="?week=<?= max(1, $selected_week - 1) ?>&date=<?= date('Y-m-d', strtotime($week_start . ' -7 days')) ?>" class="btn btn-outline-primary">
            <i class="fas fa-chevron-right"></i> الأسبوع السابق
        </a>
        
        <div class="week-info">
            <div class="week-number">الأسبوع <?= $selected_week ?></div>
            <div class="week-dates">
                <span><?= fDateAr($week_start) ?></span> - <span><?= fDateAr($week_end) ?></span>
            </div>
        </div>
        
        <a href="?week=<?= $selected_week + 1 ?>&date=<?= date('Y-m-d', strtotime($week_start . ' +7 days')) ?>" class="btn btn-outline-primary">
            الأسبوع التالي <i class="fas fa-chevron-left"></i>
        </a>
    </div>

    <!-- أيام الأسبوع -->
    <div class="days-scroll">
        <?php
        $start_ts = strtotime($week_start);
        for ($i = 0; $i < 7; $i++):
            $day_ts = strtotime("+$i days", $start_ts);
            $day_date = date('Y-m-d', $day_ts);
            $day_name = $day_names[date('l', $day_ts)] ?? '';
            $is_working = isDateWorkingDay($day_date);
            $is_active = ($day_date == $selected_date);
            $is_today = ($day_date == $today);
        ?>
            <?php if ($is_working): ?>
                <a href="?week=<?= $selected_week ?>&date=<?= $day_date ?>" 
                   class="day-box <?= $is_active ? 'active' : '' ?> <?= $is_today ? 'today' : '' ?>">
                    <div class="day-name"><?= $day_name ?></div>
                    <div class="day-date"><?= date('d/m', $day_ts) ?></div>
                </a>
            <?php else: ?>
                <div class="day-box weekend" title="إجازة">
                    <div class="day-name"><?= $day_name ?></div>
                    <div class="day-date"><?= date('d/m', $day_ts) ?></div>
                    <div class="day-status">إجازة</div>
                </div>
            <?php endif; ?>
        <?php endfor; ?>
    </div>

    <!-- حصص اليوم -->
    <div class="periods-scroll">
        <?php if (empty($today_schedule)): ?>
            <div class="no-lessons">
                <i class="fas fa-calendar-times"></i>
                <h4>لا توجد حصص في هذا اليوم</h4>
                <p>قد يكون اليوم إجازة أو لم يتم جدولة حصص لك</p>
            </div>
        <?php else: ?>
            <?php foreach ($today_schedule as $lesson): 
                if (!isset($lesson['Schedule_ID'])) continue;
                $is_active = (isset($lesson['Schedule_ID']) && $lesson['Schedule_ID'] == $selected_schedule_id);
                $is_sub = $lesson['is_sub'] ?? false;
                $is_attended = isset($attendance_map[$lesson['Schedule_ID']]) ? true : false;
            ?>
                <a href="?week=<?= $selected_week ?>&date=<?= $selected_date ?>&schedule=<?= $lesson['Schedule_ID'] ?>" 
                   class="period-btn <?= $is_active ? 'active' : '' ?> 
                          <?= $is_sub ? 'substitution' : '' ?> 
                          <?= $is_attended ? 'attended' : '' ?>">
                    <?php if ($is_sub): ?>
                        <span class="sub-badge">⭐</span>
                    <?php endif; ?>
                    <div class="period-number">الحصة <?= $lesson['Lesson_Number'] ?? '?' ?></div>
                    <div class="period-class"><?= htmlspecialchars($lesson['Class_Name'] ?? '') ?></div>
                    <div class="period-subject"><?= htmlspecialchars($lesson['Subject_Name'] ?? '') ?></div>
                </a>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <?php if ($current_lesson && isset($current_lesson['Schedule_ID'])): ?>
        <!-- لوحة التحكم العلوية -->
        <div class="control-panel">
            <div class="lesson-info">
                <strong><?= htmlspecialchars($current_lesson['Class_Name'] ?? '') ?></strong> - 
                <?= htmlspecialchars($current_lesson['Subject_Name'] ?? '') ?>
                <?php if ($duration && isset($duration['Lesson_Duration'])): ?>
                    <span class="badge badge-info"><?= $duration['Lesson_Duration'] ?> دقيقة</span>
                <?php endif; ?>
                <?php if (isset($current_lesson['is_sub']) && $current_lesson['is_sub']): ?>
                    <span class="badge badge-warning">⭐ حصة انتظار</span>
                <?php endif; ?>
            </div>
            
            <div class="auto-save-toggle">
                <label class="d-flex align-items-center gap-2">
                    <input type="checkbox" id="autoSaveToggle" checked>
                    <span>حفظ آلي</span>
                </label>
                <span id="saveStatus" class="save-status"><i class="fas fa-check"></i> تم الحفظ</span>
            </div>
        </div>

        <!-- شريط الفلاتر والإحصائيات -->
        <div class="filter-bar">
            <div class="filter-buttons">
                <button class="filter-btn all active" onclick="filterStudents('all', this)">الكل <span id="countAll"><?= count($students) ?></span></button>
                <button class="filter-btn present" onclick="filterStudents('present', this)">حاضر <span id="countPresent">0</span></button>
                <button class="filter-btn absent" onclick="filterStudents('absent', this)">غائب <span id="countAbsent">0</span></button>
                <button class="filter-btn late" onclick="filterStudents('late', this)">متأخر <span id="countLate">0</span></button>
            </div>
            
            <div class="stats-badge">
                <span class="present-stat">ح: <span id="statPresent">0</span></span>
                <span class="absent-stat">غ: <span id="statAbsent">0</span></span>
                <span class="late-stat">ت: <span id="statLate">0</span></span>
            </div>
        </div>

        <!-- قائمة الطلاب -->
        <?php if (empty($students)): ?>
            <div class="empty-class">
                <i class="fas fa-user-slash"></i>
                <h4>لا يوجد طلاب في هذا الفصل</h4>
                <p>يرجى التواصل مع الإدارة لإضافة طلاب</p>
            </div>
        <?php else: ?>
            <form id="attendanceForm">
                <input type="hidden" name="schedule_id" value="<?= $current_lesson['Schedule_ID'] ?? 0 ?>">
                <input type="hidden" name="attendance_date" value="<?= $selected_date ?>">
                <input type="hidden" name="action" value="save_attendance">
                
                <div id="studentList">
                    <?php foreach ($students as $index => $student): 
                        if (!isset($student['Student_ID']) || !isset($student['Student_Name'])) continue;
                        $existing = isset($attendance_map[$student['Student_ID']]) ? $attendance_map[$student['Student_ID']] : null;
                        $selected_code = ($existing && isset($existing['Status_Code'])) ? $existing['Status_Code'] : '';
                        
                        // تحديد لون الحالة
                        $status_class = '';
                        if ($selected_code == 'ح' || $selected_code == 'ج') $status_class = 'status-present';
                        elseif ($selected_code == 'غ') $status_class = 'status-absent';
                        elseif ($selected_code == 'ت') $status_class = 'status-late';
                        elseif ($selected_code == 'ش') $status_class = 'status-misbehave';
                        elseif ($selected_code == 'م' || $selected_code == 'ذ') $status_class = 'status-excused';
                    ?>
                        <div class="student-item" data-student-id="<?= $student['Student_ID'] ?>" 
                             data-status="<?= $selected_code ?: 'none' ?>">
                            <span class="student-name"><?= ($index + 1) . '. ' . htmlspecialchars($student['Student_Name']) ?></span>
                            
                            <div class="status-options">
                                <!-- حاضر -->
                                <label class="status-option">
                                    <input type="radio" name="students[<?= $student['Student_ID'] ?>][status]" 
                                           value="ح" <?= $selected_code == 'ح' ? 'checked' : '' ?>
                                           onchange="updateStudentStatus(this, 'present')">
                                    <span class="status-label status-present" title="حاضر">🟢 ح</span>
                                </label>
                                
                                <!-- إيجابي -->
                                <label class="status-option">
                                    <input type="radio" name="students[<?= $student['Student_ID'] ?>][status]" 
                                           value="ج" <?= $selected_code == 'ج' ? 'checked' : '' ?>
                                           onchange="updateStudentStatus(this, 'present')">
                                    <span class="status-label status-positive" title="إيجابي">🌟 ج</span>
                                </label>
                                
                                <!-- غائب -->
                                <label class="status-option">
                                    <input type="radio" name="students[<?= $student['Student_ID'] ?>][status]" 
                                           value="غ" <?= $selected_code == 'غ' ? 'checked' : '' ?>
                                           onchange="updateStudentStatus(this, 'absent')">
                                    <span class="status-label status-absent" title="غائب">🔴 غ</span>
                                </label>
                                
                                <!-- متأخر -->
                                <label class="status-option">
                                    <input type="radio" name="students[<?= $student['Student_ID'] ?>][status]" 
                                           value="ت" <?= $selected_code == 'ت' ? 'checked' : '' ?>
                                           onchange="updateStudentStatus(this, 'late')">
                                    <span class="status-label status-late" title="متأخر">🟡 ت</span>
                                </label>
                                
                                <!-- مشاغب -->
                                <label class="status-option">
                                    <input type="radio" name="students[<?= $student['Student_ID'] ?>][status]" 
                                           value="ش" <?= $selected_code == 'ش' ? 'checked' : '' ?>
                                           onchange="updateStudentStatus(this, 'misbehave')">
                                    <span class="status-label status-misbehave" title="مشاغب">⚠️ ش</span>
                                </label>
                                
                                <!-- مستأذن -->
                                <label class="status-option">
                                    <input type="radio" name="students[<?= $student['Student_ID'] ?>][status]" 
                                           value="م" <?= $selected_code == 'م' ? 'checked' : '' ?>
                                           onchange="updateStudentStatus(this, 'excused')">
                                    <span class="status-label status-excused" title="مستأذن">🔵 م</span>
                                </label>
                                
                                <!-- غائب بعذر -->
                                <label class="status-option">
                                    <input type="radio" name="students[<?= $student['Student_ID'] ?>][status]" 
                                           value="ذ" <?= $selected_code == 'ذ' ? 'checked' : '' ?>
                                           onchange="updateStudentStatus(this, 'excused')">
                                    <span class="status-label status-excused" title="غائب بعذر">🔵 ذ</span>
                                </label>
                            </div>
                            
                            <!-- حقل ملاحظات مخفي (يمكن إضافته لاحقاً) -->
                            <input type="hidden" name="students[<?= $student['Student_ID'] ?>][notes]" value="">
                        </div>
                    <?php endforeach; ?>
                </div>
            </form>

            <!-- الفوتر الثابت -->
            <div class="fixed-footer">
                <button onclick="archiveAttendance()" class="footer-btn btn-archive">
                    <i class="fas fa-archive"></i> أرشفة
                </button>
                <button onclick="saveAttendance()" class="footer-btn btn-save">
                    <i class="fas fa-save"></i> حفظ يدوي
                </button>
            </div>
        <?php endif; ?>

    <?php else: ?>
        <div class="empty-class">
            <i class="fas fa-calendar-times"></i>
            <h4>اختر حصة للبدء</h4>
            <p>يرجى اختيار إحدى الحصص من الأعلى</p>
        </div>
    <?php endif; ?>
</div>

<script>
// =========================================================================
// متغيرات عامة
// =========================================================================
let autoSaveTimer = null;
const autoSaveEnabled = document.getElementById('autoSaveToggle')?.checked ?? true;

// =========================================================================
// تحديث إحصائيات الطلاب
// =========================================================================
function updateStats() {
    const students = document.querySelectorAll('.student-item');
    let present = 0, absent = 0, late = 0;
    
    students.forEach(student => {
        const checked = student.querySelector('input[type="radio"]:checked');
        if (checked) {
            const value = checked.value;
            if (value == 'ح' || value == 'ج') present++;
            else if (value == 'غ') absent++;
            else if (value == 'ت') late++;
        }
    });
    
    const statPresent = document.getElementById('statPresent');
    const statAbsent = document.getElementById('statAbsent');
    const statLate = document.getElementById('statLate');
    const countPresent = document.getElementById('countPresent');
    const countAbsent = document.getElementById('countAbsent');
    const countLate = document.getElementById('countLate');
    
    if (statPresent) statPresent.innerText = present;
    if (statAbsent) statAbsent.innerText = absent;
    if (statLate) statLate.innerText = late;
    if (countPresent) countPresent.innerText = present;
    if (countAbsent) countAbsent.innerText = absent;
    if (countLate) countLate.innerText = late;
}

// =========================================================================
// تصفية الطلاب حسب الحالة
// =========================================================================
function filterStudents(type, btn) {
    // تحديث الأزرار
    document.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active'));
    if (btn) btn.classList.add('active');
    
    const students = document.querySelectorAll('.student-item');
    
    students.forEach(student => {
        const checked = student.querySelector('input[type="radio"]:checked');
        let status = checked ? checked.value : 'none';
        
        if (type == 'all') {
            student.style.display = 'block';
        } else if (type == 'present' && (status == 'ح' || status == 'ج')) {
            student.style.display = 'block';
        } else if (type == 'absent' && status == 'غ') {
            student.style.display = 'block';
        } else if (type == 'late' && status == 'ت') {
            student.style.display = 'block';
        } else {
            student.style.display = 'none';
        }
    });
}

// =========================================================================
// تحديث حالة الطالب
// =========================================================================
function updateStudentStatus(input, group) {
    const student = input.closest('.student-item');
    const status = input.value;
    
    // تحديث data-status
    if (student) student.setAttribute('data-status', status);
    
    // تحديث الإحصائيات
    updateStats();
    
    // حفظ تلقائي إذا كان مفعل
    if (document.getElementById('autoSaveToggle')?.checked) {
        triggerAutoSave();
    }
}

// =========================================================================
// حفظ تلقائي
// =========================================================================
function triggerAutoSave() {
    if (autoSaveTimer) clearTimeout(autoSaveTimer);
    
    autoSaveTimer = setTimeout(() => {
        const form = document.getElementById('attendanceForm');
        if (!form) return;
        
        const formData = new FormData(form);
        formData.append('action', 'auto_save');
        
        fetch('attendance.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data && data.success) {
                const status = document.getElementById('saveStatus');
                if (status) {
                    status.classList.add('show');
                    setTimeout(() => status.classList.remove('show'), 2000);
                }
            }
        })
        .catch(error => console.error('Auto save error:', error));
    }, 1000);
}

// =========================================================================
// حفظ يدوي
// =========================================================================
function saveAttendance() {
    const form = document.getElementById('attendanceForm');
    if (!form) return;
    
    const btn = event.target;
    const originalText = btn.innerText;
    btn.innerText = 'جاري الحفظ...';
    btn.disabled = true;
    
    const formData = new FormData(form);
    
    fetch('attendance.php', {
        method: 'POST',
        body: formData
    })
    .then(() => {
        alert('تم حفظ البيانات بنجاح');
        updateStats();
    })
    .catch(error => {
        alert('حدث خطأ أثناء الحفظ');
        console.error('Save error:', error);
    })
    .finally(() => {
        btn.innerText = originalText;
        btn.disabled = false;
    });
}

// =========================================================================
// أرشفة البيانات
// =========================================================================
function archiveAttendance() {
    if (!confirm('هل أنت متأكد من أرشفة هذه البيانات؟')) return;
    
    const formData = new FormData();
    formData.append('action', 'archive');
    formData.append('class_id', '<?= $class_id ?? '' ?>');
    formData.append('att_date', '<?= $selected_date ?>');
    
    fetch('attendance.php', {
        method: 'POST',
        body: formData
    })
    .then(() => {
        location.reload();
    })
    .catch(error => console.error('Archive error:', error));
}

// =========================================================================
// اختصارات لوحة المفاتيح
// =========================================================================
document.addEventListener('keydown', function(e) {
    // تجاهل إذا كان في حقل إدخال
    if (e.target.tagName == 'INPUT' || e.target.tagName == 'TEXTAREA') return;
    
    const key = e.key.toLowerCase();
    let targetStatus = '';
    
    // تحويل المفاتيح
    if (key == 'h' || key == 'ح') targetStatus = 'ح';
    else if (key == 'g' || key == 'غ') targetStatus = 'غ';
    else if (key == 't' || key == 'ت') targetStatus = 'ت';
    else if (key == 'j' || key == 'ج') targetStatus = 'ج';
    else if (key == 's' || key == 'ش') targetStatus = 'ش';
    else return;
    
    // البحث عن العنصر النشط
    const active = document.activeElement;
    let currentStudent = null;
    
    if (active && active.closest('.student-item')) {
        currentStudent = active.closest('.student-item');
    } else {
        // إذا لم يكن هناك عنصر نشط، اختر أول طالب
        currentStudent = document.querySelector('.student-item');
    }
    
    if (currentStudent) {
        const radio = currentStudent.querySelector(`input[value="${targetStatus}"]`);
        if (radio) {
            radio.click();
            
            // الانتقال إلى الطالب التالي
            const next = currentStudent.nextElementSibling;
            if (next && next.classList.contains('student-item')) {
                next.querySelector('input[type="radio"]')?.focus();
            }
        }
    }
});

// =========================================================================
// التنقل بين الطلاب بالأسهم
// =========================================================================
document.addEventListener('keydown', function(e) {
    if (e.key == 'ArrowDown' || e.key == 'ArrowUp') {
        const active = document.activeElement;
        if (!active || !active.closest('.student-item')) return;
        
        e.preventDefault();
        
        const current = active.closest('.student-item');
        const next = e.key == 'ArrowDown' ? current.nextElementSibling : current.previousElementSibling;
        
        if (next && next.classList.contains('student-item')) {
            const radio = next.querySelector('input[type="radio"]:checked') || next.querySelector('input[type="radio"]');
            if (radio) {
                radio.focus();
                next.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        }
    }
});

// =========================================================================
// التهيئة عند تحميل الصفحة
// =========================================================================
document.addEventListener('DOMContentLoaded', function() {
    updateStats();
    
    // تفعيل auto-save عند التحميل
    const autoSaveCheck = document.getElementById('autoSaveToggle');
    if (autoSaveCheck) {
        autoSaveCheck.addEventListener('change', function() {
            // لا حاجة لإجراء إضافي
        });
    }
    
    // التركيز على أول طالب بعد ثانية
    setTimeout(() => {
        const firstRadio = document.querySelector('.student-item input[type="radio"]');
        if (firstRadio) firstRadio.focus();
    }, 500);
});

// إخفاء رسائل النجاح بعد 5 ثوان
setTimeout(function() {
    let messages = document.querySelectorAll('.message');
    messages.forEach(msg => {
        if (msg) {
            msg.style.transition = 'opacity 1s';
            msg.style.opacity = '0';
            setTimeout(() => {
                if (msg.parentNode) msg.remove();
            }, 1000);
        }
    });
}, 5000);
</script>

<?php
// =============================================================================
// Footer
// =============================================================================
include '../includes/footer.php';
?>