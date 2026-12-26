<?php
session_start();
require_once "../config/database.php";

/* =========================================================
   AUTH
========================================================= */

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$role = $_SESSION["role"] ?? "";

if (!in_array($role, ["super_admin", "exam_admin"], true)) {
    header("Location: dashboard.php");
    exit;
}

/* =========================================================
   CSRF
========================================================= */

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION["csrf_token"];

/* =========================================================
   HELPERS
========================================================= */

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function redirectResultGenerate($exam_id = 0)
{
    $url = "result_generate.php";

    if ($exam_id > 0) {
        $url .= "?exam_id=" . (int)$exam_id;
    }

    header("Location: " . $url);
    exit;
}

function flashMessage($type, $message)
{
    $_SESSION["result_generate_flash"] = [
        "type" => $type,
        "message" => $message
    ];
}

/*
|--------------------------------------------------------------------------
| Subject Grade
|--------------------------------------------------------------------------
*/

function getSubjectGradePoint($percentage)
{
    $percentage = (float)$percentage;

    if ($percentage >= 80) {
        return ["A+", 5.00];
    }

    if ($percentage >= 70) {
        return ["A", 4.00];
    }

    if ($percentage >= 60) {
        return ["A-", 3.50];
    }

    if ($percentage >= 50) {
        return ["B", 3.00];
    }

    if ($percentage >= 40) {
        return ["C", 2.00];
    }

    if ($percentage >= 33) {
        return ["D", 1.00];
    }

    return ["F", 0.00];
}

/*
|--------------------------------------------------------------------------
| Overall Grade
|--------------------------------------------------------------------------
*/

function getOverallGrade($gpa)
{
    $gpa = (float)$gpa;

    if ($gpa >= 5.00) {
        return "A+";
    }

    if ($gpa >= 4.00) {
        return "A";
    }

    if ($gpa >= 3.50) {
        return "A-";
    }

    if ($gpa >= 3.00) {
        return "B";
    }

    if ($gpa >= 2.00) {
        return "C";
    }

    if ($gpa >= 1.00) {
        return "D";
    }

    return "F";
}

/* =========================================================
   SCHOOL SETTINGS
========================================================= */

$settings = [];

$stmt = $pdo->query("
    SELECT setting_key, setting_value
    FROM school_settings
");

foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $settings[$row["setting_key"]] = $row["setting_value"];
}

$school_name = $settings["school_name"] ?? "Ranigonj High School";
$school_logo = $settings["school_logo"] ?? "";

$logo_path = "";

if (!empty($school_logo)) {
    $logo_path = "../uploads/settings/" . basename($school_logo);
}

