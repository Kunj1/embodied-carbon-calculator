<?php
// Application-level configuration.

return [
    'app_name'        => 'Embodied Carbon Calculator',
    'version'         => '1.0.0',

    // Upload limits (must agree with .htaccess and PHP ini caps)
    'max_upload_mb'   => 25,
    'allowed_exts'    => ['obj', 'gltf', 'ifc'],

    // Storage paths (relative to project root). Created on demand.
    'paths' => [
        'storage'    => __DIR__ . '/../storage',
        'uploads'    => __DIR__ . '/../storage/uploads',
        'jobs'       => __DIR__ . '/../storage/jobs',
        'results'    => __DIR__ . '/../storage/results',
        'logs'       => __DIR__ . '/../storage/logs',
        'data'       => __DIR__ . '/../data',
    ],

    // Live status polling cadence (ms) - frontend reads this from /api/config.php
    'polling_ms'      => 1500,

    // Default optimization parameters per algorithm
    // Override per algorithm in algorithms/*.php if needed.
    'opt_defaults' => [
        'population_size' => 80,
        'max_iterations'  => 150,
        'tick_every'      => 5,    // call $tick() every N iterations to update status.json
        'seed'            => null, // null => time-based; set int for reproducibility
    ],

    // Timeouts / limits
    'algo_timeout_s'  => 90,       // safety cap per algorithm
    'pdf_memory_mb'   => 256,
    'cleanup_days'    => 30,       // jobs older than this are eligible for cleanup

    // Carbon engine
    'carbon' => [
        'lifecycle_stages' => ['A1', 'A2', 'A3', 'A4', 'A5'],
        'default_transport_distance_km' => 50,    // A2 site transport proxy
        'install_waste_pct' => 0.05,              // A5 default waste factor
    ],

    // Ranking weights for "best algorithm" (PDF report Section 9)
    'ranking_weights' => [
        'carbon' => 0.6,
        'cost'   => 0.3,
        'time'   => 0.1,
    ],

    // PDF
    'pdf' => [
        'author' => 'Embodied Carbon Calculator',
        'title'  => 'Embodied Carbon Optimization Report',
    ],
];
