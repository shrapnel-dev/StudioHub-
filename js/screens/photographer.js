/* ============ StudioHub Photographer Screens ============ */
'use strict';

const PhotographerScreens = (() => {

  function getPhotographer() {
    return Auth.currentPhotographer();
  }

  // ---------- My schedule ----------
  function renderSchedule() {
    const photo = getPhotographer();
    if (!photo) return '<div class="page"><div class="container"><p>لم يتم ربط هذا الحساب بملف مصور</p></div></div>';
    Booking.expireAllHolds();
    const today = Utils.todayStr();
    const days = [];
    for (let i = 0; i < 14; i++) days.push(Utils.addDays(today, i));

    const schedules = Data.findWhere('schedules', s => s.PhotographerID === photo.PhotographerID);
    const myBookings = Data.findWhere('bookings', b => b.PhotographerID === photo.PhotographerID && b.Status !== 'Cancelled');

    const daysHtml = days.map(date => {
      const daySchedules = schedules.filter(s => s.WorkDate === date);
      const dayBookings = myBookings.filter(b => b.SessionDate === date);
      const isToday = date === today;
      return `
      <div class="schedule-day" style="${isToday ? 'border-color:var(--gold);' : ''}">
        <div class="schedule-day-header">
          <div>
            <strong>${Utils.formatWeekday(date)}، ${Utils.formatDate(date)}</strong>
            ${isToday ? '<span class="badge badge-gold">اليوم</span>' : ''}
          </div>
          <button class="btn btn-sm btn-outline" onclick="PhotographerScreens.manageAvailability('${date}')">إدارة التوفر</button>
        </div>
        <div>
          ${daySchedules.length ? daySchedules.map(s => `
            <span class="schedule-slot ${s.IsAvailable ? 'slot-available' : 'slot-unavailable'}">
              ${Utils.formatTime(s.StartTime)} – ${Utils.formatTime(s.EndTime)} ${s.IsAvailable ? '✓ متاح' : '✕ غير متاح'}
            </span>`).join('') : '<span class="muted small">لا دوام محدد</span>'}
          ${dayBookings.map(b => {
            const client = Data.find('clients', 'ClientID', b.ClientID);
            return `<span class="schedule-slot slot-booked">🎬 ${Utils.formatTime(b.StartTime)} — ${Utils.escapeHtml(client?.FullName || '')} (${Utils.BOOKING_STATUS[b.Status]?.ar || b.Status})</span>`;
          }).join('')}
        </div>
      </div>`;
    }).join('');

    return `
    <div class="page page-dark">
      <div class="container">
        <div class="page-header">
          <h1 class="page-title">جدولي — ${Utils.escapeHtml(photo.FullName)}</h1>
          <p class="page-subtitle">إدارة أيام عملك وجلساتك المرتبطة</p>
        </div>
        <div class="grid grid-2">${daysHtml}</div>
      </div>
    </div>`;
  }

  function manageAvailability(date) {
    const photo = getPhotographer();
    const schedules = Data.findWhere('schedules', s => s.PhotographerID === photo.PhotographerID && s.WorkDate === date);

    openModal({
      title: `إدارة التوفر — ${Utils.formatDate(date)}`,
      body: `
        <div id="avail-list">
          ${schedules.length ? schedules.map(s => `
            <div class="flex-between schedule-day">
              <span class="num" dir="ltr">${s.StartTime} – ${s.EndTime}</span>
              <div class="btn-group">
                <button class="btn btn-sm ${s.IsAvailable ? 'btn-success' : 'btn-outline'}" onclick="PhotographerScreens.toggleSlot('${s.ScheduleID}')">${s.IsAvailable ? '✓ متاح' : '✕ غير متاح'}</button>
                <button class="btn btn-sm btn-danger" onclick="PhotographerScreens.deleteSlot('${s.ScheduleID}')">حذف</button>
              </div>
            </div>`).join('') : '<p class="muted">لا فترات دوام في هذا اليوم</p>'}
        </div>
        <div class="divider"></div>
        <h4>إضافة فترة دوام</h4>
        <div class="form-row mt-2">
          <div class="form-group">
            <label class="form-label">من</label>
            <input class="form-input" type="time" id="avail-start" value="09:00">
          </div>
          <div class="form-group">
            <label class="form-label">إلى</label>
            <input class="form-input" type="time" id="avail-end" value="17:00">
          </div>
        </div>
        <button class="btn btn-primary btn-block" onclick="PhotographerScreens.addSlot('${date}')">＋ إضافة فترة</button>`,
      footer: `<button class="btn btn-outline" onclick="closeModal()">إغلاق</button>`,
    });
  }

  function toggleSlot(scheduleId) {
    const s = Data.find('schedules', 'ScheduleID', scheduleId);
    Data.update('schedules', 'ScheduleID', scheduleId, { IsAvailable: !s.IsAvailable });
    Data.audit(Auth.currentUser().UserID, 'SCHEDULE_TOGGLED', 'PHOTOGRAPHER_SCHEDULE', scheduleId);
    manageAvailability(s.WorkDate);
    App.rerender();
  }

  function deleteSlot(scheduleId) {
    const s = Data.find('schedules', 'ScheduleID', scheduleId);
    Data.remove('schedules', 'ScheduleID', scheduleId);
    Data.audit(Auth.currentUser().UserID, 'SCHEDULE_DELETED', 'PHOTOGRAPHER_SCHEDULE', scheduleId);
    manageAvailability(s.WorkDate);
    App.rerender();
  }

  function addSlot(date) {
    const photo = getPhotographer();
    const start = document.getElementById('avail-start').value;
    const end = document.getElementById('avail-end').value;
    if (Utils.timeToMinutes(end) <= Utils.timeToMinutes(start)) { toast('وقت النهاية يجب أن يكون بعد البداية', 'error'); return; }
    Data.insert('schedules', {
      ScheduleID: Utils.genId('SCH'),
      PhotographerID: photo.PhotographerID,
      WorkDate: date, StartTime: start, EndTime: end, IsAvailable: true,
    });
    Data.audit(Auth.currentUser().UserID, 'SCHEDULE_ADDED', 'PHOTOGRAPHER_SCHEDULE', date);
    manageAvailability(date);
    App.rerender();
  }

  // ---------- My sessions ----------
  function renderSessions() {
    const photo = getPhotographer();
    if (!photo) return '<div class="page"><div class="container"><p>لم يتم ربط هذا الحساب بملف مصور</p></div></div>';
    Booking.expireAllHolds();
    const sessions = Data.findWhere('bookings', b => b.PhotographerID === photo.PhotographerID)
      .sort((a, b) => (b.SessionDate + b.StartTime).localeCompare(a.SessionDate + a.StartTime));
    const currency = Data.getSettings().currency;
    const pending = sessions.filter(s => s.Status === 'Confirmed' || s.Status === 'CheckedIn');
    const completed = sessions.filter(s => s.Status === 'Completed');

    return `
    <div class="page page-dark">
      <div class="container">
        <div class="page-header">
          <h1 class="page-title">جلساتي</h1>
          <p class="page-subtitle">الجلسات المسندة إليك فقط</p>
        </div>
        <div class="grid grid-3 mb-3">
          <div class="card card-dark stat-card"><div class="stat-value">${sessions.length}</div><div class="stat-label">إجمالي الجلسات</div></div>
          <div class="card card-dark stat-card"><div class="stat-value" style="color:var(--info-light)">${pending.length}</div><div class="stat-label">قادمة/جارية</div></div>
          <div class="card card-dark stat-card"><div class="stat-value" style="color:var(--success-light)">${completed.length}</div><div class="stat-label">مكتملة</div></div>
        </div>
        ${sessions.length ? sessions.map(b => {
          const client = Data.find('clients', 'ClientID', b.ClientID);
          const studio = Data.find('studios', 'StudioID', b.StudioID);
          const delivery = Data.find('deliveries', 'BookingID', b.BookingID);
          return `
          <div class="card mb-2">
            <div class="flex-between">
              <div>
                <h3>${Utils.escapeHtml(client?.FullName || '')} <span class="muted small">— ${Utils.escapeHtml(studio?.StudioName || '')}</span></h3>
                <p class="small mt-1">📅 ${Utils.formatDate(b.SessionDate)} &nbsp;🕐 ${Utils.formatTime(b.StartTime)} – ${Utils.formatTime(b.EndTime)}</p>
                <p class="muted small" dir="ltr">📞 ${Utils.escapeHtml(client?.Phone || '')}</p>
              </div>
              <div>${Utils.statusBadge(b.Status)} ${delivery ? Utils.deliveryBadge(delivery.DeliveryStatus) : ''}</div>
            </div>
            <div class="btn-group mt-2">
              <button class="btn btn-sm btn-outline" onclick="PhotographerScreens.sessionDetails('${b.BookingID}')">تفاصيل الجلسة</button>
              ${b.Status === 'CheckedIn' ? `<button class="btn btn-sm btn-success" onclick="PhotographerScreens.completeSession('${b.BookingID}')">✓ إكمال الجلسة</button>` : ''}
            </div>
          </div>`;
        }).join('') : `<div class="card"><div class="empty-state"><div class="empty-icon">🎬</div><h3>لا جلسات مسندة</h3><p>ستظهر هنا الجلسات التي يحجزها العملاء معك</p></div></div>`}
      </div>
    </div>`;
  }

  function sessionDetails(bookingId) {
    const d = Booking.getBookingDetails(bookingId);
    if (!d) { toast('الحجز غير موجود', 'error'); return; }
    const { booking: b, client, studio, pkg, delivery, equipment } = d;
    const currency = Data.getSettings().currency;

    openModal({
      title: `جلسة ${Utils.formatDate(b.SessionDate)}`,
      size: 'lg',
      body: `
        <div class="row">
          <div>
            <h4 class="text-gold">العميل</h4>
            <div class="detail-list">
              <div class="detail-row"><span class="detail-label">الاسم</span><span class="detail-value">${Utils.escapeHtml(client.FullName)}</span></div>
              <div class="detail-row"><span class="detail-label">الهاتف</span><span class="detail-value" dir="ltr">${client.Phone}</span></div>
            </div>
            <h4 class="text-gold mt-2">الجلسة</h4>
            <div class="detail-list">
              <div class="detail-row"><span class="detail-label">الاستوديو</span><span class="detail-value">${Utils.escapeHtml(studio.StudioName)}</span></div>
              <div class="detail-row"><span class="detail-label">الباقة</span><span class="detail-value">${Utils.escapeHtml(pkg.PackageName)} (${pkg.DurationHours}س / ${pkg.EditedPhotosCount} صورة)</span></div>
              <div class="detail-row"><span class="detail-label">الوقت</span><span class="detail-value">${Utils.formatTime(b.StartTime)} – ${Utils.formatTime(b.EndTime)}</span></div>
              <div class="detail-row"><span class="detail-label">المعدات</span><span class="detail-value">${equipment.length ? equipment.map(e => `${Utils.escapeHtml(e.equipment?.ItemName || '')}×${e.Quantity}`).join('، ') : '—'}</span></div>
            </div>
          </div>
          <div>
            <h4 class="text-gold">تسليم الجلسة</h4>
            <div class="detail-list">
              <div class="detail-row"><span class="detail-label">الحضور</span><span class="detail-value">${delivery?.CheckInTime ? Utils.formatDateTime(delivery.CheckInTime) : 'لم يسجل'}</span></div>
              <div class="detail-row"><span class="detail-label">حالة التسليم</span><span class="detail-value">${delivery ? Utils.deliveryBadge(delivery.DeliveryStatus) : '—'}</span></div>
            </div>
            <div class="form-group mt-2">
              <label class="form-label">ملاحظات الجلسة</label>
              <textarea class="form-textarea" id="session-notes" placeholder="ملاحظاتك عن الجلسة...">${Utils.escapeHtml(delivery?.SessionNotes || '')}</textarea>
            </div>
            <div class="form-group">
              <label class="form-label">رابط معرض الصور</label>
              <input class="form-input" id="gallery-url" dir="ltr" style="text-align:left;" placeholder="https://..." value="${Utils.escapeHtml(delivery?.GalleryURL || '')}">
              <div class="form-help">ارفع المعرض على أي خدمة استضافة و الصق الرابط هنا.</div>
            </div>
            <div class="btn-group">
              <button class="btn btn-outline btn-sm" onclick="PhotographerScreens.saveNotes('${b.BookingID}')">حفظ الملاحظات</button>
              <button class="btn btn-primary btn-sm" onclick="PhotographerScreens.submitGallery('${b.BookingID}')">
                ${delivery?.DeliveryStatus === 'Editing' ? 'إرسال المعرض (يجعلها جاهزة)' : delivery?.DeliveryStatus === 'Ready' ? 'تأكيد التسليم للعميل' : 'تم التسليم ✓'}
              </button>
            </div>
          </div>
        </div>`,
      footer: `<button class="btn btn-outline" onclick="closeModal()">إغلاق</button>`,
    });
  }

  function saveNotes(bookingId) {
    const notes = document.getElementById('session-notes').value;
    Booking.saveSessionNotes(bookingId, notes, Auth.currentUser().UserID);
    toast('تم حفظ الملاحظات', 'success');
  }

  function submitGallery(bookingId) {
    const url = document.getElementById('gallery-url').value.trim();
    if (!url) { toast('يرجى إدخال رابط المعرض', 'warning'); return; }
    if (!/^https?:\/\//.test(url)) { toast('الرابط يجب أن يبدأ بـ http أو https', 'error'); return; }
    const result = Booking.submitGallery(bookingId, url, Auth.currentUser().UserID);
    if (!result.ok) { toast(result.error, 'error'); return; }
    toast(result.delivery.DeliveryStatus === 'Ready' ? 'تم إرسال المعرض — أصبح جاهزاً للعميل!' : 'تم تأكيد تسليم المعرض للعميل!', 'success');
    closeModal();
    App.rerender();
  }

  function completeSession(bookingId) {
    const result = Booking.completeBooking(bookingId, Auth.currentUser().UserID);
    if (!result.ok) { toast(result.error, 'error'); return; }
    toast('تم إكمال الجلسة. يمكن للعميل الآن تقييمها.', 'success');
    App.rerender();
  }

  // ---------- Profile ----------
  function renderProfile() {
    const photo = getPhotographer();
    const user = Auth.currentUser();
    if (!photo) return '<div class="page"><div class="container"><p>لم يتم ربط هذا الحساب بملف مصور</p></div></div>';
    const spec = Data.find('specialties', 'SpecialtyID', photo.SpecialtyID);
    const currency = Data.getSettings().currency;
    const reviews = Data.findWhere('reviews', r => {
      const b = Data.find('bookings', 'BookingID', r.BookingID);
      return b && b.PhotographerID === photo.PhotographerID;
    });
    const avgRating = reviews.length ? (reviews.reduce((s, r) => s + r.Rating, 0) / reviews.length).toFixed(1) : '—';

    return `
    <div class="page page-dark">
      <div class="container-narrow">
        <div class="page-header"><h1 class="page-title">ملفي الشخصي</h1></div>
        <div class="card">
          <div class="flex-center" style="flex-direction:column;gap:8px;">
            <div style="width:80px;height:80px;border-radius:50%;background:var(--gold);color:#1e1a10;display:flex;align-items:center;justify-content:center;font-size:2rem;font-weight:700;">${Utils.escapeHtml(photo.FullName.charAt(0))}</div>
            <h2>${Utils.escapeHtml(photo.FullName)}</h2>
            <span class="badge badge-gold">${spec ? Utils.escapeHtml(spec.SpecialtyTitle) : ''}</span>
          </div>
          <div class="detail-list mt-3">
            <div class="detail-row"><span class="detail-label">سنوات الخبرة</span><span class="detail-value">${photo.ExperienceYears}</span></div>
            <div class="detail-row"><span class="detail-label">السعر بالساعة</span><span class="detail-value">${Utils.formatMoney(photo.HourlyRate, currency)}</span></div>
            <div class="detail-row"><span class="detail-label">حالة الحساب</span><span class="detail-value">${user?.IsActive ? '<span class="badge badge-success">نشط</span>' : '<span class="badge badge-danger">غير نشط</span>'}</span></div>
            <div class="detail-row"><span class="detail-label">التقييم المتوسط</span><span class="detail-value">⭐ ${avgRating} (${reviews.length} تقييم)</span></div>
          </div>
          ${spec ? `<div class="mt-3"><h4 class="text-gold">نبذة عن التخصص</h4><p class="muted">${Utils.escapeHtml(spec.Description)}</p></div>` : ''}
        </div>
        ${reviews.length ? `
        <div class="card mt-3">
          <h3>التقييمات الأخيرة</h3>
          ${reviews.slice(-5).reverse().map(r => `
            <div class="detail-row">
              <span class="star-display">${[1,2,3,4,5].map(n => `<span class="star ${n <= r.Rating ? '' : 'empty'}">★</span>`).join('')}</span>
              <span class="muted small">${Utils.escapeHtml(r.Comment || '')}</span>
            </div>`).join('')}
        </div>` : ''}
      </div>
    </div>`;
  }

  return {
    renderSchedule, renderSessions, renderProfile,
    manageAvailability, toggleSlot, deleteSlot, addSlot,
    sessionDetails, saveNotes, submitGallery, completeSession,
  };
})();
