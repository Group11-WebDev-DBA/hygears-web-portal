param(
  [string]$XamppRoot = 'C:\xampp'
)

$ErrorActionPreference = 'Stop'
$xamppRootFull = [System.IO.Path]::GetFullPath($XamppRoot).TrimEnd([char]92)
$expectedXamppRoot = 'C:\xampp'
if (-not $xamppRootFull.Equals($expectedXamppRoot, [System.StringComparison]::OrdinalIgnoreCase)) {
  throw "This demo vhost is restricted to: $expectedXamppRoot"
}

$apacheRoot = Join-Path $xamppRootFull 'apache'
$httpdExe = Join-Path $apacheRoot 'bin\httpd.exe'
$htpasswdExe = Join-Path $apacheRoot 'bin\htpasswd.exe'
$apacheConf = Join-Path $apacheRoot 'conf\httpd.conf'
$vhostPath = Join-Path $apacheRoot 'conf\extra\httpd-hygears-demo.conf'
$authFilePath = Join-Path $xamppRootFull 'hygears-demo-access.htpasswd'
$credentialsPath = Join-Path $xamppRootFull 'hygears-demo-access.txt'
$siteRoot = Join-Path $xamppRootFull 'htdocs\hygears-demo'
$userName = 'demo'

foreach ($path in @($httpdExe, $htpasswdExe, $apacheConf, $vhostPath, $siteRoot)) {
  if (-not (Test-Path -LiteralPath $path)) { throw "Required demo file is missing: $path" }
}
foreach ($path in @($authFilePath, $credentialsPath)) {
  if (Test-Path -LiteralPath $path) { throw "Refusing to overwrite an existing password file: $path" }
}

$vhost = Get-Content -LiteralPath $vhostPath -Raw
if (([regex]::Matches($vhost, 'Require all granted')).Count -ne 1 -or $vhost -match 'AuthType\s+Basic') {
  throw 'Expected an unprotected demo vhost; refusing to change an unexpected configuration.'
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

$apacheBackup = "$vhostPath.codex-before-password.bak"
if (Test-Path -LiteralPath $apacheBackup) { throw "Refusing to overwrite existing Apache backup: $apacheBackup" }
Copy-Item -LiteralPath $vhostPath -Destination $apacheBackup
$authPathForApache = $authFilePath.Replace('\', '/')
$authDirectives = @(
  'AuthType Basic',
  'AuthName "Hygears temporary demo"',
  "AuthUserFile `"$authPathForApache`"",
  'Require valid-user'
) -join "`r`n        "
$vhost = $vhost.Replace('Require all granted', $authDirectives)
[System.IO.File]::WriteAllText($vhostPath, $vhost, [System.Text.UTF8Encoding]::new($false))

$stdoutPath = Join-Path $env:TEMP ('hygears-demo-httpd-out-' + [guid]::NewGuid().ToString('N') + '.txt')
$stderrPath = Join-Path $env:TEMP ('hygears-demo-httpd-err-' + [guid]::NewGuid().ToString('N') + '.txt')
$test = Start-Process -FilePath $httpdExe -ArgumentList @('-t', '-f', "`"$apacheConf`"") `
  -WorkingDirectory (Join-Path $apacheRoot 'bin') -Wait -PassThru -NoNewWindow `
  -RedirectStandardOutput $stdoutPath -RedirectStandardError $stderrPath
$testOutput = @((Get-Content -LiteralPath $stdoutPath -ErrorAction SilentlyContinue) + (Get-Content -LiteralPath $stderrPath -ErrorAction SilentlyContinue))
Remove-Item -LiteralPath $stdoutPath, $stderrPath -Force -ErrorAction SilentlyContinue
if ($test.ExitCode -ne 0) {
  Copy-Item -LiteralPath $apacheBackup -Destination $vhostPath -Force
  throw "Apache configuration failed; the previous vhost was restored. $($testOutput -join ' ')"
}

$apacheProcesses = @(Get-Process -Name httpd -ErrorAction SilentlyContinue)
if ($apacheProcesses.Count -gt 0) {
  $apacheProcesses | Stop-Process -Force
  Start-Sleep -Seconds 2
}
$server = Start-Process -FilePath $httpdExe -ArgumentList @('-f', $apacheConf) `
  -WorkingDirectory (Join-Path $apacheRoot 'bin') -WindowStyle Hidden -PassThru
Start-Sleep -Seconds 3
if ($server.HasExited) { throw "Apache exited during restart with code $($server.ExitCode)." }

$origin = 'http://127.0.0.1:8081'
$listeners = @(Get-NetTCPConnection -State Listen -LocalPort 8081 -ErrorAction SilentlyContinue)
if (-not $listeners -or ($listeners | Where-Object LocalAddress -NotIn @('127.0.0.1', '::1'))) {
  throw 'The demo Apache vhost is not listening exclusively on loopback.'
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
  throw 'Password-authenticated demo login or secure session cookie check failed.'
}
$homePage = Invoke-WebRequest -Uri "$origin/" -Headers $headers -UseBasicParsing -TimeoutSec 10
if ($homePage.Content -notmatch 'Demo soldering station') { throw 'Password-authenticated synthetic demo homepage check failed.' }

Write-Output 'Shared password gate enabled and Apache restarted.'
Write-Output "Demo username: $userName"
Write-Output "Password file (keep private): $credentialsPath"
Write-Output "Bcrypt file outside web root: $authFilePath"
Write-Output "Apache vhost backup: $apacheBackup"
Write-Output 'Unauthenticated request returned 401; authenticated demo pages returned 200.'
