<?php
/**
 * صفحة الإشعارات والتنبيهات - Notifications Page
 * الإصدار: 7.3 (نسخة كاملة)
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

// أي مستخدم مسجل يمكنه رؤية إشعاراته
checkLogin();

// ===== عناوين الصفحة =====
$page_title = 'مركز الإشعارات';
$section_title = 'الإشعارات';

// =============================================================================
// معالجة العمليات
// =============================================================================

$message = '';
$error = '';

// تحديد عدد الإشعارات في الصفحة
$per_page = 20;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $per_page;

// تحديد نوع الإشعارات (الكل أو غير المقروءة)
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';

// ==========================================
// تحديث حالة إشعار كمقروء
// ==========================================
if (isset($_GET['mark_read']) && is_numeric($_GET['mark_read'])) {
    $id = (int)$_GET['mark_read'];
    if (markAlert($id)) {
        $_SESSION['message'] = 'تم تحديث حالة الإشعار';
        logAct('mark_notification', 'تحديث حالة إشعار');
    }
    redirect('notifications.php');
}

// ==========================================
// تحديث كل الإشعارات كمقروءة
// ==========================================
if (isset($_GET['mark_all_read'])) {
    if (markAllAlerts($_SESSION['user_id'])) {
        $_SESSION['message'] = 'تم تحديث جميع الإشعارات';
        logAct('mark_all_notifications', 'تحديث جميع الإشعارات');
    }
    redirect('notifications.php');
}

// ==========================================
// حذف إشعار
// ==========================================
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    if (dbDel("DELETE FROM " . TBL_SMART_ALERTS . " WHERE Alert_ID = ? AND Target_User_ID = ?", 
              [$id, $_SESSION['user_id']])) {
        $_SESSION['message'] = 'تم حذف الإشعار';
        logAct('delete_notification', 'حذف إشعار');
    }
    redirect('notifications.php');
}

// ==========================================
// حذف جميع الإشعارات
// ==========================================
if (isset($_GET['delete_all'])) {
    if (dbDel("DELETE FROM " . TBL_SMART_ALERTS . " WHERE Target_User_ID = ?", [$_SESSION['user_id']])) {
        $_SESSION['message'] = 'تم حذف جميع الإشعارات';
        logAct('delete_all_notifications', 'حذف جميع الإشعارات');
    }
    redirect('notifications.php');
}

// =============================================================================
// جلب الإشعارات
// =============================================================================

$current_user = currentUser();

// إحصائيات الإشعارات
$stats = [
    'total' => dbVal("SELECT COUNT(*) FROM " . TBL_SMART_ALERTS . " WHERE Target_User_ID = ?", [$_SESSION['user_id']]),
    'unread' => dbVal("SELECT COUNT(*) FROM " . TBL_SMART_ALERTS . " WHERE Target_User_ID = ? AND Is_Read = 0", [$_SESSION['user_id']]),
    'read' => dbVal("SELECT COUNT(*) FROM " . TBL_SMART_ALERTS . " WHERE Target_User_ID = ? AND Is_Read = 1", [$_SESSION['user_id']])
];

// جلب الإشعارات حسب الفلتر
$sql = "SELECT * FROM " . TBL_SMART_ALERTS . " WHERE Target_User_ID = ?";
$params = [$_SESSION['user_id']];

if ($filter == 'unread') {
    $sql .= " AND Is_Read = 0";
} elseif ($filter == 'read') {
    $sql .= " AND Is_Read = 1";
}

// ترتيب من الأحدث إلى الأقدم
$sql .= " ORDER BY Generated_At DESC LIMIT ? OFFSET ?";
$params[] = $per_page;
$params[] = $offset;

$notifications = dbAll($sql, $params);

// عدد الصفحات
$total_pages = ceil($stats[$filter == 'all' ? 'total' : $filter] / $per_page);

// تجهيز الإشعارات للعرض
foreach ($notifications as &$n) {
    // فك بيانات JSON إن وجدت
    if ($n['Related_Data']) {
        $n['data'] = json_decode($n['Related_Data'], true);
    } else {
        $n['data'] = [];
    }
    
    // تنسيق الوقت
    $n['time_ago'] = timeAgo($n['Generated_At']);
}

// معالجة الرسائل
$message = $_SESSION['message'] ?? $message;
$error = $_SESSION['error'] ?? $error;
unset($_SESSION['message'], $_SESSION['error']);

// =============================================================================
// دوال مساعدة
// =============================================================================

/**
 * الحصول على أيقونة حسب نوع التنبيه
 */
function getAlertIcon($type) {
    $icons = [
        'warning' => 'fa-exclamation-triangle',
        'info' => 'fa-info-circle',
        'success' => 'fa-check-circle',
        'danger' => 'fa-times-circle',
        'recommendation' => 'fa-lightbulb',
        'pattern_detected' => 'fa-chart-line',
        'threshold_exceeded' => 'fa-thermometer-half'
    ];
    return $icons[$type] ?? 'fa-bell';
}

