@echo off
cd /d "%~dp0"
echo UPDATE Bengkel Pro
echo Pastikan paket baru sudah diekstrak ke folder INI (timpa file lama; jangan hapus file .env dan folder backup).
echo.
docker info >nul 2>&1
if errorlevel 1 ( echo [GAGAL] Docker Desktop belum jalan. & pause & exit /b 1 )
if not exist .env ( echo [GAGAL] File .env tidak ada di folder ini. & pause & exit /b 1 )
echo Backup data dulu...
call 4-BACKUP-DB.bat auto
if errorlevel 1 ( echo [GAGAL] Backup gagal, update dibatalkan. & pause & exit /b 1 )
docker compose build
if errorlevel 1 ( echo [GAGAL] Build gagal. & pause & exit /b 1 )
docker compose up -d
echo.
echo Update selesai. Data tidak berubah, migrasi database berjalan otomatis. Buka http://localhost
pause
