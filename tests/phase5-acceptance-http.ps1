param(
    [string]$BaseUrl='http://127.0.0.1:8097',
    [string]$Php='C:\xampp\php\php.exe'
)
$ErrorActionPreference='Stop'
$base=$BaseUrl.TrimEnd('/')
if($base -notmatch '^http://127\.0\.0\.1:[0-9]+$'){throw 'Use the isolated local HTTP server.'}
$raw=& $Php (Join-Path $PSScriptRoot 'prepare-phase5-acceptance.php')
if($LASTEXITCODE){throw 'Acceptance fixture setup failed.'}
$f=$raw | ConvertFrom-Json
$who=$f.engineer
$yes=$f.fixtures.Assigned
$no=$f.fixtures.Other

function Assert-Check($condition,$message){
    if(!$condition){throw "FAILED: $message"}
    Write-Output "PASS: $message"
}
function Read-Page($path){Invoke-WebRequest "$base/$path" -WebSession $session -UseBasicParsing -TimeoutSec 10}
function Get-Status($path){
    try{(Read-Page $path).StatusCode}
    catch{if(!$_.Exception.Response){throw};[int]$_.Exception.Response.StatusCode}
}
function Assert-ScopedList($path,$visible,$hidden){
    $page=Read-Page $path
    Assert-Check ($page.Content.Contains($visible) -and !$page.Content.Contains($hidden)) "$path includes only the in-scope fixture"
}

$login=Invoke-WebRequest "$base/login.php" -SessionVariable session -UseBasicParsing -TimeoutSec 10
$token=[regex]::Match($login.Content,'name="csrf" value="([^"]+)"').Groups[1].Value
$signed=Invoke-WebRequest "$base/login.php" -Method Post -WebSession $session -UseBasicParsing -TimeoutSec 10 -Body @{
    csrf=$token;username=$who.username;password=$who.password
}
Assert-Check ($signed.BaseResponse.ResponseUri.AbsolutePath -eq '/workspace.php') 'Engineer sign-in'
$dashboard=Read-Page 'workspace.php'
Assert-Check ($dashboard.Content -notmatch 'href="(?:labour-costing|profit-recognition|amc-billing|vendor-bills|customer-invoices)\.php"') 'dashboard keeps protected finance navigation hidden'

$marker=$f.marker
Assert-ScopedList 'service-tickets.php' "$marker Assigned ticket" "$marker Other ticket"
Assert-ScopedList 'engineering-projects.php' "$marker Assigned project" "$marker Other project"
Assert-ScopedList 'customer-assets.php' "$marker Assigned asset" "$marker Other asset"
Assert-ScopedList 'expenses.php' "$marker-Assigned" "$marker-Other"
Assert-ScopedList 'employee-advances.php' "$marker Assigned advance" "$marker Other advance"

$search=Read-Page ("search.php?q="+[uri]::EscapeDataString($marker))
Assert-Check ($search.Content.Contains("$marker visible customer") -and !$search.Content.Contains("$marker separate customer") -and !$search.Content.Contains("$marker commercial quotation")) 'global search respects CRM scope and omits quotation data'
$assignedTicket=Read-Page "service-tickets.php?id=$($yes.ticket)"
Assert-Check ($assignedTicket.Content.Contains('Operational coverage Assigned') -and !$assignedTicket.Content.Contains('Operational coverage Other')) 'assigned ticket shows only applicable operational AMC coverage'
$asset=Read-Page "customer-assets.php?id=$($yes.asset)"
Assert-Check ($asset.Content.Contains('Operational coverage Assigned')) 'assigned asset shows scoped AMC coverage'

foreach($path in @(
    "service-sla.php?ticket=$($yes.ticket)",
    "organization-view.php?id=$($f.org)", "expense-view.php?id=$($yes.expense)",
    "employee-advance-view.php?id=$($yes.advance)"
)){Assert-Check ((Get-Status $path) -eq 200) "$path is available in scope"}

foreach($file in @(
    @("service-visits.php?ticket_id=$($yes.ticket)&report=$($yes.visit)",'application/pdf'),
    @("service-visits.php?ticket_id=$($yes.ticket)&photo=$($yes.photo)",'image/png'),
    @("service-addenda.php?ticket=$($yes.ticket)&visit=$($yes.visit)&pdf=$($yes.addendum)",'application/pdf'),
    @("service-addenda.php?ticket=$($yes.ticket)&visit=$($yes.visit)&evidence=$($yes.addendum)",'application/pdf'),
    @("expense-document.php?id=$($yes.expense)",'application/pdf')
)){
    $page=Read-Page $file[0]
    Assert-Check ($page.StatusCode -eq 200 -and $page.Headers['Content-Type'] -like "$($file[1])*") "$($file[0]) returns the scoped file"
}

$protected=@(
    "service-tickets.php?id=$($no.ticket)", "service-sla.php?ticket=$($no.ticket)",
    "service-visits.php?ticket_id=$($no.ticket)&report=$($no.visit)", "service-visits.php?ticket_id=$($no.ticket)&photo=$($no.photo)",
    "service-addenda.php?ticket=$($no.ticket)&visit=$($no.visit)&pdf=$($no.addendum)",
    "service-addenda.php?ticket=$($no.ticket)&visit=$($no.visit)&evidence=$($no.addendum)",
    "service-visits.php?ticket_id=$($yes.ticket)&report=$($no.visit)",
    "service-visits.php?ticket_id=$($yes.ticket)&photo=$($no.photo)",
    "service-addenda.php?ticket=$($yes.ticket)&visit=$($yes.visit)&pdf=$($no.addendum)",
    "service-addenda.php?ticket=$($yes.ticket)&visit=$($yes.visit)&evidence=$($no.addendum)",
    "engineering-projects.php?id=$($no.project)", "customer-assets.php?id=$($no.asset)",
    "organization-view.php?id=$($f.outside)", "expense-view.php?id=$($no.expense)",
    "expense-document.php?id=$($no.expense)", "employee-advance-view.php?id=$($no.advance)",
    "amc-contracts.php?id=$($yes.amc)", "amc-usage.php?id=$($yes.amc)", "amc-billing.php?id=$($yes.amc)",
    'labour-costing.php','labour-costing.php?tab=rates',"labour-costing.php?visit=$($yes.visit)",
    'profit-recognition.php','finance-settings.php','customer-invoices.php',"customer-invoice-view.php?id=$($f.invoice)",
    "customer-invoice-pdf.php?id=$($f.invoice)",'customer-receipts.php','vendor-bills.php','supplier-payments.php',
    'purchase-orders.php','vendors.php','vendor-quotes.php',"vendor-quote-view.php?id=$($f.vendorQuote)",
    "sales-order-view.php?id=$($f.orderId)","view.php?id=$($f.quote)","profit.php?id=$($f.quote)",
    'price-lists.php','calls.php?export=1'
)
foreach($path in $protected){
    $status=Get-Status $path
    Assert-Check ($status -in @(403,404)) "$path denies unauthorized access ($status)"
}
Write-Output "Phase 5 acceptance HTTP matrix passed ($($protected.Count) protected requests)."
