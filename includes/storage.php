<?php
declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/config.php';

/**
 * Escape text safely for HTML output.
 */
function nt_e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Generate a URL-safe random identifier.
 */
function nt_generate_id(): string
{
    return bin2hex(random_bytes(8));
}

/**
 * Validate and normalize an HTTP(S) or root-relative path URL.
 */
function nt_validate_url(string $url): ?string
{
    $url = trim($url);
    if ($url === '') {
        return null;
    }

    if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
        return preg_match('/^\/[^\s<>"\']+$/', $url) === 1 ? $url : null;
    }

    if (!preg_match('#^https?://#i', $url)) {
        return null;
    }

    return filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : null;
}

/**
 * Validate an image URL (http/https or local absolute path).
 */
function nt_validate_image_url(string $url): ?string
{
    return nt_validate_url($url);
}

/**
 * Determine whether a URL points to an HLS (.m3u8) playlist.
 */
function nt_is_m3u8_url(string $url): bool
{
    return $url !== '' && preg_match('/\.m3u8(\?|$)/i', $url) === 1;
}

/**
 * Determine whether a URL points to YouTube.
 */
function nt_is_youtube_url(string $url): bool
{
    if ($url === '') {
        return false;
    }
    $host = parse_url($url, PHP_URL_HOST);
    return is_string($host) && preg_match('/(^|\.)(youtube\.com|youtu\.be|youtube-nocookie\.com)$/i', $host) === 1;
}

/**
 * Store a validated uploaded file under /assets/uploads/ using a strict MIME & content check.
 *
 * @param array<string, mixed> $file Entry from $_FILES
 * @param array<string, string> $allowedMime Map of MIME type => extension
 * @param callable(string): bool|null $extraCheck Optional content validator on tmp path
 * @return array{ok: true, url: string}|array{ok: false, error: string}
 */
function nt_store_uploaded_file(
    array $file,
    string $prefix,
    int $maxBytes,
    array $allowedMime,
    string $label,
    ?callable $extraCheck = null
): array {
    $errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errorCode !== UPLOAD_ERR_OK) {
        $messages = [
            UPLOAD_ERR_NO_FILE => "Please choose a {$label} file to upload.",
            UPLOAD_ERR_INI_SIZE => "{$label} exceeds the server upload limit.",
            UPLOAD_ERR_FORM_SIZE => "{$label} exceeds the maximum form upload size.",
            UPLOAD_ERR_PARTIAL => "{$label} upload was interrupted. Please try again.",
        ];
        return ['ok' => false, 'error' => $messages[$errorCode] ?? 'Upload failed.'];
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        return ['ok' => false, 'error' => 'Invalid upload source.'];
    }

    $size = (int) ($file['size'] ?? 0);
    $maxMb = (int) round($maxBytes / (1024 * 1024));
    if ($size <= 0 || $size > $maxBytes) {
        return ['ok' => false, 'error' => "{$label} size must be under {$maxMb} MB."];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmpPath);
    if (!is_string($mime) || !isset($allowedMime[$mime])) {
        return ['ok' => false, 'error' => "Invalid {$label} file type."];
    }
    if ($extraCheck !== null && !$extraCheck($tmpPath)) {
        return ['ok' => false, 'error' => "File content does not match a valid {$label}."];
    }

    if (!is_dir(NT_UPLOADS_DIR) && !mkdir(NT_UPLOADS_DIR, 0755, true) && !is_dir(NT_UPLOADS_DIR)) {
        return ['ok' => false, 'error' => 'Could not create uploads directory.'];
    }

    $safePrefix = preg_replace('/[^a-z0-9_-]/i', '', $prefix) ?: 'file';
    $filename = $safePrefix . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $allowedMime[$mime];
    $destPath = NT_UPLOADS_DIR . '/' . $filename;

    if (!move_uploaded_file($tmpPath, $destPath)) {
        return ['ok' => false, 'error' => "Failed to save uploaded {$label}."];
    }

    return ['ok' => true, 'url' => NT_UPLOADS_URL_PREFIX . '/' . $filename];
}

