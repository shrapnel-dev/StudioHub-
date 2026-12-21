/* Render scannable QR codes into canvases marked with data-qr */
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('canvas[data-qr]').forEach(function (canvas) {
    var text = canvas.getAttribute('data-qr');
    var size = parseInt(canvas.getAttribute('data-size') || '180', 10);
    if (typeof qrcode === 'function' && text) {
      var qr = qrcode(0, 'M');
      qr.addData(text);
      qr.make();
      var count = qr.getModuleCount();
      var ctx = canvas.getContext('2d');
      canvas.width = size; canvas.height = size;
      ctx.fillStyle = '#ffffff'; ctx.fillRect(0, 0, size, size);
      ctx.fillStyle = '#1a1a1a';
      var m = size / count;
      for (var row = 0; row < count; row++) {
        for (var col = 0; col < count; col++) {
          if (qr.isDark(row, col)) {
            ctx.fillRect(Math.round(col * m), Math.round(row * m), Math.ceil(m), Math.ceil(m));
          }
        }
      }
    }
  });
});
