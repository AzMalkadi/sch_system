<?php
/**
 * لوحة تحكم ولي الأمر - Parent Dashboard
 * الإصدار: 1.0
 * التاريخ: 2026-03-09
 */

define('ACCESS_ALLOWED', true);
require_once '../config.php';
require_once '../conn.php';
require_once '../functions.php';
require_once '../auth.php';

checkParent();
// ===== عناوين الصفحة =====
$page_title = 'لوحة التحكم';
$section_title = 'الرئيسية';

$current_user = getCurrentUser();
$parent_mobile = $current_user['Mobile'];

// جلب أبناء ولي الأمر
$students = $conn->prepare("
    SELECT * FROM students 
    WHERE Guardian_Mobile = ? AND is_active = 1
    ORDER BY Student_Name
");
$students->bind_param("s", $parent_mobile);
$students->execute();
$students = $students->get_result();

$selected_student = $_GET['student'] ?? 0;
$days = $_GET['days'] ?? 7;

// إذا تم اختيار طالب
$attendance = null;
$summary = null;
$student_info = null;

if ($selected_student && $selected_student != 0) {
    $student_info = getStudentById($selected_student);
    
    if ($student_info && $student_info['Guardian_Mobile'] == $parent_mobile) {
        // جلب آخر أيام التحضير
        $attendance = $conn->prepare("
            SELECT 
                al.Date,
                al.Status_Code,
                al.Notes,
                sch.Lesson_Number,
                sub.Subject_Name,
                u.Full_Name as Teacher_Name
            FROM attendance_log al
            JOIN schedules sch ON al.Schedule_ID = sch.Schedule_ID
            JOIN teaching_assignments ta ON sch.Assignment_ID = ta.Assignment_ID
            JOIN subjects sub ON ta.Subject_ID = sub.Subject_ID
            JOIN users u ON al.Teacher_ID = u.User_ID
            WHERE al.Student_ID = ?
            ORDER BY al.Date DESC, sch.Lesson_Number DESC
            LIMIT ?
        ");
        $attendance->bind_param("ii", $selected_student, $days);
        $attendance->execute();
        $attendance = $attendance->get_result();
        
        // ملخص الشهر
        $summary = $conn->prepare("
            SELECT 
                COUNT(*) as total_days,
                SUM(CASE WHEN Status_Code IN ('ح','ج','م','ذ') THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN Status_Code = 'غ' THEN 1 ELSE 0 END) as absent,
                SUM(CASE WHEN Status_Code = 'ش' THEN 1 ELSE 0 END) as misbehave,
                SUM(CASE WHEN Status_Code = 'ج' THEN 1 ELSE 0 END) as positive
            FROM attendance_log
            WHERE Student_ID = ? AND Date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        ");
        $summary->bind_param("i", $selected_student);
        $summary->execute();
        $summary = $summary->get_result()->fetch_assoc();
    }
}

// التنبيهات الذكية لولي الأمر
$alerts = getUserAlerts($current_user['User_ID'], true);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>لوحة تحكم ولي الأمر</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, sans-serif;
        }

        body {
            background: #f0f2f5;
        }

        .navbar {
            background: linear-gradient(135deg, #17a2b8, #117a8b);
            color: white;
            padding: 15px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .navbar a {
            color: white;
            text-decoration: none;
            background: #00c9b7;
            padding: 8px 15px;
            border-radius: 20px;
        }

        .container {
            max-width: 1200px;
            margin: 30px auto;
            padding: 0 20px;
        }

        .student-selector {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .student-selector h3 {
            color: #17a2b8;
            margin-bottom: 15px;
        }

        .student-buttons {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .student-btn {
            background: #e2f0fd;
            color: #1e3c72;
            padding: 12px 25px;
            border-radius: 8px;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 5px;
            transition: all 0.3s;
        }

        .student-btn:hover {
            background: #c2e0fc;
            transform: translateY(-2px);
        }

        .student-btn.active {
            background: #17a2b8;
            color: white;
        }

        .alerts-section {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            border-right: 4px solid #ffc107;
        }

        .alert-item {
            background: #fff3cd;
            color: #856404;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 10px;
        }

        .filter-bar {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            display: flex;
            gap: 15px;
            align-items: center;
        }

        .filter-bar select {
            padding: 10px;
            border: 2px solid #dee2e6;
            border-radius: 8px;
        }

        .btn {
            background: #17a2b8;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }

        .btn:hover {
            background: #138496;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .summary-card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            text-align: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .summary-card .number {
            font-size: 2em;
            font-weight: bold;
            color: #17a2b8;
        }

        .summary-card.present .number { color: #28a745; }
        .summary-card.absent .number { color: #dc3545; }
        .summary-card.misbehave .number { color: #ffc107; }
        .summary-card.positive .number { color: #17a2b8; }

        .attendance-table {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .attendance-table h3 {
            color: #17a2b8;
            margin-bottom: 20px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            background: #17a2b8;
            color: white;
            padding: 12px;
        }

        td {
            padding: 12px;
            border-bottom: 1px solid #dee2e6;
        }

        .status-badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 0.9em;
            font-weight: bold;
        }

        .status-present { background: #d4edda; color: #155724; }
        .status-absent { background: #f8d7da; color: #721c24; }
        .status-misbehave { background: #fff3cd; color: #856404; }
        .status-positive { background: #cce5ff; color: #004085; }

        .evidence-icon {
            cursor: pointer;
            font-size: 1.2em;
        }
    </style>
</head>
<body>
    <div class="navbar">
        <h2>👪 لوحة تحكم ولي الأمر</h2>
        <div class="user-info">
            <span>👤 <?php echo htmlspecialchars($current_user['Full_Name']) ?></span>
            <a href="../logout.php">تسجيل الخروج</a>
        </div>
    </div>

    <div class="container">
        <!-- التنبيهات الذكية -->
        <?php if ($alerts->num_rows > 0): ?>
            <div class="alerts-section">
                <h3>🤖 تنبيهات هامة</h3>
                <?php while ($alert = $alerts->fetch_assoc()): ?>
                    <div class="alert-item">
                        <strong><?php echo $alert['Alert_Title'] ?></strong><br>
                        <?php echo $alert['Alert_Message'] ?>
                    </div>
                <?php endwhile; ?>
            </div>
        <?php endif; ?>

        <!-- اختيار الطالب -->
        <div class="student-selector">
            <h3>👥 أبنائي المسجلون</h3>
            <div class="student-buttons">
                <?php if ($students->num_rows > 0): ?>
                    <?php while ($student = $students->fetch_assoc()): ?>
                        <a href="?student=<?php echo $student['Student_ID'] ?>&days=<?php echo $days ?>" 
                           class="student-btn <?php echo $selected_student == $student['Student_ID'] ? 'active' : '' ?>">
                            👤 <?php echo htmlspecialchars($student['Student_Name']) ?>
                        </a>
                    <?php endwhile; ?>
                <?php else: ?>
                    <p>لا يوجد أبناء مسجلون</p>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($selected_student && $student_info): ?>
            <!-- فلتر عدد الأيام -->
            <div class="filter-bar">
                <label>عرض آخر:</label>
                <select onchange="window.location.href='?student=<?php echo $selected_student ?>&days='+this.value">
                    <option value="7" <?php echo $days == 7 ? 'selected' : '' ?>>7 أيام</option>
                    <option value="15" <?php echo $days == 15 ? 'selected' : '' ?>>15 يوم</option>
                    <option value="30" <?php echo $days == 30 ? 'selected' : '' ?>>30 يوم</option>
                </select>
            </div>

            <!-- ملخص الشهر -->
            <?php if ($summary): ?>
                <div class="summary-grid">
                    <div class="summary-card present">
                        <div class="number"><?php echo $summary['present'] ?? 0 ?></div>
                        <div>أيام حضور</div>
                    </div>
                    <div class="summary-card absent">
                        <div class="number"><?php echo $summary['absent'] ?? 0 ?></div>
                        <div>أيام غياب</div>
                    </div>
                    <div class="summary-card misbehave">
                        <div class="number"><?php echo $summary['misbehave'] ?? 0 ?></div>
                        <div>تنبيهات سلوكية</div>
                    </div>
                    <div class="summary-card positive">
                        <div class="number"><?php echo $summary['positive'] ?? 0 ?></div>
                        <div>إيجابيات</div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- جدول الحضور -->
            <div class="attendance-table">
                <h3>📅 سجل الحضور لـ <?php echo htmlspecialchars($student_info['Student_Name']) ?></h3>
                
                <?php if ($attendance && $attendance->num_rows > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>التاريخ</th>
                                <th>الحصة</th>
                                <th>المادة</th>
                                <th>المعلم</th>
                                <th>الحالة</th>
                                <th>شواهد</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($row = $attendance->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo $row['Date'] ?></td>
                                    <td><?php echo $row['Lesson_Number'] ?></td>
                                    <td><?php echo $row['Subject_Name'] ?></td>
                                    <td><?php echo $row['Teacher_Name'] ?></td>
                                    <td>
                                        <span class="status-badge status-<?php 
                                            if ($row['Status_Code'] == 'ج') echo 'positive';
                                            elseif ($row['Status_Code'] == 'غ') echo 'absent';
                                            elseif ($row['Status_Code'] == 'ش') echo 'misbehave';
                                            else echo 'present';
                                        ?>">
                                            <?php echo getStatusIcon($row['Status_Code']) ?> 
                                            <?php echo getStatusName($row['Status_Code']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php
                                        $ev = $conn->prepare("SELECT COUNT(*) as cnt FROM evidence WHERE Related_To_Type = 'attendance' AND Related_To_ID IN (SELECT Log_ID FROM attendance_log WHERE Student_ID = ? AND Date = ? AND Lesson_Number = ?)");
                                        $ev->bind_param("isi", $selected_student, $row['Date'], $row['Lesson_Number']);
                                        $ev->execute();
                                        $has_evidence = $ev->get_result()->fetch_assoc()['cnt'] > 0;
                                        ?>
                                        <?php if ($has_evidence): ?>
                                            <span class="evidence-icon" onclick="viewEvidence(<?php echo $selected_student ?>, '<?php echo $row['Date'] ?>', <?php echo $row['Lesson_Number'] ?>)">📸</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p style="text-align:center; color:#666;">لا توجد سجلات للفترة المحددة</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <script>
    function viewEvidence(studentId, date, lesson) {
        window.open('view_evidence.php?student=' + studentId + '&date=' + date + '&lesson=' + lesson, '_blank', 'width=800,height=600');
    }
    </script>
</body>
</html>