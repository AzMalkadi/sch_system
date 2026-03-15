<?php
/**
 * إدارة الفصول الدراسية - Terms Management
 * الإصدار: 7.7 (نسخة متكاملة مع تحرير كامل و CSV)
 * التاريخ: 13 مارس 2026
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

$page_title = 'إدارة الفصول الدراسية';
$section_title = 'الفصول الدراسية';

// =============================================================================
// معالجة العمليات
// =============================================================================

$message = '';
$error = '';
$edit_id = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;

// ==========================================
// إضافة/تعديل فصل دراسي
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_term'])) {
    $term_name = clean($_POST['term_name']);
    $start_date = clean($_POST['start_date']);
    $end_date = clean($_POST['end_date']);
    $academic_year = clean($_POST['academic_year'] ?? (date('Y') . '-' . (date('Y')+1)));
    $is_finalized = isset($_POST['is_finalized']) ? 1 : 0;
    
    if (empty($term_name) || empty($start_date) || empty($end_date)) {
        $error = 'جميع الحقول المطلوبة يجب أن تمتلئ';
    } elseif ($start_date >= $end_date) {
        $error = 'تاريخ البداية يجب أن يكون قبل تاريخ النهاية';
    } else {
        if ($edit_id) {
            // تحديث
            $result = dbUpd("
                UPDATE " . TBL_TERMS . " SET
                    Term_Name = ?,
                    Start_Date = ?,
                    End_Date = ?,
                    Academic_Year = ?,
                    Is_Finalized = ?
                WHERE Term_ID = ?",
                [$term_name, $start_date, $end_date, $academic_year, $is_finalized, $edit_id]
            );
            
            if ($result) {
                $_SESSION['message'] = 'تم تحديث الفصل الدراسي بنجاح';
                logAct('update_term', 'تحديث فصل دراسي: ' . $term_name);
                redirect('admin/terms.php');
            } else {
                $error = 'حدث خطأ أثناء التحديث';
            }
        } else {
            // إضافة
            $result = dbIns("
                INSERT INTO " . TBL_TERMS . " 
                (Term_Name, Start_Date, End_Date, Academic_Year, Is_Finalized) 
                VALUES (?, ?, ?, ?, ?)",
                [$term_name, $start_date, $end_date, $academic_year, $is_finalized]
            );
            
            if ($result) {
                $_SESSION['message'] = 'تم إضافة الفصل الدراسي بنجاح';
                logAct('add_term', 'إضافة فصل دراسي: ' . $term_name);
                redirect('admin/terms.php');
            } else {
                $error = 'حدث خطأ أثناء الإضافة';
            }
        }
    }
}

// ==========================================
// حذف فصل دراسي
// ==========================================
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    
    // التحقق من عدم وجود درجات نهائية مرتبطة
    $check = dbVal("SELECT COUNT(*) FROM " . TBL_FINAL_GRADES . " WHERE Term_ID = ?", [$id]);
    
    if ($check > 0) {
        $error = 'لا يمكن حذف هذا الفصل لوجود درجات نهائية مرتبطة به';
    } else {
        $result = dbDel("DELETE FROM " . TBL_TERMS . " WHERE Term_ID = ?", [$id]);
        if ($result) {
            $_SESSION['message'] = 'تم حذف الفصل الدراسي بنجاح';
            logAct('delete_term', 'حذف فصل دراسي');
        } else {
            $error = 'حدث خطأ أثناء الحذف';
        }
    }
    redirect('admin/terms.php');
}

// ==========================================
// تصدير CSV
// ==========================================
if (isset($_GET['export']) && $_GET['export'] == 'csv') {
    $data = dbAll("SELECT * FROM " . TBL_TERMS . " ORDER BY Start_Date");
    $headers = ['Term_ID', 'Term_Name', 'Start_Date', 'End_Date', 'Academic_Year', 'Is_Finalized'];
    
    $export_data = [];
    
    foreach ($data as $row) {
        $export_data[] = [
            $row['Term_ID'],
            $row['Term_Name'],
            $row['Start_Date'],
            $row['End_Date'],
            $row['Academic_Year'] ?? '-',
            $row['Is_Finalized'] ? 'مقفل' : 'مفتوح'
        ];
    }
    
    exportCSV($export_data, $headers, 'terms_' . date('Y-m-d') . '.csv');
    exit();
}

// ==========================================
// تحميل نموذج CSV
// ==========================================
if (isset($_GET['template']) && $_GET['template'] == 'csv') {
    $headers = ['Term_ID', 'Term_Name', 'Start_Date', 'End_Date', 'Academic_Year', 'Is_Finalized'];
    $year = date('Y');
    $next_year = $year + 1;
    $samples = [
        ['', 'الفصل الأول', $year . '-09-01', $year . '-11-30', $year . '-' . $next_year, 'مفتوح'],
        ['', 'الفصل الثاني', $year . '-12-01', $next_year . '-03-01', $year . '-' . $next_year, 'مفتوح'],
        ['', 'الفصل الثالث', $next_year . '-03-02', $next_year . '-06-01', $year . '-' . $next_year, 'مفتوح'],
    ];
    
    exportCSV($samples, $headers, 'terms_template.csv');
    exit();
}

// ==========================================
// استيراد CSV
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['import_csv'])) {
    if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] == 0) {
        $file = $_FILES['csv_file']['tmp_name'];
        $handle = fopen($file, 'r');
        
        // تخطي الرؤوس
        fgetcsv($handle);
        
        $imported = 0;
        $updated = 0;
        $failed = 0;
        $errors = [];
        $row = 1;
        
        while (($data = fgetcsv($handle)) !== FALSE) {
            $row++;
            try {
                $data = array_map('trim', $data);
                
                $term_id = !empty($data[0]) ? (int)$data[0] : null;
                $term_name = trim($data[1] ?? '');
                $start_date = trim($data[2] ?? '');
                $end_date = trim($data[3] ?? '');
                $academic_year = trim($data[4] ?? '');
                $is_finalized = in_array(trim($data[5] ?? ''), ['مقفل', '1', 'true', 'yes', 'نعم']) ? 1 : 0;
                
                if (empty($term_name) || empty($start_date) || empty($end_date)) {
                    $failed++;
                    $errors[] = "سطر $row: البيانات الأساسية ناقصة";
                    continue;
                }
                
                if ($term_id) {
                    $exists = dbVal("SELECT Term_ID FROM " . TBL_TERMS . " WHERE Term_ID = ?", [$term_id]);
                    if ($exists) {
                        $success = dbUpd("
                            UPDATE " . TBL_TERMS . " SET
                                Term_Name = ?,
                                Start_Date = ?,
                                End_Date = ?,
                                Academic_Year = ?,
                                Is_Finalized = ?
                            WHERE Term_ID = ?",
                            [$term_name, $start_date, $end_date, $academic_year, $is_finalized, $term_id]
                        );
                        if ($success) $updated++;
                        else {
                            $failed++;
                            $errors[] = "سطر $row: فشل التحديث";
                        }
                    } else {
                        $failed++;
                        $errors[] = "سطر $row: معرف الفصل غير موجود";
                    }
                } else {
                    $success = dbIns("
                        INSERT INTO " . TBL_TERMS . " 
                        (Term_Name, Start_Date, End_Date, Academic_Year, Is_Finalized) 
                        VALUES (?, ?, ?, ?, ?)",
                        [$term_name, $start_date, $end_date, $academic_year, $is_finalized]
                    );
                    if ($success) $imported++;
                    else {
                        $failed++;
                        $errors[] = "سطر $row: فشل الإضافة";
                    }
                }
            } catch (Exception $e) {
                $failed++;
                $errors[] = "سطر $row: " . $e->getMessage();
            }
        }
        fclose($handle);
        
        $message = "تم استيراد $imported فصل جديد، تحديث $updated، فشل $failed";
        if (!empty($errors)) {
            $error = implode('<br>', array_slice($errors, 0, 5));
        }
        logAct('import_terms', $message);
    } else {
        $error = 'الرجاء اختيار ملف CSV صحيح';
    }
}

// ==========================================
// قفل/فتح فصل دراسي
// ==========================================
if (isset($_GET['toggle_finalized']) && is_numeric($_GET['toggle_finalized'])) {
    $id = (int)$_GET['toggle_finalized'];
    $current = dbVal("SELECT Is_Finalized FROM " . TBL_TERMS . " WHERE Term_ID = ?", [$id]);
    $new = $current ? 0 : 1;
    
    $result = dbUpd("UPDATE " . TBL_TERMS . " SET Is_Finalized = ? WHERE Term_ID = ?", [$new, $id]);
    
    if ($result) {
        $_SESSION['message'] = $new ? 'تم قفل الفصل الدراسي' : 'تم فتح الفصل الدراسي';
        logAct('toggle_term', ($new ? 'قفل' : 'فتح') . ' فصل دراسي');
    } else {
        $_SESSION['error'] = 'حدث خطأ أثناء تحديث الحالة';
    }
    redirect('admin/terms.php');
}

// =============================================================================
// جلب البيانات للعرض
// =============================================================================

$terms = dbAll("SELECT * FROM " . TBL_TERMS . " ORDER BY Start_Date");

// جلب بيانات الفصل للتعديل
$edit_term = null;
if ($edit_id) {
    $edit_term = dbRow("SELECT * FROM " . TBL_TERMS . " WHERE Term_ID = ?", [$edit_id]);
    if (!$edit_term) {
        $error = 'الفصل الدراسي غير موجود';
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
.terms-container {
    max-width: 1200px;
    margin: 0 auto;
}

/* ===== إحصائيات سريعة ===== */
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
    transition: transform 0.3s;
}

