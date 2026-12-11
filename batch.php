<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$id = trim((string) ($_GET['id'] ?? ''));
$batches = nt_load_batches();
$batchIndex = $id !== '' ? nt_find_batch_index($batches, $id) : null;
$batch = $batchIndex !== null ? $batches[$batchIndex] : null;

$requestedTab = strtolower(trim((string) ($_GET['tab'] ?? 'overview')));
$validTabs = ['overview', 'timetable', 'content', 'live'];
$activeTab = in_array($requestedTab, $validTabs, true) ? $requestedTab : 'overview';

if ($batch === null) {
    http_response_code(404);
    nt_render_head('Batch Not Found — ' . NT_SITE_NAME);
    nt_render_topbar('<a href="/" class="nav-pill">Batches</a><a href="/admin.php" class="nav-pill">Admin</a>');
    ?>
    <main class="main-content">
        <div class="container">
            <div class="empty-state">
                <h2>Batch not found</h2>
                <p>This batch may have been removed or the link is invalid.</p>
                <a href="/" class="btn btn-primary btn-sm" style="margin-top: 16px;">Back to Batches</a>
            </div>
        </div>
    </main>
    <?php
    nt_render_footer(true);
    exit;
}

/**
 * Build a clean batch screen URL.
 */
function nt_batch_url(string $batchId, string $tab, string $subjectId = '', array $folderPathIds = []): string
{
    $params = ['id' => $batchId, 'tab' => $tab];
    if ($subjectId !== '') {
        $params['subject'] = $subjectId;
    }
    if ($folderPathIds !== []) {
        $params['path'] = implode(',', $folderPathIds);
    }
    return '/batch.php?' . http_build_query($params);
}

/**
 * Build the dedicated /player.php URL for an M3U8 item or live session.
 */
function nt_player_url(string $batchId, string $subjectId = '', array $folderPathIds = [], string $itemId = '', string $liveId = ''): string
{
    $params = ['batch' => $batchId];
    if ($liveId !== '') {
        $params['live'] = $liveId;
    } else {
        $params['subject'] = $subjectId;
        if ($folderPathIds !== []) {
            $params['path'] = implode(',', $folderPathIds);
        }
        $params['item'] = $itemId;
    }
    return '/player.php?' . http_build_query($params);
}

/**
 * Render folder cards list for a subject or nested subfolder.
 *
 * @param array<int, array<string, mixed>> $folders
 * @param array<int, string> $basePathIds
 */
function nt_render_folders_list(array $folders, string $batchId, string $subjectId, array $basePathIds = []): void
{
    ?>
    <div class="folders-list">
        <?php foreach ($folders as $fld): ?>
            <?php $nextPath = array_merge($basePathIds, [$fld['id']]); ?>
            <a href="<?php echo nt_e(nt_batch_url($batchId, 'content', $subjectId, $nextPath)); ?>" class="folder-card">
                <div class="folder-icon-wrap" aria-hidden="true">
                    <svg viewBox="0 0 64 52" width="52" height="44">
                        <path d="M4 8C4 4.7 6.7 2 10 2h14l5 6h25c3.3 0 6 2.7 6 6v28c0 3.3-2.7 6-6 6H10c-3.3 0-6-2.7-6-6V8z" fill="#e5b23a" />
                        <rect x="4" y="12" width="56" height="36" rx="6" fill="#f5cb5c" />
                    </svg>
                </div>
                <div class="folder-meta">
                    <div class="folder-title"><?php echo nt_e($fld['title']); ?></div>
                    <div class="subject-counts">
                        PDFs: <?php echo (int) $fld['pdfs']; ?>, Videos: <?php echo (int) $fld['videos']; ?>, Tests: <?php echo (int) $fld['tests']; ?>
                    </div>
                </div>
                <span class="folder-chevron-circle" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="m9 18 6-6-6-6" />
                    </svg>
                </span>
            </a>
        <?php endforeach; ?>
    </div>
    <?php
}

/**
 * Render a list of resource items (lecture thumbnail cards or flat resource rows).
 *
 * @param array<int, array{id: string, type: string, title: string, badge: string, image: string, url: string}> $items
 * @param array<int, string> $folderPathIds
 */
