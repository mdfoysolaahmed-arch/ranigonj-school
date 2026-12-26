<?php
session_start();

require_once "../config/database.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| DELETE ASSIGNMENT
|--------------------------------------------------------------------------
*/
if (isset($_GET["delete"])) {

    $id = (int) $_GET["delete"];

    if ($id > 0) {

        $stmt = $pdo->prepare("
            DELETE FROM teacher_assignments
            WHERE id = ?
        ");

        $stmt->execute([$id]);
    }

    header("Location: teacher_assignments.php?success=deleted");
    exit;
}


/*
|--------------------------------------------------------------------------
| TOGGLE STATUS
|--------------------------------------------------------------------------
*/
if (isset($_GET["toggle"])) {

    $id = (int) $_GET["toggle"];

    if ($id > 0) {

        $stmt = $pdo->prepare("
            SELECT status
            FROM teacher_assignments
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$id]);

        $assignment = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($assignment) {

            $newStatus =
                $assignment["status"] === "active"
                ? "inactive"
                : "active";

            $stmt = $pdo->prepare("
                UPDATE teacher_assignments
                SET status = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $newStatus,
                $id
            ]);
        }
    }

    header("Location: teacher_assignments.php");
    exit;
}


/*
|--------------------------------------------------------------------------
| SEARCH
|--------------------------------------------------------------------------
*/
$search = trim($_GET["search"] ?? "");


/*
|--------------------------------------------------------------------------
| GET ASSIGNMENTS
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        ta.id,
        ta.status,

        t.teacher_id AS teacher_code,
        t.name AS teacher_name,

        c.name AS class_name,

        s.name AS subject_name,
        s.code AS subject_code,

        ay.year AS academic_year,
        ay.name AS academic_year_name,

        sec.name AS section_name

    FROM teacher_assignments ta

    INNER JOIN teachers t
        ON t.id = ta.teacher_id

    INNER JOIN classes c
        ON c.id = ta.class_id

    INNER JOIN subjects s
        ON s.id = ta.subject_id

    INNER JOIN academic_years ay
        ON ay.id = ta.academic_year_id

    LEFT JOIN sections sec
        ON sec.id = ta.section_id
";


$params = [];

if ($search !== "") {

    $sql .= "
        WHERE
            t.teacher_id LIKE ?
            OR t.name LIKE ?
            OR c.name LIKE ?
            OR s.name LIKE ?
            OR s.code LIKE ?
            OR sec.name LIKE ?
            OR ay.name LIKE ?
    ";

    $keyword = "%" . $search . "%";

    $params = [
        $keyword,
        $keyword,
        $keyword,
        $keyword,
        $keyword,
        $keyword,
        $keyword
    ];
}


$sql .= "
    ORDER BY
        ta.status = 'active' DESC,
        ay.year DESC,
        c.id ASC,
        sec.name ASC,
        s.name ASC,
        t.name ASC
";


$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| COUNT
|--------------------------------------------------------------------------
*/
$totalAssignments = count($assignments);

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
    Teacher Assignments | Ranigonj High School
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

    background: #f3f7f6;

    color: #1f2937;
}


/* HEADER */

.header {

    background:
        linear-gradient(
            135deg,
            #064e3b,
            #0f766e
        );

    color: white;

    padding: 23px 20px;

    box-shadow:
        0 4px 18px rgba(0,0,0,.12);
}

.header-inner {

    max-width: 1250px;

    margin: auto;

    display: flex;

    justify-content: space-between;

    align-items: center;

    gap: 15px;
}

.brand {

    display: flex;

    align-items: center;

    gap: 12px;
}

.icon {

    width: 50px;
    height: 50px;

    border-radius: 14px;

    background:
        rgba(255,255,255,.12);

    display: flex;

    align-items: center;

    justify-content: center;

    font-size: 27px;
}

.brand h1 {

    margin: 0;

    font-size: 24px;
}

.brand p {

    margin: 4px 0 0;

    font-size: 13px;

    opacity: .85;
}

.back {

    color: white;

    text-decoration: none;

    background:
        rgba(255,255,255,.12);

    border:
        1px solid rgba(255,255,255,.2);

    padding: 9px 14px;

    border-radius: 8px;

    font-size: 14px;
}


/* CONTAINER */

.container {

    max-width: 1250px;

    margin: 30px auto;

    padding: 0 20px;
}


/* TOP */

.page-top {

    display: flex;

    justify-content: space-between;

    align-items: center;

    gap: 15px;

    margin-bottom: 20px;
}

.page-title h2 {

    margin: 0;

    color: #064e3b;

    font-size: 27px;
}

.page-title p {

    margin: 5px 0 0;

    color: #64748b;
}

.add-btn {

    text-decoration: none;

    background: #0f766e;

    color: white;

    padding: 12px 18px;

    border-radius: 9px;

    font-weight: bold;
}


/* ALERT */

.alert {

    padding: 13px 16px;

    border-radius: 9px;

    margin-bottom: 20px;

    font-weight: bold;
}

.success {

    background: #dcfce7;

    color: #166534;

    border-left: 4px solid #16a34a;
}


