/* =====================================================================
   admin-products.js - FR-08 product catalogue: list, add, edit, activate/deactivate and delete.
   Everything updates in place via api/ (LU4, no page reload).
   Server data is always passed through UI.esc() before it is written
   into the page (XSS, requirement 7).
   ===================================================================== */
(function () {
    'use strict';

    var page = document.querySelector('[data-page="products"]');
    if (!page) { return; }

    var PER_PAGE = 15;
    var state = { q: '', category: '', status: '', page: 1 };
    var byId = {};       // products on screen, so Edit can pre-fill the form
    var timer;

    var body = document.querySelector('[data-products-body]');
    var pager = document.querySelector('[data-products-pager]');
    var totalEl = document.querySelector('[data-products-total]');
    var formCard = document.querySelector('[data-product-form-card]');
    var form = document.querySelector('[data-product-form]');
    var formTitle = document.querySelector('[data-form-title]');
    var submitBtn = document.querySelector('[data-product-submit]');
    var imageSelect = document.getElementById('pf-image');

    /* ---------- list ---------- */
    function badge(active) {
        return active
            ? '<span class="badge badge--ok">Active</span>'
            : '<span class="badge badge--warn">Inactive</span>';
    }

    function render(data) {
        totalEl.textContent = data.total + ' product(s) found.';
        byId = {};

        if (!data.products.length) {
            body.innerHTML = '<tr><td colspan="6" class="cell-empty">No products match this filter.</td></tr>';
        } else {
            body.innerHTML = data.products.map(function (p, i) {
                byId[p.id] = p;
                var n = (data.page - 1) * PER_PAGE + i + 1;
                return '<tr data-product="' + p.id + '">' +
                    '<td>' + n + '</td>' +
                    '<td><strong>' + UI.esc(p.name) + '</strong></td>' +
                    '<td>' + UI.esc(Fmt.cap(p.category)) + '</td>' +
                    '<td>' + UI.esc(p.basePrice) + '</td>' +
                    '<td>' + badge(p.active) + '</td>' +
                    '<td>' +
                        '<button type="button" class="btn btn--ghost btn--sm" data-edit="' + p.id + '">Edit</button> ' +
                        '<button type="button" class="btn btn--ghost btn--sm" data-toggle="' + p.id + '">' + (p.active ? 'Deactivate' : 'Activate') + '</button> ' +
                        '<button type="button" class="btn btn--ghost btn--sm" data-delete="' + p.id + '">Delete</button>' +
                    '</td>' +
                '</tr>';
            }).join('');
        }

        pager.innerHTML = data.pages > 1
            ? (data.page > 1 ? '<button type="button" class="btn btn--ghost btn--sm" data-page="' + (data.page - 1) + '">Previous</button>' : '') +
              '<span class="muted">Page ' + data.page + ' of ' + data.pages + '</span>' +
              (data.page < data.pages ? '<button type="button" class="btn btn--ghost btn--sm" data-page="' + (data.page + 1) + '">Next</button>' : '')
            : '';
    }

    function fillImages(images) {
        if (imageSelect.options.length) { return; }   // only once
        imageSelect.innerHTML = images.map(function (f) {
            return '<option value="' + UI.esc(f) + '">' + UI.esc(f) + '</option>';
        }).join('');
    }

    function load() {
        body.innerHTML = '<tr><td colspan="6" class="cell-empty">Loading&hellip;</td></tr>';
        ZUS.get('api/admin-products.php', state).then(function (data) {
            if (!data.ok) {
                body.innerHTML = '<tr><td colspan="6" class="cell-empty">' +
                    UI.esc(data.error || 'Could not load products.') + '</td></tr>';
                return;
            }
            fillImages(data.images || []);
            render(data);
        });
    }

    /* ---------- form ---------- */
    function showErrors(fields) {
        form.querySelectorAll('[data-error-for]').forEach(function (el) {
            var msg = (fields && fields[el.getAttribute('data-error-for')]) || '';
            el.textContent = msg;
            var shell = el.parentNode.querySelector('.input-shell');
            if (shell) { shell.classList.toggle('input-shell--invalid', msg !== ''); }
        });
    }

    function openForm(p) {
        showErrors({});
        form.reset();
        form.elements.id.value = p ? p.id : '';
        form.elements.name.value = p ? p.name : '';
        form.elements.category.value = p ? p.category : '';
        form.elements.base_price.value = p ? p.basePrice : '';
        form.elements.description.value = p ? (p.description || '') : '';
        form.elements.is_active.checked = p ? p.active : true;
        if (imageSelect.options.length) {
            imageSelect.value = p && p.image ? p.image : 'logo-monogram.svg';
        }
        formTitle.textContent = p ? 'Edit product' : 'Add product';
        formCard.hidden = false;
        form.elements.name.focus();
        formCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    function closeForm() { formCard.hidden = true; }

    // quick checks for instant feedback; the server repeats every rule
    function check(v) {
        var f = {};
        if (!/^[\p{L}\p{N} &'().,\-]{2,100}$/u.test(v.name)) {
            f.name = "Use 2-100 letters, numbers or . , & ( ) ' - only.";
        }
        if (!v.category) { f.category = 'Choose a category.'; }
        if (!/^\d{1,3}(\.\d{1,2})?$/.test(v.base_price) || parseFloat(v.base_price) <= 0) {
            f.base_price = 'Enter a price from 0.01 to 999.99.';
        }
        return f;
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var v = {
            id: form.elements.id.value,
            name: form.elements.name.value.trim(),
            category: form.elements.category.value,
            base_price: form.elements.base_price.value.trim(),
            description: form.elements.description.value.trim(),
            image: imageSelect.value,
            is_active: form.elements.is_active.checked ? '1' : '0'
        };
        var problems = check(v);
        showErrors(problems);
        if (Object.keys(problems).length) { return; }

        submitBtn.disabled = true;
        ZUS.post('api/admin-product-save.php', v).then(function (data) {
            submitBtn.disabled = false;
            if (!data.ok) {
                showErrors(data.fields || {});
                UI.toast('error', data.error || 'Could not save the product.');
                return;
            }
            UI.toast('success', data.message);
            closeForm();
            load();
        });
    });

    /* ---------- events ---------- */
    document.querySelector('[data-product-new]').addEventListener('click', function () { openForm(null); });
    document.querySelector('[data-product-cancel]').addEventListener('click', closeForm);

    function act(url, payload) {
        return ZUS.post(url, payload).then(function (data) {
            if (!data.ok) { UI.toast('error', data.error || 'Something went wrong.'); return; }
            UI.toast('success', data.message);
            load();
        });
    }

    body.addEventListener('click', function (e) {
        var edit = e.target.closest('[data-edit]');
        var toggle = e.target.closest('[data-toggle]');
        var del = e.target.closest('[data-delete]');

        if (edit) {
            var p = byId[edit.getAttribute('data-edit')];
            if (p) { openForm(p); }
        } else if (toggle) {
            var t = byId[toggle.getAttribute('data-toggle')];
            if (t) { act('api/admin-product-status.php', { id: t.id, is_active: t.active ? '0' : '1' }); }
        } else if (del) {
            // two-click confirm, no pop-up dialog: first click arms, second deletes
            if (del.getAttribute('data-armed') !== '1') {
                del.setAttribute('data-armed', '1');
                del.textContent = 'Sure?';
                setTimeout(function () {
                    del.removeAttribute('data-armed');
                    del.textContent = 'Delete';
                }, 4000);
                return;
            }
            act('api/admin-product-delete.php', { id: del.getAttribute('data-delete') });
        }
    });

    document.getElementById('product-search').addEventListener('input', function (e) {
        clearTimeout(timer);
        var value = e.target.value;
        timer = setTimeout(function () { state.q = value.trim(); state.page = 1; load(); }, 250);
    });
    document.getElementById('product-category').addEventListener('change', function (e) {
        state.category = e.target.value; state.page = 1; load();
    });
    document.getElementById('product-status').addEventListener('change', function (e) {
        state.status = e.target.value; state.page = 1; load();
    });
    pager.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-page]');
        if (!btn) { return; }
        state.page = parseInt(btn.getAttribute('data-page'), 10) || 1;
        load();
    });

    load();
})();
