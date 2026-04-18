<?php
declare(strict_types=1);

/**
 * Embodied-carbon multi-objective optimization problem.
 *
 * Decision vector layout (all floats; mixed-int handled by rounding on decode):
 *     x[0 .. N-1]   = material indices (continuous; round() to integer index in [0, |allowed_for_type| - 1])
 *     x[N .. 2N-1]  = thickness in mm   (continuous; clamped to [min_thickness[type], max_thickness[type]])
 *
 * Objectives (both minimised):
 *     f1 = total embodied carbon (kgCO2e), stages chosen at job creation (default A1-A5)
 *     f2 = total material cost (USD)
 *
 * Constraints: bounds-only (no soft penalty active in v1).
 *   Future: U-value constraint for envelope elements via thermal_k / thickness comparison
 *   to building_codes.json max_u_value_w_m2k. Add as a penalty term when enabled.
 */
class Problem
{
    public int $numElements;
    public array $elements = [];           // [{element_id, idx, type, volume_m3, area_m2}]
    public array $allowedMaterials = [];   // per-element list of material keys
    public array $thicknessBounds = [];    // per-element [minMm, maxMm]
    public array $defaultThickness = [];   // per-element default
    public array $stages = ['A1','A2','A3','A4','A5'];
    public int $distanceKm = 50;
    public float $wastePct = 0.05;
    public string $jobId = '';

    public static function build(
        string $jobId,
        array $elements,
        array $stages = ['A1','A2','A3','A4','A5'],
        int $distanceKm = 50,
        float $wastePct = 0.05
    ): self {
        $p = new self();
        $p->jobId       = $jobId;
        $p->elements    = array_values($elements);
        $p->numElements = count($p->elements);
        $p->stages      = $stages;
        $p->distanceKm  = $distanceKm;
        $p->wastePct    = $wastePct;

        foreach ($p->elements as $i => $el) {
            $type = $el['type'];
            $p->allowedMaterials[$i] = IceLookup::categoriesFor($type);
            if (empty($p->allowedMaterials[$i])) {
                $p->allowedMaterials[$i] = ['concrete_normal'];
            }
            $p->thicknessBounds[$i] = [
                IceLookup::minThickness($type),
                IceLookup::maxThickness($type),
            ];
            $p->defaultThickness[$i] = IceLookup::defaultThickness($type);
        }
        return $p;
    }

    public function dim(): int { return 2 * $this->numElements; }

    /** Lower bound for variable i. */
    public function lo(int $i): float
    {
        if ($i < $this->numElements) return 0.0;
        return (float)$this->thicknessBounds[$i - $this->numElements][0];
    }
    /** Upper bound for variable i. */
    public function hi(int $i): float
    {
        if ($i < $this->numElements) {
            return (float)(count($this->allowedMaterials[$i]) - 1);
        }
        return (float)$this->thicknessBounds[$i - $this->numElements][1];
    }

    public function randomDecision(): array
    {
        $x = [];
        for ($i = 0, $n = $this->dim(); $i < $n; $i++) {
            $x[] = RngSeed::uniform($this->lo($i), $this->hi($i));
        }
        return $x;
    }

    /** Clamp decision vector to bounds. Material index part allowed to be float; decode rounds. */
    public function repair(array $x): array
    {
        $n = $this->dim();
        for ($i = 0; $i < $n; $i++) {
            if ($x[$i] < $this->lo($i)) $x[$i] = $this->lo($i);
            if ($x[$i] > $this->hi($i)) $x[$i] = $this->hi($i);
        }
        return $x;
    }

    /** Decode decision vector to per-element {material_key, thickness_mm} map. */
    public function decodeAssignments(array $x): array
    {
        $out = [];
        $N = $this->numElements;
        foreach ($this->elements as $i => $el) {
            $matIdx = (int)round($x[$i]);
            $matIdx = max(0, min(count($this->allowedMaterials[$i]) - 1, $matIdx));
            $thk    = $x[$N + $i];
            $key    = $el['element_id'] ?? $el['idx'] ?? $i;
            $out[$key] = [
                'material_key' => $this->allowedMaterials[$i][$matIdx],
                'thickness_mm' => $thk,
            ];
        }
        return $out;
    }

    /**
     * Evaluate decision vector → objectives [carbon_kg, cost_usd].
     * No penalty for v1 (bounds enforce all hard constraints).
     */
    public function evaluate(array $x): array
    {
        $assignments = $this->decodeAssignments($x);
        $r = LifecycleCalc::computeJob($this->elements, $assignments, [
            'distance_km' => $this->distanceKm,
            'waste_pct'   => $this->wastePct,
            'stages'      => $this->stages,
        ]);
        return [(float)$r['total'], (float)$r['total_cost_usd']];
    }
}
