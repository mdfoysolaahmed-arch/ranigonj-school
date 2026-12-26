<?php
session_start();
require_once "../config/database.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$message = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $title = trim($_POST["title"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $publish_date = $_POST["publish_date"] ?? date("Y-m-d");
    $expiry_date = !empty($_POST["expiry_date"]) ? $_POST["expiry_date"] : null;
    $is_important = isset($_POST["is_important"]) ? 1 : 0;
    $status = $_POST["status"] ?? "draft";

    if ($title === "") {
        $error = "Notice title দিতে হবে।";
    } else {

        $notice_file = null;

        // Upload folder
        $uploadDir = "../uploads/notices/";

        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        // File upload
        if (isset($_FILES["notice_file"]) && $_FILES["notice_file"]["error"] !== UPLOAD_ERR_NO_FILE) {

            if ($_FILES["notice_file"]["error"] === UPLOAD_ERR_OK) {

                $fileName = $_FILES["notice_file"]["name"];
                $tmpName = $_FILES["notice_file"]["tmp_name"];
                $fileSize = $_FILES["notice_file"]["size"];

                $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

                $allowed = ["pdf", "jpg", "jpeg", "png"];

                if (!in_array($extension, $allowed)) {
                    $error = "শুধুমাত্র PDF, JPG, JPEG অথবা PNG ফাইল দেওয়া যাবে।";
                } elseif ($fileSize > 5 * 1024 * 1024) {
                    $error = "ফাইলের সর্বোচ্চ সাইজ 5MB হতে পারবে।";
                } else {

                    $newFileName = "notice_" . time() . "_" . uniqid() . "." . $extension;

                    if (move_uploaded_file($tmpName, $uploadDir . $newFileName)) {
                        $notice_file = $newFileName;
                    } else {
                        $error = "ফাইল Upload করা যায়নি।";
                    }
                }

            } else {
                $error = "ফাইল Upload করতে সমস্যা হয়েছে।";
            }
        }

        if ($error === "") {

            try {

                $sql = "INSERT INTO notices
                        (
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
                        )
                        VALUES
                        (
                            ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW()
                        )";

                $stmt = $pdo->prepare($sql);

                $stmt->execute([
                    $title,
                    $description,
                    $notice_file,
                    $publish_date,
                    $expiry_date,
                    $is_important,
                    $status,
                    $_SESSION["user_id"]
                ]);

                header("Location: notices.php?success=added");
                exit;

            } catch (PDOException $e) {
                $error = "Notice Save করতে সমস্যা হয়েছে: " . $e->getMessage();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Add Notice | Ranigonj High School</title>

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
    background: white;
    border-radius: 16px;
    box-shadow: 0 8px 30px rgba(0,0,0,0.08);
    overflow: hidden;
}

.header {
    background: linear-gradient(135deg, #0f766e, #115e59);
    color: white;
    padding: 25px 30px;
}

.header h1 {
    margin: 0;
    font-size: 26px;
}

.header p {
    margin: 7px 0 0;
    opacity: 0.9;
}

.form {
    padding: 30px;
}

.form-group {
    margin-bottom: 20px;
}

label {
    display: block;
    font-weight: bold;
    margin-bottom: 8px;
}

input[type="text"],
input[type="date"],
textarea,
select {
    width: 100%;
    padding: 13px 14px;
    border: 1px solid #d1d5db;
    border-radius: 9px;
    font-size: 15px;
    outline: none;
}

input:focus,
textarea:focus,
select:focus {
    border-color: #0f766e;
    box-shadow: 0 0 0 3px rgba(15,118,110,0.10);
}

textarea {
    min-height: 180px;
    resize: vertical;
}

.row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
}

.file-box {
    border: 2px dashed #cbd5e1;
    border-radius: 10px;
    padding: 20px;
    background: #f8fafc;
}

.file-box input {
    width: 100%;
}

.help {
    margin-top: 7px;
    color: #64748b;
    font-size: 13px;
}

.checkbox {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px;
    background: #fff7ed;
    border-radius: 9px;
    border: 1px solid #fed7aa;
}

.checkbox input {
    width: 18px;
    height: 18px;
}

.checkbox label {
    margin: 0;
    color: #9a3412;
}

.alert {
    padding: 13px 15px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.error {
    background: #fee2e2;
    color: #991b1b;
}

.buttons {
    display: flex;
    gap: 12px;
    margin-top: 25px;
}

.btn {
    border: none;
    padding: 13px 22px;
    border-radius: 9px;
    cursor: pointer;
    font-size: 15px;
    font-weight: bold;
    text-decoration: none;
    display: inline-block;
}

.btn-save {
    background: #0f766e;
    color: white;
}

.btn-save:hover {
    background: #115e59;
}

.btn-back {
    background: #e5e7eb;
    color: #374151;
}

@media (max-width: 650px) {

    .container {
        margin: 15px auto;
        padding: 10px;
    }

    .form {
        padding: 20px;
    }

    .row {
        grid-template-columns: 1fr;
        gap: 0;
    }

    .buttons {
        flex-direction: column;
    }

    .btn {
        text-align: center;
    }
}

</style>
</head>

<body>

<div class="container">

    <div class="card">

        <div class="header">
            <h1>📢 Add New Notice</h1>
            <p>Ranigonj High School — Notice Management</p>
        </div>

        <div class="form">

            <?php if ($error): ?>
                <div class="alert error">
                    ❌ <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data">

                <div class="form-group">
                    <label>Notice Title *</label>

                    <input
                        type="text"
                        name="title"
                        placeholder="যেমন: অর্ধবার্ষিক পরীক্ষার সময়সূচি"
                        value="<?= htmlspecialchars($_POST["title"] ?? "") ?>"
                        required
                    >
                </div>


                <div class="form-group">

                    <label>Notice Description</label>

                    <textarea
                        name="description"
                        placeholder="Notice সম্পর্কে বিস্তারিত লিখুন..."
                    ><?= htmlspecialchars($_POST["description"] ?? "") ?></textarea>

                </div>


                <div class="form-group">

                    <label>Notice File</label>

                    <div class="file-box">

                        <input
                            type="file"
                            name="notice_file"
                            accept=".pdf,.jpg,.jpeg,.png"
                        >

                        <div class="help">
                            PDF / JPG / JPEG / PNG — সর্বোচ্চ 5MB
                        </div>

                    </div>

                </div>


                <div class="row">

                    <div class="form-group">

                        <label>Publish Date *</label>

                        <input
                            type="date"
                            name="publish_date"
                            value="<?= htmlspecialchars($_POST["publish_date"] ?? date("Y-m-d")) ?>"
                            required
                        >

                    </div>


                    <div class="form-group">

                        <label>Expiry Date</label>

                        <input
                            type="date"
                            name="expiry_date"
                            value="<?= htmlspecialchars($_POST["expiry_date"] ?? "") ?>"
                        >

                        <div class="help">
                            Expiry না থাকলে খালি রাখুন।
                        </div>

                    </div>

                </div>


                <div class="form-group">

                    <label>Status</label>

                    <select name="status">

                        <option value="draft"
                            <?= (($_POST["status"] ?? "") === "draft") ? "selected" : "" ?>>
                            Draft
                        </option>

                        <option value="published"
                            <?= (($_POST["status"] ?? "") === "published") ? "selected" : "" ?>>
                            Published
                        </option>

                    </select>

                </div>


                <div class="form-group">

                    <div class="checkbox">

                        <input
                            type="checkbox"
                            name="is_important"
                            id="important"
                            <?= isset($_POST["is_important"]) ? "checked" : "" ?>
                        >

                        <label for="important">
                            ⭐ এটি গুরুত্বপূর্ণ Notice
                        </label>

                    </div>

                </div>


                <div class="buttons">

                    <button
                        type="submit"
                        class="btn btn-save"
                    >
                        💾 Save Notice
                    </button>

                    <a
                        href="notices.php"
                        class="btn btn-back"
                    >
                        ← Back to Notices
                    </a>

                </div>

            </form>

        </div>

    </div>

</div>

</body>
</html>