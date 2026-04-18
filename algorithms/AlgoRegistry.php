<?php
declare(strict_types=1);

/**
 * Central registry mapping algorithm idx (1..12) → class name + display name.
 *
 * The chained runner iterates over indices 1..count(), instantiating each
 * algorithm with the user-chosen pop/iter parameters.
 */
class AlgoRegistry
{
    /** @return array<int, array{class: string, name: string}> */
    public static function all(): array
    {
        return [
            1  => ['class' => 'Nsga2',           'name' => 'NSGA-II'],
            2  => ['class' => 'Nsga3',           'name' => 'NSGA-III'],
            3  => ['class' => 'Mopso',           'name' => 'MOPSO'],
            4  => ['class' => 'MoeaD',           'name' => 'MOEA/D'],
            5  => ['class' => 'Mode',            'name' => 'MODE'],
            6  => ['class' => 'Mogwo',           'name' => 'MOGWO'],
            7  => ['class' => 'Mowoa',           'name' => 'MOWOA'],
            8  => ['class' => 'Moaco',           'name' => 'MOACO'],
            9  => ['class' => 'Moabc',           'name' => 'MOABC'],
            10 => ['class' => 'Moaoa',           'name' => 'MOAOA'],
            11 => ['class' => 'HybridNsga2Ls',   'name' => 'Hybrid-NSGA2-LS'],
            12 => ['class' => 'HybridMopsoLevy', 'name' => 'Hybrid-MOPSO-Levy'],
        ];
    }

    public static function count(): int { return count(self::all()); }

    public static function nameAt(int $idx): string
    {
        $all = self::all();
        return $all[$idx]['name'] ?? 'unknown';
    }

    public static function instantiate(int $idx, int $pop, int $iter, int $tickEvery = 5): AlgorithmInterface
    {
        $all = self::all();
        if (!isset($all[$idx])) throw new InvalidArgumentException("No algorithm at idx $idx");
        $cls = $all[$idx]['class'];
        if (!class_exists($cls)) throw new RuntimeException("Algorithm class missing: $cls");
        return new $cls($pop, $iter, $tickEvery);
    }
}
