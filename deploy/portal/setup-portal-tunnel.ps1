param(
  [string]$XamppRoot = 'C:\xampp'
)

$ErrorActionPreference = 'Stop'
$xamppRootFull = [System.IO.Path]::GetFullPath($XamppRoot).TrimEnd([char]92)
$expectedXamppRoot = 'C:\xampp'
if (-not $xamppRootFull.Equals($expectedXamppRoot, [System.StringComparison]::OrdinalIgnoreCase)) {
  throw "This portal vhost is restricted to: $expectedXamppRoot"
}

$apacheRoot = Join-Path $xamppRootFull 'apache'
$httpdExe = Join-Path $apacheRoot 'bin\httpd.exe'
$apacheConf = Join-Path $apacheRoot 'conf\httpd.conf'
$vhostPath = Join-Path $apacheRoot 'conf\extra\httpd-hygears-portal.conf'
$authFilePath = Join-Path $xamppRootFull 'hygears-demo-access.htpasswd'
$credentialsPath = Join-Path $xamppRootFull 'hygears-demo-access.txt'
$siteRoot = Join-Path $xamppRootFull 'htdocs\hygears-web-portal'
$configPath = Join-Path $siteRoot 'config.php'
$templatePath = Join-Path $PSScriptRoot 'httpd-hygears-portal.conf'

foreach ($path in @($httpdExe, $apacheConf, $authFilePath, $credentialsPath, $siteRoot, $configPath, $templatePath)) {
  if (-not (Test-Path -LiteralPath $path)) { throw "Required file is missing: $path" }
}
if (Test-Path -LiteralPath $vhostPath) {
  throw "Refusing to overwrite existing portal vhost: $vhostPath"
}

$credentialText = Get-Content -LiteralPath $credentialsPath -Raw
$userName = [regex]::Match($credentialText, '(?m)^Username: ([A-Za-z0-9_-]+)\r?$').Groups[1].Value
$password = [regex]::Match($credentialText, '(?m)^Password: ([A-Za-z0-9_-]{32})\r?$').Groups[1].Value
if (-not $userName -or -not $password) {
  throw "Shared credentials file has an unexpected format: $credentialsPath"
}

$vhostContent = Get-Content -LiteralPath $templatePath -Raw
[System.IO.File]::WriteAllText($vhostPath, $vhostContent, [System.Text.UTF8Encoding]::new($false))

$httpdText = [System.IO.File]::ReadAllText($apacheConf)
if ($httpdText -match '(?m)^\s*Listen\s+127\.0\.0\.1:8082\s*$' -or $httpdText -match 'httpd-hygears-portal\.conf') {
  Remove-Item -LiteralPath $vhostPath -Force -ErrorAction SilentlyContinue
  throw 'Apache already contains a Hygears portal listener/include; refusing to add a duplicate.'
}

$apacheBackup = "$apacheConf.hygears-portal-$(Get-Date -Format 'yyyyMMdd-HHmmss').bak"
Copy-Item -LiteralPath $apacheConf -Destination $apacheBackup
$appendix = "`r`n`r`n# Hygears web portal tunnel; loopback only.`r`nListen 127.0.0.1:8082`r`nInclude conf/extra/httpd-hygears-portal.conf`r`n"
[System.IO.File]::AppendAllText($apacheConf, $appendix, [System.Text.Encoding]::ASCII)

