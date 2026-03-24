<?php
ob_start();
require_once 'config/config.php';
require_once 'helpers/functions.php';

requireLogin();
require_once 'helpers/page_access_middleware.php';
require_once 'models/Invoice.php';
require_once 'models/Product.php';
require_once 'models/Client.php';
require_once 'models/StockMouvment.php';

$invoiceModel = new Invoice($pdo);
$productModel = new Product($pdo);
$clientModel = new Client($pdo);
$mouvmentModel = new StockMouvment($pdo);

// Audit service for traceability
require_once 'services/AuditLogService.php';
$__auditService = new AuditLogService($pdo);

$invoiceId = intval($_GET['id'] ?? 0);
if ($invoiceId <= 0) {
    header("Location: " . BASE_URL . "/invoices.php");
    exit;
}


$invoice = $invoiceModel->getById($invoiceId);
$items = $invoiceModel->getItems($invoiceId);
$products = $productModel->getAll();
$clients = $clientModel->getAll();

$invoicesList = [$invoice]; // par défaut, la liste contient la facture actuelle
if ($invoice['type'] === 'proforma') {
    enforce_permission('invoice.proforma.view');
} else {
    enforce_permission('invoice.view');
}
$invoiceNumber = $invoice['parent_invoice_number'] ?? $invoice['invoice_number'];
$invoicesList = $invoiceModel->getByParentInvoiceNumber($invoiceNumber);
// Print-only mode (minimal page for printing)
$printMode = isset($_GET['print']) && $_GET['print'] == '1';
if ($invoice['type'] === 'proforma' && !can('invoice.proforma.print')) {
    header('Location: ' . BASE_URL . '/403.php?error=unauthorized');
    exit;
}
if ($printMode) {
    // Minimal HTML for printing invoice only
?>
    <!DOCTYPE html>
    <html lang="fr">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Facture <?php echo escape($invoice['invoice_number']); ?></title>
        <link rel="stylesheet" href="<?= BASE_URL; ?>/src/output.css">
        <style>
            /* Preserve colors and borders when printing */
            * {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            body {
                font-family: Arial, Helvetica, sans-serif;
                color: #111;
                margin: 0;
                padding: 20px;
            }

            #topHeader {
                width: 100%;
                height: 40px;
                background-color: var(--color-secondary);
                margin-bottom: 20px;
                padding-right: 10%;
                overflow: visible;
            }

            #topHeader img {
                max-height: 50px;
                object-fit: contain;
            }

            .header {
                display: flex;
                justify-content: space-between;
                align-items: flex-start;
                margin-bottom: 20px;
            }

            h1 {
                margin: 0 0 8px 0;
                font-size: 20px;
            }

            .muted {
                color: #666;
                font-size: 13px;
            }

            table {
                width: 100%;
                border-collapse: collapse;
                margin-top: 10px;
            }

            table thead th,
            table tbody td {
                border: 1px solid #222;
            }

            th,
            td {
                padding: 8px 6px;
                text-align: left;
            }

            th {
                background: #f7f7f7;
                font-weight: 600;
            }

            tfoot td {
                border-top: 2px solid #000;
                font-weight: 700;
            }

            .text-right {
                text-align: right;
            }

            /* Ensure links don't show ugly underlines in print */
            a {
                color: inherit;
                text-decoration: none;
            }

            @media print {
                body {
                    padding: 10mm;
                }

                /* Force visible borders and background colors */
                table thead th {
                    -webkit-print-color-adjust: exact;
                    print-color-adjust: exact;
                }
            }
        </style>
    </head>

    <body>
        <div id="topHeader" class="flex justify-end items-center">
            <div class="bg-white px-6">
                <img src="<?= BASE_URL; ?>/public/images/logo.png" alt="">
            </div>
        </div>
        <div class="header">
            <div>
                <h1>
                    <?php
                    $invoiceType = $invoice['type'] ?? 'direct_sale';
                    if ($invoiceType === 'proforma') {
                        echo 'Facture Proforma';
                    } else {
                        echo 'Facture';
                    }
                    ?>
                </h1>
                <div class="muted">Numéro: <?php echo escape($invoice['invoice_number']); ?></div>
                <?php if (!empty($invoice['parent_invoice_number'])): ?>
                    <div class="muted">Facture parente: <?php echo escape($invoice['parent_invoice_number']); ?></div>
                <?php endif; ?>
            </div>
            <div class="muted">
                <div>Date: <?php echo formatDate($invoice['invoice_date'], 'd/m/Y'); ?></div>
                <?php if ($invoice['due_date']): ?>
                    <div>Date d'écheance: <?php echo formatDate($invoice['due_date'], 'd/m/Y'); ?></div>
                <?php endif; ?>
                <div>Client: <?php echo escape($invoice['client_name'] ?? 'N/A'); ?></div>
                <?php if ($invoice['client_phone']): ?>
                    <div>Tél: <?php echo escape($invoice['client_phone']); ?></div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Proforma-specific information on print -->
        <?php if ($invoiceType === 'proforma'): ?>
            <div style="margin-top: 15px; padding: 10px; border: 1px solid #ccc; background: #f9f9f9; font-size: 12px;">
                <h3 style="margin: 0 0 8px 0; font-weight: bold;">Informations Proforma</h3>
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <?php if ($invoice['due_date']): ?>
                            <td style="width: 33%; padding: 4px;"><strong>Date d'échéance:</strong> <?php echo formatDate($invoice['due_date'], 'd/m/Y'); ?></td>
                        <?php endif; ?>
                        <?php if ($invoice['delivery_date']): ?>
                            <td style="width: 33%; padding: 4px;"><strong>Date livraison:</strong> <?php echo formatDate($invoice['delivery_date'], 'd/m/Y'); ?></td>
                        <?php endif; ?>
                        <?php if ($invoice['payment_mode']): ?>
                            <td style="width: 33%; padding: 4px;"><strong>Paiement:</strong> <?php echo escape($invoice['payment_mode']); ?></td>
                        <?php endif; ?>
                    </tr>
                </table>
                <?php if ($invoice['delivery_address']): ?>
                    <div style="margin-top: 8px;"><strong>Adresse livraison:</strong> <br><?php echo escape($invoice['delivery_address']); ?></div>
                <?php endif; ?>
                <?php if ($invoice['requirements']): ?>
                    <div style="margin-top: 8px;"><strong>Conditions particulières:</strong> <br><?php echo escape($invoice['requirements']); ?></div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if ($invoice['paid_type'] !== "cash"): ?>
            <div class="text-center">
                <div class="p-2 inline text-center rounded-2xl bg-secondary/10 text-secondary font-bold text-sm">
                    Facture <?php echo getInvoicePaidTypeLabel($invoice['paid_type']); ?>
                </div>
            </div>
        <?php endif; ?>
        <table>
            <thead>
                <tr>
                    <th>Produit</th>
                    <th>Réf</th>
                    <th class="text-right">Quantité</th>
                    <th class="text-right">PU HT</th>
                    <th class="text-right">Remise</th>
                    <th class="text-right">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td class="text-sm"><?php echo escape($item['name']); ?></td>
                        <td><?php echo escape($item['sku']); ?></td>
                        <td class="text-right"><?php echo $item['quantity']; ?></td>
                        <td class="text-right"><?php echo number_format($item['unit_price']); ?>F</td>
                        <td class="text-right"><?php echo number_format($item['discount']); ?>F</td>
                        <td class="text-right"><?php echo number_format($item['subtotal']); ?>F</td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <!-- resum -->
        <div class="flex gap-3 justify-between mt-4">
            <div class="flex-1/2">
                <?php if ($invoice['paid_type'] !== "cash"): ?>
                    <table class="table">
                        <tr class="text-sm">
                            <th class="text-[13px]">Type de paiement :</th>
                            <td class="text-sm"><span class="float-end"><?php echo getInvoicePaidTypeLabel($invoice['paid_type']); ?></span></td>
                        </tr>
                        <tr class="text-sm">
                            <th>Montant payé</th>
                            <td><span class="float-end"><?php echo formatPrice($invoice['paid']); ?></span></td>
                        </tr>
                        <tr class="text-sm">
                            <th>Total payé</th>
                            <td><span class="float-end"><?php echo formatPrice($invoice['total_paid']); ?></span></td>
                        </tr>
                        <tr class="text-sm">
                            <th>Reste à payer</th>
                            <td><span class="float-end"><?php echo formatPrice($invoice['balance']); ?></span></td>
                        </tr>
                    </table>
                <?php endif; ?>
            </div>
            <div class="flex-1/2">
                <table class="table">
                    <tr class="text-sm">
                        <th>Sous total :</th>
                        <td><span class="float-end"><?php echo formatPrice($invoice['subtotal']); ?></span></td>
                    </tr>
                    <?php if ($invoice['other_fees'] > 0): ?>
                        <tr>
                            <th class="text-sm line-clamp-1"><?= $invoice['other_fees_description']; ?></th>
                            <td><span class="float-end"><?php echo formatPrice($invoice['other_fees']); ?></span></td>
                        </tr>
                    <?php endif; ?>
                    <tr class="text-sm">
                        <th>Remise</th>
                        <td><span class="float-end"><?php echo formatPrice($invoice['discount']); ?></span></td>
                    </tr>
                    <tr class="text-sm">
                        <th>Total</th>
                        <td><span class="float-end font-bold"><?php echo formatPrice($invoice['total_amount']); ?></span></td>
                    </tr>
                </table>
            </div>
        </div>

        <div style="margin-top: 40px; padding-top: 20px; border-top: 1px solid #ccc; text-align: center; font-weight: bold; font-size: 13px;">
            <?php
            $invoiceType = $invoice['type'] ?? 'direct_sale';
            $facture_label = ($invoiceType === 'proforma') ? 'facture proforma' : 'facture';
            ?>
            <p>Arrêtée la présente <?php echo $facture_label; ?> à la somme totale de: <strong><?php echo formatPrice($invoice['total_amount']); ?> FCFA</strong></p>
        </div>

        <div style="margin-top: 60px; padding-top: 30px; display: flex; justify-content: flex-end; padding-right: 50px;">
            <div style="text-align: center; color: #333; font-size: 11px;">
                <p style="margin: 30px 0 0 0; border-top: 1px solid #333; padding-top: 10px; width: 150px;">Signature et cachet</p>
            </div>
        </div>

        <script>
            // Trigger print and close window after printing (for convenience)
            window.print();
            // Optionally close the tab when printing is done
            window.onafterprint = function() {
                window.close();
            };
        </script>
    </body>

    </html>
