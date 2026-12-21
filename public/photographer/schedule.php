<?php
/** StudioHub — Photographer: own schedule management (PHOTOGRAPHER_SCHEDULE) */
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

$user = require_role('photographer', 'admin');
$photo = current_photographer();
if (!$photo) { set_flash('error', 'لم يتم ربط هذا الحساب بملف مصور'); redirect(url('index.php')); }
$photoId = (int) $photo['PhotographerID'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate();
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $date = (string) ($_POST['workDate'] ?? '');
        $start = (string) ($_POST['startTime'] ?? '');
        $end = (string) ($_POST['endTime'] ?? '');
        if (time_to_minutes($end) <= time_to_minutes($start)) {
            set_flash('error', 'وقت النهاية يجب أن يكون بعد البداية');
        } else {
            db_insert('INSERT INTO PHOTOGRAPHER_SCHEDULE (PhotographerID, WorkDate, StartTime, EndTime, IsAvailable) VALUES (?, ?, ?, ?, 1)',
                [$photoId, $date, $start, $end]);
            audit_log((int) $user['UserID'], 'SCHEDULE_ADDED', 'PHOTOGRAPHER_SCHEDULE', (string) $date);
            set_flash('success', 'تمت إضافة فترة الدوام');
        }
    } elseif ($action === 'toggle') {
        $id = (int) ($_POST['scheduleId'] ?? 0);
        $s = db_one('SELECT * FROM PHOTOGRAPHER_SCHEDULE WHERE ScheduleID = ? AND PhotographerID = ?', [$id, $photoId]);
        if ($s) {
            db_exec('UPDATE PHOTOGRAPHER_SCHEDULE SET IsAvailable = ? WHERE ScheduleID = ?', [$s['IsAvailable'] ? 0 : 1, $id]);
            audit_log((int) $user['UserID'], 'SCHEDULE_TOGGLED', 'PHOTOGRAPHER_SCHEDULE', (string) $id);
        }
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['scheduleId'] ?? 0);
        db_exec('DELETE FROM PHOTOGRAPHER_SCHEDULE WHERE ScheduleID = ? AND PhotographerID = ?', [$id, $photoId]);
        audit_log((int) $user['UserID'], 'SCHEDULE_DELETED', 'PHOTOGRAPHER_SCHEDULE', (string) $id);
        set_flash('success', 'تم حذف الفترة');
    }
    redirect(url('photographer/schedule.php'));
}

$days = [];
for ($i = 0; $i < 14; $i++) $days[] = add_days(today_str(), $i);
$schedules = db_all('SELECT * FROM PHOTOGRAPHER_SCHEDULE WHERE PhotographerID = ?', [$photoId]);
$myBookings = db_all("SELECT * FROM BOOKING WHERE PhotographerID = ? AND Status <> 'Cancelled'", [$photoId]);

$pageTitle = 'جدولي';
require_once __DIR__ . '/../../views/header.php';
?>
<div class="page page-dark">
  <div class="container">
    <div class="page-header">
      <h1 class="page-title">جدولي — <?= e($photo['FullName']) ?></h1>
      <p class="page-subtitle">إدارة أيام عملك وجلساتك المرتبطة</p>
    </div>
    <div class="grid grid-2">
      <?php foreach ($days as $date): ?>
        <?php
        $daySchedules = array_values(array_filter($schedules, fn($s) => $s['WorkDate'] === $date));
        $dayBookings = array_values(array_filter($myBookings, fn($b) => $b['SessionDate'] === $date));
        $isToday = $date === today_str();
        ?>
        <div class="schedule-day" style="<?= $isToday ? 'border-color:var(--gold);' : '' ?>">
          <div class="schedule-day-header">
            <div>
              <strong><?= e(fmt_weekday($date)) ?>، <?= e(fmt_date($date)) ?></strong>
              <?php if ($isToday): ?><span class="badge badge-gold">اليوم</span><?php endif; ?>
            </div>
            <button class="btn btn-sm btn-outline" onclick="document.getElementById('avail-<?= e($date) ?>').showModal()">إدارة التوفر</button>
          </div>
          <div>
            <?php foreach ($daySchedules as $s): ?>
              <span class="schedule-slot <?= $s['IsAvailable'] ? 'slot-available' : 'slot-unavailable' ?>">
                <?= e(fmt_time(substr($s['StartTime'], 0, 5))) ?> – <?= e(fmt_time(substr($s['EndTime'], 0, 5))) ?> <?= $s['IsAvailable'] ? '✓ متاح' : '✕ غير متاح' ?>
              </span>
            <?php endforeach; ?>
            <?php if (!$daySchedules): ?><span class="muted small">لا دوام محدد</span><?php endif; ?>
            <?php foreach ($dayBookings as $b): ?>
              <?php $c = db_one('SELECT FullName FROM CLIENT WHERE ClientID = ?', [$b['ClientID']]); ?>
              <span class="schedule-slot slot-booked">🎬 <?= e(fmt_time($b['StartTime'])) ?> — <?= e($c['FullName'] ?? '') ?></span>
            <?php endforeach; ?>
          </div>
        </div>

        <dialog id="avail-<?= e($date) ?>" class="modal">
          <div class="modal-header"><span class="modal-title">إدارة التوفر — <?= e(fmt_date($date)) ?></span>
            <button class="modal-close" onclick="this.closest('dialog').close()">×</button></div>
          <div class="modal-body">
            <?php foreach ($daySchedules as $s): ?>
            <div class="flex-between schedule-day">
              <span class="num" dir="ltr"><?= e(substr($s['StartTime'], 0, 5)) ?> – <?= e(substr($s['EndTime'], 0, 5)) ?></span>
              <div class="btn-group">
                <form method="post" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="scheduleId" value="<?= (int) $s['ScheduleID'] ?>">
                  <button class="btn btn-sm <?= $s['IsAvailable'] ? 'btn-success' : 'btn-outline' ?>" type="submit"><?= $s['IsAvailable'] ? '✓ متاح' : '✕ غير متاح' ?></button></form>
                <form method="post" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="scheduleId" value="<?= (int) $s['ScheduleID'] ?>">
                  <button class="btn btn-sm btn-danger" type="submit">حذف</button></form>
              </div>
            </div>
            <?php endforeach; ?>
            <?php if (!$daySchedules): ?><p class="muted">لا فترات دوام في هذا اليوم</p><?php endif; ?>
            <div class="divider"></div>
            <h4>إضافة فترة دوام</h4>
            <form method="post" class="mt-2">
              <?= csrf_field() ?><input type="hidden" name="action" value="add">
              <input type="hidden" name="workDate" value="<?= e($date) ?>">
              <div class="form-row">
                <div class="form-group"><label class="form-label">من</label><input class="form-input" type="time" name="startTime" value="09:00" required></div>
                <div class="form-group"><label class="form-label">إلى</label><input class="form-input" type="time" name="endTime" value="17:00" required></div>
              </div>
              <button class="btn btn-primary btn-block" type="submit">＋ إضافة فترة</button>
            </form>
          </div>
          <div class="modal-footer"><button class="btn btn-outline" onclick="this.closest('dialog').close()">إغلاق</button></div>
        </dialog>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../../views/footer.php'; ?>
