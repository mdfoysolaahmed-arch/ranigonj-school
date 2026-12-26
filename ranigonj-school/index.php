<?php

require_once __DIR__ . "/config/database.php";

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

function e($value)
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function bnMonth($date)
{
    $months = [
        "Jan" => "জানু",
        "Feb" => "ফেব্রু",
        "Mar" => "মার্চ",
        "Apr" => "এপ্রিল",
        "May" => "মে",
        "Jun" => "জুন",
        "Jul" => "জুলাই",
        "Aug" => "আগস্ট",
        "Sep" => "সেপ্টে",
        "Oct" => "অক্টো",
        "Nov" => "নভে",
        "Dec" => "ডিসে"
    ];

    $month = date("M", strtotime($date));

    return $months[$month] ?? $month;
}


/*
|--------------------------------------------------------------------------
| School Settings
|--------------------------------------------------------------------------
*/

$settings = [
    "school_name"    => "রানীগঞ্জ উচ্চ বিদ্যালয়",
    "school_address" => "রানীগঞ্জ, বাংলাদেশ",
    "school_phone"   => "",
    "school_email"   => "",
    "school_website" => "",
    "school_logo"    => ""
];

try {

    $stmt = $pdo->query("
        SELECT setting_key, setting_value
        FROM school_settings
    ");

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $row) {

        if (array_key_exists($row["setting_key"], $settings)) {

            $settings[$row["setting_key"]] =
                $row["setting_value"];

        }
    }

} catch (PDOException $e) {

    // Default settings will be used.

}


/*
|--------------------------------------------------------------------------
| Principal
|--------------------------------------------------------------------------
*/

$principal = [
    "name"        => "প্রধান শিক্ষক",
    "designation" => "প্রধান শিক্ষক",
    "photo"       => "",
    "message"     => "শিক্ষা জাতির মেরুদণ্ড। একজন শিক্ষার্থীকে শুধু পরীক্ষায় ভালো ফলাফল করলেই হবে না, তাকে একজন সৎ, দায়িত্বশীল ও মানবিক মানুষ হিসেবে গড়ে উঠতে হবে।"
];

