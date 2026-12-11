<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_actions.php';
require_once __DIR__ . '/includes/layout.php';

nt_start_session();
$postState = nt_handle_admin_post();

/**
 * Build an Admin Folder Manager URL.
 */
function nt_admin_folder_url(string $batchId, string $subId, array $pathIds = []): string
{
    $params = ['manage' => $batchId, 'subject' => $subId];
    if ($pathIds !== []) {
        $params['path'] = implode(',', $pathIds);
    }
    return '/admin.php?' . http_build_query($params);
}

$flash = $_SESSION['nt_flash'] ?? null;
unset($_SESSION['nt_flash']);

$uploadedImageUrl = (string) ($_SESSION['nt_uploaded_url'] ?? '');
unset($_SESSION['nt_uploaded_url']);

$draftLiveLines = (string) ($_SESSION['nt_draft_live_lines'] ?? '');
unset($_SESSION['nt_draft_live_lines']);

$isAdmin = nt_is_admin();
$csrfToken = nt_csrf_token();
$batches = $isAdmin ? nt_load_batches() : [];

$manageId = $isAdmin ? trim((string) ($_GET['manage'] ?? '')) : '';
$manageIndex = ($isAdmin && $manageId !== '') ? nt_find_batch_index($batches, $manageId) : null;
$managedBatch = $manageIndex !== null ? $batches[$manageIndex] : null;

$adminSubjectId = $managedBatch !== null ? trim((string) ($_GET['subject'] ?? '')) : '';
$adminSubIndex = ($managedBatch !== null && $adminSubjectId !== '') ? nt_find_item_index($managedBatch['subjects'], $adminSubjectId) : null;
$adminSubject = $adminSubIndex !== null ? $managedBatch['subjects'][$adminSubIndex] : null;
$adminPathIds = $adminSubject !== null ? nt_parse_folder_path((string) ($_GET['path'] ?? '')) : [];
$adminTrail = [];
$adminFolder = null;
if ($adminSubject !== null && $adminPathIds !== []) {
    $resolved = nt_resolve_folder_trail($adminSubject['folders'], $adminPathIds);
    if ($resolved['ok']) {
        $adminTrail = $resolved['trail'];
        $adminFolder = $resolved['current'];
    } else {
        $adminPathIds = [];
    }
}

nt_render_head(NT_SITE_NAME . ' — Admin Panel');

if ($isAdmin) {
    $escapedCsrf = nt_e($csrfToken);
    $viewHref = $managedBatch !== null ? '/batch.php?id=' . nt_e(urlencode($managedBatch['id'])) : '/';
    $viewLabel = $managedBatch !== null ? 'Preview Batch' : 'View Site';
    $topbarRight = <<<HTML
<a href="{$viewHref}" class="nav-pill">{$viewLabel}</a>
<form method="post" action="/admin.php" style="margin:0;">
    <input type="hidden" name="action" value="logout">
    <input type="hidden" name="csrf_token" value="{$escapedCsrf}">
    <button type="submit" class="nav-pill nav-pill-danger">Logout</button>
</form>
HTML;
} else {
    $topbarRight = '<a href="/" class="nav-pill">View Site</a>';
}

nt_render_topbar($topbarRight);
?>

