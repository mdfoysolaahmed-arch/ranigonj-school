<?php

require_once "../config/database.php";

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: students.php");
    exit;
}

$id = (int) $_GET['id'];

$success = "";
$error = "";

/* =========================
   STUDENT DATA
========================= */

$stmt = $pdo->prepare("
    SELECT *
    FROM students
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$id]);

$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    die("Student not found.");
}


/* =========================
   UPDATE STUDENT
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $student_id = trim($_POST['student_id'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $date_of_birth = $_POST['date_of_birth'] ?? null;
    $gender = $_POST['gender'] ?? '';
    $father_name = trim($_POST['father_name'] ?? '');
    $mother_name = trim($_POST['mother_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $guardian_phone = trim($_POST['guardian_phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $previous_school = trim($_POST['previous_school'] ?? '');
    $admission_date = $_POST['admission_date'] ?? null;
    $admission_type = trim($_POST['admission_type'] ?? '');
    $status = $_POST['status'] ?? 'active';


    if ($student_id === '' || $name === '') {

        $error = "Student ID এবং শিক্ষার্থীর নাম অবশ্যই দিতে হবে।";

    } else {

        try {

            /* Check duplicate Student ID */

            $check = $pdo->prepare("
                SELECT id
                FROM students
                WHERE student_id = ?
                AND id != ?
                LIMIT 1
            ");

            $check->execute([
                $student_id,
                $id
            ]);

            if ($check->fetch()) {

                $error = "এই Student ID ইতোমধ্যে অন্য একজন শিক্ষার্থীর আছে।";

            } else {

                /* =========================
                   PHOTO UPLOAD
                ========================= */

                $photoName = $student['photo'];

                if (
                    isset($_FILES['photo']) &&
                    $_FILES['photo']['error'] === UPLOAD_ERR_OK
                ) {

                    $uploadDir = "../uploads/students/";

                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0777, true);
                    }

                    $allowed = [
                        'image/jpeg',
                        'image/png',
                        'image/webp'
                    ];

                    $fileType = mime_content_type(
                        $_FILES['photo']['tmp_name']
                    );

                    if (!in_array($fileType, $allowed)) {

                        $error = "শুধু JPG, PNG অথবা WEBP ছবি ব্যবহার করুন।";

                    } else {

                        $extension = strtolower(
                            pathinfo(
                                $_FILES['photo']['name'],
                                PATHINFO_EXTENSION
                            )
                        );

                        $photoName =
                            'student_' .
                            $id .
                            '_' .
                            time() .
                            '.' .
                            $extension;

                        $target =
                            $uploadDir .
                            $photoName;

                        if (!move_uploaded_file(
                            $_FILES['photo']['tmp_name'],
                            $target
                        )) {

                            $error = "ছবি আপলোড করা যায়নি।";
                        }
                    }
                }


                /* =========================
                   UPDATE
                ========================= */

                if ($error === "") {

                    $update = $pdo->prepare("
                        UPDATE students SET

                            student_id = ?,
                            name = ?,
                            date_of_birth = ?,
                            gender = ?,
                            father_name = ?,
                            mother_name = ?,
                            phone = ?,
                            guardian_phone = ?,
                            address = ?,
                            previous_school = ?,
                            photo = ?,
                            admission_date = ?,
                            admission_type = ?,
                            status = ?

                        WHERE id = ?
                    ");

                    $update->execute([

                        $student_id,
                        $name,
                        $date_of_birth ?: null,
                        $gender,
                        $father_name,
                        $mother_name,
                        $phone,
                        $guardian_phone,
                        $address,
                        $previous_school,
                        $photoName,
                        $admission_date ?: null,
                        $admission_type,
                        $status,
                        $id

                    ]);


                    $success =
                        "শিক্ষার্থীর তথ্য সফলভাবে আপডেট হয়েছে।";


                    /* Reload data */

                    $stmt->execute([$id]);

                    $student =
                        $stmt->fetch(PDO::FETCH_ASSOC);
                }
            }

        } catch (PDOException $e) {

            $error =
                "Database Error: " .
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

<title>
    Student Edit | Ranigonj High School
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

    background: #f4f7f6;

    color: #1d2b26;
}

.container {

    width: min(900px, 94%);

    margin: 35px auto;
}

