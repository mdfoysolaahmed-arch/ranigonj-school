<?php

require_once "../config/database.php";

/*
|--------------------------------------------------------------------------
| Fetch Active Teachers
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT
        id,
        teacher_id,
        name,
        designation,
        subject,
        phone,
        email,
        photo,
        joining_date,
        address
    FROM teachers
    WHERE status = 'active'
    ORDER BY
        name ASC,
        id ASC
");

$teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);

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
    শিক্ষকবৃন্দ | Ranigonj High School
</title>

<style>

/* =========================================================
   BASIC
========================================================= */

* {
    box-sizing: border-box;
}

body {

    margin: 0;

    font-family:
        Arial,
        "Noto Sans Bengali",
        sans-serif;

    background: #f5f8f7;

    color: #1f2937;
}

a {
    text-decoration: none;
}


/* =========================================================
   HERO
========================================================= */

.hero {

    background:
        linear-gradient(
            135deg,
            #064e3b,
            #0f766e
        );

    color: white;

    padding: 55px 20px 70px;

    text-align: center;

    position: relative;

    overflow: hidden;
}

.hero::before {

    content: "";

    position: absolute;

    width: 280px;
    height: 280px;

    border-radius: 50%;

    background:
        rgba(255,255,255,.06);

    top: -130px;
    left: -80px;
}

.hero::after {

    content: "";

    position: absolute;

    width: 320px;
    height: 320px;

    border-radius: 50%;

    background:
        rgba(255,255,255,.05);

    right: -100px;
    bottom: -180px;
}

.hero-content {

    position: relative;

    z-index: 2;

    max-width: 900px;

    margin: auto;
}

.hero-icon {

    width: 85px;
    height: 85px;

    margin: 0 auto 18px;

    border-radius: 50%;

    display: flex;

    align-items: center;

    justify-content: center;

    background:
        rgba(255,255,255,.13);

    border:
        2px solid rgba(255,255,255,.25);

    font-size: 42px;
}

.hero h1 {

    margin: 0;

    font-size: 38px;
}

.hero p {

    margin: 10px 0 0;

    font-size: 16px;

    opacity: .9;
}


/* =========================================================
   CONTAINER
========================================================= */

.container {

    max-width: 1200px;

    margin: -35px auto 50px;

    padding: 0 20px;

    position: relative;

    z-index: 5;
}


/* =========================================================
   TOP CARD
========================================================= */

.info-card {

    background: white;

    border-radius: 16px;

    padding: 20px 25px;

    margin-bottom: 28px;

    box-shadow:
        0 8px 30px rgba(0,0,0,.07);

    display: flex;

    justify-content: space-between;

    align-items: center;

    gap: 15px;
}

.info-title {

    font-size: 21px;

    font-weight: bold;

    color: #064e3b;
}

.info-subtitle {

    margin-top: 5px;

    color: #64748b;

    font-size: 14px;
}

.teacher-count {

    background: #d1fae5;

    color: #065f46;

    padding: 9px 16px;

    border-radius: 30px;

    font-weight: bold;

    white-space: nowrap;
}


/* =========================================================
   TEACHER GRID
========================================================= */

.teacher-grid {

    display: grid;

    grid-template-columns:
        repeat(3, 1fr);

    gap: 24px;
}


/* =========================================================
   TEACHER CARD
========================================================= */

.teacher-card {

    background: white;

    border-radius: 18px;

    overflow: hidden;

    box-shadow:
        0 7px 25px rgba(0,0,0,.06);

    border:
        1px solid #e5e7eb;

    transition:
        transform .25s ease,
        box-shadow .25s ease;
}

.teacher-card:hover {

    transform:
        translateY(-6px);

    box-shadow:
        0 15px 35px rgba(0,0,0,.11);
}


/* =========================================================
   PHOTO AREA
========================================================= */

.photo-area {

    background:
        linear-gradient(
            135deg,
            #ecfdf5,
            #d1fae5
        );

    height: 245px;

    display: flex;

    align-items: center;

    justify-content: center;

    padding: 20px;
}

.teacher-photo {

    width: 175px;

    height: 175px;

    border-radius: 50%;

    object-fit: cover;

    border:
        5px solid white;

    box-shadow:
        0 6px 20px rgba(0,0,0,.12);
}

