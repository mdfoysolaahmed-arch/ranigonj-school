<?php
session_start();
require_once "../config/database.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;

if ($id <= 0) {
    header("Location: notices.php");
    exit;
}

$message = "";
$error = "";

/*
|--------------------------------------------------------------------------
| Existing Notice
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("SELECT * FROM notices WHERE id = ?");
$stmt->execute([$id]);
$notice = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$notice) {
    header("Location: notices.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| Update Notice
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $title = trim($_POST["title"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $publish_date = $_POST["publish_date"] ?? date("Y-m-d");
    $expiry_date = !empty($_POST["expiry_date"])
        ? $_POST["expiry_date"]
        : null;

    $is_important = isset($_POST["is_important"]) ? 1 : 0;

    $status = $_POST["status"] ?? "draft";

    /*
    |--------------------------------------------------------------------------
    | Validation
    |--------------------------------------------------------------------------
    */

    if ($title === "") {

        $error = "Notice title দিতে হবে।";

    } else {

        $notice_file = $notice["notice_file"];

        /*
        |--------------------------------------------------------------------------
        | File Upload
        |--------------------------------------------------------------------------
        */

        if (
            isset($_FILES["notice_file"]) &&
            $_FILES["notice_file"]["error"] !== UPLOAD_ERR_NO_FILE
        ) {

            if ($_FILES["notice_file"]["error"] === UPLOAD_ERR_OK) {

                $fileName = $_FILES["notice_file"]["name"];
                $tmpName = $_FILES["notice_file"]["tmp_name"];
                $fileSize = $_FILES["notice_file"]["size"];

                $extension = strtolower(
                    pathinfo($fileName, PATHINFO_EXTENSION)
                );

                $allowed = [
                    "pdf",
                    "jpg",
                    "jpeg",
                    "png"
                ];

                if (!in_array($extension, $allowed)) {

                    $error = "শুধুমাত্র PDF, JPG, JPEG অথবা PNG ফাইল দেওয়া যাবে।";

                } elseif ($fileSize > 5 * 1024 * 1024) {

                    $error = "ফাইলের সর্বোচ্চ সাইজ 5MB হতে পারবে।";

                } else {

                    $uploadDir = "../uploads/notices/";

                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0777, true);
                    }

                    $newFileName =
                        "notice_" .
                        time() .
                        "_" .
                        uniqid() .
                        "." .
                        $extension;

                    if (
                        move_uploaded_file(
                            $tmpName,
                            $uploadDir . $newFileName
                        )
                    ) {

                        /*
                        |--------------------------------------------------------------------------
                        | Delete Old File
                        |--------------------------------------------------------------------------
                        */

                        if (!empty($notice["notice_file"])) {

                            $oldFile =
                                $uploadDir .
                                $notice["notice_file"];

                            if (file_exists($oldFile)) {
                                unlink($oldFile);
                            }
                        }

                        $notice_file = $newFileName;

                    } else {

                        $error = "নতুন ফাইল Upload করা যায়নি।";
                    }
                }

            } else {

                $error = "ফাইল Upload করতে সমস্যা হয়েছে।";
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Database Update
        |--------------------------------------------------------------------------
        */

        if ($error === "") {

            try {

                $sql = "UPDATE notices SET
                            title = ?,
                            description = ?,
                            notice_file = ?,
                            publish_date = ?,
                            expiry_date = ?,
                            is_important = ?,
                            status = ?,
                            updated_at = NOW()
                        WHERE id = ?";

                $stmt = $pdo->prepare($sql);

                $stmt->execute([
                    $title,
                    $description,
                    $notice_file,
                    $publish_date,
                    $expiry_date,
                    $is_important,
                    $status,
                    $id
                ]);

                header("Location: notices.php?success=updated");
                exit;

            } catch (PDOException $e) {

                $error =
                    "Notice Update করতে সমস্যা হয়েছে: " .
                    $e->getMessage();
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| Display Values
|--------------------------------------------------------------------------
*/

$titleValue =
    $_POST["title"] ??
    $notice["title"];

$descriptionValue =
    $_POST["description"] ??
    $notice["description"];

$publishDateValue =
    $_POST["publish_date"] ??
    $notice["publish_date"];

$expiryDateValue =
    $_POST["expiry_date"] ??
    $notice["expiry_date"];

$statusValue =
    $_POST["status"] ??
    $notice["status"];

$importantValue =
    isset($_POST["is_important"])
        ? 1
        : (int)$notice["is_important"];

?>

<!DOCTYPE html>

<html lang="bn">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>Edit Notice | Ranigonj High School</title>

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

    border-radius: 18px;

    box-shadow:
        0 10px 35px rgba(0,0,0,0.08);

    overflow: hidden;
}

.header {

    background:
        linear-gradient(
            135deg,
            #0f766e,
            #115e59
        );

    color: white;

    padding: 28px 30px;
}

.header h1 {

    margin: 0;

    font-size: 27px;
}

.header p {

    margin: 8px 0 0;

    opacity: 0.9;
}

.form {

    padding: 30px;
}

.form-group {

    margin-bottom: 21px;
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

    background: white;
}

input:focus,
textarea:focus,
select:focus {

    border-color: #0f766e;

    box-shadow:
        0 0 0 3px
        rgba(15,118,110,0.10);
}

textarea {

    min-height: 180px;

    resize: vertical;
}

.row {

    display: grid;

    grid-template-columns:
        1fr 1fr;

    gap: 20px;
}

.file-box {

    border:
        2px dashed #cbd5e1;

    border-radius: 10px;

    padding: 20px;

    background: #f8fafc;
}

.file-box input {

    width: 100%;
}

.current-file {

    margin-top: 12px;

    padding: 12px;

    background: #ecfdf5;

    border: 1px solid #a7f3d0;

    border-radius: 8px;

    font-size: 14px;
}

.current-file a {

    color: #047857;

    font-weight: bold;

    text-decoration: none;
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

    padding: 13px;

    background: #fff7ed;

    border-radius: 9px;

    border:
        1px solid #fed7aa;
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

    margin-top: 28px;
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

.btn-back:hover {

    background: #d1d5db;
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

    .header h1 {

        font-size: 23px;
    }
}

</style>

</head>

<body>

<div class="container">

<div class="card">

    <div class="header">

        <h1>✏️ Edit Notice</h1>

        <p>
            Ranigonj High School — Notice Management
        </p>

    </div>


    <div class="form">

        <?php if ($error): ?>

            <div class="alert error">

                ❌
                <?= htmlspecialchars($error) ?>

            </div>

        <?php endif; ?>


        <form
            method="POST"
            enctype="multipart/form-data"
        >

            <!-- Title -->

            <div class="form-group">

                <label>
                    Notice Title *
                </label>

                <input
                    type="text"
                    name="title"
                    value="<?= htmlspecialchars($titleValue) ?>"
                    required
                >

            </div>


            <!-- Description -->

            <div class="form-group">

                <label>
                    Notice Description
                </label>

                <textarea
                    name="description"
                    placeholder="Notice সম্পর্কে বিস্তারিত লিখুন..."
                ><?= htmlspecialchars($descriptionValue) ?></textarea>

            </div>


            <!-- File -->

            <div class="form-group">

                <label>
                    Notice File
                </label>

                <div class="file-box">

                    <input
                        type="file"
                        name="notice_file"
                        accept=".pdf,.jpg,.jpeg,.png"
                    >

                    <div class="help">

                        নতুন File দিলে আগের File
                        automatically replace হবে।

                        <br>

                        PDF / JPG / JPEG / PNG —
                        সর্বোচ্চ 5MB

                    </div>


                    <?php if (!empty($notice["notice_file"])): ?>

                        <div class="current-file">

                            📎 বর্তমান File:

                            <a
                                href="../uploads/notices/<?= htmlspecialchars($notice["notice_file"]) ?>"
                                target="_blank"
                            >
                                <?= htmlspecialchars($notice["notice_file"]) ?>
                            </a>

                        </div>

                    <?php else: ?>

                        <div class="current-file">

                            📎 বর্তমানে কোনো File নেই।

                        </div>

                    <?php endif; ?>

                </div>

            </div>


            <!-- Dates -->

            <div class="row">

                <div class="form-group">

                    <label>
                        Publish Date *
                    </label>

                    <input
                        type="date"
                        name="publish_date"
                        value="<?= htmlspecialchars($publishDateValue) ?>"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>
                        Expiry Date
                    </label>

                    <input
                        type="date"
                        name="expiry_date"
                        value="<?= htmlspecialchars($expiryDateValue ?? "") ?>"
                    >

                    <div class="help">

                        Expiry না থাকলে খালি রাখুন।

                    </div>

                </div>

            </div>


            <!-- Status -->

            <div class="form-group">

                <label>
                    Status
                </label>

                <select name="status">

                    <option
                        value="draft"
                        <?= $statusValue === "draft"
                            ? "selected"
                            : "" ?>
                    >
                        Draft
                    </option>

                    <option
                        value="published"
                        <?= $statusValue === "published"
                            ? "selected"
                            : "" ?>
                    >
                        Published
                    </option>

                </select>

            </div>


            <!-- Important -->

            <div class="form-group">

                <div class="checkbox">

                    <input
                        type="checkbox"
                        name="is_important"
                        id="important"
                        <?= $importantValue
                            ? "checked"
                            : "" ?>
                    >

                    <label for="important">

                        ⭐ এটি গুরুত্বপূর্ণ Notice

                    </label>

                </div>

            </div>


            <!-- Buttons -->

            <div class="buttons">

                <button
                    type="submit"
                    class="btn btn-save"
                >
                    💾 Update Notice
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