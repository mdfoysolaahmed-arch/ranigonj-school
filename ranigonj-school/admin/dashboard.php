<?php

session_start();

require_once "../config/database.php";

/*
|--------------------------------------------------------------------------
| Ranigonj High School
| Admin Dashboard
|--------------------------------------------------------------------------
*/

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$userId = (int)($_SESSION["user_id"] ?? 0);
$role   = $_SESSION["role"] ?? "";

/*
|--------------------------------------------------------------------------
| Teacher হলে Teacher Dashboard
|--------------------------------------------------------------------------
*/

if ($role === "teacher") {
    header("Location: teacher_dashboard.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| Only Admin Roles
|--------------------------------------------------------------------------
*/

if (!in_array(
    $role,
    [
        "super_admin",
        "exam_admin",
        "content_editor"
    ],
    true
)) {
    header("Location: login.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| Escape Function
|--------------------------------------------------------------------------
*/

function e($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}

/*
|--------------------------------------------------------------------------
| School Settings
|--------------------------------------------------------------------------
*/

$schoolName = "Ranigonj High School";
$schoolLogo = "";

try {

    $stmt = $pdo->query("
        SELECT
            setting_key,
            setting_value
        FROM school_settings
        WHERE setting_key IN (
            'school_name',
            'school_logo'
        )
    ");

    $settings = $stmt->fetchAll(
        PDO::FETCH_KEY_PAIR
    );

    if (!empty($settings["school_name"])) {

        $schoolName =
            $settings["school_name"];

    }

    if (!empty($settings["school_logo"])) {

        $storedLogo =
            trim(
                $settings["school_logo"]
            );

        if (
            preg_match(
                '~^https?://~i',
                $storedLogo
            )
        ) {

            $schoolLogo =
                $storedLogo;

        } elseif (
            strpos(
                $storedLogo,
                "uploads/"
            ) === 0
        ) {

            $schoolLogo =
                "../" .
                $storedLogo;

        } elseif (
            strpos(
                $storedLogo,
                "/uploads/"
            ) === 0
        ) {

            $schoolLogo =
                ".." .
                $storedLogo;

        } else {

            $schoolLogo =
                "../uploads/settings/" .
                basename($storedLogo);

        }

    }

} catch (Throwable $e) {

    // Keep default settings

}

/*
|--------------------------------------------------------------------------
| Statistics
|--------------------------------------------------------------------------
*/

$stats = [

    "students" => 0,

    "teachers" => 0,

    "notices" => 0,

    "news" => 0,

    "exams" => 0,

    "results" => 0,

    "gallery" => 0,

    "routines" => 0

];

/*
|--------------------------------------------------------------------------
| Students
|--------------------------------------------------------------------------
*/

try {

    $stats["students"] =
        (int)$pdo->query("
            SELECT COUNT(*)
            FROM students
            WHERE status = 'active'
        ")->fetchColumn();

} catch (Throwable $e) {}

/*
|--------------------------------------------------------------------------
| Teachers
|--------------------------------------------------------------------------
*/

try {

    $stats["teachers"] =
        (int)$pdo->query("
            SELECT COUNT(*)
            FROM teachers
            WHERE status = 'active'
        ")->fetchColumn();

} catch (Throwable $e) {}

/*
|--------------------------------------------------------------------------
| Notices
|--------------------------------------------------------------------------
*/

try {

    $stats["notices"] =
        (int)$pdo->query("
            SELECT COUNT(*)
            FROM notices
            WHERE status = 'published'
        ")->fetchColumn();

} catch (Throwable $e) {}

/*
|--------------------------------------------------------------------------
| News
|--------------------------------------------------------------------------
*/

try {

    $stats["news"] =
        (int)$pdo->query("
            SELECT COUNT(*)
            FROM news
            WHERE status = 'published'
        ")->fetchColumn();

} catch (Throwable $e) {}

/*
|--------------------------------------------------------------------------
| Exams
|--------------------------------------------------------------------------
*/

try {

    $stats["exams"] =
        (int)$pdo->query("
            SELECT COUNT(*)
            FROM exams
            WHERE status <> 'cancelled'
        ")->fetchColumn();

} catch (Throwable $e) {}

/*
|--------------------------------------------------------------------------
| Results
|--------------------------------------------------------------------------
*/

try {

    $stats["results"] =
        (int)$pdo->query("
            SELECT COUNT(*)
            FROM results
        ")->fetchColumn();

} catch (Throwable $e) {}

/*
|--------------------------------------------------------------------------
| Gallery
|--------------------------------------------------------------------------
*/

try {

    $stats["gallery"] =
        (int)$pdo->query("
            SELECT COUNT(*)
            FROM gallery_albums
            WHERE status = 'published'
        ")->fetchColumn();

} catch (Throwable $e) {}

/*
|--------------------------------------------------------------------------
| Routines
|--------------------------------------------------------------------------
*/

try {

    $stats["routines"] =
        (int)$pdo->query("
            SELECT COUNT(*)
            FROM routines
            WHERE status = 'active'
        ")->fetchColumn();

} catch (Throwable $e) {}

/*
|--------------------------------------------------------------------------
| Recent Exams
|--------------------------------------------------------------------------
*/

$recentExams = [];

try {

    $stmt = $pdo->query("
        SELECT
            e.id,
            e.name,
            e.exam_type,
            e.start_date,
            e.end_date,
            e.status,
            e.result_published,

            c.name AS class_name,

            ay.year AS academic_year

        FROM exams e

        INNER JOIN classes c
            ON c.id = e.class_id

        INNER JOIN academic_years ay
            ON ay.id = e.academic_year_id

        WHERE e.status <> 'cancelled'

        ORDER BY
            e.start_date DESC,
            e.id DESC

        LIMIT 6
    ");

    $recentExams =
        $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

} catch (Throwable $e) {}

/*
|--------------------------------------------------------------------------
| Recent Notices
|--------------------------------------------------------------------------
*/

$recentNotices = [];

try {

    $stmt = $pdo->query("
        SELECT
            id,
            title,
            publish_date,
            is_important

        FROM notices

        WHERE status = 'published'

        ORDER BY
            publish_date DESC,
            id DESC

        LIMIT 5
    ");

    $recentNotices =
        $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

} catch (Throwable $e) {}

?>
<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>
    Dashboard |
    <?php echo e($schoolName); ?>
</title>

<style>

/* =========================================================
   GLOBAL
========================================================= */

* {
    box-sizing: border-box;
}

body {

    margin: 0;

    font-family:
        "Segoe UI",
        Arial,
        sans-serif;

    background:
        linear-gradient(
            135deg,
            #f8fafc,
            #eef2ff,
            #f8fafc
        );

    color: #172033;

}

a {
    text-decoration: none;
}

button {
    font-family: inherit;
}


/* =========================================================
   TOPBAR
========================================================= */

.topbar {

    position: sticky;

    top: 0;

    z-index: 100;

    background:
        rgba(15, 23, 42, .97);

    color: white;

    padding:
        13px 28px;

    display: flex;

    justify-content:
        space-between;

    align-items:
        center;

    box-shadow:
        0 8px 30px
        rgba(15, 23, 42, .16);

}

.brand {

    display: flex;

    align-items:
        center;

    gap: 12px;

}

.logo {

    width: 45px;

    height: 45px;

    object-fit: cover;

    border-radius: 12px;

    background: white;

    padding: 3px;

}

.logo-fallback {

    width: 45px;

    height: 45px;

    border-radius: 12px;

    display: flex;

    align-items: center;

    justify-content:
        center;

    font-weight: 900;

    font-size: 20px;

    background:
        linear-gradient(
            135deg,
            #4f46e5,
            #7c3aed
        );

}

.brand h1 {

    margin: 0;

    font-size: 16px;

}

.brand p {

    margin: 3px 0 0;

    color: #94a3b8;

    font-size: 10px;

}

.top-actions {

    display: flex;

    align-items:
        center;

    gap: 8px;

}

.top-btn {

    color: white;

    padding:
        9px 13px;

    border-radius: 9px;

    background:
        rgba(255,255,255,.08);

    font-size: 11px;

    font-weight: 800;

}

.top-btn:hover {

    background:
        rgba(255,255,255,.15);

}


/* =========================================================
   PAGE
========================================================= */

.page {

    max-width: 1500px;

    margin: auto;

    padding: 27px;

}


/* =========================================================
   HERO
========================================================= */

.hero {

    position: relative;

    overflow: hidden;

    padding: 30px;

    border-radius: 25px;

    margin-bottom: 22px;

    color: white;

    background:

        radial-gradient(
            circle at 85% 20%,
            rgba(255,255,255,.18),
            transparent 30%
        ),

        linear-gradient(
            135deg,
            #312e81,
            #2563eb,
            #0f766e
        );

    box-shadow:
        0 20px 50px
        rgba(37, 99, 235, .18);

}

.hero-content {

    position: relative;

    z-index: 2;

    display: flex;

    align-items:
        center;

    justify-content:
        space-between;

    gap: 20px;

}

.hero h2 {

    margin: 0;

    font-size: 30px;

}

.hero p {

    margin: 8px 0 0;

    color: #dbeafe;

    font-size: 13px;

}

.user-badge {

    padding:
        12px 17px;

    border-radius: 14px;

    background:
        rgba(255,255,255,.12);

    border:
        1px solid
        rgba(255,255,255,.16);

    font-size: 11px;

    font-weight: 800;

}


/* =========================================================
   STATS
========================================================= */

.stats {

    display: grid;

    grid-template-columns:
        repeat(4, 1fr);

    gap: 15px;

    margin-bottom: 22px;

}

.stat {

    background: white;

    border:
        1px solid #e5e7eb;

    border-radius: 19px;

    padding: 19px;

    box-shadow:
        0 10px 30px
        rgba(15, 23, 42, .05);

    transition: .2s;

}

.stat:hover {

    transform:
        translateY(-2px);

    box-shadow:
        0 15px 35px
        rgba(15, 23, 42, .08);

}

.stat-icon {

    font-size: 24px;

    margin-bottom: 8px;

}

.stat small {

    display: block;

    color: #64748b;

    font-size: 11px;

    margin-bottom: 3px;

}

.stat strong {

    font-size: 26px;

    color: #0f172a;

}


/* =========================================================
   MAIN LAYOUT
========================================================= */

.dashboard-grid {

    display: grid;

    grid-template-columns:
        minmax(0, 1.5fr)
        minmax(320px, .8fr);

    gap: 20px;

    align-items:
        start;

}


/* =========================================================
   CARD
========================================================= */

.card {

    background: white;

    border:
        1px solid #e5e7eb;

    border-radius: 21px;

    overflow: hidden;

    box-shadow:
        0 10px 35px
        rgba(15,23,42,.05);

    margin-bottom: 20px;

}

.card-head {

    padding:
        19px 20px;

    border-bottom:
        1px solid #e5e7eb;

    display: flex;

    justify-content:
        space-between;

    align-items:
        center;

    gap: 10px;

}

.card-head h3 {

    margin: 0;

    font-size: 17px;

}

.card-head p {

    margin:
        5px 0 0;

    color: #64748b;

    font-size: 10px;

}

.card-body {

    padding: 20px;

}


/* =========================================================
   QUICK ACTIONS
========================================================= */

.quick-grid {

    display: grid;

    grid-template-columns:
        repeat(3, 1fr);

    gap: 12px;

}

.quick {

    padding: 17px;

    border-radius: 15px;

    border:
        1px solid #e5e7eb;

    background: #fafafa;

    transition: .2s;

}

.quick:hover {

    transform:
        translateY(-2px);

    background: #f8faff;

    border-color:
        #c7d2fe;

    box-shadow:
        0 10px 25px
        rgba(79,70,229,.08);

}

.quick-icon {

    font-size: 24px;

    margin-bottom: 9px;

}

.quick strong {

    display: block;

    color: #0f172a;

    font-size: 12px;

}

.quick span {

    display: block;

    color: #64748b;

    font-size: 10px;

    margin-top: 4px;

    line-height: 1.4;

}


/* =========================================================
   EXAM LIST
========================================================= */

.exam-list {

    display: flex;

    flex-direction:
        column;

}

.exam-item {

    padding:
        15px 20px;

    border-bottom:
        1px solid #f1f5f9;

    display: flex;

    justify-content:
        space-between;

    align-items:
        center;

    gap: 15px;

}

.exam-item:last-child {

    border-bottom: 0;

}

.exam-item:hover {

    background:
        #fafaff;

}

.exam-title {

    font-weight: 850;

    font-size: 12px;

    color: #0f172a;

}

.exam-meta {

    margin-top: 5px;

    color: #64748b;

    font-size: 10px;

}

.exam-right {

    text-align: right;

    white-space:
        nowrap;

}


/* =========================================================
   BADGES
========================================================= */

.badge {

    display: inline-flex;

    padding:
        5px 8px;

    border-radius: 8px;

    font-size: 9px;

    font-weight: 800;

}

.badge-active {

    background: #ecfdf5;

    color: #047857;

}

.badge-draft {

    background: #f1f5f9;

    color: #475569;

}

.badge-completed {

    background: #eff6ff;

    color: #1d4ed8;

}

.badge-published {

    background: #ecfdf5;

    color: #047857;

}

.badge-unpublished {

    background: #fef3c7;

    color: #92400e;

}


/* =========================================================
   NOTICE
========================================================= */

.notice-list {

    display: flex;

    flex-direction:
        column;

}

.notice-item {

    padding:
        14px 20px;

    border-bottom:
        1px solid #f1f5f9;

}

.notice-item:last-child {

    border-bottom: 0;

}

.notice-item:hover {

    background:
        #fafaff;

}

.notice-title {

    color: #0f172a;

    font-weight: 800;

    font-size: 12px;

    line-height: 1.5;

}

.notice-date {

    margin-top: 4px;

    color: #94a3b8;

    font-size: 10px;

}


/* =========================================================
   EMPTY
========================================================= */

.empty {

    text-align: center;

    padding:
        35px 20px;

    color: #64748b;

    font-size: 12px;

}


/* =========================================================
   FOOTER
========================================================= */

.footer {

    text-align: center;

    padding: 22px;

    color: #94a3b8;

    font-size: 10px;

}


/* =========================================================
   RESPONSIVE
========================================================= */

@media (max-width: 1100px) {

    .stats {

        grid-template-columns:
            repeat(2, 1fr);

    }

    .dashboard-grid {

        grid-template-columns: 1fr;

    }

}

@media (max-width: 750px) {

    .topbar {

        padding:
            12px 15px;

    }

    .top-actions {

        display: none;

    }

    .page {

        padding: 15px;

    }

    .hero {

        padding: 22px;

    }

    .hero-content {

        flex-direction:
            column;

        align-items:
            flex-start;

    }

    .hero h2 {

        font-size: 24px;

    }

    .quick-grid {

        grid-template-columns:
            repeat(2, 1fr);

    }

}

@media (max-width: 500px) {

    .stats {

        grid-template-columns:
            1fr 1fr;

    }

    .quick-grid {

        grid-template-columns: 1fr;

    }

    .exam-item {

        align-items:
            flex-start;

        flex-direction:
            column;

    }

    .exam-right {

        text-align: left;

    }

}

</style>

</head>


<body>


<!-- ======================================================
     TOPBAR
====================================================== -->

<header class="topbar">

    <div class="brand">

        <?php if ($schoolLogo): ?>

            <img
                src="<?php echo e($schoolLogo); ?>"
                class="logo"
                alt="School Logo"
                onerror="this.style.display='none';"
            >

        <?php else: ?>

            <div class="logo-fallback">
                R
            </div>

        <?php endif; ?>


        <div>

            <h1>
                <?php echo e($schoolName); ?>
            </h1>

            <p>
                School Management System
            </p>

        </div>

    </div>


    <div class="top-actions">

        <a
            href="../index.php"
            class="top-btn"
            target="_blank"
        >
            🌐 Website
        </a>

        <a
            href="logout.php"
            class="top-btn"
        >
            🚪 Logout
        </a>

    </div>

</header>


<main class="page">


<!-- ======================================================
     HERO
====================================================== -->

<section class="hero">

    <div class="hero-content">

        <div>

            <h2>
                👋 Welcome to Dashboard
            </h2>

            <p>
                Manage students, teachers, examinations,
                results, promotions, notices and school
                content from one place.
            </p>

        </div>


        <div class="user-badge">

            <?php

            echo e(
                ucwords(
                    str_replace(
                        "_",
                        " ",
                        $role
                    )
                )
            );

            ?>

        </div>

    </div>

</section>


<!-- ======================================================
     STATISTICS
====================================================== -->

<section class="stats">


    <div class="stat">

        <div class="stat-icon">
            👨‍🎓
        </div>

        <small>
            Active Students
        </small>

        <strong>
            <?php
            echo number_format(
                $stats["students"]
            );
            ?>
        </strong>

    </div>


    <div class="stat">

        <div class="stat-icon">
            👨‍🏫
        </div>

        <small>
            Active Teachers
        </small>

        <strong>
            <?php
            echo number_format(
                $stats["teachers"]
            );
            ?>
        </strong>

    </div>


    <div class="stat">

        <div class="stat-icon">
            📝
        </div>

        <small>
            Exams
        </small>

        <strong>
            <?php
            echo number_format(
                $stats["exams"]
            );
            ?>
        </strong>

    </div>


    <div class="stat">

        <div class="stat-icon">
            🏆
        </div>

        <small>
            Results
        </small>

        <strong>
            <?php
            echo number_format(
                $stats["results"]
            );
            ?>
        </strong>

    </div>

</section>


<!-- ======================================================
     MAIN GRID
====================================================== -->

<div class="dashboard-grid">


<!-- ======================================================
     LEFT COLUMN
====================================================== -->

<div>


<!-- ======================================================
     QUICK ACTIONS
====================================================== -->

<section class="card">

    <div class="card-head">

        <div>

            <h3>
                ⚡ Quick Actions
            </h3>

            <p>
                Frequently used management sections
            </p>

        </div>

    </div>


    <div class="card-body">

        <div class="quick-grid">


            <!-- Students -->

            <a
                href="students.php"
                class="quick"
            >

                <div class="quick-icon">
                    👨‍🎓
                </div>

                <strong>
                    Students
                </strong>

                <span>
                    Manage student information
                </span>

            </a>


            <!-- Teachers -->

            <a
                href="teachers.php"
                class="quick"
            >

                <div class="quick-icon">
                    👨‍🏫
                </div>

                <strong>
                    Teachers
                </strong>

                <span>
                    Manage teacher profiles
                </span>

            </a>


            <!-- Exam Management -->

            <a
                href="exam.php"
                class="quick"
            >

                <div class="quick-icon">
                    📝
                </div>

                <strong>
                    Exam Management
                </strong>

                <span>
                    Create and manage examinations
                </span>

            </a>


            <!-- Exam Subjects -->

            <a
                href="exam_subjects.php"
                class="quick"
            >

                <div class="quick-icon">
                    📚
                </div>

                <strong>
                    Exam Subjects
                </strong>

                <span>
                    Configure subjects and marks
                </span>

            </a>


            <!-- Result Management -->

            <a
                href="result_generate.php"
                class="quick"
            >

                <div class="quick-icon">
                    🏆
                </div>

                <strong>
                    Result Management
                </strong>

                <span>
                    Generate GPA, grade and merit
                </span>

            </a>


            <!-- Promotion Management -->

            <a
                href="promotions.php"
                class="quick"
            >

                <div class="quick-icon">
                    🎓
                </div>

                <strong>
                    Promotion Management
                </strong>

                <span>
                    Promote students to next class
                </span>

            </a>


            <!-- Academic Year -->

            <a
                href="academic_years.php"
                class="quick"
            >

                <div class="quick-icon">
                    📅
                </div>

                <strong>
                    Academic Years
                </strong>

                <span>
                    Manage academic years
                </span>

            </a>


            <!-- Notices -->

            <a
                href="notices.php"
                class="quick"
            >

                <div class="quick-icon">
                    📢
                </div>

                <strong>
                    Notices
                </strong>

                <span>
                    Publish school notices
                </span>

            </a>


            <!-- News -->

            <a
                href="news.php"
                class="quick"
            >

                <div class="quick-icon">
                    📰
                </div>

                <strong>
                    News & Events
                </strong>

                <span>
                    Manage school news
                </span>

            </a>


            <!-- Routine -->

            <a
                href="routines.php"
                class="quick"
            >

                <div class="quick-icon">
                    🗓️
                </div>

                <strong>
                    Routine
                </strong>

                <span>
                    Manage class routines
                </span>

            </a>


            <!-- Gallery -->

            <a
                href="gallery_albums.php"
                class="quick"
            >

                <div class="quick-icon">
                    🖼️
                </div>

                <strong>
                    Gallery
                </strong>

                <span>
                    Manage albums and photos
                </span>

            </a>


            <!-- Teacher Assignments -->

            <a
                href="teacher_assignments.php"
                class="quick"
            >

                <div class="quick-icon">
                    👨‍🏫
                </div>

                <strong>
                    Teacher Assignments
                </strong>

                <span>
                    Assign teachers to classes
                </span>

            </a>


            <!-- Teacher Accounts -->

            <?php
            if ($role === "super_admin"):
            ?>

                <a
                    href="teacher_users.php"
                    class="quick"
                >

                    <div class="quick-icon">
                        🔐
                    </div>

                    <strong>
                        Teacher Accounts
                    </strong>

                    <span>
                        Manage teacher login accounts
                    </span>

                </a>

            <?php endif; ?>


            <!-- Principal -->

            <?php
            if ($role === "super_admin"):
            ?>

                <a
                    href="principal.php"
                    class="quick"
                >

                    <div class="quick-icon">
                        👤
                    </div>

                    <strong>
                        Principal Management
                    </strong>

                    <span>
                        Manage principal information
                    </span>

                </a>

            <?php endif; ?>


            <!-- School Settings -->

            <?php
            if ($role === "super_admin"):
            ?>

                <a
                    href="school_settings.php"
                    class="quick"
                >

                    <div class="quick-icon">
                        ⚙️
                    </div>

                    <strong>
                        School Settings
                    </strong>

                    <span>
                        Logo, phone, email and website
                    </span>

                </a>

            <?php endif; ?>


        </div>

    </div>

</section>


<!-- ======================================================
     RECENT EXAMS
====================================================== -->

<section class="card">

    <div class="card-head">

        <div>

            <h3>
                📝 Recent Exams
            </h3>

            <p>
                Latest examinations in the system
            </p>

        </div>


        <a
            href="exam.php"
            style="
                color:#4f46e5;
                font-size:11px;
                font-weight:800;
            "
        >
            View All →
        </a>

    </div>


    <?php if ($recentExams): ?>

        <div class="exam-list">

            <?php
            foreach (
                $recentExams
                as $exam
            ):
            ?>

                <div class="exam-item">

                    <div>

                        <div class="exam-title">

                            <?php
                            echo e(
                                $exam["name"]
                            );
                            ?>

                        </div>


                        <div class="exam-meta">

                            <?php
                            echo e(
                                $exam["class_name"]
                            );
                            ?>

                            •

                            <?php
                            echo e(
                                $exam["academic_year"]
                            );
                            ?>

                            •

                            <?php
                            echo e(
                                date(
                                    "d M Y",
                                    strtotime(
                                        $exam["start_date"]
                                    )
                                )
                            );
                            ?>

                        </div>

                    </div>


                    <div class="exam-right">

                        <?php

                        $statusClass =
                            "badge-" .
                            $exam["status"];

                        ?>

                        <span
                            class="
                                badge
                                <?php
                                echo e(
                                    $statusClass
                                );
                                ?>
                            "
                        >

                            <?php
                            echo e(
                                ucfirst(
                                    $exam["status"]
                                )
                            );
                            ?>

                        </span>


                        <br>


                        <?php
                        if (
                            !empty(
                                $exam[
                                    "result_published"
                                ]
                            )
                        ):
                        ?>

                            <span
                                class="
                                    badge
                                    badge-published
                                "
                                style="
                                    margin-top:5px;
                                "
                            >
                                ✓ Published
                            </span>

                        <?php else: ?>

                            <span
                                class="
                                    badge
                                    badge-unpublished
                                "
                                style="
                                    margin-top:5px;
                                "
                            >
                                Not Published
                            </span>

                        <?php endif; ?>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <div class="empty">

            📝

            <br><br>

            No exams found.

            <br><br>

            <a
                href="exam.php"
                style="
                    color:#4f46e5;
                    font-weight:800;
                "
            >
                Create an exam
            </a>

        </div>

    <?php endif; ?>

</section>


</div>


<!-- ======================================================
     RIGHT COLUMN
====================================================== -->

<div>


<!-- ======================================================
     SYSTEM OVERVIEW
====================================================== -->

<section class="card">

    <div class="card-head">

        <div>

            <h3>
                📊 System Overview
            </h3>

            <p>
                Current school management data
            </p>

        </div>

    </div>


    <div class="card-body">

        <div
            style="
                display:grid;
                grid-template-columns:1fr 1fr;
                gap:10px;
            "
        >


            <!-- Notices -->

            <div
                style="
                    padding:13px;
                    border-radius:12px;
                    background:#f8fafc;
                "
            >

                <small
                    style="
                        color:#64748b;
                        font-size:10px;
                    "
                >
                    Notices
                </small>

                <strong
                    style="
                        display:block;
                        margin-top:4px;
                        font-size:20px;
                    "
                >

                    <?php
                    echo number_format(
                        $stats["notices"]
                    );
                    ?>

                </strong>

            </div>


            <!-- News -->

            <div
                style="
                    padding:13px;
                    border-radius:12px;
                    background:#f8fafc;
                "
            >

                <small
                    style="
                        color:#64748b;
                        font-size:10px;
                    "
                >
                    News
                </small>

                <strong
                    style="
                        display:block;
                        margin-top:4px;
                        font-size:20px;
                    "
                >

                    <?php
                    echo number_format(
                        $stats["news"]
                    );
                    ?>

                </strong>

            </div>


            <!-- Gallery -->

            <div
                style="
                    padding:13px;
                    border-radius:12px;
                    background:#f8fafc;
                "
            >

                <small
                    style="
                        color:#64748b;
                        font-size:10px;
                    "
                >
                    Gallery Albums
                </small>

                <strong
                    style="
                        display:block;
                        margin-top:4px;
                        font-size:20px;
                    "
                >

                    <?php
                    echo number_format(
                        $stats["gallery"]
                    );
                    ?>

                </strong>

            </div>


            <!-- Routines -->

            <div
                style="
                    padding:13px;
                    border-radius:12px;
                    background:#f8fafc;
                "
            >

                <small
                    style="
                        color:#64748b;
                        font-size:10px;
                    "
                >
                    Active Routines
                </small>

                <strong
                    style="
                        display:block;
                        margin-top:4px;
                        font-size:20px;
                    "
                >

                    <?php
                    echo number_format(
                        $stats["routines"]
                    );
                    ?>

                </strong>

            </div>


        </div>

    </div>

</section>


<!-- ======================================================
     RECENT NOTICES
====================================================== -->

<section class="card">

    <div class="card-head">

        <div>

            <h3>
                📢 Recent Notices
            </h3>

            <p>
                Latest published notices
            </p>

        </div>


        <a
            href="notices.php"
            style="
                color:#4f46e5;
                font-size:11px;
                font-weight:800;
            "
        >
            View All →
        </a>

    </div>


    <?php if ($recentNotices): ?>

        <div class="notice-list">

            <?php
            foreach (
                $recentNotices
                as $notice
            ):
            ?>

                <div class="notice-item">

                    <div class="notice-title">

                        <?php
                        echo e(
                            $notice["title"]
                        );
                        ?>


                        <?php
                        if (
                            !empty(
                                $notice[
                                    "is_important"
                                ]
                            )
                        ):
                        ?>

                            <span
                                style="
                                    display:inline-flex;
                                    padding:3px 6px;
                                    margin-left:5px;
                                    border-radius:6px;
                                    background:#fef2f2;
                                    color:#b91c1c;
                                    font-size:8px;
                                "
                            >
                                IMPORTANT
                            </span>

                        <?php endif; ?>

                    </div>


                    <div class="notice-date">

                        📅

                        <?php
                        echo e(
                            date(
                                "d M Y",
                                strtotime(
                                    $notice[
                                        "publish_date"
                                    ]
                                )
                            )
                        );
                        ?>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <div class="empty">

            📢

            <br><br>

            No published notices found.

        </div>

    <?php endif; ?>

</section>


<!-- ======================================================
     IMPORTANT LINKS
====================================================== -->

<section class="card">

    <div class="card-head">

        <div>

            <h3>
                🔗 Important Links
            </h3>

            <p>
                Frequently used school controls
            </p>

        </div>

    </div>


    <div class="card-body">

        <div
            style="
                display:flex;
                flex-direction:column;
                gap:8px;
            "
        >


            <!-- Principal -->

            <a
                href="principal.php"
                style="
                    padding:11px;
                    border-radius:10px;
                    background:#f8fafc;
                    color:#334155;
                    font-size:11px;
                    font-weight:800;
                "
            >
                👤 Principal Management
            </a>


            <!-- Academic Years -->

            <a
                href="academic_years.php"
                style="
                    padding:11px;
                    border-radius:10px;
                    background:#f8fafc;
                    color:#334155;
                    font-size:11px;
                    font-weight:800;
                "
            >
                📅 Academic Year Management
            </a>


            <!-- Promotions -->

            <a
                href="promotions.php"
                style="
                    padding:11px;
                    border-radius:10px;
                    background:#f8fafc;
                    color:#334155;
                    font-size:11px;
                    font-weight:800;
                "
            >
                🎓 Promotion Management
            </a>


            <!-- Promotion History -->

            <a
                href="promotion_history.php"
                style="
                    padding:11px;
                    border-radius:10px;
                    background:#f8fafc;
                    color:#334155;
                    font-size:11px;
                    font-weight:800;
                "
            >
                📜 Promotion History
            </a>


            <!-- Promotion PDF -->

            <a
                href="promotion_pdf.php"
                style="
                    padding:11px;
                    border-radius:10px;
                    background:#f8fafc;
                    color:#334155;
                    font-size:11px;
                    font-weight:800;
                "
                target="_blank"
            >
                📄 Promotion PDF
            </a>


            <!-- School Settings -->

            <a
                href="school_settings.php"
                style="
                    padding:11px;
                    border-radius:10px;
                    background:#f8fafc;
                    color:#334155;
                    font-size:11px;
                    font-weight:800;
                "
            >
                ⚙️ School Settings
            </a>


            <!-- Public Website -->

            <a
                href="../index.php"
                target="_blank"
                style="
                    padding:11px;
                    border-radius:10px;
                    background:#f8fafc;
                    color:#334155;
                    font-size:11px;
                    font-weight:800;
                "
            >
                🌐 View Public Website
            </a>


        </div>

    </div>

</section>


</div>

</div>


<!-- ======================================================
     FOOTER
====================================================== -->

<footer class="footer">

    <?php
    echo e($schoolName);
    ?>

    • Admin Management System

</footer>


</main>


</body>

</html>