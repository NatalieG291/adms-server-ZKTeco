<?php

return [
    'multiempresa' => (bool) env('MULTIEMPRESA', false),
    'default_database' => env('DB_DATABASE_CLIENTE', 'forge'),
    'default_prefix' => env('PREFIJO_EMPRESA_CLIENTE', ''),
];
