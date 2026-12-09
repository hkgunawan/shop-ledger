<?php

use Symfony\Component\Process\Process;

// The counter PC and a phone can sell at the same moment. SQLite saves one
// change at a time, so the app uses IMMEDIATE transactions (config/database.php):
// the second sale waits its turn, then sees the stock the first one left. With
// SQLite's default (DEFERRED) the second cashier got "database is locked".
// Two real PHP processes share one database file here, as two devices would.
test('two cashiers selling the last bag at the same moment get one sale and one clear message', function () {
    $database = tempnam(sys_get_temp_dir(), 'shop-ledger-race-');
    $run = fn (string ...$command) => new Process([PHP_BINARY, ...$command], base_path(), ['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $database], timeout: 60);

    try {
        $run('artisan', 'migrate', '--force')->mustRun();
        $productId = trim($run('tests/Support/sell-last-bag.php', 'setup')->mustRun()->getOutput());

        $startAt = (string) (microtime(true) + 2);
        $cashiers = [
            $run('tests/Support/sell-last-bag.php', 'sell', $productId, $startAt),
            $run('tests/Support/sell-last-bag.php', 'sell', $productId, $startAt),
        ];
        array_walk($cashiers, fn (Process $cashier) => $cashier->start());

        $outcomes = array_map(
            fn (Process $cashier) => $cashier->wait() === 0 ? trim($cashier->getOutput()) : 'CRASHED: '.trim($cashier->getErrorOutput().$cashier->getOutput()),
            $cashiers,
        );
        sort($outcomes);

        expect($outcomes[0])->toStartWith('REFUSED: Only 0 ')
            ->and($outcomes[1])->toBe('SOLD');

        $pdo = new PDO('sqlite:'.$database);
        expect((int) $pdo->query("SELECT stock FROM products WHERE id = {$productId}")->fetchColumn())->toBe(0)
            ->and((int) $pdo->query('SELECT COUNT(*) FROM sales')->fetchColumn())->toBe(1);
        $pdo = null;
    } finally {
        foreach (['', '-wal', '-shm', '-journal'] as $suffix) {
            @unlink($database.$suffix);
        }
    }
});
