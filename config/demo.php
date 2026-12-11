<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Demo mode
    |--------------------------------------------------------------------------
    |
    | The public demo runs with DEMO_MODE=true. The login page gets one-click
    | buttons for the demo staff, every page shows a demo banner, and the app
    | refuses changes to accounts, passwords, two-factor, passkeys, the shop
    | details and product photos, because every visitor shares the same
    | logins. Never turn it on for a real shop.
    |
    | It only takes effect on a database made by DemoSeeder, so switching it
    | on by mistake in a real shop changes nothing.
    |
    */

    'enabled' => (bool) env('DEMO_MODE', false),

    /*
    | The demo data as DemoSeeder left it (php artisan demo:snapshot, run when
    | the demo image is built). Every reset_every minutes the demo goes back
    | to it, so nothing a visitor types stays for the next one for long.
    */

    'snapshot' => env('DEMO_SNAPSHOT', database_path('demo-snapshot.sqlite')),

    'reset_every' => (int) env('DEMO_RESET_MINUTES', 30),

    /*
    | The demo staff that DemoSeeder creates: role => username.
    */

    'logins' => [
        'owner' => 'owner',
        'admin' => 'admin',
        'cashier' => 'cashier',
    ],

    /*
    | The password DemoSeeder gives every demo login, shown where the app asks
    | for a password.
    */

    'password' => 'password',

];
