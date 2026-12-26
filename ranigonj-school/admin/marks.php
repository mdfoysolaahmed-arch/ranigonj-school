<?php

session_start();
require_once "../config/database.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$message = "";
$error = "";

/*
|--------------------------------------------------------------------------
| Selected Filters
|--------------------------------------------------------------------------
*/

$examId    = (int)($_GET["exam_id"] ?? $_POST["exam_id"] ?? 0);
$sectionId = (int)($_GET["section_id"] ?? $_POST["section_id"] ?? 0);
$examSubjectId = (int)($_GET["exam_subject_id"] ?? $_POST["exam_subject_id"] ?? 0);


/*
|--------------------------------------------------------------------------
| Save Marks
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["save_marks"])) {

    $examId = (int)($_POST["exam_id"] ?? 0);
    $sectionId = (int)($_POST["section_id"] ?? 0);
    $examSubjectId = (int)($_POST["exam_subject_id"] ?? 0);

    $studentIds = $_POST["student_id"] ?? [];
    $cqMarks = $_POST["cq_marks"] ?? [];
    $mcqMarks = $_POST["mcq_marks"] ?? [];
    $practicalMarks = $_POST["practical_marks"] ?? [];
    $absent = $_POST["absent"] ?? [];
    $remarks = $_POST["remarks"] ?? [];

    try {

        /*
        |--------------------------------------------------------------------------
        | Get Exam Subject
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT
                es.*,
                e.class_id,
                s.name AS subject_name
            FROM exam_subjects es
            INNER JOIN exams e
                ON e.id = es.exam_id
            INNER JOIN subjects s
                ON s.id = es.subject_id
            WHERE es.id = ?
            AND es.exam_id = ?
            AND es.status = 'active'
            LIMIT 1
        ");

        $stmt->execute([
            $examSubjectId,
            $examId
        ]);

        $examSubject = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$examSubject) {
            throw new Exception("Invalid Exam Subject.");
        }


        /*
        |--------------------------------------------------------------------------
        | Marks Limits
        |--------------------------------------------------------------------------
        */

        $maxCQ = (float)$examSubject["cq_marks"];
        $maxMCQ = (float)$examSubject["mcq_marks"];
        $maxPractical = (float)$examSubject["practical_marks"];

        $fullMarks = (float)$examSubject["full_marks"];


        /*
        |--------------------------------------------------------------------------
        | Save Each Student
        |--------------------------------------------------------------------------
        */

        $pdo->beginTransaction();

        $checkStmt = $pdo->prepare("
            SELECT id
            FROM marks
            WHERE exam_id = ?
            AND exam_subject_id = ?
            AND student_id = ?
            LIMIT 1
        ");

        $insertStmt = $pdo->prepare("
            INSERT INTO marks
            (
                exam_id,
                exam_subject_id,
                student_id,
                enrollment_id,
                cq_marks,
                mcq_marks,
                practical_marks,
                total_marks,
                is_absent,
                remarks,
                entered_by,
                created_at,
                updated_at
            )
            VALUES
            (
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                NOW(),
                NOW()
            )
        ");

        $updateStmt = $pdo->prepare("
            UPDATE marks
            SET
                enrollment_id = ?,
                cq_marks = ?,
                mcq_marks = ?,
                practical_marks = ?,
                total_marks = ?,
                is_absent = ?,
                remarks = ?,
                entered_by = ?,
                updated_at = NOW()
            WHERE id = ?
        ");


        foreach ($studentIds as $studentId) {

            $studentId = (int)$studentId;

            if ($studentId <= 0) {
                continue;
            }


            /*
            |--------------------------------------------------------------------------
            | Absent
            |--------------------------------------------------------------------------
            */

            $isAbsent = isset($absent[$studentId]) ? 1 : 0;


            /*
            |--------------------------------------------------------------------------
            | Enrollment ID
            |--------------------------------------------------------------------------
            */

            $enrollmentStmt = $pdo->prepare("
                SELECT id
                FROM student_enrollments
                WHERE student_id = ?
                AND class_id = ?
                AND status = 'active'
                ORDER BY id DESC
                LIMIT 1
            ");

            $enrollmentStmt->execute([
                $studentId,
                $examSubject["class_id"]
            ]);

            $enrollment = $enrollmentStmt->fetch(PDO::FETCH_ASSOC);

            $enrollmentId = $enrollment
                ? (int)$enrollment["id"]
                : null;


            /*
            |--------------------------------------------------------------------------
            | Marks
            |--------------------------------------------------------------------------
            */

            if ($isAbsent) {

                $cq = 0;
                $mcq = 0;
                $practical = 0;
                $total = 0;

            } else {

                $cq = isset($cqMarks[$studentId])
                    ? (float)$cqMarks[$studentId]
                    : 0;

                $mcq = isset($mcqMarks[$studentId])
                    ? (float)$mcqMarks[$studentId]
                    : 0;

                $practical = isset($practicalMarks[$studentId])
                    ? (float)$practicalMarks[$studentId]
                    : 0;


                /*
                |--------------------------------------------------------------------------
                | Validate Marks
                |--------------------------------------------------------------------------
                */

                if ($cq < 0 || $cq > $maxCQ) {
                    throw new Exception(
                        "CQ marks সঠিক নয়। Maximum: " . $maxCQ
                    );
                }

                if ($mcq < 0 || $mcq > $maxMCQ) {
                    throw new Exception(
                        "MCQ marks সঠিক নয়। Maximum: " . $maxMCQ
                    );
                }

                if ($practical < 0 || $practical > $maxPractical) {
                    throw new Exception(
                        "Practical marks সঠিক নয়। Maximum: " . $maxPractical
                    );
                }

                $total = $cq + $mcq + $practical;


                if ($total > $fullMarks) {
                    throw new Exception(
                        "Total marks Full Marks-এর বেশি হতে পারবে না।"
                    );
                }
            }


            $studentRemarks = trim(
                $remarks[$studentId] ?? ""
            );


            /*
            |--------------------------------------------------------------------------
            | Check Existing Mark
            |--------------------------------------------------------------------------
            */

            $checkStmt->execute([
                $examId,
                $examSubjectId,
                $studentId
            ]);

            $existing = $checkStmt->fetch(PDO::FETCH_ASSOC);


            if ($existing) {

                $updateStmt->execute([
                    $enrollmentId,
                    $cq,
                    $mcq,
                    $practical,
                    $total,
                    $isAbsent,
                    $studentRemarks,
                    $_SESSION["user_id"],
                    $existing["id"]
                ]);

            } else {

                $insertStmt->execute([
                    $examId,
                    $examSubjectId,
                    $studentId,
                    $enrollmentId,
                    $cq,
                    $mcq,
                    $practical,
                    $total,
                    $isAbsent,
                    $studentRemarks,
                    $_SESSION["user_id"]
                ]);
            }
        }


        $pdo->commit();

        $message = "সব Student-এর Marks সফলভাবে Save হয়েছে।";

    } catch (Exception $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $error = $e->getMessage();
    }
}


/*
|--------------------------------------------------------------------------
| Active Exams
|--------------------------------------------------------------------------
*/

$exams = $pdo->query("
    SELECT
        e.id,
        e.name,
        e.class_id,
        e.start_date,
        c.name AS class_name
    FROM exams e
    INNER JOIN classes c
        ON c.id = e.class_id
    WHERE e.status = 'active'
    ORDER BY e.id DESC
")->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| Selected Exam Information
|--------------------------------------------------------------------------
*/

$selectedExam = null;

if ($examId > 0) {

    $stmt = $pdo->prepare("
        SELECT
            e.*,
            c.name AS class_name
        FROM exams e
        INNER JOIN classes c
            ON c.id = e.class_id
        WHERE e.id = ?
        LIMIT 1
    ");

    $stmt->execute([$examId]);

    $selectedExam = $stmt->fetch(PDO::FETCH_ASSOC);
}


/*
|--------------------------------------------------------------------------
| Sections
|--------------------------------------------------------------------------
*/

$sections = [];

if ($selectedExam) {

    $stmt = $pdo->prepare("
        SELECT
            id,
            name
        FROM sections
        WHERE class_id = ?
        AND status = 'active'
        ORDER BY id ASC
    ");

    $stmt->execute([
        $selectedExam["class_id"]
    ]);

    $sections = $stmt->fetchAll(PDO::FETCH_ASSOC);
}


/*
|--------------------------------------------------------------------------
| Exam Subjects
|--------------------------------------------------------------------------
*/

$examSubjects = [];

if ($selectedExam) {

    $stmt = $pdo->prepare("
        SELECT
            es.id,
            es.subject_id,
            es.full_marks,
            es.pass_marks,
            es.cq_marks,
            es.mcq_marks,
            es.practical_marks,
            s.name AS subject_name,
            s.code
        FROM exam_subjects es
        INNER JOIN subjects s
            ON s.id = es.subject_id
        WHERE es.exam_id = ?
        AND es.status = 'active'
        ORDER BY s.id ASC
    ");

    $stmt->execute([
        $examId
    ]);

    $examSubjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
}


/*
|--------------------------------------------------------------------------
| Selected Exam Subject
|--------------------------------------------------------------------------
*/

$selectedExamSubject = null;

if ($examSubjectId > 0 && $examId > 0) {

    $stmt = $pdo->prepare("
        SELECT
            es.*,
            s.name AS subject_name,
            s.code
        FROM exam_subjects es
        INNER JOIN subjects s
            ON s.id = es.subject_id
        WHERE es.id = ?
        AND es.exam_id = ?
        AND es.status = 'active'
        LIMIT 1
    ");

    $stmt->execute([
        $examSubjectId,
        $examId
    ]);

    $selectedExamSubject =
        $stmt->fetch(PDO::FETCH_ASSOC);
}


/*
|--------------------------------------------------------------------------
| Students
|--------------------------------------------------------------------------
*/

$students = [];

if (
    $selectedExam &&
    $selectedExamSubject &&
    $sectionId > 0
) {

    $stmt = $pdo->prepare("
        SELECT
            s.id,
            s.student_id,
            s.name,
            s.photo,
            se.id AS enrollment_id,
            se.roll
        FROM students s

        INNER JOIN student_enrollments se
            ON se.student_id = s.id

        WHERE
            se.class_id = ?
            AND se.section_id = ?
            AND se.status = 'active'
            AND s.status = 'active'

        ORDER BY
            CAST(se.roll AS UNSIGNED) ASC,
            s.name ASC
    ");

    $stmt->execute([
        $selectedExam["class_id"],
        $sectionId
    ]);

    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);


    /*
    |--------------------------------------------------------------------------
    | Existing Marks
    |--------------------------------------------------------------------------
    */

    if (count($students) > 0) {

        $markStmt = $pdo->prepare("
            SELECT
                student_id,
                cq_marks,
                mcq_marks,
                practical_marks,
                total_marks,
                is_absent,
                remarks
            FROM marks
            WHERE exam_id = ?
            AND exam_subject_id = ?
        ");

        $markStmt->execute([
            $examId,
            $examSubjectId
        ]);

        $savedMarks = [];

        while ($mark = $markStmt->fetch(PDO::FETCH_ASSOC)) {

            $savedMarks[
                (int)$mark["student_id"]
            ] = $mark;
        }

    } else {

        $savedMarks = [];
    }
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

<title>Marks Entry | Ranigonj High School</title>


<style>

* {
    box-sizing: border-box;
}

body {

    margin: 0;

    font-family:
        Arial,
        "Noto Sans Bengali",
        sans-serif;

    background:
        linear-gradient(
            135deg,
            #eefbf5,
            #f4f7fb
        );

    color: #17202a;
}


/* Header */

.header {

    background:
        linear-gradient(
            135deg,
            #087f5b,
            #056344
        );

    color: white;

    padding: 18px 25px;

    display: flex;

    justify-content: space-between;

    align-items: center;

    box-shadow:
        0 4px 15px rgba(0,0,0,.12);
}

.header-title {

    display: flex;

    align-items: center;

    gap: 10px;
}

.header-title strong {

    font-size: 18px;
}

.header a {

    color: white;

    text-decoration: none;

    background:
        rgba(255,255,255,.15);

    padding: 9px 14px;

    border-radius: 8px;
}


/* Container */

.container {

    max-width: 1350px;

    margin: auto;

    padding: 25px;
}


/* Page Title */

.page-title {

    margin-bottom: 20px;
}

.page-title h2 {

    margin: 0 0 6px;

    font-size: 27px;
}

.page-title p {

    margin: 0;

    color: #6c757d;
}


/* Message */

.message {

    background: #e6f7ee;

    color: #087f5b;

    border-left: 5px solid #087f5b;

    padding: 14px;

    border-radius: 8px;

    margin-bottom: 18px;
}

.error {

    background: #fff0f0;

    color: #c92a2a;

    border-left: 5px solid #c92a2a;

    padding: 14px;

    border-radius: 8px;

    margin-bottom: 18px;
}


/* Filter Card */

.filter-card {

    background: white;

    border-radius: 16px;

    padding: 22px;

    box-shadow:
        0 6px 25px rgba(0,0,0,.06);

    margin-bottom: 22px;
}

.filter-grid {

    display: grid;

    grid-template-columns:
        repeat(3, 1fr);

    gap: 15px;
}

.field label {

    display: block;

    font-size: 13px;

    font-weight: bold;

    color: #495057;

    margin-bottom: 7px;
}

.field select {

    width: 100%;

    padding: 12px;

    border: 1px solid #dfe3e6;

    border-radius: 9px;

    background: white;

    font-size: 14px;

    cursor: pointer;
}

.field select:focus {

    outline: none;

    border-color: #087f5b;

    box-shadow:
        0 0 0 3px rgba(8,127,91,.08);
}


/* Filter Button */

.filter-btn {

    margin-top: 18px;

    border: none;

    background:
        linear-gradient(
            135deg,
            #087f5b,
            #0ca678
        );

    color: white;

    padding: 12px 22px;

    border-radius: 9px;

    cursor: pointer;

    font-size: 15px;

    font-weight: bold;
}


/* Exam Info */

.exam-info {

    display: flex;

    align-items: center;

    justify-content: space-between;

    gap: 15px;

    flex-wrap: wrap;

    background:
        linear-gradient(
            135deg,
            #087f5b,
            #099268
        );

    color: white;

    padding: 20px;

    border-radius: 15px;

    margin-bottom: 20px;

    box-shadow:
        0 8px 25px rgba(8,127,91,.18);
}

.exam-info h3 {

    margin: 0 0 5px;
}

.exam-info p {

    margin: 0;

    opacity: .9;
}

.subject-info {

    text-align: right;
}

.subject-name {

    font-size: 21px;

    font-weight: bold;
}

.marks-limit {

    font-size: 13px;

    opacity: .9;
}


/* Table Card */

.table-card {

    background: white;

    border-radius: 16px;

    overflow: hidden;

    box-shadow:
        0 6px 25px rgba(0,0,0,.06);
}

.table-header {

    padding: 18px 20px;

    display: flex;

    justify-content: space-between;

    align-items: center;

    gap: 10px;

    flex-wrap: wrap;

    border-bottom: 1px solid #eee;
}

.table-header h3 {

    margin: 0;
}

.student-count {

    background: #e7f5ef;

    color: #087f5b;

    padding: 6px 11px;

    border-radius: 20px;

    font-size: 13px;

    font-weight: bold;
}


/* Table */

.table-wrapper {

    overflow-x: auto;
}

table {

    width: 100%;

    border-collapse: collapse;

    min-width: 850px;
}

thead th {

    background: #f7faf9;

    color: #495057;

    font-size: 13px;

    padding: 14px 12px;

    text-align: center;

    border-bottom: 1px solid #e9ecef;

    white-space: nowrap;
}

tbody td {

    padding: 11px 10px;

    border-bottom: 1px solid #f0f0f0;

    text-align: center;

    vertical-align: middle;
}

tbody tr:hover {

    background: #fbfefc;
}


/* Student */

.student-cell {

    display: flex;

    align-items: center;

    gap: 10px;

    text-align: left;
}

.student-photo {

    width: 40px;

    height: 40px;

    border-radius: 50%;

    object-fit: cover;

    background: #e9ecef;
}

.student-name {

    font-weight: bold;

    color: #212529;
}

.student-id {

    font-size: 11px;

    color: #868e96;
}


/* Roll */

.roll {

    display: inline-flex;

    align-items: center;

    justify-content: center;

    width: 35px;

    height: 35px;

    border-radius: 50%;

    background: #e7f5ef;

    color: #087f5b;

    font-weight: bold;
}


/* Marks Input */

.mark-input {

    width: 80px;

    padding: 10px;

    text-align: center;

    border: 1px solid #dfe3e6;

    border-radius: 8px;

    font-size: 14px;

    font-weight: bold;
}

.mark-input:focus {

    outline: none;

    border-color: #087f5b;

    box-shadow:
        0 0 0 3px rgba(8,127,91,.08);
}

.mark-input:disabled {

    background: #f1f3f5;

    color: #adb5bd;
}


/* Total */

.total-mark {

    display: inline-flex;

    align-items: center;

    justify-content: center;

    min-width: 60px;

    padding: 8px 10px;

    background: #e7f5ef;

    color: #087f5b;

    border-radius: 8px;

    font-weight: bold;
}


/* Absent */

.absent-box {

    width: 18px;

    height: 18px;

    cursor: pointer;

    accent-color: #c92a2a;
}


/* Remarks */

.remarks {

    width: 120px;

    padding: 8px;

    border: 1px solid #ddd;

    border-radius: 7px;
}


/* Save Area */

.save-area {

    padding: 18px 20px;

    display: flex;

    justify-content: flex-end;

    border-top: 1px solid #eee;

    background: #fbfcfc;
}

.save-btn {

    border: none;

    background:
        linear-gradient(
            135deg,
            #087f5b,
            #099268
        );

    color: white;

    padding: 13px 25px;

    border-radius: 9px;

    cursor: pointer;

    font-size: 15px;

    font-weight: bold;

    box-shadow:
        0 5px 15px rgba(8,127,91,.2);
}

.save-btn:hover {

    transform: translateY(-1px);
}


/* Empty */

.empty {

    text-align: center;

    padding: 55px 20px;

    color: #868e96;
}

.empty-icon {

    font-size: 45px;

    margin-bottom: 10px;
}


/* Responsive */

@media(max-width:850px) {

    .filter-grid {

        grid-template-columns:
            1fr 1fr;
    }

}

@media(max-width:600px) {

    .container {

        padding: 14px;
    }

    .filter-grid {

        grid-template-columns: 1fr;
    }

    .header {

        padding: 15px;
    }

    .header-title strong {

        font-size: 15px;
    }

    .page-title h2 {

        font-size: 22px;
    }

    .subject-info {

        text-align: left;
    }

}

</style>

</head>


<body>


<header class="header">

    <div class="header-title">

        <span>🏫</span>

        <strong>
            Ranigonj High School
        </strong>

    </div>

    <a href="dashboard.php">
        ← Dashboard
    </a>

</header>


<div class="container">


<div class="page-title">

    <h2>
        📝 Marks Entry
    </h2>

    <p>
        Student-এর পরীক্ষার নম্বর সহজে সংরক্ষণ করুন
    </p>

</div>


<?php if ($message): ?>

<div class="message">

    ✅ <?= htmlspecialchars($message) ?>

</div>

<?php endif; ?>


<?php if ($error): ?>

<div class="error">

    ❌ <?= htmlspecialchars($error) ?>

</div>

<?php endif; ?>


<!-- Filter -->

<div class="filter-card">

<form method="GET">


<div class="filter-grid">


<!-- Exam -->

<div class="field">

<label>
    📝 Exam
</label>

<select
    name="exam_id"
    onchange="this.form.submit()"
    required
>

<option value="">
    Select Exam
</option>

<?php foreach ($exams as $exam): ?>

<option
    value="<?= (int)$exam["id"] ?>"
    <?= $examId == $exam["id"] ? "selected" : "" ?>
>

<?= htmlspecialchars(
    $exam["name"]
) ?>

 — <?= htmlspecialchars(
    $exam["class_name"]
) ?>

</option>

<?php endforeach; ?>

</select>

</div>


<!-- Section -->

<div class="field">

<label>
    🏫 Section
</label>

<select
    name="section_id"
    required
>

<option value="">
    Select Section
</option>

<?php foreach ($sections as $section): ?>

<option
    value="<?= (int)$section["id"] ?>"
    <?= $sectionId == $section["id"] ? "selected" : "" ?>
>

<?= htmlspecialchars(
    $section["name"]
) ?>

</option>

<?php endforeach; ?>

</select>

</div>


<!-- Subject -->

<div class="field">

<label>
    📚 Subject
</label>

<select
    name="exam_subject_id"
    required
>

<option value="">
    Select Subject
</option>

<?php foreach ($examSubjects as $subject): ?>

<option
    value="<?= (int)$subject["id"] ?>"
    <?= $examSubjectId == $subject["id"] ? "selected" : "" ?>
>

<?= htmlspecialchars(
    $subject["subject_name"]
) ?>

<?php if (!empty($subject["code"])): ?>

 — <?= htmlspecialchars(
    $subject["code"]
) ?>

<?php endif; ?>

</option>

<?php endforeach; ?>

</select>

</div>


</div>


<button
    type="submit"
    class="filter-btn"
>
    🔍 Load Students
</button>


</form>

</div>


<?php if ($selectedExam && $selectedExamSubject): ?>


<!-- Exam Information -->

<div class="exam-info">

    <div>

        <h3>
            <?= htmlspecialchars(
                $selectedExam["name"]
            ) ?>
        </h3>

        <p>

            🏫
            <?= htmlspecialchars(
                $selectedExam["class_name"]
            ) ?>

            &nbsp; • &nbsp;

            📅
            <?= htmlspecialchars(
                $selectedExam["start_date"]
            ) ?>

        </p>

    </div>


    <div class="subject-info">

        <div class="subject-name">

            📚
            <?= htmlspecialchars(
                $selectedExamSubject["subject_name"]
            ) ?>

        </div>

        <div class="marks-limit">

            Full Marks:
            <?= htmlspecialchars(
                $selectedExamSubject["full_marks"]
            ) ?>

            &nbsp; | &nbsp;

            Pass:
            <?= htmlspecialchars(
                $selectedExamSubject["pass_marks"]
            ) ?>

        </div>

    </div>

</div>


<?php endif; ?>


<?php if (
    $selectedExam &&
    $selectedExamSubject &&
    $sectionId > 0
): ?>


<div class="table-card">


<div class="table-header">

    <h3>
        👨‍🎓 Student Marks
    </h3>

    <span class="student-count">

        <?= count($students) ?>

        Students

    </span>

</div>


<?php if (count($students) > 0): ?>


<form method="POST">

<input
    type="hidden"
    name="exam_id"
    value="<?= (int)$examId ?>"
>

<input
    type="hidden"
    name="section_id"
    value="<?= (int)$sectionId ?>"
>

<input
    type="hidden"
    name="exam_subject_id"
    value="<?= (int)$examSubjectId ?>"
>


<div class="table-wrapper">


<table>


<thead>

<tr>

<th>
    Roll
</th>

<th>
    Student
</th>


<?php if (
    (float)$selectedExamSubject["cq_marks"] > 0
): ?>

<th>

    CQ
    <br>

    <small>
        / <?= htmlspecialchars(
            $selectedExamSubject["cq_marks"]
        ) ?>
    </small>

</th>

<?php endif; ?>


<?php if (
    (float)$selectedExamSubject["mcq_marks"] > 0
): ?>

<th>

    MCQ
    <br>

    <small>
        / <?= htmlspecialchars(
            $selectedExamSubject["mcq_marks"]
        ) ?>
    </small>

</th>

<?php endif; ?>


<?php if (
    (float)$selectedExamSubject["practical_marks"] > 0
): ?>

<th>

    Practical
    <br>

    <small>
        / <?= htmlspecialchars(
            $selectedExamSubject["practical_marks"]
        ) ?>
    </small>

</th>

<?php endif; ?>


<th>
    Total
</th>

<th>
    Absent
</th>

<th>
    Remarks
</th>

</tr>

</thead>


<tbody>


<?php foreach ($students as $student): ?>


<?php

$studentId = (int)$student["id"];

$saved = $savedMarks[$studentId] ?? null;

$isAbsent = $saved
    ? (int)$saved["is_absent"]
    : 0;

?>


<tr>


<td>

<span class="roll">

<?= htmlspecialchars(
    $student["roll"]
) ?>

</span>

</td>


<td>


<div class="student-cell">


<?php if (!empty($student["photo"])): ?>

<img
    src="../uploads/students/<?= htmlspecialchars(
        $student["photo"]
    ) ?>"
    class="student-photo"
>

<?php else: ?>

<div class="student-photo"></div>

<?php endif; ?>


<div>

<div class="student-name">

<?= htmlspecialchars(
    $student["name"]
) ?>

</div>

<div class="student-id">

ID:
<?= htmlspecialchars(
    $student["student_id"]
) ?>

</div>

</div>


</div>

</td>


<!-- CQ -->

<?php if (
    (float)$selectedExamSubject["cq_marks"] > 0
): ?>

<td>

<input
    type="number"
    class="mark-input mark-field"
    name="cq_marks[<?= $studentId ?>]"
    data-student="<?= $studentId ?>"
    data-type="cq"
    min="0"
    max="<?= htmlspecialchars(
        $selectedExamSubject["cq_marks"]
    ) ?>"
    step="0.01"
    value="<?= $saved
        ? htmlspecialchars($saved["cq_marks"])
        : "" ?>"
    <?= $isAbsent ? "disabled" : "" ?>
>

</td>

<?php endif; ?>


<!-- MCQ -->

<?php if (
    (float)$selectedExamSubject["mcq_marks"] > 0
): ?>

<td>

<input
    type="number"
    class="mark-input mark-field"
    name="mcq_marks[<?= $studentId ?>]"
    data-student="<?= $studentId ?>"
    data-type="mcq"
    min="0"
    max="<?= htmlspecialchars(
        $selectedExamSubject["mcq_marks"]
    ) ?>"
    step="0.01"
    value="<?= $saved
        ? htmlspecialchars($saved["mcq_marks"])
        : "" ?>"
    <?= $isAbsent ? "disabled" : "" ?>
>

</td>

<?php endif; ?>


<!-- Practical -->

<?php if (
    (float)$selectedExamSubject["practical_marks"] > 0
): ?>

<td>

<input
    type="number"
    class="mark-input mark-field"
    name="practical_marks[<?= $studentId ?>]"
    data-student="<?= $studentId ?>"
    data-type="practical"
    min="0"
    max="<?= htmlspecialchars(
        $selectedExamSubject["practical_marks"]
    ) ?>"
    step="0.01"
    value="<?= $saved
        ? htmlspecialchars($saved["practical_marks"])
        : "" ?>"
    <?= $isAbsent ? "disabled" : "" ?>
>

</td>

<?php endif; ?>


<!-- Total -->

<td>

<span
    class="total-mark"
    id="total-<?= $studentId ?>"
>

<?= $saved
    ? htmlspecialchars($saved["total_marks"])
    : "0" ?>

</span>

</td>


<!-- Absent -->

<td>

<input
    type="checkbox"
    class="absent-box"
    name="absent[<?= $studentId ?>]"
    data-student="<?= $studentId ?>"
    <?= $isAbsent ? "checked" : "" ?>
>

</td>


<!-- Remarks -->

<td>

<input
    type="text"
    class="remarks"
    name="remarks[<?= $studentId ?>]"
    placeholder="Optional"
    value="<?= $saved
        ? htmlspecialchars($saved["remarks"])
        : "" ?>"
>

</td>


<input
    type="hidden"
    name="student_id[]"
    value="<?= $studentId ?>"
>


</tr>


<?php endforeach; ?>


</tbody>

</table>


</div>


<div class="save-area">

<button
    type="submit"
    name="save_marks"
    class="save-btn"
>
    💾 Save All Marks
</button>

</div>


</form>


<?php else: ?>


<div class="empty">

    <div class="empty-icon">
        👨‍🎓
    </div>

    <strong>
        এই Section-এ কোনো Active Student পাওয়া যায়নি।
    </strong>

</div>


<?php endif; ?>


</div>


<?php elseif ($selectedExam): ?>


<div class="table-card">

<div class="empty">

    <div class="empty-icon">
        📋
    </div>

    <strong>
        Section এবং Subject নির্বাচন করে
        <br>
        <br>
        "Load Students" চাপুন।
    </strong>

</div>

</div>


<?php else: ?>


<div class="table-card">

<div class="empty">

    <div class="empty-icon">
        📝
    </div>

    <strong>
        প্রথমে একটি Exam নির্বাচন করুন।
    </strong>

    <p>
        তারপর Section এবং Subject নির্বাচন করলে
        Student-এর Marks Entry করা যাবে।
    </p>

</div>

</div>


<?php endif; ?>


</div>


<script>

/*
|--------------------------------------------------------------------------
| Automatic Total Calculation
|--------------------------------------------------------------------------
*/

function calculateTotal(studentId) {

    let total = 0;

    document
        .querySelectorAll(
            '.mark-field[data-student="' +
            studentId +
            '"]'
        )
        .forEach(function(input) {

            let value =
                parseFloat(input.value) || 0;

            total += value;

        });


    const totalBox =
        document.getElementById(
            "total-" + studentId
        );


    if (totalBox) {

        totalBox.textContent =
            Number.isInteger(total)
                ? total
                : total.toFixed(2);
    }
}


/*
|--------------------------------------------------------------------------
| Marks Input Listener
|--------------------------------------------------------------------------
*/

document
    .querySelectorAll(".mark-field")
    .forEach(function(input) {

        input.addEventListener(
            "input",
            function() {

                calculateTotal(
                    this.dataset.student
                );

            }
        );

    });


/*
|--------------------------------------------------------------------------
| Absent Handler
|--------------------------------------------------------------------------
*/

document
    .querySelectorAll(".absent-box")
    .forEach(function(checkbox) {

        checkbox.addEventListener(
            "change",
            function() {

                const studentId =
                    this.dataset.student;


                document
                    .querySelectorAll(
                        '.mark-field[data-student="' +
                        studentId +
                        '"]'
                    )
                    .forEach(function(input) {

                        input.disabled =
                            checkbox.checked;

                        if (checkbox.checked) {
                            input.value = "";
                        }

                    });


                calculateTotal(studentId);

            }
        );

    });


/*
|--------------------------------------------------------------------------
| Initial Total
|--------------------------------------------------------------------------
*/

document
    .querySelectorAll(".student-name")
    .forEach(function(element) {

        const row =
            element.closest("tr");

        if (!row) return;

        const checkbox =
            row.querySelector(".absent-box");

        if (!checkbox) return;

        calculateTotal(
            checkbox.dataset.student
        );

    });

</script>


</body>

</html>