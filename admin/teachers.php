<?php
/**
 * إدارة المعلمين والموظفين - Teachers Management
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
$page_title = 'إدارة المعلمين';
$section_title = 'المعلمين';

// =============================================================================
// معالجة العمليات (Logic)
// =============================================================================

$message = '';
$error = '';
$edit_id = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;

// ==========================================
// إضافة موظف جديد
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_teacher'])) {
    $data = [
        'name' => clean($_POST['full_name']),
        'user' => clean($_POST['username']),
        'pass' => $_POST['password'],
        'email' => clean($_POST['email'] ?? ''),
        'mobile' => clean($_POST['mobile'] ?? ''),
        'role' => $_POST['primary_role'],
        'role2' => $_POST['secondary_role'] ?? null,
        'active' => isset($_POST['is_active']) ? 1 : 0
    ];
    
    if (empty($data['name']) || empty($data['user']) || (empty($data['pass']) && !$edit_id)) {
        $error = 'الاسم الكامل واسم المستخدم وكلمة المرور مطلوبة';
    } elseif (!usernameAvail($data['user'], $edit_id)) {
        $error = 'اسم المستخدم موجود مسبقاً';
    } else {
        if ($edit_id) {
            // تحديث
            if (updateUser($edit_id, $data)) {
                $_SESSION['message'] = 'تم تحديث بيانات الموظف بنجاح';
                logAct('update_teacher', 'تحديث موظف: ' . $data['name']);
                redirect('teachers.php');
            } else {
                $error = 'حدث خطأ أثناء التحديث';
            }
        } else {
            // إضافة
            $new_id = addUser($data);
            if ($new_id) {
                $_SESSION['message'] = 'تم إضافة الموظف بنجاح';
                logAct('add_teacher', 'إضافة موظف: ' . $data['name']);
                redirect('teachers.php');
            } else {
                $error = 'حدث خطأ أثناء الإضافة';
            }
        }
    }
}

// ==========================================
// حذف موظف
// ==========================================
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    
    // لا يمكن حذف نفسه
    if ($id == $_SESSION['user_id']) {
        $error = 'لا يمكنك حذف حسابك الحالي';
    } elseif (deleteUser($id)) {
        $_SESSION['message'] = 'تم حذف الموظف بنجاح';
        logAct('delete_teacher', 'حذف موظف');
        redirect('teachers.php');
    } else {
        $error = 'حدث خطأ أثناء الحذف';
    }
}

// ==========================================
// إعادة تعيين كلمة المرور
// ==========================================
if (isset($_POST['reset_password'])) {
    $id = (int)$_POST['user_id'];
    $new_pass = $_POST['new_password'];
    
    if (empty($new_pass)) {
        $error = 'كلمة المرور الجديدة مطلوبة';
    } elseif (changePwd($id, $new_pass)) {
        $_SESSION['message'] = 'تم إعادة تعيين كلمة المرور بنجاح';
        logAct('reset_password', 'إعادة تعيين كلمة مرور');
        redirect('teachers.php');
    } else {
        $error = 'حدث خطأ أثناء إعادة التعيين';
    }
}

// =============================================================================
// جلب البيانات للعرض
// =============================================================================

$staff = allStaff();
$stats = adminStats();

// إحصائيات إضافية
$total_staff = count($staff);
$active_staff = count(array_filter($staff, fn($u) => $u['is_active']));
$teachers_count = count(array_filter($staff, fn($u) => $u['Primary_Role'] == 'teacher'));
$admins_count = count(array_filter($staff, fn($u) => $u['Primary_Role'] == 'admin'));

// جلب بيانات الموظف للتعديل
$edit_user = null;
if ($edit_id) {
    $edit_user = userById($edit_id);
    if (!$edit_user) {
        $error = 'الموظف غير موجود';
        $edit_id = 0;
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
            <i class="fas fa-users-cog" style="font-size: 2.5em; color: var(--accent);"></i>
            <h3><?= $total_staff ?></h3>
            <p>إجمالي الموظفين</p>
        </div>
        <div class="stat-card">
            <i class="fas fa-user-check" style="font-size: 2.5em; color: var(--success);"></i>
            <h3><?= $active_staff ?></h3>
            <p>موظفين نشطين</p>
        </div>
        <div class="stat-card">
            <i class="fas fa-chalkboard-teacher" style="font-size: 2.5em; color: var(--info);"></i>
            <h3><?= $teachers_count ?></h3>
            <p>معلمين</p>
        </div>
        <div class="stat-card">
            <i class="fas fa-crown" style="font-size: 2.5em; color: var(--warning);"></i>
            <h3><?= $admins_count ?></h3>
            <p>إدارة</p>
        </div>
    </div>

    <!-- ===== شريط الإجراءات ===== -->
    <div class="action-bar">
        <div class="action-buttons">
            <a href="?export=csv" class="btn btn-success">
                <i class="fas fa-download"></i> تصدير CSV
            </a>
            <a href="?add=1" class="btn btn-primary">
                <i class="fas fa-plus-circle"></i> إضافة موظف
            </a>
        </div>
        <div class="filter-bar">
            <input type="text" id="searchInput" class="search-box" 
                   placeholder="🔍 بحث عن موظف..." onkeyup="searchTable()">
        </div>
    </div>

    <!-- ===== نموذج إضافة/تعديل موظف ===== -->
    <?php if (isset($_GET['add']) || $edit_id): ?>
        <div class="card">
            <h2>
                <i class="fas fa-<?= $edit_id ? 'edit' : 'user-plus' ?>"></i>
                <?= $edit_id ? 'تعديل بيانات الموظف' : 'إضافة موظف جديد' ?>
            </h2>
            
            <form method="POST" class="staff-form">
                <div class="form-grid">
                    <!-- الاسم الكامل -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-user"></i>
                            الاسم الكامل <span class="required">*</span>
                        </label>
                        <input type="text" name="full_name" required 
                               value="<?= htmlspecialchars($edit_user['Full_Name'] ?? '') ?>">
                    </div>
                    
                    <!-- اسم المستخدم -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-user-tag"></i>
                            اسم المستخدم <span class="required">*</span>
                        </label>
                        <input type="text" name="username" required 
                               value="<?= htmlspecialchars($edit_user['Username'] ?? '') ?>"
                               <?= $edit_id ? 'readonly' : '' ?>>
                    </div>
                    
                    <!-- كلمة المرور -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-lock"></i>
                            كلمة المرور <?= !$edit_id ? '<span class="required">*</span>' : '' ?>
                        </label>
                        <input type="password" name="password" 
                               <?= $edit_id ? 'placeholder="اترك فارغاً إذا لم ترد التغيير"' : 'required' ?>>
                    </div>
                    
                    <!-- البريد الإلكتروني -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-envelope"></i>
                            البريد الإلكتروني
                        </label>
                        <input type="email" name="email" 
                               value="<?= htmlspecialchars($edit_user['Email'] ?? '') ?>">
                    </div>
                    
                    <!-- رقم الجوال -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-phone"></i>
                            رقم الجوال
                        </label>
                        <input type="text" name="mobile" 
                               value="<?= htmlspecialchars($edit_user['Mobile'] ?? '') ?>">
                    </div>
                    
                    <!-- الدور الأساسي -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-user-tie"></i>
                            الدور الأساسي <span class="required">*</span>
                        </label>
                        <select name="primary_role" required>
                            <option value="admin" <?= ($edit_user['Primary_Role'] ?? '') == 'admin' ? 'selected' : '' ?>>مدير</option>
                            <option value="vice_principal" <?= ($edit_user['Primary_Role'] ?? '') == 'vice_principal' ? 'selected' : '' ?>>وكيل</option>
                            <option value="teacher" <?= ($edit_user['Primary_Role'] ?? '') == 'teacher' ? 'selected' : '' ?>>معلم</option>
                            <option value="counselor" <?= ($edit_user['Primary_Role'] ?? '') == 'counselor' ? 'selected' : '' ?>>مرشد</option>
                            <option value="maintenance" <?= ($edit_user['Primary_Role'] ?? '') == 'maintenance' ? 'selected' : '' ?>>مشرف صيانة</option>
                        </select>
                    </div>
                    
                    <!-- الدور الإضافي -->
                    <div class="form-group">
                        <label>
                            <i class="fas fa-user-plus"></i>
                            دور إضافي (اختياري)
                        </label>
                        <select name="secondary_role">
                            <option value="">-- لا يوجد --</option>
                            <option value="vice_principal" <?= ($edit_user['Secondary_Role'] ?? '') == 'vice_principal' ? 'selected' : '' ?>>وكيل</option>
                            <option value="counselor" <?= ($edit_user['Secondary_Role'] ?? '') == 'counselor' ? 'selected' : '' ?>>مرشد</option>
                        </select>
                    </div>
                    
                    <!-- الحالة -->
                    <div class="form-group checkbox-group">
                        <label>
                            <input type="checkbox" name="is_active" 
                                   <?= !isset($edit_user) || $edit_user['is_active'] ? 'checked' : '' ?>>
                            <i class="fas fa-check-circle"></i>
                            الحساب نشط
                        </label>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="submit" name="save_teacher" class="btn btn-primary">
                        <i class="fas fa-save"></i> 
                        <?= $edit_id ? 'تحديث البيانات' : 'إضافة الموظف' ?>
                    </button>
                    
                    <a href="teachers.php" class="btn btn-secondary">
                        <i class="fas fa-times"></i> إلغاء
                    </a>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- ===== قائمة الموظفين ===== -->
    <div class="card">
        <h2>
            <i class="fas fa-users"></i>
            قائمة الموظفين (<?= $total_staff ?>)
        </h2>
        
        <?php if (empty($staff)): ?>
            <div class="empty-state">
                <i class="fas fa-users-slash"></i>
                <p>لا يوجد موظفين</p>
                <a href="?add=1" class="btn btn-primary">إضافة موظف جديد</a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table id="staffTable">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>الاسم</th>
                            <th>اسم المستخدم</th>
                            <th>البريد</th>
                            <th>الجوال</th>
                            <th>الدور</th>
                            <th>آخر دخول</th>
                            <th>الحالة</th>
                            <th>إجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($staff as $index => $u): ?>
                            <tr>
                                <td><?= $index + 1 ?></td>
                                <td>
                                    <i class="fas fa-user-circle"></i>
                                    <?= htmlspecialchars($u['Full_Name']) ?>
                                </td>
                                <td><?= htmlspecialchars($u['Username']) ?></td>
                                <td><?= htmlspecialchars($u['Email'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($u['Mobile'] ?? '-') ?></td>
                                <td><?= getRoleBadge($u['Primary_Role'], $u['Secondary_Role']) ?></td>
                                <td><?= $u['Last_Login'] ? fDate($u['Last_Login']) : '-' ?></td>
                                <td>
                                    <?php if ($u['is_active']): ?>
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
                                    <a href="?edit=<?= $u['User_ID'] ?>" class="btn-icon btn-edit" title="تعديل">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    
                                    <?php if ($u['User_ID'] != $_SESSION['user_id']): ?>
                                        <button onclick="showResetPassword(<?= $u['User_ID'] ?>, '<?= htmlspecialchars($u['Full_Name']) ?>')" 
                                                class="btn-icon btn-key" title="إعادة تعيين كلمة المرور">
                                            <i class="fas fa-key"></i>
                                        </button>
                                        
                                        <a href="?delete=<?= $u['User_ID'] ?>" class="btn-icon btn-delete" 
                                           onclick="return confirm('هل أنت متأكد من حذف هذا الموظف؟')" title="حذف">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ===== نافذة إعادة تعيين كلمة المرور ===== -->
<div id="resetPasswordModal" class="modal">
    <div class="modal-content">
        <h3><i class="fas fa-key"></i> إعادة تعيين كلمة المرور</h3>
        <p id="resetTeacherName"></p>
        
        <form method="POST">
            <input type="hidden" name="user_id" id="resetUserId">
            
            <div class="form-group">
                <label>كلمة المرور الجديدة</label>
                <input type="password" name="new_password" required>
            </div>
            
            <div class="form-actions">
                <button type="submit" name="reset_password" class="btn btn-primary">
                    <i class="fas fa-save"></i> حفظ
                </button>
                <button type="button" onclick="hideResetPassword()" class="btn btn-secondary">
                    <i class="fas fa-times"></i> إلغاء
                </button>
            </div>
        </form>
    </div>
</div>

<style>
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
    max-width: 400px;
    width: 90%;
}

.modal.show {
    display: flex;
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

.btn-edit {
    background: var(--warning);
    color: var(--dark);
}

.btn-delete {
    background: var(--danger);
}

.btn-key {
    background: var(--info);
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

.required {
    color: var(--danger);
    margin-right: 3px;
}
</style>

<script>
function searchTable() {
    let input = document.getElementById('searchInput');
    let filter = input.value.toLowerCase();
    let table = document.getElementById('staffTable');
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

function showResetPassword(id, name) {
    document.getElementById('resetUserId').value = id;
    document.getElementById('resetTeacherName').innerHTML = 'الموظف: <strong>' + name + '</strong>';
    document.getElementById('resetPasswordModal').classList.add('show');
}

function hideResetPassword() {
    document.getElementById('resetPasswordModal').classList.remove('show');
}

// إغلاق النافذة عند النقر خارجها
document.getElementById('resetPasswordModal').addEventListener('click', function(e) {
    if (e.target === this) {
        hideResetPassword();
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