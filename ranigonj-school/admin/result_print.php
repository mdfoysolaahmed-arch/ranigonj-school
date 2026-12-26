```php
<?php
session_start();
require_once "../config/database.php";

/*
|--------------------------------------------------------------------------
| AUTH
|--------------------------------------------------------------------------
*/
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$role = $_SESSION["role"] ?? "";

if (!in_array($role, ["super_admin", "exam_admin"], true)) {
    header("Location: dashboard.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| HELPER
|--------------------------------------------------------------------------
*/
function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

/*
|--------------------------------------------------------------------------
| PARAMETERS
|--------------------------------------------------------------------------
*/
$exam_id = isset($_GET["exam_id"])
    ? (int)$_GET["exam_id"]
    : 0;

$student_id = isset($_GET["student_id"])
    ? (int)$_GET["student_id"]
    : 0;

if ($exam_id <= 0) {
    die("Invalid examination.");
}

/*
|--------------------------------------------------------------------------
| SCHOOL SETTINGS
|--------------------------------------------------------------------------
*/
$settings = [];

try {
    $stmt = $pdo->query("
        SELECT setting_key, setting_value
        FROM school_settings
    ");

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $settings[$row["setting_key"]] =
            $row["setting_value"];
    }
} catch (Exception $e) {
    $settings = [];
}

$school_name =
    $settings["school_name"]
    ?? "Ranigonj High School";

$school_address =
    $settings["school_address"]
    ?? "";

$school_phone =
    $settings["school_phone"]
    ?? "";

$school_email =
    $settings["school_email"]
    ?? "";

$school_logo =
    $settings["school_logo"]
    ?? "";

/*
|--------------------------------------------------------------------------
| EXAM
|--------------------------------------------------------------------------
*/
$stmt = $pdo->prepare("
    SELECT
        e.id,
        e.name,
        e.exam_type,
        e.start_date,
        e.end_date,
        e.result_published,
        c.name AS class_name,
        ay.year AS academic_year
    FROM exams e

    INNER JOIN classes c
        ON c.id = e.class_id

    INNER JOIN academic_years ay
        ON ay.id = e.academic_year_id

    WHERE e.id = ?

    LIMIT 1
");

$stmt->execute([$exam_id]);

$exam = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$exam) {
    die("Examination not found.");
}

/*
|--------------------------------------------------------------------------
| RESULT QUERY
|--------------------------------------------------------------------------
|
| If student_id is provided:
|     print only that student's result.
|
| Otherwise:
|     print all generated results of this exam.
|
*/
if ($student_id > 0) {

    $stmt = $pdo->prepare("
        SELECT
            r.*,

            s.student_id AS student_code,
            s.name AS student_name,
            s.date_of_birth,
            s.gender,
            s.father_name,
            s.mother_name,
            s.photo,

            se.roll,
            sec.name AS section_name

        FROM results r

        INNER JOIN students s
            ON s.id = r.student_id

        INNER JOIN student_enrollments se
            ON se.id = r.enrollment_id

        LEFT JOIN sections sec
            ON sec.id = se.section_id

        WHERE r.exam_id = ?
          AND r.student_id = ?

        LIMIT 1
    ");

    $stmt->execute([
        $exam_id,
        $student_id
    ]);

} else {

    $stmt = $pdo->prepare("
        SELECT
            r.*,

            s.student_id AS student_code,
            s.name AS student_name,
            s.date_of_birth,
            s.gender,
            s.father_name,
            s.mother_name,
            s.photo,

            se.roll,
            sec.name AS section_name

        FROM results r

        INNER JOIN students s
            ON s.id = r.student_id

        INNER JOIN student_enrollments se
            ON se.id = r.enrollment_id

        LEFT JOIN sections sec
            ON sec.id = se.section_id

        WHERE r.exam_id = ?

        ORDER BY
            CASE
                WHEN se.roll IS NULL THEN 999999
                ELSE se.roll
            END ASC,
            s.name ASC
    ");

    $stmt->execute([$exam_id]);
}

$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (!$results) {
    die("
        <div style='
            font-family:Arial;
            padding:50px;
            text-align:center;
        '>
            <h2>No generated result found.</h2>
            <p>Please generate the result first.</p>
        </div>
    ");
}

/*
|--------------------------------------------------------------------------
| EXAM TYPE LABEL
|--------------------------------------------------------------------------
*/
function examTypeLabel($type)
{
    $labels = [

        "class_test" =>
            "Class Test",

        "half_yearly" =>
            "Half Yearly",

        "annual" =>
            "Annual",

        "test" =>
            "Test",

        "pre_test" =>
            "Pre-Test",

        "other" =>
            "Other"
    ];

    return
        $labels[$type]
        ?? ucwords(
            str_replace(
                "_",
                " ",
                $type
            )
        );
}

/*
|--------------------------------------------------------------------------
| GRADE POINT
|--------------------------------------------------------------------------
*/
function gradePoint($percentage)
{
    if ($percentage >= 80) return ["A+", "5.00"];
    if ($percentage >= 70) return ["A", "4.00"];
    if ($percentage >= 60) return ["A-", "3.50"];
    if ($percentage >= 50) return ["B", "3.00"];
    if ($percentage >= 40) return ["C", "2.00"];
    if ($percentage >= 33) return ["D", "1.00"];

    return ["F", "0.00"];
}

/*
|--------------------------------------------------------------------------
| SUBJECT MARKS
|--------------------------------------------------------------------------
*/
function getStudentSubjects($pdo, $exam_id, $student_id)
{
    $stmt = $pdo->prepare("
        SELECT
            es.id AS exam_subject_id,

            es.full_marks,
            es.pass_marks,

            es.cq_marks,
            es.mcq_marks,
            es.practical_marks,

            s.name AS subject_name,
            s.code AS subject_code,

            m.cq_marks AS student_cq,
            m.mcq_marks AS student_mcq,
            m.practical_marks AS student_practical,
            m.total_marks AS student_total,
            m.is_absent,
            m.remarks

        FROM exam_subjects es

        INNER JOIN subjects s
            ON s.id = es.subject_id

        LEFT JOIN marks m
            ON m.exam_subject_id = es.id
            AND m.exam_id = ?
            AND m.student_id = ?

        WHERE es.exam_id = ?
          AND es.status = 'active'

        ORDER BY es.id ASC
    ");

    $stmt->execute([
        $exam_id,
        $student_id,
        $exam_id
    ]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/*
|--------------------------------------------------------------------------
| SCHOOL LOGO
|--------------------------------------------------------------------------
*/
$logo_path = "";

if (!empty($school_logo)) {

    $logo_path =
        "../uploads/settings/" .
        $school_logo;
}

/*
|--------------------------------------------------------------------------
| COUNT
|--------------------------------------------------------------------------
*/
$total_students =
    count($results);

?>
<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>
    Result Sheet -
    <?= e($exam["name"]) ?>
</title>

<style>

/*
|--------------------------------------------------------------------------
| RESET
|--------------------------------------------------------------------------
*/
*{
    box-sizing:border-box;
}

body{
    margin:0;

    background:#e5e7eb;

    font-family:
        Arial,
        Helvetica,
        sans-serif;

    color:#111827;
}

.page{
    width:
        210mm;

    min-height:
        297mm;

    margin:
        15px auto;

    background:#fff;

    padding:
        12mm;

    position:relative;

    page-break-after:always;
}

.page:last-child{
    page-break-after:auto;
}

/*
|--------------------------------------------------------------------------
| HEADER
|--------------------------------------------------------------------------
*/
.school-header{
    text-align:center;

    border-bottom:
        3px solid
        #111827;

    padding-bottom:
        12px;

    position:relative;
}

.school-logo{
    width:78px;
    height:78px;

    object-fit:contain;

    display:block;

    margin:
        0 auto 6px;
}

.logo-placeholder{
    width:78px;
    height:78px;

    margin:
        0 auto 6px;

    border:
        2px solid
        #111827;

    border-radius:50%;

    display:flex;

    align-items:center;

    justify-content:center;

    font-size:28px;

    font-weight:900;
}

.school-name{
    font-size:25px;

    font-weight:900;

    text-transform:uppercase;

    letter-spacing:.4px;
}

.school-address{
    font-size:12px;

    margin-top:5px;

    color:#374151;
}

.school-contact{
    font-size:11px;

    margin-top:3px;

    color:#4b5563;
}

.result-title{
    margin-top:12px;

    display:inline-block;

    padding:
        7px 22px;

    border:
        2px solid
        #111827;

    border-radius:5px;

    font-size:18px;

    font-weight:900;

    letter-spacing:.5px;
}

/*
|--------------------------------------------------------------------------
| EXAM INFO
|--------------------------------------------------------------------------
*/
.exam-info{
    margin-top:14px;

    display:grid;

    grid-template-columns:
        repeat(4,1fr);

    border:
        1px solid
        #9ca3af;
}

.exam-box{
    padding:8px;

    border-right:
        1px solid
        #9ca3af;

    text-align:center;
}

.exam-box:last-child{
    border-right:0;
}

.exam-label{
    font-size:9px;

    text-transform:uppercase;

    color:#6b7280;

    font-weight:700;
}

.exam-value{
    font-size:12px;

    font-weight:900;

    margin-top:3px;
}

/*
|--------------------------------------------------------------------------
| STUDENT INFO
|--------------------------------------------------------------------------
*/
.student-section{
    margin-top:15px;

    display:grid;

    grid-template-columns:
        1fr 105px;

    gap:15px;
}

.student-info{
    border:
        1px solid
        #9ca3af;

    padding:11px;
}

.student-row{
    display:grid;

    grid-template-columns:
        125px 1fr;

    padding:
        5px 0;

    border-bottom:
        1px dotted
        #d1d5db;

    font-size:12px;
}

.student-row:last-child{
    border-bottom:0;
}

.student-label{
    font-weight:800;
}

.student-value{
    font-weight:600;
}

.student-photo-box{
    border:
        1px solid
        #9ca3af;

    width:105px;
    height:125px;

    display:flex;

    align-items:center;

    justify-content:center;

    overflow:hidden;

    background:#f9fafb;
}

.student-photo{
    width:100%;
    height:100%;

    object-fit:cover;
}

.photo-placeholder{
    font-size:30px;

    color:#9ca3af;
}

/*
|--------------------------------------------------------------------------
| SUBJECT TABLE
|--------------------------------------------------------------------------
*/
.subject-title{
    margin-top:18px;

    font-size:14px;

    font-weight:900;
}

.result-table{
    width:100%;

    border-collapse:collapse;

    margin-top:7px;

    font-size:10.5px;
}

.result-table th,
.result-table td{
    border:
        1px solid
        #6b7280;

    padding:
        6px 5px;

    text-align:center;

    vertical-align:middle;
}

.result-table th{
    background:#f3f4f6;

    font-weight:900;
}

.result-table td.subject{
    text-align:left;

    font-weight:800;
}

.result-table .total{
    font-weight:900;
}

.result-table .fail{
    font-weight:900;
}

.result-table .absent{
    font-weight:900;
}

/*
|--------------------------------------------------------------------------
| SUMMARY
|--------------------------------------------------------------------------
*/
.summary{
    margin-top:16px;

    display:grid;

    grid-template-columns:
        1.5fr 1fr 1fr 1fr;

    gap:8px;
}

.summary-box{
    border:
        1px solid
        #6b7280;

    padding:10px;

    text-align:center;
}

.summary-label{
    font-size:9px;

    color:#6b7280;

    font-weight:800;

    text-transform:uppercase;
}

.summary-value{
    font-size:17px;

    font-weight:900;

    margin-top:4px;
}

.summary-box.status-pass
{
    background:#ecfdf5;
}

.summary-box.status-fail
{
    background:#fef2f2;
}

.summary-box.status-absent
{
    background:#fff7ed;
}

.summary-box.status-incomplete
{
    background:#fefce8;
}

/*
|--------------------------------------------------------------------------
| RESULT MESSAGE
|--------------------------------------------------------------------------
*/
.result-message{
    margin-top:12px;

    padding:9px 12px;

    border:
        1px solid
        #9ca3af;

    font-size:11px;

    line-height:1.5;
}

.failed{
    font-weight:800;
}

/*
|--------------------------------------------------------------------------
| SIGNATURE
|--------------------------------------------------------------------------
*/
.signatures{
    margin-top:55px;

    display:grid;

    grid-template-columns:
        repeat(3,1fr);

    gap:35px;

    text-align:center;
}

.signature-line{
    border-top:
        1px solid
        #111827;

    padding-top:7px;

    font-size:11px;

    font-weight:800;
}

/*
|--------------------------------------------------------------------------
| FOOTER
|--------------------------------------------------------------------------
*/
.footer{
    position:absolute;

    left:12mm;
    right:12mm;
    bottom:8mm;

    border-top:
        1px solid
        #d1d5db;

    padding-top:5px;

    display:flex;

    justify-content:space-between;

    font-size:8px;

    color:#6b7280;
}

/*
|--------------------------------------------------------------------------
| PRINT BUTTON
|--------------------------------------------------------------------------
*/
.print-bar{
    width:
        210mm;

    margin:
        15px auto;

    display:flex;

    justify-content:flex-end;

    gap:8px;
}

.print-btn{
    border:0;

    padding:
        10px 17px;

    border-radius:8px;

    background:#111827;

    color:#fff;

    cursor:pointer;

    font-weight:800;
}

.back-btn{
    background:#475569;
}

/*
|--------------------------------------------------------------------------
| PRINT
|--------------------------------------------------------------------------
*/
@media print{

    body{
        background:#fff;
    }

    .print-bar{
        display:none;
    }

    .page{
        margin:0;

        width:210mm;

        min-height:297mm;

        padding:12mm;

        box-shadow:none;
    }

    @page{
        size:A4;

        margin:0;
    }

}

/*
|--------------------------------------------------------------------------
| MOBILE PREVIEW
|--------------------------------------------------------------------------
*/
@media(max-width:800px){

    body{
        background:#fff;
    }

    .page{
        width:100%;

        min-height:auto;

        margin:0;

        padding:18px;
    }

    .print-bar{
        width:100%;

        padding:10px 15px;

        margin:0;
    }

    .exam-info{
        grid-template-columns:
            repeat(2,1fr);
    }

    .exam-box:nth-child(2){
        border-right:0;
    }

    .exam-box{
        border-bottom:
            1px solid
            #9ca3af;
    }

    .student-section{
        grid-template-columns:1fr;
    }

    .student-photo-box{
        margin:auto;
    }

    .summary{
        grid-template-columns:
            repeat(2,1fr);
    }

    .signatures{
        margin-top:35px;
    }

}

</style>

</head>

<body>


<!--
|--------------------------------------------------------------------------
| PRINT BAR
|--------------------------------------------------------------------------
-->

<div class="print-bar">

    <button
        class="print-btn back-btn"
        onclick="history.back()"
    >
        ← Back
    </button>

    <button
        class="print-btn"
        onclick="window.print()"
    >
        🖨️ Print Result
    </button>

</div>


<?php foreach ($results as $result): ?>

<?php

/*
|--------------------------------------------------------------------------
| SUBJECTS
|--------------------------------------------------------------------------
*/
$subjects =
    getStudentSubjects(
        $pdo,
        $exam_id,
        (int)$result["student_id"]
    );

/*
|--------------------------------------------------------------------------
| STATUS
|--------------------------------------------------------------------------
*/
$status =
    $result["result_status"];

$status_class =
    "status-" .
    strtolower($status);

/*
|--------------------------------------------------------------------------
| STATUS TEXT
|--------------------------------------------------------------------------
*/
$status_text = [

    "pass" =>
        "PASSED",

    "fail" =>
        "FAILED",

    "absent" =>
        "ABSENT",

    "incomplete" =>
        "INCOMPLETE"

][$status]
?? strtoupper($status);

/*
|--------------------------------------------------------------------------
| PHOTO
|--------------------------------------------------------------------------
*/
$student_photo = "";

if (!empty($result["photo"])) {

    $student_photo =
        "../uploads/students/" .
        $result["photo"];
}

?>

<div class="page">


    <!-- SCHOOL HEADER -->

    <div class="school-header">

        <?php if (!empty($logo_path)): ?>

            <img
                src="<?= e($logo_path) ?>"
                class="school-logo"
                alt="School Logo"
            >

        <?php else: ?>

            <div class="logo-placeholder">
                R
            </div>

        <?php endif; ?>


        <div class="school-name">

            <?= e($school_name) ?>

        </div>


        <?php if (!empty($school_address)): ?>

            <div class="school-address">

                <?= e($school_address) ?>

            </div>

        <?php endif; ?>


        <?php if (
            !empty($school_phone) ||
            !empty($school_email)
        ): ?>

            <div class="school-contact">

                <?php if (!empty($school_phone)): ?>

                    Phone:
                    <?= e($school_phone) ?>

                <?php endif; ?>


                <?php if (
                    !empty($school_phone) &&
                    !empty($school_email)
                ): ?>

                    &nbsp; | &nbsp;

                <?php endif; ?>


                <?php if (!empty($school_email)): ?>

                    Email:
                    <?= e($school_email) ?>

                <?php endif; ?>

            </div>

        <?php endif; ?>


        <div class="result-title">

            ACADEMIC RESULT SHEET

        </div>

    </div>


    <!-- EXAM INFORMATION -->

    <div class="exam-info">

        <div class="exam-box">

            <div class="exam-label">
                Examination
            </div>

            <div class="exam-value">

                <?= e($exam["name"]) ?>

            </div>

        </div>


        <div class="exam-box">

            <div class="exam-label">
                Class
            </div>

            <div class="exam-value">

                <?= e($exam["class_name"]) ?>

            </div>

        </div>


        <div class="exam-box">

            <div class="exam-label">
                Academic Year
            </div>

            <div class="exam-value">

                <?= e($exam["academic_year"]) ?>

            </div>

        </div>


        <div class="exam-box">

            <div class="exam-label">
                Exam Type
            </div>

            <div class="exam-value">

                <?= e(
                    examTypeLabel(
                        $exam["exam_type"]
                    )
                ) ?>

            </div>

        </div>

    </div>


    <!-- STUDENT INFORMATION -->

    <div class="student-section">


        <div class="student-info">


            <div class="student-row">

                <div class="student-label">
                    Student ID
                </div>

                <div class="student-value">

                    <?= e(
                        $result["student_code"]
                    ) ?>

                </div>

            </div>


            <div class="student-row">

                <div class="student-label">
                    Student Name
                </div>

                <div class="student-value">

                    <?= e(
                        $result["student_name"]
                    ) ?>

                </div>

            </div>


            <div class="student-row">

                <div class="student-label">
                    Father's Name
                </div>

                <div class="student-value">

                    <?= e(
                        $result["father_name"]
                    ) ?>

                </div>

            </div>


            <div class="student-row">

                <div class="student-label">
                    Mother's Name
                </div>

                <div class="student-value">

                    <?= e(
                        $result["mother_name"]
                    ) ?>

                </div>

            </div>


            <div class="student-row">

                <div class="student-label">
                    Class / Section
                </div>

                <div class="student-value">

                    <?= e(
                        $exam["class_name"]
                    ) ?>

                    <?php if (
                        !empty(
                            $result["section_name"]
                        )
                    ): ?>

                        /
                        <?= e(
                            $result["section_name"]
                        ) ?>

                    <?php endif; ?>

                </div>

            </div>


            <div class="student-row">

                <div class="student-label">
                    Roll
                </div>

                <div class="student-value">

                    <?= $result["roll"] !== null
                        ? e($result["roll"])
                        : "—" ?>

                </div>

            </div>


        </div>


        <div class="student-photo-box">

            <?php if (!empty($student_photo)): ?>

                <img
                    src="<?= e($student_photo) ?>"
                    class="student-photo"
                    alt="Student Photo"
                >

            <?php else: ?>

                <div class="photo-placeholder">
                    👤
                </div>

            <?php endif; ?>

        </div>


    </div>


    <!-- SUBJECT TABLE -->

    <div class="subject-title">

        Subject-wise Result

    </div>


    <table class="result-table">

        <thead>

            <tr>

                <th rowspan="2">
                    SL
                </th>

                <th rowspan="2">
                    Subject
                </th>

                <th rowspan="2">
                    Full
                </th>

                <th rowspan="2">
                    Pass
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

                <th rowspan="2">
                    Total
                </th>

                <th rowspan="2">
                    Grade
                </th>

                <th rowspan="2">
                    GPA
                </th>

                <th rowspan="2">
                    Status
                </th>

            </tr>

            <tr>

                <th colspan="3">
                    Marks
                </th>

            </tr>

        </thead>


        <tbody>

            <?php
            $sl = 1;
            ?>

            <?php foreach ($subjects as $subject): ?>

                <?php

                $full =
                    (float)$subject["full_marks"];

                $pass =
                    (float)$subject["pass_marks"];

                $cq =
                    $subject["student_cq"] !== null
                    ? (float)$subject["student_cq"]
                    : 0;

                $mcq =
                    $subject["student_mcq"] !== null
                    ? (float)$subject["student_mcq"]
                    : 0;

                $practical =
                    $subject["student_practical"] !== null
                    ? (float)$subject["student_practical"]
                    : 0;

                $total =
                    $subject["student_total"] !== null
                    ? (float)$subject["student_total"]
                    : 0;

                $absent =
                    (int)$subject["is_absent"] === 1;

                if ($absent) {

                    $subject_grade = "ABS";
                    $subject_gpa = "0.00";
                    $subject_status = "Absent";

                } elseif (
                    $subject["student_total"] === null
                ) {

                    $subject_grade = "—";
                    $subject_gpa = "—";
                    $subject_status = "Not Entered";

                } else {

                    $percentage =
                        $full > 0
                        ? ($total / $full) * 100
                        : 0;

                    [
                        $subject_grade,
                        $subject_gpa
                    ] =
                        gradePoint(
                            $percentage
                        );

                    $subject_status =
                        $total < $pass
                        ? "Fail"
                        : "Pass";
                }

                ?>

                <tr>

                    <td>
                        <?= $sl++ ?>
                    </td>


                    <td class="subject">

                        <?= e(
                            $subject["subject_name"]
                        ) ?>

                        <?php if (
                            !empty(
                                $subject["subject_code"]
                            )
                        ): ?>

                            <small>
                                (
                                <?= e(
                                    $subject["subject_code"]
                                ) ?>
                                )
                            </small>

                        <?php endif; ?>

                    </td>


                    <td>
                        <?= e($full) ?>
                    </td>


                    <td>
                        <?= e($pass) ?>
                    </td>


                    <td>
                        <?= $absent
                            ? "—"
                            : e($cq) ?>
                    </td>


                    <td>
                        <?= $absent
                            ? "—"
                            : e($mcq) ?>
                    </td>


                    <td>
                        <?= $absent
                            ? "—"
                            : e($practical) ?>
                    </td>


                    <td class="total">

                        <?= $absent
                            ? "—"
                            : e($total) ?>

                    </td>


                    <td
                        class="
                        <?= $subject_grade === "F"
                            ? "fail"
                            : "" ?>
                        "
                    >

                        <?= e(
                            $subject_grade
                        ) ?>

                    </td>


                    <td>

                        <?= e(
                            $subject_gpa
                        ) ?>

                    </td>


                    <td
                        class="
                        <?= $subject_status === "Fail"
                            ? "fail"
                            : "" ?>

                        <?= $subject_status === "Absent"
                            ? "absent"
                            : "" ?>
                        "
                    >

                        <?= e(
                            $subject_status
                        ) ?>

                    </td>

                </tr>

            <?php endforeach; ?>

        </tbody>

    </table>


    <!-- SUMMARY -->

    <div class="summary">


        <div class="summary-box">

            <div class="summary-label">
                Total Marks
            </div>

            <div class="summary-value">

                <?= e(
                    $result["obtained_marks"]
                ) ?>

                /

                <?= e(
                    $result["total_marks"]
                ) ?>

            </div>

        </div>


        <div class="summary-box">

            <div class="summary-label">
                Percentage
            </div>

            <div class="summary-value">

                <?= e(
                    number_format(
                        (float)$result["percentage"],
                        2
                    )
                ) ?>%

            </div>

        </div>


        <div class="summary-box">

            <div class="summary-label">
                GPA
            </div>

            <div class="summary-value">

                <?= e(
                    number_format(
                        (float)$result["gpa"],
                        2
                    )
                ) ?>

            </div>

        </div>


        <div
            class="
                summary-box
                <?= e($status_class) ?>
            "
        >

            <div class="summary-label">
                Result
            </div>

            <div class="summary-value">

                <?= e(
                    $status_text
                ) ?>

            </div>

        </div>


    </div>


    <!-- GRADE / MERIT -->

    <div class="result-message">

        <strong>
            Overall Grade:
        </strong>

        <?= e(
            $result["grade"]
        ) ?>

        &nbsp;&nbsp; | &nbsp;&nbsp;

        <strong>
            Merit Position:
        </strong>

        <?php if (
            $result["merit_position"] !== null
        ): ?>

            <?= e(
                $result["merit_position"]
            ) ?>

        <?php else: ?>

            N/A

        <?php endif; ?>


        <?php if (
            !empty(
                $result["failed_subjects"]
            )
        ): ?>

            <br>

            <span class="failed">

                Failed Subject(s):
                <?= e(
                    $result[
                        "failed_subjects"
                    ]
                ) ?>

            </span>

        <?php endif; ?>


        <?php if (
            $status === "pass"
        ): ?>

            <br>

            <strong>
                Result:
            </strong>

            The student has successfully
            passed the examination.

        <?php elseif (
            $status === "fail"
        ): ?>

            <br>

            <strong>
                Result:
            </strong>

            The student has failed in one
            or more subjects.

        <?php elseif (
            $status === "absent"
        ): ?>

            <br>

            <strong>
                Result:
            </strong>

            The student was absent from
            the examination.

        <?php else: ?>

            <br>

            <strong>
                Result:
            </strong>

            Result is incomplete.

        <?php endif; ?>

    </div>


    <!-- SIGNATURES -->

    <div class="signatures">

        <div>
            <div style="height:25px;"></div>

            <div class="signature-line">
                Class Teacher
            </div>
        </div>


        <div>
            <div style="height:25px;"></div>

            <div class="signature-line">
                Examination Committee
            </div>
        </div>


        <div>
            <div style="height:25px;"></div>

            <div class="signature-line">
                Head Teacher
            </div>
        </div>

    </div>


    <!-- FOOTER -->

    <div class="footer">

        <span>
            <?= e($school_name) ?>
        </span>

        <span>
            Academic Result Sheet
        </span>

        <span>
            Printed:
            <?= date("d M Y") ?>
        </span>

    </div>


</div>

<?php endforeach; ?>


</body>

</html>
```
