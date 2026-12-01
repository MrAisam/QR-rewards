// Draws every QR on the admin grid in the browser (no server-side image library needed).
(function () {
    'use strict';

    if (typeof QRCode === 'undefined') {
        document.querySelectorAll('.qr-box').forEach(function (el) {
            el.textContent = 'QR library failed to load (check your internet connection).';
        });
        return;
    }

    document.querySelectorAll('.qr-box').forEach(function (el) {
        new QRCode(el, {
            text: el.dataset.url,
            width: 160,
            height: 160,
            colorDark: '#111111',
            colorLight: '#ffffff',
            correctLevel: QRCode.CorrectLevel.M
        });
    });

    document.querySelectorAll('.js-download').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var box = btn.closest('.qr-card').querySelector('.qr-box');
            var canvas = box.querySelector('canvas');
            if (!canvas) { return; }
            var a = document.createElement('a');
            a.href = canvas.toDataURL('image/png');
            a.download = (box.dataset.name || 'qr') + '.png';
            document.body.appendChild(a);
            a.click();
            a.remove();
        });
    });
})();
