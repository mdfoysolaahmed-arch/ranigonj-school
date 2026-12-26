<?php

require_once "../config/database.php";

/* =========================================================
   GET STUDENT ID
========================================================= */

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: students.php");
    exit;
}

$id = (int) $_GET['id'];


/* =========================================================
   GET STUDENT
========================================================= */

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


/* =========================================================
   HELPER
========================================================= */

function e($value)
{
    return htmlspecialchars(
        $value ?? '',
        ENT_QUOTES,
        'UTF-8'
    );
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
    <?= e($student['name']) ?> | Student Profile
</title>


<style>

/* =========================================================
   RESET
========================================================= */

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

    background:
        linear-gradient(
            135deg,
            #eef7f3,
            #f8fbfa
        );

    color: #1c2c26;

    min-height: 100vh;

    padding: 30px 15px;
}


/* =========================================================
   CONTAINER
========================================================= */

.container {

    width: min(900px, 100%);

    margin: auto;
}


/* =========================================================
   TOP BAR
========================================================= */

.top-bar {

    display: flex;

    align-items: center;

    justify-content: space-between;

    gap: 10px;

    margin-bottom: 18px;
}

.page-title h1 {

    font-size: 24px;

    color: #063d2c;
}

.page-title p {

    margin-top: 3px;

    color: #7a8782;

    font-size: 12px;
}


/* =========================================================
   BUTTONS
========================================================= */

.actions {

    display: flex;

    gap: 8px;

    flex-wrap: wrap;
}

.btn {

    display: inline-flex;

    align-items: center;

    justify-content: center;

    padding: 10px 15px;

    border-radius: 9px;

    text-decoration: none;

    font-size: 12px;

    font-weight: 700;

    transition: .2s ease;
}

.back-btn {

    background: white;

    color: #40504a;

    border: 1px solid #dce7e2;
}

.edit-btn {

    background:
        linear-gradient(
            135deg,
            #087f5b,
            #0a9b70
        );

    color: white;
}

.btn:hover {

    transform: translateY(-2px);
}


/* =========================================================
   PROFILE CARD
========================================================= */

.profile-card {

    background: white;

    border-radius: 20px;

    overflow: hidden;

    border: 1px solid #e1ebe6;

    box-shadow:
        0 15px 45px rgba(0,0,0,.08);
}


/* =========================================================
   PROFILE HEADER
========================================================= */

.profile-header {

    position: relative;

    padding: 35px;

    background:
        radial-gradient(
            circle at 85% 20%,
            rgba(255,255,255,.15),
            transparent 30%
        ),
        linear-gradient(
            135deg,
            #063d2c,
            #087f5b,
            #0a9b70
        );

    color: white;

    display: flex;

    align-items: center;

    gap: 25px;
}


/* Decorative circle */

.profile-header::after {

    content: "";

    position: absolute;

    width: 220px;
    height: 220px;

    border: 1px solid rgba(255,255,255,.08);

    border-radius: 50%;

    right: -80px;

    top: -100px;
}


/* =========================================================
   PHOTO
========================================================= */

.student-photo {

    position: relative;

    z-index: 2;

    flex-shrink: 0;

    width: 125px;
    height: 145px;

    padding: 5px;

    background: rgba(255,255,255,.15);

    border: 1px solid rgba(255,255,255,.4);

    border-radius: 14px;
}

.student-photo img {

    width: 100%;
    height: 100%;

    object-fit: cover;

    border-radius: 10px;

    background: white;
}

.no-photo {

    width: 100%;
    height: 100%;

    display: flex;

    align-items: center;

    justify-content: center;

    text-align: center;

    color: #087f5b;

    background: white;

    border-radius: 10px;

    font-size: 13px;

    font-weight: 700;
}


/* =========================================================
   PROFILE NAME
========================================================= */

.profile-info {

    position: relative;

    z-index: 2;
}

.profile-info .label {

    display: inline-block;

    padding: 4px 10px;

    margin-bottom: 7px;

    border-radius: 20px;

    background: rgba(255,255,255,.12);

    border: 1px solid rgba(255,255,255,.2);

    font-size: 9px;

    letter-spacing: 1px;
}

.profile-info h2 {

    font-size: 28px;

    line-height: 1.3;

    margin-bottom: 7px;
}

.profile-info p {

    font-size: 12px;

    opacity: .78;
}

.student-id {

    display: inline-block;

    margin-top: 12px;

    padding: 6px 12px;

    border-radius: 7px;

    background: rgba(0,0,0,.15);

    font-size: 11px;

    font-weight: 700;
}


/* =========================================================
   STATUS
========================================================= */

.status {

    display: inline-block;

    margin-top: 10px;

    padding: 5px 11px;

    border-radius: 20px;

    font-size: 10px;

    font-weight: 700;
}

