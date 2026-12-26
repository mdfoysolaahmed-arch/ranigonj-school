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

$title = "";
$description = "";
$event_date = "";
$status = "draft";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $title = trim($_POST["title"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $event_date = trim($_POST["event_date"] ?? "");
    $status = $_POST["status"] ?? "draft";

    /* ---------------- VALIDATION ---------------- */

    if ($title === "") {
        $errors[] = "Album title is required.";
    } elseif (mb_strlen($title) > 200) {
        $errors[] = "Album title must not exceed 200 characters.";
    }

    if (!in_array($status, ["draft", "published", "archived"], true)) {
        $errors[] = "Invalid album status.";
    }

    /* Event date validation */
    if ($event_date !== "") {

        $date = DateTime::createFromFormat("Y-m-d", $event_date);

        if (!$date || $date->format("Y-m-d") !== $event_date) {
            $errors[] = "Invalid event date.";
        }
    } else {
        $event_date = null;
    }

    /* ---------------- COVER IMAGE ---------------- */

    $coverFileName = null;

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

                    $coverFileName =
                        "gallery_cover_" .
                        time() . "_" .
                        bin2hex(random_bytes(5)) .
                        "." . $extension;

                    $destination = $uploadDir . $coverFileName;

                    if (!move_uploaded_file($file["tmp_name"], $destination)) {

                        $errors[] = "Failed to save the cover image.";
                        $coverFileName = null;
                    }
                }
            }
        }
    }

    /* ---------------- INSERT ---------------- */

    if (empty($errors)) {

        try {

            $stmt = $pdo->prepare("
                INSERT INTO gallery_albums
                (
                    title,
                    description,
                    event_date,
                    cover_image,
                    status,
                    created_by
                )
                VALUES
                (
                    :title,
                    :description,
                    :event_date,
                    :cover_image,
                    :status,
                    :created_by
                )
            ");

            $stmt->execute([
                ":title"       => $title,
                ":description" => $description !== "" ? $description : null,
                ":event_date"  => $event_date,
                ":cover_image" => $coverFileName,
                ":status"      => $status,
                ":created_by"  => $_SESSION["user_id"]
            ]);

            header("Location: gallery_albums.php?success=added");
            exit;

        } catch (PDOException $e) {

            /* Remove uploaded file if database insert fails */
            if ($coverFileName && file_exists($uploadDir . $coverFileName)) {
                unlink($uploadDir . $coverFileName);
            }

            $errors[] = "Failed to create album. Please try again.";
        }
    }

    /* Remove uploaded file if validation failed after upload */
    if (!empty($errors) && $coverFileName) {

        $filePath = $uploadDir . $coverFileName;

        if (file_exists($filePath)) {
            unlink($filePath);
        }

        $coverFileName = null;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Add Gallery Album</title>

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
            background: #ffffff;
            border-radius: 14px;
            padding: 30px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.08);
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }

        .header h1 {
            margin: 0;
            font-size: 28px;
        }

        .back-btn {
            text-decoration: none;
            background: #6b7280;
            color: white;
            padding: 10px 16px;
            border-radius: 8px;
            font-size: 14px;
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

        .help-text {
            margin-top: 6px;
            font-size: 13px;
            color: #6b7280;
        }

        .preview-box {
            margin-top: 15px;
            display: none;
        }

        .preview-box img {
            width: 220px;
            max-width: 100%;
            border-radius: 10px;
            border: 1px solid #ddd;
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
            cursor: pointer;
            font-size: 15px;
        }

        .save-btn {
            background: #2563eb;
            color: white;
        }

        .save-btn:hover {
            background: #1d4ed8;
        }

        .cancel-btn {
            background: #e5e7eb;
            color: #111827;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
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

            .btn,
            .cancel-btn {
                width: 100%;
            }
        }

    </style>
</head>

<body>

<div class="container">

    <div class="card">

        <div class="header">

            <h1>📸 Add New Gallery Album</h1>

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
                    placeholder="Example: Annual Sports Day 2026"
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
                    placeholder="Write a short description about this event..."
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

                <div class="help-text">
                    Leave empty if there is no specific event date.
                </div>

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

                <div class="help-text">
                    Published albums can be shown on the public gallery.
                </div>

            </div>


            <!-- COVER IMAGE -->

            <div class="form-group">

                <label>
                    Cover Image
                </label>

                <input
                    type="file"
                    name="cover_image"
                    id="cover_image"
                    accept="image/jpeg,image/png,image/gif,image/webp"
                >

                <div class="help-text">
                    JPG, PNG, GIF or WEBP. Maximum size: 5 MB.
                </div>

                <div class="preview-box" id="previewBox">
                    <p><strong>Image Preview:</strong></p>
                    <img id="previewImage" src="" alt="Preview">
                </div>

            </div>


            <!-- ACTIONS -->

            <div class="actions">

                <button
                    type="submit"
                    class="btn save-btn"
                >
                    💾 Create Album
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