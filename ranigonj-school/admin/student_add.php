<?php

require_once "../config/database.php";

$error = "";
$success = "";

/*
|--------------------------------------------------------------------------
| Load Classes
|--------------------------------------------------------------------------
*/

try {

    $stmt = $pdo->query("
        SELECT id, name
        FROM classes
        ORDER BY id ASC
    ");

    $classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    $classes = [];
}


/*
|--------------------------------------------------------------------------
| Load Sections
|--------------------------------------------------------------------------
*/

try {

    $stmt = $pdo->query("
        SELECT id, name
        FROM sections
        ORDER BY id ASC
    ");

    $sections = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    $sections = [];
}


/*
|--------------------------------------------------------------------------
| Add Student
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $student_id      = trim($_POST["student_id"] ?? "");
    $name            = trim($_POST["name"] ?? "");
    $date_of_birth   = $_POST["date_of_birth"] ?? "";
    $gender          = $_POST["gender"] ?? "";
    $father_name     = trim($_POST["father_name"] ?? "");
    $mother_name     = trim($_POST["mother_name"] ?? "");
    $phone           = trim($_POST["phone"] ?? "");
    $guardian_phone  = trim($_POST["guardian_phone"] ?? "");
    $address         = trim($_POST["address"] ?? "");
    $previous_school = trim($_POST["previous_school"] ?? "");
    $admission_date  = $_POST["admission_date"] ?? "";
    $admission_type  = $_POST["admission_type"] ?? "regular";
    $status          = $_POST["status"] ?? "active";

    $class_id        = (int)($_POST["class_id"] ?? 0);
    $section_id      = (int)($_POST["section_id"] ?? 0);
    $roll            = (int)($_POST["roll"] ?? 0);


    /*
    |--------------------------------------------------------------------------
    | Validation
    |--------------------------------------------------------------------------
    */

    if ($student_id === "") {

        $error = "Student ID দিন।";

    } elseif ($name === "") {

        $error = "শিক্ষার্থীর নাম দিন।";

    } elseif ($class_id <= 0) {

        $error = "Class নির্বাচন করুন।";

    } elseif ($section_id <= 0) {

        $error = "Section নির্বাচন করুন।";

    } elseif ($roll <= 0) {

        $error = "Roll Number দিন।";

    } else {

        try {

            $pdo->beginTransaction();


            /*
            |--------------------------------------------------------------------------
            | Check Duplicate Student ID
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                SELECT id
                FROM students
                WHERE student_id = ?
                LIMIT 1
            ");

            $stmt->execute([
                $student_id
            ]);

            if ($stmt->fetch()) {

                throw new Exception(
                    "এই Student ID ইতোমধ্যে ব্যবহার করা হয়েছে।"
                );
            }


            /*
            |--------------------------------------------------------------------------
            | Photo Upload
            |--------------------------------------------------------------------------
            */

            $photoName = null;

            if (
                isset($_FILES["photo"]) &&
                $_FILES["photo"]["error"] !== UPLOAD_ERR_NO_FILE
            ) {

                if (
                    $_FILES["photo"]["error"] !== UPLOAD_ERR_OK
                ) {

                    throw new Exception(
                        "ছবি Upload করা যায়নি।"
                    );
                }


                $allowedTypes = [
                    "image/jpeg",
                    "image/png",
                    "image/webp"
                ];

                $fileType =
                    mime_content_type(
                        $_FILES["photo"]["tmp_name"]
                    );

                if (
                    !in_array(
                        $fileType,
                        $allowedTypes,
                        true
                    )
                ) {

                    throw new Exception(
                        "শুধু JPG, PNG অথবা WEBP ছবি দেওয়া যাবে।"
                    );
                }


                if (
                    $_FILES["photo"]["size"] >
                    2 * 1024 * 1024
                ) {

                    throw new Exception(
                        "ছবির সর্বোচ্চ Size 2MB।"
                    );
                }


                $uploadDir =
                    "../uploads/students/";


                if (
                    !is_dir($uploadDir)
                ) {

                    mkdir(
                        $uploadDir,
                        0755,
                        true
                    );
                }


                $extension =
                    strtolower(
                        pathinfo(
                            $_FILES["photo"]["name"],
                            PATHINFO_EXTENSION
                        )
                    );


                $photoName =
                    "student_" .
                    time() .
                    "_" .
                    bin2hex(
                        random_bytes(4)
                    ) .
                    "." .
                    $extension;


                $photoPath =
                    $uploadDir .
                    $photoName;


                if (
                    !move_uploaded_file(
                        $_FILES["photo"]["tmp_name"],
                        $photoPath
                    )
                ) {

                    throw new Exception(
                        "ছবি Save করা যায়নি।"
                    );
                }
            }


            /*
            |--------------------------------------------------------------------------
            | Insert Student
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                INSERT INTO students
                (
                    student_id,
                    name,
                    date_of_birth,
                    gender,
                    father_name,
                    mother_name,
                    phone,
                    guardian_phone,
                    address,
                    previous_school,
                    photo,
                    admission_date,
                    admission_type,
                    status
                )
                VALUES
                (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
                )
            ");


            $stmt->execute([

                $student_id,

                $name,

                $date_of_birth !== ""
                    ? $date_of_birth
                    : null,

                $gender !== ""
                    ? $gender
                    : null,

                $father_name,

                $mother_name,

                $phone,

                $guardian_phone,

                $address,

                $previous_school,

                $photoName,

                $admission_date !== ""
                    ? $admission_date
                    : date("Y-m-d"),

                $admission_type,

                $status
            ]);


            $newStudentId =
                $pdo->lastInsertId();


            /*
            |--------------------------------------------------------------------------
            | Current Academic Year
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->query("
                SELECT id
                FROM academic_years
                WHERE status = 'active'
                ORDER BY id DESC
                LIMIT 1
            ");

            $academicYear =
                $stmt->fetch(PDO::FETCH_ASSOC);


            if (!$academicYear) {

                throw new Exception(
                    "কোনো Active Academic Year পাওয়া যায়নি।"
                );
            }


            /*
            |--------------------------------------------------------------------------
            | Check Existing Enrollment
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                SELECT id
                FROM student_enrollments
                WHERE
                    student_id = ?
                    AND academic_year_id = ?
                LIMIT 1
            ");

            $stmt->execute([

                $newStudentId,

                $academicYear["id"]

            ]);


            if ($stmt->fetch()) {

                throw new Exception(
                    "এই শিক্ষার্থীর Enrollment ইতোমধ্যে আছে।"
                );
            }


            /*
            |--------------------------------------------------------------------------
            | Insert Enrollment
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                INSERT INTO student_enrollments
                (
                    student_id,
                    academic_year_id,
                    class_id,
                    section_id,
                    roll,
                    status,
                    promotion_status
                )
                VALUES
                (
                    ?, ?, ?, ?, ?, ?, ?
                )
            ");


            $stmt->execute([

                $newStudentId,

                $academicYear["id"],

                $class_id,

                $section_id,

                $roll,

                "active",

                "pending"

            ]);


            $pdo->commit();


            $success =
                "শিক্ষার্থী সফলভাবে যোগ হয়েছে।";


            /*
            |--------------------------------------------------------------------------
            | Clear Form
            |--------------------------------------------------------------------------
            */

            $_POST = [];


        } catch (Exception $e) {

            if ($pdo->inTransaction()) {

                $pdo->rollBack();
            }

            $error = $e->getMessage();

        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {

                $pdo->rollBack();
            }

            $error =
                "Student যোগ করতে Database Error হয়েছে।";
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
    Add Student | Ranigonj High School
</title>


<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {

    font-family:
        Arial,
        "Noto Sans Bengali",
        sans-serif;

    background: #f4f8f6;

    color: #18251f;
}


/* HEADER */

.header {

    background:
        linear-gradient(
            135deg,
            #063d2c,
            #087f5b,
            #099268
        );

    color: white;

    padding: 20px;
}

.header-inner {

    width: min(1100px, 94%);

    margin: auto;

    display: flex;

    justify-content: space-between;

    align-items: center;
}

.header h2 {

    font-size: 20px;
}

.header p {

    margin-top: 3px;

    font-size: 10px;

    opacity: .75;
}

.back-btn {

    color: white;

    text-decoration: none;

    background:
        rgba(255,255,255,.14);

    padding: 9px 14px;

    border-radius: 8px;

    font-size: 12px;
}


/* CONTAINER */

.container {

    width: min(1100px, 94%);

    margin: auto;

    padding: 30px 0 50px;
}


/* MESSAGE */

.success,
.error {

    padding: 13px 16px;

    margin-bottom: 18px;

    border-radius: 8px;

    font-size: 13px;
}

.success {

    background: #e7f8ef;

    color: #087f5b;

    border-left: 4px solid #087f5b;
}

.error {

    background: #fff0f0;

    color: #c92a2a;

    border-left: 4px solid #c92a2a;
}


/* FORM CARD */

.form-card {

    background: white;

    border-radius: 18px;

    box-shadow:
        0 10px 35px rgba(0,0,0,.07);

    overflow: hidden;
}

.form-header {

    padding: 22px 25px;

    border-bottom:
        1px solid #e9efec;
}

.form-header h3 {

    color: #087f5b;

    font-size: 19px;
}

.form-header p {

    color: #7b8580;

    font-size: 10px;

    margin-top: 3px;
}

.form-body {

    padding: 25px;
}


/* SECTION */

.form-section {

    margin-bottom: 28px;
}

.form-section-title {

    margin-bottom: 15px;

    padding-bottom: 8px;

    border-bottom:
        1px solid #edf1ef;

    color: #087f5b;

    font-size: 14px;

    font-weight: bold;
}


/* GRID */

.form-grid {

    display: grid;

    grid-template-columns:
        repeat(2, 1fr);

    gap: 16px;
}

.form-group {

    display: flex;

    flex-direction: column;
}

.form-group.full {

    grid-column: 1 / -1;
}

label {

    margin-bottom: 6px;

    color: #43514a;

    font-size: 11px;

    font-weight: bold;
}

.required {

    color: #d9480f;
}

input,
select,
textarea {

    width: 100%;

    padding: 11px 13px;

    border:
        1px solid #dce5e1;

    border-radius: 8px;

    outline: none;

    background: white;

    color: #26352f;

    font-family: inherit;

    font-size: 12px;

    transition: .2s;
}

textarea {

    min-height: 85px;

    resize: vertical;
}

input:focus,
select:focus,
textarea:focus {

    border-color: #087f5b;

    box-shadow:
        0 0 0 3px
        rgba(8,127,91,.08);
}


/* PHOTO */

.photo-box {

    display: flex;

    align-items: center;

    gap: 20px;
}

.photo-preview {

    width: 90px;

    height: 110px;

    border-radius: 10px;

    border:
        1px solid #dce9e3;

    background: #f1f6f3;

    display: flex;

    align-items: center;

    justify-content: center;

    overflow: hidden;

    font-size: 35px;
}

.photo-preview img {

    width: 100%;

    height: 100%;

    object-fit: cover;
}

.photo-help {

    color: #89938f;

    font-size: 10px;

    line-height: 1.7;
}


/* BUTTONS */

.form-actions {

    padding-top: 5px;

    display: flex;

    justify-content: flex-end;

    gap: 10px;
}

.cancel-btn,
.save-btn {

    border: none;

    padding: 12px 20px;

    border-radius: 9px;

    cursor: pointer;

    text-decoration: none;

    font-size: 12px;

    font-weight: bold;
}

.cancel-btn {

    color: #59645f;

    background: #edf1ef;
}

.save-btn {

    color: white;

    background:
        linear-gradient(
            135deg,
            #087f5b,
            #099268
        );

    box-shadow:
        0 6px 18px
        rgba(8,127,91,.18);
}

.save-btn:hover {

    transform: translateY(-2px);
}


/* MOBILE */

@media(max-width:700px) {

    .header-inner {

        gap: 10px;
    }

    .header h2 {

        font-size: 16px;
    }

    .form-body {

        padding: 18px;
    }

    .form-grid {

        grid-template-columns: 1fr;
    }

    .form-group.full {

        grid-column: auto;
    }

    .photo-box {

        flex-direction: column;

        align-items: flex-start;
    }

    .form-actions {

        flex-direction: column;
    }

    .cancel-btn,
    .save-btn {

        width: 100%;

        text-align: center;
    }
}

</style>

</head>


<body>


<header class="header">

<div class="header-inner">

<div>

<h2>
    🎓 নতুন শিক্ষার্থী
</h2>

<p>
    Ranigonj High School — Admin Panel
</p>

</div>


<a
    href="students.php"
    class="back-btn"
>
    ← Student List
</a>

</div>

</header>



<div class="container">


<?php if ($success): ?>

<div class="success">

✅ <?= htmlspecialchars($success) ?>

</div>

<?php endif; ?>


<?php if ($error): ?>

<div class="error">

❌ <?= htmlspecialchars($error) ?>

</div>

<?php endif; ?>



<div class="form-card">


<div class="form-header">

<h3>
    ➕ শিক্ষার্থীর তথ্য যোগ করুন
</h3>

<p>
    সকল প্রয়োজনীয় তথ্য সঠিকভাবে পূরণ করুন।
</p>

</div>



<form
    method="POST"
    enctype="multipart/form-data"
    class="form-body"
>


<!-- BASIC -->

<div class="form-section">

<div class="form-section-title">
    👤 Basic Information
</div>


<div class="form-grid">


<div class="form-group">

<label>
    Student ID <span class="required">*</span>
</label>

<input
    type="text"
    name="student_id"
    value="<?= htmlspecialchars(
        $_POST["student_id"] ?? ""
    ) ?>"
    placeholder="যেমন: RHS2026001"
    required
>

</div>



<div class="form-group">

<label>
    শিক্ষার্থীর নাম <span class="required">*</span>
</label>

<input
    type="text"
    name="name"
    value="<?= htmlspecialchars(
        $_POST["name"] ?? ""
    ) ?>"
    placeholder="পূর্ণ নাম"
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
    value="<?= htmlspecialchars(
        $_POST["date_of_birth"] ?? ""
    ) ?>"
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
    value="male"
    <?= (
        ($_POST["gender"] ?? "") === "male"
    )
        ? "selected"
        : ""
    ?>
>
    ছেলে
</option>

<option
    value="female"
    <?= (
        ($_POST["gender"] ?? "") === "female"
    )
        ? "selected"
        : ""
    ?>
>
    মেয়ে
</option>

<option
    value="other"
    <?= (
        ($_POST["gender"] ?? "") === "other"
    )
        ? "selected"
        : ""
    ?>
>
    অন্যান্য
</option>

</select>

</div>


</div>

</div>



<!-- PARENT -->

<div class="form-section">

<div class="form-section-title">
    👨‍👩‍👧 অভিভাবকের তথ্য
</div>


<div class="form-grid">


<div class="form-group">

<label>
    পিতার নাম
</label>

<input
    type="text"
    name="father_name"
    value="<?= htmlspecialchars(
        $_POST["father_name"] ?? ""
    ) ?>"
    placeholder="পিতার নাম"
