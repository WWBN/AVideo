function adjustMarkerWidths() {
    const markers = document.querySelectorAll('.vjs-marker');
    const totalWidth = 100; // Representing 100%
  
    markers.forEach((marker, index) => {
      const currentLeft = parseFloat(marker.style.left);
      let nextLeft = totalWidth;
  
      if (index < markers.length - 1) {
        nextLeft = parseFloat(markers[index + 1].style.left);
      }
  
      const width = nextLeft - currentLeft;
      marker.style.width = `calc(${width}% - 3px)`; 
      marker.classList.add('marker-width-changed');
    });
  }
  
  document.addEventListener("DOMContentLoaded", adjustMarkerWidths);

(function () {
    function init(attempt) {
        const chapters = window.avideoChapters;
        if (!Array.isArray(chapters) || !chapters.length) {
            return;
        }
        const video = window.player || window.videojs?.getPlayer?.('mainVideo');
        if (!video || typeof video.ready !== 'function') {
            if (attempt < 30) {
                setTimeout(() => init(attempt + 1), 150);
            }
            return;
        }
        video.ready(function () {
            const root = video.el();
            if (!root || root.dataset.bookmarkChapters) {
                return;
            }
            root.dataset.bookmarkChapters = '1';
            const control = root.querySelector('.vjs-progress-control');
            const bar = control?.querySelector('.vjs-progress-holder');
            let current;

            function chapterAt(time) {
                for (let i = chapters.length - 1; i >= 0; i--) {
                    if (chapters[i].start <= time) {
                        return chapters[i];
                    }
                }
                return null;
            }

            function updateCurrent() {
                const chapter = chapterAt(video.currentTime());
                if (chapter !== current) {
                    current = chapter;
                    document.querySelectorAll('.bookmark-chapter-item').forEach(item => {
                        const active = chapter !== null && Number(item.dataset.chapterStart) === chapter.start;
                        item.classList.toggle('active', active);
                        if (active) {
                            item.setAttribute('aria-current', 'true');
                        } else {
                            item.removeAttribute('aria-current');
                        }
                    });
                }
                updateLabel();
            }

            // Video.js also refreshes the slider label between timeupdate events.
            let lastLabel;
            let timeLabel = '';
            function updateLabel() {
                if (!bar) {
                    return;
                }
                const label = bar.getAttribute('aria-valuetext') || '';
                if (label !== lastLabel) {
                    timeLabel = label;
                }
                const time = timeLabel || window.videojs.formatTime(video.currentTime());
                lastLabel = current?.title ? time + ' — ' + current.title : time;
                if (label !== lastLabel) {
                    bar.setAttribute('aria-valuetext', lastLabel);
                }
            }

            video.on('timeupdate', updateCurrent);
            video.on('seeked', updateCurrent);
            updateCurrent();
            if (!bar) {
                return;
            }
            const observer = new MutationObserver(updateLabel);
            observer.observe(bar, {attributes: true, attributeFilter: ['aria-valuetext']});
            video.one('dispose', () => observer.disconnect());

            const tip = document.createElement('span');
            tip.className = 'avideo-chapter-tip';
            tip.setAttribute('aria-hidden', 'true');
            function drawTicks() {
                tip.remove();
                bar.querySelectorAll('.avideo-chapter-tick').forEach(tick => tick.remove());
                const duration = video.duration();
                if (!Number.isFinite(duration) || duration <= 0) {
                    return;
                }
                chapters.forEach(chapter => {
                    if (chapter.start <= 0 || chapter.start > duration) {
                        return;
                    }
                    const tick = document.createElement('span');
                    tick.className = 'avideo-chapter-tick';
                    tick.setAttribute('aria-hidden', 'true');
                    tick.style.left = (chapter.start / duration * 100) + '%';
                    bar.appendChild(tick);
                });
            }

            function showTip(event) {
                const duration = video.duration();
                const rect = bar.getBoundingClientRect();
                const point = event.touches ? event.touches[0] : event;
                if (!point || !rect.width || !Number.isFinite(duration) || duration <= 0) {
                    tip.remove();
                    return;
                }
                const ratio = Math.max(0, Math.min(1, (point.clientX - rect.left) / rect.width));
                const chapter = chapterAt(ratio * duration);
                if (!chapter?.title) {
                    tip.remove();
                    return;
                }
                tip.textContent = chapter.title;
                if (!tip.parentNode) {
                    bar.appendChild(tip);
                }
                const half = tip.offsetWidth / 2;
                tip.style.left = Math.max(half, Math.min(rect.width - half, ratio * rect.width)) + 'px';
            }

            video.on('loadedmetadata', drawTicks);
            video.on('durationchange', drawTicks);
            drawTicks();
            control.addEventListener('mousemove', showTip);
            control.addEventListener('mouseleave', () => tip.remove());
            control.addEventListener('touchstart', showTip, {passive: true, capture: true});
            control.addEventListener('touchmove', showTip, {passive: true, capture: true});
            control.addEventListener('touchend', () => tip.remove(), true);
            control.addEventListener('touchcancel', () => tip.remove(), true);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => init(0));
    } else {
        init(0);
    }
})();
  