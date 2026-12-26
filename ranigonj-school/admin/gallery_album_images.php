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

$uploadDir = "../uploads/gallery/";

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

$errors = [];

/* =========================================================
   GET ALBUM ID
========================================================= */

$album_id = isset($_GET["album_id"]) ? (int)$_GET["album_id"] : 0;

if ($album_id <= 0) {
    header("Location: gallery_albums.php");
    exit;
}

/* =========================================================
   FETCH ALBUM
========================================================= */

$stmt = $pdo->prepare("
    SELECT *
    FROM gallery_albums
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$album_id]);

$album = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$album) {
    header("Location: gallery_albums.php");
    exit;
}

/* =========================================================
   DELETE IMAGE
========================================================= */

if (isset($_GET["delete"])) {

    $image_id = (int)$_GET["delete"];

    if ($image_id > 0) {

        $stmt = $pdo->prepare("
            SELECT image_path
            FROM gallery_images
            WHERE id = ?
              AND album_id = ?
            LIMIT 1
        ");

        $stmt->execute([
            $image_id,
            $album_id
        ]);

        $image = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($image) {

            try {

                $stmt = $pdo->prepare("
                    DELETE FROM gallery_images
                    WHERE id = ?
                      AND album_id = ?
                ");

                $stmt->execute([
                    $image_id,
                    $album_id
                ]);

                $filePath = $uploadDir . basename($image["image_path"]);

                if (file_exists($filePath)) {
                    unlink($filePath);
                }

                header(
                    "Location: gallery_album_images.php?album_id=" .
                    $album_id .
                    "&success=deleted"
                );

                exit;

            } catch (PDOException $e) {

                header(
                    "Location: gallery_album_images.php?album_id=" .
                    $album_id .
                    "&error=delete"
                );

                exit;
            }
        }
    }

    header(
        "Location: gallery_album_images.php?album_id=" .
        $album_id
    );

    exit;
}

/* =========================================================
   TOGGLE IMAGE STATUS
========================================================= */

if (isset($_GET["toggle"])) {

    $image_id = (int)$_GET["toggle"];

    if ($image_id > 0) {

        $stmt = $pdo->prepare("
            SELECT status
            FROM gallery_images
            WHERE id = ?
              AND album_id = ?
            LIMIT 1
        ");

        $stmt->execute([
            $image_id,
            $album_id
        ]);

        $image = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($image) {

            $newStatus =
                ($image["status"] === "published")
                ? "hidden"
                : "published";

            $stmt = $pdo->prepare("
                UPDATE gallery_images
                SET status = ?
                WHERE id = ?
                  AND album_id = ?
            ");

            $stmt->execute([
                $newStatus,
                $image_id,
                $album_id
            ]);
        }
    }

    header(
        "Location: gallery_album_images.php?album_id=" .
        $album_id .
        "&success=toggled"
    );

    exit;
}

/* =========================================================
   UPDATE IMAGE DETAILS
========================================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST"
    && isset($_POST["update_image"])) {

    $image_id = (int)($_POST["image_id"] ?? 0);

    $caption = trim($_POST["caption"] ?? "");

    $sort_order = (int)($_POST["sort_order"] ?? 0);

    $status = $_POST["status"] ?? "published";

    if ($image_id <= 0) {
        $errors[] = "Invalid image.";
    }

    if ($sort_order < 0) {
        $errors[] = "Sort order cannot be negative.";
    }

    if (!in_array($status, ["published", "hidden"], true)) {
        $errors[] = "Invalid image status.";
    }

    if (empty($errors)) {

        $stmt = $pdo->prepare("
            SELECT id
            FROM gallery_images
            WHERE id = ?
              AND album_id = ?
            LIMIT 1
        ");

        $stmt->execute([
            $image_id,
            $album_id
        ]);

        if (!$stmt->fetch()) {

            $errors[] = "Image not found.";

        } else {

            try {

                $stmt = $pdo->prepare("
                    UPDATE gallery_images
                    SET
                        caption = :caption,
                        sort_order = :sort_order,
                        status = :status
                    WHERE id = :id
                      AND album_id = :album_id
                ");

                $stmt->execute([
                    ":caption"   => $caption !== "" ? $caption : null,
                    ":sort_order" => $sort_order,
                    ":status"    => $status,
                    ":id"        => $image_id,
                    ":album_id"  => $album_id
                ]);

                header(
                    "Location: gallery_album_images.php?album_id=" .
                    $album_id .
                    "&success=updated"
                );

                exit;

            } catch (PDOException $e) {

                $errors[] = "Failed to update image.";
            }
        }
    }
}

/* =========================================================
   UPLOAD MULTIPLE IMAGES
========================================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST"
    && isset($_POST["upload_images"])) {

    if (
        !isset($_FILES["images"]) ||
        !isset($_FILES["images"]["name"]) ||
        empty($_FILES["images"]["name"][0])
    ) {

        $errors[] = "Please select at least one image.";

    } else {

        $files = $_FILES["images"];

        $allowedMime = [
            "image/jpeg" => "jpg",
            "image/png"  => "png",
            "image/gif"  => "gif",
            "image/webp" => "webp"
        ];

        $uploadedCount = 0;

        $maxSize = 5 * 1024 * 1024;

        for ($i = 0; $i < count($files["name"]); $i++) {

            if ($files["error"][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            if ($files["error"][$i] !== UPLOAD_ERR_OK) {
                $errors[] =
                    "Upload failed for: " .
                    $files["name"][$i];

                continue;
            }

            if ($files["size"][$i] > $maxSize) {

                $errors[] =
                    $files["name"][$i] .
                    " exceeds 5 MB.";

                continue;
            }

            $tmpName = $files["tmp_name"][$i];

            $imageInfo = @getimagesize($tmpName);

            if ($imageInfo === false) {

                $errors[] =
                    $files["name"][$i] .
                    " is not a valid image.";

                continue;
            }

            $mime = $imageInfo["mime"];

            if (!isset($allowedMime[$mime])) {

                $errors[] =
                    $files["name"][$i] .
                    " has an unsupported image type.";

                continue;
            }

            $extension = $allowedMime[$mime];

            $fileName =
                "gallery_" .
                time() .
                "_" .
                bin2hex(random_bytes(6)) .
                "_" .
                $i .
                "." .
                $extension;

            $destination = $uploadDir . $fileName;

            if (!move_uploaded_file($tmpName, $destination)) {

                $errors[] =
                    "Could not save: " .
                    $files["name"][$i];

                continue;
            }

            try {

                /* Get next sort order */

                $stmt = $pdo->prepare("
                    SELECT COALESCE(MAX(sort_order), 0)
                    FROM gallery_images
                    WHERE album_id = ?
                ");

                $stmt->execute([$album_id]);

                $nextSort = (int)$stmt->fetchColumn() + 1;

                $stmt = $pdo->prepare("
                    INSERT INTO gallery_images
                    (
                        album_id,
                        image_path,
                        caption,
                        sort_order,
                        status,
                        uploaded_by
                    )
                    VALUES
                    (
                        :album_id,
                        :image_path,
                        NULL,
                        :sort_order,
                        'published',
                        :uploaded_by
                    )
                ");

                $stmt->execute([
                    ":album_id"    => $album_id,
                    ":image_path"  => $fileName,
                    ":sort_order"  => $nextSort,
                    ":uploaded_by" => $_SESSION["user_id"]
                ]);

                $uploadedCount++;

            } catch (PDOException $e) {

                if (file_exists($destination)) {
                    unlink($destination);
                }

                $errors[] =
                    "Database error while saving: " .
                    $files["name"][$i];
            }
        }

        if ($uploadedCount > 0 && empty($errors)) {

            header(
                "Location: gallery_album_images.php?album_id=" .
                $album_id .
                "&success=uploaded"
            );

            exit;
        }

        if ($uploadedCount > 0 && !empty($errors)) {

            $errors[] =
                $uploadedCount .
                " image(s) uploaded successfully.";
        }
    }
}

/* =========================================================
   FETCH ALL IMAGES
========================================================= */

$stmt = $pdo->prepare("
    SELECT *
    FROM gallery_images
    WHERE album_id = ?
    ORDER BY sort_order ASC, id ASC
");

$stmt->execute([$album_id]);

$images = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>
    Album Photos - <?= e($album["title"]) ?>
</title>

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
    max-width: 1200px;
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
    margin: 0 0 7px;
    font-size: 27px;
}

.album-info {
    color: #6b7280;
    font-size: 14px;
}

.back-btn {
    text-decoration: none;
    background: #6b7280;
    color: #fff;
    padding: 10px 16px;
    border-radius: 8px;
}

.back-btn:hover {
    background: #4b5563;
}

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

.error ul {
    margin: 5px 0 0;
    padding-left: 20px;
}

.upload-card {
    background: #fff;
    padding: 25px;
    border-radius: 14px;
    box-shadow: 0 8px 25px rgba(0,0,0,0.07);
    margin-bottom: 25px;
}

.upload-card h2 {
    margin-top: 0;
}

input[type="file"] {
    width: 100%;
    padding: 12px;
    border: 1px dashed #9ca3af;
    border-radius: 8px;
    background: #f9fafb;
}

.help {
    color: #6b7280;
    font-size: 13px;
    margin-top: 7px;
}

.upload-btn {
    margin-top: 15px;
    border: none;
    background: #2563eb;
    color: white;
    padding: 12px 20px;
    border-radius: 8px;
    cursor: pointer;
    font-size: 15px;
}

.upload-btn:hover {
    background: #1d4ed8;
}

.image-grid {
    display: grid;
    grid-template-columns:
        repeat(auto-fill, minmax(310px, 1fr));

    gap: 20px;
}

.image-card {
    background: #fff;
    border-radius: 14px;
    overflow: hidden;
    box-shadow: 0 7px 20px rgba(0,0,0,0.07);
}

.image-preview {
    width: 100%;
    height: 220px;
    background: #e5e7eb;
    display: flex;
    align-items: center;
    justify-content: center;
}

.image-preview img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.image-body {
    padding: 18px;
}

.image-number {
    font-size: 13px;
    color: #6b7280;
    margin-bottom: 10px;
}

.form-group {
    margin-bottom: 12px;
}

.form-group label {
    display: block;
    font-size: 13px;
    font-weight: bold;
    margin-bottom: 6px;
}

.form-group input,
.form-group select {
    width: 100%;
    padding: 10px;
    border: 1px solid #d1d5db;
    border-radius: 7px;
}

.update-btn {
    border: none;
    background: #16a34a;
    color: #fff;
    padding: 10px 15px;
    border-radius: 7px;
    cursor: pointer;
}

.update-btn:hover {
    background: #15803d;
}

.action-row {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin-top: 10px;
}

.action-btn {
    padding: 9px 12px;
    border-radius: 7px;
    text-decoration: none;
    font-size: 13px;
}

.toggle-btn {
    background: #f59e0b;
    color: #fff;
}

.delete-btn {
    background: #dc2626;
    color: #fff;
}

.status {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
    margin-bottom: 10px;
}

.status-published {
    background: #dcfce7;
    color: #166534;
}

.status-hidden {
    background: #fee2e2;
    color: #991b1b;
}

.no-images {
    background: #fff;
    text-align: center;
    padding: 50px 20px;
    border-radius: 14px;
    color: #6b7280;
}

@media (max-width: 600px) {

    .container {
        margin: 10px auto;
        padding: 10px;
    }

    .header {
        padding: 20px;
    }

    .header h1 {
        font-size: 22px;
    }

    .image-grid {
        grid-template-columns: 1fr;
    }

}

</style>

</head>

<body>

<div class="container">


<!-- =====================================================
     HEADER
====================================================== -->

<div class="header">

    <div>

        <h1>
            📸 <?= e($album["title"]) ?>
        </h1>

        <div class="album-info">

            Album Photo Management

            <?php if (!empty($album["event_date"])): ?>

                • Event Date:
                <?= e($album["event_date"]) ?>

            <?php endif; ?>

            • Total Photos:
            <?= count($images) ?>

        </div>

    </div>

    <a
        href="gallery_albums.php"
        class="back-btn"
    >
        ← Back to Albums
    </a>

</div>


<!-- =====================================================
     MESSAGES
====================================================== -->

<?php if (isset($_GET["success"])): ?>

    <div class="message success">

        <?php if ($_GET["success"] === "uploaded"): ?>

            ✅ Images uploaded successfully.

        <?php elseif ($_GET["success"] === "updated"): ?>

            ✅ Image information updated successfully.

        <?php elseif ($_GET["success"] === "deleted"): ?>

            🗑️ Image deleted successfully.

        <?php elseif ($_GET["success"] === "toggled"): ?>

            🔄 Image status updated successfully.

        <?php endif; ?>

    </div>

<?php endif; ?>


<?php if (isset($_GET["error"]) && $_GET["error"] === "delete"): ?>

    <div class="message error">
        ❌ Failed to delete image.
    </div>

<?php endif; ?>


<?php if (!empty($errors)): ?>

    <div class="message error">

        <strong>Please check:</strong>

        <ul>

            <?php foreach ($errors as $error): ?>

                <li><?= e($error) ?></li>

            <?php endforeach; ?>

        </ul>

    </div>

<?php endif; ?>


<!-- =====================================================
     UPLOAD CARD
====================================================== -->

<div class="upload-card">

    <h2>➕ Upload Photos</h2>

    <form
        method="POST"
        enctype="multipart/form-data"
    >

        <input
            type="file"
            name="images[]"
            multiple
            accept="image/jpeg,image/png,image/gif,image/webp"
            required
        >

        <div class="help">
            You can select multiple images at once.
            JPG, PNG, GIF and WEBP are allowed.
            Maximum 5 MB per image.
        </div>

        <button
            type="submit"
            name="upload_images"
            class="upload-btn"
        >
            📤 Upload Selected Photos
        </button>

    </form>

</div>


<!-- =====================================================
     IMAGE LIST
====================================================== -->

<?php if (empty($images)): ?>

    <div class="no-images">

        <h2>📷 No Photos Yet</h2>

        <p>
            Upload photos using the form above.
        </p>

    </div>

<?php else: ?>

    <div class="image-grid">

        <?php foreach ($images as $index => $image): ?>

            <div class="image-card">

                <div class="image-preview">

                    <img
                        src="../uploads/gallery/<?= e(basename($image["image_path"])) ?>"
                        alt="<?= e($image["caption"] ?: "Gallery Image") ?>"
                    >

                </div>

                <div class="image-body">

                    <div class="image-number">

                        Photo #<?= $index + 1 ?>

                    </div>


                    <span
                        class="status
                        <?= $image["status"] === "published"
                            ? "status-published"
                            : "status-hidden" ?>"
                    >

                        <?= $image["status"] === "published"
                            ? "● Published"
                            : "● Hidden" ?>

                    </span>


                    <!-- UPDATE FORM -->

                    <form
                        method="POST"
                    >

                        <input
                            type="hidden"
                            name="image_id"
                            value="<?= (int)$image["id"] ?>"
                        >


                        <div class="form-group">

                            <label>
                                Caption
                            </label>

                            <input
                                type="text"
                                name="caption"
                                maxlength="255"
                                value="<?= e($image["caption"]) ?>"
                                placeholder="Example: Students at annual sports day"
                            >

                        </div>


                        <div class="form-group">

                            <label>
                                Sort Order
                            </label>

                            <input
                                type="number"
                                name="sort_order"
                                min="0"
                                value="<?= (int)$image["sort_order"] ?>"
                            >

                        </div>


                        <div class="form-group">

                            <label>
                                Status
                            </label>

                            <select name="status">

                                <option
                                    value="published"
                                    <?= $image["status"] === "published"
                                        ? "selected"
                                        : "" ?>
                                >
                                    Published
                                </option>

                                <option
                                    value="hidden"
                                    <?= $image["status"] === "hidden"
                                        ? "selected"
                                        : "" ?>
                                >
                                    Hidden
                                </option>

                            </select>

                        </div>


                        <button
                            type="submit"
                            name="update_image"
                            class="update-btn"
                        >
                            💾 Save Changes
                        </button>

                    </form>


                    <!-- ACTIONS -->

                    <div class="action-row">

                        <a
                            href="gallery_album_images.php?album_id=<?= $album_id ?>&toggle=<?= (int)$image["id"] ?>"
                            class="action-btn toggle-btn"
                        >
                            <?= $image["status"] === "published"
                                ? "👁️ Hide"
                                : "👁️ Publish" ?>
                        </a>


                        <a
                            href="gallery_album_images.php?album_id=<?= $album_id ?>&delete=<?= (int)$image["id"] ?>"
                            class="action-btn delete-btn"
                            onclick="return confirm('Are you sure you want to delete this image?');"
                        >
                            🗑️ Delete
                        </a>

                    </div>

                </div>

            </div>

        <?php endforeach; ?>

    </div>

<?php endif; ?>


</div>

</body>

</html>