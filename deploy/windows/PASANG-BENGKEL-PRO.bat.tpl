@echo off
setlocal
title Pasang Bengkel Pro
rem Pemasang satu berkas. Isi paket (compose, skrip, pasang-pcbaru.ps1) ada di baris ::ZIP: di bawah file ini (base64).
rem Baris ::GHT: (token baca GHCR) dan ::KEY: (APP_KEY) ditambahkan oleh build-paket-bat.sh. File ini RAHASIA.
rem Jangan buka dari dalam zip: ekstrak dulu ke folder biasa (mis. Desktop), baru klik dua kali.
net session >nul 2>&1
if not errorlevel 1 goto sudahadmin
echo Meminta izin Administrator...
powershell -NoProfile -Command "Start-Process -FilePath '%~f0' -Verb RunAs"
exit /b
:sudahadmin
set "BP_SELF=%~f0"
set "BP_TMP=%TEMP%\bp-pasang"
if exist "%BP_TMP%" rd /s /q "%BP_TMP%"
mkdir "%BP_TMP%"
powershell -NoProfile -ExecutionPolicy Bypass -Command "$l=Get-Content -LiteralPath $env:BP_SELF | Where-Object { $_.StartsWith('::ZIP:') } | ForEach-Object { $_.Substring(6) }; $z=$env:BP_TMP+'\p.zip'; [IO.File]::WriteAllBytes($z,[Convert]::FromBase64String(-join $l)); Expand-Archive -LiteralPath $z -DestinationPath $env:BP_TMP -Force"
if errorlevel 1 ( echo [GAGAL] Tidak bisa membuka isi pemasang. Ekstrak zip dulu lalu jalankan dari folder biasa. & pause & exit /b 1 )
powershell -NoProfile -ExecutionPolicy Bypass -File "%BP_TMP%\pasang-pcbaru.ps1" -Self "%BP_SELF%" -Src "%BP_TMP%"
set "RC=%errorlevel%"
rd /s /q "%BP_TMP%"
echo.
pause
exit /b %RC%
