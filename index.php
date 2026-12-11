<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

$batches = nt_load_batches();

$uniqueTags = [];
foreach ($batches as $batch) {
    $tagKey = strtolower($batch['tag']);
    if (!isset($uniqueTags[$tagKey])) {
        $uniqueTags[$tagKey] = $batch['tag'];
    }
}
$showFilters = count($uniqueTags) > 1;
$gridClass = count($batches) > 1 ? 'batches-grid has-multiple' : 'batches-grid';

$initialQuery = trim((string) ($_GET['q'] ?? ''));
$escapedQuery = nt_e($initialQuery);
$searchHtml = <<<HTML
<form class="search-form" id="batchSearchForm" role="search" action="/" method="get">
    <span class="search-icon" aria-hidden="true">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="11" cy="11" r="8" />
            <path d="m21 21-4.3-4.3" />
        </svg>
    </span>
    <input
        type="text"
        id="batchSearchInput"
        name="q"
        class="search-input"
        value="{$escapedQuery}"
        placeholder="Search batches..."
        aria-label="Search batches"
        autocomplete="off"
        enterkeyhint="search"
    >
    <button type="button" id="batchSearchClear" class="search-clear" aria-label="Clear search">&times;</button>
</form>
HTML;

nt_render_head(NT_SITE_NAME . ' — Batches');
nt_render_topbar('<a href="/admin.php" class="nav-pill">Admin</a>', $searchHtml);
?>

<main class="main-content">
    <div class="container">
        <div class="section-header">
            <h1 class="section-title">Batches</h1>
            <?php if ($showFilters): ?>
                <div class="filter-pills" role="tablist" aria-label="Filter batches by category">
                    <button type="button" class="filter-pill is-active" data-filter="all">All</button>
                    <?php foreach ($uniqueTags as $tagKey => $tagLabel): ?>
                        <button type="button" class="filter-pill" data-filter="<?php echo nt_e($tagKey); ?>">
                            <?php echo nt_e($tagLabel); ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($batches === []): ?>
            <div class="empty-state">
                <h2>No batches yet</h2>
                <p>Add batches from the <a href="/admin.php">Admin Panel</a> to display them here.</p>
            </div>
        <?php else: ?>
            <section class="<?php echo $gridClass; ?>" aria-label="Available batches">
                <?php foreach ($batches as $batch): ?>
                    <?php
                    $dotColor = nt_tag_color($batch['tag']);
                    $tagKey = strtolower($batch['tag']);
                    ?>
                    <a
                        href="/batch.php?id=<?php echo nt_e(urlencode($batch['id'])); ?>"
                        class="batch-card"
                        data-tag-key="<?php echo nt_e($tagKey); ?>"
                        data-title="<?php echo nt_e($batch['title']); ?>"
                        data-tag="<?php echo nt_e($batch['tag']); ?>"
                    >
                        <div class="batch-thumb-wrap">
                            <img
                                class="batch-thumb"
                                src="<?php echo nt_e($batch['image']); ?>"
                                alt="<?php echo nt_e($batch['title']); ?>"
                                loading="lazy"
                            >
                            <div class="batch-thumb-fallback" aria-hidden="true">
                                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                    <rect x="3" y="4" width="18" height="16" rx="2" />
                                    <circle cx="8.5" cy="9.5" r="1.5" />
                                    <path d="m21 15-4.5-4.5L7 20" />
                                </svg>
                                <span>Batch Banner</span>
                            </div>
                        </div>
                        <div class="batch-body">
                            <div class="batch-tag">
                                <span class="batch-tag-dot" style="background-color: <?php echo nt_e($dotColor); ?>;"></span>
                                <span><?php echo nt_e($batch['tag']); ?></span>
                            </div>
                            <h2 class="batch-title"><?php echo nt_e($batch['title']); ?></h2>
                        </div>
                        <div class="batch-divider" aria-hidden="true"></div>
                        <div class="batch-footer">
                            <span class="batch-open-label">Open batch</span>
                            <span class="batch-open-arrow" aria-hidden="true">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M5 12h14" />
                                    <path d="m13 6 6 6-6 6" />
                                </svg>
                            </span>
                        </div>
                    </a>
                <?php endforeach; ?>
            </section>
            <div class="empty-state search-empty-state" id="searchEmptyState" aria-live="polite">
                <h2>No matching batches</h2>
                <p id="searchEmptyText">No batches match your search.</p>
                <button type="button" class="btn btn-secondary btn-sm" id="searchResetBtn" style="margin-top: 14px;">Clear search</button>
            </div>
        <?php endif; ?>
    </div>
