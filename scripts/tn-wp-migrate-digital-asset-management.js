(function () {
    'use strict';

    var form = document.getElementById('twdam-connection-form');
    var checkButton = document.getElementById('twdam-check');
    var resyncButton = document.getElementById('twdam-resync');
    var message = document.getElementById('twdam-message');
    var results = document.getElementById('twdam-results');

    if (!form || !checkButton || !resyncButton || !message || !results) {
        return;
    }

    function escapeHtml(value) {
        var element = document.createElement('div');
        element.textContent = value == null ? '' : String(value);
        return element.innerHTML;
    }

    function request(action, data) {
        var body = new URLSearchParams(Object.assign({ action: action, nonce: TWDAM_ADMIN.nonce }, data || {}));
        return fetch(TWDAM_ADMIN.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body
        }).then(function (response) {
            return response.json();
        }).then(function (response) {
            if (!response.success) {
                throw new Error(response.data && response.data.message ? response.data.message : TWDAM_ADMIN.labels.requestFailed);
            }
            return response.data;
        });
    }

    function setBusy(button, busy, label) {
        if (!button.dataset.originalLabel) {
            button.dataset.originalLabel = button.textContent;
        }
        button.disabled = busy;
        button.classList.toggle('is-busy', busy);
        button.textContent = busy ? label : button.dataset.originalLabel;
    }

    function showMessage(text, type) {
        message.className = 'twdam-message notice inline notice-' + (type || 'info');
        message.innerHTML = '<p>' + escapeHtml(text) + '</p>';
    }

    function updateConnection(connection) {
        var status = document.getElementById('twdam-connection-status');
        status.innerHTML = '<div><dt>' + escapeHtml(TWDAM_ADMIN.labels.production) + '</dt><dd>' + escapeHtml(connection.production_url || TWDAM_ADMIN.labels.notConnected) + '</dd></div>'
            + '<div><dt>' + escapeHtml(TWDAM_ADMIN.labels.lastChecked) + '</dt><dd>' + escapeHtml(connection.last_checked || '—') + '</dd></div>'
            + '<div><dt>' + escapeHtml(TWDAM_ADMIN.labels.lastResynced) + '</dt><dd>' + escapeHtml(connection.last_resynced || '—') + '</dd></div>'
            + '<div><dt>' + escapeHtml(TWDAM_ADMIN.labels.cachedImages) + '</dt><dd>' + escapeHtml(connection.asset_count || 0) + '</dd></div>';
    }

    function renderItems(items, type) {
        if (!items.length) {
            return '<p class="description">' + escapeHtml(TWDAM_ADMIN.labels.noItems) + '</p>';
        }
        return '<table class="widefat striped"><thead><tr><th>' + escapeHtml(TWDAM_ADMIN.labels.recordAsset) + '</th><th>' + escapeHtml(TWDAM_ADMIN.labels.location) + '</th><th>' + escapeHtml(TWDAM_ADMIN.labels.current) + '</th><th>' + escapeHtml(TWDAM_ADMIN.labels.prod) + '</th></tr></thead><tbody>'
            + items.map(function (item) {
                var title = item.record_title || item.title || item.path || item.asset_id || '—';
                var location = item.location || (type === 'featured' ? TWDAM_ADMIN.labels.featuredImage : TWDAM_ADMIN.labels.mediaLibrary);
                var current = item.current_url || item.path || '—';
                var production = item.production_url || item.url || '—';
                return '<tr><td>' + escapeHtml(title) + '</td><td>' + escapeHtml(location) + '</td><td><code>' + escapeHtml(current) + '</code></td><td><code>' + escapeHtml(production) + '</code></td></tr>';
            }).join('') + '</tbody></table>';
    }

    function renderGroup(label, count, items, type, open) {
        return '<details class="twdam-result-group"' + (open ? ' open' : '') + '><summary>' + escapeHtml(label) + ' <span>(' + count + ')</span></summary>'
            + '<div class="twdam-table-scroll">' + renderItems(items, type) + '</div></details>';
    }

    function renderComparison(comparison) {
        var summary = comparison.summary;
        var statusLabel = summary.in_sync ? TWDAM_ADMIN.labels.inSync : TWDAM_ADMIN.labels.differences;
        document.getElementById('twdam-summary').innerHTML = '<div class="twdam-sync-state ' + (summary.in_sync ? 'is-synced' : 'has-differences') + '">' + escapeHtml(statusLabel) + '</div>'
            + '<div><strong>' + summary.remappable + '</strong><span>' + escapeHtml(TWDAM_ADMIN.labels.remappable) + '</span></div>'
            + '<div><strong>' + summary.featured_missing + '</strong><span>' + escapeHtml(TWDAM_ADMIN.labels.featured) + '</span></div>'
            + '<div><strong>' + summary.unresolved + '</strong><span>' + escapeHtml(TWDAM_ADMIN.labels.unresolved) + '</span></div>'
            + '<div><strong>' + summary.local_only + '</strong><span>' + escapeHtml(TWDAM_ADMIN.labels.localOnly) + '</span></div>';
        document.getElementById('twdam-result-groups').innerHTML = renderGroup(TWDAM_ADMIN.labels.remappable, summary.remappable, comparison.remappable, 'mapped', summary.remappable > 0)
            + renderGroup(TWDAM_ADMIN.labels.featured, summary.featured_missing, comparison.featured, 'featured', false)
            + renderGroup(TWDAM_ADMIN.labels.unresolved, summary.unresolved, comparison.unresolved, 'unresolved', false)
            + renderGroup(TWDAM_ADMIN.labels.localOnly, summary.local_only, comparison.local_only, 'local', false);
        results.hidden = false;
    }

    function handleResponse(data) {
        showMessage(data.message, data.result && data.result.errors && data.result.errors.length ? 'warning' : 'success');
        updateConnection(data.connection);
        renderComparison(data.comparison);
        checkButton.disabled = false;
        resyncButton.disabled = false;
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        var button = document.getElementById('twdam-save-connect');
        setBusy(button, true, TWDAM_ADMIN.labels.connecting);
        showMessage(TWDAM_ADMIN.labels.connecting, 'info');
        request('twdam_save_connection', {
            connection_info: document.getElementById('twdam-connection-info').value,
            production_blog_id: document.getElementById('twdam-production-blog-id').value
        }).then(handleResponse).catch(function (error) {
            showMessage(error.message, 'error');
        }).finally(function () {
            setBusy(button, false, '');
        });
    });

    checkButton.addEventListener('click', function () {
        setBusy(checkButton, true, TWDAM_ADMIN.labels.checking);
        showMessage(TWDAM_ADMIN.labels.checking, 'info');
        request('twdam_check_differences').then(handleResponse).catch(function (error) {
            showMessage(error.message, 'error');
        }).finally(function () {
            setBusy(checkButton, false, '');
        });
    });

    resyncButton.addEventListener('click', function () {
        if (!window.confirm(TWDAM_ADMIN.labels.confirmResync)) {
            return;
        }
        setBusy(resyncButton, true, TWDAM_ADMIN.labels.resyncing);
        showMessage(TWDAM_ADMIN.labels.resyncing, 'info');
        request('twdam_resync').then(handleResponse).catch(function (error) {
            showMessage(error.message, 'error');
        }).finally(function () {
            setBusy(resyncButton, false, '');
        });
    });
}());
