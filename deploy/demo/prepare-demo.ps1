param(
  [string]$XamppRoot = 'C:\xampp',
  [int]$DatabasePort = 3307
)

$ErrorActionPreference = 'Stop'
$repoRoot = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$xamppRootFull = [System.IO.Path]::GetFullPath($XamppRoot).TrimEnd([char]92)
$expectedXamppRoot = 'C:\xampp'
if (-not $xamppRootFull.Equals($expectedXamppRoot, [System.StringComparison]::OrdinalIgnoreCase)) {
  throw "This prepared vhost is restricted to the detected XAMPP location: $expectedXamppRoot"
}

$siteRoot = Join-Path $xamppRootFull 'htdocs\hygears-demo'
$configPath = Join-Path $xamppRootFull 'hygears-demo-config.php'
$credentialsPath = Join-Path $xamppRootFull 'hygears-demo-credentials.txt'
$schemaPath = Join-Path $xamppRootFull 'hygears-demo-schema.sql'
$mysqlOptionPath = Join-Path $env:TEMP ('hygears-demo-mysql-' + [guid]::NewGuid().ToString('N') + '.cnf')
$apacheConf = Join-Path $xamppRootFull 'apache\conf\httpd.conf'
$apacheExtra = Join-Path $xamppRootFull 'apache\conf\extra'
$demoVhostPath = Join-Path $apacheExtra 'httpd-hygears-demo.conf'
$httpdExe = Join-Path $xamppRootFull 'apache\bin\httpd.exe'
$mysqlExe = Join-Path $xamppRootFull 'mysql\bin\mysql.exe'
$phpExe = Join-Path $xamppRootFull 'php\php.exe'
$databaseName = 'hygears_demo_db'
$databaseUser = 'hygears_demo_app'
$databaseHost = '127.0.0.1'
$studentNumber = '2099-00001-ZZ-1'
$officerEmail = 'officer@example.invalid'

foreach ($path in @($httpdExe, $mysqlExe, $phpExe, $apacheConf, $apacheExtra)) {
  if (-not (Test-Path -LiteralPath $path)) { throw "Required XAMPP file is missing: $path" }
}
foreach ($path in @($siteRoot, $configPath, $credentialsPath, $schemaPath, $demoVhostPath)) {
  if (Test-Path -LiteralPath $path) { throw "Refusing to overwrite existing demo content: $path" }
}

$portOpen = Test-NetConnection -ComputerName $databaseHost -Port $DatabasePort -InformationLevel Quiet
if (-not $portOpen) { throw "Start XAMPP MySQL on port $DatabasePort, then run this script again." }
if (Get-NetTCPConnection -State Listen -LocalAddress '127.0.0.1' -LocalPort 8081 -ErrorAction SilentlyContinue) {
  throw 'Port 8081 is already in use; no demo files were created.'
}

