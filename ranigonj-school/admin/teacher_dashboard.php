<?php
session_start();
require_once "../config/database.php";

/* =========================================================
   RANIGONJ HIGH SCHOOL
   UNIQUE TEACHER DASHBOARD
   ========================================================= */

// Login check
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

// Only teacher
if (($_SESSION["role"] ?? "") !== "teacher") {
    header("Location: dashboard.php");
    exit;
}

$user_id = (int) $_SESSION["user_id"];

/* ---------------------------------------------------------
   Helper
--------------------------------------------------------- */
function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* ---------------------------------------------------------
   Get logged-in teacher account
   teacher_id is added to users by teacher_users.php
--------------------------------------------------------- */
$stmt = $pdo->prepare("
    SELECT
        u.id AS user_id,
        u.name AS user_name,
        u.username,
        u.email AS user_email,
        u.teacher_id,
        t.id AS teacher_db_id,
        t.teacher_id AS teacher_code,
        t.name AS teacher_name,
        t.designation,
        t.subject AS teacher_subject,
        t.phone,
        t.email AS teacher_email,
        t.photo,
        t.joining_date,
        t.address
    FROM users u
    LEFT JOIN teachers t ON t.id = u.teacher_id
    WHERE u.id = :user_id
      AND u.role = 'teacher'
      AND u.status = 'active'
    LIMIT 1
");

$stmt->execute([
    ":user_id" => $user_id
]);

$teacher = $stmt->fetch();

if (!$teacher || empty($teacher["teacher_db_id"])) {
    die("
        <div style='
            font-family:Arial;
            max-width:600px;
            margin:80px auto;
            padding:30px;
            background:#fff;
            border-radius:18px;
            box-shadow:0 15px 50px rgba(0,0,0,.12);
            text-align:center;
        '>
            <h2 style='color:#dc2626;'>Teacher Account Not Connected</h2>
            <p>
                এই Teacher account-এর সাথে কোনো Teacher profile যুক্ত নেই।
            </p>
            <a href='login.php'>Back to Login</a>
        </div>
    ");
}

$teacher_db_id = (int)$teacher["teacher_db_id"];

/* ---------------------------------------------------------
   School information
--------------------------------------------------------- */
$settings = [];

try {
    $settingStmt = $pdo->query("
        SELECT setting_key, setting_value
        FROM school_settings
    ");

    while ($row = $settingStmt->fetch()) {
        $settings[$row["setting_key"]] = $row["setting_value"];
    }
} catch (Exception $e) {
    $settings = [];
}

$schoolName = $settings["school_name"] ?? "Ranigonj High School";
$schoolAddress = $settings["school_address"] ?? "Ranigonj, Jagannathpur, Sunamganj";
$schoolLogo = $settings["school_logo"] ?? "";

if ($schoolLogo !== "") {
    $logoPath = "../uploads/settings/" . basename($schoolLogo);
} else {
    $logoPath = "../assets/images/logo.png";
}

/* ---------------------------------------------------------
   Current active academic year
--------------------------------------------------------- */
$yearStmt = $pdo->query("
    SELECT id, year, name
    FROM academic_years
    WHERE status = 'active'
    ORDER BY year DESC
    LIMIT 1
");

$currentYear = $yearStmt->fetch();

$currentYearId = $currentYear ? (int)$currentYear["id"] : 0;

/* ---------------------------------------------------------
   Teacher assignments
--------------------------------------------------------- */
$assignments = [];

if ($currentYearId > 0) {

    $assignmentStmt = $pdo->prepare("
        SELECT
            ta.id,
            ta.class_id,
            ta.subject_id,
            ta.academic_year_id,
            ta.section_id,

            c.name AS class_name,
            c.sort_order,

            s.name AS subject_name,
            s.code AS subject_code,

            sec.name AS section_name,

            ay.year,
            ay.name AS academic_year_name

        FROM teacher_assignments ta

        INNER JOIN classes c
            ON c.id = ta.class_id

        INNER JOIN subjects s
            ON s.id = ta.subject_id

        INNER JOIN academic_years ay
            ON ay.id = ta.academic_year_id

        LEFT JOIN sections sec
            ON sec.id = ta.section_id

        WHERE ta.teacher_id = :teacher_id
          AND ta.academic_year_id = :year_id
          AND ta.status = 'active'

        ORDER BY
            c.sort_order ASC,
            c.name ASC,
            sec.name ASC,
            s.name ASC
    ");

    $assignmentStmt->execute([
        ":teacher_id" => $teacher_db_id,
        ":year_id" => $currentYearId
    ]);

    $assignments = $assignmentStmt->fetchAll();
}

/* ---------------------------------------------------------
   Statistics
--------------------------------------------------------- */

// Number of assignments
$totalAssignments = count($assignments);

// Unique classes
$classIds = [];

foreach ($assignments as $assignment) {
    $classIds[$assignment["class_id"]] = true;
}

$totalClasses = count($classIds);

// Unique subjects
$subjectIds = [];

foreach ($assignments as $assignment) {
    $subjectIds[$assignment["subject_id"]] = true;
}

$totalSubjects = count($subjectIds);

/* ---------------------------------------------------------
   Total students in assigned classes/sections
--------------------------------------------------------- */
$totalStudents = 0;

if ($currentYearId > 0 && !empty($assignments)) {

    $studentConditions = [];
    $studentParams = [
        ":year_id" => $currentYearId
    ];

    foreach ($assignments as $index => $assignment) {

        $classParam = ":class_" . $index;
        $studentParams[$classParam] = (int)$assignment["class_id"];

        if (!empty($assignment["section_id"])) {

            $sectionParam = ":section_" . $index;
            $studentParams[$sectionParam] = (int)$assignment["section_id"];

            $studentConditions[] = "
                (
                    se.class_id = $classParam
                    AND se.section_id = $sectionParam
                )
            ";

        } else {

            $studentConditions[] = "
                (
                    se.class_id = $classParam
                )
            ";
        }
    }

    if (!empty($studentConditions)) {

        $studentSql = "
            SELECT COUNT(DISTINCT se.student_id)
            FROM student_enrollments se
            WHERE se.academic_year_id = :year_id
              AND se.status = 'active'
              AND (
                  " . implode(" OR ", $studentConditions) . "
              )
        ";

        $studentStmt = $pdo->prepare($studentSql);
        $studentStmt->execute($studentParams);

        $totalStudents = (int)$studentStmt->fetchColumn();
    }
}

/* ---------------------------------------------------------
   Teacher photo
--------------------------------------------------------- */
$teacherPhoto = "";

if (!empty($teacher["photo"])) {
    $teacherPhoto = "../uploads/teachers/" . basename($teacher["photo"]);
}

/* ---------------------------------------------------------
   Greeting
--------------------------------------------------------- */
$hour = (int)date("H");

if ($hour < 12) {
    $greeting = "শুভ সকাল";
    $greetingIcon = "☀️";
} elseif ($hour < 17) {
    $greeting = "শুভ অপরাহ্ণ";
    $greetingIcon = "🌤️";
} else {
    $greeting = "শুভ সন্ধ্যা";
    $greetingIcon = "🌙";
}

?>
<!DOCTYPE html>
<html lang="bn">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Teacher Dashboard | <?= e($schoolName) ?></title>

<style>

*{
    margin:0;
    padding:0;
    box-sizing:border-box;
}

body{
    font-family:
        "Noto Sans Bengali",
        "Segoe UI",
        Arial,
        sans-serif;

    background:
        radial-gradient(
            circle at top left,
            #dbeafe 0,
            transparent 35%
        ),
        radial-gradient(
            circle at bottom right,
            #dcfce7 0,
            transparent 35%
        ),
        #f4f7fb;

    color:#172033;
    min-height:100vh;
}

/* =========================================================
   APP WRAPPER
========================================================= */

.app{
    min-height:100vh;
    display:flex;
}

/* =========================================================
   SIDEBAR
========================================================= */

.sidebar{
    width:260px;
    min-height:100vh;

    background:
        linear-gradient(
            160deg,
            #0f172a 0%,
            #111827 45%,
            #172554 100%
        );

    color:#fff;
    padding:22px 16px;

    position:fixed;
    left:0;
    top:0;
    bottom:0;

    z-index:100;

    box-shadow:
        10px 0 40px rgba(15,23,42,.15);
}

.brand{
    display:flex;
    align-items:center;
    gap:12px;

    padding:8px 8px 22px;
    border-bottom:1px solid rgba(255,255,255,.1);
}

.brand-logo{
    width:48px;
    height:48px;
    border-radius:15px;

    background:#fff;
    padding:5px;

    object-fit:contain;
}

.brand-text strong{
    display:block;
    font-size:15px;
}

.brand-text span{
    font-size:11px;
    color:#94a3b8;
}

.menu-title{
    margin:25px 10px 10px;

    font-size:10px;
    font-weight:800;

    text-transform:uppercase;
    letter-spacing:1.5px;

    color:#64748b;
}

.menu{
    display:flex;
    flex-direction:column;
    gap:7px;
}

.menu a{
    text-decoration:none;
    color:#cbd5e1;

    display:flex;
    align-items:center;
    gap:12px;

    padding:12px 13px;

    border-radius:13px;

    font-size:14px;

    transition:.25s;
}

.menu a:hover{
    background:rgba(255,255,255,.08);
    color:#fff;
    transform:translateX(3px);
}

.menu a.active{
    background:
        linear-gradient(
            135deg,
            #2563eb,
            #4f46e5
        );

    color:#fff;

    box-shadow:
        0 10px 25px rgba(37,99,235,.25);
}

.menu-icon{
    width:25px;
    text-align:center;
    font-size:18px;
}

.logout{
    margin-top:25px;
    border-top:1px solid rgba(255,255,255,.1);
    padding-top:15px;
}

.logout a{
    color:#fca5a5;
}

/* =========================================================
   MAIN
========================================================= */

.main{
    margin-left:260px;
    width:calc(100% - 260px);
    padding:28px;
}

/* =========================================================
   TOPBAR
========================================================= */

.topbar{
    display:flex;
    justify-content:space-between;
    align-items:center;

    margin-bottom:25px;
}

.page-title h1{
    font-size:27px;
    font-weight:800;
}

.page-title p{
    margin-top:5px;
    color:#64748b;
    font-size:13px;
}

.top-user{
    display:flex;
    align-items:center;
    gap:10px;

    background:#fff;

    padding:7px 12px 7px 7px;

    border-radius:16px;

    box-shadow:
        0 8px 25px rgba(15,23,42,.07);
}

.top-user img,
.top-user .avatar{
    width:40px;
    height:40px;
    border-radius:12px;
    object-fit:cover;
}

.avatar{
    display:flex;
    align-items:center;
    justify-content:center;

    background:
        linear-gradient(
            135deg,
            #2563eb,
            #7c3aed
        );

    color:#fff;
    font-weight:800;
}

.top-user strong{
    display:block;
    font-size:13px;
}

.top-user span{
    font-size:11px;
    color:#64748b;
}

/* =========================================================
   HERO
========================================================= */

.hero{
    position:relative;
    overflow:hidden;

    background:
        linear-gradient(
            135deg,
            #172554,
            #1e3a8a 50%,
            #2563eb
        );

    border-radius:26px;

    padding:30px;

    color:#fff;

    box-shadow:
        0 20px 45px rgba(30,58,138,.25);

    margin-bottom:24px;
}

.hero::before{
    content:"";
    position:absolute;

    width:250px;
    height:250px;

    border-radius:50%;

    background:rgba(255,255,255,.08);

    right:-80px;
    top:-100px;
}

.hero::after{
    content:"";
    position:absolute;

    width:170px;
    height:170px;

    border-radius:50%;

    background:rgba(255,255,255,.05);

    right:120px;
    bottom:-120px;
}

.hero-content{
    position:relative;
    z-index:2;

    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:20px;
}

.hero-left{
    display:flex;
    align-items:center;
    gap:20px;
}

.hero-photo{
    width:82px;
    height:82px;

    border-radius:23px;

    object-fit:cover;

    border:3px solid rgba(255,255,255,.35);

    background:#fff;
}

.hero-avatar{
    width:82px;
    height:82px;

    border-radius:23px;

    display:flex;
    align-items:center;
    justify-content:center;

    background:rgba(255,255,255,.16);

    font-size:35px;
    font-weight:900;

    border:3px solid rgba(255,255,255,.25);
}

.hero small{
    font-size:13px;
    color:#bfdbfe;
}

.hero h2{
    margin:5px 0;

    font-size:27px;
}

.hero p{
    color:#dbeafe;
    font-size:13px;
}

.hero-badge{
    padding:11px 15px;

    border-radius:14px;

    background:rgba(255,255,255,.12);

    border:1px solid rgba(255,255,255,.12);

    font-size:12px;
}

/* =========================================================
   STAT CARDS
========================================================= */

.stats{
    display:grid;

    grid-template-columns:
        repeat(4,1fr);

    gap:17px;

    margin-bottom:25px;
}

.stat{
    background:#fff;

    border-radius:20px;

    padding:20px;

    position:relative;
    overflow:hidden;

    border:1px solid #eef2f7;

    box-shadow:
        0 10px 30px rgba(15,23,42,.05);

    transition:.25s;
}

.stat:hover{
    transform:translateY(-4px);

    box-shadow:
        0 16px 35px rgba(15,23,42,.09);
}

.stat::after{
    content:"";

    position:absolute;

    width:70px;
    height:70px;

    border-radius:50%;

    right:-25px;
    bottom:-25px;

    background:#eff6ff;
}

.stat-icon{
    width:44px;
    height:44px;

    border-radius:14px;

    display:flex;
    align-items:center;
    justify-content:center;

    background:#eff6ff;

    font-size:21px;

    margin-bottom:13px;
}

.stat strong{
    font-size:27px;
    display:block;
}

.stat span{
    color:#64748b;
    font-size:12px;
}

/* =========================================================
   SECTION TITLE
========================================================= */

.section-head{
    display:flex;
    justify-content:space-between;
    align-items:center;

    margin-bottom:15px;
}

.section-head h3{
    font-size:19px;
}

.section-head p{
    color:#64748b;
    font-size:12px;
}

/* =========================================================
   ASSIGNMENT GRID
========================================================= */

.assignment-grid{
    display:grid;

    grid-template-columns:
        repeat(3,1fr);

    gap:17px;
}

.assignment{
    background:#fff;

    border:1px solid #eef2f7;

    border-radius:21px;

    padding:20px;

    box-shadow:
        0 10px 28px rgba(15,23,42,.05);

    transition:.25s;

    position:relative;
    overflow:hidden;
}

.assignment:hover{
    transform:translateY(-5px);

    box-shadow:
        0 18px 35px rgba(15,23,42,.09);
}

.assignment::before{
    content:"";

    position:absolute;

    width:5px;
    height:100%;

    left:0;
    top:0;

    background:
        linear-gradient(
            #2563eb,
            #7c3aed
        );
}

.assignment-top{
    display:flex;
    justify-content:space-between;
    align-items:flex-start;

    margin-bottom:17px;
}

.class-icon{
    width:48px;
    height:48px;

    border-radius:15px;

    display:flex;
    align-items:center;
    justify-content:center;

    background:
        linear-gradient(
            135deg,
            #eff6ff,
            #eef2ff
        );

    color:#2563eb;

    font-size:22px;
}

.assignment-badge{
    background:#ecfdf5;
    color:#047857;

    padding:5px 9px;

    border-radius:20px;

    font-size:10px;
    font-weight:800;
}

.assignment h4{
    font-size:18px;
    margin-bottom:5px;
}

.assignment .subject{
    color:#2563eb;
    font-weight:700;
    font-size:14px;
}

.assignment-meta{
    margin-top:16px;

    display:grid;
    gap:8px;
}

.meta{
    display:flex;
    justify-content:space-between;

    padding:9px 10px;

    background:#f8fafc;

    border-radius:10px;

    font-size:11px;
}

.meta span{
    color:#64748b;
}

.meta strong{
    color:#334155;
}

.assignment-action{
    display:block;

    margin-top:15px;

    text-align:center;

    padding:10px;

    border-radius:11px;

    background:#f1f5f9;

    color:#475569;

    font-size:12px;
    font-weight:700;

    text-decoration:none;
}

/* =========================================================
   EMPTY
========================================================= */

.empty{
    background:#fff;

    border:1px dashed #cbd5e1;

    border-radius:22px;

    padding:45px 20px;

    text-align:center;

    color:#64748b;
}

.empty-icon{
    font-size:45px;
    margin-bottom:10px;
}

/* =========================================================
   FOOTER
========================================================= */

.footer{
    margin-top:30px;

    text-align:center;

    color:#94a3b8;

    font-size:11px;

    padding:15px;
}

/* =========================================================
   MOBILE
========================================================= */

.mobile-header{
    display:none;
}

@media(max-width:1100px){

    .stats{
        grid-template-columns:
            repeat(2,1fr);
    }

    .assignment-grid{
        grid-template-columns:
            repeat(2,1fr);
    }
}

@media(max-width:800px){

    .sidebar{
        display:none;
    }

    .main{
        margin-left:0;
        width:100%;
        padding:17px;
    }

    .mobile-header{
        display:flex;

        align-items:center;
        justify-content:space-between;

        background:#fff;

        padding:13px 15px;

        border-radius:17px;

        margin-bottom:17px;

        box-shadow:
            0 8px 25px rgba(15,23,42,.06);
    }

    .mobile-brand{
        display:flex;
        align-items:center;
        gap:9px;
    }

    .mobile-brand img{
        width:38px;
        height:38px;
        object-fit:contain;
    }

    .mobile-brand strong{
        font-size:13px;
    }

    .mobile-menu{
        text-decoration:none;

        width:38px;
        height:38px;

        display:flex;
        align-items:center;
        justify-content:center;

        border-radius:11px;

        background:#eff6ff;

        font-size:18px;
    }

    .topbar{
        display:none;
    }

    .hero{
        padding:22px;

        border-radius:22px;
    }

    .hero-content{
        align-items:flex-start;
    }

    .hero-left{
        align-items:flex-start;
    }

    .hero-photo,
    .hero-avatar{
        width:65px;
        height:65px;
        border-radius:18px;
    }

    .hero h2{
        font-size:21px;
    }

    .hero-badge{
        display:none;
    }

    .stats{
        grid-template-columns:
            repeat(2,1fr);

        gap:12px;
    }

    .stat{
        padding:16px;
        border-radius:17px;
    }

    .assignment-grid{
        grid-template-columns:1fr;
    }
}

@media(max-width:450px){

    .stats{
        grid-template-columns:1fr 1fr;
    }

    .stat strong{
        font-size:23px;
    }

    .hero-left{
        gap:13px;
    }

    .hero h2{
        font-size:18px;
    }

    .hero p{
        font-size:11px;
    }
}

</style>
</head>

<body>

<div class="app">

    <!-- =====================================================
         SIDEBAR
    ====================================================== -->

    <aside class="sidebar">

        <div class="brand">

            <img
                src="<?= e($logoPath) ?>"
                class="brand-logo"
                alt="School Logo"
            >

            <div class="brand-text">
                <strong><?= e($schoolName) ?></strong>
                <span>Teacher Portal</span>
            </div>

        </div>

        <div class="menu-title">
            Teacher Portal
        </div>

        <nav class="menu">

            <a href="teacher_dashboard.php" class="active">
                <span class="menu-icon">⌂</span>
                <span>Dashboard</span>
            </a>

            <a href="teacher_assignments.php">
                <span class="menu-icon">📚</span>
                <span>My Assignments</span>
            </a>

            <a href="marks_entry.php">
                <span class="menu-icon">✍️</span>
                <span>Marks Entry</span>
            </a>

            <a href="teacher_results.php">
                <span class="menu-icon">📊</span>
                <span>My Results</span>
            </a>

            <a href="teacher_profile.php">
                <span class="menu-icon">👤</span>
                <span>My Profile</span>
            </a>

        </nav>

        <div class="menu-title">
            Quick Access
        </div>

        <nav class="menu">

            <a href="../pages/routine.php" target="_blank">
                <span class="menu-icon">🗓️</span>
                <span>Class Routine</span>
            </a>

            <a href="../pages/notices.php" target="_blank">
                <span class="menu-icon">📢</span>
                <span>School Notices</span>
            </a>

            <a href="../index.php" target="_blank">
                <span class="menu-icon">🌐</span>
                <span>School Website</span>
            </a>

        </nav>

        <div class="logout">

            <nav class="menu">

                <a href="logout.php">
                    <span class="menu-icon">↪</span>
                    <span>Logout</span>
                </a>

            </nav>

        </div>

    </aside>


    <!-- =====================================================
         MAIN
    ====================================================== -->

    <main class="main">

        <!-- Mobile Header -->

        <div class="mobile-header">

            <div class="mobile-brand">

                <img
                    src="<?= e($logoPath) ?>"
                    alt="Logo"
                >

                <strong>
                    <?= e($schoolName) ?>
                </strong>

            </div>

            <a
                href="logout.php"
                class="mobile-menu"
                title="Logout"
            >
                ↪
            </a>

        </div>


        <!-- Topbar -->

        <div class="topbar">

            <div class="page-title">

                <h1>Teacher Dashboard</h1>

                <p>
                    <?= e($schoolName) ?> • Teacher Portal
                </p>

            </div>


            <div class="top-user">

                <?php if ($teacherPhoto): ?>

                    <img
                        src="<?= e($teacherPhoto) ?>"
                        alt="Teacher"
                    >

                <?php else: ?>

                    <div class="avatar">
                        <?= e(mb_strtoupper(mb_substr($teacher["teacher_name"], 0, 1))) ?>
                    </div>

                <?php endif; ?>


                <div>

                    <strong>
                        <?= e($teacher["teacher_name"]) ?>
                    </strong>

                    <span>
                        ID: <?= e($teacher["teacher_code"]) ?>
                    </span>

                </div>

            </div>

        </div>


        <!-- =================================================
             HERO
        ================================================== -->

        <section class="hero">

            <div class="hero-content">

                <div class="hero-left">

                    <?php if ($teacherPhoto): ?>

                        <img
                            src="<?= e($teacherPhoto) ?>"
                            class="hero-photo"
                            alt="Teacher"
                        >

                    <?php else: ?>

                        <div class="hero-avatar">
                            👨‍🏫
                        </div>

                    <?php endif; ?>


                    <div>

                        <small>
                            <?= $greetingIcon ?>
                            <?= e($greeting) ?>,
                            Teacher!
                        </small>

                        <h2>
                            <?= e($teacher["teacher_name"]) ?>
                        </h2>

                        <p>
                            <?= e($teacher["designation"] ?: "Teacher") ?>

                            <?php if (!empty($teacher["teacher_subject"])): ?>
                                • <?= e($teacher["teacher_subject"]) ?>
                            <?php endif; ?>
                        </p>

                    </div>

                </div>


                <div class="hero-badge">

                    🎓 Academic Year

                    <strong>
                        <?= e($currentYear["year"] ?? "N/A") ?>
                    </strong>

                </div>

            </div>

        </section>


        <!-- =================================================
             STATISTICS
        ================================================== -->

        <section class="stats">

            <div class="stat">

                <div class="stat-icon">
                    📚
                </div>

                <strong>
                    <?= $totalAssignments ?>
                </strong>

                <span>
                    Active Assignments
                </span>

            </div>


            <div class="stat">

                <div class="stat-icon">
                    🏫
                </div>

                <strong>
                    <?= $totalClasses ?>
                </strong>

                <span>
                    Assigned Classes
                </span>

            </div>


            <div class="stat">

                <div class="stat-icon">
                    📖
                </div>

                <strong>
                    <?= $totalSubjects ?>
                </strong>

                <span>
                    Assigned Subjects
                </span>

            </div>


            <div class="stat">

                <div class="stat-icon">
                    👨‍🎓
                </div>

                <strong>
                    <?= $totalStudents ?>
                </strong>

                <span>
                    Students Under Assignment
                </span>

            </div>

        </section>


        <!-- =================================================
             ASSIGNMENTS
        ================================================== -->

        <div class="section-head">

            <div>

                <h3>
                    🎯 My Teaching Assignments
                </h3>

                <p>
                    আপনার জন্য নির্ধারিত Class, Section ও Subject
                </p>

            </div>

        </div>


        <?php if (!empty($assignments)): ?>

            <div class="assignment-grid">

                <?php foreach ($assignments as $assignment): ?>

                    <div class="assignment">

                        <div class="assignment-top">

                            <div class="class-icon">
                                🎓
                            </div>

                            <span class="assignment-badge">
                                ACTIVE
                            </span>

                        </div>


                        <h4>
                            <?= e($assignment["class_name"]) ?>
                        </h4>


                        <div class="subject">

                            📘
                            <?= e($assignment["subject_name"]) ?>

                            <?php if (!empty($assignment["subject_code"])): ?>

                                <span style="
                                    color:#94a3b8;
                                    font-size:10px;
                                ">
                                    (<?= e($assignment["subject_code"]) ?>)
                                </span>

                            <?php endif; ?>

                        </div>


                        <div class="assignment-meta">

                            <div class="meta">

                                <span>
                                    Section
                                </span>

                                <strong>

                                    <?php if (!empty($assignment["section_name"])): ?>

                                        <?= e($assignment["section_name"]) ?>

                                    <?php else: ?>

                                        All Sections

                                    <?php endif; ?>

                                </strong>

                            </div>


                            <div class="meta">

                                <span>
                                    Academic Year
                                </span>

                                <strong>
                                    <?= e($assignment["year"]) ?>
                                </strong>

                            </div>

                        </div>


                        <div class="assignment-action">
                            ✍️ Marks Entry — Coming Next
                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="empty">

                <div class="empty-icon">
                    📚
                </div>

                <h3>
                    কোনো Assignment পাওয়া যায়নি
                </h3>

                <p style="margin-top:8px;">
                    Admin Panel থেকে এই Teacher-এর জন্য
                    Class / Section / Subject Assignment করুন।
                </p>

            </div>

        <?php endif; ?>


        <!-- =================================================
             FOOTER
        ================================================== -->

        <div class="footer">

            © <?= date("Y") ?>
            <?= e($schoolName) ?>

            <br>

            Teacher Portal • Secure Academic Management System

        </div>

    </main>

</div>

</body>
</html>