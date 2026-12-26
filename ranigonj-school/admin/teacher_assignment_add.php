<?php
session_start();

require_once "../config/database.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$error = "";


/*
|--------------------------------------------------------------------------
| FORM SUBMIT
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $teacher_id = (int)($_POST["teacher_id"] ?? 0);
    $class_id = (int)($_POST["class_id"] ?? 0);
    $subject_id = (int)($_POST["subject_id"] ?? 0);
    $academic_year_id = (int)($_POST["academic_year_id"] ?? 0);

    $section_id = !empty($_POST["section_id"])
        ? (int)$_POST["section_id"]
        : null;

    $status = ($_POST["status"] ?? "active") === "inactive"
        ? "inactive"
        : "active";


    /*
    |--------------------------------------------------------------------------
    | BASIC VALIDATION
    |--------------------------------------------------------------------------
    */

    if (
        $teacher_id <= 0 ||
        $class_id <= 0 ||
        $subject_id <= 0 ||
        $academic_year_id <= 0
    ) {

        $error = "সব প্রয়োজনীয় তথ্য নির্বাচন করুন।";

    } else {


        /*
        |--------------------------------------------------------------------------
        | CHECK TEACHER
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT id
            FROM teachers
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$teacher_id]);

        if (!$stmt->fetch()) {

            $error = "নির্বাচিত শিক্ষক পাওয়া যায়নি।";

        }


        /*
        |--------------------------------------------------------------------------
        | CHECK CLASS
        |--------------------------------------------------------------------------
        */

        if ($error === "") {

            $stmt = $pdo->prepare("
                SELECT id
                FROM classes
                WHERE id = ?
                  AND status = 'active'
                LIMIT 1
            ");

            $stmt->execute([$class_id]);

            if (!$stmt->fetch()) {

                $error = "নির্বাচিত Class সঠিক নয়।";

            }
        }


        /*
        |--------------------------------------------------------------------------
        | CHECK SUBJECT BELONGS TO CLASS
        |--------------------------------------------------------------------------
        */

        if ($error === "") {

            $stmt = $pdo->prepare("
                SELECT id
                FROM subjects
                WHERE id = ?
                  AND class_id = ?
                  AND status = 'active'
                LIMIT 1
            ");

            $stmt->execute([
                $subject_id,
                $class_id
            ]);

            if (!$stmt->fetch()) {

                $error = "এই Subject নির্বাচিত Class-এর জন্য নয়।";

            }
        }


        /*
        |--------------------------------------------------------------------------
        | CHECK SECTION
        |--------------------------------------------------------------------------
        */

        if (
            $error === "" &&
            $section_id !== null
        ) {

            $stmt = $pdo->prepare("
                SELECT id
                FROM sections
                WHERE id = ?
                  AND class_id = ?
                  AND status = 'active'
                LIMIT 1
            ");

            $stmt->execute([
                $section_id,
                $class_id
            ]);

            if (!$stmt->fetch()) {

                $error = "নির্বাচিত Section সঠিক নয়।";

            }
        }


        /*
        |--------------------------------------------------------------------------
        | CHECK ACADEMIC YEAR
        |--------------------------------------------------------------------------
        */

        if ($error === "") {

            $stmt = $pdo->prepare("
                SELECT id
                FROM academic_years
                WHERE id = ?
                  AND status = 'active'
                LIMIT 1
            ");

            $stmt->execute([
                $academic_year_id
            ]);

            if (!$stmt->fetch()) {

                $error = "নির্বাচিত Academic Year সঠিক নয়।";

            }
        }


        /*
        |--------------------------------------------------------------------------
        | DUPLICATE CHECK
        |--------------------------------------------------------------------------
        */

        if ($error === "") {

            if ($section_id === null) {

                $stmt = $pdo->prepare("
                    SELECT id
                    FROM teacher_assignments
                    WHERE teacher_id = ?
                      AND class_id = ?
                      AND subject_id = ?
                      AND academic_year_id = ?
                      AND section_id IS NULL
                    LIMIT 1
                ");

                $stmt->execute([
                    $teacher_id,
                    $class_id,
                    $subject_id,
                    $academic_year_id
                ]);

            } else {

                $stmt = $pdo->prepare("
                    SELECT id
                    FROM teacher_assignments
                    WHERE teacher_id = ?
                      AND class_id = ?
                      AND subject_id = ?
                      AND academic_year_id = ?
                      AND section_id = ?
                    LIMIT 1
                ");

                $stmt->execute([
                    $teacher_id,
                    $class_id,
                    $subject_id,
                    $academic_year_id,
                    $section_id
                ]);
            }


            if ($stmt->fetch()) {

                $error = "এই Teacher Assignment আগে থেকেই রয়েছে।";
            }
        }


        /*
        |--------------------------------------------------------------------------
        | INSERT
        |--------------------------------------------------------------------------
        */

        if ($error === "") {

            $stmt = $pdo->prepare("
                INSERT INTO teacher_assignments
                (
                    teacher_id,
                    class_id,
                    subject_id,
                    academic_year_id,
                    section_id,
                    status
                )
                VALUES
                (?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $teacher_id,
                $class_id,
                $subject_id,
                $academic_year_id,
                $section_id,
                $status
            ]);


            header(
                "Location: teacher_assignments.php?success=added"
            );

            exit;
        }
    }
}


/*
|--------------------------------------------------------------------------
| GET TEACHERS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT id, teacher_id, name
    FROM teachers
    WHERE status = 'active'
    ORDER BY name ASC
");

$teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| GET CLASSES
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT id, name
    FROM classes
    WHERE status = 'active'
    ORDER BY sort_order ASC, id ASC
");

$classes = $stmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| GET SUBJECTS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT id, class_id, name, code
    FROM subjects
    WHERE status = 'active'
    ORDER BY class_id ASC, name ASC
");

$subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| GET SECTIONS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT id, class_id, name
    FROM sections
    WHERE status = 'active'
    ORDER BY class_id ASC, name ASC
");

$sections = $stmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| GET ACADEMIC YEARS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT id, year, name
    FROM academic_years
    WHERE status = 'active'
    ORDER BY year DESC
");

$academicYears = $stmt->fetchAll(PDO::FETCH_ASSOC);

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
    Add Teacher Assignment | Ranigonj High School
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

    background: #f3f7f6;

    color: #1f2937;
}


/* HEADER */

.header {

    background:
        linear-gradient(
            135deg,
            #064e3b,
            #0f766e
        );

    color: white;

    padding: 22px 20px;

    box-shadow:
        0 4px 18px rgba(0,0,0,.12);
}

.header-inner {

    max-width: 950px;

    margin: auto;

    display: flex;

    justify-content: space-between;

    align-items: center;

    gap: 15px;
}

.brand {

    display: flex;

    align-items: center;

    gap: 12px;
}

.icon {

    width: 50px;
    height: 50px;

    border-radius: 14px;

    background:
        rgba(255,255,255,.12);

    display: flex;

    align-items: center;

    justify-content: center;

    font-size: 27px;
}

.brand h1 {

    margin: 0;

    font-size: 23px;
}

.brand p {

    margin: 4px 0 0;

    font-size: 13px;

    opacity: .85;
}

.back {

    color: white;

    text-decoration: none;

    background:
        rgba(255,255,255,.12);

    padding: 9px 14px;

    border-radius: 8px;

    font-size: 14px;
}


/* CONTAINER */

.container {

    max-width: 950px;

    margin: 35px auto;

    padding: 0 20px;
}


/* CARD */

.card {

    background: white;

    border-radius: 17px;

    box-shadow:
        0 8px 30px rgba(0,0,0,.07);

    overflow: hidden;
}

.card-header {

    padding: 22px;

    border-bottom:
        1px solid #e5e7eb;
}

.card-header h2 {

    margin: 0;

    color: #064e3b;

    font-size: 25px;
}

.card-header p {

    margin: 7px 0 0;

    color: #64748b;

    font-size: 14px;
}

.form {

    padding: 25px;
}


/* GRID */

.grid {

    display: grid;

    grid-template-columns:
        repeat(2, 1fr);

    gap: 20px;
}

.full {

    grid-column: 1 / -1;
}


/* FIELD */

.field label {

    display: block;

    margin-bottom: 7px;

    font-weight: bold;

    color: #374151;

    font-size: 14px;
}

.required {

    color: #dc2626;
}

.field select {

    width: 100%;

    padding: 12px 13px;

    border:
        1px solid #d1d5db;

    border-radius: 9px;

    background: white;

    font-size: 15px;

    outline: none;
}

.field select:focus {

    border-color: #0f766e;

    box-shadow:
        0 0 0 3px rgba(15,118,110,.10);
}


/* INFO */

.info {

    padding: 13px 15px;

    border-radius: 9px;

    background: #ecfdf5;

    color: #065f46;

    font-size: 13px;

    line-height: 1.6;

    margin-bottom: 20px;
}


/* ERROR */

.error {

    padding: 13px 15px;

    border-radius: 9px;

    background: #fee2e2;

    color: #991b1b;

    border-left: 4px solid #dc2626;

    margin-bottom: 20px;

    font-weight: bold;
}


/* BUTTONS */

.buttons {

    margin-top: 25px;

    display: flex;

    justify-content: flex-end;

    gap: 10px;
}

.btn {

    border: none;

    text-decoration: none;

    padding: 12px 20px;

    border-radius: 9px;

    font-weight: bold;

    cursor: pointer;

    font-size: 14px;
}

.cancel {

    background: #e5e7eb;

    color: #374151;
}

.save {

    background: #0f766e;

    color: white;
}


/* MOBILE */

@media (max-width: 700px) {

    .header-inner {

        align-items: flex-start;
    }

    .brand h1 {

        font-size: 19px;
    }

    .brand p {

        font-size: 11px;
    }

    .grid {

        grid-template-columns: 1fr;
    }

    .full {

        grid-column: auto;
    }

    .container {

        padding: 0 10px;

        margin-top: 20px;
    }

    .form {

        padding: 18px;
    }

    .buttons {

        flex-direction: column;
    }

    .btn {

        text-align: center;

        width: 100%;
    }
}

</style>

</head>


<body>


<!-- HEADER -->

<div class="header">

    <div class="header-inner">

        <div class="brand">

            <div class="icon">
                👨‍🏫
            </div>

            <div>

                <h1>
                    Teacher Assignment
                </h1>

                <p>
                    Ranigonj High School Admin Panel
                </p>

            </div>

        </div>


        <a
            href="teacher_assignments.php"
            class="back"
        >
            ← Assignment List
        </a>

    </div>

</div>


<!-- MAIN -->

<div class="container">


    <div class="card">


        <div class="card-header">

            <h2>
                ➕ নতুন Teacher Assignment
            </h2>

            <p>
                শিক্ষককে নির্দিষ্ট Class, Section ও Subject-এর দায়িত্ব দিন।
            </p>

        </div>


        <div class="form">


            <div class="info">

                💡 প্রথমে শিক্ষক ও Class নির্বাচন করুন।
                এরপর সেই Class-এর Subject ও Section নির্বাচন করুন।
                Section ফাঁকা রাখলে শিক্ষকটি ঐ Class-এর সব Section-এর জন্য দায়িত্বপ্রাপ্ত হবে।

            </div>


            <?php if ($error !== ""): ?>

                <div class="error">

                    ❌ <?= htmlspecialchars($error) ?>

                </div>

            <?php endif; ?>


            <form
                method="POST"
                id="assignmentForm"
            >


                <div class="grid">


                    <!-- TEACHER -->

                    <div class="field">

                        <label>

                            শিক্ষক
                            <span class="required">*</span>

                        </label>

                        <select
                            name="teacher_id"
                            required
                        >

                            <option value="">
                                -- শিক্ষক নির্বাচন করুন --
                            </option>


                            <?php foreach (
                                $teachers
                                as $teacher
                            ): ?>

                                <option
                                    value="<?= (int)$teacher["id"] ?>"
                                    <?= (
                                        isset($_POST["teacher_id"]) &&
                                        (int)$_POST["teacher_id"]
                                        === (int)$teacher["id"]
                                    )
                                    ? "selected"
                                    : ""
                                    ?>
                                >

                                    <?= htmlspecialchars(
                                        $teacher["name"]
                                    ) ?>

                                    —
                                    ID:
                                    <?= htmlspecialchars(
                                        $teacher["teacher_id"]
                                    ) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <!-- CLASS -->

                    <div class="field">

                        <label>

                            Class
                            <span class="required">*</span>

                        </label>

                        <select
                            name="class_id"
                            id="class_id"
                            required
                        >

                            <option value="">
                                -- Class নির্বাচন করুন --
                            </option>


                            <?php foreach (
                                $classes
                                as $class
                            ): ?>

                                <option
                                    value="<?= (int)$class["id"] ?>"
                                    <?= (
                                        isset($_POST["class_id"]) &&
                                        (int)$_POST["class_id"]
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


                    <!-- SUBJECT -->

                    <div class="field">

                        <label>

                            Subject
                            <span class="required">*</span>

                        </label>

                        <select
                            name="subject_id"
                            id="subject_id"
                            required
                        >

                            <option value="">
                                -- আগে Class নির্বাচন করুন --
                            </option>


                            <?php foreach (
                                $subjects
                                as $subject
                            ): ?>

                                <option
                                    value="<?= (int)$subject["id"] ?>"
                                    data-class="<?= (int)$subject["class_id"] ?>"
                                    <?= (
                                        isset($_POST["subject_id"]) &&
                                        (int)$_POST["subject_id"]
                                        === (int)$subject["id"]
                                    )
                                    ? "selected"
                                    : ""
                                    ?>
                                >

                                    <?= htmlspecialchars(
                                        $subject["name"]
                                    ) ?>

                                    <?php if (
                                        !empty(
                                            $subject["code"]
                                        )
                                    ): ?>

                                        —
                                        <?= htmlspecialchars(
                                            $subject["code"]
                                        ) ?>

                                    <?php endif; ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <!-- SECTION -->

                    <div class="field">

                        <label>
                            Section
                        </label>

                        <select
                            name="section_id"
                            id="section_id"
                        >

                            <option value="">
                                All Sections
                            </option>


                            <?php foreach (
                                $sections
                                as $section
                            ): ?>

                                <option
                                    value="<?= (int)$section["id"] ?>"
                                    data-class="<?= (int)$section["class_id"] ?>"
                                    <?= (
                                        isset($_POST["section_id"]) &&
                                        (int)$_POST["section_id"]
                                        === (int)$section["id"]
                                    )
                                    ? "selected"
                                    : ""
                                    ?>
                                >

                                    Section
                                    <?= htmlspecialchars(
                                        $section["name"]
                                    ) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <!-- ACADEMIC YEAR -->

                    <div class="field">

                        <label>

                            Academic Year
                            <span class="required">*</span>

                        </label>

                        <select
                            name="academic_year_id"
                            required
                        >

                            <option value="">
                                -- Academic Year নির্বাচন করুন --
                            </option>


                            <?php foreach (
                                $academicYears
                                as $year
                            ): ?>

                                <option
                                    value="<?= (int)$year["id"] ?>"
                                    <?= (
                                        isset($_POST["academic_year_id"]) &&
                                        (int)$_POST["academic_year_id"]
                                        === (int)$year["id"]
                                    )
                                    ? "selected"
                                    : ""
                                    ?>
                                >

                                    <?= htmlspecialchars(
                                        $year["name"]
                                    ) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <!-- STATUS -->

                    <div class="field">

                        <label>
                            Status
                        </label>

                        <select
                            name="status"
                        >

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


                <!-- BUTTONS -->

                <div class="buttons">

                    <a
                        href="teacher_assignments.php"
                        class="btn cancel"
                    >
                        Cancel
                    </a>


                    <button
                        type="submit"
                        class="btn save"
                    >
                        💾 Assignment Save
                    </button>

                </div>


            </form>


        </div>

    </div>


</div>


<script>

/*
|--------------------------------------------------------------------------
| SUBJECT + SECTION FILTER
|--------------------------------------------------------------------------
*/

const classSelect =
    document.getElementById("class_id");

const subjectSelect =
    document.getElementById("subject_id");

const sectionSelect =
    document.getElementById("section_id");


function filterClassData() {

    const classId =
        classSelect.value;


    /*
    |--------------------------------------------------------------------------
    | SUBJECT
    |--------------------------------------------------------------------------
    */

    Array.from(
        subjectSelect.options
    ).forEach(function(option) {

        if (option.value === "") {

            option.hidden = false;

            return;
        }

        const optionClass =
            option.getAttribute("data-class");

        option.hidden =
            optionClass !== classId;

    });


    /*
    |--------------------------------------------------------------------------
    | SECTION
    |--------------------------------------------------------------------------
    */

    Array.from(
        sectionSelect.options
    ).forEach(function(option) {

        if (option.value === "") {

            option.hidden = false;

            return;
        }

        const optionClass =
            option.getAttribute("data-class");

        option.hidden =
            optionClass !== classId;

    });


    /*
    |--------------------------------------------------------------------------
    | RESET INVALID SELECTION
    |--------------------------------------------------------------------------
    */

    if (
        subjectSelect.value !== ""
        &&
        subjectSelect
            .selectedOptions[0]
            .getAttribute("data-class")
        !== classId
    ) {

        subjectSelect.value = "";
    }


    if (
        sectionSelect.value !== ""
        &&
        sectionSelect
            .selectedOptions[0]
            .getAttribute("data-class")
        !== classId
    ) {

        sectionSelect.value = "";
    }

}


classSelect.addEventListener(
    "change",
    filterClassData
);


/*
|--------------------------------------------------------------------------
| INITIAL FILTER
|--------------------------------------------------------------------------
*/

filterClassData();

</script>


</body>

</html>