<?php
/**
 * لوحة تحكم المرشد الطلابي - Counselor Dashboard
 * الإصدار: 7.4 (نسخة كاملة)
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

checkCounselor();

// ===== عناوين الصفحة =====
$page_title = 'لوحة التحكم';
$section_title = 'الرئيسية';


$current_user = currentUser();
$counselor_id = $_SESSION['user_id'];

// =============================================================================
// جلب البيانات
// =============================================================================

// إحصائيات الإحالات
$stats = [
    'new' => dbVal("SELECT COUNT(*) FROM " . TBL_REFERRALS . " WHERE To_Role = 'counselor' AND Status = 'new'"),
    'processing' => dbVal("SELECT COUNT(*) FROM " . TBL_REFERRALS . " WHERE To_Role = 'counselor' AND Status = 'processing'"),
    'completed' => dbVal("SELECT COUNT(*) FROM " . TBL_REFERRALS . " WHERE To_Role = 'counselor' AND Status = 'completed'"),
    'closed' => dbVal("SELECT COUNT(*) FROM " . TBL_REFERRALS . " WHERE To_Role = 'counselor' AND Status = 'closed'"),
    'total' => dbVal("SELECT COUNT(*) FROM " . TBL_REFERRALS . " WHERE To_Role = 'counselor'")
];

// أحدث الإحالات
$recent_referrals = dbAll("
    SELECT r.*, s.Student_Name, s.Class_ID, c.Class_Name, u.Full_Name as Teacher_Name
    FROM " . TBL_REFERRALS . " r
    JOIN " . TBL_STUDENTS . " s ON r.Student_ID = s.Student_ID
    JOIN " . TBL_CLASSES . " c ON s.Class_ID = c.Class_ID
    JOIN " . TBL_USERS . " u ON r.From_Teacher = u.User_ID
    WHERE r.To_Role = 'counselor'
    ORDER BY r.Created_At DESC
    LIMIT 10
");

// أكثر الطلاب إحالة
$top_students = dbAll("
    SELECT s.Student_ID, s.Student_Name, c.Class_Name, COUNT(*) as referral_count
    FROM " . TBL_REFERRALS . " r
    JOIN " . TBL_STUDENTS . " s ON r.Student_ID = s.Student_ID
    JOIN " . TBL_CLASSES . " c ON s.Class_ID = c.Class_ID
    WHERE r.To_Role = 'counselor'
    GROUP BY s.Student_ID
    ORDER BY referral_count DESC
    LIMIT 5
");

// توزيع الأسباب
$reasons_distribution = dbAll("
    SELECT Reason_Code, COUNT(*) as count
    FROM " . TBL_REFERRALS . "
    WHERE To_Role = 'counselor'
    GROUP BY Reason_Code
    ORDER BY count DESC
");

// آخر الأنشطة
$recent_activities = recentActivities(10);

// إحصائيات إضافية
$students_count = dbVal("SELECT COUNT(*) FROM " . TBL_STUDENTS . " WHERE is_active = 1");
$teachers_count = dbVal("SELECT COUNT(*) FROM " . TBL_USERS . " WHERE Primary_Role = 'teacher'");
$classes_count = dbVal("SELECT COUNT(*) FROM " . TBL_CLASSES . " WHERE is_active = 1");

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
.counselor-dashboard {
    max-width: 1400px;
    margin: 0 auto;
}

.welcome-section {
    background: linear-gradient(135deg, var(--primary), var(--secondary));
    color: white;
    border-radius: 10px;
    padding: 25px;
    margin-bottom: 30px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.welcome-title {
    font-size: 1.5em;
    margin-bottom: 10px;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    border-radius: 10px;
    padding: 20px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    text-align: center;
    transition: transform 0.3s;
    border-bottom: 4px solid;
}

.stat-card:hover {
    transform: translateY(-5px);
}

.stat-card.new { border-bottom-color: #dc3545; }
.stat-card.processing { border-bottom-color: #ffc107; }
.stat-card.completed { border-bottom-color: #28a745; }
.stat-card.closed { border-bottom-color: #6c757d; }
.stat-card.total { border-bottom-color: var(--info); }

.stat-number {
    font-size: 2.2em;
    font-weight: bold;
    color: var(--primary);
    line-height: 1.2;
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

.dashboard-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
    margin-bottom: 30px;
}

@media (max-width: 768px) {
    .dashboard-grid {
        grid-template-columns: 1fr;
    }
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

.referral-item {
    padding: 15px;
    border-bottom: 1px solid var(--border);
    transition: background 0.2s;
}

.referral-item:hover {
    background: #f8f9fa;
}

.referral-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 5px;
}

.referral-student {
    font-weight: bold;
    color: var(--primary);
}

.referral-class {
    font-size: 0.8em;
    color: #999;
}

.referral-reason {
    font-size: 0.9em;
    color: #666;
    margin: 5px 0;
}

.referral-meta {
    display: flex;
    gap: 15px;
    font-size: 0.8em;
    color: #999;
}

.status-badge {
    display: inline-block;
    padding: 3px 10px;
    border-radius: 20px;
    font-size: 0.7em;
    font-weight: bold;
}

.status-new { background: #dc3545; color: white; }
.status-processing { background: #ffc107; color: #1e3c72; }
.status-completed { background: #28a745; color: white; }

.chart-bar {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 8px 0;
}

.bar-label {
    min-width: 100px;
    font-size: 0.9em;
}

.bar-value {
    height: 25px;
    background: var(--accent);
    border-radius: 5px;
    display: flex;
    align-items: center;
    padding: 0 10px;
    color: white;
    font-weight: bold;
    font-size: 0.8em;
}

.top-student-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 10px;
    border-bottom: 1px solid var(--border);
}

.top-student-name {
    font-weight: bold;
    color: var(--primary);
}

.top-student-count {
    background: var(--danger);
    color: white;
    padding: 2px 8px;
    border-radius: 12px;
    font-size: 0.8em;
}

.activity-item {
    padding: 10px;
    border-bottom: 1px solid var(--border);
    font-size: 0.9em;
}

.activity-time {
    font-size: 0.7em;
    color: #999;
    margin-top: 3px;
}

.btn-view-all {
    display: block;
    text-align: center;
    padding: 10px;
    background: #f8f9fa;
    color: var(--primary);
    text-decoration: none;
    border-radius: 5px;
    margin-top: 15px;
    transition: all 0.3s;
}

.btn-view-all:hover {
    background: var(--primary);
    color: white;
}
</style>

<div class="counselor-dashboard">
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

    <!-- ===== قسم الترحيب ===== -->
    <div class="welcome-section">
        <div>
            <h1 class="welcome-title">
                <i class="fas fa-hand-holding-heart"></i>
                مرحباً، أستاذ <?= htmlspecialchars($current_user['Full_Name'] ?? '') ?>
            </h1>
            <p style="opacity: 0.9;">
                آخر دخول: <?= fDateAr($current_user['Last_Login'] ?? date('Y-m-d')) ?>
            </p>
        </div>
        <div>
            <span class="badge" style="background: var(--accent); color: var(--dark); padding: 10px 20px;">
                <i class="fas fa-calendar"></i> <?= fDateAr(date('Y-m-d')) ?>
            </span>
        </div>
    </div>

    <!-- ===== إحصائيات سريعة ===== -->
    <div class="stats-grid">
        <div class="stat-card new">
            <div class="stat-number"><?= $stats['new'] ?></div>
            <div class="stat-label">إحالات جديدة</div>
        </div>
        <div class="stat-card processing">
            <div class="stat-number"><?= $stats['processing'] ?></div>
            <div class="stat-label">قيد المعالجة</div>
        </div>
        <div class="stat-card completed">
            <div class="stat-number"><?= $stats['completed'] ?></div>
            <div class="stat-label">مكتملة</div>
        </div>
        <div class="stat-card total">
            <div class="stat-number"><?= $stats['total'] ?></div>
            <div class="stat-label">إجمالي الإحالات</div>
        </div>
    </div>

    <!-- ===== روابط سريعة ===== -->
    <div class="quick-actions">
        <a href="referrals.php?status=new" class="action-card">
            <i class="fas fa-exclamation-circle"></i>
            <div>
                <strong>إحالات جديدة</strong>
                <small><?= $stats['new'] ?> بحاجة لمتابعة</small>
            </div>
        </a>
        <a href="referrals.php?status=processing" class="action-card">
            <i class="fas fa-spinner"></i>
            <div>
                <strong>قيد المعالجة</strong>
                <small><?= $stats['processing'] ?> جاري متابعتها</small>
            </div>
        </a>
        <a href="students.php" class="action-card">
            <i class="fas fa-users"></i>
            <div>
                <strong>الطلاب</strong>
                <small>عرض قائمة الطلاب</small>
            </div>
        </a>
        <a href="reports.php" class="action-card">
            <i class="fas fa-chart-pie"></i>
            <div>
                <strong>تقارير</strong>
                <small>تحليلات وإحصائيات</small>
            </div>
        </a>
    </div>

    <!-- ===== المحتوى الرئيسي ===== -->
    <div class="dashboard-grid">
        <!-- آخر الإحالات -->
        <div class="widget">
            <div class="widget-title">
                <i class="fas fa-clock" style="color: var(--info);"></i>
                آخر الإحالات
                <?php if ($stats['new'] > 0): ?>
                    <span class="badge badge-danger"><?= $stats['new'] ?> جديدة</span>
                <?php endif; ?>
            </div>

            <?php if (empty($recent_referrals)): ?>
                <p style="text-align: center; color: #666; padding: 30px;">
                    <i class="fas fa-inbox" style="font-size: 3em; margin-bottom: 10px;"></i><br>
                    لا توجد إحالات
                </p>
            <?php else: ?>
                <?php foreach (array_slice($recent_referrals, 0, 5) as $ref): ?>
                    <div class="referral-item">
                        <div class="referral-header">
                            <span class="referral-student"><?= htmlspecialchars($ref['Student_Name']) ?></span>
                            <span class="status-badge status-<?= $ref['Status'] ?>">
                                <?php 
                                    $status_names = ['new'=>'جديد', 'processing'=>'قيد المعالجة', 'completed'=>'مكتمل'];
                                    echo $status_names[$ref['Status']] ?? $ref['Status'];
                                ?>
                            </span>
                        </div>
                        <div class="referral-class">
                            <i class="fas fa-door-open"></i> <?= htmlspecialchars($ref['Class_Name']) ?>
                        </div>
                        <div class="referral-reason">
                            <?= statusIcon($ref['Reason_Code']) ?> <?= statusName($ref['Reason_Code']) ?>
                        </div>
                        <div class="referral-meta">
                            <span><i class="fas fa-user"></i> <?= htmlspecialchars($ref['Teacher_Name']) ?></span>
                            <span><i class="fas fa-calendar"></i> <?= fDate($ref['Created_At']) ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
                
                <a href="referrals.php" class="btn-view-all">
                    <i class="fas fa-arrow-left"></i> عرض جميع الإحالات
                </a>
            <?php endif; ?>
        </div>

        <!-- أكثر الطلاب إحالة -->
        <div class="widget">
            <div class="widget-title">
                <i class="fas fa-exclamation-triangle" style="color: var(--warning);"></i>
                أكثر الطلاب إحالة
            </div>

            <?php if (empty($top_students)): ?>
                <p style="text-align: center; color: #666; padding: 30px;">
                    <i class="fas fa-user-check" style="font-size: 3em; margin-bottom: 10px;"></i><br>
                    لا توجد بيانات كافية
                </p>
            <?php else: ?>
                <?php foreach ($top_students as $student): ?>
                    <div class="top-student-item">
                        <div>
                            <span class="top-student-name"><?= htmlspecialchars($student['Student_Name']) ?></span>
                            <span style="font-size: 0.8em; color: #999; margin-right: 5px;">
                                (<?= htmlspecialchars($student['Class_Name']) ?>)
                            </span>
                        </div>
                        <span class="top-student-count"><?= $student['referral_count'] ?></span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- ===== الصف الثاني ===== -->
    <div class="dashboard-grid">
        <!-- توزيع الأسباب -->
        <div class="widget">
            <div class="widget-title">
                <i class="fas fa-chart-pie" style="color: var(--success);"></i>
                توزيع الأسباب
            </div>

            <?php 
            $total_reasons = array_sum(array_column($reasons_distribution, 'count'));
            if ($total_reasons > 0): 
            ?>
                <?php foreach ($reasons_distribution as $reason): 
                    $percentage = round(($reason['count'] / $total_reasons) * 100, 1);
                ?>
                    <div class="chart-bar">
                        <span class="bar-label"><?= statusName($reason['Reason_Code']) ?></span>
                        <div class="bar-value" style="width: <?= $percentage * 2 ?>px; min-width: 50px;">
                            <?= $reason['count'] ?> (<?= $percentage ?>%)
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p style="text-align: center; color: #666; padding: 30px;">لا توجد بيانات</p>
            <?php endif; ?>
        </div>

        <!-- آخر الأنشطة -->
        <div class="widget">
            <div class="widget-title">
                <i class="fas fa-history" style="color: var(--info);"></i>
                آخر الأنشطة
            </div>

            <?php if (empty($recent_activities)): ?>
                <p style="text-align: center; color: #666; padding: 30px;">لا توجد أنشطة</p>
            <?php else: ?>
                <?php foreach (array_slice($recent_activities, 0, 7) as $act): ?>
                    <div class="activity-item">
                        <div>
                            <i class="fas fa-circle" style="font-size: 0.5em; color: var(--accent); margin-left: 5px;"></i>
                            <?= htmlspecialchars($act['uname'] ?? '') ?> - <?= htmlspecialchars($act['Action'] ?? '') ?>
                        </div>
                        <div class="activity-time">
                            <?= time_ago($act['Created_At'] ?? '') ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- ===== إحصائيات عامة ===== -->
    <div class="stats-grid" style="margin-top: 20px;">
        <div class="stat-card" style="border-bottom-color: var(--info);">
            <div class="stat-number"><?= $students_count ?></div>
            <div class="stat-label">إجمالي الطلاب</div>
        </div>
        <div class="stat-card" style="border-bottom-color: var(--success);">
            <div class="stat-number"><?= $teachers_count ?></div>
            <div class="stat-label">عدد المعلمين</div>
        </div>
        <div class="stat-card" style="border-bottom-color: var(--warning);">
            <div class="stat-number"><?= $classes_count ?></div>
            <div class="stat-label">عدد الفصول</div>
        </div>
    </div>
</div>

<?php
// دالة مساعدة للوقت المنقضي
function time_ago($datetime) {
    $time = strtotime($datetime);
    $now = time();
    $diff = $now - $time;
    
    if ($diff < 60) return 'منذ لحظات';
    if ($diff < 3600) return 'منذ ' . floor($diff/60) . ' دقيقة';
    if ($diff < 86400) return 'منذ ' . floor($diff/3600) . ' ساعة';
    return 'منذ ' . floor($diff/86400) . ' يوم';
}
?>

<?php
// =============================================================================
// Footer
// =============================================================================
include '../includes/footer.php';
?>