/**
 * Handle an uploaded image file safely and store it under /assets/uploads/.
 *
 * @param array<string, mixed> $file Entry from $_FILES
 * @return array{ok: true, url: string}|array{ok: false, error: string}
 */
function nt_handle_image_upload(array $file, string $prefix = 'img'): array
{
    return nt_store_uploaded_file(
        $file,
        $prefix,
        NT_MAX_UPLOAD_BYTES,
        [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
        ],
        'image',
        static fn(string $tmp): bool => @getimagesize($tmp) !== false
    );
}

/**
 * Handle an uploaded PDF file safely and store it under /assets/uploads/.
 *
 * @param array<string, mixed> $file Entry from $_FILES
 * @return array{ok: true, url: string}|array{ok: false, error: string}
 */
function nt_handle_pdf_upload(array $file, string $prefix = 'pdf'): array
{
    return nt_store_uploaded_file(
        $file,
        $prefix,
        NT_MAX_PDF_BYTES,
        ['application/pdf' => 'pdf'],
        'PDF',
        static function (string $tmp): bool {
            $fh = fopen($tmp, 'rb');
            if ($fh === false) {
                return false;
            }
            $head = fread($fh, 5) ?: '';
            fclose($fh);
            return str_starts_with($head, '%PDF-');
        }
    );
}

/**
 * Normalize an array of subject/folder resource items (videos, PDFs, tests).
 *
 * @param array<int, mixed> $rawItems
 * @return array<int, array{id: string, type: string, title: string, badge: string, image: string, url: string}>
 */
function nt_normalize_resource_items(array $rawItems): array
{
    $items = [];
    foreach ($rawItems as $res) {
        if (!is_array($res) || empty($res['title']) || !is_string($res['title'])) {
            continue;
        }
        $type = in_array($res['type'] ?? '', ['pdf', 'video', 'test'], true) ? $res['type'] : 'video';
        $badge = is_string($res['badge'] ?? null) && trim($res['badge']) !== ''
            ? trim($res['badge'])
            : strtoupper($type);

        $items[] = [
            'id' => !empty($res['id']) && is_string($res['id']) ? $res['id'] : nt_generate_id(),
            'type' => $type,
            'title' => $res['title'],
            'badge' => $badge,
            'image' => is_string($res['image'] ?? null) ? $res['image'] : '',
            'url' => is_string($res['url'] ?? null) ? $res['url'] : '',
        ];
    }
    return $items;
}

/**
 * Recursively normalize nested subject folders.
 *
 * @param array<int, mixed> $rawFolders
 * @return array<int, array<string, mixed>>
 */
function nt_normalize_folders(array $rawFolders): array
{
    $folders = [];
    foreach ($rawFolders as $fld) {
        if (!is_array($fld) || empty($fld['title']) || !is_string($fld['title'])) {
            continue;
        }
        $folders[] = [
            'id' => !empty($fld['id']) && is_string($fld['id']) ? $fld['id'] : nt_generate_id(),
            'title' => $fld['title'],
            'pdfs' => max(0, (int) ($fld['pdfs'] ?? 0)),
            'videos' => max(0, (int) ($fld['videos'] ?? 0)),
            'tests' => max(0, (int) ($fld['tests'] ?? 0)),
            'items' => is_array($fld['items'] ?? null) ? nt_normalize_resource_items($fld['items']) : [],
            'folders' => is_array($fld['folders'] ?? null) ? nt_normalize_folders($fld['folders']) : [],
        ];
    }
    return $folders;
}

/**
 * Normalize a raw batch record so all screen sections have consistent defaults.
 *
 * @param array<string, mixed> $item
 * @return array<string, mixed>
 */
