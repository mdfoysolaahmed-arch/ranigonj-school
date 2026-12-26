<?php

require_once "../config/database.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* =========================================================
   HELPER
========================================================= */

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}


/* =========================================================
   TABLE / COLUMN SAFE HELPERS
========================================================= */

function tableExists($pdo, $table)
{
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM information_schema.tables
            WHERE table_schema = DATABASE()
            AND table_name = ?
        ");

        $stmt->execute([$table]);

        return (bool)$stmt->fetchColumn();

    } catch (PDOException $e) {
        return false;
    }
}


function columnExists($pdo, $table, $column)
{
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM information_schema.columns
            WHERE table_schema = DATABASE()
            AND table_name = ?
            AND column_name = ?
        ");

        $stmt->execute([$table, $column]);

        return (bool)$stmt->fetchColumn();

    } catch (PDOException $e) {
        return false;
    }
}


/* =========================================================
   REQUIRED TABLE CHECK
========================================================= */

$requiredTables = [
    'students',
    'student_enrollments',
    'academic_years',
    'classes',
    'sections'
];

foreach ($requiredTables as $table) {

    if (!tableExists($pdo, $table)) {

        die("
            <div style='
                max-width:700px;
                margin:50px auto;
                padding:25px;
                font-family:Arial;
                background:#fff3f3;
                border:1px solid #ffcccc;
                border-radius:12px;
            '>
                <h2 style='color:#c0392b'>
                    Database Error
                </h2>

                <p>
                    <b>{$table}</b> টেবিল পাওয়া যাচ্ছে না।
                </p>
            </div>
        ");
    }
}


/* =========================================================
   MESSAGE
========================================================= */

$success = '';
$error = '';


/* =========================================================
   GET CURRENT ACADEMIC YEAR
========================================================= */

$currentYear = null;

try {

    $yearColumns = [];

    foreach (['id', 'name', 'year', 'title', 'status'] as $column) {

        if (columnExists($pdo, 'academic_years', $column)) {
            $yearColumns[] = $column;
        }
    }

    if (empty($yearColumns)) {
        throw new Exception("academic_years table structure not supported.");
    }

    $idColumn = 'id';

    $nameColumn = null;

    foreach (['name', 'year', 'title'] as $column) {

        if (in_array($column, $yearColumns, true)) {
            $nameColumn = $column;
            break;
        }
    }

    if (!$nameColumn) {
        $nameColumn = 'id';
    }

    if (in_array('status', $yearColumns, true)) {

        $stmt = $pdo->query("
            SELECT *
            FROM academic_years
            WHERE status = 'active'
            ORDER BY id DESC
            LIMIT 1
        ");

    } else {

        $stmt = $pdo->query("
            SELECT *
            FROM academic_years
            ORDER BY id DESC
            LIMIT 1
        ");
    }

    $currentYear = $stmt->fetch(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    $error = "Academic Year তথ্য পাওয়া যায়নি।";
}


/* =========================================================
   GET YEARS
========================================================= */

$years = [];

try {

    $stmt = $pdo->query("
        SELECT *
        FROM academic_years
        ORDER BY id DESC
    ");

    $years = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    $years = [];
}


/* =========================================================
   GET CLASSES
========================================================= */

$classes = [];

try {

    $stmt = $pdo->query("
        SELECT *
        FROM classes
        ORDER BY id ASC
    ");

    $classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    $classes = [];
}


/* =========================================================
   GET SECTIONS
========================================================= */

$sections = [];

try {

    $stmt = $pdo->query("
        SELECT *
        FROM sections
        ORDER BY id ASC
    ");

    $sections = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    $sections = [];
}


/* =========================================================
   PROMOTION
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $enrollmentId = (int)($_POST['enrollment_id'] ?? 0);

    $targetYearId = (int)($_POST['target_year_id'] ?? 0);

    $targetClassId = (int)($_POST['target_class_id'] ?? 0);

    $targetSectionId = (int)($_POST['target_section_id'] ?? 0);

    $targetRoll = trim($_POST['target_roll'] ?? '');

    if (
        $enrollmentId <= 0 ||
        $targetYearId <= 0 ||
        $targetClassId <= 0 ||
        $targetSectionId <= 0 ||
        $targetRoll === ''
    ) {

        $error = "সব তথ্য সঠিকভাবে পূরণ করুন।";

    } else {

        try {

            $pdo->beginTransaction();


            /* ---------------------------------------------
               Current Enrollment
            --------------------------------------------- */

            $stmt = $pdo->prepare("
                SELECT *
                FROM student_enrollments
                WHERE id = ?
                LIMIT 1
            ");

            $stmt->execute([$enrollmentId]);

            $currentEnrollment = $stmt->fetch(PDO::FETCH_ASSOC);


            if (!$currentEnrollment) {

                throw new Exception(
                    "বর্তমান enrollment পাওয়া যায়নি।"
                );
            }


            $studentId =
                (int)$currentEnrollment['student_id'];


            /* ---------------------------------------------
               Duplicate Enrollment Check
            --------------------------------------------- */

            $stmt = $pdo->prepare("
                SELECT id
                FROM student_enrollments
                WHERE student_id = ?
                AND academic_year_id = ?
                LIMIT 1
            ");

            $stmt->execute([
                $studentId,
                $targetYearId
            ]);

            $existingEnrollment =
                $stmt->fetch(PDO::FETCH_ASSOC);


            if ($existingEnrollment) {

                throw new Exception(
                    "এই শিক্ষার্থীর জন্য নির্বাচিত Academic Year-এ Enrollment আগে থেকেই আছে।"
                );
            }


            /* ---------------------------------------------
               Mark Current Enrollment as Promoted
            --------------------------------------------- */

            $promotionColumn =
                columnExists(
                    $pdo,
                    'student_enrollments',
                    'promotion_status'
                );


            if ($promotionColumn) {

                $stmt = $pdo->prepare("
                    UPDATE student_enrollments
                    SET promotion_status = 'promoted'
                    WHERE id = ?
                ");

                $stmt->execute([
                    $enrollmentId
                ]);
            }


            /* ---------------------------------------------
               Create New Enrollment
            --------------------------------------------- */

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
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    'active',
                    'pending'
                )
            ");

            $stmt->execute([
                $studentId,
                $targetYearId,
                $targetClassId,
                $targetSectionId,
                $targetRoll
            ]);


            $pdo->commit();


            $success =
                "শিক্ষার্থী সফলভাবে পরবর্তী Academic Year-এ Promote হয়েছে।";


        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = $e->getMessage();
        }
    }
}


/* =========================================================
   FILTER
========================================================= */

$selectedYear =
    (int)($_GET['year_id'] ?? 0);

$selectedClass =
    (int)($_GET['class_id'] ?? 0);


/* =========================================================
   STUDENTS
========================================================= */

$students = [];

try {

    $sql = "
        SELECT
            se.id AS enrollment_id,
            se.student_id,
            se.academic_year_id,
            se.class_id,
            se.section_id,
            se.roll,
            se.status,
            se.promotion_status,

            s.name,
            s.photo,

            ay.name AS academic_year_name,

            c.name AS class_name,

            sec.name AS section_name

        FROM student_enrollments se

        INNER JOIN students s
            ON s.id = se.student_id

        LEFT JOIN academic_years ay
            ON ay.id = se.academic_year_id

        LEFT JOIN classes c
            ON c.id = se.class_id

        LEFT JOIN sections sec
            ON sec.id = se.section_id

        WHERE 1=1
    ";

    $params = [];


    if ($selectedYear > 0) {

        $sql .= "
            AND se.academic_year_id = ?
        ";

        $params[] = $selectedYear;
    }


    if ($selectedClass > 0) {

        $sql .= "
            AND se.class_id = ?
        ";

        $params[] = $selectedClass;
    }


    $sql .= "
        ORDER BY
            c.id ASC,
            CAST(se.roll AS UNSIGNED) ASC,
            s.name ASC
    ";


    $stmt = $pdo->prepare($sql);

    $stmt->execute($params);

    $students =
        $stmt->fetchAll(PDO::FETCH_ASSOC);


} catch (PDOException $e) {

    $error =
        "শিক্ষার্থীদের তথ্য লোড করা যায়নি। " .
        $e->getMessage();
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
    Student Promotion | Ranigonj High School
</title>

<style>

*{
    box-sizing:border-box;
    margin:0;
    padding:0;
}

body{

    font-family:
        Arial,
        "Noto Sans Bengali",
        sans-serif;

    background:#f4f7f6;

    color:#17251f;
}

.container{

    width:min(1250px,94%);

    margin:30px auto;
}

.header{

    background:
        linear-gradient(
            135deg,
            #063d2c,
            #087f5b
        );

    color:#fff;

    padding:25px;

    border-radius:18px;

    margin-bottom:22px;

    box-shadow:
        0 10px 30px rgba(0,0,0,.10);
}

.header h1{

    font-size:25px;

    margin-bottom:5px;
}

.header p{

    font-size:13px;

    opacity:.8;
}

.back-btn{

    display:inline-block;

    margin-top:15px;

    padding:9px 15px;

    border-radius:9px;

    background:rgba(255,255,255,.12);

    color:white;

    text-decoration:none;

    font-size:13px;
}

.card{

    background:white;

    border:1px solid #e2ebe7;

    border-radius:17px;

    padding:22px;

    margin-bottom:20px;

    box-shadow:
        0 8px 25px rgba(0,0,0,.05);
}

.card h2{

    color:#087f5b;

    font-size:19px;

    margin-bottom:18px;
}

.filter-grid{

    display:grid;

    grid-template-columns:
        repeat(3,1fr);

    gap:14px;
}

label{

    display:block;

    font-size:12px;

    font-weight:bold;

    margin-bottom:6px;

    color:#53615b;
}

select,
input{

    width:100%;

    padding:11px 12px;

    border:1px solid #d9e3df;

    border-radius:9px;

    outline:none;

    font-family:inherit;

    background:#fff;
}

select:focus,
input:focus{

    border-color:#087f5b;

    box-shadow:
        0 0 0 3px rgba(8,127,91,.08);
}

.filter-btn{

    margin-top:20px;

    padding:11px 22px;

    border:none;

    border-radius:9px;

    background:#087f5b;

    color:white;

    cursor:pointer;

    font-weight:bold;
}

.alert{

    padding:14px 16px;

    border-radius:10px;

    margin-bottom:18px;

    font-size:13px;
}

.success{

    background:#e9f8f1;

    color:#086342;

    border:1px solid #c9eadc;
}

.error{

    background:#fff0f0;

    color:#a32626;

    border:1px solid #ffd1d1;
}

.table-wrap{

    overflow-x:auto;
}

table{

    width:100%;

    border-collapse:collapse;

    min-width:900px;
}

th{

    background:#063d2c;

    color:white;

    padding:12px 10px;

    font-size:12px;

    text-align:left;
}

td{

    padding:12px 10px;

    border-bottom:1px solid #edf1ef;

    font-size:12px;

    vertical-align:middle;
}

tr:hover td{

    background:#fbfefd;
}

.student-photo{

    width:45px;

    height:45px;

    border-radius:10px;

    object-fit:cover;

    background:#e9f8f1;
}

.photo-placeholder{

    width:45px;

    height:45px;

    border-radius:10px;

    background:#e9f8f1;

    display:flex;

    align-items:center;

    justify-content:center;

    font-size:20px;
}

.badge{

    display:inline-block;

    padding:4px 8px;

    border-radius:20px;

    font-size:10px;

    font-weight:bold;
}

.pending{

    background:#fff5dc;

    color:#a56a00;
}

.promoted{

    background:#e5f8ef;

    color:#087f5b;
}

.not-promoted{

    background:#ffecec;

    color:#b32b2b;
}

.promotion-form{

    display:grid;

    grid-template-columns:
        1fr 1fr 1fr 100px;

    gap:7px;

    align-items:end;
}

.promotion-form label{

    font-size:9px;

    margin-bottom:3px;
}

.promotion-form select,
.promotion-form input{

    padding:8px;

    font-size:11px;
}

.promote-btn{

    border:none;

    padding:9px 10px;

    border-radius:8px;

    background:#087f5b;

    color:white;

    font-size:11px;

    font-weight:bold;

    cursor:pointer;
}

.promote-btn:hover{

    background:#063d2c;
}

.empty{

    padding:40px;

    text-align:center;

    color:#78847f;
}

@media(max-width:800px){

    .filter-grid{

        grid-template-columns:1fr;
    }

    .promotion-form{

        grid-template-columns:1fr 1fr;
    }

}

</style>

</head>


<body>

<div class="container">


    <!-- HEADER -->

    <div class="header">

        <h1>
            🎓 Student Promotion Management
        </h1>

        <p>
            শিক্ষার্থীদের পরবর্তী Academic Year ও Class-এ Promote করুন
        </p>

        <a
            href="dashboard.php"
            class="back-btn"
        >
            ← Dashboard
        </a>

    </div>


    <!-- MESSAGE -->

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


    <!-- FILTER -->

    <div class="card">

        <h2>
            🔎 শিক্ষার্থী খুঁজুন
        </h2>


        <form method="GET">

            <div class="filter-grid">


                <div>

                    <label>
                        Academic Year
                    </label>

                    <select name="year_id">

                        <option value="0">
                            সকল Academic Year
                        </option>

                        <?php foreach ($years as $year): ?>

                            <?php

                            $yearLabel =
                                $year['name']
                                ?? $year['year']
                                ?? $year['title']
                                ?? $year['id'];

                            ?>

                            <option
                                value="<?= (int)$year['id'] ?>"
                                <?= $selectedYear == $year['id'] ? 'selected' : '' ?>
                            >
                                <?= e($yearLabel) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <div>

                    <label>
                        Class
                    </label>

                    <select name="class_id">

                        <option value="0">
                            সকল Class
                        </option>

                        <?php foreach ($classes as $class): ?>

                            <?php

                            $classLabel =
                                $class['name']
                                ?? $class['class_name']
                                ?? $class['title']
                                ?? $class['id'];

                            ?>

                            <option
                                value="<?= (int)$class['id'] ?>"
                                <?= $selectedClass == $class['id'] ? 'selected' : '' ?>
                            >
                                <?= e($classLabel) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


            </div>


            <button
                type="submit"
                class="filter-btn"
            >
                🔍 Search
            </button>

        </form>

    </div>


    <!-- STUDENT LIST -->

    <div class="card">

        <h2>
            👨‍🎓 Student Promotion List
        </h2>


        <?php if (!empty($students)): ?>


            <div class="table-wrap">

                <table>

                    <thead>

                        <tr>

                            <th>
                                Photo
                            </th>

                            <th>
                                Student ID
                            </th>

                            <th>
                                নাম
                            </th>

                            <th>
                                বর্তমান Class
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
                                Promote
                            </th>

                        </tr>

                    </thead>


                    <tbody>


                    <?php foreach ($students as $student): ?>


                        <tr>


                            <!-- PHOTO -->

                            <td>

                                <?php if (!empty($student['photo'])): ?>

                                    <img
                                        src="../uploads/students/<?= e($student['photo']) ?>"
                                        class="student-photo"
                                        alt="Student"
                                    >

                                <?php else: ?>

                                    <div class="photo-placeholder">
                                        👤
                                    </div>

                                <?php endif; ?>

                            </td>


                            <!-- ID -->

                            <td>

                                <?= e(
                                    $student['student_id']
                                ) ?>

                            </td>


                            <!-- NAME -->

                            <td>

                                <strong>
                                    <?= e(
                                        $student['name']
                                    ) ?>
                                </strong>

                            </td>


                            <!-- CLASS -->

                            <td>

                                <?= e(
                                    $student['class_name']
                                ) ?>

                            </td>


                            <!-- SECTION -->

                            <td>

                                <?= e(
                                    $student['section_name']
                                ) ?>

                            </td>


                            <!-- ROLL -->

                            <td>

                                <?= e(
                                    $student['roll']
                                ) ?>

                            </td>


                            <!-- PROMOTION STATUS -->

                            <td>

                                <?php

                                $status =
                                    $student['promotion_status']
                                    ?? 'pending';

                                ?>

                                <?php if ($status === 'promoted'): ?>

                                    <span
                                        class="badge promoted"
                                    >
                                        Promoted
                                    </span>

                                <?php elseif (
                                    $status === 'not_promoted'
                                ): ?>

                                    <span
                                        class="badge not-promoted"
                                    >
                                        Not Promoted
                                    </span>

                                <?php else: ?>

                                    <span
                                        class="badge pending"
                                    >
                                        Pending
                                    </span>

                                <?php endif; ?>

                            </td>


                            <!-- PROMOTION -->

                            <td>


                                <?php if (
                                    $status !== 'promoted'
                                ): ?>


                                    <form
                                        method="POST"
                                        class="promotion-form"
                                        onsubmit="
                                            return confirm(
                                                'এই শিক্ষার্থীকে নতুন Academic Year-এ Promote করতে চান?'
                                            );
                                        "
                                    >


                                        <input
                                            type="hidden"
                                            name="enrollment_id"
                                            value="<?= (int)$student['enrollment_id'] ?>"
                                        >


                                        <div>

                                            <label>
                                                Year
                                            </label>

                                            <select
                                                name="target_year_id"
                                                required
                                            >

                                                <option value="">
                                                    নির্বাচন করুন
                                                </option>

                                                <?php foreach ($years as $year): ?>

                                                    <?php

                                                    $yearLabel =
                                                        $year['name']
                                                        ?? $year['year']
                                                        ?? $year['title']
                                                        ?? $year['id'];

                                                    ?>

                                                    <option
                                                        value="<?= (int)$year['id'] ?>"
                                                    >
                                                        <?= e($yearLabel) ?>
                                                    </option>

                                                <?php endforeach; ?>

                                            </select>

                                        </div>


                                        <div>

                                            <label>
                                                Class
                                            </label>

                                            <select
                                                name="target_class_id"
                                                required
                                            >

                                                <option value="">
                                                    নির্বাচন করুন
                                                </option>

                                                <?php foreach ($classes as $class): ?>

                                                    <?php

                                                    $classLabel =
                                                        $class['name']
                                                        ?? $class['class_name']
                                                        ?? $class['title']
                                                        ?? $class['id'];

                                                    ?>

                                                    <option
                                                        value="<?= (int)$class['id'] ?>"
                                                    >
                                                        <?= e($classLabel) ?>
                                                    </option>

                                                <?php endforeach; ?>

                                            </select>

                                        </div>


                                        <div>

                                            <label>
                                                Section
                                            </label>

                                            <select
                                                name="target_section_id"
                                                required
                                            >

                                                <option value="">
                                                    নির্বাচন করুন
                                                </option>

                                                <?php foreach ($sections as $section): ?>

                                                    <?php

                                                    $sectionLabel =
                                                        $section['name']
                                                        ?? $section['section_name']
                                                        ?? $section['title']
                                                        ?? $section['id'];

                                                    ?>

                                                    <option
                                                        value="<?= (int)$section['id'] ?>"
                                                    >
                                                        <?= e($sectionLabel) ?>
                                                    </option>

                                                <?php endforeach; ?>

                                            </select>

                                        </div>


                                        <div>

                                            <label>
                                                Roll
                                            </label>

                                            <input
                                                type="number"
                                                name="target_roll"
                                                min="1"
                                                required
                                            >

                                        </div>


                                        <button
                                            type="submit"
                                            class="promote-btn"
                                        >
                                            Promote
                                        </button>


                                    </form>


                                <?php else: ?>


                                    <span
                                        class="badge promoted"
                                    >
                                        ✓ Already Promoted
                                    </span>


                                <?php endif; ?>


                            </td>


                        </tr>


                    <?php endforeach; ?>


                    </tbody>

                </table>

            </div>


        <?php else: ?>


            <div class="empty">

                <div style="font-size:40px;">
                    👨‍🎓
                </div>

                <p>
                    কোনো শিক্ষার্থী পাওয়া যায়নি।
                </p>

            </div>


        <?php endif; ?>


    </div>


</div>


</body>

</html>