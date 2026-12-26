<?php

session_start();

require_once "../config/database.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}


/*
|--------------------------------------------------------------------------
| Get Assignment ID
|--------------------------------------------------------------------------
*/

$assignmentId = (int)($_GET["id"] ?? $_POST["id"] ?? 0);

if ($assignmentId <= 0) {
    die("Invalid Assignment ID.");
}


/*
|--------------------------------------------------------------------------
| Helper
|--------------------------------------------------------------------------
*/

function e($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}


/*
|--------------------------------------------------------------------------
| Success / Error
|--------------------------------------------------------------------------
*/

$success = "";
$error = "";


/*
|--------------------------------------------------------------------------
| Get Existing Assignment
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        ta.*,

        t.name AS teacher_name,
        t.teacher_id AS teacher_code,

        c.name AS class_name,

        sub.name AS subject_name,

        ay.year AS academic_year,

        sec.name AS section_name

    FROM teacher_assignments ta

    INNER JOIN teachers t
        ON t.id = ta.teacher_id

    INNER JOIN classes c
        ON c.id = ta.class_id

    INNER JOIN subjects sub
        ON sub.id = ta.subject_id

    INNER JOIN academic_years ay
        ON ay.id = ta.academic_year_id

    LEFT JOIN sections sec
        ON sec.id = ta.section_id

    WHERE ta.id = ?

    LIMIT 1
");

$stmt->execute([$assignmentId]);

$assignment = $stmt->fetch(PDO::FETCH_ASSOC);


if (!$assignment) {
    die("Teacher Assignment not found.");
}


/*
|--------------------------------------------------------------------------
| Update Assignment
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $teacherId = (int)($_POST["teacher_id"] ?? 0);
    $classId = (int)($_POST["class_id"] ?? 0);
    $subjectId = (int)($_POST["subject_id"] ?? 0);
    $academicYearId = (int)($_POST["academic_year_id"] ?? 0);

    $sectionId = !empty($_POST["section_id"])
        ? (int)$_POST["section_id"]
        : null;

    $status = $_POST["status"] ?? "active";


    /*
    |--------------------------------------------------------------------------
    | Validation
    |--------------------------------------------------------------------------
    */

    if (
        $teacherId <= 0 ||
        $classId <= 0 ||
        $subjectId <= 0 ||
        $academicYearId <= 0
    ) {

        $error = "সব required field সঠিকভাবে নির্বাচন করুন।";

    } elseif (!in_array($status, ["active", "inactive"], true)) {

        $error = "Invalid status.";

    } else {

        try {

            /*
            |--------------------------------------------------------------------------
            | Check Duplicate Assignment
            |--------------------------------------------------------------------------
            */

            if ($sectionId === null) {

                $duplicateStmt = $pdo->prepare("
                    SELECT id

                    FROM teacher_assignments

                    WHERE
                        teacher_id = ?
                        AND class_id = ?
                        AND subject_id = ?
                        AND academic_year_id = ?
                        AND section_id IS NULL
                        AND id != ?

                    LIMIT 1
                ");

                $duplicateStmt->execute([
                    $teacherId,
                    $classId,
                    $subjectId,
                    $academicYearId,
                    $assignmentId
                ]);

            } else {

                $duplicateStmt = $pdo->prepare("
                    SELECT id

                    FROM teacher_assignments

                    WHERE
                        teacher_id = ?
                        AND class_id = ?
                        AND subject_id = ?
                        AND academic_year_id = ?
                        AND section_id = ?
                        AND id != ?

                    LIMIT 1
                ");

                $duplicateStmt->execute([
                    $teacherId,
                    $classId,
                    $subjectId,
                    $academicYearId,
                    $sectionId,
                    $assignmentId
                ]);
            }


            $duplicate = $duplicateStmt->fetch(PDO::FETCH_ASSOC);


            if ($duplicate) {

                $error =
                    "এই Teacher-এর জন্য একই Class, Subject, Academic Year ও Section-এর Assignment ইতিমধ্যে আছে।";

            } else {


                /*
                |--------------------------------------------------------------------------
                | Validate Subject Belongs To Class
                |--------------------------------------------------------------------------
                */

                $subjectCheck = $pdo->prepare("
                    SELECT id

                    FROM subjects

                    WHERE
                        id = ?
                        AND class_id = ?

                    LIMIT 1
                ");

                $subjectCheck->execute([
                    $subjectId,
                    $classId
                ]);


                if (!$subjectCheck->fetch()) {

                    $error =
                        "নির্বাচিত Subject এই Class-এর Subject নয়।";

                } else {


                    /*
                    |--------------------------------------------------------------------------
                    | Validate Section Belongs To Class
                    |--------------------------------------------------------------------------
                    */

                    if ($sectionId !== null) {

                        $sectionCheck = $pdo->prepare("
                            SELECT id

                            FROM sections

                            WHERE
                                id = ?
                                AND class_id = ?

                            LIMIT 1
                        ");

                        $sectionCheck->execute([
                            $sectionId,
                            $classId
                        ]);


                        if (!$sectionCheck->fetch()) {

                            $error =
                                "নির্বাচিত Section এই Class-এর নয়।";
                        }
                    }


                    if ($error === "") {


                        /*
                        |--------------------------------------------------------------------------
                        | Update
                        |--------------------------------------------------------------------------
                        */

                        $updateStmt = $pdo->prepare("
                            UPDATE teacher_assignments

                            SET
                                teacher_id = ?,
                                class_id = ?,
                                subject_id = ?,
                                academic_year_id = ?,
                                section_id = ?,
                                status = ?

                            WHERE id = ?
                        ");

                        $updateStmt->execute([
                            $teacherId,
                            $classId,
                            $subjectId,
                            $academicYearId,
                            $sectionId,
                            $status,
                            $assignmentId
                        ]);


                        $success =
                            "Teacher Assignment সফলভাবে Update হয়েছে।";


                        /*
                        |--------------------------------------------------------------------------
                        | Reload Assignment
                        |--------------------------------------------------------------------------
                        */

                        $stmt = $pdo->prepare("
                            SELECT
                                ta.*,

                                t.name AS teacher_name,
                                t.teacher_id AS teacher_code,

                                c.name AS class_name,

                                sub.name AS subject_name,

                                ay.year AS academic_year,

                                sec.name AS section_name

                            FROM teacher_assignments ta

                            INNER JOIN teachers t
                                ON t.id = ta.teacher_id

                            INNER JOIN classes c
                                ON c.id = ta.class_id

                            INNER JOIN subjects sub
                                ON sub.id = ta.subject_id

                            INNER JOIN academic_years ay
                                ON ay.id = ta.academic_year_id

                            LEFT JOIN sections sec
                                ON sec.id = ta.section_id

                            WHERE ta.id = ?

                            LIMIT 1
                        ");

                        $stmt->execute([
                            $assignmentId
                        ]);

                        $assignment =
                            $stmt->fetch(PDO::FETCH_ASSOC);
                    }
                }
            }

        } catch (PDOException $e) {

            if ((int)$e->errorInfo[1] === 1062) {

                $error =
                    "এই Assignment-এর duplicate entry আছে। অন্য তথ্য নির্বাচন করুন।";

            } else {

                $error =
                    "Database Error: " .
                    $e->getMessage();
            }
        }
    }
}


/*
|--------------------------------------------------------------------------
| Get Teachers
|--------------------------------------------------------------------------
*/

$teachersStmt = $pdo->query("
    SELECT
        id,
        teacher_id,
        name,
        designation

    FROM teachers

    WHERE status = 'active'

    ORDER BY name ASC
");

$teachers = $teachersStmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| Get Classes
|--------------------------------------------------------------------------
*/

$classesStmt = $pdo->query("
    SELECT
        id,
        name

    FROM classes

    ORDER BY id ASC
");

$classes = $classesStmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| Get Academic Years
|--------------------------------------------------------------------------
*/

$yearsStmt = $pdo->query("
    SELECT
        id,
        year

    FROM academic_years

    ORDER BY year DESC
");

$academicYears = $yearsStmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| Get Subjects
|--------------------------------------------------------------------------
*/

$subjectsStmt = $pdo->prepare("
    SELECT
        id,
        class_id,
        name,
        code

    FROM subjects

    WHERE status = 'active'

    ORDER BY class_id ASC, name ASC
");

$subjectsStmt->execute();

$subjects = $subjectsStmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| Get Sections
|--------------------------------------------------------------------------
*/

$sectionsStmt = $pdo->query("
    SELECT
        id,
        class_id,
        name

    FROM sections

    ORDER BY class_id ASC, name ASC
");

$sections = $sectionsStmt->fetchAll(PDO::FETCH_ASSOC);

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
    Edit Teacher Assignment | Ranigonj High School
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

    gap: 15px;

    box-shadow:
        0 4px 15px rgba(0,0,0,.12);
}

.header-title {

    font-size: 18px;

    font-weight: bold;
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

    max-width: 850px;

    margin: auto;

    padding: 30px 20px;
}


/* TITLE */

.page-title {

    margin-bottom: 20px;
}

.page-title h1 {

    margin: 0 0 6px;

    font-size: 27px;

    color: #087f5b;
}

.page-title p {

    margin: 0;

    color: #6c757d;
}


/* CARD */

.card {

    background: white;

    border-radius: 18px;

    padding: 25px;

    box-shadow:
        0 8px 30px rgba(0,0,0,.07);
}


/* CURRENT INFO */

.current-info {

    background: #f3faf7;

    border: 1px solid #d5eee4;

    border-radius: 12px;

    padding: 15px;

    margin-bottom: 22px;
}

.current-title {

    color: #087f5b;

    font-weight: bold;

    margin-bottom: 10px;
}

.current-grid {

    display: grid;

    grid-template-columns:
        repeat(2, 1fr);

    gap: 8px 20px;

    font-size: 13px;
}

.current-grid span {

    color: #6c757d;
}

.current-grid strong {

    color: #263238;
}


/* ALERT */

.alert {

    padding: 13px 15px;

    border-radius: 9px;

    margin-bottom: 18px;

    font-size: 14px;
}

.success {

    background: #d3f9d8;

    color: #2b8a3e;

    border: 1px solid #b2e2b8;
}

.error {

    background: #fff0f0;

    color: #c92a2a;

    border: 1px solid #ffc9c9;
}


/* FORM */

.form-grid {

    display: grid;

    grid-template-columns:
        1fr 1fr;

    gap: 18px;
}

.form-group {

    display: flex;

    flex-direction: column;

    gap: 7px;
}

.form-group.full {

    grid-column: 1 / -1;
}

label {

    font-weight: bold;

    font-size: 13px;

    color: #374151;
}

.required {

    color: #c92a2a;
}

select {

    width: 100%;

    padding: 12px 13px;

    border: 1px solid #d5dbe0;

    border-radius: 9px;

    background: white;

    font-size: 14px;

    outline: none;

    transition: .2s;
}

select:focus {

    border-color: #087f5b;

    box-shadow:
        0 0 0 3px rgba(8,127,91,.10);
}


/* HELP */

.help {

    color: #7b858e;

    font-size: 11px;

    line-height: 1.5;
}


/* BUTTONS */

.actions {

    display: flex;

    justify-content: space-between;

    gap: 12px;

    margin-top: 25px;

    padding-top: 20px;

    border-top: 1px solid #eee;
}

.btn {

    display: inline-block;

    text-decoration: none;

    border: none;

    padding: 12px 20px;

    border-radius: 9px;

    font-weight: bold;

    cursor: pointer;

    font-size: 14px;
}

.cancel {

    background: #edf0f2;

    color: #374151;
}

.save {

    background:
        linear-gradient(
            135deg,
            #087f5b,
            #099268
        );

    color: white;

    box-shadow:
        0 5px 15px rgba(8,127,91,.20);
}


/* STATUS BADGE */

.badge {

    display: inline-block;

    padding: 5px 10px;

    border-radius: 20px;

    font-size: 11px;

    font-weight: bold;
}

.badge-active {

    background: #d3f9d8;

    color: #2b8a3e;
}

.badge-inactive {

    background: #ffe3e3;

    color: #c92a2a;
}


/* MOBILE */

@media(max-width:650px) {

    .header {

        padding: 15px;
    }

    .header-title {

        font-size: 15px;
    }

    .container {

        padding: 18px 12px;
    }

    .card {

        padding: 18px;
    }

    .form-grid {

        grid-template-columns: 1fr;
    }

    .form-group.full {

        grid-column: auto;
    }

    .current-grid {

        grid-template-columns: 1fr;
    }

    .actions {

        flex-direction: column-reverse;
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

<div class="header-title">

🏫 Ranigonj High School

</div>


<a href="teacher_assignments.php">

← Assignments

</a>

</header>


<div class="container">


<div class="page-title">

<h1>
    ✏️ Edit Teacher Assignment
</h1>

<p>
    Teacher, Class, Subject, Section ও Academic Year পরিবর্তন করুন।
</p>

</div>


<div class="card">


<!-- CURRENT -->

<div class="current-info">

<div class="current-title">

📌 Current Assignment

</div>


<div class="current-grid">


<div>

<span>
Teacher:
</span>

<strong>
    <?= e($assignment["teacher_name"]) ?>
</strong>

</div>


<div>

<span>
Teacher ID:
</span>

<strong>
    <?= e($assignment["teacher_code"]) ?>
</strong>

</div>


<div>

<span>
Class:
</span>

<strong>
    <?= e($assignment["class_name"]) ?>
</strong>

</div>


<div>

<span>
Subject:
</span>

<strong>
    <?= e($assignment["subject_name"]) ?>
</strong>

</div>


<div>

<span>
Academic Year:
</span>

<strong>
    <?= e($assignment["academic_year"]) ?>
</strong>

</div>


<div>

<span>
Section:
</span>

<strong>
    <?= e($assignment["section_name"] ?? "All Sections") ?>
</strong>

</div>


<div>

<span>
Status:
</span>

<strong>

<?php if ($assignment["status"] === "active"): ?>

<span class="badge badge-active">
    Active
</span>

<?php else: ?>

<span class="badge badge-inactive">
    Inactive
</span>

<?php endif; ?>

</strong>

</div>


</div>

</div>


<!-- ALERTS -->

<?php if ($success): ?>

<div class="alert success">

✅ <?= e($success) ?>

</div>

<?php endif; ?>


<?php if ($error): ?>

<div class="alert error">

❌ <?= e($error) ?>

</div>

<?php endif; ?>


<!-- FORM -->

<form
    method="POST"
    action="teacher_assignment_edit.php?id=<?= $assignmentId ?>"
>


<input
    type="hidden"
    name="id"
    value="<?= $assignmentId ?>"
>


<div class="form-grid">


<!-- TEACHER -->

<div class="form-group full">

<label>

👨‍🏫 Teacher

<span class="required">*</span>

</label>


<select
    name="teacher_id"
    required
>

<option value="">
    Select Teacher
</option>


<?php foreach ($teachers as $teacher): ?>

<option
    value="<?= (int)$teacher["id"] ?>"

    <?= (int)$teacher["id"] === (int)$assignment["teacher_id"]
        ? "selected"
        : "" ?>
>

<?= e($teacher["name"]) ?>

<?php if (!empty($teacher["teacher_id"])): ?>

—
<?= e($teacher["teacher_id"]) ?>

<?php endif; ?>

<?php if (!empty($teacher["designation"])): ?>

(
<?= e($teacher["designation"]) ?>
)

<?php endif; ?>

</option>

<?php endforeach; ?>

</select>

</div>


<!-- CLASS -->

<div class="form-group">

<label>

🏫 Class

<span class="required">*</span>

</label>


<select
    name="class_id"
    id="class_id"
    required
>

<option value="">
    Select Class
</option>


<?php foreach ($classes as $class): ?>

<option
    value="<?= (int)$class["id"] ?>"

    <?= (int)$class["id"] === (int)$assignment["class_id"]
        ? "selected"
        : "" ?>
>

<?= e($class["name"]) ?>

</option>

<?php endforeach; ?>

</select>

</div>


<!-- SUBJECT -->

<div class="form-group">

<label>

📚 Subject

<span class="required">*</span>

</label>


<select
    name="subject_id"
    id="subject_id"
    required
>

<option value="">
    Select Subject
</option>


<?php foreach ($subjects as $subject): ?>

<option
    value="<?= (int)$subject["id"] ?>"

    data-class-id="<?= (int)$subject["class_id"] ?>"

    <?= (int)$subject["id"] === (int)$assignment["subject_id"]
        ? "selected"
        : "" ?>
>

<?= e($subject["name"]) ?>

<?php if (!empty($subject["code"])): ?>

—
<?= e($subject["code"]) ?>

<?php endif; ?>

</option>

<?php endforeach; ?>

</select>

<div class="help">

Subject শুধুমাত্র নির্বাচিত Class অনুযায়ী দেখানো হবে।

</div>

</div>


<!-- ACADEMIC YEAR -->

<div class="form-group">

<label>

📅 Academic Year

<span class="required">*</span>

</label>


<select
    name="academic_year_id"
    required
>

<option value="">
    Select Academic Year
</option>


<?php foreach ($academicYears as $year): ?>

<option
    value="<?= (int)$year["id"] ?>"

    <?= (int)$year["id"] === (int)$assignment["academic_year_id"]
        ? "selected"
        : "" ?>
>

<?= e($year["year"]) ?>

</option>

<?php endforeach; ?>

</select>

</div>


<!-- SECTION -->

<div class="form-group">

<label>

🏷️ Section

</label>


<select
    name="section_id"
    id="section_id"
>

<option value="">
    All Sections
</option>


<?php foreach ($sections as $section): ?>

<option
    value="<?= (int)$section["id"] ?>"

    data-class-id="<?= (int)$section["class_id"] ?>"

    <?= !empty($assignment["section_id"]) &&
        (int)$section["id"] === (int)$assignment["section_id"]
        ? "selected"
        : "" ?>
>

<?= e($section["name"]) ?>

</option>

<?php endforeach; ?>

</select>

<div class="help">

Section ফাঁকা রাখলে এই Teacher পুরো Class-এর জন্য assigned থাকবে।

</div>

</div>


<!-- STATUS -->

<div class="form-group">

<label>

⚙️ Status

<span class="required">*</span>

</label>


<select
    name="status"
    required
>

<option
    value="active"
    <?= $assignment["status"] === "active"
        ? "selected"
        : "" ?>
>

Active

</option>


<option
    value="inactive"
    <?= $assignment["status"] === "inactive"
        ? "selected"
        : "" ?>
>

Inactive

</option>

</select>

</div>


</div>


<!-- ACTIONS -->

<div class="actions">


<a
    href="teacher_assignments.php"
    class="btn cancel"
>

← Cancel

</a>


<button
    type="submit"
    class="btn save"
>

💾 Update Assignment

</button>


</div>


</form>


</div>

</div>


<script>

/*
|--------------------------------------------------------------------------
| Dynamic Subject & Section
|--------------------------------------------------------------------------
*/

const classSelect =
    document.getElementById("class_id");

const subjectSelect =
    document.getElementById("subject_id");

const sectionSelect =
    document.getElementById("section_id");


function filterByClass() {

    const classId =
        classSelect.value;


    /*
    |--------------------------------------------------------------------------
    | Subject
    |--------------------------------------------------------------------------
    */

    Array.from(
        subjectSelect.options
    ).forEach(function(option) {

        if (option.value === "") {

            option.hidden = false;

            return;
        }

        option.hidden =
            option.dataset.classId !== classId;
    });


    /*
    |--------------------------------------------------------------------------
    | Section
    |--------------------------------------------------------------------------
    */

    Array.from(
        sectionSelect.options
    ).forEach(function(option) {

        if (option.value === "") {

            option.hidden = false;

            return;
        }

        option.hidden =
            option.dataset.classId !== classId;
    });


    /*
    |--------------------------------------------------------------------------
    | Check Selected Subject
    |--------------------------------------------------------------------------
    */

    const selectedSubject =
        subjectSelect.options[
            subjectSelect.selectedIndex
        ];


    if (
        selectedSubject &&
        selectedSubject.hidden
    ) {

        subjectSelect.value = "";
    }


    /*
    |--------------------------------------------------------------------------
    | Check Selected Section
    |--------------------------------------------------------------------------
    */

    const selectedSection =
        sectionSelect.options[
            sectionSelect.selectedIndex
        ];


    if (
        selectedSection &&
        selectedSection.hidden
    ) {

        sectionSelect.value = "";
    }

}


classSelect.addEventListener(
    "change",
    filterByClass
);


/*
|--------------------------------------------------------------------------
| Initial Filter
|--------------------------------------------------------------------------
*/

filterByClass();

</script>


</body>

</html>