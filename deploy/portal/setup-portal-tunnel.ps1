param(
  [string]$XamppRoot = 'C:\xampp',
  [switch]$NewCredentials,
  [switch]$ResetCredentials
)

$ErrorActionPreference = 'Stop'
$xamppRootFull = [System.IO.Path]::GetFullPath($XamppRoot).TrimEnd([char]92)
$expectedXamppRoot = 'C:\xampp'
if (-not $xamppRootFull.Equals($expectedXamppRoot, [System.StringComparison]::OrdinalIgnoreCase)) {
  throw "This portal vhost is restricted to: $expectedXamppRoot"
}

$apacheRoot = Join-Path $xamppRootFull 'apache'
$httpdExe = Join-Path $apacheRoot 'bin\httpd.exe'
$htpasswdExe = Join-Path $apacheRoot 'bin\htpasswd.exe'
$apacheConf = Join-Path $apacheRoot 'conf\httpd.conf'
$vhostPath = Join-Path $apacheRoot 'conf\extra\httpd-hygears-portal.conf'
$portalAuthFilePath = Join-Path $xamppRootFull 'hygears-portal-access.htpasswd'
$portalCredentialsPath = Join-Path $xamppRootFull 'hygears-portal-access.txt'
$demoAuthFilePath = Join-Path $xamppRootFull 'hygears-demo-access.htpasswd'
$demoCredentialsPath = Join-Path $xamppRootFull 'hygears-demo-access.txt'
$siteRoot = Join-Path $xamppRootFull 'htdocs\hygears-web-portal'
$configPath = Join-Path $siteRoot 'config.php'
$templatePath = Join-Path $PSScriptRoot 'httpd-hygears-portal.conf'

foreach ($path in @($httpdExe, $htpasswdExe, $apacheConf, $siteRoot, $configPath, $templatePath)) {
  if (-not (Test-Path -LiteralPath $path)) { throw "Required file is missing: $path" }
}