/* =========================================================
   GENERATE RESULT
========================================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $posted_token = $_POST["csrf_token"] ?? "";

    if (
        empty($posted_token) ||
        !hash_equals($csrf_token, $posted_token)
    ) {
        die("Invalid CSRF token.");
    }

    $action = $_POST["action"] ?? "";
    $exam_id = (int)($_POST["exam_id"] ?? 0);

    if ($action !== "generate") {

        flashMessage(
            "error",
            "Invalid action."
        );

        redirectResultGenerate($exam_id);
    }

    if ($exam_id <= 0) {

        flashMessage(
            "error",
            "Please select an examination."
        );

        redirectResultGenerate();
    }

    try {

        /* =====================================================
           EXAM
        ===================================================== */

        $stmt = $pdo->prepare("
            SELECT
                e.*,
                ay.year AS academic_year,
                c.name AS class_name

            FROM exams e

            INNER JOIN academic_years ay
                ON ay.id = e.academic_year_id

            INNER JOIN classes c
                ON c.id = e.class_id

            WHERE e.id = ?

            LIMIT 1
        ");

        $stmt->execute([$exam_id]);

        $exam = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$exam) {

            flashMessage(
                "error",
                "Examination not found."
            );

            redirectResultGenerate();
        }

        /* =====================================================
           EXAM SUBJECTS
        ===================================================== */

        $stmt = $pdo->prepare("
            SELECT
                es.*,
                s.name AS subject_name,
                s.code AS subject_code

            FROM exam_subjects es

            INNER JOIN subjects s
                ON s.id = es.subject_id

            WHERE es.exam_id = ?
              AND es.status = 'active'

            ORDER BY es.id ASC
        ");

        $stmt->execute([$exam_id]);

        $exam_subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!$exam_subjects) {

            flashMessage(
                "error",
                "এই পরীক্ষার জন্য কোনো active subject পাওয়া যায়নি।"
            );

            redirectResultGenerate($exam_id);
        }

        /* =====================================================
           STUDENTS
        ===================================================== */

        $stmt = $pdo->prepare("
            SELECT
                se.id AS enrollment_id,
                se.student_id,
                se.roll,
                se.class_id,
                se.section_id,

                s.student_id AS student_code,
                s.name AS student_name,

                c.name AS class_name,
                sec.name AS section_name

            FROM student_enrollments se

            INNER JOIN students s
                ON s.id = se.student_id

            INNER JOIN classes c
                ON c.id = se.class_id

            INNER JOIN sections sec
                ON sec.id = se.section_id

            WHERE se.academic_year_id = ?
              AND se.class_id = ?

              AND se.status IN (
                  'active',
                  'completed',
                  'promoted'
              )

              AND s.status = 'active'

            ORDER BY
                CASE
                    WHEN se.roll IS NULL THEN 999999
                    ELSE se.roll
                END ASC,

                s.name ASC
        ");

        $stmt->execute([
            $exam["academic_year_id"],
            $exam["class_id"]
        ]);

        $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!$students) {

            flashMessage(
                "error",
                "এই পরীক্ষার class/year-এর কোনো student পাওয়া যায়নি।"
            );

            redirectResultGenerate($exam_id);
        }

        /* =====================================================
           PREPARE QUERIES
        ===================================================== */

        $mark_stmt = $pdo->prepare("
            SELECT
                cq_marks,
                mcq_marks,
                practical_marks,
                total_marks,
                is_absent,
                remarks

            FROM marks

            WHERE exam_id = ?
              AND exam_subject_id = ?
              AND student_id = ?

            LIMIT 1
        ");

        $existing_result_stmt = $pdo->prepare("
            SELECT id

            FROM results

            WHERE exam_id = ?
              AND student_id = ?

            LIMIT 1
        ");

        $insert_result_stmt = $pdo->prepare("
            INSERT INTO results (
                exam_id,
                student_id,
                enrollment_id,
                total_marks,
                obtained_marks,
                percentage,
                gpa,
                grade,
                failed_subjects,
                result_status,
                merit_position,
                result_published,
                generated_at,
                updated_at
            )

            VALUES (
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
                NULL,
                0,
                NOW(),
                NOW()
            )
        ");

        $update_result_stmt = $pdo->prepare("
            UPDATE results

            SET
                enrollment_id = ?,
                total_marks = ?,
                obtained_marks = ?,
                percentage = ?,
                gpa = ?,
                grade = ?,
                failed_subjects = ?,
                result_status = ?,
                merit_position = NULL,
                result_published = 0,
                generated_at = NOW(),
                updated_at = NOW()

            WHERE id = ?
        ");

        /* =====================================================
           START TRANSACTION
        ===================================================== */

        $pdo->beginTransaction();

        $generated_results = [];

        $pass_count = 0;
        $fail_count = 0;
        $absent_count = 0;
        $incomplete_count = 0;

        /* =====================================================
           PROCESS EVERY STUDENT
        ===================================================== */

        foreach ($students as $student) {

            $total_marks = 0;
            $obtained_marks = 0;

            $grade_points = [];
            $failed_subjects = [];

            $has_mark = false;
            $has_absent = false;
            $has_incomplete = false;

            /* =================================================
               PROCESS EVERY SUBJECT
            ================================================= */

            foreach ($exam_subjects as $exam_subject) {

                $full_marks =
                    (float)$exam_subject["full_marks"];

                $pass_marks =
                    (float)$exam_subject["pass_marks"];

                $mark_stmt->execute([
                    $exam_id,
                    $exam_subject["id"],
                    $student["student_id"]
                ]);

                $mark = $mark_stmt->fetch(PDO::FETCH_ASSOC);

                /*
                 * No mark entry
                 */
                if (!$mark) {

                    $has_incomplete = true;

                    continue;
                }

                $has_mark = true;

                /*
                 * Add subject full marks
                 */
                $total_marks += $full_marks;

                /*
                 * Absent
                 */
                if ((int)$mark["is_absent"] === 1) {

                    $has_absent = true;

                    continue;
                }

                /*
                 * No total mark
                 */
                if (
                    $mark["total_marks"] === null ||
                    $mark["total_marks"] === ""
                ) {

                    $has_incomplete = true;

                    continue;
                }

                $subject_obtained =
                    (float)$mark["total_marks"];

                /*
                 * Safety limits
                 */

                if ($subject_obtained < 0) {
                    $subject_obtained = 0;
                }

                if (
                    $full_marks > 0 &&
                    $subject_obtained > $full_marks
                ) {
                    $subject_obtained = $full_marks;
                }

                $obtained_marks += $subject_obtained;

                /*
                 * Subject percentage
                 */

                $subject_percentage = 0;

                if ($full_marks > 0) {

                    $subject_percentage =
                        (
                            $subject_obtained /
                            $full_marks
                        ) * 100;
                }

                /*
                 * Grade
                 */

                [
                    $subject_grade,
                    $subject_gp
                ] = getSubjectGradePoint(
                    $subject_percentage
                );

                /*
                 * Pass mark check
                 */

                $subject_failed = false;

                if ($pass_marks > 0) {

                    if (
                        $subject_obtained <
                        $pass_marks
                    ) {
                        $subject_failed = true;
                    }

                } else {

                    if (
                        $subject_percentage < 33
                    ) {
                        $subject_failed = true;
                    }
                }

                /*
                 * Failed subject
                 */

                if (
                    $subject_failed ||
                    $subject_grade === "F"
                ) {

                    $failed_subjects[] =
                        $exam_subject["subject_name"];
                }

                /*
                 * GPA
                 */

                $grade_points[] =
                    (float)$subject_gp;
            }

            /* =================================================
               CALCULATE PERCENTAGE
            ================================================= */

            if ($total_marks > 0) {

                $percentage =
                    (
                        $obtained_marks /
                        $total_marks
                    ) * 100;

            } else {

                $percentage = 0;
            }

            /* =================================================
               RESULT STATUS
            ================================================= */

            if (!$has_mark) {

                /*
                 * No marks at all
                 */

                $result_status = "incomplete";

                $gpa = 0;
                $grade = "F";

                $incomplete_count++;

            } elseif ($has_incomplete) {

                /*
                 * Some marks missing
                 */

                $result_status = "incomplete";

                $gpa = 0;
                $grade = "F";

                $incomplete_count++;

            } elseif (
                $has_absent &&
                empty($grade_points)
            ) {

                /*
                 * Completely absent
                 */

                $result_status = "absent";

                $gpa = 0;
                $grade = "F";

                $absent_count++;

            } elseif ($has_absent) {

                /*
                 * Absent in one or more subjects
                 */

                $result_status = "fail";

                $gpa = 0;
                $grade = "F";

                $fail_count++;

            } else {

                /*
                 * GPA
                 */

                if (!empty($grade_points)) {

                    $gpa =
                        array_sum($grade_points) /
                        count($grade_points);

                } else {

                    $gpa = 0;
                }

                /*
                 * Failed subject means overall fail
                 */

                if (!empty($failed_subjects)) {

                    $result_status = "fail";

                    $gpa = 0;
                    $grade = "F";

                    $fail_count++;

                } else {

                    $result_status = "pass";

                    $grade =
                        getOverallGrade($gpa);

                    $pass_count++;
                }
            }

            /* =================================================
               ROUND
            ================================================= */

            $total_marks =
                round($total_marks, 2);

            $obtained_marks =
                round($obtained_marks, 2);

            $percentage =
                round($percentage, 2);

            $gpa =
                round($gpa, 2);

            /* =================================================
               FAILED SUBJECTS
            ================================================= */

            $failed_subjects =
                array_values(
                    array_unique($failed_subjects)
                );

            $failed_subject_string =
                !empty($failed_subjects)
                    ? implode(
                        ", ",
                        $failed_subjects
                    )
                    : null;

            /* =================================================
               EXISTING RESULT?
            ================================================= */

            $existing_result_stmt->execute([
                $exam_id,
                $student["student_id"]
            ]);

            $existing_result_id =
                $existing_result_stmt->fetchColumn();

            /* =================================================
               UPDATE
            ================================================= */

            if ($existing_result_id) {

                $update_result_stmt->execute([
                    $student["enrollment_id"],
                    $total_marks,
                    $obtained_marks,
                    $percentage,
                    $gpa,
                    $grade,
                    $failed_subject_string,
                    $result_status,
                    $existing_result_id
                ]);

            }

            /* =================================================
               INSERT
            ================================================= */

            else {

                $insert_result_stmt->execute([
                    $exam_id,
                    $student["student_id"],
                    $student["enrollment_id"],
                    $total_marks,
                    $obtained_marks,
                    $percentage,
                    $gpa,
                    $grade,
                    $failed_subject_string,
                    $result_status
                ]);
            }

            /* =================================================
               SAVE FOR MERIT
            ================================================= */

            $generated_results[] = [
                "student_id" =>
                    (int)$student["student_id"],

                "roll" =>
                    $student["roll"],

                "obtained_marks" =>
                    $obtained_marks,

                "percentage" =>
                    $percentage,

                "result_status" =>
                    $result_status
            ];
        }

        /* =====================================================
           MERIT POSITION
        ===================================================== */

        $merit_students = [];

        foreach ($generated_results as $result) {

            if (
                $result["result_status"] === "pass"
            ) {

                $merit_students[] = $result;
            }
        }

        /*
         * Sort:
         * 1. Obtained marks DESC
         * 2. Percentage DESC
         * 3. Roll ASC
         */

        usort(
            $merit_students,
            function ($a, $b) {

                if (
                    $a["obtained_marks"] !=
                    $b["obtained_marks"]
                ) {

                    return
                        $a["obtained_marks"] <
                        $b["obtained_marks"]
                            ? 1
                            : -1;
                }

                if (
                    $a["percentage"] !=
                    $b["percentage"]
                ) {

                    return
                        $a["percentage"] <
                        $b["percentage"]
                            ? 1
                            : -1;
                }

                $roll_a =
                    $a["roll"] === null
                        ? 999999
                        : (int)$a["roll"];

                $roll_b =
                    $b["roll"] === null
                        ? 999999
                        : (int)$b["roll"];

                return $roll_a <=> $roll_b;
            }
        );

        /* =====================================================
           UPDATE MERIT
        ===================================================== */

        $merit_update_stmt = $pdo->prepare("
            UPDATE results

            SET merit_position = ?

            WHERE exam_id = ?
              AND student_id = ?
        ");

        $position = 1;

        foreach ($merit_students as $student) {

            $merit_update_stmt->execute([
                $position,
                $exam_id,
                $student["student_id"]
            ]);

            $position++;
        }

        /*
         * Clear merit from non-pass students
         */

        $clear_merit_stmt = $pdo->prepare("
            UPDATE results

            SET merit_position = NULL

            WHERE exam_id = ?
              AND result_status <> 'pass'
        ");

        $clear_merit_stmt->execute([
            $exam_id
        ]);

        /* =====================================================
           COMMIT
        ===================================================== */

        $pdo->commit();

        /*
         * Important:
         * Generate করার পরে result automatically unpublished.
         */

        flashMessage(
            "success",
            "Result successfully generated! "
            . "Total: " . count($generated_results)
            . " | Pass: " . $pass_count
            . " | Fail: " . $fail_count
            . " | Absent: " . $absent_count
            . " | Incomplete: " . $incomplete_count
        );

        redirectResultGenerate($exam_id);

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        flashMessage(
            "error",
            "Result generation failed: " .
            $e->getMessage()
        );

        redirectResultGenerate($exam_id);
    }
}

/* =========================================================
   FLASH
========================================================= */

$flash =
    $_SESSION["result_generate_flash"] ?? null;

unset($_SESSION["result_generate_flash"]);

/* =========================================================
   EXAMS
========================================================= */

$stmt = $pdo->query("
    SELECT
        e.id,
        e.name,
        e.exam_type,
        e.start_date,
        e.end_date,
        e.status,
        e.result_published,

        ay.year AS academic_year,
        c.name AS class_name

    FROM exams e

    INNER JOIN academic_years ay
        ON ay.id = e.academic_year_id

    INNER JOIN classes c
        ON c.id = e.class_id

    WHERE e.status <> 'cancelled'

    ORDER BY
        e.start_date DESC,
        e.id DESC
");

$exams = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================================
   SELECTED EXAM
========================================================= */

$selected_exam_id =
    (int)($_GET["exam_id"] ?? 0);

$selected_exam = null;

foreach ($exams as $exam) {

    if (
        (int)$exam["id"] ===
        $selected_exam_id
    ) {

        $selected_exam = $exam;

        break;
    }
}

/* =========================================================
   CURRENT RESULT STATS
========================================================= */

$preview = null;

if ($selected_exam) {

    $stmt = $pdo->prepare("
        SELECT

            COUNT(*) AS total,

            SUM(
                CASE
                    WHEN result_status = 'pass'
                    THEN 1
                    ELSE 0
                END
            ) AS pass_count,

            SUM(
                CASE
                    WHEN result_status = 'fail'
                    THEN 1
                    ELSE 0
                END
            ) AS fail_count,

            SUM(
                CASE
                    WHEN result_status = 'absent'
                    THEN 1
                    ELSE 0
                END
            ) AS absent_count,

            SUM(
                CASE
                    WHEN result_status = 'incomplete'
                    THEN 1
                    ELSE 0
                END
            ) AS incomplete_count,

            SUM(
                CASE
                    WHEN result_published = 1
                    THEN 1
                    ELSE 0
                END
            ) AS published_count

        FROM results

        WHERE exam_id = ?
    ");

    $stmt->execute([
        $selected_exam_id
    ]);

    $preview =
        $stmt->fetch(PDO::FETCH_ASSOC);
}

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
    Result Generate -
    <?= e($school_name) ?>
</title>

<style>

*{
    box-sizing:border-box;
}

body{
    margin:0;
    background:#f1f5f9;
    color:#0f172a;
    font-family:Arial,Helvetica,sans-serif;
}

.container{
    max-width:1150px;
    margin:auto;
    padding:25px;
}

.header{
    background:linear-gradient(
        135deg,
        #0f766e,
        #115e59
    );
    color:#fff;
    padding:25px;
    border-radius:18px;
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:20px;
    margin-bottom:22px;
}

.brand{
    display:flex;
    align-items:center;
    gap:15px;
}

.logo{
    width:65px;
    height:65px;
    object-fit:contain;
    background:#fff;
    border-radius:12px;
    padding:5px;
}

.header h1{
    margin:0;
    font-size:25px;
}

.header p{
    margin:6px 0 0;
    opacity:.85;
    font-size:13px;
}

.back{
    color:#fff;
    text-decoration:none;
    padding:10px 15px;
    border-radius:9px;
    border:1px solid rgba(255,255,255,.4);
    font-size:13px;
}

.card{
    background:#fff;
    border-radius:16px;
    padding:24px;
    margin-bottom:20px;
    box-shadow:0 7px 25px rgba(15,23,42,.07);
}

.card-title{
    font-size:19px;
    font-weight:800;
    margin-bottom:18px;
}

select{
    width:100%;
    padding:13px;
    border:1px solid #cbd5e1;
    border-radius:9px;
    background:#fff;
    font-size:14px;
}

.exam-info{
    display:grid;
    grid-template-columns:repeat(4,1fr);
    gap:12px;
    margin-top:20px;
}

.info{
    background:#f8fafc;
    border:1px solid #e2e8f0;
    padding:15px;
    border-radius:11px;
}

.info small{
    display:block;
    color:#64748b;
    font-size:11px;
}

.info strong{
    display:block;
    margin-top:5px;
    font-size:15px;
}

.warning{
    background:#fff7ed;
    border:1px solid #fed7aa;
    color:#9a3412;
    padding:14px;
    border-radius:10px;
    margin-top:18px;
    font-size:13px;
}

.success{
    background:#ecfdf5;
    border:1px solid #a7f3d0;
    color:#065f46;
    padding:14px;
    border-radius:10px;
    margin-bottom:20px;
    font-size:13px;
}

.error{
    background:#fef2f2;
    border:1px solid #fecaca;
    color:#991b1b;
    padding:14px;
    border-radius:10px;
    margin-bottom:20px;
    font-size:13px;
}

.btn{
    border:0;
    padding:13px 20px;
    border-radius:9px;
    cursor:pointer;
    font-size:14px;
    font-weight:800;
}

.btn-generate{
    background:#0f766e;
    color:#fff;
}

.btn-generate:hover{
    background:#115e59;
}

.stats{
    display:grid;
    grid-template-columns:repeat(5,1fr);
    gap:12px;
}

.stat{
    background:#f8fafc;
    border:1px solid #e2e8f0;
    padding:18px;
    border-radius:12px;
    text-align:center;
}

.stat-number{
    font-size:25px;
    font-weight:900;
}

.stat-label{
    margin-top:5px;
    color:#64748b;
    font-size:12px;
}

.actions{
    display:flex;
    gap:10px;
    flex-wrap:wrap;
    margin-top:20px;
}

.link-btn{
    display:inline-block;
    text-decoration:none;
    padding:11px 15px;
    border-radius:9px;
    background:#e2e8f0;
    color:#334155;
    font-size:13px;
    font-weight:700;
}

@media(max-width:800px){

    .container{
        padding:12px;
    }

    .header{
        flex-direction:column;
        align-items:flex-start;
    }

    .exam-info{
        grid-template-columns:repeat(2,1fr);
    }

    .stats{
        grid-template-columns:repeat(2,1fr);
    }
}

@media(max-width:500px){

    .exam-info,
    .stats{
        grid-template-columns:1fr;
    }

    .header h1{
        font-size:20px;
    }
}

</style>

</head>

<body>

<div class="container">

    <!-- HEADER -->

    <div class="header">

        <div class="brand">

            <?php if ($logo_path): ?>

                <img
                    src="<?= e($logo_path) ?>"
                    class="logo"
                    alt="School Logo"
                >

            <?php endif; ?>

            <div>

                <h1>
                    Result Generation
                </h1>

                <p>
                    <?= e($school_name) ?>
                </p>

            </div>

        </div>

        <a
            href="results.php"
            class="back"
        >
            ← Result Management
        </a>

    </div>


    <!-- FLASH -->

    <?php if ($flash): ?>

        <div
            class="<?= $flash["type"] === "success"
                ? "success"
                : "error" ?>"
        >

            <?= e($flash["message"]) ?>

        </div>

    <?php endif; ?>


    <!-- EXAM SELECT -->

    <div class="card">

        <div class="card-title">
            Select Examination
        </div>

        <form
            method="GET"
            action="result_generate.php"
        >

            <select
                name="exam_id"
                onchange="this.form.submit()"
            >

                <option value="">
                    -- Select Examination --
                </option>

                <?php foreach ($exams as $exam): ?>

                    <option
                        value="<?= (int)$exam["id"] ?>"
                        <?= $selected_exam_id ===
                            (int)$exam["id"]
                            ? "selected"
                            : "" ?>
                    >

                        <?= e($exam["name"]) ?>

                        -
                        <?= e($exam["class_name"]) ?>

                        -
                        <?= e($exam["academic_year"]) ?>

                    </option>

                <?php endforeach; ?>

            </select>

        </form>


        <?php if ($selected_exam): ?>

            <div class="exam-info">

                <div class="info">

                    <small>
                        Examination
                    </small>

                    <strong>
                        <?= e($selected_exam["name"]) ?>
                    </strong>

                </div>


                <div class="info">

                    <small>
                        Class
                    </small>

                    <strong>
                        <?= e($selected_exam["class_name"]) ?>
                    </strong>

                </div>


                <div class="info">

                    <small>
                        Academic Year
                    </small>

                    <strong>
                        <?= e($selected_exam["academic_year"]) ?>
                    </strong>

                </div>


                <div class="info">

                    <small>
                        Result Published
                    </small>

                    <strong>

                        <?= (int)$selected_exam["result_published"] === 1
                            ? "Published"
                            : "Not Published" ?>

                    </strong>

                </div>

            </div>


            <?php if (
                (int)$selected_exam["result_published"] === 1
            ): ?>

                <div class="warning">

                    ⚠️ এই পরীক্ষার Result ইতোমধ্যে Published।

                    <br><br>

                    নতুন করে Generate করলে পুরোনো Result
                    নতুন Marks অনুযায়ী Update হবে এবং
                    নিরাপত্তার জন্য Result আবার
                    <strong>Unpublished</strong> হয়ে যাবে।

                    Generate করার পর আবার Publish করতে হবে।

                </div>

            <?php endif; ?>


            <form
                method="POST"
                action="result_generate.php"
                onsubmit="return confirmGenerate();"
                style="margin-top:20px;"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($csrf_token) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="generate"
                >

                <input
                    type="hidden"
                    name="exam_id"
                    value="<?= (int)$selected_exam_id ?>"
                >

                <button
                    type="submit"
                    class="btn btn-generate"
                >
                    ⚡ Generate / Re-Generate Result
                </button>

            </form>

        <?php endif; ?>

    </div>


    <!-- CURRENT RESULT -->

    <?php if ($preview): ?>

        <div class="card">

            <div class="card-title">
                Current Result Status
            </div>

            <div class="stats">

                <div class="stat">

                    <div class="stat-number">
                        <?= (int)($preview["total"] ?? 0) ?>
                    </div>

                    <div class="stat-label">
                        Total
                    </div>

                </div>


                <div class="stat">

                    <div class="stat-number">
                        <?= (int)($preview["pass_count"] ?? 0) ?>
                    </div>

                    <div class="stat-label">
                        Pass
                    </div>

                </div>


                <div class="stat">

                    <div class="stat-number">
                        <?= (int)($preview["fail_count"] ?? 0) ?>
                    </div>

                    <div class="stat-label">
                        Fail
                    </div>

                </div>


                <div class="stat">

                    <div class="stat-number">
                        <?= (int)($preview["absent_count"] ?? 0) ?>
                    </div>

                    <div class="stat-label">
                        Absent
                    </div>

                </div>


                <div class="stat">

                    <div class="stat-number">
                        <?= (int)($preview["published_count"] ?? 0) ?>
                    </div>

                    <div class="stat-label">
                        Published
                    </div>

                </div>

            </div>


            <div class="actions">

                <a
                    href="results.php?exam_id=<?= (int)$selected_exam_id ?>"
                    class="link-btn"
                >
                    📊 View Results
                </a>

            </div>

        </div>

    <?php endif; ?>

</div>


<script>

function confirmGenerate(){

    return confirm(
        "Result Generate করবেন?\n\n" +
        "সব শিক্ষার্থীর Marks থেকে Total, " +
        "Percentage, GPA, Grade, Pass/Fail " +
        "এবং Merit Position নতুন করে হিসাব হবে।\n\n" +
        "আগের Result থাকলে Update হবে।\n\n" +
        "Continue করতে OK চাপুন।"
    );

}

</script>

</body>

</html>