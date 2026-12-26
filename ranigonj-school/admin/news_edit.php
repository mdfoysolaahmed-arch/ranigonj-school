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

$uploadDir = "../uploads/news/";

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

$id = (int)($_GET["id"] ?? 0);

if ($id <= 0) {
    header("Location: news.php");
    exit;
}


/* =========================================================
   GET NEWS
========================================================= */

$stmt = $pdo->prepare("
    SELECT *
    FROM news
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$id]);

$news = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$news) {
    header("Location: news.php");
    exit;
}


$title = $news["title"];
$short_description = $news["short_description"];
$content = $news["content"];
$publish_date = $news["publish_date"];
$status = $news["status"];
$old_image = $news["featured_image"];

$errors = [];


/* =========================================================
   FORM SUBMIT
========================================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $title = trim($_POST["title"] ?? "");
    $short_description = trim($_POST["short_description"] ?? "");
    $content = trim($_POST["content"] ?? "");
    $publish_date = trim($_POST["publish_date"] ?? "");
    $status = $_POST["status"] ?? "draft";


    /* =====================================================
       VALIDATION
    ===================================================== */

    if ($title === "") {
        $errors[] = "News/Event title is required.";
    }

    if ($content === "") {
        $errors[] = "Full content is required.";
    }

    if ($publish_date === "") {
        $errors[] = "Publish date is required.";
    }

    if (!in_array($status, ["draft", "published"], true)) {
        $status = "draft";
    }


    /* =====================================================
       IMAGE
    ===================================================== */

    $new_image = null;

    if (
        isset($_FILES["featured_image"]) &&
        $_FILES["featured_image"]["error"] !== UPLOAD_ERR_NO_FILE
    ) {

        $file = $_FILES["featured_image"];

        if ($file["error"] !== UPLOAD_ERR_OK) {

            $errors[] = "Featured image upload failed.";

        } elseif ($file["size"] > 5 * 1024 * 1024) {

            $errors[] =
                "Featured image must be 5MB or smaller.";

        } else {

            $imageInfo = @getimagesize($file["tmp_name"]);

            if ($imageInfo === false) {

                $errors[] =
                    "Uploaded file is not a valid image.";

            } else {

                $allowedMime = [
                    "image/jpeg",
                    "image/png",
                    "image/gif",
                    "image/webp"
                ];

                if (!in_array(
                    $imageInfo["mime"],
                    $allowedMime,
                    true
                )) {

                    $errors[] =
                        "Only JPG, PNG, GIF and WEBP images are allowed.";

                } else {

                    $extensionMap = [
                        "image/jpeg" => "jpg",
                        "image/png"  => "png",
                        "image/gif"  => "gif",
                        "image/webp" => "webp"
                    ];

                    $extension =
                        $extensionMap[$imageInfo["mime"]];

                    $filename =
                        "news_" .
                        time() .
                        "_" .
                        bin2hex(random_bytes(6)) .
                        "." .
                        $extension;

                    $destination =
                        $uploadDir . $filename;

                    if (move_uploaded_file(
                        $file["tmp_name"],
                        $destination
                    )) {

                        $new_image = $filename;

                    } else {

                        $errors[] =
                            "Could not save the new image.";
                    }
                }
            }
        }
    }


    /* =====================================================
       UPDATE DATABASE
    ===================================================== */

    if (empty($errors)) {

        try {

            $final_image =
                $new_image !== null
                ? $new_image
                : $old_image;


            $stmt = $pdo->prepare("
                UPDATE news
                SET
                    title = :title,
                    short_description = :short_description,
                    content = :content,
                    featured_image = :featured_image,
                    publish_date = :publish_date,
                    status = :status
                WHERE id = :id
            ");

            $stmt->execute([

                ":title" =>
                    $title,

                ":short_description" =>
                    $short_description,

                ":content" =>
                    $content,

                ":featured_image" =>
                    $final_image,

                ":publish_date" =>
                    $publish_date,

                ":status" =>
                    $status,

                ":id" =>
                    $id
            ]);


            /* =============================================
               DELETE OLD IMAGE AFTER SUCCESSFUL UPDATE
            ============================================= */

            if (
                $new_image !== null &&
                !empty($old_image)
            ) {

                $oldPath =
                    $uploadDir .
                    basename($old_image);

                if (file_exists($oldPath)) {
                    unlink($oldPath);
                }
            }


            header(
                "Location: news.php?success=updated"
            );

            exit;

        } catch (PDOException $e) {

            /* Delete newly uploaded image
               if database update fails */

            if (
                $new_image !== null &&
                file_exists(
                    $uploadDir .
                    basename($new_image)
                )
            ) {

                unlink(
                    $uploadDir .
                    basename($new_image)
                );
            }

            $errors[] =
                "Database error. News could not be updated.";
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>Edit News & Event</title>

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
    max-width: 950px;
    margin: 30px auto;
    padding: 15px;
}

.card {
    background: #fff;
    border-radius: 15px;
    padding: 30px;
    box-shadow: 0 8px 25px rgba(0,0,0,0.07);
}


/* =================================================
   HEADER
================================================= */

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
    font-size: 27px;
}

.header p {
    margin: 6px 0 0;
    color: #6b7280;
    font-size: 14px;
}

.back-btn {
    text-decoration: none;
    background: #e5e7eb;
    color: #111827;
    padding: 10px 15px;
    border-radius: 8px;
    font-size: 14px;
}


/* =================================================
   ERRORS
================================================= */

.errors {
    background: #fee2e2;
    color: #991b1b;
    padding: 15px 18px;
    border-radius: 9px;
    margin-bottom: 20px;
}

.errors ul {
    margin: 0;
    padding-left: 20px;
}


/* =================================================
   FORM
================================================= */

.form-group {
    margin-bottom: 20px;
}

label {
    display: block;
    font-weight: bold;
    margin-bottom: 8px;
    font-size: 14px;
}

.required {
    color: #dc2626;
}

input,
textarea,
select {
    width: 100%;
    padding: 12px 13px;
    border: 1px solid #d1d5db;
    border-radius: 8px;
    font-size: 14px;
    font-family: inherit;
}

input:focus,
textarea:focus,
select:focus {
    outline: none;
    border-color: #2563eb;
}

textarea {
    resize: vertical;
}

#short_description {
    min-height: 100px;
}

