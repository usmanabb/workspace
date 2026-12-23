param(
    [Parameter(Mandatory = $true)][string]$BaseUrl,
    [Parameter(Mandatory = $true)][string]$Username,
    [Parameter(Mandatory = $true)][string]$Password,
    [Parameter(Mandatory = $true)][int]$TeamQuoteId,
    [Parameter(Mandatory = $true)][int]$UnassignedQuoteId
)

$ErrorActionPreference = 'Stop'
$BaseUrl = $BaseUrl.TrimEnd('/')
function Assert-True([bool]$Condition, [string]$Message) { if (-not $Condition) { throw "FAILED: $Message" }; Write-Output "PASS: $Message" }
function Get-Csrf([string]$Content) { $m=[regex]::Match($Content,'name="csrf" value="([^"]+)"'); if(-not $m.Success){throw 'CSRF token was not found.'}; $m.Groups[1].Value }
function Get-Status([string]$Url,$Session) { try { (Invoke-WebRequest $Url -WebSession $Session -UseBasicParsing).StatusCode } catch { [int]$_.Exception.Response.StatusCode } }

$login=Invoke-WebRequest "$BaseUrl/login.php" -SessionVariable session -UseBasicParsing
$signedIn=Invoke-WebRequest "$BaseUrl/login.php" -Method Post -Body @{csrf=Get-Csrf $login.Content;username=$Username;password=$Password} -WebSession $session -UseBasicParsing
Assert-True ($signedIn.BaseResponse.ResponseUri.AbsolutePath -eq '/workspace.php') 'Sales user can authenticate without administrator MFA'
$workspace=Invoke-WebRequest "$BaseUrl/workspace.php" -WebSession $session -UseBasicParsing
Assert-True ($workspace.Content -notmatch 'href="vendors.php"') 'unauthorised procurement navigation is hidden'
Assert-True ((Get-Status "$BaseUrl/vendors.php" $session) -eq 403) 'direct vendor access is denied'
Assert-True ((Get-Status "$BaseUrl/roles.php" $session) -eq 403) 'direct role administration is denied'
Assert-True ((Get-Status "$BaseUrl/view.php?id=$TeamQuoteId" $session) -eq 200) 'team-scoped quotation is visible'
Assert-True ((Get-Status "$BaseUrl/edit.php?id=$TeamQuoteId" $session) -eq 200) 'team-scoped quotation is editable at configured scope'
Assert-True ((Get-Status "$BaseUrl/view.php?id=$UnassignedQuoteId" $session) -eq 403) 'unrelated quotation detail is denied'
Assert-True ((Get-Status "$BaseUrl/edit.php?id=$UnassignedQuoteId" $session) -eq 403) 'unrelated quotation edit is denied'
Write-Output 'All Sales scope HTTP checks passed.'
