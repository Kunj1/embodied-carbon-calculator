<?php
declare(strict_types=1);

/**
 * Simplified STEP-21 IFC parser.
 *
 * Real IFC geometry is encoded via long entity chains (IfcShapeRepresentation
 * → IfcExtrudedAreaSolid → IfcRectangleProfileDef → ...). A faithful parser
 * is a multi-thousand-line project. This simplified parser:
 *
 *   - Tokenises the line "#N= TypeName(arg1, ..., argN);" form
 *   - Indexes all entity instances by id
 *   - Recognises building-element entities (IfcWall, IfcSlab, IfcColumn,
 *     IfcRoof, IfcWindow, IfcDoor, IfcBeam, IfcBuildingElementProxy)
 *   - For each, attempts to find an associated IfcExtrudedAreaSolid +
 *     IfcRectangleProfileDef (the simplest geometry case) to derive volume
 *     = (XDim_mm * YDim_mm * Depth_mm) / 1e9 m^3
 *   - For elements where geometry can't be resolved, emits them in `unmapped`
 *     with name + IFC type so the manual-mapping UI can collect overrides.
 *
 * Scope: enough to validate small, manually-modeled IFC files. For real
 * production IFC import, integrate a dedicated IFC SDK (out of scope for
 * pure-PHP shared hosting).
 */
class IfcParser
{
    public static function parseFile(string $path): array
    {
        if (!is_file($path)) throw new RuntimeException("IFC file not found: $path");
        $raw = file_get_contents($path);

        // Index entities: id => [type, argsString]
        $entities = self::indexEntities($raw);

        $targetTypes = [
            'IFCWALL'                    => 'wall',
            'IFCWALLSTANDARDCASE'        => 'wall',
            'IFCSLAB'                    => 'slab',
            'IFCCOLUMN'                  => 'column',
            'IFCROOF'                    => 'roof',
            'IFCWINDOW'                  => 'window',
            'IFCDOOR'                    => 'door',
            'IFCBEAM'                    => 'beam',
            'IFCBUILDINGELEMENTPROXY'    => 'other',
        ];

        $elements = [];
        $unmapped = [];

        foreach ($entities as $id => [$type, $argsStr]) {
            $TT = strtoupper($type);
            if (!isset($targetTypes[$TT])) continue;
            $args = self::splitArgs($argsStr);
            // Common arg layout: (GlobalId, OwnerHistory, Name, Description, ObjectType, ...)
            $name = self::stripQuotes($args[2] ?? '');
            $name = $name ?: "{$type}_$id";

            // Try to derive volume from geometry chain. Falls back to 0.
            $vol = self::tryExtractVolume($entities, $id, $args);
            $area = 0.0;

            $rec = [
                'idx'        => count($elements),
                'type'       => $targetTypes[$TT],
                'name'       => $name,
                'volume_m3'  => round($vol, 6),
                'area_m2'    => round($area, 6),
                'face_count' => 0,
                'source_ref' => "#$id $type",
            ];

            if ($vol < 1e-9) {
                $unmapped[] = [
                    'idx'      => $rec['idx'],
                    'name'     => $name,
                    'ifc_type' => $type,
                    'ifc_id'   => "#$id",
                    'inferred_type' => $rec['type'],
                ];
            }
            $elements[] = $rec;
        }

        if (empty($elements)) {
            throw new RuntimeException('IFC file contained no recognised building elements (wall/slab/column/...).');
        }

        return [
            'format'        => 'ifc',
            'vertex_count'  => 0,
            'element_count' => count($elements),
            'elements'      => $elements,
            'unmapped'      => $unmapped,
        ];
    }

    // ---------------------------------------------------------------- helpers

