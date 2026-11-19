# =====================================================================================
#  Run in WINDOWS PowerShell (as Administrator) on the PC server, once.
#
#  WSL stops by itself when no Windows program is using it, and then the TrustBridge
#  services stop too. This script:
#    1. adds a scheduled task "TrustBridge server" that starts WSL when you log in and
#       keeps it running (a hidden "sleep infinity" inside Ubuntu)
#    2. turns off sleep and hibernate while the PC is plugged in
#
#  Usage (Administrator PowerShell):
#    powershell -ExecutionPolicy Bypass -File .\windows-keep-wsl-running.ps1
#    (add  -Distro "Ubuntu"  if  wsl -l -v  shows your Ubuntu under another name)
#
#  Undo:  Unregister-ScheduledTask -TaskName "TrustBridge server" -Confirm:$false
# =====================================================================================
param([string]$Distro = "Ubuntu-24.04")

$installed = (wsl.exe -l -q) -replace "`0", "" | Where-Object { $_.Trim() -ne "" }
if ($installed -notcontains $Distro) {
    Write-Host "WSL distro '$Distro' not found. Installed: $($installed -join ', ')"
    Write-Host "Run again with -Distro ""<name>""."
    exit 1
}

# Hidden PowerShell that starts WSL and keeps it alive (systemd then starts the three services).
$keepAlive = "Start-Process wsl.exe -ArgumentList '-d','$Distro','--exec','/bin/sleep','infinity' -WindowStyle Hidden"
$action    = New-ScheduledTaskAction -Execute "powershell.exe" `
             -Argument "-NoProfile -WindowStyle Hidden -Command `"$keepAlive`""
$trigger   = New-ScheduledTaskTrigger -AtLogOn -User $env:USERNAME
$settings  = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries `
             -ExecutionTimeLimit (New-TimeSpan -Seconds 0) -StartWhenAvailable
Register-ScheduledTask -TaskName "TrustBridge server" -Action $action -Trigger $trigger -Settings $settings `
    -Description "Keeps WSL ($Distro) running so the TrustBridge demo server stays online." -Force | Out-Null
Write-Host "Scheduled task 'TrustBridge server' added (runs when $env:USERNAME logs in)."

# Never sleep or hibernate on mains power (the screen may still turn off).
powercfg /change standby-timeout-ac 0
powercfg /change hibernate-timeout-ac 0
Write-Host "Sleep and hibernate turned off while plugged in."

# Start it now as well, without waiting for the next login.
Start-ScheduledTask -TaskName "TrustBridge server"
Write-Host "WSL started. Check in Ubuntu:  systemctl status trustbridge-web trustbridge-tunnel"
