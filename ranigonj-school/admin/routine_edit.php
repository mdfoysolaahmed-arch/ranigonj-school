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
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* =========================
   Get Routine ID
========================= */
$id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;

if ($id <= 0) {
    header("Location: routines.php");
    exit;
}

/* =========================
   Get Existing Routine
========================= */
$stmt = $pdo->prepare("SELECT * FROM routines WHERE id = ?");
$stmt->execute([$id]);
$routine = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$routine) {
    header("Location: routines.php");
    exit;
}

/* =========================
   Dropdown Data
========================= */

/* Academic Years */
$years = $pdo->query("
    SELECT id, year, name, status
    FROM academic_years
    WHERE status = 'active' OR id = " . (int)$routine["academic_year_id"] . "
    ORDER BY year DESC
")->fetchAll(PDO::FETCH_ASSOC);

/* Classes */
$classes = $pdo->query("
    SELECT id, name, sort_order, status
    FROM classes
    WHERE status = 'active' OR id = " . (int)$routine["class_id"] . "
    ORDER BY sort_order ASC, id ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* Sections */
$sections = $pdo->query("
    SELECT id, name, class_id, status
    FROM sections
    WHERE status = 'active' OR id = " . (int)$routine["section_id"] . "
    ORDER BY class_id ASC, name ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* Subjects */
$subjects = $pdo->query("
    SELECT id, class_id, name, code, status
    FROM subjects
    WHERE status = 'active' OR id = " . (int)$routine["subject_id"] . "
    ORDER BY class_id ASC, name ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* Teacher Assignments */
$assignments = $pdo->query("
    SELECT
        ta.teacher_id,
        ta.class_id,
        ta.subject_id,
        ta.academic_year_id,
        ta.section_id,
        ta.status AS assignment_status,
        t.name AS teacher_name,
        t.teacher_id AS teacher_code,
        t.status AS teacher_status
    FROM teacher_assignments ta
    INNER JOIN teachers t ON t.id = ta.teacher_id
    WHERE ta.status = 'active'
       OR (
            ta.teacher_id = " . (int)$routine["teacher_id"] . "
            AND ta.class_id = " . (int)$routine["class_id"] . "
            AND ta.subject_id = " . (int)$routine["subject_id"] . "
            AND ta.academic_year_id = " . (int)$routine["academic_year_id"] . "
       )
    ORDER BY t.name ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   Default Values
========================= */
$academic_year_id = $routine["academic_year_id"];
$class_id         = $routine["class_id"];
$section_id       = $routine["section_id"];
$day_of_week      = $routine["day_of_week"];
$period_number    = $routine["period_number"];
$start_time       = $routine["start_time"];
$end_time         = $routine["end_time"];
$subject_id       = $routine["subject_id"];
$teacher_id       = $routine["teacher_id"];
$room             = $routine["room"];
$status           = $routine["status"];

$errors = [];

/* =========================
   POST
========================= */
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $academic_year_id = (int)($_POST["academic_year_id"] ?? 0);
    $class_id         = (int)($_POST["class_id"] ?? 0);
    $section_id       = ($_POST["section_id"] ?? "") !== ""
        ? (int)$_POST["section_id"]
        : null;

    $day_of_week   = trim($_POST["day_of_week"] ?? "");
    $period_number = (int)($_POST["period_number"] ?? 0);
    $start_time    = trim($_POST["start_time"] ?? "");
    $end_time      = trim($_POST["end_time"] ?? "");

    $subject_id = (int)($_POST["subject_id"] ?? 0);

    $teacher_id = ($_POST["teacher_id"] ?? "") !== ""
        ? (int)$_POST["teacher_id"]
        : null;

    $room = trim($_POST["room"] ?? "");

    $status = $_POST["status"] ?? "active";

    /* =========================
       Basic Validation
    ========================= */

    if ($academic_year_id <= 0) {
        $errors[] = "Academic Year নির্বাচন করুন।";
    }

    if ($class_id <= 0) {
        $errors[] = "Class নির্বাচন করুন।";
    }

    if ($day_of_week === "") {
        $errors[] = "Day নির্বাচন করুন।";
    }

    if ($period_number <= 0) {
        $errors[] = "Period Number সঠিক দিন।";
    }

    if ($start_time === "") {
        $errors[] = "Start Time দিন।";
    }

    if ($end_time === "") {
        $errors[] = "End Time দিন।";
    }

    if ($subject_id <= 0) {
        $errors[] = "Subject নির্বাচন করুন।";
    }

    if (!in_array($status, ["active", "inactive"], true)) {
        $errors[] = "Status সঠিক নয়।";
    }

    $valid_days = [
        "saturday",
        "sunday",
        "monday",
        "tuesday",
        "wednesday",
        "thursday",
        "friday"
    ];

    if (!in_array($day_of_week, $valid_days, true)) {
        $errors[] = "Day সঠিক নয়।";
    }

    /* =========================
       Time Validation
    ========================= */
    if ($start_time !== "" && $end_time !== "") {
        if ($start_time >= $end_time) {
            $errors[] = "End Time অবশ্যই Start Time-এর পরে হতে হবে।";
        }
    }

    /* =========================
       Academic Year Check
    ========================= */
    if ($academic_year_id > 0) {

        $stmt = $pdo->prepare("
            SELECT id
            FROM academic_years
            WHERE id = ?
        ");

        $stmt->execute([$academic_year_id]);

        if (!$stmt->fetch()) {
            $errors[] = "নির্বাচিত Academic Year পাওয়া যায়নি।";
        }
    }

    /* =========================
       Class Check
    ========================= */
    if ($class_id > 0) {

        $stmt = $pdo->prepare("
            SELECT id
            FROM classes
            WHERE id = ?
        ");

        $stmt->execute([$class_id]);

        if (!$stmt->fetch()) {
            $errors[] = "নির্বাচিত Class পাওয়া যায়নি।";
        }
    }

    /* =========================
       Section Check
       Section must belong to Class
    ========================= */
    if ($section_id !== null && $class_id > 0) {

        $stmt = $pdo->prepare("
            SELECT id
            FROM sections
            WHERE id = ?
              AND class_id = ?
        ");

        $stmt->execute([
            $section_id,
            $class_id
        ]);

        if (!$stmt->fetch()) {
            $errors[] = "নির্বাচিত Section এই Class-এর নয়।";
        }
    }

    /* =========================
       Subject Check
       Subject must belong to Class
    ========================= */
    if ($subject_id > 0 && $class_id > 0) {

        $stmt = $pdo->prepare("
            SELECT id
            FROM subjects
            WHERE id = ?
              AND class_id = ?
        ");

        $stmt->execute([
            $subject_id,
            $class_id
        ]);

        if (!$stmt->fetch()) {
            $errors[] = "নির্বাচিত Subject এই Class-এর নয়।";
        }
    }

    /* =========================
       Teacher Assignment Check
    ========================= */
    if ($teacher_id !== null) {

        $sql = "
            SELECT id
            FROM teacher_assignments
            WHERE teacher_id = ?
              AND class_id = ?
              AND subject_id = ?
              AND academic_year_id = ?
              AND status = 'active'
        ";

        $params = [
            $teacher_id,
            $class_id,
            $subject_id,
            $academic_year_id
        ];

        if ($section_id === null) {
            $sql .= " AND section_id IS NULL";
        } else {
            $sql .= " AND section_id = ?";
            $params[] = $section_id;
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        if (!$stmt->fetch()) {
            $errors[] = "এই Class/Section/Subject-এর জন্য নির্বাচিত Teacher-এর active assignment নেই।";
        }
    }

    /* =========================
       Duplicate Routine Check
       Same Year + Class + Section + Day + Period
    ========================= */
    if (
        empty($errors) &&
        $academic_year_id > 0 &&
        $class_id > 0 &&
        $period_number > 0
    ) {

        $sql = "
            SELECT id
            FROM routines
            WHERE academic_year_id = ?
              AND class_id = ?
              AND day_of_week = ?
              AND period_number = ?
              AND id != ?
              AND status = 'active'
        ";

        $params = [
            $academic_year_id,
            $class_id,
            $day_of_week,
            $period_number,
            $id
        ];

        if ($section_id === null) {
            $sql .= " AND section_id IS NULL";
        } else {
            $sql .= " AND section_id = ?";
            $params[] = $section_id;
        }

        $sql .= " LIMIT 1";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        if ($stmt->fetch()) {
            $errors[] = "এই Class/Section-এর জন্য এই Day ও Period-এ ইতিমধ্যে একটি Routine আছে।";
        }
    }

    /* =========================
       Update
    ========================= */
    if (empty($errors)) {

        try {

            $stmt = $pdo->prepare("
                UPDATE routines
                SET
                    academic_year_id = ?,
                    class_id = ?,
                    section_id = ?,
                    day_of_week = ?,
                    period_number = ?,
                    start_time = ?,
                    end_time = ?,
                    subject_id = ?,
                    teacher_id = ?,
                    room = ?,
                    status = ?,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = ?
            ");

            $stmt->execute([
                $academic_year_id,
                $class_id,
                $section_id,
                $day_of_week,
                $period_number,
                $start_time,
                $end_time,
                $subject_id,
                $teacher_id,
                $room !== "" ? $room : null,
                $status,
                $id
            ]);

            header("Location: routines.php?success=updated");
            exit;

        } catch (PDOException $e) {
            $errors[] = "Routine update করতে সমস্যা হয়েছে।";
        }
    }
}

/* =========================
   JSON Data For JavaScript
========================= */
$sections_json = [];

foreach ($sections as $section) {
    $sections_json[] = [
        "id" => (int)$section["id"],
        "name" => $section["name"],
        "class_id" => (int)$section["class_id"]
    ];
}

$subjects_json = [];

foreach ($subjects as $subject) {
    $subjects_json[] = [
        "id" => (int)$subject["id"],
        "name" => $subject["name"],
        "code" => $subject["code"],
        "class_id" => (int)$subject["class_id"]
    ];
}

$teachers_json = [];

foreach ($assignments as $assignment) {
    $teachers_json[] = [
        "teacher_id" => (int)$assignment["teacher_id"],
        "teacher_name" => $assignment["teacher_name"],
        "teacher_code" => $assignment["teacher_code"],
        "class_id" => (int)$assignment["class_id"],
        "subject_id" => (int)$assignment["subject_id"],
        "academic_year_id" => (int)$assignment["academic_year_id"],
        "section_id" => $assignment["section_id"] !== null
            ? (int)$assignment["section_id"]
            : null
    ];
}

?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Routine - Admin</title>

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 0;
            background: #f4f7fb;
            font-family: Arial, Helvetica, sans-serif;
            color: #222;
        }

        .container {
            max-width: 1000px;
            margin: 30px auto;
            padding: 0 15px;
        }

        .card {
            background: #ffffff;
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.08);
        }

        h2 {
            margin-top: 0;
            margin-bottom: 8px;
        }

        .subtitle {
            color: #666;
            margin-bottom: 25px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 18px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        .full {
            grid-column: 1 / -1;
        }

        label {
            font-weight: 600;
            margin-bottom: 7px;
        }

        input,
        select {
            width: 100%;
            padding: 11px 12px;
            border: 1px solid #d7dce3;
            border-radius: 7px;
            font-size: 15px;
            background: #fff;
        }

        input:focus,
        select:focus {
            outline: none;
            border-color: #2563eb;
        }

        .btn-area {
            margin-top: 25px;
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn {
            border: none;
            padding: 11px 20px;
            border-radius: 7px;
            cursor: pointer;
            text-decoration: none;
            font-size: 15px;
            display: inline-block;
        }

        .btn-primary {
            background: #2563eb;
            color: #fff;
        }

        .btn-primary:hover {
            background: #1d4ed8;
        }

        .btn-secondary {
            background: #e5e7eb;
            color: #222;
        }

        .btn-secondary:hover {
            background: #d1d5db;
        }

        .error-box {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
            border-radius: 8px;
            padding: 13px 15px;
            margin-bottom: 20px;
        }

        .error-box ul {
            margin: 0;
            padding-left: 20px;
        }

        .info-box {
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            color: #1e40af;
            border-radius: 8px;
            padding: 12px 15px;
            margin-bottom: 20px;
        }

        .required {
            color: red;
        }

        @media (max-width: 700px) {

            .container {
                margin: 15px auto;
            }

            .card {
                padding: 18px;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .full {
                grid-column: auto;
            }
        }

    </style>
</head>

<body>

<div class="container">

    <div class="card">

        <h2>✏️ Edit Routine</h2>

        <div class="subtitle">
            Routine তথ্য পরিবর্তন করুন
        </div>

        <?php if (!empty($errors)): ?>

            <div class="error-box">
                <strong>⚠️ কিছু সমস্যা হয়েছে:</strong>

                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>

        <?php endif; ?>

        <div class="info-box">
            ℹ️ Class নির্বাচন করলে Section ও Subject automatically filter হবে।
            Subject নির্বাচন করলে সংশ্লিষ্ট Teacher Assignment দেখাবে।
        </div>

        <form method="POST">

            <div class="form-grid">

                <!-- Academic Year -->
                <div class="form-group">

                    <label>
                        Academic Year <span class="required">*</span>
                    </label>

                    <select name="academic_year_id" id="academic_year_id" required>

                        <option value="">-- Select Academic Year --</option>

                        <?php foreach ($years as $year): ?>

                            <option
                                value="<?= (int)$year["id"] ?>"
                                <?= ((int)$academic_year_id === (int)$year["id"]) ? "selected" : "" ?>
                            >
                                <?= e($year["year"]) ?>
                                <?php if (!empty($year["name"])): ?>
                                    - <?= e($year["name"]) ?>
                                <?php endif; ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <!-- Class -->
                <div class="form-group">

                    <label>
                        Class <span class="required">*</span>
                    </label>

                    <select name="class_id" id="class_id" required>

                        <option value="">-- Select Class --</option>

                        <?php foreach ($classes as $class): ?>

                            <option
                                value="<?= (int)$class["id"] ?>"
                                <?= ((int)$class_id === (int)$class["id"]) ? "selected" : "" ?>
                            >
                                <?= e($class["name"]) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <!-- Section -->
                <div class="form-group">

                    <label>
                        Section
                    </label>

                    <select name="section_id" id="section_id">

                        <option value="">-- All / No Section --</option>

                    </select>

                </div>

                <!-- Day -->
                <div class="form-group">

                    <label>
                        Day <span class="required">*</span>
                    </label>

                    <select name="day_of_week" required>

                        <option value="">-- Select Day --</option>

                        <option value="saturday" <?= $day_of_week === "saturday" ? "selected" : "" ?>>
                            Saturday
                        </option>

                        <option value="sunday" <?= $day_of_week === "sunday" ? "selected" : "" ?>>
                            Sunday
                        </option>

                        <option value="monday" <?= $day_of_week === "monday" ? "selected" : "" ?>>
                            Monday
                        </option>

                        <option value="tuesday" <?= $day_of_week === "tuesday" ? "selected" : "" ?>>
                            Tuesday
                        </option>

                        <option value="wednesday" <?= $day_of_week === "wednesday" ? "selected" : "" ?>>
                            Wednesday
                        </option>

                        <option value="thursday" <?= $day_of_week === "thursday" ? "selected" : "" ?>>
                            Thursday
                        </option>

                        <option value="friday" <?= $day_of_week === "friday" ? "selected" : "" ?>>
                            Friday
                        </option>

                    </select>

                </div>

                <!-- Period -->
                <div class="form-group">

                    <label>
                        Period Number <span class="required">*</span>
                    </label>

                    <input
                        type="number"
                        name="period_number"
                        min="1"
                        value="<?= e($period_number) ?>"
                        required
                    >

                </div>

                <!-- Start Time -->
                <div class="form-group">

                    <label>
                        Start Time <span class="required">*</span>
                    </label>

                    <input
                        type="time"
                        name="start_time"
                        value="<?= e(substr($start_time, 0, 5)) ?>"
                        required
                    >

                </div>

                <!-- End Time -->
                <div class="form-group">

                    <label>
                        End Time <span class="required">*</span>
                    </label>

                    <input
                        type="time"
                        name="end_time"
                        value="<?= e(substr($end_time, 0, 5)) ?>"
                        required
                    >

                </div>

                <!-- Subject -->
                <div class="form-group">

                    <label>
                        Subject <span class="required">*</span>
                    </label>

                    <select name="subject_id" id="subject_id" required>

                        <option value="">-- Select Subject --</option>

                    </select>

                </div>

                <!-- Teacher -->
                <div class="form-group">

                    <label>
                        Teacher
                    </label>

                    <select name="teacher_id" id="teacher_id">

                        <option value="">-- No Teacher --</option>

                    </select>

                </div>

                <!-- Room -->
                <div class="form-group">

                    <label>
                        Room
                    </label>

                    <input
                        type="text"
                        name="room"
                        value="<?= e($room) ?>"
                        placeholder="যেমন: Room 101"
                    >

                </div>

                <!-- Status -->
                <div class="form-group">

                    <label>
                        Status
                    </label>

                    <select name="status">

                        <option
                            value="active"
                            <?= $status === "active" ? "selected" : "" ?>
                        >
                            Active
                        </option>

                        <option
                            value="inactive"
                            <?= $status === "inactive" ? "selected" : "" ?>
                        >
                            Inactive
                        </option>

                    </select>

                </div>

            </div>

            <div class="btn-area">

                <button
                    type="submit"
                    class="btn btn-primary"
                >
                    💾 Update Routine
                </button>

                <a
                    href="routines.php"
                    class="btn btn-secondary"
                >
                    ← Back
                </a>

            </div>

        </form>

    </div>

</div>


<script>

/* =========================
   PHP Data
========================= */

const sections = <?= json_encode($sections_json, JSON_UNESCAPED_UNICODE) ?>;

const subjects = <?= json_encode($subjects_json, JSON_UNESCAPED_UNICODE) ?>;

const teachers = <?= json_encode($teachers_json, JSON_UNESCAPED_UNICODE) ?>;


/* =========================
   Elements
========================= */

const academicYearSelect = document.getElementById("academic_year_id");

const classSelect = document.getElementById("class_id");

const sectionSelect = document.getElementById("section_id");

const subjectSelect = document.getElementById("subject_id");

const teacherSelect = document.getElementById("teacher_id");


/* =========================
   Current Values
========================= */

let currentSectionId = <?= $section_id !== null ? (int)$section_id : "null" ?>;

let currentSubjectId = <?= (int)$subject_id ?>;

let currentTeacherId = <?= $teacher_id !== null ? (int)$teacher_id : "null" ?>;


/* =========================
   Load Sections
========================= */

function loadSections() {

    const classId = parseInt(classSelect.value);

    sectionSelect.innerHTML =
        '<option value="">-- All / No Section --</option>';

    sections.forEach(function(section) {

        if (parseInt(section.class_id) === classId) {

            const option = document.createElement("option");

            option.value = section.id;

            option.textContent = section.name;

            if (
                currentSectionId !== null &&
                parseInt(currentSectionId) === parseInt(section.id)
            ) {
                option.selected = true;
            }

            sectionSelect.appendChild(option);
        }

    });

}


/* =========================
   Load Subjects
========================= */

function loadSubjects() {

    const classId = parseInt(classSelect.value);

    subjectSelect.innerHTML =
        '<option value="">-- Select Subject --</option>';

    subjects.forEach(function(subject) {

        if (parseInt(subject.class_id) === classId) {

            const option = document.createElement("option");

            option.value = subject.id;

            option.textContent =
                subject.name +
                (subject.code ? " (" + subject.code + ")" : "");

            if (
                parseInt(currentSubjectId) ===
                parseInt(subject.id)
            ) {
                option.selected = true;
            }

            subjectSelect.appendChild(option);
        }

    });

}


/* =========================
   Load Teachers
========================= */

function loadTeachers() {

    const classId = parseInt(classSelect.value);

    const yearId = parseInt(academicYearSelect.value);

    const subjectId = parseInt(subjectSelect.value);

    const sectionValue = sectionSelect.value;

    const sectionId =
        sectionValue === ""
            ? null
            : parseInt(sectionValue);

    teacherSelect.innerHTML =
        '<option value="">-- No Teacher --</option>';

    teachers.forEach(function(teacher) {

        if (
            parseInt(teacher.class_id) !== classId ||
            parseInt(teacher.academic_year_id) !== yearId ||
            parseInt(teacher.subject_id) !== subjectId
        ) {
            return;
        }

        /*
         * Assignment without section
         * can be used for class-wide routine.
         */
        if (
            sectionId === null &&
            teacher.section_id !== null
        ) {
            return;
        }

        /*
         * Section-specific assignment
         */
        if (
            sectionId !== null &&
            teacher.section_id !== null &&
            parseInt(teacher.section_id) !== sectionId
        ) {
            return;
        }

        const option = document.createElement("option");

        option.value = teacher.teacher_id;

        option.textContent =
            teacher.teacher_name +
            " (" +
            teacher.teacher_code +
            ")";

        if (
            currentTeacherId !== null &&
            parseInt(currentTeacherId) ===
            parseInt(teacher.teacher_id)
        ) {
            option.selected = true;
        }

        teacherSelect.appendChild(option);

    });

}


/* =========================
   Class Change
========================= */

classSelect.addEventListener("change", function() {

    currentSectionId = null;

    currentSubjectId = null;

    currentTeacherId = null;

    loadSections();

    loadSubjects();

    loadTeachers();

});


/* =========================
   Academic Year Change
========================= */

academicYearSelect.addEventListener("change", function() {

    currentTeacherId = null;

    loadTeachers();

});


/* =========================
   Section Change
========================= */

sectionSelect.addEventListener("change", function() {

    currentTeacherId = null;

    loadTeachers();

});


/* =========================
   Subject Change
========================= */

subjectSelect.addEventListener("change", function() {

    currentTeacherId = null;

    loadTeachers();

});


/* =========================
   Initial Load
========================= */

document.addEventListener("DOMContentLoaded", function() {

    loadSections();

    loadSubjects();

    loadTeachers();

});

</script>

</body>
</html>