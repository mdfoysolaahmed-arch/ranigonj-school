<?php
session_start();
require_once "../config/database.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$role = $_SESSION["role"] ?? "";

if (!in_array($role, ["super_admin", "exam_admin", "content_editor"], true)) {
    header("Location: dashboard.php");
    exit;
}

$exam_id = (int)($_GET["exam_id"] ?? 0);
$student_id = (int)($_GET["student_id"] ?? 0);

if ($exam_id <= 0 || $student_id <= 0) {
    die("Invalid result request.");
}

/* =========================
   SCHOOL SETTINGS
========================= */

$settings = [];

$stmt = $pdo->query("
    SELECT setting_key, setting_value
    FROM school_settings
");

foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $settings[$row["setting_key"]] = $row["setting_value"];
}

$school_name = $settings["school_name"] ?? "Ranigonj High School";
$school_address = $settings["school_address"] ?? "";
$school_phone = $settings["school_phone"] ?? "";
$school_email = $settings["school_email"] ?? "";
$school_logo = $settings["school_logo"] ?? "";

$logo_path = "";

if (!empty($school_logo)) {
    $logo_path = "../uploads/settings/" . basename($school_logo);
}

/* =========================
   RESULT + STUDENT
========================= */

$sql = "
    SELECT
        r.id,
        r.exam_id,
        r.student_id,
        r.enrollment_id,
        r.total_marks,
        r.obtained_marks,
        r.percentage,
        r.gpa,
        r.grade,
        r.failed_subjects,
        r.result_status,
        r.merit_position,
        r.result_published,
        r.generated_at,

        e.name AS exam_name,
        e.exam_type,
        e.start_date,
        e.end_date,

        ay.year AS academic_year,

        s.student_id AS student_code,
        s.name AS student_name,
        s.date_of_birth,
        s.gender,
        s.father_name,
        s.mother_name,
        s.phone,
        s.guardian_phone,
        s.address,
        s.photo,

        se.roll,
        c.name AS class_name,
        sec.name AS section_name

    FROM results r

    INNER JOIN exams e
        ON e.id = r.exam_id

    INNER JOIN academic_years ay
        ON ay.id = e.academic_year_id

    INNER JOIN students s
        ON s.id = r.student_id

    LEFT JOIN student_enrollments se
        ON se.id = r.enrollment_id

    LEFT JOIN classes c
        ON c.id = se.class_id

    LEFT JOIN sections sec
        ON sec.id = se.section_id

    WHERE r.exam_id = ?
      AND r.student_id = ?

    LIMIT 1
";

$stmt = $pdo->prepare($sql);
$stmt->execute([$exam_id, $student_id]);

$result = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$result) {
    die("Student result not found.");
}

/* =========================
   SUBJECT MARKS
========================= */

$marks_sql = "
    SELECT
        es.id AS exam_subject_id,
        es.full_marks,
        es.pass_marks,
        es.cq_marks,
        es.mcq_marks,
        es.practical_marks,

        sub.name AS subject_name,
        sub.code AS subject_code,

        m.cq_marks AS obtained_cq,
        m.mcq_marks AS obtained_mcq,
        m.practical_marks AS obtained_practical,
        m.total_marks AS obtained_total,
        m.is_absent,
        m.remarks

    FROM exam_subjects es

    INNER JOIN subjects sub
        ON sub.id = es.subject_id

    LEFT JOIN marks m
        ON m.exam_subject_id = es.id
       AND m.exam_id = es.exam_id
       AND m.student_id = ?

    WHERE es.exam_id = ?
      AND es.status = 'active'

    ORDER BY es.id ASC
";

$stmt = $pdo->prepare($marks_sql);
$stmt->execute([$student_id, $exam_id]);

$subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   HELPER
========================= */

function getGrade($percentage)
{
    $percentage = (float)$percentage;

    if ($percentage >= 80) {
        return ["A+", "5.00"];
    } elseif ($percentage >= 70) {
        return ["A", "4.00"];
    } elseif ($percentage >= 60) {
        return ["A-", "3.50"];
    } elseif ($percentage >= 50) {
        return ["B", "3.00"];
    } elseif ($percentage >= 40) {
        return ["C", "2.00"];
    } elseif ($percentage >= 33) {
        return ["D", "1.00"];
    }

    return ["F", "0.00"];
}