<?php
    exit;
}

$message = $_GET['message'] ?? '';
$messageType = 'info';
if ($message === 'payment_recorded') {
    $message = "Paiement enregistré avec succès";
    $messageType = 'success';
} else {
    $message = '';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] === 'add_item') {
        if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            $message = "Erreur de sécurité";
            $messageType = 'error';
        } else {
            $message = '';
            // check selling price and discount if not empty and are valid numbers
            if (isset($_POST['unit_price']) && !is_numeric($_POST['unit_price'])) {
                $message = "Prix unitaire invalide";
                $messageType = 'error';
            } else if (isset($_POST['item_discount']) && !is_numeric($_POST['item_discount'])) {
                $message = "Remise invalide";
                $messageType = 'error';
            }
            if ($invoice['type'] === 'proforma') {
                enforce_permission('invoice.proforma.create');
            } else {
                enforce_permission('invoice.create');
            }
            $productId = intval($_POST['product_id']);
            $invoiceBefore = $invoice;
            $quantity = intval($_POST['quantity']);
            $sellingPrice = intval($_POST['unit_price']);
            $discount = intval($_POST['item_discount'] ?? 0);
            // validate required fields
            if ($productId <= 0 || $quantity <= 0) {
                $message = 'Veuillez sélectionner un produit et une quantité valide';
                $messageType = 'error';
            }

            if ($message === '') {
                $product = $productModel->getById($productId);
                if ($product && $quantity > 0 && $sellingPrice >= 0 && $discount >= 0) {
                    if ($invoiceModel->addOrUpdateItem($invoiceId, $productId, $quantity, $sellingPrice, $discount)) {
                        // NOTE: Stock is NOT decremented here - only when invoice is validated
                        // This prevents double decrement (once on add, once on validate)

                        $message = "Produit ajouté à la facture (ou quantité mise à jour)";
                        $messageType = 'success';

                        // Recharger
                        try {
                            $invoiceAfter = $invoiceModel->getById($invoiceId);
                            $__auditService->logAction(getCurrentUser(), 'update', 'invoices', 'Ajout produit à la facture', 'invoices', $invoiceId, $invoiceBefore ?: null, $invoiceAfter ?: null);
                        } catch (Exception $e) {
                            error_log('Audit logging failed: ' . $e->getMessage());
                        }
                        header("Refresh:0");
                    }
                }
            }
        }
    }

    if (isset($_POST['action']) && $_POST['action'] === 'complete_invoice') {
        if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            $message = "Erreur de sécurité";
            $messageType = 'error';
        } else {
            if ($invoice['type'] === 'proforma') {
                enforce_permission('invoice.proforma.validate');
                $invoiceBefore = $invoice;
                $result = $invoiceModel->validateInvoice($invoiceId);
                if ($result) {
                    try {
                        $invoiceAfter = $invoiceModel->getById($invoiceId);
                        $__auditService->logAction(getCurrentUser(), 'update', 'invoices', 'Validation proforma', 'invoices', $invoiceId, $invoiceBefore ?: null, $invoiceAfter ?: null);
                    } catch (Exception $e) {
                        error_log('Audit logging failed: ' . $e->getMessage());
                    }
                    $message = "Facture validée avec succès";
                    $messageType = 'success';
                    header("Refresh:0");
                } else {
                    $message = "Erreur lors de la validation de la facture";
                    $messageType = 'error';
                }
            } else {
                enforce_permission('invoice.validate');
                // Redirect to payment management page to collect payment details
                header("Location: " . BASE_URL . "/invoice_payment?id=" . $invoiceId);
                exit;
            }
        }
    }

    if (isset($_POST['action']) && $_POST['action'] === 'delete_invoice') {
        if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            $message = "Erreur de sécurité";
            $messageType = 'error';
        } else {
            if ($invoice['type'] === 'proforma') {
                enforce_permission('invoice.proforma.delete');
            } else {
                enforce_permission('invoice.delete');
            }
            // capture old values for audit
            $invoiceBeforeDelete = $invoiceModel->getById($invoiceId);
            if ($invoiceModel->delete($invoiceId)) {
                try {
                    $__auditService->logAction(getCurrentUser(), 'delete', 'invoices', 'Suppression de la facture', 'invoices', $invoiceId, $invoiceBeforeDelete ?: null, null);
                } catch (Exception $e) {
                    error_log('Audit logging failed: ' . $e->getMessage());
                }

                header("Location: " . BASE_URL . "/invoices.php?message=deleted");
                exit;
            } else {
                $message = "Impossible de supprimer cette facture (elle doit être en brouillon)";
                $messageType = 'error';
            }
        }
    }

    if (isset($_POST['action']) && $_POST['action'] === 'duplicate_invoice') {
        if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            $message = "Erreur de sécurité";
            $messageType = 'error';
        } else {
            if ($invoice['type'] === 'proforma') {
                enforce_permission('invoice.proforma.duplicate');
            }
            $newClientId = isset($_POST['new_client_id']) ? (intval($_POST['new_client_id']) ?: null) : null;

            // Récupérer la facture originale
            $originalInvoice = $invoiceModel->getById($invoiceId);

            // Si pas de client specified, utiliser le client original
            if ($newClientId === null && isset($_POST['new_client_id'])) {
                $newClientId = $originalInvoice['client_id'];
            } elseif ($newClientId === null) {
                // Utiliser le client original par défaut
                $newClientId = $originalInvoice['client_id'];
            }

            // Créer la duplication avec le nouveau client
            $newInvoiceId = $invoiceModel->duplicateWithClient($invoiceId, getCurrentUser(), $newClientId);
            if ($newInvoiceId) {
                try {
                    $newInvoice = $invoiceModel->getById($newInvoiceId);
                    $__auditService->logAction(getCurrentUser(), 'create', 'invoices', 'Duplication facture', 'invoices', $newInvoiceId, null, $newInvoice ?: null);
                } catch (Exception $e) {
                    error_log('Audit logging failed: ' . $e->getMessage());
                }
                header("Location: " . BASE_URL . "/invoice-detail.php?id=" . $newInvoiceId);
                exit;
            } else {
                $message = "Erreur lors de la duplication de la facture";
                $messageType = 'error';
            }
        }
    }

    if (isset($_POST['action']) && $_POST['action'] === 'update_proforma') {
        if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            $message = "Erreur de sécurité";
            $messageType = 'error';
        } else {
            if ($invoice['type'] === 'proforma') {
                enforce_permission('invoice.proforma.update');
            }
            // Only allow modification for proforma invoices
            if (($invoice['type'] ?? 'direct_sale') === 'proforma') {
                $updateData = [
                    'due_date' => !empty($_POST['due_date']) ? sanitize($_POST['due_date']) : null,
                    'delivery_date' => !empty($_POST['delivery_date']) ? sanitize($_POST['delivery_date']) : null,
                    'delivery_address' => !empty($_POST['delivery_address']) ? sanitize($_POST['delivery_address']) : null,
                    'payment_mode' => !empty($_POST['payment_mode']) ? sanitize($_POST['payment_mode']) : null,
                    'requirements' => !empty($_POST['requirements']) ? sanitize($_POST['requirements']) : null,
                    'notes' => !empty($_POST['notes']) ? sanitize($_POST['notes']) : null
                ];

                $invoiceBefore = $invoice;
                if ($invoiceModel->update($invoiceId, $updateData)) {
                    try {
                        $invoiceAfter = $invoiceModel->getById($invoiceId);
                        $__auditService->logAction(getCurrentUser(), 'update', 'invoices', 'Mise à jour proforma', 'invoices', $invoiceId, $invoiceBefore ?: null, $invoiceAfter ?: null);
                    } catch (Exception $e) {
                        error_log('Audit logging failed: ' . $e->getMessage());
                    }
                    $message = "Informations de proforma mises à jour";
                    $messageType = 'success';
                    header("Refresh:0");
                } else {
                    $message = "Erreur lors de la mise à jour";
                    $messageType = 'error';
                }
            } else {
                $message = "Seules les proformas peuvent être modifiées";
                $messageType = 'error';
            }
        }
    }

    if (isset($_POST['action']) && $_POST['action'] === 'delete_item') {
        if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            $message = "Erreur de sécurité";
            $messageType = 'error';
        } else {
            // Only allow deletion for draft invoices
            enforce_permission('invoice.item.delete');
            if ($invoice['status'] === 'draft') {
                $itemId = intval($_POST['item_id'] ?? 0);
                $invoiceBefore = $invoice;
                if ($itemId > 0 && $invoiceModel->deleteItem($itemId)) {
                    try {
                        $invoiceAfter = $invoiceModel->getById($invoiceId);
                        $__auditService->logAction(getCurrentUser(), 'update', 'invoices', 'Suppression produit de la facture', 'invoices', $invoiceId, $invoiceBefore ?: null, $invoiceAfter ?: null);
                    } catch (Exception $e) {
                        error_log('Audit logging failed: ' . $e->getMessage());
                    }
                    $message = "Produit supprimé de la facture";
                    $messageType = 'success';
                    header("Refresh:0");
                } else {
                    $message = "Erreur lors de la suppression du produit";
                    $messageType = 'error';
                }
            } else {
                $message = "Impossible de modifier une facture validée";
                $messageType = 'error';
            }
        }
    }

    if (isset($_POST['action']) && $_POST['action'] === 'update_item_quantity') {
        if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            $message = "Erreur de sécurité";
            $messageType = 'error';
        } else {
            // Only allow modification for draft and proforma invoices
            if ($invoice['status'] === 'draft') {
                $itemId = intval($_POST['item_id'] ?? 0);
                $newQuantity = intval($_POST['quantity'] ?? 0);
                enforce_permission('invoice.item.update');
                if ($itemId > 0 && $newQuantity > 0) {
                    // Get item details
                    $stmt = $pdo->prepare("SELECT unit_price, discount FROM invoice_items WHERE id = ?");
                    $stmt->execute([$itemId]);
                    $item = $stmt->fetch();

                    if ($item) {
                        $newSubtotal = $newQuantity * $item['unit_price'] - $item['discount'];
                        $stmt = $pdo->prepare("UPDATE invoice_items SET quantity = ?, subtotal = ? WHERE id = ?");
                        $invoiceBefore = $invoice;
                        if ($stmt->execute([$newQuantity, $newSubtotal, $itemId])) {
                            $invoiceModel->updateTotal($invoiceId);
                            try {
                                $invoiceAfter = $invoiceModel->getById($invoiceId);
                                $__auditService->logAction(getCurrentUser(), 'update', 'invoices', 'Mise à jour quantité article facture', 'invoices', $invoiceId, $invoiceBefore ?: null, $invoiceAfter ?: null);
                            } catch (Exception $e) {
                                error_log('Audit logging failed: ' . $e->getMessage());
                            }
                            $message = "Quantité mise à jour";
                            $messageType = 'success';
                            header("Refresh:0");
                        } else {
                            $message = "Erreur lors de la mise à jour";
                            $messageType = 'error';
                        }
                    }
                } else {
                    $message = "Quantité invalide";
                    $messageType = 'error';
                }
            } else {
                $message = "Modification uniquement possible pour proformas en brouillon";
                $messageType = 'error';
            }
        }
    }

    if (isset($_POST['action']) && $_POST['action'] === 'update_invoice_infos') {
        if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            $message = "Erreur de sécurité";
            $messageType = 'error';
        } else {
            // Only allow client change for draft invoices
            if ($invoice['status'] === 'draft') {
                $message = '';
                $newClientId = isset($_POST['client_id']) ? (intval($_POST['client_id']) ?: $invoice['client_id']) : $invoice['client_id'];
                $discount = isset($_POST['discount']) ? intval($_POST['discount']) : 0;
                $otherFees = isset($_POST['other_fees']) ? intval($_POST['other_fees']) : 0;
                $otherFeesDescription = isset($_POST['other_fees_description']) ? sanitize($_POST['other_fees_description']) : null;
                $newType = isset($_POST['type']) ? sanitize($_POST['type']) : $invoice['type'];
                if (!is_numeric($otherFees)) {
                    $message = "Frais supplémentaires invalides";
                    $messageType = 'error';
                } else if ($otherFees > 0 && ($otherFeesDescription === null || empty($otherFeesDescription))) {
                    $message = "Description des frais supplémentaires requise";
                    $messageType = 'error';
                } else if ($newClientId && $newClientId !== $invoice['client_id']) {
                    // enforce_permission('invoice.change_client');
                } else if (empty($_POST['invoice_date']) || !strtotime($_POST['invoice_date'])) {
                    $message = 'La date n\'est pas valide';
                    $messageType = 'error';
                } else if ($_POST['invoice_date'] > date('Y-m-d')) {
                    $message = 'La date ne peut pas être dans le futur';
                    $messageType = 'error';
                } else if ($discount < 0) {
                    $message = "Remise invalide";
                    $messageType = 'error';
                } else if (!$newType || !in_array($newType, ['direct_sale', 'proforma'])) {
                    $message = "Type de mouvement invalide";
                    $messageType = 'error';
                }
                if ($message === '') {
                    $updateData = [
                        'type' => $newType,
                        'discount' => $discount,
                        'invoice_date' => $_POST['invoice_date'],
                        'other_fees' => $otherFees,
                        'other_fees_description' => $otherFeesDescription
                    ];
                    $invoiceBefore = $invoice;
                    if ($invoiceModel->update($invoiceId, $updateData)) {
                        try {
                            $invoiceAfter = $invoiceModel->getById($invoiceId);
                            $__auditService->logAction(getCurrentUser(), 'update', 'invoices', 'Mise à jour informations facture', 'invoices', $invoiceId, $invoiceBefore ?: null, $invoiceAfter ?: null);
                        } catch (Exception $e) {
                            error_log('Audit logging failed: ' . $e->getMessage());
                        }
                        $message = "Informations et type mis à jour";
                        $messageType = 'success';
                        header("Refresh:0");
                    } else {
                        $message = "Erreur lors de la mise à jour des informations et du type";
                        $messageType = 'error';
                    }
                }
            } else {
                $message = "Impossible de changer les informations ou le type d'une facture validée";
                $messageType = 'error';
            }
        }
    }
}

