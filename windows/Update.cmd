@echo off
rem Double-click in the NEW unzipped package to update the Shop Ledger in C:\ShopLedger.
setlocal
set "script=%~dp0windows\update.ps1"
if not exist "%script%" set "script=%~dp0update.ps1"
if not exist "%script%" (
  echo Unzip the whole Shop Ledger folder first, for example to C:\ShopLedger, then try again there.
  pause
  exit /b 1
)
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%script%" %*
echo.
pause
