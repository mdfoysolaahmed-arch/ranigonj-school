<?php
session_start();
require_once "../config/database.php";

/*
|--------------------------------------------------------------------------
| Teacher Marks Entry
| Ranigonj High School
|--------------------------------------------------------------------------
| Teacher can enter marks only for:
| - His/her assigned subject
| - Assigned class
| - Assigned academic year
| - Assigned section OR all sections if assignment section is NULL
|--------------------------------------------------------------------------
*/

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

if (!isset($_SESSION["role"]) || $_SESSION["role"] !== "teacher") {
    header("Location: dashboard.php");
    exit;
}

$user_id = (int) $_SESSION["user_id"];

/* ----------------------------------------------------------
   Helper
---------------------------------------------------------- */
function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function redirectWithMessage($exam_id, $section_id, $exam_subject_id, $type, $message)
{
    $url = "marks_entry.php?"
        . "exam_id=" . (int)$exam_id
        . "&section_id=" . (int)$section_id
        . "&exam_subject_id=" . (int)$exam_subject_id
        . "&" . $type . "=" . urlencode($message);

    header("Location: " . $url);
    exit;
}

/* ----------------------------------------------------------
   CSRF
---------------------------------------------------------- */
if (empty($_SESSION["marks_csrf"])) {
    $_SESSION["marks_csrf"] = bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION["marks_csrf"];

/* ----------------------------------------------------------
   Teacher Profile
---------------------------------------------------------- */
$teacherStmt = $pdo->prepare("
    SELECT
        u.id AS user_id,
        u.name AS user_name,
        u.email AS user_email,
        u.teacher_id,
        t.id AS teacher_db_id,
        t.teacher_id AS teacher_code,
        t.name AS teacher_name,
        t.designation,
        t.subject AS teacher_subject,
        t.photo,
        t.status AS teacher_status
    FROM users u
    LEFT JOIN teachers t ON t.id = u.teacher_id
    WHERE u.id = ?
      AND u.role = 'teacher'
      AND u.status = 'active'
    LIMIT 1
");

$teacherStmt->execute([$user_id]);
$teacher = $teacherStmt->fetch(PDO::FETCH_ASSOC);

if (!$teacher || empty($teacher["teacher_db_id"])) {
    die("
        <div style='font-family:Arial;padding:40px;text-align:center'>
            <h2>Teacher Account Not Linked</h2>
            <p>Your teacher account is not linked with a teacher profile.</p>
            <a href='teacher_dashboard.php'>Back to Dashboard</a>
        </div>
    ");
}

$teacher_id = (int)$teacher["teacher_db_id"];

/* ----------------------------------------------------------
   Selected Filters
---------------------------------------------------------- */
$exam_id = isset($_GET["exam_id"]) ? (int)$_GET["exam_id"] : 0;
$section_id = isset($_GET["section_id"]) ? (int)$_GET["section_id"] : 0;
$exam_subject_id = isset($_GET["exam_subject_id"]) ? (int)$_GET["exam_subject_id"] : 0;

$success = $_GET["success"] ?? "";
$error = $_GET["error"] ?? "";

/* ----------------------------------------------------------
   Save Marks
---------------------------------------------------------- */
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "save_marks") {

    /* CSRF check */
    if (
        empty($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["marks_csrf"], $_POST["csrf_token"])
    ) {
        die("Invalid security token. Please refresh the page and try again.");
    }

    $post_exam_id = (int)($_POST["exam_id"] ?? 0);
    $post_section_id = (int)($_POST["section_id"] ?? 0);
    $post_exam_subject_id = (int)($_POST["exam_subject_id"] ?? 0);

    if (!$post_exam_id || !$post_section_id || !$post_exam_subject_id) {
        redirectWithMessage(
            $post_exam_id,
            $post_section_id,
            $post_exam_subject_id,
            "error",
            "Please select Exam, Section and Subject."
        );
    }

    /* ------------------------------------------------------
       Verify teacher permission + exam subject
    ------------------------------------------------------ */
    $permissionStmt = $pdo->prepare("
        SELECT
            e.id AS exam_id,
            e.academic_year_id,
            e.class_id,
            e.name AS exam_name,
            e.exam_type,
            e.status AS exam_status,

            ay.year AS academic_year,
            c.name AS class_name,

            es.id AS exam_subject_id,
            es.subject_id,
            es.full_marks,
            es.pass_marks,
            es.cq_marks,
            es.mcq_marks,
            es.practical_marks,

            s.name AS subject_name,
            s.code AS subject_code,

            sec.id AS section_id,
            sec.name AS section_name,

            ta.id AS assignment_id,
            ta.section_id AS assigned_section_id

        FROM exams e

        INNER JOIN academic_years ay
            ON ay.id = e.academic_year_id

        INNER JOIN classes c
            ON c.id = e.class_id

        INNER JOIN exam_subjects es
            ON es.exam_id = e.id
           AND es.status = 'active'
           AND es.id = ?

        INNER JOIN subjects s
            ON s.id = es.subject_id

        INNER JOIN sections sec
            ON sec.id = ?
           AND sec.class_id = e.class_id

        INNER JOIN teacher_assignments ta
            ON ta.teacher_id = ?
           AND ta.class_id = e.class_id
           AND ta.subject_id = es.subject_id
           AND ta.academic_year_id = e.academic_year_id
           AND ta.status = 'active'
           AND (
                ta.section_id IS NULL
                OR ta.section_id = sec.id
           )

        WHERE e.id = ?
          AND e.status = 'active'

        LIMIT 1
    ");

    $permissionStmt->execute([
        $post_exam_subject_id,
        $post_section_id,
        $teacher_id,
        $post_exam_id
    ]);

    $permission = $permissionStmt->fetch(PDO::FETCH_ASSOC);

    if (!$permission) {
        redirectWithMessage(
            $post_exam_id,
            $post_section_id,
            $post_exam_subject_id,
            "error",
            "You are not authorized to enter marks for this class, section or subject."
        );
    }

    $full_marks = (float)$permission["full_marks"];
    $cq_max = (float)$permission["cq_marks"];
    $mcq_max = (float)$permission["mcq_marks"];
    $practical_max = (float)$permission["practical_marks"];

    /*
     * If component allocation is not defined at all,
     * CQ field works as general marks field.
     */
    $has_component = ($cq_max > 0 || $mcq_max > 0 || $practical_max > 0);

    /* ------------------------------------------------------
       Get current students
    ------------------------------------------------------ */
    $studentsStmt = $pdo->prepare("
        SELECT
            se.id AS enrollment_id,
            se.student_id,
            se.roll,
            st.student_id AS student_code,
            st.name,
            st.father_name,
            sec.name AS section_name
        FROM student_enrollments se
        INNER JOIN students st
            ON st.id = se.student_id
        INNER JOIN sections sec
            ON sec.id = se.section_id
        WHERE se.academic_year_id = ?
          AND se.class_id = ?
          AND se.section_id = ?
          AND se.status = 'active'
          AND st.status = 'active'
        ORDER BY
            CASE WHEN se.roll IS NULL THEN 1 ELSE 0 END,
            se.roll ASC,
            st.name ASC
    ");

    $studentsStmt->execute([
        $permission["academic_year_id"],
        $permission["class_id"],
        $post_section_id
    ]);

    $students = $studentsStmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$students) {
        redirectWithMessage(
            $post_exam_id,
            $post_section_id,
            $post_exam_subject_id,
            "error",
            "No active students found in this section."
        );
    }

    /* Make allowed student list */
    $allowedStudents = [];

    foreach ($students as $student) {
        $allowedStudents[(int)$student["student_id"]] = [
            "enrollment_id" => (int)$student["enrollment_id"],
            "roll" => $student["roll"]
        ];
    }

    $cq_post = $_POST["cq"] ?? [];
    $mcq_post = $_POST["mcq"] ?? [];
    $practical_post = $_POST["practical"] ?? [];
    $absent_post = $_POST["absent"] ?? [];
    $remarks_post = $_POST["remarks"] ?? [];

    try {

        $pdo->beginTransaction();

        /*
         * We use INSERT ... ON DUPLICATE KEY UPDATE
         * because marks table has unique:
         * exam_id + exam_subject_id + student_id
         */

        $saveStmt = $pdo->prepare("
            INSERT INTO marks (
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
                entered_by
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)

            ON DUPLICATE KEY UPDATE
                enrollment_id = VALUES(enrollment_id),
                cq_marks = VALUES(cq_marks),
                mcq_marks = VALUES(mcq_marks),
                practical_marks = VALUES(practical_marks),
                total_marks = VALUES(total_marks),
                is_absent = VALUES(is_absent),
                remarks = VALUES(remarks),
                entered_by = VALUES(entered_by)
        ");

        foreach ($allowedStudents as $student_id => $studentInfo) {

            $is_absent = isset($absent_post[$student_id]) ? 1 : 0;

            $cq = isset($cq_post[$student_id])
                ? trim((string)$cq_post[$student_id])
                : "0";

            $mcq = isset($mcq_post[$student_id])
                ? trim((string)$mcq_post[$student_id])
                : "0";

            $practical = isset($practical_post[$student_id])
                ? trim((string)$practical_post[$student_id])
                : "0";

            $remarks = isset($remarks_post[$student_id])
                ? trim((string)$remarks_post[$student_id])
                : "";

            /* Absent student */
            if ($is_absent) {
                $cq = 0;
                $mcq = 0;
                $practical = 0;
                $total = 0;
            } else {

                $cq = ($cq === "" ? 0 : (float)$cq);
                $mcq = ($mcq === "" ? 0 : (float)$mcq);
                $practical = ($practical === "" ? 0 : (float)$practical);

                /* Negative check */
                if ($cq < 0 || $mcq < 0 || $practical < 0) {
                    throw new Exception(
                        "Marks cannot be negative. Student: " .
                        $student_id
                    );
                }

                /*
                 * If component exists, validate each component.
                 */
                if ($has_component) {

                    if ($cq > $cq_max) {
                        throw new Exception(
                            "CQ marks exceeded for student: " .
                            $student_id .
                            ". Maximum: " . $cq_max
                        );
                    }

                    if ($mcq > $mcq_max) {
                        throw new Exception(
                            "MCQ marks exceeded for student: " .
                            $student_id .
                            ". Maximum: " . $mcq_max
                        );
                    }

                    if ($practical > $practical_max) {
                        throw new Exception(
                            "Practical marks exceeded for student: " .
                            $student_id .
                            ". Maximum: " . $practical_max
                        );
                    }

                } else {

                    /*
                     * No component defined:
                     * CQ field acts as general marks field.
                     */
                    $mcq = 0;
                    $practical = 0;
                }

                $total = $cq + $mcq + $practical;

                if ($total > $full_marks) {
                    throw new Exception(
                        "Total marks cannot exceed " .
                        $full_marks .
                        ". Student: " . $student_id
                    );
                }
            }

            $remarks = ($remarks === "") ? null : mb_substr($remarks, 0, 255);

            $saveStmt->execute([
                $post_exam_id,
                $post_exam_subject_id,
                $student_id,
                $studentInfo["enrollment_id"],
                number_format($cq, 2, ".", ""),
                number_format($mcq, 2, ".", ""),
                number_format($practical, 2, ".", ""),
                number_format($total, 2, ".", ""),
                $is_absent,
                $remarks,
                $user_id
            ]);
        }

        $pdo->commit();

        redirectWithMessage(
            $post_exam_id,
            $post_section_id,
            $post_exam_subject_id,
            "success",
            "Marks saved successfully."
        );

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        redirectWithMessage(
            $post_exam_id,
            $post_section_id,
            $post_exam_subject_id,
            "error",
            $e->getMessage()
        );
    }
}

/* ----------------------------------------------------------
   Teacher's Available Exams
---------------------------------------------------------- */
$examStmt = $pdo->prepare("
    SELECT DISTINCT
        e.id,
        e.name,
        e.exam_type,
        e.start_date,
        e.end_date,
        e.academic_year_id,
        e.class_id,
        ay.year AS academic_year,
        c.name AS class_name
    FROM teacher_assignments ta

    INNER JOIN exams e
        ON e.academic_year_id = ta.academic_year_id
       AND e.class_id = ta.class_id
       AND e.status = 'active'

    INNER JOIN exam_subjects es
        ON es.exam_id = e.id
       AND es.subject_id = ta.subject_id
       AND es.status = 'active'

    INNER JOIN academic_years ay
        ON ay.id = e.academic_year_id

    INNER JOIN classes c
        ON c.id = e.class_id

    WHERE ta.teacher_id = ?
      AND ta.status = 'active'

    ORDER BY
        e.start_date DESC,
        e.id DESC
");

$examStmt->execute([$teacher_id]);
$exams = $examStmt->fetchAll(PDO::FETCH_ASSOC);

/* ----------------------------------------------------------
   Selected Exam Information
---------------------------------------------------------- */
$selectedExam = null;

if ($exam_id > 0) {

    $selectedExamStmt = $pdo->prepare("
        SELECT
            e.id,
            e.name,
            e.exam_type,
            e.start_date,
            e.end_date,
            e.academic_year_id,
            e.class_id,
            ay.year AS academic_year,
            c.name AS class_name
        FROM exams e
        INNER JOIN academic_years ay
            ON ay.id = e.academic_year_id
        INNER JOIN classes c
            ON c.id = e.class_id
        WHERE e.id = ?
          AND e.status = 'active'
          AND EXISTS (
              SELECT 1
              FROM teacher_assignments ta
              INNER JOIN exam_subjects es
                  ON es.exam_id = e.id
                 AND es.subject_id = ta.subject_id
                 AND es.status = 'active'
              WHERE ta.teacher_id = ?
                AND ta.academic_year_id = e.academic_year_id
                AND ta.class_id = e.class_id
                AND ta.status = 'active'
          )
        LIMIT 1
    ");

    $selectedExamStmt->execute([
        $exam_id,
        $teacher_id
    ]);

    $selectedExam = $selectedExamStmt->fetch(PDO::FETCH_ASSOC);

    if (!$selectedExam) {
        $exam_id = 0;
        $section_id = 0;
        $exam_subject_id = 0;
        $error = "Selected exam is not available for your assignments.";
    }
}

/* ----------------------------------------------------------
   Available Sections
---------------------------------------------------------- */
$sections = [];

if ($selectedExam) {

    $sectionStmt = $pdo->prepare("
        SELECT DISTINCT
            sec.id,
            sec.name
        FROM sections sec

        WHERE sec.class_id = ?
          AND EXISTS (
              SELECT 1
              FROM teacher_assignments ta
              INNER JOIN exam_subjects es
                  ON es.exam_id = ?
                 AND es.subject_id = ta.subject_id
                 AND es.status = 'active'

              WHERE ta.teacher_id = ?
                AND ta.academic_year_id = ?
                AND ta.class_id = ?
                AND ta.status = 'active'
                AND (
                    ta.section_id IS NULL
                    OR ta.section_id = sec.id
                )
          )

        ORDER BY sec.name ASC
    ");

    $sectionStmt->execute([
        $selectedExam["class_id"],
        $selectedExam["id"],
        $teacher_id,
        $selectedExam["academic_year_id"],
        $selectedExam["class_id"]
    ]);

    $sections = $sectionStmt->fetchAll(PDO::FETCH_ASSOC);

    /* Verify selected section */
    if ($section_id > 0) {

        $validSection = false;

        foreach ($sections as $section) {
            if ((int)$section["id"] === $section_id) {
                $validSection = true;
                break;
            }
        }

        if (!$validSection) {
            $section_id = 0;
            $exam_subject_id = 0;
            $error = "You are not authorized for this section.";
        }
    }
}

/* ----------------------------------------------------------
   Available Subjects
---------------------------------------------------------- */
$subjects = [];

if ($selectedExam) {

    $subjectStmt = $pdo->prepare("
        SELECT DISTINCT
            es.id AS exam_subject_id,
            es.subject_id,
            es.full_marks,
            es.pass_marks,
            es.cq_marks,
            es.mcq_marks,
            es.practical_marks,
            s.name AS subject_name,
            s.code AS subject_code
        FROM exam_subjects es

        INNER JOIN subjects s
            ON s.id = es.subject_id

        INNER JOIN teacher_assignments ta
            ON ta.subject_id = es.subject_id
           AND ta.teacher_id = ?
           AND ta.academic_year_id = ?
           AND ta.class_id = ?
           AND ta.status = 'active'

        WHERE es.exam_id = ?
          AND es.status = 'active'

        ORDER BY s.name ASC
    ");

    $subjectStmt->execute([
        $teacher_id,
        $selectedExam["academic_year_id"],
        $selectedExam["class_id"],
        $selectedExam["id"]
    ]);

    $subjects = $subjectStmt->fetchAll(PDO::FETCH_ASSOC);

    /* Verify selected subject */
    if ($exam_subject_id > 0) {

        $validSubject = false;

        foreach ($subjects as $subject) {
            if ((int)$subject["exam_subject_id"] === $exam_subject_id) {
                $validSubject = true;
                break;
            }
        }

        if (!$validSubject) {
            $exam_subject_id = 0;
            $error = "You are not authorized for this subject.";
        }
    }
}

/* ----------------------------------------------------------
   Selected Subject + Final Permission
---------------------------------------------------------- */
$selectedSubject = null;

if ($selectedExam && $section_id > 0 && $exam_subject_id > 0) {

    $selectedSubjectStmt = $pdo->prepare("
        SELECT
            es.id AS exam_subject_id,
            es.exam_id,
            es.subject_id,
            es.full_marks,
            es.pass_marks,
            es.cq_marks,
            es.mcq_marks,
            es.practical_marks,

            s.name AS subject_name,
            s.code AS subject_code,

            sec.id AS section_id,
            sec.name AS section_name,

            ta.section_id AS assigned_section_id

        FROM exam_subjects es

        INNER JOIN subjects s
            ON s.id = es.subject_id

        INNER JOIN sections sec
            ON sec.id = ?

        INNER JOIN teacher_assignments ta
            ON ta.teacher_id = ?
           AND ta.subject_id = es.subject_id
           AND ta.academic_year_id = ?
           AND ta.class_id = ?
           AND ta.status = 'active'
           AND (
                ta.section_id IS NULL
                OR ta.section_id = sec.id
           )

        WHERE es.id = ?
          AND es.exam_id = ?
          AND es.status = 'active'

        LIMIT 1
    ");

    $selectedSubjectStmt->execute([
        $section_id,
        $teacher_id,
        $selectedExam["academic_year_id"],
        $selectedExam["class_id"],
        $exam_subject_id,
        $selectedExam["id"]
    ]);

    $selectedSubject = $selectedSubjectStmt->fetch(PDO::FETCH_ASSOC);

    if (!$selectedSubject) {
        $exam_subject_id = 0;
        $error = "Invalid subject/section selection.";
    }
}

/* ----------------------------------------------------------
   Students + Existing Marks
---------------------------------------------------------- */
$entryStudents = [];

if ($selectedExam && $selectedSubject && $section_id > 0) {

    $entryStmt = $pdo->prepare("
        SELECT
            se.id AS enrollment_id,
            se.student_id,
            se.roll,

            st.student_id AS student_code,
            st.name,
            st.father_name,

            m.id AS mark_id,
            m.cq_marks,
            m.mcq_marks,
            m.practical_marks,
            m.total_marks,
            m.is_absent,
            m.remarks

        FROM student_enrollments se

        INNER JOIN students st
            ON st.id = se.student_id

        LEFT JOIN marks m
            ON m.exam_id = ?
           AND m.exam_subject_id = ?
           AND m.student_id = se.student_id

        WHERE se.academic_year_id = ?
          AND se.class_id = ?
          AND se.section_id = ?
          AND se.status = 'active'
          AND st.status = 'active'

        ORDER BY
            CASE WHEN se.roll IS NULL THEN 1 ELSE 0 END,
            se.roll ASC,
            st.name ASC
    ");

    $entryStmt->execute([
        $selectedExam["id"],
        $selectedSubject["exam_subject_id"],
        $selectedExam["academic_year_id"],
        $selectedExam["class_id"],
        $section_id
    ]);

    $entryStudents = $entryStmt->fetchAll(PDO::FETCH_ASSOC);
}

/* ----------------------------------------------------------
   Exam Type Bengali
---------------------------------------------------------- */
function examTypeBangla($type)
{
    $types = [
        "class_test" => "ক্লাস টেস্ট",
        "half_yearly" => "অর্ধ-বার্ষিক",
        "annual" => "বার্ষিক",
        "test" => "টেস্ট",
        "pre_test" => "প্রি-টেস্ট",
        "other" => "অন্যান্য"
    ];

    return $types[$type] ?? $type;
}

/* ----------------------------------------------------------
   School Logo
---------------------------------------------------------- */
$schoolName = "Ranigonj High School";
$schoolLogo = "";

try {

    $settingsStmt = $pdo->query("
        SELECT setting_key, setting_value
        FROM school_settings
        WHERE setting_key IN ('school_name','school_logo')
    ");

    $settings = $settingsStmt->fetchAll(PDO::FETCH_KEY_PAIR);

    if (!empty($settings["school_name"])) {
        $schoolName = $settings["school_name"];
    }

    if (!empty($settings["school_logo"])) {
        $schoolLogo = "../uploads/settings/" . $settings["school_logo"];
    }

} catch (Throwable $e) {
    // Settings are optional here.
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Marks Entry | <?php echo e($schoolName); ?></title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: "Segoe UI", Arial, sans-serif;
            background: #f4f7fb;
            color: #182230;
        }

        a {
            text-decoration: none;
        }

        .topbar {
            background: linear-gradient(135deg, #101828, #1d2939);
            color: white;
            padding: 18px 28px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            position: sticky;
            top: 0;
            z-index: 100;
            box-shadow: 0 5px 25px rgba(0,0,0,.12);
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .logo {
            width: 46px;
            height: 46px;
            border-radius: 14px;
            object-fit: cover;
            background: white;
            padding: 3px;
        }

        .logo-fallback {
            width: 46px;
            height: 46px;
            border-radius: 14px;
            background: linear-gradient(135deg,#4f46e5,#7c3aed);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            font-weight: 800;
        }

        .brand h1 {
            margin: 0;
            font-size: 18px;
        }

        .brand p {
            margin: 3px 0 0;
            color: #98a2b3;
            font-size: 12px;
        }

        .teacher-mini {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .teacher-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid rgba(255,255,255,.3);
        }

        .teacher-avatar-fallback {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #344054;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
        }

        .teacher-mini strong {
            display: block;
            font-size: 13px;
        }

        .teacher-mini span {
            display: block;
            color: #98a2b3;
            font-size: 11px;
        }

        .page {
            max-width: 1450px;
            margin: auto;
            padding: 28px;
        }

        .back {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #475467;
            margin-bottom: 18px;
            font-weight: 600;
            font-size: 14px;
        }

        .hero {
            background:
                radial-gradient(circle at 90% 20%, rgba(124,58,237,.35), transparent 35%),
                linear-gradient(135deg,#312e81,#4f46e5);
            border-radius: 24px;
            color: white;
            padding: 28px;
            margin-bottom: 22px;
            box-shadow: 0 15px 40px rgba(79,70,229,.20);
        }

        .hero-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
        }

        .hero h2 {
            margin: 0;
            font-size: 28px;
        }

        .hero p {
            margin: 8px 0 0;
            color: #e0e7ff;
        }

        .hero-badge {
            background: rgba(255,255,255,.13);
            border: 1px solid rgba(255,255,255,.18);
            border-radius: 14px;
            padding: 12px 16px;
            font-size: 13px;
            backdrop-filter: blur(10px);
        }

        .alert {
            padding: 14px 18px;
            border-radius: 14px;
            margin-bottom: 20px;
            font-size: 14px;
            font-weight: 600;
        }

        .alert.success {
            background: #ecfdf3;
            color: #027a48;
            border: 1px solid #abefc6;
        }

        .alert.error {
            background: #fef3f2;
            color: #b42318;
            border: 1px solid #fecdca;
        }

        .steps {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 10px;
            margin-bottom: 22px;
        }

        .step {
            background: white;
            border: 1px solid #eaecf0;
            border-radius: 15px;
            padding: 15px;
            position: relative;
        }

        .step-number {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: #eef2ff;
            color: #4338ca;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            margin-bottom: 9px;
        }

        .step.active .step-number {
            background: #4f46e5;
            color: white;
        }

        .step small {
            display: block;
            color: #667085;
            margin-bottom: 3px;
        }

        .step strong {
            font-size: 14px;
        }

        .filter-card {
            background: white;
            border: 1px solid #eaecf0;
            border-radius: 20px;
            padding: 22px;
            margin-bottom: 22px;
            box-shadow: 0 8px 25px rgba(16,24,40,.04);
        }

        .filter-grid {
            display: grid;
            grid-template-columns: 1.3fr 1fr 1fr auto;
            gap: 15px;
            align-items: end;
        }

        .field label {
            display: block;
            font-size: 12px;
            color: #475467;
            font-weight: 700;
            margin-bottom: 7px;
        }

        .field select {
            width: 100%;
            height: 45px;
            border: 1px solid #d0d5dd;
            border-radius: 11px;
            padding: 0 12px;
            background: white;
            color: #101828;
            outline: none;
        }

        .field select:focus {
            border-color: #6366f1;
            box-shadow: 0 0 0 3px rgba(99,102,241,.12);
        }

        .btn {
            border: 0;
            border-radius: 11px;
            height: 45px;
            padding: 0 19px;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-primary {
            background: #4f46e5;
            color: white;
        }

        .btn-primary:hover {
            background: #4338ca;
        }

        .btn-dark {
            background: #101828;
            color: white;
        }

        .context {
            background: white;
            border: 1px solid #eaecf0;
            border-radius: 20px;
            padding: 20px;
            margin-bottom: 22px;
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 12px;
        }

        .context-box {
            background: #f8fafc;
            border-radius: 13px;
            padding: 13px;
        }

        .context-box span {
            display: block;
            color: #667085;
            font-size: 11px;
            margin-bottom: 4px;
        }

        .context-box strong {
            font-size: 14px;
        }

        .marks-card {
            background: white;
            border: 1px solid #eaecf0;
            border-radius: 22px;
            overflow: hidden;
            box-shadow: 0 10px 35px rgba(16,24,40,.06);
        }

        .marks-header {
            padding: 20px 22px;
            border-bottom: 1px solid #eaecf0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
        }

        .marks-header h3 {
            margin: 0;
            font-size: 19px;
        }

        .marks-header p {
            margin: 5px 0 0;
            color: #667085;
            font-size: 13px;
        }

        .marks-summary {
            background: #eef2ff;
            color: #3730a3;
            padding: 10px 14px;
            border-radius: 12px;
            font-size: 13px;
            font-weight: 700;
        }

        .table-wrap {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1000px;
        }

        th {
            background: #f8fafc;
            color: #475467;
            font-size: 12px;
            text-align: left;
            padding: 13px 12px;
            border-bottom: 1px solid #eaecf0;
            white-space: nowrap;
        }

        td {
            padding: 11px 12px;
            border-bottom: 1px solid #f0f2f5;
            vertical-align: middle;
        }

        tbody tr:hover {
            background: #fafaff;
        }

        .roll {
            width: 55px;
            text-align: center;
            font-weight: 800;
            color: #475467;
        }

        .student-name {
            font-weight: 700;
            color: #101828;
        }

        .student-code {
            color: #98a2b3;
            font-size: 11px;
            margin-top: 3px;
        }

        .mark-input {
            width: 90px;
            height: 38px;
            border: 1px solid #d0d5dd;
            border-radius: 9px;
            padding: 0 9px;
            text-align: center;
            font-weight: 700;
            outline: none;
        }

        .mark-input:focus {
            border-color: #6366f1;
            box-shadow: 0 0 0 3px rgba(99,102,241,.10);
        }

        .mark-input:disabled {
            background: #f2f4f7;
            color: #98a2b3;
        }

        .total-box {
            width: 75px;
            height: 38px;
            border-radius: 9px;
            background: #f0fdf4;
            color: #027a48;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
        }

        .absent-box {
            width: 20px;
            height: 20px;
            accent-color: #dc2626;
            cursor: pointer;
        }

        .remarks {
            width: 150px;
            height: 38px;
            border: 1px solid #d0d5dd;
            border-radius: 9px;
            padding: 0 9px;
            outline: none;
        }

        .remarks:focus {
            border-color: #6366f1;
        }

        .save-bar {
            padding: 18px 22px;
            background: #f8fafc;
            border-top: 1px solid #eaecf0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
        }

        .save-info {
            color: #667085;
            font-size: 13px;
        }

        .save-info strong {
            color: #101828;
        }

        .empty {
            padding: 60px 20px;
            text-align: center;
            color: #667085;
        }

        .empty-icon {
            font-size: 42px;
            margin-bottom: 10px;
        }

        @media (max-width: 1000px) {
            .filter-grid {
                grid-template-columns: 1fr 1fr;
            }

            .context {
                grid-template-columns: repeat(2, 1fr);
            }

            .steps {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 650px) {
            .topbar {
                padding: 14px 16px;
            }

            .teacher-mini > div {
                display: none;
            }

            .page {
                padding: 16px;
            }

            .hero {
                padding: 20px;
            }

            .hero-top {
                flex-direction: column;
                align-items: flex-start;
            }

            .hero h2 {
                font-size: 22px;
            }

            .filter-grid {
                grid-template-columns: 1fr;
            }

            .context {
                grid-template-columns: 1fr;
            }

            .steps {
                grid-template-columns: 1fr;
            }

            .marks-header,
            .save-bar {
                align-items: flex-start;
                flex-direction: column;
            }

            .btn {
                width: 100%;
            }
        }
    </style>
</head>

<body>

<header class="topbar">

    <div class="brand">

        <?php if ($schoolLogo): ?>
            <img
                src="<?php echo e($schoolLogo); ?>"
                class="logo"
                alt="School Logo"
            >
        <?php else: ?>
            <div class="logo-fallback">R</div>
        <?php endif; ?>

        <div>
            <h1><?php echo e($schoolName); ?></h1>
            <p>Teacher Marks Entry System</p>
        </div>

    </div>

    <div class="teacher-mini">

        <?php if (!empty($teacher["photo"])): ?>

            <img
                src="../uploads/teachers/<?php echo e($teacher["photo"]); ?>"
                class="teacher-avatar"
                alt="Teacher"
            >

        <?php else: ?>

            <div class="teacher-avatar-fallback">
                <?php echo e(strtoupper(substr($teacher["teacher_name"] ?: "T", 0, 1))); ?>
            </div>

        <?php endif; ?>

        <div>
            <strong><?php echo e($teacher["teacher_name"]); ?></strong>
            <span><?php echo e($teacher["designation"]); ?></span>
        </div>

    </div>

</header>


<main class="page">

    <a href="teacher_dashboard.php" class="back">
        ← Back to Teacher Dashboard
    </a>


    <section class="hero">

        <div class="hero-top">

            <div>
                <h2>📝 Marks Entry</h2>
                <p>
                    Enter and update student marks for your assigned subjects.
                </p>
            </div>

            <div class="hero-badge">
                Teacher ID:
                <strong><?php echo e($teacher["teacher_code"]); ?></strong>
            </div>

        </div>

    </section>


    <?php if ($success): ?>

        <div class="alert success">
            ✓ <?php echo e($success); ?>
        </div>

    <?php endif; ?>


    <?php if ($error): ?>

        <div class="alert error">
            ⚠ <?php echo e($error); ?>
        </div>

    <?php endif; ?>


    <!-- STEPS -->

    <div class="steps">

        <div class="step active">
            <div class="step-number">1</div>
            <small>Academic Year</small>
            <strong>
                <?php
                echo $selectedExam
                    ? e($selectedExam["academic_year"])
                    : "Select Exam";
                ?>
            </strong>
        </div>

        <div class="step <?php echo $selectedExam ? "active" : ""; ?>">
            <div class="step-number">2</div>
            <small>Exam</small>
            <strong>
                <?php
                echo $selectedExam
                    ? e($selectedExam["name"])
                    : "Select Exam";
                ?>
            </strong>
        </div>

        <div class="step <?php echo $selectedExam ? "active" : ""; ?>">
            <div class="step-number">3</div>
            <small>Class</small>
            <strong>
                <?php
                echo $selectedExam
                    ? e($selectedExam["class_name"])
                    : "—";
                ?>
            </strong>
        </div>

        <div class="step <?php echo $section_id ? "active" : ""; ?>">
            <div class="step-number">4</div>
            <small>Section</small>
            <strong>
                <?php
                if ($selectedSubject) {
                    echo e($selectedSubject["section_name"]);
                } elseif ($section_id) {
                    echo "Selected";
                } else {
                    echo "Select Section";
                }
                ?>
            </strong>
        </div>

        <div class="step <?php echo $selectedSubject ? "active" : ""; ?>">
            <div class="step-number">5</div>
            <small>Subject</small>
            <strong>
                <?php
                echo $selectedSubject
                    ? e($selectedSubject["subject_name"])
                    : "Select Subject";
                ?>
            </strong>
        </div>

    </div>


    <!-- FILTER -->

    <form method="GET" class="filter-card">

        <div class="filter-grid">

            <div class="field">

                <label>📚 Exam</label>

                <select
                    name="exam_id"
                    onchange="this.form.submit()"
                    required
                >

                    <option value="">Select Exam</option>

                    <?php foreach ($exams as $exam): ?>

                        <option
                            value="<?php echo (int)$exam["id"]; ?>"
                            <?php echo $exam_id == $exam["id"] ? "selected" : ""; ?>
                        >
                            <?php echo e($exam["name"]); ?>
                            —
                            <?php echo e($exam["class_name"]); ?>
                            —
                            <?php echo e($exam["academic_year"]); ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <div class="field">

                <label>🏫 Section</label>

                <select
                    name="section_id"
                    <?php echo !$selectedExam ? "disabled" : ""; ?>
                    onchange="this.form.submit()"
                >

                    <option value="">Select Section</option>

                    <?php foreach ($sections as $section): ?>

                        <option
                            value="<?php echo (int)$section["id"]; ?>"
                            <?php echo $section_id == $section["id"] ? "selected" : ""; ?>
                        >
                            Section <?php echo e($section["name"]); ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <div class="field">

                <label>📖 Subject</label>

                <select
                    name="exam_subject_id"
                    <?php echo (!$selectedExam || !$section_id) ? "disabled" : ""; ?>
                    onchange="this.form.submit()"
                >

                    <option value="">Select Subject</option>

                    <?php foreach ($subjects as $subject): ?>

                        <option
                            value="<?php echo (int)$subject["exam_subject_id"]; ?>"
                            <?php echo $exam_subject_id == $subject["exam_subject_id"] ? "selected" : ""; ?>
                        >
                            <?php echo e($subject["subject_name"]); ?>
                            — <?php echo e($subject["full_marks"]); ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <div>

                <button type="submit" class="btn btn-primary">
                    🔍 Load
                </button>

            </div>

        </div>

    </form>


    <?php if ($selectedExam && $selectedSubject): ?>

        <!-- CONTEXT -->

        <div class="context">

            <div class="context-box">
                <span>Academic Year</span>
                <strong><?php echo e($selectedExam["academic_year"]); ?></strong>
            </div>

            <div class="context-box">
                <span>Exam</span>
                <strong><?php echo e($selectedExam["name"]); ?></strong>
            </div>

            <div class="context-box">
                <span>Class</span>
                <strong><?php echo e($selectedExam["class_name"]); ?></strong>
            </div>

            <div class="context-box">
                <span>Section</span>
                <strong><?php echo e($selectedSubject["section_name"]); ?></strong>
            </div>

            <div class="context-box">
                <span>Subject</span>
                <strong><?php echo e($selectedSubject["subject_name"]); ?></strong>
            </div>

        </div>


        <!-- MARKS CARD -->

        <form method="POST" class="marks-card" id="marksForm">

            <input
                type="hidden"
                name="action"
                value="save_marks"
            >

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo e($csrf_token); ?>"
            >

            <input
                type="hidden"
                name="exam_id"
                value="<?php echo (int)$selectedExam["id"]; ?>"
            >

            <input
                type="hidden"
                name="section_id"
                value="<?php echo (int)$section_id; ?>"
            >

            <input
                type="hidden"
                name="exam_subject_id"
                value="<?php echo (int)$selectedSubject["exam_subject_id"]; ?>"
            >


            <div class="marks-header">

                <div>

                    <h3>
                        <?php echo e($selectedSubject["subject_name"]); ?>
                    </h3>

                    <p>
                        <?php echo e($selectedExam["name"]); ?>
                        • Section <?php echo e($selectedSubject["section_name"]); ?>
                    </p>

                </div>

                <div class="marks-summary">

                    Full Marks:
                    <?php echo e($selectedSubject["full_marks"]); ?>

                    &nbsp; | &nbsp;

                    Pass:
                    <?php echo e($selectedSubject["pass_marks"]); ?>

                </div>

            </div>


            <?php if ($entryStudents): ?>

                <div class="table-wrap">

                    <table>

                        <thead>

                        <tr>

                            <th class="roll">Roll</th>

                            <th>Student</th>

                            <?php if ((float)$selectedSubject["cq_marks"] > 0): ?>

                                <th>
                                    CQ
                                    (<?php echo e($selectedSubject["cq_marks"]); ?>)
                                </th>

                            <?php else: ?>

                                <th>
                                    Marks
                                    (<?php echo e($selectedSubject["full_marks"]); ?>)
                                </th>

                            <?php endif; ?>


                            <?php if ((float)$selectedSubject["mcq_marks"] > 0): ?>

                                <th>
                                    MCQ
                                    (<?php echo e($selectedSubject["mcq_marks"]); ?>)
                                </th>

                            <?php endif; ?>


                            <?php if ((float)$selectedSubject["practical_marks"] > 0): ?>

                                <th>
                                    Practical
                                    (<?php echo e($selectedSubject["practical_marks"]); ?>)
                                </th>

                            <?php endif; ?>


                            <th>Total</th>

                            <th>Absent</th>

                            <th>Remarks</th>

                        </tr>

                        </thead>


                        <tbody>

                        <?php foreach ($entryStudents as $student): ?>

                            <?php

                            $sid = (int)$student["student_id"];

                            $cq_value = $student["cq_marks"] !== null
                                ? (float)$student["cq_marks"]
                                : "";

                            $mcq_value = $student["mcq_marks"] !== null
                                ? (float)$student["mcq_marks"]
                                : "";

                            $practical_value = $student["practical_marks"] !== null
                                ? (float)$student["practical_marks"]
                                : "";

                            $total_value = $student["total_marks"] !== null
                                ? (float)$student["total_marks"]
                                : 0;

                            $is_absent = !empty($student["is_absent"]);

                            ?>

                            <tr>

                                <td class="roll">
                                    <?php
                                    echo $student["roll"] !== null
                                        ? e($student["roll"])
                                        : "—";
                                    ?>
                                </td>


                                <td>

                                    <div class="student-name">
                                        <?php echo e($student["name"]); ?>
                                    </div>

                                    <div class="student-code">
                                        <?php echo e($student["student_code"]); ?>
                                    </div>

                                </td>


                                <!-- CQ / GENERAL -->

                                <td>

                                    <input
                                        type="number"
                                        class="mark-input mark-field"
                                        name="cq[<?php echo $sid; ?>]"
                                        value="<?php echo $cq_value !== "" ? e($cq_value) : ""; ?>"
                                        min="0"
                                        max="<?php
                                            echo (float)$selectedSubject["cq_marks"] > 0
                                                ? e($selectedSubject["cq_marks"])
                                                : e($selectedSubject["full_marks"]);
                                        ?>"
                                        step="0.01"
                                        data-student="<?php echo $sid; ?>"
                                        data-type="cq"
                                        <?php echo $is_absent ? "disabled" : ""; ?>
                                    >

                                </td>


                                <!-- MCQ -->

                                <?php if ((float)$selectedSubject["mcq_marks"] > 0): ?>

                                    <td>

                                        <input
                                            type="number"
                                            class="mark-input mark-field"
                                            name="mcq[<?php echo $sid; ?>]"
                                            value="<?php echo $mcq_value !== "" ? e($mcq_value) : ""; ?>"
                                            min="0"
                                            max="<?php echo e($selectedSubject["mcq_marks"]); ?>"
                                            step="0.01"
                                            data-student="<?php echo $sid; ?>"
                                            data-type="mcq"
                                            <?php echo $is_absent ? "disabled" : ""; ?>
                                        >

                                    </td>

                                <?php endif; ?>


                                <!-- PRACTICAL -->

                                <?php if ((float)$selectedSubject["practical_marks"] > 0): ?>

                                    <td>

                                        <input
                                            type="number"
                                            class="mark-input mark-field"
                                            name="practical[<?php echo $sid; ?>]"
                                            value="<?php echo $practical_value !== "" ? e($practical_value) : ""; ?>"
                                            min="0"
                                            max="<?php echo e($selectedSubject["practical_marks"]); ?>"
                                            step="0.01"
                                            data-student="<?php echo $sid; ?>"
                                            data-type="practical"
                                            <?php echo $is_absent ? "disabled" : ""; ?>
                                        >

                                    </td>

                                <?php endif; ?>


                                <!-- TOTAL -->

                                <td>

                                    <div
                                        class="total-box"
                                        id="total-<?php echo $sid; ?>"
                                    >
                                        <?php echo e(number_format($total_value, 2)); ?>
                                    </div>

                                </td>


                                <!-- ABSENT -->

                                <td>

                                    <input
                                        type="checkbox"
                                        class="absent-box"
                                        name="absent[<?php echo $sid; ?>]"
                                        value="1"
                                        data-student="<?php echo $sid; ?>"
                                        <?php echo $is_absent ? "checked" : ""; ?>
                                    >

                                </td>


                                <!-- REMARKS -->

                                <td>

                                    <input
                                        type="text"
                                        class="remarks"
                                        name="remarks[<?php echo $sid; ?>]"
                                        value="<?php echo e($student["remarks"] ?? ""); ?>"
                                        maxlength="255"
                                        placeholder="Optional"
                                    >

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>


                <div class="save-bar">

                    <div class="save-info">
                        <strong><?php echo count($entryStudents); ?></strong>
                        students loaded.
                        Enter marks carefully and click Save.
                    </div>

                    <button
                        type="submit"
                        class="btn btn-primary"
                    >
                        💾 Save All Marks
                    </button>

                </div>

            <?php else: ?>

                <div class="empty">

                    <div class="empty-icon">👨‍🎓</div>

                    <h3>No Students Found</h3>

                    <p>
                        There are no active students in this section.
                    </p>

                </div>

            <?php endif; ?>

        </form>

    <?php else: ?>

        <div class="filter-card">

            <div class="empty">

                <div class="empty-icon">📚</div>

                <h3>Select Exam, Section & Subject</h3>

                <p>
                    Select your assigned exam, section and subject above
                    to load students and enter marks.
                </p>

            </div>

        </div>

    <?php endif; ?>

</main>


<script>

    /*
    |--------------------------------------------------------------------------
    | Live Total Calculation
    |--------------------------------------------------------------------------
    */

    function updateStudentTotal(studentId) {

        const rowInputs = document.querySelectorAll(
            '.mark-field[data-student="' + studentId + '"]'
        );

        let total = 0;

        rowInputs.forEach(function(input) {

            if (!input.disabled) {

                let value = parseFloat(input.value);

                if (!isNaN(value)) {
                    total += value;
                }

            }

        });

        const totalBox = document.getElementById(
            "total-" + studentId
        );

        if (totalBox) {
            totalBox.textContent = total.toFixed(2);
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Input Events
    |--------------------------------------------------------------------------
    */

    document.querySelectorAll(".mark-field").forEach(function(input) {

        input.addEventListener("input", function() {

            const studentId = this.dataset.student;

            updateStudentTotal(studentId);

        });

    });


    /*
    |--------------------------------------------------------------------------
    | Absent Toggle
    |--------------------------------------------------------------------------
    */

    document.querySelectorAll(".absent-box").forEach(function(checkbox) {

        checkbox.addEventListener("change", function() {

            const studentId = this.dataset.student;

            const fields = document.querySelectorAll(
                '.mark-field[data-student="' + studentId + '"]'
            );

            fields.forEach(function(field) {

                field.disabled = checkbox.checked;

                if (checkbox.checked) {
                    field.value = "";
                }

            });

            updateStudentTotal(studentId);

        });

    });


    /*
    |--------------------------------------------------------------------------
    | Initial Totals
    |--------------------------------------------------------------------------
    */

    document.querySelectorAll(".mark-field").forEach(function(input) {

        updateStudentTotal(input.dataset.student);

    });


    /*
    |--------------------------------------------------------------------------
    | Prevent accidental double submit
    |--------------------------------------------------------------------------
    */

    const marksForm = document.getElementById("marksForm");

    if (marksForm) {

        marksForm.addEventListener("submit", function() {

            const button = this.querySelector(
                'button[type="submit"]'
            );

            if (button) {

                button.disabled = true;
                button.innerHTML = "⏳ Saving Marks...";

            }

        });

    }

</script>

</body>
</html>