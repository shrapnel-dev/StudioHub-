<?php
/** StudioHub — Manager/Admin: audit log viewer (7.0 control/feedback) */
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../modules/reports.php';

$user = require_manager_or_admin();
$logs = audit_log_recent(200);

$pageTitle = 'سجل التدقيق';
require_once __DIR__ . '/../../views/header.php';
?>
<div class="page page-dark">
  <div class="container">
    <div class="page-header"><h1 class="page-title">📋 سجل التدقيق</h1><p class="page-subtitle">آخر 200 حدث مسجل — who, action, target, time</p></div>
    <div class="card" style="padding:0;overflow:hidden;">
      <div class="table-wrap" style="border:none;">
        <table class="data-table">
          <thead><tr><th>الوقت</th><th>المستخدم</th><th>الإجراء</th><th>الجدول</th><th>المعرف</th></tr></thead>
          <tbody>
            <?php foreach ($logs as $l): ?>
            <tr>
              <td class="small"><?= e(fmt_datetime($l['CreatedAt'])) ?></td>
              <td><?= e($l['FullName'] ?? $l['Username'] ?? $l['UserID'] ?? 'system') ?></td>
              <td><span class="badge badge-neutral"><?= e($l['Action']) ?></span></td>
              <td class="small"><?= e($l['TargetTable'] ?? '—') ?></td>
              <td dir="ltr" class="small num"><?= e($l['RecordID'] ?? '—') ?></td>
            </tr>
            <?php endforeach; ?>
            <?php if (!$logs): ?><tr><td colspan="5" class="text-center muted">لا سجلات</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../../views/footer.php'; ?>
