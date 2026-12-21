-- ============================================================
-- StudioHub — Seed Data (DEMO / بيانات تجريبية)
-- Import AFTER schema.sql:
--   mariadb -u root -p < database/schema.sql
--   mariadb -u root -p studiohub < database/seed.sql
-- All demo accounts use password: demo1234
-- (bcrypt hash generated with PHP password_hash())
-- Schedules use CURDATE()+INTERVAL so they are always
-- "the coming days" relative to import date.
-- ============================================================

USE studiohub;
SET NAMES utf8mb4;

-- ------------------------------------------------------------
-- Settings
-- ------------------------------------------------------------
INSERT INTO SETTINGS (SettingKey, SettingValue) VALUES
  ('currency', 'ر.ي'),
  ('appName', 'StudioHub'),
  ('storageMode', 'mysql'),
  ('paymentMode', 'in-system-demo');

-- ------------------------------------------------------------
-- USER_ACCOUNT — 5 demo role accounts (+ catalog-only users)
-- Password for ALL: demo1234
-- bcrypt: $2y$12$fYPM1xKerUbqqYGPUcrEXe/hJNBiXusPiNg.N7TQSLPEt9mj0O5S6
-- ------------------------------------------------------------
INSERT INTO USER_ACCOUNT (UserID, Username, PasswordHash, Role, FullName, IsActive) VALUES
  (1, 'client@studiohub.demo',     '$2y$12$fYPM1xKerUbqqYGPUcrEXe/hJNBiXusPiNg.N7TQSLPEt9mj0O5S6', 'client',       'أحمد محمد العمري', 1),
  (2, 'frontdesk@studiohub.demo',  '$2y$12$fYPM1xKerUbqqYGPUcrEXe/hJNBiXusPiNg.N7TQSLPEt9mj0O5S6', 'frontdesk',    'سارة عبدالله', 1),
  (3, 'photographer@studiohub.demo','$2y$12$fYPM1xKerUbqqYGPUcrEXe/hJNBiXusPiNg.N7TQSLPEt9mj0O5S6', 'photographer', 'خالد سعيد بامطرف', 1),
  (4, 'manager@studiohub.demo',    '$2y$12$fYPM1xKerUbqqYGPUcrEXe/hJNBiXusPiNg.N7TQSLPEt9mj0O5S6', 'manager',      'فاطمة علي الزبيري', 1),
  (5, 'admin@studiohub.demo',      '$2y$12$fYPM1xKerUbqqYGPUcrEXe/hJNBiXusPiNg.N7TQSLPEt9mj0O5S6', 'admin',        'مدير النظام', 1),
  (6, 'photo2@studiohub.demo',     '$2y$12$fYPM1xKerUbqqYGPUcrEXe/hJNBiXusPiNg.N7TQSLPEt9mj0O5S6', 'photographer', 'مروان عبدالله الحسني', 1),
  (7, 'photo3@studiohub.demo',     '$2y$12$fYPM1xKerUbqqYGPUcrEXe/hJNBiXusPiNg.N7TQSLPEt9mj0O5S6', 'photographer', 'نور الدين القاضي', 1),
  (8, 'client2@studiohub.demo',    '$2y$12$fYPM1xKerUbqqYGPUcrEXe/hJNBiXusPiNg.N7TQSLPEt9mj0O5S6', 'client',       'مريم سالم باوزير', 1);

-- ------------------------------------------------------------
-- CLIENT — 1:1 with USER_ACCOUNT
-- ------------------------------------------------------------
INSERT INTO CLIENT (ClientID, UserID, FullName, Phone, Email, City, District) VALUES
  (1, 1, 'أحمد محمد العمري', '770123456', 'ahmed@example.com', 'صنعاء', 'حدة'),
  (2, 8, 'مريم سالم باوزير', '771234567', 'mariam@example.com', 'عدن', 'خور مكسر');

