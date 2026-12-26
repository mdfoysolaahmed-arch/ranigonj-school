<?php

session_start();

require_once "../config/database.php";


/*
|--------------------------------------------------------------------------
| Login Check
|--------------------------------------------------------------------------
*/

if (!isset($_SESSION["user_id"])) {

    header("Location: login.php");
    exit;

}


/*
|--------------------------------------------------------------------------
| Variables
|--------------------------------------------------------------------------
*/

$message = "";
$error = "";

$examId = (int)($_GET["exam_id"] ?? $_POST["exam_id"] ?? 0);
$studentId = (int)($_GET["student_id"] ?? $_POST["student_id"] ?? 0);


/*
|--------------------------------------------------------------------------
| Get Exams
|--------------------------------------------------------------------------
*/

try {

    $stmt = $pdo->query("
        SELECT
            e.id,
            e.name,
            e.exam_type,
            e.class_id,
            e.start_date,
            e.end_date,
            c.name AS class_name
        FROM exams e

        INNER JOIN classes c
            ON c.id = e.class_id

        WHERE e.status = 'active'

        ORDER BY e.id DESC
    ");

    $exams = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    die(
        "Database Error: " .
        htmlspecialchars($e->getMessage())
    );

}


/*
|--------------------------------------------------------------------------
| Selected Exam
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
| Get Students
|--------------------------------------------------------------------------
*/

$students = [];

if ($selectedExam) {

    $stmt = $pdo->prepare("
        SELECT
            s.id,
            s.student_id,
            s.name,
            s.photo,

            se.id AS enrollment_id,
            se.roll,
            se.section_id,

            sec.name AS section_name

        FROM student_enrollments se

        INNER JOIN students s
            ON s.id = se.student_id

        LEFT JOIN sections sec
            ON sec.id = se.section_id

        WHERE
            se.class_id = ?
            AND se.status = 'active'

        ORDER BY
            CAST(se.roll AS UNSIGNED) ASC,
            s.name ASC
    ");

    $stmt->execute([
        $selectedExam["class_id"]
    ]);

    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

}


/*
|--------------------------------------------------------------------------
| Get Exam Subjects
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

            sub.name AS subject_name,
            sub.code AS subject_code

        FROM exam_subjects es

        INNER JOIN subjects sub
            ON sub.id = es.subject_id

        WHERE es.exam_id = ?

        ORDER BY es.id ASC
    ");

    $stmt->execute([
        $examId
    ]);

    $examSubjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

}


/*
|--------------------------------------------------------------------------
| Submit Result
|--------------------------------------------------------------------------
*/

if (
    $_SERVER["REQUEST_METHOD"] === "POST"
    &&
    isset($_POST["save_result"])
) {

    $examId = (int)($_POST["exam_id"] ?? 0);
    $studentId = (int)($_POST["student_id"] ?? 0);
    $enrollmentId = (int)($_POST["enrollment_id"] ?? 0);

    $marksData = $_POST["marks"] ?? [];

    if (
        $examId <= 0 ||
        $studentId <= 0 ||
        $enrollmentId <= 0
    ) {

        $error = "Exam, Student এবং Enrollment নির্বাচন করুন।";

    } elseif (empty($examSubjects)) {

        $error = "এই Exam-এর কোনো Subject পাওয়া যায়নি।";

    } else {

        try {

            /*
            |--------------------------------------------------------------------------
            | Check Existing Result
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                SELECT id
                FROM results
                WHERE exam_id = ?
                  AND student_id = ?
                LIMIT 1
            ");

            $stmt->execute([
                $examId,
                $studentId
            ]);

            $existingResult = $stmt->fetch(PDO::FETCH_ASSOC);


            /*
            |--------------------------------------------------------------------------
            | Calculate Result
            |--------------------------------------------------------------------------
            */

            $totalMarks = 0;
            $obtainedMarks = 0;

            $failedSubjects = [];

            $hasAbsent = false;
            $hasFail = false;

            foreach ($examSubjects as $subject) {

                $examSubjectId = (int)$subject["id"];

                $mark = $marksData[$examSubjectId] ?? [];

                $cq = isset($mark["cq"])
                    ? (float)$mark["cq"]
                    : 0;

                $mcq = isset($mark["mcq"])
                    ? (float)$mark["mcq"]
                    : 0;

                $practical = isset($mark["practical"])
                    ? (float)$mark["practical"]
                    : 0;

                $isAbsent = isset($mark["is_absent"])
                    ? 1
                    : 0;


                /*
                |--------------------------------------------------------------------------
                | Full Marks
                |--------------------------------------------------------------------------
                */

                $fullMarks = (float)$subject["full_marks"];

                $passMarks = (float)$subject["pass_marks"];


                /*
                |--------------------------------------------------------------------------
                | Obtained Subject Marks
                |--------------------------------------------------------------------------
                */

                $subjectObtained =
                    $cq +
                    $mcq +
                    $practical;


                /*
                |--------------------------------------------------------------------------
                | Validate Marks
                |--------------------------------------------------------------------------
                */

                $cqFull = (float)$subject["cq_marks"];
                $mcqFull = (float)$subject["mcq_marks"];
                $practicalFull = (float)$subject["practical_marks"];


                if ($cq > $cqFull) {
                    $cq = $cqFull;
                }

                if ($mcq > $mcqFull) {
                    $mcq = $mcqFull;
                }

                if ($practical > $practicalFull) {
                    $practical = $practicalFull;
                }


                $subjectObtained =
                    $cq +
                    $mcq +
                    $practical;


                /*
                |--------------------------------------------------------------------------
                | Absent
                |--------------------------------------------------------------------------
                */

                if ($isAbsent) {

                    $hasAbsent = true;

                } else {

                    if ($subjectObtained < $passMarks) {

                        $hasFail = true;

                        $failedSubjects[] =
                            $subject["subject_name"];
                    }

                }


                $totalMarks += $fullMarks;

                $obtainedMarks += $subjectObtained;

            }


            /*
            |--------------------------------------------------------------------------
            | Percentage
            |--------------------------------------------------------------------------
            */

            $percentage = 0;

            if ($totalMarks > 0) {

                $percentage =
                    ($obtainedMarks / $totalMarks) * 100;

            }


            /*
            |--------------------------------------------------------------------------
            | GPA / Grade
            |--------------------------------------------------------------------------
            */

            $gpa = 0;
            $grade = "F";


            if ($hasFail) {

                $gpa = 0;
                $grade = "F";

            } else {

                if ($percentage >= 80) {

                    $gpa = 5.00;
                    $grade = "A+";

                } elseif ($percentage >= 70) {

                    $gpa = 4.00;
                    $grade = "A";

                } elseif ($percentage >= 60) {

                    $gpa = 3.50;
                    $grade = "A-";

                } elseif ($percentage >= 50) {

                    $gpa = 3.00;
                    $grade = "B";

                } elseif ($percentage >= 40) {

                    $gpa = 2.00;
                    $grade = "C";

                } elseif ($percentage >= 33) {

                    $gpa = 1.00;
                    $grade = "D";

                } else {

                    $gpa = 0;
                    $grade = "F";

                }

            }


            /*
            |--------------------------------------------------------------------------
            | Result Status
            |--------------------------------------------------------------------------
            */

            if ($hasFail) {

                $resultStatus = "fail";

            } elseif (
                $hasAbsent &&
                $obtainedMarks <= 0
            ) {

                $resultStatus = "absent";

            } else {

                $resultStatus = "pass";

            }


            $failedSubjectsText =
                !empty($failedSubjects)
                ? implode(", ", $failedSubjects)
                : null;


            /*
            |--------------------------------------------------------------------------
            | Transaction
            |--------------------------------------------------------------------------
            */

            $pdo->beginTransaction();


            /*
            |--------------------------------------------------------------------------
            | Insert / Update Result
            |--------------------------------------------------------------------------
            */

            if ($existingResult) {

                $resultId =
                    (int)$existingResult["id"];


                $stmt = $pdo->prepare("
                    UPDATE results
                    SET
                        enrollment_id = ?,
                        total_marks = ?,
                        obtained_marks = ?,
                        percentage = ?,
                        gpa = ?,
                        grade = ?,
                        result_status = ?,
                        failed_subjects = ?,
                        updated_at = NOW()

                    WHERE id = ?
                ");

                $stmt->execute([

                    $enrollmentId,
                    $totalMarks,
                    $obtainedMarks,
                    $percentage,
                    $gpa,
                    $grade,
                    $resultStatus,
                    $failedSubjectsText,
                    $resultId

                ]);

            } else {

                $stmt = $pdo->prepare("
                    INSERT INTO results
                    (
                        exam_id,
                        student_id,
                        enrollment_id,
                        total_marks,
                        obtained_marks,
                        percentage,
                        gpa,
                        grade,
                        result_status,
                        failed_subjects,
                        result_published,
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
                        0,
                        NOW(),
                        NOW()
                    )
                ");

                $stmt->execute([

                    $examId,
                    $studentId,
                    $enrollmentId,
                    $totalMarks,
                    $obtainedMarks,
                    $percentage,
                    $gpa,
                    $grade,
                    $resultStatus,
                    $failedSubjectsText

                ]);

                $resultId =
                    (int)$pdo->lastInsertId();

            }


            /*
            |--------------------------------------------------------------------------
            | Delete Old Marks
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                DELETE FROM marks
                WHERE exam_id = ?
                  AND student_id = ?
            ");

            $stmt->execute([
                $examId,
                $studentId
            ]);


            /*
            |--------------------------------------------------------------------------
            | Insert Subject Marks
            |--------------------------------------------------------------------------
            */

            foreach ($examSubjects as $subject) {

                $examSubjectId =
                    (int)$subject["id"];

                $mark =
                    $marksData[$examSubjectId]
                    ?? [];

                $cq =
                    isset($mark["cq"])
                    ? (float)$mark["cq"]
                    : 0;

                $mcq =
                    isset($mark["mcq"])
                    ? (float)$mark["mcq"]
                    : 0;

                $practical =
                    isset($mark["practical"])
                    ? (float)$mark["practical"]
                    : 0;

                $isAbsent =
                    isset($mark["is_absent"])
                    ? 1
                    : 0;


                $cqFull =
                    (float)$subject["cq_marks"];

                $mcqFull =
                    (float)$subject["mcq_marks"];

                $practicalFull =
                    (float)$subject["practical_marks"];


                if ($cq > $cqFull) {
                    $cq = $cqFull;
                }

                if ($mcq > $mcqFull) {
                    $mcq = $mcqFull;
                }

                if ($practical > $practicalFull) {
                    $practical = $practicalFull;
                }


                $subjectTotal =
                    $cq +
                    $mcq +
                    $practical;


                /*
                |--------------------------------------------------------------------------
                | Insert Marks
                |--------------------------------------------------------------------------
                */

                $stmt = $pdo->prepare("
                    INSERT INTO marks
                    (
                        exam_id,
                        student_id,
                        exam_subject_id,
                        cq_marks,
                        mcq_marks,
                        practical_marks,
                        total_marks,
                        is_absent,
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
                        NOW(),
                        NOW()
                    )
                ");

                $stmt->execute([

                    $examId,
                    $studentId,
                    $examSubjectId,
                    $cq,
                    $mcq,
                    $practical,
                    $subjectTotal,
                    $isAbsent

                ]);

            }


            /*
            |--------------------------------------------------------------------------
            | Commit
            |--------------------------------------------------------------------------
            */

            $pdo->commit();


            /*
            |--------------------------------------------------------------------------
            | Success
            |--------------------------------------------------------------------------
            */

            header(
                "Location: results.php?exam_id=" .
                $examId
            );

            exit;


        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {

                $pdo->rollBack();

            }

            $error =
                "Database Error: " .
                $e->getMessage();

        }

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

<title>
    Add Result | Ranigonj High School
</title>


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


/* HEADER */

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

.header strong {

    font-size: 18px;

}

.header a {

    color: white;

    text-decoration: none;

    padding: 9px 14px;

    border-radius: 8px;

    background:
        rgba(255,255,255,.15);

}


/* CONTAINER */

.container {

    width: min(1100px, 94%);

    margin: auto;

    padding: 30px 0 60px;

}


/* TITLE */

.title {

    margin-bottom: 20px;

}

.title h1 {

    margin: 0;

    font-size: 28px;

}

.title p {

    color: #6c757d;

}


/* CARD */

.card {

    background: white;

    padding: 24px;

    margin-bottom: 20px;

    border-radius: 16px;

    box-shadow:
        0 7px 25px rgba(0,0,0,.06);

}


/* FORM */

.form-row {

    display: grid;

    grid-template-columns:
        repeat(2, 1fr);

    gap: 15px;

}


label {

    display: block;

    margin-bottom: 7px;

    font-weight: bold;

    font-size: 13px;

}


select,
input {

    width: 100%;

    padding: 12px;

    border: 1px solid #dce3df;

    border-radius: 8px;

    font-family: inherit;

    outline: none;

}


select:focus,
input:focus {

    border-color: #087f5b;

    box-shadow:
        0 0 0 3px rgba(8,127,91,.08);

}


/* BUTTON */

.btn {

    border: none;

    padding: 12px 20px;

    border-radius: 8px;

    cursor: pointer;

    font-weight: bold;

}


.btn-primary {

    background:
        linear-gradient(
            135deg,
            #087f5b,
            #099268
        );

    color: white;

}


.btn-secondary {

    background: #edf2f0;

    color: #39443f;

}


/* STUDENT */

.student-box {

    display: flex;

    align-items: center;

    gap: 15px;

    padding: 15px;

    border: 1px solid #e6ece9;

    border-radius: 12px;

    margin-top: 10px;

}


.student-photo {

    width: 55px;

    height: 55px;

    object-fit: cover;

    border-radius: 50%;

    background: #edf1ef;

}


.student-name {

    font-weight: bold;

}


.student-meta {

    color: #7b8580;

    font-size: 12px;

}


/* SUBJECT */

.subject-card {

    border: 1px solid #e4ebe8;

    border-radius: 13px;

    overflow: hidden;

    margin-bottom: 15px;

}


.subject-header {

    padding: 15px;

    background: #f5faf8;

    display: flex;

    justify-content: space-between;

    align-items: center;

    gap: 10px;

}


.subject-header h3 {

    margin: 0;

    font-size: 15px;

}


.subject-code {

    color: #087f5b;

    font-size: 11px;

}


.subject-body {

    padding: 15px;

}


.marks-grid {

    display: grid;

    grid-template-columns:
        repeat(3, 1fr);

    gap: 12px;

}


.mark-group label {

    font-size: 11px;

}


.mark-group small {

    display: block;

    color: #8a9691;

    margin-top: 3px;

    font-size: 9px;

}


.absent-box {

    margin-top: 13px;

    padding: 10px;

    border-radius: 8px;

    background: #fff5f5;

    color: #c92a2a;

    font-size: 12px;

}


.absent-box input {

    width: auto;

    margin-right: 5px;

}


/* ALERT */

.alert {

    padding: 14px 16px;

    border-radius: 10px;

    margin-bottom: 20px;

}


.alert-error {

    background: #fff0f0;

    color: #c92a2a;

    border: 1px solid #ffd5d5;

}


.info {

    padding: 14px;

    border-radius: 10px;

    background: #eef7ff;

    color: #1864ab;

    margin-bottom: 20px;

}


/* ACTIONS */

.form-actions {

    display: flex;

    gap: 10px;

    justify-content: flex-end;

    margin-top: 25px;

}


/* MOBILE */

@media(max-width:700px) {

    .container {

        width: 94%;

        padding-top: 20px;

    }

    .header {

        padding: 14px;

    }

    .header strong {

        font-size: 14px;

    }

    .title h1 {

        font-size: 22px;

    }

    .form-row {

        grid-template-columns: 1fr;

    }

    .marks-grid {

        grid-template-columns: 1fr;

    }

    .subject-header {

        align-items: flex-start;

        flex-direction: column;

    }

    .form-actions {

        flex-direction: column;

    }

    .btn {

        width: 100%;

    }

}

</style>

</head>


<body>


<header class="header">

<strong>
    🏫 Ranigonj High School
</strong>

<a href="results.php">
    ← Results
</a>

</header>


<div class="container">


<div class="title">

<h1>
    ➕ Add Student Result
</h1>

<p>
    Examination Result Management
</p>

</div>


<?php if ($error): ?>

<div class="alert alert-error">

❌
<?= htmlspecialchars($error) ?>

</div>

<?php endif; ?>


<!-- EXAM SELECT -->

<div class="card">

<h3>
    1️⃣ Examination নির্বাচন
</h3>


<form method="GET">

<div class="form-row">

<div>

<label>
    Examination
</label>

<select
    name="exam_id"
    onchange="this.form.submit()"
    required
>

<option value="">
    Select Examination
</option>


<?php foreach ($exams as $exam): ?>

<option
    value="<?= (int)$exam["id"] ?>"
    <?= $examId == $exam["id"]
        ? "selected"
        : "" ?>
>

<?= htmlspecialchars(
    $exam["name"]
) ?>

 —
<?= htmlspecialchars(
    $exam["class_name"]
) ?>

</option>

<?php endforeach; ?>

</select>

</div>

</div>

</form>

</div>


<?php if ($selectedExam): ?>


<!-- EXAM INFO -->

<div class="card">

<h3>
    📚 <?= htmlspecialchars(
        $selectedExam["name"]
    ) ?>
</h3>

<p>

🏫 Class:
<strong>
<?= htmlspecialchars(
    $selectedExam["class_name"]
) ?>
</strong>

</p>

</div>


<!-- STUDENT SELECT -->

<div class="card">

<h3>
    2️⃣ Student নির্বাচন
</h3>


<form method="GET">

<input
    type="hidden"
    name="exam_id"
    value="<?= (int)$examId ?>"
>


<select
    name="student_id"
    onchange="this.form.submit()"
    required
>

<option value="">
    Select Student
</option>


<?php foreach ($students as $student): ?>

<option
    value="<?= (int)$student["id"] ?>"
    <?= $studentId == $student["id"]
        ? "selected"
        : "" ?>
>

Roll:
<?= htmlspecialchars(
    $student["roll"]
) ?>

 —
<?= htmlspecialchars(
    $student["name"]
) ?>

 —
ID:
<?= htmlspecialchars(
    $student["student_id"]
) ?>

</option>

<?php endforeach; ?>

</select>

</form>


<?php if ($studentId > 0): ?>

<?php

$currentStudent = null;

foreach ($students as $student) {

    if (
        (int)$student["id"] ===
        $studentId
    ) {

        $currentStudent = $student;

        break;

    }

}

?>


<?php if ($currentStudent): ?>

<div class="student-box">


<?php if (
    !empty($currentStudent["photo"])
): ?>

<img
    src="../uploads/students/<?= htmlspecialchars(
        $currentStudent["photo"]
    ) ?>"
    class="student-photo"
>

<?php else: ?>

<div class="student-photo"></div>

<?php endif; ?>


<div>

<div class="student-name">

<?= htmlspecialchars(
    $currentStudent["name"]
) ?>

</div>


<div class="student-meta">

Student ID:
<?= htmlspecialchars(
    $currentStudent["student_id"]
) ?>

&nbsp; • &nbsp;

Roll:
<?= htmlspecialchars(
    $currentStudent["roll"]
) ?>

<?php if (
    !empty($currentStudent["section_name"])
): ?>

&nbsp; • &nbsp;

Section:
<?= htmlspecialchars(
    $currentStudent["section_name"]
) ?>

<?php endif; ?>

</div>

</div>

</div>

<?php endif; ?>

<?php endif; ?>


</div>


<?php if ($studentId > 0 && !empty($examSubjects)): ?>


<!-- MARKS FORM -->

<form method="POST">

<input
    type="hidden"
    name="exam_id"
    value="<?= (int)$examId ?>"
>

<input
    type="hidden"
    name="student_id"
    value="<?= (int)$studentId ?>"
>

<input
    type="hidden"
    name="enrollment_id"
    value="<?= (int)(
        $currentStudent["enrollment_id"]
        ?? 0
    ) ?>"
>


<div class="card">

<h3>
    3️⃣ Subject-wise Marks
</h3>

<div class="info">

💡 প্রতিটি Subject-এর CQ, MCQ এবং Practical
marks দিন। কোনো শিক্ষার্থী অনুপস্থিত হলে
<strong>Absent</strong> নির্বাচন করুন।

</div>


<?php foreach ($examSubjects as $subject): ?>


<?php

$cqFull =
    (float)$subject["cq_marks"];

$mcqFull =
    (float)$subject["mcq_marks"];

$practicalFull =
    (float)$subject["practical_marks"];

?>


<div class="subject-card">


<div class="subject-header">

<h3>

<?= htmlspecialchars(
    $subject["subject_name"]
) ?>

</h3>


<div class="subject-code">

<?= !empty($subject["subject_code"])
    ? htmlspecialchars(
        $subject["subject_code"]
    )
    : ""
?>

&nbsp; • &nbsp;

Full:
<?= htmlspecialchars(
    $subject["full_marks"]
) ?>

&nbsp; • &nbsp;

Pass:
<?= htmlspecialchars(
    $subject["pass_marks"]
) ?>

</div>

</div>


<div class="subject-body">


<div class="marks-grid">


<div class="mark-group">

<label>
    CQ Marks
</label>

<input
    type="number"
    name="marks[<?= (int)$subject["id"] ?>][cq]"
    min="0"
    max="<?= $cqFull ?>"
    step="0.01"
    value="0"
>

<small>
    Full Marks:
    <?= $cqFull ?>
</small>

</div>


<div class="mark-group">

<label>
    MCQ Marks
</label>

<input
    type="number"
    name="marks[<?= (int)$subject["id"] ?>][mcq]"
    min="0"
    max="<?= $mcqFull ?>"
    step="0.01"
    value="0"
>

<small>
    Full Marks:
    <?= $mcqFull ?>
</small>

</div>


<div class="mark-group">

<label>
    Practical Marks
</label>

<input
    type="number"
    name="marks[<?= (int)$subject["id"] ?>][practical]"
    min="0"
    max="<?= $practicalFull ?>"
    step="0.01"
    value="0"
>

<small>
    Full Marks:
    <?= $practicalFull ?>
</small>

</div>


</div>


<div class="absent-box">

<label>

<input
    type="checkbox"
    name="marks[<?= (int)$subject["id"] ?>][is_absent]"
    value="1"
>

🚫 শিক্ষার্থী এই Subject-এ অনুপস্থিত

</label>

</div>


</div>

</div>


<?php endforeach; ?>


<div class="form-actions">


<a
    href="results.php?exam_id=<?= (int)$examId ?>"
    class="btn btn-secondary"
>

Cancel

</a>


<button
    type="submit"
    name="save_result"
    class="btn btn-primary"
    onclick="
        return confirm(
            'এই শিক্ষার্থীর Result Save করবেন?'
        );
    "
>

💾 Save Result

</button>


</div>


</div>

</form>


<?php elseif (
    $studentId > 0 &&
    empty($examSubjects)
): ?>


<div class="card">

<div class="info">

⚠️ এই Examination-এর জন্য কোনো Subject
configure করা হয়নি।

</div>

</div>

<?php endif; ?>


<?php endif; ?>


</div>


</body>

</html>