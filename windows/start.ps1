# Starts Shop Ledger on this computer and keeps it running: the web server,
# and the scheduler that makes the backups. If either stops, it is started
# again within seconds.
#
# install.ps1 puts a shortcut to this script in the Startup folder, so it
# runs hidden at every sign-in. Running it twice is safe: the second copy
# sees the first one and leaves. Stop it with stop.ps1 (or Stop.cmd).

. (Join-Path $PSScriptRoot 'common.ps1')

# One copy per install folder.
$md5 = [System.Security.Cryptography.MD5]::Create()
$id = [System.BitConverter]::ToString($md5.ComputeHash([System.Text.Encoding]::UTF8.GetBytes($ShopRoot.ToLowerInvariant()))).Replace('-', '').Substring(0, 16)
$mutex = New-Object System.Threading.Mutex($false, ('Local\ShopLedger-' + $id))
$owned = $false

try {
    $owned = $mutex.WaitOne(0)
} catch [System.Threading.AbandonedMutexException] {
    $owned = $true
}

if (-not $owned) {
    exit 0
}

function Start-ShopPart([string]$Php, [string]$Arguments, [string]$Directory) {
    $process = Start-Process -FilePath $Php -ArgumentList $Arguments -WorkingDirectory $Directory -WindowStyle Hidden -PassThru

    # Windows PowerShell only keeps the exit code if the handle was asked for.
    $null = $process.Handle

    return $process
}

try {
    $php = Get-ShopPhp
    Use-ShopPhpIni

    $settings = Read-ShopEnv
    $hostName = '127.0.0.1'
    $port = 8000

    if ($settings['SHOP_HOST']) {
        $hostName = $settings['SHOP_HOST']
    }

    if ($settings['SHOP_PORT']) {
        $port = [int]$settings['SHOP_PORT']
    }

    $router = Join-Path $ShopRoot 'vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php'
    $public = Join-Path $ShopRoot 'public'

    # Keep the log small: start a new one when it passes 1 MB.
    if ((Test-Path -LiteralPath $ShopLog) -and (Get-Item -LiteralPath $ShopLog).Length -gt 1MB) {
        Move-Item -LiteralPath $ShopLog -Destination ($ShopLog + '.old') -Force
    }

    Write-ShopLog ('Start: Shop Ledger on {0}:{1}' -f $hostName, $port)

    # A backup check before the server opens, so the owner never sees an
    # old "last check" right after the computer starts.
    $null = Invoke-ShopArtisanLogged shop:backup --no-interaction

    $server = $null
    $scheduler = $null
    $serverStartedAt = [datetime]::MinValue
    $schedulerStartedAt = [datetime]::MinValue

    while ($true) {
        if (-not $server -or $server.HasExited) {
            if ($server) {
                Write-ShopLog ('Start: the web server stopped (exit code {0}).' -f $server.ExitCode)

                # Stopping again right after a start: wait, don't spin.
                if (((Get-Date) - $serverStartedAt).TotalSeconds -lt 15) {
                    Start-Sleep -Seconds 30
                }
            }

            if (Test-ShopPortFree $port) {
                # -q: no line per request, so nothing grows without end.
                $server = Start-ShopPart $php ('-q -S {0}:{1} "{2}"' -f $hostName, $port, $router) $public
                $serverStartedAt = Get-Date
            } else {
                Write-ShopLog ('Start: port {0} is used by another program. Trying again in 30 seconds.' -f $port)
                $server = $null
                Start-Sleep -Seconds 30
                continue
            }
        }

        if (-not $scheduler -or $scheduler.HasExited) {
            if ($scheduler) {
                Write-ShopLog ('Start: the scheduler stopped (exit code {0}).' -f $scheduler.ExitCode)

                if (((Get-Date) - $schedulerStartedAt).TotalSeconds -lt 15) {
                    Start-Sleep -Seconds 30
                }
            }

            $scheduler = Start-ShopPart $php ('"{0}" schedule:work' -f $ShopArtisan) $ShopRoot
            $schedulerStartedAt = Get-Date
        }

        Start-Sleep -Seconds 5
    }
} catch {
    Write-ShopLog ('Start: stopped by an error: ' + $_.Exception.Message)
    exit 1
} finally {
    if ($owned) {
        $mutex.ReleaseMutex()
    }
}
