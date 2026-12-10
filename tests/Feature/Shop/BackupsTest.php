<?php

use App\Console\Commands\BackupDatabase;
use App\Models\Setting;
use App\Support\BackupStatus;
use App\Support\Demo;
use App\Support\LanAddresses;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\File;

/*
| Running the shop day to day: backups that happen by themselves while the
| shop works, a second copy on another disk (Google Drive or a USB stick),
| a warning for the owner when either stops, and the address phones on the
| shop Wi-Fi use to open the app.
*/

beforeEach(function () {
    $this->folder = BackupStatus::folder();
    File::deleteDirectory($this->folder);
    $this->copies = sys_get_temp_dir().DIRECTORY_SEPARATOR.'shop-copies-'.uniqid();

    // The tests run on an in-memory database, so the backups get a real
    // file, in WAL mode like the shop's.
    $this->database = sys_get_temp_dir().DIRECTORY_SEPARATOR.'shop-'.uniqid().'.sqlite';
    $pdo = new PDO('sqlite:'.$this->database);
    $pdo->exec('PRAGMA journal_mode=WAL; CREATE TABLE sales (id INTEGER PRIMARY KEY, total INTEGER); INSERT INTO sales (total) VALUES (125000);');
    $pdo = null;
    config(['database.connections.sqlite.database' => $this->database]);

    $this->changedAt = fn (string $time) => touch($this->database, CarbonImmutable::parse($time)->getTimestamp());
    $this->names = fn (string $folder): array => BackupDatabase::backups($folder)->map(fn (string $path): string => basename($path))->all();

    ($this->changedAt)('2026-11-20 14:00');
    $this->travelTo(CarbonImmutable::parse('2026-11-20 15:00'));
});

afterEach(function () {
    File::deleteDirectory($this->folder);
    File::deleteDirectory($this->copies);

    foreach (['', '-wal', '-shm'] as $suffix) {
        @unlink($this->database.$suffix);
    }
});

test('a backup is a checked copy of the database, and the run is written down', function () {
    $this->artisan('shop:backup')->assertSuccessful();

    expect(($this->names)($this->folder))->toBe(['shop-2026-11-20-150000.sqlite']);

    $copy = new PDO('sqlite:'.$this->folder.DIRECTORY_SEPARATOR.'shop-2026-11-20-150000.sqlite');
    expect((int) $copy->query('SELECT total FROM sales')->fetchColumn())->toBe(125_000);
    $copy = null;

    $status = BackupStatus::read();
    expect($status->checkedAt?->format('Y-m-d H:i'))->toBe('2026-11-20 15:00')
        ->and($status->backupAt?->format('H:i'))->toBe('15:00')
        ->and($status->backupFile)->toBe('shop-2026-11-20-150000.sqlite')
        ->and($status->backupError)->toBeNull()
        ->and($status->copyFolder)->toBeNull()
        ->and(File::glob($this->folder.DIRECTORY_SEPARATOR.'*.part'))->toBe([]);
});

test('a new backup needs a change and an hour since the last one, unless asked for now', function () {
    $this->artisan('shop:backup')->assertSuccessful();

    // Changed, but the newest backup is only 40 minutes old.
    $this->travelTo(CarbonImmutable::parse('2026-11-20 15:40'));
    ($this->changedAt)('2026-11-20 15:30');
    $this->artisan('shop:backup')->expectsOutputToContain('less than 60 minutes old')->assertSuccessful();
    expect(($this->names)($this->folder))->toHaveCount(1);

    // An hour on, the change from 15:30 gets its backup.
    $this->travelTo(CarbonImmutable::parse('2026-11-20 16:10'));
    $this->artisan('shop:backup')->assertSuccessful();
    expect(($this->names)($this->folder))->toBe(['shop-2026-11-20-150000.sqlite', 'shop-2026-11-20-161000.sqlite']);

    // Nothing changed since then (making a backup doesn't count as a change).
    $this->travelTo(CarbonImmutable::parse('2026-11-20 18:00'));
    $this->artisan('shop:backup')->expectsOutputToContain('nothing changed')->assertSuccessful();
    expect(($this->names)($this->folder))->toHaveCount(2);

    $this->artisan('shop:backup', ['--now' => true])->assertSuccessful();
    expect(($this->names)($this->folder))->toHaveCount(3);
});

