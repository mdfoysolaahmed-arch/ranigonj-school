<?php
require_once __DIR__ . "/../config/database.php";
$contact = ["school_name"=>"রানীগঞ্জ উচ্চ বিদ্যালয়","school_address"=>"রানীগঞ্জ, বাংলাদেশ","school_phone"=>"","school_email"=>""];
try {
  $rows=$pdo->query("SELECT setting_key, setting_value FROM school_settings")->fetchAll(PDO::FETCH_KEY_PAIR);
  foreach($contact as $key=>$value) if(!empty($rows[$key])) $contact[$key]=$rows[$key];
} catch(Throwable $e) {}
function contact_e($v){return htmlspecialchars((string)$v,ENT_QUOTES,"UTF-8");}
?>
<!DOCTYPE html><html lang="bn"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>যোগাযোগ | রানীগঞ্জ উচ্চ বিদ্যালয়</title><link rel="stylesheet" href="../assets/css/official-public.css"><style>
.rhs-page-hero{background:linear-gradient(120deg,#123f32,#1c6049);color:#fff;padding:44px 0}.rhs-page-hero h1{color:#fff!important;margin:0 0 8px}.rhs-page-hero p{color:#e2eade;margin:0}.rhs-contact{width:min(1080px,92%);margin:34px auto 60px;display:grid;grid-template-columns:1fr 1fr;gap:20px}.rhs-contact-card{background:#fff;border:1px solid #e5e9e2;border-radius:16px;padding:26px;box-shadow:0 12px 30px rgba(15,54,39,.07)}.rhs-contact-card h2{font-size:19px;color:#123f32;margin:0 0 18px}.rhs-contact-item{padding:14px 0;border-bottom:1px solid #edf0eb}.rhs-contact-item:last-child{border:0}.rhs-contact-item small{display:block;color:#829087;margin-bottom:4px}.rhs-contact-item strong{font-size:14px;overflow-wrap:anywhere}@media(max-width:700px){.rhs-contact{grid-template-columns:1fr}}
</style></head><body class="rhs-public-page">
<?php require_once __DIR__ . "/../includes/public_nav.php"; ?>
<section class="rhs-page-hero"><div class="rhs-shell"><h1>যোগাযোগ</h1><p>বিদ্যালয় সংক্রান্ত তথ্য ও যোগাযোগের জন্য আমাদের সঙ্গে যোগাযোগ করুন।</p></div></section>
<main class="rhs-contact">
<section class="rhs-contact-card"><h2>বিদ্যালয়ের যোগাযোগের তথ্য</h2>
<div class="rhs-contact-item"><small>প্রতিষ্ঠানের নাম</small><strong><?= contact_e($contact["school_name"]) ?></strong></div>
<div class="rhs-contact-item"><small>ঠিকানা</small><strong><?= contact_e($contact["school_address"]) ?></strong></div>
<div class="rhs-contact-item"><small>ফোন</small><strong><?= $contact["school_phone"] ? contact_e($contact["school_phone"]) : "তথ্য শীঘ্রই হালনাগাদ করা হবে" ?></strong></div>
<div class="rhs-contact-item"><small>ই-মেইল</small><strong><?= $contact["school_email"] ? contact_e($contact["school_email"]) : "তথ্য শীঘ্রই হালনাগাদ করা হবে" ?></strong></div>
</section>
<section class="rhs-contact-card"><h2>সরাসরি যোগাযোগ</h2><p style="color:#66756e;line-height:1.9;font-size:14px">ভর্তি, একাডেমিক কার্যক্রম, নোটিশ অথবা অন্যান্য প্রশাসনিক বিষয়ে বিদ্যালয়ের অফিসে যোগাযোগ করুন। সঠিক ফোন নম্বর ও ই-মেইল ঠিকানা Admin Panel-এর School Settings থেকে হালনাগাদ করা যাবে।</p><a href="../index.php" style="display:inline-block;margin-top:15px;background:#123f32;color:#fff;padding:10px 16px;border-radius:8px;text-decoration:none">হোম পেজে ফিরুন</a></section>
</main>
<?php require_once __DIR__ . "/../includes/public_footer.php"; ?></body></html>