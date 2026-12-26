<?php

session_start();

require_once "../config/database.php";

/* =========================================================
   HELPER
========================================================= */

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* =========================================================
   SCHOOL SETTINGS
========================================================= */

$schoolName = "Ranigonj High School";
$schoolAddress = "";
$schoolPhone = "";
$schoolEmail = "";
$schoolWebsite = "";
$schoolLogo = "";

try {

    $stmt = $pdo->query("
        SELECT setting_key, setting_value
        FROM school_settings
    ");

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

        switch ($row['setting_key']) {

            case 'school_name':
                $schoolName = $row['setting_value'];
                break;

            case 'school_address':
                $schoolAddress = $row['setting_value'];
                break;

            case 'school_phone':
                $schoolPhone = $row['setting_value'];
                break;

            case 'school_email':
                $schoolEmail = $row['setting_value'];
                break;

            case 'school_website':
                $schoolWebsite = $row['setting_value'];
                break;

            case 'school_logo':
                $schoolLogo = $row['setting_value'];
                break;
        }
    }

} catch (Throwable $e) {

    // Default values will remain
}

/* =========================================================
   SCHOOL LOGO PATH
========================================================= */

$logoUrl = "";

if (!empty($schoolLogo)) {

    $schoolLogo = trim($schoolLogo);

    /* Full URL */
    if (
        strpos($schoolLogo, 'http://') === 0 ||
        strpos($schoolLogo, 'https://') === 0
    ) {

        $logoUrl = $schoolLogo;
    }

    /* Already starts with / */
    elseif (strpos($schoolLogo, '/') === 0) {

        $logoUrl = $schoolLogo;
    }

    /* Database contains uploads/settings/filename */
    elseif (
        strpos($schoolLogo, 'uploads/settings/') === 0
    ) {

        $logoUrl = "../" . $schoolLogo;
    }

    /* Database contains settings/filename */
    elseif (
        strpos($schoolLogo, 'settings/') === 0
    ) {

        $logoUrl = "../uploads/" . $schoolLogo;
    }

    /* Database contains only filename */
    else {

        $logoUrl = "../uploads/settings/" . basename($schoolLogo);
    }
}

/* =========================================================
   CAPTCHA
========================================================= */

function createResultCaptcha()
{
    $number1 = random_int(1, 9);
    $number2 = random_int(1, 9);

    $_SESSION['result_captcha_answer'] =
        $number1 + $number2;

    $_SESSION['result_captcha_question'] =
        $number1 . " + " . $number2 . " = ?";
}

if (
    !isset($_SESSION['result_captcha_answer']) ||
    !isset($_SESSION['result_captcha_question'])
) {

    createResultCaptcha();
}

/* =========================================================
   FORM VALUES
========================================================= */

$academicYearId = isset($_REQUEST['academic_year_id'])
    ? (int)$_REQUEST['academic_year_id']
    : 0;

$classId = isset($_REQUEST['class_id'])
    ? (int)$_REQUEST['class_id']
    : 0;

$examId = isset($_REQUEST['exam_id'])
    ? (int)$_REQUEST['exam_id']
    : 0;

$roll = isset($_REQUEST['roll'])
    ? trim($_REQUEST['roll'])
    : "";

$captcha = "";

/* =========================================================
   ACADEMIC YEARS
========================================================= */

$academicYears = [];

