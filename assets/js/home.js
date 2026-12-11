/* home.js - the permission list and role chip on index.html. */
(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        ZUS.session().then(function (session) {
            var chip = document.querySelector('[data-field="roleChip"]');
            if (chip) {
                chip.className = 'chip chip--' + session.role;
                chip.textContent = session.roleLabel;
            }

            var list = document.querySelector('[data-permissions]');
            if (!list) { return; }

            // show every permission in the system, striking out the ones this
            // role does not hold - the clearest way to demonstrate NFR-02
            ZUS.get('api/session.php').then(function () {
                var all = ['account.register', 'audit.view', 'cart.manage', 'cart.preview',
                           'catalog.view', 'checkout.submit', 'member.suspend', 'member.view',
                           'order.update_status', 'order.view_all', 'order.view_own',
                           'orderqueue.view', 'outlet.select', 'product.customize',
                           'product.manage', 'profile.edit', 'receipt.view_own', 'report.view'];
                list.innerHTML = all.map(function (p) {
                    var has = session.permissions.indexOf(p) > -1;
                    return '<li class="' + (has ? '' : 'denied') + '">' + UI.esc(p) + '</li>';
                }).join('');
            });
        });
    });
})();
