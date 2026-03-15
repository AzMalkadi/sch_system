<?php
/**
 * إدارة الفصول الدراسية (الأول، الثاني، الثالث) - Terms Management
 * الإصدار: 1.0 (مع تحرير كامل و CSV)
 */

if (!defined('ACCESS_ALLOWED')) define('ACCESS_ALLOWED', true);
require_once '../config.php';
require_once '../conn.php';
require_once '../functions.php';
require_once '../auth.php';

checkAdminOrVice();

$page_title = 'إدارة الفصول الدراسية';
$section_title = 'إدارة الفصول الدراسية';
$current_user = getCurrentUser();
$message = '';
$error = '';
$edit_id = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;

// ============================================
// دوال CSV
// ============================================
function exportTermsToCSV($data, $filename) {
    $headers = ['Term_ID', 'Term_Name', 'Start_Date', 'End_Date', 'Academic_Year', 'Is_Finalized'];
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=' . $filename);
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($output, $headers);
    foreach ($data as $row) {
        fputcsv($output, [
            $row['Term_ID'],
            $row['Term_Name'],
            $row['Start_Date'],
            $row['End_Date'],
            $row['Academic_Year'],
            $row['Is_Finalized'] ? 'مقفل' : 'مفتوح'
        ]);
    }
    fclose($output);
    exit();
}

function downloadTermsTemplate() {
    $headers = ['Term_ID', 'Term_Name', 'Start_Date', 'End_Date', 'Academic_Year', 'Is_Finalized'];
    $year = date('Y');
    $next_year = $year + 1;
    $samples = [
        ['', 'الفصل الأول', $year . '-09-01', $year . '-11-30', $year . '-' . $next_year, 'مفتوح'],
        ['', 'الفصل الثاني', $year . '-12-01', $next_year . '-03-01', $year . '-' . $next_year, 'مفتوح'],
        ['', 'الفصل الثالث', $next_year . '-03-02', $next_year . '-06-01', $year . '-' . $next_year, 'مفتوح'],
    ];
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=terms_template.csv');
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($output, $headers);
    foreach ($samples as $sample) fputcsv($output, $sample);
    fclose($output);
    exit();
}

function importTermsFromCSV($file_path) {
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
    $expected = ['Term_ID', 'Term_Name', 'Start_Date', 'End_Date', 'Academic_Year', 'Is_Finalized'];
    
    $row_number = 1;
    while (($data = fgetcsv($handle)) !== FALSE) {
        $row_number++;
        try {
            $term_id = !empty($data[0]) ? (int)$data[0] : null;
            $term_name = trim($data[1] ?? '');
            $start_date = trim($data[2] ?? '');
            $end_date = trim($data[3] ?? '');
            $academic_year = trim($data[4] ?? '');
            $is_finalized = in_array(trim($data[5] ?? ''), ['مقفل', '1', 'true', 'yes', 'نعم']) ? 1 : 0;
            
            if (empty($term_name) || empty($start_date) || empty($end_date)) {
                $result['failed']++;
                $result['errors'][] = "سطر $row_number: البيانات الأساسية ناقصة";
                continue;
            }
            
            if ($term_id) {
                $exists = dbExec("SELECT Term_ID FROM " . TBL_TERMS . " WHERE Term_ID = ?", [$term_id], 'value');
                if ($exists) {
                    $success = dbExec("
                        UPDATE " . TBL_TERMS . " SET
                            Term_Name = ?,
                            Start_Date = ?,
                            End_Date = ?,
                            Academic_Year = ?,
                            Is_Finalized = ?
                        WHERE Term_ID = ?",
                        [$term_name, $start_date, $end_date, $academic_year, $is_finalized, $term_id], 'update');
                    if ($success) $result['updated']++;
                    else {
                        $result['failed']++;
                        $result['errors'][] = "سطر $row_number: فشل التحديث";
                    }
                } else {
                    $result['failed']++;
                    $result['errors'][] = "سطر $row_number: معرف الفصل غير موجود";
                }
            } else {
                $success = dbExec("
                    INSERT INTO " . TBL_TERMS . " 
                    (Term_Name, Start_Date, End_Date, Academic_Year, Is_Finalized) 
                    VALUES (?, ?, ?, ?, ?)",
                    [$term_name, $start_date, $end_date, $academic_year, $is_finalized], 'insert');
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
    logActivity('import_terms', $result['message']);
    return $result;
}

// ============================================
// معالجة الطلبات
// ============================================

// تصدير CSV
if (isset($_GET['export']) && $_GET['export'] == 'csv') {
    $data = dbExec("SELECT * FROM " . TBL_TERMS . " ORDER BY Start_Date", [], 'all');
    exportTermsToCSV($data, 'terms_' . date('Y-m-d') . '.csv');
    exit();
}

// تحميل نموذج CSV
if (isset($_GET['template']) && $_GET['template'] == 'csv') {
    downloadTermsTemplate();
    exit();
}

// استيراد CSV
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['import_csv'])) {
    if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] == 0) {
        $import_result = importTermsFromCSV($_FILES['csv_file']['tmp_name']);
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
    
    // التحقق من عدم وجود درجات نهائية مرتبطة
    $check = dbExec("SELECT COUNT(*) as cnt FROM " . TBL_FINAL_GRADES . " WHERE Term_ID = ?", [$id], 'value');
    
    if ($check > 0) {
        $error = 'لا يمكن حذف هذا الفصل لوجود درجات نهائية مرتبطة به';
    } else {
        $result = dbExec("DELETE FROM " . TBL_TERMS . " WHERE Term_ID = ?", [$id], 'delete');
        if ($result) {
            $message = 'تم حذف الفصل الدراسي بنجاح';
            logActivity('delete_term', 'حذف فصل دراسي');
        } else {
            $error = 'حدث خطأ أثناء الحذف';
        }
    }
}

