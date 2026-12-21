<?php
/** StudioHub — Manager/Admin: user management (activate/deactivate, create) */
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

$user = require_manager_or_admin();

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate();
    $action = $_POST['action'] ?? '';
    if ($action === 'toggle') {
        $id = (int) ($_POST['userId'] ?? 0);
        if ($id === (int) $user['UserID']) {
            set_flash('error', 'لا يمكنك تعطيل حسابك الحالي');
        } else {
            db_exec('UPDATE USER_ACCOUNT SET IsActive = 1 - IsActive WHERE UserID = ?', [$id]);
            $u = db_one('SELECT IsActive FROM USER_ACCOUNT WHERE UserID = ?', [$id]);
            audit_log((int) $user['UserID'], $u['IsActive'] ? 'USER_ACTIVATED' : 'USER_DEACTIVATED', 'USER_ACCOUNT', (string) $id);
            set_flash('success', $u['IsActive'] ? 'تم تفعيل المستخدم' : 'تم تعطيل المستخدم');
        }
    } elseif ($action === 'create') {
        $name = trim((string) ($_POST['fullName'] ?? ''));
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $role = (string) ($_POST['role'] ?? 'client');
        if ($name === '' || $username === '' || strlen($password) < 6) {
            $error = 'الاسم واسم المستخدم وكلمة مرور (6+ أحرف) مطلوبة';
        } elseif (!in_array($role, ['client', 'frontdesk', 'photographer', 'manager', 'admin'], true)) {
            $error = 'الدور غير صالح';
        } elseif (db_one('SELECT UserID FROM USER_ACCOUNT WHERE Username = ?', [$username])) {
            $error = 'اسم المستخدم مستخدم بالفعل';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $newId = db_insert(
                'INSERT INTO USER_ACCOUNT (Username, PasswordHash, Role, FullName, IsActive) VALUES (?, ?, ?, ?, 1)',
                [$username, $hash, $role, $name]
            );
            if ($role === 'client') {
                $phone = trim((string) ($_POST['phone'] ?? ''));
                if ($phone === '') { $error = 'رقم الهاتف مطلوب لحساب العميل'; }
                elseif (db_one('SELECT ClientID FROM CLIENT WHERE Phone = ?', [$phone])) { $error = 'رقم الهاتف مسجّل بالفعل'; }
                else {
                    db_insert('INSERT INTO CLIENT (UserID, FullName, Phone) VALUES (?, ?, ?)', [$newId, $name, $phone]);
                }
            }
            if (!$error) {
                audit_log((int) $user['UserID'], 'USER_CREATED', 'USER_ACCOUNT', (string) $newId);
                set_flash('success', 'تم إنشاء المستخدم');
                redirect(url('admin/users.php'));
            }
        }
    } elseif ($action === 'update') {
        $id = (int) ($_POST['userId'] ?? 0);
        $name = trim((string) ($_POST['fullName'] ?? ''));
        $role = (string) ($_POST['role'] ?? '');
        if ($name !== '' && in_array($role, ['client', 'frontdesk', 'photographer', 'manager', 'admin'], true)) {
            db_exec('UPDATE USER_ACCOUNT SET FullName = ?, Role = ? WHERE UserID = ?', [$name, $role, $id]);
            audit_log((int) $user['UserID'], 'USER_UPDATED', 'USER_ACCOUNT', (string) $id);
            set_flash('success', 'تم تحديث المستخدم');
        }
        redirect(url('admin/users.php'));
    }
}

$users = db_all('SELECT * FROM USER_ACCOUNT ORDER BY UserID');
$roles = ['client' => 'عميل', 'frontdesk' => 'موظف استقبال', 'photographer' => 'مصور', 'manager' => 'مدير الاستوديو', 'admin' => 'مدير النظام'];

