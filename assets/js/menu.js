/* =====================================================================
   menu.js - FR-02 storefront browsing
   Loads drinks from api/catalog.php. Search and category filters redraw
   the grid in place (no full page reload). Card text uses textContent.
   ===================================================================== */
(function () {
    'use strict';

    var grid = document.getElementById('menu-grid') || document.getElementById('featured-grid');
    if (!grid) { return; }

    var featured = grid.id === 'featured-grid';
    var limit = parseInt(grid.getAttribute('data-menu-limit') || '0', 10);
    var search = document.getElementById('menu-q');
    var count = document.getElementById('menu-count');
    var empty = document.getElementById('menu-empty');
    var pills = document.querySelectorAll('[data-category]');
    var state = { category: '', q: '' };
    var timer = null;

    function safeImage(name) {
        return /^[a-z0-9-]{1,50}\.svg$/.test(String(name || '')) ? name : 'logo-monogram.svg';
    }

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) { node.className = className; }
        if (text !== undefined && text !== null) { node.textContent = text; }
        return node;
    }

    function readUrl() {
        var params = new URLSearchParams(location.search);
        state.q = params.get('q') || '';
        state.category = params.get('c') || '';
        if (search) { search.value = state.q; }
        markPill();
    }

    function markPill() {
        pills.forEach(function (pill) {
            var on = pill.getAttribute('data-category') === state.category;
            if (on) { pill.setAttribute('aria-current', 'true'); }
            else { pill.removeAttribute('aria-current'); }
        });
    }

    function writeUrl() {
        if (featured) { return; }
        var params = new URLSearchParams();
        if (state.category) { params.set('c', state.category); }
        if (state.q) { params.set('q', state.q); }
        var next = 'menu.html' + (params.toString() ? '?' + params.toString() : '');
        history.replaceState(null, '', next);
    }

    function render(products) {
        grid.textContent = '';
        var shown = products.filter(function (p) {
            return featured ? p.available : true;
        });
        if (limit > 0) { shown = shown.slice(0, limit); }

        if (count) {
            count.textContent = shown.length === 1 ? '1 item' : shown.length + ' items';
        }
        if (empty) { empty.hidden = shown.length > 0; }

        shown.forEach(function (p) {
            var card = el('article', 'menu-card' + (p.available ? '' : ' is-off'));
            var img = document.createElement('img');
            img.src = ZUS.url('assets/img/' + safeImage(p.image));
            img.alt = '';
            img.width = 280;
            img.height = 180;
            card.appendChild(img);

            var body = el('div', 'menu-card__body');
            body.appendChild(el('p', 'kicker', p.categoryLabel));
            body.appendChild(el('h3', null, p.name));
            body.appendChild(el('p', 'muted small', p.description));
            var row = el('div', 'menu-card__row');
            row.appendChild(el('span', 'menu-card__price', 'From RM ' + p.basePrice));
            row.appendChild(el('span', p.available ? 'badge badge--ok' : 'badge badge--neutral', p.availability));
            body.appendChild(row);

            if (p.available) {
                var link = el('a', 'btn btn--primary btn--sm btn--pill', 'Customise');
                link.href = ZUS.url('product.html?id=' + p.id);
                body.appendChild(link);
            } else {
                body.appendChild(el('p', 'small muted', 'Not available to order.'));
            }
            card.appendChild(body);
            grid.appendChild(card);
        });
    }

    function load() {
        var params = {};
        if (!featured && state.category) { params.category = state.category; }
        if (!featured && state.q) { params.q = state.q; }
        ZUS.get('api/catalog.php', params).then(function (data) {
            if (!data.ok) {
                grid.textContent = '';
                grid.appendChild(el('p', 'muted', data.error || 'The menu could not be loaded.'));
                if (empty) { empty.hidden = true; }
                return;
            }
            render(data.products || []);
        });
    }

    if (!featured) {
        readUrl();
        pills.forEach(function (pill) {
            pill.addEventListener('click', function () {
                state.category = pill.getAttribute('data-category') || '';
                markPill();
                writeUrl();
                load();
            });
        });
        if (search) {
            search.addEventListener('input', function () {
                state.q = search.value.trim();
                clearTimeout(timer);
                timer = setTimeout(function () {
                    writeUrl();
                    load();
                }, 250);
            });
        }
        var form = document.getElementById('menu-search-form');
        if (form) {
            form.addEventListener('submit', function (event) {
                event.preventDefault();
                state.q = search ? search.value.trim() : '';
                writeUrl();
                load();
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', load);
    } else {
        load();
    }
})();
