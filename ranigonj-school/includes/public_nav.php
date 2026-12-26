<?php
/* Shared public navigation. Uses existing school settings when available. */
$publicSchoolName = "রানীগঞ্জ উচ্চ বিদ্যালয়";
$publicSchoolLogo = "../assets/images/logo.png";
try {
    if (isset($pdo)) {
        $publicSettings = $pdo->query("SELECT setting_key, setting_value FROM school_settings")->fetchAll(PDO::FETCH_KEY_PAIR);
        if (!empty($publicSettings["school_name"])) $publicSchoolName = $publicSettings["school_name"];
        if (!empty($publicSettings["school_logo"])) $publicSchoolLogo = "../" . ltrim($publicSettings["school_logo"], "/");
    }
} catch (Throwable $e) {}
$currentPublicPage = basename($_SERVER["PHP_SELF"] ?? "");
?>
<link rel="stylesheet" href="../assets/css/official-public.css">
<header class="rhs-site-header">
  <div class="rhs-topline"><div class="rhs-shell rhs-topline-inner"><span>জ্ঞান • শৃঙ্খলা • মানবিকতা</span><span>অফিসিয়াল ওয়েবসাইট</span></div></div>
  <div class="rhs-shell rhs-brand-row">
    <a class="rhs-brand" href="../index.php">
      <img src="<?= htmlspecialchars($publicSchoolLogo, ENT_QUOTES, 'UTF-8') ?>" alt="School Logo" onerror="this.src='../assets/images/school-logo.png'">
      <span><strong><?= htmlspecialchars($publicSchoolName, ENT_QUOTES, 'UTF-8') ?></strong><small>RANIGONJ HIGH SCHOOL</small></span>
    </a>
    <button class="rhs-menu-toggle" type="button" aria-label="মেনু খুলুন" aria-expanded="false" onclick="document.body.classList.toggle('rhs-menu-open');this.setAttribute('aria-expanded',document.body.classList.contains('rhs-menu-open'))"><span></span><span></span><span></span></button>
    <nav class="rhs-main-nav" aria-label="প্রধান মেনু">
      <a class="<?= $currentPublicPage === 'index.php' ? 'is-active' : '' ?>" href="../index.php">হোম</a>
      <a class="<?= $currentPublicPage === 'about.php' ? 'is-active' : '' ?>" href="about.php">আমাদের সম্পর্কে</a>
      <a class="<?= $currentPublicPage === 'teachers.php' ? 'is-active' : '' ?>" href="teachers.php">শিক্ষকবৃন্দ</a>
      <a class="<?= $currentPublicPage === 'students.php' ? 'is-active' : '' ?>" href="students.php">শিক্ষার্থী</a>
      <a class="<?= $currentPublicPage === 'notices.php' ? 'is-active' : '' ?>" href="notices.php">নোটিশ</a>
      <a class="<?= $currentPublicPage === 'routine.php' ? 'is-active' : '' ?>" href="routine.php">রুটিন</a>
      <a class="<?= $currentPublicPage === 'gallery.php' ? 'is-active' : '' ?>" href="gallery.php">গ্যালারি</a>
      <a class="<?= $currentPublicPage === 'contact.php' ? 'is-active' : '' ?>" href="contact.php">যোগাযোগ</a>
      <a class="rhs-result-link" href="student_result.php">ফলাফল দেখুন</a>
    </nav>
  </div>
</header>
