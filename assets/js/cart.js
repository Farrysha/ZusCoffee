/* =====================================================================
   cart.js - FR-05 / MF-04 Shopping Cart & Order Summary
   Owner: Member 4 - Amirul Asyraf bin Abdullah Yusup (103295)

   customer/cart.php (template customer-cart.html) is plain HTML; this file
   does the rest:
     1. GET api/cart.php -> items, subtotal, delivery fee, total, blockers
     2. rows are built with createElement + textContent (never innerHTML
        with data), so a drink name or barista note cannot inject markup
     3. - / + buttons, or a typed quantity, POST to api/cart.php; "0" or the
        Remove button removes the line
     4. every reply carries the server's fresh cart and the page redraws
        from it - the browser never does its own price arithmetic, so the
        total on screen is always the one the server calculated (LU4: no
        reload)
   Quantity rules are MIRRORED from cart_parse_quantity() in
   includes/cart_manage.php for instant feedback; the PHP copy decides.
   ===================================================================== */
(function () {
    'use strict';

    var state = { cart: null, busy: {} };

    function $(id) { return document.getElementById(id); }
    function make(tag, className, text) {
        var el = document.createElement(tag);
        if (className) { el.className = className; }
        if (text !== undefined && text !== null) { el.textContent = text; }
        return el;
    }
    function rm(c) { return 'RM ' + (c / 100).toFixed(2); }
    function plural(n, one, many) { return n + ' ' + (n === 1 ? one : many); }

    /* ---------- client copy of cart_parse_quantity() ---------- */
    function parseQty(raw, max) {
        var s = String(raw === null || raw === undefined ? '' : raw).trim();
        if (s === '') { return fail('Enter a quantity.'); }
        if (/^-\d+(?:[.,]\d+)?$/.test(s)) { return fail('Quantity cannot be negative. Use Remove to take a drink out.'); }
        if (/^\d*[.,]\d+$/.test(s)) { return fail('Quantity must be a whole number, not a fraction.'); }
        if (!/^\d+$/.test(s)) { return fail('Quantity must be a number, for example 2.'); }
        var t = s.replace(/^0+/, '');
        if (t === '') { return { ok: true, remove: true }; }
        if (t.length > 3 || parseInt(t, 10) > max) { return fail('You can order at most ' + max + ' of one drink.'); }
        return { ok: true, remove: false, qty: parseInt(t, 10) };
        function fail(msg) { return { ok: false, error: msg }; }
    }

    function goLogin() {
        ZUS.go('login.html?reason=login_required&next=' + encodeURIComponent('/customer/cart.php'));
    }

    /* ================================================================
       Rendering
       ================================================================ */
    function render(cart) {
        state.cart = cart;
        var list = $('cart-items');
        var empty = cart.items.length === 0;

        list.textContent = '';
        list.hidden = empty;
        $('cart-empty').hidden = !empty;
        $('clear-cart').hidden = empty;
        $('cart-count').textContent = empty
            ? 'No drinks yet'
            : plural(cart.count, 'drink', 'drinks') + ' in your cart';

        cart.items.forEach(function (it) { list.appendChild(buildItem(it, cart.limits)); });
        renderSummary(cart);
    }

    function buildItem(it, limits) {
        var li = make('li', 'cart-item' + (it.available ? '' : ' is-unavailable'));
        li.setAttribute('data-id', String(it.id));

        /* art */
        var art = make('div', 'cart-item__art');
        var img = make('img');
        img.src = ZUS.url('assets/img/' + it.image);       // image name is whitelisted by PHP
        img.alt = '';
        img.width = 72; img.height = 72;
        art.appendChild(img);

        /* details */
        var body = make('div', 'cart-item__body');
        body.appendChild(make('h3', 'cart-item__name', it.name));
        body.appendChild(make('p', 'cart-item__opts', it.summary));
        if (it.note) { body.appendChild(make('p', 'cart-item__note', 'Note: ' + it.note)); }

        var price = make('p', 'cart-item__unit', rm(it.unitCents) + ' each');
        body.appendChild(price);
        if (!it.available) {
            body.appendChild(make('span', 'badge badge--err', 'No longer available'));
        } else if (it.priceChanged) {
            body.appendChild(make('span', 'badge badge--warn',
                'Price updated from ' + rm(it.previousCents)));
        }

        /* quantity */
        var side = make('div', 'cart-item__side');
        var errId = 'qerr-' + it.id;
        var qty = make('div', 'qty');
        qty.setAttribute('role', 'group');
        qty.setAttribute('aria-label', 'Quantity for ' + it.name);

        var minus = make('button', 'qty__btn', '\u2212');
        minus.type = 'button';
        minus.setAttribute('aria-label', 'One less ' + it.name);
        minus.disabled = !it.available || it.quantity <= limits.qtyMin;

        var input = make('input', 'qty__input');
        input.type = 'text';                    // text, not number: so "abc" and "1.5" can be typed and rejected with a message
        input.inputMode = 'numeric';
        input.autocomplete = 'off';
        input.maxLength = 4;
        input.value = String(it.quantity);
        input.disabled = !it.available;
        input.setAttribute('aria-label', 'Quantity of ' + it.name);
        input.setAttribute('aria-describedby', errId);

        var plus = make('button', 'qty__btn', '+');
        plus.type = 'button';
        plus.setAttribute('aria-label', 'One more ' + it.name);
        plus.disabled = !it.available || it.quantity >= limits.qtyMax;

        qty.appendChild(minus); qty.appendChild(input); qty.appendChild(plus);

        var err = make('span', 'field-error cart-item__err');
        err.id = errId;
        err.setAttribute('role', 'alert');

        var line = make('p', 'cart-item__line', it.available ? rm(it.lineCents) : '\u2014');
        var remove = make('button', 'btn btn--quiet btn--sm cart-item__remove', 'Remove');
        remove.type = 'button';
        remove.setAttribute('aria-label', 'Remove ' + it.name + ' from cart');

        side.appendChild(qty); side.appendChild(err); side.appendChild(line); side.appendChild(remove);

        li.appendChild(art); li.appendChild(body); li.appendChild(side);

        /* events */
        minus.addEventListener('click', function () { update(it, String(it.quantity - 1), li); });
        plus.addEventListener('click', function () { update(it, String(it.quantity + 1), li); });
        input.addEventListener('input', function () { setError(li, ''); });
        input.addEventListener('change', function () { update(it, input.value, li); });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); update(it, input.value, li); }
        });
        remove.addEventListener('click', function () { send('remove', { id: it.id }, li); });

        return li;
    }

    function setError(li, msg) {
        var err = li.querySelector('.cart-item__err');
        var input = li.querySelector('.qty__input');
        if (err) { err.textContent = msg || ''; }
        if (input) {
            input.setAttribute('aria-invalid', msg ? 'true' : 'false');
            input.classList.toggle('is-invalid', !!msg);
        }
    }

    function renderSummary(cart) {
        var f = cart.fulfilment;
        var fulfil = $('cart-fulfil-text');
        if (!f) {
            fulfil.textContent = 'No pickup or delivery choice yet.';
            $('cart-fulfil-link').textContent = 'Choose';
        } else {
            fulfil.textContent = f.mode === 'pickup'
                ? 'Pickup at ' + f.outletName + ' \u00b7 ready in about ' + f.prepMinutes + ' min'
                : 'Delivery from ' + f.outletName + ' to ' + (f.area || 'your address') +
                  ' \u00b7 about ' + f.etaMinutes + ' min';
            $('cart-fulfil-link').textContent = 'Change';
        }

        $('sum-subtotal').textContent = rm(cart.subtotalCents);

        var isDelivery = !!f && f.mode === 'delivery';
        $('sum-fee-label').textContent = isDelivery ? 'Delivery fee' : (f ? 'Pickup' : 'Delivery fee');
        $('sum-fee').textContent = !f ? '\u2014'
            : (!isDelivery ? 'No fee' : (cart.freeDelivery ? 'FREE' : rm(cart.feeCents)));
        $('sum-total').textContent = rm(cart.totalCents);

        /* free-delivery progress, only while delivering */
        var wrap = $('free-wrap');
        wrap.hidden = !(isDelivery && cart.subtotalCents > 0);
        if (!wrap.hidden) {
            var pct = Math.min(100, Math.round(cart.subtotalCents / cart.freeFromCents * 100));
            $('free-bar').value = pct;
            $('free-bar').textContent = pct + '%';
            $('free-note').textContent = cart.freeDelivery
                ? 'Free delivery unlocked.'
                : 'Add ' + rm(cart.toFreeCents) + ' more for free delivery.';
        }

        /* checkout is blocked until the cart is valid (FR-04 AC-3) */
        var why = $('cart-blockers');
        why.textContent = '';
        cart.blockers.forEach(function (b) { why.appendChild(make('li', null, b)); });
        why.hidden = cart.blockers.length === 0;
        $('checkout-link').hidden = !cart.canCheckout;
        $('checkout-off').hidden = cart.canCheckout;
    }

    /* ================================================================
       Changing the cart
       ================================================================ */
    function update(it, raw, li) {
        var p = parseQty(raw, state.cart.limits.qtyMax);
        if (!p.ok) {                                     // instant feedback, nothing sent
            setError(li, p.error);
            UI.toast('error', p.error);
            return;
        }
        if (!p.remove && p.qty === it.quantity) { setError(li, ''); return; }
        // the raw text goes to the server, which validates it again
        send('update', { id: it.id, quantity: String(raw).trim() }, li);
    }

    function send(action, body, li) {
        var id = body.id;
        if (state.busy[id]) { return; }
        state.busy[id] = true;
        if (li) { lock(li, true); }

        var payload = { action: action };
        Object.keys(body).forEach(function (k) { payload[k] = body[k]; });

        ZUS.post('api/cart.php', payload).then(function (data) {
            state.busy[id] = false;
            if (data.httpStatus === 401) { goLogin(); return; }

            if (!data.ok) {
                if (li) { lock(li, false); }
                if (data.fields && data.fields.quantity && li) { setError(li, data.fields.quantity); }
                UI.toast('error', data.error || 'Could not update your cart.');
                if (data.httpStatus === 404) { load(); }          // someone removed it elsewhere
                return;
            }
            render(data.cart);
            UI.toast('success', data.message);
            focusRow(id);
        });
    }

    function lock(li, on) {
        li.classList.toggle('is-busy', on);
        li.querySelectorAll('button, input').forEach(function (el) { el.disabled = on; });
    }

    function focusRow(id) {
        var input = document.querySelector('.cart-item[data-id="' + id + '"] .qty__input');
        if (input && !input.disabled) { input.focus(); input.select(); }
    }

    /* ================================================================
       Start
       ================================================================ */
    function load() {
        return ZUS.get('api/cart.php').then(function (data) {
            if (data.httpStatus === 401) { goLogin(); return; }
            if (!data.ok) {
                $('cart-items').textContent = '';
                $('cart-items').appendChild(make('li', 'cart-skeleton',
                    data.error || 'Could not load your cart.'));
                $('cart-count').textContent = '';
                return;
            }
            render(data.cart);
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (!document.querySelector('[data-page="cart"]')) { return; }

        $('clear-cart').addEventListener('click', function () {
            if (window.confirm('Remove every drink from your cart?')) {
                send('clear', { id: 0 }, null);
            }
        });
        $('checkout-off').addEventListener('click', function (e) { e.preventDefault(); });

        // session first so the CSRF token exists before the first POST
        ZUS.session().then(load);
    });
})();
