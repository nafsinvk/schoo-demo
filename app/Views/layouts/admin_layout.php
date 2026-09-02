<!-- app/Views/layouts/admin_layout.php -->
<?php
use App\Core\Session;
use App\Models\AdmissionEnquiryModel;
use App\Models\EnquiryModel;
use App\Models\TerminationModel;
use App\Config\Database;

// Only render this admin layout if the user role is 'admin'
if (Session::get('user_role') == 'parent') {
    // Optional: Redirect non-admins away, or just show a blank page.
    // For a parent accidentally landing here, a redirect is best.
    header('Location: /parent/dashboard');
    exit();
}

// Pending termination count — shown in nav badge and alert banner
try {
    $_pendingTermCount = (new TerminationModel(Database::getConnection()))->countPending();
} catch (\Throwable $e) {
    $_pendingTermCount = 0;
}

// New registrations + enquiries counts — shown in nav badges
try {
    $_db = Database::getConnection();
    $_newRegistrationCount = (new AdmissionEnquiryModel($_db))->countNew();
    $_newEnquiryCount      = (new EnquiryModel($_db))->countNew();
} catch (\Throwable $e) {
    $_newRegistrationCount = 0;
    $_newEnquiryCount      = 0;
}
?>  
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= \App\Core\Csrf::metaTag() ?>
    <title><?= defined('APP_NAME') ? APP_NAME : 'Admin Panel'; ?></title>
    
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
    <link rel="manifest" href="/manifest-admin.json">
    
    <!-- Bootstrap first, then tokens.css. The order matters: tokens.css ends with a
         bridge that points Bootstrap's own --bs-* variables at our palette, and both
         files declare them on :root. Loading tokens first let Bootstrap's stock values
         win, so every .bg-warning, .text-primary and badge in the admin quietly kept
         Bootstrap's colours — invisible while our brand was also a blue. -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= asset_url('css/tokens.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('css/style.css') ?>">
    <?php if (!empty($page_extra_css)): ?>
    <link rel="stylesheet" href="<?= APP_URL . htmlspecialchars($page_extra_css, ENT_QUOTES); ?>">
    <?php endif; ?>
    <link rel="stylesheet" media="print" href="<?= asset_url('css/print.css') ?>">
    <link rel="stylesheet" media="print" href="<?= asset_url('css/receipt-print.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= asset_url('css/ui.css') ?>">

    <!-- Removed inline style block -->
