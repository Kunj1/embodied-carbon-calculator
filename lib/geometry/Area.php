<?php
declare(strict_types=1);

class Area
{
    /** Triangle area = |AB x AC| / 2 */
    public static function triangle(array $a, array $b, array $c): float
    {
        $abx = $b[0]-$a[0]; $aby = $b[1]-$a[1]; $abz = $b[2]-$a[2];
        $acx = $c[0]-$a[0]; $acy = $c[1]-$a[1]; $acz = $c[2]-$a[2];
        $cx = $aby*$acz - $abz*$acy;
        $cy = $abz*$acx - $abx*$acz;
        $cz = $abx*$acy - $aby*$acx;
        return 0.5 * sqrt($cx*$cx + $cy*$cy + $cz*$cz);
    }

    /**
     * Sum of triangle areas. $tris is an array of [vidx,vidx,vidx] (0-indexed into $verts).
     */
    public static function fromTriangles(array $verts, array $tris): float
    {
        $sum = 0.0;
        foreach ($tris as $t) {
            if (!isset($verts[$t[0]], $verts[$t[1]], $verts[$t[2]])) continue;
            $sum += self::triangle($verts[$t[0]], $verts[$t[1]], $verts[$t[2]]);
        }
        return $sum;
    }
}
