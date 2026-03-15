<?php
/**
 * إعدادات النظام - System Settings
 * الإصدار: 7.7 (نسخة متكاملة مع إدارة الأوقات وأيام العمل)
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

$page_title = 'إعدادات النظام';
$section_title = 'الإعدادات';

// تحديد التبويب النشط
$active_tab = isset($_GET['tab']) ? $_GET['tab'] : 'general';

// =============================================================================
// معالجة العمليات
// =============================================================================

$message = '';
$error = '';

// ==========================================
// حفظ إعدادات المدة
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_duration'])) {
    $season_id = (int)$_POST['season_id'];
    $level_id = (int)$_POST['level_id'];
    $lesson_duration = (int)$_POST['lesson_duration'];
    $break_duration = (int)$_POST['break_duration'];
    $prayer_duration = !empty($_POST['prayer_duration']) ? (int)$_POST['prayer_duration'] : null;
    $has_gaps = isset($_POST['has_gaps']) ? 1 : 0;
    $is_default = isset($_POST['is_default']) ? 1 : 0;
    
    if (empty($season_id) || empty($level_id) || empty($lesson_duration)) {
        $error = 'جميع الحقول المطلوبة يجب أن تمتلئ';
    } else {
        // التحقق من وجود الإعداد
        $exists = dbVal("SELECT Setting_ID FROM " . TBL_DURATION_SETTINGS . " 
                        WHERE Season_ID = ? AND Level_ID = ?", [$season_id, $level_id]);
        
        if ($exists) {
            // تحديث
            $ok = dbUpd("UPDATE " . TBL_DURATION_SETTINGS . " SET 
                        Lesson_Duration = ?, Break_Duration = ?, Prayer_Duration = ?, 
                        Has_Gaps = ?, Is_Default = ? 
                        WHERE Season_ID = ? AND Level_ID = ?",
                        [$lesson_duration, $break_duration, $prayer_duration, $has_gaps, $is_default, $season_id, $level_id]);
            $action = 'تحديث';
        } else {
            // إضافة
            $ok = dbIns("INSERT INTO " . TBL_DURATION_SETTINGS . " 
                        (Season_ID, Level_ID, Lesson_Duration, Break_Duration, Prayer_Duration, Has_Gaps, Is_Default) 
                        VALUES (?, ?, ?, ?, ?, ?, ?)",
                        [$season_id, $level_id, $lesson_duration, $break_duration, $prayer_duration, $has_gaps, $is_default]);
            $action = 'إضافة';
        }
        
        if ($ok) {
            $_SESSION['message'] = "تم $action إعدادات المدة بنجاح";
            logAct('update_duration', "$action إعدادات مدة");
        } else {
            $_SESSION['error'] = "حدث خطأ أثناء $action الإعدادات";
        }
    }
    redirect('admin/settings.php?tab=durations');
}

// ==========================================
// حذف إعداد مدة
// ==========================================
if (isset($_GET['delete_duration']) && is_numeric($_GET['delete_duration'])) {
    $id = (int)$_GET['delete_duration'];
    
    if (dbDel("DELETE FROM " . TBL_DURATION_SETTINGS . " WHERE Setting_ID = ?", [$id])) {
        $_SESSION['message'] = 'تم حذف إعدادات المدة بنجاح';
        logAct('delete_duration', 'حذف إعدادات مدة');
    } else {
        $_SESSION['error'] = 'حدث خطأ أثناء الحذف';
    }
    redirect('admin/settings.php?tab=durations');
}

// ==========================================
// تهيئة الإعدادات الافتراضية
// ==========================================
if (isset($_GET['init_durations']) && $_GET['init_durations'] == 'yes') {
    // حذف الإعدادات الحالية
    dbDel("DELETE FROM " . TBL_DURATION_SETTINGS);
    
    // إضافة الإعدادات الافتراضية
    $seasons = allSeasons();
    $levels = [1, 2, 3];
    
    $default_settings = [
        // الشتوي
        'winter' => [
            1 => ['lesson' => 45, 'break' => 25, 'prayer' => null],
            2 => ['lesson' => 45, 'break' => 20, 'prayer' => 15],
            3 => ['lesson' => 50, 'break' => 20, 'prayer' => 15]
        ],
        // الصيفي
        'summer' => [
            1 => ['lesson' => 45, 'break' => 25, 'prayer' => null],
            2 => ['lesson' => 45, 'break' => 20, 'prayer' => 15],
            3 => ['lesson' => 50, 'break' => 20, 'prayer' => 15]
        ],
        // رمضان
        'ramadan' => [
            1 => ['lesson' => 30, 'break' => 20, 'prayer' => null],
            2 => ['lesson' => 30, 'break' => 0, 'prayer' => null],
            3 => ['lesson' => 35, 'break' => 0, 'prayer' => null]
        ]
    ];
    
    $count = 0;
    foreach ($seasons as $season) {
        $season_name = $season['Season_Name'];
        if (!isset($default_settings[$season_name])) continue;
        
        foreach ($levels as $level) {
            $settings = $default_settings[$season_name][$level];
            dbIns("INSERT INTO " . TBL_DURATION_SETTINGS . " 
                  (Season_ID, Level_ID, Lesson_Duration, Break_Duration, Prayer_Duration, Is_Default) 
                  VALUES (?, ?, ?, ?, ?, 1)",
                  [$season['Season_ID'], $level, $settings['lesson'], $settings['break'], $settings['prayer']]);
            $count++;
        }
    }
    
    $_SESSION['message'] = "تم تهيئة $count إعداد مدة افتراضي بنجاح";
    redirect('admin/settings.php?tab=durations');
}

// ==========================================
// حفظ إعدادات أيام العمل
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_work_schedule'])) {
    $working_days = $_POST['working_days'] ?? [];
    $weekend_days = $_POST['weekend_days'] ?? [];
    $week_start_day = (int)$_POST['week_start_day'];
    $week_end_day = (int)$_POST['week_end_day'];
    $max_lessons = (int)$_POST['max_lessons_per_day'];
    
    // حفظ الإعدادات
    updateSetting('working_days', json_encode($working_days, JSON_UNESCAPED_UNICODE));
    updateSetting('weekend_days', json_encode($weekend_days, JSON_UNESCAPED_UNICODE));
    updateSetting('week_start_day', $week_start_day);
    updateSetting('week_end_day', $week_end_day);
    updateSetting('max_lessons_per_day', $max_lessons);
    
    // حفظ أسماء الأيام
    $day_names = [];
    foreach ($_POST['day_names'] as $en => $ar) {
        $day_names[$en] = $ar;
    }
    updateSetting('day_names_arabic', json_encode($day_names, JSON_UNESCAPED_UNICODE));
    
    $_SESSION['message'] = 'تم حفظ إعدادات أيام العمل بنجاح';
    logAct('update_work_schedule', 'تحديث إعدادات أيام العمل');
    redirect('admin/settings.php?tab=work');
}

// ==========================================
// حفظ الإعدادات العامة
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_general'])) {
    $school_name = clean($_POST['school_name']);
    $academic_year = clean($_POST['academic_year']);
    $notify_parents = isset($_POST['notify_parents_on_absence']) ? 1 : 0;
    $notify_referral = isset($_POST['notify_parents_on_referral']) ? 1 : 0;
    $auto_referral = isset($_POST['auto_create_referral']) ? 1 : 0;
    
    updateSetting('school_name', $school_name);
    updateSetting('academic_year', $academic_year);
    updateSetting('notify_parents_on_absence', $notify_parents);
    updateSetting('notify_parents_on_referral', $notify_referral);
    updateSetting('auto_create_referral', $auto_referral);
    
    $_SESSION['message'] = 'تم حفظ الإعدادات العامة بنجاح';
    logAct('update_general_settings', 'تحديث الإعدادات العامة');
    redirect('admin/settings.php?tab=general');
}

// =============================================================================
// جلب البيانات للعرض
// =============================================================================

$seasons = allSeasons();
$season_names = ['winter' => 'الشتوي', 'summer' => 'الصيفي', 'ramadan' => 'رمضان'];
$level_names = [1 => 'ابتدائي', 2 => 'متوسط', 3 => 'ثانوي'];

// إعدادات المدة
$durations = dbAll("
    SELECT ds.*, s.Season_Name, 
           CASE ds.Level_ID WHEN 1 THEN 'ابتدائي' WHEN 2 THEN 'متوسط' WHEN 3 THEN 'ثانوي' END as Level_Name
    FROM " . TBL_DURATION_SETTINGS . " ds
    JOIN " . TBL_SEASONS . " s ON ds.Season_ID = s.Season_ID
    ORDER BY s.Start_Date, ds.Level_ID
");

// إحصائيات
$stats = [
    'total' => count($durations),
    'winter' => count(array_filter($durations, fn($d) => $d['Season_Name'] == 'winter')),
    'summer' => count(array_filter($durations, fn($d) => $d['Season_Name'] == 'summer')),
    'ramadan' => count(array_filter($durations, fn($d) => $d['Season_Name'] == 'ramadan'))
];

// جلب إعدادات أيام العمل
$working_days = json_decode(getSetting('working_days', '["Sunday","Monday","Tuesday","Wednesday","Thursday"]'), true);
$weekend_days = json_decode(getSetting('weekend_days', '["Friday","Saturday"]'), true);
$day_names = json_decode(getSetting('day_names_arabic', '{"Sunday":"الأحد","Monday":"الاثنين","Tuesday":"الثلاثاء","Wednesday":"الأربعاء","Thursday":"الخميس","Friday":"الجمعة","Saturday":"السبت"}'), true);
$week_start_day = (int)getSetting('week_start_day', 0);
$week_end_day = (int)getSetting('week_end_day', 4);
$max_lessons = (int)getSetting('max_lessons_per_day', 8);

// جلب الإعدادات العامة
$school_name = getSetting('school_name', 'مدرستي');
$academic_year = getSetting('academic_year', date('Y') . '-' . (date('Y')+1));
$notify_parents = (bool)getSetting('notify_parents_on_absence', 1);
$notify_referral = (bool)getSetting('notify_parents_on_referral', 1);
$auto_referral = (bool)getSetting('auto_create_referral', 1);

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
/* ===== الأنماط الرئيسية ===== */
.settings-container {
    max-width: 1400px;
    margin: 0 auto;
}

