<?php
/** StudioHub — Front Desk: payments list (4.0 output) */
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

$user = require_role('frontdesk', 'admin');
$payments = db_all('SELECT * FROM PAYMENT ORDER BY PaidAt DESC');

$totalDeposits = 0.0; $totalBalance = 0.0; $totalRefunds = 0.0;
foreach ($payments as $p) {
    if ($p['PaymentType'] === 'Deposit') $totalDeposits += (float) $p['Amount'];
    elseif ($p['PaymentType'] === 'Balance') $totalBalance += (float) $p['Amount'];
    else $totalRefunds += (float) $p['Amount'];
}

$pageTitle = 'المدفوعات';
require_once __DIR__ . '/../../views/header.php';
?>
<div class="page page-dark">
  <div class="container">
    <div class="page-header"><h1 class="page-title">💳 المدفوعات</h1></div>
    <div class="grid grid-3 mb-3">
      <div class="card card-dark stat-card"><div class="stat-value" style="color:var(--success-light)"><?= money($totalDeposits) ?></div><div class="stat-label">الدفعات المقدمة</div></div>
      <div class="card card-dark stat-card"><div class="stat-value" style="color:var(--info-light)"><?= money($totalBalance) ?></div><div class="stat-label">الأرصدة المستلمة</div></div>
      <div class="card card-dark stat-card"><div class="stat-value" style="color:var(--danger-light)"><?= money($totalRefunds) ?></div><div class="stat-label">المستردات</div></div>
    </div>
    <div class="card" style="padding:0;overflow:hidden;">
      <?php if (!$payments): ?><div class="empty-state"><div class="empty-icon">💳</div><h3>لا مدفوعات</h3></div><?php endif; ?>
      <?php if ($payments): ?>
      <div class="table-wrap" style="border:none;">
        <table class="data-table">
          <thead><tr><th>إيصال</th><th>الحجز</th><th>النوع</th><th>الطريقة</th><th>المبلغ</th><th>التاريخ</th></tr></thead>
          <tbody>
            <?php foreach ($payments as $p): ?>
            <tr>
              <td dir="ltr" class="num"><?= e($p['ReceiptNo']) ?></td>
              <td dir="ltr" class="small">#<?= (int) $p['BookingID'] ?></td>
              <td><span class="badge <?= $p['PaymentType'] === 'Refund' ? 'badge-danger' : ($p['PaymentType'] === 'Deposit' ? 'badge-warning' : 'badge-info') ?>"><?= e(payment_type_label($p['PaymentType'])) ?></span></td>
              <td><?= e(payment_method_label($p['Method'])) ?></td>
              <td class="num <?= $p['PaymentType'] === 'Refund' ? 'text-danger' : 'text-success' ?>"><?= $p['PaymentType'] === 'Refund' ? '−' : '+' ?><?= money($p['Amount']) ?></td>
              <td class="small"><?= e(fmt_datetime($p['PaidAt'])) ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../../views/footer.php'; ?>
