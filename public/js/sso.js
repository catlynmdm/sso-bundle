/* Catlyn SSO settings screens: copy buttons, mapping rows, discovery check, confirm dialogs. */
(function () {
    'use strict';

    function on(root, selector, event, handler) {
        root.addEventListener(event, function (e) {
            var el = e.target.closest(selector);
            if (el && root.contains(el)) { handler(e, el); }
        });
    }

    // copy to clipboard
    on(document, '[data-copy]', 'click', function (e, btn) {
        var text = btn.getAttribute('data-copy');
        var done = function () {
            var old = btn.textContent;
            btn.textContent = 'Copied';
            setTimeout(function () { btn.textContent = old; }, 1600);
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done);
        } else {
            var ta = document.createElement('textarea');
            ta.value = text; ta.setAttribute('readonly', ''); ta.style.position = 'fixed'; ta.style.opacity = '0';
            document.body.appendChild(ta); ta.select();
            try { document.execCommand('copy'); done(); } finally { document.body.removeChild(ta); }
        }
    });

    // secret source toggle
    on(document, '[data-toggle-target]', 'change', function (e, input) {
        var group = input.getAttribute('data-toggle-target');
        document.querySelectorAll('[data-toggle-panel="' + group + '"]').forEach(function (panel) {
            panel.hidden = panel.getAttribute('data-when') !== input.value;
        });
    });

    // role mapping rows
    on(document, '[data-add-rule]', 'click', function (e, btn) {
        var list = btn.closest('[data-rules]').querySelector('[data-rule-list]');
        var rows = list.querySelectorAll('[data-rule-row]');
        var row = rows[rows.length - 1].cloneNode(true);
        row.querySelector('input').value = '';
        row.querySelector('select').value = '0';
        list.appendChild(row);
        row.querySelector('input').focus();
    });
    on(document, '[data-remove-rule]', 'click', function (e, btn) {
        var row = btn.closest('[data-rule-row]');
        var list = row.parentNode;
        if (list.querySelectorAll('[data-rule-row]').length > 1) {
            row.remove();
        } else {
            row.querySelector('input').value = '';
            row.querySelector('select').value = '0';
        }
    });

    // step 1: keep the name in sync with the chosen preset until the user edits it
    var nameInput = document.querySelector('[data-autoname]');
    if (nameInput) {
        var touched = nameInput.value !== '' && nameInput.value !== 'Microsoft';
        nameInput.addEventListener('input', function () { touched = true; });
        on(document, '[data-preset-name]', 'change', function (e, radio) {
            if (!touched) { nameInput.value = radio.getAttribute('data-preset-name'); }
            var preview = document.querySelector('[data-button-preview]');
            if (preview) { preview.placeholder = 'Sign in with ' + nameInput.value; }
        });
        nameInput.addEventListener('input', function () {
            var preview = document.querySelector('[data-button-preview]');
            if (preview) { preview.placeholder = 'Sign in with ' + (nameInput.value || '…'); }
        });
    }

    // discovery check
    on(document, '[data-discover]', 'click', function (e, btn) {
        var input = document.getElementById('f-discovery_url');
        var box = document.querySelector('[data-discover-result]');
        if (!input || !box) { return; }
        var label = btn.textContent;
        btn.disabled = true;
        btn.innerHTML = '<span class="cs-spin" aria-hidden="true"></span> Checking';
        var body = new URLSearchParams({url: input.value, _token: btn.getAttribute('data-token')});

        fetch(btn.getAttribute('data-discover'), {method: 'POST', body: body, credentials: 'same-origin', headers: {'Accept': 'application/json'}})
            .then(function (r) { return r.json(); })
            .then(function (data) {
                box.hidden = false;
                box.innerHTML = '';
                var alert = document.createElement('div');
                if (!data.ok) {
                    alert.className = 'cs-alert cs-alert--error';
                    alert.textContent = data.message || 'We could not read that URL.';
                    box.appendChild(alert);
                    return;
                }
                input.value = data.url;
                alert.className = 'cs-alert cs-alert--success';
                var title = document.createElement('strong');
                title.textContent = 'Found your provider';
                alert.appendChild(title);
                var details = document.createElement('div');
                details.textContent = 'Issuer ' + data.issuer + (data.pkce ? ' · PKCE supported' : ' · PKCE not advertised') + (data.logout ? ' · sign-out supported' : '');
                alert.appendChild(details);
                box.appendChild(alert);
                if (!data.pkce) {
                    var pkce = document.querySelector('input[name="use_pkce"]');
                    if (pkce) { pkce.checked = false; }
                }
            })
            .catch(function () {
                box.hidden = false;
                box.innerHTML = '';
                var alert = document.createElement('div');
                alert.className = 'cs-alert cs-alert--error';
                alert.textContent = 'The check did not finish. Reload the page and try again.';
                box.appendChild(alert);
            })
            .finally(function () { btn.disabled = false; btn.textContent = label; });
    });

    // dialogs
    on(document, '[data-dialog]', 'click', function (e, btn) {
        var dialog = document.getElementById(btn.getAttribute('data-dialog'));
        if (dialog && dialog.showModal) { dialog.showModal(); var f = dialog.querySelector('input:not([type=hidden])'); if (f) { f.focus(); } }
    });
    on(document, '[data-close]', 'click', function (e, btn) { btn.closest('dialog').close(); });
    on(document, '[data-must-equal]', 'input', function (e, input) {
        var submit = input.form.querySelector('[type=submit]');
        submit.disabled = input.value.trim() !== input.getAttribute('data-must-equal');
    });

    // simple confirm for forms that turn things off
    var pending = null;
    on(document, 'form[data-confirm]', 'submit', function (e, form) {
        if (pending === form) { pending = null; return; }
        e.preventDefault();
        var dialog = document.createElement('dialog');
        dialog.className = 'cs-dialog';
        dialog.innerHTML = '<div class="cs-dialog__body"><h2></h2><p></p></div><div class="cs-dialog__foot"><button class="cs-btn" type="button" value="cancel">Cancel</button><button class="cs-btn cs-btn--danger" type="button" value="ok"></button></div>';
        dialog.querySelector('h2').textContent = 'Are you sure?';
        dialog.querySelector('p').textContent = form.getAttribute('data-confirm');
        dialog.querySelector('[value=ok]').textContent = form.getAttribute('data-confirm-action') || 'Continue';
        document.body.appendChild(dialog);
        dialog.addEventListener('click', function (ev) {
            var b = ev.target.closest('button');
            if (!b) { return; }
            dialog.close();
            dialog.remove();
            if (b.value === 'ok') { pending = form; form.requestSubmit ? form.requestSubmit() : form.submit(); }
        });
        dialog.addEventListener('close', function () { dialog.remove(); });
        dialog.showModal();
    });

    // move focus to the first invalid field after a failed save
    var invalid = document.querySelector('[aria-invalid="true"]');
    if (invalid) {
        var details = invalid.closest('details');
        if (details) { details.open = true; }
        invalid.focus();
    }
})();
