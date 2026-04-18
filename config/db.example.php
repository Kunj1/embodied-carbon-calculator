<?php
// MySQL connection config for Hostinger.
// Replace these with your actual Hostinger MySQL credentials from hPanel -> Databases.
// Do NOT commit real credentials to source control.

return [
    'driver'   => 'mysql',
    'host'     => 'localhost',          // Hostinger usually accepts 'localhost'
    'port'     => 3306,
    'database' => 'u_REPLACE_dbname',   // e.g. u123456789_carbon
    'username' => 'u_REPLACE_dbuser',   // e.g. u123456789_app
    'password' => 'REPLACE_password',
    'charset'  => 'utf8mb4',
    'options'  => [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_PERSISTENT         => false,
    ],
];
