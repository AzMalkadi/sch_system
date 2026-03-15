<?php
/**
 * نظام المدرسة الذكية - الملف الموحد للدوال
 * الإصدار: 7.7 FINAL (النسخة المنقحة النهائية)
 * التاريخ: 13 مارس 2026
 * إعداد: أبو معاذ (عبدالعزيز ملكدي)
 */

// =============================================================================
// الحماية والتهيئة
// =============================================================================

if (!defined('ACCESS_ALLOWED')) {
    define('ACCESS_ALLOWED', true);
}

require_once __DIR__ . '/config.php';

// =============================================================================
// 1. محرك قاعدة البيانات الموحد (محسّن)
// =============================================================================

/**
 * [1.1] dbExec - المحرك الرئيسي لتنفيذ جميع استعلامات قاعدة البيانات
 */
if (!function_exists('dbExec')) {
    function dbExec($sql, $params = [], $mode = 'all') {
        global $conn;
        try {
            if (!$conn) {
                throw new Exception("Database connection not available");
            }
            
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $conn->error);
            }
            
            if (!empty($params)) {
                $types = "";
                foreach ($params as $p) {
                    if (is_int($p)) $types .= "i";
                    elseif (is_double($p)) $types .= "d";
                    else $types .= "s";
                }
                $stmt->bind_param($types, ...$params);
            }
            
            if (!$stmt->execute()) {
                throw new Exception("Execute failed: " . $stmt->error);
            }
            
            $res = null;
            
            if ($mode === 'insert') {
                $res = $conn->insert_id;
            } elseif ($mode === 'update' || $mode === 'delete') {
                $res = $stmt->affected_rows > 0;
            } else {
                $result = $stmt->get_result();
                if ($result) {
                    switch ($mode) {
                        case 'row': 
                            $res = $result->fetch_assoc(); 
                            break;
                        case 'value': 
                            $row = $result->fetch_array(); 
                            $res = $row[0] ?? null; 
                            break;
                        default: 
                            $res = $result->fetch_all(MYSQLI_ASSOC);
                    }
                } else {
                    $res = ($mode === 'row') ? null : [];
                }
            }
            
            $stmt->close();
            return $res;
        } catch (Exception $e) {
            error_log("DB Error: " . $e->getMessage() . " | SQL: " . $sql);
            return ($mode === 'row') ? null : (($mode === 'value') ? null : []);
        }
    }
}

/**
 * [1.2] dbRow - جلب صف واحد
 */
if (!function_exists('dbRow')) {
    function dbRow($sql, $params = []) { 
        return dbExec($sql, $params, 'row'); 
    }
}

/**
 * [1.3] dbAll - جلب كل الصفوف
 */
if (!function_exists('dbAll')) {
    function dbAll($sql, $params = []) { 
        $result = dbExec($sql, $params, 'all');
        return is_array($result) ? $result : [];
    }
}

/**
 * [1.4] dbVal - جلب قيمة واحدة
 */
if (!function_exists('dbVal')) {
    function dbVal($sql, $params = []) { 
        return dbExec($sql, $params, 'value'); 
    }
}

/**
 * [1.5] dbIns - إدراج سجل جديد
 */
if (!function_exists('dbIns')) {
    function dbIns($sql, $params = []) { 
        return dbExec($sql, $params, 'insert'); 
    }
}

/**
 * [1.6] dbUpd - تحديث سجل
 */
if (!function_exists('dbUpd')) {
    function dbUpd($sql, $params = []) { 
        return dbExec($sql, $params, 'update'); 
    }
}

/**
 * [1.7] dbDel - حذف سجل
 */
if (!function_exists('dbDel')) {
    function dbDel($sql, $params = []) { 
        return dbExec($sql, $params, 'delete'); 
    }
}

// دوال التوافق مع الإصدارات السابقة
if (!function_exists('dbFetchOne')) {
    function dbFetchOne($sql, $p=[]) { return dbRow($sql, $p); }
}
if (!function_exists('dbFetchAll')) {
    function dbFetchAll($sql, $p=[]) { return dbAll($sql, $p); }
}
if (!function_exists('dbFetchValue')) {
    function dbFetchValue($sql, $p=[]) { return dbVal($sql, $p); }
}
if (!function_exists('dbInsert')) {
    function dbInsert($sql, $p=[]) { return dbIns($sql, $p); }
}
if (!function_exists('dbUpdate')) {
    function dbUpdate($sql, $p=[]) { return dbUpd($sql, $p); }
}

// =============================================================================
// 2. الأمان والتحقق
// =============================================================================

/**
 * [2.1] clean - تنظيف المدخلات
 */
if (!function_exists('clean')) {
    function clean($d) { 
        return htmlspecialchars(stripslashes(trim($d)), ENT_QUOTES, 'UTF-8'); 
    }
}

/**
 * [2.2] isLogged - التحقق من تسجيل الدخول
 */
if (!function_exists('isLogged')) {
    function isLogged() { 
        return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']); 
    }
}

/**
 * [2.3] hasRole - التحقق من الصلاحية
 */
if (!function_exists('hasRole')) {
    function hasRole($r) { 
        $r = (array)$r; 
        return isLogged() && (in_array($_SESSION['user_role'] ?? '', $r) || in_array($_SESSION['secondary_role'] ?? '', $r)); 
    }
}

/**
 * [2.4] token - توليد رمز عشوائي
 */
if (!function_exists('token')) {
    function token($l=32) { 
        return bin2hex(random_bytes($l/2)); 
    }
}

// =============================================================================
// 3. المستخدمين (مع دوال الأدوار المحسنة)
// =============================================================================

/**
 * [3.1] currentUser - المستخدم الحالي
 */
if (!function_exists('currentUser')) {
    function currentUser() { 
        return isLogged() ? dbRow("SELECT * FROM " . TBL_USERS . " WHERE User_ID=?", [$_SESSION['user_id']]) : null; 
    }
}

/**
 * [3.2] userById - مستخدم بالمعرف
 */
if (!function_exists('userById')) {
    function userById($id) { 
        return dbRow("SELECT * FROM " . TBL_USERS . " WHERE User_ID=?", [$id]); 
    }
}

/**
 * [3.3] allStaff - جميع الموظفين
 */
if (!function_exists('allStaff')) {
    function allStaff() {
        return dbAll("SELECT * FROM " . TBL_USERS . " WHERE Primary_Role!='parent' ORDER BY 
                      FIELD(Primary_Role, 'admin','vice_principal','teacher','counselor','maintenance'), Full_Name");
    }
}

/**
 * [3.4] usersByRole - مستخدمين حسب الدور
 */
if (!function_exists('usersByRole')) {
    function usersByRole($role) {
        return dbAll("SELECT * FROM " . TBL_USERS . " WHERE (Primary_Role=? OR Secondary_Role=?) AND is_active=1 ORDER BY Full_Name", [$role, $role]);
    }
}

/**
 * [3.5] usernameAvail - التحقق من توفر اسم المستخدم
 */
if (!function_exists('usernameAvail')) {
    function usernameAvail($user, $exclude=0) {
        $sql = "SELECT COUNT(*) FROM " . TBL_USERS . " WHERE Username=?";
        $p = [$user];
        if ($exclude) { $sql .= " AND User_ID!=?"; $p[] = $exclude; }
        return dbVal($sql, $p) == 0;
    }
}

/**
 * [3.6] changePwd - تغيير كلمة المرور
 */
if (!function_exists('changePwd')) {
    function changePwd($id, $pwd) {
        return dbUpd("UPDATE " . TBL_USERS . " SET Password=? WHERE User_ID=?", [password_hash($pwd, PASSWORD_DEFAULT), $id]);
    }
}

/**
 * [3.7] addUser - إضافة مستخدم
 */
if (!function_exists('addUser')) {
    function addUser($d) {
        return dbIns("INSERT INTO " . TBL_USERS . " (Full_Name,Username,Password,Email,Mobile,Primary_Role,Secondary_Role,is_active,Created_At) 
                      VALUES (?,?,?,?,?,?,?,?,NOW())", [
            $d['name'], $d['user'], password_hash($d['pass'], PASSWORD_DEFAULT), 
            $d['email']??null, $d['mobile']??null, $d['role'], $d['role2']??null, $d['active']??1
        ]);
    }
}

/**
 * [3.8] updateUser - تحديث مستخدم
 */
if (!function_exists('updateUser')) {
    function updateUser($id, $d) {
        $sets = []; $p = [];
        foreach ($d as $f=>$v) {
            if ($f=='pass' && $v) { 
                $sets[]="Password=?"; 
                $p[]=password_hash($v, PASSWORD_DEFAULT); 
            } elseif ($f!='id') { 
                $sets[]="$f=?"; 
                $p[]=$v; 
            }
        }
        if (empty($sets)) return true;
        $p[] = $id;
        return dbUpd("UPDATE " . TBL_USERS . " SET " . implode(',', $sets) . " WHERE User_ID=?", $p);
    }
}

/**
 * [3.9] deleteUser - حذف مستخدم
 */
if (!function_exists('deleteUser')) {
    function deleteUser($id, $soft=true) {
        return $soft ? dbUpd("UPDATE " . TBL_USERS . " SET is_active=0 WHERE User_ID=?", [$id]) 
                     : dbDel("DELETE FROM " . TBL_USERS . " WHERE User_ID=?", [$id]);
    }
}

/**
 * [3.10] getRoleName - اسم الدور
 */
if (!function_exists('getRoleName')) {
    function getRoleName($role) {
        $names = [
            'admin' => 'مدير',
            'vice_principal' => 'وكيل',
            'teacher' => 'معلم',
            'counselor' => 'مرشد',
            'maintenance' => 'مشرف صيانة',
            'parent' => 'ولي أمر'
        ];
        return $names[$role] ?? $role;
    }
}

/**
 * [3.11] getRoleIcon - أيقونة الدور
 */
if (!function_exists('getRoleIcon')) {
    function getRoleIcon($role) {
        $icons = [
            'admin' => 'fa-crown',
            'vice_principal' => 'fa-user-tie',
            'teacher' => 'fa-chalkboard-teacher',
            'counselor' => 'fa-hand-holding-heart',
            'maintenance' => 'fa-tools',
            'parent' => 'fa-users'
        ];
        return $icons[$role] ?? 'fa-user';
    }
}

/**
 * [3.12] getRoleBadge - شارة الدور (HTML)
 */
if (!function_exists('getRoleBadge')) {
    function getRoleBadge($primary, $secondary = null) {
        $role_classes = [
            'admin' => 'badge-danger',
            'vice_principal' => 'badge-warning',
            'teacher' => 'badge-success',
            'counselor' => 'badge-info',
            'maintenance' => 'badge-secondary',
            'parent' => 'badge-primary'
        ];
        
        $html = '<span class="badge ' . ($role_classes[$primary] ?? 'badge-secondary') . '">';
        $html .= '<i class="fas ' . getRoleIcon($primary) . '"></i> ';
        $html .= getRoleName($primary);
        $html .= '</span>';
        
        if ($secondary) {
            $html .= ' <span class="badge badge-light">+ ' . getRoleName($secondary) . '</span>';
        }
        
        return $html;
    }
}

// =============================================================================
// 4. الطلاب (محسّن)
// =============================================================================

/**
 * [4.1] studentById - طالب بالمعرف
 */
if (!function_exists('studentById')) {
    function studentById($id) { 
        return dbRow("SELECT * FROM " . TBL_STUDENTS . " WHERE Student_ID=?", [$id]); 
    }
}

/**
 * [4.2] studentsByClass - طلاب فصل
 */
if (!function_exists('studentsByClass')) {
    function studentsByClass($cid) { 
        $result = dbAll("SELECT * FROM " . TBL_STUDENTS . " WHERE Class_ID=? AND is_active=1 ORDER BY Student_Name", [$cid]);
        return is_array($result) ? $result : [];
    }
}

/**
 * [4.3] studentsByGuardian - أبناء ولي الأمر
 */
if (!function_exists('studentsByGuardian')) {
    function studentsByGuardian($mob) { 
        return dbAll("SELECT * FROM " . TBL_STUDENTS . " WHERE Guardian_Mobile=? AND is_active=1 ORDER BY Student_Name", [$mob]); 
    }
}

/**
 * [4.4] studentClass - فصل الطالب
 */
if (!function_exists('studentClass')) {
    function studentClass($sid) { 
        return dbRow("SELECT c.* FROM " . TBL_CLASSES . " c JOIN " . TBL_STUDENTS . " s ON c.Class_ID=s.Class_ID WHERE s.Student_ID=?", [$sid]); 
    }
}

/**
 * [4.5] searchStudents - بحث عن طلاب
 */
