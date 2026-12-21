/* ============ StudioHub Smoke Test ============
   Loads the full app in jsdom, navigates every route for every role,
   and fails on any JS error.
   Run with: node tests/smoke-test.js
   Requires: npm install jsdom */
'use strict';

const fs = require('fs');
const path = require('path');
const { JSDOM, VirtualConsole } = require('jsdom');

const root = path.join(__dirname, '..');
let html = fs.readFileSync(path.join(root, 'index.html'), 'utf8');

// Remove external resources — we inject our own combined script
html = html.replace(/<link[^>]*>/g, '');
html = html.replace(/<script src="[^"]*"><\/script>/g, '');

const virtualConsole = new VirtualConsole();
const errors = [];
virtualConsole.on('jsdomError', e => {
  const msg = e.message || '';
  if (msg.includes('Could not load')) return;
  errors.push('jsdomError: ' + msg);
});
virtualConsole.on('error', (...args) => errors.push('console.error: ' + args.join(' ')));

const dom = new JSDOM(html, {
  runScripts: 'dangerously',
  url: 'http://localhost/',
  virtualConsole,
  pretendToBeVisual: true,
});

const { window } = dom;

// Polyfills for browser APIs jsdom lacks
Object.defineProperty(window, 'crypto', { value: require('crypto').webcrypto, configurable: true });
window.scrollTo = function () { };
window.HTMLCanvasElement.prototype.getContext = function () {
  return { fillStyle: '', fillRect: () => { } };
};
window.HTMLCanvasElement.prototype.toDataURL = function () { return 'data:image/png;base64,xxx'; };

// Build one combined script in index.html load order
const scripts = [
  'utils.js', 'qr.js', 'data.js', 'auth.js', 'pricing.js', 'booking.js',
  'screens/public.js', 'screens/client.js', 'screens/frontdesk.js',
  'screens/photographer.js', 'screens/admin.js', 'app.js',
];
let combined = scripts.map(f =>
  fs.readFileSync(path.join(root, 'js', f), 'utf8').replace(/'use strict';/g, '')
).join('\n;\n');
// Export globals explicitly (top-level const does not attach to window)
combined += '\n;window.App=App;window.Auth=Auth;window.Data=Data;window.Utils=Utils;window.Booking=Booking;window.Pricing=Pricing;window.ClientScreens=ClientScreens;window.FrontDeskScreens=FrontDeskScreens;window.PhotographerScreens=PhotographerScreens;window.AdminScreens=AdminScreens;window.PublicScreens=PublicScreens;window.QRHub=QRHub;window.toast=toast;window.openModal=openModal;window.closeModal=closeModal;';

// Inject as a script tag so it shares the global lexical environment like a browser
const scriptEl = window.document.createElement('script');
scriptEl.textContent = combined;
window.document.body.appendChild(scriptEl);

setTimeout(() => {
  try { window.App.init(); } catch (e) { errors.push('App.init: ' + e.message); }

  console.log('--- Guest routes ---');
  ['landing', 'login', 'register'].forEach(r => {
    try {
      window.location.hash = r;
      window.App.rerender();
      const len = window.document.getElementById('app').innerHTML.length;
      console.log(`  ${r}: rendered ${len} chars`);
    } catch (e) { errors.push(`Route ${r} (guest): ${e.message}`); }
  });

  const roleRoutes = {
    'client@studiohub.demo': ['client_home', 'client_book', 'client_bookings', 'client_notifications', 'client_settings'],
    'frontdesk@studiohub.demo': ['frontdesk_today', 'frontdesk_walkin', 'frontdesk_checkin', 'frontdesk_search', 'frontdesk_payments'],
    'photographer@studiohub.demo': ['photo_schedule', 'photo_sessions', 'photo_profile'],
    'manager@studiohub.demo': ['admin_dashboard', 'admin_catalog', 'admin_bookings', 'admin_payments', 'admin_reports', 'admin_audit', 'admin_users', 'admin_settings'],
    'admin@studiohub.demo': ['admin_dashboard', 'admin_catalog', 'admin_bookings', 'admin_payments', 'admin_reports', 'admin_audit', 'admin_users', 'admin_settings', 'client_home', 'frontdesk_today', 'photo_schedule'],
  };

  (async () => {
    for (const [username, routes] of Object.entries(roleRoutes)) {
      console.log(`--- Role: ${username} ---`);
      try {
        const result = await window.Auth.login(username, 'demo1234');
        if (!result.ok) { errors.push(`Login ${username}: ${result.error}`); continue; }
        for (const r of routes) {
          try {
            window.location.hash = r;
            window.App.rerender();
            const len = window.document.getElementById('app').innerHTML.length;
            if (len < 100) errors.push(`Route ${r}: suspiciously short output (${len} chars)`);
            else console.log(`  ${r}: OK (${len} chars)`);
          } catch (e) { errors.push(`Route ${r} (${username}): ${e.message}`); }
        }
        window.Auth.logout();
      } catch (e) { errors.push(`Role ${username}: ${e.message}`); }
    }

    console.log('\n=== Smoke Test Errors ===');
    if (errors.length === 0) {
      console.log('✅ No errors — all routes render for all roles');
      process.exit(0);
    } else {
      errors.forEach(e => console.log('  ❌ ' + e));
      process.exit(1);
    }
  })();
}, 200);
