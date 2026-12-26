<?php

require_once "../config/database.php";

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die("Invalid student ID");
}

$studentId = (int) $_GET['id'];


// =====================================================
// STUDENT
// =====================================================

$stmt = $pdo->prepare("
    SELECT *
    FROM students
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$studentId]);

$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    die("Student not found");
}


// =====================================================
// DATA
// =====================================================

$years = $pdo->query("
    SELECT *
    FROM academic_years
    ORDER BY id DESC
")->fetchAll(PDO::FETCH_ASSOC);


$classes = $pdo->query("
    SELECT *
    FROM classes
    ORDER BY id ASC
")->fetchAll(PDO::FETCH_ASSOC);


$sections = $pdo->query("
    SELECT *
    FROM sections
    ORDER BY id ASC
")->fetchAll(PDO::FETCH_ASSOC);


// =====================================================
// EXISTING ENROLLMENT
// =====================================================

$stmt = $pdo->prepare("
    SELECT *
    FROM student_enrollments
    WHERE student_id = ?
    ORDER BY id DESC
");

$stmt->execute([$studentId]);

$enrollments = $stmt->fetchAll(PDO::FETCH_ASSOC);


// =====================================================
// SAVE ENROLLMENT
// =====================================================

$message = "";
$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $academicYearId = $_POST['academic_year_id'] ?? '';
    $classId        = $_POST['class_id'] ?? '';
    $sectionId      = $_POST['section_id'] ?? '';
    $roll            = $_POST['roll'] ?? '';
    $status          = $_POST['status'] ?? 'active';
    $promotionStatus = $_POST['promotion_status'] ?? 'pending';


    if (
        empty($academicYearId) ||
        empty($classId) ||
        empty($sectionId) ||
        empty($roll)
    ) {

        $error = "⚠️ সকল প্রয়োজনীয় তথ্য পূরণ করুন।";

    } else {

        try {

            /*
            |--------------------------------------------------------------------------
            | Check duplicate enrollment
            |--------------------------------------------------------------------------
            */

            $check = $pdo->prepare("
                SELECT id
                FROM student_enrollments
                WHERE student_id = ?
                AND academic_year_id = ?
                LIMIT 1
            ");

            $check->execute([
                $studentId,
                $academicYearId
            ]);

            $existing = $check->fetch(PDO::FETCH_ASSOC);


            if ($existing) {

                /*
                |--------------------------------------------------------------------------
                | UPDATE
                |--------------------------------------------------------------------------
                */

                $update = $pdo->prepare("
                    UPDATE student_enrollments
                    SET
                        class_id = ?,
                        section_id = ?,
                        roll = ?,
                        status = ?,
                        promotion_status = ?,
                        updated_at = NOW()
                    WHERE id = ?
                ");

                $update->execute([
                    $classId,
                    $sectionId,
                    $roll,
                    $status,
                    $promotionStatus,
                    $existing['id']
                ]);

                $message = "✅ Enrollment সফলভাবে আপডেট হয়েছে।";

            } else {

                /*
                |--------------------------------------------------------------------------
                | INSERT
                |--------------------------------------------------------------------------
                */

                $insert = $pdo->prepare("
                    INSERT INTO student_enrollments
                    (
                        student_id,
                        academic_year_id,
                        class_id,
                        section_id,
                        roll,
                        status,
                        promotion_status,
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
                        NOW(),
                        NOW()
                    )
                ");

                $insert->execute([
                    $studentId,
                    $academicYearId,
                    $classId,
                    $sectionId,
                    $roll,
                    $status,
                    $promotionStatus
                ]);

                $message = "✅ Student Enrollment সফলভাবে সংরক্ষণ হয়েছে।";
            }


            /*
            |--------------------------------------------------------------------------
            | Reload enrollment
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                SELECT *
                FROM student_enrollments
                WHERE student_id = ?
                ORDER BY id DESC
            ");

            $stmt->execute([$studentId]);

            $enrollments = $stmt->fetchAll(PDO::FETCH_ASSOC);


        } catch (PDOException $e) {

            $error = "❌ Database Error: " . $e->getMessage();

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
    Student Enrollment | <?= htmlspecialchars($student['name']) ?>
</title>


<style>

/* =====================================================
   RESET
===================================================== */

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {

    font-family:
        "Noto Sans Bengali",
        Arial,
        sans-serif;

    background: #f4f7f6;

    color: #17231e;

}


/* =====================================================
   HEADER
===================================================== */

.page-header {

    background:
        linear-gradient(
            135deg,
            #063d2c,
            #087f5b
        );

    color: white;

    padding: 25px;

}


.header-inner {

    width: min(1100px, 92%);

    margin: auto;

}


.page-header h1 {

    font-size: 25px;

}


.page-header p {

    margin-top: 4px;

    opacity: .75;

    font-size: 13px;

}


/* =====================================================
   CONTAINER
===================================================== */

.container {

    width: min(1100px, 92%);

    margin: 30px auto;

}


/* =====================================================
   STUDENT CARD
===================================================== */

.student-card {

    display: flex;

    align-items: center;

    gap: 18px;

    background: white;

    padding: 20px;

    border-radius: 16px;

    box-shadow:
        0 8px 25px rgba(0,0,0,.06);

    margin-bottom: 22px;

}


.student-photo {

    width: 75px;

    height: 75px;

    border-radius: 50%;

    overflow: hidden;

    background: #e9f8f1;

    display: flex;

    align-items: center;

    justify-content: center;

    color: #087f5b;

    font-size: 25px;

    font-weight: bold;

}


.student-photo img {

    width: 100%;

    height: 100%;

    object-fit: cover;

}


.student-info h2 {

    color: #087f5b;

    font-size: 21px;

}


.student-info p {

    color: #78837e;

    font-size: 12px;

}


/* =====================================================
   BOX
===================================================== */

.box {

    background: white;

    padding: 25px;

    border-radius: 16px;

    box-shadow:
        0 8px 25px rgba(0,0,0,.05);

    margin-bottom: 22px;

}


.box-title {

    color: #087f5b;

    font-size: 19px;

    margin-bottom: 20px;

}


/* =====================================================
   FORM
===================================================== */

.form-grid {

    display: grid;

    grid-template-columns:
        repeat(2, 1fr);

    gap: 18px;

}


.form-group {

    display: flex;

    flex-direction: column;

}


.form-group label {

    margin-bottom: 6px;

    font-size: 12px;

    font-weight: 700;

    color: #34433c;

}


.form-group select,
.form-group input {

    width: 100%;

    padding: 12px;

    border: 1px solid #dce6e1;

    border-radius: 9px;

    outline: none;

    background: #fbfdfc;

    font-family: inherit;

}


.form-group select:focus,
.form-group input:focus {

    border-color: #087f5b;

    box-shadow:
        0 0 0 3px rgba(8,127,91,.08);

}


/* =====================================================
   BUTTON
===================================================== */

.save-btn {

    margin-top: 20px;

    padding: 12px 25px;

    border: none;

    border-radius: 9px;

    background:
        linear-gradient(
            135deg,
            #087f5b,
            #063d2c
        );

    color: white;

    font-family: inherit;

    font-weight: 700;

    cursor: pointer;

}


.save-btn:hover {

    transform: translateY(-2px);

    box-shadow:
        0 8px 20px rgba(8,127,91,.2);

}


/* =====================================================
   ALERT
===================================================== */

.alert {

    padding: 13px 16px;

    border-radius: 9px;

    margin-bottom: 18px;

    font-size: 13px;

}


.success {

    background: #e8f8f0;

    color: #087f5b;

    border: 1px solid #bce5d3;

}


.error {

    background: #fff0f0;

    color: #b42318;

    border: 1px solid #f1c2c2;

}


/* =====================================================
   TABLE
===================================================== */

.table-wrapper {

    overflow-x: auto;

}


table {

    width: 100%;

    border-collapse: collapse;

}


th {

    background: #087f5b;

    color: white;

    padding: 12px;

    font-size: 12px;

    text-align: left;

}


td {

    padding: 12px;

    border-bottom: 1px solid #edf1ef;

    font-size: 12px;

}


tr:hover td {

    background: #fbfefd;

}


.status {

    display: inline-block;

    padding: 4px 9px;

    border-radius: 20px;

    font-size: 10px;

    font-weight: bold;

}


.status-active {

    background: #e7f8ef;

    color: #087f5b;

}


.status-pending {

    background: #fff5dc;

    color: #9a6500;

}


/* =====================================================
   BACK BUTTON
===================================================== */

.back-btn {

    display: inline-block;

    margin-bottom: 20px;

    padding: 9px 15px;

    background: white;

    color: #087f5b;

    border-radius: 8px;

    font-size: 12px;

    box-shadow:
        0 5px 15px rgba(0,0,0,.05);

}


/* =====================================================
   MOBILE
===================================================== */

@media(max-width:700px) {

    .form-grid {

        grid-template-columns: 1fr;

    }

    .student-card {

        align-items: flex-start;

    }

    .page-header h1 {

        font-size: 20px;

    }

    th,
    td {

        white-space: nowrap;

    }

}

</style>

</head>


<body>


<!-- =====================================================
     HEADER
===================================================== -->

<header class="page-header">

    <div class="header-inner">

        <h1>
            🏫 Student Enrollment
        </h1>

        <p>
            শিক্ষার্থীর Academic Enrollment Management
        </p>

    </div>

</header>



<div class="container">


<a
    href="students.php"
    class="back-btn"
>
    ← শিক্ষার্থী তালিকায় ফিরে যান
</a>



<!-- =====================================================
     STUDENT
===================================================== -->

<div class="student-card">


    <div class="student-photo">

        <?php if (!empty($student['photo'])): ?>

            <img
                src="../uploads/students/<?= htmlspecialchars($student['photo']) ?>"
                alt="Student"
            >

        <?php else: ?>

            <?= strtoupper(substr($student['name'], 0, 1)) ?>

        <?php endif; ?>

    </div>


    <div class="student-info">

        <h2>
            <?= htmlspecialchars($student['name']) ?>
        </h2>

        <p>
            Student ID:
            <?= htmlspecialchars($student['student_id']) ?>
        </p>

        <p>
            Guardian:
            <?= htmlspecialchars($student['father_name'] ?? '') ?>
        </p>

    </div>


</div>



<!-- =====================================================
     ALERT
===================================================== -->

<?php if ($message): ?>

    <div class="alert success">
        <?= htmlspecialchars($message) ?>
    </div>

<?php endif; ?>


<?php if ($error): ?>

    <div class="alert error">
        <?= htmlspecialchars($error) ?>
    </div>

<?php endif; ?>



<!-- =====================================================
     ENROLLMENT FORM
===================================================== -->

<div class="box">

    <h2 class="box-title">
        ➕ Enrollment যোগ / আপডেট
    </h2>


    <form method="POST">


        <div class="form-grid">


            <!-- Academic Year -->

            <div class="form-group">

                <label>
                    Academic Year *
                </label>

                <select
                    name="academic_year_id"
                    required
                >

                    <option value="">
                        -- Academic Year নির্বাচন করুন --
                    </option>

                    <?php foreach ($years as $year): ?>

                        <option
                            value="<?= $year['id'] ?>"
                        >

                            <?= htmlspecialchars(
                                $year['year_name']
                                ?? $year['name']
                                ?? $year['year']
                                ?? ''
                            ) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>



            <!-- Class -->

            <div class="form-group">

                <label>
                    Class *
                </label>

                <select
                    name="class_id"
                    required
                >

                    <option value="">
                        -- Class নির্বাচন করুন --
                    </option>

                    <?php foreach ($classes as $class): ?>

                        <option
                            value="<?= $class['id'] ?>"
                        >

                            <?= htmlspecialchars(
                                $class['class_name']
                                ?? $class['name']
                                ?? ''
                            ) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>



            <!-- Section -->

            <div class="form-group">

                <label>
                    Section *
                </label>

                <select
                    name="section_id"
                    required
                >

                    <option value="">
                        -- Section নির্বাচন করুন --
                    </option>

                    <?php foreach ($sections as $section): ?>

                        <option
                            value="<?= $section['id'] ?>"
                        >

                            <?= htmlspecialchars(
                                $section['section_name']
                                ?? $section['name']
                                ?? ''
                            ) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>



            <!-- Roll -->

            <div class="form-group">

                <label>
                    Roll Number *
                </label>

                <input
                    type="number"
                    name="roll"
                    min="1"
                    placeholder="Student Roll"
                    required
                >

            </div>



            <!-- Status -->

            <div class="form-group">

                <label>
                    Enrollment Status
                </label>

                <select name="status">

                    <option value="active">
                        Active
                    </option>

                    <option value="inactive">
                        Inactive
                    </option>

                </select>

            </div>



            <!-- Promotion -->

            <div class="form-group">

                <label>
                    Promotion Status
                </label>

                <select
                    name="promotion_status"
                >

                    <option value="pending">
                        Pending
                    </option>

                    <option value="promoted">
                        Promoted
                    </option>

                    <option value="not_promoted">
                        Not Promoted
                    </option>

                </select>

            </div>


        </div>


        <button
            type="submit"
            class="save-btn"
        >
            💾 Enrollment Save
        </button>


    </form>

</div>



<!-- =====================================================
     ENROLLMENT HISTORY
===================================================== -->

<div class="box">

    <h2 class="box-title">
        📚 Enrollment History
    </h2>


    <?php if (!empty($enrollments)): ?>


        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>

                        <th>
                            #
                        </th>

                        <th>
                            Academic Year
                        </th>

                        <th>
                            Class
                        </th>

                        <th>
                            Section
                        </th>

                        <th>
                            Roll
                        </th>

                        <th>
                            Status
                        </th>

                        <th>
                            Promotion
                        </th>

                    </tr>

                </thead>


                <tbody>

                <?php foreach ($enrollments as $i => $enrollment): ?>

                    <tr>

                        <td>
                            <?= $i + 1 ?>
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                $enrollment['academic_year_id']
                            ) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                $enrollment['class_id']
                            ) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                $enrollment['section_id']
                            ) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars(
                                $enrollment['roll']
                            ) ?>
                        </td>

                        <td>

                            <span class="status status-active">

                                <?= htmlspecialchars(
                                    $enrollment['status']
                                ) ?>

                            </span>

                        </td>

                        <td>

                            <span class="status status-pending">

                                <?= htmlspecialchars(
                                    $enrollment['promotion_status']
                                ) ?>

                            </span>

                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        </div>


    <?php else: ?>


        <p style="
            text-align:center;
            color:#89938f;
            padding:25px;
        ">

            📭 এই শিক্ষার্থীর কোনো Enrollment নেই।

        </p>


    <?php endif; ?>


</div>


</div>


</body>

</html>