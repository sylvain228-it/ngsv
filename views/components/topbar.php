<?php
// Topbar component - views/components/topbar.php
// Sticky header with toggle button, search, and user info
// Margin-left 300px on desktop (lg:), no margin on mobile
?>
<header id="topbar" class="sticky top-0 z-20 bg-white border-b transition-all duration-300">
    <div class="px-4 py-3 flex items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <!-- Sidebar toggle button (visible on all screens) -->
            <button id="sidebarToggle" class="p-2 rounded hover:bg-gray-100 transition-colors" aria-label="Toggle sidebar" title="Toggle sidebar">
                <i class="bi bi-list text-black font-bold text-2xl"></i>
            </button>

            <!-- Branding + Search -->
            <div class="lg:hidden" id="brandNameTopbar">
                <a href="<?= BASE_URL; ?>/dashboard">
                    <img src="<?= BASE_URL; ?>/public/images/logo.png" class="w-full h-10 object-contain" alt="">
                </a>
            </div>
        </div>

        <!-- Right side: Profile dropdown -->
        <div class="flex items-center gap-4">
            <div class="hidden md:block text-sm text-gray-600">
                Bonjour, <span class="font-semibold text-gray-800"><?= escape(getCurrentUserName()); ?></span>
            </div>

            <div class="relative">
                <button id="profileDropdownToggle" class="flex items-center gap-3 p-1 rounded hover:bg-gray-100 transition-colors" aria-expanded="false" aria-haspopup="true">
                    <span class="w-8 h-8 bg-gray-200 rounded-full flex items-center justify-center text-sm font-semibold text-gray-700">
                        <?= strtoupper(substr(escape(getCurrentUserName()), 0, 1)); ?>
                    </span>
                    <svg class="w-4 h-4 text-gray-600" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 10.94l3.71-3.71a.75.75 0 111.06 1.06l-4.24 4.25a.75.75 0 01-1.06 0L5.21 8.27a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
                    </svg>
                </button>

                <div id="profileDropdownMenu" class="hidden absolute right-0 mt-2 w-48 bg-white border rounded shadow-lg z-50">
                    <a href="<?= BASE_URL; ?>/profile" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">Profil</a>
                    <a href="<?= BASE_URL; ?>/change_password" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">Paramètres</a>
                    <?php if (can('profile.view_roles_permissions')): ?>
                        <a href="<?= BASE_URL; ?>/current_user_roles_permissions" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">Mes rôles et permissions</a>
                    <?php endif; ?>
                    <div class="border-t my-1"></div>
                    <a href="?action=logout" class="block px-4 py-2 text-sm text-red-600 hover:bg-red-50">Déconnexion</a>
                </div>
            </div>
        </div>
    </div>
</header>

<script>
    (function() {
        const toggle = document.getElementById('profileDropdownToggle');
        const menu = document.getElementById('profileDropdownMenu');

        if (!toggle || !menu) return;

        function openMenu() {
            menu.classList.remove('hidden');
            toggle.setAttribute('aria-expanded', 'true');
        }

        function closeMenu() {
            menu.classList.add('hidden');
            toggle.setAttribute('aria-expanded', 'false');
        }

        toggle.addEventListener('click', function(e) {
            e.stopPropagation();
            if (menu.classList.contains('hidden')) openMenu();
            else closeMenu();
        });

        // Close when clicking outside
        document.addEventListener('click', function(e) {
            if (!menu.contains(e.target) && !toggle.contains(e.target)) closeMenu();
        });

        // Close on escape
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') closeMenu();
        });
    })();
</script>