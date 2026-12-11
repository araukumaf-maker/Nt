<?php
declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}

define('NT_SITE_NAME', 'NTabhay.cc');
define('NT_DATA_FILE', __DIR__ . '/../data/batches.json');
define('NT_UPLOADS_DIR', __DIR__ . '/../assets/uploads');
define('NT_UPLOADS_URL_PREFIX', '/assets/uploads');
define('NT_MAX_UPLOAD_BYTES', 8 * 1024 * 1024);
define('NT_MAX_PDF_BYTES', 25 * 1024 * 1024);

// Change this password before deploying publicly (or set NTABHAY_ADMIN_PASSWORD env var).
// Supports either a plain string or a password_hash() value ($2y$ / $argon2).
define('NT_ADMIN_PASSWORD', getenv('NTABHAY_ADMIN_PASSWORD') ?: 'admin123');
