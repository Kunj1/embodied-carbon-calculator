<?php
declare(strict_types=1);

/**
 * Simplified glTF 2.0 parser (text .gltf only; .glb binary container not supported).
 *
 * Supports:
 *   - Embedded buffers (data:application/octet-stream;base64,...)
 *   - External buffers via "uri": "model.bin" sitting next to the .gltf
 *   - Float (5126) positions, uint16/uint32 (5123/5125) indices
 *   - VEC3 positions, SCALAR indices
 *
 * Each mesh becomes one element. Element name preference:
 *   node.name (the node referencing the mesh) > mesh.name > "mesh_<i>"
 */
class GltfParser
{
    public static function parseFile(string $path): array
    {
        if (!is_file($path)) throw new RuntimeException("glTF file not found: $path");
        $raw = file_get_contents($path);
        $j = json_decode($raw, true);
        if (!is_array($j) || !isset($j['asset']['version'])) {
            throw new RuntimeException('File is not valid glTF JSON');
        }

        // Load all buffers (embedded or external)
        $buffers = self::loadBuffers($j, dirname($path));

        // Map mesh idx -> node name (if a node references it)
        $meshNames = [];
        foreach (($j['nodes'] ?? []) as $node) {
            if (isset($node['mesh']) && !empty($node['name'])) {
                $meshNames[$node['mesh']] = $node['name'];
            }
        }

        $elements = [];
        $globalVertCount = 0;

        foreach (($j['meshes'] ?? []) as $mi => $mesh) {
            $name = $meshNames[$mi] ?? ($mesh['name'] ?? "mesh_$mi");
            $verts = []; $tris = [];
            foreach (($mesh['primitives'] ?? []) as $prim) {
                $posIdx = $prim['attributes']['POSITION'] ?? null;
                if ($posIdx === null) continue;
                $positions = self::readVec3Accessor($j, $buffers, $posIdx);

                if (isset($prim['indices'])) {
                    $indices = self::readScalarAccessor($j, $buffers, $prim['indices']);
                } else {
                    $indices = range(0, count($positions) - 1);
                }
                $offset = count($verts);
                foreach ($positions as $v) $verts[] = $v;
                $count = count($indices);
                for ($k = 0; $k + 2 < $count; $k += 3) {
                    $tris[] = [$offset + $indices[$k], $offset + $indices[$k+1], $offset + $indices[$k+2]];
                }
            }
            if (empty($verts)) continue;
            $vol = Volume::fromTriangles($verts, $tris);
            if ($vol < 1e-9) $vol = Volume::bboxVolume($verts);
            $area = Area::fromTriangles($verts, $tris);
            $globalVertCount += count($verts);
            $elements[] = [
                'idx'        => count($elements),
                'type'       => self::inferType($name),
                'name'       => $name,
                'volume_m3'  => round($vol, 6),
                'area_m2'    => round($area, 6),
                'face_count' => count($tris),
                'source_ref' => "mesh#$mi",
            ];
        }

        if (empty($elements)) {
            throw new RuntimeException('glTF parse produced no usable elements');
        }
        return [
            'format'        => 'gltf',
            'vertex_count'  => $globalVertCount,
            'element_count' => count($elements),
            'elements'      => $elements,
        ];
    }

    private static function loadBuffers(array $j, string $dir): array
    {
        $out = [];
        foreach (($j['buffers'] ?? []) as $bi => $b) {
            $uri = $b['uri'] ?? null;
            if ($uri === null) {
                throw new RuntimeException("Buffer $bi has no URI (.glb embedded buffers not supported in this parser)");
            }
            if (str_starts_with($uri, 'data:')) {
                $comma = strpos($uri, ',');
                if ($comma === false) throw new RuntimeException("Bad data URI on buffer $bi");
                $hdr = substr($uri, 0, $comma);
                $body = substr($uri, $comma + 1);
                $out[$bi] = str_contains($hdr, ';base64') ? base64_decode($body) : urldecode($body);
            } else {
                $bp = $dir . '/' . $uri;
                if (!is_file($bp)) {
                    throw new RuntimeException("External buffer not found: $uri (place it alongside the .gltf file)");
                }
                $out[$bi] = file_get_contents($bp);
            }
        }
        return $out;
    }

    /** Read VEC3 accessor → array of [x,y,z]. Only float (5126) component type supported here. */
    private static function readVec3Accessor(array $j, array $buffers, int $accIdx): array
    {
        $acc = $j['accessors'][$accIdx] ?? null;
        if (!$acc) throw new RuntimeException("Missing accessor $accIdx");
        if (($acc['type'] ?? null) !== 'VEC3') throw new RuntimeException('POSITION accessor must be VEC3');
        if (($acc['componentType'] ?? null) !== 5126) {
            throw new RuntimeException('POSITION accessor must use FLOAT (5126) componentType');
        }
        $bv = $j['bufferViews'][$acc['bufferView']];
        $buf = $buffers[$bv['buffer']];
        $offset = ($bv['byteOffset'] ?? 0) + ($acc['byteOffset'] ?? 0);
        $stride = $bv['byteStride'] ?? 12;        // 3 * 4 bytes
        $count  = $acc['count'];
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $chunk = substr($buf, $offset + $i * $stride, 12);
            $u = unpack('f3', $chunk);
            $out[] = [$u[1], $u[2], $u[3]];
        }
        return $out;
    }

    /** Read SCALAR accessor → flat int array. Supports uint8, uint16, uint32. */
    private static function readScalarAccessor(array $j, array $buffers, int $accIdx): array
    {
        $acc = $j['accessors'][$accIdx] ?? null;
        if (!$acc) throw new RuntimeException("Missing accessor $accIdx");
        if (($acc['type'] ?? null) !== 'SCALAR') throw new RuntimeException('Indices accessor must be SCALAR');
        $ct = $acc['componentType'];
        $sz = match($ct) {
            5121 => 1, 5123 => 2, 5125 => 4,
            default => throw new RuntimeException("Indices componentType $ct not supported (need 5121/5123/5125)"),
        };
        $fmt = match($ct) { 5121 => 'C', 5123 => 'v', 5125 => 'V' };
        $bv = $j['bufferViews'][$acc['bufferView']];
        $buf = $buffers[$bv['buffer']];
        $offset = ($bv['byteOffset'] ?? 0) + ($acc['byteOffset'] ?? 0);
        $count = $acc['count'];
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $u = unpack($fmt, substr($buf, $offset + $i * $sz, $sz));
            $out[] = (int)$u[1];
        }
        return $out;
    }

    private static function inferType(string $name): string
    {
        $n = strtolower($name);
        $rules = [
            'wall'   => ['wall'],   'slab'  => ['slab'], 'floor' => ['floor'],
            'column' => ['column', 'col_', 'pillar'], 'roof' => ['roof'],
            'window' => ['window', 'glaz'], 'door' => ['door'], 'beam' => ['beam'],
        ];
        foreach ($rules as $type => $kws) {
            foreach ($kws as $kw) if (str_contains($n, $kw)) return $type;
        }
        return 'other';
    }
}