try {

    $stmt = $pdo->query("
        SELECT
            name,
            designation,
            photo,
            message
        FROM principal
        WHERE id = 1
        LIMIT 1
    ");

    $principalData =
        $stmt->fetch(PDO::FETCH_ASSOC);

    if ($principalData) {

        $principal = array_merge(
            $principal,
            $principalData
        );

    }

} catch (PDOException $e) {

    // Default principal information will be used.

}


/*
|--------------------------------------------------------------------------
| Homepage Data
|--------------------------------------------------------------------------
*/

$homeNotices = [];
$homeNews = [];


try {

    /*
    |--------------------------------------------------------------------------
    | Latest Notices
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->query("
        SELECT
            id,
            title,
            description,
            notice_file,
            publish_date,
            is_important
        FROM notices
        WHERE status = 'active'
          AND publish_date <= CURDATE()
          AND (
              expiry_date IS NULL
              OR expiry_date >= CURDATE()
          )
        ORDER BY
            is_important DESC,
            publish_date DESC,
            id DESC
        LIMIT 3
    ");

    $homeNotices =
        $stmt->fetchAll(PDO::FETCH_ASSOC);


    /*
    |--------------------------------------------------------------------------
    | Latest News
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->query("
        SELECT
            id,
            title,
            short_description,
            featured_image,
            publish_date
        FROM news
        WHERE status = 'published'
          AND publish_date <= CURDATE()
        ORDER BY
            publish_date DESC,
            id DESC
        LIMIT 3
    ");

    $homeNews =
        $stmt->fetchAll(PDO::FETCH_ASSOC);


} catch (PDOException $e) {

    $homeNotices = [];
    $homeNews = [];

}


/*
|--------------------------------------------------------------------------
| Dynamic Paths
|--------------------------------------------------------------------------
*/

$schoolName =
    $settings["school_name"] ?: "রানীগঞ্জ উচ্চ বিদ্যালয়";

$schoolAddress =
    $settings["school_address"] ?: "রানীগঞ্জ, বাংলাদেশ";

$schoolPhone =
    $settings["school_phone"] ?? "";

$schoolEmail =
    $settings["school_email"] ?? "";

$schoolWebsite =
    $settings["school_website"] ?? "";

$schoolLogo =
    !empty($settings["school_logo"])
        ? "uploads/settings/" .
          basename($settings["school_logo"])
        : "assets/images/logo.png";


$principalPhoto =
    !empty($principal["photo"])
        ? "uploads/principal/" .
          basename($principal["photo"])
        : "";


/*
|--------------------------------------------------------------------------
| Principal Message
|--------------------------------------------------------------------------
*/

$principalMessage =
    $principal["message"]
    ?: "শিক্ষা জাতির মেরুদণ্ড। একজন শিক্ষার্থীকে শুধু পরীক্ষায় ভালো ফলাফল করলেই হবে না, তাকে একজন সৎ, দায়িত্বশীল ও মানবিক মানুষ হিসেবে গড়ে উঠতে হবে।";

?>

<!DOCTYPE html>

<html lang="bn">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<meta
    name="description"
    content="<?= e($schoolName) ?> - জ্ঞান, শৃঙ্খলা ও নৈতিকতার মাধ্যমে আলোকিত মানুষ গড়ার প্রত্যয়"
>

<meta
    name="theme-color"
    content="#071b33"
>

<title>
    <?= e($schoolName) ?> | Ranigonj High School
</title>


<!-- =========================================================
     FONT
========================================================= -->

<link
    rel="preconnect"
    href="https://fonts.googleapis.com"
>

<link
    rel="preconnect"
    href="https://fonts.gstatic.com"
    crossorigin
>

<link
    href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@300;400;500;600;700;800&display=swap"
    rel="stylesheet"
>


<style>

/* =========================================================
   GLOBAL
========================================================= */

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

html {
    scroll-behavior: smooth;
}

body {
    font-family:
        "Noto Sans Bengali",
        Arial,
        sans-serif;

    background: #f5f8fc;
    color: #172033;
    line-height: 1.7;
}

a {
    text-decoration: none;
    color: inherit;
}

img {
    max-width: 100%;
}

.container {
    width: min(1180px, 92%);
    margin: auto;
}


/* =========================================================
   TOP BAR
========================================================= */

.topbar {
    background: #06182d;
    color: #dbeafe;
    font-size: 13px;
}

.topbar-inner {
    min-height: 38px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
}

.topbar-left,
.topbar-right {
    display: flex;
    align-items: center;
    gap: 18px;
}

.topbar span {
    opacity: .9;
}


/* =========================================================
   HEADER
========================================================= */

.header {
    position: sticky;
    top: 0;
    z-index: 1000;

    background: rgba(255,255,255,.96);

    backdrop-filter: blur(14px);

    border-bottom: 1px solid #e8edf4;
}

.header-inner {
    width: min(1180px, 92%);
    min-height: 82px;
    margin: auto;

    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
}


/* LOGO */

.logo-area {
    display: flex;
    align-items: center;
    gap: 13px;
}

.logo-box {
    width: 58px;
    height: 58px;

    border-radius: 16px;

    background:
        linear-gradient(
            145deg,
            #0b3a68,
            #0a6b57
        );

    display: flex;
    align-items: center;
    justify-content: center;

    overflow: hidden;

    box-shadow:
        0 8px 22px rgba(7,48,85,.18);
}

.logo-box img {
    width: 100%;
    height: 100%;
    object-fit: contain;
}

.logo-fallback {
    color: #fff;
    font-size: 18px;
    font-weight: 800;
}

.school-name h2 {
    color: #09233f;
    font-size: 20px;
    line-height: 1.3;
}

.school-name p {
    color: #6b7280;
    font-size: 12px;
}


/* =========================================================
   NAVBAR
========================================================= */

.navbar {
    background: #fff;
    border-bottom: 1px solid #e9eef5;
}

.nav-inner {
    width: min(1180px, 92%);
    margin: auto;
}

.nav-inner ul {
    list-style: none;

    display: flex;
    align-items: center;
    justify-content: center;

    gap: 4px;
}

.nav-inner a {
    display: block;

    padding: 12px 15px;

    color: #465468;

    font-size: 13px;
    font-weight: 600;

    border-radius: 9px;

    transition: .25s;
}

.nav-inner a:hover,
.nav-inner a.active {
    color: #075e54;
    background: #edf9f5;
}

.mobile-menu-btn {
    display: none;

    width: 44px;
    height: 44px;

    border: 0;
    border-radius: 11px;

    background: #082542;
    color: #fff;

    font-size: 21px;

    cursor: pointer;
}


/* =========================================================
   HERO
========================================================= */

.hero {
    min-height: 600px;

    position: relative;

    display: flex;
    align-items: center;

    overflow: hidden;

    background:
        radial-gradient(circle at 82% 24%, rgba(198,164,92,.22), transparent 24%),
        radial-gradient(circle at 12% 90%, rgba(39,135,102,.28), transparent 30%),
        linear-gradient(118deg, #092d25 0%, #0b4939 54%, #102f2a 100%);

}

.hero::before {
    content: "";

    position: absolute;

    width: 430px;
    height: 430px;

    border-radius: 50%;

    right: -120px;
    top: -120px;

    background: rgba(255,255,255,.07);
}

.hero::after {
    content: "";

    position: absolute;

    width: 280px;
    height: 280px;

    border-radius: 50%;

    left: -130px;
    bottom: -130px;

    background: rgba(37,211,163,.09);
}

.hero-content {
    position: relative;
    z-index: 2;

    width: min(1180px, 92%);
    margin: auto;

    color: #fff;
}

.welcome-badge {
    display: inline-flex;
    align-items: center;

    padding: 7px 14px;

    border: 1px solid rgba(255,255,255,.22);
    border-radius: 50px;

    background: rgba(255,255,255,.09);

    backdrop-filter: blur(10px);

    font-size: 13px;

    margin-bottom: 18px;
}

.hero h1 {
    max-width: 750px;

    font-size: clamp(35px, 6vw, 65px);

    line-height: 1.2;

    letter-spacing: -1px;

    font-weight: 800;
}

.hero-line {
    width: 75px;
    height: 4px;

    border-radius: 10px;

    background: #39d6a1;

    margin: 21px 0 13px;
}

.hero-subtitle {
    color: #b7f2df;

    font-size: 17px;
    font-weight: 600;

    letter-spacing: 2px;
}

.hero-description {
    max-width: 650px;

    color: #dbe7f3;

    font-size: 16px;

    margin-top: 17px;
}

.hero-buttons {
    display: flex;
    gap: 12px;

    margin-top: 28px;

    flex-wrap: wrap;
}

.btn {
    display: inline-flex;

    align-items: center;
    justify-content: center;

    padding: 12px 19px;

    border-radius: 10px;

    font-size: 13px;
    font-weight: 700;

    transition: .25s;
}

.primary-btn {
    background: #39d6a1;
    color: #052b2a;

    box-shadow:
        0 10px 25px rgba(57,214,161,.2);
}

.primary-btn:hover {
    transform: translateY(-2px);
}

.secondary-btn {
    color: #fff;

    border: 1px solid rgba(255,255,255,.28);

    background: rgba(255,255,255,.08);
}

.secondary-btn:hover {
    background: rgba(255,255,255,.16);
}


/* =========================================================
   QUICK CARDS
========================================================= */

.quick-section {
    position: relative;
    margin-top: -55px;
    z-index: 10;
}

.quick-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 14px;
}

.quick-card {
    background: rgba(255,255,255,.97);

    border: 1px solid #edf1f6;

    border-radius: 15px;

    padding: 19px;

    display: flex;
    align-items: center;

    gap: 14px;

    box-shadow:
        0 12px 35px rgba(16,40,65,.10);

    transition: .25s;
}

.quick-card:hover {
    transform: translateY(-5px);

    box-shadow:
        0 18px 40px rgba(16,40,65,.15);
}

.quick-icon {
    width: 48px;
    height: 48px;

    flex-shrink: 0;

    border-radius: 13px;

    background: #edf8f5;

    display: flex;
    align-items: center;
    justify-content: center;

    font-size: 23px;
}

.quick-card h3 {
    font-size: 15px;
    margin-bottom: 2px;
}

.quick-card p {
    color: #7a8596;
    font-size: 11px;
}


/* =========================================================
   SECTION COMMON
========================================================= */

.section {
    padding: 90px 0;
}

.section-header {
    text-align: center;

    max-width: 650px;

    margin: 0 auto 38px;
}

.section-label {
    color: #0a8a70;

    font-size: 11px;
    font-weight: 800;

    letter-spacing: 2px;

    text-transform: uppercase;
}

.section-header h2 {
    margin-top: 7px;

    color: #10263f;

    font-size: clamp(25px, 4vw, 35px);

    line-height: 1.35;
}

.section-header p {
    margin-top: 9px;

    color: #758093;

    font-size: 14px;
}


/* =========================================================
   NOTICE + PRINCIPAL
========================================================= */

.update-section {
    padding: 85px 0 70px;
}

.update-grid {
    display: grid;

    grid-template-columns:
        1.1fr .9fr;

    gap: 25px;
}

.panel {
    background: #fff;

    border: 1px solid #e9eef4;

    border-radius: 20px;

    overflow: hidden;

    box-shadow:
        0 10px 35px rgba(20,44,70,.06);
}

.panel-head {
    padding: 22px 24px;

    border-bottom: 1px solid #edf1f5;

    display: flex;

    align-items: center;
    justify-content: space-between;
}

.panel-title {
    display: flex;
    align-items: center;

    gap: 12px;
}

.panel-icon {
    width: 43px;
    height: 43px;

    border-radius: 12px;

    background: #eef8f5;

    display: flex;
    align-items: center;
    justify-content: center;

    font-size: 21px;
}

.panel-title span {
    color: #7c8796;

    font-size: 10px;
    font-weight: 800;

    letter-spacing: 1.5px;

    text-transform: uppercase;
}

.panel-title h2 {
    color: #10263f;

    font-size: 19px;

    line-height: 1.3;
}

.view-all {
    color: #087b64;

    font-size: 12px;
    font-weight: 700;
}


/* =========================================================
   NOTICE
========================================================= */

.notice-list {
    padding: 8px 22px 15px;
}

.notice-item {
    display: flex;

    gap: 15px;

    padding: 17px 2px;

    border-bottom: 1px solid #edf1f5;
}

.notice-item:last-child {
    border-bottom: 0;
}

.notice-date {
    width: 52px;
    height: 58px;

    flex-shrink: 0;

    border-radius: 11px;

    background: #f0f8f6;

    display: flex;
    flex-direction: column;

    align-items: center;
    justify-content: center;

    color: #087b64;
}

.notice-date strong {
    font-size: 19px;
    line-height: 1;
}

.notice-date span {
    font-size: 9px;
    margin-top: 3px;
}

.notice-text {
    min-width: 0;
}

.notice-text h3 {
    color: #26364b;

    font-size: 14px;

    line-height: 1.5;

    margin-bottom: 3px;
}

.notice-text p {
    color: #7b8594;

    font-size: 11px;

    line-height: 1.7;
}

.important-badge {
    display: inline-block;

    color: #b45309;
    background: #fff5dd;

    padding: 2px 7px;

    border-radius: 20px;

    font-size: 9px;

    margin-right: 4px;
}

.notice-file-btn {
    display: inline-block;

    color: #0a8068;

    font-size: 10px;
    font-weight: 700;

    margin-top: 5px;
}

.no-notice {
    padding: 45px 20px;

    text-align: center;

    color: #758093;
}

.no-notice div {
    font-size: 35px;
    margin-bottom: 7px;
}

.no-notice strong {
    font-size: 13px;
}

.no-notice p {
    font-size: 11px;
    margin-top: 4px;
}

.all-notice {
    display: block;

    margin: 0 22px 20px;

    padding: 11px;

    text-align: center;

    background: #f1f8f6;

    color: #087b64;

    border-radius: 9px;

    font-size: 12px;
    font-weight: 700;
}


/* =========================================================
   PRINCIPAL
========================================================= */

.principal-body {
    padding: 25px;
}

.principal-top {
    display: flex;

    gap: 18px;

    align-items: center;

    margin-bottom: 20px;
}

.principal-photo {
    width: 86px;
    height: 86px;

    flex-shrink: 0;

    border-radius: 50%;

    background:
        linear-gradient(
            145deg,
            #e7f6f1,
            #d9eaf3
        );

    display: flex;
    align-items: center;
    justify-content: center;

    font-size: 38px;

    overflow: hidden;
}

.principal-photo img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.principal-name h3 {
    color: #172b43;

    font-size: 17px;
}

.principal-name p {
    color: #7b8594;

    font-size: 11px;
}

.principal-body blockquote {
    position: relative;

    padding: 18px 20px;

    border-left: 3px solid #39cfa0;

    background: #f7fafc;

    border-radius: 0 10px 10px 0;

    color: #596577;

    font-size: 13px;

    line-height: 1.9;
}

.principal-sign {
    margin-top: 18px;
}

.principal-sign strong {
    display: block;

    color: #18314d;

    font-size: 13px;
}

.principal-sign span {
    color: #8a93a1;

    font-size: 10px;
}


/* =========================================================
   NEWS & EVENTS
========================================================= */

.news-section {
    background: #eef4f7;
    padding: 80px 0;
}

.news-grid {
    display: grid;

    grid-template-columns:
        repeat(3, 1fr);

    gap: 22px;
}

.news-card {
    background: #fff;

    border-radius: 17px;

    overflow: hidden;

    border: 1px solid #e7edf2;

    box-shadow:
        0 8px 28px rgba(20,44,70,.06);

    transition: .25s;
}

.news-card:hover {
    transform: translateY(-6px);

    box-shadow:
        0 18px 38px rgba(20,44,70,.12);
}

.news-image-wrap {
    position: relative;

    height: 205px;

    background: #e7edf2;

    overflow: hidden;
}

.news-image {
    width: 100%;
    height: 100%;

    object-fit: cover;

    transition: .35s;
}

.news-card:hover .news-image {
    transform: scale(1.04);
}

.news-no-image {
    height: 100%;

    display: flex;
    align-items: center;
    justify-content: center;

    font-size: 48px;

    color: #9aa6b5;
}

.news-date-badge {
    position: absolute;

    left: 13px;
    bottom: 13px;

    padding: 5px 9px;

    border-radius: 7px;

    background: rgba(5,25,43,.85);

    color: #fff;

    font-size: 10px;

    backdrop-filter: blur(8px);
}

.news-body {
    padding: 20px;
}

.news-body h3 {
    color: #172b43;

    font-size: 17px;

    line-height: 1.5;

    margin-bottom: 8px;
}

.news-body p {
    color: #758093;

    font-size: 12px;

    line-height: 1.8;

    min-height: 43px;
}

.news-read {
    display: inline-flex;

    margin-top: 13px;

    color: #087b64;

    font-size: 12px;
    font-weight: 800;
}

.news-empty {
    grid-column: 1 / -1;

    padding: 55px 20px;

    background: #fff;

    text-align: center;

    border-radius: 15px;

    color: #7b8594;
}


/* =========================================================
   ABOUT
========================================================= */

.about-section {
    padding: 90px 0;
}

.about-grid {
    display: grid;

    grid-template-columns:
        1fr 1fr 1fr;

    gap: 20px;
}

.about-card {
    position: relative;

    padding: 28px;

    background: #fff;

    border: 1px solid #e9eef4;

    border-radius: 17px;

    box-shadow:
        0 8px 25px rgba(20,44,70,.05);

    transition: .25s;
}

.about-card:hover {
    transform: translateY(-5px);
}

.about-number {
    position: absolute;

    right: 20px;
    top: 18px;

    color: #e7edf2;

    font-size: 35px;

    font-weight: 800;
}

.about-icon {
    width: 52px;
    height: 52px;

    display: flex;
    align-items: center;
    justify-content: center;

    border-radius: 14px;

    background: #edf8f5;

    font-size: 24px;

    margin-bottom: 18px;
}

.about-card h3 {
    color: #19324d;

    font-size: 17px;

    margin-bottom: 7px;
}

.about-card p {
    color: #778294;

    font-size: 12px;

    line-height: 1.9;
}


/* =========================================================
   RESULT CTA
========================================================= */

.result-cta {
    padding: 0 0 85px;
}

.result-box {
    position: relative;

    overflow: hidden;

    padding: 35px 40px;

    border-radius: 20px;

    background:
        linear-gradient(
            120deg,
            #06223e,
            #075a58
        );

    color: #fff;

    display: flex;

    align-items: center;
    justify-content: space-between;

    gap: 25px;
}

.result-box::after {
    content: "";

    position: absolute;

    width: 220px;
    height: 220px;

    border-radius: 50%;

    right: -80px;
    top: -100px;

    background: rgba(255,255,255,.06);
}

.result-content {
    position: relative;
    z-index: 2;
}

.result-content span {
    color: #8ee8ca;

    font-size: 10px;
    font-weight: 800;

    letter-spacing: 2px;
}

.result-content h2 {
    margin-top: 5px;

    font-size: 25px;
}

.result-content p {
    margin-top: 5px;

    color: #cbdde6;

    font-size: 12px;
}

.result-btn {
    position: relative;
    z-index: 3;

    flex-shrink: 0;

    padding: 12px 19px;

    border-radius: 9px;

    background: #39d6a1;

    color: #062b2b;

    font-size: 12px;
    font-weight: 800;
}


/* =========================================================
   CONTACT
========================================================= */

.contact-section {
    padding: 80px 0;

    background: #fff;

    border-top: 1px solid #edf1f5;
}

.contact-grid {
    display: grid;

    grid-template-columns:
        repeat(3, 1fr);

    gap: 18px;
}

.contact-card {
    text-align: center;

    padding: 27px 20px;

    border: 1px solid #e9eef4;

    border-radius: 15px;

    transition: .25s;
}

.contact-card:hover {
    border-color: #bde8da;

    transform: translateY(-3px);
}

.contact-icon {
    width: 48px;
    height: 48px;

    margin: 0 auto 12px;

    border-radius: 13px;

    background: #eef8f5;

    display: flex;
    align-items: center;
    justify-content: center;

    font-size: 22px;
}

.contact-card h3 {
    color: #19324d;

    font-size: 15px;
}

.contact-card p {
    color: #7c8796;

    font-size: 12px;

    margin-top: 4px;
}


/* =========================================================
   FOOTER
========================================================= */

.footer {
    background: #06182d;

    color: #fff;

    padding: 55px 0 25px;
}

.footer-content {
    width: min(1180px, 92%);
    margin: auto;

    text-align: center;
}

.footer-brand {
    display: inline-flex;

    align-items: center;

    gap: 12px;

    text-align: left;
}

.footer-logo {
    width: 52px;
    height: 52px;

    border-radius: 13px;

    background: #fff;

    overflow: hidden;

    display: flex;
    align-items: center;
    justify-content: center;
}

.footer-logo img {
    width: 100%;
    height: 100%;
    object-fit: contain;
}

.footer-brand h3 {
    font-size: 17px;
}

.footer-brand p {
    color: #91a5b8;

    font-size: 10px;
}

.footer-motto {
    color: #72d9bc;

    font-size: 12px;

    margin-top: 18px;
}

.footer-links {
    margin-top: 20px;

    display: flex;

    align-items: center;
    justify-content: center;

    gap: 22px;

    flex-wrap: wrap;
}

.footer-links a {
    color: #bdcbd7;

    font-size: 11px;

    transition: .2s;
}

.footer-links a:hover {
    color: #6fe0c0;
}

.footer hr {
    border: 0;

    border-top: 1px solid rgba(255,255,255,.08);

    margin: 28px 0 18px;
}

.copyright {
    color: #8ea0b1;

    font-size: 10px;
}

.system-text {
    color: #536b80;

    font-size: 9px;

    margin-top: 5px;
}


/* =========================================================
   MOBILE
========================================================= */

@media (max-width: 950px) {

    .nav-inner ul {
        gap: 0;
    }

    .nav-inner a {
        padding: 11px 9px;
        font-size: 11px;
    }

    .quick-grid {
        grid-template-columns:
            repeat(2, 1fr);
    }

    .update-grid {
        grid-template-columns: 1fr;
    }

    .news-grid {
        grid-template-columns:
            repeat(2, 1fr);
    }

}


@media (max-width: 700px) {

    .topbar {
        display: none;
    }

    .header-inner {
        min-height: 70px;
    }

    .logo-box {
        width: 48px;
        height: 48px;
        border-radius: 13px;
    }

    .school-name h2 {
        font-size: 16px;
    }

    .school-name p {
        font-size: 9px;
    }

    .mobile-menu-btn {
        display: block;
    }

    .navbar {
        display: none;
    }

    .navbar.menu-open {
        display: block;
    }

    .nav-inner {
        width: 100%;
    }

    .nav-inner ul {
        display: block;
        padding: 8px 12px;
    }

    .nav-inner li {
        margin: 2px 0;
    }

    .nav-inner a {
        padding: 11px 13px;
        font-size: 13px;
    }

    .hero {
        min-height: 570px;
    }

    .hero-content {
        padding: 60px 0 85px;
    }

    .hero h1 {
        font-size: 38px;
    }

    .hero-description {
        font-size: 13px;
    }

    .quick-section {
        margin-top: -30px;
    }

    .quick-grid {
        grid-template-columns: 1fr 1fr;
        gap: 9px;
    }

    .quick-card {
        padding: 13px;
        gap: 9px;
    }

    .quick-icon {
        width: 40px;
        height: 40px;
        font-size: 19px;
    }

    .quick-card h3 {
        font-size: 12px;
    }

    .quick-card p {
        font-size: 9px;
    }

    .section {
        padding: 60px 0;
    }

    .update-section {
        padding: 60px 0 45px;
    }

    .panel-head {
        padding: 18px;
    }

    .notice-list {
        padding: 6px 17px 12px;
    }

    .principal-body {
        padding: 20px;
    }

    .news-section {
        padding: 60px 0;
    }

    .news-grid {
        grid-template-columns: 1fr;
    }

    .news-image-wrap {
        height: 210px;
    }

    .about-section {
        padding: 60px 0;
    }

    .about-grid {
        grid-template-columns: 1fr;
    }

    .result-cta {
        padding-bottom: 60px;
    }

    .result-box {
        padding: 28px 22px;

        flex-direction: column;

        align-items: flex-start;
    }

    .result-content h2 {
        font-size: 21px;
    }

    .contact-section {
        padding: 60px 0;
    }

    .contact-grid {
        grid-template-columns: 1fr;
    }

    .footer {
        padding-top: 45px;
    }

}


@media (max-width: 400px) {

    .quick-grid {
        grid-template-columns: 1fr;
    }

    .hero h1 {
        font-size: 32px;
    }

    .hero-buttons {
        flex-direction: column;
        align-items: stretch;
    }

    .btn {
        width: 100%;
    }

    .principal-top {
        align-items: flex-start;
    }

}


/* =========================================================
   OFFICIAL HERITAGE REDESIGN — HERO & NAV POLISH
   Existing page sections and PHP data bindings are preserved.
========================================================= */
.hero {
    min-height: 620px;
    isolation: isolate;
}
.hero::before {
    width: 560px;
    height: 560px;
    right: -145px;
    top: -180px;
    border: 1px solid rgba(226, 203, 151, .22);
    background: radial-gradient(circle, rgba(223,197,139,.13), rgba(255,255,255,0) 68%);
}
.hero::after {
    width: 390px;
    height: 390px;
    left: -170px;
    bottom: -205px;
    border: 1px solid rgba(220,194,133,.18);
    background: radial-gradient(circle, rgba(220,194,133,.10), transparent 70%);
}
.hero-inner {
    position: relative;
    z-index: 2;
    width: min(1180px, 92%);
    margin: auto;
    display: grid;
    grid-template-columns: minmax(0, 1.2fr) minmax(280px, .8fr);
    align-items: center;
    gap: 44px;
    padding: 76px 0 105px;
}
.hero-content {
    width: 100%;
    margin: 0;
    padding: 0;
}
.welcome-badge {
    color: #f3e7c8;
    border-color: rgba(221,197,143,.35);
    background: rgba(255,255,255,.07);
    letter-spacing: .2px;
}
.hero h1 {
    max-width: 760px;
    color: #fffdf7;
    letter-spacing: -.7px;
    text-wrap: balance;
}
.hero-line {
    width: 88px;
    height: 3px;
    background: #d7bd7d;
    margin: 24px 0 15px;
}
.hero-subtitle {
    color: #e3d1a5;
    font-size: 13px;
    letter-spacing: 3px;
}
.hero-description {
    color: rgba(250,249,241,.82);
    max-width: 570px;
}
.primary-btn {
    color: #17372d;
    background: linear-gradient(135deg, #e7d29a, #c7a75f);
    box-shadow: 0 12px 28px rgba(5,20,15,.22);
}
.primary-btn:hover {
    background: #f0dfb2;
}
.secondary-btn {
    border-color: rgba(231,210,154,.55);
    color: #f7f0df;
    background: rgba(255,255,255,.045);
}
.secondary-btn:hover {
    background: rgba(255,255,255,.12);
}
.hero-emblem {
    position: relative;
    min-height: 350px;
    display: grid;
    place-items: center;
}
.emblem-card {
    position: relative;
    z-index: 2;
    width: min(100%, 340px);
    min-height: 350px;
    padding: 28px 25px 24px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    color: #f8f2e3;
    border: 1px solid rgba(229,208,157,.55);
    border-radius: 170px 170px 24px 24px;
    background: linear-gradient(155deg, rgba(250,247,235,.13), rgba(255,255,255,.035));
    box-shadow: 0 28px 70px rgba(0,0,0,.22), inset 0 0 0 7px rgba(255,255,255,.025);
    backdrop-filter: blur(10px);
}
.emblem-topline, .emblem-bottomline {
    color: #dfc98f;
    font-size: 9px;
    letter-spacing: 2px;
    font-weight: 800;
}
.emblem-logo {
    width: 132px;
    height: 132px;
    margin: 20px 0 17px;
    display: grid;
    place-items: center;
    padding: 10px;
    border-radius: 50%;
    border: 1px solid rgba(231,210,154,.75);
    background: #fffdf5;
    box-shadow: 0 10px 32px rgba(0,0,0,.18);
    overflow: hidden;
}
.emblem-logo img {
    width: 100%;
    height: 100%;
    object-fit: contain;
}
.emblem-fallback {
    width: 100%;
    height: 100%;
    place-items: center;
    color: #164b3b;
    font: 800 30px Arial, sans-serif;
}
.emblem-divider {
    width: 54px;
    height: 1px;
    margin-bottom: 13px;
    background: #d7bd7d;
}
.emblem-card strong {
    font-size: 17px;
    line-height: 1.5;
}
.emblem-caption {
    margin-top: 5px;
    color: #e6d9b8;
    font-size: 11px;
}
.emblem-bottomline {
    margin-top: 18px;
    font-size: 8px;
}
.emblem-orbit {
    position: absolute;
    border: 1px solid rgba(224,201,147,.22);
    border-radius: 50%;
    pointer-events: none;
}
.emblem-orbit-one {
    width: 390px;
    height: 390px;
}
.emblem-orbit-two {
    width: 445px;
    height: 445px;
    border-style: dashed;
    opacity: .6;
}
.emblem-note {
    position: absolute;
    z-index: 3;
    right: -4px;
    bottom: 9px;
    padding: 9px 14px;
    color: #e9d8ac;
    border: 1px solid rgba(231,210,154,.35);
    border-radius: 30px;
    background: rgba(5,34,27,.72);
    font: italic 11px Georgia, serif;
}
.navbar {
    border-bottom-color: #e7e1d1;
}
.nav-inner a:hover, .nav-inner a.active {
    color: #174b3b;
    background: #f2f0e5;
}
@media (max-width: 950px) {
    .hero-inner {
        grid-template-columns: minmax(0, 1fr) 280px;
        gap: 22px;
    }
    .emblem-card {
        width: 270px;
        min-height: 310px;
    }
    .emblem-logo {
        width: 110px;
        height: 110px;
    }
    .emblem-orbit-one { width: 320px; height: 320px; }
    .emblem-orbit-two { width: 360px; height: 360px; }
}
@media (max-width: 700px) {
    .hero {
        min-height: auto;
    }
    .hero-inner {
        grid-template-columns: 1fr;
        gap: 22px;
        padding: 58px 0 82px;
    }
    .hero-content {
        padding: 0;
    }
    .hero h1 {
        font-size: clamp(34px, 9vw, 43px);
    }
    .hero-emblem {
        min-height: 275px;
        margin-top: 4px;
    }
    .emblem-card {
        width: 235px;
        min-height: 265px;
        padding: 20px 18px;
    }
    .emblem-logo {
        width: 88px;
        height: 88px;
        margin: 13px 0;
    }
    .emblem-card strong { font-size: 15px; }
    .emblem-orbit-one { width: 275px; height: 275px; }
    .emblem-orbit-two { width: 310px; height: 310px; }
    .emblem-note {
        right: 0;
        bottom: -4px;
        font-size: 9px;
    }
}

</style>

    <link rel="stylesheet" href="assets/css/official-public.css">
</head>


<body class="rhs-home-page">


<!-- =========================================================
     TOP BAR
========================================================= -->

<div class="topbar">

    <div class="container topbar-inner">

        <div class="topbar-left">

            <span>
                📚 জ্ঞান • শৃঙ্খলা • নৈতিকতা
            </span>

        </div>

        <div class="topbar-right">

            <span>
                🏫 Official School Website
            </span>

            <span>
                📅 <?= date("Y") ?>
            </span>

        </div>

    </div>

</div>



<!-- =========================================================
     HEADER
========================================================= -->

<header class="header">

    <div class="header-inner">

        <a
            href="index.php"
            class="logo-area"
        >

            <div class="logo-box">

                <img
                    src="<?= e($schoolLogo) ?>"
                    alt="<?= e($schoolName) ?> Logo"
                    onerror="
                        this.style.display='none';
                        this.nextElementSibling.style.display='flex';
                    "
                >

                <span
                    class="logo-fallback"
                    style="display:none;"
                >
                    RHS
                </span>

            </div>

            <div class="school-name">

                <h2>
                    <?= e($schoolName) ?>
                </h2>

                <p>
                    Ranigonj High School
                </p>

            </div>

        </a>


        <button
            class="mobile-menu-btn"
            onclick="toggleMenu()"
            aria-label="Menu"
        >
            ☰
        </button>

    </div>

</header>



<!-- =========================================================
     NAVIGATION
========================================================= -->

<nav
    class="navbar"
    id="mainNavbar"
>

    <div class="nav-inner">

        <ul>

            <li>
                <a
                    href="index.php"
                    class="active"
                >
                    🏠 হোম
                </a>
            </li>

            <li>
                <a href="pages/about.php">
                    🏫 আমাদের সম্পর্কে
                </a>
            </li>

            <li>
                <a href="pages/teachers.php">
                    👨‍🏫 শিক্ষকবৃন্দ
                </a>
            </li>

            <li>
                <a href="#">
                    🎓 শিক্ষার্থী
                </a>
            </li>

            <li>
                <a href="pages/notices.php">
                    📢 নোটিশ
                </a>
            </li>

            <li>
                <a href="pages/news.php">
                    📰 News & Events
                </a>
            </li>

            <li>
                <a href="pages/student_result.php">
                    📊 ফলাফল
                </a>
            </li>

            <li>
                <a href="#contact">
                    📞 যোগাযোগ
                </a>
            </li>

        </ul>

    </div>

</nav>



<!-- =========================================================
     HERO
========================================================= -->

<section class="hero">

    <div class="hero-inner">

    <div class="hero-content">

        <div class="welcome-badge">
            🌿 আপনাকে স্বাগতম
        </div>

        <h1>
            <?= e($schoolName) ?>
        </h1>

        <div class="hero-line"></div>

        <p class="hero-subtitle">
            RANIGONJ HIGH SCHOOL
        </p>

        <p class="hero-description">

            জ্ঞান, শৃঙ্খলা ও নৈতিকতার মাধ্যমে
            <br>

            আলোকিত মানুষ গড়ার প্রত্যয়ে
            আমরা এগিয়ে চলেছি।

        </p>

        <div class="hero-buttons">

            <a
                href="pages/about.php"
                class="btn primary-btn"
            >
                🏫 আমাদের সম্পর্কে
            </a>

            <a
                href="result.php"
                class="btn secondary-btn"
            >
                📊 ফলাফল দেখুন
            </a>

        </div>

    </div>

    <div class="hero-emblem" aria-label="School identity">
        <div class="emblem-orbit emblem-orbit-one"></div>
        <div class="emblem-orbit emblem-orbit-two"></div>
        <div class="emblem-card">
            <div class="emblem-topline">ESTABLISHED IN LEARNING</div>
            <div class="emblem-logo">
                <img
                    src="<?= e($schoolLogo) ?>"
                    alt="<?= e($schoolName) ?> Logo"
                    onerror="this.style.display='none'; this.nextElementSibling.style.display='grid';"
                >
                <span class="emblem-fallback" style="display:none;">RHS</span>
            </div>
            <div class="emblem-divider"></div>
            <strong>রানীগঞ্জ উচ্চ বিদ্যালয়</strong>
            <span class="emblem-caption">জ্ঞান • শৃঙ্খলা • মানবিকতা</span>
            <div class="emblem-bottomline">RANIGONJ HIGH SCHOOL</div>
        </div>
        <div class="emblem-note">A place to learn, grow & lead</div>
    </div>

    </div>

</section>



<!-- =========================================================
     QUICK ACCESS
========================================================= -->

<section class="quick-section">

    <div class="container quick-grid">

        <a
            href="pages/teachers.php"
            class="quick-card"
        >

            <div class="quick-icon">
                👨‍🏫
            </div>

            <div>

                <h3>
                    শিক্ষকবৃন্দ
                </h3>

                <p>
                    আমাদের শিক্ষকগণ
                </p>

            </div>

        </a>


        <a
            href="pages/notices.php"
            class="quick-card"
        >

            <div class="quick-icon">
                📢
            </div>

            <div>

                <h3>
                    নোটিশ
                </h3>

                <p>
                    সর্বশেষ নোটিশ
                </p>

            </div>

        </a>


        <a
            href="pages/news.php"
            class="quick-card"
        >

            <div class="quick-icon">
                📰
            </div>

            <div>

                <h3>
                    News & Events
                </h3>

                <p>
                    সর্বশেষ সংবাদ
                </p>

            </div>

        </a>


        <a
            href="result.php"
            class="quick-card"
        >

            <div class="quick-icon">
                📊
            </div>

            <div>

                <h3>
                    ফলাফল
                </h3>

                <p>
                    ফলাফল দেখুন
                </p>

            </div>

        </a>

    </div>

</section>



<!-- =========================================================
     NOTICE + PRINCIPAL
========================================================= -->

<section class="update-section">

    <div class="container update-grid">


        <!-- NOTICE -->

        <div class="panel">

            <div class="panel-head">

                <div class="panel-title">

                    <div class="panel-icon">
                        📢
                    </div>

                    <div>

                        <span>
                            Latest Updates
                        </span>

                        <h2>
                            সর্বশেষ নোটিশ
                        </h2>

                    </div>

                </div>

                <a
                    href="pages/notices.php"
                    class="view-all"
                >
                    সব দেখুন →
                </a>

            </div>


            <div class="notice-list">

                <?php if (!empty($homeNotices)): ?>

                    <?php foreach ($homeNotices as $notice): ?>

                        <div class="notice-item">

                            <div class="notice-date">

                                <strong>
                                    <?= date(
                                        "d",
                                        strtotime(
                                            $notice["publish_date"]
                                        )
                                    ) ?>
                                </strong>

                                <span>
                                    <?= bnMonth(
                                        $notice["publish_date"]
                                    ) ?>
                                </span>

                            </div>


                            <div class="notice-text">

                                <h3>

                                    <?php if (
                                        !empty(
                                            $notice["is_important"]
                                        )
                                    ): ?>

                                        <span
                                            class="important-badge"
                                        >
                                            ⭐ গুরুত্বপূর্ণ
                                        </span>

                                    <?php endif; ?>

                                    <?= e(
                                        $notice["title"]
                                    ) ?>

                                </h3>


                                <?php if (
                                    !empty(
                                        $notice["description"]
                                    )
                                ): ?>

                                    <p>

                                        <?= e(
                                            mb_strimwidth(
                                                strip_tags(
                                                    $notice["description"]
                                                ),
                                                0,
                                                145,
                                                "..."
                                            )
                                        ) ?>

                                    </p>

                                <?php endif; ?>


                                <?php if (
                                    !empty(
                                        $notice["notice_file"]
                                    )
                                ): ?>

                                    <a
                                        href="uploads/notices/<?= e(
                                            basename(
                                                $notice["notice_file"]
                                            )
                                        ) ?>"
                                        target="_blank"
                                        class="notice-file-btn"
                                    >
                                        📄 Notice দেখুন
                                    </a>

                                <?php endif; ?>

                            </div>

                        </div>

                    <?php endforeach; ?>

                <?php else: ?>

                    <div class="no-notice">

                        <div>
                            📭
                        </div>

                        <strong>
                            বর্তমানে কোনো প্রকাশিত নোটিশ নেই।
                        </strong>

                        <p>
                            নতুন নোটিশ প্রকাশিত হলে এখানে দেখা যাবে।
                        </p>

                    </div>

                <?php endif; ?>

            </div>


            <a
                href="pages/notices.php"
                class="all-notice"
            >
                সকল নোটিশ দেখুন →
            </a>

        </div>



        <!-- PRINCIPAL -->

        <div class="panel">

            <div class="panel-head">

                <div class="panel-title">

                    <div class="panel-icon">
                        👨‍🏫
                    </div>

                    <div>

                        <span>
                            Head Teacher's Message
                        </span>

                        <h2>
                            প্রধান শিক্ষকের বক্তব্য
                        </h2>

                    </div>

                </div>

            </div>


            <div class="principal-body">

                <div class="principal-top">

                    <div class="principal-photo">

                        <?php if (
                            !empty($principalPhoto)
                        ): ?>

                            <img
                                src="<?= e($principalPhoto) ?>"
                                alt="<?= e($principal["name"]) ?>"
                                onerror="
                                    this.style.display='none';
                                    this.parentElement.innerHTML='👨‍🏫';
                                "
                            >

                        <?php else: ?>

                            👨‍🏫

                        <?php endif; ?>

                    </div>


                    <div class="principal-name">

                        <h3>
                            <?= e(
                                $principal["name"]
                            ) ?>
                        </h3>

                        <p>
                            <?= e(
                                $principal["designation"]
                            ) ?>
                        </p>

                    </div>

                </div>


                <blockquote>

                    <?= nl2br(
                        e($principalMessage)
                    ) ?>

                </blockquote>


                <div class="principal-sign">

                    <strong>
                        <?= e(
                            $principal["name"]
                        ) ?>
                    </strong>

                    <span>
                        <?= e(
                            $principal["designation"]
                        ) ?>
                    </span>

                </div>

            </div>

        </div>

    </div>

</section>



<!-- =========================================================
     NEWS & EVENTS
========================================================= -->

<section class="news-section">

    <div class="container">

        <div class="section-header">

            <span class="section-label">
                Latest News
            </span>

            <h2>
                সংবাদ ও ইভেন্ট
            </h2>

            <p>
                বিদ্যালয়ের সর্বশেষ সংবাদ, অনুষ্ঠান ও কার্যক্রম
            </p>

        </div>


        <div class="news-grid">

            <?php if (!empty($homeNews)): ?>

                <?php foreach ($homeNews as $news): ?>

                    <article class="news-card">

                        <div class="news-image-wrap">

                            <?php if (
                                !empty(
                                    $news["featured_image"]
                                )
                            ): ?>

                                <img
                                    src="uploads/news/<?= e(
                                        basename(
                                            $news["featured_image"]
                                        )
                                    ) ?>"
                                    alt="<?= e(
                                        $news["title"]
                                    ) ?>"
                                    class="news-image"
                                    loading="lazy"
                                >

                            <?php else: ?>

                                <div class="news-no-image">
                                    📰
                                </div>

                            <?php endif; ?>


                            <div class="news-date-badge">

                                📅

                                <?= e(
                                    date(
                                        "d M Y",
                                        strtotime(
                                            $news["publish_date"]
                                        )
                                    )
                                ) ?>

                            </div>

                        </div>


                        <div class="news-body">

                            <h3>
                                <?= e(
                                    $news["title"]
                                ) ?>
                            </h3>


                            <p>

                                <?= e(
                                    mb_strimwidth(
                                        strip_tags(
                                            $news[
                                                "short_description"
                                            ] ?? ""
                                        ),
                                        0,
                                        125,
                                        "..."
                                    )
                                ) ?>

                            </p>


                            <a
                                href="pages/news.php?id=<?= (int)$news["id"] ?>"
                                class="news-read"
                            >
                                বিস্তারিত দেখুন →
                            </a>

                        </div>

                    </article>

                <?php endforeach; ?>

            <?php else: ?>

                <div class="news-empty">

                    📰

                    <br>

                    <strong>
                        এখনো কোনো News প্রকাশিত হয়নি।
                    </strong>

                </div>

            <?php endif; ?>

        </div>

    </div>

