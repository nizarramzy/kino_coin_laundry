// Skrip halaman beranda (index.php) untuk jam real-time, status shift, dan efek kursor
(function () {
    var root = document.getElementById('lpRoot');
    if (!root) return;

    var clock = document.getElementById('lpClock');
    var dateEl = document.getElementById('lpDate');
    var shiftEl = document.getElementById('lpShift');

    // Tentukan label shift aktif di beranda berdasarkan jam perangkat pengguna
    function shiftFor(hour) {
        if (hour >= 6 && hour < 12) return 'Shift Pagi';
        if (hour >= 12 && hour < 18) return 'Shift Siang';
        if (hour >= 18) return 'Shift Malam';
        return 'Shift Midnight';
    }
    // Perbarui jam, tanggal lokal, dan teks shift pada elemen #lpClock, #lpDate, dan #lpShift di index.php
    function tick() {
        if (!clock) return;
        var now = new Date();
        clock.textContent = String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0');
        if (dateEl) {
            dateEl.textContent = now.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
        }
        if (shiftEl) {
            var span = shiftEl.querySelector('span');
            if (span) span.textContent = shiftFor(now.getHours()) + ' berjalan sekarang';
        }
    }
    tick();
    setInterval(tick, 15000);

    var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var fine = window.matchMedia('(pointer: fine)').matches;

    // Aktifkan efek sorot cahaya mengikuti kursor di latar #lpRoot pada index.php
    if (fine && !reduce) {
        root.addEventListener('mousemove', function (e) {
            var r = root.getBoundingClientRect();
            root.style.setProperty('--mx', ((e.clientX - r.left) / r.width * 100).toFixed(2) + '%');
            root.style.setProperty('--my', ((e.clientY - r.top) / r.height * 100).toFixed(2) + '%');
        });
    }

    // Aktifkan efek miring 3D pada kartu #lpCard di index.php saat kursor bergerak di atasnya
    var card = document.getElementById('lpCard');
    if (card && fine && !reduce) {
        var wrap = card.parentElement;
        wrap.addEventListener('mousemove', function (e) {
            var r = wrap.getBoundingClientRect();
            var px = (e.clientX - r.left) / r.width - 0.5;
            var py = (e.clientY - r.top) / r.height - 0.5;
            card.style.transform = 'rotateX(' + (-py * 5).toFixed(2) + 'deg) rotateY(' + (px * 6).toFixed(2) + 'deg)';
        });
        wrap.addEventListener('mouseleave', function () {
            card.style.transform = 'rotateX(0deg) rotateY(0deg)';
        });
    }
})();
