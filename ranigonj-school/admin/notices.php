<?php

session_start();

require_once "../config/database.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}


/* =========================================================
   DELETE NOTICE
========================================================= */

if (isset($_GET["delete"])) {

    $id = (int) $_GET["delete"];

    if ($id > 0) {

        $stmt = $pdo->prepare("
            DELETE FROM notices
            WHERE id = ?
        ");

        $stmt->execute([$id]);
    }

    header("Location: notices.php");
    exit;
}


/* =========================================================
   PUBLISH / UNPUBLISH
========================================================= */

if (isset($_GET["toggle"])) {

    $id = (int) $_GET["toggle"];

    if ($id > 0) {

        $stmt = $pdo->prepare("
            SELECT status
            FROM notices
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$id]);

        $notice = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($notice) {

            if ($notice["status"] === "published") {
                $newStatus = "draft";
            } else {
                $newStatus = "published";
            }

            $update = $pdo->prepare("
                UPDATE notices
                SET status = ?,
                    updated_at = NOW()
                WHERE id = ?
            ");

            $update->execute([
                $newStatus,
                $id
            ]);
        }
    }

    header("Location: notices.php");
    exit;
}


/* =========================================================
   FETCH NOTICES
========================================================= */

$stmt = $pdo->query("
    SELECT
        id,
        title,
        description,
        notice_file,
        publish_date,
        expiry_date,
        is_important,
        status,
        created_by,
        created_at,
        updated_at
    FROM notices
    ORDER BY
        is_important DESC,
        publish_date DESC,
        id DESC
");

$notices = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>

<html lang="bn">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>Notice Management - Ranigonj High School</title>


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

    background: #f4f7f9;

    color: #17202a;
}


/* ================= HEADER ================= */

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

    flex-wrap: wrap;

    gap: 10px;
}

.school-name {

    font-size: 21px;

    font-weight: bold;
}

.dashboard-btn {

    color: white;

    text-decoration: none;

    background:
        rgba(255,255,255,.15);

    padding: 9px 15px;

    border-radius: 8px;

    transition: .2s;
}

.dashboard-btn:hover {

    background:
        rgba(255,255,255,.25);
}


/* ================= CONTAINER ================= */

.container {

    max-width: 1250px;

    margin: auto;

    padding: 25px;
}


/* ================= TOP ================= */

.top-section {

    display: flex;

    justify-content: space-between;

    align-items: center;

    gap: 15px;

    margin-bottom: 22px;

    flex-wrap: wrap;
}

.title-area h1 {

    margin: 0;

    font-size: 28px;
}

.title-area p {

    margin: 6px 0 0;

    color: #6c757d;
}

.add-btn {

    display: inline-block;

    background: #087f5b;

    color: white;

    text-decoration: none;

    padding: 12px 18px;

    border-radius: 9px;

    font-weight: bold;

    transition: .2s;
}

.add-btn:hover {

    background: #056344;

    transform: translateY(-1px);
}


/* ================= CARD ================= */

.card {

    background: white;

    border-radius: 15px;

    overflow: hidden;

    box-shadow:
        0 6px 25px rgba(0,0,0,.06);
}


/* ================= TABLE ================= */

.table-wrapper {

    width: 100%;

    overflow-x: auto;
}

table {

    width: 100%;

    min-width: 950px;

    border-collapse: collapse;
}

th {

    background: #f7faf9;

    color: #495057;

    font-size: 13px;

    padding: 14px;

    text-align: left;

    border-bottom: 1px solid #e9ecef;
}

td {

    padding: 14px;

    border-bottom: 1px solid #eeeeee;

    vertical-align: middle;

    font-size: 14px;
}

tr:hover td {

    background: #fafdfb;
}


/* ================= NOTICE TITLE ================= */

.notice-title {

    font-weight: bold;

    color: #17202a;

    max-width: 330px;

    line-height: 1.5;
}

.notice-important {

    display: inline-block;

    margin-left: 6px;

    padding: 3px 7px;

    background: #ffe3e3;

    color: #c92a2a;

    border-radius: 20px;

    font-size: 10px;

    font-weight: bold;

    vertical-align: middle;
}

.description {

    margin-top: 5px;

    color: #868e96;

    font-size: 12px;

    max-width: 350px;

    white-space: nowrap;

    overflow: hidden;

    text-overflow: ellipsis;
}


/* ================= DATE ================= */

.date {

    white-space: nowrap;

    color: #495057;
}

.expiry {

    font-size: 12px;

    color: #868e96;

    margin-top: 4px;
}


/* ================= STATUS ================= */

.status {

    display: inline-block;

    padding: 6px 11px;

    border-radius: 20px;

    font-size: 12px;

    font-weight: bold;

    white-space: nowrap;
}

.status-published {

    background: #d3f9d8;

    color: #2b8a3e;
}

.status-draft {

    background: #fff3bf;

    color: #8d6b00;
}

.status-archived {

    background: #e9ecef;

    color: #495057;
}


/* ================= FILE ================= */

.file-btn {

    display: inline-block;

    text-decoration: none;

    background: #e7f5ff;

    color: #1971c2;

    padding: 7px 10px;

    border-radius: 7px;

    font-size: 12px;

    font-weight: bold;
}


/* ================= ACTION ================= */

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

    white-space: nowrap;
}

.edit {

    background: #e7f0ff;

    color: #1864ab;
}

.toggle {

    background: #e6fcf5;

    color: #087f5b;
}

.delete {

    background: #fff0f0;

    color: #c92a2a;
}


/* ================= EMPTY ================= */

