<#
Puts a backup back. It lists the backups (this computer's and the second
copy's), checks the chosen one, keeps the current data aside in
storage\app\before-restore-<time>, and starts Shop Ledger again.

The options are for automated use; without them it asks.
#>
param(
    [string]$Backup = '',
    [switch]$Yes,
    [switch]$NoStart
)

. (Join-Path $PSScriptRoot 'common.ps1')

trap {
    Write-ShopLog ('Restore: stopped: ' + $_.Exception.Message)
    Stop-ShopWithError ("Restore stopped: {0}`nThe data from before, if it was moved, is in a storage\app\before-restore folder." -f $_.Exception.Message)
}

Write-Host 'Put back a Shop Ledger backup' -ForegroundColor Cyan

$php = Get-ShopPhp
Use-ShopPhpIni
$settings = Read-ShopEnv

if (-not $Backup) {
    $folders = @(Join-Path $ShopRoot 'storage\app\backups')

    if ($settings['BACKUP_COPY_TO']) {
        $folders += $settings['BACKUP_COPY_TO']
    }

    # The same backup in both folders is listed once (this computer's copy).
    $found = foreach ($folder in $folders) {
        if (Test-Path -LiteralPath $folder) {
            Get-ChildItem -LiteralPath $folder -Filter 'shop-*.sqlite' -File | Where-Object { $_.Name -match '^shop-\d{4}-\d{2}-\d{2}-\d{6}\.sqlite$' }
        }
    }

    $list = @($found | Group-Object Name | ForEach-Object { $_.Group[0] } | Sort-Object Name -Descending | Select-Object -First 30)

    if ($list.Count -eq 0) {
        Stop-ShopWithError 'There are no backups yet.'
    }

    Write-Host ''
    Write-Host 'Backups, newest first:'

    for ($i = 0; $i -lt $list.Count; $i++) {
        Write-Host ('  {0,2}.  {1}   {2:N1} MB   {3}' -f ($i + 1), (Format-ShopBackupName $list[$i].Name), ($list[$i].Length / 1MB), $list[$i].DirectoryName)
    }

    Write-Host ''
    $pick = (Read-Host 'Number of the backup to put back (Enter: cancel)').Trim()

    if (-not $pick) {
        Write-Host 'Nothing was changed.'
        exit 0
    }

    $number = 0

    if (-not [int]::TryParse($pick, [ref]$number) -or $number -lt 1 -or $number -gt $list.Count) {
        Stop-ShopWithError 'That is not a number from the list. Nothing was changed.'
    }

    $Backup = $list[$number - 1].FullName
}

if (-not (Test-Path -LiteralPath $Backup)) {
    Stop-ShopWithError ('{0} is not there. Nothing was changed.' -f $Backup)
}

$previous = $ErrorActionPreference
$ErrorActionPreference = 'Continue'
$answer = & $php $ShopArtisan shop:check-backup $Backup 2>&1
$healthy = $LASTEXITCODE -eq 0
$ErrorActionPreference = $previous

if (-not $healthy) {
    Stop-ShopWithError ("This backup is damaged, so it can't be put back. Choose another one.`n" + ($answer -join "`n"))
}

$name = Format-ShopBackupName (Split-Path -Leaf $Backup)

if (-not $Yes) {
    Write-Host ''
    Write-Host ('This puts back the data as it was on {0}.' -f $name) -ForegroundColor Yellow
    Write-Host 'Everything entered after that is gone from Shop Ledger. The current data is kept aside, in case you change your mind.'
    $confirm = Read-Host 'Type YES to go ahead'

    if ($confirm -cne 'YES') {
        Write-Host 'Nothing was changed.'
        exit 0
    }
}

$null = Stop-Shop

$aside = Join-Path $ShopRoot ('storage\app\before-restore-' + (Get-Date -Format 'yyyy-MM-dd-HHmmss'))
New-Item -ItemType Directory -Force -Path $aside | Out-Null
$database = Join-Path $ShopRoot 'database\database.sqlite'

# The -wal and -shm files belong to the current database: left behind, they
# would be applied to the backup.
foreach ($suffix in '', '-wal', '-shm') {
    if (Test-Path -LiteralPath ($database + $suffix)) {
        Move-Item -LiteralPath ($database + $suffix) -Destination $aside
    }
}

Copy-Item -LiteralPath $Backup -Destination $database

# A backup from before an update gets the newer tables.
Invoke-ShopArtisan migrate --force --no-interaction
Write-ShopLog ('Restore: put back {0}; the data before is in {1}' -f $Backup, $aside)

Write-Host ''
Write-Host ('Put back the data of {0}.' -f $name) -ForegroundColor Green
Write-Host ('The data from before is in {0}' -f $aside)

if ($NoStart) {
    exit 0
}

Start-ShopHidden
$port = 8000

if ($settings['SHOP_PORT']) {
    $port = [int]$settings['SHOP_PORT']
}

if (Test-ShopUp $port 60) {
    Write-Host ('Shop Ledger is running again: http://localhost:{0}' -f $port) -ForegroundColor Green
} else {
    Stop-ShopWithError 'Shop Ledger did not start. The reason is in storage\logs\windows.log and storage\logs\laravel.log.'
}