.no-photo {

    width: 175px;

    height: 175px;

    border-radius: 50%;

    display: flex;

    align-items: center;

    justify-content: center;

    background: #d1d5db;

    border:
        5px solid white;

    font-size: 65px;

    box-shadow:
        0 6px 20px rgba(0,0,0,.10);
}


/* =========================================================
   CARD CONTENT
========================================================= */

.teacher-content {

    padding: 22px;
}

.teacher-name {

    color: #064e3b;

    font-size: 21px;

    font-weight: bold;

    text-align: center;

    margin-bottom: 7px;
}

.teacher-id {

    text-align: center;

    color: #94a3b8;

    font-size: 12px;

    margin-bottom: 15px;
}

.designation {

    text-align: center;

    display: inline-block;

    position: relative;

    left: 50%;

    transform: translateX(-50%);

    background: #ecfdf5;

    color: #047857;

    padding: 6px 13px;

    border-radius: 20px;

    font-size: 13px;

    font-weight: bold;

    margin-bottom: 18px;

    white-space: nowrap;
}


/* =========================================================
   DETAILS
========================================================= */

.details {

    border-top:
        1px solid #eef2f7;

    padding-top: 15px;
}

.detail {

    display: flex;

    align-items: center;

    gap: 10px;

    margin-bottom: 11px;

    color: #475569;

    font-size: 14px;

    word-break: break-word;
}

.detail-icon {

    width: 30px;

    height: 30px;

    flex-shrink: 0;

    border-radius: 8px;

    display: flex;

    align-items: center;

    justify-content: center;

    background: #f0fdf4;

    font-size: 15px;
}

.detail strong {

    color: #334155;
}


/* =========================================================
   SUBJECT
========================================================= */

.subject-box {

    margin-top: 15px;

    padding: 11px 13px;

    border-radius: 9px;

    background: #f8fafc;

    border:
        1px solid #e2e8f0;

    font-size: 13px;

    color: #475569;
}

.subject-box span {

    color: #064e3b;

    font-weight: bold;
}


/* =========================================================
   EMPTY
========================================================= */

.empty {

    background: white;

    border-radius: 18px;

    padding: 70px 20px;

    text-align: center;

    box-shadow:
        0 7px 25px rgba(0,0,0,.05);
}

.empty-icon {

    font-size: 65px;

    margin-bottom: 12px;
}

.empty h2 {

    margin: 0 0 8px;

    color: #334155;
}

.empty p {

    margin: 0;

    color: #64748b;
}


/* =========================================================
   FOOTER
========================================================= */

.footer {

    text-align: center;

    padding: 25px 20px;

    color: #64748b;

    font-size: 13px;
}


/* =========================================================
   RESPONSIVE
========================================================= */

@media (max-width: 950px) {

    .teacher-grid {

        grid-template-columns:
            repeat(2, 1fr);
    }
}


@media (max-width: 600px) {

    .hero {

        padding: 40px 15px 60px;
    }

    .hero h1 {

        font-size: 29px;
    }

    .hero p {

        font-size: 14px;
    }

    .container {

        margin-top: -30px;

        padding: 0 12px;
    }

    .info-card {

        flex-direction: column;

        align-items: flex-start;
    }

    .teacher-count {

        align-self: flex-start;
    }

    .teacher-grid {

        grid-template-columns: 1fr;

        gap: 18px;
    }

    .photo-area {

        height: 225px;
    }

    .teacher-photo,
    .no-photo {

        width: 155px;

        height: 155px;
    }

    .teacher-name {

        font-size: 19px;
    }
}

</style>

</head>


<body class="rhs-public-page">
<?php require_once __DIR__ . "/../includes/public_nav.php"; ?>


<!-- ======================================================
     HERO
====================================================== -->

<section class="hero">

    <div class="hero-content">

        <div class="hero-icon">
            👨‍🏫
        </div>

        <h1>
            শিক্ষকবৃন্দ
        </h1>

        <p>
            Ranigonj High School-এর সম্মানিত শিক্ষকবৃন্দ
        </p>

    </div>

</section>


<!-- ======================================================
     MAIN
====================================================== -->

