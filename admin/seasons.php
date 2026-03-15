<?php
/**
 * إدارة المواسم الدراسية - Seasons Management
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

$page_title = 'إدارة المواسم الدراسية';
$section_title = 'المواسم';

// =============================================================================
// معالجة العمليات
// =============================================================================

$message = '';
$error = '';
$edit_id = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;

// ==========================================
// إضافة/تعديل موسم
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_season'])) {
    $season_name = clean($_POST['season_name']);
    $start_date = clean($_POST['start_date']);
    $end_date = clean($_POST['end_date']);
    $has_assembly = isset($_POST['has_assembly']) ? 1 : 0;
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    
    if (empty($season_name) || empty($start_date) || empty($end_date)) {
        $error = 'جميع الحقول المطلوبة يجب أن تمتلئ';
    } elseif ($start_date >= $end_date) {
        $error = 'تاريخ البداية يجب أن يكون قبل تاريخ النهاية';
    } else {
        if ($edit_id) {
            // تحديث
            $result = dbUpd("
                UPDATE " . TBL_SEASONS . " SET
                    Season_Name = ?,
                    Start_Date = ?,
                    End_Date = ?,
                    Has_Assembly = ?,
                    Is_Active = ?
                WHERE Season_ID = ?",
                [$season_name, $start_date, $end_date, $has_assembly, $is_active, $edit_id]
            );
            
            if ($result) {
                $_SESSION['message'] = 'تم تحديث الموسم بنجاح';
                logAct('update_season', 'تحديث موسم: ' . $season_name);
                redirect('admin/seasons.php');
            } else {
                $error = 'حدث خطأ أثناء التحديث';
            }
        } else {
            // إضافة
            $result = dbIns("
                INSERT INTO " . TBL_SEASONS . " 
                (Season_Name, Start_Date, End_Date, Has_Assembly, Is_Active) 
                VALUES (?, ?, ?, ?, ?)",
                [$season_name, $start_date, $end_date, $has_assembly, $is_active]
            );
            
            if ($result) {
                $_SESSION['message'] = 'تم إضافة الموسم بنجاح';
                logAct('add_season', 'إضافة موسم: ' . $season_name);
                redirect('admin/seasons.php');
            } else {
                $error = 'حدث خطأ أثناء الإضافة';
            }
        }
    }
}

// ==========================================
// حذف موسم
// ==========================================
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    
    // التحقق من عدم وجود إعدادات أوقات مرتبطة
    $check = dbVal("SELECT COUNT(*) FROM " . TBL_DURATION_SETTINGS . " WHERE Season_ID = ?", [$id]);
    
    if ($check > 0) {
        $error = 'لا يمكن حذف هذا الموسم لوجود إعدادات أوقات مرتبطة به';
    } else {
        $result = dbDel("DELETE FROM " . TBL_SEASONS . " WHERE Season_ID = ?", [$id]);
        if ($result) {
            $_SESSION['message'] = 'تم حذف الموسم بنجاح';
            logAct('delete_season', 'حذف موسم');
        } else {
            $error = 'حدث خطأ أثناء الحذف';
        }
    }
    redirect('admin/seasons.php');
}

// ==========================================
// تصدير CSV
// ==========================================
if (isset($_GET['export']) && $_GET['export'] == 'csv') {
    $data = dbAll("SELECT * FROM " . TBL_SEASONS . " ORDER BY Start_Date");
    $headers = ['Season_ID', 'Season_Name', 'Start_Date', 'End_Date', 'Has_Assembly', 'Is_Active'];
    
    $export_data = [];
    $season_names = ['winter' => 'الشتوي', 'summer' => 'الصيفي', 'ramadan' => 'رمضان'];
    
    foreach ($data as $row) {
        $export_data[] = [
            $row['Season_ID'],
            $season_names[$row['Season_Name']] ?? $row['Season_Name'],
            $row['Start_Date'],
            $row['End_Date'],
            $row['Has_Assembly'] ? 'نعم' : 'لا',
            $row['Is_Active'] ? 'نشط' : 'غير نشط'
        ];
    }
    
    exportCSV($export_data, $headers, 'seasons_' . date('Y-m-d') . '.csv');
    exit();
}

// ==========================================
// تحميل نموذج CSV
// ==========================================
if (isset($_GET['template']) && $_GET['template'] == 'csv') {
    $headers = ['Season_ID', 'Season_Name', 'Start_Date', 'End_Date', 'Has_Assembly', 'Is_Active'];
    $samples = [
        ['', 'الشتوي', date('Y') . '-10-01', (date('Y')+1) . '-04-30', 'نعم', 'نشط'],
        ['', 'الصيفي', date('Y') . '-05-01', date('Y') . '-09-30', 'نعم', 'نشط'],
        ['', 'رمضان', date('Y') . '-03-01', date('Y') . '-04-01', 'لا', 'نشط'],
    ];
    
    exportCSV($samples, $headers, 'seasons_template.csv');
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
        
        $season_map = [
            'الشتوي' => 'winter',
            'الصيفي' => 'summer',
            'رمضان' => 'ramadan'
        ];
        
        while (($data = fgetcsv($handle)) !== FALSE) {
            $row++;
            try {
                $data = array_map('trim', $data);
                
                $season_id = !empty($data[0]) ? (int)$data[0] : null;
                $season_name_ar = trim($data[1] ?? '');
                $season_name = $season_map[$season_name_ar] ?? $season_name_ar;
                $start_date = trim($data[2] ?? '');
                $end_date = trim($data[3] ?? '');
                $has_assembly = in_array(trim($data[4] ?? ''), ['نعم', '1', 'true', 'yes']) ? 1 : 0;
                $is_active = in_array(trim($data[5] ?? ''), ['نشط', '1', 'true', 'yes', 'نعم']) ? 1 : 0;
                
                if (empty($season_name) || empty($start_date) || empty($end_date)) {
                    $failed++;
                    $errors[] = "سطر $row: البيانات الأساسية ناقصة";
                    continue;
                }
                
                if ($season_id) {
                    $exists = dbVal("SELECT Season_ID FROM " . TBL_SEASONS . " WHERE Season_ID = ?", [$season_id]);
                    if ($exists) {
                        $success = dbUpd("
                            UPDATE " . TBL_SEASONS . " SET
                                Season_Name = ?,
                                Start_Date = ?,
                                End_Date = ?,
                                Has_Assembly = ?,
                                Is_Active = ?
                            WHERE Season_ID = ?",
                            [$season_name, $start_date, $end_date, $has_assembly, $is_active, $season_id]
                        );
                        if ($success) $updated++;
                        else {
                            $failed++;
                            $errors[] = "سطر $row: فشل التحديث";
                        }
                    } else {
                        $failed++;
                        $errors[] = "سطر $row: معرف الموسم غير موجود";
                    }
                } else {
                    $success = dbIns("
                        INSERT INTO " . TBL_SEASONS . " 
                        (Season_Name, Start_Date, End_Date, Has_Assembly, Is_Active) 
                        VALUES (?, ?, ?, ?, ?)",
                        [$season_name, $start_date, $end_date, $has_assembly, $is_active]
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
        
        $message = "تم استيراد $imported موسم جديد، تحديث $updated، فشل $failed";
        if (!empty($errors)) {
            $error = implode('<br>', array_slice($errors, 0, 5));
        }
        logAct('import_seasons', $message);
    } else {
        $error = 'الرجاء اختيار ملف CSV صحيح';
    }
}

// =============================================================================
// جلب البيانات للعرض
// =============================================================================

$seasons = dbAll("SELECT * FROM " . TBL_SEASONS . " ORDER BY Start_Date");
$season_names = ['winter' => 'الشتوي', 'summer' => 'الصيفي', 'ramadan' => 'رمضان'];

// جلب بيانات الموسم للتعديل
$edit_season = null;
if ($edit_id) {
    $edit_season = dbRow("SELECT * FROM " . TBL_SEASONS . " WHERE Season_ID = ?", [$edit_id]);
    if (!$edit_season) {
        $error = 'الموسم غير موجود';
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
.seasons-container {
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

/* ===== جدول المواسم ===== */
.seasons-table {
    width: 100%;
    border-collapse: collapse;
    background: white;
    border-radius: 10px;
    overflow: hidden;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}

