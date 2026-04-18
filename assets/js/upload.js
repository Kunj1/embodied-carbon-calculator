/* ================================================================
 * Drag-drop + XHR upload helper.
 *
 * Usage from app.js:
 *     ECC.upload.attach('#dropzone', '#file-input', '#btn-browse', {
 *         onProgress: (pct) => ...,
 *         onUpload:   async (file) => ...,
 *     });
 * ================================================================ */

(function () {
'use strict';
window.ECC = window.ECC || {};

const ALLOWED_EXT = ['obj', 'gltf', 'ifc'];
const MAX_BYTES = 25 * 1024 * 1024;   // 25 MB

function pickExt(name) {
    const m = String(name).toLowerCase().match(/\.([a-z0-9]+)$/);
    return m ? m[1] : '';
}

function validate(file) {
    if (!file) return 'No file selected.';
    const ext = pickExt(file.name);
    if (!ALLOWED_EXT.includes(ext)) {
        return `Unsupported file type ".${ext}". Allowed: ${ALLOWED_EXT.join(', ')}.`;
    }
    if (file.size > MAX_BYTES) {
        return `File too large (${(file.size / 1024 / 1024).toFixed(1)} MB). Limit: 25 MB.`;
    }
    return null;
}

function attach(dropSel, inputSel, browseSel, opts) {
    const dz    = document.querySelector(dropSel);
    const input = document.querySelector(inputSel);
    const btn   = document.querySelector(browseSel);

    if (!dz || !input) {
        console.error('upload.attach: missing element(s)');
        return;
    }

    btn.addEventListener('click', () => input.click());
    input.addEventListener('change', (e) => handleFiles(e.target.files));

    ['dragenter', 'dragover'].forEach(evt =>
        dz.addEventListener(evt, e => { e.preventDefault(); dz.classList.add('dragover'); }));
    ['dragleave', 'drop'].forEach(evt =>
        dz.addEventListener(evt, e => { e.preventDefault(); dz.classList.remove('dragover'); }));
    dz.addEventListener('drop', e => {
        if (e.dataTransfer && e.dataTransfer.files) handleFiles(e.dataTransfer.files);
    });

    function handleFiles(files) {
        if (!files || !files.length) return;
        const file = files[0];
        const err = validate(file);
        if (err) { alert(err); return; }
        if (typeof opts.onUpload === 'function') {
            // app.js does the actual XHR (it needs the project metadata)
            // upload.js just exposes onProgress for the XHR done by app.js
            // — but we keep the option to track here too.
            opts.onUpload(file);
        }
    }
}

// xhrUpload helper exposed for app.js if it wants progress events.
// (Currently app.js uses fetch via api(); call this if/when fetch progress
// is needed and not yet supported by the browser's ReadableStream API.)
function xhrUpload(url, formData, onProgress) {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', url);
        xhr.upload.onprogress = (e) => {
            if (e.lengthComputable && typeof onProgress === 'function') {
                onProgress(Math.round((e.loaded / e.total) * 100));
            }
        };
        xhr.onload = () => {
            try {
                const data = JSON.parse(xhr.responseText);
                if (xhr.status >= 200 && xhr.status < 300) resolve(data);
                else reject(new Error(data.error || 'HTTP ' + xhr.status));
            } catch (e) {
                reject(new Error('Invalid JSON from server'));
            }
        };
        xhr.onerror = () => reject(new Error('Network error'));
        xhr.send(formData);
    });
}

window.ECC.upload = { attach, xhrUpload, validate, ALLOWED_EXT, MAX_BYTES };
})();
