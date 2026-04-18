<?php
declare(strict_types=1);

class Solution
{
    public array $x;                  // decision vector (all floats; material idx parts get rounded on decode)
    public array $objectives = [0.0, 0.0]; // [carbon, cost]
    public int $rank = 0;
    public float $crowding = 0.0;
    public bool $feasible = true;
    public float $constraintViolation = 0.0;

    public function __construct(array $x)
    {
        $this->x = $x;
    }

    public function clone1(): self
    {
        $s = new self($this->x);
        $s->objectives = $this->objectives;
        $s->rank = $this->rank;
        $s->crowding = $this->crowding;
        $s->feasible = $this->feasible;
        $s->constraintViolation = $this->constraintViolation;
        return $s;
    }
}
