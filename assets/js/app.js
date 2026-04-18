/* ================================================================
 * Embodied Carbon Calculator — main UI orchestration.
 *
 * Uses globals: ECC.upload (upload.js), ECC.poller (status_poller.js),
 * ECC.charts (charts.js), Chart (Chart.js).
 *
 * State machine (sections sec-project ... sec-report).
 * ================================================================ */

(function () {
'use strict';

window.ECC = window.ECC || {};

// ---------------------------------------------------------------- state
const state = {
    jobId: null,
    project: null,         // {name, building_type, location, lifecycle_stages: []}
    elements: [],          // parsed elements [{element_id, idx, type, name, volume_m3, area_m2}]
    unmapped: [],          // unmapped IFC elements (if any)
    materialsCatalog: null,// from /api/materials.php
    assignments: [],       // [{element_id, material_key, thickness_mm}]
    baseline: null,        // {total, by_stage, by_material}
    runStarted: false,
    algoResults: {},       // {algo_name: result_obj}
    ranking: [],
};

// expose for debugging
window.ECC.state = state;

// ---------------------------------------------------------------- helpers
function $(sel) { return document.querySelector(sel); }
function $all(sel) { return Array.from(document.querySelectorAll(sel)); }

function showSection(id) {
    $(id).classList.remove('hidden');
    $(id).classList.add('visible');
}
function setStep(n) {
    for (let i = 1; i <= 7; i++) {
        const li = $('#step-' + i);
        if (!li) continue;
        li.classList.remove('active', 'done');
        if (i < n) li.classList.add('done');
        else if (i === n) li.classList.add('active');
    }
}
function fmtNumber(x, dp = 2) {
    if (x === null || x === undefined || isNaN(x)) return '—';
    return Number(x).toLocaleString(undefined, {
        minimumFractionDigits: dp,
        maximumFractionDigits: dp,
    });
}
function fmtKg(x) {
    if (x === null || x === undefined || isNaN(x)) return '—';
    if (Math.abs(x) >= 1000) return fmtNumber(x / 1000, 2) + ' tCO₂e';
    return fmtNumber(x, 1) + ' kgCO₂e';
}
async function api(path, opts = {}) {
    const init = Object.assign({ headers: {} }, opts);
    if (init.body && !(init.body instanceof FormData) && typeof init.body !== 'string') {
        init.body = JSON.stringify(init.body);
        init.headers['Content-Type'] = 'application/json';
    }
    const r = await fetch(path, init);
    const text = await r.text();
    let data;
    try { data = JSON.parse(text); }
    catch (e) { throw new Error('Server returned invalid JSON: ' + text.slice(0, 200)); }
    if (!r.ok || data.error) {
        throw new Error(data.error || data.message || ('HTTP ' + r.status));
    }
    return data;
}
function persist() {
    try {
        localStorage.setItem('ecc_active_job', JSON.stringify({
            jobId: state.jobId,
            ts: Date.now()
        }));
    } catch (_) {}
}
function clearPersist() {
    try { localStorage.removeItem('ecc_active_job'); } catch (_) {}
}

// =================================================================
// STEP 1 — Project form
// =================================================================
function initProjectForm() {
    $('#project-form').addEventListener('submit', (e) => {
        e.preventDefault();
        const stages = $all('input[name="stage"]:checked').map(el => el.value);
        if (stages.length === 0) { alert('Pick at least one lifecycle stage.'); return; }
        state.project = {
            name:           $('#f-project-name').value.trim(),
            building_type:  $('#f-building-type').value,
            location:       $('#f-location').value.trim(),
            lifecycle_stages: stages,
        };
        if (!state.project.name || !state.project.building_type || !state.project.location) {
            alert('Fill all required fields.'); return;
        }
        showSection('#sec-upload');
        setStep(2);
    });
}

// =================================================================
// STEP 2 — Upload
// =================================================================
function initUpload() {
    ECC.upload.attach('#dropzone', '#file-input', '#btn-browse', {
        onProgress: (pct) => {
            $('#upload-progress').classList.remove('hidden');
            $('#upload-fill').style.width = pct + '%';
            $('#upload-status').textContent = pct < 100 ? `Uploading… ${pct}%` : 'Uploaded; processing…';
        },
        onUpload: async (file) => {
            const fd = new FormData();
            fd.append('model', file);
            fd.append('project', JSON.stringify(state.project));
            try {
                const data = await api('api/upload.php', { method: 'POST', body: fd });
                state.jobId = data.job_id;
                $('#job-id-display').textContent = 'Job ' + data.job_id.slice(0, 8);
                persist();
                await parseModel();
            } catch (err) {
                alert('Upload failed: ' + err.message);
                $('#upload-progress').classList.add('hidden');
            }
        },
    });
}

async function parseModel() {
    $('#parse-status').classList.remove('hidden');
    $('#parse-text').textContent = 'Parsing model…';
    try {
        const data = await api('api/parse_model.php?job_id=' + encodeURIComponent(state.jobId));
        state.elements = data.elements || [];
        state.unmapped = data.unmapped || [];
        $('#parse-text').textContent = `Parsed ${state.elements.length} elements.`;
        setTimeout(() => $('#parse-status').classList.add('hidden'), 800);
        await loadMaterialsCatalog();
        renderMaterialsTable();
        showSection('#sec-materials');
        setStep(3);
    } catch (err) {
        $('#parse-text').innerHTML = '<span style="color:var(--danger)">Parse error: ' + err.message + '</span>';
    }
}

// =================================================================
// STEP 3 — Materials
// =================================================================
async function loadMaterialsCatalog() {
    if (state.materialsCatalog) return;
    state.materialsCatalog = await api('api/materials.php');
}

function defaultMaterialFor(type) {
    const cat = state.materialsCatalog && state.materialsCatalog.categories;
    if (cat && cat[type] && cat[type].length) return cat[type][0];
    return 'concrete_normal';
}
function defaultThicknessFor(type) {
    const def = (state.materialsCatalog && state.materialsCatalog.default_thickness_mm) || {};
    return def[type] || 200;
}
function allowedMaterials(type) {
    const cat = state.materialsCatalog && state.materialsCatalog.categories;
    if (cat && cat[type]) return cat[type];
    return Object.keys((state.materialsCatalog && state.materialsCatalog.materials) || {});
}

function renderMaterialsTable() {
    const tbody = $('#materials-table tbody');
    tbody.innerHTML = '';
    state.assignments = state.elements.map(el => ({
        element_id:   el.element_id,
        material_key: defaultMaterialFor(el.type),
        thickness_mm: defaultThicknessFor(el.type),
    }));
    state.elements.forEach((el, i) => {
        const a = state.assignments[i];
        const opts = allowedMaterials(el.type)
            .map(k => `<option value="${k}" ${k === a.material_key ? 'selected' : ''}>${k}</option>`)
            .join('');
        const tr = document.createElement('tr');
        tr.innerHTML =
            `<td>${i + 1}</td>` +
            `<td>${el.type}</td>` +
            `<td>${el.name || '(unnamed)'}</td>` +
            `<td>${fmtNumber(el.volume_m3, 3)}</td>` +
            `<td>${fmtNumber(el.area_m2, 2)}</td>` +
            `<td><select data-i="${i}" class="mat-select">${opts}</select></td>` +
            `<td><input type="number" data-i="${i}" class="thk-input" value="${a.thickness_mm}" min="10" max="2000" step="5"></td>`;
        tbody.appendChild(tr);
    });
    tbody.addEventListener('change', (e) => {
        const i = +e.target.dataset.i;
        if (e.target.classList.contains('mat-select')) state.assignments[i].material_key = e.target.value;
        if (e.target.classList.contains('thk-input')) state.assignments[i].thickness_mm = +e.target.value;
    });

    // summary pills
    const byType = {};
    state.elements.forEach(el => { byType[el.type] = (byType[el.type] || 0) + 1; });
    const totalVol = state.elements.reduce((s, el) => s + (+el.volume_m3 || 0), 0);
    const totalAr  = state.elements.reduce((s, el) => s + (+el.area_m2  || 0), 0);
    $('#materials-summary').innerHTML =
        `<div class="pill"><strong>${state.elements.length}</strong>elements</div>` +
        Object.entries(byType).map(([k, v]) => `<div class="pill"><strong>${v}</strong>${k}</div>`).join('') +
        `<div class="pill"><strong>${fmtNumber(totalVol, 1)}</strong>m³ total</div>` +
        `<div class="pill"><strong>${fmtNumber(totalAr, 0)}</strong>m² total</div>`;

    renderUnmappedForm();
}

function renderUnmappedForm() {
    const tbody = $('#ifc-unmapped-table tbody');
    if (!state.unmapped || !state.unmapped.length) {
        $('#ifc-unmapped').classList.add('hidden');
        return;
    }
    $('#ifc-unmapped').classList.remove('hidden');
    const TYPES = ['wall','slab','floor','column','beam','roof','window','door','ceiling','other'];
    tbody.innerHTML = state.unmapped.map((u, i) => {
        // Find the corresponding element row by name (server returned unmapped with idx == element_idx)
        const el = state.elements.find(e => e.idx === u.idx) || state.elements.find(e => e.name === u.name);
        const eid = el ? el.element_id : null;
        const opts = TYPES.map(t =>
            `<option value="${t}" ${t === (u.inferred_type || 'other') ? 'selected' : ''}>${t}</option>`
        ).join('');
        return `<tr data-eid="${eid || ''}">
            <td>${u.name || ''}</td>
            <td><code style="font-size:11px">${u.ifc_type || ''}</code></td>
            <td><select class="um-type">${opts}</select></td>
            <td><input type="number" class="um-vol"  value="${el ? el.volume_m3 : 0}" min="0" step="0.01"></td>
            <td><input type="number" class="um-area" value="${el ? el.area_m2 : 0}"   min="0" step="0.01"></td>
        </tr>`;
    }).join('');
}

async function applyUnmappedMappings() {
    const rows = $all('#ifc-unmapped-table tbody tr');
    if (!rows.length) return;
    const overrides = [];
    rows.forEach(tr => {
        const eid = tr.dataset.eid;
        if (!eid) return;
        overrides.push({
            element_id: +eid,
            type:       tr.querySelector('.um-type').value,
            volume_m3:  +tr.querySelector('.um-vol').value,
            area_m2:    +tr.querySelector('.um-area').value,
        });
    });
    if (!overrides.length) return;
    try {
        await api('api/element_override.php?job_id=' + encodeURIComponent(state.jobId), {
            method: 'POST', body: { overrides },
        });
        // Re-fetch elements + re-render
        const data = await api('api/parse_model.php?job_id=' + encodeURIComponent(state.jobId));
        // parse_model re-parses the file; instead, just locally update from overrides:
        overrides.forEach(o => {
            const el = state.elements.find(e => e.element_id === o.element_id);
            if (el) Object.assign(el, { type: o.type, volume_m3: o.volume_m3, area_m2: o.area_m2 });
        });
        state.unmapped = [];
        renderMaterialsTable();
    } catch (err) {
        alert('Failed to apply mappings: ' + err.message);
    }
}

function initMaterialsConfirm() {
    $('#btn-apply-mappings').addEventListener('click', applyUnmappedMappings);
    $('#btn-confirm-materials').addEventListener('click', async () => {
        try {
            await api('api/material_assign.php?job_id=' + encodeURIComponent(state.jobId), {
                method: 'POST',
                body: { assignments: state.assignments },
            });
            await runBaseline();
        } catch (err) {
            alert('Failed to save assignments: ' + err.message);
        }
    });
}

// =================================================================
// STEP 4 — Baseline carbon
// =================================================================
async function runBaseline() {
    showSection('#sec-baseline');
    setStep(4);
    $('#baseline-summary').textContent = 'Computing baseline carbon…';
    try {
        const data = await api('api/carbon_engine.php?job_id=' + encodeURIComponent(state.jobId));
        state.baseline = data;
        $('#baseline-summary').textContent = 'Baseline embodied carbon: ' + fmtKg(data.total);
        renderMiniTable('#baseline-by-stage',    data.by_stage,    'Stage', 'kgCO₂e');
        renderMiniTable('#baseline-by-material', data.by_material, 'Material', 'kgCO₂e');
    } catch (err) {
        $('#baseline-summary').innerHTML = '<span style="color:var(--danger)">' + err.message + '</span>';
    }
}
function renderMiniTable(sel, obj, kHead, vHead) {
    const t = $(sel);
    const rows = Object.entries(obj || {})
        .sort((a, b) => b[1] - a[1])
        .map(([k, v]) => `<tr><td>${k}</td><td style="text-align:right">${fmtNumber(v, 1)}</td></tr>`)
        .join('');
    t.innerHTML = `<thead><tr><th>${kHead}</th><th style="text-align:right">${vHead}</th></tr></thead><tbody>${rows}</tbody>`;
}
function initBaselineNext() {
    $('#btn-go-optimize').addEventListener('click', () => {
        showSection('#sec-optimize');
        setStep(5);
    });
}

// =================================================================
// STEP 5 — Optimization run
// =================================================================
const ALGO_LIST = [
    'NSGA-II', 'NSGA-III', 'MOPSO', 'MOEA/D', 'MODE',
    'MOGWO', 'MOWOA', 'MOACO', 'MOABC', 'MOAOA',
    'Hybrid-NSGA2-LS', 'Hybrid-MOPSO-Levy'
];
let liveParetoChart = null;

function initRunControls() {
    $('#btn-start-run').addEventListener('click', () => startRun());
}

async function startRun() {
    if (state.runStarted) return;
    state.runStarted = true;
    $('#btn-start-run').disabled = true;
    $('#run-panel').classList.remove('hidden');
    renderAlgoList();
    initLiveParetoChart();

    const params = new URLSearchParams({
        job_id: state.jobId,
        pop:    $('#f-pop').value,
        iter:   $('#f-iter').value,
        seed:   $('#f-seed').value,
    });

    try {
        // initial kick
        await api('api/run_algorithms.php?' + params.toString(), { method: 'POST' });
    } catch (err) {
        alert('Failed to start run: ' + err.message);
        return;
    }

    // start polling + chained continuation (status_poller.js)
    ECC.poller.start({
        jobId: state.jobId,
        intervalMs: 1500,
        onStatus: handleStatusUpdate,
        onContinue: async (idx) => {
            await api('api/continue_run.php?job_id=' + encodeURIComponent(state.jobId) + '&idx=' + idx, {
                method: 'POST'
            });
        },
        onDone: () => finishRun(),
        onError: (err) => {
            console.error('poll error', err);
        },
    });
}

function renderAlgoList() {
    $('#algo-list').innerHTML = ALGO_LIST.map((name, i) =>
        `<div class="algo-pill pending" id="algo-${i}"><span>${name}</span><span class="badge">—</span></div>`
    ).join('');
}

function handleStatusUpdate(s) {
    // s = { idx, total, current_algo, percent, iteration, max_iter, partial_pareto, algo_status:[], done }
    const cur = s.current_algo_idx || s.idx || 0;
    const tot = s.total_algos || s.total || ALGO_LIST.length;
    const overallPct = Math.min(100, Math.round((cur / tot) * 100 + (s.percent || 0) / tot));
    $('#overall-fill').style.width = overallPct + '%';
    $('#overall-label').textContent = `${cur} / ${tot} algorithms`;

    $('#current-algo-name').textContent = s.current_algo || '—';
    $('#algo-fill').style.width = (s.percent || 0) + '%';
    $('#algo-label').textContent = `iter ${s.iteration || 0}/${s.max_iter || 0}`;

    // pill states
    if (s.algo_status && Array.isArray(s.algo_status)) {
        s.algo_status.forEach((st, i) => {
            const pill = $('#algo-' + i);
            if (!pill) return;
            pill.className = 'algo-pill ' + st;
            const badge = pill.querySelector('.badge');
            if (st === 'done' && s.algo_best && s.algo_best[i] !== undefined) {
                badge.textContent = fmtNumber(s.algo_best[i], 0);
            } else if (st === 'running') {
                badge.textContent = (s.percent || 0) + '%';
            }
        });
    }

    // live pareto
    if (s.partial_pareto && liveParetoChart) {
        liveParetoChart.data.datasets[0].data = s.partial_pareto.map(p => ({ x: p[0], y: p[1] }));
        liveParetoChart.update('none');
    }
}

function initLiveParetoChart() {
    if (liveParetoChart) liveParetoChart.destroy();
    const ctx = $('#chart-live-pareto').getContext('2d');
    liveParetoChart = new Chart(ctx, {
        type: 'scatter',
        data: { datasets: [{
            label: 'Live Pareto',
            data: [],
            backgroundColor: '#0a8f63',
            pointRadius: 4,
        }]},
        options: {
            animation: false,
            scales: {
                x: { title: { display: true, text: 'Carbon (kgCO₂e)' } },
                y: { title: { display: true, text: 'Cost (USD)' } },
            },
            plugins: { legend: { display: false } },
        }
    });
}

async function finishRun() {
    $('#btn-start-run').textContent = 'Done';
    clearPersist();
    setStep(6);
    showSection('#sec-results');
    showSection('#sec-report');

    // Fetch consolidated results
    try {
        const data = await api('api/results.php?job_id=' + encodeURIComponent(state.jobId));
        state.algoResults = data.algos;
        state.ranking    = data.ranking;
        ECC.charts.renderComparison('#chart-comparison', data.algos);
        ECC.charts.renderConvergence('#chart-convergence', data.algos);
        ECC.charts.renderPareto('#chart-pareto', data.algos);
        renderRanking(data.ranking);
    } catch (err) {
        alert('Could not load results: ' + err.message);
    }
}

function renderRanking(ranking) {
    const tbody = $('#ranking-table tbody');
    tbody.innerHTML = '';
    ranking.forEach((r, i) => {
        const tr = document.createElement('tr');
        tr.innerHTML =
            `<td>${i + 1}</td>` +
            `<td><strong>${r.algo_name}</strong></td>` +
            `<td>${fmtNumber(r.best_carbon, 1)}</td>` +
            `<td>${fmtNumber(r.best_cost, 0)}</td>` +
            `<td>${r.pareto_count}</td>` +
            `<td>${fmtNumber(r.hypervolume, 4)}</td>` +
            `<td>${fmtNumber(r.exec_time_s, 2)}</td>` +
            `<td>${fmtNumber(r.score, 3)}</td>`;
        tbody.appendChild(tr);
    });
}

// =================================================================
// STEP 7 — Downloads
// =================================================================
function initDownloads() {
    $('#btn-csv').addEventListener('click', () => {
        window.location = 'api/download.php?type=csv&job_id=' + encodeURIComponent(state.jobId);
    });
    $('#btn-json').addEventListener('click', () => {
        window.location = 'api/download.php?type=json&job_id=' + encodeURIComponent(state.jobId);
    });
    $('#btn-pdf').addEventListener('click', generatePdf);
}
async function generatePdf() {
    $('#pdf-status').textContent = 'Building chart images…';
    $('#btn-pdf').disabled = true;
    try {
        // Convert each chart canvas to a PNG and POST to backend
        const charts = ['chart-comparison', 'chart-convergence', 'chart-pareto'];
        const fd = new FormData();
        for (const id of charts) {
            const canvas = document.getElementById(id);
            if (!canvas) continue;
            const blob = await new Promise(res => canvas.toBlob(res, 'image/png'));
            fd.append(id, blob, id + '.png');
        }
        await fetch('api/upload_charts.php?job_id=' + encodeURIComponent(state.jobId), {
            method: 'POST', body: fd
        });
        $('#pdf-status').textContent = 'Generating PDF…';
        window.location = 'api/pdf_report.php?job_id=' + encodeURIComponent(state.jobId);
        $('#pdf-status').textContent = 'Done. Check your downloads.';
    } catch (err) {
        $('#pdf-status').textContent = 'PDF failed: ' + err.message;
    } finally {
        $('#btn-pdf').disabled = false;
    }
}

// =================================================================
// New project / resume
// =================================================================
function initTopBar() {
    $('#btn-new-project').addEventListener('click', () => {
        if (!confirm('Start a new project? Current state will be cleared.')) return;
        clearPersist();
        location.reload();
    });
}

async function tryResume() {
    let saved;
    try { saved = JSON.parse(localStorage.getItem('ecc_active_job') || 'null'); }
    catch (_) { saved = null; }
    if (!saved || !saved.jobId) return;
    if (Date.now() - saved.ts > 1000 * 60 * 60 * 24) { clearPersist(); return; }

    // Probe status to decide where to drop user back into UI.
    try {
        const s = await api('api/status.php?job_id=' + encodeURIComponent(saved.jobId));
        state.jobId = saved.jobId;
        $('#job-id-display').textContent = 'Resumed Job ' + saved.jobId.slice(0, 8);
        if (s.done) {
            // jump to results
            showSection('#sec-results'); showSection('#sec-report'); setStep(6);
            await finishRun();
        } else if (s.running || s.current_algo_idx > 0) {
            showSection('#sec-optimize'); setStep(5);
            $('#run-panel').classList.remove('hidden');
            renderAlgoList(); initLiveParetoChart();
            ECC.poller.start({
                jobId: state.jobId, intervalMs: 1500,
                onStatus: handleStatusUpdate,
                onContinue: async (idx) => {
                    await api('api/continue_run.php?job_id=' + encodeURIComponent(state.jobId) + '&idx=' + idx, { method: 'POST' });
                },
                onDone: finishRun,
                onError: (err) => console.error(err),
            });
        }
    } catch (_) { clearPersist(); }
}

// =================================================================
// Boot
// =================================================================
document.addEventListener('DOMContentLoaded', () => {
    initTopBar();
    initProjectForm();
    initUpload();
    initMaterialsConfirm();
    initBaselineNext();
    initRunControls();
    initDownloads();
    tryResume();
});

})();