.empty {

    padding: 70px 20px;

    text-align: center;

    color: #868e96;
}

.empty-icon {

    font-size: 50px;

    margin-bottom: 12px;
}

.empty strong {

    display: block;

    color: #495057;

    font-size: 17px;
}

.empty p {

    margin-top: 7px;
}


/* ================= MOBILE ================= */

@media (max-width: 600px) {

    .container {

        padding: 14px;
    }

    .header {

        padding: 15px;
    }

    .title-area h1 {

        font-size: 23px;
    }

    .add-btn {

        width: 100%;

        text-align: center;
    }
}

</style>

</head>


<body>


<!-- ================= HEADER ================= -->

<header class="header">

    <div class="school-name">
        🏫 Ranigonj High School
    </div>

    <a
        href="dashboard.php"
        class="dashboard-btn"
    >
        ← Dashboard
    </a>

</header>


<!-- ================= MAIN ================= -->

<div class="container">


    <div class="top-section">

        <div class="title-area">

            <h1>
                📢 Notice Management
            </h1>

            <p>
                স্কুলের সকল Notice পরিচালনা করুন
            </p>

        </div>


        <a
            href="notice_add.php"
            class="add-btn"
        >
            ➕ Add New Notice
        </a>

    </div>


    <div class="card">


        <?php if (!empty($notices)): ?>


            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>

                            <th>
                                Notice
                            </th>

                            <th>
                                Publish Date
                            </th>

                            <th>
                                Expiry Date
                            </th>

                            <th>
                                Status
                            </th>

                            <th>
                                File
                            </th>

                            <th>
                                Action
                            </th>

                        </tr>

                    </thead>


                    <tbody>


                    <?php foreach ($notices as $notice): ?>


                        <tr>


                            <!-- NOTICE -->

                            <td>

                                <div class="notice-title">

                                    <?= htmlspecialchars(
                                        $notice["title"]
                                    ) ?>


                                    <?php if (
                                        (int)$notice["is_important"] === 1
                                    ): ?>

                                        <span class="notice-important">
                                            IMPORTANT
                                        </span>

                                    <?php endif; ?>

                                </div>


                                <?php if (
                                    !empty($notice["description"])
                                ): ?>

                                    <div class="description">

                                        <?= htmlspecialchars(
                                            $notice["description"]
                                        ) ?>

                                    </div>

                                <?php endif; ?>

                            </td>


                            <!-- PUBLISH DATE -->

                            <td>

                                <div class="date">

                                    <?= date(
                                        "d M Y",
                                        strtotime(
                                            $notice["publish_date"]
                                        )
                                    ) ?>

                                </div>

                            </td>


                            <!-- EXPIRY DATE -->

                            <td>

                                <?php if (
                                    !empty($notice["expiry_date"])
                                ): ?>

                                    <div class="date">

                                        <?= date(
                                            "d M Y",
                                            strtotime(
                                                $notice["expiry_date"]
                                            )
                                        ) ?>

                                    </div>

                                <?php else: ?>

                                    <span style="color:#adb5bd;">
                                        No Expiry
                                    </span>

                                <?php endif; ?>

                            </td>


                            <!-- STATUS -->

                            <td>

                                <?php

                                $status =
                                    $notice["status"];

                                if ($status === "published"):

                                ?>

                                    <span
                                        class="status status-published"
                                    >
                                        🟢 Published
                                    </span>

                                <?php
                                elseif ($status === "archived"):
                                ?>

                                    <span
                                        class="status status-archived"
                                    >
                                        ⚫ Archived
                                    </span>

                                <?php else: ?>

                                    <span
                                        class="status status-draft"
                                    >
                                        🟡 Draft
                                    </span>

                                <?php endif; ?>

                            </td>


                            <!-- FILE -->

                            <td>

                                <?php if (
                                    !empty($notice["notice_file"])
                                ): ?>

                                    <a
                                        href="../uploads/notices/<?= htmlspecialchars(
                                            $notice["notice_file"]
                                        ) ?>"
                                        target="_blank"
                                        class="file-btn"
                                    >
                                        📄 View
                                    </a>

                                <?php else: ?>

                                    <span style="color:#adb5bd;">
                                        —
                                    </span>

                                <?php endif; ?>

                            </td>


                            <!-- ACTION -->

                            <td>

                                <div class="actions">


                                    <a
                                        href="notice_edit.php?id=<?= (int)$notice["id"] ?>"
                                        class="action edit"
                                    >
                                        ✏️ Edit
                                    </a>


                                    <?php if (
                                        $status !== "archived"
                                    ): ?>

                                        <a
                                            href="notices.php?toggle=<?= (int)$notice["id"] ?>"
                                            class="action toggle"
                                            onclick="return confirm('এই Notice-এর Publish Status পরিবর্তন করবেন?');"
                                        >

                                            <?=
                                                $status === "published"
                                                ? "🔴 Unpublish"
                                                : "🟢 Publish"
                                            ?>

                                        </a>

                                    <?php endif; ?>


                                    <a
                                        href="notices.php?delete=<?= (int)$notice["id"] ?>"
                                        class="action delete"
                                        onclick="return confirm('এই Notice স্থায়ীভাবে Delete করতে চান?');"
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


        <?php else: ?>


            <div class="empty">

                <div class="empty-icon">
                    📢
                </div>

                <strong>
                    এখনো কোনো Notice যোগ করা হয়নি।
                </strong>

                <p>
                    নতুন Notice তৈরি করতে
                    <b>Add New Notice</b>
                    বাটনে ক্লিক করুন।
                </p>

            </div>


        <?php endif; ?>


    </div>


</div>


</body>

</html>