# Stops Shop Ledger on this computer: the start script, the web server and
# the scheduler. It starts again at the next sign-in, or with Start.cmd.

. (Join-Path $PSScriptRoot 'common.ps1')

$count = Stop-Shop

if ($count -gt 0) {
    Write-Host 'Shop Ledger is stopped.'
} else {
    Write-Host 'Shop Ledger was not running.'
}
