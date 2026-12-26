```php
<?php
session_start();
require_once "../config/database.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$allowed_roles = ["super_admin", "exam_admin"];

if (!in_array($_SESSION["role"] ?? "", $allowed_roles, true)) {
    http_response_code(403);
    exit("Access denied.");
}

/* =========================
   SCHOOL SETTINGS
========================= */
$settings = [];

try {
    $stmt = $pdo->query("
        SELECT setting_key, setting_value
        FROM school_settings
    ");

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $settings[$row["setting_key"]] = $row["setting_value"];
    }
} catch (Throwable $e) {
    $settings = [];
}

$school_name = $settings["school_name"] ?? "Ranigonj High School";
$school_logo = $settings["school_logo"] ?? "";

/* =========================
   FILTERS
========================= */
$from_year_id = (int)($_GET["from_year"] ?? 0);
$to_year_id   = (int)($_GET["to_year"] ?? 0);
$from_class_id = (int)($_GET["from_class"] ?? 0);
$to_class_id   = (int)($_GET["to_class"] ?? 0);
$from_section_id = (int)($_GET["from_section"] ?? 0);
$to_section_id = (int)($_GET["to_section"] ?? 0);

$status = trim($_GET["status"] ?? "");
$search = trim($_GET["search"] ?? "");

/* =========================
   ACADEMIC YEARS
========================= */
$years = $pdo->query("
    SELECT id, year, name, status
    FROM academic_years
    ORDER BY year DESC
")->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   CLASSES
========================= */
$classes = $pdo->query("
    SELECT id, name, sort_order, status
    FROM classes
    WHERE status = 'active'
    ORDER BY sort_order ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   SECTIONS
========================= */
$sections = $pdo->query("
    SELECT id, name, class_id, status
    FROM sections
    WHERE status = 'active'
    ORDER BY class_id ASC, name ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   HISTORY QUERY
========================= */
$where = [];
$params = [];

if ($from_year_id > 0) {
    $where[] = "p.from_academic_year_id = ?";
    $params[] = $from_year_id;
}

if ($to_year_id > 0) {
    $where[] = "p.to_academic_year_id = ?";
    $params[] = $to_year_id;
}

if ($from_class_id > 0) {
    $where[] = "p.from_class_id = ?";
    $params[] = $from_class_id;
}

if ($to_class_id > 0) {
    $where[] = "p.to_class_id = ?";
    $params[] = $to_class_id;
}

if ($from_section_id > 0) {
    $where[] = "p.from_section_id = ?";
    $params[] = $from_section_id;
}

if ($to_section_id > 0) {
    $where[] = "p.to_section_id = ?";
    $params[] = $to_section_id;
}

if (in_array($status, ["pending", "promoted", "not_promoted", "review"], true)) {
    $where[] = "p.status = ?";
    $params[] = $status;
}

if ($search !== "") {
    $where[] = "(
        s.name LIKE ?
        OR s.student_id LIKE ?
        OR CAST(p.old_roll AS CHAR) LIKE ?
        OR CAST(p.new_roll AS CHAR) LIKE ?
    )";

    $search_like = "%" . $search . "%";

    $params[] = $search_like;
    $params[] = $search_like;
    $params[] = $search_like;
    $params[] = $search_like;
}

$where_sql = "";

if (!empty($where)) {
    $where_sql = "WHERE " . implode(" AND ", $where);
}

$sql = "
    SELECT
        p.id,
        p.student_id,

        p.old_roll,
        p.new_roll,

        p.merit_position,
        p.status,
        p.created_at,

        s.student_id AS student_code,
        s.name AS student_name,
        s.father_name,
        s.photo,

        fy.year AS from_year,
        fy.name AS from_year_name,

        ty.year AS to_year,
        ty.name AS to_year_name,

        fc.name AS from_class,
        tc.name AS to_class,

        fs.name AS from_section,
        ts.name AS to_section,

        r.obtained_marks,
        r.total_marks,
        r.percentage,
        r.gpa,
        r.grade,
        r.result_status,
        r.result_published,

        e.name AS exam_name,

        u.name AS promoted_by_name

    FROM promotions p

    INNER JOIN students s
        ON s.id = p.student_id

    INNER JOIN academic_years fy
        ON fy.id = p.from_academic_year_id

    INNER JOIN academic_years ty
        ON ty.id = p.to_academic_year_id

    INNER JOIN classes fc
        ON fc.id = p.from_class_id

    INNER JOIN classes tc
        ON tc.id = p.to_class_id

    LEFT JOIN sections fs
        ON fs.id = p.from_section_id

    LEFT JOIN sections ts
        ON ts.id = p.to_section_id

    LEFT JOIN results r
        ON r.id = p.result_id

    LEFT JOIN exams e
        ON e.id = r.exam_id

    LEFT JOIN users u
        ON u.id = p.promoted_by

    $where_sql

    ORDER BY
        p.created_at DESC,
        tc.sort_order ASC,
        p.new_roll ASC,
        s.name ASC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$histories = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   STATISTICS
========================= */
$total_count = count($histories);
$promoted_count = 0;
$not_promoted_count = 0;
$review_count = 0;
$pending_count = 0;

foreach ($histories as $item) {

    switch ($item["status"]) {

        case "promoted":
            $promoted_count++;
            break;

        case "not_promoted":
            $not_promoted_count++;
            break;

        case "review":
            $review_count++;
            break;

        case "pending":
            $pending_count++;
            break;
    }
}

/* =========================
   HELPERS
========================= */
function statusLabel(string $status): string
{
    return match ($status) {
        "promoted" => "Promoted",
        "not_promoted" => "Not Promoted",
        "review" => "Review",
        "pending" => "Pending",
        default => ucfirst(str_replace("_", " ", $status))
    };
}

function resultLabel(?string $status): string
{
    return match ($status) {
        "pass" => "Pass",
        "fail" => "Fail",
        "absent" => "Absent",
        "incomplete" => "Incomplete",
        default => "N/A"
    };
}

function statusClass(string $status): string
{
    return match ($status) {
        "promoted" => "success",
        "not_promoted" => "danger",
        "review" => "warning",
        "pending" => "pending",
        default => "pending"
    };
}

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

?>
<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Promotion History | <?= e($school_name) ?></title>

<style>

*{
    box-sizing:border-box;
    margin:0;
    padding:0;
}

body{
    font-family:Arial,Helvetica,sans-serif;
    background:#f4f7fb;
    color:#172033;
}

/* =========================
   TOPBAR
========================= */

.topbar{
    height:72px;
    background:linear-gradient(135deg,#111827,#1e3a8a);
    color:#fff;

    display:flex;
    align-items:center;
    justify-content:space-between;

    padding:0 28px;

    position:sticky;
    top:0;
    z-index:100;
}

.brand{
    display:flex;
    align-items:center;
    gap:12px;
}

.logo{
    width:45px;
    height:45px;

    border-radius:12px;

    object-fit:cover;

    background:#fff;

    padding:3px;
}

.logo-placeholder{
    width:45px;
    height:45px;

    border-radius:12px;

    background:rgba(255,255,255,.15);

    display:flex;
    align-items:center;
    justify-content:center;

    font-size:22px;
}

.brand h1{
    font-size:18px;
}

.brand small{
    display:block;
    opacity:.75;
    margin-top:3px;
}

.back-btn{
    text-decoration:none;
    color:#fff;

    background:rgba(255,255,255,.12);

    border:1px solid rgba(255,255,255,.2);

    padding:10px 15px;

    border-radius:10px;

    font-size:14px;
}

.back-btn:hover{
    background:rgba(255,255,255,.2);
}

/* =========================
   CONTAINER
========================= */

.container{
    max-width:1500px;
    margin:30px auto;
    padding:0 20px;
}

.page-head{
    display:flex;
    align-items:flex-start;
    justify-content:space-between;

    gap:20px;

    margin-bottom:24px;
}

.page-head h2{
    font-size:28px;
    color:#111827;
}

.page-head p{
    color:#64748b;
    margin-top:7px;
}

/* =========================
   STAT CARDS
========================= */

.stats{
    display:grid;

    grid-template-columns:
        repeat(5,minmax(0,1fr));

    gap:15px;

    margin-bottom:22px;
}

.stat{
    background:#fff;

    border:1px solid #e5e7eb;

    border-radius:16px;

    padding:20px;

    box-shadow:0 5px 18px rgba(15,23,42,.05);
}

.stat-label{
    color:#64748b;
    font-size:13px;
    margin-bottom:8px;
}

.stat-value{
    font-size:28px;
    font-weight:800;
}

.stat.total .stat-value{
    color:#1d4ed8;
}

.stat.success .stat-value{
    color:#059669;
}

.stat.danger .stat-value{
    color:#dc2626;
}

.stat.warning .stat-value{
    color:#d97706;
}

.stat.pending .stat-value{
    color:#64748b;
}

/* =========================
   FILTER CARD
========================= */

.filter-card{
    background:#fff;

    border:1px solid #e5e7eb;

    border-radius:18px;

    padding:20px;

    margin-bottom:22px;

    box-shadow:0 5px 18px rgba(15,23,42,.05);
}

.filter-title{
    font-size:16px;
    font-weight:700;

    margin-bottom:15px;
}

.filters{
    display:grid;

    grid-template-columns:
        repeat(4,minmax(0,1fr));

    gap:14px;
}

.field{
    display:flex;
    flex-direction:column;
    gap:6px;
}

.field label{
    font-size:12px;
    font-weight:700;
    color:#475569;
}

.field input,
.field select{
    width:100%;

    height:43px;

    border:1px solid #d7dee9;

    border-radius:10px;

    padding:0 12px;

    outline:none;

    background:#fff;

    color:#172033;
}

.field input:focus,
.field select:focus{
    border-color:#2563eb;

    box-shadow:
        0 0 0 3px
        rgba(37,99,235,.1);
}

.search-field{
    grid-column:span 2;
}

.actions{
    display:flex;
    align-items:end;
    gap:10px;
}

.btn{
    border:0;

    height:43px;

    padding:0 18px;

    border-radius:10px;

    cursor:pointer;

    font-weight:700;

    text-decoration:none;

    display:inline-flex;

    align-items:center;

    justify-content:center;

    gap:7px;
}

.btn-primary{
    background:#2563eb;
    color:#fff;
}

.btn-primary:hover{
    background:#1d4ed8;
}

.btn-light{
    background:#eef2f7;
    color:#334155;
}

.btn-light:hover{
    background:#e2e8f0;
}

/* =========================
   TABLE
========================= */

.table-card{
    background:#fff;

    border:1px solid #e5e7eb;

    border-radius:18px;

    overflow:hidden;

    box-shadow:0 5px 18px rgba(15,23,42,.05);
}

.table-header{
    padding:18px 20px;

    border-bottom:1px solid #e5e7eb;

    display:flex;
    align-items:center;
    justify-content:space-between;
}

.table-header h3{
    font-size:17px;
}

.count-badge{
    background:#eff6ff;

    color:#1d4ed8;

    border-radius:999px;

    padding:7px 12px;

    font-size:12px;

    font-weight:700;
}

.table-wrap{
    width:100%;
    overflow-x:auto;
}

table{
    width:100%;
    border-collapse:collapse;

    min-width:1300px;
}

thead{
    background:#f8fafc;
}

th{
    text-align:left;

    padding:14px 12px;

    font-size:12px;

    color:#475569;

    border-bottom:1px solid #e5e7eb;

    white-space:nowrap;
}

td{
    padding:14px 12px;

    font-size:13px;

    border-bottom:1px solid #eef2f7;

    vertical-align:middle;
}

tbody tr:hover{
    background:#f8fbff;
}

/* =========================
   STUDENT
========================= */

.student{
    display:flex;
    align-items:center;

    gap:10px;

    min-width:190px;
}

.student-photo{
    width:40px;
    height:40px;

    border-radius:10px;

    object-fit:cover;

    background:#e2e8f0;
}

.student-photo-placeholder{
    width:40px;
    height:40px;

    border-radius:10px;

    background:#e2e8f0;

    display:flex;
    align-items:center;
    justify-content:center;

    color:#64748b;
    font-weight:700;
}

.student-name{
    font-weight:700;
}

.student-id{
    font-size:11px;
    color:#64748b;

    margin-top:2px;
}

/* =========================
   STATUS
========================= */

.badge{
    display:inline-flex;

    align-items:center;

    padding:6px 9px;

    border-radius:999px;

    font-size:11px;

    font-weight:800;

    white-space:nowrap;
}

.badge.success{
    background:#dcfce7;
    color:#166534;
}

.badge.danger{
    background:#fee2e2;
    color:#991b1b;
}

.badge.warning{
    background:#fef3c7;
    color:#92400e;
}

.badge.pending{
    background:#e2e8f0;
    color:#475569;
}

/* =========================
   ROLL
========================= */

.roll-box{
    display:flex;
    align-items:center;

    gap:7px;
}

.old-roll{
    color:#64748b;
}

.arrow{
    color:#94a3b8;
}

.new-roll{
    font-weight:800;
    color:#1d4ed8;
}

/* =========================
   EMPTY
========================= */

.empty{
    text-align:center;

    padding:60px 20px;

    color:#64748b;
}

.empty-icon{
    font-size:45px;
    margin-bottom:12px;
}

/* =========================
   RESPONSIVE
========================= */

@media(max-width:1100px){

    .stats{
        grid-template-columns:
            repeat(3,minmax(0,1fr));
    }

    .filters{
        grid-template-columns:
            repeat(2,minmax(0,1fr));
    }

    .search-field{
        grid-column:span 2;
    }

}

@media(max-width:700px){

    .topbar{
        padding:0 15px;
    }

    .brand h1{
        font-size:15px;
    }

    .brand small{
        font-size:10px;
    }

    .container{
        margin:20px auto;
        padding:0 12px;
    }

    .page-head{
        flex-direction:column;
    }

    .page-head h2{
        font-size:23px;
    }

    .stats{
        grid-template-columns:
            repeat(2,minmax(0,1fr));
    }

    .filters{
        grid-template-columns:1fr;
    }

    .search-field{
        grid-column:span 1;
    }

    .actions{
        align-items:stretch;
    }

    .actions .btn{
        flex:1;
    }

}

@media(max-width:430px){

    .stats{
        grid-template-columns:1fr;
    }

    .back-btn{
        padding:8px 10px;
        font-size:12px;
    }

}

</style>

</head>

<body>

<!-- =========================
     TOPBAR
========================= -->

<header class="topbar">

    <div class="brand">

        <?php if ($school_logo): ?>

            <img
                class="logo"
                src="../uploads/settings/<?= e($school_logo) ?>"
                alt="School Logo"
            >

        <?php else: ?>

            <div class="logo-placeholder">
                🏫
            </div>

        <?php endif; ?>

        <div>

            <h1><?= e($school_name) ?></h1>

            <small>Promotion History</small>

        </div>

    </div>

    <a
        href="promotions.php"
        class="back-btn"
    >
        ← Promotion Management
    </a>

</header>


<div class="container">

    <!-- =========================
         PAGE HEADER
    ========================= -->

    <div class="page-head">

        <div>

            <h2>Promotion History</h2>

            <p>
                শিক্ষার্থীদের পূর্ববর্তী Promotion ও Academic History
            </p>

        </div>

    </div>


    <!-- =========================
         STATISTICS
    ========================= -->

    <div class="stats">

        <div class="stat total">

            <div class="stat-label">
                Total Records
            </div>

            <div class="stat-value">
                <?= $total_count ?>
            </div>

        </div>


        <div class="stat success">

            <div class="stat-label">
                Promoted
            </div>

            <div class="stat-value">
                <?= $promoted_count ?>
            </div>

        </div>


        <div class="stat danger">

            <div class="stat-label">
                Not Promoted
            </div>

            <div class="stat-value">
                <?= $not_promoted_count ?>
            </div>

        </div>


        <div class="stat warning">

            <div class="stat-label">
                Review
            </div>

            <div class="stat-value">
                <?= $review_count ?>
            </div>

        </div>


        <div class="stat pending">

            <div class="stat-label">
                Pending
            </div>

            <div class="stat-value">
                <?= $pending_count ?>
            </div>

        </div>

    </div>


    <!-- =========================
         FILTERS
    ========================= -->

    <form
        method="GET"
        class="filter-card"
    >

        <div class="filter-title">
            🔎 Search & Filter
        </div>


        <div class="filters">

            <!-- From Year -->

            <div class="field">

                <label>From Academic Year</label>

                <select name="from_year">

                    <option value="0">
                        All Years
                    </option>

                    <?php foreach ($years as $year): ?>

                        <option
                            value="<?= (int)$year["id"] ?>"
                            <?= $from_year_id === (int)$year["id"] ? "selected" : "" ?>
                        >

                            <?= e($year["year"]) ?>

                            <?php if (!empty($year["name"])): ?>
                                — <?= e($year["name"]) ?>
                            <?php endif; ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <!-- To Year -->

            <div class="field">

                <label>To Academic Year</label>

                <select name="to_year">

                    <option value="0">
                        All Years
                    </option>

                    <?php foreach ($years as $year): ?>

                        <option
                            value="<?= (int)$year["id"] ?>"
                            <?= $to_year_id === (int)$year["id"] ? "selected" : "" ?>
                        >

                            <?= e($year["year"]) ?>

                            <?php if (!empty($year["name"])): ?>
                                — <?= e($year["name"]) ?>
                            <?php endif; ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <!-- From Class -->

            <div class="field">

                <label>From Class</label>

                <select name="from_class">

                    <option value="0">
                        All Classes
                    </option>

                    <?php foreach ($classes as $class): ?>

                        <option
                            value="<?= (int)$class["id"] ?>"
                            <?= $from_class_id === (int)$class["id"] ? "selected" : "" ?>
                        >

                            <?= e($class["name"]) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <!-- To Class -->

            <div class="field">

                <label>To Class</label>

                <select name="to_class">

                    <option value="0">
                        All Classes
                    </option>

                    <?php foreach ($classes as $class): ?>

                        <option
                            value="<?= (int)$class["id"] ?>"
                            <?= $to_class_id === (int)$class["id"] ? "selected" : "" ?>
                        >

                            <?= e($class["name"]) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <!-- From Section -->

            <div class="field">

                <label>From Section</label>

                <select name="from_section">

                    <option value="0">
                        All Sections
                    </option>

                    <?php foreach ($sections as $section): ?>

                        <option
                            value="<?= (int)$section["id"] ?>"
                            <?= $from_section_id === (int)$section["id"] ? "selected" : "" ?>
                        >

                            <?= e($section["name"]) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <!-- To Section -->

            <div class="field">

                <label>To Section</label>

                <select name="to_section">

                    <option value="0">
                        All Sections
                    </option>

                    <?php foreach ($sections as $section): ?>

                        <option
                            value="<?= (int)$section["id"] ?>"
                            <?= $to_section_id === (int)$section["id"] ? "selected" : "" ?>
                        >

                            <?= e($section["name"]) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <!-- Status -->

            <div class="field">

                <label>Promotion Status</label>

                <select name="status">

                    <option value="">
                        All Status
                    </option>

                    <option
                        value="promoted"
                        <?= $status === "promoted" ? "selected" : "" ?>
                    >
                        Promoted
                    </option>

                    <option
                        value="not_promoted"
                        <?= $status === "not_promoted" ? "selected" : "" ?>
                    >
                        Not Promoted
                    </option>

                    <option
                        value="review"
                        <?= $status === "review" ? "selected" : "" ?>
                    >
                        Review
                    </option>

                    <option
                        value="pending"
                        <?= $status === "pending" ? "selected" : "" ?>
                    >
                        Pending
                    </option>

                </select>

            </div>


            <!-- Search -->

            <div class="field search-field">

                <label>
                    Student Search
                </label>

                <input
                    type="text"
                    name="search"
                    value="<?= e($search) ?>"
                    placeholder="Student name / ID / old roll / new roll..."
                >

            </div>


            <!-- Buttons -->

            <div class="actions">

                <button
                    type="submit"
                    class="btn btn-primary"
                >
                    🔎 Search
                </button>

                <a
                    href="promotion_history.php"
                    class="btn btn-light"
                >
                    Reset
                </a>

            </div>

        </div>

    </form>


    <!-- =========================
         HISTORY TABLE
    ========================= -->

    <div class="table-card">

        <div class="table-header">

            <h3>
                Promotion Records
            </h3>

            <span class="count-badge">
                <?= $total_count ?> Records
            </span>

        </div>


        <div class="table-wrap">

            <?php if (!empty($histories)): ?>

                <table>

                    <thead>

                        <tr>

                            <th>
                                #
                            </th>

                            <th>
                                Student
                            </th>

                            <th>
                                Academic Year
                            </th>

                            <th>
                                Class
                            </th>

                            <th>
                                Roll
                            </th>

                            <th>
                                Merit
                            </th>

                            <th>
                                Result
                            </th>

                            <th>
                                Exam
                            </th>

                            <th>
                                Status
                            </th>

                            <th>
                                Promoted By
                            </th>

                            <th>
                                Date
                            </th>

                        </tr>

                    </thead>


                    <tbody>

                    <?php foreach ($histories as $index => $item): ?>

                        <tr>

                            <!-- # -->

                            <td>
                                <?= $index + 1 ?>
                            </td>


                            <!-- Student -->

                            <td>

                                <div class="student">

                                    <?php if (!empty($item["photo"])): ?>

                                        <img
                                            src="../uploads/students/<?= e($item["photo"]) ?>"
                                            class="student-photo"
                                            alt="<?= e($item["student_name"]) ?>"
                                        >

                                    <?php else: ?>

                                        <div class="student-photo-placeholder">
                                            <?= e(
                                                strtoupper(
                                                    mb_substr(
                                                        $item["student_name"],
                                                        0,
                                                        1
                                                    )
                                                )
                                            ) ?>
                                        </div>

                                    <?php endif; ?>


                                    <div>

                                        <div class="student-name">
                                            <?= e($item["student_name"]) ?>
                                        </div>

                                        <div class="student-id">
                                            ID:
                                            <?= e($item["student_code"]) ?>
                                        </div>

                                    </div>

                                </div>

                            </td>


                            <!-- Academic Year -->

                            <td>

                                <strong>
                                    <?= e($item["from_year"]) ?>
                                </strong>

                                →

                                <strong>
                                    <?= e($item["to_year"]) ?>
                                </strong>

                            </td>


                            <!-- Class -->

                            <td>

                                <?= e($item["from_class"]) ?>

                                <?php if (!empty($item["from_section"])): ?>

                                    <small>
                                        (<?= e($item["from_section"]) ?>)
                                    </small>

                                <?php endif; ?>

                                <br>

                                <span class="arrow">
                                    ↓
                                </span>

                                <br>

                                <strong>
                                    <?= e($item["to_class"]) ?>
                                </strong>

                                <?php if (!empty($item["to_section"])): ?>

                                    <small>
                                        (<?= e($item["to_section"]) ?>)
                                    </small>

                                <?php endif; ?>

                            </td>


                            <!-- Roll -->

                            <td>

                                <div class="roll-box">

                                    <span class="old-roll">
                                        <?= $item["old_roll"] !== null
                                            ? e($item["old_roll"])
                                            : "—"
                                        ?>
                                    </span>

                                    <span class="arrow">
                                        →
                                    </span>

                                    <span class="new-roll">
                                        <?= $item["new_roll"] !== null
                                            ? e($item["new_roll"])
                                            : "—"
                                        ?>
                                    </span>

                                </div>

                            </td>


                            <!-- Merit -->

                            <td>

                                <?php if ($item["merit_position"] !== null): ?>

                                    <strong>
                                        #<?= e($item["merit_position"]) ?>
                                    </strong>

                                <?php else: ?>

                                    —

                                <?php endif; ?>

                            </td>


                            <!-- Result -->

                            <td>

                                <?php if ($item["result_status"]): ?>

                                    <span
                                        class="badge
                                        <?= $item["result_status"] === "pass"
                                            ? "success"
                                            : "danger"
                                        ?>"
                                    >

                                        <?= e(
                                            resultLabel(
                                                $item["result_status"]
                                            )
                                        ) ?>

                                    </span>

                                    <br>

                                    <?php if ($item["percentage"] !== null): ?>

                                        <small>
                                            <?= number_format(
                                                (float)$item["percentage"],
                                                2
                                            ) ?>%
                                        </small>

                                    <?php endif; ?>

                                    <?php if ($item["gpa"] !== null): ?>

                                        <small>
                                            | GPA
                                            <?= number_format(
                                                (float)$item["gpa"],
                                                2
                                            ) ?>
                                        </small>

                                    <?php endif; ?>

                                <?php else: ?>

                                    —

                                <?php endif; ?>

                            </td>


                            <!-- Exam -->

                            <td>

                                <?= !empty($item["exam_name"])
                                    ? e($item["exam_name"])
                                    : "—"
                                ?>

                            </td>


                            <!-- Promotion Status -->

                            <td>

                                <span
                                    class="badge
                                    <?= e(
                                        statusClass(
                                            $item["status"]
                                        )
                                    ) ?>"
                                >

                                    <?= e(
                                        statusLabel(
                                            $item["status"]
                                        )
                                    ) ?>

                                </span>

                            </td>


                            <!-- Promoted By -->

                            <td>

                                <?= !empty($item["promoted_by_name"])
                                    ? e($item["promoted_by_name"])
                                    : "System"
                                ?>

                            </td>


                            <!-- Date -->

                            <td>

                                <?= !empty($item["created_at"])
                                    ? date(
                                        "d M Y",
                                        strtotime(
                                            $item["created_at"]
                                        )
                                    )
                                    : "—"
                                ?>

                                <br>

                                <small>
                                    <?= !empty($item["created_at"])
                                        ? date(
                                            "h:i A",
                                            strtotime(
                                                $item["created_at"]
                                            )
                                        )
                                        : ""
                                    ?>
                                </small>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="empty">

                    <div class="empty-icon">
                        📚
                    </div>

                    <h3>
                        No Promotion History Found
                    </h3>

                    <p>
                        কোনো Promotion History এখনো পাওয়া যায়নি।
                    </p>

                </div>

            <?php endif; ?>

        </div>

    </div>

</div>

</body>
</html>
```
