<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Backups
    |--------------------------------------------------------------------------
    |
    | `php artisan shop:backup` runs every ten minutes while the scheduler
    | runs (the Windows start script keeps it running). It backs up when the
    | data changed and the newest backup is an hour old, into
    | storage/app/backups.
    |
    | copy_to: a second folder that gets a copy of every backup, such as a
    | Google Drive folder or a USB stick. A backup on the same disk is lost
    | with the disk.
    |
    | monitor: warn the owner on the dashboard when backups stop. On in
    | production, never in the demo.
    |
    */

    'backup' => [
        'copy_to' => env('BACKUP_COPY_TO'),
        'monitor' => (bool) env('BACKUP_MONITOR', env('APP_ENV') === 'production'),
    ],

    /*
    |--------------------------------------------------------------------------
    | The shop computer's web server
    |--------------------------------------------------------------------------
    |
    | The Windows start script serves the app on SHOP_HOST:SHOP_PORT. With
    | 0.0.0.0, phones and tablets on the shop Wi-Fi can open it too, and the
    | Shop details page shows them the address. With 127.0.0.1, only the shop
    | computer itself can.
    |
    */

    'server' => [
        'host' => env('SHOP_HOST', '127.0.0.1'),
        'port' => (int) env('SHOP_PORT', 8000),
    ],

];
