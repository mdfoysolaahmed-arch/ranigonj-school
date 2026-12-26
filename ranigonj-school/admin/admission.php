<?php

session_start();
require_once "../config/database.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$success = "";
$error = "";

/*
|--------------------------------------------------------------------------
| Selected Class
|--------------------------------------------------------------------------
*/

$selectedClass = isset($_GET["class_id"]) ? (int)$_GET["class_id"] : 0;

/*
|--------------------------------------------------------------------------
| Academic Years
|--------------------------------------------------------------------------
*/

$years = $pdo->query("
    SELECT id, year, name
    FROM academic_years
    WHERE status = 'active'
    ORDER BY year DESC
")->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Classes
|--------------------------------------------------------------------------
*/

$classes = $pdo->query("
    SELECT id, name
    FROM classes
    WHERE status = 'active'
    ORDER BY sort_order ASC, id ASC
")->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Sections
|--------------------------------------------------------------------------
*/

$sections = [];

if ($selectedClass > 0) {

    $stmt = $pdo->prepare("
        SELECT id, name
        FROM sections
        WHERE class_id = ?
        AND status = 'active'
        ORDER BY id ASC
    ");

    $stmt->execute([$selectedClass]);

    $sections = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/*
|--------------------------------------------------------------------------
| Students
|--------------------------------------------------------------------------
|
| যেসব Student এখনো নির্বাচিত Academic Year-এ Enroll হয়নি
|--------------------------------------------------------------------------
*/

$students = [];

if (isset($_GET["academic_year_id"]) && (int)$_GET["academic_year_id"] > 0) {

    $yearId = (int)$_GET["academic_year_id"];

    $stmt = $pdo->prepare("
        SELECT
            s.id,
            s.student_id,
            s.name,
            s.father_name
        FROM students s

        WHERE s.status = 'active'

        AND NOT EXISTS (
            SELECT 1
            FROM student_enrollments se
            WHERE se.student_id = s.id
            AND se.academic_year_id = ?
            AND se.status = 'active'
        )

        ORDER BY s.name ASC
    ");

    $stmt->execute([$yearId]);

    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/*
|--------------------------------------------------------------------------
| Submit Admission
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $studentId = (int)($_POST["student_id"] ?? 0);
    $academicYearId = (int)($_POST["academic_year_id"] ?? 0);
    $classId = (int)($_POST["class_id"] ?? 0);
    $sectionId = (int)($_POST["section_id"] ?? 0);
    $admissionDate = $_POST["admission_date"] ?? date("Y-m-d");
    $remarks = trim($_POST["remarks"] ?? "");

    if (
        $studentId <= 0 ||
        $academicYearId <= 0 ||
        $classId <= 0 ||
        $sectionId <= 0
    ) {

        $error = "সব প্রয়োজনীয় তথ্য নির্বাচন করুন।";

    } else {

        try {

            $pdo->beginTransaction();

            /*
            |--------------------------------------------------------------------------
            | Check Student
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                SELECT id, student_id, name
                FROM students
                WHERE id = ?
                AND status = 'active'
                LIMIT 1
            ");

            $stmt->execute([$studentId]);

            $student = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$student) {
                throw new Exception("Student পাওয়া যায়নি।");
            }

            /*
            |--------------------------------------------------------------------------
            | Check Duplicate Enrollment
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                SELECT id
                FROM student_enrollments
                WHERE student_id = ?
                AND academic_year_id = ?
                AND status = 'active'
                LIMIT 1
            ");

            $stmt->execute([
                $studentId,
                $academicYearId
            ]);

            if ($stmt->fetch()) {
                throw new Exception(
                    "এই Student ইতোমধ্যে এই Academic Year-এ Enroll করা হয়েছে।"
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Automatic Roll
            |--------------------------------------------------------------------------
            |
            | ঐ Class + Section + Academic Year-এর সর্বশেষ Roll বের করবে
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                SELECT MAX(roll) AS max_roll
                FROM student_enrollments
                WHERE academic_year_id = ?
                AND class_id = ?
                AND section_id = ?
                AND status = 'active'
            ");

            $stmt->execute([
                $academicYearId,
                $classId,
                $sectionId
            ]);

            $result = $stmt->fetch(PDO::FETCH_ASSOC);

            $nextRoll = ((int)($result["max_roll"] ?? 0)) + 1;

            /*
            |--------------------------------------------------------------------------
            | Admission Number
            |--------------------------------------------------------------------------
            */

            $admissionNumber = "ADM-" .
                date("Y") . "-" .
                str_pad($studentId, 5, "0", STR_PAD_LEFT);

            /*
            |--------------------------------------------------------------------------
            | Insert Admission
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                INSERT INTO admissions
                (
                    student_id,
                    academic_year_id,
                    class_id,
                    section_id,
                    admission_date,
                    admission_number,
                    admission_status,
                    remarks,
                    processed_by
                )
                VALUES
                (
                    :student_id,
                    :academic_year_id,
                    :class_id,
                    :section_id,
                    :admission_date,
                    :admission_number,
                    'approved',
                    :remarks,
                    :processed_by
                )
            ");

            $stmt->execute([
                ":student_id" => $studentId,
                ":academic_year_id" => $academicYearId,
                ":class_id" => $classId,
                ":section_id" => $sectionId,
                ":admission_date" => $admissionDate,
                ":admission_number" => $admissionNumber,
                ":remarks" => $remarks ?: null,
                ":processed_by" => $_SESSION["user_id"]
            ]);

            /*
            |--------------------------------------------------------------------------
            | Insert Student Enrollment
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                INSERT INTO student_enrollments
                (
                    student_id,
                    academic_year_id,
                    class_id,
                    section_id,
                    roll,
                    status,
                    promotion_status
                )
                VALUES
                (
                    :student_id,
                    :academic_year_id,
                    :class_id,
                    :section_id,
                    :roll,
                    'active',
                    'pending'
                )
            ");

            $stmt->execute([
                ":student_id" => $studentId,
                ":academic_year_id" => $academicYearId,
                ":class_id" => $classId,
                ":section_id" => $sectionId,
                ":roll" => $nextRoll
            ]);

            /*
            |--------------------------------------------------------------------------
            | Update Student Admission Information
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                UPDATE students
                SET
                    admission_date = ?,
                    admission_type = 'new'
                WHERE id = ?
            ");

            $stmt->execute([
                $admissionDate,
                $studentId
            ]);

            $pdo->commit();

            $success =
                "Admission সফল হয়েছে! " .
                $student["name"] .
                " — Roll: " .
                $nextRoll .
                " — Admission No: " .
                $admissionNumber;

        } catch (Exception $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = $e->getMessage();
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

<title>Student Admission</title>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f4f7fb;
}

.header {
    background: #087f5b;
    color: white;
    padding: 18px 25px;

    display: flex;
    justify-content: space-between;
    align-items: center;
}

.header a {
    color: white;
    text-decoration: none;
    background: rgba(0,0,0,.2);
    padding: 9px 14px;
    border-radius: 7px;
}

.container {
    max-width: 900px;
    margin: 30px auto;
    padding: 0 20px;
}

.box {
    background: white;
    padding: 30px;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(0,0,0,.06);
}

h2 {
    margin-top: 0;
}

.grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px;
}

.full {
    grid-column: 1 / -1;
}

label {
    display: block;
    font-weight: bold;
    margin-bottom: 7px;
}

select,
input,
textarea {
    width: 100%;
    padding: 11px;
    border: 1px solid #ddd;
    border-radius: 7px;
    font-size: 15px;
}

textarea {
    min-height: 90px;
    resize: vertical;
}

button {
    width: 100%;
    margin-top: 20px;
    padding: 13px;
    border: none;
    border-radius: 8px;
    background: #087f5b;
    color: white;
    font-size: 16px;
    cursor: pointer;
}

.success {
    background: #e7f7ed;
    color: #087f5b;
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 20px;
}

.error {
    background: #ffe5e5;
    color: #c00;
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 20px;
}

.info {
    background: #eef6ff;
    padding: 12px;
    border-radius: 7px;
    margin-bottom: 20px;
}

@media(max-width:650px) {

    .grid {
        grid-template-columns: 1fr;
    }

    .full {
        grid-column: auto;
    }

}

</style>

</head>

<body>

<header class="header">

<strong>🏫 Ranigonj High School</strong>

<a href="index.php">
    ← Admin Dashboard
</a>

</header>


<div class="container">

<div class="box">

<h2>🎓 Student Admission</h2>

<div class="info">

নতুন Student-কে Academic Year, Class এবং Section অনুযায়ী ভর্তি করুন।
<br>
<strong>Roll System:</strong> ঐ Class + Section অনুযায়ী Roll automatic হবে।

</div>


<?php if ($success): ?>

<div class="success">
    <?= htmlspecialchars($success) ?>
</div>

<?php endif; ?>


<?php if ($error): ?>

<div class="error">
    <?= htmlspecialchars($error) ?>
</div>

<?php endif; ?>


<form method="GET">

<div class="grid">

<div>

<label>Academic Year *</label>

<select
    name="academic_year_id"
    onchange="this.form.submit()"
    required
>

<option value="">
    -- Select Academic Year --
</option>

<?php foreach ($years as $year): ?>

<option
    value="<?= $year["id"] ?>"
    <?= (
        isset($_GET["academic_year_id"]) &&
        $_GET["academic_year_id"] == $year["id"]
    ) ? "selected" : "" ?>
>

<?= htmlspecialchars($year["name"]) ?>

</option>

<?php endforeach; ?>

</select>

</div>


<div>

<label>Class *</label>

<select
    name="class_id"
    onchange="this.form.submit()"
    required
>

<option value="">
    -- Select Class --
</option>

<?php foreach ($classes as $class): ?>

<option
    value="<?= $class["id"] ?>"
    <?= $selectedClass == $class["id"] ? "selected" : "" ?>
>

<?= htmlspecialchars($class["name"]) ?>

</option>

<?php endforeach; ?>

</select>

</div>

</div>

</form>


<hr style="margin:25px 0;border:none;border-top:1px solid #eee;">


<form method="POST">

<div class="grid">


<div>

<label>Student *</label>

<select name="student_id" required>

<option value="">
    -- Select Student --
</option>

<?php foreach ($students as $student): ?>

<option value="<?= $student["id"] ?>">

<?= htmlspecialchars($student["name"]) ?>

— ID: <?= htmlspecialchars($student["student_id"]) ?>

</option>

<?php endforeach; ?>

</select>

</div>


<div>

<label>Section *</label>

<select name="section_id" required>

<option value="">
    -- Select Section --
</option>

<?php foreach ($sections as $section): ?>

<option value="<?= $section["id"] ?>">

<?= htmlspecialchars($section["name"]) ?>

</option>

<?php endforeach; ?>

</select>

</div>


<div>

<label>Academic Year *</label>

<select name="academic_year_id" required>

<option value="">
    -- Select Academic Year --
</option>

<?php foreach ($years as $year): ?>

<option
    value="<?= $year["id"] ?>"
    <?= (
        isset($_GET["academic_year_id"]) &&
        $_GET["academic_year_id"] == $year["id"]
    ) ? "selected" : "" ?>
>

<?= htmlspecialchars($year["name"]) ?>

</option>

<?php endforeach; ?>

</select>

</div>


<div>

<label>Class *</label>

<select name="class_id" required>

<option value="">
    -- Select Class --
</option>

<?php foreach ($classes as $class): ?>

<option
    value="<?= $class["id"] ?>"
    <?= $selectedClass == $class["id"] ? "selected" : "" ?>
>

<?= htmlspecialchars($class["name"]) ?>

</option>

<?php endforeach; ?>

</select>

</div>


<div>

<label>Admission Date *</label>

<input
    type="date"
    name="admission_date"
    value="<?= date("Y-m-d") ?>"
    required
>

</div>


<div>

<label>Remarks</label>

<input
    type="text"
    name="remarks"
    placeholder="Optional"
>

</div>


</div>


<button type="submit">
    🎓 Confirm Admission
</button>

</form>

</div>

</div>

</body>

</html>