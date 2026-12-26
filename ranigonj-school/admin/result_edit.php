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
| Get IDs
|--------------------------------------------------------------------------
*/

$resultId = (int)(
    $_GET["id"]
    ?? $_POST["result_id"]
    ?? 0
);

if ($resultId <= 0) {

    header("Location: results.php");
    exit;

}


/*
|--------------------------------------------------------------------------
| Variables
|--------------------------------------------------------------------------
*/

$error = "";


/*
|--------------------------------------------------------------------------
| Get Existing Result
|--------------------------------------------------------------------------
*/

try {

    $stmt = $pdo->prepare("
        SELECT

            r.*,

            s.student_id AS student_code,
            s.name AS student_name,
            s.photo,

            se.roll,

            sec.name AS section_name,

            e.name AS exam_name,
            e.exam_type,
            e.class_id,

            c.name AS class_name

        FROM results r

        INNER JOIN students s
            ON s.id = r.student_id

        LEFT JOIN student_enrollments se
            ON se.id = r.enrollment_id

        LEFT JOIN sections sec
            ON sec.id = se.section_id

        INNER JOIN exams e
            ON e.id = r.exam_id

        LEFT JOIN classes c
            ON c.id = e.class_id

        WHERE r.id = ?

        LIMIT 1
    ");

    $stmt->execute([$resultId]);

    $result = $stmt->fetch(PDO::FETCH_ASSOC);


} catch (PDOException $e) {

    die(
        "Database Error: " .
        htmlspecialchars($e->getMessage())
    );

}


if (!$result) {

    die("Result পাওয়া যায়নি।");

}


$examId = (int)$result["exam_id"];

$studentId = (int)$result["student_id"];

$enrollmentId = (int)$result["enrollment_id"];


/*
|--------------------------------------------------------------------------
| Get Exam Subjects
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

        sub.name AS subject_name,
        sub.code AS subject_code

    FROM exam_subjects es

    INNER JOIN subjects sub
        ON sub.id = es.subject_id

    WHERE es.exam_id = ?

    ORDER BY es.id ASC
");

$stmt->execute([$examId]);

$examSubjects = $stmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| Get Existing Marks
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT *

    FROM marks

    WHERE exam_id = ?
      AND student_id = ?

    ORDER BY exam_subject_id ASC
");

$stmt->execute([
    $examId,
    $studentId
]);

$existingMarks = $stmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| Convert Marks Into Array
|--------------------------------------------------------------------------
*/

$marksBySubject = [];

foreach ($existingMarks as $mark) {

    $marksBySubject[
        (int)$mark["exam_subject_id"]
    ] = $mark;

}


/*
|--------------------------------------------------------------------------
| Update Result
|--------------------------------------------------------------------------
*/

if (
    $_SERVER["REQUEST_METHOD"] === "POST"
    &&
    isset($_POST["update_result"])
) {

    $marksData =
        $_POST["marks"] ?? [];


    try {

        /*
        |--------------------------------------------------------------------------
        | Calculate
        |--------------------------------------------------------------------------
        */

        $totalMarks = 0;

        $obtainedMarks = 0;

        $failedSubjects = [];

        $hasFail = false;

        $hasAbsent = false;


        foreach ($examSubjects as $subject) {

            $subjectId =
                (int)$subject["id"];

            $mark =
                $marksData[$subjectId]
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


            /*
            |--------------------------------------------------------------------------
            | Full Marks
            |--------------------------------------------------------------------------
            */

            $cqFull =
                (float)$subject["cq_marks"];

            $mcqFull =
                (float)$subject["mcq_marks"];

            $practicalFull =
                (float)$subject["practical_marks"];

            $fullMarks =
                (float)$subject["full_marks"];

            $passMarks =
                (float)$subject["pass_marks"];


            /*
            |--------------------------------------------------------------------------
            | Prevent Excess Marks
            |--------------------------------------------------------------------------
            */

            if ($cq < 0) {
                $cq = 0;
            }

            if ($mcq < 0) {
                $mcq = 0;
            }

            if ($practical < 0) {
                $practical = 0;
            }


            if ($cq > $cqFull) {
                $cq = $cqFull;
            }

            if ($mcq > $mcqFull) {
                $mcq = $mcqFull;
            }

            if ($practical > $practicalFull) {
                $practical = $practicalFull;
            }


            /*
            |--------------------------------------------------------------------------
            | Subject Total
            |--------------------------------------------------------------------------
            */

            $subjectTotal =
                $cq +
                $mcq +
                $practical;


            /*
            |--------------------------------------------------------------------------
            | Check Fail
            |--------------------------------------------------------------------------
            */

            if ($isAbsent) {

                $hasAbsent = true;

            } else {

                if (
                    $subjectTotal <
                    $passMarks
                ) {

                    $hasFail = true;

                    $failedSubjects[] =
                        $subject["subject_name"];

                }

            }


            $totalMarks +=
                $fullMarks;

            $obtainedMarks +=
                $subjectTotal;

        }


        /*
        |--------------------------------------------------------------------------
        | Percentage
        |--------------------------------------------------------------------------
        */

        $percentage = 0;

        if ($totalMarks > 0) {

            $percentage =
                (
                    $obtainedMarks /
                    $totalMarks
                ) * 100;

        }


        /*
        |--------------------------------------------------------------------------
        | GPA & Grade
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
            ? implode(
                ", ",
                $failedSubjects
            )
            : null;


        /*
        |--------------------------------------------------------------------------
        | Start Transaction
        |--------------------------------------------------------------------------
        */

        $pdo->beginTransaction();


        /*
        |--------------------------------------------------------------------------
        | Update Results Table
        |--------------------------------------------------------------------------
        */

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
        | Insert Updated Marks
        |--------------------------------------------------------------------------
        */

        foreach ($examSubjects as $subject) {

            $subjectId =
                (int)$subject["id"];

            $mark =
                $marksData[$subjectId]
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


            if ($cq < 0) {
                $cq = 0;
            }

            if ($mcq < 0) {
                $mcq = 0;
            }

            if ($practical < 0) {
                $practical = 0;
            }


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
            | Insert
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

                $subjectId,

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
        | Redirect
        |--------------------------------------------------------------------------
        */

        header(
            "Location: results.php?exam_id=" .
            $examId .
            "&student_id=" .
            $studentId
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
    Edit Result | Ranigonj High School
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

    align-items: center;

    justify-content: space-between;

    box-shadow:
        0 4px 15px rgba(0,0,0,.12);

}


.header strong {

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

    border-radius: 16px;

    box-shadow:
        0 7px 25px rgba(0,0,0,.06);

    margin-bottom: 20px;

}


/* STUDENT */

.student-box {

    display: flex;

    align-items: center;

    gap: 16px;

    padding: 18px;

    background: #f7faf9;

    border-radius: 12px;

}


.student-photo {

    width: 70px;

    height: 70px;

    border-radius: 50%;

    object-fit: cover;

    background: #e9ecef;

}


.student-name {

    font-size: 20px;

    font-weight: bold;

    margin-bottom: 5px;

}


.student-meta {

    color: #68736e;

    font-size: 13px;

}


/* EXAM */

.exam-info {

    display: grid;

    grid-template-columns:
        repeat(3, 1fr);

    gap: 12px;

}


.exam-box {

    background: #f7faf9;

    padding: 15px;

    border-radius: 10px;

}


.exam-box small {

    display: block;

    color: #7c8782;

    margin-bottom: 5px;

}


.exam-box strong {

    color: #087f5b;

}


/* ERROR */

.error {

    padding: 15px;

    margin-bottom: 20px;

    background: #fff0f0;

    color: #c92a2a;

    border-radius: 10px;

    border: 1px solid #ffd8d8;

}


/* SUBJECT */

.subject-card {

    border: 1px solid #e1e9e5;

    border-radius: 13px;

    overflow: hidden;

    margin-bottom: 15px;

}


.subject-header {

    background: #f5faf8;

    padding: 15px;

    display: flex;

    justify-content: space-between;

    align-items: center;

    gap: 10px;

}


.subject-header h3 {

    margin: 0;

    font-size: 16px;

}


.subject-code {

    color: #087f5b;

    font-size: 12px;

}


.subject-body {

    padding: 16px;

}


.marks-grid {

    display: grid;

    grid-template-columns:
        repeat(3, 1fr);

    gap: 12px;

}


.mark-group label {

    display: block;

    font-weight: bold;

    font-size: 12px;

    margin-bottom: 6px;

}


.mark-group input {

    width: 100%;

    padding: 11px;

    border: 1px solid #d9e1dd;

    border-radius: 8px;

    outline: none;

}


.mark-group input:focus {

    border-color: #087f5b;

}


.mark-group small {

    display: block;

    color: #8b9691;

    font-size: 10px;

    margin-top: 4px;

}


/* ABSENT */

.absent-box {

    margin-top: 14px;

    padding: 11px;

    background: #fff5f5;

    border-radius: 8px;

    color: #c92a2a;

    font-size: 13px;

}


.absent-box input {

    width: auto;

    margin-right: 5px;

}


/* BUTTON */

.actions {

    display: flex;

    justify-content: flex-end;

    gap: 10px;

    margin-top: 25px;

}


.btn {

    border: none;

    padding: 12px 20px;

    border-radius: 8px;

    font-weight: bold;

    text-decoration: none;

    cursor: pointer;

    display: inline-block;

}


.btn-save {

    background:
        linear-gradient(
            135deg,
            #087f5b,
            #099268
        );

    color: white;

}


.btn-cancel {

    background: #edf2f0;

    color: #39443f;

}


/* MOBILE */

@media(max-width:700px) {

    .container {

        width: 94%;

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


    .exam-info {

        grid-template-columns: 1fr;

    }


    .marks-grid {

        grid-template-columns: 1fr;

    }


    .subject-header {

        align-items: flex-start;

        flex-direction: column;

    }


    .actions {

        flex-direction: column;

    }


    .btn {

        width: 100%;

        text-align: center;

    }

}

</style>

</head>


<body>


<header class="header">

<strong>
    🏫 Ranigonj High School
</strong>


<a
    href="results.php?exam_id=<?= $examId ?>"
>

← Results

</a>

</header>


<div class="container">


<div class="title">

<h1>
    ✏️ Edit Student Result
</h1>

<p>
    Result-এর Marks পরিবর্তন ও Update করুন
</p>

</div>


<?php if ($error): ?>

<div class="error">

❌

<?= htmlspecialchars($error) ?>

</div>

<?php endif; ?>


<!-- STUDENT -->

<div class="card">


<h3>
    👨‍🎓 Student Information
</h3>


<div class="student-box">


<?php if (
    !empty($result["photo"])
): ?>

<img
    src="../uploads/students/<?= htmlspecialchars(
        $result["photo"]
    ) ?>"
    class="student-photo"
>

<?php else: ?>

<div class="student-photo"></div>

<?php endif; ?>


<div>

<div class="student-name">

<?= htmlspecialchars(
    $result["student_name"]
) ?>

</div>


<div class="student-meta">

Student ID:
<?= htmlspecialchars(
    $result["student_code"]
) ?>

&nbsp; • &nbsp;

Roll:
<?= htmlspecialchars(
    $result["roll"] ?? "—"
) ?>

&nbsp; • &nbsp;

Section:
<?= htmlspecialchars(
    $result["section_name"] ?? "—"
) ?>

</div>

</div>


</div>

</div>


<!-- EXAM -->

<div class="card">


<h3>
    📝 Examination Information
</h3>


<div class="exam-info">


<div class="exam-box">

<small>
    Examination
</small>

<strong>

<?= htmlspecialchars(
    $result["exam_name"]
) ?>

</strong>

</div>


<div class="exam-box">

<small>
    Class
</small>

<strong>

<?= htmlspecialchars(
    $result["class_name"] ?? "—"
) ?>

</strong>

</div>


<div class="exam-box">

<small>
    Current Result
</small>

<strong>

<?= htmlspecialchars(
    strtoupper(
        $result["result_status"]
    )
) ?>

</strong>

</div>


</div>

</div>


<!-- MARKS -->

<form method="POST">


<input
    type="hidden"
    name="result_id"
    value="<?= $resultId ?>"
>


<div class="card">


<h3>
    📚 Subject-wise Marks
</h3>


<?php if (
    empty($examSubjects)
): ?>


<div class="error">

⚠️ এই Examination-এর কোনো Subject পাওয়া যায়নি।

</div>


<?php else: ?>


<?php foreach (
    $examSubjects as $subject
): ?>


<?php

$subjectId =
    (int)$subject["id"];


$current =
    $marksBySubject[$subjectId]
    ?? null;


$currentCQ =
    $current
    ? $current["cq_marks"]
    : 0;


$currentMCQ =
    $current
    ? $current["mcq_marks"]
    : 0;


$currentPractical =
    $current
    ? $current["practical_marks"]
    : 0;


$currentAbsent =
    $current
    ? (int)$current["is_absent"]
    : 0;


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

<?php if (
    !empty($subject["subject_code"])
): ?>

<?= htmlspecialchars(
    $subject["subject_code"]
) ?>

&nbsp; • &nbsp;

<?php endif; ?>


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
    name="marks[<?= $subjectId ?>][cq]"
    value="<?= htmlspecialchars(
        $currentCQ
    ) ?>"
    min="0"
    max="<?= $cqFull ?>"
    step="0.01"
>


<small>
    Full: <?= $cqFull ?>
</small>

</div>


<div class="mark-group">

<label>
    MCQ Marks
</label>


<input
    type="number"
    name="marks[<?= $subjectId ?>][mcq]"
    value="<?= htmlspecialchars(
        $currentMCQ
    ) ?>"
    min="0"
    max="<?= $mcqFull ?>"
    step="0.01"
>


<small>
    Full: <?= $mcqFull ?>
</small>

</div>


<div class="mark-group">

<label>
    Practical Marks
</label>


<input
    type="number"
    name="marks[<?= $subjectId ?>][practical]"
    value="<?= htmlspecialchars(
        $currentPractical
    ) ?>"
    min="0"
    max="<?= $practicalFull ?>"
    step="0.01"
>


<small>
    Full: <?= $practicalFull ?>
</small>

</div>


</div>


<div class="absent-box">


<label>

<input
    type="checkbox"
    name="marks[<?= $subjectId ?>][is_absent]"
    value="1"

    <?= $currentAbsent === 1
        ? "checked"
        : "" ?>
>


🚫 এই Subject-এ শিক্ষার্থী অনুপস্থিত

</label>


</div>


</div>

</div>


<?php endforeach; ?>


<div class="actions">


<a
    href="results.php?exam_id=<?= $examId ?>"
    class="btn btn-cancel"
>

Cancel

</a>


<button
    type="submit"
    name="update_result"
    class="btn btn-save"
    onclick="
        return confirm(
            'Result-এর পরিবর্তনগুলো Save করবেন?'
        );
    "
>

💾 Update Result

</button>


</div>


<?php endif; ?>


</div>


</form>


</div>


</body>

</html>