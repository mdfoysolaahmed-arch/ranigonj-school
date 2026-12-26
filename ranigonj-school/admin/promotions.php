<?php
session_start();

require_once "../config/database.php";

/*
|--------------------------------------------------------------------------
| AUTHENTICATION
|--------------------------------------------------------------------------
*/

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$allowed_roles = ["super_admin", "exam_admin"];

if (!isset($_SESSION["role"]) || !in_array($_SESSION["role"], $allowed_roles, true)) {
    http_response_code(403);
    exit("Access Denied");
}


/*
|--------------------------------------------------------------------------
| CSRF
|--------------------------------------------------------------------------
*/

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION["csrf_token"];


/*
|--------------------------------------------------------------------------
| SCHOOL SETTINGS
|--------------------------------------------------------------------------
*/

$school = [
    "school_name"    => "Ranigonj High School",
    "school_address" => "",
    "school_phone"   => "",
    "school_email"   => "",
    "school_logo"    => ""
];

try {

    $stmt = $pdo->query("
        SELECT setting_key, setting_value
        FROM school_settings
        WHERE setting_key IN (
            'school_name',
            'school_address',
            'school_phone',
            'school_email',
            'school_logo'
        )
    ");

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $school[$row["setting_key"]] = $row["setting_value"];
    }

} catch (Throwable $e) {
    // Default settings will be used
}


/*
|--------------------------------------------------------------------------
| VARIABLES
|--------------------------------------------------------------------------
*/

$message = "";
$error   = "";

$from_year    = isset($_GET["from_year"]) ? (int)$_GET["from_year"] : 0;
$to_year      = isset($_GET["to_year"]) ? (int)$_GET["to_year"] : 0;
$from_class   = isset($_GET["from_class"]) ? (int)$_GET["from_class"] : 0;
$from_section = isset($_GET["from_section"]) ? (int)$_GET["from_section"] : 0;
$exam_id      = isset($_GET["exam_id"]) ? (int)$_GET["exam_id"] : 0;
$to_section   = isset($_GET["to_section"]) ? (int)$_GET["to_section"] : 0;


/*
|--------------------------------------------------------------------------
| ACADEMIC YEARS
|--------------------------------------------------------------------------
*/

$years = [];

