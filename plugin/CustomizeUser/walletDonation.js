(() => {
    'use strict';
    const $ = window.jQuery;
    if (!$ || window.walletDonationBound) return;
    window.walletDonationBound = true;

    function setup(dialog, uid) {
        const config = JSON.parse(dialog.dataset.gift);
        const $dialog = $(dialog);
        const find = selector => dialog.querySelector(selector);
        const form = find('form');
        const amount = form.elements.value;
        const comment = form.elements.message;
        const submit = find('.wd-send');
        const problem = find('.wd-problem');
        const receipt = find('.wd-receipt');
        const presets = Array.from(form.querySelectorAll('.wd-preset'));
        // Bootstrap 3 themes expose their palette through components, including inside the chat frame.
        dialog.style.setProperty('--wd-primary', getComputedStyle(find('.wd-done')).backgroundColor);
        const panel = document.querySelector('.chat2-ui:not(.iframe) #chatPanel');
        if (panel) {
            const theme = getComputedStyle(panel);
            if (theme.backgroundColor !== 'rgba(0, 0, 0, 0)') {
                dialog.classList.add('wd-chat-theme');
                dialog.style.setProperty('--wd-panel', theme.backgroundColor);
                dialog.style.setProperty('--wd-ink', theme.color);
            }
        }
        let selected, session, pending = false, generation = 0;
        let preparedAt, timer;
        const format = new Intl.NumberFormat('en-US', { minimumFractionDigits: config.precision, maximumFractionDigits: config.precision });
        const label = value => (config.symbol + format.format(value) + ' ' + config.currency).trim();
        const editor = () => $(comment).data('emojioneArea');
        const message = () => editor() ? editor().getText() : comment.value;
        const post = data => $.ajax({ url: config.url, type: 'POST', dataType: 'json', data, timeout: 30000 });

        function warn(text) {
            problem.textContent = text || '';
            problem.hidden = !text;
        }

        function refreshCaptcha() {
            const refresh = document.getElementById('btnReload' + uid);
            if (refresh) refresh.click();
        }

        function update() {
            const value = amount.valueAsNumber;
            const size = Array.from(message()).length;
            const tooMuch = session && value > Number(session.walletBalance);
            const invalid = !amount.validity.valid || !Number.isFinite(value) || value <= 0;
            find('.wd-count').textContent = size + ' / ' + config.limit;
            find('.wd-send span').textContent = invalid ? '' : label(value);
            presets.forEach(button => button.setAttribute('aria-pressed', String(button === selected)));
            submit.disabled = pending || !!config.preview || !session || invalid || tooMuch || size > config.limit;
            if (session && !pending) {
                warn(config.preview || (tooMuch ? config.insufficient : (size > config.limit || (amount.value && invalid)) ? config.invalid : ''));
            }
        }

        function balance(response) {
            $dialog.find('.wd-balance').text(response.balanceLabel);
            $('.walletBalance').text(format.format(Number(response.walletBalance)));
        }

        function prepare() {
            clearTimeout(timer);
            const current = ++generation;
            session = null;
            update();
            post({ prepare: '1' }).done(response => {
                if (generation !== current) return;
                if (response?.error !== false || !response.globalToken || !response.donationId) {
                    warn(config.unavailable);
                    return;
                }
                session = response;
                preparedAt = Date.now();
                balance(response);
                update();
                // Renew only while this dialog is open, never while confirming a transfer.
                timer = setTimeout(prepare, 265000);
            }).fail(() => {
                if (generation === current) warn(config.unavailable);
            });
        }

        presets.forEach(button => button.addEventListener('click', () => {
            selected = button;
            amount.value = Number(button.dataset.amount).toFixed(config.precision);
            update();
        }));
        amount.addEventListener('input', () => { selected = null; update(); });
        comment.addEventListener('input', update);
        $dialog.on('input', '.emojionearea-editor', update);

        $dialog.on('show.bs.modal', () => {
            form.hidden = false;
            receipt.hidden = true;
            form.reset();
            selected = null;
            warn('');
            comment.value = config.message;
            if (editor()) editor().setText(config.message);
            $dialog.find('.wd-balance').text('…');
            refreshCaptcha();
            prepare();
        }).on('shown.bs.modal', () => {
            if ($.fn.emojioneArea && !editor()) {
                $(comment).emojioneArea({
                    useInternalCDN: false, pickerPosition: 'top',
                    events: { change: update, emojibtn_click: () => setTimeout(update, 0) }
                });
                if (typeof window.addAtMention === 'function' && $.fn.autocomplete) {
                    window.addAtMention('#' + comment.id);
                }
            }
            if (window.matchMedia('(pointer: fine)').matches) amount.focus();
        }).on('hide.bs.modal', event => {
            if (pending) event.preventDefault();
        }).on('hidden.bs.modal', () => {
            ++generation;
            clearTimeout(timer);
            session = null;
            document.querySelector('[data-gift-open="' + uid + '"]')?.focus();
        });

        form.addEventListener('submit', event => {
            event.preventDefault();
            if (pending || submit.disabled || !session) return;
            if (Date.now() - preparedAt > 285000) {
                warn(config.expired);
                prepare();
                return;
            }
            const data = {
                users_id: config.users_id, videos_id: config.videos_id, live_transmitions_history_id: config.history,
                message: message(), captcha: form.elements.captcha?.value || '',
                globalToken: session.globalToken, donationId: session.donationId
            };
            if (selected?.dataset.index) {
                data.buttonIndex = selected.dataset.index;
                data.expectedValue = amount.value;
            } else {
                data.value = amount.value;
            }
            clearTimeout(timer);
            pending = true;
            submit.disabled = true;
            form.setAttribute('aria-busy', 'true');
            warn('');
            modal.showPleaseWait();
            post(data).done(response => {
                if (response?.error === true) {
                    refreshCaptcha();
                    warn(response.msg || config.invalid);
                    return;
                }
                session = null;
                if (response?.error !== false || !response.amountLabel) {
                    warn(config.uncertain);
                    return;
                }
                balance(response);
                form.hidden = true;
                receipt.hidden = false;
                find('.wd-paid').textContent = response.duplicate ? config.alreadySent : response.amountLabel;
                find('.wd-done').focus();
            }).fail(xhr => {
                session = null;
                warn(xhr.status === 403 ? config.expired : config.uncertain);
            }).always(() => {
                pending = false;
                form.removeAttribute('aria-busy');
                submit.disabled = !session;
                if (session) timer = setTimeout(prepare, Math.max(1000, 265000 - (Date.now() - preparedAt)));
                modal.hidePleaseWait();
            });
        });
    }

    $(document).on('click.walletDonation', '[data-gift-open]', function () {
        const uid = this.dataset.giftOpen;
        const dialog = document.getElementById('donationModal' + uid);
        if (!dialog) return;
        if (!dialog.dataset.ready) {
            document.body.appendChild(dialog);
            setup(dialog, uid);
            dialog.dataset.ready = '1';
        }
        $(dialog).modal('show');
    });
})();