</section>



<!-- =========================================================
     ABOUT
========================================================= -->

<section class="about-section">

    <div class="container">

        <div class="section-header">

            <span class="section-label">
                Our School
            </span>

            <h2>
                একটি সুন্দর ভবিষ্যৎ গড়ার শিক্ষাঙ্গন
            </h2>

            <p>
                শিক্ষার্থীদের জ্ঞান, দক্ষতা ও নৈতিকতার বিকাশে আমাদের অঙ্গীকার
            </p>

        </div>


        <div class="about-grid">


            <div class="about-card">

                <div class="about-number">
                    01
                </div>

                <div class="about-icon">
                    🏫
                </div>

                <h3>
                    শিক্ষার পরিবেশ
                </h3>

                <p>
                    শিক্ষার্থীদের জন্য একটি সুন্দর,
                    নিরাপদ ও শিক্ষাবান্ধব পরিবেশ তৈরি
                    করাই আমাদের অন্যতম লক্ষ্য।
                </p>

            </div>


            <div class="about-card">

                <div class="about-number">
                    02
                </div>

                <div class="about-icon">
                    📚
                </div>

                <h3>
                    মানসম্মত শিক্ষা
                </h3>

                <p>
                    আধুনিক শিক্ষা পদ্ধতি ও অভিজ্ঞ
                    শিক্ষকদের মাধ্যমে শিক্ষার্থীদের
                    মানসম্মত শিক্ষা প্রদানের চেষ্টা করা হয়।
                </p>

            </div>


            <div class="about-card">

                <div class="about-number">
                    03
                </div>

                <div class="about-icon">
                    🌟
                </div>

                <h3>
                    উজ্জ্বল ভবিষ্যৎ
                </h3>

                <p>
                    শিক্ষার্থীদের প্রতিভা ও সম্ভাবনা বিকাশের
                    মাধ্যমে তাদের উজ্জ্বল ভবিষ্যৎ গড়ার
                    লক্ষ্যে আমরা কাজ করছি।
                </p>

            </div>

        </div>

    </div>