<div class="container">


    <div class="info-card">

        <div>

            <div class="info-title">
                আমাদের শিক্ষকবৃন্দ
            </div>

            <div class="info-subtitle">
                অভিজ্ঞ ও দক্ষ শিক্ষকমণ্ডলীর তথ্য
            </div>

        </div>


        <div class="teacher-count">

            মোট <?= count($teachers) ?> জন শিক্ষক

        </div>

    </div>


    <?php if (empty($teachers)): ?>


        <!-- EMPTY -->

        <div class="empty">

            <div class="empty-icon">
                👨‍🏫
            </div>

            <h2>
                বর্তমানে কোনো শিক্ষক তথ্য পাওয়া যায়নি
            </h2>

            <p>
                Admin Panel থেকে শিক্ষক তথ্য যোগ করা হলে
                এখানে স্বয়ংক্রিয়ভাবে প্রদর্শিত হবে।
            </p>

        </div>


    <?php else: ?>


        <!-- TEACHER GRID -->

        <div class="teacher-grid">


            <?php foreach ($teachers as $teacher): ?>


                <div class="teacher-card">


                    <!-- PHOTO -->

                    <div class="photo-area">

                        <?php if (
                            !empty($teacher["photo"])
                        ): ?>

                            <img
                                src="../uploads/teachers/<?= htmlspecialchars(
                                    $teacher["photo"]
                                ) ?>"
                                alt="<?= htmlspecialchars(
                                    $teacher["name"]
                                ) ?>"
                                class="teacher-photo"
                            >

                        <?php else: ?>

                            <div class="no-photo">
                                👨‍🏫
                            </div>

                        <?php endif; ?>

                    </div>


                    <!-- CONTENT -->

                    <div class="teacher-content">


                        <!-- NAME -->

                        <div class="teacher-name">

                            <?= htmlspecialchars(
                                $teacher["name"]
                            ) ?>

                        </div>


                        <!-- ID -->

                        <div class="teacher-id">

                            Teacher ID:
                            <?= htmlspecialchars(
                                $teacher["teacher_id"]
                            ) ?>

                        </div>


                        <!-- DESIGNATION -->

                        <?php if (
                            !empty(
                                $teacher["designation"]
                            )
                        ): ?>

                            <div class="designation">

                                <?= htmlspecialchars(
                                    $teacher["designation"]
                                ) ?>

                            </div>

                        <?php endif; ?>


                        <!-- DETAILS -->

                        <div class="details">


                            <!-- SUBJECT -->

                            <?php if (
                                !empty(
                                    $teacher["subject"]
                                )
                            ): ?>

                                <div class="detail">

                                    <div class="detail-icon">
                                        📚
                                    </div>

                                    <div>

                                        <strong>
                                            বিষয়:
                                        </strong>

                                        <?= htmlspecialchars(
                                            $teacher["subject"]
                                        ) ?>

                                    </div>

                                </div>

                            <?php endif; ?>


                            <!-- PHONE -->

                            <?php if (
                                !empty(
                                    $teacher["phone"]
                                )
                            ): ?>

                                <div class="detail">

                                    <div class="detail-icon">
                                        📞
                                    </div>

                                    <div>

                                        <strong>
                                            মোবাইল:
                                        </strong>

                                        <?= htmlspecialchars(
                                            $teacher["phone"]
                                        ) ?>

                                    </div>

                                </div>

                            <?php endif; ?>


                            <!-- EMAIL -->

                            <?php if (
                                !empty(
                                    $teacher["email"]
                                )
                            ): ?>

                                <div class="detail">

                                    <div class="detail-icon">
                                        ✉️
                                    </div>

                                    <div>

                                        <strong>
                                            Email:
                                        </strong>

                                        <?= htmlspecialchars(
                                            $teacher["email"]
                                        ) ?>

                                    </div>

                                </div>

                            <?php endif; ?>


                        </div>


                        <!-- SUBJECT BOX -->

                        <?php if (
                            !empty(
                                $teacher["subject"]
                            )
                        ): ?>

                            <div class="subject-box">

                                👨‍🏫
                                <span>
                                    <?= htmlspecialchars(
                                        $teacher["subject"]
                                    ) ?>
                                </span>
                                বিষয়ে দায়িত্বপ্রাপ্ত

                            </div>

                        <?php endif; ?>


                    </div>


                </div>


            <?php endforeach; ?>


        </div>


    <?php endif; ?>


</div>


<!-- ======================================================
     FOOTER
====================================================== -->

<div class="footer">

    © <?= date("Y") ?> Ranigonj High School
    — All Rights Reserved.

</div>


<?php require_once __DIR__ . "/../includes/public_footer.php"; ?>
</body>

</html>