-- ------------------------------------------------------------
-- STUDIO — 3 available + 1 maintenance
-- ------------------------------------------------------------
INSERT INTO STUDIO (StudioID, StudioName, Category, AreaSqM, HourlyRate, Status) VALUES
  (1, 'استوديو البورتريه الذهبي', 'Portrait', 45, 8000,  'Available'),
  (2, 'استوديو الكروما للفيديو',  'Video',    80, 15000, 'Available'),
  (3, 'استوديو المنتجات التجاري', 'Product',  30, 6000,  'Available'),
  (4, 'استوديو الضوء الدافئ',    'Portrait', 55, 10000, 'Maintenance');

-- ------------------------------------------------------------
-- PACKAGE
-- ------------------------------------------------------------
INSERT INTO PACKAGE (PackageID, PackageName, DurationHours, EditedPhotosCount, BasePrice, IsActive) VALUES
  (1, 'الباقة الأساسية',     1, 15,  25000, 1),
  (2, 'الباقة الاحترافية',   2, 40,  55000, 1),
  (3, 'باقة الملكة',         4, 100, 120000, 1),
  (4, 'باقة الفيديو الكاملة', 3, 0,   90000, 1);

-- ------------------------------------------------------------
-- SPECIALTY
-- ------------------------------------------------------------
INSERT INTO SPECIALTY (SpecialtyID, SpecialtyTitle, Description) VALUES
  (1, 'تصوير بورتريه',        'تصوير شخصي ومهني للوجوه والأفراد'),
  (2, 'تصوير فيديو وكروما',   'إنتاج فيديو بخلفية كروما خضراء'),
  (3, 'تصوير منتجات',         'تصوير احترافي للمنتجات التجارية'),
  (4, 'تصوير أفراح ومناسبات', 'تغطية الأفراح والحفلات');

-- ------------------------------------------------------------
-- PHOTOGRAPHER
-- ------------------------------------------------------------
INSERT INTO PHOTOGRAPHER (PhotographerID, UserID, SpecialtyID, FullName, ExperienceYears, HourlyRate, Status) VALUES
  (1, 3, 1, 'خالد سعيد بامطرف',   8, 12000, 'Active'),
  (2, 6, 3, 'مروان عبدالله الحسني', 5, 9000,  'Active'),
  (3, 7, 2, 'نور الدين القاضي',   10, 15000, 'Active');

-- ------------------------------------------------------------
-- PHOTOGRAPHER_SCHEDULE — next 7 days (relative to import date)
-- ------------------------------------------------------------
INSERT INTO PHOTOGRAPHER_SCHEDULE (PhotographerID, WorkDate, StartTime, EndTime, IsAvailable) VALUES
  (1, CURDATE() + INTERVAL 0 DAY, '09:00', '17:00', 1),
  (1, CURDATE() + INTERVAL 1 DAY, '09:00', '17:00', 1),
  (1, CURDATE() + INTERVAL 2 DAY, '09:00', '17:00', 1),
  (1, CURDATE() + INTERVAL 3 DAY, '09:00', '17:00', 1),
  (1, CURDATE() + INTERVAL 4 DAY, '09:00', '17:00', 1),
  (1, CURDATE() + INTERVAL 5 DAY, '09:00', '17:00', 1),
  (1, CURDATE() + INTERVAL 6 DAY, '09:00', '17:00', 1),
  (2, CURDATE() + INTERVAL 0 DAY, '10:00', '18:00', 1),
  (2, CURDATE() + INTERVAL 1 DAY, '10:00', '18:00', 1),
  (2, CURDATE() + INTERVAL 2 DAY, '10:00', '18:00', 1),
  (2, CURDATE() + INTERVAL 3 DAY, '10:00', '18:00', 1),
  (2, CURDATE() + INTERVAL 4 DAY, '10:00', '18:00', 1),
  (2, CURDATE() + INTERVAL 5 DAY, '10:00', '18:00', 1),
  (2, CURDATE() + INTERVAL 6 DAY, '10:00', '18:00', 1),
  (3, CURDATE() + INTERVAL 0 DAY, '11:00', '19:00', 1),
  (3, CURDATE() + INTERVAL 1 DAY, '11:00', '19:00', 1),
  (3, CURDATE() + INTERVAL 2 DAY, '11:00', '19:00', 1),
  (3, CURDATE() + INTERVAL 3 DAY, '11:00', '19:00', 1),
  (3, CURDATE() + INTERVAL 4 DAY, '11:00', '19:00', 1),
  (3, CURDATE() + INTERVAL 5 DAY, '11:00', '19:00', 1),
  (3, CURDATE() + INTERVAL 6 DAY, '11:00', '19:00', 1);