<main class="main-content">
    <div class="container">
        <?php if (!$isAdmin): ?>
            <div class="admin-login-wrap">
                <section class="panel-card">
                    <h1 class="panel-title">Admin Login</h1>
                    <p class="panel-subtitle">Sign in to manage batches, screens, and image uploads on NTabhay.cc.</p>

                    <?php if ($postState['loginError'] !== ''): ?>
                        <div class="alert alert-error" role="alert"><?php echo nt_e($postState['loginError']); ?></div>
                    <?php endif; ?>

                    <form method="post" action="/admin.php">
                        <input type="hidden" name="action" value="login">
                        <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                        <div class="form-group">
                            <label class="form-label" for="adminPassword">Admin Password</label>
                            <input
                                type="password"
                                id="adminPassword"
                                name="password"
                                class="form-control"
                                autocomplete="current-password"
                                required
                                autofocus
                            >
                        </div>
                        <button type="submit" class="btn btn-primary btn-block">Login to Admin</button>
                    </form>
                </section>
            </div>
        <?php else: ?>
            <?php if (is_array($flash) && isset($flash['type'], $flash['message'])): ?>
                <div class="alert <?php echo $flash['type'] === 'success' ? 'alert-success' : 'alert-error'; ?>" role="status">
                    <?php echo nt_e((string) $flash['message']); ?>
                </div>
            <?php endif; ?>

            <?php if ($postState['addError'] !== ''): ?>
                <div class="alert alert-error" role="alert"><?php echo nt_e($postState['addError']); ?></div>
            <?php endif; ?>

            <?php if ($managedBatch !== null && $adminSubject !== null): ?>
                <?php
                $mId = $managedBatch['id'];
                $sId = $adminSubject['id'];
                $currentPathStr = implode(',', $adminPathIds);
                $parentPathIds = $adminPathIds !== [] ? array_slice($adminPathIds, 0, -1) : [];
                $backHref = $adminFolder !== null
                    ? nt_admin_folder_url($mId, $sId, $parentPathIds)
                    : '/admin.php?manage=' . urlencode($mId) . '#sec-content';
                $childFolders = $adminFolder !== null ? $adminFolder['folders'] : $adminSubject['folders'];
                $previewParams = ['id' => $mId, 'tab' => 'content', 'subject' => $sId];
                if ($currentPathStr !== '') {
                    $previewParams['path'] = $currentPathStr;
                }
                $previewSiteUrl = '/batch.php?' . http_build_query($previewParams);
                $isLectureFolder = $adminFolder !== null && nt_is_lecture_folder($adminFolder['title']);
                ?>
                <div class="admin-toolbar" style="margin-bottom: 14px;">
                    <a href="<?php echo nt_e($backHref); ?>" class="btn btn-secondary btn-sm">&larr; Back</a>
                    <a href="<?php echo nt_e($previewSiteUrl); ?>" class="btn btn-secondary btn-sm" target="_blank" rel="noopener noreferrer">Preview Screen &nearr;</a>
                </div>

                <div class="panel-card" style="padding: 14px 18px; margin-bottom: 16px;">
                    <div class="content-crumb-bar" style="margin-bottom: 0;">
                        <a href="/admin.php?manage=<?php echo nt_e(urlencode($mId)); ?>#sec-content" class="content-crumb-link"><?php echo nt_e($managedBatch['title']); ?></a>
                        <span class="content-crumb-sep">&rsaquo;</span>
                        <?php if ($adminTrail === []): ?>
                            <span class="content-crumb-label"><?php echo nt_e($adminSubject['title']); ?> (Folders)</span>
                        <?php else: ?>
                            <a href="<?php echo nt_e(nt_admin_folder_url($mId, $sId)); ?>" class="content-crumb-link"><?php echo nt_e($adminSubject['title']); ?></a>
                            <?php
                            $runPath = [];
                            foreach ($adminTrail as $idx => $crumbFld):
                                $runPath[] = $crumbFld['id'];
                                $isLast = $idx === count($adminTrail) - 1;
                                ?>
                                <span class="content-crumb-sep">&rsaquo;</span>
                                <?php if ($isLast): ?>
                                    <span class="content-crumb-label"><?php echo nt_e($crumbFld['title']); ?></span>
                                <?php else: ?>
                                    <a href="<?php echo nt_e(nt_admin_folder_url($mId, $sId, $runPath)); ?>" class="content-crumb-link"><?php echo nt_e($crumbFld['title']); ?></a>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Folders at current level -->
                <section class="panel-card">
                    <h2 class="panel-title">
                        <?php echo $adminFolder !== null ? 'Subfolders inside ' . nt_e($adminFolder['title']) : 'Folders inside ' . nt_e($adminSubject['title']); ?>
                        (<?php echo count($childFolders); ?>)
                    </h2>
                    <p class="panel-subtitle">Open any folder to manage its subfolders, PDFs, or lecture .m3u8 links.</p>

                    <form method="post" action="<?php echo nt_e(nt_admin_folder_url($mId, $sId, $adminPathIds)); ?>" class="admin-item" style="margin-bottom: 14px;">
                        <input type="hidden" name="action" value="add_subject_folder">
                        <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                        <input type="hidden" name="manage_id" value="<?php echo nt_e($mId); ?>">
                        <input type="hidden" name="sub_id" value="<?php echo nt_e($sId); ?>">
                        <input type="hidden" name="parent_path" value="<?php echo nt_e($currentPathStr); ?>">
                        <div class="admin-edit-grid" style="grid-template-columns: 2fr 70px 70px 70px auto;">
                            <input type="text" name="folder_title" class="form-control" placeholder="New folder name" required>
                            <input type="number" name="pdfs" class="form-control" value="0" min="0" title="PDFs" placeholder="PDFs">
                            <input type="number" name="videos" class="form-control" value="0" min="0" title="Videos" placeholder="Videos">
                            <input type="number" name="tests" class="form-control" value="0" min="0" title="Tests" placeholder="Tests">
                            <button type="submit" class="btn btn-primary btn-sm">Add Folder</button>
                        </div>
                    </form>

                    <?php if ($childFolders !== []): ?>
                        <div class="admin-list">
                            <?php foreach ($childFolders as $fld): ?>
                                <?php
                                $childPathIds = array_merge($adminPathIds, [$fld['id']]);
                                $childPathStr = implode(',', $childPathIds);
                                ?>
                                <div class="admin-item">
                                    <div class="admin-item-row">
                                        <div class="admin-item-meta">
                                            <div class="admin-item-title" style="margin-top:0;"><?php echo nt_e($fld['title']); ?></div>
                                            <div class="subject-counts">
                                                PDFs: <?php echo (int) $fld['pdfs']; ?>, Videos: <?php echo (int) $fld['videos']; ?>, Tests: <?php echo (int) $fld['tests']; ?>
                                                <?php if ($fld['folders'] !== []): ?>
                                                    &middot; <?php echo count($fld['folders']); ?> subfolder(s)
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="admin-item-actions">
                                            <a href="<?php echo nt_e(nt_admin_folder_url($mId, $sId, $childPathIds)); ?>" class="btn btn-primary btn-sm">Open Folder</a>
                                            <form method="post" action="<?php echo nt_e(nt_admin_folder_url($mId, $sId, $adminPathIds)); ?>" style="margin:0;">
                                                <input type="hidden" name="action" value="delete_subject_folder">
                                                <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                                                <input type="hidden" name="manage_id" value="<?php echo nt_e($mId); ?>">
                                                <input type="hidden" name="sub_id" value="<?php echo nt_e($sId); ?>">
                                                <input type="hidden" name="folder_path" value="<?php echo nt_e($childPathStr); ?>">
                                                <input type="hidden" name="return_path" value="<?php echo nt_e($currentPathStr); ?>">
                                                <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <?php if ($adminFolder !== null): ?>
                    <?php $folderItems = $adminFolder['items']; ?>
                    <section class="panel-card">
                        <?php if ($isLectureFolder): ?>
                            <h2 class="panel-title">Lectures &amp; .m3u8 Video Links (<?php echo count($folderItems); ?>)</h2>
                            <p class="panel-subtitle">Add lectures with thumbnail and <strong>.m3u8</strong> stream link, or update .m3u8 links on existing lectures.</p>

                            <form method="post" action="<?php echo nt_e(nt_admin_folder_url($mId, $sId, $adminPathIds)); ?>" enctype="multipart/form-data" class="admin-item" style="margin-bottom: 14px;">
                                <input type="hidden" name="action" value="add_folder_item">
                                <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                                <input type="hidden" name="manage_id" value="<?php echo nt_e($mId); ?>">
                                <input type="hidden" name="sub_id" value="<?php echo nt_e($sId); ?>">
                                <input type="hidden" name="folder_path" value="<?php echo nt_e($currentPathStr); ?>">
                                <div class="admin-edit-grid">
                                    <div class="form-group">
                                        <label class="form-label">Lecture Title</label>
                                        <input type="text" name="item_title" class="form-control" placeholder="e.g. Chemical Reaction L4" required>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Duration / Badge</label>
                                        <input type="text" name="item_badge" class="form-control" placeholder="Video or 1:30:00">
                                    </div>
                                </div>
                                <div class="admin-edit-grid">
                                    <div class="form-group">
                                        <label class="form-label">Thumbnail URL (optional)</label>
                                        <input type="text" name="item_image" class="form-control" placeholder="https://...">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Or Upload Thumbnail</label>
                                        <input type="file" name="item_thumb_file" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif">
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">M3U8 Stream Link (.m3u8)</label>
                                    <input type="url" name="item_url" class="form-control" placeholder="https://.../playlist.m3u8">
                                </div>
                                <button type="submit" class="btn btn-primary btn-sm">Add Lecture</button>
                            </form>

                            <details style="margin-bottom: 16px;">
                                <summary style="cursor:pointer; font-size:13px; font-weight:600; color:var(--green);">
                                    Or bulk paste lines (Title | Video or Duration | Thumbnail URL | Optional .m3u8 URL)
                                </summary>
                                <form method="post" action="<?php echo nt_e(nt_admin_folder_url($mId, $sId, $adminPathIds)); ?>" style="margin-top: 10px;">
                                    <input type="hidden" name="action" value="add_folder_items_lines">
                                    <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                                    <input type="hidden" name="manage_id" value="<?php echo nt_e($mId); ?>">
                                    <input type="hidden" name="sub_id" value="<?php echo nt_e($sId); ?>">
                                    <input type="hidden" name="folder_path" value="<?php echo nt_e($currentPathStr); ?>">
                                    <textarea name="item_lines" class="form-control form-textarea" placeholder="Title | Video | https://thumb.png | https://stream.m3u8" required></textarea>
                                    <div class="admin-toolbar" style="margin-top: 8px;">
                                        <select name="position" class="form-control" style="max-width: 170px;">
                                            <option value="top" selected>Add to top</option>
                                            <option value="bottom">Add to bottom</option>
                                        </select>
                                        <button type="submit" class="btn btn-primary btn-sm">Add Lecture Line(s)</button>
                                    </div>
                                </form>
                            </details>
                        <?php else: ?>
                            <h2 class="panel-title">PDF Upload &amp; Resource Links (<?php echo count($folderItems); ?>)</h2>
                            <p class="panel-subtitle">Upload a PDF file from your device or paste a PDF / Test URL for <strong><?php echo nt_e($adminFolder['title']); ?></strong>.</p>

                            <form method="post" action="<?php echo nt_e(nt_admin_folder_url($mId, $sId, $adminPathIds)); ?>" enctype="multipart/form-data" class="admin-item" style="margin-bottom: 16px;">
                                <input type="hidden" name="action" value="add_folder_item">
                                <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                                <input type="hidden" name="manage_id" value="<?php echo nt_e($mId); ?>">
                                <input type="hidden" name="sub_id" value="<?php echo nt_e($sId); ?>">
                                <input type="hidden" name="folder_path" value="<?php echo nt_e($currentPathStr); ?>">
                                <div class="admin-edit-grid">
                                    <div class="form-group">
                                        <label class="form-label">Title</label>
                                        <input type="text" name="item_title" class="form-control" placeholder="e.g. Chapter 1 Notes" required>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Type</label>
                                        <select name="item_type" class="form-control">
                                            <option value="pdf" <?php echo stripos($adminFolder['title'], 'test') === false ? 'selected' : ''; ?>>PDF</option>
                                            <option value="test" <?php echo stripos($adminFolder['title'], 'test') !== false ? 'selected' : ''; ?>>Test</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="admin-edit-grid">
                                    <div class="form-group">
                                        <label class="form-label">Upload PDF File</label>
                                        <input type="file" name="item_pdf_file" class="form-control" accept="application/pdf,.pdf">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Or PDF / Resource URL</label>
                                        <input type="url" name="item_url" class="form-control" placeholder="https://.../notes.pdf">
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-primary btn-sm">Add PDF / Resource</button>
                            </form>
                        <?php endif; ?>

                        <?php if ($folderItems === []): ?>
                            <p style="margin:0; color:var(--text-muted); font-size:14px;">No items in this folder yet.</p>
                        <?php else: ?>
                            <div class="admin-list">
                                <?php foreach ($folderItems as $fItem): ?>
                                    <?php $fItemId = $fItem['id']; ?>
                                    <div class="admin-item">
                                        <div class="admin-item-row">
                                            <?php if ($fItem['image'] !== ''): ?>
                                                <img src="<?php echo nt_e($fItem['image']); ?>" alt="" class="admin-item-thumb" style="width:92px;">
                                            <?php endif; ?>
                                            <div class="admin-item-meta">
                                                <span class="resource-badge resource-badge-<?php echo nt_e($fItem['type']); ?>"><?php echo nt_e($fItem['badge']); ?></span>
                                                <div class="admin-item-title"><?php echo nt_e($fItem['title']); ?></div>
                                                <div class="admin-item-url">
                                                    <?php echo $fItem['url'] !== '' ? nt_e($fItem['url']) : ($isLectureFolder ? 'No .m3u8 link yet' : 'No PDF link/file yet'); ?>
                                                </div>
                                            </div>
                                            <div class="admin-item-actions">
                                                <button type="button" class="btn btn-secondary btn-sm js-edit-toggle" data-target="item-edit-<?php echo nt_e($fItemId); ?>">
                                                    <?php echo $isLectureFolder ? 'Set / Edit M3U8' : 'Edit / Upload PDF'; ?>
                                                </button>
                                                <form method="post" action="<?php echo nt_e(nt_admin_folder_url($mId, $sId, $adminPathIds)); ?>" style="margin:0;">
                                                    <input type="hidden" name="action" value="delete_folder_item">
                                                    <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                                                    <input type="hidden" name="manage_id" value="<?php echo nt_e($mId); ?>">
                                                    <input type="hidden" name="sub_id" value="<?php echo nt_e($sId); ?>">
                                                    <input type="hidden" name="folder_path" value="<?php echo nt_e($currentPathStr); ?>">
                                                    <input type="hidden" name="item_id" value="<?php echo nt_e($fItemId); ?>">
                                                    <button type="submit" class="btn btn-danger btn-sm">Remove</button>
                                                </form>
                                            </div>
                                        </div>

                                        <form method="post" action="<?php echo nt_e(nt_admin_folder_url($mId, $sId, $adminPathIds)); ?>" enctype="multipart/form-data" class="admin-edit-form" id="item-edit-<?php echo nt_e($fItemId); ?>">
                                            <input type="hidden" name="action" value="update_folder_item">
                                            <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                                            <input type="hidden" name="manage_id" value="<?php echo nt_e($mId); ?>">
                                            <input type="hidden" name="sub_id" value="<?php echo nt_e($sId); ?>">
                                            <input type="hidden" name="folder_path" value="<?php echo nt_e($currentPathStr); ?>">
                                            <input type="hidden" name="item_id" value="<?php echo nt_e($fItemId); ?>">
                                            <div class="admin-edit-grid">
                                                <div class="form-group">
                                                    <label class="form-label">Title</label>
                                                    <input type="text" name="item_title" class="form-control" value="<?php echo nt_e($fItem['title']); ?>" required>
                                                </div>
                                                <div class="form-group">
                                                    <label class="form-label">Badge / Label</label>
                                                    <input type="text" name="item_badge" class="form-control" value="<?php echo nt_e($fItem['badge']); ?>">
                                                </div>
                                            </div>
                                            <?php if ($isLectureFolder): ?>
                                                <div class="form-group">
                                                    <label class="form-label">M3U8 Stream Link (.m3u8)</label>
                                                    <input type="text" name="item_url" class="form-control" value="<?php echo nt_e($fItem['url']); ?>" placeholder="https://.../playlist.m3u8">
                                                </div>
                                            <?php else: ?>
                                                <div class="admin-edit-grid">
                                                    <div class="form-group">
                                                        <label class="form-label">PDF / Resource URL</label>
                                                        <input type="text" name="item_url" class="form-control" value="<?php echo nt_e($fItem['url']); ?>" placeholder="https://.../notes.pdf">
                                                    </div>
                                                    <div class="form-group">
                                                        <label class="form-label">Or Upload New PDF File</label>
                                                        <input type="file" name="item_pdf_file" class="form-control" accept="application/pdf,.pdf">
                                                    </div>
                                                </div>
                                            <?php endif; ?>
                                            <div style="display:flex; gap:8px;">
                                                <button type="submit" class="btn btn-primary btn-sm">Save</button>
                                                <button type="button" class="btn btn-secondary btn-sm js-edit-cancel">Cancel</button>
                                            </div>
                                        </form>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>

            <?php elseif ($managedBatch !== null): ?>
                <?php
                $mId = $managedBatch['id'];
                $overview = $managedBatch['overview'];
                $pointsText = implode("\n", $overview['points']);
                $timetable = $managedBatch['timetable'];
                $subjects = $managedBatch['subjects'];
                $liveList = $managedBatch['live'];
                ?>
                <div class="admin-toolbar" style="margin-bottom: 16px;">
                    <a href="/admin.php" class="btn btn-secondary btn-sm">&larr; Back to All Batches</a>
                    <div style="font-size: 14px; font-weight: 700; color: var(--text);">
                        Managing Screens: <?php echo nt_e($managedBatch['title']); ?>
                    </div>
                </div>

                <!-- 1. Overview Screen -->
                <section class="panel-card" id="sec-overview">
                    <h2 class="panel-title">1. Overview Screen</h2>
                    <p class="panel-subtitle">Customize the batch header, Enrolled badge, notice text, and numbered rules.</p>
                    <form method="post" action="/admin.php?manage=<?php echo nt_e(urlencode($mId)); ?>">
                        <input type="hidden" name="action" value="save_overview">
                        <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                        <input type="hidden" name="manage_id" value="<?php echo nt_e($mId); ?>">

                        <div class="admin-edit-grid">
                            <div class="form-group">
                                <label class="form-label">Course Detail Title</label>
                                <input type="text" name="detail_title" class="form-control" value="<?php echo nt_e($managedBatch['detail_title']); ?>" required>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Badge Label</label>
                                <input type="text" name="enrolled_label" class="form-control" value="<?php echo nt_e($managedBatch['enrolled_label']); ?>" required>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Top Bold Notice</label>
                            <textarea name="notice" class="form-control" rows="3"><?php echo nt_e($overview['notice']); ?></textarea>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Overview Points (one point per line)</label>
                            <textarea name="points" class="form-control" rows="8"><?php echo nt_e($pointsText); ?></textarea>
                        </div>

                        <div class="admin-edit-grid">
                            <div class="form-group">
                                <label class="form-label">Overview Brand Line</label>
                                <input type="text" name="footer_brand" class="form-control" value="<?php echo nt_e($overview['footer_brand']); ?>">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Overview Copyright Line</label>
                                <input type="text" name="footer_copyright" class="form-control" value="<?php echo nt_e($overview['footer_copyright']); ?>">
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary">Save Overview</button>
                    </form>
                </section>

                <!-- 2. Time Table Screen -->
                <section class="panel-card" id="sec-timetable">
                    <h2 class="panel-title">2. Time Table &amp; Planner Images (<?php echo count($timetable); ?>)</h2>
                    <p class="panel-subtitle">Upload one or more Time Table / Weekly Planner images from your device (or paste an image URL).</p>

                    <form method="post" action="/admin.php?manage=<?php echo nt_e(urlencode($mId)); ?>" enctype="multipart/form-data" style="margin-bottom: 18px;">
                        <input type="hidden" name="action" value="add_timetable">
                        <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                        <input type="hidden" name="manage_id" value="<?php echo nt_e($mId); ?>">

                        <div class="admin-edit-grid">
                            <div class="form-group">
                                <label class="form-label">Image Label</label>
                                <input type="text" name="tt_title" class="form-control" placeholder="Time Table / Weekly Planner">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Upload Image(s)</label>
                                <input type="file" name="timetable_files[]" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif" multiple>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Or Image URL (optional)</label>
                            <input type="url" name="tt_image_url" class="form-control" placeholder="https://...">
                        </div>
                        <button type="submit" class="btn btn-primary">Upload / Add to Time Table</button>
                    </form>

                    <?php if ($timetable !== []): ?>
                        <div class="admin-list">
                            <?php foreach ($timetable as $ttIdx => $tt): ?>
                                <div class="admin-item">
                                    <div class="admin-item-row">
                                        <img src="<?php echo nt_e($tt['image']); ?>" alt="<?php echo nt_e($tt['title']); ?>" class="admin-item-thumb" style="width: 82px; aspect-ratio: 1 / 1;">
                                        <div class="admin-item-meta">
                                            <div class="admin-item-title"><?php echo nt_e($tt['title']); ?></div>
                                            <div class="admin-item-url"><?php echo nt_e($tt['image']); ?></div>
                                        </div>
                                        <div class="admin-item-actions">
                                            <form method="post" action="/admin.php?manage=<?php echo nt_e(urlencode($mId)); ?>" style="margin:0;">
                                                <input type="hidden" name="action" value="move_timetable">
                                                <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                                                <input type="hidden" name="manage_id" value="<?php echo nt_e($mId); ?>">
                                                <input type="hidden" name="tt_id" value="<?php echo nt_e($tt['id']); ?>">
                                                <input type="hidden" name="direction" value="up">
                                                <button type="submit" class="btn btn-secondary btn-sm" <?php echo $ttIdx === 0 ? 'disabled' : ''; ?>>&uarr;</button>
                                            </form>
                                            <form method="post" action="/admin.php?manage=<?php echo nt_e(urlencode($mId)); ?>" style="margin:0;">
                                                <input type="hidden" name="action" value="move_timetable">
                                                <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                                                <input type="hidden" name="manage_id" value="<?php echo nt_e($mId); ?>">
                                                <input type="hidden" name="tt_id" value="<?php echo nt_e($tt['id']); ?>">
                                                <input type="hidden" name="direction" value="down">
                                                <button type="submit" class="btn btn-secondary btn-sm" <?php echo $ttIdx === count($timetable) - 1 ? 'disabled' : ''; ?>>&darr;</button>
                                            </form>
                                            <form method="post" action="/admin.php?manage=<?php echo nt_e(urlencode($mId)); ?>" style="margin:0;">
                                                <input type="hidden" name="action" value="delete_timetable">
                                                <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                                                <input type="hidden" name="manage_id" value="<?php echo nt_e($mId); ?>">
                                                <input type="hidden" name="tt_id" value="<?php echo nt_e($tt['id']); ?>">
                                                <button type="submit" class="btn btn-danger btn-sm">Remove</button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <!-- 3. Content Screen (Subjects) -->
                <section class="panel-card" id="sec-content">
                    <h2 class="panel-title">3. Content Screen — Subjects (<?php echo count($subjects); ?>)</h2>
                    <p class="panel-subtitle">Manage subjects, upload custom subject icon images, and add PDFs, Videos, or Tests.</p>

                    <form method="post" action="/admin.php?manage=<?php echo nt_e(urlencode($mId)); ?>" enctype="multipart/form-data" class="admin-item" style="margin-bottom: 16px;">
                        <input type="hidden" name="action" value="add_subject">
                        <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                        <input type="hidden" name="manage_id" value="<?php echo nt_e($mId); ?>">
                        <div class="admin-edit-grid">
                            <div class="form-group">
                                <label class="form-label">New Subject Name</label>
                                <input type="text" name="sub_title" class="form-control" placeholder="e.g. Sanskrit" required>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Upload Subject Icon (optional)</label>
                                <input type="file" name="sub_icon_file" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif">
                            </div>
                        </div>
                        <div class="admin-edit-grid" style="grid-template-columns: repeat(auto-fit, minmax(110px, 1fr));">
                            <div class="form-group">
                                <label class="form-label">Icon URL (optional)</label>
                                <input type="text" name="sub_icon_url" class="form-control" placeholder="/assets/img/subjects/maths.svg">
                            </div>
                            <div class="form-group">
                                <label class="form-label">PDFs</label>
                                <input type="number" name="pdfs" class="form-control" value="0" min="0">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Videos</label>
                                <input type="number" name="videos" class="form-control" value="0" min="0">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Tests</label>
                                <input type="number" name="tests" class="form-control" value="0" min="0">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm">Add Subject</button>
                    </form>

                    <?php if ($subjects !== []): ?>
                        <div class="admin-list">
                            <?php foreach ($subjects as $sub): ?>
                                <?php $subId = $sub['id']; ?>
                                <article class="admin-item">
                                    <div class="admin-item-row">
                                        <img src="<?php echo nt_e($sub['icon']); ?>" alt="<?php echo nt_e($sub['title']); ?>" class="subject-icon" style="width:52px; height:52px;">
                                        <div class="admin-item-meta">
                                            <div class="admin-item-title"><?php echo nt_e($sub['title']); ?></div>
                                            <div class="subject-counts">PDFs: <?php echo (int) $sub['pdfs']; ?>, Videos: <?php echo (int) $sub['videos']; ?>, Tests: <?php echo (int) $sub['tests']; ?></div>
                                        </div>
                                        <div class="admin-item-actions">
                                            <a href="<?php echo nt_e(nt_admin_folder_url($mId, $subId)); ?>" class="btn btn-primary btn-sm">Manage Folders</a>
                                            <button type="button" class="btn btn-secondary btn-sm js-edit-toggle" data-target="sub-edit-<?php echo nt_e($subId); ?>">Edit Subject</button>
                                            <form method="post" action="/admin.php?manage=<?php echo nt_e(urlencode($mId)); ?>" style="margin:0;">
                                                <input type="hidden" name="action" value="delete_subject">
                                                <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                                                <input type="hidden" name="manage_id" value="<?php echo nt_e($mId); ?>">
                                                <input type="hidden" name="sub_id" value="<?php echo nt_e($subId); ?>">
                                                <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                            </form>
                                        </div>
                                    </div>

                                    <div class="admin-edit-form" id="sub-edit-<?php echo nt_e($subId); ?>">
                                        <form method="post" action="/admin.php?manage=<?php echo nt_e(urlencode($mId)); ?>" enctype="multipart/form-data">
                                            <input type="hidden" name="action" value="update_subject">
                                            <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                                            <input type="hidden" name="manage_id" value="<?php echo nt_e($mId); ?>">
                                            <input type="hidden" name="sub_id" value="<?php echo nt_e($subId); ?>">
                                            <div class="admin-edit-grid">
                                                <div class="form-group">
                                                    <label class="form-label">Subject Name</label>
                                                    <input type="text" name="sub_title" class="form-control" value="<?php echo nt_e($sub['title']); ?>" required>
                                                </div>
                                                <div class="form-group">
                                                    <label class="form-label">Upload New Icon (optional)</label>
                                                    <input type="file" name="sub_icon_file" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif">
                                                </div>
                                            </div>
                                            <div class="admin-edit-grid" style="grid-template-columns: repeat(auto-fit, minmax(110px, 1fr));">
                                                <div class="form-group">
                                                    <label class="form-label">Icon URL</label>
                                                    <input type="text" name="sub_icon_url" class="form-control" value="<?php echo nt_e($sub['icon']); ?>">
                                                </div>
                                                <div class="form-group">
                                                    <label class="form-label">PDFs</label>
                                                    <input type="number" name="pdfs" class="form-control" value="<?php echo (int) $sub['pdfs']; ?>" min="0">
                                                </div>
                                                <div class="form-group">
                                                    <label class="form-label">Videos</label>
                                                    <input type="number" name="videos" class="form-control" value="<?php echo (int) $sub['videos']; ?>" min="0">
                                                </div>
                                                <div class="form-group">
                                                    <label class="form-label">Tests</label>
                                                    <input type="number" name="tests" class="form-control" value="<?php echo (int) $sub['tests']; ?>" min="0">
                                                </div>
                                            </div>
                                            <button type="submit" class="btn btn-primary btn-sm">Update Subject</button>
                                        </form>

                                        <?php if ($sub['folders'] === []): ?>
                                            <form method="post" action="/admin.php?manage=<?php echo nt_e(urlencode($mId)); ?>" enctype="multipart/form-data" style="margin-top: 14px; padding-top: 12px; border-top: 1px dashed var(--border);">
                                                <input type="hidden" name="action" value="add_subject_item">
                                                <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                                                <input type="hidden" name="manage_id" value="<?php echo nt_e($mId); ?>">
                                                <input type="hidden" name="sub_id" value="<?php echo nt_e($subId); ?>">
                                                <div class="form-label">Upload PDF or Add Direct Link</div>
                                                <div class="admin-edit-grid" style="grid-template-columns: 110px 1fr;">
                                                    <select name="item_type" class="form-control">
                                                        <option value="pdf">PDF</option>
                                                        <option value="video">Video</option>
                                                        <option value="test">Test</option>
                                                    </select>
                                                    <input type="text" name="item_title" class="form-control" placeholder="Resource title" required>
                                                </div>
                                                <div class="admin-edit-grid" style="margin-top: 8px;">
                                                    <input type="file" name="item_pdf_file" class="form-control" accept="application/pdf,.pdf">
                                                    <input type="text" name="item_url" class="form-control" placeholder="Or PDF / M3U8 / Link URL">
                                                </div>
                                                <button type="submit" class="btn btn-secondary btn-sm" style="margin-top: 8px;">Add Resource</button>
                                            </form>

                                            <?php if ($sub['items'] !== []): ?>
                                                <div style="margin-top: 10px; display: flex; flex-direction: column; gap: 6px;">
                                                    <?php foreach ($sub['items'] as $res): ?>
                                                        <div class="resource-row" style="padding: 8px 10px;">
                                                            <div class="resource-meta">
                                                                <span class="resource-badge resource-badge-<?php echo nt_e($res['type']); ?>"><?php echo nt_e(strtoupper($res['type'])); ?></span>
                                                                <span class="resource-title" style="font-size: 13px;"><?php echo nt_e($res['title']); ?></span>
                                                            </div>
                                                            <form method="post" action="/admin.php?manage=<?php echo nt_e(urlencode($mId)); ?>" style="margin:0;">
                                                                <input type="hidden" name="action" value="delete_subject_item">
                                                                <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                                                                <input type="hidden" name="manage_id" value="<?php echo nt_e($mId); ?>">
                                                                <input type="hidden" name="sub_id" value="<?php echo nt_e($subId); ?>">
                                                                <input type="hidden" name="item_id" value="<?php echo nt_e($res['id']); ?>">
                                                                <button type="submit" class="btn btn-danger btn-sm">Remove</button>
                                                            </form>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <!-- 4. Live Screen -->
                <?php
                $folderOptions = nt_collect_batch_folder_options($managedBatch);
                $folderLabelMap = [];
                foreach ($folderOptions as $opt) {
                    $folderLabelMap[$opt['value']] = $opt['label'];
                }
                ?>
                <section class="panel-card" id="sec-live">
                    <h2 class="panel-title">4. Live Screen (<?php echo count($liveList); ?>)</h2>
                    <p class="panel-subtitle">
                        Paste one live class per line using: <strong>Title | Date Info | Time | Thumbnail URL</strong> (optional 5th part: <strong>| Stream URL</strong>)
                    </p>
                    <code class="format-chip">DOUBT SOLVING CLASS | 🗓 Started: 10 Dec 2026 | 5:10 PM | https://dylnd2lqy6eys.cloudfront.net/1770981347/admin_v2/content/thumbnail/1601117_148_Screenshot%202026-12-10%20155056.png</code>

                    <form method="post" action="/admin.php?manage=<?php echo nt_e(urlencode($mId)); ?>" style="margin-bottom: 14px;">
                        <input type="hidden" name="action" value="add_live_lines">
                        <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                        <input type="hidden" name="manage_id" value="<?php echo nt_e($mId); ?>">
                        <div class="form-group">
                            <label class="form-label" for="liveLines">Live Class Line(s)</label>
                            <textarea
                                id="liveLines"
                                name="live_lines"
                                class="form-control form-textarea"
                                placeholder="DOUBT SOLVING CLASS | 🗓 Started: 10 Dec 2026 | 5:10 PM | https://...&#10;LIGHT L1 | 🗓 Start On: 10 Dec 2026 | 8:30 PM | https://..."
                                required
                            ><?php echo nt_e($draftLiveLines); ?></textarea>
                        </div>
                        <div class="admin-toolbar">
                            <div class="form-group" style="margin-bottom:0; min-width: 150px;">
                                <select name="position" class="form-control" aria-label="Insert position">
                                    <option value="top">Add to top</option>
                                    <option value="bottom">Add to bottom</option>
                                </select>
                            </div>
                            <div class="form-group" style="margin-bottom:0; flex: 1; min-width: 210px;">
                                <select name="target_folder" class="form-control" aria-label="Destination folder after complete">
                                    <option value="">Folder after complete (optional)</option>
                                    <?php foreach ($folderOptions as $opt): ?>
                                        <option value="<?php echo nt_e($opt['value']); ?>"><?php echo nt_e($opt['label']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-primary">Add Live Class(es)</button>
                        </div>
                    </form>

                    <div id="liveSessionPreviewBox" class="live-preview-box" aria-live="polite" style="margin-bottom: 14px;"></div>

                    <details style="margin-bottom: 16px; border-top: 1px solid var(--border); padding-top: 12px;">
                        <summary style="cursor: pointer; font-size: 13.5px; font-weight: 600; color: var(--green);">
                            Or add a single live class with thumbnail file upload
                        </summary>
                        <form method="post" action="/admin.php?manage=<?php echo nt_e(urlencode($mId)); ?>" enctype="multipart/form-data" class="admin-item" style="margin-top: 12px;">
                            <input type="hidden" name="action" value="add_live">
                            <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                            <input type="hidden" name="manage_id" value="<?php echo nt_e($mId); ?>">
                            <div class="admin-edit-grid">
                                <div class="form-group">
                                    <label class="form-label">Class Title</label>
                                    <input type="text" name="live_title" class="form-control" placeholder="e.g. LIGHT L1" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Status</label>
                                    <select name="live_status" class="form-control">
                                        <option value="upcoming">Upcoming</option>
                                        <option value="live">LIVE NOW</option>
                                    </select>
                                </div>
                            </div>
                            <div class="admin-edit-grid">
                                <div class="form-group">
                                    <label class="form-label">Date Info</label>
                                    <input type="text" name="live_date" class="form-control" placeholder="🗓 Start On: 10 Dec 2026">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Time</label>
                                    <input type="text" name="live_time" class="form-control" placeholder="8:30 PM">
                                </div>
                            </div>
                            <div class="admin-edit-grid">
                                <div class="form-group">
                                    <label class="form-label">Upload Thumbnail (optional)</label>
                                    <input type="file" name="live_thumb_file" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Or Thumbnail URL</label>
                                    <input type="text" name="live_image" class="form-control" placeholder="https://...">
                                </div>
                            </div>
                            <div class="admin-edit-grid">
                                <div class="form-group">
                                    <label class="form-label">Stream / Join URL (optional)</label>
                                    <input type="text" name="live_url" class="form-control" placeholder="https://...">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Move to Subject Folder After Complete (optional)</label>
                                    <select name="target_folder" class="form-control">
                                        <option value="">Select folder later...</option>
                                        <?php foreach ($folderOptions as $opt): ?>
                                            <option value="<?php echo nt_e($opt['value']); ?>"><?php echo nt_e($opt['label']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm">Add Live Session</button>
                        </form>
                    </details>

                    <?php if ($liveList !== []): ?>
                        <div class="admin-list">
                            <?php foreach ($liveList as $session): ?>
                                <?php
                                $liveId = $session['id'];
                                $savedTarget = (string) ($session['target_folder'] ?? '');
                                $targetLabel = $savedTarget !== '' && isset($folderLabelMap[$savedTarget]) ? $folderLabelMap[$savedTarget] : '';
                                $metaLine = $session['date_label'] !== '' || $session['time_label'] !== ''
                                    ? trim($session['date_label'] . ($session['date_label'] !== '' && $session['time_label'] !== '' ? ' · ' : '') . $session['time_label'])
                                    : trim($session['subject'] . ' · ' . $session['schedule'], ' ·');
                                ?>
                                <div class="admin-item">
                                    <div class="admin-item-row">
                                        <?php if ($session['image'] !== ''): ?>
                                            <img src="<?php echo nt_e($session['image']); ?>" alt="<?php echo nt_e($session['title']); ?>" class="admin-item-thumb" loading="lazy">
                                        <?php endif; ?>
                                        <div class="admin-item-meta">
                                            <span class="live-badge <?php echo $session['status'] === 'live' ? 'is-live' : 'is-upcoming'; ?>">
                                                <?php echo $session['status'] === 'live' ? '● LIVE NOW' : 'Upcoming'; ?>
                                            </span>
                                            <?php if ($targetLabel !== ''): ?>
                                                <span class="resource-badge" style="margin-left:6px; background:rgba(16,185,129,0.12); color:var(--green);">
                                                    Folder: <?php echo nt_e($targetLabel); ?>
                                                </span>
                                            <?php endif; ?>
                                            <div class="admin-item-title" style="margin-top:6px;"><?php echo nt_e($session['title']); ?></div>
                                            <div class="admin-item-url">
                                                <?php echo nt_e($metaLine); ?>
                                                <?php if ($session['url'] !== ''): ?>
                                                    &middot; <?php echo nt_e($session['url']); ?>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="admin-item-actions">
                                            <button type="button" class="btn btn-primary btn-sm js-edit-toggle" data-target="live-complete-<?php echo nt_e($liveId); ?>">Complete &amp; Move</button>
                                            <button type="button" class="btn btn-secondary btn-sm js-edit-toggle" data-target="live-edit-<?php echo nt_e($liveId); ?>">Edit</button>
                                            <form method="post" action="/admin.php?manage=<?php echo nt_e(urlencode($mId)); ?>" style="margin:0;">
                                                <input type="hidden" name="action" value="toggle_live">
                                                <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                                                <input type="hidden" name="manage_id" value="<?php echo nt_e($mId); ?>">
                                                <input type="hidden" name="live_id" value="<?php echo nt_e($liveId); ?>">
                                                <button type="submit" class="btn btn-secondary btn-sm">Toggle Live</button>
                                            </form>
                                            <form method="post" action="/admin.php?manage=<?php echo nt_e(urlencode($mId)); ?>" style="margin:0;">
                                                <input type="hidden" name="action" value="delete_live">
                                                <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                                                <input type="hidden" name="manage_id" value="<?php echo nt_e($mId); ?>">
                                                <input type="hidden" name="live_id" value="<?php echo nt_e($liveId); ?>">
                                                <button type="submit" class="btn btn-danger btn-sm">Remove</button>
                                            </form>
                                        </div>
                                    </div>

                                    <form method="post" action="/admin.php?manage=<?php echo nt_e(urlencode($mId)); ?>" class="admin-edit-form" id="live-complete-<?php echo nt_e($liveId); ?>">
                                        <input type="hidden" name="action" value="complete_live">
                                        <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                                        <input type="hidden" name="manage_id" value="<?php echo nt_e($mId); ?>">
                                        <input type="hidden" name="live_id" value="<?php echo nt_e($liveId); ?>">
                                        <div class="admin-edit-grid">
                                            <div class="form-group">
                                                <label class="form-label">Move into Subject / Folder</label>
                                                <select name="target_folder" class="form-control" required>
                                                    <option value="">Choose destination folder...</option>
                                                    <?php foreach ($folderOptions as $opt): ?>
                                                        <option value="<?php echo nt_e($opt['value']); ?>" <?php echo $savedTarget === $opt['value'] ? 'selected' : ''; ?>>
                                                            <?php echo nt_e($opt['label']); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="form-group">
                                                <label class="form-label">Recording URL (.m3u8 or YouTube)</label>
                                                <input type="text" name="live_url" class="form-control" value="<?php echo nt_e($session['url']); ?>" placeholder="https://.../playlist.m3u8">
                                            </div>
                                        </div>
                                        <div class="admin-edit-grid">
                                            <div class="form-group">
                                                <label class="form-label">Badge / Duration Label</label>
                                                <input type="text" name="live_badge" class="form-control" value="Video" placeholder="Video or 1:30:00">
                                            </div>
                                            <div class="form-group">
                                                <label class="form-label">Insert Position in Folder</label>
                                                <select name="position" class="form-control">
                                                    <option value="top">Add to top (latest)</option>
                                                    <option value="bottom">Add to bottom</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div style="display:flex; gap:8px; flex-wrap:wrap;">
                                            <button type="submit" class="btn btn-primary btn-sm">Complete &amp; Move to Folder</button>
                                            <button type="button" class="btn btn-secondary btn-sm js-edit-cancel">Cancel</button>
                                        </div>
                                    </form>

                                    <form method="post" action="/admin.php?manage=<?php echo nt_e(urlencode($mId)); ?>" class="admin-edit-form" id="live-edit-<?php echo nt_e($liveId); ?>">
                                        <input type="hidden" name="action" value="update_live">
                                        <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                                        <input type="hidden" name="manage_id" value="<?php echo nt_e($mId); ?>">
                                        <input type="hidden" name="live_id" value="<?php echo nt_e($liveId); ?>">
                                        <div class="admin-edit-grid">
                                            <div class="form-group">
                                                <label class="form-label">Class Title</label>
                                                <input type="text" name="live_title" class="form-control" value="<?php echo nt_e($session['title']); ?>" required>
                                            </div>
                                            <div class="form-group">
                                                <label class="form-label">Stream / Join URL (.m3u8 or Link)</label>
                                                <input type="text" name="live_url" class="form-control" value="<?php echo nt_e($session['url']); ?>" placeholder="https://.../playlist.m3u8">
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label">Destination Folder After Complete (optional)</label>
                                            <select name="target_folder" class="form-control">
                                                <option value="">None selected</option>
                                                <?php foreach ($folderOptions as $opt): ?>
                                                    <option value="<?php echo nt_e($opt['value']); ?>" <?php echo $savedTarget === $opt['value'] ? 'selected' : ''; ?>>
                                                        <?php echo nt_e($opt['label']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div style="display:flex; gap:8px;">
                                            <button type="submit" class="btn btn-primary btn-sm">Save Changes</button>
                                            <button type="button" class="btn btn-secondary btn-sm js-edit-cancel">Cancel</button>
                                        </div>
                                    </form>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            <?php else: ?>
                <!-- Image Upload Helper -->
                <section class="panel-card">
                    <h1 class="panel-title">Upload Image</h1>
                    <p class="panel-subtitle">Upload any banner, timetable, or subject image from your device to get a local URL on NTabhay.cc.</p>

                    <form method="post" action="/admin.php" enctype="multipart/form-data" class="admin-toolbar">
                        <input type="hidden" name="action" value="upload_image">
                        <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                        <input type="file" name="upload_file" class="form-control" style="flex:1; min-width: 220px;" accept="image/jpeg,image/png,image/webp,image/gif" required>
                        <button type="submit" class="btn btn-secondary">Upload Image</button>
                    </form>

                    <?php if ($uploadedImageUrl !== ''): ?>
                        <div class="live-preview-box is-visible" style="margin-top: 12px;">
                            <div class="live-preview-label">Uploaded Image Ready</div>
                            <div style="display:flex; flex-wrap:wrap; align-items:center; gap: 12px;">
                                <img src="<?php echo nt_e($uploadedImageUrl); ?>" alt="Uploaded preview" class="admin-item-thumb">
                                <code style="font-size:12.5px; word-break:break-all;"><?php echo nt_e($uploadedImageUrl); ?></code>
                                <button type="button" class="btn btn-primary btn-sm" id="insertUploadedBtn" data-url="<?php echo nt_e($uploadedImageUrl); ?>">Insert into Batch Line</button>
                            </div>
                        </div>
                    <?php endif; ?>
                </section>

                <!-- Add Batches (Pipe Format + Direct Upload Option) -->
                <section class="panel-card">
                    <h2 class="panel-title">Add Batches</h2>
                    <p class="panel-subtitle">
                        Paste one batch per line using: <strong>Title | Tag | Image URL</strong>
                    </p>
                    <code class="format-chip">10TH ABHAY BATCH 2027 | Trending | https://dylnd2lqy6eys.cloudfront.net/1770981347/admin_v2/uploads/courses/thumbnail/7275359_125_abhay%2010th%20banner%20app%202026.png</code>

                    <form method="post" action="/admin.php">
                        <input type="hidden" name="action" value="add_batches">
                        <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                        <div class="form-group">
                            <label class="form-label" for="batchLines">Batch Line(s)</label>
                            <textarea
                                id="batchLines"
                                name="batch_lines"
                                class="form-control form-textarea"
                                placeholder="10TH ABHAY BATCH 2027 | Trending | https://example.com/banner.png"
                                required
                            ><?php echo nt_e($postState['draftBatchLines']); ?></textarea>
                        </div>

                        <div class="admin-toolbar">
                            <div class="form-group" style="margin-bottom:0; min-width: 180px;">
                                <select name="position" class="form-control" aria-label="Insert position">
                                    <option value="top">Add to top</option>
                                    <option value="bottom">Add to bottom</option>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-primary">Add Batch(es)</button>
                        </div>
                    </form>

                    <div id="livePreviewBox" class="live-preview-box" aria-live="polite"></div>

                    <details style="margin-top: 16px; border-top: 1px solid var(--border); padding-top: 14px;">
                        <summary style="cursor: pointer; font-size: 13.5px; font-weight: 600; color: var(--green);">
                            Or add a single batch with direct image file upload
                        </summary>
                        <form method="post" action="/admin.php" enctype="multipart/form-data" style="margin-top: 12px;">
                            <input type="hidden" name="action" value="add_batch_with_upload">
                            <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                            <div class="admin-edit-grid">
                                <div class="form-group">
                                    <label class="form-label">Batch Title</label>
                                    <input type="text" name="title" class="form-control" placeholder="10TH ABHAY BATCH 2027" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Tag</label>
                                    <input type="text" name="tag" class="form-control" placeholder="Trending" required>
                                </div>
                            </div>
                            <div class="admin-edit-grid">
                                <div class="form-group">
                                    <label class="form-label">Upload Banner Image</label>
                                    <input type="file" name="banner_file" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Insert Position</label>
                                    <select name="position" class="form-control">
                                        <option value="top">Add to top</option>
                                        <option value="bottom">Add to bottom</option>
                                    </select>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm">Create Batch</button>
                        </form>
                    </details>
                </section>

                <!-- Manage Batches -->
                <section class="panel-card">
                    <div class="admin-toolbar" style="margin-bottom: 14px;">
                        <div>
                            <h2 class="panel-title">Manage Batches (<?php echo count($batches); ?>)</h2>
                            <p class="panel-subtitle" style="margin-bottom:0;">Edit banner details, manage Overview/Time Table/Content/Live screens, reorder, or delete.</p>
                        </div>
                    </div>

                    <?php if ($batches === []): ?>
                        <p style="margin:0; color: var(--text-muted); font-size: 14px;">No batches saved yet. Add one above.</p>
                    <?php else: ?>
                        <div class="admin-list">
                            <?php foreach ($batches as $index => $batch): ?>
                                <?php
                                $id = $batch['id'];
                                $dotColor = nt_tag_color($batch['tag']);
                                $isFirst = $index === 0;
                                $isLast = $index === count($batches) - 1;
                                ?>
                                <article class="admin-item" data-batch-id="<?php echo nt_e($id); ?>">
                                    <div class="admin-item-row">
                                        <img
                                            class="admin-item-thumb"
                                            src="<?php echo nt_e($batch['image']); ?>"
                                            alt="<?php echo nt_e($batch['title']); ?>"
                                            loading="lazy"
                                        >
                                        <div class="admin-item-meta">
                                            <div class="batch-tag">
                                                <span class="batch-tag-dot" style="background-color: <?php echo nt_e($dotColor); ?>;"></span>
                                                <span><?php echo nt_e($batch['tag']); ?></span>
                                            </div>
                                            <div class="admin-item-title"><?php echo nt_e($batch['title']); ?></div>
                                            <div class="admin-item-url"><?php echo nt_e($batch['image']); ?></div>
                                        </div>
                                        <div class="admin-item-actions">
                                            <a href="/admin.php?manage=<?php echo nt_e(urlencode($id)); ?>" class="btn btn-primary btn-sm">Manage Screens</a>
                                            <form method="post" action="/admin.php" style="margin:0;">
                                                <input type="hidden" name="action" value="move_batch">
                                                <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                                                <input type="hidden" name="id" value="<?php echo nt_e($id); ?>">
                                                <input type="hidden" name="direction" value="up">
                                                <button type="submit" class="btn btn-secondary btn-sm" <?php echo $isFirst ? 'disabled' : ''; ?> title="Move up">&uarr;</button>
                                            </form>
                                            <form method="post" action="/admin.php" style="margin:0;">
                                                <input type="hidden" name="action" value="move_batch">
                                                <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                                                <input type="hidden" name="id" value="<?php echo nt_e($id); ?>">
                                                <input type="hidden" name="direction" value="down">
                                                <button type="submit" class="btn btn-secondary btn-sm" <?php echo $isLast ? 'disabled' : ''; ?> title="Move down">&darr;</button>
                                            </form>
                                            <button type="button" class="btn btn-secondary btn-sm js-edit-toggle" data-target="edit-<?php echo nt_e($id); ?>">Edit</button>
                                            <button type="button" class="btn btn-secondary btn-sm js-delete-arm" style="color: var(--danger);">Delete</button>
                                            <span class="js-delete-confirm" style="display:none; gap:6px; align-items:center;">
                                                <form method="post" action="/admin.php" style="margin:0;">
                                                    <input type="hidden" name="action" value="delete_batch">
                                                    <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                                                    <input type="hidden" name="id" value="<?php echo nt_e($id); ?>">
                                                    <button type="submit" class="btn btn-danger btn-sm">Confirm</button>
                                                </form>
                                                <button type="button" class="btn btn-secondary btn-sm js-delete-cancel">Cancel</button>
                                            </span>
                                        </div>
                                    </div>

                                    <form method="post" action="/admin.php" enctype="multipart/form-data" class="admin-edit-form" id="edit-<?php echo nt_e($id); ?>">
                                        <input type="hidden" name="action" value="edit_batch">
                                        <input type="hidden" name="csrf_token" value="<?php echo nt_e($csrfToken); ?>">
                                        <input type="hidden" name="id" value="<?php echo nt_e($id); ?>">
                                        <div class="admin-edit-grid">
                                            <div class="form-group">
                                                <label class="form-label">Batch Title</label>
                                                <input type="text" name="title" class="form-control" value="<?php echo nt_e($batch['title']); ?>" required>
                                            </div>
                                            <div class="form-group">
                                                <label class="form-label">Tag / Category</label>
                                                <input type="text" name="tag" class="form-control" value="<?php echo nt_e($batch['tag']); ?>" required>
                                            </div>
                                        </div>
                                        <div class="admin-edit-grid">
                                            <div class="form-group">
                                                <label class="form-label">Image URL</label>
                                                <input type="text" name="image" class="form-control" value="<?php echo nt_e($batch['image']); ?>" required>
                                            </div>
                                            <div class="form-group">
                                                <label class="form-label">Or Upload New Banner</label>
                                                <input type="file" name="banner_file" class="form-control" accept="image/jpeg,image/png,image/webp,image/gif">
                                            </div>
                                        </div>
                                        <div style="display:flex; gap:8px;">
                                            <button type="submit" class="btn btn-primary btn-sm">Save Changes</button>
                                            <button type="button" class="btn btn-secondary btn-sm js-edit-cancel">Cancel</button>
                                        </div>
                                    </form>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</main>

<?php if ($isAdmin): ?>
<script>
(function () {
    const insertUploadedBtn = document.getElementById('insertUploadedBtn');

    function attachPipePreview(textareaId, previewId, parseFn) {
        const textarea = document.getElementById(textareaId);
        const previewBox = document.getElementById(previewId);
        if (!textarea || !previewBox) return null;

        function update() {
            const lines = textarea.value.split(/\r?\n/).map(function (l) { return l.trim(); }).filter(Boolean);
            previewBox.innerHTML = '';
            if (lines.length === 0) {
                previewBox.classList.remove('is-visible');
                return;
            }
            previewBox.classList.add('is-visible');
            const heading = document.createElement('div');
            heading.className = 'live-preview-label';
            heading.textContent = 'Format Preview (' + lines.length + ')';
            previewBox.appendChild(heading);

            lines.forEach(function (line, idx) {
                const row = document.createElement('div');
                row.className = 'live-preview-item';
                const parts = line.split('|').map(function (p) { return p.trim(); });
                const parsed = parseFn(parts, idx + 1);
                if (!parsed.ok) {
                    row.classList.add('live-preview-error');
                    row.textContent = parsed.error;
                } else {
                    const badge = document.createElement('strong');
                    badge.textContent = parsed.badge;
                    const label = document.createElement('span');
                    label.textContent = '— ' + parsed.label;
                    row.appendChild(badge);
                    row.appendChild(label);
                }
                previewBox.appendChild(row);
            });
        }

        textarea.addEventListener('input', update);
        update();
        return { textarea: textarea, update: update };
    }

    const urlRe = /^https?:\/\/|^\/[^/]/i;
    const batchPreview = attachPipePreview('batchLines', 'livePreviewBox', function (parts, lineNo) {
        if (parts.length !== 3 || !parts[0] || !parts[1] || !urlRe.test(parts[2])) {
            return { ok: false, error: 'Line ' + lineNo + ': Expected "Title | Tag | https://... or /..."' };
        }
        return { ok: true, badge: parts[1], label: parts[0] };
    });

    attachPipePreview('liveLines', 'liveSessionPreviewBox', function (parts, lineNo) {
        if (parts.length < 4 || parts.length > 5 || !parts[0] || !parts[1] || !parts[2] || !urlRe.test(parts[3])) {
            return { ok: false, error: 'Line ' + lineNo + ': Expected "Title | Date Info | Time | https://... or /..."' };
        }
        return { ok: true, badge: parts[2], label: parts[0] + ' (' + parts[1] + ')' };
    });

    if (insertUploadedBtn && batchPreview) {
        insertUploadedBtn.addEventListener('click', function () {
            const url = insertUploadedBtn.getAttribute('data-url') || '';
            const sample = 'NEW BATCH TITLE | Trending | ' + url;
            const ta = batchPreview.textarea;
            ta.value = ta.value.trim() ? ta.value.trim() + '\n' + sample : sample;
            ta.focus();
            batchPreview.update();
        });
    }

    document.querySelectorAll('.js-edit-toggle').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const target = document.getElementById(btn.getAttribute('data-target') || '');
            if (target) {
                target.classList.toggle('is-open');
            }
        });
    });

    document.querySelectorAll('.js-edit-cancel').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const form = btn.closest('.admin-edit-form');
            if (form) {
                form.classList.remove('is-open');
            }
        });
    });

    document.querySelectorAll('.js-delete-arm').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const actions = btn.closest('.admin-item-actions');
            const confirmWrap = actions ? actions.querySelector('.js-delete-confirm') : null;
            if (confirmWrap) {
                btn.style.display = 'none';
                confirmWrap.style.display = 'inline-flex';
            }
        });
    });

    document.querySelectorAll('.js-delete-cancel').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const actions = btn.closest('.admin-item-actions');
            const armBtn = actions ? actions.querySelector('.js-delete-arm') : null;
            const confirmWrap = actions ? actions.querySelector('.js-delete-confirm') : null;
            if (armBtn && confirmWrap) {
                confirmWrap.style.display = 'none';
                armBtn.style.display = '';
            }
        });
    });
})();
</script>
<?php endif; ?>

<?php nt_render_footer(false); ?>
