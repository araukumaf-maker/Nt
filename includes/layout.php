<?php
declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/storage.php';

/**
 * Send common HTTP security and content headers.
 */
function nt_send_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

/**
 * Render the opening HTML document shell.
 */
function nt_render_head(string $title): void
{
    nt_send_headers();
    $escapedTitle = nt_e($title);
    echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{$escapedTitle}</title>
    <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>
HTML;
}

/**
 * Render the site top navigation bar.
 */
function nt_render_topbar(string $rightHtml = '', string $searchHtml = '', string $theme = 'light'): void
{
    $siteName = nt_e(NT_SITE_NAME);
    $searchSlot = $searchHtml !== ''
        ? '<div class="topbar-search-slot">' . $searchHtml . '</div>'
        : '';

    if ($theme === 'course-dark') {
        $headerClass = 'topbar topbar-dark';
        $brandHtml = <<<HTML
        <a href="/" class="brand brand-logo-link" aria-label="{$siteName} Home">
            <img src="/assets/uploads/next-toppers-logo.jpg" alt="Next Toppers" class="brand-logo-img">
        </a>
HTML;
    } else {
        $headerClass = 'topbar';
        $brandHtml = <<<HTML
        <a href="/" class="brand" aria-label="{$siteName} Home">
            <span class="brand-badge" aria-hidden="true">NT</span>
            <span class="brand-text">NTabhay<span class="brand-tld">.cc</span></span>
        </a>
HTML;
    }

    echo <<<HTML
<header class="{$headerClass}">
    <div class="container topbar-inner">
        {$brandHtml}
        {$searchSlot}
        <div class="topbar-actions">{$rightHtml}</div>
    </div>
</header>
HTML;
}

/**
 * Render the closing HTML document shell.
 */
function nt_render_footer(bool $showAdminLink = false): void
{
    $year = date('Y');
    $siteName = nt_e(NT_SITE_NAME);
    $adminLink = $showAdminLink
        ? '<a href="/admin.php" class="footer-admin-link">Admin Panel</a>'
        : '<a href="/" class="footer-admin-link">Back to Batches</a>';

    $bgScript = $showAdminLink
        ? '<script src="/assets/js/bg-audio.js"></script>'
        : '';

    echo <<<HTML
<footer class="site-footer">
    <div class="container footer-inner">
        <span>&copy; {$year} {$siteName}</span>
        {$adminLink}
    </div>
</footer>
{$bgScript}
</body>
</html>
HTML;
}
