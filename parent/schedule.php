<?php
/**
 * جدول المعلم - Teacher Schedule
 * الإصدار: 7.5 (نسخة كاملة مع عرض الأسبوع)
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

// =============================================================================
// عناوين الصفحة
// =============================================================================

$page_title = 'جدولي';
$section_title = 'الجدول';

// =============================================================================
// معالجة الفلاتر
// =============================================================================

$week_offset = isset($_GET['week']) ? (int)$_GET['week'] : 0;
$view_mode = isset($_GET['view']) ? $_GET['view'] : 'week'; // week أو day
$selected_day = isset($_GET['day']) ? $_GET['day'] : date('Y-m-d');

// حساب تواريخ الأسبوع
$start_date = date('Y-m-d', strtotime('monday this week' . ($week_offset > 0 ? ' +' . $week_offset . ' weeks' : ($week_offset < 0 ? ' ' . $week_offset . ' weeks' : ''))));
$end_date = date('Y-m-d', strtotime($start_date . ' +4 days')); // الأحد إلى الخميس

// أيام الأسبوع
$days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'];
$day_names = [
    'Sunday' => 'الأحد',
    'Monday' => 'الاثنين',
    'Tuesday' => 'الثلاثاء',
    'Wednesday' => 'الأربعاء',
    'Thursday' => 'الخميس'
];

// =============================================================================
// جلب البيانات
// =============================================================================

// جلب جدول الأسبوع
$week_schedule = getTeacherWeekSchedule($teacher_id, $start_date, $end_date);

// جلب جدول اليوم المحدد (للنوع day)
$day_schedule = [];
if ($view_mode == 'day') {
    $day_schedule = getTeacherDaySchedule($teacher_id, $selected_day);
}

// إحصائيات سريعة
$total_lessons_week = 0;
foreach ($week_schedule as $day) {
    $total_lessons_week += count($day);
}

$substitutions_count = dbVal("
    SELECT COUNT(*) FROM " . TBL_SUBSTITUTION_LOG . " 
    WHERE Sub_Teacher_ID = ? AND Sub_Date BETWEEN ? AND ?
", [$teacher_id, $start_date, $end_date]);

// جلب الموسم الحالي للأوقات
$current_season = getCurrentSeason();
$level_id = 3; // سيتم تحسينها لاحقاً
$duration = $current_season ? getDurationSettings($current_season['Season_ID'] ?? 1, $level_id) : null;

// =============================================================================
// معالجة الرسائل
// =============================================================================

$message = $_SESSION['message'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['message'], $_SESSION['error']);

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

.schedule-header {
    background: white;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 25px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

.schedule-nav {
    display: flex;
    gap: 10px;
    align-items: center;
    flex-wrap: wrap;
}

.view-toggle {
    display: flex;
    gap: 5px;
    background: #f8f9fa;
    padding: 5px;
    border-radius: 8px;
}

.view-btn {
    padding: 8px 20px;
    border-radius: 6px;
    text-decoration: none;
    color: var(--dark);
    transition: all 0.3s;
}

.view-btn:hover {
    background: var(--primary);
    color: white;
}

.view-btn.active {
    background: var(--primary);
    color: white;
}

.week-nav {
    display: flex;
    gap: 10px;
    align-items: center;
    background: #f8f9fa;
    padding: 8px 15px;
    border-radius: 8px;
}

.nav-btn {
    padding: 5px 15px;
    border-radius: 5px;
    text-decoration: none;
    color: var(--dark);
    background: white;
    transition: all 0.3s;
}

.nav-btn:hover {
    background: var(--primary);
    color: white;
}

.current-week {
    font-weight: bold;
    color: var(--primary);
    min-width: 200px;
    text-align: center;
}

.stats-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 15px;
    margin-bottom: 25px;
}

.stat-box {
    background: white;
    padding: 15px;
    border-radius: 8px;
    text-align: center;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    border-bottom: 3px solid var(--accent);
}

.stat-number {
    font-size: 1.8em;
    font-weight: bold;
    color: var(--primary);
}

.stat-label {
    color: #666;
    font-size: 0.9em;
}

.season-info {
    background: #e2f0fd;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 25px;
    display: flex;
    align-items: center;
    gap: 15px;
    border-right: 4px solid var(--info);
}

/* ===== عرض الأسبوع ===== */
.week-view {
    background: white;
    border-radius: 10px;
    overflow: hidden;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    margin-bottom: 30px;
    overflow-x: auto;
}