>

</div>



<div class="form-group">

<label>
    মাতার নাম
</label>

<input
    type="text"
    name="mother_name"
    value="<?= htmlspecialchars(
        $_POST["mother_name"] ?? ""
    ) ?>"
    placeholder="মাতার নাম"
>

</div>



<div class="form-group">

<label>
    শিক্ষার্থীর মোবাইল
</label>

<input
    type="text"
    name="phone"
    value="<?= htmlspecialchars(
        $_POST["phone"] ?? ""
    ) ?>"
    placeholder="01XXXXXXXXX"
>

</div>



<div class="form-group">

<label>
    অভিভাবকের মোবাইল
</label>

<input
    type="text"
    name="guardian_phone"
    value="<?= htmlspecialchars(
        $_POST["guardian_phone"] ?? ""
    ) ?>"
    placeholder="01XXXXXXXXX"
>

</div>



<div class="form-group full">

<label>
    ঠিকানা
</label>

<textarea
    name="address"
    placeholder="বর্তমান ঠিকানা"
><?= htmlspecialchars(
    $_POST["address"] ?? ""
) ?></textarea>

</div>


</div>

</div>



<!-- ACADEMIC -->

<div class="form-section">

<div class="form-section-title">
    🏫 Academic Information
</div>


<div class="form-grid">


