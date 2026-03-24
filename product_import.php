<?php
ob_start();
require_once 'config/config.php';
require_once 'helpers/functions.php';

requireLogin();
require_once 'helpers/page_access_middleware.php';
enforce_permission('product.import');

// Page: Import produits
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Import produits - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="src/output.css">
    <link rel="shortcut icon" href="<?= BASE_URL; ?>/public/images/logo.png" type="image/x-icon">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
</head>

<body class="bg-gray-50">
    <div class="container mx-auto px-4 py-8">
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold">Import produits</h1>
                <p class="text-gray-600 text-sm">Importer ou mettre à jour des produits depuis un fichier Excel.</p>
            </div>
            <div class="flex items-center gap-2">
                <a href="api/product_import_template.php" class="px-4 py-2 bg-gray-200 hover:bg-gray-300 rounded">Télécharger le modèle</a>
                <a href="products.php" class="px-4 py-2 border rounded">Retour produits</a>
            </div>
        </div>

        <?php if (can('product.import')): ?>
            <div class="bg-white rounded shadow p-4 mb-6">
                <label class="block mb-2 font-medium">Fichier Excel (.xlsx)</label>
                <input type="file" id="fileInput" accept=".xlsx,.xls" class="mb-4 border p-2 rounded w-full">
                <div class="flex gap-2">
                    <button id="analyzeBtn" class="bg-blue-600 text-white px-4 py-2 rounded">Analyser</button>
                    <button id="clearBtn" class="px-4 py-2 border rounded">Effacer</button>
                </div>
            </div>
        <?php endif; ?>

        <div id="summaryArea" class="mb-4"></div>
        <div id="previewArea" class="mb-4"></div>
        <div id="errorsArea" class="mb-4"></div>

        <div class="flex justify-end">
            <button id="confirmBtn" class="bg-green-600 text-white px-4 py-2 rounded hidden">Confirmer l'import</button>
        </div>
    </div>

    <script>
        const fileInput = document.getElementById('fileInput');
        const analyzeBtn = document.getElementById('analyzeBtn');
        const clearBtn = document.getElementById('clearBtn');
        const summaryArea = document.getElementById('summaryArea');
        const previewArea = document.getElementById('previewArea');
        const errorsArea = document.getElementById('errorsArea');
        const confirmBtn = document.getElementById('confirmBtn');

        let currentImportId = null;

        analyzeBtn.addEventListener('click', function() {
            const f = fileInput.files[0];
            if (!f) return alert('Choisir un fichier');
            const fd = new FormData();
            fd.append('file', f);
            analyzeBtn.disabled = true;
            analyzeBtn.textContent = 'Analyse...';
            fetch('api/product_import_preview.php', {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin'
                })
                .then(r => r.json())
                .then(data => {
                    analyzeBtn.disabled = false;
                    analyzeBtn.textContent = 'Analyser';
                    if (data.error) return alert(data.error);
                    currentImportId = data.import_id;
                    summaryArea.innerHTML = `<p>Total: ${data.summary.total} — Valides: ${data.summary.valid_count} — Erreurs: ${data.summary.error_count}</p>`;
                    // preview
                    let html = '';
                    if (data.preview && data.preview.valid && data.preview.valid.length) {
                        html += '<h3 class="font-semibold">Aperçu (extrait)</h3>';
                        html += '<table class="w-full text-sm border"><thead class="bg-gray-50"><tr><th class="p-2">Ligne</th><th class="p-2">SKU</th><th class="p-2">Nom</th><th class="p-2">Famille</th><th class="p-2">Prix vente</th></tr></thead><tbody>';
                        data.preview.valid.forEach(r => {
                            html += `<tr class="border-t"><td class="p-2">${r.row}</td><td class="p-2">${r.sku||''}</td><td class="p-2">${r.name||''}</td><td class="p-2">${r.family_name||''}</td><td class="p-2">${r.selling_price||''}</td></tr>`;
                        });
                        html += '</tbody></table>';
                    }
                    previewArea.innerHTML = html;

                    let errHtml = '';
                    if (data.preview && data.preview.errors && data.preview.errors.length) {
                        errHtml += '<h3 class="font-semibold text-red-600">Erreurs (extrait)</h3><ul class="list-disc pl-6">';
                        data.preview.errors.forEach(e => {
                            errHtml += `<li>Ligne ${e.row}: ${e.errors ? e.errors.join(' | ') : ''}</li>`;
                        });
                        errHtml += '</ul>';
                    }
                    errorsArea.innerHTML = errHtml;

                    confirmBtn.classList.remove('hidden');
                })
                .catch(e => {
                    analyzeBtn.disabled = false;
                    analyzeBtn.textContent = 'Analyser';
                    alert('Erreur lors de l\'analyse');
                    console.error(e);
                });
        });

        clearBtn.addEventListener('click', function() {
            fileInput.value = '';
            summaryArea.innerHTML = '';
            previewArea.innerHTML = '';
            errorsArea.innerHTML = '';
            confirmBtn.classList.add('hidden');
            currentImportId = null;
        });

        confirmBtn.addEventListener('click', function() {
            if (!currentImportId) return alert('Aucun import analysé');
            if (!confirm('Confirmer l\'import des lignes valides ?')) return;
            this.disabled = true;
            this.textContent = 'Import en cours...';
            fetch('api/product_import_execute.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
                body: 'import_id=' + encodeURIComponent(currentImportId),
                credentials: 'same-origin'
            }).then(r => r.json()).then(res => {
                if (res.error) {
                    alert('Erreur: ' + res.error);
                } else {
                    alert('Import terminé. Créés: ' + (res.created || 0) + ', Mis à jour: ' + (res.updated || 0));
                    window.location.href = 'products.php';
                }
            }).catch(e => {
                alert('Erreur pendant l\'import');
                console.error(e);
                this.disabled = false;
                this.textContent = 'Confirmer l\'import';
            });
        });
    </script>
</body>

</html>