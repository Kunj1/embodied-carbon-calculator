<?php
declare(strict_types=1);

/**
 * Generic stub used by algorithm classes that haven't been fully implemented yet.
 *
 * Performs a population-bounded random search with light archive pruning so the
 * end-to-end pipeline (runner, status updates, charts, PDF) can be tested
 * before each algorithm body is written.
 *
 * Subclasses override only name() until their real implementation lands;
 * once the real run() is written the subclass stops extending this stub.
 */
abstract class RandomSearchStub extends BaseEvolutionary
{
    public function run(Problem $p, ?callable $tick = null): AlgoResult
    {
        $t0  = microtime(true);
        $arc = new Archive($this->popSize);
        $convergence = [];
        $best = INF;

        // ~ population × (maxIter/2) evaluations, capped — far cheaper than a real algo
        $totalEvals = max(50, (int)($this->popSize * max(2, $this->maxIter / 4)));
        $tickInterval = max(1, (int)($totalEvals / 50));

        for ($i = 0; $i < $totalEvals; $i++) {
            $x = $p->randomDecision();
            $sol = new Solution($x);
            $sol->objectives = $p->evaluate($x);
            $arc->add($sol);
            if ($sol->objectives[0] < $best) $best = $sol->objectives[0];

            if ($i % $tickInterval === 0 || $i === $totalEvals - 1) {
                $convergence[] = $best;
                $iter = (int)floor($i / $tickInterval) + 1;
                $maxI = (int)ceil($totalEvals / $tickInterval);
                $this->maybeTick($tick, $iter, $maxI, $arc->pareto());
            }
        }
        return $this->archiveToResult($this->name(), $arc, $convergence, microtime(true) - $t0, $p);
    }
}
