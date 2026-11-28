@echo off
cd /d "%~dp0"
docker info >nul 2>&1
if errorlevel 1 ( echo [GAGAL] Docker Desktop belum jalan. Buka Docker Desktop dulu. & pause & exit /b 1 )
docker compose up -d
echo.
echo Bengkel Pro menyala. Buka http://localhost
ipconfig | findstr /c:"IPv4"
pause
