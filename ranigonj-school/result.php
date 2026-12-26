<?php

require_once "config/database.php";

$search = trim($_GET["search"] ?? "");

$results = [];
$error = "";

if ($search !== "") {

    try {

        $stmt = $pdo->prepare("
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

                s.student_id AS student_code,
                s.name AS student_name,
                s.photo,

                se.roll,

                c.name AS class_name,

                sec.name AS section_name,

                e.name AS exam_name,
                e.exam_type,
                e.start_date,
                e.end_date

            FROM results r

            INNER JOIN students s
                ON s.id = r.student_id

            LEFT JOIN student_enrollments se
                ON se.id = r.enrollment_id

            LEFT JOIN classes c
                ON c.id = se.class_id

            LEFT JOIN sections sec
                ON sec.id = se.section_id

            INNER JOIN exams e
                ON e.id = r.exam_id

            WHERE
                r.result_published = 1
                AND (
                    s.student_id = :student_id
                    OR CAST(se.roll AS CHAR) = :roll
                )

            ORDER BY
                e.start_date DESC,
                r.id DESC
        ");

        $stmt->execute([
            ":student_id" => $search,
            ":roll" => $search
        ]);

        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (count($results) === 0) {

            $error =
                "কোনো Published Result পাওয়া যায়নি। Student ID অথবা Roll সঠিকভাবে লিখুন।";
        }

    } catch (PDOException $e) {

        $error = "Result খুঁজতে সমস্যা হয়েছে।";
    }
}


/*
|--------------------------------------------------------------------------
| Status Helper
|--------------------------------------------------------------------------
*/

function getStatusClass($status)
{
    switch ($status) {

        case "pass":
            return "pass";

        case "fail":
            return "fail";

        case "absent":
            return "absent";

        default:
            return "incomplete";
    }
}


function getStatusText($status)
{
    switch ($status) {

        case "pass":
            return "PASS";

        case "fail":
            return "FAIL";

        case "absent":
            return "ABSENT";

        default:
            return "INCOMPLETE";
    }
}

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
    Student Result | Ranigonj High School
</title>


<style>

* {
    box-sizing: border-box;
}

body {

    margin: 0;

    min-height: 100vh;

    font-family:
        Arial,
        "Noto Sans Bengali",
        sans-serif;

    background:
        linear-gradient(
            135deg,
            #e8f7f0,
            #f4f7fb
        );

    color: #17202a;
}


/*
|--------------------------------------------------------------------------
| Header
|--------------------------------------------------------------------------
*/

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

    justify-content: space-between;

    align-items: center;

    box-shadow:
        0 4px 20px rgba(0,0,0,.12);
}

.school-name {

    font-size: 19px;

    font-weight: bold;
}

.home-btn {

    color: white;

    text-decoration: none;

    background:
        rgba(255,255,255,.15);

    padding: 9px 15px;

    border-radius: 8px;

    font-size: 13px;
}


/*
|--------------------------------------------------------------------------
| Main
|--------------------------------------------------------------------------
*/

.container {

    width: 100%;

    max-width: 1100px;

    margin: auto;

    padding: 45px 20px;
}


/*
|--------------------------------------------------------------------------
| Search Hero
|--------------------------------------------------------------------------
*/

.hero {

    max-width: 700px;

    margin: 0 auto 35px;

    text-align: center;
}

.hero-icon {

    width: 75px;

    height: 75px;

    margin: auto;

    display: flex;

    align-items: center;

    justify-content: center;

    border-radius: 50%;

    background: #dff5eb;

    font-size: 35px;
}

.hero h1 {

    margin: 18px 0 8px;

    font-size: 32px;

    color: #087f5b;
}

.hero p {

    margin: 0;

    color: #6b7280;

    font-size: 14px;
}


/*
|--------------------------------------------------------------------------
| Search Box
|--------------------------------------------------------------------------
*/

.search-card {

    max-width: 700px;

    margin: auto;

    background: white;

    padding: 25px;

    border-radius: 18px;

    box-shadow:
        0 10px 35px rgba(0,0,0,.08);
}

.search-form {

    display: flex;

    gap: 10px;
}

.search-form input {

    flex: 1;

    padding: 14px 16px;

    border: 1px solid #d9dee3;

    border-radius: 10px;

    outline: none;

    font-size: 15px;
}

