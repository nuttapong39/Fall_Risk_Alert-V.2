' launch_detached.vbs
' Runs task\update.bat /silent with NO window and returns immediately. Used by
' system_update_action.php; the web page follows logs\update_status.json.
'
' Why this script exists at all: PHP's exec() WAITS for the command to exit, and
' proc_open()+proc_close() is no good either: on Windows it ties the child to a
' Job Object that is torn down - killing the child - as soon as the PHP request
' finishes. WScript.Shell.Run with bWaitOnReturn=False leaves a genuinely
' independent process behind. No elevation: the update only writes inside the
' app folder and its sibling _backup folder, so this also works when Apache runs
' as a Windows Service (Session 0).
'
' Usage: wscript.exe //B launch_detached.vbs "C:\path\to\update.bat"
Set objShell = CreateObject("WScript.Shell")
objShell.Run """" & WScript.Arguments(0) & """ /silent", 0, False
