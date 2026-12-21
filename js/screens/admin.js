/* ============ StudioHub Manager/Admin Screens ============ */
'use strict';

const AdminScreens = (() => {
  const currency = () => Data.getSettings().currency;

  function requireManagerAdmin() {
    const user = Auth.currentUser();
    if (!user || (user.Role !== 'manager' && user.Role !== 'admin')) {
      App.navigate('landing');
      return null;
    }
    return user;
  }

  // ---------- Dashboard ----------
  function renderDashboard() {
    if (!requireManagerAdmin()) return '';
    Booking.expireAllHolds();
    const bookings = Data.read('bookings');
    const payments = Data.read('payments');
    const studios = Data.read('studios');
    const photographers = Data.read('photographers');
    const clients = Data.read('clients');

    const active = bookings.filter(b => ['Pending', 'Confirmed', 'CheckedIn'].includes(b.Status));
    const completed = bookings.filter(b => b.Status === 'Completed');
    const revenue = payments.filter(p => p.PaymentType !== 'Refund').reduce((s, p) => s + p.Amount, 0);
    const refunds = payments.filter(p => p.PaymentType === 'Refund').reduce((s, p) => s + p.Amount, 0);
    const today = Utils.todayStr();
    const todayBookings = bookings.filter(b => b.SessionDate === today && b.Status !== 'Cancelled');

    return `
    <div class="page page-dark">
      <div class="container">
        <div class="page-header">
          <h1 class="page-title">لوحة التحكم</h1>
          <p class="page-subtitle">نظرة عامة على الاستوديو — محسوبة من البيانات الفعلية</p>
        </div>
        <div class="grid grid-4 mb-3">
          <div class="card card-dark stat-card"><div class="stat-value">${bookings.length}</div><div class="stat-label">إجمالي الحجوزات</div></div>
          <div class="card card-dark stat-card"><div class="stat-value" style="color:var(--warning)">${active.length}</div><div class="stat-label">حجوزات نشطة</div></div>
          <div class="card card-dark stat-card"><div class="stat-value" style="color:var(--success-light)">${Utils.formatMoney(revenue, currency())}</div><div class="stat-label">الإيرادات</div></div>
          <div class="card card-dark stat-card"><div class="stat-value" style="color:var(--danger-light)">${Utils.formatMoney(refunds, currency())}</div><div class="stat-label">المستردات</div></div>
        </div>
        <div class="grid grid-4 mb-3">
          <div class="card card-dark stat-card"><div class="stat-value">${studios.length}</div><div class="stat-label">استوديوهات</div></div>
          <div class="card card-dark stat-card"><div class="stat-value">${photographers.length}</div><div class="stat-label">مصوروين</div></div>
          <div class="card card-dark stat-card"><div class="stat-value">${clients.length}</div><div class="stat-label">عملاء</div></div>
          <div class="card card-dark stat-card"><div class="stat-value">${todayBookings.length}</div><div class="stat-label">حجوزات اليوم</div></div>
        </div>
        <div class="row">
          <div class="card" style="flex:2;">
            <div class="card-title-row"><h3>حجوزات اليوم</h3><button class="btn btn-sm btn-outline" onclick="App.navigate('admin_bookings')">إدارة الحجوزات</button></div>
            ${todayBookings.length ? todayBookings.slice(0, 6).map(b => {
              const client = Data.find('clients', 'ClientID', b.ClientID);
              return `<div class="detail-row">
                <span class="detail-label">${Utils.formatTime(b.StartTime)} — ${Utils.escapeHtml(client?.FullName || '')}</span>
                <span class="detail-value">${Utils.statusBadge(b.Status)}</span>
              </div>`;
            }).join('') : '<p class="muted">لا حجوزات اليوم</p>'}
          </div>
          <div class="card" style="flex:1;">
            <h3>إجراءات سريعة</h3>
            <div style="display:flex;flex-direction:column;gap:10px;margin-top:16px;">
              <button class="btn btn-primary btn-block" onclick="App.navigate('admin_catalog')">إدارة الكتالوج</button>
              <button class="btn btn-outline btn-block" onclick="App.navigate('admin_reports')">📊 التقارير</button>
              <button class="btn btn-outline btn-block" onclick="App.navigate('admin_users')">👥 المستخدمين</button>
              <button class="btn btn-outline btn-block" onclick="App.navigate('admin_audit')">📋 سجل التدقيق</button>
            </div>
          </div>
        </div>
        <p class="small muted text-center mt-3"><span class="sample-label">بيانات تجريبية — قابلة للتعديل والحذف من شاشات الإدارة</span></p>
      </div>
    </div>`;
  }

  // ---------- Catalog (CRUD for studios, packages, equipment, photographers, specialties) ----------
  const CATALOG_CONFIG = {
    studios: {
      title: 'الاستوديوهات', table: 'studios', idField: 'StudioID',
      fields: [
        { key: 'StudioName', label: 'اسم الاستوديو', type: 'text', required: true },
        { key: 'Category', label: 'الفئة', type: 'select', options: Utils.STUDIO_CATEGORY, required: true },
        { key: 'AreaSqM', label: 'المساحة (م²)', type: 'number' },
        { key: 'HourlyRate', label: 'السعر بالساعة', type: 'number', required: true },
        { key: 'Status', label: 'الحالة', type: 'select', options: { Available: 'متاح', Maintenance: 'صيانة' }, required: true },
      ],
    },
    packages: {
      title: 'الباقات', table: 'packages', idField: 'PackageID',
      fields: [
        { key: 'PackageName', label: 'اسم الباقة', type: 'text', required: true },
        { key: 'DurationHours', label: 'المدة (ساعات)', type: 'number', required: true },
        { key: 'EditedPhotosCount', label: 'عدد الصور المعدلة', type: 'number' },
        { key: 'BasePrice', label: 'السعر الأساسي', type: 'number', required: true },
        { key: 'IsActive', label: 'نشط', type: 'checkbox' },
      ],
    },
    equipment: {
      title: 'المعدات', table: 'equipment', idField: 'EquipmentID',
      fields: [
        { key: 'ItemName', label: 'اسم المعدة', type: 'text', required: true },
        { key: 'Category', label: 'الفئة', type: 'select', options: Utils.EQUIPMENT_CATEGORY, required: true },
        { key: 'TotalQty', label: 'الكمية الإجمالية', type: 'number', required: true },
        { key: 'DailyRate', label: 'السعر اليومي', type: 'number', required: true },
        { key: 'ConditionStatus', label: 'حالة المعدة', type: 'text' },
      ],
    },
    photographers: {
      title: 'المصورون', table: 'photographers', idField: 'PhotographerID',
      fields: [
        { key: 'FullName', label: 'الاسم الكامل', type: 'text', required: true },
        { key: 'SpecialtyID', label: 'التخصص', type: 'select', options: () => Object.fromEntries(Data.read('specialties').map(s => [s.SpecialtyID, s.SpecialtyTitle])) },
        { key: 'ExperienceYears', label: 'سنوات الخبرة', type: 'number' },
        { key: 'HourlyRate', label: 'السعر بالساعة', type: 'number', required: true },
        { key: 'Status', label: 'الحالة', type: 'select', options: { Active: 'نشط', Inactive: 'غير نشط' } },
      ],
    },
    specialties: {
      title: 'التخصصات', table: 'specialties', idField: 'SpecialtyID',
      fields: [
        { key: 'SpecialtyTitle', label: 'عنوان التخصص', type: 'text', required: true },
        { key: 'Description', label: 'الوصف', type: 'textarea' },
      ],
    },
  };

  let currentCatalog = 'studios';

  function renderCatalog(tab) {
    if (!requireManagerAdmin()) return '';
    currentCatalog = tab || currentCatalog;
    const config = CATALOG_CONFIG[currentCatalog];
    const rows = Data.read(config.table);

    const tabs = Object.keys(CATALOG_CONFIG).map(key =>
      `<button class="tab ${key === currentCatalog ? 'active' : ''}" onclick="App.navigate('admin_catalog', { tab: key })">${CATALOG_CONFIG[key].title}</button>`
    ).join('');

    return `
    <div class="page page-dark">
      <div class="container">
        <div class="page-header flex-between">
          <div><h1 class="page-title">إدارة الكتالوج</h1><p class="page-subtitle"><span class="sample-label">بيانات تجريبية — editable</span></p></div>
          <button class="btn btn-primary" onclick="AdminScreens.editCatalogItem(null)">＋ إضافة جديد</button>
        </div>
        <div class="tabs">${tabs}</div>
        <div class="card" style="padding:0;overflow:hidden;">
          <div class="table-wrap" style="border:none;">
            <table class="data-table">
              <thead><tr>
                ${config.fields.map(f => `<th>${f.label}</th>`).join('')}
                <th>إجراءات</th>
              </tr></thead>
              <tbody>
                ${rows.map(row => `<tr>
                  ${config.fields.map(f => `<td>${catalogCell(row, f)}</td>`).join('')}
                  <td><div class="table-actions">
                    <button class="btn btn-sm btn-outline" onclick="AdminScreens.editCatalogItem('${row[config.idField]}')">تعديل</button>
                    <button class="btn btn-sm btn-danger" onclick="AdminScreens.deleteCatalogItem('${row[config.idField]}')">حذف</button>
                  </div></td>
                </tr>`).join('') || `<tr><td colspan="${config.fields.length + 1}" class="text-center muted">لا توجد بيانات</td></tr>`}
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>`;
  }

  function catalogCell(row, field) {
    let val = row[field.key];
    if (field.type === 'select' && field.options) {
      const opts = typeof field.options === 'function' ? field.options() : field.options;
      val = opts[val] || val || '—';
    } else if (field.type === 'checkbox') {
      val = val ? '✓ نشط' : '✕ غير نشط';
    } else if (field.key.toLowerCase().includes('price') || field.key.toLowerCase().includes('rate')) {
      val = Utils.formatMoneyText(val, currency());
    }
    return Utils.escapeHtml(String(val ?? '—'));
  }

  function editCatalogItem(id) {
    const config = CATALOG_CONFIG[currentCatalog];
    const row = id ? Data.find(config.table, config.idField, id) : {};
    const isEdit = !!id;

    const fieldsHtml = config.fields.map(f => {
      let input;
      const val = row[f.key] !== undefined ? row[f.key] : (f.type === 'checkbox' ? true : '');
      if (f.type === 'select') {
        const opts = typeof f.options === 'function' ? f.options() : f.options;
        input = `<select class="form-select" data-field="${f.key}" ${f.required ? 'required' : ''}>
          <option value="">— اختر —</option>
          ${Object.entries(opts).map(([k, label]) => `<option value="${k}" ${val === k ? 'selected' : ''}>${Utils.escapeHtml(label)}</option>`).join('')}
        </select>`;
      } else if (f.type === 'checkbox') {
        input = `<div class="checkbox-row"><input type="checkbox" data-field="${f.key}" ${val ? 'checked' : ''}><label>نشط</label></div>`;
      } else if (f.type === 'textarea') {
        input = `<textarea class="form-textarea" data-field="${f.key}" ${f.required ? 'required' : ''}>${Utils.escapeHtml(val)}</textarea>`;
      } else {
        input = `<input class="form-input" type="${f.type}" data-field="${f.key}" value="${Utils.escapeHtml(val)}" ${f.required ? 'required' : ''} ${f.type === 'number' ? 'dir="ltr" style="text-align:left;"' : ''}>`;
      }
      return `<div class="form-group"><label class="form-label">${f.label} ${f.required ? '<span class="req">*</span>' : ''}</label>${input}</div>`;
    }).join('');

    openModal({
      title: `${isEdit ? 'تعديل' : 'إضافة'} — ${config.title}`,
      body: `<form id="catalog-form">${fieldsHtml}</form>`,
      footer: `<button class="btn btn-outline" onclick="closeModal()">إلغاء</button>
        <button class="btn btn-primary" onclick="AdminScreens.saveCatalogItem('${id || ''}')">حفظ</button>`,
    });
  }

  function saveCatalogItem(id) {
    const config = CATALOG_CONFIG[currentCatalog];
    const form = document.getElementById('catalog-form');
    const data = {};
    config.fields.forEach(f => {
      const el = form.querySelector(`[data-field="${f.key}"]`);
      if (!el) return;
      if (f.type === 'checkbox') data[f.key] = el.checked;
      else if (f.type === 'number') data[f.key] = Number(el.value) || 0;
      else data[f.key] = el.value.trim();
    });
    // required validation
    for (const f of config.fields) {
      if (f.required && (data[f.key] === '' || data[f.key] === undefined)) {
        toast(`حقل "${f.label}" مطلوب`, 'warning');
        return;
      }
    }
    const user = Auth.currentUser();
    if (id) {
      Data.update(config.table, config.idField, id, data);
      Data.audit(user.UserID, 'CATALOG_UPDATED', config.table, id);
    } else {
      data[config.idField] = Utils.genId(config.idField.split('_')[0].slice(0, 2).toUpperCase());
      Data.insert(config.table, data);
      Data.audit(user.UserID, 'CATALOG_CREATED', config.table, data[config.idField]);
    }
    closeModal();
    toast('تم الحفظ بنجاح', 'success');
    App.rerender();
  }

  function deleteCatalogItem(id) {
    const config = CATALOG_CONFIG[currentCatalog];
    if (!confirm('هل أنت متأكد من الحذف؟')) return;
    Data.remove(config.table, config.idField, id);
    Data.audit(Auth.currentUser().UserID, 'CATALOG_DELETED', config.table, id);
    toast('تم الحذف', 'success');
    App.rerender();
  }

  // ---------- All bookings management ----------
  function renderBookings() {
    if (!requireManagerAdmin()) return '';
    Booking.expireAllHolds();
    const bookings = Data.read('bookings').sort((a, b) => (b.CreatedAt || '').localeCompare(a.CreatedAt || ''));
    const statuses = ['all', 'Pending', 'Confirmed', 'CheckedIn', 'Completed', 'Cancelled'];
    const labels = { all: 'الكل', Pending: 'قيد الانتظار', Confirmed: 'مؤكد', CheckedIn: 'تم الحضور', Completed: 'مكتمل', Cancelled: 'ملغي' };

    return `
    <div class="page page-dark">
      <div class="container">
        <div class="page-header"><h1 class="page-title">إدارة الحجوزات</h1></div>
        <div class="tabs">
          ${statuses.map(s => `<button class="tab" onclick="AdminScreens.filterBookings('${s}', this)">${labels[s]}</button>`).join('')}
        </div>
        <div class="card" style="padding:0;overflow:hidden;" id="admin-bookings-list">
          ${adminBookingsTable(bookings)}
        </div>
      </div>
    </div>`;
  }

  function adminBookingsTable(bookings) {
    if (!bookings.length) return `<div class="empty-state"><div class="empty-icon">📭</div><h3>لا حجوزات</h3></div>`;
    return `<div class="table-wrap" style="border:none;">
      <table class="data-table">
        <thead><tr><th>رقم الحجز</th><th>العميل</th><th>الاستوديو</th><th>الموعد</th><th>الإجمالي</th><th>الحالة</th><th>إجراءات</th></tr></thead>
        <tbody>
          ${bookings.map(b => {
            const client = Data.find('clients', 'ClientID', b.ClientID);
            const studio = Data.find('studios', 'StudioID', b.StudioID);
            return `<tr>
              <td dir="ltr" class="num small">${b.BookingID}${b.IsSample ? ' <span class="sample-label">تجريبي</span>' : ''}</td>
              <td>${Utils.escapeHtml(client?.FullName || '')}</td>
              <td>${Utils.escapeHtml(studio?.StudioName || '')}</td>
              <td class="small">${Utils.formatDateShort(b.SessionDate)}<br>${Utils.formatTime(b.StartTime)}</td>
              <td class="num">${Utils.formatMoney(b.TotalAmount, currency())}</td>
              <td>${Utils.statusBadge(b.Status)}</td>
              <td><div class="table-actions">
                <button class="btn btn-sm btn-outline" onclick="AdminScreens.viewBookingAdmin('${b.BookingID}')">تفاصيل</button>
                ${b.Status !== 'Cancelled' && b.Status !== 'Completed' ? `<button class="btn btn-sm btn-danger" onclick="AdminScreens.cancelBookingAdmin('${b.BookingID}')">إلغاء</button>` : ''}
                ${b.Status === 'Completed' ? `<button class="btn btn-sm btn-outline" onclick="AdminScreens.deleteBookingAdmin('${b.BookingID}')">حذف</button>` : ''}
              </div></td>
            </tr>`;
          }).join('')}
        </tbody>
      </table>
    </div>`;
  }

  function filterBookings(status, el) {
    document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
    el.classList.add('active');
    let bookings = Data.read('bookings');
    if (status !== 'all') bookings = bookings.filter(b => b.Status === status);
    bookings.sort((a, b) => (b.CreatedAt || '').localeCompare(a.CreatedAt || ''));
    document.getElementById('admin-bookings-list').innerHTML = adminBookingsTable(bookings);
  }

  function viewBookingAdmin(bookingId) {
    const d = Booking.getBookingDetails(bookingId);
    if (!d) return;
    const { booking: b, client, studio, pkg, photographer, payments } = d;
    openModal({
      title: `حجز ${b.BookingID}`,
      size: 'lg',
      body: `
        <div class="detail-list">
          <div class="detail-row"><span class="detail-label">العميل</span><span class="detail-value">${Utils.escapeHtml(client.FullName)} (${client.Phone})</span></div>
          <div class="detail-row"><span class="detail-label">الاستوديو</span><span class="detail-value">${Utils.escapeHtml(studio.StudioName)}</span></div>
          <div class="detail-row"><span class="detail-label">الباقة</span><span class="detail-value">${Utils.escapeHtml(pkg.PackageName)}</span></div>
          <div class="detail-row"><span class="detail-label">المصور</span><span class="detail-value">${Utils.escapeHtml(photographer.FullName)}</span></div>
          <div class="detail-row"><span class="detail-label">الموعد</span><span class="detail-value">${Utils.formatDate(b.SessionDate)} ${Utils.formatTime(b.StartTime)}–${Utils.formatTime(b.EndTime)}</span></div>
          <div class="detail-row"><span class="detail-label">الإجمالي</span><span class="detail-value">${Utils.formatMoney(b.TotalAmount, currency())}</span></div>
          <div class="detail-row"><span class="detail-label">الحالة</span><span class="detail-value">${Utils.statusBadge(b.Status)}</span></div>
          ${b.QRCodeRef ? `<div class="detail-row"><span class="detail-label">QR</span><span class="detail-value" dir="ltr">${b.QRCodeRef}</span></div>` : ''}
        </div>
        <h4 class="text-gold mt-2">المدفوعات</h4>
        <div class="detail-list">
          ${payments.length ? payments.map(p => `<div class="detail-row">
            <span class="detail-label">${Utils.PAYMENT_TYPE[p.PaymentType]} — ${p.ReceiptNo}</span>
            <span class="detail-value">${Utils.formatMoney(p.Amount, currency())}</span>
          </div>`).join('') : '<p class="muted small">لا مدفوعات</p>'}
        </div>`,
      footer: `<button class="btn btn-outline" onclick="closeModal()">إغلاق</button>`,
    });
  }

  function cancelBookingAdmin(bookingId) {
    const reason = prompt('سبب الإلغاء:');
    if (reason === null) return;
    const result = Booking.cancelBooking(bookingId, reason || 'إلغاء من الإدارة', Auth.currentUser().UserID);
    if (!result.ok) { toast(result.error, 'error'); return; }
    toast(result.refund > 0 ? `تم الإلغاء والاسترداد: ${Utils.formatMoneyText(result.refund)}` : 'تم الإلغاء', 'success');
    App.rerender();
  }

  function deleteBookingAdmin(bookingId) {
    if (!confirm('حذف الحجز نهائياً؟ لا يمكن التراجع.')) return;
    // also remove related records
    Data.findWhere('bookingEquipment', be => be.BookingID === bookingId).forEach(be => Data.remove('bookingEquipment', 'BookingEquipID', be.BookingEquipID));
    Data.findWhere('payments', p => p.BookingID === bookingId).forEach(p => Data.remove('payments', 'PaymentID', p.PaymentID));
    Data.remove('deliveries', 'BookingID', bookingId);
    Data.findWhere('reviews', r => r.BookingID === bookingId).forEach(r => Data.remove('reviews', 'ReviewID', r.ReviewID));
    Data.remove('bookings', 'BookingID', bookingId);
    Data.audit(Auth.currentUser().UserID, 'BOOKING_DELETED', 'BOOKING', bookingId);
    toast('تم حذف الحجز', 'success');
    App.rerender();
  }

  // ---------- Payments list ----------
  function renderPayments() {
    if (!requireManagerAdmin()) return '';
    const payments = Data.read('payments').sort((a, b) => (b.PaidAt || '').localeCompare(a.PaidAt || ''));
    const totalIn = payments.filter(p => p.PaymentType !== 'Refund').reduce((s, p) => s + p.Amount, 0);
    const totalOut = payments.filter(p => p.PaymentType === 'Refund').reduce((s, p) => s + p.Amount, 0);

    return `
    <div class="page page-dark">
      <div class="container">
        <div class="page-header"><h1 class="page-title">المدفوعات</h1></div>
        <div class="grid grid-3 mb-3">
          <div class="card card-dark stat-card"><div class="stat-value" style="color:var(--success-light)">${Utils.formatMoney(totalIn, currency())}</div><div class="stat-label">إجمالي المقبوضات</div></div>
          <div class="card card-dark stat-card"><div class="stat-value" style="color:var(--danger-light)">${Utils.formatMoney(totalOut, currency())}</div><div class="stat-label">إجمالي المستردات</div></div>
          <div class="card card-dark stat-card"><div class="stat-value">${Utils.formatMoney(totalIn - totalOut, currency())}</div><div class="stat-label">الصافي</div></div>
        </div>
        <div class="card" style="padding:0;overflow:hidden;">
          <div class="table-wrap" style="border:none;">
            <table class="data-table">
              <thead><tr><th>إيصال</th><th>الحجز</th><th>النوع</th><th>الطريقة</th><th>المبلغ</th><th>التاريخ</th></tr></thead>
              <tbody>
                ${payments.map(p => `<tr>
                  <td dir="ltr" class="num">${p.ReceiptNo}</td>
                  <td dir="ltr" class="small">${p.BookingID}</td>
                  <td><span class="badge ${p.PaymentType === 'Refund' ? 'badge-danger' : 'badge-info'}">${Utils.PAYMENT_TYPE[p.PaymentType]}</span></td>
                  <td>${Utils.PAYMENT_METHOD[p.Method]}</td>
                  <td class="num ${p.PaymentType === 'Refund' ? 'text-danger' : ''}">${Utils.formatMoney(p.Amount, currency())}</td>
                  <td class="small">${Utils.formatDateTime(p.PaidAt)}</td>
                </tr>`).join('') || `<tr><td colspan="6" class="text-center muted">لا مدفوعات</td></tr>`}
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>`;
  }

  // ---------- Reports ----------
  function renderReports() {
    if (!requireManagerAdmin()) return '';
    const today = Utils.todayStr();
    const monthAgo = Utils.addDays(today, -30);
    return `
    <div class="page page-dark">
      <div class="container">
        <div class="page-header"><h1 class="page-title">📊 التقارير</h1><p class="page-subtitle">محسوبة من البيانات الفعلية — مع فلتر تاريخ</p></div>
        <div class="card mb-3">
          <div class="form-row">
            <div class="form-group"><label class="form-label">من تاريخ</label><input class="form-input" type="date" id="rep-from" value="${monthAgo}"></div>
            <div class="form-group"><label class="form-label">إلى تاريخ</label><input class="form-input" type="date" id="rep-to" value="${today}"></div>
            <div class="form-group" style="display:flex;align-items:flex-end;"><button class="btn btn-primary btn-block" onclick="AdminScreens.generateReports()">عرض التقرير</button></div>
          </div>
        </div>
        <div id="reports-content">${reportsContent(monthAgo, today)}</div>
      </div>
    </div>`;
  }

  function generateReports() {
    const from = document.getElementById('rep-from').value;
    const to = document.getElementById('rep-to').value;
    document.getElementById('reports-content').innerHTML = reportsContent(from, to);
  }

  function reportsContent(from, to) {
    const bookings = Data.findWhere('bookings', b => b.SessionDate >= from && b.SessionDate <= to);
    const bookingIds = bookings.map(b => b.BookingID);
    const payments = Data.findWhere('payments', p => bookingIds.includes(p.BookingID));

    // bookings by status
    const byStatus = {};
    bookings.forEach(b => { byStatus[b.Status] = (byStatus[b.Status] || 0) + 1; });

    // revenue
    const deposits = payments.filter(p => p.PaymentType === 'Deposit').reduce((s, p) => s + p.Amount, 0);
    const balances = payments.filter(p => p.PaymentType === 'Balance').reduce((s, p) => s + p.Amount, 0);
    const refunds = payments.filter(p => p.PaymentType === 'Refund').reduce((s, p) => s + p.Amount, 0);

    // studio utilization: booked hours / available hours (10h/day assumed)
    const studios = Data.read('studios');
    const days = Math.max(1, Math.round((new Date(to) - new Date(from)) / 86400000) + 1);
    const utilization = studios.map(st => {
      const stBookings = bookings.filter(b => b.StudioID === st.StudioID && b.Status !== 'Cancelled');
      const hours = stBookings.reduce((s, b) => s + (Utils.timeToMinutes(b.EndTime) - Utils.timeToMinutes(b.StartTime)) / 60, 0);
      const pct = Math.min(100, Math.round(hours / (days * 10) * 100));
      return { studio: st, hours, pct };
    });

    // equipment usage
    const eqUsage = Data.read('equipment').map(eq => {
      const lines = Data.findWhere('bookingEquipment', be => be.EquipmentID === eq.EquipmentID && bookingIds.includes(be.BookingID));
      const qty = lines.reduce((s, l) => s + l.Quantity, 0);
      const revenue = lines.reduce((s, l) => s + l.RentalFee, 0);
      return { eq, qty, revenue };
    }).filter(x => x.qty > 0);

    // photographer workload
    const photoWorkload = Data.read('photographers').map(ph => {
      const phBookings = bookings.filter(b => b.PhotographerID === ph.PhotographerID && b.Status !== 'Cancelled');
      const hours = phBookings.reduce((s, b) => s + (Utils.timeToMinutes(b.EndTime) - Utils.timeToMinutes(b.StartTime)) / 60, 0);
      return { ph, count: phBookings.length, hours };
    }).filter(x => x.count > 0);

    return `
    <div class="grid grid-3 mb-3">
      <div class="card card-dark stat-card"><div class="stat-value">${bookings.length}</div><div class="stat-label">حجوزات في الفترة</div></div>
      <div class="card card-dark stat-card"><div class="stat-value" style="color:var(--success-light)">${Utils.formatMoney(deposits + balances, currency())}</div><div class="stat-label">الإيرادات</div></div>
      <div class="card card-dark stat-card"><div class="stat-value" style="color:var(--danger-light)">${Utils.formatMoney(refunds, currency())}</div><div class="stat-label">المستردات</div></div>
    </div>
    <div class="row mb-3">
      <div class="card">
        <h3>الحجوزات حسب الحالة</h3>
        <div class="detail-list mt-2">
          ${Object.entries(Utils.BOOKING_STATUS).map(([key, info]) => `
            <div class="detail-row"><span class="detail-label">${info.ar}</span><span class="detail-value">${byStatus[key] || 0}</span></div>`).join('')}
        </div>
      </div>
      <div class="card">
        <h3>التحصيل</h3>
        <div class="detail-list mt-2">
          <div class="detail-row"><span class="detail-label">دفعات مقدمة</span><span class="detail-value text-success">${Utils.formatMoney(deposits, currency())}</span></div>
          <div class="detail-row"><span class="detail-label">أرصدة</span><span class="detail-value text-success">${Utils.formatMoney(balances, currency())}</span></div>
          <div class="detail-row"><span class="detail-label">مستردات</span><span class="detail-value text-danger">${Utils.formatMoney(refunds, currency())}</span></div>
          <div class="detail-row" style="border-top:2px solid var(--gold);"><span class="detail-label font-bold">الصافي</span><span class="detail-value font-bold">${Utils.formatMoney(deposits + balances - refunds, currency())}</span></div>
        </div>
      </div>
    </div>
    <div class="row">
      <div class="card">
        <h3>استخدام الاستوديوهات</h3>
        <div class="detail-list mt-2">
          ${utilization.map(u => `<div class="detail-row">
            <span class="detail-label">${Utils.escapeHtml(u.studio.StudioName)}</span>
            <span class="detail-value">${u.hours.toFixed(1)} ساعة (${u.pct}%)</span>
          </div>`).join('')}
        </div>
      </div>
      <div class="card">
        <h3>حمل المصورين</h3>
        <div class="detail-list mt-2">
          ${photoWorkload.length ? photoWorkload.map(w => `<div class="detail-row">
            <span class="detail-label">${Utils.escapeHtml(w.ph.FullName)}</span>
            <span class="detail-value">${w.count} جلسة / ${w.hours.toFixed(1)} ساعة</span>
          </div>`).join('') : '<p class="muted">لا بيانات</p>'}
        </div>
      </div>
    </div>
    <div class="card mt-3">
      <h3>استخدام المعدات</h3>
      <div class="table-wrap mt-2">
        <table class="data-table">
          <thead><tr><th>المعدة</th><th>الكمية المستخدمة</th><th>إيراد الإيجار</th></tr></thead>
          <tbody>
            ${eqUsage.length ? eqUsage.map(x => `<tr>
              <td>${Utils.escapeHtml(x.eq.ItemName)}</td>
              <td class="num">${x.qty}</td>
              <td class="num">${Utils.formatMoney(x.revenue, currency())}</td>
            </tr>`).join('') : '<tr><td colspan="3" class="text-center muted">لا استخدام مسجل</td></tr>'}
          </tbody>
        </table>
      </div>
    </div>`;
  }

  // ---------- Audit log ----------
  function renderAudit() {
    if (!requireManagerAdmin()) return '';
    const logs = Data.read('auditLogs').sort((a, b) => (b.CreatedAt || '').localeCompare(a.CreatedAt || '')).slice(0, 200);
    const users = Data.read('users');
    const userName = id => users.find(u => u.UserID === id)?.FullName || id;

    return `
    <div class="page page-dark">
      <div class="container">
        <div class="page-header"><h1 class="page-title">📋 سجل التدقيق</h1><p class="page-subtitle">آخر 200 حدث مسجل</p></div>
        <div class="card" style="padding:0;overflow:hidden;">
          <div class="table-wrap" style="border:none;">
            <table class="data-table">
              <thead><tr><th>الوقت</th><th>المستخدم</th><th>الإجراء</th><th>الجدول</th><th>المعرف</th></tr></thead>
              <tbody>
                ${logs.map(l => `<tr>
                  <td class="small">${Utils.formatDateTime(l.CreatedAt)}</td>
                  <td>${Utils.escapeHtml(userName(l.UserID))}</td>
                  <td><span class="badge badge-neutral">${Utils.escapeHtml(l.Action)}</span></td>
                  <td class="small">${Utils.escapeHtml(l.TargetTable)}</td>
                  <td dir="ltr" class="small num">${Utils.escapeHtml(l.RecordID || '—')}</td>
                </tr>`).join('') || `<tr><td colspan="5" class="text-center muted">لا سجلات</td></tr>`}
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>`;
  }

  // ---------- User management ----------
  function renderUsers() {
    if (!requireManagerAdmin()) return '';
    const users = Data.read('users');
    return `
    <div class="page page-dark">
      <div class="container">
        <div class="page-header flex-between">
          <div><h1 class="page-title">إدارة المستخدمين</h1><p class="page-subtitle">تفعيل/تعطيل حسابات المستخدمين</p></div>
          <button class="btn btn-primary" onclick="AdminScreens.editUser(null)">＋ مستخدم جديد</button>
        </div>
        <div class="card" style="padding:0;overflow:hidden;">
          <div class="table-wrap" style="border:none;">
            <table class="data-table">
              <thead><tr><th>الاسم</th><th>اسم المستخدم</th><th>الدور</th><th>الحالة</th><th>إجراءات</th></tr></thead>
              <tbody>
                ${users.map(u => `<tr>
                  <td>${Utils.escapeHtml(u.FullName || '')}</td>
                  <td dir="ltr">${Utils.escapeHtml(u.Username)}</td>
                  <td><span class="badge badge-gold">${Utils.ROLE_LABELS[u.Role] || u.Role}</span></td>
                  <td>${u.IsActive ? '<span class="badge badge-success">نشط</span>' : '<span class="badge badge-danger">معطل</span>'}</td>
                  <td><div class="table-actions">
                    <button class="btn btn-sm btn-outline" onclick="AdminScreens.editUser('${u.UserID}')">تعديل</button>
                    <button class="btn btn-sm ${u.IsActive ? 'btn-danger' : 'btn-success'}" onclick="AdminScreens.toggleUser('${u.UserID}')">${u.IsActive ? 'تعطيل' : 'تفعيل'}</button>
                  </div></td>
                </tr>`).join('')}
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>`;
  }

  function toggleUser(userId) {
    const u = Data.find('users', 'UserID', userId);
    if (u.UserID === Auth.currentUser().UserID) { toast('لا يمكنك تعطيل حسابك الحالي', 'warning'); return; }
    Data.update('users', 'UserID', userId, { IsActive: !u.IsActive });
    Data.audit(Auth.currentUser().UserID, u.IsActive ? 'USER_DEACTIVATED' : 'USER_ACTIVATED', 'USER_ACCOUNT', userId);
    toast(u.IsActive ? 'تم تعطيل المستخدم' : 'تم تفعيل المستخدم', 'success');
    App.rerender();
  }

  async function editUser(userId) {
    const u = userId ? Data.find('users', 'UserID', userId) : {};
    const isEdit = !!userId;
    openModal({
      title: `${isEdit ? 'تعديل' : 'إضافة'} مستخدم`,
      body: `
        <div class="form-group"><label class="form-label">الاسم الكامل</label><input class="form-input" id="usr-name" value="${Utils.escapeHtml(u.FullName || '')}"></div>
        <div class="form-group"><label class="form-label">اسم المستخدم</label><input class="form-input" id="usr-username" dir="ltr" style="text-align:left;" value="${Utils.escapeHtml(u.Username || '')}" ${isEdit ? 'disabled' : ''}></div>
        ${!isEdit ? `<div class="form-group"><label class="form-label">كلمة المرور</label><input class="form-input" type="password" id="usr-password" dir="ltr" style="text-align:left;"></div>` : ''}
        <div class="form-group"><label class="form-label">الدور</label>
          <select class="form-select" id="usr-role">
            ${Object.entries(Utils.ROLE_LABELS).map(([k, v]) => `<option value="${k}" ${u.Role === k ? 'selected' : ''}>${v}</option>`).join('')}
          </select>
        </div>
        <div class="checkbox-row"><input type="checkbox" id="usr-active" ${u.IsActive !== false ? 'checked' : ''}><label>حساب نشط</label></div>`,
      footer: `<button class="btn btn-outline" onclick="closeModal()">إلغاء</button>
        <button class="btn btn-primary" onclick="AdminScreens.saveUser('${userId || ''}')">حفظ</button>`,
    });
  }

  async function saveUser(userId) {
    const name = document.getElementById('usr-name').value.trim();
    const username = document.getElementById('usr-username').value.trim();
    const role = document.getElementById('usr-role').value;
    const isActive = document.getElementById('usr-active').checked;
    if (!name || !username) { toast('الاسم واسم المستخدم مطلوبان', 'warning'); return; }
    const user = Auth.currentUser();

    if (userId) {
      Data.update('users', 'UserID', userId, { FullName: name, Role: role, IsActive: isActive });
    } else {
      const password = document.getElementById('usr-password').value;
      if (!password || password.length < 6) { toast('كلمة المرور يجب أن تكون 6 أحرف على الأقل', 'warning'); return; }
      if (Data.findWhere('users', x => x.Username.toLowerCase() === username.toLowerCase()).length) {
        toast('اسم المستخدم مستخدم بالفعل', 'error'); return;
      }
      const hash = await Utils.hashPassword(password);
      Data.insert('users', {
        UserID: Utils.genId('U'), Username: username, PasswordHash: hash,
        Role: role, IsActive: isActive, FullName: name,
      });
    }
    Data.audit(user.UserID, userId ? 'USER_UPDATED' : 'USER_CREATED', 'USER_ACCOUNT', userId || username);
    closeModal();
    toast('تم حفظ المستخدم', 'success');
    App.rerender();
  }

  // ---------- Settings ----------
  function renderSettings() {
    if (!requireManagerAdmin()) return '';
    const settings = Data.getSettings();
    return `
    <div class="page page-dark">
      <div class="container-narrow">
        <div class="page-header"><h1 class="page-title">إعدادات النظام</h1></div>
        <div class="card mb-3">
          <h3>عام</h3>
          <div class="form-group mt-2">
            <label class="form-label">العملة الافتراضية</label>
            <input class="form-input" id="adm-currency" value="${Utils.escapeHtml(settings.currency)}">
          </div>
          <button class="btn btn-primary" onclick="AdminScreens.saveSettings()">حفظ</button>
        </div>
        <div class="card mb-3">
          <h3>حالات التكامل</h3>
          <div class="detail-list mt-2">
            <div class="detail-row"><span class="detail-label">تخزين البيانات</span><span class="detail-value"><span class="badge badge-warning">تجريبي — localStorage (demo storage)</span></span></div>
            <div class="detail-row"><span class="detail-label">Firebase / Firestore</span><span class="detail-value"><span class="badge badge-neutral">غير متصل</span></span></div>
            <div class="detail-row"><span class="detail-label">بوابة الدفع</span><span class="detail-value"><span class="badge badge-warning">دفع تجريبي داخل النظام</span></span></div>
            <div class="detail-row"><span class="detail-label">SMS / البريد الإلكتروني</span><span class="detail-value"><span class="badge badge-neutral">غير متصل — إشعارات داخلية فقط</span></span></div>
          </div>
          <p class="small muted mt-2">لتوصيل backend حقيقي، استبدل طبقة Data في js/data.js بتنفيذ Firebase Firestore.</p>
        </div>
        <div class="card">
          <h3 class="text-danger">منطقة الخطر</h3>
          <p class="muted small mt-1">حذف جميع البيانات وإعادة seed الافتراضي.</p>
          <button class="btn btn-danger mt-2" onclick="AdminScreens.resetData()">إعادة تعيين البيانات</button>
        </div>
      </div>
    </div>`;
  }

  function saveSettings() {
    Data.saveSettings({ currency: document.getElementById('adm-currency').value.trim() || 'ر.ي' });
    toast('تم حفظ الإعدادات', 'success');
    App.rerender();
  }

  function resetData() {
    if (!confirm('حذف جميع البيانات وإعادة تعيينها؟')) return;
    Data.resetAll();
    toast('تمت إعادة التعيين', 'success');
    Auth.logout();
    App.navigate('login');
  }

  return {
    renderDashboard, renderCatalog, renderBookings, renderPayments, renderReports,
    renderAudit, renderUsers, renderSettings,
    editCatalogItem, saveCatalogItem, deleteCatalogItem,
    filterBookings, viewBookingAdmin, cancelBookingAdmin, deleteBookingAdmin,
    toggleUser, editUser, saveUser, generateReports, saveSettings, resetData,
  };
})();
