<?php
require_once "../config/database.php";

function e($value) {
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

/* =========================================================
   GET SELECTED ALBUM
========================================================= */

$album_id = isset($_GET["album_id"]) ? (int)$_GET["album_id"] : 0;


/* =========================================================
   IF ALBUM IS SELECTED
========================================================= */

$selectedAlbum = null;
$albumImages = [];

if ($album_id > 0) {

    /* Get published album */

    $stmt = $pdo->prepare("
        SELECT
            id,
            title,
            description,
            event_date,
            cover_image
        FROM gallery_albums
        WHERE id = ?
          AND status = 'published'
        LIMIT 1
    ");

    $stmt->execute([$album_id]);

    $selectedAlbum = $stmt->fetch(PDO::FETCH_ASSOC);


    /* Get published images */

    if ($selectedAlbum) {

        $stmt = $pdo->prepare("
            SELECT
                id,
                image_path,
                caption,
                sort_order
            FROM gallery_images
            WHERE album_id = ?
              AND status = 'published'
            ORDER BY sort_order ASC, id ASC
        ");

        $stmt->execute([$album_id]);

        $albumImages = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}


/* =========================================================
   GET ALL PUBLISHED ALBUMS
========================================================= */

$stmt = $pdo->query("
    SELECT
        a.id,
        a.title,
        a.description,
        a.event_date,
        a.cover_image,
        (
            SELECT COUNT(*)
            FROM gallery_images gi
            WHERE gi.album_id = a.id
              AND gi.status = 'published'
        ) AS photo_count
    FROM gallery_albums a
    WHERE a.status = 'published'
    ORDER BY
        a.event_date DESC,
        a.id DESC
");

$albums = $stmt->fetchAll(PDO::FETCH_ASSOC);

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
        Gallery - Ranigonj High School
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

            background: #f5f7fb;
            color: #1f2937;
        }


        /* =================================================
           PAGE HEADER
        ================================================= */

        .page-header {
            background:
                linear-gradient(
                    135deg,
                    #1d4ed8,
                    #2563eb
                );

            color: #fff;

            padding: 55px 20px;

            text-align: center;
        }

        .page-header h1 {
            margin: 0 0 10px;

            font-size: 38px;
        }

        .page-header p {
            margin: 0;

            font-size: 17px;

            opacity: 0.95;
        }


        /* =================================================
           CONTAINER
        ================================================= */

        .container {
            max-width: 1200px;

            margin: 0 auto;

            padding:
                40px 20px
                60px;
        }


        /* =================================================
           SECTION TITLE
        ================================================= */

        .section-title {
            text-align: center;

            margin-bottom: 30px;
        }

        .section-title h2 {
            margin: 0 0 8px;

            font-size: 30px;

            color: #111827;
        }

        .section-title p {
            margin: 0;

            color: #6b7280;
        }


        /* =================================================
           ALBUM GRID
        ================================================= */

        .album-grid {

            display: grid;

            grid-template-columns:
                repeat(
                    auto-fill,
                    minmax(280px, 1fr)
                );

            gap: 25px;
        }


        /* =================================================
           ALBUM CARD
        ================================================= */

        .album-card {

            background: #fff;

            border-radius: 15px;

            overflow: hidden;

            box-shadow:
                0 8px 25px
                rgba(0,0,0,0.08);

            transition:
                transform 0.25s ease,
                box-shadow 0.25s ease;
        }

        .album-card:hover {

            transform: translateY(-5px);

            box-shadow:
                0 15px 35px
                rgba(0,0,0,0.12);
        }


        /* =================================================
           ALBUM COVER
        ================================================= */

        .album-cover {

            height: 220px;

            background: #e5e7eb;

            overflow: hidden;

            position: relative;
        }

        .album-cover img {

            width: 100%;

            height: 100%;

            object-fit: cover;

            display: block;
        }

        .no-cover {

            width: 100%;
            height: 100%;

            display: flex;

            align-items: center;
            justify-content: center;

            font-size: 55px;

            color: #9ca3af;
        }


        /* =================================================
           PHOTO COUNT
        ================================================= */

        .photo-count {

            position: absolute;

            right: 12px;
            bottom: 12px;

            background:
                rgba(0,0,0,0.72);

            color: #fff;

            padding:
                7px 11px;

            border-radius: 20px;

            font-size: 13px;
        }


        /* =================================================
           ALBUM CONTENT
        ================================================= */

        .album-content {

            padding: 20px;
        }

        .album-content h3 {

            margin: 0 0 8px;

            font-size: 21px;

            color: #111827;
        }

        .event-date {

            color: #2563eb;

            font-size: 14px;

            margin-bottom: 10px;
        }

        .album-description {

            color: #6b7280;

            font-size: 14px;

            line-height: 1.6;

            margin-bottom: 18px;

            display: -webkit-box;

            -webkit-line-clamp: 3;

            -webkit-box-orient: vertical;

            overflow: hidden;
        }


        /* =================================================
           VIEW ALBUM BUTTON
        ================================================= */

        .view-btn {

            display: inline-block;

            text-decoration: none;

            background: #2563eb;

            color: #fff;

            padding:
                10px 17px;

            border-radius: 8px;

            font-size: 14px;

            transition:
                background 0.2s ease;
        }

        .view-btn:hover {

            background: #1d4ed8;
        }


        /* =================================================
           EMPTY ALBUM
        ================================================= */

        .empty {

            background: #fff;

            padding: 60px 20px;

            text-align: center;

            border-radius: 15px;

            box-shadow:
                0 8px 25px
                rgba(0,0,0,0.06);
        }

        .empty-icon {

            font-size: 55px;

            margin-bottom: 15px;
        }

        .empty h3 {

            margin: 0 0 8px;

            font-size: 23px;
        }

        .empty p {

            margin: 0;

            color: #6b7280;
        }


        /* =================================================
           SELECTED ALBUM
        ================================================= */

        .album-view {

            background: #fff;

            border-radius: 15px;

            padding: 25px;

            box-shadow:
                0 8px 25px
                rgba(0,0,0,0.07);

            margin-bottom: 35px;
        }

        .album-view-header {

            display: flex;

            justify-content:
                space-between;

            align-items: center;

            gap: 15px;

            flex-wrap: wrap;

            margin-bottom: 25px;
        }

        .album-view-header h2 {

            margin: 0 0 7px;

            font-size: 29px;
        }

        .album-view-date {

            color: #2563eb;

            font-size: 14px;
        }

        .back-btn {

            display: inline-block;

            text-decoration: none;

            background: #6b7280;

            color: #fff;

            padding:
                10px 16px;

            border-radius: 8px;

            font-size: 14px;
        }

        .back-btn:hover {

            background: #4b5563;
        }

        .album-description-full {

            color: #4b5563;

            line-height: 1.7;

            margin-bottom: 25px;

            white-space: pre-line;
        }


        /* =================================================
           PHOTO GRID
        ================================================= */

        .photo-grid {

            display: grid;

            grid-template-columns:
                repeat(
                    auto-fill,
                    minmax(250px, 1fr)
                );

            gap: 18px;
        }

        .photo-card {

            background: #f3f4f6;

            border-radius: 12px;

            overflow: hidden;

            position: relative;

            cursor: pointer;
        }

        .photo-card img {

            width: 100%;

            height: 250px;

            object-fit: cover;

            display: block;

            transition:
                transform 0.3s ease;
        }

        .photo-card:hover img {

            transform: scale(1.04);
        }

        .photo-caption {

            background: #fff;

            padding: 12px;

            color: #374151;

            font-size: 14px;

            line-height: 1.5;
        }


        /* =================================================
           NO PHOTOS
        ================================================= */

        .no-photos {

            text-align: center;

            padding: 50px 20px;

            background: #f9fafb;

            border-radius: 12px;

            color: #6b7280;
        }


        /* =================================================
           LIGHTBOX
        ================================================= */

        .lightbox {

            display: none;

            position: fixed;

            z-index: 9999;

            left: 0;
            top: 0;

            width: 100%;
            height: 100%;

            background:
                rgba(0,0,0,0.92);

            align-items: center;
            justify-content: center;

            padding: 25px;
        }

        .lightbox.active {

            display: flex;
        }

        .lightbox img {

            max-width: 95%;

            max-height: 90vh;

            object-fit: contain;

            border-radius: 8px;
        }

        .lightbox-close {

            position: absolute;

            top: 20px;
            right: 30px;

            color: #fff;

            font-size: 38px;

            cursor: pointer;

            line-height: 1;
        }

        .lightbox-caption {

            position: absolute;

            bottom: 20px;

            left: 20px;
            right: 20px;

            text-align: center;

            color: #fff;

            font-size: 15px;
        }


        /* =================================================
           RESPONSIVE
        ================================================= */

        @media (max-width: 700px) {

            .page-header {
                padding: 40px 15px;
            }

            .page-header h1 {
                font-size: 30px;
            }

            .page-header p {
                font-size: 15px;
            }

            .container {
                padding:
                    30px 12px
                    45px;
            }

            .album-grid {
                grid-template-columns: 1fr;
            }

            .photo-grid {
                grid-template-columns:
                    repeat(2, 1fr);

                gap: 10px;
            }

            .photo-card img {
                height: 180px;
            }

            .album-view {
                padding: 18px;
            }

            .album-view-header h2 {
                font-size: 23px;
            }

            .lightbox {
                padding: 10px;
            }

            .lightbox img {
                max-width: 100%;
            }

            .lightbox-close {
                top: 12px;
                right: 18px;
                font-size: 32px;
            }
        }


        @media (max-width: 420px) {

            .photo-grid {
                grid-template-columns: 1fr;
            }

            .photo-card img {
                height: 230px;
            }
        }

    </style>

</head>


<body class="rhs-public-page">
<?php require_once __DIR__ . "/../includes/public_nav.php"; ?>


<!-- =====================================================
     PAGE HEADER
====================================================== -->

<div class="page-header">

    <h1>📸 School Gallery</h1>

    <p>
        Memories and events of Ranigonj High School
    </p>

</div>


<div class="container">


<?php if ($selectedAlbum): ?>

    <!-- =================================================
         SELECTED ALBUM
    ================================================== -->

    <div class="album-view">

        <div class="album-view-header">

            <div>

                <h2>
                    <?= e($selectedAlbum["title"]) ?>
                </h2>

                <?php if (!empty($selectedAlbum["event_date"])): ?>

                    <div class="album-view-date">

                        📅
                        <?= e($selectedAlbum["event_date"]) ?>

                    </div>

                <?php endif; ?>

            </div>


            <a
                href="gallery.php"
                class="back-btn"
            >
                ← All Albums
            </a>

        </div>


        <?php if (!empty($selectedAlbum["description"])): ?>

            <div class="album-description-full">

                <?= e($selectedAlbum["description"]) ?>

            </div>

        <?php endif; ?>


        <?php if (!empty($albumImages)): ?>

            <div class="photo-grid">

                <?php foreach ($albumImages as $image): ?>

                    <div
                        class="photo-card"
                        onclick="openLightbox(
                            '<?= e(
                                '../uploads/gallery/' .
                                basename($image["image_path"])
                            ) ?>',
                            '<?= e($image["caption"]) ?>'
                        )"
                    >

                        <img
                            src="../uploads/gallery/<?= e(basename($image["image_path"])) ?>"
                            alt="<?= e($image["caption"] ?: $selectedAlbum["title"]) ?>"
                            loading="lazy"
                        >

                        <?php if (!empty($image["caption"])): ?>

                            <div class="photo-caption">

                                <?= e($image["caption"]) ?>

                            </div>

                        <?php endif; ?>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="no-photos">

                <div style="font-size:45px;">
                    📷
                </div>

                <h3>
                    No Photos Available
                </h3>

                <p>
                    There are currently no published photos
                    in this album.
                </p>

            </div>

        <?php endif; ?>

    </div>


<?php else: ?>

    <!-- =================================================
         ALL ALBUMS
    ================================================== -->

    <div class="section-title">

        <h2>
            📚 Gallery Albums
        </h2>

        <p>
            Explore photos from different school events
            and activities.
        </p>

    </div>


    <?php if (!empty($albums)): ?>

        <div class="album-grid">

            <?php foreach ($albums as $album): ?>

                <div class="album-card">

                    <!-- COVER -->

                    <div class="album-cover">

                        <?php if (!empty($album["cover_image"])): ?>

                            <img
                                src="../uploads/gallery/<?= e(basename($album["cover_image"])) ?>"
                                alt="<?= e($album["title"]) ?>"
                                loading="lazy"
                            >

                        <?php else: ?>

                            <div class="no-cover">
                                📸
                            </div>

                        <?php endif; ?>


                        <div class="photo-count">

                            📷
                            <?= (int)$album["photo_count"] ?>
                            Photos

                        </div>

                    </div>


                    <!-- CONTENT -->

                    <div class="album-content">

                        <h3>
                            <?= e($album["title"]) ?>
                        </h3>


                        <?php if (!empty($album["event_date"])): ?>

                            <div class="event-date">

                                📅
                                <?= e($album["event_date"]) ?>

                            </div>

                        <?php endif; ?>


                        <?php if (!empty($album["description"])): ?>

                            <div class="album-description">

                                <?= e($album["description"]) ?>

                            </div>

                        <?php else: ?>

                            <div class="album-description">

                                Explore photos from this
                                school event.

                            </div>

                        <?php endif; ?>


                        <a
                            href="gallery.php?album_id=<?= (int)$album["id"] ?>"
                            class="view-btn"
                        >
                            📷 View Album →
                        </a>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <div class="empty">

            <div class="empty-icon">
                📸
            </div>

            <h3>
                No Gallery Albums
            </h3>

            <p>
                Gallery photos will appear here
                when they are published.
            </p>

        </div>

    <?php endif; ?>

<?php endif; ?>


</div>


<!-- =====================================================
     LIGHTBOX
====================================================== -->

<div
    class="lightbox"
    id="lightbox"
    onclick="closeLightbox(event)"
>

    <span
        class="lightbox-close"
        onclick="closeLightbox()"
    >
        &times;
    </span>


    <img
        id="lightboxImage"
        src=""
        alt="Gallery Image"
    >


    <div
        class="lightbox-caption"
        id="lightboxCaption"
    ></div>

</div>


<script>

function openLightbox(image, caption) {

    const lightbox =
        document.getElementById("lightbox");

    const imageElement =
        document.getElementById("lightboxImage");

    const captionElement =
        document.getElementById("lightboxCaption");

    imageElement.src = image;

    captionElement.textContent =
        caption || "";

    lightbox.classList.add("active");

    document.body.style.overflow = "hidden";
}


function closeLightbox(event) {

    if (
        event &&
        event.target &&
        event.target.id !== "lightbox"
    ) {
        return;
    }

    const lightbox =
        document.getElementById("lightbox");

    lightbox.classList.remove("active");

    document.getElementById(
        "lightboxImage"
    ).src = "";

    document.body.style.overflow = "";
}


/* ESC key */

document.addEventListener(
    "keydown",
    function(event) {

        if (event.key === "Escape") {

            const lightbox =
                document.getElementById("lightbox");

            lightbox.classList.remove("active");

            document.getElementById(
                "lightboxImage"
            ).src = "";

            document.body.style.overflow = "";
        }

    }
);

</script>


<?php require_once __DIR__ . "/../includes/public_footer.php"; ?>
</body>

</html>