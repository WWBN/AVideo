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

    function showInfo(panel, info) {
        const details = panel.querySelector('.liveSignalDetails');
        if (!details) {
            return;
        }
        const valid = info && info.active === true && !info.error &&
            [info.width, info.height, info.fps, info.bitrateKbps].every(function (value) {
                return value == null || (Number.isFinite(value) && value >= 0);
            });
        const {width, height, fps, bitrateKbps} = valid ? info : {};
        const resolution = Number.isSafeInteger(width) && width > 0 &&
            Number.isSafeInteger(height) && height > 0 ? width + 'x' + height : null;

        function badge(selector, value) {
            const element = details.querySelector(selector);
            const unit = element.dataset.unit;
            const text = value == null ? '' : element.dataset.label + ' ' + value + (unit ? ' ' + unit : '');
            if (element.textContent !== text) {
                element.textContent = text;
            }
            element.hidden = !text;
        }

        badge('.liveSignalResolution', resolution);
        badge('.liveSignalFps', fps > 0 ? fps : null);
        badge('.liveSignalBitrate', bitrateKbps);
        const warning = details.querySelector('.liveSignalWarning');
        const low = bitrateKbps != null && bitrateKbps < 1500;
        const message = warning.querySelector('span');
        const text = low ? warning.dataset.message : '';
        if (message.textContent !== text) {
            message.textContent = text;
        }
        warning.hidden = !low;
        details.hidden = !resolution && !(fps > 0) && bitrateKbps == null;
    }

    function update(panel, apps) {
        const data = panel.dataset;
        const app = findStream(apps, data);
        const state = app ? 'online' : 'waiting';
        let index = data.signalIndex || '';
        if (app && data.key && typeof app.key === 'string' && app.key.startsWith(data.key + '-')) {
            index = app.key.slice(data.key.length + 1);
        }
        data.detectedIndex = index;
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
        let infoTimer;
        let request;
        const infoUrl = localURL(panels[0].dataset.infoUrl);
        let selectedIndex;

        function renderInfo(info) {
            panels.forEach(function (panel) {
                const matches = panel.dataset.state === 'online' && panel.dataset.detectedIndex === selectedIndex;
                showInfo(panel, matches ? info : null);
            });
        }

        function stopInfo() {
            clearInterval(infoTimer);
            infoTimer = undefined;
            selectedIndex = undefined;
            if (request) {
                request.abort();
                request = null;
            }
            renderInfo(null);
        }

        async function pollInfo() {
            if (document.hidden || request) {
                return;
            }
            const controller = new AbortController();
            request = controller;
            const timeout = setTimeout(function () {
                controller.abort();
            }, 10000);
            try {
                const target = new URL(infoUrl);
                if (selectedIndex) {
                    target.searchParams.set('index', selectedIndex);
                }
                const response = await fetch(target.href, {
                    signal: controller.signal,
                    cache: 'no-store',
                    mode: 'same-origin'
                });
                const info = response.ok ? await response.json() : null;
                if (request === controller && !document.hidden) {
                    renderInfo(info);
                }
            } catch (error) {
                if (request === controller) {
                    renderInfo(null);
                }
            } finally {
                clearTimeout(timeout);
                if (request === controller) {
                    request = null;
                }
            }
        }

        function syncInfo() {
            if (!infoUrl || typeof fetch !== 'function' || typeof AbortController !== 'function') {
                return;
            }
            const online = Array.from(panels).find(function (panel) {
                return panel.dataset.state === 'online';
            });
            if (!online || document.hidden) {
                stopInfo();
                return;
            }
            const index = online.dataset.detectedIndex;
            if (selectedIndex !== index) {
                stopInfo();
                selectedIndex = index;
                infoTimer = setInterval(pollInfo, 5000);
                pollInfo();
            }
        }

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
                            if (panel.dataset.state !== 'online') {
                                showInfo(panel, null);
                            }
                        });
                        syncInfo();
                    } else {
                        stopInfo();
                    }
                },
                error: stopInfo,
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
            } else {
                stopInfo();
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
