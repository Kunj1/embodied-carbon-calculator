<?php
declare(strict_types=1);

/**
 * Hybrid: MOPSO + Lévy-flight mutation.
 *
 * After each PSO iteration, with probability `levyP`, pick one random
 * particle and replace its position with a Lévy-flight step around the
 * current archive leader. Lévy-flight (Mantegna's algorithm) produces
 * heavy-tailed jumps that help the swarm escape local optima — useful in the
 * discrete material-index dimensions where standard PSO can stagnate.
 */
class HybridMopsoLevy extends Mopso
{
    public function name(): string { return 'Hybrid-MOPSO-Levy'; }

    private float $levyP    = 0.5;    // probability of triggering per iteration
    private float $stepFrac = 0.05;   // step magnitude as fraction of variable range

    protected function endOfIteration(array &$X, array &$V, array &$pbest, Archive $arc, Problem $p, int $iter): void
    {
        if (RngSeed::rand01() >= $this->levyP) return;
        $leader = $arc->pickLeader();
        if (!$leader) return;

        $i = RngSeed::randInt(0, count($X) - 1);
        $newX = $X[$i];
        for ($d = 0; $d < $p->dim(); $d++) {
            $range = $p->hi($d) - $p->lo($d);
            $step  = $this->stepFrac * $range * RngSeed::levy();
            $newX[$d] = $leader->x[$d] + $step;
        }
        $newX = $p->repair($newX);
        $X[$i] = $newX;
        // Reset velocity so next iter starts fresh from new position
        $V[$i] = array_fill(0, $p->dim(), 0.0);
        $cur = new Solution($newX);
        $cur->objectives = $p->evaluate($newX);
        $arc->add($cur);
        // Update pbest to new position (avoids old pbest pulling particle back)
        $pbest[$i] = $cur->clone1();
    }
}
