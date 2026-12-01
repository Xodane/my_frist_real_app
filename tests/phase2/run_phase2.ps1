$ErrorActionPreference = 'Stop'
$Root = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
Set-Location $Root

if (-not $env:ALKHALIL_BASE_URL) {
    $env:ALKHALIL_BASE_URL = 'http://localhost/Alkhalil_system_management'
}
Write-Host "Al-Khalil Phase 2 live tests" -ForegroundColor Cyan
Write-Host "Base URL: $env:ALKHALIL_BASE_URL"
Write-Host "These tests issue GET requests and read-only SQL queries only." -ForegroundColor Yellow

$php = Get-Command php -ErrorAction SilentlyContinue
if (-not $php) { throw 'PHP CLI not found. With XAMPP, run: $env:Path += ";C:\xampp\php"' }
if (-not (Test-Path '.\db_config.php')) {
    throw 'db_config.php not found. Copy db_config.example.php to db_config.php and set the local DB connection details first.'
}

& $php.Source '.\tests\phase2\live_db_smoke.php'
if ($LASTEXITCODE -ne 0) { throw 'Live database smoke test failed or was blocked.' }

$python = Get-Command python -ErrorAction SilentlyContinue
if (-not $python) { $python = Get-Command py -ErrorAction SilentlyContinue }
if (-not $python) { throw 'Python was not found. Install Python 3 or run the checks manually.' }
if ($python.Name -eq 'py.exe' -or $python.Name -eq 'py') {
    & $python.Source -3 '.\tests\phase2\http_smoke.py'
} else {
    & $python.Source '.\tests\phase2\http_smoke.py'
}
if ($LASTEXITCODE -ne 0) { throw 'HTTP smoke test failed.' }

$playwrightAvailable = $false
if ($python.Name -eq 'py.exe' -or $python.Name -eq 'py') {
    & $python.Source -3 -c 'import playwright.sync_api' 2>$null
    $playwrightAvailable = ($LASTEXITCODE -eq 0)
    if ($playwrightAvailable) { & $python.Source -3 '.\tests\phase2\browser_playwright.py' }
} else {
    & $python.Source -c 'import playwright.sync_api' 2>$null
    $playwrightAvailable = ($LASTEXITCODE -eq 0)
    if ($playwrightAvailable) { & $python.Source '.\tests\phase2\browser_playwright.py' }
}
if ($playwrightAvailable -and $LASTEXITCODE -ne 0) { throw 'Browser smoke test failed or could not launch Chromium.' }
if (-not $playwrightAvailable) {
    Write-Host 'SKIP - Chromium browser test: Playwright for Python is not installed.' -ForegroundColor Yellow
    Write-Host 'To enable: python -m pip install --user playwright; then python -m playwright install chromium' -ForegroundColor Cyan
}
Write-Host 'Phase 2 available checks completed. Review every PASS/FAIL/SKIP above.' -ForegroundColor Green
