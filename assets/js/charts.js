/* ================================================================
 * Chart.js wrappers for the four results charts.
 * Filled in fully in Task #7 — minimal scaffolding here so app.js
 * can import without 404.
 * ================================================================ */
(function () {
'use strict';
window.ECC = window.ECC || {};

const PALETTE = [
    '#0a8f63', '#06694a', '#1e88e5', '#fb8c00', '#8e24aa',
    '#d81b60', '#43a047', '#5e35b1', '#fdd835', '#00897b',
    '#3949ab', '#c0392b'
];

let chartInstances = {};

function destroy(sel) {
    if (chartInstances[sel]) { chartInstances[sel].destroy(); delete chartInstances[sel]; }
}

// algos = { 'NSGA-II': {best_carbon, convergence:[], pareto:[[c,$], ...]}, ... }
function renderComparison(sel, algos) {
    destroy(sel);
    const labels = Object.keys(algos);
    const data = labels.map(k => algos[k].best_carbon);
    const ctx = document.querySelector(sel).getContext('2d');
    chartInstances[sel] = new Chart(ctx, {
        type: 'bar',
        data: {
            labels,
            datasets: [{
                label: 'Best embodied carbon (kgCO₂e)',
                data,
                backgroundColor: labels.map((_, i) => PALETTE[i % PALETTE.length]),
            }]
        },
        options: {
            indexAxis: 'y',
            scales: { x: { title: { display: true, text: 'kgCO₂e' } } },
            plugins: { legend: { display: false } },
        }
    });
}

function renderConvergence(sel, algos) {
    destroy(sel);
    const datasets = Object.entries(algos).map(([name, r], i) => ({
        label: name,
        data: (r.convergence || []).map((v, idx) => ({ x: idx, y: v })),
        borderColor: PALETTE[i % PALETTE.length],
        backgroundColor: PALETTE[i % PALETTE.length] + '33',
        fill: false,
        pointRadius: 0,
        borderWidth: 1.5,
        tension: 0.15,
    }));
    const ctx = document.querySelector(sel).getContext('2d');
    chartInstances[sel] = new Chart(ctx, {
        type: 'line',
        data: { datasets },
        options: {
            scales: {
                x: { type: 'linear', title: { display: true, text: 'Iteration' } },
                y: { title: { display: true, text: 'Best carbon (kgCO₂e)' } },
            },
            plugins: { legend: { position: 'right' } },
        }
    });
}

function renderPareto(sel, algos) {
    destroy(sel);
    const datasets = Object.entries(algos).map(([name, r], i) => ({
        label: name,
        data: (r.pareto || []).map(p => ({ x: p[0], y: p[1] })),
        backgroundColor: PALETTE[i % PALETTE.length],
        pointRadius: 3,
    }));
    const ctx = document.querySelector(sel).getContext('2d');
    chartInstances[sel] = new Chart(ctx, {
        type: 'scatter',
        data: { datasets },
        options: {
            scales: {
                x: { title: { display: true, text: 'Carbon (kgCO₂e)' } },
                y: { title: { display: true, text: 'Cost (USD)' } },
            },
            plugins: { legend: { position: 'right' } },
        }
    });
}

window.ECC.charts = { renderComparison, renderConvergence, renderPareto };
})();