$pageTitle = 'إدارة المستخدمين';
require_once __DIR__ . '/../../views/header.php';
?>
<div class="page page-dark">
  <div class="container">
    <div class="page-header flex-between">
      <div><h1 class="page-title">إدارة المستخدمين</h1><p class="page-subtitle">تفعيل/تعطيل وإنشاء حسابات</p></div>
      <button class="btn btn-primary" onclick="document.getElementById('new-user').showModal()">＋ مستخدم جديد</button>
    </div>
    <?php if ($error): ?><div class="form-error mb-2" style="padding:12px;background:var(--danger-light);border-radius:var(--radius-sm);">⚠ <?= e($error) ?></div><?php endif; ?>
    <div class="card" style="padding:0;overflow:hidden;">
      <div class="table-wrap" style="border:none;">
        <table class="data-table">
          <thead><tr><th>الاسم</th><th>اسم المستخدم</th><th>الدور</th><th>الحالة</th><th>إجراءات</th></tr></thead>
          <tbody>
            <?php foreach ($users as $u): ?>
            <tr>
              <td><?= e($u['FullName']) ?></td>
              <td dir="ltr"><?= e($u['Username']) ?></td>
              <td><span class="badge badge-gold"><?= e(role_label($u['Role'])) ?></span></td>
              <td><?= $u['IsActive'] ? '<span class="badge badge-success">نشط</span>' : '<span class="badge badge-danger">معطل</span>' ?></td>
              <td><div class="table-actions">
                <button class="btn btn-sm btn-outline" onclick="document.getElementById('edit-<?= (int) $u['UserID'] ?>').showModal()">تعديل</button>
                <?php if ((int) $u['UserID'] !== (int) $user['UserID']): ?>
                <form method="post" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="userId" value="<?= (int) $u['UserID'] ?>">
                  <button class="btn btn-sm <?= $u['IsActive'] ? 'btn-danger' : 'btn-success' ?>" type="submit"><?= $u['IsActive'] ? 'تعطيل' : 'تفعيل' ?></button></form>
                <?php endif; ?>
              </div></td>
            </tr>
            <dialog id="edit-<?= (int) $u['UserID'] ?>" class="modal">
              <div class="modal-header"><span class="modal-title">تعديل مستخدم</span>
                <button class="modal-close" type="button" onclick="this.closest('dialog').close()">×</button></div>
              <form method="post">
                <?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="userId" value="<?= (int) $u['UserID'] ?>">
                <div class="modal-body">
                  <div class="form-group"><label class="form-label">الاسم الكامل</label>
                    <input class="form-input" name="fullName" value="<?= e($u['FullName']) ?>" required></div>
                  <div class="form-group"><label class="form-label">الدور</label>
                    <select class="form-select" name="role">
                      <?php foreach ($roles as $k => $label): ?><option value="<?= e($k) ?>" <?= $u['Role'] === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                    </select></div>
                  <p class="muted small">اسم المستخدم: <span dir="ltr"><?= e($u['Username']) ?></span></p>
                </div>
                <div class="modal-footer">
                  <button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()">إلغاء</button>
                  <button class="btn btn-primary" type="submit">حفظ</button>
                </div>
              </form>
            </dialog>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <dialog id="new-user" class="modal">
      <div class="modal-header"><span class="modal-title">مستخدم جديد</span>
        <button class="modal-close" type="button" onclick="this.closest('dialog').close()">×</button></div>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="create">
        <div class="modal-body">
          <div class="form-group"><label class="form-label">الاسم الكامل <span class="req">*</span></label><input class="form-input" name="fullName" required></div>
          <div class="form-group"><label class="form-label">اسم المستخدم <span class="req">*</span></label><input class="form-input" name="username" dir="ltr" style="text-align:left;" required></div>
          <div class="form-group"><label class="form-label">كلمة المرور <span class="req">*</span></label><input class="form-input" type="password" name="password" dir="ltr" style="text-align:left;" minlength="6" required></div>
          <div class="form-group"><label class="form-label">الدور</label>
            <select class="form-select" name="role" onchange="document.getElementById('phone-group').style.display=this.value==='client'?'block':'none'">
              <?php foreach ($roles as $k => $label): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach; ?>
            </select></div>
          <div class="form-group" id="phone-group"><label class="form-label">رقم الهاتف (للعملاء)</label><input class="form-input" name="phone" dir="ltr" style="text-align:left;"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()">إلغاء</button>
          <button class="btn btn-primary" type="submit">إنشاء</button>
        </div>
      </form>
    </dialog>
  </div>
</div>
<?php require_once __DIR__ . '/../../views/footer.php'; ?>
