<?php
declare(strict_types=1);

/**
 * Contract every optimisation algorithm implements.
 *
 * The $tick callable lets the master serial runner update /storage/jobs/{id}/status.json
 * with live progress while an algorithm is mid-iteration.
 *
 *     $tick(int $iter, int $maxIter, array $partialPareto): void
 *
 * partialPareto is [[carbon, cost], ...] — the algorithm's best non-dominated set so far.
 * Algorithms should call $tick every (max_iter / 50) iterations or so to keep status.json
 * updates cheap.
 */
interface AlgorithmInterface
{
    public function name(): string;

    public function run(Problem $p, ?callable $tick = null): AlgoResult;
}
