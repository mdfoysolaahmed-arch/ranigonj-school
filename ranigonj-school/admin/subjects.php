<?php

session_start();
require_once "../config/database.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$message = "";
$error = "";

/*
|--------------------------------------------------------------------------
| Delete Subject
|--------------------------------------------------------------------------
*/

if (isset($_GET["delete"])) {

    $id = (int) $_GET["delete"];

    if ($id > 0) {

        $stmt = $pdo->prepare("
            UPDATE subjects
            SET status = 'inactive'
            WHERE id = ?
        ");

        $stmt->execute([$id]);

        header("Location: subjects.php?deleted=1");
        exit;
    }
}


/*
|--------------------------------------------------------------------------
| Success Message
|--------------------------------------------------------------------------
*/

if (isset($_GET["deleted"])) {
    $message = "Subject সফলভাবে সরানো হয়েছে।";
}


/*
|--------------------------------------------------------------------------
| Add Subject
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $classId = (int)($_POST["class_id"] ?? 0);
    $name = trim($_POST["name"] ?? "");
    $code = trim($_POST["code"] ?? "");

    $fullMarks = (int)($_POST["full_marks"] ?? 100);
    $passMarks = (int)($_POST["pass_marks"] ?? 33);

    $hasCq = isset($_POST["has_cq"]) ? 1 : 0;
    $hasMcq = isset($_POST["has_mcq"]) ? 1 : 0;
    $hasPractical = isset($_POST["has_practical"]) ? 1 : 0;


    /*
    |--------------------------------------------------------------------------
    | Validation
    |--------------------------------------------------------------------------
    */

    if ($classId <= 0) {

        $error = "Class নির্বাচন করুন।";

    } elseif ($name === "") {

        $error = "Subject-এর নাম দিন।";

    } elseif ($fullMarks <= 0) {

        $error = "Full Marks সঠিকভাবে দিন।";

    } elseif ($passMarks < 0 || $passMarks > $fullMarks) {

        $error = "Pass Marks সঠিকভাবে দিন।";

    } else {


        /*
        |--------------------------------------------------------------------------
        | Duplicate Check
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT id
            FROM subjects
            WHERE class_id = ?
            AND name = ?
            AND status = 'active'
            LIMIT 1
        ");

        $stmt->execute([
            $classId,
            $name
        ]);

        $exists = $stmt->fetch();


        if ($exists) {

            $error = "এই Class-এর জন্য এই Subject ইতিমধ্যে আছে।";

        } else {


            /*
            |--------------------------------------------------------------------------
            | Insert Subject
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                INSERT INTO subjects
                (
                    class_id,
                    name,
                    code,
                    full_marks,
                    pass_marks,
                    has_cq,
                    has_mcq,
                    has_practical,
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
                    ?,
                    ?,
                    'active',
                    NOW(),
                    NOW()
                )
            ");

            $stmt->execute([
                $classId,
                $name,
                $code,
                $fullMarks,
                $passMarks,
                $hasCq,
                $hasMcq,
                $hasPractical
            ]);


            header("Location: subjects.php?success=1");
            exit;
        }
    }
}


/*
|--------------------------------------------------------------------------
| Success
|--------------------------------------------------------------------------
*/

if (isset($_GET["success"])) {
    $message = "Subject সফলভাবে যোগ হয়েছে।";
}


/*
|--------------------------------------------------------------------------
| Classes
|--------------------------------------------------------------------------
*/

$classes = $pdo->query("
    SELECT
        id,
        name
    FROM classes
    WHERE status = 'active'
    ORDER BY sort_order ASC, id ASC
")->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| Selected Class
|--------------------------------------------------------------------------
*/

$selectedClass = (int)($_GET["class_id"] ?? 0);


/*
|--------------------------------------------------------------------------
| Subject List
|--------------------------------------------------------------------------
*/

if ($selectedClass > 0) {

    $stmt = $pdo->prepare("
        SELECT
            s.*,
            c.name AS class_name
        FROM subjects s
        INNER JOIN classes c
            ON c.id = s.class_id
        WHERE s.status = 'active'
        AND s.class_id = ?
        ORDER BY s.id ASC
    ");

    $stmt->execute([$selectedClass]);

} else {

    $stmt = $pdo->query("
        SELECT
            s.*,
            c.name AS class_name
        FROM subjects s
        INNER JOIN classes c
            ON c.id = s.class_id
        WHERE s.status = 'active'
        ORDER BY c.sort_order ASC, s.id ASC
    ");
}

$subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>

<html lang="bn">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>Subject Management</title>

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

    background: #f4f7fb;

    color: #222;
}


/*
|--------------------------------------------------------------------------
| Header
|--------------------------------------------------------------------------
*/

.header {

    background: #087f5b;

    color: white;

    padding: 18px 25px;

    display: flex;

    justify-content: space-between;

    align-items: center;
}

.header a {

    color: white;

    text-decoration: none;

    background: rgba(0,0,0,.20);

    padding: 9px 14px;

    border-radius: 7px;
}


/*
|--------------------------------------------------------------------------
| Container
|--------------------------------------------------------------------------
*/

.container {

    max-width: 1200px;

    margin: auto;

    padding: 25px;
}


/*
|--------------------------------------------------------------------------
| Top
|--------------------------------------------------------------------------
*/

.top {

    display: flex;

    justify-content: space-between;

    align-items: center;

    margin-bottom: 20px;

    gap: 15px;

    flex-wrap: wrap;
}

.top h2 {

    margin: 0;
}


/*
|--------------------------------------------------------------------------
| Message
|--------------------------------------------------------------------------
*/

.message {

    background: #e7f7ed;

    color: #087f5b;

    padding: 13px;

    border-radius: 8px;

    margin-bottom: 15px;
}

.error {

    background: #ffe8e8;

    color: #c92a2a;

    padding: 13px;

    border-radius: 8px;

    margin-bottom: 15px;
}


/*
|--------------------------------------------------------------------------
| Add Box
|--------------------------------------------------------------------------
*/

.card {

    background: white;

    padding: 22px;

    border-radius: 12px;

    margin-bottom: 20px;

    box-shadow:
        0 3px 15px rgba(0,0,0,.05);
}

.card h3 {

    margin-top: 0;
}


/*
|--------------------------------------------------------------------------
| Form
|--------------------------------------------------------------------------
*/

.form-grid {

    display: grid;

    grid-template-columns:
        repeat(3, 1fr);

    gap: 15px;
}

.form-group label {

    display: block;

    font-size: 13px;

    font-weight: bold;

    margin-bottom: 6px;

    color: #555;
}

.form-group input,
.form-group select {

    width: 100%;

    padding: 11px;

    border: 1px solid #ddd;

    border-radius: 7px;

    font-size: 14px;

    background: white;
}

.form-group input:focus,
.form-group select:focus {

    outline: none;

    border-color: #087f5b;
}


/*
|--------------------------------------------------------------------------
| Checkbox
|--------------------------------------------------------------------------
*/

.checkbox-group {

    display: flex;

    align-items: center;

    gap: 18px;

    margin-top: 20px;

    flex-wrap: wrap;
}

.checkbox-group label {

    display: flex;

    align-items: center;

    gap: 6px;

    font-size: 14px;
}


/*
|--------------------------------------------------------------------------
| Button
|--------------------------------------------------------------------------
*/

.submit-btn {

    margin-top: 20px;

    background: #087f5b;

    color: white;

    border: none;

    padding: 12px 22px;

    border-radius: 7px;

    cursor: pointer;

    font-size: 15px;

    font-weight: bold;
}


/*
|--------------------------------------------------------------------------
| Filter
|--------------------------------------------------------------------------
*/

.filter {

    margin-bottom: 20px;
}

.filter form {

    display: flex;

    gap: 10px;

    align-items: center;

    flex-wrap: wrap;
}

.filter select {

    padding: 10px;

    border: 1px solid #ddd;

    border-radius: 7px;

    min-width: 220px;
}

.filter button {

    padding: 10px 18px;

    background: #087f5b;

    color: white;

    border: none;

    border-radius: 7px;

    cursor: pointer;
}

.all-btn {

    padding: 10px 18px;

    background: #eee;

    color: #333;

    text-decoration: none;

    border-radius: 7px;
}


/*
|--------------------------------------------------------------------------
| Table
|--------------------------------------------------------------------------
*/

.table-box {

    background: white;

    border-radius: 12px;

    overflow-x: auto;

    box-shadow:
        0 3px 15px rgba(0,0,0,.05);
}

table {

    width: 100%;

    border-collapse: collapse;

    min-width: 950px;
}

th,
td {

    padding: 13px;

    border-bottom: 1px solid #eee;

    text-align: left;
}

th {

    background: #f8fafb;

    white-space: nowrap;
}

.code {

    background: #f1f3f5;

    padding: 4px 8px;

    border-radius: 5px;

    font-weight: bold;
}

.badge {

    display: inline-block;

    padding: 4px 8px;

    border-radius: 5px;

    background: #eef8f3;

    color: #087f5b;

    margin: 2px;
}

.delete-btn {

    background: #ffe8e8;

    color: #c92a2a;

    text-decoration: none;

    padding: 7px 10px;

    border-radius: 6px;
}


/*
|--------------------------------------------------------------------------
| Empty
|--------------------------------------------------------------------------
*/

.empty {

    text-align: center;

    padding: 45px;

    color: #777;
}


/*
|--------------------------------------------------------------------------
| Responsive
|--------------------------------------------------------------------------
*/

@media(max-width:800px) {

    .form-grid {

        grid-template-columns: 1fr 1fr;
    }

}

@media(max-width:550px) {

    .container {

        padding: 15px;
    }

    .form-grid {

        grid-template-columns: 1fr;
    }

}

</style>

</head>


<body>


<header class="header">

    <strong>
        🏫 Ranigonj High School
    </strong>

    <a href="dashboard.php">
        ← Dashboard
    </a>

</header>


<div class="container">


<div class="top">

    <h2>
        📚 Subject Management
    </h2>

</div>


<?php if ($message): ?>

<div class="message">

    ✅ <?= htmlspecialchars($message) ?>

</div>

<?php endif; ?>


<?php if ($error): ?>

<div class="error">

    ❌ <?= htmlspecialchars($error) ?>

</div>

<?php endif; ?>


<!--
|--------------------------------------------------------------------------
| Add Subject
|--------------------------------------------------------------------------
-->

<div class="card">

<h3>
    ➕ Add New Subject
</h3>


<form method="POST">


<div class="form-grid">


<!-- Class -->

<div class="form-group">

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

<option value="<?= $class["id"] ?>">

<?= htmlspecialchars($class["name"]) ?>

</option>

<?php endforeach; ?>

</select>

</div>


<!-- Subject Name -->

<div class="form-group">

<label>
    📚 Subject Name
</label>

<input
    type="text"
    name="name"
    placeholder="যেমন: বাংলা"
    required
>

</div>


<!-- Subject Code -->

<div class="form-group">

<label>
    🔢 Subject Code
</label>

<input
    type="text"
    name="code"
    placeholder="যেমন: BAN"
>

</div>


<!-- Full Marks -->

<div class="form-group">

<label>
    📊 Full Marks
</label>

<input
    type="number"
    name="full_marks"
    value="100"
    min="1"
    required
>

</div>


<!-- Pass Marks -->

<div class="form-group">

<label>
    ✅ Pass Marks
</label>

<input
    type="number"
    name="pass_marks"
    value="33"
    min="0"
    required
>

</div>


</div>


<!-- Exam Components -->

<div class="checkbox-group">

    <strong>
        Exam Components:
    </strong>

    <label>

        <input
            type="checkbox"
            name="has_cq"
            value="1"
        >

        CQ

    </label>


    <label>

        <input
            type="checkbox"
            name="has_mcq"
            value="1"
        >

        MCQ

    </label>


    <label>

        <input
            type="checkbox"
            name="has_practical"
            value="1"
        >

        Practical

    </label>

</div>


<button
    type="submit"
    class="submit-btn"
>
    💾 Save Subject
</button>


</form>

</div>


<!--
|--------------------------------------------------------------------------
| Filter
|--------------------------------------------------------------------------
-->

<div class="card filter">

<h3>
    🔎 Subject Filter
</h3>

<form method="GET">

<select name="class_id">

<option value="">
    All Classes
</option>

<?php foreach ($classes as $class): ?>

<option
    value="<?= $class["id"] ?>"
    <?= $selectedClass == $class["id"] ? "selected" : "" ?>
>

<?= htmlspecialchars($class["name"]) ?>

</option>

<?php endforeach; ?>

</select>


<button type="submit">
    🔎 Filter
</button>


<a
    href="subjects.php"
    class="all-btn"
>
    All Subjects
</a>

</form>

</div>


<!--
|--------------------------------------------------------------------------
| Subject List
|--------------------------------------------------------------------------
-->

<div class="table-box">


<?php if (count($subjects) > 0): ?>


<table>

<thead>

<tr>

<th>Class</th>

<th>Subject</th>

<th>Code</th>

<th>Full Marks</th>

<th>Pass Marks</th>

<th>Components</th>

<th>Action</th>

</tr>

</thead>


<tbody>


<?php foreach ($subjects as $subject): ?>


<tr>


<td>

<strong>

<?= htmlspecialchars(
    $subject["class_name"]
) ?>

</strong>

</td>


<td>

<?= htmlspecialchars(
    $subject["name"]
) ?>

</td>


<td>

<?php if (!empty($subject["code"])): ?>

<span class="code">

<?= htmlspecialchars(
    $subject["code"]
) ?>

</span>

<?php else: ?>

—

<?php endif; ?>

</td>


<td>

<?= htmlspecialchars(
    $subject["full_marks"]
) ?>

</td>


<td>

<?= htmlspecialchars(
    $subject["pass_marks"]
) ?>

</td>


<td>


<?php if ($subject["has_cq"]): ?>

<span class="badge">
    CQ
</span>

<?php endif; ?>


<?php if ($subject["has_mcq"]): ?>

<span class="badge">
    MCQ
</span>

<?php endif; ?>


<?php if ($subject["has_practical"]): ?>

<span class="badge">
    Practical
</span>

<?php endif; ?>


<?php if (
    !$subject["has_cq"] &&
    !$subject["has_mcq"] &&
    !$subject["has_practical"]
): ?>

—

<?php endif; ?>


</td>


<td>

<a
    href="subjects.php?delete=<?= (int)$subject["id"] ?>"
    class="delete-btn"
    onclick="return confirm('এই Subject টি সরাতে চান?')"
>
    🗑️ Delete
</a>

</td>


</tr>


<?php endforeach; ?>


</tbody>

</table>


<?php else: ?>


<div class="empty">

    📚 কোনো Subject পাওয়া যায়নি।

</div>


<?php endif; ?>


</div>


</div>


</body>

</html>