/**
 * الحصول على لون حسب نوع التنبيه
 */
function getAlertColor($type) {
    $colors = [
        'warning' => '#ffc107',
        'info' => '#17a2b8',
        'success' => '#28a745',
        'danger' => '#dc3545',
        'recommendation' => '#6f42c1',
        'pattern_detected' => '#1e3c72',
        'threshold_exceeded' => '#fd7e14'
    ];
    return $colors[$type] ?? '#6c757d';
}

// =============================================================================
// UI - العرض
// =============================================================================

include '../includes/header.php';
?>

<style>
.notifications-header {
    background: white;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 25px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

.notifications-stats {
    display: flex;
    gap: 20px;
    flex-wrap: wrap;
}

.stat-item {
    text-align: center;
    min-width: 80px;
}

.stat-number {
    font-size: 1.8em;
    font-weight: bold;
    color: var(--primary);
    line-height: 1.2;
}

.stat-label {
    font-size: 0.8em;
    color: #666;
}

.filters-bar {
    background: white;
    border-radius: 10px;
    padding: 15px 20px;
    margin-bottom: 25px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

.filter-tabs {
    display: flex;
    gap: 5px;
}

.filter-tab {
    padding: 8px 20px;
    border-radius: 20px;
    text-decoration: none;
    color: var(--dark);
    background: #f8f9fa;
    transition: all 0.3s;
    font-size: 0.95em;
}

.filter-tab:hover {
    background: var(--primary);
    color: white;
}

.filter-tab.active {
    background: var(--primary);
    color: white;
}

.actions-bar {
    display: flex;
    gap: 10px;
}

.btn-icon {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 8px 15px;
    border-radius: 5px;
    text-decoration: none;
    font-size: 0.9em;
    transition: all 0.2s;
    background: #f8f9fa;
    color: var(--dark);
}

.btn-icon:hover {
    background: var(--primary);
    color: white;
    transform: translateY(-2px);
}

.notification-card {
    background: white;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 15px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    display: flex;
    gap: 20px;
    align-items: start;
    transition: all 0.2s;
    border-right: 4px solid;
    position: relative;
}

.notification-card:hover {
    transform: translateX(-5px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.2);
}

.notification-card.unread {
    background: #e2f0fd;
}

.notification-icon {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5em;
    color: white;
    flex-shrink: 0;
}

.notification-content {
    flex: 1;
}

.notification-title {
    font-size: 1.1em;
    font-weight: bold;
    color: var(--primary);
    margin-bottom: 5px;
}

.notification-message {
    color: #666;
    margin-bottom: 10px;
    line-height: 1.5;
}

.notification-meta {
    display: flex;
    gap: 15px;
    font-size: 0.8em;
    color: #999;
}

.notification-actions {
    display: flex;
    gap: 5px;
    flex-shrink: 0;
}

.action-btn {
    width: 35px;
    height: 35px;
    border-radius: 5px;
    display: flex;
    align-items: center;
    justify-content: center;
    text-decoration: none;
    color: white;
    transition: all 0.2s;
}

.action-btn:hover {
    transform: translateY(-2px);
}

.btn-mark {
    background: var(--info);
}

.btn-delete {
    background: var(--danger);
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

.badge-sm {
    display: inline-block;
    padding: 2px 8px;
    border-radius: 12px;
    font-size: 0.7em;
    font-weight: bold;
    color: white;
}

@media (max-width: 768px) {
    .notification-card {
        flex-direction: column;
    }
    
    .notification-actions {
        align-self: flex-end;
    }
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

    <!-- ===== رأس الصفحة مع إحصائيات ===== -->
    <div class="notifications-header">
        <h2>
            <i class="fas fa-bell"></i>
            مركز الإشعارات
            <?php if ($stats['unread'] > 0): ?>
                <span class="badge badge-danger" style="margin-right: 10px;"><?= $stats['unread'] ?> جديدة</span>
            <?php endif; ?>
        </h2>
        
        <div class="notifications-stats">
            <div class="stat-item">
                <div class="stat-number"><?= $stats['total'] ?></div>
                <div class="stat-label">الإجمالي</div>
            </div>
            <div class="stat-item">
                <div class="stat-number" style="color: #dc3545;"><?= $stats['unread'] ?></div>
                <div class="stat-label">غير مقروءة</div>
            </div>
            <div class="stat-item">
                <div class="stat-number" style="color: #28a745;"><?= $stats['read'] ?></div>
                <div class="stat-label">مقروءة</div>
            </div>
        </div>
    </div>

    <!-- ===== شريط الفلاتر والإجراءات ===== -->
    <div class="filters-bar">
        <div class="filter-tabs">
            <a href="?filter=all" class="filter-tab <?= $filter == 'all' ? 'active' : '' ?>">
                الكل (<?= $stats['total'] ?>)
            </a>
            <a href="?filter=unread" class="filter-tab <?= $filter == 'unread' ? 'active' : '' ?>">
                غير مقروءة (<?= $stats['unread'] ?>)
            </a>
            <a href="?filter=read" class="filter-tab <?= $filter == 'read' ? 'active' : '' ?>">
                مقروءة (<?= $stats['read'] ?>)
            </a>
        </div>
        
        <div class="actions-bar">
            <?php if ($stats['unread'] > 0): ?>
                <a href="?mark_all_read=1" class="btn-icon" title="تحديد الكل كمقروء">
                    <i class="fas fa-check-double"></i> تحديد الكل
                </a>
            <?php endif; ?>
            
            <?php if ($stats['total'] > 0): ?>
                <a href="?delete_all=1" class="btn-icon" onclick="return confirm('هل أنت متأكد من حذف جميع الإشعارات؟')" title="حذف الكل">
                    <i class="fas fa-trash-alt"></i> حذف الكل
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- ===== قائمة الإشعارات ===== -->
    <?php if (empty($notifications)): ?>
        <div class="empty-state">
            <i class="fas fa-bell-slash"></i>
            <h3>لا توجد إشعارات</h3>
            <p style="color: #999;">سوف تظهر هنا الإشعارات والتنبيهات الهامة</p>
        </div>
    <?php else: ?>
        <?php foreach ($notifications as $n): ?>
            <div class="notification-card <?= $n['Is_Read'] ? '' : 'unread' ?>" 
                 style="border-right-color: <?= getAlertColor($n['Alert_Type']) ?>;">
                
                <div class="notification-icon" style="background: <?= getAlertColor($n['Alert_Type']) ?>;">
                    <i class="fas <?= getAlertIcon($n['Alert_Type']) ?>"></i>
                </div>
                
                <div class="notification-content">
                    <div class="notification-title">
                        <?= htmlspecialchars($n['Alert_Title']) ?>
                        <?php if (!$n['Is_Read']): ?>
                            <span class="badge-sm" style="background: #dc3545; margin-right: 10px;">جديد</span>
                        <?php endif; ?>
                    </div>
                    
                    <div class="notification-message">
                        <?= nl2br(htmlspecialchars($n['Alert_Message'])) ?>
                    </div>
                    
                    <div class="notification-meta">
                        <span><i class="fas fa-clock"></i> <?= $n['time_ago'] ?></span>
                        <span><i class="fas fa-tag"></i> <?= $n['Alert_Type'] ?></span>
                    </div>
                    
                    <!-- عرض بيانات إضافية إن وجدت -->
                    <?php if (!empty($n['data'])): ?>
                        <div style="margin-top: 10px; padding-top: 10px; border-top: 1px dashed var(--border);">
                            <?php if (isset($n['data']['student_id'])): ?>
                                <a href="../reports/student.php?id=<?= $n['data']['student_id'] ?>" class="btn-icon" style="display: inline-block; padding: 5px 10px; background: var(--info); color: white;">
                                    <i class="fas fa-user-graduate"></i> عرض الطالب
                                </a>
                            <?php endif; ?>
                            
                            <?php if (isset($n['data']['referral_id'])): ?>
                                <a href="../counselor/referrals.php?id=<?= $n['data']['referral_id'] ?>" class="btn-icon" style="display: inline-block; padding: 5px 10px; background: var(--warning); color: var(--dark);">
                                    <i class="fas fa-exclamation-circle"></i> عرض الإحالة
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
                
                <div class="notification-actions">
                    <?php if (!$n['Is_Read']): ?>
                        <a href="?mark_read=<?= $n['Alert_ID'] ?>" class="action-btn btn-mark" title="تحديد كمقروء">
                            <i class="fas fa-check"></i>
                        </a>
                    <?php endif; ?>
                    
                    <a href="?delete=<?= $n['Alert_ID'] ?>" class="action-btn btn-delete" 
                       onclick="return confirm('هل أنت متأكد من حذف هذا الإشعار؟')" title="حذف">
                        <i class="fas fa-trash"></i>
                    </a>
                </div>
            </div>
        <?php endforeach; ?>

        <!-- ===== ترقيم الصفحات ===== -->
        <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                    <a href="?page=<?= $i ?>&filter=<?= $filter ?>" 
                       class="page-link <?= $i == $page ? 'active' : '' ?>">
                        <?= $i ?>
                    </a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<script>
// إخفاء رسائل النجاح بعد 5 ثوان
setTimeout(function() {
    let messages = document.querySelectorAll('.message');
    messages.forEach(msg => {
        msg.style.transition = 'opacity 1s';
        msg.style.opacity = '0';
        setTimeout(() => msg.remove(), 1000);
    });
}, 5000);

// تحديث عداد الإشعارات في الهيدر (إذا أردت)
function updateHeaderBadge() {
    // يمكن إضافة كود لتحديث عداد الإشعارات في الهيدر
}
</script>

<?php
// =============================================================================
// Footer
// =============================================================================
include '../includes/footer.php';
?>