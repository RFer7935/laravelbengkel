# Dijalankan oleh PASANG-BENGKEL-PRO.bat (sudah Administrator). ASCII saja agar aman di Windows PowerShell 5.1.
# Token GHCR dan APP_KEY dibaca dari baris penanda di file bat (-Self); tidak pernah ditampilkan.
param([Parameter(Mandatory = $true)][string]$Self, [Parameter(Mandatory = $true)][string]$Src)
$ErrorActionPreference = 'Continue'   # perintah native menulis ke stderr; cek $LASTEXITCODE sendiri
$Dir = 'C:\BengkelPro'
$Image = 'https://desktop.docker.com/win/main/amd64/Docker%20Desktop%20Installer.exe'

function Say($t) { Write-Host $t }
function Stop-Here($t) { Write-Host ''; Write-Host "[GAGAL] $t" -ForegroundColor Red; exit 1 }
function Get-Marker($name) {
  $m = Select-String -LiteralPath $Self -Pattern ('^::' + $name + ':(.+)$') | Select-Object -First 1
  if (-not $m) { Stop-Here "Penanda $name tidak ada di file pemasang. Minta paket baru dari pembuat aplikasi." }
  return $m.Matches[0].Groups[1].Value.Trim()
}
function Get-Docker {
  $c = Get-Command docker.exe -ErrorAction SilentlyContinue
  if ($c) { return $c.Source }
  $p = Join-Path $env:ProgramFiles 'Docker\Docker\resources\bin\docker.exe'
  if (Test-Path $p) { return $p }
  return $null
}
function Test-Engine { & $script:docker info *> $null; return ($LASTEXITCODE -eq 0) }
function Dc { & $script:docker compose @args }

Say '=============================================='
Say '  PASANG BENGKEL PRO - PC BARU'
Say '=============================================='

# ---- 1. Docker Desktop ----
$docker = Get-Docker
if (-not $docker) {
  Say 'Docker Desktop belum terpasang. Mengunduh dari docker.com (butuh internet, +/- 600 MB)...'
  $inst = Join-Path $env:TEMP 'DockerDesktopInstaller.exe'
  $ok = $false
  $curl = Join-Path $env:SystemRoot 'System32\curl.exe'
  if (Test-Path $curl) {
    & $curl -L --fail --retry 3 -o $inst $Image
    $ok = ($LASTEXITCODE -eq 0) -and (Test-Path $inst) -and ((Get-Item $inst).Length -gt 100MB)
  }
  if ($ok) {
    Say 'Memasang Docker Desktop (beberapa menit, jangan ditutup)...'
    $p = Start-Process -FilePath $inst -ArgumentList 'install', '--quiet', '--accept-license', '--backend=wsl-2' -Wait -PassThru
    if ($p.ExitCode -ne 0 -and $p.ExitCode -ne 3010) { Stop-Here "Pemasangan Docker Desktop gagal (kode $($p.ExitCode)). Pastikan Windows 10/11 versi terbaru dan virtualisasi aktif di BIOS." }
  } elseif (Get-Command winget.exe -ErrorAction SilentlyContinue) {
    Say 'Unduh langsung gagal, mencoba lewat winget...'
    & winget.exe install -e --id Docker.DockerDesktop --silent --accept-package-agreements --accept-source-agreements
    if ($LASTEXITCODE -ne 0) { Stop-Here 'Pemasangan Docker Desktop lewat winget gagal. Cek internet lalu jalankan pemasang ini lagi.' }
  } else {
    Stop-Here 'Tidak bisa mengunduh Docker Desktop. Cek internet lalu jalankan pemasang ini lagi.'
  }
  Remove-Item $inst -Force -ErrorAction SilentlyContinue
  Say 'Menyiapkan WSL2...'
  try { & wsl.exe --install --no-distribution *> $null } catch { }
  try { & wsl.exe --update *> $null } catch { }
  Write-Host ''
  Write-Host '*** Docker Desktop sudah terpasang. PC HARUS DI-RESTART. ***' -ForegroundColor Yellow
  Write-Host 'Setelah restart dan Docker Desktop menyala, klik dua kali PASANG-BENGKEL-PRO.bat lagi (pemasangan dilanjutkan).'
  $a = Read-Host 'Restart sekarang? Ketik Y lalu Enter (selain itu = nanti sendiri)'
  if ($a -match '^[Yy]') { Restart-Computer -Force }
  exit 0
}
# docker-credential-desktop ada di folder ini; harus ikut PATH agar docker login bisa menyimpan kredensial
$bin = Join-Path $env:ProgramFiles 'Docker\Docker\resources\bin'
if ((Test-Path $bin) -and ($env:Path -notlike "*$bin*")) { $env:Path = "$bin;$env:Path" }

# ---- 2. Tunggu mesin Docker ----
if (-not (Test-Engine)) {
  $dd = Join-Path $env:ProgramFiles 'Docker\Docker\Docker Desktop.exe'
  if ((Test-Path $dd) -and -not (Get-Process -Name 'Docker Desktop' -ErrorAction SilentlyContinue)) {
    Say 'Menyalakan Docker Desktop...'
    Start-Process $dd
  }
  Say 'Menunggu mesin Docker siap (maksimal 5 menit; pertama kali bisa lama)...'
  $up = $false
  for ($i = 0; $i -lt 60; $i++) { Start-Sleep -Seconds 5; if (Test-Engine) { $up = $true; break } }
  if (-not $up) {
    Stop-Here 'Mesin Docker belum menyala. Jika Docker Desktop baru dipasang, restart PC lalu jalankan pemasang ini lagi. Jika muncul jendela Docker Desktop meminta setuju/WSL update, selesaikan dulu, lalu jalankan lagi.'
  }
}
Say 'Docker siap.'

