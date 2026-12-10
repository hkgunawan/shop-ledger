<#
Puts a newer Shop Ledger over an installed one, and keeps everything that
belongs to the shop: .env, the database, the backups, the photos and the
logs. Run it from the NEW unzipped package (Update.cmd there), not from
the installed folder.

Order: stop, back up (no backup, no update), copy the new version, update
the database, start, check that it answers.
#>
param(
    [string]$Target = 'C:\ShopLedger',
    [switch]$NoStart
)

. (Join-Path $PSScriptRoot 'common.ps1')

trap {
    Write-ShopLog ('Update: stopped: ' + $_.Exception.Message)
    Stop-ShopWithError ("Update stopped: {0}`nFix that, then run Update.cmd again: it carries on where it stopped. The backup from before the update is in storage\app\backups." -f $_.Exception.Message)
}

$package = $ShopRoot

function Copy-ShopFolder([string]$From, [string]$To, [string[]]$Keep = @()) {
    # /MIR makes the folder exactly the new one. /XJ never follows or
    # removes a junction (public\storage points at the photos); /XD keeps
    # folders that belong to the shop.
    $arguments = @($From, $To, '/MIR', '/XJ', '/R:2', '/W:2', '/NFL', '/NDL', '/NJH', '/NJS', '/NP')

    if ($Keep.Count -gt 0) {
        $arguments += '/XD'
        $arguments += $Keep
    }

    & robocopy.exe @arguments | Out-Null

    if ($LASTEXITCODE -ge 8) {
        throw ('Copying {0} failed (robocopy exit code {1}).' -f $From, $LASTEXITCODE)
    }
}

Write-Host 'Shop Ledger update' -ForegroundColor Cyan

if (-not (Test-Path -LiteralPath (Join-Path $Target 'artisan')) -or -not (Test-Path -LiteralPath (Join-Path $Target '.env'))) {
    if ($PSBoundParameters.ContainsKey('Target')) {
        Stop-ShopWithError ('No installed Shop Ledger in {0}. Nothing was changed.' -f $Target)
    }

    $Target = (Read-Host ('   Shop Ledger is not in {0}. Which folder is it in?' -f $Target)).Trim().Trim('"')

    if (-not $Target -or -not (Test-Path -LiteralPath (Join-Path $Target '.env'))) {
        Stop-ShopWithError 'No installed Shop Ledger there. Nothing was changed.'
    }
}

$Target = [System.IO.Path]::GetFullPath($Target).TrimEnd('\')

if ($Target -eq $package) {
    Stop-ShopWithError 'Run this from the new package (its own Update.cmd), not from the installed folder.'
}

$newVersion = 'unknown'

if (Test-Path -LiteralPath (Join-Path $package 'VERSION')) {
    $newVersion = ([System.IO.File]::ReadAllText((Join-Path $package 'VERSION'))).Trim()
}

Write-Host ('From: {0} (version {1})' -f $package, $newVersion)
Write-Host ('To:   {0}' -f $Target)

Set-ShopRoot $Target

Write-ShopStep 'Stopping Shop Ledger'
$null = Stop-Shop
Write-ShopOk 'Stopped.'

Write-ShopStep 'Backing up first'

try {
    # This computer's backup is what an update needs; a Google Drive that
    # is offline gets its copy on a later run.
    Invoke-ShopArtisan shop:backup --now --local --no-interaction
} catch {
    Start-ShopHidden
    Stop-ShopWithError 'The backup failed, so nothing was updated. Shop Ledger is running again as before.'
}

Write-ShopStep 'Copying the new version'

foreach ($folder in 'app', 'bootstrap', 'config', 'database\migrations', 'database\seeders', 'database\factories', 'lang', 'resources', 'routes', 'vendor', 'windows', 'php') {
    $from = Join-Path $package $folder

    if (Test-Path -LiteralPath $from) {
        Copy-ShopFolder $from (Join-Path $Target $folder)
    }
}

# public\storage is the link to the photos: never replaced, never followed.
Copy-ShopFolder (Join-Path $package 'public') (Join-Path $Target 'public') @((Join-Path $Target 'public\storage'), (Join-Path $package 'public\storage'))

foreach ($file in 'artisan', 'composer.json', 'composer.lock', 'package.json', '.env.example', 'README.md', 'VERSION', 'Install.cmd', 'Update.cmd', 'Restore.cmd', 'Uninstall.cmd') {
    $from = Join-Path $package $file

    if (Test-Path -LiteralPath $from) {
        Copy-Item -LiteralPath $from -Destination (Join-Path $Target $file) -Force
    }
}

Write-ShopOk 'Copied.'

Write-ShopStep 'Updating'
$php = Get-ShopPhp
Write-ShopPhpIni $php
Use-ShopPhpIni
& $php (Join-Path $Target 'windows\check-php.php')

if ($LASTEXITCODE -ne 0) {
    Stop-ShopWithError 'The new version needs a PHP this computer does not have. The backup from before the update is in storage\app\backups.'
}

Invoke-ShopArtisan migrate --force --no-interaction
Update-ShopSessionLength

if (-not (Test-Path -LiteralPath (Join-Path $Target 'public\storage'))) {
    Invoke-ShopArtisan storage:link --no-interaction
}

Invoke-ShopArtisan optimize --no-interaction
Write-ShopOk 'The database and the caches are up to date.'

if ($NoStart) {
    Write-Host ''
    Write-Host 'Updated. It starts at the next sign-in.' -ForegroundColor Green
    exit 0
}

Write-ShopStep 'Starting'
Start-ShopHidden
$port = 8000
$settings = Read-ShopEnv

if ($settings['SHOP_PORT']) {
    $port = [int]$settings['SHOP_PORT']
}

if (-not (Test-ShopUp $port 60)) {
    Stop-ShopWithError 'Shop Ledger did not start after the update. The reason is in storage\logs\windows.log and storage\logs\laravel.log. The backup from before the update is in storage\app\backups.'
}

Write-Host ''
Write-Host ('Updated to version {0}, and running: http://localhost:{1}' -f $newVersion, $port) -ForegroundColor Green
