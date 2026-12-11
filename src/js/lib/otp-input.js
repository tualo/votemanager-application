/*
 * Sechs-Boxen-Eingabe für den Bestätigungscode (OTP) des Kandidatenportals.
 * Auto-Weiterschaltung, Backspace-, Pfeiltasten- und Einfüge-Unterstützung
 * (Muster: we.inc "Six Box OTP Input With Auto Advance and Paste").
 *
 * Wird als externe Datei ausgeliefert (CSP: keine Inline-Skripte) über
 * /tualocms/page/vm-application/otp-input.js (siehe Routes/Js.php).
 * Der zusammengesetzte Code wird im versteckten Feld "pin" übertragen.
 */
(function () {
    function init() {
        var form = document.querySelector('.otp-form');
        if (!form) return;
        var boxes = [].slice.call(form.querySelectorAll('.otp-digit'));
        var btn = form.querySelector('.otp-submit');
        var hidden = form.querySelector('input[name=pin]');
        var live = form.querySelector('[aria-live]');
        var N = boxes.length;
        if (!N || !btn || !hidden) return;
        var submitLabel = btn.textContent;
        var oneDigit = form.getAttribute('data-one-digit');
        var remainingDigits = form.getAttribute('data-remaining-digits');
        var complete = form.getAttribute('data-complete');

        function focusAt(i) { boxes[Math.max(0, Math.min(N - 1, i))].focus(); }
        function sync() {
            var code = boxes.map(function (b) { return b.value; }).join('');
            boxes.forEach(function (b) { b.toggleAttribute('data-filled', !!b.value); });
            hidden.value = code;
            var left = N - code.length;
            btn.disabled = left > 0;
            var pendingLabel = left === 1 ? oneDigit : remainingDigits;
            btn.textContent = left && pendingLabel !== null
                ? pendingLabel.replace('%zahl%', left)
                : submitLabel;
            if (live && complete !== null) live.textContent = left ? '' : complete;
        }
        function fill(start, text) {
            text.split('').slice(0, N - start).forEach(function (c, k) { boxes[start + k].value = c; });
            focusAt(start + text.length);
            sync();
        }
        boxes.forEach(function (box, i) {
            box.addEventListener('input', function () {
                var only = box.value.replace(/\D/g, '');
                if (only.length > 1) return fill(i, only);
                box.value = only;
                if (only) focusAt(i + 1);
                sync();
            });
            box.addEventListener('keydown', function (e) {
                if (e.key === 'Backspace' && !box.value && i > 0) { e.preventDefault(); boxes[i - 1].value = ''; focusAt(i - 1); sync(); }
                else if (e.key === 'ArrowLeft') { e.preventDefault(); focusAt(i - 1); }
                else if (e.key === 'ArrowRight') { e.preventDefault(); focusAt(i + 1); }
            });
            box.addEventListener('paste', function (e) {
                e.preventDefault();
                fill(i, (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g, ''));
            });
            box.addEventListener('focus', function () { box.select(); });
        });
        sync();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