</section>



<!-- =========================================================
     RESULT CTA
========================================================= -->

<section class="result-cta">

    <div class="container">

        <div class="result-box">

            <div class="result-content">

                <span>
                    STUDENT RESULT
                </span>

                <h2>
                    পরীক্ষার ফলাফল সহজেই দেখুন
                </h2>

                <p>
                    Academic Year, Class, Examination ও Roll Number ব্যবহার করে
                    Published Result খুঁজে দেখুন।
                </p>

            </div>


            <a
                href="result.php"
                class="result-btn"
            >
                📊 ফলাফল দেখুন →
            </a>

        </div>

    </div>

</section>



<!-- =========================================================
     CONTACT
========================================================= -->

<section
    class="contact-section"
    id="contact"
>

    <div class="container">

        <div class="section-header">

            <span class="section-label">
                Contact Us
            </span>

            <h2>
                যোগাযোগ করুন
            </h2>

            <p>
                যেকোনো প্রয়োজনে বিদ্যালয় কর্তৃপক্ষের সাথে যোগাযোগ করুন।
            </p>

        </div>


        <div class="contact-grid">


            <div class="contact-card">

                <div class="contact-icon">
                    📍
                </div>

                <h3>
                    ঠিকানা
                </h3>

                <p>
                    <?= nl2br(
                        e($schoolAddress)
                    ) ?>
                </p>

            </div>


            <div class="contact-card">

                <div class="contact-icon">
                    📞
                </div>

                <h3>
                    ফোন
                </h3>

                <p>

                    <?php if (!empty($schoolPhone)): ?>

                        <a
                            href="tel:<?= e($schoolPhone) ?>"
                        >
                            <?= e($schoolPhone) ?>
                        </a>

                    <?php else: ?>

                        বিদ্যালয় অফিস

                    <?php endif; ?>

                </p>

            </div>


            <div class="contact-card">

                <div class="contact-icon">
                    ✉️
                </div>

                <h3>
                    ই-মেইল
                </h3>

                <p>

                    <?php if (!empty($schoolEmail)): ?>

                        <a
                            href="mailto:<?= e($schoolEmail) ?>"
                        >
                            <?= e($schoolEmail) ?>
                        </a>

                    <?php else: ?>

                        বিদ্যালয় কর্তৃপক্ষ

                    <?php endif; ?>

                </p>

            </div>

        </div>

    </div>