function nt_render_resource_items(array $items, int $pdfs, int $videos, int $tests, string $batchId = '', string $subjectId = '', array $folderPathIds = []): void
{
    if ($items === []) {
        ?>
        <div class="panel-empty">
            <p>Scheduled content (PDFs: <?php echo $pdfs; ?>, Videos: <?php echo $videos; ?>, Tests: <?php echo $tests; ?>) will appear here once added.</p>
        </div>
        <?php
        return;
    }
    ?>
    <div class="subject-items-list" id="subjectItemsContainer">
        <?php foreach ($items as $item): ?>
            <?php if ($item['image'] !== ''): ?>
                <?php
                $itemUrl = $item['url'];
                $isM3u8 = nt_is_m3u8_url($itemUrl);
                $cardInner = static function () use ($item): void {
                    ?>
                    <div class="lecture-thumb-wrap">
                        <img
                            src="<?php echo nt_e($item['image']); ?>"
                            alt="<?php echo nt_e($item['title']); ?>"
                            class="lecture-thumb"
                            loading="lazy"
                        >
                        <?php if ($item['badge'] !== ''): ?>
                            <span class="lecture-badge-overlay"><?php echo nt_e($item['badge']); ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="lecture-card-body">
                        <div class="lecture-title"><?php echo nt_e($item['title']); ?></div>
                    </div>
                    <?php
                };
                ?>
                <?php if ($itemUrl !== '' && $isM3u8): ?>
                    <a
                        href="<?php echo nt_e(nt_player_url($batchId, $subjectId, $folderPathIds, $item['id'])); ?>"
                        class="lecture-card lecture-card-clickable"
                    >
                        <?php $cardInner(); ?>
                    </a>
                <?php elseif ($itemUrl !== ''): ?>
                    <a
                        href="<?php echo nt_e($itemUrl); ?>"
                        rel="noopener noreferrer"
                        class="lecture-card lecture-card-clickable"
                    >
                        <?php $cardInner(); ?>
                    </a>
                <?php else: ?>
                    <article class="lecture-card">
                        <?php $cardInner(); ?>
                    </article>
                <?php endif; ?>
            <?php else: ?>
                <div class="resource-row">
                    <div class="resource-meta">
                        <span class="resource-badge resource-badge-<?php echo nt_e($item['type']); ?>">
                            <?php echo nt_e(strtoupper($item['badge'] !== '' ? $item['badge'] : $item['type'])); ?>
                        </span>
                        <span class="resource-title"><?php echo nt_e($item['title']); ?></span>
                    </div>
                    <?php if ($item['url'] !== ''): ?>
                        <?php if (nt_is_m3u8_url($item['url'])): ?>
                            <a
                                href="<?php echo nt_e(nt_player_url($batchId, $subjectId, $folderPathIds, $item['id'])); ?>"
                                class="btn btn-primary btn-sm"
                            >
                                Watch
                            </a>
                        <?php else: ?>
                            <a href="<?php echo nt_e($item['url']); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-primary btn-sm">
                                <?php echo $item['type'] === 'pdf' ? 'Open PDF' : 'Open'; ?>
                            </a>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
    <?php
}

$overview = $batch['overview'];
$timetable = $batch['timetable'];
$subjects = $batch['subjects'];
$liveSessions = $batch['live'];

$subjectParam = trim((string) ($_GET['subject'] ?? ''));
$rawPath = trim((string) ($_GET['path'] ?? $_GET['folder'] ?? ''));
$pathIds = nt_parse_folder_path($rawPath);
$activeSubject = null;
$folderTrail = [];
$activeFolder = null;

if ($activeTab === 'content' && $subjectParam !== '') {
    $subIdx = nt_find_item_index($subjects, $subjectParam);
    if ($subIdx !== null) {
        $activeSubject = $subjects[$subIdx];
        if ($pathIds !== [] && $activeSubject['folders'] !== []) {
            $resolved = nt_resolve_folder_trail($activeSubject['folders'], $pathIds);
            if ($resolved['ok']) {
                $folderTrail = $resolved['trail'];
                $activeFolder = $resolved['current'];
            } else {
                $pathIds = [];
            }
        } else {
            $pathIds = [];
        }
    }
}

$pageTitle = $batch['detail_title'] . ' — ' . NT_SITE_NAME;
if ($activeFolder !== null) {
    $pageTitle = $activeFolder['title'] . ' · ' . $activeSubject['title'] . ' — ' . NT_SITE_NAME;
} elseif ($activeSubject !== null) {
    $pageTitle = $activeSubject['title'] . ' — ' . NT_SITE_NAME;
}

