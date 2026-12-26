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

$role = $_SESSION["role"] ?? "";

if (!in_array($role, ["super_admin", "exam_admin", "content_editor"], true)) {
    header("Location: dashboard.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| HELPER
|--------------------------------------------------------------------------
*/

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function redirectSelf($extra = "")
{
    $url = "results.php";

    if ($extra !== "") {
        $url .= "?" . $extra;
    }

    header("Location: " . $url);
    exit;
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
| FLASH MESSAGE
|--------------------------------------------------------------------------
*/

$success = $_SESSION["results_success"] ?? "";
$error   = $_SESSION["results_error"] ?? "";

unset(
    $_SESSION["results_success"],
    $_SESSION["results_error"]
);

/*
|--------------------------------------------------------------------------
| POST ACTIONS
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $posted_token = $_POST["csrf_token"] ?? "";

    if (
        !hash_equals(
            $_SESSION["csrf_token"],
            $posted_token
        )
    ) {

        $_SESSION["results_error"] =
            "Invalid security token.";

        redirectSelf();
    }

    $action = $_POST["action"] ?? "";

    /*
    |--------------------------------------------------------------------------
    | DELETE RESULT
    |--------------------------------------------------------------------------
    */

    if ($action === "delete") {

        if ($role === "content_editor") {

            $_SESSION["results_error"] =
                "You do not have permission to delete results.";

            redirectSelf();
        }

        $result_id =
            (int)($_POST["result_id"] ?? 0);

        if ($result_id <= 0) {

            $_SESSION["results_error"] =
                "Invalid result.";

            redirectSelf();
        }

        try {

            $stmt = $pdo->prepare("
                DELETE FROM results
                WHERE id = ?
                LIMIT 1
            ");

            $stmt->execute([
                $result_id
            ]);

            $_SESSION["results_success"] =
                "Result deleted successfully.";

        } catch (PDOException $e) {

            $_SESSION["results_error"] =
                "Unable to delete result.";
        }

        redirectSelf();
    }

    /*
    |--------------------------------------------------------------------------
    | TOGGLE SINGLE RESULT PUBLISH
    |--------------------------------------------------------------------------
    */

    if ($action === "toggle_publish") {

        if ($role === "content_editor") {

            $_SESSION["results_error"] =
                "You do not have permission to publish results.";

            redirectSelf();
        }

        $result_id =
            (int)($_POST["result_id"] ?? 0);

        if ($result_id <= 0) {

            $_SESSION["results_error"] =
                "Invalid result.";

            redirectSelf();
        }

        try {

            $stmt = $pdo->prepare("
                SELECT
                    id,
                    result_published
                FROM results
                WHERE id = ?
                LIMIT 1
            ");

            $stmt->execute([
                $result_id
            ]);

            $result = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$result) {

                $_SESSION["results_error"] =
                    "Result not found.";

                redirectSelf();
            }

            $new_status =
                ((int)$result["result_published"] === 1)
                ? 0
                : 1;

            $stmt = $pdo->prepare("
                UPDATE results
                SET result_published = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $new_status,
                $result_id
            ]);

            $_SESSION["results_success"] =
                $new_status === 1
                ? "Result published successfully."
                : "Result unpublished successfully.";

        } catch (PDOException $e) {

            $_SESSION["results_error"] =
                "Unable to update publish status.";
        }

        redirectSelf();
    }

    /*
    |--------------------------------------------------------------------------
    | PUBLISH / UNPUBLISH ENTIRE EXAM
    |--------------------------------------------------------------------------
    */

    if ($action === "toggle_exam_publish") {

        if ($role === "content_editor") {

            $_SESSION["results_error"] =
                "You do not have permission to publish results.";

            redirectSelf();
        }

        $exam_id =
            (int)($_POST["exam_id"] ?? 0);

        if ($exam_id <= 0) {

            $_SESSION["results_error"] =
                "Invalid examination.";

            redirectSelf();
        }

        try {

            $stmt = $pdo->prepare("
                SELECT
                    id,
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

                $_SESSION["results_error"] =
                    "Examination not found.";

                redirectSelf();
            }

            $new_status =
                ((int)$exam["result_published"] === 1)
                ? 0
                : 1;

            $pdo->beginTransaction();

            /*
            | Update exam
            */

            $stmt = $pdo->prepare("
                UPDATE exams
                SET result_published = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $new_status,
                $exam_id
            ]);

            /*
            | Update generated results
            */

            $stmt = $pdo->prepare("
                UPDATE results
                SET result_published = ?
                WHERE exam_id = ?
            ");

            $stmt->execute([
                $new_status,
                $exam_id
            ]);

            $pdo->commit();

            $_SESSION["results_success"] =
                $new_status === 1
                ? "All results of this examination have been published."
                : "All results of this examination have been unpublished.";

        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $_SESSION["results_error"] =
                "Unable to update examination result status.";
        }

        redirectSelf();
    }
}

/*
|--------------------------------------------------------------------------
| SCHOOL SETTINGS
|--------------------------------------------------------------------------
*/

$settings = [];

try {

    $stmt = $pdo->query("
        SELECT
            setting_key,
            setting_value
        FROM school_settings
    ");

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

        $settings[
            $row["setting_key"]
        ] = $row["setting_value"];
    }

} catch (PDOException $e) {

    $settings = [];
}

$school_name =
    $settings["school_name"]
    ?? "Ranigonj High School";

$school_logo =
    $settings["school_logo"]
    ?? "";

$logo_path = "";

if (!empty($school_logo)) {

    $logo_path =
        "../uploads/settings/" .
        $school_logo;
}

/*
|--------------------------------------------------------------------------
| FILTERS
|--------------------------------------------------------------------------
*/

$exam_id =
    isset($_GET["exam_id"])
    ? (int)$_GET["exam_id"]
    : 0;

$class_id =
    isset($_GET["class_id"])
    ? (int)$_GET["class_id"]
    : 0;

$section_id =
    isset($_GET["section_id"])
    ? (int)$_GET["section_id"]
    : 0;

$status =
    trim($_GET["status"] ?? "");

$published =
    trim($_GET["published"] ?? "");

$student_search =
    trim($_GET["student_search"] ?? "");

/*
|--------------------------------------------------------------------------
| EXAM LIST
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT
        e.id,
        e.name,
        e.exam_type,
        e.result_published,
        e.status,
        e.start_date,
        c.name AS class_name,
        c.sort_order,
        ay.year AS academic_year
    FROM exams e

    INNER JOIN classes c
        ON c.id = e.class_id

    INNER JOIN academic_years ay
        ON ay.id = e.academic_year_id

    ORDER BY
        ay.year DESC,
        c.sort_order ASC,
        e.start_date DESC,
        e.id DESC
");

$exams =
    $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| CLASS LIST
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT
        id,
        name,
        sort_order
    FROM classes
    WHERE status = 'active'
    ORDER BY sort_order ASC
");

$classes =
    $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| SECTION LIST
|--------------------------------------------------------------------------
*/

if ($class_id > 0) {

    $stmt = $pdo->prepare("
        SELECT
            id,
            name
        FROM sections
        WHERE class_id = ?
          AND status = 'active'
        ORDER BY name ASC
    ");

    $stmt->execute([
        $class_id
    ]);

} else {

    $stmt = $pdo->query("
        SELECT
            id,
            name,
            class_id
        FROM sections
        WHERE status = 'active'
        ORDER BY class_id ASC, name ASC
    ");
}

$sections =
    $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| RESULT QUERY
|--------------------------------------------------------------------------
|
| Important:
| No DISTINCT is used here.
| results table already has unique exam_id + student_id.
|
*/

$where = [];

$params = [];

/*
| Exam
*/

if ($exam_id > 0) {

    $where[] =
        "r.exam_id = ?";

    $params[] =
        $exam_id;
}

/*
| Class
*/

if ($class_id > 0) {

    $where[] =
        "e.class_id = ?";

    $params[] =
        $class_id;
}

/*
| Section
*/

if ($section_id > 0) {

    $where[] =
        "se.section_id = ?";

    $params[] =
        $section_id;
}

/*
| Result status
*/

$allowed_statuses = [
    "pass",
    "fail",
    "absent",
    "incomplete"
];

if (
    $status !== "" &&
    in_array($status, $allowed_statuses, true)
) {

    $where[] =
        "r.result_status = ?";

    $params[] =
        $status;
}

/*
| Published
*/

if ($published === "published") {

    $where[] =
        "r.result_published = 1";

} elseif ($published === "unpublished") {

    $where[] =
        "r.result_published = 0";
}

/*
| Student search
*/

if ($student_search !== "") {

    $where[] = "
        (
            s.name LIKE ?
            OR s.student_id LIKE ?
            OR CAST(se.roll AS CHAR) LIKE ?
            OR s.father_name LIKE ?
        )
    ";

    $search_value =
        "%" . $student_search . "%";

    $params[] =
        $search_value;

    $params[] =
        $search_value;

    $params[] =
        $search_value;

    $params[] =
        $search_value;
}

/*
|--------------------------------------------------------------------------
| WHERE
|--------------------------------------------------------------------------
*/

$where_sql = "";

if (!empty($where)) {

    $where_sql =
        "WHERE " .
        implode(
            " AND ",
            $where
        );
}

/*
|--------------------------------------------------------------------------
| MAIN RESULTS
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT

        r.id AS result_id,

        r.exam_id,
        r.student_id,
        r.enrollment_id,

        r.total_marks,
        r.obtained_marks,
        r.percentage,
        r.gpa,
        r.grade,
        r.failed_subjects,
        r.result_status,
        r.merit_position,
        r.result_published,
        r.generated_at,

        e.name AS exam_name,
        e.exam_type,
        e.start_date AS exam_date,
        e.result_published AS exam_result_published,

        c.id AS class_id,
        c.name AS class_name,
        c.sort_order,

        ay.year AS academic_year,

        s.student_id AS student_code,
        s.name AS student_name,
        s.photo,
        s.father_name,

        se.roll,

        sec.id AS section_id,
        sec.name AS section_name

    FROM results r

    INNER JOIN exams e
        ON e.id = r.exam_id

    INNER JOIN classes c
        ON c.id = e.class_id

    INNER JOIN academic_years ay
        ON ay.id = e.academic_year_id

    INNER JOIN students s
        ON s.id = r.student_id

    INNER JOIN student_enrollments se
        ON se.id = r.enrollment_id

    LEFT JOIN sections sec
        ON sec.id = se.section_id

    $where_sql

    ORDER BY
        c.sort_order ASC,
        ay.year DESC,
        e.start_date DESC,
        e.id DESC,
        CASE
            WHEN se.roll IS NULL THEN 999999
            ELSE se.roll
        END ASC,
        s.name ASC
";

$stmt = $pdo->prepare($sql);

$stmt->execute($params);

$results =
    $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| STATISTICS
|--------------------------------------------------------------------------
*/

$total_results =
    count($results);

$pass_count = 0;
$fail_count = 0;
$absent_count = 0;
$incomplete_count = 0;
$published_count = 0;
$unpublished_count = 0;

foreach ($results as $row) {

    switch ($row["result_status"]) {

        case "pass":
            $pass_count++;
            break;

        case "fail":
            $fail_count++;
            break;

        case "absent":
            $absent_count++;
            break;

        case "incomplete":
            $incomplete_count++;
            break;
    }

    if ((int)$row["result_published"] === 1) {

        $published_count++;

    } else {

        $unpublished_count++;
    }
}

/*
|--------------------------------------------------------------------------
| RESULT STATUS LABEL
|--------------------------------------------------------------------------
*/

function resultStatusLabel($status)
{
    $labels = [

        "pass" =>
            "Passed",

        "fail" =>
            "Failed",

        "absent" =>
            "Absent",

        "incomplete" =>
            "Incomplete"
    ];

    return
        $labels[$status]
        ?? ucfirst($status);
}

/*
|--------------------------------------------------------------------------
| EXAM TYPE LABEL
|--------------------------------------------------------------------------
*/

function examTypeLabel($type)
{
    $labels = [

        "class_test" =>
            "Class Test",

        "half_yearly" =>
            "Half Yearly",

        "annual" =>
            "Annual",

        "test" =>
            "Test",

        "pre_test" =>
            "Pre-Test",

        "other" =>
            "Other"
    ];

    return
        $labels[$type]
        ?? ucwords(
            str_replace(
                "_",
                " ",
                $type
            )
        );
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
    Result Management -
    <?= e($school_name) ?>
</title>

<style>

/*
|--------------------------------------------------------------------------
| RESET
|--------------------------------------------------------------------------
*/

*{
    box-sizing:border-box;
}

body{
    margin:0;

    font-family:
        Arial,
        Helvetica,
        sans-serif;

    background:#f1f5f9;

    color:#0f172a;
}

a{
    text-decoration:none;

    color:inherit;
}

/*
|--------------------------------------------------------------------------
| LAYOUT
|--------------------------------------------------------------------------
*/

.wrapper{
    min-height:100vh;

    display:flex;
}

.sidebar{
    width:250px;

    background:#0f172a;

    color:#fff;

    position:fixed;

    top:0;
    bottom:0;
    left:0;

    overflow-y:auto;

    z-index:100;
}

.main{
    margin-left:250px;

    width:
        calc(100% - 250px);

    min-height:100vh;
}

/*
|--------------------------------------------------------------------------
| SIDEBAR
|--------------------------------------------------------------------------
*/

.brand{
    padding:22px 18px;

    border-bottom:
        1px solid
        rgba(255,255,255,.1);

    text-align:center;
}

.brand-logo{
    width:58px;
    height:58px;

    object-fit:contain;

    background:#fff;

    border-radius:14px;

    padding:5px;

    margin-bottom:8px;
}

.brand-name{
    font-size:16px;

    font-weight:900;
}

.brand-small{
    margin-top:3px;

    font-size:10px;

    color:#94a3b8;
}

.menu{
    padding:15px 10px;
}

.menu-title{
    padding:
        10px 10px 6px;

    font-size:9px;

    color:#64748b;

    font-weight:900;

    text-transform:uppercase;

    letter-spacing:1px;
}

.menu a{
    display:flex;

    align-items:center;

    gap:10px;

    padding:
        11px 12px;

    margin-bottom:4px;

    border-radius:9px;

    color:#cbd5e1;

    font-size:12px;

    font-weight:700;
}

.menu a:hover,
.menu a.active{
    background:#1e293b;

    color:#fff;
}

/*
|--------------------------------------------------------------------------
| TOPBAR
|--------------------------------------------------------------------------
*/

.topbar{
    background:#fff;

    padding:
        15px 25px;

    border-bottom:
        1px solid
        #e2e8f0;

    display:flex;

    align-items:center;

    justify-content:space-between;

    gap:15px;
}

.page-title{
    font-size:22px;

    font-weight:900;
}

.page-subtitle{
    font-size:11px;

    color:#64748b;

    margin-top:4px;
}

.top-user{
    display:flex;

    align-items:center;

    gap:10px;

    font-size:11px;

    font-weight:800;
}

.user-avatar{
    width:36px;
    height:36px;

    border-radius:50%;

    background:#e2e8f0;

    display:flex;

    align-items:center;

    justify-content:center;

    font-weight:900;
}

/*
|--------------------------------------------------------------------------
| CONTENT
|--------------------------------------------------------------------------
*/

.content{
    padding:25px;
}

/*
|--------------------------------------------------------------------------
| ALERT
|--------------------------------------------------------------------------
*/

.alert{
    padding:12px 15px;

    border-radius:10px;

    margin-bottom:18px;

    font-size:12px;

    font-weight:700;
}

.alert.success{
    background:#dcfce7;

    color:#166534;

    border:
        1px solid
        #86efac;
}

.alert.error{
    background:#fee2e2;

    color:#991b1b;

    border:
        1px solid
        #fca5a5;
}

/*
|--------------------------------------------------------------------------
| STAT CARDS
|--------------------------------------------------------------------------
*/

.stats{
    display:grid;

    grid-template-columns:
        repeat(6,1fr);

    gap:12px;

    margin-bottom:20px;
}

.stat{
    background:#fff;

    border:
        1px solid
        #e2e8f0;

    border-radius:13px;

    padding:15px;

    box-shadow:
        0 4px 15px
        rgba(15,23,42,.04);
}

.stat-icon{
    font-size:20px;

    margin-bottom:7px;
}

.stat-number{
    font-size:22px;

    font-weight:900;
}

.stat-label{
    font-size:10px;

    color:#64748b;

    margin-top:3px;

    font-weight:700;
}

/*
|--------------------------------------------------------------------------
| FILTER CARD
|--------------------------------------------------------------------------
*/

.card{
    background:#fff;

    border:
        1px solid
        #e2e8f0;

    border-radius:15px;

    box-shadow:
        0 5px 20px
        rgba(15,23,42,.04);

    margin-bottom:20px;
}

.card-header{
    padding:
        17px 18px;

    border-bottom:
        1px solid
        #e2e8f0;

    display:flex;

    justify-content:space-between;

    align-items:center;

    gap:10px;
}

.card-title{
    font-size:14px;

    font-weight:900;
}

.card-body{
    padding:18px;
}

/*
|--------------------------------------------------------------------------
| FILTER FORM
|--------------------------------------------------------------------------
*/

.filter-grid{
    display:grid;

    grid-template-columns:
        1.5fr
        1fr
        1fr
        1fr
        1.5fr;

    gap:10px;
}

.field label{
    display:block;

    font-size:10px;

    font-weight:900;

    color:#475569;

    margin-bottom:5px;
}

.field select,
.field input{
    width:100%;

    border:
        1px solid
        #cbd5e1;

    border-radius:8px;

    padding:
        10px;

    font-size:11px;

    outline:none;

    background:#fff;
}

.field select:focus,
.field input:focus{
    border-color:#334155;

    box-shadow:
        0 0 0 3px
        rgba(51,65,85,.08);
}

.filter-actions{
    margin-top:12px;

    display:flex;

    gap:8px;

    flex-wrap:wrap;
}

.btn{
    border:0;

    border-radius:8px;

    padding:
        9px 14px;

    font-size:11px;

    font-weight:900;

    cursor:pointer;

    display:inline-flex;

    align-items:center;

    justify-content:center;

    gap:6px;
}

.btn-dark{
    background:#0f172a;

    color:#fff;
}

.btn-light{
    background:#e2e8f0;

    color:#334155;
}

.btn-green{
    background:#16a34a;

    color:#fff;
}

.btn-blue{
    background:#2563eb;

    color:#fff;
}

.btn-red{
    background:#dc2626;

    color:#fff;
}

.btn-orange{
    background:#ea580c;

    color:#fff;
}

.btn:hover{
    opacity:.9;
}

/*
|--------------------------------------------------------------------------
| EXAM PUBLISH BAR
|--------------------------------------------------------------------------
*/

.exam-publish{
    display:flex;

    align-items:center;

    justify-content:space-between;

    gap:12px;

    background:#f8fafc;

    border:
        1px solid
        #e2e8f0;

    border-radius:10px;

    padding:12px;

    margin-bottom:15px;
}

.exam-publish-info{
    font-size:11px;

    font-weight:700;

    color:#475569;
}

.exam-publish strong{
    color:#0f172a;
}

/*
|--------------------------------------------------------------------------
| TABLE
|--------------------------------------------------------------------------
*/

.table-wrap{
    width:100%;

    overflow-x:auto;
}

table{
    width:100%;

    border-collapse:collapse;

    min-width:1150px;
}

thead th{
    background:#0f172a;

    color:#fff;

    padding:
        11px 8px;

    font-size:10px;

    text-align:left;

    white-space:nowrap;
}

tbody td{
    padding:
        10px 8px;

    border-bottom:
        1px solid
        #e2e8f0;

    font-size:10px;

    vertical-align:middle;
}

tbody tr:hover{
    background:#f8fafc;
}

/*
|--------------------------------------------------------------------------
| STUDENT
|--------------------------------------------------------------------------
*/

.student{
    display:flex;

    align-items:center;

    gap:8px;

    min-width:170px;
}

.student-photo{
    width:34px;
    height:34px;

    border-radius:8px;

    object-fit:cover;

    background:#e2e8f0;
}

.student-avatar{
    width:34px;
    height:34px;

    border-radius:8px;

    background:#e2e8f0;

    display:flex;

    align-items:center;

    justify-content:center;

    font-weight:900;

    color:#475569;
}

.student-name{
    font-weight:900;
}

.student-id{
    font-size:9px;

    color:#64748b;

    margin-top:2px;
}

/*
|--------------------------------------------------------------------------
| BADGES
|--------------------------------------------------------------------------
*/

.badge{
    display:inline-block;

    padding:
        4px 8px;

    border-radius:20px;

    font-size:8px;

    font-weight:900;

    white-space:nowrap;
}

.badge-pass{
    background:#dcfce7;

    color:#166534;
}

.badge-fail{
    background:#fee2e2;

    color:#991b1b;
}

.badge-absent{
    background:#ffedd5;

    color:#9a3412;
}

.badge-incomplete{
    background:#fef9c3;

    color:#854d0e;
}

.badge-published{
    background:#dcfce7;

    color:#166534;
}

.badge-unpublished{
    background:#e2e8f0;

    color:#475569;
}

/*
|--------------------------------------------------------------------------
| ACTIONS
|--------------------------------------------------------------------------
*/

.actions{
    display:flex;

    gap:5px;

    flex-wrap:wrap;
}

.action-btn{
    width:30px;
    height:30px;

    border-radius:7px;

    display:flex;

    align-items:center;

    justify-content:center;

    font-size:13px;

    font-weight:900;

    cursor:pointer;

    border:0;
}

.action-view{
    background:#dbeafe;

    color:#1d4ed8;
}

.action-edit{
    background:#fef3c7;

    color:#92400e;
}

.action-print{
    background:#e0e7ff;

    color:#3730a3;
}

.action-publish{
    background:#dcfce7;

    color:#166534;
}

.action-unpublish{
    background:#f1f5f9;

    color:#475569;
}

.action-delete{
    background:#fee2e2;

    color:#991b1b;
}

/*
|--------------------------------------------------------------------------
| EMPTY
|--------------------------------------------------------------------------
*/

.empty{
    padding:
        50px 20px;

    text-align:center;

    color:#64748b;
}

.empty-icon{
    font-size:38px;

    margin-bottom:10px;
}

.empty-title{
    font-size:15px;

    font-weight:900;

    color:#334155;
}

.empty-text{
    font-size:11px;

    margin-top:5px;
}

/*
|--------------------------------------------------------------------------
| RESPONSIVE
|--------------------------------------------------------------------------
*/

@media(max-width:1200px){

    .stats{
        grid-template-columns:
            repeat(3,1fr);
    }

    .filter-grid{
        grid-template-columns:
            repeat(3,1fr);
    }
}

@media(max-width:850px){

    .sidebar{
        width:210px;
    }

    .main{
        margin-left:210px;

        width:
            calc(100% - 210px);
    }

    .filter-grid{
        grid-template-columns:
            repeat(2,1fr);
    }
}

@media(max-width:650px){

    .sidebar{
        position:relative;

        width:100%;

        height:auto;
    }

    .wrapper{
        display:block;
    }

    .main{
        margin-left:0;

        width:100%;
    }

    .stats{
        grid-template-columns:
            repeat(2,1fr);
    }

    .filter-grid{
        grid-template-columns:1fr;
    }

    .content{
        padding:15px;
    }

    .topbar{
        padding:
            13px 15px;
    }

    .page-title{
        font-size:18px;
    }

    .exam-publish{
        align-items:flex-start;

        flex-direction:column;
    }
}

</style>

</head>

<body>

<div class="wrapper">


<!--
|--------------------------------------------------------------------------
| SIDEBAR
|--------------------------------------------------------------------------
-->

<aside class="sidebar">

    <div class="brand">

        <?php if (!empty($logo_path)): ?>

            <img
                src="<?= e($logo_path) ?>"
                class="brand-logo"
                alt="Logo"
            >

        <?php else: ?>

            <div
                class="brand-logo"
                style="
                    display:flex;
                    align-items:center;
                    justify-content:center;
                    font-size:24px;
                    font-weight:900;
                    color:#0f172a;
                "
            >
                R
            </div>

        <?php endif; ?>


        <div class="brand-name">

            <?= e($school_name) ?>

        </div>

        <div class="brand-small">
            ADMIN PANEL
        </div>

    </div>


    <div class="menu">

        <div class="menu-title">
            Main
        </div>

        <a href="dashboard.php">
            🏠 Dashboard
        </a>

        <a href="students.php">
            👨‍🎓 Students
        </a>

        <a href="teachers.php">
            👨‍🏫 Teachers
        </a>

        <a href="notices.php">
            📢 Notices
        </a>

        <a href="news.php">
            📰 News
        </a>


        <div class="menu-title">
            Academic
        </div>

        <a href="exam.php">
            📝 Exams
        </a>

        <a href="exam_subjects.php">
            📚 Exam Subjects
        </a>

        <a
            href="results.php"
            class="active"
        >
            🏆 Results
        </a>

        <a href="generate_results.php">
            ⚙️ Generate Results
        </a>

        <a href="routines.php">
            🗓️ Routine
        </a>

        <a href="subjects.php">
            📖 Subjects
        </a>


        <div class="menu-title">
            Management
        </div>

        <a href="teacher_assignments.php">
            👨‍🏫 Assignments
        </a>

        <a href="gallery_albums.php">
            🖼️ Gallery
        </a>

        <a href="school_settings.php">
            ⚙️ Settings
        </a>


        <div class="menu-title">
            Account
        </div>

        <a href="logout.php">
            🚪 Logout
        </a>

    </div>

</aside>


<!--
|--------------------------------------------------------------------------
| MAIN
|--------------------------------------------------------------------------
-->

<main class="main">


    <!-- TOPBAR -->

    <div class="topbar">

        <div>

            <div class="page-title">
                Result Management
            </div>

            <div class="page-subtitle">
                View, publish, edit and print student results
            </div>

        </div>


        <div class="top-user">

            <div class="user-avatar">
                <?= e(
                    strtoupper(
                        substr(
                            $_SESSION["name"] ?? "A",
                            0,
                            1
                        )
                    )
                ) ?>
            </div>

            <div>

                <?= e(
                    $_SESSION["name"]
                    ?? "Administrator"
                ) ?>

                <div
                    style="
                        font-size:9px;
                        color:#64748b;
                    "
                >
                    <?= e($role) ?>
                </div>

            </div>

        </div>

    </div>


    <div class="content">


        <!-- ALERTS -->

        <?php if (!empty($success)): ?>

            <div class="alert success">
                ✅ <?= e($success) ?>
            </div>

        <?php endif; ?>


        <?php if (!empty($error)): ?>

            <div class="alert error">
                ⚠️ <?= e($error) ?>
            </div>

        <?php endif; ?>


        <!-- STATISTICS -->

        <div class="stats">

            <div class="stat">

                <div class="stat-icon">
                    📊
                </div>

                <div class="stat-number">
                    <?= $total_results ?>
                </div>

                <div class="stat-label">
                    Total Results
                </div>

            </div>


            <div class="stat">

                <div class="stat-icon">
                    ✅
                </div>

                <div class="stat-number">
                    <?= $pass_count ?>
                </div>

                <div class="stat-label">
                    Passed
                </div>

            </div>


            <div class="stat">

                <div class="stat-icon">
                    ❌
                </div>

                <div class="stat-number">
                    <?= $fail_count ?>
                </div>

                <div class="stat-label">
                    Failed
                </div>

            </div>


            <div class="stat">

                <div class="stat-icon">
                    🟠
                </div>

                <div class="stat-number">
                    <?= $absent_count ?>
                </div>

                <div class="stat-label">
                    Absent
                </div>

            </div>


            <div class="stat">

                <div class="stat-icon">
                    🟢
                </div>

                <div class="stat-number">
                    <?= $published_count ?>
                </div>

                <div class="stat-label">
                    Published
                </div>

            </div>


            <div class="stat">

                <div class="stat-icon">
                    ⏳
                </div>

                <div class="stat-number">
                    <?= $unpublished_count ?>
                </div>

                <div class="stat-label">
                    Unpublished
                </div>

            </div>

        </div>


        <!-- FILTER -->

        <div class="card">

            <div class="card-header">

                <div class="card-title">
                    🔎 Find Results
                </div>

            </div>


            <div class="card-body">

                <form
                    method="GET"
                    action="results.php"
                >

                    <div class="filter-grid">


                        <!-- EXAM -->

                        <div class="field">

                            <label>
                                Examination
                            </label>

                            <select
                                name="exam_id"
                                onchange="this.form.submit()"
                            >

                                <option value="0">
                                    All Examinations
                                </option>

                                <?php foreach ($exams as $exam): ?>

                                    <option
                                        value="<?= (int)$exam["id"] ?>"
                                        <?= $exam_id === (int)$exam["id"]
                                            ? "selected"
                                            : "" ?>
                                    >

                                        <?= e(
                                            $exam["name"]
                                        ) ?>

                                        -
                                        <?= e(
                                            $exam["class_name"]
                                        ) ?>

                                        (<?= e(
                                            $exam["academic_year"]
                                        ) ?>)

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <!-- CLASS -->

                        <div class="field">

                            <label>
                                Class
                            </label>

                            <select
                                name="class_id"
                                onchange="this.form.submit()"
                            >

                                <option value="0">
                                    All Classes
                                </option>

                                <?php foreach ($classes as $class): ?>

                                    <option
                                        value="<?= (int)$class["id"] ?>"
                                        <?= $class_id === (int)$class["id"]
                                            ? "selected"
                                            : "" ?>
                                    >

                                        <?= e(
                                            $class["name"]
                                        ) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <!-- SECTION -->

                        <div class="field">

                            <label>
                                Section
                            </label>

                            <select
                                name="section_id"
                            >

                                <option value="0">
                                    All Sections
                                </option>

                                <?php foreach ($sections as $section): ?>

                                    <option
                                        value="<?= (int)$section["id"] ?>"
                                        <?= $section_id === (int)$section["id"]
                                            ? "selected"
                                            : "" ?>
                                    >

                                        <?= e(
                                            $section["name"]
                                        ) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <!-- STATUS -->

                        <div class="field">

                            <label>
                                Result Status
                            </label>

                            <select
                                name="status"
                            >

                                <option value="">
                                    All Status
                                </option>

                                <option
                                    value="pass"
                                    <?= $status === "pass"
                                        ? "selected"
                                        : "" ?>
                                >
                                    Passed
                                </option>

                                <option
                                    value="fail"
                                    <?= $status === "fail"
                                        ? "selected"
                                        : "" ?>
                                >
                                    Failed
                                </option>

                                <option
                                    value="absent"
                                    <?= $status === "absent"
                                        ? "selected"
                                        : "" ?>
                                >
                                    Absent
                                </option>

                                <option
                                    value="incomplete"
                                    <?= $status === "incomplete"
                                        ? "selected"
                                        : "" ?>
                                >
                                    Incomplete
                                </option>

                            </select>

                        </div>


                        <!-- STUDENT SEARCH -->

                        <div class="field">

                            <label>
                                Student Search
                            </label>

                            <input
                                type="text"
                                name="student_search"
                                value="<?= e(
                                    $student_search
                                ) ?>"
                                placeholder="Name / ID / Roll / Father name"
                            >

                        </div>

                    </div>


                    <div
                        style="
                            margin-top:10px;
                            max-width:220px;
                        "
                    >

                        <div class="field">

                            <label>
                                Publish Status
                            </label>

                            <select
                                name="published"
                            >

                                <option value="">
                                    All
                                </option>

                                <option
                                    value="published"
                                    <?= $published === "published"
                                        ? "selected"
                                        : "" ?>
                                >
                                    Published
                                </option>

                                <option
                                    value="unpublished"
                                    <?= $published === "unpublished"
                                        ? "selected"
                                        : "" ?>
                                >
                                    Unpublished
                                </option>

                            </select>

                        </div>

                    </div>


                    <div class="filter-actions">

                        <button
                            type="submit"
                            class="btn btn-dark"
                        >
                            🔎 Search Results
                        </button>


                        <a
                            href="results.php"
                            class="btn btn-light"
                        >
                            ✕ Clear Filters
                        </a>


                        <?php if ($exam_id > 0): ?>

                            <a
                                href="generate_results.php?exam_id=<?= $exam_id ?>"
                                class="btn btn-orange"
                            >
                                ⚙️ Generate Result
                            </a>

                        <?php endif; ?>

                    </div>

                </form>

            </div>

        </div>


        <!-- EXAM PUBLISH CONTROL -->

        <?php if ($exam_id > 0): ?>

            <?php

            $selected_exam = null;

            foreach ($exams as $ex) {

                if (
                    (int)$ex["id"] ===
                    $exam_id
                ) {

                    $selected_exam = $ex;

                    break;
                }
            }

            ?>

            <?php if ($selected_exam): ?>

                <div class="exam-publish">

                    <div class="exam-publish-info">

                        Selected Exam:

                        <strong>
                            <?= e(
                                $selected_exam["name"]
                            ) ?>
                        </strong>

                        <br>

                        Class:

                        <strong>
                            <?= e(
                                $selected_exam["class_name"]
                            ) ?>
                        </strong>

                        &nbsp; | &nbsp;

                        Year:

                        <strong>
                            <?= e(
                                $selected_exam["academic_year"]
                            ) ?>
                        </strong>

                        &nbsp; | &nbsp;

                        Current Status:

                        <?php if (
                            (int)$selected_exam[
                                "result_published"
                            ] === 1
                        ): ?>

                            <span class="badge badge-published">
                                Published
                            </span>

                        <?php else: ?>

                            <span class="badge badge-unpublished">
                                Unpublished
                            </span>

                        <?php endif; ?>

                    </div>


                    <?php if (
                        in_array(
                            $role,
                            [
                                "super_admin",
                                "exam_admin"
                            ],
                            true
                        )
                    ): ?>

                        <form
                            method="POST"
                            onsubmit="
                                return confirm(
                                    'Are you sure you want to change the publish status of all results for this examination?'
                                );
                            "
                        >

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e(
                                    $csrf_token
                                ) ?>"
                            >

                            <input
                                type="hidden"
                                name="action"
                                value="toggle_exam_publish"
                            >

                            <input
                                type="hidden"
                                name="exam_id"
                                value="<?= $exam_id ?>"
                            >

                            <?php if (
                                (int)$selected_exam[
                                    "result_published"
                                ] === 1
                            ): ?>

                                <button
                                    type="submit"
                                    class="btn btn-light"
                                >
                                    🔒 Unpublish All
                                </button>

                            <?php else: ?>

                                <button
                                    type="submit"
                                    class="btn btn-green"
                                >
                                    🚀 Publish All Results
                                </button>

                            <?php endif; ?>

                        </form>

                    <?php endif; ?>

                </div>

            <?php endif; ?>

        <?php endif; ?>


        <!-- RESULTS TABLE -->

        <div class="card">

            <div class="card-header">

                <div class="card-title">
                    🏆 Generated Results
                </div>

                <div
                    style="
                        font-size:10px;
                        color:#64748b;
                        font-weight:700;
                    "
                >
                    <?= $total_results ?>
                    result(s) found
                </div>

            </div>


            <div class="card-body">


                <?php if (!empty($results)): ?>

                    <div class="table-wrap">

                        <table>

                            <thead>

                                <tr>

                                    <th>
                                        #
                                    </th>

                                    <th>
                                        Examination
                                    </th>

                                    <th>
                                        Student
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
                                        Marks
                                    </th>

                                    <th>
                                        %
                                    </th>

                                    <th>
                                        GPA
                                    </th>

                                    <th>
                                        Grade
                                    </th>

                                    <th>
                                        Merit
                                    </th>

                                    <th>
                                        Result
                                    </th>

                                    <th>
                                        Publish
                                    </th>

                                    <th>
                                        Actions
                                    </th>

                                </tr>

                            </thead>


                            <tbody>

                                <?php
                                $serial = 1;
                                ?>

                                <?php foreach ($results as $row): ?>

                                    <?php

                                    $photo_path = "";

                                    if (
                                        !empty(
                                            $row["photo"]
                                        )
                                    ) {

                                        $photo_path =
                                            "../uploads/students/" .
                                            $row["photo"];
                                    }

                                    ?>


                                    <tr>


                                        <!-- SERIAL -->

                                        <td>

                                            <?= $serial++ ?>

                                        </td>


                                        <!-- EXAM -->

                                        <td>

                                            <strong>

                                                <?= e(
                                                    $row["exam_name"]
                                                ) ?>

                                            </strong>

                                            <div
                                                style="
                                                    color:#64748b;
                                                    font-size:8px;
                                                    margin-top:3px;
                                                "
                                            >

                                                <?= e(
                                                    examTypeLabel(
                                                        $row["exam_type"]
                                                    )
                                                ) ?>

                                                <?php if (
                                                    !empty(
                                                        $row["exam_date"]
                                                    )
                                                ): ?>

                                                    ·
                                                    <?= e(
                                                        $row["exam_date"]
                                                    ) ?>

                                                <?php endif; ?>

                                            </div>

                                        </td>


                                        <!-- STUDENT -->

                                        <td>

                                            <div class="student">

                                                <?php if (
                                                    !empty(
                                                        $photo_path
                                                    )
                                                ): ?>

                                                    <img
                                                        src="<?= e(
                                                            $photo_path
                                                        ) ?>"
                                                        class="student-photo"
                                                        alt="Student"
                                                    >

                                                <?php else: ?>

                                                    <div
                                                        class="student-avatar"
                                                    >

                                                        <?= e(
                                                            strtoupper(
                                                                substr(
                                                                    $row[
                                                                        "student_name"
                                                                    ],
                                                                    0,
                                                                    1
                                                                )
                                                            )
                                                        ) ?>

                                                    </div>

                                                <?php endif; ?>


                                                <div>

                                                    <div
                                                        class="student-name"
                                                    >

                                                        <?= e(
                                                            $row[
                                                                "student_name"
                                                            ]
                                                        ) ?>

                                                    </div>

                                                    <div
                                                        class="student-id"
                                                    >

                                                        ID:
                                                        <?= e(
                                                            $row[
                                                                "student_code"
                                                            ]
                                                        ) ?>

                                                    </div>

                                                </div>

                                            </div>

                                        </td>


                                        <!-- CLASS -->

                                        <td>

                                            <?= e(
                                                $row["class_name"]
                                            ) ?>

                                        </td>


                                        <!-- SECTION -->

                                        <td>

                                            <?= !empty(
                                                $row["section_name"]
                                            )
                                                ? e(
                                                    $row[
                                                        "section_name"
                                                    ]
                                                )
                                                : "—" ?>

                                        </td>


                                        <!-- ROLL -->

                                        <td>

                                            <strong>

                                                <?= $row["roll"] !== null
                                                    ? e(
                                                        $row["roll"]
                                                    )
                                                    : "—" ?>

                                            </strong>

                                        </td>


                                        <!-- MARKS -->

                                        <td>

                                            <strong>

                                                <?= e(
                                                    $row[
                                                        "obtained_marks"
                                                    ]
                                                ) ?>

                                            </strong>

                                            /

                                            <?= e(
                                                $row[
                                                    "total_marks"
                                                ]
                                            ) ?>

                                        </td>


                                        <!-- PERCENTAGE -->

                                        <td>

                                            <?= number_format(
                                                (float)$row[
                                                    "percentage"
                                                ],
                                                2
                                            ) ?>%

                                        </td>


                                        <!-- GPA -->

                                        <td>

                                            <strong>

                                                <?= number_format(
                                                    (float)$row[
                                                        "gpa"
                                                    ],
                                                    2
                                                ) ?>

                                            </strong>

                                        </td>


                                        <!-- GRADE -->

                                        <td>

                                            <strong>

                                                <?= e(
                                                    $row["grade"]
                                                    ?? "—"
                                                ) ?>

                                            </strong>

                                        </td>


                                        <!-- MERIT -->

                                        <td>

                                            <?php if (
                                                $row[
                                                    "merit_position"
                                                ] !== null
                                            ): ?>

                                                <strong>

                                                    #<?= e(
                                                        $row[
                                                            "merit_position"
                                                        ]
                                                    ) ?>

                                                </strong>

                                            <?php else: ?>

                                                —

                                            <?php endif; ?>

                                        </td>


                                        <!-- RESULT STATUS -->

                                        <td>

                                            <?php

                                            $status_class =
                                                "badge-incomplete";

                                            if (
                                                $row[
                                                    "result_status"
                                                ] === "pass"
                                            ) {

                                                $status_class =
                                                    "badge-pass";

                                            } elseif (
                                                $row[
                                                    "result_status"
                                                ] === "fail"
                                            ) {

                                                $status_class =
                                                    "badge-fail";

                                            } elseif (
                                                $row[
                                                    "result_status"
                                                ] === "absent"
                                            ) {

                                                $status_class =
                                                    "badge-absent";
                                            }

                                            ?>

                                            <span
                                                class="
                                                    badge
                                                    <?= $status_class ?>
                                                "
                                            >

                                                <?= e(
                                                    resultStatusLabel(
                                                        $row[
                                                            "result_status"
                                                        ]
                                                    )
                                                ) ?>

                                            </span>

                                        </td>


                                        <!-- PUBLISH -->

                                        <td>

                                            <?php if (
                                                (int)$row[
                                                    "result_published"
                                                ] === 1
                                            ): ?>

                                                <span
                                                    class="
                                                        badge
                                                        badge-published
                                                    "
                                                >
                                                    Published
                                                </span>

                                            <?php else: ?>

                                                <span
                                                    class="
                                                        badge
                                                        badge-unpublished
                                                    "
                                                >
                                                    Hidden
                                                </span>

                                            <?php endif; ?>

                                        </td>


                                        <!-- ACTIONS -->

                                        <td>

                                            <div class="actions">


                                                <!-- VIEW -->

                                                <a
                                                    href="student_result.php?exam_id=<?= (int)$row["exam_id"] ?>&student_id=<?= (int)$row["student_id"] ?>"
                                                    class="
                                                        action-btn
                                                        action-view
                                                    "
                                                    title="View Result"
                                                >
                                                    👁
                                                </a>


                                                <!-- EDIT -->

                                                <a
                                                    href="result_edit.php?id=<?= (int)$row["result_id"] ?>"
                                                    class="
                                                        action-btn
                                                        action-edit
                                                    "
                                                    title="Edit Result"
                                                >
                                                    ✏
                                                </a>


                                                <!-- PRINT -->

                                                <a
                                                    href="result_print.php?exam_id=<?= (int)$row["exam_id"] ?>&student_id=<?= (int)$row["student_id"] ?>"
                                                    target="_blank"
                                                    class="
                                                        action-btn
                                                        action-print
                                                    "
                                                    title="Print Result"
                                                >
                                                    🖨
                                                </a>


                                                <?php if (
                                                    in_array(
                                                        $role,
                                                        [
                                                            "super_admin",
                                                            "exam_admin"
                                                        ],
                                                        true
                                                    )
                                                ): ?>


                                                    <!-- PUBLISH -->

                                                    <form
                                                        method="POST"
                                                        style="display:inline;"
                                                        onsubmit="
                                                            return confirm(
                                                                'Change this result publish status?'
                                                            );
                                                        "
                                                    >

                                                        <input
                                                            type="hidden"
                                                            name="csrf_token"
                                                            value="<?= e(
                                                                $csrf_token
                                                            ) ?>"
                                                        >

                                                        <input
                                                            type="hidden"
                                                            name="action"
                                                            value="toggle_publish"
                                                        >

                                                        <input
                                                            type="hidden"
                                                            name="result_id"
                                                            value="<?= (int)$row["result_id"] ?>"
                                                        >


                                                        <?php if (
                                                            (int)$row[
                                                                "result_published"
                                                            ] === 1
                                                        ): ?>

                                                            <button
                                                                type="submit"
                                                                class="
                                                                    action-btn
                                                                    action-unpublish
                                                                "
                                                                title="Unpublish"
                                                            >
                                                                🔒
                                                            </button>

                                                        <?php else: ?>

                                                            <button
                                                                type="submit"
                                                                class="
                                                                    action-btn
                                                                    action-publish
                                                                "
                                                                title="Publish"
                                                            >
                                                                🚀
                                                            </button>

                                                        <?php endif; ?>

                                                    </form>


                                                    <!-- DELETE -->

                                                    <form
                                                        method="POST"
                                                        style="display:inline;"
                                                        onsubmit="
                                                            return confirm(
                                                                'Are you sure you want to delete this result?'
                                                            );
                                                        "
                                                    >

                                                        <input
                                                            type="hidden"
                                                            name="csrf_token"
                                                            value="<?= e(
                                                                $csrf_token
                                                            ) ?>"
                                                        >

                                                        <input
                                                            type="hidden"
                                                            name="action"
                                                            value="delete"
                                                        >

                                                        <input
                                                            type="hidden"
                                                            name="result_id"
                                                            value="<?= (int)$row["result_id"] ?>"
                                                        >

                                                        <button
                                                            type="submit"
                                                            class="
                                                                action-btn
                                                                action-delete
                                                            "
                                                            title="Delete"
                                                        >
                                                            🗑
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
                            📄
                        </div>

                        <div class="empty-title">
                            No Result Found
                        </div>

                        <div class="empty-text">
                            No generated result matches
                            your current filters.
                        </div>

                        <div
                            style="
                                margin-top:15px;
                            "
                        >

                            <a
                                href="generate_results.php"
                                class="btn btn-dark"
                            >
                                ⚙️ Generate Result
                            </a>

                        </div>

                    </div>

                <?php endif; ?>

            </div>

        </div>


    </div>

</main>

</div>


<script>

/*
|--------------------------------------------------------------------------
| CONFIRM DELETE
|--------------------------------------------------------------------------
*/

document.addEventListener(
    "DOMContentLoaded",
    function(){

        const forms =
            document.querySelectorAll(
                "form"
            );

        forms.forEach(
            function(form){

                form.addEventListener(
                    "submit",
                    function(event){

                        const action =
                            form.querySelector(
                                'input[name="action"]'
                            );

                        if (
                            action &&
                            action.value === "delete"
                        ){

                            if (
                                !confirm(
                                    "Are you sure you want to delete this result?"
                                )
                            ){

                                event.preventDefault();
                            }
                        }

                    }
                );

            }
        );

    }
);

</script>

</body>

</html>