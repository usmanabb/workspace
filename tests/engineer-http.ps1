param(
    [Parameter(Mandatory = $true)][string]$BaseUrl,
    [Parameter(Mandatory = $true)][string]$Username,
    [Parameter(Mandatory = $true)][string]$Password,
    [Parameter(Mandatory = $true)][int]$AssignedCustomerId,
    [Parameter(Mandatory = $true)][int]$UnassignedCustomerId,
    [Parameter(Mandatory = $true)][int]$AssignedActivityId,
    [Parameter(Mandatory = $true)][int]$QuotationId
)

$ErrorActionPreference='Stop'
$BaseUrl=$BaseUrl.TrimEnd('/')
function Assert-True([bool]$Condition,[string]$Message){if(-not $Condition){throw "FAILED: $Message"};Write-Output "PASS: $Message"}
function Get-Csrf([string]$Content){$m=[regex]::Match($Content,'name="csrf" value="([^"]+)"');if(-not $m.Success){throw 'CSRF token was not found.'};$m.Groups[1].Value}
function Get-Status([string]$Url,$Session){try{(Invoke-WebRequest $Url -WebSession $Session -UseBasicParsing).StatusCode}catch{[int]$_.Exception.Response.StatusCode}}

$login=Invoke-WebRequest "$BaseUrl/login.php" -SessionVariable session -UseBasicParsing
$signedIn=Invoke-WebRequest "$BaseUrl/login.php" -Method Post -Body @{csrf=Get-Csrf $login.Content;username=$Username;password=$Password} -WebSession $session -UseBasicParsing
Assert-True ($signedIn.BaseResponse.ResponseUri.AbsolutePath -eq '/workspace.php') 'Engineer can authenticate'
$workspace=Invoke-WebRequest "$BaseUrl/workspace.php" -WebSession $session -UseBasicParsing
Assert-True ($workspace.Content -notmatch 'Internal profit|Supplier|href="index.php"') 'Engineer workspace omits commercial and supplier modules'
Assert-True ((Get-Status "$BaseUrl/customer-view.php?id=$AssignedCustomerId" $session) -eq 200) 'assigned customer is visible'
Assert-True ((Get-Status "$BaseUrl/customer-view.php?id=$UnassignedCustomerId" $session) -eq 403) 'unassigned customer is denied'
Assert-True ((Get-Status "$BaseUrl/call-edit.php?id=$AssignedActivityId" $session) -eq 200) 'assigned activity can be updated'
Assert-True ((Get-Status "$BaseUrl/view.php?id=$QuotationId" $session) -eq 403) 'customer quotation is denied'
Assert-True ((Get-Status "$BaseUrl/profit.php?id=$QuotationId" $session) -eq 403) 'profit is denied'
Assert-True ((Get-Status "$BaseUrl/vendor-quotes.php" $session) -eq 403) 'supplier pricing is denied'
Write-Output 'All Engineer isolation HTTP checks passed.'
