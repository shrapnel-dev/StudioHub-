</main>
<footer style="background:var(--bg-charcoal);color:var(--text-muted);padding:24px;text-align:center;border-top:1px solid var(--border-dark);margin-top:48px;">
  <div class="container">
    <p><strong class="text-gold">StudioHub</strong> — نظام حجز جلسات التصوير</p>
    <p class="small">نظام معلومات — مشروع «تحليل وتصميم نظم المعلومات» — الدفع والإشعارات داخل النظام (demo)</p>
  </div>
</footer>
<script src="<?= e(url('assets/js/qrcode.js')) ?>"></script>
<script src="<?= e(url('assets/js/qr-init.js')) ?>"></script>
<script>
// Countdown timers for pending holds
document.querySelectorAll('.countdown[data-hold]').forEach(function (el) {
  function tick() {
    var remaining = new Date(el.dataset.hold.replace(' ', 'T') + 'Z').getTime() - Date.now();
    if (remaining <= 0) {
      el.classList.add('expired');
      el.textContent = '⏰ انتهت المهلة';
      return;
    }
    var m = Math.floor(remaining / 60000);
    var s = Math.floor((remaining % 60000) / 1000);
    el.textContent = '⏳ متبقي ' + m + ':' + String(s).padStart(2, '0') + ' لتأكيد الحجز';
  }
  tick();
  setInterval(tick, 1000);
});
// Mobile nav toggle is inline; star rating helper
document.querySelectorAll('.star-rating .star').forEach(function (star) {
  star.addEventListener('click', function () {
    var val = star.dataset.value;
    document.getElementById('review-rating').value = val;
    document.querySelectorAll('.star-rating .star').forEach(function (s) {
      s.classList.toggle('filled', Number(s.dataset.value) <= Number(val));
    });
  });
});
</script>
</body>
</html>
