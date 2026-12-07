param(
  [string]$CloudflaredPath = 'cloudflared'
)

$ErrorActionPreference = 'Stop'
$origin = 'http://127.0.0.1:8082'
$portalCredentialsPath = 'C:\xampp\hygears-portal-access.txt'
$demoCredentialsPath = 'C:\xampp\hygears-demo-access.txt'
$credentialsPath = if (Test-Path -LiteralPath $portalCredentialsPath) { $portalCredentialsPath } else { $demoCredentialsPath }
if (-not (Test-Path -LiteralPath $credentialsPath)) {
  throw "Shared password file is missing ($portalCredentialsPath or $demoCredentialsPath). Run deploy\portal\setup-portal-tunnel.ps1 -NewCredentials first."
}
$credentialText = Get-Content -LiteralPath $credentialsPath -Raw
$username = [regex]::Match($credentialText, '(?m)^Username: ([A-Za-z0-9_-]+)\r?$').Groups[1].Value
$password = [regex]::Match($credentialText, '(?m)^Password: ([A-Za-z0-9_-]{32})\r?$').Groups[1].Value
if (-not $username -or -not $password) { throw 'Shared credentials file has an unexpected format.' }
$basicAuth = [Convert]::ToBase64String([Text.Encoding]::ASCII.GetBytes("${username}:$password"))
$authHeaders = @{ Authorization = "Basic $basicAuth" }

$listeners = @(Get-NetTCPConnection -State Listen -LocalPort 8082 -ErrorAction SilentlyContinue)
if (-not $listeners) { throw 'The portal Apache vhost is not listening on port 8082. Run setup-portal-tunnel.ps1 or start Apache.' }
if ($listeners | Where-Object { $_.LocalAddress -notin @('127.0.0.1', '::1') }) {
  throw 'Port 8082 is listening on a non-loopback address; refusing to start the tunnel.'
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
if ($originResponse.StatusCode -ne 200) { throw "The local portal login returned HTTP $($originResponse.StatusCode)." }
$cookieHeader = [string]$originResponse.Headers['Set-Cookie']
if ($cookieHeader -notmatch '(?i)\bSecure\b' -or $cookieHeader -notmatch '(?i)\bHttpOnly\b' -or $cookieHeader -notmatch '(?i)SameSite=Lax') {
  throw 'The local portal session cookie is missing Secure, HttpOnly, or SameSite=Lax; refusing to expose the portal.'
}
$homeResponse = Invoke-WebRequest -Uri "$origin/" -Headers $authHeaders -UseBasicParsing -TimeoutSec 10
if ($homeResponse.StatusCode -ne 200) {
  throw "The portal homepage returned HTTP $($homeResponse.StatusCode)."
}

Write-Output 'Starting a Cloudflare Quick Tunnel to the loopback-only portal; Apache requires the shared password.'
Write-Output 'Keep this window open; press Ctrl+C to stop the public URL.'
$tunnelArguments = @('tunnel', '--url', $origin)
& $cloudflaredExecutable @tunnelArguments