<div class="form-group">

<label>
    Class <span class="required">*</span>
</label>

<select name="class_id" required>

<option value="">
    Class নির্বাচন করুন
</option>


<?php foreach ($classes as $class): ?>

<option
    value="<?= (int)$class["id"] ?>"
    <?= (
        (int)($_POST["class_id"] ?? 0)
        === (int)$class["id"]
    )
        ? "selected"
        : ""
    ?>
>

<?= htmlspecialchars(
    $class["name"]
) ?>

</option>

<?php endforeach; ?>


</select>

</div>



<div class="form-group">

<label>
    Section <span class="required">*</span>
</label>

<select name="section_id" required>

<option value="">
    Section নির্বাচন করুন
</option>


<?php foreach ($sections as $section): ?>

<option
    value="<?= (int)$section["id"] ?>"
    <?= (
        (int)($_POST["section_id"] ?? 0)
        === (int)$section["id"]
    )
        ? "selected"
        : ""
    ?>
>

<?= htmlspecialchars(
    $section["name"]
) ?>

</option>

<?php endforeach; ?>


</select>

</div>



<div class="form-group">

<label>
    Roll <span class="required">*</span>
</label>

<input
    type="number"
    name="roll"
    min="1"
    value="<?= htmlspecialchars(
        $_POST["roll"] ?? ""
    ) ?>"
    placeholder="যেমন: 1"
    required