// إضافة/تعديل
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_term'])) {
    $term_name = cleanInput($_POST['term_name']);
    $start_date = cleanInput($_POST['start_date']);
    $end_date = cleanInput($_POST['end_date']);
    $academic_year = cleanInput($_POST['academic_year'] ?? date('Y') . '-' . (date('Y')+1));
    $is_finalized = isset($_POST['is_finalized']) ? 1 : 0;
    
    if (empty($term_name) || empty($start_date) || empty($end_date)) {
        $error = 'جميع الحقول المطلوبة يجب أن تمتلئ';
    } elseif ($start_date >= $end_date) {
        $error = 'تاريخ البداية يجب أن يكون قبل تاريخ النهاية';
    } else {
        if ($edit_id) {
            $result = dbExec("
                UPDATE " . TBL_TERMS . " SET
                    Term_Name = ?,
                    Start_Date = ?,
                    End_Date = ?,
                    Academic_Year = ?,
                    Is_Finalized = ?
                WHERE Term_ID = ?",
                [$term_name, $start_date, $end_date, $academic_year, $is_finalized, $edit_id], 'update');
            
            if ($result) {
                $message = 'تم تحديث الفصل الدراسي بنجاح';
                logActivity('update_term', 'تحديث فصل دراسي: ' . $term_name);
                $edit_id = 0;
            } else {
                $error = 'حدث خطأ أثناء التحديث';
            }
        } else {
            $result = dbExec("
                INSERT INTO " . TBL_TERMS . " 
                (Term_Name, Start_Date, End_Date, Academic_Year, Is_Finalized) 
                VALUES (?, ?, ?, ?, ?)",
                [$term_name, $start_date, $end_date, $academic_year, $is_finalized], 'insert');
            
            if ($result) {
                $message = 'تم إضافة الفصل الدراسي بنجاح';
                logActivity('add_term', 'إضافة فصل دراسي: ' . $term_name);
            } else {
                $error = 'حدث خطأ أثناء الإضافة';
            }
        }
    }
}

// جلب بيانات الفصل للتعديل
$edit_term = null;
if ($edit_id) {
    $edit_term = dbExec("SELECT * FROM " . TBL_TERMS . " WHERE Term_ID = ?", [$edit_id], 'row');
    if (!$edit_term) {
        $error = 'الفصل الدراسي غير موجود';
        $edit_id = 0;
    }
}

// جلب جميع الفصول الدراسية
$terms = dbExec("SELECT * FROM " . TBL_TERMS . " ORDER BY Start_Date", [], 'all');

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
        <a href="?add=1" class="btn btn-primary"><i class="fas fa-plus-circle"></i> إضافة فصل دراسي</a>
        <a href="settings.php" class="btn btn-secondary"><i class="fas fa-arrow-right"></i> العودة للإعدادات</a>
    </div>
</div>