.status-active {

    background: #d9f7e8;

    color: #087f5b;
}

.status-inactive {

    background: #ffe4e4;

    color: #c62828;
}


/* =========================================================
   CONTENT
========================================================= */

.profile-content {

    padding: 30px;
}


/* =========================================================
   SECTION TITLE
========================================================= */

.section-title {

    display: flex;

    align-items: center;

    gap: 10px;

    margin-bottom: 17px;
}

.section-title-icon {

    width: 38px;
    height: 38px;

    display: flex;

    align-items: center;

    justify-content: center;

    border-radius: 10px;

    background: #e8f7f0;

    font-size: 18px;
}

.section-title h3 {

    font-size: 16px;

    color: #18372b;
}


/* =========================================================
   INFORMATION GRID
========================================================= */

.info-grid {

    display: grid;

    grid-template-columns:
        repeat(2, 1fr);

    gap: 11px;

    margin-bottom: 30px;
}

.info-item {

    padding: 14px 15px;

    background: #f8fbfa;

    border: 1px solid #e6eeea;

    border-radius: 10px;
}

.info-label {

    display: block;

    color: #8a9691;

    font-size: 9px;

    margin-bottom: 3px;
}

.info-value {

    color: #263b32;

    font-size: 13px;

    font-weight: 600;

    word-break: break-word;
}


/* =========================================================
   ADDRESS
========================================================= */

.address-box {

    padding: 16px;

    margin-bottom: 30px;

    background: #f8fbfa;

    border: 1px solid #e6eeea;

    border-radius: 11px;
}

.address-box .label {

    color: #8a9691;

    font-size: 9px;
}

.address-box p {

    margin-top: 5px;

    color: #34463e;

    font-size: 12px;

    line-height: 1.8;
}


/* =========================================================
   FOOTER
========================================================= */

.profile-footer {

    padding: 18px 30px;

    border-top: 1px solid #e8eeeb;

    background: #fbfdfc;

    display: flex;

    align-items: center;

    justify-content: space-between;

    gap: 10px;

    color: #87928d;

    font-size: 9px;
}


/* =========================================================
   PRINT
========================================================= */

@media print {

    body {

        padding: 0;

        background: white;
    }

    .top-bar,
    .actions {

        display: none !important;
    }

    .profile-card {

        box-shadow: none;

        border: 1px solid #ddd;
    }

}


/* =========================================================
   MOBILE
========================================================= */

@media(max-width:650px) {

    body {

        padding: 15px 10px;
    }

    .top-bar {

        align-items: flex-start;

        flex-direction: column;
    }

    .actions {

        width: 100%;
    }

    .btn {

        flex: 1;
    }

    .profile-header {

        padding: 25px 20px;

        flex-direction: column;

        text-align: center;
    }

    .student-photo {

        width: 120px;

        height: 140px;
    }

    .profile-info h2 {

        font-size: 22px;
    }

    .profile-content {

        padding: 20px;
    }

    .info-grid {

        grid-template-columns: 1fr;
    }

    .profile-footer {

        padding: 15px 20px;

        flex-direction: column;

        text-align: center;
    }

}

</style>

</head>


<body>


