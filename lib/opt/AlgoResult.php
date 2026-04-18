<?php
declare(strict_types=1);

class AlgoResult
{
    public string $algo_name = '';
    /** @var float[][]  [[carbon, cost], ...] */
    public array $pareto = [];
    /** @var float[][]  one decision vector per pareto entry (same order) */
    public array $decisions = [];
    /** @var float[]  best carbon per iteration (length = iterations_done) */
    public array $convergence = [];
    public float $best_carbon = INF;
    public float $best_cost = INF;
    public float $hypervolume = 0.0;
    public float $exec_time_s = 0.0;
    public int $iterations_done = 0;
    public int $population = 0;
    public int $pareto_count = 0;

    /**
     * Decoded best-carbon assignments, written into the result so the PDF report
     * can show "winning material per element" without re-running the algo.
     * @var array element_id => {material_key, thickness_mm}
     */
    public array $best_assignments = [];

    public function toArray(): array
    {
        return [
            'algo_name'        => $this->algo_name,
            'pareto'           => $this->pareto,
            'decisions'        => $this->decisions,
            'convergence'      => $this->convergence,
            'best_carbon'      => $this->best_carbon,
            'best_cost'        => $this->best_cost,
            'hypervolume'      => $this->hypervolume,
            'exec_time_s'      => $this->exec_time_s,
            'iterations_done'  => $this->iterations_done,
            'population'       => $this->population,
            'pareto_count'     => $this->pareto_count,
            'best_assignments' => $this->best_assignments,
        ];
    }
}
