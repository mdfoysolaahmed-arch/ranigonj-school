<footer class="rhs-site-footer">
  <div class="rhs-shell rhs-footer-grid">
    <div><div class="rhs-footer-brand">রানীগঞ্জ উচ্চ বিদ্যালয়</div><p>জ্ঞান, শৃঙ্খলা ও মানবিক মূল্যবোধে আলোকিত মানুষ গড়ার প্রত্যয়ে।</p></div>
    <div><h3>গুরুত্বপূর্ণ লিংক</h3><a href="../index.php">হোম</a><a href="about.php">আমাদের সম্পর্কে</a><a href="teachers.php">শিক্ষকবৃন্দ</a><a href="notices.php">নোটিশ</a></div>
    <div><h3>একাডেমিক</h3><a href="routine.php">ক্লাস রুটিন</a><a href="student_result.php">পরীক্ষার ফলাফল</a><a href="students.php">শিক্ষার্থী কর্নার</a><a href="gallery.php">ফটো গ্যালারি</a></div>
    <div><h3>যোগাযোগ</h3><a href="contact.php">যোগাযোগের তথ্য</a><p>রানীগঞ্জ, বাংলাদেশ</p></div>
  </div>
  <div class="rhs-footer-bottom"><div class="rhs-shell">© <?= date("Y") ?> রানীগঞ্জ উচ্চ বিদ্যালয়। সর্বস্বত্ব সংরক্ষিত।</div></div>
</footer>
<script src="../assets/js/rhs-interactions.js" defer></script>
<script>
document.addEventListener('click',function(event){
  if(!event.target.closest('.rhs-site-header')) document.body.classList.remove('rhs-menu-open');
});
</script>
