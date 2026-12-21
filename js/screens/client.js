/* ============ StudioHub Client Screens ============ */
'use strict';

const ClientScreens = (() => {
  // Booking flow state (kept in memory between steps)
  let flow = null;

  function startFlow() {
    flow = { step: 1, studioId: '', packageId: '', photographerId: '', date: '', startTime: '', endTime: '', equipment: {} };
  }
  function getFlow() { return flow; }

  // ---------- Client home ----------
  function renderHome() {
    const client = Auth.currentClient();
    const user = Auth.currentUser();
    if (!client) return '<div class="page"><div class="container"><p>خطأ: بيانات العميل غير موجودة</p></div></div>';
    const bookings = Data.findWhere('bookings', b => b.ClientID === client.ClientID)
      .sort((a, b) => (b.CreatedAt || '').localeCompare(a.CreatedAt || ''));
    const pending = bookings.filter(b => b.Status === 'Pending').length;
    const confirmed = bookings.filter(b => b.Status === 'Confirmed' || b.Status === 'CheckedIn').length;
    const completed = bookings.filter(b => b.Status === 'Completed').length;
    const unreadNotifs = Data.findWhere('notifications', n => n.ClientID === client.ClientID && !n.IsRead).length;

    return `
    <div class="page page-dark">
      <div class="container">
        <div class="page-header">
          <h1 class="page-title">مرحباً، ${Utils.escapeHtml(client.FullName)} 👋</h1>
          <p class="page-subtitle">لوحة تحكم العميل — إدارة حجوزاتك ومعارضك</p>
        </div>

        <div class="grid grid-4 mb-3">
          <div class="card card-dark stat-card">
            <div class="stat-value">${Utils.formatNumber(bookings.length)}</div>
            <div class="stat-label">إجمالي الحجوزات</div>
          </div>
          <div class="card card-dark stat-card">
            <div class="stat-value" style="color:var(--warning)">${Utils.formatNumber(pending)}</div>
            <div class="stat-label">قيد الانتظار</div>
          </div>
          <div class="card card-dark stat-card">
            <div class="stat-value" style="color:var(--info-light)">${Utils.formatNumber(confirmed)}</div>
            <div class="stat-label">مؤكدة/جارية</div>
          </div>
          <div class="card card-dark stat-card">
            <div class="stat-value" style="color:var(--success-light)">${Utils.formatNumber(completed)}</div>
            <div class="stat-label">مكتملة</div>
          </div>
        </div>

        ${unreadNotifs > 0 ? `
        <div class="card card-gold mb-3" style="cursor:pointer;" onclick="App.navigate('client_notifications')">
          <div class="flex-between">
            <span>🔔 لديك ${Utils.formatNumber(unreadNotifs)} إشعار غير مقروء</span>
            <span class="btn btn-sm btn-primary">عرض الإشعارات</span>
          </div>
        </div>` : ''}

        <div class="row">
          <div class="card" style="flex:2;">
            <div class="card-title-row">
              <h3>حجوزاتي الأخيرة</h3>
              <button class="btn btn-sm btn-outline" onclick="App.navigate('client_bookings')">عرض الكل</button>
            </div>
            ${bookings.length ? bookings.slice(0, 5).map(b => bookingCardMini(b)).join('') : `
              <div class="empty-state">
                <div class="empty-icon">📅</div>
                <h3>لا توجد حجوزات بعد</h3>
                <p>ابدأ بحجز جلستك الأولى</p>
                <button class="btn btn-primary mt-2" onclick="App.navigate('client_book')">حجز جديد</button>
              </div>`}
          </div>
          <div class="card" style="flex:1;">
            <h3>إجراءات سريعة</h3>
            <div style="display:flex;flex-direction:column;gap:10px;margin-top:16px;">
              <button class="btn btn-primary btn-block" onclick="App.navigate('client_book')">＋ حجز جلسة جديدة</button>
              <button class="btn btn-outline btn-block" onclick="App.navigate('client_bookings')">📋 حجوزاتي</button>
              <button class="btn btn-outline btn-block" onclick="App.navigate('client_notifications')">🔔 الإشعارات</button>
              <button class="btn btn-outline btn-block" onclick="App.navigate('client_settings')">⚙ الإعدادات</button>
            </div>
          </div>
        </div>
      </div>
    </div>`;
  }

  function bookingCardMini(b) {
    const studio = Data.find('studios', 'StudioID', b.StudioID);
    return `
    <div class="schedule-day" style="cursor:pointer;" onclick="ClientScreens.viewBooking('${b.BookingID}')">
      <div class="schedule-day-header">
        <div>
          <strong>${Utils.escapeHtml(studio?.StudioName || '')}</strong>
          <div class="muted small">${Utils.formatDate(b.SessionDate)} — ${Utils.formatTime(b.StartTime)}</div>
        </div>
        ${Utils.statusBadge(b.Status)}
      </div>
      ${b.Status === 'Pending' && b.HoldExpiresAt ? `<div class="countdown" data-hold="${b.HoldExpiresAt}">⏳ جارٍ التحديث...</div>` : ''}
    </div>`;
  }

  // ---------- Booking flow (4 steps) ----------
  function renderBookingFlow() {
    if (!flow) startFlow();
    const client = Auth.currentClient();
    if (!client) { App.navigate('login'); return ''; }

    const stepBars = [1, 2, 3, 4].map(n => {
      const labels = { 1: 'اختيار الجلسة', 2: 'المعدات', 3: 'الفاتورة والدفع', 4: 'التأكيد' };
      const cls = flow.step === n ? 'active' : flow.step > n ? 'done' : '';
      return `<div class="step ${cls}">
        <div class="step-circle">${flow.step > n ? '✓' : n}</div>
        <div class="step-label">${labels[n]}</div>
      </div>`;
    }).join('');

    let stepContent = '';
    if (flow.step === 1) stepContent = stepChooseSession();
    else if (flow.step === 2) stepContent = stepEquipment();
    else if (flow.step === 3) stepContent = stepQuote();
    else stepContent = stepConfirmation();

    return `
    <div class="page page-dark">
      <div class="container-narrow">
        <div class="page-header">
          <h1 class="page-title">حجز جلسة جديدة</h1>
        </div>
        <div class="steps">${stepBars}</div>
        <div class="card">${stepContent}</div>
      </div>
    </div>`;
  }

  // --- Step 1: choose studio + package + photographer + date/time ---
  function stepChooseSession() {
    const studios = Data.findWhere('studios', s => s.Status === 'Available');
    const packages = Data.findWhere('packages', p => p.IsActive);
    const photographers = Data.findWhere('photographers', p => p.Status === 'Active');
    const currency = Data.getSettings().currency;
    const today = Utils.todayStr();

    return `
    <h3 class="mb-2">الخطوة 1: اختر تفاصيل الجلسة</h3>
    <div class="form-group">
      <label class="form-label">الاستوديو <span class="req">*</span></label>
      <select class="form-select" id="bf-studio" onchange="ClientScreens.flowSelect('studio', this.value)">
        <option value="">— اختر الاستوديو —</option>
        ${studios.map(s => `<option value="${s.StudioID}" ${flow.studioId === s.StudioID ? 'selected' : ''}>${Utils.escapeHtml(s.StudioName)} (${Utils.STUDIO_CATEGORY[s.Category]}) — ${Utils.formatMoneyText(s.HourlyRate, currency)}/ساعة</option>`).join('')}
      </select>
    </div>
    <div class="form-group">
      <label class="form-label">الباقة <span class="req">*</span></label>
      <select class="form-select" id="bf-package" onchange="ClientScreens.flowSelect('package', this.value)">
        <option value="">— اختر الباقة —</option>
        ${packages.map(p => `<option value="${p.PackageID}" ${flow.packageId === p.PackageID ? 'selected' : ''}>${Utils.escapeHtml(p.PackageName)} — ${p.DurationHours} ساعة / ${p.EditedPhotosCount} صورة — ${Utils.formatMoneyText(p.BasePrice, currency)}</option>`).join('')}
      </select>
    </div>
    <div class="form-group">
      <label class="form-label">المصور <span class="req">*</span></label>
      <select class="form-select" id="bf-photographer" onchange="ClientScreens.flowSelect('photographer', this.value)">
        <option value="">— اختر المصور —</option>
        ${photographers.map(p => `<option value="${p.PhotographerID}" ${flow.photographerId === p.PhotographerID ? 'selected' : ''}>${Utils.escapeHtml(p.FullName)} — ${Utils.formatMoneyText(p.HourlyRate, currency)}/ساعة</option>`).join('')}
      </select>
    </div>
    <div class="form-row">
      <div class="form-group">
        <label class="form-label">التاريخ <span class="req">*</span></label>
        <input class="form-input" type="date" id="bf-date" min="${today}" value="${flow.date}" onchange="ClientScreens.flowSelect('date', this.value)">
      </div>
      <div class="form-group">
        <label class="form-label">وقت البداية <span class="req">*</span></label>
        <input class="form-input" type="time" id="bf-start" value="${flow.startTime}" onchange="ClientScreens.flowSelect('startTime', this.value)">
      </div>
      <div class="form-group">
        <label class="form-label">وقت النهاية <span class="req">*</span></label>
        <input class="form-input" type="time" id="bf-end" value="${flow.endTime}" onchange="ClientScreens.flowSelect('endTime', this.value)">
      </div>
    </div>
    <div id="bf-conflict"></div>
    <div class="btn-group mt-2">
      <button class="btn btn-primary" onclick="ClientScreens.flowNext()">التالي: المعدات ←</button>
    </div>`;
  }

  // --- Step 2: equipment ---
  function stepEquipment() {
    const equipment = Data.read('equipment');
    const currency = Data.getSettings().currency;
    const groups = { Lighting: [], Lens: [], Backdrop: [] };
    equipment.forEach(e => { (groups[e.Category] = groups[e.Category] || []).push(e); });

    const eqHtml = Object.keys(groups).map(cat => {
      if (!groups[cat].length) return '';
      return `
      <h4 class="mt-2 mb-1 text-gold">${Utils.EQUIPMENT_CATEGORY[cat] || cat}</h4>
      ${groups[cat].map(e => `
        <div class="flex-between" style="padding:8px 0;border-bottom:1px solid var(--border);">
          <div>
            <strong>${Utils.escapeHtml(e.ItemName)}</strong>
            <div class="muted small">المتوفر: ${e.TotalQty} — ${Utils.formatMoneyText(e.DailyRate, currency)}/يوم</div>
          </div>
          <div class="flex-center">
            <button class="btn btn-sm btn-outline" onclick="ClientScreens.changeEqQty('${e.EquipmentID}', -1)">−</button>
            <span class="num" style="min-width:32px;text-align:center;font-weight:600;">${flow.equipment[e.EquipmentID] || 0}</span>
            <button class="btn btn-sm btn-outline" onclick="ClientScreens.changeEqQty('${e.EquipmentID}', 1)">＋</button>
          </div>
        </div>`).join('')}`;
    }).join('');

    return `
    <h3 class="mb-2">الخطوة 2: أضف المعدات (اختياري)</h3>
    <p class="muted small mb-2">يمكنك تخطي هذه الخطوة إذا لم تحتج معدات إضافية.</p>
    ${eqHtml}
    <div class="btn-group mt-3">
      <button class="btn btn-outline" onclick="ClientScreens.flowBack()">→ رجوع</button>
      <button class="btn btn-primary" onclick="ClientScreens.flowNext()">التالي: الفاتورة ←</button>
    </div>`;
  }

  // --- Step 3: itemized quote + deposit ---
  function stepQuote() {
    const currency = Data.getSettings().currency;
    const equipmentLines = Object.keys(flow.equipment)
      .filter(id => flow.equipment[id] > 0)
      .map(id => ({ equipmentId: id, quantity: flow.equipment[id] }));

    let quote;
    try {
      quote = Pricing.computeQuote({ packageId: flow.packageId, photographerId: flow.photographerId, equipmentLines });
    } catch (e) {
      return `<p class="text-danger">${Utils.escapeHtml(e.message)}</p>`;
    }
    const minDep = Pricing.minDeposit(quote.total);

    const linesHtml = quote.lines.map(l => `
      <div class="quote-line">
        <span class="quote-label">${Utils.escapeHtml(l.label)}</span>
        <span class="quote-value">${Utils.formatMoney(l.amount, currency)}</span>
      </div>`).join('');

    return `
    <h3 class="mb-2">الخطوة 3: ملخص الفاتورة</h3>
    <div class="quote-box mb-3">
      ${linesHtml}
      <div class="quote-total">
        <span>الإجمالي</span>
        <span>${Utils.formatMoney(quote.total, currency)}</span>
      </div>
    </div>
    <div class="card card-gold mb-3">
      <h3>💳 الدفع المقدم (30%)</h3>
      <p>للتأكيد يجب دفع دفعة مقدمة لا تقل عن <strong>${Utils.formatMoney(minDep, currency)}</strong> خلال 15 دقيقة، وإلا انتهى الحجز.</p>
      <p class="small muted" style="color:var(--text-muted)">ملاحظة: الدفع داخل النظام تجريبي (دفع تجريبي داخل النظام) — لا بوابة دفع خارجية متصلة.</p>
    </div>
    <div class="form-group">
      <label class="form-label">مبلغ الدفعة المقدمة</label>
      <input class="form-input num" type="number" id="bf-deposit" dir="ltr" style="text-align:left;" min="${minDep}" value="${minDep}">
      <div class="form-help">الحد الأدنى: ${Utils.formatMoneyText(minDep, currency)}</div>
    </div>
    <div class="form-group">
      <label class="form-label">طريقة الدفع</label>
      <select class="form-select" id="bf-paymethod">
        <option value="Cash">نقداً (في الاستقبال)</option>
        <option value="Card">بطاقة</option>
        <option value="Wallet">محفظة</option>
      </select>
    </div>
    <div id="bf-error"></div>
    <div class="btn-group mt-2">
      <button class="btn btn-outline" onclick="ClientScreens.flowBack()">→ رجوع</button>
      <button class="btn btn-primary" onclick="ClientScreens.submitBooking()">تأكيد الحجز والدفع ←</button>
    </div>`;
  }

  // --- Step 4: confirmation + QR ---
  function stepConfirmation() {
    if (!flow.confirmedBooking) return '<p>خطأ: لا يوجد حجز</p>';
    const details = Booking.getBookingDetails(flow.confirmedBooking.BookingID);
    const b = details.booking;
    const currency = Data.getSettings().currency;
    const qrDataUrl = QRHub.toDataURL(`STUDIOHUB|${b.QRCodeRef}|${b.BookingID}`, 180);

    return `
    <div class="text-center">
      <div style="font-size:3rem;">✅</div>
      <h2 class="text-success mt-1">تم تأكيد حجزك!</h2>
      <p class="muted">احتفظ بتذكرة الدخول الإلكترونية أدناه</p>
    </div>
    <div class="card card-gold mt-3 text-center">
      <h3 class="text-gold">تذكرة الدخول الإلكترونية</h3>
      <div class="qr-box mt-2">
        <img src="${qrDataUrl}" width="180" height="180" alt="QR Code">
      </div>
      <div class="qr-ref" dir="ltr">${b.QRCodeRef}</div>
      <div class="detail-list mt-3" style="text-align:right;">
        <div class="detail-row"><span class="detail-label" style="color:var(--text-muted)">الاستوديو</span><span class="detail-value">${Utils.escapeHtml(details.studio.StudioName)}</span></div>
        <div class="detail-row"><span class="detail-label" style="color:var(--text-muted)">التاريخ</span><span class="detail-value">${Utils.formatDate(b.SessionDate)} — ${Utils.formatTime(b.StartTime)}</span></div>
        <div class="detail-row"><span class="detail-label" style="color:var(--text-muted)">المصور</span><span class="detail-value">${Utils.escapeHtml(details.photographer.FullName)}</span></div>
        <div class="detail-row"><span class="detail-label" style="color:var(--text-muted)">الإجمالي</span><span class="detail-value">${Utils.formatMoney(b.TotalAmount, currency)}</span></div>
        <div class="detail-row"><span class="detail-label" style="color:var(--text-muted)">الحالة</span><span class="detail-value">${Utils.statusBadge(b.Status)}</span></div>
      </div>
    </div>
    <div class="btn-group mt-3" style="justify-content:center;">
      <button class="btn btn-primary" onclick="App.navigate('client_bookings')">حجوزاتي</button>
      <button class="btn btn-outline" onclick="App.navigate('client_home')">الرئيسية</button>
      <button class="btn btn-outline" onclick="window.print()">🖨 طباعة</button>
    </div>`;
  }

  // ---------- flow actions ----------
  function flowSelect(field, value) {
    flow[field === 'studio' ? 'studioId' : field === 'package' ? 'packageId' : field === 'photographer' ? 'photographerId' : field] = value;
  }

  function flowNext() {
    if (flow.step === 1) {
      if (!flow.studioId || !flow.packageId || !flow.photographerId || !flow.date || !flow.startTime || !flow.endTime) {
        toast('يرجى إكمال جميع حقول الخطوة الأولى', 'warning');
        return;
      }
      if (Utils.timeToMinutes(flow.endTime) <= Utils.timeToMinutes(flow.startTime)) {
        toast('وقت النهاية يجب أن يكون بعد وقت البداية', 'error');
        return;
      }
      // live conflict check
      const conflicts = Booking.findConflicts({
        studioId: flow.studioId, photographerId: flow.photographerId,
        sessionDate: flow.date, startTime: flow.startTime, endTime: flow.endTime,
      });
      if (conflicts.length) {
        document.getElementById('bf-conflict').innerHTML =
          `<div class="form-error" style="padding:12px;background:var(--danger-light);border-radius:var(--radius-sm);">⚠ ${Utils.escapeHtml(conflicts[0].message)}</div>`;
        return;
      }
      flow.step = 2;
    } else if (flow.step === 2) {
      flow.step = 3;
    } else if (flow.step === 3) {
      flow.step = 4;
    }
    App.rerender();
  }

  function flowBack() {
    flow.step--;
    App.rerender();
  }

  function changeEqQty(equipmentId, delta) {
    const eq = Data.find('equipment', 'EquipmentID', equipmentId);
    const current = flow.equipment[equipmentId] || 0;
    const next = Math.max(0, Math.min(eq.TotalQty, current + delta));
    flow.equipment[equipmentId] = next;
    App.rerender();
  }

  function submitBooking() {
    const client = Auth.currentClient();
    const user = Auth.currentUser();
    const depositAmount = Number(document.getElementById('bf-deposit').value);
    const method = document.getElementById('bf-paymethod').value;
    const errorBox = document.getElementById('bf-error');
    errorBox.innerHTML = '';

    const equipmentLines = Object.keys(flow.equipment)
      .filter(id => flow.equipment[id] > 0)
      .map(id => ({ equipmentId: id, quantity: flow.equipment[id] }));

    // create the booking (Pending + hold)
    const result = Booking.createBooking({
      clientId: client.ClientID,
      studioId: flow.studioId,
      packageId: flow.packageId,
      photographerId: flow.photographerId,
      sessionDate: flow.date,
      startTime: flow.startTime,
      endTime: flow.endTime,
      equipmentLines,
      createdBy: user.UserID,
    });
    if (!result.ok) {
      errorBox.innerHTML = `<div class="form-error" style="padding:12px;background:var(--danger-light);border-radius:var(--radius-sm);margin-bottom:12px;">⚠ ${Utils.escapeHtml(result.error)}</div>`;
      return;
    }

    // record deposit
    const minDep = Pricing.minDeposit(result.quote.total);
    if (depositAmount < minDep) {
      // booking was created as pending; inform user they can pay later from bookings page
      errorBox.innerHTML = `<div class="form-error" style="padding:12px;background:var(--warning-light);border-radius:var(--radius-sm);margin-bottom:12px;">
        ⚠ الدفعة أقل من 30% المطلوبة (${Utils.formatMoneyText(minDep)}). تم إنشاء الحجز كمعلق — يمكنك إكمال الدفع من صفحة حجوزاتي قبل انتهاء المهلة.
      </div>`;
      flow.confirmedBooking = result.booking;
      flow.step = 4; // show pending state
      setTimeout(() => { App.navigate('client_bookings'); }, 3500);
      return;
    }

    Booking.recordPayment({
      bookingId: result.booking.BookingID,
      paymentType: 'Deposit',
      method,
      amount: depositAmount,
      recordedBy: user.UserID,
    });

    // confirm
    const confirmResult = Booking.confirmBooking(result.booking.BookingID, user.UserID);
    if (!confirmResult.ok) {
      errorBox.innerHTML = `<div class="form-error" style="padding:12px;background:var(--danger-light);border-radius:var(--radius-sm);">⚠ ${Utils.escapeHtml(confirmResult.error)}</div>`;
      return;
    }

    flow.confirmedBooking = confirmResult.booking;
    flow.step = 4;
    toast('تم تأكيد حجزك بنجاح! 🎉', 'success');
    App.rerender();
  }

  // ---------- My bookings ----------
  function renderBookings() {
    const client = Auth.currentClient();
    if (!client) { App.navigate('login'); return ''; }
    Booking.expireAllHolds();
    const bookings = Data.findWhere('bookings', b => b.ClientID === client.ClientID)
      .sort((a, b) => (b.CreatedAt || '').localeCompare(a.CreatedAt || ''));
    const currency = Data.getSettings().currency;

    const filters = ['all', 'Pending', 'Confirmed', 'CheckedIn', 'Completed', 'Cancelled'];
    const filterLabels = { all: 'الكل', Pending: 'قيد الانتظار', Confirmed: 'مؤكد', CheckedIn: 'تم الحضور', Completed: 'مكتمل', Cancelled: 'ملغي' };

    return `
    <div class="page page-dark">
      <div class="container">
        <div class="page-header flex-between">
          <div>
            <h1 class="page-title">حجوزاتي</h1>
            <p class="page-subtitle">جميع حجوزاتك وحالاتها</p>
          </div>
          <button class="btn btn-primary" onclick="App.navigate('client_book')">＋ حجز جديد</button>
        </div>
        <div class="tabs">
          ${filters.map(f => `<button class="tab" data-filter="${f}" onclick="ClientScreens.setBookingFilter('${f}', this)">${filterLabels[f]}</button>`).join('')}
        </div>
        <div id="bookings-list">${bookingsListHtml(bookings, 'all', currency)}</div>
      </div>
    </div>`;
  }

  let currentFilter = 'all';
  function setBookingFilter(f, el) {
    currentFilter = f;
    document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
    el.classList.add('active');
    const client = Auth.currentClient();
    let bookings = Data.findWhere('bookings', b => b.ClientID === client.ClientID);
    if (f !== 'all') bookings = bookings.filter(b => b.Status === f);
    bookings.sort((a, b) => (b.CreatedAt || '').localeCompare(a.CreatedAt || ''));
    document.getElementById('bookings-list').innerHTML = bookingsListHtml(bookings, f, Data.getSettings().currency);
    startCountdowns();
  }

  function bookingsListHtml(bookings, filter, currency) {
    if (!bookings.length) {
      return `<div class="card"><div class="empty-state">
        <div class="empty-icon">📭</div>
        <h3>لا توجد حجوزات</h3>
        <p>لم تجد حجوزات في هذا التصنيف</p>
      </div></div>`;
    }
    return bookings.map(b => bookingFullCard(b, currency)).join('');
  }

  function bookingFullCard(b, currency) {
    const studio = Data.find('studios', 'StudioID', b.StudioID);
    const pkg = Data.find('packages', 'PackageID', b.PackageID);
    const photo = Data.find('photographers', 'PhotographerID', b.PhotographerID);
    const paid = Pricing.totalPaid(b.BookingID);
    const canCancel = b.Status === 'Pending' || b.Status === 'Confirmed';
    const canReview = b.Status === 'Completed';
    const hasReview = Data.findWhere('reviews', r => r.BookingID === b.BookingID).length > 0;
    const delivery = Data.find('deliveries', 'BookingID', b.BookingID);

    let actions = `<button class="btn btn-sm btn-outline" onclick="ClientScreens.viewBooking('${b.BookingID}')">التفاصيل</button>`;
    if (canCancel) actions += `<button class="btn btn-sm btn-danger" onclick="ClientScreens.cancelBookingPrompt('${b.BookingID}')">إلغاء</button>`;
    if (canReview && !hasReview) actions += `<button class="btn btn-sm btn-success" onclick="ClientScreens.reviewPrompt('${b.BookingID}')">⭐ قيّم الجلسة</button>`;
    if (delivery && (delivery.DeliveryStatus === 'Ready' || delivery.DeliveryStatus === 'Delivered') && delivery.GalleryURL) {
      actions += `<a class="btn btn-sm btn-primary" href="${Utils.escapeHtml(delivery.GalleryURL)}" target="_blank" rel="noopener">🖼 معرض الصور</a>`;
    }

    return `
    <div class="card mb-2">
      <div class="flex-between">
        <div>
          <h3>${Utils.escapeHtml(studio?.StudioName || '')}</h3>
          <p class="muted small">${Utils.escapeHtml(pkg?.PackageName || '')} — مع ${Utils.escapeHtml(photo?.FullName || '')}</p>
          <p class="small mt-1">📅 ${Utils.formatDate(b.SessionDate)} &nbsp;🕐 ${Utils.formatTime(b.StartTime)} – ${Utils.formatTime(b.EndTime)}</p>
        </div>
        <div style="text-align:left;">
          ${Utils.statusBadge(b.Status)}
          <div class="mt-1 font-bold">${Utils.formatMoney(b.TotalAmount, currency)}</div>
          <div class="muted small">مدفوع: ${Utils.formatMoney(paid, currency)}</div>
        </div>
      </div>
      ${b.Status === 'Pending' && b.HoldExpiresAt ? `<div class="mt-2"><span class="countdown" data-hold="${b.HoldExpiresAt}">⏳ جارٍ التحديث...</span></div>` : ''}
      ${b.Status === 'Cancelled' && b.CancelReason ? `<p class="text-danger small mt-2">سبب الإلغاء: ${Utils.escapeHtml(b.CancelReason)}</p>` : ''}
      <div class="btn-group mt-2">${actions}</div>
    </div>`;
  }

  // ---------- Booking details modal ----------
  function viewBooking(bookingId) {
    const d = Booking.getBookingDetails(bookingId);
    if (!d) { toast('الحجز غير موجود', 'error'); return; }
    const { booking: b, studio, pkg, photographer, equipment, payments, delivery } = d;
    const currency = Data.getSettings().currency;
    const paid = Pricing.totalPaid(b.BookingID);

    let qrHtml = '';
    if (b.QRCodeRef) {
      qrHtml = `<div class="text-center mt-2">
        <div class="qr-box"><img src="${QRHub.toDataURL(`STUDIOHUB|${b.QRCodeRef}|${b.BookingID}`, 150)}" width="150" height="150"></div>
        <div class="qr-ref" dir="ltr">${b.QRCodeRef}</div>
      </div>`;
    }

    const eqRows = equipment.length ? equipment.map(be => `
      <div class="detail-row">
        <span class="detail-label">${Utils.escapeHtml(be.equipment?.ItemName || '')} × ${be.Quantity}</span>
        <span class="detail-value">${Utils.formatMoney(be.RentalFee, currency)}</span>
      </div>`).join('') : '<p class="muted small">لا معدات إضافية</p>';

    const payRows = payments.length ? payments.map(p => `
      <div class="detail-row">
        <span class="detail-label">${Utils.PAYMENT_TYPE[p.PaymentType] || p.PaymentType} — ${Utils.PAYMENT_METHOD[p.Method] || p.Method} (${p.ReceiptNo})</span>
        <span class="detail-value ${p.PaymentType === 'Refund' ? 'text-danger' : 'text-success'}">${p.PaymentType === 'Refund' ? '−' : '+'}${Utils.formatMoney(p.Amount, currency)}</span>
      </div>`).join('') : '<p class="muted small">لا مدفوعات بعد</p>';

    openModal({
      title: `تفاصيل الحجز — ${b.BookingID}`,
      size: 'lg',
      body: `
        <div class="row">
          <div>
            <h4 class="text-gold">الجلسة</h4>
            <div class="detail-list">
              <div class="detail-row"><span class="detail-label">الاستوديو</span><span class="detail-value">${Utils.escapeHtml(studio.StudioName)}</span></div>
              <div class="detail-row"><span class="detail-label">الباقة</span><span class="detail-value">${Utils.escapeHtml(pkg.PackageName)}</span></div>
              <div class="detail-row"><span class="detail-label">المصور</span><span class="detail-value">${Utils.escapeHtml(photographer.FullName)}</span></div>
              <div class="detail-row"><span class="detail-label">التاريخ</span><span class="detail-value">${Utils.formatDate(b.SessionDate)}</span></div>
              <div class="detail-row"><span class="detail-label">الوقت</span><span class="detail-value">${Utils.formatTime(b.StartTime)} – ${Utils.formatTime(b.EndTime)}</span></div>
              <div class="detail-row"><span class="detail-label">الحالة</span><span class="detail-value">${Utils.statusBadge(b.Status)}</span></div>
              ${b.CancelReason ? `<div class="detail-row"><span class="detail-label">سبب الإلغاء</span><span class="detail-value text-danger">${Utils.escapeHtml(b.CancelReason)}</span></div>` : ''}
            </div>
            ${b.Status === 'Pending' && b.HoldExpiresAt ? `<div class="mt-2"><span class="countdown" data-hold="${b.HoldExpiresAt}">⏳ جارٍ التحديث...</span></div>` : ''}
            ${qrHtml}
          </div>
          <div>
            <h4 class="text-gold">المعدات</h4>
            <div class="detail-list">${eqRows}</div>
            <h4 class="text-gold mt-2">المدفوعات</h4>
            <div class="detail-list">${payRows}</div>
            <div class="detail-row" style="border-top:2px solid var(--gold);">
              <span class="detail-label font-bold">الإجمالي / المدفوع</span>
              <span class="detail-value font-bold">${Utils.formatMoney(b.TotalAmount, currency)} / ${Utils.formatMoney(paid, currency)}</span>
            </div>
            ${delivery && delivery.GalleryURL && (delivery.DeliveryStatus === 'Ready' || delivery.DeliveryStatus === 'Delivered') ? `
              <a class="btn btn-primary btn-block mt-2" href="${Utils.escapeHtml(delivery.GalleryURL)}" target="_blank" rel="noopener">🖼 فتح معرض الصور</a>` : ''}
          </div>
        </div>`,
      footer: `<button class="btn btn-outline" onclick="closeModal()">إغلاق</button>
        ${b.Status === 'Pending' ? `<button class="btn btn-primary" onclick="ClientScreens.payPending('${b.BookingID}')">إكمال الدفع</button>` : ''}`,
    });
    startCountdowns();
  }

  function payPending(bookingId) {
    closeModal();
    const d = Booking.getBookingDetails(bookingId);
    const b = d.booking;
    const currency = Data.getSettings().currency;
    const minDep = Pricing.minDeposit(b.TotalAmount);
    const alreadyDeposit = Pricing.paidAmount(bookingId, 'Deposit');
    const remaining = Math.max(0, minDep - alreadyDeposit);

    openModal({
      title: 'إكمال الدفع المقدم',
      body: `
        <p>الإجمالي: <strong>${Utils.formatMoney(b.TotalAmount, currency)}</strong></p>
        <p>الدفعة المقدمة المطلوبة (30%): <strong>${Utils.formatMoney(minDep, currency)}</strong></p>
        <p>مدفوع حتى الآن: <strong>${Utils.formatMoney(alreadyDeposit, currency)}</strong></p>
        <div class="form-group mt-2">
          <label class="form-label">مبلغ الدفعة الإضافية</label>
          <input class="form-input num" type="number" id="pay-amount" dir="ltr" style="text-align:left;" value="${remaining}" min="1">
        </div>
        <div class="form-group">
          <label class="form-label">طريقة الدفع</label>
          <select class="form-select" id="pay-method">
            <option value="Cash">نقداً</option><option value="Card">بطاقة</option><option value="Wallet">محفظة</option>
          </select>
        </div>
        <div id="pay-error"></div>`,
      footer: `<button class="btn btn-outline" onclick="closeModal()">إلغاء</button>
        <button class="btn btn-primary" onclick="ClientScreens.doPayPending('${bookingId}')">تسجيل الدفع</button>`,
    });
  }

  function doPayPending(bookingId) {
    const amount = Number(document.getElementById('pay-amount').value);
    const method = document.getElementById('pay-method').value;
    const user = Auth.currentUser();
    const payResult = Booking.recordPayment({ bookingId, paymentType: 'Deposit', method, amount, recordedBy: user.UserID });
    if (!payResult.ok) { toast(payResult.error, 'error'); return; }
    const confirmResult = Booking.confirmBooking(bookingId, user.UserID);
    if (!confirmResult.ok) { toast(confirmResult.error, 'error'); return; }
    closeModal();
    toast('تم الدفع وتأكيد الحجز بنجاح! 🎉', 'success');
    App.rerender();
  }

  // ---------- Cancel ----------
  function cancelBookingPrompt(bookingId) {
    const d = Booking.getBookingDetails(bookingId);
    const b = d.booking;
    const currency = Data.getSettings().currency;
    const preview = Pricing.refundPreview(b);
    const pctText = preview.percent === 1 ? '100%' : preview.percent === 0.5 ? '50%' : '0%';

    openModal({
      title: 'إلغاء الحجز',
      body: `
        <p>هل أنت متأكد من إلغاء هذا الحجز؟</p>
        <div class="quote-box mt-2">
          <div class="quote-line"><span class="quote-label">الوقت المتبقي قبل الجلسة</span><span class="quote-value">${preview.hoursLeft > 0 ? preview.hoursLeft.toFixed(1) + ' ساعة' : 'انتهى الوقت'}</span></div>
          <div class="quote-line"><span class="quote-label">نسبة الاسترداد</span><span class="quote-value">${pctText}</span></div>
          <div class="quote-line"><span class="quote-label">المبلغ المدفوع</span><span class="quote-value">${Utils.formatMoney(preview.paid, currency)}</span></div>
          <div class="quote-total"><span>مبلغ الاسترداد</span><span class="text-success">${Utils.formatMoney(preview.refund, currency)}</span></div>
        </div>
        <p class="small muted mt-2">سياسة الإلغاء: ‎≥48 ساعة = 100%، 24–48 ساعة = 50%، أقل من 24 ساعة = 0%.</p>
        <div class="form-group mt-2">
          <label class="form-label">سبب الإلغاء</label>
          <input class="form-input" id="cancel-reason" value="إلغاء من قبل العميل">
        </div>`,
      footer: `<button class="btn btn-outline" onclick="closeModal()">تراجع</button>
        <button class="btn btn-danger" onclick="ClientScreens.doCancel('${bookingId}')">تأكيد الإلغاء</button>`,
    });
  }

  function doCancel(bookingId) {
    const reason = document.getElementById('cancel-reason').value;
    const user = Auth.currentUser();
    const result = Booking.cancelBooking(bookingId, reason, user.UserID);
    if (!result.ok) { toast(result.error, 'error'); return; }
    closeModal();
    toast(result.refund > 0 ? `تم الإلغاء وتم استرداد ${Utils.formatMoneyText(result.refund)}` : 'تم إلغاء الحجز', 'success');
    App.rerender();
  }

  // ---------- Review ----------
  function reviewPrompt(bookingId) {
    openModal({
      title: 'تقييم الجلسة',
      body: `
        <div class="form-group">
          <label class="form-label">التقييم</label>
          <div class="star-rating" id="star-rating">
            ${[1, 2, 3, 4, 5].map(n => `<span class="star" data-value="${n}" onclick="ClientScreens.setStar(${n})">★</span>`).join('')}
          </div>
          <input type="hidden" id="review-rating" value="0">
        </div>
        <div class="form-group">
          <label class="form-label">تعليقك</label>
          <textarea class="form-textarea" id="review-comment" placeholder="شاركنا تجربتك..."></textarea>
        </div>`,
      footer: `<button class="btn btn-outline" onclick="closeModal()">إلغاء</button>
        <button class="btn btn-primary" onclick="ClientScreens.submitReview('${bookingId}')">إرسال التقييم</button>`,
    });
  }

  function setStar(n) {
    document.getElementById('review-rating').value = n;
    document.querySelectorAll('#star-rating .star').forEach(s => {
      s.classList.toggle('filled', Number(s.dataset.value) <= n);
    });
  }

  function submitReview(bookingId) {
    const rating = Number(document.getElementById('review-rating').value);
    const comment = document.getElementById('review-comment').value;
    const client = Auth.currentClient();
    if (!rating) { toast('يرجى اختيار التقييم بالنجوم', 'warning'); return; }
    const result = Booking.addReview({ bookingId, clientId: client.ClientID, rating, comment });
    if (!result.ok) { toast(result.error, 'error'); return; }
    closeModal();
    toast('شكراً لتقييمك! ⭐', 'success');
    App.rerender();
  }

  // ---------- Notifications ----------
  function renderNotifications() {
    const client = Auth.currentClient();
    if (!client) { App.navigate('login'); return ''; }
    const notifs = Data.findWhere('notifications', n => n.ClientID === client.ClientID)
      .sort((a, b) => (b.SentAt || '').localeCompare(a.SentAt || ''));

    return `
    <div class="page page-dark">
      <div class="container-narrow">
        <div class="page-header flex-between">
          <div>
            <h1 class="page-title">الإشعارات</h1>
            <p class="page-subtitle">تحديثات حجوزاتك ومعرضك</p>
          </div>
          ${notifs.length ? `<button class="btn btn-sm btn-outline" onclick="ClientScreens.markAllRead()">تحديد الكل كمقروء</button>` : ''}
        </div>
        <div class="card" style="padding:0;overflow:hidden;">
          ${notifs.length ? notifs.map(n => `
            <div class="notif-item ${n.IsRead ? '' : 'unread'}" onclick="ClientScreens.markRead('${n.NotificationID}')">
              <span class="notif-icon">${n.Channel === 'InApp' ? '🔔' : '📨'}</span>
              <div class="notif-body">
                <div class="notif-message">${Utils.escapeHtml(n.MessageBody)}</div>
                <div class="notif-time">${Utils.formatDateTime(n.SentAt)} ${!n.IsRead ? '• <span class="text-gold">جديد</span>' : ''}</div>
              </div>
            </div>`).join('') : `
            <div class="empty-state">
              <div class="empty-icon">🔕</div>
              <h3>لا إشعارات</h3>
              <p>ستظهر هنا تحديثات حجوزاتك</p>
            </div>`}
        </div>
        <p class="small muted text-center mt-2">الإشعارات داخل التطبيق فقط (InApp) — لم يتم توصيل مزود SMS أو بريد إلكتروني.</p>
      </div>
    </div>`;
  }

  function markRead(notificationId) {
    Data.update('notifications', 'NotificationID', notificationId, { IsRead: true });
    App.rerender();
  }
  function markAllRead() {
    const client = Auth.currentClient();
    Data.findWhere('notifications', n => n.ClientID === client.ClientID).forEach(n => {
      Data.update('notifications', 'NotificationID', n.NotificationID, { IsRead: true });
    });
    App.rerender();
  }

  // ---------- Settings ----------
  function renderSettings() {
    const settings = Data.getSettings();
    const user = Auth.currentUser();
    const client = Auth.currentClient();
    return `
    <div class="page page-dark">
      <div class="container-narrow">
        <div class="page-header"><h1 class="page-title">الإعدادات</h1></div>
        <div class="card mb-3">
          <h3>حسابك</h3>
          <div class="detail-list mt-2">
            <div class="detail-row"><span class="detail-label">الاسم</span><span class="detail-value">${Utils.escapeHtml(client?.FullName || '')}</span></div>
            <div class="detail-row"><span class="detail-label">البريد</span><span class="detail-value" dir="ltr">${Utils.escapeHtml(user?.Username || '')}</span></div>
            <div class="detail-row"><span class="detail-label">الهاتف</span><span class="detail-value" dir="ltr">${Utils.escapeHtml(client?.Phone || '')}</span></div>
            <div class="detail-row"><span class="detail-label">المدينة / الحي</span><span class="detail-value">${Utils.escapeHtml(client?.City || '')} / ${Utils.escapeHtml(client?.District || '')}</span></div>
          </div>
        </div>
        <div class="card mb-3">
          <h3>إعدادات التطبيق</h3>
          <div class="form-group mt-2">
            <label class="form-label">العملة</label>
            <input class="form-input" id="set-currency" value="${Utils.escapeHtml(settings.currency)}">
          </div>
          <div class="detail-row">
            <span class="detail-label">وضع التخزين</span>
            <span class="detail-value"><span class="badge badge-warning">تجريبي — localStorage</span></span>
          </div>
          <div class="detail-row">
            <span class="detail-label">بوابة الدفع</span>
            <span class="detail-value"><span class="badge badge-warning">دفع تجريبي داخل النظام</span></span>
          </div>
          <div class="detail-row">
            <span class="detail-label">SMS / البريد</span>
            <span class="detail-value"><span class="badge badge-neutral">غير متصل — إشعارات داخلية فقط</span></span>
          </div>
          <button class="btn btn-primary mt-2" onclick="ClientScreens.saveSettings()">حفظ الإعدادات</button>
        </div>
        <div class="card">
          <h3 class="text-danger">منطقة الخطر</h3>
          <p class="muted small mt-1">إعادة تعيين جميع البيانات إلى الحالة الافتراضية (سيتم حذف حجوزاتك).</p>
          <button class="btn btn-danger mt-2" onclick="ClientScreens.resetData()">إعادة تعيين البيانات التجريبية</button>
        </div>
      </div>
    </div>`;
  }

  function saveSettings() {
    const currency = document.getElementById('set-currency').value.trim() || 'ر.ي';
    Data.saveSettings({ currency });
    toast('تم حفظ الإعدادات', 'success');
    App.rerender();
  }

  function resetData() {
    if (!confirm('هل أنت متأكد؟ سيتم حذف جميع البيانات وإعادة تعيينها افتراضياً.')) return;
    Data.resetAll();
    toast('تمت إعادة تعيين البيانات', 'success');
    Auth.logout();
    App.navigate('login');
  }

  // ---------- Countdown timer ----------
  let countdownInterval = null;
  function startCountdowns() {
    if (countdownInterval) clearInterval(countdownInterval);
    countdownInterval = setInterval(() => {
      document.querySelectorAll('.countdown[data-hold]').forEach(el => {
        const expiresAt = new Date(el.dataset.hold).getTime();
        const remaining = expiresAt - Date.now();
        if (remaining <= 0) {
          el.classList.add('expired');
          el.textContent = '⏰ انتهت المهلة';
          // auto-expire the booking
          Booking.expireAllHolds();
          return;
        }
        const mins = Math.floor(remaining / 60000);
        const secs = Math.floor((remaining % 60000) / 1000);
        el.textContent = `⏳ متبقي ${mins}:${String(secs).padStart(2, '0')} لتأكيد الحجز`;
      });
    }, 1000);
  }

  return {
    renderHome, renderBookingFlow, renderBookings, renderNotifications, renderSettings,
    flowSelect, flowNext, flowBack, changeEqQty, submitBooking,
    viewBooking, payPending, doPayPending, cancelBookingPrompt, doCancel,
    reviewPrompt, setStar, submitReview,
    markRead, markAllRead, saveSettings, resetData, setBookingFilter,
    startCountdowns,
  };
})();
