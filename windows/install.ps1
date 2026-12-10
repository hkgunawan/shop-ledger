<#
Sets up Shop Ledger on this Windows computer: PHP settings, the database,
the owner account, backups, starting with Windows and, if wanted, phones on
the shop Wi-Fi. Run it with Install.cmd from the folder where Shop Ledger
will stay, such as C:\ShopLedger.

Run it again at any time to change those settings: it keeps the data, the
accounts and every answer given before.

The options are for automated installs and tests; without them it asks.
-Unattended never asks: it takes the options and the earlier answers, and
stops when an answer is missing. The owner's password then comes from the
SHOP_OWNER_PASSWORD environment variable.
#>
param(
    [string]$OwnerUsername = '',
    [string]$OwnerName = '',
    [string]$BackupCopyTo = '',
    [ValidateSet('', 'yes', 'no')]
    [string]$Phones = '',
    [ValidateSet('', 'yes', 'no')]
    [string]$StayAwake = '',
    [int]$Port = 0,
    [switch]$Unattended,
    [switch]$NoShortcuts,
    [switch]$NoAdmin,
    [switch]$NoStart,
    [string]$StartupFolder = '',
    [string]$DesktopFolder = ''
)

. (Join-Path $PSScriptRoot 'common.ps1')

trap {
    Write-ShopLog ('Install: stopped: ' + $_.Exception.Message)
    Stop-ShopWithError ("Setup stopped: {0}`nNothing is lost. Fix that, then run Install.cmd again." -f $_.Exception.Message)
}

function Read-ShopAnswer([string]$Question, [string]$Default = '') {
    if ($Unattended) {
        if ($Default) {
            return $Default
        }

        throw ('no answer for "{0}" (-Unattended).' -f $Question)
    }

    $prompt = '   ' + $Question

    if ($Default) {
        $prompt += ' [' + $Default + ']'
    }

    $answer = Read-Host $prompt

    if ([string]::IsNullOrWhiteSpace($answer)) {
        return $Default
    }

    return $answer.Trim()
}

function Read-ShopYesNo([string]$Question, [bool]$Default) {
    if ($Unattended) {
        return $Default
    }

    $hint = 'y/N'

    if ($Default) {
        $hint = 'Y/n'
    }

    while ($true) {
        $answer = Read-Host ('   {0} [{1}]' -f $Question, $hint)

        if ([string]::IsNullOrWhiteSpace($answer)) {
            return $Default
        }

        switch -Regex ($answer.Trim()) {
            '^(y|yes|ya)$' { return $true }
            '^(n|no|tidak)$' { return $false }
        }
    }
}

# Runs check-php.php: exit code and text.
function Test-ShopPhpReady([string]$Php) {
    $previous = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'

    try {
        $output = & $Php (Join-Path $PSScriptRoot 'check-php.php') 2>&1

        return @{ Code = $LASTEXITCODE; Text = (@($output) -join ' ') }
    } finally {
        $ErrorActionPreference = $previous
    }
}

# Google Drive for desktop shows the drive as a letter, with "My Drive"
# (or "Drive Saya" in Indonesian) inside.
function Find-ShopGoogleDrive {
    foreach ($drive in [System.IO.DriveInfo]::GetDrives()) {
        foreach ($name in 'My Drive', 'Drive Saya') {
            $folder = Join-Path $drive.RootDirectory.FullName $name

            if (Test-Path -LiteralPath $folder) {
                return Join-Path $folder 'Shop Ledger backups'
            }
        }
    }

    return ''
}

