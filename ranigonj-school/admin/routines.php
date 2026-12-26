<?php

session_start();

require_once "../config/database.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

function e($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}


/*
|--------------------------------------------------------------------------
| Delete Routine
|--------------------------------------------------------------------------
*/

if (isset($_GET["delete"])) {

    $id = (int)$_GET["delete"];

    if ($id > 0) {

        $stmt = $pdo->prepare("
            DELETE FROM routines
            WHERE id = ?
        ");

        $stmt->execute([$id]);
    }

    header("Location: routines.php?success=deleted");
    exit;
}


/*
|--------------------------------------------------------------------------
| Toggle Status
|--------------------------------------------------------------------------
*/

if (isset($_GET["toggle"])) {

    $id = (int)$_GET["toggle"];

    if ($id > 0) {

        $stmt = $pdo->prepare("
            UPDATE routines

            SET status =
                CASE
                    WHEN status = 'active'
                    THEN 'inactive'
                    ELSE 'active'
                END

            WHERE id = ?
        ");

        $stmt->execute([$id]);
    }

    header("Location: routines.php?success=toggled");
    exit;
}


/*
|--------------------------------------------------------------------------
| Search
|--------------------------------------------------------------------------
*/

$search = trim($_GET["search"] ?? "");

$classFilter = (int)($_GET["class_id"] ?? 0);

$sectionFilter = (int)($_GET["section_id"] ?? 0);

$yearFilter = (int)($_GET["academic_year_id"] ?? 0);


/*
|--------------------------------------------------------------------------
| Routine Query
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT

        r.id,
        r.day_of_week,
        r.period_number,
        r.start_time,
        r.end_time,
        r.room,
        r.status,

        c.name AS class_name,

        sec.name AS section_name,

        sub.name AS subject_name,

        t.name AS teacher_name,
        t.teacher_id AS teacher_code,

        ay.year AS academic_year

    FROM routines r

    INNER JOIN classes c
        ON c.id = r.class_id

    LEFT JOIN sections sec
        ON sec.id = r.section_id

    INNER JOIN subjects sub
        ON sub.id = r.subject_id

    LEFT JOIN teachers t
        ON t.id = r.teacher_id

    INNER JOIN academic_years ay
        ON ay.id = r.academic_year_id

    WHERE 1=1
";


$params = [];


/*
|--------------------------------------------------------------------------
| Search Filter
|--------------------------------------------------------------------------
*/

if ($search !== "") {

    $sql .= "
        AND (
            c.name LIKE ?
            OR sec.name LIKE ?
            OR sub.name LIKE ?
            OR t.name LIKE ?
            OR t.teacher_id LIKE ?
            OR r.room LIKE ?
        )
    ";

    $searchValue = "%" . $search . "%";

    $params[] = $searchValue;
    $params[] = $searchValue;
    $params[] = $searchValue;
    $params[] = $searchValue;
    $params[] = $searchValue;
    $params[] = $searchValue;
}


/*
|--------------------------------------------------------------------------
| Class Filter
|--------------------------------------------------------------------------
*/

if ($classFilter > 0) {

    $sql .= "
        AND r.class_id = ?
    ";

    $params[] = $classFilter;
}


/*
|--------------------------------------------------------------------------
| Section Filter
|--------------------------------------------------------------------------
*/

if ($sectionFilter > 0) {

    $sql .= "
        AND r.section_id = ?
    ";

    $params[] = $sectionFilter;
}


/*
|--------------------------------------------------------------------------
| Academic Year Filter
|--------------------------------------------------------------------------
*/

if ($yearFilter > 0) {

    $sql .= "
        AND r.academic_year_id = ?
    ";

    $params[] = $yearFilter;
}


/*
|--------------------------------------------------------------------------
| Order
|--------------------------------------------------------------------------
*/

$sql .= "
    ORDER BY
        ay.year DESC,
        c.id ASC,

        CASE r.day_of_week
            WHEN 'saturday' THEN 1
            WHEN 'sunday' THEN 2
            WHEN 'monday' THEN 3
            WHEN 'tuesday' THEN 4
            WHEN 'wednesday' THEN 5
            WHEN 'thursday' THEN 6
            WHEN 'friday' THEN 7
        END,

        r.period_number ASC
";


$stmt = $pdo->prepare($sql);

$stmt->execute($params);

$routines = $stmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| Classes
|--------------------------------------------------------------------------
*/

$classesStmt = $pdo->query("
    SELECT
        id,
        name

    FROM classes

    ORDER BY id ASC
");

$classes = $classesStmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| Sections
|--------------------------------------------------------------------------
*/

$sectionsStmt = $pdo->query("
    SELECT
        id,
        class_id,
        name

    FROM sections

    ORDER BY class_id ASC, name ASC
");

$sections = $sectionsStmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| Academic Years
|--------------------------------------------------------------------------
*/

$yearsStmt = $pdo->query("
    SELECT
        id,
        year

    FROM academic_years

    ORDER BY year DESC
");

$academicYears = $yearsStmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| Success Message
|--------------------------------------------------------------------------
*/

$success = $_GET["success"] ?? "";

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
    Routine Management | Ranigonj High School
</title>


<style>

* {
    box-sizing: border-box;
}

body {

    margin: 0;

    font-family:
        Arial,
        "Noto Sans Bengali",
        sans-serif;

    background:
        linear-gradient(
            135deg,
            #eefbf5,
            #f4f7fb
        );

    color: #17202a;
}


/* HEADER */

.header {

    background:
        linear-gradient(
            135deg,
            #087f5b,
            #056344
        );

    color: white;

    padding: 18px 25px;

    display: flex;

    align-items: center;

    justify-content: space-between;

    gap: 15px;

    box-shadow:
        0 4px 15px rgba(0,0,0,.12);
}

.header-title {

    font-size: 19px;

    font-weight: bold;
}

.header-subtitle {

    font-size: 12px;

    opacity: .85;

    margin-top: 3px;
}


/* CONTAINER */

.container {

    max-width: 1450px;

    margin: auto;

    padding: 28px 20px;
}


/* PAGE TOP */

.page-top {

    display: flex;

    justify-content: space-between;

    align-items: center;

    gap: 15px;

    margin-bottom: 20px;
}

.page-title h1 {

    margin: 0;

    font-size: 28px;

    color: #087f5b;
}

.page-title p {

    margin: 5px 0 0;

    color: #6c757d;

    font-size: 13px;
}


/* ADD BUTTON */

.add-btn {

    display: inline-block;

    text-decoration: none;

    background:
        linear-gradient(
            135deg,
            #087f5b,
            #099268
        );

    color: white;

    padding: 12px 18px;

    border-radius: 9px;

    font-weight: bold;

    font-size: 14px;

    box-shadow:
        0 5px 15px rgba(8,127,91,.18);
}


/* ALERT */

.alert {

    padding: 13px 16px;

    border-radius: 10px;

    margin-bottom: 18px;

    font-size: 14px;

    font-weight: bold;
}

.success {

    background: #d3f9d8;

    color: #2b8a3e;

    border: 1px solid #b2e2b8;
}


/* FILTER CARD */

.filter-card {

    background: white;

    padding: 18px;

    border-radius: 15px;

    box-shadow:
        0 6px 25px rgba(0,0,0,.06);

    margin-bottom: 20px;
}

.filter-form {

    display: grid;

    grid-template-columns:
        2fr 1fr 1fr 1fr auto;

    gap: 10px;

    align-items: end;
}

.form-group {

    display: flex;

    flex-direction: column;

    gap: 6px;
}

.form-group label {

    font-size: 12px;

    font-weight: bold;

    color: #495057;
}

input,
select {

    width: 100%;

    padding: 11px 12px;

    border: 1px solid #d8dee3;

    border-radius: 8px;

    background: white;

    font-size: 13px;

    outline: none;
}

input:focus,
select:focus {

    border-color: #087f5b;

    box-shadow:
        0 0 0 3px rgba(8,127,91,.08);
}

.filter-btn {

    border: none;

    background: #087f5b;

    color: white;

    padding: 11px 17px;

    border-radius: 8px;

    cursor: pointer;

    font-weight: bold;
}

.reset-btn {

    display: inline-block;

    margin-top: 8px;

    font-size: 12px;

    color: #087f5b;

    text-decoration: none;
}


/* TABLE CARD */

.table-card {

    background: white;

    border-radius: 16px;

    box-shadow:
        0 7px 30px rgba(0,0,0,.07);

    overflow: hidden;
}

.table-wrap {

    width: 100%;

    overflow-x: auto;
}

table {

    width: 100%;

    min-width: 1050px;

    border-collapse: collapse;
}

thead {

    background: #087f5b;

    color: white;
}

th {

    padding: 13px 10px;

    text-align: left;

    font-size: 12px;

    white-space: nowrap;
}

td {

    padding: 13px 10px;

    border-bottom: 1px solid #edf0f2;

    font-size: 13px;

    vertical-align: middle;
}

tbody tr:hover {

    background: #f8fffc;
}


/* DAY */

.day {

    font-weight: bold;

    color: #087f5b;
}

.period {

    display: inline-block;

    background: #e6fcf5;

    color: #087f5b;

    padding: 5px 9px;

    border-radius: 6px;

    font-weight: bold;

    font-size: 11px;
}


/* SUBJECT */

.subject {

    font-weight: bold;
}

.teacher {

    color: #495057;

    font-size: 12px;

    margin-top: 3px;
}

.teacher-code {

    color: #868e96;

    font-size: 11px;
}


/* STATUS */

.status {

    display: inline-block;

    padding: 5px 9px;

    border-radius: 20px;

    font-size: 10px;

    font-weight: bold;
}

.active {

    background: #d3f9d8;

    color: #2b8a3e;
}

.inactive {

    background: #ffe3e3;

    color: #c92a2a;
}


/* ACTIONS */

.actions {

    display: flex;

    gap: 6px;

    flex-wrap: wrap;
}

.action {

    text-decoration: none;

    padding: 7px 9px;

    border-radius: 6px;

    font-size: 11px;

    font-weight: bold;
}

.edit {

    background: #e7f5ff;

    color: #1971c2;
}

.toggle {

    background: #fff3bf;

    color: #e67700;
}

.delete {

    background: #ffe3e3;

    color: #c92a2a;
}


/* EMPTY */

.empty {

    padding: 55px 20px;

    text-align: center;

    color: #868e96;
}

.empty-icon {

    font-size: 42px;

    margin-bottom: 10px;
}

.empty h3 {

    margin: 0 0 7px;

    color: #495057;
}

.empty p {

    margin: 0;

    font-size: 13px;
}


/* FOOTER INFO */

.info {

    padding: 13px 16px;

    border-top: 1px solid #edf0f2;

    color: #868e96;

    font-size: 12px;
}


/* MOBILE */

@media(max-width:900px) {

    .filter-form {

        grid-template-columns:
            1fr 1fr;
    }

    .search-box {

        grid-column: 1 / -1;
    }
}


@media(max-width:650px) {

    .container {

        padding: 18px 12px;
    }

    .header {

        padding: 15px;
    }

    .page-top {

        flex-direction: column;

        align-items: stretch;
    }

    .add-btn {

        text-align: center;
    }

    .filter-form {

        grid-template-columns: 1fr;
    }

    .search-box {

        grid-column: auto;
    }

    .page-title h1 {

        font-size: 23px;
    }
}

</style>

</head>


<body>


<header class="header">

<div>

<div class="header-title">

🏫 Ranigonj High School

</div>

<div class="header-subtitle">

Admin Panel • Routine Management

</div>

</div>

</header>


<div class="container">


<!-- PAGE TOP -->

<div class="page-top">

<div class="page-title">

<h1>
    📅 Class Routine
</h1>

<p>
    Class-এর দৈনিক Routine পরিচালনা করুন।
</p>

</div>


<a
    href="routine_add.php"
    class="add-btn"
>

➕ নতুন Routine

</a>

</div>


<!-- SUCCESS -->

<?php if ($success === "deleted"): ?>

<div class="alert success">

✅ Routine সফলভাবে Delete হয়েছে।

</div>

<?php elseif ($success === "toggled"): ?>

<div class="alert success">

✅ Routine Status পরিবর্তন হয়েছে।

</div>

<?php elseif ($success === "added"): ?>

<div class="alert success">

✅ নতুন Routine সফলভাবে যোগ হয়েছে।

</div>

<?php elseif ($success === "updated"): ?>

<div class="alert success">

✅ Routine সফলভাবে Update হয়েছে।

</div>

<?php endif; ?>


<!-- FILTER -->

<div class="filter-card">

<form
    method="GET"
    class="filter-form"
>


<div class="form-group search-box">

<label>
    🔎 Search
</label>

<input
    type="text"
    name="search"
    value="<?= e($search) ?>"
    placeholder="Subject, Teacher, Class, Room..."
>

</div>


<div class="form-group">

<label>
    🏫 Class
</label>

<select
    name="class_id"
    id="class_id"
>

<option value="">
    All Classes
</option>

<?php foreach ($classes as $class): ?>

<option
    value="<?= (int)$class["id"] ?>"

    <?= $classFilter === (int)$class["id"]
        ? "selected"
        : "" ?>
>

<?= e($class["name"]) ?>

</option>

<?php endforeach; ?>

</select>

</div>


<div class="form-group">

<label>
    🏷️ Section
</label>

<select
    name="section_id"
    id="section_id"
>

<option value="">
    All Sections
</option>

<?php foreach ($sections as $section): ?>

<option
    value="<?= (int)$section["id"] ?>"

    data-class-id="<?= (int)$section["class_id"] ?>"

    <?= $sectionFilter === (int)$section["id"]
        ? "selected"
        : "" ?>
>

<?= e($section["name"]) ?>

</option>

<?php endforeach; ?>

</select>

</div>


<div class="form-group">

<label>
    📅 Academic Year
</label>

<select
    name="academic_year_id"
>

<option value="">
    All Years
</option>

<?php foreach ($academicYears as $year): ?>

<option
    value="<?= (int)$year["id"] ?>"

    <?= $yearFilter === (int)$year["id"]
        ? "selected"
        : "" ?>
>

<?= e($year["year"]) ?>

</option>

<?php endforeach; ?>

</select>

</div>


<div>

<button
    type="submit"
    class="filter-btn"
>

🔎 Filter

</button>

</div>


</form>


<?php if (
    $search !== "" ||
    $classFilter > 0 ||
    $sectionFilter > 0 ||
    $yearFilter > 0
): ?>

<a
    href="routines.php"
    class="reset-btn"
>

✕ Clear Filters

</a>

<?php endif; ?>


</div>


<!-- TABLE -->

<div class="table-card">


<?php if (count($routines) > 0): ?>


<div class="table-wrap">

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
    Day
</th>

<th>
    Period
</th>

<th>
    Time
</th>

<th>
    Subject
</th>

<th>
    Teacher
</th>

<th>
    Room
</th>

<th>
    Status
</th>

<th>
    Action
</th>

</tr>

</thead>


<tbody>


<?php foreach ($routines as $index => $routine): ?>


<?php

$days = [

    "saturday" => "শনিবার",
    "sunday" => "রবিবার",
    "monday" => "সোমবার",
    "tuesday" => "মঙ্গলবার",
    "wednesday" => "বুধবার",
    "thursday" => "বৃহস্পতিবার",
    "friday" => "শুক্রবার"

];

$dayName =
    $days[$routine["day_of_week"]]
    ?? $routine["day_of_week"];


$startTime = !empty($routine["start_time"])
    ? date(
        "h:i A",
        strtotime($routine["start_time"])
    )
    : "—";


$endTime = !empty($routine["end_time"])
    ? date(
        "h:i A",
        strtotime($routine["end_time"])
    )
    : "—";

?>


<tr>


<td>

<?= $index + 1 ?>

</td>


<td>

<?= e($routine["academic_year"]) ?>

</td>


<td>

<strong>
    <?= e($routine["class_name"]) ?>
</strong>

</td>


<td>

<?= e(
    $routine["section_name"]
    ?? "All Sections"
) ?>

</td>


<td>

<div class="day">

<?= e($dayName) ?>

</div>

</td>


<td>

<span class="period">

Period
<?= (int)$routine["period_number"] ?>

</span>

</td>


<td>

<?= e($startTime) ?>

<br>

<span style="color:#868e96;">
    ↓
</span>

<br>

<?= e($endTime) ?>

</td>


<td>

<div class="subject">

<?= e($routine["subject_name"]) ?>

</div>

</td>


<td>

<?php if (!empty($routine["teacher_name"])): ?>

<div class="teacher">

<?= e($routine["teacher_name"]) ?>

</div>

<?php if (!empty($routine["teacher_code"])): ?>

<div class="teacher-code">

ID:
<?= e($routine["teacher_code"]) ?>

</div>

<?php endif; ?>

<?php else: ?>

<span style="color:#adb5bd;">
    Not Assigned
</span>

<?php endif; ?>

</td>


<td>

<?= !empty($routine["room"])
    ? e($routine["room"])
    : "—"
?>

</td>


<td>

<?php if ($routine["status"] === "active"): ?>

<span class="status active">

Active

</span>

<?php else: ?>

<span class="status inactive">

Inactive

</span>

<?php endif; ?>

</td>


<td>

<div class="actions">


<a
    href="routine_edit.php?id=<?= (int)$routine["id"] ?>"
    class="action edit"
>

✏️ Edit

</a>


<a
    href="routines.php?toggle=<?= (int)$routine["id"] ?>"
    class="action toggle"
>

🔄 Toggle

</a>


<a
    href="routines.php?delete=<?= (int)$routine["id"] ?>"
    class="action delete"
    onclick="return confirm('আপনি কি এই Routine Delete করতে চান?');"
>

🗑️ Delete

</a>


</div>

</td>


</tr>


<?php endforeach; ?>


</tbody>

</table>

</div>


<div class="info">

📊 মোট
<strong><?= count($routines) ?></strong>
টি Routine পাওয়া গেছে।

</div>


<?php else: ?>


<div class="empty">

<div class="empty-icon">
    📅
</div>

<h3>
    কোনো Routine পাওয়া যায়নি
</h3>

<p>
    নতুন Routine যোগ করতে উপরের
    <strong>➕ নতুন Routine</strong>
    বাটনে ক্লিক করুন।
</p>

</div>


<?php endif; ?>


</div>


</div>


<script>

/*
|--------------------------------------------------------------------------
| Section Filter
|--------------------------------------------------------------------------
*/

const classSelect =
    document.getElementById("class_id");

const sectionSelect =
    document.getElementById("section_id");


function filterSections() {

    const classId =
        classSelect.value;


    Array.from(
        sectionSelect.options
    ).forEach(function(option) {

        if (option.value === "") {

            option.hidden = false;

            return;
        }


        option.hidden =
            option.dataset.classId !== classId;

    });


    const selected =
        sectionSelect.options[
            sectionSelect.selectedIndex
        ];


    if (
        selected &&
        selected.hidden
    ) {

        sectionSelect.value = "";

    }

}


classSelect.addEventListener(
    "change",
    filterSections
);


filterSections();

</script>


</body>

</html>