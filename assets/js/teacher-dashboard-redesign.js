/* ==========================================================
   TEACHER DASHBOARD REDESIGN — live clock only.
   dashboard.js is untouched; this file is purely additive.
   ========================================================== */

document.addEventListener('DOMContentLoaded', function () {
    const clockEl = document.getElementById('tdLiveClock');
    if (!clockEl) return;

    function tick() {
        const now = new Date();
        let hours = now.getHours();
        const minutes = now.getMinutes().toString().padStart(2, '0');
        const ampm = hours < 12 ? 'صباحاً' : 'مساءً';
        hours = hours % 12;
        if (hours === 0) hours = 12;
        clockEl.textContent = hours.toString().padStart(2, '0') + ':' + minutes + ' ' + ampm;
    }

    tick();
    setInterval(tick, 1000 * 30); // refresh every 30s, no need for per-second precision
});