test('it keeps every backup from today and the newest of each earlier day, for the days asked', function () {
    File::ensureDirectoryExists($this->folder);

    foreach (['2026-11-17-100000', '2026-11-17-160000', '2026-11-18-090000', '2026-11-18-170000', '2026-11-19-120000', '2026-11-20-080000', '2026-11-20-120000'] as $time) {
        File::put($this->folder.DIRECTORY_SEPARATOR."shop-{$time}.sqlite", 'old');
    }

    File::put($this->folder.DIRECTORY_SEPARATOR.'notes.txt', 'not a backup');

    $this->artisan('shop:backup', ['--now' => true, '--days' => 3])->assertSuccessful();

    expect(($this->names)($this->folder))->toBe([
        'shop-2026-11-18-170000.sqlite',
        'shop-2026-11-19-120000.sqlite',
        'shop-2026-11-20-080000.sqlite',
        'shop-2026-11-20-120000.sqlite',
        'shop-2026-11-20-150000.sqlite',
    ])->and(is_file($this->folder.DIRECTORY_SEPARATOR.'notes.txt'))->toBeTrue();
});

test('every backup also goes to the copy folder, and copies missed while it was out of reach follow later', function () {
    $usb = $this->copies.DIRECTORY_SEPARATOR.'usb';
    $copies = $usb.DIRECTORY_SEPARATOR.'Shop Ledger';
    config(['shop.backup.copy_to' => $copies]);

    // The USB stick isn't there: the backup is still made, the copy is reported.
    $this->artisan('shop:backup')->assertFailed();
    expect(($this->names)($this->folder))->toHaveCount(1);

    $status = BackupStatus::read();
    expect($status->backupError)->toBeNull()
        ->and($status->copyError)->toBe("The folder {$copies} can't be reached.")
        ->and($status->copyFailingSince?->format('H:i'))->toBe('15:00')
        ->and(is_dir($this->copies))->toBeFalse();

    // Still out of reach an hour later: still failing since 15:00.
    $this->travelTo(CarbonImmutable::parse('2026-11-20 16:10'));
    ($this->changedAt)('2026-11-20 16:00');
    $this->artisan('shop:backup')->assertFailed();
    expect(BackupStatus::read()->copyFailingSince?->format('H:i'))->toBe('15:00');

    // The stick is back: its folder is made, and both backups go there.
    File::ensureDirectoryExists($usb);
    $this->travelTo(CarbonImmutable::parse('2026-11-20 16:20'));
    $this->artisan('shop:backup')->expectsOutputToContain('Copied 2 backup(s)')->assertSuccessful();

    expect(($this->names)($copies))->toBe(($this->names)($this->folder))
        ->and(($this->names)($copies))->toHaveCount(2);

    $status = BackupStatus::read();
    expect($status->copyFolder)->toBe($copies)
        ->and($status->copyAt?->format('H:i'))->toBe('16:20')
        ->and($status->copyError)->toBeNull()
        ->and($status->copyFailingSince)->toBeNull();

    // The copy folder is thinned out the same way.
    File::put($copies.DIRECTORY_SEPARATOR.'shop-2026-10-01-120000.sqlite', 'old');
    $this->artisan('shop:backup', ['--days' => 1])->assertSuccessful();
    expect(($this->names)($copies))->not->toContain('shop-2026-10-01-120000.sqlite');
});

