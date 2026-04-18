# Embodied Carbon Calculator

A DesignBuilder-style web app for calculating and **optimizing the embodied carbon of building designs** — runs **12 multi-objective optimization algorithms in serial** on uploaded 3D models and exports a downloadable PDF report.

Built as a **pure PHP** backend (no Python, no Node, no external compute APIs) so it deploys to **standard shared hosting** (Hostinger, etc.) with zero special configuration.

---

## What it does

1. Upload a 3D building model (`.obj`, `.gltf`, or `.ifc`).
2. Parse geometry per element (walls, slabs, columns, roofs, …) and compute volume + area.
3. Assign materials from the **ICE v3.0** carbon database (~35 materials covering concrete, steel, masonry, timber, insulation, glass, and more).
4. Compute **baseline embodied carbon** across A1–A5 lifecycle stages (EN 15978).
5. Run 12 multi-objective metaheuristics serially with **live progress UI** (current algorithm, iteration, partial Pareto front, ETA).
6. Render comparison/convergence/Pareto charts (Chart.js).
7. Export a styled **10-section PDF report** (TCPDF) with all results, plus CSV/JSON downloads.

Tested on a simple 3-storey shoebox (20 elements, 145 m³ structure) — all 12 algorithms beat the baseline by **35–50%** on the carbon-vs-cost Pareto front in **~15 seconds total** (pop=80, iter=50).

---

## The 12 algorithms

Drawn from 2022–2025 LCA optimization literature; mix of established gold-standards, popular nature-inspired metaheuristics, and recent (2020+) entrants.

| # | Algorithm | Class | Notes |
|---|-----------|-------|-------|
| 1 | NSGA-II | `Nsga2` | Industry baseline (Deb et al. 2002) |
| 2 | NSGA-III | `Nsga3` | Reference-direction; better at 3+ objectives (Deb & Jain 2014) |
| 3 | MOPSO | `Mopso` | Particle swarm + external archive (Coello & Lechuga 2002) |
| 4 | MOEA/D | `MoeaD` | Decomposition with Tchebycheff (Zhang & Li 2007) |
| 5 | MODE | `Mode` | Differential evolution + NDS truncation |
| 6 | MOGWO | `Mogwo` | Grey wolf optimizer (Mirjalili 2016) |
| 7 | MOWOA | `Mowoa` | Whale optimization with spiral attack |
| 8 | MOACO | `Moaco` | Ant colony — pheromone biases material choice |
| 9 | MOABC | `Moabc` | Artificial bee colony (employed/onlooker/scout phases) |
| 10 | MOAOA | `Moaoa` | Archimedes optimizer (Hashim 2021) |
| 11 | Hybrid: NSGA-II + Local Search | `HybridNsga2Ls` | Per-gen LS on rank-0 thicknesses |
| 12 | Hybrid: MOPSO + Lévy flight | `HybridMopsoLevy` | Lévy mutation escapes local optima |

See [`docs/ALGORITHMS.md`](docs/ALGORITHMS.md) for full per-algorithm notes and references.

---

## Tech stack

- **Backend**: PHP 8.0+ (tested on 8.3), MySQL (8.0 / 5.7+)
- **Frontend**: Vanilla HTML / CSS / JavaScript (no framework, no bundler), Chart.js v4
- **PDF**: TCPDF 6.7 (vendored, stripped to ~7 MB)
- **Architecture**: Single-page UI + REST-ish PHP endpoints + browser-driven chained-continuation runner (no cron, no workers)

---

## Quick start (Hostinger shared hosting)

1. Create a MySQL database in hPanel.
2. Upload the entire project to `public_html/` (or any subdirectory).
3. In phpMyAdmin, run `sql/schema.sql` to create the tables.
4. Copy `config/db.example.php` → `config/db.php` and fill in your DB credentials. (`db.php` is gitignored so your secrets stay local.)
5. Make `storage/` writable (`chmod 0775` if not already).
6. Open `https://your-domain.com/` in a browser.
7. Drop `samples/simple_box.obj` to test (baseline ~52,000 kg CO₂e, optimization drops it to ~26,000).

Full step-by-step: [`docs/DEPLOY_HOSTINGER.md`](docs/DEPLOY_HOSTINGER.md).

---

## Local development

PHP 8.x CLI is enough for everything except the UI:

```bash
# Generate sample models
php samples/generate_simple_box.php
php samples/generate_simple_box_gltf.php
php samples/generate_simple_ifc.php

# Smoke-test all 12 algorithms (no DB needed)
php -r '
require "lib/bootstrap.php";
$parsed = ObjParser::parseFile("samples/simple_box.obj");
$elements = []; foreach ($parsed["elements"] as $el) $elements[] = $el + ["element_id" => $el["idx"]];
foreach (["Nsga2","Nsga3","Mopso","MoeaD","Mode","Mogwo","Mowoa","Moaco","Moabc","Moaoa","HybridNsga2Ls","HybridMopsoLevy"] as $cls) {
    RngSeed::set(42);
    $r = (new $cls(40, 30, 5))->run(Problem::build("t", $elements));
    printf("%-18s  best=%.0f  pareto=%d\n", $r->algo_name, $r->best_carbon, $r->pareto_count);
}'

# Lint everything
find . -path ./lib/pdf/vendor -prune -o -name "*.php" -print | xargs -I{} php -l {}
```

