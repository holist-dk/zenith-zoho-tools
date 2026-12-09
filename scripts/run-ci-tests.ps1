# Run the same offline checks used by GitHub Actions.
# Execute from any directory with:
#   powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\run-ci-tests.ps1

$ErrorActionPreference = 'Stop'

$workspaceRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$pluginRoot = Join-Path $workspaceRoot 'plugins\zenith-zoho-tools'
$testsRoot = Join-Path $pluginRoot 'tests'

function Assert-Command {
    param([Parameter(Mandatory = $true)][string]$Name)
    if (-not (Get-Command $Name -ErrorAction SilentlyContinue)) {
        throw "Required command '$Name' was not found on PATH."
    }
}

function Invoke-NativeCheck {
    param(
        [Parameter(Mandatory = $true)][string]$Command,
        [Parameter(Mandatory = $true)][string[]]$Arguments,
        [Parameter(Mandatory = $true)][string]$Description
    )

    Write-Host "`n==================================================" -ForegroundColor DarkGray
    Write-Host $Description -ForegroundColor Cyan
    Write-Host "==================================================" -ForegroundColor DarkGray

    & $Command @Arguments
    if ($LASTEXITCODE -ne 0) {
        throw "$Description failed with exit code $LASTEXITCODE."
    }
}

Assert-Command -Name 'php'
Assert-Command -Name 'node'

if (-not (Test-Path -LiteralPath $pluginRoot -PathType Container)) {
    throw "Plugin directory not found: $pluginRoot"
}

Write-Host 'Zenith Zoho Tools: local CI checks' -ForegroundColor Green
Write-Host "Workspace: $workspaceRoot"

# PHP syntax check for every plugin PHP file.
$phpFiles = Get-ChildItem -LiteralPath $pluginRoot -Recurse -File -Filter '*.php' |
    Where-Object { $_.FullName -notmatch '[\\/]vendor[\\/]' }

Write-Host "`nLinting $($phpFiles.Count) PHP files..." -ForegroundColor Cyan
foreach ($file in $phpFiles) {
    Invoke-NativeCheck -Command 'php' -Arguments @('-l', $file.FullName) -Description "PHP syntax: $($file.Name)"
}

$phpTests = @(
    'run-calculator-scenarios.php',
    'run-automation-finder-scenarios.php',
    'run-integration-finder-scenarios.php',
    'run-agent-mcp-planner-scenarios.php',
    'run-connect-token-scenarios.php',
    'run-consultation-scenarios.php'
)

foreach ($test in $phpTests) {
    Invoke-NativeCheck -Command 'php' -Arguments @((Join-Path $testsRoot $test)) -Description "PHP scenario suite: $test"
}

$nodeTests = @(
    'run-calculator-scenarios.mjs',
    'run-health-check-scenarios.mjs'
)

foreach ($test in $nodeTests) {
    Invoke-NativeCheck -Command 'node' -Arguments @((Join-Path $testsRoot $test)) -Description "JavaScript scenario suite: $test"
}

Write-Host "`nALL LOCAL CI CHECKS PASSED." -ForegroundColor Green