function nt_normalize_batch(array $item): array
{
    $title = (string) ($item['title'] ?? '');
    $rawOverview = is_array($item['overview'] ?? null) ? $item['overview'] : [];
    $points = [];
    if (is_array($rawOverview['points'] ?? null)) {
        foreach ($rawOverview['points'] as $point) {
            if (is_string($point) && trim($point) !== '') {
                $points[] = trim($point);
            }
        }
    }

    $timetable = [];
    if (is_array($item['timetable'] ?? null)) {
        foreach ($item['timetable'] as $entry) {
            if (is_array($entry) && !empty($entry['image']) && is_string($entry['image'])) {
                $timetable[] = [
                    'id' => !empty($entry['id']) && is_string($entry['id']) ? $entry['id'] : nt_generate_id(),
                    'title' => is_string($entry['title'] ?? null) ? $entry['title'] : 'Time Table',
                    'image' => $entry['image'],
                ];
            }
        }
    }

    $subjects = [];
    if (is_array($item['subjects'] ?? null)) {
        foreach ($item['subjects'] as $sub) {
            if (!is_array($sub) || empty($sub['title']) || !is_string($sub['title'])) {
                continue;
            }
            $items = is_array($sub['items'] ?? null) ? nt_normalize_resource_items($sub['items']) : [];
            $folders = is_array($sub['folders'] ?? null) ? nt_normalize_folders($sub['folders']) : [];
            $subjects[] = [
                'id' => !empty($sub['id']) && is_string($sub['id']) ? $sub['id'] : nt_generate_id(),
                'title' => $sub['title'],
                'icon' => is_string($sub['icon'] ?? null) && $sub['icon'] !== '' ? $sub['icon'] : '/assets/img/subjects/maths.svg',
                'pdfs' => max(0, (int) ($sub['pdfs'] ?? 0)),
                'videos' => max(0, (int) ($sub['videos'] ?? 0)),
                'tests' => max(0, (int) ($sub['tests'] ?? 0)),
                'items' => $items,
                'folders' => $folders,
            ];
        }
    }

    $live = [];
    if (is_array($item['live'] ?? null)) {
        foreach ($item['live'] as $session) {
            if (is_array($session) && !empty($session['title']) && is_string($session['title'])) {
                $live[] = [
                    'id' => !empty($session['id']) && is_string($session['id']) ? $session['id'] : nt_generate_id(),
                    'title' => $session['title'],
                    'date_label' => is_string($session['date_label'] ?? null) ? $session['date_label'] : '',
                    'time_label' => is_string($session['time_label'] ?? null) ? $session['time_label'] : '',
                    'image' => is_string($session['image'] ?? null) ? $session['image'] : '',
                    'subject' => is_string($session['subject'] ?? null) ? $session['subject'] : '',
                    'schedule' => is_string($session['schedule'] ?? null) ? $session['schedule'] : '',
                    'status' => ($session['status'] ?? '') === 'live' ? 'live' : 'upcoming',
                    'url' => is_string($session['url'] ?? null) ? $session['url'] : '',
                    'target_folder' => is_string($session['target_folder'] ?? null) ? $session['target_folder'] : '',
                ];
            }
        }
    }

    return [
        'id' => !empty($item['id']) && is_string($item['id']) ? $item['id'] : nt_generate_id(),
        'title' => $title,
        'tag' => (string) ($item['tag'] ?? ''),
        'image' => (string) ($item['image'] ?? ''),
        'created_at' => isset($item['created_at']) ? (int) $item['created_at'] : 0,
        'detail_title' => is_string($item['detail_title'] ?? null) && trim($item['detail_title']) !== ''
            ? trim($item['detail_title'])
            : $title,
        'enrolled_label' => is_string($item['enrolled_label'] ?? null) && trim($item['enrolled_label']) !== ''
            ? trim($item['enrolled_label'])
            : 'Enrolled',
        'overview' => [
            'notice' => is_string($rawOverview['notice'] ?? null) ? trim($rawOverview['notice']) : '',
            'points' => $points,
            'footer_brand' => is_string($rawOverview['footer_brand'] ?? null) ? trim($rawOverview['footer_brand']) : 'Next Toppers',
            'footer_copyright' => is_string($rawOverview['footer_copyright'] ?? null)
                ? trim($rawOverview['footer_copyright'])
                : 'Next Toppers All Rights Reserved, ' . date('Y'),
        ],
        'timetable' => $timetable,
        'subjects' => $subjects,
        'live' => $live,
    ];
}

