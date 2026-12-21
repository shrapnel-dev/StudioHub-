<?php
/** StudioHub — Manager/Admin: management reports with date-range filter (7.0 output)
 *  All figures computed from real data via aggregate SQL — no hard-coded numbers.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../modules/reports.php';

$user = require_manager_or_admin();

$from = (string) ($_GET['from'] ?? add_days(today_str(), -30));
$to = (string) ($_GET['to'] ?? today_str());

$byStatus = report_bookings_by_status($from, $to);
$revenue = report_revenue($from, $to);
$utilization = report_studio_utilization($from, $to);
$equipmentUsage = report_equipment_usage($from, $to);
$workload = report_photographer_workload($from, $to);
$cancellation = report_cancellation_rate($from, $to);
$totalBookings = array_sum(array_column($byStatus, 'c'));

$pageTitle = 'التقارير';
require_once __DIR__ . '/../../views/header.php';
?>
<div class="page page-dark">
  <div class="container">
    <div class="page-header"><h1 class="page-title">📊 التقارير</h1><p class="page-subtitle">مخرجات معلوماتية محسوبة من البيانات الفعلية — فلتر تاريخ</p></div>

    <div class="card mb-3">
      <form method="get" class="form-row">
        <div class="form-group"><label class="form-label">من تاريخ</label><input class="form-input" type="date" name="from" value="<?= e($from) ?>"></div>
        <div class="form-group"><label class="form-label">إلى تاريخ</label><input class="form-input" type="date" name="to" value="<?= e($to) ?>"></div>
        <div class="form-group" style="display:flex;align-items:flex-end;"><button class="btn btn-primary btn-block" type="submit">عرض التقرير</button></div>
      </form>
    </div>

    <div class="grid grid-4 mb-3">
      <div class="card card-dark stat-card"><div class="stat-value"><?= (int) $totalBookings ?></div><div class="stat-label">حجوزات في الفترة</div></div>
      <div class="card card-dark stat-card"><div class="stat-value" style="color:var(--success-light)"><?= money($revenue['Deposit'] + $revenue['Balance']) ?></div><div class="stat-label">الإيرادات</div></div>
      <div class="card card-dark stat-card"><div class="stat-value" style="color:var(--danger-light)"><?= money($revenue['Refund']) ?></div><div class="stat-label">المستردات</div></div>
      <div class="card card-dark stat-card"><div class="stat-value"><?= e($cancellation['rate']) ?>%</div><div class="stat-label">معدل الإلغاء</div></div>
    </div>

    <div class="row mb-3">
      <div class="card">
        <h3>الحجوزات حسب الحالة</h3>
        <div class="detail-list mt-2">
          <?php
          $statusAr = ['Pending' => 'قيد الانتظار', 'Confirmed' => 'مؤكد', 'CheckedIn' => 'تم الحضور', 'Completed' => 'مكتمل', 'Cancelled' => 'ملغي'];
          $counts = array_column($byStatus, 'c', 'Status');
          foreach ($statusAr as $key => $ar): ?>
          <div class="detail-row"><span class="detail-label"><?= e($ar) ?></span><span class="detail-value"><?= (int) ($counts[$key] ?? 0) ?></span></div>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="card">
        <h3>التحصيل (<?= e(fmt_date_short($from)) ?> → <?= e(fmt_date_short($to)) ?>)</h3>
        <div class="detail-list mt-2">
          <div class="detail-row"><span class="detail-label">دفعات مقدمة</span><span class="detail-value text-success"><?= money($revenue['Deposit']) ?></span></div>
          <div class="detail-row"><span class="detail-label">أرصدة</span><span class="detail-value text-success"><?= money($revenue['Balance']) ?></span></div>
          <div class="detail-row"><span class="detail-label">مستردات</span><span class="detail-value text-danger"><?= money($revenue['Refund']) ?></span></div>
          <div class="detail-row" style="border-top:2px solid var(--gold);"><span class="detail-label font-bold">الصافي</span><span class="detail-value font-bold"><?= money($revenue['net']) ?></span></div>
          <div class="detail-row"><span class="detail-label">معدل الإلغاء</span><span class="detail-value"><?= e($cancellation['cancelled']) ?> من <?= e($cancellation['total']) ?> (<?= e($cancellation['rate']) ?>%)</span></div>
        </div>
      </div>
    </div>

    <div class="row">
      <div class="card">
        <h3>استخدام الاستوديوهات</h3>
        <div class="detail-list mt-2">
          <?php foreach ($utilization as $u): ?>
          <div class="detail-row">
            <span class="detail-label"><?= e($u['studio']['StudioName']) ?></span>
            <span class="detail-value"><?= e(number_format($u['hours'], 1)) ?> ساعة (<?= e($u['pct']) ?>%)</span>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="card">
        <h3>حمل المصورين</h3>
        <div class="detail-list mt-2">
          <?php if (!$workload): ?><p class="muted">لا بيانات في الفترة</p><?php endif; ?>
          <?php foreach ($workload as $w): ?>
          <div class="detail-row">
            <span class="detail-label"><?= e($w['FullName']) ?></span>
            <span class="detail-value"><?= (int) $w['sessions'] ?> جلسة / <?= e(number_format((float) $w['hours'], 1)) ?> ساعة</span>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <div class="card mt-3">
      <h3>استخدام المعدات</h3>
      <div class="table-wrap mt-2">
        <table class="data-table">
          <thead><tr><th>المعدة</th><th>الكمية المستخدمة</th><th>إيراد الإيجار</th></tr></thead>
          <tbody>
            <?php foreach ($equipmentUsage as $x): ?>
            <tr><td><?= e($x['ItemName']) ?></td><td class="num"><?= (int) $x['qty'] ?></td><td class="num"><?= money($x['revenue']) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$equipmentUsage): ?><tr><td colspan="3" class="text-center muted">لا استخدام مسجل في الفترة</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../../views/footer.php'; ?>
