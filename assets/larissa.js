(() => {
    'use strict';
    const panel = document.getElementById('lr-panel');
    const form = document.getElementById('larissa-run-form');
    const notice = document.getElementById('lr-feedback');
    if (!panel || !form || !notice || form.dataset.bound) return;

    const system = document.getElementById('lr-system-form');
    const buttons = Array.from(panel.querySelectorAll('button[name="larissa_check"]:not(:disabled)'));
    let running = false;
    function message(text) {
        notice.hidden = false;
        notice.textContent = text;
        notice.focus();
    }
    function unlock() {
        running = false;
        buttons.forEach(button => {
            button.disabled = false;
            button.removeAttribute('aria-busy');
        });
    }
    form.dataset.bound = 'true';
    // Submit natively. The clicked button supplies larissa_check and must remain enabled.
    if (system) system.addEventListener('submit', event => {
        if (running) return event.preventDefault();
        running = true;
        buttons.forEach(button => {
            if (button.form === system) button.setAttribute('aria-busy', 'true');
            else button.disabled = true;
        });
        message('Verifying the system and saving evidence for both reports…');
    });
    window.addEventListener('pageshow', event => {
        if (event.persisted) {
            unlock();
            notice.hidden = true;
        }
    });

    // Resolve the framework object without evaluating JS expressions. Unrecognized
    // host syntax leaves the standard CSRF-protected HTML form fully functional.
    const key = (panel.dataset.bridge || '').trim()
        .replace(/\[['"]([A-Za-z0-9_$-]+)['"]\]/g, '.$1').replace(/^window\./, '');
    if (!/^[A-Za-z_$][A-Za-z0-9_$]*(\.[A-Za-z0-9_$-]+)*$/.test(key)) return;
    let bridge = window;
    for (const part of key.split('.')) {
        if (['__proto__', 'prototype', 'constructor'].includes(part) || !bridge) return;
        bridge = bridge[part];
    }
    if (!bridge || typeof bridge.ajax !== 'function') return;
    const home = new URL(panel.dataset.home, location.href);
    if (home.origin !== location.origin) return;
    let manual = false;
    function recovery(text, fallback) {
        message(text + ' ');
        const link = document.createElement('a');
        link.href = home.href;
        link.textContent = 'Refresh dashboard';
        notice.appendChild(link);
        if (fallback) {
            manual = true;
            notice.appendChild(document.createTextNode('. The next run uses a standard form. No automatic retry was sent.'));
        }
        unlock();
    }
    form.addEventListener('submit', async event => {
        if (manual || !event.submitter) return;
        event.preventDefault();
        if (running) return;
        const payload = {
            larissa_check: event.submitter.value,
            larissa_context: form.elements.larissa_context.value,
            larissa_previous: form.elements.larissa_previous.value
        };
        running = true;
        buttons.forEach(button => { button.disabled = true; });
        message('Running checks and confirming the saved evidence…');
        try {
            const reply = await bridge.ajax('larissa-run', payload);
            if (reply && reply.ok === true && /^[a-f0-9]{24}$/.test(reply.run)) {
                home.searchParams.set('larissa_run', reply.run);
                home.hash = 'lr-individual';
                location.assign(home.href);
                return;
            }
            const status = reply && reply.status;
            if (status === 422) return recovery('Check the site labels, REDCap target and review interval in the module settings.', false);
            if (status === 429) return recovery('Wait five seconds between runs.', false);
            if (status === 409) return recovery('The environment, settings or history changed.', false);
            if (status === 403) return recovery('Access denied. Reopen the module in Control Center.', false);
            if (status === 503) return recovery('Saved evidence could not be confirmed. Check the module log before retrying.', false);
        } catch (_) { /* Avoid displaying raw host exceptions. */ }
        recovery('The server response was unavailable. Check the history before retrying.', true);
    });
})();
