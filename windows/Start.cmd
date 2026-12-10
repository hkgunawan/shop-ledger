@echo off
rem Double-click to start Shop Ledger now (it also starts by itself at sign-in).
start "" /min powershell.exe -NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "%~dp0start.ps1"
echo Shop Ledger is starting. Open it with the Shop Ledger icon on the desktop.
timeout /t 5 >nul