test('a backup for this computer only leaves the copy folder to the next run', function () {
    $usb = $this->copies.DIRECTORY_SEPARATOR.'usb';
    $copies = $usb.DIRECTORY_SEPARATOR.'Shop Ledger';
    config(['shop.backup.copy_to' => $copies]);

    // Before an update, with the USB stick out: the update may go ahead.
    $this->artisan('shop:backup', ['--now' => true, '--local' => true])
        ->expectsOutputToContain('wait for the next run')
        ->assertSuccessful();
    expect(($this->names)($this->folder))->toHaveCount(1)
        ->and(is_dir($usb))->toBeFalse()
        ->and(BackupStatus::read()->copyError)->toBeNull();

    // A copy that was already failing keeps failing since the same time.
    $this->travelTo(CarbonImmutable::parse('2026-11-20 15:10'));
    $this->artisan('shop:backup')->assertFailed();
    $this->travelTo(CarbonImmutable::parse('2026-11-20 15:20'));
    $this->artisan('shop:backup', ['--now' => true, '--local' => true])->assertSuccessful();

    $status = BackupStatus::read();
    expect($status->copyError)->toBe("The folder {$copies} can't be reached.")
        ->and($status->copyFailingSince?->format('H:i'))->toBe('15:10')
        ->and($status->checkedAt?->format('H:i'))->toBe('15:20');

    // The next ordinary run copies what is missing.
    File::ensureDirectoryExists($usb);
    $this->travelTo(CarbonImmutable::parse('2026-11-20 15:30'));
    $this->artisan('shop:backup')->expectsOutputToContain('Copied 2 backup(s)')->assertSuccessful();
    expect(($this->names)($copies))->toBe(($this->names)($this->folder));
});

test('a backup that fails is written down with the time it started failing', function () {
    // A folder where the half-made backup would go makes SQLite fail.
    File::ensureDirectoryExists($this->folder.DIRECTORY_SEPARATOR.'shop-2026-11-20-150000.sqlite.part');

    $this->artisan('shop:backup')->assertFailed();

    $status = BackupStatus::read();
    expect($status->backupError)->not->toBeNull()
        ->and($status->backupFailingSince?->format('H:i'))->toBe('15:00')
        ->and($status->backupFile)->toBeNull();

    $this->travelTo(CarbonImmutable::parse('2026-11-20 15:10'));
    $this->artisan('shop:backup')->assertSuccessful();

    $status = BackupStatus::read();
    expect($status->backupError)->toBeNull()
        ->and($status->backupFailingSince)->toBeNull()
        ->and($status->backupFile)->toBe('shop-2026-11-20-151000.sqlite');
});

test('a damaged or cut-off database file fails the check that every new backup goes through', function () {
    $this->artisan('shop:backup')->assertSuccessful();
    $good = $this->folder.DIRECTORY_SEPARATOR.'shop-2026-11-20-150000.sqlite';
    expect(BackupDatabase::problemIn($good))->toBeNull();

    // Cut off halfway, as when the PC loses power during a copy.
    $cut = $this->copies.DIRECTORY_SEPARATOR.'cut.sqlite';
    File::ensureDirectoryExists($this->copies);
    File::put($cut, substr((string) file_get_contents($good), 0, 600));
    expect(BackupDatabase::problemIn($cut))->not->toBeNull();

    // Whole on the outside, damaged inside: SQLite answers with what is wrong.
    $damaged = $this->copies.DIRECTORY_SEPARATOR.'damaged.sqlite';
    $pdo = new PDO('sqlite:'.$damaged);
    $pdo->exec('CREATE TABLE notes (id INTEGER PRIMARY KEY, note TEXT)');
    $insert = $pdo->prepare('INSERT INTO notes (note) VALUES (?)');
    foreach (range(1, 500) as $i) {
        $insert->execute([str_repeat('x', 200)]);
    }
    $insert = null;
    $pdo = null;
    File::put($damaged, substr_replace((string) file_get_contents($damaged), str_repeat("\xFF", 4096), 4096 * 2, 4096));
    expect(BackupDatabase::problemIn($damaged))->not->toBeNull();

    // Not a database at all, or not there.
    File::put($this->copies.DIRECTORY_SEPARATOR.'text.sqlite', str_repeat('not a database ', 100));
    expect(BackupDatabase::problemIn($this->copies.DIRECTORY_SEPARATOR.'text.sqlite'))->not->toBeNull()
        ->and(BackupDatabase::problemIn($this->copies.DIRECTORY_SEPARATOR.'missing.sqlite'))->toBe('the file is missing')
        ->and(is_file($this->copies.DIRECTORY_SEPARATOR.'missing.sqlite'))->toBeFalse();
});

