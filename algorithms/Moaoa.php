<?php
declare(strict_types=1);

/**
 * MOAOA — Multi-objective Archimedes Optimization Algorithm (Hashim 2021).
 *
 * Each "object" has position, density (den), volume (vol), and acceleration
 * (acc). A transfer factor TF = exp((iter-max)/max) increases over time and
 * gates the switch between exploration and exploitation:
 *
 *   TF <= 0.5  (collisions / exploration):
 *     den_i' = den_i + r*(den_best - den_i)
 *     vol_i' = vol_i + r*(vol_best - vol_i)
 *     acc    = (den_r + vol_r * acc_r) / (den_i' * vol_i')
 *     x'     = x + C1*r*acc_norm*df * (x_random - x)
 *
 *   TF > 0.5   (no collisions / exploitation):
 *     acc = (den_best + vol_best * acc_best) / (den_i' * vol_i')
 *     F = ±1; T = C3*TF clamped to [0,1]
 *     x' = x_best + F*C2*r*acc_norm*df * (T*x_best - x)
 *
 * df = exp((max-iter)/max) - iter/max. Hashim hyperparams C1=2, C2=6, C3=2.
 */
class Moaoa extends BaseEvolutionary
{
    public function name(): string { return 'MOAOA'; }

    public function run(Problem $p, ?callable $tick = null): AlgoResult
    {
        $t0 = microtime(true);
        $convergence = [];

        $N   = $this->popSize;
        $dim = $p->dim();
        $arc = new Archive($N);

        // Init
        $X = []; $den = []; $vol = []; $acc = [];
        for ($i = 0; $i < $N; $i++) {
            $X[$i]   = $p->randomDecision();
            $den[$i] = RngSeed::rand01();
            $vol[$i] = RngSeed::rand01();
            $acc[$i] = [];
            for ($d = 0; $d < $dim; $d++) {
                $acc[$i][$d] = $p->lo($d) + RngSeed::rand01() * ($p->hi($d) - $p->lo($d));
            }
            $sol = new Solution($X[$i]);
            $sol->objectives = $p->evaluate($X[$i]);
            $arc->add($sol);
        }

        $C1 = 2.0; $C2 = 6.0; $C3 = 2.0;
        $accLo = 0.1; $accHi = 0.9;

        for ($iter = 1; $iter <= $this->maxIter; $iter++) {
            $TF = min(1.0, exp(($iter - $this->maxIter) / $this->maxIter));
            $df = exp(($this->maxIter - $iter) / $this->maxIter) - ($iter / $this->maxIter);

            // Best object proxy = archive leader
            $best   = $arc->pickLeader();
            $bestX  = $best ? $best->x : $X[0];
            $denBest = 0.5;   // Hashim uses fitness-derived; we approximate
            $volBest = 0.5;

            for ($i = 0; $i < $N; $i++) {
                $r = RngSeed::rand01();
                $den[$i] = $den[$i] + $r * ($denBest - $den[$i]);
                $vol[$i] = $vol[$i] + $r * ($volBest - $vol[$i]);
            }

            // Per-object update
            $newAccAll = [];
            for ($i = 0; $i < $N; $i++) {
                $accNew = [];
                if ($TF <= 0.5) {
                    $mr = RngSeed::randInt(0, $N - 1);
                    for ($d = 0; $d < $dim; $d++) {
                        $denom = max(1e-9, $den[$i] * $vol[$i]);
                        $accNew[$d] = ($den[$mr] + $vol[$mr] * $acc[$mr][$d]) / $denom;
                    }
                } else {
                    for ($d = 0; $d < $dim; $d++) {
                        $denom = max(1e-9, $den[$i] * $vol[$i]);
                        $accNew[$d] = ($denBest + $volBest * $bestX[$d]) / $denom;
                    }
                }
                $newAccAll[$i] = $accNew;
            }
            // Normalize acc across population to [accLo, accHi]
            $aMin = INF; $aMax = -INF;
            foreach ($newAccAll as $a) foreach ($a as $v) {
                if ($v < $aMin) $aMin = $v;
                if ($v > $aMax) $aMax = $v;
            }
            $aRange = max($aMax - $aMin, 1e-9);

            for ($i = 0; $i < $N; $i++) {
                $newX = [];
                if ($TF <= 0.5) {
                    $mr = RngSeed::randInt(0, $N - 1);
                    for ($d = 0; $d < $dim; $d++) {
                        $aNorm = $accLo + ($newAccAll[$i][$d] - $aMin) / $aRange * ($accHi - $accLo);
                        $newX[$d] = $X[$i][$d] + $C1 * RngSeed::rand01() * $aNorm * $df
                            * ($X[$mr][$d] - $X[$i][$d]);
                    }
                } else {
                    $F = (2.0 * RngSeed::rand01() - 1.0) >= 0 ? 1.0 : -1.0;
                    $T = min(1.0, $C3 * $TF);
                    for ($d = 0; $d < $dim; $d++) {
                        $aNorm = $accLo + ($newAccAll[$i][$d] - $aMin) / $aRange * ($accHi - $accLo);
                        $newX[$d] = $bestX[$d] + $F * $C2 * RngSeed::rand01() * $aNorm * $df
                            * ($T * $bestX[$d] - $X[$i][$d]);
                    }
                }
                $X[$i]   = $p->repair($newX);
                $acc[$i] = $newAccAll[$i];
                $sol = new Solution($X[$i]);
                $sol->objectives = $p->evaluate($X[$i]);
                $arc->add($sol);
            }

            $convergence[] = $arc->bestCarbon();
            $this->maybeTick($tick, $iter, $this->maxIter, $arc->pareto());
        }
        return $this->archiveToResult($this->name(), $arc, $convergence, microtime(true) - $t0, $p);
    }
}
