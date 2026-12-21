(() => {
    'use strict';

    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    const notify = (type, message) => {
        if (window.Botble) {
            if (type === 'success' && typeof window.Botble.showSuccess === 'function') return window.Botble.showSuccess(message);
            if (type === 'error' && typeof window.Botble.showError === 'function') return window.Botble.showError(message);
        }
        alert(message);
    };
    const post = async (url, data) => {
        const response = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf(),
            },
            body: JSON.stringify(data),
        });
        const json = await response.json().catch(() => ({}));
        if (!response.ok || json.error) throw new Error(json.message || 'Courier request failed.');
        return json;
    };

    const extractOrderId = (row) => {
        const direct = row.querySelector('input[type="checkbox"][value]');
        if (direct && /^\d+$/.test(String(direct.value))) return direct.value;

        const link = [...row.querySelectorAll('a')].find(a => /\/ecommerce\/orders\/(?:edit\/)?\d+/.test(a.getAttribute('href') || ''));
        const hrefMatch = link?.getAttribute('href')?.match(/(?:edit\/|orders\/)(\d+)/);
        if (hrefMatch) return hrefMatch[1];

        const idCell = [...row.children].find(td => /^\s*\d+\s*$/.test(td.textContent || ''));
        return idCell ? idCell.textContent.trim() : null;
    };

    const selectedOrderIds = (table) => {
        const ids = [];
        table.querySelectorAll('tbody tr').forEach(row => {
            const checkbox = row.querySelector('input[type="checkbox"]');
            if (!checkbox?.checked) return;
            const id = extractOrderId(row);
            if (id && !ids.includes(Number(id))) ids.push(Number(id));
        });
        return ids;
    };

    const addCourierColumn = (table, config) => {
        const headRow = table.querySelector('thead tr');
        if (!headRow || headRow.querySelector('[data-mc-column]')) return;
        const headers = [...headRow.children];
        const operationsHeader = headers.find(th => /operations/i.test(th.textContent || ''));
        const th = document.createElement('th');
        th.dataset.mcColumn = '1';
        th.textContent = 'Courier';
        operationsHeader ? headRow.insertBefore(th, operationsHeader) : headRow.appendChild(th);

        table.querySelectorAll('tbody tr').forEach(row => {
            if (row.querySelector('[data-mc-cell]')) return;
            const orderId = extractOrderId(row);
            if (!orderId) return;
            const td = document.createElement('td');
            td.dataset.mcCell = '1';
            if (!config.couriers.length) {
                td.innerHTML = '<span class="text-secondary">Disabled</span>';
            } else if (config.couriers.length === 1) {
                const c = config.couriers[0];
                td.innerHTML = `<button class="btn btn-sm btn-primary mc-list-send" data-order="${orderId}" data-courier="${c.id}">Send</button>`;
            } else {
                const items = config.couriers.map(c => `<button class="dropdown-item mc-list-send" type="button" data-order="${orderId}" data-courier="${c.id}">${c.label}</button>`).join('');
                td.innerHTML = `<div class="dropdown"><button class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown" type="button">Send</button><div class="dropdown-menu">${items}</div></div>`;
            }
            const operationCell = operationsHeader ? row.children[operationsHeader.cellIndex] : null;
            operationCell ? row.insertBefore(td, operationCell) : row.appendChild(td);
        });
    };

    const addBulkControl = (table, config) => {
        if (document.querySelector('[data-mc-bulk-control]')) return;
        const toolbar = document.querySelector('.table-wrapper .card-header, .dataTables_wrapper') || table.closest('.card')?.querySelector('.card-header');
        const bulkActions = [...document.querySelectorAll('button, a')].find(el => /bulk actions/i.test(el.textContent || ''));
        const anchor = bulkActions?.parentElement || toolbar;
        if (!anchor) return;

        const wrap = document.createElement('div');
        wrap.dataset.mcBulkControl = '1';
        wrap.className = 'dropdown d-inline-block ms-2';
        const items = config.couriers.map(c => `<button class="dropdown-item mc-bulk-send" type="button" data-courier="${c.id}">Send selected to ${c.label}</button>`).join('');
        wrap.innerHTML = `<button class="btn btn-primary dropdown-toggle" type="button" data-bs-toggle="dropdown" ${config.couriers.length ? '' : 'disabled'}><i class="ti ti-truck-delivery me-1"></i> Send to Courier</button><div class="dropdown-menu">${items || '<span class="dropdown-item-text text-secondary">No courier enabled</span>'}</div>`;
        anchor.insertAdjacentElement('afterend', wrap);
    };

    const enhance = (config) => {
        const current = location.pathname.replace(/\/$/, '');
        if (current !== config.ordersPath.replace(/\/$/, '')) return;
        const tables = [...document.querySelectorAll('table')].filter(t => t.querySelector('thead') && t.querySelector('tbody'));
        tables.forEach(table => {
            addCourierColumn(table, config);
            addBulkControl(table, config);
        });
    };


    // Courier menu visibility is registered server-side from saved enable switches.
    // Do not hide menu items client-side, because API readiness and menu visibility are separate states.

    const init = async () => {
        const adminPrefix = location.pathname.split('/').filter(Boolean)[0];
        try {
            const response = await fetch(`/${adminPrefix}/multi-courier/client-config?v=162`, {headers: {'Accept': 'application/json'}});
            if (!response.ok) return;
            const config = await response.json();
            enhance(config);
            new MutationObserver(() => { enhance(config); }).observe(document.body, {childList: true, subtree: true});

            document.addEventListener('click', async e => {
                const single = e.target.closest('.mc-list-send');
                if (single) {
                    e.preventDefault();
                    single.disabled = true;
                    try {
                        const json = await post(config.sendUrl, {order_id: Number(single.dataset.order), courier: single.dataset.courier});
                        notify('success', json.message || `Order sent to ${single.dataset.courier}.`);
                        single.textContent = 'Sent';
                    } catch (error) {
                        notify('error', error.message);
                        single.disabled = false;
                    }
                    return;
                }

                const bulk = e.target.closest('.mc-bulk-send');
                if (!bulk) return;
                e.preventDefault();
                const table = [...document.querySelectorAll('table')].find(t => t.querySelector('tbody input[type="checkbox"]:checked'));
                if (!table) return notify('error', 'Select at least one order first.');
                const ids = selectedOrderIds(table);
                if (!ids.length) return notify('error', 'Select at least one order first.');
                if (ids.length > 100) return notify('error', 'You can send a maximum of 100 orders at once.');

                bulk.disabled = true;
                const original = bulk.textContent;
                bulk.textContent = 'Sending...';
                try {
                    const json = await post(config.bulkSendUrl, {order_ids: ids, courier: bulk.dataset.courier});
                    const failed = json.data?.failed || [];
                    if (failed.length) {
                        const details = failed.slice(0, 8).map(x => `#${x.order_id}: ${x.message}`).join('\n');
                        notify('error', `${json.message}\n${details}`);
                    } else {
                        notify('success', json.message);
                    }
                    setTimeout(() => location.reload(), 900);
                } catch (error) {
                    notify('error', error.message);
                    bulk.disabled = false;
                    bulk.textContent = original;
                }
            });
        } catch (_) {}
    };

    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', init) : init();
})();

