<?php
ob_start();
require_once 'config/config.php';
require_once 'helpers/functions.php';
require_once 'models/Invoice.php';
require_once 'models/Client.php';
requireLogin();
require_once 'helpers/page_access_middleware.php';
require_once 'services/AuditLogService.php';

$__auditService = new AuditLogService($pdo);

$invoiceModel = new Invoice($pdo);
$clientModel = new Client($pdo);
$invoiceId = intval($_GET['id'] ?? 0);
$last_invoice_id = intval($_GET['last_invoice_id'] ?? 0);
$parent_invoice_number = $_GET['parent_invoice_number'] ?? '';
if (($invoiceId <= 0 && $last_invoice_id <= 0) || ($last_invoice_id > 0 && $parent_invoice_number === '')) {
    header("Location: " . BASE_URL . "/invoices");
    // echo "ID de facture invalide ou numéro de facture parente manquant.";
    exit;
}

// check if parent_invoice_number exists if provided, otherwise check if invoiceId exists
if (!empty($parent_invoice_number)) {;
    if (!$invoiceModel->invoiceNumberExists(escape($parent_invoice_number))) {
        header("Location: " . BASE_URL . "/invoices");
        // echo "Numéro de facture parente invalide.";
        exit;
    }
}

$invoice = $invoiceModel->getById($invoiceId > 0 ? $invoiceId : $last_invoice_id);
if (!$invoice || $invoice['type'] === 'proforma') {
    header("Location: " . BASE_URL . "/invoices");
    // echo "Facture introuvable ou facture proforma ne peut pas être payée.";
    exit;
}
// Prevent payment flow if invoice already completed
if ($invoice['status'] === 'completed') {
    header('Location: ' . BASE_URL . '/invoice-detail?id=' . $invoiceId . '&message=already_completed');
    exit;
}

$invoicesList = [];
if ($invoice['status'] !== 'draft') {
    $invoicesList = [$invoice];
}
if ($invoice['parent_invoice_number']) {
    $invoicesList = $invoiceModel->getByParentInvoiceNumber($invoice['parent_invoice_number']);
}
$invoice = $invoicesList[0] ?? $invoice; // ensure we have the parent invoice data for the payment form

