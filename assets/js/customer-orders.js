
(function () {
    'use strict';

    const orderList = document.querySelector('[data-order-list]');

    // Only run on the customer order history page.
    if (!orderList) return;

    const emptyState = document.querySelector('[data-order-empty]');
    const template = document.querySelector('#customer-order-card-template');

    if (!template || !emptyState) return;

    const baseUrl = document.querySelector('meta[name="base-url"]')?.content || '';

    function formatDate(value) {
        const date = new Date(value);

        if (Number.isNaN(date.getTime())) {
            return value || '';
        }

        return date.toLocaleString('en-MY', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
            hour: 'numeric',
            minute: '2-digit'
        });
    }

    function createOrderCard(order) {
        const card = template.content.firstElementChild.cloneNode(true);

        card.dataset.orderStatus = order.status;

        card.querySelector('.order-history__number').textContent =
            order.code || 'Order';

        card.querySelector('.order-history__date').textContent =
            formatDate(order.placedAt);

        card.querySelector('.order-history__status').textContent =
            order.status || 'Unknown';

        card.querySelector('[data-order-outlet]').textContent =
            order.outletName || 'Outlet unavailable';

        card.querySelector('[data-order-fulfilment]').textContent =
            order.modeLabel || order.mode || '';

        card.querySelector('[data-order-total]').textContent =
            'RM ' + Number(order.total || 0).toFixed(2);

        const itemsList = card.querySelector('[data-order-items]');

        (order.items || []).forEach(function (item) {
            const li = document.createElement('li');

            const name = document.createElement('span');
            name.textContent = item.name || 'Item';

            const quantity = document.createElement('span');
            quantity.textContent = ' × ' + item.quantity;

            const summary = document.createElement('small');
            summary.textContent = item.summary || '';

            li.append(name, quantity);

            if (item.summary) {
                li.append(document.createElement('br'), summary);
            }

            itemsList.appendChild(li);
        });

        return card;
    }

    async function loadOrders() {
        orderList.textContent = 'Loading your orders...';

        try {
            const response = await fetch(
                baseUrl + '/api/customer-orders.php',
                {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json'
                    }
                }
            );

            const result = await response.json();

            if (!response.ok || !result.ok) {
                throw new Error(result.message || 'Unable to load orders.');
            }

            orderList.replaceChildren();

            const orders = result.orders || [];

            if (orders.length === 0) {
                emptyState.hidden = false;
                return;
            }

            emptyState.hidden = true;

            orders.forEach(function (order) {
                orderList.appendChild(createOrderCard(order));
            });

        } catch (error) {
            orderList.textContent =
                error.message || 'Unable to load your orders. Please try again.';
        }
    }

    loadOrders();
})();
