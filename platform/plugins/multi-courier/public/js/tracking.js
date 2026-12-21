(function () {
    'use strict';

    function escapeHtml(value) {
        return String(value || '').replace(/[&<>'"]/g, function (char) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#039;','"':'&quot;'}[char];
        });
    }

    function findTrackingForm() {
        var forms = Array.from(document.querySelectorAll('form'));
        return forms.find(function (form) {
            var email = form.querySelector('input[type="email"], input[name*="email" i]');
            var order = form.querySelector('input[name*="order" i], input[name*="code" i], input[name*="id" i]');
            return email && order;
        });
    }

    function render(data, form) {
        var old = document.getElementById('multi-courier-public-tracking');
        if (old) old.remove();
        if (!data || !data.success || !Array.isArray(data.shipments) || !data.shipments.length) return;

        var rows = data.shipments.map(function (shipment) {
            var link = shipment.tracking_url
                ? '<a class="mc-track-btn" href="' + escapeHtml(shipment.tracking_url) + '" target="_blank" rel="noopener">Track Parcel ↗</a>'
                : '<span class="mc-track-note">Official tracking link is not available yet.</span>';
            return '<div class="mc-track-row">'
                + '<div class="mc-track-top"><strong>' + escapeHtml(shipment.courier) + '</strong><span class="mc-track-status">' + escapeHtml(shipment.status || 'Submitted') + '</span></div>'
                + '<div class="mc-track-grid"><div><small>Consignment ID</small><b>' + escapeHtml(shipment.consignment_id) + '</b></div>'
                + '<div><small>Tracking Code</small><b>' + escapeHtml(shipment.tracking_code) + '</b></div></div>'
                + '<div class="mc-track-action">' + link + '</div>'
                + '</div>';
        }).join('');

        var block = document.createElement('section');
        block.id = 'multi-courier-public-tracking';
        block.className = 'mc-track-card';
        block.innerHTML = '<div class="mc-track-heading"><div><small>Courier shipment</small><h3>Track Your Parcel</h3></div><span>Live courier details</span></div>' + rows;

        var target = document.querySelector('.shipping-information, [class*="shipping-information"], [class*="shipping_info"], [class*="shipping-info"]');
        if (target) target.insertAdjacentElement('afterend', block);
        else {
            var result = form.parentElement && form.parentElement.parentElement ? form.parentElement.parentElement : form;
            result.insertAdjacentElement('afterend', block);
        }
    }

    function load() {
        var form = findTrackingForm();
        if (!form || !window.MultiCourierTracking || !window.MultiCourierTracking.endpoint) return;
        var emailInput = form.querySelector('input[type="email"], input[name*="email" i]');
        var orderInput = form.querySelector('input[name*="order" i], input[name*="code" i], input[name*="id" i]');
        if (!emailInput || !orderInput || !emailInput.value || !orderInput.value) return;

        fetch(window.MultiCourierTracking.endpoint, {
            method: 'POST',
            headers: {'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':window.MultiCourierTracking.csrf || ''},
            credentials: 'same-origin',
            body: JSON.stringify({order: orderInput.value, email: emailInput.value})
        }).then(function (response) { return response.json(); })
          .then(function (data) { render(data, form); })
          .catch(function () {});
    }

    document.addEventListener('DOMContentLoaded', function () {
        setTimeout(load, 250);
        var form = findTrackingForm();
        if (form) form.addEventListener('submit', function () { setTimeout(load, 1200); });
    });
})();
