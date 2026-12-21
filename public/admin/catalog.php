<?php
/** StudioHub — Manager/Admin: catalogue CRUD (2.0) */
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../modules/catalogue.php';

$user = require_manager_or_admin();

$entity = (string) ($_GET['entity'] ?? 'studios');
$def = catalog_def($entity);
if (!$def) { $entity = 'studios'; $def = catalog_def('studios'); }

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate();
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
        $result = catalog_save($entity, $id, $_POST, (int) $user['UserID']);
        set_flash($result['ok'] ? 'success' : 'error', $result['ok'] ? 'تم الحفظ بنجاح' : $result['error']);
        redirect(url('admin/catalog.php?entity=' . $entity));
    } elseif ($action === 'delete') {
        $result = catalog_delete($entity, (int) ($_POST['id'] ?? 0), (int) $user['UserID']);
        set_flash($result['ok'] ? 'success' : 'error', $result['ok'] ? 'تم الحذف' : $result['error']);
        redirect(url('admin/catalog.php?entity=' . $entity));
    }
}

$rows = db_all('SELECT * FROM ' . $def['table'] . ' ORDER BY ' . $def['id'] . ' DESC');
$entities = ['studios' => 'الاستوديوهات', 'packages' => 'الباقات', 'specialties' => 'التخصصات', 'photographers' => 'المصورون', 'equipment' => 'المعدات'];

