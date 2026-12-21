/* ============ StudioHub Auth & RBAC ============ */
'use strict';

const Auth = (() => {
  const ROLES = ['client', 'frontdesk', 'photographer', 'manager', 'admin'];

  // Screens each role can access (enforced in logic, not just hidden in UI)
  const ROLE_ACCESS = {
    client: ['landing', 'login', 'register', 'client_home', 'client_book', 'client_bookings', 'client_notifications', 'client_settings'],
    frontdesk: ['landing', 'frontdesk_today', 'frontdesk_walkin', 'frontdesk_payments', 'frontdesk_checkin', 'frontdesk_search'],
    photographer: ['landing', 'photo_schedule', 'photo_sessions', 'photo_profile'],
    manager: ['landing', 'admin_dashboard', 'admin_catalog', 'admin_bookings', 'admin_payments', 'admin_reports', 'admin_audit', 'admin_users', 'admin_settings'],
    admin: ['landing', 'login', 'register', 'client_home', 'client_book', 'client_bookings', 'client_notifications', 'client_settings',
      'frontdesk_today', 'frontdesk_walkin', 'frontdesk_payments', 'frontdesk_checkin', 'frontdesk_search',
      'photo_schedule', 'photo_sessions', 'photo_profile',
      'admin_dashboard', 'admin_catalog', 'admin_bookings', 'admin_payments', 'admin_reports', 'admin_audit', 'admin_users', 'admin_settings'],
  };

  function canAccess(role, screen) {
    return (ROLE_ACCESS[role] || []).includes(screen);
  }

  function currentUser() {
    const session = Data.getSession();
    if (!session) return null;
    const user = Data.find('users', 'UserID', session.userId);
    if (!user || !user.IsActive) return null;
    return user;
  }

  function currentClient() {
    const user = currentUser();
    if (!user) return null;
    return Data.findWhere('clients', c => c.UserID === user.UserID)[0] || null;
  }

  function currentPhotographer() {
    const user = currentUser();
    if (!user) return null;
    return Data.findWhere('photographers', p => p.UserID === user.UserID)[0] || null;
  }

  async function login(username, password) {
    const hash = await Utils.hashPassword(password);
    const user = Data.findWhere('users', u => u.Username.toLowerCase() === username.toLowerCase())[0];
    if (!user) return { ok: false, error: 'اسم المستخدم أو كلمة المرور غير صحيحة' };
    if (!user.IsActive) return { ok: false, error: 'هذا الحساب غير مفعّل. تواصل مع مدير النظام.' };
    if (user.PasswordHash !== hash) return { ok: false, error: 'اسم المستخدم أو كلمة المرور غير صحيحة' };
    Data.setSession(user.UserID);
    Data.audit(user.UserID, 'LOGIN', 'USER_ACCOUNT', user.UserID);
    return { ok: true, user };
  }

  async function register({ fullName, username, password, phone, email, city, district }) {
    // uniqueness checks
    if (Data.findWhere('users', u => u.Username.toLowerCase() === username.toLowerCase()).length) {
      return { ok: false, error: 'اسم المستخدم مستخدم بالفعل' };
    }
    if (Data.findWhere('clients', c => c.Phone === phone).length) {
      return { ok: false, error: 'رقم الهاتف مسجّل بالفعل' };
    }
    const hash = await Utils.hashPassword(password);
    const userID = Utils.genId('U');
    const user = Data.insert('users', {
      UserID: userID, Username: username, PasswordHash: hash,
      Role: 'client', IsActive: true, FullName: fullName,
    });
    const client = Data.insert('clients', {
      ClientID: Utils.genId('CL'), UserID: userID, FullName: fullName,
      Phone: phone, Email: email || '', City: city || '', District: district || '',
      CreatedAt: new Date().toISOString(),
    });
    Data.audit(userID, 'REGISTER', 'USER_ACCOUNT', userID);
    Data.setSession(userID);
    return { ok: true, user, client };
  }

  function logout() {
    const user = currentUser();
    if (user) Data.audit(user.UserID, 'LOGOUT', 'USER_ACCOUNT', user.UserID);
    Data.clearSession();
  }

  // Demo accounts shown on login screen
  const DEMO_ACCOUNTS = [
    { role: 'client', label: 'عميل', username: 'client@studiohub.demo' },
    { role: 'frontdesk', label: 'موظف استقبال', username: 'frontdesk@studiohub.demo' },
    { role: 'photographer', label: 'مصور', username: 'photographer@studiohub.demo' },
    { role: 'manager', label: 'مدير الاستوديو', username: 'manager@studiohub.demo' },
    { role: 'admin', label: 'مدير النظام', username: 'admin@studiohub.demo' },
  ];

  return { ROLES, ROLE_ACCESS, canAccess, currentUser, currentClient, currentPhotographer, login, register, logout, DEMO_ACCOUNTS };
})();