$parentInvoice = $invoicesList[count($invoicesList) - 1] ?? $invoice; // the last invoice in the list is the parent (initial) invoice
$clients = $clientModel->getAll();
$message = '';
$messageType = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $message = 'Erreur de sécurité';
        $messageType = 'error';
    } else {
        if ($invoice['type'] === "proforma") {
            enforce_permission('invoice.proforma.validate');
        } else {
            enforce_permission('invoice.validate');
        }

        $paid_type = $_POST['paid_type'] ?? 'credit';
        $paid = isset($_POST['paid']) ? intval($_POST['paid']) : 0;
        $newClientId = isset($_POST['client_id']) ? (intval($_POST['client_id']) ?: $invoice['client_id']) : $invoice['client_id'];
        $due_date_raw = (isset($_POST['due_date']) && $_POST['due_date'] !== '') ? $_POST['due_date'] : null;
        $paidDate = (isset($_POST['paid_date']) && $_POST['paid_date'] !== '') ? $_POST['paid_date'] : null;
        // check errors
        $message = '';
        if ($paid < 0) {
            $message = "Le montant payé ne peut pas être négatif.";
            $messageType = 'error';
        } else if (!in_array($paid_type, ['cash', 'partial', 'credit'])) {
            $message = 'Type de paiement invalide.';
            $messageType = 'error';
        } else if ($paid_type !== 'cash' && $newClientId === 1) {
            $message = "Les paiements partiels et à crédit ne sont pas autorisés pour les clients invités.";
            $messageType = 'error';
        } else if ($paid_type === 'partial' && $paid <= 0) {
            $message = 'Le montant payé doit être supérieur à zéro pour les paiements partiels ou à crédit.';
            $messageType = 'error';
        } else if ($paid_type === 'cash' && $paid !== intval($invoice['total_amount'])) {
            $message = 'Le montant payé doit être égal au total pour les paiements en espèces.';
            $messageType = 'error';
        } else if ($paid_type === 'partial' && $paid >= intval($invoice['total_amount'])) {
            $message = 'Le montant payé doit être inférieur au total pour les paiements partiels.';
            $messageType = 'error';
        } else if ($due_date_raw && $due_date_raw < date('Y-m-d')) {
            $message = 'La date d\'échéance doit être aujourd\'hui ou dans le futur.';
            $messageType = 'error';
        } else if ($paidDate && $paidDate > date('Y-m-d')) {
            $message = 'La date du paiement ne doit pas être dans le futur.';
            $messageType = 'error';
        }
        if ($message === "") {
            if (empty($parent_invoice_number) && $last_invoice_id <= 0) {
                $balance = intval($invoice['total_amount']);
                $totalPaid = 0;
                $status = "pending";
                if ($paid_type === 'cash') {
                    $paid = intval($invoice['total_amount']);
                    $totalPaid = $paid;
                    $balance = 0;
                    $status = "completed";
                } elseif ($paid_type === 'credit') {
                    $paid = 0;
                } else {
                    $totalPaid = $paid;
                    $balance = intval($invoice['total_amount']) - $totalPaid;
                }
                $stmt = $pdo->prepare("UPDATE invoices SET due_date = ?, paid_type = ?, paid = ?, total_paid = ?, balance = ?, client_id = ?, user_id = ? WHERE id = ?");
                $result =  $stmt->execute([$due_date_raw, $paid_type, $paid, $totalPaid, $balance, $newClientId, getCurrentUser(), $invoiceId]);
                if ($result) {
                    $result = $invoiceModel->validateInvoice($invoiceId);
                    if ($result) {
                        try {
                            $invoiceAfter = $invoiceModel->getById($invoiceId);
                            $__auditService->logAction(getCurrentUser(), 'update', 'invoices', 'Paiement enregistré', 'invoices', $invoiceId, $invoice ?: null, $invoiceAfter ?: null);
                        } catch (Exception $e) {
                            error_log('Audit logging failed: ' . $e->getMessage());
                        }
                        header('Location: ' . BASE_URL . '/invoice-detail?id=' . $invoiceId . '&message=payment_recorded');
                        exit;
                    }
                    $message = 'Erreur lors de la validation de la facture';
                    $messageType = 'error';
                } else {
                    $message = 'Erreur lors de l\'enregistrement du paiement';
                    $messageType = 'error';
                }
                exit;
            } else {
                $balance = $invoice['balance'] - $paid;
                $totalPaid = $invoice['total_paid'] + $paid;
                $status = $balance === 0 ? "completed" : "pending";

                $data = [
                    'user_id' => getCurrentUser(),
                    'client_id' => $invoice['client_id'],
                    'type' => $invoice['type'],
                    'paid_type' => $invoice['paid_type'] === 'credit' ? $paid_type : $invoice['paid_type'], // if original invoice is credit, keep it as credit for all child invoices
                    'subtotal' => $invoice['subtotal'],
                    'total_amount' => intval($invoice['total_amount']),
                    'discount' => $invoice['discount'],
                    'other_fees' => $invoice['other_fees'],
                    'other_fees_description' => $invoice['other_fees_description'],
                    'paid' => $paid,
                    'order' => $invoice['order'] + 1,
                    'total_paid' => $totalPaid,
                    'balance' =>  $balance,
                    'parent_invoice_number' => $parentInvoice['invoice_number'],
                    'parent_invoice_id' => $invoice['id'],
                    'other_fees' => $invoice['other_fees'],
                    'notes' => $invoice['notes'],
                    'status' => $status,
                    'invoice_date' => date('Y-m-d'),
                    'due_date' => $parentInvoice['due_date'],
                    'paid_date' => $paidDate,
                ];
                $recordId = $invoiceModel->create($data);
                if ($recordId) {
                    // save invoice items from original invoice to this new invoice
                    $items = $invoiceModel->getItems($parentInvoice['id']);
                    foreach ($items as $item) {
                        $invoiceModel->addOrUpdateItem($recordId, $item['product_id'], $item['quantity'], $item['unit_price'], $item['discount']);
                    }
                    if ($status === "completed" && $balance === 0) {
                        $stmt = $pdo->prepare("UPDATE invoices SET status = ? WHERE invoice_number = ? OR parent_invoice_number = ?");
                        $result =  $stmt->execute([$status, $parentInvoice['invoice_number'], $parentInvoice['invoice_number']]);
                        if ($result) {
                            try {
                                $parentAfter = $invoiceModel->getById($parentInvoice['id']);
                                $__auditService->logAction(getCurrentUser(), 'update', 'invoices', 'Mise à jour statut parent après paiement', 'invoices', $parentInvoice['id'], $parentInvoice ?: null, $parentAfter ?: null);
                            } catch (Exception $e) {
                                error_log('Audit logging failed: ' . $e->getMessage());
                            }
                        }
                    }
                    try {
                        $newInv = $invoiceModel->getById($recordId);
                        $__auditService->logAction(getCurrentUser(), 'create', 'invoices', 'Paiement : création facture enfant', 'invoices', $recordId, null, $newInv ?: null);
                    } catch (Exception $e) {
                        error_log('Audit logging failed: ' . $e->getMessage());
                    }
                    header('Location: ' . BASE_URL . '/invoice-detail?id=' . $recordId . '&message=payment_recorded');
                    exit;
                } else {
                    $message = 'Erreur lors de l\'enregistrement du paiement';
                    $messageType = 'error';
                }
            }
        }
    }
}

?>

