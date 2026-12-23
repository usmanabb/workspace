param(
    [Parameter(Mandatory=$true)][string]$BaseUrl,
    [Parameter(Mandatory=$true)][string]$ClaimantUsername,
    [Parameter(Mandatory=$true)][string]$AdminUsername,
    [Parameter(Mandatory=$true)][string]$AdminCode,
    [Parameter(Mandatory=$true)][string]$AccountantUsername,
    [Parameter(Mandatory=$true)][string]$Password,
    [Parameter(Mandatory=$true)][int]$ExpenseId,
    [Parameter(Mandatory=$true)][int]$OtherExpenseId,
    [Parameter(Mandatory=$true)][int]$AdvanceId,
    [string]$DatabaseName='dt_workspace_phase4_i6_test',
    [string]$MysqlPath='C:\xampp\mysql\bin\mysql.exe'
)
$ErrorActionPreference='Stop'
if($DatabaseName -notmatch '_test$'){throw 'Test database required.'}
$BaseUrl=$BaseUrl.TrimEnd('/')
function Assert-True([bool]$condition,[string]$message){if(!$condition){throw "FAILED: $message"};Write-Host "PASS: $message"}
function Get-Csrf($content){$match=[regex]::Match($content,'name="csrf" value="([^"]+)"');if(!$match.Success){throw 'CSRF missing'};return $match.Groups[1].Value}
function Login($username){
    $login=Invoke-WebRequest "$BaseUrl/login.php" -SessionVariable session -UseBasicParsing
    $response=Invoke-WebRequest "$BaseUrl/login.php" -Method Post -WebSession $session -UseBasicParsing -Body @{csrf=Get-Csrf $login.Content;username=$username;password=$Password}
    if($username -eq $AdminUsername -and $response.BaseResponse.ResponseUri.AbsolutePath -eq '/mfa-challenge.php'){
        $response=Invoke-WebRequest "$BaseUrl/mfa-challenge.php" -Method Post -WebSession $session -UseBasicParsing -Body @{csrf=Get-Csrf $response.Content;code=$AdminCode}
    }
    Assert-True ($response.BaseResponse.ResponseUri.AbsolutePath -eq '/workspace.php') "Test user signs in"
    return $session
}
function Get-Status([scriptblock]$request){try{&$request|Out-Null;return 200}catch{return [int]$_.Exception.Response.StatusCode}}
function Get-Scalar($sql){$value=&$MysqlPath -h 127.0.0.1 -P 3306 -u root -N -e $sql $DatabaseName;if($LASTEXITCODE){throw 'DB query failed'};return $value|Select-Object -First 1}

