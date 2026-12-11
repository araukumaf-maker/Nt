<?php
declare(strict_types=1);

$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$normalized = '/' . ltrim($uriPath, '/');

// Block private storage, includes, dotfiles, and router itself.
if (
    preg_match('#^/(data|includes)(/|$)#', $normalized) === 1
    || preg_match('#(^|/)\.#', $normalized) === 1
    || $normalized === '/router.php'
) {
    http_response_code(403);
    echo '403 Forbidden';
    return true;
}

if ($normalized === '/' || $normalized === '/index.php') {
    require __DIR__ . '/index.php';
    return true;
}

if ($normalized === '/batch' || $normalized === '/batch/' || $normalized === '/batch.php') {
    require __DIR__ . '/batch.php';
    return true;
}

if ($normalized === '/player' || $normalized === '/player/' || $normalized === '/player.php') {
    require __DIR__ . '/player.php';
    return true;
}

if ($normalized === '/admin' || $normalized === '/admin/' || $normalized === '/admin.php') {
    require __DIR__ . '/admin.php';
    return true;
}

// Serve static files under /assets safely.
if (str_starts_with($normalized, '/assets/')) {
    $assetsRoot = realpath(__DIR__ . '/assets');
    $target = realpath(__DIR__ . $normalized);
    if ($assetsRoot !== false && $target !== false && str_starts_with($target, $assetsRoot . DIRECTORY_SEPARATOR) && is_file($target)) {
        return false;
    }
}

http_response_code(404);
echo '404 Not Found';
return true;