nt_render_head($pageTitle);
nt_render_topbar('<a href="/" class="nav-pill nav-pill-dark">All Batches</a><a href="/admin.php" class="nav-pill nav-pill-dark">Admin</a>', '', 'course-dark');
?>

<main class="course-main">
    <div class="course-shell">
        <section class="course-hero">
            <nav class="course-breadcrumb" aria-label="Breadcrumb">
                <a href="/" class="crumb-link">View Course</a>
                <span class="crumb-sep" aria-hidden="true">&rsaquo;</span>
                <span class="crumb-current">Details</span>
            </nav>

            <h1 class="course-detail-title"><?php echo nt_e($batch['detail_title']); ?></h1>

            <div class="enrolled-badge">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M20 6 9 17l-5-5" />
                </svg>
                <span><?php echo nt_e($batch['enrolled_label']); ?></span>
            </div>
        </section>

        <nav class="course-tabs" aria-label="Course sections">
            <a href="<?php echo nt_e(nt_batch_url($batch['id'], 'overview')); ?>" class="course-tab<?php echo $activeTab === 'overview' ? ' is-active' : ''; ?>">Overview</a>
            <a href="<?php echo nt_e(nt_batch_url($batch['id'], 'timetable')); ?>" class="course-tab<?php echo $activeTab === 'timetable' ? ' is-active' : ''; ?>">Time Table</a>
            <a href="<?php echo nt_e(nt_batch_url($batch['id'], 'content')); ?>" class="course-tab<?php echo $activeTab === 'content' ? ' is-active' : ''; ?>">Content</a>
            <a href="<?php echo nt_e(nt_batch_url($batch['id'], 'live')); ?>" class="course-tab<?php echo $activeTab === 'live' ? ' is-active' : ''; ?>">Live</a>
        </nav>

        <div class="course-panels">
            <?php if ($activeTab === 'overview'): ?>
                <section class="course-panel is-active" id="panel-overview">
                    <?php if ($overview['notice'] === '' && $overview['points'] === []): ?>
                        <div class="panel-empty">
                            <p>Course overview details will be updated soon.</p>
                        </div>
                    <?php else: ?>
                        <?php if ($overview['notice'] !== ''): ?>
                            <p class="overview-notice"><?php echo nt_e($overview['notice']); ?></p>
                        <?php endif; ?>

                        <?php if ($overview['points'] !== []): ?>
                            <div class="overview-points">
                                <?php foreach ($overview['points'] as $point): ?>
                                    <p class="overview-point"><?php echo nt_e($point); ?></p>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($overview['footer_brand'] !== '' || $overview['footer_copyright'] !== ''): ?>
                            <div class="overview-signoff">
                                <?php if ($overview['footer_brand'] !== ''): ?>
                                    <div class="overview-signoff-brand"><?php echo nt_e($overview['footer_brand']); ?></div>
                                <?php endif; ?>
                                <?php if ($overview['footer_copyright'] !== ''): ?>
                                    <div class="overview-signoff-copy"><?php echo nt_e($overview['footer_copyright']); ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </section>

            <?php elseif ($activeTab === 'timetable'): ?>
                <section class="course-panel is-active" id="panel-timetable">
                    <?php if ($timetable === []): ?>
                        <div class="panel-empty">
                            <p>No time table images uploaded yet.</p>
                        </div>
                    <?php else: ?>
                        <div class="timetable-stack">
                            <?php foreach ($timetable as $tt): ?>
                                <button
                                    type="button"
                                    class="timetable-card js-zoom-img"
                                    data-src="<?php echo nt_e($tt['image']); ?>"
                                    data-caption="<?php echo nt_e($tt['title']); ?>"
                                >
                                    <img
                                        src="<?php echo nt_e($tt['image']); ?>"
                                        alt="<?php echo nt_e($tt['title']); ?>"
                                        class="timetable-img"
                                        loading="lazy"
                                    >
                                </button>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

            <?php elseif ($activeTab === 'content'): ?>
                <section class="course-panel is-active" id="panel-content">
                    <?php if ($subjects === []): ?>
                        <div class="panel-empty">
                            <p>Subjects and course materials will appear here soon.</p>
                        </div>
                    <?php elseif ($activeSubject !== null): ?>
                        <?php
                        $parentPathIds = $pathIds !== [] ? array_slice($pathIds, 0, -1) : [];
                        $backUrl = $activeFolder !== null
                            ? nt_batch_url($batch['id'], 'content', $activeSubject['id'], $parentPathIds)
                            : nt_batch_url($batch['id'], 'content');
                        ?>
                        <div class="content-crumb-bar">
                            <a href="<?php echo nt_e($backUrl); ?>" class="content-back-btn">&lsaquo; Back</a>
                            <span class="content-crumb-sep" aria-hidden="true">&rsaquo;</span>
                            <?php if ($folderTrail === []): ?>
                                <span class="content-crumb-label"><?php echo nt_e($activeSubject['title']); ?></span>
                            <?php else: ?>
                                <a href="<?php echo nt_e(nt_batch_url($batch['id'], 'content', $activeSubject['id'])); ?>" class="content-crumb-link"><?php echo nt_e($activeSubject['title']); ?></a>
                                <?php
                                $runningPath = [];
                                $trailCount = count($folderTrail);
                                foreach ($folderTrail as $tIdx => $crumbFld):
                                    $runningPath[] = $crumbFld['id'];
                                    $isLastCrumb = $tIdx === $trailCount - 1;
                                    ?>
                                    <span class="content-crumb-sep" aria-hidden="true">&rsaquo;</span>
                                    <?php if ($isLastCrumb): ?>
                                        <span class="content-crumb-label"><?php echo nt_e($crumbFld['title']); ?></span>
                                    <?php else: ?>
                                        <a href="<?php echo nt_e(nt_batch_url($batch['id'], 'content', $activeSubject['id'], $runningPath)); ?>" class="content-crumb-link"><?php echo nt_e($crumbFld['title']); ?></a>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <?php if ($activeFolder !== null): ?>
                            <?php if ($activeFolder['folders'] !== []): ?>
                                <?php nt_render_folders_list($activeFolder['folders'], $batch['id'], $activeSubject['id'], $pathIds); ?>
                                <?php if ($activeFolder['items'] !== []): ?>
                                    <div style="margin-top: 16px;">
                                        <?php nt_render_resource_items($activeFolder['items'], (int) $activeFolder['pdfs'], (int) $activeFolder['videos'], (int) $activeFolder['tests'], $batch['id'], $activeSubject['id'], $pathIds); ?>
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <?php nt_render_resource_items($activeFolder['items'], (int) $activeFolder['pdfs'], (int) $activeFolder['videos'], (int) $activeFolder['tests'], $batch['id'], $activeSubject['id'], $pathIds); ?>
                            <?php endif; ?>
                        <?php elseif ($activeSubject['folders'] !== []): ?>
                            <?php nt_render_folders_list($activeSubject['folders'], $batch['id'], $activeSubject['id']); ?>
                        <?php else: ?>
                            <?php nt_render_resource_items($activeSubject['items'], (int) $activeSubject['pdfs'], (int) $activeSubject['videos'], (int) $activeSubject['tests'], $batch['id'], $activeSubject['id']); ?>
                        <?php endif; ?>

                    <?php else: ?>
                        <div class="subjects-list">
                            <?php foreach ($subjects as $sub): ?>
                                <a href="<?php echo nt_e(nt_batch_url($batch['id'], 'content', $sub['id'])); ?>" class="subject-card">
                                    <img
                                        src="<?php echo nt_e($sub['icon']); ?>"
                                        alt="<?php echo nt_e($sub['title']); ?>"
                                        class="subject-icon"
                                        loading="lazy"
                                    >
                                    <div class="subject-meta">
                                        <div class="subject-title"><?php echo nt_e($sub['title']); ?></div>
                                        <div class="subject-counts">
                                            PDFs: <?php echo (int) $sub['pdfs']; ?>, Videos: <?php echo (int) $sub['videos']; ?>, Tests: <?php echo (int) $sub['tests']; ?>
                                        </div>
                                    </div>
                                    <span class="subject-chevron" aria-hidden="true">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="m9 18 6-6-6-6" />
                                        </svg>
                                    </span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

            <?php else: ?>
                <section class="course-panel is-active" id="panel-live">
                    <?php if ($liveSessions === []): ?>
                        <div class="panel-empty">
                            <p>No live classes scheduled right now. Check the Time Table tab for upcoming sessions.</p>
                        </div>
                    <?php else: ?>
                        <div class="live-list">
                            <?php foreach ($liveSessions as $session): ?>
                                <?php
                                $isLiveNow = $session['status'] === 'live';
                                $dateText = $session['date_label'] !== '' ? $session['date_label'] : $session['schedule'];
                                $timeText = $session['time_label'];
                                $liveUrl = $session['url'];
                                $isLiveM3u8 = nt_is_m3u8_url($liveUrl);
                                $liveInner = static function () use ($session, $isLiveNow, $dateText, $timeText): void {
                                    ?>
                                    <?php if ($session['image'] !== ''): ?>
                                        <div class="live-thumb-wrap">
                                            <img
                                                src="<?php echo nt_e($session['image']); ?>"
                                                alt="<?php echo nt_e($session['title']); ?>"
                                                class="live-thumb"
                                                loading="lazy"
                                            >
                                            <span class="live-badge live-badge-overlay <?php echo $isLiveNow ? 'is-live' : 'is-upcoming'; ?>">
                                                <?php echo $isLiveNow ? '● LIVE NOW' : 'Upcoming'; ?>
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                    <div class="live-card-body">
                                        <?php if ($session['image'] === ''): ?>
                                            <div class="live-card-top">
                                                <span class="live-badge <?php echo $isLiveNow ? 'is-live' : 'is-upcoming'; ?>">
                                                    <?php echo $isLiveNow ? '● LIVE NOW' : 'Upcoming'; ?>
                                                </span>
                                            </div>
                                        <?php endif; ?>
                                        <h2 class="live-title"><?php echo nt_e($session['title']); ?></h2>
                                        <div class="live-meta-row">
                                            <?php if ($dateText !== ''): ?>
                                                <span class="live-meta-item"><?php echo nt_e($dateText); ?></span>
                                            <?php endif; ?>
                                            <?php if ($timeText !== ''): ?>
                                                <span class="live-time-pill"><?php echo nt_e($timeText); ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($session['subject'] !== ''): ?>
                                            <p class="live-subject"><?php echo nt_e($session['subject']); ?></p>
                                        <?php endif; ?>
                                    </div>
                                    <?php
                                };
                                ?>
                                <?php if ($liveUrl !== '' && $isLiveM3u8): ?>
                                    <a
                                        href="<?php echo nt_e(nt_player_url($batch['id'], '', [], '', $session['id'])); ?>"
                                        class="live-card live-card-clickable"
                                    >
                                        <?php $liveInner(); ?>
                                    </a>
                                <?php elseif ($liveUrl !== ''): ?>
                                    <a href="<?php echo nt_e($liveUrl); ?>" rel="noopener noreferrer" class="live-card live-card-clickable">
                                        <?php $liveInner(); ?>
                                    </a>
                                <?php else: ?>
                                    <article class="live-card">
                                        <?php $liveInner(); ?>
                                    </article>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </div>
    </div>

    <div class="modal-backdrop" id="imageLightbox" role="dialog" aria-modal="true" aria-label="Image preview" aria-hidden="true">
        <div class="lightbox-card">
            <button type="button" class="modal-close" id="lightboxClose" aria-label="Close preview">&times;</button>
            <img id="lightboxImg" src="" alt="" class="lightbox-img">
        </div>
    </div>
</main>

<script>
(function () {
    // Time Table lightbox
    const lightbox = document.getElementById('imageLightbox');
    const lightboxImg = document.getElementById('lightboxImg');
    const lightboxClose = document.getElementById('lightboxClose');

    document.querySelectorAll('.js-zoom-img').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!lightbox || !lightboxImg) return;
            lightboxImg.src = btn.getAttribute('data-src') || '';
            lightboxImg.alt = btn.getAttribute('data-caption') || 'Time Table';
            lightbox.classList.add('is-open');
            lightbox.setAttribute('aria-hidden', 'false');
        });
    });

    function closeLightbox() {
        if (!lightbox) return;
        lightbox.classList.remove('is-open');
        lightbox.setAttribute('aria-hidden', 'true');
    }

    if (lightboxClose) {
        lightboxClose.addEventListener('click', closeLightbox);
    }
    if (lightbox) {
        lightbox.addEventListener('click', function (e) {
            if (e.target === lightbox) closeLightbox();
        });
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && lightbox && lightbox.classList.contains('is-open')) {
            closeLightbox();
        }
    });
})();
</script>

<?php nt_render_footer(true); ?>
