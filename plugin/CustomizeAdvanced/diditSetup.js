(function ($) {
    'use strict';
    $(function () {
        var form = document.querySelector('#didit-settings form');
        if (!form) { return; }
        var pending = 0;
        var credentialView = 0;
        var hideSecrets = [];
        var status = document.getElementById('didit-secret-status');
        form.addEventListener('submit', function (event) {
            // An implicit submit must not race a credential request.
            if (pending) { event.preventDefault(); event.stopPropagation(); }
        });
        form.querySelectorAll('[data-didit-secret]').forEach(function (input) {
            var stored = input.value;
            var revealed = null;
            var group = document.createElement('div');
            group.className = 'input-group';
            input.parentNode.insertBefore(group, input);
            group.appendChild(input);
            var actions = document.createElement('span');
            actions.className = 'input-group-btn';
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn btn-default didit-secret-reveal';
            button.setAttribute('aria-controls', input.id);
            var icon = document.createElement('i');
            icon.setAttribute('aria-hidden', 'true');
            button.appendChild(icon);
            actions.appendChild(button);
            group.appendChild(actions);
            function mask() {
                // Preserve edits; restore ciphertext only when the revealed value is unchanged.
                if (revealed !== null && input.value === revealed) { input.value = stored; }
                revealed = null;
                input.type = 'password';
                button.setAttribute('aria-pressed', 'false');
                button.setAttribute('aria-label', __('Show password'));
                button.title = __('Show password');
                icon.className = 'fas fa-eye';
            }
            function show() {
                input.type = 'text';
                button.setAttribute('aria-pressed', 'true');
                button.setAttribute('aria-label', __('Hide password'));
                button.title = __('Hide password');
                icon.className = 'fas fa-eye-slash';
            }
            mask();
            hideSecrets.push(mask);
            button.addEventListener('click', function () {
                if (button.disabled || $(form).data('saving')) { return; }
                status.textContent = '';
                if (input.type === 'text') { mask(); return; }
                // Newly typed keys need no request. Saved encrypted values need an authorized decrypt.
                if (!stored || input.value !== stored) { show(); return; }
                var saves = Array.from(form.querySelectorAll('[type="submit"]')).filter(function (item) { return !item.disabled; });
                pending++;
                var requestView = credentialView;
                saves.forEach(function (item) { item.disabled = true; });
                button.disabled = true;
                input.readOnly = true;
                button.setAttribute('aria-busy', 'true');
                $.ajax({url: webSiteRootURL + 'plugin/CustomizeAdvanced/diditAdmin.json.php', type: 'POST', dataType: 'json',
                    data: {action: 'reveal_secret', field: input.name, globalToken: adminSaveToken}})
                    .done(function (response) {
                        if (requestView !== credentialView) { return; }
                        if (!response || response.error || response.field !== input.name || typeof response.value !== 'string') {
                            status.textContent = adminSettingsMessages.error;
                            return;
                        }
                        if (input.value !== stored) { return; }
                        revealed = response.value;
                        input.value = revealed;
                        show();
                    }).fail(function () { status.textContent = adminSettingsMessages.error; })
                    .always(function () {
                        pending--;
                        saves.forEach(function (item) { item.disabled = false; });
                        button.disabled = false;
                        input.readOnly = false;
                        button.removeAttribute('aria-busy');
                    });
            });
        });
        var sandbox = form.querySelector('[name="ageVerificationDiditSandbox"]');
        var editor = document.getElementById('didit-credential-environment');
        function environment() {
            credentialView++;
            hideSecrets.forEach(function (hide) { hide(); });
            var name = editor.value;
            document.querySelectorAll('.didit-environment-fields').forEach(function (section) {
                // Hidden controls remain enabled, preserving both environments on Save.
                section.hidden = section.getAttribute('data-environment') !== name;
            });
            document.querySelector('[data-didit-environment-label]').textContent = name === 'sandbox' ? __('Sandbox credentials — testing only') : __('Live credentials');
            var workflow = form.querySelector('[name="' + (name === 'sandbox' ? 'ageVerificationDiditWorkflow' : 'ageVerificationDiditLiveWorkflow') + '"]');
            if (workflow && !workflow.value.trim()) { document.getElementById('didit-advanced').open = true; }
        }
        if (sandbox && editor) {
            sandbox.addEventListener('change', function () { editor.value = sandbox.checked ? 'sandbox' : 'live'; environment(); });
            editor.addEventListener('change', environment);
            environment();
        }
    });
})(jQuery);
