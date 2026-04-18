<?php
declare(strict_types=1);

/**
 * Hybrid: NSGA-II + per-generation Local Search on rank-0.
 *
 * After each NSGA-II generation, take the rank-0 (Pareto-optimal) solutions
 * and apply a small Gaussian perturbation to the *thickness* portion of the
 * decision vector (continuous variables only). If the perturbed candidate
 * dominates the original, it replaces the original in the population.
 *
 * Material indices are not perturbed by LS (they're discrete; a re-roll would
 * be no better than NSGA-II's regular SBX/PM and would risk discarding a
 * carefully-evolved choice). LS focuses on the continuous "tightening" axis.
 */
class HybridNsga2Ls extends Nsga2
{
    public function name(): string { return 'Hybrid-NSGA2-LS'; }

    private float $lsSigma = 0.05;   // step size as fraction of variable range
    private int   $lsTries = 2;      // attempts per rank-0 solution per generation

    protected function endOfGeneration(Population $pop, Problem $p, int $gen): void
    {
        $front0 = Population::extractPareto($pop->solutions);
        if (empty($front0)) return;

        // Decay step size as the run progresses (broader → finer search).
        $shrink = max(0.2, 1.0 - $gen / max(1, $this->maxIter));
        $sigma  = $this->lsSigma * $shrink;

        foreach ($front0 as $s) {
            for ($t = 0; $t < $this->lsTries; $t++) {
                $newX = $s->x;
                // Perturb only thickness vars (indices N .. 2N-1)
                for ($d = $p->numElements; $d < $p->dim(); $d++) {
                    $range = $p->hi($d) - $p->lo($d);
                    $newX[$d] += $sigma * $range * RngSeed::normal();
                }
                $newX = $p->repair($newX);
                $cand = new Solution($newX);
                $cand->objectives = $p->evaluate($newX);
                if (Population::dominates($cand, $s)) {
                    $s->x          = $cand->x;
                    $s->objectives = $cand->objectives;
                    break; // accept first improvement, move on
                }
            }
        }
    }
}