<!-- استيراد CSV -->
<div id="importForm" style="display:none; margin-bottom:20px;">
    <div class="card">
        <h3><i class="fas fa-file-import"></i> استيراد فصول دراسية من CSV</h3>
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
    <h2><i class="fas fa-<?php echo $edit_id ? 'edit' : 'plus-circle' ?>"></i> <?php echo $edit_id ? 'تعديل فصل دراسي' : 'إضافة فصل دراسي جديد' ?></h2>
    <form method="POST">
        <div class="form-grid">
            <div class="form-group">
                <label>اسم الفصل <span style="color:red;">*</span></label>
                <select name="term_name" required>
                    <option value="الفصل الأول" <?php echo ($edit_term['Term_Name'] ?? '') == 'الفصل الأول' ? 'selected' : '' ?>>الفصل الأول</option>
                    <option value="الفصل الثاني" <?php echo ($edit_term['Term_Name'] ?? '') == 'الفصل الثاني' ? 'selected' : '' ?>>الفصل الثاني</option>
                    <option value="الفصل الثالث" <?php echo ($edit_term['Term_Name'] ?? '') == 'الفصل الثالث' ? 'selected' : '' ?>>الفصل الثالث</option>
                </select>
            </div>
            <div class="form-group">
                <label>تاريخ البداية <span style="color:red;">*</span></label>
                <input type="date" name="start_date" required value="<?php echo $edit_term['Start_Date'] ?? date('Y-m-d') ?>">
            </div>
            <div class="form-group">
                <label>تاريخ النهاية <span style="color:red;">*</span></label>
                <input type="date" name="end_date" required value="<?php echo $edit_term['End_Date'] ?? date('Y-m-d', strtotime('+3 months')) ?>">
            </div>
            <div class="form-group">
                <label>العام الدراسي</label>
                <input type="text" name="academic_year" value="<?php echo $edit_term['Academic_Year'] ?? date('Y') . '-' . (date('Y')+1) ?>" placeholder="مثال: 1446-1447">
            </div>
            <div class="form-group checkbox-group">
                <label><input type="checkbox" name="is_finalized" <?php echo ($edit_term['Is_Finalized'] ?? 0) ? 'checked' : '' ?>> <i class="fas fa-lock"></i> الفصل مقفل (لا يمكن تعديل الدرجات)</label>
            </div>
        </div>
        <div style="margin-top:20px;">
            <button type="submit" name="save_term" class="btn btn-primary"><i class="fas fa-save"></i> <?php echo $edit_id ? 'تحديث' : 'حفظ' ?></button>
            <?php if ($edit_id): ?><a href="terms.php" class="btn btn-danger"><i class="fas fa-times"></i> إلغاء</a><?php endif; ?>
        </div>
    </form>
</div>
<?php endif; ?>

<!-- قائمة الفصول الدراسية -->
<div class="card">
    <h2><i class="fas fa-list"></i> قائمة الفصول الدراسية (<?php echo count($terms) ?>)</h2>
    
    <?php if (empty($terms)): ?>
        <p style="text-align:center; color:#666; padding:30px;"><i class="fas fa-calendar-alt" style="font-size:3em; opacity:0.5;"></i><br>لا توجد فصول دراسية مضافة بعد</p>
    <?php else: ?>
        <table id="termsTable">
            <thead>
                <tr>
                    <th>#</th>
                    <th>الفصل</th>
                    <th>تاريخ البداية</th>
                    <th>تاريخ النهاية</th>
                    <th>العام الدراسي</th>
                    <th>الحالة</th>
                    <th>إجراءات</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $today = date('Y-m-d');
                foreach ($terms as $index => $term): 
                    $is_current = ($today >= $term['Start_Date'] && $today <= $term['End_Date']);
                ?>
                    <tr>
                        <td><?php echo $index + 1 ?></td>
                        <td><span class="badge badge-info"><?php echo htmlspecialchars($term['Term_Name']) ?></span></td>
                        <td><?php echo $term['Start_Date'] ?></td>
                        <td><?php echo $term['End_Date'] ?></td>
                        <td><?php echo htmlspecialchars($term['Academic_Year'] ?? '-') ?></td>
                        <td>
                            <?php if ($term['Is_Finalized']): ?>
                                <span class="badge badge-secondary"><i class="fas fa-lock"></i> مقفل</span>
                            <?php elseif ($is_current): ?>
                                <span class="badge badge-success"><i class="fas fa-check-circle"></i> نشط</span>
                            <?php elseif ($today < $term['Start_Date']): ?>
                                <span class="badge badge-info"><i class="fas fa-clock"></i> قادم</span>
                            <?php else: ?>
                                <span class="badge badge-secondary"><i class="fas fa-history"></i> منتهي</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <a href="?edit=<?php echo $term['Term_ID'] ?>" class="action-btn edit-btn" title="تعديل"><i class="fas fa-edit"></i></a>
                            <a href="?delete=<?php echo $term['Term_ID'] ?>" class="action-btn delete-btn" title="حذف" onclick="return confirm('هل أنت متأكد من حذف هذا الفصل الدراسي؟\nسيتم حذف جميع الدرجات النهائية المرتبطة به')"><i class="fas fa-trash"></i></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<!-- إحصائيات -->
<div class="stats-grid" style="margin-top:30px;">
    <div class="stat-card">
        <i class="fas fa-calendar-check" style="font-size:2em; color:var(--success);"></i>
        <h3><?php echo count(array_filter($terms, function($t) use ($today) { return $today >= $t['Start_Date'] && $today <= $t['End_Date']; })); ?></h3>
        <p>فصول نشطة حالياً</p>
    </div>
    <div class="stat-card">
        <i class="fas fa-lock" style="font-size:2em; color:var(--danger);"></i>
        <h3><?php echo count(array_filter($terms, fn($t) => $t['Is_Finalized'])); ?></h3>
        <p>فصول مقفلة</p>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
function searchTable() {
    const input = document.getElementById('searchInput');
    if (!input) return;
    const filter = input.value.toLowerCase();
    const table = document.getElementById('termsTable');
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