>

</div>



<div class="form-group">

<label>
    Admission Date
</label>

<input
    type="date"
    name="admission_date"
    value="<?= htmlspecialchars(
        $_POST["admission_date"] ??
        date("Y-m-d")
    ) ?>"
>

</div>



<div class="form-group">

<label>
    Admission Type
</label>

<select name="admission_type">

<option
    value="regular"
    <?= (
        ($_POST["admission_type"] ?? "regular")
        === "regular"
    )
        ? "selected"
        : ""
    ?>
>
    Regular
</option>

<option
    value="transfer"
    <?= (
        ($_POST["admission_type"] ?? "")
        === "transfer"
    )
        ? "selected"
        : ""
    ?>
>
    Transfer
</option>

<option
    value="new"
    <?= (
        ($_POST["admission_type"] ?? "")
        === "new"
    )
        ? "selected"
        : ""
    ?>
>
    New Admission
</option>

</select>

</div>



<div class="form-group">

<label>
    Status
</label>

<select name="status">

<option
    value="active"
    <?= (
        ($_POST["status"] ?? "active")
        === "active"
    )
        ? "selected"
        : ""
    ?>
>
    Active
</option>

<option
    value="inactive"
    <?= (
        ($_POST["status"] ?? "")
        === "inactive"
    )
        ? "selected"
        : ""
    ?>
