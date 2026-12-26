<?php
session_start();

require_once "../config/database.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| DELETE TEACHER
|--------------------------------------------------------------------------
*/

if (isset($_GET["delete"])) {

    $id = (int) $_GET["delete"];

    if ($id > 0) {

        try {

            // Get photo first
            $stmt = $pdo->prepare("
                SELECT photo
                FROM teachers
                WHERE id = ?
                LIMIT 1
            ");

            $stmt->execute([$id]);

            $teacher = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($teacher) {

                /*
                |--------------------------------------------------------------------------
                | Delete Teacher
                |--------------------------------------------------------------------------
                */

                $stmt = $pdo->prepare("
                    DELETE FROM teachers
                    WHERE id = ?
                ");

                $stmt->execute([$id]);


                /*
                |--------------------------------------------------------------------------
                | Delete Photo
                |--------------------------------------------------------------------------
                */

                if (!empty($teacher["photo"])) {

                    $photoPath =
                        "../uploads/teachers/" .
                        $teacher["photo"];

                    if (file_exists($photoPath)) {
                        unlink($photoPath);
                    }
                }
            }

            header("Location: teachers.php?success=deleted");
            exit;

        } catch (PDOException $e) {

            header(
                "Location: teachers.php?error=" .
                urlencode($e->getMessage())
            );

            exit;
        }
    }

    header("Location: teachers.php");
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

        try {

            $stmt = $pdo->prepare("
                SELECT status
                FROM teachers
                WHERE id = ?
                LIMIT 1
            ");

            $stmt->execute([$id]);

            $teacher = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($teacher) {

                $newStatus =
                    ($teacher["status"] === "active")
                    ? "inactive"
                    : "active";

                $stmt = $pdo->prepare("
                    UPDATE teachers
                    SET status = ?
                    WHERE id = ?
                ");

                $stmt->execute([
                    $newStatus,
                    $id
                ]);
            }

            header("Location: teachers.php");
            exit;

        } catch (PDOException $e) {

            header(
                "Location: teachers.php?error=" .
                urlencode($e->getMessage())
            );

            exit;
        }
    }
}


/*
|--------------------------------------------------------------------------
| SEARCH
|--------------------------------------------------------------------------
*/

$search = trim($_GET["search"] ?? "");


/*
|--------------------------------------------------------------------------
| FETCH TEACHERS
|--------------------------------------------------------------------------
*/

if ($search !== "") {

    $stmt = $pdo->prepare("
        SELECT
            id,
            teacher_id,
            name,
            designation,
            subject,
            phone,
            email,
            photo,
            joining_date,
            address,
            status
        FROM teachers
        WHERE
            teacher_id LIKE ?
            OR name LIKE ?
            OR designation LIKE ?
            OR subject LIKE ?
            OR phone LIKE ?
            OR email LIKE ?
        ORDER BY
            status = 'active' DESC,
            name ASC,
            id DESC
    ");

    $keyword = "%" . $search . "%";

    $stmt->execute([
        $keyword,
        $keyword,
        $keyword,
        $keyword,
        $keyword,
        $keyword
    ]);

} else {

    $stmt = $pdo->query("
        SELECT
            id,
            teacher_id,
            name,
            designation,
            subject,
            phone,
            email,
            photo,
            joining_date,
            address,
            status
        FROM teachers
        ORDER BY
            status = 'active' DESC,
            name ASC,
            id DESC
    ");
}

$teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| COUNT
|--------------------------------------------------------------------------
*/

$totalTeachers = count($teachers);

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
    Teacher Management | Ranigonj High School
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


/*
|--------------------------------------------------------------------------
| TOP HEADER
|--------------------------------------------------------------------------
*/

.header {

    background:
        linear-gradient(
            135deg,
            #064e3b,
            #0f766e
        );

    color: white;

    padding: 22px 30px;

    box-shadow:
        0 4px 15px rgba(0,0,0,.12);
}

.header-inner {

    max-width: 1250px;

    margin: auto;

    display: flex;

    align-items: center;

    justify-content: space-between;

    gap: 20px;
}

.brand {

    display: flex;

    align-items: center;

    gap: 12px;
}

.brand-icon {

    font-size: 34px;
}

.brand h1 {

    margin: 0;

    font-size: 25px;
}

.brand p {

    margin: 3px 0 0;

    font-size: 13px;

    opacity: .85;
}

.dashboard {

    color: white;

    text-decoration: none;

    background:
        rgba(255,255,255,.12);

    border:
        1px solid rgba(255,255,255,.25);

    padding: 9px 14px;

    border-radius: 8px;

    font-size: 14px;
}

.dashboard:hover {

    background:
        rgba(255,255,255,.20);
}


/*
|--------------------------------------------------------------------------
| CONTAINER
|--------------------------------------------------------------------------
*/

.container {

    max-width: 1250px;

    margin: 30px auto;

    padding: 0 20px;
}


/*
|--------------------------------------------------------------------------
| PAGE TOP
|--------------------------------------------------------------------------
*/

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

    display: inline-flex;

    align-items: center;

    gap: 7px;

    background: #0f766e;

    color: white;

    text-decoration: none;

    padding: 12px 18px;

    border-radius: 9px;

    font-weight: bold;

    box-shadow:
        0 4px 10px rgba(15,118,110,.18);
}

.add-btn:hover {

    background: #115e59;
}


/*
|--------------------------------------------------------------------------
| ALERT
|--------------------------------------------------------------------------
*/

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

.error {

    background: #fee2e2;

    color: #991b1b;

    border-left: 4px solid #dc2626;

    word-break: break-word;
}


/*
|--------------------------------------------------------------------------
| SEARCH BOX
|--------------------------------------------------------------------------
*/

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

    font-size: 15px;

    outline: none;
}

.search-input:focus {

    border-color: #0f766e;

    box-shadow:
        0 0 0 3px
        rgba(15,118,110,.10);
}

.search-btn {

    border: none;

    background: #0f766e;

    color: white;

    padding: 0 18px;

    border-radius: 8px;

    cursor: pointer;

    font-weight: bold;
}

.clear-btn {

    display: flex;

    align-items: center;

    text-decoration: none;

    background: #e5e7eb;

    color: #374151;

    padding: 0 15px;

    border-radius: 8px;

    font-weight: bold;
}


/*
|--------------------------------------------------------------------------
| CARD
|--------------------------------------------------------------------------
*/

.card {

    background: white;

    border-radius: 16px;

    overflow: hidden;

    box-shadow:
        0 7px 25px rgba(0,0,0,.06);
}

.card-header {

    padding: 18px 20px;

    border-bottom:
        1px solid #e5e7eb;

    display: flex;

    justify-content: space-between;

    align-items: center;
}

.card-header h3 {

    margin: 0;

    color: #064e3b;
}

.count {

    background: #d1fae5;

    color: #065f46;

    padding: 5px 11px;

    border-radius: 20px;

    font-size: 13px;

    font-weight: bold;
}


/*
|--------------------------------------------------------------------------
| TABLE
|--------------------------------------------------------------------------
*/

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

    background: #ecfdf5;
}

th {

    padding: 14px 12px;

    text-align: left;

    color: #065f46;

    font-size: 13px;

    white-space: nowrap;

    border-bottom:
        1px solid #d1fae5;
}

td {

    padding: 13px 12px;

    border-bottom:
        1px solid #edf2f7;

    font-size: 14px;

    vertical-align: middle;
}

tbody tr:hover {

    background: #f8fafc;
}


/*
|--------------------------------------------------------------------------
| PHOTO
|--------------------------------------------------------------------------
*/

.teacher-photo {

    width: 55px;

    height: 55px;

    border-radius: 50%;

    object-fit: cover;

    border: 2px solid #d1fae5;
}

.no-photo {

    width: 55px;

    height: 55px;

    border-radius: 50%;

    background: #e2e8f0;

    display: flex;

    align-items: center;

    justify-content: center;

    font-size: 25px;
}


/*
|--------------------------------------------------------------------------
| NAME
|--------------------------------------------------------------------------
*/

.teacher-name {

    font-weight: bold;

    color: #111827;

    margin-bottom: 3px;
}

.teacher-id {

    color: #64748b;

    font-size: 12px;
}


/*
|--------------------------------------------------------------------------
| BADGES
|--------------------------------------------------------------------------
*/

.badge {

    display: inline-block;

    padding: 5px 10px;

    border-radius: 20px;

    font-size: 12px;

    font-weight: bold;
}

.badge-active {

    background: #dcfce7;

    color: #166534;
}

.badge-inactive {

    background: #fee2e2;

    color: #991b1b;
}


/*
|--------------------------------------------------------------------------
| ACTIONS
|--------------------------------------------------------------------------
*/

.actions {

    display: flex;

    gap: 6px;

    flex-wrap: wrap;
}

.action {

    display: inline-block;

    text-decoration: none;

    padding: 7px 10px;

    border-radius: 7px;

    font-size: 12px;

    font-weight: bold;
}

.edit {

    background: #dbeafe;

    color: #1d4ed8;
}

.status {

    background: #fef3c7;

    color: #92400e;
}

.delete {

    background: #fee2e2;

    color: #b91c1c;
}

.action:hover {

    opacity: .82;
}


/*
|--------------------------------------------------------------------------
| EMPTY
|--------------------------------------------------------------------------
*/

.empty {

    padding: 65px 20px;

    text-align: center;

    color: #64748b;
}

.empty-icon {

    font-size: 55px;

    margin-bottom: 10px;
}

.empty h3 {

    color: #334155;

    margin: 5px 0 8px;
}


/*
|--------------------------------------------------------------------------
| MOBILE
|--------------------------------------------------------------------------
*/

@media (max-width: 700px) {

    .header {

        padding: 18px 15px;
    }

    .header-inner {

        align-items: flex-start;
    }

    .brand h1 {

        font-size: 20px;
    }

    .dashboard {

        font-size: 12px;

        padding: 8px 10px;
    }

    .container {

        margin-top: 20px;

        padding: 0 10px;
    }

    .page-top {

        flex-direction: column;

        align-items: stretch;
    }

    .add-btn {

        justify-content: center;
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

            <div class="brand-icon">
                👨‍🏫
            </div>

            <div>

                <h1>
                    Teacher Management
                </h1>

                <p>
                    Ranigonj High School Admin Panel
                </p>

            </div>

        </div>


        <a
            href="dashboard.php"
            class="dashboard"
        >
            ← Dashboard
        </a>

    </div>

</div>


<!-- MAIN -->

<div class="container">


    <!-- PAGE TITLE -->

    <div class="page-top">

        <div class="page-title">

            <h2>
                শিক্ষক তালিকা
            </h2>

            <p>
                সকল শিক্ষককে এখান থেকে পরিচালনা করুন।
            </p>

        </div>


        <a
            href="teacher_add.php"
            class="add-btn"
        >
            ➕ নতুন শিক্ষক যোগ করুন
        </a>

    </div>


    <!-- SUCCESS -->

    <?php if (isset($_GET["success"])): ?>

        <?php if ($_GET["success"] === "deleted"): ?>

            <div class="alert success">
                ✅ শিক্ষক সফলভাবে Delete হয়েছে।
            </div>

        <?php elseif ($_GET["success"] === "added"): ?>

            <div class="alert success">
                ✅ শিক্ষক সফলভাবে যোগ হয়েছে।
            </div>

        <?php elseif ($_GET["success"] === "updated"): ?>

            <div class="alert success">
                ✅ শিক্ষক সফলভাবে Update হয়েছে।
            </div>

        <?php endif; ?>

    <?php endif; ?>


    <!-- ERROR -->

    <?php if (isset($_GET["error"])): ?>

        <div class="alert error">

            ❌ Database Error:

            <?= htmlspecialchars(
                $_GET["error"]
            ) ?>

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
                placeholder="Teacher ID, নাম, বিষয়, মোবাইল বা Email দিয়ে খুঁজুন..."
                value="<?= htmlspecialchars(
                    $search
                ) ?>"
            >


            <button
                type="submit"
                class="search-btn"
            >
                🔍 Search
            </button>


            <?php if ($search !== ""): ?>

                <a
                    href="teachers.php"
                    class="clear-btn"
                >
                    ✕ Clear
                </a>

            <?php endif; ?>

        </form>

    </div>


    <!-- TEACHER CARD -->

    <div class="card">


        <div class="card-header">

            <h3>
                👨‍🏫 শিক্ষক তালিকা
            </h3>

            <span class="count">

                মোট <?= $totalTeachers ?> জন

            </span>

        </div>


        <?php if (empty($teachers)): ?>

            <div class="empty">

                <div class="empty-icon">
                    👨‍🏫
                </div>

                <h3>
                    কোনো শিক্ষক পাওয়া যায়নি
                </h3>

                <p>
                    নতুন শিক্ষক যোগ করতে
                    উপরের বাটনে ক্লিক করুন।
                </p>

            </div>

        <?php else: ?>


            <div class="table-wrap">

                <table>

                    <thead>

                        <tr>

                            <th>
                                ছবি
                            </th>

                            <th>
                                শিক্ষক
                            </th>

                            <th>
                                পদবি
                            </th>

                            <th>
                                বিষয়
                            </th>

                            <th>
                                মোবাইল
                            </th>

                            <th>
                                Email
                            </th>

                            <th>
                                Joining Date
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


                    <?php foreach ($teachers as $teacher): ?>


                        <tr>


                            <!-- PHOTO -->

                            <td>

                                <?php if (
                                    !empty(
                                        $teacher["photo"]
                                    )
                                ): ?>

                                    <img
                                        src="../uploads/teachers/<?= htmlspecialchars(
                                            $teacher["photo"]
                                        ) ?>"
                                        alt="Teacher"
                                        class="teacher-photo"
                                    >

                                <?php else: ?>

                                    <div class="no-photo">
                                        👤
                                    </div>

                                <?php endif; ?>

                            </td>


                            <!-- NAME -->

                            <td>

                                <div class="teacher-name">

                                    <?= htmlspecialchars(
                                        $teacher["name"]
                                    ) ?>

                                </div>

                                <div class="teacher-id">

                                    ID:
                                    <?= htmlspecialchars(
                                        $teacher["teacher_id"]
                                    ) ?>

                                </div>

                            </td>


                            <!-- DESIGNATION -->

                            <td>

                                <?= !empty(
                                    $teacher["designation"]
                                )
                                    ? htmlspecialchars(
                                        $teacher["designation"]
                                    )
                                    : "—"
                                ?>

                            </td>


                            <!-- SUBJECT -->

                            <td>

                                <?= !empty(
                                    $teacher["subject"]
                                )
                                    ? htmlspecialchars(
                                        $teacher["subject"]
                                    )
                                    : "—"
                                ?>

                            </td>


                            <!-- PHONE -->

                            <td>

                                <?= !empty(
                                    $teacher["phone"]
                                )
                                    ? htmlspecialchars(
                                        $teacher["phone"]
                                    )
                                    : "—"
                                ?>

                            </td>


                            <!-- EMAIL -->

                            <td>

                                <?= !empty(
                                    $teacher["email"]
                                )
                                    ? htmlspecialchars(
                                        $teacher["email"]
                                    )
                                    : "—"
                                ?>

                            </td>


                            <!-- JOINING DATE -->

                            <td>

                                <?php if (
                                    !empty(
                                        $teacher["joining_date"]
                                    )
                                ): ?>

                                    <?php
                                    $date = strtotime(
                                        $teacher["joining_date"]
                                    );
                                    ?>

                                    <?= $date
                                        ? date(
                                            "d M Y",
                                            $date
                                        )
                                        : "—"
                                    ?>

                                <?php else: ?>

                                    —

                                <?php endif; ?>

                            </td>


                            <!-- STATUS -->

                            <td>

                                <?php if (
                                    $teacher["status"]
                                    === "active"
                                ): ?>

                                    <span
                                        class="badge badge-active"
                                    >
                                        Active
                                    </span>

                                <?php else: ?>

                                    <span
                                        class="badge badge-inactive"
                                    >
                                        Inactive
                                    </span>

                                <?php endif; ?>

                            </td>


                            <!-- ACTION -->

                            <td>

                                <div class="actions">


                                    <!-- EDIT -->

                                    <a
                                        href="teacher_edit.php?id=<?= (int)$teacher["id"] ?>"
                                        class="action edit"
                                    >
                                        ✏️ Edit
                                    </a>


                                    <!-- STATUS -->

                                    <a
                                        href="teachers.php?toggle=<?= (int)$teacher["id"] ?>"
                                        class="action status"
                                        onclick="return confirm('এই শিক্ষকের Status পরিবর্তন করতে চান?');"
                                    >
                                        🔄 Status
                                    </a>


                                    <!-- DELETE -->

                                    <a
                                        href="teachers.php?delete=<?= (int)$teacher["id"] ?>"
                                        class="action delete"
                                        onclick="return confirm('এই শিক্ষককে Delete করতে চান? এই কাজটি Undo করা যাবে না।');"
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