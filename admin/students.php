<?php
/**
 * إدارة الطلاب - Students Management
 * الإصدار: 7.0 (نسخة نظيفة - View Only)
 * التاريخ: 10 مارس 2026
 * 
 * تعتمد كلياً على functions.php - لا توجد استعلامات مباشرة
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
$page_title = 'إدارة الطلاب';
$section_title = 'الطلاب';


// جلب البيانات باستخدام الدوال فقط (مع استثناء JOIN مقبول)
$students = dbAll("
    SELECT s.*, c.Class_Name 
    FROM " . TBL_STUDENTS . " s
    LEFT JOIN " . TBL_CLASSES . " c ON s.Class_ID = c.Class_ID
    ORDER BY s.Student_Name
");

$classes = allClasses();
$stats = adminStats();

// معالجة الرسائل
$message = $_SESSION['message'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['message'], $_SESSION['error']);

// =============================================================================
// UI - العرض فقط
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
            <i class="fas fa-user-graduate" style="font-size: 2.5em; color: var(--accent);"></i>
            <h3><?= $stats['students'] ?></h3>
            <p>إجمالي الطلاب النشطين</p>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-door-open" style="font-size: 2.5em; color: var(--info);"></i>
            <h3><?= count($classes) ?></h3>
            <p>عدد الفصول</p>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-chart-line" style="font-size: 2.5em; color: var(--success);"></i>
            <h3><?= $stats['attendance'] ?></h3>
            <p>تحضير اليوم</p>
        </div>
        
        <div class="stat-card">
            <i class="fas fa-exclamation-triangle" style="font-size: 2.5em; color: var(--warning);"></i>
            <h3><?= $stats['referrals'] ?></h3>
            <p>إحالات جديدة</p>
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
                <i class="fas fa-plus-circle"></i> إضافة طالب
            </a>
        </div>
        
        <div class="filter-bar">
            <select id="classFilter" onchange="filterByClass()">
                <option value="">جميع الفصول</option>
                <?php foreach ($classes as $class): ?>
                    <option value="<?= htmlspecialchars($class['Class_ID']) ?>">
                        <?= htmlspecialchars($class['Class_Name'] ?? $class['Class_ID']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            
            <input type="text" id="searchInput" class="search-box" 
                   placeholder="🔍 بحث عن طالب..." onkeyup="searchTable()">
        </div>
    </div>

    <!-- ===== نموذج استيراد CSV ===== -->
    <div id="importForm" class="import-section" style="display: none;">
        <div class="card">
            <h3><i class="fas fa-file-import"></i> استيراد طلاب من ملف CSV</h3>
            <p class="text-muted">
                تأكد من تطابق الأعمدة مع النموذج. المعرفات النصية للفصول (1a, 1b, 2c) سيتم إنشاؤها تلقائياً.
            </p>
            <form method="POST" enctype="multipart/form-data">
                <div class="form-group">
                    <input type="file" name="csv_file" accept=".csv" required>
                </div>
                <div class="form-actions">
                    <button type="submit" name="import_csv" class="btn btn-success">
                        <i class="fas fa-upload"></i> استيراد
                    </button>
                    <button type="button" onclick="hideImportForm()" class="btn btn-danger">
                        <i class="fas fa-times"></i> إلغاء
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ===== نموذج إضافة/تعديل طالب ===== -->
    <?php if (isset($_GET['add']) || isset($_GET['edit'])): ?>
        <?php
        $edit_id = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
        $student = $edit_id ? studentById($edit_id) : null;
        ?>
        
        <div class="card">
            <h2>
                <i class="fas fa-<?= $edit_id ? 'edit' : 'user-plus' ?>"></i>
                <?= $edit_id ? 'تعديل بيانات الطالب' : 'إضافة طالب جديد' ?>
            </h2>
            
            <form method="POST" class="student-form">
                <div class="form-grid">
                    <!-- رقم الطالب -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-id-card"></i>
                            رقم الطالب <span class="required">*</span>
                        </label>
                        <input type="number" name="student_id" required 
                               value="<?= $student['Student_ID'] ?? '' ?>"
                               <?= $edit_id ? 'readonly' : '' ?>>
                    </div>
                    
                    <!-- اسم الطالب -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-user"></i>
                            اسم الطالب <span class="required">*</span>
                        </label>
                        <input type="text" name="student_name" required 
                               value="<?= htmlspecialchars($student['Student_Name'] ?? '') ?>">
                    </div>
                    
                    <!-- اسم المستخدم في مدرستي -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-school"></i>
                            اسم المستخدم في مدرستي
                        </label>
                        <input type="text" name="madrasati_name" 
                               value="<?= htmlspecialchars($student['madrasati_name'] ?? '') ?>">
                    </div>
                    
                    <!-- البريد الرسمي -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-envelope"></i>
                            البريد الرسمي
                        </label>
                        <input type="email" name="student_email" 
                               value="<?= htmlspecialchars($student['Student_Email'] ?? '') ?>">
                    </div>
                    
                    <!-- بريد إضافي -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-envelope"></i>
                            بريد إضافي
                        </label>
                        <input type="email" name="email" 
                               value="<?= htmlspecialchars($student['Email'] ?? '') ?>">
                    </div>
                    
                    <!-- جوال الطالب -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-phone"></i>
                            جوال الطالب
                        </label>
                        <input type="text" name="mobile" 
                               value="<?= htmlspecialchars($student['Mobile'] ?? '') ?>">
                    </div>
                    
                    <!-- اسم ولي الأمر -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-user-tie"></i>
                            اسم ولي الأمر <span class="required">*</span>
                        </label>
                        <input type="text" name="guardian_name" required 
                               value="<?= htmlspecialchars($student['Guardian_Name'] ?? '') ?>">
                    </div>
                    
                    <!-- جوال ولي الأمر -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-phone-alt"></i>
                            جوال ولي الأمر <span class="required">*</span>
                        </label>
                        <input type="text" name="guardian_mobile" required 
                               value="<?= htmlspecialchars($student['Guardian_Mobile'] ?? '') ?>">
                    </div>
                    
                    <!-- الفصل -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-door-open"></i>
                            الفصل
                        </label>
                        <select name="class_id">
                            <option value="">-- بدون فصل --</option>
                            <?php foreach ($classes as $class): ?>
                                <option value="<?= htmlspecialchars($class['Class_ID']) ?>" 
                                    <?= ($student['Class_ID'] ?? '') == $class['Class_ID'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($class['Class_Name'] ?? $class['Class_ID']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <!-- حالة الطالب -->
                    <div class="form-group checkbox-group">
                        <label>
                            <input type="checkbox" name="is_active" 
                                   <?= !isset($student) || $student['is_active'] ? 'checked' : '' ?>>
                            <i class="fas fa-check-circle"></i>
                            الطالب نشط
                        </label>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="submit" name="save_student" class="btn btn-primary">
                        <i class="fas fa-save"></i> 
                        <?= $edit_id ? 'تحديث البيانات' : 'إضافة الطالب' ?>
                    </button>
                    
                    <a href="students.php" class="btn btn-secondary">
                        <i class="fas fa-times"></i> إلغاء
                    </a>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- ===== قائمة الطلاب ===== -->
    <div class="card">
        <h2>
            <i class="fas fa-users"></i>
            قائمة الطلاب (<?= count($students) ?>)
        </h2>
        
        <?php if (empty($students)): ?>
            <div class="empty-state">
                <i class="fas fa-user-slash"></i>
                <p>لا يوجد طلاب لعرضهم</p>
                <a href="?add=1" class="btn btn-primary">إضافة طالب جديد</a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table id="studentsTable">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>رقم الطالب</th>
                            <th>اسم الطالب</th>
                            <th>ولي الأمر</th>
                            <th>جوال ولي الأمر</th>
                            <th>الفصل</th>
                            <th>الحالة</th>
                            <th>إجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($students as $index => $s): ?>
                            <tr data-class="<?= htmlspecialchars($s['Class_ID'] ?? '') ?>">
                                <td><?= $index + 1 ?></td>
                                <td><?= $s['Student_ID'] ?></td>
                                <td><?= htmlspecialchars($s['Student_Name']) ?></td>
                                <td><?= htmlspecialchars($s['Guardian_Name']) ?></td>
                                <td><?= htmlspecialchars($s['Guardian_Mobile']) ?></td>
                                <td>
                                    <?php if ($s['Class_ID']): ?>
                                        <span class="badge badge-info">
                                            <i class="fas fa-door-open"></i>
                                            <?= htmlspecialchars($s['Class_Name'] ?? $s['Class_ID']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge badge-secondary">-</span>
                                    <?php endif; ?>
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
                                    <a href="?edit=<?= $s['Student_ID'] ?>" 
                                       class="btn-icon btn-edit" title="تعديل">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    
                                    <form method="POST" class="d-inline" 
                                          onsubmit="return confirm('هل أنت متأكد من حذف هذا الطالب؟')">
                                        <input type="hidden" name="student_id" 
                                               value="<?= $s['Student_ID'] ?>">
                                        <button type="submit" name="delete_student" 
                                                class="btn-icon btn-delete" title="حذف">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                    
                                    <a href="../reports/student.php?id=<?= $s['Student_ID'] ?>" 
                                       class="btn-icon btn-view" title="تقرير">
                                        <i class="fas fa-chart-line"></i>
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

<script>
// =========================================================================
// JavaScript للواجهة
// =========================================================================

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
    let table = document.getElementById('studentsTable');
    let rows = table.getElementsByTagName('tr');
    
    for (let i = 1; i < rows.length; i++) {
        let cells = rows[i].getElementsByTagName('td');
        let found = false;
        
        for (let j = 0; j < cells.length - 1; j++) { // آخر عمود للإجراءات نتجاوزه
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

function filterByClass() {
    let filter = document.getElementById('classFilter').value;
    let table = document.getElementById('studentsTable');
    let rows = table.getElementsByTagName('tr');
    
    for (let i = 1; i < rows.length; i++) {
        let classId = rows[i].getAttribute('data-class');
        
        if (filter === '' || classId === filter) {
            rows[i].style.display = '';
        } else {
            rows[i].style.display = 'none';
        }
    }
}

// تفعيل البحث عند الضغط على Enter
document.getElementById('searchInput').addEventListener('keypress', function(e) {
    if (e.key === 'Enter') {
        searchTable();
    }
});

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