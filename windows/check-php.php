<?php

// Asked by install.ps1 and update.ps1: does this PHP have what Shop Ledger
// needs? Prints the answer; exits with 1 when something is missing.

if (version_compare(PHP_VERSION, '8.4.0', '<')) {
    echo 'PHP '.PHP_VERSION.' is too old: Shop Ledger needs PHP 8.4 or newer.'.PHP_EOL;
    exit(1);
}

$needed = ['bcmath', 'ctype', 'dom', 'fileinfo', 'filter', 'mbstring', 'openssl', 'pdo_sqlite', 'session', 'sqlite3', 'tokenizer', 'xml'];
$missing = array_values(array_filter($needed, fn (string $extension): bool => ! extension_loaded($extension)));

if ($missing !== []) {
    echo 'PHP '.PHP_VERSION.' is missing these extensions: '.implode(', ', $missing).PHP_EOL;
    exit(1);
}

echo 'PHP '.PHP_VERSION.', with everything Shop Ledger needs.'.PHP_EOL;
