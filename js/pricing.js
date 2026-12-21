/* ============ StudioHub Shared Pricing ============
   ALL money calculations go through this single module.
   Never duplicate price logic per screen. */
'use strict';

const Pricing = (() => {
  /**
   * TotalAmount = Package.BasePrice
   *             + Photographer.HourlyRate × Package.DurationHours
   *             + Σ (Equipment.DailyRate × Quantity)
   */
  function computeQuote({ packageId, photographerId, equipmentLines }) {
    const pkg = Data.find('packages', 'PackageID', packageId);
    const photo = Data.find('photographers', 'PhotographerID', photographerId);
    if (!pkg) throw new Error('الباقة غير موجودة');
    if (!photo) throw new Error('المصور غير موجود');

    const lines = [];
    const basePrice = pkg.BasePrice;
    const photoFee = photo.HourlyRate * pkg.DurationHours;

    lines.push({ label: `الباقة: ${pkg.PackageName} (الأساسي)`, amount: basePrice });
    lines.push({
      label: `أتعاب المصور: ${Utils.formatMoneyText(photo.HourlyRate)} × ${pkg.DurationHours} ساعة`,
      amount: photoFee,
    });

    let equipmentTotal = 0;
    (equipmentLines || []).forEach(line => {
      const eq = Data.find('equipment', 'EquipmentID', line.equipmentId);
      if (!eq) return;
      const qty = Math.max(0, Number(line.quantity) || 0);
      if (qty === 0) return;
      const fee = eq.DailyRate * qty;
      equipmentTotal += fee;
      lines.push({ label: `${eq.ItemName} × ${qty}`, amount: fee });
    });

    const total = basePrice + photoFee + equipmentTotal;
    return { lines, basePrice, photoFee, equipmentTotal, total, durationHours: pkg.DurationHours };
  }

  /** Minimum deposit required to confirm: 30% of total */
  function minDeposit(total) {
    return Math.ceil(total * 0.30);
  }

  /** Sum of payments of a given type for a booking */
  function paidAmount(bookingId, type) {
    return Data.findWhere('payments', p => p.BookingID === bookingId && (!type || p.PaymentType === type))
      .reduce((sum, p) => sum + p.Amount, 0);
  }

  function totalPaid(bookingId) {
    // deposits + balances minus refunds
    const payments = Data.findWhere('payments', p => p.BookingID === bookingId);
    return payments.reduce((sum, p) => sum + (p.PaymentType === 'Refund' ? -p.Amount : p.Amount), 0);
  }

  /**
   * Cancellation refund policy, computed from hours remaining before session start,
   * applied to amounts actually paid (excluding refunds already issued).
   * >= 48h = 100%, 24–48h = 50%, < 24h = 0%
   */
  function refundPreview(booking) {
    const hoursLeft = Utils.hoursUntil(booking.SessionDate, booking.StartTime);
    let percent;
    if (hoursLeft >= 48) percent = 1.0;
    else if (hoursLeft >= 24) percent = 0.5;
    else percent = 0;
    const paid = totalPaid(booking.BookingID);
    const refund = Math.round(paid * percent);
    return { hoursLeft, percent, paid, refund };
  }

  return { computeQuote, minDeposit, paidAmount, totalPaid, refundPreview };
})();
