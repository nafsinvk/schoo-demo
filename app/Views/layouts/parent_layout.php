<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= \App\Core\Csrf::metaTag() ?>
    <title><?= defined('APP_NAME') ? APP_NAME : 'Parent Portal'; ?></title>
    
    <!-- PWA Meta Tags -->
    <meta name="theme-color" content="#2A46E0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="<?= htmlspecialchars(APP_SHORT_NAME) ?>">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="application-name" content="<?= htmlspecialchars(APP_SHORT_NAME) ?>">
    
    <!-- Icons -->
    <link href="/assets/icons/favicon.ico" rel="icon">
    <link href="/assets/icons/favicon-16x16.png" rel="icon" sizes="16x16" type="image/png">
    <link href="/assets/icons/favicon-32x32.png" rel="icon" sizes="32x32" type="image/png">
    <link href="/assets/icons/apple-touch-icon.png" rel="apple-touch-icon">
    <link href="/assets/icons/android-chrome-192x192.png" rel="icon" sizes="192x192" type="image/png">
    <link href="/assets/icons/android-chrome-512x512.png" rel="icon" sizes="512x512" type="image/png">
    
    <!-- PWA Manifest -->
    <link rel="manifest" href="/manifest-parent.json">
    
    <!-- Bootstrap first, then tokens.css. The order matters: tokens.css ends with a
         bridge that points Bootstrap's own --bs-* variables at our palette, and both
         files declare them on :root. Loading tokens first let Bootstrap's stock values
         win, so every .bg-warning, .text-primary and badge in the admin quietly kept
         Bootstrap's colours — invisible while our brand was also a blue. -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= asset_url('css/tokens.css') ?>">

    <link rel="stylesheet" href="<?= asset_url('css/style.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('css/parent.css') ?>">
    
    <link rel="stylesheet" media="print" href="<?= asset_url('css/print.css') ?>">
    <link rel="stylesheet" media="print" href="<?= asset_url('css/receipt-print.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="<?= asset_url('css/ui.css') ?>">
</head>
<body>
    <!-- Parent Navigation Bar -->
     <nav class="navbar navbar-expand-lg navbar-dark" style="background-color: var(--primary-color);">
        <div class="container">
            <a class="navbar-brand" href="/parent/dashboard">
                <?= APP_NAME; ?> Parent Portal
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#parentNavbar">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="parentNavbar">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link <?= str_contains($_SERVER['REQUEST_URI'], '/parent/dashboard') ? 'active' : ''; ?>" href="/parent/dashboard">Dashboard</a>
                    </li>
                    <!-- --- NEW: Payment History Menu Item 
                    <li class="nav-item">
                        <a class="nav-link <?= str_contains($_SERVER['REQUEST_URI'], '/parent/payment/history') ? 'active' : ''; ?>" href="/parent/payment/history">Payment History</a>
                    </li>--- -->
                    <!-- --- END NEW --- -->
                    <li class="nav-item">
                        
                        <?php if (isset($is_quickpay) && !$is_quickpay):?>
                        <a class="nav-link" href="/parent/logout?isquickay=true">Logout</a>
                        
                        <?php else:?>
                        <a class="nav-link" href="/parent/logout">Logout</a>
                        <?php endif;?>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Main Content Area -->
    <main class="container my-4">
        <?= $contentToLayout; ?>
    </main>
    <script>
        // --- NEW: Keep menu item active based on path ---
        document.addEventListener('DOMContentLoaded', function() {
            const currentUri = window.location.pathname;
            document.querySelectorAll('.navbar-nav .nav-link').forEach(link => {
                const linkHref = link.getAttribute('href');
                if (currentUri.startsWith(linkHref) && linkHref !== '/') { // Match start of path, but not just root
                     link.classList.add('active');
                } else if (currentUri === '/' && linkHref === '/parent/dashboard') { // Default dashboard if at root
                    link.classList.add('active');
                }
            });
        });
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- PWA Service Worker Registration -->
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('/sw.js')
                    .then(reg => console.log('Service Worker registered'))
                    .catch(err => console.log('Service Worker registration failed:', err));
            });
        }
    </script>
</body>
</html>