#content {
    min-height: 280px;
}


/* =================================================
   GRID
================================================= */

.row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px;
}


/* =================================================
   CURRENT IMAGE
================================================= */

.current-image {
    margin-bottom: 15px;
}

.current-image img {
    width: 260px;
    max-width: 100%;
    height: 170px;
    object-fit: cover;
    border-radius: 10px;
    border: 1px solid #ddd;
}

.no-image {
    color: #6b7280;
    background: #f3f4f6;
    padding: 15px;
    border-radius: 8px;
}


/* =================================================
   PREVIEW
================================================= */

.preview-box {
    margin-top: 12px;
}

.preview-box img {
    width: 260px;
    max-width: 100%;
    height: 170px;
    object-fit: cover;
    border-radius: 10px;
    display: none;
    border: 1px solid #ddd;
}


/* =================================================
   HELP
================================================= */

.help {
    margin-top: 6px;
    color: #6b7280;
    font-size: 12px;
}


/* =================================================
   BUTTONS
================================================= */

.buttons {
    display: flex;
    gap: 10px;
    margin-top: 25px;
    flex-wrap: wrap;
}

.submit-btn {
    border: none;
    background: #2563eb;
    color: #fff;
    padding: 12px 22px;
    border-radius: 8px;
    cursor: pointer;
    font-size: 14px;
    font-weight: bold;
}

.submit-btn:hover {
    background: #1d4ed8;
}

.cancel-btn {
    text-decoration: none;
    background: #e5e7eb;
    color: #111827;
    padding: 12px 20px;
    border-radius: 8px;
    font-size: 14px;
}


/* =================================================
   MOBILE
================================================= */

@media (max-width: 650px) {

    .card {
        padding: 20px;
    }

    .row {
        grid-template-columns: 1fr;
    }

    .header h1 {
        font-size: 23px;
    }

}

</style>

</head>

<body>

<div class="container">

