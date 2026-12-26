<?php
session_start();
require_once "../config/database.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

function e($value) {
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

/* =========================================================
   DELETE NEWS
========================================================= */

if (isset($_GET["delete"])) {

    $id = (int)$_GET["delete"];

    if ($id > 0) {

        $stmt = $pdo->prepare("
            SELECT featured_image
            FROM news
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$id]);

        $news = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($news) {

            try {

                $stmt = $pdo->prepare("
                    DELETE FROM news
                    WHERE id = ?
                ");

                $stmt->execute([$id]);

                if (!empty($news["featured_image"])) {

                    $filePath =
                        "../uploads/news/" .
                        basename($news["featured_image"]);

                    if (file_exists($filePath)) {
                        unlink($filePath);
                    }
                }

                header("Location: news.php?success=deleted");
                exit;

            } catch (PDOException $e) {

                header("Location: news.php?error=delete");
                exit;
            }
        }
    }

    header("Location: news.php");
    exit;
}


/* =========================================================
   TOGGLE STATUS
========================================================= */

if (isset($_GET["toggle"])) {

    $id = (int)$_GET["toggle"];

    if ($id > 0) {

        $stmt = $pdo->prepare("
            SELECT status
            FROM news
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$id]);

        $news = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($news) {

            $newStatus =
                ($news["status"] === "published")
                ? "draft"
                : "published";

            $stmt = $pdo->prepare("
                UPDATE news
                SET status = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $newStatus,
                $id
            ]);
        }
    }

    header("Location: news.php?success=toggled");
    exit;
}


/* =========================================================
   SEARCH
========================================================= */

$search = trim($_GET["search"] ?? "");


/* =========================================================
   QUERY NEWS
========================================================= */

$sql = "
    SELECT
        n.*,
        u.name AS creator_name
    FROM news n
    LEFT JOIN users u
        ON u.id = n.created_by
";

$params = [];

if ($search !== "") {

    $sql .= "
        WHERE
            n.title LIKE :search
            OR n.short_description LIKE :search
            OR n.content LIKE :search
    ";

    $params[":search"] = "%" . $search . "%";
}

$sql .= "
    ORDER BY
        n.publish_date DESC,
        n.id DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$newsList = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>News & Events Management</title>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f4f7fb;
    color: #1f2937;
}

.container {
    max-width: 1250px;
    margin: 30px auto;
    padding: 20px;
}

.header {
    background: #fff;
    padding: 25px;
    border-radius: 14px;
    box-shadow: 0 8px 25px rgba(0,0,0,0.07);

    display: flex;
    justify-content: space-between;
    align-items: center;

    gap: 15px;
    flex-wrap: wrap;

    margin-bottom: 20px;
}

.header h1 {
    margin: 0 0 6px;
    font-size: 28px;
}

.header p {
    margin: 0;
    color: #6b7280;
    font-size: 14px;
}

.add-btn {
    background: #2563eb;
    color: #fff;
    text-decoration: none;
    padding: 11px 17px;
    border-radius: 8px;
    font-size: 14px;
}

.add-btn:hover {
    background: #1d4ed8;
}


/* =================================================
   MESSAGE
================================================= */