/**
 * Parse a single "Title | Tag | Image URL" line into a validated batch record.
 *
 * @return array{ok: true, batch: array<string, mixed>}|array{ok: false, error: string}
 */
function nt_parse_batch_line(string $line): array
{
    $parts = array_map('trim', explode('|', $line));
    if (count($parts) !== 3) {
        return ['ok' => false, 'error' => 'Expected exactly 3 parts: Title | Tag | Image URL'];
    }

    [$title, $tag, $rawImage] = $parts;
    if ($title === '') {
        return ['ok' => false, 'error' => 'Batch title cannot be empty'];
    }
    if ($tag === '') {
        return ['ok' => false, 'error' => 'Batch tag/category cannot be empty'];
    }

    $image = nt_validate_image_url($rawImage);
    if ($image === null) {
        return ['ok' => false, 'error' => 'Invalid image URL (must start with https://, http://, or /)'];
    }

    return [
        'ok' => true,
        'batch' => nt_normalize_batch([
            'id' => nt_generate_id(),
            'title' => $title,
            'tag' => $tag,
            'image' => $image,
            'created_at' => time(),
        ]),
    ];
}

/**
 * Parse a single "Title | Date Label | Time | Thumbnail URL [| Stream URL]" line into a live session record.
 *
 * @return array{ok: true, live: array<string, string>}|array{ok: false, error: string}
 */
function nt_parse_live_line(string $line): array
{
    $parts = array_map('trim', explode('|', $line));
    if (count($parts) < 4 || count($parts) > 5) {
        return ['ok' => false, 'error' => 'Expected 4 parts: Title | Date Info | Time | Thumbnail URL'];
    }

    [$title, $dateLabel, $timeLabel, $rawImage] = $parts;
    $rawStreamUrl = $parts[4] ?? '';

    if ($title === '') {
        return ['ok' => false, 'error' => 'Live session title cannot be empty'];
    }
    if ($dateLabel === '') {
        return ['ok' => false, 'error' => 'Date info cannot be empty'];
    }
    if ($timeLabel === '') {
        return ['ok' => false, 'error' => 'Time cannot be empty'];
    }

    $image = nt_validate_image_url($rawImage);
    if ($image === null) {
        return ['ok' => false, 'error' => 'Invalid thumbnail URL (must start with https://, http://, or /)'];
    }

    $streamUrl = '';
    if ($rawStreamUrl !== '') {
        $validStream = nt_validate_url($rawStreamUrl);
        if ($validStream === null) {
            return ['ok' => false, 'error' => 'Invalid optional stream URL'];
        }
        $streamUrl = $validStream;
    }

    $status = stripos($dateLabel, 'started') !== false ? 'live' : 'upcoming';

    return [
        'ok' => true,
        'live' => [
            'id' => nt_generate_id(),
            'title' => $title,
            'date_label' => $dateLabel,
            'time_label' => $timeLabel,
            'image' => $image,
            'subject' => '',
            'schedule' => $dateLabel . ' · ' . $timeLabel,
            'status' => $status,
            'url' => $streamUrl,
        ],
    ];
}

/**
 * Parse a "Title | Video/Duration/Type | Thumbnail URL [| Link URL]" line for subject/folder items.
 * Handles titles that contain "|" (e.g. "Life Processes | L2 | 1:43:19 | https://...").
 *
 * @return array{ok: true, item: array{id: string, type: string, title: string, badge: string, image: string, url: string}}|array{ok: false, error: string}
 */
