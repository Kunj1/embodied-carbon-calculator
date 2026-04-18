<?php
declare(strict_types=1);

class Volume
{
    /**
     * Closed-mesh volume via signed tetrahedra from origin.
     * For a closed surface: sum_T (a · (b × c)) / 6.
     * For non-closed surfaces, returns abs sum (best-effort estimate).
     */
    public static function fromTriangles(array $verts, array $tris): float
    {
        $v6 = 0.0;
        foreach ($tris as $t) {
            if (!isset($verts[$t[0]], $verts[$t[1]], $verts[$t[2]])) continue;
            $a = $verts[$t[0]]; $b = $verts[$t[1]]; $c = $verts[$t[2]];
            $cx = $b[1]*$c[2] - $b[2]*$c[1];
            $cy = $b[2]*$c[0] - $b[0]*$c[2];
            $cz = $b[0]*$c[1] - $b[1]*$c[0];
            $v6 += $a[0]*$cx + $a[1]*$cy + $a[2]*$cz;
        }
        return abs($v6) / 6.0;
    }

    /**
     * Fallback: bbox volume (max overestimate). Used when signed-tetrahedron returns ~0.
     */
    public static function bboxVolume(array $verts): float
    {
        $d = Bbox::dimensions($verts);
        return $d[0] * $d[1] * $d[2];
    }
}