<div class="card">


<!-- =================================================
     HEADER
================================================= -->

<div class="header">

    <div>

        <h1>
            ✏️ Edit News / Event
        </h1>

        <p>
            Update school news or event information.
        </p>

    </div>

    <a
        href="news.php"
        class="back-btn"
    >
        ← Back to News
    </a>

</div>


<!-- =================================================
     ERRORS
================================================= -->

<?php if (!empty($errors)): ?>

<div class="errors">

    <strong>⚠️ Please fix the following:</strong>

    <ul>

        <?php foreach ($errors as $error): ?>

            <li>
                <?= e($error) ?>
            </li>

        <?php endforeach; ?>

    </ul>

</div>

<?php endif; ?>


<form
    method="POST"
    enctype="multipart/form-data"
>


<!-- =================================================
     TITLE
================================================= -->

<div class="form-group">

    <label>
        News / Event Title
        <span class="required">*</span>
    </label>

    <input
        type="text"
        name="title"
        value="<?= e($title) ?>"
        maxlength="200"
        required
    >

</div>


<!-- =================================================
     SHORT DESCRIPTION
================================================= -->

<div class="form-group">

    <label>
        Short Description
    </label>

    <textarea
        id="short_description"
        name="short_description"
    ><?= e($short_description) ?></textarea>

</div>


<!-- =================================================
     FULL CONTENT
================================================= -->

<div class="form-group">

    <label>
        Full Content
        <span class="required">*</span>
    </label>

    <textarea
        id="content"
        name="content"
        required
    ><?= e($content) ?></textarea>

</div>


<!-- =================================================
     DATE + STATUS
================================================= -->

<div class="row">


    <div class="form-group">

        <label>
            Publish Date
            <span class="required">*</span>
        </label>

        <input
            type="date"
            name="publish_date"
            value="<?= e($publish_date) ?>"
            required
        >

    </div>


    <div class="form-group">

        <label>
            Status
        </label>

        <select name="status">

            <option
                value="draft"
                <?= $status === "draft"
                    ? "selected"
                    : "" ?>
            >
                Draft
            </option>

            <option
                value="published"
                <?= $status === "published"
                    ? "selected"
                    : "" ?>
            >
                Published
            </option>

        </select>

    </div>

</div>


<!-- =================================================
     CURRENT IMAGE
================================================= -->

<div class="form-group">

    <label>
        Current Featured Image
    </label>

    <div class="current-image">

        <?php if (!empty($old_image)): ?>

            <img
                src="../uploads/news/<?= e(basename($old_image)) ?>"
                alt="<?= e($title) ?>"
            >

        <?php else: ?>

            <div class="no-image">
                No featured image.
            </div>

        <?php endif; ?>

    </div>

</div>


<!-- =================================================
     NEW IMAGE
================================================= -->

<div class="form-group">

    <label>
        Replace Featured Image
    </label>

    <input
        type="file"
        name="featured_image"
        id="featured_image"
        accept="image/jpeg,image/png,image/gif,image/webp"
    >

    <div class="help">
        Leave empty to keep the current image.
        JPG, PNG, GIF or WEBP — Maximum 5MB.
    </div>


    <div class="preview-box">

        <img
            id="imagePreview"
            src=""
            alt="New image preview"
        >

    </div>

</div>


<!-- =================================================
     BUTTONS
================================================= -->

<div class="buttons">

    <button
        type="submit"
        class="submit-btn"
    >
        💾 Update News
    </button>

    <a
        href="news.php"
        class="cancel-btn"
    >
        Cancel
    </a>

</div>

</form>

</div>

</div>


<script>

/* =====================================================
   NEW IMAGE PREVIEW
===================================================== */

document
    .getElementById("featured_image")
    .addEventListener("change", function(event) {

        const file = event.target.files[0];

        const preview =
            document.getElementById("imagePreview");

        if (!file) {

            preview.style.display = "none";
            preview.src = "";

            return;
        }

        const reader = new FileReader();

        reader.onload = function(e) {

            preview.src = e.target.result;

            preview.style.display = "block";
        };

        reader.readAsDataURL(file);

    });

</script>

</body>

</html>