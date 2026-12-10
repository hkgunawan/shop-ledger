@echo off
rem Double-click to stop Shop Ledger. It starts again at the next sign-in, or with Start.cmd.
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0stop.ps1"
echo.
pause
