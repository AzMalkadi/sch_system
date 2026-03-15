<?php
/**
 * إدارة الإحالات - Referrals Management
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
$page_title = 'إدارة الإحالات';
$section_title = 'الإحالات';

// =============================================================================
// معالجة العمليات (Logic)
// =============================================================================

$message = '';
$error = '';
$edit_id = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;

// ==========================================
// تحديث حالة إحالة
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_referral'])) {
    $referral_id = (int)$_POST['referral_id'];
    $status = $_POST['status'];
    $admin_notes = clean($_POST['admin_notes'] ?? '');
    
    if (updateReferral($referral_id, $status, $admin_notes)) {
        $_SESSION['message'] = 'تم تحديث حالة الإحالة بنجاح';
        logAct('update_referral', 'تحديث حالة إحالة');
        redirect('referrals.php');
    } else {
        $error = 'حدث خطأ أثناء التحديث';
    }
}

// ==========================================
// حذف إحالة
// ==========================================
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    
    // يمكن حذف الإحالات المغلقة فقط
    $status = dbVal("SELECT Status FROM " . TBL_REFERRALS . " WHERE Referral_ID = ?", [$id]);
    
    if ($status == 'closed' || $status == 'completed') {
        if (dbDel("DELETE FROM " . TBL_REFERRALS . " WHERE Referral_ID = ?", [$id])) {
            $_SESSION['message'] = 'تم حذف الإحالة بنجاح';
            logAct('delete_referral', 'حذف إحالة');
        } else {
            $error = 'حدث خطأ أثناء الحذف';
        }
    } else {
        $error = 'لا يمكن حذف الإحالات النشطة';
    }
    redirect('referrals.php');
}

// ==========================================
// تصدير CSV
// ==========================================
if (isset($_GET['export']) && $_GET['export'] == 'csv') {
    $role_filter = isset($_GET['role']) ? $_GET['role'] : null;
    $status_filter = isset($_GET['status']) ? $_GET['status'] : null;
    
    $referrals = allReferrals($role_filter, $status_filter);
    
    $headers = ['Referral_ID', 'التاريخ', 'الطالب', 'الفصل', 'المعلم', 'السبب', 'الجهة', 'الحالة', 'ملاحظات المعلم', 'ملاحظات الإدارة'];
    $data = [];
    
    $role_names = ['counselor' => 'مرشد', 'vice_principal' => 'وكيل'];
    $status_names = ['new' => 'جديد', 'processing' => 'قيد المعالجة', 'completed' => 'مكتمل', 'closed' => 'مغلق'];
    
    foreach ($referrals as $r) {
        $data[] = [
            $r['Referral_ID'],
            $r['Created_At'],
            $r['Student_Name'],
            $r['Class_Name'],
            $r['tname'],
            statusName($r['Reason_Code']),
            $role_names[$r['To_Role']] ?? $r['To_Role'],
            $status_names[$r['Status']] ?? $r['Status'],
            $r['Teacher_Notes'] ?? '',
            $r['Admin_Notes'] ?? ''
        ];
    }
    
    exportCSV($data, $headers, 'referrals_' . date('Y-m-d') . '.csv');
    exit();
}

// ==========================================
// تحميل نموذج CSV
// ==========================================
if (isset($_GET['template']) && $_GET['template'] == 'csv') {
    $headers = ['Referral_ID', 'التاريخ', 'الطالب', 'الفصل', 'المعلم', 'السبب', 'الجهة', 'الحالة', 'ملاحظات المعلم', 'ملاحظات الإدارة'];
    $samples = [
        ['', date('Y-m-d H:i:s'), 'محمد أحمد', '1a', 'أحمد علي', 'مشاغب', 'مرشد', 'جديد', 'تكرار الشغب', ''],
    ];
    exportCSV($samples, $headers, 'referrals_template.csv');
    exit();
}

// =============================================================================
// جلب البيانات للعرض
// =============================================================================

// الفلاتر
$role_filter = isset($_GET['role']) ? $_GET['role'] : 'all';
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-01');
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d');

// جلب الإحالات مع الفلاتر
$sql = "SELECT r.*, s.Student_Name, s.Class_ID, c.Class_Name, u.Full_Name as tname,
               (SELECT COUNT(*) FROM " . TBL_EVIDENCE . " e WHERE e.Related_To_Type = 'referral' AND e.Related_To_ID = r.Referral_ID) as evidence_count
        FROM " . TBL_REFERRALS . " r
        JOIN " . TBL_STUDENTS . " s ON r.Student_ID = s.Student_ID
        JOIN " . TBL_CLASSES . " c ON s.Class_ID = c.Class_ID
        JOIN " . TBL_USERS . " u ON r.From_Teacher = u.User_ID
        WHERE r.Created_At BETWEEN ? AND ?";
$params = [$date_from . ' 00:00:00', $date_to . ' 23:59:59'];

if ($role_filter != 'all') {
    $sql .= " AND r.To_Role = ?";
    $params[] = $role_filter;
}
if ($status_filter != 'all') {
    $sql .= " AND r.Status = ?";
    $params[] = $status_filter;
}

$sql .= " ORDER BY r.Created_At DESC";
$referrals = dbAll($sql, $params);

// إحصائيات
$stats = [
    'total' => count($referrals),
    'new' => dbVal("SELECT COUNT(*) FROM " . TBL_REFERRALS . " WHERE Status = 'new'"),
    'processing' => dbVal("SELECT COUNT(*) FROM " . TBL_REFERRALS . " WHERE Status = 'processing'"),
    'completed' => dbVal("SELECT COUNT(*) FROM " . TBL_REFERRALS . " WHERE Status = 'completed'"),
    'counselor' => dbVal("SELECT COUNT(*) FROM " . TBL_REFERRALS . " WHERE To_Role = 'counselor'"),
    'vice' => dbVal("SELECT COUNT(*) FROM " . TBL_REFERRALS . " WHERE To_Role = 'vice_principal'")
];

// جلب إحالة محددة للعرض التفصيلي
$selected_referral = null;
if (isset($_GET['view']) && is_numeric($_GET['view'])) {
    $view_id = (int)$_GET['view'];
    foreach ($referrals as $r) {
        if ($r['Referral_ID'] == $view_id) {
            $selected_referral = $r;
            // جلب الشواهد المرتبطة
            $selected_referral['evidence'] = getEvidence('referral', $view_id);
            break;
        }
    }
}

// معالجة الرسائل
$message = $_SESSION['message'] ?? $message;
$error = $_SESSION['error'] ?? $error;
unset($_SESSION['message'], $_SESSION['error']);

// جلب قائمة الفصول للفلتر
$classes = allClasses();

// =============================================================================
// UI - العرض
// =============================================================================

include '../includes/header.php';
?>

<style>
.referral-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 15px;
    margin-bottom: 25px;
}

.stat-mini-card {
    background: white;
    padding: 15px;
    border-radius: 8px;
    text-align: center;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    border-bottom: 3px solid;
}

.stat-mini-card.new { border-bottom-color: #dc3545; }
.stat-mini-card.processing { border-bottom-color: #ffc107; }
.stat-mini-card.completed { border-bottom-color: #28a745; }
.stat-mini-card.counselor { border-bottom-color: var(--info); }
.stat-mini-card.vice { border-bottom-color: var(--warning); }

.stat-number {
    font-size: 1.8em;
    font-weight: bold;
    color: var(--primary);
}

.referral-card {
    background: white;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 15px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    border-right: 4px solid;
    transition: transform 0.2s;
}

.referral-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.2);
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
    font-size: 1.2em;
    font-weight: bold;
    color: var(--primary);
}

.class-badge {
    background: #e2f0fd;
    padding: 3px 8px;
    border-radius: 12px;
    font-size: 0.8em;
}

.reason-box {
    background: #fff3cd;
    padding: 10px;
    border-radius: 5px;
    margin-bottom: 10px;
    font-size: 1.1em;
}

.teacher-info {
    color: #666;
    font-size: 0.9em;
    margin-bottom: 10px;
}

.notes-box {
    background: #f8f9fa;
    padding: 10px;
    border-radius: 5px;
    margin-bottom: 10px;
    font-size: 0.95em;
}

.evidence-badge {
    display: inline-block;
    background: var(--info);
    color: white;
    padding: 2px 8px;
    border-radius: 12px;
    font-size: 0.8em;
    margin-left: 5px;
}

.status-badge {
    display: inline-block;
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 0.85em;
    font-weight: bold;
}

.status-new { background: #dc3545; color: white; }
.status-processing { background: #ffc107; color: #1e3c72; }
.status-completed { background: #28a745; color: white; }
.status-closed { background: #6c757d; color: white; }

.filter-bar {
    background: white;
    padding: 20px;
    border-radius: 10px;
    margin-bottom: 25px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    display: flex;
    gap: 15px;
    flex-wrap: wrap;
    align-items: center;
}

.filter-bar select, .filter-bar input {
    padding: 10px;
    border: 2px solid var(--border);
    border-radius: 8px;
    min-width: 150px;
    flex: 1;
}

.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0,0,0,0.5);
    z-index: 2000;
    align-items: center;
    justify-content: center;
}

.modal-content {
    background: white;
    padding: 30px;
    border-radius: 10px;
    max-width: 600px;
    width: 90%;
    max-height: 80vh;
    overflow-y: auto;
}

.evidence-image {
    max-width: 100%;
    border-radius: 5px;
    margin: 10px 0;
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

.btn-view { background: var(--info); }
.btn-edit { background: var(--warning); color: var(--dark); }
.btn-delete { background: var(--danger); }

.evidence-link {
    display: inline-block;
    background: var(--info);
    color: white;
    padding: 5px 12px;
    border-radius: 5px;
    text-decoration: none;
    font-size: 0.9em;
    margin-top: 5px;
}

.empty-state {
    text-align: center;
    padding: 50px;
    color: #999;
}

.empty-state i {
    font-size: 4em;
    margin-bottom: 20px;
}
</style>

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
    <div class="referral-stats">
        <div class="stat-mini-card new">
            <div class="stat-number"><?= $stats['new'] ?></div>
            <div>إحالات جديدة</div>
        </div>
        <div class="stat-mini-card processing">
            <div class="stat-number"><?= $stats['processing'] ?></div>
            <div>قيد المعالجة</div>
        </div>
        <div class="stat-mini-card completed">
            <div class="stat-number"><?= $stats['completed'] ?></div>
            <div>مكتملة</div>
        </div>
        <div class="stat-mini-card counselor">
            <div class="stat-number"><?= $stats['counselor'] ?></div>
            <div>للمرشد</div>
        </div>
        <div class="stat-mini-card vice">
            <div class="stat-number"><?= $stats['vice'] ?></div>
            <div>للوكيل</div>
        </div>
    </div>

    <!-- ===== شريط الفلاتر والإجراءات ===== -->
    <div class="filter-bar">
        <select id="roleFilter" onchange="applyFilters()">
            <option value="all" <?= $role_filter == 'all' ? 'selected' : '' ?>>جميع الجهات</option>
            <option value="counselor" <?= $role_filter == 'counselor' ? 'selected' : '' ?>>المرشد</option>
            <option value="vice_principal" <?= $role_filter == 'vice_principal' ? 'selected' : '' ?>>الوكيل</option>
        </select>
        
        <select id="statusFilter" onchange="applyFilters()">
            <option value="all" <?= $status_filter == 'all' ? 'selected' : '' ?>>جميع الحالات</option>
            <option value="new" <?= $status_filter == 'new' ? 'selected' : '' ?>>جديد</option>
            <option value="processing" <?= $status_filter == 'processing' ? 'selected' : '' ?>>قيد المعالجة</option>
            <option value="completed" <?= $status_filter == 'completed' ? 'selected' : '' ?>>مكتمل</option>
            <option value="closed" <?= $status_filter == 'closed' ? 'selected' : '' ?>>مغلق</option>
        </select>
        
        <input type="date" id="dateFrom" value="<?= $date_from ?>" onchange="applyFilters()">
        <input type="date" id="dateTo" value="<?= $date_to ?>" onchange="applyFilters()">
        
        <div class="action-buttons">
            <a href="?export=csv&role=<?= $role_filter ?>&status=<?= $status_filter ?>" class="btn btn-success">
                <i class="fas fa-download"></i> تصدير CSV
            </a>
            <a href="?template=csv" class="btn btn-info">
                <i class="fas fa-file-csv"></i> نموذج CSV
            </a>
        </div>
    </div>

    <!-- ===== عرض الإحالة المحددة (إن وجدت) ===== -->
    <?php if ($selected_referral): ?>
        <div class="card">
            <div class="referral-header">
                <h2>
                    <i class="fas fa-file-alt"></i>
                    تفاصيل الإحالة #<?= $selected_referral['Referral_ID'] ?>
                </h2>
                <a href="referrals.php" class="btn btn-secondary">العودة للقائمة</a>
            </div>
            
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                <div>
                    <h3>معلومات الطالب</h3>
                    <p><strong>الاسم:</strong> <?= htmlspecialchars($selected_referral['Student_Name']) ?></p>
                    <p><strong>الفصل:</strong> <?= htmlspecialchars($selected_referral['Class_Name']) ?></p>
                </div>
                <div>
                    <h3>معلومات المعلم</h3>
                    <p><strong>الاسم:</strong> <?= htmlspecialchars($selected_referral['tname']) ?></p>
                    <p><strong>التاريخ:</strong> <?= fDateAr($selected_referral['Created_At']) ?></p>
                </div>
            </div>
            
            <div class="reason-box">
                <?= statusIcon($selected_referral['Reason_Code']) ?> 
                <?= statusName($selected_referral['Reason_Code']) ?>
            </div>
            
            <?php if (!empty($selected_referral['Teacher_Notes'])): ?>
                <div class="notes-box">
                    <strong>ملاحظات المعلم:</strong><br>
                    <?= nl2br(htmlspecialchars($selected_referral['Teacher_Notes'])) ?>
                </div>
            <?php endif; ?>
            
            <!-- الشواهد -->
            <?php if (!empty($selected_referral['evidence'])): ?>
                <h3>الشواهد المرفوعة</h3>
                <div style="display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 20px;">
                    <?php foreach ($selected_referral['evidence'] as $ev): ?>
                        <a href="#" onclick="showEvidence('<?= $ev['File_Path'] ?>')" class="evidence-link">
                            <i class="fas fa-file"></i> شاهد <?= $ev['Evidence_ID'] ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            
            <!-- نموذج تحديث الحالة -->
            <div style="margin-top: 20px; padding-top: 20px; border-top: 1px solid var(--border);">
                <h3>تحديث الحالة</h3>
                <form method="POST">
                    <input type="hidden" name="referral_id" value="<?= $selected_referral['Referral_ID'] ?>">
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label>الحالة الجديدة</label>
                            <select name="status">
                                <option value="new" <?= $selected_referral['Status'] == 'new' ? 'selected' : '' ?>>جديد</option>
                                <option value="processing" <?= $selected_referral['Status'] == 'processing' ? 'selected' : '' ?>>قيد المعالجة</option>
                                <option value="completed" <?= $selected_referral['Status'] == 'completed' ? 'selected' : '' ?>>مكتمل</option>
                                <option value="closed" <?= $selected_referral['Status'] == 'closed' ? 'selected' : '' ?>>مغلق</option>
                            </select>
                        </div>
                        
                        <div class="form-group" style="grid-column: span 2;">
                            <label>ملاحظات الإدارة</label>
                            <textarea name="admin_notes" rows="4"><?= htmlspecialchars($selected_referral['Admin_Notes'] ?? '') ?></textarea>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" name="update_referral" class="btn btn-primary">
                            <i class="fas fa-save"></i> تحديث الحالة
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <!-- ===== قائمة الإحالات ===== -->
    <div class="card">
        <h2>
            <i class="fas fa-list"></i>
            قائمة الإحالات (<?= $stats['total'] ?>)
        </h2>
        
        <?php if (empty($referrals)): ?>
            <div class="empty-state">
                <i class="fas fa-inbox"></i>
                <p>لا توجد إحالات في الفترة المحددة</p>
            </div>
        <?php else: ?>
            <?php foreach ($referrals as $r): ?>
                <div class="referral-card <?= $r['Status'] ?>" id="ref-<?= $r['Referral_ID'] ?>">
                    <div class="referral-header">
                        <div>
                            <span class="student-name"><?= htmlspecialchars($r['Student_Name']) ?></span>
                            <span class="class-badge"><?= htmlspecialchars($r['Class_Name']) ?></span>
                            <?php if ($r['evidence_count'] > 0): ?>
                                <span class="evidence-badge">
                                    <i class="fas fa-paperclip"></i> <?= $r['evidence_count'] ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <span class="status-badge status-<?= $r['Status'] ?>">
                            <?php 
                                $status_names = ['new'=>'جديد', 'processing'=>'قيد المعالجة', 'completed'=>'مكتمل', 'closed'=>'مغلق'];
                                echo $status_names[$r['Status']];
                            ?>
                        </span>
                    </div>
                    
                    <div class="reason-box">
                        <?= statusIcon($r['Reason_Code']) ?> 
                        <?= statusName($r['Reason_Code']) ?>
                    </div>
                    
                    <div class="teacher-info">
                        <i class="fas fa-chalkboard-teacher"></i> <?= htmlspecialchars($r['tname']) ?> |
                        <i class="fas fa-user-tag"></i> إلى: <?= $r['To_Role'] == 'counselor' ? 'مرشد' : 'وكيل' ?> |
                        <i class="fas fa-calendar"></i> <?= fDate($r['Created_At']) ?>
                    </div>
                    
                    <?php if (!empty($r['Teacher_Notes'])): ?>
                        <div class="notes-box">
                            <strong>ملاحظات المعلم:</strong><br>
                            <?= nl2br(htmlspecialchars(substr($r['Teacher_Notes'], 0, 150))) ?>
                            <?php if (strlen($r['Teacher_Notes']) > 150): ?>...<?php endif; ?>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($r['Admin_Notes'])): ?>
                        <div class="notes-box" style="background: #e2f0fd;">
                            <strong>ملاحظات الإدارة:</strong><br>
                            <?= nl2br(htmlspecialchars(substr($r['Admin_Notes'], 0, 150))) ?>
                            <?php if (strlen($r['Admin_Notes']) > 150): ?>...<?php endif; ?>
                        </div>
                    <?php endif; ?>
                    
                    <div style="display: flex; gap: 10px; margin-top: 15px;">
                        <a href="?view=<?= $r['Referral_ID'] ?>" class="btn-icon btn-view" title="عرض التفاصيل">
                            <i class="fas fa-eye"></i>
                        </a>
                        
                        <?php if ($r['Status'] == 'closed' || $r['Status'] == 'completed'): ?>
                            <a href="?delete=<?= $r['Referral_ID'] ?>" class="btn-icon btn-delete" 
                               onclick="return confirm('هل أنت متأكد من حذف هذه الإحالة؟')" title="حذف">
                                <i class="fas fa-trash"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- نافذة عرض الشواهد -->
<div id="evidenceModal" class="modal">
    <div class="modal-content">
        <span onclick="closeModal()" style="float: left; cursor: pointer; font-size: 1.5em;">&times;</span>
        <h3>الشاهد</h3>
        <img id="evidenceImage" src="" alt="شاهد" class="evidence-image" style="display:none;">
        <iframe id="evidencePdf" src="" style="width:100%; height:500px; display:none;"></iframe>
    </div>
</div>

<script>
function applyFilters() {
    let role = document.getElementById('roleFilter').value;
    let status = document.getElementById('statusFilter').value;
    let dateFrom = document.getElementById('dateFrom').value;
    let dateTo = document.getElementById('dateTo').value;
    
    let url = new URL(window.location.href);
    url.searchParams.set('role', role);
    url.searchParams.set('status', status);
    url.searchParams.set('date_from', dateFrom);
    url.searchParams.set('date_to', dateTo);
    
    window.location.href = url.toString();
}

function showEvidence(path) {
    let modal = document.getElementById('evidenceModal');
    let img = document.getElementById('evidenceImage');
    let pdf = document.getElementById('evidencePdf');
    
    if (path.match(/\.(jpg|jpeg|png|gif)$/i)) {
        img.src = '../' + path;
        img.style.display = 'block';
        pdf.style.display = 'none';
    } else {
        pdf.src = '../' + path;
        pdf.style.display = 'block';
        img.style.display = 'none';
    }
    
    modal.style.display = 'flex';
}

function closeModal() {
    document.getElementById('evidenceModal').style.display = 'none';
}

// إغلاق بالنقر خارج النافذة
document.getElementById('evidenceModal').addEventListener('click', function(e) {
    if (e.target === this) closeModal();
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