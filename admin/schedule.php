<?php
/**
 * إدارة الجدول الدراسي الذكي - Smart Schedule Management
 * الإصدار: 7.5 (نسخة كاملة مصححة)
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

checkAdminOrVice();

// =============================================================================
// عناوين الصفحة
// =============================================================================

$page_title = 'الجدول الدراسي الذكي';
$section_title = 'الجدول';

// =============================================================================
// معالجة العمليات
// =============================================================================

$message = '';
$error = '';
$edit_id = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;

// أيام الأسبوع
$days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'];
$day_names = [
    'Sunday' => 'الأحد',
    'Monday' => 'الاثنين',
    'Tuesday' => 'الثلاثاء',
    'Wednesday' => 'الأربعاء',
    'Thursday' => 'الخميس'
];

// ==========================================
// دوال مساعدة لحساب الأوقات
// ==========================================

/**
 * حساب وقت بداية الحصة بناءً على رقمها والمرحلة
 */
function calculateLessonStartTime($lesson_number, $level_id) {
    $base_time = '07:00';
    $duration = getLessonDuration($level_id);
    $break_duration = getBreakDuration($level_id);
    $has_prayer = ($level_id != 1);
    
    $total_minutes = 0;
    for ($i = 1; $i < $lesson_number; $i++) {
        $total_minutes += $duration;
        
        if ($i == 3) {
            $total_minutes += $break_duration;
        }
        
        if ($i == 6 && $has_prayer) {
            $total_minutes += 15;
        }
    }
    
    return date('H:i', strtotime($base_time) + ($total_minutes * 60));
}

/**
 * حساب وقت نهاية الحصة
 */
function calculateLessonEndTime($lesson_number, $level_id) {
    $start = calculateLessonStartTime($lesson_number, $level_id);
    $duration = getLessonDuration($level_id);
    return date('H:i', strtotime($start) + ($duration * 60));
}

/**
 * الحصول على مدة الحصة حسب المرحلة
 */
function getLessonDuration($level_id) {
    $season = getCurrentSeason();
    $settings = getDurationSettings($season['Season_ID'] ?? 1, $level_id);
    return $settings['Lesson_Duration'] ?? 45;
}

/**
 * الحصول على مدة الفسحة حسب المرحلة
 */
function getBreakDuration($level_id) {
    $season = getCurrentSeason();
    $settings = getDurationSettings($season['Season_ID'] ?? 1, $level_id);
    return $settings['Break_Duration'] ?? 20;
}

// ==========================================
// إضافة/تعديل حصة
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_schedule'])) {
    $assignment_id = (int)$_POST['assignment_id'];
    $day_of_week = $_POST['day_of_week'];
    $lesson_number = (int)$_POST['lesson_number'];
    $term_id = !empty($_POST['term_id']) ? (int)$_POST['term_id'] : null;
    $is_official = isset($_POST['is_official']) ? 1 : 0;
    
    // جلب إعدادات الأوقات
    $class_id = dbVal("SELECT Class_ID FROM " . TBL_TEACHING_ASSIGNMENTS . " WHERE Assignment_ID = ?", [$assignment_id]);
    $class = classById($class_id);
    $level_id = $class['Level_ID'] ?? 3;
    
    if (empty($assignment_id) || empty($day_of_week) || empty($lesson_number)) {
        $error = 'جميع الحقول المطلوبة يجب أن تمتلئ';
    } else {
        // التحقق من عدم وجود تعارض
        $conflict = dbVal("SELECT Schedule_ID FROM " . TBL_SCHEDULES . " 
                          WHERE Assignment_ID = ? AND Day_of_Week = ? AND Lesson_Number = ?",
                          [$assignment_id, $day_of_week, $lesson_number]);
        
        if ($conflict && $conflict != $edit_id) {
            $error = 'هذه الحصة موجودة مسبقاً في الجدول';
        } else {
            // حساب الأوقات تلقائياً
            $start_time = calculateLessonStartTime($lesson_number, $level_id);
            $end_time = calculateLessonEndTime($lesson_number, $level_id);
            
            if ($edit_id) {
                // تحديث
                $update_data = [
                    'Assignment_ID' => $assignment_id,
                    'Day_of_Week' => $day_of_week,
                    'Lesson_Number' => $lesson_number,
                    'Start_Time' => $start_time,
                    'End_Time' => $end_time,
                    'Term_ID' => $term_id,
                    'Is_Official' => $is_official
                ];
                
                if (updateSchedule($edit_id, $update_data)) {
                    $_SESSION['message'] = 'تم تحديث الحصة بنجاح';
                    logAct('update_schedule', 'تحديث حصة في الجدول');
                    redirect('schedule.php');
                } else {
                    $error = 'حدث خطأ أثناء التحديث';
                }
            } else {
                // إضافة
                $data = [
                    'assignment_id' => $assignment_id,
                    'day_of_week' => $day_of_week,
                    'lesson_number' => $lesson_number,
                    'start_time' => $start_time,
                    'end_time' => $end_time,
                    'term_id' => $term_id,
                    'is_official' => $is_official
                ];
                
                $new_id = addSchedule($data);
                if ($new_id) {
                    $_SESSION['message'] = 'تم إضافة الحصة بنجاح';
                    logAct('add_schedule', 'إضافة حصة إلى الجدول');
                    redirect('schedule.php');
                } else {
                    $error = 'حدث خطأ أثناء الإضافة';
                }
            }
        }
    }
}

