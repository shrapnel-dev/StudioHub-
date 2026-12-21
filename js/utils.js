/* ============ StudioHub Utilities ============ */
'use strict';

const Utils = (() => {
  // ---------- Arabic date/time formatting ----------
  const AR_DATES = new Intl.DateTimeFormat('ar', { year: 'numeric', month: 'long', day: 'numeric' });
  const AR_DATES_SHORT = new Intl.DateTimeFormat('ar', { year: 'numeric', month: '2-digit', day: '2-digit' });
  const AR_TIME = new Intl.DateTimeFormat('ar', { hour: '2-digit', minute: '2-digit' });
  const AR_DATETIME = new Intl.DateTimeFormat('ar', { year: 'numeric', month: 'long', day: 'numeric', hour: '2-digit', minute: '2-digit' });
  const AR_WEEKDAY = new Intl.DateTimeFormat('ar', { weekday: 'long' });

  function formatDate(dateStr) {
    if (!dateStr) return '—';
    try { return AR_DATES.format(new Date(dateStr + (dateStr.length === 10 ? 'T00:00:00' : ''))); }
    catch { return dateStr; }
  }
  function formatDateShort(dateStr) {
    if (!dateStr) return '—';
    try { return AR_DATES_SHORT.format(new Date(dateStr + (dateStr.length === 10 ? 'T00:00:00' : ''))); }
    catch { return dateStr; }
  }
  function formatTime(timeStr) {
    if (!timeStr) return '—';
    try {
      const [h, m] = timeStr.split(':');
      const d = new Date(); d.setHours(+h, +m, 0, 0);
      return AR_TIME.format(d);
    } catch { return timeStr; }
  }
  function formatDateTime(isoStr) {
    if (!isoStr) return '—';
    try { return AR_DATETIME.format(new Date(isoStr)); } catch { return isoStr; }
  }
  function formatWeekday(dateStr) {
    if (!dateStr) return '—';
    try { return AR_WEEKDAY.format(new Date(dateStr + 'T00:00:00')); } catch { return dateStr; }
  }

  // ---------- Numbers & money ----------
  // Always render numbers LTR-safe inside RTL text
  function formatNumber(n) {
    if (n === null || n === undefined || isNaN(n)) return '—';
    return new Intl.NumberFormat('en-US').format(n);
  }
  function formatMoney(n, currency) {
    if (n === null || n === undefined || isNaN(n)) return '—';
    const cur = currency || Data.getSettings().currency || 'ر.ي';
    return `<span class="num" dir="ltr">${formatNumber(Math.round(n))}</span> ${cur}`;
  }
  function formatMoneyText(n, currency) {
    if (n === null || n === undefined || isNaN(n)) return '—';
    const cur = currency || (typeof Data !== 'undefined' ? Data.getSettings().currency : 'ر.ي') || 'ر.ي';
    return `${formatNumber(Math.round(n))} ${cur}`;
  }

  // ---------- Dates helpers ----------
  function todayStr() {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  }
  function addDays(dateStr, days) {
    const d = new Date(dateStr + 'T00:00:00');
    d.setDate(d.getDate() + days);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  }
  function timeToMinutes(t) {
    const [h, m] = t.split(':').map(Number);
    return h * 60 + m;
  }
  function minutesToTime(mins) {
    return `${String(Math.floor(mins / 60)).padStart(2, '0')}:${String(mins % 60).padStart(2, '0')}`;
  }
  function timeRangeOverlaps(startA, endA, startB, endB) {
    // back-to-back allowed: end == start is NOT overlap
    return timeToMinutes(startA) < timeToMinutes(endB) && timeToMinutes(startB) < timeToMinutes(endA);
  }
  function hoursUntil(dateStr, timeStr) {
    const target = new Date(dateStr + 'T' + timeStr + ':00');
    return (target.getTime() - Date.now()) / (1000 * 60 * 60);
  }

  // ---------- ID generation ----------
  function genId(prefix) {
    return prefix + '_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 8);
  }
  function genCode(prefix, len) {
    const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    let out = prefix + '-';
    for (let i = 0; i < (len || 8); i++) out += chars[Math.floor(Math.random() * chars.length)];
    return out;
  }

  // ---------- Password hashing (SHA-256 via SubtleCrypto) ----------
  async function hashPassword(password) {
    const data = new TextEncoder().encode(password);
    const hash = await crypto.subtle.digest('SHA-256', data);
    return Array.from(new Uint8Array(hash)).map(b => b.toString(16).padStart(2, '0')).join('');
  }

  // ---------- Escape HTML ----------
  function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
  }

  // ---------- Debounce ----------
  function debounce(fn, ms) {
    let t;
    return (...args) => { clearTimeout(t); t = setTimeout(() => fn(...args), ms); };
  }

  // ---------- Arabic status maps ----------
  const BOOKING_STATUS = {
    Pending: { ar: 'قيد الانتظار', cls: 'status-pending' },
    Confirmed: { ar: 'مؤكد', cls: 'status-confirmed' },
    CheckedIn: { ar: 'تم الحضور', cls: 'status-checkedin' },
    Completed: { ar: 'مكتمل', cls: 'status-completed' },
    Cancelled: { ar: 'ملغي', cls: 'status-cancelled' },
  };
  const DELIVERY_STATUS = {
    Editing: { ar: 'قيد التحرير', cls: 'badge-warning' },
    Ready: { ar: 'جاهز', cls: 'badge-success' },
    Delivered: { ar: 'تم التسليم', cls: 'badge-info' },
  };
  const ROLE_LABELS = {
    client: 'عميل',
    frontdesk: 'موظف استقبال',
    photographer: 'مصور',
    manager: 'مدير الاستوديو',
    admin: 'مدير النظام',
  };
  const PAYMENT_TYPE = { Deposit: 'دفعة مقدمة', Balance: 'الرصيد المتبقي', Refund: 'استرداد' };
  const PAYMENT_METHOD = { Card: 'بطاقة', Wallet: 'محفظة', Cash: 'نقداً' };
  const STUDIO_CATEGORY = { Portrait: 'بورتريه', Video: 'فيديو / كروما', Product: 'منتجات' };
  const EQUIPMENT_CATEGORY = { Lighting: 'إضاءة', Lens: 'عدسات', Backdrop: 'خلفيات' };

  function statusBadge(status) {
    const s = BOOKING_STATUS[status] || { ar: status, cls: 'badge-neutral' };
    return `<span class="badge ${s.cls}">${s.ar}</span>`;
  }
  function deliveryBadge(status) {
    const s = DELIVERY_STATUS[status] || { ar: status, cls: 'badge-neutral' };
    return `<span class="badge ${s.cls}">${s.ar}</span>`;
  }

  return {
    formatDate, formatDateShort, formatTime, formatDateTime, formatWeekday,
    formatNumber, formatMoney, formatMoneyText,
    todayStr, addDays, timeToMinutes, minutesToTime, timeRangeOverlaps, hoursUntil,
    genId, genCode, hashPassword, escapeHtml, debounce,
    BOOKING_STATUS, DELIVERY_STATUS, ROLE_LABELS, PAYMENT_TYPE, PAYMENT_METHOD,
    STUDIO_CATEGORY, EQUIPMENT_CATEGORY, statusBadge, deliveryBadge,
  };
})();

