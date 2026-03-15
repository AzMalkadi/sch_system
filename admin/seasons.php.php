<?php
/**
 * إدارة المواسم الدراسية - Seasons Management
 * الإصدار: 1.0 (مع تحرير كامل و CSV)
 */

if (!defined('ACCESS_ALLOWED')) define('ACCESS_ALLOWED', true);
require_once '../config.php';
require_once '../conn.php';
require_once '../functions.php';
require_once '../auth.php';

checkAdminOrVice();

$page_title = 'إدارة المواسم';
$section_title = 'إدارة المواسم';
$current_user = getCurrentUser();
$message = '';
$error = '';
$edit_id = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;

// ============================================
// دوال CSV
// ============================================
function exportSeasonsToCSV($data, $filename) {
    $headers = ['Season_ID', 'Season_Name', 'Start_Date', 'End_Date', 'Has_Assembly', 'Is_Active'];
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=' . $filename);
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($output, $headers);
    
    $season_names = ['winter' => 'الشتوي', 'summer' => 'الصيفي', 'ramadan' => 'رمضان'];
    
    foreach ($data as $row) {
        fputcsv($output, [
            $row['Season_ID'],
            $season_names[$row['Season_Name']] ?? $row['Season_Name'],
            $row['Start_Date'],
            $row['End_Date'],
            $row['Has_Assembly'] ? 'نعم' : 'لا',
            $row['Is_Active'] ? 'نشط' : 'غير نشط'
        ]);
    }
    fclose($output);
    exit();
}

function downloadSeasonsTemplate() {
    $headers = ['Season_ID', 'Season_Name', 'Start_Date', 'End_Date', 'Has_Assembly', 'Is_Active'];
    $samples = [
        ['', 'الشتوي', date('Y') . '-10-01', (date('Y')+1) . '-04-30', 'نعم', 'نشط'],
        ['', 'الصيفي', date('Y') . '-05-01', date('Y') . '-09-30', 'نعم', 'نشط'],
        ['', 'رمضان', date('Y') . '-03-01', date('Y') . '-04-01', 'لا', 'نشط'],
    ];
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=seasons_template.csv');
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($output, $headers);
    foreach ($samples as $sample) fputcsv($output, $sample);
    fclose($output);
    exit();
}

function importSeasonsFromCSV($file_path) {
    $result = ['success' => true, 'message' => '', 'imported' => 0, 'updated' => 0, 'failed' => 0, 'errors' => []];
    
    if (!file_exists($file_path)) {
        $result['success'] = false;
        $result['message'] = 'الملف غير موجود';
        return $result;
    }
    
    $handle = fopen($file_path, 'r');
    if (!$handle) {
        $result['success'] = false;
        $result['message'] = 'لا يمكن فتح الملف';
        return $result;
    }
    
    $headers = fgetcsv($handle);
    $expected = ['Season_ID', 'Season_Name', 'Start_Date', 'End_Date', 'Has_Assembly', 'Is_Active'];
    
    $season_map = [
        'الشتوي' => 'winter',
        'الصيفي' => 'summer',
        'رمضان' => 'ramadan'
    ];
    
    $row_number = 1;
    while (($data = fgetcsv($handle)) !== FALSE) {
        $row_number++;
        try {
            $season_id = !empty($data[0]) ? (int)$data[0] : null;
            $season_name_ar = trim($data[1] ?? '');
            $season_name = $season_map[$season_name_ar] ?? $season_name_ar;
            $start_date = trim($data[2] ?? '');
            $end_date = trim($data[3] ?? '');
            $has_assembly = in_array(trim($data[4] ?? ''), ['نعم', '1', 'true', 'yes']) ? 1 : 0;
            $is_active = in_array(trim($data[5] ?? ''), ['نشط', '1', 'true', 'yes', 'نعم']) ? 1 : 0;
            
            if (empty($season_name) || empty($start_date) || empty($end_date)) {
                $result['failed']++;
                $result['errors'][] = "سطر $row_number: البيانات الأساسية ناقصة";
                continue;
            }
            
            if ($season_id) {
                $exists = dbExec("SELECT Season_ID FROM " . TBL_SEASONS . " WHERE Season_ID = ?", [$season_id], 'value');
                if ($exists) {
                    $success = dbExec("
                        UPDATE " . TBL_SEASONS . " SET
                            Season_Name = ?,
                            Start_Date = ?,
                            End_Date = ?,
                            Has_Assembly = ?,
                            Is_Active = ?
                        WHERE Season_ID = ?",
                        [$season_name, $start_date, $end_date, $has_assembly, $is_active, $season_id], 'update');
                    if ($success) $result['updated']++;
                    else {
                        $result['failed']++;
                        $result['errors'][] = "سطر $row_number: فشل التحديث";
                    }
                } else {
                    $result['failed']++;
                    $result['errors'][] = "سطر $row_number: معرف الموسم غير موجود";
                }
            } else {
                $success = dbExec("
                    INSERT INTO " . TBL_SEASONS . " 
                    (Season_Name, Start_Date, End_Date, Has_Assembly, Is_Active) 
                    VALUES (?, ?, ?, ?, ?)",
                    [$season_name, $start_date, $end_date, $has_assembly, $is_active], 'insert');
                if ($success) $result['imported']++;
                else {
                    $result['failed']++;
                    $result['errors'][] = "سطر $row_number: فشل الإضافة";
                }
            }
        } catch (Exception $e) {
            $result['failed']++;
            $result['errors'][] = "سطر $row_number: " . $e->getMessage();
        }
    }
    fclose($handle);
    $result['message'] = "تم استيراد {$result['imported']} جديد، تحديث {$result['updated']}، فشل {$result['failed']}";
    logActivity('import_seasons', $result['message']);
    return $result;
}