function formatNumber($number)
{
    if ($number === null || $number === "") {
        return "-";
    }

    $number = (float)$number;

    if (floor($number) == $number) {
        return number_format($number, 0);
    }

    return number_format($number, 2);
}

/* =========================
   PHOTO
========================= */

$student_photo = "";

if (!empty($result["photo"])) {
    $student_photo = "../uploads/students/" . basename($result["photo"]);
}

/* =========================
   RESULT STATUS
========================= */

$status = strtolower($result["result_status"] ?? "");

$status_text = "Incomplete";
$status_class = "incomplete";

if ($status === "pass") {
    $status_text = "PASSED";
    $status_class = "pass";
} elseif ($status === "fail") {
    $status_text = "FAILED";
    $status_class = "fail";
} elseif ($status === "absent") {
    $status_text = "ABSENT";
    $status_class = "absent";
}

/* =========================
   EXAM TYPE
========================= */

$exam_type_text = ucwords(
    str_replace("_", " ", $result["exam_type"] ?? "")
);

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>
    <?= htmlspecialchars($result["student_name"]) ?>
    - Result
</title>

<style>

*{
    box-sizing:border-box;
}

body{
    margin:0;
    background:#eef2f7;
    font-family:Arial, Helvetica, sans-serif;
    color:#1f2937;
}

.page{
    max-width:1100px;
    margin:30px auto;
    padding:20px;
}

.result-card{
    background:#fff;
    border-radius:18px;
    overflow:hidden;
    box-shadow:0 12px 40px rgba(0,0,0,.10);
}

.school-header{
    padding:28px 30px;
    text-align:center;
    border-bottom:3px solid #0f766e;
}

.school-logo{
    width:82px;
    height:82px;
    object-fit:contain;
    margin-bottom:8px;
}

.school-name{
    margin:0;
    font-size:30px;
    font-weight:800;
    color:#0f172a;
}

.school-address{
    margin-top:7px;
    color:#64748b;
    font-size:14px;
}

.school-contact{
    margin-top:5px;
    color:#64748b;
    font-size:13px;
}

.result-title{
    margin-top:18px;
    font-size:22px;
    font-weight:800;
    color:#0f766e;
}

.student-section{
    padding:25px 30px;
}

.student-info{
    display:grid;
    grid-template-columns:100px 1fr;
    gap:22px;
    align-items:center;
}

.student-photo{
    width:100px;
    height:120px;
    border-radius:10px;
    object-fit:cover;
    border:1px solid #cbd5e1;
    background:#f8fafc;
}

.photo-placeholder{
    width:100px;
    height:120px;
    display:flex;
    align-items:center;
    justify-content:center;
    background:#e2e8f0;
    border-radius:10px;
    color:#64748b;
    font-size:12px;
}

.info-grid{
    display:grid;
    grid-template-columns:repeat(3,1fr);
    gap:10px 25px;
}

.info-item{
    padding:8px 0;
}

.info-label{
    color:#64748b;
    font-size:12px;
    margin-bottom:3px;
}

.info-value{
    font-size:15px;
    font-weight:700;
    color:#111827;
}

.exam-box{
    margin:0 30px 25px;
    padding:18px;
    border-radius:12px;
    background:#f0fdfa;
    border:1px solid #99f6e4;
    display:grid;
    grid-template-columns:repeat(4,1fr);
    gap:15px;
}

.exam-item{
    text-align:center;
}

.exam-label{
    font-size:12px;
    color:#64748b;
}

.exam-value{
    margin-top:5px;
    font-size:16px;
    font-weight:800;
    color:#0f766e;
}

.table-wrap{
    padding:0 30px 25px;
    overflow-x:auto;
}

table{
    width:100%;
    border-collapse:collapse;
    min-width:750px;
}

thead{
    background:#0f766e;
    color:#fff;
}

th{
    padding:12px 8px;
    font-size:12px;
    text-align:center;
}

td{
    padding:11px 8px;
    border-bottom:1px solid #e5e7eb;
    text-align:center;
    font-size:13px;
}

td.subject{
    text-align:left;
    font-weight:700;
}

tbody tr:hover{
    background:#f8fafc;
}

.absent-row{
    background:#fff7ed;
}

.summary{
    padding:0 30px 25px;
}

.summary-grid{
    display:grid;
    grid-template-columns:repeat(5,1fr);
    gap:12px;
}

