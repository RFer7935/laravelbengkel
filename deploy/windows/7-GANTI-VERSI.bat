@echo off
setlocal
cd /d "%~dp0"
echo GANTI VERSI Bengkel Pro (pasang versi tertentu / kembali ke versi lama)
echo.
docker info >nul 2>&1
if errorlevel 1 ( echo [GAGAL] Docker Desktop belum jalan. & pause & exit /b 1 )
if not exist .env ( echo [GAGAL] File .env tidak ada di folder ini. & pause & exit /b 1 )
findstr /b /c:"APP_IMAGE_TAG=" .env
echo (jika baris di atas kosong, versi saat ini = latest)
echo Contoh isian: v2026.11.28   atau   latest
set /p TAG=Versi yang diinginkan: 
if "%TAG%"=="" ( echo Dibatalkan. & pause & exit /b 1 )
echo %TAG%| findstr /r /c:"^[A-Za-z0-9][A-Za-z0-9._-]*$" >nul
if errorlevel 1 ( echo [GAGAL] Nama versi hanya boleh huruf, angka, titik, garis bawah, strip. & pause & exit /b 1 )
echo Backup data dulu...
call 4-BACKUP-DB.bat auto
if errorlevel 1 ( echo [GAGAL] Backup gagal, dibatalkan. & pause & exit /b 1 )
copy /y .env .env.bak >nul
set NEWTAG=%TAG%
powershell -NoProfile -Command "$t=$env:NEWTAG; $u=New-Object System.Text.UTF8Encoding $false; $l=[IO.File]::ReadAllLines('.env'); $f=$false; $o=foreach($x in $l){ if($x -match '^APP_IMAGE_TAG='){ $f=$true; 'APP_IMAGE_TAG='+$t } else { $x } }; if(-not $f){ $o=@($o)+('APP_IMAGE_TAG='+$t) }; [IO.File]::WriteAllLines('.env',[string[]]$o,$u)"
if errorlevel 1 ( echo [GAGAL] Tidak bisa menulis .env. Salinan lama: .env.bak & pause & exit /b 1 )
docker compose pull
if errorlevel 1 ( echo [GAGAL] Versi %TAG% tidak ditemukan / unduh gagal. Kembalikan: copy /y .env.bak .env & pause & exit /b 1 )
docker compose up -d
if errorlevel 1 ( echo [GAGAL] Tidak bisa menyalakan. & pause & exit /b 1 )
echo.
echo Versi yang berjalan:
docker compose images app
echo.
echo CATATAN: migrasi database tidak otomatis mundur. Jika menurunkan versi dan ada masalah, pulihkan data dengan 5-PULIHKAN-DB.bat.
pause
