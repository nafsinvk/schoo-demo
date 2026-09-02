<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= \App\Core\Csrf::metaTag() ?>
    <title><?= defined('APP_NAME') ? APP_NAME . ' - Teacher Portal' : 'Teacher Portal'; ?></title>
    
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
    <link rel="manifest" href="/manifest-teacher.json">
    
    <!-- Bootstrap first, then tokens.css. The order matters: tokens.css ends with a
         bridge that points Bootstrap's own --bs-* variables at our palette, and both
         files declare them on :root. Loading tokens first let Bootstrap's stock values
         win, so every .bg-warning, .text-primary and badge in the admin quietly kept
         Bootstrap's colours — invisible while our brand was also a blue. -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= asset_url('css/tokens.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('css/style.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('css/teacher-mobile.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="<?= asset_url('css/ui.css') ?>">
</head>
<body class="teacher-app">
    <?php
    /**
     * The app bar. Views declare what belongs in it by setting $appBar before they emit
     * any markup — View::render() includes the view and this layout in the same scope, so
     * whatever the view sets is visible here.
     *
     *   $appBar = [
     *       'title'    => 'Pending Fees',            // required to show anything but the logo
     *       'subtitle' => $class['name'],            // optional second line
     *       'back'     => '/teacher/class/12',       // optional; renders the back chevron
     *       'actions'  => [                          // optional; folded into the ⋮ menu
     *           ['label' => 'Download PDF', 'href' => '…', 'icon' => 'fa-file-pdf', 'target' => '_blank'],
     *       ],
     *   ];
     *
     * Keeping this in one place is the point: every screen used to carry its own dark
     * header card and its own full-width "Back to …" button, which is what made the
     * portal feel like a set of unrelated web pages rather than one app.
     */
    $bar        = $appBar ?? [];
    $barTitle   = $bar['title']    ?? null;
    $barSub     = $bar['subtitle'] ?? null;
    $barBack    = $bar['back']     ?? null;
    $barActions = $bar['actions']  ?? [];
    ?>
    <header class="app-bar">
        <?php if ($barBack): ?>
            <!--
                Sub-screens carry the way back and the name of the screen. The brand mark
                is deliberately not repeated here: it belongs on the home screen, and
                three elements plus a wide lockup will not fit a 390px bar.
            -->
            <a href="<?= htmlspecialchars($barBack); ?>" class="app-bar-back" aria-label="Back">
                <i class="fas fa-chevron-left"></i>
            </a>

            <div class="app-bar-titles">
                <span class="app-bar-title"><?= htmlspecialchars($barTitle ?? APP_NAME); ?></span>
                <?php if ($barSub): ?>
                    <span class="app-bar-sub"><?= htmlspecialchars($barSub); ?></span>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <!--
                Home screen: the brand lockup. logo.png is a green-on-transparent
                wordmark, so it is knocked out to white in CSS to read against this bar —
                the standard reversed treatment. Sized by height so its 600x97 proportions
                are kept rather than squashed into a square button.
            -->
            <a href="/teacher/dashboard" class="app-bar-brand" aria-label="<?= htmlspecialchars(APP_NAME); ?>">
                <img src="<?= APP_URL; ?>assets/brand/mark.svg" alt="" width="26" height="26">
                  <span class="app-bar-wordmark"><?= htmlspecialchars(APP_NAME); ?></span>
            </a>
        <?php endif; ?>

        <div class="dropdown">
            <button class="app-bar-menu" type="button" data-bs-toggle="dropdown"
                    data-bs-display="static" aria-label="Menu" aria-expanded="false">
                <i class="fas fa-ellipsis-vertical"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end app-bar-dropdown">
                <?php foreach ($barActions as $action): ?>
                    <li>
                        <a class="dropdown-item" href="<?= htmlspecialchars($action['href']); ?>"
                           <?= !empty($action['target']) ? 'target="' . htmlspecialchars($action['target']) . '"' : ''; ?>>
                            <i class="fas <?= htmlspecialchars($action['icon'] ?? 'fa-circle-chevron-right'); ?>"></i>
                            <?= htmlspecialchars($action['label']); ?>
                        </a>
                    </li>
                <?php endforeach; ?>
                <?php if ($barActions): ?><li><hr class="dropdown-divider"></li><?php endif; ?>
                <li><a class="dropdown-item" href="/teacher/dashboard"><i class="fas fa-chalkboard-user"></i>My Classes</a></li>
                <li><a class="dropdown-item" href="/teacher/logout"><i class="fas fa-right-from-bracket"></i>Logout</a></li>
            </ul>
        </div>
    </header>

    <!-- Impersonation Banner -->
    <?php if (\App\Core\Session::has('is_impersonating')): ?>
        <div id="impersonation-bar" style="position:sticky;top:0;z-index:1050;background:#d63384;color:#fff;text-align:center;padding:8px 16px;font-size:0.85rem;box-shadow:0 2px 4px rgba(0,0,0,.2);">
            <i class="fas fa-user-secret me-1"></i>
            <strong><?= htmlspecialchars(\App\Core\Session::get('impersonating_admin_username')); ?></strong>
            logged in as
            <strong><?= htmlspecialchars(\App\Core\Session::get('staff_name')); ?></strong>
            <a href="/teacher/return-to-admin" class="btn btn-sm btn-light ms-3" style="font-size:0.8rem;">
                <i class="fas fa-arrow-left me-1"></i>Return to Admin
            </a>
        </div>
    <?php endif; ?>

    <!-- Main Content Area -->
    <main class="app-main">
        <!-- Flash Messages -->
        <?php if ($message = \App\Core\Session::flash('message')): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message); ?></div>
        <?php endif; ?>
        <?php if ($error = \App\Core\Session::flash('error')): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <?= $contentToLayout; // This is where the specific view content goes ?>
    </main>

    <!-- Hidden on phones: an app does not put a copyright line under every screen. -->
    <footer class="app-footer text-center text-muted py-3 mt-auto">
        <small>&copy; <?= date('Y'); ?> <?= APP_NAME; ?>. All Rights Reserved.</small>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- PWA Installation Script -->
    <script>
        // Register Service Worker
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('/sw.js')
                    .then((registration) => {
                        console.log('Service Worker registered successfully:', registration.scope);
                        
                        // Check for updates
                        registration.addEventListener('updatefound', () => {
                            const newWorker = registration.installing;
                            newWorker.addEventListener('statechange', () => {
                                if (newWorker.state === 'installed' && navigator.serviceWorker.controller) {
                                    // New service worker available, show update notification
                                    if (confirm('A new version is available! Reload to update?')) {
                                        newWorker.postMessage({ type: 'SKIP_WAITING' });
                                        window.location.reload();
                                    }
                                }
                            });
                        });
                    })
                    .catch((error) => {
                        console.log('Service Worker registration failed:', error);
                    });
            });
        }

        // PWA Install Prompt
        let deferredPrompt;
        const installButton = document.createElement('button');
        installButton.innerHTML = '<i class=\"fas fa-download me-2\"></i>Install App';
        installButton.className = 'btn btn-primary btn-sm position-fixed';
        installButton.style.cssText = 'bottom: 20px; right: 20px; z-index: 1000; box-shadow: 0 4px 12px rgba(0,0,0,0.15); display: none;';

        window.addEventListener('beforeinstallprompt', (e) => {
            e.preventDefault();
            deferredPrompt = e;
            
            // Show install button
            installButton.style.display = 'block';
            document.body.appendChild(installButton);
            
            installButton.addEventListener('click', async () => {
                if (deferredPrompt) {
                    deferredPrompt.prompt();
                    const { outcome } = await deferredPrompt.userChoice;
                    console.log(`User response to install prompt: ${outcome}`);
                    deferredPrompt = null;
                    installButton.style.display = 'none';
                }
            });
        });

        // Hide install button if already installed
        window.addEventListener('appinstalled', () => {
            console.log('PWA was installed');
            installButton.style.display = 'none';
            deferredPrompt = null;
        });

        // iOS Safari specific: Show instructions
        const isIos = () => {
            const userAgent = window.navigator.userAgent.toLowerCase();
            return /iphone|ipad|ipod/.test(userAgent);
        };

        const isInStandaloneMode = () => ('standalone' in window.navigator) && (window.navigator.standalone);

        if (isIos() && !isInStandaloneMode() && !localStorage.getItem('iosInstallPromptShown')) {
            setTimeout(() => {
                if (confirm('Install this app on your iPhone: tap Share button and then \"Add to Home Screen\"')) {
                    localStorage.setItem('iosInstallPromptShown', 'true');
                }
            }, 3000);
        }
    </script>
    <script src="/js/student-photo.js"></script>
</body>
</html>