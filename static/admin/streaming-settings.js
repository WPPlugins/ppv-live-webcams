/* Administrator account/callback controls. Only setting names and counts are displayed. */
(function () {
    function init(config) {
        const panel = document.getElementById(config.panelId);
        if (!panel) return;
        const status = panel.querySelector('[role="status"]');
        const actions = config.section === 'connection'
            ? [[document.getElementById('vws-update-settings-btn'), 'push'], [document.getElementById('vws-sync-btn'), 'sync']]
            : [[panel.querySelector('.vw-streaming-callback-update'), 'push']];
        const resultBox = config.section === 'connection' ? document.getElementById('vws-sync-result') : panel;
        function appendKeys(parent, title, input) {
            const keys = Array.isArray(input) ? input.filter(key => typeof key === 'string') : [];
            const row = document.createElement('p');
            row.className = 'vw-streaming-setting-count';
            row.textContent = title + ': ' + (keys.length ? (keys.length <= 6 ? keys.join(', ') : keys.length + ' ' + config.labels.settings) : config.labels.none);
            parent.appendChild(row);
            if (keys.length > 6) {
                const details = document.createElement('details');
                const summary = document.createElement('summary');
                summary.textContent = config.labels.names;
                details.appendChild(summary);
                const names = document.createElement('p');
                names.textContent = keys.join(', ');
                details.appendChild(names);
                parent.appendChild(details);
            }
        }
        actions.forEach(([button, operation]) => {
            if (!button) return;
            button.addEventListener('click', async function () {
                actions.forEach(([item]) => { if (item) item.disabled = true; });
                const originalLabel = button.textContent;
                button.textContent = config.labels.working;
                try {
                    const response = await fetch(config.url, {
                        method: 'POST', credentials: 'same-origin',
                        body: new URLSearchParams({action: config.action, _wpnonce: config.nonce, force: '1', apply_callbacks: '1', operation})
                    });
                    const json = await response.json();
                    const result = json.success === true ? json.data : json;
                    if (!response.ok || json.success === false || !result.message) {
                        throw new Error((result.data && result.data.message) || result.message || config.labels.error);
                    }
                    const attention = !!result.needs_action;
                    status.textContent = result.callback_message || result.message;
                    ['notice', 'notice-warning', 'inline'].forEach(name => status.classList.toggle(name, attention));
                    if (resultBox !== panel) resultBox.replaceChildren();
                    else panel.querySelectorAll('.vw-streaming-operation-result').forEach(item => item.remove());
                    const summary = document.createElement('div');
                    summary.className = 'vw-streaming-operation-result';
                    const message = document.createElement('p');
                    message.textContent = attention ? config.labels.attention : (operation === 'sync' ? config.labels.synced : config.labels.applied);
                    summary.appendChild(message);
                    appendKeys(summary, config.labels.retrieved, result.retrieved_keys);
                    appendKeys(summary, config.labels.imported, result.imported_keys);
                    appendKeys(summary, config.labels.pushed, result.pushed_properties);
                    if (result.push_warning || result.warning) {
                        const warning = document.createElement('p');
                        warning.textContent = result.push_warning || result.warning;
                        summary.appendChild(warning);
                    }
                    resultBox.appendChild(summary);
                } catch (error) {
                    status.textContent = error.message || config.labels.error;
                    status.classList.add('notice', 'notice-warning', 'inline');
                } finally {
                    button.textContent = originalLabel;
                    actions.forEach(([item]) => { if (item) item.disabled = false; });
                }
            });
        });
    }
    const configs = window.vwStreamingSettings || [];
    configs.splice(0).forEach(init);
})();
