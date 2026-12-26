<?php
session_start();
require_once "../config/database.php";

/*
|--------------------------------------------------------------------------
| Ranigonj High School
| Teacher Results / Marks Records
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

$user_id = (int)$_SESSION["user_id"];

/* ----------------------------------------------------------
   Helper
---------------------------------------------------------- */

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function examTypeBangla($type)
{
    $types = [
        "class_test"  => "ক্লাস টেস্ট",
        "half_yearly" => "অর্ধ-বার্ষিক",
        "annual"      => "বার্ষিক",
        "test"        => "টেস্ট",
        "pre_test"    => "প্রি-টেস্ট",
        "other"       => "অন্যান্য"
    ];

    return $types[$type] ?? $type;
}

function gradeFromMarks($percentage)
{
    $percentage = (float)$percentage;

    if ($percentage >= 80) return ["A+", "5.00"];
    if ($percentage >= 70) return ["A", "4.00"];
    if ($percentage >= 60) return ["A-", "3.50"];
    if ($percentage >= 50) return ["B", "3.00"];
    if ($percentage >= 40) return ["C", "2.00"];
    if ($percentage >= 33) return ["D", "1.00"];

    return ["F", "0.00"];
}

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
        t.phone,
        t.photo,
        t.status AS teacher_status

    FROM users u

    LEFT JOIN teachers t
        ON t.id = u.teacher_id

    WHERE u.id = ?
      AND u.role = 'teacher'
      AND u.status = 'active'

    LIMIT 1
");

$teacherStmt->execute([$user_id]);
$teacher = $teacherStmt->fetch(PDO::FETCH_ASSOC);

