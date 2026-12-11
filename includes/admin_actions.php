<?php
declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/storage.php';

/**
 * Store a one-time flash message and redirect via PRG.
 */
function nt_admin_redirect(
    string $type,
    string $message,
    string $manageId = '',
    string $section = '',
    string $subjectId = '',
    string $folderPath = ''
): never {
    $_SESSION['nt_flash'] = ['type' => $type, 'message' => $message];
    $url = '/admin.php';
    $query = [];
    if ($manageId !== '') {
        $query['manage'] = $manageId;
    }
    if ($subjectId !== '') {
        $query['subject'] = $subjectId;
    }
    if ($folderPath !== '') {
        $query['path'] = $folderPath;
    }
    if ($query !== []) {
        $url .= '?' . http_build_query($query);
    }
    if ($section !== '') {
        $url .= '#' . rawurlencode($section);
    }
    header('Location: ' . $url);
    exit;
}

/**
 * Handle POST requests for admin.php.
 *
 * @return array{loginError: string, addError: string, draftBatchLines: string, uploadedImageUrl: string}
 */
function nt_handle_admin_post(): array
{
    $state = [
        'loginError' => '',
        'addError' => '',
        'draftBatchLines' => '',
        'uploadedImageUrl' => '',
    ];

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return $state;
    }

    $action = (string) ($_POST['action'] ?? '');
    $manageId = trim((string) ($_POST['manage_id'] ?? ''));

    if (!nt_verify_csrf($_POST['csrf_token'] ?? null)) {
        if (nt_is_admin()) {
            nt_admin_redirect('error', 'Session expired or invalid request. Please try again.', $manageId);
        }
        $state['loginError'] = 'Session expired. Please refresh and try again.';
        return $state;
    }

    if ($action === 'login') {
        if (nt_login((string) ($_POST['password'] ?? ''))) {
            nt_admin_redirect('success', 'Logged in to NTabhay.cc Admin.');
        }
        $state['loginError'] = 'Incorrect password.';
        return $state;
    }

    if (!nt_is_admin()) {
        $state['loginError'] = 'Please log in first.';
        return $state;
    }

    if ($action === 'logout') {
        nt_logout();
        header('Location: /admin.php');
        exit;
    }

    if ($action === 'upload_image') {
        $result = nt_handle_image_upload($_FILES['upload_file'] ?? [], 'banner');
        if (!$result['ok']) {
            $state['addError'] = $result['error'];
            return $state;
        }
        $_SESSION['nt_uploaded_url'] = $result['url'];
        nt_admin_redirect('success', 'Image uploaded: ' . $result['url']);
    }

    if ($action === 'add_batches') {
        $state['draftBatchLines'] = (string) ($_POST['batch_lines'] ?? '');
        $position = (string) ($_POST['position'] ?? 'top');
        $rawLines = preg_split('/\R/', $state['draftBatchLines']) ?: [];
        $parsedBatches = [];
        $lineErrors = [];

        foreach ($rawLines as $idx => $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }
            $result = nt_parse_batch_line($trimmed);
            if ($result['ok']) {
                $parsedBatches[] = $result['batch'];
            } else {
                $lineErrors[] = 'Line ' . ($idx + 1) . ': ' . $result['error'];
            }
        }

        if ($lineErrors !== []) {
            $state['addError'] = implode(' | ', $lineErrors);
            return $state;
        }
        if ($parsedBatches === []) {
            $state['addError'] = 'Paste at least one batch in "Title | Tag | Image URL" format.';
            return $state;
        }

        $batches = nt_load_batches();
        $updated = $position === 'bottom'
            ? array_merge($batches, $parsedBatches)
            : array_merge($parsedBatches, $batches);

        if (!nt_save_batches($updated)) {
            $state['addError'] = 'Could not save batches. Check write permissions on data/batches.json.';
            return $state;
        }
        $count = count($parsedBatches);
        nt_admin_redirect('success', $count === 1 ? '1 batch added.' : "{$count} batches added.");
    }

    if ($action === 'add_batch_with_upload') {
        $title = trim((string) ($_POST['title'] ?? ''));
        $tag = trim((string) ($_POST['tag'] ?? ''));
        $position = (string) ($_POST['position'] ?? 'top');
        $imageUrl = nt_validate_image_url((string) ($_POST['image'] ?? ''));

        if (isset($_FILES['banner_file']) && ($_FILES['banner_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $upload = nt_handle_image_upload($_FILES['banner_file'], 'banner');
            if (!$upload['ok']) {
                $state['addError'] = $upload['error'];
                return $state;
            }
            $imageUrl = $upload['url'];
        }

        if ($title === '' || $tag === '' || $imageUrl === null) {
            $state['addError'] = 'Batch title, tag, and a banner image (uploaded or URL) are required.';
            return $state;
        }

        $newBatch = nt_normalize_batch([
            'id' => nt_generate_id(),
            'title' => $title,
            'tag' => $tag,
            'image' => $imageUrl,
            'created_at' => time(),
        ]);
        $batches = nt_load_batches();
        $updated = $position === 'bottom' ? array_merge($batches, [$newBatch]) : array_merge([$newBatch], $batches);
        nt_save_batches($updated)
            ? nt_admin_redirect('success', 'Batch added.')
            : nt_admin_redirect('error', 'Failed to save batch.');
    }

    $batches = nt_load_batches();
    $batchId = trim((string) ($_POST['id'] ?? $manageId));
    $index = nt_find_batch_index($batches, $batchId);

    if ($index === null) {
        nt_admin_redirect('error', 'Batch not found.');
    }

    if ($action === 'edit_batch') {
        $title = trim((string) ($_POST['title'] ?? ''));
        $tag = trim((string) ($_POST['tag'] ?? ''));
        $image = nt_validate_image_url((string) ($_POST['image'] ?? ''));

        if (isset($_FILES['banner_file']) && ($_FILES['banner_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $upload = nt_handle_image_upload($_FILES['banner_file'], 'banner');
            if (!$upload['ok']) {
                nt_admin_redirect('error', $upload['error']);
            }
            $image = $upload['url'];
        }

        if ($title === '' || $tag === '' || $image === null) {
            nt_admin_redirect('error', 'Title, tag, and a valid image (URL or upload) are required.');
        }
        $batches[$index]['title'] = $title;
        $batches[$index]['tag'] = $tag;
        $batches[$index]['image'] = $image;
        nt_save_batches($batches)
            ? nt_admin_redirect('success', 'Batch updated.')
            : nt_admin_redirect('error', 'Failed to update batch.');
    }

    if ($action === 'delete_batch') {
        array_splice($batches, $index, 1);
        nt_save_batches($batches)
            ? nt_admin_redirect('success', 'Batch deleted.')
            : nt_admin_redirect('error', 'Failed to delete batch.');
    }

    if ($action === 'move_batch') {
        $dir = (string) ($_POST['direction'] ?? '');
        $target = $dir === 'up' ? $index - 1 : ($dir === 'down' ? $index + 1 : -1);
        if ($target >= 0 && $target < count($batches)) {
            [$batches[$index], $batches[$target]] = [$batches[$target], $batches[$index]];
            nt_save_batches($batches);
        }
        header('Location: /admin.php');
        exit;
    }

    // Batch Screen Management Actions (?manage=...)
    if ($action === 'save_overview') {
        $detailTitle = trim((string) ($_POST['detail_title'] ?? ''));
        $enrolledLabel = trim((string) ($_POST['enrolled_label'] ?? 'Enrolled'));
        $notice = trim((string) ($_POST['notice'] ?? ''));
        $rawPoints = preg_split('/\R/', (string) ($_POST['points'] ?? '')) ?: [];
        $points = [];
        foreach ($rawPoints as $line) {
            $trimmed = trim($line);
            if ($trimmed !== '') {
                $points[] = $trimmed;
            }
        }

        $batches[$index]['detail_title'] = $detailTitle !== '' ? $detailTitle : $batches[$index]['title'];
        $batches[$index]['enrolled_label'] = $enrolledLabel !== '' ? $enrolledLabel : 'Enrolled';
        $batches[$index]['overview'] = [
            'notice' => $notice,
            'points' => $points,
            'footer_brand' => trim((string) ($_POST['footer_brand'] ?? '')),
            'footer_copyright' => trim((string) ($_POST['footer_copyright'] ?? '')),
        ];

        nt_save_batches($batches)
            ? nt_admin_redirect('success', 'Overview screen updated.', $batchId, 'sec-overview')
            : nt_admin_redirect('error', 'Failed to save overview.', $batchId, 'sec-overview');
    }

    if ($action === 'add_timetable') {
        $ttTitle = trim((string) ($_POST['tt_title'] ?? '')) ?: 'Time Table';
        $added = 0;

        if (isset($_FILES['timetable_files']['name']) && is_array($_FILES['timetable_files']['name'])) {
            $count = count($_FILES['timetable_files']['name']);
            for ($i = 0; $i < $count; $i++) {
                $err = (int) ($_FILES['timetable_files']['error'][$i] ?? UPLOAD_ERR_NO_FILE);
                if ($err === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $single = [
                    'name' => $_FILES['timetable_files']['name'][$i],
                    'type' => $_FILES['timetable_files']['type'][$i] ?? '',
                    'tmp_name' => $_FILES['timetable_files']['tmp_name'][$i] ?? '',
                    'error' => $err,
                    'size' => $_FILES['timetable_files']['size'][$i] ?? 0,
                ];
                $upload = nt_handle_image_upload($single, 'timetable');
                if (!$upload['ok']) {
                    nt_admin_redirect('error', $upload['error'], $batchId, 'sec-timetable');
                }
                $batches[$index]['timetable'][] = [
                    'id' => nt_generate_id(),
                    'title' => $ttTitle,
                    'image' => $upload['url'],
                ];
                $added++;
            }
        }

        $urlInput = trim((string) ($_POST['tt_image_url'] ?? ''));
        if ($urlInput !== '') {
            $validUrl = nt_validate_image_url($urlInput);
            if ($validUrl === null) {
                nt_admin_redirect('error', 'Invalid Time Table image URL.', $batchId, 'sec-timetable');
            }
            $batches[$index]['timetable'][] = [
                'id' => nt_generate_id(),
                'title' => $ttTitle,
                'image' => $validUrl,
            ];
            $added++;
        }

        if ($added === 0) {
            nt_admin_redirect('error', 'Upload an image file or enter an image URL.', $batchId, 'sec-timetable');
        }
        nt_save_batches($batches)
            ? nt_admin_redirect('success', "{$added} time table image(s) added.", $batchId, 'sec-timetable')
            : nt_admin_redirect('error', 'Failed to save time table.', $batchId, 'sec-timetable');
    }

    if ($action === 'move_timetable') {
        $ttId = trim((string) ($_POST['tt_id'] ?? ''));
        $dir = (string) ($_POST['direction'] ?? '');
        $ttList = $batches[$index]['timetable'];
        $ttIdx = nt_find_item_index($ttList, $ttId);
        if ($ttIdx !== null) {
            $target = $dir === 'up' ? $ttIdx - 1 : ($dir === 'down' ? $ttIdx + 1 : -1);
            if ($target >= 0 && $target < count($ttList)) {
                [$ttList[$ttIdx], $ttList[$target]] = [$ttList[$target], $ttList[$ttIdx]];
                $batches[$index]['timetable'] = $ttList;
                nt_save_batches($batches);
            }
        }
        nt_admin_redirect('success', 'Time table order updated.', $batchId, 'sec-timetable');
    }

    if ($action === 'delete_timetable') {
        $ttId = trim((string) ($_POST['tt_id'] ?? ''));
        $ttList = $batches[$index]['timetable'];
        $ttIdx = nt_find_item_index($ttList, $ttId);
        if ($ttIdx !== null) {
            array_splice($ttList, $ttIdx, 1);
            $batches[$index]['timetable'] = $ttList;
            nt_save_batches($batches);
        }
        nt_admin_redirect('success', 'Time table image removed.', $batchId, 'sec-timetable');
    }

    if ($action === 'add_subject') {
        $subTitle = trim((string) ($_POST['sub_title'] ?? ''));
        if ($subTitle === '') {
            nt_admin_redirect('error', 'Subject title is required.', $batchId, 'sec-content');
        }
        $iconUrl = nt_validate_image_url((string) ($_POST['sub_icon_url'] ?? ''))
            ?: '/assets/img/subjects/maths.svg';

        if (isset($_FILES['sub_icon_file']) && ($_FILES['sub_icon_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $upload = nt_handle_image_upload($_FILES['sub_icon_file'], 'subject');
            if (!$upload['ok']) {
                nt_admin_redirect('error', $upload['error'], $batchId, 'sec-content');
            }
            $iconUrl = $upload['url'];
        }

        $batches[$index]['subjects'][] = [
            'id' => nt_generate_id(),
            'title' => $subTitle,
            'icon' => $iconUrl,
            'pdfs' => max(0, (int) ($_POST['pdfs'] ?? 0)),
            'videos' => max(0, (int) ($_POST['videos'] ?? 0)),
            'tests' => max(0, (int) ($_POST['tests'] ?? 0)),
            'items' => [],
            'folders' => [],
        ];
        nt_save_batches($batches)
            ? nt_admin_redirect('success', 'Subject added.', $batchId, 'sec-content')
            : nt_admin_redirect('error', 'Failed to add subject.', $batchId, 'sec-content');
    }

    if ($action === 'update_subject') {
        $subId = trim((string) ($_POST['sub_id'] ?? ''));
        $subIdx = nt_find_item_index($batches[$index]['subjects'], $subId);
        if ($subIdx === null) {
            nt_admin_redirect('error', 'Subject not found.', $batchId, 'sec-content');
        }
        $subTitle = trim((string) ($_POST['sub_title'] ?? ''));
        if ($subTitle === '') {
            nt_admin_redirect('error', 'Subject title cannot be empty.', $batchId, 'sec-content');
        }
        $iconUrl = nt_validate_image_url((string) ($_POST['sub_icon_url'] ?? ''))
            ?: $batches[$index]['subjects'][$subIdx]['icon'];

        if (isset($_FILES['sub_icon_file']) && ($_FILES['sub_icon_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $upload = nt_handle_image_upload($_FILES['sub_icon_file'], 'subject');
            if (!$upload['ok']) {
                nt_admin_redirect('error', $upload['error'], $batchId, 'sec-content');
            }
            $iconUrl = $upload['url'];
        }

        $batches[$index]['subjects'][$subIdx]['title'] = $subTitle;
        $batches[$index]['subjects'][$subIdx]['icon'] = $iconUrl;
        $batches[$index]['subjects'][$subIdx]['pdfs'] = max(0, (int) ($_POST['pdfs'] ?? 0));
        $batches[$index]['subjects'][$subIdx]['videos'] = max(0, (int) ($_POST['videos'] ?? 0));
        $batches[$index]['subjects'][$subIdx]['tests'] = max(0, (int) ($_POST['tests'] ?? 0));

        nt_save_batches($batches)
            ? nt_admin_redirect('success', 'Subject updated.', $batchId, 'sec-content')
            : nt_admin_redirect('error', 'Failed to update subject.', $batchId, 'sec-content');
    }

    if ($action === 'delete_subject') {
        $subId = trim((string) ($_POST['sub_id'] ?? ''));
        $subList = $batches[$index]['subjects'];
        $subIdx = nt_find_item_index($subList, $subId);
        if ($subIdx !== null) {
            array_splice($subList, $subIdx, 1);
            $batches[$index]['subjects'] = $subList;
            nt_save_batches($batches);
        }
        nt_admin_redirect('success', 'Subject removed.', $batchId, 'sec-content');
    }

    if ($action === 'add_subject_item') {
        $subId = trim((string) ($_POST['sub_id'] ?? ''));
        $subIdx = nt_find_item_index($batches[$index]['subjects'], $subId);
        if ($subIdx === null) {
            nt_admin_redirect('error', 'Subject not found.', $batchId, 'sec-content');
        }
        $type = in_array($_POST['item_type'] ?? '', ['pdf', 'video', 'test'], true) ? $_POST['item_type'] : 'pdf';
        $itemTitle = trim((string) ($_POST['item_title'] ?? ''));
        $rawUrl = trim((string) ($_POST['item_url'] ?? ''));
        $itemUrl = $rawUrl === '' ? '' : nt_validate_url($rawUrl);

        if (isset($_FILES['item_pdf_file']) && ($_FILES['item_pdf_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $upload = nt_handle_pdf_upload($_FILES['item_pdf_file'], 'pdf');
            if (!$upload['ok']) {
                nt_admin_redirect('error', $upload['error'], $batchId, 'sec-content');
            }
            $itemUrl = $upload['url'];
            $type = 'pdf';
        }

        if ($itemTitle === '' || ($rawUrl !== '' && $itemUrl === null)) {
            nt_admin_redirect('error', 'Title and a valid URL or PDF file are required.', $batchId, 'sec-content');
        }

        array_unshift($batches[$index]['subjects'][$subIdx]['items'], [
            'id' => nt_generate_id(),
            'type' => $type,
            'title' => $itemTitle,
            'badge' => strtoupper($type),
            'image' => '',
            'url' => $itemUrl ?? '',
        ]);
        nt_sync_item_counts($batches[$index]['subjects'][$subIdx]);

        nt_save_batches($batches)
            ? nt_admin_redirect('success', 'Content item added.', $batchId, 'sec-content')
            : nt_admin_redirect('error', 'Failed to add item.', $batchId, 'sec-content');
    }

    if ($action === 'delete_subject_item') {
        $subId = trim((string) ($_POST['sub_id'] ?? ''));
        $itemId = trim((string) ($_POST['item_id'] ?? ''));
        $subIdx = nt_find_item_index($batches[$index]['subjects'], $subId);
        if ($subIdx !== null) {
            $items = $batches[$index]['subjects'][$subIdx]['items'];
            $itemIdx = nt_find_item_index($items, $itemId);
            if ($itemIdx !== null) {
                array_splice($items, $itemIdx, 1);
                $batches[$index]['subjects'][$subIdx]['items'] = $items;
                nt_save_batches($batches);
            }
        }
        nt_admin_redirect('success', 'Content item removed.', $batchId, 'sec-content');
    }

    if ($action === 'add_subject_folder') {
        $subId = trim((string) ($_POST['sub_id'] ?? ''));
        $parentPathStr = trim((string) ($_POST['parent_path'] ?? ''));
        $subIdx = nt_find_item_index($batches[$index]['subjects'], $subId);
        if ($subIdx === null) {
            nt_admin_redirect('error', 'Subject not found.', $batchId, 'sec-content');
        }
        $folderTitle = trim((string) ($_POST['folder_title'] ?? ''));
        if ($folderTitle === '') {
            nt_admin_redirect('error', 'Folder name is required.', $batchId, '', $subId, $parentPathStr);
        }

        $newFolder = [
            'id' => nt_generate_id(),
            'title' => $folderTitle,
            'pdfs' => max(0, (int) ($_POST['pdfs'] ?? 0)),
            'videos' => max(0, (int) ($_POST['videos'] ?? 0)),
            'tests' => max(0, (int) ($_POST['tests'] ?? 0)),
            'items' => [],
            'folders' => [],
        ];

        $parentPath = nt_parse_folder_path($parentPathStr);
        if ($parentPath === []) {
            $batches[$index]['subjects'][$subIdx]['folders'][] = $newFolder;
        } else {
            $ok = nt_mutate_folder_at_path(
                $batches[$index]['subjects'][$subIdx]['folders'],
                $parentPath,
                static function (array &$parent) use ($newFolder): void {
                    $parent['folders'][] = $newFolder;
                }
            );
            if (!$ok) {
                nt_admin_redirect('error', 'Parent folder not found.', $batchId, '', $subId, $parentPathStr);
            }
        }

        nt_save_batches($batches)
            ? nt_admin_redirect('success', 'Folder "' . $folderTitle . '" added.', $batchId, '', $subId, $parentPathStr)
            : nt_admin_redirect('error', 'Failed to add folder.', $batchId, '', $subId, $parentPathStr);
    }

    if ($action === 'delete_subject_folder') {
        $subId = trim((string) ($_POST['sub_id'] ?? ''));
        $pathIds = nt_parse_folder_path((string) ($_POST['folder_path'] ?? $_POST['folder_id'] ?? ''));
        $returnPath = trim((string) ($_POST['return_path'] ?? ''));
        $subIdx = nt_find_item_index($batches[$index]['subjects'], $subId);
        if ($subIdx !== null && $pathIds !== []) {
            $targetId = array_pop($pathIds);
            if ($pathIds === []) {
                $folders = $batches[$index]['subjects'][$subIdx]['folders'] ?? [];
                $fIdx = nt_find_item_index($folders, $targetId);
                if ($fIdx !== null) {
                    array_splice($folders, $fIdx, 1);
                    $batches[$index]['subjects'][$subIdx]['folders'] = $folders;
                    nt_save_batches($batches);
                }
            } else {
                $ok = nt_mutate_folder_at_path(
                    $batches[$index]['subjects'][$subIdx]['folders'],
                    $pathIds,
                    static function (array &$parent) use ($targetId): void {
                        $fIdx = nt_find_item_index($parent['folders'], $targetId);
                        if ($fIdx !== null) {
                            array_splice($parent['folders'], $fIdx, 1);
                        }
                    }
                );
                if ($ok) {
                    nt_save_batches($batches);
                }
            }
        }
        $redirectPath = $returnPath !== '' ? $returnPath : implode(',', $pathIds);
        nt_admin_redirect('success', 'Folder removed.', $batchId, '', $subId, $redirectPath);
    }

    if ($action === 'add_folder_items_lines') {
        $subId = trim((string) ($_POST['sub_id'] ?? ''));
        $pathStr = trim((string) ($_POST['folder_path'] ?? $_POST['folder_id'] ?? ''));
        $pathIds = nt_parse_folder_path($pathStr);
        $subIdx = nt_find_item_index($batches[$index]['subjects'], $subId);
        if ($subIdx === null) {
            nt_admin_redirect('error', 'Subject not found.', $batchId, 'sec-content');
        }
        $resolved = nt_resolve_folder_trail($batches[$index]['subjects'][$subIdx]['folders'] ?? [], $pathIds);
        if (!$resolved['ok'] || $resolved['current'] === null) {
            nt_admin_redirect('error', 'Folder not found.', $batchId, '', $subId);
        }
        $targetFolder = $resolved['current'];

        $rawText = (string) ($_POST['item_lines'] ?? '');
        $position = (string) ($_POST['position'] ?? 'top');
        $rawLines = preg_split('/\R/', $rawText) ?: [];
        $parsedItems = [];
        $lineErrors = [];

        $defaultType = stripos($targetFolder['title'], 'test') !== false
            ? 'test'
            : (nt_is_lecture_folder($targetFolder['title']) ? 'video' : 'pdf');

        foreach ($rawLines as $idx => $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }
            $res = nt_parse_content_item_line($trimmed, $defaultType);
            if ($res['ok']) {
                $parsedItems[] = $res['item'];
            } else {
                $lineErrors[] = 'Line ' . ($idx + 1) . ': ' . $res['error'];
            }
        }

        if ($lineErrors !== []) {
            nt_admin_redirect('error', implode(' | ', $lineErrors), $batchId, '', $subId, $pathStr);
        }
        if ($parsedItems === []) {
            nt_admin_redirect('error', 'Paste at least one line in "Title | Video or Duration | Thumbnail URL" format.', $batchId, '', $subId, $pathStr);
        }

        nt_mutate_folder_at_path(
            $batches[$index]['subjects'][$subIdx]['folders'],
            $pathIds,
            static function (array &$folder) use ($parsedItems, $position): void {
                $existing = $folder['items'];
                $folder['items'] = $position === 'bottom'
                    ? array_merge($existing, $parsedItems)
                    : array_merge($parsedItems, $existing);
                nt_sync_item_counts($folder);
            }
        );

        nt_save_batches($batches)
            ? nt_admin_redirect('success', count($parsedItems) . ' item(s) added to ' . $targetFolder['title'] . '.', $batchId, '', $subId, $pathStr)
            : nt_admin_redirect('error', 'Failed to save folder items.', $batchId, '', $subId, $pathStr);
    }

    if ($action === 'add_folder_item') {
        $subId = trim((string) ($_POST['sub_id'] ?? ''));
        $pathStr = trim((string) ($_POST['folder_path'] ?? ''));
        $pathIds = nt_parse_folder_path($pathStr);
        $subIdx = nt_find_item_index($batches[$index]['subjects'], $subId);
        if ($subIdx === null) {
            nt_admin_redirect('error', 'Subject not found.', $batchId, 'sec-content');
        }
        $resolved = nt_resolve_folder_trail($batches[$index]['subjects'][$subIdx]['folders'] ?? [], $pathIds);
        if (!$resolved['ok'] || $resolved['current'] === null) {
            nt_admin_redirect('error', 'Folder not found.', $batchId, '', $subId);
        }
        $targetFolder = $resolved['current'];
        $isLecture = nt_is_lecture_folder($targetFolder['title']);

        $itemTitle = trim((string) ($_POST['item_title'] ?? ''));
        $rawUrl = trim((string) ($_POST['item_url'] ?? ''));
        $itemUrl = $rawUrl === '' ? '' : nt_validate_url($rawUrl);
        $rawImage = trim((string) ($_POST['item_image'] ?? ''));
        $itemImage = $rawImage === '' ? '' : (nt_validate_image_url($rawImage) ?? '');
        $badge = trim((string) ($_POST['item_badge'] ?? ''));

        if ($isLecture) {
            $type = 'video';
            if ($badge === '') {
                $badge = 'Video';
            }
            if (isset($_FILES['item_thumb_file']) && ($_FILES['item_thumb_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $upload = nt_handle_image_upload($_FILES['item_thumb_file'], 'lec');
                if (!$upload['ok']) {
                    nt_admin_redirect('error', $upload['error'], $batchId, '', $subId, $pathStr);
                }
                $itemImage = $upload['url'];
            }
            if ($itemTitle === '' || ($rawImage !== '' && $itemImage === '') || ($rawUrl !== '' && $itemUrl === null)) {
                nt_admin_redirect('error', 'Lecture title and valid URLs are required.', $batchId, '', $subId, $pathStr);
            }
        } else {
            $type = in_array($_POST['item_type'] ?? '', ['pdf', 'test', 'video'], true) ? $_POST['item_type'] : 'pdf';
            if (isset($_FILES['item_pdf_file']) && ($_FILES['item_pdf_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $upload = nt_handle_pdf_upload($_FILES['item_pdf_file'], 'pdf');
                if (!$upload['ok']) {
                    nt_admin_redirect('error', $upload['error'], $batchId, '', $subId, $pathStr);
                }
                $itemUrl = $upload['url'];
                $type = 'pdf';
            }
            if ($badge === '') {
                $badge = strtoupper($type);
            }
            if ($itemTitle === '' || ($rawUrl !== '' && $itemUrl === null)) {
                nt_admin_redirect('error', 'Title and a valid PDF URL or PDF file are required.', $batchId, '', $subId, $pathStr);
            }
        }

        $newItem = [
            'id' => nt_generate_id(),
            'type' => $type,
            'title' => $itemTitle,
            'badge' => $badge,
            'image' => $itemImage,
            'url' => $itemUrl ?? '',
        ];

        nt_mutate_folder_at_path(
            $batches[$index]['subjects'][$subIdx]['folders'],
            $pathIds,
            static function (array &$folder) use ($newItem): void {
                array_unshift($folder['items'], $newItem);
                nt_sync_item_counts($folder);
            }
        );

        nt_save_batches($batches)
            ? nt_admin_redirect('success', '"' . $itemTitle . '" added.', $batchId, '', $subId, $pathStr)
            : nt_admin_redirect('error', 'Failed to save item.', $batchId, '', $subId, $pathStr);
    }

    if ($action === 'update_folder_item') {
        $subId = trim((string) ($_POST['sub_id'] ?? ''));
        $pathStr = trim((string) ($_POST['folder_path'] ?? ''));
        $pathIds = nt_parse_folder_path($pathStr);
        $itemId = trim((string) ($_POST['item_id'] ?? ''));
        $subIdx = nt_find_item_index($batches[$index]['subjects'], $subId);
        if ($subIdx === null || $pathIds === []) {
            nt_admin_redirect('error', 'Folder not found.', $batchId, '', $subId, $pathStr);
        }

        $newTitle = trim((string) ($_POST['item_title'] ?? ''));
        $newBadge = trim((string) ($_POST['item_badge'] ?? ''));
        $rawUrl = trim((string) ($_POST['item_url'] ?? ''));
        $newUrl = $rawUrl === '' ? '' : nt_validate_url($rawUrl);

        if ($rawUrl !== '' && $newUrl === null) {
            nt_admin_redirect('error', 'Invalid link URL.', $batchId, '', $subId, $pathStr);
        }

        if (isset($_FILES['item_pdf_file']) && ($_FILES['item_pdf_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $upload = nt_handle_pdf_upload($_FILES['item_pdf_file'], 'pdf');
            if (!$upload['ok']) {
                nt_admin_redirect('error', $upload['error'], $batchId, '', $subId, $pathStr);
            }
            $newUrl = $upload['url'];
        }

        $updated = nt_mutate_folder_at_path(
            $batches[$index]['subjects'][$subIdx]['folders'],
            $pathIds,
            static function (array &$folder) use ($itemId, $newTitle, $newBadge, $newUrl): void {
                $iIdx = nt_find_item_index($folder['items'], $itemId);
                if ($iIdx !== null) {
                    if ($newTitle !== '') {
                        $folder['items'][$iIdx]['title'] = $newTitle;
                    }
                    if ($newBadge !== '') {
                        $folder['items'][$iIdx]['badge'] = $newBadge;
                    }
                    $folder['items'][$iIdx]['url'] = $newUrl ?? '';
                }
            }
        );

        if ($updated) {
            nt_save_batches($batches);
            nt_admin_redirect('success', 'Item updated.', $batchId, '', $subId, $pathStr);
        }
        nt_admin_redirect('error', 'Item not found.', $batchId, '', $subId, $pathStr);
    }

    if ($action === 'delete_folder_item') {
        $subId = trim((string) ($_POST['sub_id'] ?? ''));
        $pathStr = trim((string) ($_POST['folder_path'] ?? $_POST['folder_id'] ?? ''));
        $pathIds = nt_parse_folder_path($pathStr);
        $itemId = trim((string) ($_POST['item_id'] ?? ''));
        $subIdx = nt_find_item_index($batches[$index]['subjects'], $subId);
        if ($subIdx !== null && $pathIds !== []) {
            $ok = nt_mutate_folder_at_path(
                $batches[$index]['subjects'][$subIdx]['folders'],
                $pathIds,
                static function (array &$folder) use ($itemId): void {
                    $items = $folder['items'];
                    $itemIdx = nt_find_item_index($items, $itemId);
                    if ($itemIdx !== null) {
                        array_splice($items, $itemIdx, 1);
                        $folder['items'] = $items;
                    }
                }
            );
            if ($ok) {
                nt_save_batches($batches);
            }
        }
        nt_admin_redirect('success', 'Folder item removed.', $batchId, '', $subId, $pathStr);
    }

    if ($action === 'add_live_lines') {
        $rawText = (string) ($_POST['live_lines'] ?? '');
        $position = (string) ($_POST['position'] ?? 'top');
        $targetFolder = trim((string) ($_POST['target_folder'] ?? ''));
        $rawLines = preg_split('/\R/', $rawText) ?: [];
        $parsedLive = [];
        $lineErrors = [];

        foreach ($rawLines as $idx => $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }
            $res = nt_parse_live_line($trimmed);
            if ($res['ok']) {
                $liveItem = $res['live'];
                if ($targetFolder !== '') {
                    $liveItem['target_folder'] = $targetFolder;
                }
                $parsedLive[] = $liveItem;
            } else {
                $lineErrors[] = 'Line ' . ($idx + 1) . ': ' . $res['error'];
            }
        }

        if ($lineErrors !== []) {
            $_SESSION['nt_draft_live_lines'] = $rawText;
            nt_admin_redirect('error', implode(' | ', $lineErrors), $batchId, 'sec-live');
        }
        if ($parsedLive === []) {
            nt_admin_redirect('error', 'Paste at least one live class in "Title | Date Info | Time | Thumbnail URL" format.', $batchId, 'sec-live');
        }

        $existing = $batches[$index]['live'];
        $batches[$index]['live'] = $position === 'bottom'
            ? array_merge($existing, $parsedLive)
            : array_merge($parsedLive, $existing);

        if (!nt_save_batches($batches)) {
            nt_admin_redirect('error', 'Failed to save live sessions.', $batchId, 'sec-live');
        }
        $count = count($parsedLive);
        nt_admin_redirect('success', $count === 1 ? '1 live class added.' : "{$count} live classes added.", $batchId, 'sec-live');
    }

    if ($action === 'add_live') {
        $liveTitle = trim((string) ($_POST['live_title'] ?? ''));
        $liveDate = trim((string) ($_POST['live_date'] ?? ''));
        $liveTime = trim((string) ($_POST['live_time'] ?? ''));
        $liveStatus = ($_POST['live_status'] ?? '') === 'live' ? 'live' : 'upcoming';
        $targetFolder = trim((string) ($_POST['target_folder'] ?? ''));
        $rawImage = trim((string) ($_POST['live_image'] ?? ''));
        $liveImage = $rawImage === '' ? '' : (nt_validate_image_url($rawImage) ?? '');
        $rawUrl = trim((string) ($_POST['live_url'] ?? ''));
        $liveUrl = $rawUrl === '' ? '' : nt_validate_url($rawUrl);

        if (isset($_FILES['live_thumb_file']) && ($_FILES['live_thumb_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $upload = nt_handle_image_upload($_FILES['live_thumb_file'], 'live');
            if (!$upload['ok']) {
                nt_admin_redirect('error', $upload['error'], $batchId, 'sec-live');
            }
            $liveImage = $upload['url'];
        }

        if ($liveTitle === '' || ($rawUrl !== '' && $liveUrl === null) || ($rawImage !== '' && $liveImage === '')) {
            nt_admin_redirect('error', 'Live session title and valid URLs are required.', $batchId, 'sec-live');
        }

        $batches[$index]['live'][] = [
            'id' => nt_generate_id(),
            'title' => $liveTitle,
            'date_label' => $liveDate,
            'time_label' => $liveTime,
            'image' => $liveImage,
            'subject' => '',
            'schedule' => trim($liveDate . ($liveDate !== '' && $liveTime !== '' ? ' · ' : '') . $liveTime),
            'status' => $liveStatus,
            'url' => $liveUrl ?? '',
            'target_folder' => $targetFolder,
        ];
        nt_save_batches($batches)
            ? nt_admin_redirect('success', 'Live session added.', $batchId, 'sec-live')
            : nt_admin_redirect('error', 'Failed to add live session.', $batchId, 'sec-live');
    }

    if ($action === 'update_live') {
        $liveId = trim((string) ($_POST['live_id'] ?? ''));
        $liveIdx = nt_find_item_index($batches[$index]['live'], $liveId);
        if ($liveIdx === null) {
            nt_admin_redirect('error', 'Live session not found.', $batchId, 'sec-live');
        }

        $newTitle = trim((string) ($_POST['live_title'] ?? ''));
        $rawUrl = trim((string) ($_POST['live_url'] ?? ''));
        $newUrl = $rawUrl === '' ? '' : nt_validate_url($rawUrl);
        $targetFolder = trim((string) ($_POST['target_folder'] ?? ''));
        if ($rawUrl !== '' && $newUrl === null) {
            nt_admin_redirect('error', 'Invalid stream URL.', $batchId, 'sec-live');
        }

        if ($newTitle !== '') {
            $batches[$index]['live'][$liveIdx]['title'] = $newTitle;
        }
        $batches[$index]['live'][$liveIdx]['url'] = $newUrl ?? '';
        $batches[$index]['live'][$liveIdx]['target_folder'] = $targetFolder;
        nt_save_batches($batches)
            ? nt_admin_redirect('success', 'Live session updated.', $batchId, 'sec-live')
            : nt_admin_redirect('error', 'Failed to update live session.', $batchId, 'sec-live');
    }

    if ($action === 'complete_live') {
        $liveId = trim((string) ($_POST['live_id'] ?? ''));
        $targetFolder = trim((string) ($_POST['target_folder'] ?? ''));
        $rawUrl = trim((string) ($_POST['live_url'] ?? ''));
        $badge = trim((string) ($_POST['live_badge'] ?? ''));
        $position = (string) ($_POST['position'] ?? 'top');

        $liveList = $batches[$index]['live'];
        $liveIdx = nt_find_item_index($liveList, $liveId);
        if ($liveIdx === null) {
            nt_admin_redirect('error', 'Live session not found.', $batchId, 'sec-live');
        }

        $session = $liveList[$liveIdx];
        $finalUrl = $rawUrl !== '' ? nt_validate_url($rawUrl) : ($session['url'] ?? '');
        if ($rawUrl !== '' && $finalUrl === null) {
            nt_admin_redirect('error', 'Invalid recording/video URL.', $batchId, 'sec-live');
        }

        $parts = explode('|', $targetFolder, 2);
        $subId = trim($parts[0] ?? '');
        $pathStr = trim($parts[1] ?? '');
        $subIdx = nt_find_item_index($batches[$index]['subjects'], $subId);
        if ($subIdx === null) {
            nt_admin_redirect('error', 'Please select a valid Subject / Folder destination.', $batchId, 'sec-live');
        }

        $movedItem = [
            'id' => nt_generate_id(),
            'type' => 'video',
            'title' => $session['title'],
            'badge' => $badge !== '' ? $badge : 'Video',
            'image' => (string) ($session['image'] ?? ''),
            'url' => (string) ($finalUrl ?? ''),
        ];

        $destLabel = $batches[$index]['subjects'][$subIdx]['title'];
        $pathIds = nt_parse_folder_path($pathStr);
        if ($pathIds === []) {
            if ($position === 'bottom') {
                $batches[$index]['subjects'][$subIdx]['items'][] = $movedItem;
            } else {
                array_unshift($batches[$index]['subjects'][$subIdx]['items'], $movedItem);
            }
            nt_sync_item_counts($batches[$index]['subjects'][$subIdx]);
        } else {
            $resolved = nt_resolve_folder_trail($batches[$index]['subjects'][$subIdx]['folders'], $pathIds);
            if (!$resolved['ok']) {
                nt_admin_redirect('error', 'Selected destination folder was not found.', $batchId, 'sec-live');
            }
            foreach ($resolved['trail'] as $tFld) {
                $destLabel .= ' › ' . $tFld['title'];
            }
            nt_mutate_folder_at_path(
                $batches[$index]['subjects'][$subIdx]['folders'],
                $pathIds,
                static function (array &$folder) use ($movedItem, $position): void {
                    if ($position === 'bottom') {
                        $folder['items'][] = $movedItem;
                    } else {
                        array_unshift($folder['items'], $movedItem);
                    }
                    nt_sync_item_counts($folder);
                }
            );
        }

        array_splice($liveList, $liveIdx, 1);
        $batches[$index]['live'] = $liveList;

        nt_save_batches($batches)
            ? nt_admin_redirect('success', 'Completed "' . $session['title'] . '" and moved to ' . $destLabel . '.', $batchId, 'sec-live')
            : nt_admin_redirect('error', 'Failed to move completed live session.', $batchId, 'sec-live');
    }

    if ($action === 'toggle_live') {
        $liveId = trim((string) ($_POST['live_id'] ?? ''));
        $liveIdx = nt_find_item_index($batches[$index]['live'], $liveId);
        if ($liveIdx !== null) {
            $cur = $batches[$index]['live'][$liveIdx]['status'] ?? 'upcoming';
            $batches[$index]['live'][$liveIdx]['status'] = $cur === 'live' ? 'upcoming' : 'live';
            nt_save_batches($batches);
        }
        nt_admin_redirect('success', 'Live session status updated.', $batchId, 'sec-live');
    }

    if ($action === 'delete_live') {
        $liveId = trim((string) ($_POST['live_id'] ?? ''));
        $liveList = $batches[$index]['live'];
        $liveIdx = nt_find_item_index($liveList, $liveId);
        if ($liveIdx !== null) {
            array_splice($liveList, $liveIdx, 1);
            $batches[$index]['live'] = $liveList;
            nt_save_batches($batches);
        }
        nt_admin_redirect('success', 'Live session removed.', $batchId, 'sec-live');
    }

    return $state;
}
