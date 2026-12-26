<?php

require_once "config/database.php";

$examId = (int)($_GET["exam_id"] ?? 0);
$studentId = (int)($_GET["student_id"] ?? 0);

if ($examId <= 0 || $studentId <= 0) {
    die("Invalid Result Request.");
}


/*
|--------------------------------------------------------------------------
| Student Result
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        r.*,

        s.student_id AS student_code,
        s.name AS student_name,
        s.photo,
        s.date_of_birth,
        s.gender,
        s.father_name,
        s.mother_name,

        se.roll,

        sec.name AS section_name,

        c.name AS class_name,

        e.name AS exam_name,
        e.exam_type,
        e.start_date,
        e.end_date,
        e.result_published AS exam_published

    FROM results r

    INNER JOIN students s
        ON s.id = r.student_id

    LEFT JOIN student_enrollments se
        ON se.id = r.enrollment_id

    LEFT JOIN sections sec
        ON sec.id = se.section_id

    LEFT JOIN classes c
        ON c.id = se.class_id

    INNER JOIN exams e
        ON e.id = r.exam_id

    WHERE
        r.exam_id = ?
        AND r.student_id = ?
        AND r.result_published = 1

    LIMIT 1
");

$stmt->execute([
    $examId,
    $studentId
]);

$result = $stmt->fetch(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| Result Not Found
|--------------------------------------------------------------------------
*/