test('the backup explains itself when there is no database file', function () {
    config(['database.connections.sqlite.database' => ':memory:']);

    $this->artisan('shop:backup')->assertFailed();
});

test('the scheduler checks for a backup every ten minutes', function () {
    $this->app->make(Kernel::class)->all();

    $events = collect($this->app->make(Schedule::class)->events())
        ->filter(fn ($event): bool => str_contains((string) $event->command, 'shop:backup'));

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('*/10 * * * *');
});

test('the warnings wait out short hiccups, then say what is wrong', function () {
    $now = CarbonImmutable::now();
    $status = new BackupStatus(
        checkedAt: $now,
        backupAt: $now->subMinutes(5),
        backupError: 'disk full',
        backupFailingSince: $now->subMinutes(20),
        copyFolder: 'G:\My Drive\Shop Ledger',
        copyError: "The folder G:\My Drive\Shop Ledger can't be reached.",
        copyFailingSince: $now->subMinutes(90),
    );

    expect($status->problems())->toBe([]);

    // Failing for 35 and 105 minutes: only the backup is reported.
    $this->travel(15)->minutes();
    expect($status->problems())->toBe(['Backups have been failing since 14:40: disk full']);

    // 35 minutes without a check, the copy out of reach for over 2 hours.
    $this->travel(20)->minutes();
    expect($status->problems())->toBe([
        'Backups stopped: the last check was 15:00. Restart the computer. If this message stays, ask whoever set up Shop Ledger.',
        'Backups have been failing since 14:40: disk full',
        'Backups have not reached G:\My Drive\Shop Ledger since 13:30. Is Google Drive running, or the USB stick plugged in?',
    ]);
});

test('work newer than a day-old backup is reported even when the checks still run', function () {
    $now = CarbonImmutable::now();
    $status = new BackupStatus(checkedAt: $now, backupAt: $now->subDays(2));

    expect($status->problems($now->subDays(3)))->toBe([])
        ->and($status->problems($now->subHour()))->toBe(['The newest backup is from 18 Nov 15:00, and the work since then is not in a backup yet.']);
});

test('a broken status file counts as never run', function () {
    File::ensureDirectoryExists($this->folder);
    File::put(BackupStatus::path(), '{not json');

    expect(BackupStatus::read()->checkedAt)->toBeNull()
        ->and(BackupStatus::read()->problems())->toBe(['Backups have not run on this computer yet. Restart the computer. If this message stays, ask whoever set up Shop Ledger.']);
});

test('the owner is warned on the dashboard when backups stop, and no one else is', function () {
    config(['shop.backup.monitor' => true]);
    $owner = owner();

    $this->actingAs($owner)->get(route('dashboard'))
        ->assertSee('Backups need attention')
        ->assertSee('Backups have not run on this computer yet.')
        ->assertDontSee('Nothing needs your attention today.');

    $this->actingAs(cashier())->get(route('dashboard'))->assertDontSee('Backups need attention');
    $this->actingAs(admin())->get(route('dashboard'))->assertDontSee('Backups need attention');

    $this->artisan('shop:backup')->assertSuccessful();
    $this->actingAs($owner)->get(route('dashboard'))
        ->assertDontSee('Backups need attention')
        ->assertSee('Nothing needs your attention today.');

    $this->travel(31)->minutes();
    $this->actingAs($owner)->get(route('dashboard'))->assertSee('Backups stopped: the last check was 15:00.');
});

test('no backup warnings where no scheduler runs them: development and the demo', function () {
    $owner = owner();

    $this->actingAs($owner)->get(route('dashboard'))->assertDontSee('Backups need attention');

    config(['shop.backup.monitor' => true, 'demo.enabled' => true]);
    Setting::put(Demo::DATA_SETTING, '1');

    $this->actingAs($owner)->get(route('dashboard'))->assertDontSee('Backups need attention');
    $this->actingAs($owner)->get(route('shop-settings'))->assertDontSee('Newest backup')->assertDontSee('Phones and tablets');
});

