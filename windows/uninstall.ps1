<#
Takes Shop Ledger off this computer: stops it, and removes its start at
sign-in, its desktop icon and its firewall rule. The shop's data stays in
the folder (the database, the backups, the photos): keep it, or delete the
folder by hand once you are sure. Install.cmd in that folder puts it all
back.

The options are for tests; without them it asks first.
#>
param(
    [switch]$Yes,
    [switch]$NoAdmin,
    [string]$StartupFolder = '',
    [string]$DesktopFolder = ''
)

. (Join-Path $PSScriptRoot 'common.ps1')

trap {
    Write-ShopLog ('Uninstall: stopped: ' + $_.Exception.Message)
    Stop-ShopWithError ('Uninstall stopped: ' + $_.Exception.Message)
}

Write-Host 'Take Shop Ledger off this computer' -ForegroundColor Cyan
Write-Host ('Folder: ' + $ShopRoot)

if (-not $Yes) {
    Write-Host ''
    Write-Host 'This stops Shop Ledger and removes its start at sign-in, its desktop icon and its firewall rule.'
    Write-Host 'The data stays in this folder, with the backups: delete the folder yourself only when you are sure.'
    $confirm = Read-Host 'Type YES to go ahead'

    if ($confirm -cne 'YES') {
        Write-Host 'Nothing was changed.'
        exit 0
    }
}

$null = Stop-Shop
Write-ShopOk 'Stopped.'

if (-not $StartupFolder) {
    $StartupFolder = [Environment]::GetFolderPath('Startup')
}

if (-not $DesktopFolder) {
    $DesktopFolder = [Environment]::GetFolderPath('Desktop')
}

$shell = New-Object -ComObject WScript.Shell

# Only this folder's shortcuts: another copy of Shop Ledger keeps its own.
$startup = Join-Path $StartupFolder 'Shop Ledger.lnk'

if ((Test-Path -LiteralPath $startup) -and $shell.CreateShortcut($startup).Arguments.ToLowerInvariant().Contains($ShopRoot.ToLowerInvariant() + '\')) {
    Remove-Item -LiteralPath $startup -Force
    Write-ShopOk 'It no longer starts at sign-in.'
}

$port = 8000
$settings = Read-ShopEnv

if ($settings['SHOP_PORT']) {
    $port = [int]$settings['SHOP_PORT']
}

foreach ($name in 'Shop Ledger.lnk', 'Shop Ledger.url') {
    $icon = Join-Path $DesktopFolder $name

    if (-not (Test-Path -LiteralPath $icon)) {
        continue
    }

    if ($name.EndsWith('.lnk')) {
        $points = $shell.CreateShortcut($icon).Arguments
    } else {
        $points = [System.IO.File]::ReadAllText($icon)
    }

    if ($points -match ('localhost:{0}(\D|$)' -f $port)) {
        Remove-Item -LiteralPath $icon -Force
        Write-ShopOk 'The desktop icon is gone.'
    }
}

if (-not $NoAdmin -and (Get-NetFirewallRule -DisplayName 'Shop Ledger' -ErrorAction SilentlyContinue)) {
    Write-ShopNote 'Windows asks for permission next, to remove the firewall rule.'

    try {
        $arguments = '-NoProfile -ExecutionPolicy Bypass -File "{0}" -Remove' -f (Join-Path $PSScriptRoot 'admin-setup.ps1')
        $admin = Start-Process -FilePath $ShopPowerShell -ArgumentList $arguments -Verb RunAs -Wait -PassThru

        if ($admin.ExitCode -eq 0) {
            Write-ShopOk 'The firewall rule is gone.'
        } else {
            Write-ShopWarning 'The firewall rule could not be removed. It only lets the shop Wi-Fi reach Shop Ledger''s port.'
        }
    } catch {
        Write-ShopWarning 'Permission was not given, so the firewall rule stays. It only lets the shop Wi-Fi reach Shop Ledger''s port.'
    }
}

Write-ShopLog 'Uninstall: taken off this computer; the data stays.'
Write-Host ''
Write-Host 'Shop Ledger is off this computer.' -ForegroundColor Green
Write-Host ('   The data is still in {0}, with the backups.' -f $ShopRoot)
Write-Host '   To put it back: Install.cmd in that folder. To remove it for good: delete the folder.'
Write-Host '   If Install.cmd kept this computer awake, Settings > System > Power changes that back.'
