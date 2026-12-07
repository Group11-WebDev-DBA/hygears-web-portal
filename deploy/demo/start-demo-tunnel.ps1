param(
  [string]$CloudflaredPath = 'cloudflared'
)

$ErrorActionPreference = 'Stop'
$origin = 'http://127.0.0.1:8081'
$credentialsPath = 'C:\xampp\hygears-demo-access.txt'
if (-not (Test-Path -LiteralPath $credentialsPath)) {
  throw "Shared demo password file is missing: $credentialsPath. Run enable-demo-password.ps1 first."
}
$credentialText = Get-Content -LiteralPath $credentialsPath -Raw
$username = [regex]::Match($credentialText, '(?m)^Username: ([A-Za-z0-9_-]+)\r?$').Groups[1].Value
$password = [regex]::Match($credentialText, '(?m)^Password: ([A-Za-z0-9_-]{32})\r?$').Groups[1].Value
if (-not $username -or -not $password) { throw 'Shared demo credentials file has an unexpected format.' }
$basicAuth = [Convert]::ToBase64String([Text.Encoding]::ASCII.GetBytes("${username}:$password"))
$authHeaders = @{ Authorization = "Basic $basicAuth" }

$listeners = @(Get-NetTCPConnection -State Listen -LocalPort 8081 -ErrorAction SilentlyContinue)
if (-not $listeners) { throw 'The demo Apache vhost is not listening on port 8081. Restart Apache after preparing the demo.' }
if ($listeners | Where-Object { $_.LocalAddress -notin @('127.0.0.1', '::1') }) {
  throw 'Port 8081 is listening on a non-loopback address; refusing to start the tunnel.'
}

$cloudflaredCommand = Get-Command $CloudflaredPath -ErrorAction SilentlyContinue
$cloudflaredExecutable = if ($cloudflaredCommand) { $cloudflaredCommand.Source } else { $null }
if (-not $cloudflaredExecutable -and $CloudflaredPath -eq 'cloudflared') {
  $wingetPackageRoot = Join-Path $env:LOCALAPPDATA 'Microsoft\WinGet\Packages'
  $wingetExecutables = @(Get-ChildItem -Path (Join-Path $wingetPackageRoot 'Cloudflare.cloudflared_*') `
    -Directory -ErrorAction SilentlyContinue | ForEach-Object {
      Get-ChildItem -LiteralPath $_.FullName -Filter 'cloudflared.exe' -File -ErrorAction SilentlyContinue
    })
  if ($wingetExecutables.Count -eq 1) { $cloudflaredExecutable = $wingetExecutables[0].FullName }
}
if (-not $cloudflaredExecutable) { throw 'cloudflared is not installed or is not on PATH. Install it from the official Cloudflare downloads page, then retry.' }
$versionOutput = (& $cloudflaredExecutable --version 2>&1 | Out-String)
$versionMatch = [regex]::Match($versionOutput, '(\d{4})\.(\d+)\.(\d+)')
if (-not $versionMatch.Success) { throw "Could not determine cloudflared version: $($versionOutput.Trim())" }

$unauthenticatedStatus = 0
try {
  $null = Invoke-WebRequest -Uri "$origin/admin/login.php" -UseBasicParsing -TimeoutSec 10 -ErrorAction Stop
  $unauthenticatedStatus = 200
} catch {
  if ($_.Exception.Response) { $unauthenticatedStatus = [int]$_.Exception.Response.StatusCode } else { throw }
}
if ($unauthenticatedStatus -ne 401) { throw "Apache shared password gate returned HTTP $unauthenticatedStatus without credentials; expected 401." }
$originResponse = Invoke-WebRequest -Uri "$origin/admin/login.php" -Headers $authHeaders -UseBasicParsing -TimeoutSec 10
if ($originResponse.StatusCode -ne 200) { throw "The local demo login returned HTTP $($originResponse.StatusCode)." }
$cookieHeader = [string]$originResponse.Headers['Set-Cookie']
if ($cookieHeader -notmatch '(?i)\bSecure\b' -or $cookieHeader -notmatch '(?i)\bHttpOnly\b' -or $cookieHeader -notmatch '(?i)SameSite=Lax') {
  throw 'The local demo session cookie is missing Secure, HttpOnly, or SameSite=Lax; refusing to expose the demo.'
}
$homeResponse = Invoke-WebRequest -Uri "$origin/" -Headers $authHeaders -UseBasicParsing -TimeoutSec 10
if ($homeResponse.Content -notmatch 'Demo soldering station') {
  throw 'The demo homepage did not show synthetic demo inventory; check that the demo database is configured.'
}

Write-Output 'Starting a Cloudflare Quick Tunnel to the loopback-only demo; Apache requires the shared password.'
Write-Output 'Keep this window open; press Ctrl+C to stop the public URL.'
$tunnelArguments = @('tunnel', '--url', $origin)
& $cloudflaredExecutable @tunnelArguments
