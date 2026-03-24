<?php
// Template HTML pour le rapport d'inventaire (utilisé par api/inventory_report.php)
// Variables attendues : $session (array), $details (array)
?>
<!doctype html>
<html lang="fr">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Rapport d'inventaire - <?php echo escape($session['session_number'] ?? ''); ?></title>
    <style>
        @page {
            size: A4;
            margin: 20mm;
        }

        body {
            font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
            font-size: 12px;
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
            font-size: 11px;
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

        .notes {
            margin-top: 12px;
        }

        .signature {
            margin-top: 30px;
        }
    </style>
</head>

<body>
    <div class="header">
        <h2><?php echo escape(APP_NAME); ?></h2>
        <h3>Rapport d'inventaire</h3>
    </div>

    <div class="meta">
        <strong>Session :</strong> <?php echo escape($session['session_number'] ?? ''); ?><br>
        <strong>Créée le :</strong> <?php echo formatDate($session['created_at'] ?? '', 'd/m/Y H:i'); ?>
        &nbsp;&nbsp;|&nbsp;&nbsp;
        <strong>Clôturée le :</strong> <?php echo formatDate($session['end_date'] ?? '', 'd/m/Y H:i'); ?>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width:28%">Produit</th>
                <th style="width:12%">SKU</th>
                <th style="width:10%">Stock théorique</th>
                <th style="width:10%">Stock réel</th>
                <th style="width:8%">Écart</th>
                <th style="width:22%">Raison</th>
                <th style="width:10%">État</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($details)): ?>
                <tr>
                    <td colspan="7" class="small">Aucun détail d'inventaire pour cette session.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($details as $d): ?>
                    <tr>
                        <td><?php echo escape($d['name'] ?? ''); ?></td>
                        <td><?php echo escape($d['sku'] ?? ''); ?></td>
                        <td style="text-align:center"><?php echo (int)($d['theoretical_quantity'] ?? 0); ?></td>
                        <td style="text-align:center"><?php echo (int)($d['actual_quantity'] ?? 0); ?></td>
                        <td style="text-align:center"><?php echo (int)($d['difference'] ?? 0); ?></td>
                        <td><?php echo escape($d['notes'] ?? ''); ?></td>
                        <td style="text-align:center"><?php echo ($d['state'] === 'inventoried') ? 'Inventorisé' : 'Non inventorisé'; ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>

    <?php if (!empty($session['final_notes'])): ?>
        <div class="notes">
            <strong>Notes finales :</strong>
            <div class="small"><?php echo nl2br(escape($session['final_notes'])); ?></div>
        </div>
    <?php endif; ?>

    <div class="signature">
        <div class="small">Généré le: <?php echo date('d/m/Y H:i'); ?></div>
        <div style="margin-top:30px">Signature: ________________________________</div>
    </div>
</body>

</html>