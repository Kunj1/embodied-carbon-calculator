<?php
// Generates samples/simple_box.ifc — a minimal IFC2x3 file with a few
// IfcWall / IfcSlab / IfcColumn entities + IfcExtrudedAreaSolid geometry
// (IfcRectangleProfileDef + Depth) so the simplified IfcParser can extract
// volumes via its single-chain heuristic.
//
// Run: php samples/generate_simple_ifc.php

declare(strict_types=1);

// Each element: [IFC type, name, X mm, Y mm, depth mm]
// Volume = X * Y * depth / 1e9 m^3
$elements = [
    ['IFCSLAB',   'Slab_Ground', 10000, 10000, 200],
    ['IFCSLAB',   'Slab_L1',     10000, 10000, 200],
    ['IFCROOF',   'Roof',        10000, 10000, 150],
    ['IFCWALL',   'Wall_N',      10000, 200,   2800],
    ['IFCWALL',   'Wall_S',      10000, 200,   2800],
    ['IFCWALL',   'Wall_E',      200,   10000, 2800],
    ['IFCWALL',   'Wall_W',      200,   10000, 2800],
    ['IFCCOLUMN', 'Col_NE',      300,   300,   9000],
    ['IFCCOLUMN', 'Col_NW',      300,   300,   9000],
];

// We assign incrementing entity ids and use a tiny shape-representation
// chain per element: Profile -> Solid -> Representation -> Product. The
// IfcParser only needs to follow refs to find IFCEXTRUDEDAREASOLID +
// IFCRECTANGLEPROFILEDEF, so we keep the chain minimal.

$id = 100;
$lines = [];

$header = <<<HDR
ISO-10303-21;
HEADER;
FILE_DESCRIPTION (('Simplified IFC for testing'), '2;1');
FILE_NAME ('simple_box.ifc', '2026-04-18T00:00:00', (''), (''), 'EmbodiedCarbonCalculator', '', '');
FILE_SCHEMA (('IFC2X3'));
ENDSEC;
DATA;
HDR;

foreach ($elements as $e) {
    [$type, $name, $x, $y, $depth] = $e;
    $profileId = $id++;
    $solidId   = $id++;
    $elemId    = $id++;
    $lines[] = "#$profileId= IFCRECTANGLEPROFILEDEF(.AREA.,'$name profile',\$,$x.,$y.);";
    $lines[] = "#$solidId= IFCEXTRUDEDAREASOLID(#$profileId,\$,\$,$depth.);";
    // (GlobalId, OwnerHistory, Name, Description, ObjectType, ObjectPlacement, Representation, Tag)
    $guid = strtoupper(bin2hex(random_bytes(11)));
    $lines[] = "#$elemId= $type('$guid',\$,'$name',\$,\$,\$,#$solidId,\$);";
}

$footer = <<<FTR
ENDSEC;
END-ISO-10303-21;
FTR;

$contents = $header . "\n" . implode("\n", $lines) . "\n" . $footer . "\n";
$out = __DIR__ . '/simple_box.ifc';
file_put_contents($out, $contents);
echo "Wrote $out  (" . count($elements) . " elements)\n";
