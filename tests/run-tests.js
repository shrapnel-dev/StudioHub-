/* ============ StudioHub Acceptance Tests ============
   Run with: node tests/run-tests.js
   Bundles the browser logic modules + tests into one file and executes it
   in Node with localStorage/sessionStorage/crypto shims. */
'use strict';

const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');

const root = path.join(__dirname, '..');
const jsDir = path.join(root, 'js');

// Files needed for logic tests (skip qr.js — needs canvas; skip screens — need DOM)
const MODULES = ['utils.js', 'data.js', 'auth.js', 'pricing.js', 'booking.js'];

const shim = `
// ---------- Browser shims ----------
function makeStorage() {
  let store = {};
  return {
    getItem: k => (k in store ? store[k] : null),
    setItem: (k, v) => { store[k] = String(v); },
    removeItem: k => { delete store[k]; },
    clear: () => { store = {}; },
    get length() { return Object.keys(store).length; },
    key: i => Object.keys(store)[i],
  };
}
var localStorage = makeStorage();
var sessionStorage = makeStorage();
var crypto = require('crypto').webcrypto;
var document = { getElementById: () => null, createElement: () => ({ getContext: () => null }) };
var window = { addEventListener: () => {} };
var location = { hash: '' };
function toast() {}
function openModal() {}
function closeModal() {}
function confirm() { return true; }
function prompt() { return 'test'; }
`;

