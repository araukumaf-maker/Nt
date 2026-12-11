(function () {
    'use strict';

    const BG_AUDIO_KEY = 'nt_bg_audio_v1';
    const AUTO_HIDE_MS = 3000;

    function resolveTarget(batches) {
        const st = window.ntStatic;
        if (!st || !Array.isArray(batches)) return null;

        const params = new URLSearchParams(window.location.search);
        const batchId = (params.get('batch') || '').trim();
        const subjectId = (params.get('subject') || '').trim();
        const pathIds = st.parseFolderPath(params.get('path') || '');
        const itemId = (params.get('item') || '').trim();
        const liveId = (params.get('live') || '').trim();

        const batch = st.findById(batches, batchId);
        if (!batch) return null;

        if (liveId) {
            const session = st.findById(batch.live_sessions, liveId);
            if (!session) return null;
            const stream = st.safeUrl(session.url);
            if (!st.isM3u8Url(stream)) return null;

            return {
                stream: stream,
                title: session.title || 'Live Session',
                poster: st.safeUrl(session.image || batch.image),
                context: (batch.title || '') + (session.subject ? ' · ' + session.subject : ''),
                backUrl: st.batchUrl(batch.id, 'live'),
            };
        }

        if (!subjectId || !itemId) return null;
        const subject = st.findById(batch.subjects, subjectId);
        if (!subject) return null;

        let itemsPool = Array.isArray(subject.items) ? subject.items : [];
        let folderLabel = '';
        let backUrl = st.batchUrl(batch.id, 'content', subject.id);

        if (pathIds.length > 0 && Array.isArray(subject.folders) && subject.folders.length > 0) {
            const resolved = st.resolveFolderTrail(subject.folders, pathIds);
            if (!resolved.ok || !resolved.current) return null;
            itemsPool = Array.isArray(resolved.current.items) ? resolved.current.items : [];
            folderLabel = resolved.trail.map(function (f) { return f.title; }).join(' › ');
            backUrl = st.batchUrl(batch.id, 'content', subject.id, pathIds);
        }

        const item = st.findById(itemsPool, itemId);
        if (!item) return null;

        const stream = st.safeUrl(item.url);
        if (!st.isM3u8Url(stream)) return null;

        return {
            stream: stream,
            title: item.title || 'Lecture',
            poster: st.safeUrl(item.image || batch.image),
            context: (subject.title || '') + (folderLabel ? ' · ' + folderLabel : ''),
            backUrl: backUrl,
        };
    }

    function initPlayerWithTarget(target) {
        const STREAM_URL = target.stream;
        const LECTURE_META = {
            title: target.title,
            poster: target.poster,
            context: target.context,
            backUrl: target.backUrl,
        };

        document.title = target.title + ' — NTabhay.cc';

        const stage = document.getElementById('playerStage');
        const video = document.getElementById('ntVideo');
        const gestureLayer = document.getElementById('gestureLayer');
        const seekRippleLeft = document.getElementById('seekRippleLeft');
        const seekRippleRight = document.getElementById('seekRippleRight');
        const holdSpeedBadge = document.getElementById('holdSpeedBadge');
        const bgAudioToast = document.getElementById('bgAudioToast');
        const spinner = document.getElementById('playerSpinner');
        const errorBox = document.getElementById('playerError');
        const errorText = document.getElementById('playerErrorText');
        const retryBtn = document.getElementById('playerRetryBtn');
        const playerBackLink = document.getElementById('playerBackLink');
        const errorBackLink = document.getElementById('errorBackLink');
        const overlayTitle = document.getElementById('playerOverlayTitle');

        if (playerBackLink) playerBackLink.href = target.backUrl;
        if (errorBackLink) errorBackLink.href = target.backUrl;
        if (overlayTitle) overlayTitle.textContent = target.title;
        if (target.poster) video.poster = target.poster;

        const progressTrack = document.getElementById('progressTrack');
        const progressBuffered = document.getElementById('progressBuffered');
        const progressPlayed = document.getElementById('progressPlayed');
        const progressThumb = document.getElementById('progressThumb');
        const timeDisplay = document.getElementById('timeDisplay');

        const centerPlayBtn = document.getElementById('centerPlayBtn');
        const bottomPlayBtn = document.getElementById('bottomPlayBtn');
        const muteBtn = document.getElementById('muteBtn');

        const speedMenuBtn = document.getElementById('speedMenuBtn');
        const speedMenu = document.getElementById('speedMenu');
        const overlaySpeedBadge = document.getElementById('overlaySpeedBadge');

        const qualityMenuBtn = document.getElementById('qualityMenuBtn');
        const qualityMenu = document.getElementById('qualityMenu');
        const qualityMenuItems = document.getElementById('qualityMenuItems');
        const overlayQualityBadge = document.getElementById('overlayQualityBadge');

        const headphoneBtn = document.getElementById('headphoneBtn');
        const pipBtn = document.getElementById('pipBtn');
        const fullscreenBtn = document.getElementById('fullscreenBtn');

        let hls = null;
        let hideTimer = null;
        let toastTimer = null;
        let isSeeking = false;
        let lastTapTime = 0;
        let lastTapZone = '';
        let singleTapTimer = null;

        let holdTimer = null;
        let isHolding2x = false;
        let holdStartX = 0;
        let holdStartY = 0;
        let savedHoldRate = 1;
        let ignoreNextClick = false;
        let isBgAudio = false;
        let resumeTime = 0;

        function readBgAudio() {
            try {
                const raw = localStorage.getItem(BG_AUDIO_KEY);
                return raw ? JSON.parse(raw) : null;
            } catch (_) {
                return null;
            }
        }

        function writeBgAudio(active) {
            try {
                if (!active) {
                    localStorage.removeItem(BG_AUDIO_KEY);
                    return;
                }
                localStorage.setItem(BG_AUDIO_KEY, JSON.stringify({
                    active: true,
                    stream: STREAM_URL,
                    title: LECTURE_META.title,
                    poster: LECTURE_META.poster,
                    context: LECTURE_META.context,
                    backUrl: LECTURE_META.backUrl,
                    playerUrl: window.location.pathname + window.location.search,
                    currentTime: video.currentTime || 0,
                    playbackRate: isHolding2x ? savedHoldRate : (video.playbackRate || 1),
                    playing: !video.paused && !video.ended,
                }));
            } catch (_) {}
        }

        function showToast(msg) {
            if (!bgAudioToast) return;
            bgAudioToast.textContent = msg;
            bgAudioToast.hidden = false;
            clearTimeout(toastTimer);
            toastTimer = setTimeout(function () {
                bgAudioToast.hidden = true;
            }, 2500);
        }

        function setupMediaSession() {
            if (!('mediaSession' in navigator)) return;
            try {
                const artwork = LECTURE_META.poster
                    ? [{ src: LECTURE_META.poster, sizes: '512x512', type: 'image/jpeg' }]
                    : [];
                navigator.mediaSession.metadata = new MediaMetadata({
                    title: LECTURE_META.title || 'Lecture',
                    artist: LECTURE_META.context || 'NTabhay.cc',
                    album: 'NTabhay.cc',
                    artwork: artwork,
                });
                navigator.mediaSession.setActionHandler('play', function () {
                    video.play().catch(function () {});
                });
                navigator.mediaSession.setActionHandler('pause', function () {
                    video.pause();
                });
                navigator.mediaSession.setActionHandler('seekbackward', function () {
                    seekBy(-10, seekRippleLeft);
                });
                navigator.mediaSession.setActionHandler('seekforward', function () {
                    seekBy(10, seekRippleRight);
                });
            } catch (_) {}
        }

        function setBgAudioMode(enabled, silent) {
            isBgAudio = Boolean(enabled);
            headphoneBtn.classList.toggle('is-active', isBgAudio);
            headphoneBtn.setAttribute('aria-pressed', isBgAudio ? 'true' : 'false');
            writeBgAudio(isBgAudio);
            if (isBgAudio) {
                setupMediaSession();
                if (!silent) showToast('Background audio ON — continues on other pages');
            } else if (!silent) {
                showToast('Background audio OFF');
            }
        }

        function formatTime(secs) {
            if (!Number.isFinite(secs) || secs < 0) return '00:00';
            const total = Math.floor(secs);
            const h = Math.floor(total / 3600);
            const m = Math.floor((total % 3600) / 60);
            const s = total % 60;
            const mm = String(m).padStart(2, '0');
            const ss = String(s).padStart(2, '0');
            return h > 0 ? h + ':' + mm + ':' + ss : mm + ':' + ss;
        }

        function scheduleAutoHide() {
            clearTimeout(hideTimer);
            if (!speedMenu.hidden || !qualityMenu.hidden || isSeeking) {
                return;
            }
            hideTimer = setTimeout(function () {
                stage.classList.remove('controls-visible');
            }, AUTO_HIDE_MS);
        }

        function showControls() {
            stage.classList.add('controls-visible');
            scheduleAutoHide();
        }

        function hideControls() {
            clearTimeout(hideTimer);
            closeMenus();
            stage.classList.remove('controls-visible');
        }

        function closeMenus() {
            speedMenu.hidden = true;
            qualityMenu.hidden = true;
            speedMenuBtn.setAttribute('aria-expanded', 'false');
            qualityMenuBtn.setAttribute('aria-expanded', 'false');
        }

        function updatePlayStateUI() {
            const isPlaying = !video.paused && !video.ended;
            stage.classList.toggle('is-playing', isPlaying);
        }

        function updateMuteUI() {
            const isMuted = video.muted || video.volume === 0;
            stage.classList.toggle('is-muted', isMuted);
        }

        function updateProgressUI() {
            if (isSeeking) return;
            const dur = Number.isFinite(video.duration) && video.duration > 0 ? video.duration : 0;
            const cur = video.currentTime || 0;
            const pct = dur > 0 ? Math.min(100, Math.max(0, (cur / dur) * 100)) : 0;

            progressPlayed.style.width = pct + '%';
            progressThumb.style.left = pct + '%';
            progressTrack.setAttribute('aria-valuenow', String(Math.round(pct)));
            timeDisplay.textContent = formatTime(cur) + ' / ' + formatTime(dur);

            if (dur > 0 && video.buffered && video.buffered.length > 0) {
                const bufEnd = video.buffered.end(video.buffered.length - 1);
                const bufPct = Math.min(100, Math.max(0, (bufEnd / dur) * 100));
                progressBuffered.style.width = bufPct + '%';
            }
        }

        function togglePlay() {
            closeMenus();
            if (video.paused || video.ended) {
                video.play().catch(function () {});
            } else {
                video.pause();
            }
            showControls();
        }

        function seekBy(delta, rippleEl) {
            const dur = Number.isFinite(video.duration) ? video.duration : 0;
            const next = Math.max(0, dur > 0 ? Math.min(dur, video.currentTime + delta) : video.currentTime + delta);
            video.currentTime = next;
            updateProgressUI();
            if (stage.classList.contains('controls-visible')) {
                scheduleAutoHide();
            }
            if (rippleEl) {
                rippleEl.classList.remove('is-animating');
                void rippleEl.offsetWidth;
                rippleEl.classList.add('is-animating');
            }
        }

        function setSpeed(rate) {
            const num = parseFloat(rate);
            if (!Number.isFinite(num)) return;
            video.playbackRate = num;
            const label = num + 'x';
            speedMenuBtn.textContent = label;
            overlaySpeedBadge.textContent = label;
            speedMenu.querySelectorAll('.hls-popover-item').forEach(function (item) {
                item.classList.toggle('is-active', parseFloat(item.getAttribute('data-speed') || '1') === num);
            });
            closeMenus();
            scheduleAutoHide();
        }

        function setQuality(levelIdx, labelText) {
            const idx = parseInt(levelIdx, 10);
            if (hls) {
                hls.currentLevel = Number.isFinite(idx) ? idx : -1;
            }
            const label = labelText || (idx === -1 ? 'Auto' : labelText);
            qualityMenuBtn.textContent = label;
            overlayQualityBadge.textContent = label;
            qualityMenuItems.querySelectorAll('.hls-popover-item').forEach(function (item) {
                item.classList.toggle('is-active', parseInt(item.getAttribute('data-level') || '-1', 10) === idx);
            });
            closeMenus();
            scheduleAutoHide();
        }

        function populateQualityOptions(levels) {
            qualityMenuItems.innerHTML = '';
            const options = [{ level: -1, label: 'Auto' }];
            const seenHeights = {};

            if (Array.isArray(levels)) {
                const indexed = levels.map(function (lvl, i) {
                    return { level: i, height: lvl.height || 0, bitrate: lvl.bitrate || 0 };
                });
                indexed.sort(function (a, b) {
                    return (b.height - a.height) || (b.bitrate - a.bitrate);
                });
                indexed.forEach(function (entry) {
                    const lbl = entry.height > 0 ? entry.height + 'p' : Math.round(entry.bitrate / 1000) + 'k';
                    if (seenHeights[lbl]) return;
                    seenHeights[lbl] = true;
                    options.push({ level: entry.level, label: lbl });
                });
            }

            options.forEach(function (opt) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'hls-popover-item' + (opt.level === -1 ? ' is-active' : '');
                btn.setAttribute('data-level', String(opt.level));
                btn.textContent = opt.label;
                btn.addEventListener('click', function () {
                    setQuality(opt.level, opt.label);
                });
                qualityMenuItems.appendChild(btn);
            });
        }

        function togglePiP() {
            if (!document.pictureInPictureEnabled) return;
            if (document.pictureInPictureElement) {
                document.exitPictureInPicture().catch(function () {});
            } else {
                video.requestPictureInPicture().catch(function () {});
            }
            scheduleAutoHide();
        }

        function toggleFullscreen() {
            const fsEl = document.fullscreenElement || document.webkitFullscreenElement;
            if (fsEl) {
                if (document.exitFullscreen) {
                    document.exitFullscreen().catch(function () {});
                } else if (document.webkitExitFullscreen) {
                    document.webkitExitFullscreen();
                }
                if (screen.orientation && screen.orientation.unlock) {
                    try { screen.orientation.unlock(); } catch (_) {}
                }
                scheduleAutoHide();
                return;
            }

            if (stage.requestFullscreen) {
                stage.requestFullscreen().then(function () {
                    if (screen.orientation && screen.orientation.lock) {
                        screen.orientation.lock('landscape').catch(function () {});
                    }
                }).catch(function () {});
            } else if (stage.webkitRequestFullscreen) {
                stage.webkitRequestFullscreen();
            } else if (video.webkitEnterFullscreen) {
                video.webkitEnterFullscreen();
            }
            scheduleAutoHide();
        }

        function initStream() {
            errorBox.hidden = true;
            spinner.hidden = false;

            if (hls) {
                hls.destroy();
                hls = null;
            }

            if (window.Hls && window.Hls.isSupported()) {
                hls = new window.Hls({
                    enableWorker: true,
                    lowLatencyMode: false,
                });
                hls.loadSource(STREAM_URL);
                hls.attachMedia(video);
                hls.on(window.Hls.Events.MANIFEST_PARSED, function (_, data) {
                    spinner.hidden = true;
                    populateQualityOptions(data.levels || hls.levels);
                    if (resumeTime > 0) {
                        try { video.currentTime = resumeTime; } catch (_) {}
                    }
                    video.play().catch(function () {});
                });
                hls.on(window.Hls.Events.ERROR, function (_, data) {
                    if (!data || !data.fatal) return;
                    spinner.hidden = true;
                    if (data.type === window.Hls.ErrorTypes.NETWORK_ERROR) {
                        errorText.textContent = 'Network error loading .m3u8 stream.';
                    } else if (data.type === window.Hls.ErrorTypes.MEDIA_ERROR) {
                        hls.recoverMediaError();
                        return;
                    } else {
                        errorText.textContent = 'Stream playback error. Please check the .m3u8 URL.';
                    }
                    errorBox.hidden = false;
                });
            } else if (video.canPlayType('application/vnd.apple.mpegurl')) {
                populateQualityOptions([]);
                video.src = STREAM_URL;
                video.addEventListener('loadedmetadata', function () {
                    spinner.hidden = true;
                    if (resumeTime > 0) {
                        try { video.currentTime = resumeTime; } catch (_) {}
                    }
                    video.play().catch(function () {});
                }, { once: true });
                video.addEventListener('error', function () {
                    spinner.hidden = true;
                    errorText.textContent = 'Unable to play this .m3u8 stream.';
                    errorBox.hidden = false;
                }, { once: true });
            } else {
                spinner.hidden = true;
                errorText.textContent = 'HLS (.m3u8) playback is not supported in this browser.';
                errorBox.hidden = false;
            }
        }

        if (document.pictureInPictureEnabled && !video.disablePictureInPicture) {
            pipBtn.hidden = false;
        }

        video.addEventListener('play', function () {
            updatePlayStateUI();
            setupMediaSession();
            if (isBgAudio) writeBgAudio(true);
        });
        video.addEventListener('pause', function () {
            updatePlayStateUI();
            if (isBgAudio) writeBgAudio(true);
        });
        video.addEventListener('ended', updatePlayStateUI);
        video.addEventListener('timeupdate', function () {
            updateProgressUI();
            if (isBgAudio) writeBgAudio(true);
        });
        video.addEventListener('progress', updateProgressUI);
        video.addEventListener('loadedmetadata', updateProgressUI);
        video.addEventListener('volumechange', updateMuteUI);
        video.addEventListener('waiting', function () { spinner.hidden = false; });
        video.addEventListener('playing', function () { spinner.hidden = true; errorBox.hidden = true; });
        video.addEventListener('canplay', function () { spinner.hidden = true; });

        centerPlayBtn.addEventListener('click', togglePlay);
        bottomPlayBtn.addEventListener('click', togglePlay);

        document.getElementById('centerBackBtn').addEventListener('click', function () {
            seekBy(-10, seekRippleLeft);
            showControls();
        });
        document.getElementById('bottomBackBtn').addEventListener('click', function () {
            seekBy(-10, seekRippleLeft);
            showControls();
        });
        document.getElementById('centerFwdBtn').addEventListener('click', function () {
            seekBy(10, seekRippleRight);
            showControls();
        });
        document.getElementById('bottomFwdBtn').addEventListener('click', function () {
            seekBy(10, seekRippleRight);
            showControls();
        });

        muteBtn.addEventListener('click', function () {
            video.muted = !video.muted;
            updateMuteUI();
            scheduleAutoHide();
        });

        headphoneBtn.addEventListener('click', function () {
            setBgAudioMode(!isBgAudio, false);
            scheduleAutoHide();
        });

        pipBtn.addEventListener('click', togglePiP);
        fullscreenBtn.addEventListener('click', toggleFullscreen);
        retryBtn.addEventListener('click', initStream);

        window.addEventListener('pagehide', function () {
            if (isBgAudio) writeBgAudio(true);
        });

        speedMenuBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            const willOpen = speedMenu.hidden;
            closeMenus();
            speedMenu.hidden = !willOpen;
            speedMenuBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            if (willOpen) {
                clearTimeout(hideTimer);
            } else {
                scheduleAutoHide();
            }
        });

        qualityMenuBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            const willOpen = qualityMenu.hidden;
            closeMenus();
            qualityMenu.hidden = !willOpen;
            qualityMenuBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            if (willOpen) {
                clearTimeout(hideTimer);
            } else {
                scheduleAutoHide();
            }
        });

        speedMenu.querySelectorAll('.hls-popover-item').forEach(function (btn) {
            btn.addEventListener('click', function () {
                setSpeed(btn.getAttribute('data-speed') || '1');
            });
        });

        function seekFromPointer(clientX) {
            const rect = progressTrack.getBoundingClientRect();
            if (rect.width <= 0) return;
            const ratio = Math.min(1, Math.max(0, (clientX - rect.left) / rect.width));
            const dur = Number.isFinite(video.duration) && video.duration > 0 ? video.duration : 0;
            const pct = ratio * 100;
            progressPlayed.style.width = pct + '%';
            progressThumb.style.left = pct + '%';
            if (dur > 0) {
                video.currentTime = ratio * dur;
                timeDisplay.textContent = formatTime(ratio * dur) + ' / ' + formatTime(dur);
            }
        }

        progressTrack.addEventListener('pointerdown', function (e) {
            isSeeking = true;
            clearTimeout(hideTimer);
            progressTrack.setPointerCapture(e.pointerId);
            seekFromPointer(e.clientX);
        });
        progressTrack.addEventListener('pointermove', function (e) {
            if (!isSeeking) return;
            seekFromPointer(e.clientX);
        });
        progressTrack.addEventListener('pointerup', function () {
            isSeeking = false;
            scheduleAutoHide();
        });

        function startHold2x() {
            if (isHolding2x) return;
            isHolding2x = true;
            ignoreNextClick = true;
            clearTimeout(singleTapTimer);
            savedHoldRate = video.playbackRate || 1;
            video.playbackRate = 2;
            if (holdSpeedBadge) holdSpeedBadge.hidden = false;
        }

        function endHold2x() {
            clearTimeout(holdTimer);
            holdTimer = null;
            if (isHolding2x) {
                isHolding2x = false;
                video.playbackRate = savedHoldRate || 1;
                if (holdSpeedBadge) holdSpeedBadge.hidden = true;
                setTimeout(function () { ignoreNextClick = false; }, 120);
            }
        }

        gestureLayer.addEventListener('contextmenu', function (e) {
            e.preventDefault();
        });

        gestureLayer.addEventListener('pointerdown', function (e) {
            if (!e.isPrimary || e.button > 0) return;
            holdStartX = e.clientX;
            holdStartY = e.clientY;
            clearTimeout(holdTimer);
            holdTimer = setTimeout(startHold2x, 280);
        });

        gestureLayer.addEventListener('pointermove', function (e) {
            if (!holdTimer || isHolding2x) return;
            const dx = Math.abs(e.clientX - holdStartX);
            const dy = Math.abs(e.clientY - holdStartY);
            if (dx > 14 || dy > 14) {
                clearTimeout(holdTimer);
                holdTimer = null;
            }
        });

        gestureLayer.addEventListener('pointerup', endHold2x);
        gestureLayer.addEventListener('pointercancel', endHold2x);

        gestureLayer.addEventListener('click', function (e) {
            if (ignoreNextClick) {
                ignoreNextClick = false;
                return;
            }
            if (!speedMenu.hidden || !qualityMenu.hidden) {
                closeMenus();
                scheduleAutoHide();
                return;
            }
            const rect = gestureLayer.getBoundingClientRect();
            const relX = (e.clientX - rect.left) / (rect.width || 1);
            const zone = relX < 0.35 ? 'left' : (relX > 0.65 ? 'right' : 'center');
            const now = Date.now();

            if (zone !== 'center' && zone === lastTapZone && (now - lastTapTime) < 260) {
                clearTimeout(singleTapTimer);
                lastTapTime = 0;
                lastTapZone = '';
                seekBy(zone === 'left' ? -10 : 10, zone === 'left' ? seekRippleLeft : seekRippleRight);
                return;
            }

            lastTapTime = now;
            lastTapZone = zone;
            clearTimeout(singleTapTimer);

            const toggleControlsNow = function () {
                if (stage.classList.contains('controls-visible')) {
                    hideControls();
                } else {
                    showControls();
                }
            };

            if (zone === 'center') {
                toggleControlsNow();
            } else {
                singleTapTimer = setTimeout(toggleControlsNow, 220);
            }
        });

        stage.addEventListener('pointermove', function (e) {
            if (e.pointerType === 'mouse' && !isSeeking) {
                showControls();
            }
        });

        stage.addEventListener('keydown', function (e) {
            if (e.key === ' ' || e.key === 'k') {
                e.preventDefault();
                togglePlay();
            } else if (e.key === 'ArrowLeft' || e.key === 'j') {
                e.preventDefault();
                seekBy(-10, seekRippleLeft);
            } else if (e.key === 'ArrowRight' || e.key === 'l') {
                e.preventDefault();
                seekBy(10, seekRippleRight);
            } else if (e.key === 'm') {
                video.muted = !video.muted;
                updateMuteUI();
                showControls();
            } else if (e.key === 'f') {
                toggleFullscreen();
            }
        });

        const savedBg = readBgAudio();
        if (savedBg && savedBg.active && savedBg.stream === STREAM_URL) {
            resumeTime = Number.isFinite(savedBg.currentTime) ? savedBg.currentTime : 0;
            if (Number.isFinite(savedBg.playbackRate) && savedBg.playbackRate > 0) {
                setSpeed(savedBg.playbackRate);
            }
            setBgAudioMode(true, true);
        }

        updatePlayStateUI();
        updateMuteUI();
        showControls();
        initStream();
    }

    function showMissingState() {
        const playerScreen = document.getElementById('playerScreen');
        const missingState = document.getElementById('playerMissingState');
        if (playerScreen) playerScreen.hidden = true;
        if (missingState) missingState.hidden = false;
        document.title = 'Lecture Not Found — NTabhay.cc';
    }

    if (window.ntStatic && typeof window.ntStatic.loadBatches === 'function') {
        window.ntStatic.loadBatches().then(function (batches) {
            const target = resolveTarget(batches);
            if (!target) {
                showMissingState();
                return;
            }
            initPlayerWithTarget(target);
        }).catch(showMissingState);
    } else {
        showMissingState();
    }
})();
