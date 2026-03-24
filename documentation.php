<?php
ob_start();
require_once 'config/config.php';
require_once 'helpers/functions.php';

requireLogin();
require_once 'helpers/page_access_middleware.php';
enforce_permission('docs.view');
function hasAnyPermission($needles)
{
    foreach ($needles as $p) {
        if (can($p)) return true;
    }
    return false;
}

// définir quels blocs doivent être affichés selon les permissions
$show = [];
$show['dashboard'] = hasAnyPermission(['dashboard.view']);
$show['produits'] = hasAnyPermission(['product.view']);
$show['import_export'] = hasAnyPermission(['product.create', 'product.export']);
$show['stock'] = hasAnyPermission(['adjustment.view', 'mouvment.view', 'adjustment.create']);
$show['inventaire'] = hasAnyPermission(['inventory.session.view', 'inventory.session.close']);
$show['facturation'] = hasAnyPermission(['invoice.view']);
$show['clients'] = hasAnyPermission(['client.view']);
$show['fournisseurs'] = hasAnyPermission(['supplier.view']);
$show['rapports'] = hasAnyPermission(['report.view', 'export.data']);
$show['parametres'] = hasAnyPermission(['settings.manage', 'user.view']);

// si aucun bloc affichable, on affichera le message plus bas
$anyVisible = in_array(true, $show, true);

