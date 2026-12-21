<?php
/** StudioHub — Manager/Admin: payments list with totals (4.0) */
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

$user = require_manager_or_admin();
$payments = db_all('SELECT * FROM PAYMENT ORDER BY PaidAt DESC');

$totalIn = 0.0; $totalOut = 0.0;
foreach ($payments as $p) {
    if ($p['PaymentType'] === 'Refund') $totalOut += (float) $p['Amount'];
    else $totalIn += (float) $p['Amount'];
}

$pageTitle = 'المدفوعات';
require_once __DIR__ . '/../../views/header.php';
?>
<div class="page page-dark">
  <div class="container">
    <div class="page-header"><h1 class="page-title">المدفوعات</h1></div>
    <div class="grid grid-3 mb-3">
      <div class="card card-dark stat-card"><div class="stat-value" style="color:var(--success-light)"><?= money($totalIn) ?></div><div class="stat-label">إجمالي المقبوضات</div></div>
      <div class="card card-dark stat-card"><div class="stat-value" style="color:var(--danger-light)"><?= money($totalOut) ?></div><div class="stat-label">إجمالي المستردات</div></div>
      <div class="card card-dark stat-card"><div class="stat-value"><?= money($totalIn - $totalOut) ?></div><div class="stat-label">الصافي</div></div>
    </div>
    <div class="card" style="padding:0;overflow:hidden;">
      <div class="table-wrap" style="border:none;">
        <table class="data-table">
          <thead><tr><th>إيصال</th><th>الحجز</th><th>النوع</th><th>الطريقة</th><th>المبلغ</th><th>التاريخ</th></tr></thead>
          <tbody>
            <?php foreach ($payments as $p): ?>
            <tr>
              <td dir="ltr" class="num"><?= e($p['ReceiptNo']) ?></td>
              <td dir="ltr" class="small">#<?= (int) $p['BookingID'] ?></td>
              <td><span class="badge <?= $p['PaymentType'] === 'Refund' ? 'badge-danger' : 'badge-info' ?>"><?= e(payment_type_label($p['PaymentType'])) ?></span></td>
              <td><?= e(payment_method_label($p['Method'])) ?></td>
              <td class="num <?= $p['PaymentType'] === 'Refund' ? 'text-danger' : '' ?>"><?= money($p['Amount']) ?></td>
              <td class="small"><?= e(fmt_datetime($p['PaidAt'])) ?></td>
            </tr>
            <?php endforeach; ?>
            <?php if (!$payments): ?><tr><td colspan="6" class="text-center muted">لا مدفوعات</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../../views/footer.php'; ?>
