<?php
/**
 * لوحة تحكم المدير
 */

define('ACCESS_ALLOWED', true);
require_once '../config.php';
require_once '../conn.php';
require_once '../functions.php';
require_once '../auth.php';

checkAdminOrVice();

// ===== عناوين الصفحة =====
$page_title = 'لوحة التحكم';
$section_title = 'الرئيسية';

$current_user = currentUser();
$stats = adminStats();
$today_status = todayStatus();
$pending = pendingLessons();
$recent_activities = recentActivities(10);
$recent_referrals = allReferrals(null, 'new', null);

// إحصائيات إضافية
$total_students = $stats['students'] ?? 0;
$total_teachers = $stats['teachers'] ?? 0;
$total_staff = $stats['staff'] ?? 0;
$total_classes = $stats['classes'] ?? 0;
$today_attendance = $stats['attendance'] ?? 0;
$pending_count = $stats['pending'] ?? 0;
$new_referrals = $stats['referrals'] ?? 0;

// جلب آخر البيانات
$recent_students = dbAll("SELECT Student_ID, Student_Name, Class_ID FROM " . TBL_STUDENTS . " WHERE is_active = 1 ORDER BY Created_At DESC LIMIT 5");
$recent_teachers = dbAll("SELECT User_ID, Full_Name, Primary_Role FROM " . TBL_USERS . " WHERE Primary_Role != 'parent' ORDER BY Created_At DESC LIMIT 5");

$message = $_SESSION['message'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['message'], $_SESSION['error']);

include '../includes/header.php';
?>

<style>
.dashboard-widgets {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
    gap: 20px;
    margin-top: 30px;
}

.widget {
    background: white;
    border-radius: 10px;
    padding: 20px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}

.widget-title {
    font-size: 1.1em;
    color: var(--primary);
    margin-bottom: 15px;
    padding-bottom: 10px;
    border-bottom: 2px solid var(--accent);
    display: flex;
    align-items: center;
    gap: 10px;
}

.quick-links-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 15px;
    margin-top: 30px;
}

.quick-link-card {
    background: white;
    border-radius: 10px;
    padding: 20px;
    text-align: center;
    text-decoration: none;
    color: var(--dark);
    transition: all 0.3s;
    border: 1px solid var(--border);
}

.quick-link-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.2);
    border-color: var(--accent);
}

.quick-link-card i {
    font-size: 2.5em;
    margin-bottom: 10px;
    color: var(--primary);
}

.quick-link-card span {
    display: block;
    font-weight: 600;
}

.quick-link-card small {
    display: block;
    font-size: 0.8em;
    color: #999;
    margin-top: 5px;
}

.settings-section {
    background: linear-gradient(135deg, #f8f9fa, #e9ecef);
    border-radius: 10px;
    padding: 20px;
    margin-top: 30px;
}

.settings-title {
    display: flex;
    align-items: center;
    gap: 10px;
    color: var(--primary);
    margin-bottom: 20px;
}

.settings-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 15px;
}

.settings-link {
    background: white;
    border-radius: 8px;
    padding: 15px;
    text-decoration: none;
    color: var(--dark);
    display: flex;
    align-items: center;
    gap: 10px;
    transition: all 0.3s;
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
}
</style>

