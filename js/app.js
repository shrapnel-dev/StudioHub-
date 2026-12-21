/* ============ StudioHub App — Router & Shell ============ */
'use strict';

const App = (() => {
  let currentRoute = 'landing';
  let currentParams = {};

  // Route table: screen key -> { render, roles }
  const ROUTES = {
    landing: { render: () => PublicScreens.renderLanding(), public: true },
    login: { render: () => PublicScreens.renderLogin(), public: true },
    register: { render: () => PublicScreens.renderRegister(), public: true },

    client_home: { render: () => ClientScreens.renderHome(), roles: ['client', 'admin'] },
    client_book: { render: () => ClientScreens.renderBookingFlow(), roles: ['client', 'admin'] },
    client_bookings: { render: () => ClientScreens.renderBookings(), roles: ['client', 'admin'] },
    client_notifications: { render: () => ClientScreens.renderNotifications(), roles: ['client', 'admin'] },
    client_settings: { render: () => ClientScreens.renderSettings(), roles: ['client', 'admin'] },

    frontdesk_today: { render: () => FrontDeskScreens.renderToday(), roles: ['frontdesk', 'admin'] },
    frontdesk_walkin: { render: () => FrontDeskScreens.renderWalkIn(), roles: ['frontdesk', 'admin'] },
    frontdesk_checkin: { render: () => FrontDeskScreens.renderCheckIn(), roles: ['frontdesk', 'admin'] },
    frontdesk_search: { render: () => FrontDeskScreens.renderSearch(), roles: ['frontdesk', 'admin'] },
    frontdesk_payments: { render: () => FrontDeskScreens.renderPayments(), roles: ['frontdesk', 'admin'] },

    photo_schedule: { render: () => PhotographerScreens.renderSchedule(), roles: ['photographer', 'admin'] },
    photo_sessions: { render: () => PhotographerScreens.renderSessions(), roles: ['photographer', 'admin'] },
    photo_profile: { render: () => PhotographerScreens.renderProfile(), roles: ['photographer', 'admin'] },

    admin_dashboard: { render: () => AdminScreens.renderDashboard(), roles: ['manager', 'admin'] },
    admin_catalog: { render: (params) => AdminScreens.renderCatalog(params.tab), roles: ['manager', 'admin'] },
    admin_bookings: { render: () => AdminScreens.renderBookings(), roles: ['manager', 'admin'] },
    admin_payments: { render: () => AdminScreens.renderPayments(), roles: ['manager', 'admin'] },
    admin_reports: { render: () => AdminScreens.renderReports(), roles: ['manager', 'admin'] },
    admin_audit: { render: () => AdminScreens.renderAudit(), roles: ['manager', 'admin'] },
    admin_users: { render: () => AdminScreens.renderUsers(), roles: ['manager', 'admin'] },
    admin_settings: { render: () => AdminScreens.renderSettings(), roles: ['manager', 'admin'] },
  };

  // Nav items per role
  const NAV_ITEMS = {
    client: [
      { route: 'client_home', label: 'الرئيسية' },
      { route: 'client_book', label: 'حجز جديد' },
      { route: 'client_bookings', label: 'حجوزاتي' },
      { route: 'client_notifications', label: 'الإشعارات' },
      { route: 'client_settings', label: 'الإعدادات' },
    ],
    frontdesk: [
      { route: 'frontdesk_today', label: 'حجوزات اليوم' },
      { route: 'frontdesk_walkin', label: 'حجز حضوري' },
      { route: 'frontdesk_checkin', label: 'تسجيل حضور' },
      { route: 'frontdesk_search', label: 'بحث' },
      { route: 'frontdesk_payments', label: 'المدفوعات' },
    ],
    photographer: [
      { route: 'photo_schedule', label: 'جدولي' },
      { route: 'photo_sessions', label: 'جلساتي' },
      { route: 'photo_profile', label: 'ملفي' },
    ],
    manager: [
      { route: 'admin_dashboard', label: 'لوحة التحكم' },
      { route: 'admin_catalog', label: 'الكتالوج' },
      { route: 'admin_bookings', label: 'الحجوزات' },
      { route: 'admin_payments', label: 'المدفوعات' },
      { route: 'admin_reports', label: 'التقارير' },
      { route: 'admin_audit', label: 'التدقيق' },
      { route: 'admin_users', label: 'المستخدمين' },
      { route: 'admin_settings', label: 'الإعدادات' },
    ],
    admin: [
      { route: 'admin_dashboard', label: 'لوحة التحكم' },
      { route: 'admin_catalog', label: 'الكتالوج' },
      { route: 'admin_bookings', label: 'الحجوزات' },
      { route: 'admin_payments', label: 'المدفوعات' },
      { route: 'admin_reports', label: 'التقارير' },
      { route: 'admin_audit', label: 'التدقيق' },
      { route: 'admin_users', label: 'المستخدمين' },
      { route: 'admin_settings', label: 'الإعدادات' },
    ],
  };

  function homeForRole(role) {
    return {
      client: 'client_home', frontdesk: 'frontdesk_today',
      photographer: 'photo_schedule', manager: 'admin_dashboard', admin: 'admin_dashboard',
    }[role] || 'landing';
  }

  function navigateToRoleHome(role) {
    navigate(homeForRole(role));
  }

  // ---------- routing ----------
  function navigate(route, params) {
    if (!ROUTES[route]) route = 'landing';
    // RBAC enforcement in logic
    const user = Auth.currentUser();
    const def = ROUTES[route];
    if (!def.public && def.roles) {
      if (!user || !def.roles.includes(user.Role)) {
        toast('ليس لديك صلاحية الوصول إلى هذه الصفحة', 'error');
        navigate(user ? homeForRole(user.Role) : 'login');
        return;
      }
    }
    currentRoute = route;
    currentParams = params || {};
    location.hash = route;
    render();
  }

  function rerender() { render(); }

  function parseHash() {
    const hash = location.hash.replace(/^#\/?/, '');
    if (!hash) return 'landing';
    return hash.split('?')[0] || 'landing';
  }

  function render() {
    Booking.expireAllHolds();
    const app = document.getElementById('app');
    const route = parseHash();
    const def = ROUTES[route] || ROUTES.landing;
    const user = Auth.currentUser();

    // RBAC check on direct hash navigation
    if (!def.public && def.roles) {
      if (!user || !def.roles.includes(user.Role)) {
        location.hash = user ? homeForRole(user.Role) : 'login';
        return;
      }
    }
    currentRoute = route;

    const content = def.render(currentParams);

    if (def.public && !user) {
      // Public pages without navbar (landing has its own hero; login/register are full-page)
      if (route === 'landing') {
        app.innerHTML = navbarHtml(user) + `<main>${content}</main>` + footerHtml();
      } else {
        app.innerHTML = content;
      }
    } else if (user) {
      app.innerHTML = navbarHtml(user) + `<main>${content}</main>` + footerHtml();
    } else {
      app.innerHTML = content;
    }

    // activate current nav link
    document.querySelectorAll('.navbar-link').forEach(link => {
      link.classList.toggle('active', link.dataset.route === currentRoute);
    });

    // start countdown timers
    if (typeof ClientScreens !== 'undefined') ClientScreens.startCountdowns();

    window.scrollTo(0, 0);
  }

  function navbarHtml(user) {
    const links = user ? (NAV_ITEMS[user.Role] || []) : [
      { route: 'landing', label: 'الرئيسية' },
      { route: 'login', label: 'تسجيل الدخول' },
      { route: 'register', label: 'حساب جديد' },
    ];
    const notifCount = user && user.Role === 'client' && Auth.currentClient()
      ? Data.findWhere('notifications', n => n.ClientID === Auth.currentClient().ClientID && !n.IsRead).length : 0;

    return `
    <nav class="navbar">
      <div class="navbar-brand" onclick="App.navigate('${user ? homeForRole(user.Role) : 'landing'}')">
        <span class="logo-icon">📸</span> StudioHub
      </div>
      <button class="navbar-toggle" onclick="document.querySelector('.navbar-links').classList.toggle('open')">☰</button>
      <div class="navbar-links">
        ${links.map(l => `<button class="navbar-link" data-route="${l.route}" onclick="App.navigate('${l.route}')">${l.label}${l.route === 'client_notifications' && notifCount ? ` (${notifCount})` : ''}</button>`).join('')}
        ${user ? `
        <div class="navbar-user">
          <div class="navbar-user-info">
            <div class="navbar-user-name">${Utils.escapeHtml(user.FullName || user.Username)}</div>
            <div class="navbar-user-role">${Utils.ROLE_LABELS[user.Role] || user.Role}</div>
          </div>
          <button class="btn btn-sm btn-outline-light" onclick="App.logout()">خروج</button>
        </div>` : ''}
      </div>
    </nav>`;
  }

  function footerHtml() {
    return `
    <footer style="background:var(--bg-charcoal);color:var(--text-muted);padding:24px;text-align:center;border-top:1px solid var(--border-dark);">
      <div class="container">
        <p><strong class="text-gold">StudioHub</strong> — نظام حجز جلسات التصوير</p>
        <p class="small">بيانات تجريبية للعرض — الدفع والإشعارات داخل النظام فقط (demo)</p>
      </div>
    </footer>`;
  }

  function logout() {
    Auth.logout();
    toast('تم تسجيل الخروج', 'info');
    navigate('login');
  }

  // ---------- init ----------
  function init() {
    Data.seedIfEmpty();
    Booking.expireAllHolds();
    window.addEventListener('hashchange', render);
    // auto-redirect logged-in users away from login/register
    const route = parseHash();
    const user = Auth.currentUser();
    if (user && (route === 'login' || route === 'register')) {
      location.hash = homeForRole(user.Role);
      return;
    }
    render();
    // periodic hold expiration (every 30s)
    setInterval(() => { Booking.expireAllHolds(); }, 30000);
  }

  return { navigate, rerender, logout, navigateToRoleHome, init, homeForRole };
})();

// boot
 document.addEventListener('DOMContentLoaded', () => App.init());