if (!$teacher || empty($teacher["teacher_db_id"])) {
    die("
        <div style='font-family:Arial;padding:50px;text-align:center'>
            <h2>Teacher Account Not Linked</h2>
            <p>Your teacher account is not linked with a teacher profile.</p>
            <a href='teacher_dashboard.php'>Back to Dashboard</a>
        </div>
    ");
}

$teacher_id = (int)$teacher["teacher_db_id"];

/* ----------------------------------------------------------
   Filters
---------------------------------------------------------- */

$exam_id = isset($_GET["exam_id"]) ? (int)$_GET["exam_id"] : 0;
$class_id = isset($_GET["class_id"]) ? (int)$_GET["class_id"] : 0;
$section_id = isset($_GET["section_id"]) ? (int)$_GET["section_id"] : 0;
$exam_subject_id = isset($_GET["exam_subject_id"])
    ? (int)$_GET["exam_subject_id"]
    : 0;

$student_search = trim($_GET["student_search"] ?? "");

$error = "";
$success = "";

/* ----------------------------------------------------------
   School Settings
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
    // Optional settings
}

/* ----------------------------------------------------------
   Exams
   IMPORTANT:
   No SELECT DISTINCT + ORDER BY c.sort_order problem.
---------------------------------------------------------- */

$examStmt = $pdo->prepare("
    SELECT
        e.id,
        e.name,
        e.exam_type,
        e.start_date,
        e.end_date,
        e.academic_year_id,
        e.class_id,

        ay.year AS academic_year,
        c.name AS class_name,
        c.sort_order AS class_sort_order

    FROM exams e

    INNER JOIN academic_years ay
        ON ay.id = e.academic_year_id

    INNER JOIN classes c
        ON c.id = e.class_id

    WHERE e.status = 'active'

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

    ORDER BY
        c.sort_order ASC,
        e.start_date DESC,
        e.id DESC
");

$examStmt->execute([$teacher_id]);
$exams = $examStmt->fetchAll(PDO::FETCH_ASSOC);

/* ----------------------------------------------------------
   Selected Exam Validation
---------------------------------------------------------- */

$selectedExam = null;

if ($exam_id > 0) {

    foreach ($exams as $exam) {

        if ((int)$exam["id"] === $exam_id) {
            $selectedExam = $exam;
            break;
        }
    }

    if (!$selectedExam) {
        $exam_id = 0;
        $class_id = 0;
        $section_id = 0;
        $exam_subject_id = 0;

        $error = "Selected exam is not available for your assignments.";
    }
}

/* ----------------------------------------------------------
   Classes
---------------------------------------------------------- */

$classes = [];

if ($selectedExam) {

    $classStmt = $pdo->prepare("
        SELECT
            c.id,
            c.name,
            c.sort_order

        FROM classes c

        WHERE c.status = 'active'

          AND c.id = ?

        ORDER BY c.sort_order ASC
    ");

    $classStmt->execute([
        $selectedExam["class_id"]
    ]);

    $classes = $classStmt->fetchAll(PDO::FETCH_ASSOC);

    $class_id = (int)$selectedExam["class_id"];

} else {

    $classStmt = $pdo->prepare("
        SELECT
            c.id,
            c.name,
            c.sort_order

        FROM classes c

        WHERE c.status = 'active'

          AND EXISTS (
              SELECT 1
              FROM teacher_assignments ta

              WHERE ta.teacher_id = ?
                AND ta.class_id = c.id
                AND ta.status = 'active'
          )

        ORDER BY
            c.sort_order ASC,
            c.name ASC
    ");

    $classStmt->execute([$teacher_id]);
    $classes = $classStmt->fetchAll(PDO::FETCH_ASSOC);
}

/* ----------------------------------------------------------
   Sections
---------------------------------------------------------- */

$sections = [];

if ($selectedExam && $class_id > 0) {

    $sectionStmt = $pdo->prepare("
        SELECT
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
        $class_id,
        $selectedExam["id"],
        $teacher_id,
        $selectedExam["academic_year_id"],
        $class_id
    ]);

    $sections = $sectionStmt->fetchAll(PDO::FETCH_ASSOC);

    if ($section_id > 0) {

        $sectionValid = false;

        foreach ($sections as $section) {

            if ((int)$section["id"] === $section_id) {
                $sectionValid = true;
                break;
            }
        }

        if (!$sectionValid) {
            $section_id = 0;
            $error = "You are not authorized for this section.";
        }
    }
}

/* ----------------------------------------------------------
   Subjects
---------------------------------------------------------- */

$subjects = [];

if ($selectedExam) {

    $subjectStmt = $pdo->prepare("
        SELECT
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

        WHERE es.exam_id = ?
          AND es.status = 'active'

          AND EXISTS (
              SELECT 1

              FROM teacher_assignments ta

              WHERE ta.teacher_id = ?
                AND ta.subject_id = es.subject_id
                AND ta.class_id = ?
                AND ta.academic_year_id = ?
                AND ta.status = 'active'
          )

        ORDER BY s.name ASC
    ");

    $subjectStmt->execute([
        $selectedExam["id"],
        $teacher_id,
        $selectedExam["class_id"],
        $selectedExam["academic_year_id"]
    ]);

    $subjects = $subjectStmt->fetchAll(PDO::FETCH_ASSOC);

    if ($exam_subject_id > 0) {

        $subjectValid = false;

        foreach ($subjects as $subject) {

            if ((int)$subject["exam_subject_id"] === $exam_subject_id) {
                $subjectValid = true;
                break;
            }
        }

        if (!$subjectValid) {

            $exam_subject_id = 0;

            $error = "You are not authorized for this subject.";
        }
    }
}

/* ----------------------------------------------------------
   Main Result Records
---------------------------------------------------------- */

$records = [];

if ($selectedExam) {

    $sql = "
        SELECT

            m.id AS mark_id,

            m.cq_marks,
            m.mcq_marks,
            m.practical_marks,
            m.total_marks,
            m.is_absent,
            m.remarks,
            m.created_at,
            m.updated_at,

            e.id AS exam_id,
            e.name AS exam_name,
            e.exam_type,

            ay.year AS academic_year,

            c.id AS class_id,
            c.name AS class_name,
            c.sort_order,

            sec.id AS section_id,
            sec.name AS section_name,

            es.id AS exam_subject_id,
            es.full_marks,
            es.pass_marks,
            es.cq_marks AS max_cq,
            es.mcq_marks AS max_mcq,
            es.practical_marks AS max_practical,

            s.id AS subject_id,
            s.name AS subject_name,
            s.code AS subject_code,

            st.id AS student_db_id,
            st.student_id AS student_code,
            st.name AS student_name,
            st.father_name,
            st.mother_name,

            se.id AS enrollment_id,
            se.roll

        FROM marks m

        INNER JOIN exams e
            ON e.id = m.exam_id

        INNER JOIN academic_years ay
            ON ay.id = e.academic_year_id

        INNER JOIN exam_subjects es
            ON es.id = m.exam_subject_id
           AND es.exam_id = e.id
           AND es.status = 'active'

        INNER JOIN subjects s
            ON s.id = es.subject_id

        INNER JOIN students st
            ON st.id = m.student_id
           AND st.status = 'active'

        INNER JOIN student_enrollments se
            ON se.id = m.enrollment_id
           AND se.student_id = m.student_id
           AND se.academic_year_id = e.academic_year_id
           AND se.class_id = e.class_id
           AND se.status = 'active'

        INNER JOIN classes c
            ON c.id = se.class_id

        INNER JOIN sections sec
            ON sec.id = se.section_id

        WHERE e.status = 'active'

          AND e.id = ?

          AND EXISTS (
              SELECT 1

              FROM teacher_assignments ta

              WHERE ta.teacher_id = ?

                AND ta.subject_id = es.subject_id

                AND ta.class_id = e.class_id

                AND ta.academic_year_id = e.academic_year_id

                AND ta.status = 'active'

                AND (
                    ta.section_id IS NULL
                    OR ta.section_id = se.section_id
                )
          )
    ";

    $params = [
        $selectedExam["id"],
        $teacher_id
    ];

    /* ------------------------------------------------------
       Section Filter
    ------------------------------------------------------ */

    if ($section_id > 0) {

        $sql .= "
            AND se.section_id = ?
        ";

        $params[] = $section_id;
    }

    /* ------------------------------------------------------
       Subject Filter
    ------------------------------------------------------ */

    if ($exam_subject_id > 0) {

        $sql .= "
            AND m.exam_subject_id = ?
        ";

        $params[] = $exam_subject_id;
    }

    /* ------------------------------------------------------
       Student Search
    ------------------------------------------------------ */

    if ($student_search !== "") {

        $sql .= "
            AND (
                st.name LIKE ?
                OR st.student_id LIKE ?
                OR CAST(se.roll AS CHAR) LIKE ?
            )
        ";

        $searchLike = "%" . $student_search . "%";

        $params[] = $searchLike;
        $params[] = $searchLike;
        $params[] = $searchLike;
    }

    $sql .= "
        ORDER BY
            c.sort_order ASC,
            sec.name ASC,

            CASE
                WHEN se.roll IS NULL THEN 1
                ELSE 0
            END,

            se.roll ASC,
            st.name ASC,
            s.name ASC
    ";

    $recordStmt = $pdo->prepare($sql);
    $recordStmt->execute($params);

    $records = $recordStmt->fetchAll(PDO::FETCH_ASSOC);
}

/* ----------------------------------------------------------
   Statistics
---------------------------------------------------------- */

$totalRecords = count($records);

$uniqueStudents = [];

$enteredCount = 0;
$absentCount = 0;
$totalObtained = 0;

foreach ($records as $record) {

    $uniqueStudents[$record["student_db_id"]] = true;

    if (!empty($record["is_absent"])) {
        $absentCount++;
    } else {
        $enteredCount++;
    }

    $totalObtained += (float)$record["total_marks"];
}

$studentCount = count($uniqueStudents);

$completion = $totalRecords > 0
    ? round(($enteredCount / $totalRecords) * 100)
    : 0;

$averageMarks = $totalRecords > 0
    ? round($totalObtained / $totalRecords, 2)
    : 0;

/* ----------------------------------------------------------
   Current Selection Names
---------------------------------------------------------- */

$currentSectionName = "All Sections";
$currentSubjectName = "All Assigned Subjects";

foreach ($sections as $section) {

    if ((int)$section["id"] === $section_id) {
        $currentSectionName = "Section " . $section["name"];
        break;
    }
}

foreach ($subjects as $subject) {

    if ((int)$subject["exam_subject_id"] === $exam_subject_id) {
        $currentSubjectName = $subject["subject_name"];
        break;
    }
}

?>
<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>
    My Results | <?php echo e($schoolName); ?>
</title>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family:
        "Segoe UI",
        Arial,
        sans-serif;

    background:
        linear-gradient(
            135deg,
            #f8fafc 0%,
            #eef2ff 45%,
            #f8fafc 100%
        );

    color: #172033;
}

a {
    text-decoration: none;
}

.topbar {
    position: sticky;
    top: 0;
    z-index: 100;

    background:
        rgba(15, 23, 42, .96);

    backdrop-filter: blur(15px);

    color: white;

    padding: 14px 28px;

    display: flex;
    align-items: center;
    justify-content: space-between;

    box-shadow:
        0 8px 30px rgba(15,23,42,.16);
}

.brand {
    display: flex;
    align-items: center;
    gap: 13px;
}

.logo {
    width: 46px;
    height: 46px;

    object-fit: cover;

    background: white;

    border-radius: 14px;

    padding: 3px;
}

.logo-fallback {
    width: 46px;
    height: 46px;

    border-radius: 14px;

    display: flex;
    align-items: center;
    justify-content: center;

    font-weight: 900;
    font-size: 22px;

    background:
        linear-gradient(
            135deg,
            #4f46e5,
            #7c3aed
        );
}

.brand h1 {
    margin: 0;
    font-size: 17px;
}

.brand p {
    margin: 3px 0 0;

    color: #94a3b8;

    font-size: 11px;
}

.teacher-mini {
    display: flex;
    align-items: center;
    gap: 10px;
}

.teacher-avatar {
    width: 40px;
    height: 40px;

    object-fit: cover;

    border-radius: 50%;

    border: 2px solid rgba(255,255,255,.25);
}

.teacher-avatar-fallback {
    width: 40px;
    height: 40px;

    border-radius: 50%;

    display: flex;
    align-items: center;
    justify-content: center;

    background: #334155;

    font-weight: 800;
}

.teacher-mini strong {
    display: block;
    font-size: 12px;
}

.teacher-mini span {
    display: block;
    font-size: 10px;
    color: #94a3b8;
}

.page {
    max-width: 1500px;
    margin: auto;

    padding: 28px;
}

.back {
    display: inline-flex;
    align-items: center;
    gap: 7px;

    color: #475569;

    font-size: 14px;
    font-weight: 700;

    margin-bottom: 18px;
}

.hero {
    position: relative;
    overflow: hidden;

    background:
        radial-gradient(
            circle at 85% 20%,
            rgba(255,255,255,.18),
            transparent 30%
        ),

        linear-gradient(
            135deg,
            #312e81,
            #2563eb,
            #0f766e
        );

    border-radius: 25px;

    padding: 30px;

    color: white;

    box-shadow:
        0 20px 50px rgba(37,99,235,.20);

    margin-bottom: 22px;
}

.hero:after {
    content: "";

    position: absolute;

    width: 180px;
    height: 180px;

    border-radius: 50%;

    right: -60px;
    bottom: -90px;

    background:
        rgba(255,255,255,.08);
}

.hero-content {
    position: relative;
    z-index: 2;

    display: flex;
    align-items: center;
    justify-content: space-between;

    gap: 20px;
}

.hero h2 {
    margin: 0;

    font-size: 29px;
}

.hero p {
    margin: 8px 0 0;

    color: #dbeafe;

    font-size: 13px;
}

.teacher-code {
    padding: 12px 17px;

    border-radius: 14px;

    background:
        rgba(255,255,255,.12);

    border:
        1px solid rgba(255,255,255,.16);

    backdrop-filter: blur(10px);

    font-size: 12px;
}

/* --------------------------------------------------
   Stats
-------------------------------------------------- */

.stats {
    display: grid;

    grid-template-columns:
        repeat(4, 1fr);

    gap: 15px;

    margin-bottom: 22px;
}

.stat {
    background: white;

    border:
        1px solid #e5e7eb;

    border-radius: 19px;

    padding: 19px;

    box-shadow:
        0 8px 30px rgba(15,23,42,.05);

    position: relative;

    overflow: hidden;
}

.stat:after {
    content: "";

    position: absolute;

    width: 70px;
    height: 70px;

    border-radius: 50%;

    right: -25px;
    bottom: -25px;

    background: #f1f5f9;
}

.stat-icon {
    font-size: 24px;

    margin-bottom: 10px;
}

.stat small {
    display: block;

    color: #64748b;

    font-size: 11px;

    margin-bottom: 4px;
}

.stat strong {
    display: block;

    font-size: 25px;

    color: #0f172a;
}

/* --------------------------------------------------
   Filter
-------------------------------------------------- */

.filter-card {
    background: white;

    border:
        1px solid #e5e7eb;

    border-radius: 21px;

    padding: 22px;

    margin-bottom: 22px;

    box-shadow:
        0 8px 30px rgba(15,23,42,.05);
}

.filter-title {
    display: flex;

    align-items: center;
    justify-content: space-between;

    gap: 15px;

    margin-bottom: 18px;
}

.filter-title h3 {
    margin: 0;

    font-size: 18px;
}

.filter-title span {
    color: #64748b;

    font-size: 12px;
}

.filter-grid {
    display: grid;

    grid-template-columns:
        1.35fr
        1fr
        1fr
        1fr
        1.15fr
        auto;

    gap: 12px;

    align-items: end;
}

.field label {
    display: block;

    margin-bottom: 7px;

    font-size: 11px;

    font-weight: 800;

    color: #475569;
}

.field select,
.field input {
    width: 100%;

    height: 44px;

    border:
        1px solid #dbe1ea;

    border-radius: 11px;

    padding: 0 11px;

    background: #fff;

    outline: none;

    color: #0f172a;

    font-size: 13px;
}

.field select:focus,
.field input:focus {
    border-color: #6366f1;

    box-shadow:
        0 0 0 3px rgba(99,102,241,.10);
}

.btn {
    height: 44px;

    border: 0;

    border-radius: 11px;

    padding: 0 18px;

    cursor: pointer;

    font-weight: 800;

    display: inline-flex;

    align-items: center;
    justify-content: center;

    gap: 7px;
}

.btn-primary {
    background:
        linear-gradient(
            135deg,
            #4f46e5,
            #2563eb
        );

    color: white;

    box-shadow:
        0 7px 18px rgba(79,70,229,.20);
}

.btn-primary:hover {
    transform: translateY(-1px);
}

/* --------------------------------------------------
   Alert
-------------------------------------------------- */

.alert {
    border-radius: 14px;

    padding: 13px 16px;

    margin-bottom: 18px;

    font-size: 13px;

    font-weight: 700;
}

.alert.error {
    background: #fef2f2;
    border: 1px solid #fecaca;
    color: #b91c1c;
}

.alert.success {
    background: #ecfdf5;
    border: 1px solid #a7f3d0;
    color: #047857;
}

/* --------------------------------------------------
   Selection Bar
-------------------------------------------------- */

.selection {
    display: grid;

    grid-template-columns:
        repeat(5, 1fr);

    gap: 12px;

    margin-bottom: 22px;
}

.selection-box {
    background: white;

    border:
        1px solid #e5e7eb;

    border-radius: 16px;

    padding: 14px;
}

.selection-box span {
    display: block;

    color: #64748b;

    font-size: 10px;

    margin-bottom: 4px;
}

.selection-box strong {
    font-size: 13px;
}

/* --------------------------------------------------
   Results Card
-------------------------------------------------- */

.results-card {
    background: white;

    border:
        1px solid #e5e7eb;

    border-radius: 22px;

    overflow: hidden;

    box-shadow:
        0 10px 40px rgba(15,23,42,.06);
}

.results-head {
    padding: 20px 22px;

    display: flex;

    align-items: center;
    justify-content: space-between;

    gap: 15px;

    border-bottom:
        1px solid #e5e7eb;
}

.results-head h3 {
    margin: 0;

    font-size: 18px;
}

.results-head p {
    margin: 5px 0 0;

    color: #64748b;

    font-size: 12px;
}

.completion {
    min-width: 120px;

    text-align: center;

    padding: 10px 14px;

    background: #eef2ff;

    color: #3730a3;

    border-radius: 13px;

    font-size: 11px;

    font-weight: 800;
}

.table-wrap {
    width: 100%;

    overflow-x: auto;
}

table {
    width: 100%;

    border-collapse: collapse;

    min-width: 1200px;
}

th {
    background: #f8fafc;

    color: #475569;

    padding: 13px 11px;

    text-align: left;

    font-size: 10px;

    text-transform: uppercase;

    letter-spacing: .02em;

    border-bottom:
        1px solid #e5e7eb;

    white-space: nowrap;
}

td {
    padding: 13px 11px;

    border-bottom:
        1px solid #f1f5f9;

    font-size: 12px;

    vertical-align: middle;
}

tbody tr:hover {
    background: #fafaff;
}

.roll {
    width: 55px;

    text-align: center;

    font-weight: 900;

    color: #475569;
}

.student-name {
    font-weight: 800;

    color: #0f172a;
}

.student-code {
    margin-top: 3px;

    font-size: 10px;

    color: #94a3b8;
}

.subject {
    font-weight: 800;

    color: #3730a3;
}

.mark {
    font-weight: 800;
}

.total {
    display: inline-flex;

    min-width: 62px;

    padding: 7px 9px;

    justify-content: center;

    border-radius: 9px;

    background: #ecfdf5;

    color: #047857;

    font-weight: 900;
}

.absent {
    display: inline-flex;

    padding: 5px 8px;

    border-radius: 8px;

    background: #fef2f2;

    color: #b91c1c;

    font-size: 10px;

    font-weight: 900;
}

.entered {
    display: inline-flex;

    padding: 5px 8px;

    border-radius: 8px;

    background: #ecfdf5;

    color: #047857;

    font-size: 10px;

    font-weight: 900;
}

.remark {
    max-width: 160px;

    color: #64748b;

    font-size: 11px;
}

/* --------------------------------------------------
   Empty
-------------------------------------------------- */

.empty {
    padding: 70px 25px;

    text-align: center;

    color: #64748b;
}

.empty-icon {
    font-size: 46px;

    margin-bottom: 12px;
}

.empty h3 {
    margin: 0 0 7px;

    color: #0f172a;
}

/* --------------------------------------------------
   Footer
-------------------------------------------------- */

.footer {
    text-align: center;

    padding: 25px;

    color: #94a3b8;

    font-size: 11px;
}

/* --------------------------------------------------
   Responsive
-------------------------------------------------- */

@media (max-width: 1200px) {

    .filter-grid {
        grid-template-columns:
            repeat(3, 1fr);
    }

    .selection {
        grid-template-columns:
            repeat(3, 1fr);
    }

}

@media (max-width: 850px) {

    .stats {
        grid-template-columns:
            repeat(2, 1fr);
    }

    .filter-grid {
        grid-template-columns:
            repeat(2, 1fr);
    }

    .selection {
        grid-template-columns:
            repeat(2, 1fr);
    }

}

@media (max-width: 600px) {

    .topbar {
        padding: 13px 15px;
    }

    .teacher-mini > div {
        display: none;
    }

    .page {
        padding: 15px;
    }

    .hero {
        padding: 22px;
    }

    .hero-content {
        flex-direction: column;

        align-items: flex-start;
    }

    .hero h2 {
        font-size: 23px;
    }

    .stats {
        grid-template-columns: 1fr 1fr;
    }

    .filter-grid {
        grid-template-columns: 1fr;
    }

    .selection {
        grid-template-columns: 1fr;
    }

    .results-head {
        align-items: flex-start;

        flex-direction: column;
    }

    .completion {
        width: 100%;
    }

}

</style>

</head>

<body>

<!-- ======================================================
     TOP BAR
====================================================== -->

<header class="topbar">

    <div class="brand">

        <?php if ($schoolLogo): ?>

            <img
                src="<?php echo e($schoolLogo); ?>"
                class="logo"
                alt="School Logo"
            >

        <?php else: ?>

            <div class="logo-fallback">
                R
            </div>

        <?php endif; ?>

        <div>

            <h1>
                <?php echo e($schoolName); ?>
            </h1>

            <p>
                Teacher Result Management
            </p>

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

                <?php
                echo e(
                    strtoupper(
                        substr(
                            $teacher["teacher_name"] ?: "T",
                            0,
                            1
                        )
                    )
                );
                ?>

            </div>

        <?php endif; ?>


        <div>

            <strong>
                <?php echo e($teacher["teacher_name"]); ?>
            </strong>

            <span>
                Teacher ID:
                <?php echo e($teacher["teacher_code"]); ?>
            </span>

        </div>

    </div>

</header>


<main class="page">

    <a
        href="teacher_dashboard.php"
        class="back"
    >
        ← Back to Teacher Dashboard
    </a>


    <!-- ==================================================
         HERO
    ================================================== -->

    <section class="hero">

        <div class="hero-content">

            <div>

                <h2>
                    📊 My Results
                </h2>

                <p>
                    View student marks for your assigned
                    subjects, classes and sections.
                </p>

            </div>

            <div class="teacher-code">

                Teacher ID:
                <strong>
                    <?php echo e($teacher["teacher_code"]); ?>
                </strong>

            </div>

        </div>

    </section>


    <!-- ==================================================
         ALERT
    ================================================== -->

    <?php if ($error): ?>

        <div class="alert error">

            ⚠️
            <?php echo e($error); ?>

        </div>

    <?php endif; ?>


    <?php if ($success): ?>

        <div class="alert success">

            ✓
            <?php echo e($success); ?>

        </div>

    <?php endif; ?>


    <!-- ==================================================
         STATS
    ================================================== -->

    <section class="stats">

        <div class="stat">

            <div class="stat-icon">
                👨‍🎓
            </div>

            <small>
                Students
            </small>

            <strong>
                <?php echo number_format($studentCount); ?>
            </strong>

        </div>


        <div class="stat">

            <div class="stat-icon">
                📝
            </div>

            <small>
                Marks Entered
            </small>

            <strong>
                <?php echo number_format($enteredCount); ?>
            </strong>

        </div>


        <div class="stat">

            <div class="stat-icon">
                ✅
            </div>

            <small>
                Completion
            </small>

            <strong>
                <?php echo $completion; ?>%
            </strong>

        </div>


        <div class="stat">

            <div class="stat-icon">
                🚫
            </div>

            <small>
                Absent
            </small>

            <strong>
                <?php echo number_format($absentCount); ?>
            </strong>

        </div>

    </section>


    <!-- ==================================================
         FILTER
    ================================================== -->

    <section class="filter-card">

        <div class="filter-title">

            <h3>
                🔎 Find Results
            </h3>

            <span>
                Only your assigned subjects are available.
            </span>

        </div>


        <form
            method="GET"
            id="filterForm"
        >

            <div class="filter-grid">

                <!-- EXAM -->

                <div class="field">

                    <label>
                        📚 Exam
                    </label>

                    <select
                        name="exam_id"
                        id="exam_id"
                        onchange="changeExam()"
                        required
                    >

                        <option value="">
                            Select Exam
                        </option>

                        <?php foreach ($exams as $exam): ?>

                            <option
                                value="<?php echo (int)$exam["id"]; ?>"
                                <?php
                                echo
                                $exam_id == $exam["id"]
                                    ? "selected"
                                    : "";
                                ?>
                            >

                                <?php
                                echo e($exam["name"]);
                                ?>

                                —
                                <?php
                                echo e($exam["class_name"]);
                                ?>

                                —
                                <?php
                                echo e($exam["academic_year"]);
                                ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <!-- CLASS -->

                <div class="field">

                    <label>
                        🏫 Class
                    </label>

                    <select
                        name="class_id"
                        id="class_id"
                        onchange="submitFilter()"
                        <?php
                        echo !$selectedExam
                            ? "disabled"
                            : "";
                        ?>
                    >

                        <option value="">
                            Select Class
                        </option>

                        <?php foreach ($classes as $class): ?>

                            <option
                                value="<?php echo (int)$class["id"]; ?>"
                                <?php
                                echo
                                $class_id == $class["id"]
                                    ? "selected"
                                    : "";
                                ?>
                            >

                                <?php
                                echo e($class["name"]);
                                ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <!-- SECTION -->

                <div class="field">

                    <label>
                        ▦ Section
                    </label>

                    <select
                        name="section_id"
                        onchange="submitFilter()"
                        <?php
                        echo !$selectedExam
                            ? "disabled"
                            : "";
                        ?>
                    >

                        <option value="">
                            All Sections
                        </option>

                        <?php foreach ($sections as $section): ?>

                            <option
                                value="<?php echo (int)$section["id"]; ?>"
                                <?php
                                echo
                                $section_id == $section["id"]
                                    ? "selected"
                                    : "";
                                ?>
                            >

                                Section
                                <?php
                                echo e($section["name"]);
                                ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <!-- SUBJECT -->

                <div class="field">

                    <label>
                        📖 Subject
                    </label>

                    <select
                        name="exam_subject_id"
                        onchange="submitFilter()"
                        <?php
                        echo !$selectedExam
                            ? "disabled"
                            : "";
                        ?>
                    >

                        <option value="">
                            All Assigned Subjects
                        </option>

                        <?php foreach ($subjects as $subject): ?>

                            <option
                                value="<?php echo (int)$subject["exam_subject_id"]; ?>"
                                <?php
                                echo
                                $exam_subject_id ==
                                $subject["exam_subject_id"]
                                    ? "selected"
                                    : "";
                                ?>
                            >

                                <?php
                                echo e($subject["subject_name"]);
                                ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <!-- STUDENT SEARCH -->

                <div class="field">

                    <label>
                        🔍 Student Search
                    </label>

                    <input
                        type="text"
                        name="student_search"
                        value="<?php echo e($student_search); ?>"
                        placeholder="Name / ID / Roll"
                    >

                </div>


                <!-- SEARCH -->

                <div>

                    <button
                        type="submit"
                        class="btn btn-primary"
                    >

                        🔎 Search

                    </button>

                </div>

            </div>

        </form>

    </section>


    <?php if ($selectedExam): ?>

        <!-- ==================================================
             CURRENT SELECTION
        ================================================== -->

        <section class="selection">

            <div class="selection-box">

                <span>
                    Academic Year
                </span>

                <strong>
                    <?php
                    echo e(
                        $selectedExam["academic_year"]
                    );
                    ?>
                </strong>

            </div>


            <div class="selection-box">

                <span>
                    Exam
                </span>

                <strong>
                    <?php
                    echo e(
                        $selectedExam["name"]
                    );
                    ?>
                </strong>

            </div>


            <div class="selection-box">

                <span>
                    Class
                </span>

                <strong>
                    <?php
                    echo e(
                        $selectedExam["class_name"]
                    );
                    ?>
                </strong>

            </div>


            <div class="selection-box">

                <span>
                    Section
                </span>

                <strong>
                    <?php
                    echo e(
                        $currentSectionName
                    );
                    ?>
                </strong>

            </div>


            <div class="selection-box">

                <span>
                    Subject
                </span>

                <strong>
                    <?php
                    echo e(
                        $currentSubjectName
                    );
                    ?>
                </strong>

            </div>

        </section>


        <!-- ==================================================
             RESULTS
        ================================================== -->

        <section class="results-card">

            <div class="results-head">

                <div>

                    <h3>
                        📋 Student Result Records
                    </h3>

                    <p>
                        Marks entered by you are shown below.
                    </p>

                </div>


                <div class="completion">

                    Marks Completion:
                    <?php echo $completion; ?>%

                </div>

            </div>


            <?php if ($records): ?>

                <div class="table-wrap">

                    <table>

                        <thead>

                        <tr>

                            <th>
                                Exam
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
                                Student
                            </th>

                            <th>
                                Subject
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
                                Total
                            </th>

                            <th>
                                Status
                            </th>

                            <th>
                                Remarks
                            </th>

                        </tr>

                        </thead>


                        <tbody>

                        <?php foreach ($records as $record): ?>

                            <?php

                            $percentage = 0;

                            $fullMarks =
                                (float)$record["full_marks"];

                            if ($fullMarks > 0) {

                                $percentage =
                                    (
                                        (float)$record["total_marks"]
                                        /
                                        $fullMarks
                                    ) * 100;
                            }

                            [$grade, $gpa] =
                                gradeFromMarks(
                                    $percentage
                                );

                            ?>

                            <tr>

                                <!-- EXAM -->

                                <td>

                                    <strong>
                                        <?php
                                        echo e(
                                            $record["exam_name"]
                                        );
                                        ?>
                                    </strong>

                                    <div
                                        class="student-code"
                                    >
                                        <?php
                                        echo e(
                                            examTypeBangla(
                                                $record["exam_type"]
                                            )
                                        );
                                        ?>

                                        —
                                        <?php
                                        echo e(
                                            $record["academic_year"]
                                        );
                                        ?>
                                    </div>

                                </td>


                                <!-- CLASS -->

                                <td>

                                    <?php
                                    echo e(
                                        $record["class_name"]
                                    );
                                    ?>

                                </td>


                                <!-- SECTION -->

                                <td>

                                    <strong>
                                        Section
                                        <?php
                                        echo e(
                                            $record["section_name"]
                                        );
                                        ?>
                                    </strong>

                                </td>


                                <!-- ROLL -->

                                <td class="roll">

                                    <?php

                                    echo $record["roll"] !== null
                                        ? e($record["roll"])
                                        : "—";

                                    ?>

                                </td>


                                <!-- STUDENT -->

                                <td>

                                    <div class="student-name">

                                        <?php
                                        echo e(
                                            $record["student_name"]
                                        );
                                        ?>

                                    </div>

                                    <div class="student-code">

                                        ID:
                                        <?php
                                        echo e(
                                            $record["student_code"]
                                        );
                                        ?>

                                    </div>

                                </td>


                                <!-- SUBJECT -->

                                <td class="subject">

                                    <?php
                                    echo e(
                                        $record["subject_name"]
                                    );
                                    ?>

                                    <?php
                                    if (
                                        !empty(
                                            $record["subject_code"]
                                        )
                                    ):
                                    ?>

                                        <div
                                            class="student-code"
                                        >

                                            <?php
                                            echo e(
                                                $record["subject_code"]
                                            );
                                            ?>

                                        </div>

                                    <?php endif; ?>

                                </td>


                                <!-- CQ -->

                                <td class="mark">

                                    <?php

                                    echo
                                    (float)$record["max_cq"] > 0
                                        ? number_format(
                                            (float)$record["cq_marks"],
                                            2
                                        )
                                        : "—";

                                    ?>

                                </td>


                                <!-- MCQ -->

                                <td class="mark">

                                    <?php

                                    echo
                                    (float)$record["max_mcq"] > 0
                                        ? number_format(
                                            (float)$record["mcq_marks"],
                                            2
                                        )
                                        : "—";

                                    ?>

                                </td>


                                <!-- PRACTICAL -->

                                <td class="mark">

                                    <?php

                                    echo
                                    (float)$record["max_practical"] > 0
                                        ? number_format(
                                            (float)$record["practical_marks"],
                                            2
                                        )
                                        : "—";

                                    ?>

                                </td>


                                <!-- TOTAL -->

                                <td>

                                    <span class="total">

                                        <?php
                                        echo number_format(
                                            (float)$record["total_marks"],
                                            2
                                        );
                                        ?>

                                    </span>

                                </td>


                                <!-- STATUS -->

                                <td>

                                    <?php
                                    if (
                                        !empty(
                                            $record["is_absent"]
                                        )
                                    ):
                                    ?>

                                        <span class="absent">
                                            ✕ Absent
                                        </span>

                                    <?php else: ?>

                                        <span class="entered">
                                            ✓ Entered
                                        </span>

                                    <?php endif; ?>

                                </td>


                                <!-- REMARKS -->

                                <td class="remark">

                                    <?php

                                    echo
                                    !empty(
                                        $record["remarks"]
                                    )
                                        ? e(
                                            $record["remarks"]
                                        )
                                        : "—";

                                    ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>


            <?php else: ?>

                <div class="empty">

                    <div class="empty-icon">
                        🔎
                    </div>

                    <h3>
                        No Student Result Found
                    </h3>

                    <p>
                        No marks record matches your selected filters.
                    </p>

                </div>

            <?php endif; ?>

        </section>


    <?php else: ?>


        <!-- ==================================================
             INITIAL EMPTY
        ================================================== -->

        <section class="results-card">

            <div class="empty">

                <div class="empty-icon">
                    📊
                </div>

                <h3>
                    Select an Exam
                </h3>

                <p>
                    Select an exam above to view your student
                    result records.
                </p>

            </div>

        </section>

    <?php endif; ?>


    <div class="footer">

        <?php echo e($schoolName); ?>
        • Teacher Result Management System

    </div>

</main>


<script>

/*
|--------------------------------------------------------------------------
| Filter Functions
|--------------------------------------------------------------------------
*/

function submitFilter()
{
    document.getElementById("filterForm").submit();
}


function changeExam()
{
    const form =
        document.getElementById("filterForm");

    /*
     * When exam changes,
     * old section/subject/student filters
     * should not cause wrong results.
     */

    const section =
        form.querySelector(
            '[name="section_id"]'
        );

    const subject =
        form.querySelector(
            '[name="exam_subject_id"]'
        );

    const student =
        form.querySelector(
            '[name="student_search"]'
        );

    if (section) {
        section.value = "";
    }

    if (subject) {
        subject.value = "";
    }

    if (student) {
        student.value = "";
    }

    form.submit();
}


/*
|--------------------------------------------------------------------------
| Keyboard shortcut
|--------------------------------------------------------------------------
*/

document.addEventListener(
    "keydown",
    function(event) {

        /*
         * Ctrl + F
         * focuses student search
         */

        if (
            event.ctrlKey &&
            event.key.toLowerCase() === "f"
        ) {

            const search =
                document.querySelector(
                    '[name="student_search"]'
                );

            if (search) {

                event.preventDefault();

                search.focus();

                search.select();
            }
        }

    }
);

</script>

</body>
</html>