<?php
require_once './config/config.php';
// Sidebar component - views/components/sidebar.php
// Fixed sidebar: 300px width, 100vh height
// Desktop: always visible (translate-x-0)
// Mobile: slides in (-translate-x-full by default)

/**
 * Check if the current page is active
 * @param string $pageName The page filename (e.g., 'index.php', 'products.php')
 * @return bool True if the current page matches
 */
function isActivePage($pageNames)
{
    $page = str_replace(BASE_ROUTE . "/", '', $_SERVER['REQUEST_URI']);
    return in_array($page, (array)$pageNames);
}

/**
 * Get the active link CSS classes
 * @param string $pageName The page filename
 * @return string Tailwind CSS classes for active/inactive state
 */
function getActiveLinkClasses($pageNames)
{
    if (isActivePage($pageNames)) {
        return 'block px-3 py-2 rounded bg-secondary/10 text-secondary font-semibold transition-colors border-l-4 border-secondary';
    }
    return 'block px-3 py-2 rounded hover:bg-secondary/50 text-gray-700 transition-colors';
}
?>
<aside id="sidebar" class="fixed inset-y-0 left-0 z-40 w-[300px] h-screen bg-white border-r shadow-sm transition-transform duration-300">
    <!-- Sidebar Header -->
    <div class="flex px-6 py-5 border-b items-center gap-3 justify-between">
        <div class="flex items-center gap-3">
            <a href="<?= BASE_URL; ?>/dashboard"><img src="<?= BASE_URL; ?>/public/images/logo.png" class="w-full h-10 object-contain" alt=""></a>
        </div>
        <!-- <svg id="navCloseIcon" class="w-6 h-6 lg:hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
        </svg> -->
        <!-- close menu icon -->
        <i id="navCloseIcon" class="bi bi-x-lg text-black text-2xl font-bold cursor-pointer lg:hidden"></i>
    </div>

    <!-- Navigation Menu -->
    <nav class="px-4 py-6 overflow-y-auto space-y-1 h-[calc(100vh-200px)]">

        <a href="<?= BASE_URL; ?>/dashboard" class="<?= getActiveLinkClasses(['dashboard', 'dashboard.php', 'index', 'index.php', 'admin', 'admin.php']); ?>"><i class="bi bi-house-door-fill mr-2"></i>Tableau de bord</a>

        <?php if (can('product.view')): ?>
            <a href="<?= BASE_URL; ?>/products" class="<?= getActiveLinkClasses(['products', 'produits']); ?>"><i class="bi bi-box-seam mr-2"></i>Produits</a>
        <?php endif; ?>

        <?php if (can('mouvment.view')): ?>
            <a href="<?= BASE_URL; ?>/mouvements" class="<?= getActiveLinkClasses(['mouvements', 'mouvments']); ?>"><i class="bi bi-arrow-repeat mr-2"></i>Mouvements</a>
        <?php endif; ?>

        <?php if (can('invoice.view')): ?>
            <a href="<?= BASE_URL; ?>/factures" class="<?= getActiveLinkClasses(['factures', 'invoices']); ?>"><i class="bi bi-receipt mr-2"></i>Factures</a>
        <?php endif; ?>

        <?php if (can('supplier.view')): ?>
            <a href="<?= BASE_URL; ?>/suppliers" class="<?= getActiveLinkClasses(['suppliers', 'fournisseurs']); ?>"><i class="bi bi-truck mr-2"></i>Fournisseurs</a>
        <?php endif; ?>

        <?php if (can('client.view')): ?>
            <a href="<?= BASE_URL; ?>/clients" class="<?= getActiveLinkClasses(['clients']); ?>"><i class="bi bi-people mr-2"></i>Clients</a>
        <?php endif; ?>

        <?php if (can('family.view')): ?>
            <a href="<?= BASE_URL; ?>/familles" class="<?= getActiveLinkClasses(['familles']); ?>"><i class="bi bi-folder mr-2"></i>Familles</a>
        <?php endif; ?>

        <?php if (can('category.view')): ?>
            <a href="<?= BASE_URL; ?>/categories" class="<?= getActiveLinkClasses(['categories']); ?>"><i class="bi bi-tag mr-2"></i>Catégories</a>
        <?php endif; ?>

        <?php if (can('docs.view')): ?>
            <a href="<?= BASE_URL; ?>/documentation" class="<?= getActiveLinkClasses(['documentation']); ?>"><i class="bi bi-book mr-2"></i>Documentation</a>
        <?php endif; ?>


        <?php if (can('inventory.session.view')): ?>
            <a href="<?= BASE_URL; ?>/inventaires" class="<?= getActiveLinkClasses(['inventory', 'inventaires']); ?>"><i class="bi bi-bar-chart-line-fill mr-2"></i>Inventaire</a>
        <?php endif; ?>

        <?php if (hasRole(ROLE_ADMIN)): ?>
            <div class="mt-4">
                <div class="text-xs text-gray-400 px-3">Administration</div>
                <a href="<?= BASE_URL; ?>/users" class="<?= getActiveLinkClasses(['users', 'utilisateurs']); ?>"><i class="bi bi-people-fill mr-2"></i>Utilisateurs</a>
                <a href="<?= BASE_URL; ?>/roles" class="<?= getActiveLinkClasses(['roles']); ?>"><i class="bi bi-shield-lock mr-2"></i>Rôles</a>
                <?php if (can('role.assign') || can('permission.assign')): ?>
                    <a href="<?= BASE_URL; ?>/user_roles" class="<?= getActiveLinkClasses(['user_roles']); ?>"><i class="bi bi-person-badge mr-2"></i>Attribution des rôles</a>
                <?php endif; ?>
                <!-- Logs -->
                <div class="mt-3">
                    <div class="text-xs text-gray-400 px-3">Logs</div>
                    <a href="<?= BASE_URL; ?>/audit-logs" class="<?= getActiveLinkClasses(['audit-logs', 'audit-log']); ?>"><i class="bi bi-journal-text mr-2"></i>Journaux d'audit</a>
                    <a href="<?= BASE_URL; ?>/failed-audit-logs" class="<?= getActiveLinkClasses(['failed-audit-logs', 'failed-audit-log']); ?> line-clamp-1"><i class="bi bi-exclamation-triangle-fill mr-2"></i>Journaux d'audit ayant échoué</a>
                </div>

            </div>
        <?php endif; ?>
    </nav>

    <!-- Sidebar Footer (User Info) -->
    <div class="absolute bottom-0 left-0 right-0 px-4 py-4 border-t bg-white">
        <div class="text-sm text-gray-700">
            <div class="font-semibold"><?= escape(getCurrentUserName()); ?></div>
            <div class="text-xs text-gray-500">
                <?php
                $roleLabels = [ROLE_ADMIN => 'Administrateur', ROLE_MANAGER => 'Gestionnaire', ROLE_USER => 'Lecteur'];
                echo $roleLabels[$_SESSION['role']] ?? 'Utilisateur';
                ?>
            </div>
        </div>
        <div class="mt-3">
            <a href="?action=logout" class="block text-center bg-red-600 hover:bg-red-700 text-white px-3 py-2 rounded text-sm transition-colors">Déconnexion</a>
        </div>
    </div>
</aside>

<!-- Overlay backdrop (hidden by default, shows on mobile when sidebar is open) -->
<div id="sidebarOverlay" class="fixed inset-0 bg-black/50 z-30 lg:hidden hidden transition-opacity duration-300"></div>