// ============================================
// معالجة الطلبات
// ============================================

// تصدير CSV
if (isset($_GET['export']) && $_GET['export'] == 'csv') {
    $data = dbExec("SELECT * FROM " . TBL_SEASONS . " ORDER BY Start_Date", [], 'all');
    exportSeasonsToCSV($data, 'seasons_' . date('Y-m-d') . '.csv');
    exit();
}

// تحميل نموذج CSV
if (isset($_GET['template']) && $_GET['template'] == 'csv') {
    downloadSeasonsTemplate();
    exit();
}

// استيراد CSV
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['import_csv'])) {
    if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] == 0) {
        $import_result = importSeasonsFromCSV($_FILES['csv_file']['tmp_name']);
        if ($import_result['success']) {
            $message = $import_result['message'];
            if (!empty($import_result['errors'])) {
                $error = implode('<br>', array_slice($import_result['errors'], 0, 5));
            }
        } else {
            $error = $import_result['message'];
        }
    } else {
        $error = 'الرجاء اختيار ملف للرفع';
    }
}

// حذف
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    
    // التحقق من عدم وجود إعدادات أوقات مرتبطة
    $check = dbExec("SELECT COUNT(*) as cnt FROM " . TBL_DURATION_SETTINGS . " WHERE Season_ID = ?", [$id], 'value');
    
    if ($check > 0) {
        $error = 'لا يمكن حذف هذا الموسم لوجود إعدادات أوقات مرتبطة به';
    } else {
        $result = dbExec("DELETE FROM " . TBL_SEASONS . " WHERE Season_ID = ?", [$id], 'delete');
        if ($result) {
            $message = 'تم حذف الموسم بنجاح';
            logActivity('delete_season', 'حذف موسم');
        } else {
            $error = 'حدث خطأ أثناء الحذف';
        }
    }
}