.week-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 800px;
}

.week-table th {
    background: var(--primary);
    color: white;
    padding: 15px;
    text-align: center;
    font-weight: 600;
}

.week-table td {
    border: 1px solid var(--border);
    vertical-align: top;
    height: 120px;
    width: 20%;
    padding: 8px;
}

.lesson-number {
    background: var(--primary);
    color: white;
    font-weight: bold;
    text-align: center;
    width: 60px;
}

.lesson-cell {
    background: #f8f9fa;
    padding: 8px;
    border-radius: 6px;
    height: 100%;
    border-right: 4px solid var(--accent);
    transition: all 0.2s;
    position: relative;
}

.lesson-cell:hover {
    transform: scale(1.02);
    box-shadow: 0 3px 10px rgba(0,0,0,0.1);
    z-index: 10;
}

.lesson-cell.substitution {
    border-right-color: var(--warning);
    background: #fff9e6;
}

.lesson-cell.attended {
    border-right-color: var(--success);
    background: #e8f5e9;
}

.lesson-time {
    font-size: 0.75em;
    color: #666;
    margin-bottom: 5px;
}

.lesson-subject {
    font-weight: bold;
    color: var(--primary);
    font-size: 0.9em;
    margin-bottom: 3px;
}

.lesson-class {
    font-size: 0.8em;
    color: var(--info);
}

.lesson-badge {
    position: absolute;
    top: 5px;
    left: 5px;
    font-size: 0.7em;
}

.empty-cell {
    color: #999;
    text-align: center;
    padding: 15px;
    font-size: 0.8em;
}

/* ===== عرض اليوم ===== */
.day-view {
    background: white;
    border-radius: 10px;
    padding: 20px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}

.day-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    padding-bottom: 15px;
    border-bottom: 2px solid var(--accent);
}

.day-title {
    font-size: 1.3em;
    font-weight: bold;
    color: var(--primary);
}

.day-lessons {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 20px;
}

.lesson-card {
    background: #f8f9fa;
    border-radius: 10px;
    padding: 20px;
    border-right: 4px solid var(--accent);
    transition: all 0.3s;
}

.lesson-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.2);
}

.lesson-card.substitution {
    border-right-color: var(--warning);
    background: #fff9e6;
}

.lesson-card.attended {
    border-right-color: var(--success);
    background: #e8f5e9;
}

.lesson-number {
    font-size: 1.2em;
    font-weight: bold;
    color: var(--primary);
    margin-bottom: 10px;
}

.lesson-details {
    margin-bottom: 15px;
}

.lesson-detail {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 5px 0;
    color: #666;
}

.lesson-detail i {
    width: 20px;
    color: var(--accent);
}

.lesson-actions {
    display: flex;
    gap: 10px;
    margin-top: 15px;
}

.btn-attendance {
    background: var(--primary);
    color: white;
    padding: 8px 15px;
    border-radius: 5px;
    text-decoration: none;
    font-size: 0.9em;
    transition: all 0.3s;
    display: inline-flex;
    align-items: center;
    gap: 5px;
}

.btn-attendance:hover {
    background: var(--secondary);
    transform: translateY(-2px);
}

.btn-attendance.disabled {
    background: var(--success);
    pointer-events: none;
    opacity: 0.8;
}

.legend {
    display: flex;
    gap: 20px;
    margin-top: 20px;
    flex-wrap: wrap;
    background: white;
    padding: 15px;
    border-radius: 8px;
}

.legend-item {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 0.9em;
}

.legend-color {
    width: 20px;
    height: 20px;
    border-radius: 4px;
}

.legend-color.normal { background: var(--accent); }
.legend-color.substitution { background: var(--warning); }
.legend-color.attended { background: var(--success); }

.print-btn {
    background: var(--info);
    color: white;
    padding: 10px 20px;
    border-radius: 5px;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    transition: all 0.3s;
}

