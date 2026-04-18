<?php
declare(strict_types=1);

/**
 * EN 15978 stages A1-A5 carbon roll-up.
 *
 *   mass_kg = volume_m3 * density (or area_m2 * thickness/1000 * density for sheet-like)
 *   A1-A3   = mass_kg * ec_a1_a3_per_kg
 *   A1, A2, A3 split as 40/5/55 of A1-A3 for the per-stage breakdown
 *   A4      = mass_kg * transport_distance_km * 0.00010 kgCO2e/kg/km
 *   A5      = (A1-A3) * waste_pct
 *
 * computeElement() returns the full per-stage + total breakdown for one element.
 * computeJob() rolls all elements + assignments into totals + by-stage + by-material.
 */
class LifecycleCalc
{
    /**
     * One element's carbon breakdown.
     *
     * @param array $element  ['type','volume_m3','area_m2', ...]
     * @param array $assignment  ['material_key','thickness_mm']
     * @param int   $distanceKm  A2 site-transport distance
     * @param float $wastePct    A5 install waste (fraction of A1-A3)
     * @return array { mass_kg, A1_A3, A1, A2, A3, A4, A5, total }
     */
    public static function computeElement(
        array $element,
        array $assignment,
        int $distanceKm = 50,
        float $wastePct = 0.05
    ): array {
        $mat  = IceLookup::material($assignment['material_key']);
        $meta = IceLookup::meta();

        $density = (float)$mat['density_kg_m3'];

        // Volume estimate: prefer parser-derived volume_m3.
        // For sheet-like elements (window, door, ceiling) parser volume may be
        // unreliable (very thin or open shells), so back-compute from area * thickness.
        $vol = (float)$element['volume_m3'];
        $area = (float)$element['area_m2'];
        $thicknessMm = (float)($assignment['thickness_mm'] ?? IceLookup::defaultThickness($element['type']));

        if ($vol < 1e-9 && $area > 0) {
            $vol = $area * ($thicknessMm / 1000.0);
        }

        $mass = $vol * $density;
        $a1a3 = $mass * (float)$mat['ec_a1_a3_per_kg'];

        $a1 = $a1a3 * $meta['a1_share'];
        $a2 = $a1a3 * $meta['a2_share'];
        $a3 = $a1a3 * $meta['a3_share'];
        $a4 = $mass * $distanceKm * $meta['a4_kgCO2e_per_kg_km'];
        $a5 = $a1a3 * $wastePct;

        return [
            'mass_kg'  => $mass,
            'volume_m3' => $vol,
            'A1_A3'    => $a1a3,
            'A1'       => $a1,
            'A2'       => $a2,
            'A3'       => $a3,
            'A4'       => $a4,
            'A5'       => $a5,
            'total'    => $a1 + $a2 + $a3 + $a4 + $a5,
            'cost_usd' => $vol * (float)$mat['cost_usd_per_m3'],
            'material' => $assignment['material_key'],
        ];
    }

    /**
     * Job-level roll-up across all elements + their current assignments.
     *
     * @param array $elements    array of element rows
     * @param array $assignments map: element_id (or idx) => {material_key, thickness_mm}
     * @param array $opts        {distance_km, waste_pct, stages: ['A1','A2',...]}
     * @return array { total, by_stage, by_material, by_element[], total_cost_usd }
     */
    public static function computeJob(array $elements, array $assignments, array $opts = []): array
    {
        $distance = (int)($opts['distance_km'] ?? 50);
        $waste    = (float)($opts['waste_pct']  ?? 0.05);
        $stages   = $opts['stages'] ?? ['A1', 'A2', 'A3', 'A4', 'A5'];

        $byStage    = ['A1' => 0, 'A2' => 0, 'A3' => 0, 'A4' => 0, 'A5' => 0];
        $byMaterial = [];
        $byElement  = [];
        $totalCost  = 0.0;

        foreach ($elements as $el) {
            $key = $el['element_id'] ?? $el['idx'] ?? null;
            if ($key === null || !isset($assignments[$key])) continue;
            $a   = $assignments[$key];
            $bd  = self::computeElement($el, $a, $distance, $waste);
            foreach (['A1','A2','A3','A4','A5'] as $s) {
                $byStage[$s] += $bd[$s];
            }
            $matKey = $a['material_key'];
            $byMaterial[$matKey] = ($byMaterial[$matKey] ?? 0) + $bd['total'];
            $totalCost += $bd['cost_usd'];
            $byElement[] = ['element' => $el, 'breakdown' => $bd];
        }

        // Sum only stages the user opted into
        $total = 0.0;
        foreach ($stages as $s) $total += $byStage[$s] ?? 0;

        return [
            'total'          => round($total, 3),
            'total_cost_usd' => round($totalCost, 2),
            'by_stage'       => array_map(fn($v) => round($v, 3), $byStage),
            'by_material'    => array_map(fn($v) => round($v, 3), $byMaterial),
            'by_element'     => $byElement,
            'stages_used'    => $stages,
            'distance_km'    => $distance,
            'waste_pct'      => $waste,
        ];
    }
}
