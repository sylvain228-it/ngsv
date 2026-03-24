<?php
// Ajouter la méthode count() au modèle Invoice
// À ajouter dans models/Invoice.php après la méthode generateInvoiceNumber()

class Invoice
{
    /**
     * Compter les factures
     */
    public function count()
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) as count FROM invoices");
        $stmt->execute();
        return $stmt->fetch()['count'];
    }
}