$shouldCreateNew = $NewCredentials -or $ResetCredentials -or (-not (Test-Path -LiteralPath $demoAuthFilePath) -and -not (Test-Path -LiteralPath $portalAuthFilePath))
if ($shouldCreateNew) {
  $authFilePath = $portalAuthFilePath
  $credentialsPath = $portalCredentialsPath
  $userName = 'portal'

  if ((Test-Path -LiteralPath $authFilePath) -or (Test-Path -LiteralPath $credentialsPath)) {
    if (-not $ResetCredentials) {
      throw "Portal credentials already exist ($credentialsPath). Pass -ResetCredentials to replace them."
    }
  }

  $randomBytes = New-Object byte[] 24
  $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
  try { $rng.GetBytes($randomBytes) } finally { $rng.Dispose() }
  $password = [Convert]::ToBase64String($randomBytes).TrimEnd('=').Replace('+', '-').Replace('/', '_')

  $startInfo = [System.Diagnostics.ProcessStartInfo]::new()
  $startInfo.FileName = $htpasswdExe
  $startInfo.Arguments = "-B -c -i `"$authFilePath`" $userName"
  $startInfo.UseShellExecute = $false
  $startInfo.RedirectStandardInput = $true
  $startInfo.RedirectStandardOutput = $true
  $startInfo.RedirectStandardError = $true
  $process = [System.Diagnostics.Process]::new()
  $process.StartInfo = $startInfo
  if (-not $process.Start()) { throw 'Could not start Apache htpasswd.' }
  $stdoutTask = $process.StandardOutput.ReadToEndAsync()
  $stderrTask = $process.StandardError.ReadToEndAsync()
  $process.StandardInput.WriteLine($password)
  $process.StandardInput.Close()
  $process.WaitForExit()
  if ($process.ExitCode -ne 0 -or -not (Test-Path -LiteralPath $authFilePath)) {
    throw "Could not create the bcrypt password file: $($stderrTask.Result) $($stdoutTask.Result)"
  }

  $identity = [System.Security.Principal.WindowsIdentity]::GetCurrent().Name
  $authAcl = New-Object System.Security.AccessControl.FileSecurity
  $authAcl.SetAccessRuleProtection($true, $false)
  $authAcl.AddAccessRule((New-Object System.Security.AccessControl.FileSystemAccessRule($identity, 'Read', 'Allow')))
  $authAcl.AddAccessRule((New-Object System.Security.AccessControl.FileSystemAccessRule('NT AUTHORITY\SYSTEM', 'Read', 'Allow')))
  Set-Acl -LiteralPath $authFilePath -AclObject $authAcl

  $credentialText = "Username: $userName`r`nPassword: $password`r`n"
  [System.IO.File]::WriteAllText($credentialsPath, $credentialText, [System.Text.UTF8Encoding]::new($false))
  $credentialAcl = New-Object System.Security.AccessControl.FileSecurity
  $credentialAcl.SetAccessRuleProtection($true, $false)
  $credentialAcl.AddAccessRule((New-Object System.Security.AccessControl.FileSystemAccessRule($identity, 'FullControl', 'Allow')))
  $credentialAcl.AddAccessRule((New-Object System.Security.AccessControl.FileSystemAccessRule('NT AUTHORITY\SYSTEM', 'FullControl', 'Allow')))
  Set-Acl -LiteralPath $credentialsPath -AclObject $credentialAcl
} elseif (Test-Path -LiteralPath $portalAuthFilePath) {
  $authFilePath = $portalAuthFilePath
  $credentialsPath = $portalCredentialsPath
} else {
  $authFilePath = $demoAuthFilePath
  $credentialsPath = $demoCredentialsPath
}

if (-not (Test-Path -LiteralPath $credentialsPath)) {
  throw "Shared credentials file is missing: $credentialsPath. Pass -ResetCredentials to generate new credentials."
}
$credentialText = Get-Content -LiteralPath $credentialsPath -Raw
$userName = [regex]::Match($credentialText, '(?m)^Username: ([A-Za-z0-9_-]+)\r?$').Groups[1].Value
$password = [regex]::Match($credentialText, '(?m)^Password: ([A-Za-z0-9_-]{32})\r?$').Groups[1].Value
if (-not $userName -or -not $password) {
  throw "Shared credentials file has an unexpected format: $credentialsPath"
}

$authPathSlash = $authFilePath.Replace('\', '/')
$vhostContent = (Get-Content -LiteralPath $templatePath -Raw).Replace('C:/xampp/hygears-demo-access.htpasswd', $authPathSlash)
[System.IO.File]::WriteAllText($vhostPath, $vhostContent, [System.Text.UTF8Encoding]::new($false))

$httpdText = [System.IO.File]::ReadAllText($apacheConf)
$hasPortalEntry = ($httpdText -match '(?m)^\s*Listen\s+127\.0\.0\.1:8082\s*$') -or ($httpdText -match 'httpd-hygears-portal\.conf')
$apacheBackup = $null
if (-not $hasPortalEntry) {
  $apacheBackup = "$apacheConf.hygears-portal-$(Get-Date -Format 'yyyyMMdd-HHmmss').bak"
  Copy-Item -LiteralPath $apacheConf -Destination $apacheBackup
  $appendix = "`r`n`r`n# Hygears web portal tunnel; loopback only.`r`nListen 127.0.0.1:8082`r`nInclude conf/extra/httpd-hygears-portal.conf`r`n"
  [System.IO.File]::AppendAllText($apacheConf, $appendix, [System.Text.Encoding]::ASCII)
}

$stdoutPath = Join-Path $env:TEMP ('hygears-portal-httpd-out-' + [guid]::NewGuid().ToString('N') + '.txt')
$stderrPath = Join-Path $env:TEMP ('hygears-portal-httpd-err-' + [guid]::NewGuid().ToString('N') + '.txt')
$test = Start-Process -FilePath $httpdExe -ArgumentList @('-t', '-f', "`"$apacheConf`"") `
  -WorkingDirectory (Join-Path $apacheRoot 'bin') -Wait -PassThru -NoNewWindow `
  -RedirectStandardOutput $stdoutPath -RedirectStandardError $stderrPath
$testOutput = @((Get-Content -LiteralPath $stdoutPath -ErrorAction SilentlyContinue) + (Get-Content -LiteralPath $stderrPath -ErrorAction SilentlyContinue))
Remove-Item -LiteralPath $stdoutPath, $stderrPath -Force -ErrorAction SilentlyContinue
if ($test.ExitCode -ne 0) {
  if ($apacheBackup) { Copy-Item -LiteralPath $apacheBackup -Destination $apacheConf -Force }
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
  Write-Output "Credentials file: $credentialsPath"
  Write-Output "Apache vhost: $vhostPath"
  if ($apacheBackup) { Write-Output "Apache config backup: $apacheBackup" }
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

Write-Output 'Portal vhost configured with Basic Auth credentials and Apache restarted.'
Write-Output "Origin: $origin"
Write-Output "Credentials file (keep private): $credentialsPath"
Write-Output "Bcrypt file outside web root: $authFilePath"
Write-Output "Apache vhost: $vhostPath"
if ($apacheBackup) { Write-Output "Apache config backup: $apacheBackup" }
Write-Output 'Unauthenticated request returned 401; authenticated portal pages returned 200.'
