<?php
/**
 * طلاب المعلم - Teacher Students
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

checkTeacher();

// ===== عناوين الصفحة =====
$page_title = 'طلابي';
$section_title = 'الطلاب';


$current_user = currentUser();
$teacher_id = $_SESSION['user_id'];

// =============================================================================
// معالجة الفلاتر
// =============================================================================

$selected_class = isset($_GET['class']) ? $_GET['class'] : '';
$search_query = isset($_GET['search']) ? clean($_GET['search']) : '';

// =============================================================================
// جلب بيانات المعلم
// =============================================================================

// جلب فصول المعلم
$my_classes = dbAll("
    SELECT DISTINCT ta.Class_ID, c.Class_Name, c.Grade_Level
    FROM " . TBL_TEACHING_ASSIGNMENTS . " ta
    JOIN " . TBL_CLASSES . " c ON ta.Class_ID = c.Class_ID
    WHERE ta.Teacher_ID = ? AND ta.is_active = 1
    ORDER BY c.Class_ID
", [$teacher_id]);

// إذا لم يحدد فصل، اختر أول فصل
if (empty($selected_class) && !empty($my_classes)) {
    $selected_class = $my_classes[0]['Class_ID'];
}

// جلب طلاب الفصل المحدد
$students = [];
$class_info = null;
if ($selected_class) {
    $students = studentsByClass($selected_class);
    $class_info = classById($selected_class);
    
    // جلب إحصائيات إضافية لكل طالب
    foreach ($students as &$student) {
        $student['stats'] = getStudentStats($student['Student_ID']);
        
        // آخر 5 تحضيرات
        $student['recent'] = getStudentAttendanceRange($student['Student_ID'], date('Y-m-d', strtotime('-30 days')), date('Y-m-d'), 5);
        
        // هل لديه إحالات نشطة
        $student['active_referrals'] = dbVal("
            SELECT COUNT(*) FROM " . TBL_REFERRALS . " 
            WHERE Student_ID = ? AND Status IN ('new', 'processing')
        ", [$student['Student_ID']]) > 0;
    }
}

// بحث عن طالب
$search_results = [];
if (!empty($search_query)) {
    $search_results = searchStudents($search_query);
    // تصفية النتائج لتشمل فقط طلاب المعلم
    $search_results = array_filter($search_results, function($s) use ($my_classes) {
        foreach ($my_classes as $c) {
            if ($s['Class_ID'] == $c['Class_ID']) {
                return true;
            }
        }
        return false;
    });
}

// =============================================================================
// إحصائيات سريعة
// =============================================================================

$total_students = count($students);
$total_present = array_sum(array_column($students, 'stats')) ?: 0;
$total_referrals = dbVal("
    SELECT COUNT(*) FROM " . TBL_REFERRALS . " r
    JOIN " . TBL_STUDENTS . " s ON r.Student_ID = s.Student_ID
    JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON s.Class_ID = ta.Class_ID
    WHERE ta.Teacher_ID = ? AND r.Status = 'new'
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
.students-container {
    max-width: 1400px;
    margin: 0 auto;
}

.class-tabs {
    display: flex;
    gap: 10px;
    margin-bottom: 25px;
    flex-wrap: wrap;
    background: white;
    padding: 15px;
    border-radius: 10px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
}

.class-tab {
    padding: 10px 25px;
    border-radius: 20px;
    text-decoration: none;
    color: var(--dark);
    background: #f8f9fa;
    transition: all 0.3s;
    font-weight: 600;
}

.class-tab:hover {
    background: var(--primary);
    color: white;
    transform: translateY(-2px);
}

.class-tab.active {
    background: var(--primary);
    color: white;
}

.class-tab .badge {
    margin-right: 8px;
    background: rgba(255,255,255,0.2);
    color: white;
}

.search-section {
    background: white;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 25px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
}

.search-form {
    display: flex;
    gap: 10px;
    align-items: center;
}

.search-input {
    flex: 1;
    padding: 12px;
    border: 2px solid var(--border);
    border-radius: 8px;
    font-size: 1em;
}

.search-input:focus {
    border-color: var(--accent);
    outline: none;
}

.stats-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 15px;
    margin-bottom: 25px;
}

.stat-card-small {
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

.class-info {
    background: linear-gradient(135deg, var(--primary), var(--secondary));
    color: white;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 25px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.class-info h2 {
    color: white;
    margin: 0;
}

.class-info .badge {
    background: var(--accent);
    color: var(--dark);
}

.students-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.student-card {
    background: white;
    border-radius: 10px;
    padding: 20px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    transition: all 0.3s;
    border-right: 4px solid var(--accent);
    position: relative;
}

.student-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.2);
}

.student-card.has-referral {
    border-right-color: var(--danger);
}

.student-header {
    display: flex;
    justify-content: space-between;
    align-items: start;
    margin-bottom: 15px;
    padding-bottom: 10px;
    border-bottom: 1px solid var(--border);
}

.student-name {
    font-size: 1.2em;
    font-weight: bold;
    color: var(--primary);
}

.student-id {
    font-size: 0.8em;
    color: #999;
}

.referral-badge {
    background: var(--danger);
    color: white;
    padding: 3px 10px;
    border-radius: 20px;
    font-size: 0.7em;
    font-weight: bold;
}

.student-stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 10px;
    margin-bottom: 15px;
    padding: 10px;
    background: #f8f9fa;
    border-radius: 8px;
}

.stat-item {
    text-align: center;
}

.stat-item-value {
    font-size: 1.3em;
    font-weight: bold;
    color: var(--primary);
}

.stat-item-label {
    font-size: 0.7em;
    color: #666;
}

.recent-list {
    margin-bottom: 15px;
}

.recent-title {
    font-size: 0.9em;
    font-weight: bold;
    color: var(--primary);
    margin-bottom: 8px;
}

.recent-items {
    display: flex;
    gap: 5px;
    flex-wrap: wrap;
}

.recent-item {
    padding: 3px 8px;
    border-radius: 15px;
    font-size: 0.8em;
    background: #f0f0f0;
    display: inline-flex;
    align-items: center;
    gap: 3px;
}

.guardian-info {
    background: #f8f9fa;
    padding: 10px;
    border-radius: 8px;
    margin-bottom: 15px;
    font-size: 0.9em;
    border-right: 3px solid var(--info);
}

.guardian-info i {
    color: var(--info);
    width: 20px;
}

.student-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.btn-action {
    padding: 8px 15px;
    border-radius: 5px;
    text-decoration: none;
    font-size: 0.9em;
    transition: all 0.3s;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    flex: 1;
    justify-content: center;
}

.btn-attendance {
    background: var(--primary);
    color: white;
}

.btn-attendance:hover {
    background: var(--secondary);
    transform: translateY(-2px);
}

.btn-referral {
    background: var(--warning);
    color: var(--dark);
}

.btn-referral:hover {
    background: #e0a800;
    transform: translateY(-2px);
}

.btn-profile {
    background: var(--info);
    color: white;
}

.btn-profile:hover {
    background: #138496;
    transform: translateY(-2px);
}

.empty-state {
    text-align: center;
    padding: 60px;
    background: white;
    border-radius: 10px;
    color: #999;
}

.empty-state i {
    font-size: 4em;
    margin-bottom: 20px;
}

.search-results {
    margin-top: 20px;
}

.result-item {
    background: white;
    border-radius: 8px;
    padding: 15px;
    margin-bottom: 10px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    border-right: 3px solid var(--info);
}

.result-info {
    flex: 1;
}

.result-name {
    font-weight: bold;
    color: var(--primary);
}

.result-class {
    font-size: 0.8em;
    color: #666;
    margin-right: 10px;
}

@media (max-width: 768px) {
    .students-grid {
        grid-template-columns: 1fr;
    }
    
    .student-actions {
        flex-direction: column;
    }
}
</style>

<div class="students-container">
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

    <!-- ===== شريط البحث ===== -->
    <div class="search-section">
        <form method="GET" class="search-form">
            <input type="text" name="search" class="search-input" 
                   placeholder="🔍 بحث عن طالب بالاسم أو رقم الطالب..." 
                   value="<?= htmlspecialchars($search_query) ?>">
            <button type="submit" class="btn btn-primary">
                <i class="fas fa-search"></i> بحث
            </button>
            <?php if (!empty($search_query)): ?>
                <a href="students.php" class="btn btn-secondary">
                    <i class="fas fa-times"></i> إلغاء
                </a>
            <?php endif; ?>
        </form>
    </div>

    <?php if (!empty($search_query)): ?>
        <!-- ===== نتائج البحث ===== -->
        <div class="card">
            <h2>
                <i class="fas fa-search"></i>
                نتائج البحث عن "<?= htmlspecialchars($search_query) ?>"
            </h2>
            
            <?php if (empty($search_results)): ?>
                <div class="empty-state">
                    <i class="fas fa-user-slash"></i>
                    <p>لا توجد نتائج للبحث</p>
                </div>
            <?php else: ?>
                <div class="search-results">
                    <?php foreach ($search_results as $result): ?>
                        <div class="result-item">
                            <div class="result-info">
                                <span class="result-name"><?= htmlspecialchars($result['Student_Name']) ?></span>
                                <span class="result-class">(<?= htmlspecialchars($result['Class_Name'] ?? $result['Class_ID']) ?>)</span>
                                <div style="font-size: 0.8em; color: #999; margin-top: 5px;">
                                    <i class="fas fa-id-card"></i> <?= $result['Student_ID'] ?> |
                                    <i class="fas fa-user-tie"></i> <?= htmlspecialchars($result['Guardian_Name']) ?>
                                </div>
                            </div>
                            <a href="attendance.php?student=<?= $result['Student_ID'] ?>" 
                               class="btn btn-sm btn-primary">
                                <i class="fas fa-check-circle"></i> تحضير
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php elseif (empty($my_classes)): ?>
        <!-- ===== لا توجد فصول ===== -->
        <div class="empty-state">
            <i class="fas fa-users-slash"></i>
            <h3>لا توجد فصول مرتبطة بك</h3>
            <p style="margin-top: 10px;">تواصل مع الإدارة لتوزيع فصول عليك</p>
        </div>
    <?php else: ?>
        <!-- ===== تبويبات الفصول ===== -->
        <div class="class-tabs">
            <?php foreach ($my_classes as $class): ?>
                <a href="?class=<?= urlencode($class['Class_ID']) ?>" 
                   class="class-tab <?= $selected_class == $class['Class_ID'] ? 'active' : '' ?>">
                    <?= htmlspecialchars($class['Class_Name'] ?? $class['Class_ID']) ?>
                    <span class="badge"><?= count(studentsByClass($class['Class_ID'])) ?></span>
                </a>
            <?php endforeach; ?>
        </div>

        <!-- ===== إحصائيات سريعة ===== -->
        <div class="stats-row">
            <div class="stat-card-small">
                <div class="stat-number"><?= $total_students ?></div>
                <div class="stat-label">إجمالي الطلاب</div>
            </div>
            <div class="stat-card-small">
                <div class="stat-number" style="color: var(--success);"><?= $total_present ?></div>
                <div class="stat-label">حضور الشهر</div>
            </div>
            <div class="stat-card-small">
                <div class="stat-number" style="color: var(--warning);"><?= $total_referrals ?></div>
                <div class="stat-label">إحالات نشطة</div>
            </div>
        </div>

        <!-- ===== معلومات الفصل ===== -->
        <?php if ($class_info): ?>
            <div class="class-info">
                <h2>
                    <i class="fas fa-door-open"></i>
                    <?= htmlspecialchars($class_info['Class_Name'] ?? $selected_class) ?>
                    <small style="margin-right: 15px; opacity: 0.8;">
                        <?= htmlspecialchars($class_info['Grade_Level'] ?? '') ?>
                    </small>
                </h2>
                <span class="badge badge-light">
                    <i class="fas fa-users"></i> <?= $total_students ?> طالب
                </span>
            </div>
        <?php endif; ?>

        <!-- ===== قائمة الطلاب ===== -->
        <?php if (empty($students)): ?>
            <div class="empty-state">
                <i class="fas fa-user-slash"></i>
                <p>لا يوجد طلاب في هذا الفصل</p>
            </div>
        <?php else: ?>
            <div class="students-grid">
                <?php foreach ($students as $student): ?>
                    <div class="student-card <?= $student['active_referrals'] ? 'has-referral' : '' ?>">
                        <?php if ($student['active_referrals']): ?>
                            <div style="position: absolute; top: -5px; left: -5px;">
                                <span class="referral-badge">
                                    <i class="fas fa-exclamation-circle"></i> إحالة نشطة
                                </span>
                            </div>
                        <?php endif; ?>

                        <div class="student-header">
                            <div>
                                <span class="student-name"><?= htmlspecialchars($student['Student_Name']) ?></span>
                                <div class="student-id">#<?= $student['Student_ID'] ?></div>
                            </div>
                            <?php if ($student['madrasati_name']): ?>
                                <span class="badge badge-info" title="اسم المستخدم في مدرستي">
                                    <i class="fas fa-school"></i>
                                </span>
                            <?php endif; ?>
                        </div>

                        <!-- إحصائيات سريعة -->
                        <div class="student-stats">
                            <div class="stat-item">
                                <div class="stat-item-value"><?= $student['stats']['present'] ?? 0 ?></div>
                                <div class="stat-item-label">حضور</div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-item-value"><?= $student['stats']['absent'] ?? 0 ?></div>
                                <div class="stat-item-label">غياب</div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-item-value"><?= $student['stats']['positive'] ?? 0 ?></div>
                                <div class="stat-item-label">إيجابي</div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-item-value"><?= $student['stats']['misbehave'] ?? 0 ?></div>
                                <div class="stat-item-label">سلوكي</div>
                            </div>
                        </div>

                        <!-- آخر التحضيرات -->
                        <?php if (!empty($student['recent'])): ?>
                            <div class="recent-list">
                                <div class="recent-title">آخر التحضيرات:</div>
                                <div class="recent-items">
                                    <?php foreach ($student['recent'] as $rec): ?>
                                        <span class="recent-item" title="<?= $rec['Subject_Name'] ?>">
                                            <?= statusIcon($rec['Status_Code']) ?>
                                            <?= date('d/m', strtotime($rec['Date'])) ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- معلومات ولي الأمر -->
                        <div class="guardian-info">
                            <div><i class="fas fa-user-tie"></i> <?= htmlspecialchars($student['Guardian_Name']) ?></div>
                            <div><i class="fas fa-phone"></i> <?= htmlspecialchars($student['Guardian_Mobile']) ?></div>
                            <?php if ($student['Guardian_Email'] ?? ''): ?>
                                <div><i class="fas fa-envelope"></i> <?= htmlspecialchars($student['Guardian_Email']) ?></div>
                            <?php endif; ?>
                        </div>

                        <!-- إجراءات سريعة -->
                        <div class="student-actions">
                            <a href="attendance.php?student=<?= $student['Student_ID'] ?>" 
                               class="btn-action btn-attendance" title="تحضير">
                                <i class="fas fa-check-circle"></i> تحضير
                            </a>
                            <a href="referrals.php?add=1&student=<?= $student['Student_ID'] ?>" 
                               class="btn-action btn-referral" title="إحالة">
                                <i class="fas fa-exclamation-triangle"></i> إحالة
                            </a>
                            <a href="../reports/student.php?id=<?= $student['Student_ID'] ?>" 
                               class="btn-action btn-profile" title="تقرير">
                                <i class="fas fa-chart-line"></i> تقرير
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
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