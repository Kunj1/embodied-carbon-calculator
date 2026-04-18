/* ================================================================
 * Status poller + chained-continuation driver.
 *
 * Pattern:
 *   - poll /api/status.php?job_id=X every intervalMs
 *   - if response.next === true, fire onContinue(idx) (POST continue_run.php)
 *   - keep polling until response.done === true
 *
 * Public:
 *     ECC.poller.start({
 *         jobId, intervalMs,
 *         onStatus(statusObj),
 *         onContinue(idx),
 *         onDone(),
 *         onError(err),
 *     });
 *     ECC.poller.stop();
 * ================================================================ */
(function () {
'use strict';
window.ECC = window.ECC || {};

let timer = null;
let running = false;
let pendingContinueIdx = null;     // dedupe — only one continuation in flight
let cfg = null;

async function tick() {
    if (!running || !cfg) return;
    try {
        const r = await fetch('api/status.php?job_id=' + encodeURIComponent(cfg.jobId));
        if (!r.ok) throw new Error('HTTP ' + r.status);
        const s = await r.json();
        if (typeof cfg.onStatus === 'function') cfg.onStatus(s);

        if (s.done) {
            stop();
            if (typeof cfg.onDone === 'function') cfg.onDone();
            return;
        }

        // Chained continuation: backend signals it finished one algo and
        // wants the next request fired.
        if (s.next === true && s.next_idx != null && s.next_idx !== pendingContinueIdx) {
            pendingContinueIdx = s.next_idx;
            if (typeof cfg.onContinue === 'function') {
                try {
                    await cfg.onContinue(s.next_idx);
                } catch (err) {
                    if (typeof cfg.onError === 'function') cfg.onError(err);
                }
                // Reset dedupe so the next "next" can fire after this one
                // completes; backend will set a new next_idx after writing
                // the next status.
                pendingContinueIdx = null;
            }
        }
    } catch (err) {
        if (typeof cfg.onError === 'function') cfg.onError(err);
    } finally {
        if (running) timer = setTimeout(tick, cfg.intervalMs || 1500);
    }
}

function start(c) {
    if (running) stop();
    cfg = Object.assign({ intervalMs: 1500 }, c);
    running = true;
    pendingContinueIdx = null;
    tick();
}
function stop() {
    running = false;
    if (timer) { clearTimeout(timer); timer = null; }
}

window.ECC.poller = { start, stop };
})();
