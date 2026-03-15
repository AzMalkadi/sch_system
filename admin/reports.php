<?php
/**
 * التقارير والإحصائيات - Reports & Statistics
 * الإصدار: 7.3 (نسخة كاملة مع جميع التقارير)
 * التاريخ: 10 مارس 2026
 */

// =============================================================================
// Header - التحقق وجلب البيانات
// =============================================================================

define('ACCESS_ALLOWED', true);
require_once '../config.php';
require_once '../conn.php';
require_once '../functions.php';
require_once '../auth.php';

checkAdminOrVice();

// ===== عناوين الصفحة =====
$page_title = 'التقارير';
$section_title = 'التقارير';

// تحديد نوع التقرير
$report_type = isset($_GET['type']) ? $_GET['type'] : 'daily';
$report_titles = [
    'daily' => 'تقرير يومي',
    'class' => 'تقرير فصل',
    'teacher' => 'تقرير معلم',
    'subject' => 'تقرير مادة',
    'overall' => 'تقرير شامل'
];
$section_title .= ' - ' . ($report_titles[$report_type] ?? '');


// =============================================================================
// معالجة الفلاتر
// =============================================================================

$report_type = isset($_GET['type']) ? $_GET['type'] : 'daily';
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
$class_id = isset($_GET['class_id']) ? $_GET['class_id'] : '';
$teacher_id = isset($_GET['teacher_id']) ? (int)$_GET['teacher_id'] : 0;
$student_id = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
$subject_id = isset($_GET['subject_id']) ? (int)$_GET['subject_id'] : 0;

// =============================================================================
// جلب البيانات للقوائم
// =============================================================================

$classes = allClasses();
$teachers = allStaff();
$teachers_list = array_filter($teachers, fn($t) => $t['Primary_Role'] == 'teacher' || $t['Secondary_Role'] == 'teacher');
$subjects = allSubjects();

// =============================================================================
// جلب بيانات التقرير حسب النوع
// =============================================================================

$report_title = '';
$report_data = [];
$chart_data = [];

