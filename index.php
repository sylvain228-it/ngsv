<?php
ob_start();
require_once 'config/config.php';
require_once 'helpers/functions.php';
requireLogin();

require_once 'models/Dashboard.php';
require_once 'models/Product.php';

$dashboardModel = new Dashboard($pdo);
$productModel = new Product($pdo);

$stats = $dashboardModel->getStats();
$recentmouvments = $dashboardModel->getRecentmouvments(8);
$familyStats = $dashboardModel->getStockByFamily();
$mouvmentsSummary = $dashboardModel->getmouvmentsSummary();

?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de bord - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="src/output.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>

<body class="bg-gray-50">

    <div class="container mx-auto px-4 py-8">
        <!-- Titre -->
        <div class="mb-8">
            <h1 class="text-3xl font-bold text-gray-800">Tableau de bord</h1>
            <p class="text-gray-600">Bienvenue <?php echo escape(getCurrentUserName()); ?></p>
        </div>

        <!-- Statistiques principales -->
        <?php if (can('dashboard.view')): ?>
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4 gap-4 mb-8">
                <!-- Total Produits -->
                <div class="bg-white rounded-lg shadow p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-gray-600 text-sm">Total Produits</p>
                            <p class="text-3xl font-bold text-blue-600"><?php echo $stats['total_products']; ?></p>
                        </div>
                        <div class="text-4xl text-blue-200"><i class="bi bi-box-seam"></i></div>
                    </div>
                </div>

                <!-- Quantité totale -->
                <div class="bg-white rounded-lg shadow p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-gray-600 text-sm">Quantité totale</p>
                            <p class="text-3xl font-bold text-green-600"><?php echo number_format($stats['total_quantity'], 0); ?></p>
                        </div>
                        <div class="text-4xl text-green-200"><i class="bi bi-bar-chart-fill"></i></div>
                    </div>
                </div>

                <!-- Valeur du stock -->
                <div class="bg-white rounded-lg shadow p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-gray-600 text-sm">Valeur du stock</p>
                            <p class="text-xl font-bold text-purple-600"><?php echo formatPrice($stats['total_value'], 0); ?></p>
                        </div>
                        <div class="text-4xl text-purple-200"><i class="bi bi-wallet2"></i></div>
                    </div>
                </div>

                <!-- Ruptures -->
                <div class="bg-white rounded-lg shadow p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-blue-600 text-sm"><a href="<?= BASE_URL; ?>/products.php?q=&family=&category=&stock=out_of_stock">Ruptures</a></p>
                            <p class="text-3xl font-bold text-red-600"><?php echo $stats['out_of_stock']; ?></p>
                        </div>
                        <div class="text-4xl text-red-200"><i class="bi bi-exclamation-triangle-fill"></i></div>
                    </div>
                </div>

                <!-- Stock faible -->
                <div class="bg-white rounded-lg shadow p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-blue-600 text-sm"><a href="<?= BASE_URL; ?>/products.php?q=&family=&category=&stock=low_stock">Stock faible</a></p>
                            <p class="text-3xl font-bold text-orange-600"><?php echo $stats['low_stock']; ?></p>
                        </div>
                        <div class="text-4xl text-orange-200"><i class="bi bi-clock-fill"></i></div>
                    </div>
                </div>
            </div>

            <?php if (can('dashboard.analytics.view')): ?>
                <?php include 'views/components/performance_chart.php'; ?>
            <?php endif ?>
            <?php if (can('dashboard.top_products.view')): ?>
                <?php include 'views/components/top_products_chart.php'; ?>
            <?php endif ?>

            <!-- Graphiques -->
            <?php if (can('dashboard.analytics.view')): ?>
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
                    <!-- Mouvements -->
                    <!-- <div class="bg-white rounded-lg shadow p-6">
                        <h3 class="text-lg font-bold text-gray-800 mb-4">Entrées vs Sorties (7 jours)</h3>
                        <canvas id="mouvmentsChart"></canvas>
                    </div> -->

                    <!-- Stock par famille -->
                    <div class="bg-white rounded-lg shadow p-6">
                        <h3 class="text-lg font-bold text-gray-800 mb-4">Stock par famille</h3>
                        <canvas id="familyChart"></canvas>
                    </div>
                </div>
            <?php endif ?>
        <?php endif; ?>

        <?php if (can('mouvement.view')): ?>
            <!-- Mouvements récents -->
            <div class="bg-white rounded-lg shadow p-6">
                <h3 class="text-lg font-bold text-gray-800 mb-4">Mouvements récents</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-2 text-left">Produit</th>
                                <th class="px-4 py-2 text-left">Type</th>
                                <th class="px-4 py-2 text-center">Quantité</th>
                                <th class="px-4 py-2 text-left">Utilisateur</th>
                                <th class="px-4 py-2 text-left">Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentmouvments as $mouvment): ?>
                                <tr class="border-t">
                                    <td class="px-4 py-3">
                                        <strong><?php echo escape($mouvment['product_name']); ?></strong>
                                        <br><small class="text-gray-500"><?php echo escape($mouvment['sku']); ?></small>
                                    </td>
                                    <td class="px-4 py-3">
                                        <?php
                                        $type = $mouvment['type'];
                                        $colors = ['in' => 'green', 'out' => 'red', 'adjustment' => 'yellow'];
                                        $colorClass = $colors[$type] ?? 'gray';
                                        ?>
                                        <?php if ($type === 'in'): ?>
                                            <span class="bg-green-100 text-green-800 px-2 py-1 rounded text-xs font-semibold"><i class="bi bi-arrow-down-circle-fill mr-1"></i>Entrée</span>
                                        <?php elseif ($type === 'out'): ?>
                                            <span class="bg-red-100 text-red-800 px-2 py-1 rounded text-xs font-semibold"><i class="bi bi-arrow-up-circle-fill mr-1"></i>Sortie</span>
                                        <?php elseif ($type === 'adjustment'): ?>
                                            <span class="bg-yellow-100 text-yellow-800 px-2 py-1 rounded text-xs font-semibold"><i class="bi bi-tools mr-1"></i>Ajustement</span>
                                        <?php elseif ($type === 'initial'): ?>
                                            <span class="bg-blue-100 text-blue-800 px-2 py-1 rounded text-xs font-semibold"><i class="bi bi-box-seam mr-1"></i>Initial</span>
                                        <?php elseif ($type === 'inventory'): ?>
                                            <span class="bg-indigo-100 text-indigo-800 px-2 py-1 rounded text-xs font-semibold"><i class="bi bi-clipboard-check mr-1"></i>Inventaire</span>
                                        <?php else: ?>
                                            <span class="bg-gray-100 text-gray-800 px-2 py-1 rounded text-xs font-semibold">?</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3 text-center font-semibold"><?php echo $mouvment['quantity']; ?></td>
                                    <td class="px-4 py-3"><?php echo escape($mouvment['firstname'] . ' ' . $mouvment['lastname']); ?></td>
                                    <td class="px-4 py-3 text-gray-600"><?php echo formatDate($mouvment['created_at'], 'd/m/Y H:i'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script>
        // Graphique mouvements
        // const mouvmentCtx = document.getElementById('mouvmentsChart').getContext('2d');
        const mouvmentData = <?php echo json_encode($mouvmentsSummary); ?>;

        // new Chart(mouvmentCtx, {
        //     type: 'bar',
        //     data: {
        //         labels: mouvmentData.map(m => m.date),
        //         datasets: [{
        //                 label: 'Entrées',
        //                 data: mouvmentData.map(m => m.in_qty || 0),
        //                 backgroundColor: '#10B981'
        //             },
        //             {
        //                 label: 'Sorties',
        //                 data: mouvmentData.map(m => m.out_qty || 0),
        //                 backgroundColor: '#EF4444'
        //             }
        //         ]
        //     },
        //     options: {
        //         responsive: true,
        //         plugins: {
        //             legend: {
        //                 position: 'bottom'
        //             }
        //         }
        //     }
        // });

        // Graphique stock par famille
        const familyCtx = document.getElementById('familyChart').getContext('2d');
        const familyData = <?php echo json_encode($familyStats); ?>;

        new Chart(familyCtx, {
            type: 'doughnut',
            data: {
                labels: familyData.map(f => f.family_name),
                datasets: [{
                    data: familyData.map(f => f.total_quantity || 0),
                    backgroundColor: ['#3B82F6', '#10B981', '#F59E0B', '#EF4444', '#8B5CF6']
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        position: 'bottom'
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const i = context.dataIndex;
                                const fam = familyData[i] || {};
                                const lines = [];
                                lines.push('Famille : ' + (fam.family_name || '—'));
                                lines.push('Produits : ' + (fam.product_count !== undefined ? fam.product_count : '0'));
                                lines.push('Stock total : ' + (fam.total_quantity !== undefined ? fam.total_quantity : '0'));
                                return lines;
                            }
                        }
                    }
                }
            }
        });
    </script>
</body>

</html>
<?php
$pageContent = ob_get_clean();
$pageTitle = 'Tableau de bord - ' . APP_NAME;
include 'views/layout.php';
?>