.seasons-table th {
    background: var(--primary);
    color: white;
    padding: 12px;
    font-weight: 600;
}

.seasons-table td {
    padding: 12px;
    border-bottom: 1px solid var(--border);
}

.seasons-table tr:hover {
    background: var(--light);
}

/* ===== شارات ===== */
.season-badge {
    display: inline-block;
    padding: 3px 10px;
    border-radius: 20px;
    font-size: 0.8em;
    font-weight: bold;
}

.season-winter {
    background: #e3f2fd;
    color: #0d47a1;
}

.season-summer {
    background: #fff3e0;
    color: #e65100;
}

.season-ramadan {
    background: #f3e5f5;
    color: #4a148c;
}

.active-badge {
    background: #d4edda;
    color: #155724;
    padding: 3px 10px;
    border-radius: 20px;
    font-size: 0.8em;
    font-weight: bold;
    display: inline-flex;
    align-items: center;
    gap: 5px;
}

.inactive-badge {
    background: #f8d7da;
    color: #721c24;
    padding: 3px 10px;
    border-radius: 20px;
    font-size: 0.8em;
    font-weight: bold;
    display: inline-flex;
    align-items: center;
    gap: 5px;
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

.view-btn {
    background: var(--info);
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
}
</style>

<div class="seasons-container">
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
    $active_seasons = 0;
    $current_season = null;
    
    foreach ($seasons as $s) {
        if ($s['Is_Active']) $active_seasons++;
        if ($today >= $s['Start_Date'] && $today <= $s['End_Date']) {
            $current_season = $s;
        }
    }
    ?>
    
    <div class="stats-row">
        <div class="stat-card">
            <div class="stat-number"><?= count($seasons) ?></div>
            <div class="stat-label">إجمالي المواسم</div>
        </div>
        <div class="stat-card">
            <div class="stat-number" style="color: var(--success);"><?= $active_seasons ?></div>
            <div class="stat-label">مواسم نشطة</div>
        </div>
        <div class="stat-card">
            <div class="stat-number" style="color: var(--info);">
                <?= $current_season ? ($season_names[$current_season['Season_Name']] ?? $current_season['Season_Name']) : 'لا يوجد' ?>
            </div>
            <div class="stat-label">الموسم الحالي</div>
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
                <i class="fas fa-plus-circle"></i> إضافة موسم
            </a>
            <a href="settings.php?tab=durations" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> العودة للإعدادات
            </a>
        </div>
    </div>

    <!-- ===== نموذج استيراد CSV ===== -->
    <div id="importForm" class="import-section" style="display: none;">
        <h3><i class="fas fa-file-import"></i> استيراد مواسم من ملف CSV</h3>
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

    <!-- ===== نموذج إضافة/تعديل موسم ===== -->
    <?php if (isset($_GET['add']) || $edit_id): ?>
        <div class="form-section">
            <h3>
                <i class="fas fa-<?= $edit_id ? 'edit' : 'plus-circle' ?>"></i>
                <?= $edit_id ? 'تعديل بيانات الموسم' : 'إضافة موسم جديد' ?>
            </h3>
            
            <form method="POST" action="<?= currentUrl() ?>">
                <div class="form-grid">
                    <div class="form-group">
                        <label>اسم الموسم <span class="required">*</span></label>
                        <select name="season_name" required>
                            <option value="">-- اختر الموسم --</option>
                            <option value="winter" <?= ($edit_season['Season_Name'] ?? '') == 'winter' ? 'selected' : '' ?>>الشتوي</option>
                            <option value="summer" <?= ($edit_season['Season_Name'] ?? '') == 'summer' ? 'selected' : '' ?>>الصيفي</option>
                            <option value="ramadan" <?= ($edit_season['Season_Name'] ?? '') == 'ramadan' ? 'selected' : '' ?>>رمضان</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>تاريخ البداية <span class="required">*</span></label>
                        <input type="date" name="start_date" required 
                               value="<?= $edit_season['Start_Date'] ?? date('Y-m-d') ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>تاريخ النهاية <span class="required">*</span></label>
                        <input type="date" name="end_date" required 
                               value="<?= $edit_season['End_Date'] ?? date('Y-m-d', strtotime('+3 months')) ?>">
                    </div>
                    
                    <div class="checkbox-group">
                        <label>
                            <input type="checkbox" name="has_assembly" 
                                   <?= !isset($edit_season) || $edit_season['Has_Assembly'] ? 'checked' : '' ?>>
                            <i class="fas fa-flag"></i> يوجد طابور صباحي
                        </label>
                    </div>
                    
                    <div class="checkbox-group">
                        <label>
                            <input type="checkbox" name="is_active" 
                                   <?= !isset($edit_season) || $edit_season['Is_Active'] ? 'checked' : '' ?>>
                            <i class="fas fa-check-circle"></i> الموسم نشط
                        </label>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="submit" name="save_season" class="btn btn-primary">
                        <i class="fas fa-save"></i> <?= $edit_id ? 'تحديث الموسم' : 'حفظ الموسم' ?>
                    </button>
                    
                    <?php if ($edit_id): ?>
                        <a href="seasons.php" class="btn btn-danger">
                            <i class="fas fa-times"></i> إلغاء
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- ===== قائمة المواسم ===== -->
    <div class="card">
        <h2>
            <i class="fas fa-list"></i>
            قائمة المواسم (<?= count($seasons) ?>)
        </h2>
        
        <?php if (empty($seasons)): ?>
            <div class="empty-state">
                <i class="fas fa-calendar"></i>
                <h3>لا توجد مواسم مضافة بعد</h3>
                <p>قم بإضافة أول موسم باستخدام زر "إضافة موسم"</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="seasons-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>الموسم</th>
                            <th>تاريخ البداية</th>
                            <th>تاريخ النهاية</th>
                            <th>الطابور</th>
                            <th>الحالة</th>
                            <th>إجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($seasons as $index => $season): 
                            $is_current = ($today >= $season['Start_Date'] && $today <= $season['End_Date']);
                        ?>
                            <tr <?= $is_current ? 'style="background-color: #e2f0fd;"' : '' ?>>
                                <td><?= $index + 1 ?></td>
                                <td>
                                    <span class="season-badge season-<?= $season['Season_Name'] ?>">
                                        <?= $season_names[$season['Season_Name']] ?? $season['Season_Name'] ?>
                                    </span>
                                    <?php if ($is_current): ?>
                                        <span class="badge badge-info" style="margin-right: 5px;">حالي</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= fDateAr($season['Start_Date']) ?></td>
                                <td><?= fDateAr($season['End_Date']) ?></td>
                                <td>
                                    <?php if ($season['Has_Assembly']): ?>
                                        <span class="active-badge">
                                            <i class="fas fa-check"></i> نعم
                                        </span>
                                    <?php else: ?>
                                        <span class="inactive-badge">
                                            <i class="fas fa-times"></i> لا
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($season['Is_Active']): ?>
                                        <span class="active-badge">
                                            <i class="fas fa-check-circle"></i> نشط
                                        </span>
                                    <?php else: ?>
                                        <span class="inactive-badge">
                                            <i class="fas fa-times-circle"></i> غير نشط
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="?edit=<?= $season['Season_ID'] ?>" class="action-btn edit-btn" title="تعديل">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    
                                    <a href="?delete=<?= $season['Season_ID'] ?>" class="action-btn delete-btn" 
                                       onclick="return confirm('هل أنت متأكد من حذف هذا الموسم؟\nلا يمكن حذف الموسم إذا كان مرتبطاً بإعدادات أوقات')" 
                                       title="حذف">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                    
                                    <a href="settings.php?tab=durations&season=<?= $season['Season_ID'] ?>" 
                                       class="action-btn view-btn" title="عرض إعدادات الأوقات">
                                        <i class="fas fa-clock"></i>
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
            <strong>ملاحظة:</strong> المواسم تؤثر على أوقات الحصص. بعد إضافة موسم، يجب عليك إضافة إعدادات المدة المناسبة له في تبويب "أوقات الحصص".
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