<?php
session_start();
require_once "../config/database.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

/* =========================
   Helper
========================= */
function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* =========================
   Delete Album
========================= */
if (isset($_GET["delete"])) {

    $delete_id = (int)$_GET["delete"];

    if ($delete_id > 0) {

        try {

            /* Get cover image */
            $stmt = $pdo->prepare("
                SELECT cover_image
                FROM gallery_albums
                WHERE id = ?
            ");

            $stmt->execute([$delete_id]);

            $album = $stmt->fetch(PDO::FETCH_ASSOC);

            /* Get all gallery images */
            $stmt = $pdo->prepare("
                SELECT image_path
                FROM gallery_images
                WHERE album_id = ?
            ");

            $stmt->execute([$delete_id]);

            $images = $stmt->fetchAll(PDO::FETCH_ASSOC);

            /* Delete database record
               gallery_images will be deleted automatically
               because of ON DELETE CASCADE.
            */
            $stmt = $pdo->prepare("
                DELETE FROM gallery_albums
                WHERE id = ?
            ");

            $stmt->execute([$delete_id]);

            /* Delete cover image file */
            if (
                $album &&
                !empty($album["cover_image"])
            ) {

                $cover_file =
                    "../uploads/gallery/" .
                    basename($album["cover_image"]);

                if (is_file($cover_file)) {
                    @unlink($cover_file);
                }
            }

            /* Delete gallery image files */
            foreach ($images as $image) {

                if (!empty($image["image_path"])) {

                    $image_file =
                        "../uploads/gallery/" .
                        basename($image["image_path"]);

                    if (is_file($image_file)) {
                        @unlink($image_file);
                    }
                }
            }

            header("Location: gallery_albums.php?success=deleted");
            exit;

        } catch (PDOException $e) {

            header("Location: gallery_albums.php?error=delete");
            exit;
        }
    }
}


/* =========================
   Toggle Album Status
========================= */
if (isset($_GET["toggle"])) {

    $toggle_id = (int)$_GET["toggle"];

    if ($toggle_id > 0) {

        $stmt = $pdo->prepare("
            SELECT status
            FROM gallery_albums
            WHERE id = ?
        ");

        $stmt->execute([$toggle_id]);

        $album = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($album) {

            if ($album["status"] === "published") {

                $new_status = "archived";

            } else {

                $new_status = "published";
            }

            $stmt = $pdo->prepare("
                UPDATE gallery_albums
                SET status = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $new_status,
                $toggle_id
            ]);
        }

        header("Location: gallery_albums.php?success=toggled");
        exit;
    }
}


/* =========================
   Search
========================= */
$search = trim($_GET["search"] ?? "");


/* =========================
   Album Query
========================= */
$sql = "
    SELECT
        ga.id,
        ga.title,
        ga.description,
        ga.event_date,
        ga.cover_image,
        ga.status,
        ga.created_at,

        u.name AS creator_name,

        (
            SELECT COUNT(*)
            FROM gallery_images gi
            WHERE gi.album_id = ga.id
        ) AS image_count

    FROM gallery_albums ga

    LEFT JOIN users u
        ON u.id = ga.created_by

    WHERE 1=1
";

$params = [];

if ($search !== "") {

    $sql .= "
        AND (
            ga.title LIKE ?
            OR ga.description LIKE ?
        )
    ";

    $params[] = "%" . $search . "%";
    $params[] = "%" . $search . "%";
}

$sql .= "
    ORDER BY
        COALESCE(ga.event_date, '1000-01-01') DESC,
        ga.id DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$albums = $stmt->fetchAll(PDO::FETCH_ASSOC);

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
        Gallery Albums - Admin
    </title>

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f4f7fb;
            font-family:
                Arial,
                Helvetica,
                sans-serif;
            color: #222;
        }

        .container {
            max-width: 1200px;
            margin: 30px auto;
            padding: 0 15px;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }

        .header h2 {
            margin: 0;
        }

        .btn {
            display: inline-block;
            padding: 10px 16px;
            border-radius: 7px;
            text-decoration: none;
            border: none;
            cursor: pointer;
            font-size: 14px;
        }

        .btn-primary {
            background: #2563eb;
            color: #fff;
        }

        .btn-primary:hover {
            background: #1d4ed8;
        }

        .btn-edit {
            background: #f59e0b;
            color: #fff;
        }

        .btn-edit:hover {
            background: #d97706;
        }

        .btn-delete {
            background: #dc2626;
            color: #fff;
        }

        .btn-delete:hover {
            background: #b91c1c;
        }

        .btn-status {
            background: #16a34a;
            color: #fff;
        }

        .btn-status:hover {
            background: #15803d;
        }

        .search-box {
            background: #fff;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow:
                0 3px 12px rgba(0,0,0,0.06);
        }

        .search-form {
            display: flex;
            gap: 10px;
        }

        .search-form input {
            flex: 1;
            padding: 11px 12px;
            border: 1px solid #d7dce3;
            border-radius: 7px;
            font-size: 15px;
        }

        .search-form input:focus {
            outline: none;
            border-color: #2563eb;
        }

        .table-card {
            background: #fff;
            border-radius: 12px;
            padding: 15px;
            box-shadow:
                0 3px 15px rgba(0,0,0,0.07);
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 950px;
            border-collapse: collapse;
        }

        th,
        td {
            padding: 12px;
            border-bottom: 1px solid #e5e7eb;
            text-align: left;
            vertical-align: middle;
        }

        th {
            background: #f8fafc;
        }

        .cover {
            width: 90px;
            height: 65px;
            object-fit: cover;
            border-radius: 7px;
            border: 1px solid #ddd;
        }

        .no-cover {
            width: 90px;
            height: 65px;
            border-radius: 7px;
            background: #e5e7eb;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #777;
            font-size: 12px;
        }

        .title {
            font-weight: 700;
        }

        .description {
            color: #666;
            font-size: 13px;
            margin-top: 5px;
            max-width: 300px;
        }

        .badge {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .published {
            background: #dcfce7;
            color: #166534;
        }

        .draft {
            background: #fef3c7;
            color: #92400e;
        }

        .archived {
            background: #e5e7eb;
            color: #374151;
        }

        .actions {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
        }

        .alert {
            padding: 13px 15px;
            border-radius: 8px;
            margin-bottom: 18px;
        }

        .alert-success {
            background: #dcfce7;
            color: #166534;
        }

        .alert-error {
            background: #fee2e2;
            color: #991b1b;
        }

        .empty {
            text-align: center;
            padding: 50px 20px;
            color: #777;
        }

        @media (max-width: 700px) {

            .container {
                margin: 15px auto;
            }

            .search-form {
                flex-direction: column;
            }

            .search-form .btn {
                width: 100%;
            }

            .header {
                align-items: stretch;
            }

            .header .btn {
                text-align: center;
            }
        }

    </style>

</head>

<body>

<div class="container">

    <!-- Header -->
    <div class="header">

        <div>
            <h2>🖼️ Gallery Albums</h2>

            <p>
                স্কুলের ছবি ও অনুষ্ঠানের Album পরিচালনা করুন।
            </p>
        </div>

        <a
            href="gallery_album_add.php"
            class="btn btn-primary"
        >
            ➕ Add New Album
        </a>

    </div>


    <!-- Messages -->

    <?php if (isset($_GET["success"])): ?>

        <?php if ($_GET["success"] === "deleted"): ?>

            <div class="alert alert-success">
                ✅ Album সফলভাবে Delete করা হয়েছে।
            </div>

        <?php elseif ($_GET["success"] === "toggled"): ?>

            <div class="alert alert-success">
                ✅ Album Status সফলভাবে পরিবর্তন করা হয়েছে।
            </div>

        <?php elseif ($_GET["success"] === "added"): ?>

            <div class="alert alert-success">
                ✅ নতুন Album সফলভাবে তৈরি হয়েছে।
            </div>

        <?php elseif ($_GET["success"] === "updated"): ?>

            <div class="alert alert-success">
                ✅ Album সফলভাবে Update হয়েছে।
            </div>

        <?php endif; ?>

    <?php endif; ?>


    <?php if (isset($_GET["error"])): ?>

        <div class="alert alert-error">
            ❌ Album Delete করতে সমস্যা হয়েছে।
        </div>

    <?php endif; ?>


    <!-- Search -->

    <div class="search-box">

        <form
            method="GET"
            class="search-form"
        >

            <input
                type="text"
                name="search"
                value="<?= e($search) ?>"
                placeholder="Album title বা description দিয়ে Search করুন..."
            >

            <button
                type="submit"
                class="btn btn-primary"
            >
                🔍 Search
            </button>

            <?php if ($search !== ""): ?>

                <a
                    href="gallery_albums.php"
                    class="btn"
                    style="background:#e5e7eb;color:#222;"
                >
                    Clear
                </a>

            <?php endif; ?>

        </form>

    </div>


    <!-- Album List -->

    <div class="table-card">

        <?php if (!empty($albums)): ?>

            <table>

                <thead>

                    <tr>

                        <th>
                            Cover
                        </th>

                        <th>
                            Album
                        </th>

                        <th>
                            Event Date
                        </th>

                        <th>
                            Photos
                        </th>

                        <th>
                            Created By
                        </th>

                        <th>
                            Status
                        </th>

                        <th>
                            Actions
                        </th>

                    </tr>

                </thead>

                <tbody>

                <?php foreach ($albums as $album): ?>

                    <tr>

                        <!-- Cover -->

                        <td>

                            <?php if (
                                !empty(
                                    $album["cover_image"]
                                )
                            ): ?>

                                <img
                                    src="../uploads/gallery/<?= e(
                                        basename(
                                            $album["cover_image"]
                                        )
                                    ) ?>"
                                    class="cover"
                                    alt="Cover"
                                >

                            <?php else: ?>

                                <div class="no-cover">
                                    No Cover
                                </div>

                            <?php endif; ?>

                        </td>


                        <!-- Album -->

                        <td>

                            <div class="title">
                                <?= e(
                                    $album["title"]
                                ) ?>
                            </div>

                            <?php if (
                                !empty(
                                    $album["description"]
                                )
                            ): ?>

                                <div class="description">

                                    <?= e(
                                        mb_strimwidth(
                                            $album["description"],
                                            0,
                                            100,
                                            "..."
                                        )
                                    ) ?>

                                </div>

                            <?php endif; ?>

                        </td>


                        <!-- Event Date -->

                        <td>

                            <?php if (
                                !empty(
                                    $album["event_date"]
                                )
                            ): ?>

                                <?= e(
                                    date(
                                        "d M Y",
                                        strtotime(
                                            $album["event_date"]
                                        )
                                    )
                                ) ?>

                            <?php else: ?>

                                <span style="color:#999;">
                                    —
                                </span>

                            <?php endif; ?>

                        </td>


                        <!-- Photo Count -->

                        <td>

                            📸
                            <?= (int)$album["image_count"] ?>

                        </td>


                        <!-- Creator -->

                        <td>

                            <?= e(
                                $album["creator_name"]
                                ?: "Admin"
                            ) ?>

                        </td>


                        <!-- Status -->

                        <td>

                            <?php if (
                                $album["status"] ===
                                "published"
                            ): ?>

                                <span
                                    class="badge published"
                                >
                                    Published
                                </span>

                            <?php elseif (
                                $album["status"] ===
                                "draft"
                            ): ?>

                                <span
                                    class="badge draft"
                                >
                                    Draft
                                </span>

                            <?php else: ?>

                                <span
                                    class="badge archived"
                                >
                                    Archived
                                </span>

                            <?php endif; ?>

                        </td>


                        <!-- Actions -->

                        <td>

                            <div class="actions">

                                <a
                                    href="gallery_album_edit.php?id=<?= (int)$album["id"] ?>"
                                    class="btn btn-edit"
                                >
                                    ✏️ Edit
                                </a>


                                <a
                                    href="gallery_album_images.php?album_id=<?= (int)$album["id"] ?>"
                                    class="btn btn-primary"
                                >
                                    📸 Photos
                                </a>


                                <a
                                    href="gallery_albums.php?toggle=<?= (int)$album["id"] ?>"
                                    class="btn btn-status"
                                    onclick="return confirm('এই Album-এর Status পরিবর্তন করতে চান?');"
                                >
                                    🔄 Status
                                </a>


                                <a
                                    href="gallery_albums.php?delete=<?= (int)$album["id"] ?>"
                                    class="btn btn-delete"
                                    onclick="return confirm('⚠️ এই Album এবং এর সব ছবি Delete করতে চান? এই কাজটি Undo করা যাবে না।');"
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

                <h3>
                    📭 কোনো Gallery Album পাওয়া যায়নি
                </h3>

                <p>
                    নতুন Album তৈরি করতে
                    <strong>Add New Album</strong>
                    বাটনে ক্লিক করুন।
                </p>

            </div>

        <?php endif; ?>

    </div>

</div>

</body>

</html>