param(
    [Parameter(Mandatory=$true)][string]$BaseUrl,
    [Parameter(Mandatory=$true)][string]$ProcurementUsername,
    [Parameter(Mandatory=$true)][string]$Accountant1Username,
    [Parameter(Mandatory=$true)][string]$Accountant2Username,
    [Parameter(Mandatory=$true)][string]$Password,
    [string]$DatabaseName='dt_workspace_phase4_test',
    [string]$MysqlPath='C:\xampp\mysql\bin\mysql.exe'
)
$ErrorActionPreference='Stop'
if($DatabaseName-notmatch'_test$'){throw 'Test database required.'}
$BaseUrl=$BaseUrl.TrimEnd('/')
$suffix=[guid]::NewGuid().ToString('N').Substring(0,8)
function Assert-True([bool]$condition,[string]$message){if(-not$condition){throw "FAILED: $message"};Write-Host "PASS: $message"}
function Csrf($content){$m=[regex]::Match($content,'name="csrf" value="([^"]+)"');if(!$m.Success){throw 'CSRF missing'};return $m.Groups[1].Value}
function Hidden($content,$name){$m=[regex]::Match($content,'name="'+$name+'" value="([^"]*)"');if(!$m.Success){throw "$name missing"};return $m.Groups[1].Value}
function Scalar($sql){$value=&$MysqlPath -h 127.0.0.1 -P 3306 -u root -N -e $sql $DatabaseName;if($LASTEXITCODE){throw 'DB query failed'};return $value|Select-Object -First 1}
function Status([scriptblock]$request){try{&$request|Out-Null;return 200}catch{return [int]$_.Exception.Response.StatusCode}}
function Login($username){$page=Invoke-WebRequest "$BaseUrl/login.php" -SessionVariable session -UseBasicParsing;$response=Invoke-WebRequest "$BaseUrl/login.php" -Method Post -WebSession $session -UseBasicParsing -Body @{csrf=Csrf $page.Content;username=$username;password=$Password};Assert-True ($response.BaseResponse.ResponseUri.AbsolutePath-eq'/workspace.php') "$username signs in";return $session}

