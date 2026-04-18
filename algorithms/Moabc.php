<?php
declare(strict_types=1);

/**
 * MOABC — Multi-objective Artificial Bee Colony.
 *
 * Three bee phases per iteration:
 *   - Employed (N): each food source perturbs one variable using a partner;
 *     replace if dominates (or with 0.5 prob if non-dominated).
 *   - Onlooker (N): rank-fitness-weighted roulette picks a source; perturbs.
 *   - Scout: any source whose `trials` counter exceeds the limit is reset
 *     to a random feasible point.
 */
class Moabc extends BaseEvolutionary
{
    public function name(): string { return 'MOABC'; }

    /** @var Solution[] */
    private array $sources = [];
    /** @var int[] */
    private array $trials = [];
    private Archive $arc;
    private Problem $p;

    public function run(Problem $p, ?callable $tick = null): AlgoResult
    {
        $t0 = microtime(true);
        $convergence = [];

        $this->p     = $p;
        $N           = $this->popSize;
        $limit       = max(5, (int)($p->dim() * 2));
        $this->arc   = new Archive($N);
        $this->trials = array_fill(0, $N, 0);

        for ($i = 0; $i < $N; $i++) {
            $sol = new Solution($p->randomDecision());
            $sol->objectives = $p->evaluate($sol->x);
            $this->sources[$i] = $sol;
            $this->arc->add($sol);
        }

        for ($iter = 1; $iter <= $this->maxIter; $iter++) {
            // Employed phase
            for ($i = 0; $i < $N; $i++) {
                $this->tryReplace($i, $this->perturb($i));
            }
            // Onlooker phase: rank-fitness roulette
            Population::nonDominatedSort($this->sources);
            $fitness = [];
            foreach ($this->sources as $i => $s) $fitness[$i] = 1.0 / (1.0 + $s->rank);
            $sumF = array_sum($fitness);
            for ($k = 0; $k < $N; $k++) {
                $r = RngSeed::rand01() * $sumF;
                $cum = 0.0; $chosen = 0;
                foreach ($fitness as $i => $f) {
                    $cum += $f;
                    if ($r <= $cum) { $chosen = $i; break; }
                }
                $this->tryReplace($chosen, $this->perturb($chosen));
            }
            // Scout phase: reset stagnant sources
            for ($i = 0; $i < $N; $i++) {
                if ($this->trials[$i] >= $limit) {
                    $sol = new Solution($p->randomDecision());
                    $sol->objectives = $p->evaluate($sol->x);
                    $this->sources[$i] = $sol;
                    $this->arc->add($sol);
                    $this->trials[$i] = 0;
                }
            }
            $convergence[] = $this->arc->bestCarbon();
            $this->maybeTick($tick, $iter, $this->maxIter, $this->arc->pareto());
        }
        return $this->archiveToResult($this->name(), $this->arc, $convergence, microtime(true) - $t0, $p);
    }

    private function perturb(int $i): Solution
    {
        $N = $this->popSize;
        $r = $i;
        while ($r === $i && $N > 1) $r = RngSeed::randInt(0, $N - 1);
        $k = RngSeed::randInt(0, $this->p->dim() - 1);
        $newX = $this->sources[$i]->x;
        $phi = RngSeed::uniform(-1.0, 1.0);
        $newX[$k] = $newX[$k] + $phi * ($newX[$k] - $this->sources[$r]->x[$k]);
        $newX = $this->p->repair($newX);
        $sol = new Solution($newX);
        $sol->objectives = $this->p->evaluate($newX);
        return $sol;
    }

    private function tryReplace(int $i, Solution $cand): void
    {
        $cur = $this->sources[$i];
        if (Population::dominates($cand, $cur)) {
            $this->sources[$i] = $cand;
            $this->trials[$i] = 0;
        } elseif (!Population::dominates($cur, $cand) && RngSeed::rand01() < 0.5) {
            $this->sources[$i] = $cand;
            $this->trials[$i] = 0;
        } else {
            $this->trials[$i]++;
        }
        $this->arc->add($cand);
    }
}