<div class="container">


    <!-- =====================================================
         TOP BAR
    ====================================================== -->

    <div class="top-bar">

        <div class="page-title">

            <h1>
                🎓 Student Profile
            </h1>

            <p>
                Ranigonj High School — Student Management System
            </p>

        </div>


        <div class="actions">

            <a
                href="students.php"
                class="btn back-btn"
            >
                ← Back
            </a>


            <a
                href="student_edit.php?id=<?= $id ?>"
                class="btn edit-btn"
            >
                ✏️ Edit Student
            </a>

        </div>

    </div>



    <!-- =====================================================
         PROFILE CARD
    ====================================================== -->

    <div class="profile-card">


        <!-- PROFILE HEADER -->

        <div class="profile-header">


            <div class="student-photo">

                <?php if (!empty($student['photo'])): ?>

                    <img
                        src="../uploads/students/<?= e($student['photo']) ?>"
                        alt="<?= e($student['name']) ?>"
                    >

                <?php else: ?>

                    <div class="no-photo">
                        👤<br>
                        No Photo
                    </div>

                <?php endif; ?>

            </div>



            <div class="profile-info">

                <span class="label">
                    STUDENT PROFILE
                </span>


                <h2>
                    <?= e($student['name']) ?>
                </h2>


                <p>
                    রানীগঞ্জ উচ্চ বিদ্যালয়
                </p>


                <div class="student-id">

                    ID:
                    <?= e($student['student_id']) ?>

                </div>


                <?php if (
                    ($student['status'] ?? '') === 'active'
                ): ?>

                    <div class="status status-active">
                        ● Active Student
                    </div>

                <?php else: ?>

                    <div class="status status-inactive">
                        ● Inactive Student
                    </div>

                <?php endif; ?>

            </div>


        </div>



        <!-- PROFILE CONTENT -->

        <div class="profile-content">


            <!-- PERSONAL INFORMATION -->

            <div class="section-title">

                <div class="section-title-icon">
                    👤
                </div>

                <h3>
                    ব্যক্তিগত তথ্য
                </h3>

            </div>


            <div class="info-grid">


                <div class="info-item">

                    <span class="info-label">
                        পূর্ণ নাম
                    </span>

                    <div class="info-value">
                        <?= e($student['name']) ?>
                    </div>

                </div>


                <div class="info-item">

                    <span class="info-label">
                        Student ID
                    </span>

                    <div class="info-value">
                        <?= e($student['student_id']) ?>
                    </div>

                </div>


                <div class="info-item">

                    <span class="info-label">
                        জন্ম তারিখ
                    </span>

                    <div class="info-value">

                        <?php if (!empty($student['date_of_birth'])): ?>

                            <?= date(
                                "d-m-Y",
                                strtotime($student['date_of_birth'])
                            ) ?>

                        <?php else: ?>

                            —

                        <?php endif; ?>

                    </div>

                </div>


                <div class="info-item">

                    <span class="info-label">
                        লিঙ্গ
                    </span>

                    <div class="info-value">

                        <?php

                        $gender = $student['gender'] ?? '';

                        if ($gender === 'Male') {
                            echo "ছেলে";
                        } elseif ($gender === 'Female') {
                            echo "মেয়ে";
                        } elseif ($gender === 'Other') {
                            echo "অন্যান্য";
                        } else {
                            echo "—";
                        }

                        ?>

                    </div>

                </div>


            </div>



            <!-- FAMILY INFORMATION -->

            <div class="section-title">

                <div class="section-title-icon">
                    👨‍👩‍👧
                </div>

                <h3>
                    পারিবারিক তথ্য
                </h3>

            </div>


            <div class="info-grid">


                <div class="info-item">

                    <span class="info-label">
                        পিতার নাম
                    </span>

                    <div class="info-value">
                        <?= e($student['father_name']) ?: '—' ?>
                    </div>

                </div>


                <div class="info-item">

                    <span class="info-label">
                        মাতার নাম
                    </span>

                    <div class="info-value">
                        <?= e($student['mother_name']) ?: '—' ?>
                    </div>

                </div>


                <div class="info-item">

                    <span class="info-label">
                        শিক্ষার্থীর ফোন
                    </span>

                    <div class="info-value">
                        <?= e($student['phone']) ?: '—' ?>
                    </div>

                </div>


                <div class="info-item">

                    <span class="info-label">
                        অভিভাবকের ফোন
                    </span>

                    <div class="info-value">
                        <?= e($student['guardian_phone']) ?: '—' ?>
                    </div>

                </div>


            </div>



            <!-- ADDRESS -->

            <div class="section-title">

                <div class="section-title-icon">
                    📍
                </div>

                <h3>
                    ঠিকানা
                </h3>

            </div>


            <div class="address-box">

                <span class="label">
                    বর্তমান ঠিকানা
                </span>

                <p>
                    <?= nl2br(
                        e($student['address'])
                    ) ?: 'ঠিকানা দেওয়া হয়নি।' ?>
                </p>

            </div>



            <!-- ADMISSION INFORMATION -->

            <div class="section-title">

                <div class="section-title-icon">
                    🏫
                </div>

                <h3>
                    ভর্তি সংক্রান্ত তথ্য
                </h3>

            </div>


            <div class="info-grid">


                <div class="info-item">

                    <span class="info-label">
                        পূর্বের বিদ্যালয়
                    </span>

                    <div class="info-value">
                        <?= e($student['previous_school']) ?: '—' ?>
                    </div>

                </div>


                <div class="info-item">

                    <span class="info-label">
                        ভর্তি তারিখ
                    </span>

                    <div class="info-value">

                        <?php if (!empty($student['admission_date'])): ?>

                            <?= date(
                                "d-m-Y",
                                strtotime(
                                    $student['admission_date']
                                )
                            ) ?>

                        <?php else: ?>

                            —

                        <?php endif; ?>

                    </div>

                </div>


                <div class="info-item">

                    <span class="info-label">
                        Admission Type
                    </span>

                    <div class="info-value">
                        <?= e($student['admission_type']) ?: '—' ?>
                    </div>

                </div>


                <div class="info-item">

                    <span class="info-label">
                        Status
                    </span>

                    <div class="info-value">
                        <?= e($student['status']) ?: '—' ?>
                    </div>

                </div>


            </div>


        </div>



        <!-- FOOTER -->

        <div class="profile-footer">

            <span>
                Ranigonj High School
            </span>

            <span>
                Student Management System
            </span>

        </div>


    </div>


</div>


</body>

</html>