-- ------------------------------------------------------------
-- EQUIPMENT — 6 items
-- ------------------------------------------------------------
INSERT INTO EQUIPMENT (EquipmentID, ItemName, Category, TotalQty, DailyRate, ConditionStatus) VALUES
  (1, 'إضاءة LED استوديو (قطعة)', 'Lighting',  10, 1500, 'Good'),
  (2, 'مظلة إضاءة',               'Lighting',   6, 1000, 'Good'),
  (3, 'عدسة كانون 50mm',          'Lens',      4, 3000, 'Good'),
  (4, 'عدسة نيكون 85mm',          'Lens',      2, 4000, 'Good'),
  (5, 'خلفية قماشية بيج',         'Backdrop',  8,  800, 'Good'),
  (6, 'خلفية كروما خضراء',        'Backdrop',  3, 2000, 'Good');

-- ------------------------------------------------------------
-- SAMPLE completed booking ( labelled IsSample=1 / بيانات تجريبية )
-- Total = 25000 (PK1 base) + 12000×1h (PH1) + 1500×2 (EQ1) = 40000
-- Deposit 30% = 12000, Balance = 28000
-- ------------------------------------------------------------
INSERT INTO BOOKING (BookingID, ClientID, StudioID, PackageID, PhotographerID,
  SessionDate, StartTime, EndTime, TotalAmount, Status, QRCodeRef,
  HoldExpiresAt, CancelReason, IsSample, CreatedBy) VALUES
  (1, 1, 1, 1, 1, CURDATE() - INTERVAL 3 DAY, '10:00', '11:00',
   40000.00, 'Completed', 'SH-SAMPLE0001', NULL, NULL, 1, 1);

INSERT INTO BOOKING_EQUIPMENT (BookingID, EquipmentID, Quantity, RentalFee) VALUES
  (1, 1, 2, 3000.00);

INSERT INTO PAYMENT (BookingID, PaymentType, Method, Amount, ReceiptNo, RecordedBy) VALUES
  (1, 'Deposit', 'Cash', 12000.00, 'RCP-S-0001', 2),
  (1, 'Balance', 'Cash', 28000.00, 'RCP-S-0002', 2);

INSERT INTO SESSION_DELIVERY (BookingID, CheckInTime, SessionNotes, GalleryURL, DeliveryStatus) VALUES
  (1, CONCAT(CURDATE() - INTERVAL 3 DAY, ' 10:05:00'),
   'جلسة بورتريه ناجحة، إضاءة ممتازة.',
   'https://example.com/gallery/sample', 'Delivered');

INSERT INTO REVIEW (BookingID, ClientID, Rating, Comment) VALUES
  (1, 1, 5, 'تجربة رائعة والخدمة ممتازة!');

INSERT INTO NOTIFICATION (ClientID, BookingID, Channel, MessageBody, DeliveryStatus, IsRead) VALUES
  (1, 1, 'InApp', 'تم تسليم معرض صور جلستك. نتمنى أن تعجبك!', 'Sent', 0);

INSERT INTO AUDIT_LOG (UserID, Action, TargetTable, RecordID) VALUES
  (5, 'SEED_SAMPLE_DATA', 'ALL', '');

-- ------------------------------------------------------------
-- Done. Demo accounts (password: demo1234):
--   client@studiohub.demo / frontdesk@studiohub.demo /
--   photographer@studiohub.demo / manager@studiohub.demo /
--   admin@studiohub.demo
-- ------------------------------------------------------------
