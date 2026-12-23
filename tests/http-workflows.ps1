param(
    [Parameter(Mandatory = $true)][string]$BaseUrl,
    [Parameter(Mandatory = $true)][string]$Username,
    [Parameter(Mandatory = $true)][string]$Password,
    [Parameter(Mandatory = $true)][string]$DatabaseName,
    [string]$MfaCode = '',
    [string]$MysqlPath = 'C:\xampp\mysql\bin\mysql.exe'
)

$ErrorActionPreference = 'Stop'
if ($DatabaseName -notmatch '_test$') {
    throw 'HTTP workflow tests may only run against a database whose name ends in _test.'
}
$BaseUrl = $BaseUrl.TrimEnd('/')
$suffix = [guid]::NewGuid().ToString('N').Substring(0, 10)

function Assert-True([bool]$Condition, [string]$Message) {
    if (-not $Condition) { throw "FAILED: $Message" }
    Write-Output "PASS: $Message"
}

function Get-Csrf([string]$Content) {
    $match = [regex]::Match($Content, 'name="csrf" value="([^"]+)"')
    if (-not $match.Success) { throw 'CSRF token was not found.' }
    return $match.Groups[1].Value
}

function Get-Hidden([string]$Content, [string]$Name) {
    $pattern = 'name="' + [regex]::Escape($Name) + '" value="([^"]*)"'
    $match = [regex]::Match($Content, $pattern)
    if (-not $match.Success) { throw "Hidden field $Name was not found." }
    return $match.Groups[1].Value
}

function Get-Status([string]$Url) {
    try { return (Invoke-WebRequest $Url -UseBasicParsing).StatusCode }
    catch { return [int]$_.Exception.Response.StatusCode }
}

function Db-Scalar([string]$Sql) {
    $value = & $MysqlPath -h 127.0.0.1 -P 3306 -u root -N -e $Sql $DatabaseName
    if ($LASTEXITCODE -ne 0) { throw 'Database verification query failed.' }
    return ($value | Select-Object -First 1)
}

$login = Invoke-WebRequest "$BaseUrl/login.php" -SessionVariable session -UseBasicParsing
$csrf = Get-Csrf $login.Content
$signedIn = Invoke-WebRequest "$BaseUrl/login.php" -Method Post -Body @{
    csrf = $csrf
    username = $Username
    password = $Password
} -WebSession $session -UseBasicParsing
if ($signedIn.BaseResponse.ResponseUri.AbsolutePath -eq '/mfa-challenge.php') {
    if ([string]::IsNullOrWhiteSpace($MfaCode)) { throw 'MFA code is required for this test administrator.' }
    $signedIn = Invoke-WebRequest "$BaseUrl/mfa-challenge.php" -Method Post -Body @{
        csrf = Get-Csrf $signedIn.Content
        code = $MfaCode
    } -WebSession $session -UseBasicParsing
}
Assert-True ($signedIn.BaseResponse.ResponseUri.AbsolutePath -eq '/workspace.php') 'authentication redirects to the workspace'
Assert-True ($signedIn.Headers['Content-Security-Policy'] -like "default-src 'self'*" ) 'content security policy is present'
Assert-True ($signedIn.Headers['Permissions-Policy'] -ne $null) 'permissions policy is present'
Assert-True ((Get-Status "$BaseUrl/assets/vendor/tabler-1.8.4/tabler.min.css") -eq 200) 'public Tabler stylesheet is served'
Assert-True ((Get-Status "$BaseUrl/assets/vendor/tabler-1.8.4/tabler.min.js") -eq 200) 'public Tabler script is served'
Assert-True ((Get-Status "$BaseUrl/vendor/autoload.php") -eq 404) 'private Composer vendor directory remains denied'
Assert-True ((Get-Status "$BaseUrl/app/Core/Database.php") -eq 404) 'private application source remains denied'

foreach ($path in @('/workspace.php','/organizations.php','/opportunities.php','/tasks.php','/pipeline.php','/index.php','/customers.php','/vendors.php','/vendor-quotes.php','/calls.php','/users.php','/roles.php','/teams.php','/assignments.php','/notifications.php','/activity.php','/profile.php','/mfa-setup.php','/mfa-admin.php')) {
    $page = Invoke-WebRequest ($BaseUrl + $path) -WebSession $session -UseBasicParsing
    Assert-True ($page.StatusCode -eq 200) "$path loads"
}

