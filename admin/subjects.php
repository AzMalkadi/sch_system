<?php
/**
 * إدارة المواد الدراسية - Subjects Management
 * الإصدار: 7.3 (نسخة كاملة مع جميع العمليات)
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

$page_title = 'إدارة المواد';
$section_title = 'المواد';

// =============================================================================
// معالجة العمليات (Logic)
// =============================================================================

$message = '';
$error = '';
$edit_id = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;

// ==========================================
// إضافة مادة جديدة
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_subject'])) {
    $data = [
        'name' => clean($_POST['subject_name']),
        'code' => clean($_POST['subject_code'] ?? ''),
        'dept' => clean($_POST['department'] ?? ''),
        'active' => isset($_POST['is_active']) ? 1 : 0
    ];
    
    if (empty($data['name'])) {
        $error = 'اسم المادة مطلوب';
    } else {
        if ($edit_id) {
            // تحديث
            if (updateSubject($edit_id, [
                'Subject_Name' => $data['name'],
                'Subject_Code' => $data['code'],
                'Department' => $data['dept'],
                'is_active' => $data['active']
            ])) {
                $_SESSION['message'] = 'تم تحديث المادة بنجاح';
                logAct('update_subject', 'تحديث مادة: ' . $data['name']);
                redirect('subjects.php');
            } else {
                $error = 'حدث خطأ أثناء التحديث';
            }
        } else {
            // إضافة
            $new_id = addSubject($data);
            if ($new_id) {
                $_SESSION['message'] = 'تم إضافة المادة بنجاح';
                logAct('add_subject', 'إضافة مادة: ' . $data['name']);
                redirect('subjects.php');
            } else {
                $error = 'حدث خطأ أثناء الإضافة';
            }
        }
    }
}

// ==========================================
// حذف مادة
// ==========================================
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    
    if (deleteSubject($id)) {
        $_SESSION['message'] = 'تم حذف المادة بنجاح';
        logAct('delete_subject', 'حذف مادة');
        redirect('subjects.php');
    } else {
        $error = 'حدث خطأ أثناء الحذف';
    }
}

// ==========================================
// تصدير CSV
// ==========================================
if (isset($_GET['export']) && $_GET['export'] == 'csv') {
    $subjects = allSubjects();
    $headers = ['Subject_ID', 'Subject_Name', 'Subject_Code', 'Department', 'is_active'];
    $data = [];
    
    foreach ($subjects as $s) {
        $data[] = [
            $s['Subject_ID'],
            $s['Subject_Name'],
            $s['Subject_Code'] ?? '',
            $s['Department'] ?? '',
            $s['is_active'] ?? 1
        ];
    }
    
    exportCSV($data, $headers, 'subjects_' . date('Y-m-d') . '.csv');
    exit();
}

// ==========================================
// تحميل نموذج CSV
// ==========================================
if (isset($_GET['template']) && $_GET['template'] == 'csv') {
    $headers = ['Subject_ID', 'Subject_Name', 'Subject_Code', 'Department', 'is_active'];
    $samples = [
        ['', 'الرياضيات', 'MATH101', 'علمي', '1'],
        ['', 'الفيزياء', 'PHY101', 'علمي', '1'],
        ['', 'الكيمياء', 'CHEM101', 'علمي', '1'],
        ['', 'اللغة العربية', 'ARB101', 'أدبي', '1'],
        ['', 'اللغة الإنجليزية', 'ENG101', 'أدبي', '1'],
    ];
    exportCSV($samples, $headers, 'subjects_template.csv');
    exit();
}

// ==========================================
// استيراد CSV
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['import_csv'])) {
    if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] == 0) {
        $file = $_FILES['csv_file']['tmp_name'];
        $handle = fopen($file, 'r');
        fgetcsv($handle); // تخطي الرؤوس
        $imported = 0; $updated = 0; $failed = 0; $errors = [];
        $row = 1;
        
        while (($data = fgetcsv($handle)) !== FALSE) {
            $row++;
            try {
                $data = array_map('trim', $data);
                $subject_id = !empty($data[0]) ? (int)$data[0] : null;
                $subject_name = $data[1] ?? '';
                $subject_code = $data[2] ?? '';
                $department = $data[3] ?? '';
                $is_active = in_array(strtolower($data[4] ?? '1'), ['1', 'نشط', 'true', 'yes', 'نعم']) ? 1 : 0;
                
                if (empty($subject_name)) {
                    $failed++; $errors[] = "سطر $row: اسم المادة فارغ"; continue;
                }
                
                if ($subject_id) {
                    // تحديث
                    $exists = subjectById($subject_id);
                    if ($exists) {
                        $ok = updateSubject($subject_id, [
                            'Subject_Name' => $subject_name,
                            'Subject_Code' => $subject_code,
                            'Department' => $department,
                            'is_active' => $is_active
                        ]);
                        if ($ok) $updated++;
                        else { $failed++; $errors[] = "سطر $row: فشل التحديث"; }
                    } else {
                        $failed++; $errors[] = "سطر $row: معرف المادة غير موجود"; continue;
                    }
                } else {
                    // إضافة
                    $ok = addSubject([
                        'name' => $subject_name,
                        'code' => $subject_code,
                        'dept' => $department,
                        'active' => $is_active
                    ]);
                    if ($ok) $imported++;
                    else { $failed++; $errors[] = "سطر $row: فشل الإضافة"; }
                }
            } catch (Exception $e) {
                $failed++; $errors[] = "سطر $row: " . $e->getMessage();
            }
        }
        fclose($handle);
        
        $message = "تم استيراد $imported مادة جديدة، تحديث $updated، فشل $failed";
        if (!empty($errors)) {
            $error = implode('<br>', array_slice($errors, 0, 5));
        }
    } else {
        $error = 'الرجاء اختيار ملف CSV صحيح';
    }
}

// =============================================================================
// جلب البيانات للعرض
// =============================================================================

$subjects = allSubjects();

// جلب إحصائيات إضافية (عدد الحصص لكل مادة)
foreach ($subjects as &$subject) {
    $subject['lessons_count'] = dbVal("SELECT COUNT(*) FROM " . TBL_TEACHING_ASSIGNMENTS . " WHERE Subject_ID = ?", [$subject['Subject_ID']]);
}

// جلب بيانات المادة للتعديل
$edit_subject = null;
if ($edit_id) {
    $edit_subject = subjectById($edit_id);
    if (!$edit_subject) {
        $error = 'المادة غير موجودة';
        $edit_id = 0;
    }
}

// معالجة الرسائل
$message = $_SESSION['message'] ?? $message;
$error = $_SESSION['error'] ?? $error;
unset($_SESSION['message'], $_SESSION['error']);

// =============================================================================
// UI - العرض
// =============================================================================

include '../includes/header.php';
?>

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

    <!-- ===== إحصائيات سريعة ===== -->
    <div class="stats-grid">
        <div class="stat-card">
            <i class="fas fa-book" style="font-size: 2.5em; color: var(--accent);"></i>
            <h3><?= count($subjects) ?></h3>
            <p>إجمالي المواد</p>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-check-circle" style="font-size: 2.5em; color: var(--success);"></i>
            <h3><?= count(array_filter($subjects, fn($s) => $s['is_active'])) ?></h3>
            <p>مواد نشطة</p>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-flask" style="font-size: 2.5em; color: var(--info);"></i>
            <h3><?= count(array_filter($subjects, fn($s) => $s['Department'] == 'علمي')) ?></h3>
            <p>مواد علمية</p>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-feather" style="font-size: 2.5em; color: var(--warning);"></i>
            <h3><?= count(array_filter($subjects, fn($s) => $s['Department'] == 'أدبي')) ?></h3>
            <p>مواد أدبية</p>
        </div>
    </div>

    <!-- ===== شريط الإجراءات ===== -->
    <div class="action-bar">
        <div class="action-buttons">
            <a href="?export=csv" class="btn btn-success">
                <i class="fas fa-download"></i> تصدير CSV
            </a>
            <a href="?template=csv" class="btn btn-info">
                <i class="fas fa-file-csv"></i> نموذج CSV
            </a>
            <button onclick="showImportForm()" class="btn btn-warning">
                <i class="fas fa-upload"></i> استيراد CSV
            </button>
            <a href="?add=1" class="btn btn-primary">
                <i class="fas fa-plus-circle"></i> إضافة مادة
            </a>
        </div>
        
        <div class="filter-bar">
            <input type="text" id="searchInput" class="search-box" 
                   placeholder="🔍 بحث عن مادة..." onkeyup="searchTable()">
        </div>
    </div>

    <!-- ===== نموذج استيراد CSV ===== -->
    <div id="importForm" style="display: none;">
        <div class="card">
            <h3><i class="fas fa-file-import"></i> استيراد مواد من ملف CSV</h3>
            <form method="POST" enctype="multipart/form-data">
                <div class="form-group">
                    <input type="file" name="csv_file" accept=".csv" required>
                </div>
                <div class="form-actions">
                    <button type="submit" name="import_csv" class="btn btn-success">
                        <i class="fas fa-upload"></i> استيراد
                    </button>
                    <button type="button" onclick="hideImportForm()" class="btn btn-secondary">
                        <i class="fas fa-times"></i> إلغاء
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ===== نموذج إضافة/تعديل مادة ===== -->
    <?php if (isset($_GET['add']) || $edit_id): ?>
        <div class="card">
            <h2>
                <i class="fas fa-<?= $edit_id ? 'edit' : 'book' ?>"></i>
                <?= $edit_id ? 'تعديل بيانات المادة' : 'إضافة مادة جديدة' ?>
            </h2>
            
            <form method="POST">
                <div class="form-grid">
                    <!-- اسم المادة -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-font"></i>
                            اسم المادة <span class="required">*</span>
                        </label>
                        <input type="text" name="subject_name" required 
                               value="<?= htmlspecialchars($edit_subject['Subject_Name'] ?? '') ?>">
                    </div>
                    
                    <!-- رمز المادة -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-code"></i>
                            رمز المادة
                        </label>
                        <input type="text" name="subject_code" 
                               value="<?= htmlspecialchars($edit_subject['Subject_Code'] ?? '') ?>"
                               placeholder="مثال: MATH101">
                    </div>
                    
                    <!-- القسم -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-layer-group"></i>
                            القسم
                        </label>
                        <select name="department">
                            <option value="">-- اختر --</option>
                            <option value="علمي" <?= ($edit_subject['Department'] ?? '') == 'علمي' ? 'selected' : '' ?>>علمي</option>
                            <option value="أدبي" <?= ($edit_subject['Department'] ?? '') == 'أدبي' ? 'selected' : '' ?>>أدبي</option>
                            <option value="شرعي" <?= ($edit_subject['Department'] ?? '') == 'شرعي' ? 'selected' : '' ?>>شرعي</option>
                        </select>
                    </div>
                    
                    <!-- الحالة -->
                    <div class="form-group checkbox-group">
                        <label>
                            <input type="checkbox" name="is_active" 
                                   <?= !isset($edit_subject) || $edit_subject['is_active'] ? 'checked' : '' ?>>
                            <i class="fas fa-check-circle"></i>
                            المادة نشطة
                        </label>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="submit" name="save_subject" class="btn btn-primary">
                        <i class="fas fa-save"></i> 
                        <?= $edit_id ? 'تحديث البيانات' : 'إضافة المادة' ?>
                    </button>
                    
                    <a href="subjects.php" class="btn btn-secondary">
                        <i class="fas fa-times"></i> إلغاء
                    </a>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- ===== قائمة المواد ===== -->
    <div class="card">
        <h2>
            <i class="fas fa-list"></i>
            قائمة المواد (<?= count($subjects) ?>)
        </h2>
        
        <?php if (empty($subjects)): ?>
            <div class="empty-state">
                <i class="fas fa-book-open"></i>
                <p>لا توجد مواد مضافة بعد</p>
                <a href="?add=1" class="btn btn-primary">إضافة مادة جديدة</a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table id="subjectsTable">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>اسم المادة</th>
                            <th>الرمز</th>
                            <th>القسم</th>
                            <th>عدد الحصص</th>
                            <th>الحالة</th>
                            <th>إجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($subjects as $index => $s): ?>
                            <tr>
                                <td><?= $index + 1 ?></td>
                                <td>
                                    <strong><?= htmlspecialchars($s['Subject_Name']) ?></strong>
                                </td>
                                <td>
                                    <?php if ($s['Subject_Code']): ?>
                                        <span class="code-badge"><?= htmlspecialchars($s['Subject_Code']) ?></span>
                                    <?php else: ?>
                                        <span style="color: #999;">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($s['Department']): ?>
                                        <span class="dept-badge dept-<?= $s['Department'] ?>">
                                            <?= htmlspecialchars($s['Department']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span style="color: #999;">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge badge-info">
                                        <i class="fas fa-clock"></i> <?= $s['lessons_count'] ?? 0 ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($s['is_active']): ?>
                                        <span class="badge-success">
                                            <i class="fas fa-check-circle"></i> نشط
                                        </span>
                                    <?php else: ?>
                                        <span class="badge-danger">
                                            <i class="fas fa-times-circle"></i> غير نشط
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="actions">
                                    <a href="?edit=<?= $s['Subject_ID'] ?>" class="btn-icon btn-edit" title="تعديل">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    
                                    <a href="?delete=<?= $s['Subject_ID'] ?>" class="btn-icon btn-delete" 
                                       onclick="return confirm('هل أنت متأكد من حذف هذه المادة؟\nلن يمكن حذفها إذا كانت مرتبطة بحصص')" 
                                       title="حذف">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                    
                                    <a href="assignments.php?subject=<?= $s['Subject_ID'] ?>" 
                                       class="btn-icon btn-view" title="عرض التوزيعات">
                                        <i class="fas fa-tasks"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<style>
.code-badge {
    background: var(--primary);
    color: white;
    padding: 3px 8px;
    border-radius: 12px;
    font-size: 0.85em;
    font-family: monospace;
}

.dept-badge {
    display: inline-block;
    padding: 3px 10px;
    border-radius: 12px;
    font-size: 0.85em;
    font-weight: bold;
}

.dept-علمي {
    background: #cce5ff;
    color: #004085;
}

.dept-أدبي {
    background: #d4edda;
    color: #155724;
}

.dept-شرعي {
    background: #fff3cd;
    color: #856404;
}

.btn-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    border-radius: 6px;
    color: white;
    text-decoration: none;
    margin: 0 2px;
    transition: all 0.2s;
}

.btn-icon:hover {
    transform: translateY(-2px);
}

.btn-edit { background: var(--warning); color: var(--dark); }
.btn-delete { background: var(--danger); }
.btn-view { background: var(--info); }

.empty-state {
    text-align: center;
    padding: 50px;
    color: #999;
}

.empty-state i {
    font-size: 4em;
    margin-bottom: 20px;
}

.required {
    color: var(--danger);
    margin-right: 3px;
}
</style>

<script>
function showImportForm() {
    document.getElementById('importForm').style.display = 'block';
    document.getElementById('importForm').scrollIntoView({ behavior: 'smooth' });
}

function hideImportForm() {
    document.getElementById('importForm').style.display = 'none';
}

function searchTable() {
    let input = document.getElementById('searchInput');
    let filter = input.value.toLowerCase();
    let table = document.getElementById('subjectsTable');
    let rows = table.getElementsByTagName('tr');
    
    for (let i = 1; i < rows.length; i++) {
        let cells = rows[i].getElementsByTagName('td');
        let found = false;
        
        for (let j = 0; j < cells.length - 1; j++) {
            let cell = cells[j];
            if (cell) {
                let text = cell.textContent || cell.innerText;
                if (text.toLowerCase().indexOf(filter) > -1) {
                    found = true;
                    break;
                }
            }
        }
        
        rows[i].style.display = found ? '' : 'none';
    }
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