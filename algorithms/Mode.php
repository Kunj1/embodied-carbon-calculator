<?php
declare(strict_types=1);

/**
 * MODE — Multi-Objective Differential Evolution (DE/rand/1/bin + NDS truncation).
 *
 *   V_i = X[r1] + F * (X[r2] - X[r3])    mutant
 *   U_i = binomial-crossover(X[i], V_i, CR)   trial (with one always-from-V index)
 *
 * Selection: combine P ∪ U → NDS + crowding → take N.
 */
class Mode extends BaseEvolutionary
{
    private float $F  = 0.5;
    private float $CR = 0.9;

    public function name(): string { return 'MODE'; }

    public function run(Problem $p, ?callable $tick = null): AlgoResult
    {
        $t0 = microtime(true);
        $convergence = [];

        $N   = $this->popSize;
        $dim = $p->dim();
        $pop = Population::random($p, $N);
        $pop->evaluate($p);

        for ($iter = 1; $iter <= $this->maxIter; $iter++) {
            $children = [];
            for ($i = 0; $i < $N; $i++) {
                // 3 distinct indices ≠ i
                $picks = [];
                $tries = 0;
                while (count($picks) < 3 && $tries++ < 50) {
                    $r = RngSeed::randInt(0, $N - 1);
                    if ($r !== $i && !in_array($r, $picks, true)) $picks[] = $r;
                }
                if (count($picks) < 3) continue;
                [$r1, $r2, $r3] = $picks;

                $V = [];
                for ($d = 0; $d < $dim; $d++) {
                    $V[$d] = $pop->solutions[$r1]->x[$d]
                        + $this->F * ($pop->solutions[$r2]->x[$d] - $pop->solutions[$r3]->x[$d]);
                }

                $U = $pop->solutions[$i]->x;
                $jrand = RngSeed::randInt(0, $dim - 1);
                for ($d = 0; $d < $dim; $d++) {
                    if ($d === $jrand || RngSeed::rand01() < $this->CR) {
                        $U[$d] = $V[$d];
                    }
                }
                $U = $p->repair($U);

                $child = new Solution($U);
                $child->objectives = $p->evaluate($U);
                $children[] = $child;
            }

            // Combine + NDS-truncate to N
            $R = array_merge($pop->solutions, $children);
            $fronts = Population::nonDominatedSort($R);
            $next = [];
            foreach ($fronts as $front) {
                Population::crowdingDistance($front);
                if (count($next) + count($front) <= $N) {
                    $next = array_merge($next, $front);
                } else {
                    usort($front, fn(Solution $a, Solution $b) => $b->crowding <=> $a->crowding);
                    $next = array_merge($next, array_slice($front, 0, $N - count($next)));
                    break;
                }
            }
            $pop->solutions = $next;

            $pareto = Population::extractPareto($pop->solutions);
            $convergence[] = $this->bestCarbon($pareto);
            $this->maybeTick($tick, $iter, $this->maxIter,
                array_map(fn(Solution $s) => $s->objectives, $pareto));
        }

        $finalPareto = Population::extractPareto($pop->solutions);
        return $this->frontToResult($this->name(), $finalPareto, $convergence, microtime(true) - $t0, $p);
    }
}