.stat-card:hover {
    transform: translateY(-5px);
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

/* ===== شريط الإجراءات ===== */
.action-bar {
    background: white;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 25px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

.action-buttons {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

/* ===== أزرار ===== */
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

.btn-secondary {
    background: var(--secondary);
    color: white;
}

.btn-secondary:hover {
    background: #1e4b8b;
    transform: translateY(-2px);
}

/* ===== أقسام النماذج ===== */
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

.form-group input,
.form-group select {
    width: 100%;
    padding: 10px;
    border: 2px solid var(--border);
    border-radius: 8px;
    font-size: 1em;
    transition: all 0.3s;
}

.form-group input:focus,
.form-group select:focus {
    border-color: var(--accent);
    outline: none;
    box-shadow: 0 0 0 3px rgba(0,201,183,0.1);
}

.checkbox-group {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px;
    background: #f8f9fa;
    border-radius: 8px;
}

.checkbox-group input[type="checkbox"] {
    width: 20px;
    height: 20px;
    margin-left: 10px;
}

.form-actions {
    display: flex;
    gap: 15px;
    margin-top: 20px;
    flex-wrap: wrap;
}

/* ===== نموذج استيراد CSV ===== */
.import-section {
    background: white;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 20px;
    border: 2px dashed var(--info);
}

.import-section h3 {
    color: var(--info);
    margin-bottom: 15px;
}

/* ===== جدول الفصول ===== */
.terms-table {
    width: 100%;
    border-collapse: collapse;
    background: white;
    border-radius: 10px;
    overflow: hidden;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}

.terms-table th {
    background: var(--primary);
    color: white;
    padding: 12px;
    font-weight: 600;
}

.terms-table td {
    padding: 12px;
    border-bottom: 1px solid var(--border);
}

.terms-table tr:hover {
    background: var(--light);
}

.terms-table .current-term {
    background-color: #e2f0fd;
}

/* ===== شارات ===== */
.term-badge {
    display: inline-block;
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 0.85em;
    font-weight: bold;
}

.term-active {
    background: #d4edda;
    color: #155724;
}

.term-upcoming {
    background: #e2f0fd;
    color: #1e3c72;
}

.term-ended {
    background: #f8d7da;
    color: #721c24;
}

.term-finalized {
    background: #6c757d;
    color: white;
}

.term-open {
    background: var(--success);
    color: white;
}

/* ===== أزرار الإجراءات ===== */
.action-btn {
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

.action-btn:hover {
    transform: translateY(-2px);
}

.edit-btn {
    background: var(--warning);
    color: var(--dark);
}

.delete-btn {
    background: var(--danger);
}

.lock-btn {
    background: var(--info);
}

.unlock-btn {
    background: var(--success);
}

/* ===== حالة عدم وجود بيانات ===== */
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

.empty-state h3 {
    color: #666;
    margin-bottom: 10px;
}

/* ===== رسالة معلومات ===== */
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

.required {
    color: var(--danger);
    margin-right: 3px;
}

/* ===== تصميم متجاوب ===== */
@media (max-width: 768px) {
    .action-bar {
        flex-direction: column;
        align-items: stretch;
    }
    
    .action-buttons {
        justify-content: center;
    }
    
    .form-grid {
        grid-template-columns: 1fr;
    }
    
    .terms-table {
        font-size: 0.9em;
    }
}
</style>

<div class="terms-container">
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
    <?php
    $today = date('Y-m-d');
    $active_terms = 0;
    $current_term = null;
    $finalized_terms = 0;
    
    foreach ($terms as $t) {
        if ($t['Is_Finalized']) $finalized_terms++;
        if ($today >= $t['Start_Date'] && $today <= $t['End_Date']) {
            $active_terms++;
            $current_term = $t;
        }
    }
    ?>
    
    <div class="stats-row">
        <div class="stat-card">
            <div class="stat-number"><?= count($terms) ?></div>
            <div class="stat-label">إجمالي الفصول</div>
        </div>
        <div class="stat-card">
            <div class="stat-number" style="color: var(--success);"><?= $active_terms ?></div>
            <div class="stat-label">فصول نشطة</div>
        </div>
        <div class="stat-card">
            <div class="stat-number" style="color: var(--warning);"><?= $finalized_terms ?></div>
            <div class="stat-label">فصول مقفلة</div>
        </div>
        <div class="stat-card">
            <div class="stat-number" style="color: var(--info);">
                <?= $current_term ? $current_term['Term_Name'] : 'لا يوجد' ?>
            </div>
            <div class="stat-label">الفصل الحالي</div>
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
                <i class="fas fa-plus-circle"></i> إضافة فصل دراسي
            </a>
            <a href="settings.php?tab=general" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> العودة للإعدادات
            </a>
        </div>
    </div>

    <!-- ===== نموذج استيراد CSV ===== -->
    <div id="importForm" class="import-section" style="display: none;">
        <h3><i class="fas fa-file-import"></i> استيراد فصول دراسية من ملف CSV</h3>
        <form method="POST" enctype="multipart/form-data" action="<?= currentUrl() ?>">
            <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                <input type="file" name="csv_file" accept=".csv" required 
                       style="flex: 1; padding: 10px; border: 2px solid var(--border); border-radius: 8px;">
                <button type="submit" name="import_csv" class="btn btn-success">
                    <i class="fas fa-upload"></i> استيراد
                </button>
                <button type="button" onclick="hideImportForm()" class="btn btn-danger">
                    <i class="fas fa-times"></i> إلغاء
                </button>
            </div>
        </form>
    </div>

    <!-- ===== نموذج إضافة/تعديل فصل دراسي ===== -->
    <?php if (isset($_GET['add']) || $edit_id): ?>
        <div class="form-section">
            <h3>
                <i class="fas fa-<?= $edit_id ? 'edit' : 'plus-circle' ?>"></i>
                <?= $edit_id ? 'تعديل بيانات الفصل الدراسي' : 'إضافة فصل دراسي جديد' ?>
            </h3>
            
            <form method="POST" action="<?= currentUrl() ?>">
                <div class="form-grid">
                    <div class="form-group">
                        <label>اسم الفصل <span class="required">*</span></label>
                        <select name="term_name" required>
                            <option value="">-- اختر الفصل --</option>
                            <option value="الفصل الأول" <?= ($edit_term['Term_Name'] ?? '') == 'الفصل الأول' ? 'selected' : '' ?>>الفصل الأول</option>
                            <option value="الفصل الثاني" <?= ($edit_term['Term_Name'] ?? '') == 'الفصل الثاني' ? 'selected' : '' ?>>الفصل الثاني</option>
                            <option value="الفصل الثالث" <?= ($edit_term['Term_Name'] ?? '') == 'الفصل الثالث' ? 'selected' : '' ?>>الفصل الثالث</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>تاريخ البداية <span class="required">*</span></label>
                        <input type="date" name="start_date" required 
                               value="<?= $edit_term['Start_Date'] ?? date('Y-m-d') ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>تاريخ النهاية <span class="required">*</span></label>
                        <input type="date" name="end_date" required 
                               value="<?= $edit_term['End_Date'] ?? date('Y-m-d', strtotime('+3 months')) ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>العام الدراسي</label>
                        <input type="text" name="academic_year" 
                               value="<?= htmlspecialchars($edit_term['Academic_Year'] ?? (date('Y') . '-' . (date('Y')+1))) ?>"
                               placeholder="مثال: 1446-1447">
                    </div>
                    
                    <div class="checkbox-group">
                        <label>
                            <input type="checkbox" name="is_finalized" 
                                   <?= ($edit_term['Is_Finalized'] ?? 0) ? 'checked' : '' ?>>
                            <i class="fas fa-lock"></i> الفصل مقفل (لا يمكن تعديل الدرجات)
                        </label>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="submit" name="save_term" class="btn btn-primary">
                        <i class="fas fa-save"></i> <?= $edit_id ? 'تحديث الفصل' : 'حفظ الفصل' ?>
                    </button>
                    
                    <?php if ($edit_id): ?>
                        <a href="terms.php" class="btn btn-danger">
                            <i class="fas fa-times"></i> إلغاء
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- ===== قائمة الفصول الدراسية ===== -->
    <div class="card">
        <h2>
            <i class="fas fa-list"></i>
            قائمة الفصول الدراسية (<?= count($terms) ?>)
        </h2>
        
        <?php if (empty($terms)): ?>
            <div class="empty-state">
                <i class="fas fa-calendar-alt"></i>
                <h3>لا توجد فصول دراسية مضافة بعد</h3>
                <p>قم بإضافة أول فصل دراسي باستخدام زر "إضافة فصل دراسي"</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="terms-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>الفصل</th>
                            <th>تاريخ البداية</th>
                            <th>تاريخ النهاية</th>
                            <th>العام الدراسي</th>
                            <th>الحالة</th>
                            <th>الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($terms as $index => $term): 
                            $is_current = ($today >= $term['Start_Date'] && $today <= $term['End_Date']);
                            $is_upcoming = ($today < $term['Start_Date']);
                            $is_ended = ($today > $term['End_Date']);
                            
                            $row_class = '';
                            if ($is_current) $row_class = 'current-term';
                        ?>
                            <tr class="<?= $row_class ?>">
                                <td><?= $index + 1 ?></td>
                                <td>
                                    <strong><?= htmlspecialchars($term['Term_Name']) ?></strong>
                                </td>
                                <td><?= fDateAr($term['Start_Date']) ?></td>
                                <td><?= fDateAr($term['End_Date']) ?></td>
                                <td>
                                    <?php if ($term['Academic_Year']): ?>
                                        <span class="badge badge-info"><?= htmlspecialchars($term['Academic_Year']) ?></span>
                                    <?php else: ?>
                                        <span style="color: #999;">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($term['Is_Finalized']): ?>
                                        <span class="term-badge term-finalized">
                                            <i class="fas fa-lock"></i> مقفل
                                        </span>
                                    <?php elseif ($is_current): ?>
                                        <span class="term-badge term-active">
                                            <i class="fas fa-check-circle"></i> نشط
                                        </span>
                                    <?php elseif ($is_upcoming): ?>
                                        <span class="term-badge term-upcoming">
                                            <i class="fas fa-clock"></i> قادم
                                        </span>
                                    <?php elseif ($is_ended): ?>
                                        <span class="term-badge term-ended">
                                            <i class="fas fa-history"></i> منتهي
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="?edit=<?= $term['Term_ID'] ?>" class="action-btn edit-btn" title="تعديل">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    
                                    <a href="?toggle_finalized=<?= $term['Term_ID'] ?>" 
                                       class="action-btn <?= $term['Is_Finalized'] ? 'unlock-btn' : 'lock-btn' ?>" 
                                       title="<?= $term['Is_Finalized'] ? 'فتح الفصل' : 'قفل الفصل' ?>"
                                       onclick="return confirm('هل أنت متأكد من <?= $term['Is_Finalized'] ? 'فتح' : 'قفل' ?> هذا الفصل؟')">
                                        <i class="fas fa-<?= $term['Is_Finalized'] ? 'lock-open' : 'lock' ?>"></i>
                                    </a>
                                    
                                    <a href="?delete=<?= $term['Term_ID'] ?>" class="action-btn delete-btn" 
                                       onclick="return confirm('هل أنت متأكد من حذف هذا الفصل الدراسي؟\nلا يمكن حذف الفصل إذا كان مرتبطاً بدرجات نهائية')" 
                                       title="حذف">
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

    <!-- ===== معلومات إضافية ===== -->
    <div class="info-message">
        <i class="fas fa-lightbulb" style="font-size: 1.5em; color: var(--warning);"></i>
        <div>
            <strong>ملاحظة:</strong> 
            <ul style="margin-top: 5px; margin-right: 20px;">
                <li>الفصل "المقفل" لا يمكن تعديل درجاته النهائية.</li>
                <li>لا يمكن حذف فصل دراسي إذا كانت هناك درجات نهائية مرتبطة به.</li>
                <li>الفصل "النشط" هو الفصل الجاري حالياً حسب التاريخ.</li>
            </ul>
        </div>
    </div>
</div>

<script>
function showImportForm() {
    document.getElementById('importForm').style.display = 'block';
    document.getElementById('importForm').scrollIntoView({ behavior: 'smooth' });
}

function hideImportForm() {
    document.getElementById('importForm').style.display = 'none';
}

// إخفاء رسائل النجاح بعد 5 ثوان
setTimeout(function() {
    let messages = document.querySelectorAll('.message');
    messages.forEach(msg => {
        if (msg) {
            msg.style.transition = 'opacity 1s';
            msg.style.opacity = '0';
            setTimeout(() => {
                if (msg.parentNode) msg.remove();
            }, 1000);
        }
    });
}, 5000);
</script>

<?php
// =============================================================================
// Footer
// =============================================================================
include '../includes/footer.php';
?>