# ---- 3. Login GHCR (token tidak ditampilkan) ----
$tok = Get-Marker 'GHT'
$tok | & $docker login ghcr.io -u RFer7935 --password-stdin *> $null
$rc = $LASTEXITCODE
$tok = $null
if ($rc -ne 0) { Stop-Here 'Login ke ghcr.io ditolak (token kedaluwarsa atau tidak ada akses). Minta paket pemasang baru dari pembuat aplikasi.' }
Say 'Login ke GitHub Container Registry berhasil.'

# ---- 4. Berkas instalasi ----
foreach ($d in '', 'init', 'backup', 'logs') { New-Item -ItemType Directory -Force -Path (Join-Path $Dir $d) | Out-Null }
Copy-Item (Join-Path $Src 'docker-compose.yml') $Dir -Force
Get-ChildItem -Path $Src -Filter '*.bat' | ForEach-Object { Copy-Item $_.FullName $Dir -Force }
$envFile = Join-Path $Dir '.env'
if (Test-Path $envFile) {
  Say '.env sudah ada, dipertahankan (pemasangan ulang tidak mengubah data).'
} else {
  # volume lama + .env baru = kata sandi database tidak cocok; hentikan daripada merusak
  $vol = & $docker volume ls -q --filter 'name=bengkel-pro_db_data'
  if ($vol) { Stop-Here 'Ada data database lama (volume bengkel-pro_db_data) tetapi .env hilang. Jangan lanjut; hubungi pembuat aplikasi.' }
  $key = Get-Marker 'KEY'
  $rng = [Security.Cryptography.RandomNumberGenerator]::Create()
  $chars = [char[]]'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789'
  function New-Pass { $b = New-Object byte[] 24; $rng.GetBytes($b); -join ($b | ForEach-Object { $chars[$_ % $chars.Length] }) }
  $txt = [IO.File]::ReadAllText((Join-Path $Src '.env.template'))
  $txt = $txt.Replace('__ISI_DARI_PM__', $key)
  while ($txt.Contains('__ACAK__')) { $i = $txt.IndexOf('__ACAK__'); $txt = $txt.Substring(0, $i) + (New-Pass) + $txt.Substring($i + 8) }
  [IO.File]::WriteAllText($envFile, ($txt -replace "`r`n", "`n"), (New-Object Text.UTF8Encoding $false))
  $key = $null
  Say '.env dibuat (kata sandi database diacak otomatis).'
}

# Firewall port 80 jaringan Private (sudah Administrator)
& netsh.exe advfirewall firewall delete rule name="Bengkel Pro HTTP" *> $null
& netsh.exe advfirewall firewall add rule name="Bengkel Pro HTTP" dir=in action=allow protocol=TCP localport=80 profile=private *> $null

# ---- 5. Unduh dan nyalakan ----
Push-Location $Dir
Say 'Mengunduh aplikasi dan database (beberapa menit)...'
Dc pull
if ($LASTEXITCODE -ne 0) { Pop-Location; Stop-Here 'Unduh gagal. Cek internet lalu jalankan pemasang ini lagi (aman diulang).' }
Dc up -d
if ($LASTEXITCODE -ne 0) { Pop-Location; Stop-Here 'Tidak bisa menyalakan aplikasi. Lihat: docker compose logs app (di C:\BengkelPro).' }

Say 'Menunggu aplikasi siap (migrasi database pertama bisa 2-3 menit)...'
$ready = $false
for ($i = 0; $i -lt 60; $i++) {
  try { $r = Invoke-WebRequest -Uri 'http://localhost/' -UseBasicParsing -TimeoutSec 5; if ($r.StatusCode -eq 200) { $ready = $true; break } } catch { }
  Start-Sleep -Seconds 5
}
if (-not $ready) { Write-Host '[PERINGATAN] Aplikasi belum menjawab setelah 5 menit. Tunggu sebentar lalu buka http://localhost; bila tetap gagal: docker compose logs app' -ForegroundColor Yellow }
Pop-Location

Start-Process 'http://localhost'
Say ''
Say '=============================================='
Say '  SELESAI. Bengkel Pro terpasang di C:\BengkelPro'
Say '  Di PC ini      : http://localhost'
$ips = Get-NetIPAddress -AddressFamily IPv4 -ErrorAction SilentlyContinue |
  Where-Object { $_.IPAddress -notmatch '^(127|169\.254)\.' -and $_.InterfaceAlias -notmatch 'vEthernet|WSL|Loopback|Docker' }
foreach ($ip in $ips) { Say "  Dari PC/HP lain: http://$($ip.IPAddress)" }
Say '  Pindah data lama: 4-BACKUP-DB.bat di server lama, salin .sql ke C:\BengkelPro\backup, lalu 5-PULIHKAN-DB.bat di sini.'
Say '=============================================='
exit 0