function nt_parse_content_item_line(string $line, string $defaultType = 'video'): array
{
    $parts = array_map('trim', explode('|', $line));
    if (count($parts) < 3) {
        return ['ok' => false, 'error' => 'Expected at least 3 parts: Title | Video or Duration | Thumbnail URL'];
    }

    $lastIdx = count($parts) - 1;
    $hasExtraLink = count($parts) >= 4
        && nt_validate_url($parts[$lastIdx]) !== null
        && nt_validate_image_url($parts[$lastIdx - 1]) !== null;

    $url = $hasExtraLink ? (string) nt_validate_url(array_pop($parts)) : '';
    $rawImage = (string) array_pop($parts);
    $image = nt_validate_image_url($rawImage);
    if ($image === null) {
        return ['ok' => false, 'error' => 'Invalid thumbnail URL (must start with https://, http://, or /)'];
    }

    $badge = (string) array_pop($parts);
    $title = trim(implode(' | ', $parts));

    if ($title === '') {
        return ['ok' => false, 'error' => 'Lecture/item title cannot be empty'];
    }
    if ($badge === '') {
        return ['ok' => false, 'error' => 'Type or duration label cannot be empty'];
    }

    $type = $defaultType;
    if (stripos($badge, 'pdf') !== false) {
        $type = 'pdf';
    } elseif (stripos($badge, 'test') !== false) {
        $type = 'test';
    } elseif (stripos($badge, 'video') !== false || preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $badge) === 1) {
        $type = 'video';
    }

    return [
        'ok' => true,
        'item' => [
            'id' => nt_generate_id(),
            'type' => $type,
            'title' => $title,
            'badge' => $badge,
            'image' => $image,
            'url' => $url,
        ],
    ];
}

/**
 * Load all batches from the JSON store.
 *
 * @return array<int, array<string, mixed>>
 */
function nt_load_batches(): array
{
    if (!is_file(NT_DATA_FILE)) {
        return [];
    }

    $fp = fopen(NT_DATA_FILE, 'rb');
    if ($fp === false) {
        return [];
    }

    $raw = '';
    if (flock($fp, LOCK_SH)) {
        $raw = stream_get_contents($fp) ?: '';
        flock($fp, LOCK_UN);
    }
    fclose($fp);

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return [];
    }

    $batches = [];
    foreach ($decoded as $item) {
        if (
            is_array($item)
            && isset($item['title'], $item['tag'], $item['image'])
            && is_string($item['title'])
            && is_string($item['tag'])
            && is_string($item['image'])
        ) {
            $batches[] = nt_normalize_batch($item);
        }
    }

    return $batches;
}

/**
 * Find the array index of a record with a matching 'id' key.
 *
 * @param array<int, array<string, mixed>> $items
 */
function nt_find_item_index(array $items, string $id): ?int
{
    foreach ($items as $index => $item) {
        if (($item['id'] ?? '') === $id) {
            return $index;
        }
    }
    return null;
}

/**
 * Find the array index of a batch by its ID.
 *
 * @param array<int, array<string, mixed>> $batches
 */
function nt_find_batch_index(array $batches, string $id): ?int
{
    return nt_find_item_index($batches, $id);
}

/**
 * Parse a comma-separated folder path string into non-empty folder IDs.
 *
 * @return array<int, string>
 */
function nt_parse_folder_path(string $rawPath): array
{
    $parts = array_map('trim', explode(',', $rawPath));
    return array_values(array_filter($parts, static fn(string $p): bool => $p !== ''));
}

/**
 * Walk nested folders along a path of folder IDs and return the breadcrumb trail.
 *
 * @param array<int, array<string, mixed>> $folders
 * @param array<int, string> $pathIds
 * @return array{ok: bool, trail: array<int, array<string, mixed>>, current: ?array<string, mixed>}
 */