/* SEARCH */

.search-card {

    background: white;

    padding: 16px;

    border-radius: 13px;

    margin-bottom: 20px;

    box-shadow:
        0 5px 20px rgba(0,0,0,.05);
}

.search-form {

    display: flex;

    gap: 10px;
}

.search-input {

    flex: 1;

    padding: 12px 14px;

    border:
        1px solid #d1d5db;

    border-radius: 8px;

    outline: none;

    font-size: 15px;
}

.search-btn {

    border: none;

    background: #0f766e;

    color: white;

    padding: 0 20px;

    border-radius: 8px;

    font-weight: bold;

    cursor: pointer;
}

.clear-btn {

    display: flex;

    align-items: center;

    padding: 0 15px;

    border-radius: 8px;

    background: #e5e7eb;

    color: #374151;

    text-decoration: none;

    font-weight: bold;
}


/* CARD */

.card {

    background: white;

    border-radius: 16px;

    overflow: hidden;

    box-shadow:
        0 7px 25px rgba(0,0,0,.06);
}

.card-header {

    padding: 18px 20px;

    display: flex;

    justify-content: space-between;

    align-items: center;

    border-bottom:
        1px solid #e5e7eb;
}

.card-header h3 {

    margin: 0;

    color: #064e3b;
}

.count {

    background: #d1fae5;

    color: #065f46;

    padding: 6px 12px;

    border-radius: 20px;

    font-size: 13px;

    font-weight: bold;
}


/* TABLE */

.table-wrap {

    overflow-x: auto;
}

table {

    width: 100%;

    min-width: 1050px;

    border-collapse: collapse;
}

thead {

    background: #ecfdf5;
}

th {

    padding: 14px 12px;

    text-align: left;

    color: #065f46;

    font-size: 13px;

    white-space: nowrap;
}

td {

    padding: 14px 12px;

    border-top:
        1px solid #edf2f7;

    font-size: 14px;

    vertical-align: middle;
}

tbody tr:hover {

    background: #f8fafc;
}


/* TEACHER */

.teacher-name {

    font-weight: bold;

    color: #111827;
}

.teacher-id {

    color: #64748b;

    font-size: 12px;

    margin-top: 3px;
}


/* SUBJECT */

.subject {

    font-weight: bold;

    color: #064e3b;
}

.code {

    display: inline-block;

    margin-left: 5px;

    background: #f1f5f9;

    color: #64748b;

    padding: 3px 7px;

    border-radius: 5px;

    font-size: 11px;
}


/* BADGE */

.badge {

    display: inline-block;

    padding: 5px 10px;

    border-radius: 20px;

    font-size: 12px;

    font-weight: bold;
}

.active {

    background: #dcfce7;

    color: #166534;
}

.inactive {

    background: #fee2e2;

    color: #991b1b;
}


/* ACTION */

.actions {

    display: flex;

    gap: 6px;

    flex-wrap: wrap;
}

.action {

    text-decoration: none;

    padding: 7px 9px;

    border-radius: 7px;

    font-size: 12px;

    font-weight: bold;
}

.status-btn {

    background: #fef3c7;

    color: #92400e;
}

.delete-btn {

    background: #fee2e2;

    color: #b91c1c;
}


/* EMPTY */

.empty {

    padding: 70px 20px;

    text-align: center;

    color: #64748b;
}

.empty-icon {

    font-size: 55px;

    margin-bottom: 10px;
}

.empty h3 {

    margin: 5px 0 8px;

    color: #334155;
}


/* MOBILE */

@media (max-width: 700px) {

    .header-inner {

        align-items: flex-start;
    }

    .brand h1 {

        font-size: 20px;
    }

    .brand p {

        font-size: 11px;
    }

    .back {

        font-size: 12px;
    }

    .container {

        padding: 0 10px;

        margin-top: 20px;
    }

    .page-top {

        flex-direction: column;

        align-items: stretch;
    }

    .add-btn {

        text-align: center;
    }

    .search-form {

        flex-wrap: wrap;
    }

    .search-input {

        min-width: 100%;
    }

    .search-btn,
    .clear-btn {

        height: 42px;

        justify-content: center;
    }
}

</style>

</head>


<body>


<!-- HEADER -->

<div class="header">

    <div class="header-inner">

        <div class="brand">

            <div class="icon">
                📚
            </div>

            <div>

                <h1>
                    Teacher Assignments
                </h1>

                <p>
                    Ranigonj High School Admin Panel
                </p>

            </div>

        </div>


        <a
            href="dashboard.php"
            class="back"
        >
            ← Dashboard
        </a>

    </div>

</div>


<!-- MAIN -->

