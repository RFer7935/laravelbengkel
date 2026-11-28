@echo off
cd /d "%~dp0"
if not exist backup mkdir backup
for /f %%i in ('powershell -NoProfile -Command "Get-Date -Format yyyyMMdd-HHmm"') do set STAMP=%%i
set FILE=backup\bengkel-%STAMP%.sql
docker compose exec -T db sh -c "MYSQL_PWD=$MYSQL_ROOT_PASSWORD mysqldump -uroot --single-transaction --routines --triggers --no-tablespaces $MYSQL_DATABASE" > "%FILE%"
if errorlevel 1 ( echo [GAGAL] Backup gagal. Pastikan Bengkel Pro sedang menyala, lihat 2-NYALAKAN.bat. & del "%FILE%" >nul 2>&1 & if "%1"=="" pause & exit /b 1 )
for %%A in ("%FILE%") do if %%~zA LSS 1000 ( echo [GAGAL] Hasil backup kosong. & del "%FILE%" & if "%1"=="" pause & exit /b 1 )
echo Backup tersimpan: %FILE%
echo Salin file ini ke flashdisk / Google Drive secara berkala.
if "%1"=="" pause