try {

    $stmt = $pdo->query("
        SELECT id, year, name, status
        FROM academic_years
        ORDER BY year DESC
    ");

    $years = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    $years = [];
}


/*
|--------------------------------------------------------------------------
| CLASSES
|--------------------------------------------------------------------------
*/

$classes = [];

try {

    $stmt = $pdo->query("
        SELECT id, name, sort_order, status
        FROM classes
        WHERE status = 'active'
        ORDER BY sort_order ASC, id ASC
    ");

    $classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    $classes = [];
}


/*
|--------------------------------------------------------------------------
| SOURCE SECTIONS
|--------------------------------------------------------------------------
*/

$sections = [];

if ($from_class > 0) {

    $stmt = $pdo->prepare("
        SELECT id, name
        FROM sections
        WHERE class_id = ?
        ORDER BY name ASC
    ");

    $stmt->execute([$from_class]);

    $sections = $stmt->fetchAll(PDO::FETCH_ASSOC);
}


/*
|--------------------------------------------------------------------------
| TARGET CLASS
|--------------------------------------------------------------------------
*/

$target_class = null;

if ($from_class > 0) {

    $stmt = $pdo->prepare("
        SELECT id, name, sort_order
        FROM classes
        WHERE status = 'active'
          AND sort_order > (
              SELECT sort_order
              FROM classes
              WHERE id = ?
              LIMIT 1
          )
        ORDER BY sort_order ASC
        LIMIT 1
    ");

    $stmt->execute([$from_class]);

    $target_class = $stmt->fetch(PDO::FETCH_ASSOC);
}


/*
|--------------------------------------------------------------------------
| TARGET SECTIONS
|--------------------------------------------------------------------------
*/

$target_sections = [];

if ($target_class) {

    $stmt = $pdo->prepare("
        SELECT id, name
        FROM sections
        WHERE class_id = ?
        ORDER BY name ASC
    ");

    $stmt->execute([$target_class["id"]]);

    $target_sections = $stmt->fetchAll(PDO::FETCH_ASSOC);
}


/*
|--------------------------------------------------------------------------
| EXAMS
|--------------------------------------------------------------------------
*/

$exams = [];

if ($from_year > 0 && $from_class > 0) {

    $stmt = $pdo->prepare("
        SELECT
            e.id,
            e.name,
            e.exam_type,
            e.start_date,
            e.end_date,
            e.result_published
        FROM exams e
        WHERE e.academic_year_id = ?
          AND e.class_id = ?
          AND e.status IN ('active','completed')
        ORDER BY e.start_date DESC, e.id DESC
    ");

    $stmt->execute([
        $from_year,
        $from_class
    ]);

    $exams = $stmt->fetchAll(PDO::FETCH_ASSOC);
}


/*
|--------------------------------------------------------------------------
| PROMOTION PROCESS
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    try {

        /*
        |----------------------------------------------------------------------
        | CSRF CHECK
        |----------------------------------------------------------------------
        */

        if (
            !isset($_POST["csrf_token"]) ||
            !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
        ) {
            throw new Exception("Invalid security token. Please refresh the page.");
        }


        /*
        |----------------------------------------------------------------------
        | ACTION
        |----------------------------------------------------------------------
        */

        $action = $_POST["action"] ?? "";


        if ($action !== "promote") {
            throw new Exception("Invalid request.");
        }


        /*
        |----------------------------------------------------------------------
        | INPUT
        |----------------------------------------------------------------------
        */

        $post_from_year    = (int)($_POST["from_year"] ?? 0);
        $post_to_year      = (int)($_POST["to_year"] ?? 0);
        $post_from_class   = (int)($_POST["from_class"] ?? 0);
        $post_from_section = (int)($_POST["from_section"] ?? 0);
        $post_exam_id      = (int)($_POST["exam_id"] ?? 0);
        $post_to_section   = (int)($_POST["to_section"] ?? 0);

        $selected_students = $_POST["students"] ?? [];


        /*
        |----------------------------------------------------------------------
        | BASIC VALIDATION
        |----------------------------------------------------------------------
        */

        if (
            $post_from_year <= 0 ||
            $post_to_year <= 0 ||
            $post_from_class <= 0 ||
            $post_exam_id <= 0 ||
            $post_to_section <= 0
        ) {
            throw new Exception("Please select all required fields.");
        }


        if ($post_from_year === $post_to_year) {
            throw new Exception("Source and target academic year cannot be the same.");
        }


        if (empty($selected_students) || !is_array($selected_students)) {
            throw new Exception("Please select at least one student.");
        }


        /*
        |----------------------------------------------------------------------
        | TARGET CLASS
        |----------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT id, name, sort_order
            FROM classes
            WHERE id = ?
              AND status = 'active'
            LIMIT 1
        ");

        $stmt->execute([$post_from_class]);

        $source_class = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$source_class) {
            throw new Exception("Source class not found.");
        }


        $stmt = $pdo->prepare("
            SELECT id, name, sort_order
            FROM classes
            WHERE status = 'active'
              AND sort_order > ?
            ORDER BY sort_order ASC
            LIMIT 1
        ");

        $stmt->execute([
            $source_class["sort_order"]
        ]);

        $post_target_class = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$post_target_class) {
            throw new Exception(
                "This class has no next class. Class 10 students cannot be promoted further."
            );
        }


        /*
        |----------------------------------------------------------------------
        | TARGET SECTION VALIDATION
        |----------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT id
            FROM sections
            WHERE id = ?
              AND class_id = ?
            LIMIT 1
        ");

        $stmt->execute([
            $post_to_section,
            $post_target_class["id"]
        ]);

        if (!$stmt->fetchColumn()) {
            throw new Exception("Invalid target section.");
        }


        /*
        |----------------------------------------------------------------------
        | EXAM VALIDATION
        |----------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT
                id,
                academic_year_id,
                class_id,
                name,
                result_published
            FROM exams
            WHERE id = ?
              AND academic_year_id = ?
              AND class_id = ?
            LIMIT 1
        ");

        $stmt->execute([
            $post_exam_id,
            $post_from_year,
            $post_from_class
        ]);

        $exam = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$exam) {
            throw new Exception("Selected examination is invalid.");
        }


        /*
        |----------------------------------------------------------------------
        | TARGET YEAR VALIDATION
        |----------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT id, year
            FROM academic_years
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$post_to_year]);

        $target_year_data = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$target_year_data) {
            throw new Exception("Target academic year not found.");
        }


        /*
        |----------------------------------------------------------------------
        | SOURCE YEAR VALIDATION
        |----------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT id, year
            FROM academic_years
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$post_from_year]);

        $source_year_data = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$source_year_data) {
            throw new Exception("Source academic year not found.");
        }


        /*
        |----------------------------------------------------------------------
        | TRANSACTION
        |----------------------------------------------------------------------
        */

        $pdo->beginTransaction();


        /*
        |----------------------------------------------------------------------
        | LOAD SELECTED STUDENTS
        |----------------------------------------------------------------------
        */

        $student_ids = array_values(
            array_unique(
                array_map("intval", $selected_students)
            )
        );

        if (empty($student_ids)) {
            throw new Exception("No valid students selected.");
        }


        $placeholders = implode(
            ",",
            array_fill(0, count($student_ids), "?")
        );


        /*
        |----------------------------------------------------------------------
        | GET SOURCE ENROLLMENTS + RESULTS
        |----------------------------------------------------------------------
        */

        $sql = "
            SELECT
                se.id AS enrollment_id,
                se.student_id,
                se.roll AS old_roll,
                se.section_id AS old_section_id,

                s.student_id AS student_code,
                s.name AS student_name,

                r.id AS result_id,
                r.obtained_marks,
                r.total_marks,
                r.percentage,
                r.gpa,
                r.grade,
                r.result_status,
                r.merit_position

            FROM student_enrollments se

            INNER JOIN students s
                ON s.id = se.student_id

            LEFT JOIN results r
                ON r.student_id = se.student_id
                AND r.exam_id = ?

            WHERE se.academic_year_id = ?
              AND se.class_id = ?
              AND se.student_id IN ($placeholders)

            ORDER BY
                CASE
                    WHEN r.result_status = 'pass' THEN 1
                    WHEN r.result_status = 'fail' THEN 2
                    WHEN r.result_status = 'absent' THEN 3
                    ELSE 4
                END ASC,

                r.obtained_marks DESC,
                r.percentage DESC,
                se.roll ASC,
                s.name ASC
        ";

        $params = [
            $post_exam_id,
            $post_from_year,
            $post_from_class
        ];

        foreach ($student_ids as $sid) {
            $params[] = $sid;
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $students = $stmt->fetchAll(PDO::FETCH_ASSOC);


        if (empty($students)) {
            throw new Exception("Selected students were not found.");
        }


        /*
        |----------------------------------------------------------------------
        | PROMOTED STUDENTS
        |----------------------------------------------------------------------
        */

        $promoted_students = [];


        foreach ($students as $student) {

            $status = strtolower(
                trim((string)($student["result_status"] ?? ""))
            );


            /*
            | PASS
            */

            if ($status === "pass") {

                $promoted_students[] = $student;

            }

        }


        if (empty($promoted_students)) {
            throw new Exception(
                "No selected student has a PASS result. Promotion cannot continue."
            );
        }


        /*
        |----------------------------------------------------------------------
        | SORT BY MERIT
        |----------------------------------------------------------------------
        */

        usort(
            $promoted_students,
            function ($a, $b) {

                $a_marks = (float)($a["obtained_marks"] ?? 0);
                $b_marks = (float)($b["obtained_marks"] ?? 0);

                if ($a_marks != $b_marks) {
                    return $b_marks <=> $a_marks;
                }


                $a_percentage = (float)($a["percentage"] ?? 0);
                $b_percentage = (float)($b["percentage"] ?? 0);

                if ($a_percentage != $b_percentage) {
                    return $b_percentage <=> $a_percentage;
                }


                $a_old_roll = (int)($a["old_roll"] ?? 999999);
                $b_old_roll = (int)($b["old_roll"] ?? 999999);

                if ($a_old_roll != $b_old_roll) {
                    return $a_old_roll <=> $b_old_roll;
                }


                return strcasecmp(
                    (string)$a["student_name"],
                    (string)$b["student_name"]
                );
            }
        );


        /*
        |----------------------------------------------------------------------
        | PREPARE INSERTS
        |----------------------------------------------------------------------
        */

        $insert_enrollment = $pdo->prepare("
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
                'not_applicable'
            )
        ");


        $update_enrollment = $pdo->prepare("
            UPDATE student_enrollments
            SET
                section_id = ?,
                roll = ?,
                status = 'active',
                promotion_status = 'not_applicable'
            WHERE id = ?
        ");


        $update_old_enrollment = $pdo->prepare("
            UPDATE student_enrollments
            SET
                status = 'promoted',
                promotion_status = 'promoted'
            WHERE id = ?
        ");


        $check_target_enrollment = $pdo->prepare("
            SELECT id
            FROM student_enrollments
            WHERE student_id = ?
              AND academic_year_id = ?
            LIMIT 1
        ");


        /*
        |----------------------------------------------------------------------
        | PROMOTION TABLE
        |---------------------------------------------------------------------- 
        */

        $check_promotion = $pdo->prepare("
            SELECT id
            FROM promotions
            WHERE student_id = ?
              AND from_academic_year_id = ?
              AND to_academic_year_id = ?
              AND from_class_id = ?
              AND to_class_id = ?
            LIMIT 1
        ");


        $insert_promotion = $pdo->prepare("
            INSERT INTO promotions
            (
                student_id,
                from_academic_year_id,
                to_academic_year_id,
                from_class_id,
                to_class_id,
                from_section_id,
                to_section_id,
                old_roll,
                new_roll,
                result_id,
                merit_position,
                status,
                promoted_by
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
                'promoted',
                ?
            )
        ");


        $update_promotion = $pdo->prepare("
            UPDATE promotions
            SET
                from_section_id = ?,
                to_section_id = ?,
                old_roll = ?,
                new_roll = ?,
                result_id = ?,
                merit_position = ?,
                status = 'promoted',
                promoted_by = ?
            WHERE id = ?
        ");


        /*
        |----------------------------------------------------------------------
        | PROCESS PROMOTED STUDENTS
        |----------------------------------------------------------------------
        */

        $new_roll = 1;
        $promoted_count = 0;


        foreach ($promoted_students as $student) {

            $student_id = (int)$student["student_id"];

            $old_roll = !empty($student["old_roll"])
                ? (int)$student["old_roll"]
                : null;

            $result_id = !empty($student["result_id"])
                ? (int)$student["result_id"]
                : null;


            /*
            | MERIT POSITION
            */

            $merit_position = $new_roll;


            /*
            | CHECK TARGET ENROLLMENT
            */

            $check_target_enrollment->execute([
                $student_id,
                $post_to_year
            ]);

            $existing_target_enrollment =
                $check_target_enrollment->fetchColumn();


            /*
            | CREATE / UPDATE TARGET ENROLLMENT
            */

            if ($existing_target_enrollment) {

                $update_enrollment->execute([
                    $post_to_section,
                    $new_roll,
                    $existing_target_enrollment
                ]);

            } else {

                $insert_enrollment->execute([
                    $student_id,
                    $post_to_year,
                    $post_target_class["id"],
                    $post_to_section,
                    $new_roll
                ]);

            }


            /*
            | UPDATE OLD ENROLLMENT
            */

            $update_old_enrollment->execute([
                $student["enrollment_id"]
            ]);


            /*
            | PROMOTION RECORD
            */

            $check_promotion->execute([
                $student_id,
                $post_from_year,
                $post_to_year,
                $post_from_class,
                $post_target_class["id"]
            ]);

            $existing_promotion = $check_promotion->fetchColumn();


            if ($existing_promotion) {

                $update_promotion->execute([
                    $student["old_section_id"],
                    $post_to_section,
                    $old_roll,
                    $new_roll,
                    $result_id,
                    $merit_position,
                    $_SESSION["user_id"],
                    $existing_promotion
                ]);

            } else {

                $insert_promotion->execute([
                    $student_id,
                    $post_from_year,
                    $post_to_year,
                    $post_from_class,
                    $post_target_class["id"],
                    $student["old_section_id"],
                    $post_to_section,
                    $old_roll,
                    $new_roll,
                    $result_id,
                    $merit_position,
                    $_SESSION["user_id"]
                ]);

            }


            $new_roll++;
            $promoted_count++;
        }


        /*
        |----------------------------------------------------------------------
        | UPDATE NON-PROMOTED SELECTED STUDENTS
        |----------------------------------------------------------------------
        */

        foreach ($students as $student) {

            if (strtolower((string)$student["result_status"]) === "pass") {
                continue;
            }


            $student_id = (int)$student["student_id"];

            $status = strtolower(
                trim((string)($student["result_status"] ?? ""))
            );


            if ($status === "fail" || $status === "absent") {

                $promotion_status = "not_promoted";
                $enrollment_status = "not_promoted";

            } else {

                $promotion_status = "review";
                $enrollment_status = "active";
            }


            /*
            | UPDATE SOURCE ENROLLMENT
            */

            $stmt_np = $pdo->prepare("
                UPDATE student_enrollments
                SET
                    status = ?,
                    promotion_status = ?
                WHERE id = ?
            ");

            $stmt_np->execute([
                $enrollment_status,
                $promotion_status,
                $student["enrollment_id"]
            ]);


            /*
            | INSERT PROMOTION HISTORY
            */

            $check_promotion->execute([
                $student_id,
                $post_from_year,
                $post_to_year,
                $post_from_class,
                $post_target_class["id"]
            ]);

            $existing_promotion = $check_promotion->fetchColumn();


            $result_id = !empty($student["result_id"])
                ? (int)$student["result_id"]
                : null;


            $old_roll = !empty($student["old_roll"])
                ? (int)$student["old_roll"]
                : null;


            if ($existing_promotion) {

                $stmt_np2 = $pdo->prepare("
                    UPDATE promotions
                    SET
                        from_section_id = ?,
                        to_section_id = ?,
                        old_roll = ?,
                        new_roll = NULL,
                        result_id = ?,
                        merit_position = NULL,
                        status = ?,
                        promoted_by = ?
                    WHERE id = ?
                ");

                $stmt_np2->execute([
                    $student["old_section_id"],
                    $post_to_section,
                    $old_roll,
                    $result_id,
                    $promotion_status,
                    $_SESSION["user_id"],
                    $existing_promotion
                ]);

            } else {

                $stmt_np3 = $pdo->prepare("
                    INSERT INTO promotions
                    (
                        student_id,
                        from_academic_year_id,
                        to_academic_year_id,
                        from_class_id,
                        to_class_id,
                        from_section_id,
                        to_section_id,
                        old_roll,
                        new_roll,
                        result_id,
                        merit_position,
                        status,
                        promoted_by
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
                        NULL,
                        ?,
                        NULL,
                        ?,
                        ?
                    )
                ");

                $stmt_np3->execute([
                    $student_id,
                    $post_from_year,
                    $post_to_year,
                    $post_from_class,
                    $post_target_class["id"],
                    $student["old_section_id"],
                    $post_to_section,
                    $old_roll,
                    $result_id,
                    $promotion_status,
                    $_SESSION["user_id"]
                ]);
            }
        }


        /*
        |----------------------------------------------------------------------
        | COMMIT
        |----------------------------------------------------------------------
        */

        $pdo->commit();


        /*
        |----------------------------------------------------------------------
        | SUCCESS
        |----------------------------------------------------------------------
        */

        $message =
            $promoted_count .
            " জন শিক্ষার্থী সফলভাবে " .
            htmlspecialchars($post_target_class["name"]) .
            " শ্রেণিতে Promote করা হয়েছে।";


        /*
        | REDIRECT VALUES
        */

        $from_year    = $post_from_year;
        $to_year      = $post_to_year;
        $from_class   = $post_from_class;
        $from_section = $post_from_section;
        $exam_id      = $post_exam_id;
        $to_section   = $post_to_section;


    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $error = $e->getMessage();
    }
}


/*
|--------------------------------------------------------------------------
| PREVIEW STUDENTS
|--------------------------------------------------------------------------
*/

$preview_students = [];

if (
    $from_year > 0 &&
    $from_class > 0 &&
    $exam_id > 0
) {

    $sql = "
        SELECT

            se.id AS enrollment_id,
            se.student_id,
            se.roll AS old_roll,
            se.section_id,

            s.student_id AS student_code,
            s.name AS student_name,
            s.photo,

            sec.name AS section_name,

            r.id AS result_id,
            r.obtained_marks,
            r.total_marks,
            r.percentage,
            r.gpa,
            r.grade,
            r.result_status,
            r.merit_position

        FROM student_enrollments se

        INNER JOIN students s
            ON s.id = se.student_id

        LEFT JOIN sections sec
            ON sec.id = se.section_id

        LEFT JOIN results r
            ON r.student_id = se.student_id
            AND r.exam_id = ?

        WHERE se.academic_year_id = ?
          AND se.class_id = ?
    ";

    $params = [
        $exam_id,
        $from_year,
        $from_class
    ];


    if ($from_section > 0) {

        $sql .= "
            AND se.section_id = ?
        ";

        $params[] = $from_section;
    }


    $sql .= "
        ORDER BY

            CASE
                WHEN r.result_status = 'pass' THEN 1
                WHEN r.result_status = 'fail' THEN 2
                WHEN r.result_status = 'absent' THEN 3
                ELSE 4
            END,

            r.obtained_marks DESC,
            r.percentage DESC,
            se.roll ASC,
            s.name ASC
    ";


    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $preview_students = $stmt->fetchAll(PDO::FETCH_ASSOC);
}


/*
|--------------------------------------------------------------------------
| COUNTS
|--------------------------------------------------------------------------
*/

$total_preview = count($preview_students);

$pass_count = 0;
$fail_count = 0;
$absent_count = 0;
$review_count = 0;

foreach ($preview_students as $student) {

    $status = strtolower(
        trim((string)($student["result_status"] ?? ""))
    );

    if ($status === "pass") {
        $pass_count++;
    } elseif ($status === "fail") {
        $fail_count++;
    } elseif ($status === "absent") {
        $absent_count++;
    } else {
        $review_count++;
    }
}


/*
|--------------------------------------------------------------------------
| LOGO
|--------------------------------------------------------------------------
*/

$logo_url = "";

if (!empty($school["school_logo"])) {

    if (
        strpos($school["school_logo"], "http://") === 0 ||
        strpos($school["school_logo"], "https://") === 0
    ) {

        $logo_url = $school["school_logo"];

    } else {

        $logo_url = "../" . ltrim(
            $school["school_logo"],
            "/"
        );
    }
}

?>
<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Promotion Management | <?= htmlspecialchars($school["school_name"]) ?></title>


<style>

*{
    box-sizing:border-box;
    margin:0;
    padding:0;
}

body{
    font-family:
        Inter,
        "Segoe UI",
        Arial,
        sans-serif;

    background:
        linear-gradient(
            135deg,
            #eef2ff,
            #f8fafc,
            #ecfeff
        );

    color:#0f172a;

    min-height:100vh;
}


.container{
    width:min(1450px,94%);
    margin:30px auto 60px;
}


/* HEADER */

.page-header{

    background:
        linear-gradient(
            135deg,
            #0f172a,
            #1e3a8a
        );

    color:white;

    border-radius:24px;

    padding:28px;

    display:flex;
    justify-content:space-between;
    align-items:center;

    gap:20px;

    box-shadow:
        0 20px 45px rgba(15,23,42,.18);

    margin-bottom:22px;
}


.brand{
    display:flex;
    align-items:center;
    gap:16px;
}


.logo{

    width:62px;
    height:62px;

    border-radius:16px;

    background:white;

    object-fit:contain;

    padding:5px;
}


.brand h1{
    font-size:25px;
    margin-bottom:5px;
}


.brand p{
    opacity:.78;
    font-size:13px;
}


.header-actions{

    display:flex;
    gap:9px;
    flex-wrap:wrap;
}


.header-btn{

    text-decoration:none;

    color:white;

    border:1px solid rgba(255,255,255,.2);

    background:rgba(255,255,255,.1);

    padding:10px 14px;

    border-radius:11px;

    font-size:13px;

    font-weight:700;

    transition:.2s;
}


.header-btn:hover{
    background:rgba(255,255,255,.2);
}


/* QUICK LINKS */

.quick-links{

    display:grid;

    grid-template-columns:
        repeat(2,minmax(0,1fr));

    gap:14px;

    margin-bottom:22px;
}


.quick-btn{

    text-decoration:none;

    padding:16px 18px;

    border-radius:15px;

    font-weight:800;

    display:flex;

    align-items:center;

    justify-content:center;

    gap:9px;

    transition:.2s;

    border:1px solid;
}


.history-btn{

    color:#1d4ed8;

    background:#eff6ff;

    border-color:#bfdbfe;
}


.history-btn:hover{
    background:#dbeafe;
    transform:translateY(-2px);
}


.pdf-btn{

    color:#047857;

    background:#ecfdf5;

    border-color:#a7f3d0;
}


.pdf-btn:hover{
    background:#d1fae5;
    transform:translateY(-2px);
}


/* MESSAGE */

.alert{

    padding:15px 18px;

    border-radius:14px;

    margin-bottom:20px;

    font-weight:700;
}


.alert-success{

    background:#ecfdf5;

    color:#047857;

    border:1px solid #a7f3d0;
}


.alert-error{

    background:#fef2f2;

    color:#b91c1c;

    border:1px solid #fecaca;
}


/* FILTER CARD */

.card{

    background:white;

    border-radius:22px;

    padding:23px;

    box-shadow:
        0 15px 35px rgba(15,23,42,.08);

    border:1px solid #e2e8f0;

    margin-bottom:22px;
}


.card-title{

    font-size:18px;

    font-weight:900;

    margin-bottom:18px;

    display:flex;

    align-items:center;

    gap:8px;
}


.filters{

    display:grid;

    grid-template-columns:
        repeat(6,minmax(0,1fr));

    gap:14px;
}


.field label{

    display:block;

    font-size:12px;

    font-weight:800;

    color:#475569;

    margin-bottom:7px;
}


.field select{

    width:100%;

    height:44px;

    border:1px solid #cbd5e1;

    border-radius:11px;

    padding:0 11px;

    background:#fff;

    color:#0f172a;

    outline:none;
}


.field select:focus{

    border-color:#2563eb;

    box-shadow:
        0 0 0 3px rgba(37,99,235,.1);
}


.filter-btn{

    height:44px;

    border:none;

    border-radius:11px;

    background:
        linear-gradient(
            135deg,
            #2563eb,
            #4f46e5
        );

    color:white;

    font-weight:800;

    cursor:pointer;

    width:100%;

    margin-top:20px;
}


/* TARGET INFO */

.target-box{

    background:
        linear-gradient(
            135deg,
            #eff6ff,
            #eef2ff
        );

    border:1px solid #c7d2fe;

    border-radius:17px;

    padding:17px;

    margin-top:18px;

    display:flex;

    justify-content:space-between;

    align-items:center;

    gap:15px;

    flex-wrap:wrap;
}


.target-main{

    font-size:15px;

    font-weight:800;

    color:#1e3a8a;
}


.target-sub{

    font-size:12px;

    color:#64748b;

    margin-top:4px;
}


/* STATS */

.stats{

    display:grid;

    grid-template-columns:
        repeat(5,minmax(0,1fr));

    gap:14px;

    margin-bottom:22px;
}


.stat{

    background:white;

    border-radius:18px;

    padding:19px;

    border:1px solid #e2e8f0;

    box-shadow:
        0 10px 25px rgba(15,23,42,.06);
}


.stat-number{

    font-size:28px;

    font-weight:900;

    margin-bottom:5px;
}


.stat-label{

    font-size:12px;

    color:#64748b;

    font-weight:700;
}


.stat.pass .stat-number{
    color:#059669;
}


.stat.fail .stat-number{
    color:#dc2626;
}


.stat.absent .stat-number{
    color:#d97706;
}


.stat.review .stat-number{
    color:#7c3aed;
}


/* TABLE */

.table-card{

    background:white;

    border-radius:22px;

    border:1px solid #e2e8f0;

    box-shadow:
        0 15px 35px rgba(15,23,42,.08);

    overflow:hidden;
}


.table-header{

    padding:20px 22px;

    border-bottom:1px solid #e2e8f0;

    display:flex;

    justify-content:space-between;

    align-items:center;

    gap:15px;

    flex-wrap:wrap;
}


.table-title{

    font-size:18px;

    font-weight:900;
}


.table-info{

    color:#64748b;

    font-size:12px;
}


.table-wrapper{

    width:100%;

    overflow-x:auto;
}


table{

    width:100%;

    border-collapse:collapse;

    min-width:1000px;
}


th{

    background:#f8fafc;

    color:#475569;

    font-size:11px;

    text-transform:uppercase;

    letter-spacing:.04em;

    padding:14px 12px;

    text-align:left;

    white-space:nowrap;
}


td{

    padding:13px 12px;

    border-top:1px solid #f1f5f9;

    font-size:13px;

    vertical-align:middle;
}


tr:hover td{
    background:#f8fafc;
}


.student{

    display:flex;

    align-items:center;

    gap:10px;
}


.avatar{

    width:40px;

    height:40px;

    border-radius:10px;

    object-fit:cover;

    background:#e2e8f0;
}


.student-name{

    font-weight:800;
}


.student-id{

    font-size:11px;

    color:#64748b;

    margin-top:2px;
}


/* STATUS */

.badge{

    display:inline-flex;

    align-items:center;

    padding:6px 10px;

    border-radius:999px;

    font-size:11px;

    font-weight:900;
}


.badge-pass{

    color:#047857;

    background:#d1fae5;
}


.badge-fail{

    color:#b91c1c;

    background:#fee2e2;
}


.badge-absent{

    color:#b45309;

    background:#fef3c7;
}


.badge-review{

    color:#6d28d9;

    background:#ede9fe;
}


/* FORM */

.promotion-form{

    padding:20px;

    border-top:1px solid #e2e8f0;

    background:#fafafa;
}


.select-all{

    display:flex;

    align-items:center;

    gap:9px;

    margin-bottom:15px;

    font-size:13px;

    font-weight:800;
}


.promote-btn{

    border:none;

    background:
        linear-gradient(
            135deg,
            #059669,
            #0f766e
        );

    color:white;

    padding:13px 20px;

    border-radius:12px;

    font-weight:900;

    cursor:pointer;

    margin-top:16px;

    box-shadow:
        0 8px 20px rgba(5,150,105,.18);
}


.promote-btn:hover{
    transform:translateY(-1px);
}


input[type="checkbox"]{

    width:17px;
    height:17px;

    accent-color:#2563eb;
}


/* EMPTY */

.empty{

    padding:55px 20px;

    text-align:center;

    color:#64748b;
}


.empty-icon{

    font-size:42px;

    margin-bottom:10px;
}


.empty h3{

    color:#334155;

    margin-bottom:6px;
}


/* RESPONSIVE */

@media(max-width:1100px){

    .filters{
        grid-template-columns:
            repeat(3,minmax(0,1fr));
    }

    .stats{
        grid-template-columns:
            repeat(3,minmax(0,1fr));
    }

}


@media(max-width:700px){

    .container{
        width:94%;
        margin-top:15px;
    }


    .page-header{
        padding:20px;

        border-radius:18px;

        flex-direction:column;

        align-items:flex-start;
    }


    .brand h1{
        font-size:20px;
    }


    .filters{

        grid-template-columns:
            1fr;
    }


    .stats{

        grid-template-columns:
            repeat(2,minmax(0,1fr));
    }


    .quick-links{

        grid-template-columns:
            1fr;
    }


    .card{
        padding:17px;
    }

}


@media(max-width:430px){

    .stats{
        grid-template-columns:1fr;
    }

}

</style>

</head>


<body>


<div class="container">


    <!-- HEADER -->

    <div class="page-header">

        <div class="brand">

            <?php
$logo_path = "";

if (!empty($school["school_logo"])) {

    $stored_logo = trim($school["school_logo"]);

    /*
     * যদি database-এ uploads/settings/filename থাকে
     */
    if (
        strpos($stored_logo, "uploads/") === 0 ||
        strpos($stored_logo, "/uploads/") === 0
    ) {
        $logo_path = "../" . ltrim($stored_logo, "/");
    }

    /*
     * যদি database-এ শুধু filename থাকে
     */
    elseif (
        strpos($stored_logo, "http://") !== 0 &&
        strpos($stored_logo, "https://") !== 0
    ) {
        $logo_path = "../uploads/settings/" .
                     basename($stored_logo);
    }

    /*
     * যদি সরাসরি URL হয়
     */
    else {
        $logo_path = $stored_logo;
    }
}
?>

<?php if (!empty($logo_path)): ?>

    <img
        src="<?= htmlspecialchars($logo_path) ?>"
        class="logo"
        alt="School Logo"
        onerror="this.style.display='none';"
    >

<?php else: ?>

    <div
        class="logo"
        style="
            display:flex;
            align-items:center;
            justify-content:center;
            font-size:25px;
            color:#1e3a8a;
        "
    >
        🏫
    </div>

<?php endif; ?>


            <div>

                <h1>
                    Promotion Management
                </h1>

                <p>
                    <?= htmlspecialchars($school["school_name"]) ?>
                </p>

            </div>

        </div>


        <div class="header-actions">

            <a
                href="dashboard.php"
                class="header-btn"
            >
                🏠 Dashboard
            </a>

            <a
                href="results.php"
                class="header-btn"
            >
                📊 Results
            </a>

        </div>

    </div>



    <!-- QUICK LINKS -->

    <div class="quick-links">

        <a
            href="promotion_history.php"
            class="quick-btn history-btn"
        >
            📚 Promotion History
        </a>


        <a
            href="promotion_pdf.php"
            class="quick-btn pdf-btn"
        >
            📄 Merit PDF
        </a>

    </div>



    <!-- SUCCESS -->

    <?php if ($message): ?>

        <div class="alert alert-success">

            ✅ <?= $message ?>

            <div
                style="
                margin-top:12px;
                display:flex;
                gap:10px;
                flex-wrap:wrap;
                "
            >

                <a
                    href="promotion_history.php"
                    class="header-btn"
                    style="
                    color:#047857;
                    background:white;
                    border:1px solid #a7f3d0;
                    "
                >
                    📚 View History
                </a>


                <a
                    href="promotion_pdf.php"
                    class="header-btn"
                    style="
                    color:#1d4ed8;
                    background:white;
                    border:1px solid #bfdbfe;
                    "
                >
                    📄 View Merit PDF
                </a>

            </div>

        </div>

    <?php endif; ?>



    <!-- ERROR -->

    <?php if ($error): ?>

        <div class="alert alert-error">

            ❌ <?= htmlspecialchars($error) ?>

        </div>

    <?php endif; ?>



    <!-- FILTER -->

    <div class="card">

        <div class="card-title">
            ⚙️ Promotion Setup
        </div>


        <form method="GET">

            <div class="filters">


                <!-- FROM YEAR -->

                <div class="field">

                    <label>
                        From Academic Year
                    </label>

                    <select
                        name="from_year"
                        onchange="this.form.submit()"
                    >

                        <option value="">
                            Select Year
                        </option>

                        <?php foreach ($years as $year): ?>

                            <option
                                value="<?= (int)$year["id"] ?>"
                                <?= $from_year == $year["id"] ? "selected" : "" ?>
                            >

                                <?= htmlspecialchars($year["name"] ?: $year["year"]) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>



                <!-- TO YEAR -->

                <div class="field">

                    <label>
                        To Academic Year
                    </label>

                    <select name="to_year">

                        <option value="">
                            Select Target Year
                        </option>

                        <?php foreach ($years as $year): ?>

                            <option
                                value="<?= (int)$year["id"] ?>"
                                <?= $to_year == $year["id"] ? "selected" : "" ?>
                            >

                                <?= htmlspecialchars($year["name"] ?: $year["year"]) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>



                <!-- FROM CLASS -->

                <div class="field">

                    <label>
                        From Class
                    </label>

                    <select
                        name="from_class"
                        onchange="this.form.submit()"
                    >

                        <option value="">
                            Select Class
                        </option>

                        <?php foreach ($classes as $class): ?>

                            <option
                                value="<?= (int)$class["id"] ?>"
                                <?= $from_class == $class["id"] ? "selected" : "" ?>
                            >

                                <?= htmlspecialchars($class["name"]) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>



                <!-- FROM SECTION -->

                <div class="field">

                    <label>
                        From Section
                    </label>

                    <select name="from_section">

                        <option value="">
                            All Sections
                        </option>

                        <?php foreach ($sections as $section): ?>

                            <option
                                value="<?= (int)$section["id"] ?>"
                                <?= $from_section == $section["id"] ? "selected" : "" ?>
                            >

                                <?= htmlspecialchars($section["name"]) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>



                <!-- EXAM -->

                <div class="field">

                    <label>
                        Result Examination
                    </label>

                    <select
                        name="exam_id"
                        onchange="this.form.submit()"
                    >

                        <option value="">
                            Select Exam
                        </option>

                        <?php foreach ($exams as $exam): ?>

                            <option
                                value="<?= (int)$exam["id"] ?>"
                                <?= $exam_id == $exam["id"] ? "selected" : "" ?>
                            >

                                <?= htmlspecialchars($exam["name"]) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>



                <!-- TARGET SECTION -->

                <div class="field">

                    <label>
                        Target Section
                    </label>

                    <select name="to_section">

                        <option value="">
                            Select Section
                        </option>

                        <?php foreach ($target_sections as $section): ?>

                            <option
                                value="<?= (int)$section["id"] ?>"
                                <?= $to_section == $section["id"] ? "selected" : "" ?>
                            >

                                <?= htmlspecialchars($section["name"]) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

            </div>


            <button
                type="submit"
                class="filter-btn"
            >
                🔎 Load Students
            </button>

        </form>



        <?php if ($target_class): ?>

            <div class="target-box">

                <div>

                    <div class="target-main">

                        🎯 Target Class:
                        <?= htmlspecialchars($target_class["name"]) ?>

                    </div>

                    <div class="target-sub">

                        Students who pass the selected examination
                        will receive new rolls according to merit.

                    </div>

                </div>

            </div>

        <?php endif; ?>

    </div>



    <!-- STATS -->

    <?php if ($total_preview > 0): ?>

        <div class="stats">

            <div class="stat">

                <div class="stat-number">
                    <?= $total_preview ?>
                </div>

                <div class="stat-label">
                    Total Students
                </div>

            </div>


            <div class="stat pass">

                <div class="stat-number">
                    <?= $pass_count ?>
                </div>

                <div class="stat-label">
                    Passed
                </div>

            </div>


            <div class="stat fail">

                <div class="stat-number">
                    <?= $fail_count ?>
                </div>

                <div class="stat-label">
                    Failed
                </div>

            </div>


            <div class="stat absent">

                <div class="stat-number">
                    <?= $absent_count ?>
                </div>

                <div class="stat-label">
                    Absent
                </div>

            </div>


            <div class="stat review">

                <div class="stat-number">
                    <?= $review_count ?>
                </div>

                <div class="stat-label">
                    Review
                </div>

            </div>

        </div>

    <?php endif; ?>



    <!-- STUDENTS -->

    <div class="table-card">

        <div class="table-header">

            <div>

                <div class="table-title">
                    👨‍🎓 Promotion Preview
                </div>

                <div class="table-info">

                    Pass students are automatically selected.

                </div>

            </div>

        </div>


        <?php if (empty($preview_students)): ?>

            <div class="empty">

                <div class="empty-icon">
                    📚
                </div>

                <h3>
                    No Students Found
                </h3>

                <p>
                    Select academic year, class and examination
                    to load students.
                </p>

            </div>

        <?php else: ?>


            <form
                method="POST"
                class="promotion-form"
                onsubmit="
                    return confirm(
                        'Are you sure you want to promote the selected students?'
                    );
                "
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($csrf_token) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="promote"
                >

                <input
                    type="hidden"
                    name="from_year"
                    value="<?= (int)$from_year ?>"
                >

                <input
                    type="hidden"
                    name="to_year"
                    value="<?= (int)$to_year ?>"
                >

                <input
                    type="hidden"
                    name="from_class"
                    value="<?= (int)$from_class ?>"
                >

                <input
                    type="hidden"
                    name="from_section"
                    value="<?= (int)$from_section ?>"
                >

                <input
                    type="hidden"
                    name="exam_id"
                    value="<?= (int)$exam_id ?>"
                >

                <input
                    type="hidden"
                    name="to_section"
                    value="<?= (int)$to_section ?>"
                >


                <div class="select-all">

                    <input
                        type="checkbox"
                        id="selectAll"
                    >

                    <label for="selectAll">
                        Select / Unselect All
                    </label>

                </div>


                <div class="table-wrapper">

                    <table>

                        <thead>

                            <tr>

                                <th>
                                    Select
                                </th>

                                <th>
                                    Student
                                </th>

                                <th>
                                    Section
                                </th>

                                <th>
                                    Old Roll
                                </th>

                                <th>
                                    Obtained
                                </th>

                                <th>
                                    Percentage
                                </th>

                                <th>
                                    GPA
                                </th>

                                <th>
                                    Grade
                                </th>

                                <th>
                                    Result
                                </th>

                                <th>
                                    Merit
                                </th>

                            </tr>

                        </thead>


                        <tbody>

                        <?php foreach ($preview_students as $student): ?>

                            <?php

                            $status = strtolower(
                                trim(
                                    (string)(
                                        $student["result_status"] ?? ""
                                    )
                                )
                            );


                            if ($status === "pass") {

                                $badge_class = "badge-pass";
                                $badge_text  = "PASS";

                                $checked = true;

                            } elseif ($status === "fail") {

                                $badge_class = "badge-fail";
                                $badge_text  = "FAIL";

                                $checked = false;

                            } elseif ($status === "absent") {

                                $badge_class = "badge-absent";
                                $badge_text  = "ABSENT";

                                $checked = false;

                            } else {

                                $badge_class = "badge-review";
                                $badge_text  = "REVIEW";

                                $checked = false;
                            }


                            $photo = "";

                            if (!empty($student["photo"])) {

                                $photo = "../" .
                                    ltrim(
                                        $student["photo"],
                                        "/"
                                    );
                            }

                            ?>

                            <tr>


                                <td>

                                    <?php if ($status === "pass"): ?>

                                        <input
                                            type="checkbox"
                                            name="students[]"
                                            value="<?= (int)$student["student_id"] ?>"
                                            class="student-check"
                                            checked
                                        >

                                    <?php else: ?>

                                        <input
                                            type="checkbox"
                                            disabled
                                        >

                                    <?php endif; ?>

                                </td>



                                <td>

                                    <div class="student">

                                        <?php if ($photo): ?>

                                            <img
                                                src="<?= htmlspecialchars($photo) ?>"
                                                class="avatar"
                                                alt="Student"
                                            >

                                        <?php else: ?>

                                            <div
                                                class="avatar"
                                                style="
                                                display:flex;
                                                align-items:center;
                                                justify-content:center;
                                                "
                                            >
                                                👤
                                            </div>

                                        <?php endif; ?>


                                        <div>

                                            <div class="student-name">

                                                <?= htmlspecialchars(
                                                    $student["student_name"]
                                                ) ?>

                                            </div>

                                            <div class="student-id">

                                                <?= htmlspecialchars(
                                                    $student["student_code"]
                                                ) ?>

                                            </div>

                                        </div>

                                    </div>

                                </td>



                                <td>

                                    <?= htmlspecialchars(
                                        $student["section_name"] ?? "-"
                                    ) ?>

                                </td>



                                <td>

                                    <?= $student["old_roll"]
                                        ? (int)$student["old_roll"]
                                        : "-"
                                    ?>

                                </td>



                                <td>

                                    <?= $student["obtained_marks"] !== null
                                        ? htmlspecialchars(
                                            $student["obtained_marks"]
                                        )
                                        : "-"
                                    ?>

                                    /

                                    <?= $student["total_marks"] !== null
                                        ? htmlspecialchars(
                                            $student["total_marks"]
                                        )
                                        : "-"
                                    ?>

                                </td>



                                <td>

                                    <?= $student["percentage"] !== null
                                        ? number_format(
                                            (float)$student["percentage"],
                                            2
                                        ) . "%"
                                        : "-"
                                    ?>

                                </td>



                                <td>

                                    <?= $student["gpa"] !== null
                                        ? number_format(
                                            (float)$student["gpa"],
                                            2
                                        )
                                        : "-"
                                    ?>

                                </td>



                                <td>

                                    <?= htmlspecialchars(
                                        $student["grade"] ?? "-"
                                    ) ?>

                                </td>



                                <td>

                                    <span
                                        class="badge <?= $badge_class ?>"
                                    >
                                        <?= $badge_text ?>
                                    </span>

                                </td>



                                <td>

                                    <?= $student["merit_position"]
                                        ? (int)$student["merit_position"]
                                        : "-"
                                    ?>

                                </td>


                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>


                <button
                    type="submit"
                    class="promote-btn"
                >
                    🚀 Promote Selected Students
                </button>

            </form>


        <?php endif; ?>

    </div>


</div>



<script>

document.addEventListener(
    "DOMContentLoaded",
    function(){

        const selectAll =
            document.getElementById("selectAll");

        if(!selectAll){
            return;
        }


        selectAll.addEventListener(
            "change",
            function(){

                document
                    .querySelectorAll(
                        ".student-check"
                    )
                    .forEach(
                        function(checkbox){

                            checkbox.checked =
                                selectAll.checked;

                        }
                    );

            }
        );


        const checks =
            document.querySelectorAll(
                ".student-check"
            );


        checks.forEach(
            function(check){

                check.addEventListener(
                    "change",
                    function(){

                        const allChecked =
                            document.querySelectorAll(
                                ".student-check:checked"
                            ).length;

                        const total =
                            document.querySelectorAll(
                                ".student-check"
                            ).length;

                        selectAll.checked =
                            total > 0 &&
                            allChecked === total;

                    }
                );

            }
        );

    }
);

</script>


</body>

</html>