// إضافة/تعديل
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_season'])) {
    $season_name = cleanInput($_POST['season_name']);
    $start_date = cleanInput($_POST['start_date']);
    $end_date = cleanInput($_POST['end_date']);
    $has_assembly = isset($_POST['has_assembly']) ? 1 : 0;
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    
    if (empty($season_name) || empty($start_date) || empty($end_date)) {
        $error = 'جميع الحقول المطلوبة يجب أن تمتلئ';
    } elseif ($start_date >= $end_date) {
        $error = 'تاريخ البداية يجب أن يكون قبل تاريخ النهاية';
    } else {
        if ($edit_id) {
            $result = dbExec("
                UPDATE " . TBL_SEASONS . " SET
                    Season_Name = ?,
                    Start_Date = ?,
                    End_Date = ?,
                    Has_Assembly = ?,
                    Is_Active = ?
                WHERE Season_ID = ?",
                [$season_name, $start_date, $end_date, $has_assembly, $is_active, $edit_id], 'update');
            
            if ($result) {
                $message = 'تم تحديث الموسم بنجاح';
                logActivity('update_season', 'تحديث موسم: ' . $season_name);
                $edit_id = 0;
            } else {
                $error = 'حدث خطأ أثناء التحديث';
            }
        } else {
            $result = dbExec("
                INSERT INTO " . TBL_SEASONS . " 
                (Season_Name, Start_Date, End_Date, Has_Assembly, Is_Active) 
                VALUES (?, ?, ?, ?, ?)",
                [$season_name, $start_date, $end_date, $has_assembly, $is_active], 'insert');
            
            if ($result) {
                $message = 'تم إضافة الموسم بنجاح';
                logActivity('add_season', 'إضافة موسم: ' . $season_name);
            } else {
                $error = 'حدث خطأ أثناء الإضافة';
            }
        }
    }
}

// جلب بيانات الموسم للتعديل
$edit_season = null;
if ($edit_id) {
    $edit_season = dbExec("SELECT * FROM " . TBL_SEASONS . " WHERE Season_ID = ?", [$edit_id], 'row');
    if (!$edit_season) {
        $error = 'الموسم غير موجود';
        $edit_id = 0;
    }
}

// جلب جميع المواسم
$seasons = dbExec("SELECT * FROM " . TBL_SEASONS . " ORDER BY Start_Date", [], 'all');

include '../includes/header.php';
?>

<!-- رسائل -->
<?php if ($message): ?>
    <div class="message success"><i class="fas fa-check-circle"></i> <?php echo $message ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="message error"><i class="fas fa-exclamation-circle"></i> <?php echo $error ?></div>
<?php endif; ?>

<!-- شريط الإجراءات -->
<div class="action-bar">
    <div class="action-buttons">
        <a href="?export=csv" class="btn btn-success"><i class="fas fa-download"></i> تصدير CSV</a>
        <a href="?template=csv" class="btn btn-info"><i class="fas fa-file-csv"></i> نموذج CSV</a>
        <button onclick="$('#importForm').toggle()" class="btn btn-warning"><i class="fas fa-upload"></i> استيراد CSV</button>
        <a href="?add=1" class="btn btn-primary"><i class="fas fa-plus-circle"></i> إضافة موسم</a>
        <a href="settings.php" class="btn btn-secondary"><i class="fas fa-arrow-right"></i> العودة للإعدادات</a>
    </div>
</div>

<!-- استيراد CSV -->
<div id="importForm" style="display:none; margin-bottom:20px;">
    <div class="card">
        <h3><i class="fas fa-file-import"></i> استيراد مواسم من CSV</h3>
        <form method="POST" enctype="multipart/form-data">
            <div style="display:flex; gap:10px; align-items:center;">
                <input type="file" name="csv_file" accept=".csv" required style="flex:1; padding:10px; border:2px dashed var(--info); border-radius:8px;">
                <button type="submit" name="import_csv" class="btn btn-success"><i class="fas fa-upload"></i> استيراد</button>
                <button type="button" onclick="$('#importForm').hide()" class="btn btn-danger"><i class="fas fa-times"></i> إلغاء</button>
            </div>
        </form>
    </div>
</div>