<div class="container">


    <!-- TITLE -->

    <div class="page-top">

        <div class="page-title">

            <h2>
                শিক্ষক দায়িত্ব বণ্টন
            </h2>

            <p>
                কোন শিক্ষক কোন শ্রেণি ও বিষয় পড়াবেন তা পরিচালনা করুন।
            </p>

        </div>


        <a
            href="teacher_assignment_add.php"
            class="add-btn"
        >
            ➕ নতুন Assignment
        </a>

    </div>


    <!-- SUCCESS -->

    <?php if (
        isset($_GET["success"]) &&
        $_GET["success"] === "deleted"
    ): ?>

        <div class="alert success">

            ✅ Assignment সফলভাবে Delete হয়েছে।

        </div>

    <?php endif; ?>


    <!-- SEARCH -->

    <div class="search-card">

        <form
            method="GET"
            class="search-form"
        >

            <input
                type="text"
                name="search"
                class="search-input"
                placeholder="Teacher, Class, Subject, Section বা Academic Year দিয়ে খুঁজুন..."
                value="<?= htmlspecialchars($search) ?>"
            >


            <button
                type="submit"
                class="search-btn"
            >
                🔍 Search
            </button>


            <?php if ($search !== ""): ?>

                <a
                    href="teacher_assignments.php"
                    class="clear-btn"
                >
                    ✕ Clear
                </a>

            <?php endif; ?>

        </form>

    </div>


    <!-- LIST -->

    <div class="card">


        <div class="card-header">

            <h3>
                📋 Assignment List
            </h3>

            <span class="count">

                মোট <?= $totalAssignments ?> টি

            </span>

        </div>


        <?php if (empty($assignments)): ?>


            <div class="empty">

                <div class="empty-icon">
                    📚
                </div>

                <h3>
                    কোনো Teacher Assignment নেই
                </h3>

                <p>
                    নতুন Assignment তৈরি করতে
                    উপরের বাটনে ক্লিক করুন।
                </p>

            </div>


        <?php else: ?>


            <div class="table-wrap">

                <table>

                    <thead>

                        <tr>

                            <th>
                                শিক্ষক
                            </th>

                            <th>
                                Class
                            </th>

                            <th>
                                Section
                            </th>

                            <th>
                                Subject
                            </th>

                            <th>
                                Academic Year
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


                    <?php foreach (
                        $assignments
                        as $assignment
                    ): ?>


                        <tr>


                            <!-- TEACHER -->

                            <td>

                                <div class="teacher-name">

                                    <?= htmlspecialchars(
                                        $assignment["teacher_name"]
                                    ) ?>

                                </div>

                                <div class="teacher-id">

                                    ID:
                                    <?= htmlspecialchars(
                                        $assignment["teacher_code"]
                                    ) ?>

                                </div>

                            </td>


                            <!-- CLASS -->

                            <td>

                                <strong>

                                    <?= htmlspecialchars(
                                        $assignment["class_name"]
                                    ) ?>

                                </strong>

                            </td>


                            <!-- SECTION -->

                            <td>

                                <?php if (
                                    !empty(
                                        $assignment["section_name"]
                                    )
                                ): ?>

                                    Section
                                    <strong>
                                        <?= htmlspecialchars(
                                            $assignment["section_name"]
                                        ) ?>
                                    </strong>

                                <?php else: ?>

                                    <span
                                        style="color:#94a3b8;"
                                    >
                                        All Sections
                                    </span>

                                <?php endif; ?>

                            </td>


                            <!-- SUBJECT -->

                            <td>

                                <span class="subject">

                                    <?= htmlspecialchars(
                                        $assignment["subject_name"]
                                    ) ?>

                                </span>


                                <?php if (
                                    !empty(
                                        $assignment["subject_code"]
                                    )
                                ): ?>

                                    <span class="code">

                                        <?= htmlspecialchars(
                                            $assignment["subject_code"]
                                        ) ?>

                                    </span>

                                <?php endif; ?>

                            </td>


                            <!-- ACADEMIC YEAR -->

                            <td>

                                <?= htmlspecialchars(
                                    $assignment["academic_year_name"]
                                ) ?>

                            </td>


                            <!-- STATUS -->

                            <td>

                                <?php if (
                                    $assignment["status"]
                                    === "active"
                                ): ?>

                                    <span
                                        class="badge active"
                                    >
                                        Active
                                    </span>

                                <?php else: ?>

                                    <span
                                        class="badge inactive"
                                    >
                                        Inactive
                                    </span>

                                <?php endif; ?>

                            </td>


                            <!-- ACTION -->

                            <td>

                                <div class="actions">


                                    <a
                                        href="teacher_assignments.php?toggle=<?= (int)$assignment["id"] ?>"
                                        class="action status-btn"
                                        onclick="return confirm('এই Assignment-এর Status পরিবর্তন করতে চান?');"
                                    >
                                        🔄 Status
                                    </a>


                                    <a
                                        href="teacher_assignment_edit.php?id=<?= (int)$assignment["id"] ?>"
                                        class="action"
                                        style="background:#dbeafe;color:#1d4ed8;"
                                    >
                                        ✏️ Edit
                                    </a>


                                    <a
                                        href="teacher_assignments.php?delete=<?= (int)$assignment["id"] ?>"
                                        class="action delete-btn"
                                        onclick="return confirm('এই Teacher Assignment Delete করতে চান?');"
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


        <?php endif; ?>


    </div>


</div>


</body>

</html>