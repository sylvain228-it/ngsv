<?php
// Template HTML pour le rapport des mouvements (utilisé par api/mouvments_report.php)
// Variables attendues : $mouvments (array), $filters (array), $product (optional array)
?>
<!doctype html>
<html lang="fr">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Rapport des mouvements - <?php echo escape(APP_NAME); ?></title>
    <style>
        @page {
            size: A4;
            margin: 20mm;
        }

        body {
            font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
            font-size: 11px;
            color: #111;
        }

        .header {
            text-align: center;
            margin-bottom: 12px;
        }

        .meta {
            margin-bottom: 16px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 10.5px;
        }

        th,
        td {
            border: 1px solid #ccc;
            padding: 6px 8px;
            vertical-align: top;
        }

        th {
            background: #f3f4f6;
            font-weight: 700;
        }

        .small {
            font-size: 10px;
            color: #555;
        }

        .signature {
            margin-top: 30px;
        }
    </style>
</head>

<body>
    <div class="header">
        <h2><?php echo escape(APP_NAME); ?></h2>
        <h3>Rapport des mouvements de stock</h3>
    </div>

    <div class="meta small">
        <strong>Période :</strong>
        <?php echo escape($filters['date_from'] ?? 'Tous'); ?> → <?php echo escape($filters['date_to'] ?? 'Tous'); ?>
        <?php if (!empty($filters['type'])): ?> &nbsp;|&nbsp; <strong>Type :</strong> <?php echo escape($filters['type']); ?><?php endif; ?>
            <?php if (!empty($product)): ?> &nbsp;|&nbsp; <strong>Produit :</strong> <?php echo escape($product['name']); ?><?php endif; ?>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width:12%">Date</th>
                <th style="width:28%">Produit</th>
                <th style="width:10%">SKU</th>
                <th style="width:10%">Type</th>
                <th style="width:6%">Quantité</th>
                <th style="width:7%">Stock avant</th>
                <th style="width:7%">Stock après</th>
                <th style="width:20%">Utilisateur / Note</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($mouvments)): ?>
                <tr>
                    <td colspan="7" class="small">Aucun mouvement trouvé pour ces critères.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($mouvments as $m): ?>
                    <tr>
                        <td><?php echo formatDate($m['created_at'], 'd/m/Y H:i'); ?></td>
                        <td><?php echo escape($m['product_name'] ?? ''); ?></td>
                        <td><?php echo escape($m['sku'] ?? ''); ?></td>
                        <td><?php echo escape($m['type']); ?></td>
                        <td style="text-align:center"><?php echo (int)$m['quantity']; ?></td>
                        <td style="text-align:center"><?php echo $m['old_stock'] ?? '-'; ?></td>
                        <td style="text-align:center"><?php echo $m['new_stock'] ?? '-'; ?></td>
                        <td><?php echo escape(($m['firstname'] ?? '') . ' ' . ($m['lastname'] ?? '')); ?>
                            <div class="small"><?php echo escape($m['reason'] ?? $m['notes'] ?? ''); ?></div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="signature">
        <div class="small">Généré le: <?php echo date('d/m/Y H:i'); ?></div>
        <div style="margin-top:30px">Signature: ________________________________</div>
    </div>
</body>

</html>