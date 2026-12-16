<?php

/*
 * The nightly database backup (ADR-0017). `php artisan bathys:backup` writes
 * the dumps, and deploy/collect-backups.sh copies them to Ryan's PC.
 */

return [

    // Inside the shared storage folder, so dumps survive deploys. No disk and
    // no web address points here.
    'directory' => storage_path('app/backups'),

    // How many dumps stay on the server. One that was never collected stays longer.
    'keep' => 30,

    // A dump that never leaves the server does not survive the server.
    'collected_within_days' => 3,

    // Forge expects a request here after every good night, and alerts without one.
    'heartbeat_url' => env('BACKUP_HEARTBEAT_URL'),

];
