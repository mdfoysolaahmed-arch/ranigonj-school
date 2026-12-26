<?php

session_start();
require_once "../config/database.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$message = "";
$error = "";

$examId = (int)($_GET["exam_id"] ?? $_POST["exam_id"] ?? 0);

if ($examId <= 0) {
    header("Location: exam.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| Helper
|--------------------------------------------------------------------------
*/

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

/*
|--------------------------------------------------------------------------
| Get Exam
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
        e.status,

        ay.name AS academic_year_name,
        c.name AS class_name,
        c.id AS class_id

    FROM exams e

    LEFT JOIN academic_years ay
        ON ay.id = e.academic_year_id

    LEFT JOIN classes c
        ON c.id = e.class_id

    WHERE e.id = ?

    LIMIT 1
");

$stmt->execute([$examId]);

$exam = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$exam) {
    header("Location: exam.php");
    exit;
}


/*
|--------------------------------------------------------------------------
| Add Subject To Exam
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $action = $_POST["action"] ?? "";

    /*
    |--------------------------------------------------------------------------
    | Add Subject
    |--------------------------------------------------------------------------
    */

    if ($action === "add_subject") {

        $subjectId = (int)($_POST["subject_id"] ?? 0);

        $fullMarks = (float)($_POST["full_marks"] ?? 0);
        $passMarks = (float)($_POST["pass_marks"] ?? 0);

        $cqMarks = (float)($_POST["cq_marks"] ?? 0);
        $mcqMarks = (float)($_POST["mcq_marks"] ?? 0);
        $practicalMarks = (float)($_POST["practical_marks"] ?? 0);

        if ($subjectId <= 0) {

            $error = "Subject নির্বাচন করুন।";

        } elseif ($fullMarks <= 0) {

            $error = "Full Marks সঠিকভাবে দিন।";

        } elseif ($passMarks < 0 || $passMarks > $fullMarks) {

            $error = "Pass Marks, Full Marks-এর মধ্যে হতে হবে।";

        } elseif ($cqMarks < 0 || $mcqMarks < 0 || $practicalMarks < 0) {

            $error = "Marks 0-এর কম হতে পারবে না।";

        } elseif (
            ($cqMarks + $mcqMarks + $practicalMarks) > $fullMarks
        ) {

            $error = "CQ + MCQ + Practical-এর মোট Full Marks-এর বেশি হতে পারবে না।";

        } else {

            /*
            |--------------------------------------------------------------------------
            | Check Subject Belongs To This Class
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                SELECT
                    id,
                    name,
                    code
                FROM subjects
                WHERE id = ?
                AND class_id = ?
                AND status = 'active'
                LIMIT 1
            ");

            $stmt->execute([
                $subjectId,
                $exam["class_id"]
            ]);

            $subject = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$subject) {

                $error =
                    "এই Subject এই Class-এর জন্য বৈধ নয়।";

            } else {

                /*
                |--------------------------------------------------------------------------
                | Duplicate Check
                |--------------------------------------------------------------------------
                */

                $stmt = $pdo->prepare("
                    SELECT id
                    FROM exam_subjects
                    WHERE exam_id = ?
                    AND subject_id = ?
                    LIMIT 1
                ");

                $stmt->execute([
                    $examId,
                    $subjectId
                ]);

                if ($stmt->fetch()) {

                    $error =
                        "এই Subject ইতিমধ্যে এই Exam-এর সাথে যুক্ত আছে।";

                } else {

                    /*
                    |--------------------------------------------------------------------------
                    | Insert
                    |--------------------------------------------------------------------------
                    */

                    try {

                        $stmt = $pdo->prepare("
                            INSERT INTO exam_subjects
                            (
                                exam_id,
                                subject_id,
                                full_marks,
                                pass_marks,
                                cq_marks,
                                mcq_marks,
                                practical_marks,
                                status,
                                created_at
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
                                'active',
                                NOW()
                            )
                        ");

                        $stmt->execute([
                            $examId,
                            $subjectId,
                            $fullMarks,
                            $passMarks,
                            $cqMarks,
                            $mcqMarks,
                            $practicalMarks
                        ]);

                        header(
                            "Location: exam_subjects.php?exam_id="
                            . $examId
                            . "&success=added"
                        );

                        exit;

                    } catch (PDOException $e) {

                        $error =
                            "Subject যোগ করা যায়নি।";
                    }
                }
            }
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Update Subject
    |--------------------------------------------------------------------------
    */

    elseif ($action === "update_subject") {

        $examSubjectId = (int)(
            $_POST["exam_subject_id"] ?? 0
        );

        $fullMarks = (float)(
            $_POST["full_marks"] ?? 0
        );

        $passMarks = (float)(
            $_POST["pass_marks"] ?? 0
        );

        $cqMarks = (float)(
            $_POST["cq_marks"] ?? 0
        );

        $mcqMarks = (float)(
            $_POST["mcq_marks"] ?? 0
        );

        $practicalMarks = (float)(
            $_POST["practical_marks"] ?? 0
        );

        $status = $_POST["status"] ?? "active";

        if ($examSubjectId <= 0) {

            $error = "Invalid Subject.";

        } elseif ($fullMarks <= 0) {

            $error = "Full Marks সঠিকভাবে দিন।";

        } elseif ($passMarks < 0 || $passMarks > $fullMarks) {

            $error = "Pass Marks সঠিক নয়।";

        } elseif (
            $cqMarks < 0 ||
            $mcqMarks < 0 ||
            $practicalMarks < 0
        ) {

            $error = "Marks 0-এর কম হতে পারবে না।";

        } elseif (
            ($cqMarks + $mcqMarks + $practicalMarks)
            > $fullMarks
        ) {

            $error =
                "CQ + MCQ + Practical Full Marks-এর বেশি হতে পারবে না।";

        } elseif (
            !in_array(
                $status,
                ["active", "inactive"],
                true
            )
        ) {

            $error = "Invalid status.";

        } else {

            $stmt = $pdo->prepare("
                UPDATE exam_subjects

                SET
                    full_marks = ?,
                    pass_marks = ?,
                    cq_marks = ?,
                    mcq_marks = ?,
                    practical_marks = ?,
                    status = ?

                WHERE id = ?
                AND exam_id = ?
            ");

            $stmt->execute([
                $fullMarks,
                $passMarks,
                $cqMarks,
                $mcqMarks,
                $practicalMarks,
                $status,
                $examSubjectId,
                $examId
            ]);

            header(
                "Location: exam_subjects.php?exam_id="
                . $examId
                . "&success=updated"
            );

            exit;
        }
    }
}


/*
|--------------------------------------------------------------------------
| Delete / Deactivate Subject
|--------------------------------------------------------------------------
*/

if (isset($_GET["delete"])) {

    $examSubjectId = (int)$_GET["delete"];

    if ($examSubjectId > 0) {

        /*
        |--------------------------------------------------------------------------
        | Check Existing Marks
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM marks
            WHERE exam_subject_id = ?
        ");

        $stmt->execute([$examSubjectId]);

        $markCount = (int)$stmt->fetchColumn();


        if ($markCount > 0) {

            /*
            | Marks already entered.
            | Don't physically delete.
            */

            $stmt = $pdo->prepare("
                UPDATE exam_subjects
                SET status = 'inactive'
                WHERE id = ?
                AND exam_id = ?
            ");

            $stmt->execute([
                $examSubjectId,
                $examId
            ]);

            header(
                "Location: exam_subjects.php?exam_id="
                . $examId
                . "&success=deactivated"
            );

            exit;

        } else {

            /*
            | No marks yet.
            | Safe to remove.
            */

            $stmt = $pdo->prepare("
                DELETE FROM exam_subjects
                WHERE id = ?
                AND exam_id = ?
            ");

            $stmt->execute([
                $examSubjectId,
                $examId
            ]);

            header(
                "Location: exam_subjects.php?exam_id="
                . $examId
                . "&success=deleted"
            );

            exit;
        }
    }
}


/*
|--------------------------------------------------------------------------
| Toggle Status
|--------------------------------------------------------------------------
*/

if (isset($_GET["toggle"])) {

    $examSubjectId = (int)$_GET["toggle"];

    if ($examSubjectId > 0) {

        $stmt = $pdo->prepare("
            SELECT status
            FROM exam_subjects
            WHERE id = ?
            AND exam_id = ?
            LIMIT 1
        ");

        $stmt->execute([
            $examSubjectId,
            $examId
        ]);

        $currentStatus = $stmt->fetchColumn();

        if ($currentStatus) {

            $newStatus =
                $currentStatus === "active"
                    ? "inactive"
                    : "active";

            $stmt = $pdo->prepare("
                UPDATE exam_subjects
                SET status = ?
                WHERE id = ?
                AND exam_id = ?
            ");

            $stmt->execute([
                $newStatus,
                $examSubjectId,
                $examId
            ]);
        }

        header(
            "Location: exam_subjects.php?exam_id="
            . $examId
        );

        exit;
    }
}


/*
|--------------------------------------------------------------------------
| Success Messages
|--------------------------------------------------------------------------
*/

if (isset($_GET["success"])) {

    switch ($_GET["success"]) {

        case "added":
            $message =
                "Subject সফলভাবে Exam-এর সাথে যুক্ত হয়েছে।";
            break;

        case "updated":
            $message =
                "Subject-এর তথ্য সফলভাবে আপডেট হয়েছে।";
            break;

        case "deleted":
            $message =
                "Subject সফলভাবে সরানো হয়েছে।";
            break;

        case "deactivated":
            $message =
                "Marks থাকা কারণে Subject delete না করে inactive করা হয়েছে।";
            break;
    }
}


/*
|--------------------------------------------------------------------------
| Existing Exam Subjects
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        es.id,
        es.subject_id,
        es.full_marks,
        es.pass_marks,
        es.cq_marks,
        es.mcq_marks,
        es.practical_marks,
        es.status,
        s.name AS subject_name,
        s.code AS subject_code

    FROM exam_subjects es

    INNER JOIN subjects s
        ON s.id = es.subject_id

    WHERE es.exam_id = ?

    ORDER BY s.id ASC
");

$stmt->execute([$examId]);

$examSubjects =
    $stmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| Available Subjects
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        s.id,
        s.name,
        s.code,
        s.full_marks,
        s.pass_marks,
        s.has_cq,
        s.has_mcq,
        s.has_practical

    FROM subjects s

    WHERE s.class_id = ?
    AND s.status = 'active'

    AND NOT EXISTS (
        SELECT 1
        FROM exam_subjects es
        WHERE es.exam_id = ?
        AND es.subject_id = s.id
    )

    ORDER BY s.id ASC
");

$stmt->execute([
    $exam["class_id"],
    $examId
]);

$availableSubjects =
    $stmt->fetchAll(PDO::FETCH_ASSOC);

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
    Exam Subjects | <?= e($exam["name"]) ?>
</title>


<style>

*{
    box-sizing:border-box;
}

body{
    margin:0;
    font-family:
        Arial,
        "Noto Sans Bengali",
        sans-serif;
    background:#f3f7f6;
    color:#1f2937;
}

a{
    text-decoration:none;
}

.header{
    background:
        linear-gradient(
            135deg,
            #075e54,
            #0b8f7c
        );
    color:white;
    padding:16px 25px;
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:15px;
    box-shadow:
        0 4px 15px rgba(0,0,0,.12);
}

.brand{
    display:flex;
    align-items:center;
    gap:12px;
}

.brand-icon{
    width:44px;
    height:44px;
    border-radius:12px;
    background:rgba(255,255,255,.15);
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:23px;
}

.brand h2{
    margin:0;
    font-size:19px;
}

.brand small{
    opacity:.8;
}

.back-btn{
    color:white;
    background:rgba(0,0,0,.18);
    padding:9px 14px;
    border-radius:8px;
    font-size:13px;
}

.container{
    width:min(1200px,94%);
    margin:25px auto 50px;
}

.exam-header{
    background:white;
    border-radius:18px;
    padding:22px;
    margin-bottom:20px;
    box-shadow:
        0 5px 20px rgba(0,0,0,.06);
    border:1px solid #e5ecea;
}

.exam-header h1{
    margin:0 0 12px;
    color:#075e54;
    font-size:25px;
}

.exam-meta{
    display:flex;
    flex-wrap:wrap;
    gap:9px;
}

.meta{
    background:#f0f7f5;
    color:#075e54;
    padding:7px 11px;
    border-radius:8px;
    font-size:13px;
    font-weight:600;
}

.message{
    background:#e8f8ef;
    color:#087f5b;
    padding:13px 15px;
    border-radius:10px;
    margin-bottom:18px;
}

.error{
    background:#ffe9e9;
    color:#c92a2a;
    padding:13px 15px;
    border-radius:10px;
    margin-bottom:18px;
}

.card{
    background:white;
    border-radius:17px;
    padding:22px;
    margin-bottom:20px;
    box-shadow:
        0 5px 20px rgba(0,0,0,.05);
    border:1px solid #e5ecea;
}

.card-title{
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:10px;
    margin-bottom:18px;
}

.card-title h2{
    margin:0;
    font-size:19px;
    color:#111827;
}

.count{
    background:#e7f5ef;
    color:#087f5b;
    padding:6px 10px;
    border-radius:20px;
    font-size:12px;
    font-weight:bold;
}

.form-grid{
    display:grid;
    grid-template-columns:
        repeat(3,1fr);
    gap:15px;
}

.form-group label{
    display:block;
    margin-bottom:6px;
    font-size:13px;
    font-weight:bold;
    color:#4b5563;
}

.form-group input,
.form-group select{
    width:100%;
    padding:11px 12px;
    border:1px solid #d8e1df;
    border-radius:9px;
    font-size:14px;
    background:white;
}

.form-group input:focus,
.form-group select:focus{
    outline:none;
    border-color:#087f5b;
    box-shadow:
        0 0 0 3px rgba(8,127,91,.08);
}

.help{
    font-size:11px;
    color:#7b8794;
    margin-top:5px;
}

.submit{
    margin-top:18px;
    border:0;
    background:#087f5b;
    color:white;
    padding:12px 20px;
    border-radius:9px;
    cursor:pointer;
    font-weight:bold;
    font-size:14px;
}

.submit:hover{
    background:#066b4d;
}

.empty{
    text-align:center;
    padding:35px 15px;
    color:#7b8794;
}

.table-wrap{
    overflow-x:auto;
}

table{
    width:100%;
    min-width:1050px;
    border-collapse:collapse;
}

th,
td{
    padding:12px 10px;
    border-bottom:1px solid #edf1f0;
    text-align:left;
    vertical-align:middle;
}

th{
    background:#f7faf9;
    font-size:12px;
    color:#4b5563;
    white-space:nowrap;
}

td{
    font-size:13px;
}

.subject-name{
    font-weight:bold;
    color:#075e54;
}

.subject-code{
    font-size:11px;
    color:#8a94a6;
    margin-top:3px;
}

.marks-input{
    width:90px;
    padding:8px;
    border:1px solid #d8e1df;
    border-radius:7px;
}

.status{
    display:inline-block;
    padding:5px 9px;
    border-radius:20px;
    font-size:11px;
    font-weight:bold;
}

.active{
    background:#e7f8ef;
    color:#087f5b;
}

.inactive{
    background:#ffeaea;
    color:#c92a2a;
}

.actions{
    display:flex;
    flex-wrap:wrap;
    gap:5px;
}

.btn{
    border:0;
    cursor:pointer;
    padding:7px 9px;
    border-radius:7px;
    font-size:11px;
    font-weight:bold;
}

.save{
    background:#e8f1ff;
    color:#1864ab;
}

.toggle{
    background:#fff4d6;
    color:#a66a00;
}

.delete{
    background:#ffe8e8;
    color:#c92a2a;
}

.available{
    display:grid;
    grid-template-columns:
        repeat(3,1fr);
    gap:12px;
}

.subject-option{
    border:1px solid #e1e9e6;
    border-radius:12px;
    padding:15px;
    transition:.2s;
}

.subject-option:hover{
    border-color:#087f5b;
    transform:translateY(-2px);
}

.subject-option h4{
    margin:0 0 5px;
    color:#075e54;
}

.subject-option p{
    margin:0;
    font-size:12px;
    color:#7b8794;
}

.add-link{
    display:inline-block;
    margin-top:12px;
    background:#087f5b;
    color:white;
    padding:8px 11px;
    border-radius:7px;
    font-size:12px;
    font-weight:bold;
}

.notice-box{
    background:#fff9e8;
    border-left:4px solid #f0ad00;
    padding:13px 15px;
    border-radius:8px;
    font-size:13px;
    color:#725400;
    margin-top:15px;
}

@media(max-width:900px){

    .form-grid{
        grid-template-columns:
            1fr 1fr;
    }

    .available{
        grid-template-columns:
            1fr 1fr;
    }
}

@media(max-width:600px){

    .header{
        padding:12px 15px;
    }

    .brand h2{
        font-size:15px;
    }

    .brand small{
        display:none;
    }

    .container{
        width:92%;
        margin-top:18px;
    }

    .exam-header{
        padding:18px;
    }

    .exam-header h1{
        font-size:20px;
    }

    .form-grid,
    .available{
        grid-template-columns:1fr;
    }

    .card{
        padding:17px;
    }
}

</style>

</head>


<body>


<header class="header">

    <div class="brand">

        <div class="brand-icon">
            📚
        </div>

        <div>

            <h2>
                Ranigonj High School
            </h2>

            <small>
                Exam Subject Management
            </small>

        </div>

    </div>


    <a
        href="exam.php"
        class="back-btn"
    >
        ← Exams
    </a>

</header>


<div class="container">


<!-- Exam Information -->

<div class="exam-header">

    <h1>
        📝 <?= e($exam["name"]) ?>
    </h1>


    <div class="exam-meta">

        <span class="meta">
            📅 <?= e($exam["academic_year_name"] ?? "—") ?>
        </span>

        <span class="meta">
            🏫 <?= e($exam["class_name"] ?? "—") ?>
        </span>

        <span class="meta">
            📚 <?= e($exam["exam_type"]) ?>
        </span>

        <span class="meta">
            📆 <?= e($exam["start_date"]) ?>
            →
            <?= e($exam["end_date"]) ?>
        </span>

        <?php if ($exam["result_published"]): ?>

            <span class="meta">
                ✅ Result Published
            </span>

        <?php else: ?>

            <span class="meta">
                🔒 Result Not Published
            </span>

        <?php endif; ?>

    </div>

</div>


<?php if ($message): ?>

<div class="message">
    ✅ <?= e($message) ?>
</div>

<?php endif; ?>


<?php if ($error): ?>

<div class="error">
    ❌ <?= e($error) ?>
</div>

<?php endif; ?>


<!--
|--------------------------------------------------------------------------
| Add Available Subject
|--------------------------------------------------------------------------
-->

<div class="card">

<div class="card-title">

    <h2>
        ➕ Add Subject To This Exam
    </h2>

    <span class="count">
        <?= count($availableSubjects) ?>
        Available
    </span>

</div>


<?php if (count($availableSubjects) > 0): ?>

<form method="POST">

<input
    type="hidden"
    name="action"
    value="add_subject"
>

<input
    type="hidden"
    name="exam_id"
    value="<?= $examId ?>"
>


<div class="form-grid">


<div class="form-group">

<label>
    📚 Subject
</label>

<select
    name="subject_id"
    id="subjectSelect"
    required
>

<option value="">
    Select Subject
</option>

<?php foreach ($availableSubjects as $subject): ?>

<option
    value="<?= (int)$subject["id"] ?>"
    data-full="<?= e($subject["full_marks"]) ?>"
    data-pass="<?= e($subject["pass_marks"]) ?>"
    data-cq="<?= (int)$subject["has_cq"] ?>"
    data-mcq="<?= (int)$subject["has_mcq"] ?>"
    data-practical="<?= (int)$subject["has_practical"] ?>"
>

<?= e($subject["name"]) ?>

<?php if (!empty($subject["code"])): ?>

 — <?= e($subject["code"]) ?>

<?php endif; ?>

</option>

<?php endforeach; ?>

</select>

</div>


<div class="form-group">

<label>
    Full Marks
</label>

<input
    type="number"
    step="0.01"
    min="1"
    name="full_marks"
    id="fullMarks"
    required
>

</div>


<div class="form-group">

<label>
    Pass Marks
</label>

<input
    type="number"
    step="0.01"
    min="0"
    name="pass_marks"
    id="passMarks"
    required
>

</div>


<div class="form-group">

<label>
    CQ Marks
</label>

<input
    type="number"
    step="0.01"
    min="0"
    name="cq_marks"
    id="cqMarks"
    value="0"
>

<div class="help">
    Subject অনুযায়ী প্রয়োজন হলে দিন
</div>

</div>


<div class="form-group">

<label>
    MCQ Marks
</label>

<input
    type="number"
    step="0.01"
    min="0"
    name="mcq_marks"
    id="mcqMarks"
    value="0"
>

</div>


<div class="form-group">

<label>
    Practical Marks
</label>

<input
    type="number"
    step="0.01"
    min="0"
    name="practical_marks"
    id="practicalMarks"
    value="0"
>

</div>


</div>


<button
    type="submit"
    class="submit"
>
    ➕ Add Subject
</button>


</form>


<?php else: ?>

<div class="empty">

    ✅ এই Class-এর সব available Subject ইতিমধ্যে এই Exam-এর সাথে যুক্ত হয়েছে।

</div>

<?php endif; ?>

</div>


<!--
|--------------------------------------------------------------------------
| Existing Subjects
|--------------------------------------------------------------------------
-->

<div class="card">

<div class="card-title">

    <h2>
        📋 Exam Subjects
    </h2>

    <span class="count">
        <?= count($examSubjects) ?> Subjects
    </span>

</div>


<?php if (count($examSubjects) > 0): ?>


<div class="table-wrap">

<table>

<thead>

<tr>

<th>
    Subject
</th>

<th>
    Full
</th>

<th>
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

<th>
    Status
</th>

<th>
    Actions
</th>

</tr>

</thead>


<tbody>


<?php foreach ($examSubjects as $row): ?>


<tr>

<td>

<div class="subject-name">
    <?= e($row["subject_name"]) ?>
</div>

<?php if (!empty($row["subject_code"])): ?>

<div class="subject-code">
    <?= e($row["subject_code"]) ?>
</div>

<?php endif; ?>

</td>


<form method="POST">

<td>

<input
    class="marks-input"
    type="number"
    step="0.01"
    min="1"
    name="full_marks"
    value="<?= e($row["full_marks"]) ?>"
    required
>

</td>


<td>

<input
    class="marks-input"
    type="number"
    step="0.01"
    min="0"
    name="pass_marks"
    value="<?= e($row["pass_marks"]) ?>"
    required
>

</td>


<td>

<input
    class="marks-input"
    type="number"
    step="0.01"
    min="0"
    name="cq_marks"
    value="<?= e($row["cq_marks"]) ?>"
>

</td>


<td>

<input
    class="marks-input"
    type="number"
    step="0.01"
    min="0"
    name="mcq_marks"
    value="<?= e($row["mcq_marks"]) ?>"
>

</td>


<td>

<input
    class="marks-input"
    type="number"
    step="0.01"
    min="0"
    name="practical_marks"
    value="<?= e($row["practical_marks"]) ?>"
>

</td>


<td>

<select
    name="status"
    style="
        padding:7px;
        border:1px solid #ddd;
        border-radius:7px;
    "
>

<option
    value="active"
    <?= $row["status"] === "active"
        ? "selected"
        : "" ?>
>
    Active
</option>

<option
    value="inactive"
    <?= $row["status"] === "inactive"
        ? "selected"
        : "" ?>
>
    Inactive
</option>

</select>

</td>


<td>

<input
    type="hidden"
    name="action"
    value="update_subject"
>

<input
    type="hidden"
    name="exam_id"
    value="<?= $examId ?>"
>

<input
    type="hidden"
    name="exam_subject_id"
    value="<?= (int)$row["id"] ?>"
>


<div class="actions">

<button
    type="submit"
    class="btn save"
>
    💾 Save
</button>

<a
    href="exam_subjects.php?exam_id=<?= $examId ?>&toggle=<?= (int)$row["id"] ?>"
    class="btn toggle"
>
    🔄 Toggle
</a>

<a
    href="exam_subjects.php?exam_id=<?= $examId ?>&delete=<?= (int)$row["id"] ?>"
    class="btn delete"
    onclick="return confirm('এই Subject টি সরাতে চান?')"
>
    🗑️ Remove
</a>

</div>

</td>

</form>

</tr>


<?php endforeach; ?>


</tbody>

</table>

</div>


<div class="notice-box">

⚠️ কোনো Subject-এর marks already entry করা থাকলে সেটি permanently delete না করে
<strong>Inactive</strong> করা হবে। এতে পুরোনো marks নিরাপদ থাকবে।

</div>


<?php else: ?>


<div class="empty">

    📚 এখনো কোনো Subject এই Exam-এর সাথে যুক্ত করা হয়নি।

</div>


<?php endif; ?>


</div>


</div>


<script>

/*
|--------------------------------------------------------------------------
| Subject Auto Fill
|--------------------------------------------------------------------------
*/

const subjectSelect =
    document.getElementById("subjectSelect");

const fullMarks =
    document.getElementById("fullMarks");

const passMarks =
    document.getElementById("passMarks");

const cqMarks =
    document.getElementById("cqMarks");

const mcqMarks =
    document.getElementById("mcqMarks");

const practicalMarks =
    document.getElementById("practicalMarks");


if (subjectSelect) {

    subjectSelect.addEventListener(
        "change",
        function () {

            const option =
                this.options[this.selectedIndex];

            if (!option || !option.value) {
                return;
            }

            fullMarks.value =
                option.dataset.full || "";

            passMarks.value =
                option.dataset.pass || "";

            /*
            |--------------------------------------------------------------------------
            | Component Defaults
            |--------------------------------------------------------------------------
            */

            const hasCQ =
                option.dataset.cq === "1";

            const hasMCQ =
                option.dataset.mcq === "1";

            const hasPractical =
                option.dataset.practical === "1";


            /*
            | Important:
            | We don't force a specific subject component.
            | Admin can edit the values.
            */

            if (!hasCQ) {
                cqMarks.value = 0;
            }

            if (!hasMCQ) {
                mcqMarks.value = 0;
            }

            if (!hasPractical) {
                practicalMarks.value = 0;
            }
        }
    );
}

</script>


</body>

</html>