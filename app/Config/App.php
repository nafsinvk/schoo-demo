<?php
// app/Config/App.php

// Use getenv to read from .env
// The product name. Set APP_NAME in .env to rebrand the whole application — page titles,
// e-mails, receipts, PDFs and the PWA manifest all read from here rather than repeating a
// literal, so a new deployment needs no code change.
define('APP_NAME', $_ENV['APP_NAME'] ?? 'Schoo');

// The institution this deployment serves, shown on documents addressed to families.
define('APP_INSTITUTION', $_ENV['APP_INSTITUTION'] ?? 'Demo School');

// Short name for the phone home screen, where long titles are truncated.
define('APP_SHORT_NAME', $_ENV['APP_SHORT_NAME'] ?? APP_NAME);

// The public site. Used to build absolute links in outgoing mail.
define('APP_DOMAIN', $_ENV['APP_DOMAIN'] ?? parse_url(rtrim($_ENV['APP_URL'] ?? '', '/'), PHP_URL_HOST) ?: 'schoo.ae');
define('APP_URL', ($_ENV['APP_URL'] ?? '') ?: 'https://demo.schoo.ae/'); // Fallback if not in .env
// rtrim: APP_URL carries a trailing slash, which produced "…com//public/uploads/…".
// Apache collapses the double slash, but it 404s on other servers and in e-mail clients.
define('LOGO_PATH', rtrim(APP_URL, '/') . '/public/uploads/logo.png');

// The same logo as a filesystem path, for PDFs.
//
// LOGO_PATH is a URL, which is right for a browser and wrong for dompdf: rendering a
// PDF then makes the server issue an HTTP request back to its own public address for
// the image. On a multi-worker host that is merely a wasted round trip; on a single
// worker it deadlocks, and anywhere the server cannot resolve or reach its own domain
// it hangs until the socket times out. Two attendance templates also gated the logo on
// file_exists(LOGO_PATH), which is always false for an http:// string — so those PDFs
// silently rendered with no logo at all.
define('LOGO_FILE', dirname(__DIR__, 2) . '/public/uploads/logo.png');
// Falls back to the URL if the file is missing, so a bad deploy loses the logo rather
// than the whole PDF.
define('LOGO_PDF_SRC', is_file(LOGO_FILE) ? LOGO_FILE : LOGO_PATH);
date_default_timezone_set(($_ENV['APP_TIMEZONE'] ?? '') ?: 'UTC');
// Email settings from .env
define('MAIL_HOST', $_ENV['MAIL_HOST']);
define('MAIL_USERNAME', $_ENV['MAIL_USERNAME']);
define('MAIL_PASSWORD', $_ENV['MAIL_PASSWORD']);
define('MAIL_PORT', ($_ENV['MAIL_PORT'] ?? '') ?: 587); // Default to 587 if not set
define('MAIL_ENCRYPTION', ($_ENV['MAIL_ENCRYPTION'] ?? '') ?: 'tls'); // Default to TLS
define('MAIL_FROM_EMAIL', ($_ENV['MAIL_FROM_EMAIL'] ?? '') ?: 'noreply@' . APP_DOMAIN); // Default sender
define('MAIL_FROM_NAME', ($_ENV['MAIL_FROM_NAME'] ?? '') ?: APP_INSTITUTION); // Default sender name

define('APP_CURRENCY_SYMBOL', 'BHD '); // Or '€', '£', '₹', etc.
define('APP_CURRENCY_CODE', 'BHD'); // e.g., 'USD', 'EUR', 'GBP' (optional, for context)


/**
 * A URL for a local asset, versioned by the file's own modification time.
 *
 *     <link rel="stylesheet" href="<?= asset_url('css/tokens.css') ?>">
 *     -> https://demo.schoo.ae/css/tokens.css?v=1756704412
 *
 * Two problems this solves at once. Without any version, a deployment that changes CSS
 * reaches returning visitors as a half-applied redesign, because their browser keeps
 * serving the copy it already has. With ?v=time(), which one stylesheet was using, the
 * URL changes on every request and the file is never cached at all.
 *
 * mtime changes exactly when the file does, which is the behaviour wanted in both cases.
 */
function asset_url(string $path): string
{
    $path = ltrim($path, '/');
    $file = dirname(__DIR__, 2) . '/' . $path;
    $url  = rtrim(APP_URL, '/') . '/' . $path;

    return is_file($file) ? $url . '?v=' . filemtime($file) : $url;
}