>
    Inactive
</option>

</select>

</div>


</div>

</div>



<!-- PREVIOUS SCHOOL -->

<div class="form-section">

<div class="form-section-title">
    📚 Previous Education
</div>


<div class="form-grid">

<div class="form-group full">

<label>
    Previous School
</label>

<input
    type="text"
    name="previous_school"
    value="<?= htmlspecialchars(
        $_POST["previous_school"] ?? ""
    ) ?>"
    placeholder="আগের বিদ্যালয়ের নাম"
>

</div>

</div>

</div>



<!-- PHOTO -->

<div class="form-section">

<div class="form-section-title">
    📷 Student Photo
</div>


<div class="photo-box">


<div
    class="photo-preview"
    id="photoPreview"
>
    👤
</div>


<div>

<input
    type="file"
    name="photo"
    id="photoInput"
    accept=".jpg,.jpeg,.png,.webp"
>


<div class="photo-help">

JPG / PNG / WEBP<br>

Maximum 2MB

</div>

</div>


</div>

</div>



<!-- BUTTONS -->

<div class="form-actions">

<a
    href="students.php"
    class="cancel-btn"
>
    ✕ Cancel
</a>


<button
    type="submit"
    class="save-btn"
>
    💾 শিক্ষার্থী Save করুন
</button>

</div>


</form>

</div>

</div>



<script>

const photoInput =
    document.getElementById("photoInput");

const photoPreview =
    document.getElementById("photoPreview");


photoInput.addEventListener(
    "change",
    function()
    {

        const file =
            this.files[0];

        if (!file) {

            photoPreview.innerHTML = "👤";

            return;
        }


        const reader =
            new FileReader();


        reader.onload =
            function(e)
            {

                photoPreview.innerHTML =
                    "<img src='" +
                    e.target.result +
                    "'>";

            };


        reader.readAsDataURL(file);

    }
);

</script>


</body>

</html>