<?php
declare(strict_types=1);

/**
 * Population container + Pareto utilities (NDS, crowding distance, tournament).
 */
class Population
{
    /** @var Solution[] */
    public array $solutions = [];

    public static function random(Problem $p, int $size): self
    {
        $pop = new self();
        for ($i = 0; $i < $size; $i++) {
            $pop->solutions[] = new Solution($p->randomDecision());
        }
        return $pop;
    }

    public function evaluate(Problem $p): void
    {
        foreach ($this->solutions as $s) {
            $s->objectives = $p->evaluate($s->x);
        }
    }

    public function size(): int { return count($this->solutions); }

    /** True iff $a strictly dominates $b (Pareto). */
    public static function dominates(Solution $a, Solution $b): bool
    {
        $strict = false;
        foreach ($a->objectives as $i => $av) {
            $bv = $b->objectives[$i];
            if ($av > $bv) return false;
            if ($av < $bv) $strict = true;
        }
        return $strict;
    }

    /**
     * Fast non-dominated sort (Deb 2002).
     * @param Solution[] $pool
     * @return Solution[][]  array of fronts; each front is an array of Solutions, ranks set in-place.
     */
    public static function nonDominatedSort(array $pool): array
    {
        $n = count($pool);
        $S = array_fill(0, $n, []);
        $np = array_fill(0, $n, 0);
        $fronts = [[]];

        for ($p = 0; $p < $n; $p++) {
            for ($q = 0; $q < $n; $q++) {
                if ($p === $q) continue;
                if (self::dominates($pool[$p], $pool[$q])) {
                    $S[$p][] = $q;
                } elseif (self::dominates($pool[$q], $pool[$p])) {
                    $np[$p]++;
                }
            }
            if ($np[$p] === 0) {
                $pool[$p]->rank = 0;
                $fronts[0][] = $p;
            }
        }

        $i = 0;
        while (!empty($fronts[$i])) {
            $next = [];
            foreach ($fronts[$i] as $p) {
                foreach ($S[$p] as $q) {
                    $np[$q]--;
                    if ($np[$q] === 0) {
                        $pool[$q]->rank = $i + 1;
                        $next[] = $q;
                    }
                }
            }
            $i++;
            $fronts[$i] = $next;
        }
        array_pop($fronts); // remove trailing empty

        // Convert index lists to Solution lists
        $out = [];
        foreach ($fronts as $front) {
            $arr = [];
            foreach ($front as $idx) $arr[] = $pool[$idx];
            $out[] = $arr;
        }
        return $out;
    }

    /** Set ->crowding on each Solution in $front (a single Pareto front). */
    public static function crowdingDistance(array $front): void
    {
        $n = count($front);
        if ($n === 0) return;
        foreach ($front as $s) $s->crowding = 0.0;
        if ($n <= 2) {
            foreach ($front as $s) $s->crowding = INF;
            return;
        }
        $numObj = count($front[0]->objectives);
        for ($m = 0; $m < $numObj; $m++) {
            usort($front, fn(Solution $a, Solution $b) => $a->objectives[$m] <=> $b->objectives[$m]);
            $front[0]->crowding = INF;
            $front[$n - 1]->crowding = INF;
            $fmin = $front[0]->objectives[$m];
            $fmax = $front[$n - 1]->objectives[$m];
            $range = max($fmax - $fmin, 1e-12);
            for ($i = 1; $i < $n - 1; $i++) {
                $front[$i]->crowding += ($front[$i + 1]->objectives[$m] - $front[$i - 1]->objectives[$m]) / $range;
            }
        }
    }

    /**
     * Binary tournament selection: pick 2 random, return the better
     * (lower rank, then higher crowding distance). Requires rank/crowding set.
     */
    public static function tournament(array $pool): Solution
    {
        $n = count($pool);
        $i = RngSeed::randInt(0, $n - 1);
        $j = RngSeed::randInt(0, $n - 1);
        $a = $pool[$i]; $b = $pool[$j];
        if ($a->rank < $b->rank) return $a;
        if ($b->rank < $a->rank) return $b;
        return $a->crowding > $b->crowding ? $a : $b;
    }

    /** Extract Pareto front (rank-0) from sorted pool. */
    public static function extractPareto(array $pool): array
    {
        $front = [];
        foreach ($pool as $s) if ($s->rank === 0) $front[] = $s;
        return $front;
    }
}
