<?php
// Classe pour gérer le tableau de bord

class Dashboard
{
    private $pdo;

    public function __construct($pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Obtenir les statistiques globales
     */
    public function getStats()
    {
        $stats = [];

        // Total produits
        $stmt = $this->pdo->prepare("SELECT COUNT(*) as count FROM products WHERE active = TRUE");
        $stmt->execute();
        $stats['total_products'] = $stmt->fetch()['count'];

        // Total quantité en stock
        $stmt = $this->pdo->prepare("SELECT COALESCE(SUM(quantity_stock), 0) as total FROM products WHERE active = TRUE");
        $stmt->execute();
        $stats['total_quantity'] = $stmt->fetch()['total'];

        // Valeur totale du stock
        $stmt = $this->pdo->prepare("SELECT COALESCE(SUM(quantity_stock * purchase_price), 0) as value FROM products WHERE active = TRUE");
        $stmt->execute();
        $stats['total_value'] = $stmt->fetch()['value'];

        // Produits en rupture
        $stmt = $this->pdo->prepare("SELECT COUNT(*) as count FROM products WHERE active = TRUE AND quantity_stock = 0");
        $stmt->execute();
        $stats['out_of_stock'] = $stmt->fetch()['count'];

        // Produits sous seuil minimum
        $stmt = $this->pdo->prepare("SELECT COUNT(*) as count FROM products WHERE active = TRUE AND quantity_stock < minimum_stock AND quantity_stock > 0");
        $stmt->execute();
        $stats['low_stock'] = $stmt->fetch()['count'];

        // Total fournisseurs
        $stmt = $this->pdo->prepare("SELECT COUNT(*) as count FROM suppliers WHERE active = TRUE");
        $stmt->execute();
        $stats['total_suppliers'] = $stmt->fetch()['count'];

        return $stats;
    }

    /**
     * Obtenir les mouvements des 30 derniers jours
     */
    public function getRecentmouvments($limit = 10)
    {
        $stmt = $this->pdo->prepare("
            SELECT sm.*, p.name as product_name, p.sku, u.firstname, u.lastname
            FROM stock_mouvments sm
            LEFT JOIN products p ON sm.product_id = p.id
            LEFT JOIN users u ON sm.user_id = u.id
            WHERE sm.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            ORDER BY sm.created_at DESC
            LIMIT ?
        ");
        $stmt->execute([$limit]);
        return $stmt->fetchAll();
    }

    /**
     * Obtenir le résumé par famille
     */
    public function getStockByFamily()
    {
        $stmt = $this->pdo->prepare("SELECT 
            pf.id AS family_id,
            pf.name AS family_name,
            COUNT(p.id) AS product_count,
            COALESCE(SUM(p.quantity_stock), 0) AS total_quantity,
            COALESCE(SUM(p.quantity_stock * p.purchase_price), 0) AS total_value,
            SUM(IF(p.quantity_stock < p.minimum_stock, 1, 0)) AS low_stock_count,
            SUM(IF(p.quantity_stock = 0, 1, 0)) AS out_of_stock_count
        FROM product_families pf
        LEFT JOIN products p ON pf.id = p.family_id AND p.active = TRUE
        GROUP BY pf.id, pf.name");
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Obtenir les entrées vs sorties par jour (7 derniers jours)
     */
    public function getmouvmentsSummary()
    {
        $stmt = $this->pdo->prepare("
            SELECT 
                DATE(sm.created_at) as date,
                SUM(CASE WHEN sm.type = 'in' THEN sm.quantity ELSE 0 END) as in_qty,
                SUM(CASE WHEN sm.type = 'out' THEN sm.quantity ELSE 0 END) as out_qty
            FROM stock_mouvments sm
            WHERE sm.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
            GROUP BY DATE(sm.created_at)
            ORDER BY DATE(sm.created_at) ASC
        ");
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Obtenir les séries de performance (ventes & achats) entre deux dates
     * Retourne un tableau associatif par date : [ ['date' => 'YYYY-MM-DD', 'sales' => X, 'purchases' => Y], ... ]
     */
    public function getPerformanceSeries($startDate, $endDate)
    {
        // Normaliser les dates
        $start = date('Y-m-d', strtotime($startDate));
        $end = date('Y-m-d', strtotime($endDate));

        // Récupérer les ventes par date (invoices.invoice_date)
        $stmt = $this->pdo->prepare("SELECT DATE(invoice_date) AS d, COALESCE(SUM(total_paid),0) AS total FROM invoices WHERE status = 'completed' AND invoice_date BETWEEN ? AND ? GROUP BY DATE(invoice_date) ORDER BY DATE(invoice_date) ASC");
        $stmt->execute([$start, $end]);
        $salesRows = $stmt->fetchAll();

        // Récupérer les achats (mouvements type 'in') par date — valorisation via products.purchase_price
        $stmt = $this->pdo->prepare("SELECT DATE(sm.created_at) AS d, COALESCE(SUM(sm.quantity * p.purchase_price),0) AS total FROM stock_mouvments sm INNER JOIN products p ON sm.product_id = p.id WHERE sm.type = 'in' AND DATE(sm.created_at) BETWEEN ? AND ? GROUP BY DATE(sm.created_at) ORDER BY DATE(sm.created_at) ASC");
        $stmt->execute([$start, $end]);
        $purchaseRows = $stmt->fetchAll();

        // Indexer les résultats par date pour fusionner facilement
        $salesByDate = [];
        foreach ($salesRows as $r) {
            $salesByDate[$r['d']] = (int)$r['total'];
        }

        $purchasesByDate = [];
        foreach ($purchaseRows as $r) {
            $purchasesByDate[$r['d']] = (int)$r['total'];
        }

        // Construire la série complète en parcourant chaque jour entre start et end
        $period = new DatePeriod(new DateTime($start), new DateInterval('P1D'), (new DateTime($end))->modify('+1 day'));
        $result = [];
        foreach ($period as $dt) {
            $d = $dt->format('Y-m-d');
            $result[] = [
                'date' => $d,
                'sales' => isset($salesByDate[$d]) ? (int)$salesByDate[$d] : 0,
                'purchases' => isset($purchasesByDate[$d]) ? (int)$purchasesByDate[$d] : 0,
            ];
        }

        return $result;
    }

    /**
     * Obtenir les produits les plus vendus
     */
    public function getTopSellingProducts($limit = 10)
    {
        $stmt = $this->pdo->prepare("
            SELECT 
                p.id,
                p.name,
                p.sku,
                SUM(ii.quantity) as total_sold,
                SUM(ii.subtotal) as revenue
            FROM invoice_items ii
            LEFT JOIN products p ON ii.product_id = p.id
            LEFT JOIN invoices i ON ii.invoice_id = i.id
            WHERE i.status = 'completed'
            GROUP BY p.id, p.name, p.sku
            ORDER BY total_sold DESC
            LIMIT ?
        ");
        $stmt->execute([$limit]);
        return $stmt->fetchAll();
    }
}
