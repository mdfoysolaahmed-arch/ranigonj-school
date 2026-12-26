<?php
?>
<!DOCTYPE html>
<html lang="bn">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>আমাদের সম্পর্কে | রানীগঞ্জ উচ্চ বিদ্যালয়</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: "Noto Sans Bengali", "Segoe UI", Arial, sans-serif;
            background: #f5f8f7;
            color: #17211d;
            line-height: 1.7;
        }

        /* ================= HEADER ================= */

        .header {
            background: linear-gradient(135deg, #063f2e, #087f5b, #0ca678);
            color: #fff;
            padding: 16px 7%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 1000;
            box-shadow: 0 5px 25px rgba(0,0,0,.15);
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .logo {
            width: 55px;
            height: 55px;
            border-radius: 50%;
            background: rgba(255,255,255,.15);
            border: 2px solid rgba(255,255,255,.6);
            display: flex;
            justify-content: center;
            align-items: center;
            font-weight: 900;
            font-size: 18px;
            backdrop-filter: blur(5px);
        }

        .brand h2 {
            font-size: 19px;
        }

        .brand span {
            display: block;
            font-size: 11px;
            opacity: .8;
        }

        .home-btn {
            color: white;
            text-decoration: none;
            padding: 9px 16px;
            border-radius: 9px;
            background: rgba(255,255,255,.14);
            border: 1px solid rgba(255,255,255,.2);
            transition: .3s;
        }

        .home-btn:hover {
            background: white;
            color: #087f5b;
        }

        /* ================= HERO ================= */

        .hero {
            min-height: 330px;
            padding: 70px 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            color: white;

            background:
                linear-gradient(
                    rgba(3,55,40,.82),
                    rgba(8,127,91,.85)
                ),
                radial-gradient(circle at top, #13b27f, #063f2e);
        }

        .hero-content {
            max-width: 800px;
        }

        .hero-badge {
            display: inline-block;
            padding: 6px 15px;
            border-radius: 30px;
            background: rgba(255,255,255,.13);
            border: 1px solid rgba(255,255,255,.3);
            font-size: 12px;
            margin-bottom: 15px;
        }

        .hero h1 {
            font-size: clamp(30px, 5vw, 48px);
            margin-bottom: 12px;
            font-weight: 900;
        }

        .hero p {
            font-size: 15px;
            opacity: .9;
        }

        /* ================= MAIN ================= */

        .container {
            max-width: 1150px;
            margin: auto;
            padding: 55px 20px;
        }

        .section-title {
            text-align: center;
            margin-bottom: 35px;
        }

        .section-title span {
            color: #087f5b;
            font-size: 13px;
            font-weight: bold;
        }

        .section-title h2 {
            font-size: 30px;
            margin-top: 5px;
            color: #123c30;
        }

        /* ================= INTRO ================= */

        .intro {
            background: white;
            padding: 30px;
            border-radius: 18px;
            box-shadow: 0 8px 30px rgba(0,0,0,.06);
            margin-bottom: 35px;
            border-left: 5px solid #087f5b;
        }

        .intro h2 {
            color: #087f5b;
            margin-bottom: 12px;
        }

        .intro p {
            color: #59665f;
            font-size: 14px;
        }

        /* ================= CARDS ================= */

        .cards {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
        }

        .card {
            background: white;
            padding: 28px 22px;
            border-radius: 18px;
            text-align: center;
            box-shadow: 0 8px 28px rgba(0,0,0,.06);
            border: 1px solid #e8eeeb;
            transition: .3s;
        }

        .card:hover {
            transform: translateY(-7px);
            box-shadow: 0 15px 35px rgba(0,0,0,.1);
        }

        .icon {
            width: 65px;
            height: 65px;
            margin: auto auto 15px;
            border-radius: 18px;
            background: #e5f6ef;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 30px;
        }

        .card h3 {
            color: #087f5b;
            margin-bottom: 8px;
            font-size: 18px;
        }

        .card p {
            color: #68746e;
            font-size: 13px;
        }

        /* ================= MISSION ================= */

        .mission {
            margin-top: 45px;
            background: linear-gradient(135deg, #063f2e, #087f5b);
            color: white;
            padding: 40px;
            border-radius: 22px;
            text-align: center;
            box-shadow: 0 12px 35px rgba(0,0,0,.12);
        }

        .mission h2 {
            font-size: 27px;
            margin-bottom: 12px;
        }

        .mission p {
            max-width: 800px;
            margin: auto;
            opacity: .9;
            font-size: 14px;
        }

        /* ================= INFO ================= */

        .info-grid {
            margin-top: 45px;
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
        }

        .info-box {
            background: white;
            padding: 22px 12px;
            border-radius: 14px;
            text-align: center;
            box-shadow: 0 6px 20px rgba(0,0,0,.05);
        }

        .info-box strong {
            display: block;
            color: #087f5b;
            font-size: 24px;
        }

        .info-box span {
            font-size: 12px;
            color: #727d78;
        }

        /* ================= FOOTER ================= */

        .footer {
            background: #062f24;
            color: white;
            text-align: center;
            padding: 35px 20px;
            margin-top: 20px;
        }

        .footer h3 {
            font-size: 20px;
        }

        .footer p {
            font-size: 12px;
            color: #b8c9c2;
            margin-top: 5px;
        }

        .footer hr {
            max-width: 500px;
            margin: 18px auto;
            border: none;
            border-top: 1px solid rgba(255,255,255,.15);
        }

        .copyright {
            font-size: 11px !important;
        }

        /* ================= MOBILE ================= */

        @media (max-width: 800px) {

            .header {
                padding: 13px 15px;
            }

            .brand h2 {
                font-size: 15px;
            }

            .logo {
                width: 45px;
                height: 45px;
                font-size: 14px;
            }

            .home-btn {
                font-size: 12px;
                padding: 7px 11px;
            }

            .hero {
                min-height: 290px;
                padding: 55px 18px;
            }

            .hero h1 {
                font-size: 30px;
            }

            .container {
                padding: 40px 14px;
            }

            .cards {
                grid-template-columns: 1fr;
            }

            .info-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .mission {
                padding: 30px 20px;
            }

            .section-title h2 {
                font-size: 25px;
            }
        }

        @media (max-width: 450px) {

            .brand span {
                display: none;
            }

            .info-grid {
                grid-template-columns: 1fr 1fr;
            }

            .intro {
                padding: 22px;
            }
        }
    </style>

<link rel="stylesheet" href="../assets/css/official-public.css">
</head>

<body class="rhs-about-page">
<?php require_once __DIR__ . "/../includes/public_nav.php"; ?>


<!-- HEADER -->

<header class="header">

    <div class="brand">

        <div class="logo">
            RHS
        </div>

        <div>
            <h2>রানীগঞ্জ উচ্চ বিদ্যালয়</h2>
            <span>Ranigonj High School</span>
        </div>

    </div>

    <a href="index.php" class="home-btn">
        ← হোম
    </a>

</header>


<!-- HERO -->

<section class="hero">

    <div class="hero-content">

        <div class="hero-badge">
            🏫 আমাদের পরিচয়
        </div>

        <h1>
            রানীগঞ্জ উচ্চ বিদ্যালয়
        </h1>

        <p>
            জ্ঞান • শৃঙ্খলা • নৈতিকতা • মানবিকতা
        </p>

    </div>

</section>


<!-- MAIN -->

<main class="container">


    <!-- INTRO -->

    <div class="intro">

        <h2>
            আমাদের সম্পর্কে
        </h2>

        <p>
            রানীগঞ্জ উচ্চ বিদ্যালয় একটি ঐতিহ্যবাহী ও
            শিক্ষাবান্ধব শিক্ষা প্রতিষ্ঠান। শিক্ষার্থীদের
            আধুনিক জ্ঞান, নৈতিক মূল্যবোধ, শৃঙ্খলা ও
            মানবিক গুণাবলিতে সমৃদ্ধ করে গড়ে তোলাই
            আমাদের প্রধান লক্ষ্য।
        </p>

        <br>

        <p>
            আমরা বিশ্বাস করি, একজন শিক্ষার্থীর প্রকৃত
            সাফল্য শুধু পরীক্ষার ফলাফলের মধ্যে সীমাবদ্ধ নয়।
            শিক্ষা এমন হওয়া উচিত যা একজন শিক্ষার্থীকে
            একজন সৎ, দায়িত্বশীল ও আদর্শ মানুষ হিসেবে
            গড়ে তোলে।
        </p>

    </div>


    <!-- FEATURES -->

    <div class="section-title">

        <span>WHY US</span>

        <h2>
            আমাদের বিশেষত্ব
        </h2>

    </div>


    <div class="cards">


        <div class="card">

            <div class="icon">
                📚
            </div>

            <h3>
                মানসম্মত শিক্ষা
            </h3>

            <p>
                অভিজ্ঞ শিক্ষক ও আধুনিক শিক্ষা পদ্ধতির
                মাধ্যমে শিক্ষার্থীদের মানসম্মত শিক্ষা
                প্রদানের চেষ্টা করা হয়।
            </p>

        </div>


        <div class="card">

            <div class="icon">
                🌱
            </div>

            <h3>
                নৈতিক শিক্ষা
            </h3>

            <p>
                শিক্ষার্থীদের মধ্যে সততা, শৃঙ্খলা,
                দায়িত্ববোধ ও মানবিক মূল্যবোধ গড়ে
                তোলাকে আমরা গুরুত্ব দিই।
            </p>

        </div>


        <div class="card">

            <div class="icon">
                💡
            </div>

            <h3>
                আধুনিক প্রযুক্তি
            </h3>

            <p>
                বর্তমান সময়ের সাথে তাল মিলিয়ে
                প্রযুক্তিনির্ভর শিক্ষা ও ডিজিটাল
                ব্যবস্থাপনার দিকে আমরা এগিয়ে চলেছি।
            </p>

        </div>


    </div>


    <!-- MISSION -->

    <section class="mission">

        <h2>
            🎯 আমাদের লক্ষ্য
        </h2>

        <p>
            জ্ঞান, দক্ষতা ও নৈতিকতার সমন্বয়ে এমন
            একটি প্রজন্ম তৈরি করা যারা নিজেদের
            ভবিষ্যৎ গড়ার পাশাপাশি সমাজ ও দেশের
            উন্নয়নে গুরুত্বপূর্ণ ভূমিকা রাখতে পারে।
        </p>

    </section>


    <!-- INFORMATION -->

    <div class="section-title" style="margin-top:50px;">

        <span>OUR VALUES</span>

        <h2>
            আমাদের মূল মূল্যবোধ
        </h2>

    </div>


    <div class="info-grid">

        <div class="info-box">
            <strong>01</strong>
            <span>শৃঙ্খলা</span>
        </div>

        <div class="info-box">
            <strong>02</strong>
            <span>সততা</span>
        </div>

        <div class="info-box">
            <strong>03</strong>
            <span>দায়িত্ববোধ</span>
        </div>

        <div class="info-box">
            <strong>04</strong>
            <span>মানবিকতা</span>
        </div>

    </div>


</main>


<!-- FOOTER -->

<footer class="footer">

    <h3>
        রানীগঞ্জ উচ্চ বিদ্যালয়
    </h3>

    <p>
        Ranigonj High School
    </p>

    <p>
        জ্ঞান • শৃঙ্খলা • নৈতিকতা
    </p>

    <hr>

    <p class="copyright">
        © <?php echo date("Y"); ?>
        রানীগঞ্জ উচ্চ বিদ্যালয়।
        সর্বস্বত্ব সংরক্ষিত।
    </p>

</footer>


<?php require_once __DIR__ . "/../includes/public_footer.php"; ?>
</body>
</html>