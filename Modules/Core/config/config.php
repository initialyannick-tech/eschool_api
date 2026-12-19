<?php

return [
    'name' => 'Core',

    /*
    |--------------------------------------------------------------------------
    | Sauvegardes (§12.5)
    |--------------------------------------------------------------------------
    | Sauvegarde automatique quotidienne et nombre de sauvegardes conservées.
    */
    'backup' => [
        'enabled' => env('ESCHOOL_BACKUP_ENABLED', true),
        'time' => env('ESCHOOL_BACKUP_TIME', '02:00'),
        'retention' => (int) env('ESCHOOL_BACKUP_RETENTION', 7),
        'with_files' => env('ESCHOOL_BACKUP_WITH_FILES', true),
    ],
];
