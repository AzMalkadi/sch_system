<?php
/**
 * إدارة حصص الانتظار - Substitutions Management
 * الإصدار: 7.6 (نسخة كاملة مع أزرار)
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

$page_title = 'إدارة حصص الانتظار';
$section_title = 'حصص الانتظار';

// =============================================================================
// معالجة العمليات
// =============================================================================

$message = '';
$error = '';
$edit_id = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;

// أيام الأسبوع
$day_names = [
    'Sunday' => 'الأحد',
    'Monday' => 'الاثنين',
    'Tuesday' => 'الثلاثاء',
    'Wednesday' => 'الأربعاء',
    'Thursday' => 'الخميس'
];

// ==========================================
// إضافة حصة انتظار جديدة
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_substitution'])) {
    $original_schedule_id = (int)$_POST['original_schedule_id'];
    $sub_teacher_id = (int)$_POST['sub_teacher_id'];
    $sub_date = $_POST['sub_date'];
    $status = $_POST['status'] ?? 'pending';
    $notes = clean($_POST['notes'] ?? '');
    
    if (empty($original_schedule_id) || empty($sub_teacher_id) || empty($sub_date)) {
        $error = 'جميع الحقول المطلوبة يجب أن تمتلئ';
    } else {
        // التحقق من عدم وجود تكليف مسبق
        $exists = dbVal("SELECT Sub_ID FROM " . TBL_SUBSTITUTION_LOG . " 
                        WHERE Original_Schedule_ID = ? AND Sub_Date = ?",
                        [$original_schedule_id, $sub_date]);
        
        if ($exists && $exists != $edit_id) {
            $error = 'هذه الحصة مكلفة بالفعل في هذا التاريخ';
        } else {
            $data = [
                'osid' => $original_schedule_id,
                'stid' => $sub_teacher_id,
                'date' => $sub_date,
                'by' => $_SESSION['user_id'],
                'status' => $status,
                'taken' => 0,
                'notes' => $notes
            ];
            
            if ($edit_id) {
                // تحديث
                $update_data = [
                    'Original_Schedule_ID' => $original_schedule_id,
                    'Sub_Teacher_ID' => $sub_teacher_id,
                    'Sub_Date' => $sub_date,
                    'Status' => $status,
                    'Notes' => $notes
                ];
                
                if (updateSubstitution($edit_id, $update_data)) {
                    $_SESSION['message'] = 'تم تحديث حصة الانتظار بنجاح';
                    logAct('update_substitution', 'تحديث حصة انتظار');
                    redirect('substitutions.php');
                } else {
                    $error = 'حدث خطأ أثناء التحديث';
                }
            } else {
                // إضافة
                $new_id = addSubstitution($data);
                if ($new_id) {
                    // إرسال إشعار للمعلم البديل
                    $teacher = userById($sub_teacher_id);
                    $schedule = dbRow("SELECT s.*, c.Class_Name, sub.Subject_Name, u.Full_Name as Teacher_Name
                                      FROM " . TBL_SCHEDULES . " s
                                      JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON s.Assignment_ID = ta.Assignment_ID
                                      JOIN " . TBL_CLASSES . " c ON ta.Class_ID = c.Class_ID
                                      JOIN " . TBL_SUBJECTS . " sub ON ta.Subject_ID = sub.Subject_ID
                                      JOIN " . TBL_USERS . " u ON ta.Teacher_ID = u.User_ID
                                      WHERE s.Schedule_ID = ?", [$original_schedule_id]);
                    
                    smartAlert('info', 'تكليف بحصة انتظار', 
                        "تم تكليفك بحصة انتظار في تاريخ $sub_date للفصل " . $schedule['Class_Name'],
                        $sub_teacher_id, ['sub_id' => $new_id]);
                    
                    $_SESSION['message'] = 'تم إضافة حصة الانتظار بنجاح';
                    logAct('add_substitution', 'إضافة حصة انتظار');
                    redirect('substitutions.php');
                } else {
                    $error = 'حدث خطأ أثناء الإضافة';
                }
            }
        }
    }
}

// ==========================================
// حذف حصة انتظار
// ==========================================
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    
    if (deleteSubstitution($id)) {
        $_SESSION['message'] = 'تم حذف حصة الانتظار بنجاح';
        logAct('delete_substitution', 'حذف حصة انتظار');
    } else {
        $_SESSION['error'] = 'حدث خطأ أثناء الحذف';
    }
    redirect('substitutions.php');
}

// ==========================================
// تحديث حالة الحضور
// ==========================================
if (isset($_GET['mark_taken']) && is_numeric($_GET['mark_taken'])) {
    $id = (int)$_GET['mark_taken'];
    
    if (dbUpd("UPDATE " . TBL_SUBSTITUTION_LOG . " SET Is_Attendance_Taken = 1 WHERE Sub_ID = ?", [$id])) {
        $_SESSION['message'] = 'تم تحديث حالة الحضور';
    }
    redirect('substitutions.php');
}

// ==========================================
// إلغاء حصة انتظار
// ==========================================
if (isset($_GET['cancel']) && is_numeric($_GET['cancel'])) {
    $id = (int)$_GET['cancel'];
    
    if (dbUpd("UPDATE " . TBL_SUBSTITUTION_LOG . " SET Status = 'cancelled' WHERE Sub_ID = ?", [$id])) {
        $_SESSION['message'] = 'تم إلغاء حصة الانتظار';
        logAct('cancel_substitution', 'إلغاء حصة انتظار');
    }
    redirect('substitutions.php');
}

// ==========================================
// تصدير CSV
// ==========================================
if (isset($_GET['export']) && $_GET['export'] == 'csv') {
    $substitutions = allSubstitutions();
    $headers = ['Sub_ID', 'التاريخ', 'الفصل', 'المادة', 'اليوم', 'الحصة', 'المعلم الأصلي', 'المعلم البديل', 'الحالة', 'تم التحضير'];
    $data = [];
    
    foreach ($substitutions as $s) {
        $data[] = [
            $s['Sub_ID'],
            $s['Sub_Date'],
            $s['Class_Name'],
            $s['Subject_Name'],
            $day_names[$s['Day_of_Week']] ?? $s['Day_of_Week'],
            $s['Lesson_Number'],
            $s['orig'],
            $s['subb'],
            $s['Status'] == 'pending' ? 'معلقة' : ($s['Status'] == 'completed' ? 'تمت' : 'ملغية'),
            $s['Is_Attendance_Taken'] ? 'نعم' : 'لا'
        ];
    }
    
    exportCSV($data, $headers, 'substitutions_' . date('Y-m-d') . '.csv');
    exit();
}

// ==========================================
// تحميل نموذج CSV
// ==========================================
if (isset($_GET['template']) && $_GET['template'] == 'csv') {
    $headers = ['Sub_ID', 'التاريخ', 'الفصل', 'المادة', 'اليوم', 'الحصة', 'المعلم الأصلي', 'المعلم البديل', 'الحالة', 'تم التحضير'];
    $samples = [
        ['', date('Y-m-d'), 'الأول ثانوي أ', 'الرياضيات', 'الأحد', '1', 'أحمد محمد', 'خالد علي', 'معلقة', 'لا'],
    ];
    exportCSV($samples, $headers, 'substitutions_template.csv');
    exit();
}

// =============================================================================
// جلب البيانات للعرض
// =============================================================================

// جلب جميع الحصص الأصلية للتوزيعات النشطة
$schedules = dbAll("SELECT s.Schedule_ID, s.Lesson_Number, s.Day_of_Week,
                   c.Class_Name, sub.Subject_Name, u.Full_Name as Teacher_Name,
                   ta.Teacher_ID, ta.Class_ID, ta.Subject_ID
                   FROM " . TBL_SCHEDULES . " s
                   JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON s.Assignment_ID = ta.Assignment_ID
                   JOIN " . TBL_CLASSES . " c ON ta.Class_ID = c.Class_ID
                   JOIN " . TBL_SUBJECTS . " sub ON ta.Subject_ID = sub.Subject_ID
                   JOIN " . TBL_USERS . " u ON ta.Teacher_ID = u.User_ID
                   WHERE ta.is_active = 1
                   ORDER BY c.Class_Name, s.Day_of_Week, s.Lesson_Number");

// جلب جميع المعلمين
$teachers = allStaff();
$teachers_list = array_filter($teachers, fn($t) => $t['Primary_Role'] == 'teacher' || $t['Secondary_Role'] == 'teacher');

// جلب حصص الانتظار مع التصفية
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';
$date_filter = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');

$sql = "SELECT s.*, os.Lesson_Number, os.Day_of_Week,
               c.Class_Name, sub.Subject_Name,
               ot.Full_Name as Original_Teacher,
               st.Full_Name as Sub_Teacher,
               u.Full_Name as Assigned_By_Name,
               (SELECT COUNT(*) FROM " . TBL_ATTENDANCE_LOG . " al 
                WHERE al.Schedule_ID = os.Schedule_ID AND al.Date = s.Sub_Date) as attendance_taken
        FROM " . TBL_SUBSTITUTION_LOG . " s
        JOIN " . TBL_SCHEDULES . " os ON s.Original_Schedule_ID = os.Schedule_ID
        JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON os.Assignment_ID = ta.Assignment_ID
        JOIN " . TBL_CLASSES . " c ON ta.Class_ID = c.Class_ID
        JOIN " . TBL_SUBJECTS . " sub ON ta.Subject_ID = sub.Subject_ID
        JOIN " . TBL_USERS . " ot ON ta.Teacher_ID = ot.User_ID
        JOIN " . TBL_USERS . " st ON s.Sub_Teacher_ID = st.User_ID
        JOIN " . TBL_USERS . " u ON s.Assigned_By = u.User_ID
        WHERE 1=1";
$params = [];

if ($status_filter != 'all') {
    $sql .= " AND s.Status = ?";
    $params[] = $status_filter;
}
if ($date_filter) {
    $sql .= " AND s.Sub_Date = ?";
    $params[] = $date_filter;
}

$sql .= " ORDER BY s.Sub_Date DESC, os.Lesson_Number";
$substitutions = dbAll($sql, $params);

// إحصائيات
$today = date('Y-m-d');
$stats = [
    'total' => count($substitutions),
    'pending' => dbVal("SELECT COUNT(*) FROM " . TBL_SUBSTITUTION_LOG . " WHERE Status = 'pending'"),
    'completed' => dbVal("SELECT COUNT(*) FROM " . TBL_SUBSTITUTION_LOG . " WHERE Status = 'completed'"),
    'today' => dbVal("SELECT COUNT(*) FROM " . TBL_SUBSTITUTION_LOG . " WHERE Sub_Date = ?", [$today])
];

// جلب بيانات حصة الانتظار للتعديل
$edit_sub = null;
if ($edit_id) {
    foreach ($substitutions as $s) {
        if ($s['Sub_ID'] == $edit_id) {
            $edit_sub = $s;
            break;
        }
    }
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
.substitutions-container {
    max-width: 1400px;
    margin: 0 auto;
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

.stat-card.pending { border-bottom-color: var(--warning); }
.stat-card.completed { border-bottom-color: var(--success); }
.stat-card.today { border-bottom-color: var(--info); }

.stat-number {
    font-size: 2em;
    font-weight: bold;
    color: var(--primary);
}

.stat-label {
    color: #666;
    font-size: 0.9em;
}

.filter-bar {
    background: white;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 25px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    display: flex;
    gap: 15px;
    flex-wrap: wrap;
    align-items: center;
}

.filter-bar select, .filter-bar input {
    padding: 10px 15px;
    border: 2px solid var(--border);
    border-radius: 8px;
    min-width: 150px;
    font-size: 0.95em;
}

.filter-bar select:focus, .filter-bar input:focus {
    border-color: var(--accent);
    outline: none;
}

.action-buttons {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

.btn {
    padding: 10px 20px;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    font-size: 0.95em;
    font-weight: 600;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.3s;
}

.btn-primary {
    background: var(--primary);
    color: white;
}

.btn-primary:hover {
    background: var(--secondary);
    transform: translateY(-2px);
}

.btn-success {
    background: var(--success);
    color: white;
}

.btn-success:hover {
    background: #218838;
    transform: translateY(-2px);
}

.btn-info {
    background: var(--info);
    color: white;
}

.btn-info:hover {
    background: #138496;
    transform: translateY(-2px);
}

.btn-warning {
    background: var(--warning);
    color: var(--dark);
}

.btn-warning:hover {
    background: #e0a800;
    transform: translateY(-2px);
}

.btn-danger {
    background: var(--danger);
    color: white;
}

.btn-danger:hover {
    background: #c82333;
    transform: translateY(-2px);
}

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
    display: flex;
    align-items: center;
    gap: 10px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
    margin-bottom: 20px;
}

.form-group {
    margin-bottom: 15px;
}

.form-group label {
    display: block;
    margin-bottom: 5px;
    color: var(--primary);
    font-weight: 600;
}

.form-group input, .form-group select, .form-group textarea {
    width: 100%;
    padding: 10px;
    border: 2px solid var(--border);
    border-radius: 8px;
    font-size: 1em;
}

.form-group textarea {
    min-height: 80px;
    resize: vertical;
}

.form-group input:focus, .form-group select:focus, .form-group textarea:focus {
    border-color: var(--accent);
    outline: none;
}

.form-actions {
    display: flex;
    gap: 15px;
    margin-top: 20px;
    flex-wrap: wrap;
}

.substitutions-table {
    width: 100%;
    border-collapse: collapse;
    background: white;
    border-radius: 10px;
    overflow: hidden;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}

.substitutions-table th {
    background: var(--primary);
    color: white;
    padding: 12px;
    font-weight: 600;
}

.substitutions-table td {
    padding: 12px;
    border-bottom: 1px solid var(--border);
}

.substitutions-table tr:hover {
    background: var(--light);
}

.substitutions-table .today-row {
    background-color: #e2f0fd;
}

.status-badge {
    display: inline-block;
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 0.85em;
    font-weight: bold;
}

.status-pending { background: #fff3cd; color: #856404; }
.status-completed { background: #d4edda; color: #155724; }
.status-cancelled { background: #f8d7da; color: #721c24; }

.actions {
    display: flex;
    gap: 5px;
    flex-wrap: wrap;
}

.btn-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    border-radius: 5px;
    color: white;
    text-decoration: none;
    transition: all 0.2s;
}

.btn-icon:hover {
    transform: translateY(-2px);
}

.btn-edit { background: var(--warning); color: var(--dark); }
.btn-delete { background: var(--danger); }
.btn-check { background: var(--success); }
.btn-cancel { background: var(--secondary); }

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

.info-message {
    background: #e2f0fd;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
    border-right: 4px solid var(--info);
    display: flex;
    align-items: center;
    gap: 10px;
}
</style>

<div class="substitutions-container">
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

    <!-- ===== إحصائيات سريعة ===== -->
    <div class="stats-row">
        <div class="stat-card pending">
            <div class="stat-number"><?= $stats['pending'] ?></div>
            <div class="stat-label">حصص معلقة</div>
        </div>
        <div class="stat-card completed">
            <div class="stat-number"><?= $stats['completed'] ?></div>
            <div class="stat-label">حصص منتهية</div>
        </div>
        <div class="stat-card today">
            <div class="stat-number"><?= $stats['today'] ?></div>
            <div class="stat-label">حصص اليوم</div>
        </div>
    </div>

    <!-- ===== أزرار الإجراءات ===== -->
    <div class="action-buttons">
        <a href="?add=1" class="btn btn-primary">
            <i class="fas fa-plus-circle"></i> إضافة حصة انتظار
        </a>
        <a href="?export=csv" class="btn btn-success">
            <i class="fas fa-download"></i> تصدير CSV
        </a>
        <a href="?template=csv" class="btn btn-info">
            <i class="fas fa-file-csv"></i> نموذج CSV
        </a>
    </div>

    <!-- ===== شريط الفلاتر ===== -->
    <div class="filter-bar">
        <select id="statusFilter" onchange="applyFilters()">
            <option value="all" <?= $status_filter == 'all' ? 'selected' : '' ?>>جميع الحالات</option>
            <option value="pending" <?= $status_filter == 'pending' ? 'selected' : '' ?>>معلقة</option>
            <option value="completed" <?= $status_filter == 'completed' ? 'selected' : '' ?>>تمت</option>
            <option value="cancelled" <?= $status_filter == 'cancelled' ? 'selected' : '' ?>>ملغية</option>
        </select>
        
        <input type="date" id="dateFilter" value="<?= $date_filter ?>" onchange="applyFilters()">
        
        <button class="btn btn-primary" onclick="applyFilters()">
            <i class="fas fa-search"></i> تصفية
        </button>
    </div>

    <!-- ===== نموذج إضافة/تعديل حصة انتظار ===== -->
    <?php if (isset($_GET['add']) || $edit_id): ?>
        <div class="form-section">
            <h3>
                <i class="fas fa-<?= $edit_id ? 'edit' : 'plus-circle' ?>"></i>
                <?= $edit_id ? 'تعديل حصة انتظار' : 'إضافة حصة انتظار جديدة' ?>
            </h3>
            
            <form method="POST">
                <div class="form-grid">
                    <!-- الحصة الأصلية -->
                    <div class="form-group">
                        <label>الحصة الأصلية <span class="required">*</span></label>
                        <select name="original_schedule_id" required>
                            <option value="">-- اختر الحصة --</option>
                            <?php foreach ($schedules as $sch): ?>
                                <option value="<?= $sch['Schedule_ID'] ?>" 
                                    <?= ($edit_sub['Original_Schedule_ID'] ?? '') == $sch['Schedule_ID'] ? 'selected' : '' ?>>
                                    <?= $sch['Class_Name'] ?> - <?= $sch['Subject_Name'] ?> 
                                    (<?= $day_names[$sch['Day_of_Week']] ?> - ح<?= $sch['Lesson_Number'] ?>) - <?= $sch['Teacher_Name'] ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <!-- المعلم البديل -->
                    <div class="form-group">
                        <label>المعلم البديل <span class="required">*</span></label>
                        <select name="sub_teacher_id" required>
                            <option value="">-- اختر المعلم --</option>
                            <?php foreach ($teachers_list as $t): ?>
                                <option value="<?= $t['User_ID'] ?>" 
                                    <?= ($edit_sub['Sub_Teacher_ID'] ?? '') == $t['User_ID'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($t['Full_Name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <!-- التاريخ -->
                    <div class="form-group">
                        <label>تاريخ التكليف <span class="required">*</span></label>
                        <input type="date" name="sub_date" required 
                               value="<?= $edit_sub['Sub_Date'] ?? date('Y-m-d') ?>">
                    </div>
                    
                    <!-- الحالة -->
                    <div class="form-group">
                        <label>الحالة</label>
                        <select name="status">
                            <option value="pending" <?= ($edit_sub['Status'] ?? '') == 'pending' ? 'selected' : '' ?>>معلقة</option>
                            <option value="completed" <?= ($edit_sub['Status'] ?? '') == 'completed' ? 'selected' : '' ?>>تمت</option>
                            <option value="cancelled" <?= ($edit_sub['Status'] ?? '') == 'cancelled' ? 'selected' : '' ?>>ملغية</option>
                        </select>
                    </div>
                    
                    <!-- ملاحظات -->
                    <div class="form-group" style="grid-column: span 2;">
                        <label>ملاحظات</label>
                        <textarea name="notes" rows="3"><?= htmlspecialchars($edit_sub['Notes'] ?? '') ?></textarea>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="submit" name="save_substitution" class="btn btn-primary">
                        <i class="fas fa-save"></i> 
                        <?= $edit_id ? 'تحديث' : 'إضافة' ?>
                    </button>
                    
                    <a href="substitutions.php" class="btn btn-danger">
                        <i class="fas fa-times"></i> إلغاء
                    </a>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- ===== قائمة حصص الانتظار ===== -->
    <div class="card">
        <h2>
            <i class="fas fa-list"></i>
            قائمة حصص الانتظار (<?= count($substitutions) ?>)
        </h2>
        
        <?php if (empty($substitutions)): ?>
            <div class="empty-state">
                <i class="fas fa-exchange-alt"></i>
                <h3>لا توجد حصص انتظار</h3>
                <p>قم بإضافة أول حصة انتظار باستخدام الزر أعلاه</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="substitutions-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>التاريخ</th>
                            <th>الفصل</th>
                            <th>المادة</th>
                            <th>اليوم - الحصة</th>
                            <th>المعلم الأصلي</th>
                            <th>المعلم البديل</th>
                            <th>الحالة</th>
                            <th>الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($substitutions as $index => $s): 
                            $today_class = ($s['Sub_Date'] == date('Y-m-d')) ? 'today-row' : '';
                        ?>
                            <tr class="<?= $today_class ?>">
                                <td><?= $index + 1 ?></td>
                                <td>
                                    <strong><?= fDate($s['Sub_Date']) ?></strong>
                                    <?php if ($s['Sub_Date'] == date('Y-m-d')): ?>
                                        <br><span class="badge badge-warning">اليوم</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($s['Class_Name']) ?></td>
                                <td><?= htmlspecialchars($s['Subject_Name']) ?></td>
                                <td>
                                    <?= $day_names[$s['Day_of_Week']] ?? $s['Day_of_Week'] ?> - ح<?= $s['Lesson_Number'] ?>
                                </td>
                                <td><?= htmlspecialchars($s['Original_Teacher']) ?></td>
                                <td>
                                    <strong><?= htmlspecialchars($s['Sub_Teacher']) ?></strong>
                                </td>
                                <td>
                                    <?php if ($s['Status'] == 'pending'): ?>
                                        <span class="status-badge status-pending">معلقة</span>
                                    <?php elseif ($s['Status'] == 'completed'): ?>
                                        <span class="status-badge status-completed">تمت</span>
                                    <?php else: ?>
                                        <span class="status-badge status-cancelled">ملغية</span>
                                    <?php endif; ?>
                                </td>
                                <td class="actions">
                                    <a href="?edit=<?= $s['Sub_ID'] ?>" class="btn-icon btn-edit" title="تعديل">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    
                                    <?php if ($s['Status'] == 'pending'): ?>
                                        <a href="?cancel=<?= $s['Sub_ID'] ?>" class="btn-icon btn-cancel" 
                                           onclick="return confirm('هل أنت متأكد من إلغاء هذه الحصة؟')" title="إلغاء">
                                            <i class="fas fa-ban"></i>
                                        </a>
                                        <a href="?mark_taken=<?= $s['Sub_ID'] ?>" class="btn-icon btn-check" 
                                           onclick="return confirm('تأكيد حضور الحصة؟')" title="تأكيد الحضور">
                                            <i class="fas fa-check"></i>
                                        </a>
                                    <?php endif; ?>
                                    
                                    <a href="?delete=<?= $s['Sub_ID'] ?>" class="btn-icon btn-delete" 
                                       onclick="return confirm('هل أنت متأكد من حذف هذه الحصة؟')" title="حذف">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- ===== تنبيه ذكي ===== -->
    <?php if ($stats['today'] > 0): ?>
        <div class="info-message">
            <i class="fas fa-lightbulb" style="color: var(--warning); font-size: 1.5em;"></i>
            <div>
                <strong>تنبيه ذكي:</strong> يوجد <?= $stats['today'] ?> حصة انتظار اليوم. يرجى متابعة تحضيرها.
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
function applyFilters() {
    let status = document.getElementById('statusFilter').value;
    let date = document.getElementById('dateFilter').value;
    
    let url = new URL(window.location.href);
    url.searchParams.set('status', status);
    url.searchParams.set('date', date);
    
    window.location.href = url.toString();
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