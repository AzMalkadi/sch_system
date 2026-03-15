<?php
/**
 * لوحة تحكم المدير - Admin Dashboard
 * الإصدار: 2.0 (مع إحصائيات متقدمة)
 * التاريخ: 2026-03-09
 */

// تعريف الثابت مرة واحدة فقط
if (!defined('ACCESS_ALLOWED')) {
    define('ACCESS_ALLOWED', true);
}

require_once '../config.php';
require_once '../conn.php';
require_once '../functions.php';
require_once '../auth.php';

checkAdminOrVice();

// متغيرات الهيدر
$page_title = 'لوحة التحكم';
$section_title = 'لوحة التحكم';

$current_user = getCurrentUser();
$today = date('Y-m-d');

// ============================================
// إحصائيات سريعة
// ============================================

// عدد الطلاب الكلي
$total_students = dbExec("SELECT COUNT(*) as cnt FROM " . TBL_STUDENTS . " WHERE is_active = 1", [], 'value');

// عدد الطلاب غير النشطين
$inactive_students = dbExec("SELECT COUNT(*) as cnt FROM " . TBL_STUDENTS . " WHERE is_active = 0", [], 'value');

// عدد المعلمين والموظفين (بدون أولياء الأمور)
$total_teachers = dbExec("SELECT COUNT(*) as cnt FROM " . TBL_USERS . " WHERE Primary_Role != 'parent' AND is_active = 1", [], 'value');

// عدد الفصول النشطة
$total_classes = dbExec("SELECT COUNT(*) as cnt FROM " . TBL_CLASSES . " WHERE is_active = 1", [], 'value');

// عدد المواد
$total_subjects = dbExec("SELECT COUNT(*) as cnt FROM " . TBL_SUBJECTS . " WHERE is_active = 1", [], 'value');

// ============================================
// إحصائيات اليوم
// ============================================

// عدد الحصص التي تم تحضيرها اليوم
$today_attendance = dbExec("SELECT COUNT(DISTINCT Schedule_ID) as cnt FROM " . TBL_ATTENDANCE_LOG . " WHERE Date = ?", [$today], 'value');