.header {

    background:
        linear-gradient(
            135deg,
            #063d2c,
            #087f5b
        );

    color: white;

    padding: 22px 25px;

    border-radius: 16px 16px 0 0;
}

.header h1 {

    margin: 0;

    font-size: 24px;
}

.header p {

    margin: 5px 0 0;

    opacity: .75;

    font-size: 13px;
}

.form-box {

    background: white;

    padding: 28px;

    border-radius: 0 0 16px 16px;

    box-shadow:
        0 10px 35px rgba(0,0,0,.08);
}

.alert {

    padding: 12px 15px;

    border-radius: 8px;

    margin-bottom: 20px;

    font-size: 14px;
}

.success {

    background: #e7f8ef;

    color: #087f5b;

    border: 1px solid #bce5d1;
}

.error {

    background: #fff0f0;

    color: #c62828;

    border: 1px solid #f2c1c1;
}

.form-grid {

    display: grid;

    grid-template-columns:
        repeat(2, 1fr);

    gap: 18px;
}

.form-group {

    display: flex;

    flex-direction: column;

    gap: 6px;
}

.form-group.full {

    grid-column: 1 / -1;
}

label {

    font-size: 13px;

    font-weight: 700;

    color: #34453e;
}

input,
select,
textarea {

    width: 100%;

    padding: 11px 13px;

    border: 1px solid #dce6e2;

    border-radius: 9px;

    outline: none;

    font-family: inherit;

    font-size: 13px;

    background: #fbfdfc;

    transition: .2s;
}

input:focus,
select:focus,
textarea:focus {

    border-color: #087f5b;

    box-shadow:
        0 0 0 3px rgba(8,127,91,.08);

    background: white;
}

textarea {

    min-height: 90px;

    resize: vertical;
}

.current-photo {

    margin-bottom: 10px;
}

.current-photo img {

    width: 90px;

    height: 105px;

    object-fit: cover;

    border-radius: 10px;

    border: 2px solid #dce9e3;
}

.no-photo {

    width: 90px;

    height: 105px;

    display: flex;

    align-items: center;

    justify-content: center;

    background: #edf7f2;

    border-radius: 10px;

    color: #087f5b;

    font-size: 12px;

    text-align: center;
}

.actions {

    display: flex;

    justify-content: space-between;

    gap: 10px;

    margin-top: 28px;

    padding-top: 20px;

    border-top: 1px solid #edf1ef;
}

.btn {

    display: inline-block;

    padding: 11px 20px;

    border-radius: 9px;

    border: none;

    cursor: pointer;

    font-weight: 700;

    font-size: 13px;

    text-decoration: none;
}

.back-btn {

    background: #edf2f0;

    color: #44534d;
}

.save-btn {

    background:
        linear-gradient(
            135deg,
            #087f5b,
            #0a9b70
        );

    color: white;

    box-shadow:
        0 6px 18px rgba(8,127,91,.18);
}

.save-btn:hover {

    transform: translateY(-2px);
}

