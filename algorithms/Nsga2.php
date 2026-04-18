<?php
declare(strict_types=1);

/**
 * NSGA-II — Deb et al. 2002.
 *
 * Standard fast non-dominated sorting + crowding-distance selection over a
 * combined parent+offspring pool of size 2N.
 */
class Nsga2 extends BaseEvolutionary
{
    public function name(): string { return 'NSGA-II'; }

    public function run(Problem $p, ?callable $tick = null): AlgoResult
    {
        $t0 = microtime(true);
        $convergence = [];

        // Init
        $pop = Population::random($p, $this->popSize);
        $pop->evaluate($p);
        $fronts = Population::nonDominatedSort($pop->solutions);
        foreach ($fronts as $f) Population::crowdingDistance($f);

        for ($gen = 1; $gen <= $this->maxIter; $gen++) {
            // Offspring Q (size N)
            $Q = [];
            while (count($Q) < $this->popSize) {
                $a = Population::tournament($pop->solutions);
                $b = Population::tournament($pop->solutions);
                $cx = $this->crossover($a->x, $b->x, $p);
                $cx = $this->mutate($cx, $p);
                $cx = $p->repair($cx);
                $child = new Solution($cx);
                $child->objectives = $p->evaluate($cx);
                $Q[] = $child;
            }

            // Combine R = P ∪ Q (size 2N)
            $R = array_merge($pop->solutions, $Q);
            $fronts = Population::nonDominatedSort($R);

            // Truncate to N by front order, breaking ties on crowding desc.
            $next = [];
            foreach ($fronts as $front) {
                Population::crowdingDistance($front);
                if (count($next) + count($front) <= $this->popSize) {
                    $next = array_merge($next, $front);
                } else {
                    usort($front, fn(Solution $a, Solution $b) => $b->crowding <=> $a->crowding);
                    $need = $this->popSize - count($next);
                    $next = array_merge($next, array_slice($front, 0, $need));
                    break;
                }
            }
            $pop->solutions = $next;

            // Hook for subclasses (e.g., HybridNsga2Ls runs local search on rank-0).
            $this->endOfGeneration($pop, $p, $gen);

            $pareto = Population::extractPareto($pop->solutions);
            $convergence[] = $this->bestCarbon($pareto);

            $this->maybeTick($tick, $gen, $this->maxIter,
                array_map(fn(Solution $s) => $s->objectives, $pareto));
        }

        $finalPareto = Population::extractPareto($pop->solutions);
        return $this->frontToResult($this->name(), $finalPareto, $convergence, microtime(true) - $t0, $p);
    }

    /** Hook: subclasses may modify $pop in place after the generation step. */
    protected function endOfGeneration(Population $pop, Problem $p, int $gen): void {}
}
