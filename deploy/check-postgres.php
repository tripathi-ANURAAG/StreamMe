<?php

use Illuminate\Support\ConfigurationUrlParser;

require __DIR__.'/../vendor/autoload.php';

// Check the same URL options Laravel will use, without logging a connection string.
$url = getenv('DB_URL') ?: getenv('DATABASE_URL');
$options = ['sslmode' => getenv('DB_SSLMODE') ?: 'require'];
if ($url) {
    try {
        $options = (new ConfigurationUrlParser)->parseConfiguration($options + ['url' => $url]);
    } catch (Throwable) {
        $options = [];
    }
    if (($options['driver'] ?? null) !== 'pgsql' || empty($options['host'])
        || empty($options['database']) || empty($options['username']) || empty($options['password'])) {
        fwrite(STDERR, "Set DB_URL or DATABASE_URL to the full direct Neon PostgreSQL URL without quotes or a psql command.\n");
        exit(1);
    }
} else {
    foreach (['DB_HOST', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'] as $key) {
        if (trim((string) getenv($key)) === '') {
            fwrite(STDERR, "Missing $key. Set the Neon database fields or provide DATABASE_URL on Render.\n");
            exit(1);
        }
    }
}

if (! in_array($options['sslmode'] ?? null, ['require', 'verify-ca', 'verify-full'], true)) {
    fwrite(STDERR, "Render PostgreSQL needs sslmode=require or stronger. Check the URL and DB_SSLMODE.\n");
    exit(1);
}
