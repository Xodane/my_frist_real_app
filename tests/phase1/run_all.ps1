$ErrorActionPreference = 'Stop'
$Root = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
Set-Location $Root

$phpFiles = Get-ChildItem -Path . -Filter '*.php' -Recurse | Where-Object { $_.FullName -notmatch '[\\/]tests[\\/]' }
foreach ($file in $phpFiles) {
    & php -l $file.FullName | Out-Null
    if ($LASTEXITCODE -ne 0) { throw "PHP syntax failed: $($file.FullName)" }
}
Write-Host "PASS - PHP syntax: $($phpFiles.Count) files"

$jsFiles = Get-ChildItem -Path . -Filter '*.js' -Recurse
foreach ($file in $jsFiles) {
    & node --check $file.FullName | Out-Null
    if ($LASTEXITCODE -ne 0) { throw "JavaScript syntax failed: $($file.FullName)" }
}
Write-Host "PASS - JavaScript syntax: $($jsFiles.Count) files"

if ($LASTEXITCODE -ne 0) { throw 'Exam unit/regression tests failed.' }
& php tests/phase1/test_security_helpers.php
if ($LASTEXITCODE -ne 0) { throw 'CSRF/security helper tests failed.' }
& python tests/phase1/static_checks.py
if ($LASTEXITCODE -ne 0) { throw 'Static checks failed.' }
Write-Host 'All Phase 1 checks passed.'
