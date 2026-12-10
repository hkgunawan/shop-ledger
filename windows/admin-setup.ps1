<#
The part of the setup that needs administrator rights, started by
install.ps1 when phones should reach Shop Ledger:

- a firewall rule that lets devices on private networks (the shop Wi-Fi)
  reach Shop Ledger's port, and nothing on public networks; rules that
  block this PHP are removed;
- optionally, the current network marked private (Windows calls a new
  network public, which keeps phones out);
- the computer stays awake while plugged in: a sleeping computer can't
  answer phones, and backups wait.
#>
param(
    [Parameter(Mandatory = $true)][string]$Php,
    [Parameter(Mandatory = $true)][int]$Port,
    [switch]$MakePrivate
)

$ErrorActionPreference = 'Stop'

try {
    Get-NetFirewallRule -DisplayName 'Shop Ledger' -ErrorAction SilentlyContinue | Remove-NetFirewallRule

    # A "Cancel" on Windows' own question about PHP leaves rules that block
    # it, and a block rule wins over an allow rule: remove those.
    Get-NetFirewallApplicationFilter -Program $Php -ErrorAction SilentlyContinue |
        Get-NetFirewallRule -ErrorAction SilentlyContinue |
        Where-Object { $_.Direction -eq 'Inbound' -and $_.Action -eq 'Block' } |
        Remove-NetFirewallRule

    # With the program named in the rule, Windows doesn't ask about PHP the
    # first time it listens (a "Cancel" there would block phones for good).
    New-NetFirewallRule -DisplayName 'Shop Ledger' -Description 'Phones and tablets on the shop Wi-Fi open Shop Ledger on this computer.' `
        -Direction Inbound -Action Allow -Protocol TCP -LocalPort $Port -Program $Php -Profile Private | Out-Null

    if ($MakePrivate) {
        Get-NetConnectionProfile | Where-Object { $_.NetworkCategory -eq 'Public' } | ForEach-Object {
            Set-NetConnectionProfile -InterfaceIndex $_.InterfaceIndex -NetworkCategory Private
        }
    }

    & powercfg.exe /change standby-timeout-ac 0
    & powercfg.exe /change hibernate-timeout-ac 0

    exit 0
} catch {
    Write-Host $_.Exception.Message -ForegroundColor Red
    Start-Sleep -Seconds 8
    exit 1
}
