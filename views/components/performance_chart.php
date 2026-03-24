<?php
// Partial: Analyse des performances (ventes vs achats)
// Attendu: inclus sur la page dashboard. Utilise Chart.js et l'endpoint /api/performance.php
?>
<style>
    .active-preset {
        background-color: #3B82F6;
        color: white;
    }
</style>
<div class="bg-white rounded-lg shadow p-6 mb-6">
    <div class="flex flex-col sm:flex-row gap-4 items-start justify-between mb-4">
        <div>
            <h3 class="text-lg font-bold text-gray-800">Analyse des performances</h3>
            <p id="perf-subtitle" class="text-sm text-gray-500">Période : --</p>
        </div>
        <div class="flex items-center space-x-2">
            <select id="perf-preset" class="form-input">
                <option value="">-- Sélectionner une période --</option>
                <option value="today">Aujourd'hui</option>
                <option value="yesterday">Hier</option>
                <option value="this_week">Cette semaine</option>
                <option value="last_week">Semaine passée</option>
                <option value="this_month">Ce mois</option>
                <option value="last_month">Mois précédent</option>
                <option value="this_year">Cette année</option>
                <option value="last_year">Année précédente</option>
            </select>
        </div>
    </div>

    <div class="flex flex-wrap items-center gap-3 space-x-4 mb-4">
        <div class="flex items-center space-x-2">
            <label class="text-sm text-gray-600">Du</label>
            <input type="date" id="perf-start" class="border rounded px-2 py-1 text-sm" />
        </div>
        <div class="flex items-center space-x-2">
            <label class="text-sm text-gray-600">Au</label>
            <input type="date" id="perf-end" class="border rounded px-2 py-1 text-sm" />
        </div>
        <div>
            <button id="perf-apply" class="bg-blue-600 text-white px-3 py-1 rounded text-sm">Appliquer</button>
        </div>
    </div>

    <div class="performanceChartContainer">
        <canvas id="performanceChart" height="120"></canvas>
    </div>
</div>

<script>
    (() => {
        const apiUrl = 'api/performance.php';
        const startInput = document.getElementById('perf-start');
        const endInput = document.getElementById('perf-end');
        const applyBtn = document.getElementById('perf-apply');
        const subtitle = document.getElementById('perf-subtitle');
        // const filterBtns = Array.from(document.querySelectorAll('.perf-filter-btn'));
        const filterBtns = document.getElementById('perf-preset');


        // Helper: set active state
        // function setActivePreset(presetBtn) {
        //     filterBtns.forEach(b => b.classList.remove('active-preset'));
        //     if (presetBtn) presetBtn.classList.add('active-preset');
        // }

        // Helper: format date
        function fmt(d) {
            return d.toISOString().slice(0, 10);
        }

        // Preset ranges
        function applyPreset(preset) {
            const today = new Date();
            let start, end;
            switch (preset) {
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
                    const diff = today.getDate() - day + (day == 0 ? -6 : 1); // Monday as start
                    start = new Date(today.setDate(diff));
                    start.setHours(0, 0, 0, 0);
                    end = new Date();
                    break;
                }
                case 'last_week': {
                    const day = today.getDay();
                    const diff = today.getDate() - day - 6; // previous monday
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
            // setActivePreset(filterBtns.find(b => b.dataset.preset === preset));
            fetchAndRender();
        }

        // Fetch data and update chart
        async function fetchData(start, end) {
            const url = apiUrl + '?start=' + encodeURIComponent(start) + '&end=' + encodeURIComponent(end);
            const res = await fetch(url, {
                credentials: 'same-origin'
            });
            if (!res.ok) throw new Error('Network error');
            return await res.json();
        }

        let perfChart = null;
        async function fetchAndRender() {
            const s = startInput.value;
            const e = endInput.value;
            if (!s || !e) return;
            subtitle.textContent = 'Période : ' + s + ' → ' + e;
            try {
                const data = await fetchData(s, e);
                const labels = data.labels;
                const sales = data.sales;
                const purchases = data.purchases;

                const ctx = document.getElementById('performanceChart').getContext('2d');
                if (perfChart) {
                    perfChart.data.labels = labels;
                    perfChart.data.datasets[0].data = sales;
                    perfChart.data.datasets[1].data = purchases;
                    perfChart.update();
                } else {
                    perfChart = new Chart(ctx, {
                        type: 'line',
                        data: {
                            labels: labels,
                            datasets: [{
                                    label: 'Ventes',
                                    data: sales,
                                    borderColor: '#2563EB',
                                    backgroundColor: 'rgba(37,99,235,0.08)',
                                    fill: true,
                                    tension: 0.2,
                                    pointRadius: 3
                                },
                                {
                                    label: 'Achats (Entrées)',
                                    data: purchases,
                                    borderColor: '#10B981',
                                    backgroundColor: 'rgba(16,185,129,0.08)',
                                    fill: true,
                                    tension: 0.2,
                                    pointRadius: 3
                                }
                            ]
                        },
                        options: {
                            responsive: true,
                            interaction: {
                                mode: 'index',
                                intersect: false
                            },
                            plugins: {
                                tooltip: {
                                    enabled: true,
                                    mode: 'index'
                                },
                                legend: {
                                    position: 'bottom'
                                }
                            },
                            scales: {
                                x: {
                                    display: true,
                                    title: {
                                        display: false
                                    }
                                },
                                y: {
                                    display: true,
                                    title: {
                                        display: true,
                                        text: 'Montant'
                                    },
                                    beginAtZero: true
                                }
                            }
                        }
                    });
                }
            } catch (err) {
                console.error('Erreur performance chart', err);
            }
        }

        // Events
        // filterBtns.forEach(b => b.addEventListener('click', (e) => {
        //     applyPreset(b.dataset.preset);
        // }));
        filterBtns.addEventListener('change', (e) => {
            applyPreset(e.target.value);
        });

        applyBtn.addEventListener('click', (e) => {
            // setActivePreset(null);
            fetchAndRender();
        });

        // Initial default: last 30 days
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