/* ---------- Toast notifications ---------- */
function toast(message, type = 'info', duration = 4500) {
  const icons = { success: '✓', error: '✕', warning: '⚠', info: 'ℹ' };
  const container = document.getElementById('toast-container');
  const el = document.createElement('div');
  el.className = `toast toast-${type}`;
  el.innerHTML = `
    <span class="toast-icon">${icons[type] || icons.info}</span>
    <span class="toast-message">${Utils.escapeHtml(message)}</span>
    <button class="toast-close" onclick="this.parentElement.remove()">×</button>`;
  container.appendChild(el);
  setTimeout(() => { el.style.opacity = '0'; el.style.transition = 'opacity 0.3s'; setTimeout(() => el.remove(), 300); }, duration);
}

/* ---------- Modal ---------- */
function openModal({ title, body, footer, size }) {
  closeModal();
  const overlay = document.createElement('div');
  overlay.className = 'modal-overlay';
  overlay.id = 'modal-overlay';
  overlay.innerHTML = `
    <div class="modal ${size === 'lg' ? 'modal-lg' : ''}" onclick="event.stopPropagation()">
      <div class="modal-header">
        <span class="modal-title">${title}</span>
        <button class="modal-close" onclick="closeModal()">×</button>
      </div>
      <div class="modal-body">${body}</div>
      ${footer ? `<div class="modal-footer">${footer}</div>` : ''}
    </div>`;
  overlay.addEventListener('click', closeModal);
  document.getElementById('modal-container').appendChild(overlay);
}
function closeModal() {
  const el = document.getElementById('modal-overlay');
  if (el) el.remove();
}