$customerName = "Phase 1 Customer $suffix"
$customerForm = Invoke-WebRequest "$BaseUrl/customer-edit.php" -WebSession $session -UseBasicParsing
$customerSaved = Invoke-WebRequest "$BaseUrl/customer-edit.php" -Method Post -WebSession $session -UseBasicParsing -Body @{
    csrf = Get-Csrf $customerForm.Content
    version = '0'
    company = $customerName
    contact = 'Integration Test'
    phone = '0000000000'
    whatsapp = ''
    email = 'integration@example.invalid'
    address = 'Test database only'
    emirate = 'Dubai'
    industry = 'Testing'
    trn = ''
    stage = 'Prospect'
    requirement = 'Phase 1 workflow verification'
    notes = 'Temporary test record'
}
$customerId = [regex]::Match($customerSaved.BaseResponse.ResponseUri.Query, 'id=(\d+)').Groups[1].Value
Assert-True ($customerId -ne '') 'customer creation redirects to the saved profile'

$customerEdit = Invoke-WebRequest "$BaseUrl/customer-edit.php?id=$customerId" -WebSession $session -UseBasicParsing
$customerUpdated = Invoke-WebRequest "$BaseUrl/customer-edit.php?id=$customerId" -Method Post -WebSession $session -UseBasicParsing -Body @{
    csrf = Get-Csrf $customerEdit.Content
    version = Get-Hidden $customerEdit.Content 'version'
    company = $customerName
    contact = 'Integration Test Updated'
    phone = '0000000000'
    whatsapp = ''
    email = 'integration@example.invalid'
    address = 'Test database only'
    emirate = 'Dubai'
    industry = 'Testing'
    trn = ''
    stage = 'Contacted'
    requirement = 'Phase 1 workflow verification'
    notes = 'Temporary test record updated'
}
Assert-True ($customerUpdated.StatusCode -eq 200) 'customer optimistic-concurrency update succeeds'

$quoteNumber = "PHASE1-$suffix"
$quoteForm = Invoke-WebRequest "$BaseUrl/edit.php" -WebSession $session -UseBasicParsing
$quoteSaved = Invoke-WebRequest "$BaseUrl/save.php" -Method Post -WebSession $session -UseBasicParsing -Body @{
    csrf = Get-Csrf $quoteForm.Content
    id = '0'
    version = '0'
    number = $quoteNumber
    reference = "REF-$suffix"
    customer = $customerName
    customer_id = $customerId
    date = '2026-12-16'
    expiry = '2026-12-23'
    status = 'Draft'
    currency = 'AED'
    vat = '5'
    discount = '0'
    internal_expenses = '10'
    items_json = '[{"part":"TEST-1","description":"Phase 1 integration item","qty":2,"price":100,"cost":60}]'
    revision_note = 'Initial integration test revision'
    action = 'preview'
}
$quoteId = [regex]::Match($quoteSaved.BaseResponse.ResponseUri.Query, 'id=(\d+)').Groups[1].Value
Assert-True ($quoteId -ne '') 'quotation creation redirects to preview'

$quoteEdit = Invoke-WebRequest "$BaseUrl/edit.php?id=$quoteId" -WebSession $session -UseBasicParsing
$quoteRevised = Invoke-WebRequest "$BaseUrl/save.php" -Method Post -WebSession $session -UseBasicParsing -Body @{
    csrf = Get-Csrf $quoteEdit.Content
    id = $quoteId
    version = Get-Hidden $quoteEdit.Content 'version'
    number = $quoteNumber
    reference = "REF-$suffix"
    customer = $customerName
    customer_id = $customerId
    date = '2026-12-16'
    expiry = '2026-12-23'
    status = 'Sent'
    currency = 'AED'
    vat = '5'
    discount = '5'
    internal_expenses = '10'
    items_json = '[{"part":"TEST-1","description":"Phase 1 integration item revised","qty":2,"price":110,"cost":60}]'
    revision_note = 'Verified controlled revision'
    action = 'preview'
}
Assert-True ($quoteRevised.StatusCode -eq 200) 'quotation revision succeeds'
Assert-True ((Db-Scalar "SELECT COUNT(*) FROM quotation_revisions WHERE quote_id=$quoteId") -eq '2') 'quotation revision history contains both snapshots'

