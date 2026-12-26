<?php

require_once "../config/database.php";

$message = "";
$error = "";

/*
|--------------------------------------------------------------------------
| DELETE STUDENT
|--------------------------------------------------------------------------
*/

if (isset($_GET["delete"])) {

    $id = (int) $_GET["delete"];

    if ($id > 0) {

        try {

            // Student information
            $stmt = $pdo->prepare("
                SELECT photo
                FROM students
                WHERE id = ?
            ");

            $stmt->execute([$id]);

            $student = $stmt->fetch(PDO::FETCH_ASSOC);

            // Delete enrollment first
            $stmt = $pdo->prepare("
                DELETE FROM student_enrollments
                WHERE student_id = ?
            ");

            $stmt->execute([$id]);

            // Delete student
            $stmt = $pdo->prepare("
                DELETE FROM students
                WHERE id = ?
            ");

            $stmt->execute([$id]);

            // Delete photo
            if (
                $student &&
                !empty($student["photo"])
            ) {

                $photo =
                    "../uploads/students/" .
                    $student["photo"];

                if (file_exists($photo)) {
                    @unlink($photo);
                }
            }

            $message =
                "শিক্ষার্থী সফলভাবে Delete হয়েছে।";

        } catch (PDOException $e) {

            $error =
                "শিক্ষার্থী Delete করতে সমস্যা হয়েছে।";
        }
    }
}


/*
|--------------------------------------------------------------------------
| SEARCH
|--------------------------------------------------------------------------
*/

$search = trim(
    $_GET["search"] ?? ""
);


/*
|--------------------------------------------------------------------------
| STUDENT LIST
|--------------------------------------------------------------------------
*/

try {

    $sql = "
        SELECT

            s.id,
            s.student_id,
            s.name,
            s.date_of_birth,
            s.gender,
            s.father_name,
            s.mother_name,
            s.phone,
            s.guardian_phone,
            s.address,
            s.photo,
            s.admission_date,
            s.status,

            se.roll,

            c.name AS class_name,

            sec.name AS section_name

        FROM students s

        LEFT JOIN student_enrollments se
            ON se.student_id = s.id

        LEFT JOIN classes c
            ON c.id = se.class_id

        LEFT JOIN sections sec
            ON sec.id = se.section_id

    ";

    if ($search !== "") {

        $sql .= "
            WHERE
                s.student_id LIKE :search
                OR s.name LIKE :search
                OR s.phone LIKE :search
                OR s.guardian_phone LIKE :search
                OR CAST(se.roll AS CHAR) LIKE :search
        ";
    }

    $sql .= "
        ORDER BY s.id DESC
    ";

    $stmt = $pdo->prepare($sql);

    if ($search !== "") {

        $stmt->execute([
            ":search" => "%" . $search . "%"
        ]);

    } else {

        $stmt->execute();
    }

    $students =
        $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    $students = [];

    $error =
        "Student data পাওয়া যায়নি।";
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
    Student Management | Ranigonj High School
</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {

    font-family:
        Arial,
        "Noto Sans Bengali",
        sans-serif;

    background: #f4f8f6;

    color: #17251f;
}


/* HEADER */

.header {

    background:
        linear-gradient(
            135deg,
            #063d2c,
            #087f5b,
            #099268
        );

    color: white;

    padding: 20px;
}

.header-inner {

    width: min(1200px, 94%);

    margin: auto;

    display: flex;

    align-items: center;

    justify-content: space-between;
}

.header h2 {

    font-size: 21px;
}

.header p {

    margin-top: 3px;

    font-size: 11px;

    opacity: .75;
}

.back-btn {

    color: white;

    text-decoration: none;

    background:
        rgba(255,255,255,.13);

    padding: 9px 14px;

    border-radius: 8px;

    font-size: 12px;
}


/* CONTAINER */

.container {

    width: min(1200px, 94%);

    margin: auto;

    padding: 30px 0;
}


/* MESSAGE */

.message {

    padding: 13px 16px;

    margin-bottom: 18px;

    background: #e8f8ef;

    color: #087f5b;

    border-left:
        4px solid #087f5b;

    border-radius: 8px;

    font-size: 13px;
}

.error {

    padding: 13px 16px;

    margin-bottom: 18px;

    background: #fff0f0;

    color: #c92a2a;

    border-left:
        4px solid #c92a2a;

    border-radius: 8px;

    font-size: 13px;
}


/* TOP BAR */

.top-bar {

    background: white;

    padding: 18px;

    border-radius: 14px;

    box-shadow:
        0 7px 25px rgba(0,0,0,.06);

    margin-bottom: 20px;

    display: flex;

    align-items: center;

    justify-content: space-between;

    gap: 15px;
}

.top-title h3 {

    color: #087f5b;

    font-size: 18px;
}

.top-title p {

    color: #7b8580;

    font-size: 10px;

    margin-top: 2px;
}

.add-btn {

    display: inline-block;

    background:
        linear-gradient(
            135deg,
            #087f5b,
            #099268
        );

    color: white;

    padding: 11px 16px;

    border-radius: 9px;

    text-decoration: none;

    font-size: 12px;

    font-weight: bold;
}


/* SEARCH */

.search-box {

    background: white;

    padding: 15px;

    border-radius: 13px;

    margin-bottom: 20px;

    box-shadow:
        0 5px 20px rgba(0,0,0,.05);
}

.search-form {

    display: flex;

    gap: 10px;
}

.search-form input {

    flex: 1;

    padding: 12px 14px;

    border:
        1px solid #dce5e1;

    border-radius: 8px;

    outline: none;

    font-size: 13px;
}

.search-form input:focus {

    border-color: #087f5b;
}

.search-btn {

    border: none;

    padding:
        0 20px;

    border-radius: 8px;

    background: #087f5b;

    color: white;

    cursor: pointer;

    font-weight: bold;
}

.clear-btn {

    display: flex;

    align-items: center;

    padding: 0 14px;

    background: #eef2f0;

    color: #59645f;

    border-radius: 8px;

    font-size: 12px;

    text-decoration: none;
}


/* TABLE CARD */

.card {

    background: white;

    border-radius: 15px;

    box-shadow:
        0 7px 25px rgba(0,0,0,.06);

    overflow: hidden;
}

.card-header {

    padding: 18px 20px;

    border-bottom:
        1px solid #edf1ef;

    display: flex;

    justify-content: space-between;

    align-items: center;
}

.card-header h3 {

    color: #26352f;

    font-size: 16px;
}

.count {

    color: #087f5b;

    background: #e8f8ef;

    padding: 5px 9px;

    border-radius: 20px;

    font-size: 10px;

    font-weight: bold;
}


/* TABLE */

.table-wrap {

    width: 100%;

    overflow-x: auto;
}

table {

    width: 100%;

    min-width: 950px;

    border-collapse: collapse;
}

th {

    padding: 13px 12px;

    text-align: left;

    background: #f0f8f4;

    color: #087f5b;

    font-size: 11px;
}

td {

    padding: 12px;

    border-bottom:
        1px solid #edf1ef;

    font-size: 11px;

    vertical-align: middle;
}

tbody tr:hover {

    background: #fbfdfc;
}


/* PHOTO */

.student-photo {

    width: 48px;

    height: 48px;

    object-fit: cover;

    border-radius: 50%;

    border:
        2px solid #dcefe7;
}

.no-photo {

    width: 48px;

    height: 48px;

    border-radius: 50%;

    background: #edf3f0;

    display: flex;

    align-items: center;

    justify-content: center;

    font-size: 22px;
}


/* NAME */

.student-name {

    color: #1f3029;

    font-weight: bold;

    font-size: 12px;
}

.student-id {

    color: #7b8580;

    font-size: 9px;

    margin-top: 2px;
}


/* STATUS */

.status {

    display: inline-block;

    padding: 4px 9px;

    border-radius: 20px;

    font-size: 9px;

    font-weight: bold;
}

.status.active {

    background: #e5f7ed;

    color: #087f5b;
}

.status.inactive {

    background: #fff0f0;

    color: #c92a2a;
}


/* ACTION */

.actions {

    display: flex;

    gap: 5px;
}

.action-btn {

    padding: 6px 9px;

    border-radius: 6px;

    text-decoration: none;

    font-size: 10px;

    font-weight: bold;
}

.view-btn {

    color: #1864ab;

    background: #e8f1ff;
}

.edit-btn {

    color: #087f5b;

    background: #e6f7ef;
}

.delete-btn {

    color: #c92a2a;

    background: #fff0f0;
}


/* EMPTY */

.empty {

    padding: 55px 20px;

    text-align: center;

    color: #87918d;
}

.empty-icon {

    font-size: 42px;

    margin-bottom: 8px;
}

.empty h3 {

    color: #087f5b;

    font-size: 16px;
}

.empty p {

    margin-top: 3px;

    font-size: 11px;
}


/* MOBILE */

@media(max-width:700px) {

    .header-inner {

        width: 100%;

        gap: 10px;
    }

    .header h2 {

        font-size: 16px;
    }

    .top-bar {

        align-items: flex-start;

        flex-direction: column;
    }

    .add-btn {

        width: 100%;

        text-align: center;
    }

    .search-form {

        flex-wrap: wrap;
    }

    .search-form input {

        min-width: 100%;
    }

    .search-btn,
    .clear-btn {

        height: 40px;
    }

}

</style>

</head>


<body>


<!-- HEADER -->

<header class="header">

<div class="header-inner">

<div>

<h2>
    🎓 Student Management
</h2>

<p>
    Ranigonj High School Admin Panel
</p>

</div>


<a
    href="dashboard.php"
    class="back-btn"
>
    ← Dashboard
</a>

</div>

</header>



<div class="container">


<!-- MESSAGE -->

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



<!-- TOP BAR -->

<div class="top-bar">

<div class="top-title">

<h3>
    🎓 শিক্ষার্থী ব্যবস্থাপনা
</h3>

<p>
    শিক্ষার্থীদের তথ্য দেখুন এবং পরিচালনা করুন।
</p>

</div>


<a
    href="student_add.php"
    class="add-btn"
>
    ➕ নতুন শিক্ষার্থী
</a>

</div>



<!-- SEARCH -->

<div class="search-box">

<form
    method="GET"
    class="search-form"
>

<input
    type="text"
    name="search"
    value="<?= htmlspecialchars($search) ?>"
    placeholder="Student ID / নাম / মোবাইল / Roll দিয়ে খুঁজুন..."
>


<button
    type="submit"
    class="search-btn"
>
    🔍 Search
</button>


<?php if ($search !== ""): ?>

<a
    href="students.php"
    class="clear-btn"
>
    ✕ Clear
</a>

<?php endif; ?>

</form>

</div>



<!-- STUDENT LIST -->

<div class="card">


<div class="card-header">

<h3>
    📋 শিক্ষার্থী তালিকা
</h3>

<span class="count">

<?= count($students) ?>

জন

</span>

</div>



<div class="table-wrap">


<?php if (!empty($students)): ?>


<table>


<thead>

<tr>

<th>
    ছবি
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
    Guardian Phone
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


<?php foreach ($students as $student): ?>


<tr>


<!-- PHOTO -->

<td>

<?php if (!empty($student["photo"])): ?>

<img
    src="../uploads/students/<?= htmlspecialchars(
        $student["photo"]
    ) ?>"
    alt="Student"
    class="student-photo"
>

<?php else: ?>

<div class="no-photo">
    👤
</div>

<?php endif; ?>

</td>



<!-- STUDENT -->

<td>

<div class="student-name">

<?= htmlspecialchars(
    $student["name"]
) ?>

</div>

<div class="student-id">

ID:
<?= htmlspecialchars(
    $student["student_id"]
) ?>

</div>

</td>



<!-- CLASS -->

<td>

<?= htmlspecialchars(
    $student["class_name"] ?? "—"
) ?>

</td>



<!-- SECTION -->

<td>

<?= htmlspecialchars(
    $student["section_name"] ?? "—"
) ?>

</td>



<!-- ROLL -->

<td>

<strong>

<?= htmlspecialchars(
    $student["roll"] ?? "—"
) ?>

</strong>

</td>



<!-- PHONE -->

<td>

<?= htmlspecialchars(
    $student["guardian_phone"] ?? "—"
) ?>

</td>



<!-- STATUS -->

<td>

<?php

$isActive =
    ($student["status"] ?? "") === "active";

?>

<span class="status <?= 
    $isActive
    ? "active"
    : "inactive"
?>">

<?= $isActive
    ? "Active"
    : "Inactive"
?>

</span>

</td>



<!-- ACTION -->

<td>

<div class="actions">


<a
    href="student_view.php?id=<?= (int)$student["id"] ?>"
    class="action-btn view-btn"
>
    👁 View
</a>
<a href="student_enrollment.php?id=<?= $student['id'] ?>">
    🏫 Enrollment
</a>


<a
    href="student_edit.php?id=<?= (int)$student["id"] ?>"
    class="action-btn edit-btn"
>
    ✏ Edit
</a>


<a
    href="students.php?delete=<?= (int)$student["id"] ?>"
    class="action-btn delete-btn"
    onclick="return confirm('এই শিক্ষার্থীকে Delete করতে চান?')"
>
    🗑 Delete
</a>


</div>

</td>


</tr>


<?php endforeach; ?>


</tbody>

</table>


<?php else: ?>


<div class="empty">

<div class="empty-icon">
    🎓
</div>

<h3>
    কোনো শিক্ষার্থী পাওয়া যায়নি
</h3>

<p>
    নতুন শিক্ষার্থী যোগ করলে এখানে দেখা যাবে।
</p>

</div>


<?php endif; ?>


</div>

</div>


</div>


</body>

</html>