function nt_resolve_folder_trail(array $folders, array $pathIds): array
{
    $trail = [];
    $pool = $folders;
    $current = null;

    foreach ($pathIds as $fid) {
        $idx = nt_find_item_index($pool, $fid);
        if ($idx === null) {
            return ['ok' => false, 'trail' => [], 'current' => null];
        }
        $current = $pool[$idx];
        $trail[] = $current;
        $pool = is_array($current['folders'] ?? null) ? $current['folders'] : [];
    }

    return ['ok' => true, 'trail' => $trail, 'current' => $current];
}

/**
 * Mutate a target folder node at the given path of folder IDs.
 *
 * @param array<int, array<string, mixed>> $folders
 * @param array<int, string> $pathIds
 * @param callable(array<string, mixed>&): void $mutator
 */
function nt_mutate_folder_at_path(array &$folders, array $pathIds, callable $mutator): bool
{
    if ($pathIds === []) {
        return false;
    }
    $head = array_shift($pathIds);
    $idx = nt_find_item_index($folders, $head);
    if ($idx === null) {
        return false;
    }
    if ($pathIds === []) {
        $mutator($folders[$idx]);
        return true;
    }
    if (!isset($folders[$idx]['folders']) || !is_array($folders[$idx]['folders'])) {
        return false;
    }
    return nt_mutate_folder_at_path($folders[$idx]['folders'], $pathIds, $mutator);
}

/**
 * Determine whether a folder represents lecture video content rather than PDFs/tests.
 */
function nt_is_lecture_folder(string $folderTitle): bool
{
    return stripos($folderTitle, 'lecture') !== false;
}

/**
 * Ensure container pdfs/videos/tests counters are at least the count of stored items.
 *
 * @param array<string, mixed> $container
 */
function nt_sync_item_counts(array &$container): void
{
    $items = is_array($container['items'] ?? null) ? $container['items'] : [];
    foreach (['pdf' => 'pdfs', 'video' => 'videos', 'test' => 'tests'] as $typeKey => $countField) {
        $matched = count(array_filter($items, static fn(array $r): bool => ($r['type'] ?? '') === $typeKey));
        if ($matched > (int) ($container[$countField] ?? 0)) {
            $container[$countField] = $matched;
        }
    }
}

/**
 * Look up an M3U8 lecture or live session by ID for the dedicated player screen.
 *
 * @param array<int, array<string, mixed>> $batches
 * @return array{title: string, stream: string, poster: string, badge: string, batch_title: string, context: string, back_url: string}|null
 */
function nt_find_m3u8_target(
    array $batches,
    string $batchId,
    string $subjectId = '',
    string $pathStr = '',
    string $itemId = '',
    string $liveId = ''
): ?array {
    $bIdx = nt_find_batch_index($batches, $batchId);
    if ($bIdx === null) {
        return null;
    }
    $batch = $batches[$bIdx];

    if ($liveId !== '') {
        $lIdx = nt_find_item_index($batch['live'], $liveId);
        if ($lIdx === null) {
            return null;
        }
        $session = $batch['live'][$lIdx];
        if (!nt_is_m3u8_url($session['url'])) {
            return null;
        }
        $badge = $session['status'] === 'live' ? 'LIVE NOW' : ($session['time_label'] !== '' ? $session['time_label'] : 'Live');
        return [
            'title' => $session['title'],
            'stream' => $session['url'],
            'poster' => $session['image'],
            'badge' => $badge,
            'batch_title' => $batch['detail_title'],
            'context' => 'Live Class',
            'back_url' => '/batch.php?' . http_build_query(['id' => $batchId, 'tab' => 'live']),
        ];
    }

    if ($subjectId === '' || $itemId === '') {
        return null;
    }

    $sIdx = nt_find_item_index($batch['subjects'], $subjectId);
    if ($sIdx === null) {
        return null;
    }
    $subject = $batch['subjects'][$sIdx];
    $contextParts = [$subject['title']];
    $itemsPool = $subject['items'];
    $backParams = ['id' => $batchId, 'tab' => 'content', 'subject' => $subjectId];

    $pathIds = nt_parse_folder_path($pathStr);
    if ($pathIds !== []) {
        $resolved = nt_resolve_folder_trail($subject['folders'], $pathIds);
        if (!$resolved['ok'] || $resolved['current'] === null) {
            return null;
        }
        foreach ($resolved['trail'] as $fld) {
            $contextParts[] = $fld['title'];
        }
        $itemsPool = $resolved['current']['items'];
        $backParams['path'] = implode(',', $pathIds);
    }

    $iIdx = nt_find_item_index($itemsPool, $itemId);
    if ($iIdx === null) {
        return null;
    }
    $item = $itemsPool[$iIdx];
    if (!nt_is_m3u8_url($item['url'])) {
        return null;
    }

    return [
        'title' => $item['title'],
        'stream' => $item['url'],
        'poster' => $item['image'],
        'badge' => $item['badge'] !== '' ? $item['badge'] : 'Video',
        'batch_title' => $batch['detail_title'],
        'context' => implode(' › ', $contextParts),
        'back_url' => '/batch.php?' . http_build_query($backParams),
    ];
}

