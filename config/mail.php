<?php

$host = env('MAIL_HOST');
$password = env('MAIL_PASSWORD');
// Google displays app passwords in groups of four. Keep other providers' secrets intact.
if (strtolower((string) $host) === 'smtp.gmail.com' && is_string($password)) {
    $password = preg_replace('/[\s\p{Z}]+/u', '', $password);
}

return [
    'default' => env('MAIL_MAILER', 'smtp'),
    'mailers' => [
        'array' => ['transport' => 'array'],
        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME', 'smtp'),
            'host' => $host,
            'require_tls' => true,
            'port' => (int) env('MAIL_PORT', 587),
            'username' => env('MAIL_USERNAME'),
            'password' => $password,
            'timeout' => max(1, (int) env('MAIL_TIMEOUT', 8)),
        ],
    ],
    'from' => [
        'address' => env('MAIL_FROM_ADDRESS'),
        'name' => env('MAIL_FROM_NAME', 'StreamMe'),
    ],
];