$claimant=Login $ClaimantUsername
$admin=Login $AdminUsername
$accountant=Login $AccountantUsername
$view=Invoke-WebRequest "$BaseUrl/expense-view.php?id=$ExpenseId" -WebSession $claimant -UseBasicParsing
Assert-True ($view.Content -match 'Submit for approval') 'claimant views and can submit own expense'
$denied=Get-Status {Invoke-WebRequest "$BaseUrl/expense-view.php?id=$OtherExpenseId" -WebSession $claimant -UseBasicParsing}
Assert-True ($denied -eq 403) 'claimant cannot view another employee expense'
Invoke-WebRequest "$BaseUrl/expense-action.php" -Method Post -WebSession $claimant -UseBasicParsing -Body @{csrf=Get-Csrf $view.Content;id=$ExpenseId;expense_action='submit'}|Out-Null
$view=Invoke-WebRequest "$BaseUrl/expense-view.php?id=$ExpenseId" -WebSession $admin -UseBasicParsing
Invoke-WebRequest "$BaseUrl/expense-action.php" -Method Post -WebSession $admin -UseBasicParsing -Body @{csrf=Get-Csrf $view.Content;id=$ExpenseId;expense_action='approve'}|Out-Null
$view=Invoke-WebRequest "$BaseUrl/expense-view.php?id=$ExpenseId" -WebSession $admin -UseBasicParsing
$adminPost=Get-Status {Invoke-WebRequest "$BaseUrl/expense-action.php" -Method Post -WebSession $admin -UseBasicParsing -Body @{csrf=Get-Csrf $view.Content;id=$ExpenseId;expense_action='post';input_vat_treatment='Recoverable';vat_review_note='HTTP review'}}
Assert-True ($adminPost -eq 403) 'Admin approver cannot use Accountant posting route'
$view=Invoke-WebRequest "$BaseUrl/expense-view.php?id=$ExpenseId" -WebSession $accountant -UseBasicParsing
Invoke-WebRequest "$BaseUrl/expense-action.php" -Method Post -WebSession $accountant -UseBasicParsing -Body @{csrf=Get-Csrf $view.Content;id=$ExpenseId;expense_action='post';input_vat_treatment='Recoverable';vat_review_note='Valid HTTP tax invoice'}|Out-Null
Assert-True ((Get-Scalar "SELECT CONCAT(expense_number,':',status) FROM finance_expenses WHERE id=$ExpenseId") -eq 'EXP-00001:Posted') 'Accountant posts EXP-00001'
$document=Invoke-WebRequest "$BaseUrl/expense-document.php?id=$ExpenseId" -WebSession $claimant -UseBasicParsing
Assert-True ($document.Headers['Content-Type'] -match 'application/pdf') 'claimant downloads retained evidence'
$form=Invoke-WebRequest "$BaseUrl/expense-reimbursement-edit.php?expense_id=$ExpenseId" -WebSession $admin -UseBasicParsing
Invoke-WebRequest "$BaseUrl/expense-reimbursement-edit.php" -Method Post -WebSession $admin -UseBasicParsing -Body @{csrf=Get-Csrf $form.Content;expense_id=$ExpenseId;amount='105';payment_date=(Get-Date -Format yyyy-MM-dd);payment_method='Bank Transfer';external_reference='HTTP-ERM';notes='HTTP test'}|Out-Null
$reimbursement=Get-Scalar "SELECT id FROM expense_reimbursements WHERE expense_id=$ExpenseId ORDER BY id DESC LIMIT 1"
$view=Invoke-WebRequest "$BaseUrl/expense-view.php?id=$ExpenseId" -WebSession $accountant -UseBasicParsing
Invoke-WebRequest "$BaseUrl/expense-reimbursement-action.php" -Method Post -WebSession $accountant -UseBasicParsing -Body @{csrf=Get-Csrf $view.Content;id=$reimbursement;action='post'}|Out-Null
Assert-True ((Get-Scalar "SELECT CONCAT(reimbursement_number,':',status) FROM expense_reimbursements WHERE id=$reimbursement") -eq 'ERM-00001:Posted') 'Accountant posts ERM-00001'
$advance=Invoke-WebRequest "$BaseUrl/employee-advance-view.php?id=$AdvanceId" -WebSession $claimant -UseBasicParsing
Invoke-WebRequest "$BaseUrl/employee-advance-action.php" -Method Post -WebSession $claimant -UseBasicParsing -Body @{csrf=Get-Csrf $advance.Content;id=$AdvanceId;action='submit'}|Out-Null
$advance=Invoke-WebRequest "$BaseUrl/employee-advance-view.php?id=$AdvanceId" -WebSession $admin -UseBasicParsing
Invoke-WebRequest "$BaseUrl/employee-advance-action.php" -Method Post -WebSession $admin -UseBasicParsing -Body @{csrf=Get-Csrf $advance.Content;id=$AdvanceId;action='approve'}|Out-Null
$advance=Invoke-WebRequest "$BaseUrl/employee-advance-view.php?id=$AdvanceId" -WebSession $accountant -UseBasicParsing
Assert-True ($advance.Content -match 'Post advance payment') 'Accountant receives approved advance payment control'
Write-Output 'All Phase 4 increment 6 HTTP checks passed.'