$proc=Login $ProcurementUsername
$a1=Login $Accountant1Username
$a2=Login $Accountant2Username
$vendor=Scalar 'SELECT id FROM vendors ORDER BY id LIMIT 1'
$form=Invoke-WebRequest "$BaseUrl/vendor-quote-edit.php?vendor=$vendor" -WebSession $proc -UseBasicParsing
$saved=Invoke-WebRequest "$BaseUrl/vendor-quote-save.php" -Method Post -WebSession $proc -UseBasicParsing -Body @{csrf=Csrf $form.Content;id=0;version=0;vendor_id=$vendor;number="HTTP-SQ-$suffix";quote_date='2026-12-18';valid_until='2027-01-18';status='Received';currency='AED';advance=0;days=30;basis='invoice';extra='';vat=5;discount=0;order_date='';invoice_date='';delivery_date='2026-12-30';notes='HTTP governed source';items_json='[{"part":"P1","description":"HTTP delivery item","qty":5,"price":100}]'}
$quoteId=[regex]::Match($saved.BaseResponse.ResponseUri.Query,'id=(\d+)').Groups[1].Value
Assert-True ($quoteId-ne'') 'Procurement creates governed supplier quotation'
$view=Invoke-WebRequest "$BaseUrl/vendor-quote-view.php?id=$quoteId" -WebSession $proc -UseBasicParsing
Invoke-WebRequest "$BaseUrl/supplier-quote-workflow.php" -Method Post -WebSession $proc -UseBasicParsing -Body @{csrf=Csrf $view.Content;id=$quoteId;workflow_action='submit';note='Ready'}|Out-Null
$view=Invoke-WebRequest "$BaseUrl/vendor-quote-view.php?id=$quoteId" -WebSession $a1 -UseBasicParsing
Invoke-WebRequest "$BaseUrl/supplier-quote-workflow.php" -Method Post -WebSession $a1 -UseBasicParsing -Body @{csrf=Csrf $view.Content;id=$quoteId;workflow_action='approve';note='Approved'}|Out-Null
Assert-True ((Scalar "SELECT workflow_state FROM supplier_quote_workflows WHERE quote_id=$quoteId")-eq'Approved') 'Accountant approves supplier revision'
$view=Invoke-WebRequest "$BaseUrl/vendor-quote-view.php?id=$quoteId" -WebSession $a1 -UseBasicParsing
$created=Invoke-WebRequest "$BaseUrl/purchase-order-create.php" -Method Post -WebSession $a1 -UseBasicParsing -Body @{csrf=Csrf $view.Content;quote_id=$quoteId}
$po=[regex]::Match($created.BaseResponse.ResponseUri.Query,'id=(\d+)').Groups[1].Value
Assert-True ((Scalar "SELECT order_number FROM purchase_orders WHERE id=$po")-match'^PO-\d{5}$') 'Approved source generates a numbered PO'
$edit=Invoke-WebRequest "$BaseUrl/purchase-order-edit.php?id=$po" -WebSession $a1 -UseBasicParsing
Invoke-WebRequest "$BaseUrl/purchase-order-edit.php?id=$po" -Method Post -WebSession $a1 -UseBasicParsing -Body @{csrf=Csrf $edit.Content;id=$po;version=Hidden $edit.Content 'version';order_date='2026-12-18';expected_delivery_date='2026-12-30';delivery_location='Dubai test site';internal_notes='HTTP test'}|Out-Null
$view=Invoke-WebRequest "$BaseUrl/purchase-order-view.php?id=$po" -WebSession $a1 -UseBasicParsing
Invoke-WebRequest "$BaseUrl/purchase-order-action.php" -Method Post -WebSession $a1 -UseBasicParsing -Body @{csrf=Csrf $view.Content;id=$po;order_action='submit';note=''}|Out-Null
$view=Invoke-WebRequest "$BaseUrl/purchase-order-view.php?id=$po" -WebSession $a1 -UseBasicParsing
$self=Status {Invoke-WebRequest "$BaseUrl/purchase-order-action.php" -Method Post -WebSession $a1 -UseBasicParsing -Body @{csrf=Csrf $view.Content;id=$po;order_action='approve';note=''}}
Assert-True ($self-eq422) 'PO creator cannot self-approve'
$view=Invoke-WebRequest "$BaseUrl/purchase-order-view.php?id=$po" -WebSession $a2 -UseBasicParsing
Invoke-WebRequest "$BaseUrl/purchase-order-action.php" -Method Post -WebSession $a2 -UseBasicParsing -Body @{csrf=Csrf $view.Content;id=$po;order_action='approve';note=''}|Out-Null
$view=Invoke-WebRequest "$BaseUrl/purchase-order-view.php?id=$po" -WebSession $a2 -UseBasicParsing
Invoke-WebRequest "$BaseUrl/purchase-order-action.php" -Method Post -WebSession $a2 -UseBasicParsing -Body @{csrf=Csrf $view.Content;id=$po;order_action='issue';note=''}|Out-Null
$view=Invoke-WebRequest "$BaseUrl/purchase-order-view.php?id=$po" -WebSession $proc -UseBasicParsing
Invoke-WebRequest "$BaseUrl/goods-receipt-save.php" -Method Post -WebSession $proc -UseBasicParsing -Body @{csrf=Csrf $view.Content;order_id=$po;received_date='2026-12-18';delivery_reference='DN-1';recipient='Store';notes='Partial';'quantity[1]'=2}|Out-Null
Assert-True ((Scalar "SELECT status FROM purchase_orders WHERE id=$po")-eq'Partially Delivered') 'Partial GRN changes commitment status'
$view=Invoke-WebRequest "$BaseUrl/purchase-order-view.php?id=$po" -WebSession $proc -UseBasicParsing
$over=Status {Invoke-WebRequest "$BaseUrl/goods-receipt-save.php" -Method Post -WebSession $proc -UseBasicParsing -Body @{csrf=Csrf $view.Content;order_id=$po;received_date='2026-12-18';delivery_reference='DN-X';recipient='Store';notes='Over';'quantity[1]'=4}}
Assert-True ($over-eq422) 'HTTP over-receipt is denied'
$view=Invoke-WebRequest "$BaseUrl/purchase-order-view.php?id=$po" -WebSession $proc -UseBasicParsing
Invoke-WebRequest "$BaseUrl/goods-receipt-save.php" -Method Post -WebSession $proc -UseBasicParsing -Body @{csrf=Csrf $view.Content;order_id=$po;received_date='2026-12-18';delivery_reference='DN-2';recipient='Store';notes='Final';'quantity[1]'=3}|Out-Null
Assert-True ((Scalar "SELECT CONCAT(status,':',(SELECT COUNT(*) FROM goods_receipts WHERE order_id=$po)) FROM purchase_orders WHERE id=$po")-eq'Fully Delivered:2') 'Final GRN completes order with two immutable receipts'
$view=Invoke-WebRequest "$BaseUrl/purchase-order-view.php?id=$po" -WebSession $a2 -UseBasicParsing
Invoke-WebRequest "$BaseUrl/purchase-order-action.php" -Method Post -WebSession $a2 -UseBasicParsing -Body @{csrf=Csrf $view.Content;id=$po;order_action='close';note=''}|Out-Null
Assert-True ((Scalar "SELECT status FROM purchase_orders WHERE id=$po")-eq'Closed') 'Accountant closes fully delivered PO'
Write-Output 'All Phase 4 increment 2 HTTP checks passed.'
