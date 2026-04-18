<?php
declare(strict_types=1);

/**
 * MOWOA — Multi-objective Whale Optimization Algorithm (Mirjalili 2016).
 *
 * Two phases per whale per iteration, chosen by coin flip p:
 *   p < 0.5  →  shrinking encircling / random search
 *               if |A| < 1: X' = L - A * |C*L - X|        (encircle the leader L)
 *               else:       X' = X_r - A * |C*X_r - X|    (random search whale)
 *   p >= 0.5 →  spiral attack
 *               D' = |L - X|
 *               X' = D' * exp(b*l) * cos(2 pi l) + L,   l ~ U(-1,1), b=1
 *
 * `a` linearly decays 2 -> 0; A = 2 a r1 - a; C = 2 r2.
 */
class Mowoa extends BaseEvolutionary
{
    public function name(): string { return 'MOWOA'; }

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

        $b = 1.0;
        for ($iter = 1; $iter <= $this->maxIter; $iter++) {
            $a = 2.0 - 2.0 * ($iter / $this->maxIter);

            for ($i = 0; $i < $N; $i++) {
                $leader = $arc->pickLeader();
                $lx = $leader ? $leader->x : $X[$i];

                $coin = RngSeed::rand01();
                $l = 2.0 * RngSeed::rand01() - 1.0;
                $newX = [];

                if ($coin < 0.5) {
                    $A = 2.0 * $a * RngSeed::rand01() - $a;
                    $C = 2.0 * RngSeed::rand01();
                    if (abs($A) < 1.0) {
                        for ($d = 0; $d < $dim; $d++) {
                            $D = abs($C * $lx[$d] - $X[$i][$d]);
                            $newX[$d] = $lx[$d] - $A * $D;
                        }
                    } else {
                        $r = RngSeed::randInt(0, $N - 1);
                        $rx = $X[$r];
                        for ($d = 0; $d < $dim; $d++) {
                            $D = abs($C * $rx[$d] - $X[$i][$d]);
                            $newX[$d] = $rx[$d] - $A * $D;
                        }
                    }
                } else {
                    for ($d = 0; $d < $dim; $d++) {
                        $D = abs($lx[$d] - $X[$i][$d]);
                        $newX[$d] = $D * exp($b * $l) * cos(2.0 * M_PI * $l) + $lx[$d];
                    }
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
