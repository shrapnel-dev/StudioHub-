/* ============ StudioHub Front Desk Screens ============ */
'use strict';

const FrontDeskScreens = (() => {

  // ---------- Today's bookings ----------
  function renderToday() {
    Booking.expireAllHolds();
    const today = Utils.todayStr();
    const bookings = Data.findWhere('bookings', b => b.SessionDate === today && b.Status !== 'Cancelled')
      .sort((a, b) => a.StartTime.localeCompare(b.StartTime));
    const currency = Data.getSettings().currency;
    const stats = {
      total: bookings.length,
      confirmed: bookings.filter(b => b.Status === 'Confirmed').length,
      checkedIn: bookings.filter(b => b.Status === 'CheckedIn').length,
      completed: bookings.filter(b => b.Status === 'Completed').length,
      pending: bookings.filter(b => b.Status === 'Pending').length,
    };

    return `
    <div class="page page-dark">
      <div class="container">
        <div class="page-header">
          <h1 class="page-title">حجوزات اليوم — ${Utils.formatDate(today)}</h1>
          <p class="page-subtitle">لوحة موظف الاستقبال</p>
        </div>
        <div class="grid grid-4 mb-3">
          <div class="card card-dark stat-card"><div class="stat-value">${stats.total}</div><div class="stat-label">إجمالي اليوم</div></div>
          <div class="card card-dark stat-card"><div class="stat-value" style="color:var(--warning)">${stats.pending}</div><div class="stat-label">قيد الانتظار</div></div>
          <div class="card card-dark stat-card"><div class="stat-value" style="color:var(--info-light)">${stats.confirmed}</div><div class="stat-label">مؤكد</div></div>
          <div class="card card-dark stat-card"><div class="stat-value" style="color:var(--success-light)">${stats.checkedIn + stats.completed}</div><div class="stat-label">حاضر/مكتمل</div></div>
        </div>
        <div class="btn-group mb-3">
          <button class="btn btn-primary" onclick="App.navigate('frontdesk_walkin')">＋ حجز حضوري (Walk-in)</button>
          <button class="btn btn-outline-light" onclick="App.navigate('frontdesk_checkin')">📷 تسجيل حضور بـ QR</button>
          <button class="btn btn-outline-light" onclick="App.navigate('frontdesk_search')">🔍 بحث الحجوزات</button>
          <button class="btn btn-outline-light" onclick="App.navigate('frontdesk_payments')">💳 المدفوعات</button>
        </div>
        <div class="card" style="padding:0;overflow:hidden;">
          ${bookings.length ? `
          <div class="table-wrap" style="border:none;">
            <table class="data-table">
              <thead><tr><th>الوقت</th><th>العميل</th><th>الاستوديو</th><th>المصور</th><th>الإجمالي</th><th>الحالة</th><th>إجراءات</th></tr></thead>
              <tbody>
                ${bookings.map(b => {
                  const client = Data.find('clients', 'ClientID', b.ClientID);
                  const studio = Data.find('studios', 'StudioID', b.StudioID);
                  const photo = Data.find('photographers', 'PhotographerID', b.PhotographerID);
                  return `<tr>
                    <td class="num" dir="ltr">${Utils.formatTime(b.StartTime)}</td>
                    <td>${Utils.escapeHtml(client?.FullName || '')}<div class="muted small" dir="ltr">${Utils.escapeHtml(client?.Phone || '')}</div></td>
                    <td>${Utils.escapeHtml(studio?.StudioName || '')}</td>
                    <td>${Utils.escapeHtml(photo?.FullName || '')}</td>
                    <td class="num">${Utils.formatMoney(b.TotalAmount, currency)}</td>
                    <td>${Utils.statusBadge(b.Status)}${b.Status === 'Pending' && b.HoldExpiresAt ? `<div><span class="countdown" data-hold="${b.HoldExpiresAt}" style="font-size:0.75rem;">...</span></div>` : ''}</td>
                    <td><div class="table-actions">
                      ${b.Status === 'Confirmed' ? `<button class="btn btn-sm btn-success" onclick="FrontDeskScreens.quickCheckIn('${b.QRCodeRef}')">✓ حضور</button>` : ''}
                      ${b.Status === 'Pending' ? `<button class="btn btn-sm btn-primary" onclick="FrontDeskScreens.payAndConfirm('${b.BookingID}')">دفع وتأكيد</button>` : ''}
                      <button class="btn btn-sm btn-outline" onclick="FrontDeskScreens.viewDetails('${b.BookingID}')">تفاصيل</button>
                    </div></td>
                  </tr>`;
                }).join('')}
              </tbody>
            </table>
          </div>` : `<div class="empty-state"><div class="empty-icon">📅</div><h3>لا حجوزات اليوم</h3><p>لا توجد حجوزات مجدولة لهذا اليوم</p></div>`}
        </div>
      </div>
    </div>`;
  }

  // ---------- Walk-in booking ----------
  function renderWalkIn() {
    const studios = Data.findWhere('studios', s => s.Status === 'Available');
    const packages = Data.findWhere('packages', p => p.IsActive);
    const photographers = Data.findWhere('photographers', p => p.Status === 'Active');
    const clients = Data.read('clients');
    const currency = Data.getSettings().currency;
    const today = Utils.todayStr();

    return `
    <div class="page page-dark">
      <div class="container-narrow">
        <div class="page-header">
          <h1 class="page-title">حجز حضوري (Walk-in)</h1>
          <p class="page-subtitle">إنشاء حجز لعميل حاضر في الاستوديو</p>
        </div>
        <div class="card">
          <form onsubmit="FrontDeskScreens.submitWalkIn(event)">
            <div class="form-group">
              <label class="form-label">العميل <span class="req">*</span></label>
              <select class="form-select" id="wi-client" required>
                <option value="">— اختر العميل —</option>
                ${clients.map(c => `<option value="${c.ClientID}">${Utils.escapeHtml(c.FullName)} — <span dir="ltr">${c.Phone}</span></option>`).join('')}
              </select>
              <div class="form-help">إذا كان العميل جديداً، أنشئ حسابه أولاً من شاشة التسجيل.</div>
            </div>
            <div class="form-row">
              <div class="form-group">
                <label class="form-label">الاستوديو <span class="req">*</span></label>
                <select class="form-select" id="wi-studio" required>
                  <option value="">— اختر —</option>
                  ${studios.map(s => `<option value="${s.StudioID}">${Utils.escapeHtml(s.StudioName)}</option>`).join('')}
                </select>
              </div>
              <div class="form-group">
                <label class="form-label">الباقة <span class="req">*</span></label>
                <select class="form-select" id="wi-package" required>
                  <option value="">— اختر —</option>
                  ${packages.map(p => `<option value="${p.PackageID}">${Utils.escapeHtml(p.PackageName)} (${p.DurationHours}س)</option>`).join('')}
                </select>
              </div>
            </div>
            <div class="form-group">
              <label class="form-label">المصور <span class="req">*</span></label>
              <select class="form-select" id="wi-photographer" required>
                <option value="">— اختر —</option>
                ${photographers.map(p => `<option value="${p.PhotographerID}">${Utils.escapeHtml(p.FullName)}</option>`).join('')}
              </select>
            </div>
            <div class="form-row">
              <div class="form-group">
                <label class="form-label">التاريخ <span class="req">*</span></label>
                <input class="form-input" type="date" id="wi-date" min="${today}" value="${today}" required>
              </div>
              <div class="form-group">
                <label class="form-label">البداية <span class="req">*</span></label>
                <input class="form-input" type="time" id="wi-start" required>
              </div>
              <div class="form-group">
                <label class="form-label">النهاية <span class="req">*</span></label>
                <input class="form-input" type="time" id="wi-end" required>
              </div>
            </div>
            <div class="form-group">
              <label class="form-label">الدفع المقدم (30% على الأقل)</label>
              <input class="form-input num" type="number" id="wi-deposit" dir="ltr" style="text-align:left;" placeholder="سيُحسب تلقائياً">
              <div class="form-help">اتركه فارغاً لحساب 30% تلقائياً، أو أدخل مبلغاً يدوياً.</div>
            </div>
            <div class="form-group">
              <label class="form-label">طريقة الدفع</label>
              <select class="form-select" id="wi-method">
                <option value="Cash">نقداً</option><option value="Card">بطاقة</option><option value="Wallet">محفظة</option>
              </select>
            </div>
            <div id="wi-error"></div>
            <div class="btn-group">
              <button class="btn btn-outline" type="button" onclick="App.navigate('frontdesk_today')">إلغاء</button>
              <button class="btn btn-primary" type="submit">إنشاء الحجز وتأكيد</button>
            </div>
          </form>
        </div>
      </div>
    </div>`;
  }

  async function submitWalkIn(event) {
    event.preventDefault();
    const user = Auth.currentUser();
    const clientId = document.getElementById('wi-client').value;
    const studioId = document.getElementById('wi-studio').value;
    const packageId = document.getElementById('wi-package').value;
    const photographerId = document.getElementById('wi-photographer').value;
    const date = document.getElementById('wi-date').value;
    const startTime = document.getElementById('wi-start').value;
    const endTime = document.getElementById('wi-end').value;
    const depositInput = document.getElementById('wi-deposit').value;
    const method = document.getElementById('wi-method').value;
    const errorBox = document.getElementById('wi-error');
    errorBox.innerHTML = '';

    if (Utils.timeToMinutes(endTime) <= Utils.timeToMinutes(startTime)) {
      errorBox.innerHTML = `<div class="form-error mb-2">وقت النهاية يجب أن يكون بعد البداية</div>`;
      return;
    }

    const pkg = Data.find('packages', 'PackageID', packageId);
    const quote = Pricing.computeQuote({ packageId, photographerId, equipmentLines: [] });
    const minDep = Pricing.minDeposit(quote.total);
    const depositAmount = depositInput ? Number(depositInput) : minDep;

    if (depositAmount < minDep) {
      errorBox.innerHTML = `<div class="form-error mb-2">الدفعة المقدمة أقل من 30% المطلوب: ${Utils.formatMoneyText(minDep)}</div>`;
      return;
    }

    const result = Booking.createBooking({
      clientId, studioId, packageId, photographerId,
      sessionDate: date, startTime, endTime,
      equipmentLines: [], createdBy: user.UserID,
    });
    if (!result.ok) {
      errorBox.innerHTML = `<div class="form-error mb-2">⚠ ${Utils.escapeHtml(result.error)}</div>`;
      return;
    }

    Booking.recordPayment({ bookingId: result.booking.BookingID, paymentType: 'Deposit', method, amount: depositAmount, recordedBy: user.UserID });
    const confirmResult = Booking.confirmBooking(result.booking.BookingID, user.UserID);
    if (!confirmResult.ok) {
      errorBox.innerHTML = `<div class="form-error mb-2">⚠ ${Utils.escapeHtml(confirmResult.error)}</div>`;
      return;
    }

    toast(`تم إنشاء الحجز وتأكيدها! رمز QR: ${confirmResult.booking.QRCodeRef}`, 'success');
    App.navigate('frontdesk_today');
  }

  // ---------- QR check-in ----------
  function renderCheckIn() {
    return `
    <div class="page page-dark">
      <div class="container-narrow">
        <div class="page-header">
          <h1 class="page-title">📷 تسجيل الحضور بـ QR</h1>
          <p class="page-subtitle">أدخل رمز QRCodeRef أو امسحه من تذكرة العميل</p>
        </div>
        <div class="card">
          <form onsubmit="FrontDeskScreens.doCheckIn(event)">
            <div class="form-group">
              <label class="form-label">رمز الحجز (QRCodeRef)</label>
              <input class="form-input" id="ci-qr" dir="ltr" style="text-align:left;font-family:monospace;" placeholder="SH-XXXXXXXXXX" required>
            </div>
            <div id="ci-error"></div>
            <button class="btn btn-primary btn-block btn-lg" type="submit">تسجيل الحضور</button>
          </form>
          <div class="divider"></div>
          <h4>حجوزات مؤكدة اليوم (اضغط للتحديد)</h4>
          <div class="mt-2">
            ${Data.findWhere('bookings', b => b.SessionDate === Utils.todayStr() && b.Status === 'Confirmed' && b.QRCodeRef)
              .map(b => {
                const client = Data.find('clients', 'ClientID', b.ClientID);
                return `<div class="demo-account-chip" onclick="document.getElementById('ci-qr').value='${b.QRCodeRef}'">
                  <span class="demo-account-role">${Utils.escapeHtml(client?.FullName || '')}</span>
                  <span class="demo-account-email" dir="ltr">${b.QRCodeRef} · ${Utils.formatTime(b.StartTime)}</span>
                </div>`;
              }).join('') || '<p class="muted small">لا حجوزات مؤكدة اليوم</p>'}
          </div>
        </div>
      </div>
    </div>`;
  }

  function doCheckIn(event) {
    event.preventDefault();
    const qr = document.getElementById('ci-qr').value.trim();
    const user = Auth.currentUser();
    const errorBox = document.getElementById('ci-error');
    const result = Booking.checkIn(qr, user.UserID);
    if (!result.ok) {
      errorBox.innerHTML = `<div class="form-error mb-2">⚠ ${Utils.escapeHtml(result.error)}</div>`;
      return;
    }
    toast(`تم تسجيل حضور ${Data.find('clients', 'ClientID', result.booking.ClientID)?.FullName || ''} بنجاح!`, 'success');
    App.navigate('frontdesk_today');
  }

  function quickCheckIn(qr) {
    const user = Auth.currentUser();
    const result = Booking.checkIn(qr, user.UserID);
    if (!result.ok) { toast(result.error, 'error'); return; }
    toast('تم تسجيل الحضور بنجاح!', 'success');
    App.rerender();
  }

  // ---------- Search ----------
  function renderSearch() {
    return `
    <div class="page page-dark">
      <div class="container-narrow">
        <div class="page-header"><h1 class="page-title">🔍 بحث الحجوزات</h1></div>
        <div class="card">
          <div class="form-group">
            <label class="form-label">ابحث برقم الهاتف أو رمز QR أو رقم الحجز</label>
            <input class="form-input" id="search-q" dir="ltr" style="text-align:left;" placeholder="7XXXXXXXX أو SH-XXXX أو BK_...">
          </div>
          <button class="btn btn-primary btn-block" onclick="FrontDeskScreens.doSearch()">بحث</button>
          <div id="search-results" class="mt-3"></div>
        </div>
      </div>
    </div>`;
  }

  function doSearch() {
    const q = document.getElementById('search-q').value.trim();
    if (!q) return;
    const results = [];
    // by phone
    const clients = Data.findWhere('clients', c => c.Phone.includes(q));
    clients.forEach(c => {
      Data.findWhere('bookings', b => b.ClientID === c.ClientID).forEach(b => results.push(b));
    });
    // by QR ref
    Data.findWhere('bookings', b => b.QRCodeRef && b.QRCodeRef.toLowerCase().includes(q.toLowerCase()))
      .forEach(b => { if (!results.find(r => r.BookingID === b.BookingID)) results.push(b); });
    // by booking id
    Data.findWhere('bookings', b => b.BookingID.toLowerCase().includes(q.toLowerCase()))
      .forEach(b => { if (!results.find(r => r.BookingID === b.BookingID)) results.push(b); });

    const currency = Data.getSettings().currency;
    const box = document.getElementById('search-results');
    if (!results.length) {
      box.innerHTML = `<div class="empty-state"><div class="empty-icon">🔍</div><h3>لا نتائج</h3><p>لم نجد حجوزات مطابقة</p></div>`;
      return;
    }
    box.innerHTML = results.map(b => {
      const client = Data.find('clients', 'ClientID', b.ClientID);
      const studio = Data.find('studios', 'StudioID', b.StudioID);
      return `<div class="schedule-day">
        <div class="schedule-day-header">
          <div>
            <strong>${Utils.escapeHtml(client?.FullName || '')}</strong>
            <div class="muted small" dir="ltr">${Utils.escapeHtml(client?.Phone || '')}</div>
            <div class="small">${Utils.escapeHtml(studio?.StudioName || '')} — ${Utils.formatDate(b.SessionDate)} ${Utils.formatTime(b.StartTime)}</div>
            <div class="muted small" dir="ltr">${b.BookingID} ${b.QRCodeRef ? '· ' + b.QRCodeRef : ''}</div>
          </div>
          <div>${Utils.statusBadge(b.Status)}</div>
        </div>
        <div class="btn-group">
          <button class="btn btn-sm btn-outline" onclick="FrontDeskScreens.viewDetails('${b.BookingID}')">تفاصيل</button>
          ${b.Status === 'Confirmed' ? `<button class="btn btn-sm btn-success" onclick="FrontDeskScreens.quickCheckIn('${b.QRCodeRef}')">✓ حضور</button>` : ''}
        </div>
      </div>`;
    }).join('');
  }

  // ---------- Payments ----------
  function renderPayments() {
    const payments = Data.read('payments').sort((a, b) => (b.PaidAt || '').localeCompare(a.PaidAt || ''));
    const currency = Data.getSettings().currency;
    const totalDeposits = payments.filter(p => p.PaymentType === 'Deposit').reduce((s, p) => s + p.Amount, 0);
    const totalBalance = payments.filter(p => p.PaymentType === 'Balance').reduce((s, p) => s + p.Amount, 0);
    const totalRefunds = payments.filter(p => p.PaymentType === 'Refund').reduce((s, p) => s + p.Amount, 0);

    return `
    <div class="page page-dark">
      <div class="container">
        <div class="page-header"><h1 class="page-title">💳 المدفوعات</h1></div>
        <div class="grid grid-3 mb-3">
          <div class="card card-dark stat-card"><div class="stat-value" style="color:var(--success-light)">${Utils.formatMoney(totalDeposits, currency)}</div><div class="stat-label">الدفعات المقدمة</div></div>
          <div class="card card-dark stat-card"><div class="stat-value" style="color:var(--info-light)">${Utils.formatMoney(totalBalance, currency)}</div><div class="stat-label">الأرصدة المستلمة</div></div>
          <div class="card card-dark stat-card"><div class="stat-value" style="color:var(--danger-light)">${Utils.formatMoney(totalRefunds, currency)}</div><div class="stat-label">المستردات</div></div>
        </div>
        <div class="card" style="padding:0;overflow:hidden;">
          ${payments.length ? `
          <div class="table-wrap" style="border:none;">
            <table class="data-table">
              <thead><tr><th>إيصال</th><th>الحجز</th><th>النوع</th><th>الطريقة</th><th>المبلغ</th><th>التاريخ</th></tr></thead>
              <tbody>
                ${payments.map(p => `
                  <tr>
                    <td dir="ltr" class="num">${p.ReceiptNo}</td>
                    <td dir="ltr" class="num small">${p.BookingID}</td>
                    <td><span class="badge ${p.PaymentType === 'Refund' ? 'badge-danger' : p.PaymentType === 'Deposit' ? 'badge-warning' : 'badge-info'}">${Utils.PAYMENT_TYPE[p.PaymentType] || p.PaymentType}</span></td>
                    <td>${Utils.PAYMENT_METHOD[p.Method] || p.Method}</td>
                    <td class="num ${p.PaymentType === 'Refund' ? 'text-danger' : 'text-success'}">${p.PaymentType === 'Refund' ? '−' : '+'}${Utils.formatMoney(p.Amount, currency)}</td>
                    <td class="small">${Utils.formatDateTime(p.PaidAt)}</td>
                  </tr>`).join('')}
              </tbody>
            </table>
          </div>` : `<div class="empty-state"><div class="empty-icon">💳</div><h3>لا مدفوعات</h3></div>`}
        </div>
      </div>
    </div>`;
  }

  // ---------- Details modal ----------
  function viewDetails(bookingId) {
    const d = Booking.getBookingDetails(bookingId);
    if (!d) { toast('الحجز غير موجود', 'error'); return; }
    const { booking: b, client, studio, pkg, photographer, equipment, payments } = d;
    const currency = Data.getSettings().currency;
    const paid = Pricing.totalPaid(b.BookingID);
    const remaining = b.TotalAmount - paid;

    openModal({
      title: `حجز ${b.BookingID}`,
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
              <div class="detail-row"><span class="detail-label">الباقة</span><span class="detail-value">${Utils.escapeHtml(pkg.PackageName)}</span></div>
              <div class="detail-row"><span class="detail-label">المصور</span><span class="detail-value">${Utils.escapeHtml(photographer.FullName)}</span></div>
              <div class="detail-row"><span class="detail-label">الموعد</span><span class="detail-value">${Utils.formatDate(b.SessionDate)} ${Utils.formatTime(b.StartTime)}</span></div>
              <div class="detail-row"><span class="detail-label">الحالة</span><span class="detail-value">${Utils.statusBadge(b.Status)}</span></div>
            </div>
          </div>
          <div>
            <h4 class="text-gold">المالية</h4>
            <div class="detail-list">
              <div class="detail-row"><span class="detail-label">الإجمالي</span><span class="detail-value">${Utils.formatMoney(b.TotalAmount, currency)}</span></div>
              <div class="detail-row"><span class="detail-label">المدفوع</span><span class="detail-value text-success">${Utils.formatMoney(paid, currency)}</span></div>
              <div class="detail-row"><span class="detail-label">المتبقي</span><span class="detail-value ${remaining > 0 ? 'text-danger' : ''}">${Utils.formatMoney(Math.max(0, remaining), currency)}</span></div>
            </div>
            ${b.QRCodeRef ? `<div class="text-center mt-2"><div class="qr-box"><img src="${QRHub.toDataURL(`STUDIOHUB|${b.QRCodeRef}|${b.BookingID}`, 120)}" width="120"></div><div class="qr-ref" dir="ltr">${b.QRCodeRef}</div></div>` : ''}
          </div>
        </div>`,
      footer: `
        <button class="btn btn-outline" onclick="closeModal()">إغلاق</button>
        ${b.Status === 'Pending' ? `<button class="btn btn-primary" onclick="FrontDeskScreens.payAndConfirm('${b.BookingID}')">دفع وتأكيد</button>` : ''}
        ${b.Status === 'Confirmed' ? `<button class="btn btn-success" onclick="FrontDeskScreens.quickCheckIn('${b.QRCodeRef}')">✓ تسجيل حضور</button>` : ''}
        ${remaining > 0 && (b.Status === 'Confirmed' || b.Status === 'CheckedIn' || b.Status === 'Completed') ? `<button class="btn btn-primary" onclick="FrontDeskScreens.collectBalance('${b.BookingID}')">تحصيل الرصيد</button>` : ''}`,
    });
  }

  function payAndConfirm(bookingId) {
    closeModal();
    const d = Booking.getBookingDetails(bookingId);
    const b = d.booking;
    const currency = Data.getSettings().currency;
    const minDep = Pricing.minDeposit(b.TotalAmount);
    const alreadyDeposit = Pricing.paidAmount(bookingId, 'Deposit');
    const remaining = Math.max(0, minDep - alreadyDeposit);

    openModal({
      title: 'تسجيل دفعة وتأكيد الحجز',
      body: `
        <p>الإجمالي: <strong>${Utils.formatMoney(b.TotalAmount, currency)}</strong> — المطلوب (30%): <strong>${Utils.formatMoney(minDep, currency)}</strong></p>
        <p>مدفوع: <strong>${Utils.formatMoney(alreadyDeposit, currency)}</strong></p>
        <div class="form-group mt-2">
          <label class="form-label">مبلغ الدفعة</label>
          <input class="form-input num" type="number" id="fd-deposit" dir="ltr" style="text-align:left;" value="${remaining || minDep}" min="1">
        </div>
        <div class="form-group">
          <label class="form-label">الطريقة</label>
          <select class="form-select" id="fd-method"><option value="Cash">نقداً</option><option value="Card">بطاقة</option><option value="Wallet">محفظة</option></select>
        </div>
        <div id="fd-error"></div>`,
      footer: `<button class="btn btn-outline" onclick="closeModal()">إلغاء</button>
        <button class="btn btn-primary" onclick="FrontDeskScreens.doPayAndConfirm('${bookingId}')">تأكيد</button>`,
    });
  }

  function doPayAndConfirm(bookingId) {
    const amount = Number(document.getElementById('fd-deposit').value);
    const method = document.getElementById('fd-method').value;
    const user = Auth.currentUser();
    const errorBox = document.getElementById('fd-error');
    const payResult = Booking.recordPayment({ bookingId, paymentType: 'Deposit', method, amount, recordedBy: user.UserID });
    if (!payResult.ok) { errorBox.innerHTML = `<div class="form-error">${Utils.escapeHtml(payResult.error)}</div>`; return; }
    const confirmResult = Booking.confirmBooking(bookingId, user.UserID);
    if (!confirmResult.ok) { errorBox.innerHTML = `<div class="form-error">${Utils.escapeHtml(confirmResult.error)}</div>`; return; }
    closeModal();
    toast('تم الدفع وتأكيد الحجز!', 'success');
    App.rerender();
  }

  function collectBalance(bookingId) {
    const d = Booking.getBookingDetails(bookingId);
    const b = d.booking;
    const currency = Data.getSettings().currency;
    const paid = Pricing.totalPaid(bookingId);
    const remaining = b.TotalAmount - paid;

    openModal({
      title: 'تحصيل الرصيد المتبقي',
      body: `
        <p>الإجمالي: <strong>${Utils.formatMoney(b.TotalAmount, currency)}</strong></p>
        <p>المدفوع: <strong>${Utils.formatMoney(paid, currency)}</strong></p>
        <p>المتبقي: <strong class="text-danger">${Utils.formatMoney(remaining, currency)}</strong></p>
        <div class="form-group mt-2">
          <label class="form-label">المبلغ المستلم</label>
          <input class="form-input num" type="number" id="fd-balance" dir="ltr" style="text-align:left;" value="${remaining}" min="1" max="${remaining}">
        </div>
        <div class="form-group">
          <label class="form-label">الطريقة</label>
          <select class="form-select" id="fd-bmethod"><option value="Cash">نقداً</option><option value="Card">بطاقة</option><option value="Wallet">محفظة</option></select>
        </div>`,
      footer: `<button class="btn btn-outline" onclick="closeModal()">إلغاء</button>
        <button class="btn btn-primary" onclick="FrontDeskScreens.doCollectBalance('${bookingId}')">تحصيل</button>`,
    });
  }

  function doCollectBalance(bookingId) {
    const amount = Number(document.getElementById('fd-balance').value);
    const method = document.getElementById('fd-bmethod').value;
    const user = Auth.currentUser();
    const result = Booking.recordPayment({ bookingId, paymentType: 'Balance', method, amount, recordedBy: user.UserID });
    if (!result.ok) { toast(result.error, 'error'); return; }
    closeModal();
    toast('تم تحصيل الرصيد بنجاح!', 'success');
    App.rerender();
  }

  return {
    renderToday, renderWalkIn, renderCheckIn, renderSearch, renderPayments,
    submitWalkIn, doCheckIn, quickCheckIn, doSearch, viewDetails,
    payAndConfirm, doPayAndConfirm, collectBalance, doCollectBalance,
  };
})();
