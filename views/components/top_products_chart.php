<?php
// Partial: Top 10 produits les plus vendus
// Utilise Chart.js et l'endpoint /api/top_products.php
?>
<div class="bg-white rounded-lg shadow p-6 mb-6">
    <div class="flex flex-col sm:flex-row gap-4 items-start justify-between mb-4">
        <div>
            <h3 class="text-lg font-bold text-gray-800">Top 10 produits les plus vendus</h3>
            <p id="top-products-subtitle" class="text-sm text-gray-500">Période : --</p>
        </div>
        <div class="flex items-center space-x-2">
            <select id="tp-preset" class="form-input">
                <option value="">-- Sélectionner une période --</option>
                <option value="today">Aujourd'hui</option>
                <option value="yesterday">Hier</option>
                <option value="this_week">Cette semaine</option>
                <option value="last_week">Semaine passée</option>
                <option value="this_month">Ce mois</option>
                <option value="last_month">Mois précédent</option>
                <option value="this_quarter">Ce trimestre</option>
                <option value="this_semester">Ce semestre</option>
                <option value="this_year">Cette année</option>
                <option value="last_year">Année précédente</option>
            </select>
        </div>
    </div>

    <div class="flex flex-wrap items-center gap-3 space-x-4 mb-4">
        <div class="flex items-center space-x-2">
            <label class="text-sm text-gray-600">Du</label>
            <input type="date" id="tp-start" class="border rounded px-2 py-1 text-sm" />
        </div>
        <div class="flex items-center space-x-2">
            <label class="text-sm text-gray-600">Au</label>
            <input type="date" id="tp-end" class="border rounded px-2 py-1 text-sm" />
        </div>
        <div>
            <button id="tp-apply" class="bg-blue-600 text-white px-3 py-1 rounded text-sm">Appliquer</button>
        </div>
    </div>

    <div class="topProductsChartContainer">
        <canvas id="topProductsChart" height="220"></canvas>
        <p id="tp-no-data" class="text-sm text-gray-500 mt-2" style="display:none">Aucune donnée disponible pour la période sélectionnée.</p>
    </div>
</div>

