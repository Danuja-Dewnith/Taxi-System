(function () {
    'use strict';

    // ----- Slide-out menu -----
    var drawer = document.querySelector('[data-drawer]');
    var backdrop = document.querySelector('[data-backdrop]');
    var opener = document.querySelector('[data-menu]');

    function setMenu(open) {
        if (!drawer) return;
        drawer.classList.toggle('open', open);
        drawer.setAttribute('aria-hidden', open ? 'false' : 'true');
        if (backdrop) backdrop.hidden = !open;
        if (opener) opener.setAttribute('aria-expanded', open ? 'true' : 'false');
        document.body.style.overflow = open ? 'hidden' : '';
    }
    if (opener) opener.addEventListener('click', function () { setMenu(true); });
    if (backdrop) backdrop.addEventListener('click', function () { setMenu(false); });
    var closer = document.querySelector('[data-menu-close]');
    if (closer) closer.addEventListener('click', function () { setMenu(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setMenu(false); });

    // ----- Search / date / status filtering on history lists -----
    var list = document.querySelector('[data-list]');
    if (list) {
        var search = list.querySelector('[data-search]');
        var date = list.querySelector('[data-date]');
        var status = list.querySelector('[data-status]');
        var items = Array.prototype.slice.call(list.querySelectorAll('[data-item]'));
        var empty = list.querySelector('[data-empty]');

        var apply = function () {
            var q = (search ? search.value : '').trim().toLowerCase();
            var range = date && date.value ? date.value.split('|') : null;
            var st = status ? status.value : '';
            var shown = 0;
            items.forEach(function (el) {
                var ok = true;
                if (q && (el.dataset.text || '').toLowerCase().indexOf(q) === -1) ok = false;
                if (ok && st && el.dataset.state !== st) ok = false;
                if (ok && range && (el.dataset.when < range[0] || el.dataset.when > range[1])) ok = false;
                el.hidden = !ok;
                if (ok) shown++;
            });
            if (empty) empty.hidden = shown !== 0;
        };
        [search, date, status].forEach(function (el) {
            if (el) { el.addEventListener('input', apply); el.addEventListener('change', apply); }
        });
        apply();
    }

    // ----- Placeholder links (pages not built yet) -----
    document.querySelectorAll('[data-soon]').forEach(function (a) {
        a.addEventListener('click', function (e) { e.preventDefault(); });
    });

    // ----- Local preference toggles (profile) -----
    document.querySelectorAll('[data-pref]').forEach(function (box) {
        var key = 'metergo_pref_' + box.dataset.pref;
        try {
            var saved = localStorage.getItem(key);
            if (saved !== null) box.checked = saved === '1';
        } catch (e) { /* storage unavailable */ }
        box.addEventListener('change', function () {
            try { localStorage.setItem(key, box.checked ? '1' : '0'); } catch (e) { /* ignore */ }
        });
    });
})();
