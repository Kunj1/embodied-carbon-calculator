# Data Flow

Pipeline from "user uploads a 3D model" to "user downloads a PDF report."

## Diagram

```
┌──────────┐   POST       ┌──────────────┐
│ Browser  │ ────────────▶│ /api/upload  │
│ (index.  │              │   .php       │
│  html)   │              │              │
│          │              │ • validates  │
│ drag &   │              │ • move to    │
│ drop     │              │   storage/   │
│ .obj/    │              │   uploads/   │
│ .gltf/   │              │ • create     │
│ .ifc     │              │   jobs row   │
└──────────┘              └──────┬───────┘
     │                           │ {job_id}
     │                           ▼
     │                    ┌──────────────┐
     │ ◀──────────────────│ /api/parse_  │
     │                    │  model.php   │
     │                    │              │
     │                    │ • dispatch   │
     │                    │   ObjParser/ │
     │                    │   GltfParser/│
     │                    │   IfcParser  │
     │                    │ • persist    │
     │                    │   elements + │
     │                    │   parsed.json│
     │                    └──────────────┘
     │
     │ render materials table + edit
     │
     │ POST {assignments[]}
     ▼
┌──────────────┐
│ /api/material│
│ _assign.php  │
└──────┬───────┘
       │
       ▼
┌──────────────────┐
│ /api/carbon_     │  reads elements + assignments
│  engine.php      │  → LifecycleCalc::computeJob
│                  │  → baseline.json + algo_runs
│                  │     row tagged 'baseline'
└──────┬───────────┘
       │ {total, by_stage, by_material}
       ▼
   user clicks RUN
       │
       │ POST  /api/run_algorithms.php?job_id=X&pop=80&iter=150
       ▼
┌──────────────────────────────────────────────────────────────┐
│ ChunkedRunner::start()                                       │
│   • mark all 12 algos pending                                │
│   • write status.json                                        │
│   • call runOne(idx=1)                                       │
│                                                              │
│   ┌────────────────────────────────────────────┐             │
│   │ runOne(idx)                                │             │
│   │   • build Problem from DB                  │             │
│   │   • RngSeed::set(seed + idx)               │             │
│   │   • algo = AlgoRegistry::instantiate(idx)  │             │
│   │   • result = algo->run(problem, $tick)     │             │
│   │     ─────────  $tick fires every K iters,  │             │
│   │     │          rewrites status.json with   │             │
│   │     │          partial pareto + percent    │             │
│   │     ─────────                               │             │
│   │   • persist result.json + algo_runs row    │             │
│   │   • set status.json {next:true, next_idx:idx+1}          │
│   └────────────────────────────────────────────┘             │
└──────────────────────────────────────────────────────────────┘
       │ returns first status (algo 1 done)
       ▼
┌──────────────────────────────────────────┐
│ Browser: status_poller.js                │
│   every 1500 ms:                         │
│   GET /api/status.php?job_id=X           │
│   ◀───────────────                       │
│   • update progress bars + live pareto   │
│   • if response.next === true:           │
│     POST /api/continue_run.php?idx=N+1   │
│       (one HTTP req per algo;            │
│        each well within max_exec_time)   │
└──────────────────────────────────────────┘
       │
       │ done = true after algo #12
       ▼
┌──────────────────────────────────────────────────┐
│ Browser: finishRun()                             │
│   • GET /api/results.php?job_id=X                │
│       returns { algos: {NSGA-II:..., ...},       │
│                 ranking: [...] }                 │
│   • renderComparison / Convergence / Pareto      │
│   • renderRanking table                          │
│                                                  │
│ user clicks DOWNLOAD PDF                         │
│   • canvas.toBlob() each chart → PNG             │
│   • POST PNGs to /api/upload_charts.php          │
│   • GET /api/pdf_report.php?job_id=X             │
│        ↓                                          │
│        TCPDF builds 10-section report,           │
│        embeds chart PNGs                          │
│        ↓                                          │
│        download stream of carbon_report_XXX.pdf  │
└──────────────────────────────────────────────────┘
```

## Why chained continuation

Hostinger shared hosting typically caps `max_execution_time` at 30-60 s.
Twelve algorithms × 5-15 s each (population 80, 150 iterations) = 1-3 min
total — would die mid-run if attempted in a single HTTP request.

The **chained continuation** pattern keeps each HTTP request short:
- Each `runOne(idx)` runs ONE algorithm and returns.
- The browser's `status_poller.js` notices the `next: true` flag in
  `status.json` and fires `/api/continue_run.php?idx=N+1`.
- The user sees this as continuous progress; the server sees 12 short
  requests.
- A `flock()` lock on `storage/jobs/{id}/run.lock.{idx}` prevents the same
  algorithm being kicked off twice if the browser dispatches early.

## Storage layout

```
storage/
├── uploads/{job_id}/
│   ├── model.{obj,gltf,ifc}
│   └── parsed.json            (full vertex/face data, OBJ only)
├── jobs/{job_id}/
│   ├── status.json            (live progress; updated every K iterations)
│   └── run.lock.{idx}         (transient; deleted after each algo finishes)
├── results/{job_id}/
│   ├── baseline.json          (carbon engine output before optimization)
│   ├── 1_NSGA-II.json         (per-algo: convergence, pareto, decisions)
│   ├── 2_NSGA-III.json
│   │   ...
│   ├── 12_Hybrid-MOPSO-Levy.json
│   ├── charts/                (PNG screenshots from frontend, for PDF)
│   │   ├── chart-comparison.png
│   │   ├── chart-convergence.png
│   │   └── chart-pareto.png
│   └── report.pdf             (final TCPDF output)
└── logs/{job_id}.log          (per-job audit trail)
```

## DB vs filesystem split

- **MySQL** holds queryable metadata: `jobs` row, `elements`,
  `materials_assigned`, `algo_runs`. Small/fast lookups; indexed.
- **Filesystem JSON** holds bulky blobs: convergence series (often 100-500
  generations × population), Pareto archives, decision-variable vectors.
  Bloats MySQL needlessly; storing as JSON files keeps queries fast and lets
  users diff results in a text editor.
- **`status.php` reads only the filesystem** (`status.json`). It never
  touches MySQL. This keeps the polling cost to a `file_get_contents()` —
  important when 1500-ms polling is happening for every active run.