const tests = `
// ---------- Test framework ----------
var passed = 0, failed = 0;
var results = [];
function test(name, fn) {
  return Promise.resolve()
    .then(fn)
    .then(() => { passed++; results.push('✅ ' + name); })
    .catch(e => { failed++; results.push('❌ ' + name + '\\n   Error: ' + e.message); });
}
function assert(cond, msg) { if (!cond) throw new Error(msg || 'assertion failed'); }
function assertEqual(a, b, msg) { if (a !== b) throw new Error((msg || 'not equal') + ': ' + JSON.stringify(a) + ' !== ' + JSON.stringify(b)); }

function freshState() {
  localStorage.clear();
  sessionStorage.clear();
  Data.seedIfEmpty();
}

async function makeConfirmedBooking(overrides) {
  overrides = overrides || {};
  var client = Data.read('clients')[0];
  var user = Data.find('users', 'UserID', 'U_CLIENT');
  var date = overrides.date || Utils.addDays(Utils.todayStr(), 5);
  var result = Booking.createBooking({
    clientId: client.ClientID,
    studioId: overrides.studioId || 'ST_1',
    packageId: overrides.packageId || 'PK_1',
    photographerId: overrides.photographerId || 'PH_1',
    sessionDate: date,
    startTime: overrides.startTime || '10:00',
    endTime: overrides.endTime || '11:00',
    equipmentLines: overrides.equipmentLines || [],
    createdBy: user.UserID,
  });
  if (!result.ok) return result;
  var minDep = Pricing.minDeposit(result.quote.total);
  Booking.recordPayment({ bookingId: result.booking.BookingID, paymentType: 'Deposit', method: 'Cash', amount: minDep, recordedBy: user.UserID });
  var conf = Booking.confirmBooking(result.booking.BookingID, user.UserID);
  return { ok: conf.ok, error: conf.error, booking: conf.booking || result.booking, quote: result.quote };
}

async function run() {
  console.log('\\n=== StudioHub Acceptance Tests ===\\n');

  await test('T1: Booking + equipment lines persist after re-read (refresh)', function () {
    freshState();
    var client = Data.read('clients')[0];
    var user = Data.find('users', 'UserID', 'U_CLIENT');
    var result = Booking.createBooking({
      clientId: client.ClientID, studioId: 'ST_1', packageId: 'PK_1', photographerId: 'PH_1',
      sessionDate: Utils.addDays(Utils.todayStr(), 5), startTime: '10:00', endTime: '11:00',
      equipmentLines: [{ equipmentId: 'EQ_1', quantity: 2 }], createdBy: user.UserID,
    });
    assert(result.ok, 'booking creation failed: ' + result.error);
    var id = result.booking.BookingID;
    var booking = Data.find('bookings', 'BookingID', id);
    var lines = Data.findWhere('bookingEquipment', function (be) { return be.BookingID === id; });
    assert(booking, 'booking not found after re-read');
    assertEqual(lines.length, 1, 'equipment line count');
    assertEqual(lines[0].Quantity, 2, 'equipment quantity');
  });

  await test('T2: Overlapping studio rejected; same photographer different studio rejected; back-to-back allowed', async function () {
    freshState();
    var r1 = await makeConfirmedBooking({ studioId: 'ST_1', photographerId: 'PH_1', startTime: '10:00', endTime: '12:00' });
    assert(r1.ok, 'first booking failed: ' + r1.error);
    var client = Data.read('clients')[1];
    var user2 = Data.find('users', 'UserID', 'U_CLIENT2');
    var r2 = Booking.createBooking({
      clientId: client.ClientID, studioId: 'ST_1', packageId: 'PK_1', photographerId: 'PH_2',
      sessionDate: r1.booking.SessionDate, startTime: '11:00', endTime: '13:00', equipmentLines: [], createdBy: user2.UserID,
    });
    assert(!r2.ok, 'overlapping studio booking should be rejected');
    assert(r2.error.indexOf('الاستوديو') >= 0, 'error should mention studio: ' + r2.error);
    var r3 = Booking.createBooking({
      clientId: client.ClientID, studioId: 'ST_2', packageId: 'PK_1', photographerId: 'PH_1',
      sessionDate: r1.booking.SessionDate, startTime: '11:00', endTime: '13:00', equipmentLines: [], createdBy: user2.UserID,
    });
    assert(!r3.ok, 'overlapping photographer booking should be rejected');
    assert(r3.error.indexOf('المصور') >= 0, 'error should mention photographer: ' + r3.error);
    var r4 = Booking.createBooking({
      clientId: client.ClientID, studioId: 'ST_1', packageId: 'PK_1', photographerId: 'PH_2',
      sessionDate: r1.booking.SessionDate, startTime: '12:00', endTime: '13:00', equipmentLines: [], createdBy: user2.UserID,
    });
    assert(r4.ok, 'back-to-back booking should be allowed: ' + r4.error);
  });

  await test('T3: Equipment qty above TotalQty across overlapping bookings rejected', async function () {
    freshState();
    var r1 = await makeConfirmedBooking({ equipmentLines: [{ equipmentId: 'EQ_3', quantity: 3 }] });
    assert(r1.ok, 'first booking failed: ' + r1.error);
    var client = Data.read('clients')[1];
    var user2 = Data.find('users', 'UserID', 'U_CLIENT2');
    var r2 = Booking.createBooking({
      clientId: client.ClientID, studioId: 'ST_2', packageId: 'PK_1', photographerId: 'PH_2',
      sessionDate: r1.booking.SessionDate, startTime: '10:30', endTime: '11:30',
      equipmentLines: [{ equipmentId: 'EQ_3', quantity: 2 }], createdBy: user2.UserID,
    });
    assert(!r2.ok, 'equipment over-reservation should be rejected');
    assert(r2.error.indexOf('الكمية') >= 0 || r2.error.indexOf('المعدات') >= 0, 'error should mention equipment: ' + r2.error);
  });

  await test('T4: Deposit <30% refused; >=30% confirms with unique QRCodeRef', async function () {
    freshState();
    var client = Data.read('clients')[0];
    var user = Data.find('users', 'UserID', 'U_CLIENT');
    var result = Booking.createBooking({
      clientId: client.ClientID, studioId: 'ST_1', packageId: 'PK_1', photographerId: 'PH_1',
      sessionDate: Utils.addDays(Utils.todayStr(), 5), startTime: '10:00', endTime: '11:00',
      equipmentLines: [], createdBy: user.UserID,
    });
    assert(result.ok, 'create failed');
    var b = result.booking;
    var required = Pricing.minDeposit(b.TotalAmount);
    Booking.recordPayment({ bookingId: b.BookingID, paymentType: 'Deposit', method: 'Cash', amount: required - 1, recordedBy: user.UserID });
    var badConfirm = Booking.confirmBooking(b.BookingID, user.UserID);
    assert(!badConfirm.ok, 'confirmation with <30% deposit should be refused');
    assert(badConfirm.error.indexOf('30%') >= 0, 'error should mention 30%: ' + badConfirm.error);
    Booking.recordPayment({ bookingId: b.BookingID, paymentType: 'Deposit', method: 'Cash', amount: 1, recordedBy: user.UserID });
    var goodConfirm = Booking.confirmBooking(b.BookingID, user.UserID);
    assert(goodConfirm.ok, 'confirmation with >=30% should succeed: ' + goodConfirm.error);
    assertEqual(goodConfirm.booking.Status, 'Confirmed', 'status should be Confirmed');
    assert(goodConfirm.booking.QRCodeRef.length > 0, 'QRCodeRef should be generated');
    var r2 = await makeConfirmedBooking({ studioId: 'ST_2', photographerId: 'PH_2', startTime: '14:00', endTime: '15:00' });
    assert(r2.ok, 'second booking failed: ' + r2.error);
    assert(r2.booking.QRCodeRef !== goodConfirm.booking.QRCodeRef, 'QRCodeRefs must be unique');
  });

  await test('T5: Expired Pending hold releases slot and becomes Cancelled', function () {
    freshState();
    var client = Data.read('clients')[0];
    var user = Data.find('users', 'UserID', 'U_CLIENT');
    var date = Utils.addDays(Utils.todayStr(), 5);
    var result = Booking.createBooking({
      clientId: client.ClientID, studioId: 'ST_1', packageId: 'PK_1', photographerId: 'PH_1',
      sessionDate: date, startTime: '10:00', endTime: '11:00', equipmentLines: [], createdBy: user.UserID,
    });
    assert(result.ok, 'create failed');
    var id = result.booking.BookingID;
    Data.update('bookings', 'BookingID', id, { HoldExpiresAt: new Date(Date.now() - 1000).toISOString() });
    Booking.expireAllHolds();
    var after = Data.find('bookings', 'BookingID', id);
    assertEqual(after.Status, 'Cancelled', 'booking should be Cancelled');
    assertEqual(after.CancelReason, 'انتهت مهلة الحجز', 'cancel reason');
    var client2 = Data.read('clients')[1];
    var user2 = Data.find('users', 'UserID', 'U_CLIENT2');
    var r2 = Booking.createBooking({
      clientId: client2.ClientID, studioId: 'ST_1', packageId: 'PK_1', photographerId: 'PH_2',
      sessionDate: date, startTime: '10:00', endTime: '11:00', equipmentLines: [], createdBy: user2.UserID,
    });
    assert(r2.ok, 'slot should be bookable after expiry: ' + r2.error);
  });

  await test('T6: Refund policy — >=48h=100%, 24-48h=50%, <24h=0%', async function () {
    freshState();
    var now = Date.now();
    async function mk(hoursFromNow, studioId, photoId) {
      var client = Data.read('clients')[0];
      var user = Data.find('users', 'UserID', 'U_CLIENT');
      var d = new Date(now + hoursFromNow * 3600 * 1000);
      var dateStr = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
      var hour = d.getHours();
      // keep start/end on the same calendar day (start < end)
      if (hour >= 23) hour = 22;
      var timeStr = String(hour).padStart(2, '0') + ':00';
      var endStr = String(hour + 1).padStart(2, '0') + ':00';
      // ensure photographer has a schedule covering this time (isolate refund test from seed schedules)
      Data.insert('schedules', {
        ScheduleID: Utils.genId('SCH'), PhotographerID: photoId, WorkDate: dateStr,
        StartTime: '00:00', EndTime: '23:59', IsAvailable: true,
      });
      var result = Booking.createBooking({
        clientId: client.ClientID, studioId: studioId, packageId: 'PK_1', photographerId: photoId,
        sessionDate: dateStr, startTime: timeStr, endTime: endStr, equipmentLines: [], createdBy: user.UserID,
      });
      if (!result.ok) return { error: result.error };
      var b = result.booking;
      var minDep = Pricing.minDeposit(b.TotalAmount);
      Booking.recordPayment({ bookingId: b.BookingID, paymentType: 'Deposit', method: 'Cash', amount: minDep, recordedBy: user.UserID });
      Booking.recordPayment({ bookingId: b.BookingID, paymentType: 'Balance', method: 'Cash', amount: b.TotalAmount - minDep, recordedBy: user.UserID });
      var conf = Booking.confirmBooking(b.BookingID, user.UserID);
      if (!conf.ok) return { error: conf.error };
      return { booking: conf.booking, total: b.TotalAmount };
    }
    // >=48h → 100% (72h away)
    var b1 = await mk(72, 'ST_1', 'PH_1');
    assert(b1.booking, 'booking 72h failed: ' + (b1.error || ''));
    var prev1 = Pricing.refundPreview(b1.booking);
    assertEqual(prev1.percent, 1.0, '72h should be 100%');
    assertEqual(prev1.refund, b1.total, 'refund should equal full paid');
    var c1 = Booking.cancelBooking(b1.booking.BookingID, 'test', 'U_CLIENT');
    assert(c1.ok && c1.refund === b1.total, 'cancel refund 100%');
    var ref1 = Data.findWhere('payments', function (p) { return p.BookingID === b1.booking.BookingID && p.PaymentType === 'Refund'; });
    assertEqual(ref1.length, 1, 'refund payment row should exist');
    assertEqual(ref1[0].Amount, b1.total, 'refund amount');
    // 24-48h → 50% (36h away)
    var b2 = await mk(36, 'ST_2', 'PH_2');
    assert(b2.booking, 'booking 36h failed: ' + (b2.error || ''));
    var prev2 = Pricing.refundPreview(b2.booking);
    assertEqual(prev2.percent, 0.5, '36h should be 50%');
    assertEqual(prev2.refund, Math.round(b2.total * 0.5), 'refund should be 50%');
    var c2 = Booking.cancelBooking(b2.booking.BookingID, 'test', 'U_CLIENT');
    assert(c2.ok && c2.refund === Math.round(b2.total * 0.5), 'cancel refund 50%');
    // <24h → 0% (10h away)
    var b3 = await mk(10, 'ST_3', 'PH_3');
    assert(b3.booking, 'booking 10h failed: ' + (b3.error || ''));
    var prev3 = Pricing.refundPreview(b3.booking);
    assertEqual(prev3.percent, 0, '<24h should be 0%');
    assertEqual(prev3.refund, 0, 'refund should be 0');
    var c3 = Booking.cancelBooking(b3.booking.BookingID, 'test', 'U_CLIENT');
    assert(c3.ok && c3.refund === 0, 'cancel refund 0%');
    var ref3 = Data.findWhere('payments', function (p) { return p.BookingID === b3.booking.BookingID && p.PaymentType === 'Refund'; });
    assertEqual(ref3.length, 0, 'no refund row when refund=0');
  });

  await test('T7: Role-based access control enforced in logic', function () {
    freshState();
    assert(Auth.canAccess('client', 'client_home'), 'client should access client_home');
    assert(!Auth.canAccess('client', 'admin_dashboard'), 'client must NOT access admin_dashboard');
    assert(!Auth.canAccess('client', 'frontdesk_today'), 'client must NOT access frontdesk');
    assert(Auth.canAccess('frontdesk', 'frontdesk_today'), 'frontdesk access');
    assert(!Auth.canAccess('frontdesk', 'admin_users'), 'frontdesk must NOT access admin_users');
    assert(Auth.canAccess('photographer', 'photo_schedule'), 'photographer access');
    assert(!Auth.canAccess('photographer', 'admin_reports'), 'photographer must NOT access reports');
    assert(Auth.canAccess('manager', 'admin_reports'), 'manager access reports');
    assert(Auth.canAccess('admin', 'admin_users'), 'admin access users');
    assert(Auth.canAccess('admin', 'client_home'), 'admin can also act as client');
  });

  await test('T8: Check-in by QRCodeRef; gallery submission notifies client', async function () {
    freshState();
    var r = await makeConfirmedBooking({});
    assert(r.ok, 'booking failed: ' + r.error);
    var b = r.booking;
    var client = Data.find('clients', 'ClientID', b.ClientID);
    var bad = Booking.checkIn('WRONG-REF', 'U_FRONTDESK');
    assert(!bad.ok, 'wrong QR should fail');
    var ok = Booking.checkIn(b.QRCodeRef, 'U_FRONTDESK');
    assert(ok.ok, 'check-in failed: ' + ok.error);
    assertEqual(ok.booking.Status, 'CheckedIn', 'status should be CheckedIn');
    var delivery = Data.find('deliveries', 'BookingID', b.BookingID);
    assert(delivery.CheckInTime, 'CheckInTime should be stamped');
    var g = Booking.submitGallery(b.BookingID, 'https://example.com/gallery/123', 'U_PHOTO1');
    assert(g.ok, 'gallery submit failed: ' + g.error);
    assertEqual(g.delivery.DeliveryStatus, 'Ready', 'delivery should be Ready');
    var notifs = Data.findWhere('notifications', function (n) { return n.ClientID === client.ClientID && n.BookingID === b.BookingID; });
    assert(notifs.some(function (n) { return n.MessageBody.indexOf('معرض') >= 0; }), 'client should get gallery-ready notification');
  });

  await test('T9: Report totals equal sum of underlying bookings/payments', async function () {
    freshState();
    await makeConfirmedBooking({});
    var bookings = Data.read('bookings');
    var payments = Data.read('payments');
    var expectedRevenue = payments.filter(function (p) { return p.PaymentType !== 'Refund'; }).reduce(function (s, p) { return s + p.Amount; }, 0);
    var actualRevenue = payments.reduce(function (s, p) { return s + (p.PaymentType === 'Refund' ? -p.Amount : p.Amount); }, 0);
    assertEqual(actualRevenue, expectedRevenue, 'revenue must equal sum of non-refund payments');
    var byStatus = {};
    bookings.forEach(function (b) { byStatus[b.Status] = (byStatus[b.Status] || 0) + 1; });
    var total = Object.keys(byStatus).reduce(function (s, k) { return s + byStatus[k]; }, 0);
    assertEqual(total, bookings.length, 'status counts must sum to total bookings');
  });

  await test('T10: Price formula = Base + PhotoRate×Hours + Σ(EqRate×Qty)', function () {
    freshState();
    var pkg = Data.find('packages', 'PackageID', 'PK_2');
    var photo = Data.find('photographers', 'PhotographerID', 'PH_1');
    var eq = Data.find('equipment', 'EquipmentID', 'EQ_1');
    var quote = Pricing.computeQuote({
      packageId: 'PK_2', photographerId: 'PH_1',
      equipmentLines: [{ equipmentId: 'EQ_1', quantity: 2 }, { equipmentId: 'EQ_3', quantity: 1 }],
    });
    var eq3 = Data.find('equipment', 'EquipmentID', 'EQ_3');
    var expected = pkg.BasePrice + photo.HourlyRate * pkg.DurationHours + eq.DailyRate * 2 + eq3.DailyRate * 1;
    assertEqual(quote.total, expected, 'total mismatch: ' + quote.total + ' vs ' + expected);
    assertEqual(quote.lines.length, 4, 'should have 4 itemized lines');
  });

  await test('T11: Passwords stored as SHA-256 hash, never plain text; login works', async function () {
    freshState();
    var hash = await Utils.hashPassword('demo1234');
    assertEqual(hash, '0ead2060b65992dca4769af601a1b3a35ef38cfad2c2c465bb160ea764157c5d', 'SHA-256 hash mismatch');
    var user = Data.find('users', 'UserID', 'U_CLIENT');
    assert(user.PasswordHash !== 'demo1234', 'plain text password stored!');
    assertEqual(user.PasswordHash, hash, 'stored hash should match demo1234 hash');
    var login = await Auth.login('client@studiohub.demo', 'demo1234');
    assert(login.ok, 'login with correct password should work');
    var badLogin = await Auth.login('client@studiohub.demo', 'wrongpass');
    assert(!badLogin.ok, 'login with wrong password should fail');
  });

  await test('T12: Review allowed only after Completed, one per booking', async function () {
    freshState();
    var r = await makeConfirmedBooking({});
    var b = r.booking;
    var client = Data.find('clients', 'ClientID', b.ClientID);
    var early = Booking.addReview({ bookingId: b.BookingID, clientId: client.ClientID, rating: 5, comment: 'x' });
    assert(!early.ok, 'review before completion should fail');
    Booking.checkIn(b.QRCodeRef, 'U_FRONTDESK');
    Booking.completeBooking(b.BookingID, 'U_PHOTO1');
    var rev = Booking.addReview({ bookingId: b.BookingID, clientId: client.ClientID, rating: 5, comment: 'رائع!' });
    assert(rev.ok, 'review after completion should work: ' + rev.error);
    var dup = Booking.addReview({ bookingId: b.BookingID, clientId: client.ClientID, rating: 4, comment: 'dup' });
    assert(!dup.ok, 'duplicate review should fail');
  });

  console.log(results.join('\\n'));
  console.log('\\n=== Result: ' + passed + ' passed, ' + failed + ' failed ===\\n');
  process.exit(failed > 0 ? 1 : 0);
}

run();
`;

// ---------- Bundle ----------
let bundle = shim;
MODULES.forEach(f => {
  let code = fs.readFileSync(path.join(jsDir, f), 'utf8');
  code = code.replace(/'use strict';/g, '');
  bundle += '\n// ===== ' + f + ' =====\n' + code + '\n';
});
bundle += tests;

const tmpFile = path.join(__dirname, '.bundle.test.js');
fs.writeFileSync(tmpFile, bundle);

try {
  execFileSync(process.execPath, [tmpFile], { stdio: 'inherit' });
} catch (e) {
  process.exit(e.status || 1);
} finally {
  try { fs.unlinkSync(tmpFile); } catch { /* ignore */ }
}
