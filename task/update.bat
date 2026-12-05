@echo off
setlocal EnableDelayedExpansion
title MedAlert - Update

:: ============================================================================
::  update.bat - Update MedAlert to the latest version from GitHub.
::
::  HOW TO USE : right-click -> "Run as administrator". (Double-clicking works
::               too: the script only writes inside the app folder and a sibling
::               backup folder, same as the app already does for secrets\/logs\,
::               so it does not strictly require elevation.)
::  WHAT IT DOES: downloads only changed files from GitHub,
::    backs up the old copies, applies them, restores on error.
::    secrets and logs folders are never touched.
::                                                                                                 
::  The "update now" button in settings.php runs this file hidden, as
::  update.bat /silent (task\launch_detached.vbs); the web page shows
::  the progress. Double-click it to run the same update with a window.
::  ------------------------------------------------------------------------------------------------------
::  Thai usage guide: see docs/install-guide.html
:: ============================================================================

set "TASKDIR=%~dp0"

echo ============================================================
echo   MedAlert - Update
echo ============================================================
echo.

:: Some Git clients/checkouts on Windows can strip the UTF-8 BOM from update.ps1
:: during transfer, which makes PowerShell fall back to the system's ANSI code
:: page (e.g. Thai 874) to read the file -- corrupting every Thai string and
:: causing confusing parser errors ("Missing closing paren/brace/quote").
:: Self-heal by re-writing the file with a guaranteed-correct UTF-8 BOM first
:: (safe/idempotent -- a no-op if the BOM was already fine).
powershell -NoProfile -ExecutionPolicy Bypass -Command "$p='%TASKDIR%update.ps1'; [System.IO.File]::WriteAllText($p, [System.IO.File]::ReadAllText($p, [System.Text.Encoding]::UTF8), (New-Object System.Text.UTF8Encoding($true)))"

powershell -NoProfile -ExecutionPolicy Bypass -File "%TASKDIR%update.ps1"
set "RC=%errorlevel%"

echo.
echo ============================================================
if %RC% equ 0 (
  echo   Done. See logs\update_status.json for details.
) else (
  echo   FAILED - see logs\update_status.json / logs\update_*.log
  echo   A backup was made before any changes - restore from
  echo   the folder shown in the log if needed.
)
echo ============================================================
echo.
if /i not "%~1"=="/silent" pause
endlocal
