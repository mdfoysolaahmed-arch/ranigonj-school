<?php
session_start();
require_once "../config/database.php";

/*
|--------------------------------------------------------------------------
| Ranigonj High School
| Exam Management
|--------------------------------------------------------------------------
*/

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$role = $_SESSION["role"] ?? "";

if (!in_array($role, ["super_admin", "exam_admin"], true)) {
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

function examTypeName($type)
{
    $types = [
        "class_test"  => "ক্লাস টেস্ট",
        "half_yearly" => "অর্ধ-বার্ষিক পরীক্ষা",
        "annual"      => "বার্ষিক পরীক্ষা",
        "test"        => "টেস্ট পরীক্ষা",
        "pre_test"    => "প্রি-টেস্ট",
        "other"       => "অন্যান্য"
    ];

    return $types[$type] ?? $type;
}

function statusName($status)
{
    $statuses = [
        "draft"     => "Draft",
        "active"    => "Active",
        "completed" => "Completed",
        "cancelled" => "Cancelled"
    ];

    return $statuses[$status] ?? $status;
}

/* ----------------------------------------------------------
   CSRF
---------------------------------------------------------- */

if (empty($_SESSION["exam_csrf"])) {
    $_SESSION["exam_csrf"] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION["exam_csrf"];

/* ----------------------------------------------------------
   School Settings
---------------------------------------------------------- */

$schoolName = "Ranigonj High School";
$schoolLogo = "";

try {

    $settingsStmt = $pdo->query("
        SELECT setting_key, setting_value
        FROM school_settings
        WHERE setting_key IN ('school_name', 'school_logo')
    ");

    $settings = $settingsStmt->fetchAll(PDO::FETCH_KEY_PAIR);

    if (!empty($settings["school_name"])) {
        $schoolName = $settings["school_name"];
    }

    if (!empty($settings["school_logo"])) {
        $schoolLogo = "../uploads/settings/" . $settings["school_logo"];
    }

} catch (Throwable $e) {
    // Settings are optional
}

/* ----------------------------------------------------------
   Messages
---------------------------------------------------------- */

$error = "";
$success = "";

/* ----------------------------------------------------------
   POST ACTIONS
---------------------------------------------------------- */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $postedToken = $_POST["csrf_token"] ?? "";

    if (!hash_equals($csrf, $postedToken)) {

        $error = "Invalid security token. Please try again.";

    } else {

        $action = $_POST["action"] ?? "";

        /* ==================================================
           ADD EXAM
        ================================================== */

        if ($action === "add_exam") {

            $academic_year_id = (int)($_POST["academic_year_id"] ?? 0);
            $class_id = (int)($_POST["class_id"] ?? 0);

            $name = trim($_POST["name"] ?? "");
            $exam_type = $_POST["exam_type"] ?? "";

            $start_date = trim($_POST["start_date"] ?? "");
            $end_date = trim($_POST["end_date"] ?? "");

            $status = $_POST["status"] ?? "draft";

            $validTypes = [
                "class_test",
                "half_yearly",
                "annual",
                "test",
                "pre_test",
                "other"
            ];

            $validStatuses = [
                "draft",
                "active",
                "completed",
                "cancelled"
            ];

            if ($academic_year_id <= 0) {

                $error = "Please select an academic year.";

            } elseif ($class_id <= 0) {

                $error = "Please select a class.";

            } elseif ($name === "") {

                $error = "Exam name is required.";

            } elseif (!in_array($exam_type, $validTypes, true)) {

                $error = "Invalid exam type.";

            } elseif (!in_array($status, $validStatuses, true)) {

                $error = "Invalid exam status.";

            } elseif ($start_date === "") {

                $error = "Start date is required.";

            } elseif ($end_date === "") {

                $error = "End date is required.";

            } elseif ($end_date < $start_date) {

                $error = "End date cannot be before start date.";

            } else {

                try {

                    /* ------------------------------------------
                       Validate academic year
                    ------------------------------------------ */

                    $yearStmt = $pdo->prepare("
                        SELECT id
                        FROM academic_years
                        WHERE id = ?
                        LIMIT 1
                    ");

                    $yearStmt->execute([
                        $academic_year_id
                    ]);

                    if (!$yearStmt->fetch()) {

                        throw new Exception(
                            "Selected academic year does not exist."
                        );
                    }

                    /* ------------------------------------------
                       Validate class
                    ------------------------------------------ */

                    $classStmt = $pdo->prepare("
                        SELECT id
                        FROM classes
                        WHERE id = ?
                          AND status = 'active'
                        LIMIT 1
                    ");

                    $classStmt->execute([
                        $class_id
                    ]);

                    if (!$classStmt->fetch()) {

                        throw new Exception(
                            "Selected class does not exist."
                        );
                    }

                    /* ------------------------------------------
                       Prevent duplicate exam
                    ------------------------------------------ */

                    $duplicateStmt = $pdo->prepare("
                        SELECT id
                        FROM exams
                        WHERE academic_year_id = ?
                          AND class_id = ?
                          AND name = ?
                          AND status <> 'cancelled'
                        LIMIT 1
                    ");

                    $duplicateStmt->execute([
                        $academic_year_id,
                        $class_id,
                        $name
                    ]);

                    if ($duplicateStmt->fetch()) {

                        throw new Exception(
                            "An exam with this name already exists for this class and academic year."
                        );
                    }

                    /* ------------------------------------------
                       Transaction
                    ------------------------------------------ */

                    $pdo->beginTransaction();

                    $insertExam = $pdo->prepare("
                        INSERT INTO exams
                        (
                            academic_year_id,
                            class_id,
                            name,
                            exam_type,
                            start_date,
                            end_date,
                            result_published,
                            status,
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
                            0,
                            ?,
                            NOW(),
                            NOW()
                        )
                    ");

                    $insertExam->execute([
                        $academic_year_id,
                        $class_id,
                        $name,
                        $exam_type,
                        $start_date,
                        $end_date,
                        $status
                    ]);

                    $newExamId = (int)$pdo->lastInsertId();

                    /* ------------------------------------------
                       Automatically add active subjects
                       of selected class
                    ------------------------------------------ */

                    $subjectStmt = $pdo->prepare("
                        SELECT
                            id,
                            full_marks,
                            pass_marks,
                            has_cq,
                            has_mcq,
                            has_practical
                        FROM subjects
                        WHERE class_id = ?
                          AND status = 'active'
                        ORDER BY name ASC, id ASC
                    ");

                    $subjectStmt->execute([
                        $class_id
                    ]);

                    $subjects = $subjectStmt->fetchAll(
                        PDO::FETCH_ASSOC
                    );

                    $insertSubject = $pdo->prepare("
                        INSERT INTO exam_subjects
                        (
                            exam_id,
                            subject_id,
                            full_marks,
                            pass_marks,
                            cq_marks,
                            mcq_marks,
                            practical_marks,
                            status,
                            created_at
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
                            'active',
                            NOW()
                        )
                    ");

                    foreach ($subjects as $subject) {

                        $cq = !empty($subject["has_cq"])
                            ? (float)$subject["full_marks"]
                            : 0;

                        $mcq = !empty($subject["has_mcq"])
                            ? 0
                            : 0;

                        $practical = !empty($subject["has_practical"])
                            ? 0
                            : 0;

                        /*
                         * Full marks and pass marks come
                         * directly from subject setup.
                         *
                         * Component marks can later be
                         * customized from exam_subjects.php.
                         */

                        $insertSubject->execute([
                            $newExamId,
                            $subject["id"],
                            $subject["full_marks"],
                            $subject["pass_marks"],
                            $cq,
                            $mcq,
                            $practical
                        ]);
                    }

                    $pdo->commit();

                    $success =
                        "Exam created successfully. "
                        . count($subjects)
                        . " active subject(s) were added automatically.";

                } catch (Throwable $e) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    $error = $e->getMessage();
                }
            }
        }

        /* ==================================================
           EDIT EXAM
        ================================================== */

        elseif ($action === "edit_exam") {

            $exam_id = (int)($_POST["exam_id"] ?? 0);

            $name = trim($_POST["name"] ?? "");
            $exam_type = $_POST["exam_type"] ?? "";

            $start_date = trim($_POST["start_date"] ?? "");
            $end_date = trim($_POST["end_date"] ?? "");

            $status = $_POST["status"] ?? "draft";

            $result_published =
                isset($_POST["result_published"])
                    ? 1
                    : 0;

            $validTypes = [
                "class_test",
                "half_yearly",
                "annual",
                "test",
                "pre_test",
                "other"
            ];

            $validStatuses = [
                "draft",
                "active",
                "completed",
                "cancelled"
            ];

            if ($exam_id <= 0) {

                $error = "Invalid exam.";

            } elseif ($name === "") {

                $error = "Exam name is required.";

            } elseif (!in_array($exam_type, $validTypes, true)) {

                $error = "Invalid exam type.";

            } elseif (!in_array($status, $validStatuses, true)) {

                $error = "Invalid exam status.";

            } elseif ($start_date === "" || $end_date === "") {

                $error = "Both dates are required.";

            } elseif ($end_date < $start_date) {

                $error = "End date cannot be before start date.";

            } else {

                try {

                    /* ------------------------------------------
                       Check exam
                    ------------------------------------------ */

                    $checkStmt = $pdo->prepare("
                        SELECT id
                        FROM exams
                        WHERE id = ?
                        LIMIT 1
                    ");

                    $checkStmt->execute([
                        $exam_id
                    ]);

                    if (!$checkStmt->fetch()) {

                        throw new Exception(
                            "Exam not found."
                        );
                    }

                    /* ------------------------------------------
                       Duplicate name check
                    ------------------------------------------ */

                    $duplicateStmt = $pdo->prepare("
                        SELECT id
                        FROM exams
                        WHERE academic_year_id = (
                            SELECT academic_year_id
                            FROM exams
                            WHERE id = ?
                        )

                        AND class_id = (
                            SELECT class_id
                            FROM exams
                            WHERE id = ?
                        )

                        AND name = ?

                        AND id <> ?

                        AND status <> 'cancelled'

                        LIMIT 1
                    ");

                    $duplicateStmt->execute([
                        $exam_id,
                        $exam_id,
                        $name,
                        $exam_id
                    ]);

                    if ($duplicateStmt->fetch()) {

                        throw new Exception(
                            "Another exam with this name already exists for this class and academic year."
                        );
                    }

                    /* ------------------------------------------
                       Update
                    ------------------------------------------ */

                    $updateStmt = $pdo->prepare("
                        UPDATE exams

                        SET
                            name = ?,
                            exam_type = ?,
                            start_date = ?,
                            end_date = ?,
                            status = ?,
                            result_published = ?,
                            updated_at = NOW()

                        WHERE id = ?
                        LIMIT 1
                    ");

                    $updateStmt->execute([
                        $name,
                        $exam_type,
                        $start_date,
                        $end_date,
                        $status,
                        $result_published,
                        $exam_id
                    ]);

                    $success =
                        "Exam updated successfully.";

                } catch (Throwable $e) {

                    $error = $e->getMessage();
                }
            }
        }

        /* ==================================================
           DELETE / CANCEL EXAM
        ================================================== */

        elseif ($action === "delete_exam") {

            $exam_id = (int)($_POST["exam_id"] ?? 0);

            if ($exam_id <= 0) {

                $error = "Invalid exam.";

            } else {

                try {

                    /*
                     * We use soft delete instead of DELETE.
                     * This protects marks/results from
                     * accidental database deletion.
                     */

                    $stmt = $pdo->prepare("
                        UPDATE exams

                        SET
                            status = 'cancelled',
                            result_published = 0,
                            updated_at = NOW()

                        WHERE id = ?

                        LIMIT 1
                    ");

                    $stmt->execute([
                        $exam_id
                    ]);

                    $success =
                        "Exam cancelled successfully.";

                } catch (Throwable $e) {

                    $error = $e->getMessage();
                }
            }
        }

        /* ==================================================
           TOGGLE RESULT PUBLISH
        ================================================== */

        elseif ($action === "toggle_publish") {

            $exam_id = (int)($_POST["exam_id"] ?? 0);

            if ($exam_id <= 0) {

                $error = "Invalid exam.";

            } else {

                try {

                    $stmt = $pdo->prepare("
                        SELECT
                            id,
                            status,
                            result_published
                        FROM exams
                        WHERE id = ?
                        LIMIT 1
                    ");

                    $stmt->execute([
                        $exam_id
                    ]);

                    $exam = $stmt->fetch(PDO::FETCH_ASSOC);

                    if (!$exam) {

                        throw new Exception(
                            "Exam not found."
                        );
                    }

                    if ($exam["status"] === "cancelled") {

                        throw new Exception(
                            "Cancelled exam cannot publish results."
                        );
                    }

                    $newValue =
                        !empty($exam["result_published"])
                            ? 0
                            : 1;

                    $update = $pdo->prepare("
                        UPDATE exams

                        SET
                            result_published = ?,
                            updated_at = NOW()

                        WHERE id = ?

                        LIMIT 1
                    ");

                    $update->execute([
                        $newValue,
                        $exam_id
                    ]);

                    $success = $newValue
                        ? "Result published successfully."
                        : "Result unpublished successfully.";

                } catch (Throwable $e) {

                    $error = $e->getMessage();
                }
            }
        }
    }
}

/* ----------------------------------------------------------
   Academic Years
---------------------------------------------------------- */

$yearsStmt = $pdo->query("
    SELECT
        id,
        year,
        name,
        status
    FROM academic_years
    ORDER BY year DESC, id DESC
");

$academicYears = $yearsStmt->fetchAll(PDO::FETCH_ASSOC);

/* ----------------------------------------------------------
   Classes
---------------------------------------------------------- */

$classesStmt = $pdo->query("
    SELECT
        id,
        name,
        sort_order,
        status
    FROM classes
    WHERE status = 'active'
    ORDER BY sort_order ASC, name ASC
");

$classes = $classesStmt->fetchAll(PDO::FETCH_ASSOC);

/* ----------------------------------------------------------
   Filters
---------------------------------------------------------- */

$search = trim($_GET["search"] ?? "");

$filterYear =
    isset($_GET["academic_year_id"])
        ? (int)$_GET["academic_year_id"]
        : 0;

$filterClass =
    isset($_GET["class_id"])
        ? (int)$_GET["class_id"]
        : 0;

$filterStatus =
    $_GET["status"] ?? "";

/* ----------------------------------------------------------
   Exam List
---------------------------------------------------------- */

$sql = "
    SELECT

        e.id,
        e.academic_year_id,
        e.class_id,

        e.name,
        e.exam_type,

        e.start_date,
        e.end_date,

        e.result_published,
        e.status,

        e.created_at,
        e.updated_at,

        ay.year AS academic_year,
        ay.name AS academic_year_name,

        c.name AS class_name,
        c.sort_order AS class_sort_order,

        (
            SELECT COUNT(*)
            FROM exam_subjects es
            WHERE es.exam_id = e.id
              AND es.status = 'active'
        ) AS subject_count,

        (
            SELECT COUNT(*)
            FROM marks m
            WHERE m.exam_id = e.id
        ) AS marks_count,

        (
            SELECT COUNT(*)
            FROM results r
            WHERE r.exam_id = e.id
        ) AS result_count

    FROM exams e

    INNER JOIN academic_years ay
        ON ay.id = e.academic_year_id

    INNER JOIN classes c
        ON c.id = e.class_id

    WHERE 1 = 1
";

$params = [];

/* ----------------------------------------------------------
   Search
---------------------------------------------------------- */

if ($search !== "") {

    $sql .= "
        AND (
            e.name LIKE ?
            OR ay.year LIKE ?
            OR ay.name LIKE ?
            OR c.name LIKE ?
        )
    ";

    $like = "%" . $search . "%";

    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

/* ----------------------------------------------------------
   Year Filter
---------------------------------------------------------- */

if ($filterYear > 0) {

    $sql .= "
        AND e.academic_year_id = ?
    ";

    $params[] = $filterYear;
}

/* ----------------------------------------------------------
   Class Filter
---------------------------------------------------------- */

if ($filterClass > 0) {

    $sql .= "
        AND e.class_id = ?
    ";

    $params[] = $filterClass;
}

/* ----------------------------------------------------------
   Status Filter
---------------------------------------------------------- */

if ($filterStatus !== "") {

    $validFilterStatuses = [
        "draft",
        "active",
        "completed",
        "cancelled"
    ];

    if (in_array($filterStatus, $validFilterStatuses, true)) {

        $sql .= "
            AND e.status = ?
        ";

        $params[] = $filterStatus;
    }
}

$sql .= "
    ORDER BY
        c.sort_order ASC,
        e.start_date DESC,
        e.id DESC
";

$examListStmt = $pdo->prepare($sql);
$examListStmt->execute($params);

$examList = $examListStmt->fetchAll(PDO::FETCH_ASSOC);

/* ----------------------------------------------------------
   Statistics
---------------------------------------------------------- */

$totalExams = count($examList);

$activeExams = 0;
$completedExams = 0;
$draftExams = 0;
$publishedExams = 0;

foreach ($examList as $exam) {

    if ($exam["status"] === "active") {
        $activeExams++;
    }

    if ($exam["status"] === "completed") {
        $completedExams++;
    }

    if ($exam["status"] === "draft") {
        $draftExams++;
    }

    if (!empty($exam["result_published"])) {
        $publishedExams++;
    }
}

/* ----------------------------------------------------------
   Edit Exam
---------------------------------------------------------- */

$editExam = null;

$editId =
    isset($_GET["edit"])
        ? (int)$_GET["edit"]
        : 0;

if ($editId > 0) {

    $editStmt = $pdo->prepare("
        SELECT
            e.*,
            ay.year AS academic_year,
            ay.name AS academic_year_name,
            c.name AS class_name

        FROM exams e

        INNER JOIN academic_years ay
            ON ay.id = e.academic_year_id

        INNER JOIN classes c
            ON c.id = e.class_id

        WHERE e.id = ?

        LIMIT 1
    ");

    $editStmt->execute([
        $editId
    ]);

    $editExam = $editStmt->fetch(PDO::FETCH_ASSOC);

    if (!$editExam) {
        $error = "Exam not found.";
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
    Exam Management | <?php echo e($schoolName); ?>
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
            #f8fafc,
            #eef2ff,
            #f8fafc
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
        rgba(15, 23, 42, .97);

    color: white;

    padding: 14px 28px;

    display: flex;

    align-items: center;

    justify-content: space-between;

    box-shadow:
        0 8px 30px rgba(15,23,42,.15);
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

    border-radius: 13px;

    background: white;

    padding: 3px;
}

.logo-fallback {
    width: 46px;
    height: 46px;

    display: flex;

    align-items: center;
    justify-content: center;

    border-radius: 13px;

    font-size: 22px;

    font-weight: 900;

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

    font-size: 11px;

    color: #94a3b8;
}

.top-actions {
    display: flex;

    gap: 8px;

    align-items: center;
}

.top-btn {
    color: white;

    padding: 9px 13px;

    border-radius: 10px;

    background:
        rgba(255,255,255,.08);

    font-size: 12px;

    font-weight: 700;
}

.top-btn:hover {
    background:
        rgba(255,255,255,.15);
}

.page {
    max-width: 1500px;

    margin: auto;

    padding: 28px;
}

.back {
    display: inline-flex;

    color: #475569;

    font-weight: 700;

    font-size: 13px;

    margin-bottom: 17px;
}

.hero {
    position: relative;

    overflow: hidden;

    padding: 29px;

    border-radius: 25px;

    color: white;

    margin-bottom: 22px;

    background:
        radial-gradient(
            circle at 85% 15%,
            rgba(255,255,255,.16),
            transparent 30%
        ),

        linear-gradient(
            135deg,
            #312e81,
            #2563eb,
            #0f766e
        );

    box-shadow:
        0 20px 50px rgba(37,99,235,.18);
}

.hero-content {
    position: relative;

    z-index: 2;

    display: flex;

    justify-content: space-between;

    align-items: center;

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

.hero-badge {
    padding: 12px 16px;

    border-radius: 14px;

    background:
        rgba(255,255,255,.12);

    border:
        1px solid rgba(255,255,255,.16);

    font-size: 12px;

    font-weight: 800;
}

/* ----------------------------------------------------------
   Alert
---------------------------------------------------------- */

.alert {
    padding: 14px 17px;

    border-radius: 14px;

    margin-bottom: 18px;

    font-size: 13px;

    font-weight: 700;
}

.alert.error {
    background: #fef2f2;

    color: #b91c1c;

    border:
        1px solid #fecaca;
}

.alert.success {
    background: #ecfdf5;

    color: #047857;

    border:
        1px solid #a7f3d0;
}

/* ----------------------------------------------------------
   Stats
---------------------------------------------------------- */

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

    padding: 18px;

    box-shadow:
        0 8px 30px rgba(15,23,42,.05);
}

.stat-icon {
    font-size: 23px;

    margin-bottom: 9px;
}

.stat small {
    color: #64748b;

    display: block;

    font-size: 11px;

    margin-bottom: 4px;
}

.stat strong {
    font-size: 25px;

    color: #0f172a;
}

/* ----------------------------------------------------------
   Main Grid
---------------------------------------------------------- */

.main-grid {
    display: grid;

    grid-template-columns:
        370px
        minmax(0, 1fr);

    gap: 20px;

    align-items: start;
}

/* ----------------------------------------------------------
   Card
---------------------------------------------------------- */

.card {
    background: white;

    border:
        1px solid #e5e7eb;

    border-radius: 21px;

    box-shadow:
        0 10px 35px rgba(15,23,42,.05);

    overflow: hidden;
}

.card-head {
    padding: 19px 20px;

    border-bottom:
        1px solid #e5e7eb;
}

.card-head h3 {
    margin: 0;

    font-size: 17px;
}

.card-head p {
    margin: 5px 0 0;

    color: #64748b;

    font-size: 11px;
}

.card-body {
    padding: 20px;
}

/* ----------------------------------------------------------
   Form
---------------------------------------------------------- */

.field {
    margin-bottom: 14px;
}

.field label {
    display: block;

    margin-bottom: 7px;

    color: #475569;

    font-size: 11px;

    font-weight: 800;
}

.field input,
.field select {
    width: 100%;

    height: 43px;

    border:
        1px solid #dbe1ea;

    border-radius: 11px;

    background: white;

    padding: 0 11px;

    outline: none;

    color: #0f172a;

    font-size: 13px;
}

.field textarea {
    width: 100%;

    border:
        1px solid #dbe1ea;

    border-radius: 11px;

    padding: 11px;

    outline: none;
}

.field input:focus,
.field select:focus,
.field textarea:focus {
    border-color: #6366f1;

    box-shadow:
        0 0 0 3px rgba(99,102,241,.10);
}

.two-fields {
    display: grid;

    grid-template-columns: 1fr 1fr;

    gap: 10px;
}

.check-row {
    display: flex;

    align-items: center;

    gap: 8px;

    padding: 10px 0;
}

.check-row input {
    width: 17px;
    height: 17px;
}

.check-row label {
    margin: 0;

    font-size: 12px;

    font-weight: 700;

    color: #475569;
}

.btn {
    border: 0;

    cursor: pointer;

    border-radius: 11px;

    min-height: 43px;

    padding: 0 16px;

    display: inline-flex;

    align-items: center;

    justify-content: center;

    gap: 7px;

    font-weight: 800;

    font-size: 12px;
}

.btn-primary {
    width: 100%;

    color: white;

    background:
        linear-gradient(
            135deg,
            #4f46e5,
            #2563eb
        );

    box-shadow:
        0 8px 20px rgba(79,70,229,.20);
}

.btn-primary:hover {
    transform: translateY(-1px);
}

.btn-secondary {
    background: #f1f5f9;

    color: #334155;
}

.btn-edit {
    background: #eef2ff;

    color: #4338ca;
}

.btn-subject {
    background: #ecfeff;

    color: #0e7490;
}

.btn-publish {
    background: #ecfdf5;

    color: #047857;
}

.btn-unpublish {
    background: #fff7ed;

    color: #c2410c;
}

.btn-danger {
    background: #fef2f2;

    color: #b91c1c;
}

/* ----------------------------------------------------------
   Filter
---------------------------------------------------------- */

.filter-box {
    padding: 17px;

    background: #f8fafc;

    border-bottom:
        1px solid #e5e7eb;
}

.filter-grid {
    display: grid;

    grid-template-columns:
        1.5fr
        1fr
        1fr
        1fr
        auto;

    gap: 10px;

    align-items: end;
}

.filter-grid .field {
    margin: 0;
}

.filter-button {
    height: 43px;
}

/* ----------------------------------------------------------
   Table
---------------------------------------------------------- */

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;

    min-width: 1150px;

    border-collapse: collapse;
}

th {
    padding: 13px 11px;

    background: #f8fafc;

    border-bottom:
        1px solid #e5e7eb;

    text-align: left;

    color: #475569;

    font-size: 10px;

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

.exam-name {
    font-weight: 850;

    color: #0f172a;
}

.meta {
    margin-top: 4px;

    color: #94a3b8;

    font-size: 10px;
}

.type-badge {
    display: inline-flex;

    padding: 5px 8px;

    border-radius: 8px;

    background: #eef2ff;

    color: #4338ca;

    font-size: 10px;

    font-weight: 800;
}

.status {
    display: inline-flex;

    padding: 5px 8px;

    border-radius: 8px;

    font-size: 10px;

    font-weight: 800;
}

.status-draft {
    background: #f1f5f9;

    color: #475569;
}

.status-active {
    background: #ecfdf5;

    color: #047857;
}

.status-completed {
    background: #eff6ff;

    color: #1d4ed8;
}

.status-cancelled {
    background: #fef2f2;

    color: #b91c1c;
}

.published {
    color: #047857;

    font-weight: 800;

    font-size: 10px;
}

.unpublished {
    color: #94a3b8;

    font-size: 10px;
}

.actions {
    display: flex;

    flex-wrap: wrap;

    gap: 6px;
}

.action-btn {
    display: inline-flex;

    align-items: center;

    justify-content: center;

    padding: 7px 9px;

    border-radius: 8px;

    font-size: 10px;

    font-weight: 800;

    border: 0;

    cursor: pointer;
}

/* ----------------------------------------------------------
   Empty
---------------------------------------------------------- */

.empty {
    padding: 60px 20px;

    text-align: center;

    color: #64748b;
}

.empty-icon {
    font-size: 45px;

    margin-bottom: 10px;
}

.empty h3 {
    margin: 0 0 6px;

    color: #0f172a;
}

/* ----------------------------------------------------------
   Edit Mode
---------------------------------------------------------- */

.edit-info {
    padding: 12px;

    border-radius: 12px;

    background: #f8fafc;

    margin-bottom: 15px;

    font-size: 11px;

    color: #475569;
}

.edit-info strong {
    color: #0f172a;
}

/* ----------------------------------------------------------
   Responsive
---------------------------------------------------------- */

@media (max-width: 1150px) {

    .main-grid {
        grid-template-columns: 1fr;
    }

    .filter-grid {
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

}

@media (max-width: 600px) {

    .topbar {
        padding: 13px 15px;
    }

    .top-actions {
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
        grid-template-columns:
            1fr 1fr;
    }

    .filter-grid {
        grid-template-columns: 1fr;
    }

    .two-fields {
        grid-template-columns: 1fr;
    }

}

</style>

</head>

<body>

<!-- ======================================================
     TOPBAR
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
                Exam Management System
            </p>

        </div>

    </div>


    <div class="top-actions">

        <a
            href="dashboard.php"
            class="top-btn"
        >
            🏠 Dashboard
        </a>

        <a
            href="exam_subjects.php"
            class="top-btn"
        >
            📚 Subjects
        </a>

    </div>

</header>


<main class="page">

    <a
        href="dashboard.php"
        class="back"
    >
        ← Back to Dashboard
    </a>


    <!-- ==================================================
         HERO
    ================================================== -->

    <section class="hero">

        <div class="hero-content">

            <div>

                <h2>
                    📝 Exam Management
                </h2>

                <p>
                    Create exams, automatically load class subjects,
                    manage marks and publish results.
                </p>

            </div>

            <div class="hero-badge">

                <?php echo e(ucwords(str_replace("_", " ", $role))); ?>

            </div>

        </div>

    </section>


    <!-- ==================================================
         ALERTS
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
                📝
            </div>

            <small>
                Total Exams
            </small>

            <strong>
                <?php echo number_format($totalExams); ?>
            </strong>

        </div>


        <div class="stat">

            <div class="stat-icon">
                🟢
            </div>

            <small>
                Active Exams
            </small>

            <strong>
                <?php echo number_format($activeExams); ?>
            </strong>

        </div>


        <div class="stat">

            <div class="stat-icon">
                🏆
            </div>

            <small>
                Completed
            </small>

            <strong>
                <?php echo number_format($completedExams); ?>
            </strong>

        </div>


        <div class="stat">

            <div class="stat-icon">
                📢
            </div>

            <small>
                Published Results
            </small>

            <strong>
                <?php echo number_format($publishedExams); ?>
            </strong>

        </div>

    </section>


    <!-- ==================================================
         MAIN
    ================================================== -->

    <section class="main-grid">


        <!-- ==================================================
             LEFT: ADD / EDIT
        ================================================== -->

        <div class="card">

            <div class="card-head">

                <?php if ($editExam): ?>

                    <h3>
                        ✏️ Edit Exam
                    </h3>

                    <p>
                        Update exam information.
                    </p>

                <?php else: ?>

                    <h3>
                        ➕ Create New Exam
                    </h3>

                    <p>
                        Subjects will be added automatically.
                    </p>

                <?php endif; ?>

            </div>


            <div class="card-body">


                <?php if ($editExam): ?>

                    <!-- ================================
                         EDIT FORM
                    ================================= -->

                    <form
                        method="POST"
                        autocomplete="off"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?php echo e($csrf); ?>"
                        >

                        <input
                            type="hidden"
                            name="action"
                            value="edit_exam"
                        >

                        <input
                            type="hidden"
                            name="exam_id"
                            value="<?php echo (int)$editExam["id"]; ?>"
                        >


                        <div class="edit-info">

                            <strong>
                                <?php echo e($editExam["class_name"]); ?>
                            </strong>

                            <br>

                            Academic Year:
                            <?php
                            echo e(
                                $editExam["academic_year"]
                            );
                            ?>

                            <br>

                            These are fixed after exam creation
                            to protect marks/results.

                        </div>


                        <div class="field">

                            <label>
                                Exam Name
                            </label>

                            <input
                                type="text"
                                name="name"
                                value="<?php echo e($editExam["name"]); ?>"
                                required
                            >

                        </div>


                        <div class="field">

                            <label>
                                Exam Type
                            </label>

                            <select
                                name="exam_type"
                                required
                            >

                                <?php
                                $types = [
                                    "class_test" =>
                                        "ক্লাস টেস্ট",

                                    "half_yearly" =>
                                        "অর্ধ-বার্ষিক পরীক্ষা",

                                    "annual" =>
                                        "বার্ষিক পরীক্ষা",

                                    "test" =>
                                        "টেস্ট পরীক্ষা",

                                    "pre_test" =>
                                        "প্রি-টেস্ট",

                                    "other" =>
                                        "অন্যান্য"
                                ];
                                ?>

                                <?php foreach ($types as $key => $label): ?>

                                    <option
                                        value="<?php echo e($key); ?>"
                                        <?php
                                        echo
                                        $editExam["exam_type"] === $key
                                            ? "selected"
                                            : "";
                                        ?>
                                    >

                                        <?php
                                        echo e($label);
                                        ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <div class="two-fields">

                            <div class="field">

                                <label>
                                    Start Date
                                </label>

                                <input
                                    type="date"
                                    name="start_date"
                                    value="<?php echo e($editExam["start_date"]); ?>"
                                    required
                                >

                            </div>


                            <div class="field">

                                <label>
                                    End Date
                                </label>

                                <input
                                    type="date"
                                    name="end_date"
                                    value="<?php echo e($editExam["end_date"]); ?>"
                                    required
                                >

                            </div>

                        </div>


                        <div class="field">

                            <label>
                                Status
                            </label>

                            <select
                                name="status"
                                required
                            >

                                <?php
                                $statuses = [
                                    "draft" =>
                                        "Draft",

                                    "active" =>
                                        "Active",

                                    "completed" =>
                                        "Completed",

                                    "cancelled" =>
                                        "Cancelled"
                                ];
                                ?>

                                <?php foreach ($statuses as $key => $label): ?>

                                    <option
                                        value="<?php echo e($key); ?>"
                                        <?php
                                        echo
                                        $editExam["status"] === $key
                                            ? "selected"
                                            : "";
                                        ?>
                                    >

                                        <?php
                                        echo e($label);
                                        ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <div class="check-row">

                            <input
                                type="checkbox"
                                name="result_published"
                                id="result_published"
                                <?php
                                echo
                                !empty(
                                    $editExam["result_published"]
                                )
                                    ? "checked"
                                    : "";
                                ?>
                            >

                            <label
                                for="result_published"
                            >
                                Publish result for this exam
                            </label>

                        </div>


                        <div
                            style="
                                display:grid;
                                grid-template-columns:1fr 1fr;
                                gap:8px;
                            "
                        >

                            <button
                                type="submit"
                                class="btn btn-primary"
                            >
                                💾 Update Exam
                            </button>

                            <a
                                href="exam.php"
                                class="btn btn-secondary"
                            >
                                ✕ Cancel
                            </a>

                        </div>

                    </form>


                <?php else: ?>

                    <!-- ================================
                         ADD FORM
                    ================================= -->

                    <form
                        method="POST"
                        autocomplete="off"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?php echo e($csrf); ?>"
                        >

                        <input
                            type="hidden"
                            name="action"
                            value="add_exam"
                        >


                        <div class="field">

                            <label>
                                📅 Academic Year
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
                                        value="<?php echo (int)$year["id"]; ?>"
                                        <?php
                                        echo
                                        $year["status"] === "active"
                                            ? "selected"
                                            : "";
                                        ?>
                                    >

                                        <?php
                                        echo e($year["year"]);
                                        ?>

                                        <?php
                                        if (!empty($year["name"])):
                                        ?>

                                            —
                                            <?php
                                            echo e(
                                                $year["name"]
                                            );
                                            ?>

                                        <?php endif; ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <div class="field">

                            <label>
                                🏫 Class
                            </label>

                            <select
                                name="class_id"
                                required
                            >

                                <option value="">
                                    Select Class
                                </option>

                                <?php foreach ($classes as $class): ?>

                                    <option
                                        value="<?php echo (int)$class["id"]; ?>"
                                    >

                                        <?php
                                        echo e($class["name"]);
                                        ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <div class="field">

                            <label>
                                📝 Exam Name
                            </label>

                            <input
                                type="text"
                                name="name"
                                placeholder="Example: Annual Examination 2026"
                                required
                            >

                        </div>


                        <div class="field">

                            <label>
                                📚 Exam Type
                            </label>

                            <select
                                name="exam_type"
                                required
                            >

                                <option value="">
                                    Select Exam Type
                                </option>

                                <option value="class_test">
                                    ক্লাস টেস্ট
                                </option>

                                <option value="half_yearly">
                                    অর্ধ-বার্ষিক পরীক্ষা
                                </option>

                                <option value="annual">
                                    বার্ষিক পরীক্ষা
                                </option>

                                <option value="test">
                                    টেস্ট পরীক্ষা
                                </option>

                                <option value="pre_test">
                                    প্রি-টেস্ট
                                </option>

                                <option value="other">
                                    অন্যান্য
                                </option>

                            </select>

                        </div>


                        <div class="two-fields">

                            <div class="field">

                                <label>
                                    Start Date
                                </label>

                                <input
                                    type="date"
                                    name="start_date"
                                    required
                                >

                            </div>


                            <div class="field">

                                <label>
                                    End Date
                                </label>

                                <input
                                    type="date"
                                    name="end_date"
                                    required
                                >

                            </div>

                        </div>


                        <div class="field">

                            <label>
                                Status
                            </label>

                            <select
                                name="status"
                            >

                                <option value="draft">
                                    Draft
                                </option>

                                <option
                                    value="active"
                                    selected
                                >
                                    Active
                                </option>

                                <option value="completed">
                                    Completed
                                </option>

                            </select>

                        </div>


                        <button
                            type="submit"
                            class="btn btn-primary"
                        >

                            ➕ Create Exam

                        </button>


                        <div
                            style="
                                margin-top:12px;
                                padding:11px;
                                border-radius:11px;
                                background:#f8fafc;
                                color:#64748b;
                                font-size:10px;
                                line-height:1.6;
                            "
                        >

                            💡
                            Exam তৈরি করার পর selected class-এর
                            active subjects automatically
                            <strong>Exam Subjects</strong>-এ যুক্ত হবে।

                        </div>

                    </form>

                <?php endif; ?>

            </div>

        </div>


        <!-- ==================================================
             RIGHT: EXAM LIST
        ================================================== -->

        <div class="card">

            <div class="card-head">

                <h3>
                    📋 All Exams
                </h3>

                <p>
                    Manage examinations, subjects and result publishing.
                </p>

            </div>


            <!-- FILTER -->

            <div class="filter-box">

                <form
                    method="GET"
                >

                    <div class="filter-grid">

                        <div class="field">

                            <label>
                                Search
                            </label>

                            <input
                                type="text"
                                name="search"
                                value="<?php echo e($search); ?>"
                                placeholder="Exam / Class / Year"
                            >

                        </div>


                        <div class="field">

                            <label>
                                Academic Year
                            </label>

                            <select
                                name="academic_year_id"
                            >

                                <option value="">
                                    All Years
                                </option>

                                <?php foreach ($academicYears as $year): ?>

                                    <option
                                        value="<?php echo (int)$year["id"]; ?>"
                                        <?php
                                        echo
                                        $filterYear ==
                                        $year["id"]
                                            ? "selected"
                                            : "";
                                        ?>
                                    >

                                        <?php
                                        echo e(
                                            $year["year"]
                                        );
                                        ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <div class="field">

                            <label>
                                Class
                            </label>

                            <select
                                name="class_id"
                            >

                                <option value="">
                                    All Classes
                                </option>

                                <?php foreach ($classes as $class): ?>

                                    <option
                                        value="<?php echo (int)$class["id"]; ?>"
                                        <?php
                                        echo
                                        $filterClass ==
                                        $class["id"]
                                            ? "selected"
                                            : "";
                                        ?>
                                    >

                                        <?php
                                        echo e(
                                            $class["name"]
                                        );
                                        ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <div class="field">

                            <label>
                                Status
                            </label>

                            <select
                                name="status"
                            >

                                <option value="">
                                    All Status
                                </option>

                                <option
                                    value="draft"
                                    <?php
                                    echo
                                    $filterStatus === "draft"
                                        ? "selected"
                                        : "";
                                    ?>
                                >
                                    Draft
                                </option>

                                <option
                                    value="active"
                                    <?php
                                    echo
                                    $filterStatus === "active"
                                        ? "selected"
                                        : "";
                                    ?>
                                >
                                    Active
                                </option>

                                <option
                                    value="completed"
                                    <?php
                                    echo
                                    $filterStatus === "completed"
                                        ? "selected"
                                        : "";
                                    ?>
                                >
                                    Completed
                                </option>

                                <option
                                    value="cancelled"
                                    <?php
                                    echo
                                    $filterStatus === "cancelled"
                                        ? "selected"
                                        : "";
                                    ?>
                                >
                                    Cancelled
                                </option>

                            </select>

                        </div>


                        <div>

                            <button
                                type="submit"
                                class="btn btn-primary filter-button"
                            >
                                🔎 Filter
                            </button>

                        </div>

                    </div>

                </form>

            </div>


            <!-- TABLE -->

            <?php if ($examList): ?>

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
                                Academic Year
                            </th>

                            <th>
                                Type
                            </th>

                            <th>
                                Date
                            </th>

                            <th>
                                Subjects
                            </th>

                            <th>
                                Marks
                            </th>

                            <th>
                                Status
                            </th>

                            <th>
                                Result
                            </th>

                            <th>
                                Actions
                            </th>

                        </tr>

                        </thead>


                        <tbody>

                        <?php foreach ($examList as $exam): ?>

                            <tr>

                                <!-- EXAM -->

                                <td>

                                    <div class="exam-name">

                                        <?php
                                        echo e(
                                            $exam["name"]
                                        );
                                        ?>

                                    </div>

                                    <div class="meta">

                                        ID:
                                        <?php
                                        echo (int)$exam["id"];
                                        ?>

                                    </div>

                                </td>


                                <!-- CLASS -->

                                <td>

                                    <?php
                                    echo e(
                                        $exam["class_name"]
                                    );
                                    ?>

                                </td>


                                <!-- YEAR -->

                                <td>

                                    <?php
                                    echo e(
                                        $exam["academic_year"]
                                    );
                                    ?>

                                    <?php
                                    if (
                                        !empty(
                                            $exam["academic_year_name"]
                                        )
                                    ):
                                    ?>

                                        <div class="meta">

                                            <?php
                                            echo e(
                                                $exam["academic_year_name"]
                                            );
                                            ?>

                                        </div>

                                    <?php endif; ?>

                                </td>


                                <!-- TYPE -->

                                <td>

                                    <span class="type-badge">

                                        <?php
                                        echo e(
                                            examTypeName(
                                                $exam["exam_type"]
                                            )
                                        );
                                        ?>

                                    </span>

                                </td>


                                <!-- DATE -->

                                <td>

                                    <?php
                                    echo e(
                                        date(
                                            "d M Y",
                                            strtotime(
                                                $exam["start_date"]
                                            )
                                        )
                                    );
                                    ?>

                                    <div class="meta">

                                        to

                                        <?php
                                        echo e(
                                            date(
                                                "d M Y",
                                                strtotime(
                                                    $exam["end_date"]
                                                )
                                            )
                                        );
                                        ?>

                                    </div>

                                </td>


                                <!-- SUBJECTS -->

                                <td>

                                    <strong>

                                        <?php
                                        echo number_format(
                                            $exam["subject_count"]
                                        );
                                        ?>

                                    </strong>

                                    <div class="meta">
                                        subjects
                                    </div>

                                </td>


                                <!-- MARKS -->

                                <td>

                                    <strong>

                                        <?php
                                        echo number_format(
                                            $exam["marks_count"]
                                        );
                                        ?>

                                    </strong>

                                    <div class="meta">
                                        entries
                                    </div>

                                </td>


                                <!-- STATUS -->

                                <td>

                                    <span
                                        class="
                                        status
                                        status-<?php
                                        echo e(
                                            $exam["status"]
                                        );
                                        ?>
                                        "
                                    >

                                        <?php
                                        echo e(
                                            statusName(
                                                $exam["status"]
                                            )
                                        );
                                        ?>

                                    </span>

                                </td>


                                <!-- RESULT -->

                                <td>

                                    <?php
                                    if (
                                        !empty(
                                            $exam["result_published"]
                                        )
                                    ):
                                    ?>

                                        <span class="published">
                                            ✓ Published
                                        </span>

                                        <div class="meta">

                                            Results:
                                            <?php
                                            echo number_format(
                                                $exam["result_count"]
                                            );
                                            ?>

                                        </div>

                                    <?php else: ?>

                                        <span class="unpublished">
                                            Not Published
                                        </span>

                                    <?php endif; ?>

                                </td>


                                <!-- ACTIONS -->

                                <td>

                                    <div class="actions">

                                        <!-- EDIT -->

                                        <a
                                            href="
                                            exam.php?edit=<?php
                                            echo (int)$exam["id"];
                                            ?>
                                            "
                                            class="
                                                action-btn
                                                btn-edit
                                            "
                                        >
                                            ✏️ Edit
                                        </a>


                                        <!-- SUBJECTS -->

                                        <a
                                            href="
                                            exam_subjects.php?exam_id=<?php
                                            echo (int)$exam["id"];
                                            ?>
                                            "
                                            class="
                                                action-btn
                                                btn-subject
                                            "
                                        >
                                            📚 Subjects
                                        </a>


                                        <!-- PUBLISH -->

                                        <form
                                            method="POST"
                                            style="display:inline"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?php echo e($csrf); ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="toggle_publish"
                                            >

                                            <input
                                                type="hidden"
                                                name="exam_id"
                                                value="<?php echo (int)$exam["id"]; ?>"
                                            >

                                            <?php if (
                                                !empty(
                                                    $exam["result_published"]
                                                )
                                            ): ?>

                                                <button
                                                    type="submit"
                                                    class="
                                                        action-btn
                                                        btn-unpublish
                                                    "
                                                    onclick="
                                                        return confirm(
                                                            'Unpublish this result?'
                                                        );
                                                    "
                                                >
                                                    🔒 Unpublish
                                                </button>

                                            <?php else: ?>

                                                <button
                                                    type="submit"
                                                    class="
                                                        action-btn
                                                        btn-publish
                                                    "
                                                    onclick="
                                                        return confirm(
                                                            'Publish result for this exam?'
                                                        );
                                                    "
                                                >
                                                    📢 Publish
                                                </button>

                                            <?php endif; ?>

                                        </form>


                                        <!-- CANCEL -->

                                        <?php
                                        if (
                                            $exam["status"]
                                            !==
                                            "cancelled"
                                        ):
                                        ?>

                                            <form
                                                method="POST"
                                                style="display:inline"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?php echo e($csrf); ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="action"
                                                    value="delete_exam"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="exam_id"
                                                    value="<?php echo (int)$exam["id"]; ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="
                                                        action-btn
                                                        btn-danger
                                                    "
                                                    onclick="
                                                        return confirm(
                                                            'Cancel this exam? Existing marks/results will be preserved.'
                                                        );
                                                    "
                                                >
                                                    🗑 Cancel
                                                </button>

                                            </form>

                                        <?php endif; ?>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <div class="empty">

                    <div class="empty-icon">
                        📝
                    </div>

                    <h3>
                        No Exams Found
                    </h3>

                    <p>
                        Create your first exam from the left panel.
                    </p>

                </div>

            <?php endif; ?>

        </div>

    </section>


    <div
        style="
            text-align:center;
            padding:25px;
            color:#94a3b8;
            font-size:11px;
        "
    >

        <?php echo e($schoolName); ?>
        • Exam Management System

    </div>

</main>


<script>

/*
|--------------------------------------------------------------------------
| Date validation
|--------------------------------------------------------------------------
*/

document.addEventListener(
    "DOMContentLoaded",
    function() {

        const forms =
            document.querySelectorAll("form");

        forms.forEach(function(form) {

            const start =
                form.querySelector(
                    '[name="start_date"]'
                );

            const end =
                form.querySelector(
                    '[name="end_date"]'
                );

            if (!start || !end) {
                return;
            }

            form.addEventListener(
                "submit",
                function(event) {

                    if (
                        start.value &&
                        end.value &&
                        end.value < start.value
                    ) {

                        event.preventDefault();

                        alert(
                            "End date cannot be before start date."
                        );

                        end.focus();
                    }

                }
            );

        });

    }
);

</script>

</body>
</html>