$vendorName = "Phase 1 Vendor $suffix"
$vendorForm = Invoke-WebRequest "$BaseUrl/vendor-edit.php" -WebSession $session -UseBasicParsing
Invoke-WebRequest "$BaseUrl/vendor-edit.php" -Method Post -WebSession $session -UseBasicParsing -Body @{
    csrf = Get-Csrf $vendorForm.Content
    company = $vendorName
    contact = 'Integration Test'
    phone = '0000000000'
    whatsapp = ''
    email = 'vendor@example.invalid'
    address = 'Test database only'
    category = 'Testing'
    trn = ''
    notes = 'Temporary test record'
    active = 'on'
    advance = '50'
    days = '20'
    basis = 'invoice'
    extra = ''
} | Out-Null
$vendorId = Db-Scalar "SELECT id FROM vendors WHERE company='$vendorName' ORDER BY id DESC LIMIT 1"
Assert-True ($vendorId -ne '') 'vendor creation succeeds'

$supplierNumber = "SUP-$suffix"
$supplierForm = Invoke-WebRequest "$BaseUrl/vendor-quote-edit.php" -WebSession $session -UseBasicParsing
Invoke-WebRequest "$BaseUrl/vendor-quote-save.php" -Method Post -WebSession $session -UseBasicParsing -Body @{
    csrf = Get-Csrf $supplierForm.Content
    id = '0'
    version = '0'
    vendor_id = $vendorId
    number = $supplierNumber
    quote_date = '2026-12-16'
    valid_until = '2026-12-31'
    status = 'Ordered'
    currency = 'AED'
    vat = '5'
    discount = '0'
    advance = '50'
    days = '20'
    basis = 'invoice'
    extra = ''
    order_date = '2026-12-16'
    invoice_date = '2026-12-17'
    delivery_date = ''
    notes = 'Temporary test record'
    items_json = '[{"part":"SUP-TEST","description":"Supplier integration item","qty":2,"price":100}]'
} | Out-Null
$supplierId = Db-Scalar "SELECT id FROM vendor_quotes WHERE vendor_id=$vendorId AND number='$supplierNumber'"
Assert-True ($supplierId -ne '') 'supplier quotation creation succeeds'

$supplierView = Invoke-WebRequest "$BaseUrl/vendor-quote-view.php?id=$supplierId" -WebSession $session -UseBasicParsing
Invoke-WebRequest "$BaseUrl/vendor-payment.php" -Method Post -WebSession $session -UseBasicParsing -Body @{
    csrf = Get-Csrf $supplierView.Content
    quote_id = $supplierId
    stage = 'advance'
    amount = '50.00'
    paid_date = '2026-12-16'
    reference = "PAY-$suffix"
    notes = 'Temporary test payment'
} | Out-Null
Assert-True ((Db-Scalar "SELECT COUNT(*) FROM vendor_payments WHERE quote_id=$supplierId AND voided=0") -eq '1') 'partial vendor payment is recorded'

$callForm = Invoke-WebRequest "$BaseUrl/call-edit.php?customer=$customerId" -WebSession $session -UseBasicParsing
Invoke-WebRequest "$BaseUrl/call-edit.php" -Method Post -WebSession $session -UseBasicParsing -Body @{
    csrf = Get-Csrf $callForm.Content
    customer_id = $customerId
    vendor_id = '0'
    call_date = '2026-12-16'
    call_time = '12:00'
    company = $customerName
    contact = 'Integration Test Updated'
    phone = '0000000000'
    email = 'integration@example.invalid'
    location = 'Dubai'
    channel = 'Phone'
    purpose = 'Phase 1 workflow verification'
    reply = 'Test response'
    outcome = 'Follow-up required'
    followup_required = 'on'
    followup_date = '2026-12-17'
    followup_notes = 'Temporary follow-up'
    followup_status = 'Open'
    owner = 'Phase 1 Test Owner'
} | Out-Null
Assert-True ((Db-Scalar "SELECT COUNT(*) FROM call_reports WHERE customer_id=$customerId AND purpose='Phase 1 workflow verification'") -eq '1') 'activity and follow-up creation succeeds'

$csv = Invoke-WebRequest "$BaseUrl/calls.php?from=2026-12-16&to=2026-12-16&export=1" -WebSession $session -UseBasicParsing
Assert-True ($csv.Headers['Content-Type'] -like 'text/csv*') 'call report CSV export succeeds'
Assert-True ([int](Db-Scalar "SELECT COUNT(*) FROM activity_log WHERE actor_id=(SELECT id FROM auth_users WHERE username='$Username')") -ge 4) 'audit events are recorded for tested changes'

Write-Output 'All authenticated HTTP workflow tests passed.'
