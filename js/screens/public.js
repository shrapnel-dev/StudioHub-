/* ============ StudioHub Public Screens ============ */
'use strict';

const PublicScreens = (() => {

  // ---------- Landing ----------
  function renderLanding() {
    const studios = Data.findWhere('studios', s => s.Status === 'Available');
    const packages = Data.findWhere('packages', p => p.IsActive);
    const photographers = Data.findWhere('photographers', p => p.Status === 'Active');
    const currency = Data.getSettings().currency;

    const studioCards = studios.map(s => `
      <div class="studio-card">
        <div class="card-banner banner-${s.Category === 'Portrait' ? 'portrait' : s.Category === 'Video' ? 'video' : 'product'}">
          ${s.Category === 'Portrait' ? '📸' : s.Category === 'Video' ? '🎬' : '📦'}
        </div>
        <div class="card-body">
          <div class="flex-between">
            <h3>${Utils.escapeHtml(s.StudioName)}</h3>
            <span class="badge badge-gold">${Utils.STUDIO_CATEGORY[s.Category] || s.Category}</span>
          </div>
          <p class="muted small">${Utils.formatNumber(s.AreaSqM)} م²</p>
          <p class="card-price">${Utils.formatMoney(s.HourlyRate, currency)} <span class="currency">/ ساعة</span></p>
        </div>
      </div>`).join('');

    const packageCards = packages.map(p => `
      <div class="package-card">
        <div class="card-body">
          <h3 class="text-gold">${Utils.escapeHtml(p.PackageName)}</h3>
          <div class="detail-list mt-2">
            <div class="detail-row"><span class="detail-label">المدة</span><span class="detail-value">${Utils.formatNumber(p.DurationHours)} ساعة</span></div>
            <div class="detail-row"><span class="detail-label">الصور المعدلة</span><span class="detail-value">${Utils.formatNumber(p.EditedPhotosCount)} صورة</span></div>
          </div>
          <p class="card-price mt-2">${Utils.formatMoney(p.BasePrice, currency)}</p>
          <button class="btn btn-primary btn-block mt-2" onclick="App.navigate('register')">احجز الآن</button>
        </div>
      </div>`).join('');

    const photographerCards = photographers.map(ph => {
      const spec = Data.find('specialties', 'SpecialtyID', ph.SpecialtyID);
      return `
      <div class="photographer-card">
        <div class="card-body">
          <div class="flex-center" style="flex-direction:column; gap:8px;">
            <div style="width:64px;height:64px;border-radius:50%;background:var(--gold);color:#1e1a10;display:flex;align-items:center;justify-content:center;font-size:1.6rem;font-weight:700;">${Utils.escapeHtml(ph.FullName.charAt(0))}</div>
            <h3>${Utils.escapeHtml(ph.FullName)}</h3>
            <span class="badge badge-neutral">${spec ? Utils.escapeHtml(spec.SpecialtyTitle) : ''}</span>
          </div>
          <div class="detail-list mt-2">
            <div class="detail-row"><span class="detail-label">الخبرة</span><span class="detail-value">${Utils.formatNumber(ph.ExperienceYears)} سنوات</span></div>
            <div class="detail-row"><span class="detail-label">السعر بالساعة</span><span class="detail-value">${Utils.formatMoney(ph.HourlyRate, currency)}</span></div>
          </div>
        </div>
      </div>`;
    }).join('');

    return `
    <div class="hero">
      <div class="container">
        <span class="hero-badge">✦ استوديو تصوير فاخر</span>
        <h1>StudioHub</h1>
        <p>نظام حجز وإدارة جلسات التصوير — استوديوهات احترافية، مصورون متميزون، وتجربة حجز سهلة.</p>
        <div class="btn-group" style="justify-content:center;">
          <button class="btn btn-primary btn-lg" onclick="App.navigate('register')">أنشئ حسابك</button>
          <button class="btn btn-outline-light btn-lg" onclick="App.navigate('login')">تسجيل الدخول</button>
        </div>
      </div>
    </div>

    <div class="section">
      <div class="container">
        <div class="section-title">
          <h2>استوديوهاتنا</h2>
          <p>استوديوهات مجهزة بأحدث المعدات</p>
          <span class="sample-label mt-1">بيانات تجريبية — قابلة للتعديل من لوحة الإدارة</span>
        </div>
        <div class="grid grid-3">${studioCards || '<p class="text-center muted">لا توجد استوديوهات متاحة حالياً</p>'}</div>
      </div>
    </div>

    <div class="section" style="background:var(--bg-charcoal);">
      <div class="container">
        <div class="section-title">
          <h2>الباقات</h2>
          <p>اختر الباقة التي تناسبك</p>
        </div>
        <div class="grid grid-3">${packageCards}</div>
      </div>
    </div>

    <div class="section">
      <div class="container">
        <div class="section-title">
          <h2>مصورونا</h2>
          <p>نخبة من المصورين المحترفين</p>
          <span class="sample-label mt-1">بيانات تجريبية</span>
        </div>
        <div class="grid grid-3">${photographerCards}</div>
      </div>
    </div>

    <div class="section" style="background:var(--bg-charcoal); text-align:center;">
      <div class="container">
        <h2 class="text-gold">جاهز لحجز جلستك؟</h2>
        <p class="muted mb-3">أنشئ حسابك وابدأ الحجز في دقائق</p>
        <button class="btn btn-primary btn-lg" onclick="App.navigate('register')">ابدأ الآن</button>
      </div>
    </div>`;
  }

  // ---------- Login ----------
  function renderLogin() {
    const demoChips = Auth.DEMO_ACCOUNTS.map(acc => `
      <div class="demo-account-chip" onclick="document.getElementById('login-username').value='${acc.username}';document.getElementById('login-password').value='demo1234';">
        <span class="demo-account-role">${acc.label}</span>
        <span class="demo-account-email">${acc.username}</span>
      </div>`).join('');

    return `
    <div class="login-page">
      <div class="card login-card">
        <div class="login-logo">
          <div class="logo-text">StudioHub</div>
          <div class="logo-sub">تسجيل الدخول إلى حسابك</div>
        </div>
        <form onsubmit="PublicScreens.handleLogin(event)">
          <div class="form-group">
            <label class="form-label">اسم المستخدم (البريد)</label>
            <input class="form-input" id="login-username" type="text" dir="ltr" required placeholder="user@example.com" style="text-align:left;">
          </div>
          <div class="form-group">
            <label class="form-label">كلمة المرور</label>
            <input class="form-input" id="login-password" type="password" dir="ltr" required placeholder="••••••••" style="text-align:left;">
          </div>
          <div id="login-error"></div>
          <button class="btn btn-primary btn-block btn-lg" type="submit">تسجيل الدخول</button>
        </form>
        <p class="text-center mt-2 muted small">ليس لديك حساب؟ <a href="#" onclick="App.navigate('register');return false;">أنشئ حساباً جديداً</a></p>
        <div class="demo-accounts">
          <div class="demo-accounts-title">حسابات تجريبية — اضغط للتعبئة التلقائية (كلمة المرور: demo1234)</div>
          ${demoChips}
        </div>
        <p class="text-center mt-2"><a href="#" onclick="App.navigate('landing');return false;" class="muted small">← العودة للرئيسية</a></p>
      </div>
    </div>`;
  }

  async function handleLogin(event) {
    event.preventDefault();
    const username = document.getElementById('login-username').value.trim();
    const password = document.getElementById('login-password').value;
    const errorBox = document.getElementById('login-error');
    errorBox.innerHTML = '';
    const btn = event.target.querySelector('button[type=submit]');
    btn.disabled = true;
    btn.textContent = 'جاري الدخول...';
    const result = await Auth.login(username, password);
    if (!result.ok) {
      errorBox.innerHTML = `<div class="form-error" style="margin-bottom:12px;">${Utils.escapeHtml(result.error)}</div>`;
      btn.disabled = false;
      btn.textContent = 'تسجيل الدخول';
      return;
    }
    toast(`مرحباً ${result.user.FullName}!`, 'success');
    App.navigateToRoleHome(result.user.Role);
  }

  // ---------- Register ----------
  function renderRegister() {
    return `
    <div class="login-page">
      <div class="card login-card" style="max-width:520px;">
        <div class="login-logo">
          <div class="logo-text">حساب جديد</div>
          <div class="logo-sub">أنشئ حساب عميل في StudioHub</div>
        </div>
        <form onsubmit="PublicScreens.handleRegister(event)">
          <div class="form-group">
            <label class="form-label">الاسم الكامل <span class="req">*</span></label>
            <input class="form-input" id="reg-fullname" required>
          </div>
          <div class="form-group">
            <label class="form-label">رقم الهاتف <span class="req">*</span></label>
            <input class="form-input" id="reg-phone" dir="ltr" required style="text-align:left;" placeholder="7XXXXXXXX">
          </div>
          <div class="form-group">
            <label class="form-label">اسم المستخدم (البريد) <span class="req">*</span></label>
            <input class="form-input" id="reg-username" type="email" dir="ltr" required style="text-align:left;" placeholder="you@example.com">
          </div>
          <div class="form-row">
            <div class="form-group">
              <label class="form-label">كلمة المرور <span class="req">*</span></label>
              <input class="form-input" id="reg-password" type="password" dir="ltr" required minlength="6" style="text-align:left;">
            </div>
            <div class="form-group">
              <label class="form-label">تأكيد كلمة المرور <span class="req">*</span></label>
              <input class="form-input" id="reg-password2" type="password" dir="ltr" required minlength="6" style="text-align:left;">
            </div>
          </div>
          <div class="form-row">
            <div class="form-group">
              <label class="form-label">المدينة</label>
              <input class="form-input" id="reg-city">
            </div>
            <div class="form-group">
              <label class="form-label">الحي</label>
              <input class="form-input" id="reg-district">
            </div>
          </div>
          <div class="form-group">
            <label class="form-label">البريد الإلكتروني (اختياري)</label>
            <input class="form-input" id="reg-email" type="email" dir="ltr" style="text-align:left;">
          </div>
          <div id="reg-error"></div>
          <button class="btn btn-primary btn-block btn-lg" type="submit">إنشاء الحساب</button>
        </form>
        <p class="text-center mt-2 muted small">لديك حساب؟ <a href="#" onclick="App.navigate('login');return false;">سجّل الدخول</a></p>
      </div>
    </div>`;
  }

  async function handleRegister(event) {
    event.preventDefault();
    const password = document.getElementById('reg-password').value;
    const password2 = document.getElementById('reg-password2').value;
    const errorBox = document.getElementById('reg-error');
    errorBox.innerHTML = '';
    if (password !== password2) {
      errorBox.innerHTML = `<div class="form-error">كلمات المرور غير متطابقة</div>`;
      return;
    }
    const result = await Auth.register({
      fullName: document.getElementById('reg-fullname').value.trim(),
      phone: document.getElementById('reg-phone').value.trim(),
      username: document.getElementById('reg-username').value.trim(),
      password,
      email: document.getElementById('reg-email').value.trim(),
      city: document.getElementById('reg-city').value.trim(),
      district: document.getElementById('reg-district').value.trim(),
    });
    if (!result.ok) {
      errorBox.innerHTML = `<div class="form-error" style="margin-bottom:12px;">${Utils.escapeHtml(result.error)}</div>`;
      return;
    }
    toast('تم إنشاء حسابك بنجاح! مرحباً بك في StudioHub', 'success');
    App.navigate('client_home');
  }

  return { renderLanding, renderLogin, renderRegister, handleLogin, handleRegister };
})();
