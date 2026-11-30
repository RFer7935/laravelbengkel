@echo off
rem Update otomatis Bengkel Pro: hanya layanan app. Dipanggil Task Scheduler dengan argumen "auto" (tanpa pause).
rem Dijalankan tangan tanpa argumen: berhenti dengan pause di akhir.
setlocal
cd /d "%~dp0"
if not exist logs mkdir logs
set "LOG=logs\auto-update.log"
set "RC=0"
call :log "Mulai pemeriksaan versi baru."

if not exist .env ( call :log "[GAGAL] File .env tidak ada di folder ini." & set "RC=1" & goto akhir )

rem Setelah PC baru menyala Docker Desktop butuh waktu: tunggu sampai 2 menit.
set "TRY=0"
:tunggu
docker info >nul 2>&1
if not errorlevel 1 goto dockerok
set /a TRY+=1
if %TRY% GEQ 12 ( call :log "[GAGAL] Docker Desktop belum jalan. Tidak ada yang diubah." & set "RC=1" & goto akhir )
ping -n 11 127.0.0.1 >nul
goto tunggu
:dockerok

rem Versi dikunci lewat 7-GANTI-VERSI.bat (APP_IMAGE_TAG di .env berisi selain latest): jangan diubah.
set "TAG="
for /f "usebackq tokens=1,* delims==" %%a in (`findstr /b /r /c:"APP_IMAGE_TAG=." .env`) do set "TAG=%%~b"
if "%TAG%"=="" set "TAG=latest"
if /i not "%TAG%"=="latest" ( call :log "Versi dikunci pada %TAG% di .env, dilewati. Pakai 7-GANTI-VERSI.bat dan ketik latest untuk membuka kunci." & goto akhir )

rem Aplikasi sengaja dimatikan lewat 3-MATIKAN.bat: jangan dinyalakan sendiri.
set "CID="
for /f "delims=" %%i in ('docker compose ps -q app 2^>nul') do set "CID=%%i"
if "%CID%"=="" ( call :log "Aplikasi sedang tidak menyala, dilewati. Nyalakan dengan 2-NYALAKAN.bat." & goto akhir )
rem Nama image sama dengan docker-compose.yml.
set "REF=ghcr.io/rfer7935/bengkel-pro:%TAG%"
rem Versi baru = id image tag itu berubah setelah pull (SEBELUM boleh kosong bila belum ada di PC). Perintah yang sama dipakai dua kali.
set "OLD="
for /f "delims=" %%i in ('docker image inspect -f "{{.Id}}" %REF% 2^>nul') do set "OLD=%%i"
set "OLDS=belum-ada"
if defined OLD set "OLDS=%OLD:~7,12%"

rem Hanya app yang diunduh; db (MySQL) sengaja tidak pernah diperbarui otomatis.
docker compose pull --quiet app >>"%LOG%" 2>&1
if errorlevel 1 ( call :log "[GAGAL] Unduh gagal. Cek internet, atau login ulang: docker login ghcr.io -u RFer7935. Aplikasi lama tetap jalan." & set "RC=1" & goto akhir )

set "NEW="
for /f "delims=" %%i in ('docker image inspect -f "{{.Id}}" %REF% 2^>nul') do set "NEW=%%i"
if "%NEW%"=="" ( call :log "[GAGAL] Image %REF% tidak terbaca setelah diunduh. Aplikasi lama tetap jalan." & set "RC=1" & goto akhir )
if "%OLD%"=="%NEW%" ( call :log "Sudah versi terbaru: %NEW:~7,12%." & goto akhir )

call :log "Ada versi baru: %OLDS% menjadi %NEW:~7,12%. Backup data dulu."
call 4-BACKUP-DB.bat auto >>"%LOG%" 2>&1
if errorlevel 1 ( call :log "[GAGAL] Backup gagal, update dibatalkan. Aplikasi lama tetap jalan." & set "RC=1" & goto akhir )

docker compose up -d --no-deps app >>"%LOG%" 2>&1
if errorlevel 1 ( call :log "[GAGAL] Tidak bisa menyalakan versi baru. Coba 2-NYALAKAN.bat, atau 7-GANTI-VERSI.bat untuk kembali ke versi lama." & set "RC=1" & goto akhir )

ping -n 11 127.0.0.1 >nul
set "CID="
for /f "delims=" %%i in ('docker compose ps -q app 2^>nul') do set "CID=%%i"
if "%CID%"=="" ( call :log "[GAGAL] Aplikasi tidak menyala setelah update. Coba 2-NYALAKAN.bat." & set "RC=1" & goto akhir )
set "DIBUAT="
for /f "delims=" %%i in ('docker image inspect -f "{{.Created}}" %REF%') do set "DIBUAT=%%i"
call :log "Update selesai. Versi berjalan: %NEW:~7,12% dibuat %DIBUAT%."
docker image prune -f >>"%LOG%" 2>&1

:akhir
call :log "Selesai dengan kode %RC%."
if "%~1"=="" pause
exit /b %RC%

:log
set "TS="
for /f %%t in ('powershell -NoProfile -Command "Get-Date -Format s"') do set "TS=%%t"
>>"%LOG%" echo %TS% %~1
echo %TS% %~1
exit /b 0
