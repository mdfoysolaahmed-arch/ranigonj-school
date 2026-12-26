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
   HELPER
========================= */
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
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
$school_address = $settings["school_address"] ?? "";
$school_phone = $settings["school_phone"] ?? "";
$school_email = $settings["school_email"] ?? "";
$school_logo = $settings["school_logo"] ?? "";

/* =========================
   FILTERS
========================= */
$year_id = (int)($_GET["year"] ?? 0);
$class_id = (int)($_GET["class"] ?? 0);
$section_id = (int)($_GET["section"] ?? 0);

/* =========================
   YEARS
========================= */
$years = $pdo->query("
    SELECT id, year, name
    FROM academic_years
    ORDER BY year DESC
")->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   CLASSES
========================= */
$classes = $pdo->query("
    SELECT id, name, sort_order
    FROM classes
    WHERE status = 'active'
    ORDER BY sort_order ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   SECTIONS
========================= */
$sections = $pdo->query("
    SELECT id, name, class_id
    FROM sections
    WHERE status = 'active'
    ORDER BY class_id ASC, name ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   DATA
========================= */
$students = [];
$selected_year = null;
$selected_class = null;
$selected_section = null;

if ($year_id > 0 && $class_id > 0) {

    /* Selected Year */
    $stmt = $pdo->prepare("
        SELECT id, year, name
        FROM academic_years
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$year_id]);

    $selected_year = $stmt->fetch(PDO::FETCH_ASSOC);

    /* Selected Class */
    $stmt = $pdo->prepare("
        SELECT id, name, sort_order
        FROM classes
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$class_id]);

    $selected_class = $stmt->fetch(PDO::FETCH_ASSOC);

    /* Selected Section */
    if ($section_id > 0) {

        $stmt = $pdo->prepare("
            SELECT id, name, class_id
            FROM sections
            WHERE id = ?
              AND class_id = ?
            LIMIT 1
        ");

        $stmt->execute([
            $section_id,
            $class_id
        ]);

        $selected_section = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /*
     * IMPORTANT:
     * We take students from PROMOTIONS table.
     * Therefore this report only shows students
     * who actually have a promotion record.
     */

    $where = [
        "p.to_academic_year_id = ?",
        "p.to_class_id = ?",
        "p.status = 'promoted'"
    ];

    $params = [
        $year_id,
        $class_id
    ];

    if ($section_id > 0) {

        $where[] = "p.to_section_id = ?";
        $params[] = $section_id;
    }

    $where_sql = implode(" AND ", $where);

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
            s.mother_name,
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

            e.name AS exam_name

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

        WHERE $where_sql

        ORDER BY
            p.new_roll ASC,
            p.merit_position ASC,
            s.name ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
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
    Promotion Merit List |
    <?= e($school_name) ?>
</title>

<style>

*{
    box-sizing:border-box;
}

body{
    margin:0;

    font-family:
        Arial,
        "Noto Sans Bengali",
        "SolaimanLipi",
        sans-serif;

    background:#eef2f7;

    color:#111827;
}

/* =========================
   CONTROL PANEL
========================= */

.controls{

    max-width:1200px;

    margin:25px auto;

    padding:22px;

    background:#fff;

    border-radius:16px;

    box-shadow:
        0 8px 30px
        rgba(15,23,42,.08);
}

.controls h2{
    margin:0 0 18px;

    font-size:22px;
}

.filters{

    display:grid;

    grid-template-columns:
        repeat(3,1fr);

    gap:15px;
}

.field{
    display:flex;
    flex-direction:column;

    gap:7px;
}

.field label{
    font-size:13px;

    font-weight:700;

    color:#475569;
}

.field select{

    height:44px;

    border:1px solid #d7dee9;

    border-radius:9px;

    padding:0 12px;

    font-size:14px;

    background:#fff;

    outline:none;
}

.field select:focus{
    border-color:#2563eb;
}

.actions{

    margin-top:16px;

    display:flex;

    gap:10px;

    flex-wrap:wrap;
}

.btn{

    border:0;

    border-radius:9px;

    padding:11px 18px;

    font-weight:700;

    cursor:pointer;

    text-decoration:none;

    display:inline-block;
}

.btn-primary{
    background:#2563eb;
    color:#fff;
}

.btn-primary:hover{
    background:#1d4ed8;
}

.btn-print{
    background:#059669;
    color:#fff;
}

.btn-print:hover{
    background:#047857;
}

.btn-back{
    background:#e2e8f0;
    color:#334155;
}

/* =========================
   PAPER
========================= */

.paper{

    width:210mm;

    min-height:297mm;

    background:#fff;

    margin:30px auto;

    padding:15mm;

    box-shadow:
        0 8px 35px
        rgba(15,23,42,.12);
}

/* =========================
   SCHOOL HEADER
========================= */

.school-header{

    text-align:center;

    border-bottom:
        2px solid #111827;

    padding-bottom:12px;

    margin-bottom:14px;

    position:relative;
}

.school-logo{

    width:75px;
    height:75px;

    object-fit:contain;

    position:absolute;

    left:0;
    top:0;
}

.school-name{

    font-size:25px;

    font-weight:800;

    margin-bottom:5px;
}

.school-address{

    font-size:13px;

    color:#475569;

    margin-bottom:3px;
}

.school-contact{

    font-size:12px;

    color:#64748b;
}

.report-title{

    margin-top:14px;

    font-size:20px;

    font-weight:800;

    text-transform:uppercase;
}

.report-subtitle{

    margin-top:5px;

    font-size:14px;

    color:#475569;
}

/* =========================
   CLASS INFO
========================= */

.class-info{

    display:grid;

    grid-template-columns:
        repeat(4,1fr);

    border:1px solid #cbd5e1;

    margin:15px 0;

}

.info-box{

    padding:9px 10px;

    border-right:
        1px solid #cbd5e1;

}

.info-box:last-child{
    border-right:0;
}

.info-label{

    font-size:10px;

    color:#64748b;

    margin-bottom:3px;
}

.info-value{

    font-size:13px;

    font-weight:800;
}

/* =========================
   TABLE
========================= */

table{

    width:100%;

    border-collapse:collapse;

    font-size:11px;
}

th{

    background:#e5e7eb;

    border:
        1px solid #94a3b8;

    padding:7px 5px;

    text-align:center;

    font-weight:800;
}

td{

    border:
        1px solid #cbd5e1;

    padding:7px 5px;

    vertical-align:middle;
}

td.center,
th.center{
    text-align:center;
}

.student-name{
    font-weight:700;
}

.student-id{
    color:#64748b;

    font-size:9px;

    margin-top:2px;
}

.merit{
    font-weight:800;

    color:#1d4ed8;
}

.new-roll{

    font-size:13px;

    font-weight:900;
}

.result-pass{

    color:#15803d;

    font-weight:800;
}

.gpa{

    font-weight:800;
}

/* =========================
   FOOTER
========================= */

.report-footer{

    margin-top:35px;

    display:flex;

    justify-content:space-between;

    align-items:flex-end;
}

.signature{

    width:190px;

    text-align:center;

    padding-top:35px;

    border-top:1px solid #334155;

    font-size:12px;
}

.generated{

    text-align:right;

    font-size:10px;

    color:#64748b;
}

/* =========================
   EMPTY
========================= */

.empty{

    max-width:700px;

    margin:80px auto;

    background:#fff;

    padding:40px;

    border-radius:15px;

    text-align:center;

    box-shadow:
        0 8px 30px
        rgba(15,23,42,.08);
}

.empty h2{
    margin-bottom:8px;
}

.empty p{
    color:#64748b;
}

/* =========================
   PRINT
========================= */

@media print{

    @page{

        size:A4 portrait;

        margin:0;
    }

    body{

        background:#fff;
    }

    .controls{

        display:none !important;
    }

    .paper{

        width:210mm;

        min-height:297mm;

        margin:0;

        padding:15mm;

        box-shadow:none;
    }

}

/* =========================
   MOBILE
========================= */

@media(max-width:800px){

    .filters{

        grid-template-columns:1fr;
    }

    .paper{

        width:100%;

        min-height:auto;

        margin:15px 0;

        padding:15px;

        overflow-x:auto;
    }

    .school-logo{

        position:static;

        margin-bottom:8px;
    }

    .class-info{

        grid-template-columns:
            repeat(2,1fr);
    }

    .info-box:nth-child(2){
        border-right:0;
    }

    .info-box:nth-child(-n+2){
        border-bottom:
            1px solid #cbd5e1;
    }

    table{

        min-width:850px;
    }

}

</style>

</head>

<body>

<!-- =========================
     CONTROL PANEL
========================= -->

<div class="controls">

    <h2>
        📄 Promotion & Merit PDF
    </h2>

    <form method="GET">

        <div class="filters">

            <!-- YEAR -->

            <div class="field">

                <label>
                    Academic Year
                </label>

                <select name="year" required>

                    <option value="0">
                        Select Academic Year
                    </option>

                    <?php foreach ($years as $year): ?>

                        <option
                            value="<?= (int)$year["id"] ?>"
                            <?= $year_id === (int)$year["id"]
                                ? "selected"
                                : ""
                            ?>
                        >

                            <?= e($year["year"]) ?>

                            <?php if (!empty($year["name"])): ?>

                                — <?= e($year["name"]) ?>

                            <?php endif; ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <!-- CLASS -->

            <div class="field">

                <label>
                    Class
                </label>

                <select name="class" required>

                    <option value="0">
                        Select Class
                    </option>

                    <?php foreach ($classes as $class): ?>

                        <option
                            value="<?= (int)$class["id"] ?>"
                            <?= $class_id === (int)$class["id"]
                                ? "selected"
                                : ""
                            ?>
                        >

                            <?= e($class["name"]) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <!-- SECTION -->

            <div class="field">

                <label>
                    Section
                </label>

                <select name="section">

                    <option value="0">
                        All Sections
                    </option>

                    <?php foreach ($sections as $section): ?>

                        <?php
                        if (
                            $class_id > 0 &&
                            (int)$section["class_id"] !== $class_id
                        ) {
                            continue;
                        }
                        ?>

                        <option
                            value="<?= (int)$section["id"] ?>"
                            <?= $section_id === (int)$section["id"]
                                ? "selected"
                                : ""
                            ?>
                        >

                            <?= e($section["name"]) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

        </div>


        <div class="actions">

            <button
                type="submit"
                class="btn btn-primary"
            >
                🔎 Generate List
            </button>


            <?php if (!empty($students)): ?>

                <button
                    type="button"
                    class="btn btn-print"
                    onclick="window.print()"
                >
                    🖨️ Print / Save PDF
                </button>

            <?php endif; ?>


            <a
                href="promotions.php"
                class="btn btn-back"
            >
                ← Promotion Management
            </a>

        </div>

    </form>

</div>


<?php if (
    $year_id > 0 &&
    $class_id > 0 &&
    empty($students)
): ?>

    <div class="empty">

        <h2>
            📚 No Promoted Students Found
        </h2>

        <p>
            এই Academic Year ও Class-এর জন্য
            কোনো promoted student পাওয়া যায়নি।
        </p>

    </div>

<?php elseif (!empty($students)): ?>


<!-- =========================
     PRINT PAPER
========================= -->

<div class="paper">

    <!-- SCHOOL HEADER -->

    <div class="school-header">

        <?php if (!empty($school_logo)): ?>

            <img
                src="../uploads/settings/<?= e($school_logo) ?>"
                class="school-logo"
                alt="School Logo"
            >

        <?php endif; ?>


        <div class="school-name">
            <?= e($school_name) ?>
        </div>


        <?php if ($school_address): ?>

            <div class="school-address">
                <?= e($school_address) ?>
            </div>

        <?php endif; ?>


        <?php if ($school_phone || $school_email): ?>

            <div class="school-contact">

                <?php if ($school_phone): ?>

                    ☎ <?= e($school_phone) ?>

                <?php endif; ?>


                <?php if ($school_phone && $school_email): ?>

                    &nbsp; | &nbsp;

                <?php endif; ?>


                <?php if ($school_email): ?>

                    ✉ <?= e($school_email) ?>

                <?php endif; ?>

            </div>

        <?php endif; ?>


        <div class="report-title">

            PROMOTION & MERIT LIST

        </div>


        <div class="report-subtitle">

            Academic Year
            <?= e($selected_year["year"] ?? "") ?>

        </div>

    </div>


    <!-- CLASS INFORMATION -->

    <div class="class-info">

        <div class="info-box">

            <div class="info-label">
                Academic Year
            </div>

            <div class="info-value">
                <?= e($selected_year["year"] ?? "") ?>
            </div>

        </div>


        <div class="info-box">

            <div class="info-label">
                Class
            </div>

            <div class="info-value">
                <?= e($selected_class["name"] ?? "") ?>
            </div>

        </div>


        <div class="info-box">

            <div class="info-label">
                Section
            </div>

            <div class="info-value">

                <?= $selected_section
                    ? e($selected_section["name"])
                    : "All Sections"
                ?>

            </div>

        </div>


        <div class="info-box">

            <div class="info-label">
                Total Students
            </div>

            <div class="info-value">
                <?= count($students) ?>
            </div>

        </div>

    </div>


    <!-- STUDENT TABLE -->

    <table>

        <thead>

            <tr>

                <th class="center">
                    New Roll
                </th>

                <th>
                    Student
                </th>

                <th class="center">
                    Previous
                    Roll
                </th>

                <th class="center">
                    Previous
                    Class
                </th>

                <th class="center">
                    Merit
                </th>

                <th class="center">
                    Obtained
                </th>

                <th class="center">
                    Percentage
                </th>

                <th class="center">
                    GPA
                </th>

                <th class="center">
                    Grade
                </th>

                <th class="center">
                    Result
                </th>

            </tr>

        </thead>


        <tbody>

        <?php foreach ($students as $student): ?>

            <tr>

                <!-- NEW ROLL -->

                <td class="center">

                    <span class="new-roll">

                        <?= $student["new_roll"] !== null
                            ? e($student["new_roll"])
                            : "—"
                        ?>

                    </span>

                </td>


                <!-- STUDENT -->

                <td>

                    <div class="student-name">

                        <?= e($student["student_name"]) ?>

                    </div>

                    <div class="student-id">

                        ID:
                        <?= e($student["student_code"]) ?>

                    </div>

                </td>


                <!-- OLD ROLL -->

                <td class="center">

                    <?= $student["old_roll"] !== null
                        ? e($student["old_roll"])
                        : "—"
                    ?>

                </td>


                <!-- PREVIOUS CLASS -->

                <td class="center">

                    <?= e($student["from_class"]) ?>

                    <?php if (!empty($student["from_section"])): ?>

                        <br>

                        <?= e($student["from_section"]) ?>

                    <?php endif; ?>

                </td>


                <!-- MERIT -->

                <td class="center">

                    <?php if ($student["merit_position"] !== null): ?>

                        <span class="merit">

                            #<?= e(
                                $student["merit_position"]
                            ) ?>

                        </span>

                    <?php else: ?>

                        —

                    <?php endif; ?>

                </td>


                <!-- OBTAINED -->

                <td class="center">

                    <?php if ($student["obtained_marks"] !== null): ?>

                        <?= number_format(
                            (float)$student["obtained_marks"],
                            2
                        ) ?>

                        /

                        <?= number_format(
                            (float)$student["total_marks"],
                            2
                        ) ?>

                    <?php else: ?>

                        —

                    <?php endif; ?>

                </td>


                <!-- PERCENTAGE -->

                <td class="center">

                    <?php if ($student["percentage"] !== null): ?>

                        <?= number_format(
                            (float)$student["percentage"],
                            2
                        ) ?>%

                    <?php else: ?>

                        —

                    <?php endif; ?>

                </td>


                <!-- GPA -->

                <td class="center">

                    <?php if ($student["gpa"] !== null): ?>

                        <span class="gpa">

                            <?= number_format(
                                (float)$student["gpa"],
                                2
                            ) ?>

                        </span>

                    <?php else: ?>

                        —

                    <?php endif; ?>

                </td>


                <!-- GRADE -->

                <td class="center">

                    <?= !empty($student["grade"])
                        ? e($student["grade"])
                        : "—"
                    ?>

                </td>


                <!-- RESULT -->

                <td class="center">

                    <?php if (
                        ($student["result_status"] ?? "")
                        === "pass"
                    ): ?>

                        <span class="result-pass">
                            PASS
                        </span>

                    <?php else: ?>

                        <?= e(
                            strtoupper(
                                $student["result_status"]
                                ?? "N/A"
                            )
                        ) ?>

                    <?php endif; ?>

                </td>

            </tr>

        <?php endforeach; ?>

        </tbody>

    </table>


    <!-- FOOTER -->

    <div class="report-footer">

        <div>

            <div class="signature">
                Class Teacher
            </div>

        </div>


        <div class="generated">

            Generated:
            <?= date("d M Y, h:i A") ?>

        </div>


        <div>

            <div class="signature">
                Head Teacher
            </div>

        </div>

    </div>

</div>


<?php endif; ?>


<script>

/*
 * When Print button is pressed,
 * browser opens print dialog.
 *
 * Select:
 * Destination → Save as PDF
 */

</script>

</body>

</html>