<div class="container">
    <?php if ($message): ?>
        <div class="message success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($message) ?></div>
    <?php endif; ?>
    
    <?php if ($error): ?>
        <div class="message error"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <!-- ترحيب -->
    <div class="card" style="background: linear-gradient(135deg, var(--primary), var(--secondary)); color: white;">
        <div style="display: flex; justify-content: space-between; align-items: center;">
            <div>
                <h2 style="color: white; border-bottom-color: var(--accent);">
                    <i class="fas fa-tachometer-alt"></i>
                    مرحباً، <?= htmlspecialchars($current_user['Full_Name'] ?? 'المدير') ?>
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

    <!-- إحصائيات سريعة -->
    <div class="stats-grid">
        <div class="stat-card">
            <i class="fas fa-user-graduate"></i>
            <h3><?= number_format($total_students) ?></h3>
            <p>إجمالي الطلاب النشطين</p>
            <a href="students.php" style="color: var(--accent); font-size: 0.9em;">عرض الكل →</a>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-chalkboard-teacher"></i>
            <h3><?= number_format($total_teachers) ?></h3>
            <p>إجمالي المعلمين</p>
            <a href="teachers.php" style="color: var(--accent); font-size: 0.9em;">عرض الكل →</a>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-door-open"></i>
            <h3><?= number_format($total_classes) ?></h3>
            <p>عدد الفصول</p>
            <a href="classes.php" style="color: var(--accent); font-size: 0.9em;">عرض الكل →</a>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-book"></i>
            <h3><?= number_format(dbVal("SELECT COUNT(*) FROM " . TBL_SUBJECTS . " WHERE is_active = 1")) ?></h3>
            <p>المواد الدراسية</p>
            <a href="subjects.php" style="color: var(--accent); font-size: 0.9em;">عرض الكل →</a>
        </div>
    </div>

    <!-- إحصائيات اليوم -->
    <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 15px; margin-bottom: 30px;">
        <div style="background: white; padding: 15px; border-radius: 8px; text-align: center;">
            <div style="font-size: 1.8em; font-weight: bold; color: var(--primary);"><?= $today_attendance ?></div>
            <div style="color: #666;">حصص تم تحضيرها اليوم</div>
        </div>
        <div style="background: white; padding: 15px; border-radius: 8px; text-align: center;">
            <div style="font-size: 1.8em; font-weight: bold; color: var(--warning);"><?= $pending_count ?></div>
            <div style="color: #666;">حصص متبقية</div>
        </div>
        <div style="background: white; padding: 15px; border-radius: 8px; text-align: center;">
            <div style="font-size: 1.8em; font-weight: bold; color: var(--success);"><?= $today_status['ح'] ?? 0 ?></div>
            <div style="color: #666;">حضور اليوم</div>
        </div>
        <div style="background: white; padding: 15px; border-radius: 8px; text-align: center;">
            <div style="font-size: 1.8em; font-weight: bold; color: var(--danger);"><?= $today_status['غ'] ?? 0 ?></div>
            <div style="color: #666;">غياب اليوم</div>
        </div>
    </div>

    <!-- روابط سريعة للإعدادات -->
    <div class="settings-section">
        <div class="settings-title">
            <i class="fas fa-cog" style="font-size: 1.5em;"></i>
            <h3>الإعدادات والتهيئة</h3>
        </div>
        
        <div class="settings-grid">
            <a href="settings.php?tab=general" class="settings-link">
                <i class="fas fa-cog"></i>
                <span>الإعدادات العامة</span>
            </a>
            <a href="settings.php?tab=seasons" class="settings-link">
                <i class="fas fa-calendar"></i>
                <span>المواسم الدراسية</span>
            </a>
            <a href="settings.php?tab=durations" class="settings-link">
                <i class="fas fa-clock"></i>
                <span>أوقات الحصص</span>
            </a>
            <a href="settings.php?tab=terms" class="settings-link">
                <i class="fas fa-calendar-alt"></i>
                <span>الفصول الدراسية</span>
            </a>
        </div>
    </div>

    <!-- الودجتس -->
    <div class="dashboard-widgets">
        <!-- الحصص غير المحضرة -->
        <div class="widget">
            <div class="widget-title">
                <i class="fas fa-clock" style="color: var(--warning);"></i>
                الحصص غير المحضرة اليوم
                <?php if ($pending_count > 0): ?>
                    <span class="badge badge-danger"><?= $pending_count ?></span>
                <?php endif; ?>
            </div>
            
            <?php if (empty($pending)): ?>
                <p style="color: #28a745; text-align: center; padding: 20px;">
                    <i class="fas fa-check-circle" style="font-size: 3em; margin-bottom: 10px;"></i><br>
                    تم تحضير جميع الحصص 🎉
                </p>
            <?php else: ?>
                <?php foreach (array_slice($pending, 0, 5) as $lesson): ?>
                    <div style="background: #fff3cd; padding: 10px; border-radius: 5px; margin-bottom: 10px;">
                        <div style="display: flex; justify-content: space-between;">
                            <strong>ح<?= $lesson['Lesson_Number'] ?> - <?= htmlspecialchars($lesson['Class_Name']) ?></strong>
                            <span style="color: var(--warning);">⏰ <?= $lesson['Start_Time'] ?></span>
                        </div>
                        <div style="margin-top: 5px; color: #666;">
                            <?= htmlspecialchars($lesson['Subject_Name']) ?> - <?= htmlspecialchars($lesson['tname']) ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                
                <?php if (count($pending) > 5): ?>
                    <div style="text-align: left; margin-top: 10px;">
                        <a href="schedule.php" class="btn btn-sm btn-primary">عرض الكل</a>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <!-- آخر الإحالات -->
        <div class="widget">
            <div class="widget-title">
                <i class="fas fa-exclamation-circle" style="color: var(--danger);"></i>
                آخر الإحالات
                <?php if ($new_referrals > 0): ?>
                    <span class="badge badge-danger"><?= $new_referrals ?></span>
                <?php endif; ?>
            </div>
            
            <?php if (empty($recent_referrals)): ?>
                <p style="color: #666; text-align: center; padding: 20px;">
                    <i class="fas fa-check-circle" style="font-size: 3em; margin-bottom: 10px; color: #ccc;"></i><br>
                    لا توجد إحالات جديدة
                </p>
            <?php else: ?>
                <?php foreach (array_slice($recent_referrals, 0, 5) as $ref): ?>
                    <div style="display: flex; justify-content: space-between; align-items: center; padding: 10px; border-bottom: 1px solid var(--border);">
                        <div>
                            <strong><?= htmlspecialchars($ref['Student_Name']) ?></strong><br>
                            <small><?= statusIcon($ref['Reason_Code']) ?> <?= statusName($ref['Reason_Code']) ?></small>
                        </div>
                        <a href="referrals.php?view=<?= $ref['Referral_ID'] ?>" class="btn btn-sm btn-info">عرض</a>
                    </div>
                <?php endforeach; ?>
                
                <div style="text-align: left; margin-top: 10px;">
                    <a href="referrals.php" class="btn btn-sm btn-primary">عرض الكل</a>
                </div>
            <?php endif; ?>
        </div>

        <!-- آخر الطلاب المضافين -->
        <div class="widget">
            <div class="widget-title">
                <i class="fas fa-user-graduate" style="color: var(--success);"></i>
                آخر الطلاب المضافين
            </div>
            
            <?php if (empty($recent_students)): ?>
                <p style="color: #666; text-align: center; padding: 20px;">لا يوجد طلاب</p>
            <?php else: ?>
                <?php foreach ($recent_students as $s): ?>
                    <div style="display: flex; justify-content: space-between; align-items: center; padding: 8px; border-bottom: 1px solid var(--border);">
                        <div>
                            <strong><?= htmlspecialchars($s['Student_Name']) ?></strong><br>
                            <small>الفصل: <?= htmlspecialchars($s['Class_ID'] ?? '-') ?></small>
                        </div>
                        <a href="students.php?edit=<?= $s['Student_ID'] ?>" class="btn btn-sm btn-edit">✏️</a>
                    </div>
                <?php endforeach; ?>
                
                <div style="text-align: left; margin-top: 10px;">
                    <a href="students.php" class="btn btn-sm btn-primary">عرض الكل</a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- روابط سريعة شاملة -->
    <div class="quick-links-grid">
        <a href="students.php" class="quick-link-card">
            <i class="fas fa-user-graduate"></i>
            <span>الطلاب</span>
            <small>إدارة بيانات الطلاب</small>
        </a>
        <a href="teachers.php" class="quick-link-card">
            <i class="fas fa-chalkboard-teacher"></i>
            <span>المعلمين</span>
            <small>إدارة المعلمين والموظفين</small>
        </a>
        <a href="classes.php" class="quick-link-card">
            <i class="fas fa-door-open"></i>
            <span>الفصول</span>
            <small>إدارة الفصول الدراسية</small>
        </a>
        <a href="subjects.php" class="quick-link-card">
            <i class="fas fa-book"></i>
            <span>المواد</span>
            <small>إدارة المواد الدراسية</small>
        </a>
        <a href="assignments.php" class="quick-link-card">
            <i class="fas fa-tasks"></i>
            <span>التوزيعات</span>
            <small>توزيع المعلمين على المواد</small>
        </a>
        <a href="schedule.php" class="quick-link-card">
            <i class="fas fa-calendar-alt"></i>
            <span>الجدول</span>
            <small>إدارة الجدول الدراسي</small>
        </a>
        <a href="substitutions.php" class="quick-link-card">
            <i class="fas fa-exchange-alt"></i>
            <span>حصص الانتظار</span>
            <small>إدارة حصص الانتظار</small>
        </a>
        <a href="referrals.php" class="quick-link-card">
            <i class="fas fa-exclamation-circle"></i>
            <span>الإحالات</span>
            <small>متابعة الإحالات</small>
        </a>
        <a href="reports.php" class="quick-link-card">
            <i class="fas fa-chart-bar"></i>
            <span>التقارير</span>
            <small>التقارير والإحصائيات</small>
        </a>
        <a href="settings.php" class="quick-link-card">
            <i class="fas fa-cog"></i>
            <span>الإعدادات</span>
            <small>إعدادات النظام</small>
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

<?php include '../includes/footer.php'; ?>