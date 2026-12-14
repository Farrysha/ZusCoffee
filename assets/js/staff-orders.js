
(() => {
  'use strict';

  const queue = document.querySelector('[data-order-queue]');

  // This script is shared by workspace pages.
  if (!queue) return;

  const template = document.querySelector('#staff-order-card-template');
  const emptyState = document.querySelector('[data-queue-empty]');

  const escapeHtml = (value) =>
    String(value ?? '').replace(/[&<>"']/g, (char) => ({
      '&': '&amp;',
      '<': '&lt;',
      '>': '&gt;',
      '"': '&quot;',
      "'": '&#039;',
    })[char]);

  const formatDate = (value) => {
    if (!value) return '';
    const date = new Date(value.replace(' ', 'T'));
    return Number.isNaN(date.getTime())
      ? value
      : date.toLocaleString();
  };

  const renderItems = (items) => {
    if (!items.length) return '<p>No item details available.</p>';

    return items.map((item) => `
      <div class="order-card__item">
        <strong>${escapeHtml(item.name)} × ${Number(item.quantity)}</strong>
        ${item.summary ? `<p>${escapeHtml(item.summary)}</p>` : ''}
        ${item.note ? `<p>Note: ${escapeHtml(item.note)}</p>` : ''}
      </div>
    `).join('');
  };

  const renderOrder = (order) => {
    const card = template.content.firstElementChild.cloneNode(true);

    card.dataset.orderStatus = order.status;
    card.dataset.orderId = order.id;

    card.querySelector('.order-card__number').textContent =
      order.code || `Order #${order.id}`;

    card.querySelector('.order-card__date').textContent =
      formatDate(order.placedAt);

    card.querySelector('.order-card__status').textContent =
      order.status;

    card.querySelector('[data-order-customer]').textContent =
      order.customerName || 'Customer';

    card.querySelector('[data-order-fulfilment]').textContent =
      order.modeLabel || order.mode;

    card.querySelector('[data-order-items]').innerHTML =
      renderItems(order.items || []);

    card.querySelector('[data-order-total]').textContent =
      `RM ${Number(order.total).toFixed(2)}`;

    const actions = card.querySelector('[data-order-actions]');
    const nextStatus = {
      Pending: 'Preparing',
      Preparing: 'Ready',
      Ready: 'Completed',
    }[order.status];

    if (nextStatus) {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'button button--primary';
      button.textContent = `Mark as ${nextStatus}`;
      button.dataset.nextStatus = nextStatus;
      button.dataset.orderId = order.id;
      actions.appendChild(button);
    } else {
      actions.textContent = 'Order completed';
    }

    return card;
  };

  const loadOrders = async () => {
    queue.innerHTML = '';

    try {
      const response = await fetch(
        '/zus/api/staff-orders.php',
        { credentials: 'same-origin' }
      );

      const data = await response.json();

      if (!response.ok || !data.ok) {
        throw new Error(data.message || 'Unable to load orders.');
      }

      data.orders.forEach((order) => {
        queue.appendChild(renderOrder(order));
      });

      if (emptyState) {
        emptyState.hidden = data.orders.length > 0;
      }
    } catch (error) {
      queue.textContent = error.message;
      if (emptyState) emptyState.hidden = true;
    }
  };

  queue.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-next-status]');

    if (!button) return;

    button.disabled = true;

    try {
      const sessionResponse = await fetch(
        '/zus/api/session.php',
        { credentials: 'same-origin' }
      );

      const session = await sessionResponse.json();

      const response = await fetch(
        '/zus/api/staff-order-status.php',
        {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': session.csrfToken,
          },
          body: JSON.stringify({
            orderId: Number(button.dataset.orderId),
            status: button.dataset.nextStatus,
          }),
        }
      );

      const data = await response.json();

      if (!response.ok || !data.ok) {
        throw new Error(data.message || 'Unable to update status.');
      }

      await loadOrders();
    } catch (error) {
      alert(error.message);
      button.disabled = false;
    }
  });

  loadOrders();
})();