.search-form input:focus {

    border-color: #087f5b;

    box-shadow:
        0 0 0 3px rgba(8,127,91,.10);
}

.search-form button {

    border: none;

    background:
        linear-gradient(
            135deg,
            #087f5b,
            #099268
        );

    color: white;

    padding: 0 22px;

    border-radius: 10px;

    font-weight: bold;

    cursor: pointer;

    font-size: 14px;
}


/*
|--------------------------------------------------------------------------
| Error
|--------------------------------------------------------------------------
*/

.error {

    max-width: 700px;

    margin: 18px auto;

    padding: 14px;

    background: #fff0f0;

    color: #c92a2a;

    border-left: 4px solid #c92a2a;

    border-radius: 8px;

    text-align: center;

    font-size: 13px;
}


/*
|--------------------------------------------------------------------------
| Results
|--------------------------------------------------------------------------
*/

.results {

    margin-top: 35px;
}

.results-title {

    text-align: center;

    margin-bottom: 20px;

    font-size: 21px;

    color: #087f5b;
}

.result-grid {

    display: grid;

    grid-template-columns:
        repeat(2, 1fr);

    gap: 18px;
}


/*
|--------------------------------------------------------------------------
| Result Card
|--------------------------------------------------------------------------
*/

.result-card {

    background: white;

    border-radius: 16px;

    overflow: hidden;

    box-shadow:
        0 7px 25px rgba(0,0,0,.07);
}

.result-card-top {

    background:
        linear-gradient(
            135deg,
            #087f5b,
            #099268
        );

    color: white;

    padding: 18px;

    display: flex;

    justify-content: space-between;

    align-items: center;

    gap: 10px;
}

.exam-name {

    font-size: 17px;

    font-weight: bold;
}

.exam-type {

    margin-top: 4px;

    font-size: 11px;

    opacity: .85;
}

.status {

    padding: 6px 10px;

    border-radius: 20px;

    font-size: 10px;

    font-weight: bold;

    background: white;
}

.status.pass {

    color: #087f5b;
}

.status.fail {

    color: #c92a2a;
}

.status.absent {

    color: #d9480f;
}

.status.incomplete {

    color: #1864ab;
}


/*
|--------------------------------------------------------------------------
| Student
|--------------------------------------------------------------------------
*/

.student-info {

    padding: 18px;

    display: flex;

    align-items: center;

    gap: 13px;

    border-bottom: 1px solid #eee;
}

.student-photo {

    width: 55px;

    height: 55px;

    border-radius: 50%;

    object-fit: cover;

    border: 2px solid #d8eee5;
}

.no-photo {

    width: 55px;

    height: 55px;

    border-radius: 50%;

    background: #eef2f5;

    display: flex;

    align-items: center;

    justify-content: center;

    font-size: 25px;
}

.student-name {

    font-size: 16px;

    font-weight: bold;
}

.student-meta {

    margin-top: 4px;

    font-size: 11px;

    color: #6b7280;

    line-height: 1.7;
}


/*
|--------------------------------------------------------------------------
| Stats
|--------------------------------------------------------------------------
*/

.result-stats {

    display: grid;

    grid-template-columns:
        repeat(4, 1fr);

    padding: 18px;

    gap: 8px;
}

.stat {

    text-align: center;

    background: #f7faf9;

    padding: 10px 5px;

    border-radius: 8px;
}

.stat strong {

    display: block;

    color: #087f5b;

    font-size: 16px;

    margin-bottom: 3px;
}

.stat span {

    font-size: 9px;

    color: #6b7280;
}


/*
|--------------------------------------------------------------------------
| Footer
|--------------------------------------------------------------------------
*/

.result-footer {

    padding: 0 18px 18px;

    display: flex;

    justify-content: space-between;

    align-items: center;
}

.merit {

    font-size: 12px;

    color: #8d6b00;
}

.view-btn {

    background: #e7f0ff;

    color: #1864ab;

    text-decoration: none;

    padding: 9px 13px;

    border-radius: 8px;

    font-size: 12px;

    font-weight: bold;
}


/*
|--------------------------------------------------------------------------
| Bottom
|--------------------------------------------------------------------------
*/

.footer {

    text-align: center;

    margin-top: 50px;

    padding: 20px;

    color: #7b8794;

    font-size: 11px;
}


/*
|--------------------------------------------------------------------------
| Mobile
|--------------------------------------------------------------------------
*/