$mysqlCredential = Get-Credential -UserName 'root' -Message 'Enter the existing XAMPP MySQL administrator credentials. This is used only to create a separate demo database.'
$mysqlPassword = $mysqlCredential.GetNetworkCredential().Password
$mysqlOptionContents = @"
[client]
host=127.0.0.1
port=$DatabasePort
user=$($mysqlCredential.UserName)
"@
if ($mysqlPassword -ne '') {
  $escapedMysqlPassword = $mysqlPassword.Replace('\', '\\').Replace('"', '\"')
  $mysqlOptionContents += "password=`"$escapedMysqlPassword`"`n"
}
[System.IO.File]::WriteAllText($mysqlOptionPath, $mysqlOptionContents, [System.Text.UTF8Encoding]::new($false))
$currentIdentity = [System.Security.Principal.WindowsIdentity]::GetCurrent().Name
$optionAcl = New-Object System.Security.AccessControl.FileSecurity
$optionAcl.SetAccessRuleProtection($true, $false)
$optionAcl.AddAccessRule((New-Object System.Security.AccessControl.FileSystemAccessRule($currentIdentity, 'FullControl', 'Allow')))
$optionAcl.AddAccessRule((New-Object System.Security.AccessControl.FileSystemAccessRule('NT AUTHORITY\SYSTEM', 'FullControl', 'Allow')))
Set-Acl -LiteralPath $mysqlOptionPath -AclObject $optionAcl

function Invoke-MySqlText([string]$Sql) {
  $output = & $mysqlExe "--defaults-extra-file=$mysqlOptionPath" --batch --skip-column-names --execute $Sql 2>&1
  if ($LASTEXITCODE -ne 0) { throw "XAMPP MySQL command failed: $($output -join ' ')" }
  return ,$output
}

function Invoke-MySqlFile([string]$SqlFile) {
  $startInfo = [System.Diagnostics.ProcessStartInfo]::new()
  $startInfo.FileName = $mysqlExe
  $startInfo.Arguments = "--defaults-extra-file=`"$mysqlOptionPath`" --default-character-set=utf8mb4"
  $startInfo.UseShellExecute = $false
  $startInfo.RedirectStandardInput = $true
  $startInfo.RedirectStandardOutput = $true
  $startInfo.RedirectStandardError = $true
  $process = [System.Diagnostics.Process]::new()
  $process.StartInfo = $startInfo
  if (-not $process.Start()) { throw 'Could not start the XAMPP MySQL client.' }
  $stdoutTask = $process.StandardOutput.ReadToEndAsync()
  $stderrTask = $process.StandardError.ReadToEndAsync()
  $sqlText = [System.IO.File]::ReadAllText($SqlFile)
  $process.StandardInput.Write($sqlText)
  $process.StandardInput.Close()
  $process.WaitForExit()
  $stdout = $stdoutTask.Result
  $stderr = $stderrTask.Result
  if ($process.ExitCode -ne 0) { throw "Could not import demo SQL: $stderr $stdout" }
}

try {
  $existingDatabase = (Invoke-MySqlText "SHOW DATABASES LIKE '$databaseName'") -join ''
  if ($existingDatabase.Trim() -ne '') { throw "Database $databaseName already exists; refusing to modify it." }
  $existingUser = (Invoke-MySqlText "SELECT COUNT(*) FROM mysql.user WHERE User='$databaseUser' AND Host='$databaseHost'") -join ''
  if ([int]$existingUser -ne 0) { throw "Database account $databaseUser@$databaseHost already exists; refusing to modify it." }

  $archiveOutput = & (Join-Path $PSScriptRoot '..\build-release.ps1')
  if ($LASTEXITCODE -ne 0) { throw 'Could not create the filtered app release archive.' }
  $archiveLine = $archiveOutput | Where-Object { $_ -match '^Created deployment archive: ' } | Select-Object -Last 1
  if (-not $archiveLine) { throw 'Release builder did not report its archive path.' }
  $archivePath = ($archiveLine -replace '^Created deployment archive: ', '').Trim()
  if (-not (Test-Path -LiteralPath $archivePath)) { throw "Release archive is missing: $archivePath" }

  New-Item -ItemType Directory -Path $siteRoot | Out-Null
  Expand-Archive -LiteralPath $archivePath -DestinationPath $siteRoot

  $schema = Get-Content -LiteralPath (Join-Path $repoRoot 'database\hygears.sql') -Raw
  if (([regex]::Matches($schema, 'CREATE DATABASE IF NOT EXISTS hygears_db')).Count -ne 1 -or
      ([regex]::Matches($schema, 'USE hygears_db;')).Count -ne 1) {
    throw 'The canonical schema database selector changed; refusing to retarget it automatically.'
  }
  $schema = $schema.Replace('CREATE DATABASE IF NOT EXISTS hygears_db', "CREATE DATABASE IF NOT EXISTS $databaseName")
  $schema = $schema.Replace('USE hygears_db;', "USE $databaseName;")
  [System.IO.File]::WriteAllText($schemaPath, $schema, [System.Text.UTF8Encoding]::new($false))

  $seedPath = Join-Path $PSScriptRoot 'seed.sql'
  Invoke-MySqlFile $schemaPath
  Invoke-MySqlFile $seedPath

  $randomBytes = New-Object byte[] 32
  $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
  try { $rng.GetBytes($randomBytes) } finally { $rng.Dispose() }
  $appPassword = [Convert]::ToBase64String($randomBytes).TrimEnd('=').Replace('+', '-').Replace('/', '_')
  $grantSqlPath = Join-Path $xamppRootFull 'hygears-demo-grants.sql'
  $grantSql = @"
CREATE USER '$databaseUser'@'$databaseHost' IDENTIFIED BY '$appPassword';
GRANT SELECT, INSERT, UPDATE, DELETE ON $databaseName.* TO '$databaseUser'@'$databaseHost';
FLUSH PRIVILEGES;
"@
  [System.IO.File]::WriteAllText($grantSqlPath, $grantSql, [System.Text.UTF8Encoding]::new($false))
  try { Invoke-MySqlFile $grantSqlPath } finally { Remove-Item -LiteralPath $grantSqlPath -Force }

  $phpConfig = @"
<?php
`$DB_HOST = '$databaseHost';
`$DB_USER = '$databaseUser';
`$DB_PASS = '$appPassword';
`$DB_NAME = '$databaseName';
`$DB_PORT = $DatabasePort;
"@
  [System.IO.File]::WriteAllText($configPath, $phpConfig, [System.Text.UTF8Encoding]::new($false))
  $configAcl = New-Object System.Security.AccessControl.FileSecurity
  $configAcl.SetAccessRuleProtection($true, $false)
  $configAcl.AddAccessRule((New-Object System.Security.AccessControl.FileSystemAccessRule($currentIdentity, 'Read', 'Allow')))
  $configAcl.AddAccessRule((New-Object System.Security.AccessControl.FileSystemAccessRule('NT AUTHORITY\SYSTEM', 'Read', 'Allow')))
  Set-Acl -LiteralPath $configPath -AclObject $configAcl

  $previousConfigPath = $env:HYGEARS_CONFIG_PATH
  $env:HYGEARS_CONFIG_PATH = $configPath
  try {
    $bootstrapOutput = & $phpExe (Join-Path $siteRoot 'backend\create-officer.php') $studentNumber $officerEmail 2>&1
    if ($LASTEXITCODE -ne 0) { throw "Synthetic officer bootstrap failed: $($bootstrapOutput -join ' ')" }
  } finally {
    $env:HYGEARS_CONFIG_PATH = $previousConfigPath
  }
  $passwordMatch = [regex]::Match(($bootstrapOutput -join "`n"), '(?m)^([A-Za-z0-9_-]{32})\s*$')
  if (-not $passwordMatch.Success) { throw 'Synthetic officer was created, but its one-time password could not be captured safely.' }
  $credentials = "DEMO ONLY - synthetic officer`r`nEmail: $officerEmail`r`nPassword: $($passwordMatch.Groups[1].Value)`r`nStudent number: $studentNumber`r`n"
  [System.IO.File]::WriteAllText($credentialsPath, $credentials, [System.Text.UTF8Encoding]::new($false))
  $credentialAcl = New-Object System.Security.AccessControl.FileSecurity
  $credentialAcl.SetAccessRuleProtection($true, $false)
  $credentialAcl.AddAccessRule((New-Object System.Security.AccessControl.FileSystemAccessRule($currentIdentity, 'FullControl', 'Allow')))
  $credentialAcl.AddAccessRule((New-Object System.Security.AccessControl.FileSystemAccessRule('NT AUTHORITY\SYSTEM', 'FullControl', 'Allow')))
  Set-Acl -LiteralPath $credentialsPath -AclObject $credentialAcl

  $vhost = Get-Content -LiteralPath (Join-Path $PSScriptRoot 'httpd-hygears-demo.conf') -Raw
  $siteSlash = $siteRoot.Replace('\', '/')
  $configSlash = $configPath.Replace('\', '/')
  $vhost = $vhost.Replace('C:/xampp/htdocs/hygears-demo', $siteSlash).Replace('C:/xampp/hygears-demo-config.php', $configSlash)
  [System.IO.File]::WriteAllText($demoVhostPath, $vhost, [System.Text.UTF8Encoding]::new($false))

  $httpdText = [System.IO.File]::ReadAllText($apacheConf)
  if ($httpdText -match '(?m)^\s*Listen\s+127\.0\.0\.1:8081\s*$' -or $httpdText -match 'httpd-hygears-demo\.conf') {
    throw 'Apache already contains a Hygears demo listener/include; refusing to add a duplicate.'
  }
  $apacheBackup = "$apacheConf.hygears-demo-$(Get-Date -Format 'yyyyMMdd-HHmmss').bak"
  Copy-Item -LiteralPath $apacheConf -Destination $apacheBackup
  $appendix = "`r`n`r`n# Hygears temporary demo; loopback only.`r`nListen 127.0.0.1:8081`r`nInclude conf/extra/httpd-hygears-demo.conf`r`n"
  [System.IO.File]::AppendAllText($apacheConf, $appendix, [System.Text.Encoding]::ASCII)

  $testStdoutPath = Join-Path $env:TEMP ('hygears-demo-httpd-out-' + [guid]::NewGuid().ToString('N') + '.txt')
  $testStderrPath = Join-Path $env:TEMP ('hygears-demo-httpd-err-' + [guid]::NewGuid().ToString('N') + '.txt')
  $configProcess = Start-Process -FilePath $httpdExe -ArgumentList @('-t', '-f', "`"$apacheConf`"") `
    -WorkingDirectory (Join-Path $xamppRootFull 'apache\bin') -Wait -PassThru -NoNewWindow `
    -RedirectStandardOutput $testStdoutPath -RedirectStandardError $testStderrPath
  $configTest = @((Get-Content -LiteralPath $testStdoutPath -ErrorAction SilentlyContinue) + (Get-Content -LiteralPath $testStderrPath -ErrorAction SilentlyContinue))
  Remove-Item -LiteralPath $testStdoutPath, $testStderrPath -Force -ErrorAction SilentlyContinue
  if ($configProcess.ExitCode -ne 0) {
    Copy-Item -LiteralPath $apacheBackup -Destination $apacheConf -Force
    Remove-Item -LiteralPath $demoVhostPath -Force
    throw "Apache configuration test failed; the original httpd.conf was restored. $($configTest -join ' ')"
  }

  Remove-Item -LiteralPath $schemaPath -Force
  Write-Output 'Demo app and synthetic database prepared.'
  Write-Output "Demo root: $siteRoot"
  Write-Output "Officer credentials (keep private): $credentialsPath"
  Write-Output "Apache config backup: $apacheBackup"
  Write-Output 'Run deploy\demo\enable-demo-password.ps1 to add the shared password gate and restart Apache.'
  Write-Output 'The demo tunnel has not been started.'
}
finally {
  if (Test-Path -LiteralPath $mysqlOptionPath) { Remove-Item -LiteralPath $mysqlOptionPath -Force }
  if (Test-Path -LiteralPath $schemaPath) { Remove-Item -LiteralPath $schemaPath -Force }
}