</section>



<!-- =========================================================
     FOOTER
========================================================= -->

<footer class="footer">

    <div class="footer-content">

        <div class="footer-brand">

            <div class="footer-logo">

                <img
                    src="<?= e($schoolLogo) ?>"
                    alt="<?= e($schoolName) ?> Logo"
                    onerror="
                        this.style.display='none';
                    "
                >

            </div>

            <div>

                <h3>
                    <?= e($schoolName) ?>
                </h3>

                <p>
                    Ranigonj High School
                </p>

            </div>

        </div>


        <p class="footer-motto">
            জ্ঞান • শৃঙ্খলা • নৈতিকতা
        </p>


        <div class="footer-links">

            <a href="index.php">
                হোম
            </a>

            <a href="pages/about.php">
                আমাদের সম্পর্কে
            </a>

            <a href="pages/teachers.php">
                শিক্ষকবৃন্দ
            </a>

            <a href="pages/notices.php">
                নোটিশ
            </a>

            <a href="pages/news.php">
                News
            </a>

            <a href="result.php">
                ফলাফল
            </a>

        </div>


        <hr>


        <p class="copyright">

            © <?= date("Y") ?>

            <?= e($schoolName) ?>।

            সর্বস্বত্ব সংরক্ষিত।

        </p>


        <p class="system-text">

            School Management & Information System

        </p>

    </div>

</footer>



<!-- =========================================================
     JAVASCRIPT
========================================================= -->

<script>

function toggleMenu()
{
    const navbar =
        document.getElementById("mainNavbar");

    navbar.classList.toggle("menu-open");
}


document
    .querySelectorAll(".navbar a")
    .forEach(function(link)
    {

        link.addEventListener(
            "click",
            function()
            {

                document
                    .getElementById("mainNavbar")
                    .classList.remove(
                        "menu-open"
                    );

            }
        );

    });


document.addEventListener(
    "click",
    function(event)
    {

        const navbar =
            document.getElementById("mainNavbar");

        const button =
            document.querySelector(
                ".mobile-menu-btn"
            );

        if (
            window.innerWidth <= 700 &&
            navbar.classList.contains("menu-open") &&
            !navbar.contains(event.target) &&
            !button.contains(event.target)
        ) {

            navbar.classList.remove(
                "menu-open"
            );

        }

    }
);

</script>


<script src="assets/js/rhs-interactions.js" defer></script>
</body>

</html>