<div class="container mx-auto mt-6">
    <h2 class="text-xl text-center font-bold">Gestion du paiement - Facture <?php echo escape($invoice['invoice_number']); ?></h2>

    <?php if ($message): ?>
        <div class="mt-4 p-3 <?php echo $messageType === 'error' ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800'; ?>">
            <?php echo escape($message); ?>
        </div>
    <?php endif; ?>

    <div class="mt-4 mx-auto shadow max-w-3xl p-4">
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
            <?php if (empty($parent_invoice_number) || $last_invoice_id === 0): ?>
                <div class="mb-3">
                    <label for="" class="block mb-2">Client</label>
                    <select name="client_id" class="flex-1 form-input searchable-select">
                        <?php foreach ($clients as $client): ?>
                            <option value="<?php echo $client['id']; ?>" <?php echo (int)$invoice['client_id'] === (int)$client['id'] ? 'selected' : ''; ?>>
                                <?php echo escape($client['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <div class="mb-3">
                <label class="block font-medium mb-2">Type de paiement</label>
                <select name="paid_type" id="paid_type" class="form-input">
                    <?php if ((!empty($parent_invoice_number) || $last_invoice_id !== 0) && $invoice['paid_type'] !== 'credit'): ?>
                        <option value="<?= $invoice['paid_type'] ?>" selected><?= getInvoicePaidTypeLabel($invoice['paid_type']) ?></option>
                    <?php endif; ?>
                    <?php if ((!empty($parent_invoice_number) || $last_invoice_id !== 0) && $invoice['paid_type'] === 'credit'): ?>
                        <option value="cash" selected>Espèces (cash)</option>
                        <option value="partial">Partiel</option>
                    <?php endif; ?>
                    <?php if (empty($parent_invoice_number) || $last_invoice_id === 0): ?>
                        <option value="cash" selected>Espèces (cash)</option>
                        <option value="partial">Partiel</option>
                        <option value="credit">Crédit</option>
                    <?php endif; ?>
                </select>
            </div>

            <div class="flex flex-col sm:flex-row gap-4 my-3">
                <div>
                    <label class="block font-medium mb-2">Montant payé (FCFA)</label>
                    <input type="text" value="<?= $invoice['status'] === 'draft' ? $invoice['total_amount'] : $invoice['balance'] ?>" name="paid" id="paid" class="form-input" />
                    <div class="flex mt-1 text-sm flex-wrap justify-between text-gray-600 gap-2 items-center">
                        <span>Montant total : <b><?= formatPrice($invoice['total_amount']) ?></b></span>
                        <span>Montant restant : <b id="remaining_amount">0F</b></span>
                    </div>
                </div>

                <?php if (empty($parent_invoice_number) || $last_invoice_id === 0): ?>
                    <div id="due_date_div" class="hidden">
                        <label class="block font-medium mb-2">Date d'échéance</label>
                        <input type="date" name="due_date" class="form-input" />
                    </div>
                <?php endif; ?>
                <?php if (!empty($parent_invoice_number) && $last_invoice_id > 0): ?>
                    <div>
                        <label class="block font-medium mb-2">Date du paiement</label>
                        <input type="date" name="paid_date" class="form-input" value="<?php echo date("Y-m-d"); ?>" max="<?php echo date('Y-m-d'); ?>" />
                    </div>
                <?php endif; ?>
            </div>

            <div class="mt-6">
                <button type="submit" class="btn-primary">Valider la facture</button>
                <a href="invoice-detail?id=<?php echo $invoiceId; ?>" class="ml-4">Annuler</a>
            </div>
        </form>

        <?php if (!empty($invoicesList)): ?>
            <div class="overflow-x-auto mt-6">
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
        <?php endif; ?>
    </div>
</div>

<script>
    (function() {
        const paidType = document.getElementById('paid_type');
        const paidField = document.getElementById('paid');
        const total = <?php echo intval($invoice['total_amount']); ?>;
        const balance = <?php echo intval($invoice['status'] === 'draft' ? $invoice['total_amount'] : $invoice['balance']); ?>;
        const dueDateDiv = document.getElementById('due_date_div');

        function updatePaidField() {
            const val = paidType.value;
            if (val === 'cash') {
                paidField.value = balance.toFixed(0);
                paidField.setAttribute('readonly', true);
            } else if (val === 'partial') {
                if (!paidField.value) paidField.value = balance.toFixed(2);
                paidField.removeAttribute('readonly');
                paidField.disabled = false;
            } else {
                paidField.value = 0;
                paidField.setAttribute('readonly', true);
            }
            if (val === 'cash') {
                dueDateDiv.classList.add('hidden');
            } else {
                dueDateDiv.classList.remove('hidden');
            }
        }
        paidField.addEventListener('input', function() {
            const paidVal = parseFloat(paidField.value) || 0;
            const remaining = balance - paidVal;
            document.getElementById('remaining_amount').textContent = new Intl.NumberFormat('fr-FR', {
                style: 'currency',
                currency: 'XOF'
            }).format(remaining);
        });

        paidType.addEventListener('change', updatePaidField);
        updatePaidField();
    })();
</script>

<?php
$pageContent = ob_get_clean();
$pageTitle = 'paiement infos - ' . APP_NAME;
include 'views/layout.php';
?>