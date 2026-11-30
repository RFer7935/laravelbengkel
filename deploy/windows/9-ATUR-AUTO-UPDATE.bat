@echo off
setlocal
cd /d "%~dp0"
rem Jalankan dengan klik biasa (jangan Run as administrator): tugas harus milik pengguna Windows yang login ke ghcr.io di Docker Desktop.
set "AU_BAT=%~dp08-AUTO-UPDATE.bat"
:menu
echo.
echo UPDATE OTOMATIS Bengkel Pro
echo   1. Aktifkan / ubah jam
echo   2. Matikan
echo   3. Status
echo   0. Keluar
set "PILIH="
set /p PILIH=Pilih: 
if "%PILIH%"=="1" goto aktif
if "%PILIH%"=="2" goto matikan
if "%PILIH%"=="3" goto status
if "%PILIH%"=="0" exit /b 0
goto menu

:aktif
set "JAM="
set /p JAM=Jam pemeriksaan harian, format JJ:MM 24 jam (kosong = 05:30): 
if "%JAM%"=="" set "JAM=05:30"
set "AU_JAM=%JAM%"
powershell -NoProfile -Command "try{[void][datetime]::ParseExact($env:AU_JAM,'HH:mm',[cultureinfo]::InvariantCulture)}catch{exit 1}"
if errorlevel 1 ( echo [GAGAL] Format jam salah. Contoh: 05:30 atau 18:45 & goto menu )
powershell -NoProfile -Command "$ErrorActionPreference='Stop'; try{ $q=[char]34; $d=[datetime]::ParseExact($env:AU_JAM,'HH:mm',[cultureinfo]::InvariantCulture); $k=[string][char]39; $b=$env:AU_BAT.Replace($k,$k+$k); $a=New-ScheduledTaskAction -Execute 'powershell.exe' -Argument ('-NoProfile -WindowStyle Hidden -Command '+$q+'& '+$k+$b+$k+' auto; exit $LASTEXITCODE'+$q); $t=New-ScheduledTaskTrigger -Daily -At $d; $s=New-ScheduledTaskSettingsSet -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Hours 2); $p=New-ScheduledTaskPrincipal -UserId ($env:USERDOMAIN+'\'+$env:USERNAME) -LogonType Interactive -RunLevel Limited; Register-ScheduledTask -TaskName 'BengkelPro-AutoUpdate' -Action $a -Trigger $t -Settings $s -Principal $p -Force | Out-Null }catch{ Write-Host $_.Exception.Message; exit 1 }"
if errorlevel 1 ( echo [GAGAL] Tugas terjadwal tidak bisa dibuat. & goto menu )
echo Aktif: tiap hari jam %JAM%. Jika PC mati pada jam itu, dijalankan begitu PC menyala.
echo Syarat: PC menyala, pengguna Windows ini sudah login, Docker Desktop jalan.
echo Pastikan sudah login ke GHCR: docker login ghcr.io -u RFer7935
goto menu

:matikan
powershell -NoProfile -Command "if(Get-ScheduledTask -TaskName 'BengkelPro-AutoUpdate' -ErrorAction SilentlyContinue){ Unregister-ScheduledTask -TaskName 'BengkelPro-AutoUpdate' -Confirm:$false; 'Update otomatis dimatikan.' } else { 'Memang belum aktif.' }"
goto menu

:status
powershell -NoProfile -Command "$t=Get-ScheduledTask -TaskName 'BengkelPro-AutoUpdate' -ErrorAction SilentlyContinue; if(-not $t){ 'Update otomatis: MATI (belum diaktifkan).'; exit 0 }; $i=Get-ScheduledTaskInfo -TaskName 'BengkelPro-AutoUpdate'; 'Update otomatis: AKTIF, status tugas: '+$t.State; 'Jam harian      : '+([datetime]$t.Triggers[0].StartBoundary).ToString('HH:mm'); 'Berikutnya      : '+$i.NextRunTime; if($i.LastRunTime.Year -lt 2000){ 'Terakhir jalan  : belum pernah' } else { 'Terakhir jalan  : '+$i.LastRunTime; 'Hasil terakhir  : '+$i.LastTaskResult+' (0 = sukses)' }"
echo.
echo 15 baris terakhir logs\auto-update.log:
if exist "logs\auto-update.log" powershell -NoProfile -Command "Get-Content -Tail 15 'logs\auto-update.log'"
if not exist "logs\auto-update.log" echo (belum ada log)
goto menu