.print-btn:hover {
    background: #138496;
    transform: translateY(-2px);
}

@media print {
    .navbar, .schedule-nav, .view-toggle, .print-btn, .legend {
        display: none !important;
    }
    body { padding-top: 0; }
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

    <!-- ===== رأس الصفحة مع التحكم ===== -->
    <div class="schedule-header">
        <div class="schedule-nav">
            <div class="view-toggle">
                <a href="?view=week&week=<?= $week_offset ?>" 
                   class="view-btn <?= $view_mode == 'week' ? 'active' : '' ?>">
                    <i class="fas fa-calendar-week"></i> أسبوعي
                </a>
                <a href="?view=day&day=<?= date('Y-m-d') ?>" 
                   class="view-btn <?= $view_mode == 'day' ? 'active' : '' ?>">
                    <i class="fas fa-calendar-day"></i> يومي
                </a>
            </div>
            
            <div class="week-nav">
                <?php if ($view_mode == 'week'): ?>
                    <a href="?view=week&week=<?= $week_offset - 1 ?>" class="nav-btn">
                        <i class="fas fa-chevron-right"></i>
                    </a>
                    <span class="current-week">
                        <?= fDateAr($start_date) ?> - <?= fDateAr($end_date) ?>
                    </span>
                    <a href="?view=week&week=<?= $week_offset + 1 ?>" class="nav-btn">
                        <i class="fas fa-chevron-left"></i>
                    </a>
                <?php else: ?>
                    <a href="?view=day&day=<?= date('Y-m-d', strtotime($selected_day . ' -1 day')) ?>" class="nav-btn">
                        <i class="fas fa-chevron-right"></i>
                    </a>
                    <span class="current-week">
                        <?= fDateAr($selected_day) ?> (<?= $day_names[date('l', strtotime($selected_day))] ?? '' ?>)
                    </span>
                    <a href="?view=day&day=<?= date('Y-m-d', strtotime($selected_day . ' +1 day')) ?>" class="nav-btn">
                        <i class="fas fa-chevron-left"></i>
                    </a>
                <?php endif; ?>
            </div>
        </div>
        
        <a href="#" onclick="window.print()" class="print-btn">
            <i class="fas fa-print"></i> طباعة
        </a>
    </div>

    <!-- ===== معلومات الموسم ===== -->
    <?php if ($duration): ?>
        <div class="season-info">
            <i class="fas fa-clock" style="font-size: 2em; color: var(--info);"></i>
            <div>
                <strong>الموسم الحالي: <?= currentSeasonName() ?></strong><br>
                مدة الحصة: <?= $duration['Lesson_Duration'] ?> دقيقة 
                | الفسحة: <?= $duration['Break_Duration'] ?> دقيقة
                <?php if ($duration['Prayer_Duration']): ?> 
                    | الصلاة: <?= $duration['Prayer_Duration'] ?> دقيقة
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- ===== إحصائيات سريعة ===== -->
    <div class="stats-row">
        <div class="stat-box">
            <div class="stat-number"><?= $total_lessons_week ?></div>
            <div class="stat-label">إجمالي الحصص الأسبوعية</div>
        </div>
        <div class="stat-box">
            <div class="stat-number" style="color: var(--warning);"><?= $substitutions_count ?></div>
            <div class="stat-label">حصص انتظار هذا الأسبوع</div>
        </div>
        <div class="stat-box">
            <div class="stat-number"><?= count($day_schedule) ?></div>
            <div class="stat-label">حصص اليوم</div>
        </div>
    </div>

    <!-- ===== عرض حسب النوع ===== -->
    <?php if ($view_mode == 'week'): ?>
        <!-- ===== عرض الأسبوع ===== -->
        <div class="week-view">
            <table class="week-table">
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
                                    <?php 
                                    $found = false;
                                    foreach ($week_schedule[$day] as $item):
                                        if ($item['Lesson_Number'] == $lesson):
                                            $found = true;
                                            $is_sub = $item['has_substitution'] ?? false;
                                    ?>
                                        <div class="lesson-cell <?= $is_sub ? 'substitution' : '' ?>">
                                            <?php if ($is_sub): ?>
                                                <span class="lesson-badge" title="حصة انتظار">⭐</span>
                                            <?php endif; ?>
                                            <div class="lesson-time">
                                                <i class="fas fa-clock"></i> 
                                                <?= $item['Start_Time'] ? substr($item['Start_Time'], 0, 5) : '--:--' ?>
                                            </div>
                                            <div class="lesson-subject">
                                                <?= htmlspecialchars($item['Subject_Name']) ?>
                                            </div>
                                            <div class="lesson-class">
                                                <i class="fas fa-door-open"></i> 
                                                <?= htmlspecialchars($item['Class_Name']) ?>
                                            </div>
                                        </div>
                                    <?php 
                                        endif;
                                    endforeach;
                                    if (!$found): 
                                    ?>
                                        <div class="empty-cell">-</div>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endfor; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <!-- ===== عرض اليوم ===== -->
        <div class="day-view">
            <div class="day-header">
                <div class="day-title">
                    <i class="fas fa-calendar-day"></i>
                    <?= fDateAr($selected_day) ?> - <?= $day_names[date('l', strtotime($selected_day))] ?? '' ?>
                </div>
                <span class="badge badge-info"><?= count($day_schedule) ?> حصص</span>
            </div>

            <?php if (empty($day_schedule)): ?>
                <div style="text-align: center; padding: 50px;">
                    <i class="fas fa-calendar-times" style="font-size: 4em; color: #ccc;"></i>
                    <h3 style="margin-top: 20px;">لا توجد حصص في هذا اليوم</h3>
                </div>
            <?php else: ?>
                <div class="day-lessons">
                    <?php foreach ($day_schedule as $lesson): ?>
                        <div class="lesson-card <?= $lesson['is_substitution'] ? 'substitution' : ($lesson['is_attended'] ? 'attended' : '') ?>">
                            <div class="lesson-number">
                                الحصة <?= $lesson['Lesson_Number'] ?>
                                <?php if ($lesson['is_substitution']): ?>
                                    <span class="badge badge-warning" style="margin-right: 10px;">⭐ حصة انتظار</span>
                                <?php endif; ?>
                                <?php if ($lesson['is_attended']): ?>
                                    <span class="badge badge-success" style="margin-right: 10px;">✓ تم التحضير</span>
                                <?php endif; ?>
                            </div>
                            
                            <div class="lesson-details">
                                <div class="lesson-detail">
                                    <i class="fas fa-door-open"></i>
                                    <span><?= htmlspecialchars($lesson['Class_Name']) ?></span>
                                </div>
                                <div class="lesson-detail">
                                    <i class="fas fa-book"></i>
                                    <span><?= htmlspecialchars($lesson['Subject_Name']) ?></span>
                                </div>
                                <?php if ($lesson['Start_Time']): ?>
                                    <div class="lesson-detail">
                                        <i class="fas fa-clock"></i>
                                        <span><?= substr($lesson['Start_Time'], 0, 5) ?> - <?= substr($lesson['End_Time'], 0, 5) ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <?php if (!$lesson['is_attended']): ?>
                                <div class="lesson-actions">
                                    <a href="attendance.php?schedule=<?= $lesson['Schedule_ID'] ?>" 
                                       class="btn-attendance">
                                        <i class="fas fa-check-circle"></i> تحضير
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- ===== دليل الألوان ===== -->
    <div class="legend">
        <div class="legend-item">
            <div class="legend-color normal"></div>
            <span>حصص عادية</span>
        </div>
        <div class="legend-item">
            <div class="legend-color substitution"></div>
            <span>حصص انتظار</span>
        </div>
        <div class="legend-item">
            <div class="legend-color attended"></div>
            <span>تم تحضيرها</span>
        </div>
    </div>

    <!-- ===== روابط سريعة ===== -->
    <div style="display: flex; gap: 10px; margin-top: 20px; flex-wrap: wrap;">
        <a href="attendance.php" class="btn btn-primary">
            <i class="fas fa-check-circle"></i> تحضير حصة
        </a>
        <a href="dashboard.php" class="btn btn-secondary">
            <i class="fas fa-tachometer-alt"></i> العودة للرئيسية
        </a>
    </div>
</div>

<script>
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