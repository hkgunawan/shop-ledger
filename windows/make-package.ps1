<#
Builds the Windows package for a shop computer, in one zip: the app at the
last commit, its PHP libraries, its built pages, and PHP itself. The shop
computer needs nothing else (not git, not Composer, not Node.js).

Run it on a developer computer that has git, PHP, Composer and Node.js:

    powershell -ExecutionPolicy Bypass -File windows\make-package.ps1

The zip goes to dist\. Unzipped to C:\ it gives C:\ShopLedger, with
Install.cmd inside (see windows\README.md).
#>
param(
    [string]$Output = '',
    [string]$PhpZip = ''
)

$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'

# Zip entries with forward slashes, as the zip format wants: the .NET in
# Windows PowerShell writes backslashes unless told otherwise.
[AppContext]::SetSwitch('Switch.System.IO.Compression.ZipFile.UseBackslash', $false)
Add-Type -AssemblyName System.IO.Compression.FileSystem
$repo = Split-Path -Parent $PSScriptRoot

if (-not $Output) {
    $Output = Join-Path $repo 'dist'
}

function Invoke-Tool([string]$Tool, [string[]]$Arguments, [string]$Directory) {
    Push-Location -LiteralPath $Directory
    $previous = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'

    try {
        & $Tool @Arguments
        $code = $LASTEXITCODE
    } finally {
        $ErrorActionPreference = $previous
        Pop-Location
    }

    if ($code -ne 0) {
        throw ('{0} {1} failed (exit code {2}).' -f $Tool, ($Arguments -join ' '), $code)
    }
}

function Write-Step([string]$Text) {
    Write-Host ''
    Write-Host ('== ' + $Text) -ForegroundColor Cyan
}

$commit = (& git -C $repo rev-parse --short HEAD).Trim()
$date = (& git -C $repo log -1 --format=%cd --date=format:%Y-%m-%d HEAD).Trim()
$version = '{0}-{1}' -f $date, $commit
$name = 'shop-ledger-{0}-windows' -f $version

if (& git -C $repo status --porcelain) {
    Write-Warning 'There are uncommitted changes. The package has the last commit only.'
}

# A short folder name: some paths in vendor are long, and Windows
# PowerShell can't handle paths over 260 characters.
$work = Join-Path ([System.IO.Path]::GetTempPath()) ('slpkg-' + [guid]::NewGuid().ToString('N').Substring(0, 6))
$app = Join-Path $work 'ShopLedger'
New-Item -ItemType Directory -Force -Path $app | Out-Null

try {
    Write-Step ('The code at commit {0}' -f $commit)
    $source = Join-Path $work 'source.zip'
    Invoke-Tool 'git' @('-C', $repo, 'archive', '--format=zip', '-o', $source, 'HEAD') $repo
    [System.IO.Compression.ZipFile]::ExtractToDirectory($source, $app)
    Remove-Item -LiteralPath $source

    Write-Step 'PHP libraries'
    Invoke-Tool 'composer' @('install', '--no-dev', '--optimize-autoloader', '--no-interaction', '--no-progress', '--prefer-dist') $app

    Write-Step 'Pages and styles'
    Invoke-Tool 'npm' @('ci', '--no-audit', '--no-fund') $app
    Invoke-Tool 'npm' @('run', 'build') $app

    Write-Step 'Leaving out what a shop computer does not need'

    foreach ($item in 'node_modules', 'tests', 'docs', '.github', 'docker', 'Dockerfile', '.dockerignore', 'render.yaml', 'phpunit.xml', 'phpstan.neon', 'pint.json', '.editorconfig') {
        $path = Join-Path $app $item

        if (Test-Path -LiteralPath $path) {
            Remove-Item -LiteralPath $path -Recurse -Force
        }
    }

    Write-Step 'PHP for Windows'

    if (-not $PhpZip) {
        # The newest PHP 8.4 for 64-bit Windows, checked against the checksum
        # php.net publishes with it.
        [Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
        $base = 'https://downloads.php.net/~windows/releases/'
        $releases = Invoke-RestMethod -UseBasicParsing -Uri ($base + 'releases.json')
        $build = $releases.'8.4'.'nts-vs17-x64'.zip
        $PhpZip = Join-Path $work $build.path
        Invoke-WebRequest -UseBasicParsing -Uri ($base + $build.path) -OutFile $PhpZip
        $hash = (Get-FileHash -Algorithm SHA256 -LiteralPath $PhpZip).Hash

        if ($hash -ne $build.sha256) {
            throw ('The PHP download does not match its published checksum: {0}' -f $build.path)
        }

        Write-Host ('   PHP {0}, checksum OK' -f $releases.'8.4'.version)
    }

    [System.IO.Compression.ZipFile]::ExtractToDirectory($PhpZip, (Join-Path $app 'php'))

    Write-Step 'Double-click files and version'

    foreach ($file in 'Install.cmd', 'Update.cmd', 'Restore.cmd', 'Uninstall.cmd') {
        Copy-Item -LiteralPath (Join-Path $app ('windows\' + $file)) -Destination (Join-Path $app $file)
    }

    [System.IO.File]::WriteAllText((Join-Path $app 'VERSION'), $version + "`n", (New-Object System.Text.UTF8Encoding $false))

    Write-Step 'Zip'
    New-Item -ItemType Directory -Force -Path $Output | Out-Null
    $zip = Join-Path ([System.IO.Path]::GetFullPath($Output)) ($name + '.zip')

    if (Test-Path -LiteralPath $zip) {
        Remove-Item -LiteralPath $zip
    }

    # .NET's zip keeps the hidden files (.gitignore) that keep Laravel's
    # empty storage folders in place.
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    [System.IO.Compression.ZipFile]::CreateFromDirectory($app, $zip, [System.IO.Compression.CompressionLevel]::Optimal, $true)

    Write-Host ''
    Write-Host ('Package: {0} ({1:N0} MB)' -f $zip, ((Get-Item -LiteralPath $zip).Length / 1MB)) -ForegroundColor Green
} finally {
    Remove-Item -LiteralPath $work -Recurse -Force -ErrorAction SilentlyContinue
}
