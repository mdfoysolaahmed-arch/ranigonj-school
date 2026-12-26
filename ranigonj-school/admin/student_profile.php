<?php

session_start();
require_once "../config/database.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$id = (int)($_GET["id"] ?? 0);

if ($id <= 0) {
    die("Invalid Student ID.");
}

/*
|--------------------------------------------------------------------------
| Student Information
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        id,
        student_id,
        name,
        date_of_birth,
        gender,
        father_name,
        mother_name,
        phone,
        guardian_phone,
        address,
        previous_school,
        photo,
        admission_date,
        admission_type,
        status
    FROM students
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$id]);

$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    die("Student পাওয়া যায়নি।");
}

/*
|--------------------------------------------------------------------------
| Current Enrollment
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        se.roll,
        se.status,
        se.promotion_status,

        ay.year,
        ay.name AS academic_year_name,

        c.name AS class_name,

        sec.name AS section_name

    FROM student_enrollments se

    LEFT JOIN academic_years ay
        ON ay.id = se.academic_year_id

    LEFT JOIN classes c
        ON c.id = se.class_id

    LEFT JOIN sections sec
        ON sec.id = se.section_id

    WHERE se.student_id = ?
    AND se.status = 'active'

    ORDER BY ay.year DESC, se.id DESC

    LIMIT 1
");

$stmt->execute([$id]);

$enrollment = $stmt->fetch(PDO::FETCH_ASSOC);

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
    <?= htmlspecialchars($student["name"]) ?> - Student Profile
</title>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f4f7fb;
    color: #222;
}

.header {
    background: #087f5b;
    color: white;
    padding: 18px 25px;

    display: flex;
    justify-content: space-between;
    align-items: center;
}

.header a {
    color: white;
    text-decoration: none;
    background: rgba(0,0,0,.2);
    padding: 9px 14px;
    border-radius: 7px;
}

.container {
    max-width: 950px;
    margin: 30px auto;
    padding: 0 20px;
}

.profile-card {
    background: white;
    border-radius: 15px;
    padding: 30px;
    box-shadow: 0 5px 20px rgba(0,0,0,.07);
}

.profile-top {
    display: flex;
    align-items: center;
    gap: 25px;
    padding-bottom: 25px;
    border-bottom: 1px solid #eee;
}

.photo {
    width: 120px;
    height: 120px;
    border-radius: 12px;
    object-fit: cover;
    border: 3px solid #eee;
}

.no-photo {
    width: 120px;
    height: 120px;
    border-radius: 12px;
    background: #eee;

    display: flex;
    align-items: center;
    justify-content: center;

    font-size: 45px;
}

.name {
    margin: 0 0 8px;
    font-size: 28px;
}

.student-id {
    color: #087f5b;
    font-weight: bold;
}

.section-title {
    margin-top: 28px;
    margin-bottom: 15px;
}

.info-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
}

.info {
    background: #f8fafb;
    padding: 14px;
    border-radius: 8px;
}

.info strong {
    display: block;
    color: #666;
    font-size: 13px;
    margin-bottom: 5px;
}

.academic-box {
    background: #eef8f3;
    padding: 20px;
    border-radius: 10px;
}

.academic-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 12px;
}

.academic-item {
    text-align: center;
}

.academic-item strong {
    display: block;
    color: #666;
    font-size: 13px;
    margin-bottom: 5px;
}

.academic-item span {
    font-size: 20px;
    font-weight: bold;
    color: #087f5b;
}

.status {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    background: #e7f7ed;
    color: #087f5b;
}

@media(max-width:650px) {

    .profile-top {
        flex-direction: column;
        text-align: center;
    }

    .info-grid {
        grid-template-columns: 1fr;
    }

    .academic-grid {
        grid-template-columns: 1fr 1fr;
    }

}

</style>

</head>

<body>

<header class="header">

<strong>🏫 Ranigonj High School</strong>

<a href="students.php">
    ← Students
</a>

</header>


<div class="container">

<div class="profile-card">

    <!-- Student Header -->

    <div class="profile-top">

        <?php if (!empty($student["photo"])): ?>

            <img
                src="../uploads/students/<?= htmlspecialchars($student["photo"]) ?>"
                class="photo"
                alt="Student Photo"
            >

        <?php else: ?>

            <div class="no-photo">
                👤
            </div>

        <?php endif; ?>


        <div>

            <h1 class="name">
                <?= htmlspecialchars($student["name"]) ?>
            </h1>

            <div class="student-id">

                Student ID:
                <?= htmlspecialchars($student["student_id"]) ?>

            </div>

            <br>

            <span class="status">

                <?= htmlspecialchars($student["status"]) ?>

            </span>

        </div>

    </div>


    <!-- Academic Information -->

    <h2 class="section-title">
        🎓 Current Academic Information
    </h2>

    <?php if ($enrollment): ?>

        <div class="academic-box">

            <div class="academic-grid">

                <div class="academic-item">

                    <strong>Academic Year</strong>

                    <span>
                        <?= htmlspecialchars(
                            $enrollment["year"]
                        ) ?>
                    </span>

                </div>


                <div class="academic-item">

                    <strong>Class</strong>

                    <span>
                        <?= htmlspecialchars(
                            $enrollment["class_name"]
                        ) ?>
                    </span>

                </div>


                <div class="academic-item">

                    <strong>Section</strong>

                    <span>
                        <?= htmlspecialchars(
                            $enrollment["section_name"]
                        ) ?>
                    </span>

                </div>


                <div class="academic-item">

                    <strong>Roll</strong>

                    <span>
                        <?= htmlspecialchars(
                            $enrollment["roll"]
                        ) ?>
                    </span>

                </div>

            </div>

        </div>

    <?php else: ?>

        <div class="info">

            এই Student-এর কোনো Active Enrollment পাওয়া যায়নি।

        </div>

    <?php endif; ?>


    <!-- Personal Information -->

    <h2 class="section-title">
        👤 Personal Information
    </h2>

    <div class="info-grid">

        <div class="info">

            <strong>Date of Birth</strong>

            <?= htmlspecialchars(
                $student["date_of_birth"] ?: "N/A"
            ) ?>

        </div>


        <div class="info">

            <strong>Gender</strong>

            <?= htmlspecialchars(
                $student["gender"] ?: "N/A"
            ) ?>

        </div>


        <div class="info">

            <strong>Father's Name</strong>

            <?= htmlspecialchars(
                $student["father_name"] ?: "N/A"
            ) ?>

        </div>


        <div class="info">

            <strong>Mother's Name</strong>

            <?= htmlspecialchars(
                $student["mother_name"] ?: "N/A"
            ) ?>

        </div>


        <div class="info">

            <strong>Student Phone</strong>

            <?= htmlspecialchars(
                $student["phone"] ?: "N/A"
            ) ?>

        </div>


        <div class="info">

            <strong>Guardian Phone</strong>

            <?= htmlspecialchars(
                $student["guardian_phone"] ?: "N/A"
            ) ?>

        </div>


        <div class="info">

            <strong>Previous School</strong>

            <?= htmlspecialchars(
                $student["previous_school"] ?: "N/A"
            ) ?>

        </div>


        <div class="info">

            <strong>Admission Date</strong>

            <?= htmlspecialchars(
                $student["admission_date"] ?: "N/A"
            ) ?>

        </div>


        <div class="info">

            <strong>Admission Type</strong>

            <?= htmlspecialchars(
                $student["admission_type"] ?: "N/A"
            ) ?>

        </div>


        <div class="info">

            <strong>Address</strong>

            <?= htmlspecialchars(
                $student["address"] ?: "N/A"
            ) ?>

        </div>

    </div>

</div>

</div>

</body>

</html>