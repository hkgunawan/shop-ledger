@echo off
rem Double-click to take Shop Ledger off this computer (the data stays in its folder).
setlocal
set "script=%~dp0windows\uninstall.ps1"
if not exist "%script%" set "script=%~dp0uninstall.ps1"
if not exist "%script%" (
  echo Unzip the whole Shop Ledger folder first, for example to C:\ShopLedger, then try again there.
  pause
  exit /b 1
)
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%script%" %*
echo.
pause
