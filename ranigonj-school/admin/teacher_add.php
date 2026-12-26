<?php
session_start();
require_once "../config/database.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $teacher_id   = trim($_POST["teacher_id"] ?? "");
    $name         = trim($_POST["name"] ?? "");
    $designation  = trim($_POST["designation"] ?? "");
    $subject      = trim($_POST["subject"] ?? "");
    $phone        = trim($_POST["phone"] ?? "");
    $email        = trim($_POST["email"] ?? "");
    $joining_date = !empty($_POST["joining_date"])
                    ? $_POST["joining_date"]
                    : null;
    $address      = trim($_POST["address"] ?? "");
    $status       = $_POST["status"] ?? "active";

    if ($teacher_id === "") {
        $error = "Teacher ID দিতে হবে।";
    } elseif ($name === "") {
        $error = "Teacher-এর নাম দিতে হবে।";
    } elseif (!in_array($status, ["active", "inactive"])) {
        $error = "Invalid status।";
    }

    /*
    |--------------------------------------------------------------------------
    | Check Duplicate Teacher ID
    |--------------------------------------------------------------------------
    */

    if ($error === "") {

        $stmt = $pdo->prepare(
            "SELECT id FROM teachers WHERE teacher_id = ? LIMIT 1"
        );

        $stmt->execute([$teacher_id]);

        if ($stmt->fetch()) {
            $error = "এই Teacher ID ইতোমধ্যে ব্যবহার করা হয়েছে।";
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Photo Upload
    |--------------------------------------------------------------------------
    */

    $photo = null;

    if (
        $error === "" &&
        isset($_FILES["photo"]) &&
        $_FILES["photo"]["error"] !== UPLOAD_ERR_NO_FILE
    ) {

        if ($_FILES["photo"]["error"] !== UPLOAD_ERR_OK) {

            $error = "Photo Upload করতে সমস্যা হয়েছে।";

        } else {

            $fileSize = $_FILES["photo"]["size"];
            $tmpName  = $_FILES["photo"]["tmp_name"];

            $extension = strtolower(
                pathinfo(
                    $_FILES["photo"]["name"],
                    PATHINFO_EXTENSION
                )
            );

            $allowed = [
                "jpg",
                "jpeg",
                "png",
                "webp"
            ];

            if (!in_array($extension, $allowed)) {

                $error =
                    "শুধুমাত্র JPG, JPEG, PNG অথবা WEBP ছবি দেওয়া যাবে।";

            } elseif ($fileSize > 2 * 1024 * 1024) {

                $error = "ছবির সর্বোচ্চ সাইজ 2MB হতে পারবে।";

            } else {

                $uploadDir = "../uploads/teachers/";

                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }

                $photo =
                    "teacher_" .
                    time() .
                    "_" .
                    bin2hex(random_bytes(5)) .
                    "." .
                    $extension;

                if (
                    !move_uploaded_file(
                        $tmpName,
                        $uploadDir . $photo
                    )
                ) {

                    $error = "Photo Upload করা যায়নি।";
                    $photo = null;
                }
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Save Teacher
    |--------------------------------------------------------------------------
    */

    if ($error === "") {

        try {

            $sql = "INSERT INTO teachers
                    (
                        teacher_id,
                        name,
                        designation,
                        subject,
                        phone,
                        email,
                        photo,
                        joining_date,
                        address,
                        status,
                        created_at,
                        updated_at
                    )
                    VALUES
                    (
                        ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW()
                    )";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                $teacher_id,
                $name,
                $designation !== "" ? $designation : null,
                $subject !== "" ? $subject : null,
                $phone !== "" ? $phone : null,
                $email !== "" ? $email : null,
                $photo,
                $joining_date,
                $address !== "" ? $address : null,
                $status
            ]);

            header("Location: teachers.php?success=added");
            exit;

        } catch (PDOException $e) {

            // যদি database save ব্যর্থ হয়,
            // uploaded photo থাকলে delete করা হবে
            if ($photo !== null) {

                $photoPath =
                    "../uploads/teachers/" . $photo;

                if (file_exists($photoPath)) {
                    unlink($photoPath);
                }
            }

            $error =
                "Teacher Save করতে সমস্যা হয়েছে: " .
                $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="bn">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>Add Teacher | Ranigonj High School</title>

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

    max-width: 950px;

    margin: 35px auto;

    padding: 20px;
}

.card {

    background: #fff;

    border-radius: 18px;

    overflow: hidden;

    box-shadow:
        0 10px 35px rgba(0,0,0,0.08);
}

.header {

    padding: 28px 30px;

    color: white;

    background:
        linear-gradient(
            135deg,
            #0f766e,
            #115e59
        );
}

.header h1 {

    margin: 0;

    font-size: 28px;
}

.header p {

    margin: 7px 0 0;

    opacity: .9;
}

.form {

    padding: 30px;
}

.alert {

    padding: 13px 15px;

    border-radius: 9px;

    margin-bottom: 20px;

    background: #fee2e2;

    color: #991b1b;
}

.row {

    display: grid;

    grid-template-columns: 1fr 1fr;

    gap: 20px;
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
        rgba(15,118,110,.10);
}

textarea {

    min-height: 120px;

    resize: vertical;
}

.file-box {

    padding: 18px;

    border: 2px dashed #cbd5e1;

    border-radius: 10px;

    background: #f8fafc;
}

.help {

    margin-top: 7px;

    color: #64748b;

    font-size: 13px;
}

.buttons {

    display: flex;

    gap: 12px;

    margin-top: 25px;
}

.btn {

    border: 0;

    padding: 13px 22px;

    border-radius: 9px;

    text-decoration: none;

    font-size: 15px;

    font-weight: bold;

    cursor: pointer;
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

        font-size: 24px;
    }
}

</style>

</head>

<body>

<div class="container">

<div class="card">

    <div class="header">

        <h1>👨‍🏫 Add New Teacher</h1>

        <p>
            Ranigonj High School — Teacher Management
        </p>

    </div>


    <div class="form">

        <?php if ($error): ?>

            <div class="alert">

                ❌ <?= htmlspecialchars($error) ?>

            </div>

        <?php endif; ?>


        <form
            method="POST"
            enctype="multipart/form-data"
        >


            <!-- Teacher ID + Name -->

            <div class="row">

                <div class="form-group">

                    <label>
                        Teacher ID *
                    </label>

                    <input
                        type="text"
                        name="teacher_id"
                        placeholder="যেমন: 02"
                        value="<?= htmlspecialchars(
                            $_POST["teacher_id"] ?? ""
                        ) ?>"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>
                        Teacher Name *
                    </label>

                    <input
                        type="text"
                        name="name"
                        placeholder="শিক্ষকের পূর্ণ নাম"
                        value="<?= htmlspecialchars(
                            $_POST["name"] ?? ""
                        ) ?>"
                        required
                    >

                </div>

            </div>


            <!-- Designation + Subject -->

            <div class="row">

                <div class="form-group">

                    <label>
                        Designation
                    </label>

                    <input
                        type="text"
                        name="designation"
                        placeholder="যেমন: Assistant Teacher"
                        value="<?= htmlspecialchars(
                            $_POST["designation"] ?? ""
                        ) ?>"
                    >

                </div>


                <div class="form-group">

                    <label>
                        Subject
                    </label>

                    <input
                        type="text"
                        name="subject"
                        placeholder="যেমন: ICT"
                        value="<?= htmlspecialchars(
                            $_POST["subject"] ?? ""
                        ) ?>"
                    >

                </div>

            </div>


            <!-- Phone + Email -->

            <div class="row">

                <div class="form-group">

                    <label>
                        Phone
                    </label>

                    <input
                        type="text"
                        name="phone"
                        placeholder="01XXXXXXXXX"
                        value="<?= htmlspecialchars(
                            $_POST["phone"] ?? ""
                        ) ?>"
                    >

                </div>


                <div class="form-group">

                    <label>
                        Email
                    </label>

                    <input
                        type="email"
                        name="email"
                        placeholder="teacher@example.com"
                        value="<?= htmlspecialchars(
                            $_POST["email"] ?? ""
                        ) ?>"
                    >

                </div>

            </div>


            <!-- Joining Date + Status -->

            <div class="row">

                <div class="form-group">

                    <label>
                        Joining Date
                    </label>

                    <input
                        type="date"
                        name="joining_date"
                        value="<?= htmlspecialchars(
                            $_POST["joining_date"] ?? ""
                        ) ?>"
                    >

                </div>


                <div class="form-group">

                    <label>
                        Status
                    </label>

                    <select name="status">

                        <option
                            value="active"
                            <?= ($_POST["status"] ?? "active")
                                === "active"
                                ? "selected"
                                : "" ?>
                        >
                            Active
                        </option>

                        <option
                            value="inactive"
                            <?= ($_POST["status"] ?? "")
                                === "inactive"
                                ? "selected"
                                : "" ?>
                        >
                            Inactive
                        </option>

                    </select>

                </div>

            </div>


            <!-- Address -->

            <div class="form-group">

                <label>
                    Address
                </label>

                <textarea
                    name="address"
                    placeholder="Teacher-এর ঠিকানা..."
                ><?= htmlspecialchars(
                    $_POST["address"] ?? ""
                ) ?></textarea>

            </div>


            <!-- Photo -->

            <div class="form-group">

                <label>
                    Teacher Photo
                </label>

                <div class="file-box">

                    <input
                        type="file"
                        name="photo"
                        accept=".jpg,.jpeg,.png,.webp"
                    >

                    <div class="help">

                        JPG / JPEG / PNG / WEBP

                        <br>

                        সর্বোচ্চ 2MB

                    </div>

                </div>

            </div>


            <!-- Buttons -->

            <div class="buttons">

                <button
                    type="submit"
                    class="btn btn-save"
                >
                    💾 Save Teacher
                </button>


                <a
                    href="teachers.php"
                    class="btn btn-back"
                >
                    ← Back to Teachers
                </a>

            </div>

        </form>

    </div>

</div>

</div>

</body>

</html>