.summary-card{
    padding:17px 10px;
    text-align:center;
    border-radius:12px;
    background:#f8fafc;
    border:1px solid #e2e8f0;
}

.summary-label{
    font-size:12px;
    color:#64748b;
}

.summary-value{
    margin-top:6px;
    font-size:22px;
    font-weight:800;
    color:#0f172a;
}

.status{
    display:inline-block;
    padding:6px 13px;
    border-radius:999px;
    font-size:12px;
    font-weight:800;
}

.status.pass{
    background:#dcfce7;
    color:#166534;
}

.status.fail{
    background:#fee2e2;
    color:#991b1b;
}

.status.absent{
    background:#ffedd5;
    color:#9a3412;
}

.status.incomplete{
    background:#e2e8f0;
    color:#475569;
}

.failed-box{
    margin:0 30px 25px;
    padding:15px 18px;
    border-radius:10px;
    background:#fff7ed;
    border:1px solid #fed7aa;
}

.failed-title{
    font-size:13px;
    font-weight:800;
    color:#9a3412;
}

.failed-text{
    margin-top:5px;
    color:#7c2d12;
    font-size:14px;
}

.footer{
    padding:25px 30px;
    border-top:1px solid #e5e7eb;
    display:flex;
    justify-content:space-between;
    gap:20px;
    color:#64748b;
    font-size:12px;
}

.actions{
    display:flex;
    justify-content:center;
    gap:10px;
    margin:0 auto 25px;
}

.btn{
    border:none;
    border-radius:9px;
    padding:11px 18px;
    cursor:pointer;
    text-decoration:none;
    font-size:13px;
    font-weight:700;
}

.btn-print{
    background:#0f766e;
    color:#fff;
}

.btn-back{
    background:#e2e8f0;
    color:#334155;
}

@media(max-width:800px){

    .page{
        margin:10px auto;
        padding:8px;
    }

    .school-name{
        font-size:23px;
    }

    .student-section{
        padding:20px;
    }

    .student-info{
        grid-template-columns:1fr;
        text-align:center;
    }

    .student-photo,
    .photo-placeholder{
        margin:auto;
    }

    .info-grid{
        grid-template-columns:repeat(2,1fr);
        text-align:left;
    }

    .exam-box{
        margin:0 20px 20px;
        grid-template-columns:repeat(2,1fr);
    }

    .table-wrap{
        padding:0 20px 20px;
    }

    .summary{
        padding:0 20px 20px;
    }

    .summary-grid{
        grid-template-columns:repeat(2,1fr);
    }

    .failed-box{
        margin:0 20px 20px;
    }

    .footer{
        margin:0 20px;
        padding:20px 0;
        flex-direction:column;
    }
}

@media print{

    body{
        background:#fff;
    }

    .page{
        max-width:none;
        margin:0;
        padding:0;
    }

    .result-card{
        box-shadow:none;
        border-radius:0;
    }

    .actions{
        display:none;
    }

    .school-header{
        padding-top:10px;
    }

    @page{
        size:A4;
        margin:12mm;
    }

}

</style>
</head>

<body>