Browser testing requires a real PHP+MySQL host; SQLite is not supported.

---

## Project structure

```
.
├── index.html                      Single-page UI (drag-drop + 7-step flow)
├── api/                            PHP endpoints (upload, parse, run, status, download, ...)
├── algorithms/                     12 optimization algorithm implementations
├── assets/{css,js}/                UI styles + JS (Chart.js, drag-drop, status poller)
├── config/                         DB credentials + app config
├── data/                           ICE database, material categories, building codes
├── lib/
│   ├── parsers/                    OBJ, glTF, IFC parsers
│   ├── geometry/                   Volume, area, bbox helpers
│   ├── carbon/                     ICE lookup + lifecycle calculation
│   ├── opt/                        Problem, Population, Archive, RngSeed (Lanczos gamma + Lévy)
│   ├── pdf/                        TCPDF report builder + vendored TCPDF
│   └── util/                       ChunkedRunner, JsonResponse, Logger, Uuid, Paths
├── samples/                        Sample models + generator scripts
├── sql/schema.sql                  MySQL schema
├── storage/                        Runtime: uploads, status JSON, results, logs
├── docs/                           Deploy, algorithms, dataflow, extending
└── instructions.md                 Original project specification
```

---

## How "12 algorithms in serial" works on shared hosting

Hostinger caps `max_execution_time` at 30–60 s. Twelve algorithms in one request would die. The runner uses a **chained-continuation** pattern:

- Each HTTP request runs ONE algorithm.
- After it finishes, `status.json` is updated with `next: true, next_idx: N+1`.
- The browser's `status_poller.js` notices the flag and fires `/api/continue_run.php?idx=N+1`.
- A `flock()` per-idx lock prevents double-fire if the browser dispatches early.
- The user sees continuous progress; the server sees 12 short requests.

`status.php` reads only the filesystem (`storage/jobs/{id}/status.json`) — never touches MySQL — so 1500 ms polling is cheap.

Full diagram: [`docs/DATAFLOW.md`](docs/DATAFLOW.md).

---

## Extending

- **Add a 13th algorithm**: subclass `BaseEvolutionary`, register in `AlgoRegistry::all()`. Step-by-step: [`docs/EXTENDING.md`](docs/EXTENDING.md).
- **Add a material**: append to `data/ice_database.json` and the relevant element-type list in `data/material_categories.json`.
- **Add a building element type**: update `data/material_categories.json`, `data/building_codes.json`, the parsers' `inferType()` rules, and the manual-mapping form's `TYPES`.
- **Add a lifecycle stage** (e.g. B-series use stages): extend `LifecycleCalc::computeJob()` and update the UI checkboxes.

---

## Limitations

- **IFC support is simplified** — parses `IfcExtrudedAreaSolid + IfcRectangleProfileDef` chains only. Anything more complex falls into the manual-mapping fallback UI where you provide volume/area by hand. Real production IFC import needs a dedicated SDK (out of scope for pure-PHP shared hosting).
- **glTF binary (`.glb`)** is not supported — only text `.gltf` with embedded or sibling `.bin` buffers.
- **Material constraints are bounds-only** in v1 (min/max thickness per type). The U-value field is in the schema but not enforced as a soft constraint yet — adding this is a one-method change in `Problem::evaluate()`.
- **No authentication.** The app is single-user by design; if multiple people share the URL, they'll see each other's projects. Add HTTP basic auth via `.htaccess` to restrict access (see `docs/DEPLOY_HOSTINGER.md` § 10).
- **Carbon factors are early-design estimates.** Based on ICE v3.0; verify against latest EPDs for production specification.

---

## Credits

- **ICE Database v3.0** — Hammond & Jones, University of Bath. https://circularecology.com/embodied-carbon-footprint-database.html
- **TCPDF** — Nicola Asuni. https://tcpdf.org/ (vendored under `lib/pdf/vendor/tcpdf/`)
- **Chart.js v4** — chartjs.org (vendored under `assets/js/vendor/chart.umd.min.js`)
- Algorithm references: Deb 2002 (NSGA-II), Deb & Jain 2014 (NSGA-III), Coello 2002 (MOPSO), Zhang & Li 2007 (MOEA/D), Mirjalili 2016 (MOGWO/MOWOA), Hashim 2021 (AOA), and recent LCA-optimization papers from Tushar 2023, Pan 2024, Aghamolaei 2024.

---

## License

Choose a license appropriate for your use — common options:
- **MIT** — most permissive; lets others reuse with attribution
- **Apache 2.0** — like MIT plus explicit patent grant
- **GPL-3.0** — copyleft (derived works must also be open-source)

If unspecified, default copyright applies (others can read but not legally fork). Add a `LICENSE` file before pushing if you want it open-source.
