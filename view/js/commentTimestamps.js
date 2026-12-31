$(function () {
    const area = document.getElementById('commentsArea');
    if (!area || area.dataset.timestampsReady) return;
    area.dataset.timestampsReady = '1';

    function getPlayer() {
        const usable = video => typeof video?.currentTime === 'function' && typeof video.play === 'function' && !video.isDisposed?.();
        if (usable(window.player)) return window.player;
        const video = window.videojs?.getPlayer?.('mainVideo');
        return usable(video) ? video : null;
    }

    function linkText(node) {
        const text = node.data;
        const pattern = /(?<![\w:.])(\d{1,2}:[0-5]\d:[0-5]\d|[0-5]?\d:[0-5]\d)(?![\w:])/g;
        const parts = [];
        let start = 0;
        for (const match of text.matchAll(pattern)) {
            const seconds = match[0].split(':').reduce((total, part) => total * 60 + Number(part), 0);
            const link = document.createElement('a');
            link.href = '#t=' + seconds;
            link.className = 'commentTimestamp';
            link.dataset.seek = String(seconds);
            link.textContent = match[0];
            parts.push(text.slice(start, match.index), link);
            start = match.index + match[0].length;
        }
        if (parts.length) node.replaceWith(...parts, text.slice(start));
    }

    function linkify(comment, video) {
        // Restore server-generated timestamps to text so their ranges and boundaries
        // are checked together with surrounding text and inline handlers are removed.
        const legacy = comment.querySelectorAll('a[href="javascript:void(0)"]');
        let restored = false;
        for (const link of legacy) {
            if (link.children.length || !/^(?:\d{1,2}:)?\d{1,2}:\d{2}$/.test(link.textContent)) continue;
            const handler = link.getAttribute('onclick');
            if (handler && !handler.includes('player.currentTime(')) continue;
            link.replaceWith(link.textContent);
            restored = true;
        }
        if (restored) comment.normalize();
        if (!video) return;

        const walker = document.createTreeWalker(comment, NodeFilter.SHOW_TEXT);
        const nodes = [];
        while (walker.nextNode()) {
            const node = walker.currentNode;
            if (node.data.includes(':') && !node.parentElement.closest('a, code, pre, textarea, button')) {
                nodes.push(node);
            }
        }
        nodes.forEach(linkText);
    }

    function scan() {
        const video = getPlayer();
        area.querySelectorAll('.commentText').forEach(comment => linkify(comment, video));
    }

    const observer = new MutationObserver(function (records) {
        const video = getPlayer();
        const comments = new Set();
        for (const record of records) {
            for (const node of record.addedNodes) {
                if (!area.contains(node)) continue;
                const element = node.nodeType === 1 ? node : node.parentElement;
                const comment = element.closest('.commentText');
                if (comment) comments.add(comment);
                else element.querySelectorAll('.commentText').forEach(item => comments.add(item));
            }
        }
        comments.forEach(comment => linkify(comment, video));
        // Discard the mutations produced by our own synchronous replacements.
        observer.takeRecords();
    });
    scan();
    observer.observe(area, {childList: true, subtree: true});
    if (!getPlayer()) {
        function onSetup(video) {
            if (video.id() !== 'mainVideo') return;
            window.videojs.removeHook('setup', onSetup);
            video.ready(scan);
        }
        window.videojs?.hook?.('setup', onSetup);
        if (document.readyState !== 'complete') window.addEventListener('load', scan, {once: true});
    }

    let cancelPending;
    area.addEventListener('click', function (event) {
        const link = event.target.closest('.commentText a.commentTimestamp[data-seek]');
        if (!link) return;
        event.preventDefault();
        const video = getPlayer();
        if (!video || !/^\d{1,6}$/.test(link.dataset.seek)) return;
        cancelPending?.();
        cancelPending = null;
        const seconds = Number(link.dataset.seek);
        const element = video.el?.() || document.getElementById('mainVideo');
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        function seek() {
            const duration = video.duration?.();
            video.currentTime(Number.isFinite(duration) && duration > 0 ? Math.min(seconds, duration) : seconds);
        }

        if (video.duration?.() > 0 || !video.on) {
            seek();
        } else {
            // Media is not loaded before playback, so seek once it reports its length.
            const cancel = function () {
                video.off?.('loadedmetadata', onLoaded);
                video.off?.('canplay', onLoaded);
                video.off?.('dispose', cancel);
                if (cancelPending === cancel) cancelPending = null;
            };
            function onLoaded() {
                cancel();
                seek();
            }
            cancelPending = cancel;
            video.on('loadedmetadata', onLoaded);
            video.on('canplay', onLoaded);
            video.on('dispose', cancel);
        }

        try {
            video.play()?.catch(() => { /* The browser may require another gesture. */ });
        } catch (error) {
            console.debug('Comment timestamp playback unavailable', error);
        }
        if (element) {
            if (event.detail === 0) element.focus?.({preventScroll: true});
            element.scrollIntoView({block: 'center', behavior: reduced ? 'auto' : 'smooth'});
        }
    });
});
