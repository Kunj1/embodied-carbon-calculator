<?php
// Generates samples/simple_box.gltf — same shoebox geometry as simple_box.obj,
// but as a self-contained glTF 2.0 with embedded base64 buffer.
//
// Run: php samples/generate_simple_box_gltf.php

declare(strict_types=1);

$elements = [
    ['Slab_Ground', [0,    0,    0],    [10,   10,   0.20]],
    ['Slab_L1',     [0,    0,    3],    [10,   10,   0.20]],
    ['Roof',        [0,    0,    9],    [10,   10,   0.15]],
    ['Wall_N_L0',   [0,    9.8,  0.2],  [10,   0.2,  2.8]],
    ['Wall_S_L0',   [0,    0,    0.2],  [10,   0.2,  2.8]],
    ['Column_NE',   [9.7,  9.7,  0],    [0.3,  0.3,  9]],
];

$nodes = []; $meshes = []; $accessors = []; $bufferViews = [];
$bin = ''; $bufferOffset = 0;

foreach ($elements as $ei => [$name, $org, $dim]) {
    [$x, $y, $z] = $org; [$w, $d, $h] = $dim;
    $vs = [
        [$x, $y, $z], [$x+$w, $y, $z], [$x+$w, $y+$d, $z], [$x, $y+$d, $z],
        [$x, $y, $z+$h], [$x+$w, $y, $z+$h], [$x+$w, $y+$d, $z+$h], [$x, $y+$d, $z+$h],
    ];
    $tris = [
        [0,2,1],[0,3,2],[4,5,6],[4,6,7],[0,1,5],[0,5,4],
        [3,7,6],[3,6,2],[0,4,7],[0,7,3],[1,2,6],[1,6,5],
    ];

    // Pack positions (floats) then indices (uint16)
    $posBin = '';
    foreach ($vs as $v) $posBin .= pack('fff', $v[0], $v[1], $v[2]);
    $idxBin = '';
    foreach ($tris as $t) $idxBin .= pack('vvv', $t[0], $t[1], $t[2]);

    // pad to 4-byte boundary for next bufferView
    $padding = (4 - (strlen($idxBin) % 4)) % 4;
    $idxBinPadded = $idxBin . str_repeat("\0", $padding);

    $posOffset = $bufferOffset;
    $bin .= $posBin;
    $bufferOffset += strlen($posBin);

    $idxOffset = $bufferOffset;
    $bin .= $idxBinPadded;
    $bufferOffset += strlen($idxBinPadded);

    $bufferViews[] = ['buffer' => 0, 'byteOffset' => $posOffset, 'byteLength' => strlen($posBin)];
    $bufferViews[] = ['buffer' => 0, 'byteOffset' => $idxOffset, 'byteLength' => strlen($idxBin)];

    $accessors[] = [
        'bufferView' => count($bufferViews) - 2,
        'componentType' => 5126,
        'count' => count($vs),
        'type' => 'VEC3',
        'min' => array_map(fn($i) => min(array_column($vs, $i)), [0,1,2]),
        'max' => array_map(fn($i) => max(array_column($vs, $i)), [0,1,2]),
    ];
    $accessors[] = [
        'bufferView' => count($bufferViews) - 1,
        'componentType' => 5123,            // uint16
        'count' => count($tris) * 3,
        'type' => 'SCALAR',
    ];

    $meshes[] = [
        'name' => $name . '_mesh',
        'primitives' => [[
            'attributes' => ['POSITION' => count($accessors) - 2],
            'indices' => count($accessors) - 1,
            'mode' => 4,                  // TRIANGLES
        ]],
    ];
    $nodes[] = ['name' => $name, 'mesh' => count($meshes) - 1];
}

$gltf = [
    'asset' => ['version' => '2.0', 'generator' => 'EmbodiedCarbonCalculator'],
    'scene' => 0,
    'scenes' => [['nodes' => array_keys($nodes)]],
    'nodes' => $nodes,
    'meshes' => $meshes,
    'accessors' => $accessors,
    'bufferViews' => $bufferViews,
    'buffers' => [[
        'uri' => 'data:application/octet-stream;base64,' . base64_encode($bin),
        'byteLength' => strlen($bin),
    ]],
];

$out = __DIR__ . '/simple_box.gltf';
file_put_contents($out, json_encode($gltf, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo "Wrote $out  (" . count($elements) . " elements, " . strlen($bin) . " bytes binary)\n";
