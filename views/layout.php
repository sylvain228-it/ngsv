<?php
// Main layout - views/layout.php
// Expects variables: $pageTitle (string), $pageContent (HTML string)
if (!isset($pageTitle)) {
    $pageTitle = APP_NAME;
}
if (!isset($pageContent)) {
    $pageContent = '';
}
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle); ?></title>
    <link rel="shortcut icon" href="<?= BASE_URL; ?>/public/images/nicelia_fav.png" type="image/x-icon">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= BASE_URL; ?>/src/output.css">
    <script src="<?= BASE_URL; ?>/public/js/jquery.min.js"></script>

    <link rel="stylesheet" href="<?= BASE_URL; ?>/public/css/select2.min.css" />
    <script src="<?= BASE_URL; ?>/public/js/select2.min.js"></script>
</head>

<body class="antialiased text-gray-800">

    <?php // Sidebar + Topbar components 
    ?>
    <?php include_once __DIR__ . '/components/sidebar.php'; ?>

    <!-- Main content area: topbar + main content (margin-left based on sidebar state) -->
    <div id="mainContentWrapper" class="flex-1 flex flex-col transition-all duration-300">
        <?php include_once __DIR__ . '/components/topbar.php'; ?>

        <main id="mainContent" class="flex-1 overflow-auto bg-gray-50 p-2 sm:p-6 transition-all duration-300">
            <div class="container mx-auto">
                <?php
                displayMessage();
                echo $pageContent; ?>
            </div>
        </main>
    </div>

    <script src="<?= BASE_URL; ?>/public/js/main.js"></script>

    <!-- Sidebar & Overlay Toggle Script -->
    <script>
        (function() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('sidebarOverlay');
            const topbar = document.getElementById('topbar');
            const mainWrapper = document.getElementById('mainContentWrapper');
            const sidebarToggle = document.getElementById('sidebarToggle');
            const brandNameTopbar = document.getElementById('brandNameTopbar');
            // Retrieve sidebar state from localStorage (default: closed on mobile, open on desktop)
            const isDesktop = window.innerWidth >= 1024;
            const savedState = localStorage.getItem('sidebarOpen');
            let sidebarOpen = savedState !== null ? savedState === 'true' : isDesktop;
            const navCloseIcon = document.getElementById('navCloseIcon');
            // Apply initial state
            function applyState() {
                if (sidebarOpen) {
                    sidebar.classList.remove('-translate-x-full');
                    overlay.classList.add('hidden');
                    mainWrapper.classList.add('lg:ml-[300px]');
                } else {
                    sidebar.classList.add('-translate-x-full');
                    overlay.classList.add('hidden');
                    mainWrapper.classList.remove('lg:ml-[300px]');
                }
                hideBrandNameTopBar();
            }

            function hideBrandNameTopBar() {
                if (window.innerWidth >= 1024 && sidebarOpen) {
                    brandNameTopbar.classList.add('lg:hidden');
                } else {
                    brandNameTopbar.classList.remove('lg:hidden');
                }
            }
            // On mobile, overlay only shows when sidebar is open
            function updateOverlay() {
                if (window.innerWidth < 1024 && sidebarOpen) {
                    overlay.classList.remove('hidden');
                } else {
                    overlay.classList.add('hidden');
                }
            }

            // Initialize state
            applyState();
            updateOverlay();

            // Toggle sidebar
            window.closeSidebar = function() {
                sidebarOpen = false;
                localStorage.setItem('sidebarOpen', 'false');
                hideBrandNameTopBar();
                applyState();
                updateOverlay();
            };

            window.openSidebar = function() {
                sidebarOpen = true;
                localStorage.setItem('sidebarOpen', 'true');
                hideBrandNameTopBar();
                applyState();
                updateOverlay();
            };

            if (sidebarToggle) {
                sidebarToggle.addEventListener('click', function(e) {
                    e.stopPropagation();
                    if (sidebarOpen) {
                        window.closeSidebar();
                    } else {
                        window.openSidebar();
                    }
                });
            }
            navCloseIcon.addEventListener('click', function() {
                window.closeSidebar();
            });

            // Close sidebar when clicking overlay
            if (overlay) {
                overlay.addEventListener('click', function(e) {
                    if (e.target === overlay) {
                        window.closeSidebar();
                    }
                });
            }

            // Close sidebar when clicking a navigation link (only on mobile)
            sidebar.querySelectorAll('a:not([href*="action=logout"])').forEach(link => {
                link.addEventListener('click', function() {
                    if (window.innerWidth < 1024) {
                        window.closeSidebar();
                    }
                });
            });

            // Handle window resize
            window.addEventListener('resize', function() {
                updateOverlay();
                if (window.innerWidth >= 1024) {
                    // On desktop, ensure sidebar is open
                    if (!sidebarOpen) {
                        window.openSidebar();
                    }
                } else {
                    closeSidebar(); // On mobile, ensure sidebar is closed by default
                }
            });
        })();

        setTimeout(() => {
            const flashMessage = document.getElementById('display-message');
            const alertMessage = document.getElementById('alert-message');
            if (flashMessage) {
                flashMessage.classList.add('opacity-0', 'transition-opacity', 'duration-1000');
                setTimeout(() => {
                    flashMessage.remove();
                }, 1000);
            }
            if (alertMessage) {
                alertMessage.classList.add('opacity-0', 'transition-opacity', 'duration-1000');
                setTimeout(() => {
                    alertMessage.remove();
                }, 1000);
            }
        }, 3000);
    </script>

    <?php // Pages can inject inline scripts via $pageInlineScripts variable (string) 
    ?>
    <?php if (!empty($pageInlineScripts)) echo $pageInlineScripts; ?>
</body>

</html>