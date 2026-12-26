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
    return htmlspecialchars($value ?? "", ENT_QUOTES, "UTF-8");
}

/* =========================
   Upload Directory
========================= */
$uploadDir = "../uploads/settings/";

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

/* =========================
   Load Current Settings
========================= */
$settings = [];

$stmt = $pdo->query("
    SELECT setting_key, setting_value, setting_type
    FROM school_settings
");

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $settings[$row["setting_key"]] = $row["setting_value"];
}

/* =========================
   Current Values
========================= */
$school_name    = $settings["school_name"] ?? "";
$school_address = $settings["school_address"] ?? "";
$school_phone   = $settings["school_phone"] ?? "";
$school_email   = $settings["school_email"] ?? "";
$school_website = $settings["school_website"] ?? "";
$school_logo    = $settings["school_logo"] ?? "";

$error = "";

/* =========================
   Save Settings
========================= */
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $school_name    = trim($_POST["school_name"] ?? "");
    $school_address = trim($_POST["school_address"] ?? "");
    $school_phone   = trim($_POST["school_phone"] ?? "");
    $school_email   = trim($_POST["school_email"] ?? "");
    $school_website = trim($_POST["school_website"] ?? "");

    if ($school_name === "") {
        $error = "School name is required.";
    }

    /* =========================
       Logo Upload
    ========================= */
    $newLogo = null;

    if (!$error && isset($_FILES["school_logo"]) && $_FILES["school_logo"]["error"] !== UPLOAD_ERR_NO_FILE) {

        if ($_FILES["school_logo"]["error"] !== UPLOAD_ERR_OK) {
            $error = "Logo upload failed.";
        } else {

            $tmpName = $_FILES["school_logo"]["tmp_name"];
            $fileSize = $_FILES["school_logo"]["size"];

            /* Maximum 5MB */
            if ($fileSize > 5 * 1024 * 1024) {
                $error = "Logo size must be less than 5MB.";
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

                        $newLogo = "school_logo_" .
                            time() . "_" .
                            bin2hex(random_bytes(5)) .
                            "." . $extension;

                        $destination = $uploadDir . $newLogo;

                        if (!move_uploaded_file($tmpName, $destination)) {
                            $error = "Could not save the uploaded logo.";
                            $newLogo = null;
                        }
                    }
                }
            }
        }
    }

    /* =========================
       Database Save
    ========================= */
    if (!$error) {

        try {

            $pdo->beginTransaction();

            /*
             * Settings to save
             */
            $data = [
                "school_name" => [
                    "value" => $school_name,
                    "type"  => "text"
                ],
                "school_address" => [
                    "value" => $school_address,
                    "type"  => "textarea"
                ],
                "school_phone" => [
                    "value" => $school_phone,
                    "type"  => "phone"
                ],
                "school_email" => [
                    "value" => $school_email,
                    "type"  => "email"
                ],
                "school_website" => [
                    "value" => $school_website,
                    "type"  => "url"
                ]
            ];

            /* Add new logo only if uploaded */
            if ($newLogo !== null) {
                $data["school_logo"] = [
                    "value" => $newLogo,
                    "type"  => "image"
                ];
            }

            $checkStmt = $pdo->prepare("
                SELECT id
                FROM school_settings
                WHERE setting_key = ?
                LIMIT 1
            ");

            $insertStmt = $pdo->prepare("
                INSERT INTO school_settings
                (
                    setting_key,
                    setting_value,
                    setting_type,
                    updated_by
                )
                VALUES (?, ?, ?, ?)
            ");

            $updateStmt = $pdo->prepare("
                UPDATE school_settings
                SET
                    setting_value = ?,
                    setting_type = ?,
                    updated_by = ?,
                    updated_at = CURRENT_TIMESTAMP
                WHERE setting_key = ?
            ");

            foreach ($data as $key => $item) {

                $checkStmt->execute([$key]);
                $existing = $checkStmt->fetch(PDO::FETCH_ASSOC);

                if ($existing) {

                    $updateStmt->execute([
                        $item["value"],
                        $item["type"],
                        $_SESSION["user_id"],
                        $key
                    ]);

                } else {

                    $insertStmt->execute([
                        $key,
                        $item["value"],
                        $item["type"],
                        $_SESSION["user_id"]
                    ]);
                }
            }

            $pdo->commit();

            /* Delete old logo after successful DB update */
            if ($newLogo !== null && !empty($school_logo)) {

                $oldLogoPath = $uploadDir . basename($school_logo);

                if (is_file($oldLogoPath)) {
                    @unlink($oldLogoPath);
                }

                $school_logo = $newLogo;
            }

            header("Location: school_settings.php?success=1");
            exit;

        } catch (Exception $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            /* Remove newly uploaded logo if DB failed */
            if ($newLogo !== null) {
                $newLogoPath = $uploadDir . basename($newLogo);

                if (is_file($newLogoPath)) {
                    @unlink($newLogoPath);
                }
            }

            $error = "Could not save settings. Please try again.";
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

    <title>School Settings - Admin</title>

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
            max-width: 1100px;
            margin: 30px auto;
        }

        .header {
            background: #ffffff;
            padding: 22px;
            border-radius: 14px;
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
            border-radius: 14px;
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
            min-height: 100px;
            resize: vertical;
        }

        .logo-box {
            border: 2px dashed #d1d5db;
            padding: 20px;
            border-radius: 12px;
            text-align: center;
            margin-bottom: 20px;
        }

        .logo-box img {
            max-width: 180px;
            max-height: 180px;
            object-fit: contain;
            display: block;
            margin: 0 auto 15px;
            border-radius: 10px;
        }

        .no-logo {
            color: #6b7280;
            margin-bottom: 15px;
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
            display: inline-block;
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

        .hint {
            font-size: 13px;
            color: #6b7280;
            margin-top: 6px;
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

        <h1>🏫 School Settings</h1>

        <p>
            Manage your school's basic information, contact details and logo.
        </p>

    </div>


    <?php if (isset($_GET["success"])): ?>

        <div class="alert success">
            ✅ School settings saved successfully.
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

            <!-- School Name -->
            <div class="form-group">

                <label for="school_name">
                    School Name *
                </label>

                <input
                    type="text"
                    id="school_name"
                    name="school_name"
                    value="<?= e($school_name) ?>"
                    placeholder="Ranigonj High School"
                    required
                >

            </div>


            <!-- Address -->
            <div class="form-group">

                <label for="school_address">
                    School Address
                </label>

                <textarea
                    id="school_address"
                    name="school_address"
                    placeholder="Ranigonj, Jagannathpur, Sunamganj"
                ><?= e($school_address) ?></textarea>

            </div>


            <!-- Phone -->
            <div class="form-group">

                <label for="school_phone">
                    Phone Number
                </label>

                <input
                    type="text"
                    id="school_phone"
                    name="school_phone"
                    value="<?= e($school_phone) ?>"
                    placeholder="01XXXXXXXXX"
                >

            </div>


            <!-- Email -->
            <div class="form-group">

                <label for="school_email">
                    Email
                </label>

                <input
                    type="email"
                    id="school_email"
                    name="school_email"
                    value="<?= e($school_email) ?>"
                    placeholder="school@example.com"
                >

            </div>


            <!-- Website -->
            <div class="form-group">

                <label for="school_website">
                    Website
                </label>

                <input
                    type="url"
                    id="school_website"
                    name="school_website"
                    value="<?= e($school_website) ?>"
                    placeholder="https://example.com"
                >

            </div>


            <!-- Logo -->
            <div class="form-group">

                <label>
                    School Logo
                </label>

                <div class="logo-box">

                    <?php if (!empty($school_logo)): ?>

                        <img
                            src="../uploads/settings/<?= e(basename($school_logo)) ?>"
                            alt="School Logo"
                            id="logoPreview"
                        >

                    <?php else: ?>

                        <div class="no-logo"
                             id="noLogo">
                            No school logo uploaded.
                        </div>

                        <img
                            id="logoPreview"
                            src=""
                            alt="Logo Preview"
                            style="display:none;"
                        >

                    <?php endif; ?>


                    <input
                        type="file"
                        name="school_logo"
                        id="school_logo"
                        accept="image/jpeg,image/png,image/gif,image/webp"
                    >

                    <div class="hint">
                        JPG, PNG, GIF or WEBP — Maximum 5MB
                    </div>

                </div>

            </div>


            <!-- Buttons -->
            <div class="buttons">

                <button
                    type="submit"
                    class="btn btn-primary"
                >
                    💾 Save Settings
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

document.getElementById("school_logo").addEventListener("change", function(event) {

    const file = event.target.files[0];

    if (!file) {
        return;
    }

    const preview = document.getElementById("logoPreview");
    const noLogo = document.getElementById("noLogo");

    preview.src = URL.createObjectURL(file);
    preview.style.display = "block";

    if (noLogo) {
        noLogo.style.display = "none";
    }

});

</script>

</body>
</html>