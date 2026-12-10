<#
Checks a package from make-package.ps1 the way a shop computer uses it:
install without questions, sign in, back up, put a backup back, update,
stop, uninstall. The GitHub check runs it on a fresh Windows; a developer can run it
on any Windows computer, into a new folder:

    powershell -ExecutionPolicy Bypass -File windows\test-package.ps1 -Zip dist\shop-ledger-....zip -Folder C:\Temp\ShopLedgerTest

-Phones also checks the address phones use (on a computer with a person at
it, Windows then asks about the firewall). -Firewall also runs the
administrator step, so it needs an elevated prompt. Nothing outside
-Folder is changed without them.
#>
param(
    [Parameter(Mandatory = $true)][string]$Zip,
    [Parameter(Mandatory = $true)][string]$Folder,
    [int]$Port = 8765,
    [switch]$Phones,
    [switch]$Firewall
)

$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
Add-Type -AssemblyName System.IO.Compression.FileSystem

$powershell = Join-Path $env:SystemRoot 'System32\WindowsPowerShell\v1.0\powershell.exe'
$password = 'check-password-2026'
$base = 'http://127.0.0.1:{0}' -f $Port
$Folder = [System.IO.Path]::GetFullPath($Folder).TrimEnd('\')
$root = Join-Path $Folder 'ShopLedger'

function Write-Ok([string]$Text) {
    Write-Host ('ok   ' + $Text) -ForegroundColor Green
}

function Assert-Shop([bool]$Condition, [string]$Text) {
    if (-not $Condition) {
        throw ('FAILED: ' + $Text)
    }

    Write-Ok $Text
}

function Invoke-ShopScript([string]$Script, [string[]]$Arguments) {
    Write-Host ''
    Write-Host ('>>> {0} {1}' -f $Script, ($Arguments -join ' ')) -ForegroundColor Cyan
    & $powershell -NoProfile -ExecutionPolicy Bypass -File $Script @Arguments

    if ($LASTEXITCODE -ne 0) {
        throw ('FAILED: {0} ended with exit code {1}' -f $Script, $LASTEXITCODE)
    }
}

function Get-Page([string]$Url, $Session) {
    Invoke-WebRequest -UseBasicParsing -Uri $Url -WebSession $Session -TimeoutSec 20
}

function Test-Up([string]$Url) {
    try {
        return (Invoke-WebRequest -UseBasicParsing -Uri ($Url + '/up') -TimeoutSec 5).StatusCode -eq 200
    } catch {
        return $false
    }
}

# Signs in as the owner and returns the session.
function Enter-Shop([string]$Url = $base, [string]$Text = 'the owner signs in and lands on the dashboard') {
    $session = $null
    $login = Invoke-WebRequest -UseBasicParsing -Uri ($Url + '/login') -SessionVariable session -TimeoutSec 20
    $token = [regex]::Match($login.Content, 'name="_token"[^>]*value="([^"]+)"').Groups[1].Value
    $response = Invoke-WebRequest -UseBasicParsing -Uri ($Url + '/login') -Method Post -WebSession $session -TimeoutSec 20 `
        -Body @{ _token = $token; username = 'owner'; password = $password }
    Assert-Shop ($response.BaseResponse.ResponseUri.AbsolutePath -eq '/dashboard') $Text

    return $session
}

function Get-ShopProcessCount {
    $needle = $root.ToLowerInvariant() + '\'

    @(Get-CimInstance Win32_Process -Filter "Name='php.exe' OR Name='powershell.exe'" |
        Where-Object { $_.ProcessId -ne $PID -and $_.CommandLine -and $_.CommandLine.ToLowerInvariant().Contains($needle) -and $_.CommandLine -notmatch 'test-package\.ps1' }).Count
}

if ((Test-Path -LiteralPath $Folder) -and @(Get-ChildItem -LiteralPath $Folder -Force).Count -gt 0) {
    throw ('Choose a new or empty folder: {0} has files in it.' -f $Folder)
}

foreach ($sub in 'copies', 'startup', 'desktop', 'new') {
    [System.IO.Directory]::CreateDirectory((Join-Path $Folder $sub)) | Out-Null
}

$copies = Join-Path $Folder 'copies\Shop Ledger backups'

try {
    [System.IO.Compression.ZipFile]::ExtractToDirectory([System.IO.Path]::GetFullPath($Zip), $Folder)
    Assert-Shop (Test-Path -LiteralPath (Join-Path $root 'Install.cmd')) 'the zip unpacks to a ShopLedger folder with Install.cmd'

    # --- Install --------------------------------------------------------------

    $phonesAnswer = 'no'

    if ($Phones) {
        $phonesAnswer = 'yes'
    }

    $env:SHOP_OWNER_PASSWORD = $password

    try {
        Invoke-ShopScript (Join-Path $root 'windows\install.ps1') @('-Unattended', '-OwnerUsername', 'owner', '-OwnerName', 'Shop Owner',
            '-BackupCopyTo', $copies, '-Phones', $phonesAnswer, '-Port', [string]$Port, '-NoAdmin',
            '-StartupFolder', (Join-Path $Folder 'startup'), '-DesktopFolder', (Join-Path $Folder 'desktop'))
    } finally {
        Remove-Item Env:SHOP_OWNER_PASSWORD -ErrorAction SilentlyContinue
    }

    Write-Host ''
    Assert-Shop (Test-Up $base) 'it answers on this computer'
    Assert-Shop (Test-Path -LiteralPath (Join-Path $Folder 'startup\Shop Ledger.lnk')) 'the Startup shortcut is there'
    Assert-Shop (@(Get-ChildItem -LiteralPath (Join-Path $Folder 'desktop') -Filter 'Shop Ledger.*').Count -eq 1) 'the desktop shortcut is there'
    Assert-Shop (@(Get-ChildItem -LiteralPath (Join-Path $root 'storage\app\backups') -Filter 'shop-*.sqlite').Count -eq 1) 'the first backup is made'
    Assert-Shop (@(Get-ChildItem -LiteralPath $copies -Filter 'shop-*.sqlite').Count -eq 1) 'and copied to the second folder'

    $status = Get-Content -Raw -LiteralPath (Join-Path $root 'storage\app\backups\status.json') | ConvertFrom-Json
    Assert-Shop ($null -eq $status.backup_error -and $null -eq $status.copy_error) 'the backup status has no errors'

    $session = Enter-Shop
    $details = Get-Page ($base + '/shop-settings') $session
    Assert-Shop ($details.Content.Contains('Cadangan terbaru')) 'Shop details shows the backups, in Indonesian'

    if ($Phones) {
        $addresses = @(Get-NetIPAddress -AddressFamily IPv4 | Where-Object { $_.IPAddress -match '^(10\.|192\.168\.|172\.(1[6-9]|2[0-9]|3[01])\.)' } | ForEach-Object { $_.IPAddress })
        Assert-Shop ($addresses.Count -gt 0) ('this computer has a network address ({0})' -f ($addresses -join ', '))
        $shown = @($addresses | Where-Object { $details.Content.Contains(('http://{0}:{1}' -f $_, $Port)) })
        Assert-Shop ($shown.Count -gt 0 -and $details.Content.Contains('<svg')) 'Shop details shows the phone address with a QR code'
        Assert-Shop (Test-Up ('http://{0}:{1}' -f $shown[0], $Port)) 'it answers on that address'
        $null = Enter-Shop ('http://{0}:{1}' -f $shown[0], $Port) 'and the owner signs in there, as on a phone'
    } else {
        Assert-Shop ($details.Content.Contains('Hanya komputer ini yang bisa membuka Shop Ledger.')) 'Shop details says only this computer can open it'
    }

    # A product photo, reached through the public\storage link.
    [System.IO.Directory]::CreateDirectory((Join-Path $root 'storage\app\public\products')) | Out-Null
    Set-Content -LiteralPath (Join-Path $root 'storage\app\public\products\check.jpg') -Value 'photo'
    Assert-Shop (Test-Path -LiteralPath (Join-Path $root 'public\storage\products\check.jpg')) 'photos are reachable through public\storage'

    # --- Restore --------------------------------------------------------------

    $backup = (Get-ChildItem -LiteralPath (Join-Path $root 'storage\app\backups') -Filter 'shop-*.sqlite' | Sort-Object Name | Select-Object -Last 1).FullName
    Invoke-ShopScript (Join-Path $root 'windows\restore.ps1') @('-Backup', $backup, '-Yes')
    Write-Host ''
    Assert-Shop (Test-Up $base) 'it answers after a backup is put back'
    Assert-Shop (@(Get-ChildItem -LiteralPath (Join-Path $root 'storage\app') -Directory -Filter 'before-restore-*').Count -eq 1) 'the data from before is kept aside'
    $null = Enter-Shop

    # --- Update ---------------------------------------------------------------

    [System.IO.Compression.ZipFile]::ExtractToDirectory([System.IO.Path]::GetFullPath($Zip), (Join-Path $Folder 'new'))
    Invoke-ShopScript (Join-Path $Folder 'new\ShopLedger\windows\update.ps1') @('-Target', $root)
    Write-Host ''
    Assert-Shop (Test-Up $base) 'it answers after an update'
    Assert-Shop (Test-Path -LiteralPath (Join-Path $root 'storage\app\public\products\check.jpg')) 'the photo is still there'
    Assert-Shop ((Get-Item -LiteralPath (Join-Path $root 'public\storage')).LinkType -eq 'Junction') 'public\storage is still a link'
    $null = Enter-Shop

    # --- Firewall (administrator) ---------------------------------------------

    if ($Firewall) {
        Invoke-ShopScript (Join-Path $root 'windows\admin-setup.ps1') @('-Php', (Join-Path $root 'php\php.exe'), '-Port', [string]$Port)
        $rule = Get-NetFirewallRule -DisplayName 'Shop Ledger'
        $ports = ($rule | Get-NetFirewallPortFilter).LocalPort
        Assert-Shop ($rule.Enabled -eq 'True' -and $rule.Profile -eq 'Private' -and $ports -eq [string]$Port) 'the firewall rule lets the shop Wi-Fi in on the port'
    }

    # --- Stop -----------------------------------------------------------------

    Invoke-ShopScript (Join-Path $root 'windows\stop.ps1') @()
    Write-Host ''
    Assert-Shop ((Get-ShopProcessCount) -eq 0) 'stop leaves no process running'
    Assert-Shop (-not (Test-Up $base)) 'and it no longer answers'

    # --- Uninstall ------------------------------------------------------------

    # Started again the way Start.cmd does, so the uninstall has something to stop.
    Start-Process -FilePath $powershell -WindowStyle Hidden -ArgumentList ('-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "{0}"' -f (Join-Path $root 'windows\start.ps1'))
    $deadline = (Get-Date).AddSeconds(60)

    while (-not (Test-Up $base) -and (Get-Date) -lt $deadline) {
        Start-Sleep -Milliseconds 500
    }

    Assert-Shop (Test-Up $base) 'it starts again the way Start.cmd starts it'
    $uninstall = @('-Yes', '-StartupFolder', (Join-Path $Folder 'startup'), '-DesktopFolder', (Join-Path $Folder 'desktop'))

    if (-not $Firewall) {
        $uninstall += '-NoAdmin'
    }

    Invoke-ShopScript (Join-Path $root 'windows\uninstall.ps1') $uninstall
    Write-Host ''
    Assert-Shop ((Get-ShopProcessCount) -eq 0) 'uninstall stops it'
    Assert-Shop (-not (Test-Path -LiteralPath (Join-Path $Folder 'startup\Shop Ledger.lnk'))) 'it no longer starts at sign-in'
    Assert-Shop (@(Get-ChildItem -LiteralPath (Join-Path $Folder 'desktop') -Filter 'Shop Ledger.*').Count -eq 0) 'the desktop icon is gone'
    Assert-Shop ((Test-Path -LiteralPath (Join-Path $root 'database\database.sqlite')) -and @(Get-ChildItem -LiteralPath (Join-Path $root 'storage\app\backups') -Filter 'shop-*.sqlite').Count -gt 0) 'the data and the backups stay'

    if ($Firewall) {
        Assert-Shop ($null -eq (Get-NetFirewallRule -DisplayName 'Shop Ledger' -ErrorAction SilentlyContinue)) 'the firewall rule is gone'
    }

    Write-Host ''
    Write-Host 'All checks passed.' -ForegroundColor Green
} finally {
    # Never leave it running after a failed check.
    $stop = Join-Path $root 'windows\stop.ps1'

    if ((Test-Path -LiteralPath $stop) -and (Get-ShopProcessCount) -gt 0) {
        & $powershell -NoProfile -ExecutionPolicy Bypass -File $stop | Out-Null
    }
}
