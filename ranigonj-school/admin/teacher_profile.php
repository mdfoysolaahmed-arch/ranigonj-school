<?php
session_start();

require_once "../config/database.php";

/* =========================================================
   AUTH
========================================================= */

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$userId = (int)$_SESSION["user_id"];
$role   = $_SESSION["role"] ?? "";

if ($role !== "teacher") {
    header("Location: dashboard.php");
    exit;
}

/* =========================================================
   HELPER
========================================================= */

function e($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}

/* =========================================================
   SCHOOL SETTINGS
========================================================= */

$schoolName = "Ranigonj High School";
$schoolLogo = "";

try {

    $stmt = $pdo->query("
        SELECT setting_key, setting_value
        FROM school_settings
        WHERE setting_key IN (
            'school_name',
            'school_logo'
        )
    ");

    $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    if (!empty($settings["school_name"])) {
        $schoolName = $settings["school_name"];
    }

    if (!empty($settings["school_logo"])) {

        $logo = trim(
            $settings["school_logo"]
        );

        if (
            strpos($logo, "uploads/") === 0
        ) {
            $schoolLogo = "../" . $logo;
        } elseif (
            strpos($logo, "/uploads/") === 0
        ) {
            $schoolLogo = ".." . $logo;
        } elseif (
            preg_match(
                "~^https?://~i",
                $logo
            )
        ) {
            $schoolLogo = $logo;
        } else {
            $schoolLogo =
                "../uploads/settings/" .
                basename($logo);
        }
    }

} catch (Throwable $e) {
    // Default values remain
}

/* =========================================================
   TEACHER PROFILE
========================================================= */

$teacher = null;

try {

    $stmt = $pdo->prepare("
        SELECT
            u.id AS user_id,
            u.name AS account_name,
            u.username,
            u.email AS account_email,
            u.status AS account_status,

            t.id AS teacher_db_id,
            t.teacher_id,
            t.name,
            t.designation,
            t.subject,
            t.phone,
            t.email,
            t.photo,
            t.joining_date,
            t.address,
            t.status AS teacher_status

        FROM users u

        LEFT JOIN teachers t
            ON t.id = u.teacher_id

        WHERE u.id = ?

        LIMIT 1
    ");

    $stmt->execute([
        $userId
    ]);

    $teacher =
        $stmt->fetch(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    $teacher = null;
}

if (!$teacher) {
    die("Teacher profile could not be loaded.");
}

/* =========================================================
   PHOTO
========================================================= */

$teacherPhoto = "";

if (!empty($teacher["photo"])) {

    $photo = trim(
        $teacher["photo"]
    );

    if (
        strpos($photo, "uploads/") === 0
    ) {
        $teacherPhoto = "../" . $photo;
    } elseif (
        strpos($photo, "/uploads/") === 0
    ) {
        $teacherPhoto = ".." . $photo;
    } elseif (
        preg_match(
            "~^https?://~i",
            $photo
        )
    ) {
        $teacherPhoto = $photo;
    } else {
        $teacherPhoto =
            "../uploads/teachers/" .
            basename($photo);
    }
}

/* =========================================================
   ASSIGNMENTS
========================================================= */

$assignments = [];

try {

    $stmt = $pdo->prepare("
        SELECT
            ta.id,
            c.name AS class_name,
            s.name AS subject_name,
            sec.name AS section_name,
            ay.year AS academic_year

        FROM teacher_assignments ta

        INNER JOIN classes c
            ON c.id = ta.class_id

        INNER JOIN subjects s
            ON s.id = ta.subject_id

        LEFT JOIN sections sec
            ON sec.id = ta.section_id

        INNER JOIN academic_years ay
            ON ay.id = ta.academic_year_id

        WHERE ta.teacher_id = ?
          AND ta.status = 'active'

        ORDER BY
            ay.year DESC,
            c.sort_order ASC,
            s.name ASC
    ");

    $stmt->execute([
        $teacher["teacher_db_id"]
    ]);

    $assignments =
        $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    $assignments = [];
}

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
    My Profile | <?= e($schoolName) ?>
</title>

<style>

* {
    box-sizing: border-box;
}

body {

    margin: 0;

    font-family:
        Arial,
        Helvetica,
        sans-serif;

    background:
        linear-gradient(
            135deg,
            #f8fafc,
            #eef2ff
        );

    color: #172033;
}

a {
    text-decoration: none;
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

    align-items: center;

    box-shadow:
        0 8px 30px
        rgba(15,23,42,.15);
}

.brand {

    display: flex;

    align-items: center;

    gap: 12px;
}

.school-logo {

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

    justify-content: center;

    background:
        linear-gradient(
            135deg,
            #4f46e5,
            #7c3aed
        );

    font-size: 20px;

    font-weight: 900;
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

    gap: 8px;
}

.top-btn {

    color: white;

    padding: 9px 13px;

    border-radius: 9px;

    background:
        rgba(255,255,255,.08);

    font-size: 11px;

    font-weight: 800;
}

.top-btn:hover {

    background:
        rgba(255,255,255,.16);
}

/* =========================================================
   PAGE
========================================================= */

.page {

    max-width: 1200px;

    margin: auto;

    padding: 28px;
}

/* =========================================================
   BACK
========================================================= */

.back {

    display: inline-flex;

    margin-bottom: 18px;

    padding: 10px 14px;

    border-radius: 10px;

    background: white;

    color: #334155;

    border:
        1px solid #e2e8f0;

    font-size: 12px;

    font-weight: 800;
}

.back:hover {

    background: #f8fafc;
}

/* =========================================================
   PROFILE HERO
========================================================= */

.profile-hero {

    position: relative;

    overflow: hidden;

    border-radius: 25px;

    padding: 30px;

    margin-bottom: 20px;

    color: white;

    background:
        radial-gradient(
            circle at 85% 15%,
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
        rgba(37,99,235,.18);
}

.profile-main {

    display: flex;

    align-items: center;

    gap: 22px;

    position: relative;

    z-index: 2;
}

.teacher-photo {

    width: 105px;

    height: 105px;

    border-radius: 50%;

    object-fit: cover;

    border:
        4px solid
        rgba(255,255,255,.8);

    background: white;

    box-shadow:
        0 10px 30px
        rgba(0,0,0,.2);
}

.photo-fallback {

    width: 105px;

    height: 105px;

    border-radius: 50%;

    display: flex;

    align-items: center;

    justify-content: center;

    background:
        rgba(255,255,255,.15);

    border:
        4px solid
        rgba(255,255,255,.8);

    font-size: 42px;

    font-weight: 900;
}

.profile-info h2 {

    margin: 0;

    font-size: 29px;
}

.profile-info p {

    margin: 7px 0;

    color: #dbeafe;

    font-size: 13px;
}

.teacher-id {

    display: inline-flex;

    padding: 7px 11px;

    border-radius: 9px;

    background:
        rgba(255,255,255,.12);

    font-size: 10px;

    font-weight: 800;
}

/* =========================================================
   GRID
========================================================= */

.grid {

    display: grid;

    grid-template-columns:
        minmax(0,1fr)
        minmax(300px,.75fr);

    gap: 20px;

    align-items: start;
}

.card {

    background: white;

    border:
        1px solid #e5e7eb;

    border-radius: 20px;

    overflow: hidden;

    box-shadow:
        0 10px 35px
        rgba(15,23,42,.05);

    margin-bottom: 20px;
}

.card-head {

    padding:
        18px 20px;

    border-bottom:
        1px solid #e5e7eb;
}

.card-head h3 {

    margin: 0;

    font-size: 17px;
}

.card-head p {

    margin: 5px 0 0;

    color: #64748b;

    font-size: 10px;
}

.card-body {

    padding: 20px;
}

/* =========================================================
   INFORMATION
========================================================= */

.info-grid {

    display: grid;

    grid-template-columns:
        repeat(2,1fr);

    gap: 12px;
}

.info {

    padding: 14px;

    border-radius: 13px;

    background: #f8fafc;

    border:
        1px solid #e2e8f0;
}

.info small {

    display: block;

    color: #64748b;

    font-size: 9px;

    margin-bottom: 5px;

    text-transform: uppercase;

    letter-spacing: .5px;
}

.info strong {

    display: block;

    color: #0f172a;

    font-size: 12px;

    word-break: break-word;
}

/* =========================================================
   ASSIGNMENTS
========================================================= */

.assignment {

    padding: 13px;

    border-radius: 12px;

    background: #f8fafc;

    border:
        1px solid #e5e7eb;

    margin-bottom: 9px;
}

.assignment:last-child {
    margin-bottom: 0;
}

.assignment strong {

    display: block;

    color: #0f172a;

    font-size: 12px;
}

.assignment span {

    display: block;

    color: #64748b;

    font-size: 10px;

    margin-top: 4px;
}

/* =========================================================
   ACCOUNT
========================================================= */

.account-box {

    padding: 16px;

    border-radius: 14px;

    background:
        linear-gradient(
            135deg,
            #eef2ff,
            #f8fafc
        );

    border:
        1px solid #c7d2fe;
}

.account-row {

    display: flex;

    justify-content:
        space-between;

    gap: 15px;

    padding: 9px 0;

    border-bottom:
        1px solid #e2e8f0;
}

.account-row:last-child {

    border-bottom: 0;
}

.account-row span:first-child {

    color: #64748b;

    font-size: 10px;
}

.account-row span:last-child {

    color: #0f172a;

    font-size: 11px;

    font-weight: 800;

    text-align: right;
}

.status {

    display: inline-flex;

    padding: 5px 8px;

    border-radius: 7px;

    background: #dcfce7;

    color: #166534;

    font-size: 9px;

    font-weight: 800;
}

/* =========================================================
   FOOTER
========================================================= */

.footer {

    text-align: center;

    padding: 20px;

    color: #94a3b8;

    font-size: 10px;
}

/* =========================================================
   RESPONSIVE
========================================================= */

@media (max-width: 850px) {

    .grid {

        grid-template-columns: 1fr;
    }

}

@media (max-width: 650px) {

    .topbar {

        padding: 12px 15px;
    }

    .top-actions {

        display: none;
    }

    .page {

        padding: 15px;
    }

    .profile-main {

        flex-direction: column;

        align-items: flex-start;
    }

    .profile-info h2 {

        font-size: 23px;
    }

    .info-grid {

        grid-template-columns: 1fr;
    }

}

</style>

</head>

<body>

<header class="topbar">

    <div class="brand">

        <?php if ($schoolLogo): ?>

            <img
                src="<?= e($schoolLogo) ?>"
                class="school-logo"
                alt="School Logo"
            >

        <?php else: ?>

            <div class="logo-fallback">
                R
            </div>

        <?php endif; ?>

        <div>

            <h1>
                <?= e($schoolName) ?>
            </h1>

            <p>
                Teacher Management Portal
            </p>

        </div>

    </div>

    <div class="top-actions">

        <a
            href="teacher_dashboard.php"
            class="top-btn"
        >
            🏠 Dashboard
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

<a
    href="teacher_dashboard.php"
    class="back"
>
    ← Back to Dashboard
</a>


<!-- PROFILE HERO -->

<section class="profile-hero">

    <div class="profile-main">

        <?php if ($teacherPhoto): ?>

            <img
                src="<?= e($teacherPhoto) ?>"
                class="teacher-photo"
                alt="Teacher Photo"
                onerror="this.style.display='none';"
            >

        <?php else: ?>

            <div class="photo-fallback">
                👨‍🏫
            </div>

        <?php endif; ?>


        <div class="profile-info">

            <h2>
                <?= e(
                    $teacher["name"]
                    ?: $teacher["account_name"]
                ) ?>
            </h2>

            <p>
                <?= e(
                    $teacher["designation"]
                    ?: "Teacher"
                ) ?>
            </p>

            <span class="teacher-id">
                Teacher ID:
                <?= e(
                    $teacher["teacher_id"]
                    ?: "N/A"
                ) ?>
            </span>

        </div>

    </div>

</section>


<div class="grid">


<!-- =====================================================
     LEFT
===================================================== -->

<div>

    <section class="card">

        <div class="card-head">

            <h3>
                👤 Personal Information
            </h3>

            <p>
                Your teacher profile information
            </p>

        </div>

        <div class="card-body">

            <div class="info-grid">

                <div class="info">

                    <small>
                        Full Name
                    </small>

                    <strong>
                        <?= e(
                            $teacher["name"]
                            ?: $teacher["account_name"]
                        ) ?>
                    </strong>

                </div>


                <div class="info">

                    <small>
                        Teacher ID
                    </small>

                    <strong>
                        <?= e(
                            $teacher["teacher_id"]
                            ?: "N/A"
                        ) ?>
                    </strong>

                </div>


                <div class="info">

                    <small>
                        Designation
                    </small>

                    <strong>
                        <?= e(
                            $teacher["designation"]
                            ?: "N/A"
                        ) ?>
                    </strong>

                </div>


                <div class="info">

                    <small>
                        Subject
                    </small>

                    <strong>
                        <?= e(
                            $teacher["subject"]
                            ?: "N/A"
                        ) ?>
                    </strong>

                </div>


                <div class="info">

                    <small>
                        Phone
                    </small>

                    <strong>
                        <?= e(
                            $teacher["phone"]
                            ?: "N/A"
                        ) ?>
                    </strong>

                </div>


                <div class="info">

                    <small>
                        Email
                    </small>

                    <strong>
                        <?= e(
                            $teacher["email"]
                            ?: $teacher["account_email"]
                            ?: "N/A"
                        ) ?>
                    </strong>

                </div>


                <div class="info">

                    <small>
                        Joining Date
                    </small>

                    <strong>

                        <?php if (
                            !empty(
                                $teacher["joining_date"]
                            )
                        ): ?>

                            <?= e(
                                date(
                                    "d M Y",
                                    strtotime(
                                        $teacher[
                                            "joining_date"
                                        ]
                                    )
                                )
                            ) ?>

                        <?php else: ?>

                            N/A

                        <?php endif; ?>

                    </strong>

                </div>


                <div class="info">

                    <small>
                        Address
                    </small>

                    <strong>
                        <?= e(
                            $teacher["address"]
                            ?: "N/A"
                        ) ?>
                    </strong>

                </div>

            </div>

        </div>

    </section>


    <!-- ASSIGNMENTS -->

    <section class="card">

        <div class="card-head">

            <h3>
                📚 My Assignments
            </h3>

            <p>
                Classes and subjects assigned to you
            </p>

        </div>

        <div class="card-body">

            <?php if ($assignments): ?>

                <?php foreach (
                    $assignments
                    as $assignment
                ): ?>

                    <div class="assignment">

                        <strong>
                            <?= e(
                                $assignment[
                                    "subject_name"
                                ]
                            ) ?>
                        </strong>

                        <span>

                            <?= e(
                                $assignment[
                                    "class_name"
                                ]
                            ) ?>

                            <?php if (
                                !empty(
                                    $assignment[
                                        "section_name"
                                    ]
                                )
                            ): ?>

                                • Section
                                <?= e(
                                    $assignment[
                                        "section_name"
                                    ]
                                ) ?>

                            <?php endif; ?>

                            • Year
                            <?= e(
                                $assignment[
                                    "academic_year"
                                ]
                            ) ?>

                        </span>

                    </div>

                <?php endforeach; ?>

            <?php else: ?>

                <div
                    style="
                        text-align:center;
                        padding:25px;
                        color:#64748b;
                        font-size:12px;
                    "
                >
                    📚 No active assignments found.
                </div>

            <?php endif; ?>

        </div>

    </section>

</div>


<!-- =====================================================
     RIGHT
===================================================== -->

<div>

    <section class="card">

        <div class="card-head">

            <h3>
                🔐 Account Information
            </h3>

            <p>
                Teacher login account
            </p>

        </div>

        <div class="card-body">

            <div class="account-box">

                <div class="account-row">

                    <span>
                        Username
                    </span>

                    <span>
                        <?= e(
                            $teacher["username"]
                        ) ?>
                    </span>

                </div>


                <div class="account-row">

                    <span>
                        Email
                    </span>

                    <span>
                        <?= e(
                            $teacher["account_email"]
                            ?: "N/A"
                        ) ?>
                    </span>

                </div>


                <div class="account-row">

                    <span>
                        Role
                    </span>

                    <span>
                        Teacher
                    </span>

                </div>


                <div class="account-row">

                    <span>
                        Account Status
                    </span>

                    <span>

                        <?php if (
                            $teacher[
                                "account_status"
                            ] === "active"
                        ): ?>

                            <span class="status">
                                ACTIVE
                            </span>

                        <?php else: ?>

                            <span
                                class="status"
                                style="
                                    background:#fee2e2;
                                    color:#991b1b;
                                "
                            >
                                INACTIVE
                            </span>

                        <?php endif; ?>

                    </span>

                </div>

            </div>

        </div>

    </section>


    <section class="card">

        <div class="card-head">

            <h3>
                ⚡ Quick Access
            </h3>

        </div>

        <div class="card-body">

            <div
                style="
                    display:flex;
                    flex-direction:column;
                    gap:9px;
                "
            >

                <a
                    href="teacher_assignments.php"
                    style="
                        padding:12px;
                        border-radius:11px;
                        background:#f8fafc;
                        color:#334155;
                        font-size:11px;
                        font-weight:800;
                        border:1px solid #e2e8f0;
                    "
                >
                    📚 My Assignments
                </a>


                <a
                    href="marks_entry.php"
                    style="
                        padding:12px;
                        border-radius:11px;
                        background:#f8fafc;
                        color:#334155;
                        font-size:11px;
                        font-weight:800;
                        border:1px solid #e2e8f0;
                    "
                >
                    📝 Marks Entry
                </a>


                <a
                    href="teacher_results.php"
                    style="
                        padding:12px;
                        border-radius:11px;
                        background:#f8fafc;
                        color:#334155;
                        font-size:11px;
                        font-weight:800;
                        border:1px solid #e2e8f0;
                    "
                >
                    🏆 My Results
                </a>

            </div>

        </div>

    </section>

</div>

</div>

</main>


<footer class="footer">

    <?= e($schoolName) ?>

    • Teacher Portal

</footer>

</body>

</html>