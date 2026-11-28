@echo off
setlocal
cd /d "%~dp0"
echo ==============================================
echo   PASANG BENGKEL PRO
echo ==============================================
docker info >nul 2>&1
if errorlevel 1 (
  echo [GAGAL] Docker Desktop belum jalan. Buka Docker Desktop, tunggu sampai ikon paus tidak bergerak, lalu jalankan lagi.
  pause & exit /b 1
)
if not exist .env (
  copy .env.production.example .env >nul
  echo File .env dibuat dari contoh.
)
findstr /c:"__ISI_DARI_PM__" .env >nul
if not errorlevel 1 (
  echo [GAGAL] APP_KEY di file .env belum diisi. Minta kunci dari pembuat aplikasi, isi, lalu jalankan lagi.
  pause & exit /b 1
)
rem Acak kata sandi database (hanya jika masih berupa tanda __ACAK__, jadi aman dijalankan ulang)
findstr /c:"__ACAK__" .env >nul
if not errorlevel 1 (
  powershell -NoProfile -Command "$c=Get-Content .env; $o=foreach($l in $c){ if($l -match '__ACAK__'){ $p=-join ((48..57)+(65..90)+(97..122)|Get-Random -Count 24|%%{[char]$_}); $l -replace '__ACAK__',$p } else {$l} }; Set-Content -Path .env -Value $o -Encoding ASCII"
  echo Kata sandi database diacak otomatis.
)
echo.
echo Membuka port 80 di Windows Firewall (jaringan pribadi)...
net session >nul 2>&1
if errorlevel 1 (
  echo [PERINGATAN] Tidak dijalankan sebagai Administrator, port 80 TIDAK dibuka.
  echo Agar PC lain bisa mengakses: klik kanan 1-PASANG.bat, pilih "Run as administrator".
) else (
  netsh advfirewall firewall delete rule name="Bengkel Pro HTTP" >nul 2>&1
  netsh advfirewall firewall add rule name="Bengkel Pro HTTP" dir=in action=allow protocol=TCP localport=80 profile=private
)
echo.
echo Mengunduh aplikasi dari GitHub Container Registry (butuh internet)...
docker compose pull
if not errorlevel 1 goto sudahunduh
echo.
echo Unduh gagal. Kemungkinan belum login ke ghcr.io. Login sekarang.
echo Username = akun GitHub yang diberi akses. Password = TOKEN PAT dengan izin read:packages saja, bukan sandi GitHub.
echo Cara membuat token ada di PANDUAN-GHCR.md bagian Operator.
set /p GHUSER=Username GitHub: 
docker login ghcr.io -u %GHUSER%
if errorlevel 1 ( echo [GAGAL] Login ditolak. Periksa username dan token. & pause & exit /b 1 )
docker compose pull
if errorlevel 1 ( echo [GAGAL] Unduh gagal. Cek internet, token, dan akses paket bengkel-pro. & pause & exit /b 1 )
:sudahunduh
docker compose up -d
if errorlevel 1 ( echo [GAGAL] Tidak bisa menyalakan. & pause & exit /b 1 )
echo.
echo ==============================================
echo   SELESAI. Tunggu sekitar 1-2 menit, lalu buka:
echo   Di PC ini      : http://localhost
echo   Dari PC/HP lain: http://ALAMAT-IP-DI-BAWAH
echo ==============================================
ipconfig | findstr /c:"IPv4"
echo.
pause
