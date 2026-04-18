<?php
declare(strict_types=1);

/**
 * Wavefront OBJ parser.
 *
 * Recognised lines: v (vertex), g/o (group/object), f (face).
 * Faces may be triangles, quads, or n-gons; n-gons are fan-triangulated.
 * Index forms supported: "1", "1/2", "1/2/3", "1//3", and negative (relative) indices.
 *
 * Per-group element record:
 *   - inferred type (wall|slab|column|roof|window|door|beam|other) from name
 *   - signed-tetrahedron volume (closed-shell estimate)
 *   - triangulated surface area
 *
 * Vertex/face arrays are also written out via writeRawJson() so the carbon
 * engine and optimization layer can re-derive geometry without re-parsing.
 */
class ObjParser
{
    public static function parseFile(string $path): array
    {
        if (!is_file($path)) {
            throw new RuntimeException("OBJ file not found: $path");
        }

        $verts = [];                        // 0-indexed
        $groups = [];                       // name => [tri,tri,...]
        $current = null;
        $defaultGroup = '__default__';

        $fh = fopen($path, 'r');
        if (!$fh) throw new RuntimeException("Cannot open OBJ file: $path");

        while (($line = fgets($fh)) !== false) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') continue;
            $parts = preg_split('/\s+/', $line);
            $head = array_shift($parts);

            switch ($head) {
                case 'v':
                    if (count($parts) >= 3) {
                        $verts[] = [(float)$parts[0], (float)$parts[1], (float)$parts[2]];
                    }
                    break;

                case 'g':
                case 'o':
                    $name = trim(implode(' ', $parts));
                    if ($name === '') $name = $defaultGroup;
                    $current = $name;
                    if (!isset($groups[$current])) $groups[$current] = [];
                    break;

                case 'f':
                    if ($current === null) {
                        $current = $defaultGroup;
                        if (!isset($groups[$current])) $groups[$current] = [];
                    }
                    $idxs = [];
                    foreach ($parts as $tok) {
                        $vidx = (int) explode('/', $tok)[0];
                        if ($vidx < 0) {
                            $vidx = count($verts) + $vidx + 1;   // OBJ relative index
                        }
                        if ($vidx > 0) $idxs[] = $vidx - 1;       // 0-indexed
                    }
                    // Fan triangulate
                    $n = count($idxs);
                    if ($n < 3) break;
                    for ($i = 1; $i < $n - 1; $i++) {
                        $groups[$current][] = [$idxs[0], $idxs[$i], $idxs[$i + 1]];
                    }
                    break;

                // Silently ignore: vn, vt, mtllib, usemtl, s, l, p
            }
        }
        fclose($fh);

        // Drop empty default group if unused
        if (isset($groups[$defaultGroup]) && empty($groups[$defaultGroup])) {
            unset($groups[$defaultGroup]);
        }

        // If file had no `g`/`o` at all, treat the whole mesh as one element.
        if (empty($groups)) {
            throw new RuntimeException('OBJ file contains no faces.');
        }

        $elements = [];
        $idx = 0;
        foreach ($groups as $name => $tris) {
            if (empty($tris)) continue;
            $vol = Volume::fromTriangles($verts, $tris);
            // If signed-tetrahedron volume collapsed (open shell), use bbox as fallback
            // restricted to the vertices actually used by this group's faces.
            if ($vol < 1e-9) {
                $usedIdx = [];
                foreach ($tris as $t) { $usedIdx[$t[0]] = 1; $usedIdx[$t[1]] = 1; $usedIdx[$t[2]] = 1; }
                $usedVerts = [];
                foreach (array_keys($usedIdx) as $vi) {
                    if (isset($verts[$vi])) $usedVerts[] = $verts[$vi];
                }
                $vol = Volume::bboxVolume($usedVerts);
            }
            $area = Area::fromTriangles($verts, $tris);
            $elements[] = [
                'idx'        => $idx++,
                'type'       => self::inferType($name),
                'name'       => $name,
                'volume_m3'  => round($vol, 6),
                'area_m2'    => round($area, 6),
                'face_count' => count($tris),
                'source_ref' => 'g ' . $name,
            ];
        }

        return [
            'format'        => 'obj',
            'vertex_count'  => count($verts),
            'element_count' => count($elements),
            'elements'      => $elements,
            // raw geometry retained so callers can persist if they want
            '_raw'          => ['vertices' => $verts, 'groups' => $groups],
        ];
    }

    public static function writeRawJson(string $jobId, array $parsed): string
    {
        $path = Paths::jobUpload($jobId) . '/parsed.json';
        $raw = $parsed['_raw'] ?? [];
        unset($parsed['_raw']);
        $payload = [
            'format'        => $parsed['format'],
            'vertex_count'  => $parsed['vertex_count'],
            'element_count' => $parsed['element_count'],
            'vertices'      => $raw['vertices'] ?? [],
            'groups'        => $raw['groups']   ?? [],
        ];
        file_put_contents($path, json_encode($payload, JSON_UNESCAPED_SLASHES));
        return $path;
    }

    private static function inferType(string $name): string
    {
        $n = strtolower($name);
        $rules = [
            'wall'   => ['wall'],
            'slab'   => ['slab'],
            'floor'  => ['floor'],
            'column' => ['column', 'col_', 'pillar'],
            'roof'   => ['roof'],
            'window' => ['window', 'glaz'],
            'door'   => ['door'],
            'beam'   => ['beam'],
            'ceiling'=> ['ceiling'],
        ];
        foreach ($rules as $type => $kws) {
            foreach ($kws as $kw) {
                if (str_contains($n, $kw)) return $type;
            }
        }
        return 'other';
    }
}