(() => {
    'use strict';

    const loadOrderSidebar = async () => {
        if (document.querySelector('#multi-courier-order-sidebar-v202')) return;

        const match = location.pathname.match(/\/ecommerce\/orders\/(?:edit\/)?(?:order-)?(\d+)(?:\/|$)/i);
        if (!match) return;

        const adminPrefix = location.pathname.split('/').filter(Boolean)[0];
        const configResponse = await fetch(`/${adminPrefix}/multi-courier/client-config?v=202`, {headers: {'Accept': 'application/json'}});
        if (!configResponse.ok) return;
        const config = await configResponse.json();
        if (!config.orderSidebarUrl) return;

        const response = await fetch(config.orderSidebarUrl.replace('__ORDER__', match[1]), {headers: {'Accept': 'application/json'}});
        if (!response.ok) return;
        const json = await response.json();
        if (!json.html || document.querySelector('#multi-courier-order-sidebar-v202')) return;

        const candidates = [
            document.querySelector('.order-detail-sidebar'),
            document.querySelector('[class*="order"] .col-md-4'),
            document.querySelector('.col-md-4'),
            document.querySelector('.col-lg-4'),
            document.querySelector('.col-lg-3'),
            document.querySelector('.col-xl-3'),
            document.querySelector('.col-xxl-3'),
            document.querySelector('main .row > div:last-child'),
        ].filter(Boolean);

        const target = candidates.find(el => el.querySelector('.card')) || candidates[0];
        if (!target) return;

        const holder = document.createElement('div');
        holder.innerHTML = json.html;
        while (holder.firstChild) target.appendChild(holder.firstChild);

        // Re-run scripts included in the fetched Blade fragment.
        target.querySelectorAll('script').forEach(oldScript => {
            const script = document.createElement('script');
            script.textContent = oldScript.textContent;
            oldScript.replaceWith(script);
        });
    };

    document.addEventListener('DOMContentLoaded', () => {
        loadOrderSidebar().catch(() => {});
        setTimeout(() => loadOrderSidebar().catch(() => {}), 800);
        setTimeout(() => loadOrderSidebar().catch(() => {}), 2000);
        setTimeout(() => loadOrderSidebar().catch(() => {}), 5000);
    });
})();