# The folder for the second copy, as BACKUP_COPY_TO takes it ('' for none).
function ConvertTo-ShopCopyFolder([string]$Folder) {
    $Folder = $Folder.Trim().Trim('"').TrimEnd('\')

    if ($Folder -eq '' -or $Folder -eq '-') {
        return ''
    }

    # A whole drive, such as a USB stick: a folder on it.
    if ($Folder -match '^[A-Za-z]:$') {
        return $Folder + '\Shop Ledger backups'
    }

    if ($Folder -notmatch '^([A-Za-z]:\\|\\\\)') {
        throw ('"{0}" is not a full folder path, such as E:\Shop Ledger backups.' -f $Folder)
    }

    if (([System.IO.Path]::GetFullPath($Folder) + '\').StartsWith($ShopRoot + '\', [System.StringComparison]::OrdinalIgnoreCase)) {
        throw 'The second copy must be outside the Shop Ledger folder, on another disk or in Google Drive.'
    }

    return $Folder
}

function Find-ShopEdge {
    foreach ($base in ${env:ProgramFiles(x86)}, $env:ProgramFiles, $env:LOCALAPPDATA) {
        if ($base) {
            $edge = Join-Path $base 'Microsoft\Edge\Application\msedge.exe'

            if (Test-Path -LiteralPath $edge) {
                return $edge
            }
        }
    }

    return ''
}

function New-ShopShortcut([string]$Path, [string]$Target, [string]$Arguments, [string]$Icon, [int]$WindowStyle) {
    $shell = New-Object -ComObject WScript.Shell
    $link = $shell.CreateShortcut($Path)
    $link.TargetPath = $Target
    $link.Arguments = $Arguments
    $link.WorkingDirectory = $ShopRoot
    $link.WindowStyle = $WindowStyle

    if ($Icon -and (Test-Path -LiteralPath $Icon)) {
        $link.IconLocation = $Icon + ',0'
    }

    $link.Save()
}

Write-Host 'Shop Ledger setup' -ForegroundColor Cyan
Write-Host ('Folder: ' + $ShopRoot)

# --- Where it is -----------------------------------------------------------

if ($ShopRoot.StartsWith('\\')) {
    Stop-ShopWithError 'This folder is on another computer. Copy it to C:\ShopLedger and run Install.cmd there.'
}

if ($ShopRoot -match '(?i)\\(OneDrive[^\\]*|Google Drive|My Drive|Drive Saya|Shared drives|Drive bersama|Dropbox)(\\|$)') {
    Stop-ShopWithError ("This folder is synced to the cloud, and a database in a synced folder can break.`nMove the folder to C:\ShopLedger and run Install.cmd there.")
}

if ($ShopRoot -match '(?i)^[A-Z]:\\Program Files') {
    Stop-ShopWithError 'Programs in Program Files may not write their own data. Move the folder to C:\ShopLedger and run Install.cmd there.'
}

$driveType = ([System.IO.DriveInfo]($ShopRoot.Substring(0, 3))).DriveType

if ($driveType -eq 'Removable' -or $driveType -eq 'Network') {
    Stop-ShopWithError 'This folder is on a USB stick or a network drive. Copy it to C:\ShopLedger first and run Install.cmd there.'
}

if (-not (Test-Path -LiteralPath (Join-Path $ShopRoot 'vendor\autoload.php')) -or -not (Test-Path -LiteralPath (Join-Path $ShopRoot 'public\build\manifest.json'))) {
    Stop-ShopWithError 'This folder is not a whole Shop Ledger package (vendor or public\build is missing). Use the zip that windows\make-package.ps1 makes.'
}

# A downloaded zip marks its files as from the internet, and Windows would
# warn at every double-click on Start.cmd or Restore.cmd.
foreach ($place in $ShopRoot, (Join-Path $ShopRoot 'windows'), (Join-Path $ShopRoot 'php')) {
    if (Test-Path -LiteralPath $place) {
        Get-ChildItem -LiteralPath $place -File -ErrorAction SilentlyContinue | Unblock-File -ErrorAction SilentlyContinue
    }
}

# Changing settings while it runs would leave it on the old ones.
$null = Stop-Shop

# --- PHP -------------------------------------------------------------------

Write-ShopStep 'PHP'
$php = Get-ShopPhp
Write-ShopPhpIni $php
Use-ShopPhpIni
$check = Test-ShopPhpReady $php

# PHP for Windows needs the Microsoft Visual C++ runtime. Most computers
# have it; a fresh Windows may not. Exit code 0xC0000135: a DLL is missing.
if ($check.Code -eq -1073741515) {
    Write-ShopWarning 'PHP could not start: this computer is missing the Microsoft Visual C++ Redistributable.'

    if (-not $Unattended -and (Get-Command winget.exe -ErrorAction SilentlyContinue) -and (Read-ShopYesNo 'Install it now with winget (needs internet)?' $true)) {
        & winget.exe install --id Microsoft.VCRedist.2015+.x64 --exact --accept-package-agreements --accept-source-agreements
        $check = Test-ShopPhpReady $php
    }

    if ($check.Code -eq -1073741515) {
        Stop-ShopWithError 'Install it from https://aka.ms/vs/17/release/vc_redist.x64.exe, then run Install.cmd again.'
    }
}

if ($check.Code -ne 0) {
    Stop-ShopWithError $check.Text
}

Write-ShopOk $check.Text

# Settings cached by an earlier run would hide the ones changed below.
Invoke-ShopArtisan config:clear --no-interaction

# --- Settings --------------------------------------------------------------

Write-ShopStep 'Settings'
$envFile = Join-Path $ShopRoot '.env'
$fresh = -not (Test-Path -LiteralPath $envFile)

if ($fresh) {
    Copy-Item -LiteralPath (Join-Path $ShopRoot '.env.example') -Destination $envFile
}

$current = Read-ShopEnv

if ($Phones -eq '') {
    $usePhones = Read-ShopYesNo 'Will phones or tablets on the shop Wi-Fi open Shop Ledger too?' ($fresh -or $current['SHOP_HOST'] -eq '0.0.0.0')
} else {
    $usePhones = $Phones -eq 'yes'
}

$hostName = '127.0.0.1'

if ($usePhones) {
    $hostName = '0.0.0.0'
}

if ($Port -le 0) {
    $Port = 8000

    if ($current['SHOP_PORT']) {
        $Port = [int]$current['SHOP_PORT']
    }
}

if (-not (Test-ShopPortFree $Port)) {
    $taken = $Port
    $Port = 8001

    while ($Port -lt 8100 -and -not (Test-ShopPortFree $Port)) {
        $Port++
    }

    Write-ShopWarning ('Another program uses port {0}, so Shop Ledger uses {1}.' -f $taken, $Port)
}

$changes = @{ SHOP_HOST = $hostName; SHOP_PORT = [string]$Port; APP_URL = ('http://localhost:{0}' -f $Port) }

if ($fresh) {
    $changes['APP_ENV'] = 'production'
    $changes['APP_DEBUG'] = 'false'
    $changes['APP_LOCALE'] = 'id'
    $changes['LOG_LEVEL'] = 'warning'
}

Set-ShopEnv $changes
Update-ShopSessionLength

if (-not (Read-ShopEnv)['APP_KEY']) {
    Invoke-ShopArtisan key:generate --force --no-interaction
}

Write-ShopOk ('Address on this computer: http://localhost:{0}' -f $Port)

# --- Database --------------------------------------------------------------

Write-ShopStep 'Database'

foreach ($folder in 'storage\app\public', 'storage\framework\cache\data', 'storage\framework\sessions', 'storage\framework\views', 'storage\logs', 'bootstrap\cache') {
    [System.IO.Directory]::CreateDirectory((Join-Path $ShopRoot $folder)) | Out-Null
}

$database = Join-Path $ShopRoot 'database\database.sqlite'

if (-not (Test-Path -LiteralPath $database)) {
    [System.IO.File]::WriteAllBytes($database, [byte[]]@())
    Write-ShopOk 'Made a new, empty database.'
} elseif ((Get-Item -LiteralPath $database).Length -gt 0) {
    # Run again on a shop that has data: a backup before anything changes.
    Invoke-ShopArtisan shop:backup --now --local --no-interaction
}

Invoke-ShopArtisan migrate --force --no-interaction

if (-not (Test-Path -LiteralPath (Join-Path $ShopRoot 'public\storage'))) {
    Invoke-ShopArtisan storage:link --no-interaction
}

# --- Owner account ---------------------------------------------------------

Write-ShopStep 'Owner account'

if ((Invoke-ShopArtisanCode shop:has-owner --no-interaction) -eq 0) {
    Write-ShopOk 'The owner account is there.'
} else {
    $username = $OwnerUsername
    $name = $OwnerName

    for ($try = 1; ; $try++) {
        if ($try -gt 1 -or -not $username) {
            $username = Read-ShopAnswer 'Login name for the owner (one word, such as ibu)' $username
        }

        if ($try -gt 1 -or -not $name) {
            $name = Read-ShopAnswer 'Full name of the owner' $name
        }

        if (-not $env:SHOP_OWNER_PASSWORD) {
            Write-ShopNote 'Now the password, twice: at least 10 characters, with letters and numbers. Nothing shows while you type.'
        }

        if ((Invoke-ShopArtisanCode shop:owner $username $name) -eq 0) {
            break
        }

        if ($Unattended -or $try -ge 3) {
            throw 'the owner account was not made.'
        }

        Write-ShopWarning 'Once more (Enter keeps the name shown in brackets).'
    }
}

# --- Backups ---------------------------------------------------------------

Write-ShopStep 'Backups'
Write-ShopNote 'Shop Ledger backs up by itself every hour while it runs, when something changed.'

if ($PSBoundParameters.ContainsKey('BackupCopyTo')) {
    $copyTo = ConvertTo-ShopCopyFolder $BackupCopyTo
} else {
    # Asked again on a later run, with the earlier answer as the default.
    if ($null -eq $current['BACKUP_COPY_TO']) {
        $suggestion = Find-ShopGoogleDrive
    } else {
        $suggestion = $current['BACKUP_COPY_TO']
    }

    Write-ShopNote 'A second copy on another disk survives a broken computer: a Google Drive folder is best, a USB stick also works.'

    while ($true) {
        try {
            $copyTo = ConvertTo-ShopCopyFolder (Read-ShopAnswer 'Folder for the second copy (type - for none)' $suggestion)
            break
        } catch {
            if ($Unattended) {
                throw
            }

            Write-ShopWarning $_.Exception.Message
        }
    }
}

if ($copyTo) {
    $parent = Split-Path -Parent $copyTo

    if (Test-Path -LiteralPath $parent) {
        [System.IO.Directory]::CreateDirectory($copyTo) | Out-Null
        Write-ShopOk ('Second copy: ' + $copyTo)
    } else {
        Write-ShopWarning ('{0} is not there right now. Is Google Drive running, or the USB stick plugged in? The copies start when it is.' -f $parent)
    }
} else {
    Write-ShopWarning 'No second copy. The owner sees a reminder on the Shop details page.'
}

Set-ShopEnv @{ BACKUP_COPY_TO = $copyTo }

# Every setting is in .env now: cache them, with the routes and pages.
Invoke-ShopArtisan optimize --no-interaction

# The first backup on a new install; on a later run, the copies (the backup
# from before the changes is minutes old).
if ((Invoke-ShopArtisanCode shop:backup --no-interaction) -ne 0) {
    Write-ShopWarning 'The backup or its copy did not work yet; the Shop details page shows why.'
}

# --- Starting with Windows -------------------------------------------------

$edge = Find-ShopEdge

if (-not $NoShortcuts) {
    Write-ShopStep 'Starting with Windows'

    if (-not $StartupFolder) {
        $StartupFolder = [Environment]::GetFolderPath('Startup')
    }

    if (-not $DesktopFolder) {
        $DesktopFolder = [Environment]::GetFolderPath('Desktop')
    }

    $starter = '-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "{0}"' -f (Join-Path $ShopRoot 'windows\start.ps1')
    New-ShopShortcut (Join-Path $StartupFolder 'Shop Ledger.lnk') $ShopPowerShell $starter '' 7
    Write-ShopOk 'Shop Ledger starts by itself when someone signs in to Windows.'

    $icon = Join-Path $ShopRoot 'public\favicon.ico'

    if ($edge) {
        # A window without an address bar, like a program of its own.
        New-ShopShortcut (Join-Path $DesktopFolder 'Shop Ledger.lnk') $edge ('--app=http://localhost:{0}' -f $Port) $icon 1
    } else {
        Write-ShopTextFile (Join-Path $DesktopFolder 'Shop Ledger.url') ("[InternetShortcut]`r`nURL=http://localhost:{0}/`r`nIconFile={1}`r`nIconIndex=0`r`n" -f $Port, $icon)
    }

    Write-ShopOk 'Open it with the Shop Ledger icon on the desktop.'
}

# --- Phones ----------------------------------------------------------------

if ($usePhones -and -not $NoAdmin) {
    Write-ShopStep 'Phones on the shop Wi-Fi'

    $makePrivate = $false
    $public = @(Get-NetConnectionProfile -ErrorAction SilentlyContinue | Where-Object { $_.NetworkCategory -eq 'Public' })

    if ($public.Count -gt 0) {
        Write-ShopNote ('Windows treats the network "{0}" as public, which keeps phones out.' -f (($public | ForEach-Object { $_.Name }) -join '", "'))
        $makePrivate = Read-ShopYesNo 'Is that the shop''s own network? Then it can be marked private.' $true
    }

    # Asked, not just done: on a computer that only tries Shop Ledger out,
    # its own sleep settings should stay.
    if ($StayAwake -eq '') {
        Write-ShopNote 'A computer that sleeps can''t answer phones, and backups wait until it wakes.'
        $awake = Read-ShopYesNo 'Keep this computer awake while it is plugged in? (Yes for the shop computer.)' $true
    } else {
        $awake = $StayAwake -eq 'yes'
    }

    if ($awake) {
        Write-ShopNote 'Windows asks for permission next: a firewall rule for Shop Ledger, and staying awake while plugged in.'
    } else {
        Write-ShopNote 'Windows asks for permission next: a firewall rule for Shop Ledger.'
    }

    $arguments = '-NoProfile -ExecutionPolicy Bypass -File "{0}" -Php "{1}" -Port {2}' -f (Join-Path $PSScriptRoot 'admin-setup.ps1'), $php, $Port

    if ($makePrivate) {
        $arguments += ' -MakePrivate'
    }

    if ($awake) {
        $arguments += ' -StayAwake'
    }

    try {
        $admin = Start-Process -FilePath $ShopPowerShell -ArgumentList $arguments -Verb RunAs -Wait -PassThru

        if ($admin.ExitCode -eq 0) {
            Write-ShopOk 'Phones on the shop Wi-Fi can reach Shop Ledger.'
        } else {
            Write-ShopWarning 'The firewall step did not finish. Run Install.cmd again to retry.'
        }
    } catch {
        Write-ShopWarning 'Permission was not given, so phones may not reach Shop Ledger. Run Install.cmd again to retry.'
    }
}

# --- Start -----------------------------------------------------------------

if ($NoStart) {
    Write-Host ''
    Write-Host 'Set up. It starts at the next sign-in, or now with windows\Start.cmd.' -ForegroundColor Green
    exit 0
}

Write-ShopStep 'Starting'
Start-ShopHidden

if (-not (Test-ShopUp $Port 60)) {
    Stop-ShopWithError 'Shop Ledger did not start. The reason is in storage\logs\windows.log and storage\logs\laravel.log.'
}

Write-ShopOk ('Shop Ledger is running: http://localhost:{0}' -f $Port)

if ($usePhones) {
    $urls = Get-ShopLanUrls $Port

    if ($urls.Count -gt 0) {
        Write-ShopOk ('Phones on the shop Wi-Fi: ' + ($urls -join '   '))
        Write-ShopNote 'The Shop details page shows a QR code for them.'
    }
}

if ($edge -and -not $NoShortcuts -and -not $Unattended) {
    Start-Process -FilePath $edge -ArgumentList ('--app=http://localhost:{0}' -f $Port)
}

Write-Host ''
Write-Host 'Done.' -ForegroundColor Green
Write-Host '   Stop it:             windows\Stop.cmd (it starts again at the next sign-in)'
Write-Host '   Put a backup back:   Restore.cmd'
Write-Host '   Change settings:     run Install.cmd again'
Write-Host '   Take it off:         Uninstall.cmd (the data stays in this folder)'