$stdoutPath = Join-Path $env:TEMP ('hygears-portal-httpd-out-' + [guid]::NewGuid().ToString('N') + '.txt')
$stderrPath = Join-Path $env:TEMP ('hygears-portal-httpd-err-' + [guid]::NewGuid().ToString('N') + '.txt')
$test = Start-Process -FilePath $httpdExe -ArgumentList @('-t', '-f', "`"$apacheConf`"") `
  -WorkingDirectory (Join-Path $apacheRoot 'bin') -Wait -PassThru -NoNewWindow `
  -RedirectStandardOutput $stdoutPath -RedirectStandardError $stderrPath
$testOutput = @((Get-Content -LiteralPath $stdoutPath -ErrorAction SilentlyContinue) + (Get-Content -LiteralPath $stderrPath -ErrorAction SilentlyContinue))
Remove-Item -LiteralPath $stdoutPath, $stderrPath -Force -ErrorAction SilentlyContinue
if ($test.ExitCode -ne 0) {
  Copy-Item -LiteralPath $apacheBackup -Destination $apacheConf -Force
  Remove-Item -LiteralPath $vhostPath -Force -ErrorAction SilentlyContinue
  throw "Apache configuration failed; the previous httpd.conf was restored. $($testOutput -join ' ')"
}

$apacheProcesses = @(Get-Process -Name httpd -ErrorAction SilentlyContinue)
$restartFailed = $false
if ($apacheProcesses.Count -gt 0) {
  try {
    $apacheProcesses | Stop-Process -Force -ErrorAction Stop
    Start-Sleep -Seconds 2
  } catch {
    $restartFailed = $true
  }
}
if ($restartFailed) {
  Write-Output 'Portal vhost configured in Apache, but running Apache could not be stopped (likely running as Administrator).'
  Write-Output "Apache vhost: $vhostPath"
  Write-Output "Apache config backup: $apacheBackup"
  Write-Output 'Please Stop and Start Apache in XAMPP Control Panel, then run: powershell -ExecutionPolicy Bypass -File .\deploy\portal\start-portal-tunnel.ps1'
  exit 0
}
$server = Start-Process -FilePath $httpdExe -ArgumentList @('-f', $apacheConf) `
  -WorkingDirectory (Join-Path $apacheRoot 'bin') -WindowStyle Hidden -PassThru
Start-Sleep -Seconds 3
if ($server.HasExited) { throw "Apache exited during restart with code $($server.ExitCode)." }

$origin = 'http://127.0.0.1:8082'
$listeners = @(Get-NetTCPConnection -State Listen -LocalPort 8082 -ErrorAction SilentlyContinue)
if (-not $listeners -or ($listeners | Where-Object LocalAddress -NotIn @('127.0.0.1', '::1'))) {
  throw 'The portal Apache vhost is not listening exclusively on loopback port 8082.'
}

$unauthenticatedStatus = 0
try {
  $null = Invoke-WebRequest -Uri "$origin/admin/login.php" -UseBasicParsing -TimeoutSec 10 -ErrorAction Stop
  $unauthenticatedStatus = 200
} catch {
  if ($_.Exception.Response) { $unauthenticatedStatus = [int]$_.Exception.Response.StatusCode } else { throw }
}
if ($unauthenticatedStatus -ne 401) { throw "Expected HTTP 401 without credentials; received $unauthenticatedStatus." }

$basicAuth = [Convert]::ToBase64String([Text.Encoding]::ASCII.GetBytes("${userName}:$password"))
$headers = @{ Authorization = "Basic $basicAuth" }
$login = Invoke-WebRequest -Uri "$origin/admin/login.php" -Headers $headers -UseBasicParsing -TimeoutSec 10
if ($login.StatusCode -ne 200 -or [string]$login.Headers['Set-Cookie'] -notmatch '(?i)\bSecure\b') {
  throw 'Password-authenticated portal login or secure session cookie check failed.'
}
$homePage = Invoke-WebRequest -Uri "$origin/" -Headers $headers -UseBasicParsing -TimeoutSec 10
if ($homePage.StatusCode -ne 200) { throw "Portal homepage returned HTTP $($homePage.StatusCode)." }

Write-Output 'Portal vhost configured with existing Basic Auth credentials and Apache restarted.'
Write-Output "Origin: $origin"
Write-Output "Credentials file: $credentialsPath"
Write-Output "Apache vhost: $vhostPath"
Write-Output "Apache config backup: $apacheBackup"
Write-Output 'Unauthenticated request returned 401; authenticated portal pages returned 200.'
