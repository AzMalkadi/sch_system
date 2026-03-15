<?php
/**
 * إدارة إحالات المرشد - Counselor Referrals
 * الإصدار: 7.4 (نسخة كاملة)
 * التاريخ: 10 مارس 2026
 */

// =============================================================================
// Header
// =============================================================================

define('ACCESS_ALLOWED', true);
require_once '../config.php';
require_once '../conn.php';
require_once '../functions.php';
require_once '../auth.php';

checkCounselor();
// ===== عناوين الصفحة =====
$page_title = 'إدارة الإحالات';
$section_title = 'الإحالات';

$current_user = currentUser();

// =============================================================================
// معالجة العمليات
// =============================================================================

$message = '';
$error = '';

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
// حذف إحالة (للإحالات المغلقة فقط)
// ==========================================
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    
    $status = dbVal("SELECT Status FROM " . TBL_REFERRALS . " WHERE Referral_ID = ?", [$id]);
    
    if ($status == 'closed') {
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

// =============================================================================
// الفلاتر
// =============================================================================

$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';
$class_filter = isset($_GET['class']) ? $_GET['class'] : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-01');
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d');

// =============================================================================
// جلب البيانات
// =============================================================================

// جلب الإحالات مع الفلاتر
$sql = "SELECT r.*, s.Student_Name, s.Class_ID, c.Class_Name, u.Full_Name as Teacher_Name,
               (SELECT COUNT(*) FROM " . TBL_EVIDENCE . " e WHERE e.Related_To_Type = 'referral' AND e.Related_To_ID = r.Referral_ID) as evidence_count
        FROM " . TBL_REFERRALS . " r
        JOIN " . TBL_STUDENTS . " s ON r.Student_ID = s.Student_ID
        JOIN " . TBL_CLASSES . " c ON s.Class_ID = c.Class_ID
        JOIN " . TBL_USERS . " u ON r.From_Teacher = u.User_ID
        WHERE r.To_Role = 'counselor'";
$params = [];

if ($status_filter != 'all') {
    $sql .= " AND r.Status = ?";
    $params[] = $status_filter;
}

if (!empty($class_filter)) {
    $sql .= " AND s.Class_ID = ?";
    $params[] = $class_filter;
}

$sql .= " AND DATE(r.Created_At) BETWEEN ? AND ?";
$params[] = $date_from;
$params[] = $date_to;

$sql .= " ORDER BY r.Created_At DESC";
$referrals = dbAll($sql, $params);

// إحصائيات
$stats = [
    'new' => dbVal("SELECT COUNT(*) FROM " . TBL_REFERRALS . " WHERE To_Role = 'counselor' AND Status = 'new'"),
    'processing' => dbVal("SELECT COUNT(*) FROM " . TBL_REFERRALS . " WHERE To_Role = 'counselor' AND Status = 'processing'"),
    'completed' => dbVal("SELECT COUNT(*) FROM " . TBL_REFERRALS . " WHERE To_Role = 'counselor' AND Status = 'completed'"),
    'closed' => dbVal("SELECT COUNT(*) FROM " . TBL_REFERRALS . " WHERE To_Role = 'counselor' AND Status = 'closed'")
];

// جلب قائمة الفصول للفلتر
$classes = allClasses();

// جلب إحالة محددة للعرض التفصيلي
$selected_referral = null;
if (isset($_GET['view']) && is_numeric($_GET['view'])) {
    $view_id = (int)$_GET['view'];
    foreach ($referrals as $r) {
        if ($r['Referral_ID'] == $view_id) {
            $selected_referral = $r;
            $selected_referral['evidence'] = getEvidence('referral', $view_id);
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
.referrals-container {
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
    transition: transform 0.2s;
}

.stat-card:hover {
    transform: translateY(-5px);
}

.stat-card.new { border-bottom-color: #dc3545; }
.stat-card.processing { border-bottom-color: #ffc107; }
.stat-card.completed { border-bottom-color: #28a745; }
.stat-card.closed { border-bottom-color: #6c757d; }

.filter-section {
    background: white;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 25px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
}

.filter-form {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 15px;
    align-items: end;
}

.filter-group {
    display: flex;
    flex-direction: column;
}

.filter-group label {
    margin-bottom: 5px;
    font-size: 0.9em;
    color: #666;
}

.referral-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.referral-card {
    background: white;
    border-radius: 10px;
    padding: 20px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    border-right: 4px solid;
    transition: all 0.3s;
}

.referral-card:hover {
    transform: translateY(-5px);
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
    padding: 2px 8px;
    border-radius: 12px;
    font-size: 0.8em;
    margin-right: 10px;
}

.status-badge {
    padding: 3px 10px;
    border-radius: 20px;
    font-size: 0.8em;
    font-weight: bold;
}

.status-new { background: #dc3545; color: white; }
.status-processing { background: #ffc107; color: #1e3c72; }
.status-completed { background: #28a745; color: white; }
.status-closed { background: #6c757d; color: white; }

.reason-box {
    background: #fff3cd;
    padding: 10px;
    border-radius: 5px;
    margin-bottom: 10px;
    display: inline-block;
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
    font-size: 0.7em;
    margin-left: 5px;
}

.card-actions {
    display: flex;
    gap: 10px;
    margin-top: 15px;
}

.btn-action {
    padding: 8px 15px;
    border-radius: 5px;
    text-decoration: none;
    font-size: 0.9em;
    transition: all 0.3s;
    display: inline-flex;
    align-items: center;
    gap: 5px;
}

.btn-view { background: var(--info); color: white; }
.btn-edit { background: var(--warning); color: var(--dark); }
.btn-delete { background: var(--danger); color: white; }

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

.empty-state {
    text-align: center;
    padding: 60px;
    background: white;
    border-radius: 10px;
    color: #999;
    grid-column: 1 / -1;
}

.empty-state i {
    font-size: 4em;
    margin-bottom: 20px;
}

.pagination {
    display: flex;
    justify-content: center;
    gap: 10px;
    margin-top: 30px;
}

.page-link {
    padding: 8px 15px;
    border-radius: 5px;
    background: white;
    color: var(--dark);
    text-decoration: none;
    transition: all 0.2s;
}

.page-link:hover {
    background: var(--primary);
    color: white;
}

.page-link.active {
    background: var(--primary);
    color: white;
}
</style>

<div class="referrals-container">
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
        <div class="stat-card new">
            <div class="stat-number"><?= $stats['new'] ?></div>
            <div class="stat-label">جديدة</div>
        </div>
        <div class="stat-card processing">
            <div class="stat-number"><?= $stats['processing'] ?></div>
            <div class="stat-label">قيد المعالجة</div>
        </div>
        <div class="stat-card completed">
            <div class="stat-number"><?= $stats['completed'] ?></div>
            <div class="stat-label">مكتملة</div>
        </div>
        <div class="stat-card closed">
            <div class="stat-number"><?= $stats['closed'] ?></div>
            <div class="stat-label">مغلقة</div>
        </div>
    </div>

    <!-- ===== قسم الفلاتر ===== -->
    <div class="filter-section">
        <form method="GET" class="filter-form">
            <div class="filter-group">
                <label>الحالة</label>
                <select name="status">
                    <option value="all" <?= $status_filter == 'all' ? 'selected' : '' ?>>جميع الحالات</option>
                    <option value="new" <?= $status_filter == 'new' ? 'selected' : '' ?>>جديدة</option>
                    <option value="processing" <?= $status_filter == 'processing' ? 'selected' : '' ?>>قيد المعالجة</option>
                    <option value="completed" <?= $status_filter == 'completed' ? 'selected' : '' ?>>مكتملة</option>
                    <option value="closed" <?= $status_filter == 'closed' ? 'selected' : '' ?>>مغلقة</option>
                </select>
            </div>
            
            <div class="filter-group">
                <label>الفصل</label>
                <select name="class">
                    <option value="">جميع الفصول</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?= htmlspecialchars($c['Class_ID']) ?>" 
                            <?= $class_filter == $c['Class_ID'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($c['Class_Name'] ?? $c['Class_ID']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="filter-group">
                <label>من تاريخ</label>
                <input type="date" name="date_from" value="<?= $date_from ?>">
            </div>
            
            <div class="filter-group">
                <label>إلى تاريخ</label>
                <input type="date" name="date_to" value="<?= $date_to ?>">
            </div>
            
            <div class="filter-group">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-search"></i> تطبيق
                </button>
            </div>
        </form>
    </div>

    <?php if ($selected_referral): ?>
        <!-- ===== عرض تفاصيل إحالة محددة ===== -->
        <div class="card">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h2>
                    <i class="fas fa-file-alt"></i>
                    تفاصيل الإحالة #<?= $selected_referral['Referral_ID'] ?>
                </h2>
                <a href="referrals.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-right"></i> العودة
                </a>
            </div>
            
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                <div>
                    <h3>معلومات الطالب</h3>
                    <p><strong>الاسم:</strong> <?= htmlspecialchars($selected_referral['Student_Name']) ?></p>
                    <p><strong>الفصل:</strong> <?= htmlspecialchars($selected_referral['Class_Name']) ?></p>
                </div>
                <div>
                    <h3>معلومات المعلم</h3>
                    <p><strong>الاسم:</strong> <?= htmlspecialchars($selected_referral['Teacher_Name']) ?></p>
                    <p><strong>التاريخ:</strong> <?= fDateAr($selected_referral['Created_At']) ?></p>
                </div>
            </div>
            
            <div style="margin-bottom: 20px;">
                <h3>تفاصيل الإحالة</h3>
                <p><strong>السبب:</strong> <?= statusIcon($selected_referral['Reason_Code']) ?> <?= statusName($selected_referral['Reason_Code']) ?></p>
                <p><strong>الحالة:</strong> 
                    <span class="status-badge status-<?= $selected_referral['Status'] ?>">
                        <?php 
                            $status_names = ['new'=>'جديد', 'processing'=>'قيد المعالجة', 'completed'=>'مكتمل', 'closed'=>'مغلق'];
                            echo $status_names[$selected_referral['Status']];
                        ?>
                    </span>
                </p>
            </div>
            
            <?php if (!empty($selected_referral['Teacher_Notes'])): ?>
                <div class="notes-box">
                    <strong>ملاحظات المعلم:</strong><br>
                    <?= nl2br(htmlspecialchars($selected_referral['Teacher_Notes'])) ?>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($selected_referral['Admin_Notes'])): ?>
                <div class="notes-box" style="background: #e2f0fd;">
                    <strong>ملاحظات الإدارة:</strong><br>
                    <?= nl2br(htmlspecialchars($selected_referral['Admin_Notes'])) ?>
                </div>
            <?php endif; ?>
            
            <!-- الشواهد -->
            <?php if (!empty($selected_referral['evidence'])): ?>
                <h3 style="margin-bottom: 10px;">الشواهد المرفوعة</h3>
                <div style="display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 20px;">
                    <?php foreach ($selected_referral['evidence'] as $ev): ?>
                        <a href="#" onclick="showEvidence('<?= $ev['File_Path'] ?>')" class="btn btn-info">
                            <i class="fas fa-file"></i> شاهد <?= $ev['Evidence_ID'] ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            
            <!-- نموذج تحديث الحالة -->
            <div style="margin-top: 30px; padding-top: 20px; border-top: 2px solid var(--border);">
                <h3>تحديث الحالة</h3>
                <form method="POST">
                    <input type="hidden" name="referral_id" value="<?= $selected_referral['Referral_ID'] ?>">
                    
                    <div class="form-grid" style="grid-template-columns: 1fr 2fr;">
                        <div class="form-group">
                            <label>الحالة الجديدة</label>
                            <select name="status">
                                <option value="new" <?= $selected_referral['Status'] == 'new' ? 'selected' : '' ?>>جديد</option>
                                <option value="processing" <?= $selected_referral['Status'] == 'processing' ? 'selected' : '' ?>>قيد المعالجة</option>
                                <option value="completed" <?= $selected_referral['Status'] == 'completed' ? 'selected' : '' ?>>مكتمل</option>
                                <option value="closed" <?= $selected_referral['Status'] == 'closed' ? 'selected' : '' ?>>مغلق</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label>ملاحظات الإرشاد</label>
                            <textarea name="admin_notes" rows="3"><?= htmlspecialchars($selected_referral['Admin_Notes'] ?? '') ?></textarea>
                        </div>
                    </div>
                    
                    <button type="submit" name="update_referral" class="btn btn-primary">
                        <i class="fas fa-save"></i> تحديث الحالة
                    </button>
                </form>
            </div>
        </div>
    <?php else: ?>
        <!-- ===== قائمة الإحالات ===== -->
        <?php if (empty($referrals)): ?>
            <div class="empty-state">
                <i class="fas fa-inbox"></i>
                <h3>لا توجد إحالات</h3>
                <p>لا توجد إحالات تطابق معايير البحث</p>
            </div>
        <?php else: ?>
            <div class="referral-grid">
                <?php foreach ($referrals as $ref): ?>
                    <div class="referral-card <?= $ref['Status'] ?>">
                        <div class="referral-header">
                            <div>
                                <span class="student-name"><?= htmlspecialchars($ref['Student_Name']) ?></span>
                                <span class="class-badge"><?= htmlspecialchars($ref['Class_Name']) ?></span>
                                <?php if ($ref['evidence_count'] > 0): ?>
                                    <span class="evidence-badge">
                                        <i class="fas fa-paperclip"></i> <?= $ref['evidence_count'] ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <span class="status-badge status-<?= $ref['Status'] ?>">
                                <?php 
                                    $status_names = ['new'=>'جديد', 'processing'=>'قيد المعالجة', 'completed'=>'مكتمل', 'closed'=>'مغلق'];
                                    echo $status_names[$ref['Status']];
                                ?>
                            </span>
                        </div>
                        
                        <div class="reason-box">
                            <?= statusIcon($ref['Reason_Code']) ?> 
                            <?= statusName($ref['Reason_Code']) ?>
                        </div>
                        
                        <div class="teacher-info">
                            <i class="fas fa-chalkboard-teacher"></i> <?= htmlspecialchars($ref['Teacher_Name']) ?>
                        </div>
                        
                        <?php if (!empty($ref['Teacher_Notes'])): ?>
                            <div class="notes-box">
                                <?= nl2br(htmlspecialchars(substr($ref['Teacher_Notes'], 0, 100))) ?>
                                <?php if (strlen($ref['Teacher_Notes']) > 100): ?>...<?php endif; ?>
                            </div>
                        <?php endif; ?>
                        
                        <div style="margin-top: 15px;">
                            <a href="?view=<?= $ref['Referral_ID'] ?>" class="btn-action btn-view">
                                <i class="fas fa-eye"></i> عرض التفاصيل
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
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
function showEvidence(path) {
    const modal = document.getElementById('evidenceModal');
    const img = document.getElementById('evidenceImage');
    const pdf = document.getElementById('evidencePdf');
    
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