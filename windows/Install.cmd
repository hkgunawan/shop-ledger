@echo off
rem Double-click to set up Shop Ledger on this computer, or to change its settings.
setlocal
set "script=%~dp0windows\install.ps1"
if not exist "%script%" set "script=%~dp0install.ps1"
if not exist "%script%" (
  echo Unzip the whole Shop Ledger folder first, for example to C:\ShopLedger, then try again there.
  pause
  exit /b 1
)
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%script%" %*
echo.
pause