switch ($report_type) {
    // ==========================================
    // تقرير يومي
    // ==========================================
    case 'daily':
        $report_title = 'تقرير يومي';
        $date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');
        
        $report_data = dbAll("
            SELECT 
                s.Schedule_ID,
                s.Lesson_Number,
                s.Start_Time,
                c.Class_ID,
                c.Class_Name,
                sub.Subject_Name,
                u.Full_Name as Teacher_Name,
                COUNT(al.Student_ID) as total_students,
                SUM(CASE WHEN al.Status_Code IN ('ح','ج','م','ذ') THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN al.Status_Code = 'غ' THEN 1 ELSE 0 END) as absent,
                SUM(CASE WHEN al.Status_Code IN ('ش','هـ') THEN 1 ELSE 0 END) as misbehave,
                SUM(CASE WHEN al.Status_Code = 'ج' THEN 1 ELSE 0 END) as positive
            FROM " . TBL_SCHEDULES . " s
            JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON s.Assignment_ID = ta.Assignment_ID
            JOIN " . TBL_CLASSES . " c ON ta.Class_ID = c.Class_ID
            JOIN " . TBL_SUBJECTS . " sub ON ta.Subject_ID = sub.Subject_ID
            JOIN " . TBL_USERS . " u ON ta.Teacher_ID = u.User_ID
            LEFT JOIN " . TBL_ATTENDANCE_LOG . " al ON s.Schedule_ID = al.Schedule_ID AND al.Date = ?
            WHERE s.Day_of_Week = DAYNAME(?)
            GROUP BY s.Schedule_ID
            ORDER BY s.Lesson_Number
        ", [$date, $date]);
        
        // إحصائيات سريعة لليوم
        $today_stats = [
            'total_lessons' => count($report_data),
            'total_students' => array_sum(array_column($report_data, 'total_students')),
            'total_present' => array_sum(array_column($report_data, 'present')),
            'total_absent' => array_sum(array_column($report_data, 'absent')),
            'total_misbehave' => array_sum(array_column($report_data, 'misbehave')),
            'total_positive' => array_sum(array_column($report_data, 'positive'))
        ];
        break;
    
    // ==========================================
    // تقرير فصل
    // ==========================================
    case 'class':
        $report_title = 'تقرير فصل';
        
        if ($class_id) {
            $class = classById($class_id);
            $report_title .= ' - ' . ($class['Class_Name'] ?? $class_id);
            
            $report_data = dbAll("
                SELECT 
                    s.Student_ID,
                    s.Student_Name,
                    COUNT(al.Log_ID) as total_days,
                    SUM(CASE WHEN al.Status_Code IN ('ح','ج','م','ذ') THEN 1 ELSE 0 END) as present,
                    SUM(CASE WHEN al.Status_Code = 'غ' THEN 1 ELSE 0 END) as absent,
                    SUM(CASE WHEN al.Status_Code = 'ش' THEN 1 ELSE 0 END) as misbehave,
                    SUM(CASE WHEN al.Status_Code = 'ج' THEN 1 ELSE 0 END) as positive,
                    ROUND(AVG(CASE 
                        WHEN al.Status_Code = 'ج' THEN 1.5
                        WHEN al.Status_Code = 'ح' THEN 1.0
                        WHEN al.Status_Code = 'م' THEN 1.0
                        WHEN al.Status_Code = 'ذ' THEN 1.0
                        WHEN al.Status_Code = 'ت' THEN 0.5
                        WHEN al.Status_Code = 'ن' THEN 0.5
                        WHEN al.Status_Code = 'ش' THEN 0.5
                        WHEN al.Status_Code = 'غ' THEN 0.0
                        WHEN al.Status_Code = 'هـ' THEN -0.5
                        ELSE 0 END), 2) as avg_score
                FROM " . TBL_STUDENTS . " s
                LEFT JOIN " . TBL_ATTENDANCE_LOG . " al ON s.Student_ID = al.Student_ID 
                    AND al.Date BETWEEN ? AND ?
                WHERE s.Class_ID = ? AND s.is_active = 1
                GROUP BY s.Student_ID
                ORDER BY avg_score DESC
            ", [$start_date, $end_date, $class_id]);
            
            // بيانات للرسم البياني
            $chart_data = [
                'labels' => array_column($report_data, 'Student_Name'),
                'present' => array_column($report_data, 'present'),
                'absent' => array_column($report_data, 'absent'),
                'scores' => array_column($report_data, 'avg_score')
            ];
        }
        break;
    
    // ==========================================
    // تقرير معلم
    // ==========================================
    case 'teacher':
        $report_title = 'تقرير معلم';
        
        if ($teacher_id) {
            $teacher = userById($teacher_id);
            $report_title .= ' - ' . ($teacher['Full_Name'] ?? '');
            
            $report_data = dbAll("
                SELECT 
                    al.Date,
                    s.Lesson_Number,
                    c.Class_Name,
                    sub.Subject_Name,
                    COUNT(al.Student_ID) as total,
                    SUM(CASE WHEN al.Status_Code = 'ش' THEN 1 ELSE 0 END) as misbehave,
                    SUM(CASE WHEN al.Status_Code = 'ج' THEN 1 ELSE 0 END) as positive,
                    SUM(CASE WHEN al.Status_Code = 'غ' THEN 1 ELSE 0 END) as absent
                FROM " . TBL_ATTENDANCE_LOG . " al
                JOIN " . TBL_SCHEDULES . " s ON al.Schedule_ID = s.Schedule_ID
                JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON s.Assignment_ID = ta.Assignment_ID
                JOIN " . TBL_CLASSES . " c ON ta.Class_ID = c.Class_ID
                JOIN " . TBL_SUBJECTS . " sub ON ta.Subject_ID = sub.Subject_ID
                WHERE al.Teacher_ID = ? AND al.Date BETWEEN ? AND ?
                GROUP BY al.Date, s.Schedule_ID
                ORDER BY al.Date DESC
            ", [$teacher_id, $start_date, $end_date]);
            
            // إحصائيات المعلم
            $teacher_stats = [
                'total_lessons' => count($report_data),
                'total_students' => array_sum(array_column($report_data, 'total')),
                'total_misbehave' => array_sum(array_column($report_data, 'misbehave')),
                'total_positive' => array_sum(array_column($report_data, 'positive')),
                'avg_misbehave' => count($report_data) > 0 ? round(array_sum(array_column($report_data, 'misbehave')) / count($report_data), 1) : 0
            ];
        }
        break;
    
    // ==========================================
    // تقرير مادة
    // ==========================================
    case 'subject':
        $report_title = 'تقرير مادة';
        
        if ($subject_id) {
            $subject = subjectById($subject_id);
            $report_title .= ' - ' . ($subject['Subject_Name'] ?? '');
            
            $report_data = dbAll("
                SELECT 
                    c.Class_ID,
                    c.Class_Name,
                    COUNT(DISTINCT al.Student_ID) as students_count,
                    COUNT(al.Log_ID) as total_records,
                    SUM(CASE WHEN al.Status_Code = 'ش' THEN 1 ELSE 0 END) as misbehave,
                    SUM(CASE WHEN al.Status_Code = 'ج' THEN 1 ELSE 0 END) as positive,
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
                        ELSE 0 END) as avg_score
                FROM " . TBL_ATTENDANCE_LOG . " al
                JOIN " . TBL_SCHEDULES . " s ON al.Schedule_ID = s.Schedule_ID
                JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON s.Assignment_ID = ta.Assignment_ID
                JOIN " . TBL_CLASSES . " c ON ta.Class_ID = c.Class_ID
                WHERE ta.Subject_ID = ? AND al.Date BETWEEN ? AND ?
                GROUP BY c.Class_ID
                ORDER BY avg_score DESC
            ", [$subject_id, $start_date, $end_date]);
        }
        break;
    
    // ==========================================
    // تقرير شامل
    // ==========================================
    case 'overall':
        $report_title = 'تقرير شامل';
        
        // إحصائيات عامة
        $overall_stats = [
            'total_students' => dbVal("SELECT COUNT(*) FROM " . TBL_STUDENTS . " WHERE is_active = 1"),
            'total_teachers' => dbVal("SELECT COUNT(*) FROM " . TBL_USERS . " WHERE Primary_Role = 'teacher'"),
            'total_classes' => dbVal("SELECT COUNT(*) FROM " . TBL_CLASSES . " WHERE is_active = 1"),
            'total_lessons' => dbVal("SELECT COUNT(*) FROM " . TBL_SCHEDULES . " s 
                                     JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON s.Assignment_ID = ta.Assignment_ID
                                     WHERE ta.is_active = 1"),
            'total_attendance' => dbVal("SELECT COUNT(*) FROM " . TBL_ATTENDANCE_LOG . " WHERE Date BETWEEN ? AND ?", [$start_date, $end_date]),
            'total_referrals' => dbVal("SELECT COUNT(*) FROM " . TBL_REFERRALS . " WHERE Created_At BETWEEN ? AND ?", 
                                      [$start_date . ' 00:00:00', $end_date . ' 23:59:59'])
        ];
        
        // توزيع الحالات
        $status_distribution = dbAll("
            SELECT Status_Code, COUNT(*) as count
            FROM " . TBL_ATTENDANCE_LOG . "
            WHERE Date BETWEEN ? AND ?
            GROUP BY Status_Code
            ORDER BY count DESC
        ", [$start_date, $end_date]);
        
        // أفضل 10 طلاب
        $top_students = topStudents(10, $start_date, $end_date);
        
        // أكثر المعلمين إحالات
        $top_teachers = dbAll("
            SELECT u.Full_Name, COUNT(r.Referral_ID) as referral_count
            FROM " . TBL_REFERRALS . " r
            JOIN " . TBL_USERS . " u ON r.From_Teacher = u.User_ID
            WHERE r.Created_At BETWEEN ? AND ?
            GROUP BY r.From_Teacher
            ORDER BY referral_count DESC
            LIMIT 5
        ", [$start_date . ' 00:00:00', $end_date . ' 23:59:59']);
        
        break;
}

// =============================================================================
// تصدير التقرير
// =============================================================================
if (isset($_GET['export']) && $_GET['export'] == 'csv') {
    $filename = $report_type . '_report_' . date('Y-m-d') . '.csv';
    $headers = [];
    $data = [];
    
    switch ($report_type) {
        case 'daily':
            $headers = ['الحصة', 'الفصل', 'المادة', 'المعلم', 'إجمالي', 'حضور', 'غياب', 'مشاغب', 'إيجابي', 'نسبة الحضور'];
            foreach ($report_data as $row) {
                $percentage = $row['total_students'] > 0 ? round(($row['present'] / $row['total_students']) * 100, 1) : 0;
                $data[] = [
                    $row['Lesson_Number'],
                    $row['Class_Name'],
                    $row['Subject_Name'],
                    $row['Teacher_Name'],
                    $row['total_students'],
                    $row['present'],
                    $row['absent'],
                    $row['misbehave'],
                    $row['positive'],
                    $percentage . '%'
                ];
            }
            break;
            
        case 'class':
            $headers = ['الطالب', 'أيام', 'حضور', 'غياب', 'مشاغب', 'إيجابي', 'المتوسط'];
            foreach ($report_data as $row) {
                $data[] = [
                    $row['Student_Name'],
                    $row['total_days'],
                    $row['present'],
                    $row['absent'],
                    $row['misbehave'],
                    $row['positive'],
                    $row['avg_score'] * 10
                ];
            }
            break;
    }
    
    if (!empty($headers) && !empty($data)) {
        exportCSV($data, $headers, $filename);
    }
}

// =============================================================================
// UI - العرض
// =============================================================================

include '../includes/header.php';
?>

<style>
.reports-header {
    background: white;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 25px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}

.report-tabs {
    display: flex;
    gap: 10px;
    margin-bottom: 25px;
    flex-wrap: wrap;
}

.report-tab {
    padding: 12px 25px;
    border-radius: 8px;
    text-decoration: none;
    color: var(--dark);
    font-weight: 600;
    background: #f8f9fa;
    transition: all 0.3s;
}

.report-tab:hover {
    background: var(--primary);
    color: white;
}

.report-tab.active {
    background: var(--primary);
    color: white;
}

.filter-card {
    background: white;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 25px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
}

.filter-form {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 15px;
    align-items: end;
}

.filter-group {
    display: flex;
    flex-direction: column;
}

.filter-group label {
    margin-bottom: 5px;
    color: var(--primary);
    font-weight: 600;
    font-size: 0.9em;
}

.filter-group select, .filter-group input {
    padding: 10px;
    border: 2px solid var(--border);
    border-radius: 8px;
}

.stats-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.stat-mini-card {
    background: white;
    padding: 20px;
    border-radius: 10px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    text-align: center;
    border-bottom: 4px solid var(--accent);
}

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

.report-table {
    width: 100%;
    border-collapse: collapse;
    background: white;
    border-radius: 10px;
    overflow: hidden;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}

.report-table th {
    background: var(--primary);
    color: white;
    padding: 12px;
    font-weight: 600;
}

.report-table td {
    padding: 12px;
    border-bottom: 1px solid var(--border);
}

.report-table tr:hover {
    background: var(--light);
}

.chart-container {
    background: white;
    border-radius: 10px;
    padding: 20px;
    margin-top: 20px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}

.chart-bar {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 5px 0;
}

.bar-label {
    min-width: 150px;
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

.summary-box {
    background: #f8f9fa;
    border-radius: 8px;
    padding: 15px;
    margin-bottom: 20px;
    border-right: 4px solid var(--info);
}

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

.empty-state {
    text-align: center;
    padding: 50px;
    color: #999;
    background: white;
    border-radius: 10px;
}

.empty-state i {
    font-size: 4em;
    margin-bottom: 20px;
}

@media print {
    .navbar, .report-tabs, .filter-card, .print-btn, .action-bar {
        display: none !important;
    }
    body { padding-top: 0; }
}
</style>

<div class="container">
    <!-- ===== تبويبات التقارير ===== -->
    <div class="report-tabs">
        <a href="?type=daily" class="report-tab <?= $report_type == 'daily' ? 'active' : '' ?>">
            <i class="fas fa-calendar-day"></i> يومي
        </a>
        <a href="?type=class" class="report-tab <?= $report_type == 'class' ? 'active' : '' ?>">
            <i class="fas fa-door-open"></i> فصل
        </a>
        <a href="?type=teacher" class="report-tab <?= $report_type == 'teacher' ? 'active' : '' ?>">
            <i class="fas fa-chalkboard-teacher"></i> معلم
        </a>
        <a href="?type=subject" class="report-tab <?= $report_type == 'subject' ? 'active' : '' ?>">
            <i class="fas fa-book"></i> مادة
        </a>
        <a href="?type=overall" class="report-tab <?= $report_type == 'overall' ? 'active' : '' ?>">
            <i class="fas fa-chart-pie"></i> شامل
        </a>
    </div>

    <!-- ===== فلتر حسب نوع التقرير ===== -->
    <div class="filter-card">
        <form method="GET" class="filter-form">
            <input type="hidden" name="type" value="<?= $report_type ?>">
            
            <?php if ($report_type == 'daily'): ?>
                <div class="filter-group">
                    <label>التاريخ</label>
                    <input type="date" name="date" value="<?= $_GET['date'] ?? date('Y-m-d') ?>">
                </div>
            <?php endif; ?>
            
            <?php if (in_array($report_type, ['class', 'teacher', 'subject', 'overall'])): ?>
                <div class="filter-group">
                    <label>من تاريخ</label>
                    <input type="date" name="start_date" value="<?= $start_date ?>">
                </div>
                <div class="filter-group">
                    <label>إلى تاريخ</label>
                    <input type="date" name="end_date" value="<?= $end_date ?>">
                </div>
            <?php endif; ?>
            
            <?php if ($report_type == 'class'): ?>
                <div class="filter-group">
                    <label>الفصل</label>
                    <select name="class_id">
                        <option value="">-- اختر الفصل --</option>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?= htmlspecialchars($c['Class_ID']) ?>" <?= $class_id == $c['Class_ID'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($c['Class_Name'] ?? $c['Class_ID']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            
            <?php if ($report_type == 'teacher'): ?>
                <div class="filter-group">
                    <label>المعلم</label>
                    <select name="teacher_id">
                        <option value="0">-- اختر المعلم --</option>
                        <?php foreach ($teachers_list as $t): ?>
                            <option value="<?= $t['User_ID'] ?>" <?= $teacher_id == $t['User_ID'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($t['Full_Name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            
            <?php if ($report_type == 'subject'): ?>
                <div class="filter-group">
                    <label>المادة</label>
                    <select name="subject_id">
                        <option value="0">-- اختر المادة --</option>
                        <?php foreach ($subjects as $s): ?>
                            <option value="<?= $s['Subject_ID'] ?>" <?= $subject_id == $s['Subject_ID'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($s['Subject_Name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            
            <div class="filter-group">
                <button type="submit" class="btn btn-primary">عرض التقرير</button>
            </div>
            
            <?php if (!empty($report_data) || ($report_type == 'overall' && isset($overall_stats))): ?>
                <div class="filter-group">
                    <a href="?export=csv&type=<?= $report_type ?>&<?= http_build_query($_GET) ?>" class="btn btn-success">
                        <i class="fas fa-download"></i> تصدير CSV
                    </a>
                </div>
                <div class="filter-group">
                    <a href="#" onclick="window.print()" class="print-btn">
                        <i class="fas fa-print"></i> طباعة
                    </a>
                </div>
            <?php endif; ?>
        </form>
    </div>

    <!-- ===== محتوى التقرير ===== -->
    <div class="reports-header">
        <h2>
            <i class="fas fa-chart-bar"></i> 
            <?= $report_title ?>
            <?php if (in_array($report_type, ['daily', 'class', 'teacher', 'subject'])): ?>
                <small style="font-size: 0.6em; color: #666;">
                    (<?= fDateAr($start_date) ?> - <?= fDateAr($end_date) ?>)
                </small>
            <?php endif; ?>
        </h2>
    </div>

    <?php if ($report_type == 'daily' && !empty($report_data)): ?>
        <!-- ===== إحصائيات اليوم ===== -->
        <div class="stats-cards">
            <div class="stat-mini-card">
                <div class="stat-number"><?= $today_stats['total_lessons'] ?></div>
                <div class="stat-label">إجمالي الحصص</div>
            </div>
            <div class="stat-mini-card">
                <div class="stat-number"><?= $today_stats['total_students'] ?></div>
                <div class="stat-label">إجمالي الطلاب</div>
            </div>
            <div class="stat-mini-card">
                <div class="stat-number"><?= $today_stats['total_present'] ?></div>
                <div class="stat-label">حضور</div>
            </div>
            <div class="stat-mini-card">
                <div class="stat-number"><?= $today_stats['total_absent'] ?></div>
                <div class="stat-label">غياب</div>
            </div>
        </div>

        <!-- ===== جدول الحصص ===== -->
        <table class="report-table">
            <thead>
                <tr>
                    <th>الحصة</th>
                    <th>الفصل</th>
                    <th>المادة</th>
                    <th>المعلم</th>
                    <th>إجمالي</th>
                    <th>حضور</th>
                    <th>غياب</th>
                    <th>مشاغب</th>
                    <th>إيجابي</th>
                    <th>نسبة الحضور</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($report_data as $row): 
                    $percentage = $row['total_students'] > 0 ? round(($row['present'] / $row['total_students']) * 100, 1) : 0;
                ?>
                    <tr>
                        <td><strong>ح<?= $row['Lesson_Number'] ?></strong></td>
                        <td><?= htmlspecialchars($row['Class_Name']) ?></td>
                        <td><?= htmlspecialchars($row['Subject_Name']) ?></td>
                        <td><?= htmlspecialchars($row['Teacher_Name']) ?></td>
                        <td><?= $row['total_students'] ?></td>
                        <td><?= $row['present'] ?></td>
                        <td><?= $row['absent'] ?></td>
                        <td><?= $row['misbehave'] ?></td>
                        <td><?= $row['positive'] ?></td>
                        <td>
                            <span class="badge badge-<?= $percentage >= 90 ? 'success' : ($percentage >= 70 ? 'warning' : 'danger') ?>">
                                <?= $percentage ?>%
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

    <?php elseif ($report_type == 'class' && !empty($report_data)): ?>
        <!-- ===== إحصائيات الفصل ===== -->
        <div class="stats-cards">
            <div class="stat-mini-card">
                <div class="stat-number"><?= count($report_data) ?></div>
                <div class="stat-label">عدد الطلاب</div>
            </div>
            <div class="stat-mini-card">
                <div class="stat-number"><?= round(array_sum(array_column($report_data, 'avg_score')) / count($report_data) * 10, 1) ?></div>
                <div class="stat-label">متوسط الفصل</div>
            </div>
        </div>

        <!-- ===== جدول الطلاب ===== -->
        <table class="report-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>الطالب</th>
                    <th>أيام</th>
                    <th>حضور</th>
                    <th>غياب</th>
                    <th>مشاغب</th>
                    <th>إيجابي</th>
                    <th>المتوسط</th>
                    <th>التقييم</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($report_data as $index => $row): 
                    $avg = round($row['avg_score'] * 10, 1);
                ?>
                    <tr>
                        <td><?= $index + 1 ?></td>
                        <td><strong><?= htmlspecialchars($row['Student_Name']) ?></strong></td>
                        <td><?= $row['total_days'] ?></td>
                        <td><?= $row['present'] ?></td>
                        <td><?= $row['absent'] ?></td>
                        <td><?= $row['misbehave'] ?></td>
                        <td><?= $row['positive'] ?></td>
                        <td><?= $avg ?></td>
                        <td>
                            <?php if ($avg >= 9): ?>
                                <span class="badge-success">ممتاز</span>
                            <?php elseif ($avg >= 7): ?>
                                <span class="badge-info">جيد جداً</span>
                            <?php elseif ($avg >= 5): ?>
                                <span class="badge-warning">مقبول</span>
                            <?php else: ?>
                                <span class="badge-danger">ضعيف</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <!-- ===== رسم بياني بسيط ===== -->
        <?php if (!empty($chart_data['labels'])): ?>
            <div class="chart-container">
                <h3>معدلات الطلاب</h3>
                <?php foreach (array_slice($chart_data['labels'], 0, 10) as $i => $name): ?>
                    <?php if (isset($chart_data['scores'][$i])): ?>
                        <div class="chart-bar">
                            <span class="bar-label"><?= htmlspecialchars($name) ?></span>
                            <div class="bar-value" style="width: <?= $chart_data['scores'][$i] * 10 * 5 ?>px; min-width: 30px;">
                                <?= round($chart_data['scores'][$i] * 10, 1) ?>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    <?php elseif ($report_type == 'teacher' && !empty($report_data)): ?>
        <!-- ===== إحصائيات المعلم ===== -->
        <div class="stats-cards">
            <div class="stat-mini-card">
                <div class="stat-number"><?= $teacher_stats['total_lessons'] ?></div>
                <div class="stat-label">عدد الحصص</div>
            </div>
            <div class="stat-mini-card">
                <div class="stat-number"><?= $teacher_stats['total_students'] ?></div>
                <div class="stat-label">إجمالي الطلاب</div>
            </div>
            <div class="stat-mini-card">
                <div class="stat-number"><?= $teacher_stats['total_misbehave'] ?></div>
                <div class="stat-label">مشاغب</div>
            </div>
            <div class="stat-mini-card">
                <div class="stat-number"><?= $teacher_stats['total_positive'] ?></div>
                <div class="stat-label">إيجابي</div>
            </div>
        </div>

        <!-- ===== جدول الحصص ===== -->
        <table class="report-table">
            <thead>
                <tr>
                    <th>التاريخ</th>
                    <th>الحصة</th>
                    <th>الفصل</th>
                    <th>المادة</th>
                    <th>إجمالي</th>
                    <th>مشاغب</th>
                    <th>إيجابي</th>
                    <th>غياب</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($report_data as $row): ?>
                    <tr>
                        <td><?= $row['Date'] ?></td>
                        <td><?= $row['Lesson_Number'] ?></td>
                        <td><?= htmlspecialchars($row['Class_Name']) ?></td>
                        <td><?= htmlspecialchars($row['Subject_Name']) ?></td>
                        <td><?= $row['total'] ?></td>
                        <td><?= $row['misbehave'] ?></td>
                        <td><?= $row['positive'] ?></td>
                        <td><?= $row['absent'] ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

    <?php elseif ($report_type == 'subject' && !empty($report_data)): ?>
        <!-- ===== جدول المواد ===== -->
        <table class="report-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>الفصل</th>
                    <th>عدد الطلاب</th>
                    <th>عدد السجلات</th>
                    <th>مشاغب</th>
                    <th>إيجابي</th>
                    <th>المتوسط</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($report_data as $index => $row): ?>
                    <tr>
                        <td><?= $index + 1 ?></td>
                        <td><strong><?= htmlspecialchars($row['Class_Name']) ?></strong></td>
                        <td><?= $row['students_count'] ?></td>
                        <td><?= $row['total_records'] ?></td>
                        <td><?= $row['misbehave'] ?></td>
                        <td><?= $row['positive'] ?></td>
                        <td><?= round($row['avg_score'] * 10, 1) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

    <?php elseif ($report_type == 'overall' && isset($overall_stats)): ?>
        <!-- ===== إحصائيات شاملة ===== -->
        <div class="stats-cards">
            <div class="stat-mini-card">
                <div class="stat-number"><?= $overall_stats['total_students'] ?></div>
                <div class="stat-label">إجمالي الطلاب</div>
            </div>
            <div class="stat-mini-card">
                <div class="stat-number"><?= $overall_stats['total_teachers'] ?></div>
                <div class="stat-label">إجمالي المعلمين</div>
            </div>
            <div class="stat-mini-card">
                <div class="stat-number"><?= $overall_stats['total_classes'] ?></div>
                <div class="stat-label">عدد الفصول</div>
            </div>
            <div class="stat-mini-card">
                <div class="stat-number"><?= $overall_stats['total_lessons'] ?></div>
                <div class="stat-label">إجمالي الحصص</div>
            </div>
        </div>

        <div class="stats-cards">
            <div class="stat-mini-card">
                <div class="stat-number"><?= $overall_stats['total_attendance'] ?></div>
                <div class="stat-label">سجلات التحضير</div>
            </div>
            <div class="stat-mini-card">
                <div class="stat-number"><?= $overall_stats['total_referrals'] ?></div>
                <div class="stat-label">إحالات</div>
            </div>
        </div>

        <!-- ===== توزيع الحالات ===== -->
        <?php if (!empty($status_distribution)): ?>
            <div class="chart-container">
                <h3>توزيع الحالات</h3>
                <?php 
                $total = array_sum(array_column($status_distribution, 'count'));
                foreach ($status_distribution as $s): 
                    $percentage = $total > 0 ? round(($s['count'] / $total) * 100, 1) : 0;
                ?>
                    <div class="chart-bar">
                        <span class="bar-label"><?= statusName($s['Status_Code']) ?> (<?= $s['count'] ?>)</span>
                        <div class="bar-value" style="width: <?= $percentage * 3 ?>px; background: <?= 
                            $s['Status_Code'] == 'ج' ? '#28a745' : 
                            ($s['Status_Code'] == 'غ' ? '#dc3545' : 
                            ($s['Status_Code'] == 'ش' ? '#ffc107' : '#00c9b7')) ?>;">
                            <?= $percentage ?>%
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- ===== أفضل الطلاب ===== -->
        <?php if (!empty($top_students)): ?>
            <div class="chart-container">
                <h3>أفضل 10 طلاب</h3>
                <?php foreach ($top_students as $s): ?>
                    <div class="chart-bar">
                        <span class="bar-label"><?= htmlspecialchars($s['Student_Name']) ?> (<?= $s['Class_Name'] ?>)</span>
                        <div class="bar-value" style="width: <?= $s['avg'] * 50 ?>px; min-width: 30px;">
                            <?= round($s['avg'] * 10, 1) ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- ===== أكثر المعلمين إحالات ===== -->
        <?php if (!empty($top_teachers)): ?>
            <div class="chart-container">
                <h3>أكثر المعلمين إحالات</h3>
                <?php foreach ($top_teachers as $t): ?>
                    <div class="chart-bar">
                        <span class="bar-label"><?= htmlspecialchars($t['Full_Name']) ?></span>
                        <div class="bar-value" style="width: <?= $t['referral_count'] * 20 ?>px; min-width: 30px;">
                            <?= $t['referral_count'] ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    <?php else: ?>
        <!-- ===== لا توجد بيانات ===== -->
        <div class="empty-state">
            <i class="fas fa-chart-bar"></i>
            <p>لا توجد بيانات للعرض. يرجى تحديد الفلاتر المناسبة.</p>
        </div>
    <?php endif; ?>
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