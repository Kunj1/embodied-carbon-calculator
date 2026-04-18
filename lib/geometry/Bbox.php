<?php
declare(strict_types=1);

class Bbox
{
    /** @return array [[xMin,yMin,zMin],[xMax,yMax,zMax]] */
    public static function compute(array $verts): array
    {
        if (!$verts) return [[0.0, 0.0, 0.0], [0.0, 0.0, 0.0]];
        $min = $verts[0];
        $max = $verts[0];
        foreach ($verts as $v) {
            if ($v[0] < $min[0]) $min[0] = $v[0]; if ($v[0] > $max[0]) $max[0] = $v[0];
            if ($v[1] < $min[1]) $min[1] = $v[1]; if ($v[1] > $max[1]) $max[1] = $v[1];
            if ($v[2] < $min[2]) $min[2] = $v[2]; if ($v[2] > $max[2]) $max[2] = $v[2];
        }
        return [$min, $max];
    }

    public static function dimensions(array $verts): array
    {
        [$min, $max] = self::compute($verts);
        return [$max[0]-$min[0], $max[1]-$min[1], $max[2]-$min[2]];
    }
}