if (!function_exists('searchStudents')) {
    function searchStudents($q) {
        $q = "%$q%";
        return dbAll("SELECT s.*, c.Class_Name FROM " . TBL_STUDENTS . " s 
                      LEFT JOIN " . TBL_CLASSES . " c ON s.Class_ID=c.Class_ID 
                      WHERE s.Student_Name LIKE ? OR s.Student_Email LIKE ? OR s.Guardian_Name LIKE ? OR s.Student_ID LIKE ?
                      ORDER BY s.Student_Name LIMIT 50", [$q, $q, $q, $q]);
    }
}

/**
 * [4.6] studentStats - إحصائيات الطالب
 */
if (!function_exists('studentStats')) {
    function studentStats($id) {
        $result = dbRow("SELECT 
                SUM(CASE WHEN Status_Code IN ('ح','ج','م','ذ') THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN Status_Code='غ' THEN 1 ELSE 0 END) as absent,
                SUM(CASE WHEN Status_Code='ش' THEN 1 ELSE 0 END) as misbehave,
                SUM(CASE WHEN Status_Code='ج' THEN 1 ELSE 0 END) as positive
            FROM " . TBL_ATTENDANCE_LOG . " WHERE Student_ID=?", [$id]);
        
        return $result ?: ['present'=>0, 'absent'=>0, 'misbehave'=>0, 'positive'=>0];
    }
}

/**
 * [4.7] addStudent - إضافة طالب جديد
 */
if (!function_exists('addStudent')) {
    function addStudent($d) {
        return dbIns("INSERT INTO " . TBL_STUDENTS . " 
                      (Student_ID,Student_Name,madrasati_name,Student_Email,Email,Mobile,Guardian_Name,Guardian_Mobile,Class_ID,is_active,Created_At) 
                      VALUES (?,?,?,?,?,?,?,?,?,?,NOW())", [
            $d['id'], $d['name'], $d['mad']??null, $d['semail']??null, $d['email']??null, 
            $d['mobile']??null, $d['gname'], $d['gmobile'], $d['class']??null, $d['active']??1
        ]);
    }
}

/**
 * [4.8] updateStudent - تحديث بيانات طالب
 */
if (!function_exists('updateStudent')) {
    function updateStudent($id, $d) {
        $sets = []; $p = [];
        foreach ($d as $f=>$v) { 
            if ($f!='id') { 
                $sets[]="$f=?"; 
                $p[]=$v; 
            }
        }
        if (empty($sets)) return true;
        $p[] = $id;
        return dbUpd("UPDATE " . TBL_STUDENTS . " SET " . implode(',', $sets) . " WHERE Student_ID=?", $p);
    }
}

/**
 * [4.9] deleteStudent - حذف طالب
 */
if (!function_exists('deleteStudent')) {
    function deleteStudent($id, $soft=true) {
        $att = dbVal("SELECT COUNT(*) FROM " . TBL_ATTENDANCE_LOG . " WHERE Student_ID=?", [$id]);
        if ($att>0 || $soft) return dbUpd("UPDATE " . TBL_STUDENTS . " SET is_active=0 WHERE Student_ID=?", [$id]);
        return dbDel("DELETE FROM " . TBL_STUDENTS . " WHERE Student_ID=?", [$id]);
    }
}

// =============================================================================
// 5. الفصول (محسّن)
// =============================================================================

/**
 * [5.1] allClasses - جميع الفصول
 */
if (!function_exists('allClasses')) {
    function allClasses() { 
        return dbAll("SELECT * FROM " . TBL_CLASSES . " WHERE is_active=1 ORDER BY Class_ID"); 
    }
}

/**
 * [5.2] classById - فصل بالمعرف
 */
if (!function_exists('classById')) {
    function classById($id) { 
        return dbRow("SELECT * FROM " . TBL_CLASSES . " WHERE Class_ID=?", [$id]); 
    }
}

/**
 * [5.3] addClass - إضافة فصل
 */
if (!function_exists('addClass')) {
    function addClass($id, $name, $level=3) {
        $grade = (preg_match('/^(\d+)/', $id, $m)) ? 
            (['1'=>'أول ثانوي','2'=>'ثاني ثانوي','3'=>'ثالث ثانوي','4'=>'أول متوسط','5'=>'ثاني متوسط','6'=>'ثالث متوسط'][$m[1]] ?? $m[1].' ثانوي') : '';
        return dbIns("INSERT INTO " . TBL_CLASSES . " (Class_ID,Class_Name,Grade_Level,Level_ID,is_active,Created_At) VALUES (?,?,?,?,1,NOW())", 
                     [$id, $name, $grade, $level]);
    }
}

/**
 * [5.4] updateClass - تحديث فصل
 */
if (!function_exists('updateClass')) {
    function updateClass($id, $d) {
        $sets = []; $p = [];
        foreach ($d as $f=>$v) { 
            if ($f!='Class_ID') { 
                $sets[]="$f=?"; 
                $p[]=$v; 
            }
        }
        if (empty($sets)) return true;
        $p[] = $id;
        return dbUpd("UPDATE " . TBL_CLASSES . " SET " . implode(',', $sets) . " WHERE Class_ID=?", $p);
    }
}

/**
 * [5.5] deleteClass - حذف فصل
 */
if (!function_exists('deleteClass')) {
    function deleteClass($id) {
        $stu = dbVal("SELECT COUNT(*) FROM " . TBL_STUDENTS . " WHERE Class_ID=? AND is_active=1", [$id]);
        return $stu ? false : dbUpd("UPDATE " . TBL_CLASSES . " SET is_active=0 WHERE Class_ID=?", [$id]);
    }
}

/**
 * [5.6] classStats - إحصائيات الفصول
 */
if (!function_exists('classStats')) {
    function classStats() {
        return dbAll("SELECT c.Class_ID, c.Class_Name, c.Grade_Level,
                      COUNT(s.Student_ID) as total,
                      SUM(CASE WHEN s.is_active=1 THEN 1 ELSE 0 END) as active,
                      (SELECT COUNT(*) FROM " . TBL_TEACHING_ASSIGNMENTS . " ta WHERE ta.Class_ID=c.Class_ID) as teachers
                      FROM " . TBL_CLASSES . " c LEFT JOIN " . TBL_STUDENTS . " s ON c.Class_ID=s.Class_ID
                      GROUP BY c.Class_ID ORDER BY c.Class_ID");
    }
}

/**
 * [5.7] ensureClass - التأكد من وجود فصل
 */
if (!function_exists('ensureClass')) {
    function ensureClass($id) {
        $id = trim(strtolower($id));
        $exists = dbVal("SELECT Class_ID FROM " . TBL_CLASSES . " WHERE LOWER(Class_ID)=?", [$id]);
        return $exists ?: (addClass($id, 'الصف ' . strtoupper($id)) ? $id : null);
    }
}

// =============================================================================
// 6. المواد (محسّن)
// =============================================================================

/**
 * [6.1] allSubjects - جميع المواد
 */
if (!function_exists('allSubjects')) {
    function allSubjects() { 
        return dbAll("SELECT * FROM " . TBL_SUBJECTS . " WHERE is_active=1 ORDER BY Subject_Name"); 
    }
}

/**
 * [6.2] subjectById - مادة بالمعرف
 */
if (!function_exists('subjectById')) {
    function subjectById($id) { 
        return dbRow("SELECT * FROM " . TBL_SUBJECTS . " WHERE Subject_ID=?", [$id]); 
    }
}

/**
 * [6.3] addSubject - إضافة مادة جديدة
 */
if (!function_exists('addSubject')) {
    function addSubject($d) {
        return dbIns("INSERT INTO " . TBL_SUBJECTS . " (Subject_Name,Subject_Code,Department,is_active) VALUES (?,?,?,?)", 
                     [$d['name'], $d['code']??null, $d['dept']??null, $d['active']??1]);
    }
}

/**
 * [6.4] updateSubject - تحديث بيانات مادة
 */
if (!function_exists('updateSubject')) {
    function updateSubject($id, $d) {
        $sets = []; $p = [];
        foreach ($d as $f=>$v) { 
            $sets[]="$f=?"; 
            $p[]=$v; 
        }
        $p[] = $id;
        return dbUpd("UPDATE " . TBL_SUBJECTS . " SET " . implode(',', $sets) . " WHERE Subject_ID=?", $p);
    }
}

/**
 * [6.5] deleteSubject - حذف مادة
 */
if (!function_exists('deleteSubject')) {
    function deleteSubject($id) {
        $ass = dbVal("SELECT COUNT(*) FROM " . TBL_TEACHING_ASSIGNMENTS . " WHERE Subject_ID=?", [$id]);
        if ($ass>0) return dbUpd("UPDATE " . TBL_SUBJECTS . " SET is_active=0 WHERE Subject_ID=?", [$id]);
        return dbDel("DELETE FROM " . TBL_SUBJECTS . " WHERE Subject_ID=?", [$id]);
    }
}

// =============================================================================
// 7. التوزيعات التدريسية
// =============================================================================

/**
 * [7.1] allAssignments - جميع التوزيعات
 */
if (!function_exists('allAssignments')) {
    function allAssignments() {
        return dbAll("SELECT ta.*, u.Full_Name as tname, s.Subject_Name as subname, c.Class_Name as cname 
                      FROM " . TBL_TEACHING_ASSIGNMENTS . " ta
                      JOIN " . TBL_USERS . " u ON ta.Teacher_ID=u.User_ID
                      JOIN " . TBL_SUBJECTS . " s ON ta.Subject_ID=s.Subject_ID
                      JOIN " . TBL_CLASSES . " c ON ta.Class_ID=c.Class_ID
                      ORDER BY c.Class_ID, s.Subject_Name");
    }
}

/**
 * [7.2] assignmentsByTeacher - توزيعات معلم
 */
if (!function_exists('assignmentsByTeacher')) {
    function assignmentsByTeacher($tid) {
        return dbAll("SELECT ta.*, s.Subject_Name, c.Class_Name 
                      FROM " . TBL_TEACHING_ASSIGNMENTS . " ta
                      JOIN " . TBL_SUBJECTS . " s ON ta.Subject_ID=s.Subject_ID
                      JOIN " . TBL_CLASSES . " c ON ta.Class_ID=c.Class_ID
                      WHERE ta.Teacher_ID=? ORDER BY c.Class_ID, s.Subject_Name", [$tid]);
    }
}

/**
 * [7.3] addAssignment - إضافة توزيع
 */
if (!function_exists('addAssignment')) {
    function addAssignment($d) {
        return dbIns("INSERT INTO " . TBL_TEACHING_ASSIGNMENTS . " (Teacher_ID,Subject_ID,Class_ID,Academic_Year,is_active) VALUES (?,?,?,?,?)", [
            $d['tid'], $d['sid'], $d['cid'], $d['year']??(date('Y').'-'.(date('Y')+1)), $d['active']??1
        ]);
    }
}

/**
 * [7.4] deleteAssignment - حذف توزيع
 */
if (!function_exists('deleteAssignment')) {
    function deleteAssignment($id) {
        $sch = dbVal("SELECT COUNT(*) FROM " . TBL_SCHEDULES . " WHERE Assignment_ID=?", [$id]);
        if ($sch>0) return dbUpd("UPDATE " . TBL_TEACHING_ASSIGNMENTS . " SET is_active=0 WHERE Assignment_ID=?", [$id]);
        return dbDel("DELETE FROM " . TBL_TEACHING_ASSIGNMENTS . " WHERE Assignment_ID=?", [$id]);
    }
}

// =============================================================================
// 8. التحضير والجدول (محسّن - دمج كامل)
// =============================================================================

/**
 * [8.1] recordAttendance - تسجيل تحضير طالب
 */
if (!function_exists('recordAttendance')) {
    function recordAttendance($sid, $schid, $code, $tid, $notes='') {
        $date = date('Y-m-d');
        $sub = dbVal("SELECT Sub_ID FROM " . TBL_SUBSTITUTION_LOG . " WHERE Original_Schedule_ID=? AND Sub_Date=?", [$schid, $date]);
        $ex = $sub ? 1 : 0;
        $exists = dbVal("SELECT Log_ID FROM " . TBL_ATTENDANCE_LOG . " WHERE Student_ID=? AND Schedule_ID=? AND Date=?", [$sid, $schid, $date]);
        if ($exists) {
            dbUpd("UPDATE " . TBL_ATTENDANCE_LOG . " SET Status_Code=?, Teacher_ID=?, Notes=?, Is_Excluded=? WHERE Log_ID=?", 
                                   [$code, $tid, $notes, $ex, $exists]);
            return $exists;
        }
        return dbIns("INSERT INTO " . TBL_ATTENDANCE_LOG . " (Student_ID,Schedule_ID,Substitution_ID,Status_Code,Teacher_ID,Date,Is_Excluded,Notes,Created_At) 
                      VALUES (?,?,?,?,?,?,?,?,NOW())", [$sid, $schid, $sub, $code, $tid, $date, $ex, $notes]);
    }
}

/**
 * [8.2] attendanceRange - تحضيرات طالب في نطاق تاريخي
 */
if (!function_exists('attendanceRange')) {
    function attendanceRange($sid, $start, $end, $limit=100) {
        return dbAll("SELECT al.*, s.Lesson_Number, sub.Subject_Name, u.Full_Name as tname
                      FROM " . TBL_ATTENDANCE_LOG . " al
                      JOIN " . TBL_SCHEDULES . " s ON al.Schedule_ID=s.Schedule_ID
                      JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON s.Assignment_ID=ta.Assignment_ID
                      JOIN " . TBL_SUBJECTS . " sub ON ta.Subject_ID=sub.Subject_ID
                      JOIN " . TBL_USERS . " u ON al.Teacher_ID=u.User_ID
                      WHERE al.Student_ID=? AND al.Date BETWEEN ? AND ?
                      ORDER BY al.Date DESC, s.Lesson_Number DESC LIMIT ?", [$sid, $start, $end, $limit]);
    }
}

/**
 * [8.3] getStudentAttendanceRange - اسم بديل للدالة السابقة
 */
if (!function_exists('getStudentAttendanceRange')) {
    function getStudentAttendanceRange($sid, $start, $end, $limit=100) {
        return attendanceRange($sid, $start, $end, $limit);
    }
}

/**
 * [8.4] getStudentTimeline - مسار الطالب (آخر 4 حصص)
 */
if (!function_exists('getStudentTimeline')) {
    function getStudentTimeline($sid, $current, $date) {
        $result = dbAll("
            SELECT 
                s.Lesson_Number, 
                sub.Subject_Name, 
                u.Full_Name as Teacher_Name, 
                al.Status_Code,
                (SELECT COUNT(*) FROM " . TBL_EVIDENCE . " e WHERE e.Related_To_Type = 'attendance' AND e.Related_To_ID = al.Log_ID) as has_evidence
            FROM " . TBL_ATTENDANCE_LOG . " al
            JOIN " . TBL_SCHEDULES . " s ON al.Schedule_ID = s.Schedule_ID
            JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON s.Assignment_ID = ta.Assignment_ID
            JOIN " . TBL_SUBJECTS . " sub ON ta.Subject_ID = sub.Subject_ID
            JOIN " . TBL_USERS . " u ON al.Teacher_ID = u.User_ID
            WHERE al.Student_ID = ? AND al.Date = ? AND s.Lesson_Number < ?
            ORDER BY s.Lesson_Number
        ", [$sid, $date, $current]);
        
        return is_array($result) ? $result : [];
    }
}

/**
 * [8.5] studentAverage - حساب متوسط الطالب
 */
if (!function_exists('studentAverage')) {
    function studentAverage($sid, $start, $end) {
        $d = dbRow("SELECT SUM(as2.Default_Weight) as total, COUNT(*) as count 
                    FROM " . TBL_ATTENDANCE_LOG . " al 
                    JOIN " . TBL_ATTENDANCE_SETTINGS . " as2 ON al.Status_Code=as2.Status_Code 
                    WHERE al.Student_ID=? AND al.Date BETWEEN ? AND ? AND al.Is_Excluded=0", [$sid, $start, $end]);
        return ($d && isset($d['count']) && $d['count']>0) ? round(($d['total']/$d['count'])*10, 2) : 0;
    }
}

/**
 * [8.6] teacherSchedule - جدول معلم في يوم معين
 */
if (!function_exists('teacherSchedule')) {
    function teacherSchedule($tid, $day) {
        // سيتم تحديث هذه الدالة لاحقاً لاستخدام الإعدادات من قاعدة البيانات
        if ($day == 'Friday' || $day == 'Saturday') {
            return [];
        }
        
        $result = dbAll("SELECT sch.*, c.Class_Name, c.Class_ID, sub.Subject_Name,
                      (SELECT COUNT(*) FROM " . TBL_SUBSTITUTION_LOG . " sl WHERE sl.Original_Schedule_ID=sch.Schedule_ID AND sl.Sub_Date=CURDATE()) as is_sub
                      FROM " . TBL_SCHEDULES . " sch
                      JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON sch.Assignment_ID=ta.Assignment_ID
                      JOIN " . TBL_CLASSES . " c ON ta.Class_ID=c.Class_ID
                      JOIN " . TBL_SUBJECTS . " sub ON ta.Subject_ID=sub.Subject_ID
                      WHERE (ta.Teacher_ID=? OR EXISTS (SELECT 1 FROM " . TBL_SUBSTITUTION_LOG . " sl WHERE sl.Original_Schedule_ID=sch.Schedule_ID AND sl.Sub_Teacher_ID=? AND sl.Sub_Date=CURDATE()))
                      AND sch.Day_of_Week=? ORDER BY sch.Lesson_Number", [$tid, $tid, $day]);
        
        return is_array($result) ? $result : [];
    }
}

/**
 * [8.7] pendingLessons - الحصص غير المحضرة
 */
if (!function_exists('pendingLessons')) {
    function pendingLessons($date=null) {
        $date = $date ?? date('Y-m-d');
        $day = date('l', strtotime($date));
        return dbAll("SELECT sch.Schedule_ID, sch.Lesson_Number, sch.Start_Time, c.Class_Name, sub.Subject_Name, u.Full_Name as tname
                      FROM " . TBL_SCHEDULES . " sch
                      JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON sch.Assignment_ID=ta.Assignment_ID
                      JOIN " . TBL_CLASSES . " c ON ta.Class_ID=c.Class_ID
                      JOIN " . TBL_SUBJECTS . " sub ON ta.Subject_ID=sub.Subject_ID
                      JOIN " . TBL_USERS . " u ON ta.Teacher_ID=u.User_ID
                      WHERE sch.Day_of_Week=? AND NOT EXISTS (SELECT 1 FROM " . TBL_ATTENDANCE_LOG . " al WHERE al.Schedule_ID=sch.Schedule_ID AND al.Date=?)
                      ORDER BY sch.Lesson_Number", [$day, $date]);
    }
}

/**
 * [8.8] getTeacherWeekSchedule - جدول معلم لأسبوع كامل
 */
if (!function_exists('getTeacherWeekSchedule')) {
    function getTeacherWeekSchedule($teacher_id, $start_date, $end_date) {
        $days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'];
        $schedule = [];
        
        foreach ($days as $day) {
            $schedule[$day] = dbAll("
                SELECT 
                    sch.Schedule_ID,
                    sch.Lesson_Number,
                    sch.Start_Time,
                    sch.End_Time,
                    c.Class_Name,
                    sub.Subject_Name,
                    (SELECT COUNT(*) FROM " . TBL_SUBSTITUTION_LOG . " sl 
                     WHERE sl.Original_Schedule_ID = sch.Schedule_ID 
                     AND sl.Sub_Date BETWEEN ? AND ?) as has_substitution
                FROM " . TBL_SCHEDULES . " sch
                JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON sch.Assignment_ID = ta.Assignment_ID
                JOIN " . TBL_CLASSES . " c ON ta.Class_ID = c.Class_ID
                JOIN " . TBL_SUBJECTS . " sub ON ta.Subject_ID = sub.Subject_ID
                WHERE ta.Teacher_ID = ? AND sch.Day_of_Week = ?
                ORDER BY sch.Lesson_Number
            ", [$start_date, $end_date, $teacher_id, $day]);
            
            if (!is_array($schedule[$day])) {
                $schedule[$day] = [];
            }
        }
        
        return $schedule;
    }
}

/**
 * [8.9] getTeacherDaySchedule - جدول معلم ليوم محدد
 */
if (!function_exists('getTeacherDaySchedule')) {
    function getTeacherDaySchedule($teacher_id, $date) {
        $day_of_week = date('l', strtotime($date));
        
        return dbAll("
            SELECT 
                sch.Schedule_ID,
                sch.Lesson_Number,
                sch.Start_Time,
                sch.End_Time,
                c.Class_Name,
                sub.Subject_Name,
                (SELECT COUNT(*) FROM " . TBL_SUBSTITUTION_LOG . " sl 
                 WHERE sl.Original_Schedule_ID = sch.Schedule_ID 
                 AND sl.Sub_Date = ?) as is_substitution,
                (SELECT COUNT(*) FROM " . TBL_ATTENDANCE_LOG . " al 
                 WHERE al.Schedule_ID = sch.Schedule_ID AND al.Date = ?) as is_attended
            FROM " . TBL_SCHEDULES . " sch
            JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON sch.Assignment_ID = ta.Assignment_ID
            JOIN " . TBL_CLASSES . " c ON ta.Class_ID = c.Class_ID
            JOIN " . TBL_SUBJECTS . " sub ON ta.Subject_ID = sub.Subject_ID
            WHERE ta.Teacher_ID = ? AND sch.Day_of_Week = ?
            ORDER BY sch.Lesson_Number
        ", [$date, $date, $teacher_id, $day_of_week]);
    }
}

/**
 * [8.10] addSchedule - إضافة حصة جديدة
 */
if (!function_exists('addSchedule')) {
    function addSchedule($data) {
        global $conn;
        $check_column = $conn->query("SHOW COLUMNS FROM " . TBL_SCHEDULES . " LIKE 'Week_Number'");
        
        if ($check_column && $check_column->num_rows > 0) {
            return dbIns("
                INSERT INTO " . TBL_SCHEDULES . " 
                (Assignment_ID, Day_of_Week, Lesson_Number, Start_Time, End_Time, Term_ID, Is_Official, Week_Number) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $data['assignment_id'],
                    $data['day_of_week'],
                    $data['lesson_number'],
                    $data['start_time'] ?? null,
                    $data['end_time'] ?? null,
                    $data['term_id'] ?? null,
                    $data['is_official'] ?? 1,
                    $data['week_number'] ?? 1
                ]
            );
        } else {
            return dbIns("
                INSERT INTO " . TBL_SCHEDULES . " 
                (Assignment_ID, Day_of_Week, Lesson_Number, Start_Time, End_Time, Term_ID, Is_Official) 
                VALUES (?, ?, ?, ?, ?, ?, ?)",
                [
                    $data['assignment_id'],
                    $data['day_of_week'],
                    $data['lesson_number'],
                    $data['start_time'] ?? null,
                    $data['end_time'] ?? null,
                    $data['term_id'] ?? null,
                    $data['is_official'] ?? 1
                ]
            );
        }
    }
}

/**
 * [8.11] updateSchedule - تحديث حصة
 */
if (!function_exists('updateSchedule')) {
    function updateSchedule($schedule_id, $data) {
        $sets = [];
        $params = [];
        foreach ($data as $field => $value) {
            $sets[] = "$field = ?";
            $params[] = $value;
        }
        if (empty($sets)) return true;
        $params[] = $schedule_id;
        return dbUpd("UPDATE " . TBL_SCHEDULES . " SET " . implode(', ', $sets) . " WHERE Schedule_ID = ?", $params);
    }
}

/**
 * [8.12] deleteSchedule - حذف حصة
 */
if (!function_exists('deleteSchedule')) {
    function deleteSchedule($schedule_id) {
        $attendance = dbVal("SELECT COUNT(*) FROM " . TBL_ATTENDANCE_LOG . " WHERE Schedule_ID = ?", [$schedule_id]);
        if ($attendance > 0) return false;
        return dbDel("DELETE FROM " . TBL_SCHEDULES . " WHERE Schedule_ID = ?", [$schedule_id]);
    }
}

/**
 * [8.13] getScheduleById - جلب بيانات حصة
 */
if (!function_exists('getScheduleById')) {
    function getScheduleById($schedule_id) {
        return dbRow("SELECT * FROM " . TBL_SCHEDULES . " WHERE Schedule_ID = ?", [$schedule_id]);
    }
}

/**
 * [8.14] getSchedulesByAssignment - جلب حصص توزيع معين
 */
if (!function_exists('getSchedulesByAssignment')) {
    function getSchedulesByAssignment($assignment_id) {
        return dbAll("SELECT * FROM " . TBL_SCHEDULES . " WHERE Assignment_ID = ? ORDER BY Day_of_Week, Lesson_Number", [$assignment_id]);
    }
}

/**
 * [8.15] getSchedulesByClass - جلب جدول فصل معين
 */
if (!function_exists('getSchedulesByClass')) {
    function getSchedulesByClass($class_id, $term_id = null) {
        $sql = "SELECT s.*, ta.Subject_ID, sub.Subject_Name, u.Full_Name as Teacher_Name
                FROM " . TBL_SCHEDULES . " s
                JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON s.Assignment_ID = ta.Assignment_ID
                JOIN " . TBL_SUBJECTS . " sub ON ta.Subject_ID = sub.Subject_ID
                JOIN " . TBL_USERS . " u ON ta.Teacher_ID = u.User_ID
                WHERE ta.Class_ID = ?";
        $params = [$class_id];
        
        if ($term_id) {
            $sql .= " AND s.Term_ID = ?";
            $params[] = $term_id;
        }
        
        $sql .= " ORDER BY s.Day_of_Week, s.Lesson_Number";
        return dbAll($sql, $params);
    }
}

/**
 * [8.16] getSchedulesByTeacher - جلب جدول معلم معين
 */
if (!function_exists('getSchedulesByTeacher')) {
    function getSchedulesByTeacher($teacher_id, $term_id = null) {
        $sql = "SELECT s.*, ta.Class_ID, c.Class_Name, sub.Subject_Name
                FROM " . TBL_SCHEDULES . " s
                JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON s.Assignment_ID = ta.Assignment_ID
                JOIN " . TBL_CLASSES . " c ON ta.Class_ID = c.Class_ID
                JOIN " . TBL_SUBJECTS . " sub ON ta.Subject_ID = sub.Subject_ID
                WHERE ta.Teacher_ID = ?";
        $params = [$teacher_id];
        
        if ($term_id) {
            $sql .= " AND s.Term_ID = ?";
            $params[] = $term_id;
        }
        
        $sql .= " ORDER BY s.Day_of_Week, s.Lesson_Number";
        return dbAll($sql, $params);
    }
}

/**
 * [8.17] checkScheduleConflict - التحقق من تعارض الحصص
 */
if (!function_exists('checkScheduleConflict')) {
    function checkScheduleConflict($assignment_id, $day_of_week, $lesson_number, $exclude_id = 0) {
        $sql = "SELECT Schedule_ID FROM " . TBL_SCHEDULES . " 
                WHERE Assignment_ID = ? AND Day_of_Week = ? AND Lesson_Number = ?";
        $params = [$assignment_id, $day_of_week, $lesson_number];
        
        if ($exclude_id) {
            $sql .= " AND Schedule_ID != ?";
            $params[] = $exclude_id;
        }
        
        return dbVal($sql, $params) ? true : false;
    }
}

/**
 * [8.18] getScheduleStats - إحصائيات الجدول
 */
if (!function_exists('getScheduleStats')) {
    function getScheduleStats() {
        return [
            'total' => dbVal("SELECT COUNT(*) FROM " . TBL_SCHEDULES),
            'official' => dbVal("SELECT COUNT(*) FROM " . TBL_SCHEDULES . " WHERE Is_Official = 1"),
            'with_times' => dbVal("SELECT COUNT(*) FROM " . TBL_SCHEDULES . " WHERE Start_Time IS NOT NULL"),
            'by_day' => [
                'Sunday' => dbVal("SELECT COUNT(*) FROM " . TBL_SCHEDULES . " WHERE Day_of_Week = 'Sunday'"),
                'Monday' => dbVal("SELECT COUNT(*) FROM " . TBL_SCHEDULES . " WHERE Day_of_Week = 'Monday'"),
                'Tuesday' => dbVal("SELECT COUNT(*) FROM " . TBL_SCHEDULES . " WHERE Day_of_Week = 'Tuesday'"),
                'Wednesday' => dbVal("SELECT COUNT(*) FROM " . TBL_SCHEDULES . " WHERE Day_of_Week = 'Wednesday'"),
                'Thursday' => dbVal("SELECT COUNT(*) FROM " . TBL_SCHEDULES . " WHERE Day_of_Week = 'Thursday'")
            ]
        ];
    }
}

/**
 * [8.19] bulkUpdateScheduleTimes - تحديث أوقات جميع الحصص
 */
if (!function_exists('bulkUpdateScheduleTimes')) {
    function bulkUpdateScheduleTimes() {
        $schedules = dbAll("SELECT s.Schedule_ID, s.Lesson_Number, ta.Class_ID 
                            FROM " . TBL_SCHEDULES . " s
                            JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON s.Assignment_ID = ta.Assignment_ID");
        
        if (!is_array($schedules)) return 0;
        
        $updated = 0;
        foreach ($schedules as $s) {
            if (!isset($s['Class_ID'])) continue;
            $class = classById($s['Class_ID']);
            $level_id = ($class && isset($class['Level_ID'])) ? $class['Level_ID'] : 3;
            
            if (function_exists('calculateLessonStartTime') && function_exists('calculateLessonEndTime')) {
                $start_time = calculateLessonStartTime($s['Lesson_Number'], $level_id);
                $end_time = calculateLessonEndTime($s['Lesson_Number'], $level_id);
                
                dbUpd("UPDATE " . TBL_SCHEDULES . " SET Start_Time = ?, End_Time = ? WHERE Schedule_ID = ?",
                        [$start_time, $end_time, $s['Schedule_ID']]);
                $updated++;
            }
        }
        
        return $updated;
    }
}

// =============================================================================
// 9. حصص الانتظار
// =============================================================================

/**
 * [9.1] allSubstitutions - جلب جميع حصص الانتظار
 */
if (!function_exists('allSubstitutions')) {
    function allSubstitutions($date=null, $status=null) {
        $date = $date ?? date('Y-m-d');
        $sql = "SELECT s.*, os.Lesson_Number, c.Class_Name, sub.Subject_Name, ot.Full_Name as orig, st.Full_Name as subb
                FROM " . TBL_SUBSTITUTION_LOG . " s
                JOIN " . TBL_SCHEDULES . " os ON s.Original_Schedule_ID=os.Schedule_ID
                JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON os.Assignment_ID=ta.Assignment_ID
                JOIN " . TBL_CLASSES . " c ON ta.Class_ID=c.Class_ID
                JOIN " . TBL_SUBJECTS . " sub ON ta.Subject_ID=sub.Subject_ID
                JOIN " . TBL_USERS . " ot ON ta.Teacher_ID=ot.User_ID
                JOIN " . TBL_USERS . " st ON s.Sub_Teacher_ID=st.User_ID
                WHERE s.Sub_Date=?";
        $p = [$date];
        if ($status) { $sql .= " AND s.Status=?"; $p[] = $status; }
        return dbAll($sql, $p);
    }
}

/**
 * [9.2] addSubstitution - إضافة حصة انتظار
 */
if (!function_exists('addSubstitution')) {
    function addSubstitution($d) {
        return dbIns("INSERT INTO " . TBL_SUBSTITUTION_LOG . " (Original_Schedule_ID,Sub_Teacher_ID,Sub_Date,Assigned_By,Status,Is_Attendance_Taken,Notes) VALUES (?,?,?,?,?,?,?)", [
            $d['osid'], $d['stid'], $d['date'], $d['by'], $d['status']??'pending', $d['taken']??0, $d['notes']??null
        ]);
    }
}

/**
 * [9.3] deleteSubstitution - حذف حصة انتظار
 */
if (!function_exists('deleteSubstitution')) {
    function deleteSubstitution($id) { 
        return dbDel("DELETE FROM " . TBL_SUBSTITUTION_LOG . " WHERE Sub_ID=?", [$id]); 
    }
}

/**
 * [9.4] updateSubstitution - تحديث حصة انتظار
 */
if (!function_exists('updateSubstitution')) {
    function updateSubstitution($id, $d) {
        $sets = []; $p = [];
        foreach ($d as $f=>$v) { 
            $sets[]="$f=?"; 
            $p[]=$v; 
        }
        $p[] = $id;
        return dbUpd("UPDATE " . TBL_SUBSTITUTION_LOG . " SET " . implode(',', $sets) . " WHERE Sub_ID=?", $p);
    }
}

// =============================================================================
// 10. الإحالات
// =============================================================================

/**
 * [10.1] createReferral - إنشاء إحالة جديدة
 */
if (!function_exists('createReferral')) {
    function createReferral($sid, $tid, $role, $code, $logid=null, $notes='') {
        $id = dbIns("INSERT INTO " . TBL_REFERRALS . " (Student_ID,From_Teacher,To_Role,Reason_Code,Attendance_Log_ID,Teacher_Notes,Status,Created_At) VALUES (?,?,?,?,?,?,'new',NOW())",
                    [$sid, $tid, $role, $code, $logid, $notes]);
        if ($id) {
            $targets = usersByRole($role);
            if (!empty($targets) && isset($targets[0]['User_ID'])) {
                $stu = studentById($sid);
                smartAlert('warning', 'إحالة جديدة', "إحالة للطالب " . ($stu['Student_Name'] ?? '') . " بسبب " . statusName($code), $targets[0]['User_ID'], ['rid'=>$id, 'sid'=>$sid]);
            }
        }
        return $id;
    }
}

/**
 * [10.2] allReferrals - جلب الإحالات
 */
if (!function_exists('allReferrals')) {
    function allReferrals($role=null, $status=null, $sid=null) {
        $sql = "SELECT r.*, s.Student_Name, c.Class_Name, u.Full_Name as tname
                FROM " . TBL_REFERRALS . " r
                JOIN " . TBL_STUDENTS . " s ON r.Student_ID=s.Student_ID
                JOIN " . TBL_CLASSES . " c ON s.Class_ID=c.Class_ID
                JOIN " . TBL_USERS . " u ON r.From_Teacher=u.User_ID
                WHERE 1=1";
        $p = [];
        if ($role) { $sql .= " AND r.To_Role=?"; $p[] = $role; }
        if ($status) { $sql .= " AND r.Status=?"; $p[] = $status; }
        if ($sid) { $sql .= " AND r.Student_ID=?"; $p[] = $sid; }
        return dbAll($sql . " ORDER BY r.Created_At DESC", $p);
    }
}

/**
 * [10.3] updateReferral - تحديث حالة إحالة
 */
if (!function_exists('updateReferral')) {
    function updateReferral($id, $status, $notes='') {
        return dbUpd("UPDATE " . TBL_REFERRALS . " SET Status=?, Admin_Notes=?, Updated_At=NOW() WHERE Referral_ID=?", [$status, $notes, $id]);
    }
}

/**
 * [10.4] countNewReferrals - عدد الإحالات الجديدة
 */
if (!function_exists('countNewReferrals')) {
    function countNewReferrals($role=null) {
        $sql = "SELECT COUNT(*) FROM " . TBL_REFERRALS . " WHERE Status='new'";
        $p = [];
        if ($role) { $sql .= " AND To_Role=?"; $p[] = $role; }
        return dbVal($sql, $p);
    }
}

// =============================================================================
// 11. الشواهد
// =============================================================================

/**
 * [11.1] uploadEvidence - رفع شاهد جديد
 */
if (!function_exists('uploadEvidence')) {
    function uploadEvidence($type, $rid, $file, $uid, $desc='', $priv=false) {
        $dir = EVIDENCE_PATH;
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        
        if (!isset($file['name']) || !isset($file['tmp_name']) || !isset($file['size'])) {
            return ['success'=>false, 'msg'=>'بيانات الملف غير صحيحة'];
        }
        
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $name = uniqid() . '_' . time() . '.' . $ext;
        $allowed = explode(',', ALLOWED_EXTENSIONS);
        if (!in_array($ext, $allowed)) return ['success'=>false, 'msg'=>'نوع الملف غير مسموح'];
        if ($file['size'] > MAX_FILE_SIZE) return ['success'=>false, 'msg'=>'الملف كبير جداً'];
        
        if (move_uploaded_file($file['tmp_name'], $dir . $name)) {
            $path = 'uploads/evidence/' . $name;
            $id = dbIns("INSERT INTO " . TBL_EVIDENCE . " (Related_To_Type,Related_To_ID,Evidence_Type,File_Name,File_Path,File_Size,Uploaded_By,Description,Is_Private,Uploaded_At) 
                         VALUES (?,?,?,?,?,?,?,?,?,NOW())", [$type, $rid, $ext, $name, $path, $file['size'], $uid, $desc, $priv?1:0]);
            return $id ? ['success'=>true, 'eid'=>$id, 'path'=>$path] : ['success'=>false, 'msg'=>'فشل الحفظ'];
        }
        return ['success'=>false, 'msg'=>'فشل الرفع'];
    }
}

/**
 * [11.2] getEvidence - جلب شواهد مرتبطة بسجل
 */
if (!function_exists('getEvidence')) {
    function getEvidence($type, $rid) {
        return dbAll("SELECT e.*, u.Full_Name as uname FROM " . TBL_EVIDENCE . " e LEFT JOIN " . TBL_USERS . " u ON e.Uploaded_By=u.User_ID WHERE e.Related_To_Type=? AND e.Related_To_ID=? ORDER BY e.Uploaded_At DESC", [$type, $rid]);
    }
}

/**
 * [11.3] deleteEvidence - حذف شاهد
 */
if (!function_exists('deleteEvidence')) {
    function deleteEvidence($id) {
        $file = dbVal("SELECT File_Path FROM " . TBL_EVIDENCE . " WHERE Evidence_ID=?", [$id]);
        if ($file) { 
            $full = dirname(__DIR__) . '/' . $file; 
            if (file_exists($full)) unlink($full); 
        }
        return dbDel("DELETE FROM " . TBL_EVIDENCE . " WHERE Evidence_ID=?", [$id]);
    }
}

// =============================================================================
// 12. المواسم والفترات
// =============================================================================

/**
 * [12.1] allSeasons - جميع المواسم
 */
if (!function_exists('allSeasons')) {
    function allSeasons() { 
        return dbAll("SELECT * FROM " . TBL_SEASONS . " ORDER BY Start_Date"); 
    }
}

/**
 * [12.2] getCurrentSeason - الموسم الحالي
 */
if (!function_exists('getCurrentSeason')) {
    function getCurrentSeason() {
        $today = date('Y-m-d');
        $seasons = allSeasons();
        if (is_array($seasons)) {
            foreach ($seasons as $season) {
                if (isset($season['Start_Date']) && isset($season['End_Date']) && 
                    $today >= $season['Start_Date'] && $today <= $season['End_Date']) {
                    return $season;
                }
            }
        }
        return (isset($seasons[0]) && is_array($seasons[0])) ? $seasons[0] : null;
    }
}

/**
 * [12.3] currentSeasonName - اسم الموسم الحالي
 */
if (!function_exists('currentSeasonName')) {
    function currentSeasonName() {
        $s = getCurrentSeason();
        $names = ['winter' => 'الشتوي', 'summer' => 'الصيفي', 'ramadan' => 'رمضان'];
        return ($s && isset($s['Season_Name'])) ? ($names[$s['Season_Name']] ?? $s['Season_Name']) : 'غير محدد';
    }
}

/**
 * [12.4] allTerms - جميع الفصول الدراسية
 */
if (!function_exists('allTerms')) {
    function allTerms() { 
        return dbAll("SELECT * FROM " . TBL_TERMS . " ORDER BY Start_Date"); 
    }
}

/**
 * [12.5] getCurrentTerm - الفصل الدراسي الحالي
 */
if (!function_exists('getCurrentTerm')) {
    function getCurrentTerm() {
        $today = date('Y-m-d');
        $terms = allTerms();
        if (is_array($terms)) {
            foreach ($terms as $term) {
                if (isset($term['Start_Date']) && isset($term['End_Date']) && 
                    $today >= $term['Start_Date'] && $today <= $term['End_Date']) {
                    return $term;
                }
            }
        }
        return (isset($terms[0]) && is_array($terms[0])) ? $terms[0] : null;
    }
}

/**
 * [12.6] getDurationSettings - إعدادات المدة لموسم ومرحلة محددة
 */
if (!function_exists('getDurationSettings')) {
    function getDurationSettings($season_id, $level_id) {
        return dbRow("SELECT * FROM " . TBL_DURATION_SETTINGS . " 
                      WHERE Season_ID = ? AND Level_ID = ?", [$season_id, $level_id]);
    }
}

/**
 * [12.7] getDurationSettingsForCurrent - إعدادات المدة للموسم الحالي
 */
if (!function_exists('getDurationSettingsForCurrent')) {
    function getDurationSettingsForCurrent($level_id) {
        $season = getCurrentSeason();
        if (!$season || !isset($season['Season_ID'])) return null;
        return getDurationSettings($season['Season_ID'], $level_id);
    }
}

// =============================================================================
// 13. الخطة الدراسية
// =============================================================================

/**
 * [13.1] calendarDays - جلب أيام الخطة الدراسية
 */
if (!function_exists('calendarDays')) {
    function calendarDays($start=null, $end=null, $term=null) {
        $sql = "SELECT ac.*, t.Term_Name FROM " . TBL_ACADEMIC_CALENDAR . " ac LEFT JOIN " . TBL_TERMS . " t ON ac.Term_ID=t.Term_ID WHERE 1=1";
        $p = [];
        if ($start && $end) { $sql .= " AND ac.Date BETWEEN ? AND ?"; $p[] = $start; $p[] = $end; }
        if ($term) { $sql .= " AND ac.Term_ID=?"; $p[] = $term; }
        return dbAll($sql . " ORDER BY ac.Date", $p);
    }
}

/**
 * [13.2] isAttendanceReq - هل يتطلب اليوم تسجيل حضور؟
 */
if (!function_exists('isAttendanceReq')) {
    function isAttendanceReq($date) {
        return dbVal("SELECT Is_Attendance_Required FROM " . TBL_ACADEMIC_CALENDAR . " WHERE Date=?", [$date]) ?? 1;
    }
}

/**
 * [13.3] generateCalendar - إنشاء خطة دراسية تلقائية
 */
if (!function_exists('generateCalendar')) {
    function generateCalendar($tid, $start, $end) {
        dbDel("DELETE FROM " . TBL_ACADEMIC_CALENDAR . " WHERE Date BETWEEN ? AND ? AND Term_ID=?", [$start, $end, $tid]);
        $count = 0; $week = 1; $days = 0;
        $cur = $start;
        while ($cur <= $end) {
            $day = date('l', strtotime($cur));
            $type = ($day=='Friday' || $day=='Saturday') ? 'holiday' : 'school';
            dbIns("INSERT INTO " . TBL_ACADEMIC_CALENDAR . " (Date,Week_Number,Term_ID,Day_Type,Is_Attendance_Required) VALUES (?,?,?,?,?)", 
                  [$cur, $week, $tid, $type, $type=='school'?1:0]);
            $count++; $days++;
            if ($days % 7 == 0) $week++;
            $cur = date('Y-m-d', strtotime($cur . ' +1 day'));
        }
        return $count;
    }
}

// =============================================================================
// 14. التنبيهات الذكية وسجل النشاطات
// =============================================================================

/**
 * [14.1] smartAlert - إنشاء تنبيه ذكي
 */
if (!function_exists('smartAlert')) {
    function smartAlert($type, $title, $msg, $uid, $data=null) {
        return dbIns("INSERT INTO " . TBL_SMART_ALERTS . " (Alert_Type,Alert_Title,Alert_Message,Target_User_ID,Related_Data,Generated_At) VALUES (?,?,?,?,?,NOW())",
                     [$type, $title, $msg, $uid, $data ? json_encode($data) : null]);
    }
}

/**
 * [14.2] userAlerts - تنبيهات مستخدم
 */
if (!function_exists('userAlerts')) {
    function userAlerts($uid, $unread=false) {
        $sql = "SELECT * FROM " . TBL_SMART_ALERTS . " WHERE Target_User_ID=?";
        $p = [$uid];
        if ($unread) $sql .= " AND Is_Read=0";
        return dbAll($sql . " ORDER BY Generated_At DESC LIMIT 20", $p);
    }
}

/**
 * [14.3] markAlert - تحديد تنبيه كمقروء
 */
if (!function_exists('markAlert')) {
    function markAlert($id) { 
        return dbUpd("UPDATE " . TBL_SMART_ALERTS . " SET Is_Read=1 WHERE Alert_ID=?", [$id]); 
    }
}

/**
 * [14.4] markAllAlerts - تحديد كل التنبيهات كمقروءة
 */
if (!function_exists('markAllAlerts')) {
    function markAllAlerts($uid) { 
        return dbUpd("UPDATE " . TBL_SMART_ALERTS . " SET Is_Read=1 WHERE Target_User_ID=? AND Is_Read=0", [$uid]); 
    }
}

/**
 * [14.5] logAct - تسجيل نشاط
 */
if (!function_exists('logAct')) {
    function logAct($action, $details='') {
        if (!isset($_SESSION['user_id'])) return false;
        return dbIns("INSERT INTO " . TBL_ACTIVITY_LOG . " (User_ID,Action,Details,IP_Address,User_Agent,Created_At) VALUES (?,?,?,?,?,NOW())",
                     [$_SESSION['user_id'], $action, $details, $_SERVER['REMOTE_ADDR']??'', $_SERVER['HTTP_USER_AGENT']??'']);
    }
}

/**
 * [14.6] recentActivities - آخر الأنشطة
 */
if (!function_exists('recentActivities')) {
    function recentActivities($limit=20) {
        return dbAll("SELECT al.*, u.Full_Name as uname FROM " . TBL_ACTIVITY_LOG . " al JOIN " . TBL_USERS . " u ON al.User_ID=u.User_ID ORDER BY al.Created_At DESC LIMIT ?", [$limit]);
    }
}

/**
 * [14.7] timeAgo - الوقت المنقضي
 */
if (!function_exists('timeAgo')) {
    function timeAgo($datetime) {
        if (empty($datetime)) return '-';
        $time = strtotime($datetime);
        $now = time();
        $diff = $now - $time;
        
        if ($diff < 60) return 'منذ لحظات';
        if ($diff < 3600) return 'منذ ' . floor($diff/60) . ' دقيقة';
        if ($diff < 86400) return 'منذ ' . floor($diff/3600) . ' ساعة';
        if ($diff < 2592000) return 'منذ ' . floor($diff/86400) . ' يوم';
        return date('Y-m-d', $time);
    }
}

// =============================================================================
// 15. الإحصائيات
// =============================================================================

/**
 * [15.1] adminStats - إحصائيات المدير
 */
if (!function_exists('adminStats')) {
    function adminStats() {
        $today = date('Y-m-d');
        return [
            'students' => dbVal("SELECT COUNT(*) FROM " . TBL_STUDENTS . " WHERE is_active=1"),
            'teachers' => dbVal("SELECT COUNT(*) FROM " . TBL_USERS . " WHERE Primary_Role='teacher'"),
            'staff'    => dbVal("SELECT COUNT(*) FROM " . TBL_USERS . " WHERE Primary_Role!='parent'"),
            'classes'  => dbVal("SELECT COUNT(*) FROM " . TBL_CLASSES . " WHERE is_active=1"),
            'attendance' => dbVal("SELECT COUNT(DISTINCT Schedule_ID) FROM " . TBL_ATTENDANCE_LOG . " WHERE Date=?", [$today]),
            'pending' => count(pendingLessons($today)),
            'referrals' => countNewReferrals()
        ];
    }
}

/**
 * [15.2] todayStatus - توزيع حالات اليوم
 */
if (!function_exists('todayStatus')) {
    function todayStatus($date=null) {
        $date = $date ?? date('Y-m-d');
        $rows = dbAll("SELECT Status_Code, COUNT(*) as c FROM " . TBL_ATTENDANCE_LOG . " WHERE Date=? GROUP BY Status_Code", [$date]);
        $dist = [];
        if (is_array($rows)) {
            foreach ($rows as $r) {
                if (isset($r['Status_Code']) && isset($r['c'])) {
                    $dist[$r['Status_Code']] = $r['c'];
                }
            }
        }
        return $dist;
    }
}

/**
 * [15.3] topStudents - أفضل الطلاب
 */
if (!function_exists('topStudents')) {
    function topStudents($limit=10, $start=null, $end=null) {
        $start = $start ?? date('Y-m-d', strtotime('-30 days'));
        $end = $end ?? date('Y-m-d');
        return dbAll("SELECT s.Student_ID, s.Student_Name, c.Class_Name,
                      AVG(as2.Default_Weight) as avg, COUNT(*) as days,
                      SUM(CASE WHEN al.Status_Code='ج' THEN 1 ELSE 0 END) as pos
                      FROM " . TBL_ATTENDANCE_LOG . " al
                      JOIN " . TBL_STUDENTS . " s ON al.Student_ID=s.Student_ID
                      JOIN " . TBL_CLASSES . " c ON s.Class_ID=c.Class_ID
                      JOIN " . TBL_ATTENDANCE_SETTINGS . " as2 ON al.Status_Code=as2.Status_Code
                      WHERE al.Date BETWEEN ? AND ? AND al.Is_Excluded=0
                      GROUP BY s.Student_ID ORDER BY avg DESC LIMIT ?", [$start, $end, $limit]);
    }
}

/**
 * [15.4] subjectStats - إحصائيات مادة
 */
if (!function_exists('subjectStats')) {
    function subjectStats($sid, $start=null, $end=null) {
        $start = $start ?? date('Y-m-d', strtotime('-30 days'));
        $end = $end ?? date('Y-m-d');
        return dbRow("SELECT COUNT(*) as total, AVG(as2.Default_Weight) as avg,
                      SUM(CASE WHEN al.Status_Code='ج' THEN 1 ELSE 0 END) as pos,
                      SUM(CASE WHEN al.Status_Code IN ('ش','هـ') THEN 1 ELSE 0 END) as neg
                      FROM " . TBL_ATTENDANCE_LOG . " al
                      JOIN " . TBL_SCHEDULES . " s ON al.Schedule_ID=s.Schedule_ID
                      JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON s.Assignment_ID=ta.Assignment_ID
                      JOIN " . TBL_ATTENDANCE_SETTINGS . " as2 ON al.Status_Code=as2.Status_Code
                      WHERE ta.Subject_ID=? AND al.Date BETWEEN ? AND ?", [$sid, $start, $end]);
    }
}

// =============================================================================
// 16. الحالات والرموز
// =============================================================================

/**
 * [16.1] statusInfo - معلومات الحالة
 */
if (!function_exists('statusInfo')) {
    function statusInfo($code) {
        $d = [
            'ج'=>['name'=>'إيجابي','icon'=>'🌟','color'=>'badge-positive'],
            'ح'=>['name'=>'حاضر','icon'=>'🟢','color'=>'badge-present'],
            'م'=>['name'=>'مستأذن','icon'=>'🔵','color'=>'badge-excused'],
            'ذ'=>['name'=>'غائب بعذر','icon'=>'🔵','color'=>'badge-excused'],
            'ت'=>['name'=>'متأخر','icon'=>'🟡','color'=>'badge-late'],
            'ن'=>['name'=>'نائم','icon'=>'💤','color'=>'badge-sleep'],
            'ش'=>['name'=>'مشاغب','icon'=>'⚠️','color'=>'badge-misbehave'],
            'غ'=>['name'=>'غائب','icon'=>'🔴','color'=>'badge-absent'],
            'هـ'=>['name'=>'هارب','icon'=>'🏃','color'=>'badge-escape']
        ];
        return $d[$code] ?? ['name'=>'غير معروف','icon'=>'⚪','color'=>'badge-default'];
    }
}

/**
 * [16.2] statusName - اسم الحالة
 */
if (!function_exists('statusName')) {
    function statusName($c) { 
        $info = statusInfo($c);
        return $info['name'] ?? $c; 
    }
}

/**
 * [16.3] statusIcon - أيقونة الحالة
 */
if (!function_exists('statusIcon')) {
    function statusIcon($c) { 
        $info = statusInfo($c);
        return $info['icon'] ?? '⚪'; 
    }
}

/**
 * [16.4] statusColor - لون الحالة
 */
if (!function_exists('statusColor')) {
    function statusColor($c) { 
        $info = statusInfo($c);
        return $info['color'] ?? 'badge-default'; 
    }
}

// =============================================================================
// 17. التنسيق
// =============================================================================

/**
 * [17.1] fDate - تنسيق التاريخ
 */
if (!function_exists('fDate')) {
    function fDate($d, $f='Y-m-d') { 
        return $d ? date($f, strtotime($d)) : '-'; 
    }
}

/**
 * [17.2] fTime - تنسيق الوقت
 */
if (!function_exists('fTime')) {
    function fTime($t, $f='H:i') { 
        return $t ? date($f, strtotime($t)) : '-'; 
    }
}

/**
 * [17.3] fDateAr - تاريخ بالعربية
 */
if (!function_exists('fDateAr')) {
    function fDateAr($d) {
        if (!$d) return '-';
        $months = ['01'=>'يناير','02'=>'فبراير','03'=>'مارس','04'=>'أبريل','05'=>'مايو','06'=>'يونيو',
                   '07'=>'يوليو','08'=>'أغسطس','09'=>'سبتمبر','10'=>'أكتوبر','11'=>'نوفمبر','12'=>'ديسمبر'];
        $month_num = date('m', strtotime($d));
        return date('d', strtotime($d)) . ' ' . ($months[$month_num] ?? $month_num) . ' ' . date('Y', strtotime($d));
    }
}

/**
 * [17.4] trunc - اقتطاع نص
 */
if (!function_exists('trunc')) {
    function trunc($t, $len=100, $suf='...') { 
        return mb_strlen($t) <= $len ? $t : mb_substr($t, 0, $len) . $suf; 
    }
}

// =============================================================================
// 18. CSV
// =============================================================================

/**
 * [18.1] exportCSV - تصدير إلى CSV
 */
if (!function_exists('exportCSV')) {
    function exportCSV($data, $headers, $file) {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=' . $file);
        $out = fopen('php://output', 'w');
        fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
        fputcsv($out, $headers);
        foreach ($data as $row) fputcsv($out, $row);
        fclose($out); 
        exit;
    }
}

/**
 * [18.2] exportStudentsCSV - تصدير الطلاب إلى CSV
 */
if (!function_exists('exportStudentsCSV')) {
    function exportStudentsCSV($students, $file='students.csv') {
        $headers = ['Student_ID','Student_Name','madrasati_name','Email','Student_Email','Mobile','Guardian_Name','Guardian_Mobile','Class_ID','is_active'];
        $data = [];
        if (is_array($students)) {
            foreach ($students as $s) {
                $data[] = [
                    $s['Student_ID'] ?? '', 
                    $s['Student_Name'] ?? '', 
                    $s['madrasati_name'] ?? '', 
                    $s['Email'] ?? '', 
                    $s['Student_Email'] ?? '',
                    $s['Mobile'] ?? '', 
                    $s['Guardian_Name'] ?? '', 
                    $s['Guardian_Mobile'] ?? '', 
                    $s['Class_ID'] ?? '', 
                    $s['is_active'] ?? 1
                ];
            }
        }
        exportCSV($data, $headers, $file);
    }
}

/**
 * [18.3] studentsTemplate - نموذج CSV للطلاب
 */
if (!function_exists('studentsTemplate')) {
    function studentsTemplate() {
        $headers = ['Student_ID','Student_Name','madrasati_name','Email','Student_Email','Mobile','Guardian_Name','Guardian_Mobile','Class_ID','is_active'];
        $samples = [
            ['123456789','محمد أحمد','محمد','p@email.com','s@school.com','0555555555','أحمد علي','0555555555','1a','1'],
            ['987654321','أحمد سالم','أحمد','p2@email.com','s2@school.com','0555555556','محمد سالم','0555555556','1b','1'],
        ];
        exportCSV($samples, $headers, 'students_template.csv');
    }
}

/**
 * [18.4] importStudents - استيراد طلاب من CSV
 */
if (!function_exists('importStudents')) {
    function importStudents($path) {
        if (!file_exists($path)) {
            return ['imported'=>0, 'updated'=>0, 'failed'=>1, 'errors'=>['الملف غير موجود']];
        }
        
        $h = fopen($path, 'r');
        if (!$h) {
            return ['imported'=>0, 'updated'=>0, 'failed'=>1, 'errors'=>['لا يمكن فتح الملف']];
        }
        
        fgetcsv($h);
        $res = ['imported'=>0, 'updated'=>0, 'failed'=>0, 'errors'=>[]];
        $row = 1;
        
        while (($d = fgetcsv($h)) !== FALSE) {
            $row++;
            try {
                $d = array_map('trim', $d);
                
                $id = clean($d[0] ?? '');
                $name = clean($d[1] ?? '');
                $gname = clean($d[6] ?? '');
                
                if (!$id || !$name) { 
                    $res['failed']++; 
                    $res['errors'][] = "سطر $row: معرف أو اسم فارغ"; 
                    continue; 
                }
                
                $cid = !empty($d[8]) ? ensureClass($d[8]) : null;
                $active = isset($d[9]) && in_array(strtolower(trim($d[9])), ['1', 'نشط', 'true', 'yes', 'نعم']) ? 1 : 0;
                
                $exists = dbVal("SELECT Student_ID FROM " . TBL_STUDENTS . " WHERE Student_ID=?", [$id]);
                
                if ($exists) {
                    $ok = dbUpd("UPDATE " . TBL_STUDENTS . " SET 
                                Student_Name=?, madrasati_name=?, Email=?, Student_Email=?, 
                                Mobile=?, Guardian_Name=?, Guardian_Mobile=?, Class_ID=?, is_active=? 
                                WHERE Student_ID=?", 
                                [$name, $d[2]??'', $d[3]??'', $d[4]??'', $d[5]??'', $gname, $d[7]??'', $cid, $active, $id]);
                    if ($ok) $res['updated']++; 
                    else { 
                        $res['failed']++; 
                        $res['errors'][] = "سطر $row: فشل التحديث"; 
                    }
                } else {
                    $ok = dbIns("INSERT INTO " . TBL_STUDENTS . " 
                                (Student_ID,Student_Name,madrasati_name,Email,Student_Email,Mobile,
                                 Guardian_Name,Guardian_Mobile,Class_ID,is_active,Created_At) 
                                VALUES (?,?,?,?,?,?,?,?,?,?,NOW())",
                                [$id, $name, $d[2]??'', $d[3]??'', $d[4]??'', $d[5]??'', 
                                 $gname, $d[7]??'', $cid, $active]);
                    if ($ok) $res['imported']++; 
                    else { 
                        $res['failed']++; 
                        $res['errors'][] = "سطر $row: فشل الإضافة"; 
                    }
                }
            } catch (Exception $e) { 
                $res['failed']++; 
                $res['errors'][] = "سطر $row: " . $e->getMessage(); 
            }
        }
        fclose($h);
        return $res;
    }
}

// =============================================================================
// 19. ترقيات النظام
// =============================================================================

/**
 * [19.1] upgradeClasses - ترقية جدول الفصول
 */
if (!function_exists('upgradeClasses')) {
    function upgradeClasses() {
        global $conn;
        try {
            $conn->query("CREATE TABLE IF NOT EXISTS " . TBL_CLASSES . " (
                Class_ID VARCHAR(10) PRIMARY KEY,
                Class_Name VARCHAR(20) NOT NULL,
                Grade_Level VARCHAR(20),
                Level_ID INT,
                Class_Leader_ID BIGINT,
                Room_Number VARCHAR(10),
                Capacity INT DEFAULT 30,
                is_active BOOLEAN DEFAULT TRUE,
                Created_At DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (Level_ID) REFERENCES " . TBL_GRADE_LEVELS . "(Level_ID) ON DELETE SET NULL,
                FOREIGN KEY (Class_Leader_ID) REFERENCES " . TBL_USERS . "(User_ID) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $conn->query("ALTER TABLE " . TBL_STUDENTS . " MODIFY Class_ID VARCHAR(10)");
            $conn->query("ALTER TABLE " . TBL_TEACHING_ASSIGNMENTS . " MODIFY Class_ID VARCHAR(10)");
            return true;
        } catch (Exception $e) { 
            error_log("ترقية: " . $e->getMessage()); 
            return false; 
        }
    }
}

/**
 * [19.2] createIndexes - إنشاء فهارس للأداء
 */
if (!function_exists('createIndexes')) {
    function createIndexes() {
        global $conn;
        $idx = [
            "CREATE INDEX idx_att_student ON " . TBL_ATTENDANCE_LOG . " (Student_ID)",
            "CREATE INDEX idx_att_date ON " . TBL_ATTENDANCE_LOG . " (Date)",
            "CREATE INDEX idx_ref_student ON " . TBL_REFERRALS . " (Student_ID)",
            "CREATE INDEX idx_ev_rel ON " . TBL_EVIDENCE . " (Related_To_Type, Related_To_ID)",
        ];
        foreach ($idx as $sql) { 
            try { 
                $conn->query($sql); 
            } catch (Exception $e) {} 
        }
    }
}

// =============================================================================
// 20. دوال التواصل والرسائل
// =============================================================================

/**
 * [20.1] createConversation - إنشاء محادثة جديدة
 */
if (!function_exists('createConversation')) {
    function createConversation($type, $name = null, $created_by = null) {
        if (!$created_by && isset($_SESSION['user_id'])) {
            $created_by = $_SESSION['user_id'];
        }
        
        if (!$created_by) return false;
        
        return dbIns("INSERT INTO " . TBL_CONVERSATIONS . " 
                     (Conversation_Type, Conversation_Name, Created_By, Created_At) 
                     VALUES (?, ?, ?, NOW())", 
                     [$type, $name, $created_by]);
    }
}

/**
 * [20.2] addParticipant - إضافة مشارك إلى محادثة
 */
if (!function_exists('addParticipant')) {
    function addParticipant($conversation_id, $user_id, $role = 'member') {
        return dbIns("INSERT INTO " . TBL_CONVERSATION_PARTICIPANTS . " 
                     (Conversation_ID, User_ID, Role_in_Conversation, Joined_At) 
                     VALUES (?, ?, ?, NOW())", 
                     [$conversation_id, $user_id, $role]);
    }
}

/**
 * [20.3] sendMessage - إرسال رسالة
 */
if (!function_exists('sendMessage')) {
    function sendMessage($conversation_id, $message, $sender_id = null, $reply_to = null) {
        if (!$sender_id && isset($_SESSION['user_id'])) {
            $sender_id = $_SESSION['user_id'];
        }
        
        if (!$sender_id) return false;
        
        return dbIns("INSERT INTO " . TBL_MESSAGES . " 
                     (Conversation_ID, Sender_ID, Message_Text, Reply_To_Message_ID, Sent_At) 
                     VALUES (?, ?, ?, ?, NOW())", 
                     [$conversation_id, $sender_id, $message, $reply_to]);
    }
}

/**
 * [20.4] getConversationMessages - جلب رسائل محادثة
 */
if (!function_exists('getConversationMessages')) {
    function getConversationMessages($conversation_id, $limit = 50, $offset = 0) {
        return dbAll("
            SELECT m.*, u.Full_Name as Sender_Name, u.Primary_Role as Sender_Role,
                   (SELECT COUNT(*) FROM " . TBL_READ_RECEIPTS . " rr WHERE rr.Message_ID = m.Message_ID) as read_count
            FROM " . TBL_MESSAGES . " m
            JOIN " . TBL_USERS . " u ON m.Sender_ID = u.User_ID
            WHERE m.Conversation_ID = ? AND m.Is_Deleted = 0
            ORDER BY m.Sent_At DESC
            LIMIT ? OFFSET ?
        ", [$conversation_id, $limit, $offset]);
    }
}

/**
 * [20.5] markAsRead - تحديد رسالة كمقروءة
 */
if (!function_exists('markAsRead')) {
    function markAsRead($message_id, $user_id = null) {
        if (!$user_id && isset($_SESSION['user_id'])) {
            $user_id = $_SESSION['user_id'];
        }
        
        if (!$user_id) return false;
        
        $exists = dbVal("SELECT Receipt_ID FROM " . TBL_READ_RECEIPTS . " 
                        WHERE Message_ID = ? AND User_ID = ?", [$message_id, $user_id]);
        
        if (!$exists) {
            return dbIns("INSERT INTO " . TBL_READ_RECEIPTS . " (Message_ID, User_ID, Read_At) VALUES (?, ?, NOW())", 
                        [$message_id, $user_id]);
        }
        
        return true;
    }
}

/**
 * [20.6] getUserConversations - جلب محادثات المستخدم
 */
if (!function_exists('getUserConversations')) {
    function getUserConversations($user_id = null) {
        if (!$user_id && isset($_SESSION['user_id'])) {
            $user_id = $_SESSION['user_id'];
        }
        
        if (!$user_id) return [];
        
        return dbAll("
            SELECT c.*, 
                   (SELECT m.Message_Text FROM " . TBL_MESSAGES . " m 
                    WHERE m.Conversation_ID = c.Conversation_ID 
                    ORDER BY m.Sent_At DESC LIMIT 1) as Last_Message,
                   (SELECT m.Sent_At FROM " . TBL_MESSAGES . " m 
                    WHERE m.Conversation_ID = c.Conversation_ID 
                    ORDER BY m.Sent_At DESC LIMIT 1) as Last_Message_Time,
                   (SELECT COUNT(*) FROM " . TBL_MESSAGES . " m 
                    LEFT JOIN " . TBL_READ_RECEIPTS . " rr ON m.Message_ID = rr.Message_ID AND rr.User_ID = ?
                    WHERE m.Conversation_ID = c.Conversation_ID AND rr.Receipt_ID IS NULL) as Unread_Count
            FROM " . TBL_CONVERSATIONS . " c
            JOIN " . TBL_CONVERSATION_PARTICIPANTS . " cp ON c.Conversation_ID = cp.Conversation_ID
            WHERE cp.User_ID = ?
            ORDER BY Last_Message_Time DESC
        ", [$user_id, $user_id]);
    }
}

// =============================================================================
// 21. دوال أنماط السلوك والتنبيهات الذكية المتقدمة
// =============================================================================

/**
 * [21.1] detectBehaviorPatterns - كشف أنماط السلوك للطالب
 */
if (!function_exists('detectBehaviorPatterns')) {
    function detectBehaviorPatterns($student_id, $period = 'month') {
        $patterns = [];
        
        switch ($period) {
            case 'day':
                $start_date = date('Y-m-d');
                break;
            case 'week':
                $start_date = date('Y-m-d', strtotime('-7 days'));
                break;
            case 'month':
                $start_date = date('Y-m-d', strtotime('-30 days'));
                break;
            default:
                $start_date = date('Y-m-d', strtotime('-30 days'));
        }
        
        $attendance = dbAll("
            SELECT al.*, s.Lesson_Number, sub.Subject_Name, u.Full_Name as Teacher_Name
            FROM " . TBL_ATTENDANCE_LOG . " al
            JOIN " . TBL_SCHEDULES . " s ON al.Schedule_ID = s.Schedule_ID
            JOIN " . TBL_TEACHING_ASSIGNMENTS . " ta ON s.Assignment_ID = ta.Assignment_ID
            JOIN " . TBL_SUBJECTS . " sub ON ta.Subject_ID = sub.Subject_ID
            JOIN " . TBL_USERS . " u ON al.Teacher_ID = u.User_ID
            WHERE al.Student_ID = ? AND al.Date >= ?
            ORDER BY al.Date, s.Lesson_Number
        ", [$student_id, $start_date]);
        
        if (empty($attendance)) return [];
        
        $misbehave_count = count(array_filter($attendance, fn($a) => $a['Status_Code'] == 'ش'));
        if ($misbehave_count >= 3) {
            $patterns[] = [
                'type' => 'repeat_misbehave',
                'level' => 'warning',
                'count' => $misbehave_count,
                'message' => "تكرر الشغب $misbehave_count مرات في الفترة الأخيرة"
            ];
        }
        
        $escape_count = count(array_filter($attendance, fn($a) => $a['Status_Code'] == 'هـ'));
        if ($escape_count >= 2) {
            $patterns[] = [
                'type' => 'repeat_escape',
                'level' => 'danger',
                'count' => $escape_count,
                'message' => "تكرر الهروب $escape_count مرات - يحتاج تدخل عاجل"
            ];
        }
        
        $absent_count = count(array_filter($attendance, fn($a) => $a['Status_Code'] == 'غ'));
        if ($absent_count >= 5) {
            $patterns[] = [
                'type' => 'high_absence',
                'level' => 'warning',
                'count' => $absent_count,
                'message' => "نسبة الغياب مرتفعة: $absent_count أيام"
            ];
        }
        
        return $patterns;
    }
}

/**
 * [21.2] generateSmartRecommendations - توليد توصيات ذكية
 */
if (!function_exists('generateSmartRecommendations')) {
    function generateSmartRecommendations($student_id) {
        $recommendations = [];
        $patterns = detectBehaviorPatterns($student_id, 'month');
        
        $student = studentById($student_id);
        if (!$student) return [];
        
        $referrals = allReferrals(null, null, $student_id);
        $active_referrals = array_filter($referrals, fn($r) => in_array($r['Status'], ['new', 'processing']));
        
        foreach ($patterns as $pattern) {
            switch ($pattern['type']) {
                case 'repeat_misbehave':
                    if (empty($active_referrals)) {
                        $recommendations[] = [
                            'title' => 'إنشاء إحالة',
                            'message' => 'يحتاج الطالب إلى تدخل بسبب تكرار الشغب',
                            'action' => 'create_referral',
                            'priority' => 'high'
                        ];
                    }
                    break;
                    
                case 'repeat_escape':
                    $recommendations[] = [
                        'title' => 'تدخل عاجل',
                        'message' => 'حالات الهروب تتكرر - يرجى التواصل مع ولي الأمر فوراً',
                        'action' => 'contact_parent',
                        'priority' => 'urgent'
                    ];
                    break;
                    
                case 'high_absence':
                    $recommendations[] = [
                        'title' => 'متابعة الغياب',
                        'message' => 'نسبة الغياب مرتفعة - قد يحتاج الطالب إلى دعم',
                        'action' => 'monitor_attendance',
                        'priority' => 'medium'
                    ];
                    break;
            }
        }
        
        return $recommendations;
    }
}

/**
 * [21.3] checkThresholds - التحقق من تجاوز الحدود
 */
if (!function_exists('checkThresholds')) {
    function checkThresholds($student_id) {
        $alerts = [];
        
        $thresholds = [
            'absence' => 5,
            'misbehave' => 3,
            'escape' => 1,
            'late' => 4
        ];
        
        $stats = studentStats($student_id);
        
        if (($stats['absent'] ?? 0) >= $thresholds['absence']) {
            $alerts[] = [
                'type' => 'threshold_exceeded',
                'threshold' => 'absence',
                'current' => $stats['absent'],
                'limit' => $thresholds['absence'],
                'message' => "تجاوز حد الغياب: {$stats['absent']} / {$thresholds['absence']}"
            ];
        }
        
        if (($stats['misbehave'] ?? 0) >= $thresholds['misbehave']) {
            $alerts[] = [
                'type' => 'threshold_exceeded',
                'threshold' => 'misbehave',
                'current' => $stats['misbehave'],
                'limit' => $thresholds['misbehave'],
                'message' => "تجاوز حد الشغب: {$stats['misbehave']} / {$thresholds['misbehave']}"
            ];
        }
        
        return $alerts;
    }
}

/**
 * [21.4] getStudentRiskLevel - تحديد مستوى الخطورة للطالب
 */
if (!function_exists('getStudentRiskLevel')) {
    function getStudentRiskLevel($student_id) {
        $patterns = detectBehaviorPatterns($student_id, 'month');
        $thresholds = checkThresholds($student_id);
        
        $risk_score = 0;
        $risk_factors = [];
        
        foreach ($patterns as $pattern) {
            switch ($pattern['level']) {
                case 'danger':
                    $risk_score += 10;
                    $risk_factors[] = $pattern['message'];
                    break;
                case 'warning':
                    $risk_score += 5;
                    $risk_factors[] = $pattern['message'];
                    break;
                case 'info':
                    $risk_score += 2;
                    break;
            }
        }
        
        $risk_score += count($thresholds) * 3;
        
        if ($risk_score >= 20) {
            $level = 'high';
            $color = 'danger';
            $description = 'خطورة عالية - يحتاج تدخل فوري';
        } elseif ($risk_score >= 10) {
            $level = 'medium';
            $color = 'warning';
            $description = 'خطورة متوسطة - يحتاج متابعة';
        } else {
            $level = 'low';
            $color = 'success';
            $description = 'خطورة منخفضة - وضع مستقر';
        }
        
        return [
            'level' => $level,
            'score' => $risk_score,
            'color' => $color,
            'description' => $description,
            'factors' => $risk_factors,
            'alerts' => $thresholds
        ];
    }
}

/**
 * [21.5] notifyGuardian - إرسال إشعار لولي الأمر
 */
if (!function_exists('notifyGuardian')) {
    function notifyGuardian($student_id, $type, $message) {
        $student = studentById($student_id);
        if (!$student || empty($student['Guardian_Mobile'])) return false;
        
        $guardian = dbRow("SELECT User_ID FROM " . TBL_USERS . " 
                          WHERE Mobile = ? AND Primary_Role = 'parent'", 
                          [$student['Guardian_Mobile']]);
        
        if ($guardian) {
            return smartAlert('warning', 'تنبيه هام', $message, $guardian['User_ID'], [
                'student_id' => $student_id,
                'student_name' => $student['Student_Name'],
                'type' => $type
            ]);
        }
        
        return false;
    }
}

// =============================================================================
// 22. دوال المسارات والروابط
// =============================================================================

/**
 * [22.1] url - توليد رابط كامل (يعمل مع جميع الصفحات)
 */
if (!function_exists('url')) {
    function url($path = '') {
        $path = ltrim($path, '/');
        
        if (strpos($path, 'http') === 0 || strpos($path, 'https') === 0) {
            return $path;
        }
        
        if (!defined('SITE_URL')) {
            $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
            $host = $_SERVER['HTTP_HOST'];
            
            $request_uri = $_SERVER['SCRIPT_NAME'];
            $path_parts = explode('/', trim($request_uri, '/'));
            
            $base_parts = [];
            $found_base = false;
            
            foreach ($path_parts as $part) {
                $base_parts[] = $part;
                if ($part == 'sch_system') {
                    $found_base = true;
                    break;
                }
            }
            
            if ($found_base) {
                $base_dir = '/' . implode('/', $base_parts);
            } else {
                $base_dir = dirname($request_uri);
            }
            
            $base_dir = rtrim($base_dir, '/');
            
            define('SITE_URL', $protocol . $host . $base_dir . '/');
        }
        
        return SITE_URL . $path;
    }
}

/**
 * [22.2] redirectTo - إعادة توجيه ذكية
 */
if (!function_exists('redirectTo')) {
    function redirectTo($path, $permanent = false) {
        if (strpos($path, 'http') !== 0 && strpos($path, '/') !== 0 && strpos($path, '../') !== 0) {
            $current_script = $_SERVER['SCRIPT_NAME'];
            $current_dir = dirname($current_script);
            
            if (basename($current_dir) !== 'sch_system' && $current_dir !== '/') {
                $path = ltrim($path, '/');
            }
        }
        
        if ($permanent) {
            header('HTTP/1.1 301 Moved Permanently');
        }
        header('Location: ' . url($path));
        exit;
    }
}

/**
 * [22.3] asset - رابط للملفات الثابتة
 */
if (!function_exists('asset')) {
    function asset($path) {
        return url('assets/' . ltrim($path, '/'));
    }
}

/**
 * [22.4] uploadUrl - رابط لملف مرفوع
 */
if (!function_exists('uploadUrl')) {
    function uploadUrl($path) {
        return url('uploads/' . ltrim($path, '/'));
    }
}

/**
 * [22.5] uploadPath - المسار الفيزيائي لملفات الرفع
 */
if (!function_exists('uploadPath')) {
    function uploadPath($path = '') {
        if (!defined('BASE_PATH')) {
            define('BASE_PATH', str_replace('\\', '/', realpath(__DIR__)) . '/');
        }
        return BASE_PATH . 'uploads/' . ltrim($path, '/');
    }
}

/**
 * [22.6] currentUrl - الحصول على الرابط الحالي
 */
if (!function_exists('currentUrl')) {
    function currentUrl() {
        $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
        $host = $_SERVER['HTTP_HOST'];
        $uri = $_SERVER['REQUEST_URI'];
        return $protocol . $host . $uri;
    }
}

/**
 * [22.7] basePath - المسار الفيزيائي الأساسي
 */
if (!function_exists('basePath')) {
    function basePath($path = '') {
        if (!defined('BASE_PATH')) {
            define('BASE_PATH', str_replace('\\', '/', realpath(__DIR__)) . '/');
        }
        return BASE_PATH . ltrim($path, '/');
    }
}

/**
 * [22.8] redirect - دالة للتوافق مع الكود القديم
 */
if (!function_exists('redirect')) {
    function redirect($u) {
        redirectTo($u);
    }
}

// =============================================================================
// 23. دوال إعدادات النظام (من قاعدة البيانات)
// =============================================================================

/**
 * [23.1] getSetting - الحصول على قيمة إعداد معين
 */
if (!function_exists('getSetting')) {
    function getSetting($key, $default = null) {
        static $settings_cache = [];
        
        if (isset($settings_cache[$key])) {
            return $settings_cache[$key];
        }
        
        global $conn;
        $table_exists = false;
        try {
            $result = $conn->query("SHOW TABLES LIKE '" . TBL_SYSTEM_SETTINGS . "'");
            $table_exists = $result && $result->num_rows > 0;
        } catch (Exception $e) {
            $table_exists = false;
        }
        
        if (!$table_exists) {
            return $default;
        }
        
        $row = dbRow("SELECT Setting_Value, Setting_Type FROM " . TBL_SYSTEM_SETTINGS . " WHERE Setting_Key = ?", [$key]);
        
        if (!$row) {
            return $default;
        }
        
        $value = $row['Setting_Value'];
        $type = $row['Setting_Type'];
        
        switch ($type) {
            case 'boolean':
                $value = (bool)$value;
                break;
            case 'number':
                $value = is_numeric($value) ? (float)$value : 0;
                break;
            case 'array':
                $value = json_decode($value, true);
                if (!is_array($value)) {
                    $value = [];
                }
                break;
            case 'json':
                $value = json_decode($value, true);
                break;
        }
        
        $settings_cache[$key] = $value;
        
        return $value;
    }
}

/**
 * [23.2] updateSetting - تحديث قيمة إعداد
 */
if (!function_exists('updateSetting')) {
    function updateSetting($key, $value) {
        global $conn;
        $result = $conn->query("SHOW TABLES LIKE '" . TBL_SYSTEM_SETTINGS . "'");
        if (!$result || $result->num_rows == 0) {
            return false;
        }
        
        $current = dbRow("SELECT Setting_Type FROM " . TBL_SYSTEM_SETTINGS . " WHERE Setting_Key = ?", [$key]);
        
        if ($current) {
            $type = $current['Setting_Type'];
            
            if ($type === 'array' || $type === 'json') {
                if (is_array($value)) {
                    $value = json_encode($value, JSON_UNESCAPED_UNICODE);
                }
            } elseif ($type === 'boolean') {
                $value = $value ? '1' : '0';
            } else {
                $value = (string)$value;
            }
            
            $result = dbUpd("UPDATE " . TBL_SYSTEM_SETTINGS . " SET Setting_Value = ?, Updated_At = NOW() WHERE Setting_Key = ?", [$value, $key]);
        } else {
            $type = 'text';
            if (is_bool($value)) {
                $type = 'boolean';
                $value = $value ? '1' : '0';
            } elseif (is_numeric($value)) {
                $type = 'number';
                $value = (string)$value;
            } elseif (is_array($value)) {
                $type = 'json';
                $value = json_encode($value, JSON_UNESCAPED_UNICODE);
            }
            
            $result = dbIns("INSERT INTO " . TBL_SYSTEM_SETTINGS . " (Setting_Key, Setting_Value, Setting_Type) VALUES (?, ?, ?)", [$key, $value, $type]);
        }
        
        if (function_exists('clearSettingsCache')) {
            clearSettingsCache();
        }
        
        return $result;
    }
}

/**
 * [23.3] getAllSettings - جلب جميع الإعدادات
 */
if (!function_exists('getAllSettings')) {
    function getAllSettings($group = null) {
        global $conn;
        $result = $conn->query("SHOW TABLES LIKE '" . TBL_SYSTEM_SETTINGS . "'");
        if (!$result || $result->num_rows == 0) {
            return [];
        }
        
        $sql = "SELECT * FROM " . TBL_SYSTEM_SETTINGS;
        $params = [];
        
        if ($group) {
            $sql .= " WHERE Setting_Group = ?";
            $params[] = $group;
        }
        
        $sql .= " ORDER BY Setting_Group, Setting_Key";
        
        $settings = dbAll($sql, $params);
        $result = [];
        
        foreach ($settings as $s) {
            $value = $s['Setting_Value'];
            
            switch ($s['Setting_Type']) {
                case 'boolean':
                    $value = (bool)$value;
                    break;
                case 'number':
                    $value = is_numeric($value) ? (float)$value : 0;
                    break;
                case 'array':
                case 'json':
                    $value = json_decode($value, true);
                    if (!is_array($value)) {
                        $value = [];
                    }
                    break;
            }
            
            $result[$s['Setting_Key']] = [
                'value' => $value,
                'type' => $s['Setting_Type'],
                'group' => $s['Setting_Group'] ?? 'general',
                'description' => $s['Description'] ?? ''
            ];
        }
        
        return $result;
    }
}

/**
 * [23.4] clearSettingsCache - مسح كاش الإعدادات
 */
if (!function_exists('clearSettingsCache')) {
    function clearSettingsCache() {
        // هذه الدالة ستستخدم مع updateSetting
    }
}

// =============================================================================
// 24. دوال أيام العمل والإجازات (من الإعدادات)
// =============================================================================

/**
 * [24.1] getWorkingDays - الحصول على أيام العمل من الإعدادات
 */
if (!function_exists('getWorkingDays')) {
    function getWorkingDays() {
        static $working_days = null;
        
        if ($working_days === null) {
            if (function_exists('getSetting')) {
                $days = getSetting('working_days', '["Sunday","Monday","Tuesday","Wednesday","Thursday"]');
                $working_days = json_decode($days, true);
            } else {
                $working_days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'];
            }
            
            if (!is_array($working_days)) {
                $working_days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'];
            }
        }
        
        return $working_days;
    }
}

/**
 * [24.2] getWeekendDays - الحصول على أيام الإجازة
 */
if (!function_exists('getWeekendDays')) {
    function getWeekendDays() {
        static $weekend_days = null;
        
        if ($weekend_days === null) {
            if (function_exists('getSetting')) {
                $days = getSetting('weekend_days', '["Friday","Saturday"]');
                $weekend_days = json_decode($days, true);
            } else {
                $weekend_days = ['Friday', 'Saturday'];
            }
            
            if (!is_array($weekend_days)) {
                $weekend_days = ['Friday', 'Saturday'];
            }
        }
        
        return $weekend_days;
    }
}

/**
 * [24.3] isSchoolDay - التحقق مما إذا كان اليوم دواماً
 */
if (!function_exists('isSchoolDay')) {
    function isSchoolDay($day) {
        $working_days = getWorkingDays();
        return in_array($day, $working_days);
    }
}

/**
 * [24.4] isWeekend - التحقق مما إذا كان اليوم إجازة
 */
if (!function_exists('isWeekend')) {
    function isWeekend($day) {
        $weekend_days = getWeekendDays();
        return in_array($day, $weekend_days);
    }
}

/**
 * [24.5] getDayNameArabic - الحصول على اسم اليوم بالعربية
 */
if (!function_exists('getDayNameArabic')) {
    function getDayNameArabic($day) {
        static $day_names = null;
        
        if ($day_names === null) {
            if (function_exists('getSetting')) {
                $names = getSetting('day_names_arabic', '{"Sunday":"الأحد","Monday":"الاثنين","Tuesday":"الثلاثاء","Wednesday":"الأربعاء","Thursday":"الخميس","Friday":"الجمعة","Saturday":"السبت"}');
                $day_names = json_decode($names, true);
            } else {
                $day_names = [
                    'Sunday' => 'الأحد',
                    'Monday' => 'الاثنين',
                    'Tuesday' => 'الثلاثاء',
                    'Wednesday' => 'الأربعاء',
                    'Thursday' => 'الخميس',
                    'Friday' => 'الجمعة',
                    'Saturday' => 'السبت'
                ];
            }
            
            if (!is_array($day_names)) {
                $day_names = [
                    'Sunday' => 'الأحد',
                    'Monday' => 'الاثنين',
                    'Tuesday' => 'الثلاثاء',
                    'Wednesday' => 'الأربعاء',
                    'Thursday' => 'الخميس',
                    'Friday' => 'الجمعة',
                    'Saturday' => 'السبت'
                ];
            }
        }
        
        return $day_names[$day] ?? $day;
    }
}

/**
 * [24.6] getWorkingDaysCount - عدد أيام العمل في الأسبوع
 */
if (!function_exists('getWorkingDaysCount')) {
    function getWorkingDaysCount() {
        return count(getWorkingDays());
    }
}

/**
 * [24.7] getCurrentDayStatus - حالة اليوم الحالي
 */
if (!function_exists('getCurrentDayStatus')) {
    function getCurrentDayStatus() {
        $today = date('l');
        $is_working = isSchoolDay($today);
        
        return [
            'day_en' => $today,
            'day_ar' => getDayNameArabic($today),
            'is_working' => $is_working,
            'is_weekend' => !$is_working,
            'date' => date('Y-m-d'),
            'date_ar' => function_exists('fDateAr') ? fDateAr(date('Y-m-d')) : date('Y-m-d')
        ];
    }
}

/**
 * [24.8] getNextWorkingDay - الحصول على أقرب يوم عمل قادم
 */
if (!function_exists('getNextWorkingDay')) {
    function getNextWorkingDay($from_date = null) {
        if (!$from_date) {
            $from_date = date('Y-m-d');
        }
        
        $working_days = getWorkingDays();
        $date = new DateTime($from_date);
        
        for ($i = 0; $i < 14; $i++) {
            $day_name = $date->format('l');
            if (in_array($day_name, $working_days)) {
                return $date->format('Y-m-d');
            }
            $date->modify('+1 day');
        }
        
        return $from_date;
    }
}

/**
 * [24.9] getPreviousWorkingDay - الحصول على آخر يوم عمل سابق
 */
if (!function_exists('getPreviousWorkingDay')) {
    function getPreviousWorkingDay($from_date = null) {
        if (!$from_date) {
            $from_date = date('Y-m-d');
        }
        
        $working_days = getWorkingDays();
        $date = new DateTime($from_date);
        
        for ($i = 0; $i < 14; $i++) {
            $day_name = $date->format('l');
            if (in_array($day_name, $working_days)) {
                return $date->format('Y-m-d');
            }
            $date->modify('-1 day');
        }
        
        return $from_date;
    }
}

/**
 * [24.10] isDateWorkingDay - التحقق من تاريخ معين هل هو يوم عمل
 */
if (!function_exists('isDateWorkingDay')) {
    function isDateWorkingDay($date) {
        $day_name = date('l', strtotime($date));
        return isSchoolDay($day_name);
    }
}

/**
 * [24.11] getWeekWorkingDays - الحصول على أيام العمل في أسبوع محدد
 */
if (!function_exists('getWeekWorkingDays')) {
    function getWeekWorkingDays($week_start) {
        $working_days = getWorkingDays();
        $result = [];
        
        for ($i = 0; $i < 7; $i++) {
            $date = date('Y-m-d', strtotime($week_start . " +$i days"));
            $day_name = date('l', strtotime($date));
            
            if (in_array($day_name, $working_days)) {
                $result[] = [
                    'date' => $date,
                    'day_en' => $day_name,
                    'day_ar' => getDayNameArabic($day_name),
                    'is_today' => ($date == date('Y-m-d'))
                ];
            }
        }
        
        return $result;
    }
}

/* ================= نهاية ملف functions.php - الإصدار الموحد 7.7 FINAL ================= */
?>