?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Facture <?php echo escape($invoice['invoice_number']); ?> - <?php echo APP_NAME; ?></title>
    <!-- <link rel="stylesheet" href="src/output.css"> -->
    <link rel="stylesheet" href="src/output.css">
</head>

<body class="bg-gray-50">

    <div class="container mx-auto px-4 py-8">
        <!-- Messages -->
        <?php if ($message) {
            displayMsg($message, $messageType);
        } ?>

        <!-- En-tête de facture -->
        <div class="flex justify-between items-start mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800">
                    <?php
                    $invoiceType = $invoice['type'] ?? 'direct_sale';
                    if ($invoiceType === 'proforma') {
                        echo 'Facture Proforma';
                    } else {
                        echo 'Facture';
                    }
                    ?>
                </h1>
                <p class="text-gray-600 text-lg">Numéro: <?php echo escape($invoice['invoice_number']); ?></p>
            </div>
            <div class="text-right">
                <p class="text-sm text-gray-600">Date: <?php echo formatDate($invoice['invoice_date'], 'd/m/Y'); ?></p>
                <p class="text-sm text-gray-600">Créateur: <?php echo escape($invoice['user_name']); ?></p>
                <div class="mt-2 flex flex-col gap-2">
                    <span class="inline-block px-3 py-1 rounded-lg text-sm font-semibold 
                        <?php
                        $typeColors = ['direct_sale' => 'bg-blue-100 text-blue-800', 'proforma' => 'bg-gray-100 text-gray-800'];
                        $typeLabels = ['direct_sale' => 'Vente directe', 'proforma' => 'Facture Proforma'];
                        echo $typeColors[$invoiceType] ?? 'bg-gray-100 text-gray-800';
                        ?>">
                        <?php echo $typeLabels[$invoiceType] ?? 'Inconnu'; ?>
                    </span>
                    <span class="inline-block px-3 py-1 rounded-lg text-sm font-semibold 
                        <?php
                        $statusColors = ['draft' => 'bg-yellow-100 text-yellow-800', 'pending' => 'bg-orange-100 text-orange-800', 'completed' => 'bg-green-100 text-green-800', 'cancelled' => 'bg-red-100 text-red-800'];
                        echo $statusColors[$invoice['status']] ?? 'bg-gray-100 text-gray-800';
                        $statusLabels = ['draft' => 'Brouillon', 'pending' => 'En attente', 'completed' => 'Complétée', 'cancelled' => 'Annulée'];
                        ?>">
                        <?php echo $statusLabels[$invoice['status']] ?? 'Inconnu'; ?>
                    </span>
                </div>
            </div>
        </div>

        <!-- Client Selection -->
        <div class="bg-white rounded-lg shadow p-6 mb-6">
            <h3 class="text-lg font-bold mb-4">Informations principales</h3>
            <?php if ($invoice['status'] === 'draft'): ?>
                <form method="POST" class="flex flex-col gap-4">
                    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                    <input type="hidden" name="action" value="update_invoice_infos">
                    <?php if (can('invoice.change_client')): ?>
                        <select name="client_id" class="flex-1 form-input searchable-select">
                            <?php foreach ($clients as $client): ?>
                                <option value="<?php echo $client['id']; ?>" <?php echo (int)$invoice['client_id'] === (int)$client['id'] ? 'selected' : ''; ?>>
                                    <?php echo escape($client['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>

                    <!-- facture type -->
                    <?php if ($invoice['type'] == 'proforma' && can('invoice.proforma.to_sale')): ?>
                        <select name="type" class="flex-1 form-input">
                            <option value="direct_sale" <?php echo $invoice['type'] === 'direct_sale' ? 'selected' : ''; ?>>Vente directe</option>
                            <option value="proforma" <?php echo $invoice['type'] === 'proforma' ? 'selected' : ''; ?>>Proforma</option>
                        </select>
                    <?php endif; ?>

                    <!-- invoice discount -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 items-center gap-2">
                        <?php if (can('invoice.discount')): ?>
                            <div>
                                <label for="discount" class="text-sm block font-medium text-gray-700">Remise globale:</label>
                                <input type="number" name="discount" id="discount" value="<?php echo isset($invoice['discount']) ? intval($invoice['discount']) : 0; ?>" min="0" class="form-input mt-1">
                            </div>
                        <?php endif; ?>
                        <!-- other fees -->
                        <?php if (can('invoice.otherFees')): ?>
                            <div>
                                <label for="other_fees" class="text-sm block font-medium text-gray-700">Frais supplémentaires:</label>
                                <input type="number" name="other_fees" id="other_fees" value="<?php echo isset($invoice['other_fees']) ? intval($invoice['other_fees']) : 0; ?>" min="0" class="form-input mt-1">
                            </div>
                            <!-- other fees description -->
                            <div id="other_fees_description_div" class="<?php echo (isset($invoice['other_fees']) && intval($invoice['other_fees']) > 0) ? '' : 'hidden'; ?>">
                                <label for="other_fees_description" class="text-sm block font-medium text-gray-700">Description des frais supplémentaires:</label>
                                <input type="text" name="other_fees_description" id="other_fees_description" value="<?php echo isset($invoice['other_fees_description']) ? escape($invoice['other_fees_description']) : ''; ?>" class="form-input mt-1">
                            </div>
                        <?php endif; ?>

                    </div>
                    <!-- date -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Date de la facture *</label>
                        <input type="date" name="invoice_date" id="invoice_date" value="<?php echo $invoice['invoice_date'] ?>" max="<?php echo date('Y-m-d') ?>" required class="mt-1 form-input">
                    </div>
                    <?php if (can('invoice.proforma.to_sale') || can('invoice.change_client')): ?>
                        <button type="submit" class="btn-primary max-w-52">
                            <i class="bi bi-sync-alt"></i> Mettre à jour
                        </button>
                    <?php endif; ?>

                </form>
            <?php else: ?>
                <div class="px-3 py-2 bg-gray-50 border border-gray-300 rounded-lg space-y-2">
                    <p class="font-medium text-gray-700">
                        <?php echo escape($invoice['client_name'] ?? 'Sans client'); ?>
                    </p>
                    <?php if ($invoice['client_phone']): ?>
                        <p class="text-sm text-gray-600">
                            <span class="font-medium">Tél:</span> <?php echo escape($invoice['client_phone']); ?>
                        </p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 mb-6">
            <!-- Articles -->
            <div class="space-y-3 lg:col-span-2">
                <!-- Tableau des articles -->
                <div class="bg-white rounded-lg shadow p-6 mb-6">
                    <h3 class="text-lg font-bold mb-4">Articles de la facture</h3>

                    <div class="overflow-x-auto">
                        <table class="table">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-2 text-left">Produit</th>
                                    <th class="px-4 py-2 text-center">Quantité</th>
                                    <th class="px-4 py-2 text-right">PU HT</th>
                                    <?php if (can('invoice.items.discount')): ?>
                                        <th class="px-4 py-2 text-right">Remise</th>
                                    <?php endif; ?>
                                    <th class="px-4 py-2 text-right">Total</th>
                                    <?php if ($invoice['status'] === 'draft'): ?>
                                        <th class="px-4 py-2 text-center">Actions</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <?php foreach ($items as $item): ?>
                                    <tr>
                                        <td class="px-4 py-3 text-sm">
                                            <strong><?php echo escape($item['name']); ?></strong>
                                            <br><small class="text-gray-500"><?php echo escape($item['sku']); ?></small>
                                        </td>
                                        <td class="px-4 py-3 text-center">
                                            <?php if ($invoice['status'] === 'draft'): ?>
                                                <form method="POST" class="inline-flex gap-1">
                                                    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                                                    <input type="hidden" name="action" value="update_item_quantity">
                                                    <input type="hidden" name="item_id" value="<?php echo $item['id']; ?>">
                                                    <input type="number" name="quantity" value="<?php echo $item['quantity']; ?>" min="1" class="w-16 px-2 py-1 border border-gray-300 rounded text-sm">
                                                    <button type="submit" class="px-2 py-1 bg-blue-500 hover:bg-blue-600 text-white text-xs rounded">✓</button>
                                                </form>
                                            <?php else: ?>
                                                <?php echo $item['quantity']; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-3 text-right"><?php echo formatPrice($item['unit_price']); ?></td>
                                        <?php if (can('invoice.items.discount')): ?>
                                            <td class="px-4 py-3 text-right"><?php echo formatPrice($item['discount']); ?></td>
                                        <?php endif; ?>
                                        <td class="px-4 py-3 text-right font-semibold"><?php echo formatPrice($item['subtotal']); ?></td>
                                        <?php if ($invoice['status'] === 'draft' && can('invoice.item.delete')): ?>
                                            <td class="px-4 py-3 text-center">
                                                <form method="POST" class="inline" onsubmit="return confirm('Confirmer la suppression ?');">
                                                    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                                                    <input type="hidden" name="action" value="delete_item">
                                                    <input type="hidden" name="item_id" value="<?php echo $item['id']; ?>">
                                                    <button title="Supprimer" type="submit" class="px-3 py-1 bg-red-600 hover:bg-red-700 text-white text-xs rounded">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($invoice['status'] === 'draft' && can('invoice.item.update')): ?>
                        <div class="mt-6 pt-6 border-t">
                            <h4 class="font-bold mb-3">Ajouter un produit</h4>
                            <form method="POST" class="flex gap-2 flex-col">
                                <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                                <input type="hidden" name="action" value="add_item">

                                <select name="product_id" id="product_id" required class="px-3 py-2 border border-gray-300 rounded-lg flex-1 min-w-[200px] searchable-select">
                                    <option value="">-- Sélectionner un produit --</option>
                                    <?php foreach ($products as $product): ?>
                                        <option value="<?php echo $product['id']; ?>" data-product="<?php echo escape(json_encode($product)); ?>">
                                            <?php echo escape($product['name']); ?> (<?php echo formatPrice($product['selling_price']); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <!-- product selling price and possiblie to change it -->
                                <div id="prodDetailsDiv" class="hidden">
                                    <div class="flex flex-col sm:flex-row items-center gap-4">
                                        <div>
                                            <label for="unit_price" class="text-xs font-medium text-gray-600">PU HT</label>
                                            <input type="number" name="unit_price" id="unit_price" min="0" value="" class="form-input mt-1 w-full">
                                        </div>
                                        <!-- item discount -->
                                        <?php if (can('invoice.items.discount')): ?>
                                            <div>
                                                <label for="item_discount" class="text-xs font-medium text-gray-600">Remise</label>
                                                <input type="number" name="item_discount" id="item_discount" min="0" value="0" class="form-input mt-1 w-full">
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <input type="number" name="quantity" min="1" value="1" class="w-20 px-3 py-2 border border-gray-300 rounded-lg">

                                <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded-lg">
                                    Ajouter
                                </button>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>


                <!-- infos payement echélons -->
                <?php if ($invoice['status'] !== "draft" && $invoice['type'] !== "proforma"): ?>
                    <div>
                        <?php if ($invoicesList[0]['balance'] > 0): ?>
                            <div class="bg-yellow-100 border-l-4 border-yellow-500 p-4 mt-4">
                                <div class="flex">
                                    <div class="flex-shrink-0">
                                        <i class="bi bi-exclamation-triangle text-yellow-500"></i>
                                    </div>
                                    <div class="ml-3">
                                        <p class="text-sm text-yellow-700">
                                            Cette facture n'est pas encore complétée. Montant restant à payer : <?php echo formatPrice($invoicesList[0]['balance']); ?>
                                        </p>
                                    </div>
                                </div>
                            </div>
                        <?php endif ?>
                        <div class="overflow-x-auto">
                            <hr class="my-3 text-gray-400">
                            <h2 class="text-xl font-bold mb-4">Historique des paiements</h2>
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Ordre</th>
                                        <th>Type de paiement</th>
                                        <th>Montant payé</th>
                                        <th>Total payé</th>
                                        <th>Reste à payer</th>
                                        <th>Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($invoicesList as $inv): ?>
                                        <tr>
                                            <td><?php echo $inv['order']; ?></td>
                                            <td><?php echo getInvoicePaidTypeLabel($inv['paid_type']); ?></td>
                                            <td><?php echo formatPrice($inv['paid']); ?></td>
                                            <td><?php echo formatPrice($inv['total_paid']); ?></td>
                                            <td><?php echo formatPrice($inv['balance']); ?></td>
                                            <td><?php echo formatDate($inv['paid_date'] ?? $inv['invoice_date'], 'd-m-Y'); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <!-- bouton pour créer une autre facture -->
                        <?php if ($invoicesList[0]['balance'] > 0): ?>
                            <div class="mt-4">
                                <a href="<?php echo BASE_URL; ?>/invoice_payment?parent_invoice_number=<?php echo $invoicesList[0]['parent_invoice_number'] ?? $invoicesList[0]['invoice_number']; ?>&last_invoice_id=<?php echo $invoicesList[0]['id']; ?>" class="btn-primary">
                                    Créer une autre facture
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>


            <!-- Résumé -->
            <?php
            if (!empty($items)) : ?>
                <div class="lg:col-span-1">
                    <div class="bg-white rounded-lg shadow p-6">
                        <h3 class="text-lg font-bold mb-4">Résumé de la facture</h3>

                        <div class="space-y-3 mb-6">
                            <div class="flex justify-between">
                                <span>Nombre d'articles:</span>
                                <span class="font-semibold"><?php echo count($items); ?></span>
                            </div>
                            <div class="flex justify-between">
                                <span>Total articles:</span>
                                <span class="font-semibold"><?php echo intval(array_sum(array_column($items, 'quantity'))); ?></span>
                            </div>
                            <?php if (can('invoice.discount')): ?>
                                <div class="flex justify-between">
                                    <span>Remise:</span>
                                    <span class="font-semibold"><?php echo formatPrice($invoice['discount']); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if (can('invoice.otherFees')): ?>
                                <?php if ($invoice['other_fees'] > 0): ?>
                                    <div class="flex flex-wrap justify-between">
                                        <span><?= $invoice['other_fees_description'] ?>:</span>
                                        <span class="font-semibold"><?php echo formatPrice($invoice['other_fees']); ?></span>
                                    </div>
                                <?php endif ?>
                            <?php endif; ?>
                            <div class="flex justify-between">
                                <span>Sous total:</span>
                                <span class="font-semibold"><?php echo formatPrice($invoice['subtotal']); ?></span>
                            </div>
                            <div class="border-t pt-3 flex justify-between items-center text-lg">
                                <span class="font-bold uppercase text-sm">TOTAL à payer <?= $invoice['status'] === "completed" ? 'TTC' : 'HT' ?>:</span>
                                <span class="font-bold text-blue-600 text-sm"><?php echo formatPrice($invoice['total_amount']); ?></span>
                            </div>
                        </div>

                        <!-- Proforma-specific information -->
                        <?php if ($invoice['type']  === 'proforma'): ?>
                            <div class="bg-blue-50 border border-blue-200 rounded p-4 mb-6">
                                <h4 class="font-semibold text-blue-900 mb-3">Informations Proforma</h4>
                                <div class="space-y-2 text-sm">
                                    <?php if ($invoice['due_date']): ?>
                                        <div>
                                            <span class="font-medium text-gray-700">Date d'échéance:</span>
                                            <br><span class="text-gray-600"><?php echo formatDate($invoice['due_date'], 'd/m/Y'); ?></span>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($invoice['delivery_date']): ?>
                                        <div>
                                            <span class="font-medium text-gray-700">Date de livraison:</span>
                                            <br><span class="text-gray-600"><?php echo formatDate($invoice['delivery_date'], 'd/m/Y'); ?></span>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($invoice['delivery_address']): ?>
                                        <div>
                                            <span class="font-medium text-gray-700">Adresse de livraison:</span>
                                            <br><span class="text-gray-600 whitespace-pre-wrap"><?php echo escape($invoice['delivery_address']); ?></span>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($invoice['payment_mode']): ?>
                                        <div>
                                            <span class="font-medium text-gray-700">Mode de paiement:</span>
                                            <br><span class="text-gray-600"><?php echo escape($invoice['payment_mode']); ?></span>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($invoice['requirements']): ?>
                                        <div>
                                            <span class="font-medium text-gray-700">Exigences/Conditions:</span>
                                            <br><span class="text-gray-600 whitespace-pre-wrap"><?php echo escape($invoice['requirements']); ?></span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Edit proforma form -->
                            <div class="bg-gray-50 border border-gray-200 rounded p-4 mb-6">
                                <h4 class="font-semibold text-gray-900 mb-3">Modifier la Proforma</h4>
                                <form method="POST" class="space-y-3">
                                    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                                    <input type="hidden" name="action" value="update_proforma">

                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                        <div>
                                            <label class="text-xs font-medium text-gray-600">Date d'échéance</label>
                                            <input type="date" name="due_date" value="<?php echo $invoice['due_date'] ? substr($invoice['due_date'], 0, 10) : ''; ?>" class="w-full px-3 py-2 border border-gray-300 rounded text-sm">
                                        </div>
                                        <div>
                                            <label class="text-xs font-medium text-gray-600">Date de livraison</label>
                                            <input type="date" name="delivery_date" value="<?php echo $invoice['delivery_date'] ? substr($invoice['delivery_date'], 0, 10) : ''; ?>" class="w-full px-3 py-2 border border-gray-300 rounded text-sm">
                                        </div>
                                    </div>

                                    <div>
                                        <label class="text-xs font-medium text-gray-600">Adresse de livraison</label>
                                        <textarea name="delivery_address" rows="2" class="w-full px-3 py-2 border border-gray-300 rounded text-sm"><?php echo escape($invoice['delivery_address'] ?? ''); ?></textarea>
                                    </div>

                                    <div>
                                        <label class="text-xs font-medium text-gray-600">Mode de paiement</label>
                                        <input type="text" name="payment_mode" value="<?php echo escape($invoice['payment_mode'] ?? ''); ?>" class="w-full px-3 py-2 border border-gray-300 rounded text-sm">
                                    </div>

                                    <div>
                                        <label class="text-xs font-medium text-gray-600">Exigences/Conditions particulières</label>
                                        <textarea name="requirements" rows="2" class="w-full px-3 py-2 border border-gray-300 rounded text-sm"><?php echo escape($invoice['requirements'] ?? ''); ?></textarea>
                                    </div>

                                    <div>
                                        <label class="text-xs font-medium text-gray-600">Notes générales</label>
                                        <textarea name="notes" rows="2" class="w-full px-3 py-2 border border-gray-300 rounded text-sm"><?php echo escape($invoice['notes'] ?? ''); ?></textarea>
                                    </div>

                                    <?php if (can('invoice.proforma.update')) : ?>
                                        <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded text-sm">
                                            <i class="bi bi-save mr-2"></i> Enregistrer les modifications
                                        </button>
                                    <?php endif ?>
                                </form>
                            </div>
                        <?php endif; ?>

                        <?php if ($invoice['status'] === 'draft'): ?>
                            <form method="POST" class="space-y-2">
                                <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                                <input type="hidden" name="action" value="complete_invoice">
                                <?php if (($invoice['type'] === 'proforma' && can('invoice.proforma.validate')) || ($invoice['type'] === 'direct_sale' && can('invoice.validate'))) : ?>
                                    <button type="submit" class="w-full bg-green-600 hover:bg-green-700 text-white font-bold py-2 px-4 rounded-lg">
                                        <i class="bi bi-check mr-2"></i> Valider
                                    </button>
                                <?php endif ?>

                            </form>
                        <?php endif; ?>
                        <?php if (can('invoice.delete') || ($invoice['type'] === 'proforma' && can('invoice.proforma.delete'))): ?>
                            <form method="POST" class="mt-2" onsubmit="return confirm('Êtes-vous sûr de vouloir supprimer cette facture ? Cette action est irréversible.');">
                                <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                                <input type="hidden" name="action" value="delete_invoice">
                                <button type="submit" class="w-full bg-red-600 hover:bg-red-700 text-white font-bold py-2 px-4 rounded-lg">
                                    <i class="bi bi-trash mr-2"></i> Supprimer
                                </button>
                            </form>
                        <?php endif; ?>

                        <!-- Duplicate button for proforma invoices (all statuses) -->
                        <?php if (($invoice['type'] ?? 'direct_sale') === 'proforma' && can('invoice.proforma.duplicate')): ?>
                            <button onclick="showDuplicateModal()" class="w-full mt-4 bg-purple-600 hover:bg-purple-700 text-white font-bold py-2 px-4 rounded-lg">
                                <i class="bi bi-copy mr-2"></i> Dupliquer
                            </button>

                            <!-- Duplicate Modal -->
                            <div id="duplicateModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
                                <div class="bg-white rounded-lg shadow-lg p-6 w-96">
                                    <h3 class="text-lg font-bold mb-4">Dupliquer la facture proforma</h3>
                                    <form method="POST" class="space-y-4">
                                        <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                                        <input type="hidden" name="action" value="duplicate_invoice">

                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Sélectionner le client</label>
                                            <select name="new_client_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                                                <option value="">-- Client actuel (<?php echo escape($invoice['client_name'] ?? 'Sans client'); ?>) --</option>
                                                <?php foreach ($clients as $client): ?>
                                                    <option value="<?php echo $client['id']; ?>">
                                                        <?php echo escape($client['name']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <small class="text-gray-500 mt-1 block">Laisser vide pour conserver le client actuel</small>
                                        </div>

                                        <div class="flex gap-2">
                                            <button type="submit" class="flex-1 bg-purple-600 hover:bg-purple-700 text-white font-bold py-2 px-4 rounded-lg">
                                                <i class="bi bi-copy mr-2"></i>Dupliquer
                                            </button>
                                            <button type="button" onclick="hideDuplicateModal()" class="flex-1 px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                                                Annuler
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if (($invoice['type'] === 'proforma' && can('invoice.proforma.print')) || ($invoice['type'] === 'direct_sale' && can('invoice.print'))) : ?>
                            <button onclick="window.open('<?= BASE_URL; ?>/invoice-detail.php?id=<?php echo $invoiceId; ?>&print=1', '_blank')" class="w-full mt-2 bg-gray-600 hover:bg-gray-700 text-white font-bold py-2 px-4 rounded-lg">
                                <i class="bi bi-printer mr-2"></i>Imprimer
                            </button>
                        <?php endif ?>
                        <a href="factures" class="block text-center mt-2 text-blue-600 hover:underline">
                            <i class="bi bi-arrow-left mr-2"></i>Retour aux factures
                        </a>
                    </div>
                </div>
            <?php endif; ?>
        </div>

    </div>

    <script>
        const otherFeesInput = document.getElementById('other_fees');
        const otherFeesDescriptionDiv = document.getElementById('other_fees_description_div');
        if (otherFeesInput) {
            otherFeesInput.addEventListener('input', function() {
                if (otherFeesDescriptionDiv) {
                    if (parseFloat(this.value) > 0) {
                        otherFeesDescriptionDiv.classList.remove('hidden');
                        document.getElementById('other_fees_description').setAttribute('required', 'required');
                    } else {
                        otherFeesDescriptionDiv.classList.add('hidden');
                    }
                }
            });
        }

        $('#product_id').on('change', function() {
            const selectedOption = $(this).find('option:selected');
            const productData = selectedOption.data('product');
            if (productData) {
                setProductDetails(productData);
            } else {
                $('#unit_price').val('');
                $('#item_discount').val(0);
                $('#prodDetailsDiv').addClass('hidden');
            }
        });

        function setProductDetails(product) {
            const unit_price = document.getElementById('unit_price');
            const itemDiscount = document.getElementById('item_discount');
            const prodDetailsDiv = document.getElementById('prodDetailsDiv');
            if (product.selling_price) {
                unit_price.value = parseInt(product.selling_price);
            }
            if (product.discount) {
                itemDiscount.value = parseInt(product.discount);
            }
            if (prodDetailsDiv.classList.contains('hidden')) {
                prodDetailsDiv.classList.remove('hidden');
            }
        }

        function showDuplicateModal() {
            document.getElementById('duplicateModal').classList.remove('hidden');
        }

        function hideDuplicateModal() {
            document.getElementById('duplicateModal').classList.add('hidden');
        }

        // Close modal when clicking outside
        document.getElementById('duplicateModal')?.addEventListener('click', function(e) {
            if (e.target === this) {
                hideDuplicateModal();
            }
        });
    </script>
</body>

</html>

<?php
$pageContent = ob_get_clean();
$pageTitle = 'Détails de la facture - ' . APP_NAME;
include 'views/layout.php';
?>