@media(max-width:700px) {

    .container {

        padding: 30px 14px;
    }

    .hero h1 {

        font-size: 26px;
    }

    .search-form {

        flex-direction: column;
    }

    .search-form button {

        padding: 13px;
    }

    .result-grid {

        grid-template-columns: 1fr;
    }

    .result-stats {

        grid-template-columns:
            repeat(2, 1fr);
    }

    .header {

        padding: 15px;
    }

    .school-name {

        font-size: 15px;
    }
}

</style>

</head>


<body>


<header class="header">

<div class="school-name">

🏫 Ranigonj High School

</div>


<a
    href="index.php"
    class="home-btn"
>

← Home

</a>

</header>


<div class="container">


<!-- Hero -->

<div class="hero">

<div class="hero-icon">
    🔎
</div>

<h1>
    Student Result
</h1>

<p>
    Student ID অথবা Roll Number দিয়ে আপনার Result খুঁজুন
</p>

</div>


<!-- Search -->

<div class="search-card">

<form
    method="GET"
    class="search-form"
>

<input
    type="text"
    name="search"
    value="<?= htmlspecialchars($search) ?>"
    placeholder="Student ID / Roll Number"
    required
>

<button type="submit">

🔍 Search Result

</button>

</form>

</div>


<!-- Error -->

<?php if ($error): ?>

<div class="error">

❌
<?= htmlspecialchars($error) ?>

</div>

<?php endif; ?>


<!-- Results -->

<?php if (count($results) > 0): ?>


<div class="results">

<div class="results-title">

🎓 Published Results

</div>


<div class="result-grid">


<?php foreach ($results as $result): ?>


<div class="result-card">


<!-- Exam -->

<div class="result-card-top">

<div>

<div class="exam-name">

<?= htmlspecialchars(
    $result["exam_name"]
) ?>

</div>

<div class="exam-type">

<?= htmlspecialchars(
    $result["exam_type"]
) ?>

</div>

</div>


<div class="status <?= getStatusClass(
    $result["result_status"]
) ?>">

<?= getStatusText(
    $result["result_status"]
) ?>

</div>

</div>


<!-- Student -->

<div class="student-info">


<?php if (!empty($result["photo"])): ?>

<img
    src="uploads/students/<?= htmlspecialchars(
        $result["photo"]
    ) ?>"
    class="student-photo"
>

<?php else: ?>

<div class="no-photo">
    👤
</div>

<?php endif; ?>


<div>

<div class="student-name">

<?= htmlspecialchars(
    $result["student_name"]
) ?>

</div>

<div class="student-meta">

ID:
<?= htmlspecialchars(
    $result["student_code"]
) ?>

<br>

Roll:
<?= htmlspecialchars(
    $result["roll"] ?? "—"
) ?>

&nbsp; | &nbsp;

Class:
<?= htmlspecialchars(
    $result["class_name"] ?? "—"
) ?>

</div>

</div>


</div>


<!-- Stats -->

<div class="result-stats">


<div class="stat">

<strong>

<?= htmlspecialchars(
    $result["total_marks"]
) ?>

</strong>

<span>
    Full Marks
</span>

</div>


<div class="stat">

<strong>

<?= htmlspecialchars(
    $result["obtained_marks"]
) ?>

</strong>

<span>
    Obtained
</span>

</div>


<div class="stat">

<strong>

<?= htmlspecialchars(
    $result["gpa"]
) ?>

</strong>

<span>
    GPA
</span>

</div>


<div class="stat">

<strong>

<?= htmlspecialchars(
    $result["grade"]
) ?>

</strong>

<span>
    Grade
</span>

</div>


</div>


<!-- Footer -->

<div class="result-footer">


<div class="merit">

<?php if (
    !empty($result["merit_position"])
): ?>

🏆 Merit:
<?= htmlspecialchars(
    $result["merit_position"]
) ?>

<?php else: ?>

📊 Merit: —

<?php endif; ?>

</div>


<a
    href="student_result.php?exam_id=<?= (int)$result["exam_id"] ?>&student_id=<?= (int)$result["student_id"] ?>"
    class="view-btn"
>

👁️ View Result

</a>


</div>


</div>


<?php endforeach; ?>


</div>

</div>


<?php endif; ?>


<div class="footer">

© <?= date("Y") ?>
Ranigonj High School
<br>
Student Result Management System

</div>


</div>


</body>

</html>