<script>
    (function() {
        const apiUrl = 'api/top_products.php';
        const startInput = document.getElementById('tp-start');
        const endInput = document.getElementById('tp-end');
        const applyBtn = document.getElementById('tp-apply');
        const preset = document.getElementById('tp-preset');
        const subtitle = document.getElementById('top-products-subtitle');
        const noData = document.getElementById('tp-no-data');

        function fmt(d) {
            return d.toISOString().slice(0, 10);
        }

        function applyPreset(p) {
            const today = new Date();
            let start, end;
            switch (p) {
                case 'today':
                    start = new Date(today);
                    end = new Date(today);
                    break;
                case 'yesterday':
                    start = new Date(today);
                    start.setDate(start.getDate() - 1);
                    end = new Date(start);
                    break;
                case 'this_week': {
                    const day = today.getDay();
                    const diff = today.getDate() - day + (day == 0 ? -6 : 1);
                    start = new Date(today.setDate(diff));
                    start.setHours(0, 0, 0, 0);
                    end = new Date();
                    break;
                }
                case 'last_week': {
                    const day = today.getDay();
                    const diff = today.getDate() - day - 6;
                    start = new Date(today.setDate(diff));
                    start.setHours(0, 0, 0, 0);
                    end = new Date(start);
                    end.setDate(end.getDate() + 6);
                    break;
                }
                case 'this_month':
                    start = new Date(today.getFullYear(), today.getMonth(), 1);
                    end = new Date();
                    break;
                case 'last_month':
                    start = new Date(today.getFullYear(), today.getMonth() - 1, 1);
                    end = new Date(today.getFullYear(), today.getMonth(), 0);
                    break;
                case 'this_quarter': {
                    const q = Math.floor(today.getMonth() / 3);
                    start = new Date(today.getFullYear(), q * 3, 1);
                    end = new Date();
                    break;
                }
                case 'this_semester': {
                    const sem = (today.getMonth() < 6) ? 0 : 1;
                    start = new Date(today.getFullYear(), sem * 6, 1);
                    end = new Date();
                    break;
                }
                case 'this_year':
                    start = new Date(today.getFullYear(), 0, 1);
                    end = new Date();
                    break;
                case 'last_year':
                    start = new Date(today.getFullYear() - 1, 0, 1);
                    end = new Date(today.getFullYear() - 1, 11, 31);
                    break;
                default:
                    start = new Date();
                    start.setDate(start.getDate() - 29);
                    end = new Date();
            }
            startInput.value = fmt(new Date(start));
            endInput.value = fmt(new Date(end));
            fetchAndRender();
        }

        async function fetchData(start, end) {
            let url = apiUrl;
            const params = [];
            if (start) params.push('start=' + encodeURIComponent(start));
            if (end) params.push('end=' + encodeURIComponent(end));
            if (params.length) url += '?' + params.join('&');
            const res = await fetch(url, {
                credentials: 'same-origin'
            });
            if (!res.ok) throw new Error('Network error');
            return await res.json();
        }

        let tpChart = null;
        async function fetchAndRender() {
            const s = startInput.value;
            const e = endInput.value;
            // Update subtitle
            if (s && e) subtitle.textContent = 'Période : ' + s + ' → ' + e;
            else if (s) subtitle.textContent = 'Période : à partir de ' + s;
            else if (e) subtitle.textContent = 'Période : jusque ' + e;
            else subtitle.textContent = 'Période : last 30 days';

            try {
                const data = await fetchData(s, e);
                const items = data.items || [];
                if (!items.length) {
                    noData.style.display = '';
                    if (tpChart) {
                        tpChart.data.labels = [];
                        tpChart.data.datasets[0].data = [];
                        tpChart.update();
                    }
                    return;
                }
                noData.style.display = 'none';
                const labels = items.map(it => it.product_name);
                const qtys = items.map(it => parseInt(it.total_qty));
                const amounts = items.map(it => parseFloat(it.total_amount));

                const ctx = document.getElementById('topProductsChart').getContext('2d');
                if (tpChart) {
                    tpChart.data.labels = labels;
                    tpChart.data.datasets[0].data = qtys;
                    tpChart._amounts = amounts;
                    tpChart.update();
                } else {
                    tpChart = new Chart(ctx, {
                        type: 'bar',
                        data: {
                            labels: labels,
                            datasets: [{
                                label: 'Quantité vendue',
                                data: qtys,
                                backgroundColor: '#2563EB'
                            }]
                        },
                        options: {
                            indexAxis: 'y',
                            responsive: true,
                            plugins: {
                                legend: {
                                    position: 'bottom'
                                },
                                tooltip: {
                                    callbacks: {
                                        label: function(context) {
                                            const i = context.dataIndex;
                                            const q = context.parsed.x ?? context.parsed.y ?? context.parsed;
                                            const amt = (tpChart && tpChart._amounts && tpChart._amounts[i]) ? tpChart._amounts[i] : 0;
                                            return context.dataset.label + ': ' + q + '\nMontant: ' + amt.toLocaleString();
                                        }
                                    }
                                }
                            },
                            scales: {
                                x: {
                                    beginAtZero: true,
                                    title: {
                                        display: true,
                                        text: 'Quantité vendue'
                                    }
                                },
                                y: {
                                    title: {
                                        display: false
                                    }
                                }
                            }
                        }
                    });
                    tpChart._amounts = amounts;
                }
            } catch (err) {
                console.error('Erreur top products', err);
            }
        }

        preset.addEventListener('change', (e) => applyPreset(e.target.value));
        applyBtn.addEventListener('click', () => fetchAndRender());

        // Init default: last 30 days
        (function init() {
            const end = new Date();
            const start = new Date();
            start.setDate(start.getDate() - 29);
            startInput.value = fmt(start);
            endInput.value = fmt(end);
            fetchAndRender();
        })();
    })();
</script>