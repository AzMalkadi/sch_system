<?php
/**
 * لوحة تحكم المعلم - Teacher Dashboard
 * الإصدار: 7.4 (نسخة شاملة)
 * التاريخ: 10 مارس 2026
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
// ===== عناوين الصفحة =====
$page_title = 'لوحة التحكم';
$section_title = 'الرئيسية';


$current_user = currentUser();
$teacher_id = $_SESSION['user_id'];
$today = date('Y-m-d');
$day_of_week = date('l');

// =============================================================================
// جلب البيانات
// =============================================================================

// إحصائيات سريعة
$today_lessons = count(teacherSchedule($teacher_id, $day_of_week));

$total_students = dbVal("
    SELECT COUNT(DISTINCT s.Student_ID)
    FROM " . TBL_TEACHING_ASSIGNMENTS . " ta
    JOIN " . TBL_STUDENTS . " s ON ta.Class_ID = s.Class_ID
    WHERE ta.Teacher_ID = ? AND s.is_active = 1
", [$teacher_id]);

$pending_referrals = dbVal("
    SELECT COUNT(*) FROM " . TBL_REFERRALS . " 
    WHERE From_Teacher = ? AND Status = 'new'
", [$teacher_id]);

$substitutions_today = dbVal("
    SELECT COUNT(*) FROM " . TBL_SUBSTITUTION_LOG . " 
    WHERE Sub_Teacher_ID = ? AND Sub_Date = ? AND Status = 'pending'
", [$teacher_id, $today]);

// جدول اليوم
$today_schedule = teacherSchedule($teacher_id, $day_of_week);

// آخر الإحالات
$recent_referrals = dbAll("
    SELECT r.*, s.Student_Name, c.Class_Name
    FROM " . TBL_REFERRALS . " r
    JOIN " . TBL_STUDENTS . " s ON r.Student_ID = s.Student_ID
    JOIN " . TBL_CLASSES . " c ON s.Class_ID = c.Class_ID
    WHERE r.From_Teacher = ?
    ORDER BY r.Created_At DESC
    LIMIT 5
", [$teacher_id]);

// التنبيهات الذكية
$alerts = userAlerts($teacher_id, true);

// آخر الأنشطة
$recent_activities = dbAll("
    SELECT al.*, u.Full_Name as User_Name
    FROM " . TBL_ACTIVITY_LOG . " al
    JOIN " . TBL_USERS . " u ON al.User_ID = u.User_ID
    WHERE al.User_ID = ?
    ORDER BY al.Created_At DESC
    LIMIT 10
", [$teacher_id]);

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
.teacher-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.stat-card-teacher {
    background: white;
    padding: 20px;
    border-radius: 10px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    text-align: center;
    border-bottom: 4px solid var(--accent);
    transition: transform 0.3s;
}

.stat-card-teacher:hover {
    transform: translateY(-5px);
}

.stat-card-teacher i {
    font-size: 2.5em;
    color: var(--primary);
    margin-bottom: 10px;
}

.stat-number {
    font-size: 2em;
    font-weight: bold;
    color: var(--primary);
}

.stat-label {
    color: #666;
    font-size: 0.9em;
}

.quick-actions {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 15px;
    margin-bottom: 30px;
}

.action-card {
    background: white;
    border-radius: 10px;
    padding: 20px;
    text-decoration: none;
    color: var(--dark);
    display: flex;
    align-items: center;
    gap: 15px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    transition: all 0.3s;
}

.action-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.2);
    background: var(--primary);
    color: white;
}

.action-card i {
    font-size: 2.5em;
    color: var(--accent);
}

.action-card:hover i {
    color: white;
}

.action-card div {
    flex: 1;
}

.action-card strong {
    display: block;
    font-size: 1.1em;
    margin-bottom: 5px;
}

.action-card small {
    color: #666;
}

.action-card:hover small {
    color: rgba(255,255,255,0.8);
}

.schedule-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.lesson-card {
    background: white;
    border-radius: 10px;
    padding: 20px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    border-right: 4px solid var(--accent);
    transition: transform 0.3s;
}

.lesson-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.2);
}

.lesson-card.substitution {
    border-right-color: var(--warning);
    background: #fff9e6;
}

.lesson-time {
    color: #666;
    font-size: 0.9em;
    margin-bottom: 10px;
}

.lesson-title {
    font-size: 1.2em;
    font-weight: bold;
    color: var(--primary);
    margin-bottom: 5px;
}

.lesson-class {
    color: var(--info);
    margin-bottom: 15px;
}

.btn-attendance {
    display: inline-block;
    background: var(--primary);
    color: white;
    padding: 8px 15px;
    border-radius: 5px;
    text-decoration: none;
    font-size: 0.95em;
    transition: all 0.3s;
}

.btn-attendance:hover {
    background: var(--secondary);
    transform: translateY(-2px);
}

.alerts-section {
    background: white;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 30px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    border-right: 4px solid var(--warning);
}

.alert-item {
    background: #fff3cd;
    color: #856404;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 10px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.alert-item:last-child {
    margin-bottom: 0;
}

.btn-sm {
    background: #856404;
    color: white;
    padding: 5px 15px;
    border-radius: 5px;
    text-decoration: none;
    font-size: 0.9em;
}

.referrals-table {
    width: 100%;
    border-collapse: collapse;
    background: white;
    border-radius: 10px;
    overflow: hidden;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}

.referrals-table th {
    background: var(--primary);
    color: white;
    padding: 12px;
}

.referrals-table td {
    padding: 12px;
    border-bottom: 1px solid var(--border);
}

.status-badge {
    display: inline-block;
    padding: 3px 10px;
    border-radius: 20px;
    font-size: 0.8em;
    font-weight: bold;
}

.status-new { background: #dc3545; color: white; }
.status-processing { background: #ffc107; color: #1e3c72; }
.status-completed { background: #28a745; color: white; }

.settings-links {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 15px;
    margin-top: 20px;
}

.settings-link {
    background: #f8f9fa;
    border-radius: 8px;
    padding: 15px;
    text-decoration: none;
    color: var(--dark);
    display: flex;
    align-items: center;
    gap: 10px;
    transition: all 0.3s;
    border: 1px solid var(--border);
}

.settings-link:hover {
    background: var(--primary);
    color: white;
    transform: translateX(-5px);
}

.settings-link i {
    width: 30px;
    text-align: center;
    font-size: 1.2em;
    color: var(--accent);
}

.settings-link:hover i {
    color: white;
}
</style>

<div class="container">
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

    <!-- ===== ترحيب ===== -->
    <div class="card" style="background: linear-gradient(135deg, var(--primary), var(--secondary)); color: white;">
        <div style="display: flex; justify-content: space-between; align-items: center;">
            <div>
                <h2 style="color: white; border-bottom-color: var(--accent);">
                    <i class="fas fa-chalkboard-teacher"></i>
                    مرحباً، أستاذ <?= htmlspecialchars($current_user['Full_Name'] ?? '') ?>
                </h2>
                <p style="margin-top: 10px; opacity: 0.9;">
                    آخر دخول: <?= fDateAr($current_user['Last_Login'] ?? date('Y-m-d')) ?>
                </p>
            </div>
            <div>
                <span class="badge" style="background: var(--accent); color: var(--dark);">
                    <i class="fas fa-calendar"></i> <?= fDateAr(date('Y-m-d')) ?>
                </span>
            </div>
        </div>
    </div>

    <!-- ===== التنبيهات الذكية ===== -->
    <?php if (!empty($alerts)): ?>
        <div class="alerts-section">
            <h3 style="display: flex; align-items: center; gap: 10px; margin-bottom: 15px;">
                <i class="fas fa-robot" style="color: var(--info);"></i>
                تنبيهات ذكية
            </h3>
            <?php foreach ($alerts as $alert): ?>
                <div class="alert-item">
                    <div>
                        <strong><?= htmlspecialchars($alert['Alert_Title']) ?></strong><br>
                        <?= htmlspecialchars($alert['Alert_Message']) ?>
                    </div>
                    <a href="#" class="btn-sm" onclick="markAlertRead(<?= $alert['Alert_ID'] ?>)">تم</a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- ===== إحصائيات سريعة ===== -->
    <div class="teacher-stats">
        <div class="stat-card-teacher">
            <i class="fas fa-calendar-day"></i>
            <div class="stat-number"><?= $today_lessons ?></div>
            <div class="stat-label">حصص اليوم</div>
        </div>
        
        <div class="stat-card-teacher">
            <i class="fas fa-user-graduate"></i>
            <div class="stat-number"><?= $total_students ?></div>
            <div class="stat-label">طلابي</div>
        </div>
        
        <div class="stat-card-teacher">
            <i class="fas fa-exclamation-circle"></i>
            <div class="stat-number"><?= $pending_referrals ?></div>
            <div class="stat-label">إحالات جديدة</div>
        </div>
        
        <div class="stat-card-teacher">
            <i class="fas fa-exchange-alt"></i>
            <div class="stat-number"><?= $substitutions_today ?></div>
            <div class="stat-label">حصص انتظار اليوم</div>
        </div>
    </div>

    <!-- ===== روابط سريعة ===== -->
    <div class="quick-actions">
        <a href="attendance.php" class="action-card">
            <i class="fas fa-check-circle"></i>
            <div>
                <strong>تحضير الحصص</strong>
                <small>تسجيل حضور وغياب الطلاب</small>
            </div>
        </a>
        
        <a href="schedule.php" class="action-card">
            <i class="fas fa-calendar-alt"></i>
            <div>
                <strong>جدولي</strong>
                <small>عرض جدول الحصص الأسبوعي</small>
            </div>
        </a>
        
        <a href="students.php" class="action-card">
            <i class="fas fa-user-graduate"></i>
            <div>
                <strong>طلابي</strong>
                <small>عرض قائمة طلابي</small>
            </div>
        </a>
        
        <a href="referrals.php" class="action-card">
            <i class="fas fa-exclamation-triangle"></i>
            <div>
                <strong>الإحالات</strong>
                <small>إنشاء ومتابعة الإحالات</small>
            </div>
        </a>
    </div>

    <!-- ===== جدول حصص اليوم ===== -->
    <div class="card">
        <h2>
            <i class="fas fa-clock"></i>
            حصص اليوم (<?= $day_of_week == 'Friday' ? 'الجمعة' : ($day_of_week == 'Saturday' ? 'السبت' : $day_of_week) ?>)
        </h2>
        
        <?php if (empty($today_schedule)): ?>
            <p style="text-align: center; color: #666; padding: 30px;">
                <i class="fas fa-calendar-times" style="font-size: 3em; margin-bottom: 10px;"></i><br>
                لا توجد حصص اليوم
            </p>
        <?php else: ?>
            <div class="schedule-grid">
                <?php foreach ($today_schedule as $lesson): ?>
                    <div class="lesson-card <?= $lesson['is_sub'] ? 'substitution' : '' ?>">
                        <div class="lesson-time">
                            <i class="fas fa-clock"></i> 
                            <?= $lesson['Start_Time'] ? $lesson['Start_Time'] . ' - ' . $lesson['End_Time'] : 'وقت متغير' ?>
                        </div>
                        <div class="lesson-title">
                            الحصة <?= $lesson['Lesson_Number'] ?>: <?= htmlspecialchars($lesson['Subject_Name']) ?>
                        </div>
                        <div class="lesson-class">
                            <i class="fas fa-door-open"></i> <?= htmlspecialchars($lesson['Class_Name']) ?>
                        </div>
                        <?php if ($lesson['is_sub']): ?>
                            <div style="background: var(--warning); color: var(--dark); padding: 3px 10px; border-radius: 20px; display: inline-block; font-size: 0.8em; margin-bottom: 10px;">
                                <i class="fas fa-star"></i> حصة انتظار (لا تحسب في الدرجات)
                            </div>
                        <?php endif; ?>
                        <a href="attendance.php?schedule=<?= $lesson['Schedule_ID'] ?>" class="btn-attendance">
                            <i class="fas fa-check-circle"></i> تحضير
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- ===== آخر الإحالات ===== -->
    <?php if (!empty($recent_referrals)): ?>
        <div class="card">
            <h2>
                <i class="fas fa-exclamation-circle"></i>
                آخر الإحالات
            </h2>
            
            <table class="referrals-table">
                <thead>
                    <tr>
                        <th>التاريخ</th>
                        <th>الطالب</th>
                        <th>الفصل</th>
                        <th>السبب</th>
                        <th>الجهة</th>
                        <th>الحالة</th>
                        <th>إجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_referrals as $ref): ?>
                        <tr>
                            <td><?= fDate($ref['Created_At']) ?></td>
                            <td><strong><?= htmlspecialchars($ref['Student_Name']) ?></strong></td>
                            <td><?= htmlspecialchars($ref['Class_Name']) ?></td>
                            <td><?= statusIcon($ref['Reason_Code']) ?> <?= statusName($ref['Reason_Code']) ?></td>
                            <td><?= $ref['To_Role'] == 'counselor' ? 'مرشد' : 'وكيل' ?></td>
                            <td>
                                <?php if ($ref['Status'] == 'new'): ?>
                                    <span class="status-badge status-new">جديد</span>
                                <?php elseif ($ref['Status'] == 'processing'): ?>
                                    <span class="status-badge status-processing">قيد المعالجة</span>
                                <?php elseif ($ref['Status'] == 'completed'): ?>
                                    <span class="status-badge status-completed">مكتمل</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="referrals.php?view=<?= $ref['Referral_ID'] ?>" class="btn btn-sm btn-info">عرض</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            
            <div style="text-align: left; margin-top: 15px;">
                <a href="referrals.php" class="btn btn-primary">عرض الكل</a>
            </div>
        </div>
    <?php endif; ?>

    <!-- ===== آخر الأنشطة ===== -->
    <?php if (!empty($recent_activities)): ?>
        <div class="card">
            <h2>
                <i class="fas fa-history"></i>
                آخر الأنشطة
            </h2>
            
            <div style="max-height: 200px; overflow-y: auto;">
                <table style="width: 100%;">
                    <tbody>
                        <?php foreach ($recent_activities as $act): ?>
                            <tr>
                                <td style="padding: 8px; border-bottom: 1px solid var(--border);">
                                    <i class="fas fa-circle" style="font-size: 0.5em; color: var(--accent); margin-left: 5px;"></i>
                                    <?= htmlspecialchars($act['Action']) ?> - <?= htmlspecialchars($act['Details']) ?>
                                    <div style="font-size: 0.8em; color: #999;">
                                        <?= timeAgo($act['Created_At'] ?? '') ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- ===== روابط الإعدادات ===== -->
    <div class="card">
        <h2>
            <i class="fas fa-cog"></i>
            إعداداتي
        </h2>
        
        <div class="settings-links">
            <a href="profile.php" class="settings-link">
                <i class="fas fa-user"></i>
                <span>الملف الشخصي</span>
            </a>
            <a href="change-password.php" class="settings-link">
                <i class="fas fa-key"></i>
                <span>تغيير كلمة المرور</span>
            </a>
            <a href="notifications.php" class="settings-link">
                <i class="fas fa-bell"></i>
                <span>الإشعارات</span>
            </a>
        </div>
    </div>
</div>

<script>
function markAlertRead(alertId) {
    fetch('../ajax/mark_alert_read.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({alert_id: alertId})
    }).then(response => response.json())
      .then(data => { if (data.success) location.reload(); });
}

function time_ago(datetime) {
    // يمكن استخدام دالة timeAgo من functions.php
    return 'منذ قليل';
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