if (!$result) {
    die("
        <!DOCTYPE html>
        <html lang='bn'>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
            <title>Result Not Found</title>
            <style>
                body{
                    margin:0;
                    min-height:100vh;
                    display:flex;
                    align-items:center;
                    justify-content:center;
                    background:#eef2f5;
                    font-family:Arial,'Noto Sans Bengali',sans-serif;
                }
                .box{
                    background:white;
                    padding:35px;
                    border-radius:15px;
                    text-align:center;
                    box-shadow:0 8px 30px rgba(0,0,0,.10);
                    max-width:400px;
                }
                h2{color:#c92a2a;}
                a{
                    display:inline-block;
                    margin-top:15px;
                    padding:10px 18px;
                    background:#087f5b;
                    color:white;
                    text-decoration:none;
                    border-radius:8px;
                }
            </style>
        </head>
        <body>
            <div class='box'>
                <h2>❌ Result পাওয়া যায়নি</h2>
                <p>এই Result এখনো Published হয়নি অথবা পাওয়া যাচ্ছে না।</p>
                <a href='result.php'>← Back to Result Search</a>
            </div>
        </body>
        </html>
    ");
}


/*
|--------------------------------------------------------------------------
| Subject-wise Marks
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        m.*,

        es.subject_id,
        es.full_marks,
        es.pass_marks,

        es.cq_marks AS cq_full,
        es.mcq_marks AS mcq_full,
        es.practical_marks AS practical_full,

        sub.name AS subject_name,
        sub.code AS subject_code

    FROM marks m

    INNER JOIN exam_subjects es
        ON es.id = m.exam_subject_id

    INNER JOIN subjects sub
        ON sub.id = es.subject_id

    WHERE
        m.exam_id = ?
        AND m.student_id = ?

    ORDER BY es.id ASC
");

$stmt->execute([
    $examId,
    $studentId
]);

$marks = $stmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| Result Status
|--------------------------------------------------------------------------
*/

$status = $result["result_status"] ?? "incomplete";

$statusText = "INCOMPLETE";
$statusClass = "incomplete";

if ($status === "pass") {
    $statusText = "PASS";
    $statusClass = "pass";
}

if ($status === "fail") {
    $statusText = "FAIL";
    $statusClass = "fail";
}

if ($status === "absent") {
    $statusText = "ABSENT";
    $statusClass = "absent";
}

?>

<!DOCTYPE html>

<html lang="bn">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>
    Result -
    <?= htmlspecialchars($result["student_name"]) ?>
</title>


<style>

* {
    box-sizing: border-box;
}

body {

    margin: 0;

    background: #eef2f5;

    font-family:
        Arial,
        "Noto Sans Bengali",
        sans-serif;

    color: #1f2937;
}


/* Toolbar */

.toolbar {

    width: 210mm;

    max-width: calc(100% - 30px);

    margin: 20px auto 10px;

    display: flex;

    justify-content: space-between;

    gap: 10px;
}

.toolbar a,
.toolbar button {

    border: none;

    text-decoration: none;

    padding: 10px 16px;

    border-radius: 8px;

    font-weight: bold;

    cursor: pointer;

    font-size: 14px;
}

.back-btn {

    background: #e5e7eb;

    color: #374151;
}

.print-btn {

    background: #087f5b;

    color: white;
}


/* A4 */

.sheet {

    width: 210mm;

    min-height: 297mm;

    margin: 0 auto 30px;

    background: white;

    padding: 14mm;

    box-shadow:
        0 8px 35px rgba(0,0,0,.12);
}


/* School Header */

.school-header {

    text-align: center;

    border-bottom: 3px solid #087f5b;

    padding-bottom: 15px;

    margin-bottom: 18px;
}

.school-header h1 {

    margin: 0;

    font-size: 27px;

    color: #087f5b;

    letter-spacing: .5px;
}

.school-header p {

    margin: 6px 0 0;

    color: #6b7280;

    font-size: 13px;
}

.school-header h2 {

    margin: 12px 0 0;

    font-size: 19px;

    text-transform: uppercase;

    letter-spacing: 1px;
}


/* Student Info */

.student-area {

    display: flex;

    justify-content: space-between;

    gap: 20px;

    margin-bottom: 18px;
}

.student-info {

    flex: 1;
}

.info-grid {

    display: grid;

    grid-template-columns:
        120px 1fr;

    gap: 8px 10px;

    font-size: 13px;
}

.info-label {

    font-weight: bold;

    color: #4b5563;
}

.student-photo-box {

    width: 90px;

    text-align: center;
}

.student-photo {

    width: 85px;

    height: 100px;

    object-fit: cover;

    border: 2px solid #d1d5db;

    border-radius: 5px;
}

.no-photo {

    width: 85px;

    height: 100px;

    display: flex;

    align-items: center;

    justify-content: center;

    border: 2px solid #d1d5db;

    color: #9ca3af;

    font-size: 30px;
}


/* Exam Info */

.exam-info {

    background: #f3faf7;

    border: 1px solid #d7eee5;

    border-radius: 8px;

    padding: 12px;

    margin-bottom: 18px;

    display: flex;

    justify-content: space-between;

    gap: 15px;

    font-size: 13px;
}

.exam-info strong {

    color: #087f5b;
}


/* Marks */

.marks-wrapper {

    overflow-x: auto;
}

.marks-table {

    width: 100%;

    border-collapse: collapse;

    margin-top: 10px;

    font-size: 12px;
}

.marks-table th,
.marks-table td {

    border: 1px solid #cfd5da;

    padding: 8px 5px;

    text-align: center;
}

.marks-table th {

    background: #087f5b;

    color: white;

    font-weight: bold;
}

.marks-table td:first-child {

    text-align: left;

    padding-left: 8px;
}

.subject-code {

    color: #6b7280;

    font-size: 10px;
}


/* Failed */

.failed {

    color: #c92a2a;

    font-weight: bold;
}

.absent {

    color: #d9480f;

    font-weight: bold;
}

.passed {

    color: #087f5b;

    font-weight: bold;
}


/* Summary */

.summary-title {

    margin-top: 22px;

    margin-bottom: 10px;

    color: #087f5b;

    font-size: 16px;
}

.summary {

    display: grid;

    grid-template-columns:
        repeat(5, 1fr);

    gap: 8px;
}

.summary-box {

    border: 1px solid #dce3e8;

    border-radius: 7px;

    padding: 10px;

    text-align: center;

    background: #fafafa;
}

.summary-box strong {

    display: block;

    font-size: 18px;

    color: #087f5b;

    margin-bottom: 4px;
}

.summary-box span {

    font-size: 10px;

    color: #6b7280;
}


/* Status */

.final-status {

    margin-top: 18px;

    text-align: center;

    padding: 12px;

    border-radius: 8px;

    font-size: 20px;

    font-weight: bold;

    letter-spacing: 2px;
}

.final-status.pass {

    background: #e7f5ef;

    color: #087f5b;

    border: 1px solid #b7e4cf;
}

.final-status.fail {

    background: #fff0f0;

    color: #c92a2a;

    border: 1px solid #ffc9c9;
}

.final-status.absent {

    background: #fff4e6;

    color: #d9480f;

    border: 1px solid #ffd8a8;
}

.final-status.incomplete {

    background: #e7f0ff;

    color: #1864ab;

    border: 1px solid #bac8ff;
}


/* Failed Subjects */

.failed-subjects {

    margin-top: 12px;

    padding: 10px;

    background: #fff5f5;

    border-left: 4px solid #c92a2a;

    font-size: 12px;
}


/* Footer */

.result-footer {

    margin-top: 45px;

    display: flex;

    justify-content: space-between;

    align-items: end;

    font-size: 11px;

    color: #6b7280;
}

.signature {

    width: 150px;

    text-align: center;

    border-top: 1px solid #333;

    padding-top: 5px;

    color: #374151;
}


/* Mobile */

@media(max-width: 800px) {

    .toolbar {

        width: auto;

        max-width: none;

        margin: 10px;

    }

    .sheet {

        width: 100%;

        min-height: auto;

        margin: 0;

        padding: 20px;

        box-shadow: none;
    }

    .student-area {

        flex-direction: column;
    }

    .student-photo-box {

        order: -1;

        align-self: center;
    }

    .summary {

        grid-template-columns:
            repeat(2, 1fr);
    }

    .marks-table {

        min-width: 650px;
    }

}


/* Print */

@media print {

    body {

        background: white;
    }

    .toolbar {

        display: none;
    }

    .sheet {

        width: 210mm;

        min-height: 297mm;

        margin: 0;

        padding: 12mm;

        box-shadow: none;
    }

    @page {

        size: A4;

        margin: 0;
    }

}

</style>

</head>


<body>


<!-- Toolbar -->

<div class="toolbar">

<a
    href="result.php?search=<?= urlencode($result["student_code"]) ?>"
    class="back-btn"
>
    ← Back to Results
</a>

<a
    href="result_print.php?exam_id=<?= (int)$examId ?>&student_id=<?= (int)$studentId ?>"
    class="top-btn print-btn"
>
    🖨️ Print Result
</a>
</div>


<!-- A4 Sheet -->

<div class="sheet">


<!-- School Header -->

<div class="school-header">

<h1>
    🏫 RANIGONJ HIGH SCHOOL
</h1>

<p>
    Academic Result & Marksheet
</p>

<h2>
    <?= htmlspecialchars($result["exam_name"]) ?>
</h2>

</div>


<!-- Student Information -->

<div class="student-area">


<div class="student-info">

<div class="info-grid">

<div class="info-label">
    Student Name
</div>

<div>
    : <?= htmlspecialchars($result["student_name"]) ?>
</div>


<div class="info-label">
    Student ID
</div>

<div>
    : <?= htmlspecialchars($result["student_code"]) ?>
</div>


<div class="info-label">
    Roll
</div>

<div>
    : <?= htmlspecialchars($result["roll"] ?? "—") ?>
</div>


<div class="info-label">
    Class
</div>

<div>
    : <?= htmlspecialchars($result["class_name"] ?? "—") ?>
</div>


<div class="info-label">
    Section
</div>

<div>
    : <?= htmlspecialchars($result["section_name"] ?? "—") ?>
</div>


<div class="info-label">
    Father's Name
</div>

<div>
    : <?= htmlspecialchars($result["father_name"] ?? "—") ?>
</div>

</div>

</div>


<div class="student-photo-box">

<?php if (!empty($result["photo"])): ?>

<img
    src="uploads/students/<?= htmlspecialchars($result["photo"]) ?>"
    class="student-photo"
>

<?php else: ?>

<div class="no-photo">
    👤
</div>

<?php endif; ?>

</div>


</div>


<!-- Exam Information -->

<div class="exam-info">

<div>

<strong>
    Examination:
</strong>

<?= htmlspecialchars($result["exam_name"]) ?>

</div>

<div>

<strong>
    Type:
</strong>

<?= htmlspecialchars($result["exam_type"]) ?>

</div>

<div>

<strong>
    Date:
</strong>

<?= htmlspecialchars($result["start_date"]) ?>

</div>

</div>


<!-- Marks -->

<h3 class="summary-title">
    📚 Subject-wise Marks
</h3>


<div class="marks-wrapper">

<table class="marks-table">

<thead>

<tr>

<th>SL</th>

<th>Subject</th>

<th>CQ</th>

<th>MCQ</th>

<th>Practical</th>

<th>Total</th>

<th>Pass Mark</th>

<th>Status</th>

</tr>

</thead>


<tbody>

<?php

$sl = 1;

foreach ($marks as $mark):

$isAbsent =
    (int)$mark["is_absent"] === 1;

$isPass =
    !$isAbsent &&
    (float)$mark["total_marks"]
    >=
    (float)$mark["pass_marks"];

?>

<tr>

<td>
    <?= $sl++ ?>
</td>


<td>

<strong>
    <?= htmlspecialchars($mark["subject_name"]) ?>
</strong>

<?php if (!empty($mark["subject_code"])): ?>

<br>

<span class="subject-code">

<?= htmlspecialchars($mark["subject_code"]) ?>

</span>

<?php endif; ?>

</td>


<td>

<?php if ((float)$mark["cq_full"] > 0): ?>

<?= htmlspecialchars($mark["cq_marks"]) ?>
/
<?= htmlspecialchars($mark["cq_full"]) ?>

<?php else: ?>

—

<?php endif; ?>

</td>


<td>

<?php if ((float)$mark["mcq_full"] > 0): ?>

<?= htmlspecialchars($mark["mcq_marks"]) ?>
/
<?= htmlspecialchars($mark["mcq_full"]) ?>

<?php else: ?>

—

<?php endif; ?>

</td>


<td>

<?php if ((float)$mark["practical_full"] > 0): ?>

<?= htmlspecialchars($mark["practical_marks"]) ?>
/
<?= htmlspecialchars($mark["practical_full"]) ?>

<?php else: ?>

—

<?php endif; ?>

</td>


<td>

<strong>
    <?= htmlspecialchars($mark["total_marks"]) ?>
</strong>

</td>


<td>

<?= htmlspecialchars($mark["pass_marks"]) ?>

</td>


<td>

<?php if ($isAbsent): ?>

<span class="absent">
    ABSENT
</span>

<?php elseif ($isPass): ?>

<span class="passed">
    PASS
</span>

<?php else: ?>

<span class="failed">
    FAIL
</span>

<?php endif; ?>

</td>

</tr>

<?php endforeach; ?>

</tbody>

</table>

</div>


<!-- Summary -->

<h3 class="summary-title">
    🏆 Result Summary
</h3>


<div class="summary">


<div class="summary-box">

<strong>
    <?= htmlspecialchars($result["total_marks"]) ?>
</strong>

<span>
    Full Marks
</span>

</div>


<div class="summary-box">

<strong>
    <?= htmlspecialchars($result["obtained_marks"]) ?>
</strong>

<span>
    Obtained Marks
</span>

</div>


<div class="summary-box">

<strong>
    <?= htmlspecialchars($result["percentage"]) ?>%
</strong>

<span>
    Percentage
</span>

</div>


<div class="summary-box">

<strong>
    <?= htmlspecialchars($result["gpa"]) ?>
</strong>

<span>
    GPA
</span>

</div>


<div class="summary-box">

<strong>

<?php if (!empty($result["merit_position"])): ?>

<?= htmlspecialchars($result["merit_position"]) ?>

<?php else: ?>

—

<?php endif; ?>

</strong>

<span>
    Merit Position
</span>

</div>


</div>


<!-- Final Status -->

<div class="final-status <?= $statusClass ?>">

<?= $statusText ?>

<?php if ($status === "pass"): ?>

&nbsp; 🎉

<?php elseif ($status === "fail"): ?>

&nbsp; ❌

<?php endif; ?>

</div>


<!-- Failed Subjects -->

<?php if (!empty($result["failed_subjects"])): ?>

<div class="failed-subjects">

<strong>
    ❌ Failed Subject:
</strong>

<?= htmlspecialchars($result["failed_subjects"]) ?>

</div>

<?php endif; ?>


<!-- Footer -->

<div class="result-footer">


<div>

Generated:

<?php

if (!empty($result["generated_at"])) {

    echo date(
        "d M Y",
        strtotime($result["generated_at"])
    );

} else {

    echo date("d M Y");

}

?>

</div>


<div class="signature">

Class Teacher

</div>


<div class="signature">

Head Teacher

</div>


</div>


</div>


</body>

</html>