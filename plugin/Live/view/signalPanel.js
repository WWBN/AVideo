(function () {
    'use strict';

    function applications(response) {
        if (!response || typeof response !== 'object' || response.error) {
            return null;
        }
        const lists = [response.applications];
        Object.keys(response).forEach(function (key) {
            if (/^\d+$/.test(key) && response[key]) {
                lists.push(response[key].applications);
            }
        });
        const valid = lists.filter(function (list) {
            return list && typeof list === 'object';
        });
        if (!valid.length && Object.keys(response).length) {
            return null;
        }
        return valid.flatMap(function (list) {
            return Object.values(list);
        });
    }

    function findStream(apps, data) {
        let indexed;
        let byUser;
        for (const app of apps) {
            if (!app || typeof app !== 'object' || app.comingsoon || app.liveLinks_id ||
                (app.type && !['live', 'Live', 'LiveObject'].includes(app.type)) ||
                (Number(app.expires) > 0 && Number(app.expires) < Date.now() / 1000)) {
                continue;
            }
            const owner = String(app.users_id ?? '');
            if (/^[1-9]\d*$/.test(owner) && owner !== data.usersId) {
                continue;
            }
            if (data.key && typeof app.key === 'string' && app.key) {
                if (app.key === data.key) {
                    return app;
                }
                if (!indexed && app.key.startsWith(data.key + '-') &&
                    /^\d+$/.test(app.key.slice(data.key.length + 1))) {
                    indexed = app;
                }
            } else if (!byUser && /^[1-9]\d*$/.test(data.usersId) && owner === data.usersId) {
                byUser = app;
            }
        }
        return indexed || byUser;
    }

    function localURL(value) {
        if (typeof value !== 'string' || !value.trim()) {
            return '';
        }
        try {
            const url = new URL(value, document.baseURI);
            return url.origin === location.origin && !url.username && !url.password &&
                ['http:', 'https:'].includes(url.protocol) ? url.href : '';
        } catch (error) {
            return '';
        }
    }

    function update(panel, apps) {
        const data = panel.dataset;
        const app = findStream(apps, data);
        const state = app ? 'online' : 'waiting';
        const watch = panel.querySelector('.liveSignalWatch');
        const href = app ? localURL(app.href) || localURL(data.watchUrl) : '';
        if (data.state !== state) {
            data.state = state;
            const current = panel.querySelector('.active');
            const next = panel.querySelector(app ? '.liveSignalDetected' : '.liveSignalWaiting');
            current.classList.remove('active');
            current.removeAttribute('aria-current');
            next.classList.add('active');
            next.setAttribute('aria-current', 'step');
            panel.querySelector('.liveSignalStatus').textContent = next.querySelector('span').textContent;
        }
        if ((watch.getAttribute('href') || '') !== href) {
            if (href) {
                watch.setAttribute('href', href);
            } else {
                watch.removeAttribute('href');
            }
            watch.hidden = !href;
        }
    }

    function init() {
        const panels = document.querySelectorAll('.liveSignalPanel');
        const $ = window.jQuery;
        if (!panels.length || !$ || !$.ajax) {
            return;
        }
        const url = localURL(panels[0].dataset.statsUrl);
        if (!url) {
            return;
        }
        let timer;
        let pending = false;

        function poll() {
            if (document.hidden || pending) {
                return;
            }
            pending = true;
            $.ajax({
                url: url,
                type: 'GET',
                dataType: 'json',
                timeout: 10000,
                success: function (response) {
                    const apps = applications(response);
                    if (apps) {
                        panels.forEach(function (panel) {
                            update(panel, apps);
                        });
                    }
                },
                complete: function () {
                    pending = false;
                }
            });
        }

        function refresh() {
            clearInterval(timer);
            if (!document.hidden) {
                poll();
                timer = setInterval(poll, 10000);
            }
        }

        document.addEventListener('visibilitychange', refresh);
        refresh();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, {once: true});
    } else {
        init();
    }
}());
