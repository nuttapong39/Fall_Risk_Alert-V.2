<#
  update.ps1
  ตัวทำงานจริงของระบบอัปเดตเวอร์ชัน MedAlert (เรียกผ่าน update.bat หรือจากปุ่มในเว็บ)

  ขั้นตอน (ดู docs/adr/0007):
    1-3) task/update_files.php: ตรวจไฟล์ที่เปลี่ยน -> ดาวน์โหลดเฉพาะไฟล์นั้นไปพัก -> สำรองไฟล์เดิม
         ไป ..\_backup\ -> วางทับ (พังกลางทางคืนค่าเดิมเอง)
         ถ้าดึงจาก GitHub ทีละไฟล์ไม่ได้ -> ดาวน์โหลด ZIP ด้วย PowerShell แล้วให้ตัวเดียวกันวาง
    4)   รัน db_migrate.php (สร้างตารางที่ขาด) + รีเฟรช CA certificate bundle ที่ PHP/cURL ใช้ตรวจ SSL
         (curl.cainfo/openssl.cafile) ถ้าตั้งค่าไว้ — best-effort เสมอ
    5)   แจ้งเตือนผลสำเร็จ
  สถานะเขียนลง logs\update_status.json (หน้าเว็บ poll) + logs\update_<timestamp>.log

  ไม่แตะ secrets/ และ logs/ ของ รพ. ไม่ว่าทางไหน
#>

$ErrorActionPreference = 'Stop'
# ผลลัพธ์จาก php.exe เป็น UTF-8 (ค่าเริ่มต้นของเครื่องภาษาไทยคือ 874)
try { [Console]::OutputEncoding = [System.Text.Encoding]::UTF8 } catch {}

$AppDir  = Split-Path -Parent $PSScriptRoot        # .../task/update.ps1 -> .../ (app root)
$LogDir  = Join-Path $AppDir 'logs'
if (!(Test-Path $LogDir)) { New-Item -ItemType Directory -Path $LogDir -Force | Out-Null }
$Stamp      = Get-Date -Format 'yyyyMMdd_HHmmss'
$LogFile    = Join-Path $LogDir "update_$Stamp.log"
$StatusFile = Join-Path $LogDir 'update_status.json'

$script:LastStep = 0
$script:Fresh = $true
function Set-Status([string]$status, [string]$message, [int]$step = 0, [hashtable]$extra = @{}) {
  if ($step -gt 0) { $script:LastStep = $step }
  $obj = [ordered]@{}
  # รวมกับค่าที่ update_files.php เขียนไว้ (รายการไฟล์ เปอร์เซ็นต์) — ยกเว้นการเขียนครั้งแรกของรอบ
  if (!$script:Fresh -and (Test-Path -LiteralPath $StatusFile)) {
    $old = [System.IO.File]::ReadAllText($StatusFile, [System.Text.Encoding]::UTF8) | ConvertFrom-Json
    foreach ($p in $old.PSObject.Properties) { $obj[$p.Name] = $p.Value }
    if ($step -le 0 -and $old.step) { $script:LastStep = [int]$old.step }
  }
  $script:Fresh = $false
  $obj['status'] = $status; $obj['message'] = $message; $obj['step'] = $script:LastStep; $obj['totalSteps'] = 5
  $obj['updatedAt'] = (Get-Date -Format 's')
  foreach ($k in $extra.Keys) { $obj[$k] = $extra[$k] }
  # ต้องเขียน UTF-8 แบบ "ไม่มี BOM" — Set-Content -Encoding UTF8 บน PowerShell 5.1 ใส่ BOM
  # ให้เสมอ ทำให้ json_decode ฝั่ง PHP อ่านไฟล์นี้ไม่ผ่าน
  [System.IO.File]::WriteAllText($StatusFile, ($obj | ConvertTo-Json -Compress -Depth 6), (New-Object System.Text.UTF8Encoding($false)))
  $line = "[$($obj.updatedAt)] [$status] $message"
  Add-Content -LiteralPath $LogFile -Value $line -Encoding UTF8
  Write-Host $line
}

