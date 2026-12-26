<?php
require_once __DIR__ . "/../config/database.php";
?>
<!DOCTYPE html><html lang="bn"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>শিক্ষার্থী কর্নার | রানীগঞ্জ উচ্চ বিদ্যালয়</title><link rel="stylesheet" href="../assets/css/official-public.css"><style>
.rhs-page-hero{background:linear-gradient(120deg,#123f32,#1c6049);color:#fff;padding:44px 0}.rhs-page-hero h1{color:#fff!important;margin:0 0 8px}.rhs-page-hero p{color:#e2eade;margin:0}.rhs-content{width:min(1080px,92%);margin:34px auto 60px}.rhs-hub-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:18px}.rhs-hub-card{background:#fff;border:1px solid #e5e9e2;border-radius:16px;padding:25px;box-shadow:0 12px 30px rgba(15,54,39,.07)}.rhs-hub-card .icon{font-size:28px}.rhs-hub-card h2{font-size:18px;color:#123f32;margin:12px 0 7px}.rhs-hub-card p{font-size:13px;color:#66756e;line-height:1.8}.rhs-hub-card a{display:inline-block;margin-top:12px;padding:9px 14px;border-radius:8px;background:#123f32;color:#fff;text-decoration:none;font-size:13px}@media(max-width:700px){.rhs-hub-grid{grid-template-columns:1fr}}
</style></head><body class="rhs-public-page">
<?php require_once __DIR__ . "/../includes/public_nav.php"; ?>
<section class="rhs-page-hero"><div class="rhs-shell"><h1>শিক্ষার্থী কর্নার</h1><p>শিক্ষার্থীদের প্রয়োজনীয় একাডেমিক তথ্য ও সেবা এক জায়গায়।</p></div></section>
<main class="rhs-content"><div class="rhs-hub-grid">
<section class="rhs-hub-card"><div class="icon">📊</div><h2>পরীক্ষার ফলাফল</h2><p>শিক্ষাবর্ষ, শ্রেণি ও পরীক্ষার তথ্য দিয়ে প্রকাশিত ফলাফল দেখুন।</p><a href="student_result.php">ফলাফল দেখুন</a></section>
<section class="rhs-hub-card"><div class="icon">📅</div><h2>ক্লাস রুটিন</h2><p>শ্রেণি অনুযায়ী প্রকাশিত ক্লাস রুটিন ও সময়সূচি দেখুন।</p><a href="routine.php">রুটিন দেখুন</a></section>
<section class="rhs-hub-card"><div class="icon">📢</div><h2>নোটিশ বোর্ড</h2><p>বিদ্যালয়ের সর্বশেষ নোটিশ ও গুরুত্বপূর্ণ ঘোষণা পড়ুন।</p><a href="notices.php">নোটিশ দেখুন</a></section>
</div></main>
<?php require_once __DIR__ . "/../includes/public_footer.php"; ?></body></html>