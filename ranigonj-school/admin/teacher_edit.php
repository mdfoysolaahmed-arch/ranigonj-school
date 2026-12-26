<?php
session_start();
require_once "../config/database.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;

if ($id <= 0) {
    header("Location: teachers.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| Get Teacher
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT *
    FROM teachers
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$id]);

$teacher = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$teacher) {
    header("Location: teachers.php");
    exit;
}

$error = "";

/*
|--------------------------------------------------------------------------
| Update Teacher
|--------------------------------------------------------------------------
*/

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

    /*
    |--------------------------------------------------------------------------
    | Validation
    |--------------------------------------------------------------------------
    */

    if ($teacher_id === "") {

        $error = "Teacher ID দিতে হবে।";

    } elseif ($name === "") {

        $error = "Teacher-এর নাম দিতে হবে।";

    } elseif (!in_array($status, ["active", "inactive"])) {

        $error = "Invalid status।";
    }


    /*
    |--------------------------------------------------------------------------
    | Duplicate Teacher ID Check
    |--------------------------------------------------------------------------
    */

    if ($error === "") {

        $stmt = $pdo->prepare("
            SELECT id
            FROM teachers
            WHERE teacher_id = ?
              AND id != ?
            LIMIT 1
        ");

        $stmt->execute([
            $teacher_id,
            $id
        ]);

        if ($stmt->fetch()) {

            $error =
                "এই Teacher ID অন্য একজন Teacher ব্যবহার করছেন।";
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Photo
    |--------------------------------------------------------------------------
    */

    $photo = $teacher["photo"];

    if (
        $error === "" &&
        isset($_FILES["photo"]) &&
        $_FILES["photo"]["error"] !== UPLOAD_ERR_NO_FILE
    ) {

        if ($_FILES["photo"]["error"] !== UPLOAD_ERR_OK) {

            $error = "Photo Upload করতে সমস্যা হয়েছে।";

        } else {

            $tmpName = $_FILES["photo"]["tmp_name"];
            $fileSize = $_FILES["photo"]["size"];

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

                $error =
                    "ছবির সর্বোচ্চ সাইজ 2MB হতে পারবে।";

            } else {

                $uploadDir = "../uploads/teachers/";

                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }

                $newPhoto =
                    "teacher_" .
                    time() .
                    "_" .
                    bin2hex(random_bytes(5)) .
                    "." .
                    $extension;

                if (
                    move_uploaded_file(
                        $tmpName,
                        $uploadDir . $newPhoto
                    )
                ) {

                    /*
                    |--------------------------------------------------------------------------
                    | Delete Old Photo
                    |--------------------------------------------------------------------------
                    */

                    if (!empty($teacher["photo"])) {

                        $oldPhoto =
                            $uploadDir .
                            $teacher["photo"];

                        if (file_exists($oldPhoto)) {
                            unlink($oldPhoto);
                        }
                    }

                    $photo = $newPhoto;

                } else {

                    $error =
                        "নতুন Photo Upload করা যায়নি।";
                }
            }
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Update Database
    |--------------------------------------------------------------------------
    */

    if ($error === "") {

        try {

            $sql = "
                UPDATE teachers SET
                    teacher_id = ?,
                    name = ?,
                    designation = ?,
                    subject = ?,
                    phone = ?,
                    email = ?,
                    photo = ?,
                    joining_date = ?,
                    address = ?,
                    status = ?,
                    updated_at = NOW()
                WHERE id = ?
            ";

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
                $status,
                $id
            ]);

            header("Location: teachers.php?success=updated");
            exit;

        } catch (PDOException $e) {

            $error =
                "Teacher Update করতে সমস্যা হয়েছে: " .
                $e->getMessage();
        }
    }
}


/*
|--------------------------------------------------------------------------
| Form Values
|--------------------------------------------------------------------------
*/

$teacherIdValue =
    $_POST["teacher_id"] ?? $teacher["teacher_id"];

$nameValue =
    $_POST["name"] ?? $teacher["name"];

$designationValue =
    $_POST["designation"] ?? $teacher["designation"];

