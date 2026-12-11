(function () {
    'use strict';

    const STORAGE_KEY = 'nt_bg_audio_v1';
    let hls = null;
    let audioEl = null;
    let barEl = null;
    let playBtnEl = null;
    let statusEl = null;
    let currentState = null;

    function readState() {
        try {
            const raw = localStorage.getItem(STORAGE_KEY);
            if (!raw) return null;
            const parsed = JSON.parse(raw);
            return parsed && parsed.active && parsed.stream ? parsed : null;
        } catch (_) {
            return null;
        }
    }

    function writeState(next) {
        try {
            if (!next) {
                localStorage.removeItem(STORAGE_KEY);
            } else {
                localStorage.setItem(STORAGE_KEY, JSON.stringify(next));
            }
        } catch (_) {}
    }

    function stopAndDestroy() {
        if (hls) {
            hls.destroy();
            hls = null;
        }
        if (audioEl) {
            audioEl.pause();
            audioEl.removeAttribute('src');
            audioEl.load();
            audioEl.remove();
            audioEl = null;
        }
        if (barEl) {
            barEl.remove();
            barEl = null;
        }
        document.body.classList.remove('has-bg-audio-bar');
        currentState = null;
        writeState(null);
    }

    function updateBarPlayUI() {
        if (!playBtnEl || !audioEl) return;
        const paused = audioEl.paused || audioEl.ended;
        playBtnEl.textContent = paused ? 'Play' : 'Pause';
        if (statusEl) {
            statusEl.textContent = paused ? 'Paused · Background Audio' : 'Playing in background';
        }
        if ('mediaSession' in navigator) {
            try {
                navigator.mediaSession.playbackState = paused ? 'paused' : 'playing';
            } catch (_) {}
        }
    }

    function setupMediaSession(state) {
        if (!('mediaSession' in navigator)) return;
        try {
            const artwork = state.poster ? [{ src: state.poster, sizes: '512x512', type: 'image/jpeg' }] : [];
            navigator.mediaSession.metadata = new MediaMetadata({
                title: state.title || 'Lecture Audio',
                artist: state.context || 'NTabhay.cc',
                album: 'NTabhay.cc',
                artwork: artwork,
            });
            navigator.mediaSession.setActionHandler('play', function () {
                if (audioEl) audioEl.play().catch(function () {});
            });
            navigator.mediaSession.setActionHandler('pause', function () {
                if (audioEl) audioEl.pause();
            });
            navigator.mediaSession.setActionHandler('seekbackward', function () {
                if (audioEl) audioEl.currentTime = Math.max(0, audioEl.currentTime - 10);
            });
            navigator.mediaSession.setActionHandler('seekforward', function () {
                if (audioEl) audioEl.currentTime = audioEl.currentTime + 10;
            });
        } catch (_) {}
    }

    function loadHlsScript(cb) {
        if (window.Hls) {
            cb();
            return;
        }
        const script = document.createElement('script');
        script.src = 'https://cdn.jsdelivr.net/npm/hls.js@1/dist/hls.min.js';
        script.onload = cb;
        script.onerror = cb;
        document.head.appendChild(script);
    }

    function buildMiniBar(state) {
        if (barEl) barEl.remove();

        barEl = document.createElement('div');
        barEl.className = 'nt-bg-bar';
        barEl.id = 'ntBgAudioBar';
        barEl.setAttribute('role', 'region');
        barEl.setAttribute('aria-label', 'Background lecture audio player');

        const infoLink = document.createElement('a');
        infoLink.className = 'nt-bg-info';
        infoLink.href = state.playerUrl || '/';

        const iconWrap = document.createElement('span');
        iconWrap.className = 'nt-bg-icon';
        iconWrap.setAttribute('aria-hidden', 'true');
        iconWrap.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 18v-6a9 9 0 0 1 18 0v6"/><path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3z"/><path d="M3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z"/></svg>';

        const textCol = document.createElement('div');
        textCol.className = 'nt-bg-text';

        const titleEl = document.createElement('div');
        titleEl.className = 'nt-bg-title';
        titleEl.textContent = state.title || 'Lecture Audio';

        statusEl = document.createElement('div');
        statusEl.className = 'nt-bg-sub';
        statusEl.textContent = 'Background audio ready';

        textCol.appendChild(titleEl);
        textCol.appendChild(statusEl);
        infoLink.appendChild(iconWrap);
        infoLink.appendChild(textCol);

        infoLink.addEventListener('click', function () {
            if (currentState && audioEl) {
                currentState.currentTime = audioEl.currentTime || 0;
                currentState.playing = !audioEl.paused;
                writeState(currentState);
            }
        });

        const controls = document.createElement('div');
        controls.className = 'nt-bg-actions';

        const back10Btn = document.createElement('button');
        back10Btn.type = 'button';
        back10Btn.className = 'nt-bg-btn';
        back10Btn.textContent = '-10s';
        back10Btn.addEventListener('click', function () {
            if (audioEl) audioEl.currentTime = Math.max(0, audioEl.currentTime - 10);
        });

        playBtnEl = document.createElement('button');
        playBtnEl.type = 'button';
        playBtnEl.className = 'nt-bg-btn nt-bg-btn-primary';
        playBtnEl.textContent = 'Play';
        playBtnEl.addEventListener('click', function () {
            if (!audioEl) return;
            if (audioEl.paused || audioEl.ended) {
                audioEl.play().catch(function () {});
            } else {
                audioEl.pause();
            }
        });

        const fwd10Btn = document.createElement('button');
        fwd10Btn.type = 'button';
        fwd10Btn.className = 'nt-bg-btn';
        fwd10Btn.textContent = '+10s';
        fwd10Btn.addEventListener('click', function () {
            if (audioEl) audioEl.currentTime = (audioEl.currentTime || 0) + 10;
        });

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'nt-bg-close';
        closeBtn.setAttribute('aria-label', 'Stop background audio');
        closeBtn.textContent = '×';
        closeBtn.addEventListener('click', stopAndDestroy);

        controls.appendChild(back10Btn);
        controls.appendChild(playBtnEl);
        controls.appendChild(fwd10Btn);
        controls.appendChild(closeBtn);

        barEl.appendChild(infoLink);
        barEl.appendChild(controls);
        document.body.appendChild(barEl);
        document.body.classList.add('has-bg-audio-bar');
    }

    function startAudioStream(state) {
        currentState = state;
        buildMiniBar(state);

        audioEl = document.createElement('audio');
        audioEl.preload = 'auto';
        audioEl.style.display = 'none';
        document.body.appendChild(audioEl);

        setupMediaSession(state);

        audioEl.addEventListener('play', updateBarPlayUI);
        audioEl.addEventListener('pause', updateBarPlayUI);
        audioEl.addEventListener('ended', updateBarPlayUI);
        audioEl.addEventListener('timeupdate', function () {
            if (!currentState || !audioEl) return;
            currentState.currentTime = audioEl.currentTime || 0;
            currentState.playing = !audioEl.paused;
            writeState(currentState);
        });

        function applyStartAndPlay() {
            if (!audioEl) return;
            const targetTime = Number.isFinite(state.currentTime) && state.currentTime > 0 ? state.currentTime : 0;
            if (targetTime > 0) {
                try { audioEl.currentTime = targetTime; } catch (_) {}
            }
            if (Number.isFinite(state.playbackRate) && state.playbackRate > 0) {
                audioEl.playbackRate = state.playbackRate;
            }
            if (state.playing !== false) {
                audioEl.play().then(updateBarPlayUI).catch(function () {
                    updateBarPlayUI();
                    if (statusEl) statusEl.textContent = 'Tap Play to continue audio';
                });
            } else {
                updateBarPlayUI();
            }
        }

        loadHlsScript(function () {
            if (!audioEl) return;
            if (window.Hls && window.Hls.isSupported()) {
                hls = new window.Hls({ enableWorker: true });
                hls.loadSource(state.stream);
                hls.attachMedia(audioEl);
                hls.on(window.Hls.Events.MANIFEST_PARSED, applyStartAndPlay);
            } else if (audioEl.canPlayType('application/vnd.apple.mpegurl')) {
                audioEl.src = state.stream;
                audioEl.addEventListener('loadedmetadata', applyStartAndPlay, { once: true });
            } else if (statusEl) {
                statusEl.textContent = 'Audio stream unsupported here';
            }
        });
    }

    // Keep audio uninterrupted when navigating between home and batch pages (PHP & GitHub Pages)
    function isSoftRoutePathname(pathname) {
        return pathname === '/' || /^\/(?:[^/]+\/)?(?:index\.(?:php|html)|batch(?:\.(?:php|html))?)?$/i.test(pathname);
    }

    function canSoftNavigate(anchor) {
        if (!anchor || anchor.target === '_blank' || anchor.hasAttribute('download')) return false;
        const href = anchor.getAttribute('href') || '';
        if (!href || href.startsWith('#') || href.startsWith('mailto:')) return false;
        let url;
        try {
            url = new URL(anchor.href, window.location.origin);
        } catch (_) {
            return false;
        }
        if (url.origin !== window.location.origin) return false;
        return isSoftRoutePathname(url.pathname);
    }

    function executePageScripts(doc) {
        const scripts = doc.querySelectorAll('body script:not([src])');
        scripts.forEach(function (oldScript) {
            const s = document.createElement('script');
            s.textContent = oldScript.textContent || '';
            document.body.appendChild(s);
            s.remove();
        });
    }

    function swapPage(urlStr, pushHistory) {
        fetch(urlStr, { credentials: 'same-origin' })
            .then(function (resp) {
                if (!resp.ok) throw new Error('HTTP ' + resp.status);
                return resp.text();
            })
            .then(function (html) {
                const parser = new DOMParser();
                const doc = parser.parseFromString(html, 'text/html');
                const newHeader = doc.querySelector('header.topbar');
                const newMain = doc.querySelector('main');
                const oldHeader = document.querySelector('header.topbar');
                const oldMain = document.querySelector('main');
                if (!newMain || !oldMain) {
                    window.location.href = urlStr;
                    return;
                }
                if (oldHeader && newHeader) {
                    oldHeader.replaceWith(newHeader);
                }
                oldMain.replaceWith(newMain);
                document.title = doc.title || document.title;
                if (pushHistory) {
                    history.pushState({ ntSoft: true }, '', urlStr);
                }
                window.scrollTo(0, 0);
                executePageScripts(doc);
                if (typeof window.ntInitStaticPage === 'function') {
                    window.ntInitStaticPage();
                }
            })
            .catch(function () {
                window.location.href = urlStr;
            });
    }

    document.addEventListener('click', function (e) {
        if (!audioEl || !currentState) return;
        const anchor = e.target.closest ? e.target.closest('a') : null;
        if (!canSoftNavigate(anchor)) return;
        e.preventDefault();
        swapPage(anchor.href, true);
    });

    window.addEventListener('popstate', function () {
        if (!audioEl || !currentState) return;
        if (isSoftRoutePathname(window.location.pathname)) {
            swapPage(window.location.href, false);
        } else {
            window.location.reload();
        }
    });

    const initialState = readState();
    if (initialState) {
        startAudioStream(initialState);
    }
})();