</head>
<body>
    <!-- Hamburger Menu Button -->
    <button class="hamburger-menu" id="menuToggleBtn" aria-label="Toggle navigation">
        <i class="fas fa-bars"></i>
    </button>

    <!-- Sidebar -->
    <nav class="sidebar" id="mainSidebar">
        <div class="sidebar-header">
            <h3><a href="<?= APP_URL; ?>admin/fees"><?= APP_NAME; ?></a></h3>
            <button class="sidebar-close-btn" id="sidebarCloseBtn" aria-label="Close sidebar">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <!-- Search — stays fixed, above the scrollable menu -->
        <div class="sidebar-search-wrap">
            <i class="fas fa-search search-icon"></i>
            <input type="search" id="sidebarSearch" placeholder="Search menu…" autocomplete="off" spellcheck="false">
        </div>
        <p class="sidebar-no-results" id="sidebarNoResults">No results found.</p>

        <div id="sidebarMenu">

            <!-- Overview -->
            <button class="nav-section" type="button" data-bs-toggle="collapse" data-bs-target="#grp-overview" aria-expanded="true" aria-controls="grp-overview">
                Overview <i class="fas fa-chevron-down nav-chevron"></i>
            </button>
            <ul class="nav-group collapse show" id="grp-overview">
                <li><a href="<?= APP_URL; ?>admin/fees"
                       class="<?= str_contains($_SERVER['REQUEST_URI'], 'admin/fees') ? 'active' : ''; ?>"
                       data-desc="search students fees quick pay lookup">
                    <i class="fas fa-search-dollar me-2"></i>Fee Search</a></li>
                <li><a href="<?= APP_URL; ?>admin/dashboard"
                       class="<?= str_contains($_SERVER['REQUEST_URI'], 'admin/dashboard') ? 'active' : ''; ?>"
                       data-desc="charts stats summary analytics overview">
                    <i class="fas fa-chart-bar me-2"></i>Analytics</a></li>
            </ul>

            <!-- Students -->
            <button class="nav-section" type="button" data-bs-toggle="collapse" data-bs-target="#grp-students" aria-expanded="true" aria-controls="grp-students">
                Students <i class="fas fa-chevron-down nav-chevron"></i>
            </button>
            <ul class="nav-group collapse show" id="grp-students">
                <li><a href="<?= APP_URL; ?>admin/students/active"
                       class="<?= str_contains($_SERVER['REQUEST_URI'], 'admin/students/active') ? 'active' : ''; ?>"
                       data-desc="enrolled students list all active registered">
                    <i class="fas fa-users me-2"></i>Active Students</a></li>
                <li><a href="<?= APP_URL; ?>admin/students/pending"
                       class="<?= str_contains($_SERVER['REQUEST_URI'], 'admin/students/pending') ? 'active' : ''; ?>"
                       data-desc="waiting approval new registrations unconfirmed">
                    <i class="fas fa-user-clock me-2"></i>Pending Students</a></li>
                <li><a href="/admin/terminations"
                       class="<?= str_contains($_SERVER['REQUEST_URI'], '/admin/terminations') ? 'active' : ''; ?>"
                       data-desc="termination requests withdrawal end enrollment cancel">
                    <i class="fas fa-user-times me-2"></i>Terminations
                    <?php if ($_pendingTermCount > 0): ?>
                        <span class="badge bg-danger ms-1"><?= $_pendingTermCount; ?></span>
                    <?php endif; ?>
                </a></li>
                <li><a href="/admin/registrations"
                       class="<?= str_contains($_SERVER['REQUEST_URI'], '/admin/registrations') ? 'active' : ''; ?>"
                       data-desc="new registrations admissions onboarding sign-up requests">
                    <i class="fas fa-user-plus me-2"></i>Registrations
                    <?php if ($_newRegistrationCount > 0): ?>
                        <span class="badge bg-danger ms-1"><?= $_newRegistrationCount ?></span>
                    <?php endif; ?>
                </a></li>
                <li><a href="/admin/enquiries"
                       class="<?= str_contains($_SERVER['REQUEST_URI'], '/admin/enquiries') ? 'active' : ''; ?>"
                       data-desc="enquiries contact requests website app messages">
                    <i class="fas fa-envelope-open-text me-2"></i>Enquiries
                    <?php if ($_newEnquiryCount > 0): ?>
                        <span class="badge bg-danger ms-1"><?= $_newEnquiryCount ?></span>
                    <?php endif; ?>
                </a></li>
            </ul>

            <!-- Payments -->
            <button class="nav-section" type="button" data-bs-toggle="collapse" data-bs-target="#grp-payments" aria-expanded="true" aria-controls="grp-payments">
                Payments <i class="fas fa-chevron-down nav-chevron"></i>
            </button>
            <ul class="nav-group collapse show" id="grp-payments">
                <li><a href="<?= APP_URL; ?>admin/payments/history"
                       class="<?= str_contains($_SERVER['REQUEST_URI'], 'admin/payments/history') ? 'active' : ''; ?>"
                       data-desc="transaction records receipts invoices history">
                    <i class="fas fa-history me-2"></i>Payment History</a></li>
                <li><a href="/admin/cash-report"
                       class="<?= str_contains($_SERVER['REQUEST_URI'], '/admin/cash-report') ? 'active' : ''; ?>"
                       data-desc="daily cash drawer close day end of day counting takings report">
                    <i class="fas fa-cash-register me-2"></i>Daily Cash Report</a></li>
                <li><a href="<?= APP_URL; ?>reconciliation"
                       class="<?= str_contains($_SERVER['REQUEST_URI'], 'reconciliation') ? 'active' : ''; ?>"
                       data-desc="bank statement match reconcile deposits">
                    <i class="fas fa-balance-scale me-2"></i>Bank Reconciliation</a></li>
                <li><a href="/admin/online-months"
                       class="<?= str_contains($_SERVER['REQUEST_URI'], 'admin/online-months') ? 'active' : ''; ?>"
                       data-desc="online adjustment months override payment correction">
                    <i class="fas fa-calendar-alt me-2"></i>Online Months</a></li>
            </ul>

            <!-- Attendance -->
            <button class="nav-section" type="button" data-bs-toggle="collapse" data-bs-target="#grp-attendance" aria-expanded="true" aria-controls="grp-attendance">
                Attendance <i class="fas fa-chevron-down nav-chevron"></i>
            </button>
            <ul class="nav-group collapse show" id="grp-attendance">
                <li><a href="<?= APP_URL; ?>admin/attendance"
                       class="<?= str_contains($_SERVER['REQUEST_URI'], 'admin/attendance') ? 'active' : ''; ?>"
                       data-desc="present absent sheets daily reports class attendance">
                    <i class="fas fa-clipboard-check me-2"></i>Attendance Reports</a></li>
                <li><a href="/admin/attendance/follow-up" data-desc="absence followup continuous absent students teacher comment">
                    <i class="fas fa-user-clock me-2"></i>Absence Follow-up</a></li>
            </ul>

            <!-- Academic -->
            <button class="nav-section" type="button" data-bs-toggle="collapse" data-bs-target="#grp-academic" aria-expanded="true" aria-controls="grp-academic">
                Academic <i class="fas fa-chevron-down nav-chevron"></i>
            </button>
            <ul class="nav-group collapse show" id="grp-academic">
                <li><a href="/admin/classes"
                       class="<?= str_contains($_SERVER['REQUEST_URI'], '/admin/classes') ? 'active' : ''; ?>"
                       data-desc="batches groups class list manage enroll">
                    <i class="fas fa-chalkboard me-2"></i>Classes</a></li>
                <li><a href="/admin/streams"
                       class="<?= str_contains($_SERVER['REQUEST_URI'], '/admin/streams') ? 'active' : ''; ?>"
                       data-desc="streams curriculum cbse british arabic">
                    <i class="fas fa-sitemap me-2"></i>Streams</a></li>
                <li><a href="/admin/subjects"
                       class="<?= str_contains($_SERVER['REQUEST_URI'], '/admin/subjects') ? 'active' : ''; ?>"
                       data-desc="subjects teacher assignment lessons curriculum">
                    <i class="fas fa-book-open me-2"></i>Subjects</a></li>
                <li><a href="/admin/timetable"
                       class="<?= str_contains($_SERVER['REQUEST_URI'], '/admin/timetable') ? 'active' : ''; ?>"
                       data-desc="schedule timing slots timetable sessions">
                    <i class="fas fa-table me-2"></i>Timetables</a></li>
                <li><a href="/admin/settings/schedule"
                       class="<?= str_contains($_SERVER['REQUEST_URI'], '/admin/settings/schedule') ? 'active' : ''; ?>"
                       data-desc="school week weekend working days saturday sunday friday">
                    <i class="fas fa-calendar-week me-2"></i>School Week</a></li>
            </ul>

            <!-- Staff -->
            <button class="nav-section" type="button" data-bs-toggle="collapse" data-bs-target="#grp-staff" aria-expanded="true" aria-controls="grp-staff">
                Staff <i class="fas fa-chevron-down nav-chevron"></i>
            </button>
            <ul class="nav-group collapse show" id="grp-staff">
                <li><a href="/admin/staff"
                       class="<?= str_contains($_SERVER['REQUEST_URI'], '/admin/staff') ? 'active' : ''; ?>"
                       data-desc="teachers employees personnel management">
                    <i class="fas fa-id-badge me-2"></i>Staff Management</a></li>
            </ul>

            <!-- System (super-admin only) -->
            <?php if (\App\Core\Session::get('is_super_admin')): ?>
            <button class="nav-section" type="button" data-bs-toggle="collapse" data-bs-target="#grp-system" aria-expanded="true" aria-controls="grp-system">
                System <i class="fas fa-chevron-down nav-chevron"></i>
            </button>
            <ul class="nav-group collapse show" id="grp-system">
                <li><a href="/admin/admins"
                       class="<?= str_contains($_SERVER['REQUEST_URI'], '/admin/admins') ? 'active' : ''; ?>"
                       data-desc="admin users accounts roles permissions manage administrators">
                    <i class="fas fa-user-shield me-2"></i>Admin Users</a></li>
                <li><a href="/admin/subscriptions"
                       class="<?= str_contains($_SERVER['REQUEST_URI'], '/admin/subscriptions') ? 'active' : ''; ?>"
                       data-desc="subscription plans fee packages monthly pricing">
                    <i class="fas fa-tags me-2"></i>Subscriptions</a></li>
                <li><a href="/admin/settings/tax"
                       class="<?= str_contains($_SERVER['REQUEST_URI'], '/admin/settings/tax') ? 'active' : ''; ?>"
                       data-desc="vat tax rate percentage exempt taxable invoice registration number">
                    <i class="fas fa-percent me-2"></i>Tax &amp; VAT</a></li>
                <li><a href="/admin/activity-log"
                       class="<?= str_contains($_SERVER['REQUEST_URI'], '/admin/activity-log') ? 'active' : ''; ?>"
                       data-desc="audit trail log actions history events super admin">
                    <i class="fas fa-clipboard-list me-2"></i>Activity Log</a></li>
                <li><a href="/admin/bad-debt"
                       class="<?= str_contains($_SERVER['REQUEST_URI'], '/admin/bad-debt') ? 'active' : ''; ?>"
                       data-desc="bad debt write off uncollectable arrears provision receivables">
                    <i class="fas fa-file-invoice-dollar me-2"></i>Bad Debt</a></li>
                <li><a href="/admin/data-health"
                       class="<?= str_contains($_SERVER['REQUEST_URI'], '/admin/data-health') ? 'active' : ''; ?>"
                       data-desc="duplicate students duplicate payments shortfall underpaid overpaid data health reports audit">
                    <i class="fas fa-stethoscope me-2"></i>Data Health</a></li>
            </ul>
            <?php endif; ?>

            <!-- Account -->
            <button class="nav-section" type="button" data-bs-toggle="collapse" data-bs-target="#grp-account" aria-expanded="true" aria-controls="grp-account">
                Account <i class="fas fa-chevron-down nav-chevron"></i>
            </button>
            <ul class="nav-group collapse show" id="grp-account">
                <li><a href="<?= APP_URL; ?>admin/logout"
                       data-desc="sign out log off session end">
                    <i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
            </ul>

        </div>
    </nav>

    <!-- Main Content Area -->
    <div class="main-content" id="mainContentArea">
        <?php if ($_pendingTermCount > 0 && !str_contains($_SERVER['REQUEST_URI'], '/admin/terminations')): ?>
        <div class="alert alert-warning alert-dismissible fade show mb-0 rounded-0 border-0 border-bottom border-warning" role="alert" style="border-radius:0!important">
            <i class="fas fa-user-times me-2"></i>
            <strong><?= $_pendingTermCount; ?> termination request<?= $_pendingTermCount > 1 ? 's' : ''; ?></strong> pending your review.
            <a href="/admin/terminations" class="alert-link ms-2">Review now &rarr;</a>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php endif; ?>
        <?php // Flash messages are handled directly in the views where they are needed most ?>
        <?= $contentToLayout; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
 
    <script>
 document.addEventListener('DOMContentLoaded', function() {
            const menuToggleBtn = document.getElementById('menuToggleBtn');
            const sidebar = document.getElementById('mainSidebar');
            const mainContent = document.getElementById('mainContentArea');
            const sidebarCloseBtn = document.getElementById('sidebarCloseBtn');
            const sidebarOverlay = document.getElementById('sidebarOverlay');

            // ── Sidebar open/close ────────────────────────────────────────────
            function toggleSidebar(show) {
                if (show) {
                    sidebar.classList.add('visible');
                    mainContent.classList.add('shifted');
                    if (sidebarOverlay) sidebarOverlay.style.display = 'block';
                } else {
                    sidebar.classList.remove('visible');
                    mainContent.classList.remove('shifted');
                    if (sidebarOverlay) sidebarOverlay.style.display = 'none';
                }
            }

            if (menuToggleBtn) {
                menuToggleBtn.addEventListener('click', function () {
                    sidebar.classList.toggle('visible');
                    mainContent.classList.toggle('shifted');
                    if (sidebarOverlay)
                        sidebarOverlay.style.display = sidebar.classList.contains('visible') ? 'block' : 'none';
                });
            }
            if (sidebarCloseBtn) sidebarCloseBtn.addEventListener('click', () => toggleSidebar(false));
            if (sidebarOverlay)  sidebarOverlay.addEventListener('click', () => toggleSidebar(false));

            // ── sessionStorage helpers ─────────────────────────────────────────
            const STORAGE_KEY = 'sidebarV2State';
            function loadCollapsedState() {
                try { return JSON.parse(sessionStorage.getItem(STORAGE_KEY) || '{}'); }
                catch(e) { return {}; }
            }
            function saveCollapsedState(s) {
                try { sessionStorage.setItem(STORAGE_KEY, JSON.stringify(s)); } catch(e) {}
            }

            // ── Restore saved collapse state (instant, no animation) ───────────
            const savedState = loadCollapsedState();
            document.querySelectorAll('.nav-group').forEach(function(group) {
                if (group.querySelector('a.active')) return; // always keep open if page is active
                if (savedState[group.id] === true) {
                    group.classList.remove('show');
                    const btn = document.querySelector('[data-bs-target="#' + group.id + '"]');
                    if (btn) btn.setAttribute('aria-expanded', 'false');
                }
            });

            // ── Persist state via Bootstrap collapse events ────────────────────
            document.querySelectorAll('.nav-group').forEach(function(group) {
                group.addEventListener('hide.bs.collapse', function() {
                    const s = loadCollapsedState(); s[this.id] = true; saveCollapsedState(s);
                });
                group.addEventListener('show.bs.collapse', function() {
                    const s = loadCollapsedState(); s[this.id] = false; saveCollapsedState(s);
                });
            });

            // ── Sidebar search ─────────────────────────────────────────────────
            const sidebarMenu    = document.getElementById('sidebarMenu');
            const searchInput    = document.getElementById('sidebarSearch');
            const noResults      = document.getElementById('sidebarNoResults');
            const allLinkItems   = document.querySelectorAll('.nav-group li');
            const allNavSections = document.querySelectorAll('button.nav-section');

            searchInput.addEventListener('input', function() {
                const q = this.value.trim().toLowerCase();

                if (!q) {
                    sidebarMenu.classList.remove('is-searching');
                    allLinkItems.forEach(li => li.style.display = '');
                    allNavSections.forEach(btn => btn.style.display = '');
                    noResults.style.display = 'none';
                    return;
                }

                // .is-searching forces all .nav-group visible via CSS override
                sidebarMenu.classList.add('is-searching');
                allNavSections.forEach(btn => btn.style.display = '');

                let anyVisible = false;
                allLinkItems.forEach(function(li) {
                    const a = li.querySelector('a');
                    if (!a) { li.style.display = 'none'; return; }
                    const text = (a.textContent + ' ' + (a.dataset.desc || '')).toLowerCase();
                    const show = text.includes(q);
                    li.style.display = show ? '' : 'none';
                    if (show) anyVisible = true;
                });

                // Hide section buttons whose entire group has no matches
                allNavSections.forEach(function(btn) {
                    const group = document.querySelector(btn.dataset.bsTarget);
                    if (!group) return;
                    const anyInGroup = Array.from(group.querySelectorAll('li')).some(li => li.style.display !== 'none');
                    btn.style.display = anyInGroup ? '' : 'none';
                });

                noResults.style.display = anyVisible ? 'none' : 'block';
            });

            searchInput.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') { this.value = ''; this.dispatchEvent(new Event('input')); }
            });
        }); </script>
    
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
    <script src="/js/student-photo.js"></script>
</body>
</html>