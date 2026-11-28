# Cloudflare Tunnel Auto-Restart Supervisor
$logFile = "C:\MAMP\htdocs\ALPHA-GARAGE\cloudflared.log"
$cloudflared = "C:\Program Files (x86)\cloudflared\cloudflared.exe"

while ($true) {
    Write-Host "Starting Cloudflare Tunnel..."
    Remove-Item $logFile -Force -ErrorAction SilentlyContinue
    & $cloudflared tunnel --url http://localhost:80 --logfile $logFile
    Write-Host "Cloudflare tunnel exited. Restarting in 3 seconds..."
    Start-Sleep -Seconds 3
}
