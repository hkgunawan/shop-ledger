@echo off
rem Double-click to put a Shop Ledger backup back.
setlocal
set "script=%~dp0windows\restore.ps1"
if not exist "%script%" set "script=%~dp0restore.ps1"
if not exist "%script%" (
  echo Unzip the whole Shop Ledger folder first, for example to C:\ShopLedger, then try again there.
  pause
  exit /b 1
)
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%script%" %*
echo.
pause
