<?php
declare(strict_types=1);

/**
 * MOGWO — Mirjalili et al. 2016.
 *
 * Multi-objective Grey Wolf Optimizer. Three leader wolves (alpha, beta, delta)
 * are sampled from the external archive (least-crowded picks). Each follower
 * wolf's new position is the average of three guesses, one per leader:
 *
 *   A_k = 2 a r1 - a,   C_k = 2 r2
 *   D_k = |C_k * L_k - X|
 *   X_k' = L_k - A_k * D_k
 *   X_new = (X_1' + X_2' + X_3') / 3
 *
 * Coefficient `a` decays linearly 2 -> 0 across iterations.
 */
class Mogwo extends BaseEvolutionary
{
    public function name(): string { return 'MOGWO'; }

    public function run(Problem $p, ?callable $tick = null): AlgoResult
    {
        $t0 = microtime(true);
        $convergence = [];

        $N   = $this->popSize;
        $dim = $p->dim();
        $arc = new Archive($N);

        $X = [];
        for ($i = 0; $i < $N; $i++) {
            $sol = new Solution($p->randomDecision());
            $sol->objectives = $p->evaluate($sol->x);
            $arc->add($sol);
            $X[$i] = $sol->x;
        }

        for ($iter = 1; $iter <= $this->maxIter; $iter++) {
            $a = 2.0 - 2.0 * ($iter / $this->maxIter);

            for ($i = 0; $i < $N; $i++) {
                $alpha = $arc->pickLeader();
                $beta  = $arc->pickLeader();
                $delta = $arc->pickLeader();
                $leaders = array_values(array_filter([$alpha, $beta, $delta]));
                if (empty($leaders)) continue;

                $newX = [];
                for ($d = 0; $d < $dim; $d++) {
                    $sum = 0.0;
                    foreach ($leaders as $L) {
                        $A = 2.0 * $a * RngSeed::rand01() - $a;
                        $C = 2.0 * RngSeed::rand01();
                        $D = abs($C * $L->x[$d] - $X[$i][$d]);
                        $sum += $L->x[$d] - $A * $D;
                    }
                    $newX[$d] = $sum / count($leaders);
                }
                $newX = $p->repair($newX);
                $X[$i] = $newX;

                $cur = new Solution($newX);
                $cur->objectives = $p->evaluate($newX);
                $arc->add($cur);
            }

            $convergence[] = $arc->bestCarbon();
            $this->maybeTick($tick, $iter, $this->maxIter, $arc->pareto());
        }

        return $this->archiveToResult($this->name(), $arc, $convergence, microtime(true) - $t0, $p);
    }
}
