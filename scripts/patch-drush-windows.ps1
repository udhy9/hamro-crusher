$ErrorActionPreference = 'Stop'
$root = $env:APP_DIR
if (-not $root) { throw 'APP_DIR is not set' }
$php = $env:HC_PHP
if (-not $php) { $php = 'php' }

$batDir = Join-Path $root 'vendor\bin'
New-Item -ItemType Directory -Force -Path $batDir | Out-Null
$bat = @"
@echo off
"$php" "%~dp0..\drush\drush\drush.php" %*
"@
[IO.File]::WriteAllText((Join-Path $batDir 'drush.bat'), $bat.Replace("`n", "`r`n"))

$source = Join-Path $root 'vendor\drush\drush\src\SiteAlias\ProcessManager.php'
$text = [IO.File]::ReadAllText($source)
$old = @'
return Path::join($relativeVendorBin, 'drush');
'@
$new = @'
return Path::join($relativeVendorBin, DIRECTORY_SEPARATOR === '\\' ? 'drush.bat' : 'drush');
'@
if ($text.Contains($old)) {
  [IO.File]::WriteAllText($source, $text.Replace($old, $new))
} elseif (-not $text.Contains('drush.bat')) {
  throw 'Could not patch Drush for Windows.'
}
