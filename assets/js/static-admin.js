(function () {
    'use strict';

    const PASSWORD_HASH = '240be518fabd2724ddb6f04eeb1da5967448d7e831c08c8fa822809f74c720a9';
    const SESSION_KEY = 'nt_static_admin_unlocked_v1';
    const GH_CFG_KEY = 'nt_static_admin_gh_v1';
    const RECENT_CACHE_KEY = 'nt_recent_batches_cache_v1';
    const DEFAULT_GH = { owner: 'araukumaf-maker', repo: 'Nt', branch: 'main', token: '' };
    const TAG_PALETTE = {
        trending: '#D9A520',
        'class 10th': '#D9A520',
        'class 9th': '#D9A520',
        'class 11th': '#0D9488',
        'class 12th': '#0D9488',
        new: '#0D9488',
    };
    const MAX_UPLOAD_BYTES = 20 * 1024 * 1024;

    const rootEl = document.getElementById('adminRoot');
    const topActionsEl = document.getElementById('adminTopActions');
    const busyBarEl = document.getElementById('adminBusyBar');

    let state = {
        unlocked: false,
        batches: [],
        batchesSha: null,
        flash: null,
        loginError: '',
        uploadedImageUrl: '',
        draftBatchLines: '',
        draftLiveLines: '',
        busy: false,
    };

    // Compact pure-JS SHA-256 (works on both HTTPS and local HTTP)
    function sha256Hex(str) {
        const bytes = new TextEncoder().encode(str);
        const K = [
            0x428a2f98, 0x71374491, 0xb5c0fbcf, 0xe9b5dba5, 0x3956c25b, 0x59f111f1, 0x923f82a4, 0xab1c5ed5,
            0xd807aa98, 0x12835b01, 0x243185be, 0x550c7dc3, 0x72be5d74, 0x80deb1fe, 0x9bdc06a7, 0xc19bf174,
            0xe49b69c1, 0xefbe4786, 0x0fc19dc6, 0x240ca1cc, 0x2de92c6f, 0x4a7484aa, 0x5cb0a9dc, 0x76f988da,
            0x983e5152, 0xa831c66d, 0xb00327c8, 0xbf597fc7, 0xc6e00bf3, 0xd5a79147, 0x06ca6351, 0x14292967,
            0x27b70a85, 0x2e1b2138, 0x4d2c6dfc, 0x53380d13, 0x650a7354, 0x766a0abb, 0x81c2c92e, 0x92722c85,
            0xa2bfe8a1, 0xa81a664b, 0xc24b8b70, 0xc76c51a3, 0xd192e819, 0xd6990624, 0xf40e3585, 0x106aa070,
            0x19a4c116, 0x1e376c08, 0x2748774c, 0x34b0bcb5, 0x391c0cb3, 0x4ed8aa4a, 0x5b9cca4f, 0x682e6ff3,
            0x748f82ee, 0x78a5636f, 0x84c87814, 0x8cc70208, 0x90befffa, 0xa4506ceb, 0xbef9a3f7, 0xc67178f2,
        ];
        const H = [0x6a09e667, 0xbb67ae85, 0x3c6ef372, 0xa54ff53a, 0x510e527f, 0x9b05688c, 0x1f83d9ab, 0x5be0cd19];
        const bitLen = bytes.length * 8;
        const padLen = ((bytes.length + 9 + 63) >> 6) << 6;
        const padded = new Uint8Array(padLen);
        padded.set(bytes);
        padded[bytes.length] = 0x80;
        const dv = new DataView(padded.buffer);
        dv.setUint32(padLen - 8, Math.floor(bitLen / 0x100000000), false);
        dv.setUint32(padLen - 4, bitLen >>> 0, false);

        const w = new Uint32Array(64);
        const rotr = function (v, n) { return (v >>> n) | (v << (32 - n)); };
        for (let off = 0; off < padLen; off += 64) {
            for (let i = 0; i < 16; i++) w[i] = dv.getUint32(off + i * 4, false);
            for (let i = 16; i < 64; i++) {
                const s0 = rotr(w[i - 15], 7) ^ rotr(w[i - 15], 18) ^ (w[i - 15] >>> 3);
                const s1 = rotr(w[i - 2], 17) ^ rotr(w[i - 2], 19) ^ (w[i - 2] >>> 10);
                w[i] = (w[i - 16] + s0 + w[i - 7] + s1) >>> 0;
            }
            let a = H[0], b = H[1], c = H[2], d = H[3], e = H[4], f = H[5], g = H[6], h = H[7];
            for (let i = 0; i < 64; i++) {
                const S1 = rotr(e, 6) ^ rotr(e, 11) ^ rotr(e, 25);
                const ch = (e & f) ^ ((~e) & g);
                const t1 = (h + S1 + ch + K[i] + w[i]) >>> 0;
                const S0 = rotr(a, 2) ^ rotr(a, 13) ^ rotr(a, 22);
                const maj = (a & b) ^ (a & c) ^ (b & c);
                const t2 = (S0 + maj) >>> 0;
                h = g; g = f; f = e; e = (d + t1) >>> 0; d = c; c = b; b = a; a = (t1 + t2) >>> 0;
            }
            H[0] = (H[0] + a) >>> 0; H[1] = (H[1] + b) >>> 0; H[2] = (H[2] + c) >>> 0; H[3] = (H[3] + d) >>> 0;
            H[4] = (H[4] + e) >>> 0; H[5] = (H[5] + f) >>> 0; H[6] = (H[6] + g) >>> 0; H[7] = (H[7] + h) >>> 0;
        }
        return H.map(function (v) { return v.toString(16).padStart(8, '0'); }).join('');
    }

    function readGhConfig() {
        try {
            const raw = localStorage.getItem(GH_CFG_KEY);
            if (!raw) return Object.assign({}, DEFAULT_GH);
            const parsed = JSON.parse(raw);
            return {
                owner: (parsed.owner || DEFAULT_GH.owner).trim(),
                repo: (parsed.repo || DEFAULT_GH.repo).trim(),
                branch: (parsed.branch || DEFAULT_GH.branch).trim(),
                token: (parsed.token || '').trim(),
            };
        } catch (_) {
            return Object.assign({}, DEFAULT_GH);
        }
    }

    function saveGhConfig(cfg) {
        try {
            localStorage.setItem(GH_CFG_KEY, JSON.stringify({
                owner: (cfg.owner || DEFAULT_GH.owner).trim(),
                repo: (cfg.repo || DEFAULT_GH.repo).trim(),
                branch: (cfg.branch || DEFAULT_GH.branch).trim(),
                token: (cfg.token || '').trim(),
            }));
        } catch (_) {}
    }

    function utf8ToBase64(text) {
        const bytes = new TextEncoder().encode(text);
        return bytesToBase64(bytes);
    }

    function bytesToBase64(bytes) {
        let bin = '';
        const chunk = 0x8000;
        for (let i = 0; i < bytes.length; i += chunk) {
            bin += String.fromCharCode.apply(null, bytes.subarray(i, i + chunk));
        }
        return btoa(bin);
    }

    function base64ToUtf8(b64) {
        const clean = String(b64 || '').replace(/\s+/g, '');
        const bin = atob(clean);
        const bytes = new Uint8Array(bin.length);
        for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
        return new TextDecoder().decode(bytes);
    }

    function setBusy(on, label) {
        state.busy = Boolean(on);
        if (busyBarEl) {
            busyBarEl.textContent = label || 'Saving to GitHub...';
            busyBarEl.hidden = !state.busy;
        }
    }

    function setFlash(type, message) {
        state.flash = { type: type, message: message };
        try {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } catch (_) {}
    }

    function validateTokenFormat(tok) {
        const clean = String(tok || '').trim();
        if (!clean) return { ok: true, token: '' };
        if (/^[a-z](github_pat_|ghp_|gho_)/i.test(clean)) {
            return { ok: false, error: 'Your GitHub token has an extra letter before "github_pat_". Remove the extra character at the start and try again.' };
        }
        if (!/^(github_pat_|ghp_|gho_)/i.test(clean)) {
            return { ok: false, error: 'Invalid GitHub token format. A fine-grained token must start with "github_pat_" (or classic "ghp_").' };
        }
        return { ok: true, token: clean };
    }

    function writeRecentBatchesCache(batches) {
        try {
            localStorage.setItem(RECENT_CACHE_KEY, JSON.stringify({
                savedAt: Date.now(),
                batches: batches,
            }));
        } catch (_) {}
    }

    function genId() {
        const arr = new Uint8Array(8);
        if (window.crypto && window.crypto.getRandomValues) {
            window.crypto.getRandomValues(arr);
        } else {
            for (let i = 0; i < arr.length; i++) arr[i] = Math.floor(Math.random() * 256);
        }
        return Array.from(arr, function (b) { return b.toString(16).padStart(2, '0'); }).join('');
    }

    function tagColor(tag) {
        return TAG_PALETTE[String(tag || '').trim().toLowerCase()] || '#D9A520';
    }

    function displayUrl(url) {
        const u = String(url || '').trim();
        if (!u) return '';
        if (u.startsWith('/') && !u.startsWith('//')) return '.' + u;
        return u;
    }

    function validateUrl(url) {
        const u = String(url || '').trim();
        if (!u) return null;
        if (u.startsWith('/') && !u.startsWith('//')) {
            return /^\/[^\s<>"']+$/.test(u) ? u : null;
        }
        if (/^https?:\/\//i.test(u)) {
            try {
                new URL(u);
                return u;
            } catch (_) {
                return null;
            }
        }
        return null;
    }

    function isLectureFolder(title) {
        return /lecture/i.test(String(title || ''));
    }

    function syncItemCounts(container) {
        const items = Array.isArray(container.items) ? container.items : [];
        [['pdf', 'pdfs'], ['video', 'videos'], ['test', 'tests']].forEach(function (pair) {
            const matched = items.filter(function (r) { return r && r.type === pair[0]; }).length;
            if (matched > (parseInt(container[pair[1]], 10) || 0)) {
                container[pair[1]] = matched;
            }
        });
    }

    function findById(list, id) {
        if (!Array.isArray(list) || !id) return -1;
        for (let i = 0; i < list.length; i++) {
            if (list[i] && list[i].id === id) return i;
        }
        return -1;
    }

    function parseFolderPath(raw) {
        return String(raw || '').split(',').map(function (s) { return s.trim(); }).filter(Boolean);
    }

    function resolveFolderTrail(folders, pathIds) {
        const trail = [];
        let pool = Array.isArray(folders) ? folders : [];
        let current = null;
        for (let i = 0; i < pathIds.length; i++) {
            const idx = findById(pool, pathIds[i]);
            if (idx === -1) return { ok: false, trail: [], current: null };
            current = pool[idx];
            trail.push(current);
            pool = Array.isArray(current.folders) ? current.folders : [];
        }
        return { ok: true, trail: trail, current: current };
    }

    function mutateFolderAtPath(folders, pathIds, mutator) {
        if (!Array.isArray(folders) || pathIds.length === 0) return false;
        const idx = findById(folders, pathIds[0]);
        if (idx === -1) return false;
        if (pathIds.length === 1) {
            mutator(folders[idx]);
            return true;
        }
        if (!Array.isArray(folders[idx].folders)) folders[idx].folders = [];
        return mutateFolderAtPath(folders[idx].folders, pathIds.slice(1), mutator);
    }

    function normalizeBatch(item) {
        return {
            id: item.id || genId(),
            title: String(item.title || ''),
            tag: String(item.tag || 'Trending'),
            image: String(item.image || ''),
            created_at: item.created_at || Math.floor(Date.now() / 1000),
            detail_title: item.detail_title || String(item.title || ''),
            enrolled_label: item.enrolled_label || 'Enrolled',
            overview: item.overview || {
                notice: '',
                points: [],
                footer_brand: 'Next Toppers',
                footer_copyright: 'Next Toppers All Rights Reserved, 2026',
            },
            timetable: Array.isArray(item.timetable) ? item.timetable : [],
            subjects: Array.isArray(item.subjects) ? item.subjects : [],
            live: Array.isArray(item.live) ? item.live : [],
        };
    }

    function parseBatchLine(line) {
        const parts = line.split('|').map(function (s) { return s.trim(); });
        if (parts.length !== 3) return { ok: false, error: 'Expected 3 parts: Title | Tag | Image URL' };
        const title = parts[0], tag = parts[1], rawImg = parts[2];
        if (!title) return { ok: false, error: 'Batch title cannot be empty' };
        if (!tag) return { ok: false, error: 'Batch tag cannot be empty' };
        const img = validateUrl(rawImg);
        if (!img) return { ok: false, error: 'Invalid image URL (must start with https://, http://, or /)' };
        return { ok: true, batch: normalizeBatch({ id: genId(), title: title, tag: tag, image: img }) };
    }

    function parseLiveLine(line) {
        const parts = line.split('|').map(function (s) { return s.trim(); });
        if (parts.length < 4 || parts.length > 5) return { ok: false, error: 'Expected 4 parts: Title | Date Info | Time | Thumbnail URL' };
        const title = parts[0], dateLabel = parts[1], timeLabel = parts[2], rawImg = parts[3], rawUrl = parts[4] || '';
        if (!title) return { ok: false, error: 'Live session title cannot be empty' };
        if (!dateLabel) return { ok: false, error: 'Date info cannot be empty' };
        if (!timeLabel) return { ok: false, error: 'Time cannot be empty' };
        const img = validateUrl(rawImg);
        if (!img) return { ok: false, error: 'Invalid thumbnail URL' };
        let streamUrl = '';
        if (rawUrl) {
            const valid = validateUrl(rawUrl);
            if (!valid) return { ok: false, error: 'Invalid optional stream URL' };
            streamUrl = valid;
        }
        return {
            ok: true,
            live: {
                id: genId(),
                title: title,
                date_label: dateLabel,
                time_label: timeLabel,
                image: img,
                subject: '',
                schedule: dateLabel + ' · ' + timeLabel,
                status: /started/i.test(dateLabel) ? 'live' : 'upcoming',
                url: streamUrl,
            },
        };
    }

    function parseContentItemLine(line, defaultType) {
        const parts = line.split('|').map(function (s) { return s.trim(); });
        if (parts.length < 3) return { ok: false, error: 'Expected at least 3 parts: Title | Video or Duration | Thumbnail URL' };
        const hasExtraLink = parts.length >= 4 && validateUrl(parts[parts.length - 1]) && validateUrl(parts[parts.length - 2]);
        const url = hasExtraLink ? validateUrl(parts.pop()) : '';
        const image = validateUrl(parts.pop());
        if (!image) return { ok: false, error: 'Invalid thumbnail URL' };
        const badge = parts.pop();
        const title = parts.join(' | ').trim();
        if (!title) return { ok: false, error: 'Lecture/item title cannot be empty' };
        if (!badge) return { ok: false, error: 'Duration/badge cannot be empty' };

        let type = defaultType || 'video';
        if (/pdf/i.test(badge)) type = 'pdf';
        else if (/test/i.test(badge)) type = 'test';
        else if (/video/i.test(badge) || /^\d{1,2}:\d{2}(:\d{2})?$/.test(badge)) type = 'video';

        return {
            ok: true,
            item: { id: genId(), type: type, title: title, badge: badge, image: image, url: url || '' },
        };
    }

    function adminUrl(paramsObj, hash) {
        const p = new URLSearchParams();
        Object.keys(paramsObj || {}).forEach(function (k) {
            if (paramsObj[k]) p.set(k, paramsObj[k]);
        });
        const qs = p.toString();
        return './admin.html' + (qs ? '?' + qs : '') + (hash ? '#' + hash : '');
    }

    function navigateAdmin(paramsObj, hash) {
        const url = adminUrl(paramsObj, hash);
        history.pushState(null, '', url);
        render();
        window.scrollTo({ top: 0, behavior: 'instant' });
    }

    async function fetchBatchesFromGitHub() {
        const cfg = readGhConfig();
        const headers = { Accept: 'application/vnd.github+json' };
        if (cfg.token) headers.Authorization = 'Bearer ' + cfg.token;

        try {
            const apiUrl = 'https://api.github.com/repos/' + encodeURIComponent(cfg.owner) + '/' + encodeURIComponent(cfg.repo) + '/contents/data/batches.json?ref=' + encodeURIComponent(cfg.branch) + '&_ts=' + Date.now();
            const res = await fetch(apiUrl, { headers: headers });
            if (res.ok) {
                const payload = await res.json();
                state.batchesSha = payload.sha || null;
                const decoded = base64ToUtf8(payload.content || '');
                const parsed = JSON.parse(decoded);
                state.batches = Array.isArray(parsed) ? parsed : [];
                return true;
            }
            if (cfg.token) {
                let errMsg = 'GitHub API error (' + res.status + ')';
                try {
                    const errJson = await res.json();
                    if (errJson && errJson.message) errMsg = errJson.message;
                } catch (_) {}
                if (res.status === 401) {
                    errMsg = 'Bad GitHub Token (401): check that your token starts with github_pat_ (no typos) and has not been revoked.';
                } else if (res.status === 403) {
                    errMsg = 'Token Permission Denied (403): enable "Contents: Read and write" on repository ' + cfg.owner + '/' + cfg.repo + '.';
                }
                setFlash('error', errMsg);
            }
        } catch (_) {}

        try {
            const fallback = await fetch('./data/batches.json?t=' + Date.now(), { cache: 'no-store' });
            if (fallback.ok) {
                const data = await fallback.json();
                state.batches = Array.isArray(data) ? data : [];
            }
        } catch (_) {}
        return false;
    }

    async function commitBatches(newBatches, message) {
        const cfg = readGhConfig();
        const tokCheck = validateTokenFormat(cfg.token);
        if (!cfg.token) {
            setFlash('error', 'GitHub Token is required to save changes directly to ' + cfg.owner + '/' + cfg.repo + '. Add it in GitHub Direct Sync above.');
            render();
            return false;
        }
        if (!tokCheck.ok) {
            setFlash('error', tokCheck.error);
            render();
            return false;
        }

        setBusy(true, 'Saving changes to GitHub...');
        renderTopActions();

        const apiUrl = 'https://api.github.com/repos/' + encodeURIComponent(cfg.owner) + '/' + encodeURIComponent(cfg.repo) + '/contents/data/batches.json';
        const headers = {
            Accept: 'application/vnd.github+json',
            Authorization: 'Bearer ' + cfg.token,
            'Content-Type': 'application/json',
        };

        try {
            if (!state.batchesSha) {
                const curRes = await fetch(apiUrl + '?ref=' + encodeURIComponent(cfg.branch) + '&_ts=' + Date.now(), { headers: headers });
                const curJson = await curRes.json().catch(function () { return {}; });
                if (!curRes.ok) {
                    if (curRes.status === 401) throw new Error('Bad GitHub Token (401): check for typos (e.g. extra letters before github_pat_) or regenerate your token.');
                    if (curRes.status === 403) throw new Error('Token Permission Denied (403): ensure "Contents: Read and write" is enabled for ' + cfg.owner + '/' + cfg.repo + '.');
                    throw new Error(curJson.message || 'GitHub read error (' + curRes.status + ')');
                }
                state.batchesSha = curJson.sha || null;
            }

            const contentB64 = utf8ToBase64(JSON.stringify(newBatches, null, 4) + '\n');
            let putRes = await fetch(apiUrl, {
                method: 'PUT',
                headers: headers,
                body: JSON.stringify({
                    message: message || 'Update batches.json via web admin',
                    content: contentB64,
                    sha: state.batchesSha || undefined,
                    branch: cfg.branch,
                }),
            });

            if (putRes.status === 409) {
                const refreshRes = await fetch(apiUrl + '?ref=' + encodeURIComponent(cfg.branch) + '&_ts=' + Date.now(), { headers: headers });
                if (refreshRes.ok) {
                    const refreshJson = await refreshRes.json();
                    state.batchesSha = refreshJson.sha;
                    putRes = await fetch(apiUrl, {
                        method: 'PUT',
                        headers: headers,
                        body: JSON.stringify({
                            message: message || 'Update batches.json via web admin',
                            content: contentB64,
                            sha: state.batchesSha,
                            branch: cfg.branch,
                        }),
                    });
                }
            }

            const result = await putRes.json();
            if (!putRes.ok) {
                if (putRes.status === 401) throw new Error('Bad GitHub Token (401): invalid or revoked token.');
                if (putRes.status === 403 || putRes.status === 404) {
                    throw new Error(
                        'GitHub Permission Error (' + putRes.status + ': ' + (result.message || 'Forbidden') + '). ' +
                        'Your token lacks write access to ' + cfg.owner + '/' + cfg.repo + '. ' +
                        'Either create a Classic token with "public_repo" / "repo" checked, OR in your Fine-grained token set Repository access = "Only select repositories -> ' + cfg.repo + '" AND Repository permissions -> Contents = "Read and write".'
                    );
                }
                throw new Error(result.message || 'GitHub API error (' + putRes.status + ')');
            }

            state.batches = newBatches;
            state.batchesSha = (result.content && result.content.sha) ? result.content.sha : state.batchesSha;
            writeRecentBatchesCache(newBatches);
            setBusy(false);
            return true;
        } catch (err) {
            setBusy(false);
            setFlash('error', 'GitHub Save Failed: ' + (err && err.message ? err.message : 'Network error'));
            render();
            return false;
        }
    }

    async function uploadFileToGitHub(file, prefix, kind) {
        const cfg = readGhConfig();
        if (!cfg.token) {
            return { ok: false, error: 'Set your GitHub Token first before uploading files to GitHub.' };
        }
        if (!file || file.size <= 0) return { ok: false, error: 'Please select a valid file.' };
        if (file.size > MAX_UPLOAD_BYTES) return { ok: false, error: 'File must be under 20 MB for GitHub upload.' };

        let ext = '';
        const nameLower = String(file.name || '').toLowerCase();
        if (kind === 'pdf') {
            if (file.type !== 'application/pdf' && !nameLower.endsWith('.pdf')) {
                return { ok: false, error: 'Only PDF files are allowed.' };
            }
            ext = 'pdf';
        } else {
            const mimeMap = { 'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp', 'image/gif': 'gif' };
            ext = mimeMap[file.type] || (nameLower.match(/\.(jpg|jpeg|png|webp|gif)$/) ? nameLower.split('.').pop().replace('jpeg', 'jpg') : '');
            if (!ext) return { ok: false, error: 'Invalid image type (use JPG, PNG, WebP, or GIF).' };
        }

        const safePrefix = String(prefix || 'file').replace(/[^a-z0-9_-]/gi, '') || 'file';
        const stamp = new Date().toISOString().replace(/[-:TZ.]/g, '').slice(0, 14);
        const filename = safePrefix + '-' + stamp + '-' + genId().slice(0, 8) + '.' + ext;
        const repoPath = 'assets/uploads/' + filename;

        setBusy(true, 'Uploading ' + file.name + ' to GitHub...');
        try {
            const buf = await file.arrayBuffer();
            const b64 = bytesToBase64(new Uint8Array(buf));
            const apiUrl = 'https://api.github.com/repos/' + encodeURIComponent(cfg.owner) + '/' + encodeURIComponent(cfg.repo) + '/contents/' + repoPath;
            const res = await fetch(apiUrl, {
                method: 'PUT',
                headers: {
                    Accept: 'application/vnd.github+json',
                    Authorization: 'Bearer ' + cfg.token,
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    message: 'Upload ' + filename + ' via web admin',
                    content: b64,
                    branch: cfg.branch,
                }),
            });
            const data = await res.json();
            setBusy(false);
            if (!res.ok) return { ok: false, error: data.message || 'Upload failed (' + res.status + ')' };
            return { ok: true, url: '/assets/uploads/' + filename };
        } catch (err) {
            setBusy(false);
            return { ok: false, error: err && err.message ? err.message : 'Upload failed' };
        }
    }

    function downloadBatchesBackup() {
        const blob = new Blob([JSON.stringify(state.batches, null, 4) + '\n'], { type: 'application/json' });
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = 'batches.json';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
    }

    function esc(v) {
        return String(v === undefined || v === null ? '' : v)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function cloneBatches() {
        return JSON.parse(JSON.stringify(state.batches));
    }

    function renderTopActions(managedBatch) {
        if (!topActionsEl) return;
        if (!state.unlocked) {
            topActionsEl.innerHTML = '<a href="./" class="nav-pill">View Site</a>';
            return;
        }
        const viewHref = managedBatch ? './batch.html?id=' + encodeURIComponent(managedBatch.id) : './';
        const viewLabel = managedBatch ? 'Preview Batch' : 'View Site';
        topActionsEl.innerHTML =
            '<a href="' + esc(viewHref) + '" class="nav-pill">' + esc(viewLabel) + '</a>' +
            '<button type="button" id="adminLogoutBtn" class="nav-pill nav-pill-danger">Logout</button>';
        const logoutBtn = document.getElementById('adminLogoutBtn');
        if (logoutBtn) {
            logoutBtn.addEventListener('click', function () {
                sessionStorage.removeItem(SESSION_KEY);
                state.unlocked = false;
                state.flash = null;
                state.loginError = '';
                render();
            });
        }
    }

    function renderLoginView() {
        renderTopActions(null);
        const cfg = readGhConfig();
        rootEl.innerHTML =
            '<div class="admin-login-wrap">' +
            '  <section class="panel-card">' +
            '    <h1 class="panel-title">Admin Login</h1>' +
            '    <p class="panel-subtitle">Hidden admin for NTabhay.cc on GitHub Pages. Changes commit straight to <strong>' + esc(cfg.owner + '/' + cfg.repo) + '</strong>.</p>' +
            (state.loginError ? '<div class="alert alert-error" role="alert">' + esc(state.loginError) + '</div>' : '') +
            '    <form id="staticLoginForm">' +
            '      <div class="form-group">' +
            '        <label class="form-label" for="adminPassword">Admin Password</label>' +
            '        <input type="password" id="adminPassword" class="form-control" autocomplete="current-password" required autofocus>' +
            '      </div>' +
            '      <div class="form-group">' +
            '        <label class="form-label" for="loginGhToken">GitHub Token (PAT) ' + (cfg.token ? '<span style="color:var(--green);">(Saved in browser — leave blank to keep)</span>' : '(Required to save changes live)') + '</label>' +
            '        <input type="password" id="loginGhToken" class="form-control" placeholder="github_pat_... or ghp_..." autocomplete="off">' +
            '        <p class="panel-subtitle" style="margin:6px 0 0; font-size:12px;">Create a fine-grained token at <a href="https://github.com/settings/personal-access-tokens/new" target="_blank" rel="noopener noreferrer" style="color:var(--green); font-weight:600;">GitHub Tokens &nearr;</a> with <strong>Repository access: Nt</strong> &rarr; <strong>Contents: Read and write</strong>.</p>' +
            '      </div>' +
            '      <button type="submit" class="btn btn-primary btn-block">Login to Admin</button>' +
            '    </form>' +
            '  </section>' +
            '</div>';

        document.getElementById('staticLoginForm').addEventListener('submit', async function (e) {
            e.preventDefault();
            const pw = document.getElementById('adminPassword').value || '';
            const tokenInput = (document.getElementById('loginGhToken').value || '').trim();
            if (sha256Hex(pw) !== PASSWORD_HASH) {
                state.loginError = 'Incorrect password.';
                renderLoginView();
                return;
            }
            if (tokenInput) {
                const check = validateTokenFormat(tokenInput);
                if (!check.ok) {
                    state.loginError = check.error;
                    renderLoginView();
                    return;
                }
                cfg.token = check.token;
                saveGhConfig(cfg);
            }
            sessionStorage.setItem(SESSION_KEY, '1');
            state.unlocked = true;
            state.loginError = '';
            setBusy(true, 'Loading batches from GitHub...');
            const ok = await fetchBatchesFromGitHub();
            setBusy(false);
            if (!state.flash) {
                setFlash('success', (cfg.token && ok) ? 'Logged in and connected to GitHub.' : 'Logged in (read-only until valid GitHub Token is set).');
            }
            render();
        });
    }

    function renderFlashHtml() {
        if (!state.flash || !state.flash.message) return '';
        const cls = state.flash.type === 'success' ? 'alert-success' : 'alert-error';
        const html = '<div class="alert ' + cls + '" role="status">' + esc(state.flash.message) + '</div>';
        state.flash = null;
        return html;
    }

    function renderFolderManager(batch, subject, pathIds, trail, activeFolder) {
        const mId = batch.id;
        const sId = subject.id;
        const curPathStr = pathIds.join(',');
        const parentPath = pathIds.length > 0 ? pathIds.slice(0, -1) : [];
        const backHref = activeFolder
            ? adminUrl({ manage: mId, subject: sId, path: parentPath.join(',') })
            : adminUrl({ manage: mId }, 'sec-content');
        const previewParams = new URLSearchParams({ id: mId, tab: 'content', subject: sId });
        if (curPathStr) previewParams.set('path', curPathStr);
        const previewUrl = './batch.html?' + previewParams.toString();
        const childFolders = activeFolder ? (activeFolder.folders || []) : (subject.folders || []);
        const isLecture = activeFolder ? isLectureFolder(activeFolder.title) : false;

        let crumbHtml = '<a href="' + esc(adminUrl({ manage: mId }, 'sec-content')) + '" class="content-crumb-link js-nav" data-manage="' + esc(mId) + '" data-hash="sec-content">' + esc(batch.title) + '</a><span class="content-crumb-sep">&rsaquo;</span>';
        if (trail.length === 0) {
            crumbHtml += '<span class="content-crumb-label">' + esc(subject.title) + ' (Folders)</span>';
        } else {
            crumbHtml += '<a href="' + esc(adminUrl({ manage: mId, subject: sId })) + '" class="content-crumb-link js-nav" data-manage="' + esc(mId) + '" data-subject="' + esc(sId) + '">' + esc(subject.title) + '</a>';
            const run = [];
            trail.forEach(function (fld, i) {
                run.push(fld.id);
                crumbHtml += '<span class="content-crumb-sep">&rsaquo;</span>';
                if (i === trail.length - 1) {
                    crumbHtml += '<span class="content-crumb-label">' + esc(fld.title) + '</span>';
                } else {
                    crumbHtml += '<a href="' + esc(adminUrl({ manage: mId, subject: sId, path: run.join(',') })) + '" class="content-crumb-link js-nav" data-manage="' + esc(mId) + '" data-subject="' + esc(sId) + '" data-path="' + esc(run.join(',')) + '">' + esc(fld.title) + '</a>';
                }
            });
        }

        let foldersHtml = childFolders.map(function (fld) {
            const cPath = pathIds.concat([fld.id]).join(',');
            const subCount = Array.isArray(fld.folders) ? fld.folders.length : 0;
            return (
                '<div class="admin-item">' +
                '  <div class="admin-item-row">' +
                '    <div class="admin-item-meta">' +
                '      <div class="admin-item-title" style="margin-top:0;">' + esc(fld.title) + '</div>' +
                '      <div class="subject-counts">PDFs: ' + (fld.pdfs || 0) + ', Videos: ' + (fld.videos || 0) + ', Tests: ' + (fld.tests || 0) + (subCount ? ' &middot; ' + subCount + ' subfolder(s)' : '') + '</div>' +
                '    </div>' +
                '    <div class="admin-item-actions">' +
                '      <a href="' + esc(adminUrl({ manage: mId, subject: sId, path: cPath })) + '" class="btn btn-primary btn-sm js-nav" data-manage="' + esc(mId) + '" data-subject="' + esc(sId) + '" data-path="' + esc(cPath) + '">Open Folder</a>' +
                '      <button type="button" class="btn btn-danger btn-sm js-del-folder" data-path="' + esc(cPath) + '">Delete</button>' +
                '    </div>' +
                '  </div>' +
                '</div>'
            );
        }).join('');

        let itemsSectionHtml = '';
        if (activeFolder) {
            const folderItems = Array.isArray(activeFolder.items) ? activeFolder.items : [];
            const formHtml = isLecture
                ? '<h2 class="panel-title">Lectures &amp; .m3u8 Video Links (' + folderItems.length + ')</h2>' +
                  '<p class="panel-subtitle">Add lectures with thumbnail and <strong>.m3u8</strong> (or YouTube) link, or edit existing items.</p>' +
                  '<form id="addFolderItemForm" class="admin-item" style="margin-bottom:14px;">' +
                  '  <div class="admin-edit-grid">' +
                  '    <div class="form-group"><label class="form-label">Lecture Title</label><input type="text" name="item_title" class="form-control" placeholder="e.g. Chemical Reaction L4" required></div>' +
                  '    <div class="form-group"><label class="form-label">Duration / Badge</label><input type="text" name="item_badge" class="form-control" placeholder="Video or 1:30:00"></div>' +
                  '  </div>' +
                  '  <div class="admin-edit-grid">' +
                  '    <div class="form-group"><label class="form-label">Thumbnail URL (optional)</label><input type="text" name="item_image" class="form-control" placeholder="https://..."></div>' +
                  '    <div class="form-group"><label class="form-label">Or Upload Thumbnail</label><input type="file" name="item_thumb_file" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif"></div>' +
                  '  </div>' +
                  '  <div class="form-group"><label class="form-label">M3U8 Stream Link (.m3u8) or YouTube Link</label><input type="text" name="item_url" class="form-control" placeholder="https://.../playlist.m3u8"></div>' +
                  '  <button type="submit" class="btn btn-primary btn-sm">Add Lecture</button>' +
                  '</form>' +
                  '<details style="margin-bottom:16px;">' +
                  '  <summary style="cursor:pointer; font-size:13px; font-weight:600; color:var(--green);">Or bulk paste lines (Title | Video or Duration | Thumbnail URL | Optional .m3u8/YT URL)</summary>' +
                  '  <form id="bulkFolderItemsForm" style="margin-top:10px;">' +
                  '    <textarea name="item_lines" class="form-control form-textarea" placeholder="Title | Video | https://thumb.png | https://stream.m3u8" required></textarea>' +
                  '    <div class="admin-toolbar" style="margin-top:8px;">' +
                  '      <select name="position" class="form-control" style="max-width:170px;"><option value="top" selected>Add to top</option><option value="bottom">Add to bottom</option></select>' +
                  '      <button type="submit" class="btn btn-primary btn-sm">Add Lecture Line(s)</button>' +
                  '    </div>' +
                  '  </form>' +
                  '</details>'
                : '<h2 class="panel-title">PDF Upload &amp; Resource Links (' + folderItems.length + ')</h2>' +
                  '<p class="panel-subtitle">Upload a PDF from your device or paste a PDF / Test URL for <strong>' + esc(activeFolder.title) + '</strong>.</p>' +
                  '<form id="addFolderItemForm" class="admin-item" style="margin-bottom:16px;">' +
                  '  <div class="admin-edit-grid">' +
                  '    <div class="form-group"><label class="form-label">Title</label><input type="text" name="item_title" class="form-control" placeholder="e.g. Chapter 1 Notes" required></div>' +
                  '    <div class="form-group"><label class="form-label">Type</label><select name="item_type" class="form-control"><option value="pdf"' + (/test/i.test(activeFolder.title) ? '' : ' selected') + '>PDF</option><option value="test"' + (/test/i.test(activeFolder.title) ? ' selected' : '') + '>Test</option></select></div>' +
                  '  </div>' +
                  '  <div class="admin-edit-grid">' +
                  '    <div class="form-group"><label class="form-label">Upload PDF File</label><input type="file" name="item_pdf_file" class="form-control" accept="application/pdf,.pdf"></div>' +
                  '    <div class="form-group"><label class="form-label">Or PDF / Resource URL</label><input type="url" name="item_url" class="form-control" placeholder="https://.../notes.pdf"></div>' +
                  '  </div>' +
                  '  <button type="submit" class="btn btn-primary btn-sm">Add PDF / Resource</button>' +
                  '</form>';

            const itemsListHtml = folderItems.length === 0
                ? '<p style="margin:0; color:var(--text-muted); font-size:14px;">No items in this folder yet.</p>'
                : '<div class="admin-list">' + folderItems.map(function (fi) {
                    return (
                        '<div class="admin-item">' +
                        '  <div class="admin-item-row">' +
                        (fi.image ? '<img src="' + esc(displayUrl(fi.image)) + '" alt="" class="admin-item-thumb" style="width:92px;">' : '') +
                        '    <div class="admin-item-meta">' +
                        '      <span class="resource-badge resource-badge-' + esc(fi.type) + '">' + esc(fi.badge || fi.type) + '</span>' +
                        '      <div class="admin-item-title">' + esc(fi.title) + '</div>' +
                        '      <div class="admin-item-url">' + esc(fi.url || (isLecture ? 'No .m3u8 link yet' : 'No PDF link/file yet')) + '</div>' +
                        '    </div>' +
                        '    <div class="admin-item-actions">' +
                        '      <button type="button" class="btn btn-secondary btn-sm js-edit-toggle" data-target="item-edit-' + esc(fi.id) + '">' + (isLecture ? 'Set / Edit M3U8' : 'Edit / Upload PDF') + '</button>' +
                        '      <button type="button" class="btn btn-danger btn-sm js-del-folder-item" data-item-id="' + esc(fi.id) + '">Remove</button>' +
                        '    </div>' +
                        '  </div>' +
                        '  <form class="admin-edit-form js-upd-folder-item" data-item-id="' + esc(fi.id) + '" id="item-edit-' + esc(fi.id) + '">' +
                        '    <div class="admin-edit-grid">' +
                        '      <div class="form-group"><label class="form-label">Title</label><input type="text" name="item_title" class="form-control" value="' + esc(fi.title) + '" required></div>' +
                        '      <div class="form-group"><label class="form-label">Badge / Label</label><input type="text" name="item_badge" class="form-control" value="' + esc(fi.badge) + '"></div>' +
                        '    </div>' +
                        (isLecture
                            ? '<div class="admin-edit-grid">' +
                              '  <div class="form-group"><label class="form-label">M3U8 / YouTube URL</label><input type="text" name="item_url" class="form-control" value="' + esc(fi.url) + '" placeholder="https://.../playlist.m3u8"></div>' +
                              '  <div class="form-group"><label class="form-label">Thumbnail URL</label><input type="text" name="item_image" class="form-control" value="' + esc(fi.image) + '" placeholder="https://..."></div>' +
                              '</div>'
                            : '<div class="admin-edit-grid">' +
                              '  <div class="form-group"><label class="form-label">PDF / Resource URL</label><input type="text" name="item_url" class="form-control" value="' + esc(fi.url) + '" placeholder="https://.../notes.pdf"></div>' +
                              '  <div class="form-group"><label class="form-label">Or Upload New PDF File</label><input type="file" name="item_pdf_file" class="form-control" accept="application/pdf,.pdf"></div>' +
                              '</div>') +
                        '    <div style="display:flex; gap:8px;">' +
                        '      <button type="submit" class="btn btn-primary btn-sm">Save</button>' +
                        '      <button type="button" class="btn btn-secondary btn-sm js-edit-cancel">Cancel</button>' +
                        '    </div>' +
                        '  </form>' +
                        '</div>'
                    );
                }).join('') + '</div>';

            itemsSectionHtml = '<section class="panel-card">' + formHtml + itemsListHtml + '</section>';
        }

        rootEl.innerHTML =
            renderFlashHtml() +
            '<div class="admin-toolbar" style="margin-bottom:14px;">' +
            '  <a href="' + esc(backHref) + '" class="btn btn-secondary btn-sm js-nav" data-manage="' + esc(mId) + '" data-subject="' + esc(activeFolder ? sId : '') + '" data-path="' + esc(parentPath.join(',')) + '" data-hash="' + (activeFolder ? '' : 'sec-content') + '">&larr; Back</a>' +
            '  <a href="' + esc(previewUrl) + '" class="btn btn-secondary btn-sm" target="_blank" rel="noopener noreferrer">Preview Screen &nearr;</a>' +
            '</div>' +
            '<div class="panel-card" style="padding:14px 18px; margin-bottom:16px;"><div class="content-crumb-bar" style="margin-bottom:0;">' + crumbHtml + '</div></div>' +
            '<section class="panel-card">' +
            '  <h2 class="panel-title">' + (activeFolder ? 'Subfolders inside ' + esc(activeFolder.title) : 'Folders inside ' + esc(subject.title)) + ' (' + childFolders.length + ')</h2>' +
            '  <p class="panel-subtitle">Open any folder to manage subfolders, PDFs, or lecture .m3u8 links.</p>' +
            '  <form id="addFolderForm" class="admin-item" style="margin-bottom:14px;">' +
            '    <div class="admin-edit-grid" style="grid-template-columns:2fr 70px 70px 70px auto;">' +
            '      <input type="text" name="folder_title" class="form-control" placeholder="New folder name" required>' +
            '      <input type="number" name="pdfs" class="form-control" value="0" min="0" title="PDFs">' +
            '      <input type="number" name="videos" class="form-control" value="0" min="0" title="Videos">' +
            '      <input type="number" name="tests" class="form-control" value="0" min="0" title="Tests">' +
            '      <button type="submit" class="btn btn-primary btn-sm">Add Folder</button>' +
            '    </div>' +
            '  </form>' +
            (childFolders.length ? '<div class="admin-list">' + foldersHtml + '</div>' : '') +
            '</section>' +
            itemsSectionHtml;

        bindNavLinks();
        bindInlineToggles();

        document.getElementById('addFolderForm').addEventListener('submit', async function (e) {
            e.preventDefault();
            const fd = new FormData(e.target);
            const title = String(fd.get('folder_title') || '').trim();
            if (!title) return;
            const newFld = {
                id: 'fld_' + genId(),
                title: title,
                pdfs: Math.max(0, parseInt(fd.get('pdfs'), 10) || 0),
                videos: Math.max(0, parseInt(fd.get('videos'), 10) || 0),
                tests: Math.max(0, parseInt(fd.get('tests'), 10) || 0),
                items: [],
                folders: [],
            };
            const next = cloneBatches();
            const bIdx = findById(next, mId);
            const subIdx = findById(next[bIdx].subjects, sId);
            if (pathIds.length === 0) {
                if (!Array.isArray(next[bIdx].subjects[subIdx].folders)) next[bIdx].subjects[subIdx].folders = [];
                next[bIdx].subjects[subIdx].folders.push(newFld);
            } else {
                mutateFolderAtPath(next[bIdx].subjects[subIdx].folders, pathIds, function (f) {
                    if (!Array.isArray(f.folders)) f.folders = [];
                    f.folders.push(newFld);
                });
            }
            if (await commitBatches(next, 'Add folder ' + title)) {
                setFlash('success', 'Folder "' + title + '" added and saved to GitHub.');
                render();
            }
        });

        rootEl.querySelectorAll('.js-del-folder').forEach(function (btn) {
            btn.addEventListener('click', async function () {
                const delPath = parseFolderPath(btn.getAttribute('data-path'));
                const next = cloneBatches();
                const bIdx = findById(next, mId);
                const subIdx = findById(next[bIdx].subjects, sId);
                const targetId = delPath[delPath.length - 1];
                if (delPath.length === 1) {
                    next[bIdx].subjects[subIdx].folders = (next[bIdx].subjects[subIdx].folders || []).filter(function (f) { return f.id !== targetId; });
                } else {
                    mutateFolderAtPath(next[bIdx].subjects[subIdx].folders, delPath.slice(0, -1), function (parent) {
                        parent.folders = (parent.folders || []).filter(function (f) { return f.id !== targetId; });
                    });
                }
                if (await commitBatches(next, 'Delete folder')) {
                    setFlash('success', 'Folder deleted and saved to GitHub.');
                    render();
                }
            });
        });

        const addItemForm = document.getElementById('addFolderItemForm');
        if (addItemForm) {
            addItemForm.addEventListener('submit', async function (e) {
                e.preventDefault();
                const fd = new FormData(e.target);
                const title = String(fd.get('item_title') || '').trim();
                let url = String(fd.get('item_url') || '').trim();
                if (!title) return;

                if (isLecture) {
                    const badge = String(fd.get('item_badge') || '').trim() || 'Video';
                    let image = String(fd.get('item_image') || '').trim();
                    const thumbFile = fd.get('item_thumb_file');
                    if (thumbFile && thumbFile.size > 0) {
                        const up = await uploadFileToGitHub(thumbFile, 'lec', 'image');
                        if (!up.ok) { setFlash('error', up.error); render(); return; }
                        image = up.url;
                    }
                    const next = cloneBatches();
                    const bIdx = findById(next, mId);
                    const subIdx = findById(next[bIdx].subjects, sId);
                    mutateFolderAtPath(next[bIdx].subjects[subIdx].folders, pathIds, function (f) {
                        if (!Array.isArray(f.items)) f.items = [];
                        f.items.unshift({ id: 'lec_' + genId(), type: 'video', title: title, badge: badge, image: image, url: url });
                        syncItemCounts(f);
                    });
                    if (await commitBatches(next, 'Add lecture ' + title)) {
                        setFlash('success', 'Lecture added and saved to GitHub.');
                        render();
                    }
                } else {
                    const type = String(fd.get('item_type') || 'pdf');
                    const pdfFile = fd.get('item_pdf_file');
                    if (pdfFile && pdfFile.size > 0) {
                        const up = await uploadFileToGitHub(pdfFile, 'doc', 'pdf');
                        if (!up.ok) { setFlash('error', up.error); render(); return; }
                        url = up.url;
                    }
                    if (!url) { setFlash('error', 'Please upload a PDF or provide a URL.'); render(); return; }
                    const next = cloneBatches();
                    const bIdx = findById(next, mId);
                    const subIdx = findById(next[bIdx].subjects, sId);
                    mutateFolderAtPath(next[bIdx].subjects[subIdx].folders, pathIds, function (f) {
                        if (!Array.isArray(f.items)) f.items = [];
                        f.items.push({ id: 'res_' + genId(), type: type, title: title, badge: type.toUpperCase(), image: '', url: url });
                        syncItemCounts(f);
                    });
                    if (await commitBatches(next, 'Add resource ' + title)) {
                        setFlash('success', 'Resource added and saved to GitHub.');
                        render();
                    }
                }
            });
        }

        const bulkForm = document.getElementById('bulkFolderItemsForm');
        if (bulkForm) {
            bulkForm.addEventListener('submit', async function (e) {
                e.preventDefault();
                const fd = new FormData(e.target);
                const lines = String(fd.get('item_lines') || '').split(/\r?\n/).map(function (s) { return s.trim(); }).filter(Boolean);
                const pos = String(fd.get('position') || 'top');
                const parsed = [];
                for (let i = 0; i < lines.length; i++) {
                    const res = parseContentItemLine(lines[i], 'video');
                    if (!res.ok) { setFlash('error', 'Line ' + (i + 1) + ': ' + res.error); render(); return; }
                    parsed.push(res.item);
                }
                if (parsed.length === 0) return;
                const next = cloneBatches();
                const bIdx = findById(next, mId);
                const subIdx = findById(next[bIdx].subjects, sId);
                mutateFolderAtPath(next[bIdx].subjects[subIdx].folders, pathIds, function (f) {
                    if (!Array.isArray(f.items)) f.items = [];
                    f.items = pos === 'top' ? parsed.concat(f.items) : f.items.concat(parsed);
                    syncItemCounts(f);
                });
                if (await commitBatches(next, 'Bulk add ' + parsed.length + ' lecture(s)')) {
                    setFlash('success', parsed.length + ' lecture(s) added.');
                    render();
                }
            });
        }

        rootEl.querySelectorAll('.js-del-folder-item').forEach(function (btn) {
            btn.addEventListener('click', async function () {
                const itemId = btn.getAttribute('data-item-id');
                const next = cloneBatches();
                const bIdx = findById(next, mId);
                const subIdx = findById(next[bIdx].subjects, sId);
                mutateFolderAtPath(next[bIdx].subjects[subIdx].folders, pathIds, function (f) {
                    f.items = (f.items || []).filter(function (it) { return it.id !== itemId; });
                });
                if (await commitBatches(next, 'Remove folder item')) {
                    setFlash('success', 'Item removed.');
                    render();
                }
            });
        });

        rootEl.querySelectorAll('.js-upd-folder-item').forEach(function (form) {
            form.addEventListener('submit', async function (e) {
                e.preventDefault();
                const itemId = form.getAttribute('data-item-id');
                const fd = new FormData(form);
                const title = String(fd.get('item_title') || '').trim();
                const badge = String(fd.get('item_badge') || '').trim();
                let url = String(fd.get('item_url') || '').trim();
                const imageVal = fd.get('item_image');
                const pdfFile = fd.get('item_pdf_file');
                if (pdfFile && pdfFile.size > 0) {
                    const up = await uploadFileToGitHub(pdfFile, 'doc', 'pdf');
                    if (!up.ok) { setFlash('error', up.error); render(); return; }
                    url = up.url;
                }
                const next = cloneBatches();
                const bIdx = findById(next, mId);
                const subIdx = findById(next[bIdx].subjects, sId);
                mutateFolderAtPath(next[bIdx].subjects[subIdx].folders, pathIds, function (f) {
                    const idx = findById(f.items, itemId);
                    if (idx !== -1) {
                        if (title) f.items[idx].title = title;
                        if (badge) f.items[idx].badge = badge;
                        f.items[idx].url = url;
                        if (imageVal !== null) f.items[idx].image = String(imageVal).trim();
                    }
                });
                if (await commitBatches(next, 'Update item ' + title)) {
                    setFlash('success', 'Item updated and saved to GitHub.');
                    render();
                }
            });
        });
    }

    function collectBatchFolderOptions(batch) {
        const options = [];
        function walk(folders, subId, prefix, pathIds) {
            (folders || []).forEach(function (fld) {
                if (!fld || !fld.id || !fld.title) return;
                const nextPath = pathIds.concat([fld.id]);
                const label = prefix + ' › ' + fld.title;
                options.push({ value: subId + '|' + nextPath.join(','), label: label });
                if (Array.isArray(fld.folders) && fld.folders.length) {
                    walk(fld.folders, subId, label, nextPath);
                }
            });
        }
        (batch.subjects || []).forEach(function (sub) {
            if (!sub || !sub.id || !sub.title) return;
            if (!Array.isArray(sub.folders) || sub.folders.length === 0) {
                options.push({ value: sub.id + '|', label: sub.title + ' (Subject)' });
            } else {
                walk(sub.folders, sub.id, sub.title, []);
            }
        });
        return options;
    }

    function renderManageBatchView(batch) {
        const mId = batch.id;
        const ov = batch.overview || {};
        const timetable = Array.isArray(batch.timetable) ? batch.timetable : [];
        const subjects = Array.isArray(batch.subjects) ? batch.subjects : [];
        const liveList = Array.isArray(batch.live) ? batch.live : [];
        const folderOptions = collectBatchFolderOptions(batch);
        const folderLabelMap = {};
        folderOptions.forEach(function (opt) { folderLabelMap[opt.value] = opt.label; });

        function renderFolderOptionsHtml(selectedVal) {
            return folderOptions.map(function (opt) {
                return '<option value="' + esc(opt.value) + '"' + (selectedVal === opt.value ? ' selected' : '') + '>' + esc(opt.label) + '</option>';
            }).join('');
        }

        const ttHtml = timetable.map(function (tt, idx) {
            return (
                '<div class="admin-item">' +
                '  <div class="admin-item-row">' +
                '    <img src="' + esc(displayUrl(tt.image)) + '" alt="' + esc(tt.title) + '" class="admin-item-thumb" style="width:82px; aspect-ratio:1/1;">' +
                '    <div class="admin-item-meta"><div class="admin-item-title">' + esc(tt.title) + '</div><div class="admin-item-url">' + esc(tt.image) + '</div></div>' +
                '    <div class="admin-item-actions">' +
                '      <button type="button" class="btn btn-secondary btn-sm js-tt-move" data-id="' + esc(tt.id) + '" data-dir="up"' + (idx === 0 ? ' disabled' : '') + '>&uarr;</button>' +
                '      <button type="button" class="btn btn-secondary btn-sm js-tt-move" data-id="' + esc(tt.id) + '" data-dir="down"' + (idx === timetable.length - 1 ? ' disabled' : '') + '>&darr;</button>' +
                '      <button type="button" class="btn btn-danger btn-sm js-tt-del" data-id="' + esc(tt.id) + '">Remove</button>' +
                '    </div>' +
                '  </div>' +
                '</div>'
            );
        }).join('');

        const subsHtml = subjects.map(function (sub) {
            const subItemsHtml = (!sub.folders || sub.folders.length === 0)
                ? '<form class="js-add-sub-item" data-sub-id="' + esc(sub.id) + '" style="margin-top:14px; padding-top:12px; border-top:1px dashed var(--border);">' +
                  '  <div class="form-label">Upload PDF or Add Direct Link</div>' +
                  '  <div class="admin-edit-grid" style="grid-template-columns:110px 1fr;">' +
                  '    <select name="item_type" class="form-control"><option value="pdf">PDF</option><option value="video">Video</option><option value="test">Test</option></select>' +
                  '    <input type="text" name="item_title" class="form-control" placeholder="Resource title" required>' +
                  '  </div>' +
                  '  <div class="admin-edit-grid" style="margin-top:8px;">' +
                  '    <input type="file" name="item_pdf_file" class="form-control" accept="application/pdf,.pdf">' +
                  '    <input type="text" name="item_url" class="form-control" placeholder="Or PDF / M3U8 / Link URL">' +
                  '  </div>' +
                  '  <button type="submit" class="btn btn-secondary btn-sm" style="margin-top:8px;">Add Resource</button>' +
                  '</form>' +
                  ((sub.items && sub.items.length)
                      ? '<div style="margin-top:10px; display:flex; flex-direction:column; gap:6px;">' + sub.items.map(function (r) {
                          return '<div class="resource-row" style="padding:8px 10px;"><div class="resource-meta"><span class="resource-badge resource-badge-' + esc(r.type) + '">' + esc((r.type || 'pdf').toUpperCase()) + '</span><span class="resource-title" style="font-size:13px;">' + esc(r.title) + '</span></div><button type="button" class="btn btn-danger btn-sm js-del-sub-item" data-sub-id="' + esc(sub.id) + '" data-item-id="' + esc(r.id) + '">Remove</button></div>';
                      }).join('') + '</div>'
                      : '')
                : '';

            return (
                '<article class="admin-item">' +
                '  <div class="admin-item-row">' +
                '    <img src="' + esc(displayUrl(sub.icon || '/assets/img/subjects/maths.svg')) + '" alt="' + esc(sub.title) + '" class="subject-icon" style="width:52px; height:52px;">' +
                '    <div class="admin-item-meta">' +
                '      <div class="admin-item-title">' + esc(sub.title) + '</div>' +
                '      <div class="subject-counts">PDFs: ' + (sub.pdfs || 0) + ', Videos: ' + (sub.videos || 0) + ', Tests: ' + (sub.tests || 0) + '</div>' +
                '    </div>' +
                '    <div class="admin-item-actions">' +
                '      <a href="' + esc(adminUrl({ manage: mId, subject: sub.id })) + '" class="btn btn-primary btn-sm js-nav" data-manage="' + esc(mId) + '" data-subject="' + esc(sub.id) + '">Manage Folders</a>' +
                '      <button type="button" class="btn btn-secondary btn-sm js-edit-toggle" data-target="sub-edit-' + esc(sub.id) + '">Edit Subject</button>' +
                '      <button type="button" class="btn btn-danger btn-sm js-del-sub" data-sub-id="' + esc(sub.id) + '">Delete</button>' +
                '    </div>' +
                '  </div>' +
                '  <div class="admin-edit-form" id="sub-edit-' + esc(sub.id) + '">' +
                '    <form class="js-upd-sub" data-sub-id="' + esc(sub.id) + '">' +
                '      <div class="admin-edit-grid">' +
                '        <div class="form-group"><label class="form-label">Subject Name</label><input type="text" name="sub_title" class="form-control" value="' + esc(sub.title) + '" required></div>' +
                '        <div class="form-group"><label class="form-label">Upload New Icon (optional)</label><input type="file" name="sub_icon_file" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif"></div>' +
                '      </div>' +
                '      <div class="admin-edit-grid" style="grid-template-columns:repeat(auto-fit, minmax(110px, 1fr));">' +
                '        <div class="form-group"><label class="form-label">Icon URL</label><input type="text" name="sub_icon_url" class="form-control" value="' + esc(sub.icon) + '"></div>' +
                '        <div class="form-group"><label class="form-label">PDFs</label><input type="number" name="pdfs" class="form-control" value="' + (sub.pdfs || 0) + '" min="0"></div>' +
                '        <div class="form-group"><label class="form-label">Videos</label><input type="number" name="videos" class="form-control" value="' + (sub.videos || 0) + '" min="0"></div>' +
                '        <div class="form-group"><label class="form-label">Tests</label><input type="number" name="tests" class="form-control" value="' + (sub.tests || 0) + '" min="0"></div>' +
                '      </div>' +
                '      <button type="submit" class="btn btn-primary btn-sm">Update Subject</button>' +
                '    </form>' +
                subItemsHtml +
                '  </div>' +
                '</article>'
            );
        }).join('');

        const liveHtml = liveList.map(function (s) {
            const metaLine = (s.date_label || s.time_label)
                ? (s.date_label || '') + (s.date_label && s.time_label ? ' · ' : '') + (s.time_label || '')
                : (s.schedule || '');
            const savedTarget = s.target_folder || '';
            const targetLabel = savedTarget && folderLabelMap[savedTarget] ? folderLabelMap[savedTarget] : '';
            return (
                '<div class="admin-item">' +
                '  <div class="admin-item-row">' +
                (s.image ? '<img src="' + esc(displayUrl(s.image)) + '" alt="' + esc(s.title) + '" class="admin-item-thumb" loading="lazy">' : '') +
                '    <div class="admin-item-meta">' +
                '      <span class="live-badge ' + (s.status === 'live' ? 'is-live' : 'is-upcoming') + '">' + (s.status === 'live' ? '● LIVE NOW' : 'Upcoming') + '</span>' +
                (targetLabel ? '<span class="resource-badge" style="margin-left:6px; background:rgba(16,185,129,0.12); color:var(--green);">Folder: ' + esc(targetLabel) + '</span>' : '') +
                '      <div class="admin-item-title" style="margin-top:6px;">' + esc(s.title) + '</div>' +
                '      <div class="admin-item-url">' + esc(metaLine) + (s.url ? ' · ' + esc(s.url) : '') + '</div>' +
                '    </div>' +
                '    <div class="admin-item-actions">' +
                '      <button type="button" class="btn btn-primary btn-sm js-edit-toggle" data-target="live-complete-' + esc(s.id) + '">Complete &amp; Move</button>' +
                '      <button type="button" class="btn btn-secondary btn-sm js-edit-toggle" data-target="live-edit-' + esc(s.id) + '">Edit</button>' +
                '      <button type="button" class="btn btn-secondary btn-sm js-live-toggle" data-id="' + esc(s.id) + '">Toggle Live</button>' +
                '      <button type="button" class="btn btn-danger btn-sm js-live-del" data-id="' + esc(s.id) + '">Remove</button>' +
                '    </div>' +
                '  </div>' +
                '  <form class="admin-edit-form js-live-complete" data-id="' + esc(s.id) + '" id="live-complete-' + esc(s.id) + '">' +
                '    <div class="admin-edit-grid">' +
                '      <div class="form-group"><label class="form-label">Move into Subject / Folder</label><select name="target_folder" class="form-control" required><option value="">Choose destination folder...</option>' + renderFolderOptionsHtml(savedTarget) + '</select></div>' +
                '      <div class="form-group"><label class="form-label">Recording URL (.m3u8 or YouTube)</label><input type="text" name="live_url" class="form-control" value="' + esc(s.url || '') + '" placeholder="https://.../playlist.m3u8"></div>' +
                '    </div>' +
                '    <div class="admin-edit-grid">' +
                '      <div class="form-group"><label class="form-label">Badge / Duration Label</label><input type="text" name="live_badge" class="form-control" value="Video" placeholder="Video or 1:30:00"></div>' +
                '      <div class="form-group"><label class="form-label">Insert Position in Folder</label><select name="position" class="form-control"><option value="top">Add to top (latest)</option><option value="bottom">Add to bottom</option></select></div>' +
                '    </div>' +
                '    <div style="display:flex; gap:8px; flex-wrap:wrap;">' +
                '      <button type="submit" class="btn btn-primary btn-sm">Complete &amp; Move to Folder</button>' +
                '      <button type="button" class="btn btn-secondary btn-sm js-edit-cancel">Cancel</button>' +
                '    </div>' +
                '  </form>' +
                '  <form class="admin-edit-form js-live-upd" data-id="' + esc(s.id) + '" id="live-edit-' + esc(s.id) + '">' +
                '    <div class="admin-edit-grid">' +
                '      <div class="form-group"><label class="form-label">Title</label><input type="text" name="live_title" class="form-control" value="' + esc(s.title) + '" required></div>' +
                '      <div class="form-group"><label class="form-label">Stream / Join URL (.m3u8 or Link)</label><input type="text" name="live_url" class="form-control" value="' + esc(s.url || '') + '" placeholder="https://.../playlist.m3u8"></div>' +
                '    </div>' +
                '    <div class="form-group"><label class="form-label">Destination Folder After Complete (optional)</label><select name="target_folder" class="form-control"><option value="">None selected</option>' + renderFolderOptionsHtml(savedTarget) + '</select></div>' +
                '    <div style="display:flex; gap:8px;">' +
                '      <button type="submit" class="btn btn-primary btn-sm">Save</button>' +
                '      <button type="button" class="btn btn-secondary btn-sm js-edit-cancel">Cancel</button>' +
                '    </div>' +
                '  </form>' +
                '</div>'
            );
        }).join('');

        rootEl.innerHTML =
            renderFlashHtml() +
            '<div class="admin-toolbar" style="margin-bottom:16px;">' +
            '  <a href="./admin.html" class="btn btn-secondary btn-sm js-nav">&larr; Back to All Batches</a>' +
            '  <div style="font-size:14px; font-weight:700; color:var(--text);">Managing Screens: ' + esc(batch.title) + '</div>' +
            '</div>' +
            '<section class="panel-card" id="sec-overview">' +
            '  <h2 class="panel-title">1. Overview Screen</h2>' +
            '  <p class="panel-subtitle">Customize batch header, Enrolled badge, notice text, and numbered rules.</p>' +
            '  <form id="saveOverviewForm">' +
            '    <div class="admin-edit-grid">' +
            '      <div class="form-group"><label class="form-label">Course Detail Title</label><input type="text" name="detail_title" class="form-control" value="' + esc(batch.detail_title) + '" required></div>' +
            '      <div class="form-group"><label class="form-label">Badge Label</label><input type="text" name="enrolled_label" class="form-control" value="' + esc(batch.enrolled_label || 'Enrolled') + '" required></div>' +
            '    </div>' +
            '    <div class="form-group"><label class="form-label">Top Bold Notice</label><textarea name="notice" class="form-control" rows="3">' + esc(ov.notice || '') + '</textarea></div>' +
            '    <div class="form-group"><label class="form-label">Overview Points (one per line)</label><textarea name="points" class="form-control" rows="8">' + esc((ov.points || []).join('\n')) + '</textarea></div>' +
            '    <div class="admin-edit-grid">' +
            '      <div class="form-group"><label class="form-label">Overview Brand Line</label><input type="text" name="footer_brand" class="form-control" value="' + esc(ov.footer_brand || '') + '"></div>' +
            '      <div class="form-group"><label class="form-label">Overview Copyright Line</label><input type="text" name="footer_copyright" class="form-control" value="' + esc(ov.footer_copyright || '') + '"></div>' +
            '    </div>' +
            '    <button type="submit" class="btn btn-primary">Save Overview</button>' +
            '  </form>' +
            '</section>' +
            '<section class="panel-card" id="sec-timetable">' +
            '  <h2 class="panel-title">2. Time Table &amp; Planner Images (' + timetable.length + ')</h2>' +
            '  <p class="panel-subtitle">Upload images directly to GitHub or paste an image URL.</p>' +
            '  <form id="addTimetableForm" style="margin-bottom:18px;">' +
            '    <div class="admin-edit-grid">' +
            '      <div class="form-group"><label class="form-label">Image Label</label><input type="text" name="tt_title" class="form-control" placeholder="Time Table / Weekly Planner"></div>' +
            '      <div class="form-group"><label class="form-label">Upload Image(s)</label><input type="file" name="timetable_files" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif" multiple></div>' +
            '    </div>' +
            '    <div class="form-group"><label class="form-label">Or Image URL (optional)</label><input type="url" name="tt_image_url" class="form-control" placeholder="https://..."></div>' +
            '    <button type="submit" class="btn btn-primary">Upload / Add to Time Table</button>' +
            '  </form>' +
            (timetable.length ? '<div class="admin-list">' + ttHtml + '</div>' : '') +
            '</section>' +
            '<section class="panel-card" id="sec-content">' +
            '  <h2 class="panel-title">3. Content Screen — Subjects (' + subjects.length + ')</h2>' +
            '  <p class="panel-subtitle">Manage subjects, icons, folders, and nested materials.</p>' +
            '  <form id="addSubjectForm" class="admin-item" style="margin-bottom:16px;">' +
            '    <div class="admin-edit-grid">' +
            '      <div class="form-group"><label class="form-label">New Subject Name</label><input type="text" name="sub_title" class="form-control" placeholder="e.g. Sanskrit" required></div>' +
            '      <div class="form-group"><label class="form-label">Upload Subject Icon (optional)</label><input type="file" name="sub_icon_file" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif"></div>' +
            '    </div>' +
            '    <div class="admin-edit-grid" style="grid-template-columns:repeat(auto-fit, minmax(110px, 1fr));">' +
            '      <div class="form-group"><label class="form-label">Icon URL (optional)</label><input type="text" name="sub_icon_url" class="form-control" placeholder="/assets/img/subjects/maths.svg"></div>' +
            '      <div class="form-group"><label class="form-label">PDFs</label><input type="number" name="pdfs" class="form-control" value="0" min="0"></div>' +
            '      <div class="form-group"><label class="form-label">Videos</label><input type="number" name="videos" class="form-control" value="0" min="0"></div>' +
            '      <div class="form-group"><label class="form-label">Tests</label><input type="number" name="tests" class="form-control" value="0" min="0"></div>' +
            '    </div>' +
            '    <button type="submit" class="btn btn-primary btn-sm">Add Subject</button>' +
            '  </form>' +
            (subjects.length ? '<div class="admin-list">' + subsHtml + '</div>' : '') +
            '</section>' +
            '<section class="panel-card" id="sec-live">' +
            '  <h2 class="panel-title">4. Live Screen (' + liveList.length + ')</h2>' +
            '  <p class="panel-subtitle">Paste one live class per line: <strong>Title | Date Info | Time | Thumbnail URL</strong> (optional 5th: <strong>| Stream URL</strong>)</p>' +
            '  <code class="format-chip">DOUBT SOLVING CLASS | 🗓 Started: 10 Dec 2026 | 5:10 PM | https://dylnd2lqy6eys.cloudfront.net/1770981347/admin_v2/content/thumbnail/1601117_148_Screenshot%202026-12-10%20155056.png</code>' +
            '  <form id="addLiveLinesForm" style="margin-bottom:14px;">' +
            '    <div class="form-group"><label class="form-label" for="liveLines">Live Class Line(s)</label><textarea id="liveLines" name="live_lines" class="form-control form-textarea" placeholder="DOUBT SOLVING CLASS | 🗓 Started: 10 Dec 2026 | 5:10 PM | https://..." required>' + esc(state.draftLiveLines) + '</textarea></div>' +
            '    <div class="admin-toolbar"><select name="position" class="form-control" style="max-width:160px;"><option value="top">Add to top</option><option value="bottom">Add to bottom</option></select><select name="target_folder" class="form-control" style="flex:1; min-width:200px;"><option value="">Folder after complete (optional)</option>' + renderFolderOptionsHtml('') + '</select><button type="submit" class="btn btn-primary">Add Live Class(es)</button></div>' +
            '  </form>' +
            '  <div id="liveSessionPreviewBox" class="live-preview-box" aria-live="polite" style="margin-bottom:14px;"></div>' +
            '  <details style="margin-bottom:16px; border-top:1px solid var(--border); padding-top:12px;">' +
            '    <summary style="cursor:pointer; font-size:13.5px; font-weight:600; color:var(--green);">Or add a single live class with thumbnail upload</summary>' +
            '    <form id="addSingleLiveForm" class="admin-item" style="margin-top:12px;">' +
            '      <div class="admin-edit-grid">' +
            '        <div class="form-group"><label class="form-label">Class Title</label><input type="text" name="live_title" class="form-control" required></div>' +
            '        <div class="form-group"><label class="form-label">Status</label><select name="live_status" class="form-control"><option value="upcoming">Upcoming</option><option value="live">LIVE NOW</option></select></div>' +
            '      </div>' +
            '      <div class="admin-edit-grid">' +
            '        <div class="form-group"><label class="form-label">Date Info</label><input type="text" name="live_date" class="form-control" placeholder="🗓 Start On: 10 Dec 2026"></div>' +
            '        <div class="form-group"><label class="form-label">Time</label><input type="text" name="live_time" class="form-control" placeholder="8:30 PM"></div>' +
            '      </div>' +
            '      <div class="admin-edit-grid">' +
            '        <div class="form-group"><label class="form-label">Upload Thumbnail (optional)</label><input type="file" name="live_thumb_file" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif"></div>' +
            '        <div class="form-group"><label class="form-label">Or Thumbnail URL</label><input type="text" name="live_image" class="form-control" placeholder="https://..."></div>' +
            '      </div>' +
            '      <div class="admin-edit-grid">' +
            '        <div class="form-group"><label class="form-label">Stream / Join URL (optional)</label><input type="text" name="live_url" class="form-control" placeholder="https://..."></div>' +
            '        <div class="form-group"><label class="form-label">Move to Subject Folder After Complete (optional)</label><select name="target_folder" class="form-control"><option value="">Select folder later...</option>' + renderFolderOptionsHtml('') + '</select></div>' +
            '      </div>' +
            '      <button type="submit" class="btn btn-primary btn-sm">Add Live Session</button>' +
            '    </form>' +
            '  </details>' +
            (liveList.length ? '<div class="admin-list">' + liveHtml + '</div>' : '') +
            '</section>';

        bindNavLinks();
        bindInlineToggles();
        bindLiveLinesPreview();

        document.getElementById('saveOverviewForm').addEventListener('submit', async function (e) {
            e.preventDefault();
            const fd = new FormData(e.target);
            const next = cloneBatches();
            const bIdx = findById(next, mId);
            next[bIdx].detail_title = String(fd.get('detail_title') || '').trim() || next[bIdx].title;
            next[bIdx].enrolled_label = String(fd.get('enrolled_label') || '').trim() || 'Enrolled';
            next[bIdx].overview = {
                notice: String(fd.get('notice') || '').trim(),
                points: String(fd.get('points') || '').split(/\r?\n/).map(function (s) { return s.trim(); }).filter(Boolean),
                footer_brand: String(fd.get('footer_brand') || '').trim(),
                footer_copyright: String(fd.get('footer_copyright') || '').trim(),
            };
            if (await commitBatches(next, 'Update overview for ' + batch.title)) {
                setFlash('success', 'Overview updated and saved to GitHub.');
                render();
            }
        });

        document.getElementById('addTimetableForm').addEventListener('submit', async function (e) {
            e.preventDefault();
            const fd = new FormData(e.target);
            const label = String(fd.get('tt_title') || '').trim() || 'Time Table';
            const filesInput = e.target.querySelector('input[name="timetable_files"]');
            const files = filesInput && filesInput.files ? Array.from(filesInput.files) : [];
            const urlInput = String(fd.get('tt_image_url') || '').trim();
            const added = [];

            for (let i = 0; i < files.length; i++) {
                const up = await uploadFileToGitHub(files[i], 'tt', 'image');
                if (!up.ok) { setFlash('error', up.error); render(); return; }
                added.push({ id: 'tt_' + genId(), title: label, image: up.url });
            }
            if (urlInput) {
                const valid = validateUrl(urlInput);
                if (!valid) { setFlash('error', 'Invalid timetable image URL.'); render(); return; }
                added.push({ id: 'tt_' + genId(), title: label, image: valid });
            }
            if (added.length === 0) { setFlash('error', 'Choose an image or enter an image URL.'); render(); return; }

            const next = cloneBatches();
            const bIdx = findById(next, mId);
            next[bIdx].timetable = (next[bIdx].timetable || []).concat(added);
            if (await commitBatches(next, 'Add timetable image(s)')) {
                setFlash('success', added.length + ' timetable item(s) added.');
                render();
            }
        });

        rootEl.querySelectorAll('.js-tt-move').forEach(function (btn) {
            btn.addEventListener('click', async function () {
                const ttId = btn.getAttribute('data-id');
                const dir = btn.getAttribute('data-dir');
                const next = cloneBatches();
                const bIdx = findById(next, mId);
                const arr = next[bIdx].timetable || [];
                const idx = findById(arr, ttId);
                const swap = dir === 'up' ? idx - 1 : idx + 1;
                if (idx === -1 || swap < 0 || swap >= arr.length) return;
                const tmp = arr[idx]; arr[idx] = arr[swap]; arr[swap] = tmp;
                if (await commitBatches(next, 'Reorder timetable')) render();
            });
        });

        rootEl.querySelectorAll('.js-tt-del').forEach(function (btn) {
            btn.addEventListener('click', async function () {
                const ttId = btn.getAttribute('data-id');
                const next = cloneBatches();
                const bIdx = findById(next, mId);
                next[bIdx].timetable = (next[bIdx].timetable || []).filter(function (t) { return t.id !== ttId; });
                if (await commitBatches(next, 'Remove timetable item')) {
                    setFlash('success', 'Time table image removed.');
                    render();
                }
            });
        });

        document.getElementById('addSubjectForm').addEventListener('submit', async function (e) {
            e.preventDefault();
            const fd = new FormData(e.target);
            const title = String(fd.get('sub_title') || '').trim();
            if (!title) return;
            let icon = String(fd.get('sub_icon_url') || '').trim() || '/assets/img/subjects/maths.svg';
            const iconFile = fd.get('sub_icon_file');
            if (iconFile && iconFile.size > 0) {
                const up = await uploadFileToGitHub(iconFile, 'sub', 'image');
                if (!up.ok) { setFlash('error', up.error); render(); return; }
                icon = up.url;
            }
            const next = cloneBatches();
            const bIdx = findById(next, mId);
            next[bIdx].subjects.push({
                id: 'sub_' + genId(),
                title: title,
                icon: icon,
                pdfs: Math.max(0, parseInt(fd.get('pdfs'), 10) || 0),
                videos: Math.max(0, parseInt(fd.get('videos'), 10) || 0),
                tests: Math.max(0, parseInt(fd.get('tests'), 10) || 0),
                items: [],
                folders: [],
            });
            if (await commitBatches(next, 'Add subject ' + title)) {
                setFlash('success', 'Subject "' + title + '" added.');
                render();
            }
        });

        rootEl.querySelectorAll('.js-del-sub').forEach(function (btn) {
            btn.addEventListener('click', async function () {
                const subId = btn.getAttribute('data-sub-id');
                const next = cloneBatches();
                const bIdx = findById(next, mId);
                next[bIdx].subjects = next[bIdx].subjects.filter(function (s) { return s.id !== subId; });
                if (await commitBatches(next, 'Delete subject')) {
                    setFlash('success', 'Subject deleted.');
                    render();
                }
            });
        });

        rootEl.querySelectorAll('.js-upd-sub').forEach(function (form) {
            form.addEventListener('submit', async function (e) {
                e.preventDefault();
                const subId = form.getAttribute('data-sub-id');
                const fd = new FormData(form);
                const title = String(fd.get('sub_title') || '').trim();
                let icon = String(fd.get('sub_icon_url') || '').trim();
                const iconFile = fd.get('sub_icon_file');
                if (iconFile && iconFile.size > 0) {
                    const up = await uploadFileToGitHub(iconFile, 'sub', 'image');
                    if (!up.ok) { setFlash('error', up.error); render(); return; }
                    icon = up.url;
                }
                const next = cloneBatches();
                const bIdx = findById(next, mId);
                const sIdx = findById(next[bIdx].subjects, subId);
                if (sIdx !== -1) {
                    next[bIdx].subjects[sIdx].title = title || next[bIdx].subjects[sIdx].title;
                    if (icon) next[bIdx].subjects[sIdx].icon = icon;
                    next[bIdx].subjects[sIdx].pdfs = Math.max(0, parseInt(fd.get('pdfs'), 10) || 0);
                    next[bIdx].subjects[sIdx].videos = Math.max(0, parseInt(fd.get('videos'), 10) || 0);
                    next[bIdx].subjects[sIdx].tests = Math.max(0, parseInt(fd.get('tests'), 10) || 0);
                }
                if (await commitBatches(next, 'Update subject ' + title)) {
                    setFlash('success', 'Subject updated.');
                    render();
                }
            });
        });

        rootEl.querySelectorAll('.js-add-sub-item').forEach(function (form) {
            form.addEventListener('submit', async function (e) {
                e.preventDefault();
                const subId = form.getAttribute('data-sub-id');
                const fd = new FormData(form);
                const type = String(fd.get('item_type') || 'pdf');
                const title = String(fd.get('item_title') || '').trim();
                let url = String(fd.get('item_url') || '').trim();
                const pdfFile = fd.get('item_pdf_file');
                if (pdfFile && pdfFile.size > 0) {
                    const up = await uploadFileToGitHub(pdfFile, 'doc', 'pdf');
                    if (!up.ok) { setFlash('error', up.error); render(); return; }
                    url = up.url;
                }
                if (!title || !url) { setFlash('error', 'Title and PDF file/URL required.'); render(); return; }
                const next = cloneBatches();
                const bIdx = findById(next, mId);
                const sIdx = findById(next[bIdx].subjects, subId);
                if (!Array.isArray(next[bIdx].subjects[sIdx].items)) next[bIdx].subjects[sIdx].items = [];
                next[bIdx].subjects[sIdx].items.unshift({ id: 'res_' + genId(), type: type, title: title, badge: type.toUpperCase(), image: '', url: url });
                syncItemCounts(next[bIdx].subjects[sIdx]);
                if (await commitBatches(next, 'Add resource to subject')) {
                    setFlash('success', 'Resource added.');
                    render();
                }
            });
        });

        rootEl.querySelectorAll('.js-del-sub-item').forEach(function (btn) {
            btn.addEventListener('click', async function () {
                const subId = btn.getAttribute('data-sub-id');
                const itemId = btn.getAttribute('data-item-id');
                const next = cloneBatches();
                const bIdx = findById(next, mId);
                const sIdx = findById(next[bIdx].subjects, subId);
                next[bIdx].subjects[sIdx].items = (next[bIdx].subjects[sIdx].items || []).filter(function (i) { return i.id !== itemId; });
                if (await commitBatches(next, 'Remove subject resource')) {
                    setFlash('success', 'Resource removed.');
                    render();
                }
            });
        });

        document.getElementById('addLiveLinesForm').addEventListener('submit', async function (e) {
            e.preventDefault();
            const fd = new FormData(e.target);
            const raw = String(fd.get('live_lines') || '');
            state.draftLiveLines = raw;
            const lines = raw.split(/\r?\n/).map(function (s) { return s.trim(); }).filter(Boolean);
            const pos = String(fd.get('position') || 'top');
            const targetFolder = String(fd.get('target_folder') || '').trim();
            const parsed = [];
            for (let i = 0; i < lines.length; i++) {
                const res = parseLiveLine(lines[i]);
                if (!res.ok) { setFlash('error', 'Line ' + (i + 1) + ': ' + res.error); render(); return; }
                if (targetFolder) res.live.target_folder = targetFolder;
                parsed.push(res.live);
            }
            if (parsed.length === 0) return;
            const next = cloneBatches();
            const bIdx = findById(next, mId);
            next[bIdx].live = pos === 'top' ? parsed.concat(next[bIdx].live || []) : (next[bIdx].live || []).concat(parsed);
            if (await commitBatches(next, 'Add ' + parsed.length + ' live session(s)')) {
                state.draftLiveLines = '';
                setFlash('success', parsed.length + ' live session(s) added.');
                render();
            }
        });

        document.getElementById('addSingleLiveForm').addEventListener('submit', async function (e) {
            e.preventDefault();
            const fd = new FormData(e.target);
            const title = String(fd.get('live_title') || '').trim();
            const status = String(fd.get('live_status') || 'upcoming');
            const dateLabel = String(fd.get('live_date') || '').trim();
            const timeLabel = String(fd.get('live_time') || '').trim();
            let image = String(fd.get('live_image') || '').trim();
            const url = String(fd.get('live_url') || '').trim();
            const targetFolder = String(fd.get('target_folder') || '').trim();
            const thumbFile = fd.get('live_thumb_file');
            if (thumbFile && thumbFile.size > 0) {
                const up = await uploadFileToGitHub(thumbFile, 'live', 'image');
                if (!up.ok) { setFlash('error', up.error); render(); return; }
                image = up.url;
            }
            if (!title) return;
            const next = cloneBatches();
            const bIdx = findById(next, mId);
            next[bIdx].live.unshift({
                id: 'live_' + genId(),
                title: title,
                date_label: dateLabel,
                time_label: timeLabel,
                image: image,
                subject: '',
                schedule: [dateLabel, timeLabel].filter(Boolean).join(' · '),
                status: status,
                url: url,
                target_folder: targetFolder,
            });
            if (await commitBatches(next, 'Add live session ' + title)) {
                setFlash('success', 'Live session added.');
                render();
            }
        });

        rootEl.querySelectorAll('.js-live-toggle').forEach(function (btn) {
            btn.addEventListener('click', async function () {
                const id = btn.getAttribute('data-id');
                const next = cloneBatches();
                const bIdx = findById(next, mId);
                const lIdx = findById(next[bIdx].live, id);
                if (lIdx === -1) return;
                next[bIdx].live[lIdx].status = next[bIdx].live[lIdx].status === 'live' ? 'upcoming' : 'live';
                if (await commitBatches(next, 'Toggle live status')) {
                    setFlash('success', 'Live status updated.');
                    render();
                }
            });
        });

        rootEl.querySelectorAll('.js-live-complete').forEach(function (form) {
            form.addEventListener('submit', async function (e) {
                e.preventDefault();
                const id = form.getAttribute('data-id');
                const fd = new FormData(form);
                const targetFolder = String(fd.get('target_folder') || '').trim();
                const rawUrl = String(fd.get('live_url') || '').trim();
                const badge = String(fd.get('live_badge') || '').trim() || 'Video';
                const pos = String(fd.get('position') || 'top');

                const parts = targetFolder.split('|');
                const subId = (parts[0] || '').trim();
                const pathIds = parseFolderPath(parts[1] || '');
                const next = cloneBatches();
                const bIdx = findById(next, mId);
                const lIdx = findById(next[bIdx].live, id);
                const sIdx = findById(next[bIdx].subjects, subId);
                if (lIdx === -1 || sIdx === -1) {
                    setFlash('error', 'Select a valid Subject / Folder destination.');
                    render();
                    return;
                }

                const session = next[bIdx].live[lIdx];
                const finalUrl = rawUrl || session.url || '';
                const movedItem = {
                    id: 'lec_' + genId(),
                    type: 'video',
                    title: session.title,
                    badge: badge,
                    image: session.image || '',
                    url: finalUrl,
                };

                let destLabel = next[bIdx].subjects[sIdx].title;
                if (pathIds.length === 0) {
                    if (!Array.isArray(next[bIdx].subjects[sIdx].items)) next[bIdx].subjects[sIdx].items = [];
                    if (pos === 'bottom') next[bIdx].subjects[sIdx].items.push(movedItem);
                    else next[bIdx].subjects[sIdx].items.unshift(movedItem);
                    syncItemCounts(next[bIdx].subjects[sIdx]);
                } else {
                    const resolved = resolveFolderTrail(next[bIdx].subjects[sIdx].folders, pathIds);
                    if (!resolved.ok) {
                        setFlash('error', 'Selected destination folder not found.');
                        render();
                        return;
                    }
                    destLabel += ' › ' + resolved.trail.map(function (f) { return f.title; }).join(' › ');
                    mutateFolderAtPath(next[bIdx].subjects[sIdx].folders, pathIds, function (f) {
                        if (!Array.isArray(f.items)) f.items = [];
                        if (pos === 'bottom') f.items.push(movedItem);
                        else f.items.unshift(movedItem);
                        syncItemCounts(f);
                    });
                }

                next[bIdx].live.splice(lIdx, 1);
                if (await commitBatches(next, 'Move completed live "' + session.title + '" to ' + destLabel)) {
                    setFlash('success', 'Completed "' + session.title + '" and moved to ' + destLabel + '.');
                    render();
                }
            });
        });

        rootEl.querySelectorAll('.js-live-upd').forEach(function (form) {
            form.addEventListener('submit', async function (e) {
                e.preventDefault();
                const id = form.getAttribute('data-id');
                const fd = new FormData(form);
                const title = String(fd.get('live_title') || '').trim();
                const url = String(fd.get('live_url') || '').trim();
                const targetFolder = String(fd.get('target_folder') || '').trim();
                const next = cloneBatches();
                const bIdx = findById(next, mId);
                const lIdx = findById(next[bIdx].live, id);
                if (lIdx !== -1) {
                    if (title) next[bIdx].live[lIdx].title = title;
                    next[bIdx].live[lIdx].url = url;
                    next[bIdx].live[lIdx].target_folder = targetFolder;
                }
                if (await commitBatches(next, 'Update live session ' + title)) {
                    setFlash('success', 'Live session updated.');
                    render();
                }
            });
        });

        rootEl.querySelectorAll('.js-live-del').forEach(function (btn) {
            btn.addEventListener('click', async function () {
                const id = btn.getAttribute('data-id');
                const next = cloneBatches();
                const bIdx = findById(next, mId);
                next[bIdx].live = next[bIdx].live.filter(function (s) { return s.id !== id; });
                if (await commitBatches(next, 'Remove live session')) {
                    setFlash('success', 'Live session removed.');
                    render();
                }
            });
        });
    }

    function renderBatchesHomeView() {
        const cfg = readGhConfig();
        const connected = Boolean(cfg.token);

        const listHtml = state.batches.length === 0
            ? '<p style="margin:0; color:var(--text-muted); font-size:14px;">No batches saved yet. Add one above.</p>'
            : '<div class="admin-list">' + state.batches.map(function (b, idx) {
                const dotColor = tagColor(b.tag);
                return (
                    '<article class="admin-item" data-batch-id="' + esc(b.id) + '">' +
                    '  <div class="admin-item-row">' +
                    '    <img class="admin-item-thumb" src="' + esc(displayUrl(b.image)) + '" alt="' + esc(b.title) + '" loading="lazy">' +
                    '    <div class="admin-item-meta">' +
                    '      <div class="batch-tag"><span class="batch-tag-dot" style="background-color:' + esc(dotColor) + ';"></span><span>' + esc(b.tag) + '</span></div>' +
                    '      <div class="admin-item-title">' + esc(b.title) + '</div>' +
                    '      <div class="admin-item-url">' + esc(b.image) + '</div>' +
                    '    </div>' +
                    '    <div class="admin-item-actions">' +
                    '      <a href="' + esc(adminUrl({ manage: b.id })) + '" class="btn btn-primary btn-sm js-nav" data-manage="' + esc(b.id) + '">Manage Screens</a>' +
                    '      <button type="button" class="btn btn-secondary btn-sm js-move-batch" data-id="' + esc(b.id) + '" data-dir="up"' + (idx === 0 ? ' disabled' : '') + '>&uarr;</button>' +
                    '      <button type="button" class="btn btn-secondary btn-sm js-move-batch" data-id="' + esc(b.id) + '" data-dir="down"' + (idx === state.batches.length - 1 ? ' disabled' : '') + '>&darr;</button>' +
                    '      <button type="button" class="btn btn-secondary btn-sm js-edit-toggle" data-target="edit-' + esc(b.id) + '">Edit</button>' +
                    '      <button type="button" class="btn btn-secondary btn-sm js-delete-arm" style="color:var(--danger);">Delete</button>' +
                    '      <span class="js-delete-confirm" style="display:none; gap:6px; align-items:center;">' +
                    '        <button type="button" class="btn btn-danger btn-sm js-delete-batch" data-id="' + esc(b.id) + '">Confirm</button>' +
                    '        <button type="button" class="btn btn-secondary btn-sm js-delete-cancel">Cancel</button>' +
                    '      </span>' +
                    '    </div>' +
                    '  </div>' +
                    '  <form class="admin-edit-form js-edit-batch" data-id="' + esc(b.id) + '" id="edit-' + esc(b.id) + '">' +
                    '    <div class="admin-edit-grid">' +
                    '      <div class="form-group"><label class="form-label">Batch Title</label><input type="text" name="title" class="form-control" value="' + esc(b.title) + '" required></div>' +
                    '      <div class="form-group"><label class="form-label">Tag / Category</label><input type="text" name="tag" class="form-control" value="' + esc(b.tag) + '" required></div>' +
                    '    </div>' +
                    '    <div class="admin-edit-grid">' +
                    '      <div class="form-group"><label class="form-label">Image URL</label><input type="text" name="image" class="form-control" value="' + esc(b.image) + '" required></div>' +
                    '      <div class="form-group"><label class="form-label">Or Upload New Banner</label><input type="file" name="banner_file" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif"></div>' +
                    '    </div>' +
                    '    <div style="display:flex; gap:8px;">' +
                    '      <button type="submit" class="btn btn-primary btn-sm">Save Changes</button>' +
                    '      <button type="button" class="btn btn-secondary btn-sm js-edit-cancel">Cancel</button>' +
                    '    </div>' +
                    '  </form>' +
                    '</article>'
                );
            }).join('') + '</div>';

        const uploadedBox = state.uploadedImageUrl
            ? '<div class="live-preview-box is-visible" style="margin-top:12px;">' +
              '  <div class="live-preview-label">Uploaded to GitHub Ready</div>' +
              '  <div style="display:flex; flex-wrap:wrap; align-items:center; gap:12px;">' +
              '    <img src="' + esc(displayUrl(state.uploadedImageUrl)) + '" alt="Uploaded preview" class="admin-item-thumb">' +
              '    <code style="font-size:12.5px; word-break:break-all;">' + esc(state.uploadedImageUrl) + '</code>' +
              '    <button type="button" class="btn btn-primary btn-sm" id="insertUploadedBtn" data-url="' + esc(state.uploadedImageUrl) + '">Insert into Batch Line</button>' +
              '  </div>' +
              '</div>'
            : '';

        rootEl.innerHTML =
            renderFlashHtml() +
            '<section class="panel-card gh-sync-card">' +
            '  <div class="admin-toolbar" style="margin-bottom:10px;">' +
            '    <div>' +
            '      <h1 class="panel-title" style="margin-bottom:4px;">GitHub Direct Sync</h1>' +
            '      <span class="gh-status-pill ' + (connected ? '' : 'is-warn') + '">' + (connected ? '● Token Connected — Saves Live to GitHub' : '● Read-Only — Add Token to Save Live') + '</span>' +
            '    </div>' +
            '    <div style="display:flex; gap:8px; flex-wrap:wrap;">' +
            '      <button type="button" id="ghRefreshBtn" class="btn btn-secondary btn-sm">Refresh from GitHub</button>' +
            '      <button type="button" id="ghDownloadJsonBtn" class="btn btn-secondary btn-sm">Download batches.json</button>' +
            '    </div>' +
            '  </div>' +
            '  <details' + (connected ? '' : ' open') + '>' +
            '    <summary style="cursor:pointer; font-size:13px; font-weight:600; color:var(--green);">GitHub Repository &amp; Token Settings (' + esc(cfg.owner + '/' + cfg.repo + ' @ ' + cfg.branch) + ')</summary>' +
            '    <form id="ghSettingsForm" style="margin-top:12px;">' +
            '      <div class="admin-edit-grid" style="grid-template-columns:1fr 1fr 110px;">' +
            '        <div class="form-group"><label class="form-label">Owner</label><input type="text" name="owner" class="form-control" value="' + esc(cfg.owner) + '" required></div>' +
            '        <div class="form-group"><label class="form-label">Repo</label><input type="text" name="repo" class="form-control" value="' + esc(cfg.repo) + '" required></div>' +
            '        <div class="form-group"><label class="form-label">Branch</label><input type="text" name="branch" class="form-control" value="' + esc(cfg.branch) + '" required></div>' +
            '      </div>' +
            '      <div class="form-group"><label class="form-label">GitHub Token (stored in your browser only)</label><input type="password" name="token" class="form-control" value="' + esc(cfg.token) + '" placeholder="github_pat_... or ghp_..."></div>' +
            '      <div style="display:flex; gap:8px; flex-wrap:wrap;">' +
            '        <button type="submit" class="btn btn-primary btn-sm">Save Settings &amp; Sync</button>' +
            (connected ? '<button type="button" id="ghClearTokenBtn" class="btn btn-danger btn-sm">Disconnect Token</button>' : '') +
            '      </div>' +
            '    </form>' +
            '  </details>' +
            '</section>' +
            '<section class="panel-card">' +
            '  <h2 class="panel-title">Upload Image</h2>' +
            '  <p class="panel-subtitle">Upload any banner, timetable, or subject image directly into <code>assets/uploads/</code> on GitHub.</p>' +
            '  <form id="uploadHelperForm" class="admin-toolbar">' +
            '    <input type="file" name="upload_file" class="form-control" style="flex:1; min-width:220px;" accept="image/jpeg,image/png,image/webp,image/gif" required>' +
            '    <button type="submit" class="btn btn-secondary">Upload Image</button>' +
            '  </form>' +
            uploadedBox +
            '</section>' +
            '<section class="panel-card">' +
            '  <h2 class="panel-title">Add Batches</h2>' +
            '  <p class="panel-subtitle">Paste one batch per line using: <strong>Title | Tag | Image URL</strong></p>' +
            '  <code class="format-chip">10TH ABHAY BATCH 2027 | Trending | https://dylnd2lqy6eys.cloudfront.net/1770981347/admin_v2/uploads/courses/thumbnail/7275359_125_abhay%2010th%20banner%20app%202026.png</code>' +
            '  <form id="addBatchesForm">' +
            '    <div class="form-group"><label class="form-label" for="batchLines">Batch Line(s)</label><textarea id="batchLines" name="batch_lines" class="form-control form-textarea" placeholder="10TH ABHAY BATCH 2027 | Trending | https://example.com/banner.png" required>' + esc(state.draftBatchLines) + '</textarea></div>' +
            '    <div class="admin-toolbar"><select name="position" class="form-control" style="max-width:180px;"><option value="top">Add to top</option><option value="bottom">Add to bottom</option></select><button type="submit" class="btn btn-primary">Add Batch(es)</button></div>' +
            '  </form>' +
            '  <div id="livePreviewBox" class="live-preview-box" aria-live="polite"></div>' +
            '  <details style="margin-top:16px; border-top:1px solid var(--border); padding-top:14px;">' +
            '    <summary style="cursor:pointer; font-size:13.5px; font-weight:600; color:var(--green);">Or add a single batch with direct image file upload</summary>' +
            '    <form id="addBatchUploadForm" style="margin-top:12px;">' +
            '      <div class="admin-edit-grid">' +
            '        <div class="form-group"><label class="form-label">Batch Title</label><input type="text" name="title" class="form-control" placeholder="10TH ABHAY BATCH 2027" required></div>' +
            '        <div class="form-group"><label class="form-label">Tag</label><input type="text" name="tag" class="form-control" placeholder="Trending" required></div>' +
            '      </div>' +
            '      <div class="admin-edit-grid">' +
            '        <div class="form-group"><label class="form-label">Upload Banner Image</label><input type="file" name="banner_file" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif" required></div>' +
            '        <div class="form-group"><label class="form-label">Insert Position</label><select name="position" class="form-control"><option value="top">Add to top</option><option value="bottom">Add to bottom</option></select></div>' +
            '      </div>' +
            '      <button type="submit" class="btn btn-primary btn-sm">Create Batch</button>' +
            '    </form>' +
            '  </details>' +
            '</section>' +
            '<section class="panel-card">' +
            '  <div class="admin-toolbar" style="margin-bottom:14px;"><div><h2 class="panel-title">Manage Batches (' + state.batches.length + ')</h2><p class="panel-subtitle" style="margin-bottom:0;">Edit banner details, manage Overview/Time Table/Content/Live screens, reorder, or delete.</p></div></div>' +
            listHtml +
            '</section>';

        bindNavLinks();
        bindInlineToggles();
        bindBatchLinesPreview();

        document.getElementById('ghSettingsForm').addEventListener('submit', async function (e) {
            e.preventDefault();
            const fd = new FormData(e.target);
            const rawToken = String(fd.get('token') || '').trim();
            const check = validateTokenFormat(rawToken);
            if (!check.ok) {
                setFlash('error', check.error);
                render();
                return;
            }
            saveGhConfig({
                owner: String(fd.get('owner') || DEFAULT_GH.owner).trim(),
                repo: String(fd.get('repo') || DEFAULT_GH.repo).trim(),
                branch: String(fd.get('branch') || DEFAULT_GH.branch).trim(),
                token: check.token,
            });
            setBusy(true, 'Syncing with GitHub...');
            const ok = await fetchBatchesFromGitHub();
            setBusy(false);
            if (!state.flash) {
                setFlash('success', ok ? 'GitHub settings saved & synced.' : 'Settings saved (read-only — add token to save live).');
            }
            render();
        });

        const clearTokBtn = document.getElementById('ghClearTokenBtn');
        if (clearTokBtn) {
            clearTokBtn.addEventListener('click', function () {
                const c = readGhConfig();
                c.token = '';
                saveGhConfig(c);
                setFlash('success', 'GitHub token removed from this browser.');
                render();
            });
        }

        document.getElementById('ghRefreshBtn').addEventListener('click', async function () {
            setBusy(true, 'Refreshing from GitHub...');
            await fetchBatchesFromGitHub();
            setBusy(false);
            setFlash('success', 'Loaded latest batches.json from GitHub.');
            render();
        });

        document.getElementById('ghDownloadJsonBtn').addEventListener('click', downloadBatchesBackup);

        document.getElementById('uploadHelperForm').addEventListener('submit', async function (e) {
            e.preventDefault();
            const fd = new FormData(e.target);
            const file = fd.get('upload_file');
            const up = await uploadFileToGitHub(file, 'img', 'image');
            if (!up.ok) { setFlash('error', up.error); render(); return; }
            state.uploadedImageUrl = up.url;
            setFlash('success', 'Image uploaded to GitHub at ' + up.url);
            render();
        });

        const insertBtn = document.getElementById('insertUploadedBtn');
        if (insertBtn) {
            insertBtn.addEventListener('click', function () {
                const box = document.getElementById('batchLines');
                if (!box) return;
                const url = insertBtn.getAttribute('data-url') || '';
                const line = 'NEW BATCH TITLE | Trending | ' + url;
                box.value = box.value.trim() ? box.value.trim() + '\n' + line : line;
                state.draftBatchLines = box.value;
                box.focus();
                box.dispatchEvent(new Event('input'));
            });
        }

        document.getElementById('addBatchesForm').addEventListener('submit', async function (e) {
            e.preventDefault();
            const fd = new FormData(e.target);
            const raw = String(fd.get('batch_lines') || '');
            state.draftBatchLines = raw;
            const lines = raw.split(/\r?\n/).map(function (s) { return s.trim(); }).filter(Boolean);
            const pos = String(fd.get('position') || 'top');
            const parsed = [];
            for (let i = 0; i < lines.length; i++) {
                const res = parseBatchLine(lines[i]);
                if (!res.ok) { setFlash('error', 'Line ' + (i + 1) + ': ' + res.error); render(); return; }
                parsed.push(res.batch);
            }
            if (parsed.length === 0) return;
            const next = pos === 'top' ? parsed.concat(cloneBatches()) : cloneBatches().concat(parsed);
            if (await commitBatches(next, 'Add ' + parsed.length + ' batch(es)')) {
                state.draftBatchLines = '';
                setFlash('success', parsed.length + ' batch(es) added and saved to GitHub.');
                render();
            }
        });

        document.getElementById('addBatchUploadForm').addEventListener('submit', async function (e) {
            e.preventDefault();
            const fd = new FormData(e.target);
            const title = String(fd.get('title') || '').trim();
            const tag = String(fd.get('tag') || '').trim();
            const pos = String(fd.get('position') || 'top');
            const file = fd.get('banner_file');
            if (!title || !tag) return;
            const up = await uploadFileToGitHub(file, 'batch', 'image');
            if (!up.ok) { setFlash('error', up.error); render(); return; }
            const newBatch = normalizeBatch({ id: genId(), title: title, tag: tag, image: up.url });
            const next = pos === 'top' ? [newBatch].concat(cloneBatches()) : cloneBatches().concat([newBatch]);
            if (await commitBatches(next, 'Create batch ' + title)) {
                setFlash('success', 'Batch "' + title + '" created and saved to GitHub.');
                render();
            }
        });

        rootEl.querySelectorAll('.js-move-batch').forEach(function (btn) {
            btn.addEventListener('click', async function () {
                const id = btn.getAttribute('data-id');
                const dir = btn.getAttribute('data-dir');
                const next = cloneBatches();
                const idx = findById(next, id);
                const swap = dir === 'up' ? idx - 1 : idx + 1;
                if (idx === -1 || swap < 0 || swap >= next.length) return;
                const tmp = next[idx]; next[idx] = next[swap]; next[swap] = tmp;
                if (await commitBatches(next, 'Reorder batches')) render();
            });
        });

        rootEl.querySelectorAll('.js-delete-batch').forEach(function (btn) {
            btn.addEventListener('click', async function () {
                const id = btn.getAttribute('data-id');
                const next = cloneBatches().filter(function (b) { return b.id !== id; });
                if (await commitBatches(next, 'Delete batch')) {
                    setFlash('success', 'Batch deleted and saved to GitHub.');
                    render();
                }
            });
        });

        rootEl.querySelectorAll('.js-edit-batch').forEach(function (form) {
            form.addEventListener('submit', async function (e) {
                e.preventDefault();
                const id = form.getAttribute('data-id');
                const fd = new FormData(form);
                const title = String(fd.get('title') || '').trim();
                const tag = String(fd.get('tag') || '').trim();
                let image = String(fd.get('image') || '').trim();
                const file = fd.get('banner_file');
                if (file && file.size > 0) {
                    const up = await uploadFileToGitHub(file, 'batch', 'image');
                    if (!up.ok) { setFlash('error', up.error); render(); return; }
                    image = up.url;
                }
                const next = cloneBatches();
                const idx = findById(next, id);
                if (idx !== -1) {
                    next[idx].title = title || next[idx].title;
                    next[idx].tag = tag || next[idx].tag;
                    if (image) next[idx].image = image;
                }
                if (await commitBatches(next, 'Update batch ' + title)) {
                    setFlash('success', 'Batch updated and saved to GitHub.');
                    render();
                }
            });
        });
    }

    function bindNavLinks() {
        rootEl.querySelectorAll('.js-nav').forEach(function (a) {
            a.addEventListener('click', function (e) {
                e.preventDefault();
                navigateAdmin({
                    manage: a.getAttribute('data-manage') || '',
                    subject: a.getAttribute('data-subject') || '',
                    path: a.getAttribute('data-path') || '',
                }, a.getAttribute('data-hash') || '');
            });
        });
    }

    function bindInlineToggles() {
        rootEl.querySelectorAll('.js-edit-toggle').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const form = document.getElementById(btn.getAttribute('data-target') || '');
                if (form) form.classList.toggle('is-open');
            });
        });
        rootEl.querySelectorAll('.js-edit-cancel').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const form = btn.closest('.admin-edit-form');
                if (form) form.classList.remove('is-open');
            });
        });
        rootEl.querySelectorAll('.js-delete-arm').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const row = btn.closest('.admin-item-actions');
                if (!row) return;
                const c = row.querySelector('.js-delete-confirm');
                btn.style.display = 'none';
                if (c) c.style.display = 'inline-flex';
            });
        });
        rootEl.querySelectorAll('.js-delete-cancel').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const row = btn.closest('.admin-item-actions');
                if (!row) return;
                const arm = row.querySelector('.js-delete-arm');
                const c = row.querySelector('.js-delete-confirm');
                if (c) c.style.display = 'none';
                if (arm) arm.style.display = '';
            });
        });
    }

    function bindBatchLinesPreview() {
        const ta = document.getElementById('batchLines');
        const box = document.getElementById('livePreviewBox');
        if (!ta || !box) return;
        function update() {
            const first = ta.value.split(/\r?\n/).map(function (s) { return s.trim(); }).filter(Boolean)[0] || '';
            if (!first) { box.classList.remove('is-visible'); box.innerHTML = ''; return; }
            const parts = first.split('|').map(function (s) { return s.trim(); });
            if (parts.length !== 3 || !parts[0] || !parts[1] || !parts[2]) {
                box.classList.remove('is-visible'); box.innerHTML = ''; return;
            }
            box.innerHTML = '';
            const lbl = document.createElement('div');
            lbl.className = 'live-preview-label';
            lbl.textContent = 'First Line Preview';
            const row = document.createElement('div');
            row.className = 'live-preview-row';
            const img = document.createElement('img');
            img.className = 'admin-item-thumb';
            img.src = displayUrl(parts[2]);
            img.alt = parts[0];
            const meta = document.createElement('div');
            const tagEl = document.createElement('div');
            tagEl.className = 'batch-tag';
            const dot = document.createElement('span');
            dot.className = 'batch-tag-dot';
            dot.style.backgroundColor = tagColor(parts[1]);
            const tagTxt = document.createElement('span');
            tagTxt.textContent = parts[1];
            tagEl.appendChild(dot);
            tagEl.appendChild(tagTxt);
            const titleEl = document.createElement('div');
            titleEl.className = 'admin-item-title';
            titleEl.textContent = parts[0];
            meta.appendChild(tagEl);
            meta.appendChild(titleEl);
            row.appendChild(img);
            row.appendChild(meta);
            box.appendChild(lbl);
            box.appendChild(row);
            box.classList.add('is-visible');
        }
        ta.addEventListener('input', update);
        update();
    }

    function bindLiveLinesPreview() {
        const ta = document.getElementById('liveLines');
        const box = document.getElementById('liveSessionPreviewBox');
        if (!ta || !box) return;
        function update() {
            const first = ta.value.split(/\r?\n/).map(function (s) { return s.trim(); }).filter(Boolean)[0] || '';
            if (!first) { box.classList.remove('is-visible'); box.innerHTML = ''; return; }
            const parts = first.split('|').map(function (s) { return s.trim(); });
            if (parts.length < 4 || !parts[0] || !parts[1] || !parts[2] || !parts[3]) {
                box.classList.remove('is-visible'); box.innerHTML = ''; return;
            }
            box.innerHTML = '';
            const lbl = document.createElement('div');
            lbl.className = 'live-preview-label';
            lbl.textContent = 'Live Card Preview';
            const row = document.createElement('div');
            row.className = 'live-preview-row';
            const img = document.createElement('img');
            img.className = 'admin-item-thumb';
            img.src = displayUrl(parts[3]);
            img.alt = parts[0];
            const meta = document.createElement('div');
            const badge = document.createElement('span');
            const isLive = /started/i.test(parts[1]);
            badge.className = 'live-badge ' + (isLive ? 'is-live' : 'is-upcoming');
            badge.textContent = isLive ? '● LIVE NOW' : 'Upcoming';
            const titleEl = document.createElement('div');
            titleEl.className = 'admin-item-title';
            titleEl.style.marginTop = '6px';
            titleEl.textContent = parts[0];
            const sub = document.createElement('div');
            sub.className = 'admin-item-url';
            sub.textContent = parts[1] + ' · ' + parts[2];
            meta.appendChild(badge);
            meta.appendChild(titleEl);
            meta.appendChild(sub);
            row.appendChild(img);
            row.appendChild(meta);
            box.appendChild(lbl);
            box.appendChild(row);
            box.classList.add('is-visible');
        }
        ta.addEventListener('input', update);
        update();
    }

    function render() {
        if (!state.unlocked) {
            renderLoginView();
            return;
        }
        const params = new URLSearchParams(window.location.search);
        const manageId = (params.get('manage') || '').trim();
        const bIdx = manageId ? findById(state.batches, manageId) : -1;
        const managedBatch = bIdx !== -1 ? state.batches[bIdx] : null;
        renderTopActions(managedBatch);

        if (managedBatch) {
            const subId = (params.get('subject') || '').trim();
            const sIdx = subId ? findById(managedBatch.subjects, subId) : -1;
            const subject = sIdx !== -1 ? managedBatch.subjects[sIdx] : null;
            if (subject) {
                const pathIds = parseFolderPath(params.get('path') || '');
                const resolved = pathIds.length > 0 && Array.isArray(subject.folders)
                    ? resolveFolderTrail(subject.folders, pathIds)
                    : { ok: false, trail: [], current: null };
                renderFolderManager(
                    managedBatch,
                    subject,
                    resolved.ok ? pathIds : [],
                    resolved.ok ? resolved.trail : [],
                    resolved.ok ? resolved.current : null
                );
                return;
            }
            renderManageBatchView(managedBatch);
            return;
        }

        renderBatchesHomeView();
    }

    window.addEventListener('popstate', render);

    (async function init() {
        state.unlocked = sessionStorage.getItem(SESSION_KEY) === '1';
        if (state.unlocked) {
            setBusy(true, 'Loading batches from GitHub...');
            await fetchBatchesFromGitHub();
            setBusy(false);
        }
        render();
    })();
})();
