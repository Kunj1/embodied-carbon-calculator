<?php
declare(strict_types=1);

/**
 * Shared genetic-operator helpers used by NSGA-II/III, MODE, and the hybrids.
 *
 * All variables are treated as continuous (floats) for SBX / polynomial mutation;
 * Problem::decodeAssignments() rounds the material-index portion at evaluation time.
 */
abstract class BaseEvolutionary implements AlgorithmInterface
{
    protected int $popSize  = 80;
    protected int $maxIter  = 150;
    protected int $tickEvery = 5;

    public function __construct(int $popSize = 80, int $maxIter = 150, int $tickEvery = 5)
    {
        $this->popSize   = $popSize;
        $this->maxIter   = $maxIter;
        $this->tickEvery = max(1, $tickEvery);
    }

    // ------------------------------------------------------------------ SBX
    /** Simulated binary crossover — return [c1, c2] for a single variable pair. */
    protected function sbx(float $p1, float $p2, float $lo, float $hi, float $eta = 20.0): array
    {
        if (abs($p1 - $p2) < 1e-12) return [$p1, $p2];
        if ($p1 > $p2) [$p1, $p2] = [$p2, $p1];
        $u = RngSeed::rand01();
        $beta = (2.0 * $u <= 1.0)
            ? pow(2.0 * $u, 1.0 / ($eta + 1))
            : pow(1.0 / (2.0 * (1.0 - $u)), 1.0 / ($eta + 1));
        $c1 = 0.5 * (($p1 + $p2) - $beta * ($p2 - $p1));
        $c2 = 0.5 * (($p1 + $p2) + $beta * ($p2 - $p1));
        $c1 = max($lo, min($hi, $c1));
        $c2 = max($lo, min($hi, $c2));
        return [$c1, $c2];
    }

    /** SBX across the whole vector → return one child (random of the pair). */
    protected function crossover(array $a, array $b, Problem $p, float $pc = 0.9): array
    {
        if (RngSeed::rand01() > $pc) return $a;
        $child = $a;
        $n = $p->dim();
        for ($i = 0; $i < $n; $i++) {
            [$c1, $c2] = $this->sbx($a[$i], $b[$i], $p->lo($i), $p->hi($i));
            $child[$i] = RngSeed::rand01() < 0.5 ? $c1 : $c2;
        }
        return $child;
    }

    // -------------------------------------------------------- Polynomial mut.
    protected function polyMutate(float $x, float $lo, float $hi, float $eta = 20.0): float
    {
        $delta1 = ($x - $lo) / max(1e-12, $hi - $lo);
        $delta2 = ($hi - $x) / max(1e-12, $hi - $lo);
        $u = RngSeed::rand01();
        $mp = 1.0 / ($eta + 1.0);
        if ($u <= 0.5) {
            $val = 2.0 * $u + (1.0 - 2.0 * $u) * pow(1.0 - $delta1, $eta + 1.0);
            $delta = pow($val, $mp) - 1.0;
        } else {
            $val = 2.0 * (1.0 - $u) + 2.0 * ($u - 0.5) * pow(1.0 - $delta2, $eta + 1.0);
            $delta = 1.0 - pow($val, $mp);
        }
        $x += $delta * ($hi - $lo);
        return max($lo, min($hi, $x));
    }

    protected function mutate(array $x, Problem $p, ?float $pm = null): array
    {
        $pm = $pm ?? (1.0 / max(1, $p->dim()));
        $n = $p->dim();
        for ($i = 0; $i < $n; $i++) {
            if (RngSeed::rand01() < $pm) {
                $x[$i] = $this->polyMutate($x[$i], $p->lo($i), $p->hi($i));
            }
        }
        return $x;
    }

    // --------------------------------------------------------------- helpers
    protected function bestCarbon(array $sols): float
    {
        $b = INF;
        foreach ($sols as $s) if ($s->objectives[0] < $b) $b = $s->objectives[0];
        return $b;
    }

    /** 2D hypervolume given a reference point [refC, refCost]. */
    protected function hypervolume2D(array $pareto, array $ref): float
    {
        if (empty($pareto)) return 0.0;
        $pts = $pareto;
        usort($pts, fn($a, $b) => $a[0] <=> $b[0]);
        $hv = 0.0;
        $prevY = $ref[1];
        foreach ($pts as [$x, $y]) {
            if ($x >= $ref[0] || $y >= $prevY) continue;
            $hv += ($ref[0] - $x) * ($prevY - $y);
            $prevY = $y;
        }
        return $hv;
    }

    /** Best assignment by carbon, decoded for persistence in AlgoResult. */
    protected function decodeBest(Problem $p, array $bestX): array
    {
        return $p->decodeAssignments($bestX);
    }

    /**
     * Build a complete AlgoResult from an Archive.
     */
    protected function archiveToResult(string $name, Archive $arc, array $convergence, float $elapsed, Problem $p): AlgoResult
    {
        $r = new AlgoResult();
        $r->algo_name = $name;
        $r->population = $this->popSize;
        $r->iterations_done = count($convergence);
        $r->convergence = $convergence;
        $r->exec_time_s = $elapsed;

        $bestC = INF; $bestCost = INF; $bestX = null;
        foreach ($arc->all() as $s) {
            $r->pareto[]    = $s->objectives;
            $r->decisions[] = $s->x;
            if ($s->objectives[0] < $bestC) { $bestC = $s->objectives[0]; $bestX = $s->x; }
            if ($s->objectives[1] < $bestCost) $bestCost = $s->objectives[1];
        }
        $r->pareto_count = count($r->pareto);
        $r->best_carbon  = $bestC === INF ? 0.0 : $bestC;
        $r->best_cost    = $bestCost === INF ? 0.0 : $bestCost;
        if ($bestX !== null) $r->best_assignments = $p->decodeAssignments($bestX);

        // Reference point = max obj in archive + 10% (conservative over-pad)
        if (!empty($r->pareto)) {
            $maxC = max(array_column($r->pareto, 0)) * 1.10;
            $maxK = max(array_column($r->pareto, 1)) * 1.10;
            $r->hypervolume = $this->hypervolume2D($r->pareto, [$maxC, $maxK]);
        }
        return $r;
    }

    /** Same conversion but from a Solution[] (rank-0 front). */
    protected function frontToResult(string $name, array $front, array $convergence, float $elapsed, Problem $p): AlgoResult
    {
        $arc = new Archive(count($front));
        foreach ($front as $s) $arc->add($s);
        return $this->archiveToResult($name, $arc, $convergence, $elapsed, $p);
    }

    /** Throttled tick: call $tick at iter==1, every tickEvery iters, and at last iter. */
    protected function maybeTick(?callable $tick, int $iter, int $maxIter, array $pareto): void
    {
        if ($tick === null) return;
        if ($iter === 1 || $iter === $maxIter || ($iter % $this->tickEvery) === 0) {
            $tick($iter, $maxIter, $pareto);
        }
    }
}
