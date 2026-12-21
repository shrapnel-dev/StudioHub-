/* ============ StudioHub Data Service ============
   Local persistence layer (localStorage) behind a data-service abstraction.
   Can be swapped for Firebase/Firestore by reimplementing these methods.
   Mode is labelled "demo storage" in app settings. */
'use strict';

const Data = (() => {
  const PREFIX = 'sh_';
  const SESSION_KEY = PREFIX + 'session';
  const SETTINGS_KEY = PREFIX + 'settings';
  const SEEDED_KEY = PREFIX + 'seeded_v1';

  // Table names match the 15 entities from the system analysis
  const TABLES = {
    users: 'USER_ACCOUNT',
    clients: 'CLIENT',
    studios: 'STUDIO',
    packages: 'PACKAGE',
    specialties: 'SPECIALTY',
    photographers: 'PHOTOGRAPHER',
    schedules: 'PHOTOGRAPHER_SCHEDULE',
    equipment: 'EQUIPMENT',
    bookings: 'BOOKING',
    bookingEquipment: 'BOOKING_EQUIPMENT',
    payments: 'PAYMENT',
    deliveries: 'SESSION_DELIVERY',
    reviews: 'REVIEW',
    notifications: 'NOTIFICATION',
    auditLogs: 'AUDIT_LOG',
  };

  // ---------- low-level ----------
  function read(table) {
    try {
      const raw = localStorage.getItem(PREFIX + table);
      return raw ? JSON.parse(raw) : [];
    } catch { return []; }
  }
  function write(table, rows) {
    localStorage.setItem(PREFIX + table, JSON.stringify(rows));
  }
  function insert(table, row) {
    const rows = read(table);
    rows.push(row);
    write(table, rows);
    return row;
  }
  function update(table, idField, id, patch) {
    const rows = read(table);
    const idx = rows.findIndex(r => r[idField] === id);
    if (idx === -1) return null;
    rows[idx] = { ...rows[idx], ...patch };
    write(table, rows);
    return rows[idx];
  }
  function remove(table, idField, id) {
    const rows = read(table);
    write(table, rows.filter(r => r[idField] !== id));
  }
  function find(table, idField, id) {
    return read(table).find(r => r[idField] === id) || null;
  }
  function findWhere(table, predicate) {
    return read(table).filter(predicate);
  }

  // ---------- settings ----------
  function getSettings() {
    try {
      const raw = localStorage.getItem(SETTINGS_KEY);
      if (raw) return JSON.parse(raw);
    } catch { /* ignore */ }
    return { currency: 'ر.ي', storageMode: 'demo-local', appName: 'StudioHub' };
  }
  function saveSettings(patch) {
    const s = { ...getSettings(), ...patch };
    localStorage.setItem(SETTINGS_KEY, JSON.stringify(s));
    return s;
  }

  // ---------- session ----------
  function getSession() {
    try {
      const raw = sessionStorage.getItem(SESSION_KEY) || localStorage.getItem(SESSION_KEY);
      return raw ? JSON.parse(raw) : null;
    } catch { return null; }
  }
  function setSession(userId) {
    localStorage.setItem(SESSION_KEY, JSON.stringify({ userId, at: new Date().toISOString() }));
  }
  function clearSession() {
    localStorage.removeItem(SESSION_KEY);
    sessionStorage.removeItem(SESSION_KEY);
  }

  // ---------- audit log ----------
  function audit(userId, action, targetTable, recordId) {
    insert('auditLogs', {
      LogID: Utils.genId('LOG'),
      UserID: userId || 'system',
      Action: action,
      TargetTable: targetTable,
      RecordID: recordId || '',
      CreatedAt: new Date().toISOString(),
    });
  }

  // ---------- notifications ----------
  function notify(clientId, bookingId, message, channel) {
    return insert('notifications', {
      NotificationID: Utils.genId('NTF'),
      ClientID: clientId,
      BookingID: bookingId || '',
      Channel: channel || 'InApp',
      MessageBody: message,
      DeliveryStatus: 'Sent',
      SentAt: new Date().toISOString(),
      IsRead: false,
    });
  }

  // ---------- seed data ----------
  function seedIfEmpty() {
    if (localStorage.getItem(SEEDED_KEY)) return;

    const now = new Date().toISOString();
    const today = Utils.todayStr();

    // --- Specialties ---
    const specialties = [
      { SpecialtyID: 'SP_1', SpecialtyTitle: 'تصوير بورتريه', Description: 'تصوير شخصي ومهني للوجوه والأفراد' },
      { SpecialtyID: 'SP_2', SpecialtyTitle: 'تصوير فيديو وكروما', Description: 'إنتاج فيديو بخلفية كروما خضراء' },
      { SpecialtyID: 'SP_3', SpecialtyTitle: 'تصوير منتجات', Description: 'تصوير احترافي للمنتجات التجارية' },
      { SpecialtyID: 'SP_4', SpecialtyTitle: 'تصوير أفراح ومناسبات', Description: 'تغطية الأفراح والحفلات' },
    ];
    write('specialties', specialties);

    // --- Users (5 demo accounts, one per role) ---
    // Passwords are SHA-256 hashes of 'demo1234' — generated at seed time is not possible
    // synchronously, so we store pre-computed hashes. See README for the demo password.
    const users = [
      { UserID: 'U_CLIENT', Username: 'client@studiohub.demo', PasswordHash: '0ead2060b65992dca4769af601a1b3a35ef38cfad2c2c465bb160ea764157c5d', Role: 'client', IsActive: true, FullName: 'أحمد محمد العمري' },
      { UserID: 'U_FRONTDESK', Username: 'frontdesk@studiohub.demo', PasswordHash: '0ead2060b65992dca4769af601a1b3a35ef38cfad2c2c465bb160ea764157c5d', Role: 'frontdesk', IsActive: true, FullName: 'سارة عبدالله' },
      { UserID: 'U_PHOTO1', Username: 'photographer@studiohub.demo', PasswordHash: '0ead2060b65992dca4769af601a1b3a35ef38cfad2c2c465bb160ea764157c5d', Role: 'photographer', IsActive: true, FullName: 'خالد سعيد بامطرف' },
      { UserID: 'U_MANAGER', Username: 'manager@studiohub.demo', PasswordHash: '0ead2060b65992dca4769af601a1b3a35ef38cfad2c2c465bb160ea764157c5d', Role: 'manager', IsActive: true, FullName: 'فاطمة علي الزبيري' },
      { UserID: 'U_ADMIN', Username: 'admin@studiohub.demo', PasswordHash: '0ead2060b65992dca4769af601a1b3a35ef38cfad2c2c465bb160ea764157c5d', Role: 'admin', IsActive: true, FullName: 'مدير النظام' },
      // extra photographers (no login needed, catalog only)
      { UserID: 'U_PHOTO2', Username: 'photo2@studiohub.demo', PasswordHash: 'x', Role: 'photographer', IsActive: true, FullName: 'مروان عبدالله الحسني' },
      { UserID: 'U_PHOTO3', Username: 'photo3@studiohub.demo', PasswordHash: 'x', Role: 'photographer', IsActive: true, FullName: 'نور الدين القاضي' },
      // extra client for walk-in tests
      { UserID: 'U_CLIENT2', Username: 'client2@studiohub.demo', PasswordHash: 'x', Role: 'client', IsActive: true, FullName: 'مريم سالم باوزير' },
    ];
    write('users', users);

    // --- Clients ---
    const clients = [
      { ClientID: 'CL_1', UserID: 'U_CLIENT', FullName: 'أحمد محمد العمري', Phone: '770123456', Email: 'ahmed@example.com', City: 'صنعاء', District: 'حدة', CreatedAt: now },
      { ClientID: 'CL_2', UserID: 'U_CLIENT2', FullName: 'مريم سالم باوزير', Phone: '771234567', Email: 'mariam@example.com', City: 'عدن', District: 'خور مكسر', CreatedAt: now },
    ];
    write('clients', clients);

    // --- Studios ---
    const studios = [
      { StudioID: 'ST_1', StudioName: 'استوديو البورتريه الذهبي', Category: 'Portrait', AreaSqM: 45, HourlyRate: 8000, Status: 'Available' },
      { StudioID: 'ST_2', StudioName: 'استوديو الكروما للفيديو', Category: 'Video', AreaSqM: 80, HourlyRate: 15000, Status: 'Available' },
      { StudioID: 'ST_3', StudioName: 'استوديو المنتجات التجاري', Category: 'Product', AreaSqM: 30, HourlyRate: 6000, Status: 'Available' },
      { StudioID: 'ST_4', StudioName: 'استوديو الضوء الدافئ', Category: 'Portrait', AreaSqM: 55, HourlyRate: 10000, Status: 'Maintenance' },
    ];
    write('studios', studios);

    // --- Packages ---
    const packages = [
      { PackageID: 'PK_1', PackageName: 'باقة الأساسية', DurationHours: 1, EditedPhotosCount: 15, BasePrice: 25000, IsActive: true },
      { PackageID: 'PK_2', PackageName: 'باقة الاحترافية', DurationHours: 2, EditedPhotosCount: 40, BasePrice: 55000, IsActive: true },
      { PackageID: 'PK_3', PackageName: 'باقة الملكة', DurationHours: 4, EditedPhotosCount: 100, BasePrice: 120000, IsActive: true },
      { PackageID: 'PK_4', PackageName: 'باقة الفيديو الكاملة', DurationHours: 3, EditedPhotosCount: 0, BasePrice: 90000, IsActive: true },
    ];
    write('packages', packages);

    // --- Photographers ---
    const photographers = [
      { PhotographerID: 'PH_1', UserID: 'U_PHOTO1', SpecialtyID: 'SP_1', FullName: 'خالد سعيد بامطرف', ExperienceYears: 8, HourlyRate: 12000, Status: 'Active' },
      { PhotographerID: 'PH_2', UserID: 'U_PHOTO2', SpecialtyID: 'SP_3', FullName: 'مروان عبدالله الحسني', ExperienceYears: 5, HourlyRate: 9000, Status: 'Active' },
      { PhotographerID: 'PH_3', UserID: 'U_PHOTO3', SpecialtyID: 'SP_2', FullName: 'نور الدين القاضي', ExperienceYears: 10, HourlyRate: 15000, Status: 'Active' },
    ];
    write('photographers', photographers);

    // --- Photographer schedules (coming days) ---
    const schedules = [];
    const photoIds = ['PH_1', 'PH_2', 'PH_3'];
    for (let d = 0; d < 7; d++) {
      const date = Utils.addDays(today, d);
      photoIds.forEach((pid, i) => {
        // each photographer works different hours each day
        const start = 9 + i;
        const end = 17 + i;
        schedules.push({
          ScheduleID: Utils.genId('SCH'),
          PhotographerID: pid,
          WorkDate: date,
          StartTime: Utils.minutesToTime(start * 60),
          EndTime: Utils.minutesToTime(end * 60),
          IsAvailable: true,
        });
      });
    }
    write('schedules', schedules);

    // --- Equipment ---
    const equipment = [
      { EquipmentID: 'EQ_1', ItemName: 'إضاءة LED استوديو (قطعة)', Category: 'Lighting', TotalQty: 10, DailyRate: 1500, ConditionStatus: 'Good' },
      { EquipmentID: 'EQ_2', ItemName: 'مظلة إضاءة', Category: 'Lighting', TotalQty: 6, DailyRate: 1000, ConditionStatus: 'Good' },
      { EquipmentID: 'EQ_3', ItemName: 'عدسة كانون 50mm', Category: 'Lens', TotalQty: 4, DailyRate: 3000, ConditionStatus: 'Good' },
      { EquipmentID: 'EQ_4', ItemName: 'عدسة نيكون 85mm', Category: 'Lens', TotalQty: 2, DailyRate: 4000, ConditionStatus: 'Good' },
      { EquipmentID: 'EQ_5', ItemName: 'خلفية قماشية بيج', Category: 'Backdrop', TotalQty: 8, DailyRate: 800, ConditionStatus: 'Good' },
      { EquipmentID: 'EQ_6', ItemName: 'خلفية كروما خضراء', Category: 'Backdrop', TotalQty: 3, DailyRate: 2000, ConditionStatus: 'Good' },
    ];
    write('equipment', equipment);

    // --- One sample completed booking with payment, delivery & review (labelled sample) ---
    const sampleDate = Utils.addDays(today, -3);
    const booking = {
      BookingID: 'BK_SAMPLE1',
      ClientID: 'CL_1',
      StudioID: 'ST_1',
      PackageID: 'PK_1',
      PhotographerID: 'PH_1',
      SessionDate: sampleDate,
      StartTime: '10:00',
      EndTime: '11:00',
      TotalAmount: 0, // computed below
      Status: 'Completed',
      QRCodeRef: 'STUDIOHUB-SAMPLE01',
      HoldExpiresAt: null,
      CancelReason: '',
      CreatedAt: now,
      CreatedBy: 'U_CLIENT',
      IsSample: true,
    };
    const pkg = packages.find(p => p.PackageID === 'PK_1');
    const photo = photographers.find(p => p.PhotographerID === 'PH_1');
    booking.TotalAmount = pkg.BasePrice + photo.HourlyRate * pkg.DurationHours;
    write('bookings', [booking]);

    write('bookingEquipment', [
      { BookingEquipID: 'BE_S1', BookingID: 'BK_SAMPLE1', EquipmentID: 'EQ_1', Quantity: 2, RentalFee: 3000 },
    ]);
    booking.TotalAmount += 3000;
    write('bookings', [booking]);

    write('payments', [
      { PaymentID: 'PAY_S1', BookingID: 'BK_SAMPLE1', PaymentType: 'Deposit', Method: 'Cash', Amount: Math.ceil(booking.TotalAmount * 0.3), ReceiptNo: 'RCP-S-0001', PaidAt: now, RecordedBy: 'U_FRONTDESK' },
      { PaymentID: 'PAY_S2', BookingID: 'BK_SAMPLE1', PaymentType: 'Balance', Method: 'Cash', Amount: booking.TotalAmount - Math.ceil(booking.TotalAmount * 0.3), ReceiptNo: 'RCP-S-0002', PaidAt: now, RecordedBy: 'U_FRONTDESK' },
    ]);

    write('deliveries', [
      { DeliveryID: 'DL_S1', BookingID: 'BK_SAMPLE1', CheckInTime: sampleDate + 'T10:05:00', SessionNotes: 'جلسة بورتريه ناجحة، إضاءة ممتازة.', GalleryURL: 'https://example.com/gallery/sample', DeliveryStatus: 'Delivered' },
    ]);

    write('reviews', [
      { ReviewID: 'RV_S1', BookingID: 'BK_SAMPLE1', ClientID: 'CL_1', Rating: 5, Comment: 'تجربة رائعة والخدمة ممتازة!', CreatedAt: now, IsSample: true },
    ]);

    write('notifications', [
      { NotificationID: 'NTF_S1', ClientID: 'CL_1', BookingID: 'BK_SAMPLE1', Channel: 'InApp', MessageBody: 'تم تسليم معرض صور جلستك. نتمنى أن تعجبك!', DeliveryStatus: 'Sent', SentAt: now, IsRead: false, IsSample: true },
    ]);

    write('auditLogs', [
      { LogID: 'LOG_S1', UserID: 'U_ADMIN', Action: 'SEED_SAMPLE_DATA', TargetTable: 'ALL', RecordID: '', CreatedAt: now },
    ]);

    localStorage.setItem(SEEDED_KEY, '1');
  }

  function resetAll() {
    Object.keys(localStorage).forEach(k => {
      if (k.startsWith(PREFIX)) localStorage.removeItem(k);
    });
    seedIfEmpty();
  }

  // ---------- public API ----------
  return {
    TABLES,
    // generic
    read, write, insert, update, remove, find, findWhere,
    // settings
    getSettings, saveSettings,
    // session
    getSession, setSession, clearSession,
    // helpers
    audit, notify,
    // lifecycle
    seedIfEmpty, resetAll,
  };
})();
