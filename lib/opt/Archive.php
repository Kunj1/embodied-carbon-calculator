<?php
declare(strict_types=1);

/**
 * Bounded external archive of non-dominated solutions.
 * Used by MOPSO/MOGWO/MOWOA/MOAOA/MOABC and any algorithm that needs an
 * elite-history beyond the working population.
 */
class Archive
{
    /** @var Solution[] */
    private array $sols = [];

    public function __construct(public int $maxSize = 100) {}

    public function size(): int { return count($this->sols); }
    /** @return Solution[] */
    public function all(): array { return $this->sols; }

    /** Pareto array as [[c, $], ...] for serialization / charts. */
    public function pareto(): array
    {
        $out = [];
        foreach ($this->sols as $s) $out[] = [$s->objectives[0], $s->objectives[1]];
        return $out;
    }

    public function add(Solution $cand): void
    {
        // 1. Reject if dominated by any incumbent
        foreach ($this->sols as $s) {
            if (Population::dominates($s, $cand)) return;
        }
        // 2. Drop incumbents dominated by candidate
        $kept = [];
        foreach ($this->sols as $s) {
            if (!Population::dominates($cand, $s)) $kept[] = $s;
        }
        $kept[] = $cand;
        $this->sols = $kept;

        // 3. Cap to maxSize: drop the most-crowded entries
        if (count($this->sols) > $this->maxSize) {
            Population::crowdingDistance($this->sols);
            usort($this->sols, fn(Solution $a, Solution $b) => $b->crowding <=> $a->crowding);
            $this->sols = array_slice($this->sols, 0, $this->maxSize);
        }
    }

    /** Pick a leader uniformly from the least-crowded portion (top tertile). */
    public function pickLeader(): ?Solution
    {
        if (empty($this->sols)) return null;
        Population::crowdingDistance($this->sols);
        usort($this->sols, fn(Solution $a, Solution $b) => $b->crowding <=> $a->crowding);
        $top = max(1, (int)(count($this->sols) / 3));
        return $this->sols[RngSeed::randInt(0, $top - 1)];
    }

    public function bestCarbon(): float
    {
        if (empty($this->sols)) return INF;
        $b = INF;
        foreach ($this->sols as $s) if ($s->objectives[0] < $b) $b = $s->objectives[0];
        return $b;
    }
    public function bestCost(): float
    {
        if (empty($this->sols)) return INF;
        $b = INF;
        foreach ($this->sols as $s) if ($s->objectives[1] < $b) $b = $s->objectives[1];
        return $b;
    }
}