function Find-Php {
  foreach ($c in @('C:\xampp\php\php.exe', (Join-Path $AppDir '..\..\php\php.exe'))) {
    if (Test-Path $c) { return (Resolve-Path $c).Path }
  }
  $cmd = Get-Command php -ErrorAction SilentlyContinue
  if ($cmd) { return $cmd.Source }
  return $null
}

# รัน update_files.php แล้วคืน exit code (0 สำเร็จ, 2 ดึงจาก GitHub ไม่ได้ ยังไม่แตะไฟล์)
function Invoke-FileUpdate([string]$source) {
  $phpArgs = @((Join-Path $PSScriptRoot 'update_files.php'), "--backup=$BackupDir")
  if ($source) { $phpArgs += "--source=$source" }
  $prev = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
  try {
    & $PhpExe @phpArgs 2>&1 | ForEach-Object { Add-Content -LiteralPath $LogFile -Value "$_" -Encoding UTF8; Write-Host "$_" }
    return $LASTEXITCODE
  } finally { $ErrorActionPreference = $prev }
}

try {
  Set-Status 'running' "เริ่มอัปเดต (โฟลเดอร์: $AppDir)" 1 @{ percent = 1 }

  $BackupRoot = Join-Path (Split-Path -Parent $AppDir) '_backup'
  $BackupDir  = Join-Path $BackupRoot "$(Split-Path -Leaf $AppDir)_files_$Stamp"
  $PhpExe = Find-Php
  if (!$PhpExe) { throw 'ไม่พบ php.exe — ยังไม่ได้แก้ไฟล์ใด' }

  # ── 1-3) อัปเดตไฟล์โค้ด: โหลดเฉพาะไฟล์ที่เปลี่ยน ───────────────────────────
  $rc = Invoke-FileUpdate $null
  if ($rc -eq 2) {
    # ── ทางสำรอง: ZIP ทั้งก้อนด้วย PowerShell (ใช้ใบรับรองของ Windows จึงผ่านแม้ CA bundle ของ PHP เก่า) ──
    Set-Status 'running' 'ดาวน์โหลดทีละไฟล์ไม่ได้ -> ดาวน์โหลด ZIP จาก GitHub (อาจใช้เวลาหลายนาที)' 2 @{ indeterminate = $true; percent = 10; failure = $null }
    $ZipUrl     = 'https://github.com/nuttapong39/Fall_Risk_Alert-V.2/archive/refs/heads/master.zip'
    $TmpZip     = Join-Path $env:TEMP "medalert_update_$Stamp.zip"
    $TmpExtract = Join-Path $env:TEMP "medalert_update_extract_$Stamp"

    # ดาวน์โหลด+แตกไฟล์ ZIP มี retry — เน็ตบางที่ (เช่น รพ. หลังพร็อกซี/ไฟร์วอลล์) ตัดคอนเนกชัน
    # ที่ค้างนานกลางทางไฟล์ใหญ่บ่อย (เจอจริง: หลุดตอนนาทีที่ 14 ด้วย "connection was closed
    # unexpectedly") — ใช้ retry ไม่ใช่เพิ่ม timeout เพราะสาเหตุคือ connection reset ไม่ใช่ timeout
    $maxAttempts = 4
    $lastError   = $null
    $downloadOk  = $false
    for ($attempt = 1; $attempt -le $maxAttempts; $attempt++) {
      try {
        if ($attempt -gt 1) {
          Set-Status 'running' "ดาวน์โหลด ZIP ไม่สำเร็จ กำลังลองใหม่ (ครั้งที่ $attempt/$maxAttempts)..." 2
        }
        Remove-Item -LiteralPath $TmpZip -Force -ErrorAction SilentlyContinue
        Remove-Item -LiteralPath $TmpExtract -Recurse -Force -ErrorAction SilentlyContinue
        Invoke-WebRequest -Uri $ZipUrl -OutFile $TmpZip -UseBasicParsing
        Expand-Archive -Path $TmpZip -DestinationPath $TmpExtract -Force
        $downloadOk = $true
        break
      } catch {
        $lastError = $_.Exception.Message
        Add-Content -LiteralPath $LogFile -Value "[$(Get-Date -Format 's')] [warn] ดาวน์โหลด/แตกไฟล์ ZIP ล้มเหลว (ครั้งที่ $attempt/$maxAttempts): $lastError"
        if ($attempt -lt $maxAttempts) { Start-Sleep -Seconds (10 * $attempt) }
      }
    }
    if (!$downloadOk) {
      throw "ดาวน์โหลด ZIP จาก GitHub ล้มเหลวหลังลองแล้ว $maxAttempts ครั้ง ($lastError) — ตรวจการเชื่อมต่ออินเทอร์เน็ต/proxy ของเครื่องนี้ หรือติดตั้ง git แล้วให้ระบบใช้ git fetch แทน (ข้อมูลน้อยกว่ามาก)"
    }

    $SrcRoot = Get-ChildItem -Path $TmpExtract -Directory | Select-Object -First 1
    if (!$SrcRoot) { throw 'แตกไฟล์ ZIP แล้วไม่พบโฟลเดอร์โค้ด' }

    Set-Status 'running' 'ดาวน์โหลด ZIP แล้ว กำลังติดตั้งไฟล์ที่เปลี่ยน' 3 @{ indeterminate = $false; percent = 70 }
    $rc = Invoke-FileUpdate $SrcRoot.FullName

    Remove-Item -LiteralPath $TmpZip -Force -ErrorAction SilentlyContinue
    Remove-Item -LiteralPath $TmpExtract -Recurse -Force -ErrorAction SilentlyContinue
  }
  if ($rc -ne 0) { throw "อัปเดตไฟล์ไม่สำเร็จ (code $rc)" }

  # ── 4) Migration: สร้างตาราง/คอลัมน์ที่อาจเพิ่มมาใหม่ ─────────────────────
  Set-Status 'running' 'กำลังตรวจ/สร้างตาราง DB ที่ขาด (migration)...' 4 @{ percent = 91 }
  $prevEap = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
  $migrateOut = & $PhpExe (Join-Path $AppDir 'db_migrate.php') 2>&1 | ForEach-Object { "$_" }
  $migrateRc = $LASTEXITCODE
  $ErrorActionPreference = $prevEap
  $migrateOut | ForEach-Object { Add-Content -LiteralPath $LogFile -Value $_ -Encoding UTF8 }
  if ($migrateRc -ne 0 -or ($migrateOut | Where-Object { $_ -like "$([char]0x2717)*" -or $_ -like 'migration *' })) {
    Set-Status 'running' 'สร้างตารางฐานข้อมูลไม่ครบ' 4 @{ warning = 'ปรับฐานข้อมูลไม่สำเร็จบางส่วน — กด "Setup MedAlert_DB" ในหน้าตั้งค่าฐานข้อมูล' }
  }

  # ── 3.5) รีเฟรช CA certificate bundle ที่ PHP/cURL ใช้ตรวจ SSL (curl.cainfo/openssl.cafile) ──
  # เคสจริงที่เจอ: รพ.หนึ่งใช้ curl-ca-bundle.crt ที่ค้างมาตั้งแต่ปี 2022 ทำให้ HTTPS ทุกทาง
  # จาก PHP/cURL พังหมด (root CA ใหม่ๆ เช่น Sectigo Public Server Authentication Root R46
  # ไม่อยู่ใน bundle เก่า) — ขั้นตอนนี้ best-effort เสมอ พลาดแล้วต้อง "ข้าม" ห้ามทำให้อัปเดต
  # ทั้งก้อนดูเหมือนล้มเหลว (เหมือนขั้นแจ้งเตือนด้านล่าง) และไม่สั่ง restart Apache เอง เพราะ
  # PHP/cURL อ่านเนื้อหาไฟล์นี้ใหม่ทุกครั้งที่เชื่อมต่ออยู่แล้ว (พาธใน php.ini ไม่ได้เปลี่ยน)
  try {
    if (!$PhpExe) {
      Add-Content -LiteralPath $LogFile -Value "[$(Get-Date -Format 's')] [warn] ไม่พบ php.exe — ข้ามการอัปเดต CA bundle (ตรวจสอบ/อัปเดตเองภายหลังได้)"
    } else {
      $caRaw = (& $PhpExe -r "echo ini_get('curl.cainfo') ?: ini_get('openssl.cafile');" 2>$null | Out-String).Trim()

      if ([string]::IsNullOrWhiteSpace($caRaw)) {
        Add-Content -LiteralPath $LogFile -Value "[$(Get-Date -Format 's')] [info] PHP ไม่ได้ตั้งค่า curl.cainfo/openssl.cafile ไว้ — ข้ามขั้นตอนอัปเดต CA bundle (ไม่มีไฟล์ต้องรีเฟรช)"
      } elseif (!(Test-Path -LiteralPath $caRaw)) {
        Add-Content -LiteralPath $LogFile -Value "[$(Get-Date -Format 's')] [warn] curl.cainfo/openssl.cafile ชี้ไปที่ไฟล์ที่ไม่พบ ($caRaw) — ข้ามขั้นตอนอัปเดต CA bundle"
      } else {
        $CaBundlePath = $caRaw
        Set-Status 'running' 'กำลังตรวจสอบ/อัปเดตชุดใบรับรอง CA (CA bundle) สำหรับ HTTPS...' 4 @{ percent = 94 }

        $CaUrl         = 'https://curl.se/ca/cacert.pem'
        $CaTmpFile     = Join-Path $env:TEMP "medalert_cacert_$Stamp.pem"
        $caMaxAttempts = 4
        $caLastError   = $null
        $caDownloadOk  = $false
        for ($attempt = 1; $attempt -le $caMaxAttempts; $attempt++) {
          try {
            if ($attempt -gt 1) {
              Set-Status 'running' "ดาวน์โหลด CA bundle ไม่สำเร็จ กำลังลองใหม่ (ครั้งที่ $attempt/$caMaxAttempts)..." 4
            }
            Remove-Item -LiteralPath $CaTmpFile -Force -ErrorAction SilentlyContinue
            Invoke-WebRequest -Uri $CaUrl -OutFile $CaTmpFile -UseBasicParsing -TimeoutSec 30
            $caDownloadOk = $true
            break
          } catch {
            $caLastError = $_.Exception.Message
            Add-Content -LiteralPath $LogFile -Value "[$(Get-Date -Format 's')] [warn] ดาวน์โหลด CA bundle ล้มเหลว (ครั้งที่ $attempt/$caMaxAttempts): $caLastError"
            if ($attempt -lt $caMaxAttempts) { Start-Sleep -Seconds (10 * $attempt) }
          }
        }

        if (!$caDownloadOk) {
          Add-Content -LiteralPath $LogFile -Value "[$(Get-Date -Format 's')] [warn] ดาวน์โหลด CA bundle จาก curl.se ล้มเหลวหลังลองแล้ว $caMaxAttempts ครั้ง ($caLastError) — ข้ามขั้นตอนนี้ ใช้ไฟล์เดิมต่อไป (ไม่กระทบผลอัปเดตหลัก)"
        } else {
          $validSize    = (Get-Item -LiteralPath $CaTmpFile).Length -ge 50KB
          $validContent = $validSize -and (Select-String -LiteralPath $CaTmpFile -Pattern '-----BEGIN CERTIFICATE-----' -SimpleMatch -Quiet)

          if (!$validSize -or !$validContent) {
            Add-Content -LiteralPath $LogFile -Value "[$(Get-Date -Format 's')] [warn] ไฟล์ CA bundle ที่ดาวน์โหลดมาไม่ผ่านการตรวจสอบ (ขนาด/รูปแบบไม่ถูกต้อง) — ไม่ทับไฟล์เดิมเพื่อความปลอดภัย"
          } else {
            $CaBackupDir = Join-Path $BackupDir '_ca_bundle_backup'
            if (!(Test-Path $CaBackupDir)) { New-Item -ItemType Directory -Path $CaBackupDir -Force | Out-Null }
            $CaBackupFile = Join-Path $CaBackupDir (Split-Path -Leaf $CaBundlePath)
            Copy-Item -LiteralPath $CaBundlePath -Destination $CaBackupFile -Force

            # copy+rename ในโฟลเดอร์เดียวกับไฟล์ปลายทางแทน copy ตรงๆ — rename ในไดรฟ์เดียวกัน
            # เป็น atomic ระดับ NTFS ลดโอกาส Apache อ่านไฟล์ครึ่งเดียวขณะกำลังเขียนทับ
            $CaSwapFile = "$CaBundlePath.new"
            Copy-Item -LiteralPath $CaTmpFile -Destination $CaSwapFile -Force
            Move-Item -LiteralPath $CaSwapFile -Destination $CaBundlePath -Force

            Set-Status 'running' "อัปเดต CA bundle สำเร็จ (สำรองไฟล์เดิมไว้ที่ $CaBackupFile)" 4
          }
        }
        Remove-Item -LiteralPath $CaTmpFile -Force -ErrorAction SilentlyContinue
      }
    }
  } catch {
    Add-Content -LiteralPath $LogFile -Value "[$(Get-Date -Format 's')] [warn] อัปเดต CA bundle ล้มเหลว (ไม่กระทบผลอัปเดตหลัก): $($_.Exception.Message)"
  }

  # ── 4) จบ ─────────────────────────────────────────────────────────────
  $NewVersion = 'ไม่ทราบ'
  $VerFile = Join-Path $AppDir 'VERSION'
  if (Test-Path $VerFile) { $NewVersion = (Get-Content -LiteralPath $VerFile -Raw).Trim() }

  # ── 5) แจ้งเตือน "อัปเดตสำเร็จ" ผ่าน LINE/Telegram — best-effort เสมอ ──────
  # (อัปเดตไฟล์เสร็จสมบูรณ์ไปแล้วตอนนี้ ถ้าแจ้งเตือนพลาดไม่ควรทำให้ดูเหมือนอัปเดตล้มเหลว)
  Set-Status 'running' 'กำลังแจ้งเตือนผลการอัปเดต' 5 @{ percent = 97 }
  if ($PhpExe) {
    try {
      $notifyOut = & $PhpExe (Join-Path $AppDir 'send_update_notification.php') $NewVersion 2>&1
      $notifyOut | ForEach-Object { Add-Content -LiteralPath $LogFile -Value $_ }
    } catch {
      Add-Content -LiteralPath $LogFile -Value "แจ้งเตือนอัปเดตสำเร็จล้มเหลว (ไม่กระทบผลอัปเดต): $($_.Exception.Message)"
    }
  }

  Set-Status 'done' "อัปเดตสำเร็จ — เวอร์ชัน $NewVersion" 5 @{ percent = 100; newVersion = $NewVersion; backup = $BackupDir; failure = $null }
}
catch {
  $why = $_.Exception.Message
  $detail = $null
  try { $detail = ([System.IO.File]::ReadAllText($StatusFile, [System.Text.Encoding]::UTF8) | ConvertFrom-Json).failure } catch {}
  if ($detail) { $why = $detail }
  Set-Status 'error' "อัปเดตล้มเหลว: $why" 0
  exit 1
}
