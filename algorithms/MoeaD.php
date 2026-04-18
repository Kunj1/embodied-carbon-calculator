<?php
declare(strict_types=1);

/**
 * MOEA/D — Zhang & Li 2007.
 *
 * Decomposes the problem into N scalar subproblems via uniformly-spaced
 * weight vectors on the simplex. Each subproblem maintains one solution;
 * neighborhood B(i) holds the T closest weight vectors. Tchebycheff
 * decomposition is used:
 *
 *   g_te(x | w, z*) = max_k ( w_k * |f_k(x) - z*_k| )
 *
 * Per generation, for each subproblem i: pick two parents from B(i),
 * crossover+mutate to produce y, then for each j in B(i): if g(y|w_j) <
 * g(x_j|w_j), replace x_j with y.
 */
class MoeaD extends BaseEvolutionary
{
    public function name(): string { return 'MOEA/D'; }

    public function run(Problem $p, ?callable $tick = null): AlgoResult
    {
        $t0 = microtime(true);
        $convergence = [];

        $N = $this->popSize;
        $T = max(2, (int)round($N * 0.20)); // neighborhood size ~20% of pop
        $weights   = $this->uniformWeights2D($N);
        $neighbors = $this->buildNeighbors($weights, $T);

        // Initial population
        $X = [];
        for ($i = 0; $i < $N; $i++) {
            $sol = new Solution($p->randomDecision());
            $sol->objectives = $p->evaluate($sol->x);
            $X[$i] = $sol;
        }
        $z = $this->idealPoint($X);
        $arc = new Archive($N);
        foreach ($X as $s) $arc->add($s);

        for ($iter = 1; $iter <= $this->maxIter; $iter++) {
            for ($i = 0; $i < $N; $i++) {
                // Two random parents from B(i)
                $nb = $neighbors[$i];
                $a  = $X[$nb[RngSeed::randInt(0, count($nb) - 1)]];
                $b  = $X[$nb[RngSeed::randInt(0, count($nb) - 1)]];

                $cx = $this->crossover($a->x, $b->x, $p);
                $cx = $this->mutate($cx, $p);
                $cx = $p->repair($cx);
                $y = new Solution($cx);
                $y->objectives = $p->evaluate($cx);

                // Update z*
                if ($y->objectives[0] < $z[0]) $z[0] = $y->objectives[0];
                if ($y->objectives[1] < $z[1]) $z[1] = $y->objectives[1];

                // Replace neighbors that y improves on (cap to ~2 to avoid mass replacement)
                $replaced = 0;
                shuffle($nb);
                foreach ($nb as $j) {
                    if ($replaced >= 2) break;
                    if ($this->tchebycheff($y, $weights[$j], $z) <
                        $this->tchebycheff($X[$j], $weights[$j], $z)) {
                        $X[$j] = $y->clone1();
                        $replaced++;
                    }
                }
                $arc->add($y);
            }

            $convergence[] = $arc->bestCarbon();
            $this->maybeTick($tick, $iter, $this->maxIter, $arc->pareto());
        }

        return $this->archiveToResult($this->name(), $arc, $convergence, microtime(true) - $t0, $p);
    }

    /** Uniform weight vectors on the 2-objective simplex. */
    private function uniformWeights2D(int $N): array
    {
        $out = [];
        for ($i = 0; $i < $N; $i++) {
            $w1 = $N === 1 ? 0.5 : $i / ($N - 1);
            $out[] = [max(1e-6, $w1), max(1e-6, 1.0 - $w1)];
        }
        return $out;
    }

    /** For each weight vector, indices of T closest weight vectors (Euclidean). */
    private function buildNeighbors(array $weights, int $T): array
    {
        $n = count($weights);
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $d = [];
            for ($j = 0; $j < $n; $j++) {
                $dx = $weights[$i][0] - $weights[$j][0];
                $dy = $weights[$i][1] - $weights[$j][1];
                $d[$j] = $dx * $dx + $dy * $dy;
            }
            asort($d);
            $out[$i] = array_slice(array_keys($d), 0, $T);
        }
        return $out;
    }

    private function idealPoint(array $X): array
    {
        $z = [INF, INF];
        foreach ($X as $s) {
            if ($s->objectives[0] < $z[0]) $z[0] = $s->objectives[0];
            if ($s->objectives[1] < $z[1]) $z[1] = $s->objectives[1];
        }
        return $z;
    }

    /** Tchebycheff decomposition value. */
    private function tchebycheff(Solution $s, array $w, array $z): float
    {
        $g0 = $w[0] * abs($s->objectives[0] - $z[0]);
        $g1 = $w[1] * abs($s->objectives[1] - $z[1]);
        return max($g0, $g1);
    }
}
