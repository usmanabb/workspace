param(
    [string]$ConfigPath = 'C:\Projects\dt-workspace-private\config.php',
    [int]$Port = 8096,
    [string]$PhpPath = 'C:\xampp\php\php.exe',
    [Alias('CrmDashboardPreview')]
    [switch]$ModuleDashboardPreview
)

$ErrorActionPreference = 'Stop'
$projectRoot = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..'))
$config = [System.IO.Path]::GetFullPath($ConfigPath)
if (-not (Test-Path -LiteralPath $PhpPath -PathType Leaf)) {
    throw "PHP was not found at $PhpPath"
}
if (-not (Test-Path -LiteralPath $config -PathType Leaf)) {
    throw "Private configuration was not found at $config"
}
if (Get-NetTCPConnection -State Listen -LocalPort $Port -ErrorAction SilentlyContinue) {
    throw "Port $Port is already in use."
}

$previous = $env:DT_CONFIG_FILE
$previousModulePreview = $env:DT_MODULE_DASHBOARD_PREVIEW
$env:DT_CONFIG_FILE = $config
$env:DT_MODULE_DASHBOARD_PREVIEW = if ($ModuleDashboardPreview) { '1' } else { '0' }
try {
    $process = Start-Process -FilePath $PhpPath `
        -ArgumentList @('-S', "127.0.0.1:$Port", '-t', $projectRoot, (Join-Path $projectRoot 'router.php')) `
        -WorkingDirectory $projectRoot -WindowStyle Hidden -PassThru
} finally {
    $env:DT_MODULE_DASHBOARD_PREVIEW = $previousModulePreview
    if ($null -eq $previous) {
        Remove-Item Env:\DT_CONFIG_FILE
    } else {
        $env:DT_CONFIG_FILE = $previous
    }
}

Write-Output "DubaiTech Workspace started at http://127.0.0.1:$Port/ (PID $($process.Id))."