try {

    $stmt = $pdo->query("
        SELECT
            id,
            year,
            name,
            status
        FROM academic_years
        ORDER BY year DESC, id DESC
    ");

    $academicYears = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    $academicYears = [];
}

/* =========================================================
   CLASSES
========================================================= */

$classes = [];

try {

    $stmt = $pdo->query("
        SELECT
            id,
            name,
            sort_order
        FROM classes
        WHERE status = 'active'
        ORDER BY sort_order ASC, id ASC
    ");

    $classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    $classes = [];
}

/* =========================================================
   EXAMS
========================================================= */

$exams = [];

if (
    $academicYearId > 0 &&
    $classId > 0
) {

    try {

        $stmt = $pdo->prepare("
            SELECT
                id,
                name,
                exam_type,
                start_date,
                end_date
            FROM exams
            WHERE academic_year_id = ?
              AND class_id = ?
              AND status IN ('active', 'completed')
              AND result_published = 1
            ORDER BY start_date DESC, id DESC
        ");

        $stmt->execute([
            $academicYearId,
            $classId
        ]);

        $exams = $stmt->fetchAll(PDO::FETCH_ASSOC);

    } catch (Throwable $e) {

        $exams = [];
    }
}

/* =========================================================
   RESULT
========================================================= */

$result = null;
$subjectResults = [];
$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $captcha = trim(
        $_POST['captcha'] ?? ''
    );

    $correctCaptcha =
        (int)(
            $_SESSION['result_captcha_answer']
            ?? -999
        );

    /* -----------------------------------------------------
       CAPTCHA
    ----------------------------------------------------- */

    if (
        $captcha === "" ||
        !is_numeric($captcha) ||
        (int)$captcha !== $correctCaptcha
    ) {

        $error =
            "CAPTCHA answer সঠিক নয়। আবার চেষ্টা করুন।";

        createResultCaptcha();

    }

    /* -----------------------------------------------------
       VALIDATION
    ----------------------------------------------------- */

    elseif ($academicYearId <= 0) {

        $error =
            "Academic Year নির্বাচন করুন।";

        createResultCaptcha();

    }

    elseif ($classId <= 0) {

        $error =
            "Class নির্বাচন করুন।";

        createResultCaptcha();

    }

    elseif ($examId <= 0) {

        $error =
            "Examination নির্বাচন করুন।";

        createResultCaptcha();

    }

    elseif ($roll === "") {

        $error =
            "Roll Number দিন।";

        createResultCaptcha();

    }

    elseif (
        !ctype_digit($roll) ||
        (int)$roll <= 0
    ) {

        $error =
            "সঠিক Roll Number দিন।";

        createResultCaptcha();

    }

    else {

        try {

            /* -------------------------------------------------
               MAIN RESULT QUERY

               Roll is checked together with:
               Academic Year + Class + Exam
            ------------------------------------------------- */

            $stmt = $pdo->prepare("
                SELECT

                    r.id AS result_id,
                    r.exam_id,
                    r.student_id,
                    r.enrollment_id,

                    r.total_marks,
                    r.obtained_marks,
                    r.percentage,
                    r.gpa,
                    r.grade,
                    r.failed_subjects,
                    r.result_status,
                    r.merit_position,
                    r.result_published,

                    s.student_id AS student_code,
                    s.name AS student_name,
                    s.date_of_birth,
                    s.gender,
                    s.father_name,
                    s.mother_name,
                    s.photo,

                    se.roll,
                    se.status AS enrollment_status,

                    c.id AS class_id,
                    c.name AS class_name,

                    sec.name AS section_name,

                    ay.id AS academic_year_id,
                    ay.year AS academic_year,
                    ay.name AS academic_year_name,

                    ex.name AS exam_name,
                    ex.exam_type,
                    ex.start_date,
                    ex.end_date,
                    ex.result_published AS exam_result_published

                FROM results r

                INNER JOIN students s
                    ON s.id = r.student_id

                INNER JOIN student_enrollments se
                    ON se.id = r.enrollment_id

                INNER JOIN classes c
                    ON c.id = se.class_id

                INNER JOIN sections sec
                    ON sec.id = se.section_id

                INNER JOIN academic_years ay
                    ON ay.id = se.academic_year_id

                INNER JOIN exams ex
                    ON ex.id = r.exam_id

                WHERE r.exam_id = ?

                  AND r.result_published = 1

                  AND ex.result_published = 1

                  AND ex.academic_year_id = ?

                  AND ex.class_id = ?

                  AND se.academic_year_id = ?

                  AND se.class_id = ?

                  AND se.roll = ?

                LIMIT 1
            ");

            $stmt->execute([
                $examId,
                $academicYearId,
                $classId,
                $academicYearId,
                $classId,
                (int)$roll
            ]);

            $result =
                $stmt->fetch(PDO::FETCH_ASSOC);

            /* -------------------------------------------------
               SUBJECT MARKS
            ------------------------------------------------- */

            if ($result) {

                $subjectStmt = $pdo->prepare("
                    SELECT

                        es.id AS exam_subject_id,

                        es.full_marks,
                        es.pass_marks,

                        sub.name AS subject_name,
                        sub.code AS subject_code,

                        m.cq_marks,
                        m.mcq_marks,
                        m.practical_marks,
                        m.total_marks AS obtained_marks,
                        m.is_absent,
                        m.remarks

                    FROM exam_subjects es

                    INNER JOIN subjects sub
                        ON sub.id = es.subject_id

                    LEFT JOIN marks m
                        ON m.exam_subject_id = es.id

                        AND m.exam_id = es.exam_id

                        AND m.student_id = ?

                        AND m.enrollment_id = ?

                    WHERE es.exam_id = ?

                      AND es.status = 'active'

                    ORDER BY sub.id ASC
                ");

                $subjectStmt->execute([
                    $result['student_id'],
                    $result['enrollment_id'],
                    $examId
                ]);

                $subjectResults =
                    $subjectStmt->fetchAll(
                        PDO::FETCH_ASSOC
                    );

            } else {

                $error =
                    "এই তথ্য অনুযায়ী কোনো প্রকাশিত ফলাফল পাওয়া যায়নি।";
            }

        } catch (Throwable $e) {

            $error =
                "ফলাফল খুঁজতে সমস্যা হয়েছে।";
        }

        /* New CAPTCHA */
        createResultCaptcha();
    }
}

/* =========================================================
   STUDENT PHOTO
========================================================= */

$studentPhoto = "";

if (
    $result &&
    !empty($result['photo'])
) {

    $photo =
        trim($result['photo']);

    if (
        strpos($photo, 'http://') === 0 ||
        strpos($photo, 'https://') === 0
    ) {

        $studentPhoto = $photo;
    }

    elseif (
        strpos($photo, '/') === 0
    ) {

        $studentPhoto = $photo;
    }

    elseif (
        strpos($photo, 'uploads/') === 0
    ) {

        $studentPhoto = "../" . $photo;
    }

    else {

        $studentPhoto =
            "../uploads/students/"
            . basename($photo);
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
    Student Result |
    <?php echo e($schoolName); ?>
</title>

<style>

*{
    margin:0;
    padding:0;
    box-sizing:border-box;
}

body{

    font-family:
        Arial,
        Helvetica,
        sans-serif;

    background:
        linear-gradient(
            135deg,
            #eef2ff 0%,
            #f8fafc 50%,
            #ecfeff 100%
        );

    min-height:100vh;

    color:#0f172a;
}

.container{

    width:
        min(
            1100px,
            calc(100% - 30px)
        );

    margin:35px auto;
}

/* =========================================================
   HEADER
========================================================= */

.header{

    background:
        linear-gradient(
            135deg,
            #1e3a8a,
            #2563eb
        );

    border-radius:24px;

    padding:25px 30px;

    display:flex;

    align-items:center;

    gap:20px;

    color:white;

    box-shadow:
        0 20px 50px
        rgba(15,23,42,.18);

    margin-bottom:22px;
}

.logo{

    width:78px;
    height:78px;

    background:white;

    border-radius:18px;

    display:flex;

    align-items:center;

    justify-content:center;

    overflow:hidden;

    flex-shrink:0;
}

.logo img{

    width:100%;
    height:100%;

    object-fit:contain;

    padding:6px;
}

.logo-placeholder{

    font-size:36px;
}

.school-info h1{

    font-size:27px;

    font-weight:900;

    margin-bottom:7px;
}

.school-info p{

    font-size:13px;

    opacity:.92;

    line-height:1.7;
}

/* =========================================================
   SEARCH CARD
========================================================= */

.search-card{

    background:white;

    border-radius:24px;

    padding:30px;

    box-shadow:
        0 15px 45px
        rgba(15,23,42,.08);

    margin-bottom:22px;
}

.search-title{

    font-size:23px;

    font-weight:900;

    margin-bottom:6px;
}

.search-subtitle{

    color:#64748b;

    font-size:13px;

    margin-bottom:25px;
}

.form-grid{

    display:grid;

    grid-template-columns:
        repeat(2,1fr);

    gap:17px;
}

.field{

    display:flex;

    flex-direction:column;

    gap:7px;
}

.field label{

    font-size:12px;

    font-weight:900;

    color:#334155;
}

.field select,
.field input{

    width:100%;

    border:1px solid #dbe3ef;

    background:#f8fafc;

    border-radius:13px;

    padding:13px 14px;

    font-size:14px;

    outline:none;

    transition:.2s;
}

.field select:focus,
.field input:focus{

    border-color:#2563eb;

    background:white;

    box-shadow:
        0 0 0 4px
        rgba(37,99,235,.08);
}

.captcha-box{

    display:flex;

    align-items:center;

    gap:10px;
}

.captcha-question{

    background:#0f172a;

    color:white;

    padding:12px 18px;

    border-radius:12px;

    font-weight:900;

    font-size:15px;

    white-space:nowrap;

    letter-spacing:1px;
}

.captcha-input{

    max-width:130px;
}

.search-button{

    grid-column:1 / -1;

    border:none;

    border-radius:14px;

    padding:15px;

    background:
        linear-gradient(
            135deg,
            #2563eb,
            #4f46e5
        );

    color:white;

    font-size:14px;

    font-weight:900;

    cursor:pointer;

    transition:.2s;
}

.search-button:hover{

    transform:translateY(-2px);

    box-shadow:
        0 10px 25px
        rgba(37,99,235,.25);
}

/* =========================================================
   ERROR
========================================================= */

.error{

    background:#fef2f2;

    border:1px solid #fecaca;

    color:#b91c1c;

    padding:14px 16px;

    border-radius:13px;

    font-size:13px;

    font-weight:800;

    margin-bottom:18px;
}

/* =========================================================
   RESULT
========================================================= */

.result-card{

    background:white;

    border-radius:24px;

    overflow:hidden;

    box-shadow:
        0 15px 45px
        rgba(15,23,42,.10);
}

.result-header{

    background:
        linear-gradient(
            135deg,
            #0f766e,
            #0891b2
        );

    color:white;

    padding:25px;

    display:flex;

    justify-content:space-between;

    align-items:center;

    gap:20px;
}

.result-header h2{

    font-size:21px;

    font-weight:900;
}

.result-header p{

    margin-top:6px;

    font-size:12px;

    opacity:.9;
}

.status{

    background:white;

    color:#047857;

    padding:9px 14px;

    border-radius:999px;

    font-size:10px;

    font-weight:900;

    white-space:nowrap;
}

.student-section{

    padding:27px;
}

/* =========================================================
   STUDENT
========================================================= */

.student-info{

    display:grid;

    grid-template-columns:
        100px 1fr;

    gap:20px;

    margin-bottom:25px;
}

.student-photo{

    width:100px;
    height:115px;

    object-fit:cover;

    border-radius:15px;

    border:4px solid #e2e8f0;

    background:#f8fafc;
}

.photo-placeholder{

    width:100px;
    height:115px;

    background:#e2e8f0;

    border-radius:15px;

    display:flex;

    align-items:center;

    justify-content:center;

    font-size:35px;
}

.student-name{

    font-size:22px;

    font-weight:900;

    margin-bottom:10px;
}

.meta{

    display:grid;

    grid-template-columns:
        repeat(2,1fr);

    gap:8px;

    font-size:12px;

    color:#475569;
}

.meta strong{

    color:#0f172a;
}

/* =========================================================
   SUMMARY
========================================================= */

.summary{

    display:grid;

    grid-template-columns:
        repeat(5,1fr);

    gap:12px;

    margin-bottom:25px;
}

.summary-box{

    background:#f8fafc;

    border:1px solid #e2e8f0;

    border-radius:15px;

    padding:16px;

    text-align:center;
}

.summary-box span{

    display:block;

    color:#64748b;

    font-size:10px;

    font-weight:900;

    margin-bottom:7px;
}

.summary-box strong{

    font-size:20px;

    font-weight:900;
}

/* =========================================================
   TABLE
========================================================= */

.table-wrap{

    overflow-x:auto;

    border:
        1px solid #e2e8f0;

    border-radius:16px;
}

table{

    width:100%;

    border-collapse:collapse;

    min-width:700px;
}

thead{

    background:#f1f5f9;
}

th{

    padding:13px;

    text-align:left;

    font-size:11px;

    color:#475569;

    white-space:nowrap;
}

td{

    padding:13px;

    border-top:
        1px solid #eef2f7;

    font-size:12px;

    color:#334155;
}

.subject-name{

    font-weight:900;

    color:#0f172a;
}

.pass-mark{

    color:#047857;

    font-weight:900;
}

.failed{

    color:#dc2626;

    font-weight:900;
}

.absent{

    color:#dc2626;

    font-weight:900;
}

/* =========================================================
   FOOTER
========================================================= */

.footer{

    text-align:center;

    color:#64748b;

    font-size:11px;

    padding:25px 0 10px;
}

/* =========================================================
   MOBILE
========================================================= */

@media(max-width:750px){

    .container{

        width:
            calc(100% - 18px);

        margin:15px auto;
    }

    .header{

        padding:20px;

        border-radius:19px;
    }

    .logo{

        width:60px;
        height:60px;
    }

    .school-info h1{

        font-size:19px;
    }

    .school-info p{

        font-size:11px;
    }

    .search-card{

        padding:20px;

        border-radius:19px;
    }

    .form-grid{

        grid-template-columns:1fr;
    }

    .search-button{

        grid-column:auto;
    }

    .captcha-box{

        flex-wrap:wrap;
    }

    .result-header{

        flex-direction:column;

        align-items:flex-start;
    }

    .student-info{

        grid-template-columns:1fr;

        justify-items:center;
    }

    .meta{

        grid-template-columns:1fr;

        width:100%;
    }

    .summary{

        grid-template-columns:
            repeat(2,1fr);
    }
}

</style>

</head>

<body class="rhs-public-page">
<?php require_once __DIR__ . "/../includes/public_nav.php"; ?>

<div class="container">

    <!-- =====================================================
         SCHOOL HEADER
    ====================================================== -->

    <div class="header">

        <div class="logo">

            <?php if (!empty($logoUrl)): ?>

                <img
                    src="<?php echo e($logoUrl); ?>"
                    alt="School Logo"
                    onerror="this.style.display='none';"
                >

            <?php else: ?>

                <div class="logo-placeholder">
                    🏫
                </div>

            <?php endif; ?>

        </div>

        <div class="school-info">

            <h1>
                <?php echo e($schoolName); ?>
            </h1>

            <p>

                <?php if (!empty($schoolAddress)): ?>

                    <?php echo e($schoolAddress); ?>

                <?php endif; ?>

                <?php if (!empty($schoolPhone)): ?>

                    •
                    <?php echo e($schoolPhone); ?>

                <?php endif; ?>

            </p>

        </div>

    </div>


    <!-- =====================================================
         SEARCH
    ====================================================== -->

    <div class="search-card">

        <div class="search-title">
            🔎 Student Result Search
        </div>

        <div class="search-subtitle">

            Academic Year, Class, Examination এবং
            Roll Number দিয়ে ফলাফল খুঁজুন।

        </div>


        <?php if (!empty($error)): ?>

            <div class="error">

                ⚠️
                <?php echo e($error); ?>

            </div>

        <?php endif; ?>


        <form method="POST">

            <div class="form-grid">

                <!-- ACADEMIC YEAR -->

                <div class="field">

                    <label>
                        Academic Year
                    </label>

                    <select
                        name="academic_year_id"
                        onchange="this.form.submit()"
                        required
                    >

                        <option value="">
                            -- Select Academic Year --
                        </option>

                        <?php foreach (
                            $academicYears
                            as $year
                        ): ?>

                            <option
                                value="<?php
                                    echo (int)$year['id'];
                                ?>"
                                <?php
                                echo
                                    (
                                        $academicYearId
                                        ==
                                        $year['id']
                                    )
                                    ? 'selected'
                                    : '';
                                ?>
                            >

                                <?php
                                echo e(
                                    !empty($year['name'])
                                        ? $year['name']
                                        : $year['year']
                                );
                                ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <!-- CLASS -->

                <div class="field">

                    <label>
                        Class
                    </label>

                    <select
                        name="class_id"
                        onchange="this.form.submit()"
                        required
                    >

                        <option value="">
                            -- Select Class --
                        </option>

                        <?php foreach (
                            $classes
                            as $class
                        ): ?>

                            <option
                                value="<?php
                                    echo (int)$class['id'];
                                ?>"
                                <?php
                                echo
                                    (
                                        $classId
                                        ==
                                        $class['id']
                                    )
                                    ? 'selected'
                                    : '';
                                ?>
                            >

                                <?php
                                echo e(
                                    $class['name']
                                );
                                ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <!-- EXAM -->

                <div class="field">

                    <label>
                        Examination
                    </label>

                    <select
                        name="exam_id"
                        required
                    >

                        <option value="">
                            -- Select Examination --
                        </option>

                        <?php foreach (
                            $exams
                            as $exam
                        ): ?>

                            <option
                                value="<?php
                                    echo (int)$exam['id'];
                                ?>"
                                <?php
                                echo
                                    (
                                        $examId
                                        ==
                                        $exam['id']
                                    )
                                    ? 'selected'
                                    : '';
                                ?>
                            >

                                <?php
                                echo e(
                                    $exam['name']
                                );
                                ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <!-- ROLL -->

                <div class="field">

                    <label>
                        Roll Number
                    </label>

                    <input
                        type="number"
                        name="roll"
                        min="1"
                        placeholder="Enter Roll Number"
                        value="<?php echo e($roll); ?>"
                        required
                    >

                </div>


                <!-- CAPTCHA -->

                <div class="field">

                    <label>
                        Security Check
                    </label>

                    <div class="captcha-box">

                        <div class="captcha-question">

                            <?php
                            echo e(
                                $_SESSION[
                                    'result_captcha_question'
                                ]
                            );
                            ?>

                        </div>

                        <input
                            class="captcha-input"
                            type="number"
                            name="captcha"
                            placeholder="Answer"
                            required
                        >

                    </div>

                </div>


                <!-- SEARCH BUTTON -->

                <button
                    type="submit"
                    class="search-button"
                >

                    🔍 Search Result

                </button>

            </div>

        </form>

    </div>


    <!-- =====================================================
         RESULT
    ====================================================== -->

    <?php if ($result): ?>

        <div class="result-card">

            <div class="result-header">

                <div>

                    <h2>

                        📄
                        <?php
                        echo e(
                            $result['exam_name']
                        );
                        ?>

                    </h2>

                    <p>

                        Academic Year:
                        <?php
                        echo e(
                            !empty(
                                $result[
                                    'academic_year_name'
                                ]
                            )
                            ? $result[
                                'academic_year_name'
                            ]
                            : $result[
                                'academic_year'
                            ]
                        );
                        ?>

                        •

                        Class:
                        <?php
                        echo e(
                            $result['class_name']
                        );
                        ?>

                    </p>

                </div>

                <div class="status">
                    ✓ RESULT PUBLISHED
                </div>

            </div>


            <div class="student-section">


                <!-- STUDENT INFORMATION -->

                <div class="student-info">

                    <?php if (
                        !empty($studentPhoto)
                    ): ?>

                        <img
                            class="student-photo"
                            src="<?php
                                echo e(
                                    $studentPhoto
                                );
                            ?>"
                            alt="Student Photo"
                        >

                    <?php else: ?>

                        <div class="photo-placeholder">
                            👨‍🎓
                        </div>

                    <?php endif; ?>


                    <div>

                        <div class="student-name">

                            <?php
                            echo e(
                                $result[
                                    'student_name'
                                ]
                            );
                            ?>

                        </div>

                        <div class="meta">

                            <div>

                                <strong>
                                    Roll:
                                </strong>

                                <?php
                                echo e(
                                    $result['roll']
                                );
                                ?>

                            </div>

                            <div>

                                <strong>
                                    Section:
                                </strong>

                                <?php
                                echo e(
                                    $result[
                                        'section_name'
                                    ]
                                );
                                ?>

                            </div>

                            <div>

                                <strong>
                                    Father:
                                </strong>

                                <?php
                                echo e(
                                    $result[
                                        'father_name'
                                    ]
                                );
                                ?>

                            </div>

                            <div>

                                <strong>
                                    Mother:
                                </strong>

                                <?php
                                echo e(
                                    $result[
                                        'mother_name'
                                    ]
                                );
                                ?>

                            </div>

                        </div>

                    </div>

                </div>


                <!-- SUMMARY -->

                <div class="summary">

                    <div class="summary-box">

                        <span>
                            Total Marks
                        </span>

                        <strong>

                            <?php
                            echo e(
                                $result[
                                    'total_marks'
                                ]
                            );
                            ?>

                        </strong>

                    </div>


                    <div class="summary-box">

                        <span>
                            Obtained
                        </span>

                        <strong>

                            <?php
                            echo e(
                                $result[
                                    'obtained_marks'
                                ]
                            );
                            ?>

                        </strong>

                    </div>


                    <div class="summary-box">

                        <span>
                            Percentage
                        </span>

                        <strong>

                            <?php
                            echo e(
                                $result[
                                    'percentage'
                                ]
                            );
                            ?>%

                        </strong>

                    </div>


                    <div class="summary-box">

                        <span>
                            GPA
                        </span>

                        <strong>

                            <?php
                            echo e(
                                $result['gpa']
                            );
                            ?>

                        </strong>

                    </div>


                    <div class="summary-box">

                        <span>
                            Merit
                        </span>

                        <strong>

                            <?php
                            echo
                                !empty(
                                    $result[
                                        'merit_position'
                                    ]
                                )
                                ? e(
                                    $result[
                                        'merit_position'
                                    ]
                                )
                                : '-';
                            ?>

                        </strong>

                    </div>

                </div>


                <!-- SUBJECT TABLE -->

                <div class="table-wrap">

                    <table>

                        <thead>

                            <tr>

                                <th>
                                    Subject
                                </th>

                                <th>
                                    Full Marks
                                </th>

                                <th>
                                    CQ
                                </th>

                                <th>
                                    MCQ
                                </th>

                                <th>
                                    Practical
                                </th>

                                <th>
                                    Obtained
                                </th>

                                <th>
                                    Status
                                </th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach (
                                $subjectResults
                                as $subject
                            ): ?>

                                <?php

                                $isAbsent =
                                    !empty(
                                        $subject[
                                            'is_absent'
                                        ]
                                    );

                                $obtained =
                                    $subject[
                                        'obtained_marks'
                                    ];

                                $passMarks =
                                    (float)
                                    $subject[
                                        'pass_marks'
                                    ];

                                if ($isAbsent) {

                                    $subjectStatus =
                                        "ABSENT";

                                } elseif (
                                    $obtained !== null &&
                                    (float)$obtained
                                    < $passMarks
                                ) {

                                    $subjectStatus =
                                        "FAIL";

                                } else {

                                    $subjectStatus =
                                        "PASS";
                                }

                                ?>

                                <tr>

                                    <td>

                                        <div
                                            class="subject-name"
                                        >

                                            <?php
                                            echo e(
                                                $subject[
                                                    'subject_name'
                                                ]
                                            );
                                            ?>

                                        </div>

                                        <?php if (
                                            !empty(
                                                $subject[
                                                    'subject_code'
                                                ]
                                            )
                                        ): ?>

                                            <small>

                                                <?php
                                                echo e(
                                                    $subject[
                                                        'subject_code'
                                                    ]
                                                );
                                                ?>

                                            </small>

                                        <?php endif; ?>

                                    </td>


                                    <td>

                                        <?php
                                        echo e(
                                            $subject[
                                                'full_marks'
                                            ]
                                        );
                                        ?>

                                    </td>


                                    <td>

                                        <?php
                                        echo e(
                                            $subject[
                                                'cq_marks'
                                            ] ?? 0
                                        );
                                        ?>

                                    </td>


                                    <td>

                                        <?php
                                        echo e(
                                            $subject[
                                                'mcq_marks'
                                            ] ?? 0
                                        );
                                        ?>

                                    </td>


                                    <td>

                                        <?php
                                        echo e(
                                            $subject[
                                                'practical_marks'
                                            ] ?? 0
                                        );
                                        ?>

                                    </td>


                                    <td>

                                        <strong>

                                            <?php

                                            if ($isAbsent) {

                                                echo '-';

                                            } else {

                                                echo e(
                                                    $obtained
                                                    ?? 0
                                                );
                                            }

                                            ?>

                                        </strong>

                                    </td>


                                    <td>

                                        <?php if (
                                            $subjectStatus
                                            === 'PASS'
                                        ): ?>

                                            <span
                                                class="pass-mark"
                                            >
                                                PASS
                                            </span>

                                        <?php elseif (
                                            $subjectStatus
                                            === 'FAIL'
                                        ): ?>

                                            <span
                                                class="failed"
                                            >
                                                FAIL
                                            </span>

                                        <?php else: ?>

                                            <span
                                                class="absent"
                                            >
                                                ABSENT
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>


                <!-- OVERALL STATUS -->

                <div
                    style="
                        margin-top:18px;
                        padding:15px;
                        border-radius:14px;
                        background:#f8fafc;
                        border:1px solid #e2e8f0;
                        font-size:13px;
                        font-weight:900;
                    "
                >

                    Overall Result:

                    <?php if (
                        $result[
                            'result_status'
                        ] === 'pass'
                    ): ?>

                        <span
                            style="color:#047857;"
                        >
                            PASS
                        </span>

                    <?php elseif (
                        $result[
                            'result_status'
                        ] === 'fail'
                    ): ?>

                        <span
                            style="color:#dc2626;"
                        >
                            FAIL
                        </span>

                    <?php elseif (
                        $result[
                            'result_status'
                        ] === 'absent'
                    ): ?>

                        <span
                            style="color:#dc2626;"
                        >
                            ABSENT
                        </span>

                    <?php else: ?>

                        <span
                            style="color:#d97706;"
                        >
                            INCOMPLETE
                        </span>

                    <?php endif; ?>

                </div>


                <!-- FAILED SUBJECTS -->

                <?php if (
                    !empty(
                        $result[
                            'failed_subjects'
                        ]
                    )
                ): ?>

                    <div
                        style="
                            margin-top:10px;
                            color:#b91c1c;
                            font-size:12px;
                            font-weight:800;
                        "
                    >

                        Failed Subjects:

                        <?php
                        echo e(
                            $result[
                                'failed_subjects'
                            ]
                        );
                        ?>

                    </div>

                <?php endif; ?>

            </div>

        </div>

    <?php endif; ?>


    <!-- =====================================================
         FOOTER
    ====================================================== -->

    <div class="footer">

        ©
        <?php echo date('Y'); ?>

        <?php echo e($schoolName); ?>

        • Student Result Portal

    </div>

</div>

<?php require_once __DIR__ . "/../includes/public_footer.php"; ?>
</body>

</html>