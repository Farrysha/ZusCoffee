/* =====================================================================
   fulfilment.js - FR-04 / MF-03 / EI-03 Outlet & Fulfilment Selection
   Owner: Member 3 - Nurirzam Zeana Binti Muhammad Zamri (102885)

   Everything on fulfilment.html changes in place (rubric LU4):
     - Pickup / Delivery toggle shows or hides the address panel, greys out
       pickup-only outlets and changes the button text
     - outlet cards are rebuilt from api/outlets.php and REFRESHED EVERY
       60 SECONDS, so "Open / Closing soon / Closed" and the prep time are
       live without a reload
     - the filter box hides outlets as you type
     - postcode -> the Area list narrows to that postcode
     - Area -> distance -> delivery fee, free-delivery bar and ETA update
     - Confirm -> POST api/fulfilment.php; the server re-validates every
       field and recalculates the fee itself (the preview is never trusted)
     - after a successful Confirm a pop-up summarises the choice; with drinks
       in the cart it counts down 5 s and opens customer/checkout.php
       (the customer can stay instead)

   All server text is written with textContent (no innerHTML), so an
   outlet or area name cannot inject markup (XSS).
   ===================================================================== */
(function () {
    'use strict';

    var REFRESH_MS = 60000;

    var state = {
        outlets: [],
        cfg: null,                 // delivery constants from api/outlets.php
        mode: 'pickup',
        outletId: null,
        zones: {},                 // outletId -> [zones]  (cached per outlet)
        zoneId: null,
        cart: { count: 0, subtotalCents: 0 },
        cartMode: 'login'
    };

    function $(id) { return document.getElementById(id); }
    function make(tag, className, text) {
        var el = document.createElement(tag);
        if (className) { el.className = className; }
        if (text !== undefined && text !== null) { el.textContent = text; }
        return el;
    }
    function cents(rmString) {
        var parts = String(rmString).split('.');
        return parseInt(parts[0], 10) * 100 + parseInt(((parts[1] || '') + '00').slice(0, 2), 10);
    }
    function rm(c) { return 'RM ' + (c / 100).toFixed(2); }
    function clockIn(minutes) {
        return new Date(Date.now() + minutes * 60000)
            .toLocaleTimeString('en-MY', { hour: 'numeric', minute: '2-digit' });
    }
    function currentOutlet() {
        return state.outlets.filter(function (o) { return o.id === state.outletId; })[0] || null;
    }
    function currentZone() {
        return (state.zones[state.outletId] || []).filter(function (z) { return z.id === state.zoneId; })[0] || null;
    }

    /* ================================================================
       Client-side rules - MIRRORS of includes/fulfilment.php and
       includes/validate.php. They give instant feedback; the PHP copies
       are the ones that decide.
       ================================================================ */
    var RULES = {
        recipient_name: function (v) {
            if (v === '') { return 'Recipient name is required.'; }
            if (v.length < 3 || v.length > 100) { return 'Name must be between 3 and 100 characters.'; }
            if (!/^[A-Za-z]+(?:[ '\-][A-Za-z]+)*$/.test(v)) {
                return 'Name may contain letters only (spaces, - and \' between words).';
            }
            return '';
        },
        recipient_phone: function (v) {
            if (v === '') { return 'Phone number is required so the rider can reach you.'; }
            var d = v.replace(/[\s\-]/g, '').replace(/^\+?60/, '0');
            return /^01\d{8,9}$/.test(d) ? '' : 'Enter a Malaysian mobile number, for example 012-345 6789.';
        },
        address_line: function (v) {
            if (v === '') { return 'Delivery address is required.'; }
            if (v.length < 10 || v.length > 150) { return 'Address must be between 10 and 150 characters.'; }
            if (!/^[\p{L}\p{N} ,.#\/'()&-]+$/u.test(v)) {
                return 'Address may use letters, numbers, spaces and , . # / - \' ( ) & only.';
            }
            return /\d/.test(v) ? '' : 'Include your house, lot or unit number.';
        },
        postcode: function (v) {
            if (v === '') { return 'Postcode is required.'; }
            if (!/^\d{5}$/.test(v)) { return 'Postcode must be exactly 5 digits.'; }
            var n = parseInt(v, 10);
            return (n >= 93000 && n <= 98999) ? '' : 'We only deliver within Sarawak (postcodes 93000-98999).';
        }
    };

    function checkField(name) {
        var msg = RULES[name]($(name).value.trim());
        UI.setFieldError(name, msg);
        return msg === '';
    }

    /* Same formula as delivery_fee_cents() in PHP. */
    function feeFor(km) {
        var c = state.cfg;
        if (!c || km <= 0 || km > c.maxKm) { return null; }
        var extraKm = Math.max(0, Math.ceil(km - c.baseKm));
        var base = cents(c.baseFee);
        var dist = extraKm * cents(c.perKm);
        var free = state.cart.subtotalCents >= cents(c.freeFrom);
        return { base: base, dist: dist, extraKm: extraKm, fee: free ? 0 : base + dist, free: free };
    }

    /* ================================================================
       Outlet cards
       ================================================================ */
    function unavailableReason(o) {
        if (!o.status.isOpen) { return 'Closed now. ' + o.status.detail + '.'; }
        if (state.mode === 'delivery' && !o.acceptsDelivery) { return 'Pickup only - no delivery from this outlet.'; }
        return '';
    }

    function renderOutlets() {
        var list = $('outlet-list');
        list.textContent = '';
        var q = $('outlet-search').value.trim().toLowerCase();

        if (!state.outlets.length) {
            list.appendChild(make('li', 'empty-note', 'No outlets are available right now.'));
            return;
        }

        state.outlets.forEach(function (o) {
            var why = unavailableReason(o);
            if (why && state.outletId === o.id) { state.outletId = null; }   // selection no longer valid

            var li = make('li');
            li.setAttribute('data-search', (o.name + ' ' + o.city + ' ' + o.address).toLowerCase());
            li.hidden = q !== '' && li.getAttribute('data-search').indexOf(q) === -1;

            var label = make('label', 'outlet-card');
            var input = make('input');
            input.type = 'radio';
            input.name = 'outlet_id';
            input.value = String(o.id);
            input.disabled = why !== '';
            input.checked = state.outletId === o.id;
            input.setAttribute('aria-describedby', 'why-' + o.id);

            var face = make('span', 'outlet-card__face');
            face.appendChild(make('h3', null, o.name));
            face.appendChild(make('p', 'outlet-card__addr', o.address));
            face.appendChild(make('p', 'outlet-card__hours', o.hours + ' · ' + o.status.detail));

            var meta = make('span', 'outlet-card__meta');
            var cls = o.status.code === 'open' ? 'badge--ok'
                    : o.status.code === 'closing_soon' ? 'badge--warn' : 'badge--err';
            var status = make('span', 'badge ' + cls);
            status.appendChild(make('span', 'status-dot'));
            status.appendChild(document.createTextNode(o.status.label));
            meta.appendChild(status);
            if (o.status.isOpen) {
                meta.appendChild(make('span',
                    'badge ' + (o.prep.busy === 'busy' ? 'badge--gold' : 'badge--info'),
                    '~' + o.prep.minutes + ' min · ' + o.prep.label));
            }
            meta.appendChild(make('span', 'badge badge--neutral', o.acceptsDelivery ? 'Delivers' : 'Pickup only'));
            face.appendChild(meta);

            var whyEl = make('p', 'outlet-card__why', why);
            whyEl.id = 'why-' + o.id;
            face.appendChild(whyEl);

            label.appendChild(input);
            label.appendChild(face);
            li.appendChild(label);
            list.appendChild(li);
        });

        var shown = list.querySelectorAll('li:not([hidden])').length;
        if (!shown) { list.appendChild(make('li', 'empty-note', 'No outlet matches "' + q + '".')); }
    }

    function refreshOutlets() {
        return ZUS.get('api/outlets.php').then(function (data) {
            if (!data.ok) { $('live-stamp').textContent = 'Could not refresh outlet status.'; return; }
            state.outlets = data.outlets;
            state.cfg = data.delivery;
            $('delivery-from').textContent = 'From ' + rm(cents(data.delivery.baseFee));
            $('live-stamp').textContent = 'Live status · updated ' + data.now +
                (data.peak ? ' · peak hour' : '');
            renderOutlets();
            summary();
        });
    }

    /* ================================================================
       Delivery areas (zones) for the chosen outlet
       ================================================================ */
    function loadZones() {
        var sel = $('zone_id');
        if (!state.outletId) {
            sel.disabled = true;
            sel.textContent = '';
            sel.appendChild(make('option', null, 'Choose an outlet first')).value = '';
            return Promise.resolve();
        }
        var cached = state.zones[state.outletId];
        var p = cached ? Promise.resolve(cached)
            : ZUS.get('api/outlets.php', { zones: state.outletId }).then(function (d) {
                state.zones[state.outletId] = d.ok ? d.zones : [];
                return state.zones[state.outletId];
            });
        return p.then(fillZones);
    }

    /* Narrow the Area list to the postcode typed (if it is complete). */
    function fillZones() {
        var sel = $('zone_id');
        var pc = $('postcode').value.trim();
        var zones = state.zones[state.outletId] || [];
        var match = /^\d{5}$/.test(pc) ? zones.filter(function (z) { return z.postcode === pc; }) : zones;

        sel.textContent = '';
        var first = make('option', null, match.length ? 'Choose your area' : 'No areas for this postcode');
        first.value = '';
        sel.appendChild(first);
        match.forEach(function (z) {
            var opt = make('option', null, z.area + ' (' + z.postcode + ') · ' + z.distanceKm.toFixed(1) + ' km');
            opt.value = String(z.id);
            opt.selected = z.id === state.zoneId;
            sel.appendChild(opt);
        });
        sel.disabled = !match.length;

        if (!match.some(function (z) { return z.id === state.zoneId; })) { state.zoneId = null; }
        if (match.length === 1 && /^\d{5}$/.test(pc)) {        // only one area: pick it for them
            state.zoneId = match[0].id;
            sel.value = String(match[0].id);
        }

        if (/^\d{5}$/.test(pc) && !RULES.postcode(pc) && !match.length) {
            var o = currentOutlet();
            UI.setFieldError('postcode', (o ? o.name : 'This outlet') +
                ' does not deliver to ' + pc + '. Try another outlet or pickup.');
        }
        summary();
    }

    /* ================================================================
       Summary panel
       ================================================================ */
    function row(list, label, value, cls) {
        var li = make('li', cls || null);
        li.appendChild(make('span', null, label));
        li.appendChild(make('span', null, value));
        list.appendChild(li);
    }

    function summary() {
        var list = $('sum-list');
        list.textContent = '';
        var o = currentOutlet();
        var z = currentZone();

        row(list, 'Method', state.mode === 'pickup' ? 'Pickup' : 'Delivery');
        row(list, 'Outlet', o ? o.name : 'Not chosen');
        row(list, 'Cart', state.cart.count
            ? state.cart.count + ' item' + (state.cart.count === 1 ? '' : 's') + ' · ' + rm(state.cart.subtotalCents)
            : 'Empty');

        var feeCents = 0;
        var freeWrap = $('free-wrap');
        freeWrap.hidden = true;

        if (state.mode === 'delivery') {
            row(list, 'Area', z ? z.area + ' (' + z.distanceKm.toFixed(1) + ' km)' : 'Not chosen');
            var f = z ? feeFor(z.distanceKm) : null;
            if (f) {
                feeCents = f.fee;
                row(list, 'Delivery fee', f.free ? 'FREE' : rm(f.fee), f.free ? 'is-free' : null);
                row(list, 'First ' + state.cfg.baseKm + ' km', rm(f.base), 'is-sub');
                if (f.extraKm) {
                    row(list, f.extraKm + ' km × ' + rm(cents(state.cfg.perKm)), '+' + rm(f.dist), 'is-sub');
                }
                if (f.free) { row(list, 'Free from ' + rm(cents(state.cfg.freeFrom)), '-' + rm(f.base + f.dist), 'is-sub'); }
            }
            if (state.cfg) {
                var target = cents(state.cfg.freeFrom);
                var pct = Math.min(100, Math.round(state.cart.subtotalCents / target * 100));
                freeWrap.hidden = false;
                $('free-bar').value = pct;
                $('free-bar').textContent = pct + '%';
                $('free-note').textContent = pct >= 100
                    ? 'Free delivery unlocked.'
                    : 'Add ' + rm(target - state.cart.subtotalCents) + ' more for free delivery.';
            }
        }

        if (state.cart.count) {
            row(list, 'Order total', rm(state.cart.subtotalCents + feeCents));
        }

        // ETA: prep time (live) for pickup, + ride for delivery
        var eta = null;
        if (o) {
            eta = o.prep.minutes;
            if (state.mode === 'delivery' && z) { eta += Math.ceil(z.distanceKm * 3) + 5; }
        }
        $('eta-label').textContent = state.mode === 'pickup' ? 'Ready in' : 'Arrives in';
        $('eta-value').textContent = eta === null ? '-' : '~' + eta + ' min';
        $('eta-value').title = eta === null ? '' : 'Around ' + clockIn(eta);
        if ($('save-mode')) { $('save-mode').textContent = state.mode; }   // gone for guests
    }

    /* ================================================================
       Mode toggle
       ================================================================ */
    function setMode(mode) {
        state.mode = mode === 'delivery' ? 'delivery' : 'pickup';
        $('delivery-panel').hidden = state.mode !== 'delivery';
        UI.setFieldError('mode', '');
        renderOutlets();                          // greys out pickup-only outlets
        if (state.mode === 'delivery') { loadZones(); }
        summary();
    }

    /* ================================================================
       Save
       ================================================================ */
    function save(e) {
        e.preventDefault();
        if (state.cartMode === 'blocked') { return; }
        if (state.cartMode === 'login') { goLogin(); return; }

        ['outlet_id', 'zone_id', 'recipient_name', 'recipient_phone', 'address_line', 'postcode']
            .forEach(function (n) { UI.setFieldError(n, ''); });

        var ok = true;
        if (!state.outletId) { UI.setFieldError('outlet_id', 'Choose an outlet from the list.'); ok = false; }
        if (state.mode === 'delivery') {
            ['recipient_name', 'recipient_phone', 'address_line', 'postcode'].forEach(function (n) {
                if (!checkField(n)) { ok = false; }
            });
            if (!state.zoneId) { UI.setFieldError('zone_id', 'Choose your area from the list.'); ok = false; }
        }
        if (!ok) {
            var bad = document.querySelector('[aria-invalid="true"]');
            if (bad) { bad.focus(); }
            UI.toast('error', 'Please check the highlighted fields.');
            return;
        }

        var btn = $('save-btn');
        btn.disabled = true;

        var body = { mode: state.mode, outlet_id: state.outletId };
        if (state.mode === 'delivery') {
            body.zone_id = state.zoneId;
            body.postcode = $('postcode').value.trim();
            body.address_line = $('address_line').value.trim();
            body.recipient_name = $('recipient_name').value.trim();
            body.recipient_phone = $('recipient_phone').value.trim();
        }
        // No fee and no ETA in the body: the server works them out.

        ZUS.post('api/fulfilment.php', body).then(function (data) {
            btn.disabled = false;
            if (data.httpStatus === 401) { goLogin(); return; }
            if (!data.ok) {
                UI.showFieldErrors(data.fields || {});
                UI.toast('error', data.error || 'Could not save.');
                return;
            }
            showConfirmModal(data.fulfilment);
        });
    }

    /* ================================================================
       Confirmation pop-up (replaces the banner + row of buttons)

       Cart has drinks -> "Proceed to checkout" with a 5 s countdown that
                          takes the customer to customer/checkout.php by
                          itself; "Stay on this page" or Esc cancels it.
       Cart is empty   -> no countdown; the main button becomes
                          "Add a drink" instead of checkout.
       Everything is written with textContent (no innerHTML).
       ================================================================ */
    var REDIRECT_SECONDS = 5;
    var countdown = null;

    function stopCountdown() {
        if (countdown) { clearInterval(countdown); countdown = null; }
        $('cm-bar').hidden = true;
        $('cm-bar').classList.remove('is-running');
        $('cm-count').hidden = true;
    }

    function closeModal() {
        stopCountdown();
        var d = $('confirm-modal');
        if (d.open) { if (typeof d.close === 'function') { d.close(); } else { d.removeAttribute('open'); } }
    }

    function showConfirmModal(f) {
        var d = $('confirm-modal');
        var pickup = f.mode === 'pickup';
        var hasDrinks = state.cart.count > 0 && ZUS.can('checkout.submit');

        $('cm-title').textContent = pickup ? 'Pickup confirmed' : 'Delivery confirmed';
        $('cm-sub').textContent = pickup
            ? 'Collect your order at the counter.'
            : 'Your order will be delivered to ' + f.area + '.';

        var list = $('cm-list');
        list.textContent = '';
        row(list, 'Outlet', f.outlet_name);
        if (!pickup) {
            row(list, 'Deliver to', f.address_line + ', ' + f.postcode);
            var fee = cents(f.delivery_fee);
            row(list, 'Delivery fee', fee === 0 ? 'FREE' : rm(fee), fee === 0 ? 'is-free' : null);
        }
        row(list, pickup ? 'Ready in' : 'Arrives in',
            '~' + (pickup ? f.prep_minutes : f.eta_minutes) + ' min');
        row(list, 'Cart', state.cart.count
            ? state.cart.count + ' item' + (state.cart.count === 1 ? '' : 's') + ' \u00b7 ' + rm(state.cart.subtotalCents)
            : 'Empty');

        var go = $('cm-go');
        if (hasDrinks) {
            go.setAttribute('href', ZUS.url('customer/checkout.php'));
            go.firstChild.textContent = 'Proceed to checkout ';
        } else {
            go.setAttribute('href', ZUS.url('product.html'));
            go.firstChild.textContent = 'Add a drink ';
        }

        if (typeof d.showModal === 'function') { d.showModal(); } else { d.setAttribute('open', ''); }
        go.focus();

        stopCountdown();
        if (!hasDrinks) { return; }

        // Auto-redirect (lecturer's suggestion), shown as a gold bar + text.
        var left = REDIRECT_SECONDS;
        var count = $('cm-count');
        count.hidden = false;
        count.textContent = 'Taking you to checkout in ' + left + 's\u2026';
        $('cm-bar').hidden = false;
        void $('cm-bar').offsetWidth;              // restart the CSS animation
        $('cm-bar').classList.add('is-running');
        countdown = setInterval(function () {
            left -= 1;
            if (left <= 0) {
                stopCountdown();
                ZUS.go('customer/checkout.php');
                return;
            }
            count.textContent = 'Taking you to checkout in ' + left + 's\u2026';
        }, 1000);
    }

    /* ================================================================
       Start-up: outlets + saved selection in parallel
       ================================================================ */
    function prefill(f) {
        if (!f) { return; }
        state.outletId = f.outlet_id;
        state.zoneId = f.zone_id;
        if (f.mode === 'delivery') {
            document.querySelector('input[name="mode"][value="delivery"]').checked = true;
            $('recipient_name').value = f.recipient_name || '';
            $('recipient_phone').value = f.recipient_phone || '';
            $('address_line').value = f.address_line || '';
            $('postcode').value = f.postcode || '';
        }
        state.mode = f.mode;
    }

    function goLogin() {
        ZUS.go('login.html?reason=login_required&next=' + encodeURIComponent('/fulfilment.html'));
    }

    function setCartMode(mode) {
        state.cartMode = mode;
        var note = $('cart-mode-note');
        if (mode === 'login') {
            // SRS: guests view only - outlets, status, fee preview all work,
            // but confirming needs a customer account.
            note.hidden = false;
            note.textContent = 'You are browsing as a guest. You can compare outlets and fees; log in or register to confirm.';
            $('save-btn').textContent = 'Log in to confirm';
        } else if (mode === 'blocked') {
            note.hidden = false;
            note.className = 'alert alert--warning';
            note.textContent = 'Staff and administrator accounts can view outlets but cannot place orders.';
            $('save-btn').disabled = true;
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        var form = $('fulfil-form');

        // one delegated listener for the mode radios and the outlet radios
        form.addEventListener('change', function (e) {
            var t = e.target;
            if (t.name === 'mode') { setMode(t.value); }
            else if (t.name === 'outlet_id') {
                state.outletId = parseInt(t.value, 10);
                state.zoneId = null;
                UI.setFieldError('outlet_id', '');
                UI.setFieldError('postcode', '');
                if (state.mode === 'delivery') { loadZones(); }
                summary();
            } else if (t.id === 'zone_id') {
                state.zoneId = t.value ? parseInt(t.value, 10) : null;
                UI.setFieldError('zone_id', '');
                var z = currentZone();
                if (z && $('postcode').value.trim() === '') { $('postcode').value = z.postcode; }
                summary();
            }
        });
        form.addEventListener('submit', save);

        // pop-up: "Stay" closes it, Esc / backdrop click also cancel the countdown
        $('cm-stay').addEventListener('click', closeModal);
        $('confirm-modal').addEventListener('cancel', stopCountdown);       // Esc key
        $('confirm-modal').addEventListener('close', stopCountdown);
        $('confirm-modal').addEventListener('click', function (e) {
            if (e.target === this) { closeModal(); }                         // click outside the card
        });

        $('outlet-search').addEventListener('input', renderOutlets);

        // postcode: digits only, narrow the area list once 5 digits are in
        $('postcode').addEventListener('input', function () {
            var clean = this.value.replace(/\D/g, '').slice(0, 5);
            if (clean !== this.value) { this.value = clean; }
            UI.setFieldError('postcode', clean.length === 5 ? RULES.postcode(clean) : '');
            if (state.outletId) { fillZones(); }
        });

        // validate the text fields when the customer leaves them
        ['recipient_name', 'recipient_phone', 'address_line'].forEach(function (n) {
            $(n).addEventListener('blur', function () { if (this.value.trim() !== '') { checkField(n); } });
            $(n).addEventListener('input', function () { UI.setFieldError(n, ''); });
        });

        // session first (see customize.js), then outlets + saved choice in parallel
        ZUS.session().then(function () {
            return Promise.all([ZUS.get('api/fulfilment.php'), refreshOutlets()]);
        }).then(function (res) {
            var f = res[0];
            if (f.ok) {
                state.cart = { count: f.cart.count, subtotalCents: f.cart.subtotalCents };
                setCartMode(f.cartMode);
                prefill(f.fulfilment);
            }
            setMode(state.mode);
        });

        setInterval(refreshOutlets, REFRESH_MS);      // live status + prep time
    });
})();
