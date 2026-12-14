/* =====================================================================
   checkout.js - FR-06 simulated checkout & payment
   Owner: Member 5 - Darrel Deo Jaip (106946)

   The Pay button is disabled on the first click. The server still
   refuses a second order if the same token is posted twice (NFR-03).
   Decline and cancel leave the cart in place and ask for a fresh token.
   Order text is written with textContent (no innerHTML of server data).
   ===================================================================== */
(function () {
    'use strict';

    var state = { token: null, inflight: false, payable: false };

    function $(id) { return document.getElementById(id); }

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) { node.className = className; }
        if (text !== undefined && text !== null) { node.textContent = text; }
        return node;
    }

    function rm(amount) { return 'RM ' + (amount || '0.00'); }

    function safeImage(name) {
        return /^[a-z0-9-]{1,50}\.svg$/.test(String(name || '')) ? name : 'logo-monogram.svg';
    }

    function show(id, on) {
        var node = $(id);
        if (node) { node.hidden = !on; }
    }

    function banner(type, message) {
        var host = $('ck-banner');
        if (!host) { return; }
        host.textContent = '';
        if (!message) { return; }
        var wrap = document.createElement('div');
        wrap.innerHTML = UI.alertHtml(type, message);
        if (wrap.firstChild) { host.appendChild(wrap.firstChild); }
    }

    function setBusy(on) {
        state.inflight = on;
        var pay = $('pay-btn');
        var cancel = $('cancel-btn');
        if (pay) { pay.disabled = on; }
        if (cancel) { cancel.disabled = on; }
        document.querySelectorAll('[data-demo-card]').forEach(function (btn) {
            btn.disabled = on;
        });
    }

    function renderItems(items) {
        var host = $('ck-items');
        host.textContent = '';
        if (!items || !items.length) {
            host.appendChild(el('p', 'muted', 'Nothing in the cart yet.'));
            return;
        }
        items.forEach(function (item) {
            var row = el('article', 'checkout-line');
            var img = document.createElement('img');
            img.src = ZUS.url('assets/img/' + safeImage(item.image));
            img.alt = '';
            img.width = 68;
            img.height = 68;
            var meta = el('div', 'checkout-line__meta');
            meta.appendChild(el('h3', null, item.quantity + ' × ' + item.name));
            meta.appendChild(el('p', 'small muted', item.summary || ''));
            if (item.note) { meta.appendChild(el('p', 'small', 'Note: ' + item.note)); }
            if (item.priceChanged) {
                meta.appendChild(el('p', 'small', 'Price updated to today’s menu.'));
            }
            row.appendChild(img);
            row.appendChild(meta);
            row.appendChild(el('span', 'checkout-line__price', rm(item.lineTotal)));
            host.appendChild(row);
        });
    }

    function renderTotals(data) {
        var host = $('ck-totals');
        host.textContent = '';
        host.className = 'checkout-totals';
        function row(label, value, total) {
            var p = el('p', total ? 'is-total' : null);
            p.appendChild(el('span', null, label));
            p.appendChild(el('strong', null, value));
            host.appendChild(p);
        }
        row('Subtotal', rm(data.subtotal), false);
        row('Delivery', data.deliveryFee === '0.00' ? 'RM 0.00' : rm(data.deliveryFee), false);
        row('Total', rm(data.total), true);
    }

    function renderFulfilment(f) {
        var section = $('ck-fulfil');
        var body = $('ck-fulfil-body');
        body.textContent = '';
        if (!f) {
            section.hidden = true;
            return;
        }
        section.hidden = false;
        body.appendChild(el('p', null, f.modeLabel + ' · ' + f.outletName));
        body.appendChild(el('p', 'small muted', f.outletAddress || ''));
        if (f.mode === 'delivery') {
            var who = f.recipientName ? f.recipientName + ' · ' : '';
            body.appendChild(el('p', null, who + (f.addressLine || '') + ', ' + (f.postcode || '')));
            if (f.area) { body.appendChild(el('p', 'small muted', f.area)); }
            body.appendChild(el('p', 'small', f.freeDelivery
                ? 'Delivery fee waived.'
                : 'Delivery fee ' + rm(f.fee) + '.'));
            body.appendChild(el('p', 'small muted', 'About ' + f.etaMinutes + ' min.'));
        } else {
            body.appendChild(el('p', 'small muted', 'Ready in about ' + f.prepMinutes + ' min.'));
        }
    }

    function showQuote(data, keepBanner) {
        show('ck-loading', false);
        show('ck-stage', true);
        show('ck-done', false);
        state.token = data.token || null;
        state.payable = !!data.payable;
        renderItems(data.items || []);
        renderTotals(data);
        renderFulfilment(data.fulfilment);
        show('ck-pay', state.payable);
        show('ck-next', !state.payable);
        if (!keepBanner && data.message) {
            banner(data.payable ? 'info' : 'warning', data.message);
        }
        if (!keepBanner && data.payable && !data.message) {
            banner('', '');
        }
    }

    function loadQuote(keepBanner) {
        if (!keepBanner) {
            show('ck-loading', true);
            show('ck-stage', false);
        }
        return ZUS.get('api/checkout.php').then(function (data) {
            if (data.httpStatus === 401) {
                ZUS.go('login.html?next=' + encodeURIComponent('customer/checkout.php'));
                return;
            }
            if (!data.ok) {
                show('ck-loading', false);
                banner('error', data.error || 'Could not load checkout.');
                return;
            }
            showQuote(data, !!keepBanner);
        });
    }

    function showDone(order, message, duplicate) {
        show('ck-loading', false);
        show('ck-stage', false);
        show('ck-done', true);
        if (duplicate) { banner('info', message); }
        else { banner('success', message); }

        var host = $('ck-done');
        host.textContent = '';
        host.appendChild(el('p', 'kicker', 'Order confirmed'));
        host.appendChild(el('h2', 'checkout-code', '#' + order.code));
        host.appendChild(el('p', null, order.placedAt + ' · ' + order.status));
        host.appendChild(el('p', 'muted', order.modeLabel + ' at ' + order.outletName));
        if (order.address) { host.appendChild(el('p', null, order.address)); }
        if (order.recipientName) { host.appendChild(el('p', 'small muted', 'For ' + order.recipientName)); }

        (order.items || []).forEach(function (item) {
            var row = el('article', 'checkout-line');
            var meta = el('div', 'checkout-line__meta');
            meta.appendChild(el('h3', null, item.quantity + ' × ' + item.name));
            meta.appendChild(el('p', 'small muted', item.summary || ''));
            row.appendChild(meta);
            row.appendChild(el('span', 'checkout-line__price', rm(item.lineTotal)));
            host.appendChild(row);
        });

        var totals = el('div', 'checkout-totals');
        function moneyRow(label, value, total) {
            var p = el('p', total ? 'is-total' : null);
            p.appendChild(el('span', null, label));
            p.appendChild(el('strong', null, value));
            totals.appendChild(p);
        }
        moneyRow('Subtotal', rm(order.subtotal), false);
        moneyRow('Delivery', rm(order.deliveryFee), false);
        moneyRow('Total', rm(order.total), true);
        host.appendChild(totals);
        host.appendChild(el('p', 'small muted u-mt-08',
            'Simulated card ending ' + order.paymentLast4 + '. No real charge was made.'));

        var actions = el('div', 'actions u-mt');
        var again = el('a', 'btn btn--primary btn--pill', 'Order another drink');
        again.href = ZUS.url('product.html');
        var history = el('a', 'btn btn--ghost btn--pill', 'My orders');
        history.href = ZUS.url('customer/orders.php');
        actions.appendChild(again);
        actions.appendChild(history);
        host.appendChild(actions);

        if (order.code && /^ZUS\d{9,10}$/.test(order.code)) {
            history.replaceState(null, '', ZUS.url('customer/checkout.php') + '?order=' + encodeURIComponent(order.code));
        }
    }

    function loadConfirmation(code) {
        show('ck-loading', true);
        ZUS.get('api/checkout.php', { order: code }).then(function (data) {
            if (!data.ok || !data.order) {
                banner('warning', data.error || 'That confirmation could not be opened.');
                loadQuote(true);
                return;
            }
            showDone(data.order, 'Order ' + data.order.code + ' is confirmed. No real charge was made.', false);
        });
    }

    function post(action, body) {
        if (state.inflight) { return; }
        if (!state.token) {
            UI.toast('error', 'Checkout is still loading.');
            return;
        }
        setBusy(true);
        body.action = action;
        body.token = state.token;
        ZUS.post('api/checkout.php', body).then(function (data) {
            if (data.httpStatus === 401) {
                ZUS.go('login.html');
                return;
            }
            if (data.ok && data.outcome === 'paid' && data.order) {
                setBusy(false);
                showDone(data.order, data.message, !!data.duplicate);
                return;
            }
            if (data.ok && data.cartKept) {
                banner(data.outcome === 'failed' ? 'error' : 'warning', data.message);
                UI.clearFieldErrors($('pay-form'));
                loadQuote(true).then(function () { setBusy(false); });
                return;
            }
            setBusy(false);
            UI.showFieldErrors(data.fields || {});
            banner('error', data.error || 'Payment was not taken.');
            if (data.httpStatus === 409) {
                loadQuote(true);
            }
        });
    }

    function wire() {
        var form = $('pay-form');
        if (!form) { return; }

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            UI.clearFieldErrors(form);
            var values = UI.formData(form);
            var errors = clientErrors(values);
            if (Object.keys(errors).length) {
                UI.showFieldErrors(errors);
                return;
            }
            post('pay', values);
        });

        $('cancel-btn').addEventListener('click', function () {
            post('cancel', {});
        });

        document.querySelectorAll('[data-demo-card]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                $('card_number').value = btn.getAttribute('data-demo-card').replace(/(\d{4})(?=\d)/g, '$1 ').trim();
                if (!$('card_expiry').value) { $('card_expiry').value = '12/30'; }
                if (!$('card_cvc').value) { $('card_cvc').value = '123'; }
                if (!$('card_name').value.trim()) {
                    var who = document.querySelector('.user-menu__name');
                    if (who) { $('card_name').value = who.textContent.trim(); }
                }
                UI.setFieldError('card_number', '');
                $('card_number').focus();
            });
        });

        var code = UI.query('order');
        if (/^ZUS\d{9,10}$/.test(code)) {
            loadConfirmation(code);
        } else {
            loadQuote(false);
        }
    }

    function clientErrors(values) {
        var errors = {};
        if (window.Rules) {
            var nameError = Rules.checkName(values.card_name || '');
            if (nameError) { errors.card_name = nameError; }
        } else if (!values.card_name) {
            errors.card_name = 'Name on card is required.';
        }
        var pan = String(values.card_number || '').replace(/\D/g, '');
        if (pan.length !== 16) {
            errors.card_number = 'Enter the 16-digit demo card number.';
        } else if (pan !== '4242424242424242' && pan !== '4000000000000002') {
            errors.card_number = 'Use a demo card: 4242 4242 4242 4242 or 4000 0000 0000 0002.';
        }
        if (!/^(0[1-9]|1[0-2])\/\d{2}$/.test(String(values.card_expiry || '').trim())) {
            errors.card_expiry = 'Enter an expiry as MM/YY.';
        }
        if (!/^\d{3}$/.test(values.card_cvc || '')) {
            errors.card_cvc = 'Enter the 3-digit security code.';
        }
        return errors;
    }

    document.addEventListener('DOMContentLoaded', wire);
})();
