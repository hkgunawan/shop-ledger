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
    */

    'enabled' => (bool) env('DEMO_MODE', false),

    /*
    | The demo staff that DemoSeeder creates: role => username.
    */

    'logins' => [
        'owner' => 'pemilik',
        'admin' => 'admin',
        'cashier' => 'kasir',
    ],

    /*
    | The password DemoSeeder gives every demo login, shown where the app asks
    | for a password.
    */

    'password' => 'password',

];
