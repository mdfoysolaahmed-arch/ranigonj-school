<?php
require_once "../config/database.php";

/* =========================
   Helper
========================= */
function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* =========================
   Get Filters
========================= */
$academic_year_id = isset($_GET["academic_year_id"])
    ? (int)$_GET["academic_year_id"]
    : 0;

$class_id = isset($_GET["class_id"])
    ? (int)$_GET["class_id"]
    : 0;

$section_id = isset($_GET["section_id"]) && $_GET["section_id"] !== ""
    ? (int)$_GET["section_id"]
    : 0;

/* =========================
   Active Academic Years
========================= */
$years = $pdo->query("
    SELECT id, year, name
    FROM academic_years
    WHERE status = 'active'
    ORDER BY year DESC
")->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   Active Classes
========================= */
$classes = $pdo->query("
    SELECT id, name, sort_order
    FROM classes
    WHERE status = 'active'
    ORDER BY sort_order ASC, id ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   Active Sections
========================= */
$sections = $pdo->query("
    SELECT id, name, class_id
    FROM sections
    WHERE status = 'active'
    ORDER BY class_id ASC, name ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   Day Names
========================= */
$day_names = [
    "saturday"  => "শনিবার",
    "sunday"    => "রবিবার",
    "monday"    => "সোমবার",
    "tuesday"   => "মঙ্গলবার",
    "wednesday" => "বুধবার",
    "thursday"  => "বৃহস্পতিবার",
    "friday"    => "শুক্রবার"
];

$day_order = [
    "saturday",
    "sunday",
    "monday",
    "tuesday",
    "wednesday",
    "thursday",
    "friday"
];

/* =========================
   Routine Data
========================= */
$routines = [];

if ($academic_year_id > 0 && $class_id > 0) {

    $sql = "
        SELECT
            r.id,
            r.day_of_week,
            r.period_number,
            r.start_time,
            r.end_time,
            r.room,

            s.name AS section_name,

            sub.name AS subject_name,
            sub.code AS subject_code,

            t.name AS teacher_name

        FROM routines r

        LEFT JOIN sections s
            ON s.id = r.section_id

        INNER JOIN subjects sub
            ON sub.id = r.subject_id

        LEFT JOIN teachers t
            ON t.id = r.teacher_id

        WHERE r.academic_year_id = ?
          AND r.class_id = ?
          AND r.status = 'active'
    ";

    $params = [
        $academic_year_id,
        $class_id
    ];

    if ($section_id > 0) {

        $sql .= "
            AND (
                r.section_id = ?
                OR r.section_id IS NULL
            )
        ";

        $params[] = $section_id;
    }

    $sql .= "
        ORDER BY
            FIELD(
                r.day_of_week,
                'saturday',
                'sunday',
                'monday',
                'tuesday',
                'wednesday',
                'thursday',
                'friday'
            ),
            r.period_number ASC,
            r.start_time ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $routines = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/* =========================
   Find Selected Names
========================= */
$selected_year_name = "";
$selected_class_name = "";
$selected_section_name = "";

foreach ($years as $year) {

    if ((int)$year["id"] === $academic_year_id) {
        $selected_year_name = $year["year"];

        if (!empty($year["name"])) {
            $selected_year_name .= " - " . $year["name"];
        }

        break;
    }
}

foreach ($classes as $class) {

    if ((int)$class["id"] === $class_id) {
        $selected_class_name = $class["name"];
        break;
    }
}

foreach ($sections as $section) {

    if (
        $section_id > 0 &&
        (int)$section["id"] === $section_id
    ) {
        $selected_section_name = $section["name"];
        break;
    }
}

/* =========================
   Build Routine Matrix
========================= */
$matrix = [];

$periods = [];

foreach ($routines as $routine) {

    $day = $routine["day_of_week"];
    $period = (int)$routine["period_number"];

    if (!isset($matrix[$day])) {
        $matrix[$day] = [];
    }

    $matrix[$day][$period] = $routine;

    if (!in_array($period, $periods, true)) {
        $periods[] = $period;
    }
}

sort($periods);

/* =========================
   JSON Sections
========================= */
$sections_json = [];

foreach ($sections as $section) {

    $sections_json[] = [
        "id" => (int)$section["id"],
        "name" => $section["name"],
        "class_id" => (int)$section["class_id"]
    ];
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
        Class Routine
    </title>

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f5f7fb;
            font-family:
                Arial,
                Helvetica,
                sans-serif;
            color: #222;
        }

        .container {
            max-width: 1250px;
            margin: 30px auto;
            padding: 0 15px;
        }

        .header {
            background: #ffffff;
            border-radius: 14px;
            padding: 25px;
            margin-bottom: 20px;
            box-shadow:
                0 3px 15px rgba(0,0,0,0.07);
        }

        .header h1 {
            margin: 0 0 8px;
            font-size: 28px;
        }

        .header p {
            margin: 0;
            color: #666;
        }

        .filter-card {
            background: #ffffff;
            padding: 20px;
            border-radius: 14px;
            margin-bottom: 20px;
            box-shadow:
                0 3px 15px rgba(0,0,0,0.07);
        }

        .filter-grid {
            display: grid;
            grid-template-columns:
                repeat(3, 1fr);
            gap: 15px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        label {
            font-weight: 600;
            margin-bottom: 7px;
        }

        select {
            width: 100%;
            padding: 11px 12px;
            border: 1px solid #d7dce3;
            border-radius: 8px;
            font-size: 15px;
            background: #fff;
        }

        select:focus {
            outline: none;
            border-color: #2563eb;
        }

        .btn {
            display: inline-block;
            border: none;
            padding: 11px 20px;
            border-radius: 8px;
            background: #2563eb;
            color: #fff;
            cursor: pointer;
            text-decoration: none;
            font-size: 15px;
            margin-top: 25px;
        }

        .btn:hover {
            background: #1d4ed8;
        }

        .title-card {
            background: #ffffff;
            border-radius: 14px;
            padding: 20px;
            margin-bottom: 20px;
            text-align: center;
            box-shadow:
                0 3px 15px rgba(0,0,0,0.07);
        }

        .title-card h2 {
            margin: 0 0 8px;
        }

        .title-card p {
            margin: 0;
            color: #666;
        }

        .table-card {
            background: #ffffff;
            border-radius: 14px;
            padding: 15px;
            box-shadow:
                0 3px 15px rgba(0,0,0,0.07);

            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 850px;
            border-collapse: collapse;
        }

        th,
        td {
            border: 1px solid #dfe3e8;
            padding: 12px;
            text-align: center;
            vertical-align: middle;
        }

        th {
            background: #f1f5f9;
            font-weight: 700;
        }

        .day-cell {
            font-weight: 700;
            min-width: 110px;
        }

        .routine-box {
            min-width: 130px;
        }

        .subject {
            font-weight: 700;
            margin-bottom: 5px;
        }

        .code {
            font-size: 12px;
            color: #777;
            margin-bottom: 5px;
        }

        .teacher {
            font-size: 13px;
            color: #444;
        }

        .time {
            font-size: 12px;
            color: #555;
            margin-top: 5px;
        }

        .room {
            font-size: 12px;
            color: #666;
            margin-top: 3px;
        }

        .empty {
            color: #aaa;
            font-size: 13px;
        }

        .notice {
            background: #eff6ff;
            color: #1e40af;
            border: 1px solid #bfdbfe;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
        }

        .no-result {
            text-align: center;
            padding: 50px 20px;
            color: #777;
        }

        @media (max-width: 700px) {

            .container {
                margin: 15px auto;
            }

            .filter-grid {
                grid-template-columns: 1fr;
            }

            .header h1 {
                font-size: 23px;
            }

            .btn {
                width: 100%;
                text-align: center;
            }
        }

    </style>

</head>

<body class="rhs-public-page">
<?php require_once __DIR__ . "/../includes/public_nav.php"; ?>

<div class="container">

    <!-- Header -->
    <div class="header">

        <h1>
            📚 ক্লাস রুটিন
        </h1>

        <p>
            শ্রেণি ও শাখা অনুযায়ী নিয়মিত ক্লাস রুটিন দেখুন।
        </p>

    </div>


    <!-- Filter -->
    <div class="filter-card">

        <form method="GET">

            <div class="filter-grid">

                <!-- Academic Year -->
                <div class="form-group">

                    <label>
                        শিক্ষাবর্ষ
                    </label>

                    <select
                        name="academic_year_id"
                        required
                    >

                        <option value="">
                            -- শিক্ষাবর্ষ নির্বাচন করুন --
                        </option>

                        <?php foreach ($years as $year): ?>

                            <option
                                value="<?= (int)$year["id"] ?>"
                                <?= (
                                    $academic_year_id ===
                                    (int)$year["id"]
                                ) ? "selected" : "" ?>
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
                        শ্রেণি
                    </label>

                    <select
                        name="class_id"
                        id="class_id"
                        required
                    >

                        <option value="">
                            -- শ্রেণি নির্বাচন করুন --
                        </option>

                        <?php foreach ($classes as $class): ?>

                            <option
                                value="<?= (int)$class["id"] ?>"
                                <?= (
                                    $class_id ===
                                    (int)$class["id"]
                                ) ? "selected" : "" ?>
                            >

                                <?= e($class["name"]) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <!-- Section -->
                <div class="form-group">

                    <label>
                        শাখা
                    </label>

                    <select
                        name="section_id"
                        id="section_id"
                    >

                        <option value="">
                            -- সকল শাখা --
                        </option>

                    </select>

                </div>

            </div>


            <button
                type="submit"
                class="btn"
            >
                🔍 রুটিন দেখুন
            </button>

        </form>

    </div>


    <?php if ($academic_year_id > 0 && $class_id > 0): ?>

        <!-- Selected Information -->
        <div class="title-card">

            <h2>
                <?= e($selected_class_name) ?>

                <?php if ($selected_section_name): ?>
                    - <?= e($selected_section_name) ?>
                <?php endif; ?>
            </h2>

            <p>
                শিক্ষাবর্ষ:
                <?= e($selected_year_name) ?>
            </p>

        </div>


        <?php if (!empty($routines)): ?>

            <div class="table-card">

                <table>

                    <thead>

                        <tr>

                            <th>
                                দিন
                            </th>

                            <?php foreach ($periods as $period): ?>

                                <th>
                                    Period <?= (int)$period ?>
                                </th>

                            <?php endforeach; ?>

                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($day_order as $day): ?>

                            <tr>

                                <td class="day-cell">

                                    <?= e(
                                        $day_names[$day]
                                    ) ?>

                                </td>


                                <?php foreach ($periods as $period): ?>

                                    <td>

                                        <?php if (
                                            isset(
                                                $matrix[$day][$period]
                                            )
                                        ): ?>

                                            <?php
                                            $item =
                                                $matrix[$day][$period];
                                            ?>

                                            <div
                                                class="routine-box"
                                            >

                                                <div class="subject">

                                                    <?= e(
                                                        $item[
                                                            "subject_name"
                                                        ]
                                                    ) ?>

                                                </div>


                                                <?php if (
                                                    !empty(
                                                        $item[
                                                            "subject_code"
                                                        ]
                                                    )
                                                ): ?>

                                                    <div class="code">

                                                        <?= e(
                                                            $item[
                                                                "subject_code"
                                                            ]
                                                        ) ?>

                                                    </div>

                                                <?php endif; ?>


                                                <?php if (
                                                    !empty(
                                                        $item[
                                                            "teacher_name"
                                                        ]
                                                    )
                                                ): ?>

                                                    <div class="teacher">

                                                        👨‍🏫
                                                        <?= e(
                                                            $item[
                                                                "teacher_name"
                                                            ]
                                                        ) ?>

                                                    </div>

                                                <?php endif; ?>


                                                <div class="time">

                                                    🕐
                                                    <?= e(
                                                        date(
                                                            "h:i A",
                                                            strtotime(
                                                                $item[
                                                                    "start_time"
                                                                ]
                                                            )
                                                        )
                                                    ) ?>

                                                    -
                                                    <?= e(
                                                        date(
                                                            "h:i A",
                                                            strtotime(
                                                                $item[
                                                                    "end_time"
                                                                ]
                                                            )
                                                        )
                                                    ) ?>

                                                </div>


                                                <?php if (
                                                    !empty(
                                                        $item["room"]
                                                    )
                                                ): ?>

                                                    <div class="room">

                                                        🏫
                                                        <?= e(
                                                            $item["room"]
                                                        ) ?>

                                                    </div>

                                                <?php endif; ?>

                                            </div>

                                        <?php else: ?>

                                            <span class="empty">
                                                —
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                <?php endforeach; ?>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php else: ?>

            <div class="table-card">

                <div class="no-result">

                    <h3>
                        📭 কোনো Routine পাওয়া যায়নি
                    </h3>

                    <p>
                        নির্বাচিত Class, Section এবং Academic Year-এর
                        জন্য এখনো কোনো active routine তৈরি করা হয়নি।
                    </p>

                </div>

            </div>

        <?php endif; ?>


    <?php else: ?>

        <div class="notice">

            ℹ️ রুটিন দেখতে উপরের থেকে
            <strong>শিক্ষাবর্ষ</strong> এবং
            <strong>শ্রেণি</strong> নির্বাচন করুন।

        </div>

    <?php endif; ?>

</div>


<script>

/* =========================
   Section Data
========================= */

const sections =
    <?= json_encode(
        $sections_json,
        JSON_UNESCAPED_UNICODE
    ) ?>;

const selectedSectionId =
    <?= $section_id > 0
        ? (int)$section_id
        : "null" ?>;

const classSelect =
    document.getElementById("class_id");

const sectionSelect =
    document.getElementById("section_id");


/* =========================
   Load Sections
========================= */

function loadSections() {

    const classId =
        parseInt(classSelect.value);

    sectionSelect.innerHTML =
        '<option value="">-- সকল শাখা --</option>';

    sections.forEach(function(section) {

        if (
            parseInt(section.class_id) ===
            classId
        ) {

            const option =
                document.createElement("option");

            option.value =
                section.id;

            option.textContent =
                section.name;

            if (
                selectedSectionId !== null &&
                parseInt(selectedSectionId) ===
                parseInt(section.id)
            ) {

                option.selected = true;
            }

            sectionSelect.appendChild(option);
        }

    });
}


/* =========================
   Initial Load
========================= */

loadSections();


/* =========================
   Class Change
========================= */

classSelect.addEventListener(
    "change",
    function() {

        sectionSelect.innerHTML =
            '<option value="">-- সকল শাখা --</option>';

        const classId =
            parseInt(this.value);

        sections.forEach(function(section) {

            if (
                parseInt(section.class_id) ===
                classId
            ) {

                const option =
                    document.createElement("option");

                option.value =
                    section.id;

                option.textContent =
                    section.name;

                sectionSelect.appendChild(
                    option
                );
            }

        });
    }
);

</script>

<?php require_once __DIR__ . "/../includes/public_footer.php"; ?>
</body>
</html>