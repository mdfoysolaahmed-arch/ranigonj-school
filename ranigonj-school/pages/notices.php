<?php
require_once "../config/database.php";

$stmt = $pdo->query("
    SELECT
        id,
        title,
        description,
        notice_file,
        publish_date,
        expiry_date,
        is_important
    FROM notices
    WHERE status = 'published'
      AND publish_date <= CURDATE()
      AND (
          expiry_date IS NULL
          OR expiry_date >= CURDATE()
      )
    ORDER BY is_important DESC, publish_date DESC, id DESC
");

$notices = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="bn">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Notices | Ranigonj High School</title>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, "Noto Sans Bengali", sans-serif;
    background: #f4f7fb;
    color: #1f2937;
}

.container {
    max-width: 1100px;
    margin: 40px auto;
    padding: 20px;
}

.header {
    text-align: center;
    margin-bottom: 30px;
}

.header h1 {
    margin: 0;
    color: #0f766e;
    font-size: 34px;
}

.header p {
    color: #64748b;
    margin-top: 8px;
}

.notice-list {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.notice {
    background: white;
    border-radius: 14px;
    padding: 22px;
    border-left: 5px solid #0f766e;
    box-shadow: 0 5px 20px rgba(0,0,0,0.06);
}

.notice.important {
    border-left-color: #dc2626;
    background: #fffafa;
}

.notice-top {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    align-items: flex-start;
}

.notice-title {
    margin: 0;
    font-size: 20px;
    color: #111827;
}

.important-badge {
    background: #fee2e2;
    color: #b91c1c;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
    white-space: nowrap;
}

.date {
    margin-top: 9px;
    color: #64748b;
    font-size: 13px;
}

.description {
    margin-top: 15px;
    line-height: 1.7;
    white-space: pre-line;
    color: #374151;
}

.file-btn {
    display: inline-block;
    margin-top: 16px;
    padding: 10px 16px;
    background: #0f766e;
    color: white;
    text-decoration: none;
    border-radius: 8px;
    font-weight: bold;
    font-size: 14px;
}

.file-btn:hover {
    background: #115e59;
}

.empty {
    background: white;
    text-align: center;
    padding: 50px 20px;
    border-radius: 15px;
    color: #64748b;
}

.empty-icon {
    font-size: 45px;
    margin-bottom: 10px;
}

@media (max-width: 600px) {

    .container {
        margin: 15px auto;
        padding: 12px;
    }

    .header h1 {
        font-size: 27px;
    }

    .notice {
        padding: 18px;
    }

    .notice-top {
        flex-direction: column;
    }

    .notice-title {
        font-size: 18px;
    }

}

</style>

</head>

<body class="rhs-public-page">
<?php require_once __DIR__ . "/../includes/public_nav.php"; ?>

<div class="container">

    <div class="header">

        <h1>📢 School Notices</h1>

        <p>
            Ranigonj High School-এর সর্বশেষ নোটিশসমূহ
        </p>

    </div>


    <?php if (empty($notices)): ?>

        <div class="empty">

            <div class="empty-icon">📭</div>

            <h2>কোনো Notice পাওয়া যায়নি</h2>

            <p>
                বর্তমানে প্রকাশিত কোনো Notice নেই।
            </p>

        </div>

    <?php else: ?>

        <div class="notice-list">

            <?php foreach ($notices as $notice): ?>

                <div
                    class="notice <?= $notice["is_important"] ? "important" : "" ?>"
                >

                    <div class="notice-top">

                        <div>

                            <h2 class="notice-title">

                                <?= htmlspecialchars(
                                    $notice["title"]
                                ) ?>

                            </h2>

                            <div class="date">

                                📅 প্রকাশ:
                                <?= date(
                                    "d M Y",
                                    strtotime($notice["publish_date"])
                                ) ?>

                                <?php if (!empty($notice["expiry_date"])): ?>

                                    &nbsp; | &nbsp;

                                    শেষ:
                                    <?= date(
                                        "d M Y",
                                        strtotime($notice["expiry_date"])
                                    ) ?>

                                <?php endif; ?>

                            </div>

                        </div>


                        <?php if ($notice["is_important"]): ?>

                            <span class="important-badge">
                                ⭐ গুরুত্বপূর্ণ
                            </span>

                        <?php endif; ?>

                    </div>


                    <?php if (!empty($notice["description"])): ?>

                        <div class="description">

                            <?= htmlspecialchars(
                                $notice["description"]
                            ) ?>

                        </div>

                    <?php endif; ?>


                    <?php if (!empty($notice["notice_file"])): ?>

                        <a
                            class="file-btn"
                            href="../uploads/notices/<?= htmlspecialchars(
                                $notice["notice_file"]
                            ) ?>"
                            target="_blank"
                        >
                            📎 Notice File দেখুন
                        </a>

                    <?php endif; ?>

                </div>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</div>

<?php require_once __DIR__ . "/../includes/public_footer.php"; ?>
</body>

</html>