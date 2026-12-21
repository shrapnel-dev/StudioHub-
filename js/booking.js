/* ============ StudioHub Booking Business Logic ============
   Core rules: conflict checks, 15-min holds, deposit confirmation,
   QR generation, check-in, cancellation refunds, status lifecycle. */
'use strict';

const Booking = (() => {
  const HOLD_MINUTES = 15;

  // ---------- Conflict detection ----------
  // Overlap = same date AND intersecting time ranges. Back-to-back allowed.
  function findConflicts({ studioId, photographerId, sessionDate, startTime, endTime, excludeBookingId, equipmentLines }) {
    const conflicts = [];
    const active = Data.findWhere('bookings', b =>
      b.SessionDate === sessionDate &&
      (b.Status === 'Pending' || b.Status === 'Confirmed' || b.Status === 'CheckedIn') &&
      b.BookingID !== excludeBookingId
    );

    // First, auto-expire any pending holds that are past due
    active.filter(b => b.Status === 'Pending').forEach(b => expireHoldIfNeeded(b));

    const live = Data.findWhere('bookings', b =>
      b.SessionDate === sessionDate &&
      (b.Status === 'Confirmed' || b.Status === 'CheckedIn' ||
        (b.Status === 'Pending' && b.HoldExpiresAt && new Date(b.HoldExpiresAt).getTime() > Date.now())) &&
      b.BookingID !== excludeBookingId
    );

    live.forEach(b => {
      const overlaps = Utils.timeRangeOverlaps(startTime, endTime, b.StartTime, b.EndTime);
      if (!overlaps) return;
      if (studioId && b.StudioID === studioId) {
        conflicts.push({ type: 'studio', booking: b, message: `الاستوديو محجوز في هذا الوقت (حجز ${b.QRCodeRef})` });
      }
      if (photographerId && b.PhotographerID === photographerId) {
        conflicts.push({ type: 'photographer', booking: b, message: `المصور مرتبط بحجز آخر في هذا الوقت (حجز ${b.QRCodeRef})` });
      }
    });

    // Equipment quantity check across overlapping bookings
    if (equipmentLines && equipmentLines.length) {
      const eqQtyRequested = {};
      equipmentLines.forEach(l => { eqQtyRequested[l.equipmentId] = (eqQtyRequested[l.equipmentId] || 0) + Number(l.quantity || 0); });

      Object.keys(eqQtyRequested).forEach(eqId => {
        const eq = Data.find('equipment', 'EquipmentID', eqId);
        if (!eq) return;
        let reserved = 0;
        live.forEach(b => {
          if (!Utils.timeRangeOverlaps(startTime, endTime, b.StartTime, b.EndTime)) return;
          Data.findWhere('bookingEquipment', be => be.BookingID === b.BookingID && be.EquipmentID === eqId)
            .forEach(be => { reserved += be.Quantity; });
        });
        const totalNeeded = reserved + eqQtyRequested[eqId];
        if (totalNeeded > eq.TotalQty) {
          conflicts.push({
            type: 'equipment',
            message: `الكمية المطلوبة من "${eq.ItemName}" تتجاوز المتوفر. المتاح: ${eq.TotalQty - reserved} من ${eq.TotalQty}`,
          });
        }
      });
    }

    return conflicts;
  }

  // ---------- Hold expiration ----------
  function expireHoldIfNeeded(booking) {
    if (booking.Status !== 'Pending') return booking;
    if (!booking.HoldExpiresAt) return booking;
    if (new Date(booking.HoldExpiresAt).getTime() > Date.now()) return booking;
    // expire
    Data.update('bookings', 'BookingID', booking.BookingID, {
      Status: 'Cancelled',
      CancelReason: 'انتهت مهلة الحجز',
    });
    Data.audit(booking.CreatedBy || 'system', 'HOLD_EXPIRED', 'BOOKING', booking.BookingID);
    Data.notify(booking.ClientID, booking.BookingID, 'انتهت مهلة الحجز وتم تحرير الموعد. يمكنك إنشاء حجز جديد.');
    return Data.find('bookings', 'BookingID', booking.BookingID);
  }

  /** Expire all pending holds across the system (call on app load / periodically) */
  function expireAllHolds() {
    Data.findWhere('bookings', b => b.Status === 'Pending').forEach(expireHoldIfNeeded);
  }

  // ---------- Create booking (Pending + 15-min hold) ----------
  function createBooking({ clientId, studioId, packageId, photographerId, sessionDate, startTime, endTime, equipmentLines, createdBy }) {
    // validate studio & photographer status
    const studio = Data.find('studios', 'StudioID', studioId);
    if (!studio) return { ok: false, error: 'الاستوديو غير موجود' };
    if (studio.Status !== 'Available') return { ok: false, error: 'الاستوديو غير متاح حالياً (تحت الصيانة)' };
    const photo = Data.find('photographers', 'PhotographerID', photographerId);
    if (!photo) return { ok: false, error: 'المصور غير موجود' };

    // photographer availability: must have a schedule covering the time
    const schedules = Data.findWhere('schedules', s =>
      s.PhotographerID === photographerId && s.WorkDate === sessionDate && s.IsAvailable
    );
    const covered = schedules.some(s =>
      Utils.timeToMinutes(s.StartTime) <= Utils.timeToMinutes(startTime) &&
      Utils.timeToMinutes(s.EndTime) >= Utils.timeToMinutes(endTime)
    );
    if (!covered) return { ok: false, error: 'المصور غير متاح في هذا الوقت حسب جدوله' };

    // conflict check
    const conflicts = findConflicts({ studioId, photographerId, sessionDate, startTime, endTime, equipmentLines });
    if (conflicts.length) return { ok: false, error: conflicts[0].message, conflicts };

    // price
    const quote = Pricing.computeQuote({ packageId, photographerId, equipmentLines });

    const holdExpiresAt = new Date(Date.now() + HOLD_MINUTES * 60 * 1000).toISOString();
    const booking = Data.insert('bookings', {
      BookingID: Utils.genId('BK'),
      ClientID: clientId,
      StudioID: studioId,
      PackageID: packageId,
      PhotographerID: photographerId,
      SessionDate: sessionDate,
      StartTime: startTime,
      EndTime: endTime,
      TotalAmount: quote.total,
      Status: 'Pending',
      QRCodeRef: '',
      HoldExpiresAt: holdExpiresAt,
      CancelReason: '',
      CreatedAt: new Date().toISOString(),
      CreatedBy: createdBy || '',
      IsSample: false,
    });

    // booking equipment lines
    (equipmentLines || []).forEach(l => {
      if (Number(l.quantity) <= 0) return;
      const eq = Data.find('equipment', 'EquipmentID', l.equipmentId);
      Data.insert('bookingEquipment', {
        BookingEquipID: Utils.genId('BE'),
        BookingID: booking.BookingID,
        EquipmentID: l.equipmentId,
        Quantity: Number(l.quantity),
        RentalFee: eq.DailyRate * Number(l.quantity),
      });
    });

    // session delivery placeholder (1:1)
    Data.insert('deliveries', {
      DeliveryID: Utils.genId('DL'),
      BookingID: booking.BookingID,
      CheckInTime: null,
      SessionNotes: '',
      GalleryURL: '',
      DeliveryStatus: 'Editing',
    });

    Data.audit(createdBy || 'system', 'BOOKING_CREATED', 'BOOKING', booking.BookingID);
    Data.notify(clientId, booking.BookingID,
      `تم حجز موعدك مؤقتاً. أكمل الدفع خلال 15 دقيقة لتأكيد الحجز. مرجع الحجز: ${booking.BookingID}`);

    return { ok: true, booking, quote };
  }

  // ---------- Deposit & confirmation ----------
  function recordPayment({ bookingId, paymentType, method, amount, recordedBy }) {
    const booking = Data.find('bookings', 'BookingID', bookingId);
    if (!booking) return { ok: false, error: 'الحجز غير موجود' };
    if (amount <= 0) return { ok: false, error: 'المبلغ يجب أن يكون أكبر من صفر' };

    const receiptNo = Utils.genCode('RCP', 6);
    const payment = Data.insert('payments', {
      PaymentID: Utils.genId('PAY'),
      BookingID: bookingId,
      PaymentType: paymentType,
      Method: method,
      Amount: Math.round(amount),
      ReceiptNo: receiptNo,
      PaidAt: new Date().toISOString(),
      RecordedBy: recordedBy || '',
    });
    Data.audit(recordedBy || 'system', 'PAYMENT_RECORDED', 'PAYMENT', payment.PaymentID);
    return { ok: true, payment };
  }

  function confirmBooking(bookingId, confirmedBy) {
    let booking = Data.find('bookings', 'BookingID', bookingId);
    if (!booking) return { ok: false, error: 'الحجز غير موجود' };
    booking = expireHoldIfNeeded(booking);
    if (booking.Status === 'Cancelled') return { ok: false, error: 'انتهت مهلة الحجز. أنشئ حجزاً جديداً.' };
    if (booking.Status !== 'Pending') return { ok: false, error: 'الحجز غير في حالة انتظار' };

    const depositPaid = Pricing.paidAmount(bookingId, 'Deposit');
    const required = Pricing.minDeposit(booking.TotalAmount);
    if (depositPaid < required) {
      return {
        ok: false,
        error: `الدفع المقدم أقل من 30%. المطلوب ${Utils.formatMoneyText(required)} والموجود ${Utils.formatMoneyText(depositPaid)}`,
      };
    }

    // final conflict re-check before confirming
    const conflicts = findConflicts({
      studioId: booking.StudioID, photographerId: booking.PhotographerID,
      sessionDate: booking.SessionDate, startTime: booking.StartTime, endTime: booking.EndTime,
      excludeBookingId: bookingId,
    });
    if (conflicts.length) return { ok: false, error: conflicts[0].message, conflicts };

    const qrRef = Utils.genCode('SH', 10);
    Data.update('bookings', 'BookingID', bookingId, {
      Status: 'Confirmed',
      QRCodeRef: qrRef,
      HoldExpiresAt: null,
    });
    Data.audit(confirmedBy || 'system', 'BOOKING_CONFIRMED', 'BOOKING', bookingId);
    Data.notify(booking.ClientID, bookingId, `تم تأكيد حجزك! رمز الدخول: ${qrRef}. نراك في موعدك.`);
    return { ok: true, booking: Data.find('bookings', 'BookingID', bookingId) };
  }

  // ---------- Check-in ----------
  function checkIn(qrCodeRef, checkedBy) {
    const booking = Data.findWhere('bookings', b => b.QRCodeRef === qrCodeRef.trim())[0];
    if (!booking) return { ok: false, error: 'لم يتم العثور على حجز بهذا الرمز' };
    if (booking.Status !== 'Confirmed') {
      return { ok: false, error: `الحجز ليس في حالة مؤكد (الحالة: ${Utils.BOOKING_STATUS[booking.Status]?.ar || booking.Status})` };
    }
    Data.update('bookings', 'BookingID', booking.BookingID, { Status: 'CheckedIn' });
    Data.update('deliveries', 'BookingID', booking.BookingID, { CheckInTime: new Date().toISOString() });
    Data.audit(checkedBy || 'system', 'CHECK_IN', 'BOOKING', booking.BookingID);
    Data.notify(booking.ClientID, booking.BookingID, 'تم تسجيل حضورك. نتمنى لك جلسة موفقة!');
    return { ok: true, booking: Data.find('bookings', 'BookingID', booking.BookingID) };
  }

  // ---------- Complete ----------
  function completeBooking(bookingId, by) {
    const booking = Data.find('bookings', 'BookingID', bookingId);
    if (!booking) return { ok: false, error: 'الحجز غير موجود' };
    if (booking.Status !== 'CheckedIn') return { ok: false, error: 'يجب تسجيل الحضور أولاً' };
    Data.update('bookings', 'BookingID', bookingId, { Status: 'Completed' });
    Data.audit(by || 'system', 'BOOKING_COMPLETED', 'BOOKING', bookingId);
    return { ok: true };
  }

  // ---------- Cancellation ----------
  function cancelBooking(bookingId, reason, by) {
    let booking = Data.find('bookings', 'BookingID', bookingId);
    if (!booking) return { ok: false, error: 'الحجز غير موجود' };
    booking = expireHoldIfNeeded(booking);
    if (booking.Status === 'Cancelled') return { ok: false, error: 'الحجز ملغي مسبقاً' };
    if (booking.Status === 'Completed') return { ok: false, error: 'لا يمكن إلغاء حجز مكتمل' };

    const preview = Pricing.refundPreview(booking);
    Data.update('bookings', 'BookingID', bookingId, {
      Status: 'Cancelled',
      CancelReason: reason || 'إلغاء من قبل العميل',
      HoldExpiresAt: null,
    });

    let refundPayment = null;
    if (preview.refund > 0) {
      const rp = Data.insert('payments', {
        PaymentID: Utils.genId('PAY'),
        BookingID: bookingId,
        PaymentType: 'Refund',
        Method: 'Cash',
        Amount: preview.refund,
        ReceiptNo: Utils.genCode('RFP', 6),
        PaidAt: new Date().toISOString(),
        RecordedBy: by || '',
      });
      refundPayment = rp;
      Data.notify(booking.ClientID, bookingId, `تم إلغاء حجزك وتم إصدار استرداد بمبلغ ${Utils.formatMoneyText(preview.refund)}.`);
    } else {
      Data.notify(booking.ClientID, bookingId, 'تم إلغاء حجزك. لا يوجد مبلغ مسترد حسب سياسة الإلغاء.');
    }
    Data.audit(by || 'system', 'BOOKING_CANCELLED', 'BOOKING', bookingId);
    return { ok: true, refund: preview.refund, refundPayment };
  }

  // ---------- Delivery / gallery ----------
  function saveSessionNotes(bookingId, notes, by) {
    Data.update('deliveries', 'BookingID', bookingId, { SessionNotes: notes });
    Data.audit(by || 'system', 'SESSION_NOTES_SAVED', 'SESSION_DELIVERY', bookingId);
  }

  function submitGallery(bookingId, galleryUrl, by) {
    const delivery = Data.find('deliveries', 'BookingID', bookingId);
    if (!delivery) return { ok: false, error: 'تسليم الجلسة غير موجود' };
    const booking = Data.find('bookings', 'BookingID', bookingId);
    let newStatus;
    if (delivery.DeliveryStatus === 'Editing') newStatus = 'Ready';
    else if (delivery.DeliveryStatus === 'Ready') newStatus = 'Delivered';
    else return { ok: false, error: 'تم تسليم المعرض مسبقاً' };
    Data.update('deliveries', 'BookingID', bookingId, { GalleryURL: galleryUrl, DeliveryStatus: newStatus });
    Data.audit(by || 'system', 'GALLERY_SUBMITTED', 'SESSION_DELIVERY', bookingId);
    if (newStatus === 'Ready') {
      Data.notify(booking.ClientID, bookingId, 'معرض صور جلستك أصبح جاهزاً! يمكنك مشاهدته من حسابك.');
    }
    return { ok: true, delivery: Data.find('deliveries', 'BookingID', bookingId) };
  }

  // ---------- Review ----------
  function addReview({ bookingId, clientId, rating, comment }) {
    const booking = Data.find('bookings', 'BookingID', bookingId);
    if (!booking) return { ok: false, error: 'الحجز غير موجود' };
    if (booking.Status !== 'Completed') return { ok: false, error: 'يمكن التقييم بعد إكمال الحجز فقط' };
    if (booking.ClientID !== clientId) return { ok: false, error: 'غير مصرح' };
    const existing = Data.findWhere('reviews', r => r.BookingID === bookingId);
    if (existing.length) return { ok: false, error: 'تم تقييم هذا الحجز مسبقاً' };
    if (rating < 1 || rating > 5) return { ok: false, error: 'التقييم يجب أن يكون بين 1 و5' };
    const review = Data.insert('reviews', {
      ReviewID: Utils.genId('RV'),
      BookingID: bookingId,
      ClientID: clientId,
      Rating: Number(rating),
      Comment: comment || '',
      CreatedAt: new Date().toISOString(),
    });
    Data.audit(clientId, 'REVIEW_ADDED', 'REVIEW', review.ReviewID);
    return { ok: true, review };
  }

  // ---------- Queries ----------
  function getBookingDetails(bookingId) {
    const booking = Data.find('bookings', 'BookingID', bookingId);
    if (!booking) return null;
    const client = Data.find('clients', 'ClientID', booking.ClientID);
    const studio = Data.find('studios', 'StudioID', booking.StudioID);
    const pkg = Data.find('packages', 'PackageID', booking.PackageID);
    const photographer = Data.find('photographers', 'PhotographerID', booking.PhotographerID);
    const equipment = Data.findWhere('bookingEquipment', be => be.BookingID === bookingId)
      .map(be => ({ ...be, equipment: Data.find('equipment', 'EquipmentID', be.EquipmentID) }));
    const payments = Data.findWhere('payments', p => p.BookingID === bookingId);
    const delivery = Data.find('deliveries', 'BookingID', bookingId);
    const review = Data.findWhere('reviews', r => r.BookingID === bookingId)[0] || null;
    return { booking, client, studio, pkg, photographer, equipment, payments, delivery, review };
  }

  return {
    HOLD_MINUTES,
    findConflicts, expireHoldIfNeeded, expireAllHolds,
    createBooking, recordPayment, confirmBooking,
    checkIn, completeBooking, cancelBooking,
    saveSessionNotes, submitGallery, addReview,
    getBookingDetails,
  };
})();
