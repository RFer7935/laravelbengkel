@echo off
cd /d "%~dp0"
echo UPDATE Bengkel Pro (unduh versi baru dari GHCR)
echo.
docker info >nul 2>&1
if errorlevel 1 ( echo [GAGAL] Docker Desktop belum jalan. & pause & exit /b 1 )
if not exist .env ( echo [GAGAL] File .env tidak ada di folder ini. & pause & exit /b 1 )
echo Backup data dulu...
call 4-BACKUP-DB.bat auto
if errorlevel 1 ( echo [GAGAL] Backup gagal, update dibatalkan. & pause & exit /b 1 )
docker compose pull
if errorlevel 1 ( echo [GAGAL] Unduh gagal. Cek internet atau login: docker login ghcr.io. Aplikasi lama tetap jalan. & pause & exit /b 1 )
docker compose up -d
if errorlevel 1 ( echo [GAGAL] Tidak bisa menyalakan. & pause & exit /b 1 )
echo.
echo Versi yang berjalan:
docker compose images app
echo.
echo Update selesai. Data tidak berubah, migrasi database berjalan otomatis. Buka http://localhost
pause
