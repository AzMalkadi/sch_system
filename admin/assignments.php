<?php
/**
 * إسناد المعلمين للمواد والفصول - Teacher Assignments
 * الإصدار: 7.5 (يدعم الإسناد المتعدد)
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

$page_title = 'إسناد المعلمين';
$section_title = 'الإسنادات';

// =============================================================================
// معالجة العمليات
// =============================================================================

$message = '';
$error = '';
$edit_id = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;

// ==========================================
// إضافة إسناد جديد (يدعم فصول متعددة)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_assignment'])) {
    $teacher_id = (int)$_POST['teacher_id'];
    $subject_id = (int)$_POST['subject_id'];
    $class_ids = $_POST['class_ids'] ?? []; // مصفوفة من الفصول
    $academic_year = clean($_POST['academic_year'] ?? (date('Y') . '-' . (date('Y')+1)));
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    
    if (empty($teacher_id) || empty($subject_id) || empty($class_ids)) {
        $error = 'المعلم والمادة والفصل (على الأقل واحد) مطلوبون';
    } else {
        $success_count = 0;
        $duplicate_count = 0;
        
        foreach ($class_ids as $class_id) {
            if (empty($class_id)) continue;
            
            // التحقق من عدم وجود تكرار
            $exists = dbVal("SELECT Assignment_ID FROM " . TBL_TEACHING_ASSIGNMENTS . " 
                            WHERE Teacher_ID = ? AND Subject_ID = ? AND Class_ID = ? AND Academic_Year = ?",
                            [$teacher_id, $subject_id, $class_id, $academic_year]);
            
            if (!$exists) {
                // إضافة إسناد جديد
                $new_id = addAssignment([
                    'tid' => $teacher_id,
                    'sid' => $subject_id,
                    'cid' => $class_id,
                    'year' => $academic_year,
                    'active' => $is_active
                ]);
                
                if ($new_id) {
                    $success_count++;
                }
            } else {
                $duplicate_count++;
            }
        }
        
        if ($success_count > 0) {
            $_SESSION['message'] = "تم إسناد $success_count فصل" . ($success_count > 1 ? 'ول' : '') . " بنجاح";
            if ($duplicate_count > 0) {
                $_SESSION['message'] .= "، $duplicate_count فصل مكرر تم تخطيه";
            }
            logAct('add_assignment', "إضافة إسناد: $success_count فصول");
        } else {
            $_SESSION['error'] = 'لم يتم إضافة أي إسناد جديد. جميع الفصول المحددة موجودة مسبقاً';
        }
        
        redirect('assignments.php');
    }
}

// ==========================================
// تحديث إسناد
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_assignment'])) {
    $assignment_id = (int)$_POST['assignment_id'];
    $teacher_id = (int)$_POST['teacher_id'];
    $subject_id = (int)$_POST['subject_id'];
    $class_id = $_POST['class_id'];
    $academic_year = clean($_POST['academic_year'] ?? (date('Y') . '-' . (date('Y')+1)));
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    
    if (empty($teacher_id) || empty($subject_id) || empty($class_id)) {
        $error = 'المعلم والمادة والفصل مطلوبون';
    } else {
        // التحقق من عدم وجود تكرار
        $exists = dbVal("SELECT Assignment_ID FROM " . TBL_TEACHING_ASSIGNMENTS . " 
                        WHERE Teacher_ID = ? AND Subject_ID = ? AND Class_ID = ? AND Academic_Year = ? AND Assignment_ID != ?",
                        [$teacher_id, $subject_id, $class_id, $academic_year, $assignment_id]);
        
        if ($exists) {
            $error = 'هذا الإسناد موجود مسبقاً';
        } else {
            $update_data = [
                'Teacher_ID' => $teacher_id,
                'Subject_ID' => $subject_id,
                'Class_ID' => $class_id,
                'Academic_Year' => $academic_year,
                'is_active' => $is_active
            ];
            
            if (updateAssignment($assignment_id, $update_data)) {
                $_SESSION['message'] = 'تم تحديث الإسناد بنجاح';
                logAct('update_assignment', 'تحديث إسناد');
                redirect('assignments.php');
            } else {
                $error = 'حدث خطأ أثناء التحديث';
            }
        }
    }
}

// ==========================================
// حذف إسناد
// ==========================================
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    
    if (deleteAssignment($id)) {
        $_SESSION['message'] = 'تم حذف الإسناد بنجاح';
        logAct('delete_assignment', 'حذف إسناد');
    } else {
        $_SESSION['error'] = 'لا يمكن حذف الإسناد لوجود جداول حصص مرتبطة به';
    }
    redirect('assignments.php');
}

// ==========================================
// نسخ إسنادات من معلم لآخر
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['copy_assignments'])) {
    $from_teacher = (int)$_POST['from_teacher'];
    $to_teacher = (int)$_POST['to_teacher'];
    $academic_year = clean($_POST['academic_year'] ?? (date('Y') . '-' . (date('Y')+1)));
    
    if ($from_teacher && $to_teacher) {
        // جلب إسنادات المعلم المصدر
        $source_assignments = assignmentsByTeacher($from_teacher);
        $copied = 0;
        $skipped = 0;
        
        foreach ($source_assignments as $ass) {
            // التحقق من عدم وجود الإسناد للمعلم الهدف
            $exists = dbVal("SELECT Assignment_ID FROM " . TBL_TEACHING_ASSIGNMENTS . " 
                            WHERE Teacher_ID = ? AND Subject_ID = ? AND Class_ID = ? AND Academic_Year = ?",
                            [$to_teacher, $ass['Subject_ID'], $ass['Class_ID'], $academic_year]);
            
            if (!$exists) {
                addAssignment([
                    'tid' => $to_teacher,
                    'sid' => $ass['Subject_ID'],
                    'cid' => $ass['Class_ID'],
                    'year' => $academic_year,
                    'active' => $ass['is_active']
                ]);
                $copied++;
            } else {
                $skipped++;
            }
        }
        
        $_SESSION['message'] = "تم نسخ $copied إسناد" . ($copied > 1 ? 'ًا' : '') . "، وتخطي $skipped مكرر";
        logAct('copy_assignments', "نسخ إسنادات من معلم $from_teacher إلى $to_teacher");
        redirect('assignments.php');
    }
}

// ==========================================
// تصدير CSV
// ==========================================
if (isset($_GET['export']) && $_GET['export'] == 'csv') {
    $assignments = allAssignments();
    $headers = ['Assignment_ID', 'المعلم', 'المادة', 'الفصل', 'العام الدراسي', 'الحالة'];
    $data = [];
    
    foreach ($assignments as $a) {
        $data[] = [
            $a['Assignment_ID'],
            $a['tname'],
            $a['subname'],
            $a['cname'] ?? $a['Class_ID'],
            $a['Academic_Year'] ?? (date('Y') . '-' . (date('Y')+1)),
            $a['is_active'] ? 'نشط' : 'غير نشط'
        ];
    }
    
    exportCSV($data, $headers, 'assignments_' . date('Y-m-d') . '.csv');
    exit();
}

// =============================================================================
// جلب البيانات للعرض
// =============================================================================

$assignments = allAssignments();
$teachers = allStaff();
$teachers_list = array_filter($teachers, fn($t) => $t['Primary_Role'] == 'teacher' || $t['Secondary_Role'] == 'teacher');
$subjects = allSubjects();
$classes = allClasses();

// إحصائيات
$total_assignments = count($assignments);
$active_assignments = count(array_filter($assignments, fn($a) => $a['is_active']));
$unique_teachers = count(array_unique(array_column($assignments, 'Teacher_ID')));
$unique_classes = count(array_unique(array_column($assignments, 'Class_ID')));

// تجميع الإسنادات لعرضها بشكل منظم
$grouped_assignments = [];
foreach ($assignments as $a) {
    $key = $a['Teacher_ID'] . '_' . $a['Subject_ID'] . '_' . ($a['Academic_Year'] ?? '');
    if (!isset($grouped_assignments[$key])) {
        $grouped_assignments[$key] = [
            'teacher_id' => $a['Teacher_ID'],
            'teacher_name' => $a['tname'],
            'subject_id' => $a['Subject_ID'],
            'subject_name' => $a['subname'],
            'academic_year' => $a['Academic_Year'] ?? '-',
            'is_active' => $a['is_active'],
            'classes' => [],
            'assignment_ids' => []
        ];
    }
    $grouped_assignments[$key]['classes'][] = $a['cname'] ?? $a['Class_ID'];
    $grouped_assignments[$key]['assignment_ids'][] = $a['Assignment_ID'];
}

// جلب بيانات الإسناد للتعديل
$edit_assignment = null;
if ($edit_id) {
    foreach ($assignments as $a) {
        if ($a['Assignment_ID'] == $edit_id) {
            $edit_assignment = $a;
            break;
        }
    }
    if (!$edit_assignment) {
        $error = 'الإسناد غير موجود';
        $edit_id = 0;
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
.assignments-container {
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
    border-bottom: 4px solid var(--accent);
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
    display: flex;
    gap: 15px;
    margin-bottom: 25px;
    flex-wrap: wrap;
    background: white;
    padding: 20px;
    border-radius: 10px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
}

.action-btn {
    background: #f8f9fa;
    padding: 10px 20px;
    border-radius: 5px;
    text-decoration: none;
    color: var(--dark);
    display: flex;
    align-items: center;
    gap: 5px;
    transition: all 0.3s;
    border: 1px solid var(--border);
}

.action-btn:hover {
    background: var(--primary);
    color: white;
    transform: translateY(-2px);
}

.filter-bar {
    display: flex;
    gap: 15px;
    margin-bottom: 25px;
    flex-wrap: wrap;
    align-items: center;
    background: white;
    padding: 15px 20px;
    border-radius: 10px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
}

.filter-bar select, .filter-bar input {
    padding: 8px 15px;
    border: 2px solid var(--border);
    border-radius: 5px;
    min-width: 150px;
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

.classes-multiselect {
    border: 2px solid var(--border);
    border-radius: 8px;
    padding: 10px;
    max-height: 200px;
    overflow-y: auto;
}

.class-checkbox {
    padding: 8px;
    margin: 3px 0;
    background: #f8f9fa;
    border-radius: 5px;
    transition: background 0.2s;
}

.class-checkbox:hover {
    background: #e2f0fd;
}

.class-checkbox input {
    margin-left: 10px;
}

.grouped-card {
    background: white;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 15px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    border-right: 4px solid var(--info);
    transition: transform 0.2s;
}

.grouped-card:hover {
    transform: translateX(-5px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.2);
}

.grouped-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 15px;
    padding-bottom: 10px;
    border-bottom: 1px solid var(--border);
}

.grouped-teacher {
    font-size: 1.2em;
    font-weight: bold;
    color: var(--primary);
}

.grouped-subject {
    background: var(--accent);
    color: var(--dark);
    padding: 3px 10px;
    border-radius: 20px;
    font-size: 0.9em;
}

.grouped-classes {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 15px;
}

.class-tag {
    background: #e2f0fd;
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 0.9em;
    display: inline-flex;
    align-items: center;
    gap: 5px;
}

.class-tag i {
    color: var(--info);
}

.grouped-actions {
    display: flex;
    gap: 10px;
    justify-content: flex-end;
}

.btn-icon {
    padding: 5px 10px;
    border-radius: 5px;
    text-decoration: none;
    font-size: 0.9em;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 3px;
}

.btn-edit {
    background: var(--warning);
    color: var(--dark);
}

.btn-delete {
    background: var(--danger);
    color: white;
}

.btn-view {
    background: var(--info);
    color: white;
}

.copy-form {
    background: #f8f9fa;
    border-radius: 8px;
    padding: 20px;
    margin-top: 20px;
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

.select-all {
    background: #f0f0f0;
    padding: 8px 12px;
    border-radius: 5px;
    margin-bottom: 10px;
    display: flex;
    align-items: center;
    gap: 10px;
}

.select-all:hover {
    background: #e0e0e0;
}
</style>

<div class="assignments-container">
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
        <div class="stat-card">
            <div class="stat-number"><?= $total_assignments ?></div>
            <div class="stat-label">إجمالي الإسنادات</div>
        </div>
        <div class="stat-card">
            <div class="stat-number" style="color: var(--success);"><?= $active_assignments ?></div>
            <div class="stat-label">إسنادات نشطة</div>
        </div>
        <div class="stat-card">
            <div class="stat-number" style="color: var(--info);"><?= $unique_teachers ?></div>
            <div class="stat-label">معلمين</div>
        </div>
        <div class="stat-card">
            <div class="stat-number" style="color: var(--warning);"><?= $unique_classes ?></div>
            <div class="stat-label">فصول مشمولة</div>
        </div>
    </div>

    <!-- ===== أزرار سريعة ===== -->
    <div class="quick-actions">
        <a href="?add=1" class="action-btn">
            <i class="fas fa-plus-circle"></i> إسناد جديد
        </a>
        <a href="#" onclick="showCopyForm()" class="action-btn">
            <i class="fas fa-copy"></i> نسخ إسنادات
        </a>
        <a href="?export=csv" class="action-btn">
            <i class="fas fa-download"></i> تصدير CSV
        </a>
    </div>

    <!-- ===== نموذج نسخ الإسنادات ===== -->
    <div id="copyForm" style="display: none;" class="copy-form">
        <h4 style="margin-bottom: 15px;">
            <i class="fas fa-copy"></i> نسخ الإسنادات من معلم لآخر
        </h4>
        <form method="POST" class="form-inline" style="display: flex; gap: 15px; align-items: center; flex-wrap: wrap;">
            <div style="flex: 1;">
                <label>من معلم:</label>
                <select name="from_teacher" required style="width: 100%; padding: 8px;">
                    <option value="">-- اختر المعلم المصدر --</option>
                    <?php foreach ($teachers_list as $t): ?>
                        <option value="<?= $t['User_ID'] ?>"><?= htmlspecialchars($t['Full_Name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="flex: 1;">
                <label>إلى معلم:</label>
                <select name="to_teacher" required style="width: 100%; padding: 8px;">
                    <option value="">-- اختر المعلم الهدف --</option>
                    <?php foreach ($teachers_list as $t): ?>
                        <option value="<?= $t['User_ID'] ?>"><?= htmlspecialchars($t['Full_Name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="flex: 1;">
                <label>العام الدراسي:</label>
                <input type="text" name="academic_year" value="<?= date('Y') . '-' . (date('Y')+1) ?>" style="width: 100%; padding: 8px;">
            </div>
            <div>
                <button type="submit" name="copy_assignments" class="btn btn-primary">نسخ</button>
                <button type="button" onclick="hideCopyForm()" class="btn btn-secondary">إلغاء</button>
            </div>
        </form>
    </div>

    <!-- ===== نموذج إسناد جديد (يدعم فصول متعددة) ===== -->
    <?php if (isset($_GET['add'])): ?>
        <div class="form-section">
            <h3>
                <i class="fas fa-plus-circle" style="color: var(--success);"></i>
                إسناد جديد (يمكن اختيار عدة فصول)
            </h3>
            
            <form method="POST">
                <div class="form-grid" style="grid-template-columns: 1fr 1fr;">
                    <div class="form-group">
                        <label>المعلم <span class="required">*</span></label>
                        <select name="teacher_id" required>
                            <option value="">-- اختر المعلم --</option>
                            <?php foreach ($teachers_list as $t): ?>
                                <option value="<?= $t['User_ID'] ?>"><?= htmlspecialchars($t['Full_Name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>المادة <span class="required">*</span></label>
                        <select name="subject_id" required>
                            <option value="">-- اختر المادة --</option>
                            <?php foreach ($subjects as $s): ?>
                                <option value="<?= $s['Subject_ID'] ?>"><?= htmlspecialchars($s['Subject_Name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>الفصول <span class="required">*</span> (يمكن اختيار أكثر من فصل)</label>
                    <div class="select-all">
                        <input type="checkbox" id="selectAllClasses" onclick="toggleSelectAll(this)">
                        <label for="selectAllClasses">تحديد الكل</label>
                    </div>
                    <div class="classes-multiselect">
                        <?php foreach ($classes as $class): ?>
                            <div class="class-checkbox">
                                <input type="checkbox" name="class_ids[]" value="<?= htmlspecialchars($class['Class_ID']) ?>" id="class_<?= $class['Class_ID'] ?>">
                                <label for="class_<?= $class['Class_ID'] ?>">
                                    <?= htmlspecialchars($class['Class_Name'] ?? $class['Class_ID']) ?>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <div class="form-grid" style="grid-template-columns: 1fr 1fr;">
                    <div class="form-group">
                        <label>العام الدراسي</label>
                        <input type="text" name="academic_year" value="<?= date('Y') . '-' . (date('Y')+1) ?>">
                    </div>
                    
                    <div class="form-group checkbox-group">
                        <label>
                            <input type="checkbox" name="is_active" checked>
                            <i class="fas fa-check-circle"></i> الإسناد نشط
                        </label>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="submit" name="save_assignment" class="btn btn-primary">
                        <i class="fas fa-save"></i> إضافة الإسنادات
                    </button>
                    
                    <a href="assignments.php" class="btn btn-secondary">
                        <i class="fas fa-times"></i> إلغاء
                    </a>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- ===== نموذج تعديل إسناد ===== -->
    <?php if ($edit_id && $edit_assignment): ?>
        <div class="form-section">
            <h3>
                <i class="fas fa-edit" style="color: var(--warning);"></i>
                تعديل الإسناد
            </h3>
            
            <form method="POST">
                <input type="hidden" name="assignment_id" value="<?= $edit_assignment['Assignment_ID'] ?>">
                
                <div class="form-grid" style="grid-template-columns: 1fr 1fr;">
                    <div class="form-group">
                        <label>المعلم <span class="required">*</span></label>
                        <select name="teacher_id" required>
                            <option value="">-- اختر المعلم --</option>
                            <?php foreach ($teachers_list as $t): ?>
                                <option value="<?= $t['User_ID'] ?>" 
                                    <?= $edit_assignment['Teacher_ID'] == $t['User_ID'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($t['Full_Name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>المادة <span class="required">*</span></label>
                        <select name="subject_id" required>
                            <option value="">-- اختر المادة --</option>
                            <?php foreach ($subjects as $s): ?>
                                <option value="<?= $s['Subject_ID'] ?>" 
                                    <?= $edit_assignment['Subject_ID'] == $s['Subject_ID'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($s['Subject_Name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>الفصل <span class="required">*</span></label>
                    <select name="class_id" required>
                        <option value="">-- اختر الفصل --</option>
                        <?php foreach ($classes as $class): ?>
                            <option value="<?= htmlspecialchars($class['Class_ID']) ?>" 
                                <?= $edit_assignment['Class_ID'] == $class['Class_ID'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($class['Class_Name'] ?? $class['Class_ID']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-grid" style="grid-template-columns: 1fr 1fr;">
                    <div class="form-group">
                        <label>العام الدراسي</label>
                        <input type="text" name="academic_year" value="<?= htmlspecialchars($edit_assignment['Academic_Year'] ?? (date('Y') . '-' . (date('Y')+1))) ?>">
                    </div>
                    
                    <div class="form-group checkbox-group">
                        <label>
                            <input type="checkbox" name="is_active" <?= $edit_assignment['is_active'] ? 'checked' : '' ?>>
                            <i class="fas fa-check-circle"></i> الإسناد نشط
                        </label>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="submit" name="update_assignment" class="btn btn-primary">
                        <i class="fas fa-save"></i> تحديث الإسناد
                    </button>
                    
                    <a href="assignments.php" class="btn btn-secondary">
                        <i class="fas fa-times"></i> إلغاء
                    </a>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- ===== قائمة الإسنادات المجمعة ===== -->
    <div class="card">
        <h2>
            <i class="fas fa-list"></i>
            قائمة الإسنادات (<?= $total_assignments ?> إسناد - <?= count($grouped_assignments) ?> مجموعة)
        </h2>
        
        <!-- فلتر -->
        <div class="filter-bar">
            <select id="teacherFilter" onchange="filterByTeacher()">
                <option value="">جميع المعلمين</option>
                <?php foreach ($teachers_list as $t): ?>
                    <option value="<?= $t['User_ID'] ?>"><?= htmlspecialchars($t['Full_Name']) ?></option>
                <?php endforeach; ?>
            </select>
            
            <select id="subjectFilter" onchange="filterBySubject()">
                <option value="">جميع المواد</option>
                <?php foreach ($subjects as $s): ?>
                    <option value="<?= $s['Subject_ID'] ?>"><?= htmlspecialchars($s['Subject_Name']) ?></option>
                <?php endforeach; ?>
            </select>
            
            <input type="text" id="searchInput" placeholder="🔍 بحث..." onkeyup="searchTable()">
        </div>
        
        <?php if (empty($grouped_assignments)): ?>
            <div class="empty-state">
                <i class="fas fa-tasks"></i>
                <h3>لا توجد إسنادات</h3>
                <p>قم بإضافة إسنادات جديدة للمعلمين</p>
                <a href="?add=1" class="btn btn-primary">إضافة إسناد جديد</a>
            </div>
        <?php else: ?>
            <div id="assignmentsList">
                <?php foreach ($grouped_assignments as $key => $group): ?>
                    <div class="grouped-card" 
                         data-teacher="<?= $group['teacher_id'] ?>" 
                         data-subject="<?= $group['subject_id'] ?>">
                        <div class="grouped-header">
                            <div>
                                <span class="grouped-teacher">
                                    <i class="fas fa-chalkboard-teacher"></i> <?= htmlspecialchars($group['teacher_name']) ?>
                                </span>
                                <span class="grouped-subject">
                                    <i class="fas fa-book"></i> <?= htmlspecialchars($group['subject_name']) ?>
                                </span>
                            </div>
                            <div>
                                <span class="badge <?= $group['is_active'] ? 'badge-success' : 'badge-secondary' ?>">
                                    <?= $group['is_active'] ? 'نشط' : 'غير نشط' ?>
                                </span>
                                <span class="badge badge-info"><?= count($group['classes']) ?> فصول</span>
                            </div>
                        </div>
                        
                        <div class="grouped-classes">
                            <?php foreach ($group['classes'] as $class): ?>
                                <span class="class-tag">
                                    <i class="fas fa-door-open"></i> <?= htmlspecialchars($class) ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                        
                        <div class="grouped-actions">
                            <?php foreach ($group['assignment_ids'] as $aid): ?>
                                <a href="?edit=<?= $aid ?>" class="btn-icon btn-edit" title="تعديل">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <a href="?delete=<?= $aid ?>" class="btn-icon btn-delete" 
                                   onclick="return confirm('هل أنت متأكد من حذف هذا الإسناد؟')" title="حذف">
                                    <i class="fas fa-trash"></i>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
function toggleSelectAll(source) {
    const checkboxes = document.querySelectorAll('input[name="class_ids[]"]');
    checkboxes.forEach(cb => cb.checked = source.checked);
}

function showCopyForm() {
    document.getElementById('copyForm').style.display = 'block';
    document.getElementById('copyForm').scrollIntoView({ behavior: 'smooth' });
}

function hideCopyForm() {
    document.getElementById('copyForm').style.display = 'none';
}

function filterByTeacher() {
    const teacher = document.getElementById('teacherFilter').value;
    const cards = document.querySelectorAll('.grouped-card');
    
    cards.forEach(card => {
        if (!teacher || card.dataset.teacher === teacher) {
            card.style.display = 'block';
        } else {
            card.style.display = 'none';
        }
    });
}

function filterBySubject() {
    const subject = document.getElementById('subjectFilter').value;
    const cards = document.querySelectorAll('.grouped-card');
    
    cards.forEach(card => {
        if (!subject || card.dataset.subject === subject) {
            card.style.display = 'block';
        } else {
            card.style.display = 'none';
        }
    });
}

function searchTable() {
    const input = document.getElementById('searchInput');
    const filter = input.value.toLowerCase();
    const cards = document.querySelectorAll('.grouped-card');
    
    cards.forEach(card => {
        const text = card.textContent.toLowerCase();
        card.style.display = text.includes(filter) ? 'block' : 'none';
    });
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