// ==========================================
// حذف حصة
// ==========================================
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    
    if (deleteSchedule($id)) {
        $_SESSION['message'] = 'تم حذف الحصة بنجاح';
        logAct('delete_schedule', 'حذف حصة من الجدول');
    } else {
        $_SESSION['error'] = 'لا يمكن حذف الحصة لوجود تحضيرات مسجلة لها';
    }
    redirect('schedule.php');
}

// ==========================================
// تحديث الأوقات لجميع الحصص
// ==========================================
if (isset($_GET['apply_times'])) {
    $updated = 0;
    $schedules = dbAll("SELECT s.Schedule_ID, s.Lesson_Number, ta.Class_ID 
                        FROM " . TBL_SCHEDULES . " s
                        JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON s.Assignment_ID = ta.Assignment_ID");
    
    foreach ($schedules as $s) {
        $class = classById($s['Class_ID']);
        $level_id = $class['Level_ID'] ?? 3;
        
        $start_time = calculateLessonStartTime($s['Lesson_Number'], $level_id);
        $end_time = calculateLessonEndTime($s['Lesson_Number'], $level_id);
        
        dbUpd("UPDATE " . TBL_SCHEDULES . " SET Start_Time = ?, End_Time = ? WHERE Schedule_ID = ?",
              [$start_time, $end_time, $s['Schedule_ID']]);
        $updated++;
    }
    
    $_SESSION['message'] = "تم تحديث أوقات $updated حصة بنجاح";
    redirect('schedule.php');
}

// =============================================================================
// جلب البيانات للعرض
// =============================================================================

$terms = allTerms();
$assignments = allAssignments();

// جلب الحصص الحالية
$lessons = dbAll("
    SELECT s.*, ta.Teacher_ID, ta.Subject_ID, ta.Class_ID,
           u.Full_Name as Teacher_Name, sub.Subject_Name, c.Class_Name, c.Level_ID,
           (SELECT COUNT(*) FROM " . TBL_ATTENDANCE_LOG . " al WHERE al.Schedule_ID = s.Schedule_ID) as attendance_count
    FROM " . TBL_SCHEDULES . " s
    JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON s.Assignment_ID = ta.Assignment_ID
    JOIN " . TBL_USERS . " u ON ta.Teacher_ID = u.User_ID
    JOIN " . TBL_SUBJECTS . " sub ON ta.Subject_ID = sub.Subject_ID
    JOIN " . TBL_CLASSES . " c ON ta.Class_ID = c.Class_ID
    ORDER BY c.Class_Name, FIELD(s.Day_of_Week, 'Sunday','Monday','Tuesday','Wednesday','Thursday'), s.Lesson_Number
");

// تنظيم الحصص للعرض
$schedule_grid = [];
foreach ($lessons as $lesson) {
    $class_id = $lesson['Class_ID'];
    $day = $lesson['Day_of_Week'];
    $lesson_num = $lesson['Lesson_Number'];
    
    if (!isset($schedule_grid[$class_id])) {
        $schedule_grid[$class_id] = [
            'class_name' => $lesson['Class_Name'],
            'lessons' => []
        ];
    }
    
    if (!isset($schedule_grid[$class_id]['lessons'][$day])) {
        $schedule_grid[$class_id]['lessons'][$day] = [];
    }
    
    $schedule_grid[$class_id]['lessons'][$day][$lesson_num] = $lesson;
}

// إحصائيات
$total_lessons = count($lessons);
$total_classes = count($schedule_grid);
$total_teachers = count(array_unique(array_column($lessons, 'Teacher_ID')));

// جلب بيانات الحصة للتعديل
$edit_lesson = null;
if ($edit_id) {
    foreach ($lessons as $l) {
        if ($l['Schedule_ID'] == $edit_id) {
            $edit_lesson = $l;
            break;
        }
    }
}

// معالجة الرسائل
$message = $_SESSION['message'] ?? $message;
$error = $_SESSION['error'] ?? $error;
unset($_SESSION['message'], $_SESSION['error']);

// جلب قوائم للفلاتر
$classes = allClasses();
$teachers_list = allStaff();
$teachers_list = array_filter($teachers_list, fn($t) => $t['Primary_Role'] == 'teacher' || $t['Secondary_Role'] == 'teacher');

// =============================================================================
// UI
// =============================================================================

include '../includes/header.php';
?>

<style>
.schedule-container {
    max-width: 1400px;
    margin: 0 auto;
}

.info-banner {
    background: #e2f0fd;
    padding: 15px 20px;
    border-radius: 8px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 15px;
    border-right: 4px solid var(--info);
}

.info-banner i {
    font-size: 1.5em;
    color: var(--info);
}

.stats-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 15px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    padding: 15px;
    border-radius: 8px;
    text-align: center;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
}

.stat-number {
    font-size: 1.8em;
    font-weight: bold;
    color: var(--primary);
}

.action-bar {
    background: white;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 25px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

.action-buttons {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.schedule-table {
    width: 100%;
    border-collapse: collapse;
    background: white;
    border-radius: 10px;
    overflow: hidden;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    margin-bottom: 30px;
}

.schedule-table th {
    background: var(--primary);
    color: white;
    padding: 12px;
    text-align: center;
}

.schedule-table td {
    border: 1px solid var(--border);
    vertical-align: top;
    min-width: 150px;
    height: 120px;
    padding: 8px;
}

.lesson-number {
    background: var(--primary);
    color: white;
    font-weight: bold;
    text-align: center;
    width: 50px;
}

.schedule-cell {
    height: 100%;
    padding: 8px;
    position: relative;
    background: #f8f9fa;
    border-radius: 4px;
    border-right: 4px solid;
}

.schedule-cell.official {
    border-right-color: var(--success);
}

.schedule-cell.unofficial {
    border-right-color: var(--warning);
}

.cell-time {
    font-size: 0.75em;
    color: #666;
    margin-bottom: 5px;
}

.cell-teacher {
    font-weight: bold;
    color: var(--primary);
    font-size: 0.85em;
    margin-bottom: 3px;
}

.cell-subject {
    color: var(--info);
    font-size: 0.8em;
    margin-bottom: 2px;
}

.cell-actions {
    position: absolute;
    top: 2px;
    left: 2px;
    display: flex;
    gap: 2px;
    opacity: 0.3;
    transition: opacity 0.2s;
}

.schedule-cell:hover .cell-actions {
    opacity: 1;
}

.btn-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 22px;
    height: 22px;
    border-radius: 4px;
    color: white;
    text-decoration: none;
    font-size: 0.8em;
}

.btn-edit { background: var(--warning); color: var(--dark); }
.btn-delete { background: var(--danger); }

.form-section {
    background: white;
    border-radius: 10px;
    padding: 25px;
    margin-bottom: 30px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    border-right: 4px solid var(--accent);
}

.form-section h3 {
    color: var(--primary);
    margin-bottom: 20px;
}

.time-info {
    background: #f8f9fa;
    padding: 10px 15px;
    border-radius: 5px;
    margin-top: 5px;
    font-size: 0.9em;
    color: #666;
}

.empty-state {
    text-align: center;
    padding: 50px;
    color: #999;
}

.empty-state i {
    font-size: 4em;
    margin-bottom: 20px;
}
</style>

<div class="schedule-container">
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

    <!-- ===== شريط المعلومات ===== -->
    <div class="info-banner">
        <i class="fas fa-robot"></i>
        <div>
            <strong>جدول ذكي:</strong> أوقات الحصص تحسب تلقائياً بناءً على إعدادات الأوقات في صفحة الإعدادات.
            <a href="settings.php?tab=durations" style="color: var(--info); font-weight: bold;">تعديل إعدادات الأوقات</a>
        </div>
    </div>

    <!-- ===== إحصائيات ===== -->
    <div class="stats-row">
        <div class="stat-card">
            <div class="stat-number"><?= $total_lessons ?></div>
            <div class="stat-label">إجمالي الحصص</div>
        </div>
        <div class="stat-card">
            <div class="stat-number"><?= $total_classes ?></div>
            <div class="stat-label">الفصول</div>
        </div>
        <div class="stat-card">
            <div class="stat-number"><?= $total_teachers ?></div>
            <div class="stat-label">المعلمين</div>
        </div>
    </div>

    <!-- ===== شريط الإجراءات ===== -->
    <div class="action-bar">
        <div class="action-buttons">
            <a href="?add=1" class="btn btn-primary">
                <i class="fas fa-plus-circle"></i> إضافة حصة
            </a>
            <a href="?apply_times=1" class="btn btn-info" 
               onclick="return confirm('سيتم إعادة حساب أوقات جميع الحصص. هل أنت متأكد؟')">
                <i class="fas fa-sync-alt"></i> تحديث الأوقات تلقائياً
            </a>
        </div>
    </div>

    <!-- ===== نموذج إضافة/تعديل حصة ===== -->
    <?php if (isset($_GET['add']) || $edit_id): ?>
        <div class="form-section">
            <h3>
                <i class="fas fa-<?= $edit_id ? 'edit' : 'plus-circle' ?>"></i>
                <?= $edit_id ? 'تعديل الحصة' : 'إضافة حصة جديدة' ?>
            </h3>
            
            <form method="POST">
                <div class="form-grid" style="grid-template-columns: 1fr 1fr 1fr;">
                    <div class="form-group">
                        <label>التوزيع (معلم - مادة - فصل) <span class="required">*</span></label>
                        <select name="assignment_id" required>
                            <option value="">-- اختر التوزيع --</option>
                            <?php foreach ($assignments as $a): ?>
                                <option value="<?= $a['Assignment_ID'] ?>" 
                                    <?= ($edit_lesson['Assignment_ID'] ?? '') == $a['Assignment_ID'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($a['cname']) ?> - <?= htmlspecialchars($a['subname']) ?> - <?= htmlspecialchars($a['tname']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>اليوم <span class="required">*</span></label>
                        <select name="day_of_week" required>
                            <option value="">-- اختر اليوم --</option>
                            <?php foreach ($day_names as $en => $ar): ?>
                                <option value="<?= $en ?>" 
                                    <?= ($edit_lesson['Day_of_Week'] ?? '') == $en ? 'selected' : '' ?>>
                                    <?= $ar ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>رقم الحصة <span class="required">*</span></label>
                        <select name="lesson_number" required onchange="showTimeInfo(this.value)">
                            <option value="">-- اختر رقم الحصة --</option>
                            <?php for ($i = 1; $i <= 8; $i++): ?>
                                <option value="<?= $i ?>" 
                                    <?= ($edit_lesson['Lesson_Number'] ?? '') == $i ? 'selected' : '' ?>>
                                    الحصة <?= $i ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                        <div id="timeInfo" class="time-info">
                            <?php if ($edit_lesson): 
                                $class = classById($edit_lesson['Class_ID']);
                                $level_id = $class['Level_ID'] ?? 3;
                            ?>
                                وقت الحصة: <?= $edit_lesson['Start_Time'] ?> - <?= $edit_lesson['End_Time'] ?>
                            <?php else: ?>
                                سيتم حساب الوقت تلقائياً بناءً على إعدادات المرحلة
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>الفصل الدراسي</label>
                        <select name="term_id">
                            <option value="">-- بدون --</option>
                            <?php foreach ($terms as $t): ?>
                                <option value="<?= $t['Term_ID'] ?>" 
                                    <?= ($edit_lesson['Term_ID'] ?? '') == $t['Term_ID'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($t['Term_Name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group checkbox-group">
                        <label>
                            <input type="checkbox" name="is_official" 
                                   <?= !isset($edit_lesson) || $edit_lesson['Is_Official'] ? 'checked' : '' ?>>
                            <i class="fas fa-check-circle"></i>
                            حصة رسمية (تحسب في الدرجات)
                        </label>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="submit" name="save_schedule" class="btn btn-primary">
                        <i class="fas fa-save"></i> 
                        <?= $edit_id ? 'تحديث الحصة' : 'إضافة الحصة' ?>
                    </button>
                    
                    <a href="schedule.php" class="btn btn-secondary">
                        <i class="fas fa-times"></i> إلغاء
                    </a>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- ===== عرض الجدول الدراسي ===== -->
    <?php foreach ($schedule_grid as $class_id => $class_data): ?>
        <div class="card">
            <h2>
                <i class="fas fa-door-open"></i>
                <?= htmlspecialchars($class_data['class_name']) ?>
                <span class="badge badge-info" style="margin-right: 10px;">
                    <?= count($class_data['lessons']) ?> حصة
                </span>
            </h2>
            
            <div class="table-responsive">
                <table class="schedule-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <?php foreach ($days as $day): ?>
                                <th><?= $day_names[$day] ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php for ($lesson = 1; $lesson <= 8; $lesson++): ?>
                            <tr>
                                <td class="lesson-number"><?= $lesson ?></td>
                                <?php foreach ($days as $day): ?>
                                    <td>
                                        <?php if (isset($class_data['lessons'][$day][$lesson])): 
                                            $l = $class_data['lessons'][$day][$lesson];
                                        ?>
                                            <div class="schedule-cell <?= $l['Is_Official'] ? 'official' : 'unofficial' ?>">
                                                <div class="cell-actions">
                                                    <a href="?edit=<?= $l['Schedule_ID'] ?>" class="btn-icon btn-edit" title="تعديل">
                                                        <i class="fas fa-edit"></i>
                                                    </a>
                                                    <?php if ($l['attendance_count'] == 0): ?>
                                                        <a href="?delete=<?= $l['Schedule_ID'] ?>" class="btn-icon btn-delete" 
                                                           onclick="return confirm('هل أنت متأكد من حذف هذه الحصة؟')" title="حذف">
                                                            <i class="fas fa-trash"></i>
                                                        </a>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="cell-time">
                                                    <i class="fas fa-clock"></i> <?= substr($l['Start_Time'] ?? '--:--', 0, 5) ?>
                                                </div>
                                                <div class="cell-teacher">
                                                    <i class="fas fa-user"></i> <?= htmlspecialchars($l['Teacher_Name']) ?>
                                                </div>
                                                <div class="cell-subject">
                                                    <i class="fas fa-book"></i> <?= htmlspecialchars($l['Subject_Name']) ?>
                                                </div>
                                            </div>
                                        <?php else: ?>
                                            <div style="height: 100%; display: flex; align-items: center; justify-content: center; color: #ccc;">
                                                -
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endfor; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endforeach; ?>

    <?php if (empty($schedule_grid)): ?>
        <div class="empty-state">
            <i class="fas fa-calendar-times"></i>
            <h3>لا توجد حصص في الجدول</h3>
            <p>قم بإضافة أول حصة باستخدام الزر أعلاه</p>
        </div>
    <?php endif; ?>
</div>

<script>
function showTimeInfo(lessonNumber) {
    if (!lessonNumber) return;
    const timeInfo = document.getElementById('timeInfo');
    timeInfo.innerHTML = 'سيتم حساب الوقت تلقائياً بعد اختيار التوزيع';
}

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