<?php
declare(strict_types=1);

/**
 * MOPSO — Coello & Lechuga 2002.
 *
 * Particle swarm with external Pareto archive. Each particle tracks pbest;
 * leader is chosen from the least-crowded part of the archive (Archive::pickLeader).
 *
 * Position/velocity update (constriction-style):
 *   v = w*v + c1*r1*(pbest - x) + c2*r2*(leader - x)
 *   x = x + v
 *
 * Hyperparams: w decays linearly 0.9 -> 0.4; c1 = c2 = 2.0.
 */
class Mopso extends BaseEvolutionary
{
    public function name(): string { return 'MOPSO'; }

    public function run(Problem $p, ?callable $tick = null): AlgoResult
    {
        $t0 = microtime(true);
        $convergence = [];

        $N   = $this->popSize;
        $dim = $p->dim();
        $arc = new Archive($N);

        // Init swarm
        $X = [];        // positions
        $V = array_fill(0, $N, array_fill(0, $dim, 0.0)); // velocities
        $pbest = [];    // personal-best Solutions

        for ($i = 0; $i < $N; $i++) {
            $x = $p->randomDecision();
            $X[$i] = $x;
            $sol = new Solution($x);
            $sol->objectives = $p->evaluate($x);
            $arc->add($sol);
            $pbest[$i] = $sol->clone1();
        }

        $w0 = 0.9; $w1 = 0.4;
        $c1 = 2.0; $c2 = 2.0;

        for ($iter = 1; $iter <= $this->maxIter; $iter++) {
            $w = $w0 - ($w0 - $w1) * ($iter / $this->maxIter);

            for ($i = 0; $i < $N; $i++) {
                $leader = $arc->pickLeader();
                $lx = $leader ? $leader->x : $X[$i];

                for ($d = 0; $d < $dim; $d++) {
                    $r1 = RngSeed::rand01();
                    $r2 = RngSeed::rand01();
                    $V[$i][$d] = $w * $V[$i][$d]
                        + $c1 * $r1 * ($pbest[$i]->x[$d] - $X[$i][$d])
                        + $c2 * $r2 * ($lx[$d]          - $X[$i][$d]);

                    // Velocity clamp at 20% of variable range
                    $vmax = 0.2 * ($p->hi($d) - $p->lo($d));
                    if ($V[$i][$d] >  $vmax) $V[$i][$d] =  $vmax;
                    if ($V[$i][$d] < -$vmax) $V[$i][$d] = -$vmax;

                    $X[$i][$d] += $V[$i][$d];
                }
                $X[$i] = $p->repair($X[$i]);

                $cur = new Solution($X[$i]);
                $cur->objectives = $p->evaluate($X[$i]);
                $arc->add($cur);

                // pbest update: replace if cur dominates; if mutually non-dominated, random
                if (Population::dominates($cur, $pbest[$i])) {
                    $pbest[$i] = $cur->clone1();
                } elseif (!Population::dominates($pbest[$i], $cur) && RngSeed::rand01() < 0.5) {
                    $pbest[$i] = $cur->clone1();
                }
            }

            // Hook for subclasses (e.g., HybridMopsoLevy adds Lévy-flight perturbation).
            $this->endOfIteration($X, $V, $pbest, $arc, $p, $iter);

            $convergence[] = $arc->bestCarbon();
            $this->maybeTick($tick, $iter, $this->maxIter, $arc->pareto());
        }

        return $this->archiveToResult($this->name(), $arc, $convergence, microtime(true) - $t0, $p);
    }

    /** Hook: subclasses may mutate $X (and $V/$pbest/archive) at the end of an iteration. */
    protected function endOfIteration(array &$X, array &$V, array &$pbest, Archive $arc, Problem $p, int $iter): void {}
}