    /** @return array<int, array{0:string, 1:string}>  id => [type, argsStr] */
    private static function indexEntities(string $raw): array
    {
        $out = [];
        $lines = preg_split('/(?<=;)\s*/', $raw);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] !== '#') continue;
            // #123= TypeName(args);
            if (!preg_match('/^#(\d+)\s*=\s*([A-Za-z_][A-Za-z0-9_]*)\s*\((.*)\)\s*;$/s', $line, $m)) continue;
            $out[(int)$m[1]] = [$m[2], $m[3]];
        }
        return $out;
    }

    /**
     * Split STEP arg string into top-level args, respecting nested () and quoted strings.
     */
    private static function splitArgs(string $s): array
    {
        $args = [];
        $buf = '';
        $depth = 0; $inStr = false;
        $n = strlen($s);
        for ($i = 0; $i < $n; $i++) {
            $c = $s[$i];
            if ($inStr) {
                $buf .= $c;
                if ($c === "'") {
                    // Handle '' escape
                    if ($i + 1 < $n && $s[$i + 1] === "'") { $buf .= $s[++$i]; continue; }
                    $inStr = false;
                }
                continue;
            }
            if ($c === "'") { $buf .= $c; $inStr = true; continue; }
            if ($c === '(') { $depth++; $buf .= $c; continue; }
            if ($c === ')') { $depth--; $buf .= $c; continue; }
            if ($c === ',' && $depth === 0) { $args[] = trim($buf); $buf = ''; continue; }
            $buf .= $c;
        }
        if ($buf !== '') $args[] = trim($buf);
        return $args;
    }

    private static function stripQuotes(string $s): string
    {
        $s = trim($s);
        if (str_starts_with($s, "'") && str_ends_with($s, "'")) {
            return str_replace("''", "'", substr($s, 1, -1));
        }
        return $s;
    }

    /**
     * Best-effort: walk the chain looking for IfcExtrudedAreaSolid +
     * IfcRectangleProfileDef. Returns 0 if not found.
     *
     * Algorithm: collect all #N references in this element's args (recursively
     * through IfcProductDefinitionShape/ShapeRepresentation) and check each
     * referenced entity for a SOLID we can size.
     */
    private static function tryExtractVolume(array $entities, int $startId, array $args): float
    {
        // BFS over referenced entity ids, capped at 200 hops to avoid pathological IFCs.
        $seen = [$startId => true];
        $queue = self::collectRefs(implode(',', $args));
        $hops = 0;
        while (!empty($queue) && $hops++ < 200) {
            $id = array_shift($queue);
            if (isset($seen[$id])) continue;
            $seen[$id] = true;
            if (!isset($entities[$id])) continue;
            [$type, $a] = $entities[$id];
            $TT = strtoupper($type);

            if ($TT === 'IFCEXTRUDEDAREASOLID') {
                $aa = self::splitArgs($a);
                // (SweptArea, Position, ExtrudedDirection, Depth)
                $depth = (float)($aa[3] ?? 0);
                $profileRef = $aa[0] ?? '';
                if (preg_match('/#(\d+)/', $profileRef, $m) && isset($entities[(int)$m[1]])) {
                    [$pType, $pA] = $entities[(int)$m[1]];
                    if (strtoupper($pType) === 'IFCRECTANGLEPROFILEDEF') {
                        $pAA = self::splitArgs($pA);
                        // (ProfileType, ProfileName, Position, XDim, YDim)
                        $x = (float)($pAA[3] ?? 0);
                        $y = (float)($pAA[4] ?? 0);
                        // IFC default unit: mm (we treat as mm). Convert mm^3 -> m^3 / 1e9
                        // Many IFCs use m though; if values look like meters (<= 100), assume m.
                        $vol = $x * $y * $depth;
                        if ($x > 100 || $y > 100 || $depth > 100) $vol /= 1e9;
                        return $vol;
                    }
                }
            }

            // Otherwise, enqueue any #refs found in args
            foreach (self::collectRefs($a) as $r) if (!isset($seen[$r])) $queue[] = $r;
        }
        return 0.0;
    }

    /** Extract all #N references from an args string. */
    private static function collectRefs(string $s): array
    {
        if (!preg_match_all('/#(\d+)/', $s, $m)) return [];
        return array_map('intval', $m[1]);
    }
}
