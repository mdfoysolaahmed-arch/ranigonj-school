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

/* ---------------- GET ALBUM ID ---------------- */

$id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;

if ($id <= 0) {
    header("Location: gallery_albums.php");
    exit;
}

/* ---------------- FETCH ALBUM ---------------- */

$stmt = $pdo->prepare("
    SELECT *
    FROM gallery_albums
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$id]);

$album = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$album) {
    header("Location: gallery_albums.php");
    exit;
}

/* ---------------- FORM VALUES ---------------- */

$title = $album["title"];
$description = $album["description"];
$event_date = $album["event_date"];
$status = $album["status"];

$oldCover = $album["cover_image"];

/* ---------------- UPDATE ---------------- */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $title = trim($_POST["title"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $event_date = trim($_POST["event_date"] ?? "");
    $status = $_POST["status"] ?? "draft";

    /* Title validation */

    if ($title === "") {
        $errors[] = "Album title is required.";
    } elseif (mb_strlen($title) > 200) {
        $errors[] = "Album title must not exceed 200 characters.";
    }

    /* Status validation */

    if (!in_array($status, ["draft", "published", "archived"], true)) {
        $errors[] = "Invalid album status.";
    }

    /* Date validation */

    if ($event_date !== "") {

        $date = DateTime::createFromFormat("Y-m-d", $event_date);

        if (!$date || $date->format("Y-m-d") !== $event_date) {
            $errors[] = "Invalid event date.";
        }

    } else {
        $event_date = null;
    }

    /* ---------------- NEW COVER IMAGE ---------------- */

    $newCover = null;

    if (
        isset($_FILES["cover_image"]) &&
        $_FILES["cover_image"]["error"] !== UPLOAD_ERR_NO_FILE
    ) {

        $file = $_FILES["cover_image"];

        if ($file["error"] !== UPLOAD_ERR_OK) {

            $errors[] = "There was a problem uploading the cover image.";

        } elseif ($file["size"] > 5 * 1024 * 1024) {

            $errors[] = "Cover image size must not exceed 5 MB.";

        } else {

            $imageInfo = @getimagesize($file["tmp_name"]);

            if ($imageInfo === false) {

                $errors[] = "The uploaded file is not a valid image.";

            } else {

                $allowedMime = [
                    "image/jpeg" => "jpg",
                    "image/png"  => "png",
                    "image/gif"  => "gif",
                    "image/webp" => "webp"
                ];

                $mime = $imageInfo["mime"];

                if (!isset($allowedMime[$mime])) {

                    $errors[] = "Only JPG, PNG, GIF and WEBP images are allowed.";

                } else {

                    $extension = $allowedMime[$mime];

                    $newCover =
                        "gallery_cover_" .
                        time() . "_" .
                        bin2hex(random_bytes(5)) .
                        "." . $extension;

                    $destination = $uploadDir . $newCover;

                    if (!move_uploaded_file($file["tmp_name"], $destination)) {

                        $errors[] = "Failed to save the new cover image.";
                        $newCover = null;
                    }
                }
            }
        }
    }

    /* ---------------- UPDATE DATABASE ---------------- */

    if (empty($errors)) {

        try {

            $coverToSave = $newCover ?: $oldCover;

            $stmt = $pdo->prepare("
                UPDATE gallery_albums
                SET
                    title = :title,
                    description = :description,
                    event_date = :event_date,
                    cover_image = :cover_image,
                    status = :status
                WHERE id = :id
            ");

            $stmt->execute([
                ":title"       => $title,
                ":description" => $description !== "" ? $description : null,
                ":event_date"  => $event_date,
                ":cover_image" => $coverToSave,
                ":status"      => $status,
                ":id"          => $id
            ]);

            /* Delete old cover after successful update */

            if (
                $newCover &&
                $oldCover &&
                basename($oldCover) !== basename($newCover)
            ) {

                $oldPath = $uploadDir . basename($oldCover);

                if (file_exists($oldPath)) {
                    unlink($oldPath);
                }
            }

            header("Location: gallery_albums.php?success=updated");
            exit;

        } catch (PDOException $e) {

            /* Remove newly uploaded file if update fails */

            if ($newCover) {

                $newPath = $uploadDir . basename($newCover);

                if (file_exists($newPath)) {
                    unlink($newPath);
                }
            }

            $errors[] = "Failed to update album. Please try again.";
        }
    }

    /* Remove uploaded file if validation failed */

    if (!empty($errors) && $newCover) {

        $newPath = $uploadDir . basename($newCover);

        if (file_exists($newPath)) {
            unlink($newPath);
        }

        $newCover = null;
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Gallery Album</title>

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
            max-width: 900px;
            margin: 40px auto;
            padding: 20px;
        }

        .card {
            background: #fff;
            padding: 30px;
            border-radius: 14px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.08);
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 25px;
        }

        .header h1 {
            margin: 0;
            font-size: 28px;
        }

        .back-btn {
            background: #6b7280;
            color: #fff;
            text-decoration: none;
            padding: 10px 16px;
            border-radius: 8px;
        }

        .back-btn:hover {
            background: #4b5563;
        }

        .error-box {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .error-box ul {
            margin: 0;
            padding-left: 20px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        label {
            display: block;
            font-weight: bold;
            margin-bottom: 8px;
        }

        .required {
            color: red;
        }

        input,
        textarea,
        select {
            width: 100%;
            padding: 12px 14px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            font-size: 15px;
            outline: none;
        }

        input:focus,
        textarea:focus,
        select:focus {
            border-color: #2563eb;
        }

        textarea {
            min-height: 130px;
            resize: vertical;
        }

        .current-cover {
            margin-bottom: 15px;
        }

        .current-cover img {
            width: 220px;
            max-width: 100%;
            border-radius: 10px;
            border: 1px solid #ddd;
            display: block;
            margin-top: 8px;
        }

        .preview-box {
            display: none;
            margin-top: 15px;
        }

        .preview-box img {
            width: 220px;
            max-width: 100%;
            border-radius: 10px;
            border: 1px solid #ddd;
        }

        .help-text {
            color: #6b7280;
            font-size: 13px;
            margin-top: 6px;
        }

        .actions {
            display: flex;
            gap: 10px;
            margin-top: 25px;
        }

        .btn {
            border: none;
            padding: 12px 22px;
            border-radius: 8px;
            font-size: 15px;
            cursor: pointer;
            text-decoration: none;
        }

        .save-btn {
            background: #2563eb;
            color: #fff;
        }

        .save-btn:hover {
            background: #1d4ed8;
        }

        .cancel-btn {
            background: #e5e7eb;
            color: #111827;
        }

        @media (max-width: 600px) {

            .container {
                margin: 15px auto;
                padding: 10px;
            }

            .card {
                padding: 20px;
            }

            .header h1 {
                font-size: 22px;
            }

            .actions {
                flex-direction: column;
            }

            .btn {
                width: 100%;
                text-align: center;
            }
        }

    </style>

</head>

<body>

<div class="container">

    <div class="card">

        <div class="header">

            <h1>✏️ Edit Gallery Album</h1>

            <a href="gallery_albums.php" class="back-btn">
                ← Back to Albums
            </a>

        </div>


        <?php if (!empty($errors)): ?>

            <div class="error-box">

                <strong>Please fix the following:</strong>

                <ul>

                    <?php foreach ($errors as $error): ?>

                        <li><?= e($error) ?></li>

                    <?php endforeach; ?>

                </ul>

            </div>

        <?php endif; ?>


        <form method="POST" enctype="multipart/form-data">


            <!-- TITLE -->

            <div class="form-group">

                <label>
                    Album Title <span class="required">*</span>
                </label>

                <input
                    type="text"
                    name="title"
                    maxlength="200"
                    value="<?= e($title) ?>"
                    required
                >

            </div>


            <!-- DESCRIPTION -->

            <div class="form-group">

                <label>
                    Description
                </label>

                <textarea
                    name="description"
                    placeholder="Write album description..."
                ><?= e($description) ?></textarea>

            </div>


            <!-- EVENT DATE -->

            <div class="form-group">

                <label>
                    Event Date
                </label>

                <input
                    type="date"
                    name="event_date"
                    value="<?= e($event_date) ?>"
                >

            </div>


            <!-- STATUS -->

            <div class="form-group">

                <label>
                    Status
                </label>

                <select name="status">

                    <option
                        value="draft"
                        <?= $status === "draft" ? "selected" : "" ?>
                    >
                        Draft
                    </option>

                    <option
                        value="published"
                        <?= $status === "published" ? "selected" : "" ?>
                    >
                        Published
                    </option>

                    <option
                        value="archived"
                        <?= $status === "archived" ? "selected" : "" ?>
                    >
                        Archived
                    </option>

                </select>

            </div>


            <!-- CURRENT COVER -->

            <div class="form-group">

                <label>
                    Current Cover Image
                </label>

                <?php if ($oldCover): ?>

                    <div class="current-cover">

                        <img
                            src="../uploads/gallery/<?= e(basename($oldCover)) ?>"
                            alt="Current Cover"
                        >

                    </div>

                <?php else: ?>

                    <div class="help-text">
                        No cover image uploaded.
                    </div>

                <?php endif; ?>

            </div>


            <!-- NEW COVER -->

            <div class="form-group">

                <label>
                    Replace Cover Image
                </label>

                <input
                    type="file"
                    name="cover_image"
                    id="cover_image"
                    accept="image/jpeg,image/png,image/gif,image/webp"
                >

                <div class="help-text">
                    Leave empty to keep the current image.
                    JPG, PNG, GIF or WEBP — maximum 5 MB.
                </div>


                <div
                    class="preview-box"
                    id="previewBox"
                >

                    <p>
                        <strong>New Image Preview:</strong>
                    </p>

                    <img
                        id="previewImage"
                        src=""
                        alt="Preview"
                    >

                </div>

            </div>


            <!-- ACTIONS -->

            <div class="actions">

                <button
                    type="submit"
                    class="btn save-btn"
                >
                    💾 Update Album
                </button>

                <a
                    href="gallery_albums.php"
                    class="btn cancel-btn"
                >
                    Cancel
                </a>

            </div>

        </form>

    </div>

</div>


<script>

const coverInput = document.getElementById("cover_image");
const previewBox = document.getElementById("previewBox");
const previewImage = document.getElementById("previewImage");

coverInput.addEventListener("change", function () {

    const file = this.files[0];

    if (!file) {
        previewBox.style.display = "none";
        previewImage.src = "";
        return;
    }

    if (!file.type.startsWith("image/")) {

        alert("Please select a valid image file.");

        this.value = "";

        previewBox.style.display = "none";

        return;
    }

    const reader = new FileReader();

    reader.onload = function (event) {

        previewImage.src = event.target.result;
        previewBox.style.display = "block";

    };

    reader.readAsDataURL(file);

});

</script>

</body>
</html>