test('the shop details page shows the backups and where phones find the shop', function () {
    config(['shop.backup.monitor' => true, 'shop.backup.copy_to' => $this->copies, 'shop.server.host' => '0.0.0.0']);
    $this->artisan('shop:backup')->assertSuccessful();
    $this->app->instance(LanAddresses::class, new class extends LanAddresses
    {
        public function ipv4(): array
        {
            return ['192.168.1.23'];
        }
    });
    $owner = owner();

    $this->actingAs($owner)->get('http://localhost:8000/shop-settings')
        ->assertSeeInOrder(['Newest backup', '15:00', 'Copies in', $this->copies, 'up to date at 15:00'])
        ->assertSee('Backups are working.')
        ->assertSee('Phones and tablets')
        ->assertSee('http://192.168.1.23:8000')
        ->assertSee('<svg', false);

    // Opened on a phone, it shows the address that phone already uses.
    $this->actingAs($owner)->get('http://192.168.1.50:8000/shop-settings')->assertSee('http://192.168.1.50:8000');

    // Served to this computer only: phones can't open it, and the page says so.
    config(['shop.server.host' => '127.0.0.1', 'shop.backup.copy_to' => null]);
    $this->artisan('shop:backup')->assertSuccessful();
    $this->actingAs($owner)->get('http://localhost:8000/shop-settings')
        ->assertSee('Only this computer can open Shop Ledger.')
        ->assertDontSee('http://192.168.1.23:8000')
        ->assertSee('The backups are only on this computer');
});

test('only private network addresses count as the shop computer\'s', function () {
    expect(LanAddresses::isPrivateIpv4('192.168.1.23'))->toBeTrue()
        ->and(LanAddresses::isPrivateIpv4('10.0.0.5'))->toBeTrue()
        ->and(LanAddresses::isPrivateIpv4('172.20.1.1'))->toBeTrue()
        ->and(LanAddresses::isPrivateIpv4('127.0.0.1'))->toBeFalse()
        ->and(LanAddresses::isPrivateIpv4('169.254.10.10'))->toBeFalse()
        ->and(LanAddresses::isPrivateIpv4('8.8.8.8'))->toBeFalse()
        ->and(LanAddresses::isPrivateIpv4('fe80::1'))->toBeFalse();
});

test('phones are shown the Wi-Fi or cable address, not a virtual adapter\'s', function () {
    // What net_get_interfaces() gave on a Windows computer with Hyper-V,
    // plus a Linux Docker bridge, a VirtualBox switch and a VPN tunnel.
    $interfaces = [
        '{A4953111}' => ['description' => 'Realtek Gaming 2.5GbE Family Controller', 'up' => false, 'unicast' => [['address' => '169.254.146.155']]],
        '{308D8E2F}' => ['description' => 'Hyper-V Virtual Ethernet Adapter', 'up' => true, 'unicast' => [['address' => '172.28.32.1']]],
        '{E4EB7BE7}' => ['description' => 'VirtualBox Host-Only Ethernet Adapter', 'up' => true, 'unicast' => [['address' => '192.168.56.1']]],
        '{D83B3EB4}' => ['description' => 'Software Loopback Interface 1', 'up' => true, 'unicast' => [['address' => '127.0.0.1']]],
        'docker0' => ['up' => true, 'unicast' => [['address' => '172.17.0.1']]],
        '{9F2C1A00}' => ['description' => 'WireGuard Tunnel', 'up' => true, 'unicast' => [['address' => '10.8.0.2']]],
        '{C0FFEE00}' => ['description' => 'Intel(R) Ethernet Connection', 'up' => true, 'unicast' => [['address' => '192.168.0.10']]],
        '{D31D8D10}' => ['description' => 'TP-Link Wi-Fi 6 PCIe Adapter', 'up' => true, 'unicast' => [['address' => 'fe80::1'], ['address' => '192.168.0.9']]],
        // The network card of a computer that is itself a virtual machine.
        '{5B1E0C11}' => ['description' => 'Microsoft Hyper-V Network Adapter', 'up' => true, 'unicast' => [['address' => '10.1.0.4']]],
    ];

    // The range home and shop routers hand out first, in number order.
    expect(LanAddresses::fromInterfaces($interfaces))->toBe(['192.168.0.9', '192.168.0.10', '10.1.0.4']);
});
