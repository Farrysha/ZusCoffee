/* =====================================================================
   customize.js - FR-03 / MF-02 Item Details & Customisation
   Owner: Member 3 - Nurirzam Zeana Binti Muhammad Zamri (102885)

   What happens on product.html?id=1
     1. GET api/product-options.php?id=1  -> product, option groups, rules
     2. The option chips are BUILT IN THE DOM from that JSON
        (document.createElement + textContent, never innerHTML with data,
        so a product name such as <img onerror=...> is shown as text - XSS)
     3. Every change event:
          applyRules()  disables options that conflict (Hot -> no whipped
                        cream; No Sugar -> no caramel / gula melaka) and
                        enforces "up to 2 add-ons"
          recalc()      rebuilds the price breakdown and total in place
        No page reload: this is the rubric's LU4 "DOM manipulation".
     4. Add to cart -> POST api/cart-add.php with the CHOICES only.
        The server recomputes the price; the number on screen is a preview.
        A guest can try every option but the button reads "Log in to order"
        (SRS: guests view only); the server also answers 401 to a guest.

   Money is handled in integer sen (1190 = RM 11.90), same as the PHP, so
   0.1 + 0.2 floating-point errors cannot appear in a total.
   ===================================================================== */
(function () {
    'use strict';

    var state = {
        cat: null,          // the JSON from api/product-options.php
        qty: 1,
        cartMode: 'login',
        busy: false
    };

    function $(id) { return document.getElementById(id); }

    /* ---------- money ---------- */
    function cents(rmString) {                     // "11.90" -> 1190, no floats
        var parts = String(rmString).split('.');
        var sen = ((parts[1] || '') + '00').slice(0, 2);
        return parseInt(parts[0], 10) * 100 + parseInt(sen, 10);
    }
    function rm(c) { return 'RM ' + (c / 100).toFixed(2); }

    /* Same rule as validate_barista_note() in includes/customize.php.
       The server repeats this check - the browser copy is for speed only. */
    var NOTE_RE = /^[\p{L}\p{N}\p{M} .,!?'()\/-]+$/u;

    /* ---------- small DOM helper: element + classes + text ---------- */
    function make(tag, className, text) {
        var el = document.createElement(tag);
        if (className) { el.className = className; }
        if (text !== undefined && text !== null) { el.textContent = text; }   // text, never HTML
        return el;
    }

    /* ================================================================
       1. Picker (no ?id=) - lets the module be demoed before FR-02 is done
       ================================================================ */
    function showPicker() {
        $('picker').hidden = false;
        ZUS.get('api/product-options.php').then(function (data) {
            var grid = $('pick-grid');
            grid.textContent = '';
            if (!data.ok) { UI.flash('error', data.error); return; }
            data.products.forEach(function (p) {
                var li = make('li');
                var a = make('a', 'card pick-card');
                a.href = 'product.html?id=' + encodeURIComponent(p.id);
                var img = make('img');
                img.src = 'assets/img/' + p.image;           // already whitelisted by PHP
                img.alt = '';
                a.appendChild(img);
                a.appendChild(make('span', 'kicker', p.category));
                a.appendChild(make('h3', null, p.name));
                a.appendChild(make('p', 'muted', p.description));
                a.appendChild(make('strong', null, rm(cents(p.basePrice))));
                li.appendChild(a);
                grid.appendChild(li);
            });
        });
    }

    /* ================================================================
       2. Build the option chips from the database
       ================================================================ */
    function renderProduct(data) {
        var p = data.product;
        document.title = p.name + ' · ZUS Coffee';
        $('product-name').textContent = p.name;
        $('product-desc').textContent = p.description || '';
        $('product-cat').textContent = p.category === 'non-coffee' ? 'Non-coffee' : Fmt.cap(p.category);
        $('crumb-cat').textContent = p.name;
        $('product-base').textContent = rm(cents(p.basePrice));
        $('product-img').src = 'assets/img/' + p.image;
        $('product-img').alt = p.name;
        $('note').setAttribute('maxlength', String(data.limits.noteMax + 20));

        var host = $('option-groups');
        host.textContent = '';

        if (!data.groups.length) {
            host.appendChild(make('p', 'muted', 'This item is served as it is. Add a note for the barista if you like.'));
        }

        data.groups.forEach(function (g) {
            var fs = make('fieldset', 'opt-group');
            fs.setAttribute('data-group', g.code);
            var legend = make('legend', null, g.label);
            legend.appendChild(make('small', null,
                g.selection === 'single' ? 'Pick one'
                    : 'Up to ' + g.max + (g.required ? '' : ', optional')));
            fs.appendChild(legend);

            var wrap = make('div', 'opt-choices');
            g.options.forEach(function (o) {
                var id = 'opt-' + g.code + '-' + o.code;
                var label = make('label', 'opt');
                label.setAttribute('for', id);

                var input = make('input', 'opt__input');
                input.type = g.selection === 'single' ? 'radio' : 'checkbox';
                input.name = g.code;
                input.value = o.code;
                input.id = id;
                input.checked = g.selection === 'single' && o.default;
                input.setAttribute('data-delta', o.delta);
                input.setAttribute('data-label', o.label);

                var face = make('span', 'opt__face');
                face.appendChild(make('span', 'opt__name', o.label));
                face.appendChild(make('span', 'opt__delta',
                    cents(o.delta) > 0 ? '+' + rm(cents(o.delta)) : 'Included'));

                label.appendChild(input);
                label.appendChild(face);
                wrap.appendChild(label);
            });
            fs.appendChild(wrap);

            var hint = make('p', 'opt-hint');
            hint.hidden = true;
            hint.setAttribute('data-hint-for', g.code);
            hint.setAttribute('role', 'status');
            fs.appendChild(hint);

            var err = make('span', 'field-error');
            err.setAttribute('data-error-for', g.code);
            fs.appendChild(err);

            host.appendChild(fs);
        });

        setCartMode(data.cartMode);
        applyRules();
        recalc(false);
    }

    /* ================================================================
       3. Dynamic option toggling (conflict rules + max add-ons)
       ================================================================ */
    function inputFor(ref) {                       // "temperature:hot" -> <input>
        var bits = ref.split(':');
        return $('opt-' + bits[0] + '-' + bits[1]);
    }

    function applyRules() {
        var form = $('customize-form');
        var hints = {};                            // group code -> [messages]
        function hint(group, msg) { (hints[group] = hints[group] || []).push(msg); }

        // start clean: everything enabled
        form.querySelectorAll('.opt__input').forEach(function (i) { i.disabled = false; });

        // (a) conflict rules from option_rules
        state.cat.rules.forEach(function (rule) {
            var when = inputFor(rule.when);
            var blocked = inputFor(rule.blocks);
            if (!when || !blocked || !when.checked) { return; }
            if (blocked.checked) {
                blocked.checked = false;           // remove the clash for the customer
                UI.toast('info', blocked.getAttribute('data-label') + ' removed: ' + rule.reason);
            }
            blocked.disabled = true;
            hint(rule.blocks.split(':')[0], rule.reason);
        });

        // (b) multi-select groups: once the maximum is reached, lock the rest
        state.cat.groups.forEach(function (g) {
            var inputs = form.querySelectorAll('input[name="' + g.code + '"]');
            if (g.selection === 'single') {
                // a rule could have unchecked a radio: fall back to the first one still allowed
                var any = Array.prototype.some.call(inputs, function (i) { return i.checked; });
                if (!any) {
                    var first = Array.prototype.find.call(inputs, function (i) { return !i.disabled; });
                    if (first) { first.checked = true; }
                }
                return;
            }
            var checked = Array.prototype.filter.call(inputs, function (i) { return i.checked; }).length;
            if (checked >= g.max) {
                inputs.forEach(function (i) { if (!i.checked) { i.disabled = true; } });
                hint(g.code, 'You can choose up to ' + g.max + '. Untick one to swap.');
            }
        });

        // show / hide the gold hint under each group
        form.querySelectorAll('[data-hint-for]').forEach(function (p) {
            var list = hints[p.getAttribute('data-hint-for')];
            p.hidden = !list;
            p.textContent = list ? list.join(' ') : '';
        });
    }

    /* ================================================================
       4. Live price
       ================================================================ */
    function selections() {
        var out = {};
        state.cat.groups.forEach(function (g) {
            var picked = Array.prototype.filter.call(
                document.querySelectorAll('input[name="' + g.code + '"]'),
                function (i) { return i.checked; }
            ).map(function (i) { return i.value; });
            out[g.code] = g.selection === 'single' ? (picked[0] || '') : picked;
        });
        return out;
    }

    function recalc(animate) {
        var base = cents(state.cat.product.basePrice);
        var unit = base;
        var labels = [];
        var list = $('breakdown');
        list.textContent = '';

        var li = make('li');
        li.appendChild(make('span', null, state.cat.product.name));
        li.appendChild(make('span', null, rm(base)));
        list.appendChild(li);

        document.querySelectorAll('#customize-form .opt__input:checked').forEach(function (i) {
            var d = cents(i.getAttribute('data-delta'));
            unit += d;
            labels.push(i.getAttribute('data-label'));
            if (d > 0) {
                var row = make('li', 'is-sub');
                row.appendChild(make('span', null, i.getAttribute('data-label')));
                row.appendChild(make('span', null, '+' + rm(d)));
                list.appendChild(row);
            }
        });

        if (state.qty > 1) {
            var q = make('li');
            q.appendChild(make('span', null, rm(unit) + ' × ' + state.qty));
            q.appendChild(make('span', null, rm(unit * state.qty)));
            list.appendChild(q);
        }

        var total = rm(unit * state.qty);
        var totalEl = $('price-total');
        var changed = totalEl.textContent !== total;
        totalEl.textContent = total;
        $('buybar-total').textContent = total;
        $('summary-line').textContent = labels.length ? labels.join(' · ') : 'Served as it is';

        // tiny gold flash so the customer notices the price moved
        if (animate && changed) {
            totalEl.classList.remove('is-bump');
            void totalEl.offsetWidth;              // restart the transition
            totalEl.classList.add('is-bump');
            setTimeout(function () { totalEl.classList.remove('is-bump'); }, 450);
        }

        swapImage();
        $('qty').textContent = String(state.qty);
        $('qty-minus').disabled = state.qty <= state.cat.limits.qtyMin;
        $('qty-plus').disabled = state.qty >= state.cat.limits.qtyMax;
    }

    /* hot cup / iced cup art follows the Temperature choice */
    function swapImage() {
        var t = document.querySelector('input[name="temperature"]:checked');
        if (!t) { return; }
        var img = $('product-img');
        var want = 'assets/img/' + (t.value === 'hot' ? 'hot-latte.svg' : 'iced-latte.svg');
        if (img.getAttribute('src') === want) { return; }
        img.classList.add('is-swapping');
        setTimeout(function () {
            img.setAttribute('src', want);
            img.classList.remove('is-swapping');
        }, 160);
    }

    /* ================================================================
       5. Note + quantity
       ================================================================ */
    function checkNote() {
        var max = state.cat.limits.noteMax;
        var v = $('note').value.trim();
        var counter = $('note-count');
        counter.textContent = v.length + ' / ' + max;
        counter.classList.toggle('is-over', v.length > max);

        var msg = '';
        if (v.length > max) { msg = 'Barista note can be at most ' + max + ' characters.'; }
        else if (v !== '' && !NOTE_RE.test(v)) {
            msg = 'Use letters, numbers, spaces and . , ! ? \' - ( ) / only.';
        }
        UI.setFieldError('note', msg);
        return msg === '';
    }

    function changeQty(step) {
        var lim = state.cat.limits;
        state.qty = Math.min(lim.qtyMax, Math.max(lim.qtyMin, state.qty + step));
        UI.setFieldError('quantity', '');
        recalc(true);
    }

    /* ================================================================
       6. Who is ordering decides what "Add to cart" does
       ================================================================ */
    /* Sends the guest to the team's login page and back here afterwards.
       login.php only accepts a site-relative "next" starting with "/". */
    function goLogin() {
        ZUS.go('login.html?reason=login_required&next=' +
            encodeURIComponent('/product.html' + location.search));
    }

    function setCartMode(mode) {
        state.cartMode = mode;
        var note = $('cart-mode-note');
        var buttons = document.querySelectorAll('[data-add-to-cart]');
        note.hidden = true;
        note.className = 'alert alert--info';
        buttons.forEach(function (b) { b.disabled = false; });

        if (mode === 'login') {
            // SRS: a guest may VIEW only. The options and live price still
            // work, but the button leads to login instead of saving.
            note.hidden = false;
            note.textContent = 'You are browsing as a guest. Try the options and prices freely; log in or register to order.';
            buttons.forEach(function (b) { b.textContent = 'Log in to order'; });
        } else if (mode === 'blocked') {
            note.hidden = false;
            note.className = 'alert alert--warning';
            note.textContent = 'Staff and administrator accounts can view options but cannot order.';
            buttons.forEach(function (b) { b.disabled = true; });
        }
    }

    function addToCart() {
        if (state.cartMode === 'login') { goLogin(); return; }
        if (state.busy || state.cartMode === 'blocked') { return; }
        if (!checkNote()) { $('note').focus(); return; }

        // clear old errors
        state.cat.groups.forEach(function (g) { UI.setFieldError(g.code, ''); });
        UI.setFieldError('quantity', '');

        state.busy = true;
        var buttons = document.querySelectorAll('[data-add-to-cart]');
        buttons.forEach(function (b) { b.disabled = true; });

        // Only WHAT was chosen is sent - no price. ZUS.post adds the CSRF
        // token header and the session cookie.
        ZUS.post('api/cart-add.php', {
            product_id: state.cat.product.id,
            quantity: state.qty,
            selections: JSON.stringify(selections()),
            note: $('note').value.trim()
        }).then(function (data) {
            state.busy = false;
            buttons.forEach(function (b) { b.disabled = state.cartMode === 'blocked'; });

            if (data.httpStatus === 401) { goLogin(); return; }     // session expired / logged out
            if (!data.ok) {
                UI.showFieldErrors(data.fields || {});
                UI.toast('error', data.error || 'Could not add this drink.');
                return;
            }

            // The server's price is the real one. If it differs from the
            // preview (price changed in the database meanwhile) show it.
            var serverLine = cents(data.item.line_total);
            var shownLine = cents($('price-total').textContent.replace('RM ', ''));
            if (serverLine !== shownLine) {
                $('price-total').textContent = rm(serverLine);
                $('buybar-total').textContent = rm(serverLine);
                UI.flash('warning', 'The price was updated by the outlet: ' + rm(serverLine) + '.');
            }

            UI.toast('success', state.qty + ' × ' + data.item.name + ' added (' +
                rm(serverLine) + '). Cart: ' + data.cart.count + ' item' +
                (data.cart.count === 1 ? '' : 's') + ', ' + rm(cents(data.cart.subtotal)) + '.');
            $('after-add').hidden = false;
            document.querySelectorAll('#after-add [data-needs-perm]').forEach(function (a) {
                a.hidden = !ZUS.can(a.getAttribute('data-needs-perm'));
            });
        });
    }

    /* ================================================================
       7. Outlet chip (FR-04 summary on the product page)
       ================================================================ */
    function loadOutletChip() {
        Promise.all([ZUS.get('api/fulfilment.php'), ZUS.get('api/outlets.php')]).then(function (res) {
            var f = res[0].ok ? res[0].fulfilment : null;
            if (!f) { return; }
            var outlet = (res[1].outlets || []).filter(function (o) { return o.id === f.outlet_id; })[0];
            var box = $('outlet-chip-text');
            box.textContent = '';
            box.appendChild(make('strong', null,
                (f.mode === 'pickup' ? 'Pickup at ' : 'Delivery from ') + f.outlet_name));
            box.appendChild(document.createTextNode(
                f.mode === 'pickup'
                    ? 'Ready in about ' + (outlet ? outlet.prep.minutes : f.prep_minutes) + ' min'
                    : 'To ' + f.area + ' · about ' + f.eta_minutes + ' min'));
            if (outlet) {
                var badge = make('span',
                    'badge ' + (outlet.status.code === 'open' ? 'badge--ok'
                        : outlet.status.code === 'closing_soon' ? 'badge--warn' : 'badge--err'),
                    outlet.status.label);
                $('outlet-chip').insertBefore(badge, $('outlet-chip').lastElementChild);
            }
            $('outlet-chip').lastElementChild.textContent = 'Change';
        });
    }

    /* ================================================================
       8. Start
       ================================================================ */
    function load(id) {
        $('customizer').hidden = false;
        ZUS.get('api/product-options.php', { id: id }).then(function (data) {
            if (!data.ok) {
                $('customizer').hidden = true;
                UI.flash('error', data.error || 'This item could not be loaded.');
                showPicker();
                return;
            }
            state.cat = data;
            renderProduct(data);
            loadOutletChip();
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var form = $('customize-form');

        // One listener on the form catches every chip (event delegation),
        // including chips created after the page loaded.
        form.addEventListener('change', function (e) {
            if (!state.cat || !e.target.classList.contains('opt__input')) { return; }
            UI.setFieldError(e.target.name, '');
            applyRules();
            recalc(true);
        });
        form.addEventListener('submit', function (e) { e.preventDefault(); addToCart(); });

        $('note').addEventListener('input', function () { if (state.cat) { checkNote(); } });
        $('qty-minus').addEventListener('click', function () { changeQty(-1); });
        $('qty-plus').addEventListener('click', function () { changeQty(1); });
        document.querySelectorAll('[data-add-to-cart]').forEach(function (b) {
            b.addEventListener('click', addToCart);
        });

        // Wait for api/session.php first: on a first visit it creates the
        // session cookie, so the calls below join that session instead of
        // each starting their own (which would make the CSRF token mismatch).
        var id = UI.query('id');
        ZUS.session().then(function () {
            if (/^[1-9]\d{0,6}$/.test(id)) { load(id); } else { showPicker(); }
        });
    });
})();