</main>

<script>
(function () {
    const cards = document.querySelectorAll('.batch-card');
    const filterPills = document.querySelectorAll('.filter-pill');
    const searchForm = document.getElementById('batchSearchForm');
    const searchInput = document.getElementById('batchSearchInput');
    const searchClear = document.getElementById('batchSearchClear');
    const searchEmptyState = document.getElementById('searchEmptyState');
    const searchEmptyText = document.getElementById('searchEmptyText');
    const searchResetBtn = document.getElementById('searchResetBtn');
    let activeTag = 'all';

    document.querySelectorAll('.batch-thumb').forEach(function (img) {
        img.addEventListener('error', function () {
            if (img.parentElement) {
                img.parentElement.classList.add('is-fallback');
            }
        });
    });

    function applyFilters() {
        const rawQuery = searchInput ? searchInput.value.trim() : '';
        const query = rawQuery.toLowerCase();
        let visibleCount = 0;

        if (searchClear) {
            searchClear.classList.toggle('is-visible', rawQuery.length > 0);
        }

        cards.forEach(function (card) {
            const tagKey = card.getAttribute('data-tag-key') || '';
            const title = (card.getAttribute('data-title') || '').toLowerCase();
            const tag = (card.getAttribute('data-tag') || '').toLowerCase();
            const matchesTag = activeTag === 'all' || tagKey === activeTag;
            const matchesQuery = query === '' || title.indexOf(query) !== -1 || tag.indexOf(query) !== -1;
            const visible = matchesTag && matchesQuery;

            card.style.display = visible ? '' : 'none';
            if (visible) {
                visibleCount += 1;
            }
        });

        if (searchEmptyState && cards.length > 0) {
            const showEmpty = visibleCount === 0;
            searchEmptyState.classList.toggle('is-visible', showEmpty);
            if (showEmpty && searchEmptyText) {
                searchEmptyText.textContent = rawQuery
                    ? 'No batches found for "' + rawQuery + '".'
                    : 'No batches match the selected category.';
            }
        }
    }

    function resetFilters() {
        activeTag = 'all';
        filterPills.forEach(function (btn) {
            btn.classList.toggle('is-active', btn.getAttribute('data-filter') === 'all');
        });
        if (searchInput) {
            searchInput.value = '';
            searchInput.focus();
        }
        applyFilters();
    }

    filterPills.forEach(function (pill) {
        pill.addEventListener('click', function () {
            activeTag = pill.getAttribute('data-filter') || 'all';
            filterPills.forEach(function (btn) {
                btn.classList.toggle('is-active', btn === pill);
            });
            applyFilters();
        });
    });

    if (searchInput) {
        searchInput.addEventListener('input', applyFilters);
    }

    if (searchClear) {
        searchClear.addEventListener('click', function () {
            if (searchInput) {
                searchInput.value = '';
                searchInput.focus();
            }
            applyFilters();
        });
    }

    if (searchResetBtn) {
        searchResetBtn.addEventListener('click', resetFilters);
    }

    if (searchForm) {
        searchForm.addEventListener('submit', function (event) {
            event.preventDefault();
            applyFilters();
            if (searchInput) {
                searchInput.blur();
            }
        });
    }

    applyFilters();
})();
</script>

<?php nt_render_footer(true); ?>
