<?php
declare(strict_types=1);

/**
 * NSGA-III — Deb & Jain 2014.
 *
 * Reference-point-based truncation on the cut-off front. For 2 objectives,
 * Das-Dennis reference directions are uniformly spaced points on the
 * (carbon, cost) simplex. Niche-preservation operator selects under-
 * represented reference points first, breaking ties by perpendicular distance.
 */
class Nsga3 extends BaseEvolutionary
{
    public function name(): string { return 'NSGA-III'; }

    public function run(Problem $p, ?callable $tick = null): AlgoResult
    {
        $t0 = microtime(true);
        $convergence = [];

        // Reference directions for 2-objective: H+1 points on the simplex
        $refDirs = $this->dasDennis2D($this->popSize);
        $H = count($refDirs);

        $pop = Population::random($p, $this->popSize);
        $pop->evaluate($p);

        for ($gen = 1; $gen <= $this->maxIter; $gen++) {
            // Offspring
            $Q = [];
            // pre-rank parents for tournament (uses rank+crowding)
            $fronts = Population::nonDominatedSort($pop->solutions);
            foreach ($fronts as $f) Population::crowdingDistance($f);

            while (count($Q) < $this->popSize) {
                $a = Population::tournament($pop->solutions);
                $b = Population::tournament($pop->solutions);
                $cx = $this->crossover($a->x, $b->x, $p);
                $cx = $this->mutate($cx, $p);
                $cx = $p->repair($cx);
                $child = new Solution($cx);
                $child->objectives = $p->evaluate($cx);
                $Q[] = $child;
            }

            $R = array_merge($pop->solutions, $Q);
            $fronts = Population::nonDominatedSort($R);

            // Add fronts in order until adding next would exceed N
            $next = []; $cutoff = null;
            foreach ($fronts as $i => $front) {
                if (count($next) + count($front) <= $this->popSize) {
                    $next = array_merge($next, $front);
                    if (count($next) === $this->popSize) break;
                } else {
                    $cutoff = $front;
                    break;
                }
            }

            if ($cutoff !== null) {
                // Niching on cut-off front using reference directions
                $needed = $this->popSize - count($next);
                $next = array_merge($next, $this->niche($cutoff, $refDirs, $needed, $next));
            }

            $pop->solutions = $next;

            $pareto = Population::extractPareto($pop->solutions);
            $convergence[] = $this->bestCarbon($pareto);
            $this->maybeTick($tick, $gen, $this->maxIter,
                array_map(fn(Solution $s) => $s->objectives, $pareto));
        }

        $finalPareto = Population::extractPareto($pop->solutions);
        return $this->frontToResult($this->name(), $finalPareto, $convergence, microtime(true) - $t0, $p);
    }

    /** Das-Dennis reference directions for M=2 objectives. Returns array of [w1, w2]. */
    private function dasDennis2D(int $H): array
    {
        $H = max(2, $H);
        $out = [];
        for ($i = 0; $i <= $H - 1; $i++) {
            $w1 = $i / max(1, $H - 1);
            $out[] = [$w1, 1.0 - $w1];
        }
        return $out;
    }

    /**
     * Niching: associate each cut-off solution with nearest reference direction;
     * pick $needed solutions, preferring under-represented references first,
     * breaking ties by perpendicular distance to the reference line.
     *
     * @param Solution[] $cutoff
     * @param array $refDirs
     * @param int $needed
     * @param Solution[] $alreadySelected
     * @return Solution[]
     */
    private function niche(array $cutoff, array $refDirs, int $needed, array $alreadySelected): array
    {
        // Normalize objectives across (alreadySelected + cutoff) so distances are comparable.
        $all = array_merge($alreadySelected, $cutoff);
        $oMin = [INF, INF]; $oMax = [-INF, -INF];
        foreach ($all as $s) {
            for ($k = 0; $k < 2; $k++) {
                if ($s->objectives[$k] < $oMin[$k]) $oMin[$k] = $s->objectives[$k];
                if ($s->objectives[$k] > $oMax[$k]) $oMax[$k] = $s->objectives[$k];
            }
        }
        $range = [max($oMax[0] - $oMin[0], 1e-9), max($oMax[1] - $oMin[1], 1e-9)];
        $norm = function (Solution $s) use ($oMin, $range) {
            return [($s->objectives[0] - $oMin[0]) / $range[0],
                    ($s->objectives[1] - $oMin[1]) / $range[1]];
        };

        // Associate each solution → nearest ref dir (perpendicular distance)
        $assoc = function (Solution $s) use ($norm, $refDirs) {
            $f = $norm($s);
            $best = 0; $bestD = INF;
            foreach ($refDirs as $i => $r) {
                // Perpendicular distance from f to line through origin in direction r
                $rn = sqrt($r[0] * $r[0] + $r[1] * $r[1]);
                if ($rn < 1e-12) continue;
                $proj = ($f[0] * $r[0] + $f[1] * $r[1]) / $rn;
                $px = $r[0] / $rn * $proj; $py = $r[1] / $rn * $proj;
                $dx = $f[0] - $px; $dy = $f[1] - $py;
                $d = sqrt($dx * $dx + $dy * $dy);
                if ($d < $bestD) { $bestD = $d; $best = $i; }
            }
            return [$best, $bestD];
        };

        // Niche counts of already-selected against each reference direction
        $niche = array_fill(0, count($refDirs), 0);
        foreach ($alreadySelected as $s) {
            [$ri, ] = $assoc($s);
            $niche[$ri]++;
        }

        // Each cutoff candidate: its (ref_idx, dist)
        $cands = [];
        foreach ($cutoff as $s) {
            [$ri, $d] = $assoc($s);
            $cands[] = ['s' => $s, 'ri' => $ri, 'd' => $d];
        }

        // Pick $needed: at each step, find ref dir with min niche count;
        // among candidates assigned to it, pick the closest (or any if niche=0).
        $picked = [];
        while (count($picked) < $needed && !empty($cands)) {
            $minN = min($niche);
            $candidateRefs = array_keys(array_filter($niche, fn($n) => $n === $minN));
            $ri = $candidateRefs[array_rand($candidateRefs)];
            $bucket = array_filter($cands, fn($c) => $c['ri'] === $ri);
            if (empty($bucket)) {
                $niche[$ri] = PHP_INT_MAX; // exhaust: no candidates here
                continue;
            }
            // pick closest to the line; bump niche
            usort($bucket, fn($a, $b) => $a['d'] <=> $b['d']);
            $chosen = $bucket[0];
            $picked[] = $chosen['s'];
            $niche[$ri]++;
            // remove chosen from cands
            $cands = array_values(array_filter($cands, fn($c) => $c['s'] !== $chosen['s']));
        }
        return $picked;
    }
}
