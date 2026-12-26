<?php
session_start();
require_once "../config/database.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

function e($value)
{
    return htmlspecialchars($value ?? "", ENT_QUOTES, "UTF-8");
}

$uploadDir = "../uploads/principal/";

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

$error = "";
$success = isset($_GET["success"]);

/* =========================
   Get Principal
========================= */

$stmt = $pdo->query("
    SELECT *
    FROM principal
    ORDER BY id ASC
    LIMIT 1
");

$principal = $stmt->fetch(PDO::FETCH_ASSOC);

/* =========================
   Save Principal
========================= */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $name = trim($_POST["name"] ?? "");
    $designation = trim($_POST["designation"] ?? "");
    $message = trim($_POST["message"] ?? "");

    if ($name === "") {
        $error = "Principal name is required.";
    }

    $newPhoto = null;

    /* =========================
       Photo Upload
    ========================= */

    if (
        !$error &&
        isset($_FILES["photo"]) &&
        $_FILES["photo"]["error"] !== UPLOAD_ERR_NO_FILE
    ) {

        if ($_FILES["photo"]["error"] !== UPLOAD_ERR_OK) {

            $error = "Photo upload failed.";

        } else {

            $tmpName = $_FILES["photo"]["tmp_name"];
            $fileSize = $_FILES["photo"]["size"];

            if ($fileSize > 5 * 1024 * 1024) {

                $error = "Photo size must be less than 5MB.";

            } else {

                $imageInfo = @getimagesize($tmpName);

                if ($imageInfo === false) {

                    $error = "Please upload a valid image.";

                } else {

                    $allowedMime = [
                        "image/jpeg" => "jpg",
                        "image/png"  => "png",
                        "image/gif"  => "gif",
                        "image/webp" => "webp"
                    ];

                    $mime = $imageInfo["mime"];

                    if (!isset($allowedMime[$mime])) {

                        $error = "Only JPG, PNG, GIF and WEBP images are allowed.";

                    } else {

                        $extension = $allowedMime[$mime];

                        $newPhoto =
                            "principal_" .
                            time() . "_" .
                            bin2hex(random_bytes(5)) .
                            "." .
                            $extension;

                        $destination = $uploadDir . $newPhoto;

                        if (!move_uploaded_file($tmpName, $destination)) {

                            $error = "Could not save the uploaded photo.";
                            $newPhoto = null;
                        }
                    }
                }
            }
        }
    }

    /* =========================
       Database
    ========================= */

    if (!$error) {

        try {

            $pdo->beginTransaction();

            if ($principal) {

                if ($newPhoto !== null) {

                    $stmt = $pdo->prepare("
                        UPDATE principal
                        SET
                            name = ?,
                            designation = ?,
                            photo = ?,
                            message = ?,
                            updated_at = CURRENT_TIMESTAMP
                        WHERE id = ?
                    ");

                    $stmt->execute([
                        $name,
                        $designation ?: "প্রধান শিক্ষক",
                        $newPhoto,
                        $message,
                        $principal["id"]
                    ]);

                } else {

                    $stmt = $pdo->prepare("
                        UPDATE principal
                        SET
                            name = ?,
                            designation = ?,
                            message = ?,
                            updated_at = CURRENT_TIMESTAMP
                        WHERE id = ?
                    ");

                    $stmt->execute([
                        $name,
                        $designation ?: "প্রধান শিক্ষক",
                        $message,
                        $principal["id"]
                    ]);
                }

            } else {

                $stmt = $pdo->prepare("
                    INSERT INTO principal
                    (
                        id,
                        name,
                        designation,
                        photo,
                        message
                    )
                    VALUES (1, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $name,
                    $designation ?: "প্রধান শিক্ষক",
                    $newPhoto,
                    $message
                ]);
            }

            $pdo->commit();

            /* Delete old photo after successful update */

            if (
                $newPhoto !== null &&
                $principal &&
                !empty($principal["photo"])
            ) {

                $oldPhotoPath =
                    $uploadDir .
                    basename($principal["photo"]);

                if (is_file($oldPhotoPath)) {
                    @unlink($oldPhotoPath);
                }
            }

            header("Location: principal.php?success=1");
            exit;

        } catch (Exception $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ($newPhoto !== null) {

                $newPhotoPath =
                    $uploadDir .
                    basename($newPhoto);

                if (is_file($newPhotoPath)) {
                    @unlink($newPhotoPath);
                }
            }

            $error = "Could not save principal information.";
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Principal Management</title>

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
            width: 95%;
            max-width: 1050px;
            margin: 30px auto;
        }

        .header {
            background: #ffffff;
            padding: 22px;
            border-radius: 15px;
            margin-bottom: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,.06);
        }

        .header h1 {
            margin: 0 0 7px;
            font-size: 28px;
        }

        .header p {
            margin: 0;
            color: #6b7280;
        }

        .card {
            background: #ffffff;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,.06);
        }

        .form-group {
            margin-bottom: 20px;
        }

        label {
            display: block;
            font-weight: bold;
            margin-bottom: 8px;
        }

        input,
        textarea {
            width: 100%;
            padding: 12px 14px;
            border: 1px solid #d1d5db;
            border-radius: 9px;
            font-size: 15px;
            outline: none;
        }

        input:focus,
        textarea:focus {
            border-color: #2563eb;
        }

        textarea {
            min-height: 150px;
            resize: vertical;
        }

        .photo-box {
            border: 2px dashed #d1d5db;
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            margin-bottom: 20px;
        }

        .photo-box img {
            width: 180px;
            height: 180px;
            object-fit: cover;
            border-radius: 12px;
            display: block;
            margin: 0 auto 15px;
        }

        .no-photo {
            width: 180px;
            height: 180px;
            border-radius: 12px;
            background: #f3f4f6;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            color: #6b7280;
        }

        .hint {
            margin-top: 7px;
            color: #6b7280;
            font-size: 13px;
        }

        .alert {
            padding: 14px 16px;
            border-radius: 9px;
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

        .buttons {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 25px;
        }

        .btn {
            border: none;
            padding: 12px 20px;
            border-radius: 9px;
            cursor: pointer;
            font-size: 15px;
            text-decoration: none;
        }

        .btn-primary {
            background: #2563eb;
            color: white;
        }

        .btn-primary:hover {
            background: #1d4ed8;
        }

        .btn-secondary {
            background: #e5e7eb;
            color: #111827;
        }

        @media (max-width: 600px) {

            .container {
                width: 92%;
                margin: 20px auto;
            }

            .card {
                padding: 18px;
            }

            .header h1 {
                font-size: 23px;
            }

            .buttons .btn {
                width: 100%;
                text-align: center;
            }
        }

    </style>

</head>

<body>

<div class="container">

    <div class="header">

        <h1>👨‍🏫 Principal Management</h1>

        <p>
            Manage the principal's name, designation, photo and message.
        </p>

    </div>


    <?php if ($success): ?>

        <div class="alert success">
            ✅ Principal information saved successfully.
        </div>

    <?php endif; ?>


    <?php if ($error): ?>

        <div class="alert error">
            ❌ <?= e($error) ?>
        </div>

    <?php endif; ?>


    <div class="card">

        <form method="POST"
              enctype="multipart/form-data">


            <!-- Name -->

            <div class="form-group">

                <label for="name">
                    Principal Name *
                </label>

                <input
                    type="text"
                    id="name"
                    name="name"
                    value="<?= e($principal["name"] ?? "") ?>"
                    placeholder="Md Abdus Samad"
                    required
                >

            </div>


            <!-- Designation -->

            <div class="form-group">

                <label for="designation">
                    Designation
                </label>

                <input
                    type="text"
                    id="designation"
                    name="designation"
                    value="<?= e($principal["designation"] ?? "প্রধান শিক্ষক") ?>"
                    placeholder="প্রধান শিক্ষক"
                >

            </div>


            <!-- Photo -->

            <div class="form-group">

                <label>
                    Principal Photo
                </label>

                <div class="photo-box">

                    <?php if (!empty($principal["photo"])): ?>

                        <img
                            id="photoPreview"
                            src="../uploads/principal/<?= e(basename($principal["photo"])) ?>"
                            alt="Principal Photo"
                        >

                    <?php else: ?>

                        <div
                            id="noPhoto"
                            class="no-photo"
                        >
                            No Photo
                        </div>

                        <img
                            id="photoPreview"
                            src=""
                            alt="Photo Preview"
                            style="display:none;"
                        >

                    <?php endif; ?>


                    <input
                        type="file"
                        name="photo"
                        id="photo"
                        accept="image/jpeg,image/png,image/gif,image/webp"
                    >

                    <div class="hint">
                        JPG, PNG, GIF or WEBP — Maximum 5MB
                    </div>

                </div>

            </div>


            <!-- Message -->

            <div class="form-group">

                <label for="message">
                    Principal Message
                </label>

                <textarea
                    id="message"
                    name="message"
                    placeholder="প্রধান শিক্ষকের বক্তব্য লিখুন..."
                ><?= e($principal["message"] ?? "") ?></textarea>

            </div>


            <!-- Buttons -->

            <div class="buttons">

                <button
                    type="submit"
                    class="btn btn-primary"
                >
                    💾 Save Principal Information
                </button>

                <a
                    href="index.php"
                    class="btn btn-secondary"
                >
                    ← Back to Dashboard
                </a>

            </div>

        </form>

    </div>

</div>


<script>

document.getElementById("photo").addEventListener("change", function(event) {

    const file = event.target.files[0];

    if (!file) {
        return;
    }

    const preview = document.getElementById("photoPreview");
    const noPhoto = document.getElementById("noPhoto");

    preview.src = URL.createObjectURL(file);
    preview.style.display = "block";

    if (noPhoto) {
        noPhoto.style.display = "none";
    }

});

</script>

</body>

</html>