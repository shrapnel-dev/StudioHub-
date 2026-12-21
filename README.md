# StudioHub

نظام معلومات إدارة لحجز وإدارة جلسات التصوير — مشروع جامعة في مادة **تحليل وتصميم نظم المعلومات**.
تطبيق ويب حقيقي بواجهة عربية كاملة (RTL)، بثلاث طبقات (Presentation / Business Logic / Data) وقاعدة بيانات MySQL/MariaDB علاقاتية.

> Owner / Website owner: **شظايا**

---

## 📋 محتويات

- [التقنيات](#التقنيات)
- [بنية المشروع](#بنية-المشروع)
- [خريطة Mapping إلى DFD](#خريطة-mapping-إلى-dfd)
- [التثبيت والتشغيل (XAMPP)](#التثبيت-والتشغيل-xampp)
- [استيراد قاعدة البيانات](#استيراد-قاعدة-البيانات)
- [الحسابات التجريبية](#الحسابات-التجريبية)
- [قواعد العمل المنفذة](#قواعد-العمل-المنفذة)
- [الجداول الـ15](#الجداول-ال15)
- [الاختبارات](#الاختبارات)
- [ما هو تجريبي (demo) vs ما يعمل فعلياً](#ما-هو-تجريبي-demo-vs-ما-يعمل-فعلياً)

---

## التقنيات

| الطبقة | التقنية |
|--------|-----------|
| Presentation | PHP server-rendered pages + HTML + CSS + vanilla JavaScript — واجهة عربية RTL بالكامل (`dir="rtl" lang="ar"`) بخط IBM Plex Sans Arabic |
| Business Logic | PHP 8 Modules — كل module يمثّل عملية DFD Level-1 |
| Data | MySQL/MariaDB قاعدة `studiohub` عبر PDO Prepared Statements فقط |
| Security | PHP Sessions، `password_hash()`/`password_verify()`، CSRF tokens على كل النماذج، escaping لكل المخرجات، RBAC enforced سيرفر-سايد |

---

## بنية المشروع

```
studiohub/
├── config/
│   ├── config.example.php     # قالب الإعدادات (بدون أسرار حقيقية)
│   └── config.php             # الإعدادات المحلية (gitignored — لا ترفعه)
├── database/
│   ├── schema.sql             # إنشاء الـ15 جدول + القيود + الفهارس
│   └── seed.sql               # البيانات التجريبية (موسومة «بيانات تجريبية»)
├── includes/                  # البنية التحتية
│   ├── bootstrap.php          # session + تحميل كل شيء
│   ├── db.php                 # اتصال PDO + دوال queries
│   ├── helpers.php            # escaping + تنسيق تواريخ/أرقام عربية
│   ├── csrf.php               # CSRF tokens
│   └── auth.php               # guards + RBAC + notifications + audit
├── modules/                   # طبقة Business Logic (DFD 1.0–7.0)
│   ├── auth.php               # 1.0 Authentication & Accounts
│   ├── catalogue.php          # 2.0 Catalogue Management
│   ├── booking.php            # 3.0 Booking Management (transactions + conflict checks)
│   ├── payment.php            # 4.0 Payments & Refunds
│   ├── delivery.php           # 5.0 Session & Delivery (QR check-in, gallery, reviews)
│   ├── notification.php       # 6.0 Notifications (in-app فقط)
│   └── reports.php            # 7.0 Reports & Audit
├── views/                     # طبقة Presentation (templates)
│   ├── header.php             # layout + navbar حسب الدور
│   └── footer.php
├── public/                    # Document Root (كل ملفات الويب)
│   ├── index.php, login.php, register.php, logout.php
│   ├── client/                # شاشات العميل
│   ├── frontdesk/             # شاشات موظف الاستقبال
│   ├── photographer/          # شاشات المصور
│   ├── admin/                 # شاشات المدير/النظام (+ backup SQL)
│   └── assets/                # CSS + JS (مولّد QR)
├── maintenance/
│   └── expire_holds.php       # سكربت إنهاء مهلات الحجز المنتهية (cron)
└── tests/
    ├── acceptance.php         # 42 فحصاً (منطق + قاعدة بيانات)
    └── http_tests.sh          # 54 فحصاً (HTTP + RBAC + تدفق حجز كامل)
```

---

## خريطة Mapping إلى DFD

```
Inputs (طلبات حجز، مدفوعات، بيانات كتالوج)
        │
        ▼
┌─────────────────────────────────────────────────────────────┐
│  1.0 Authentication & Accounts   → modules/auth.php         │
│  2.0 Catalogue Management        → modules/catalogue.php    │
│  3.0 Booking Management          → modules/booking.php      │
│  4.0 Payments & Refunds          → modules/payment.php      │
│  5.0 Session & Delivery          → modules/delivery.php     │
│  6.0 Notifications               → modules/notification.php │
│  7.0 Reports & Audit             → modules/reports.php      │
└─────────────────────────────────────────────────────────────┘
        │
        ▼
Outputs: QR e-tickets، receipts، notifications، management reports
        │
        ▼
AUDIT_LOG = control / feedback (كل إجراء مهم مُسجّل: من، ماذا، ماذا استهدف، متى)
```

---

## التثبيت والتشغيل (XAMPP)

1. انسخ مجلد المشروع إلى `xampp/htdocs/studiohub`.
2. شغّل **Apache + MySQL** من لوحة تحكم XAMPP.
3. أنشئ قاعدة بيانات فارغة:
   ```sql
   CREATE DATABASE studiohub CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
4. استورد الجداول والبيانات:
   ```bash
   mysql -u root -p studiohub < database/schema.sql
   mysql -u root -p studiohub < database/seed.sql
   ```
   (أو من phpMyAdmin: import الملفين بالترتيب)
5. انسخ `config/config.example.php` إلى `config/config.php` وضبط بيانات الاتصال:
   ```php
   'db' => ['host' => 'localhost', 'port' => 3306, 'name' => 'studiohub', 'user' => 'root', 'pass' => ''],
   ```
6. افتح المتصفح: **http://localhost/studiohub/public/**

### تشغيل بدون XAMPP (PHP built-in server)

```bash
php -S localhost:8080 -t public
# ثم افتح http://localhost:8080
```

### سكربت صيانة مهلات الحجز (cron)

```bash
# كل دقيقة، يغلق الحجوزات المعلقة المنتهية المهلة ويحرر الموارد
* * * * * php /path/to/studiohub/maintenance/expire_holds.php
```

---

## استيراد قاعدة البيانات

- `database/schema.sql` — يحذف ويعيد إنشاء الـ15 جدول + جدول `SETTINGS` مع كل الـPK/FK/UNIQUE/ENUM/CHECK والفهارس. آمن لإعادة التشغيل.
- `database/seed.sql` — يملأ البيانات التجريبية. جدولة المصورين تستخدم `CURDATE() + INTERVAL` لذلك هي دائمًا «الأيام القادمة» بالنسبة لتاريخ الاستيراد.

---

## الحسابات التجريبية

**كلمة المرور للجميع: `demo1234`** (مخزنة كـ bcrypt hash عبر `password_hash()`)

| الدور | اسم المستخدم |
|-------|--------------|
| عميل | `client@studiohub.demo` |
| موظف استقبال | `frontdesk@studiohub.demo` |
| مصور | `photographer@studiohub.demo` |
| مدير الاستوديو | `manager@studiohub.demo` |
| مدير النظام | `admin@studiohub.demo` |

تظهر هذه الحسابات في شاشة تسجيل الدخول للضغط التلقائي. جميع بيانات الـseed موسومة بـ«بيانات تجريبية» وقابلة للتعديل/الحذف من شاشات الإدارة.

---

## قواعد العمل المنفذة

1. **تعارضات:** لا حجزان متداخلان لنفس الاستوديو أو لنفس المصور؛ الكمية المحجوزة من المعدات عبر الحجوزات المتداخلة لا تتجاوز `TotalQty`. الحجوزات المتتالية (نهاية = بداية) مسموحة. الفحص يتم **داخل transaction** مع `SELECT ... FOR UPDATE`.
2. **التسعير:** دالة مشتركة واحدة `compute_quote()` — `TotalAmount = BasePrice + HourlyRate×DurationHours + Σ(DailyRate×Qty)` مع فاتورة مفصّلة قبل التأكيد.
3. **المهلة:** حجز جديد = `Pending` مع حجز للموعد 15 دقيقة وعدّاد مرئي؛ المهلة المنتهية تُلغى تلقائياً بسبب «انتهت مهلة الحجز» (عند كل طلب ذي صلة + سكربت صيانة).
4. **التأكيد:** requires دفعة مقدمة ≥ 30% وإلا يُرفض برسالة عربية واضحة؛ عند التأكيد يُولّد `QRCodeRef` فريد ويُعرض QR إلكتروني حقيقي قابل للمسح.
5. **المدفوعات:** صفوف `PAYMENT` بأرقام إيصال (`Deposit`/`Balance`/`Refund` × `Cash`/`Card`/`Wallet`). Card/Wallet موسومة «دفع تجريبي داخل النظام» ما لم تُعدّ بيانات بوابة حقيقية في `config.php`.
6. **الإلغاء والاسترداد:** حسب الساعات المتبقية على amounts المدفوعة فعلياً: ≥48h = 100%، 24–48h = 50%، <24h = 0%؛ يُنشأ صف `Refund` عند > 0 مع معاينة قبل التأكيد.
7. **Front Desk:** حجز حضوري، تحصيل نقدي، بحث بالهاتف/QR، تسجيل حضور بـ QR يحدد `CheckedIn` + `CheckInTime`.
8. **المصور:** يرى جلساته فقط، يدير جدول التوفر، ملاحظات الجلسة، رابط المعرض مع `Editing → Ready → Delivered`؛ العميل يرى الرابط ويصل إشعار.
9. **العميل:** تصفح/فلترة، تدفق حجز 4 خطوات، حجوزاتي، إلغاء بمعاينة استرداد، معرض، تقييم واحد لكل حجز مكتمل، إشعارات.
10. **Manager/Admin:** CRUD للكتالوج والمستخدمين (تفعيل/تعطيل)، كل الحجوزات، المدفوعات، سجل التدقيق، **تصدير نسخ احتياطي SQL** (Admin فقط)، وتقارير محسوبة من البيانات الفعلية مع فلتر تاريخ.

**Transactions:** إنشاء الحجز، تسجيل الدفع، الإلغاء/الاسترداد، وتسجيل الحضور كلها داخل `START TRANSACTION` — أي فشل لا يترك بيانات نصف مكتوبة.

---

## الجداول الـ15

`USER_ACCOUNT` · `CLIENT` (UserID UNIQUE 1:1) · `STUDIO` · `PACKAGE` · `SPECIALTY` · `PHOTOGRAPHER` · `PHOTOGRAPHER_SCHEDULE` · `EQUIPMENT` · `BOOKING` (Status ENUM، QRCodeRef UNIQUE) · `BOOKING_EQUIPMENT` (M:N + UNIQUE(BookingID, EquipmentID)) · `PAYMENT` · `SESSION_DELIVERY` (BookingID UNIQUE 1:1) · `REVIEW` (UNIQUE(BookingID)، Rating CHECK 1..5) · `NOTIFICATION` · `AUDIT_LOG` — plus `CLIENT.Phone` و`USER_ACCOUNT.Username` UNIQUE، فهارس على الـFK و`(SessionDate, Status)`.

---

## الاختبارات

```bash
# 1) تأكد أن الخادم يعمل:  php -S 127.0.0.1:8080 -t public

# اختبارات المنطق + قاعدة البيانات (42 فحصاً — تعيد استيراد schema+seed تلقائياً)
php tests/acceptance.php

# اختبارات HTTP (54 فحصاً — RBAC سيرفر-سايد، rendering كل صفحة لكل دور، تدفق حجز كامل)
bash tests/http_tests.sh
```

**آخر نتيجة:** `42 passed, 0 failed` (وحدات/DB) و`54 passed, 0 failed` (HTTP).

تغطي الاختبارات بنود القبول: الاستيراد النظيف وFK، استمرارية البيانات في MySQL بين الجلسات، قواعد التعارض، حد الـ30% وQR فريد، إنهاء المهلة، سياسة الاسترداد 100/50/0، حجب الأدوار سيرفر-سايد (حتى الروابط المباشرة)، تدفق QR check-in → gallery → notification → review، مطابقة totals التقارير لـ`SUM()`، ووسم RTL العربي.

---

## ما هو تجريبي (demo) vs ما يعمل فعلياً

### يعمل بالكامل
- المصادقة والصلاحيات (RBAC) سيرفر-سايد على كل صفحة/إجراء
- كل قواعد الحجز والدفع والاسترداد والتسليم والتقييم
- التقارير المحسوبة من البيانات الفعلية + سجل التدقيق + نسخ احتياطي SQL
- QR إلكتروني حقيقي قابل للمسح (يُولَّد في المتصفح من `QRCodeRef` المحفوظ في MySQL)

### تجريبي — موسوم بوضوح داخل التطبيق
- **بوابة الدفع:** «دفع تجريبي داخل النظام» — صفوف `PAYMENT` حقيقية بأرقام إيصال، لكن لا بوابة خارجية متصلة. لتفعيلها حقيقيًا عدّل `payment` في `config/config.php`.
- **SMS / البريد الإلكتروني:** غير متصلين — الإشعارات داخل التطبيق فقط (`Channel = InApp`). لا ندّعي إرسال SMS/بريد.
- **مسح QR بالكاميرا:** غير مفعّل — يُدخل `QRCodeRef` يدوياً أو يُختار الحجز من القائمة.

### حدود البيئة
- اختبار RTL على عرض موبايل ضيق (لا overflow أفقي)يحتاج فحصاً بصرياً في متصفح حقيقي — تم التحقق من وسم `dir="rtl"` و`viewport` وأرقام LTR داخل النص العربي آلياً، لكن الفحص البصري النهائي على جهاز حقيقي.