?>
<div class="max-w-5xl mx-auto">
    <!-- Header -->
    <div class="mb-8">
        <h1 class="text-4xl font-bold text-gray-800 mb-2"><i class="bi bi-book mr-3"></i>Guide Complet - Gestion de Stock, Inventaire et Facturation</h1>
        <p class="text-gray-600 text-lg">Documentation complète des modules stock, inventaire et facturation</p>
    </div>

    <!-- Table des matières -->
    <div class="bg-blue-50 border border-blue-200 rounded-lg p-6 mb-8">
        <h2 class="text-xl font-bold text-blue-900 mb-4"><i class="bi bi-list-ul mr-2"></i>Table des matières</h2>
        <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-4">
            <ul class="space-y-2 text-blue-800">
                <?php if ($show['stock']): ?>
                    <li><a href="#logique-stock" class="hover:underline font-semibold">1. Logique de gestion de stock</a></li>
                    <li><a href="#types-mouvements" class="hover:underline font-semibold">2. Types de mouvements</a></li>
                    <li><a href="#calcul-stock" class="hover:underline font-semibold">3. Calcul du stock</a></li>
                <?php endif; ?>
            </ul>
            <ul class="space-y-2 text-blue-800">
                <?php if ($show['inventaire']): ?>
                    <li><a href="#module-inventaire" class="hover:underline font-semibold">4. Module Inventaire</a></li>
                <?php endif; ?>
                <?php if ($show['facturation']): ?>
                    <li><a href="#facturation" class="hover:underline font-semibold">5. Facturation</a></li>
                <?php endif; ?>
                <?php if ($show['produits'] || $show['import_export']): ?>
                    <li><a href="#exemples" class="hover:underline font-semibold">6. Exemples concrets</a></li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
    <?php if (!$anyVisible): ?>
        <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-6 mb-8">
            <p class="text-yellow-800 font-semibold">Aucune documentation disponible pour votre profil.</p>
        </div>
    <?php
    // nothing else to show
    endif; ?>

    <?php if ($show['stock']): ?>
        <!-- ========== SECTION 1 : LOGIQUE DE STOCK ========== -->
        <section id="logique-stock" class="mb-12">
            <div class="bg-gradient-to-r from-blue-600 to-blue-700 text-white p-6 rounded-lg mb-6">
                <h2 class="text-3xl font-bold mb-2"><i class="bi bi-calculator mr-3"></i>1. Logique de gestion de stock</h2>
                <p class="text-blue-100">Comprendre comment le stock est suivi et calculé</p>
            </div>

            <div class="bg-white rounded-lg shadow p-6 space-y-6">
                <!-- Stock initial -->
                <?php if (can('stock.initial.view')): ?>
                    <div class="bg-blue-50 border-l-4 border-blue-600 p-6">
                        <h3 class="text-xl font-bold text-blue-900 mb-3"><i class="bi bi-box mr-2"></i>Stock Initial</h3>
                        <p class="text-blue-800 mb-3">Le stock initial est la <strong>première valeur de référence</strong> pour chaque produit.</p>
                        <ul class="space-y-2 text-blue-800 ml-4">
                            <li><strong><i class="bi bi-pin-fill text-blue-600 mr-1"></i>Détermination :</strong> Défini manuellement lors de la création du produit ou importé d'un système externe</li>
                            <li><strong><i class="bi bi-pin-fill text-blue-600 mr-1"></i>Rôle :</strong> Point de départ pour tous les calculs de stock</li>
                            <li><strong><i class="bi bi-pin-fill text-blue-600 mr-1"></i>Modification :</strong> Peut être ajusté via un mouvement "Ajustement"</li>
                            <li><strong><i class="bi bi-pin-fill text-blue-600 mr-1"></i>Traçabilité :</strong> Un mouvement "Initial" marque cette valeur de référence</li>
                        </ul>
                    </div>
                <?php endif; ?>

                <!-- Formule de calcul -->
                <div class="bg-gray-50 border border-gray-300 p-6 rounded">
                    <h3 class="font-bold text-gray-800 mb-4 text-lg"><i class="bi bi-function mr-2"></i>Formule de calcul du stock final</h3>
                    <div class="bg-white border-l-4 border-green-600 p-4 mb-4 font-mono text-sm leading-relaxed overflow-x-auto">
                        <p class="mb-2 text-black font-bold">Stock Final = Stock Initial + Entrées - Sorties ± Ajustements</p>
                        <hr class="my-2">
                        <p class="text-gray-700"><strong>Composants :</strong></p>
                        <ul class="mt-2 space-y-1 text-gray-700 ml-4">
                            <li><i class="bi bi-graph-down text-blue-600 mr-2"></i><strong>Stock Initial</strong> = Valeur de référence initiale (ou après dernier inventaire)</li>
                            <li><i class="bi bi-graph-up text-green-600 mr-2"></i><strong>Entrées (In)</strong> = Achat, retours clients, importations, etc.</li>
                            <li><i class="bi bi-graph-down text-red-600 mr-2"></i><strong>Sorties (Out)</strong> = Ventes, pertes, exportations, etc.</li>
                            <li><i class="bi bi-tools text-amber-600 mr-2"></i><strong>Ajustements</strong> = Corrections inventaire (+/-)</li>
                        </ul>
                    </div>
                    <div class="bg-green-50 border border-green-200 p-4 rounded">
                        <p class="text-sm"><strong><i class="bi bi-check-circle text-green-600 mr-2"></i>Exemple concret :</strong></p>
                        <p class="text-sm text-gray-700 mt-2">Stock initial = 100 | Entrées = 50 | Sorties = 30 | Ajustement = −5</p>
                        <p class="text-sm font-bold text-green-700 mt-1">Stock final = 100 + 50 − 30 − 5 = <strong>115</strong></p>
                    </div>
                </div>

                <!-- Variation de stock -->
                <div class="bg-purple-50 border-l-4 border-purple-600 p-6">
                    <h3 class="text-xl font-bold text-purple-900 mb-3"><i class="bi bi-graph-up mr-2"></i>Variation de stock</h3>
                    <p class="text-purple-800 mb-3">La variation représente le <strong>changement net</strong> du stock sur une période.</p>
                    <div class="bg-white p-3 rounded border border-purple-200 mt-3">
                        <p class="font-mono text-sm text-gray-700"><strong>Variation = Entrées − Sorties ± Ajustements</strong></p>
                    </div>
                    <p class="text-purple-800 text-sm mt-3"><i class="bi bi-exclamation-triangle text-amber-600 mr-2"></i><strong>Important :</strong> La variation exclud le stock initial. Elle mesure uniquement l'activité.</p>
                </div>
            </div>
        </section>
        <?php if (can('mouvment.view')): ?>
            <!-- ========== SECTION 2 : TYPES DE MOUVEMENTS ========== -->
            <section id="types-mouvements" class="mb-12">
                <div class="bg-gradient-to-r from-orange-600 to-orange-700 text-white p-6 rounded-lg mb-6">
                    <h2 class="text-3xl font-bold mb-2"><i class="bi bi-arrow-left-right mr-3"></i>2. Types de mouvements</h2>
                    <p class="text-orange-100">Chaque type de mouvement a un impact spécifique sur le stock</p>
                </div>

                <div class="bg-white rounded-lg shadow space-y-4 p-6">
                    <!-- ENTRÉE -->
                    <div class="border-l-4 border-green-600 p-4 bg-green-50">
                        <div class="flex items-start">
                            <div class="text-3xl text-green-600 mr-4"><i class="bi bi-graph-up"></i></div>
                            <div class="flex-1">
                                <h3 class="text-lg font-bold text-green-900">Entrée (IN)</h3>
                                <p class="text-green-800 text-sm mt-1"><strong>Effet :</strong> Augmente le stock</p>
                                <p class="text-green-700 text-sm mt-2"><strong>Cas d'usage :</strong> Achat de fournisseur, retour client accepté, importation</p>
                                <p class="text-green-700 text-sm mt-1"><strong>Formule :</strong> Stock += Quantité</p>
                            </div>
                        </div>
                    </div>

                    <!-- SORTIE -->
                    <div class="border-l-4 border-red-600 p-4 bg-red-50">
                        <div class="flex items-start">
                            <div class="text-3xl text-red-600 mr-4"><i class="bi bi-graph-down"></i></div>
                            <div class="flex-1">
                                <h3 class="text-lg font-bold text-red-900">Sortie (OUT)</h3>
                                <p class="text-red-800 text-sm mt-1"><strong>Effet :</strong> Diminue le stock</p>
                                <p class="text-red-700 text-sm mt-2"><strong>Cas d'usage :</strong> Vente client, perte, destruction, exportation, facture validée</p>
                                <p class="text-red-700 text-sm mt-1"><strong>Formule :</strong> Stock −= Quantité</p>
                            </div>
                        </div>
                    </div>

                    <!-- AJUSTEMENT -->
                    <div class="border-l-4 border-yellow-600 p-4 bg-yellow-50">
                        <div class="flex items-start">
                            <div class="text-3xl text-yellow-600 mr-4"><i class="bi bi-tools"></i></div>
                            <div class="flex-1">
                                <h3 class="text-lg font-bold text-yellow-900">Ajustement (ADJUSTMENT)</h3>
                                <p class="text-yellow-800 text-sm mt-1"><strong>Effet :</strong> Corrige le stock (+ ou −)</p>
                                <p class="text-yellow-700 text-sm mt-2"><strong>Cas d'usage :</strong> Découverte d'erreur comptable, perte non documentée, réconciliation inventaire</p>
                                <p class="text-yellow-700 text-sm mt-1"><strong>Formule :</strong> Stock ± Quantité (selon sens)</p>
                            </div>
                        </div>
                    </div>

                    <!-- INVENTAIRE -->
                    <div class="border-l-4 border-purple-600 p-4 bg-purple-50">
                        <div class="flex items-start">
                            <div class="text-3xl text-purple-600 mr-4"><i class="bi bi-clipboard-check"></i></div>
                            <div class="flex-1">
                                <h3 class="text-lg font-bold text-purple-900">Inventaire (INVENTORY)</h3>
                                <p class="text-purple-800 text-sm mt-1"><strong>Effet :</strong> Marqueur de référence (pas d'impact stock direct)</p>
                                <p class="text-purple-700 text-sm mt-2"><strong>Rôle :</strong> Enregistre le stock réel compté = nouvelle référence</p>
                                <p class="text-purple-700 text-sm mt-1"><strong>Usage :</strong> Lors de la clôture d'une session inventaire</p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        <?php endif; ?>
        <!-- ========== SECTION 3 : CALCUL DU STOCK ========== -->
        <?php if (can('adjustment.view')): ?>
            <section id="calcul-stock" class="mb-12">
                <div class="bg-gradient-to-r from-green-600 to-green-700 text-white p-6 rounded-lg mb-6">
                    <h2 class="text-3xl font-bold mb-2"><i class="bi bi-percent mr-3"></i>3. Calcul du stock détaillé</h2>
                    <p class="text-green-100">Exemples pratiques de calcul avec différents scénarios</p>
                </div>

                <div class="bg-white rounded-lg shadow p-6 space-y-6">
                    <!-- Exemple 1 -->
                    <div class="border rounded p-4">
                        <h3 class="font-bold text-gray-800 mb-3"><i class="bi bi-pin-fill mr-2 text-blue-600"></i>Scénario 1 : Stock simple avec mouvements</h3>
                        <div class="grid md:grid-cols-2 gap-4">
                            <div class="bg-gray-50 p-3 rounded text-sm">
                                <p><strong>Données initiales :</strong></p>
                                <ul class="mt-2 space-y-1 text-gray-700">
                                    <li>• Stock initial = 100 unités</li>
                                    <li>• Entrée (achat) = 50 unités</li>
                                    <li>• Sortie (vente) = 30 unités</li>
                                </ul>
                            </div>
                            <div class="bg-green-50 p-3 rounded text-sm border border-green-200">
                                <p><strong>Calcul :</strong></p>
                                <p class="mt-2 font-mono">100 + 50 − 30 = <strong>120</strong></p>
                                <p class="text-gray-600 text-xs mt-2">Stock final = 120 unités</p>
                            </div>
                        </div>
                    </div>

                    <!-- Exemple 2 -->
                    <div class="border rounded p-4">
                        <h3 class="font-bold text-gray-800 mb-3"><i class="bi bi-pin-fill mr-2 text-blue-600"></i>Scénario 2 : Stock avec ajustement inventaire</h3>
                        <div class="grid md:grid-cols-2 gap-4">
                            <div class="bg-gray-50 p-3 rounded text-sm">
                                <p><strong>Données initiales :</strong></p>
                                <ul class="mt-2 space-y-1 text-gray-700">
                                    <li>• Stock théorique = 100 unités</li>
                                    <li>• Entrées = 30 unités</li>
                                    <li>• Sorties = 40 unités</li>
                                    <li>• <strong>Comptage réel = 85</strong></li>
                                </ul>
                            </div>
                            <div class="bg-blue-50 p-3 rounded text-sm border border-blue-200">
                                <p><strong>Calcul :</strong></p>
                                <p class="mt-2 font-mono">100 + 30 − 40 = 90 (théorique)</p>
                                <p class="font-mono">Ajustement = 85 − 90 = −5</p>
                                <p class="text-gray-600 text-xs mt-2">→ Crée ajustement de −5</p>
                                <p class="text-gray-600 text-xs">→ Stock final = 85 unités</p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($show['inventaire']): ?>
        <!-- ========== SECTION 4 : MODULE INVENTAIRE ========== -->
        <section id="module-inventaire" class="mb-12">
            <div class="bg-gradient-to-r from-indigo-600 to-indigo-700 text-white p-6 rounded-lg mb-6">
                <h2 class="text-3xl font-bold mb-2"><i class="bi bi-clipboard-check mr-3"></i>4. Module Inventaire</h2>
                <p class="text-indigo-100">Workflow complet de création à clôture d'inventaire</p>
            </div>

            <div class="bg-white rounded-lg shadow p-6 space-y-6">
                <!-- Création -->
                <div class="border-l-4 border-blue-600 p-4 bg-blue-50">
                    <h3 class="font-bold text-gray-800 mb-2"><i class="bi bi-check-lg text-blue-600 mr-2"></i>Étape 1 : Créer une session d'inventaire</h3>
                    <p class="text-gray-700 text-sm mb-3">Menu <strong>Inventaire</strong> → Bouton <strong>Nouvelle session</strong></p>
                    <div class="bg-white border border-blue-200 p-3 rounded text-sm">
                        <p><strong>Champs :</strong></p>
                        <ul class="mt-2 space-y-1 text-gray-700 ml-4">
                            <li>• <strong>Nom de la session</strong> : Ex "Inventaire février 2026" (obligatoire)</li>
                            <li>• <strong>Notes initiales</strong> : Contexte libre (optionnel)</li>
                        </ul>
                        <p class="text-gray-600 text-xs mt-3"><i class="bi bi-check-circle text-green-600 mr-1"></i>La session démarre en statut <strong>brouillon</strong></p>
                    </div>
                </div>

                <!-- Initialisation -->
                <div class="border-l-4 border-green-600 p-4 bg-green-50">
                    <h3 class="font-bold text-gray-800 mb-2"><i class="bi bi-check-lg text-green-600 mr-2"></i>Étape 2 : Initialiser les produits</h3>
                    <p class="text-gray-700 text-sm mb-3">Bouton <strong>Démarrer l'inventaire</strong> → Initialisation automatique</p>
                    <div class="bg-white border border-green-200 p-3 rounded text-sm">
                        <p><strong>Données créées automatiquement :</strong></p>
                        <ul class="mt-2 space-y-1 text-gray-700 ml-4">
                            <li>• Pour chaque produit actif :</li>
                            <li> └─ Stock théorique = stock calculé actuel</li>
                            <li> └─ Stock réel = 0 (à remplir)</li>
                            <li> └─ Écart = -stock théorique (à corriger)</li>
                            <li> └─ État = <strong>non inventorisé</strong></li>
                        </ul>
                        <p class="text-gray-600 text-xs mt-3"><i class="bi bi-check-circle text-green-600 mr-1"></i>Statut session → <strong>en_progress</strong></p>
                    </div>
                </div>

                <!-- Inventorisation -->
                <div class="border-l-4 border-orange-600 p-4 bg-orange-50">
                    <h3 class="font-bold text-gray-800 mb-2"><i class="bi bi-check-lg text-orange-600 mr-2"></i>Étape 3 : Inventoriser chaque produit</h3>
                    <p class="text-gray-700 text-sm mb-3">Page <strong>Détails session</strong> → Cliquer <strong>Inventoriser</strong></p>
                    <div class="bg-white border border-orange-200 p-3 rounded text-sm">
                        <p><strong>Formulaire d'inventorisation :</strong></p>
                        <ul class="mt-2 space-y-1 text-gray-700 ml-4">
                            <li>• <strong>Stock réel</strong> : Quantité comptée physiquement (obligatoire)</li>
                            <li>• <strong>Raison</strong> : Justification si écart de stock (optionnel)</li>
                        </ul>
                        <p class="text-blue-600 text-xs mt-3 font-semibold"><i class="bi bi-lightbulb text-amber-500 mr-1"></i>Exemple raison :</p>
                        <p class="text-gray-600 text-xs italic">"Casse découverte en stockage", "Livraison retardée", "Perte en transit"</p>
                        <p class="text-gray-600 text-xs mt-3"><i class="bi bi-check-circle text-green-600 mr-1"></i>État produit → <strong>inventorisé</strong></p>
                        <p class="text-gray-600 text-xs"><i class="bi bi-check-circle text-green-600 mr-1"></i>Écart recalculé automatiquement</p>
                    </div>
                </div>

                <!-- Modification -->
                <div class="border-l-4 border-yellow-600 p-4 bg-yellow-50">
                    <h3 class="font-bold text-gray-800 mb-2"><i class="bi bi-check-lg text-yellow-600 mr-2"></i>Étape 4 : Modifier avant clôture</h3>
                    <p class="text-gray-700 text-sm mb-3">Tant que la session n'est pas <strong>validée</strong>, tous les produits restent modifiables</p>
                    <p class="text-gray-700 text-sm">Cliquer sur <strong>Inventoriser</strong> à nouveau pour corriger</p>
                </div>

                <!-- Clôture -->
                <div class="border-l-4 border-red-600 p-4 bg-red-50">
                    <h3 class="font-bold text-gray-800 mb-2"><i class="bi bi-check-lg text-red-600 mr-2"></i>Étape 5 : Clôturer l'inventaire</h3>
                    <p class="text-gray-700 text-sm mb-3">Bouton <strong>Clôturer l'inventaire</strong> (visible après tous produits inventorisés)</p>
                    <div class="bg-white border border-red-200 p-3 rounded text-sm">
                        <p><strong>Formulaire de clôture :</strong></p>
                        <ul class="mt-2 space-y-1 text-gray-700 ml-4">
                            <li>• <strong>Notes finales</strong> : Résumé ou observations (optionnel)</li>
                        </ul>
                        <p class="text-gray-600 text-xs mt-3"><strong>Actions automatiques :</strong></p>
                        <ul class="mt-1 space-y-1 text-gray-700 ml-4">
                            <li><i class="bi bi-check-circle text-green-600 mr-1"></i>Crée mouvement INVENTORY pour chaque produit (marqueur de référence)</li>
                            <li><i class="bi bi-check-circle text-green-600 mr-1"></i>Crée mouvement ADJUSTMENT pour les écarts (si différence détectée)</li>
                            <li><i class="bi bi-check-circle text-green-600 mr-1"></i>Statut session → <strong>validated</strong></li>
                            <li><i class="bi bi-check-circle text-green-600 mr-1"></i>Stock système devient = stock réel comptabilisé</li>
                        </ul>
                    </div>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($show['facturation']): ?>
        <!-- ========== SECTION 5 : FACTURATION ========== -->
        <section id="facturation" class="mb-12">
            <div class="bg-gradient-to-r from-pink-600 to-pink-700 text-white p-6 rounded-lg mb-6">
                <h2 class="text-3xl font-bold mb-2"><i class="bi bi-receipt mr-3"></i>5. Facturation</h2>
                <p class="text-pink-100">Gestion complète des factures avec deux types distincts</p>
            </div>

            <div class="bg-white rounded-lg shadow p-6 space-y-6">
                <!-- Types de factures -->
                <div class="grid md:grid-cols-2 gap-4">
                    <!-- Direct Sale -->
                    <div class="border-l-4 border-blue-600 p-4 bg-blue-50">
                        <h3 class="font-bold text-blue-900 mb-2"><i class="bi bi-bag-check text-blue-600 mr-2"></i>Facture de Vente (Direct Sale)</h3>
                        <ul class="text-blue-800 text-sm space-y-1 ml-4">
                            <li><i class="bi bi-check-circle text-green-600 mr-1"></i><strong>Impact stock :</strong> OUI</li>
                            <li><i class="bi bi-check-circle text-green-600 mr-1"></i><strong>Quand :</strong> À la validation</li>
                            <li><i class="bi bi-check-circle text-green-600 mr-1"></i><strong>Action :</strong> Crée mouvement OUT pour chaque produit</li>
                            <li><i class="bi bi-check-circle text-green-600 mr-1"></i><strong>Cas :</strong> Ventes directes aux clients</li>
                        </ul>
                    </div>

                    <!-- Proforma -->
                    <div class="border-l-4 border-gray-600 p-4 bg-gray-50">
                        <h3 class="font-bold text-gray-900 mb-2"><i class="bi bi-clipboard-check text-gray-700 mr-2"></i>Facture Proforma (Devis)</h3>
                        <ul class="text-gray-800 text-sm space-y-1 ml-4">
                            <li><i class="bi bi-check-circle text-green-600 mr-1"></i><strong>Impact stock :</strong> NON</li>
                            <li><i class="bi bi-check-circle text-green-600 mr-1"></i><strong>Rôle :</strong> Document informatif / devis</li>
                            <li><i class="bi bi-check-circle text-green-600 mr-1"></i><strong>Champs spécifiques :</strong></li>
                            <li> └─ Date d'échéance, Livraison, Adresse, Paiement, Notes</li>
                            <li><i class="bi bi-check-circle text-green-600 mr-1"></i><strong>Actions :</strong> Dupliquer, Modifier avant validation</li>
                        </ul>
                    </div>
                </div>

                <!-- Gestion des items -->
                <div class="border-l-4 border-green-600 p-4 bg-green-50">
                    <h3 class="font-bold text-gray-800 mb-2"><i class="bi bi-plus-circle text-blue-600 mr-2"></i>Gestion des articles de facture</h3>
                    <div class="bg-white border border-green-200 p-3 rounded text-sm space-y-2">
                        <p><strong>Ajout :</strong> Menu "Ajouter un produit" si facture en brouillon</p>
                        <p><strong><i class="bi bi-arrow-repeat text-yellow-600 mr-1"></i>Fusion automatique :</strong> Ajouter le même produit deux fois = quantités fusionnées (pas de doublon)</p>
                        <p><strong><i class="bi bi-pencil text-blue-600 mr-1"></i>Modification quantité :</strong> Champ editable pour proforma en brouillon (avec bouton <i class="bi bi-check-circle text-green-600 mr-1"></i>)</p>
                        <p><strong><i class="bi bi-trash text-red-600 mr-1"></i>Suppression :</strong> Bouton Supprimer → confirmer → article supprimé</p>
                        <p class="text-green-700 font-semibold mt-2"><i class="bi bi-save text-green-600 mr-1"></i><strong>Recalcul automatique :</strong> Total général mis à jour après chaque action</p>
                    </div>
                </div>

                <!-- Gestion du client -->
                <div class="border-l-4 border-purple-600 p-4 bg-purple-50">
                    <h3 class="font-bold text-gray-800 mb-2"><i class="bi bi-people text-purple-600 mr-2"></i>Modification du client</h3>
                    <div class="bg-white border border-purple-200 p-3 rounded text-sm space-y-2">
                        <p><strong>Autorisée si :</strong> Facture en statut <strong>brouillon</strong> (non validée)</p>
                        <p><strong>Interface :</strong> Liste déroulante des clients actifs</p>
                        <p><strong>Comportement :</strong> Client actuel pré-sélectionné automatiquement</p>
                        <p><strong>Après validation :</strong> Client gelé en lecture seule (sécurité comptable)</p>
                        <p class="text-purple-700 font-semibold mt-2"><i class="bi bi-telephone text-purple-600 mr-1"></i><strong>Affichage téléphone :</strong> Si client assigné, son numéro s'affiche</p>
                    </div>
                </div>

                <!-- Document et signature -->
                <div class="border-l-4 border-red-600 p-4 bg-red-50">
                    <h3 class="font-bold text-gray-800 mb-2"><i class="bi bi-file-text text-orange-600 mr-2"></i>Document et signature</h3>
                    <div class="bg-white border border-red-200 p-3 rounded text-sm space-y-2">
                        <p><strong>Texte dynamique en bas du document :</strong></p>
                        <p class="font-mono text-xs bg-gray-100 p-2 rounded mt-1 text-gray-700">
                            "Arrêtée la présente [facture / facture proforma] à la somme totale de : [MONTANT] FCFA"
                        </p>
                        <p class="mt-3"><strong>Zone signature/cachet :</strong> Alignée à droite, libellée à réemplir manuellement après impression</p>
                        <p class="text-gray-600 text-xs mt-2"><i class="bi bi-check-circle text-green-600 mr-1"></i>Applicable à tous les types de facture</p>
                    </div>
                </div>

                <!-- Duplication proforma -->
                <div class="border-l-4 border-orange-600 p-4 bg-orange-50">
                    <h3 class="font-bold text-gray-800 mb-2"><i class="bi bi-clipboard-check text-orange-600 mr-2"></i>Duplication de facture proforma</h3>
                    <div class="bg-white border border-orange-200 p-3 rounded text-sm space-y-2">
                        <p><strong>Bouton :</strong> "<i class="bi bi-clipboard-check mr-1"></i>Dupliquer" (visible sur toute proforma, tout statut)</p>
                        <p><strong>Modale de sélection :</strong> Choisir le client pour la nouvelle proforma</p>
                        <p class="text-orange-700 font-semibold mt-2"><i class="bi bi-arrow-repeat text-orange-600 mr-1"></i><strong>Copie automatique :</strong></p>
                        <ul class="mt-1 space-y-1 text-gray-700 ml-4">
                            <li><i class="bi bi-check-circle text-green-600 mr-1"></i>Tous les produits et quantités</li>
                            <li><i class="bi bi-check-circle text-green-600 mr-1"></i>Champs spécifiques (dates, livraison, paiement, notes)</li>
                            <li><i class="bi bi-check-circle text-green-600 mr-1"></i>Nouveau numéro de facture généré</li>
                            <li><i class="bi bi-check-circle text-green-600 mr-1"></i>Statut = brouillon (prête à édition)</li>
                        </ul>
                    </div>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($show['produits'] || $show['import_export']): ?>
        <!-- ========== SECTION 6 : EXEMPLES CONCRETS ========== -->
        <section id="exemples" class="mb-12">
            <div class="bg-gradient-to-r from-teal-600 to-teal-700 text-white p-6 rounded-lg mb-6">
                <h2 class="text-3xl font-bold mb-2"><i class="bi bi-lightbulb mr-3"></i>6. Exemples concrets</h2>
                <p class="text-teal-100">Parcours complets illustrant les workflows principaux</p>
            </div>

            <div class="bg-white rounded-lg shadow p-6 space-y-6">
                <!-- Exemple 1 : Stock -->
                <div class="border rounded p-4 bg-gradient-to-r from-blue-50 to-blue-100">
                    <h3 class="font-bold text-blue-900 text-lg mb-3"><i class="bi bi-search mr-2"></i>Exemple 1 : Mouvements de stock simples</h3>
                    <div class="space-y-2 text-sm">
                        <div class="bg-white p-2 rounded">
                            <p><strong>Produit :</strong> Chemise Oxford Bleu / SKU : CH-OX-BL</p>
                        </div>
                        <div class="bg-white p-2 rounded">
                            <p><strong>Stock initial :</strong> 50 unités</p>
                        </div>
                        <div class="bg-white p-2 rounded">
                            <p><strong>Jour 1 :</strong> Achat 100 unités → Créer mouvement IN : +100</p>
                            <p class="text-gray-600 text-xs">Calcul : 50 + 100 = <strong>150</strong></p>
                        </div>
                        <div class="bg-white p-2 rounded">
                            <p><strong>Jour 5 :</strong> Vente 80 unités → Créer mouvement OUT : −80</p>
                            <p class="text-gray-600 text-xs">Calcul : 150 − 80 = <strong>70</strong></p>
                        </div>
                        <div class="bg-white p-2 rounded">
                            <p><strong>Jour 10 :</strong> Découverte perte : 5 unités → Ajustement : −5</p>
                            <p class="text-gray-600 text-xs">Calcul : 70 − 5 = <strong>65 unités (final)</strong></p>
                        </div>
                    </div>
                </div>

                <!-- Exemple 2 : Inventaire -->
                <div class="border rounded p-4 bg-gradient-to-r from-indigo-50 to-indigo-100">
                    <h3 class="font-bold text-indigo-900 text-lg mb-3"><i class="bi bi-clipboard-check text-indigo-600 mr-2"></i>Exemple 2 : Inventaire avec écart</h3>
                    <div class="space-y-2 text-sm">
                        <div class="bg-white p-2 rounded">
                            <p><strong>Contexte :</strong> Inventaire février 2026</p>
                        </div>
                        <div class="bg-white p-2 rounded">
                            <p><strong>Produit Pantalon Noir / SKU : PT-NK</strong></p>
                            <p class="text-gray-600 text-xs">Stock théorique = 80</p>
                        </div>
                        <div class="bg-white p-2 rounded">
                            <p><strong>Comptage réel :</strong> 75 unités</p>
                            <p class="text-gray-600 text-xs">Écart = 80 − 75 = −5 (perte non documentée)</p>
                        </div>
                        <div class="bg-white p-2 rounded">
                            <p><strong>Raison saisie :</strong> "Casse en stockage, découverte lors du comptage"</p>
                        </div>
                        <div class="bg-white p-2 rounded">
                            <p><strong>À la clôture :</strong></p>
                            <ul class="mt-1 space-y-1 text-gray-700 ml-4">
                                <li><i class="bi bi-check-circle text-green-600 mr-1"></i>Mouvement INVENTORY créé (marqueur)</li>
                                <li><i class="bi bi-check-circle text-green-600 mr-1"></i>Mouvement ADJUSTMENT −5 créé (correction)</li>
                                <li><i class="bi bi-check-circle text-green-600 mr-1"></i>Stock final système = 75 (=stock réel)</li>
                            </ul>
                        </div>
                    </div>
                </div>

                <!-- Exemple 3 : Facture -->
                <div class="border rounded p-4 bg-gradient-to-r from-pink-50 to-pink-100">
                    <h3 class="font-bold text-pink-900 text-lg mb-3"><i class="bi bi-bag-check text-pink-600 mr-2"></i>Exemple 3 : Workflow facturation proforma → vente</h3>
                    <div class="space-y-2 text-sm">
                        <div class="bg-white p-2 rounded">
                            <p><strong>Étape 1 : Créer facture proforma</strong></p>
                            <p class="text-gray-600 text-xs">Type : Proforma | Client : Entreprise ABC | Date échéance : 28/02/2026</p>
                        </div>
                        <div class="bg-white p-2 rounded">
                            <p><strong>Étape 2 : Ajouter produits</strong></p>
                            <ul class="mt-1 space-y-1 text-gray-700 ml-4">
                                <li>• Chemise Oxford x 10 @ 50 FCFA = 500 FCFA</li>
                                <li>• Pantalon Noir x 5 @ 80 FCFA = 400 FCFA</li>
                                <li>Total proforma = 900 FCFA</li>
                            </ul>
                        </div>
                        <div class="bg-white p-2 rounded">
                            <p><strong>Étape 3 : Dupliquer avec changement de statut</strong></p>
                            <p class="text-gray-600 text-xs">Cliquer "Dupliquer", choisir client ABC, puis modifier type → Direct Sale</p>
                        </div>
                        <div class="bg-white p-2 rounded">
                            <p><strong>Étape 4 : Valider facture vente</strong></p>
                            <p class="text-gray-600 text-xs">À la validation : création mouvements OUT automatiques</p>
                        </div>
                        <div class="bg-white p-2 rounded">
                            <p><strong>Résultat stock :</strong></p>
                            <ul class="mt-1 space-y-1 text-gray-700 ml-4">
                                <li>• Chemises : stock -10 unités</li>
                                <li>• Pantalons : stock -5 unités</li>
                                <li>• Mouvements OUT tracés avec référence "FACTURE-FAC-2026-002"</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <!-- FAQ -->
    <section class="mb-12">
        <div class="bg-gradient-to-r from-gray-600 to-gray-700 text-white p-6 rounded-lg mb-6">
            <h2 class="text-3xl font-bold mb-2"><i class="bi bi-question-circle mr-3"></i>Questions fréquentes</h2>
        </div>

        <div class="bg-white rounded-lg shadow p-6 space-y-4">
            <div class="border-l-4 border-gray-400 p-4">
                <p class="font-bold text-gray-800 mb-2">Q: Quel est l'impact d'une facture validée sur le stock ?</p>
                <p class="text-gray-700 text-sm">R: Seules les factures de type "Direct Sale" impactent le stock. À la validation, un mouvement OUT est créé pour chaque produit. Les proformas n'impactent pas le stock.</p>
            </div>

            <div class="border-l-4 border-gray-400 p-4">
                <p class="font-bold text-gray-800 mb-2">Q: Puis-je changer le client après avoir créé la facture ?</p>
                <p class="text-gray-700 text-sm">R: Oui, tant que la facture est en brouillon. Une fois validée, le client devient immutable (protection comptable).</p>
            </div>

            <div class="border-l-4 border-gray-400 p-4">
                <p class="font-bold text-gray-800 mb-2">Q: Comment fonctionne la duplication de proforma ?</p>
                <p class="text-gray-700 text-sm">R: Cliquez "Dupliquer" sur une proforma, une modale vous demande de choisir le client. Une nouvelle proforma est créée avec les mêmes produits, champs et un nouveau numéro.</p>
            </div>

            <div class="border-l-4 border-gray-400 p-4">
                <p class="font-bold text-gray-800 mb-2">Q: Que se passe-t-il pendant la clôture d'inventaire ?</p>
                <p class="text-gray-700 text-sm">R: Deux mouvements sont créés : un INVENTORY (marqueur de nouvelle référence) et un ADJUSTMENT si écart détecté. Le stock système devient égal au stock réel comptabilisé.</p>
            </div>

            <div class="border-l-4 border-gray-400 p-4">
                <p class="font-bold text-gray-800 mb-2">Q: Puis-je ajouter un même produit plusieurs fois dans une facture ?</p>
                <p class="text-gray-700 text-sm">R: Non, les quantités sont automatiquement fusionnées. Ajouter le même produit deux fois augmente la quantité au lieu de créer une deuxième ligne.</p>
            </div>

            <div class="border-l-4 border-gray-400 p-4">
                <p class="font-bold text-gray-800 mb-2">Q: Où voir l'historique des mouvements d'un produit ?</p>
                <p class="text-gray-700 text-sm">R: Page Détails produit → Section "Mouvements". Chaque mouvement indique type, quantité, date, utilisateur et raison (si fournie).</p>
            </div>
        </div>
    </section>
</div>

<?php
$pageContent = ob_get_clean();
$pageTitle = 'Documentation - ' . APP_NAME;
include 'views/layout.php';
?>