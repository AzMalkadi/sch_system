<?php
/**
 * إدارة الفصول الدراسية - Classes Management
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
$page_title = 'إدارة الفصول';
$section_title = 'الفصول';

// =============================================================================
// معالجة العمليات (Logic)
// =============================================================================

$message = '';
$error = '';
$edit_id = isset($_GET['edit']) ? $_GET['edit'] : '';

// ==========================================
// إضافة فصل جديد
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_class'])) {
    $class_id = clean($_POST['class_id']);
    $class_name = clean($_POST['class_name']);
    $grade_level = clean($_POST['grade_level'] ?? '');
    $level_id = (int)($_POST['level_id'] ?? 3);
    $class_leader_id = !empty($_POST['class_leader_id']) ? (int)$_POST['class_leader_id'] : null;
    $room_number = clean($_POST['room_number'] ?? '');
    $capacity = (int)($_POST['capacity'] ?? 30);
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    
    if (empty($class_id) || empty($class_name)) {
        $error = 'معرف الفصل واسم الفصل مطلوبان';
    } else {
        if ($edit_id) {
            // تحديث فصل موجود
            $data = [
                'Class_Name' => $class_name,
                'Grade_Level' => $grade_level,
                'Level_ID' => $level_id,
                'Class_Leader_ID' => $class_leader_id,
                'Room_Number' => $room_number,
                'Capacity' => $capacity,
                'is_active' => $is_active
            ];
            
            if (updateClass($edit_id, $data)) {
                $_SESSION['message'] = 'تم تحديث بيانات الفصل بنجاح';
                logAct('update_class', 'تحديث فصل: ' . $class_name);
                redirect('classes.php');
            } else {
                $error = 'حدث خطأ أثناء التحديث';
            }
        } else {
            // إضافة فصل جديد
            $result = addClass($class_id, $class_name, $level_id);
            if ($result) {
                // تحديث الحقول الإضافية
                $data = [];
                if (!empty($grade_level)) $data['Grade_Level'] = $grade_level;
                if ($class_leader_id) $data['Class_Leader_ID'] = $class_leader_id;
                if (!empty($room_number)) $data['Room_Number'] = $room_number;
                if ($capacity != 30) $data['Capacity'] = $capacity;
                if (!$is_active) $data['is_active'] = 0;
                
                if (!empty($data)) {
                    updateClass($class_id, $data);
                }
                
                $_SESSION['message'] = 'تم إضافة الفصل بنجاح';
                logAct('add_class', 'إضافة فصل: ' . $class_name . ' (' . $class_id . ')');
                redirect('classes.php');
            } else {
                $error = 'حدث خطأ أثناء الإضافة. تأكد من أن معرف الفصل غير مكرر';
            }
        }
    }
}

// ==========================================
// حذف فصل
// ==========================================
if (isset($_GET['delete']) && !empty($_GET['delete'])) {
    $class_id = $_GET['delete'];
    
    if (deleteClass($class_id)) {
        $_SESSION['message'] = 'تم حذف الفصل بنجاح';
        logAct('delete_class', 'حذف فصل: ' . $class_id);
        redirect('classes.php');
    } else {
        $error = 'لا يمكن حذف الفصل لوجود طلاب مسجلين فيه';
    }
}

// ==========================================
// تصدير CSV
// ==========================================
if (isset($_GET['export']) && $_GET['export'] == 'csv') {
    $classes = allClasses();
    $headers = ['Class_ID', 'Class_Name', 'Grade_Level', 'Level_ID', 'Class_Leader_ID', 'Room_Number', 'Capacity', 'is_active'];
    $data = [];
    
    foreach ($classes as $c) {
        $data[] = [
            $c['Class_ID'],
            $c['Class_Name'],
            $c['Grade_Level'] ?? '',
            $c['Level_ID'] ?? 3,
            $c['Class_Leader_ID'] ?? '',
            $c['Room_Number'] ?? '',
            $c['Capacity'] ?? 30,
            $c['is_active'] ?? 1
        ];
    }
    
    exportCSV($data, $headers, 'classes_' . date('Y-m-d') . '.csv');
    exit();
}

// ==========================================
// تحميل نموذج CSV
// ==========================================
if (isset($_GET['template']) && $_GET['template'] == 'csv') {
    $headers = ['Class_ID', 'Class_Name', 'Grade_Level', 'Level_ID', 'Class_Leader_ID', 'Room_Number', 'Capacity', 'is_active'];
    $samples = [
        ['1a', 'الأول ثانوي أ', 'أول ثانوي', '3', '', 'B101', '30', '1'],
        ['1b', 'الأول ثانوي ب', 'أول ثانوي', '3', '', 'B102', '30', '1'],
        ['2a', 'الثاني ثانوي أ', 'ثاني ثانوي', '3', '', 'B201', '30', '1'],
    ];
    exportCSV($samples, $headers, 'classes_template.csv');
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
                $class_id = $data[0] ?? '';
                $class_name = $data[1] ?? '';
                $grade_level = $data[2] ?? '';
                $level_id = (int)($data[3] ?? 3);
                $leader_id = !empty($data[4]) ? (int)$data[4] : null;
                $room = $data[5] ?? '';
                $capacity = (int)($data[6] ?? 30);
                $is_active = in_array(strtolower($data[7] ?? '1'), ['1', 'نشط', 'true', 'yes', 'نعم']) ? 1 : 0;
                
                if (empty($class_id) || empty($class_name)) {
                    $failed++; $errors[] = "سطر $row: معرف أو اسم فصل فارغ"; continue;
                }
                
                $exists = classById($class_id);
                
                if ($exists) {
                    // تحديث
                    $update_data = [
                        'Class_Name' => $class_name,
                        'Grade_Level' => $grade_level,
                        'Level_ID' => $level_id,
                        'Class_Leader_ID' => $leader_id,
                        'Room_Number' => $room,
                        'Capacity' => $capacity,
                        'is_active' => $is_active
                    ];
                    if (updateClass($class_id, $update_data)) $updated++;
                    else { $failed++; $errors[] = "سطر $row: فشل التحديث"; }
                } else {
                    // إضافة
                    if (addClass($class_id, $class_name, $level_id)) {
                        // تحديث الحقول الإضافية
                        $update_data = [];
                        if (!empty($grade_level)) $update_data['Grade_Level'] = $grade_level;
                        if ($leader_id) $update_data['Class_Leader_ID'] = $leader_id;
                        if (!empty($room)) $update_data['Room_Number'] = $room;
                        if ($capacity != 30) $update_data['Capacity'] = $capacity;
                        if (!$is_active) $update_data['is_active'] = 0;
                        
                        if (!empty($update_data)) {
                            updateClass($class_id, $update_data);
                        }
                        $imported++;
                    } else {
                        $failed++; $errors[] = "سطر $row: فشل الإضافة";
                    }
                }
            } catch (Exception $e) {
                $failed++; $errors[] = "سطر $row: " . $e->getMessage();
            }
        }
        fclose($handle);
        
        $message = "تم استيراد $imported فصل جديد، تحديث $updated، فشل $failed";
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

$classes = allClasses();
$classes_stats = classStats();
$teachers = allStaff(); // لاختيار رائد الفصل

// جلب بيانات الفصل للتعديل
$edit_class = null;
if ($edit_id) {
    $edit_class = classById($edit_id);
    if (!$edit_class) {
        $error = 'الفصل غير موجود';
        $edit_id = '';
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
            <i class="fas fa-door-open" style="font-size: 2.5em; color: var(--accent);"></i>
            <h3><?= count($classes) ?></h3>
            <p>إجمالي الفصول</p>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-user-graduate" style="font-size: 2.5em; color: var(--info);"></i>
            <h3><?= array_sum(array_column($classes_stats, 'total')) ?></h3>
            <p>إجمالي الطلاب</p>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-user-check" style="font-size: 2.5em; color: var(--success);"></i>
            <h3><?= array_sum(array_column($classes_stats, 'active')) ?></h3>
            <p>طلاب نشطين</p>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-chalkboard-teacher" style="font-size: 2.5em; color: var(--warning);"></i>
            <h3><?= array_sum(array_column($classes_stats, 'teachers')) ?></h3>
            <p>المعلمين الموزعين</p>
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
                <i class="fas fa-plus-circle"></i> إضافة فصل
            </a>
        </div>
        
        <div class="filter-bar">
            <input type="text" id="searchInput" class="search-box" 
                   placeholder="🔍 بحث عن فصل..." onkeyup="searchTable()">
        </div>
    </div>

    <!-- ===== نموذج استيراد CSV ===== -->
    <div id="importForm" style="display: none;">
        <div class="card">
            <h3><i class="fas fa-file-import"></i> استيراد فصول من ملف CSV</h3>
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

    <!-- ===== نموذج إضافة/تعديل فصل ===== -->
    <?php if (isset($_GET['add']) || $edit_id): ?>
        <div class="card">
            <h2>
                <i class="fas fa-<?= $edit_id ? 'edit' : 'door-open' ?>"></i>
                <?= $edit_id ? 'تعديل بيانات الفصل' : 'إضافة فصل جديد' ?>
            </h2>
            
            <?php if (!$edit_id): ?>
                <div class="info-message">
                    <i class="fas fa-info-circle"></i>
                    معرف الفصل يجب أن يكون فريداً ويمكن أن يكون نصوصاً مثل: 1a, 1b, 2a, 3c
                </div>
            <?php endif; ?>
            
            <form method="POST">
                <div class="form-grid">
                    <!-- معرف الفصل -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-id-card"></i>
                            معرف الفصل <span class="required">*</span>
                        </label>
                        <input type="text" name="class_id" 
                               value="<?= htmlspecialchars($edit_class['Class_ID'] ?? '') ?>" 
                               placeholder="مثال: 1a, 2b, 3c"
                               <?= $edit_id ? 'readonly' : 'required' ?>>
                    </div>
                    
                    <!-- اسم الفصل -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-font"></i>
                            اسم الفصل <span class="required">*</span>
                        </label>
                        <input type="text" name="class_name" required 
                               value="<?= htmlspecialchars($edit_class['Class_Name'] ?? '') ?>"
                               placeholder="مثال: الأول ثانوي أ">
                    </div>
                    
                    <!-- المستوى الدراسي -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-layer-group"></i>
                            المستوى الدراسي
                        </label>
                        <input type="text" name="grade_level" 
                               value="<?= htmlspecialchars($edit_class['Grade_Level'] ?? '') ?>"
                               placeholder="مثال: أول ثانوي">
                    </div>
                    
                    <!-- المرحلة -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-school"></i>
                            المرحلة
                        </label>
                        <select name="level_id">
                            <option value="1" <?= ($edit_class['Level_ID'] ?? '') == 1 ? 'selected' : '' ?>>ابتدائي</option>
                            <option value="2" <?= ($edit_class['Level_ID'] ?? '') == 2 ? 'selected' : '' ?>>متوسط</option>
                            <option value="3" <?= ($edit_class['Level_ID'] ?? '') == 3 ? 'selected' : '' ?>>ثانوي</option>
                        </select>
                    </div>
                    
                    <!-- رائد الفصل -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-user-tie"></i>
                            رائد الفصل
                        </label>
                        <select name="class_leader_id">
                            <option value="">-- اختر رائد الفصل --</option>
                            <?php foreach ($teachers as $teacher): ?>
                                <?php if ($teacher['Primary_Role'] == 'teacher'): ?>
                                    <option value="<?= $teacher['User_ID'] ?>" 
                                        <?= ($edit_class['Class_Leader_ID'] ?? '') == $teacher['User_ID'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($teacher['Full_Name']) ?>
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <!-- رقم القاعة -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-door-open"></i>
                            رقم القاعة
                        </label>
                        <input type="text" name="room_number" 
                               value="<?= htmlspecialchars($edit_class['Room_Number'] ?? '') ?>"
                               placeholder="مثال: B203">
                    </div>
                    
                    <!-- السعة -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-users"></i>
                            السعة
                        </label>
                        <input type="number" name="capacity" 
                               value="<?= $edit_class['Capacity'] ?? 30 ?>" 
                               min="1" max="50">
                    </div>
                    
                    <!-- الحالة -->
                    <div class="form-group checkbox-group">
                        <label>
                            <input type="checkbox" name="is_active" 
                                   <?= !isset($edit_class) || $edit_class['is_active'] ? 'checked' : '' ?>>
                            <i class="fas fa-check-circle"></i>
                            الفصل نشط
                        </label>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="submit" name="save_class" class="btn btn-primary">
                        <i class="fas fa-save"></i> 
                        <?= $edit_id ? 'تحديث البيانات' : 'إضافة الفصل' ?>
                    </button>
                    
                    <a href="classes.php" class="btn btn-secondary">
                        <i class="fas fa-times"></i> إلغاء
                    </a>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- ===== قائمة الفصول ===== -->
    <div class="card">
        <h2>
            <i class="fas fa-list"></i>
            قائمة الفصول (<?= count($classes) ?>)
        </h2>
        
        <?php if (empty($classes)): ?>
            <div class="empty-state">
                <i class="fas fa-door-open"></i>
                <p>لا توجد فصول مضافة بعد</p>
                <a href="?add=1" class="btn btn-primary">إضافة فصل جديد</a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table id="classesTable">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>معرف الفصل</th>
                            <th>اسم الفصل</th>
                            <th>المستوى</th>
                            <th>المرحلة</th>
                            <th>رائد الفصل</th>
                            <th>القاعة</th>
                            <th>السعة</th>
                            <th>عدد الطلاب</th>
                            <th>الحالة</th>
                            <th>إجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $stats_map = [];
                        foreach ($classes_stats as $stat) {
                            $stats_map[$stat['Class_ID']] = $stat;
                        }
                        
                        foreach ($classes as $index => $c): 
                            $stat = $stats_map[$c['Class_ID']] ?? ['total'=>0, 'active'=>0];
                            $leader = $c['Class_Leader_ID'] ? userById($c['Class_Leader_ID']) : null;
                        ?>
                            <tr>
                                <td><?= $index + 1 ?></td>
                                <td>
                                    <span class="class-id-badge"><?= htmlspecialchars($c['Class_ID']) ?></span>
                                </td>
                                <td><?= htmlspecialchars($c['Class_Name']) ?></td>
                                <td><?= htmlspecialchars($c['Grade_Level'] ?? '-') ?></td>
                                <td>
                                    <?= $c['Level_ID'] == 1 ? 'ابتدائي' : ($c['Level_ID'] == 2 ? 'متوسط' : 'ثانوي') ?>
                                </td>
                                <td><?= $leader ? htmlspecialchars($leader['Full_Name']) : '-' ?></td>
                                <td><?= htmlspecialchars($c['Room_Number'] ?? '-') ?></td>
                                <td><?= $c['Capacity'] ?? 30 ?></td>
                                <td>
                                    <span class="badge badge-info">
                                        <?= $stat['active'] ?> / <?= $stat['total'] ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($c['is_active']): ?>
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
                                    <a href="?edit=<?= urlencode($c['Class_ID']) ?>" class="btn-icon btn-edit" title="تعديل">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    
                                    <a href="?delete=<?= urlencode($c['Class_ID']) ?>" class="btn-icon btn-delete" 
                                       onclick="return confirm('هل أنت متأكد من حذف هذا الفصل؟\nلا يمكن حذف الفصل إذا كان به طلاب')" 
                                       title="حذف">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                    
                                    <a href="students.php?class=<?= urlencode($c['Class_ID']) ?>" 
                                       class="btn-icon btn-view" title="عرض الطلاب">
                                        <i class="fas fa-users"></i>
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
.class-id-badge {
    background: var(--info);
    color: white;
    padding: 3px 8px;
    border-radius: 12px;
    font-size: 0.85em;
    font-weight: bold;
}

.info-message {
    background: #e2f0fd;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
    border-right: 4px solid var(--info);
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
    let table = document.getElementById('classesTable');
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