// إجمالي عدد الحصص المقررة اليوم
$total_lessons_today = dbExec("
    SELECT COUNT(*) as cnt FROM " . TBL_SCHEDULES . " 
    WHERE Day_of_Week = DAYNAME(?)", [$today], 'value');

// الحصص المتبقية (غير المحضرة)
$pending_lessons = $total_lessons_today - $today_attendance;

// عدد الطلاب الحاضرين اليوم
$present_today = dbExec("
    SELECT COUNT(DISTINCT Student_ID) as cnt 
    FROM " . TBL_ATTENDANCE_LOG . " 
    WHERE Date = ? AND Status_Code IN ('ح', 'ج', 'م', 'ذ')", [$today], 'value');

// عدد الطلاب الغائبين اليوم
$absent_today = dbExec("
    SELECT COUNT(DISTINCT Student_ID) as cnt 
    FROM " . TBL_ATTENDANCE_LOG . " 
    WHERE Date = ? AND Status_Code IN ('غ', 'هـ')", [$today], 'value');

// ============================================
// الإحالات الجديدة
// ============================================
$new_referrals = dbExec("
    SELECT COUNT(*) as cnt FROM " . TBL_REFERRALS . " 
    WHERE Status = 'new'", [], 'value');

// الإحالات قيد المعالجة
$processing_referrals = dbExec("
    SELECT COUNT(*) as cnt FROM " . TBL_REFERRALS . " 
    WHERE Status = 'processing'", [], 'value');

// ============================================
// توزيع حالات اليوم
// ============================================
$status_distribution = dbExec("
    SELECT Status_Code, COUNT(*) as count 
    FROM " . TBL_ATTENDANCE_LOG . " 
    WHERE Date = ?
    GROUP BY Status_Code", [$today], 'all');

$status_data = [];
foreach ($status_distribution as $item) {
    $status_data[$item['Status_Code']] = $item['count'];
}

// ============================================
// آخر الأنشطة
// ============================================
$recent_activities = dbExec("
    SELECT al.*, u.Full_Name as User_Name, u.Primary_Role
    FROM " . TBL_ACTIVITY_LOG . " al
    JOIN " . TBL_USERS . " u ON al.User_ID = u.User_ID
    ORDER BY al.Created_At DESC
    LIMIT 10", [], 'all');

// ============================================
// آخر الإحالات
// ============================================
$recent_referrals = dbExec("
    SELECT r.*, s.Student_Name, u.Full_Name as Teacher_Name
    FROM " . TBL_REFERRALS . " r
    JOIN " . TBL_STUDENTS . " s ON r.Student_ID = s.Student_ID
    JOIN " . TBL_USERS . " u ON r.From_Teacher = u.User_ID
    ORDER BY r.Created_At DESC
    LIMIT 10", [], 'all');

// ============================================
// الحصص غير المحضرة اليوم
// ============================================
$pending_lessons_list = dbExec("
    SELECT 
        sch.Schedule_ID,
        sch.Lesson_Number,
        sch.Start_Time,
        c.Class_Name,
        sub.Subject_Name,
        u.Full_Name as Teacher_Name
    FROM " . TBL_SCHEDULES . " sch
    JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON sch.Assignment_ID = ta.Assignment_ID
    JOIN " . TBL_CLASSES . " c ON ta.Class_ID = c.Class_ID
    JOIN " . TBL_SUBJECTS . " sub ON ta.Subject_ID = sub.Subject_ID
    JOIN " . TBL_USERS . " u ON ta.Teacher_ID = u.User_ID
    WHERE sch.Day_of_Week = DAYNAME(?)
    AND NOT EXISTS (
        SELECT 1 FROM " . TBL_ATTENDANCE_LOG . " al 
        WHERE al.Schedule_ID = sch.Schedule_ID AND al.Date = ?
    )
    ORDER BY sch.Lesson_Number", [$today, $today], 'all');

// ============================================
// أفضل 5 طلاب هذا الشهر
// ============================================
$top_students = dbExec("
    SELECT 
        s.Student_ID,
        s.Student_Name,
        c.Class_Name,
        AVG(CASE 
            WHEN al.Status_Code = 'ج' THEN 1.5
            WHEN al.Status_Code = 'ح' THEN 1.0
            WHEN al.Status_Code = 'م' THEN 1.0
            WHEN al.Status_Code = 'ذ' THEN 1.0
            WHEN al.Status_Code = 'ت' THEN 0.5
            WHEN al.Status_Code = 'ن' THEN 0.5
            WHEN al.Status_Code = 'ش' THEN 0.5
            WHEN al.Status_Code = 'غ' THEN 0.0
            WHEN al.Status_Code = 'هـ' THEN -0.5
            ELSE 0 END) as avg_score,
        COUNT(*) as days_count
    FROM " . TBL_ATTENDANCE_LOG . " al
    JOIN " . TBL_STUDENTS . " s ON al.Student_ID = s.Student_ID
    JOIN " . TBL_CLASSES . " c ON s.Class_ID = c.Class_ID
    WHERE al.Date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    GROUP BY s.Student_ID
    ORDER BY avg_score DESC
    LIMIT 5", [], 'all');

// تضمين الهيدر
include '../includes/header.php';
?>

<!-- إحصائيات سريعة - الصف الأول -->
<div class="stats-grid">
    <div class="stat-card">
        <i class="fas fa-user-graduate" style="font-size: 2.5em; color: var(--accent); margin-bottom: 10px;"></i>
        <h3><?php echo number_format($total_students) ?></h3>
        <p>إجمالي الطلاب النشطين</p>
        <?php if ($inactive_students > 0): ?>
            <small style="color: #dc3545;">+ <?php echo $inactive_students ?> غير نشط</small>
        <?php endif; ?>
    </div>
    
    <div class="stat-card">
        <i class="fas fa-chalkboard-teacher" style="font-size: 2.5em; color: var(--info); margin-bottom: 10px;"></i>
        <h3><?php echo number_format($total_teachers) ?></h3>
        <p>إجمالي الموظفين</p>
    </div>
    
    <div class="stat-card">
        <i class="fas fa-door-open" style="font-size: 2.5em; color: var(--warning); margin-bottom: 10px;"></i>
        <h3><?php echo number_format($total_classes) ?></h3>
        <p>عدد الفصول</p>
    </div>
    
    <div class="stat-card">
        <i class="fas fa-book" style="font-size: 2.5em; color: var(--success); margin-bottom: 10px;"></i>
        <h3><?php echo number_format($total_subjects) ?></h3>
        <p>عدد المواد</p>
    </div>
</div>

<!-- إحصائيات اليوم -->
<div class="stats-grid">
    <div class="stat-card">
        <i class="fas fa-calendar-check" style="font-size: 2.5em; color: var(--success); margin-bottom: 10px;"></i>
        <h3><?php echo $today_attendance ?> / <?php echo $total_lessons_today ?></h3>
        <p>حصص تم تحضيرها اليوم</p>
        <?php if ($pending_lessons > 0): ?>
            <small style="color: #dc3545;">متبقي <?php echo $pending_lessons ?> حصص</small>
        <?php endif; ?>
    </div>
    
    <div class="stat-card">
        <i class="fas fa-user-check" style="font-size: 2.5em; color: var(--success); margin-bottom: 10px;"></i>
        <h3><?php echo number_format($present_today) ?></h3>
        <p>طلاب حاضرين اليوم</p>
    </div>
    
    <div class="stat-card">
        <i class="fas fa-user-times" style="font-size: 2.5em; color: var(--danger); margin-bottom: 10px;"></i>
        <h3><?php echo number_format($absent_today) ?></h3>
        <p>طلاب غائبين اليوم</p>
    </div>
    
    <div class="stat-card">
        <i class="fas fa-exclamation-triangle" style="font-size: 2.5em; color: var(--warning); margin-bottom: 10px;"></i>
        <h3><?php echo $new_referrals ?></h3>
        <p>إحالات جديدة</p>
        <?php if ($processing_referrals > 0): ?>
            <small>+ <?php echo $processing_referrals ?> قيد المعالجة</small>
        <?php endif; ?>
    </div>
</div>

<!-- صف المخططات -->
<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 30px;">
    <!-- توزيع حالات اليوم -->
    <div class="card">
        <h2>
            <i class="fas fa-chart-pie"></i>
            توزيع حالات الطلاب اليوم
        </h2>
        <div style="display: flex; flex-wrap: wrap; gap: 15px; justify-content: center;">
            <?php
            $status_colors = [
                'ج' => '#cce5ff',
                'ح' => '#d4edda',
                'م' => '#d1ecf1',
                'ذ' => '#d1ecf1',
                'ت' => '#fff3cd',
                'ن' => '#e2e3e5',
                'ش' => '#f8d7da',
                'غ' => '#f8d7da',
                'هـ' => '#dc3545'
            ];
            $status_texts = [
                'ج' => 'إيجابي',
                'ح' => 'حاضر',
                'م' => 'مستأذن',
                'ذ' => 'غائب بعذر',
                'ت' => 'متأخر',
                'ن' => 'نائم',
                'ش' => 'مشاغب',
                'غ' => 'غائب',
                'هـ' => 'هارب'
            ];
            
            foreach ($status_data as $code => $count):
                $color = $status_colors[$code] ?? '#f8f9fa';
                $text = $status_texts[$code] ?? $code;
            ?>
                <div style="text-align: center; min-width: 80px;">
                    <div style="background: <?php echo $color ?>; width: 60px; height: 60px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 5px; font-weight: bold; font-size: 1.2em; color: #1e3c72;">
                        <?php echo getStatusIcon($code) ?>
                    </div>
                    <div style="font-weight: bold;"><?php echo $count ?></div>
                    <div style="font-size: 0.8em; color: #666;"><?php echo $text ?></div>
                </div>
            <?php endforeach; ?>
            
            <?php if (empty($status_data)): ?>
                <p style="color: #666; text-align: center; width: 100%;">لا توجد حالات مسجلة اليوم</p>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- الحصص غير المحضرة -->
    <div class="card">
        <h2>
            <i class="fas fa-clock"></i>
            الحصص غير المحضرة اليوم (<?php echo count($pending_lessons_list) ?>)
        </h2>
        <?php if (empty($pending_lessons_list)): ?>
            <p style="color: #28a745; text-align: center; padding: 20px;">
                <i class="fas fa-check-circle" style="font-size: 3em; margin-bottom: 10px;"></i><br>
                تم تحضير جميع الحصص 🎉
            </p>
        <?php else: ?>
            <ul style="list-style: none;">
                <?php foreach ($pending_lessons_list as $lesson): ?>
                    <li style="padding: 10px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center;">
                        <div>
                            <strong>الحصة <?php echo $lesson['Lesson_Number'] ?></strong>
                            <span style="color: #666; font-size: 0.9em; display: block;">
                                <?php echo $lesson['Class_Name'] ?> - <?php echo $lesson['Subject_Name'] ?>
                            </span>
                            <span style="color: #999; font-size: 0.8em;">
                                <i class="fas fa-clock"></i> <?php echo $lesson['Start_Time'] ?>
                            </span>
                        </div>
                        <div>
                            <span style="color: var(--primary);"><?php echo $lesson['Teacher_Name'] ?></span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>

<!-- صف الجداول -->
<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 30px;">
    <!-- آخر الإحالات -->
    <div class="card">
        <h2>
            <i class="fas fa-exclamation-circle"></i>
            آخر الإحالات
            <?php if ($new_referrals > 0): ?>
                <span class="badge badge-danger" style="margin-right: 10px;"><?php echo $new_referrals ?> جديد</span>
            <?php endif; ?>
        </h2>
        
        <?php if (empty($recent_referrals)): ?>
            <p style="color: #666; text-align: center; padding: 20px;">لا توجد إحالات</p>
        <?php else: ?>
            <table style="width: 100%;">
                <thead>
                    <tr>
                        <th>الطالب</th>
                        <th>المعلم</th>
                        <th>السبب</th>
                        <th>الحالة</th>
                        <th>التاريخ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_referrals as $ref): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($ref['Student_Name']) ?></td>
                            <td><?php echo htmlspecialchars($ref['Teacher_Name']) ?></td>
                            <td>
                                <?php echo getStatusIcon($ref['Reason_Code']) ?> 
                                <?php echo getStatusName($ref['Reason_Code']) ?>
                            </td>
                            <td>
                                <?php if ($ref['Status'] == 'new'): ?>
                                    <span class="badge badge-danger">جديد</span>
                                <?php elseif ($ref['Status'] == 'processing'): ?>
                                    <span class="badge badge-warning">قيد المعالجة</span>
                                <?php elseif ($ref['Status'] == 'completed'): ?>
                                    <span class="badge badge-success">مكتمل</span>
                                <?php else: ?>
                                    <span class="badge badge-secondary">مغلق</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo date('Y-m-d', strtotime($ref['Created_At'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php if (count($recent_referrals) >= 10): ?>
                <div style="text-align: left; margin-top: 15px;">
                    <a href="referrals.php" class="btn btn-primary btn-sm">عرض الكل <i class="fas fa-arrow-left"></i></a>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    
    <!-- أفضل 5 طلاب هذا الشهر -->
    <div class="card">
        <h2>
            <i class="fas fa-trophy"></i>
            أفضل الطلاب هذا الشهر
        </h2>
        
        <?php if (empty($top_students)): ?>
            <p style="color: #666; text-align: center; padding: 20px;">لا توجد بيانات كافية</p>
        <?php else: ?>
            <ol style="list-style: none; padding: 0;">
                <?php foreach ($top_students as $index => $student): ?>
                    <li style="padding: 12px; border-bottom: 1px solid var(--border); display: flex; align-items: center; gap: 15px;">
                        <div style="width: 40px; height: 40px; background: <?php 
                            echo $index == 0 ? 'gold' : ($index == 1 ? 'silver' : ($index == 2 ? '#cd7f32' : '#f0f0f0')); 
                        ?>; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: bold; color: <?php echo $index < 3 ? '#1e3c72' : '#666'; ?>;">
                            <?php echo $index + 1 ?>
                        </div>
                        <div style="flex: 1;">
                            <strong><?php echo htmlspecialchars($student['Student_Name']) ?></strong>
                            <span style="color: #666; font-size: 0.9em; display: block;">
                                <?php echo $student['Class_Name'] ?>
                            </span>
                        </div>
                        <div style="text-align: center;">
                            <span style="font-size: 1.3em; font-weight: bold; color: var(--primary);">
                                <?php echo number_format($student['avg_score'] * 10, 1) ?>
                            </span>
                            <span style="color: #666; font-size: 0.8em; display: block;">من 10</span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </div>
</div>

<!-- آخر الأنشطة -->
<div class="card">
    <h2>
        <i class="fas fa-history"></i>
        آخر الأنشطة في النظام
    </h2>
    
    <?php if (empty($recent_activities)): ?>
        <p style="color: #666; text-align: center; padding: 20px;">لا توجد أنشطة</p>
    <?php else: ?>
        <div style="max-height: 300px; overflow-y: auto;">
            <table style="width: 100%;">
                <thead>
                    <tr>
                        <th>المستخدم</th>
                        <th>الدور</th>
                        <th>النشاط</th>
                        <th>التفاصيل</th>
                        <th>الوقت</th>
                        <th>IP</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_activities as $activity): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($activity['User_Name'] ?? '') ?></td>
                            <td>
                                <?php 
                                $role_names = [
                                    'admin' => 'مدير',
                                    'vice_principal' => 'وكيل',
                                    'teacher' => 'معلم',
                                    'counselor' => 'مرشد',
                                    'parent' => 'ولي أمر',
                                    'maintenance' => 'مشرف صيانة'
                                ];
                                echo $role_names[$activity['Primary_Role']] ?? $activity['Primary_Role'];
                                ?>
                            </td>
                            <td><?php echo htmlspecialchars($activity['Action'] ?? '') ?></td>
                            <td><?php echo htmlspecialchars($activity['Details'] ?? '') ?></td>
                            <td><?php echo date('Y-m-d H:i', strtotime($activity['Created_At'])) ?></td>
                            <td><?php echo $activity['IP_Address'] ?? '-' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- روابط سريعة -->
<div style="display: flex; gap: 15px; margin-top: 30px; flex-wrap: wrap; justify-content: center;">
    <a href="teachers.php" class="btn btn-primary">
        <i class="fas fa-chalkboard-teacher"></i> إدارة المعلمين
    </a>
    <a href="classes.php" class="btn btn-primary">
        <i class="fas fa-door-open"></i> إدارة الفصول
    </a>
    <a href="students.php" class="btn btn-primary">
        <i class="fas fa-user-graduate"></i> إدارة الطلاب
    </a>
    <a href="subjects.php" class="btn btn-primary">
        <i class="fas fa-book"></i> إدارة المواد
    </a>
    <a href="substitution.php" class="btn btn-primary">
        <i class="fas fa-exchange-alt"></i> حصص الانتظار
    </a>
    <a href="reports.php" class="btn btn-success">
        <i class="fas fa-chart-bar"></i> التقارير
    </a>
</div>

<?php
// تضمين الفوتر
include '../includes/footer.php';
?>