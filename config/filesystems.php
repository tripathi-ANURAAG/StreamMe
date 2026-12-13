<?php

return [
    'default' => 'local',
    'disks' => [
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
        ],
        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'visibility' => 'public',
            'throw' => true,
        ],
    ],
    // Direct links must never bypass VideoPolicy, including after a visibility change.
    'links' => [
        public_path('storage') => storage_path('app/public/static'),
    ],
];
