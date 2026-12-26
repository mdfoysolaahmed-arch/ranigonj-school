<?php
require_once "../config/database.php";

function e($value) {
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

/* Selected news */
$newsId = (int)($_GET["id"] ?? 0);

$selectedNews = null;

if ($newsId > 0) {

    $stmt = $pdo->prepare("
        SELECT
            n.*,
            u.name AS creator_name
        FROM news n
        LEFT JOIN users u
            ON u.id = n.created_by
        WHERE n.id = ?
          AND n.status = 'published'
          AND n.publish_date <= CURDATE()
        LIMIT 1
    ");

    $stmt->execute([$newsId]);

    $selectedNews = $stmt->fetch(PDO::FETCH_ASSOC);
}


/* All published news */
$stmt = $pdo->query("
    SELECT
        n.*
    FROM news n
    WHERE n.status = 'published'
      AND n.publish_date <= CURDATE()
    ORDER BY
        n.publish_date DESC,
        n.id DESC
");

$newsList = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="bn">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>News & Events | Ranigonj High School</title>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, "Noto Sans Bengali", sans-serif;
    background: #f5f7fb;
    color: #1f2937;
}

.container {
    max-width: 1150px;
    margin: auto;
    padding: 35px 18px;
}


/* =================================================
   HEADER
================================================= */

.page-header {
    text-align: center;
    margin-bottom: 35px;
}

.page-header h1 {
    margin: 0;
    font-size: 34px;
    color: #111827;
}

.page-header p {
    margin-top: 10px;
    color: #6b7280;
    font-size: 15px;
}


/* =================================================
   FEATURED / SELECTED NEWS
================================================= */

.selected-news {
    background: #fff;
    border-radius: 16px;
    overflow: hidden;
    box-shadow: 0 10px 30px rgba(0,0,0,0.08);
    margin-bottom: 40px;
}

.selected-image {
    width: 100%;
    max-height: 450px;
    object-fit: cover;
    display: block;
}

.selected-content {
    padding: 30px;
}

.selected-content h2 {
    margin: 0 0 12px;
    font-size: 29px;
}

.date {
    color: #2563eb;
    font-size: 13px;
    font-weight: bold;
    margin-bottom: 18px;
}

.selected-description {
    font-size: 16px;
    color: #4b5563;
    line-height: 1.8;
    margin-bottom: 20px;
}

.full-content {
    font-size: 15px;
    line-height: 1.9;
    white-space: pre-line;
    color: #374151;
}

.back-link {
    display: inline-block;
    margin-top: 25px;
    text-decoration: none;
    background: #e5e7eb;
    color: #111827;
    padding: 10px 16px;
    border-radius: 8px;
}


/* =================================================
   NEWS GRID
================================================= */

.news-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 22px;
}

.news-card {
    background: #fff;
    border-radius: 14px;
    overflow: hidden;
    box-shadow: 0 7px 22px rgba(0,0,0,0.06);
    transition: 0.2s;
}

.news-card:hover {
    transform: translateY(-4px);
}

.news-image {
    width: 100%;
    height: 190px;
    object-fit: cover;
    display: block;
}

.no-image {
    height: 190px;
    background: #e5e7eb;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 50px;
    color: #9ca3af;
}

.news-body {
    padding: 20px;
}

.news-body h3 {
    margin: 0 0 10px;
    font-size: 19px;
    line-height: 1.4;
}

.news-date {
    font-size: 12px;
    color: #2563eb;
    font-weight: bold;
    margin-bottom: 10px;
}

.news-description {
    color: #6b7280;
    font-size: 14px;
    line-height: 1.7;
    margin-bottom: 16px;
}

.read-more {
    display: inline-block;
    text-decoration: none;
    background: #2563eb;
    color: #fff;
    padding: 9px 14px;
    border-radius: 7px;
    font-size: 13px;
}

.read-more:hover {
    background: #1d4ed8;
}


/* =================================================
   EMPTY
================================================= */

.empty {
    background: #fff;
    padding: 70px 20px;
    border-radius: 15px;
    text-align: center;
    box-shadow: 0 7px 22px rgba(0,0,0,0.05);
}

.empty-icon {
    font-size: 55px;
    margin-bottom: 10px;
}

.empty h2 {
    margin-bottom: 8px;
}

.empty p {
    color: #6b7280;
}


/* =================================================
   RESPONSIVE
================================================= */

@media (max-width: 900px) {

    .news-grid {
        grid-template-columns: repeat(2, 1fr);
    }

}

@media (max-width: 600px) {

    .container {
        padding: 25px 12px;
    }

    .page-header h1 {
        font-size: 27px;
    }

    .news-grid {
        grid-template-columns: 1fr;
    }

    .selected-content {
        padding: 20px;
    }

    .selected-content h2 {
        font-size: 23px;
    }

}

</style>

</head>

<body class="rhs-public-page">
<?php require_once __DIR__ . "/../includes/public_nav.php"; ?>

<div class="container">


<!-- =================================================
     PAGE HEADER
================================================= -->

<div class="page-header">

    <h1>
        📰 News & Events
    </h1>

    <p>
        সর্বশেষ সংবাদ, নোটিশ ও বিদ্যালয়ের বিভিন্ন আয়োজন
    </p>

</div>


<?php if ($selectedNews): ?>


<!-- =================================================
     SELECTED NEWS DETAIL
================================================= -->

<div class="selected-news">

    <?php if (!empty($selectedNews["featured_image"])): ?>

        <img
            src="../uploads/news/<?= e(basename($selectedNews["featured_image"])) ?>"
            alt="<?= e($selectedNews["title"]) ?>"
            class="selected-image"
        >

    <?php endif; ?>


    <div class="selected-content">

        <h2>
            <?= e($selectedNews["title"]) ?>
        </h2>


        <div class="date">

            📅
            <?= e(
                date(
                    "d M Y",
                    strtotime($selectedNews["publish_date"])
                )
            ) ?>

        </div>


        <?php if (!empty($selectedNews["short_description"])): ?>

            <div class="selected-description">

                <?= e($selectedNews["short_description"]) ?>

            </div>

        <?php endif; ?>


        <div class="full-content">

            <?= e($selectedNews["content"]) ?>

        </div>


        <a
            href="news.php"
            class="back-link"
        >
            ← সকল News দেখুন
        </a>

    </div>

</div>


<?php endif; ?>


<!-- =================================================
     NEWS LIST
================================================= -->

<?php if (!empty($newsList)): ?>

<div class="news-grid">

<?php foreach ($newsList as $item): ?>

    <article class="news-card">


        <?php if (!empty($item["featured_image"])): ?>

            <img
                src="../uploads/news/<?= e(basename($item["featured_image"])) ?>"
                alt="<?= e($item["title"]) ?>"
                class="news-image"
            >

        <?php else: ?>

            <div class="no-image">
                📰
            </div>

        <?php endif; ?>


        <div class="news-body">

            <div class="news-date">

                📅
                <?= e(
                    date(
                        "d M Y",
                        strtotime($item["publish_date"])
                    )
                ) ?>

            </div>


            <h3>
                <?= e($item["title"]) ?>
            </h3>


            <?php if (!empty($item["short_description"])): ?>

                <div class="news-description">

                    <?= e(
                        mb_strimwidth(
                            strip_tags(
                                $item["short_description"]
                            ),
                            0,
                            130,
                            "..."
                        )
                    ) ?>

                </div>

            <?php endif; ?>


            <a
                href="news.php?id=<?= (int)$item["id"] ?>"
                class="read-more"
            >
                বিস্তারিত দেখুন →
            </a>

        </div>

    </article>

<?php endforeach; ?>

</div>

<?php else: ?>


<!-- =================================================
     EMPTY
================================================= -->

<div class="empty">

    <div class="empty-icon">
        📰
    </div>

    <h2>
        এখনো কোনো News প্রকাশিত হয়নি
    </h2>

    <p>
        বিদ্যালয়ের সর্বশেষ সংবাদ ও আয়োজন শীঘ্রই এখানে প্রকাশিত হবে।
    </p>

</div>

<?php endif; ?>


</div>

<?php require_once __DIR__ . "/../includes/public_footer.php"; ?>
</body>

</html>