@media(max-width:650px) {

    .form-grid {

        grid-template-columns: 1fr;
    }

    .form-group.full {

        grid-column: auto;
    }

    .form-box {

        padding: 20px;
    }

    .header h1 {

        font-size: 20px;
    }

    .actions {

        flex-direction: column-reverse;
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


    <div class="header">

        <h1>
            ✏️ শিক্ষার্থীর তথ্য সম্পাদনা
        </h1>

        <p>
            Ranigonj High School — Student Management
        </p>

    </div>


    <div class="form-box">


        <?php if ($success): ?>

            <div class="alert success">
                ✅ <?= htmlspecialchars($success) ?>
            </div>

        <?php endif; ?>


        <?php if ($error): ?>

            <div class="alert error">
                ❌ <?= htmlspecialchars($error) ?>
            </div>

        <?php endif; ?>


        <form
            method="POST"
            enctype="multipart/form-data"
        >


            <div class="form-grid">


                <div class="form-group">

                    <label>
                        Student ID *
                    </label>

                    <input
                        type="text"
                        name="student_id"
                        value="<?= htmlspecialchars($student['student_id'] ?? '') ?>"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>
                        শিক্ষার্থীর নাম *
                    </label>

                    <input
                        type="text"
                        name="name"
                        value="<?= htmlspecialchars($student['name'] ?? '') ?>"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>
                        জন্ম তারিখ
                    </label>

                    <input
                        type="date"
                        name="date_of_birth"
                        value="<?= htmlspecialchars($student['date_of_birth'] ?? '') ?>"
                    >

                </div>


                <div class="form-group">

                    <label>
                        লিঙ্গ
                    </label>

                    <select name="gender">

                        <option value="">
                            নির্বাচন করুন
                        </option>

                        <option
                            value="Male"
                            <?= ($student['gender'] ?? '') === 'Male' ? 'selected' : '' ?>
                        >
                            ছেলে
                        </option>

                        <option
                            value="Female"
                            <?= ($student['gender'] ?? '') === 'Female' ? 'selected' : '' ?>
                        >
                            মেয়ে
                        </option>

                        <option
                            value="Other"
                            <?= ($student['gender'] ?? '') === 'Other' ? 'selected' : '' ?>
                        >
                            অন্যান্য
                        </option>

                    </select>

                </div>


                <div class="form-group">

                    <label>
                        পিতার নাম
                    </label>

                    <input
                        type="text"
                        name="father_name"
                        value="<?= htmlspecialchars($student['father_name'] ?? '') ?>"
                    >

                </div>


                <div class="form-group">

                    <label>
                        মাতার নাম
                    </label>

                    <input
                        type="text"
                        name="mother_name"
                        value="<?= htmlspecialchars($student['mother_name'] ?? '') ?>"
                    >

                </div>


                <div class="form-group">

                    <label>
                        শিক্ষার্থীর ফোন
                    </label>

                    <input
                        type="text"
                        name="phone"
                        value="<?= htmlspecialchars($student['phone'] ?? '') ?>"
                    >

                </div>


                <div class="form-group">

                    <label>
                        অভিভাবকের ফোন
                    </label>

                    <input
                        type="text"
                        name="guardian_phone"
                        value="<?= htmlspecialchars($student['guardian_phone'] ?? '') ?>"
                    >

                </div>


                <div class="form-group full">

                    <label>
                        ঠিকানা
                    </label>

                    <textarea
                        name="address"
                    ><?= htmlspecialchars($student['address'] ?? '') ?></textarea>

                </div>


                <div class="form-group full">

                    <label>
                        পূর্বের বিদ্যালয়
                    </label>

                    <input
                        type="text"
                        name="previous_school"
                        value="<?= htmlspecialchars($student['previous_school'] ?? '') ?>"
                    >

                </div>


                <div class="form-group">

                    <label>
                        ভর্তি তারিখ
                    </label>

                    <input
                        type="date"
                        name="admission_date"
                        value="<?= htmlspecialchars($student['admission_date'] ?? '') ?>"
                    >

                </div>


                <div class="form-group">

                    <label>
                        Admission Type
                    </label>

                    <input
                        type="text"
                        name="admission_type"
                        value="<?= htmlspecialchars($student['admission_type'] ?? '') ?>"
                    >

                </div>


                <div class="form-group">

                    <label>
                        Status
                    </label>

                    <select name="status">

                        <option
                            value="active"
                            <?= ($student['status'] ?? '') === 'active' ? 'selected' : '' ?>
                        >
                            Active
                        </option>

                        <option
                            value="inactive"
                            <?= ($student['status'] ?? '') === 'inactive' ? 'selected' : '' ?>
                        >
                            Inactive
                        </option>

                    </select>

                </div>


                <div class="form-group">

                    <label>
                        শিক্ষার্থীর ছবি
                    </label>


                    <div class="current-photo">

                        <?php if (!empty($student['photo'])): ?>

                            <img
                                src="../uploads/students/<?= htmlspecialchars($student['photo']) ?>"
                                alt="Student Photo"
                            >

                        <?php else: ?>

                            <div class="no-photo">
                                কোনো ছবি নেই
                            </div>

                        <?php endif; ?>

                    </div>


                    <input
                        type="file"
                        name="photo"
                        accept="image/jpeg,image/png,image/webp"
                    >

                </div>


            </div>


            <div class="actions">

                <a
                    href="students.php"
                    class="btn back-btn"
                >
                    ← ফিরে যান
                </a>


                <button
                    type="submit"
                    class="btn save-btn"
                >
                    💾 তথ্য আপডেট করুন
                </button>

            </div>


        </form>


    </div>

</div>


</body>

</html>