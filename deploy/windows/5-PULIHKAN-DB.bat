@echo off
cd /d "%~dp0"
echo Daftar backup yang tersedia:
echo.
dir /b /o-n backup\*.sql 2>nul
if errorlevel 1 ( echo ^(belum ada backup^) & pause & exit /b 1 )
echo.
set /p NAMA=Ketik nama file backup yang mau dipulihkan (contoh bengkel-20261128-1700.sql): 
if not exist "backup\%NAMA%" ( echo [GAGAL] File tidak ditemukan. & pause & exit /b 1 )
echo.
echo PERINGATAN: semua data sekarang akan DIGANTI dengan isi %NAMA%.
echo Data yang diinput setelah backup itu akan HILANG.
set /p YAKIN=Ketik YA (huruf besar) lalu Enter untuk melanjutkan: 
if not "%YAKIN%"=="YA" ( echo Dibatalkan. & pause & exit /b 0 )
echo Membuat backup pengaman dulu...
call 4-BACKUP-DB.bat auto
if errorlevel 1 ( echo [GAGAL] Backup pengaman gagal, pemulihan dibatalkan. & pause & exit /b 1 )
docker compose stop app
docker compose exec -T db sh -c "MYSQL_PWD=$MYSQL_ROOT_PASSWORD mysql -uroot $MYSQL_DATABASE" < "backup\%NAMA%"
if errorlevel 1 ( echo [GAGAL] Pemulihan gagal. Backup pengaman ada di folder backup. & docker compose start app & pause & exit /b 1 )
docker compose start app
echo Pemulihan selesai.
pause
