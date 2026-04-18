# Extending the Codebase

## Add a 13th optimization algorithm

1. Create `algorithms/MyNewAlgo.php`:

   ```php
   <?php
   declare(strict_types=1);

   class MyNewAlgo extends BaseEvolutionary
   {
       public function name(): string { return 'My-New-Algo'; }

       public function run(Problem $p, ?callable $tick = null): AlgoResult
       {
           $t0 = microtime(true);
           $convergence = [];
           $arc = new Archive($this->popSize);

           // Init
           for ($i = 0; $i < $this->popSize; $i++) {
               $sol = new Solution($p->randomDecision());
               $sol->objectives = $p->evaluate($sol->x);
               $arc->add($sol);
           }

           // Main loop
           for ($iter = 1; $iter <= $this->maxIter; $iter++) {
               // ... your algorithm logic here ...
               // Every iteration, periodically:
               $convergence[] = $arc->bestCarbon();
               $this->maybeTick($tick, $iter, $this->maxIter, $arc->pareto());
           }

           return $this->archiveToResult($this->name(), $arc, $convergence,
               microtime(true) - $t0, $p);
       }
   }
   ```

2. Register it in `algorithms/AlgoRegistry.php` by adding a new entry to
   `all()`:

   ```php
   13 => ['class' => 'MyNewAlgo', 'name' => 'My-New-Algo'],
   ```

3. Update `index.html`'s step rail (cosmetic only — the runner already
   iterates over the registry and the live UI list adapts automatically).

4. Update `assets/js/app.js`'s `ALGO_LIST` constant (the static list shown
   in the live status panel before the run starts).

That's it — the runner's chained-continuation loop, the status poller, the
results endpoint, the PDF report, and the CSV/JSON downloads all pick up the
new algorithm without further changes.

## Add a material to the ICE database

Edit `data/ice_database.json` — add a new entry following the existing
schema:

```json
"my_material_key": {
    "name": "Human-readable name",
    "category": "concrete|steel|masonry|timber|insulation|glass|metal|board|roofing|door",
    "density_kg_m3": 2400,
    "cost_usd_per_m3": 120,
    "ec_a1_a3_per_kg": 0.142,
    "u_value_w_m2k": 1.65
}
```

Then add `"my_material_key"` to the appropriate element-type list in
`data/material_categories.json`:

```json
"wall": [
    "brick_clay_perforated",
    ...
    "my_material_key"
]
```

The carbon engine and all 12 algorithms will see it on the next request
(no caching to bust).

## Add a new building element type

1. Add the type to the lists in `data/material_categories.json`:
   - Under `"categories"`: e.g. `"foundation": ["concrete_high_strength", ...]`
   - Under `"default_thickness_mm"`: e.g. `"foundation": 400`
2. Add bounds in `data/building_codes.json`:
   - `min_thickness_mm`, `max_thickness_mm`, `max_u_value_w_m2k`
3. Add the type to the inferType() rules in each parser
   (`lib/parsers/{Obj,Gltf,Ifc}Parser.php`):
   ```php
   'foundation' => ['foundation', 'footing'],
   ```
4. Add the type to the manual-mapping form's `TYPES` array in
   `assets/js/app.js` (function `renderUnmappedForm`).

## Add a new lifecycle stage (e.g. B1-B5 use stage)

Currently A1-A5 only. To add B-series stages:

1. Extend `LifecycleCalc::computeJob()` to compute the new stages and add
   them to `by_stage`.
2. Update `data/ice_database.json` to include the new factors.
3. Update `index.html`'s lifecycle stages checkboxes.
4. Update `data/_meta.stage_split` and the comment in `LifecycleCalc.php`.

## Replace the static "stage split" with real per-stage data

The current implementation splits A1-A3 as 40/5/55 of a single `ec_a1_a3_per_kg`
factor. To support real per-stage EPDs:

1. Change the JSON schema:
   ```json
   "ec_per_kg": { "A1": 0.057, "A2": 0.007, "A3": 0.078, "A4_per_km": 0.0001, "A5_waste_pct": 0.05 }
   ```
2. Update `LifecycleCalc::computeElement()` to read per-stage factors directly
   instead of multiplying by share constants.
3. Bump the `_meta.version` field in `ice_database.json` so future readers
   know the schema changed.

## Adjust optimization defaults

`config/app.php` → `opt_defaults`:

```php
'opt_defaults' => [
    'population_size' => 80,
    'max_iterations'  => 150,
    'tick_every'      => 5,
    'seed'            => null,
],
```

These are the defaults used when the user doesn't override them in the
optimization-setup form. Lower them on slower hosts; raise them for
better-quality Pareto fronts (at the cost of runtime).

## Add an authentication layer

The app deliberately ships without auth (single-user). To add it:

1. Add a sessions table; create `lib/Auth.php` for login/logout.
2. Add login/register endpoints under `api/`.
3. Add a `require Auth::user()` line to the top of each `api/*.php`.
4. Optionally, add a `user_id` column to `jobs` and filter queries by it.

For HTTP basic auth (simplest), see `docs/DEPLOY_HOSTINGER.md` § 10.