/**
 * Persist batches atomically to the JSON store.
 *
 * @param array<int, array<string, mixed>> $batches
 */
function nt_save_batches(array $batches): bool
{
    $dir = dirname(NT_DATA_FILE);
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return false;
    }

    $encoded = json_encode(
        array_values($batches),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    );
    if ($encoded === false) {
        return false;
    }

    $tmp = $dir . '/.batches.' . bin2hex(random_bytes(6)) . '.tmp';
    if (file_put_contents($tmp, $encoded . "\n", LOCK_EX) === false) {
        return false;
    }

    if (!rename($tmp, NT_DATA_FILE)) {
        @unlink($tmp);
        return false;
    }

    return true;
}

/**
 * Resolve dot accent color for a batch tag while staying true to the card theme.
 */
function nt_tag_color(string $tag): string
{
    $normalized = strtolower(trim($tag));
    $palette = [
        'trending' => '#D9A520',
        'class 10th' => '#D9A520',
        'class 9th' => '#D9A520',
        'class 11th' => '#0D9488',
        'class 12th' => '#0D9488',
        'new' => '#0D9488',
    ];

    return $palette[$normalized] ?? '#D9A520';
}

/**
 * Recursively collect selectable Subject/Folder targets for moving completed live sessions.
 *
 * @param array<string, mixed> $batch
 * @return array<int, array{value: string, label: string}>
 */
function nt_collect_batch_folder_options(array $batch): array
{
    $options = [];
    $walk = static function (array $folders, string $subId, string $prefix, array $pathIds) use (&$walk, &$options): void {
        foreach ($folders as $fld) {
            if (!is_array($fld) || empty($fld['id']) || empty($fld['title'])) {
                continue;
            }
            $nextPath = array_merge($pathIds, [$fld['id']]);
            $label = $prefix . ' › ' . $fld['title'];
            $options[] = [
                'value' => $subId . '|' . implode(',', $nextPath),
                'label' => $label,
            ];
            if (!empty($fld['folders']) && is_array($fld['folders'])) {
                $walk($fld['folders'], $subId, $label, $nextPath);
            }
        }
    };

    foreach (($batch['subjects'] ?? []) as $sub) {
        if (!is_array($sub) || empty($sub['id']) || empty($sub['title'])) {
            continue;
        }
        $subFolders = is_array($sub['folders'] ?? null) ? $sub['folders'] : [];
        if ($subFolders === []) {
            $options[] = [
                'value' => $sub['id'] . '|',
                'label' => $sub['title'] . ' (Subject)',
            ];
        } else {
            $walk($subFolders, (string) $sub['id'], (string) $sub['title'], []);
        }
    }

    return $options;
}
