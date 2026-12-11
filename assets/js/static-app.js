(function () {
    'use strict';

    const TAG_PALETTE = {
        trending: '#D9A520',
        'class 10th': '#D9A520',
        'class 9th': '#D9A520',
        'class 11th': '#0D9488',
        'class 12th': '#0D9488',
        new: '#0D9488',
    };

    function tagColor(tag) {
        return TAG_PALETTE[String(tag || '').trim().toLowerCase()] || '#D9A520';
    }

    function safeUrl(url) {
        const raw = String(url || '').trim();
        if (!raw) return '';
        if (raw.startsWith('/') && !raw.startsWith('//')) {
            return './' + raw.slice(1);
        }
        if (/^https?:\/\//i.test(raw) || raw.startsWith('./')) {
            return raw;
        }
        return '';
    }

    function isM3u8Url(url) {
        return Boolean(url) && /\.m3u8(\?|$)/i.test(url);
    }

    function findById(list, id) {
        if (!Array.isArray(list) || !id) return null;
        for (let i = 0; i < list.length; i++) {
            if (list[i] && list[i].id === id) return list[i];
        }
        return null;
    }

    function parseFolderPath(raw) {
        return String(raw || '')
            .split(',')
            .map(function (s) { return s.trim(); })
            .filter(Boolean);
    }

    function resolveFolderTrail(folders, pathIds) {
        const trail = [];
        let pool = Array.isArray(folders) ? folders : [];
        let current = null;
        for (let i = 0; i < pathIds.length; i++) {
            const match = findById(pool, pathIds[i]);
            if (!match) return { ok: false, trail: [], current: null };
            current = match;
            trail.push(match);
            pool = Array.isArray(match.folders) ? match.folders : [];
        }
        return { ok: true, trail: trail, current: current };
    }

    function batchUrl(batchId, tab, subjectId, folderPathIds) {
        const params = new URLSearchParams({ id: batchId, tab: tab || 'overview' });
        if (subjectId) params.set('subject', subjectId);
        if (Array.isArray(folderPathIds) && folderPathIds.length > 0) {
            params.set('path', folderPathIds.join(','));
        }
        return './batch.html?' + params.toString();
    }

    function playerUrl(batchId, subjectId, folderPathIds, itemId, liveId) {
        const params = new URLSearchParams({ batch: batchId });
        if (liveId) {
            params.set('live', liveId);
        } else {
            params.set('subject', subjectId);
            if (Array.isArray(folderPathIds) && folderPathIds.length > 0) {
                params.set('path', folderPathIds.join(','));
            }
            params.set('item', itemId);
        }
        return './player.html?' + params.toString();
    }

    const RECENT_CACHE_KEY = 'nt_recent_batches_cache_v1';

    let cachedBatchesPromise = null;
    function loadBatches() {
        if (!cachedBatchesPromise) {
            try {
                const raw = localStorage.getItem(RECENT_CACHE_KEY);
                if (raw) {
                    const parsed = JSON.parse(raw);
                    if (parsed && Array.isArray(parsed.batches) && (Date.now() - Number(parsed.savedAt || 0)) < 180000) {
                        cachedBatchesPromise = Promise.resolve(parsed.batches);
                        return cachedBatchesPromise;
                    }
                }
            } catch (_) {}

            cachedBatchesPromise = fetch('./data/batches.json?t=' + Date.now(), { cache: 'no-store' })
                .then(function (r) {
                    if (!r.ok) throw new Error('Failed to load batches');
                    return r.json();
                })
                .then(function (data) {
                    return Array.isArray(data) ? data : [];
                });
        }
        return cachedBatchesPromise;
    }

    function el(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined && text !== null) node.textContent = String(text);
        return node;
    }

    function svgEl(tag, attrs) {
        const node = document.createElementNS('http://www.w3.org/2000/svg', tag);
        Object.keys(attrs || {}).forEach(function (k) {
            node.setAttribute(k, attrs[k]);
        });
        return node;
    }

    function createArrowSvg() {
        const svg = svgEl('svg', {
            width: '20', height: '20', viewBox: '0 0 24 24',
            fill: 'none', stroke: 'currentColor', 'stroke-width': '2.2',
            'stroke-linecap': 'round', 'stroke-linejoin': 'round',
        });
        svg.appendChild(svgEl('path', { d: 'M5 12h14' }));
        svg.appendChild(svgEl('path', { d: 'm13 6 6 6-6 6' }));
        return svg;
    }

    function createChevronSvg(size) {
        const svg = svgEl('svg', {
            width: String(size || 18), height: String(size || 18), viewBox: '0 0 24 24',
            fill: 'none', stroke: 'currentColor', 'stroke-width': '2.2',
            'stroke-linecap': 'round', 'stroke-linejoin': 'round',
        });
        svg.appendChild(svgEl('path', { d: 'm9 18 6-6-6-6' }));
        return svg;
    }

    function createFolderSvg() {
        const svg = svgEl('svg', { viewBox: '0 0 64 52', width: '52', height: '44' });
        svg.appendChild(svgEl('path', {
            d: 'M4 8C4 4.7 6.7 2 10 2h14l5 6h25c3.3 0 6 2.7 6 6v28c0 3.3-2.7 6-6 6H10c-3.3 0-6-2.7-6-6V8z',
            fill: '#e5b23a',
        }));
        svg.appendChild(svgEl('rect', { x: '4', y: '12', width: '56', height: '36', rx: '6', fill: '#f5cb5c' }));
        return svg;
    }

    function renderHomePage(batches) {
        const gridEl = document.getElementById('batchesGrid');
        const filterEl = document.getElementById('homeFilterPills');
        const emptyNoBatches = document.getElementById('emptyNoBatches');
        const searchEmptyState = document.getElementById('searchEmptyState');
        const searchEmptyText = document.getElementById('searchEmptyText');
        const searchResetBtn = document.getElementById('searchResetBtn');
        const searchForm = document.getElementById('batchSearchForm');
        const searchInput = document.getElementById('batchSearchInput');
        const searchClear = document.getElementById('batchSearchClear');
        if (!gridEl) return;

        const urlParams = new URLSearchParams(window.location.search);
        if (searchInput && urlParams.has('q')) {
            searchInput.value = urlParams.get('q') || '';
        }

        if (batches.length === 0) {
            if (emptyNoBatches) emptyNoBatches.hidden = false;
            return;
        }
        if (emptyNoBatches) emptyNoBatches.hidden = true;

        gridEl.className = batches.length > 1 ? 'batches-grid has-multiple' : 'batches-grid';
        gridEl.innerHTML = '';

        const uniqueTags = {};
        batches.forEach(function (b) {
            const key = String(b.tag || '').toLowerCase();
            if (key && !uniqueTags[key]) uniqueTags[key] = b.tag;
        });

        let activeTag = 'all';
        const tagKeys = Object.keys(uniqueTags);
        if (filterEl) {
            filterEl.innerHTML = '';
            if (tagKeys.length > 1) {
                filterEl.hidden = false;
                const allBtn = el('button', 'filter-pill is-active', 'All');
                allBtn.type = 'button';
                allBtn.setAttribute('data-filter', 'all');
                filterEl.appendChild(allBtn);

                tagKeys.forEach(function (tk) {
                    const btn = el('button', 'filter-pill', uniqueTags[tk]);
                    btn.type = 'button';
                    btn.setAttribute('data-filter', tk);
                    filterEl.appendChild(btn);
                });
            } else {
                filterEl.hidden = true;
            }
        }

        const cards = [];
        batches.forEach(function (batch) {
            const card = el('a', 'batch-card');
            card.href = batchUrl(batch.id, 'overview');
            card.setAttribute('data-tag-key', String(batch.tag || '').toLowerCase());
            card.setAttribute('data-title', String(batch.title || ''));
            card.setAttribute('data-tag', String(batch.tag || ''));

            const thumbWrap = el('div', 'batch-thumb-wrap');
            const img = el('img', 'batch-thumb');
            img.src = safeUrl(batch.image);
            img.alt = batch.title || '';
            img.loading = 'lazy';
            img.addEventListener('error', function () { thumbWrap.classList.add('is-fallback'); });
            const fallback = el('div', 'batch-thumb-fallback');
            fallback.appendChild(el('span', '', 'Batch Banner'));
            thumbWrap.appendChild(img);
            thumbWrap.appendChild(fallback);

            const body = el('div', 'batch-body');
            const tagRow = el('div', 'batch-tag');
            const dot = el('span', 'batch-tag-dot');
            dot.style.backgroundColor = tagColor(batch.tag);
            tagRow.appendChild(dot);
            tagRow.appendChild(el('span', '', batch.tag || ''));
            body.appendChild(tagRow);
            body.appendChild(el('h2', 'batch-title', batch.title || ''));

            const divider = el('div', 'batch-divider');
            const footer = el('div', 'batch-footer');
            footer.appendChild(el('span', 'batch-open-label', 'Open batch'));
            const arrowSpan = el('span', 'batch-open-arrow');
            arrowSpan.appendChild(createArrowSvg());
            footer.appendChild(arrowSpan);

            card.appendChild(thumbWrap);
            card.appendChild(body);
            card.appendChild(divider);
            card.appendChild(footer);
            gridEl.appendChild(card);
            cards.push(card);
        });

        function applyFilters() {
            const rawQuery = searchInput ? searchInput.value.trim() : '';
            const query = rawQuery.toLowerCase();
            let visibleCount = 0;

            if (searchClear) searchClear.classList.toggle('is-visible', rawQuery.length > 0);
            cards.forEach(function (card) {
                const tk = card.getAttribute('data-tag-key') || '';
                const t = (card.getAttribute('data-title') || '').toLowerCase();
                const tg = (card.getAttribute('data-tag') || '').toLowerCase();
                const visible = (activeTag === 'all' || tk === activeTag) && (!query || t.indexOf(query) !== -1 || tg.indexOf(query) !== -1);
                card.style.display = visible ? '' : 'none';
                if (visible) visibleCount += 1;
            });

            if (searchEmptyState && cards.length > 0) {
                const showEmpty = visibleCount === 0;
                searchEmptyState.classList.toggle('is-visible', showEmpty);
                if (showEmpty && searchEmptyText) {
                    searchEmptyText.textContent = rawQuery ? 'No batches found for "' + rawQuery + '".' : 'No batches match the selected category.';
                }
            }
        }

        if (filterEl) {
            filterEl.querySelectorAll('.filter-pill').forEach(function (pill) {
                pill.addEventListener('click', function () {
                    activeTag = pill.getAttribute('data-filter') || 'all';
                    filterEl.querySelectorAll('.filter-pill').forEach(function (b) {
                        b.classList.toggle('is-active', b === pill);
                    });
                    applyFilters();
                });
            });
        }
        if (searchInput) searchInput.addEventListener('input', applyFilters);
        if (searchClear) {
            searchClear.addEventListener('click', function () {
                if (searchInput) { searchInput.value = ''; searchInput.focus(); }
                applyFilters();
            });
        }
        if (searchResetBtn) {
            searchResetBtn.addEventListener('click', function () {
                activeTag = 'all';
                if (filterEl) {
                    filterEl.querySelectorAll('.filter-pill').forEach(function (b) {
                        b.classList.toggle('is-active', b.getAttribute('data-filter') === 'all');
                    });
                }
                if (searchInput) { searchInput.value = ''; searchInput.focus(); }
                applyFilters();
            });
        }
        if (searchForm) {
            searchForm.addEventListener('submit', function (e) {
                e.preventDefault();
                applyFilters();
                if (searchInput) searchInput.blur();
            });
        }
        applyFilters();
    }

    function renderFoldersList(container, folders, batchId, subjectId, basePathIds) {
        const list = el('div', 'folders-list');
        folders.forEach(function (fld) {
            const nextPath = basePathIds.concat([fld.id]);
            const card = el('a', 'folder-card');
            card.href = batchUrl(batchId, 'content', subjectId, nextPath);

            const iconWrap = el('div', 'folder-icon-wrap');
            iconWrap.appendChild(createFolderSvg());

            const meta = el('div', 'folder-meta');
            meta.appendChild(el('div', 'folder-title', fld.title || ''));
            meta.appendChild(el('div', 'subject-counts', 'PDFs: ' + (fld.pdfs || 0) + ', Videos: ' + (fld.videos || 0) + ', Tests: ' + (fld.tests || 0)));

            const chev = el('span', 'folder-chevron-circle');
            chev.appendChild(createChevronSvg(16));

            card.appendChild(iconWrap);
            card.appendChild(meta);
            card.appendChild(chev);
            list.appendChild(card);
        });
        container.appendChild(list);
    }

    function renderResourceItems(container, items, pdfs, videos, tests, batchId, subjectId, pathIds) {
        if (!Array.isArray(items) || items.length === 0) {
            const empty = el('div', 'panel-empty');
            empty.appendChild(el('p', '', 'Scheduled content (PDFs: ' + (pdfs || 0) + ', Videos: ' + (videos || 0) + ', Tests: ' + (tests || 0) + ') will appear here once added.'));
            container.appendChild(empty);
            return;
        }

        const list = el('div', 'subject-items-list');
        items.forEach(function (item) {
            const rawUrl = safeUrl(item.url);
            const m3u8 = isM3u8Url(rawUrl);

            if (item.image) {
                const tag = rawUrl ? 'a' : 'article';
                const card = el(tag, rawUrl ? 'lecture-card lecture-card-clickable' : 'lecture-card');
                if (rawUrl) {
                    card.href = m3u8 ? playerUrl(batchId, subjectId, pathIds, item.id) : rawUrl;
                    if (!m3u8) card.rel = 'noopener noreferrer';
                }

                const thumbWrap = el('div', 'lecture-thumb-wrap');
                const img = el('img', 'lecture-thumb');
                img.src = safeUrl(item.image);
                img.alt = item.title || '';
                img.loading = 'lazy';
                thumbWrap.appendChild(img);
                if (item.badge) {
                    thumbWrap.appendChild(el('span', 'lecture-badge-overlay', item.badge));
                }

                const body = el('div', 'lecture-card-body');
                body.appendChild(el('div', 'lecture-title', item.title || ''));
                card.appendChild(thumbWrap);
                card.appendChild(body);
                list.appendChild(card);
            } else {
                const row = el('div', 'resource-row');
                const meta = el('div', 'resource-meta');
                const rType = item.type || 'pdf';
                const badge = el('span', 'resource-badge resource-badge-' + rType, String(item.badge || rType).toUpperCase());
                meta.appendChild(badge);
                meta.appendChild(el('span', 'resource-title', item.title || ''));
                row.appendChild(meta);

                if (rawUrl) {
                    const btn = el('a', 'btn btn-primary btn-sm', m3u8 ? 'Watch' : (rType === 'pdf' ? 'Open PDF' : 'Open'));
                    btn.href = m3u8 ? playerUrl(batchId, subjectId, pathIds, item.id) : rawUrl;
                    if (!m3u8) { btn.target = '_blank'; btn.rel = 'noopener noreferrer'; }
                    row.appendChild(btn);
                }
                list.appendChild(row);
            }
        });
        container.appendChild(list);
    }

    function renderBatchPage(batches) {
        const shell = document.getElementById('courseShell');
        const notFoundEl = document.getElementById('batchNotFound');
        if (!shell) return;

        const params = new URLSearchParams(window.location.search);
        const batchId = (params.get('id') || '').trim();
        const reqTab = (params.get('tab') || 'overview').trim().toLowerCase();
        const activeTab = ['overview', 'timetable', 'content', 'live'].indexOf(reqTab) !== -1 ? reqTab : 'overview';
        const batch = findById(batches, batchId);

        if (!batch) {
            shell.hidden = true;
            if (notFoundEl) notFoundEl.hidden = false;
            document.title = 'Batch Not Found — NTabhay.cc';
            return;
        }

        if (notFoundEl) notFoundEl.hidden = true;
        shell.hidden = false;

        const titleEl = document.getElementById('courseDetailTitle');
        const badgeEl = document.getElementById('enrolledLabel');
        const tabsEl = document.getElementById('courseTabs');
        const panelsEl = document.getElementById('coursePanels');

        if (titleEl) titleEl.textContent = batch.detail_title || batch.title || '';
        if (badgeEl) badgeEl.textContent = batch.enrolled_label || 'Enrolled';
        document.title = (batch.detail_title || batch.title || 'Batch') + ' — NTabhay.cc';

        if (tabsEl) {
            tabsEl.innerHTML = '';
            [
                ['overview', 'Overview'],
                ['timetable', 'Time Table'],
                ['content', 'Content'],
                ['live', 'Live'],
            ].forEach(function (pair) {
                const a = el('a', 'course-tab' + (activeTab === pair[0] ? ' is-active' : ''), pair[1]);
                a.href = batchUrl(batch.id, pair[0]);
                tabsEl.appendChild(a);
            });
        }

        if (!panelsEl) return;
        panelsEl.innerHTML = '';
        const panel = el('section', 'course-panel is-active');

        if (activeTab === 'overview') {
            const ov = batch.overview || {};
            const points = Array.isArray(ov.points) ? ov.points : [];
            if (!ov.notice && points.length === 0) {
                const empty = el('div', 'panel-empty');
                empty.appendChild(el('p', '', 'Course overview details will be updated soon.'));
                panel.appendChild(empty);
            } else {
                if (ov.notice) panel.appendChild(el('p', 'overview-notice', ov.notice));
                if (points.length > 0) {
                    const ptsWrap = el('div', 'overview-points');
                    points.forEach(function (pt) { ptsWrap.appendChild(el('p', 'overview-point', pt)); });
                    panel.appendChild(ptsWrap);
                }
                if (ov.footer_brand || ov.footer_copyright) {
                    const sign = el('div', 'overview-signoff');
                    if (ov.footer_brand) sign.appendChild(el('div', 'overview-signoff-brand', ov.footer_brand));
                    if (ov.footer_copyright) sign.appendChild(el('div', 'overview-signoff-copy', ov.footer_copyright));
                    panel.appendChild(sign);
                }
            }
        } else if (activeTab === 'timetable') {
            const ttList = Array.isArray(batch.timetable) ? batch.timetable : [];
            if (ttList.length === 0) {
                const empty = el('div', 'panel-empty');
                empty.appendChild(el('p', '', 'No time table images uploaded yet.'));
                panel.appendChild(empty);
            } else {
                const stack = el('div', 'timetable-stack');
                ttList.forEach(function (tt) {
                    const btn = el('button', 'timetable-card js-zoom-img');
                    btn.type = 'button';
                    const src = safeUrl(tt.image);
                    btn.setAttribute('data-src', src);
                    btn.setAttribute('data-caption', tt.title || 'Time Table');
                    const img = el('img', 'timetable-img');
                    img.src = src;
                    img.alt = tt.title || 'Time Table';
                    img.loading = 'lazy';
                    btn.appendChild(img);
                    stack.appendChild(btn);
                });
                panel.appendChild(stack);
            }
        } else if (activeTab === 'content') {
            const subjects = Array.isArray(batch.subjects) ? batch.subjects : [];
            const subjectId = (params.get('subject') || '').trim();
            const pathIds = parseFolderPath(params.get('path') || params.get('folder') || '');
            const activeSubject = subjectId ? findById(subjects, subjectId) : null;

            if (subjects.length === 0) {
                const empty = el('div', 'panel-empty');
                empty.appendChild(el('p', '', 'Subjects and course materials will appear here soon.'));
                panel.appendChild(empty);
            } else if (activeSubject) {
                const resolved = pathIds.length > 0 && Array.isArray(activeSubject.folders)
                    ? resolveFolderTrail(activeSubject.folders, pathIds)
                    : { ok: false, trail: [], current: null };
                const validPath = resolved.ok ? pathIds : [];
                const activeFolder = resolved.ok ? resolved.current : null;
                const trail = resolved.ok ? resolved.trail : [];

                document.title = (activeFolder ? activeFolder.title + ' · ' : '') + activeSubject.title + ' — NTabhay.cc';

                const crumbBar = el('div', 'content-crumb-bar');
                const parentPath = validPath.length > 0 ? validPath.slice(0, -1) : [];
                const backLink = el('a', 'content-back-btn', '‹ Back');
                backLink.href = activeFolder ? batchUrl(batch.id, 'content', activeSubject.id, parentPath) : batchUrl(batch.id, 'content');
                crumbBar.appendChild(backLink);
                crumbBar.appendChild(el('span', 'content-crumb-sep', '›'));

                if (trail.length === 0) {
                    crumbBar.appendChild(el('span', 'content-crumb-label', activeSubject.title));
                } else {
                    const subCrumb = el('a', 'content-crumb-link', activeSubject.title);
                    subCrumb.href = batchUrl(batch.id, 'content', activeSubject.id);
                    crumbBar.appendChild(subCrumb);

                    const runPath = [];
                    trail.forEach(function (fld, idx) {
                        runPath.push(fld.id);
                        crumbBar.appendChild(el('span', 'content-crumb-sep', '›'));
                        if (idx === trail.length - 1) {
                            crumbBar.appendChild(el('span', 'content-crumb-label', fld.title));
                        } else {
                            const fLink = el('a', 'content-crumb-link', fld.title);
                            fLink.href = batchUrl(batch.id, 'content', activeSubject.id, runPath.slice());
                            crumbBar.appendChild(fLink);
                        }
                    });
                }
                panel.appendChild(crumbBar);

                if (activeFolder) {
                    if (Array.isArray(activeFolder.folders) && activeFolder.folders.length > 0) {
                        renderFoldersList(panel, activeFolder.folders, batch.id, activeSubject.id, validPath);
                        if (Array.isArray(activeFolder.items) && activeFolder.items.length > 0) {
                            const wrap = el('div');
                            wrap.style.marginTop = '16px';
                            renderResourceItems(wrap, activeFolder.items, activeFolder.pdfs, activeFolder.videos, activeFolder.tests, batch.id, activeSubject.id, validPath);
                            panel.appendChild(wrap);
                        }
                    } else {
                        renderResourceItems(panel, activeFolder.items, activeFolder.pdfs, activeFolder.videos, activeFolder.tests, batch.id, activeSubject.id, validPath);
                    }
                } else if (Array.isArray(activeSubject.folders) && activeSubject.folders.length > 0) {
                    renderFoldersList(panel, activeSubject.folders, batch.id, activeSubject.id, []);
                } else {
                    renderResourceItems(panel, activeSubject.items, activeSubject.pdfs, activeSubject.videos, activeSubject.tests, batch.id, activeSubject.id, []);
                }
            } else {
                const subList = el('div', 'subjects-list');
                subjects.forEach(function (sub) {
                    const card = el('a', 'subject-card');
                    card.href = batchUrl(batch.id, 'content', sub.id);
                    const icon = el('img', 'subject-icon');
                    icon.src = safeUrl(sub.icon);
                    icon.alt = sub.title || '';
                    icon.loading = 'lazy';
                    const meta = el('div', 'subject-meta');
                    meta.appendChild(el('div', 'subject-title', sub.title || ''));
                    meta.appendChild(el('div', 'subject-counts', 'PDFs: ' + (sub.pdfs || 0) + ', Videos: ' + (sub.videos || 0) + ', Tests: ' + (sub.tests || 0)));
                    const chev = el('span', 'subject-chevron');
                    chev.appendChild(createChevronSvg(18));
                    card.appendChild(icon);
                    card.appendChild(meta);
                    card.appendChild(chev);
                    subList.appendChild(card);
                });
                panel.appendChild(subList);
            }
        } else {
            const liveList = Array.isArray(batch.live) ? batch.live : [];
            if (liveList.length === 0) {
                const empty = el('div', 'panel-empty');
                empty.appendChild(el('p', '', 'No live classes scheduled right now. Check the Time Table tab for upcoming sessions.'));
                panel.appendChild(empty);
            } else {
                const grid = el('div', 'live-list');
                liveList.forEach(function (session) {
                    const isLiveNow = session.status === 'live';
                    const liveUrl = safeUrl(session.url);
                    const m3u8 = isM3u8Url(liveUrl);
                    const tag = liveUrl ? 'a' : 'article';
                    const card = el(tag, liveUrl ? 'live-card live-card-clickable' : 'live-card');
                    if (liveUrl) {
                        card.href = m3u8 ? playerUrl(batch.id, '', [], '', session.id) : liveUrl;
                        if (!m3u8) card.rel = 'noopener noreferrer';
                    }

                    const badge = el('span', 'live-badge ' + (isLiveNow ? 'is-live' : 'is-upcoming'), isLiveNow ? '● LIVE NOW' : 'Upcoming');
                    if (session.image) {
                        const tw = el('div', 'live-thumb-wrap');
                        const img = el('img', 'live-thumb');
                        img.src = safeUrl(session.image);
                        img.alt = session.title || '';
                        img.loading = 'lazy';
                        badge.classList.add('live-badge-overlay');
                        tw.appendChild(img);
                        tw.appendChild(badge);
                        card.appendChild(tw);
                    }

                    const body = el('div', 'live-card-body');
                    if (!session.image) {
                        const top = el('div', 'live-card-top');
                        top.appendChild(badge);
                        body.appendChild(top);
                    }
                    body.appendChild(el('h2', 'live-title', session.title || ''));
                    const metaRow = el('div', 'live-meta-row');
                    const dText = session.date_label || session.schedule || '';
                    if (dText) metaRow.appendChild(el('span', 'live-meta-item', dText));
                    if (session.time_label) metaRow.appendChild(el('span', 'live-time-pill', session.time_label));
                    body.appendChild(metaRow);
                    if (session.subject) body.appendChild(el('p', 'live-subject', session.subject));
                    card.appendChild(body);
                    grid.appendChild(card);
                });
                panel.appendChild(grid);
            }
        }

        panelsEl.appendChild(panel);
        bindLightbox();
    }

    function bindLightbox() {
        const lightbox = document.getElementById('imageLightbox');
        const lightboxImg = document.getElementById('lightboxImg');
        const lightboxClose = document.getElementById('lightboxClose');
        if (!lightbox || !lightboxImg) return;

        document.querySelectorAll('.js-zoom-img').forEach(function (btn) {
            btn.addEventListener('click', function () {
                lightboxImg.src = btn.getAttribute('data-src') || '';
                lightboxImg.alt = btn.getAttribute('data-caption') || 'Time Table';
                lightbox.classList.add('is-open');
                lightbox.setAttribute('aria-hidden', 'false');
            });
        });

        function closeLightbox() {
            lightbox.classList.remove('is-open');
            lightbox.setAttribute('aria-hidden', 'true');
        }

        if (lightboxClose) lightboxClose.onclick = closeLightbox;
        lightbox.onclick = function (e) { if (e.target === lightbox) closeLightbox(); };
        document.onkeydown = function (e) {
            if (e.key === 'Escape' && lightbox.classList.contains('is-open')) closeLightbox();
        };
    }

    function initPage() {
        const pageType = document.body.getAttribute('data-static-page');
        if (!pageType) return;
        loadBatches().then(function (batches) {
            if (pageType === 'home') renderHomePage(batches);
            if (pageType === 'batch') renderBatchPage(batches);
        }).catch(function () {});
    }

    window.ntStatic = {
        loadBatches: loadBatches,
        safeUrl: safeUrl,
        isM3u8Url: isM3u8Url,
        findById: findById,
        parseFolderPath: parseFolderPath,
        resolveFolderTrail: resolveFolderTrail,
        batchUrl: batchUrl,
    };
    window.ntInitStaticPage = initPage;
    initPage();
})();