.message {
    padding: 14px 16px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.success {
    background: #dcfce7;
    color: #166534;
}

.error {
    background: #fee2e2;
    color: #991b1b;
}


/* =================================================
   SEARCH
================================================= */

.search-box {
    background: #fff;
    padding: 18px;
    border-radius: 12px;
    margin-bottom: 20px;
    box-shadow: 0 6px 18px rgba(0,0,0,0.05);
}

.search-form {
    display: flex;
    gap: 10px;
}

.search-form input {
    flex: 1;
    padding: 11px 13px;
    border: 1px solid #d1d5db;
    border-radius: 8px;
    font-size: 14px;
}

.search-form button {
    border: none;
    background: #374151;
    color: #fff;
    padding: 11px 18px;
    border-radius: 8px;
    cursor: pointer;
}

.clear-btn {
    display: inline-flex;
    align-items: center;
    text-decoration: none;
    background: #e5e7eb;
    color: #111827;
    padding: 11px 15px;
    border-radius: 8px;
}


/* =================================================
   TABLE
================================================= */

.table-card {
    background: #fff;
    border-radius: 14px;
    overflow-x: auto;
    box-shadow: 0 8px 25px rgba(0,0,0,0.07);
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 950px;
}

thead {
    background: #f3f4f6;
}

th,
td {
    padding: 14px 12px;
    text-align: left;
    border-bottom: 1px solid #e5e7eb;
    vertical-align: middle;
}

th {
    font-size: 13px;
    color: #374151;
}

td {
    font-size: 14px;
}

.news-image {
    width: 90px;
    height: 65px;
    object-fit: cover;
    border-radius: 8px;
    background: #e5e7eb;
}

.no-image {
    width: 90px;
    height: 65px;
    border-radius: 8px;
    background: #e5e7eb;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 25px;
    color: #9ca3af;
}

.title {
    font-weight: bold;
    color: #111827;
    max-width: 280px;
}

.description {
    color: #6b7280;
    font-size: 13px;
    max-width: 300px;
}

.date {
    white-space: nowrap;
    color: #4b5563;
}

.status {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
}

.status-published {
    background: #dcfce7;
    color: #166534;
}

.status-draft {
    background: #fef3c7;
    color: #92400e;
}


/* =================================================
   ACTIONS
================================================= */

.actions {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
}

.action {
    text-decoration: none;
    padding: 7px 10px;
    border-radius: 6px;
    font-size: 12px;
}

.edit {
    background: #dbeafe;
    color: #1d4ed8;
}

.toggle {
    background: #fef3c7;
    color: #92400e;
}

.delete {
    background: #fee2e2;
    color: #b91c1c;
}


/* =================================================
   EMPTY
================================================= */

.empty {
    padding: 60px 20px;
    text-align: center;
    color: #6b7280;
}

.empty-icon {
    font-size: 50px;
    margin-bottom: 10px;
}


/* =================================================
   RESPONSIVE
================================================= */

@media (max-width: 600px) {

    .container {
        padding: 10px;
        margin: 15px auto;
    }

    .header {
        padding: 20px;
    }

    .header h1 {
        font-size: 23px;
    }

    .search-form {
        flex-direction: column;
    }

    .search-form button,
    .clear-btn {
        justify-content: center;
    }
}

</style>

</head>

<body>

<div class="container">


<!-- =================================================
     HEADER
================================================= -->

<div class="header">

    <div>

        <h1>
            📰 News & Events
        </h1>

        <p>
            Manage school news, events and announcements.
        </p>

    </div>

    <a
        href="news_add.php"
        class="add-btn"
    >
        ➕ Add News / Event
    </a>

</div>


<!-- =================================================
     MESSAGES
================================================= -->

<?php if (isset($_GET["success"])): ?>

    <div class="message success">

        <?php if ($_GET["success"] === "deleted"): ?>

            🗑️ News deleted successfully.

        <?php elseif ($_GET["success"] === "toggled"): ?>

            🔄 News status updated successfully.

        <?php elseif ($_GET["success"] === "added"): ?>

            ✅ News added successfully.

        <?php elseif ($_GET["success"] === "updated"): ?>

            ✅ News updated successfully.

        <?php endif; ?>

    </div>

<?php endif; ?>


<?php if (isset($_GET["error"]) && $_GET["error"] === "delete"): ?>

    <div class="message error">
        ❌ Failed to delete news.
    </div>

<?php endif; ?>


<!-- =================================================
     SEARCH
================================================= -->

<div class="search-box">

    <form
        method="GET"
        class="search-form"
    >

        <input
            type="text"
            name="search"
            value="<?= e($search) ?>"
            placeholder="Search news or events..."
        >

        <button type="submit">
            🔍 Search
        </button>

        <?php if ($search !== ""): ?>

            <a
                href="news.php"
                class="clear-btn"
            >
                Clear
            </a>

        <?php endif; ?>

    </form>

</div>


<!-- =================================================
     NEWS TABLE
================================================= -->

<div class="table-card">

<?php if (!empty($newsList)): ?>

<table>

<thead>

<tr>

    <th>Image</th>

    <th>Title</th>

    <th>Description</th>

    <th>Publish Date</th>

    <th>Created By</th>

    <th>Status</th>

    <th>Actions</th>

</tr>

</thead>

<tbody>

<?php foreach ($newsList as $item): ?>

<tr>


    <!-- IMAGE -->

    <td>

        <?php if (!empty($item["featured_image"])): ?>

            <img
                src="../uploads/news/<?= e(basename($item["featured_image"])) ?>"
                alt="<?= e($item["title"]) ?>"
                class="news-image"
            >

        <?php else: ?>

            <div class="no-image">
                📰
            </div>

        <?php endif; ?>

    </td>


    <!-- TITLE -->

    <td>

        <div class="title">

            <?= e($item["title"]) ?>

        </div>

    </td>


    <!-- DESCRIPTION -->

    <td>

        <div class="description">

            <?= e(
                mb_strimwidth(
                    strip_tags($item["short_description"] ?? ""),
                    0,
                    100,
                    "..."
                )
            ) ?>

        </div>

    </td>


    <!-- DATE -->

    <td>

        <div class="date">

            <?= e($item["publish_date"]) ?>

        </div>

    </td>


    <!-- CREATOR -->

    <td>

        <?= e(
            $item["creator_name"] ?: "Unknown"
        ) ?>

    </td>


    <!-- STATUS -->

    <td>

        <span
            class="status
            <?= $item["status"] === "published"
                ? "status-published"
                : "status-draft" ?>"
        >

            <?= $item["status"] === "published"
                ? "Published"
                : "Draft" ?>

        </span>

    </td>


    <!-- ACTIONS -->

    <td>

        <div class="actions">

            <a
                href="news_edit.php?id=<?= (int)$item["id"] ?>"
                class="action edit"
            >
                ✏️ Edit
            </a>


            <a
                href="news.php?toggle=<?= (int)$item["id"] ?>"
                class="action toggle"
            >
                <?= $item["status"] === "published"
                    ? "🔒 Draft"
                    : "🌐 Publish" ?>
            </a>


            <a
                href="news.php?delete=<?= (int)$item["id"] ?>"
                class="action delete"
                onclick="return confirm(
                    'Are you sure you want to delete this news?'
                );"
            >
                🗑️ Delete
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
            📰
        </div>

        <h3>
            No News Found
        </h3>

        <p>
            Add your first school news or event.
        </p>

    </div>

<?php endif; ?>

</div>


</div>

</body>

</html>