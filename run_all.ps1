# All-in-one Supervisor for Alpha Garage (MySQL + Apache + Cloudflare Tunnel)
$logFile = "C:\MAMP\htdocs\ALPHA-GARAGE\cloudflared.log"
$cloudflared = "C:\Program Files (x86)\cloudflared\cloudflared.exe"
$apache = "C:\MAMP\bin\apache\bin\httpd.exe"
$apacheConf = "C:\MAMP\conf\apache\httpd.conf"
$mysql = "C:\MAMP\bin\mysql\bin\mysqld.exe"
$mysqlConf = "--defaults-file=C:\MAMP\conf\mysql\my.ini"

# Cleanup any stale processes
Stop-Process -Name httpd, mysqld, cloudflared -Force -ErrorAction SilentlyContinue
Start-Sleep -Seconds 1

# Start MySQL and Apache
Start-Process $mysql -ArgumentList $mysqlConf -WindowStyle Hidden
Start-Process $apache -ArgumentList "-f", $apacheConf -WindowStyle Hidden
Start-Sleep -Seconds 3

# Keep tunnel and services alive indefinitely
while ($true) {
    if (-not (Get-Process mysqld -ErrorAction SilentlyContinue)) {
        Write-Host "Restarting MySQL..."
        Start-Process $mysql -ArgumentList $mysqlConf -WindowStyle Hidden
    }
    if (-not (Get-Process httpd -ErrorAction SilentlyContinue)) {
        Write-Host "Restarting Apache..."
        Start-Process $apache -ArgumentList "-f", $apacheConf -WindowStyle Hidden
    }
    
    Remove-Item $logFile -Force -ErrorAction SilentlyContinue
    Write-Host "Starting Cloudflare Tunnel..."
    & $cloudflared tunnel --url http://localhost:80 --logfile $logFile
    Write-Host "Cloudflare tunnel exited. Restarting in 3 seconds..."
    Start-Sleep -Seconds 3
}
