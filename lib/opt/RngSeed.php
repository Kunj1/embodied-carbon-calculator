<?php
declare(strict_types=1);

class RngSeed
{
    private static ?int $seed = null;

    public static function set(?int $seed = null): int
    {
        if ($seed === null) {
            $seed = (int)(microtime(true) * 1_000_000) & 0x7FFFFFFF;
        }
        mt_srand($seed);
        self::$seed = $seed;
        return $seed;
    }
    public static function get(): ?int { return self::$seed; }

    public static function rand01(): float { return mt_rand() / mt_getrandmax(); }

    public static function uniform(float $lo, float $hi): float
    {
        return $lo + ($hi - $lo) * self::rand01();
    }
    public static function randInt(int $lo, int $hi): int
    {
        if ($hi < $lo) return $lo;
        return mt_rand($lo, $hi);
    }
    /** Standard normal via Box-Muller. */
    public static function normal(): float
    {
        $u1 = max(self::rand01(), 1e-10);
        $u2 = self::rand01();
        return sqrt(-2.0 * log($u1)) * cos(2.0 * M_PI * $u2);
    }
    /** Lévy flight step (Mantegna's algorithm), beta typically 1.5. */
    public static function levy(float $beta = 1.5): float
    {
        static $sigmaCache = [];
        $key = sprintf('%.4f', $beta);
        if (!isset($sigmaCache[$key])) {
            $sigmaCache[$key] = pow(
                (self::gamma(1 + $beta) * sin(M_PI * $beta / 2))
                / (self::gamma((1 + $beta) / 2) * $beta * pow(2, ($beta - 1) / 2)),
                1 / $beta
            );
        }
        $sigma = $sigmaCache[$key];
        $u = self::normal() * $sigma;
        $v = self::normal();
        return $u / pow(abs($v) + 1e-12, 1 / $beta);
    }

    /** Lanczos gamma approximation (PHP <8.4 has no tgamma()). */
    public static function gamma(float $x): float
    {
        static $c = [
            0.99999999999980993, 676.5203681218851, -1259.1392167224028,
            771.32342877765313, -176.61502916214059, 12.507343278686905,
            -0.13857109526572012, 9.9843695780195716e-6, 1.5056327351493116e-7
        ];
        if ($x < 0.5) {
            return M_PI / (sin(M_PI * $x) * self::gamma(1.0 - $x));
        }
        $x -= 1.0;
        $a = $c[0];
        $t = $x + 7.5;
        for ($i = 1; $i < 9; $i++) $a += $c[$i] / ($x + $i);
        return sqrt(2.0 * M_PI) * pow($t, $x + 0.5) * exp(-$t) * $a;
    }
}