/* ===== تبويبات الإعدادات ===== */
.settings-tabs {
    display: flex;
    gap: 10px;
    margin-bottom: 25px;
    flex-wrap: wrap;
    background: white;
    padding: 15px 20px;
    border-radius: 10px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
}

.settings-tab {
    padding: 10px 25px;
    border-radius: 30px;
    text-decoration: none;
    color: var(--dark);
    background: #f8f9fa;
    transition: all 0.3s;
    font-weight: 600;
}

.settings-tab:hover {
    background: var(--primary);
    color: white;
    transform: translateY(-2px);
}

.settings-tab.active {
    background: var(--primary);
    color: white;
    box-shadow: 0 2px 5px rgba(0,0,0,0.2);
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
    padding: 15px;
    border-radius: 8px;
    text-align: center;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    border-bottom: 3px solid var(--accent);
    transition: transform 0.3s;
}

.stat-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
}

.stat-number {
    font-size: 1.8em;
    font-weight: bold;
    color: var(--primary);
}

.stat-label {
    color: #666;
    font-size: 0.9em;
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
    padding-bottom: 10px;
    border-bottom: 2px solid var(--accent);
    display: flex;
    align-items: center;
    gap: 10px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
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
.form-group select,
.form-group textarea {
    width: 100%;
    padding: 10px;
    border: 2px solid var(--border);
    border-radius: 8px;
    font-size: 1em;
    transition: all 0.3s;
}

.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus {
    border-color: var(--accent);
    outline: none;
    box-shadow: 0 0 0 3px rgba(0,201,183,0.1);
}

.checkbox-group {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 10px;
    padding: 10px;
    background: #f8f9fa;
    border-radius: 8px;
}

.checkbox-group input[type="checkbox"] {
    width: 20px;
    height: 20px;
    margin-left: 10px;
}

/* ===== أزرار الإجراءات ===== */
.form-actions {
    display: flex;
    gap: 15px;
    margin-top: 20px;
    flex-wrap: wrap;
}

.action-bar {
    display: flex;
    gap: 15px;
    margin-bottom: 25px;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
}

.action-buttons {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

/* ===== جدول الإعدادات ===== */
.durations-table {
    width: 100%;
    border-collapse: collapse;
    background: white;
    border-radius: 10px;
    overflow: hidden;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}

.durations-table th {
    background: var(--primary);
    color: white;
    padding: 12px;
    font-weight: 600;
}

.durations-table td {
    padding: 12px;
    border-bottom: 1px solid var(--border);
}

.durations-table tr:hover {
    background: var(--light);
}

/* ===== شارات الموسم ===== */
.season-badge {
    display: inline-block;
    padding: 3px 10px;
    border-radius: 20px;
    font-size: 0.8em;
    font-weight: bold;
}

.season-winter { background: #e3f2fd; color: #0d47a1; }
.season-summer { background: #fff3e0; color: #e65100; }
.season-ramadan { background: #f3e5f5; color: #4a148c; }

.winter-row { background-color: #f0f8ff; }
.summer-row { background-color: #fff9f0; }
.ramadan-row { background-color: #faf5ff; }

/* ===== أيام العمل ===== */
.days-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.day-card {
    background: #f8f9fa;
    border-radius: 10px;
    padding: 20px;
    text-align: center;
    border: 2px solid transparent;
    transition: all 0.3s;
}

.day-card.working {
    border-color: var(--success);
    background: #e8f5e9;
}

.day-card.weekend {
    border-color: var(--danger);
    background: #ffebee;
}

.day-name-en {
    font-size: 0.8em;
    color: #666;
    margin-bottom: 5px;
}

.day-name-ar {
    font-size: 1.3em;
    font-weight: bold;
    margin-bottom: 10px;
}

.day-status {
    display: inline-block;
    padding: 5px 15px;
    border-radius: 20px;
    font-size: 0.8em;
    font-weight: bold;
    cursor: pointer;
    transition: all 0.3s;
}

.day-status.working {
    background: var(--success);
    color: white;
}

.day-status.weekend {
    background: var(--danger);
    color: white;
}

.day-status:hover {
    transform: scale(1.05);
}

.day-input {
    margin-top: 10px;
}

.day-input input {
    width: 100%;
    padding: 8px;
    border: 2px solid var(--border);
    border-radius: 5px;
    text-align: center;
}

/* ===== معلومات وإرشادات ===== */
.info-box {
    background: #e2f0fd;
    padding: 20px;
    border-radius: 10px;
    margin-bottom: 25px;
    border-right: 4px solid var(--info);
}

.info-box i {
    color: var(--info);
    margin-left: 10px;
}

/* ===== رسائل الحالة ===== */
.message {
    padding: 15px 20px;
    border-radius: 8px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 10px;
    animation: slideIn 0.3s ease;
}

@keyframes slideIn {
    from {
        opacity: 0;
        transform: translateY(-10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.success {
    background: #d4edda;
    color: #155724;
    border-right: 4px solid var(--success);
}

.error {
    background: #f8d7da;
    color: #721c24;
    border-right: 4px solid var(--danger);
}

/* ===== حالة عدم وجود بيانات ===== */
.empty-state {
    text-align: center;
    padding: 50px;
    color: #999;
    background: white;
    border-radius: 10px;
}

.empty-state i {
    font-size: 4em;
    margin-bottom: 20px;
}

/* ===== شارات وأزرار ===== */
.badge {
    display: inline-block;
    padding: 3px 8px;
    border-radius: 12px;
    font-size: 0.8em;
    font-weight: bold;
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

/* ===== وسيلة الإيضاح ===== */
.legend {
    display: flex;
    gap: 20px;
    margin-top: 15px;
    flex-wrap: wrap;
}

.legend-item {
    display: flex;
    align-items: center;
    gap: 5px;
    font-size: 0.9em;
}

.legend-color {
    width: 20px;
    height: 20px;
    border-radius: 4px;
}

.legend-winter { background: #e3f2fd; border: 1px solid #0d47a1; }
.legend-summer { background: #fff3e0; border: 1px solid #e65100; }
.legend-ramadan { background: #f3e5f5; border: 1px solid #4a148c; }

/* ===== تصميم متجاوب ===== */
@media (max-width: 768px) {
    .settings-tabs {
        flex-direction: column;
    }
    
    .settings-tab {
        text-align: center;
    }
    
    .days-grid {
        grid-template-columns: 1fr;
    }
    
    .form-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="settings-container">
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

    <!-- ===== تبويبات الإعدادات ===== -->
    <div class="settings-tabs">
        <a href="?tab=general" class="settings-tab <?= $active_tab == 'general' ? 'active' : '' ?>">
            <i class="fas fa-cog"></i> عام
        </a>
        <a href="?tab=work" class="settings-tab <?= $active_tab == 'work' ? 'active' : '' ?>">
            <i class="fas fa-calendar-week"></i> أيام العمل
        </a>
        <a href="?tab=seasons" class="settings-tab <?= $active_tab == 'seasons' ? 'active' : '' ?>">
            <i class="fas fa-calendar"></i> المواسم
        </a>
        <a href="?tab=durations" class="settings-tab <?= $active_tab == 'durations' ? 'active' : '' ?>">
            <i class="fas fa-clock"></i> أوقات الحصص
        </a>
        <a href="?tab=terms" class="settings-tab <?= $active_tab == 'terms' ? 'active' : '' ?>">
            <i class="fas fa-calendar-alt"></i> الفصول الدراسية
        </a>
    </div>

    <!-- ===== تبويب: الإعدادات العامة ===== -->
    <?php if ($active_tab == 'general'): ?>
        <div class="form-section">
            <h3><i class="fas fa-cog"></i> الإعدادات العامة</h3>
            
            <form method="POST" action="<?= currentUrl() ?>">
                <div class="form-grid">
                    <div class="form-group">
                        <label>اسم المدرسة</label>
                        <input type="text" name="school_name" value="<?= htmlspecialchars($school_name) ?>" placeholder="أدخل اسم المدرسة">
                    </div>
                    
                    <div class="form-group">
                        <label>العام الدراسي الحالي</label>
                        <input type="text" name="academic_year" value="<?= htmlspecialchars($academic_year) ?>" placeholder="مثال: 1446-1447">
                    </div>
                    
                    <div class="form-group">
                        <label>الحد الأقصى للحصص في اليوم</label>
                        <input type="number" name="max_lessons_per_day" value="<?= $max_lessons ?>" min="1" max="12">
                    </div>
                </div>
                
                <h4 style="margin: 20px 0 10px;"><i class="fas fa-bell"></i> إعدادات الإشعارات</h4>
                
                <div class="form-grid">
                    <div class="checkbox-group">
                        <label>
                            <input type="checkbox" name="notify_parents_on_absence" value="1" <?= $notify_parents ? 'checked' : '' ?>>
                            <i class="fas fa-envelope"></i> إرسال إشعار لأولياء الأمور عند الغياب
                        </label>
                    </div>
                    
                    <div class="checkbox-group">
                        <label>
                            <input type="checkbox" name="notify_parents_on_referral" value="1" <?= $notify_referral ? 'checked' : '' ?>>
                            <i class="fas fa-exclamation-triangle"></i> إرسال إشعار عند الإحالة
                        </label>
                    </div>
                    
                    <div class="checkbox-group">
                        <label>
                            <input type="checkbox" name="auto_create_referral" value="1" <?= $auto_referral ? 'checked' : '' ?>>
                            <i class="fas fa-robot"></i> إنشاء إحالة تلقائية عند تكرار الشغب
                        </label>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="submit" name="save_general" class="btn btn-primary">
                        <i class="fas fa-save"></i> حفظ الإعدادات العامة
                    </button>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- ===== تبويب: أيام العمل ===== -->
    <?php if ($active_tab == 'work'): ?>
        <div class="form-section">
            <h3><i class="fas fa-calendar-week"></i> إعدادات أيام العمل</h3>
            
            <form method="POST" action="<?= currentUrl() ?>">
                <?php
                $all_days = [
                    'Sunday' => 'الأحد',
                    'Monday' => 'الاثنين',
                    'Tuesday' => 'الثلاثاء',
                    'Wednesday' => 'الأربعاء',
                    'Thursday' => 'الخميس',
                    'Friday' => 'الجمعة',
                    'Saturday' => 'السبت'
                ];
                ?>
                
                <div class="days-grid">
                    <?php foreach ($all_days as $en => $ar): 
                        $is_working = in_array($en, $working_days);
                        $is_weekend = in_array($en, $weekend_days);
                        $day_class = $is_working ? 'working' : ($is_weekend ? 'weekend' : '');
                    ?>
                        <div class="day-card <?= $day_class ?>" id="day-<?= $en ?>">
                            <div class="day-name-en"><?= $en ?></div>
                            <div class="day-name-ar"><?= $day_names[$en] ?? $ar ?></div>
                            
                            <div class="day-status <?= $is_working ? 'working' : 'weekend' ?>" 
                                 onclick="toggleDayStatus('<?= $en ?>')">
                                <?= $is_working ? 'يوم عمل' : 'إجازة' ?>
                            </div>
                            
                            <div class="day-input">
                                <input type="text" name="day_names[<?= $en ?>]" 
                                       value="<?= htmlspecialchars($day_names[$en] ?? $ar) ?>" 
                                       placeholder="الاسم بالعربية"
                                       onchange="updateDayName('<?= $en ?>', this.value)">
                            </div>
                            
                            <!-- حقول مخفية للحالة -->
                            <input type="hidden" name="working_days[]" id="working-<?= $en ?>" 
                                   value="<?= $is_working ? $en : '' ?>" <?= $is_working ? '' : 'disabled' ?>>
                            <input type="hidden" name="weekend_days[]" id="weekend-<?= $en ?>" 
                                   value="<?= $is_weekend ? $en : '' ?>" <?= $is_weekend ? '' : 'disabled' ?>>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <div class="form-grid" style="margin-top: 20px;">
                    <div class="form-group">
                        <label>بداية الأسبوع</label>
                        <select name="week_start_day">
                            <?php 
                            $day_keys = array_keys($all_days);
                            foreach ($day_keys as $index => $en): 
                            ?>
                                <option value="<?= $index ?>" <?= $week_start_day == $index ? 'selected' : '' ?>>
                                    <?= $day_names[$en] ?? $all_days[$en] ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>نهاية الأسبوع</label>
                        <select name="week_end_day">
                            <?php 
                            foreach ($day_keys as $index => $en): 
                            ?>
                                <option value="<?= $index ?>" <?= $week_end_day == $index ? 'selected' : '' ?>>
                                    <?= $day_names[$en] ?? $all_days[$en] ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="info-box" style="margin-top: 20px;">
                    <i class="fas fa-info-circle"></i>
                    <strong>ملاحظة:</strong> يمكنك النقر على حالة اليوم لتبديلها بين "يوم عمل" و "إجازة". التغييرات ستحفظ تلقائياً عند الضغط على زر الحفظ.
                </div>
                
                <div class="form-actions">
                    <button type="submit" name="save_work_schedule" class="btn btn-primary">
                        <i class="fas fa-save"></i> حفظ إعدادات أيام العمل
                    </button>
                </div>
            </form>
        </div>
        
        <script>
        function toggleDayStatus(day) {
            const card = document.getElementById('day-' + day);
            const workingHidden = document.getElementById('working-' + day);
            const weekendHidden = document.getElementById('weekend-' + day);
            const statusDiv = card.querySelector('.day-status');
            
            if (statusDiv.classList.contains('working')) {
                // تحويل إلى إجازة
                statusDiv.classList.remove('working');
                statusDiv.classList.add('weekend');
                statusDiv.textContent = 'إجازة';
                card.classList.remove('working');
                card.classList.add('weekend');
                
                workingHidden.value = '';
                workingHidden.disabled = true;
                weekendHidden.value = day;
                weekendHidden.disabled = false;
            } else {
                // تحويل إلى يوم عمل
                statusDiv.classList.remove('weekend');
                statusDiv.classList.add('working');
                statusDiv.textContent = 'يوم عمل';
                card.classList.remove('weekend');
                card.classList.add('working');
                
                workingHidden.value = day;
                workingHidden.disabled = false;
                weekendHidden.value = '';
                weekendHidden.disabled = true;
            }
        }
        
        function updateDayName(day, value) {
            const card = document.getElementById('day-' + day);
            const nameDiv = card.querySelector('.day-name-ar');
            nameDiv.textContent = value;
        }
        </script>
    <?php endif; ?>

    <!-- ===== تبويب: المواسم ===== -->
    <?php if ($active_tab == 'seasons'): ?>
        <div class="form-section">
            <h3><i class="fas fa-calendar"></i> إدارة المواسم الدراسية</h3>
            <p style="color: #666; margin-bottom: 20px;">هذا التبويب قيد التطوير - سيتم إضافته قريباً</p>
            <div class="form-actions">
                <a href="seasons.php" class="btn btn-primary">
                    <i class="fas fa-external-link-alt"></i> الذهاب لإدارة المواسم
                </a>
            </div>
        </div>
    <?php endif; ?>

    <!-- ===== تبويب: أوقات الحصص ===== -->
    <?php if ($active_tab == 'durations'): ?>
        
        <!-- إحصائيات سريعة -->
        <div class="stats-row">
            <div class="stat-card">
                <div class="stat-number"><?= $stats['total'] ?></div>
                <div class="stat-label">إجمالي الإعدادات</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $stats['winter'] ?></div>
                <div class="stat-label">الشتوي</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $stats['summer'] ?></div>
                <div class="stat-label">الصيفي</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $stats['ramadan'] ?></div>
                <div class="stat-label">رمضان</div>
            </div>
        </div>

        <!-- معلومات توضيحية -->
        <div class="info-box">
            <i class="fas fa-info-circle"></i>
            <strong>ملاحظات مهمة عن أوقات الحصص:</strong>
            <ul style="margin-top: 10px; margin-right: 20px;">
                <li>المرحلة الابتدائية: فسحة 25 دقيقة في الأيام العادية، 20 دقيقة في رمضان</li>
                <li>المرحلة المتوسطة: صلاة 15 دقيقة في الأيام العادية، بدون صلاة في رمضان</li>
                <li>المرحلة الثانوية: حصة 50 دقيقة في الأيام العادية، 35 دقيقة في رمضان</li>
                <li>رمضان: لا توجد فسحة للمتوسط والثانوي، توجد فسحة للابتدائي</li>
            </ul>
        </div>

        <!-- شريط الإجراءات -->
        <div class="action-bar">
            <div class="action-buttons">
                <button onclick="showAddForm()" class="btn btn-primary">
                    <i class="fas fa-plus-circle"></i> إضافة إعدادات جديدة
                </button>
                <a href="?tab=durations&init_durations=yes" class="btn btn-warning" 
                   onclick="return confirm('سيتم حذف جميع الإعدادات الحالية وإضافة الإعدادات الافتراضية. هل أنت متأكد؟')">
                    <i class="fas fa-sync-alt"></i> تهيئة الإعدادات الافتراضية
                </a>
            </div>
            
            <div class="legend">
                <div class="legend-item">
                    <div class="legend-color legend-winter"></div>
                    <span>الشتوي</span>
                </div>
                <div class="legend-item">
                    <div class="legend-color legend-summer"></div>
                    <span>الصيفي</span>
                </div>
                <div class="legend-item">
                    <div class="legend-color legend-ramadan"></div>
                    <span>رمضان</span>
                </div>
            </div>
        </div>

        <!-- نموذج إضافة إعدادات -->
        <div id="addForm" style="display: none;">
            <div class="form-section">
                <h3>
                    <i class="fas fa-plus-circle" style="color: var(--success);"></i>
                    إضافة إعدادات مدة جديدة
                </h3>
                
                <form method="POST" action="<?= currentUrl() ?>">
                    <div class="form-grid">
                        <div class="form-group">
                            <label>الموسم <span class="required">*</span></label>
                            <select name="season_id" required id="seasonSelect" onchange="updateLevelPreset()">
                                <option value="">-- اختر الموسم --</option>
                                <?php foreach ($seasons as $s): ?>
                                    <option value="<?= $s['Season_ID'] ?>" data-name="<?= $s['Season_Name'] ?>">
                                        <?= $season_names[$s['Season_Name']] ?? $s['Season_Name'] ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label>المرحلة <span class="required">*</span></label>
                            <select name="level_id" required id="levelSelect" onchange="updatePreset()">
                                <option value="">-- اختر المرحلة --</option>
                                <?php foreach ($level_names as $id => $name): ?>
                                    <option value="<?= $id ?>"><?= $name ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label>مدة الحصة (دقيقة) <span class="required">*</span></label>
                            <input type="number" name="lesson_duration" id="lessonDuration" required min="20" max="60" value="45">
                        </div>
                        
                        <div class="form-group">
                            <label>مدة الفسحة (دقيقة)</label>
                            <input type="number" name="break_duration" id="breakDuration" min="0" max="30" value="20">
                        </div>
                        
                        <div class="form-group">
                            <label>مدة الصلاة (دقيقة)</label>
                            <input type="number" name="prayer_duration" id="prayerDuration" min="0" max="30" value="15">
                        </div>
                        
                        <div class="checkbox-group">
                            <label>
                                <input type="checkbox" name="has_gaps" id="hasGaps">
                                يوجد فواصل بين الحصص
                            </label>
                        </div>
                        
                        <div class="checkbox-group">
                            <label>
                                <input type="checkbox" name="is_default">
                                إعدادات افتراضية
                            </label>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" name="save_duration" class="btn btn-primary">
                            <i class="fas fa-save"></i> حفظ الإعدادات
                        </button>
                        <button type="button" onclick="hideAddForm()" class="btn btn-secondary">
                            <i class="fas fa-times"></i> إلغاء
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- جدول الإعدادات -->
        <?php if (empty($durations)): ?>
            <div class="empty-state">
                <i class="fas fa-clock"></i>
                <h3>لا توجد إعدادات مدة</h3>
                <p>قم بإضافة إعدادات جديدة أو تهيئة الإعدادات الافتراضية</p>
            </div>
        <?php else: ?>
            <div class="card">
                <h2>
                    <i class="fas fa-list"></i>
                    إعدادات أوقات الحصص (<?= count($durations) ?>)
                </h2>
                
                <div class="table-responsive">
                    <table class="durations-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>الموسم</th>
                                <th>المرحلة</th>
                                <th>مدة الحصة</th>
                                <th>الفسحة</th>
                                <th>الصلاة</th>
                                <th>فواصل</th>
                                <th>افتراضي</th>
                                <th>إجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($durations as $index => $d): 
                                $row_class = '';
                                switch ($d['Season_Name']) {
                                    case 'winter': $row_class = 'winter-row'; break;
                                    case 'summer': $row_class = 'summer-row'; break;
                                    case 'ramadan': $row_class = 'ramadan-row'; break;
                                }
                            ?>
                                <tr class="<?= $row_class ?>">
                                    <td><?= $index + 1 ?></td>
                                    <td>
                                        <span class="season-badge season-<?= $d['Season_Name'] ?>">
                                            <?= $season_names[$d['Season_Name']] ?? $d['Season_Name'] ?>
                                        </span>
                                    </td>
                                    <td><strong><?= $d['Level_Name'] ?></strong></td>
                                    <td><?= $d['Lesson_Duration'] ?> دقيقة</td>
                                    <td>
                                        <?php if ($d['Break_Duration'] > 0): ?>
                                            <?= $d['Break_Duration'] ?> دقيقة
                                        <?php else: ?>
                                            <span style="color: #999;">لا توجد</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($d['Prayer_Duration']): ?>
                                            <?= $d['Prayer_Duration'] ?> دقيقة
                                        <?php else: ?>
                                            <span style="color: #999;">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($d['Has_Gaps']): ?>
                                            <span class="badge badge-success">نعم</span>
                                        <?php else: ?>
                                            <span class="badge badge-secondary">لا</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($d['Is_Default']): ?>
                                            <span class="badge badge-info">افتراضي</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="actions">
                                        <a href="?delete_duration=<?= $d['Setting_ID'] ?>&tab=durations" class="btn-icon btn-delete" 
                                           onclick="return confirm('هل أنت متأكد من حذف هذه الإعدادات؟')" title="حذف">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <!-- دليل الأوقات السريع -->
        <div class="card">
            <h2><i class="fas fa-table"></i> دليل الأوقات السريع</h2>
            
            <table class="durations-table">
                <thead>
                    <tr>
                        <th>الموسم</th>
                        <th>المرحلة</th>
                        <th>الحصة 1</th>
                        <th>الحصة 2</th>
                        <th>الحصة 3</th>
                        <th>فسحة</th>
                        <th>الحصة 4</th>
                        <th>الحصة 5</th>
                        <th>الحصة 6</th>
                        <th>صلاة</th>
                        <th>الحصة 7</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $base_times = [
                        'winter' => ['start' => '07:00', 'assembly' => '15'],
                        'summer' => ['start' => '06:30', 'assembly' => '15'],
                        'ramadan' => ['start' => '09:00', 'assembly' => '0']
                    ];
                    
                    foreach ($durations as $d):
                        $season = $d['Season_Name'];
                        $level = $d['Level_ID'];
                        $lesson = $d['Lesson_Duration'];
                        $break = $d['Break_Duration'];
                        $prayer = $d['Prayer_Duration'];
                        
                        $start = strtotime($base_times[$season]['start'] ?? '07:00');
                        $assembly = $season != 'ramadan' ? 15 : 0;
                        
                        if ($assembly > 0) {
                            $start += $assembly * 60;
                        }
                    ?>
                        <tr class="<?= $season == 'winter' ? 'winter-row' : ($season == 'summer' ? 'summer-row' : 'ramadan-row') ?>">
                            <td><?= $season_names[$season] ?></td>
                            <td><?= $level_names[$level] ?></td>
                            <?php
                            $current = $start;
                            for ($i = 1; $i <= 7; $i++):
                                if ($i == 4 && $break > 0):
                            ?>
                                <td style="background: #fff3cd;">فسحة<br><?= date('H:i', $current) ?>-<?= date('H:i', $current + $break * 60) ?></td>
                                <?php $current += $break * 60; ?>
                            <?php elseif ($i == 7 && $prayer): ?>
                                <td style="background: #d4edda;">صلاة<br><?= date('H:i', $current) ?>-<?= date('H:i', $current + $prayer * 60) ?></td>
                                <?php $current += $prayer * 60; ?>
                            <?php else: ?>
                                <td><?= date('H:i', $current) ?>-<?= date('H:i', $current + $lesson * 60) ?></td>
                                <?php $current += $lesson * 60; ?>
                            <?php endif; endfor; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <script>
        function showAddForm() {
            document.getElementById('addForm').style.display = 'block';
            document.getElementById('addForm').scrollIntoView({ behavior: 'smooth' });
        }
        
        function hideAddForm() {
            document.getElementById('addForm').style.display = 'none';
        }
        
        function updatePreset() {
            const season = document.getElementById('seasonSelect');
            const level = document.getElementById('levelSelect');
            
            if (!season.value || !level.value) return;
            
            const seasonName = season.options[season.selectedIndex]?.dataset?.name;
            
            // إعدادات افتراضية
            let lesson = 45, breakTime = 20, prayer = 15;
            
            if (seasonName === 'ramadan') {
                if (level.value == 1) { // ابتدائي
                    lesson = 30;
                    breakTime = 20;
                    prayer = 0;
                } else if (level.value == 2) { // متوسط
                    lesson = 30;
                    breakTime = 0;
                    prayer = 0;
                } else { // ثانوي
                    lesson = 35;
                    breakTime = 0;
                    prayer = 0;
                }
            } else {
                if (level.value == 1) { // ابتدائي
                    lesson = 45;
                    breakTime = 25;
                    prayer = 0;
                } else if (level.value == 2) { // متوسط
                    lesson = 45;
                    breakTime = 20;
                    prayer = 15;
                } else { // ثانوي
                    lesson = 50;
                    breakTime = 20;
                    prayer = 15;
                }
            }
            
            document.getElementById('lessonDuration').value = lesson;
            document.getElementById('breakDuration').value = breakTime;
            document.getElementById('prayerDuration').value = prayer;
        }
        
        function updateLevelPreset() {
            if (document.getElementById('levelSelect').value) {
                updatePreset();
            }
        }
        </script>
    <?php endif; ?>

    <!-- ===== تبويب: الفصول الدراسية ===== -->
    <?php if ($active_tab == 'terms'): ?>
        <div class="form-section">
            <h3><i class="fas fa-calendar-alt"></i> إدارة الفصول الدراسية</h3>
            <p style="color: #666; margin-bottom: 20px;">هذا التبويب قيد التطوير - سيتم إضافته قريباً</p>
            <div class="form-actions">
                <a href="terms.php" class="btn btn-primary">
                    <i class="fas fa-external-link-alt"></i> الذهاب لإدارة الفصول
                </a>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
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