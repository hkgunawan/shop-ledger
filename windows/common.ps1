# Shared by the Shop Ledger scripts in this folder. They run on Windows
# PowerShell 5.1, which every Windows 10 and 11 computer has. Keep this file
# plain ASCII: Windows PowerShell 5.1 reads a script without a BOM as ANSI.

$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'

$ShopPowerShell = Join-Path $env:SystemRoot 'System32\WindowsPowerShell\v1.0\powershell.exe'

# The install these scripts work on: the folder above this one, unless
# update.ps1 points them at another (Set-ShopRoot).
function Set-ShopRoot([string]$Root) {
    $script:ShopRoot = [System.IO.Path]::GetFullPath($Root).TrimEnd('\')
    $script:ShopArtisan = Join-Path $script:ShopRoot 'artisan'
    $script:ShopLog = Join-Path $script:ShopRoot 'storage\logs\windows.log'
}

Set-ShopRoot (Split-Path -Parent $PSScriptRoot)

function Write-ShopLog([string]$Message) {
    $line = '{0:yyyy-MM-dd HH:mm:ss}  {1}' -f (Get-Date), $Message

    try {
        New-Item -ItemType Directory -Force -Path (Split-Path -Parent $script:ShopLog) | Out-Null
        Add-Content -LiteralPath $script:ShopLog -Value $line -Encoding UTF8
    } catch {
        # A log that can't be written must not stop the shop.
    }
}

# UTF-8 without a BOM: PHP's ini reader and Laravel's .env reader trip over one.
function Write-ShopTextFile([string]$Path, [string]$Content) {
    [System.IO.File]::WriteAllText($Path, $Content, (New-Object System.Text.UTF8Encoding $false))
}

# The PHP that came with the package, or else one on PATH.
function Get-ShopPhp {
    $bundled = Join-Path $script:ShopRoot 'php\php.exe'

    if (Test-Path -LiteralPath $bundled) {
        return $bundled
    }

    $onPath = Get-Command php.exe -ErrorAction SilentlyContinue

    if ($onPath) {
        return $onPath.Source
    }

    throw 'PHP was not found. Use the package that windows\make-package.ps1 makes: it includes PHP.'
}

function Get-ShopPhpIni {
    Join-Path $script:ShopRoot 'storage\app\windows\php.ini'
}

# PHP reads its settings from PHPRC, so the web server, the scheduler and
# every command the scheduler starts get the same extensions.
function Use-ShopPhpIni {
    $env:PHPRC = Get-ShopPhpIni
}

function Write-ShopPhpIni([string]$Php) {
    $template = [System.IO.File]::ReadAllText((Join-Path $script:ShopRoot 'windows\php.ini.template'))
    $opcache = Join-Path $script:ShopRoot 'storage\app\windows\opcache'
    $content = $template.Replace('{{EXTENSION_DIR}}', (Join-Path (Split-Path -Parent $Php) 'ext')).Replace('{{ERROR_LOG}}', (Join-Path $script:ShopRoot 'storage\logs\php-errors.log')).Replace('{{OPCACHE_DIR}}', $opcache)

    New-Item -ItemType Directory -Force -Path (Split-Path -Parent (Get-ShopPhpIni)) | Out-Null
    New-Item -ItemType Directory -Force -Path $opcache | Out-Null
    Write-ShopTextFile (Get-ShopPhpIni) $content

    # The PHP from the package finds it next to itself too, for anyone who
    # runs php\php.exe by hand.
    if ($Php -eq (Join-Path $script:ShopRoot 'php\php.exe')) {
        Write-ShopTextFile (Join-Path $script:ShopRoot 'php\php.ini') $content
    }
}

# php artisan ..., with the shop's PHP and settings. Stops on failure.
function Invoke-ShopArtisan {
    $php = Get-ShopPhp
    Use-ShopPhpIni

    # Native programs may write warnings to stderr; that is not a failure.
    $previous = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'

    try {
        & $php $script:ShopArtisan @args
        $code = $LASTEXITCODE
    } finally {
        $ErrorActionPreference = $previous
    }

    if ($code -ne 0) {
        throw ('php artisan {0} failed (exit code {1}).' -f ($args -join ' '), $code)
    }
}

# php artisan ..., straight in this window, so a question it asks (the
# owner's password) shows and can be answered. Returns the exit code.
function Invoke-ShopArtisanCode {
    $php = Get-ShopPhp
    Use-ShopPhpIni
    $parts = @('"' + $script:ShopArtisan + '"')

    foreach ($argument in $args) {
        $text = [string]$argument

        if ($text -match '[\s"]') {
            $text = '"' + $text.Replace('"', '\"') + '"'
        }

        $parts += $text
    }

    $process = Start-Process -FilePath $php -ArgumentList ($parts -join ' ') -WorkingDirectory $script:ShopRoot -NoNewWindow -Wait -PassThru

    return $process.ExitCode
}

# The same as Invoke-ShopArtisan, but quiet, into the log. Returns the exit code.
function Invoke-ShopArtisanLogged {
    $php = Get-ShopPhp
    Use-ShopPhpIni
    $label = [string]$args[0]
    $previous = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'

    try {
        & $php $script:ShopArtisan @args 2>&1 | ForEach-Object { Write-ShopLog ('{0}: {1}' -f $label, $_) }
        return $LASTEXITCODE
    } finally {
        $ErrorActionPreference = $previous
    }
}

# The settings in .env, as name = value (quotes removed).
function Read-ShopEnv {
    $values = @{}
    $path = Join-Path $script:ShopRoot '.env'

    if (-not (Test-Path -LiteralPath $path)) {
        return $values
    }

    foreach ($line in [System.IO.File]::ReadAllLines($path)) {
        if ($line -match '^\s*([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*?)\s*$') {
            $value = $Matches[2]

            if ($value.Length -ge 2 -and (($value.StartsWith('"') -and $value.EndsWith('"')) -or ($value.StartsWith("'") -and $value.EndsWith("'")))) {
                $value = $value.Substring(1, $value.Length - 2)
            }

            $values[$Matches[1]] = $value
        }
    }

    return $values
}

# Phones stay signed in for a whole shop day (12 hours) instead of Laravel's
# 2 hours, so a cashier is not sent to the sign-in page at noon. Only the old
# default is replaced: a length someone chose stays.
function Update-ShopSessionLength {
    $length = (Read-ShopEnv)['SESSION_LIFETIME']

    if (-not $length -or $length -eq '120') {
        Set-ShopEnv @{ SESSION_LIFETIME = '720' }
    }
}

# Sets settings in .env: replaces the line (also a commented-out example
# line) or adds one. Windows paths go in single quotes, which Laravel reads
# as they are, backslashes included.
function Set-ShopEnv([hashtable]$Changes) {
    $path = Join-Path $script:ShopRoot '.env'
    $lines = New-Object System.Collections.Generic.List[string]

    if (Test-Path -LiteralPath $path) {
        $lines.AddRange([string[]][System.IO.File]::ReadAllLines($path))
    }

    foreach ($key in $Changes.Keys) {
        $value = [string]$Changes[$key]

        if ($value.Contains("'")) {
            throw "A setting can't contain an apostrophe ('): $key"
        }

        if ($value -match '[\s#"\\=]') {
            $value = "'" + $value + "'"
        }

        $line = '{0}={1}' -f $key, $value
        $index = -1

        for ($i = 0; $i -lt $lines.Count; $i++) {
            if ($lines[$i] -match ('^\s*#?\s*' + [regex]::Escape($key) + '\s*=')) {
                $index = $i
                break
            }
        }

        if ($index -ge 0) {
            $lines[$index] = $line
        } else {
            $lines.Add($line)
        }
    }

    Write-ShopTextFile $path (($lines -join "`n") + "`n")
}

# This install's own processes: the start script and its PHP processes,
# found by this folder in their command line (process ids get reused after
# a restart, so a saved id could point at someone else's program).
function Get-ShopProcesses {
    $root = $script:ShopRoot.ToLowerInvariant() + '\'

    @(Get-CimInstance Win32_Process -Filter "Name='php.exe' OR Name='powershell.exe' OR Name='pwsh.exe'" |
        Where-Object { $_.ProcessId -ne $PID -and $_.CommandLine -and $_.CommandLine.ToLowerInvariant().Contains($root) -and ($_.Name -eq 'php.exe' -or $_.CommandLine.ToLowerInvariant().Contains('start.ps1')) })
}

# Stops the start script first, so it can't restart what is stopped next.
# Returns how many processes were stopped.
function Stop-Shop {
    $processes = Get-ShopProcesses
    $starters = @($processes | Where-Object { $_.Name -ne 'php.exe' })
    $phps = @($processes | Where-Object { $_.Name -eq 'php.exe' })

    foreach ($process in ($starters + $phps)) {
        Stop-Process -Id $process.ProcessId -Force -ErrorAction SilentlyContinue
    }

    $deadline = (Get-Date).AddSeconds(15)

    while ((Get-ShopProcesses).Count -gt 0 -and (Get-Date) -lt $deadline) {
        Start-Sleep -Milliseconds 300
    }

    if ($processes.Count -gt 0) {
        Write-ShopLog ('Stopped {0} process(es).' -f $processes.Count)
    }

    return $processes.Count
}

# Starts start.ps1 hidden, the way the Startup shortcut does.
function Start-ShopHidden {
    $arguments = '-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "{0}"' -f (Join-Path $script:ShopRoot 'windows\start.ps1')
    Start-Process -FilePath $ShopPowerShell -ArgumentList $arguments -WindowStyle Hidden | Out-Null
}

# Waits until the app answers on its health check (straight to this
# computer: never through a proxy).
function Test-ShopUp([int]$Port, [int]$Seconds = 40) {
    $deadline = (Get-Date).AddSeconds($Seconds)

    while ((Get-Date) -lt $deadline) {
        $response = $null

        try {
            $request = [System.Net.HttpWebRequest]::Create(('http://127.0.0.1:{0}/up' -f $Port))
            $request.Proxy = $null
            $request.Timeout = 5000
            $response = $request.GetResponse()

            if ([int]$response.StatusCode -eq 200) {
                return $true
            }
        } catch {
            Start-Sleep -Milliseconds 500
        } finally {
            if ($response) {
                $response.Close()
            }
        }
    }

    return $false
}

# Whether a program already listens on the port. Asked without listening
# ourselves: a test listener on 0.0.0.0 would make Windows ask about the
# firewall for PowerShell.
function Test-ShopPortFree([int]$Port) {
    $listeners = [System.Net.NetworkInformation.IPGlobalProperties]::GetIPGlobalProperties().GetActiveTcpListeners()

    return -not ($listeners | Where-Object { $_.Port -eq $Port })
}

# Addresses phones on the shop network can open, such as http://192.168.1.23:8000:
# those of the adapters that reach the router (they have a default gateway),
# so a virtual adapter for virtual machines is left out.
function Get-ShopLanUrls([int]$Port) {
    $private = '^(10\.|192\.168\.|172\.(1[6-9]|2[0-9]|3[01])\.)'

    try {
        $addresses = @(Get-NetIPConfiguration -ErrorAction Stop |
            Where-Object { $_.IPv4DefaultGateway -and $_.NetAdapter.Status -eq 'Up' } |
            ForEach-Object { $_.IPv4Address.IPAddress } |
            Where-Object { $_ -match $private })

        if ($addresses.Count -eq 0) {
            $addresses = @(Get-NetIPAddress -AddressFamily IPv4 -ErrorAction Stop |
                Where-Object { $_.IPAddress -match $private -and $_.AddressState -eq 'Preferred' } |
                ForEach-Object { $_.IPAddress })
        }

        @($addresses | Select-Object -Unique | ForEach-Object { 'http://{0}:{1}' -f $_, $Port })
    } catch {
        @()
    }
}

# "shop-2026-12-09-160000.sqlite" -> "Wed 9 Dec 2026, 16:00"
function Format-ShopBackupName([string]$Name) {
    if ($Name -match '^shop-(\d{4}-\d{2}-\d{2}-\d{6})\.sqlite$') {
        $time = [datetime]::ParseExact($Matches[1], 'yyyy-MM-dd-HHmmss', [System.Globalization.CultureInfo]::InvariantCulture)

        return $time.ToString('ddd d MMM yyyy, HH:mm', [System.Globalization.CultureInfo]::InvariantCulture)
    }

    return $Name
}

function Write-ShopStep([string]$Text) {
    Write-Host ''
    Write-Host ('== ' + $Text) -ForegroundColor Cyan
}

function Write-ShopOk([string]$Text) {
    Write-Host ('   ' + $Text) -ForegroundColor Green
}

function Write-ShopNote([string]$Text) {
    Write-Host ('   ' + $Text)
}

function Write-ShopWarning([string]$Text) {
    Write-Host ('   ' + $Text) -ForegroundColor Yellow
}

function Stop-ShopWithError([string]$Text) {
    Write-Host ''
    Write-Host $Text -ForegroundColor Red
    exit 1
}
