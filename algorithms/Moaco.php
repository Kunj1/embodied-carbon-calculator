<?php
declare(strict_types=1);

/**
 * MOACO — Multi-objective Ant Colony Optimization.
 *
 * Pheromone matrix tau[element_i][material_idx] biases material selection.
 * Each ant builds a solution by roulette-selecting material per element from
 *   p(i,m) ∝ tau[i][m]^alpha * eta[i][m]^beta
 * where eta[i][m] is a low-carbon-per-mass heuristic. Thicknesses are
 * uniformly sampled within bounds (continuous variables).
 *
 * After each colony pass: evaporate all pheromone, then deposit on rank-0
 * (Pareto-optimal) ant trails proportional to their carbon advantage.
 */
class Moaco extends BaseEvolutionary
{
    public function name(): string { return 'MOACO'; }

    public function run(Problem $p, ?callable $tick = null): AlgoResult
    {
        $t0 = microtime(true);
        $convergence = [];

        $alpha = 1.0; $beta = 1.5; $rho = 0.1;
        $N    = $this->popSize;
        $arc  = new Archive($N);
        $Ne   = $p->numElements;

        // tau[i][m], eta[i][m]
        $tau = []; $eta = [];
        for ($i = 0; $i < $Ne; $i++) {
            $mats = $p->allowedMaterials[$i];
            $tau[$i] = array_fill(0, count($mats), 1.0);
            $eta[$i] = [];
            foreach ($mats as $m => $key) {
                $mat = IceLookup::material($key);
                $eta[$i][$m] = 1.0 / (1.0 + $mat['ec_a1_a3_per_kg'] * $mat['density_kg_m3'] / 1000.0);
            }
        }

        for ($iter = 1; $iter <= $this->maxIter; $iter++) {
            $ants = [];
            for ($a = 0; $a < $N; $a++) {
                $x = array_fill(0, $p->dim(), 0.0);
                for ($i = 0; $i < $Ne; $i++) {
                    $mats = $p->allowedMaterials[$i];
                    // Roulette by tau^alpha * eta^beta
                    $weights = []; $sum = 0.0;
                    foreach ($mats as $m => $_) {
                        $w = pow($tau[$i][$m], $alpha) * pow($eta[$i][$m], $beta);
                        $weights[$m] = $w;
                        $sum += $w;
                    }
                    if ($sum <= 0) {
                        $chosen = RngSeed::randInt(0, count($mats) - 1);
                    } else {
                        $r = RngSeed::rand01() * $sum;
                        $cum = 0.0; $chosen = 0;
                        foreach ($weights as $m => $w) {
                            $cum += $w;
                            if ($r <= $cum) { $chosen = $m; break; }
                        }
                    }
                    $x[$i] = (float)$chosen;
                    // Thickness: uniform sample within bounds
                    $idx = $Ne + $i;
                    $x[$idx] = RngSeed::uniform($p->lo($idx), $p->hi($idx));
                }
                $sol = new Solution($x);
                $sol->objectives = $p->evaluate($x);
                $ants[] = $sol;
                $arc->add($sol);
            }

            // Evaporation
            for ($i = 0; $i < $Ne; $i++) {
                foreach ($tau[$i] as $m => $v) {
                    $tau[$i][$m] = max(0.001, $v * (1.0 - $rho));
                }
            }
            // Deposit on rank-0 ants
            $fronts = Population::nonDominatedSort($ants);
            $front0 = $fronts[0] ?? [];
            $bestC = INF;
            foreach ($front0 as $s) if ($s->objectives[0] < $bestC) $bestC = $s->objectives[0];
            $bestC = max(1.0, $bestC);
            foreach ($front0 as $s) {
                $delta = 1.0 / (1.0 + $s->objectives[0] / $bestC);
                for ($i = 0; $i < $Ne; $i++) {
                    $m = (int)round($s->x[$i]);
                    $m = max(0, min(count($p->allowedMaterials[$i]) - 1, $m));
                    $tau[$i][$m] += $delta;
                }
            }

            $convergence[] = $arc->bestCarbon();
            $this->maybeTick($tick, $iter, $this->maxIter, $arc->pareto());
        }
        return $this->archiveToResult($this->name(), $arc, $convergence, microtime(true) - $t0, $p);
    }
}
