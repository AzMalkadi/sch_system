<?php
/**
 * إحالات المعلم - Teacher Referrals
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
$page_title = 'الإحالات';
$section_title = 'الإحالات';


$current_user = currentUser();
$teacher_id = $_SESSION['user_id'];

// =============================================================================
// معالجة العمليات
// =============================================================================

$message = '';
$error = '';
$edit_id = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;

// ==========================================
// إنشاء إحالة جديدة
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_referral'])) {
    $student_id = (int)$_POST['student_id'];
    $to_role = $_POST['to_role'];
    $reason_code = $_POST['reason_code'];
    $attendance_log_id = !empty($_POST['attendance_log_id']) ? (int)$_POST['attendance_log_id'] : null;
    $notes = clean($_POST['notes'] ?? '');
    
    // التحقق من أن الطالب في فصول المعلم
    $can_refer = dbVal("
        SELECT COUNT(*) FROM " . TBL_STUDENTS . " s
        JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON s.Class_ID = ta.Class_ID
        WHERE s.Student_ID = ? AND ta.Teacher_ID = ?
    ", [$student_id, $teacher_id]);
    
    if (!$can_refer) {
        $error = 'لا يمكنك إحالة طالب ليس في فصولك';
    } else {
        $referral_id = createReferral($student_id, $teacher_id, $to_role, $reason_code, $attendance_log_id, $notes);
        
        if ($referral_id) {
            $_SESSION['message'] = 'تم إرسال الإحالة بنجاح';
            logAct('create_referral', 'إنشاء إحالة جديدة');
            redirect('referrals.php');
        } else {
            $error = 'حدث خطأ أثناء إرسال الإحالة';
        }
    }
}

// =============================================================================
// جلب البيانات
// =============================================================================

// جلب فصول المعلم للقائمة المنسدلة
$my_classes = dbAll("
    SELECT DISTINCT ta.Class_ID, c.Class_Name
    FROM " . TBL_TEACHING_ASSIGNMENTS . " ta
    JOIN " . TBL_CLASSES . " c ON ta.Class_ID = c.Class_ID
    WHERE ta.Teacher_ID = ? AND ta.is_active = 1
    ORDER BY c.Class_ID
", [$teacher_id]);

// جلب طلاب المعلم
$my_students = [];
if (!empty($my_classes)) {
    $class_ids = array_column($my_classes, 'Class_ID');
    $placeholders = implode(',', array_fill(0, count($class_ids), '?'));
    
    $my_students = dbAll("
        SELECT Student_ID, Student_Name, Class_ID 
        FROM " . TBL_STUDENTS . " 
        WHERE Class_ID IN ($placeholders) AND is_active = 1
        ORDER BY Student_Name
    ", $class_ids);
}

// جلب إحالات المعلم
$my_referrals = dbAll("
    SELECT r.*, s.Student_Name, c.Class_Name
    FROM " . TBL_REFERRALS . " r
    JOIN " . TBL_STUDENTS . " s ON r.Student_ID = s.Student_ID
    JOIN " . TBL_CLASSES . " c ON s.Class_ID = c.Class_ID
    WHERE r.From_Teacher = ?
    ORDER BY r.Created_At DESC
", [$teacher_id]);

// إحصائيات
$stats = [
    'total' => count($my_referrals),
    'new' => count(array_filter($my_referrals, fn($r) => $r['Status'] == 'new')),
    'processing' => count(array_filter($my_referrals, fn($r) => $r['Status'] == 'processing')),
    'completed' => count(array_filter($my_referrals, fn($r) => $r['Status'] == 'completed'))
];

// جلب آخر تحضيرات لطالب (إذا تم اختياره)
$selected_student = isset($_GET['student']) ? (int)$_GET['student'] : 0;
$recent_attendance = [];
if ($selected_student) {
    $recent_attendance = getStudentAttendanceRange($selected_student, date('Y-m-d', strtotime('-7 days')), date('Y-m-d'), 10);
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
.referrals-container {
    max-width: 1200px;
    margin: 0 auto;
}

.referral-tabs {
    display: flex;
    gap: 10px;
    margin-bottom: 25px;
    flex-wrap: wrap;
    background: white;
    padding: 15px;
    border-radius: 10px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
}

.referral-tab {
    padding: 10px 25px;
    border-radius: 20px;
    text-decoration: none;
    color: var(--dark);
    background: #f8f9fa;
    transition: all 0.3s;
    font-weight: 600;
}

.referral-tab:hover {
    background: var(--primary);
    color: white;
}

.referral-tab.active {
    background: var(--primary);
    color: white;
}

.stats-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 15px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    padding: 20px;
    border-radius: 10px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    text-align: center;
    border-bottom: 4px solid;
}

.stat-card.new { border-bottom-color: #dc3545; }
.stat-card.processing { border-bottom-color: #ffc107; }
.stat-card.completed { border-bottom-color: #28a745; }

.referral-form {
    background: white;
    border-radius: 10px;
    padding: 25px;
    margin-bottom: 30px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    border-right: 4px solid var(--warning);
}

.referral-card {
    background: white;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 15px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    border-right: 4px solid;
    transition: transform 0.2s;
}

.referral-card:hover {
    transform: translateX(-5px);
}

.referral-card.new { border-right-color: #dc3545; }
.referral-card.processing { border-right-color: #ffc107; }
.referral-card.completed { border-right-color: #28a745; }
.referral-card.closed { border-right-color: #6c757d; }

.referral-header {
    display: flex;
    justify-content: space-between;
    align-items: start;
    margin-bottom: 10px;
}

.student-name {
    font-size: 1.1em;
    font-weight: bold;
    color: var(--primary);
}

.class-badge {
    background: #e2f0fd;
    padding: 2px 8px;
    border-radius: 12px;
    font-size: 0.8em;
    margin-right: 10px;
}

.reason-box {
    background: #fff3cd;
    padding: 10px;
    border-radius: 5px;
    margin-bottom: 10px;
    display: inline-block;
}

.referral-meta {
    display: flex;
    gap: 15px;
    font-size: 0.9em;
    color: #666;
    margin-bottom: 10px;
}

.referral-notes {
    background: #f8f9fa;
    padding: 10px;
    border-radius: 5px;
    margin-bottom: 10px;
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
.status-closed { background: #6c757d; color: white; }

.attendance-list {
    max-height: 200px;
    overflow-y: auto;
    border: 1px solid var(--border);
    border-radius: 8px;
    padding: 10px;
    margin-top: 10px;
}

.attendance-item {
    padding: 8px;
    border-bottom: 1px solid var(--border);
    cursor: pointer;
    transition: all 0.2s;
}

.attendance-item:hover {
    background: #e2f0fd;
}

.attendance-item.selected {
    background: var(--primary);
    color: white;
}

.attendance-item.selected small {
    color: rgba(255,255,255,0.8);
}

.empty-state {
    text-align: center;
    padding: 50px;
    background: white;
    border-radius: 10px;
    color: #999;
}

.empty-state i {
    font-size: 4em;
    margin-bottom: 20px;
}
</style>

<div class="referrals-container">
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

    <!-- ===== تبويبات ===== -->
    <div class="referral-tabs">
        <a href="#create" class="referral-tab <?= !isset($_GET['view']) ? 'active' : '' ?>" 
           onclick="showCreateForm()">
            <i class="fas fa-plus-circle"></i> إنشاء إحالة جديدة
        </a>
        <a href="#list" class="referral-tab <?= isset($_GET['view']) ? 'active' : '' ?>" 
           onclick="showList()">
            <i class="fas fa-list"></i> إحالاتي (<?= $stats['total'] ?>)
        </a>
    </div>

    <!-- ===== إحصائيات سريعة ===== -->
    <div class="stats-row">
        <div class="stat-card new">
            <div class="stat-number"><?= $stats['new'] ?></div>
            <div class="stat-label">جديدة</div>
        </div>
        <div class="stat-card processing">
            <div class="stat-number"><?= $stats['processing'] ?></div>
            <div class="stat-label">قيد المعالجة</div>
        </div>
        <div class="stat-card completed">
            <div class="stat-number"><?= $stats['completed'] ?></div>
            <div class="stat-label">مكتملة</div>
        </div>
    </div>

    <!-- ===== نموذج إنشاء إحالة ===== -->
    <div id="createForm" style="display: <?= !isset($_GET['view']) ? 'block' : 'none'; ?>;">
        <div class="referral-form">
            <h3 style="margin-bottom: 20px;">
                <i class="fas fa-exclamation-triangle" style="color: var(--warning);"></i>
                إنشاء إحالة جديدة
            </h3>
            
            <form method="POST" id="referralForm">
                <div class="form-grid">
                    <div class="form-group">
                        <label>الطالب <span class="required">*</span></label>
                        <select name="student_id" required onchange="loadStudentAttendance(this.value)">
                            <option value="">-- اختر الطالب --</option>
                            <?php foreach ($my_students as $s): ?>
                                <option value="<?= $s['Student_ID'] ?>" 
                                    <?= $selected_student == $s['Student_ID'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($s['Student_Name']) ?> (<?= $s['Class_ID'] ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>الجهة <span class="required">*</span></label>
                        <select name="to_role" required>
                            <option value="">-- اختر الجهة --</option>
                            <option value="vice_principal">وكيل المدرسة</option>
                            <option value="counselor">المرشد الطلابي</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>السبب <span class="required">*</span></label>
                        <select name="reason_code" required>
                            <option value="">-- اختر السبب --</option>
                            <option value="ش">مشاغب (ش)</option>
                            <option value="هـ">هارب (هـ)</option>
                            <option value="غ">غياب متكرر</option>
                            <option value="ن">نوم في الحصة</option>
                            <option value="ت">تأخر متكرر</option>
                        </select>
                    </div>
                    
                    <div class="form-group" style="grid-column: span 2;">
                        <label>ملاحظات إضافية</label>
                        <textarea name="notes" rows="3" placeholder="اكتب تفاصيل إضافية..."></textarea>
                    </div>
                </div>
                
                <!-- آخر تحضيرات الطالب -->
                <?php if (!empty($recent_attendance)): ?>
                    <div style="margin-top: 20px;">
                        <label>اختيار من آخر تحضيرات الطالب (اختياري):</label>
                        <div class="attendance-list">
                            <?php foreach ($recent_attendance as $att): ?>
                                <div class="attendance-item" onclick="selectAttendance(<?= $att['Log_ID'] ?>, this)">
                                    <div style="display: flex; justify-content: space-between;">
                                        <span>
                                            <?= statusIcon($att['Status_Code']) ?>
                                            <?= date('Y-m-d', strtotime($att['Date'])) ?> - 
                                            ح<?= $att['Lesson_Number'] ?> 
                                            (<?= htmlspecialchars($att['Subject_Name']) ?>)
                                        </span>
                                        <small><?= htmlspecialchars($att['Teacher_Name']) ?></small>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <input type="hidden" name="attendance_log_id" id="selected_attendance">
                    </div>
                <?php endif; ?>
                
                <div style="margin-top: 20px;">
                    <button type="submit" name="save_referral" class="btn btn-primary">
                        <i class="fas fa-paper-plane"></i> إرسال الإحالة
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ===== قائمة الإحالات ===== -->
    <div id="referralsList" style="display: <?= isset($_GET['view']) ? 'block' : 'none'; ?>;">
        <div class="card">
            <h2>
                <i class="fas fa-list"></i>
                إحالاتي (<?= $stats['total'] ?>)
            </h2>
            
            <?php if (empty($my_referrals)): ?>
                <div class="empty-state">
                    <i class="fas fa-inbox"></i>
                    <p>لا توجد إحالات</p>
                </div>
            <?php else: ?>
                <?php foreach ($my_referrals as $ref): ?>
                    <div class="referral-card <?= $ref['Status'] ?>">
                        <div class="referral-header">
                            <div>
                                <span class="student-name"><?= htmlspecialchars($ref['Student_Name']) ?></span>
                                <span class="class-badge"><?= htmlspecialchars($ref['Class_Name']) ?></span>
                            </div>
                            <span class="status-badge status-<?= $ref['Status'] ?>">
                                <?php 
                                    $status_names = ['new'=>'جديد', 'processing'=>'قيد المعالجة', 'completed'=>'مكتمل', 'closed'=>'مغلق'];
                                    echo $status_names[$ref['Status']];
                                ?>
                            </span>
                        </div>
                        
                        <div class="reason-box">
                            <?= statusIcon($ref['Reason_Code']) ?> 
                            <?= statusName($ref['Reason_Code']) ?>
                        </div>
                        
                        <div class="referral-meta">
                            <span><i class="fas fa-user-tag"></i> إلى: <?= $ref['To_Role'] == 'counselor' ? 'مرشد' : 'وكيل' ?></span>
                            <span><i class="fas fa-calendar"></i> <?= fDate($ref['Created_At']) ?></span>
                        </div>
                        
                        <?php if (!empty($ref['Teacher_Notes'])): ?>
                            <div class="referral-notes">
                                <strong>ملاحظاتي:</strong><br>
                                <?= nl2br(htmlspecialchars($ref['Teacher_Notes'])) ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (!empty($ref['Admin_Notes'])): ?>
                            <div class="referral-notes" style="background: #e2f0fd;">
                                <strong>رد الإدارة:</strong><br>
                                <?= nl2br(htmlspecialchars($ref['Admin_Notes'])) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
function showCreateForm() {
    document.getElementById('createForm').style.display = 'block';
    document.getElementById('referralsList').style.display = 'none';
    history.pushState(null, '', '#create');
}

function showList() {
    document.getElementById('createForm').style.display = 'none';
    document.getElementById('referralsList').style.display = 'block';
    history.pushState(null, '', '#list');
}

function loadStudentAttendance(studentId) {
    if (studentId) {
        window.location.href = '?student=' + studentId + '#create';
    }
}

function selectAttendance(logId, element) {
    // إزالة التحديد السابق
    document.querySelectorAll('.attendance-item').forEach(el => {
        el.classList.remove('selected');
    });
    
    // تحديد العنصر الحالي
    element.classList.add('selected');
    document.getElementById('selected_attendance').value = logId;
}

// تفعيل التبويب بناءً على الـ URL
if (window.location.hash === '#list') {
    showList();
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