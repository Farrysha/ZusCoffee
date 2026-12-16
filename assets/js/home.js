/* home.js - role-aware wording on index.html.
   Guests keep the static copy. A signed-in visit replaces the hero
   actions with the page that role actually uses. */
(function () {
    'use strict';

    function link(href, className, text) {
        var a = document.createElement('a');
        a.className = className;
        a.href = ZUS.url(href);
        a.textContent = text;
        return a;
    }

    function firstName(session) {
        var full = session.user && session.user.name ? String(session.user.name) : '';
        var part = full.trim().split(/\s+/)[0];
        return part || '';
    }

    function start() {
        var kicker = document.getElementById('home-kicker');
        var lead = document.getElementById('home-lead');
        var actions = document.getElementById('home-actions');
        if (!kicker || !lead || !actions) { return; }

        ZUS.session().then(function (session) {
            if (!session || !session.loggedIn) { return; }

            var name = firstName(session);
            kicker.textContent = name ? ('Hello, ' + name) : 'Welcome back';
            actions.textContent = '';

            if (session.role === 'staff') {
                lead.textContent = 'New orders for your outlet are in the queue. A paid order arrives as Pending.';
                actions.appendChild(link('staff/orders.php', 'btn btn--primary btn--pill', 'Order queue'));
                actions.appendChild(link('menu.html', 'btn btn--ghost btn--pill', 'Browse the menu'));
                return;
            }

            if (session.role === 'admin') {
                lead.textContent = 'Products, members and the sales report are in the admin area.';
                actions.appendChild(link('admin/dashboard.php', 'btn btn--primary btn--pill', 'Admin'));
                actions.appendChild(link('menu.html', 'btn btn--ghost btn--pill', 'Browse the menu'));
                return;
            }

            lead.textContent = 'Start from the menu. After you pay, the order is listed under My orders.';
            actions.appendChild(link('menu.html', 'btn btn--primary btn--pill', 'Browse the menu'));
            actions.appendChild(link('customer/orders.php', 'btn btn--ghost btn--pill', 'My orders'));
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
