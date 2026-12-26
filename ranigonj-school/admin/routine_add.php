<?php
session_start();
require_once "../config/database.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$errors = [];

try {
    // Academic Years
    $years = $pdo->query("
        SELECT id, year, name
        FROM academic_years
        WHERE status = 'active'
        ORDER BY year DESC
    ")->fetchAll(PDO::FETCH_ASSOC);

    // Classes
    $classes = $pdo->query("
        SELECT id, name
        FROM classes
        WHERE status = 'active'
        ORDER BY sort_order ASC, id ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    // Sections
    $sections = $pdo->query("
        SELECT id, name, class_id
        FROM sections
        WHERE status = 'active'
        ORDER BY class_id ASC, name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    // Subjects
    $subjects = $pdo->query("
        SELECT id, name, code, class_id
        FROM subjects
        WHERE status = 'active'
        ORDER BY class_id ASC, name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    // Teacher Assignments
    $assignments = $pdo->query("
        SELECT
            ta.id,
            ta.teacher_id,
            ta.class_id,
            ta.subject_id,
            ta.academic_year_id,
            ta.section_id,
            t.name AS teacher_name,
            t.teacher_id AS teacher_code,
            s.name AS subject_name
        FROM teacher_assignments ta
        INNER JOIN teachers t ON t.id = ta.teacher_id
        INNER JOIN subjects s ON s.id = ta.subject_id
        WHERE ta.status = 'active'
          AND t.status = 'active'
        ORDER BY t.name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    die("Database Error: " . e($e->getMessage()));
}


// -----------------------------
// Form Submit
// -----------------------------
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $academic_year_id = (int)($_POST["academic_year_id"] ?? 0);
    $class_id        = (int)($_POST["class_id"] ?? 0);
    $section_id      = ($_POST["section_id"] ?? "") !== ""
        ? (int)$_POST["section_id"]
        : null;

    $day_of_week = trim($_POST["day_of_week"] ?? "");
    $period_number = (int)($_POST["period_number"] ?? 0);
    $start_time = trim($_POST["start_time"] ?? "");
    $end_time = trim($_POST["end_time"] ?? "");
    $subject_id = (int)($_POST["subject_id"] ?? 0);

    $teacher_id = ($_POST["teacher_id"] ?? "") !== ""
        ? (int)$_POST["teacher_id"]
        : null;

    $room = trim($_POST["room"] ?? "");
    $status = $_POST["status"] ?? "active";


    // Validation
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
        $errors[] = "Period Number সঠিকভাবে দিন।";
    }

    if ($start_time === "" || $end_time === "") {
        $errors[] = "Start Time এবং End Time দিন।";
    }

    if ($subject_id <= 0) {
        $errors[] = "Subject নির্বাচন করুন।";
    }

    if (!in_array($status, ["active", "inactive"], true)) {
        $status = "active";
    }


    // Time validation
    if ($start_time !== "" && $end_time !== "" && $start_time >= $end_time) {
        $errors[] = "End Time অবশ্যই Start Time-এর পরে হতে হবে।";
    }


    // Section belongs to selected class
    if ($section_id !== null) {

        $stmt = $pdo->prepare("
            SELECT id
            FROM sections
            WHERE id = ?
              AND class_id = ?
              AND status = 'active'
            LIMIT 1
        ");

        $stmt->execute([$section_id, $class_id]);

        if (!$stmt->fetch()) {
            $errors[] = "নির্বাচিত Section এই Class-এর নয়।";
        }
    }


    // Subject belongs to selected class
    if ($subject_id > 0) {

        $stmt = $pdo->prepare("
            SELECT id
            FROM subjects
            WHERE id = ?
              AND class_id = ?
              AND status = 'active'
            LIMIT 1
        ");

        $stmt->execute([$subject_id, $class_id]);

        if (!$stmt->fetch()) {
            $errors[] = "নির্বাচিত Subject এই Class-এর নয়।";
        }
    }


    // Teacher assignment validation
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

        $sql .= " LIMIT 1";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        if (!$stmt->fetch()) {
            $errors[] = "এই Class/Section/Subject-এর জন্য নির্বাচিত Teacher Assignment পাওয়া যায়নি।";
        }
    }


    // Duplicate routine check
    if (empty($errors)) {

        $sql = "
            SELECT id
            FROM routines
            WHERE academic_year_id = ?
              AND class_id = ?
              AND day_of_week = ?
              AND period_number = ?
              AND status = 'active'
        ";

        $params = [
            $academic_year_id,
            $class_id,
            $day_of_week,
            $period_number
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
            $errors[] = "এই Day + Period-এর জন্য ইতোমধ্যে একটি Routine আছে।";
        }
    }


    // Insert
    if (empty($errors)) {

        try {

            $stmt = $pdo->prepare("
                INSERT INTO routines
                (
                    academic_year_id,
                    class_id,
                    section_id,
                    day_of_week,
                    period_number,
                    start_time,
                    end_time,
                    subject_id,
                    teacher_id,
                    room,
                    status
                )
                VALUES
                (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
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
                $status
            ]);

            header("Location: routines.php?success=added");
            exit;

        } catch (PDOException $e) {
            $errors[] = "Routine save করা যায়নি: " . $e->getMessage();
        }
    }
}


// JSON data for JavaScript
$sections_json = json_encode(
    $sections,
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
);

$subjects_json = json_encode(
    $subjects,
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
);

$assignments_json = json_encode(
    $assignments,
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
);

?>

<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Add Routine - Ranigonj High School</title>

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 25px;
            background: #f4f7fb;
            font-family: Arial, sans-serif;
            color: #1f2937;
        }

        .container {
            max-width: 900px;
            margin: auto;
        }

        .top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 20px;
        }

        .top h1 {
            margin: 0;
            font-size: 28px;
        }

        .back {
            text-decoration: none;
            background: #374151;
            color: white;
            padding: 10px 16px;
            border-radius: 8px;
        }

        .card {
            background: white;
            padding: 25px;
            border-radius: 14px;
            box-shadow: 0 4px 18px rgba(0,0,0,.08);
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 18px;
        }

        .full {
            grid-column: 1 / -1;
        }

        label {
            display: block;
            font-weight: bold;
            margin-bottom: 7px;
        }

        input,
        select {
            width: 100%;
            padding: 12px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            font-size: 15px;
            background: white;
        }

        input:focus,
        select:focus {
            outline: none;
            border-color: #2563eb;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
            padding: 13px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .error ul {
            margin: 0;
            padding-left: 20px;
        }

        .hint {
            margin-top: 6px;
            color: #6b7280;
            font-size: 13px;
        }

        .actions {
            margin-top: 25px;
            display: flex;
            gap: 10px;
        }

        .btn {
            border: 0;
            cursor: pointer;
            padding: 12px 22px;
            border-radius: 8px;
            font-size: 15px;
            font-weight: bold;
        }

        .save {
            background: #16a34a;
            color: white;
        }

        .cancel {
            background: #e5e7eb;
            color: #111827;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
        }

        @media (max-width: 700px) {

            body {
                padding: 15px;
            }

            .grid {
                grid-template-columns: 1fr;
            }

            .full {
                grid-column: auto;
            }

            .top {
                align-items: flex-start;
                flex-direction: column;
            }

            .top h1 {
                font-size: 23px;
            }

            .actions {
                flex-direction: column;
            }

            .btn,
            .cancel {
                width: 100%;
                justify-content: center;
            }
        }

    </style>
</head>

<body>

<div class="container">

    <div class="top">
        <h1>➕ Add Class Routine</h1>

        <a href="routines.php" class="back">
            ← Routine List
        </a>
    </div>


    <div class="card">

        <?php if (!empty($errors)): ?>

            <div class="error">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>

        <?php endif; ?>


        <form method="POST">

            <div class="grid">

                <!-- Academic Year -->
                <div>
                    <label>Academic Year *</label>

                    <select name="academic_year_id" id="academic_year_id" required>

                        <option value="">-- Select Academic Year --</option>

                        <?php foreach ($years as $year): ?>

                            <option
                                value="<?= e($year["id"]) ?>"
                                <?= ((int)($_POST["academic_year_id"] ?? 0) === (int)$year["id"]) ? "selected" : "" ?>
                            >
                                <?= e($year["name"]) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>
                </div>


                <!-- Class -->
                <div>
                    <label>Class *</label>

                    <select name="class_id" id="class_id" required>

                        <option value="">-- Select Class --</option>

                        <?php foreach ($classes as $class): ?>

                            <option
                                value="<?= e($class["id"]) ?>"
                                <?= ((int)($_POST["class_id"] ?? 0) === (int)$class["id"]) ? "selected" : "" ?>
                            >
                                <?= e($class["name"]) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>
                </div>


                <!-- Section -->
                <div>
                    <label>Section</label>

                    <select name="section_id" id="section_id">

                        <option value="">-- All / No Section --</option>

                    </select>

                    <div class="hint">
                        Class নির্বাচন করলে Section এখানে দেখাবে।
                    </div>
                </div>


                <!-- Day -->
                <div>
                    <label>Day *</label>

                    <select name="day_of_week" required>

                        <option value="">-- Select Day --</option>

                        <?php
                        $days = [
                            "saturday" => "Saturday",
                            "sunday" => "Sunday",
                            "monday" => "Monday",
                            "tuesday" => "Tuesday",
                            "wednesday" => "Wednesday",
                            "thursday" => "Thursday",
                            "friday" => "Friday"
                        ];
                        ?>

                        <?php foreach ($days as $value => $label): ?>

                            <option
                                value="<?= $value ?>"
                                <?= (($_POST["day_of_week"] ?? "") === $value) ? "selected" : "" ?>
                            >
                                <?= $label ?>
                            </option>

                        <?php endforeach; ?>

                    </select>
                </div>


                <!-- Period -->
                <div>
                    <label>Period Number *</label>

                    <input
                        type="number"
                        name="period_number"
                        min="1"
                        max="20"
                        placeholder="Example: 1"
                        value="<?= e($_POST["period_number"] ?? "") ?>"
                        required
                    >

                    <div class="hint">
                        যেমন: 1, 2, 3, 4...
                    </div>
                </div>


                <!-- Start Time -->
                <div>
                    <label>Start Time *</label>

                    <input
                        type="time"
                        name="start_time"
                        value="<?= e($_POST["start_time"] ?? "") ?>"
                        required
                    >
                </div>


                <!-- End Time -->
                <div>
                    <label>End Time *</label>

                    <input
                        type="time"
                        name="end_time"
                        value="<?= e($_POST["end_time"] ?? "") ?>"
                        required
                    >
                </div>


                <!-- Subject -->
                <div>
                    <label>Subject *</label>

                    <select name="subject_id" id="subject_id" required>

                        <option value="">-- আগে Class নির্বাচন করুন --</option>

                    </select>

                    <div class="hint">
                        Class অনুযায়ী Subject দেখাবে।
                    </div>
                </div>


                <!-- Teacher -->
                <div>
                    <label>Teacher</label>

                    <select name="teacher_id" id="teacher_id">

                        <option value="">
                            -- Subject নির্বাচন করার পর Teacher --
                        </option>

                    </select>

                    <div class="hint">
                        Teacher Assignment অনুযায়ী Teacher দেখাবে।
                    </div>
                </div>


                <!-- Room -->
                <div>
                    <label>Room</label>

                    <input
                        type="text"
                        name="room"
                        maxlength="100"
                        placeholder="Example: Room 101"
                        value="<?= e($_POST["room"] ?? "") ?>"
                    >
                </div>


                <!-- Status -->
                <div>
                    <label>Status</label>

                    <select name="status">

                        <option
                            value="active"
                            <?= (($_POST["status"] ?? "active") === "active") ? "selected" : "" ?>
                        >
                            Active
                        </option>

                        <option
                            value="inactive"
                            <?= (($_POST["status"] ?? "") === "inactive") ? "selected" : "" ?>
                        >
                            Inactive
                        </option>

                    </select>
                </div>

            </div>


            <div class="actions">

                <button type="submit" class="btn save">
                    💾 Save Routine
                </button>

                <a href="routines.php" class="btn cancel">
                    Cancel
                </a>

            </div>

        </form>

    </div>

</div>


<script>

const sections = <?= $sections_json ?: "[]" ?>;
const subjects = <?= $subjects_json ?: "[]" ?>;
const assignments = <?= $assignments_json ?: "[]" ?>;

const classSelect = document.getElementById("class_id");
const yearSelect = document.getElementById("academic_year_id");
const sectionSelect = document.getElementById("section_id");
const subjectSelect = document.getElementById("subject_id");
const teacherSelect = document.getElementById("teacher_id");

const oldSection = <?= json_encode($_POST["section_id"] ?? "") ?>;
const oldSubject = <?= json_encode($_POST["subject_id"] ?? "") ?>;
const oldTeacher = <?= json_encode($_POST["teacher_id"] ?? "") ?>;


// -----------------------------
// Section Filter
// -----------------------------
function loadSections() {

    const classId = parseInt(classSelect.value || 0);

    sectionSelect.innerHTML =
        '<option value="">-- All / No Section --</option>';

    if (!classId) {
        return;
    }

    sections.forEach(section => {

        if (parseInt(section.class_id) === classId) {

            const option = document.createElement("option");

            option.value = section.id;
            option.textContent = section.name;

            if (String(section.id) === String(oldSection)) {
                option.selected = true;
            }

            sectionSelect.appendChild(option);
        }
    });
}


// -----------------------------
// Subject Filter
// -----------------------------
function loadSubjects() {

    const classId = parseInt(classSelect.value || 0);

    subjectSelect.innerHTML =
        '<option value="">-- Select Subject --</option>';

    teacherSelect.innerHTML =
        '<option value="">-- Select Teacher --</option>';

    if (!classId) {
        return;
    }

    subjects.forEach(subject => {

        if (parseInt(subject.class_id) === classId) {

            const option = document.createElement("option");

            option.value = subject.id;

            option.textContent =
                subject.name +
                (subject.code ? " (" + subject.code + ")" : "");

            if (String(subject.id) === String(oldSubject)) {
                option.selected = true;
            }

            subjectSelect.appendChild(option);
        }
    });

    loadTeachers();
}


// -----------------------------
// Teacher Filter
// -----------------------------
function loadTeachers() {

    const classId = parseInt(classSelect.value || 0);
    const yearId = parseInt(yearSelect.value || 0);
    const sectionId = sectionSelect.value;
    const subjectId = parseInt(subjectSelect.value || 0);

    teacherSelect.innerHTML =
        '<option value="">-- Select Teacher --</option>';

    if (!classId || !yearId || !subjectId) {
        return;
    }

    assignments.forEach(item => {

        if (
            parseInt(item.class_id) === classId &&
            parseInt(item.academic_year_id) === yearId &&
            parseInt(item.subject_id) === subjectId
        ) {

            const assignmentSection =
                item.section_id === null
                    ? ""
                    : String(item.section_id);

            // Section-specific assignment
            if (assignmentSection !== "") {

                if (String(sectionId) !== assignmentSection) {
                    return;
                }
            }

            const option = document.createElement("option");

            option.value = item.teacher_id;

            option.textContent =
                item.teacher_name +
                " [" + item.teacher_code + "]";

            if (String(item.teacher_id) === String(oldTeacher)) {
                option.selected = true;
            }

            teacherSelect.appendChild(option);
        }
    });
}


// -----------------------------
// Events
// -----------------------------
classSelect.addEventListener("change", function () {

    // নতুন class হলে old values ব্যবহার না করা
    oldSectionValueReset();

    loadSections();
    loadSubjects();
});


yearSelect.addEventListener("change", function () {
    loadTeachers();
});


sectionSelect.addEventListener("change", function () {
    loadTeachers();
});


subjectSelect.addEventListener("change", function () {
    loadTeachers();
});


function oldSectionValueReset() {
    // শুধু নতুন selection-এর সময় reset করা
    if (document.activeElement === classSelect) {
        subjectSelect.innerHTML =
            '<option value="">-- Select Subject --</option>';

        teacherSelect.innerHTML =
            '<option value="">-- Select Teacher --</option>';
    }
}


// -----------------------------
// Initial Load
// -----------------------------
loadSections();
loadSubjects();

</script>

</body>
</html>