<?php if (isset($_GET['add']) || $edit_id): ?>
<!-- نموذج إضافة/تعديل -->
<div class="card">
    <h2><i class="fas fa-<?php echo $edit_id ? 'edit' : 'plus-circle' ?>"></i> <?php echo $edit_id ? 'تعديل موسم' : 'إضافة موسم جديد' ?></h2>
    <form method="POST">
        <div class="form-grid">
            <div class="form-group">
                <label>اسم الموسم <span style="color:red;">*</span></label>
                <select name="season_name" required>
                    <option value="winter" <?php echo ($edit_season['Season_Name'] ?? '') == 'winter' ? 'selected' : '' ?>>الشتوي</option>
                    <option value="summer" <?php echo ($edit_season['Season_Name'] ?? '') == 'summer' ? 'selected' : '' ?>>الصيفي</option>
                    <option value="ramadan" <?php echo ($edit_season['Season_Name'] ?? '') == 'ramadan' ? 'selected' : '' ?>>رمضان</option>
                </select>
            </div>
            <div class="form-group">
                <label>تاريخ البداية <span style="color:red;">*</span></label>
                <input type="date" name="start_date" required value="<?php echo $edit_season['Start_Date'] ?? date('Y-m-d') ?>">
            </div>
            <div class="form-group">
                <label>تاريخ النهاية <span style="color:red;">*</span></label>
                <input type="date" name="end_date" required value="<?php echo $edit_season['End_Date'] ?? date('Y-m-d', strtotime('+3 months')) ?>">
            </div>
            <div class="form-group checkbox-group">
                <label><input type="checkbox" name="has_assembly" <?php echo !isset($edit_season) || $edit_season['Has_Assembly'] ? 'checked' : '' ?>> <i class="fas fa-flag"></i> يوجد طابور صباحي</label>
            </div>
            <div class="form-group checkbox-group">
                <label><input type="checkbox" name="is_active" <?php echo !isset($edit_season) || $edit_season['Is_Active'] ? 'checked' : '' ?>> <i class="fas fa-check-circle"></i> الموسم نشط</label>
            </div>
        </div>
        <div style="margin-top:20px;">
            <button type="submit" name="save_season" class="btn btn-primary"><i class="fas fa-save"></i> <?php echo $edit_id ? 'تحديث' : 'حفظ' ?></button>
            <?php if ($edit_id): ?><a href="seasons.php" class="btn btn-danger"><i class="fas fa-times"></i> إلغاء</a><?php endif; ?>
        </div>
    </form>
</div>
<?php endif; ?>

<!-- قائمة المواسم -->
<div class="card">
    <h2><i class="fas fa-list"></i> قائمة المواسم (<?php echo count($seasons) ?>)</h2>
    
    <?php if (empty($seasons)): ?>
        <p style="text-align:center; color:#666; padding:30px;"><i class="fas fa-calendar" style="font-size:3em; opacity:0.5;"></i><br>لا توجد مواسم مضافة بعد</p>
    <?php else: ?>
        <table id="seasonsTable">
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
                <?php 
                $season_names = ['winter'=>'الشتوي', 'summer'=>'الصيفي', 'ramadan'=>'رمضان'];
                foreach ($seasons as $index => $season): 
                ?>
                    <tr>
                        <td><?php echo $index + 1 ?></td>
                        <td><span class="badge badge-info"><?php echo $season_names[$season['Season_Name']] ?? $season['Season_Name'] ?></span></td>
                        <td><?php echo $season['Start_Date'] ?></td>
                        <td><?php echo $season['End_Date'] ?></td>
                        <td><?php echo $season['Has_Assembly'] ? '<i class="fas fa-check" style="color:var(--success);"></i> نعم' : '<i class="fas fa-times" style="color:var(--danger);"></i> لا' ?></td>
                        <td><?php echo $season['Is_Active'] ? '<span class="active-badge"><i class="fas fa-check-circle"></i> نشط</span>' : '<span class="inactive-badge"><i class="fas fa-times-circle"></i> غير نشط</span>' ?></td>
                        <td>
                            <a href="?edit=<?php echo $season['Season_ID'] ?>" class="action-btn edit-btn" title="تعديل"><i class="fas fa-edit"></i></a>
                            <a href="?delete=<?php echo $season['Season_ID'] ?>" class="action-btn delete-btn" title="حذف" onclick="return confirm('هل أنت متأكد من حذف هذا الموسم؟')"><i class="fas fa-trash"></i></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
function searchTable() {
    const input = document.getElementById('searchInput');
    if (!input) return;
    const filter = input.value.toLowerCase();
    const table = document.getElementById('seasonsTable');
    const rows = table.getElementsByTagName('tr');
    for (let i = 1; i < rows.length; i++) {
        const cells = rows[i].getElementsByTagName('td');
        let found = false;
        for (let j = 0; j < cells.length; j++) {
            const cell = cells[j];
            if (cell) {
                const text = cell.textContent || cell.innerText;
                if (text.toLowerCase().indexOf(filter) > -1) {
                    found = true;
                    break;
                }
            }
        }
        rows[i].style.display = found ? '' : 'none';
    }
}
</script>

<?php include '../includes/footer.php'; ?>