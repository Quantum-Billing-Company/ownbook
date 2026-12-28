/*
 * Reaction picker on the Like button. With a mouse it opens on hover (CSS); with the
 * keyboard on focus (CSS). On a touch screen a long press opens it, and a short tap
 * still likes. Without JavaScript the Like button and keyboard picker keep working.
 * Uses event delegation, so posts added by infinite scroll work too.
 */
(function () {
    var timer = null;
    var pressed = null;
    var opened = false;

    function closeAll(except) {
        document.querySelectorAll('.react-wrap.open').forEach(function (w) {
            if (w !== except) w.classList.remove('open');
        });
    }

    document.addEventListener('touchstart', function (e) {
        var btn = e.target.closest && e.target.closest('.react-main');
        if (!btn) {
            if (!e.target.closest || !e.target.closest('.react-picker')) closeAll(null);
            return;
        }
        pressed = btn;
        opened = false;
        clearTimeout(timer);
        timer = setTimeout(function () {
            var wrap = btn.closest('.react-wrap');
            closeAll(wrap);
            wrap.classList.add('open');
            opened = true;
            if (navigator.vibrate) navigator.vibrate(10);
        }, 450);
    }, { passive: true });

    function cancel() { clearTimeout(timer); }
    document.addEventListener('touchmove', cancel, { passive: true });
    document.addEventListener('touchend', cancel, { passive: true });
    document.addEventListener('touchcancel', cancel, { passive: true });

    // The click that ends a long press only opens the picker; it does not like.
    document.addEventListener('click', function (e) {
        var btn = e.target.closest && e.target.closest('.react-main');
        if (btn && btn === pressed && opened) {
            e.preventDefault();
            opened = false;
            return;
        }
        if (!e.target.closest || !e.target.closest('.react-wrap')) closeAll(null);
    }, true);

    // No copy/select menu on a long press of the button.
    document.addEventListener('contextmenu', function (e) {
        if (e.target.closest && e.target.closest('.react-main')) e.preventDefault();
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeAll(null);
    });
})();