$pageTitle = 'إدارة الكتالوج';
require_once __DIR__ . '/../../views/header.php';
?>
<div class="page page-dark">
  <div class="container">
    <div class="page-header flex-between">
      <div><h1 class="page-title">إدارة الكتالوج</h1>
        <p class="page-subtitle"><span class="sample-label">بيانات تجريبية — editable / deletable</span></p></div>
      <button class="btn btn-primary" onclick="document.getElementById('edit-new').showModal()">＋ إضافة جديد</button>
    </div>
    <div class="tabs">
      <?php foreach ($entities as $key => $label): ?>
      <a class="tab <?= $entity === $key ? 'active' : '' ?>" href="<?= e(url('admin/catalog.php?entity=' . $key)) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>

    <div class="card" style="padding:0;overflow:hidden;">
      <div class="table-wrap" style="border:none;">
        <table class="data-table">
          <thead><tr>
            <?php foreach ($def['fields'] as $field => $f): ?><th><?= e($f['label']) ?></th><?php endforeach; ?>
            <th>إجراءات</th>
          </tr></thead>
          <tbody>
            <?php foreach ($rows as $row): ?>
            <tr>
              <?php foreach ($def['fields'] as $field => $f): ?>
                <td>
                  <?php
                  $val = $row[$field] ?? null;
                  if ($f['type'] === 'enum' && isset($f['options'])) $val = $f['options'][$val] ?? $val;
                  elseif ($f['type'] === 'fk') {
                    $fk = db_one('SELECT ' . $f['fkLabel'] . ' v FROM ' . $f['fkTable'] . ' WHERE ' . $f['fkId'] . ' = ?', [$val]);
                    $val = $fk['v'] ?? '—';
                  } elseif ($f['type'] === 'checkbox') $val = $val ? '✓ نشط' : '✕ غير نشط';
                  elseif (in_array($field, ['HourlyRate', 'DailyRate', 'BasePrice'], true)) $val = money_text($val);
                  echo e((string) ($val ?? '—'));
                  ?>
                </td>
              <?php endforeach; ?>
              <td><div class="table-actions">
                <button class="btn btn-sm btn-outline" onclick="document.getElementById('edit-<?= (int) $row[$def['id']] ?>').showModal()">تعديل</button>
                <form method="post" style="display:inline;" onsubmit="return confirm('هل أنت متأكد من الحذف؟')">
                  <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $row[$def['id']] ?>">
                  <button class="btn btn-sm btn-danger" type="submit">حذف</button>
                </form>
              </div></td>
            </tr>

            <dialog id="edit-<?= (int) $row[$def['id']] ?>" class="modal">
              <div class="modal-header"><span class="modal-title">تعديل — <?= e($def['label']) ?></span>
                <button class="modal-close" type="button" onclick="this.closest('dialog').close()">×</button></div>
              <form method="post">
                <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $row[$def['id']] ?>">
                <div class="modal-body">
                  <?php foreach ($def['fields'] as $field => $f): ?>
                    <?php $val = $row[$field] ?? ($f['type'] === 'checkbox' ? 1 : ''); ?>
                    <div class="form-group">
                      <label class="form-label"><?= e($f['label']) ?> <?= !empty($f['required']) ? '<span class="req">*</span>' : '' ?></label>
                      <?php if ($f['type'] === 'enum'): ?>
                        <select class="form-select" name="<?= e($field) ?>" <?= !empty($f['required']) ? 'required' : '' ?>>
                          <?php foreach ($f['options'] as $k => $label): ?><option value="<?= e($k) ?>" <?= $val === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                        </select>
                      <?php elseif ($f['type'] === 'fk'): ?>
                        <select class="form-select" name="<?= e($field) ?>">
                          <option value="">— اختر —</option>
                          <?php foreach (db_all('SELECT * FROM ' . $f['fkTable']) as $fkRow): ?>
                          <option value="<?= (int) $fkRow[$f['fkId']] ?>" <?= (int) $val === (int) $fkRow[$f['fkId']] ? 'selected' : '' ?>><?= e($fkRow[$f['fkLabel']]) ?></option>
                          <?php endforeach; ?>
                        </select>
                      <?php elseif ($f['type'] === 'checkbox'): ?>
                        <div class="checkbox-row"><input type="checkbox" name="<?= e($field) ?>" value="1" <?= $val ? 'checked' : '' ?>><label>نشط</label></div>
                      <?php elseif ($f['type'] === 'textarea'): ?>
                        <textarea class="form-textarea" name="<?= e($field) ?>"><?= e($val) ?></textarea>
                      <?php else: ?>
                        <input class="form-input" type="<?= $f['type'] === 'number' ? 'number' : 'text' ?>" name="<?= e($field) ?>" value="<?= e((string) $val) ?>" <?= !empty($f['required']) ? 'required' : '' ?> <?= $f['type'] === 'number' ? 'step="any" dir="ltr" style="text-align:left;"' : '' ?>>
                      <?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                </div>
                <div class="modal-footer">
                  <button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()">إلغاء</button>
                  <button class="btn btn-primary" type="submit">حفظ</button>
                </div>
              </form>
            </dialog>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="<?= count($def['fields']) + 1 ?>" class="text-center muted">لا توجد بيانات</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <dialog id="edit-new" class="modal">
      <div class="modal-header"><span class="modal-title">إضافة — <?= e($def['label']) ?></span>
        <button class="modal-close" type="button" onclick="this.closest('dialog').close()">×</button></div>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="save">
        <div class="modal-body">
          <?php foreach ($def['fields'] as $field => $f): ?>
            <div class="form-group">
              <label class="form-label"><?= e($f['label']) ?> <?= !empty($f['required']) ? '<span class="req">*</span>' : '' ?></label>
              <?php if ($f['type'] === 'enum'): ?>
                <select class="form-select" name="<?= e($field) ?>" <?= !empty($f['required']) ? 'required' : '' ?>>
                  <option value="">— اختر —</option>
                  <?php foreach ($f['options'] as $k => $label): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach; ?>
                </select>
              <?php elseif ($f['type'] === 'fk'): ?>
                <select class="form-select" name="<?= e($field) ?>">
                  <option value="">— اختر —</option>
                  <?php foreach (db_all('SELECT * FROM ' . $f['fkTable']) as $fkRow): ?>
                  <option value="<?= (int) $fkRow[$f['fkId']] ?>"><?= e($fkRow[$f['fkLabel']]) ?></option>
                  <?php endforeach; ?>
                </select>
              <?php elseif ($f['type'] === 'checkbox'): ?>
                <div class="checkbox-row"><input type="checkbox" name="<?= e($field) ?>" value="1" checked><label>نشط</label></div>
              <?php elseif ($f['type'] === 'textarea'): ?>
                <textarea class="form-textarea" name="<?= e($field) ?>"></textarea>
              <?php else: ?>
                <input class="form-input" type="<?= $f['type'] === 'number' ? 'number' : 'text' ?>" name="<?= e($field) ?>" <?= !empty($f['required']) ? 'required' : '' ?> <?= $f['type'] === 'number' ? 'step="any" dir="ltr" style="text-align:left;"' : '' ?>>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()">إلغاء</button>
          <button class="btn btn-primary" type="submit">حفظ</button>
        </div>
      </form>
    </dialog>
  </div>
</div>
<?php require_once __DIR__ . '/../../views/footer.php'; ?>