$subjectValue =
    $_POST["subject"] ?? $teacher["subject"];

$phoneValue =
    $_POST["phone"] ?? $teacher["phone"];

$emailValue =
    $_POST["email"] ?? $teacher["email"];

$joiningDateValue =
    $_POST["joining_date"] ?? $teacher["joining_date"];

$addressValue =
    $_POST["address"] ?? $teacher["address"];

$statusValue =
    $_POST["status"] ?? $teacher["status"];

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
    Edit Teacher | Ranigonj High School
</title>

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

    background: white;

    border-radius: 18px;

    overflow: hidden;

    box-shadow:
        0 10px 35px rgba(0,0,0,0.08);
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

    font-weight: bold;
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

.photo-section {

    display: flex;

    align-items: center;

    gap: 20px;

    flex-wrap: wrap;

    padding: 18px;

    background: #f8fafc;

    border: 1px solid #e2e8f0;

    border-radius: 12px;
}

.current-photo {

    width: 100px;

    height: 100px;

    border-radius: 50%;

    object-fit: cover;

    border: 3px solid #0f766e;
}

.no-photo {

    width: 100px;

    height: 100px;

    border-radius: 50%;

    display: flex;

    align-items: center;

    justify-content: center;

    background: #e2e8f0;

    color: #64748b;

    font-size: 40px;
}

.file-area {

    flex: 1;

    min-width: 230px;
}

.file-area input {

    width: 100%;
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

    border: none;

    padding: 13px 22px;

    border-radius: 9px;

    font-size: 15px;

    font-weight: bold;

    text-decoration: none;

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

        <h1>✏️ Edit Teacher</h1>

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
                        value="<?= htmlspecialchars(
                            $teacherIdValue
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
                        value="<?= htmlspecialchars(
                            $nameValue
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
                        value="<?= htmlspecialchars(
                            $designationValue ?? ""
                        ) ?>"
                        placeholder="যেমন: Assistant Teacher"
                    >

                </div>


                <div class="form-group">

                    <label>
                        Subject
                    </label>

                    <input
                        type="text"
                        name="subject"
                        value="<?= htmlspecialchars(
                            $subjectValue ?? ""
                        ) ?>"
                        placeholder="যেমন: ICT"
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
                        value="<?= htmlspecialchars(
                            $phoneValue ?? ""
                        ) ?>"
                        placeholder="01XXXXXXXXX"
                    >

                </div>


                <div class="form-group">

                    <label>
                        Email
                    </label>

                    <input
                        type="email"
                        name="email"
                        value="<?= htmlspecialchars(
                            $emailValue ?? ""
                        ) ?>"
                        placeholder="teacher@example.com"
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
                            $joiningDateValue ?? ""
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
                            <?= $statusValue === "active"
                                ? "selected"
                                : "" ?>
                        >
                            Active
                        </option>

                        <option
                            value="inactive"
                            <?= $statusValue === "inactive"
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
                    $addressValue ?? ""
                ) ?></textarea>

            </div>


            <!-- Photo -->

            <div class="form-group">

                <label>
                    Teacher Photo
                </label>

                <div class="photo-section">

                    <?php if (!empty($teacher["photo"])): ?>

                        <img
                            src="../uploads/teachers/<?= htmlspecialchars(
                                $teacher["photo"]
                            ) ?>"
                            class="current-photo"
                            alt="Teacher Photo"
                        >

                    <?php else: ?>

                        <div class="no-photo">
                            👤
                        </div>

                    <?php endif; ?>


                    <div class="file-area">

                        <input
                            type="file"
                            name="photo"
                            accept=".jpg,.jpeg,.png,.webp"
                        >

                        <div class="help">

                            নতুন ছবি দিলে পুরোনো ছবি
                            automatically replace হবে।

                            <br>

                            JPG / JPEG / PNG / WEBP —
                            সর্বোচ্চ 2MB

                        </div>

                    </div>

                </div>

            </div>


            <!-- Buttons -->

            <div class="buttons">

                <button
                    type="submit"
                    class="btn btn-save"
                >
                    💾 Update Teacher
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