<div class="page">

    <div class="actions">

        <a
            href="results.php"
            class="btn btn-back"
        >
            ← Back to Results
        </a>

        <button
            onclick="window.print()"
            class="btn btn-print"
        >
            🖨 Print Result
        </button>

    </div>

    <div class="result-card">

        <!-- SCHOOL HEADER -->

        <div class="school-header">

            <?php if ($logo_path): ?>

                <img
                    src="<?= htmlspecialchars($logo_path) ?>"
                    class="school-logo"
                    alt="School Logo"
                >

            <?php endif; ?>

            <h1 class="school-name">
                <?= htmlspecialchars($school_name) ?>
            </h1>

            <?php if ($school_address): ?>

                <div class="school-address">
                    <?= htmlspecialchars($school_address) ?>
                </div>

            <?php endif; ?>

            <?php if ($school_phone || $school_email): ?>

                <div class="school-contact">

                    <?= htmlspecialchars($school_phone) ?>

                    <?php if ($school_phone && $school_email): ?>
                        &nbsp; | &nbsp;
                    <?php endif; ?>

                    <?= htmlspecialchars($school_email) ?>

                </div>

            <?php endif; ?>

            <div class="result-title">
                ACADEMIC RESULT SHEET
            </div>

        </div>


        <!-- STUDENT INFORMATION -->

        <div class="student-section">

            <div class="student-info">

                <?php if ($student_photo): ?>

                    <img
                        src="<?= htmlspecialchars($student_photo) ?>"
                        class="student-photo"
                        alt="Student Photo"
                    >

                <?php else: ?>

                    <div class="photo-placeholder">
                        No Photo
                    </div>

                <?php endif; ?>


                <div class="info-grid">

                    <div class="info-item">

                        <div class="info-label">
                            Student Name
                        </div>

                        <div class="info-value">
                            <?= htmlspecialchars($result["student_name"]) ?>
                        </div>

                    </div>


                    <div class="info-item">

                        <div class="info-label">
                            Student ID
                        </div>

                        <div class="info-value">
                            <?= htmlspecialchars($result["student_code"] ?? "-") ?>
                        </div>

                    </div>


                    <div class="info-item">

                        <div class="info-label">
                            Roll
                        </div>

                        <div class="info-value">
                            <?= htmlspecialchars($result["roll"] ?? "-") ?>
                        </div>

                    </div>


                    <div class="info-item">

                        <div class="info-label">
                            Class
                        </div>

                        <div class="info-value">
                            <?= htmlspecialchars($result["class_name"] ?? "-") ?>
                        </div>

                    </div>


                    <div class="info-item">

                        <div class="info-label">
                            Section
                        </div>

                        <div class="info-value">
                            <?= htmlspecialchars($result["section_name"] ?? "-") ?>
                        </div>

                    </div>


                    <div class="info-item">

                        <div class="info-label">
                            Father's Name
                        </div>

                        <div class="info-value">
                            <?= htmlspecialchars($result["father_name"] ?? "-") ?>
                        </div>

                    </div>


                    <div class="info-item">

                        <div class="info-label">
                            Mother's Name
                        </div>

                        <div class="info-value">
                            <?= htmlspecialchars($result["mother_name"] ?? "-") ?>
                        </div>

                    </div>


                    <div class="info-item">

                        <div class="info-label">
                            Gender
                        </div>

                        <div class="info-value">
                            <?= htmlspecialchars(ucfirst($result["gender"] ?? "-")) ?>
                        </div>

                    </div>

                </div>

            </div>

        </div>


        <!-- EXAM INFORMATION -->

        <div class="exam-box">

            <div class="exam-item">

                <div class="exam-label">
                    Examination
                </div>

                <div class="exam-value">
                    <?= htmlspecialchars($result["exam_name"]) ?>
                </div>

            </div>


            <div class="exam-item">

                <div class="exam-label">
                    Academic Year
                </div>

                <div class="exam-value">
                    <?= htmlspecialchars($result["academic_year"]) ?>
                </div>

            </div>


            <div class="exam-item">

                <div class="exam-label">
                    Exam Type
                </div>

                <div class="exam-value">
                    <?= htmlspecialchars($exam_type_text) ?>
                </div>

            </div>


            <div class="exam-item">

                <div class="exam-label">
                    Result Status
                </div>

                <div class="exam-value">

                    <span class="status <?= htmlspecialchars($status_class) ?>">
                        <?= htmlspecialchars($status_text) ?>
                    </span>

                </div>

            </div>

        </div>


        <!-- SUBJECT MARKS -->

        <div class="table-wrap">

            <table>

                <thead>

                    <tr>

                        <th>#</th>

                        <th style="text-align:left;">
                            Subject
                        </th>

                        <th>
                            Full Marks
                        </th>

                        <th>
                            Pass Marks
                        </th>

                        <th>
                            CQ
                        </th>

                        <th>
                            MCQ
                        </th>

                        <th>
                            Practical
                        </th>

                        <th>
                            Total
                        </th>

                        <th>
                            Grade
                        </th>

                        <th>
                            GP
                        </th>

                    </tr>

                </thead>


                <tbody>

                <?php if (!$subjects): ?>

                    <tr>

                        <td colspan="10">
                            No subject marks found.
                        </td>

                    </tr>

                <?php else: ?>

                    <?php foreach ($subjects as $index => $subject): ?>

                        <?php

                        $full_marks = (float)($subject["full_marks"] ?? 0);

                        $obtained = $subject["obtained_total"];

                        if ($subject["is_absent"]) {

                            $grade = "Absent";
                            $gp = "0.00";

                        } elseif ($obtained !== null && $full_marks > 0) {

                            $percentage =
                                ((float)$obtained / $full_marks) * 100;

                            [$grade, $gp] =
                                getGrade($percentage);

                        } else {

                            $grade = "-";
                            $gp = "-";

                        }

                        ?>

                        <tr
                            class="<?= !empty($subject["is_absent"]) ? "absent-row" : "" ?>"
                        >

                            <td>
                                <?= $index + 1 ?>
                            </td>


                            <td class="subject">

                                <?= htmlspecialchars($subject["subject_name"]) ?>

                                <?php if (!empty($subject["subject_code"])): ?>

                                    <small style="color:#94a3b8;">
                                        (<?= htmlspecialchars($subject["subject_code"]) ?>)
                                    </small>

                                <?php endif; ?>

                            </td>


                            <td>
                                <?= formatNumber($full_marks) ?>
                            </td>


                            <td>
                                <?= formatNumber($subject["pass_marks"]) ?>
                            </td>


                            <td>
                                <?= !empty($subject["is_absent"])
                                    ? "-"
                                    : formatNumber($subject["obtained_cq"]) ?>
                            </td>


                            <td>
                                <?= !empty($subject["is_absent"])
                                    ? "-"
                                    : formatNumber($subject["obtained_mcq"]) ?>
                            </td>


                            <td>
                                <?= !empty($subject["is_absent"])
                                    ? "-"
                                    : formatNumber($subject["obtained_practical"]) ?>
                            </td>


                            <td>
                                <strong>
                                    <?= !empty($subject["is_absent"])
                                        ? "Absent"
                                        : formatNumber($obtained) ?>
                                </strong>
                            </td>


                            <td>
                                <strong>
                                    <?= htmlspecialchars($grade) ?>
                                </strong>
                            </td>


                            <td>
                                <?= htmlspecialchars($gp) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>


        <!-- SUMMARY -->

        <div class="summary">

            <div class="summary-grid">

                <div class="summary-card">

                    <div class="summary-label">
                        Total Marks
                    </div>

                    <div class="summary-value">
                        <?= formatNumber($result["total_marks"]) ?>
                    </div>

                </div>


                <div class="summary-card">

                    <div class="summary-label">
                        Obtained Marks
                    </div>

                    <div class="summary-value">
                        <?= formatNumber($result["obtained_marks"]) ?>
                    </div>

                </div>


                <div class="summary-card">

                    <div class="summary-label">
                        Percentage
                    </div>

                    <div class="summary-value">
                        <?= formatNumber($result["percentage"]) ?>%
                    </div>

                </div>


                <div class="summary-card">

                    <div class="summary-label">
                        GPA
                    </div>

                    <div class="summary-value">
                        <?= formatNumber($result["gpa"]) ?>
                    </div>

                </div>


                <div class="summary-card">

                    <div class="summary-label">
                        Grade
                    </div>

                    <div class="summary-value">
                        <?= htmlspecialchars($result["grade"] ?? "-") ?>
                    </div>

                </div>

            </div>

        </div>


        <!-- MERIT -->

        <div class="summary">

            <div class="summary-grid">

                <div class="summary-card">

                    <div class="summary-label">
                        Merit Position
                    </div>

                    <div class="summary-value">

                        <?php if (
                            $result["merit_position"] !== null &&
                            $result["merit_position"] !== ""
                        ): ?>

                            <?= htmlspecialchars($result["merit_position"]) ?>

                        <?php else: ?>

                            -

                        <?php endif; ?>

                    </div>

                </div>

            </div>

        </div>


        <!-- FAILED SUBJECT -->

        <?php if (!empty($result["failed_subjects"])): ?>

            <div class="failed-box">

                <div class="failed-title">
                    Failed Subject
                </div>

                <div class="failed-text">
                    <?= htmlspecialchars($result["failed_subjects"]) ?>
                </div>

            </div>

        <?php endif; ?>


        <!-- FOOTER -->

        <div class="footer">

            <div>

                Result Generated:
                <?= !empty($result["generated_at"])
                    ? date("d M Y, h:i A", strtotime($result["generated_at"]))
                    : "-" ?>

            </div>


            <div>
                Computer Generated Result Sheet
            </div>

        </div>

    </div>

</div>

</body>
</html>