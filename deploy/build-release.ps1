param(
  [string]$OutputPath = (Join-Path $PSScriptRoot ('releases/hygears-release-' + (Get-Date -Format 'yyyyMMdd-HHmmss') + '.zip'))
)

$ErrorActionPreference = 'Stop'
$repoRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$outputFullPath = [System.IO.Path]::GetFullPath($OutputPath)
$stagePath = Join-Path ([System.IO.Path]::GetTempPath()) ('hygears-release-' + [guid]::NewGuid().ToString('N'))

$excludedDirectories = @('.git', 'frontend-static-prototype', 'deploy')
$excludedFiles = @('config.php', 'config.example.php', '.gitignore')
$excludedExtensions = @('.md')

try {
  New-Item -ItemType Directory -Path $stagePath | Out-Null
  Get-ChildItem -LiteralPath $repoRoot -Force -Recurse -File | ForEach-Object {
    $relativePath = $_.FullName.Substring($repoRoot.TrimEnd([char]92).Length).TrimStart([char[]]@([char]92, [char]47))
    $parts = $relativePath -split '[\\/]'
    if ($parts | Where-Object { $excludedDirectories -contains $_ }) { return }
    if ($excludedFiles -contains $_.Name) { return }
    if ($excludedExtensions -contains $_.Extension.ToLowerInvariant()) { return }
    if ($relativePath -match '(^|[\\/])uploads[\\/]' -and $_.Name -notin @('.htaccess', '.gitkeep')) { return }
    if ($relativePath -match '(^|[\\/])database[\\/].*\.sql$') { return }
    if ($relativePath -match '(^|[\\/])\.git([\\/]|$)') { return }
    $destination = Join-Path $stagePath $relativePath
    New-Item -ItemType Directory -Path (Split-Path -Parent $destination) -Force | Out-Null
    Copy-Item -LiteralPath $_.FullName -Destination $destination
  }

  # Package the committed baseline for this file, not the known local-only edit.
  $baselineLines = & git -C $repoRoot show 'HEAD:assets/js/app.js'
  if ($LASTEXITCODE -ne 0) { throw 'Unable to read the committed assets/js/app.js baseline from HEAD.' }
  $baselinePath = Join-Path $stagePath 'assets/js/app.js'
  [System.IO.File]::WriteAllText($baselinePath, (($baselineLines -join "`n") + "`n"), [System.Text.UTF8Encoding]::new($false))

  $outputDirectory = Split-Path -Parent $outputFullPath
  if ($outputDirectory) { New-Item -ItemType Directory -Path $outputDirectory -Force | Out-Null }
  if (Test-Path -LiteralPath $outputFullPath) { throw "Refusing to overwrite an existing archive: $outputFullPath" }
  & tar.exe -a -c -f $outputFullPath -C $stagePath .
  if ($LASTEXITCODE -ne 0) { throw 'tar.exe failed to create the deployment archive.' }
  Write-Output "Created deployment archive: $outputFullPath"
}
finally {
  if (Test-Path -LiteralPath $stagePath) { Remove-Item -LiteralPath $stagePath -Recurse -Force }
}
